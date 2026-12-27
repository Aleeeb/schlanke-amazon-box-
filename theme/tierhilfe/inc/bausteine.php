<?php
/**
 * Tierhilfe – Baustein-CSS nur laden, wenn der Baustein auf der Seite vorkommt.
 *
 * Aufgabe: style.css ist das schlanke Kern-CSS (≤ 20 KB). Alles, was nicht jede Seite braucht, liegt als kleine
 * Datei in css/ und wird hier im Kopf der Seite eingebunden, sobald es gebraucht wird. Die Entscheidung fällt
 * vorher (im Kopf), damit nichts nachrutscht: aus Seitentyp, Einstellungen, aktiven Plugins und Merkmalen im
 * Text des Beitrags und der Widgets. Ist man unsicher, wird eher geladen als weggelassen.
 *
 * Ausgeliefert werden Kern + gewählte Bausteine als EINE gecachte Datei je Kombination (uploads/tierhilfe/),
 * notfalls einzeln. Sicherheitsschalter: Customizer > Layout > „Alle Bausteine immer laden“ (th_bausteine_immer) oder
 * add_filter( 'tierhilfe_bausteine', function ( $b ) { $b['toc'] = true; return $b; } );
 * Tabelle aller Bausteine und ihrer Bedingungen: DESIGN.md, Abschnitt 5.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Text, in dem nach Merkmalen gesucht wird: Inhalt des angezeigten Beitrags und der Text-/HTML-/Block-Widgets
 * in den Bereichen, die auf dieser Seite wirklich erscheinen (Footer immer, Seitenleiste nur, wenn sie an ist).
 *
 * @return string
 */
function tierhilfe_baustein_text() {
	static $text = null;
	if ( null !== $text ) {
		return $text;
	}
	$text = '';
	if ( is_singular() ) {
		$beitrag = get_queried_object();
		if ( $beitrag instanceof WP_Post ) {
			$text .= $beitrag->post_content;
		}
	}
	$bereiche = array( 'footer-1', 'footer-2', 'footer-3', 'footer-4' );
	if ( 'aus' !== tierhilfe_seitenleiste_position() ) {
		$bereiche = array_merge( $bereiche, array( 'sidebar-1', 'th-mitlaufend' ) );
	}
	$alle     = wp_get_sidebars_widgets();
	$optionen = array();
	foreach ( $bereiche as $bereich ) {
		foreach ( isset( $alle[ $bereich ] ) ? (array) $alle[ $bereich ] : array() as $widget_id ) {
			if ( ! preg_match( '/^(custom_html|text|block)-(\d+)$/', (string) $widget_id, $teile ) ) {
				continue;
			}
			if ( ! isset( $optionen[ $teile[1] ] ) ) {
				$optionen[ $teile[1] ] = (array) get_option( 'widget_' . $teile[1], array() );
			}
			$widget = isset( $optionen[ $teile[1] ][ $teile[2] ] ) ? (array) $optionen[ $teile[1] ][ $teile[2] ] : array();
			$text  .= ' ' . ( isset( $widget['content'] ) ? (string) $widget['content'] : '' ) . ' ' . ( isset( $widget['text'] ) ? (string) $widget['text'] : '' );
		}
	}
	return $text;
}

/**
 * Zeigt diese Seite den Hero (Theme-Startseite mit Hero oder Seitenvorlage „Video-Kopf“)?
 *
 * @return bool
 */
function tierhilfe_hat_hero() {
	if ( is_page_template( 'page-templates/video-kopf.php' ) ) {
		return true;
	}
	return 'theme' === tierhilfe_start_modus() && tierhilfe_wert( 'hero_an' );
}

/**
 * Welcher Startseiten-Modus gilt gerade? theme | seite | '' (keine Startseite oder Seite 2 ff.).
 *
 * @return string
 */
function tierhilfe_start_modus() {
	if ( ! is_front_page() || is_paged() ) {
		return '';
	}
	$modus    = tierhilfe_wert( 'start_modus' );
	$statisch = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) > 0;
	if ( 'auto' === $modus ) {
		$modus = $statisch ? 'seite' : 'theme';
	}
	return 'seite' === $modus && ! $statisch ? '' : $modus;
}

/**
 * Welche Bausteine braucht diese Seite? Schlüssel = Dateiname in css/ ohne .css.
 *
 * @return array<string,bool>
 */
