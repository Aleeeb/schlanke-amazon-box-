<?php
/**
 * Tierhilfe – Unterschriftenliste (Petition) auf der eigenen Seite.
 *
 * Aufgabe: Formular per Shortcode [th_petition name="klebefallen" titel="…" ziel="1000"], öffentliche Liste per
 * [th_petition_liste name="klebefallen"], Zähler per [th_petition_zahl name="klebefallen"] und das Widget
 * „Tierhilfe: Unterschriftenliste“ für die Seitenleiste. Gestaltung: css/petition.css (nur geladen, wenn gebraucht).
 *
 * Datensparsam: Eine Unterschrift zählt erst nach Klick auf den Link in der Bestätigungs-Mail (Double-Opt-in). Danach wird die
 * E-Mail-Adresse gelöscht (außer bei gewählter Benachrichtigung zum Start der Bundestags-Petition); es bleibt ein nicht umkehrbarer Hash gegen Doppelungen. Öffentlich erscheinen nur Anzeigename, Ort
 * und Datum, und nur wenn die Person das wählt. Jede Person kann ihren Eintrag über den Link in der Mail selbst löschen.
 * Spamschutz: Honeypot, Skript-Feld, Begrenzung je Anschluss und Stunde (nur als Hash). Verwaltung: Werkzeuge > Unterschriften.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tabellenname.
 *
 * @return string
 */
function tierhilfe_pt_tabelle() {
	global $wpdb;
	return $wpdb->prefix . 'tierhilfe_petition';
}

/**
 * Tabelle anlegen (einmalig).
 */
function tierhilfe_pt_installieren() {
	global $wpdb;
	$t = tierhilfe_pt_tabelle();
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta(
		"CREATE TABLE $t (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		petition varchar(60) NOT NULL,
		anzeige varchar(60) NOT NULL DEFAULT '',
		ort varchar(60) NOT NULL DEFAULT '',
		oeffentlich tinyint(1) NOT NULL DEFAULT 0,
		info tinyint(1) NOT NULL DEFAULT 0,
		mail varchar(190) NOT NULL DEFAULT '',
		mail_hash char(64) NOT NULL,
		status tinyint(1) NOT NULL DEFAULT 0,
		erstellt datetime NOT NULL,
		bestaetigt datetime DEFAULT NULL,
		PRIMARY KEY  (id),
		KEY petition_status (petition,status),
		KEY petition_hash (petition,mail_hash)
		) " . $wpdb->get_charset_collate() . ';'
	);
	update_option( 'tierhilfe_pt_dbv', '1', false );
}

/**
 * Unbestätigte Einträge nach 7 Tagen löschen (täglich), wie in der Datenschutzerklärung zugesagt.
 */
function tierhilfe_pt_aufraeumen() {
	global $wpdb;
	if ( '1' !== get_option( 'tierhilfe_pt_dbv' ) ) {
		return;
	}
	$t = tierhilfe_pt_tabelle();
	$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE status=0 AND erstellt < %s", gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) . ' UTC' ) - 7 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
}
add_action( 'tierhilfe_pt_taeglich', 'tierhilfe_pt_aufraeumen' );

/**
 * Plant das tägliche Aufräumen.
 */
function tierhilfe_pt_planen() {
	if ( ! wp_next_scheduled( 'tierhilfe_pt_taeglich' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'tierhilfe_pt_taeglich' );
	}
}
add_action( 'init', 'tierhilfe_pt_planen' );

/**
 * Prüfzeichen für Bestätigen und Löschen.
 *
 * @param int    $id       Eintrag.
 * @param string $petition Name der Liste.
 * @param string $zweck    ok oder del.
 * @return string
 */
function tierhilfe_pt_token( $id, $petition, $zweck ) {
	return substr( hash_hmac( 'sha256', $id . '|' . $petition . '|' . $zweck, wp_salt( 'auth' ) ), 0, 24 );
}

/**
 * Anzahl bestätigter Unterschriften.
 *
 * @param string $petition Name der Liste.
 * @return int
 */
