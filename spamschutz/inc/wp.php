<?php
/** WordPress-Anbindung von 1AB Spamschutz: Tabellen, Formularfelder, Prüfung beim Absenden, Lernen, tägliche Pflege. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ---------- Einstellungen und Hilfen ---------- */
function abspam_options() {
	$o = get_option( 'abspam_options', array() );
	return array_merge( abspam_defaults(), is_array( $o ) ? $o : array() );
}
function abspam_opt( $k ) { $o = abspam_options(); return isset( $o[ $k ] ) ? $o[ $k ] : null; }
function abspam_mode() { if ( defined( 'ABSPAM_OFF' ) && ABSPAM_OFF ) { return 'off'; } return (string) abspam_opt( 'mode' ); }
function abspam_secret() {
	$s = get_option( 'abspam_secret', '' );
	if ( ! is_string( $s ) || strlen( $s ) < 32 ) { $s = bin2hex( random_bytes( 32 ) ); update_option( 'abspam_secret', $s, true ); }
	return $s;
}
function abspam_hash( $v ) { return $v === '' ? '' : substr( hash_hmac( 'sha256', (string) $v, abspam_secret() ), 0, 16 ); }
function abspam_salt() { return ( hexdec( substr( md5( abspam_secret() ), 0, 4 ) ) % 60000 ) + 1; }
function abspam_hp_name() { return 'ab' . substr( md5( 'hp' . abspam_secret() ), 0, 6 ); }
function abspam_table( $n ) { global $wpdb; return $wpdb->prefix . 'abspam_' . $n; }

function abspam_client_ip( $cd = array(), $raw = false ) {
	$h = (string) abspam_opt( 'ip_header' ); $ip = '';
	if ( in_array( $h, array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' ), true ) && ! empty( $_SERVER[ $h ] ) ) {
		$p = explode( ',', (string) $_SERVER[ $h ] ); $ip = trim( $p[0] );
	}
	if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) { $ip = isset( $cd['comment_author_IP'] ) ? (string) $cd['comment_author_IP'] : ( isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '' ); }
	if ( $raw ) { return $ip; }
	if ( strpos( $ip, ':' ) !== false ) { $b = @inet_pton( $ip ); if ( $b !== false ) { $ip = bin2hex( substr( $b, 0, 8 ) ); } } // IPv6: nur das Netz (/64)
	return $ip;
}

/* ---------- Datenbank ---------- */
function abspam_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$cs = $wpdb->get_charset_collate();
	$t  = abspam_table( 'log' );
	dbDelta( "CREATE TABLE $t (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  ts int(10) unsigned NOT NULL,
  comment_id bigint(20) unsigned NOT NULL DEFAULT 0,
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  modus varchar(8) NOT NULL DEFAULT '',
  ctype varchar(12) NOT NULL DEFAULT '',
  score smallint(6) NOT NULL DEFAULT 0,
  bayes smallint(6) DEFAULT NULL,
  decision varchar(8) NOT NULL DEFAULT '',
  fin varchar(8) NOT NULL DEFAULT '',
  akismet tinyint(4) DEFAULT NULL,
  ip_hash char(16) NOT NULL DEFAULT '',
  email_hash char(16) NOT NULL DEFAULT '',
  content_hash char(16) NOT NULL DEFAULT '',
  reasons text,
  PRIMARY KEY  (id),
  KEY ts (ts),
  KEY comment_id (comment_id),
  KEY ip_hash (ip_hash),
  KEY email_hash (email_hash),
  KEY content_hash (content_hash)
) $cs;" );
	$t2 = abspam_table( 'tokens' );
	dbDelta( "CREATE TABLE $t2 (
  h char(16) NOT NULL,
  s int(10) unsigned NOT NULL DEFAULT 0,
  n int(10) unsigned NOT NULL DEFAULT 0,
  u int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (h)
) $cs;" );
	if ( false === get_option( 'abspam_options', false ) ) { add_option( 'abspam_options', abspam_defaults(), '', true ); }
	abspam_secret();
	update_option( 'abspam_dbv', ABSPAM_VER, true );
	if ( ! wp_next_scheduled( 'abspam_daily' ) ) { wp_schedule_event( time() + 3600, 'daily', 'abspam_daily' ); }
}
register_activation_hook( ABSPAM_FILE, 'abspam_install' );
add_action( 'plugins_loaded', function () { if ( get_option( 'abspam_dbv' ) !== ABSPAM_VER ) { abspam_install(); } } );

