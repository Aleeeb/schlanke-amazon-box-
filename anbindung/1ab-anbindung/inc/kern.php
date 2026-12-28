<?php
/**
 * Gemeinsames: Tabellen, Schalter, eigenes Konto, Sperre, Protokoll.
 *
 * @package AB_ANB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Tabellenname. @param string $n „zugang“ oder „protokoll“. */
function ab_anb_t( $n ) {
	global $wpdb;
	return $wpdb->prefix . 'ab_anb_' . $n;
}

/**
 * Stand des Tabellenaufbaus. Bei JEDER Änderung an den Spalten in ab_anb_tabellen() um 1 erhöhen,
 * sonst fehlen nach einem Update Spalten und bestehende Verbindungen gehen verloren.
 */
const AB_ANB_SCHEMA = '4';

/**
 * Nach einem Update: Tabellen ergänzen. Ein Update löst die Aktivierung nicht aus, deshalb diese Prüfung.
 * dbDelta ergänzt nur, vorhandene Zeilen (Verbindungen, Protokoll) bleiben.
 */
function ab_anb_schema_pruefen() {
	if ( AB_ANB_SCHEMA !== (string) get_option( 'ab_anb_schema', '' ) ) {
		ab_anb_tabellen();
	}
}

/** Tabellen anlegen oder ergänzen. */
function ab_anb_tabellen() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();
	dbDelta(
		'CREATE TABLE ' . ab_anb_t( 'zugang' ) . " (
  hash char(64) NOT NULL,
  art varchar(8) NOT NULL,
  familie char(32) NOT NULL,
  admin_id bigint(20) unsigned NOT NULL,
  client varchar(191) NOT NULL,
  umfang varchar(60) NOT NULL,
  challenge varchar(64) NOT NULL DEFAULT '',
  name varchar(60) NOT NULL DEFAULT '',
  ruecksprung varchar(120) NOT NULL DEFAULT '',
  ablauf bigint(20) unsigned NOT NULL,
  ende bigint(20) unsigned NOT NULL,
  benutzt bigint(20) unsigned NOT NULL DEFAULT 0,
  erstellt bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (hash),
  KEY familie (familie),
  KEY ende (ende)
) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . ab_anb_t( 'protokoll' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  zeit bigint(20) unsigned NOT NULL,
  familie char(32) NOT NULL DEFAULT '',
  was varchar(60) NOT NULL,
  objekt bigint(20) unsigned NOT NULL DEFAULT 0,
  schreibt tinyint(1) NOT NULL DEFAULT 0,
  ergebnis varchar(191) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY zeit (zeit)
) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . ab_anb_t( 'bild' ) . " (
  schluessel char(32) NOT NULL,
  daten longtext NOT NULL,
  name varchar(120) NOT NULL,
  titel varchar(300) NOT NULL DEFAULT '',
  alt varchar(255) NOT NULL DEFAULT '',
  quelle varchar(600) NOT NULL DEFAULT '',
  medium bigint(20) unsigned NOT NULL DEFAULT 0,
  zeit bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (schluessel)
) $c;"
	);

	dbDelta(
		'CREATE TABLE ' . ab_anb_t( 'aenderung' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  zeit bigint(20) unsigned NOT NULL,
  familie char(32) NOT NULL DEFAULT '',
  art varchar(20) NOT NULL,
  ziel varchar(191) NOT NULL DEFAULT '',
  vorher longtext NOT NULL,
  nachher char(64) NOT NULL DEFAULT '',
  zurueck tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY zeit (zeit)
) $c;"
	);

	// Nur als erledigt merken, wenn die neuen Spalten wirklich da sind; sonst beim nächsten Aufruf erneut.
	$vorher = $wpdb->suppress_errors( true );
	$da     = false !== $wpdb->query( 'SELECT name, ruecksprung FROM ' . ab_anb_t( 'zugang' ) . ' LIMIT 0' ) // phpcs:ignore
		&& false !== $wpdb->query( 'SELECT medium FROM ' . ab_anb_t( 'bild' ) . ' LIMIT 0' ) // phpcs:ignore
		&& false !== $wpdb->query( 'SELECT vorher FROM ' . ab_anb_t( 'aenderung' ) . ' LIMIT 0' ); // phpcs:ignore
	$wpdb->suppress_errors( $vorher );
	if ( $da ) {
		update_option( 'ab_anb_schema', AB_ANB_SCHEMA, false );
	}
}