function tierhilfe_pt_zahl( $petition ) {
	global $wpdb;
	if ( '1' !== get_option( 'tierhilfe_pt_dbv' ) ) {
		return 0;
	}
	$t = tierhilfe_pt_tabelle();
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE petition=%s AND status=1", $petition ) ); // phpcs:ignore WordPress.DB.PreparedSQL
}

/**
 * Meldungen nach dem Absenden oder Klick auf einen Link.
 *
 * @param string $code Code aus der Adresse (?abp=…).
 * @return array|null Farbe und Text.
 */
function tierhilfe_pt_meldung( $code ) {
	$m = array(
		'gesendet'     => array( '#1a7f37', __( 'Almost done: we sent you an email. Click the link in it and your signature counts. Please check your spam folder too.', 'tierhilfe' ) ),
		'bestaetigt'   => array( '#1a7f37', __( 'Thank you! Your signature is confirmed and now counts. We deleted your email address.', 'tierhilfe' ) ),
		'geloescht'    => array( '#1a7f37', __( 'Your entry has been deleted.', 'tierhilfe' ) ),
		'schon'        => array( '#b7791f', __( 'You have already signed with this email address. Thank you!', 'tierhilfe' ) ),
		'mail'         => array( '#c0392b', __( 'Please enter a valid email address.', 'tierhilfe' ) ),
		'einwilligung' => array( '#c0392b', __( 'Please agree to the storage of your details (box below).', 'tierhilfe' ) ),
		'zuviele'      => array( '#c0392b', __( 'Too many attempts. Please try again in an hour.', 'tierhilfe' ) ),
		'mailfehler'   => array( '#c0392b', __( 'The confirmation email could not be sent. Please try again later.', 'tierhilfe' ) ),
		'ungueltig'    => array( '#c0392b', __( 'This link is invalid or has expired.', 'tierhilfe' ) ),
		'fehler'       => array( '#c0392b', __( 'That did not work. Please try again (JavaScript must be on).', 'tierhilfe' ) ),
	);
	return isset( $m[ $code ] ) ? $m[ $code ] : null;
}

/**
 * Bestätigung und Löschung per Link, Absenden des Formulars.
 */
