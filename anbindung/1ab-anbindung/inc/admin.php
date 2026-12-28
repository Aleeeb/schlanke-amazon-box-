<?php
/**
 * Einstellungsseite: Einstellungen > 1AB Anbindung.
 *
 * @package AB_ANB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_menu',
	static function () {
		add_options_page( '1AB Anbindung', '1AB Anbindung', 'manage_options', '1ab-anbindung', 'ab_anb_seite' );
	}
);

add_action(
	'admin_post_ab_anb_schalter',
	static function () {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) { // phpcs:ignore
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ab_anb_schalter' );
		$was  = isset( $_POST['was'] ) ? sanitize_key( wp_unslash( $_POST['was'] ) ) : '';
		$wer  = wp_get_current_user()->user_login;
		$info = '';
		if ( 'an' === $was ) {
			ab_anb_tabellen();
			if ( ! ab_anb_sicher() ) {
				$info = 'https';
			} elseif ( '' === (string) get_option( 'permalink_structure' ) ) {
				$info = 'permalinks';
			} elseif ( ! ab_anb_konto( true ) ) {
				$info = 'konto';
			} else {
				if ( '' === (string) get_option( 'ab_anb_client', '' ) ) {
					update_option( 'ab_anb_client', 'claude-' . bin2hex( random_bytes( 16 ) ), false );
				}
				update_option( 'ab_anb_an', '1', false );
				ab_anb_log( 'Eingeschaltet', $wer );
				$info = 'an';
			}
		} elseif ( 'aus' === $was ) {
			ab_anb_sperren();
			ab_anb_log( 'Gesperrt, alle Zugänge gelöscht', $wer );
			$info = 'aus';
		} elseif ( 'offen_an' === $was || 'offen_aus' === $was ) {
			update_option( 'ab_anb_offen', 'offen_an' === $was ? '1' : '0', false );
			ab_anb_log( 'offen_an' === $was ? 'Fremde Kennungen erlaubt' : 'Nur eigene Kennung', $wer );
			$info = 'offen';
		} elseif ( ( 'bild_ja' === $was || 'bild_nein' === $was ) && isset( $_POST['familie'] ) ) {
			global $wpdb;
			$b = sanitize_key( wp_unslash( $_POST['familie'] ) );
			if ( 'bild_ja' === $was ) {
				$info = ab_anb_bild_freigeben( $b ) ? 'bild_ja' : 'bild_fehler';
			} else {
				$wpdb->delete( ab_anb_t( 'bild' ), array( 'schluessel' => $b, 'medium' => 0 ) );
				ab_anb_log( 'Bild verworfen', $wer );
				$info = 'bild_nein';
			}
		} elseif ( 'verwalten_an' === $was ) {
			// Mehr Rechte nur mit Passwort, wie beim Verbinden.
			$pw = isset( $_POST['ab_anb_pw'] ) && is_string( $_POST['ab_anb_pw'] ) ? wp_unslash( $_POST['ab_anb_pw'] ) : ''; // phpcs:ignore
			$f  = isset( $_POST['familie'] ) ? sanitize_key( wp_unslash( $_POST['familie'] ) ) : '';
			if ( '' === $pw || ! wp_check_password( $pw, wp_get_current_user()->user_pass, get_current_user_id() ) ) {
				ab_anb_log( 'Schreiben nicht erlaubt', 'Passwort falsch' );
				$info = 'passwort';
			} else {
				global $wpdb;
				$alle = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT familie FROM ' . ab_anb_t( 'zugang' ) . " WHERE art = 'erneuern' AND ende > %d", time() ) ); // phpcs:ignore
				foreach ( $alle as $x ) {
					if ( 'alle' === $f || $x === $f ) {
						ab_anb_freigeben( $x, true );
						ab_anb_log( 'Schreiben erlaubt', $wer, 0, false, $x );
					}
				}
				$info = 'verwalten';
			}
		} elseif ( 'verwalten_aus' === $was && isset( $_POST['familie'] ) ) {
			$f = sanitize_key( wp_unslash( $_POST['familie'] ) );
			ab_anb_freigeben( $f, false );
			ab_anb_log( 'Schreiben entzogen', $wer, 0, false, $f );
			$info = 'entzogen';
		} elseif ( 'zurueck' === $was && isset( $_POST['familie'] ) ) {
			// Das Rückgängigmachen läuft wie in der Schnittstelle, angemeldet ist hier der Administrator.
			$r    = ab_anb_zuruecknehmen( (int) $_POST['familie'] );
			$info = is_wp_error( $r ) ? 'zurueck_fehler' : 'zurueck';
			ab_anb_log( 'Änderung zurückgenommen', is_wp_error( $r ) ? 'Fehler: ' . $r->get_error_message() : $wer, (int) $_POST['familie'] );
		} elseif ( 'trennen' === $was && isset( $_POST['familie'] ) ) {
			$f = sanitize_key( wp_unslash( $_POST['familie'] ) );
			ab_anb_familie_loeschen( $f );
			ab_anb_log( 'Verbindung getrennt', $wer, 0, false, $f );
			$info = 'getrennt';
		}
		wp_safe_redirect( admin_url( 'options-general.php?page=1ab-anbindung&info=' . $info ) );
		exit;
	}
);

function ab_anb_knopf( $was, $text, $klasse, $familie = '' ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:8px"><input type="hidden" name="action" value="ab_anb_schalter"><input type="hidden" name="was" value="' . esc_attr( $was ) . '">';
	if ( '' !== $familie ) {
		echo '<input type="hidden" name="familie" value="' . esc_attr( $familie ) . '">';
	}
	wp_nonce_field( 'ab_anb_schalter' );
	echo '<button class="button ' . esc_attr( $klasse ) . '">' . esc_html( $text ) . '</button></form>';
}

function ab_anb_seite() {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	ab_anb_aufraeumen();
	$texte = array(
		'an'         => 'Eingeschaltet. Jetzt die Adresse in Claude oder ChatGPT eintragen.',
		'aus'        => 'Gesperrt. Alle Zugänge sind gelöscht.',
		'getrennt'   => 'Die Verbindung ist getrennt.',
		'verwalten'  => 'Schreiben ist erlaubt. Die neuen Werkzeuge erscheinen in Claude oder ChatGPT beim nächsten neuen Gespräch.',
		'entzogen'   => 'Schreiben ist wieder aus. Lesen und Entwürfe bleiben wie beim Verbinden.',
		'passwort'   => 'Das Passwort stimmt nicht. Nichts geändert.',
		'zurueck'    => 'Die Änderung ist zurückgenommen.',
		'zurueck_fehler' => 'Nicht zurückgenommen: Dort wurde seitdem noch etwas geändert.',
		'bild_ja'    => 'Das Bild ist freigegeben und liegt in der Mediathek.',
		'bild_nein'  => 'Das Bild ist verworfen.',
		'bild_fehler' => 'Das Bild konnte nicht gespeichert werden.',
		'offen'      => 'Die Einstellung zur Client-Kennung ist gespeichert.',
		'https'      => 'Nicht eingeschaltet: Die Seite läuft hier nicht über HTTPS.',
		'permalinks' => 'Nicht eingeschaltet: Bitte zuerst sprechende Permalinks einstellen.',
		'konto'      => 'Nicht eingeschaltet: Das Konto „Claude“ fehlt oder hat andere Rechte bekommen. Bitte das Konto prüfen.',
	);
	$info  = isset( $_GET['info'] ) ? sanitize_key( wp_unslash( $_GET['info'] ) ) : ''; // phpcs:ignore
	$an    = ab_anb_an();
	echo '<div class="wrap"><h1>1AB Anbindung</h1>';
	if ( isset( $texte[ $info ] ) ) {
		echo '<div class="notice notice-' . ( in_array( $info, array( 'an', 'aus', 'getrennt', 'offen', 'bild_ja', 'bild_nein', 'verwalten', 'entzogen', 'zurueck' ), true ) ? 'success' : 'error' ) . '"><p>' . esc_html( $texte[ $info ] ) . '</p></div>';
	}
	echo '<p>Verbindet diese Website mit Claude und ChatGPT. Ohne weitere Erlaubnis können sie lesen, eigene Entwürfe anlegen und Bilder hochladen (erst nach Freigabe öffentlich). Mit „Schreiben erlauben“ dürfen sie auch veröffentlichen, Gestaltung und Einstellungen der eigenen Plugins ändern. Löschen, Benutzer, fremde Plugins, Code, Schlüssel und Passwörter bleiben immer gesperrt.</p>';
	echo '<h2>' . ( $an ? 'Eingeschaltet' : 'Ausgeschaltet' ) . '</h2><p>';
	if ( $an ) {
		ab_anb_knopf( 'aus', 'Zugang sofort sperren', 'button-primary' );
	} else {
		ab_anb_knopf( 'an', 'Einschalten', 'button-primary' );
	}
	echo '</p>';
	if ( $an ) {
		echo '<h2>In Claude oder ChatGPT eintragen</h2><table class="form-table"><tr><th>Adresse</th><td><input class="large-text code" readonly value="' . esc_attr( ab_anb_mcp_url() ) . '"></td></tr>';
		echo '<tr><th>Client-ID (in Claude unter erweiterten Einstellungen eintragen)</th><td><input class="large-text code" readonly value="' . esc_attr( (string) get_option( 'ab_anb_client', '' ) ) . '"><p class="description">Ein Client-Geheimnis gibt es nicht, das Feld bleibt leer.</p></td></tr></table>';
		$offen = '1' === (string) get_option( 'ab_anb_offen', '0' );
		echo '<p>' . ( $offen ? 'Auch Kennungen von claude.ai sind zugelassen (weniger sicher).' : 'Zugelassen ist nur die Client-ID oben (sicher). ChatGPT und Claude melden sich damit automatisch an.' ) . ' ';
		ab_anb_knopf( $offen ? 'offen_aus' : 'offen_an', $offen ? 'Nur diese Client-ID zulassen' : 'Auch claude.ai-Kennungen zulassen', '' );
		echo '</p>';
	}
	$fam = $wpdb->get_results( $wpdb->prepare( 'SELECT familie, MIN(erstellt) erstellt, MAX(erstellt) zuletzt, MAX(ende) ende, MAX(umfang) umfang, MAX(admin_id) admin_id, MAX(name) name FROM ' . ab_anb_t( 'zugang' ) . " WHERE art = 'erneuern' AND ende > %d GROUP BY familie ORDER BY erstellt DESC LIMIT 50", time() ) ); // phpcs:ignore
	$bilder = $wpdb->get_results( 'SELECT schluessel, name, quelle FROM ' . ab_anb_t( 'bild' ) . ' WHERE medium = 0 ORDER BY zeit DESC' ); // phpcs:ignore
	if ( $bilder ) {
		echo '<h2>Bilder, die auf Freigabe warten</h2><table class="widefat striped"><tbody>';
		foreach ( $bilder as $b ) {
			echo '<tr><td><img src="' . esc_url( ab_anb_bild_adresse( $b->schluessel ) ) . '" alt="" style="max-width:220px;height:auto"></td><td>' . esc_html( $b->name ) . '<br>' . esc_html( $b->quelle ) . '</td><td>';
			ab_anb_knopf( 'bild_ja', 'Freigeben', 'button-primary', $b->schluessel );
			ab_anb_knopf( 'bild_nein', 'Verwerfen', '', $b->schluessel );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '<h2>Verbindungen</h2>';
	if ( ! $fam ) {
		echo '<p>Keine.</p>';
	} else {
		echo '<form id="ab-anb-pw" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ab_anb_schalter"><input type="hidden" name="was" value="verwalten_an">';
		wp_nonce_field( 'ab_anb_schalter' );
		echo '<p><label>Dein Passwort (nur zum Erlauben): <input type="password" name="ab_anb_pw" autocomplete="current-password"></label> <button class="button button-primary" name="familie" value="alle">Schreiben für alle Verbindungen erlauben</button></p></form>';
		echo '<table class="widefat striped"><thead><tr><th>Name</th><th>Zuletzt erneuert</th><th>Erlaubt von</th><th>Umfang</th><th>Endet</th><th></th></tr></thead><tbody>';
		foreach ( $fam as $f ) {
			$u = get_userdata( (int) $f->admin_id );
			echo '<tr><td>' . esc_html( (string) $f->name ) . '</td><td>' . esc_html( wp_date( 'd.m.Y H:i', (int) $f->zuletzt ) ) . '</td><td>' . esc_html( $u ? $u->user_login : '–' ) . '</td><td>' . esc_html( ab_anb_verwaltet( $f->familie ) ? 'Alles verwalten' : ( 'lesen entwurf' === $f->umfang ? 'Lesen, Entwürfe, Bilder' : 'Nur lesen' ) ) . '</td><td>' . esc_html( wp_date( 'd.m.Y', (int) $f->ende ) ) . '</td><td>';
			if ( ab_anb_verwaltet( $f->familie ) ) {
				ab_anb_knopf( 'verwalten_aus', 'Schreiben entziehen', '', $f->familie );
			} else {
				echo '<button class="button" form="ab-anb-pw" name="familie" value="' . esc_attr( $f->familie ) . '" style="margin-right:8px">Schreiben erlauben</button>';
			}
			ab_anb_knopf( 'trennen', 'Trennen', '', $f->familie );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}
	$aend = ab_anb_aenderungen( 50 );
	if ( $aend ) {
		echo '<h2>Änderungen (letzte 50)</h2><table class="widefat striped"><thead><tr><th>Nr.</th><th>Zeit</th><th>Art</th><th>Ziel</th><th></th></tr></thead><tbody>';
		foreach ( $aend as $x ) {
			echo '<tr><td>' . (int) $x->id . '</td><td>' . esc_html( wp_date( 'd.m.Y H:i', (int) $x->zeit ) ) . '</td><td>' . esc_html( $x->art ) . '</td><td>' . esc_html( $x->ziel ) . '</td><td>';
			if ( (int) $x->zurueck ) {
				echo 'zurückgenommen';
			} else {
				ab_anb_knopf( 'zurueck', 'Rückgängig', '', (string) $x->id );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}
	$log = $wpdb->get_results( 'SELECT * FROM ' . ab_anb_t( 'protokoll' ) . ' ORDER BY id DESC LIMIT 100' ); // phpcs:ignore
	echo '<h2>Protokoll (letzte 100, 90 Tage gespeichert)</h2><table class="widefat striped"><thead><tr><th>Zeit</th><th>Was</th><th>Inhalt</th><th>Ergebnis</th></tr></thead><tbody>';
	foreach ( (array) $log as $z ) {
		echo '<tr><td>' . esc_html( wp_date( 'd.m.Y H:i:s', (int) $z->zeit ) ) . '</td><td>' . esc_html( $z->was ) . '</td><td>' . ( $z->objekt ? (int) $z->objekt : '' ) . '</td><td>' . esc_html( $z->ergebnis ) . '</td></tr>';
	}
	echo '</tbody></table></div>';
}
