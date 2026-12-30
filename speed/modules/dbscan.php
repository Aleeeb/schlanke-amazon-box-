<?php
/* 1AB Speed – Modul Aufräumen (Datenbank-Scan): zeigt, was sich in der Datenbank angesammelt hat (Revisionen, abgelaufene
   Zwischenspeicher, Spam, verwaiste Einträge, Überreste alter Plugins) und löscht NUR einzeln auf Klick.
   Sicherheitsregeln: Der Scan liest nur. Jedes Löschen (außer abgelaufene Zwischenspeicher) ist gesperrt, solange es keine
   Datenbank-Sicherung der letzten 48 Stunden gibt. WordPress-eigene und eigene (1AB) Tabellen/Optionen sind nie löschbar.
   Tabellen und Optionen ohne passendes Plugin gelten nur als „möglicher Überrest“ und brauchen ein zusätzliches Häkchen. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'ABDB_FRESH', 48 * HOUR_IN_SECONDS );

/* ---------- Hilfsfunktionen (ohne Datenbank, gut testbar) ---------- */
function abdb_norm( $s ) { return preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $s ) ); }

function abdb_core_tables() {
	return array( 'commentmeta', 'comments', 'links', 'options', 'postmeta', 'posts', 'term_relationships', 'term_taxonomy', 'termmeta', 'terms', 'usermeta', 'users' );
}
/* Anfangswörter der eigenen (1AB) Optionen: nie löschbar */
function abdb_own_families() { return array( 'mini', 'ms', 'abspeed', 'abbk', 'abmon', 'abdb', 'ab1', 'sab', 'mindoflove', 'ab', 'abspam', 'abwarm', 'abcost', 'abseo', 'abanb' ); }
/* Von mehreren Plugins gemeinsam genutzte Bausteine (Action Scheduler, Freemius u. a.): nie löschbar */
function abdb_shared_keys() { return array( 'actionscheduler', 'fs', 'freemius', 'redux', 'kirki', 'carbon' ); }
function abdb_is_shared( $name ) {
	$n = abdb_norm( ltrim( (string) $name, '_' ) );
	$tok = abdb_norm( preg_split( '/[_\-]/', strtolower( ltrim( (string) $name, '_' ) ) )[0] );
	foreach ( abdb_shared_keys() as $k ) { if ( $tok === $k || strpos( $n, 'actionscheduler' ) === 0 ) { return true; } }
	return false;
}

/* Bekannte Kurznamen, unter denen Plugins ihre Tabellen/Optionen ablegen: Plugin-Ordner => Kürzel */
function abdb_aliases() {
	return array(
		'wordpress-seo' => array( 'yoast', 'wpseo' ), 'wp-optimize' => array( 'wpo', 'tm' ), 'code-snippets' => array( 'snippets' ),
		'akismet' => array( 'akismet' ), 'classic-editor' => array( 'classic' ), 'starbox' => array( 'sq', 'starbox', 'abh' ),
		'table-of-contents-plus' => array( 'toc' ), 'toc' => array( 'toc' ), 'webp-express' => array( 'webp' ), 'vgw-metis' => array( 'vgw', 'metis' ),
		'woocommerce' => array( 'wc', 'woocommerce', 'actionscheduler' ), 'wordfence' => array( 'wf' ), 'jetpack' => array( 'jetpack' ),
		'better-search-replace' => array( 'bsr' ), 'updraftplus' => array( 'updraft' ), 'disable-emojis' => array( 'disable' ),
	);
}

/* Schlüsselwörter eines installierten Plugins (aus Ordnername und Kürzeln) */
function abdb_plugin_keys( $slug ) {
	$keys = array();
	$n = abdb_norm( $slug );
	if ( strlen( $n ) >= 3 ) { $keys[] = $n; }
	$first = preg_split( '/[-_ ]/', strtolower( $slug ) );
	if ( $first && strlen( abdb_norm( $first[0] ) ) >= 3 ) { $keys[] = abdb_norm( $first[0] ); }
	$al = abdb_aliases();
	if ( isset( $al[ $slug ] ) ) { foreach ( $al[ $slug ] as $a ) { $keys[] = abdb_norm( $a ); } }
	return array_values( array_unique( array_filter( $keys ) ) );
}

