<?php

defined( 'ABSPATH' ) || exit;

/** Server-side Etsy OAuth connection using OAuth2 + PKCE. */
final class MOL_Etsy_OAuth {

	const CREDENTIALS_OPTION = 'mindoflove_etsy_credentials';
	const TOKEN_OPTION       = 'mindoflove_etsy_token';
	const STATE_PREFIX       = 'mindoflove_etsy_oauth_';
	const REFRESH_ERROR      = 'mindoflove_etsy_refresh_error';
	const REFRESH_LOCK       = 'mindoflove_etsy_refresh_lock';

	public function register() {
		add_action( 'admin_post_mol_etsy_save_credentials', array( $this, 'save_credentials' ) );
		add_action( 'admin_post_mol_etsy_connect', array( $this, 'start_connection' ) );
		add_action( 'admin_post_mol_etsy_oauth_callback', array( $this, 'handle_callback' ) );
		add_action( 'admin_post_nopriv_mol_etsy_oauth_callback', array( $this, 'handle_callback' ) );
	}

	public static function callback_url() {
		return admin_url( 'admin-post.php?action=mol_etsy_oauth_callback' );
	}

	public static function is_connected() {
		// Ohne Netzaufruf: gespeicherter Zugang vorhanden und von Etsy nicht abgelehnt.
		$token = self::stored_token();
		return ! empty( $token['refresh_token'] ) && ! get_option( self::REFRESH_ERROR, false );
	}

	public static function requested_scope() {
		return 'listings_r listings_w shops_r shops_w';
	}

	private static function stored_token() {
		return self::decrypt_option( get_option( self::TOKEN_OPTION, '' ) );
	}

	public static function has_write_access() {
		$token = self::stored_token();
		$scope = isset( $token['scope'] ) ? (string) $token['scope'] : '';
		return false !== strpos( ' ' . $scope . ' ', ' listings_w ' ) && false !== strpos( ' ' . $scope . ' ', ' shops_w ' );
	}

	public static function get_token() {
		$token = self::stored_token();
		if ( ! empty( $token['access_token'] ) && self::token_needs_refresh( $token ) ) {
			$token = self::refresh_token( $token );
		}
		return $token;
	}

	public static function get_credentials() {
		return self::decrypt_option( get_option( self::CREDENTIALS_OPTION, '' ) );
	}

