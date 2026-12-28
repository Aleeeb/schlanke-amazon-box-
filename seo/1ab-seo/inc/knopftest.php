<?php
/**
 * A/B-Test für den Text des Kommentarknopfs (ab 0.22.5).
 *
 * Variante A: lustiger Text je Seite, Variante B: schlicht „Kommentar abschicken“ in der Seitensprache.
 * Gewürfelt wird bei jedem Seitenaufruf im Browser (nichts wird gespeichert, keine Cookies, auch nicht
 * im Browser-Speicher), damit der Test mit Seiten-Zwischenspeicher (Varnish) funktioniert.
 * Gezählt werden nur Zahlen: Aufrufe mit sichtbarem Kommentarformular je Variante und die Kommentare,
 * die mit der Variante abgeschickt wurden. Es werden keine IP-Adressen und keine Kennungen gespeichert.
 * Auswertung: Dashboard-Kasten „Knopftext-Test“. Abschalten: define( 'AB_SEO_KNOPFTEST', false ) oder Filter ab_seo_knopftest.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ist der Test aktiv?
 *
 * @return bool
 */
function ab_seo_knopftest_aktiv() {
	if ( defined( 'AB_SEO_KNOPFTEST' ) && ! AB_SEO_KNOPFTEST ) {
		return false;
	}
	return (bool) apply_filters( 'ab_seo_knopftest', true );
}

/**
 * Die beiden Knopftexte dieser Seite.
 *
 * @return array{A:string,B:string}
 */
function ab_seo_knopftest_texte() {
	$lustig = array(
		'schneckenhilfe.de'  => 'Kommentar loskriechen lassen',
		'federhilfe.de'      => 'Kommentar losflattern lassen',
		'maulwurfhilfe.de'   => 'Kommentar ans Licht buddeln',
		'zeckenhilfe.de'     => 'Kommentar festbeißen lassen',
		'rattenhilfe.net'    => 'Kommentar loshuschen lassen',
		'hilftachtsam.de'    => 'Achtsam abschicken',
		'slughelp.com'       => 'Leave my slime trail',
		'ayuda-babosas.com'  => 'Dejar mi rastro',
		'aide-limaces.info'  => 'Laisser ma trace',
	);
	$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$host = preg_replace( '/^www\./', '', $host );
	$schlicht = ab_seo_tx( array( 'de' => 'Kommentar abschicken', 'en' => 'Send comment', 'es' => 'Enviar comentario', 'fr' => 'Envoyer le commentaire' ) );
	$a        = isset( $lustig[ $host ] ) ? $lustig[ $host ] : '';
	return array(
		'A' => (string) apply_filters( 'ab_seo_knopftest_text_a', $a, $host ),
		'B' => (string) apply_filters( 'ab_seo_knopftest_text_b', $schlicht, $host ),
	);
}

/**
 * Zähler (Aufrufe) lesen.
 *
 * @return array{A:int,B:int}
 */
function ab_seo_knopftest_zaehler() {
	$z = get_option( 'ab_seo_knopftest', array() );
	return array(
		'A' => isset( $z['A'] ) ? (int) $z['A'] : 0,
		'B' => isset( $z['B'] ) ? (int) $z['B'] : 0,
	);
}

/**
 * Skript im Fuß der Seite: würfeln, Text setzen, Variante ins Formular schreiben, Aufruf melden.
 */