/* Zu welchem installierten Plugin passt ein Name (Tabelle ohne Präfix, Options-Familie)? Rückgabe: Slug oder '' */
function abdb_match_plugin( $name, $slugs ) {
	$n = abdb_norm( $name );
	if ( $n === '' ) { return ''; }
	$tok = abdb_norm( preg_split( '/[_\-]/', strtolower( ltrim( (string) $name, '_' ) ) )[0] );
	foreach ( $slugs as $slug ) {
		foreach ( abdb_plugin_keys( $slug ) as $k ) {
			if ( strlen( $k ) >= 2 && strpos( $n, $k ) === 0 ) { return $slug; }
			if ( strlen( $tok ) >= 4 && strpos( $k, $tok ) === 0 ) { return $slug; }
		}
	}
	return '';
}
function abdb_is_own( $name ) {
	$n = abdb_norm( ltrim( (string) $name, '_' ) );
	foreach ( array( 'ministatistik', 'ab1', 'abspeed', 'abbk', 'abmon', 'abdb', 'sab', 'mindoflove', 'abspam', 'abanb', 'abwarm', 'abcost', 'abseo' ) as $k ) { if ( strpos( $n, $k ) === 0 ) { return true; } }
	return (bool) preg_match( '/^ms_/', (string) $name );
}

/* Tabelle bewerten. Rückgabe: array( 'kind' => core|own|plugin|unknown, 'plugin' => slug ) */
function abdb_classify_table( $table, $prefix, $slugs ) {
	if ( strpos( $table, $prefix ) !== 0 ) { return array( 'kind' => 'core', 'plugin' => '' ); } // fremde Tabelle (andere Seite in derselben DB): nie anfassen
	$r = substr( $table, strlen( $prefix ) );
	if ( in_array( $r, abdb_core_tables(), true ) ) { return array( 'kind' => 'core', 'plugin' => '' ); }
	if ( abdb_is_own( $r ) ) { return array( 'kind' => 'own', 'plugin' => '' ); }
	if ( abdb_is_shared( $r ) ) { return array( 'kind' => 'shared', 'plugin' => '' ); }
	$p = abdb_match_plugin( $r, $slugs );
	return $p !== '' ? array( 'kind' => 'plugin', 'plugin' => $p ) : array( 'kind' => 'unknown', 'plugin' => '' );
}

/* Familien (Namensanfänge) von Optionen, die WordPress selbst gehören: nie löschbar */
function abdb_core_option_families() {
	return array( 'siteurl', 'home', 'blogname', 'blogdescription', 'users', 'admin', 'start', 'show', 'default', 'comment', 'comments', 'page', 'posts', 'rss', 'thumbnail', 'medium', 'large', 'upload', 'uploads', 'permalink', 'category', 'tag', 'rewrite', 'gmt', 'timezone', 'date', 'time', 'links', 'embed', 'close', 'image', 'avatar', 'moderation', 'blacklist', 'disallowed', 'ping', 'html', 'mailserver', 'use', 'require', 'hack', 'blog', 'ping', 'template', 'stylesheet', 'current', 'sticky', 'widget', 'sidebars', 'theme', 'cron', 'active', 'uninstall', 'recently', 'fresh', 'db', 'initial', 'wp', 'wplang', 'auto', 'can', 'site', 'finished', 'secret', 'nonce', 'recovery', 'user', 'new', 'wpmu', 'enable', 'thread', 'moderation', 'comment', 'show', 'medium', 'large', 'admin', 'delete', 'transient', 'core', 'privacy', 'wp_attachment', 'fileupload', 'illegal', 'file', 'global', 'finish', 'link', 'update', 'format', 'gzipcompression', 'adminhash', 'ms' );
}
/* Option einer Familie zuordnen: Anfangswort bis zum ersten _ oder - */
function abdb_family( $opt ) {
	$o = ltrim( (string) $opt, '_' );
	$p = preg_split( '/[_\-]/', $o );
	return strtolower( (string) $p[0] );
}
function abdb_classify_family( $fam, $slugs ) {
	global $wpdb;
	if ( isset( $wpdb->base_prefix ) && $fam === strtolower( rtrim( (string) $wpdb->base_prefix, '_' ) ) ) { return array( 'kind' => 'core', 'plugin' => '' ); } // z. B. <Präfix>_user_roles
	if ( in_array( $fam, abdb_own_families(), true ) || abdb_is_own( $fam ) ) { return array( 'kind' => 'own', 'plugin' => '' ); }
	if ( abdb_is_shared( $fam ) ) { return array( 'kind' => 'shared', 'plugin' => '' ); }
	if ( in_array( $fam, abdb_core_option_families(), true ) ) { return array( 'kind' => 'core', 'plugin' => '' ); }
	$p = abdb_match_plugin( $fam, $slugs );
	return $p !== '' ? array( 'kind' => 'plugin', 'plugin' => $p ) : array( 'kind' => 'unknown', 'plugin' => '' );
}

