<?php
/* 1AB Speed – Modul Rechenaufwand (ab 0.10.0, standardmäßig AUS).
   Misst stichprobenartig (jede N-te PHP-Anfrage, Standard 1 von 10), was eine Anfrage den Server kostet:
   Laufzeit, CPU-Zeit, Arbeitsspeicher-Spitze, Datenbankabfragen. Getrennt nach Art (Besucher, Suchmaschinen/Bots, Admin, Ajax, Cron, REST).
   Wichtig: Nur Anfragen, die PHP überhaupt erreichen, werden gezählt. Was Cloudflare/Varnish aus dem Cache ausliefert, kostet den Server nichts
   und taucht hier nicht auf. Sinkt die Zahl der Besucher-Seitenaufrufe in PHP, wirkt der Cache.
   Eigener Aufwand: ein einziger Datenbank-Schreibvorgang bei jeder N-ten Anfrage (kein Autoload). Ohne Schalter: null. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function abcost_cfg() {
	$o = get_option( 'abcost_cfg', array() );
	$o = is_array( $o ) ? $o : array();
	return array(
		'on'     => empty( $o['on'] ) ? 0 : 1,
		'sample' => max( 1, min( 1000, isset( $o['sample'] ) ? (int) $o['sample'] : 10 ) ),
		'days'   => max( 7, min( 90, isset( $o['days'] ) ? (int) $o['days'] : 35 ) ),
	);
}

function abcost_kinds() {
	return array( 'visitor' => 'Besucher-Seiten', 'bot' => 'Suchmaschinen / Bots', 'login' => 'Angemeldete (Frontend)', 'admin' => 'Admin-Bereich', 'ajax' => 'Ajax', 'rest' => 'REST', 'cron' => 'Cron (Hintergrund)' );
}

/** Art der Anfrage aus einfachen Angaben (reine Funktion, testbar) */
function abcost_kind( $c ) {
	if ( ! empty( $c['cron'] ) ) { return 'cron'; }
	if ( ! empty( $c['ajax'] ) ) { return 'ajax'; }
	if ( ! empty( $c['rest'] ) ) { return 'rest'; }
	if ( ! empty( $c['admin'] ) ) { return 'admin'; }
	if ( ! empty( $c['login'] ) ) { return 'login'; }
	if ( preg_match( '/bot|crawl|spider|slurp|bingpreview|facebookexternalhit|monitor|uptime|python-requests|curl\/|wget|1AB-Speed/i', (string) ( $c['ua'] ?? '' ) ) ) { return 'bot'; }
	return 'visitor';
}

/** Adresse ohne Parameter, gekürzt */
function abcost_path( $uri ) {
	$p = (string) strtok( (string) $uri, '?#' );
	return substr( $p === '' ? '/' : $p, 0, 120 );
}

/** Messwert in die Tageswerte einrechnen: $d[tag][art] = array( n, ms, cpu, mem, q ) (Summen) */
function abcost_add( &$d, $day, $kind, $m ) {
	if ( ! isset( $d[ $day ][ $kind ] ) ) { $d[ $day ][ $kind ] = array( 0, 0, 0, 0, 0 ); }
	$r =& $d[ $day ][ $kind ];
	$r[0]++; $r[1] += (int) $m['ms']; $r[2] += (int) $m['cpu']; $r[3] += (int) $m['mem']; $r[4] += (int) $m['q'];
}
/** Teuerste Adressen (nur Besucher/Bots): $t[tag][pfad] = array( n, ms, cpu, q ); je Tag höchstens 60 Einträge */
function abcost_top_add( &$t, $day, $path, $m ) {
	if ( ! isset( $t[ $day ][ $path ] ) ) {
		if ( isset( $t[ $day ] ) && count( $t[ $day ] ) >= 60 ) {
			/* billigsten Eintrag verdrängen, wenn der neue teurer ist */
			$min = null; $mk = null;
			foreach ( $t[ $day ] as $k => $v ) { if ( $min === null || $v[2] < $min ) { $min = $v[2]; $mk = $k; } }
			if ( $mk === null || $min >= (int) $m['cpu'] ) { return; }
			unset( $t[ $day ][ $mk ] );
		}
		$t[ $day ][ $path ] = array( 0, 0, 0, 0 );
	}
	$r =& $t[ $day ][ $path ];
	$r[0]++; $r[1] += (int) $m['ms']; $r[2] += (int) $m['cpu']; $r[3] += (int) $m['q'];
}
/** Alte Tage entfernen */
function abcost_prune( &$d, $keep_days, $today_ts ) {
	$min = gmdate( 'Y-m-d', $today_ts - $keep_days * 86400 );
	foreach ( array_keys( $d ) as $k ) { if ( $k < $min ) { unset( $d[ $k ] ); } }
}
/** CPU-Zeit in Millisekunden aus getrusage-Feldern */
function abcost_cpu_ms( $ru ) {
	if ( ! is_array( $ru ) ) { return 0; }
	return (int) round( ( ( $ru['ru_utime.tv_sec'] ?? 0 ) * 1000000 + ( $ru['ru_utime.tv_usec'] ?? 0 ) + ( $ru['ru_stime.tv_sec'] ?? 0 ) * 1000000 + ( $ru['ru_stime.tv_usec'] ?? 0 ) ) / 1000 );
}

