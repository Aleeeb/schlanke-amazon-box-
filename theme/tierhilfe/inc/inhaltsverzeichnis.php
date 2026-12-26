<?php
/**
 * Tierhilfe – Inhaltsverzeichnis, vom Theme selbst gebaut (Ersatz für das Plugin „Table of Contents Plus“).
 *
 * Aufgabe: Beim Ausgeben eines Beitrags oder einer Seite werden die Überschriften (h2 bis h4, einstellbar) gelesen, mit Sprungmarken
 * versehen und als nummeriertes Verzeichnis vor der ersten Überschrift eingefügt. Ohne JavaScript und ohne weitere Dateien:
 * Auf- und Zuklappen erledigt das HTML-Element <details>. Die Sprungmarken (id an der Überschrift) sehen genauso aus wie beim
 * Plugin („Como_puedes_hacer_una_campana“: ohne Akzente und Satzzeichen, Leerzeichen als _), damit bestehende Links auf
 * Abschnitte weiter gehen. Das Verzeichnis ist ein <div role="navigation" data-nosnippet> mit echten Links #sprungmarke wie das
 * Plugin es hatte; so können Suchmaschinen die Abschnitte weiter als „Sprung zu“-Links in den Ergebnissen zeigen.
 *
 * Weitere Bausteine hier: [no_toc] im Text schaltet das Verzeichnis für diese Seite ab (wie beim Plugin); das Widget „Tierhilfe:
 * Inhaltsverzeichnis“ zeigt dasselbe Verzeichnis in der Seitenleiste; läuft noch das Plugin, bleibt das Theme stumm (kein Doppel).
 * Die Gestaltung steht in css/verzeichnis.css (wird nur geladen, wenn sie gebraucht wird, siehe inc/bausteine.php).
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sprungmarke für eine Überschrift nach dem Muster des Plugins: Akzente weg, Satzzeichen weg, Leerzeichen zu _.
 *
 * @param string $text     Text der Überschrift (HTML erlaubt).
 * @param array  $benutzt  Bereits vergebene Sprungmarken dieser Seite (wird ergänzt).
 * @return string
 */
function tierhilfe_toc_sprungmarke( $text, array &$benutzt ) {
	// Wie das Plugin: WordPress setzt „–“ als &#8211;, im Anker bleibt davon „8211“ stehen (so gehen alte Links weiter).
	$roh   = html_entity_decode( (string) preg_replace( '/&#(\d+);/', '$1', wp_strip_all_tags( $text, false ) ), ENT_QUOTES, 'UTF-8' );
	$roh   = remove_accents( $roh );
	$roh   = preg_replace( '/[^A-Za-z0-9 _\-]+/', '', $roh );
	$roh   = str_replace( ' ', '_', trim( (string) preg_replace( '/\s+/', ' ', (string) $roh ) ) );
	$basis = '' !== $roh ? $roh : 'Abschnitt';
	$marke = $basis;
	$zahl  = 2;
	while ( isset( $benutzt[ $marke ] ) ) {
		$marke = $basis . '_' . $zahl;
		++$zahl;
	}
	$benutzt[ $marke ] = true;
	return $marke;
}

/**
 * Merkt sich oder liefert die Einträge des Verzeichnisses der aktuellen Seite (für das Widget).
 *
 * @param array|null $neu Neue Einträge zum Merken, oder null zum Lesen.
 * @return array Einträge: array( 'ebene' => int, 'marke' => string, 'text' => string ).
 */
function tierhilfe_toc_eintraege( $neu = null ) {
	static $eintraege = array();
	if ( is_array( $neu ) ) {
		$eintraege = $neu;
	}
	return $eintraege;
}

/**
 * Ist das Verzeichnis für diese Seite abgeschaltet ([no_toc])?
 *
 * @param bool|null $setzen True zum Abschalten, false zum Zurücksetzen, null zum Lesen.
 * @return bool
 */
function tierhilfe_toc_aus( $setzen = null ) {
	static $aus = false;
	if ( null !== $setzen ) {
		$aus = (bool) $setzen;
	}
	return $aus;
}

/**
 * Kurzcode [no_toc]: schaltet das Verzeichnis für diese Seite ab, gibt selbst nichts aus.
 *
 * @return string
 */
function tierhilfe_toc_kurzcode_aus() {
	tierhilfe_toc_aus( true );
	return '';
}
add_shortcode( 'no_toc', 'tierhilfe_toc_kurzcode_aus' );

/**
 * Vor jedem Text: [no_toc] vom vorigen Text vergessen (der Kurzcode läuft erst danach, bei Priorität 11).
 *
 * @param string $inhalt Text des Beitrags.
 * @return string
 */