/* Alter der neuesten Datenbank-Sicherung in Sekunden; null = keine bekannt */
function abdb_backup_age() {
	$best = 0;
	if ( function_exists( 'abbk_live_manifests' ) ) {
		foreach ( (array) abbk_live_manifests() as $m ) {
			if ( ! empty( $m['comps'] ) && in_array( 'db', (array) $m['comps'], true ) ) { $best = max( $best, (int) $m['created'] ); }
		}
	}
	$li = get_option( 'abbk_last_info', array() );
	if ( is_array( $li ) && ! empty( $li['created'] ) ) { $best = max( $best, (int) $li['created'] ); }
	return $best ? max( 0, time() - $best ) : null;
}
function abdb_backup_ok() { $a = abdb_backup_age(); return $a !== null && $a <= ABDB_FRESH; }

function abdb_installed_slugs() {
	if ( ! function_exists( 'get_plugins' ) ) { require_once ABSPATH . 'wp-admin/includes/plugin.php'; }
	$out = array();
	foreach ( array_keys( (array) get_plugins() ) as $f ) {
		$d = dirname( $f );
		$out[] = $d === '.' ? basename( $f, '.php' ) : $d;
	}
	/* Themes zählen mit (Theme-Einstellungen sind keine Überreste) */
	if ( function_exists( 'wp_get_themes' ) ) { foreach ( array_keys( (array) wp_get_themes() ) as $th ) { $out[] = $th; } }
	/* Must-Use-Plugins */
	if ( function_exists( 'get_mu_plugins' ) ) { foreach ( array_keys( (array) get_mu_plugins() ) as $f ) { $out[] = basename( $f, '.php' ); } }
	return array_values( array_unique( $out ) );
}