function tierhilfe_bausteine() {
	$text      = tierhilfe_baustein_text();
	$einzeln   = is_singular();
	$id        = (int) get_queried_object_id();
	$theme     = 'theme' === tierhilfe_start_modus();
	$finde     = function ( $muster ) use ( $text ) {
		return '' !== $text && (bool) preg_match( $muster, $text );
	};
	$tiere     = $finde( '/\bsm-crawl\b/' );
	$bausteine = array(
		'hero'            => tierhilfe_hat_hero() || tierhilfe_fuss_video() || $finde( '/\bth-hero\b/' ),
		'start'           => $theme && ( tierhilfe_wert( 'start_kacheln' ) || tierhilfe_wert( 'start_schritte' ) ),
		'titelbild'       => $einzeln && $id && has_post_thumbnail( $id ),
		'verzeichnis'     => ( $einzeln && tierhilfe_wert( 'toc_aktiv' ) ) || is_active_widget( false, false, 'tierhilfe_toc', true ),
		'beitragsnav'     => $einzeln && is_singular( 'post' ),
		'karten'          => ! $einzeln || $theme,
		'kommentare'      => $einzeln && $id && ( comments_open( $id ) || get_comments_number( $id ) > 0 ),
		'video'           => $finde( '/\brh-yt\b/' ),
		'tabelle'         => $finde( '/<table|wp:table/i' ),
		'muster'          => $finde( '/\b(th-hinweis|th-dank|sh-danke)\b/' ),
		'farbklassen'     => $finde( '/has-[a-z0-9-]+-(background-|border-)?color|var\(--(wp--preset--|contrast|base|accent|nv-)|var:preset\|/' ),
		'sab'             => $finde( '/\[amz_|\bsab-/' ),
		'weiterlesen'     => ( is_singular( 'post' ) && ( class_exists( 'AB1_Weiterlesen' ) || class_exists( 'Mini_Statistik' ) ) ) || $finde( '/\bab1(wl|p)\b/' ),
		'sm'              => $finde( '/\bsm-(box|rec|kicker|prods|prod|world|btn)\b/' ),
		// Endblock und Hinweis-Widget (früher im Zusätzlichen CSS des alten Themes); Reihenfolge wie früher, nach „sm“.
		'endblock'        => $finde( '/\bsm-(world|full|strip)\b/' ),
		'endblock-tiere'  => $tiere,
		'endblock-tiere2' => $tiere,
		'hinweis'         => $finde( '/\b(uh-box|sh-pop)\b/' ),
		'hero-bloecke'    => $finde( '/class="[^"]*\b(fh|mh|al)-[a-z]/' ),
		'toc'             => ( $einzeln && class_exists( 'toc' ) ) || is_active_widget( false, false, 'toc-widget' ) || $finde( '/\[toc|\btoc_/' ),
		'seitenleiste'    => 'aus' !== tierhilfe_seitenleiste_position(),
		'favoriten'       => is_active_widget( false, false, 'tierhilfe_favoriten', true ) || ( tierhilfe_mix_aktiv() && (bool) tierhilfe_mix_top() ),
		'petition'        => is_active_widget( false, false, 'tierhilfe_petition', true ) || $finde( '/\\[th_petition|\\bth-petition\\b/' ),
		'fuss'            => true,
		'vorne'           => is_front_page() && ! is_paged(),
		'bilder'          => $einzeln && ! is_front_page(),
		'fuss-themen'     => $finde( '/\bth-themen\b/' ),
		'oben'            => (bool) tierhilfe_wert( 'nach_oben' ),
		'kopf'            => true,
		// beta.170: kleine Lichtakzente (Kopfkarte, Überschriften, Knöpfe, Hinweise); ca. 2 KB, mit gebündelt.
		'licht'           => true,
		'fuss-wunsch'     => '' !== trim( (string) tierhilfe_wert( 'fuss_wunsch' ) ),
		'autorenbox'      => ( ( $einzeln && is_singular( 'post' ) ) || ( is_front_page() && ! is_paged() && 'page' === get_option( 'show_on_front' ) ) ) && tierhilfe_wert( 'autorenbox' ),
		'starbox'         => ( is_singular( 'post' ) && ( class_exists( 'ABH_Classes_ObjController' ) || defined( 'ABH_VERSION' ) ) ) || $finde( '/\[starbox|\babh_/' ),
	);
	// Knöpfe zuletzt: gelten für Hinweis-Widget, Produktknöpfe und Theme-Knöpfe und überschreiben deren Grundform.
	$bausteine['knoepfe'] = $bausteine['hinweis'] || $bausteine['sab'] || $bausteine['sm'] || $bausteine['kommentare'] || $bausteine['seitenleiste'];
	// Nachtmodus ganz am Ende, damit er alle Bausteine überschreibt.
	$bausteine['nacht'] = (bool) tierhilfe_wert( 'nachtmodus' );
	if ( tierhilfe_wert( 'bausteine_immer' ) ) {
		$bausteine = array_merge( array_fill_keys( array_keys( $bausteine ), true ), array( 'nacht' => $bausteine['nacht'] ) );
	}
	return (array) apply_filters( 'tierhilfe_bausteine', $bausteine );
}

