<?php
/**
 * robots.txt (ab 0.9.0): SEO- und GEO-freundlich, als echte Datei im Hauptordner.
 *
 * Warum eine echte Datei? Manche Hoster (z. B. DreamHost) liefern eine eigene
 * Standard-robots.txt aus, sobald im Hauptordner keine Datei liegt. Dann kommt die
 * von WordPress erzeugte nie an. Eine echte Datei hat immer Vorrang.
 *
 * Inhalt: alles erlauben, was Suchmaschinen und KI-Suchen brauchen (auch CSS/JS in
 * /wp-includes/), nur Verwaltung, interne Suche und Antwort-Links sperren,
 * KI-Crawler ausdrücklich willkommen heißen, Sitemap und llms.txt nennen.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const AB_SEO_ROBOTS_MARKE = '# 1AB SEO & Social';

/**
 * KI-Crawler und KI-Suchen, die ausdrücklich zugelassen werden (GEO).
 *
 * @return string[]
 */
function ab_seo_robots_ki_bots() {
	return array(
		'GPTBot',
		'OAI-SearchBot',
		'ChatGPT-User',
		'ClaudeBot',
		'Claude-SearchBot',
		'Claude-User',
		'PerplexityBot',
		'Perplexity-User',
		'Google-Extended',
		'Applebot-Extended',
		'Meta-ExternalAgent',
		'Amazonbot',
		'DuckAssistBot',
		'MistralAI-User',
		'CCBot',
	);
}

/**
 * KI-Crawler, die vor allem Trainingsdaten sammeln (nicht die Suche oder Antworten auf Nutzerfragen).
 * Auf Wunsch (Einstellung „KI-Training sperren“, ab 0.18.0) gesperrt; KI-Suchen und Assistenten bleiben erlaubt.
 *
 * @return string[]
 */
