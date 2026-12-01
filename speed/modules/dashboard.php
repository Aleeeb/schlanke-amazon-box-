<?php
/* 1AB Speed – Modul Übersicht (Dashboard): zeigt beim Öffnen gleich, wie schnell die Seite ist.
   Quelle: die Messwerte der 1AB-Test-Statistik (Tabelle {prefix}mini_statistik, kind='time'), im Browser der Besucher gemessen.
   Nur lesen: dieses Modul schreibt nichts in die Datenbank und ändert nichts an der Seite. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* Messgrößen: Spalte => [Name, Einheit-Teiler, gut bis, schlecht ab, Format, Erklärung] */
function abdash_metrics() {
	return array(
		'lc' => array( 'Hauptinhalt sichtbar (LCP)', 2500, 4000, 's', 'Wie lange es dauert, bis das Wichtigste auf dem Bildschirm steht.' ),
		'tt' => array( 'Serverantwort (TTFB)', 800, 1800, 'ms', 'Wie schnell der Server die Seite losschickt.' ),
		'ip' => array( 'Reaktion auf Klick (INP)', 200, 500, 'ms', 'Wie schnell die Seite auf Klicken und Tippen reagiert.' ),
		'cl' => array( 'Springende Seite (CLS)', 100, 250, 'cls', 'Ob beim Laden Inhalte verrutschen (kleiner ist besser).' ),
		'fc' => array( 'Erstes Zeichen (FCP)', 1800, 3000, 's', 'Wann der Besucher das erste Mal etwas sieht.' ),
	);
}
function abdash_fmt( $v, $kind ) {
	if ( $v === null ) { return '–'; }
	if ( $kind === 's' ) { return number_format_i18n( $v / 1000, 1 ) . ' s'; }
	if ( $kind === 'cls' ) { return number_format_i18n( $v / 1000, 2 ); }
	return number_format_i18n( $v ) . ' ms';
}
function abdash_rate( $v, $good, $bad ) {
	if ( $v === null ) { return 'none'; }
	return $v <= $good ? 'good' : ( $v <= $bad ? 'mid' : 'bad' );
}
/* Quantil (0..1) einer Zahlenliste; null bei leerer Liste */
function abdash_q( $a, $q ) {
	$n = count( $a );
	if ( ! $n ) { return null; }
	sort( $a );
	$i = (int) ceil( $q * $n ) - 1;
	return $a[ max( 0, min( $n - 1, $i ) ) ];
}
function abdash_agg( $a, $mode ) {
	if ( ! count( $a ) ) { return null; }
	if ( $mode === 'avg' ) { return (int) round( array_sum( $a ) / count( $a ) ); }
	if ( $mode === 'p75' ) { return abdash_q( $a, 0.75 ); }
	return abdash_q( $a, 0.5 );
}

/* Messwerte lesen. Rückgabe: array( 'rows' => ..., 'sites' => ..., 'state' => ok|notable|empty ) */
function abdash_load( $days, $site ) {
	global $wpdb;
	$t = $wpdb->prefix . 'mini_statistik';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ) !== $t ) { return array( 'state' => 'notable', 'rows' => array(), 'sites' => array() ); }
	$from  = gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) );
	$sites = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT site FROM $t WHERE kind='time' AND tt > 0 AND day >= %s ORDER BY site LIMIT 50", $from ) );
	$sql   = "SELECT day, device, site, path, lc, cl, ip, tt, fc FROM $t WHERE kind='time' AND tt > 0 AND day >= %s";
	$args  = array( $from );
	if ( $site !== '' && in_array( $site, (array) $sites, true ) ) { $sql .= ' AND site = %s'; $args[] = $site; }
	$rows = $wpdb->get_results( $wpdb->prepare( $sql . ' LIMIT 60000', $args ) );
	return array( 'state' => $rows ? 'ok' : 'empty', 'rows' => (array) $rows, 'sites' => (array) $sites, 'from' => $from );
}

