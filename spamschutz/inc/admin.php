<?php
/** Backend-Seite von 1AB Spamschutz: Übersicht, Vergleich mit Akismet, Protokoll, Training, Einstellungen, Datenschutz. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'admin_menu', function () {
	add_menu_page( '1AB Spamschutz', '1AB Spamschutz', 'manage_options', 'abspam', 'abspam_page', 'dashicons-shield', '58.6' );
} );
add_filter( 'plugin_action_links_' . plugin_basename( ABSPAM_FILE ), function ( $l ) {
	array_unshift( $l, '<a href="' . esc_url( admin_url( 'admin.php?page=abspam' ) ) . '">Übersicht</a>' );
	return $l;
} );

function abspam_url( $tab = '', $extra = array() ) { return add_query_arg( array_merge( array( 'page' => 'abspam', 'tab' => $tab ), $extra ), admin_url( 'admin.php' ) ); }
function abspam_back( $tab, $msg ) { wp_safe_redirect( abspam_url( $tab, array( 'msg' => $msg ) ) ); exit; }
function abspam_guard( $nonce ) { if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Keine Berechtigung.' ); } check_admin_referer( $nonce ); }

/* ---------- Aktionen ---------- */
add_action( 'admin_post_abspam_save', function () {
	abspam_guard( 'abspam_save' );
	$d = abspam_defaults(); $p = wp_unslash( $_POST );
	$i = function ( $k, $min, $max ) use ( $p, $d ) { return isset( $p[ $k ] ) ? max( $min, min( $max, (int) $p[ $k ] ) ) : $d[ $k ]; };
	$o = array(
		'mode'          => isset( $p['mode'] ) && in_array( $p['mode'], array( 'off', 'observe', 'active' ), true ) ? $p['mode'] : 'observe',
		't_hold'        => $i( 't_hold', 5, 150 ), 't_spam' => $i( 't_spam', 10, 300 ), 'min_seconds' => $i( 'min_seconds', 0, 30 ),
		'rate_10'       => $i( 'rate_10', 1, 50 ), 'rate_60' => $i( 'rate_60', 1, 200 ),
		'bayes'         => empty( $p['bayes'] ) ? 0 : 1, 'learn_akismet' => empty( $p['learn_akismet'] ) ? 0 : 1, 'ip_rep' => empty( $p['ip_rep'] ) ? 0 : 1,
		'pings'         => empty( $p['pings'] ) ? 0 : 1, 'scripts_block' => empty( $p['scripts_block'] ) ? 0 : 1,
		'scripts_ok'    => isset( $p['scripts_ok'] ) ? preg_replace( '/[^a-z,]/', '', strtolower( (string) $p['scripts_ok'] ) ) : '',
		'words_extra'   => isset( $p['words_extra'] ) ? sanitize_textarea_field( $p['words_extra'] ) : '',
		'words_ignore'  => isset( $p['words_ignore'] ) ? sanitize_textarea_field( $p['words_ignore'] ) : '',
		'delete_days'   => $i( 'delete_days', 0, 365 ), 'log_days' => $i( 'log_days', 7, 365 ),
		'ip_header'     => isset( $p['ip_header'] ) && in_array( $p['ip_header'], array( '', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' ), true ) ? $p['ip_header'] : '',
		'purge'         => empty( $p['purge'] ) ? 0 : 1,
		'behavior'      => empty( $p['behavior'] ) ? 0 : 1, 'lob_hold' => empty( $p['lob_hold'] ) ? 0 : 1, 'mx_check' => empty( $p['mx_check'] ) ? 0 : 1,
		'url_mode'      => isset( $p['url_mode'] ) && in_array( $p['url_mode'], array( 'keep', 'werbung', 'alle' ), true ) ? $p['url_mode'] : 'keep',
	);
	$o = array_merge( abspam_options(), $o ); // Listen bleiben erhalten
	if ( $o['t_spam'] <= $o['t_hold'] ) { $o['t_spam'] = $o['t_hold'] + 10; }
	update_option( 'abspam_options', $o, true );
	abspam_back( 'einstellungen', 'saved' );
} );

add_action( 'admin_post_abspam_save_lists', function () {
	abspam_guard( 'abspam_save_lists' );
	$p = wp_unslash( $_POST ); $o = abspam_options();
	foreach ( array( 'block_list', 'allow_list' ) as $k ) {
		$lines = array();
		foreach ( preg_split( '~\R~', isset( $p[ $k ] ) ? (string) $p[ $k ] : '', -1, PREG_SPLIT_NO_EMPTY ) as $l ) { $l = trim( sanitize_text_field( $l ) ); if ( $l !== '' ) { $lines[] = $l; } }
		$o[ $k ] = implode( "\n", array_slice( $lines, 0, 1000 ) );
	}
	update_option( 'abspam_options', $o, true );
	abspam_back( 'listen', 'saved' );
} );

/** Einzelnen Kommentar aus der Ansicht „Aussortiert“ freigeben oder als Spam markieren (lernt dabei mit). */
add_action( 'admin_post_abspam_mark', function () {
	$id = isset( $_GET['c'] ) ? (int) $_GET['c'] : 0; $to = isset( $_GET['to'] ) && $_GET['to'] === 'spam' ? 'spam' : 'approve';
	if ( ! current_user_can( 'moderate_comments' ) ) { wp_die( 'Keine Berechtigung.' ); }
	check_admin_referer( 'abspam_mark_' . $id );
	if ( $id && get_comment( $id ) ) { wp_set_comment_status( $id, $to ); }
	wp_safe_redirect( isset( $_GET['back'] ) ? esc_url_raw( wp_unslash( $_GET['back'] ) ) : abspam_url( 'aussortiert' ) ); exit;
} );

add_action( 'admin_post_abspam_train', function () {
	abspam_guard( 'abspam_train' );
	global $wpdb; $start = microtime( true ); $done = (int) get_transient( 'abspam_train_n' );
	$sql = "SELECT c.comment_ID FROM {$wpdb->comments} c LEFT JOIN {$wpdb->commentmeta} m ON (m.comment_id = c.comment_ID AND m.meta_key = 'abspam_trained')
		WHERE m.meta_id IS NULL AND c.comment_type IN ('', 'comment') AND c.comment_approved IN ('1', 'spam') ORDER BY c.comment_ID DESC LIMIT 100";
	do {
		$ids = $wpdb->get_col( $sql );
		foreach ( (array) $ids as $id ) {
			$c = get_comment( (int) $id );
			if ( $c ) { abspam_learn( (int) $id, abspam_in_from_comment( $c ), $c->comment_approved === 'spam' ? 'spam' : 'ham' ); $done++; }
		}
	} while ( $ids && ( microtime( true ) - $start ) < 15 );
	set_transient( 'abspam_train_n', $done, HOUR_IN_SECONDS );
	if ( $ids ) { // noch nicht fertig: gleich weitermachen
		wp_safe_redirect( add_query_arg( array( 'action' => 'abspam_train', '_wpnonce' => wp_create_nonce( 'abspam_train' ) ), admin_url( 'admin-post.php' ) ) ); exit;
	}
	delete_transient( 'abspam_train_n' );
	wp_safe_redirect( abspam_url( 'training', array( 'msg' => 'trained', 'n' => $done ) ) ); exit;
} );

add_action( 'admin_post_abspam_export', function () {
	abspam_guard( 'abspam_export' );
	global $wpdb; $t = abspam_table( 'tokens' ); list( $ns, $nh ) = ( new ABSPAM_Store_DB() )->totals();
	$rows = $wpdb->get_results( "SELECT h, s, n FROM $t WHERE s + n >= 2 ORDER BY s + n DESC LIMIT 150000", ARRAY_N );
	$tok = array(); foreach ( (array) $rows as $r ) { $tok[ $r[0] ] = array( (int) $r[1], (int) $r[2] ); }
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="spamschutz-modell-' . gmdate( 'Y-m-d' ) . '.json"' );
	echo wp_json_encode( array( 'v' => 1, 'ns' => $ns, 'nh' => $nh, 't' => $tok ) ); exit;
} );

add_action( 'admin_post_abspam_import', function () {
	abspam_guard( 'abspam_import' );
	if ( empty( $_FILES['modell']['tmp_name'] ) || ! is_uploaded_file( $_FILES['modell']['tmp_name'] ) || (int) $_FILES['modell']['size'] > 12 * MB_IN_BYTES ) { abspam_back( 'training', 'importfail' ); }
	$j = json_decode( (string) file_get_contents( $_FILES['modell']['tmp_name'] ), true );
	if ( ! is_array( $j ) || ( isset( $j['v'] ) ? (int) $j['v'] : 0 ) !== 1 || empty( $j['t'] ) || ! is_array( $j['t'] ) ) { abspam_back( 'training', 'importfail' ); }
	$rows = array();
	foreach ( $j['t'] as $h => $r ) { if ( is_string( $h ) && preg_match( '/^[a-f0-9]{16}$/', $h ) && is_array( $r ) && count( $r ) === 2 ) { $rows[ $h ] = array( max( 0, (int) $r[0] ), max( 0, (int) $r[1] ) ); } }
	if ( ! $rows ) { abspam_back( 'training', 'importfail' ); }
	( new ABSPAM_Store_DB() )->merge( $rows, max( 0, (int) $j['ns'] ), max( 0, (int) $j['nh'] ) );
	abspam_back( 'training', 'imported' );
} );

add_action( 'admin_post_abspam_reset', function () {
	abspam_guard( 'abspam_reset' );
	global $wpdb;
	$wpdb->query( 'TRUNCATE TABLE ' . abspam_table( 'tokens' ) );
	update_option( 'abspam_ns', 0, false ); update_option( 'abspam_nh', 0, false );
	$wpdb->query( "DELETE FROM {$wpdb->commentmeta} WHERE meta_key = 'abspam_trained'" );
	abspam_back( 'training', 'reset' );
} );

/* ---------- Seite ---------- */
function abspam_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$tabs = array( 'uebersicht' => 'Übersicht', 'aussortiert' => 'Aussortiert', 'vergleich' => 'Vergleich mit Akismet', 'listen' => 'Sperr- und Erlaubnisliste', 'protokoll' => 'Protokoll', 'training' => 'Lernfilter', 'einstellungen' => 'Einstellungen', 'datenschutz' => 'Datenschutz' );
	$tab  = isset( $_GET['tab'] ) && isset( $tabs[ $_GET['tab'] ] ) ? $_GET['tab'] : 'uebersicht';
	echo '<div class="wrap"><h1>1AB Spamschutz <small style="font-weight:400;color:#666">Version ' . esc_html( ABSPAM_VER ) . '</small></h1><h2 class="nav-tab-wrapper">';
	foreach ( $tabs as $k => $v ) { echo '<a class="nav-tab' . ( $k === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( abspam_url( $k ) ) . '">' . esc_html( $v ) . '</a>'; }
	echo '</h2>';
	$msgs = array( 'saved' => 'Gespeichert.', 'trained' => 'Training abgeschlossen (%d Kommentare gelernt).', 'imported' => 'Modell importiert.', 'importfail' => 'Die Datei konnte nicht gelesen werden.', 'reset' => 'Lernfilter zurückgesetzt.' );
	if ( isset( $_GET['msg'] ) && isset( $msgs[ $_GET['msg'] ] ) ) { echo '<div class="notice notice-' . ( $_GET['msg'] === 'importfail' ? 'error' : 'success' ) . ' is-dismissible"><p>' . esc_html( sprintf( $msgs[ $_GET['msg'] ], isset( $_GET['n'] ) ? (int) $_GET['n'] : 0 ) ) . '</p></div>'; }
	if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && (string) abspam_opt( 'ip_header' ) === '' ) {
		echo '<div class="notice notice-warning inline"><p><strong>Diese Seite läuft hinter Cloudflare.</strong> Bitte unter <a href="' . esc_url( abspam_url( 'einstellungen' ) ) . '">Einstellungen</a> „Besucher-Adresse aus“ auf <em>Cloudflare</em> stellen. Sonst sehen alle Besucher gleich aus, und die Prüfung „viele Absendungen“ und „früherer Spam“ trifft die Falschen.</p></div>';
	}
	$mode = abspam_mode();
	$mt   = array( 'off' => 'AUS – es wird nichts geprüft.', 'observe' => 'BEOBACHTEN – das Plugin bewertet jeden neuen Kommentar und protokolliert es, greift aber nicht ein. Akismet (falls aktiv) entscheidet weiter.', 'active' => 'AKTIV – das Plugin entscheidet mit: Spam geht in den Spamordner, Verdächtiges in die Moderation.' );
	echo '<div class="notice notice-' . ( $mode === 'active' ? 'success' : 'info' ) . ' inline"><p><strong>Modus:</strong> ' . esc_html( $mt[ $mode ] ) . '</p></div>';
	$fn = 'abspam_tab_' . $tab; $fn();
	echo '</div>';
}

function abspam_akismet_active() { return defined( 'AKISMET_VERSION' ) || class_exists( 'Akismet' ); }

function abspam_tab_uebersicht() {
	global $wpdb; $t = abspam_table( 'log' ); $since = time() - 30 * DAY_IN_SECONDS;
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT decision, COUNT(*) c FROM $t WHERE ts > %d AND ctype IN ('comment','') GROUP BY decision", $since ), OBJECT_K );
	$n = function ( $k ) use ( $rows ) { return isset( $rows[ $k ] ) ? (int) $rows[ $k ]->c : 0; };
	$tot = $n( 'ham' ) + $n( 'hold' ) + $n( 'spam' );
	echo '<h2>Letzte 30 Tage</h2>';
	if ( ! $tot ) { echo '<p>Noch keine Kommentare geprüft. Sobald jemand kommentiert (oder ein Bot es versucht), erscheinen hier die Zahlen.</p>'; }
	else {
		echo '<table class="widefat striped" style="max-width:520px"><tbody>';
		echo '<tr><td>Geprüfte Kommentare</td><td><strong>' . $tot . '</strong></td></tr>';
		echo '<tr><td>Unauffällig</td><td>' . $n( 'ham' ) . '</td></tr><tr><td>Verdächtig (Moderation)</td><td>' . $n( 'hold' ) . '</td></tr><tr><td>Spam</td><td>' . $n( 'spam' ) . '</td></tr></tbody></table>';
	}
	list( $ns, $nh ) = ( new ABSPAM_Store_DB() )->totals();
	echo '<h2>Lernfilter</h2><p>Gelernt: <strong>' . (int) $ns . '</strong> Spam- und <strong>' . (int) $nh . '</strong> echte Kommentare. ';
	echo ( $ns < 50 || $nh < 15 ) ? 'Der Filter hat noch zu wenig Lernstoff und zählt nur zum Teil (ab 50 Spam- und 15 echten Kommentaren voll). Starte unter „Lernfilter“ das Training aus den vorhandenen Kommentaren.' : 'Der Filter zählt voll.';
	echo '</p>';
	echo '<h2>So geht es weiter</h2><ol><li>Modus <strong>Beobachten</strong> laufen lassen, solange Akismet noch aktiv ist (2–3 Wochen).</li><li>Unter „Vergleich mit Akismet“ prüfen, wie viel Spam das Plugin allein erkannt hätte und ob es echte Kommentare falsch eingestuft hätte.</li><li>Passt es, auf <strong>Aktiv</strong> stellen und Akismet danach deaktivieren.</li></ol>';
	if ( ! abspam_akismet_active() ) { echo '<p><em>Akismet ist auf dieser Seite nicht aktiv – ein Vergleich ist daher nicht möglich.</em></p>'; }
}

function abspam_tab_aussortiert() {
	global $wpdb; $t = abspam_table( 'log' ); $since = time() - 30 * DAY_IN_SECONDS;
	$f = isset( $_GET['f'] ) && in_array( $_GET['f'], array( 'spam', 'hold', 'akismet' ), true ) ? $_GET['f'] : 'spam';
	$where = array( 'spam' => "decision = 'spam'", 'hold' => "decision = 'hold'", 'akismet' => "( akismet = 1 OR fin = 'spam' )" );
	$lab = array( 'spam' => 'Vom Plugin als Spam bewertet', 'hold' => 'Vom Plugin als verdächtig bewertet', 'akismet' => 'Im Spamordner / von Akismet als Spam markiert' );
	echo '<p>Hier kannst du durchsehen, was in den letzten 30 Tagen aussortiert wurde, und Fehlentscheidungen mit einem Klick korrigieren. Das Plugin lernt aus deinem Klick. Im Beobachtungsmodus ist nichts davon wirklich blockiert worden; es zeigt, was das Plugin getan <em>hätte</em>.</p><p>';
	foreach ( $lab as $k => $v ) { echo '<a class="button' . ( $k === $f ? ' button-primary' : '' ) . '" href="' . esc_url( abspam_url( 'aussortiert', array( 'f' => $k ) ) ) . '">' . esc_html( $v ) . '</a> '; }
	echo '</p>';
	$per = 40; $pg = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 );
	$cnt = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE ts > %d AND ctype IN ('comment','') AND " . $where[ $f ], $since ) );
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE ts > %d AND ctype IN ('comment','') AND " . $where[ $f ] . " ORDER BY id DESC LIMIT %d OFFSET %d", $since, $per, ( $pg - 1 ) * $per ), ARRAY_A );
	if ( ! $rows ) { echo '<p><strong>Nichts in dieser Ansicht.</strong></p>'; return; }
	$st = array( 'approved' => 'freigegeben', 'hold' => 'wartet', 'spam' => 'Spam', 'trash' => 'Papierkorb', '' => '' );
	echo '<p>' . (int) $cnt . ' Einträge.</p><table class="widefat striped"><thead><tr><th style="width:90px">Datum</th><th>Kommentar</th><th style="width:60px">Punkte</th><th>Gründe</th><th style="width:150px">Status / Aktion</th></tr></thead><tbody>';
	$back = abspam_url( 'aussortiert', array( 'f' => $f, 'paged' => $pg ) );
	foreach ( $rows as $x ) {
		$id = (int) $x['comment_id']; $c = $id ? get_comment( $id ) : null;
		if ( $c ) {
			$body = '<strong>' . esc_html( $c->comment_author ) . '</strong> <span style="color:#666">' . esc_html( $c->comment_author_email ) . '</span><br>' . esc_html( wp_trim_words( wp_strip_all_tags( $c->comment_content ), 45 ) ) . ' <a href="' . esc_url( admin_url( 'comment.php?action=editcomment&c=' . $id ) ) . '">ansehen</a>';
			$cur = (string) $c->comment_approved; $cur = $cur === '1' ? 'approved' : ( $cur === '0' ? 'hold' : $cur );
			$act = '';
			if ( $cur !== 'approved' ) { $act .= '<a class="button button-small" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=abspam_mark&to=approve&c=' . $id . '&back=' . rawurlencode( $back ) ), 'abspam_mark_' . $id ) ) . '">Kein Spam – freigeben</a> '; }
			if ( $cur !== 'spam' ) { $act .= '<a class="button button-small" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=abspam_mark&to=spam&c=' . $id . '&back=' . rawurlencode( $back ) ), 'abspam_mark_' . $id ) ) . '">Spam</a>'; }
			$stat = esc_html( isset( $st[ $cur ] ) ? $st[ $cur ] : $cur ) . '<br>' . $act;
		} else { $body = '(gelöscht)'; $stat = '–'; }
		echo '<tr><td>' . esc_html( wp_date( 'd.m. H:i', (int) $x['ts'] ) ) . '</td><td>' . $body . '</td><td>' . (int) $x['score'] . '</td><td style="font-size:12px">' . esc_html( $x['reasons'] ) . ( $x['akismet'] !== null ? '<br><em>Akismet: ' . ( (int) $x['akismet'] ? 'Spam' : 'kein Spam' ) . '</em>' : '' ) . '</td><td>' . $stat . '</td></tr>';
	}
	echo '</tbody></table>';
	if ( $cnt > $per ) {
		echo '<p>';
		if ( $pg > 1 ) { echo '<a class="button" href="' . esc_url( abspam_url( 'aussortiert', array( 'f' => $f, 'paged' => $pg - 1 ) ) ) . '">← neuere</a> '; }
		if ( $pg * $per < $cnt ) { echo '<a class="button" href="' . esc_url( abspam_url( 'aussortiert', array( 'f' => $f, 'paged' => $pg + 1 ) ) ) . '">ältere →</a>'; }
		echo '</p>';
	}
}