add_action(
	'wp_footer',
	function () {
		if ( ! ab_seo_knopftest_aktiv() || ! is_singular() || ! comments_open() ) {
			return;
		}
		$t = ab_seo_knopftest_texte();
		if ( '' === $t['A'] || '' === $t['B'] ) {
			return;
		}
		$daten = array(
			'A'    => $t['A'],
			'B'    => $t['B'],
			'rest' => esc_url_raw( rest_url( 'ab-seo/v1/knopf' ) ),
		);
		?>
<script>
(function(){
	var d=<?php echo wp_json_encode( $daten ); ?>;
	var f=document.getElementById('commentform');
	if(!f){return;}
	var v=Math.random()<0.5?'A':'B';
	function setze(){
		var b=f.querySelector('[type=submit]');
		if(!b){return;}
		if(b.tagName==='INPUT'){b.value=d[v];}else{b.textContent=d[v];}
	}
	var h=document.createElement('input');
	h.type='hidden';h.name='ab_seo_knopf';h.value=v;f.appendChild(h);
	setze();
	setTimeout(setze,400);
	setTimeout(setze,1500);
	var gemeldet=false;
	function melden(){
		if(gemeldet){return;}
		gemeldet=true;
		var daten=JSON.stringify({v:v});
		if(navigator.sendBeacon){
			navigator.sendBeacon(d.rest,new Blob([daten],{type:'application/json'}));
		}else if(window.fetch){
			fetch(d.rest,{method:'POST',headers:{'Content-Type':'application/json'},body:daten,keepalive:true});
		}
	}
	if('IntersectionObserver' in window){
		var io=new IntersectionObserver(function(e){
			if(e[0].isIntersecting){melden();io.disconnect();}
		},{threshold:0.5});
		var ziel=f.querySelector('[type=submit]')||f;
		io.observe(ziel);
	}
})();
</script>
		<?php
	},
	100
);

/**
 * Aufruf zählen (nur A oder B, sonst nichts).
 */
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'ab-seo/v1',
			'/knopf',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => function ( WP_REST_Request $r ) {
					if ( ! ab_seo_knopftest_aktiv() ) {
						return new WP_REST_Response( null, 204 );
					}
					$v = $r->get_param( 'v' );
					if ( 'A' === $v || 'B' === $v ) {
						$z       = ab_seo_knopftest_zaehler();
						$z[ $v ] = $z[ $v ] + 1;
						update_option( 'ab_seo_knopftest', $z, false );
					}
					return new WP_REST_Response( null, 204 );
				},
			)
		);
	}
);

/**
 * Variante am Kommentar festhalten.
 */
add_action(
	'comment_post',
	function ( $id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$v = isset( $_POST['ab_seo_knopf'] ) ? sanitize_text_field( wp_unslash( $_POST['ab_seo_knopf'] ) ) : '';
		if ( 'A' === $v || 'B' === $v ) {
			add_comment_meta( $id, 'ab_seo_knopf', $v, true );
		}
	}
);

/**
 * Auswertung im Dashboard.
 */
add_action(
	'wp_dashboard_setup',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! ab_seo_knopftest_aktiv() ) {
			return;
		}
		wp_add_dashboard_widget(
			'ab_seo_knopftest',
			'Knopftext-Test (A/B)',
			function () {
				$t = ab_seo_knopftest_texte();
				$z = ab_seo_knopftest_zaehler();
				global $wpdb;
				$k = array( 'A' => 0, 'B' => 0 );
				foreach ( array( 'A', 'B' ) as $v ) {
					$k[ $v ] = (int) $wpdb->get_var(
						$wpdb->prepare(
							"SELECT COUNT(*) FROM {$wpdb->commentmeta} m JOIN {$wpdb->comments} c ON c.comment_ID = m.comment_id WHERE m.meta_key = 'ab_seo_knopf' AND m.meta_value = %s AND c.comment_approved IN ('1','0')",
							$v
						)
					);
				}
				echo '<table class="widefat striped"><thead><tr><th>Variante</th><th>Knopftext</th><th>Aufrufe</th><th>Kommentare</th><th>Quote</th></tr></thead><tbody>';
				foreach ( array( 'A', 'B' ) as $v ) {
					$q = $z[ $v ] > 0 ? number_format_i18n( 100 * $k[ $v ] / $z[ $v ], 2 ) . ' %' : '–';
					echo '<tr><td>' . esc_html( $v ) . '</td><td>' . esc_html( $t[ $v ] ) . '</td><td>' . (int) $z[ $v ] . '</td><td>' . (int) $k[ $v ] . '</td><td>' . esc_html( $q ) . '</td></tr>';
				}
				echo '</tbody></table>';
				echo '<p class="description">Aufruf = Kommentarformular war zur Hälfte sichtbar. Kommentare ohne Spam. Sinnvoll auswerten erst ab einigen tausend Aufrufen je Variante; Kommentare sind selten, ein Unterschied muss deutlich sein.</p>';
			}
		);
	}
);