/**
 * Bindet die benötigten Bausteine ein: Kern und Bausteine als EINE Datei je Kombination (so viele Anfragen wie
 * früher mit der einen style.css), gecacht in uploads/tierhilfe/bausteine-<Kennung>.css. Seiten ohne Bausteine
 * laden nur style.css. Kann die Datei nicht geschrieben werden, kommen style.css und die einzelnen Dateien aus
 * css/ – es geht nie CSS verloren. Bündeln abschalten: add_filter( 'tierhilfe_bausteine_buendeln', '__return_false' );
 */
function tierhilfe_bausteine_laden() {
	$namen = array();
	foreach ( tierhilfe_bausteine() as $name => $an ) {
		$name = sanitize_file_name( (string) $name );
		if ( $an && is_readable( get_template_directory() . '/css/' . $name . '.css' ) ) {
			$namen[] = $name;
		}
	}
	if ( ! $namen ) {
		return;
	}
	$buendel = tierhilfe_bausteine_buendel( $namen );
	$stile   = wp_styles();
	if ( $buendel && isset( $stile->registered['tierhilfe'] ) ) {
		// Kern + Bausteine in einer Datei: so viele Anfragen wie vorher mit der einen style.css.
		$stile->registered['tierhilfe']->src = $buendel;
		$stile->registered['tierhilfe']->ver = null;
		return;
	}
	foreach ( $namen as $name ) {
		wp_enqueue_style( 'tierhilfe-' . $name, get_template_directory_uri() . '/css/' . $name . '.css', array( 'tierhilfe' ), tierhilfe_version() );
	}
}
add_action( 'wp_enqueue_scripts', 'tierhilfe_bausteine_laden', 20 );

/**
 * Adresse der gebündelten Datei für diese Bausteine; legt sie beim ersten Bedarf an.
 * Die Kennung im Namen hängt an Version, Namen und Änderungszeit der Quellen: Jede Änderung ergibt eine neue Datei.
 *
 * @param string[] $namen Bausteine (Dateinamen ohne .css).
 * @return string URL oder leer (dann einzeln laden).
 */
function tierhilfe_bausteine_buendel( $namen ) {
	if ( ! apply_filters( 'tierhilfe_bausteine_buendeln', true ) ) {
		return '';
	}
	$uploads = wp_upload_dir( null, false );
	if ( ! empty( $uploads['error'] ) ) {
		return '';
	}
	$quelle  = get_template_directory() . '/css/';
	$merkmal = tierhilfe_version() . '|kern:' . (int) filemtime( get_template_directory() . '/style.css' );
	foreach ( $namen as $name ) {
		$merkmal .= '|' . $name . ':' . (int) filemtime( $quelle . $name . '.css' );
	}
	$datei = 'tierhilfe/bausteine-' . substr( md5( $merkmal ), 0, 12 ) . '.css';
	$pfad  = trailingslashit( $uploads['basedir'] ) . $datei;
	$url   = trailingslashit( $uploads['baseurl'] ) . $datei;
	if ( file_exists( $pfad ) ) {
		return $url;
	}
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	if ( 'direct' !== get_filesystem_method() || ! WP_Filesystem() || ! wp_mkdir_p( dirname( $pfad ) ) ) {
		return '';
	}
	global $wp_filesystem;
	$css  = '/* Tierhilfe ' . tierhilfe_version() . ': Kern (style.css) + Bausteine ' . implode( ', ', $namen ) . ". Automatisch zusammengefügt (inc/bausteine.php), bitte in style.css bzw. css/ ändern. */\n";
	$css .= (string) $wp_filesystem->get_contents( get_template_directory() . '/style.css' ) . "\n";
	foreach ( $namen as $name ) {
		$css .= (string) $wp_filesystem->get_contents( $quelle . $name . '.css' ) . "\n";
	}
	// Erst unter einem Zwischennamen schreiben, dann umbenennen: Kein Besucher bekommt eine halbe Datei.
	$zwischen = $pfad . '.' . wp_generate_password( 8, false ) . '.tmp';
	if ( ! $wp_filesystem->put_contents( $zwischen, $css, FS_CHMOD_FILE ) ) {
		return '';
	}
	if ( ! $wp_filesystem->move( $zwischen, $pfad, true ) ) {
		$wp_filesystem->delete( $zwischen );
		return '';
	}
	return $url;
}