function ab_seo_robots_ki_training() {
	return array( 'GPTBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'Meta-ExternalAgent', 'CCBot' );
}

/**
 * Ist „KI-Training sperren“ eingeschaltet?
 *
 * @return bool
 */
function ab_seo_robots_training_gesperrt() {
	return '1' === (string) get_option( 'ab_seo_ki_training', '' );
}

/**
 * Der gewünschte Inhalt der robots.txt.
 *
 * @return string
 */
function ab_seo_robots_inhalt() {
	$regeln = "Allow: /\n"
		. "Disallow: /wp-admin/\n"
		. "Allow: /wp-admin/admin-ajax.php\n"
		. "Disallow: /?s=\n"
		. "Disallow: /search/\n"
		. "Disallow: /*?replytocom=\n";

	$t  = AB_SEO_ROBOTS_MARKE . "\n";
	$t .= "# Suchmaschinen und KI-Suchen sind willkommen. Gesperrt ist nur die Verwaltung,\n";
	$t .= "# die interne Suche und Antwort-Links von Kommentaren (doppelte Inhalte).\n";
	$t .= "# CSS, JavaScript und Bilder bleiben frei, damit Google die Seiten richtig sieht.\n\n";
	$t .= "User-agent: *\n" . $regeln . "\n";
	$t .= "# KI-Suchen und Assistenten: ausdruecklich erlaubt, damit Artikel zitiert werden koennen.\n";
	$gesperrt = ab_seo_robots_training_gesperrt() ? ab_seo_robots_ki_training() : array();
	foreach ( ab_seo_robots_ki_bots() as $bot ) {
		if ( ! in_array( $bot, $gesperrt, true ) ) {
			$t .= 'User-agent: ' . $bot . "\n";
		}
	}
	$t .= $regeln . "\n";
	if ( $gesperrt ) {
		$t .= "# KI-Training gesperrt (Einstellung in 1AB SEO). KI-Suchen und Assistenten oben bleiben erlaubt.\n";
		foreach ( $gesperrt as $bot ) {
			$t .= 'User-agent: ' . $bot . "\n";
		}
		$t .= "Disallow: /\n\n";
	}
	// Solange Yoast läuft, ist dessen Sitemap die gültige; danach die von WordPress.
	$sitemap = ( defined( 'WPSEO_VERSION' ) && ! ( function_exists( 'ab_seo_vorschau' ) && ab_seo_vorschau() ) ) ? '/sitemap_index.xml' : '/wp-sitemap.xml';
	$t .= 'Sitemap: ' . home_url( $sitemap ) . "\n";
	$t .= '# Uebersicht fuer KI-Assistenten: ' . home_url( '/llms.txt' ) . "\n";
	return $t;
}

/**
 * Ordner, in den die echte robots.txt gehört (Wurzel der Domain).
 *
 * @return string
 */
function ab_seo_robots_ordner() {
	$doc = ! empty( $_SERVER['DOCUMENT_ROOT'] ) ? wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) : ''; // phpcs:ignore WordPress.Security
	if ( '' !== $doc && @is_dir( $doc ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return trailingslashit( $doc );
	}
	return ABSPATH;
}

/**
 * Echte robots.txt-Dateien finden (Hauptordner, Dokumentenstamm, Ordner darüber).
 *
 * @return string[] Pfade.
 */
function ab_seo_robots_dateien() {
	$orte = array( ABSPATH, ab_seo_robots_ordner(), dirname( untrailingslashit( ABSPATH ) ) );
	$gefunden = array();
	foreach ( $orte as $o ) {
		$d = trailingslashit( $o ) . 'robots.txt';
		if ( @file_exists( $d ) && ! in_array( $d, $gefunden, true ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$gefunden[] = $d;
		}
	}
	return $gefunden;
}

/**
 * Stand der robots.txt.
 *
 * @return string 'aktuell' (unsere, passt), 'veraltet' (unsere, Inhalt geändert), 'fremd' (fremde Datei), 'keine'.
 */
function ab_seo_robots_stand() {
	$datei = ab_seo_robots_ordner() . 'robots.txt';
	if ( ! @file_exists( $datei ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return ab_seo_robots_dateien() ? 'fremd' : 'keine';
	}
	$ist = (string) @file_get_contents( $datei ); // phpcs:ignore
	if ( 0 !== strpos( $ist, AB_SEO_ROBOTS_MARKE ) ) {
		return 'fremd';
	}
	return trim( $ist ) === trim( ab_seo_robots_inhalt() ) ? 'aktuell' : 'veraltet';
}

/**
 * Schreibt die gute robots.txt als echte Datei. Eine fremde Datei wird vorher als .bak gesichert.
 *
 * @return string Meldung.
 */
function ab_seo_robots_schreiben() {
	if ( ! get_option( 'blog_public' ) ) {
		return 'Die Seite ist unter Einstellungen > Lesen für Suchmaschinen gesperrt. Erst dort freigeben, dann die robots.txt anlegen.';
	}
	$ordner = ab_seo_robots_ordner();
	$datei  = $ordner . 'robots.txt';
	$teile  = array();
	if ( @file_exists( $datei ) && 'fremd' === ab_seo_robots_stand() ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$bak = $ordner . 'robots-alt-' . gmdate( 'Ymd-His' ) . '.txt.bak';
		if ( ! @copy( $datei, $bak ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return 'Die vorhandene robots.txt ließ sich nicht sichern (keine Schreibrechte in ' . $ordner . '). Nichts geändert.';
		}
		$teile[] = 'Alte Datei gesichert als ' . basename( $bak ) . '.';
	}
	if ( false === @file_put_contents( $datei, ab_seo_robots_inhalt(), LOCK_EX ) ) { // phpcs:ignore
		return 'robots.txt konnte nicht geschrieben werden (keine Schreibrechte in ' . $ordner . '). Bitte beim Hoster die Datei mit dem Inhalt unten anlegen.';
	}
	// Andere echte Dateien (z. B. im Ordner darüber) verdecken nichts, bleiben aber erhalten.
	update_option( 'ab_seo_robots_version', AB_SEO_VERSION, false );
	delete_transient( 'ab_seo_ampel' );
	$teile[] = 'robots.txt angelegt in ' . $ordner . ' (mit Sitemap, KI-Crawler erlaubt). Wenn Cloudflare davor sitzt, zeigt es die neue Fassung nach spätestens 4 Stunden; sofort, wenn man dort den Cache für /robots.txt leert.';
	return implode( ' ', $teile );
}

/**
 * Nach einem Plugin-Update die eigene Datei still auf den neuen Inhalt bringen (fremde Dateien bleiben unberührt).
 */
add_action(
	'admin_init',
	function () {
		// Eigene Datei angleichen, sobald sich der Inhalt ändert (Plugin-Update, Yoast an/aus). Fremde Dateien bleiben unberührt.
		if ( ! current_user_can( 'manage_options' ) || wp_doing_ajax() ) {
			return;
		}
		if ( 'veraltet' === ab_seo_robots_stand() ) {
			ab_seo_robots_schreiben();
		}
	}
);

/**
 * Hinweis und Knopf auf der Einstellungsseite.
 */
function ab_seo_robots_hinweis() {
	if ( isset( $_POST['ab_seo_robots'] ) && check_admin_referer( 'ab_seo_robots' ) ) {
		echo '<div class="notice notice-info"><p>' . esc_html( ab_seo_robots_schreiben() ) . '</p></div>';
	}
	$stand = ab_seo_robots_stand();
	if ( 'aktuell' === $stand ) {
		return;
	}
	$texte = array(
		'keine'    => 'Im Hauptordner liegt keine robots.txt. Manche Hoster (z. B. DreamHost) liefern dann eine eigene Standard-Datei aus, ohne Sitemap-Zeile und mit Sperren, die Google schaden.',
		'fremd'    => 'Im Hauptordner liegt eine fremde robots.txt (vom Hoster oder einem alten System). Sie ist nicht auf SEO und KI-Suchen abgestimmt.',
		'veraltet' => 'Die robots.txt stammt von einer älteren Version dieses Plugins.',
	);
	echo '<div class="notice notice-warning"><p>' . esc_html( $texte[ $stand ] ) . ' <form method="post" style="display:inline">';
	wp_nonce_field( 'ab_seo_robots' );
	echo '<button class="button button-primary" name="ab_seo_robots" value="1">SEO- und GEO-freundliche robots.txt anlegen</button></form></p>';
	echo '<details><summary>Inhalt ansehen</summary><pre style="white-space:pre-wrap">' . esc_html( ab_seo_robots_inhalt() ) . '</pre></details></div>';
}

/**
 * Die von WordPress erzeugte robots.txt (greift nur, wenn keine echte Datei da ist) bekommt denselben Inhalt.
 */
add_filter(
	'robots_txt',
	function ( $text, $oeffentlich ) {
		if ( ! $oeffentlich || ( function_exists( 'ab_seo_fremdes_seo' ) && ab_seo_fremdes_seo() ) ) {
			return $text;
		}
		return ab_seo_robots_inhalt();
	},
	99,
	2
);

add_action(
	'admin_init',
	function () {
		register_setting(
			'ab_seo',
			'ab_seo_ki_training',
			array(
				'sanitize_callback' => function ( $w ) {
					return empty( $w ) ? '' : '1';
				},
			)
		);
	}
);

add_action(
	'ab_seo_einstellungen_felder',
	function () {
		echo '<h2>KI-Crawler</h2>';
		echo '<p><input type="hidden" name="ab_seo_ki_training" value=""><label><input type="checkbox" name="ab_seo_ki_training" value="1"' . checked( '1', (string) get_option( 'ab_seo_ki_training', '' ), false ) . '> <strong>KI-Training sperren</strong></label><br><span class="description">Sperrt in der robots.txt die Crawler, die Trainingsdaten sammeln (' . esc_html( implode( ', ', ab_seo_robots_ki_training() ) ) . '). KI-Suchen und Assistenten (z. B. OAI-SearchBot, Claude-SearchBot, PerplexityBot, ChatGPT-User) bleiben erlaubt, damit die Artikel weiter zitiert werden. Die robots.txt gleicht sich beim nächsten Besuch im Backend selbst an.</span></p>';
	}
);