/* Verlaufsgrafik als SVG. $series: Tag => Wert|null */
function abdash_chart( $name, $kind, $good, $bad, $series ) {
	$W = 640; $H = 170; $L = 46; $R = 10; $T = 10; $B = 26;
	$vals = array_filter( $series, function ( $v ) { return $v !== null; } );
	if ( ! $vals ) { return '<p class="description">Noch keine Messwerte für ' . esc_html( $name ) . '.</p>'; }
	$max = max( max( $vals ), $bad * 1.15 );
	$n   = count( $series );
	$px  = function ( $i ) use ( $n, $L, $W, $R ) { return $n > 1 ? $L + $i * ( $W - $L - $R ) / ( $n - 1 ) : $L + ( $W - $L - $R ) / 2; };
	$py  = function ( $v ) use ( $max, $H, $T, $B ) { return $T + ( $H - $T - $B ) * ( 1 - $v / $max ); };
	$s   = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" width="100%" role="img" aria-label="Verlauf ' . esc_attr( $name ) . '" class="abd-svg">';
	$yg = $py( $good ); $yb = $py( $bad ); $y0 = $py( 0 ); $yt = $py( $max );
	$s .= '<rect x="' . $L . '" y="' . round( $yg, 1 ) . '" width="' . ( $W - $L - $R ) . '" height="' . round( $y0 - $yg, 1 ) . '" class="abd-bg-good"/>';
	$s .= '<rect x="' . $L . '" y="' . round( $yb, 1 ) . '" width="' . ( $W - $L - $R ) . '" height="' . round( $yg - $yb, 1 ) . '" class="abd-bg-mid"/>';
	$s .= '<rect x="' . $L . '" y="' . round( $yt, 1 ) . '" width="' . ( $W - $L - $R ) . '" height="' . round( $yb - $yt, 1 ) . '" class="abd-bg-bad"/>';
	$s .= '<text x="' . ( $L - 4 ) . '" y="' . round( $yg + 4, 1 ) . '" text-anchor="end" class="abd-t">' . esc_html( abdash_fmt( $good, $kind ) ) . '</text>';
	$s .= '<text x="' . ( $L - 4 ) . '" y="' . round( $yb + 4, 1 ) . '" text-anchor="end" class="abd-t">' . esc_html( abdash_fmt( $bad, $kind ) ) . '</text>';
	$days = array_keys( $series );
	$path = ''; $prev = false; $dots = '';
	foreach ( $days as $i => $d ) {
		$v = $series[ $d ];
		if ( $v === null ) { $prev = false; continue; }
		$x = round( $px( $i ), 1 ); $y = round( $py( $v ), 1 );
		$path .= ( $prev ? 'L' : 'M' ) . $x . ' ' . $y . ' ';
		$prev = true;
		$dots .= '<circle cx="' . $x . '" cy="' . $y . '" r="3.5" class="abd-dot"><title>' . esc_html( date_i18n( 'j. M', strtotime( $d ) ) . ': ' . abdash_fmt( $v, $kind ) ) . '</title></circle>';
	}
	$s .= '<path d="' . trim( $path ) . '" class="abd-line"/>' . $dots;
	$step = max( 1, (int) ceil( $n / 7 ) );
	foreach ( $days as $i => $d ) { if ( $i % $step === 0 || $i === $n - 1 ) { $s .= '<text x="' . round( $px( $i ), 1 ) . '" y="' . ( $H - 8 ) . '" text-anchor="middle" class="abd-t">' . esc_html( date_i18n( 'j.n.', strtotime( $d ) ) ) . '</text>'; } }
	return $s . '</svg>';
}