/** Speicher des Lernfilters in der Datenbank */
class ABSPAM_Store_DB {
	public function totals() { return array( (int) get_option( 'abspam_ns', 0 ), (int) get_option( 'abspam_nh', 0 ) ); }
	public function get( $hs ) {
		global $wpdb; $t = abspam_table( 'tokens' ); $out = array();
		foreach ( array_chunk( array_values( $hs ), 200 ) as $ch ) {
			$ph   = implode( ',', array_fill( 0, count( $ch ), '%s' ) );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT h, s, n FROM $t WHERE h IN ($ph)", $ch ), ARRAY_N );
			foreach ( (array) $rows as $r ) { $out[ $r[0] ] = array( (int) $r[1], (int) $r[2] ); }
		}
		return $out;
	}
	public function add( $hs, $cls, $d ) {
		global $wpdb; $t = abspam_table( 'tokens' ); $col = $cls === 'spam' ? 's' : 'n'; $day = (int) floor( time() / DAY_IN_SECONDS );
		foreach ( array_chunk( array_values( $hs ), 100 ) as $ch ) {
			if ( $d > 0 ) {
				$vals = array(); $args = array();
				foreach ( $ch as $h ) { $vals[] = '(%s,%d,%d,%d)'; $args[] = $h; $args[] = $col === 's' ? 1 : 0; $args[] = $col === 'n' ? 1 : 0; $args[] = $day; }
				$wpdb->query( $wpdb->prepare( "INSERT INTO $t (h,s,n,u) VALUES " . implode( ',', $vals ) . " ON DUPLICATE KEY UPDATE $col = $col + 1, u = VALUES(u)", $args ) );
			} else {
				$ph = implode( ',', array_fill( 0, count( $ch ), '%s' ) );
				$wpdb->query( $wpdb->prepare( "UPDATE $t SET $col = IF($col > 0, $col - 1, 0) WHERE h IN ($ph)", $ch ) );
				$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE s = 0 AND n = 0 AND h IN ($ph)", $ch ) );
			}
		}
		$opt = $cls === 'spam' ? 'abspam_ns' : 'abspam_nh';
		update_option( $opt, max( 0, (int) get_option( $opt, 0 ) + $d ), false );
	}
	/** Fremdes Modell dazuaddieren (Import): $rows = array( hash => array( s, n ) ) */
	public function merge( $rows, $ns, $nh ) {
		global $wpdb; $t = abspam_table( 'tokens' ); $day = (int) floor( time() / DAY_IN_SECONDS );
		foreach ( array_chunk( $rows, 100, true ) as $ch ) {
			$vals = array(); $args = array();
			foreach ( $ch as $h => $r ) { $vals[] = '(%s,%d,%d,%d)'; $args[] = (string) $h; $args[] = (int) $r[0]; $args[] = (int) $r[1]; $args[] = $day; }
			$wpdb->query( $wpdb->prepare( "INSERT INTO $t (h,s,n,u) VALUES " . implode( ',', $vals ) . " ON DUPLICATE KEY UPDATE s = s + VALUES(s), n = n + VALUES(n), u = VALUES(u)", $args ) );
		}
		update_option( 'abspam_ns', (int) get_option( 'abspam_ns', 0 ) + (int) $ns, false );
		update_option( 'abspam_nh', (int) get_option( 'abspam_nh', 0 ) + (int) $nh, false );
	}
}
function abspam_bayes() { static $b = null; if ( $b === null ) { $b = new ABSPAM_Bayes( new ABSPAM_Store_DB() ); } return $b; }