function abspam_tab_listen() {
	$o = abspam_options();
	echo '<p>Eigene Listen, die immer Vorrang vor dem Bauchgefühl des Plugins haben. Eine Angabe je Zeile; mit <code>#</code> kannst du eine Notiz anhängen.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="abspam_save_lists">' . wp_nonce_field( 'abspam_save_lists', '_wpnonce', true, false );
	echo '<h2>Sperrliste (+100 Punkte = Spam)</h2><p class="description">Möglich: eine IP (<code>203.0.113.5</code>), ein Netz (<code>203.0.113.0/24</code>), eine E-Mail-Adresse (<code>spam@beispiel.de</code>), alle Adressen einer Domain (<code>@beispiel.de</code>) oder eine Domain, die im Kommentartext, in der Website-Angabe oder als E-Mail-Domain vorkommt (<code>beispiel.de</code>, gilt auch für Unterseiten wie <code>shop.beispiel.de</code>).</p><textarea name="block_list" rows="8" cols="60" class="large-text code">' . esc_textarea( $o['block_list'] ) . '</textarea>';
	echo '<h2>Erlaubnisliste (−60 Punkte)</h2><p class="description">Möglich: IP oder Netz, E-Mail-Adresse, <code>@domain</code>. Wichtig: E-Mail-Adressen kann jeder eintippen, auch ein Spammer. Darum nimmt die Erlaubnisliste nur Punkte ab und lässt eindeutigen Spam (z. B. ausgefülltes Falle-Feld) trotzdem nicht durch. Am sichersten ist eine IP.</p><textarea name="allow_list" rows="6" cols="60" class="large-text code">' . esc_textarea( $o['allow_list'] ) . '</textarea>';
	echo '<p><button class="button button-primary">Speichern</button></p></form>';
}