/* ---------- Scan (nur lesen) ---------- */
function abdb_scan() {
	global $wpdb;
	$now = time();
	$s   = array();
	$slugs = abdb_installed_slugs();
	$s['slugs'] = $slugs;
	// abgelaufene Zwischenspeicher (Transients)
	$s['transients'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE (option_name LIKE %s OR option_name LIKE %s) AND CAST(option_value AS UNSIGNED) < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', $wpdb->esc_like( '_site_transient_timeout_' ) . '%', $now ) );
	$s['transients_all'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_' ) . '%', $wpdb->esc_like( '_site_transient_' ) . '%' ) );
	$s['revisions'] = $wpdb->get_row( "SELECT COUNT(*) n, COALESCE(SUM(LENGTH(post_content)),0) b FROM {$wpdb->posts} WHERE post_type = 'revision'" );
	$s['autodrafts'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_modified < %s", gmdate( 'Y-m-d H:i:s', $now - 7 * DAY_IN_SECONDS ) ) );
	$s['spam'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved IN ('spam','trash')" );
	$s['orph_postmeta'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" );
	$s['orph_commentmeta'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL" );
	// Tabellen
	$s['tables'] = array();
	foreach ( (array) $wpdb->get_results( 'SHOW TABLE STATUS', ARRAY_A ) as $t ) {
		$name = $t['Name'];
		if ( strpos( $name, $wpdb->base_prefix ) !== 0 ) { continue; }
		$c = abdb_classify_table( $name, $wpdb->base_prefix, $slugs );
		$s['tables'][] = array( 'name' => $name, 'rows' => (int) $t['Rows'], 'size' => (int) $t['Data_length'] + (int) $t['Index_length'], 'free' => (int) $t['Data_free'], 'engine' => (string) $t['Engine'], 'kind' => $c['kind'], 'plugin' => $c['plugin'] );
	}
	// Optionen nach Familien
	$fam = array();
	foreach ( (array) $wpdb->get_results( "SELECT option_name, LENGTH(option_value) len, autoload FROM {$wpdb->options} WHERE option_name NOT LIKE '\\_transient\\_%' AND option_name NOT LIKE '\\_site\\_transient\\_%' LIMIT 30000" ) as $o ) {
		$f = abdb_family( $o->option_name );
		if ( ! isset( $fam[ $f ] ) ) { $fam[ $f ] = array( 'n' => 0, 'bytes' => 0, 'auto' => 0 ); }
		$fam[ $f ]['n']++; $fam[ $f ]['bytes'] += (int) $o->len;
		if ( in_array( $o->autoload, array( 'yes', 'on', 'auto', 'auto-on' ), true ) ) { $fam[ $f ]['auto'] += (int) $o->len; }
	}
	$rows = array();
	foreach ( $fam as $f => $v ) { $c = abdb_classify_family( $f, $slugs ); $rows[] = $v + array( 'name' => $f, 'kind' => $c['kind'], 'plugin' => $c['plugin'] ); }
	usort( $rows, function ( $a, $b ) { return $b['bytes'] <=> $a['bytes']; } );
	$s['families'] = $rows;
	return $s;
}

/* ---------- Aktionen (löschen, einzeln per Klick) ---------- */
function abdb_log( $msg ) {
	$l = get_option( 'abdb_log', array() );
	if ( ! is_array( $l ) ) { $l = array(); }
	array_unshift( $l, array( 't' => time(), 'm' => $msg ) );
	update_option( 'abdb_log', array_slice( $l, 0, 60 ), false );
}

/* Gibt array( ok, Meldung ) zurück. $p = POST-Daten. */
function abdb_do( $do, $target, $confirm ) {
	global $wpdb;
	$needs_backup = ! in_array( $do, array( 'transients', 'optimize' ), true );
	if ( $needs_backup && ! abdb_backup_ok() ) { return array( false, 'Gesperrt: Es gibt keine Datenbank-Sicherung der letzten 48 Stunden. Bitte zuerst unter „Sicherung“ eine anlegen.' ); }
	switch ( $do ) {
		case 'transients':
			$now = time(); $n = 0;
			$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE (option_name LIKE %s OR option_name LIKE %s) AND CAST(option_value AS UNSIGNED) < %d LIMIT 3000", $wpdb->esc_like( '_transient_timeout_' ) . '%', $wpdb->esc_like( '_site_transient_timeout_' ) . '%', $now ) );
			foreach ( (array) $names as $tn ) {
				$val = ( strpos( $tn, '_site_transient_timeout_' ) === 0 ) ? '_site_transient_' . substr( $tn, strlen( '_site_transient_timeout_' ) ) : '_transient_' . substr( $tn, strlen( '_transient_timeout_' ) );
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name IN (%s, %s)", $tn, $val ) ); $n++;
			}
			abdb_log( "Abgelaufene Zwischenspeicher gelöscht: $n" );
			return array( true, "$n abgelaufene Zwischenspeicher gelöscht." . ( $n >= 3000 ? ' Es sind noch mehr da, bitte nochmal klicken.' : '' ) );
		case 'revisions':
			$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'revision' LIMIT 500" ); $n = 0;
			foreach ( (array) $ids as $id ) { if ( wp_delete_post_revision( (int) $id ) ) { $n++; } }
			abdb_log( "Revisionen gelöscht: $n" );
			return array( true, "$n Revisionen gelöscht." . ( count( (array) $ids ) >= 500 ? ' Es sind noch mehr da, bitte nochmal klicken.' : '' ) );
		case 'autodrafts':
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_modified < %s LIMIT 500", gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) ); $n = 0;
			foreach ( (array) $ids as $id ) { if ( wp_delete_post( (int) $id, true ) ) { $n++; } }
			abdb_log( "Automatische Entwürfe gelöscht: $n" );
			return array( true, "$n automatische Entwürfe gelöscht." );
		case 'spam':
			$ids = $wpdb->get_col( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved IN ('spam','trash') LIMIT 500" ); $n = 0;
			foreach ( (array) $ids as $id ) { if ( wp_delete_comment( (int) $id, true ) ) { $n++; } }
			abdb_log( "Spam/Papierkorb-Kommentare gelöscht: $n" );
			return array( true, "$n Spam-/Papierkorb-Kommentare gelöscht." );
		case 'orph_postmeta':
			$n = (int) $wpdb->query( "DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" );
			abdb_log( "Verwaiste Beitragsdaten gelöscht: $n" );
			return array( true, "$n verwaiste Beitrags-Zusatzdaten gelöscht." );
		case 'orph_commentmeta':
			$n = (int) $wpdb->query( "DELETE cm FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL" );
			abdb_log( "Verwaiste Kommentardaten gelöscht: $n" );
			return array( true, "$n verwaiste Kommentar-Zusatzdaten gelöscht." );
		case 'optimize':
			$n = 0;
			foreach ( (array) $wpdb->get_results( 'SHOW TABLE STATUS', ARRAY_A ) as $t ) {
				if ( strpos( $t['Name'], $wpdb->base_prefix ) !== 0 || (int) $t['Data_free'] < 1048576 ) { continue; }
				$wpdb->query( 'OPTIMIZE TABLE `' . str_replace( '`', '', $t['Name'] ) . '`' ); $n++;
			}
			abdb_log( "Tabellen optimiert: $n" );
			return array( true, "$n Tabellen optimiert (Speicherplatz zurückgewonnen)." );
		case 'droptable':
			$slugs = abdb_installed_slugs();
			$c = abdb_classify_table( (string) $target, $wpdb->base_prefix, $slugs );
			if ( $c['kind'] !== 'unknown' ) { return array( false, 'Diese Tabelle darf nicht gelöscht werden (' . ( $c['kind'] === 'plugin' ? 'gehört zu einem installierten Plugin' : 'WordPress-eigen oder fremd' ) . ').' ); }
			if ( ! $confirm ) { return array( false, 'Bitte das Bestätigungs-Häkchen setzen.' ); }
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( (string) $target ) ) );
			if ( $exists !== $target ) { return array( false, 'Tabelle nicht gefunden.' ); }
			$wpdb->query( 'DROP TABLE `' . str_replace( '`', '', $target ) . '`' );
			abdb_log( 'Tabelle gelöscht: ' . $target );
			return array( true, 'Tabelle ' . $target . ' gelöscht.' );
		case 'dropfamily':
			$slugs = abdb_installed_slugs();
			$fam = strtolower( (string) $target );
			if ( ! preg_match( '/^[a-z0-9]{2,40}$/', $fam ) ) { return array( false, 'Ungültiger Name.' ); }
			$c = abdb_classify_family( $fam, $slugs );
			if ( $c['kind'] !== 'unknown' ) { return array( false, 'Diese Optionen dürfen nicht gelöscht werden (' . ( $c['kind'] === 'plugin' ? 'gehören zu einem installierten Plugin' : 'WordPress-eigen oder von 1AB' ) . ').' ); }
			if ( ! $confirm ) { return array( false, 'Bitte das Bestätigungs-Häkchen setzen.' ); }
			$n = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s OR option_name LIKE %s OR option_name LIKE %s", $fam, $wpdb->esc_like( $fam . '_' ) . '%', $wpdb->esc_like( $fam . '-' ) . '%' ) );
			abdb_log( "Optionen '$fam' gelöscht: $n" );
			return array( true, "$n Optionen „{$fam}…“ gelöscht." );
	}
	return array( false, 'Unbekannte Aktion.' );
}

add_action( 'admin_post_abdb_do', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Keine Berechtigung.' ); }
	check_admin_referer( 'abdb_do' );
	$do = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
	$target = isset( $_POST['target'] ) ? sanitize_text_field( wp_unslash( $_POST['target'] ) ) : '';
	$r = abdb_do( $do, $target, ! empty( $_POST['confirm'] ) );
	set_transient( 'abdb_msg_' . get_current_user_id(), $r, 300 );
	wp_safe_redirect( admin_url( 'admin.php?page=abspeed&tab=cleanup' ) );
	exit;
} );

/* ---------- Anzeige ---------- */
function abdb_btn( $do, $label, $target = '', $extra = false, $locked = false, $danger = false ) {
	$h = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:2px 0" onsubmit="return confirm(\'Wirklich löschen? Das lässt sich nur über die Sicherung rückgängig machen.\');">';
	$h .= wp_nonce_field( 'abdb_do', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="abdb_do"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="target" value="' . esc_attr( $target ) . '">';
	if ( $extra ) { $h .= '<label style="margin-right:6px"><input type="checkbox" name="confirm" value="1"> ich weiß, was ich lösche</label>'; }
	$h .= '<button class="button' . ( $danger ? ' button-link-delete' : '' ) . '"' . ( $locked ? ' disabled title="Gesperrt: erst Sicherung anlegen"' : '' ) . '>' . esc_html( $label ) . '</button></form>';
	return $h;
}

function abdb_render() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$msg = get_transient( 'abdb_msg_' . get_current_user_id() );
	if ( $msg ) { delete_transient( 'abdb_msg_' . get_current_user_id() ); echo '<div class="notice notice-' . ( $msg[0] ? 'success' : 'error' ) . '"><p>' . esc_html( $msg[1] ) . '</p></div>'; }
	$s = abdb_scan();
	$age = abdb_backup_age(); $ok = abdb_backup_ok();
	echo '<style>.abdb-card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:12px 16px;margin:0 0 14px}.abdb-card h2{margin-top:0}.abdb-t td,.abdb-t th{padding:5px 8px;text-align:left}.abdb-t .num{text-align:right}.abdb-tag{display:inline-block;padding:1px 8px;border-radius:10px;font-size:12px;background:#eef;}.abdb-tag.core,.abdb-tag.own,.abdb-tag.shared{background:#e6f4e7}.abdb-tag.plugin{background:#e8f0fb}.abdb-tag.unknown{background:#fff3dc}</style>';
	echo '<div class="abdb-card"><h2>Datenbank aufräumen</h2><p>Hier wird nur angezeigt, was sich angesammelt hat. <strong>Gelöscht wird nichts automatisch</strong>, nur wenn du einzeln auf einen Knopf klickst.</p>';
	if ( $ok ) { echo '<p>🛟 Letzte Datenbank-Sicherung: vor ' . esc_html( human_time_diff( time() - $age ) ) . '. Löschen ist freigeschaltet.</p>'; }
	else { echo '<p><strong>Löschen ist gesperrt:</strong> ' . ( $age === null ? 'keine' : 'keine frische (über 48 Stunden)' ) . ' Datenbank-Sicherung gefunden. <a class="button" href="' . esc_url( admin_url( 'admin.php?page=abspeed-backup' ) ) . '">Sicherung anlegen</a> (Datenbank reicht).</p>'; }
	echo '</div>';

	$rev = $s['revisions'];
	echo '<div class="abdb-card"><h2>Aufräumen</h2><table class="widefat striped abdb-t"><thead><tr><th>Was</th><th class="num">Anzahl</th><th>Hinweis</th><th></th></tr></thead><tbody>';
	$rows = array(
		array( 'Abgelaufene Zwischenspeicher (Transients)', $s['transients'], 'Von insgesamt ' . $s['transients_all'] . '. Ungefährlich, WordPress legt sie bei Bedarf neu an.', 'transients', false ),
		array( 'Beitrags-Revisionen (alte Zwischenstände)', (int) $rev->n, 'Etwa ' . size_format( (int) $rev->b ) . ' Text. Die aktuellen Beiträge bleiben unberührt.', 'revisions', true ),
		array( 'Automatische Entwürfe (älter als 7 Tage)', $s['autodrafts'], 'Leere Entwürfe, die WordPress selbst anlegt.', 'autodrafts', true ),
		array( 'Spam- und Papierkorb-Kommentare', $s['spam'], 'Werden endgültig gelöscht.', 'spam', true ),
		array( 'Verwaiste Beitrags-Zusatzdaten', $s['orph_postmeta'], 'Einträge zu Beiträgen, die es nicht mehr gibt.', 'orph_postmeta', true ),
		array( 'Verwaiste Kommentar-Zusatzdaten', $s['orph_commentmeta'], 'Einträge zu Kommentaren, die es nicht mehr gibt.', 'orph_commentmeta', true ),
	);
	foreach ( $rows as $r ) {
		echo '<tr><td>' . esc_html( $r[0] ) . '</td><td class="num">' . number_format_i18n( $r[1] ) . '</td><td>' . esc_html( $r[2] ) . '</td><td>' . ( $r[1] > 0 ? abdb_btn( $r[3], 'Löschen', '', false, $r[4] && ! $ok ) : '–' ) . '</td></tr>';
	}
	$free = 0; foreach ( $s['tables'] as $t ) { if ( $t['free'] >= 1048576 ) { $free += $t['free']; } }
	echo '<tr><td>Tabellen verdichten (OPTIMIZE)</td><td class="num">–</td><td>' . ( $free ? 'Etwa ' . esc_html( size_format( $free ) ) . ' freier Platz in großen Lücken.' : 'Nichts Nennenswertes zu verdichten.' ) . '</td><td>' . ( $free ? abdb_btn( 'optimize', 'Verdichten' ) : '–' ) . '</td></tr>';
	echo '</tbody></table></div>';

	$tag = array( 'core' => 'WordPress', 'own' => '1AB', 'shared' => 'von Plugins geteilt', 'plugin' => 'Plugin/Theme installiert', 'unknown' => 'möglicher Überrest' );
	echo '<div class="abdb-card"><h2>Tabellen</h2><p class="description">Tabellen ohne passendes installiertes Plugin sind „möglicher Überrest“. Nur diese lassen sich löschen, und nur mit Häkchen. Im Zweifel nicht löschen.</p><table class="widefat striped abdb-t"><thead><tr><th>Tabelle</th><th class="num">Zeilen</th><th class="num">Größe</th><th>Gehört zu</th><th></th></tr></thead><tbody>';
	$tabs = $s['tables']; usort( $tabs, function ( $a, $b ) { return $b['size'] <=> $a['size']; } );
	foreach ( $tabs as $t ) {
		echo '<tr><td><code>' . esc_html( $t['name'] ) . '</code></td><td class="num">' . number_format_i18n( $t['rows'] ) . '</td><td class="num">' . esc_html( size_format( $t['size'] ) ) . '</td><td><span class="abdb-tag ' . esc_attr( $t['kind'] ) . '">' . esc_html( $tag[ $t['kind'] ] ) . '</span>' . ( $t['plugin'] ? ' ' . esc_html( $t['plugin'] ) : '' ) . '</td><td>' . ( $t['kind'] === 'unknown' ? abdb_btn( 'droptable', 'Tabelle löschen', $t['name'], true, ! $ok, true ) : '' ) . '</td></tr>';
	}
	echo '</tbody></table></div>';

	echo '<div class="abdb-card"><h2>Einstellungen (Optionen) nach Herkunft</h2><p class="description">Gruppiert nach Namensanfang, größte zuerst. Nur „möglicher Überrest“ lässt sich löschen. Gezeigt werden die 40 größten Gruppen.</p><table class="widefat striped abdb-t"><thead><tr><th>Anfang</th><th class="num">Einträge</th><th class="num">Größe</th><th class="num">davon bei jedem Aufruf geladen</th><th>Gehört zu</th><th></th></tr></thead><tbody>';
	foreach ( array_slice( $s['families'], 0, 40 ) as $f ) {
		echo '<tr><td><code>' . esc_html( $f['name'] ) . '…</code></td><td class="num">' . (int) $f['n'] . '</td><td class="num">' . esc_html( size_format( $f['bytes'] ) ) . '</td><td class="num">' . esc_html( size_format( $f['auto'] ) ) . '</td><td><span class="abdb-tag ' . esc_attr( $f['kind'] ) . '">' . esc_html( $tag[ $f['kind'] ] ) . '</span>' . ( $f['plugin'] ? ' ' . esc_html( $f['plugin'] ) : '' ) . '</td><td>' . ( $f['kind'] === 'unknown' ? abdb_btn( 'dropfamily', 'Löschen', $f['name'], true, ! $ok, true ) : '' ) . '</td></tr>';
	}
	echo '</tbody></table></div>';

	$log = get_option( 'abdb_log', array() );
	if ( $log ) {
		echo '<div class="abdb-card"><h2>Protokoll</h2><ul style="margin:0">';
		foreach ( array_slice( (array) $log, 0, 15 ) as $l ) { echo '<li>' . esc_html( date_i18n( 'd.m.Y H:i', $l['t'] ) . ' – ' . $l['m'] ) . '</li>'; }
		echo '</ul></div>';
	}
}