/* ---------- Messen ---------- */
$GLOBALS['abcost_base'] = null;
if ( function_exists( 'add_action' ) ) {
	add_action( 'plugins_loaded', function () {
		if ( defined( 'ABSPEED_OFF' ) && ABSPEED_OFF ) { return; }
		$c = abcost_cfg();
		if ( ! $c['on'] || ! function_exists( 'getrusage' ) ) { return; }
		if ( $c['sample'] > 1 && mt_rand( 1, $c['sample'] ) !== 1 ) { return; }
		$GLOBALS['abcost_base'] = array( 'cpu' => abcost_cpu_ms( getrusage() ), 't' => microtime( true ) );
		add_action( 'shutdown', 'abcost_finish', 9999 );
	}, 1 );
}
function abcost_finish() {
	$b = $GLOBALS['abcost_base'];
	if ( ! $b ) { return; }
	global $wpdb;
	$start = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : $b['t'];
	$m = array(
		'ms'  => (int) round( ( microtime( true ) - $start ) * 1000 ),
		'cpu' => max( 0, abcost_cpu_ms( getrusage() ) - $b['cpu'] ),
		'mem' => (int) round( memory_get_peak_usage( true ) / 1024 ),
		'q'   => isset( $wpdb->num_queries ) ? (int) $wpdb->num_queries : 0,
	);
	$kind = abcost_kind( array(
		'cron'  => function_exists( 'wp_doing_cron' ) && wp_doing_cron(),
		'ajax'  => function_exists( 'wp_doing_ajax' ) && wp_doing_ajax(),
		'rest'  => defined( 'REST_REQUEST' ) && REST_REQUEST,
		'admin' => function_exists( 'is_admin' ) && is_admin(),
		'login' => function_exists( 'is_user_logged_in' ) && is_user_logged_in(),
		'ua'    => isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '',
	) );
	$day = gmdate( 'Y-m-d' );
	$d = get_option( 'abcost_data', array() ); $d = is_array( $d ) ? $d : array();
	$t = get_option( 'abcost_top', array() ); $t = is_array( $t ) ? $t : array();
	$cfg = abcost_cfg();
	abcost_add( $d, $day, $kind, $m );
	if ( $kind === 'visitor' || $kind === 'bot' ) { abcost_top_add( $t, $day, abcost_path( isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '/' ), $m ); }
	abcost_prune( $d, $cfg['days'], time() ); abcost_prune( $t, 8, time() );
	update_option( 'abcost_data', $d, false );
	update_option( 'abcost_top', $t, false );
}