/** Ist die Anbindung eingeschaltet? */
function ab_anb_an() {
	return '1' === (string) get_option( 'ab_anb_an', '0' );
}

/** Adresse der Schnittstelle (diese trägt man in Claude ein). */
function ab_anb_mcp_url() {
	return rest_url( '1ab-anbindung/v1/mcp' );
}

/** Nur über HTTPS. Ausnahme allein für lokale Tests (Umgebung „local“ UND Konstante). */
function ab_anb_sicher() {
	return is_ssl() || ( defined( 'AB_ANB_TEST_OHNE_HTTPS' ) && AB_ANB_TEST_OHNE_HTTPS && 'local' === wp_get_environment_type() );
}

/**
 * Eigenes Konto holen oder anlegen. Rechte: lesen, eigene Entwürfe. Kein Veröffentlichen, kein Löschen, keine Uploads.
 *
 * @param bool $anlegen Anlegen, falls es fehlt.
 * @return int Benutzer-ID oder 0.
 */
function ab_anb_konto( $anlegen = false ) {
	$id   = (int) get_option( 'ab_anb_konto', 0 );
	$user = $id ? get_userdata( $id ) : false;
	// Nur gültig, wenn die Rolle die einzige ist: ein aufgewertetes Konto wird nicht benutzt.
	if ( $user && array( AB_ANB_ROLLE ) === array_values( $user->roles ) ) {
		if ( ! $anlegen ) {
			return $id;
		}
	} elseif ( ! $anlegen || $user ) {
		return 0;
	}
	remove_role( AB_ANB_ROLLE );
	add_role(
		AB_ANB_ROLLE,
		'Claude (Anbindung)',
		array(
			'read'       => true,
			'edit_posts' => true,
			'edit_pages' => true,
		)
	);
	if ( $user ) {
		return $id;
	}
	$id = wp_insert_user(
		array(
			'user_login'   => 'claude-anbindung-' . strtolower( wp_generate_password( 6, false ) ),
			'user_pass'    => wp_generate_password( 64, true, true ),
			'display_name' => 'Claude (Anbindung)',
			'nickname'     => 'Claude (Anbindung)',
			'role'         => AB_ANB_ROLLE,
		)
	);
	if ( is_wp_error( $id ) ) {
		return 0;
	}
	update_option( 'ab_anb_konto', (int) $id, false );
	return (int) $id;
}

/** Alles sofort sperren: ausschalten und jeden Zugang löschen. */
function ab_anb_sperren() {
	global $wpdb;
	update_option( 'ab_anb_an', '0', false );
	$wpdb->query( 'DELETE FROM ' . ab_anb_t( 'zugang' ) ); // phpcs:ignore
	delete_option( 'ab_anb_verwalten' );
	$k = (int) get_option( 'ab_anb_konto', 0 );
	if ( $k && get_userdata( $k ) ) {
		wp_set_password( wp_generate_password( 64, true, true ), $k );
	}
}

/**
 * Protokollzeile. Es werden nie Inhalte oder Zugangsschlüssel gespeichert.
 */
function ab_anb_log( $was, $ergebnis = '', $objekt = 0, $schreibt = false, $familie = '' ) {
	global $wpdb;
	$wpdb->insert(
		ab_anb_t( 'protokoll' ),
		array(
			'zeit'     => time(),
			'familie'  => $familie,
			'was'      => mb_substr( $was, 0, 60 ),
			'objekt'   => (int) $objekt,
			'schreibt' => $schreibt ? 1 : 0,
			'ergebnis' => mb_substr( $ergebnis, 0, 190 ),
		)
	);
}

/** Abgelaufene Zugänge und altes Protokoll (über 90 Tage) entfernen. */
function ab_anb_aufraeumen() {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ab_anb_t( 'zugang' ) . ' WHERE ende < %d', time() ) ); // phpcs:ignore
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ab_anb_t( 'zugang' ) . " WHERE art IN ('code','zugriff') AND ablauf < %d", time() - DAY_IN_SECONDS ) ); // phpcs:ignore
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ab_anb_t( 'protokoll' ) . ' WHERE zeit < %d', time() - 90 * DAY_IN_SECONDS ) ); // phpcs:ignore
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ab_anb_t( 'aenderung' ) . ' WHERE zeit < %d', time() - 90 * DAY_IN_SECONDS ) ); // phpcs:ignore
}