	public function save_credentials() {
		self::require_admin_request( 'mol_etsy_save_credentials' );

		$existing = self::get_credentials();
		$key      = isset( $_POST['etsy_keystring'] ) ? sanitize_text_field( wp_unslash( $_POST['etsy_keystring'] ) ) : '';
		$secret   = isset( $_POST['etsy_shared_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['etsy_shared_secret'] ) ) : '';
		$credentials = array(
			'keystring'     => $key ? $key : ( isset( $existing['keystring'] ) ? $existing['keystring'] : '' ),
			'shared_secret' => $secret ? $secret : ( isset( $existing['shared_secret'] ) ? $existing['shared_secret'] : '' ),
		);

		if ( empty( $credentials['keystring'] ) || empty( $credentials['shared_secret'] ) ) {
			self::redirect_to_settings( 'credentials_missing' );
		}

		self::require_encryption();
		update_option( self::CREDENTIALS_OPTION, self::encrypt_option( $credentials ), false );
		self::redirect_to_settings( 'credentials_saved' );
	}

	public function start_connection() {
		self::require_admin_request( 'mol_etsy_connect' );
		self::require_encryption();
		$credentials = self::get_credentials();
		if ( empty( $credentials['keystring'] ) || empty( $credentials['shared_secret'] ) ) {
			self::redirect_to_settings( 'credentials_missing' );
		}

		$state     = self::base64url( random_bytes( 32 ) );
		$verifier  = self::base64url( random_bytes( 64 ) );
		$challenge = self::base64url( hash( 'sha256', $verifier, true ) );
		set_transient( self::STATE_PREFIX . $state, array( 'user_id' => get_current_user_id(), 'code_verifier' => $verifier, 'scope' => self::requested_scope() ), 10 * MINUTE_IN_SECONDS );

		$url = add_query_arg(
			array(
				'response_type'         => 'code',
				'redirect_uri'          => self::callback_url(),
				'scope'                 => self::requested_scope(),
				'client_id'             => $credentials['keystring'],
				'state'                 => $state,
				'code_challenge'        => $challenge,
				'code_challenge_method' => 'S256',
			),
			'https://www.etsy.com/oauth/connect'
		);

		// The fixed Etsy endpoint is external; a safe redirect falls back to wp-admin.
		wp_redirect( $url, 302, 'MindOfLove Etsy Hub' );
		exit;
	}

	public function handle_callback() {
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$data  = $state ? get_transient( self::STATE_PREFIX . $state ) : false;
		if ( empty( $state ) || empty( $code ) || ! is_array( $data ) || empty( $data['user_id'] ) || empty( $data['code_verifier'] ) ) {
			self::redirect_to_settings( 'oauth_failed' );
		}

		delete_transient( self::STATE_PREFIX . $state );
		// Nur dieselbe angemeldete Person, die die Verbindung gestartet hat, darf sie abschliessen.
		if ( get_current_user_id() !== absint( $data['user_id'] ) || ! current_user_can( 'manage_options' ) ) {
			self::redirect_to_settings( 'oauth_failed' );
		}
		$credentials = self::get_credentials();
		if ( empty( $credentials['keystring'] ) || empty( $credentials['shared_secret'] ) ) {
			self::redirect_to_settings( 'credentials_missing' );
		}

		$response = wp_remote_post(
			'https://api.etsy.com/v3/public/oauth/token',
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
				'body'    => array(
					'grant_type'    => 'authorization_code',
					'client_id'     => $credentials['keystring'],
					'redirect_uri'  => self::callback_url(),
					'code'          => $code,
					'code_verifier' => $data['code_verifier'],
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			self::redirect_to_settings( 'oauth_failed' );
		}

		$token = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $token ) || empty( $token['access_token'] ) || empty( $token['refresh_token'] ) ) {
			self::redirect_to_settings( 'oauth_failed' );
		}

		$token['obtained_at'] = time();
		$token['scope']       = isset( $data['scope'] ) ? $data['scope'] : self::requested_scope();
		update_option( self::TOKEN_OPTION, self::encrypt_option( $token ), false );
		delete_option( self::REFRESH_ERROR );
		self::redirect_to_settings( 'connected' );
	}

	private static function token_needs_refresh( $token ) {
		return ! empty( $token['refresh_token'] ) && ! empty( $token['obtained_at'] ) && ! empty( $token['expires_in'] ) && ( time() >= ( absint( $token['obtained_at'] ) + absint( $token['expires_in'] ) - 300 ) );
	}

	/** Erneuert das Token; liefert bei Misserfolg ein leeres Array statt eines abgelaufenen Tokens. */
	private static function refresh_token( $token ) {
		if ( get_option( self::REFRESH_ERROR, false ) ) {
			return array();
		}
		// add_option ist atomar: Zwei gleichzeitige Aufrufe duerfen nicht beide erneuern.
		if ( ! add_option( self::REFRESH_LOCK, time(), '', false ) ) {
			if ( time() - absint( get_option( self::REFRESH_LOCK, 0 ) ) < 60 ) {
				return array();
			}
			update_option( self::REFRESH_LOCK, time(), false );
		}
		$result = self::do_refresh( $token );
		delete_option( self::REFRESH_LOCK );
		return $result;
	}

	private static function do_refresh( $token ) {
		$credentials = self::decrypt_option( get_option( self::CREDENTIALS_OPTION, '' ) );
		if ( empty( $credentials['keystring'] ) || empty( $token['refresh_token'] ) ) {
			return array();
		}
		$response = wp_remote_post( 'https://api.etsy.com/v3/public/oauth/token', array( 'timeout' => 20, 'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ), 'body' => array( 'grant_type' => 'refresh_token', 'client_id' => $credentials['keystring'], 'refresh_token' => $token['refresh_token'] ) ) );
		$status = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			// 400/401: Etsy lehnt den Zugang endgueltig ab. Netzfehler und 5xx duerfen es spaeter erneut versuchen.
			if ( in_array( $status, array( 400, 401 ), true ) ) {
				update_option( self::REFRESH_ERROR, time(), false );
			}
			return array();
		}
		$refreshed = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $refreshed ) || empty( $refreshed['access_token'] ) || empty( $refreshed['refresh_token'] ) ) {
			return array();
		}
		if ( empty( $refreshed['scope'] ) && ! empty( $token['scope'] ) ) {
			$refreshed['scope'] = $token['scope'];
		}
		$refreshed['obtained_at'] = time();
		update_option( self::TOKEN_OPTION, self::encrypt_option( $refreshed ), false );
		return $refreshed;
	}

	private static function require_admin_request( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Aktion.', 'mindoflove-etsy-hub' ), 403 );
		}
		check_admin_referer( $nonce_action );
	}

	private static function redirect_to_settings( $notice ) {
		wp_safe_redirect( add_query_arg( 'mol_etsy_notice', rawurlencode( $notice ), admin_url( 'admin.php?page=mindoflove-etsy-hub' ) ) );
		exit;
	}

	/** Ohne OpenSSL wuerden Zugangsdaten nur kodiert statt verschluesselt gespeichert. */
	private static function require_encryption() {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			self::redirect_to_settings( 'no_openssl' );
		}
	}

	private static function encrypt_option( $value ) {
		$iv = random_bytes( 16 );
		$ciphertext = openssl_encrypt( wp_json_encode( $value ), 'aes-256-cbc', self::encryption_key(), OPENSSL_RAW_DATA, $iv );
		return base64_encode( $iv . $ciphertext );
	}

	private static function decrypt_option( $stored ) {
		if ( ! $stored || ! is_string( $stored ) ) {
			return array();
		}
		$raw = base64_decode( $stored, true );
		if ( false === $raw ) {
			return array();
		}
		if ( ! function_exists( 'openssl_decrypt' ) ) {
			$decoded = json_decode( $raw, true );
			return is_array( $decoded ) ? $decoded : array();
		}
		$iv = substr( $raw, 0, 16 );
		$ciphertext = substr( $raw, 16 );
		$decoded = json_decode( openssl_decrypt( $ciphertext, 'aes-256-cbc', self::encryption_key(), OPENSSL_RAW_DATA, $iv ), true );
		return is_array( $decoded ) ? $decoded : array();
	}

	private static function encryption_key() {
		return hash( 'sha256', wp_salt( 'auth' ), true );
	}

	private static function base64url( $value ) {
		return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
	}
}