/* ---------- Anzeige ---------- */
function abcost_render() {
	$cfg = abcost_cfg();
	if ( ! empty( $_POST['abcost_save'] ) && check_admin_referer( 'abcost_save' ) ) {
		update_option( 'abcost_cfg', array( 'on' => empty( $_POST['abc_on'] ) ? 0 : 1, 'sample' => isset( $_POST['abc_n'] ) ? (int) $_POST['abc_n'] : 10, 'days' => isset( $_POST['abc_days'] ) ? (int) $_POST['abc_days'] : 35 ), false );
		$cfg = abcost_cfg();
		echo '<div class="notice notice-success"><p>Gespeichert.</p></div>';
	}
	if ( ! empty( $_POST['abcost_reset'] ) && check_admin_referer( 'abcost_save' ) ) {
		delete_option( 'abcost_data' ); delete_option( 'abcost_top' );
		echo '<div class="notice notice-success"><p>Messwerte gelöscht.</p></div>';
	}
	echo '<h2>Rechenaufwand</h2>';
	echo '<p>Zeigt, was die Seite den Server kostet (Laufzeit, CPU-Zeit, Arbeitsspeicher, Datenbankabfragen), getrennt nach Besuchern, Bots, Admin, Cron usw. Es wird nur <strong>jede ' . (int) $cfg['sample'] . '. Anfrage</strong> gemessen und nur, was PHP überhaupt erreicht. Aus dem Cache ausgelieferte Seiten kosten den Server nichts und tauchen hier nicht auf. Gute Zeichen sind also: wenige Besucher-Seiten in PHP, niedrige CPU-Zeit je Seite.</p>';
	echo '<form method="post">'; wp_nonce_field( 'abcost_save' );
	echo '<p><label><input type="checkbox" name="abc_on" value="1" ' . checked( $cfg['on'], 1, false ) . '> Messung einschalten</label> &nbsp; jede <input type="number" name="abc_n" min="1" max="1000" value="' . (int) $cfg['sample'] . '" class="small-text">. Anfrage messen (1 = alle) &nbsp; Werte aufbewahren: <input type="number" name="abc_days" min="7" max="90" value="' . (int) $cfg['days'] . '" class="small-text"> Tage</p>';
	echo '<p><button class="button button-primary" name="abcost_save" value="1">Speichern</button> <button class="button" name="abcost_reset" value="1" onclick="return confirm(\'Alle Messwerte löschen?\')">Messwerte löschen</button></p></form>';
	if ( ! $cfg['on'] ) { echo '<p><em>Die Messung ist aus.</em></p>'; }
	$d = get_option( 'abcost_data', array() ); $d = is_array( $d ) ? $d : array();
	if ( ! $d ) { echo '<p>Noch keine Messwerte.</p>'; return; }
	krsort( $d );
	$kinds = abcost_kinds();
	$N = $cfg['sample'];
	echo '<h3>Letzte Tage (Hochrechnung aus der Stichprobe, Zeiten in UTC-Tagen)</h3>';
	echo '<table class="widefat striped" style="max-width:1000px"><thead><tr><th>Tag</th><th>Art</th><th>Anfragen ca.</th><th>Ø Laufzeit</th><th>Ø CPU</th><th>CPU gesamt ca.</th><th>Ø Speicher</th><th>Ø DB-Abfragen</th></tr></thead><tbody>';
	$n = 0;
	foreach ( $d as $day => $arr ) {
		if ( ++$n > 14 ) { break; }
		foreach ( $kinds as $k => $label ) {
			if ( empty( $arr[ $k ] ) ) { continue; }
			$r = $arr[ $k ]; $c = max( 1, (int) $r[0] );
			echo '<tr><td>' . esc_html( $day ) . '</td><td>' . esc_html( $label ) . '</td><td>' . (int) ( $r[0] * $N ) . ' <small>(' . (int) $r[0] . ' gemessen)</small></td><td>' . (int) round( $r[1] / $c ) . ' ms</td><td>' . (int) round( $r[2] / $c ) . ' ms</td><td>' . esc_html( number_format_i18n( $r[2] * $N / 1000, 1 ) ) . ' s</td><td>' . esc_html( number_format_i18n( $r[3] / $c / 1024, 1 ) ) . ' MB</td><td>' . (int) round( $r[4] / $c ) . '</td></tr>';
		}
	}
	echo '</tbody></table>';
	$t = get_option( 'abcost_top', array() ); $t = is_array( $t ) ? $t : array();
	$sum = array();
	foreach ( $t as $day => $paths ) { foreach ( (array) $paths as $p => $v ) { if ( ! isset( $sum[ $p ] ) ) { $sum[ $p ] = array( 0, 0, 0, 0 ); } foreach ( array( 0, 1, 2, 3 ) as $i ) { $sum[ $p ][ $i ] += $v[ $i ]; } } }
	if ( $sum ) {
		uasort( $sum, function ( $a, $b ) { return $b[2] <=> $a[2]; } );
		echo '<h3>Teuerste Adressen (Besucher und Bots, letzte 7 Tage, nach CPU-Zeit gesamt)</h3><table class="widefat striped" style="max-width:1000px"><thead><tr><th>Adresse</th><th>gemessen</th><th>Ø Laufzeit</th><th>Ø CPU</th><th>Ø DB-Abfragen</th></tr></thead><tbody>';
		foreach ( array_slice( $sum, 0, 15, true ) as $p => $v ) { $c = max( 1, (int) $v[0] ); echo '<tr><td>' . esc_html( $p ) . '</td><td>' . (int) $v[0] . '</td><td>' . (int) round( $v[1] / $c ) . ' ms</td><td>' . (int) round( $v[2] / $c ) . ' ms</td><td>' . (int) round( $v[3] / $c ) . '</td></tr>'; }
		echo '</tbody></table>';
	}
	echo '<p class="description">CPU-Zeit stammt vom Betriebssystem (getrusage) und gilt für diese eine Anfrage. Hosting-Umgebungen, die das nicht melden, zeigen 0 ms; Laufzeit, Speicher und Abfragen funktionieren trotzdem.</p>';
}