/* ---------- Formularfelder (Falle + kleines Skript; seitenzwischenspeicher-sicher, nichts Zeitabhängiges im HTML) ---------- */
add_action( 'comment_form_after_fields', 'abspam_form_fields' );
add_action( 'comment_form_logged_in_after', 'abspam_form_fields' );
function abspam_form_fields() {
	static $done = false;
	if ( $done || abspam_mode() === 'off' ) { return; }
	$done = true;
	echo '<p class="abspam-hp" aria-hidden="true" style="position:absolute!important;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden"><label>Bitte leer lassen <input type="text" name="' . esc_attr( abspam_hp_name() ) . '" value="" tabindex="-1" autocomplete="off"></label></p>';
	echo '<input type="hidden" name="abspam_j" value="">';
	echo '<script data-cfasync="false">(function(){var s=document.currentScript,f=s&&s.closest?s.closest("form"):null;if(!f)return;var t=Date.now(),k=0,p=0,d=document,j=f.querySelector(\'input[name="abspam_j"]\'),o={passive:true,capture:true,once:true};[["pointermove",1],["touchstart",2],["scroll",4],["keydown",8],["pointerdown",16]].forEach(function(x){d.addEventListener(x[0],function(){p|=x[1]},o)});f.addEventListener("input",function(){if(k<999)k++},true);f.addEventListener("submit",function(){var e=Math.round(Date.now()-t);if(j)j.value="2."+e+"."+k+"."+p+"."+((e%9973+k*31+p*17+' . (int) abspam_salt() . ')%65521)},true)})();</script>';
}

