<?php
/* 1AB Speed – Modul Cache aufwärmen: Knopf im Reiter „Aufwärmen“. Ruft Startseite und alle veröffentlichten Seiten/Beiträge
   nacheinander ab (sanft: 2 Adressen pro Schritt, Pause dazwischen), damit Cloudflare/Seiten-Cache nach dem Leeren wieder gefüllt ist.
   Läuft über den Browser des Admins (Schrittweise per AJAX), kein Zeitlimit-Problem, nichts im Hintergrund. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'ABWARM_STEP', 2 );     // Adressen pro Schritt
define( 'ABWARM_MAX', 5000 );   // Obergrenze

/** Alle Adressen: Startseite + veröffentlichte, öffentliche Inhalte (ohne Anhänge) */
function abwarm_urls() {
	$urls = array( home_url( '/' ) );
	$types = get_post_types( array( 'public' => true ), 'names' );
	unset( $types['attachment'] );
	$ids = get_posts( array( 'post_type' => array_values( $types ), 'post_status' => 'publish', 'posts_per_page' => ABWARM_MAX, 'fields' => 'ids', 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => true, 'suppress_filters' => true ) );
	foreach ( $ids as $id ) {
		$l = get_permalink( $id );
		if ( $l ) { $urls[] = $l; }
	}
	return array_slice( array_values( array_unique( $urls ) ), 0, ABWARM_MAX );
}

/** Eine Adresse abrufen. Gibt array( ok, code, ms ) */
function abwarm_fetch( $url ) {
	$t0 = microtime( true );
	$r  = wp_remote_get( $url, array( 'timeout' => 25, 'redirection' => 3, 'user-agent' => '1AB-Speed-Aufwaermen', 'limit_response_size' => 1048576 ) );
	$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
	if ( is_wp_error( $r ) ) { return array( 'ok' => false, 'code' => 0, 'ms' => $ms ); }
	$c = (int) wp_remote_retrieve_response_code( $r );
	return array( 'ok' => $c >= 200 && $c < 400, 'code' => $c, 'ms' => $ms );
}

/** Ein Schritt ab Position $offset. $fetch austauschbar (Test). Gibt array( total, next, done, fails, last ) */
function abwarm_step( $offset, $fetch = 'abwarm_fetch' ) {
	$list = get_transient( 'abwarm_list' );
	if ( ! is_array( $list ) || $offset === 0 ) { $list = abwarm_urls(); set_transient( 'abwarm_list', $list, HOUR_IN_SECONDS ); }
	$total = count( $list );
	$fails = array();
	$last  = '';
	$n     = 0;
	for ( $i = $offset; $i < $total && $n < ABWARM_STEP; $i++, $n++ ) {
		$p    = call_user_func( $fetch, $list[ $i ] );
		$last = $list[ $i ];
		if ( ! $p['ok'] ) { $fails[] = $list[ $i ] . ' (' . ( $p['code'] ? 'HTTP ' . $p['code'] : 'keine Antwort' ) . ')'; }
	}
	$next = $offset + $n;
	if ( $next >= $total ) { update_option( 'abwarm_last', time(), false ); delete_transient( 'abwarm_list' ); }
	return array( 'total' => $total, 'next' => $next, 'done' => $next >= $total, 'fails' => $fails, 'last' => $last );
}

add_action( 'wp_ajax_abwarm_step', function () {
	if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'abwarm', 'n', false ) ) { wp_send_json_error( 'Nicht erlaubt', 403 ); }
	if ( function_exists( 'set_time_limit' ) ) { @set_time_limit( 120 ); }
	wp_send_json_success( abwarm_step( max( 0, (int) ( $_POST['offset'] ?? 0 ) ) ) );
} );

function abwarm_render() {
	$last = (int) get_option( 'abwarm_last', 0 );
	echo '<h2>Cache aufwärmen</h2>';
	echo '<p>Nach dem Leeren des Caches (z. B. bei Cloudflare) sind die ersten Aufrufe langsam. Der Knopf ruft die Startseite und alle veröffentlichten Seiten und Beiträge nacheinander ab, damit sie wieder schnell ausgeliefert werden. Das geht sanft (zwei Seiten, dann eine kurze Pause). Dieses Fenster bitte offen lassen, bis „Fertig“ erscheint.</p>';
	echo '<p>Zuletzt komplett aufgewärmt: <strong>' . ( $last ? esc_html( wp_date( 'd.m.Y H:i', $last ) ) : 'noch nie' ) . '</strong></p>';
	echo '<p><button type="button" class="button button-primary" id="abw-go">Cache jetzt aufwärmen</button> <button type="button" class="button" id="abw-stop" style="display:none">Anhalten</button></p>';
	echo '<div style="max-width:600px;background:#e5e5e5;border-radius:4px;height:18px;overflow:hidden"><div id="abw-bar" style="height:18px;width:0;background:#2271b1"></div></div>';
	echo '<p id="abw-msg" style="min-height:1.5em"></p><div id="abw-err" style="color:#b32d2e"></div>';
	$cfg = wp_json_encode( array( 'ajax' => admin_url( 'admin-ajax.php' ), 'n' => wp_create_nonce( 'abwarm' ) ) );
	echo '<script>(function(){var C=' . $cfg . ',go=document.getElementById("abw-go"),st=document.getElementById("abw-stop"),bar=document.getElementById("abw-bar"),msg=document.getElementById("abw-msg"),err=document.getElementById("abw-err"),stop=false,bad=0;
function step(o){if(stop){msg.textContent="Angehalten bei "+o+".";go.disabled=false;st.style.display="none";return;}
var f=new FormData();f.append("action","abwarm_step");f.append("n",C.n);f.append("offset",o);
fetch(C.ajax,{method:"POST",body:f,credentials:"same-origin"}).then(function(r){return r.json();}).then(function(j){if(!j.success){throw new Error(j.data||"Fehler");}var d=j.data;
bar.style.width=Math.round(d.next*100/Math.max(1,d.total))+"%";msg.textContent=d.next+" von "+d.total+" Seiten";
d.fails.forEach(function(x){bad++;var p=document.createElement("div");p.textContent="Nicht erreichbar: "+x;err.appendChild(p);});
if(d.done){msg.textContent="Fertig: "+d.total+" Seiten abgerufen"+(bad?", "+bad+" mit Fehler":"")+".";go.disabled=false;st.style.display="none";return;}
setTimeout(function(){step(d.next);},400);}).catch(function(e){msg.textContent="Abgebrochen: "+e.message+" (bei "+o+").";go.disabled=false;st.style.display="none";});}
go.onclick=function(){stop=false;bad=0;err.innerHTML="";go.disabled=true;st.style.display="";msg.textContent="Starte …";step(0);};
st.onclick=function(){stop=true;};})();</script>';
}