function abdash_render() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$days = isset( $_GET['tage'] ) ? (int) $_GET['tage'] : 30;
	if ( ! in_array( $days, array( 7, 30, 90 ), true ) ) { $days = 30; }
	$agg = isset( $_GET['wert'] ) ? sanitize_key( $_GET['wert'] ) : 'med';
	if ( ! in_array( $agg, array( 'med', 'avg', 'p75' ), true ) ) { $agg = 'med'; }
	$site = isset( $_GET['seite'] ) ? sanitize_text_field( wp_unslash( $_GET['seite'] ) ) : '';
	if ( $site === '' && isset( $GLOBALS['abdash_default_site'] ) ) { $site = $GLOBALS['abdash_default_site']; }
	$d = abdash_load( $days, $site );
	$m = abdash_metrics();

	echo '<style>.abd-card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:14px 16px;margin:0 0 16px;box-sizing:border-box}.abd-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin:0 0 16px}.abd-k{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:12px 14px;border-left-width:6px}.abd-k b{display:block;font-size:26px;line-height:1.2}.abd-k span{display:block;color:#50575e;font-size:12px}.abd-k em{font-style:normal;font-weight:600;font-size:12px}.abd-k.good{border-left-color:#2e7d32}.abd-k.mid{border-left-color:#e08a00}.abd-k.bad{border-left-color:#c62828}.abd-k.none{border-left-color:#8c8f94}.abd-k.good em{color:#1b5e20}.abd-k.mid em{color:#8a5100}.abd-k.bad em{color:#b71c1c}.abd-svg{max-width:760px;display:block}.abd-bg-good{fill:#e6f4e7}.abd-bg-mid{fill:#fff3dc}.abd-bg-bad{fill:#fde7e7}.abd-line{fill:none;stroke:#2271b1;stroke-width:2.2}.abd-dot{fill:#2271b1}.abd-t{font-size:10px;fill:#646970}.abd-two{display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:16px}.abd-pt{display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:6px;background:#8c8f94}.abd-pt.good{background:#2e7d32}.abd-pt.mid{background:#e08a00}.abd-pt.bad{background:#c62828}.abd-card h2{margin-top:0}.abd-tbl td,.abd-tbl th{padding:5px 8px}.abd-tbl .num{text-align:right}</style>';

	echo '<form method="get" style="margin:12px 0"><input type="hidden" name="page" value="abspeed">';
	echo 'Zeitraum <select name="tage">';
	foreach ( array( 7 => '7 Tage', 30 => '30 Tage', 90 => '90 Tage' ) as $k => $l ) { echo '<option value="' . $k . '"' . selected( $days, $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	echo '</select> &nbsp; Tageswert in den Verläufen <select name="wert">';
	foreach ( array( 'med' => 'Typischer Wert (Median)', 'avg' => 'Durchschnitt', 'p75' => '75-%-Wert (wie Google)' ) as $k => $l ) { echo '<option value="' . $k . '"' . selected( $agg, $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	echo '</select>';
	if ( count( $d['sites'] ) > 1 ) {
		echo ' &nbsp; Seite <select name="seite"><option value="">alle Seiten</option>';
		foreach ( $d['sites'] as $s ) { echo '<option value="' . esc_attr( $s ) . '"' . selected( $site, $s, false ) . '>' . esc_html( $s ) . '</option>'; }
		echo '</select>';
	}
	echo ' <button class="button">Anzeigen</button></form>';

	if ( $d['state'] === 'notable' ) {
		echo '<div class="abd-card"><p><strong>Hier liegen keine Besucher-Messwerte.</strong> Sie stehen in der 1AB-Test-Statistik. Auf dieser Seite sind sie nur da, wenn dort „Zahlen dieser Seite auch hier speichern“ eingeschaltet ist, sonst bei der Zentrale. Der Server-Check unter „Auswertung“ funktioniert trotzdem.</p></div>';
		return;
	}
	if ( $d['state'] === 'empty' ) {
		echo '<div class="abd-card"><p><strong>Noch keine Messwerte im gewählten Zeitraum.</strong> Sie kommen mit Besuchern, die mindestens eine Sekunde auf der Seite bleiben.</p></div>';
		return;
	}

	/* Werte je Messgröße und Tag sammeln; unmögliche Ausreißer (LCP/FCP über 30 s, z. B. Tab im Hintergrund) ignorieren */
	$cap = array( 'lc' => 30000, 'fc' => 30000, 'tt' => 30000, 'ip' => 10000, 'cl' => 60000 );
	$all = array(); $byday = array(); $dev = array(); $pages = array();
	foreach ( $m as $c => $x ) { $all[ $c ] = array(); }
	$n = count( $d['rows'] );
	foreach ( $d['rows'] as $r ) {
		foreach ( $m as $c => $x ) {
			$v = (int) $r->$c;
			if ( $c !== 'cl' && $v <= 0 ) { continue; } // 0 = nicht gemessen; beim CLS ist 0 ein guter Wert, aber nur zählbar wenn LCP da war
			if ( $c === 'cl' && (int) $r->lc <= 0 ) { continue; }
			if ( $v > $cap[ $c ] ) { continue; }
			$all[ $c ][] = $v;
			$byday[ $c ][ $r->day ][] = $v;
			if ( $c === 'lc' || $c === 'tt' ) { $dev[ $r->device ][ $c ][] = $v; }
		}
		if ( (int) $r->lc > 0 && (int) $r->lc <= $cap['lc'] ) { $pages[ $r->site . $r->path ][] = (int) $r->lc; }
	}

	/* Kennzahlen (75-%-Wert, wie Google) */
	$good_n = 0; $meas_n = 0;
	echo '<div class="abd-grid">';
	foreach ( $m as $c => $x ) {
		$v = abdash_q( $all[ $c ], 0.75 );
		$rt = abdash_rate( $v, $x[1], $x[2] );
		if ( $rt !== 'none' ) { $meas_n++; if ( $rt === 'good' ) { $good_n++; } }
		$lbl = array( 'good' => 'gut', 'mid' => 'verbesserungswürdig', 'bad' => 'schlecht', 'none' => 'keine Daten' );
		echo '<div class="abd-k ' . $rt . '" title="' . esc_attr( $x[4] ) . '"><span>' . esc_html( $x[0] ) . '</span><b>' . esc_html( abdash_fmt( $v, $x[3] ) ) . '</b><em>' . esc_html( $lbl[ $rt ] ) . '</em><span>' . count( $all[ $c ] ) . ' Messungen · gut bis ' . esc_html( abdash_fmt( $x[1], $x[3] ) ) . '</span></div>';
	}
	echo '</div>';
	$verdict = $meas_n ? ( $good_n === $meas_n ? 'Alle Messwerte sind im grünen Bereich.' : $good_n . ' von ' . $meas_n . ' Messwerten sind im grünen Bereich.' ) : '';
	if ( $verdict ) { echo '<p><strong>' . esc_html( $verdict ) . '</strong> <span class="description">Gezeigt wird der 75-%-Wert: So gut war es für 3 von 4 Besuchern mindestens (so bewertet Google). Auswertung von ' . (int) $n . ' Seitenaufrufen.</span></p>'; }

	/* Verläufe */
	$daylist = array();
	for ( $i = $days - 1; $i >= 0; $i-- ) { $daylist[] = gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ); }
	$aggname = array( 'med' => 'typischer Wert (Median)', 'avg' => 'Durchschnitt', 'p75' => '75-%-Wert' );
	echo '<div class="abd-two">';
	foreach ( array( 'lc', 'tt', 'ip', 'cl' ) as $c ) {
		$x = $m[ $c ]; $series = array();
		foreach ( $daylist as $dd ) { $series[ $dd ] = isset( $byday[ $c ][ $dd ] ) ? abdash_agg( $byday[ $c ][ $dd ], $agg ) : null; }
		echo '<div class="abd-card"><h2>Verlauf: ' . esc_html( $x[0] ) . '</h2><p class="description" style="margin-top:-6px">Pro Tag: ' . esc_html( $aggname[ $agg ] ) . '. Grün = gut, orange = verbesserungswürdig, rot = schlecht.</p>' . abdash_chart( $x[0], $x[3], $x[1], $x[2], $series ) . '</div>';
	}
	echo '</div>';

	/* Handy gegen Computer */
	$dn = array( 'mobil' => 'Handy', 'tablet' => 'Tablet', 'desktop' => 'Computer' );
	if ( $dev ) {
		echo '<div class="abd-card"><h2>Handy gegen Computer</h2><table class="widefat striped abd-tbl"><thead><tr><th>Gerät</th><th class="num">Messungen</th><th class="num">LCP (75 %)</th><th class="num">TTFB (75 %)</th></tr></thead><tbody>';
		foreach ( $dev as $k => $v ) {
			if ( $k === '' ) { continue; }
			$lc = isset( $v['lc'] ) ? abdash_q( $v['lc'], 0.75 ) : null; $tt = isset( $v['tt'] ) ? abdash_q( $v['tt'], 0.75 ) : null;
			echo '<tr><td>' . esc_html( isset( $dn[ $k ] ) ? $dn[ $k ] : $k ) . '</td><td class="num">' . count( isset( $v['tt'] ) ? $v['tt'] : array() ) . '</td><td class="num">' . esc_html( abdash_fmt( $lc, 's' ) ) . '</td><td class="num">' . esc_html( abdash_fmt( $tt, 'ms' ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/* Langsamste Seiten */
	$list = array();
	foreach ( $pages as $k => $v ) { if ( count( $v ) >= 3 ) { $list[ $k ] = array( count( $v ), abdash_q( $v, 0.75 ) ); } }
	uasort( $list, function ( $a, $b ) { return $b[1] <=> $a[1]; } );
	if ( $list ) {
		echo '<div class="abd-card"><h2>Langsamste Seiten <small>(mindestens 3 Messungen)</small></h2><table class="widefat striped abd-tbl"><thead><tr><th>Seite</th><th class="num">Messungen</th><th class="num">LCP (75 %)</th></tr></thead><tbody>';
		foreach ( array_slice( $list, 0, 8, true ) as $k => $v ) {
			$rt = abdash_rate( $v[1], 2500, 4000 );
			echo '<tr><td>' . esc_html( $k ) . '</td><td class="num">' . (int) $v[0] . '</td><td class="num">' . '<i class="abd-pt ' . $rt . '"></i>' . esc_html( abdash_fmt( $v[1], 's' ) . ( $rt === 'good' ? ' (gut)' : ( $rt === 'mid' ? ' (mittel)' : ' (schlecht)' ) ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
	echo '<p class="description">Gemessen im Browser echter Besucher (nicht jeder Browser liefert alle Werte: LCP und CLS nicht in Safari/Firefox, INP nur Chrome/Edge). Messungen mit unmöglichen Ausreißern (über 30 s, z. B. Tab im Hintergrund) werden hier ausgelassen. Server-Check: Reiter „Auswertung“.</p>';
}