function tierhilfe_toc_zuruecksetzen( $inhalt ) {
	tierhilfe_toc_aus( false );
	return $inhalt;
}
add_filter( 'the_content', 'tierhilfe_toc_zuruecksetzen', 1 );

/**
 * Soll auf dieser Seite ein Verzeichnis entstehen? Nur Beitrag oder (wenn gewünscht) Seite, nur im Hauptinhalt.
 *
 * @return bool
 */
function tierhilfe_toc_gefragt() {
	if ( is_admin() || is_feed() || ! is_singular() || ! is_main_query() || ! in_the_loop() || post_password_required() ) {
		return false;
	}
	if ( is_front_page() ) {   // beta.25: Startseite nie mit Inhaltsverzeichnis
		return false;
	}
	if ( is_singular( 'post' ) ) {
		return true;
	}
	return is_page() && (bool) tierhilfe_wert( 'toc_seiten' );
}

/**
 * Baut aus den Einträgen die verschachtelte, nummerierte Liste (Nummern wie 1, 1.1, 2.3 im Text, ohne Skript).
 *
 * @param array $eintraege Einträge: array( 'ebene' => int, 'marke' => string, 'text' => string ).
 * @param string $klasse   Zusätzliche Klasse der obersten Liste.
 * @return string
 */
function tierhilfe_toc_liste( array $eintraege, $klasse = '' ) {
	if ( ! $eintraege ) {
		return '';
	}
	$basis   = min( wp_list_pluck( $eintraege, 'ebene' ) );
	$tiefe   = 0;
	$zaehler = array();
	$html    = '';
	foreach ( $eintraege as $eintrag ) {
		$ziel = max( 1, min( (int) $eintrag['ebene'] - $basis + 1, $tiefe + 1 ) );
		if ( $ziel > $tiefe ) {
			$html .= '<ol class="th-toc__liste' . ( 0 === $tiefe && '' !== $klasse ? ' ' . esc_attr( $klasse ) : '' ) . '">';
			++$tiefe;
			$zaehler[ $tiefe ] = 0;
		} else {
			$html .= '</li>';
			while ( $tiefe > $ziel ) {
				$html .= '</ol></li>';
				--$tiefe;
			}
		}
		++$zaehler[ $ziel ];
		$nummer = implode( '.', array_slice( $zaehler, 0, $ziel ) );
		$html  .= '<li><a href="#' . esc_attr( $eintrag['marke'] ) . '"><span class="th-toc__nr">' . esc_html( $nummer ) . '</span> ' . esc_html( $eintrag['text'] ) . '</a>';
	}
	$html .= '</li>';
	while ( $tiefe > 1 ) {
		$html .= '</ol></li>';
		--$tiefe;
	}
	return $html . '</ol>';
}

/**
 * Titel des Verzeichnisses: eigener Text aus dem Customizer oder das übersetzte „Contents“.
 *
 * @return string
 */
function tierhilfe_toc_titel() {
	$titel = trim( (string) tierhilfe_wert( 'toc_titel' ) );
	return '' !== $titel ? $titel : __( 'Contents', 'tierhilfe' );
}

/**
 * Das fertige Verzeichnis im Text (aufklappbar; ab „toc_zu“ Einträgen zunächst zugeklappt).
 *
 * @param array $eintraege Einträge.
 * @return string
 */
function tierhilfe_toc_kasten( array $eintraege ) {
	$titel = tierhilfe_toc_titel();
	$zu    = (int) tierhilfe_wert( 'toc_zu' );
	$klapp = (bool) tierhilfe_wert( 'toc_klapp' ); // beta.44: offen, Unterpunkte hinter Pfeilen.
	$offen = $klapp || 0 === $zu || count( $eintraege ) <= $zu;
	$html  = '<div id="th-toc" class="th-toc' . ( $offen ? '' : ' th-toc--lang' ) . ( $klapp ? ' th-toc--klapp' : '' ) . '" data-zeigen="' . esc_attr__( 'show', 'tierhilfe' ) . '" role="navigation" aria-label="' . esc_attr( $titel ) . '" data-nosnippet><details' . ( $offen ? ' open' : '' ) . '><summary class="th-toc__kopf"><span class="th-toc__titel">' . esc_html( $titel ) . '</span> <span class="th-toc__schalter" aria-hidden="true">[<span class="th-toc__aus">' . esc_html__( 'hide', 'tierhilfe' ) . '</span><span class="th-toc__an">' . esc_html__( 'show', 'tierhilfe' ) . '</span>]</span></summary>' . tierhilfe_toc_liste( $eintraege ) . '</details></div>';
	return $klapp ? $html . wp_get_inline_script_tag( tierhilfe_toc_klapp_js() ) : $html;
}

/**
 * Skript direkt hinter dem Kasten: je Hauptpunkt mit Unterpunkten ein Pfeil-Knopf. Ohne Skript bleibt alles sichtbar.
 *
 * @return string
 */
