<?php
/**
 * Widgets: Affiliate-Hinweis, Naturschutz-Boxen mit Spendenbutton, Social-Links.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ein Button als HTML.
 *
 * @param string $url   Ziel.
 * @param string $text  Beschriftung.
 * @param string $art   primaer|sekundaer|spende.
 * @param bool   $werbung Als Werbelink (sponsored) auszeichnen.
 * @return string
 */
function ab_seo_button( $url, $text, $art = 'primaer', $werbung = false ) {
	if ( '' === (string) $url || '' === (string) $text ) {
		return '';
	}
	$rel = $werbung ? 'sponsored nofollow noopener' : 'noopener';
	return '<a class="ab-btn ab-btn--' . esc_attr( $art ) . '" href="' . esc_url( $url ) . '" target="_blank" rel="' . esc_attr( $rel ) . '">' . esc_html( $text ) . '</a>';
}

/**
 * Affiliate-Hinweis mit Amazon- und eBay-Button.
 */
class AB_SEO_Widget_Affiliate extends WP_Widget {
	public function __construct() {
		parent::__construct( 'ab_affiliate', __( 'Affiliate notice', '1ab-seo' ), array( 'description' => __( 'Note about affiliate links with shop buttons.', '1ab-seo' ), 'classname' => 'ab-widget ab-widget--affiliate' ) );
	}

	public function widget( $args, $instance ) {
		$p     = ab_seo_profil();
		$titel = ! empty( $instance['titel'] ) ? $instance['titel'] : $p['affiliate_titel'];
		echo wp_kses_post( $args['before_widget'] );
		echo wp_kses_post( $args['before_title'] ) . esc_html( $titel ) . wp_kses_post( $args['after_title'] );
		echo '<p class="ab-hinweis">' . esc_html( $p['affiliate_text'] ) . '</p>';
		echo '<p class="ab-btn-reihe">' . ab_seo_button( $p['amazon_url'], $p['amazon_text'], 'primaer', true ) . ab_seo_button( $p['ebay_url'], $p['ebay_text'], 'sekundaer', true ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Teile sind einzeln escaped.
		echo '<p class="ab-hinweis">' . esc_html( $p['affiliate_nach'] ) . '</p>';
		if ( ! empty( $p['affiliate_lesezeichen'] ) ) {
			echo '<p class="ab-hinweis ab-hinweis--stern"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="M12 3l2.7 5.6 6.1.8-4.5 4.2 1.1 6.1L12 16.8 6.6 19.7l1.1-6.1-4.5-4.2 6.1-.8z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg><span>' . esc_html( $p['affiliate_lesezeichen'] ) . '</span></p>';
		}
		echo '<p class="ab-hinweis ab-hinweis--klein">' . esc_html( $p['affiliate_pflicht'] ) . '</p>';
		echo wp_kses_post( $args['after_widget'] );
	}

	public function form( $instance ) {
		$titel = isset( $instance['titel'] ) ? $instance['titel'] : '';
		echo '<p><label>' . esc_html__( 'Title (empty = default)', '1ab-seo' ) . '<input class="widefat" name="' . esc_attr( $this->get_field_name( 'titel' ) ) . '" value="' . esc_attr( $titel ) . '"></label></p>';
	}

	public function update( $neu, $alt ) {
		return array( 'titel' => sanitize_text_field( isset( $neu['titel'] ) ? $neu['titel'] : '' ) );
	}
}

/**
 * Naturschutz-Boxen: je Organisation Name, Kurztext und Buttons.
 */
class AB_SEO_Widget_Natur extends WP_Widget {
	public function __construct() {
		parent::__construct( 'ab_natur', __( 'Nature organisations with donate buttons', '1ab-seo' ), array( 'description' => __( 'Links to conservation organisations with member and donate buttons.', '1ab-seo' ), 'classname' => 'ab-widget ab-widget--natur' ) );
	}