function tierhilfe_pt_verarbeiten() {
	global $wpdb;
	if ( '1' !== get_option( 'tierhilfe_pt_dbv' ) ) {
		tierhilfe_pt_installieren();
	}
	$t = tierhilfe_pt_tabelle();
	// phpcs:disable WordPress.Security.NonceVerification -- Links aus der Mail sind durch ein Prüfzeichen geschützt, das Formular durch Honeypot, Skript-Feld und Begrenzung (die Seite kann im Zwischenspeicher liegen).
	if ( isset( $_GET['abp_ok'] ) || isset( $_GET['abp_del'] ) ) {
		$zweck = isset( $_GET['abp_ok'] ) ? 'ok' : 'del';
		$roh   = sanitize_text_field( wp_unslash( 'ok' === $zweck ? $_GET['abp_ok'] : $_GET['abp_del'] ) );
		$teile = explode( '.', $roh );
		$id    = isset( $teile[0] ) ? absint( $teile[0] ) : 0;
		$zeile = $id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id=%d", $id ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL
		$ziel  = home_url( '/' );
		$code  = 'ungueltig';
		if ( $zeile && isset( $teile[1] ) && hash_equals( tierhilfe_pt_token( $id, $zeile->petition, $zweck ), $teile[1] ) ) {
			if ( 'ok' === $zweck ) {
				$wpdb->update( $t, array( 'status' => 1, 'mail' => $zeile->info ? $zeile->mail : '', 'bestaetigt' => current_time( 'mysql' ) ), array( 'id' => $id ) );
				$code = 'bestaetigt';
			} else {
				$wpdb->delete( $t, array( 'id' => $id ) );
				$code = 'geloescht';
			}
			$seite = (string) get_option( 'tierhilfe_pt_seite_' . $zeile->petition, '' );
			$ziel  = '' !== $seite ? $seite : $ziel;
		}
		wp_safe_redirect( add_query_arg( 'abp', $code, $ziel ) . '#th-petition', 303 );
		exit;
	}
	if ( empty( $_POST['th_pt_senden'] ) ) {
		return;
	}
	$petition = isset( $_POST['th_pt_name'] ) ? sanitize_key( wp_unslash( $_POST['th_pt_name'] ) ) : '';
	// wp_get_referer() ist leer, wenn das Formular an die eigene Seite geschickt wird; deshalb der rohe Verweis, auf die eigene Seite geprüft.
	$herkunft = wp_validate_redirect( (string) wp_get_raw_referer(), '' );
	$eigene   = isset( $_SERVER['REQUEST_URI'] ) ? home_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) : home_url( '/' );
	$zurueck  = remove_query_arg( 'abp', '' !== $herkunft ? $herkunft : $eigene );
	$ende     = function ( $code ) use ( $zurueck ) {
		wp_safe_redirect( add_query_arg( 'abp', $code, $zurueck ) . '#th-petition', 303 );
		exit;
	};
	if ( '' === $petition || ! empty( $_POST['th_pt_web'] ) || ! isset( $_POST['th_pt_js'] ) || 'ok' !== $_POST['th_pt_js'] ) {
		$ende( 'fehler' );
	}
	// Hinter Cloudflare ist REMOTE_ADDR der Zwischenserver; ohne CF-Connecting-IP träfe die Begrenzung viele Personen gemeinsam.
	$ip  = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : ( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
	$sk  = 'thpt_' . substr( hash_hmac( 'sha256', $ip, wp_salt() ), 0, 20 );
	$anz = (int) get_transient( $sk );
	if ( $anz >= 5 ) {
		$ende( 'zuviele' );
	}
	set_transient( $sk, $anz + 1, HOUR_IN_SECONDS );
	$mail = isset( $_POST['th_pt_mail'] ) ? sanitize_email( wp_unslash( $_POST['th_pt_mail'] ) ) : '';
	if ( ! is_email( $mail ) ) {
		$ende( 'mail' );
	}
	if ( empty( $_POST['th_pt_dsgvo'] ) ) {
		$ende( 'einwilligung' );
	}
	$anzeige = isset( $_POST['th_pt_anzeige'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['th_pt_anzeige'] ) ), 0, 40 ) : '';
	$ort     = isset( $_POST['th_pt_ort'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['th_pt_ort'] ) ), 0, 40 ) : '';
	$oeff    = ! empty( $_POST['th_pt_oeff'] ) ? 1 : 0;
	$info    = ! empty( $_POST['th_pt_info'] ) ? 1 : 0;
	$titel   = isset( $_POST['th_pt_titel'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['th_pt_titel'] ) ), 0, 120 ) : '';
	// phpcs:enable WordPress.Security.NonceVerification
	$hash = hash_hmac( 'sha256', strtolower( $mail ), wp_salt( 'auth' ) );
	$vorh = $wpdb->get_row( $wpdb->prepare( "SELECT id,status FROM $t WHERE petition=%s AND mail_hash=%s ORDER BY id DESC LIMIT 1", $petition, $hash ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	if ( $vorh && 1 === (int) $vorh->status ) {
		$ende( 'schon' );
	}
	if ( $vorh ) {
		$id = (int) $vorh->id;
		$wpdb->update( $t, array( 'anzeige' => $anzeige, 'ort' => $ort, 'oeffentlich' => $oeff, 'info' => $info, 'mail' => $mail ), array( 'id' => $id ) );
	} else {
		$wpdb->insert(
			$t,
			array(
				'petition'    => $petition,
				'anzeige'     => $anzeige,
				'ort'         => $ort,
				'oeffentlich' => $oeff,
				'info'        => $info,
				'mail'        => $mail,
				'mail_hash'   => $hash,
				'status'      => 0,
				'erstellt'    => current_time( 'mysql' ),
			)
		);
		$id = (int) $wpdb->insert_id;
	}
	update_option( 'tierhilfe_pt_seite_' . $petition, $zurueck, false );
	$ok  = add_query_arg( 'abp_ok', $id . '.' . tierhilfe_pt_token( $id, $petition, 'ok' ), home_url( '/' ) );
	$del = add_query_arg( 'abp_del', $id . '.' . tierhilfe_pt_token( $id, $petition, 'del' ), home_url( '/' ) );
	/* translators: 1: petition title, 2: site name, 3: confirmation link, 4: deletion link. */
	$text = sprintf( __( "Hello,\n\nplease confirm your signature for “%1\$s” on %2\$s with one click on this link:\n\n%3\$s\n\nOnly then does it count. If this was not you, just ignore this email and nothing happens.\n\nAfter confirmation we delete your email address. Only your display name, place and date stay stored (shown publicly only if you chose so).\n\nYou can delete your entry yourself at any time: %4\$s\n\nThank you for your support!\n%2\$s\n", 'tierhilfe' ), $titel, get_bloginfo( 'name' ), $ok, $del );
	$ok_mail = wp_mail( $mail, sprintf( /* translators: %s: petition title. */ __( 'Please confirm: %s', 'tierhilfe' ), $titel ), $text );
	$ende( $ok_mail ? 'gesendet' : 'mailfehler' );
}
add_action( 'init', 'tierhilfe_pt_verarbeiten' );

/**
 * Adresse der Datenschutzerklärung; ersatzweise die Seite „datenschutz“, falls in WordPress keine eingestellt ist.
 *
 * @return string
 */
function tierhilfe_pt_datenschutz_url() {
	$url = get_privacy_policy_url();
	if ( '' === $url ) {
		$seite = get_page_by_path( 'datenschutz' );
		$url   = $seite ? (string) get_permalink( $seite ) : home_url( '/datenschutz/' );
	}
	return $url;
}

/**
 * Formular mit Zähler.
 *
 * @param array $a Shortcode-Angaben.
 * @return string
 */
function tierhilfe_pt_formular( $a ) {
	$a    = shortcode_atts(
		array(
			'name'  => 'klebefallen',
			'titel' => __( 'Ban glue traps in Germany', 'tierhilfe' ),
			'ziel'  => '1000',
			'text'  => '',
		),
		$a,
		'th_petition'
	);
	$n    = sanitize_key( $a['name'] );
	$zahl = tierhilfe_pt_zahl( $n );
	$ziel = max( 1, (int) $a['ziel'] );
	$pr   = min( 100, (int) round( $zahl / $ziel * 100 ) );
	$o    = '<div id="th-petition" class="th-petition">';
	if ( isset( $_GET['abp'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$mm = tierhilfe_pt_meldung( sanitize_key( wp_unslash( $_GET['abp'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( $mm ) {
			$o .= '<p class="th-petition__meldung" role="status" style="border-color:' . esc_attr( $mm[0] ) . '"><strong>' . esc_html( $mm[1] ) . '</strong></p>';
		}
	}
	/* translators: 1: number of signatures, 2: goal. */
	$o .= '<p class="th-petition__zahl">' . sprintf( esc_html__( '%1$s of %2$s signatures', 'tierhilfe' ), '<strong>' . esc_html( number_format_i18n( $zahl ) ) . '</strong>', esc_html( number_format_i18n( $ziel ) ) ) . '</p>';
	$o .= '<div class="th-petition__balken"><span style="width:' . (int) $pr . '%"></span></div>';
	if ( '' !== trim( $a['text'] ) ) {
		$o .= '<p>' . esc_html( $a['text'] ) . '</p>';
	}
	$o .= '<form method="post" action="' . esc_url( remove_query_arg( 'abp' ) ) . '#th-petition">';
	$o .= '<input type="hidden" name="th_pt_senden" value="1"><input type="hidden" name="th_pt_name" value="' . esc_attr( $n ) . '"><input type="hidden" name="th_pt_titel" value="' . esc_attr( $a['titel'] ) . '"><input type="hidden" name="th_pt_js" value="" class="th-pt-js">';
	$o .= '<label for="th-pt-anzeige">' . esc_html__( 'Name that may be shown (e.g. first name only, empty = anonymous)', 'tierhilfe' ) . '</label><input type="text" id="th-pt-anzeige" name="th_pt_anzeige" maxlength="40" autocomplete="given-name">';
	$o .= '<label for="th-pt-ort">' . esc_html__( 'Place (optional)', 'tierhilfe' ) . '</label><input type="text" id="th-pt-ort" name="th_pt_ort" maxlength="40" autocomplete="address-level2">';
	$o .= '<label for="th-pt-mail">' . esc_html__( 'Email address (only for confirmation, deleted afterwards)', 'tierhilfe' ) . '</label><input type="email" id="th-pt-mail" name="th_pt_mail" required autocomplete="email">';
	$o .= '<p class="th-petition__falle" aria-hidden="true"><label>Website <input type="text" name="th_pt_web" tabindex="-1" autocomplete="off"></label></p>';
	$o .= '<label class="th-petition__kasten"><input type="checkbox" name="th_pt_oeff" value="1"> ' . esc_html__( 'Show my name, place and the date publicly in the list (otherwise only the count includes me)', 'tierhilfe' ) . '</label>';
	$o .= '<label class="th-petition__kasten"><input type="checkbox" name="th_pt_info" value="1"> ' . esc_html__( 'Email me when the petition to the Bundestag starts (then we keep your email address until then, afterwards it is deleted).', 'tierhilfe' ) . '</label>';
	$o .= '<label class="th-petition__kasten"><input type="checkbox" name="th_pt_dsgvo" value="1" required> ' . esc_html__( 'I expressly agree that my details are stored for this signature list (a signature can reveal a political opinion) and that I receive a confirmation email. Unless I ticked the email option above, the address is deleted after confirmation.', 'tierhilfe' ) . ' <a href="' . esc_url( tierhilfe_pt_datenschutz_url() ) . '">' . esc_html__( 'Privacy policy', 'tierhilfe' ) . '</a></label>';
	$o .= '<button type="submit" class="th-petition__knopf">' . esc_html__( 'Sign now', 'tierhilfe' ) . '</button></form>';
	$o .= '<script>document.querySelectorAll(".th-pt-js").forEach(function(e){e.value="ok";});</script></div>';
	return $o;
}
add_shortcode( 'th_petition', 'tierhilfe_pt_formular' );

/**
 * Öffentliche Liste: nur wer es gewählt hat.
 *
 * @param array $a Shortcode-Angaben.
 * @return string
 */
function tierhilfe_pt_liste( $a ) {
	global $wpdb;
	$a = shortcode_atts( array( 'name' => 'klebefallen', 'anzahl' => '100' ), $a, 'th_petition_liste' );
	$n = sanitize_key( $a['name'] );
	$z = array();
	if ( '1' === get_option( 'tierhilfe_pt_dbv' ) ) {
		$t = tierhilfe_pt_tabelle();
		$z = $wpdb->get_results( $wpdb->prepare( "SELECT anzeige,ort,bestaetigt FROM $t WHERE petition=%s AND status=1 AND oeffentlich=1 ORDER BY bestaetigt DESC LIMIT %d", $n, max( 1, min( 500, (int) $a['anzahl'] ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}
	/* translators: 1: total signatures, 2: shown publicly. */
	$o = '<div class="th-petition-liste"><p>' . sprintf( esc_html__( '%1$s signatures, %2$s of them shown publicly (the others are anonymous).', 'tierhilfe' ), '<strong>' . esc_html( number_format_i18n( tierhilfe_pt_zahl( $n ) ) ) . '</strong>', (int) count( $z ) ) . '</p>';
	if ( $z ) {
		$o .= '<table><thead><tr><th>' . esc_html__( 'Name', 'tierhilfe' ) . '</th><th>' . esc_html__( 'Place', 'tierhilfe' ) . '</th><th>' . esc_html__( 'Date', 'tierhilfe' ) . '</th></tr></thead><tbody>';
		foreach ( $z as $r ) {
			$o .= '<tr><td>' . esc_html( '' !== $r->anzeige ? $r->anzeige : __( 'Anonymous', 'tierhilfe' ) ) . '</td><td>' . esc_html( $r->ort ) . '</td><td>' . esc_html( mysql2date( get_option( 'date_format' ), $r->bestaetigt ) ) . '</td></tr>';
		}
		$o .= '</tbody></table>';
	}
	return $o . '</div>';
}
add_shortcode( 'th_petition_liste', 'tierhilfe_pt_liste' );

/**
 * Nur die Zahl, z. B. im Text.
 *
 * @param array $a Shortcode-Angaben.
 * @return string
 */
function tierhilfe_pt_zahl_shortcode( $a ) {
	$a = shortcode_atts( array( 'name' => 'klebefallen' ), $a, 'th_petition_zahl' );
	return esc_html( number_format_i18n( tierhilfe_pt_zahl( sanitize_key( $a['name'] ) ) ) );
}
add_shortcode( 'th_petition_zahl', 'tierhilfe_pt_zahl_shortcode' );

/**
 * Widget „Unterschriftenliste“ für die Seitenleiste: Aufruf mit Zähler und Link zur Seite.
 */
class Tierhilfe_Petition_Widget extends WP_Widget {

	/**
	 * Registriert das Widget.
	 */
	public function __construct() {
		parent::__construct(
			'tierhilfe_petition',
			__( 'Speed and Light: Signature list', 'tierhilfe' ),
			array(
				'classname'             => 'th-petition-widget',
				'show_instance_in_rest' => true,
				'description'           => __( 'Call to sign with a counter and a link to the signature page.', 'tierhilfe' ),
			)
		);
	}

	/**
	 * Ausgabe.
	 *
	 * @param array $args     Widget-Bereich.
	 * @param array $instance Einstellungen.
	 */
	public function widget( $args, $instance ) {
		$n     = isset( $instance['name'] ) && '' !== $instance['name'] ? sanitize_key( $instance['name'] ) : 'klebefallen';
		$ziel  = max( 1, (int) ( isset( $instance['ziel'] ) && '' !== $instance['ziel'] ? $instance['ziel'] : 1000 ) );
		$zahl  = tierhilfe_pt_zahl( $n );
		$pr    = min( 100, (int) round( $zahl / $ziel * 100 ) );
		$titel = isset( $instance['titel'] ) ? $instance['titel'] : '';
		$text  = isset( $instance['text'] ) ? $instance['text'] : '';
		$link  = isset( $instance['link'] ) ? $instance['link'] : '';
		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( '' !== $titel ) {
			echo $args['before_title'] . esc_html( $titel ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		if ( '' !== $text ) {
			echo '<p>' . esc_html( $text ) . '</p>';
		}
		/* translators: 1: number of signatures, 2: goal. */
		echo '<p class="th-petition__zahl">' . sprintf( esc_html__( '%1$s of %2$s signatures', 'tierhilfe' ), '<strong>' . esc_html( number_format_i18n( $zahl ) ) . '</strong>', esc_html( number_format_i18n( $ziel ) ) ) . '</p><div class="th-petition__balken"><span style="width:' . (int) $pr . '%"></span></div>';
		if ( '' !== $link ) {
			echo '<p><a class="th-petition__knopf" href="' . esc_url( $link ) . '">' . esc_html__( 'Sign now', 'tierhilfe' ) . '</a></p>';
		}
		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/**
	 * Formular im Backend.
	 *
	 * @param array $instance Einstellungen.
	 */
	public function form( $instance ) {
		$felder = array(
			'titel' => __( 'Title', 'tierhilfe' ),
			'text'  => __( 'Text', 'tierhilfe' ),
			'link'  => __( 'Address of the signature page', 'tierhilfe' ),
			'name'  => __( 'Name of the list (e.g. klebefallen)', 'tierhilfe' ),
			'ziel'  => __( 'Goal (number)', 'tierhilfe' ),
		);
		foreach ( $felder as $k => $l ) {
			echo '<p><label>' . esc_html( $l ) . '<input class="widefat" name="' . esc_attr( $this->get_field_name( $k ) ) . '" value="' . esc_attr( isset( $instance[ $k ] ) ? $instance[ $k ] : '' ) . '"></label></p>';
		}
	}

	/**
	 * Speichern.
	 *
	 * @param array $neu Neue Werte.
	 * @param array $alt Alte Werte.
	 * @return array
	 */
	public function update( $neu, $alt ) {
		unset( $alt );
		$o = array();
		foreach ( array( 'titel', 'text', 'name', 'ziel' ) as $k ) {
			$o[ $k ] = isset( $neu[ $k ] ) ? sanitize_text_field( $neu[ $k ] ) : '';
		}
		$o['link'] = isset( $neu['link'] ) ? esc_url_raw( $neu['link'] ) : '';
		return $o;
	}
}

/**
 * Meldet das Widget bei WordPress an.
 */
function tierhilfe_petition_widget_anmelden() {
	register_widget( 'Tierhilfe_Petition_Widget' );
}
add_action( 'widgets_init', 'tierhilfe_petition_widget_anmelden' );

/**
 * Verwaltung unter Werkzeuge > Unterschriften (nur im Backend).
 */
function tierhilfe_pt_menue() {
	add_management_page( __( 'Signatures', 'tierhilfe' ), __( 'Signatures', 'tierhilfe' ), 'manage_options', 'tierhilfe-unterschriften', 'tierhilfe_pt_seite' );
}
add_action( 'admin_menu', 'tierhilfe_pt_menue' );

/**
 * Admin-Seite: Übersicht, Löschen, Hinweise.
 */
function tierhilfe_pt_seite() {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( '1' !== get_option( 'tierhilfe_pt_dbv' ) ) {
		tierhilfe_pt_installieren();
	}
	$t = tierhilfe_pt_tabelle();
	if ( isset( $_POST['th_pt_del'] ) && check_admin_referer( 'th_pt_admin' ) ) {
		$wpdb->delete( $t, array( 'id' => absint( $_POST['th_pt_del'] ) ) );
	}
	if ( isset( $_POST['th_pt_alt'] ) && check_admin_referer( 'th_pt_admin' ) ) {
		$wpdb->query( "DELETE FROM $t WHERE status=0 AND erstellt < (NOW() - INTERVAL 7 DAY)" ); // phpcs:ignore WordPress.DB.PreparedSQL
	}
	echo '<div class="wrap"><h1>' . esc_html__( 'Signatures', 'tierhilfe' ) . '</h1>';
	echo '<p>' . esc_html__( 'Add the form to a page with the shortcode', 'tierhilfe' ) . ' <code>[th_petition name="klebefallen" titel="…" ziel="1000"]</code>, ' . esc_html__( 'the public list with', 'tierhilfe' ) . ' <code>[th_petition_liste name="klebefallen"]</code>. ' . esc_html__( 'In the sidebar use the widget “Speed and Light: Signature list”. A signature counts only after the link in the confirmation email is clicked.', 'tierhilfe' ) . '</p>';
	echo '<details><summary><strong>' . esc_html__( 'Text for the privacy policy', 'tierhilfe' ) . '</strong></summary><p>' . esc_html__( 'Signature list: When you sign, we store your chosen display name, place (optional), your choice about publication, the date and, for confirmation only, your email address (legal basis: express consent, Art. 6(1)(a) and Art. 9(2)(a) GDPR, because a signature can reveal a political opinion). After you click the confirmation link we delete the email address; only an irreversible hash stays to prevent duplicates (exception: if you chose to be emailed when the Bundestag petition starts, we keep the address until then and delete it afterwards). Unconfirmed entries are deleted after 7 days. Publicly shown are only name, place and date, and only if you chose so. You can delete your entry at any time via the link in the confirmation email or by writing to us. The data only serves to show the number of supporters, for example in a petition to the Bundestag.', 'tierhilfe' ) . '</p></details>';
	$listen = $wpdb->get_col( "SELECT DISTINCT petition FROM $t" ); // phpcs:ignore WordPress.DB.PreparedSQL
	foreach ( $listen as $l ) {
		$off = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE petition=%s AND status=0", $l ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		echo '<h2>' . esc_html( $l ) . ': <strong>' . (int) tierhilfe_pt_zahl( $l ) . '</strong> ' . esc_html__( 'confirmed', 'tierhilfe' ) . ', ' . (int) $off . ' ' . esc_html__( 'open', 'tierhilfe' ) . '</h2>';
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tierhilfe_pt_csv&liste=' . rawurlencode( $l ) ), 'tierhilfe_pt_csv' ) ) . '">' . esc_html__( 'Download CSV', 'tierhilfe' ) . '</a></p>';
		$z = $wpdb->get_results( $wpdb->prepare( "SELECT id,anzeige,ort,oeffentlich,status,erstellt,bestaetigt FROM $t WHERE petition=%s ORDER BY id DESC LIMIT 200", $l ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Name', 'tierhilfe' ) . '</th><th>' . esc_html__( 'Place', 'tierhilfe' ) . '</th><th>' . esc_html__( 'Public', 'tierhilfe' ) . '</th><th>' . esc_html__( 'Status', 'tierhilfe' ) . '</th><th>' . esc_html__( 'Date', 'tierhilfe' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $z as $r ) {
			echo '<tr><td>' . esc_html( $r->anzeige ) . '</td><td>' . esc_html( $r->ort ) . '</td><td>' . ( $r->oeffentlich ? esc_html__( 'yes', 'tierhilfe' ) : esc_html__( 'no', 'tierhilfe' ) ) . '</td><td>' . ( $r->status ? esc_html__( 'confirmed', 'tierhilfe' ) : esc_html__( 'open', 'tierhilfe' ) ) . '</td><td>' . esc_html( mysql2date( 'd.m.Y H:i', $r->bestaetigt ? $r->bestaetigt : $r->erstellt ) ) . '</td><td><form method="post">';
			wp_nonce_field( 'th_pt_admin' );
			echo '<button class="button-link-delete" name="th_pt_del" value="' . (int) $r->id . '">' . esc_html__( 'Delete', 'tierhilfe' ) . '</button></form></td></tr>';
		}
		echo '</tbody></table>';
	}
	if ( ! $listen ) {
		echo '<p>' . esc_html__( 'No signatures yet.', 'tierhilfe' ) . '</p>';
	}
	echo '<form method="post" style="margin-top:12px">';
	wp_nonce_field( 'th_pt_admin' );
	echo '<button class="button" name="th_pt_alt" value="1">' . esc_html__( 'Delete unconfirmed entries older than 7 days', 'tierhilfe' ) . '</button></form></div>';
}

/**
 * CSV-Export; E-Mail-Adressen nur von Personen, die die Benachrichtigung gewählt haben.
 */
function tierhilfe_pt_csv() {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'tierhilfe_pt_csv' ) ) {
		wp_die( esc_html__( 'No permission', 'tierhilfe' ) );
	}
	$l = isset( $_GET['liste'] ) ? sanitize_key( wp_unslash( $_GET['liste'] ) ) : '';
	$t = tierhilfe_pt_tabelle();
	$z = $wpdb->get_results( $wpdb->prepare( "SELECT anzeige,ort,oeffentlich,info,mail,bestaetigt FROM $t WHERE petition=%s AND status=1 ORDER BY bestaetigt", $l ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="signatures-' . $l . '.csv"' );
	$f = fopen( 'php://output', 'w' );
	fputs( $f, "\xEF\xBB\xBF" );
	fputcsv( $f, array( 'Name', 'Place', 'Public', 'Notify', 'Email (only if notify)', 'Confirmed' ), ';' );
	foreach ( $z as $r ) {
		// Keine Tabellen-Formeln aus Eingaben.
		foreach ( array( 'anzeige', 'ort' ) as $k ) {
			$r[ $k ] = preg_match( '/^[=+\-@]/', $r[ $k ] ) ? "'" . $r[ $k ] : $r[ $k ];
		}
		fputcsv( $f, array( $r['anzeige'], $r['ort'], $r['oeffentlich'] ? 'yes' : 'no', $r['info'] ? 'yes' : 'no', $r['info'] ? $r['mail'] : '', $r['bestaetigt'] ), ';' );
	}
	exit;
}
add_action( 'admin_post_tierhilfe_pt_csv', 'tierhilfe_pt_csv' );