function abspam_tab_vergleich() {
	global $wpdb; $t = abspam_table( 'log' ); $since = time() - 90 * DAY_IN_SECONDS;
	echo '<p>Vergleich des Plugin-Urteils mit dem von Akismet für jeden Kommentar, den beide gesehen haben (letzte 90 Tage). Spam, den Akismet still verwirft, ohne ihn zu speichern, taucht hier nicht auf.</p>';
	$r = $wpdb->get_results( $wpdb->prepare( "SELECT decision, akismet, COUNT(*) c FROM $t WHERE ts > %d AND akismet IS NOT NULL AND ctype IN ('comment','') GROUP BY decision, akismet", $since ), ARRAY_A );
	$m = array();
	foreach ( (array) $r as $x ) { $m[ $x['decision'] ][ (int) $x['akismet'] ] = (int) $x['c']; }
	$v = function ( $d, $a ) use ( $m ) { return isset( $m[ $d ][ $a ] ) ? $m[ $d ][ $a ] : 0; };
	$aspam = $v( 'ham', 1 ) + $v( 'hold', 1 ) + $v( 'spam', 1 ); $aham = $v( 'ham', 0 ) + $v( 'hold', 0 ) + $v( 'spam', 0 );
	if ( $aspam + $aham === 0 ) { echo '<p>Noch keine Vergleichsdaten. Akismet muss aktiv sein und es müssen neue Kommentare eingegangen sein, seit dieses Plugin läuft.</p>'; return; }
	echo '<table class="widefat striped" style="max-width:640px"><thead><tr><th>Urteil dieses Plugins</th><th>Akismet: Spam</th><th>Akismet: kein Spam</th></tr></thead><tbody>';
	foreach ( array( 'spam' => 'Spam', 'hold' => 'Verdächtig (Moderation)', 'ham' => 'Unauffällig' ) as $k => $lab ) { echo '<tr><td>' . esc_html( $lab ) . '</td><td>' . $v( $k, 1 ) . '</td><td>' . $v( $k, 0 ) . '</td></tr>'; }
	echo '<tr><td><strong>Summe</strong></td><td><strong>' . $aspam . '</strong></td><td><strong>' . $aham . '</strong></td></tr></tbody></table>';
	$caught = $aspam ? round( 100 * ( $v( 'spam', 1 ) + $v( 'hold', 1 ) ) / $aspam, 1 ) : 0; $full = $aspam ? round( 100 * $v( 'spam', 1 ) / $aspam, 1 ) : 0;
	$fp = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE ts > %d AND ctype IN ('comment','') AND decision = 'spam' AND fin = 'approved'", $since ) );
	echo '<h3>Kennzahlen</h3><ul><li>Von Akismets Spam hätte das Plugin <strong>' . $caught . ' %</strong> erkannt (davon ' . $full . ' % direkt als Spam, der Rest als „verdächtig“).</li>';
	echo '<li>Spam, den das Plugin durchgelassen hätte: <strong>' . $v( 'ham', 1 ) . '</strong></li>';
	echo '<li>Echte, von dir freigegebene Kommentare, die das Plugin als Spam eingestuft hätte: <strong>' . $fp . '</strong> (soll 0 sein)</li></ul>';
	$list = function ( $sql, $title ) use ( $wpdb ) {
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		echo '<h3>' . esc_html( $title ) . '</h3>';
		if ( ! $rows ) { echo '<p>Keine.</p>'; return; }
		echo '<table class="widefat striped"><thead><tr><th>Datum</th><th>Kommentar</th><th>Punkte</th><th>Gründe</th></tr></thead><tbody>';
		foreach ( $rows as $x ) {
			$c = (int) $x['comment_id'] ? get_comment( (int) $x['comment_id'] ) : null;
			$txt = $c ? wp_trim_words( wp_strip_all_tags( $c->comment_content ), 14 ) . ' (' . $c->comment_author . ')' : '(gelöscht)';
			echo '<tr><td>' . esc_html( wp_date( 'd.m. H:i', (int) $x['ts'] ) ) . '</td><td>' . ( $c ? '<a href="' . esc_url( admin_url( 'comment.php?action=editcomment&c=' . (int) $x['comment_id'] ) ) . '">' . esc_html( $txt ) . '</a>' : esc_html( $txt ) ) . '</td><td>' . (int) $x['score'] . '</td><td>' . esc_html( $x['reasons'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	};
	$list( $wpdb->prepare( "SELECT * FROM $t WHERE ts > %d AND ctype IN ('comment','') AND decision = 'spam' AND fin = 'approved' ORDER BY id DESC LIMIT 20", $since ), 'Falschalarme: echte Kommentare, die als Spam gegolten hätten' );
	$list( $wpdb->prepare( "SELECT * FROM $t WHERE ts > %d AND ctype IN ('comment','') AND decision = 'ham' AND akismet = 1 ORDER BY id DESC LIMIT 20", $since ), 'Durchgerutscht: Akismet erkannte Spam, das Plugin nicht' );
}

function abspam_tab_protokoll() {
	global $wpdb; $t = abspam_table( 'log' );
	$rows = $wpdb->get_results( "SELECT * FROM $t ORDER BY id DESC LIMIT 100", ARRAY_A );
	echo '<p>Die letzten 100 Bewertungen. Besucher werden nur als anonyme Kürzel gespeichert (siehe Datenschutz); hier werden sie nicht angezeigt.</p>';
	if ( ! $rows ) { echo '<p>Noch nichts protokolliert.</p>'; return; }
	$dl = array( 'ham' => 'unauffällig', 'hold' => 'verdächtig', 'spam' => 'Spam' ); $fl = array( 'approved' => 'freigegeben', 'hold' => 'wartet', 'spam' => 'Spam', 'trash' => 'Papierkorb', '' => '' );
	echo '<table class="widefat striped"><thead><tr><th>Datum</th><th>Art</th><th>Punkte</th><th>Urteil</th><th>Akismet</th><th>Aktuell</th><th>Gründe</th></tr></thead><tbody>';
	foreach ( $rows as $x ) {
		echo '<tr><td>' . esc_html( wp_date( 'd.m. H:i', (int) $x['ts'] ) ) . '</td><td>' . esc_html( $x['ctype'] ) . '</td><td>' . (int) $x['score'] . '</td><td>' . esc_html( isset( $dl[ $x['decision'] ] ) ? $dl[ $x['decision'] ] : $x['decision'] ) . '</td><td>' . ( $x['akismet'] === null ? '–' : ( (int) $x['akismet'] ? 'Spam' : 'kein Spam' ) ) . '</td><td>' . esc_html( isset( $fl[ $x['fin'] ] ) ? $fl[ $x['fin'] ] : $x['fin'] ) . '</td><td style="font-size:12px">' . esc_html( $x['reasons'] ) . '</td></tr>';
	}
	echo '</tbody></table>';
}

function abspam_tab_training() {
	global $wpdb; list( $ns, $nh ) = ( new ABSPAM_Store_DB() )->totals();
	$tok = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . abspam_table( 'tokens' ) );
	$todo = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} c LEFT JOIN {$wpdb->commentmeta} m ON (m.comment_id = c.comment_ID AND m.meta_key = 'abspam_trained') WHERE m.meta_id IS NULL AND c.comment_type IN ('', 'comment') AND c.comment_approved IN ('1', 'spam')" );
	echo '<p>Der Lernfilter erkennt Spam an Wörtern, Wortpaaren, Link-Zielen und Mustern. Er lernt <strong>nur lokal</strong> auf dieser Seite, aus (1) deinen Klicks „Spam“ / „Kein Spam“ / „Freigeben“, (2) dem Urteil „Spam“ von Akismet, solange Akismet läuft, und (3) dem Training aus vorhandenen Kommentaren. Gespeichert werden nur Kürzel der Merkmale und Zähler, keine Texte.</p>';
	echo '<table class="widefat striped" style="max-width:520px"><tbody><tr><td>Gelernte Spam-Kommentare</td><td>' . (int) $ns . '</td></tr><tr><td>Gelernte echte Kommentare</td><td>' . (int) $nh . '</td></tr><tr><td>Gespeicherte Merkmale</td><td>' . $tok . '</td></tr><tr><td>Vorhandene Kommentare, noch nicht gelernt</td><td>' . $todo . '</td></tr></tbody></table>';
	echo '<h3>Training aus vorhandenen Kommentaren</h3><p>Freigegebene Kommentare zählen als „echt“, Kommentare im Spamordner als „Spam“ (der Spamordner enthält meist nur die letzten Tage). Bei vielen Kommentaren läuft die Seite mehrfach selbst weiter; bitte warten.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="abspam_train">' . wp_nonce_field( 'abspam_train', '_wpnonce', true, false ) . '<p><button class="button button-primary"' . ( $todo ? '' : ' disabled' ) . '>Jetzt trainieren</button></p></form>';
	echo '<h3>Modell exportieren / importieren</h3><p>Damit lässt sich ein trainierter Filter auf eine neue Seite übertragen (zum Beispiel eine frisch gestartete Seite). Importierte Zahlen werden zu den vorhandenen addiert. Die Datei enthält nur Kürzel und Zähler.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline"><input type="hidden" name="action" value="abspam_export">' . wp_nonce_field( 'abspam_export', '_wpnonce', true, false ) . '<button class="button">Modell herunterladen</button></form> ';
	echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline"><input type="hidden" name="action" value="abspam_import">' . wp_nonce_field( 'abspam_import', '_wpnonce', true, false ) . '<input type="file" name="modell" accept=".json"> <button class="button">Importieren</button></form>';
	echo '<h3>Zurücksetzen</h3><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'Den gesamten Lernfilter dieser Seite wirklich zurücksetzen?\')"><input type="hidden" name="action" value="abspam_reset">' . wp_nonce_field( 'abspam_reset', '_wpnonce', true, false ) . '<button class="button">Lernfilter zurücksetzen</button></form>';
}

function abspam_tab_einstellungen() {
	$o = abspam_options();
	$chk = function ( $k, $lab, $hint = '' ) use ( $o ) { return '<tr><th scope="row">' . esc_html( $lab ) . '</th><td><label><input type="checkbox" name="' . esc_attr( $k ) . '" value="1"' . checked( ! empty( $o[ $k ] ), true, false ) . '> aktiv</label>' . ( $hint ? '<p class="description">' . esc_html( $hint ) . '</p>' : '' ) . '</td></tr>'; };
	$num = function ( $k, $lab, $hint = '' ) use ( $o ) { return '<tr><th scope="row"><label for="' . esc_attr( $k ) . '">' . esc_html( $lab ) . '</label></th><td><input type="number" id="' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" value="' . (int) $o[ $k ] . '" class="small-text">' . ( $hint ? '<p class="description">' . esc_html( $hint ) . '</p>' : '' ) . '</td></tr>'; };
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="abspam_save">' . wp_nonce_field( 'abspam_save', '_wpnonce', true, false ) . '<table class="form-table"><tbody>';
	echo '<tr><th scope="row">Modus</th><td>';
	foreach ( array( 'off' => 'Aus', 'observe' => 'Beobachten (nur messen, nicht eingreifen)', 'active' => 'Aktiv (Spam aussortieren)' ) as $k => $lab ) { echo '<label style="display:block"><input type="radio" name="mode" value="' . esc_attr( $k ) . '"' . checked( $o['mode'], $k, false ) . '> ' . esc_html( $lab ) . '</label>'; }
	echo '</td></tr>';
	echo $num( 't_hold', 'Schwelle „verdächtig“', 'Ab dieser Punktzahl kommt ein Kommentar in die Moderation. Standard 30.' );
	echo $num( 't_spam', 'Schwelle „Spam“', 'Ab dieser Punktzahl kommt er in den Spamordner. Standard 60. Je höher, desto weniger Falschalarme, aber mehr Durchrutscher.' );
	echo $chk( 'lob_hold', 'Lob-Spam zurückhalten', 'Allgemeines Lob mit Floskel und leerem, sehr kurzem oder werblichem Namen kommt in die Moderation, auch im Modus „Beobachten“. Nie direkt in den Spamordner.' );
	echo $chk( 'bayes', 'Lernfilter', 'Bewertet Wörter und Muster nach dem, was er gelernt hat (bis ±70 Punkte).' );
	echo $chk( 'learn_akismet', 'Von Akismet lernen', 'Solange Akismet läuft, lernt der Filter dessen Urteil „Spam“ mit.' );
	echo $chk( 'ip_rep', 'Vorgeschichte beachten', 'Besucher/E-Mail-Absender mit früherem Spam werden strenger bewertet; schon einmal freigegebene E-Mail-Absender milder.' );
	echo $num( 'min_seconds', 'Mindestzeit bis zum Absenden (Sekunden)', 'Schneller abgeschickte Kommentare sind meist Bots.' );
	echo $num( 'rate_10', 'Absendungen je 10 Minuten', 'Mehr als so viele vom selben Besucher sind verdächtig.' );
	echo $num( 'rate_60', 'Absendungen je Stunde' );
	echo $chk( 'pings', 'Pingbacks/Trackbacks annehmen', 'Standard aus: Sie gelten sonst als Spam.' );
	echo $chk( 'scripts_block', 'Fremde Schriften verdächtig', 'Kommentare überwiegend in kyrillischer, chinesischer, arabischer … Schrift bekommen Punkte.' );
	echo '<tr><th scope="row"><label for="scripts_ok">Erlaubte Schriften</label></th><td><input type="text" id="scripts_ok" name="scripts_ok" value="' . esc_attr( $o['scripts_ok'] ) . '" class="regular-text"><p class="description">Kommagetrennt, zum Beispiel <code>cyrillic,greek</code>. Möglich: cyrillic, greek, arabic, hebrew, cjk, thai, indic.</p></td></tr>';
	echo '<tr><th scope="row"><label for="words_extra">Eigene Spam-Wörter</label></th><td><textarea id="words_extra" name="words_extra" rows="4" cols="40">' . esc_textarea( $o['words_extra'] ) . '</textarea><p class="description">Eines je Zeile (Wörter oder Wortgruppen). Jeder Treffer gibt +20 Punkte.</p></td></tr>';
	echo '<tr><th scope="row"><label for="words_ignore">Eingebaute Wörter ignorieren</label></th><td><textarea id="words_ignore" name="words_ignore" rows="3" cols="40">' . esc_textarea( $o['words_ignore'] ) . '</textarea><p class="description">Eines je Zeile, genau wie in der eingebauten Liste (siehe Gründe im Protokoll).</p></td></tr>';
	echo $num( 'delete_days', 'Spam löschen nach (Tagen)', '0 = nie löschen. Akismet löscht Spam nach 15 Tagen; dieses Plugin tut es genauso.' );
	echo $num( 'log_days', 'Protokoll aufbewahren (Tage)', 'Enthält nur anonyme Kürzel. 7 bis 365.' );
	echo '<tr><th scope="row"><label for="ip_header">Besucher-Adresse aus</label></th><td><select id="ip_header" name="ip_header">';
	foreach ( array( '' => 'Normal (REMOTE_ADDR)', 'HTTP_CF_CONNECTING_IP' => 'Cloudflare', 'HTTP_X_FORWARDED_FOR' => 'Weiterleitung (X-Forwarded-For)', 'HTTP_X_REAL_IP' => 'X-Real-IP' ) as $k => $lab ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $o['ip_header'], $k, false ) . '>' . esc_html( $lab ) . '</option>'; }
	echo '</select><p class="description">Nur ändern, wenn die Seite hinter Cloudflare oder einem Proxy läuft – sonst sehen alle Besucher gleich aus.</p></td></tr>';
	echo $chk( 'behavior', 'Verhalten im Formular mitbewerten', 'Kommentare, bei denen weder Mausbewegung, Berührung, Scrollen noch Tastendruck registriert wurde, bekommen +20 Punkte. Nur Punkte, nie ein harter Ausschluss: wer per Tastatur, Sprachsteuerung oder Screenreader kommentiert, wird nicht ausgesperrt.' );
	echo $chk( 'mx_check', 'E-Mail-Domain auf Mailserver prüfen', 'Fragt beim Absenden per DNS ab, ob die Domain der E-Mail-Adresse des Kommentators überhaupt einen Mailserver hat (+25 Punkte, wenn nicht). Es geht nur um die Adresse des Kommentators, nicht um deine eigenen Domains; Weiterleitungen funktionieren weiterhin, weil der Weiterleitungsdienst Mailserver-Einträge hat. Standard aus.' );
	echo '<tr><th scope="row">Website-Angabe im Kommentar</th><td>';
	foreach ( array( 'keep' => 'Unverändert lassen', 'werbung' => 'Website entfernen, wenn Name und Webadresse übereinstimmen (Name wird dann durch „Gast“ ersetzt, wenn er selbst eine Webadresse ist)', 'alle' => 'Feld „Website“ im Formular ausblenden und nie speichern' ) as $k => $lab ) { echo '<label style="display:block"><input type="radio" name="url_mode" value="' . esc_attr( $k ) . '"' . checked( $o['url_mode'], $k, false ) . '> ' . esc_html( $lab ) . '</label>'; }
	echo '<p class="description">Greift auch im Beobachtungsmodus, weil es unabhängig vom Spam-Urteil ist. Angemeldete Moderatoren sind ausgenommen.</p></td></tr>';
	echo $chk( 'purge', 'Beim Löschen des Plugins alles entfernen', 'Tabellen, Einstellungen und Lernstand werden dann mit gelöscht.' );
	echo '</tbody></table><p><button class="button button-primary">Speichern</button></p></form>';
}

function abspam_tab_datenschutz() {
	$txt = "Spamschutz für Kommentare\n\nZum Schutz vor Spam prüfen wir eingereichte Kommentare automatisch auf unserem eigenen Server. Dabei werden Name, E-Mail-Adresse, angegebene Webseite, Kommentartext, Browser-Kennung (User-Agent), Sprache des Browsers und die Zeit bis zum Absenden ausgewertet. Es werden keine Daten an externe Dienste übermittelt.\n\nFür die Erkennung wiederholter Absendungen speichern wir die IP-Adresse und die E-Mail-Adresse nur in verschlüsselter, nicht umkehrbarer Form (Hash) zusammen mit dem Ergebnis der Prüfung für höchstens " . (int) abspam_opt( 'log_days' ) . " Tage. Rechtsgrundlage ist unser berechtigtes Interesse am Schutz der Webseite vor Spam und Missbrauch (Art. 6 Abs. 1 lit. f DSGVO).\n\nDie im Kommentarformular eingegebenen Daten selbst speichert WordPress wie gewohnt zusammen mit dem Kommentar.";
	echo '<h2>Was das Plugin speichert</h2><ul style="list-style:disc;margin-left:24px"><li>Im <strong>Protokoll</strong> (höchstens ' . (int) abspam_opt( 'log_days' ) . ' Tage): Zeit, Punktzahl, Urteil, die Gründe und drei anonyme Kürzel (Besucher, E-Mail, Text). Die Kürzel sind mit einem geheimen Schlüssel dieser Seite gebildet und lassen sich nicht zurückrechnen.</li><li>Im <strong>Lernfilter</strong>: nur Kürzel von Wörtern/Mustern mit Zählern, keine Texte.</li><li>Beim Kommentar selbst: Punktzahl und Gründe (Kommentar-Metadaten).</li><li><strong>Keine</strong> Verbindung zu externen Diensten, keine Cookies, kein Tracking.</li></ul>';
	echo '<h2>Textbaustein für die Datenschutzerklärung</h2><p>Zum Kopieren. Das ist ein Vorschlag, keine Rechtsberatung; bitte an die eigene Erklärung anpassen. Wird Akismet weiter betrieben, braucht es zusätzlich dessen Hinweis.</p>';
	echo '<textarea readonly rows="14" style="width:100%;max-width:900px" onclick="this.select()">' . esc_textarea( $txt ) . '</textarea>';
}

/* ---------- Dashboard-Widget ---------- */
add_action( 'wp_dashboard_setup', function () {
	if ( ! current_user_can( 'moderate_comments' ) || abspam_mode() === 'off' ) { return; }
	wp_add_dashboard_widget( 'abspam_widget', '1AB Spamschutz', 'abspam_widget' );
} );
function abspam_widget() {
	global $wpdb; $t = abspam_table( 'log' ); $since = time() - 7 * DAY_IN_SECONDS;
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT decision, COUNT(*) c FROM $t WHERE ts > %d AND ctype IN ('comment','') GROUP BY decision", $since ), OBJECT_K );
	$n = function ( $k ) use ( $rows ) { return isset( $rows[ $k ] ) ? (int) $rows[ $k ]->c : 0; };
	$mt = array( 'observe' => 'Beobachten', 'active' => 'Aktiv' ); $mode = abspam_mode();
	echo '<p>Letzte 7 Tage (Modus: <strong>' . esc_html( isset( $mt[ $mode ] ) ? $mt[ $mode ] : $mode ) . '</strong>): <strong>' . ( $n( 'ham' ) + $n( 'hold' ) + $n( 'spam' ) ) . '</strong> geprüft, <strong>' . $n( 'spam' ) . '</strong> Spam, <strong>' . $n( 'hold' ) . '</strong> verdächtig.</p>';
	$fp = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE ts > %d AND ctype IN ('comment','') AND decision = 'spam' AND fin = 'approved'", time() - 90 * DAY_IN_SECONDS ) );
	if ( $fp > 0 ) { echo '<p style="color:#b32d2e"><strong>' . $fp . '</strong> von dir freigegebene(r) Kommentar(e) hätte(n) als Spam gegolten. <a href="' . esc_url( abspam_url( 'vergleich' ) ) . '">Ansehen</a></p>'; }
	echo '<p><a href="' . esc_url( abspam_url( 'aussortiert' ) ) . '">Aussortierte Kommentare ansehen</a> · <a href="' . esc_url( abspam_url( 'uebersicht' ) ) . '">Übersicht</a></p>';
}