/**
 * Alte Bündel nach einem Theme-Update aufräumen (im Backend, einmal je Version). Die 40 neuesten bleiben liegen:
 * Seiten aus einem Zwischenspeicher (Cloudflare, Varnish) verweisen noch eine Weile auf sie.
 */
function tierhilfe_bausteine_aufraeumen() {
	if ( get_option( 'tierhilfe_buendel_version' ) === tierhilfe_version() ) {
		return;
	}
	update_option( 'tierhilfe_buendel_version', tierhilfe_version(), false );
	$uploads = wp_upload_dir( null, false );
	if ( empty( $uploads['error'] ) ) {
		$alle = (array) glob( trailingslashit( $uploads['basedir'] ) . 'tierhilfe/bausteine-*.css' );
		usort(
			$alle,
			function ( $x, $y ) {
				return (int) filemtime( $y ) - (int) filemtime( $x );
			}
		);
		foreach ( array_slice( $alle, 40 ) as $alt ) {
			wp_delete_file( $alt );
		}
	}
}
add_action( 'admin_init', 'tierhilfe_bausteine_aufraeumen' );

/**
 * Sicherheitsnetz: Fragt eine zwischengespeicherte Seite nach einem Bündel, das es nicht mehr gibt, wird auf ein
 * vollständiges aktuelles Bündel umgeleitet. Vorhandene Dateien liefert der Webserver selbst, ohne PHP.
 */
function tierhilfe_bausteine_ersatz() {
	$pfad = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
	if ( ! preg_match( '#/tierhilfe/bausteine-[0-9a-f]{12}\.css$#', $pfad ) ) {
		return;
	}
	$namen = array();
	foreach ( tierhilfe_bausteine() as $name => $an ) {
		// Alle Bausteine; nur der Nachtmodus richtet sich nach seiner Einstellung.
		if ( ( 'nacht' !== $name || $an ) && is_readable( get_template_directory() . '/css/' . $name . '.css' ) ) {
			$namen[] = $name;
		}
	}
	$url = tierhilfe_bausteine_buendel( $namen );
	if ( $url ) {
		header( 'Cache-Control: max-age=300' );
		wp_safe_redirect( $url, 302 );
		exit;
	}
}
add_action( 'template_redirect', 'tierhilfe_bausteine_ersatz', 0 );

/**
 * Alle Baustein-Dateien (für den Block-Editor, damit dort alles wie im Frontend aussieht).
 *
 * @return string[] Pfade relativ zum Theme.
 */
function tierhilfe_alle_bausteine() {
	// Ohne nacht.css: Der Editor bleibt hell.
	$dateien = array_diff( (array) glob( get_template_directory() . '/css/*.css' ), array( get_template_directory() . '/css/nacht.css' ), (array) glob( get_template_directory() . '/css/altstil-*.css' ) );
	return array_map(
		function ( $pfad ) {
			return 'css/' . basename( $pfad );
		},
		$dateien ? $dateien : array()
	);
}


/**
 * Weiterlesen-Kasten: nur volle Zeilen zeigen (3, 2 oder 1 Spalte je nach Breite). Überzählige Karten der letzten Zeile
 * bekommen data-vz (CSS blendet sie aus). Zählt nur sichtbare Karten, auch wenn das Plugin Karten per hidden/data-zx ausblendet.
 */
function tierhilfe_weiterlesen_volle_zeilen() {
	$an = tierhilfe_bausteine();
	if ( empty( $an['weiterlesen'] ) ) {
		return;
	}
	?>
<script>
(function(){function f(b){var u=b.querySelector("ul");if(!u)return;var c=getComputedStyle(u).gridTemplateColumns.split(" ").length||1,l=[].slice.call(u.children).filter(function(e){e.removeAttribute("data-vz");return !e.hidden&&!e.hasAttribute("data-zx")}),r=c>1?l.length%c:0;if(r&&l.length>c)for(var i=l.length-r;i<l.length;i++)l[i].setAttribute("data-vz","1")}
function s(){[].forEach.call(document.querySelectorAll("aside.ab1wl"),function(b){var t;function g(){clearTimeout(t);t=setTimeout(function(){f(b)},30)}f(b);if(window.ResizeObserver)new ResizeObserver(g).observe(b);if(window.MutationObserver)new MutationObserver(g).observe(b,{subtree:true,attributes:true,attributeFilter:["hidden","data-zx"]})})}
if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",s);else s()})();
</script>
	<?php
}
add_action( 'wp_footer', 'tierhilfe_weiterlesen_volle_zeilen', 60 );