	public function widget( $args, $instance ) {
		$p      = ab_seo_profil();
		$titel  = ! empty( $instance['titel'] ) ? $instance['titel'] : $p['natur_titel'];
		$nur    = ! empty( $instance['nur'] ) ? array_map( 'trim', explode( ',', $instance['nur'] ) ) : array_keys( $p['orgs'] );
		echo wp_kses_post( $args['before_widget'] );
		echo wp_kses_post( $args['before_title'] ) . esc_html( $titel ) . wp_kses_post( $args['after_title'] );
		echo '<p class="ab-hinweis">' . esc_html( $p['natur_text'] ) . '</p><ul class="ab-orgs">';
		foreach ( $nur as $schluessel ) {
			if ( ! isset( $p['orgs'][ $schluessel ] ) ) {
				continue;
			}
			$o = array_pad( array_values( (array) $p['orgs'][ $schluessel ] ), 5, '' );
			list( $name, $kurz, $mitglied, $spende ) = $o;
			$logos   = (array) get_option( 'ab_seo_logos', array() );
			$logo_id = ctype_digit( (string) $o[4] ) && (int) $o[4] ? (int) $o[4] : ( ! empty( $logos[ $schluessel ] ) ? (int) $logos[ $schluessel ] : 0 );
			$logo    = $logo_id ? wp_get_attachment_image( $logo_id, 'medium', false, array( 'class' => 'ab-org__logo', 'loading' => 'lazy', 'alt' => $name ) ) : '';
			echo '<li class="ab-org">' . ( $logo ? '<span class="ab-org__logobox">' . $logo . '</span>' : '' ) . '<strong class="ab-org__name">' . esc_html( $name ) . '</strong><span class="ab-org__kurz">' . esc_html( $kurz ) . '</span><span class="ab-btn-reihe">';
			echo ab_seo_button( $mitglied, $p['mitglied'], 'sekundaer' ) . ab_seo_button( $spende, $mitglied ? $p['spenden'] : $p['unterstuetzen'], 'spende' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in ab_seo_button.
			echo '</span></li>';
		}
		echo '</ul>' . wp_kses_post( $args['after_widget'] );
	}

	public function form( $instance ) {
		$titel = isset( $instance['titel'] ) ? $instance['titel'] : '';
		$nur   = isset( $instance['nur'] ) ? $instance['nur'] : '';
		echo '<p><label>' . esc_html__( 'Title (empty = default)', '1ab-seo' ) . '<input class="widefat" name="' . esc_attr( $this->get_field_name( 'titel' ) ) . '" value="' . esc_attr( $titel ) . '"></label></p>';
		echo '<p><label>' . esc_html__( 'Only these (keys, comma separated; empty = all)', '1ab-seo' ) . '<input class="widefat" name="' . esc_attr( $this->get_field_name( 'nur' ) ) . '" value="' . esc_attr( $nur ) . '"></label></p>';
		echo '<p class="description">' . esc_html( implode( ', ', array_keys( ab_seo_profil()['orgs'] ) ) ) . '</p>';
	}

	public function update( $neu, $alt ) {
		return array(
			'titel' => sanitize_text_field( isset( $neu['titel'] ) ? $neu['titel'] : '' ),
			'nur'   => preg_replace( '/[^a-z0-9,\- ]/', '', strtolower( isset( $neu['nur'] ) ? $neu['nur'] : '' ) ),
		);
	}
}

/**
 * Social-Links (YouTube, Schwesterseite).
 */
class AB_SEO_Widget_Social extends WP_Widget {
	public function __construct() {
		parent::__construct( 'ab_social', __( 'Social links', '1ab-seo' ), array( 'description' => __( 'YouTube channel and sister site.', '1ab-seo' ), 'classname' => 'ab-widget ab-widget--social' ) );
	}

	public function widget( $args, $instance ) {
		$p     = ab_seo_profil();
		$titel = ! empty( $instance['titel'] ) ? $instance['titel'] : $p['fuss_unterstuetzen'];
		$links = ab_seo_social_links();
		if ( ! $links ) {
			return;
		}
		echo wp_kses_post( $args['before_widget'] );
		echo wp_kses_post( $args['before_title'] ) . esc_html( $titel ) . wp_kses_post( $args['after_title'] );
		echo '<ul class="ab-social">';
		foreach ( $links as $l ) {
			echo '<li><a href="' . esc_url( $l['url'] ) . '" rel="noopener me" target="_blank">' . esc_html( $l['name'] ) . '</a></li>';
		}
		echo '</ul>' . wp_kses_post( $args['after_widget'] );
	}

	public function form( $instance ) {
		$titel = isset( $instance['titel'] ) ? $instance['titel'] : '';
		echo '<p><label>' . esc_html__( 'Title', '1ab-seo' ) . '<input class="widefat" name="' . esc_attr( $this->get_field_name( 'titel' ) ) . '" value="' . esc_attr( $titel ) . '"></label></p>';
	}

	public function update( $neu, $alt ) {
		return array( 'titel' => sanitize_text_field( isset( $neu['titel'] ) ? $neu['titel'] : '' ) );
	}
}

/**
 * Social-Profile der Seite (für Widget und Schema-Eigenschaft sameAs).
 * Weitere Adressen kommen aus der Option „ab_seo_social“ (eine Adresse je Zeile; Format: Name|URL).
 *
 * @return array
 */
function ab_seo_social_links() {
	$p     = ab_seo_profil();
	$links = array();
	if ( ! empty( $p['youtube'] ) ) {
		$links[] = array( 'name' => $p['youtube_name'], 'url' => $p['youtube'] );
	}
	if ( ! empty( $p['schwester'] ) ) {
		$links[] = array( 'name' => $p['schwester_name'], 'url' => $p['schwester'] );
	}
	$extra = (string) get_option( 'ab_seo_social', '' );
	foreach ( preg_split( '/\R/', $extra ) as $zeile ) {
		$teile = array_map( 'trim', explode( '|', $zeile, 2 ) );
		if ( 2 === count( $teile ) && filter_var( $teile[1], FILTER_VALIDATE_URL ) ) {
			$links[] = array( 'name' => $teile[0], 'url' => $teile[1] );
		}
	}
	return $links;
}

add_action(
	'widgets_init',
	function () {
		register_widget( 'AB_SEO_Widget_Affiliate' );
		register_widget( 'AB_SEO_Widget_Natur' );
		register_widget( 'AB_SEO_Widget_Social' );
	}
);