function tierhilfe_toc_klapp_js() {
	return <<<'JS'
(function(){var t=document.getElementById('th-toc');if(!t){return;}
t.querySelectorAll(':scope>details>.th-toc__liste>li').forEach(function(li,i){var u=li.querySelector(':scope>.th-toc__liste');if(!u){return;}
u.hidden=true;u.id='th-toc-unter-'+i;li.classList.add('th-hat-unter');
var b=document.createElement('button');b.type='button';b.className='th-toc__pfeil';b.setAttribute('aria-expanded','false');b.setAttribute('aria-controls',u.id);
b.setAttribute('aria-label',t.dataset.zeigen+': '+li.querySelector(':scope>a').textContent.replace(/^[\d.]+\s*/,''));
b.addEventListener('click',function(){u.hidden=!u.hidden;b.setAttribute('aria-expanded',String(!u.hidden));});
li.insertBefore(b,u);});})();
JS;
}

/**
 * Filter auf den Text: Sprungmarken setzen, Verzeichnis vor der ersten Überschrift einfügen, Einträge fürs Widget merken.
 *
 * @param string $inhalt Text des Beitrags.
 * @return string
 */
function tierhilfe_toc_inhalt( $inhalt ) {
	$inhalt = (string) $inhalt;
	$kasten = (bool) tierhilfe_wert( 'toc_aktiv' );
	$widget = is_active_widget( false, false, 'tierhilfe_toc', true );
	if ( ! ( $kasten || $widget ) || ! tierhilfe_toc_gefragt() ) {
		return $inhalt;
	}
	if ( tierhilfe_toc_aus() || false !== strpos( $inhalt, 'id="toc_container"' ) || false !== strpos( $inhalt, 'id="th-toc"' ) ) {
		tierhilfe_toc_eintraege( array() );
		return $inhalt;
	}
	$tiefe    = max( 2, min( 4, (int) tierhilfe_wert( 'toc_ebenen' ) ) );
	$benutzt  = array();
	$eintraege = array();
	$erste    = true;
	$neu      = preg_replace_callback(
		'#<h([2-4])(\s[^>]*)?>(.*?)</h\1>#is',
		function ( $t ) use ( &$eintraege, &$benutzt, &$erste, $tiefe ) {
			$ebene  = (int) $t[1];
			$attr   = isset( $t[2] ) ? $t[2] : '';
			$innen  = $t[3];
			$klar   = trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $innen ), ENT_QUOTES, 'UTF-8' ) ) );
			if ( $ebene > $tiefe || '' === $klar ) {
				return $t[0];
			}
			if ( preg_match( '/\sid=(["\'])([^"\']+)\1/i', $attr, $i ) ) {
				$marke          = $i[2];
				$benutzt[ $marke ] = true;
			} else {
				$marke = tierhilfe_toc_sprungmarke( $innen, $benutzt );
				$attr .= ' id="' . esc_attr( $marke ) . '"';
			}
			$eintraege[] = array(
				'ebene' => $ebene,
				'marke' => $marke,
				'text'  => $klar,
			);
			$vorne = $erste ? '<!--th-toc-->' : '';
			$erste = false;
			return $vorne . '<h' . $ebene . $attr . '>' . $innen . '</h' . $ebene . '>';
		},
		$inhalt
	);
	if ( null === $neu || count( $eintraege ) < max( 2, (int) tierhilfe_wert( 'toc_min' ) ) ) {
		tierhilfe_toc_eintraege( array() );
		return str_replace( '<!--th-toc-->', '', (string) $neu );
	}
	tierhilfe_toc_eintraege( $eintraege );
	return $kasten ? tierhilfe_toc_einsetzen( $neu, tierhilfe_toc_kasten( $eintraege ) ) : str_replace( '<!--th-toc-->', '', $neu );
}
add_filter( 'the_content', 'tierhilfe_toc_inhalt', 200 );

/**
 * Setzt das Verzeichnis ein. Gibt es davor oder im ersten Abschnitt ein Hochkantbild mit Bildunterschrift
 * (oder ein Bild mit der Klasse „th-neben-toc“), rückt es neben das Verzeichnis (am Handy darunter).
 *
 * @param string $inhalt Text mit der Marke <!--th-toc-->.
 * @param string $kasten Fertiges Verzeichnis.
 * @return string
 */