/* ---------- Prüfung beim Absenden ---------- */
function abspam_in_from_cd( $cd, $api = false ) {
	$ctype = isset( $cd['comment_type'] ) ? (string) $cd['comment_type'] : '';
	if ( $ctype === '' ) { $ctype = 'comment'; }
	$level = '';
	if ( is_user_logged_in() ) { $level = current_user_can( 'moderate_comments' ) ? 'mod' : 'user'; }
	$ref = isset( $_SERVER['HTTP_REFERER'] ) ? (string) $_SERVER['HTTP_REFERER'] : '';
	$mail = isset( $cd['comment_author_email'] ) ? strtolower( (string) $cd['comment_author_email'] ) : '';
	$in = array(
		'author' => isset( $cd['comment_author'] ) ? (string) $cd['comment_author'] : '',
		'email'  => isset( $cd['comment_author_email'] ) ? (string) $cd['comment_author_email'] : '',
		'url'    => isset( $cd['comment_author_url'] ) ? (string) $cd['comment_author_url'] : '',
		'content' => isset( $cd['comment_content'] ) ? (string) $cd['comment_content'] : '',
		'type'   => $ctype,
		'hp'     => ! empty( $_POST[ abspam_hp_name() ] ),
		'tok'    => isset( $_POST['abspam_j'] ) ? (string) wp_unslash( $_POST['abspam_j'] ) : '',
		'api'    => $api || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ),
		'level'  => $level,
		'ua'     => isset( $cd['comment_agent'] ) ? (string) $cd['comment_agent'] : ( isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '' ),
		'lang'   => isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ? (string) $_SERVER['HTTP_ACCEPT_LANGUAGE'] : '',
		'ref_host' => ABSPAM_Text::host( $ref ),
		'site_host' => ABSPAM_Text::host( home_url() ),
		'ip'     => abspam_client_ip( $cd, true ),
	);
	if ( abspam_opt( 'mx_check' ) && $in['level'] !== 'mod' && strrpos( $mail, '@' ) !== false ) {
		$mx = abspam_mx_ok( substr( $mail, strrpos( $mail, '@' ) + 1 ) );
		if ( $mx === false ) { $in['mx'] = false; }
	}
	return $in;
}
/** Hat die Domain einer E-Mail-Adresse einen Mailserver (MX, ersatzweise A-Eintrag)? true/false, null = nicht feststellbar. Ergebnis wird zwischengespeichert. */
function abspam_mx_ok( $domain ) {
	$domain = rtrim( strtolower( trim( (string) $domain ) ), '.' );
	if ( $domain === '' || ! function_exists( 'checkdnsrr' ) || ! preg_match( '~^[a-z0-9.-]+\.[a-z]{2,}$~', $domain ) ) { return null; }
	$key = 'abspam_mx_' . md5( $domain ); $c = get_transient( $key );
	if ( $c === 'y' ) { return true; } if ( $c === 'n' ) { return false; }
	$ok = @checkdnsrr( $domain . '.', 'MX' ) || @checkdnsrr( $domain . '.', 'A' ) || @checkdnsrr( $domain . '.', 'AAAA' );
	set_transient( $key, $ok ? 'y' : 'n', $ok ? 7 * DAY_IN_SECONDS : DAY_IN_SECONDS );
	return $ok;
}
function abspam_in_from_comment( $c ) {
	return array( 'author' => (string) $c->comment_author, 'email' => (string) $c->comment_author_email, 'url' => (string) $c->comment_author_url, 'content' => (string) $c->comment_content );
}
function abspam_context( $iph, $emh, $chash ) {
	global $wpdb; $t = abspam_table( 'log' ); $now = time();
	$c = array( 'salt' => abspam_salt(), 'rate10' => 0, 'rate60' => 0, 'ip_spam' => 0, 'email_spam' => 0, 'email_ham' => 0, 'dup' => 0 );
	if ( $iph !== '' ) {
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(ts > %d) a, SUM(ts > %d) b, SUM(fin = 'spam') s FROM $t WHERE ip_hash = %s AND ts > %d", $now - 600, $now - 3600, $iph, $now - 30 * DAY_IN_SECONDS ), ARRAY_A );
		if ( $r ) { $c['rate10'] = (int) $r['a']; $c['rate60'] = (int) $r['b']; $c['ip_spam'] = (int) $r['s']; }
	}
	if ( $emh !== '' ) {
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(fin = 'spam') s, SUM(fin = 'approved') h FROM $t WHERE email_hash = %s AND ts > %d", $emh, $now - 90 * DAY_IN_SECONDS ), ARRAY_A );
		if ( $r ) { $c['email_spam'] = (int) $r['s']; $c['email_ham'] = (int) $r['h']; }
	}
	if ( $chash !== '' ) { $c['dup'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE content_hash = %s AND ts > %d", $chash, $now - 30 * DAY_IN_SECONDS ) ); }
	return $c;
}
/** Öffentliche Prüfung (auch für Kontaktformulare): array( author, email, url, content ) -> Ergebnis wie ABSPAM_Engine::run */
function abspam_check( $data, $api = true ) {
	$cd = array( 'comment_author' => isset( $data['author'] ) ? $data['author'] : '', 'comment_author_email' => isset( $data['email'] ) ? $data['email'] : '', 'comment_author_url' => isset( $data['url'] ) ? $data['url'] : '', 'comment_content' => isset( $data['content'] ) ? $data['content'] : '' );
	return abspam_evaluate( $cd, $api );
}
add_filter( 'abspam_check_submission', function ( $r, $data ) { return abspam_check( (array) $data, true ); }, 10, 2 );

function abspam_evaluate( $cd, $api = false ) {
	$in    = abspam_in_from_cd( $cd, $api );
	$iph   = abspam_hash( abspam_client_ip( $cd ) );
	$emh   = abspam_hash( strtolower( $in['email'] ) );
	$norm  = ABSPAM_Text::norm( $in['content'] );
	$chash = ABSPAM_Text::len( $norm ) >= 8 ? abspam_hash( $norm ) : '';
	$c     = abspam_context( $iph, $emh, $chash );
	$res   = ABSPAM_Engine::run( $in, abspam_options(), $c, abspam_bayes() );
	$res['ip_hash'] = $iph; $res['email_hash'] = $emh; $res['content_hash'] = $chash; $res['ctype'] = $in['type'];
	return $res;
}

add_filter( 'pre_comment_approved', 'abspam_pre_approved', 20, 2 );
function abspam_pre_approved( $approved, $cd ) {
	if ( abspam_mode() === 'off' || ! is_array( $cd ) ) { return $approved; }
	$res = abspam_evaluate( $cd );
	$GLOBALS['abspam_last'] = $res;
	if ( is_wp_error( $approved ) ) { return $approved; }
	if ( abspam_mode() !== 'active' ) { // Beobachten: nur eindeutiges Lob-Muster zurückhalten (abschaltbar), nie als Spam
		return ( abspam_opt( 'lob_hold' ) && $res['lob'] && $res['decision'] !== 'ham' && (string) $approved === '1' ) ? 0 : $approved;
	}
	if ( $approved === 'spam' || $approved === 'trash' ) { return $approved; }
	if ( $res['decision'] === 'spam' ) { return 'spam'; }
	if ( $res['decision'] === 'hold' && (string) $approved === '1' ) { return 0; }
	return $approved;
}

add_action( 'comment_post', 'abspam_comment_post', 99, 3 );
function abspam_comment_post( $id, $approved, $cd ) {
	if ( empty( $GLOBALS['abspam_last'] ) ) { return; }
	$r = $GLOBALS['abspam_last']; unset( $GLOBALS['abspam_last'] );
	global $wpdb;
	$fin = $approved === 'spam' ? 'spam' : ( $approved === 'trash' ? 'trash' : ( (string) $approved === '1' ? 'approved' : 'hold' ) );
	$ak  = get_comment_meta( $id, 'akismet_result', true );
	$akv = $ak === 'true' ? 1 : ( $ak === 'false' ? 0 : null );
	$wpdb->insert( abspam_table( 'log' ), array(
		'ts' => time(), 'comment_id' => (int) $id, 'post_id' => isset( $cd['comment_post_ID'] ) ? (int) $cd['comment_post_ID'] : 0, 'modus' => abspam_mode(), 'ctype' => $r['ctype'],
		'score' => max( -32000, min( 32000, (int) $r['score'] ) ), 'bayes' => $r['bayes'], 'decision' => $r['decision'], 'fin' => $fin, 'akismet' => $akv,
		'ip_hash' => $r['ip_hash'], 'email_hash' => $r['email_hash'], 'content_hash' => $r['content_hash'], 'reasons' => $r['txt'],
	) );
	update_comment_meta( $id, 'abspam', (int) $r['score'] . '|' . $r['decision'] . '|' . $r['txt'] );
	// Von Akismet lernen: nur das Urteil „Spam“ (echte Kommentare lernt der Filter erst, wenn du sie freigibst)
	if ( $akv === 1 && abspam_opt( 'learn_akismet' ) && $r['ctype'] === 'comment' ) { abspam_learn( $id, abspam_in_from_cd( $cd ), 'spam' ); }
}

/* ---------- Website-Angabe im Kommentar ---------- */
add_filter( 'comment_form_default_fields', function ( $f ) { if ( abspam_opt( 'url_mode' ) === 'alle' ) { unset( $f['url'] ); } return $f; }, 20 );
add_action( 'comment_post', 'abspam_url_clean', 90, 3 );
function abspam_url_clean( $id, $approved, $cd ) {
	$m = (string) abspam_opt( 'url_mode' );
	if ( ( $m !== 'werbung' && $m !== 'alle' ) || ! is_array( $cd ) ) { return; }
	$url = isset( $cd['comment_author_url'] ) ? (string) $cd['comment_author_url'] : ''; $name = isset( $cd['comment_author'] ) ? (string) $cd['comment_author'] : '';
	if ( $url === '' || ( isset( $cd['comment_type'] ) && ! in_array( $cd['comment_type'], array( '', 'comment' ), true ) ) ) { return; }
	if ( ( $m === 'werbung' && ! ABSPAM_Text::name_is_ad( $name, $url ) ) || ( function_exists( 'current_user_can' ) && is_user_logged_in() && current_user_can( 'moderate_comments' ) ) ) { return; }
	global $wpdb; $set = array( 'comment_author_url' => '' );
	if ( ABSPAM_Text::name_is_address( $name ) || ( $m === 'werbung' && preg_replace( '~[^\p{L}\p{N}]+~u', '', ABSPAM_Text::lower( $name ) ) === preg_replace( '~[^\p{L}\p{N}]+~u', '', ABSPAM_Text::lower( explode( '.', preg_replace( '~^www\.~', '', ABSPAM_Text::host( $url ) ) )[0] ) ) ) ) { $set['comment_author'] = abspam_guest_name(); }
	$wpdb->update( $wpdb->comments, $set, array( 'comment_ID' => (int) $id ) );
	if ( function_exists( 'clean_comment_cache' ) ) { clean_comment_cache( (int) $id ); }
}
function abspam_guest_name() {
	$l = function_exists( 'get_locale' ) ? substr( (string) get_locale(), 0, 2 ) : 'de';
	$n = array( 'de' => 'Gast', 'fr' => 'Invité', 'es' => 'Invitado', 'en' => 'Guest' );
	return isset( $n[ $l ] ) ? $n[ $l ] : 'Guest';
}

/* ---------- Lernen aus deinen Klicks ---------- */
function abspam_learn( $comment_id, $in, $cls ) {
	$cur = get_comment_meta( $comment_id, 'abspam_trained', true );
	if ( $cur === $cls ) { return; }
	$map = ABSPAM_Tokenizer::tokens( $in );
	if ( $cur === 'spam' || $cur === 'ham' ) { abspam_bayes()->train( $map, $cur, -1 ); }
	abspam_bayes()->train( $map, $cls, 1 );
	update_comment_meta( $comment_id, 'abspam_trained', $cls );
}
add_action( 'transition_comment_status', 'abspam_transition', 10, 3 );
function abspam_transition( $new, $old, $comment ) {
	global $wpdb;
	$map = array( 'approved' => 'approved', 'unapproved' => 'hold', 'spam' => 'spam', 'trash' => 'trash' );
	if ( isset( $map[ $new ] ) ) { $wpdb->update( abspam_table( 'log' ), array( 'fin' => $map[ $new ] ), array( 'comment_id' => (int) $comment->comment_ID ) ); }
	if ( ! is_admin() || wp_doing_cron() || ! current_user_can( 'moderate_comments' ) ) { return; }
	$act = isset( $_REQUEST['action'] ) ? (string) $_REQUEST['action'] : '';
	if ( strpos( $act, 'akismet' ) === 0 ) { return; } // Akismets „Warteschlange neu prüfen“ ist keine Entscheidung von dir
	$ct = (string) $comment->comment_type;
	if ( $ct !== '' && $ct !== 'comment' ) { return; }
	if ( $new === 'spam' && $old !== 'spam' ) { abspam_learn( (int) $comment->comment_ID, abspam_in_from_comment( $comment ), 'spam' ); }
	elseif ( $new === 'approved' && $old !== 'approved' ) { abspam_learn( (int) $comment->comment_ID, abspam_in_from_comment( $comment ), 'ham' ); }
}

/* ---------- Spalte in der Kommentarliste ---------- */
add_filter( 'manage_edit-comments_columns', function ( $c ) { $c['abspam'] = 'Spamschutz'; return $c; } );
add_action( 'manage_comments_custom_column', function ( $col, $id ) {
	if ( $col !== 'abspam' ) { return; }
	$m = (string) get_comment_meta( $id, 'abspam', true );
	if ( $m === '' ) { echo '–'; return; }
	$p = explode( '|', $m, 3 );
	$lab = array( 'ham' => 'unauffällig', 'hold' => 'verdächtig', 'spam' => 'Spam' );
	echo '<strong title="' . esc_attr( isset( $p[2] ) ? $p[2] : '' ) . '">' . (int) $p[0] . ' Punkte</strong><br><span style="color:#666">' . esc_html( isset( $lab[ $p[1] ] ) ? $lab[ $p[1] ] : $p[1] ) . '</span>';
}, 10, 2 );

/* ---------- Tägliche Pflege ---------- */
add_action( 'abspam_daily', 'abspam_daily' );
function abspam_daily() {
	global $wpdb; $o = abspam_options();
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . abspam_table( 'log' ) . ' WHERE ts < %d', time() - max( 7, (int) $o['log_days'] ) * DAY_IN_SECONDS ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . abspam_table( 'tokens' ) . ' WHERE s + n <= 1 AND u < %d', (int) floor( time() / DAY_IN_SECONDS ) - 60 ) );
	if ( (int) $o['delete_days'] > 0 ) {
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved = 'spam' AND comment_date_gmt < %s LIMIT 500", gmdate( 'Y-m-d H:i:s', time() - (int) $o['delete_days'] * DAY_IN_SECONDS ) ) );
		foreach ( (array) $ids as $id ) { wp_delete_comment( (int) $id, true ); }
	}
}
add_action( 'admin_init', function () { if ( ! wp_next_scheduled( 'abspam_daily' ) ) { wp_schedule_event( time() + 3600, 'daily', 'abspam_daily' ); } } );
register_deactivation_hook( ABSPAM_FILE, function () { wp_clear_scheduled_hook( 'abspam_daily' ); } );