function tierhilfe_toc_einsetzen( $inhalt, $kasten ) {
	$marke = strpos( $inhalt, '<!--th-toc-->' );
	$bild  = '';
	if ( false !== $marke && preg_match_all( '#<figure\b[^>]*>(?:(?!</?figure\b).)*</figure>#is', $inhalt, $f, PREG_OFFSET_CAPTURE ) ) {
		// Gesucht wird nur bis zur zweiten Überschrift ab dem Verzeichnis.
		$ende = preg_match_all( '#<h2\b#i', $inhalt, $h, PREG_OFFSET_CAPTURE, $marke ) > 1 ? $h[0][1][1] : strlen( $inhalt );
		foreach ( $f[0] as $treffer ) {
			list( $html, $stelle ) = $treffer;
			$gewaehlt = false !== strpos( $html, 'th-neben-toc' );
			$hochkant = false !== stripos( $html, '<figcaption' )
				&& preg_match( '#<img\b[^>]*\swidth=["\'](\d+)#i', $html, $b )
				&& preg_match( '#<img\b[^>]*\sheight=["\'](\d+)#i', $html, $hoehe )
				&& (int) $hoehe[1] > 1.1 * (int) $b[1];
			if ( $gewaehlt || ( '' === $bild && $hochkant && $stelle < $ende ) ) {
				$bild = $html;
				if ( $gewaehlt ) {
					break;
				}
			}
		}
	}
	// beta.161: Steht direkt vor dem Verzeichnis ein Bild mit Bildunterschrift (auch Querformat), rückt es daneben.
	if ( '' === $bild && false !== $marke && preg_match( '#(<figure\b(?:(?!</?figure\b).)*</figure>)\s*$#is', substr( $inhalt, 0, $marke ), $vor ) && false !== stripos( $vor[1], '<figcaption' ) ) {
		$bild = $vor[1];
	}
	if ( '' === $bild ) {
		return str_replace( '<!--th-toc-->', $kasten, $inhalt );
	}
	$inhalt = str_replace( $bild, '', $inhalt );
	return str_replace( '<!--th-toc-->', '<div class="th-toc-reihe"><div class="th-toc-reihe__toc">' . $kasten . '</div>' . $bild . '</div>', $inhalt );
}

/**
 * Widget „Inhaltsverzeichnis“: dieselben Einträge wie im Text, für die Seitenleiste.
 */
class Tierhilfe_Toc_Widget extends WP_Widget {

	/**
	 * Registriert das Widget.
	 */
	public function __construct() {
		parent::__construct(
			'tierhilfe_toc',
			__( 'Speed and Light: Table of contents', 'tierhilfe' ),
			array(
				'classname'             => 'th-toc-widget',
				'show_instance_in_rest' => true,
				'description'           => __( 'Shows the table of contents of the current post or page.', 'tierhilfe' ),
			)
		);
	}

	/**
	 * Ausgabe im Frontend; ohne Verzeichnis auf dieser Seite bleibt das Widget leer.
	 *
	 * @param array $args     Rahmen des Widgets.
	 * @param array $instance Einstellungen des Widgets.
	 */
	public function widget( $args, $instance ) {
		$eintraege = tierhilfe_toc_eintraege();
		if ( ! $eintraege ) {
			return;
		}
		$titel = isset( $instance['titel'] ) ? trim( (string) $instance['titel'] ) : '';
		$titel = '' !== $titel ? $titel : tierhilfe_toc_titel();
		$titel = (string) apply_filters( 'widget_title', $titel, $instance, $this->id_base );
		echo wp_kses_post( $args['before_widget'] );
		echo wp_kses_post( $args['before_title'] ) . esc_html( $titel ) . wp_kses_post( $args['after_title'] );
		echo '<nav aria-label="' . esc_attr( $titel ) . '">' . tierhilfe_toc_liste( $eintraege, 'th-toc__liste--widget' ) . '</nav>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Liste wird oben escaped gebaut.
		echo wp_kses_post( $args['after_widget'] );
	}

	/**
	 * Formular im Backend: nur der Titel.
	 *
	 * @param array $instance Einstellungen des Widgets.
	 * @return string
	 */
	public function form( $instance ) {
		$titel = isset( $instance['titel'] ) ? (string) $instance['titel'] : '';
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'titel' ) ); ?>"><?php esc_html_e( 'Title', 'tierhilfe' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'titel' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'titel' ) ); ?>" type="text" value="<?php echo esc_attr( $titel ); ?>">
		</p>
		<?php
		return '';
	}

	/**
	 * Speichern: Titel als Text.
	 *
	 * @param array $neu Neue Eingaben.
	 * @param array $alt Bisherige Einstellungen.
	 * @return array
	 */
	public function update( $neu, $alt ) {
		unset( $alt );
		return array( 'titel' => isset( $neu['titel'] ) ? sanitize_text_field( $neu['titel'] ) : '' );
	}
}

/**
 * Meldet das Widget bei WordPress an.
 */
function tierhilfe_toc_widget_anmelden() {
	register_widget( 'Tierhilfe_Toc_Widget' );
}
add_action( 'widgets_init', 'tierhilfe_toc_widget_anmelden' );
