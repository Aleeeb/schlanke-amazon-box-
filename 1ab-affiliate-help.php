<?php
/**
 * Plugin Name: 1AB Affiliate Help
 * Description: Kleiner Ersatz für AAWP. Zeigt Amazon-Produktbilder, Namen und Textlinks über die Creators API. Bilder kommen vom eigenen Server. Erkennt ausgefallene Produkte und setzt den nächsten Ersatz aus einer Liste ein.
 * Version: 0.99.32
 * Requires at least: 5.0
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) { exit; }

/*
 * Zugangsdaten: am einfachsten unter Seitenleiste > 1AB Affiliate Help eintragen.
 * Sicherer (nicht in der Datenbank) ist die wp-config.php, sie hat dann Vorrang:
 *
 * define('SAB_CLIENT_ID',     'Credential ID');
 * define('SAB_CLIENT_SECRET', 'Credential Secret');
 * define('SAB_TAGS', ['es' => 'ayuba09-21']);   // Partner-ID je Land
 * define('SAB_DEFAULT_LAND', 'es');
 *
 * Shortcodes:
 *   [amz_produkt slot="kupferband"]                     Bild + Name + Textlink aus einer Ersatzliste (empfohlen)
 *   [amz_bild asin="B0XXXXXXXX" land="es" breite="300"]  nur Bild, verlinkt
 *   [amz_link asin="B0XXXXXXXX" land="es"]Text[/amz_link] nur Textlink
 *   land="auto" (bei allen drei): Land aus der Browsersprache (Accept-Language), ohne Cookie und ohne IP.
 *               Achtung: Mit Seiten-Cache (WP Rocket u. ä.) bekommen alle Besucher das Land des ersten Abrufs.
 *
 * Rückfall: Steht zwischen [amz_produkt]...[/amz_produkt] bzw. [amz_bild]...[/amz_bild] der bisherige HTML-Code,
 * erscheint genau dieser Code, wenn Amazon nicht antwortet oder kein Produkt der Liste brauchbar ist.
 *
 * Einstellungen: Seitenleiste > 1AB Affiliate Help (Produkte mit Kurznamen, Ersatzlisten, Ausfälle).
 */

if (!defined('SAB_PLUGIN_DATEI')) { define('SAB_PLUGIN_DATEI', __FILE__); }   // der Backend-Teil (inc/admin.php) liegt in einer anderen Datei und braucht den Pfad dieser Datei
if (!class_exists('SAB', false)) {   // Doppel-Ladeschutz: alte und neue Fassung dürfen nebeneinander aktiv sein, die zuerst geladene gewinnt

final class SAB {

    // Land => [Marketplace, Token-Server (Version 3.1 NA, 3.2 EU, 3.3 FE)]
    const LAENDER = [
        'de'    => ['www.amazon.de',    'https://api.amazon.co.uk/auth/o2/token'],
        'fr'    => ['www.amazon.fr',    'https://api.amazon.co.uk/auth/o2/token'],
        'es'    => ['www.amazon.es',    'https://api.amazon.co.uk/auth/o2/token'],
        'it'    => ['www.amazon.it',    'https://api.amazon.co.uk/auth/o2/token'],
        'co.uk' => ['www.amazon.co.uk', 'https://api.amazon.co.uk/auth/o2/token'],
        'com'   => ['www.amazon.com',   'https://api.amazon.com/auth/o2/token'],
    ];
    // Nur für die Länder-Zuordnung (Reiter „Länder“): Kanada gehört zur Region NA, Australien zu FE (andere Zugangsdaten-Version möglich)
    const LAENDER_EXTRA = [
        'ca'     => ['www.amazon.ca',     'https://api.amazon.com/auth/o2/token'],
        'com.au' => ['www.amazon.com.au', 'https://api.amazon.co.jp/auth/o2/token'],
    ];
    const PARTNER_SHOPS = ['de' => 'Amazon.de', 'co.uk' => 'Amazon.co.uk', 'com' => 'Amazon.com (USA)', 'ca' => 'Amazon.ca (Kanada)', 'com.au' => 'Amazon.com.au (Australien)', 'fr' => 'Amazon.fr', 'es' => 'Amazon.es', 'it' => 'Amazon.it'];
    const API      = 'https://creatorsapi.amazon/catalog/v1/getItems';
    const TTL      = DAY_IN_SECONDS;      // Amazon: Bilder und Links höchstens 1 Tag zwischenspeichern
    const BILD_MAX = DAY_IN_SECONDS + HOUR_IN_SECONDS; // Amazon-Regel: Bilder höchstens 1 Tag; ältere werden nie gezeigt (1 h Puffer für den Cron)

    const VERSION = '0.99.32';
    const NAME = '1AB Affiliate Help';   // Anzeigename (Menü, Überschrift, Mails); Ordner, Slug und Update-Weg bleiben bei „schlanke-amazon-box“, damit die Auto-Updates weiterlaufen
    const FAV_TEXT = ['de' => 'Unsere Empfehlung', 'es' => 'Nuestra elección', 'fr' => 'Notre choix', 'it' => 'La nostra scelta', 'co.uk' => 'Our pick', 'com' => 'Our pick'];
    const PREIS_STAND = ['de' => 'Stand', 'es' => 'a fecha', 'fr' => 'au', 'it' => 'al', 'co.uk' => 'as of', 'com' => 'as of'];
    /** Größte Bildbreite für Bilder aus [aawp image_width=…]: 500 px wirkten am Desktop zu groß. */
    const AAWP_BILD_MAX = 360;
    /** Kürzer für die schmale Karte in der Seitenleiste, damit der Knopf einzeilig bleibt. */
    const WIDGET_BUTTON_TEXT = ['de' => 'Angebot bei Amazon', 'es' => 'Oferta en Amazon', 'fr' => 'Offre sur Amazon', 'it' => 'Offerta su Amazon', 'co.uk' => 'Offer on Amazon', 'com' => 'Offer on Amazon'];
    const BUTTON_TEXT = ['de' => 'Angebot bei Amazon ansehen', 'es' => 'Ver oferta en Amazon', 'fr' => "Voir l'offre sur Amazon", 'it' => "Vedi l'offerta su Amazon", 'co.uk' => 'See offer on Amazon', 'com' => 'See offer on Amazon'];
    // Selbst-Aktualisierung: WordPress fragt zweimal täglich (nur Verwaltung/Cron, nie beim Seitenaufruf) diese Datei ab
    const UPDATE_REPO = 'https://github.com/Aleeeb/schlanke-amazon-box-/';
    const UPDATE_JSON = 'https://raw.githubusercontent.com/Aleeeb/schlanke-amazon-box-/main/update-1ab-affiliate-help.json';
    const LINK_WARNUNG = 15; // ab so vielen Partnerlinks auf einer Seite warnt das Plugin (nur Verwaltung)

    // Pflichthinweis je Land (Amazon-Partnerprogramm)
    const HINWEIS = [
        'de'    => 'Als Amazon-Partner verdiene ich an qualifizierten Verkäufen.',
        'es'    => 'Como afiliado de Amazon, obtengo ingresos por las compras adscritas que cumplen los requisitos aplicables.',
        'fr'    => 'En tant que partenaire Amazon, je réalise un bénéfice sur les achats remplissant les conditions requises.',
        'it'    => 'In qualità di Affiliato Amazon ricevo un guadagno dagli acquisti idonei.',
        'co.uk' => 'As an Amazon Associate I earn from qualifying purchases.',
        'com'   => 'As an Amazon Associate I earn from qualifying purchases.',
    ];

    /**
     * Ab 0.99.32: Methoden, die nur das Backend braucht, liegen in inc/admin.php (Klasse SAB_Admin) und werden erst beim ersten Aufruf geladen.
     * Aufrufe wie SAB::seite() oder [__CLASS__, 'seite'] als Rückruf funktionieren unverändert.
     */
    public static function __callStatic($n, $a) {
        if (!class_exists('SAB_Admin', false)) {
            $f = dirname(SAB_PLUGIN_DATEI) . '/inc/admin.php';
            if (!is_file($f)) { throw new \BadMethodCallException('1AB Affiliate Help: inc/admin.php fehlt (Methode ' . $n . ')'); }
            require_once $f;
        }
        if (!method_exists('SAB_Admin', $n)) { throw new \BadMethodCallException('SAB::' . $n . ' gibt es nicht'); }
        return SAB_Admin::$n(...$a);
    }

    public static function init(): void {
        add_shortcode('amz_produkt', [__CLASS__, 'sc_produkt']);
        add_shortcode('amz_bild',    [__CLASS__, 'sc_bild']);
        add_shortcode('amz_link',    [__CLASS__, 'sc_link']);
        add_shortcode('amz_titel',   [__CLASS__, 'sc_titel']);
        add_shortcode('amz_ebay',    [__CLASS__, 'sc_ebay']);
        add_shortcode('amz_karten',  [__CLASS__, 'sc_karten']);
        add_shortcode('amz_rezension', [__CLASS__, 'sc_rezension']);
        add_shortcode('amz_karte',   [__CLASS__, 'sc_karte']);
        add_shortcode('amz_ebay_karte', [__CLASS__, 'sc_ebay_karte']);   // ab 0.99.31: Karte aus eBay-Daten (Modul ebay/ebay.php, lädt erst bei Gebrauch)
        add_action('sab_ebay_auffrischen', [__CLASS__, 'ebay_cron']);
        add_shortcode('amz_hinweis', [__CLASS__, 'sc_hinweis']);
        add_shortcode('amz_widget',  [__CLASS__, 'sc_widget']);
        add_shortcode('amz_rotation', [__CLASS__, 'sc_rotation']);
        add_shortcode('amz_abc', [__CLASS__, 'sc_abc']);   // ab 0.99.0: kleine Karte, 2 bis 3 Produkte als A/B/C-Test
        add_filter('the_content', [__CLASS__, 'rn_ende'], 30);
        add_filter('the_content', [__CLASS__, 'kartenbilder_schnell'], 40);
        // ab 0.99.27: Kennzeichnung rel="sponsored" für Amazon- und eBay-Links in Texten, Kommentaren (0.99.28), Widgets und Menüs (früher ein Code-Snippet je Website)
        foreach (['the_content' => 98, 'widget_text' => 98, 'widget_block_content' => 98, 'widget_custom_html_content' => 98, 'walker_nav_menu_start_el' => 98, 'comment_text' => 98] as $wo => $prio) { add_filter($wo, [__CLASS__, 'sponsored_ergaenzen'], $prio); }
        add_filter('the_content', [__CLASS__, 'karten_schmal'], 45);   // ab 0.99.21: große Einzelkarte am Artikelanfang als schmale Querkarte
        add_filter('the_content', [__CLASS__, 'zweier_klein'], 46);   // ab 0.99.30: Zweierblock in den ersten 20 % des Artikels kleiner
        add_action('wp_head', [__CLASS__, 'kartenbilder_css'], 99);
        add_action('dynamic_sidebar_before', [__CLASS__, 'leiste_an']);    // Bücher und Rotation konkurrieren nur in der Seitenleiste
        add_action('dynamic_sidebar_after',  [__CLASS__, 'leiste_aus']);
        add_action('in_widget_form', [__CLASS__, 'wg_im_formular'], 10, 3);
        add_action('admin_footer-widgets.php', [__CLASS__, 'wg_block_skript']);
        add_shortcode('amz_startseite', [__CLASS__, 'sc_startseite']);
        add_shortcode('aawp',        [__CLASS__, 'sc_aawp']);
        add_shortcode('amazon',      [__CLASS__, 'sc_aawp']);   // Alias wie bei AAWP (AAWP gewinnt, solange es aktiv ist)
        add_action('sab_pruefen',    [__CLASS__, 'pruefen']);
        add_action('sab_auffrischen', [__CLASS__, 'auffrischen']);
        add_action('admin_notices', [__CLASS__, 'alarm_hinweis']);
        add_filter('auto_plugin_update_send_email', [__CLASS__, 'update_mail_filter'], 10, 2);
        add_filter('auto_theme_update_send_email', [__CLASS__, 'update_mail_filter'], 10, 2);   // WordPress-Mail „Plugins automatisch aktualisiert“: standardmäßig aus
        add_action('wp_ajax_sab_pruef_start',   [__CLASS__, 'ajax_pruef_start']);
        add_action('wp_ajax_sab_scan_start',    [__CLASS__, 'ajax_scan_start']);
        add_action('wp_ajax_sab_scan_id',       [__CLASS__, 'ajax_scan_id']);
        add_action('wp_ajax_sab_scan_schritt',  [__CLASS__, 'ajax_scan_schritt']);
        add_action('admin_post_sab_scan_csv',   [__CLASS__, 'scan_csv']);
        add_action('wp_ajax_sab_pruef_schritt', [__CLASS__, 'ajax_pruef_schritt']);
        add_action('sab_holen',      [__CLASS__, 'holen'], 10, 2);
        add_action('sab_uebersicht_holen', [__CLASS__, 'uebersicht_holen'], 10, 1);
        add_action('sab_bild_holen', [__CLASS__, 'bild_holen'], 10, 3);
        add_action('admin_menu',     [__CLASS__, 'menue']);
        add_action('wp_dashboard_setup', [__CLASS__, 'dashboard_widget']);
        add_action('admin_notices',  [__CLASS__, 'bild_hinweis']);
        add_action('init',           [__CLASS__, 'block_registrieren']);
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), [__CLASS__, 'aktionslinks']);
        add_action('rest_api_init',  [__CLASS__, 'rest']);
        add_action('wp_footer',      [__CLASS__, 'karten_test_skript'], 2);   // ab 0.99.21: Test große gegen schmale Karte, vor dem Button-Test und dem Messskript
        add_action('wp_footer',      [__CLASS__, 'button_skript'], 3);   // ab 0.99.2: Button-Test (Tageswechsel), muss vor dem Messskript laufen
        add_action('wp_footer',      [__CLASS__, 'messskript']);
        add_action('wp_footer',      [__CLASS__, 'zeige_skript'], 99);
        add_action('admin_footer-post.php', [__CLASS__, 'zeige_editor_skript']);
        add_action('admin_footer', [__CLASS__, 'balken_admin']);
        add_filter('pre_do_shortcode_tag', [__CLASS__, 'ord_pre'], 10, 4);
        add_filter('do_shortcode_tag',     [__CLASS__, 'ord_post'], 10, 4);
        add_filter('do_shortcode_tag',     [__CLASS__, 'kreis_post'], 20, 4);
        add_action('post_updated',         [__CLASS__, 'karte_seit_beitrag'], 10, 3);   // neues Produkt im Artikel: Zählung der Karte beginnt neu
        add_action('update_option_sab_tausch', [__CLASS__, 'karte_seit_regeln'], 10, 2);   // neue oder entfernte Austausch-Regel: ebenso
        add_action('add_option_sab_tausch', function ($o, $v) { self::karte_seit_regeln('', $v); }, 10, 2);
        add_action('sab_karte_seit_ermitteln', [__CLASS__, 'karte_seit_ermitteln']);   // einmalig nach dem Update: Startdatum je Karte aus dem Artikelverlauf
        add_action('admin_init', function () { if (get_option('sab_karte_seit_v') !== '1' && function_exists('wp_next_scheduled') && !wp_next_scheduled('sab_karte_seit_ermitteln')) { wp_schedule_single_event(time() + 30, 'sab_karte_seit_ermitteln'); } });
        add_filter('the_content',          [__CLASS__, 'ord_reset'], 9);
        add_filter('the_content',          [__CLASS__, 'attr_reparieren'], 8);
        add_filter('the_content',          [__CLASS__, 'karte_punkt'], 8);
        add_filter('the_content',          [__CLASS__, 'ab_inhalt'], 7);
        add_action('wp_footer',            [__CLASS__, 'stellen_skript'], 97);
        add_action('wp_footer',            [__CLASS__, 'widget_zeige_skript'], 100);
        add_action('wp_footer',            [__CLASS__, 'geo_skript'], 98);
        add_action('admin_bar_menu', [__CLASS__, 'leisten_symbol'], 90);
        add_action('wp_footer', [__CLASS__, 'heat_overlay'], 101);
        add_action('admin_head', [__CLASS__, 'leisten_css']); add_action('wp_head', [__CLASS__, 'leisten_css']);
        add_action('wp_ajax_sab_stelle_kand',    [__CLASS__, 'ajax_stelle_kand']);
        add_action('wp_ajax_sab_ab_schalten',    [__CLASS__, 'ajax_ab_schalten']);
        add_action('wp_ajax_sab_ab_einzel',      [__CLASS__, 'ajax_ab_einzel']);
        add_action('wp_ajax_sab_ab_kand',        [__CLASS__, 'ajax_ab_kand']);
        add_action('wp_ajax_sab_ab_blockkand',   [__CLASS__, 'ajax_ab_blockkand']);
        add_action('wp_ajax_sab_ab_block',       [__CLASS__, 'ajax_ab_block']);
        add_action('wp_ajax_sab_pool',           [__CLASS__, 'ajax_pool']);
        add_action('wp_ajax_sab_stelle_tausch',  [__CLASS__, 'ajax_stelle_tausch']);
        add_action('wp_ajax_sab_stelle_karte',   [__CLASS__, 'ajax_stelle_karte']);
        add_action('wp_ajax_sab_stelle_zurueck', [__CLASS__, 'ajax_stelle_zurueck']);
        add_action('wp_ajax_sab_kurz_ok',        [__CLASS__, 'ajax_kurz_ok']);
        add_action('wp_ajax_sab_werbung',        [__CLASS__, 'ajax_werbung']);
        add_action('wp_ajax_sab_stelle_ok',      [__CLASS__, 'ajax_stelle_ok']);
        add_action('wp_ajax_sab_stelle_belassen', [__CLASS__, 'ajax_stelle_belassen']);
        add_action('wp_footer',      [__CLASS__, 'fuss'], 5);
        add_action('wp_footer',      [__CLASS__, 'widget_css_fuss'], 6);
        add_filter('pre_set_site_transient_update_plugins', [__CLASS__, 'update_pruefen']);
        add_filter('upgrader_pre_download', [__CLASS__, 'update_summe_pruefen'], 10, 2);
        add_filter('site_transient_update_plugins', [__CLASS__, 'update_veraltet_bereinigen']);   // alter „Update verfügbar“-Eintrag für die schon installierte Version verschwindet sofort
        add_action('upgrader_process_complete', [__CLASS__, 'update_nach_einspielen'], 10, 2);
        add_action('sab_update_check', [__CLASS__, 'update_cron']);
        add_action('admin_init',     [__CLASS__, 'update_admin']);
        add_action('admin_init',     [__CLASS__, 'tabelle']);
        add_action('admin_init',     [__CLASS__, 'einmal_importe']);
        if (!wp_next_scheduled('sab_pruefen')) { wp_schedule_event(time() + 300, 'daily', 'sab_pruefen'); }
        if (get_option('sab_ebay_client_id', '') !== '' && !wp_next_scheduled('sab_ebay_auffrischen')) { wp_schedule_event(time() + 900, 'twicedaily', 'sab_ebay_auffrischen'); }   // ab 0.99.31, nur mit eBay-Schlüsseln
        if (!wp_next_scheduled('sab_auffrischen')) { wp_schedule_event(time() + 600, 'hourly', 'sab_auffrischen'); }   // Produkte und Bilder rechtzeitig vor Ablauf erneuern, damit nie ein Bild fehlt
    }

    // ---------- Zugang ----------

    // Zugangsdaten: wp-config.php hat Vorrang, sonst die Eingabemaske unter Seitenleiste > 1AB Affiliate Help

    public static function zugang(): array {
        return [
            defined('SAB_CLIENT_ID')     ? SAB_CLIENT_ID     : (string) get_option('sab_client_id', ''),
            defined('SAB_CLIENT_SECRET') ? SAB_CLIENT_SECRET : (string) get_option('sab_client_secret', ''),
        ];
    }

    /** Ländercode tolerant lesen: „couk“, „co-uk“, „UK“, „GB“ => co.uk; „comau“, „AU“ => com.au; „us“ => com; „.de“ => de. */
    public static function land_schluessel(string $k): string {
        $k = strtolower(trim($k, " \t.\"'")); $k = preg_replace('/^(?:https?:\/\/)?(?:www\.)?(?:amazon\.)?/', '', $k); $k = trim($k, "./ "); $n = preg_replace('/[^a-z]/', '', $k);   // auch „.co.uk“, „amazon.co.uk“, „www.amazon.de“
        $m = ['couk' => 'co.uk', 'uk' => 'co.uk', 'gb' => 'co.uk', 'comau' => 'com.au', 'au' => 'com.au', 'us' => 'com', 'usa' => 'com'];
        return $m[$n] ?? $k;
    }

    /** Zeilen "land=partner-id" aus der Eingabemaske => [land => id] */
    public static function tags(): array {
        if (defined('SAB_TAGS')) { return SAB_TAGS; }
        $out = [];
        foreach (preg_split('/\R/', (string) get_option('sab_tags', '')) as $z) {
            $z = trim($z, " \t\"'");
            if ($z === '') { continue; }
            $t = array_map(fn($v) => trim($v, " \t\"'"), preg_split('/\s*[=:]\s*/', $z, 2));
            if (count($t) === 2 && $t[0] !== '' && $t[1] !== '') { $out[self::land_schluessel($t[0])] = $t[1]; }
            elseif (count($t) === 1 && preg_match('/^[A-Za-z0-9][A-Za-z0-9\-]{2,39}$/', $t[0])) { $out[self::standardland_roh()] = $out[self::standardland_roh()] ?? $t[0]; }   // nur die ID ohne „de=“: gilt für das Standardland
        }
        return $out;
    }

    public static function standardland_roh(): string {
        return self::land_schluessel(defined('SAB_DEFAULT_LAND') ? SAB_DEFAULT_LAND : (string) get_option('sab_default_land', 'de'));   // „couk“ (früher ohne Punkt gespeichert) wird zu co.uk
    }

    public static function standardland(): string {
        $l = self::standardland_roh();
        $t = self::tags();
        if (!isset($t[$l]) && isset(self::LAENDER[$l])) {   // Standardland ohne Partner-ID (z. B. internationale Seite, nur co.uk eingetragen): erstes Land mit Partner-ID nehmen
            foreach (array_keys($t) as $k) { if (isset(self::LAENDER[$k])) { return $k; } }
        }
        return $l;
    }

    /** Land aus Accept-Language (erste passende Sprache). Kein Cookie, keine IP. */
    public static function land_erkennen(): string {
        $h = strtolower((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
        foreach (explode(',', $h) as $teil) {
            $c = trim(explode(';', $teil)[0]);
            if ($c === '') { continue; }
            if (in_array($c, ['en-gb', 'en-ie'], true)) { return 'co.uk'; }
            if (in_array($c, ['en-us', 'en'], true))    { return 'com'; }
            if (strpos($c, 'es') === 0)                 { return 'es'; }
            if (strpos($c, 'de') === 0)                 { return 'de'; }
            if (strpos($c, 'fr') === 0)                 { return 'fr'; }
            if (strpos($c, 'it') === 0)                 { return 'it'; }
        }
        return self::standardland();
    }

    public static function land(string $land): string {
        $land = strtolower(trim($land));
        if ($land === 'auto') { $land = self::land_erkennen(); }
        $land = $land ?: self::standardland();
        return isset(self::LAENDER[$land]) ? $land : 'de';
    }

    public static $token_fehler = '';

    /** Genaue Meldung, warum für ein Land nichts abgerufen werden kann (statt „Zugangsdaten oder Partner-ID fehlen“ für alles). */
    public static function zugang_fehler(string $land, bool $token_ok): string {
        [$id, $secret] = self::zugang();
        if (!$id || !$secret) { return 'Zugangsdaten fehlen: ' . (!$id ? 'Credential ID leer' : '') . (!$id && !$secret ? ', ' : '') . (!$secret ? 'Credential Secret leer' : '') . ' (Einstellungen).'; }
        if (!self::tag($land)) { $b = array_keys(self::tags()); return 'Für das Land „' . $land . '“ ist keine Partner-ID eingetragen' . ($b ? ' (eingetragen sind: ' . implode(', ', $b) . ')' : '') . '. Bitte in den Einstellungen eine Zeile <' . $land . '=deine-id-21> anlegen.'; }
        if (!$token_ok) { return 'Amazon hat die Zugangsdaten abgelehnt' . (self::$token_fehler !== '' ? ' (' . self::$token_fehler . ')' : '') . '. Bitte Credential ID/Secret prüfen (Creators-API, keine PA-API-Schlüssel).'; }
        return '';
    }

    public static function tag(string $land): string {
        return self::tags()[$land] ?? (self::slughelp_ids()[$land] ?? '');
    }

    public static function mp_info(string $land): array {
        return self::LAENDER[$land] ?? self::LAENDER_EXTRA[$land] ?? self::LAENDER['de'];
    }

    public static function token(string $land): string {
        [$id, $secret] = self::zugang();
        if (!$id || !$secret) { return ''; }
        $server = self::mp_info($land)[1];
        $key    = 'sab_token_' . md5($server);
        $t      = get_transient($key);
        if ($t) { return $t; }

        $r = wp_remote_post($server, [
            'timeout' => 10,
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => wp_json_encode([
                'grant_type'    => 'client_credentials',
                'client_id'     => $id,
                'client_secret' => $secret,
                'scope'         => 'creatorsapi::default',
            ]),
        ]);
        if (is_wp_error($r)) { self::$token_fehler = 'Verbindung: ' . $r->get_error_message(); return ''; }
        if (wp_remote_retrieve_response_code($r) !== 200) { self::$token_fehler = 'HTTP ' . wp_remote_retrieve_response_code($r) . ' ' . mb_substr(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) wp_remote_retrieve_body($r))), 0, 160); return ''; }
        $j = json_decode(wp_remote_retrieve_body($r), true);
        if (empty($j['access_token'])) { self::$token_fehler = 'keine Antwort mit Zugriffsschlüssel'; return ''; }
        set_transient($key, $j['access_token'], max(60, (int) ($j['expires_in'] ?? 3600) - 120));
        return $j['access_token'];
    }

    // ---------- Einstellungen ----------

    public static function asin(string $a): string {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $a));
    }

    /** Zeilen "ASIN | Kurzname" => [ASIN => Kurzname]; der Kurzname darf selbst einen Strich enthalten ("Wühlmauskorb | 8 Stück"). */
    /** Wird je Aufruf nur einmal zerlegt: gleiche Einstellung = gleiches Ergebnis (spart Rechenzeit bei jeder Karte). */
    public static function produkte(): array {
        static $k = null, $m = [];
        $raw = (string) get_option('sab_produkte', '');
        if ($k !== $raw) { $m = self::produkte_lesen($raw); $k = $raw; }
        return $m;
    }

    public static function produkte_lesen(string $raw): array {
        $out = [];
        foreach (preg_split('/\R/', $raw) as $z) {
            $t = array_map('trim', explode('|', $z, 2));   // alles nach dem ersten Strich ist der Name: „ASIN | Wühlmauskorb | 8 Stück“ behält den Strich im Namen
            if ($t[0] !== '' && self::asin($t[0])) { $out[self::asin($t[0])] = preg_replace('/ {3,}/', ' | ', $t[1] ?? ''); }   // drei Leerzeichen waren früher der Ersatz für den Strich: wird als „ | “ angezeigt
        }
        return $out;
    }

    /** Zeilen "slot: ASIN1, ASIN2" => [slot => [ASIN1, ASIN2]]. Erste ASIN = bevorzugt, Rest = Ersatz in dieser Reihenfolge. */
    /** Produktgruppen: Zeilen „Name: ASIN1, ASIN2, …“ (ähnliche Produkte, z. B. alle Kupferbänder). */
    /** Wird je Aufruf nur einmal zerlegt: gleiche Einstellung = gleiches Ergebnis (spart Rechenzeit bei jeder Karte). */
    public static function gruppen(): array {
        static $k = null, $m = [];
        $raw = (string) get_option('sab_gruppen', '');
        if ($k !== $raw) { $m = self::gruppen_lesen($raw); $k = $raw; }
        return $m;
    }

    public static function gruppen_lesen(string $raw): array {
        $out = [];
        foreach (preg_split('/\R/', $raw) as $z) {
            if (strpos($z, ':') === false) { continue; }
            [$name, $liste] = array_map('trim', explode(':', $z, 2));
            $asins = array_values(array_unique(array_filter(array_map([__CLASS__, 'asin'], explode(',', $liste)))));
            if ($name && $asins) { $out[$name] = $asins; }
        }
        return $out;
    }

    /**
     * Ersatz-Datenbank: eine Zeile pro Ersatzprodukt „Produktart | Land | ASIN | Status (neu/geprüft) | Stand | Quelle“.
     * Produktart = Name einer Produktgruppe oder eine ASIN (Ersatz nur für dieses Produkt). Land wie bei den Partner-IDs (co.uk, com, de …).
     * Handdaten (Sterne, Provision, Lieferzeit, Lieferkosten) stehen wie immer bei den Handdaten. @return array<int,array{art:string,land:string,asin:string,status:string,stand:string,quelle:string}>
     */
    public static function ersatz_liste(): array {
        $out = [];
        foreach (preg_split('/\R/', (string) get_option('sab_ersatz', '')) as $z) {
            $t = array_map('trim', explode('|', $z));
            $a = self::asin($t[2] ?? ''); if (strlen($a) !== 10 || ($t[0] ?? '') === '') { continue; }
            $st = mb_strtolower($t[3] ?? ''); $out[] = ['art' => $t[0], 'land' => self::land_schluessel($t[1] ?? ''), 'asin' => $a, 'status' => in_array($st, ['geprüft', 'geprueft', 'ok', 'ja'], true) ? 'geprüft' : 'neu', 'stand' => $t[4] ?? '', 'quelle' => $t[5] ?? ''];
        }
        return $out;
    }

    

    // ---------- Seite scannen: alle Amazon-Links der Artikel, Partner-IDs je Land, Ausreißer (nur auf Klick im Backend, in Etappen) ----------

    const SCAN_SCHRITT = 25;   // Artikel je Etappe

    

    

    /** Wertet einen Artikeltext aus und ergänzt $e. Ausreißer: ID eines anderen Landes, unbekannte ID, Link ohne ID, ungewöhnliche ASIN-Länge. Kurzlinks (amzn.to …) zählen als eigene Gruppe ohne Alarm. */
    public static function scan_text(string $c, int $pid, array $erwartet, array &$e): void {
        $e['artikel']++; $std = self::land('');
        $land_von_tag = []; foreach ($erwartet as $l => $ts) { if ($l === '*') { continue; } foreach ($ts as $t) { $land_von_tag[$t][] = $l; } }
        $hist = [];   // bisher gesehene Link-Adressen dieses Artikels: daraus ergibt sich, die wievielte Fundstelle das ist (Sprung im Editor)
        $buche = function (string $land, string $tag, string $asin, string $art, string $url = '') use (&$e, $pid, $erwartet, $land_von_tag, &$hist) {
            $e['links']++; $e['laender'][$land] = ($e['laender'][$land] ?? 0) + 1;
            $klasse = 'ok'; $grund = '';
            if ($tag === '') { $klasse = 'ohne'; $grund = 'Link ohne Partner-ID'; }
            elseif (in_array($tag, $erwartet[$land] ?? [], true) || in_array($tag, $erwartet['*'] ?? [], true)) { $klasse = 'ok'; }
            elseif (isset($land_von_tag[$tag])) { $klasse = 'fremdland'; $grund = 'ID ' . $tag . ' gehört zu ' . implode('/', $land_von_tag[$tag]) . ', der Link steht auf amazon.' . $land; }
            else { $klasse = 'unbekannt'; $grund = 'unbekannte ID ' . $tag . ' (nicht in den Einstellungen)'; }
            $k = $tag === '' ? '(ohne)' : $tag; $e['ids'][$k] = $e['ids'][$k] ?? ['n' => 0, 'land' => $land, 'klasse' => $klasse]; $e['ids'][$k]['n']++;
            $such = $tag !== '' ? $tag : $asin; $nr = 1; if ($such !== '') { foreach ($hist as $hu) { if (strpos($hu, $such) !== false) { $nr++; } } }
            if ($klasse !== 'ok' && count($e['probleme']) < 400) { $e['probleme'][] = ['typ' => $klasse, 'grund' => $grund, 'asin' => $asin, 'tag' => $tag, 'land' => $land, 'pid' => $pid, 'such' => $such, 'nr' => $nr]; }
            if ($url !== '') { $hist[] = $url; }
            if ($asin !== '' && (isset($e['asin'][$asin]) || count($e['asin']) < 1500)) { $a = &$e['asin'][$asin]; $a['n'] = ($a['n'] ?? 0) + 1; $a['laender'][$land] = 1; if (count($a['posts'] ?? []) < 12) { $a['posts'][$pid] = 1; } unset($a); }
        };
        if (preg_match_all('#<a\b[^>]*?href=(["\'])(.*?)\1#is', $c, $m)) {
            foreach ($m[2] as $u) {
                $u = html_entity_decode($u);
                if (preg_match('#^https?://(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/#i', $u)) { $e['kurz']['n']++; if (count($e['kurz']['posts']) < 100) { $e['kurz']['posts'][$pid] = ($e['kurz']['posts'][$pid] ?? 0) + 1; } continue; }
                if (!preg_match('#^https?://(?:[a-z0-9-]+\.)?amazon\.(co\.uk|com\.au|com|ca|de|fr|it|es)(/[^?\\#]*)?(\?[^\\#]*)?#i', $u, $um)) { continue; }
                $land = strtolower($um[1]); $pfad = $um[2] ?? ''; $query = $um[3] ?? '';
                $tag = preg_match('#[?&]tag=([^&\\#]*)#', $query, $tm) ? rawurldecode($tm[1]) : '';
                $asin = ''; $laenge = 0;
                if (preg_match('#/(?:dp|gp/product|product-reviews|product)/([A-Za-z0-9]+)#', $pfad, $am)) { $laenge = strlen($am[1]); $asin = strtoupper($am[1]); }
                if ($tag === '' && (self::seite_art($u) === 'liste' || preg_match('#/gp/help|/help/|/gp/css|/privacy|nodeId=|/gp/customer-reviews/guidelines|/conditionsofuse|/gp/aw/help#i', $pfad . '?' . $query))) { $e['ausnahmen'] = ($e['ausnahmen'] ?? 0) + 1; continue; }   // Hilfe-, Datenschutz- und Ausnahmeseiten brauchen keine Partner-ID
                $buche($land, $tag, $asin, 'link', $u);
                if ($asin !== '' && $laenge !== 10 && $laenge >= 11 && $laenge <= 16 && count($e['probleme']) < 400) { $e['probleme'][] = ['typ' => 'asin', 'grund' => 'ungewöhnliche ASIN mit ' . $laenge . ' Zeichen', 'asin' => $asin, 'tag' => $tag, 'land' => $land, 'pid' => $pid, 'such' => $asin, 'nr' => 1]; }
            }
        }
        if (preg_match_all('#\[(amz_(?:bild|link|produkt|karte|rezension)|aawp|amazon)\b([^\]]*)\]#i', $c, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $at = html_entity_decode($x[2]);
                $asin = preg_match('#\b(?:asin|fields|box|link)=["\']?([A-Za-z0-9]{10})#i', $at, $am) ? strtoupper($am[1]) : '';
                $land = preg_match('#\bland=["\']?([a-z.]+)#i', $at, $lm) ? self::land_schluessel($lm[1]) : $std; if (!isset($erwartet[$land]) && !isset(self::LAENDER[$land])) { $land = $std; }
                $tag = preg_match('#\b(?:tag|tracking_id)=["\']([^"\']+)#i', $at, $tm) ? $tm[1] : (($erwartet[$land][0] ?? '') ?: self::tag($land));
                $buche($land, $tag, $asin, 'platzhalter');
            }
        }
    }

    

    

    

    

    

    

    

    // ---------- Lernen mit Mensch im Kreis: Ausfall simulieren, Ja/Nein, Gewichte der Merkmale verschieben (keine externe KI, keine Besucherdaten) ----------

    const LERN_STANDARD = ['titel' => 1.5, 'art' => 1.0, 'preis' => 0.5, 'score' => 1.0, 'prov' => 0.5, 'liefer' => 0.5];
    const LERN_NAMEN = ['titel' => 'Titelähnlichkeit', 'art' => 'Produktart', 'preis' => 'Preisnähe', 'score' => 'Score', 'prov' => 'Provision', 'liefer' => 'Lieferung/Prime'];
    const LERN_RATE = 0.1;       // Schrittweite je Entscheidung
    const LERN_AKTIV_AB = 10;    // erst ab so vielen Runden beeinflussen die Gewichte die echte Reihenfolge im Austausch

    /** Merkmale eines Kandidaten, jeweils 0 bis 1. */
    public static function lern_merkmale(float $sim, int $passt, ?float $preis_alt, ?float $preis_c, int $score, ?float $pv, array $x): array {
        $liefer = (($x['prime'] ?? null) === true ? 0.5 : 0.0) + (isset($x['liefertage']) && $x['liefertage'] !== null ? 0.5 * max(0.0, min(1.0, (7 - (float) $x['liefertage']) / 6)) : 0.25);
        return [
            'titel' => max(0.0, min(1.0, $sim)), 'art' => max(0.0, min(1.0, $passt / 3)),
            'preis' => $preis_alt && $preis_c ? max(0.0, 1 - min(1.0, abs(log($preis_c / $preis_alt)))) : 0.5,
            'score' => max(0.0, min(1.0, $score / 100)), 'prov' => $pv !== null ? max(0.0, min(1.0, $pv / 10)) : 0.5, 'liefer' => max(0.0, min(1.0, $liefer)),
        ];
    }

    public static function lern_daten(): array {
        $o = (array) get_option('sab_lern_w', []); $w = self::LERN_STANDARD;
        foreach ($w as $k => $std) { if (isset($o['w'][$k]) && is_numeric($o['w'][$k])) { $w[$k] = max(0.0, min(3.0, (float) $o['w'][$k])); } }
        return ['w' => $w, 'runden' => (int) ($o['runden'] ?? 0), 'log' => (array) ($o['log'] ?? [])];
    }

    public static function lern_aktiv(): bool { return self::lern_daten()['runden'] >= self::LERN_AKTIV_AB; }

    public static function lern_summe(array $f, array $w): float {
        $s = 0.0; foreach ($w as $k => $g) { $s += $g * (float) ($f[$k] ?? 0); } return $s;
    }

    

    

    const LERN_URL = 'https://raw.githubusercontent.com/Aleeeb/schlanke-amazon-box-/main/lernen.json';

    

    /** Import: Gewichte der anderen Seiten werden nach Rundenzahl gemischt (gewichteter Mittelwert), die Runden zählen zusammen. @return array{0:bool,1:string} */
    public static function lern_import(string $json): array {
        $in = json_decode($json, true);
        if (!is_array($in) || (int) ($in['format'] ?? 0) !== 1 || !is_array($in['w'] ?? null)) { return [false, 'Das ist keine gültige Lerndatei.']; }
        $r_in = max(0, min(1000, (int) ($in['runden'] ?? 0)));
        if ($r_in < 1) { return [false, 'Die Lerndatei hat noch keine Runden.']; }
        $ld = self::lern_daten(); $w = $ld['w']; $r0 = $ld['runden'];
        foreach ($w as $k => $g) { if (isset($in['w'][$k]) && is_numeric($in['w'][$k])) { $w[$k] = max(0.0, min(3.0, ($g * max(1, $r0) + (float) $in['w'][$k] * $r_in) / (max(1, $r0) + $r_in))); } }
        $log = $ld['log']; $log[] = ['t' => gmdate('Y-m-d'), 'import' => $r_in];
        self::lern_speichern($w, $r0 + $r_in, $log);
        return [true, 'Übernommen: ' . $r_in . ' Runden der anderen Seiten eingemischt.'];
    }

    /** Holt (nur mit Haken in den Einstellungen) die gemeinsame Lerndatei aus dem Repo; jede Fassung nur einmal. Es werden keine Daten gesendet. */
    public static function lern_abruf(bool $erzwingen = false): string {
        if (!$erzwingen && !get_option('sab_lern_repo')) { return ''; }
        $r = wp_remote_get(self::LERN_URL, ['timeout' => 8]);
        if (is_wp_error($r) || (int) wp_remote_retrieve_response_code($r) !== 200) { return 'Lerndatei nicht abrufbar.'; }
        $body = (string) wp_remote_retrieve_body($r); $in = json_decode($body, true);
        $marke = md5($body);
        if (!is_array($in) || $marke === get_option('sab_lern_marke')) { return is_array($in) ? 'Diese Fassung wurde schon übernommen.' : 'Lerndatei ungültig.'; }
        [$ok, $t] = self::lern_import($body); if ($ok) { update_option('sab_lern_marke', $marke, false); }
        return $t;
    }

    public static function lern_speichern(array $w, int $runden, array $log): void {
        update_option('sab_lern_w', ['w' => $w, 'runden' => $runden, 'log' => array_slice($log, -200)], false);
    }

    

    

    const LERN_ANZAHL = 12;   // Ersatzvorschläge je Test (Alexander 24.11.: 8 bis 12)

    

    

    

    const ERSATZ_SCORE = 50;   // darunter gilt ein oft verwendetes Produkt als Kandidat für gezielte Ersatzsuche

    

    

    

    /** Ersatzprodukte aus der Datenbank für ein Produkt im Land der Webseite: gleiche Produktgruppe oder ausdrücklich für diese ASIN. @return array<string,string> ASIN => Status */
    public static function ersatz_fuer(string $alt, ?string $land = null): array {
        $land = $land ?? self::land(''); $gr = [];
        foreach (self::gruppen() as $name => $liste) { if (in_array($alt, $liste, true)) { $gr[mb_strtolower($name)] = 1; } }
        $out = [];
        foreach (self::ersatz_liste() as $e) {
            if ($e['land'] !== $land || $e['asin'] === $alt) { continue; }
            if (strtoupper($e['art']) === $alt || isset($gr[mb_strtolower($e['art'])])) { if (!isset($out[$e['asin']]) || $e['status'] === 'geprüft') { $out[$e['asin']] = $e['status']; } }
        }
        return $out;
    }

    /** Wird je Aufruf nur einmal zerlegt: gleiche Einstellung = gleiches Ergebnis (spart Rechenzeit bei jeder Karte). */
    public static function slots(): array {
        static $k = null, $m = [];
        $raw = (string) get_option('sab_slots', '');
        if ($k !== $raw) { $m = self::slots_lesen($raw); $k = $raw; }
        return $m;
    }

    public static function slots_lesen(string $raw): array {
        $out = [];
        foreach (preg_split('/\R/', $raw) as $z) {
            if (strpos($z, ':') === false) { continue; }
            [$name, $liste] = array_map('trim', explode(':', $z, 2));
            $asins = array_values(array_filter(array_map([__CLASS__, 'asin'], explode(',', $liste))));
            if ($name && $asins) { $out[$name] = $asins; }
        }
        return $out;
    }

    /** Zeilen "ALT => NEU" => [ALT => NEU]: seitenweiter Produkttausch */
    /** Wird je Aufruf nur einmal zerlegt: gleiche Einstellung = gleiches Ergebnis (spart Rechenzeit bei jeder Karte). */
    public static function tausch_regeln(): array {
        static $k = null, $m = [];
        $raw = (string) get_option('sab_tausch', '');
        if ($k !== $raw) { $m = self::tausch_regeln_lesen($raw); $k = $raw; }
        return $m;
    }

    public static function tausch_regeln_lesen(string $raw): array {
        $out = [];
        foreach (preg_split('/\R/', $raw) as $z) {
            if (strpos($z, '=>') === false) { continue; }
            [$a, $b] = array_map('trim', explode('=>', $z, 2));
            $a = self::asin($a); $b = self::asin(explode('|', $b)[0]);
            if (strlen($a) === 10 && strlen($b) === 10 && $a !== $b) { $out[$a] = $b; }
        }
        return $out;
    }

    /** Wendet die Austausch-Regeln an (Ketten bis 5 Schritte). */
    public static function getauscht(string $asin): string {
        $r = self::tausch_regeln();
        for ($i = 0; $i < 5 && isset($r[$asin]); $i++) { $asin = $r[$asin]; }
        return $asin;
    }

    /** Favoriten nach vorn, „Ersetzen“ ans Ende, sonst Reihenfolge unverändert. */
    public static function nach_marken(array $asins): array {
        $m = (array) get_option('sab_marken', []);
        $f = $n = $e = [];
        foreach ($asins as $a) {
            $t = $m[$a] ?? '';
            if ($t === 'fav') { $f[] = $a; } elseif ($t === 'ers') { $e[] = $a; } else { $n[] = $a; }
        }
        return array_merge($f, $n, $e);
    }

    /** Zeilen "slot: ASIN-A | ASIN-B" => [slot => [ASIN-A, ASIN-B]] (2 bis 4 Varianten) */
    /** Wird je Aufruf nur einmal zerlegt: gleiche Einstellung = gleiches Ergebnis (spart Rechenzeit bei jeder Karte). */
    public static function tests(): array {
        static $k = null, $m = [];
        $raw = (string) get_option('sab_tests', '');
        if ($k !== $raw) { $m = self::tests_lesen($raw); $k = $raw; }
        return $m;
    }

    public static function tests_lesen(string $raw): array {
        $out = [];
        foreach (preg_split('/\R/', $raw) as $z) {
            if (strpos($z, ':') === false) { continue; }
            [$name, $liste] = array_map('trim', explode(':', $z, 2));
            $asins = array_values(array_filter(array_map([__CLASS__, 'asin'], explode('|', $liste))));
            if ($name && count($asins) >= 2 && count($asins) <= 4) { $out[$name] = $asins; }
        }
        return $out;
    }

    // ---------- Daten holen (mit Cache) ----------

    /**
     * @return array{titel:string,bild:string,link:string,weg:bool,verfuegbar:bool}|null
     * null = Amazon gerade nicht erreichbar und nichts Gespeichertes da.
     */
    public static $sofort_produkte = 0;

    public static function produkt(string $asin, string $land, bool $frisch = false, bool $warten = false): ?array {
        if (!$asin) { return null; }
        if ($frisch) { delete_transient("sab_{$land}_{$asin}"); }
        $c = get_transient("sab_{$land}_{$asin}");
        if ($c) {
            // Besucher warten nie auf Amazon: kurz vor Ablauf im Hintergrund auffrischen, bis dahin den Stand zeigen
            if (!$frisch && !$warten && !defined('SAB_SYNC') && time() - (int) ($c['ts'] ?? 0) > self::TTL - 2 * HOUR_IN_SECONDS) { self::im_hintergrund('sab_holen', [$asin, $land]); }
            return $c;
        }
        if (!$warten && function_exists('current_user_can') && current_user_can('edit_posts')) { $warten = true; }   // Redakteure warten kurz, damit sie nie eine leere Stelle sehen
        if (!$frisch && !$warten && !defined('SAB_SYNC')) {
            if (self::$sofort_produkte < 2 && !defined('SAB_KEIN_SOFORT')) { self::$sofort_produkte++; }   // nichts im Speicher (Update, Ablauf): die ersten zwei Produkte je Seitenaufruf gleich holen, damit kein Bild fehlt
            else { self::im_hintergrund('sab_holen', [$asin, $land]); return null; }   // sonst Hintergrundabruf, die Seite nutzt den Rückfall (schlichter Link)
        }

        $alt = get_option("sab_alt_{$land}_{$asin}");
        $hl = self::heimat_land($asin, $land);   // Produkt gibt es nur in einem anderen Store (z. B. .com): Bild und Link kommen von dort
        $p = $hl !== $land ? self::abrufen($asin, $hl, $alt ?: []) : null;
        if ($p === null || !empty($p['weg'])) { $p = self::abrufen($asin, $land, $alt ?: []); }
        if ($p !== null && (!empty($p['weg']) || empty($p['bild']))) { $q = self::heimat_suchen($asin, $land); if ($q) { $p = $q; } }
        if ($p !== null) {
            set_transient("sab_{$land}_{$asin}", $p, self::TTL);
            update_option("sab_alt_{$land}_{$asin}", $p, false);
            return $p;
        }
        // API gerade nicht erreichbar: letzter Stand nur, solange er höchstens 1 Tag alt ist (Amazon-Caching-Regel)
        return ($alt && (time() - (int) ($alt['ts'] ?? 0)) <= self::TTL) ? $alt : null;
    }

    /** Gemerkter Heimat-Store eines Produkts (ASIN => Land), wenn es im Standardstore der Seite nicht zu haben ist. */
    public static function heimat_land(string $asin, string $land): string {
        $m = array_filter(self::heimat_liste()) + (array) get_option('sab_asin_land', []);
        return isset($m[$asin]) && isset(self::LAENDER[$m[$asin]]) && self::tag((string) $m[$asin]) !== '' ? (string) $m[$asin] : $land;
    }

    /** Eigene Liste „nur in einem anderen Store“ (Einstellungen): ASIN [= Land]; ohne Land wird gesucht. @return array<string,string> ASIN => Land oder '' */
    public static function heimat_liste(): array {
        $o = [];
        foreach (preg_split('/\R/', (string) get_option('sab_heimat_liste', '')) as $z) {
            $t = preg_split('/[\s=:,;|]+/', trim($z), -1, PREG_SPLIT_NO_EMPTY); $a = strtoupper((string) ($t[0] ?? ''));
            if (strlen(self::asin($a)) === 10) { $l = self::land_schluessel((string) ($t[1] ?? '')); $o[$a] = isset(self::LAENDER[$l]) && ($t[1] ?? '') !== '' ? $l : ''; }
        }
        return $o;
    }

    /** Das Produkt ist im angefragten Store unbekannt oder ohne Bild: in den anderen Stores mit eigener Partner-ID suchen (höchstens 4 Abrufe), Treffer als Heimat-Store merken. Es wird nichts gespeichert außer dem Land. */
    public static function heimat_suchen(string $asin, string $land): ?array {
        if (!array_key_exists($asin, self::heimat_liste())) { return null; }   // nur für Produkte, die du ausdrücklich eingetragen hast (sonst würde ein ausgefallenes Produkt nie ersetzt)
        $n = 0;
        foreach (['com', 'co.uk', 'ca', 'com.au', 'de', 'fr', 'it', 'es'] as $k) {
            if ($k === $land || self::tag($k) === '') { continue; }
            if (++$n > 4) { break; }
            $q = self::abrufen($asin, $k, []);
            if ($q !== null && empty($q['weg']) && !empty($q['bild']) && !empty($q['link'])) {
                $m = (array) get_option('sab_asin_land', []); if (($m[$asin] ?? '') !== $k && count($m) < 500) { $m[$asin] = $k; update_option('sab_asin_land', $m, false); }
                return $q;
            }
        }
        return null;
    }

    /** Plant einen einmaligen Abruf im WP-Cron (ohne Doppelungen), damit Seitenaufrufe nie auf Amazon warten. */
    public static function im_hintergrund(string $hook, array $args): void {
        if (!function_exists('wp_schedule_single_event') || wp_next_scheduled($hook, $args)) { return; }
        wp_schedule_single_event(time(), $hook, $args);
        if (function_exists('spawn_cron')) { spawn_cron(); }
    }

    /**
     * Stündlich: Produkte und Bilder, die fehlen oder in den nächsten Stunden ablaufen, rechtzeitig frisch holen (höchstens 12 je Lauf).
     * So ist der Zwischenspeicher (Amazon: höchstens 1 Tag) nie leer, auch wenn lange kein Besucher da war oder ein Update stattfand.
     */
    public static function auffrischen(): void {
        $land = self::land(''); $n = 0;
        foreach (self::alle_asins() as $asin) {
            if ($n >= 12) { break; }
            $asin = (string) $asin; if (!self::asin($asin)) { continue; }
            $c = get_transient("sab_{$land}_{$asin}");
            if (!$c || time() - (int) ($c['ts'] ?? 0) > self::TTL - 6 * HOUR_IN_SECONDS) { self::holen($asin, $land); $n++; continue; }
            if (!empty($c['bild']) && !empty($c['link'])) {
                $f = self::bild_pfad($land, $asin, 0);
                if (!file_exists($f) || time() - filemtime($f) > self::TTL - 6 * HOUR_IN_SECONDS) { self::bild_url($c, $asin, $land, 0, true); $n++; }
            }
        }
    }

    public static function holen($asin, $land): void {
        $asin = (string) $asin; $land = (string) $land;
        if (!isset(self::LAENDER[$land]) || !self::asin($asin)) { return; }
        $p = self::produkt($asin, $land, true);
        if ($p && !empty($p['bild'])) { self::bild_url($p, $asin, $land, 0, true); }
    }

    public static function bild_holen($land, $asin, $idx): void {
        $p = self::produkt((string) $asin, (string) $land, false, true);
        if ($p) { self::bild_url($p, (string) $asin, (string) $land, (int) $idx, true); }
    }

    public static function abrufen(string $asin, string $land, array $alt): ?array {
        $token = self::token($land);
        $tag   = self::tag($land);
        if (!$token || !$tag) { return null; }
        $mp = self::mp_info($land)[0];

        $r = self::api_post([
            'timeout' => 10,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
                'x-marketplace' => $mp,
            ],
            'body' => wp_json_encode([
                'itemIds'     => [(string) $asin],
                'itemIdType'  => 'ASIN',
                'marketplace' => $mp,
                'partnerTag'  => $tag,
                'resources'   => ['images.primary.large', 'images.variants.large', 'itemInfo.title', 'offersV2.listings.availability', 'offersV2.listings.price', 'offersV2.listings.isBuyBoxWinner'],
            ]),
        ]);
        if (is_wp_error($r) || wp_remote_retrieve_response_code($r) !== 200) { return null; }
        $j  = json_decode(wp_remote_retrieve_body($r), true);
        $it = $j['itemsResult']['items'][0] ?? null;
        if (!$it || empty($it['detailPageURL'])) {
            // „Unbekannt“ nur bei eindeutiger Antwort von Amazon (Produkt nicht gefunden/nicht zugänglich); jede andere Fehlermeldung zählt als „nicht erreichbar“, nie als „Produkt weg“
            $codes = []; foreach ((array) ($j['errors'] ?? []) as $e_) { $codes[] = (string) ($e_['code'] ?? '') . ' ' . (string) ($e_['message'] ?? ''); }
            if ($codes && !preg_match('/ItemNotAccessible|InvalidParameterValue|ItemNotFound|NoResults|NotFound|not\s+(?:found|accessible)/i', implode(' ', $codes))) { return null; }
            // Amazon antwortet, kennt das Produkt aber nicht (mehr)
            return ['ts' => time(), 'titel' => $alt['titel'] ?? '', 'bild' => '', 'link' => '', 'weg' => true, 'verfuegbar' => false];
        }
        $l = self::bestes_angebot($it);
        return [
            'ts'         => time(),
            'preis'      => self::preis_von($l),
            'titel'      => $it['itemInfo']['title']['displayValue'] ?? ($alt['titel'] ?? ''),
            'bild'       => $it['images']['primary']['large']['url'] ?? '',
            'bilder'     => self::bilderliste($it),
            'link'       => $it['detailPageURL'], // von Amazon geliefert, enthält Partner-ID, nicht verändern
            'weg'        => false,
            'status'     => (string) ($l['availability']['type'] ?? ''),
            // Amazon prüft für einen Standard-Lieferort: OUT_OF_STOCK heißt nicht, dass es für Spanien nicht lieferbar ist
            'verfuegbar' => !empty($it['offersV2']['listings']) && (get_option('sab_strikt') !== '1' || isset(((array) get_option('sab_trotz', []))[$asin]) || (string) ($l['availability']['type'] ?? '') !== 'OUT_OF_STOCK'),
        ];
    }

    /** Preis aus einem Angebot; probiert mehrere Stellen, weil nicht jedes Angebot dieselbe Form hat. */
    public static function preis_von(?array $l): string {
        if (!$l) { return ''; }
        $p = $l['price'] ?? [];
        if (!empty($p['money']['displayAmount'])) { return (string) $p['money']['displayAmount']; }
        if (!empty($p['displayAmount']))          { return (string) $p['displayAmount']; }
        if (isset($p['money']['amount']))         { return number_format((float) $p['money']['amount'], 2, ',', '.') . ' ' . ($p['money']['currency'] ?? ''); }
        if (!empty($p['pricePerUnit']['displayAmount'])) { return (string) $p['pricePerUnit']['displayAmount'] . ' (Einheit)'; }
        return '';
    }

    /** Amazon erlaubt anfangs 1 Abfrage pro Sekunde (sonst 429): Mindestabstand einhalten und bei 429 einmal nach kurzer Pause wiederholen. */
    public static function api_post(array $args) {
        static $zuletzt = 0.0;
        for ($versuch = 0; $versuch < 4; $versuch++) {
            $warte = 1.1 - (microtime(true) - $zuletzt);
            if ($warte > 0 && !defined('SAB_SYNC')) { usleep((int) ($warte * 1000000)); }
            $r = wp_remote_post(self::API, $args);
            $zuletzt = microtime(true);
            $c = is_wp_error($r) ? 0 : (int) wp_remote_retrieve_response_code($r);
            if ($c !== 0 && $c !== 429 && $c < 500) { break; }   // Erfolg oder eindeutige Ablehnung: fertig; Drosselung, Serverfehler und Netzfehler wiederholen
            if (!defined('SAB_SYNC')) { usleep((2 << $versuch) * 1000000); }   // 2, 4, 8 Sekunden
        }
        return $r;
    }

    /** Streichpreis und Ersparnis aus dem Angebot (Felder price.savingBasis / price.savings). */
    public static function spar_von(?array $l): array {
        $p = (array) ($l['price'] ?? []);
        $basis = (string) ($p['savingBasis']['money']['displayAmount'] ?? ($p['savingBasis']['displayAmount'] ?? ''));
        $ers   = (string) ($p['savings']['money']['displayAmount'] ?? ($p['savings']['displayAmount'] ?? ''));
        $proz  = isset($p['savings']['percentage']) ? (int) $p['savings']['percentage'] : null;
        return ['streich' => $basis, 'ersparnis' => $ers, 'prozent' => $proz];
    }

    

    /** Aktion (Deal/Coupon-Typ) aus irgendeinem Angebot des Produkts. */
    public static function deal_von(array $it): string {
        foreach ((array) ($it['offersV2']['listings'] ?? []) as $l) {
            $d = (array) ($l['dealDetails'] ?? []);
            if ($d) { $t = trim((string) ($d['badge'] ?? '') . ' ' . (string) ($l['type'] ?? '') . ' ' . (string) ($d['accessType'] ?? '')); return $t !== '' ? $t : 'Aktion'; }
            if (in_array((string) ($l['type'] ?? ''), ['LIGHTNING_DEAL', 'SUBSCRIBE_AND_SAVE'], true)) { return (string) $l['type']; }
        }
        return '';
    }

    /** [Kategorie, Verkaufsrang] aus browseNodeInfo (zuerst der Rang der Webseite, sonst der des ersten Knotens mit Rang). */
    public static function rang_von(array $it): array {
        $wr = (array) ($it['browseNodeInfo']['websiteSalesRank'] ?? []);
        $kat = (string) ($wr['contextFreeName'] ?? ($wr['displayName'] ?? ''));
        $rang = isset($wr['salesRank']) ? (int) $wr['salesRank'] : null;
        foreach ((array) ($it['browseNodeInfo']['browseNodes'] ?? []) as $bn) {
            if ($kat === '') { $kat = (string) ($bn['contextFreeName'] ?? ($bn['displayName'] ?? '')); }
            if ($rang === null && isset($bn['salesRank'])) { $rang = (int) $bn['salesRank']; }
        }
        return [$kat, $rang];
    }

    public static function verkaeufer_von(?array $l): string {
        if (!$l) { return ''; }
        $m = $l['merchantInfo'] ?? [];
        return (string) ($m['name'] ?? ($m['id'] ?? ''));
    }

    /** Kurzer Befund, warum Preis oder Verkäufer fehlen (nur für die Verwaltung). */
    public static function diagnose(array $it): string {
        $ls = (array) ($it['offersV2']['listings'] ?? []);
        if (!isset($it['offersV2'])) { return 'Amazon lieferte keinen Angebotsblock (offersV2).'; }
        if (!$ls) { return 'Angebotsblock leer: kein Angebot für dein Land / diesen Zugang.'; }
        $l = self::bestes_angebot($it);
        $t = count($ls) . ' Angebot(e)';
        if (self::preis_von($l) === '') { $t .= ', ohne Preisfeld (Felder: ' . implode(', ', array_keys((array) $l)) . ')'; }
        if (self::verkaeufer_von($l) === '') { $t .= ', ohne Verkäufer'; }
        return $t;
    }

    /** Standard-Gewichte des Scores (Summe 100). „prime“ bleibt 0, solange die Schnittstelle Prime nicht liefert. */
    const SCORE_STANDARD = ['rang' => 27, 'buybox' => 20, 'angebot' => 13, 'preis' => 20, 'streich' => 20, 'deal' => 10, 'bewertung' => 100, 'konstanz' => 10, 'prime' => 42, 'liefer' => 42, 'provision' => 50, 'versand' => 25];
    /** Kategorien, in denen ein Verkaufsrang für Garten-Produkte zählt (Hauptkategorie und typische Unterkategorien). */
    const GARTEN_KAT = '/jard[ií]n|garten|giardin|garden|lawn|c[eé]sped|outdoor|plaga|control de (?:aves|animales|plagas|insectos|roedores|caracoles)|babosa|caracol|\baves?\b|cerca|valla|huerto|plantas?\b|riego|cultivo|abono|maceta|invernadero|semill|poda|jardiner/iu';
    const SCORE_NAMEN = [
        'versand' => 'Lieferkosten (hoch = Abzug)',
        'rang'    => 'Verkaufsrang',
        'buybox'  => 'Buy Box (Kaufen-Button)',
        'angebot' => 'Angebot verfügbar',
        'preis'   => 'Günstiger Preis (im Vergleich zur Gruppe)',
        'streich' => 'Streichpreis / Ersparnis',
        'deal'    => 'Aktion / Deal',
        'bewertung' => 'Bewertung (Sterne und Anzahl, von Hand)',
        'konstanz' => 'Konstanz (Tage mit gutem Score)',
        'prime'   => 'Prime (von Hand)',
        'liefer'  => 'Lieferzeit (von Hand, Ø Hauptstädte)',
        'provision' => 'Provision der Kategorie (Tabelle im Reiter Score)',
    ];

    /** Gewichte aus den Einstellungen; Fehlendes und Ungültiges fällt auf den Standard zurück. @return array<string,int> */
    public static function score_gewichte(): array {
        $w = (array) get_option('sab_score_w', []); $out = [];
        foreach (self::SCORE_STANDARD as $k => $std) { $out[$k] = isset($w[$k]) && is_numeric($w[$k]) ? max(0, min(1000000, (int) $w[$k])) : $std; }
        return array_sum($out) > 0 ? $out : self::SCORE_STANDARD;
    }

    const K_SCHWELLE = 60;   // ab diesem Score gilt ein Tag als „gut“
    const K_MIN = 5;         // so viele aufgezeichnete Tage braucht die Konstanz
    const K_FENSTER = 30;    // Tage, die zählen

    /** Hält pro Produkt und Tag den Score (ohne Konstanz) fest, höchstens 60 Tage; Anteil guter Tage der letzten 30 Tage kommt zurück in die Daten. */
    public static function mit_verlauf(array $d, bool $speichern = false): array {
        if (empty($d['items'])) { return $d; }
        $v = (array) get_option('sab_verlauf', []); $heute = gmdate('Y-m-d'); $neu = false;
        foreach ($d['items'] as $a => $x) {
            $x['trotz'] = isset(((array) get_option('sab_trotz', []))[$a]);
            $x['bonus'] = (int) (((array) get_option('sab_bonus', []))[$a] ?? 0);
            if ($speichern && empty($d['fehler'])) {
                $sc = self::score($x, true)[0];
                if (($v[$a][$heute] ?? null) !== $sc) { $v[$a][$heute] = $sc; $neu = true; }
                if (count($v[$a]) > 60) { ksort($v[$a]); $v[$a] = array_slice($v[$a], -60, null, true); }
            }
            $tage = array_filter((array) ($v[$a] ?? []), fn($k) => $k >= gmdate('Y-m-d', time() - (self::K_FENSTER - 1) * DAY_IN_SECONDS), ARRAY_FILTER_USE_KEY);
            unset($d['items'][$a]['k_anteil'], $d['items'][$a]['k_tage'], $d['items'][$a]['k_reihe']);
            if (count($tage) >= self::K_MIN) {
                $gut = count(array_filter($tage, fn($t) => $t >= self::K_SCHWELLE));
                $d['items'][$a]['k_anteil'] = $gut / count($tage); $d['items'][$a]['k_tage'] = count($tage);
            }
            if ($tage) { ksort($tage); $d['items'][$a]['k_reihe'] = array_values($tage); }
        }
        if ($neu) { update_option('sab_verlauf', $v, false); }
        return $d;
    }

    const ALARM_FALL = 20;   // so viele Score-Punkte unter dem Mittel der Vortage gelten als Absturz

    /** Absturz im Score-Verlauf: letzter Wert mindestens ALARM_FALL unter dem Mittel der bis zu 7 Tage davor (mindestens 2 Vortage nötig). @param array<string,int> $reihe Datum => Score @return array{0:int,1:int}|null [Mittel davor, jetzt] */
    public static function alarm_fall(array $reihe): ?array {
        ksort($reihe); $jetzt = end($reihe); if ($jetzt === false) { return null; }
        $davor = array_slice(array_slice($reihe, 0, -1, true), -7, null, true);
        if (count($davor) < 2) { return null; }
        $m = (int) round(array_sum($davor) / count($davor));
        return $m - (int) $jetzt >= self::ALARM_FALL ? [$m, (int) $jetzt] : null;
    }

    /** Prüft alle verwendeten Produkte auf Absturz oder Nicht-Lieferbarkeit und merkt sich die Alarme samt bereitstehendem Ersatz. @return array<string,array> */
    public static function alarm_berechnen(): array {
        $land = self::land(''); $d = (array) self::uebersicht_daten($land, false); $v = (array) get_option('sab_verlauf', []); $trotz = (array) get_option('sab_trotz', []); $alt = (array) get_option('sab_alarm', []); $neu = []; $abfall = []; $abfall_alt = (array) get_option('sab_score_abfall', []);
        foreach (self::alle_asins() as $a) {
            if (!empty($d['fehler'])) { continue; }
            // Rot oben nur, wenn Amazon das Produkt nicht mehr kennt (Bildausfall meldet bild_hinweis). Score-Abfall und „nicht lieferbar“ sind nur Anlass zum Tausch und laufen über den Reiter Austausch.
            $grund = isset($d['items'][$a]) || !self::asin_weg((string) $a, $land) ? '' : 'Amazon kennt das Produkt nicht mehr';
            if (isset($d['items'][$a]) && ($f = self::alarm_fall((array) ($v[$a] ?? []))) !== null) { $abfall[$a] = $f[1]; }   // nur als kleiner Hinweis im Plugin
            if ($grund === '') { continue; }
            $er = self::ersatz_fuer($a, $land); arsort($er); $er = array_keys($er);   // „neu“ vor „geprüft“ sortiert alphabetisch, daher unten gezielt geprüfte zuerst
            $ge = array_values(array_filter($er, fn($b) => (self::ersatz_fuer($a, $land)[$b] ?? '') === 'geprüft'));
            $neu[$a] = ['seit' => $alt[$a]['seit'] ?? time(), 'grund' => $grund, 'ersatz' => array_slice(array_merge($ge, array_diff($er, $ge)), 0, 3)];
        }
        update_option('sab_alarm', $neu, false); update_option('sab_score_abfall', $abfall, false);
        try {
            $pn = self::produkte(); $hinweis = "\n\nWas tun: Seitenleiste > Plugin > Austausch bzw. Ausfälle und Wartung.";
            $z1 = [];
            foreach ($abfall as $a => $sc) { if (!isset($abfall_alt[$a])) { $z1[] = (($pn[$a] ?? '') ?: $a) . ' (' . $a . '): Score ' . (is_scalar($sc) ? $sc : '?'); } }
            if ($z1) { self::alarm('score', 'Score-Absturz bei Produkten', "Neu abgestürzt:\n  " . implode("\n  ", $z1) . $hinweis); }
            $z2 = [];
            foreach ($neu as $a => $x) { if (!isset($alt[$a])) { $z2[] = (($pn[$a] ?? '') ?: $a) . ' (' . $a . '): ' . (string) ($x['grund'] ?? ''); } }
            if ($z2) { self::alarm('weg', 'Produkte bei Amazon nicht mehr bekannt', "Neu betroffen:\n  " . implode("\n  ", $z2) . $hinweis); }
        } catch (\Throwable $e) { /* Mail darf die Berechnung nie stören */ }
        return $neu;
    }

    

    

    

    /** Farbverlauf des Scores: rot bis 39, orange bis 59, gelbgrün bis 79, grün ab 80. */
    public static function score_farbe(int $p): string {
        return $p >= 80 ? '#1a7f37' : ($p >= 60 ? '#6a9a1f' : ($p >= 40 ? '#b36b00' : '#a00'));
    }

    /** Schätzt die Größe einer Kategorie aus den eigenen Daten: Hauptkategorie Jardín fest 1,5 Mio., sonst doppelter größter beobachteter Rang (mindestens 2000). Eingetragene Größen haben Vorrang. */
    public static function mit_kat_schaetzung(array $d): array {
        if (empty($d['items'])) { return $d; }
        $max = [];
        foreach ($d['items'] as $x) { $k = mb_strtolower((string) ($x['kategorie'] ?? '')); if ($k !== '' && isset($x['rang'])) { $max[$k] = max($max[$k] ?? 0, (int) $x['rang']); } }
        foreach ($d['items'] as $a => $x) {
            unset($d['items'][$a]['kat_groesse_s']);
            $k = mb_strtolower((string) ($x['kategorie'] ?? ''));
            if ($k === '' || !isset($max[$k])) { continue; }
            $d['items'][$a]['kat_groesse_s'] = preg_match('/^jard[ií]n$/iu', $k) ? 1500000 : max(2000, 2 * $max[$k]);
        }
        return $d;
    }

    /** Provisionssätze je Kategorie (Einstellung, eine Zeile „Kategorie | Prozent“; „*“ = Standardsatz); Schlüssel klein geschrieben. */
    public static function provisionen(): array {
        $out = [];
        foreach (preg_split('/\R/', (string) get_option('sab_provision', '')) as $z) {
            $t = array_map('trim', explode('|', $z));
            if (count($t) >= 2 && $t[0] !== '' && preg_match('/\d/', $t[1])) { $out[mb_strtolower($t[0])] = (float) str_replace(',', '.', preg_replace('/[^\d,.]/', '', $t[1])); }
        }
        return $out;
    }

    /** Provisionssatz in Prozent: der am Produkt gelesene Wert (7. Feld der Handdaten), sonst die Kategorie: genauer Name, sonst Namensteil, sonst „*“, sonst null. */
    public static function provision_satz(array $x): ?float {
        if (isset($x['provision']) && $x['provision'] !== null) { return (float) $x['provision']; }   // am Produkt selbst gelesen (SiteStripe), hat Vorrang
        return self::provision_kategorie($x);
    }

    /** Satz nur aus der Kategorietabelle (Reiter Score): genauer Name, sonst Namensteil, sonst „*“, sonst null. */
    public static function provision_kategorie(array $x): ?float {
        $t = self::provisionen(); if (!$t) { return null; }
        $k = mb_strtolower(trim((string) ($x['kategorie'] ?? '')));
        if ($k !== '') {
            if (isset($t[$k])) { return $t[$k]; }
            foreach ($t as $name => $satz) { if ($name !== '*' && (mb_strpos($k, $name) !== false || mb_strpos($name, $k) !== false)) { return $satz; } }
        }
        return $t['*'] ?? null;
    }

    /** Zahl der Produkte je Kategorie (Einstellung, eine Zeile „Kategorie | Anzahl“); Schlüssel klein geschrieben. */
    public static function kat_groessen(): array {
        $out = [];
        foreach (preg_split('/\R/', (string) get_option('sab_kat_groesse', '')) as $z) {
            $t = array_map('trim', explode('|', $z));
            if (count($t) >= 2 && $t[0] !== '' && (int) preg_replace('/\D/', '', $t[1]) > 0) { $out[mb_strtolower($t[0])] = (int) preg_replace('/\D/', '', $t[1]); }
        }
        return $out;
    }

    /** Zahl aus einem Preistext wie „12,99 €“ oder „€1.299,00“. */
    public static function preiszahl(string $p): ?float {
        if (!preg_match('/\d[\d.,]*/', $p, $m)) { return null; }
        $z = $m[0];
        if (strpos($z, ',') !== false && strpos($z, '.') !== false) { $z = strrpos($z, ',') > strrpos($z, '.') ? str_replace(',', '.', str_replace('.', '', $z)) : str_replace(',', '', $z); }
        elseif (strpos($z, ',') !== false) { $z = str_replace(',', '.', $z); }
        elseif (preg_match('/\.\d{3}$/', $z)) { $z = str_replace('.', '', $z); }
        return (float) $z;
    }

    /**
     * Von Hand gepflegte Daten, eine Zeile pro Produkt: „ASIN | Sterne | Anzahl | Prime (ja/nein) | Lieferzeit je Stadt | Datum“,
     * z. B. „B001AUKTYG | 4,1 | 588 | ja | Madrid 2, Barcelona 3, Sevilla 2 | 2026-10-24“. Leere Felder bleiben leer. @return array<string,array>
     */
    /** Lieferkosten-Feld (8. Feld der Handdaten): „gratis“/„0“/„Prime“ = 0, Betrag in der Landeswährung, leer/„?“ = unbekannt (null). */
    public static function lieferkosten_wert(string $v): ?float {
        $v = mb_strtolower(trim($v));
        if ($v === '' || $v === '?' || $v === '-') { return null; }
        if (preg_match('/gratis|kostenlos|free|frei|prime|^0+(?:[.,]0+)?$/u', $v)) { return 0.0; }
        return preg_match('/\d/', $v) ? (float) str_replace(',', '.', preg_replace('/[^\d,.]/', '', $v)) : null;
    }

    public static function manuell_daten(): array {
        $out = [];
        foreach (preg_split('/\R/', (string) get_option('sab_manuell', '')) as $z) {
            $t = array_map('trim', explode('|', $z));
            $a = self::asin($t[0] ?? ''); if (strlen($a) !== 10) { continue; }
            $zahl = fn($v) => $v !== '' && preg_match('/\d/', $v) ? (float) str_replace(',', '.', preg_replace('/[^\d,.]/', '', $v)) : null;
            $tage = null;
            if (preg_match_all('/(\d+(?:[.,]\d+)?)\s*(?:T|Tage?|d)?\b/u', preg_replace('/\p{L}+/u', ' ', (string) ($t[4] ?? '')), $m) && $m[1]) {
                $v = array_map(fn($n) => (float) str_replace(',', '.', $n), $m[1]); $tage = array_sum($v) / count($v);
            }
            $p = mb_strtolower($t[3] ?? '');
            $out[$a] = [
                'sterne' => $zahl($t[1] ?? ''), 'anzahl' => isset($t[2]) && $t[2] !== '' ? (int) preg_replace('/\D/', '', $t[2]) : null,
                'prime' => $p === '' || in_array($p, ['-', '?', 'nv', 'n/v', 'weg', 'nicht verfügbar'], true) ? null : in_array($p, ['ja', 'yes', 'j', '1', 'prime'], true),   // ja = Prime, nein = gelesen und kein Prime, „-“ = nicht von Amazon versendet, Prime über Händler möglich (unsicher, neutral gewertet), „nv“/„weg“ = bei Amazon nicht verfügbar, leer = unbekannt/ungeprüft
                'ohne_bewertung' => trim((string) ($t[1] ?? '')) === '' && trim((string) ($t[2] ?? '')) === '' && trim((string) ($t[5] ?? '')) !== '',
                'gelesen_weg' => in_array($p, ['nv', 'n/v', 'weg', 'nicht verfügbar'], true), 'prime_unsicher' => $p === '-', 'liefertage' => $tage,
                'lieferkosten' => self::lieferkosten_wert((string) ($t[7] ?? '')), 'liefertext' => $t[4] ?? '', 'manuell_stand' => $t[5] ?? '', 'provision' => isset($t[6]) && preg_match('/\\d/', $t[6]) ? (float) str_replace(',', '.', preg_replace('/[^\\d,.]/', '', $t[6])) : null,
            ];
        }
        return $out;
    }

    public static function mit_manuell(array $d): array {
        if (empty($d['items'])) { return $d; }
        foreach (self::manuell_daten() as $a => $m) { if (isset($d['items'][$a])) { $d['items'][$a] = array_merge($d['items'][$a], $m); } }
        return $d;
    }

    /** Preis im Vergleich: Verhältnis zum mittleren Preis der Produktgruppe (sonst der Kategorie), ab drei Produkten mit Preis. */
    public static function mit_preisindex(array $d): array {
        if (empty($d['items'])) { return $d; }
        $gruppen = self::gruppen(); $preise = [];
        foreach ($d['items'] as $a => $x) { $z = self::preiszahl((string) ($x['preis'] ?? '')); if ($z) { $preise[$a] = $z; } }
        $median = function (array $v): float { sort($v); $n = count($v); return $n % 2 ? $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2; };
        foreach ($d['items'] as $a => &$x) {
            unset($x['preisrel']);
            if (!isset($preise[$a])) { continue; }
            $vgl = [];
            foreach ($gruppen as $liste) { if (in_array((string) $a, $liste, true)) { foreach ($liste as $b) { if (isset($preise[$b])) { $vgl[$b] = $preise[$b]; } } } }
            if (count($vgl) < 3) {
                $vgl = [];
                $kat = (string) ($x['kategorie'] ?? '');
                if ($kat !== '') { foreach ($d['items'] as $b => $y) { if ((string) ($y['kategorie'] ?? '') === $kat && isset($preise[$b])) { $vgl[$b] = $preise[$b]; } } }
            }
            if (count($vgl) >= 3) { $m = $median(array_values($vgl)); if ($m > 0) { $x['preisrel'] = round($preise[$a] / $m, 2); } }
        }
        unset($x);
        return $d;
    }

    /**
     * Produktscore 0 bis 100 aus den Amazon-Daten, gewichtet nach den Einstellungen (Reiter „Score“).
     * Der Rang zählt nur in Garten-Kategorien. Ohne Rang ist der Score auf 60 begrenzt.
     * @return array{0:int,1:string,2:array} [Score, Hinweis, Einzelposten [Name, Gewicht, Faktor 0..1, Punkte, Erklärung]]
     */
    public static function score(array $x, bool $ohne_k = false): array {
        $w = self::score_gewichte(); if ($ohne_k || !isset($x['k_anteil'])) { $w['konstanz'] = 0; } $summe = array_sum($w);   // ohne genug Verlauf zählt die Konstanz nicht
        $r = $x['rang'] ?? null; $fremd = false;
        $kat = (string) ($x['kategorie'] ?? '');
        $groesse = $kat !== '' ? (self::kat_groessen()[mb_strtolower($kat)] ?? null) : null; $geschaetzt = false;
        if ($groesse === null && isset($x['kat_groesse_s'])) { $groesse = (int) $x['kat_groesse_s']; $geschaetzt = true; }
        if ($r !== null && $kat !== '' && $groesse === null && !preg_match(self::GARTEN_KAT, $kat)) { $fremd = true; }   // andere Kategorie ohne bekannte Größe: Rang zählt abgeschwächt
        $f = [];
        if ($r === null) { $f['rang'] = [0.5, 'ohne Verkaufsrang']; }   // neue Produkte haben noch keinen Rang: neutral, nicht schlecht
        elseif ($groesse) {   // Rang im Verhältnis zur Zahl der Produkte der Kategorie
            $pz = max(1, $r) / max(1, $groesse);
            $f['rang'] = [max(0.0, min(1.0, 1 - log10(max($pz, 1e-4) / 1e-4) / log10(5000))), 'Platz ' . number_format((int) $r, 0, ',', '.') . ' von ' . ($geschaetzt ? 'ca. ' : '') . number_format((int) $groesse, 0, ',', '.') . ' (' . round(100 * $pz, 2) . ' %)'];
        } else {
            $f['rang'] = [max(0.0, min(1.0, 1 - log10(max(1, $r) / 100) / log10(5000))) * ($fremd ? 0.7 : 1.0), 'Platz ' . number_format((int) $r, 0, ',', '.') . ($fremd ? ' in ' . $kat . ' (Kategoriegröße unbekannt, 70 % gewertet)' : '')];
        }
        $f['buybox'] = !empty($x['kaufen']) ? [1.0, 'ja'] : [0.0, 'nein'];
        $st = (string) ($x['status'] ?? '');
        if (!empty($x['trotz']) || $st === 'IN_STOCK' || ($st === '' && !empty($x['lieferbar']))) { $f['angebot'] = [1.0, 'lieferbar']; }
        elseif ($st === 'IN_STOCK_SCARCE') { $f['angebot'] = [0.7, 'wenige Stück']; }
        elseif (!empty($x['lieferbar']) && $st !== 'OUT_OF_STOCK') { $f['angebot'] = [0.5, 'eingeschränkt']; }
        else { $f['angebot'] = [0.0, 'kein Angebot']; }
        if (($x['preis'] ?? '') === '') { $f['preis'] = [0.0, 'kein Preis']; }
        elseif (isset($x['preisrel'])) { $f['preis'] = [max(0.0, min(1.0, (1.5 - (float) $x['preisrel']) / 0.8)), round(100 * (float) $x['preisrel']) . ' % des Gruppenpreises']; }
        else { $f['preis'] = [0.5, 'kein Vergleich möglich']; }
        $f['streich'] = !empty($x['spar']['streich']) ? [1.0, 'vorhanden'] : [0.0, 'keiner'];
        $f['deal'] = !empty($x['deal']) ? [1.0, (string) $x['deal']] : [0.0, 'keine'];
        if (isset($x['sterne']) && $x['sterne'] !== null) {   // vorsichtig bewertet: wenige Bewertungen ziehen zum Mittelwert 4,0
            $n = (int) ($x['anzahl'] ?? 0); $st5 = ((float) $x['sterne'] * $n + 3.9 * 30) / ($n + 30);   // wenige Bewertungen ziehen stark zum Mittelwert 3,9, viele zählen voll
            // 3,6 Sterne = 0, 4,8 = 1: hohe Vierer-Werte werden deutlich besser eingestuft
            $f['bewertung'] = [max(0.0, min(1.0, ($st5 - 3.6) / 1.2)), str_replace('.', ',', (string) $x['sterne']) . ' ★ (' . $n . ')'];
        } else { $f['bewertung'] = [0.5, 'unbekannt']; }
        $f['konstanz'] = isset($x['k_anteil']) ? [max(0.0, min(1.0, (float) $x['k_anteil'])), round(100 * (float) $x['k_anteil']) . ' % der letzten ' . (int) ($x['k_tage'] ?? 0) . ' Tage mit Score ab ' . self::K_SCHWELLE] : [0.5, 'noch zu wenig Daten (ab ' . self::K_MIN . ' Tagen)'];
        $f['prime'] = isset($x['prime']) && $x['prime'] !== null ? [$x['prime'] ? 1.0 : 0.0, $x['prime'] ? 'ja' : 'nein'] : [0.5, 'unbekannt'];
        $f['liefer'] = isset($x['liefertage']) && $x['liefertage'] !== null ? [max(0.0, min(1.0, (7 - (float) $x['liefertage']) / 6)), 'Ø ' . str_replace('.', ',', (string) round((float) $x['liefertage'], 1)) . ' Tage'] : [0.5, 'unbekannt'];
        $lk = isset($x['lieferkosten']) && $x['lieferkosten'] !== null ? (float) $x['lieferkosten'] : null;   // Lieferkosten: gratis/Prime = voll, ab etwa 8 Geldeinheiten 0
        $f['versand'] = $lk !== null ? [max(0.0, min(1.0, 1 - $lk / 8)), $lk <= 0 ? 'gratis' : str_replace('.', ',', (string) round($lk, 2)) . ' Versand'] : (($x['prime'] ?? null) === true ? [1.0, 'Prime'] : [0.5, 'unbekannt']);
        $pv = self::provision_satz($x);
        $f['provision'] = $pv !== null ? [max(0.0, min(1.0, $pv / 10)), str_replace('.', ',', (string) $pv) . ' %'] : [0.5, 'unbekannt'];
        $roh = 0.0; $det = [];
        foreach (self::SCORE_STANDARD as $k => $_) {
            $pt = $summe > 0 ? 100 * $w[$k] * $f[$k][0] / $summe : 0;
            $roh += $pt; $det[] = [self::SCORE_NAMEN[$k], $w[$k], $f[$k][0], round($pt, 1), $f[$k][1]];
        }
        $bonus = (int) ($x['bonus'] ?? 0);
        $score = (int) round(50 + ($roh - 45) * 2.2) + $bonus;   // gespreizt um die Mitte: statt 30 bis 60 etwa 15 bis 85, Ausreißer dürfen leicht unter 0 oder über 100 liegen
        $hinweis = '';
        if ($r === null) { $hinweis = $f['rang'][1]; } elseif ($fremd) { $hinweis = 'Kategoriegröße von „' . $kat . '“ fehlt (Reiter Score)'; }
        if ($bonus !== 0 && $hinweis === '') { $hinweis = 'inkl. Bonus ' . ($bonus > 0 ? '+' : '') . $bonus; }
        if (self::unklar($x) && empty($x['trotz']) && $r !== null && $r <= 20000) { $hinweis = 'Schnittstelle prüfen: guter Rang, aber kein Angebot'; }
        return [max(-10, min(110, $score)), $hinweis, $det];
    }

    /**
     * Wie dringend ein Produkt getauscht werden muss (0 bis 100), unabhängig davon, wie oft es verlinkt ist: nicht lieferbar, kein Preis oder Prime-Status
     * unklar = 100; sonst bei schwachem Score bis etwa 70, bei sehr langer Lieferzeit 40, bei unter 3,5 Sternen 30; gute Produkte 0. Mal Seitenzahl ergibt die Priorität.
     */
    

    const DRINGLICHKEIT_STANDARD = ['schwelle' => 35, 'faktor' => 2.0, 'tage' => 14.0, 'tage_dr' => 40, 'sterne' => 3.5, 'sterne_dr' => 30];

    

    /** Braucht das Produkt an irgendeiner Stelle ein Bild? Steht es nur als Textlink im Artikel (z. B. unter einem Video), ist ein fehlendes Amazon-Bild kein Austauschgrund. Ohne Fundstelle: ja (vorsichtig). */
    public static function braucht_bild(string $asin): bool {
        static $menge = null, $gesehen = null;
        if ($menge === null) {
            $menge = []; $gesehen = []; global $wpdb;
            if (isset($wpdb) && method_exists($wpdb, 'get_col')) {
                $rows = (array) $wpdb->get_col("SELECT post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','future') AND post_type IN ('post','page') AND (post_content LIKE '%amazon.%' OR post_content LIKE '%[amz\\_%' OR post_content LIKE '%[aawp%' OR post_content LIKE '%[amazon %')");
                foreach ($rows as $c) { [$m_, $g_] = self::bild_bedarf_text((string) $c); $menge += $m_; $gesehen += $g_; }
            }
        }
        return isset($menge[$asin]) || !isset($gesehen[$asin]);
    }

    /** Aus einem Artikeltext: welche ASINs mit Bild verwendet werden (Bild-/Produkt-/Kartenplatzhalter, AAWP-Bild, Bildlink) und welche überhaupt vorkommen. @return array{0:array<string,bool>,1:array<string,bool>} */
    public static function bild_bedarf_text(string $c): array {
        $mit = []; $alle = [];
        if (preg_match_all('/\b(?:asin|fields|box|link|data-sab-asin)\s*=\s*["\']?([A-Za-z0-9]{10})\b|\/(?:dp|gp\/product|product)\/([A-Za-z0-9]{10})\b/i', $c, $m, PREG_SET_ORDER)) { foreach ($m as $x) { $alle[strtoupper(($x[1] ?? '') !== '' ? $x[1] : ($x[2] ?? ''))] = true; } }
        if (preg_match_all('/\[amz_(?:bild|produkt|karte)\b[^\]]*?\basin=["\']([A-Za-z0-9]{10})["\']/i', $c, $m)) { foreach ($m[1] as $a) { $mit[strtoupper($a)] = true; } }
        if (preg_match_all('/\[(?:aawp|amazon)\b[^\]]*\b(?:fields|box)=["\']([^"\']+)["\'][^\]]*\]/i', $c, $m)) { foreach ($m[0] as $i => $whole) { if (preg_match('/box=|thumb|image/i', $whole)) { foreach (explode(',', $m[1][$i]) as $a) { $mit[strtoupper(trim($a))] = true; } } } }
        if (preg_match_all('#<a\b[^>]*?(?:/dp/|/gp/product/|/product/)([A-Za-z0-9]{10})[^>]*>\s*(?:<[^>]+>\s*)*<img\b#i', $c, $m)) { foreach ($m[1] as $a) { $mit[strtoupper($a)] = true; } }
        return [$mit, $alle];
    }

    

    /** Kleine Balkengrafik der Score-Bestandteile (ein Balken je Faktor, Höhe = Wert 0 bis 1) und die schwächsten Gründe als Text. Rot = schwach, grün = stark. */
    public static function score_grafik(array $det): string {
        $b = ''; $schwach = [];
        foreach ($det as [$name, $gew, $wert, $pkt, $text]) {
            if ((float) $gew <= 0) { continue; }
            $hoehe = max(2, (int) round(18 * (float) $wert));
            $farbe = $wert < 0.35 ? '#d63638' : ($wert < 0.65 ? '#dba617' : '#2e9a47');
            $b .= '<span title="' . esc_attr($name . ': ' . $text . ' (' . round((float) $wert * 100) . ' von 100)') . '" style="display:inline-block;width:7px;height:18px;margin-right:2px;background:#eee;position:relative;vertical-align:bottom"><span style="position:absolute;left:0;right:0;bottom:0;height:' . $hoehe . 'px;background:' . $farbe . '"></span></span>';
            if ($wert < 0.35) { $schwach[] = [$wert * $gew, $name . ' (' . $text . ')']; }
        }
        usort($schwach, fn($p, $q) => $p[0] <=> $q[0]);
        $g = $schwach ? '<br><small style="color:#a00" title="Diese Bestandteile drücken den Score am stärksten">schwach: ' . esc_html(implode(', ', array_map(fn($z) => $z[1], array_slice($schwach, 0, 3)))) . '</small>' : '';
        return '<span style="display:inline-block;line-height:1">' . $b . '</span>' . $g;
    }

    /** Rechts neben dem zu tauschenden Produkt: Score (farbig), Preis, Sterne, Prime, Lieferzeit, Rang, Provision und die Grafik der Score-Bestandteile. */
    public static function alt_kennzahlen(array $x, string $asin, int $seiten): string {
        if (!$x) { return '<div style="margin-left:auto;color:#a00"><small>Amazon liefert keine Daten (mehr)</small></div>'; }
        $trotz = (array) get_option('sab_trotz', []); $x['trotz'] = isset($trotz[$asin]);
        [$sc, , $det] = self::score($x); $pv = self::provision_satz($x);
        $t = [];
        $t[] = ($x['preis'] ?? '') !== '' ? esc_html((string) $x['preis']) : '<span style="color:#a00">kein Preis</span>';
        if (isset($x['sterne']) && $x['sterne'] !== null) { $t[] = '&#9733; ' . esc_html(str_replace('.', ',', (string) $x['sterne'])) . ' (' . (int) ($x['anzahl'] ?? 0) . ')'; }
        $t[] = self::prime_zeichen(isset($x['prime']) ? $x['prime'] : null, !empty($x['prime_unsicher']));
        if (isset($x['liefertage']) && $x['liefertage'] !== null) { $t[] = '&#128666; ' . esc_html(str_replace('.', ',', (string) round((float) $x['liefertage'], 1))) . ' T'; }
        if (isset($x['lieferkosten']) && $x['lieferkosten'] !== null) { $t[] = (float) $x['lieferkosten'] <= 0 ? 'Versand gratis' : 'Versand ' . esc_html(str_replace('.', ',', (string) round((float) $x['lieferkosten'], 2))); }
        if (isset($x['rang']) && $x['rang'] !== null) { $t[] = 'Rang ' . number_format((int) $x['rang'], 0, ',', '.'); }
        $t[] = $pv !== null ? esc_html(str_replace('.', ',', (string) $pv)) . ' % Prov.' : 'Prov. ?';
        return '<div style="margin-left:auto;text-align:right;min-width:260px"><span style="font-size:20px;font-weight:700;color:' . self::score_farbe($sc) . '" title="Score des alten Produkts">Score ' . (int) $sc . '</span><br><small>' . implode(' · ', $t) . '</small><br>' . self::score_grafik($det) . '</div>';
    }

    /** Prime als Schildchen: blau mit Haken, bei „kein Prime“ grau und durchgestrichen, bei unbekannt gestrichelt (eigene Gestaltung, nicht das Amazon-Logo). */
    public static function prime_zeichen($prime, bool $unsicher = false): string {
        $b = 'display:inline-block;padding:0 7px;border-radius:4px;font-size:11px;font-weight:700;font-style:italic;line-height:17px;vertical-align:baseline;';
        if ($prime === null && $unsicher) { return '<span style="' . $b . 'border:1px dashed #b36b00;color:#b36b00" title="Nicht von Amazon versendet; Prime über den Händler ist möglich, aber nicht sicher">prime unsicher</span>'; }
        if ($prime === null) { return '<span style="' . $b . 'border:1px dashed #999;color:#888" title="Prime unbekannt">prime ?</span>'; }
        return $prime
            ? '<span style="' . $b . 'background:#0a6fb7;color:#fff" title="Prime">&#10003; prime</span>'
            : '<span style="' . $b . 'background:#f0f0f1;color:#50575e;font-style:normal" title="kein Prime">kein Prime</span>';
    }

    

    

    

    

    

    /** „Nicht auf Lager“ ohne Preis und ohne Verkäufer: Amazons Schnittstelle liefert dann oft nur ein Rest-Angebot, auf Amazon selbst ist das Produkt trotzdem kaufbar. */
    public static function unklar(array $x): bool {
        return ($x['status'] ?? '') === 'OUT_OF_STOCK' && ($x['preis'] ?? '') === '' && ($x['verkaeufer'] ?? '') === '';
    }

    /** Zelle „Lieferbar“: klare Aussage aus der Amazon-Verfügbarkeit (type/message), nicht nur „es gibt ein Angebot“. */
    

    

    /** Angebot mit Kaufen-Button, sonst das erste mit Preis, sonst das erste. */
    public static function bestes_angebot(array $it): ?array {
        $ls = (array) ($it['offersV2']['listings'] ?? []);
        // Angebote, die Amazon als nicht auf Lager meldet, nur nehmen, wenn es kein anderes gibt (sonst falsches „nicht verfügbar“)
        $da = fn($l) => (string) ($l['availability']['type'] ?? '') !== 'OUT_OF_STOCK';
        foreach ($ls as $l) { if ($da($l) && !empty($l['isBuyBoxWinner']) && !empty($l['price']['money']['displayAmount'])) { return $l; } }
        foreach ($ls as $l) { if ($da($l) && !empty($l['price']['money']['displayAmount'])) { return $l; } }
        foreach ($ls as $l) { if ($da($l)) { return $l; } }
        foreach ($ls as $l) { if (!empty($l['isBuyBoxWinner']) && !empty($l['price']['money']['displayAmount'])) { return $l; } }
        foreach ($ls as $l) { if (!empty($l['price']['money']['displayAmount'])) { return $l; } }
        return $ls[0] ?? null;
    }

    /** Hauptbild zuerst, dann die weiteren Bilder (höchstens 6), nur Adressen. */
    public static function bilderliste(array $it): array {
        $out = [];
        if (!empty($it['images']['primary']['large']['url'])) { $out[] = $it['images']['primary']['large']['url']; }
        foreach ((array) ($it['images']['variants'] ?? []) as $v) {
            if (!empty($v['large']['url'])) { $out[] = $v['large']['url']; }
        }
        return array_slice($out, 0, 6);
    }

    /** Zeilen "ASIN: 1 | 3" => [ASIN => [1, 3]] (Bildnummern, 1 = Hauptbild; 2 bis 4 Bilder) */
    public static function bildtests(): array {
        $out = [];
        foreach (preg_split('/\R/', (string) get_option('sab_bildtests', '')) as $z) {
            if (strpos($z, ':') === false) { continue; }
            [$a, $l] = array_map('trim', explode(':', $z, 2));
            $a = self::asin($a);
            $n = array_values(array_unique(array_filter(array_map('intval', explode('|', $l)), fn($x) => $x >= 1 && $x <= 6)));
            if (strlen($a) === 10 && count($n) >= 2 && count($n) <= 4) { $out[$a] = $n; }
        }
        return $out;
    }

    /** Bildvariante für diesen Artikel: [Bildindex, Buchstabe]; ohne Test [0, '']. Stabil je Artikel, ohne Cookie. */
    public static function bildvariante(string $asin, array $p): array {
        $t = self::bildtests()[$asin] ?? null;
        if (!$t) { return [0, '']; }
        $pid = function_exists('get_the_ID') ? (int) get_the_ID() : 0;
        $i = (int) (abs(crc32($pid . '|bild-' . $asin)) % count($t));
        $idx = $t[$i] - 1;
        if ($idx > 0 && empty($p['bilder'][$idx])) { return [0, '']; }
        return [$idx, chr(65 + $i)];
    }

    /** Produkt hat Bild und Link (auch wenn Amazon es gerade nicht liefern kann): dann zeigen wir die Karte trotzdem, statt dass sie verschwindet. */
    public static function hat_bild(?array $p): bool {
        return $p && !empty($p['bild']) && !empty($p['link']);
    }

    

    /** Steht dieses Produktbild wirklich noch aus? Frisch eingetragene Produkte werden zuerst sofort abgerufen (höchstens $budget je Aufruf, je ASIN nur alle 5 Minuten), nie nur wegen eines noch fehlenden Zwischenspeichers gemeldet. */
    public static function bild_noch_offen(array $e, string $land, int &$budget): ?bool {   // true = fehlt, false = behoben, null = Abruf läuft noch (merken, nicht melden)
        $asin = (string) $e['asin']; $p = get_transient("sab_{$land}_" . $asin); $p = is_array($p) ? $p : null;
        if (self::hat_bild($p)) { return false; }
        if (!self::braucht_bild($asin)) { return false; }   // steht nur als Textlink im Artikel: kein Bild nötig
        if (self::getauscht($asin) !== $asin) { return false; }   // inzwischen durch ein anderes Produkt ersetzt (Austausch-Regel): die Meldung gilt dem neuen
        $pc = (int) ($e['post'] ?? 0); if ($pc > 0 && function_exists('get_post_field') && strpos((string) get_post_field('post_content', $pc), $asin) === false) { return false; }   // steht gar nicht mehr im Artikel (schon getauscht oder gelöscht)
        $bf = self::bild_pfad($land, $asin, 0); if (is_file($bf) && time() - (int) filemtime($bf) <= self::BILD_MAX) { return false; }   // Bild liegt in der Mediathek: kein Fehler
        if ($p === null) {
            $v = "sab_bf_{$land}_" . $asin;
            if ($budget > 0 && !get_transient($v)) { $budget--; set_transient($v, 1, 5 * MINUTE_IN_SECONDS); $p = self::produkt($asin, $land, false, true); if (self::hat_bild($p)) { return false; } }
            if ($p === null) { return null; }   // keine Daten (Zwischenspeicher leer, Abruf nicht möglich oder Budget aufgebraucht): unbekannt ist kein Fehler, nie nur deshalb melden
        }
        return true;
    }

    

    

    

    

    

    /** Aus dem frischen Amazon-Stand: Produkte, die Amazon nicht kennt oder ohne Bild, soweit sie in Artikeln stehen, kommen sofort in die Warnliste (auch ohne Besucheraufruf). */
    public static function bildfehler_aus_stand(array $items, array $ungueltig = []): void {
        $asins = array_values(array_filter(self::alle_asins(), fn($a) => (!isset($items[$a]) && in_array((string) $a, $ungueltig, true)) || (isset($items[$a]) && empty($items[$a]['bilder']) && empty($items[$a]['veraltet']))));   // nur eindeutig Abgelehnte oder Produkte ohne Bild; ein gescheiterter Abruf zählt nie
        if (!$asins) { return; }
        $fund = self::fundstellen($asins); $l = (array) get_option('sab_bildfehler', []); $neu = false;
        foreach ($asins as $a) {
            foreach (array_keys($fund[$a] ?? []) as $pid) {
                $k = $a . '|' . (int) $pid;
                if (!isset($l[$k]) && count($l) < 300) { $l[$k] = ['asin' => $a, 'post' => (int) $pid, 'ts' => time(), 'art' => 'Prüfung']; $neu = true; }
            }
        }
        if ($neu) { update_option('sab_bildfehler', $l, false); }
    }

    

    

    

    /** Merkt sich ein fehlendes Produktbild (ASIN, Artikel) für die Warnliste; Besucher sehen nichts, angemeldete Redakteure einen roten Hinweis. */
    public static function bild_fehlt(string $asin, string $art = 'Bild'): string {
        $pid = function_exists('get_the_ID') ? (int) get_the_ID() : 0;
        $l = (array) get_option('sab_bildfehler', []); $k = $asin . '|' . $pid;
        if ($pid > 0 && !isset($l[$k]) && count($l) < 300) { $l[$k] = ['asin' => $asin, 'post' => $pid, 'ts' => time(), 'art' => $art]; update_option('sab_bildfehler', $l, false); }
        if (function_exists('current_user_can') && current_user_can('edit_posts')) {
            return '<span data-sab-asin="' . esc_attr($asin) . '" style="display:inline-block;padding:6px 10px;background:#fcf0f1;border:2px solid #d63638;color:#8a1f1f;font:600 13px sans-serif">Produktbild fehlt: ' . esc_html($asin) . ' (nur für Redakteure sichtbar)</span>';
        }
        return '<span class="sab-weg" style="display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;width:100%;max-width:240px;min-height:120px;padding:10px;text-align:center;background:#f3f4f4;border:1px dashed #b6babd;border-radius:6px;color:#555;font:600 13px/1.3 sans-serif">Momentan nicht verfügbar</span>';
    }

    public static function brauchbar(?array $p): bool {
        return $p && empty($p['weg']) && !empty($p['verfuegbar']) && !empty($p['link']) && !empty($p['bild']);
    }

    // ---------- Ausfälle und Ersatz ----------

    public static function ausfall_setzen(string $asin, string $land, ?array $p, string $ersatz = '', string $seite = ''): void {
        $liste = get_option('sab_ausfall', []);
        $alt = $liste[$asin] ?? [];
        $liste[$asin] = [
            'land'   => $land,
            'name'   => (self::produkte()[$asin] ?? '') ?: ($p['titel'] ?? ($alt['name'] ?? '')),
            'seit'   => $alt['seit'] ?? time(),
            'ersatz' => $ersatz ?: ($alt['ersatz'] ?? ''),
            'seite'  => $seite ?: ($alt['seite'] ?? ''),
            'grund'  => !empty($p['weg']) ? 'Amazon kennt das Produkt nicht mehr' : (empty($p['verfuegbar']) ? 'nicht lieferbar' : 'kein Bild'),
        ];
        update_option('sab_ausfall', $liste, false);
    }

    public static function ausfall_loeschen(string $asin): void {
        $liste = get_option('sab_ausfall', []);
        if (isset($liste[$asin])) { unset($liste[$asin]); update_option('sab_ausfall', $liste, false); }
    }

    /** Alle Produkte, die der tägliche Lauf und „Jetzt alle prüfen“ einzeln bei Amazon abfragen. */
    public static function pruef_liste(): array {
        $alle = array_keys(self::produkte());
        foreach (self::slots() as $liste) { $alle = array_merge($alle, $liste); }
        foreach (self::tests() as $liste) { $alle = array_merge($alle, $liste); }
        $alle = array_merge($alle, array_values(self::tausch_regeln()));
        $alle = array_merge($alle, self::alle_asins());   // auch alle Produkte, die in Artikeln stehen (feste Links, Platzhalter, AAWP), nicht nur die der Produktliste
        return array_values(array_unique(array_map('strval', $alle)));
    }

    /** Ein Produkt frisch holen und als Ausfall eintragen oder löschen; zählt im Lauf mit. */
    public static function pruef_eins(string $asin, array &$lauf): void {
        $p = self::produkt($asin, $lauf['land'], true);
        if (!$p) { $lauf['unerreichbar']++; return; } // Amazon nicht erreichbar: nichts ändern
        if (self::brauchbar($p)) { self::ausfall_loeschen($asin); $lauf['ok']++; return; }
        self::ausfall_setzen($asin, $lauf['land'], $p);
        $lauf['schlecht']++;
        if (!isset($lauf['vorher'][$asin])) { $lauf['neu'][] = (self::produkte()[$asin] ?? '') ?: ($p['titel'] ?? '') ?: $asin; }
    }

    public static function pruef_neuer_lauf(): array {
        return ['id' => time(), 'land' => self::land(''), 'liste' => self::pruef_liste(), 'pos' => 0, 'neu' => [], 'unerreichbar' => 0, 'ok' => 0, 'schlecht' => 0,
                'vorher' => (array) get_option('sab_ausfall', []), 'phase' => 'produkte', 'fertig' => false];
    }

    /** Mails nach dem Lauf: neue Ausfälle, Schnittstelle tot, Wochenbericht. */
    public static function pruef_abschluss(array $lauf): void {
        $gesamt = count($lauf['liste']);
        if ($lauf['neu']) { self::alarm('ausfall', 'Neue Produkte nicht mehr verfügbar', "Seit dem letzten Lauf ausgefallen:\n  " . implode("\n  ", $lauf['neu']) . "\n\nDas Plugin setzt, wo eine Ersatzliste hinterlegt ist, automatisch den nächsten Ersatz ein.\nÜbersicht: Seitenleiste > " . self::NAME . " > Ausfälle und Wartung"); }
        $offen = (array) get_option('sab_ausfall', []);
        if ($offen && !$lauf['neu']) {
            $zl = [];
            foreach ($offen as $a => $x) { $zl[] = (string) (($x['name'] ?? '') ?: $a) . ' (' . $a . '): ' . (string) ($x['grund'] ?? ''); }
            self::alarm('ausfall_offen', 'Ausfälle sind noch offen', "Noch offen:\n  " . implode("\n  ", $zl) . "\n\nWas tun: Seitenleiste > Plugin > Austausch bzw. Ausfälle und Wartung.", 3 * DAY_IN_SECONDS);
        }
        if ($gesamt > 0 && $lauf['unerreichbar'] === $gesamt) { self::alarm('api', 'Amazon-Schnittstelle antwortet nicht', "Beim täglichen Lauf konnte kein einziges Produkt von Amazon abgerufen werden.\nMögliche Ursachen: Zugangsdaten (Credentials) abgelaufen, Amazon-Konto gesperrt oder Amazon vorübergehend nicht erreichbar.\nDie Seiten zeigen weiter die zwischengespeicherten Daten, solange sie vorhanden sind.\nPrüfen: Seitenleiste > " . self::NAME . " > Übersicht."); }
        try { self::laender_pruefen(30); } catch (\Throwable $e) { /* optional, darf den Lauf nie stören */ }
        self::auto_tausch();
        self::wochenmail();
    }

    /** Täglicher Lauf: alle bekannten Produkte frisch holen, Ausfälle eintragen oder löschen. */
    /** Löscht Messdaten, die älter sind als die Aufbewahrungszeit (Einstellung sab_aufbewahrung_tage, Standard 0 = nie löschen). */
    public static function messdaten_aufraeumen(): void {
        global $wpdb;
        $tage = (int) apply_filters('sab_aufbewahrung_tage', (int) get_option('sab_aufbewahrung_tage', 0));
        if (!isset($wpdb) || $tage < 1) { return; }
        $grenze = gmdate('Y-m-d', time() - $tage * DAY_IN_SECONDS);
        $wpdb->query($wpdb->prepare('DELETE FROM ' . self::klicktabelle() . ' WHERE ts < %s', $grenze . ' 00:00:00'));
        foreach ([self::ab_tabelle(), self::seiten_tabelle(), self::heattabelle()] as $tab) { $wpdb->query($wpdb->prepare("DELETE FROM $tab WHERE tag < %s", $grenze)); }
    }

    /** Pfad aus einer Messung: nur der Pfadteil, nur übliche URL-Zeichen, höchstens 190 Zeichen; sonst leer (verhindert Zufallspfade als Datenmüll). */
    public static function pfad_sauber(string $url): string {
        $p = (string) wp_parse_url($url, PHP_URL_PATH);
        return preg_match('#^/[A-Za-z0-9/_.,~%+@:-]*$#', $p) ? substr($p, 0, 190) : '';
    }

    /** Obergrenze für Messungen je Minute (für die ganze Seite, ohne IP): schützt die Datenbank vor Überflutung. */
    public static function messung_erlaubt(): bool {
        $max = (int) apply_filters('sab_messungen_je_minute', 600);
        if ($max < 1) { return true; }
        $k = 'sab_rate_' . gmdate('YmdHi'); $n = (int) get_transient($k);
        if ($n >= $max) { return false; }
        set_transient($k, $n + 1, 2 * MINUTE_IN_SECONDS);
        return true;
    }

    public static function pruefen(): void {
        self::alte_bilder_loeschen();
        self::messdaten_aufraeumen();
        $land = self::land('');
        self::uebersicht_holen($land);   // hält den täglichen Score-Verlauf fest
        try { self::lern_abruf(); } catch (\Throwable $e) { /* optional */ }
        try { self::alarm_berechnen(); } catch (\Throwable $e) { /* der Alarm darf die Prüfung nie stören */ }
        $lauf = self::pruef_neuer_lauf();
        foreach ($lauf['liste'] as $asin) { self::pruef_eins($asin, $lauf); }
        self::pruef_abschluss($lauf);
    }

    // ---------- „Jetzt alle prüfen“ mit Fortschrittsbalken (Schritt für Schritt per AJAX, jeder Schritt höchstens etwa 15 Sekunden) ----------

    

    

    

    

    

    

    

    /** Sofortmeldung per Mail (an dieselbe Adresse wie der Wochenbericht), je Art höchstens einmal in 20 Stunden. */
    public static function alarm(string $art, string $betreff, string $text, int $sperre = 20 * HOUR_IN_SECONDS): void {
        $an = trim((string) get_option('sab_mail_an', ''));
        if ($an === '') { $an = trim((string) get_option('admin_email', '')); }
        if ($an === '') { return; }
        $z = (array) get_option('sab_alarm_zuletzt', []);
        if (time() - (int) ($z[$art] ?? 0) < $sperre) { return; }
        $ok = (bool) wp_mail($an, self::NAME . ': ' . $betreff, $text);
        update_option('sab_alarm_letzte', ['art' => $art, 'ok' => $ok ? 1 : 0, 'ts' => time(), 'an' => $an], false);
        if ($ok) { $z[$art] = time(); update_option('sab_alarm_zuletzt', $z, false); }
    }

    /** Wöchentliche Mail (Adresse unter Einstellungen): gute Nachrichten zuerst (Klicks, Vergleich zur Vorwoche, Top-Produkte und -Artikel), dann Ausfälle mit Sprung zur Stelle, Schnellzugriffe. Läuft im täglichen Lauf, nie beim Seitenaufruf. */
    public static function wochenmail(): void {
        $an = trim((string) get_option('sab_mail_an', ''));
        if ($an === '' || time() - (int) get_option('sab_mail_zuletzt', 0) < 7 * DAY_IN_SECONDS - HOUR_IN_SECONDS) { return; }
        global $wpdb;
        $k = []; $vor = 0; $seiten = [];
        if (isset($wpdb)) {
            $t = self::klicktabelle();
            $k = (array) $wpdb->get_results($wpdb->prepare("SELECT asin, COUNT(*) n FROM $t WHERE ts >= %s AND asin <> 'STARTSEITE' GROUP BY asin ORDER BY n DESC", gmdate('Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS)), ARRAY_A);
            $vor = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE ts >= %s AND ts < %s AND asin <> 'STARTSEITE'", gmdate('Y-m-d H:i:s', time() - 14 * DAY_IN_SECONDS), gmdate('Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS)));
            $seiten = (array) $wpdb->get_results($wpdb->prepare("SELECT pfad, COUNT(*) n FROM $t WHERE ts >= %s AND asin <> 'STARTSEITE' AND pfad <> '' GROUP BY pfad ORDER BY n DESC LIMIT 3", gmdate('Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS)), ARRAY_A);
        }
        $st = get_option('sab_uebersicht_stand_' . self::land(''));
        $items = is_array($st) ? (array) ($st['items'] ?? []) : [];
        $x = ['mail_stand' => (array) get_option('sab_mail_stand', [])];
        if (isset($wpdb)) {
            $t = self::klicktabelle(); $tp = self::seiten_tabelle(); $v7 = gmdate('Y-m-d', time() - 7 * DAY_IN_SECONDS); $z7 = gmdate('Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS);
            $x['aufrufe'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(n),0) FROM $tp WHERE tag >= %s", $v7));
            $x['aufrufe_vor'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(n),0) FROM $tp WHERE tag >= %s AND tag < %s", gmdate('Y-m-d', time() - 14 * DAY_IN_SECONDS), $v7));
            $x['seitenrate'] = (array) $wpdb->get_results($wpdb->prepare("SELECT a.pfad, a.c, s.v FROM (SELECT pfad, COUNT(*) c FROM $t WHERE ts >= %s AND asin <> 'STARTSEITE' AND pfad <> '' GROUP BY pfad) a JOIN (SELECT pfad, SUM(n) v FROM $tp WHERE tag >= %s GROUP BY pfad) s ON s.pfad = a.pfad WHERE s.v >= 20 ORDER BY a.c / s.v DESC LIMIT 3", $z7, $v7), ARRAY_A);
            $x['herkunft'] = (array) $wpdb->get_results($wpdb->prepare("SELECT herkunft, COUNT(*) n FROM $t WHERE ts >= %s AND asin <> 'STARTSEITE' AND herkunft <> '' GROUP BY herkunft ORDER BY n DESC LIMIT 4", $z7), ARRAY_A);
            $x['bild'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE ts >= %s AND asin <> 'STARTSEITE' AND typ = 'bild'", $z7));
        }
        $d = self::wochenmail_daten($k, $vor, $seiten, (array) get_option('sab_ausfall', []), $items, $x);
        $text = self::wochenmail_text_aus($d);
        $html = self::wochenmail_html($d);
        $alt = function ($m) use ($text) { $m->AltBody = $text; };
        add_action('phpmailer_init', $alt);
        $ok = wp_mail($an, self::NAME . ': Wochenbericht' . ($d['ausfaelle'] ? ' (' . count($d['ausfaelle']) . ' zu prüfen)' : ''), $html, ['Content-Type: text/html; charset=UTF-8']);
        remove_action('phpmailer_init', $alt);
        if ($ok) { update_option('sab_mail_zuletzt', time(), false); update_option('sab_mail_stand', ['ts' => time(), 'klicks' => $d['summe'], 'aufrufe' => (int) ($x['aufrufe'] ?? 0)], false); }
    }

    /** Baut aus den Rohzahlen alles, was die Mail braucht (Namen, Links); eine Stelle für Text und HTML.
     *  Handlungsliste: ausgefallene Produkte und Produkte ohne Bild, die in Artikeln stehen (Testprodukte ohne Fundstelle fallen weg).
     *  Nur wenn das weniger als 2 sind, kommen bis zu 3 Produkte mit sehr schlechtem Score (unter 40) dazu. */
    public static function wochenmail_daten(array $klicks, int $vorwoche, array $seiten, array $ausfall, array $items = [], array $extra = []): array {
        $namen = self::produkte();
        $summe = array_sum(array_map(fn($r) => (int) $r['n'], $klicks));
        $top = [];
        foreach (array_slice($klicks, 0, 5) as $r) { $top[] = ['n' => (int) $r['n'], 'name' => (($namen[$r['asin']] ?? '') ?: (string) $r['asin'])]; }
        $arts = [];
        foreach (array_slice($seiten, 0, 3) as $r) {
            $pfad = (string) ($r['pfad'] ?? ''); $pid = function_exists('url_to_postid') ? (int) url_to_postid(home_url($pfad)) : 0;
            $arts[] = ['n' => (int) $r['n'], 'titel' => $pid && function_exists('get_the_title') ? (string) get_the_title($pid) : $pfad, 'url' => home_url($pfad)];
        }
        $kand = [];   // asin => [grund, name, ersatz, art]
        foreach ($ausfall as $asin => $x) { $kand[(string) $asin] = ['ausgefallen', (($x['name'] ?? '') ?: (string) $asin), (string) ($x['ersatz'] ?? '')]; }
        $score = [];
        foreach ($items as $asin => $it) {
            $asin = (string) $asin; if (isset($kand[$asin]) || !is_array($it)) { continue; }
            if (empty($it['bilder'])) { $kand[$asin] = ['ohne Bild', (($namen[$asin] ?? '') ?: (string) ($it['titel'] ?? $asin)), '']; continue; }
            $sc = (int) self::score($it)[0]; if ($sc < 40) { $score[$asin] = $sc; }
        }
        asort($score);
        $fs = $kand || $score ? self::fundstellen(array_merge(array_map('strval', array_keys($kand)), array_map('strval', array_keys($score)))) : [];
        $stellen = function (string $asin) use ($fs): array {
            $st = [];
            foreach (array_slice((array) ($fs[$asin] ?? []), 0, 3, true) as $pid => $f) {
                $st[] = ['titel' => (string) ($f['titel'] ?: ('Beitrag ' . $pid)), 'url' => add_query_arg('sab_zeige', $asin, (string) get_permalink((int) $pid)), 'editor' => admin_url('post.php?post=' . (int) $pid . '&action=edit&sab_zeige=' . rawurlencode($asin))];
            }
            return $st;
        };
        $host = self::LAENDER[self::land('')][0] ?? 'www.amazon.es';
        $aus = [];
        foreach ($kand as $asin => [$grund, $name, $ersatz]) {
            $st = $stellen((string) $asin); if (!$st) { continue; }   // steht in keinem Artikel (z. B. Testprodukt): nicht melden
            $aus[] = ['asin' => (string) $asin, 'name' => $name, 'grund' => $grund, 'ersatz' => $ersatz, 'amazon' => 'https://' . $host . '/dp/' . $asin, 'stellen' => $st];
        }
        if (count($aus) < 2) {
            foreach ($score as $asin => $sc) {
                $st = $stellen((string) $asin); if (!$st) { continue; }
                $aus[] = ['asin' => (string) $asin, 'name' => (($namen[$asin] ?? '') ?: (string) ($items[$asin]['titel'] ?? $asin)), 'grund' => 'sehr schlechter Score (' . $sc . ')', 'ersatz' => '', 'amazon' => 'https://' . $host . '/dp/' . $asin, 'stellen' => $st, 'schwach' => true];
                if (count(array_filter($aus, fn($z) => !empty($z['schwach']))) >= 3) { break; }
            }
        }
        $trotz = (array) get_option('sab_trotz', []);
        foreach ($aus as $i => $a) {   // dieselben Ersatzvorschläge wie im Austausch-Fenster im Frontend (austausch_kandidaten), die ersten drei lieferbaren
            if (!empty($a['schwach']) || $i >= 5) { continue; }
            $kd = self::austausch_kandidaten($a['asin'], $a['name'], ['items' => $items], $trotz, [$a['asin'] => (array) ($fs[$a['asin']] ?? [])], 6);
            $er = [];
            foreach ((array) ($kd['liste'] ?? []) as $c) {
                if (empty($c['ok']) || count($er) >= 3) { continue; }
                $cx = (array) ($c['x'] ?? []);
                $er[] = ['asin' => (string) $c['asin'], 'name' => ($namen[$c['asin']] ?? '') ?: self::kurzname_aus_titel((string) ($cx['titel'] ?? '')), 'preis' => (string) ($cx['preis'] ?? ''), 'score' => $c['score'], 'amazon' => 'https://' . $host . '/dp/' . $c['asin']];
            }
            $aus[$i]['ersatz_liste'] = $er;
        }
        $mv = (array) ($extra['mail_stand'] ?? []); $auf = (int) ($extra['aufrufe'] ?? 0);
        $rate = $auf > 0 ? $summe / $auf : null; $rate_vor = (int) ($extra['aufrufe_vor'] ?? 0) > 0 && $vorwoche > 0 ? $vorwoche / (int) $extra['aufrufe_vor'] : null;
        $stat = ['aufrufe' => $auf, 'rate' => $rate, 'rate_vor' => $rate_vor, 'seit_mail' => !empty($mv['klicks']) ? (int) $mv['klicks'] : null, 'seitenrate' => [], 'herkunft' => [], 'bild_anteil' => $summe > 0 && isset($extra['bild']) ? (int) round((int) $extra['bild'] / $summe * 100) : null];
        foreach (array_slice((array) ($extra['seitenrate'] ?? []), 0, 3) as $r) {
            $pfad = (string) ($r['pfad'] ?? ''); $pid = function_exists('url_to_postid') ? (int) url_to_postid(home_url($pfad)) : 0;
            $stat['seitenrate'][] = ['titel' => $pid && function_exists('get_the_title') ? (string) get_the_title($pid) : $pfad, 'url' => home_url($pfad), 'rate' => (int) $r['v'] > 0 ? (int) $r['c'] / (int) $r['v'] : 0, 'c' => (int) $r['c'], 'v' => (int) $r['v']];
        }
        foreach (array_slice((array) ($extra['herkunft'] ?? []), 0, 4) as $r) { $stat['herkunft'][] = [strtoupper((string) $r['herkunft']), (int) $r['n']]; }
        $lk = [];
        foreach (['austausch' => 'Austausch', 'statistik' => 'Statistik', 'uebersicht' => 'Übersicht', 'problem' => 'Ausfälle und Wartung', 'umbau' => 'Umbau'] as $k => $n) {
            $lk[] = [$n, admin_url('admin.php?page=' . ($k === 'uebersicht' ? 'sab' : 'sab-' . $k))];
        }
        return ['summe' => $summe, 'vorwoche' => $vorwoche, 'top' => $top, 'artikel' => $arts, 'ausfaelle' => $aus, 'stat' => $stat, 'links' => $lk];
    }

    public static function wochenmail_trend(array $d): string {
        if ($d['vorwoche'] <= 0) { return ''; }
        $diff = $d['summe'] - $d['vorwoche']; $pz = (int) round(abs($diff) / $d['vorwoche'] * 100);
        return $diff > 0 ? ' (+' . $pz . ' % zur Vorwoche, schön!)' : ($diff < 0 ? ' (-' . $pz . ' % zur Vorwoche)' : ' (wie in der Vorwoche)');
    }

    /** Zeilen mit Klickrate, Vergleich zur letzten Mail, besten Seiten und Herkunft (für Text und HTML). @return string[] */
    public static function wochenmail_statzeilen(array $d): array {
        $st = (array) ($d['stat'] ?? []); $z = []; $pz = fn(float $x): string => str_replace('.', ',', (string) round($x * 100, 1)) . ' %';
        if (!empty($st['aufrufe'])) {
            $z[] = 'Seitenweite Klickrate: ' . ($st['rate'] !== null ? $pz((float) $st['rate']) : '–') . ' (' . $d['summe'] . ' Klicks bei ' . $st['aufrufe'] . ' Seitenaufrufen mit Produkten)' . ($st['rate_vor'] !== null ? ', Vorwoche ' . $pz((float) $st['rate_vor']) : '');
        }
        if (!empty($st['seit_mail'])) { $diff = $d['summe'] - (int) $st['seit_mail']; $z[] = 'Seit der letzten Mail: ' . ($diff >= 0 ? '+' : '') . $diff . ' Klicks (damals ' . (int) $st['seit_mail'] . ', jetzt ' . $d['summe'] . ')'; }
        if (($st['bild_anteil'] ?? null) !== null) { $z[] = 'Anteil Klicks auf Bild oder Titel: ' . (int) $st['bild_anteil'] . ' %, auf Knopf oder Textlink: ' . (100 - (int) $st['bild_anteil']) . ' %'; }
        if (!empty($st['herkunft'])) { $z[] = 'Klicks nach Herkunftsland: ' . implode(', ', array_map(fn($r) => $r[0] . ' ' . $r[1], $st['herkunft'])); }
        return $z;
    }

    public static function wochenmail_text_aus(array $d): string {
        $z = [self::NAME . ': die letzten 7 Tage', ''];
        if ($d['ausfaelle']) { $z[] = 'ACHTUNG: ' . count($d['ausfaelle']) . ' Produkt(e) zu prüfen und zu tauschen. Direktlinks unten.'; $z[] = ''; }
        $z[] = 'Klicks auf Amazon-Links: ' . $d['summe'] . self::wochenmail_trend($d);
        foreach (self::wochenmail_statzeilen($d) as $l) { $z[] = $l; }
        foreach ($d['top'] as $r) { $z[] = '  ' . $r['n'] . ' x ' . $r['name']; }
        if (!empty($d['stat']['seitenrate'])) { $z[] = ''; $z[] = 'Seiten mit der höchsten Klickrate:'; foreach ($d['stat']['seitenrate'] as $r) { $z[] = '  ' . round($r['rate'] * 100, 1) . ' % (' . $r['c'] . ' Klicks bei ' . $r['v'] . ' Aufrufen): ' . $r['titel'] . ' ' . $r['url']; } }
        if ($d['artikel']) { $z[] = ''; $z[] = 'Meistgeklickte Artikel:'; foreach ($d['artikel'] as $r) { $z[] = '  ' . $r['n'] . ' Klicks: ' . $r['titel'] . ' ' . $r['url']; } }
        $z[] = '';
        if ($d['ausfaelle']) {
            $z[] = 'Zu prüfen (ausgefallen, ohne Bild oder sehr schlechter Score):';
            foreach ($d['ausfaelle'] as $a) {
                $z[] = '  ' . $a['name'] . ' (' . $a['asin'] . ', ' . $a['grund'] . ')' . ($a['ersatz'] !== '' ? ', Ersatz vorgesehen: ' . $a['ersatz'] : '') . ' – bei Amazon: ' . $a['amazon'];
                foreach ($a['stellen'] as $s) { $z[] = '    ' . $s['titel'] . ': tauschen ' . $s['url'] . ' | Editor ' . $s['editor']; }
                foreach ((array) ($a['ersatz_liste'] ?? []) as $e) { $z[] = '    Ersatz: ' . $e['name'] . ($e['preis'] !== '' ? ' (' . $e['preis'] . ')' : '') . ' – ' . $e['amazon']; }
            }
        } else { $z[] = 'Keine ausgefallenen Produkte.'; }
        $z[] = ''; $z[] = 'Schnellzugriff:';
        foreach ($d['links'] as [$n, $u]) { $z[] = '  ' . $n . ': ' . $u; }
        return implode("\n", $z);
    }

    public static function wochenmail_html(array $d): string {
        $e = fn($x) => esc_html((string) $x); $u = fn($x) => esc_url((string) $x);
        $h = '<div style="font-family:Arial,sans-serif;max-width:640px;font-size:15px;line-height:1.5;color:#222"><h2 style="margin:0 0 8px">' . $e(self::NAME) . ': die letzten 7 Tage</h2>';
        if ($d['ausfaelle']) { $h .= '<p style="background:#fde8e8;border-left:4px solid #c00;padding:8px 12px"><strong>' . count($d['ausfaelle']) . ' Produkt(e) zu prüfen und zu tauschen.</strong> Die Links unten springen direkt zur Stelle.</p>'; }
        $h .= '<p style="background:#e8f6ec;border-left:4px solid #2a8a4a;padding:8px 12px"><strong>' . (int) $d['summe'] . ' Klicks</strong> auf Amazon-Links' . $e(self::wochenmail_trend($d)) . '</p>';
        $sz = self::wochenmail_statzeilen($d);
        if ($sz) { $h .= '<ul style="margin:0 0 12px 20px">'; foreach ($sz as $l) { $h .= '<li>' . $e($l) . '</li>'; } $h .= '</ul>'; }
        if (!empty($d['stat']['seitenrate'])) { $h .= '<p><strong>Seiten mit der höchsten Klickrate</strong></p><ol style="margin:0 0 12px 20px">'; foreach ($d['stat']['seitenrate'] as $r) { $h .= '<li>' . $e(str_replace('.', ',', (string) round($r['rate'] * 100, 1))) . ' % (' . (int) $r['c'] . ' Klicks bei ' . (int) $r['v'] . ' Aufrufen): <a href="' . $u($r['url']) . '">' . $e($r['titel']) . '</a></li>'; } $h .= '</ol>'; }
        if ($d['top']) { $h .= '<p><strong>Meistgeklickte Produkte</strong></p><ol style="margin:0 0 12px 20px">'; foreach ($d['top'] as $r) { $h .= '<li>' . (int) $r['n'] . ' × ' . $e($r['name']) . '</li>'; } $h .= '</ol>'; }
        if ($d['artikel']) { $h .= '<p><strong>Meistgeklickte Artikel</strong></p><ol style="margin:0 0 12px 20px">'; foreach ($d['artikel'] as $r) { $h .= '<li>' . (int) $r['n'] . ' Klicks: <a href="' . $u($r['url']) . '">' . $e($r['titel']) . '</a></li>'; } $h .= '</ol>'; }
        if ($d['ausfaelle']) {
            $h .= '<p><strong>Zu prüfen und zu tauschen</strong></p><ul style="margin:0 0 12px 20px">';
            foreach ($d['ausfaelle'] as $a) {
                $h .= '<li><strong>' . $e($a['name']) . '</strong> <small>(' . $e($a['grund']) . ')</small> · <a href="' . $u($a['amazon']) . '">bei Amazon ansehen</a>' . ($a['ersatz'] !== '' ? ', Ersatz vorgesehen: ' . $e($a['ersatz']) : '');
                foreach ($a['stellen'] as $s) { $h .= '<br>' . $e($s['titel']) . ': <a href="' . $u($s['url']) . '"><strong>direkt tauschen</strong></a> · <a href="' . $u($s['editor']) . '">Editor</a>'; }
                foreach ((array) ($a['ersatz_liste'] ?? []) as $er) { $h .= '<br><span style="color:#555">Ersatz:</span> ' . $e($er['name']) . ($er['preis'] !== '' ? ' <small>(' . $e($er['preis']) . ')</small>' : '') . ' · <a href="' . $u($er['amazon']) . '">bei Amazon ansehen</a>'; }
                $h .= '</li>';
            }
            $h .= '</ul>';
        } else { $h .= '<p>Keine ausgefallenen Produkte.</p>'; }
        $h .= '<p style="margin-top:16px">'; foreach ($d['links'] as [$n, $l]) { $h .= '<a href="' . $u($l) . '" style="display:inline-block;margin:0 6px 6px 0;padding:8px 14px;background:#1d6fb8;color:#fff;text-decoration:none;border-radius:4px">' . $e($n) . '</a>'; }
        return $h . '</p><p style="color:#777;font-size:12px">Die Links öffnen die Seiten nur, wenn du eingeloggt bist.</p></div>';
    }

    

    /** Bilder auf dem Server, die älter als 2 Tage sind, werden gelöscht (nichts bleibt dauerhaft gespeichert). */
    public static function alte_bilder_loeschen(): void {
        $up = wp_upload_dir();
        foreach ((array) glob($up['basedir'] . '/sab/*.jpg') as $f) {
            if (time() - filemtime($f) > 2 * DAY_IN_SECONDS) { @unlink($f); }
        }
    }

    /** Erstes brauchbares Produkt der Liste; ausgefallene davor werden gemeldet. */
    public static function waehlen(array $asins, string $land): ?array {
        $ausgefallen = [];
        foreach ($asins as $asin) {
            $p = self::produkt($asin, $land);
            if (self::brauchbar($p)) {
                $seite = function_exists('get_permalink') ? (string) get_permalink() : '';
                foreach ($ausgefallen as [$a, $ap]) { self::ausfall_setzen($a, $land, $ap, $asin, $seite); }
                return ['asin' => $asin, 'p' => $p, 'ersatz' => (bool) $ausgefallen];
            }
            if ($p) { $ausgefallen[] = [$asin, $p]; } // nur melden, wenn Amazon geantwortet hat
        }
        foreach ($asins as $asin) {   // Notfall: nichts ist lieferbar, aber ein Produkt hat Bild und Link: lieber das zeigen als eine leere Stelle
            $p = self::produkt($asin, $land);
            if (self::hat_bild($p) && empty($p['weg'])) { return ['asin' => $asin, 'p' => $p, 'ersatz' => false]; }
        }
        return null;
    }

    // ---------- Bild vom eigenen Server ----------

    /** Lädt das Amazon-Bild höchstens 1x pro Tag und liefert die eigene Adresse zurück. */
    public static function bild_pfad(string $land, string $asin, int $idx): string {
        return wp_upload_dir()['basedir'] . '/sab/' . "{$land}-{$asin}" . ($idx > 0 ? "-{$idx}" : '') . '.jpg';
    }

    public static $sofort_bilder = 0;

    /** Liegt ein nicht zu altes Bild des Produkts (Hauptbild) auf dem eigenen Server? */
    public static function bild_frisch(string $land, string $asin): bool {
        $f = self::bild_pfad($land, $asin, 0);
        return is_file($f) && time() - filemtime($f) <= self::BILD_MAX;
    }

    

    public static function bild_url(array $p, string $asin, string $land, int $idx = 0, bool $laden = false): string {
        $quelle = $idx > 0 ? ($p['bilder'][$idx] ?? '') : ($p['bild'] ?? '');
        if (!$quelle) { return ''; }
        $up   = wp_upload_dir();
        $dir  = $up['basedir'] . '/sab';
        $name = "{$land}-{$asin}" . ($idx > 0 ? "-{$idx}" : '') . '.jpg';
        $file = "$dir/$name";
        $alter = file_exists($file) ? time() - filemtime($file) : PHP_INT_MAX;

if ($alter > self::TTL && !$laden && !defined('SAB_SYNC') && self::$sofort_bilder < 2) { $laden = true; self::$sofort_bilder++; }   // noch nie geladen oder abgelaufen: jetzt sofort holen statt „Bild fehlt“, höchstens 2 je Seitenaufruf; schlägt das fehl, bleibt das alte Bild bis BILD_MAX
        if ($alter > self::TTL && !$laden && !defined('SAB_SYNC')) { self::im_hintergrund('sab_bild_holen', [$land, $asin, $idx]); }
        if ($alter > self::TTL && ($laden || defined('SAB_SYNC'))) {
            wp_mkdir_p($dir);
            $r = wp_remote_get($quelle, ['timeout' => $alter === PHP_INT_MAX ? 6 : 10]);
            $ok = !is_wp_error($r) && wp_remote_retrieve_response_code($r) === 200
               && strpos((string) wp_remote_retrieve_header($r, 'content-type'), 'image/') === 0;
            $body = $ok ? (string) wp_remote_retrieve_body($r) : '';
            if ($ok && strlen($body) > 100 && strlen($body) <= 3 * MB_IN_BYTES && @getimagesizefromstring($body) !== false) {   // nur echte Bilder bis 3 MB speichern
                file_put_contents($file, $body, LOCK_EX);
                $alter = 0;
            }
        }
        if ($alter > self::BILD_MAX) { return ''; } // zu alt (oder nie geladen): lieber kein Bild
        return $up['baseurl'] . '/sab/' . $name;
    }

    // ---------- Ausgabe ----------

    /** Gemeinsames Handy-CSS für alle Admin-Reiter: Tabellen werden zu gestapelten Karten, große Knöpfe, kein seitliches Scrollen. */
    const ADMIN_MOBIL_CSS = '@media(max-width:782px){.sab-admin{overflow-x:hidden}.sab-admin table,.sab-admin thead,.sab-admin tbody,.sab-admin tr,.sab-admin td,.sab-admin th{display:block;width:auto!important;max-width:100%!important;min-width:0!important;box-sizing:border-box}.sab-admin thead{display:none}.sab-admin tr{border:1px solid #c3c4c7;border-radius:8px;margin:0 0 10px;padding:6px 10px;background:#fff}.sab-admin td{border:0!important;padding:4px 0!important;overflow-wrap:anywhere}.sab-admin td[data-l]::before{content:attr(data-l);display:block;font-size:11px;font-weight:600;color:#666}.sab-admin .nav-tab-wrapper{display:flex;flex-wrap:wrap;gap:4px}.sab-admin .nav-tab{flex:1 1 auto;text-align:center;margin:0;padding:10px 8px}.sab-admin .button,.sab-admin .button-primary{min-height:44px;line-height:42px;padding:0 16px;white-space:normal}.sab-admin .button-small{min-height:40px;line-height:38px}.sab-admin input[type=text],.sab-admin input[type=number],.sab-admin input[type=url],.sab-admin textarea,.sab-admin select{width:100%!important;max-width:100%!important;box-sizing:border-box;font-size:16px;min-height:40px}.sab-admin pre,.sab-admin code{white-space:pre-wrap;overflow-wrap:anywhere}.sab-admin img,.sab-admin svg{max-width:100%;height:auto}.sab-admin [style*="min-width"],.sab-admin [style*="max-width"]{min-width:0!important;max-width:100%!important}.sab-admin form,.sab-admin p,.sab-admin div{max-width:100%}.sab-admin div[style*="display:flex"]{flex-wrap:wrap}}';


    public static $genutzt = false;
    public static $links = 0;
    public static $hinweis_gezeigt = false;

    public static function a_attr(string $asin, string $slot = '', string $var = ''): string {
        self::$genutzt = true;
        self::$links++;
        if ($slot === '' && $var === '' && self::$ab_ctx) { $slot = self::$ab_ctx['slot']; $var = self::$ab_ctx['var']; }   // Karte gehört zu einem Viererblock-Test: Klick zählt für Paar A oder B
        // data-Attribute: die Mini-Statistik kann Klicks damit dem Produkt und der Ersatzliste zuordnen
        $gt = '';
        $nm = (string) (self::produkte()[$asin] ?? ''); if ($nm === '') { $pp = self::produkt($asin, self::land('')); $nm = (string) ($pp['titel'] ?? ''); }
        if ($nm !== '') { $tn = esc_attr(mb_substr(trim(preg_replace('/\s*\|\s*/u', ' ', $nm)), 0, 80)); $gt = ' data-sab-t="' . $tn . '" data-aawp-product-title="' . $tn . '"'; }   // Suchbegriff für die Länder-Umschaltung; das zweite Attribut kennt auch die ältere, fremde Umschaltung (sonst sucht sie nach „dp“)
        if (get_option('sab_geo') === '1') { $lmap = (array) get_option('sab_laender_map', []); $lm = (array) ($lmap[$asin] ?? []); $lz = []; $lst_ = (array) get_option('sab_laender_status', []); foreach ($lm as $l_ => $e_) { if (!empty($e_['asin']) && empty($lst_[$asin][$l_]['weg'])) { $lz[] = $l_ . ':' . $e_['asin']; } } if ($lz) { $gt .= ' data-sab-l="' . esc_attr(implode(',', $lz)) . '"'; } }   // freigegebene ASINs in den anderen Ländern
        if (array_key_exists($asin, self::heimat_liste()) || isset(((array) get_option('sab_asin_land', []))[$asin])) { $gt .= ' data-sab-fix="1"'; }   // Heimat-Store ist ein anderer: die Länder-Umschaltung lässt den Link in Ruhe
        return ' data-sab-asin="' . esc_attr($asin) . '"' . ($slot ? ' data-sab-slot="' . esc_attr($slot) . '"' : '') . ($var ? ' data-sab-var="' . esc_attr($var) . '"' : '') . $gt
             . ' target="_blank" rel="nofollow sponsored noopener"';
    }

    public static function bild_html(array $p, string $asin, string $land, string $alt, int $w, string $slot = '', string $cls = '', int $idx = 0, string $var = ''): string {
        $src = self::bild_url($p, $asin, $land, $idx);
        if (!$src) { return ''; }
        $f  = self::bild_pfad($land, $asin, $idx);
        $gs = function_exists('getimagesize') && file_exists($f) ? @getimagesize($f) : false;
        $img = '<img src="' . esc_url($src) . '" alt="' . esc_attr($alt) . '" loading="lazy" decoding="async"'
             . ($gs ? ' width="' . (int) $gs[0] . '" height="' . (int) $gs[1] . '"' : '')
             . ($w ? ' style="max-width:' . $w . 'px;height:auto"' : ' style="height:auto"') . '>';
        return '<a class="sab-bild' . ($cls ? ' ' . esc_attr($cls) : '') . '" href="' . esc_url($p['link']) . '"' . self::a_attr($asin, $slot, $var) . '>' . $img . '</a>';
    }

    public static function sc_produkt($a, $inhalt = ''): string {
        $a = shortcode_atts(['slot' => '', 'asin' => '', 'land' => '', 'breite' => '', 'text' => '', 'tag' => ''], $a);
        $slots = self::slots(); $tests = self::tests();
        $sn = $a['slot'];
        if ($a['asin'] !== '' && strlen(self::asin($a['asin'])) === 10) { $sn = 'asin-' . self::asin($a['asin']); $slots[$sn] = [self::asin($a['asin'])]; }  // [amz_produkt asin="..."] ohne Slot
        if (!isset($slots[$sn]) && !isset($tests[$sn])) { return (string) $inhalt; }  // Rückfall: bisheriger HTML-Code
        $land = self::land($a['land']);
        $liste = self::nach_marken(array_map([__CLASS__, 'getauscht'], $slots[$sn] ?? []));
        $var = ''; $erste = '';
        if (isset($tests[$sn])) {
            // A/B-Test: jeder Artikel bekommt fest eine Variante (ohne Cookie, ohne IP); die Ersatzliste steht dahinter
            $t = array_map([__CLASS__, 'getauscht'], $tests[$sn]);
            $pid = function_exists('get_the_ID') ? (int) get_the_ID() : 0;
            $i = (int) (abs(crc32($pid . '|' . $sn)) % count($t));
            $erste = $t[$i]; $var = chr(65 + $i);
            $liste = array_values(array_unique(array_merge([$erste], $t, $liste)));
        }
        $w = self::waehlen($liste, $land);
        if (!$w) { return (string) $inhalt !== '' ? (string) $inhalt : self::bild_fehlt((string) ($liste[0] ?? $sn), 'Karte'); }
        $asin = $w['asin']; $p = $w['p'];
        $p['link'] = self::lnk((string) $p['link'], (string) $a['tag']);
        if ($var && $asin !== $erste) { $var = ''; } // Variante ausgefallen: nicht als Variante zählen
        $name = (self::produkte()[$asin] ?? '') ?: $p['titel'];
        // Ein Produkt = ein Link: Bild, Name und Text stecken in EINEM <a>
        [$bi, $bv] = self::bildvariante($asin, $p);
        $slotattr = $sn;
        if ($var === '' && $bv !== '') { $var = $bv; $slotattr = 'bild-' . $asin; } // Bildtest zählt, wenn kein Produkttest läuft
        // A/B-Test "mit/ohne Preis" (Einstellungen): jeder Artikel bekommt fest eine Variante; A ohne, B mit Preis. Hat Vorrang vor dem Button-Test.
        $preis = '';
        $preistest = get_option('sab_preis_test') === '1' && !empty($p['preis']);
        if ($preistest) {
            $pi = abs(crc32((function_exists('get_the_ID') ? (int) get_the_ID() : 0) . '|preis')) % 2;
            if ($pi) { $preis = '<span class="sab-preis">' . esc_html($p['preis']) . '<small> ' . esc_html(self::PREIS_STAND[$land] ?? self::PREIS_STAND['de']) . ' ' . esc_html(wp_date('d.m.Y', (int) ($p['ts'] ?? time()))) . '</small></span>'; }
            if ($var === '') { $var = $pi ? 'B' : 'A'; $slotattr = 'preis-test'; }
        }
        if ($a['text'] === '') {
            $a['text'] = self::BUTTON_TEXT[$land] ?? self::BUTTON_TEXT['de'];
            // A/B-Test der Button-Texte (Einstellungen): jeder Artikel bekommt fest eine Variante; zählt nur, wenn kein anderer Test läuft
            $ta = trim((string) get_option('sab_btn_a', '')); $tb = trim((string) get_option('sab_btn_b', ''));
            if ($ta !== '' && $tb !== '' && !$preistest) {
                $pid = function_exists('get_the_ID') ? (int) get_the_ID() : 0;
                $bi2 = abs(crc32($pid . '|button')) % 2;
                $a['text'] = $bi2 ? $tb : $ta;
                if ($var === '') { $var = $bi2 ? 'B' : 'A'; $slotattr = 'button-test'; }
            }
        }
        $src = self::bild_url($p, $asin, $land, $bi) ?: ($bi ? self::bild_url($p, $asin, $land) : '');
        $img = $src ? '<img src="' . esc_url($src) . '" alt="' . esc_attr($name) . '" loading="lazy" decoding="async"'
             . ($a['breite'] ? ' style="max-width:' . (int) $a['breite'] . 'px;height:auto"' : ' style="height:auto"') . '>' : '';
        $fav = (((array) get_option('sab_marken', []))[$asin] ?? '') === 'fav';
        return '<div class="sab-produkt"><a class="sab-link" href="' . esc_url($p['link']) . '"' . self::a_attr($asin, $slotattr, $var) . '>'
             . ($fav ? '<span class="sab-fav">' . esc_html(self::FAV_TEXT[$land] ?? self::FAV_TEXT['de']) . '</span>' : '')
             . ($img ? '<span class="sab-bildbox">' . $img . '</span>' : '')
             . '<span class="sab-info"><span class="sab-name">' . esc_html($name) . '</span>' . $preis
             . '<span class="sab-text">' . esc_html($a['text']) . '</span></span></a></div>';
    }

    /** Pflichthinweis des Partnerprogramms, einmal pro Seite z. B. im Fuß: [amz_hinweis text="..."] */
    public static function sc_hinweis($a): string {
        $a = shortcode_atts(['text' => '', 'land' => ''], $a);
        self::$hinweis_gezeigt = true;
        if ($a['text'] === '') { $a['text'] = self::hinweis_text(self::land($a['land'])); }
        return '<p class="sab-hinweis"><small>' . esc_html($a['text']) . '</small></p>';
    }

    // ---------- Update-Prüfung mit wechselndem Abstand ----------

    /** Alter der letzten Neuerung (Sekunden) => Abstand der Prüfung (Sekunden); danach nur noch einmal am Tag. Viele Updates nacheinander: Minutentakt. */
    const UPD_STUFEN = [[1800, 60], [7200, 180], [21600, 600], [86400, 1800], [259200, 7200]];

    public static function update_intervall(): int {
        $st = (array) get_option('sab_upd_stat', []); $alter = time() - (int) ($st['neu'] ?? 0);
        foreach (self::UPD_STUFEN as [$bis, $abstand]) { if ($alter <= $bis) { return $abstand; } }
        return DAY_IN_SECONDS;
    }

    /** Merkt, wann zuletzt eine neue Version zu sehen war (bei GitHub oder frisch installiert): davon hängt der Prüfabstand ab. */
    public static function update_merken(string $json_version): void {
        $st = (array) get_option('sab_upd_stat', []); $neu = false;
        if ($json_version !== '' && ($st['json'] ?? '') !== $json_version) { $st['json'] = $json_version; $neu = true; }
        if (($st['inst'] ?? '') !== self::VERSION) { $st['inst'] = self::VERSION; $neu = true; }
        if ($neu) { $st['neu'] = time(); update_option('sab_upd_stat', $st, false); }
    }

    /** Fragt GitHub jetzt (oder wenn der Abstand um ist) nach einer neuen Version und trägt sie sofort bei WordPress ein. @return string neue Version oder leer */
    /** WordPress verschickt nach automatischen Plugin-Updates eine Mail. Standard: aus (Haken unter Einstellungen schaltet sie wieder ein). Gilt für die ganze Webseite. */
    public static function update_mail_filter($senden, $ergebnisse = []) {
        if (get_option('sab_update_mail') === '1') { return $senden; }
        foreach ((array) $ergebnisse as $liste) { foreach ((array) $liste as $e) { $r = is_object($e) ? ($e->result ?? null) : null; if ($r === false || (is_object($r) && function_exists('is_wp_error') && is_wp_error($r))) { return $senden; } } }   // Fehlermeldungen bleiben an
        return false;
    }

    public static function update_nachsehen(bool $jetzt = false): string {
        $st0 = (array) get_option('sab_upd_stat', []);
        if (($st0['inst'] ?? '') !== self::VERSION) { $jetzt = true; delete_option('sab_upd_naechste'); }   // Version hat sich geändert (Upload/FTP): gleich frisch prüfen
        if (!$jetzt && time() < (int) get_option('sab_upd_naechste', 0)) { return ''; }
        delete_transient('sab_update_json');
        $key = plugin_basename(__FILE__);
        $t = get_site_transient('update_plugins'); if (!is_object($t)) { $t = new stdClass(); }
        if (empty($t->checked) || !is_array($t->checked)) { $t->checked = []; }
        if (!isset($t->checked[$key])) { $t->checked[$key] = self::VERSION; }
        if (empty($t->last_checked)) { $t->last_checked = time(); }
        foreach (['response', 'no_update'] as $f) { if (!isset($t->$f) || !is_array($t->$f)) { $t->$f = []; } }
        unset($t->response[$key], $t->no_update[$key]);
        $t = self::update_pruefen($t);
        set_site_transient('update_plugins', $t);   // WordPress zeigt es sofort an
        update_option('sab_upd_naechste', time() + self::update_intervall(), false);
        return isset($t->response[$key]) ? (string) $t->response[$key]->new_version : '';
    }

    

    /** Hintergrundlauf: nachsehen, bei neuer Version und eingeschalteten Auto-Updates nur dieses Plugin gleich einspielen lassen, nächsten Lauf planen. */
    public static function update_cron(): void {
        $neu = self::update_nachsehen(true); $key = plugin_basename(__FILE__);
        if ($neu !== '' && in_array($key, (array) get_site_option('auto_update_plugins', []), true) && function_exists('wp_maybe_auto_update')) {
            $nur = fn($u, $i) => is_object($i) && (string) ($i->plugin ?? '') === $key;
            add_filter('auto_update_plugin', $nur, 99999, 2); wp_maybe_auto_update(); remove_filter('auto_update_plugin', $nur, 99999);
        }
        wp_schedule_single_event(time() + max(60, self::update_intervall()), 'sab_update_check');
    }

    /** Beim Lesen: Ein Eintrag „Update verfügbar“, dessen Version nicht höher ist als die installierte, gehört nach no_update (z. B. nach Handarbeit per Upload oder FTP, wenn WordPress den Zwischenspeicher nicht geleert hat). */
    public static function update_veraltet_bereinigen($t) {
        if (!is_object($t) || empty($t->response) || !is_array($t->response)) { return $t; }
        $key = plugin_basename(__FILE__);
        if (isset($t->response[$key]) && is_object($t->response[$key]) && version_compare((string) ($t->response[$key]->new_version ?? ''), self::VERSION, '<=')) {
            if (!isset($t->no_update) || !is_array($t->no_update)) { $t->no_update = []; }
            $t->no_update[$key] = $t->response[$key];
            unset($t->response[$key]);
        }
        return $t;
    }

    /** Nach jedem Einspielen dieses Plugins: JSON-Zwischenspeicher und Prüfabstand zurücksetzen, damit sofort frisch geprüft wird. */
    public static function update_nach_einspielen($upgrader, $info): void {
        if (!is_array($info) || ($info['type'] ?? '') !== 'plugin') { return; }
        $liste = isset($info['plugins']) ? (array) $info['plugins'] : (isset($info['plugin']) ? [$info['plugin']] : []);
        if (!in_array(plugin_basename(__FILE__), $liste, true)) { return; }
        delete_transient('sab_update_json'); delete_option('sab_upd_naechste');
    }

    /** Steht in der update-JSON eine SHA-256-Summe, wird das ZIP vor dem Einspielen damit geprüft; bei Abweichung wird nichts installiert. */
    public static function update_summe_pruefen($reply, $package) {
        if ($reply !== false || !is_string($package) || strpos($package, self::UPDATE_REPO) !== 0) { return $reply; }
        $m = get_transient('sab_update_json');
        if (!is_array($m) || $package !== (string) ($m['zip'] ?? '')) { return $reply; }   // nur das eigene Paket prüfen, fremde ZIPs aus dem Repo (z. B. 1ab-speed.zip) unberührt lassen
        $h = is_array($m) ? strtolower((string) ($m['sha256'] ?? '')) : '';
        if (!preg_match('/^[a-f0-9]{64}$/', $h)) { return $reply; }   // ohne Summe wie bisher
        if (!function_exists('download_url')) { require_once ABSPATH . 'wp-admin/includes/file.php'; }
        $file = download_url($package, 300);
        if (is_wp_error($file)) { return $file; }
        if (!hash_equals($h, (string) hash_file('sha256', $file))) { @unlink($file); return new WP_Error('sab_summe', 'Prüfsumme des Updates stimmt nicht. Es wurde nichts installiert.'); }
        return $file;
    }

    /** Meldet WordPress eine neuere Version aus update.json im GitHub-Repo; das ZIP muss aus diesem Repo stammen. */
    public static function update_pruefen($t) {
        if (!is_object($t) || empty($t->checked)) { return $t; }
        if (isset($_GET['force-check'])) { delete_transient('sab_update_json'); }  // WordPress: Dashboard > Aktualisierungen > "Erneut prüfen"
        $m = get_transient('sab_update_json');
        if ($m === false) {
            $r = wp_remote_get(self::UPDATE_JSON . '?t=' . time(), ['timeout' => 8]);  // Zeitstempel umgeht den Zwischenspeicher von GitHub
            $code = is_wp_error($r) ? $r->get_error_message() : wp_remote_retrieve_response_code($r);
            $m = (!is_wp_error($r) && $code === 200) ? json_decode((string) wp_remote_retrieve_body($r), true) : [];
            update_option('sab_update_status', ['ts' => time(), 'code' => (string) $code, 'version' => is_array($m) ? (string) ($m['version'] ?? '') : ''], false);
            self::update_merken(is_array($m) ? (string) ($m['version'] ?? '') : '');
            set_transient('sab_update_json', is_array($m) ? $m : [], $m ? max(60, self::update_intervall()) : 5 * MINUTE_IN_SECONDS);  // Zwischenspeicher so lang wie der Prüfabstand; bei Fehlern in 5 Minuten wieder
        }
        $v = (string) ($m['version'] ?? ''); $zip = (string) ($m['zip'] ?? '');
        if ($v === '' || strpos($zip, self::UPDATE_REPO) !== 0) { return $t; }
        $key = plugin_basename(__FILE__);
        // Eintrag auch ohne neue Version (no_update): nur dann bietet WordPress den Schalter „Automatische Updates“ an
        $e = (object) ['id' => 'github.com/Aleeeb/schlanke-amazon-box-', 'slug' => dirname($key), 'plugin' => $key, 'new_version' => $v, 'package' => $zip, 'url' => self::UPDATE_REPO];
        if (version_compare($v, self::VERSION, '<=')) { $t->no_update[$key] = $e; } else { $t->response[$key] = $e; }
        return $t;
    }

    public static function hinweis_text(string $land): string {
        $eigen = trim((string) get_option('sab_hinweis_text', ''));
        return $eigen !== '' ? $eigen : (self::HINWEIS[$land] ?? self::HINWEIS['de']);
    }

    /**
     * Im Fuß, nur auf Seiten mit Partnerlinks: (1) Pflichthinweis automatisch, falls aktiviert und nicht schon per
     * [amz_hinweis] gezeigt, (2) Warnung für angemeldete Administratoren ab LINK_WARNUNG Links; die Zahl wird für die Verwaltung gemerkt.
     */
    const KARTEN_CSS = '.sab-produkt{margin:1.4em 0;--sab-akzent:#ffa41c;--sab-akzent-dunkel:#fa8900}.sab-link{position:relative;display:flex;flex-direction:column;align-items:center;gap:14px;max-width:560px;margin:0 auto;padding:18px;border:1px solid #e3e6e6;border-radius:12px;text-decoration:none!important;color:inherit;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.06);transition:box-shadow .15s,transform .15s}.sab-link:hover{box-shadow:0 6px 18px rgba(0,0,0,.12);transform:translateY(-1px)}.sab-bildbox{flex:0 0 auto;display:flex;align-items:center;justify-content:center;width:100%;max-width:150px}.sab-bildbox img{max-width:100%;max-height:150px;width:auto;height:auto;object-fit:contain}.sab-info{display:flex;flex-direction:column;align-items:center;gap:8px;text-align:center;min-width:0;flex:1}.sab-name{font-weight:600;line-height:1.35;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}.sab-preis{font-size:1.3em;font-weight:700;color:#b12704}.sab-preis small{font-size:.6em;font-weight:400;color:#666}.sab-text{display:inline-block;padding:.6em 1.3em;border:1px solid #e08a00;border-radius:999px;background:var(--sab-akzent);color:#111;font-weight:600;line-height:1.2;transition:background .15s}.sab-link:hover .sab-text{background:var(--sab-akzent-dunkel)}.sab-fav{position:absolute;top:-10px;left:14px;padding:2px 10px;border-radius:999px;background:#2e7d32;color:#fff;font-size:.78em;font-weight:600;box-shadow:0 1px 3px rgba(0,0,0,.2)}@media(min-width:560px){.sab-link{flex-direction:row;text-align:left;gap:22px}.sab-bildbox{width:170px}.sab-info{align-items:flex-start;text-align:left}}.sab-hinweis{color:#666}';

    public static function fuss(): void {
        if (!self::$genutzt) { return; }
        if (get_option('sab_karten_css') !== '0') { $bm = max(120, min(800, (int) (get_option('sab_bild_max') ?: 240))); echo '<style id="sab-karten">' . self::KARTEN_CSS . 'a.sab-bild img{max-width:' . $bm . 'px;max-height:' . $bm . 'px;object-fit:contain}</style>'; }
        if (self::$kr_gesetzt && !self::$karten) { echo '<style id="sab-kr">' . self::KR_CSS . '</style>'; }   // Kreis an alten Bausteinen ohne Karte auf der Seite
        if (self::$karten && get_option('sab_karten_css') !== '0') { $kd_ = self::kd_opt(); echo '<style id="sab-karte">' . self::KARTE_CSS . ($kd_ ? self::KD_CSS . '.sab-karte{' . self::kd_vars($kd_) . '}' : '') . '</style>'; }
        if (get_option('sab_hinweis_auto') === '1' && !self::$hinweis_gezeigt) {
            echo '<p class="sab-hinweis"><small>' . esc_html(self::hinweis_text(self::land(''))) . '</small></p>';
        }
        if (get_option('sab_karten_css') !== '0' && self::flach_an()) { echo '<style id="sab-flach">' . self::FLACH_CSS . '</style>'; }
        if (get_option('sab_karten_css') !== '0' && self::kompakt_an()) { echo '<style id="sab-kompakt">' . str_replace('.sab-abc ', '', self::ABC_CSS) . '.sab-karte-einzel{margin:.8em auto;max-width:560px}</style>'; }   // ab 0.99.1: kleine Einzelkarten überall (ohne den ABC-Rahmen)
        if (self::$zweier_genutzt && get_option('sab_karten_css') !== '0') { echo '<style id="sab-zweier">' . self::ZWEIER_CSS . '</style>'; }
        if (self::$schmal_genutzt && get_option('sab_karten_css') !== '0') { echo '<style id="sab-schmal">' . self::SCHMAL_CSS . ((string) get_option('sab_schmal_stil') === 'rand' || (!empty($_GET['sab_schmal_stil']) && $_GET['sab_schmal_stil'] === 'rand' && current_user_can('manage_options')) ? '' : self::SCHMAL_LINIENLOS_CSS) . self::SCHMAL_OHNE_TRENNER_CSS . '</style>'; }
        $n = self::$links;
        if ($n >= self::LINK_WARNUNG && function_exists('get_queried_object_id')) {
            $id = (int) get_queried_object_id();
            if ($id) {
                $w = (array) get_option('sab_linkwarnung', []);
                if (($w[$id]['n'] ?? 0) !== $n) {
                    $w[$id] = ['n' => $n, 'ts' => time()];
                    update_option('sab_linkwarnung', $w, false);
                }
            }
            // gelber Hinweis im Frontend entfernt (Shogen 27.10.2026); die Zahl wird weiter für die Verwaltung gemerkt
        }
    }


    public static $tag_ueber = '';

    /** Zusätzliche Partner-IDs (Feld „Weitere Partner-IDs“), die ein Platzhalter per tag="…" / tracking_id="…" verwenden darf. */
    public static function tag_erlaubt(string $t): string {
        $t = trim($t);
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9\-]{2,39}$/', $t)) { return ''; }
        $ok = array_values(self::tags());
        foreach (preg_split('/\R/', (string) get_option('sab_tags_extra', '')) as $z) { $z = trim(preg_split('/[\s|=,]+/', trim($z))[0] ?? ''); if ($z !== '') { $ok[] = $z; } }
        $rt = trim((string) (((array) get_option('sab_rn_set', []))['tag'] ?? '')); if ($rt !== '') { $ok[] = $rt; }   // Kennung der Rotation
        return in_array($t, $ok, true) ? $t : '';
    }

    /** Amazon-Link mit anderer Partner-ID als der Standard (nur erlaubte IDs). */
    public static function lnk(string $link, string $t = ''): string {
        $t = self::tag_erlaubt($t !== '' ? $t : self::$tag_ueber);
        if ($t === '' || $link === '') { return $link; }
        if (preg_match('/([?&])tag=[^&#]*/', $link)) { return preg_replace('/([?&])tag=[^&#]*/', '${1}tag=' . $t, $link, 1); }
        return $link . (strpos($link, '?') === false ? '?' : '&') . 'tag=' . rawurlencode($t);
    }

    public static function sc_bild($a, $inhalt = ''): string {
        $a = shortcode_atts(['asin' => '', 'land' => '', 'breite' => '', 'alt' => '', 'class' => '', 'tag' => '', 'bild' => ''], $a);
        $land = self::land($a['land']);
        $asin = self::getauscht(self::asin($a['asin']));
        $p = self::produkt($asin, $land);
        if (!self::brauchbar($p) && !self::hat_bild($p)) { return (string) $inhalt !== '' ? (string) $inhalt : self::bild_fehlt($asin); }  // Rückfall: bisheriger HTML-Code; ohne Bild nie still verschwinden
        $p['link'] = self::lnk((string) $p['link'], (string) $a['tag']);
        [$bi, $bv] = self::bildvariante($asin, $p);
        if (ctype_digit((string) $a['bild']) && (int) $a['bild'] >= 2 && !empty($p['bilder'][(int) $a['bild'] - 1])) { $bi = (int) $a['bild'] - 1; $bv = ''; }   // image="2" / "3" aus AAWP: zweites/drittes Bild
        $cls = trim(preg_replace('/[^A-Za-z0-9 _-]/', '', (string) $a['class']));
        return self::bild_html($p, $asin, $land, $a['alt'] ?: $p['titel'], (int) $a['breite'], $bv !== '' ? 'bild-' . $asin : '', $cls, $bi, $bv)
            ?: ($bi ? self::bild_html($p, $asin, $land, $a['alt'] ?: $p['titel'], (int) $a['breite'], '', $cls) : '')
            ?: ((string) $inhalt !== '' ? (string) $inhalt : self::bild_fehlt($asin));
    }

    /**
     * AAWP-Kompatibilität: bestehende [aawp ...]-Shortcodes laufen weiter über dieses Plugin.
     *   [aawp fields="ASIN" value="thumb|image"]  => Bild      (image_size wird ignoriert, image_width wird als Höchstbreite übernommen)
     *   [aawp fields="ASIN" value="title"]        => Titel als Link;  value="button" => Button-Link
     *   [aawp box="ASIN"]                          => Karte
     *   [aawp link="ASIN"]Text[/aawp]             => Textlink
     * Mehrere ASINs mit Komma. Alles andere (Preis, Bewertung, Tabellen usw.) bleibt absichtlich leer.
     * Tippfehler wie ein überzähliges Zeichen am Ende der ASIN werden abgeschnitten.
     */
    public static function sc_aawp($a, $inhalt = ''): string {
        $a = shortcode_atts(['fields' => '', 'box' => '', 'link' => '', 'value' => 'thumb', 'image_size' => '', 'image_width' => '', 'image_height' => '', 'class' => '', 'land' => '', 'title' => '', 'tracking_id' => '', 'image' => ''], (array) $a);
        $tg = self::tag_erlaubt((string) $a['tracking_id']);
        $quelle = $a['box'] !== '' ? 'box' : ($a['link'] !== '' ? 'link' : 'fields');
        $out = '';
        foreach (explode(',', (string) $a[$quelle]) as $roh) {
            $asin = substr(self::asin($roh), 0, 10);
            if (strlen($asin) !== 10) { if ($quelle === 'link' && trim((string) $inhalt) !== '') { $out .= esc_html((string) $inhalt); } continue; }   // der Text bleibt wenigstens stehen
            if ($quelle === 'box') {
                $out .= self::sc_produkt(['asin' => $asin, 'land' => $a['land'], 'tag' => $tg], '');
            } elseif ($quelle === 'link') {
                $out .= self::sc_link(['asin' => $asin, 'land' => $a['land'], 'class' => $a['class'], 'tag' => $tg], (string) ($inhalt ?: $a['title']));
            } else {
                $v = strtolower(trim((string) $a['value']));
                if (in_array($v, ['thumb', 'image', 'thumbnail'], true)) {
                    $out .= self::sc_bild(['asin' => $asin, 'land' => $a['land'], 'class' => $a['class'], 'tag' => $tg, 'bild' => (string) $a['image'], 'breite' => (string) min(self::AAWP_BILD_MAX, (int) $a['image_width'])], '');
                } elseif ($v === 'title') {
                    $out .= self::sc_link(['asin' => $asin, 'land' => $a['land'], 'class' => $a['class'], 'tag' => $tg], '');
                } elseif ($v === 'button') {
                    $out .= self::sc_link(['asin' => $asin, 'land' => $a['land'], 'class' => 'sab-text', 'tag' => $tg], self::BUTTON_TEXT[self::land($a['land'])] ?? self::BUTTON_TEXT['de']);
                }
            }
        }
        return $out;
    }

    /** Steht im Linktext der Name des alten Produkts (Kurzname oder Amazon-Titel), wird er beim Austausch durch den Namen des neuen ersetzt. Sonstige Texte („Hier ansehen“) bleiben. */
    public static function name_tauschen(string $text, string $alt, string $neu, string $land, ?array $p): string {
        $namen = self::produkte(); $altp = (array) get_option("sab_alt_{$land}_{$alt}", []);
        $alte = array_filter([trim((string) ($namen[$alt] ?? '')), trim((string) ($altp['titel'] ?? ''))]);
        $nn = trim((string) ($namen[$neu] ?? '')) ?: trim((string) ($p['titel'] ?? ''));
        if ($nn === '') { return $text; }
        $t = trim(strip_tags($text));
        foreach ($alte as $n) {
            if (mb_strtolower($t) === mb_strtolower($n)) { return $nn; }
            if (mb_strlen($n) >= 6 && mb_stripos($text, $n) !== false) { return str_ireplace($n, $nn, $text); }
        }
        return $text;
    }

    /** [amz_titel asin="…"]: Produktname als reiner Text (Kurzname, sonst Amazon-Titel); folgt automatisch einem Austausch. */
    /** Weltbekannte Marken, die im Kurztitel stehen bleiben dürfen (klein geschrieben). Weitere Marken: Option sab_bekannte_marken, kommagetrennt. */
    const BEKANNTE_MARKEN = ['gardena', 'bosch', 'makita', 'karcher', 'kärcher', 'fiskars', 'wolf-garten', 'compo', 'neudorff', 'celaflor', 'dehner', 'oase', 'heissner', 'philips', 'samsung', 'sony', 'apple', 'logitech', 'brother', 'hp', 'canon', 'epson', 'ikea', 'lego', 'tesa', 'leifheit', 'wmf', 'fackelmann', 'black+decker', 'dewalt', 'einhell', 'stihl', 'husqvarna', 'wolfcraft', 'hornbach', 'bauhaus', 'schleich', 'playmobil', 'ravensburger', 'kosmos', 'tetra', 'sera', 'jbl', 'hobby', 'trixie', 'zolux', 'royal canin', 'ferplast', 'kong', 'vitakraft', 'sanicat', 'cat\'s best', 'beaphar', 'frontline', 'advantage', 'tick twister', 'ticktwister', 'duracell', 'varta', 'energizer', 'leatherman', 'victorinox', 'opinel', 'bresser', 'zeiss', 'swarovski', 'nikon', 'olympus', 'steiner', 'garmin', 'gopro', 'xiaomi', 'anker', 'ugreen', 'nabu', 'nabu', 'bio', 'rapid', 'wolf', 'pattex', 'uhu', 'loctite'];
    /** Wortteile, an denen man ein Produktwort erkennt (dann ist das erste Wort keine Marke). */
    const PRODUKT_STAMM = ['zaun', 'band', 'netz', 'schutz', 'folie', 'vlies', 'falle', 'ring', 'kragen', 'box', 'haus', 'kasten', 'nest', 'futter', 'trog', 'pumpe', 'kabel', 'draht', 'streu', 'kupfer', 'schnecke', 'maulwurf', 'teich', 'beet', 'garten', 'pflanz', 'blumen', 'vogel', 'zecken', 'zange', 'karte', 'pinzette', 'spray', 'mittel', 'pulver', 'granulat', 'set', 'kit', 'paket', 'buch', 'lupe', 'fernglas', 'kamera', 'lampe', 'licht', 'kamera', 'hochbeet', 'rasen', 'erde', 'dünger', 'saat', 'samen', 'brunnen', 'filter', 'kescher', 'handschuh', 'schere', 'spaten', 'harke', 'rechen', 'cuello', 'malla', 'gallinero', 'madera', 'nido', 'cinta', 'valla', 'red', 'trampa', 'collar', 'caja', 'casa', 'comida', 'bomba', 'cable', 'alambre', 'cobre', 'caracol', 'topo', 'estanque', 'jard', 'planta', 'flor', 'pájaro', 'garrapata', 'pinza', 'tarjeta', 'libro', 'lupa', 'prismático', 'cámara', 'lámpara', 'tierra', 'abono', 'semilla', 'filtro', 'guante', 'tijera', 'pala', 'rastrillo', 'bande', 'clôture', 'filet', 'piège', 'boîte', 'maison', 'pompe', 'cuivre', 'escargot', 'taupe', 'étang', 'jardin', 'oiseau', 'tique', 'pince', 'livre', 'loupe', 'jumelle', 'fence', 'tape', 'trap', 'box', 'house', 'pump', 'wire', 'copper', 'snail', 'mole', 'pond', 'garden', 'bird', 'tick', 'tweezers', 'book', 'camera', 'light', 'soil', 'seed', 'filter', 'glove'];

    /** Entfernt unbekannte Firmen-/Markennamen am Anfang (ein bis zwei Wörter); weltbekannte Marken und Produktwörter bleiben. */
    public static function marke_vorn(array $w): array {
        $bek = self::BEKANNTE_MARKEN;
        foreach (preg_split('/\s*,\s*/u', mb_strtolower((string) get_option('sab_bekannte_marken', '')), -1, PREG_SPLIT_NO_EMPTY) as $x) { $bek[] = $x; }
        $n = 0;
        while (count($w) > 2 && $n++ < 1) {   // höchstens ein Wort: lieber eine Marke zu viel stehen lassen als ein Produktwort zu streichen
            $f = trim($w[0], " ,.;:-–|()[]„“\"'*®™"); $fl = mb_strtolower($f);
            if ($f === '' ) { array_shift($w); continue; }
            if (in_array($fl, $bek, true) || (isset($w[1]) && in_array($fl . ' ' . mb_strtolower(trim($w[1], " ,.;:-–|")), $bek, true))) { break; }
            $produkt = false; foreach (self::PRODUKT_STAMM as $st) { if (mb_strpos($fl, $st) !== false) { $produkt = true; break; } }
            if ($produkt || preg_match('/^\d/u', $f)) { break; }
            $kapital = preg_match('/^\p{Lu}/u', $f) === 1; $trenner = isset($w[0]) && preg_match('/[-–|:]$/u', $w[0]) || (isset($w[1]) && preg_match('/^[-–|:]$/u', $w[1]));
            // Unbekanntes Wort am Anfang, kein Produktwort: Firmen-/Markenname (Großbuchstaben, Mischschreibung, mit Trenner oder einfach unbekannt und groß geschrieben) raus
            if ($kapital || $trenner || preg_match('/[A-Z].*[A-Z]/', $f)) { array_shift($w); if (isset($w[0]) && preg_match('/^[-–|:]$/u', $w[0])) { array_shift($w); } continue; }
            break;
        }
        return $w;
    }

    /** Markenmüll am Anfang eines Amazon-Titels entfernen: Wörter in Fremdschrift (z. B. chinesisch), GROSSBUCHSTABEN-Marken, Buchstaben-Zahlen-Codes. Sonderzeichen werden zu Leerzeichen. */
    public static function titel_ohne_marke(string $t): string {
        $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8')));
        $t = trim((string) preg_replace('/[^\p{Latin}\p{N}\p{P}\p{S}\s]+/u', ' ', $t));   // Fremdschrift überall raus
        $t = trim((string) preg_replace('/\s+/u', ' ', $t));
        $w = $t === '' ? [] : preg_split('/\s+/u', $t); $gestrichen = false;
        while (count($w) > 2) {
            $f = trim($w[0], " ,.;:-–|()[]„“\"'*®™");
            $marke = $f === '' || (preg_match('/^[A-Z0-9]{3,9}$/u', $f) === 1 && preg_match('/[A-Z]/', $f) === 1) || (preg_match('/\d/u', $f) && preg_match('/[A-Za-z]/', $f) && mb_strlen($f) <= 8 && !preg_match('/^\d+[\p{L}]{0,3}$/u', $f));
            if (!$marke) { break; }
            array_shift($w); $gestrichen = true;
        }
        return implode(' ', empty($gestrichen) ? self::marke_vorn($w) : $w);
    }

    /** Kurztitel für Karten, Widgets und Tauschvorschläge: 2 bis 5 Wörter Produktart, nach einem geraden Strich eine Zahl oder kurze Erklärung (nur wenn vorhanden, nie erzwungen), insgesamt etwa 52 Zeichen, z. B. „Schneckenzaun Set Kupfer | 14-teilig“. */
    public static function kurztitel(string $t, int $max = 52): string {
        $e = explode(' | ', self::kurzname_aus_titel($t), 2); $art = $e[0]; $zahl = $e[1] ?? '';
        $platz = $max - ($zahl !== '' ? mb_strlen($zahl) + 3 : 0);
        if (mb_strlen($art) > $platz) { $art = rtrim(mb_substr($art, 0, max(12, $platz)), " ,.-–"); $art = preg_replace('/[\s,]+\S*$/u', '', $art) ?: $art; }
        return trim($art . ($zahl !== '' ? ' | ' . $zahl : ''), " ,.;:-–|");
    }

    public static function sc_titel($a, $inhalt = ''): string {
        $a = shortcode_atts(['asin' => '', 'land' => '', 'kurz' => '', 'titel' => ''], $a);
        $orig = self::asin($a['asin']); $asin = self::getauscht($orig);
        if ($asin === $orig && trim((string) $a['titel']) !== '') { return esc_html(trim((string) $a['titel'])); }
        if (strlen($asin) !== 10) { return esc_html((string) $inhalt); }
        $name = self::produkte()[$asin] ?? '';
        if ($name === '') {
            $p = self::produkt($asin, self::land($a['land']));
            $name = trim((string) ($p['titel'] ?? ''));
            $n = (int) $a['kurz'];
            if ($n > 0 && mb_strlen($name) > $n) { $kt = self::kurztitel($name, $n); $name = $kt !== '' ? $kt : rtrim(mb_substr($name, 0, $n), " ,.-–") . '…'; }
        }
        return esc_html($name !== '' ? $name : (string) $inhalt);
    }

    /** Schlichte Karten, auch am Handy zwei nebeneinander (nur CSS, HTML bleibt gleich). */
    const REZ_TEXT_RE = '/^\W*(?:rezension|reviews?\b|avis\b|reseñas|recensioni|opiniones)/iu';
    const EINZEL_TEXT = ['de' => ['Klick auf das Bild führt zum', 'Angebot bei Amazon'], 'es' => ['Clic en la imagen lleva a la', 'oferta en Amazon'], 'fr' => ["Clic sur l'image mène à l'", 'offre sur Amazon'], 'it' => ["Clic sull'immagine porta all'", 'offerta su Amazon'], 'co.uk' => ['Clicking the image leads to the', 'offer on Amazon'], 'com' => ['Clicking the image leads to the', 'offer on Amazon']];
    const KR_CSS = '.sab-kr{position:absolute;top:8px;left:8px;z-index:3;min-width:34px;height:34px;padding:0 3px;box-sizing:border-box;border-radius:999px;display:flex;align-items:center;justify-content:center;font:700 10px/1 system-ui,sans-serif;color:#fff;background:#8a8f8a;box-shadow:0 1px 3px rgba(0,0,0,.2);cursor:help}.sab-kr-gr{background:#2e8b57}.sab-kr-y{background:#d4a017}.sab-kr-r{background:#c0392b}.sab-kr-n{position:absolute;top:45px;left:6px;z-index:3;padding:1px 5px;border-radius:6px;background:rgba(255,255,255,.92);color:#444;font:600 10px/1.3 system-ui,sans-serif;box-shadow:0 1px 2px rgba(0,0,0,.15);white-space:nowrap;pointer-events:none}';
    public static $kr_gesetzt = false;
    const KARTE_CSS = '.sab-vortitel{text-align:center;font-weight:600;font-size:1.08em;line-height:1.35;color:#2d3b2d;margin:1.6em 0 .5em}.sab-karte{position:relative}.sab-kr{position:absolute;top:8px;left:8px;z-index:3;min-width:34px;height:34px;padding:0 3px;box-sizing:border-box;border-radius:999px;display:flex;align-items:center;justify-content:center;font:700 10px/1 system-ui,sans-serif;color:#fff;background:#8a8f8a;box-shadow:0 1px 3px rgba(0,0,0,.2);cursor:help}.sab-kr-gr{background:#2e8b57}.sab-kr-y{background:#d4a017}.sab-kr-r{background:#c0392b}.sab-kr-n{position:absolute;top:45px;left:6px;z-index:3;padding:1px 5px;border-radius:6px;background:rgba(255,255,255,.92);color:#444;font:600 10px/1.3 system-ui,sans-serif;box-shadow:0 1px 2px rgba(0,0,0,.15);white-space:nowrap;pointer-events:none}.sab-karte.sab-karte-einzel{max-width:680px;margin:1em auto;border:0;border-radius:0;box-shadow:none;background:transparent;padding:6px 16px 8px;gap:10px}.sab-karte-einzel a.sab-bild{gap:12px}.sab-karte-einzel .sab-karte-cta{margin-top:2px;gap:8px 14px}.sab-karte-einzel .sab-bild img{border-radius:10px;background:transparent;mix-blend-mode:multiply}.sab-karte-einzel .sab-karte-titel{display:block;-webkit-line-clamp:unset;font-size:1.1em;font-weight:700;margin:0 0 2px;color:#1a1a1a}.sab-karte-einzel .sab-bild img{height:300px!important}.sab-karte-cta{display:flex;flex-direction:column;align-items:center;gap:8px;font-size:.88em;line-height:1.35;color:#555;text-align:center;align-self:center;width:100%}.sab-karte-cta-l{display:inline-flex;align-items:center;justify-content:center;padding:.55em 1.1em;min-height:40px;box-sizing:border-box;border:1px solid #0f3d2e;border-radius:999px;background:#0f3d2e;color:#fff!important;font-weight:600;font-size:1.05em;text-decoration:none!important;white-space:nowrap}.sab-karte-cta-l:after{content:" \\2192";white-space:pre}.sab-karten{display:grid;gap:10px;margin:1.2em 0;align-items:stretch}.sab-karte{display:flex;flex-direction:column;align-items:center;gap:14px;padding:20px 16px 22px;border:1px solid #eceeea;border-radius:14px;background:#fff;text-align:center;min-width:0}.sab-karte .sab-bild{display:block;width:100%}.sab-karte .sab-bild img{display:block;width:100%;height:220px!important;max-height:none;object-fit:contain;margin:0 auto}.sab-karte-titel{font-size:.9em;line-height:1.3;color:#333;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;min-height:2.6em}.sab-karte-btn{display:flex;align-items:center;justify-content:center;text-align:center;width:100%;box-sizing:border-box;padding:.55em .4em;min-height:40px;border:1px solid #0f3d2e;border-radius:999px;background:#0f3d2e;color:#fff!important;font-size:.92em;font-weight:600;text-decoration:none!important}.sab-karte-btn:after{content:" \2192"}.sab-karte-btn:hover{background:#17533f}.sab-karte-ebay{font-size:.8em;color:#666!important}.sab-karte a.sab-bild{display:flex;flex:1 1 auto;flex-direction:column;align-items:center;justify-content:flex-start;gap:8px;text-decoration:none!important;color:inherit}span.sab-karte-btn{display:flex;margin-top:auto}.sab-karte>.sab-karte-btn{margin-top:auto}@media(max-width:599px){.sab-etikett{position:static;align-self:center;margin:0 0 2px}.sab-karte.sab-karte-einzel{padding:6px 8px 10px;gap:10px}.sab-karte .sab-bild img{height:160px!important}.sab-karte-einzel .sab-bild img{height:230px!important}.sab-karte{padding:14px 10px 16px}.sab-karte-btn{font-size:.8em;padding:.55em .5em;white-space:normal;line-height:1.25;overflow-wrap:anywhere}}@media(min-width:600px){.sab-karte-einzel .sab-karte-cta{flex-direction:row;flex-wrap:wrap;justify-content:center;gap:10px 14px}.sab-karte{padding:14px;gap:10px}.sab-karte-titel{font-size:.95em}}@media(max-width:320px){.sab-karten{grid-template-columns:1fr!important}}.sab-etikett{position:absolute;top:8px;right:8px;z-index:2;background:#e8590c;color:#fff;font:700 12px/1 system-ui,sans-serif;letter-spacing:.02em;padding:6px 10px;border-radius:999px;box-shadow:0 2px 6px rgba(0,0,0,.18);pointer-events:none}@media(min-width:600px){.sab-karte-einzel:has(>.sab-etikett) .sab-karte-titel{padding-inline:112px;box-sizing:border-box}.sab-karte:not(.sab-karte-einzel)>.sab-etikett{position:static;align-self:center;margin:0 0 2px}}.sab-karten[style*="repeat(1,"]{max-width:300px;margin-left:auto;margin-right:auto}.sab-karten.sab-karten-einzel,.sab-karten[style*="repeat(1,"]:has(.sab-karte-einzel){max-width:none!important}.sab-karte.sab-karte-einzel{width:100%;box-sizing:border-box}.sab-karte-einzel .sab-karte-titel{text-align:center}.sab-karte-einzel .sab-karte-cta{width:100%}.sab-karten:has(.sab-karte-ebay) .sab-karte:not(:has(.sab-karte-ebay))::after{content:"\\00a0";display:block;font-size:.8em}.sab-karte a.sab-bild::after{content:"";position:absolute;inset:0;border-radius:inherit}.sab-karte a.sab-karte-ebay,.sab-karte>a.sab-karte-btn{position:relative;z-index:2}@media(max-width:599px){.sab-karte>.sab-etikett{position:static;align-self:center;margin:0 0 2px}}.sab-karte-titel{overflow-wrap:break-word;hyphens:auto}@media(max-width:340px){.sab-karte-einzel .sab-karte-cta-l{white-space:normal;text-align:center;line-height:1.25;border-radius:22px}}@media(prefers-color-scheme:dark){.sab-karte-einzel .sab-bild img{mix-blend-mode:normal;background:#fff}.sab-karte-einzel .sab-karte-titel{color:inherit}.sab-karte-einzel .sab-karte-cta{color:inherit;opacity:.9}.sab-karte-einzel a.sab-karte-ebay{color:inherit!important;opacity:.85}.sab-karte .sab-bild img{background:#fff;border-radius:10px;mix-blend-mode:normal}html body .sab-karte.sab-karte{background:#222627!important;border:1px solid #3a4642!important;color:#e8e6e3!important;box-shadow:none}html body .sab-karte.sab-karte .sab-karte-titel{color:#e8e6e3!important}html body .sab-karte.sab-karte .sab-karte-cta,html body .sab-karte.sab-karte a.sab-karte-ebay{color:#e8e6e3!important;opacity:1;text-decoration:underline!important}html body .sab-karte .sab-karte-cta-l,html body .sab-karte a.sab-karte-btn,html body .sab-karte .sab-karte-btn,html body .sab-wb a.sab-wbtn,html body a.sab-wbtn{background:#4cae6e!important;border-color:#4cae6e!important;color:#0b1f14!important}html body .sab-karte .sab-karte-cta-l:hover,html body .sab-karte .sab-karte-btn:hover,html body a.sab-wbtn:hover{background:#6cc78a!important;border-color:#6cc78a!important;color:#0b1f14!important}}';

    /** Flache Karten (Bild links, Text rechts). Richtet sich nach der Breite der Karte, nicht des Bildschirms; schmale Karten bleiben wie bisher. */
    const FLACH_CSS = '.sab-karte.sab-karte-einzel,.sab-produkt{container-type:inline-size}'
        . '@container (min-width:290px){'
        . '.sab-karte-einzel>.sab-etikett{position:static;align-self:flex-start;margin:0}'
        . '.sab-karte-einzel a.sab-bild{display:grid;grid-template-columns:minmax(96px,36%) minmax(0,1fr);grid-template-rows:1fr auto auto auto auto 1fr;column-gap:14px;row-gap:0;align-items:center;justify-items:start;width:100%}'
        . '.sab-karte-einzel a.sab-bild>img,.sab-karte-einzel a.sab-bild>picture{grid-column:1;grid-row:1/-1;justify-self:center}'
        . '.sab-karte.sab-karte-einzel a.sab-bild img{width:100%;height:auto!important;max-height:200px!important;object-fit:contain}'
        . '.sab-karte-einzel a.sab-bild>.sab-karte-titel{grid-column:2;grid-row:2;text-align:left;padding-inline:0;margin:0 0 6px;min-height:0;overflow-wrap:anywhere}'
        . '.sab-karte-einzel a.sab-bild>.sab-karte-preis{grid-column:2;grid-row:3;text-align:left}'
        . '.sab-karte-einzel a.sab-bild>.sab-karte-daten{grid-column:2;grid-row:4;text-align:left}'
        . '.sab-karte-einzel a.sab-bild>.sab-karte-cta{grid-column:2;grid-row:5;flex-direction:column;align-items:flex-start;justify-content:flex-start;text-align:left;gap:6px;margin:0;width:100%}'
        . '.sab-karte-einzel a.sab-bild .sab-karte-cta-l{white-space:normal;text-align:center;line-height:1.25;max-width:100%;padding:.5em .9em;border-radius:22px}'
        . '.sab-produkt .sab-link{flex-direction:row;align-items:center;text-align:left;gap:14px;padding:14px 12px}'
        . '.sab-produkt .sab-link .sab-bildbox{flex:0 0 32%;width:32%;max-width:150px}'
        . '.sab-produkt .sab-link .sab-bildbox img{max-width:100%;max-height:150px;height:auto}'
        . '.sab-produkt .sab-link .sab-info{align-items:flex-start;text-align:left;min-width:0;overflow-wrap:anywhere}'
        . '}'
        . '@container (max-width:460px){'
        . '.sab-karte-einzel a.sab-bild{grid-template-columns:minmax(96px,34%) minmax(0,1fr);column-gap:12px}'
        . '.sab-karte-einzel a.sab-bild>.sab-karte-titel{font-size:1em;line-height:1.3}'
        . '.sab-karte-einzel a.sab-bild>.sab-karte-cta{font-size:.8em}'
        . '.sab-karte-einzel a.sab-bild .sab-karte-cta-l{font-size:1.05em;padding:.5em .7em;min-height:38px}'
        . '}';

    /** Eingeschaltet für alle, oder Vorschau mit ?sab_flach=1 nur für Administratoren. */
    /** Kleine Einzelkarten (Bild links 110 px) für alle Besucher, oder Vorschau mit ?sab_kompakt=1 nur für Administratoren (ab 0.99.1). */
    public static function kompakt_an(): bool {
        return get_option('sab_karten_kompakt') === '1' || (!empty($_GET['sab_kompakt']) && current_user_can('manage_options'));
    }

    /** Anteil am Artikeltext (reiner Text), bis zu dem eine Einzelkarte als „am Anfang“ gilt; Option sab_schmal_anteil in Prozent, Standard 50. */
    const SCHMAL_ANTEIL = 50;
    public static $schmal_genutzt = false;
    public static $kt_genutzt = false;
    const KK_ID = 'c4d8f003';

    /** Schmale Querkarte: Bild links (klein), Text rechts, über die volle Breite; auf jeder Bildschirmbreite. Nur für Karten mit Klasse sab-karte-schmal. */
    const SCHMAL_CSS = 'html body .sab-karte.sab-karte-einzel.sab-karte-schmal{display:grid;grid-template-columns:120px minmax(0,1fr);grid-template-rows:1fr auto auto auto auto auto 1fr;column-gap:22px;row-gap:0;align-items:center;justify-items:start;max-width:none;width:100%;box-sizing:border-box;margin:0;padding:12px 20px;border:1px solid #dde7da;border-radius:18px;background:linear-gradient(135deg,#fff 0%,#f5faf3 100%);box-shadow:0 2px 14px rgba(30,70,30,.08);text-align:left;transition:box-shadow .2s ease,transform .2s ease,border-color .2s ease}'
        . 'html body .sab-karte-schmal a.sab-bild{display:contents}'
        . 'html body .sab-karte-schmal a.sab-bild>img,html body .sab-karte-schmal a.sab-bild>picture{grid-column:1;grid-row:1/-1;justify-self:center;align-self:center}'
        . 'html body .sab-karte-schmal a.sab-bild>picture>img{grid-column:1;grid-row:1/-1;justify-self:center;align-self:center}'
        . 'html body .sab-karte.sab-karte-schmal a.sab-bild img{width:120px!important;height:120px!important;max-width:120px;max-height:120px!important;object-fit:contain;box-sizing:border-box;padding:8px;margin:0;background:#fff;border:1px solid #e8eee5;border-radius:16px;mix-blend-mode:normal;transition:transform .25s ease}'
        . 'html body .sab-karte-schmal a.sab-bild>.sab-karte-titel{grid-column:2;grid-row:2;text-align:left;padding-inline:0;margin:0 0 8px;min-height:0;font-size:1.12em;font-weight:700;line-height:1.3;overflow-wrap:anywhere;display:block;-webkit-line-clamp:unset}'
        . 'html body .sab-karte-schmal a.sab-bild>.sab-karte-preis{grid-column:2;grid-row:3;text-align:left;margin-bottom:6px}'
        . 'html body .sab-karte-schmal a.sab-bild>.sab-karte-daten{grid-column:2;grid-row:4;text-align:left;margin-bottom:6px}'
        . 'html body .sab-karte-schmal a.sab-bild>.sab-karte-cta{grid-column:2;grid-row:5;display:flex;flex-direction:row;flex-wrap:wrap;align-items:center;justify-content:flex-start;text-align:left;gap:10px 16px;margin:0;width:100%;font-size:.84em;opacity:.85}'
        . 'html body .sab-karte-schmal .sab-karte-cta-l{white-space:normal;text-align:center;line-height:1.25;max-width:100%;padding:.6em 1.35em;min-height:40px;border-radius:999px;font-size:1.12em;opacity:1;box-shadow:0 2px 6px rgba(15,61,46,.22);transition:background .2s ease,box-shadow .2s ease}'
        . 'html body .sab-karte-schmal>.sab-etikett{position:static;grid-column:2;grid-row:1;align-self:end;margin:0 0 8px}'
        . 'html body .sab-karte-schmal>a.sab-karte-ebay{grid-column:2;grid-row:6;align-self:start;margin:6px 0 0;font-size:.82em;line-height:1.3;opacity:.8}'
        . '@media(hover:hover){html body .sab-karte.sab-karte-einzel.sab-karte-schmal:hover{box-shadow:0 8px 26px rgba(30,70,30,.16);transform:translateY(-2px);border-color:#bcd3b8}html body .sab-karte-schmal:hover a.sab-bild img{transform:scale(1.04)}html body .sab-karte-schmal:hover .sab-karte-cta-l{background:#17533f;box-shadow:0 4px 12px rgba(15,61,46,.32)}}'
        . '@media(max-width:480px){html body .sab-karte.sab-karte-einzel.sab-karte-schmal{grid-template-columns:88px minmax(0,1fr);column-gap:14px;padding:10px 12px;margin:0;border-radius:14px}html body .sab-karte.sab-karte-schmal a.sab-bild img{width:88px!important;height:88px!important;max-width:88px;max-height:88px!important;padding:6px;border-radius:12px}html body .sab-karte-schmal a.sab-bild>.sab-karte-titel{font-size:1.02em;margin-bottom:8px}html body .sab-karte-schmal a.sab-bild>.sab-karte-cta{flex-direction:column;align-items:flex-start;gap:8px}html body .sab-karte-schmal .sab-karte-cta-l{font-size:1.05em;padding:.55em 1.1em}html body .sab-karte-schmal>a.sab-karte-ebay{margin-top:6px}}'
        . '@media(prefers-color-scheme:dark){html body .sab-karte.sab-karte-einzel.sab-karte-schmal{box-shadow:0 2px 14px rgba(0,0,0,.35)!important;background-image:none!important}html body .sab-karte-schmal a.sab-bild img{border-color:#3a4642}}';
    /** Keine Trennlinien (hr, Gutenberg-Trenner) direkt vor oder nach einer flachen Karte, auch nicht zwischen zwei flachen Karten. */
    const SCHMAL_OHNE_TRENNER_CSS = '.sab-karten:has(>.sab-karte-schmal){margin:.9em 0}hr:has(+.sab-karten>.sab-karte-schmal),.wp-block-separator:has(+.sab-karten>.sab-karte-schmal),.sab-karten:has(>.sab-karte-schmal)+hr,.sab-karten:has(>.sab-karte-schmal)+.wp-block-separator{display:none!important}';

    /** Standard seit 0.99.28: ohne Rahmenlinien, weiche Fläche statt Rand und Schatten. Mit Option sab_schmal_stil = rand kommt der feine Rand zurück. */
    const SCHMAL_LINIENLOS_CSS = 'html body .sab-karte.sab-karte-einzel.sab-karte-schmal{border:0!important;box-shadow:none!important;background:#f3f8f1}html body .sab-karte-schmal a.sab-bild img{border:0}@media(hover:hover){html body .sab-karte.sab-karte-einzel.sab-karte-schmal:hover{box-shadow:none!important;transform:none;background:#ecf4e9}}@media(prefers-color-scheme:dark){html body .sab-karte.sab-karte-einzel.sab-karte-schmal{border:0!important;background:#222627!important}}';

    public static $zweier_genutzt = false;
    const ZWEIER_ANTEIL = 20;

    /** Zweierblock (zwei Karten nebeneinander) weit vorn im Artikel: kleinere Bilder, engere Abstände, kleinerer Knopf. */
    const ZWEIER_CSS = 'html body .sab-karten.sab-karten-klein{margin:.9em 0;gap:10px}'
        . 'html body .sab-karten-klein .sab-karte{padding:10px 12px 12px;gap:6px}'
        . 'html body .sab-karten-klein .sab-karte .sab-bild img{height:120px!important;max-height:120px!important}'
        . 'html body .sab-karten-klein .sab-karte-titel{min-height:0;font-size:.9em;line-height:1.3;-webkit-line-clamp:2}'
        . 'html body .sab-karten-klein .sab-karte-btn{min-height:34px;padding:.4em .6em;font-size:.88em}'
        . 'html body .sab-karten-klein .sab-karte-ebay{font-size:.78em;margin-top:-2px}'
        . '@media(max-width:599px){html body .sab-karten-klein .sab-karte{padding:8px 8px 10px;gap:5px}html body .sab-karten-klein .sab-karte .sab-bild img{height:96px!important;max-height:96px!important}html body .sab-karten-klein .sab-karte-titel{font-size:.85em}html body .sab-karten-klein .sab-karte-btn{font-size:.8em;min-height:32px}}';

    /** the_content: Zweierblöcke in den ersten ZWEIER_ANTEIL % des Artikeltextes bekommen die Klasse sab-karten-klein. Ausschalten: Option sab_zweier_klein = 0; Anteil: sab_zweier_anteil. */
    public static function zweier_klein($c) {
        if (!is_string($c) || strpos($c, 'repeat(2,') === false || get_option('sab_zweier_klein') === '0') { return $c; }
        if (function_exists('is_singular') && !is_singular()) { return $c; }
        $gesamt = self::schmal_textlaenge($c);
        if ($gesamt < 400 || !preg_match_all('#<div class="sab-karten"( style="grid-template-columns:repeat\(2,)#', $c, $m, PREG_OFFSET_CAPTURE)) { return $c; }
        $anteil = (int) get_option('sab_zweier_anteil', self::ZWEIER_ANTEIL); if ($anteil < 1 || $anteil > 90) { $anteil = self::ZWEIER_ANTEIL; }
        $treffer = false;
        foreach (array_reverse($m[0]) as $t) {
            $o = $t[1];
            if (self::schmal_textlaenge(substr($c, 0, $o)) * 100 < $gesamt * $anteil) {
                $c = substr_replace($c, '<div class="sab-karten sab-karten-klein"', $o, strlen('<div class="sab-karten"'));
                $treffer = true;
            }
        }
        if ($treffer) { self::$zweier_genutzt = true; }
        return $c;
    }

    /** Länge des sichtbaren Textes: Skripte, Styles und <template>-Inhalte (A/B-Hüllen) zählen nicht mit, auch nicht ein am Ende offener Block. */
    public static function schmal_textlaenge(string $h): int {
        $h = preg_replace('#<(script|style|template)\b[^>]*>.*?</\1\s*>#is', '', $h) ?? $h;
        $h = preg_replace('#<(script|style|template)\b[^>]*>.*$#is', '', $h) ?? $h;
        return strlen(trim(html_entity_decode(strip_tags($h), ENT_QUOTES, 'UTF-8')));
    }

    /** Text des eBay-Links in flachen Karten (nur wenn er sonst nur „eBay“ heißt), je Sprache der Seite. */
    public static function schmal_ebay_text(): string {
        $l = strtolower(substr((string) (function_exists('get_locale') ? get_locale() : 'de_DE'), 0, 2));
        return ['de' => 'Preise bei eBay vergleichen', 'es' => 'Comparar precios en eBay', 'fr' => 'Comparer les prix sur eBay', 'en' => 'Compare prices on eBay', 'it' => 'Confronta i prezzi su eBay'][$l] ?? 'eBay';
    }

    /**
     * the_content (spät, nach den Platzhaltern): Einzelkarten, die in der ersten Hälfte (50 %) des Artikeltextes stehen, bekommen die Klasse sab-karte-schmal
     * (schmale Querkarte über die volle Breite). Dahinter bleiben große Karten, aber im A/B-Test große gegen schmale Karte (Klasse sab-kt, Skript karten_test_skript). Nur einzelne Einzelkarten (kein Zweier-/A-B-C-Block), nur Einzelseiten.
     * Ausschalten: Option sab_karten_schmal = 0. Der Inhalt in der Datenbank bleibt unverändert.
     */
    public static function karten_schmal($c) {
        if (!is_string($c) || strpos($c, 'sab-karte-einzel') === false || get_option('sab_karten_schmal') === '0') { return $c; }
        if (function_exists('is_singular') && !is_singular()) { return $c; }
        $gesamt = self::schmal_textlaenge($c);
        if ($gesamt < 400 || !preg_match_all('#<div class="sab-karte sab-karte-einzel\b#', $c, $m, PREG_OFFSET_CAPTURE)) { return $c; }
        $anteil = (int) get_option('sab_schmal_anteil', self::SCHMAL_ANTEIL); if ($anteil < 1 || $anteil > 90) { $anteil = self::SCHMAL_ANTEIL; }
        $stellen = [];
        foreach ($m[0] as $t) {
            $o = $t[1];
            $vor = substr($c, 0, $o);
            $w = strrpos($vor, '<div class="sab-karten');
            if ($w === false) { continue; }
            $wk = substr($c, $w, $o - $w);
            if (strpos($wk, 'repeat(1,') === false || strpos($wk, 'sab-abc') !== false) { continue; }   // nur einzelne Karte im Block
            if (preg_match('#<div class="sab-abc\b#', substr($vor, -400))) { continue; }
            $stellen[$o] = self::schmal_textlaenge($vor) * 100 < $gesamt * $anteil;
        }
        if (!$stellen) { return $c; }
        krsort($stellen);
        $test = get_option('sab_kk_test') !== '0';
        foreach ($stellen as $o => $frueh) {
            if ($frueh) {
                $neu = '<div class="sab-karte sab-karte-einzel sab-karte-schmal';
                $et = self::schmal_ebay_text();
                if ($et !== 'eBay') {
                    $ende = preg_match('#<div class="sab-karte(?:n| )#', $c, $mm, PREG_OFFSET_CAPTURE, $o + 10) ? $mm[0][1] : false; $stueck = substr($c, $o, ($ende === false ? strlen($c) : $ende) - $o);
                    $st2 = preg_replace('#(<a class="sab-karte-ebay"[^>]*>)\\s*eBay\\s*(</a>)#', '$1' . esc_html($et) . '$2', $stueck, 1);
                    if ($st2 !== null && $st2 !== $stueck) { $c = substr($c, 0, $o) . $st2 . substr($c, $o + strlen($stueck)); }
                }
            }
            elseif ($test) { $neu = '<div class="sab-karte sab-karte-einzel sab-kt'; self::$kt_genutzt = true; }
            else { continue; }
            $c = substr_replace($c, $neu, $o, strlen('<div class="sab-karte sab-karte-einzel'));
        }
        self::$schmal_genutzt = true;
        return $c;
    }

    /** Test große gegen schmale Karte (hinter der Artikelmitte): Variante wechselt mit dem Kalendertag (UTC), kein Cookie, nichts wird gespeichert. A = große Karte (wie bisher), B = schmale Querkarte.
     *  Vorschau für Administratoren: ?sab_karte=A oder B. Abschalten: Option sab_kk_test = 0. Klicks auf die betroffenen Karten zählen für diesen Test (Kennung KK_ID). */
    public static function karten_test_skript(): void {
        if (!self::$kt_genutzt || get_option('sab_kk_test') === '0' || is_admin() || (function_exists('is_feed') && is_feed())) { return; }
        $vor = (isset($_GET['sab_karte']) && preg_match('/^[AB]$/', (string) $_GET['sab_karte']) && current_user_can('manage_options')) ? (string) $_GET['sab_karte'] : '';
        $opt = self::ab_optionen();
        if (empty($opt[self::KK_ID]['an'])) {
            $o = $opt[self::KK_ID] ?? ['ziel' => 2000, 'a' => [], 'b' => [], 'kk' => 1];
            $o['an'] = 1; $o['kk'] = 1; if (empty($o['start'])) { $o['start'] = gmdate('Y-m-d'); }
            $opt[self::KK_ID] = $o; update_option('sab_ab', $opt, false); delete_transient('sab_alle_asins');
        }
        $ed = self::ab_editor() ? 'true' : 'false';
        echo '<script id="sab-kk-js">(function(I,P,ED,ET){var d=document,bot=' . self::AB_BOT_JS . ',t=Math.floor(Date.now()/864e5),v=P||(bot?"A":((t+Math.floor(t/4))%2?"B":"A"));'
            . 'function ap(){var s=d.querySelectorAll(".sab-kt"),i,a,j;for(i=0;i<s.length;i++){var e=s[i];if(e.getAttribute("data-kk"))continue;e.setAttribute("data-kk",v);if(v==="B"){e.className+=" sab-karte-schmal";if(ET){var q=e.querySelectorAll("a.sab-karte-ebay"),k;for(k=0;k<q.length;k++){if(q[k].textContent.replace(/\s+/g,"")==="eBay")q[k].textContent=ET}}}'
            . 'a=e.querySelectorAll("a[data-sab-asin]:not([data-sab-slot])");for(j=0;j<a.length;j++){a[j].setAttribute("data-sab-slot","ab-"+I);a[j].setAttribute("data-sab-var",v)}}}'
            . 'ap();if(d.readyState==="loading")d.addEventListener("DOMContentLoaded",ap);setTimeout(ap,800);setTimeout(ap,2500);if(!bot&&!P&&!ED){(window.sabAB=window.sabAB||[]).push({b:I,v:v})}})(' . wp_json_encode(self::KK_ID) . ',' . wp_json_encode($vor) . ',' . $ed . ',' . wp_json_encode(self::schmal_ebay_text() !== 'eBay' ? self::schmal_ebay_text() : '') . ');</script>';
    }

    public static function flach_an(): bool {
        return get_option('sab_karten_flach') === '1' || (!empty($_GET['sab_flach']) && current_user_can('manage_options'));
    }

    public static function sc_karten($a, $inhalt = ''): string {
        self::$genutzt = true; self::$karten = true;
        // wpautop macht aus den Zeilenumbrüchen zwischen den Karten <br> und <p>: das würde im Raster zusätzliche Spalten erzeugen
        $inhalt = preg_replace('#</?p\b[^>]*>|<br\s*/?>#i', '', (string) $inhalt);
        $n = max(1, min(4, substr_count($inhalt, '[amz_karte')));
        if (is_array($a) && !empty($a['poolid']) && preg_match('/^[a-f0-9]{8}$/', (string) $a['poolid'])) {
            $ph = self::pool_html((string) $a['poolid'], $inhalt); if ($ph !== '') { return $ph; }
        }
        if (!self::$ab_in && !self::$ab_ctx && (!is_array($a) || empty($a['ab'])) && ($za = self::ab_karten_asins_roh($inhalt)) && count($za) === 2 && ($zz = self::ab_zweier($za))) { $zh = self::ab_zweier_html($a, $inhalt, $zz, $za); if ($zh !== '') { return $zh; } }
        $ab = self::ab_karten_start($a);
        $abx = is_array($a) && !empty($a['abx']) && preg_match('/^[a-f0-9]{8}$/', (string) $a['abx']) ? (string) $a['abx'] : '';
        if ($ab) { self::$ab_ctx = ['slot' => 'ab-' . $ab['id'], 'var' => $ab['v']]; }
        $html = do_shortcode(trim($inhalt));
        self::$ab_ctx = null;
        $blk = '<div class="sab-karten' . (strpos($inhalt, 'stil="einzel"') !== false ? ' sab-karten-einzel' : '') . '" style="grid-template-columns:repeat(' . $n . ',minmax(0,1fr))"' . ($ab ? ' data-sab-ab="' . esc_attr($ab['id']) . '" data-sab-abv="' . $ab['v'] . '" data-sab-abo="' . (int) $ab['o'] . '" data-sab-abi="' . (int) $ab['i'] . '"' : '') . ($abx !== '' ? ' data-sab-abx="' . $abx . '"' : '') . '>' . $html . '</div>';
        if ($ab && !self::ab_editor()) {   // Besucher und Crawler: nur der Block der heutigen Variante liegt offen (mit Link), der andere inaktiv in <template>
            if (($ab['i'] - 1) !== self::ab_tagesvariante(2)) { $blk = '<template data-sab-abt="' . (int) $ab['o'] . '">' . $blk . '</template>'; }
            return $ab['i'] === 2 ? $blk . self::ab_skript($ab) : $blk;
        }
        if ($ab && $ab['i'] === 2) { return self::ab_zwischenstand($ab) . $blk . self::ab_skript($ab); }
        return $blk;
    }

    /** [amz_karte asin="…" land="es" titel="" ebay_host/campid/suche/customid="…" text="Ver en Amazon" ebay_text="o en eBay"] */
    /** eBay-Modul erst bei Gebrauch laden: Seiten ohne eBay-Karte lesen die Datei nie. */
    public static function ebay_laden(): bool {
        if (class_exists('SAB_Ebay', false)) { return true; }
        $f = dirname(SAB_PLUGIN_DATEI) . '/ebay/ebay.php';
        if (!is_file($f)) { return false; }
        require_once $f; return class_exists('SAB_Ebay', false);
    }
    public static function sc_ebay_karte($a, $inhalt = ''): string { return self::ebay_laden() ? SAB_Ebay::karte($a) : ''; }
    public static function ebay_cron(): void { if (self::ebay_laden()) { SAB_Ebay::auffrischen(); } }
    /** Das Karten-Stylesheet auch für Karten aus Modulen einschalten. */
    public static function karten_css_an(): void { self::$genutzt = true; self::$karten = true; }

    public static function sc_karte($a, $inhalt = ''): string {
        $a = shortcode_atts(['asin' => '', 'land' => '', 'titel' => '', 'text' => '', 'ebay' => '', 'host' => '', 'campid' => '', 'suche' => '', 'customid' => '', 'ebay_text' => '', 'tag' => '', 'stil' => '', 'eigenbild' => '', 'etikett' => '', 'rez' => '', 'rez_text' => ''], $a);
        $orig = self::asin($a['asin']); $asin = self::getauscht($orig); $land = self::land($a['land']);
        if (strlen($asin) !== 10) { return ''; }
        self::$genutzt = true; self::$karten = true;
        if (!self::$ab_in && !self::$ab_ctx && ($ez = self::ab_einzel($orig))) { $eh = self::ab_einzel_html($a, $ez); if ($eh !== '') { return $eh; } }
        if (!self::$ab_in && !self::$ab_ctx && $a['stil'] === 'einzel' && ($et = self::etikett_test($asin))) { $eh = self::etikett_html($a, $et); if ($eh !== '') { return $eh; } }
        $p = self::produkt($asin, $land);
        // dein Titel aus dem Artikel bleibt stehen; nach einem Austausch kommt der Kurzname des neuen Produkts
        $titel = ($asin === $orig && trim((string) $a['titel']) !== '') ? esc_html(trim((string) $a['titel'])) : self::sc_titel(['asin' => $asin, 'land' => $land, 'kurz' => 70], '');
        if ($asin === $orig && trim((string) $a['titel']) === '' && !isset(self::produkte()[$asin])) { $tk = self::kurztitel(html_entity_decode($titel, ENT_QUOTES, 'UTF-8')); if ($tk !== '') { $titel = esc_html($tk); } }   // nie der lange Amazon-Titel
        $eb = self::eigenbild_url(trim((string) $a['eigenbild']) !== '' ? (string) $a['eigenbild'] : (string) (self::eigenbilder()[$asin] ?? ''));
        if ($eb !== '') {   // eigenes Produktbild (Mediathek-ID, Adresse oder Liste „ASIN | Adresse“ in den Einstellungen) statt Amazon-Bild; der Link bleibt der Amazon-Affiliate-Link
            $lk0 = self::sc_link(['asin' => $asin, 'land' => $land, 'class' => 'sab-bild', 'tag' => $a['tag']], 'x');
            $bild = preg_match('#^(<a\b[^>]*>).*</a>$#s', $lk0, $ob) ? $ob[1] . '<img src="' . esc_url($eb) . '" alt="' . esc_attr(strip_tags(html_entity_decode($titel, ENT_QUOTES, 'UTF-8'))) . '" loading="lazy" decoding="async" style="height:auto"></a>' : self::bild_fehlt($asin, 'Karte');
        } else {
        $bild = self::brauchbar($p) ? self::sc_bild(['asin' => $asin, 'land' => $land, 'tag' => $a['tag']], '') : self::bild_fehlt($asin, 'Karte');   // nie still ohne Bild: Platzhalter, für Redakteure rot, und Eintrag in der Warnliste
        }
        $btn = self::sc_link(['asin' => $asin, 'land' => $land, 'class' => 'sab-karte-btn', 'tag' => $a['tag']], $a['text'] !== '' ? $a['text'] : (self::BUTTON_TEXT[$land] ?? self::BUTTON_TEXT['de']));
        if ($a['text'] !== '' && $a['rez'] === '' && preg_match(self::REZ_TEXT_RE, (string) $a['text']) && strpos($rzb = self::sc_rezension(['asin' => $asin, 'land' => $land, 'class' => 'sab-karte-btn'], (string) $a['text']), '<a ') === 0) { $btn = $rzb; if (preg_match('#\bhref="([^"]*)"#', $rzb, $rh_)) { $bild = preg_replace('#\bhref="[^"]*"#', 'href="' . $rh_[1] . '"', $bild, 1); } }   // Karte „Rezensionen bei Amazon“ (Produkt, von dem abgeraten wird): der Knopf führt zu den Rezensionen, nicht zum Produkt
        $ebay = $a['ebay'] !== '' || $a['campid'] !== '' ? self::sc_ebay(['asin' => $orig, 'land' => $land, 'host' => $a['host'], 'campid' => $a['campid'], 'suche' => $a['suche'], 'customid' => $a['customid']], $a['ebay_text'] !== '' ? $a['ebay_text'] : 'eBay') : '';
        if ($ebay !== '') { $ebay = str_replace('<a ', '<a class="sab-karte-ebay" ', $ebay); }
        if ($a['rez'] !== '') {   // Link zu den Rezensionen des Produkts bei Amazon (Partner-ID des Landes), klein neben dem eBay-Link
            $rz = self::sc_rezension(['asin' => $asin, 'land' => $land], trim((string) $a['rez_text']) !== '' ? (string) $a['rez_text'] : 'Rezensionen');
            if (strpos($rz, '<a ') === 0) { $ebay .= ($ebay !== '' ? ' ' : '') . str_replace('<a ', '<a class="sab-karte-ebay sab-karte-rez" ', $rz); }
        }
        $tt = $titel !== '' ? '<div class="sab-karte-titel">' . $titel . '</div>' : '';
        $kd = self::kd_opt(); $kc = $kd ? ' sab-kd-' . $kd['stil'] : ''; $ex = '';
        if ($kd && self::brauchbar($p)) {   // Preis und Verfügbarkeit nur aus der Amazon-Abfrage (höchstens 1 Tag alt), mit Stand und Hinweis; Bewertungen werden nie angezeigt
            if ($kd['preis'] && !empty($p['preis'])) { $ex .= '<div class="sab-karte-preis">' . esc_html((string) $p['preis']) . '<small>Stand ' . esc_html(date_i18n('d.m.Y', (int) ($p['ts'] ?? time()))) . ', Preis kann sich ändern</small></div>'; }
            if ($kd['daten']) { $ex .= '<div class="sab-karte-daten">✓ Lieferbar bei Amazon</div>'; }
        }
        if ($a['stil'] === 'einzel' && preg_match('#^(<a\b[^>]*\bclass="sab-bild[^"]*"[^>]*>)(.*)</a>$#s', $bild, $mb)) {   // Einzelprodukt-Karte: Titel über dem Bild, darunter „Klick auf das Bild zum Angebot bei Amazon“, alles EIN Link
            $et = self::EINZEL_TEXT[$land] ?? self::EINZEL_TEXT['de'];
            $cta = '<span class="sab-karte-cta">' . esc_html($et[0]) . (preg_match("/['’]$/u", $et[0]) ? '' : ' ') . '<span class="sab-karte-cta-l">' . esc_html($a['text'] !== '' ? $a['text'] : $et[1]) . '</span></span>';
            return '<div class="sab-karte sab-karte-einzel' . $kc . '">' . ($a['etikett'] !== '' ? '<span class="sab-etikett">' . esc_html((string) $a['etikett']) . '</span>' : '') . $mb[1] . $tt . $mb[2] . $ex . $cta . '</a>' . $ebay . self::klickrate_kreis($asin) . '</div>';
        }
        // Bild, Titel und Button sind EIN Link (für Crawler zählt das als ein Affiliate-Link); data-sab-asin/-slot/-var bleiben für Statistik und Austausch am Link
        if (preg_match('#^(<a\b[^>]*\bclass="sab-bild[^"]*"[^>]*>)(.*)</a>$#s', $bild, $mb) && preg_match('#^<a\b[^>]*>(.*)</a>$#s', $btn, $mt)) {
            return '<div class="sab-karte' . $kc . '">' . $mb[1] . $mb[2] . $tt . $ex . '<span class="sab-karte-btn">' . $mt[1] . '</span></a>' . $ebay . self::klickrate_kreis($asin) . '</div>';
        }
        return '<div class="sab-karte' . $kc . '">' . $bild . $tt . $ex . $btn . $ebay . self::klickrate_kreis($asin) . '</div>';
    }

    /** Obere Leiste (Backend und angemeldet im Frontend): Einkaufswagen-Symbol ohne Text, führt direkt zu den Einstellungen des Plugins. */
    public static function leisten_symbol($bar): void {
        if (!is_object($bar) || !current_user_can('manage_options')) { return; }
        $bar->add_node(['id' => 'sab-leiste', 'title' => '<span class="ab-icon" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html(self::NAME) . '</span>', 'href' => admin_url('admin.php?page=sab'), 'meta' => ['title' => self::NAME . ' – Einstellungen']]);
        if (self::statistik_symbol()) {
            $bar->add_node(['id' => 'sab-statistik', 'title' => '<span class="ab-icon" aria-hidden="true"></span><span class="screen-reader-text">Statistik</span>', 'href' => admin_url('tools.php?page=mini-statistik'), 'meta' => ['title' => 'Statistik']]);
        }
        if (!is_admin() && get_option('sab_heat', '1') !== '0' && !self::heat_bei_statistik()) {   // Heatmap der gerade offenen Seite ein-/ausblenden (übernimmt die 1AB-Test-Statistik ab 0.63)
            $an = isset($_GET['sab_heat']);
            $url = $an ? remove_query_arg('sab_heat') : add_query_arg('sab_heat', '1');
            $bar->add_node(['id' => 'sab-heat', 'parent' => 'sab-leiste', 'title' => $an ? 'Heatmap ausblenden' : 'Heatmap dieser Seite zeigen', 'href' => $url]);
        }
    }

    /** Statistik-Symbol in der oberen Leiste: Standard aus, weil die 1AB-Test-Statistik ihr eigenes Symbol hat; per Option sab_leiste_statistik (1 = an) einschaltbar. */
    public static function statistik_symbol(): bool {
        $o = get_option('sab_leiste_statistik', '');
        if ($o !== '' && $o !== false) { return (string) $o === '1'; }
        return false;   // bis 0.99.26 auf Schneckenhilfe an; doppelt zum Symbol der Statistik
    }

    /**
     * Heatmap umgezogen (ab 0.94): Ist die 1AB-Test-Statistik ab 0.63 aktiv und erfasst sie die Heatmap, macht sie Erfassung und Anzeige.
     * Dann erfasst dieses Plugin nichts mehr und blendet seine Heatmap-Ansicht aus. Sonst bleibt alles wie bisher.
     * Beide nutzen dieselbe Tabelle ({prefix}sab_heat) und denselben Schalter (sab_heat): es gehen keine Daten verloren.
     * Die Prüfung läuft erst beim Seitenaufbau (nach dem Laden aller Plugins), daher ist die Ladereihenfolge egal.
     */
    public static function heat_bei_statistik(): bool {
        return class_exists('Mini_Statistik_Heatmap') && method_exists('Mini_Statistik_Heatmap', 'aktiv') && (bool) Mini_Statistik_Heatmap::aktiv();
    }

    /** Heatmap-Ansicht (nur Redaktion, nur mit ?sab_heat=1): färbt die Seite in 20 Streifen nach Verweildauer, setzt rote Punkte auf Klickstellen, Leiste mit Lesetiefe. */
    public static function heat_overlay(): void {
        if (self::heat_bei_statistik()) { return; }   // Anzeige macht die Statistik (versteht ?sab_heat=1 ebenfalls)
        if (!isset($_GET['sab_heat']) || !function_exists('is_user_logged_in') || !is_user_logged_in() || !current_user_can('edit_posts')) { return; }
        $u = esc_url_raw(rest_url('sab/v1/heat')); $nonce = wp_create_nonce('wp_rest');
        echo '<script>(function(){var U=' . wp_json_encode($u) . ',N=' . wp_json_encode($nonce) . ',P=location.pathname,dev="",box=null,pan=null;'
           . 'function dh(){return Math.max(document.documentElement.scrollHeight,document.body.scrollHeight)}'
           . 'function go(){fetch(U+"?pfad="+encodeURIComponent(P)+(dev?"&dev="+dev:""),{headers:{"X-WP-Nonce":N},credentials:"same-origin"}).then(function(r){return r.json()}).then(draw)}'
           . 'function draw(d){if(box)box.remove();var H=dh(),W=document.documentElement.clientWidth,mx=Math.max.apply(null,d.z.concat([1]));'
           . 'box=document.createElement("div");box.style.cssText="position:absolute;left:0;top:0;width:"+W+"px;height:"+H+"px;pointer-events:none;z-index:99990";'
           . 'd.z.forEach(function(z,i){var t=z/mx,b=document.createElement("div");b.style.cssText="position:absolute;left:0;right:0;top:"+(i*5)+"%;height:5%;background:hsla("+Math.round(220-t*220)+",90%,50%,"+(0.12+t*0.3)+");border-top:1px dashed rgba(0,0,0,.15)";'
           . 'b.innerHTML="<span style=\"position:absolute;right:6px;top:2px;background:rgba(0,0,0,.72);color:#fff;font:12px/1.3 sans-serif;padding:2px 6px;border-radius:3px\">"+Math.round((d.r[i]||0)*100)+" % erreichen · Ø "+z.toFixed(1).replace(".",",")+" s</span>";box.appendChild(b)});'
           . 'var km=Math.max.apply(null,d.k.map(function(k){return k[2]}).concat([1]));'
           . 'd.k.forEach(function(k){var s=10+Math.round(24*k[2]/km),c=document.createElement("div");c.style.cssText="position:absolute;border-radius:50%;background:rgba(220,0,0,.45);box-shadow:0 0 8px rgba(220,0,0,.6);width:"+s+"px;height:"+s+"px;left:calc("+(k[0]*5+2.5)+"% - "+s/2+"px);top:calc("+(k[1]*2+1)+"% - "+s/2+"px)";c.title=k[2]+" Klick(s)";box.appendChild(c)});'
           . 'document.body.appendChild(box);'
           . 'if(!pan){pan=document.createElement("div");pan.style.cssText="position:fixed;right:12px;bottom:12px;z-index:99991;background:#fff;color:#111;font:13px/1.4 sans-serif;padding:10px 12px;border-radius:8px;box-shadow:0 2px 12px rgba(0,0,0,.3);max-width:260px";document.body.appendChild(pan)}'
           . 'pan.innerHTML="<b>Heatmap</b> · "+d.v+" Aufrufe (90 Tage)<br>Streifen: blau = kurz, rot = lange gelesen. Punkte: Klicks.<br>"+["","d","m"].map(function(x,i){return "<a href=\"#\" data-d=\""+x+"\" style=\"margin-right:8px;"+(dev===x?"font-weight:700":"")+"\">"+["Alle","Desktop","Handy"][i]+"</a>"}).join("")+(d.v<30?"<br><i>Noch wenige Daten.</i>":"");'
           . 'pan.querySelectorAll("a").forEach(function(a){a.onclick=function(e){e.preventDefault();dev=a.getAttribute("data-d");go()}})}'
           . 'addEventListener("load",go);})();</script>';
    }

    public static function leisten_css(): void {
        if (!function_exists('is_admin_bar_showing') || !is_admin_bar_showing()) { return; }
        echo '<style id="sab-leiste-css">#wpadminbar #wp-admin-bar-sab-leiste .ab-icon:before{font-family:dashicons!important;content:"\f174";top:2px}#wpadminbar #wp-admin-bar-sab-statistik .ab-icon:before{font-family:dashicons!important;content:"\\f185";top:2px}#wpadminbar #wp-admin-bar-sab-leiste .ab-item,#wpadminbar #wp-admin-bar-sab-statistik .ab-item{padding:0 8px}#wpadminbar #wp-admin-bar-snippets{display:none}</style>';
    }

    /** Klickraten für angemeldete Redakteure: je Produkt auf dieser Seite und über alle Seiten, dazu der Schnitt aller Platzierungen. Nur eine zwischengespeicherte Abfrage, Besucher bekommen nichts. */
    public static function klickraten(): array {
        static $d = null; if ($d !== null) { return $d; }
        $d = ['v' => 0, 'seite' => [], 'alle' => [], 'avg' => 0.0];
        global $wpdb;
        if (!function_exists('is_user_logged_in') || !is_user_logged_in() || !current_user_can('edit_posts') || !isset($wpdb) || !method_exists($wpdb, 'get_results') || !method_exists($wpdb, 'prepare')) { return $d; }
        $pfad = substr((string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), 0, 190);
        $von = gmdate('Y-m-d', time() - 90 * DAY_IN_SECONDS); $tk = self::klicktabelle(); $ts = self::seiten_tabelle();
        $g = get_transient('sab_kr_alle');
        if (!is_array($g)) {
            $g = ['alle' => [], 'avg' => 0.0]; $sc = 0; $sv = 0;
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT a.asin, SUM(a.c) c, SUM(s.v) v FROM (SELECT asin, pfad, COUNT(*) c FROM $tk WHERE ts >= %s AND asin <> 'STARTSEITE' GROUP BY asin, pfad) a JOIN (SELECT pfad, SUM(n) v FROM $ts WHERE tag >= %s GROUP BY pfad) s ON s.pfad = a.pfad GROUP BY a.asin", $von, $von), ARRAY_A) as $r) {
                $g['alle'][(string) $r['asin']] = (int) $r['v'] > 0 ? (int) $r['c'] / (int) $r['v'] : 0.0; $sc += (int) $r['c']; $sv += (int) $r['v'];
            }
            $g['avg'] = $sv > 0 ? $sc / $sv : 0.0; set_transient('sab_kr_alle', $g, HOUR_IN_SECONDS);
        }
        $d['alle'] = $g['alle']; $d['avg'] = (float) $g['avg'];
        $d['v'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(n),0) FROM $ts WHERE pfad = %s AND tag >= %s", $pfad, $von));
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT asin, COUNT(*) n, SUM(typ='bild') b FROM $tk WHERE pfad = %s AND ts >= %s GROUP BY asin", $pfad, $von), ARRAY_A) as $r) { $d['seite'][(string) $r['asin']] = [(int) $r['n'], (int) $r['b']]; }
        return $d;
    }

    /** Kleiner runder Kreis mit der Klickrate dieser Karte auf dieser Seite (nur für Redakteure); grün über, gelb im, rot unter dem Schnitt, grau bei zu wenig Aufrufen. */
    public static function klickrate_kreis(string $asin): string {
        $k = self::klickraten(); if (!$k['v'] && !$k['seite'] && !$k['alle']) { return ''; }
        self::$kr_gesetzt = true;
        $v = (int) $k['v']; $n = $k['seite'][$asin][0] ?? 0; $b = $k['seite'][$asin][1] ?? 0;
        $seit = self::karte_seit_fuer($asin);
        if ($seit !== '') { [$v, $n, $b] = self::karte_zahlen_seit($asin, $seit); }   // Produkt neu auf dieser Seite: nur zählen, seit es hier steht
        $rate = $v > 0 ? $n / $v : 0.0; $ref = $k['avg'];
        $kl = $v < 30 ? 'g' : ($ref <= 0 ? 'g' : ($rate >= $ref * 1.25 ? 'gr' : ($rate <= $ref * 0.75 ? 'r' : 'y')));
        $pz = fn(float $x): string => str_replace('.', ',', (string) round($x * 100, 1)) . ' %';
        $sd = $seit !== '' ? date('d.m.', (int) strtotime($seit . ' 00:00:00 UTC')) : '';
        $zr = $seit !== '' ? ' seit ' . $sd . ' (Produkt seit diesem Tag auf dieser Seite; was vorher gezählt wurde, gehörte zum alten Produkt und zählt nicht mit)' : ' in 90 Tagen';
        $tip = 'Klickrate dieser Karte auf dieser Seite: ' . $pz($rate) . ' (' . $n . ' Klicks bei ' . $v . ' Aufrufen' . $zr . '; davon Bild/Titel ' . $b . ', Knopf/Text ' . ($n - $b) . '). Über alle Seiten: ' . (isset($k['alle'][$asin]) ? $pz((float) $k['alle'][$asin]) : 'noch keine Daten') . '. Schnitt aller Karten: ' . $pz($ref) . '.' . ($v < 30 ? ' Noch zu wenige Aufrufe für eine Aussage.' : '');
        return '<span class="sab-kr sab-kr-' . $kl . '" title="' . esc_attr($tip) . '">' . esc_html($pz($rate)) . '</span><span class="sab-kr-n" title="Aufrufe dieser Seite mit Produkten und Klicks auf dieses Produkt, ' . ($seit !== '' ? 'seit das Produkt hier steht (' . esc_attr($sd) . ')' : '90 Tage') . '">' . esc_html(number_format($v, 0, ',', '.')) . ' Sichtungen' . ($seit !== '' ? ' seit ' . esc_html($sd) : '') . '<br>' . esc_html(number_format((int) $n, 0, ',', '.')) . ' Klicks</span>';
    }

    // ---------- Zählung je Karte neu starten, wenn ein anderes Produkt auf die Seite kommt ----------
    // Option sab_karte_seit: [Beitrags-ID => [ASIN => Tag (UTC), seit dem das Produkt dort steht]], ohne Zeitgrenze. Ohne Eintrag gilt wie bisher: 90 Tage.

    /** ASINs in einem Artikeltext (Platzhalter und feste Amazon-Links). */
    public static function seit_asins(string $c): array {
        $out = [];
        if (preg_match_all('#(?<![A-Za-z0-9])(B0[A-Za-z0-9]{8})(?![A-Za-z0-9])#i', $c, $m)) { $out = array_merge($out, $m[1]); }
        if (preg_match_all('#(?:\basins?=["\'][^"\']*?|/dp/|/gp/product/)([0-9]{9}[0-9Xx])(?![A-Za-z0-9])#i', $c, $m)) { $out = array_merge($out, $m[1]); }   // Bücher (ISBN-10) nur an eindeutigen Stellen
        return array_values(array_unique(array_map('strtoupper', $out)));
    }

    /** Artikel gespeichert (Editor oder Plugin-Austausch): neue Produkte bekommen „seit heute“, entfernte verlieren ihren Eintrag. */
    public static function karte_seit_beitrag($id, $nach, $vor): void {
        if (!is_object($nach) || !is_object($vor) || !in_array((string) ($nach->post_type ?? ''), ['post', 'page'], true)) { return; }
        $a0 = self::seit_asins((string) ($vor->post_content ?? '')); $a1 = self::seit_asins((string) ($nach->post_content ?? ''));
        $dazu = array_diff($a1, $a0); $weg = array_diff($a0, $a1);
        if (!$dazu && !$weg) { return; }
        $m = (array) get_option('sab_karte_seit', []); $id = (int) $id; $heute = gmdate('Y-m-d');
        foreach ($weg as $a) { unset($m[$id][$a]); }
        foreach ($dazu as $a) { $m[$id][$a] = $heute; $g = self::getauscht($a); if ($g !== $a) { $m[$id][$g] = $heute; } }   // angezeigt wird ggf. das Produkt aus der Austausch-Regel
        if (empty($m[$id])) { unset($m[$id]); }
        update_option('sab_karte_seit', $m, false); delete_transient('sab_kaum');
    }

    /** Austausch-Regeln geändert: auf allen Seiten mit dem alten Produkt beginnt die Zählung für das jetzt angezeigte neu. */
    public static function karte_seit_regeln($alt, $neu): void {
        $r0 = self::tausch_regeln_lesen((string) $alt); $r1 = self::tausch_regeln_lesen((string) $neu);
        $betroffen = [];
        foreach (array_unique(array_merge(array_keys($r0), array_keys($r1))) as $a) {
            if (($r0[$a] ?? '') === ($r1[$a] ?? '')) { continue; }
            $betroffen[$a] = array_values(array_filter([$a, $r0[$a] ?? '', $r1[$a] ?? '']));
        }
        if (!$betroffen) { return; }
        $m = (array) get_option('sab_karte_seit', []); $heute = gmdate('Y-m-d');
        foreach (self::fundstellen(array_keys($betroffen)) as $a => $posts) {
            foreach (array_keys((array) $posts) as $pid) { foreach ($betroffen[$a] ?? [] as $x) { $m[(int) $pid][$x] = $heute; } }
        }
        update_option('sab_karte_seit', $m, false); delete_transient('sab_kaum');
    }

    /** Erster Tag mit Seitenaufrufen im Zähler (davor gibt es keine Sichtungen, nur Klicks). */
    public static function zaehl_start(): string {
        global $wpdb;
        $d = isset($wpdb) && method_exists($wpdb, 'get_var') ? (string) $wpdb->get_var('SELECT MIN(tag) FROM ' . self::seiten_tabelle()) : '';
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : gmdate('Y-m-d');
    }

    /** Ab welchem Tag ein Produkt ununterbrochen im Artikel steht, aus dem Versionsverlauf (Revisionen). '' = nicht sicher feststellbar. */
    public static function seit_aus_verlauf(string $asin, array $versionen, string $veroeffentlicht, bool $geaendert): string {
        // $versionen: [[Tag, Inhalt], …] neueste zuerst
        $d = '';
        foreach ($versionen as [$tag, $inhalt]) {
            if (!in_array($asin, self::seit_asins((string) $inhalt), true)) { return $d; }   // hier fehlte es noch: ab der nächsten Version steht es drin
            $d = (string) $tag;
        }
        if (!$versionen) { return $geaendert ? '' : $veroeffentlicht; }   // nie geändert: steht seit der Veröffentlichung drin
        return $veroeffentlicht !== '' && $veroeffentlicht < $d ? $veroeffentlicht : $d;   // in allen Versionen enthalten: seit der Veröffentlichung
    }

    /**
     * Startdatum für jede Karte setzen, die noch keins hat. $heute = true: alle Karten beginnen heute neu (Knopf „neu starten“).
     * Sonst aus dem Versionsverlauf des Artikels und dem Austausch-Protokoll, nie früher als der Beginn der Aufrufzählung.
     */
    public static function karte_seit_ermitteln(bool $heute = false): int {
        global $wpdb;
        if (!isset($wpdb)) { return 0; }
        if (function_exists('set_time_limit')) { @set_time_limit(300); }
        $start = $heute ? gmdate('Y-m-d') : self::zaehl_start();
        $m = $heute ? [] : (array) get_option('sab_karte_seit', []);
        $regel_tag = [];   // angezeigtes Produkt einer Austausch-Regel => Tag der Regel (aus dem Auto-Austausch-Protokoll)
        foreach ((array) get_option('sab_auto_log', []) as $l) { if (!empty($l['neu']) && !empty($l['ts'])) { $regel_tag[(string) $l['neu']] = gmdate('Y-m-d', (int) $l['ts']); } }
        $rows = (array) $wpdb->get_results("SELECT ID, post_date_gmt, post_modified_gmt, post_content FROM {$wpdb->posts} WHERE post_status='publish' AND post_type IN ('post','page') AND (post_content LIKE '%amazon.%' OR post_content LIKE '%[amz\\_%' OR post_content LIKE '%[aawp%' OR post_content LIKE '%[amazon %' OR post_content LIKE '%amzn.%')", ARRAY_A);
        $n = 0;
        foreach ($rows as $r) {
            $pid = (int) $r['ID']; $asins = self::seit_asins((string) $r['post_content']);
            if (!$asins) { continue; }
            $versionen = null;
            foreach ($asins as $a) {
                $zeige = self::getauscht($a);
                if (!$heute && isset($m[$pid][$zeige])) { continue; }
                if ($heute) { $d = $start; }
                else {
                    if ($versionen === null) {
                        $versionen = [[substr((string) $r['post_modified_gmt'], 0, 10), (string) $r['post_content']]];
                        if (function_exists('wp_get_post_revisions')) { foreach (array_slice((array) wp_get_post_revisions($pid, ['order' => 'DESC', 'orderby' => 'date ID', 'check_enabled' => false]), 0, 300) as $rv) { $versionen[] = [substr((string) $rv->post_date_gmt, 0, 10), (string) $rv->post_content]; } }
                    }
                    $nur_aktuell = count($versionen) === 1;
                    $d = self::seit_aus_verlauf($a, $nur_aktuell ? [] : $versionen, substr((string) $r['post_date_gmt'], 0, 10), (string) $r['post_modified_gmt'] !== (string) $r['post_date_gmt']);
                    if ($zeige !== $a) { $d = max($d, $regel_tag[$zeige] ?? $start); }   // durch Regel ersetzt: frühestens ab der Regel (unbekannt: Zählbeginn)
                    if ($d === '' || $d < $start) { $d = $start; }   // unbekannt oder vor dem Zählbeginn: ab Zählbeginn
                }
                $m[$pid][$zeige] = $d; if ($zeige !== $a && !isset($m[$pid][$a])) { $m[$pid][$a] = $d; }
                $n++;
            }
        }
        update_option('sab_karte_seit', $m, false); delete_transient('sab_kaum');
        update_option('sab_karte_seit_v', '1', false);
        return $n;
    }

    const KAUM_RATE = 1000;   // Warnung, wenn weniger als 1 Klick auf so viele Sichtungen kommt (Shogen 27.11.: erst mal 1:1000)
    const KAUM_MIN = 3000;    // erst ab so vielen Sichtungen seit dem Einsetzen urteilen (vorher ist 0 oder 1 Klick noch Zufall)

    

    

    /** Tag, seit dem dieses Produkt auf der gerade angezeigten Seite steht; leer = unbekannt (stand schon vor 0.93.3 dort, dann zählen wie bisher 90 Tage). */
    public static function karte_seit_fuer(string $asin): string {
        $pid = function_exists('get_queried_object_id') ? (int) get_queried_object_id() : 0;
        if ($pid <= 0) { return ''; }
        $m = (array) get_option('sab_karte_seit', []);
        $d = (string) ($m[$pid][$asin] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) { return ''; }   // ohne Zeitgrenze: gezählt wird, solange das Produkt hier steht (Messdaten werden standardmäßig nie gelöscht)
        return $d;
    }

    /** Aufrufe dieser Seite und Klicks auf dieses Produkt hier ab einem Tag: [Aufrufe, Klicks, davon Bild/Titel]. Nur für Redakteure. */
    public static function karte_zahlen_seit(string $asin, string $seit): array {
        global $wpdb;
        if (!isset($wpdb) || !method_exists($wpdb, 'prepare')) { return [0, 0, 0]; }
        $pfad = substr((string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), 0, 190);
        static $v = [];
        if (!isset($v[$seit])) { $v[$seit] = (int) $wpdb->get_var($wpdb->prepare('SELECT COALESCE(SUM(n),0) FROM ' . self::seiten_tabelle() . ' WHERE pfad = %s AND tag >= %s', $pfad, $seit)); }
        $r = (array) $wpdb->get_row($wpdb->prepare('SELECT COUNT(*) n, SUM(typ=\'bild\') b FROM ' . self::klicktabelle() . ' WHERE pfad = %s AND asin = %s AND ts >= %s', $pfad, $asin, $seit . ' 00:00:00'), ARRAY_A);
        return [$v[$seit], (int) ($r['n'] ?? 0), (int) ($r['b'] ?? 0)];
    }

    /** Eigene Produktbilder: Zeilen „ASIN | Mediathek-ID oder Bildadresse“ => [ASIN => Wert]. */
    public static function eigenbilder(): array {
        $out = [];
        foreach (preg_split('/\R/', (string) get_option('sab_eigenbilder', '')) as $z) {
            $t = array_map('trim', explode('|', $z, 2));
            if (($t[0] ?? '') !== '' && self::asin($t[0]) && ($t[1] ?? '') !== '') { $out[self::asin($t[0])] = $t[1]; }
        }
        return $out;
    }

    /** Mediathek-ID oder Adresse zur Bildadresse; nur http(s)-Bilder. */
    public static function eigenbild_url(string $v): string {
        $v = trim($v); if ($v === '') { return ''; }
        if (preg_match('/^\d+$/', $v)) { $u = function_exists('wp_get_attachment_image_url') ? wp_get_attachment_image_url((int) $v, 'large') : ''; return $u ? (string) $u : ''; }
        return preg_match('#^https?://[^\s"<>]+$#i', $v) ? $v : '';
    }

    /** Sichtbarer eBay-Linktext ohne „suchen“ (auch in alten Beiträgen): „oder bei eBay suchen“ wird „Bei eBay vergleichen“, ebenso ES/FR/EN/IT. Nur der Text, Link und Kennungen bleiben. */
    public static function ebay_ohne_suchen(string $t): string {
        if ($t === '') { return $t; }
        $m = ['/\bsuchen\b|\bsuche\b/iu' => 'Bei eBay vergleichen', '/\bbuscar\b|\bbusca\b/iu' => 'Comparar en eBay', '/\bchercher\b|\bcherche\b/iu' => 'Comparer sur eBay', '/\bsearch(?:ing)?\b/iu' => 'Compare on eBay', '/\bcercare\b|\bcerca\b/iu' => 'Confronta su eBay'];
        foreach ($m as $re => $neu) { if (preg_match($re, $t)) { return $neu; } }
        return $t;
    }

    /** [amz_ebay asin="…" host="www.ebay.es" campid="…" suche="…"]Text[/amz_ebay]: eBay-Suchlink; nach einem Austausch sucht er mit dem Namen des neuen Produkts. */
    public static function sc_ebay($a, $inhalt = ''): string {
        $a = shortcode_atts(['asin' => '', 'land' => '', 'host' => '', 'campid' => '', 'suche' => '', 'customid' => ''], $a);
        $orig = self::asin($a['asin']); $asin = self::getauscht($orig);
        $suche = trim((string) $a['suche']);
        if ($asin !== $orig || $suche === '') {
            $suche = trim((string) (self::produkte()[$asin] ?? ''));
            if ($suche === '') { $p = self::produkt($asin, self::land($a['land'])); $suche = trim(mb_substr((string) ($p['titel'] ?? ''), 0, 60)); }
        }
        $inhalt = self::ebay_ohne_suchen((string) $inhalt);   // sichtbarer Linktext nie mit „suchen“: „Bei eBay vergleichen“
        if ($suche === '') { return esc_html((string) $inhalt); }
        $standard = ['de' => 'www.ebay.de', 'es' => 'www.ebay.es', 'fr' => 'www.ebay.fr', 'it' => 'www.ebay.it', 'co.uk' => 'www.ebay.co.uk', 'com' => 'www.ebay.com', 'ca' => 'www.ebay.ca', 'com.au' => 'www.ebay.com.au'][self::land($a['land'])] ?? 'www.ebay.es';   // ohne Angabe: eBay-Seite des Landes dieser Webseite
        $host = preg_match('/^(?:www\.)?ebay\.[a-z.]+$/i', (string) $a['host']) ? $a['host'] : $standard;
        $q = ['_nkw' => $suche, 'mkcid' => 1, 'mkevt' => 1, 'toolid' => 10001];
        $camp = $a['campid'] !== '' ? $a['campid'] : (preg_split('/[\s|=,]+/', trim((string) get_option('sab_ebay_ids', '')))[0] ?? '');
        if (preg_replace('/\D/', '', (string) $camp) !== '') { $q['campid'] = preg_replace('/\D/', '', (string) $camp); }
        if ($a['customid'] !== '') { $q['customid'] = preg_replace('/[^A-Za-z0-9_-]/', '', $a['customid']); }
        return '<a href="' . esc_url('https://' . $host . '/sch/i.html?' . http_build_query($q)) . '" target="_blank" rel="nofollow sponsored noopener">' . esc_html((string) ($inhalt !== '' ? $inhalt : 'eBay')) . '</a>';
    }

    /** Für angemeldete Redakteure: ein totes Produkt (Amazon kennt es nicht mehr) bleibt im Text auffindbar, der Link „Stelle ansehen“ im Umbau-Reiter springt dorthin. */
    public static function weg_marker(string $asin, string $html): string {
        if (!function_exists('is_user_logged_in') || !is_user_logged_in() || !current_user_can('edit_posts')) { return $html; }
        return '<span data-sab-weg="' . esc_attr($asin) . '" data-sab-asin="' . esc_attr($asin) . '" title="Amazon kennt dieses Produkt nicht mehr">' . $html . '</span>';
    }

    


    // ---------- Produkt an einer Stelle im Artikel tauschen (nur für angemeldete Redakteure, im Frontend) ----------

    const ORD_TAGS = ['amz_produkt', 'amz_bild', 'amz_link', 'amz_karte', 'aawp', 'amazon'];
    public static $ord = 0;
    public static $ord_stack = [];

    public static function ord_aktiv(): bool {
        return function_exists('is_user_logged_in') && is_user_logged_in() && current_user_can('edit_posts') && is_singular() && in_the_loop() && is_main_query();
    }

    public static function ord_reset($c) { self::$ord = 0; self::$ord_stack = []; return $c; }

    public static function ord_pre($r, $tag, $attr, $m) {
        if (in_array($tag, self::ORD_TAGS, true) && !self::$ord_aus && self::ord_aktiv()) { self::$ord++; self::$ord_stack[] = self::$ord; }
        return $r;
    }

    /** Alte Einzelbausteine ([amz_bild], [amz_produkt]) bekommen für angemeldete Redakteure ebenfalls den Klickraten-Kreis (Karten haben ihn schon, dort wird nicht doppelt gesetzt, weil sie die Bausteine direkt aufrufen). */
    public static function kreis_post($out, $tag, $attr, $m) {
        if (($tag !== 'amz_bild' && $tag !== 'amz_produkt') || (string) $out === '' || !is_array($attr)) { return $out; }
        $asin = self::getauscht(self::asin((string) ($attr['asin'] ?? '')));
        if (strlen($asin) !== 10) { return $out; }
        $k = self::klickrate_kreis($asin);
        return $k === '' ? $out : '<span class="sab-kr-w" style="position:relative;display:' . ($tag === 'amz_bild' ? 'inline-block' : 'block') . ';max-width:100%">' . $out . $k . '</span>';
    }

    public static function ord_post($out, $tag, $attr, $m) {
        if (!in_array($tag, self::ORD_TAGS, true) || self::$ord_aus || !self::$ord_stack) { return $out; }
        $n = array_pop(self::$ord_stack);
        return str_replace('data-sab-asin="', 'data-sab-ord="' . (int) $n . '" data-sab-asin="', (string) $out);
    }

    // ---------- Besucherland im Browser erkennen (Zeitzone + Browsersprache, keine IP, kein Cookie, keine Übertragung) ----------

    /** Vorgabe-IDs für Slughelp (aus dem bisherigen Seiten-Skript); auf anderen Seiten leer, dort zählen nur die eigenen Partner-IDs. */
    /** Vorbelegte Partner-IDs der Slughelp-Seite (nur dort); fehlt in den Einstellungen ein Land, gilt diese ID. */
    public static function slughelp_ids(): array {
        if (function_exists('home_url') && stripos((string) home_url(), 'slughelp') !== false) {
            return ['co.uk' => 'schnectest08-21', 'com' => 'sh04a0-20', 'ca' => 'sh09cc-20', 'com.au' => 'slughelp00-22', 'de' => 'schnectest-21', 'fr' => 'schnectest03-21', 'it' => 'happy0be-21', 'es' => 'babosa-21'];
        }
        return [];
    }

    public static function geo_ids(): array {
        $vor = self::slughelp_ids();
        $out = [];
        foreach (array_merge($vor, self::tags()) as $l => $t) { if (preg_match('/^(co\.uk|com\.au|com|ca|de|fr|it|es)$/', (string) $l) && preg_match('/^[A-Za-z0-9\-]{3,40}$/', (string) $t)) { $out[(string) $l] = (string) $t; } }
        return $out;
    }

    public static function geo_skript(): void {
        if (get_option('sab_geo') !== '1' || (function_exists('is_admin') && is_admin()) || (function_exists('is_feed') && is_feed())) { return; }
        if (get_option('sab_geo_angem', '0') !== '1' && function_exists('is_user_logged_in') && is_user_logged_in()) { return; }   // Schalter „auch für Angemeldete“ (Standard aus): Angemeldete sehen und prüfen den Link, der im Artikel steht. Angemeldete werden nie aus dem Seiten-Cache bedient, Besucher bekommen weiter die Umleitung.
        $ids = self::geo_ids(); if (count($ids) < 2) { return; }
        $js = <<<'JS'
(function(){try{
var T=__T__;
function pick(tz,lang){var r=(String(lang||'').split('-')[1]||'').toUpperCase();
if(/^(Australia\/|Pacific\/Auckland|Pacific\/Chatham)/.test(tz))return 'com.au';
if(/^America\/(Toronto|Vancouver|Edmonton|Winnipeg|Halifax|St_Johns|Regina|Montreal|Moncton|Glace_Bay|Iqaluit|Whitehorse|Yellowknife|Cambridge_Bay|Rankin_Inlet|Resolute|Thunder_Bay|Nipigon|Dawson|Dawson_Creek|Fort_Nelson|Creston|Swift_Current|Goose_Bay|Atikokan|Blanc-Sablon|Inuvik|Pangnirtung|Rainy_River)$/.test(tz))return 'ca';
if(/^(America\/(New_York|Chicago|Denver|Los_Angeles|Phoenix|Anchorage|Detroit|Boise|Juneau|Sitka|Nome|Adak|Menominee|Yakutat|Metlakatla|Indiana\/.*|Kentucky\/.*|North_Dakota\/.*)|Pacific\/Honolulu)$/.test(tz))return 'com';
if(r==='CA'&&/^America\//.test(tz))return 'ca';
if(/^America\//.test(tz))return 'com';
if(/^Europe\/(London|Belfast|Dublin|Jersey|Guernsey|Isle_of_Man)$/.test(tz))return 'co.uk';
if(/^Europe\/(Berlin|Vienna|Zurich|Busingen)$/.test(tz))return 'de';
if(/^Europe\/Paris$/.test(tz))return 'fr';
if(/^Europe\/Rome$/.test(tz))return 'it';
if(/^(Europe\/Madrid|Atlantic\/Canary)$/.test(tz))return 'es';
var m={US:'com',CA:'ca',AU:'com.au',NZ:'com.au',GB:'co.uk',IE:'co.uk',DE:'de',AT:'de',CH:'de',FR:'fr',IT:'it',ES:'es',MX:'com',BR:'com',AR:'com',CL:'com',CO:'com',PE:'com',VE:'com',EC:'com',UY:'com',PY:'com',BO:'com',CR:'com',PA:'com',GT:'com',DO:'com'};
return m[r]||null}
function pre(a){var s='',n=a.previousSibling,l=0,B=/^(P|DIV|LI|TD|TH|TR|H[1-6]|UL|OL|TABLE|SECTION|ARTICLE|BR|FIGURE|BLOCKQUOTE)$/i;
while(n&&l<400){var x=null;if(n.nodeType===3)x=n.textContent;else if(n.nodeType===1&&!B.test(n.nodeName))x=n.textContent;if(x===null)break;s=x+s;l+=x.length;n=n.previousSibling}
s=s.replace(/\s+/g,' ').trim().replace(/[\s.!?:;,—–-]+$/,'');var q=s.split(/[.!?:;—]\s+/);s=(q[q.length-1]||'').trim();
var F=/^(here|hier|now|jetzt|there|dort|click|klick|link|ici|aqui|aquí|qui|on|at|bei|auf|via|amazon|offer|angebot|the|a|an|and|or|und|oder|der|die|das|ein|eine|el|la|le)$/i,w=s.split(' ');
while(w.length&&F.test(w[w.length-1].replace(/[^\wÀ-ɏ.]/g,'')))w.pop();s=w.join(' ');
var T=/\b(order|buy|get|find|purchase|shop|kaufen|kauf|bestellen|bestellst|findest|erhältst|erhaeltst|comprar|compras|encuentras|acheter|trouver|trouve|ordina|compra|trovi)\b/ig,m,e=-1,i0=0;while((m=T.exec(s))){e=m.index+m[0].length;i0=m.index}
if(e>=0&&e<s.length)s=s.slice(e).trim();else if(e>0&&i0>0)s=s.slice(0,i0).trim();else if(e<0){var z=s.split(' ');s=z.slice(-4).join(' ')}
return s.replace(/^(the|a|an|some|our|ein|eine|einen|den|die|das|frische|el|la|los|las|un|una|le|les|des)\s+/i,function(x){return /^(frische)\s/i.test(x)?x:''})}
function run(tz,lang){var w=pick(tz,lang);if(!w||!T[w])return 0;var n=0,all=document.querySelectorAll('a[href*="amazon."]');
for(var i=0;i<all.length;i++){var a=all[i],u;try{u=new URL(a.href)}catch(e){continue}
var h=u.hostname.match(/(?:^|\.)amazon\.(co\.uk|com\.au|com|ca|de|fr|it|es)$/);if(!h||h[1]===w)continue;
if(a.hasAttribute('data-sab-fix'))continue;var tag=u.searchParams.get('tag'),ok=false;for(var k in T){if(T[k]===tag)ok=true}if(!ok)continue;
if(/#customerReviews|\/product-reviews\//.test(a.href)){var rl=a.getAttribute('data-sab-l'),rm=null;if(rl){rl.split(',').forEach(function(x){var q=x.split(':');if(q[0]===w&&/^[A-Z0-9]{10}$/.test(q[1]||''))rm=q[1]})}if(!rm)continue;a.setAttribute('data-sab-z',w+':r');a.href='https://www.amazon.'+w+'/dp/'+rm+'?tag='+T[w]+'#customerReviews';n++;continue}
if(a.hasAttribute('data-sab-home')){a.setAttribute('data-sab-z',w+':h');a.href='https://www.amazon.'+w+'/?tag='+T[w];n++;continue}
var t=a.getAttribute('data-sab-t')||a.getAttribute('data-aawp-product-title')||a.getAttribute('title')||'';
if(!t){var sg=(u.pathname.split('/')[1]||'');if(!/^(dp|gp|product|s|exec|d|o|ref|stores|hz|b)$/i.test(sg)&&!/^[A-Z0-9]{10}$/.test(sg))t=sg.replace(/-/g,' ')}
if(!t)t=pre(a);t=t.replace(/[^\wÀ-ɏ ]+/g,' ').replace(/\s+/g,' ').trim().split(' ').slice(0,8).join(' ');if(!t)continue;
var ma=null,lm=a.getAttribute('data-sab-l');if(lm){lm.split(',').forEach(function(x){var q=x.split(':');if(q[0]===w&&/^[A-Z0-9]{10}$/.test(q[1]||''))ma=q[1]})}
a.setAttribute('data-sab-z',w+':'+(ma?'a':'s'));a.href=ma?'https://www.amazon.'+w+'/dp/'+ma+'?tag='+T[w]:'https://www.amazon.'+w+'/s?k='+encodeURIComponent(t)+'&tag='+T[w];
if(a.hasAttribute('data-aawp-tracking-id'))a.setAttribute('data-aawp-tracking-id',T[w]);n++}
return n}
window.sabGeoPick=pick;window.sabGeoRun=run;
function go(){try{var tz='';try{tz=Intl.DateTimeFormat().resolvedOptions().timeZone||''}catch(e){}
var l=(navigator.languages&&navigator.languages[0])||navigator.language||'';run(tz,l)}catch(e){}}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',go);else go();
}catch(e){}})();
JS;
        echo '<script>' . str_replace('__T__', wp_json_encode($ids), $js) . '</script>';
    }

    

    

    /** Produkttitel direkt an der Stelle: bei einer Einzelbox steht er vor dem Bildlink (Überschrift/Zeile), bei einer Tabellen-Box in der Zelle nach dem Bildlink. Leer, wenn nichts Brauchbares dasteht. */
    /** Nach titel_an_stelle(): lag die Stelle in einer Tabellen-/Spaltenzelle? */
    public static bool $tas_zelle = false;

    

    

    

    

    

    // ---------- Kartendesign ----------
    const KD_PRESETS = ['dezent' => ['Dezent', 'dezent', 0, 0], 'auffaellig' => ['Auffällig', 'auffaellig', 0, 0], 'dezent_preis' => ['Dezent mit Preis', 'dezent', 1, 0], 'auffaellig_preis' => ['Auffällig mit Preis', 'auffaellig', 1, 0], 'daten' => ['Mit Produktdaten', 'dezent', 1, 1]];
    const KD_FARBEN = ['Dezent' => ['#6b7f8c', '#7d8f6a', '#9a8878'], 'Mittel' => ['#2271b1', '#2e8b57', '#c26a00'], 'Auffällig' => ['#ff6a00', '#e0245e', '#7c3aed']];
    const KD_GIMMICKS = ['' => 'keins', '🐌' => 'Schnecke', '🦔' => 'Igel', '🐦' => 'Vogel', '🐭' => 'Maus', '🐛' => 'Raupe', '🐝' => 'Biene', '🦋' => 'Schmetterling', '🐸' => 'Frosch'];
    const KD_CSS = '.sab-karte{position:relative;border-radius:var(--kr,10px)}.sab-karte::before{content:var(--kg,none);position:absolute;top:-16px;right:var(--kgr,12px);left:var(--kgl,auto);font-size:28px;line-height:1;pointer-events:none}.sab-kd-dezent .sab-karte-btn{background:#fff;border:1px solid var(--kd);color:var(--kd)!important}.sab-kd-auffaellig{border:2px solid var(--kd);background:var(--kdh);box-shadow:0 4px 14px rgba(0,0,0,.12)}.sab-kd-auffaellig .sab-karte-btn{background:var(--kd);border-color:var(--kd);color:var(--kdt)!important}.sab-kd-auffaellig .sab-karte-titel{font-weight:700}.sab-karte-btn{border-radius:calc(var(--kr,10px) * .7)}.sab-karte-preis{font-weight:700;font-size:1.15em;color:#111}.sab-karte-preis small{display:block;font-weight:400;font-size:.62em;color:#666}.sab-karte-daten{font-size:.82em;color:#1a7f37}';

    /** @var array|null|false Zwischenspeicher je Aufruf (false = noch nicht gelesen) */
    public static $kd_cache = false;

    /** Gespeichertes Kartendesign oder null (dann bleibt die Karte wie bisher). */
    public static function kd_opt(): ?array {
        if (self::$kd_cache !== false) { return self::$kd_cache; }
        $o = &self::$kd_cache;
        $r = get_option('sab_kd'); if (!is_array($r) || empty($r['preset']) || !isset(self::KD_PRESETS[$r['preset']])) { return $o = null; }
        $pr = self::KD_PRESETS[$r['preset']];
        return $o = ['preset' => $r['preset'], 'stil' => $pr[1], 'preis' => (bool) $pr[2], 'daten' => (bool) $pr[3], 'farbe' => preg_match('/^#[0-9a-f]{6}$/i', (string) ($r['farbe'] ?? '')) ? strtolower($r['farbe']) : '#2271b1', 'ecken' => max(0, min(28, (int) ($r['ecken'] ?? 10))), 'gimmick' => isset(self::KD_GIMMICKS[(string) ($r['gimmick'] ?? '')]) ? (string) $r['gimmick'] : '', 'seite' => ($r['seite'] ?? 'r') === 'l' ? 'l' : 'r'];
    }

    /** Lesbare Textfarbe auf der Akzentfarbe. */
    public static function kd_textfarbe(string $hex): string {
        $r = hexdec(substr($hex, 1, 2)); $g = hexdec(substr($hex, 3, 2)); $b = hexdec(substr($hex, 5, 2));
        return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 150 ? '#1a1a1a' : '#ffffff';
    }

    /** CSS-Variablen des Designs (gelten für .sab-karte). */
    public static function kd_vars(array $o): string {
        return '--kd:' . $o['farbe'] . ';--kdh:' . $o['farbe'] . '18;--kdt:' . self::kd_textfarbe($o['farbe']) . ';--kr:' . (int) $o['ecken'] . 'px;'
            . ($o['gimmick'] !== '' ? '--kg:"' . $o['gimmick'] . '";' . ($o['seite'] === 'l' ? '--kgl:12px;--kgr:auto;' : '--kgr:12px;--kgl:auto;') : '');
    }

    

    

    

    

    

    /** Rohtext der getauschten Stelle vorher/nachher (zum Prüfen und zum Weitergeben, wenn etwas nicht aussieht wie vorher). */
    public static function kontrolle_code(int $pid, string $neu): array {
        foreach ((array) get_option('sab_kontrolle', []) as $e) { if (($e['art'] ?? '') === 'stelle' && (int) ($e['pid'] ?? 0) === $pid && (string) ($e['neu'] ?? '') === $neu && isset($e['nachher'])) { return ['vorher' => (string) $e['vorher'], 'nachher' => (string) $e['nachher']]; } }
        return [];
    }

    /** Kontrolleinträge einer Frontend-Tausch-Stelle (Artikel + neue ASIN) in der Kontrollliste. @return string[] Schlüssel */
    public static function kontrolle_stellen_ids(int $pid, string $neu): array {
        $out = [];
        foreach ((array) get_option('sab_kontrolle', []) as $id => $e) {
            if (($e['art'] ?? '') === 'stelle' && (int) ($e['pid'] ?? 0) === $pid && (string) ($e['neu'] ?? '') === $neu) { $out[] = (string) $id; }
            elseif (($e['art'] ?? '') !== 'stelle' && (string) ($e['neu'] ?? '') === $neu && in_array($pid, array_map('intval', array_column((array) ($e['stellen'] ?? []), 'pid')), true)) { $out[] = (string) $id; }   // Tausch aus dem Reiter Austausch (eigene ASIN/Link): gleiche Kontrolle an der Stelle
        }
        return $out;
    }

    /** Ist die Kontrolle ein Tausch aus dem Reiter (gilt für mehrere Artikel)? Dann gilt „Rückgängig“ für den ganzen Tausch. */
    public static function kontrolle_tab_id(int $pid, string $neu): string {
        $kk = (array) get_option('sab_kontrolle', []);
        foreach (self::kontrolle_stellen_ids($pid, $neu) as $id) { if (($kk[$id]['art'] ?? '') !== 'stelle') { return (string) $id; } }
        return '';
    }

    

    

    

    

    

    /** Kleiner Fortschrittsbalken mit Sekundenzähler, damit man bei langen Abläufen sieht, dass nichts hängt. JS-Funktion sabBalken(text) liefert die Funktion zum Entfernen. */
    public static function balken_js(): string {
        return <<<'JS'
function sabBalken(txt){var s=document.getElementById("sab-bal-css");if(!s){s=document.createElement("style");s.id="sab-bal-css";s.textContent="@keyframes sabbal{from{background-position:0 0}to{background-position:40px 0}}#sab-bal{position:fixed;left:50%;top:44px;transform:translateX(-50%);z-index:100001;background:#fff;color:#222;border:1px solid #c3c4c7;border-radius:8px;box-shadow:0 4px 18px rgba(0,0,0,.25);padding:10px 14px;font:600 13px/1.3 sans-serif;min-width:240px;max-width:90vw}#sab-bal i{display:block;height:6px;margin-top:8px;border-radius:4px;background:repeating-linear-gradient(45deg,#2271b1 0 10px,#72aee6 10px 20px);background-size:40px 100%;animation:sabbal .8s linear infinite}";document.head.appendChild(s)}var o=document.getElementById("sab-bal");if(o){o.remove()}var b=document.createElement("div");b.id="sab-bal";var l=document.createElement("span");b.appendChild(l);b.appendChild(document.createElement("i"));document.body.appendChild(b);var t0=Date.now(),bi=b.lastChild,av=0;try{av=parseFloat(localStorage.getItem("sabbal:"+txt))||0}catch(e){}function u(){var e=(Date.now()-t0)/1000;l.textContent=txt+" … "+Math.round(e)+" s. Es läuft, bitte warten."+(av>0?(e<av?" Noch etwa "+Math.max(1,Math.round(av-e))+" s.":" Dauert etwas länger als sonst."):"");if(av>0){bi.style.width=Math.min(95,Math.round(100*e/av))+"%"}}u();var iv=setInterval(u,500);return function(){clearInterval(iv);try{var d=(Date.now()-t0)/1000;localStorage.setItem("sabbal:"+txt,String(av>0?Math.round((av+d)/2*10)/10:Math.round(d*10)/10))}catch(e){}b.remove()}}
JS;
    }

    

    public static function stellen_skript(): void {
        if (!function_exists('is_user_logged_in') || !is_user_logged_in() || !current_user_can('edit_posts') || !is_singular()) { return; }
        $pid_ = (int) get_queried_object_id();
        $cfg = wp_json_encode(['u' => admin_url('admin-ajax.php'), 'n' => wp_create_nonce('sab_stelle'), 'p' => $pid_, 'um' => current_user_can('manage_options') ? admin_url('admin.php?page=sab-umbau&vorschau=' . $pid_ . '#sab-vorschau') : '', 'e' => $pid_ && current_user_can('edit_post', $pid_) ? admin_url('post.php?post=' . $pid_ . '&action=edit&sab_zeige=') : '', 'ko' => array_values(array_slice((array) get_option('sab_kurz_ok', []), -200))]);
        echo '<script>(function(){' . self::balken_js() . 'var C=' . $cfg . ';var seen={};var cur={nth:0,txt:""};'
           . 'function post(a,d,f){var X=sabBalken(a==="sab_stelle_tausch"?"Tausche":"Arbeitet");var fd=new FormData();fd.append("action",a);fd.append("n",C.n);fd.append("post",C.p);fd.append("nth",cur.nth);fd.append("txt",cur.txt);fd.append("kurz",cur.kurz||"");for(var k in d){fd.append(k,d[k])}fetch(C.u,{method:"POST",body:fd,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(r){X();f(r)}).catch(function(){X();f({success:false,data:"Verbindungsfehler"})})}'
           . 'function el(t,s,x){var e=document.createElement(t);if(s){e.style.cssText=s}if(x!==undefined){e.textContent=x}return e}'
           . '(function(){if(!/[?&]sab_neu=karte(&|$)/.test(location.search)){return}var b=el("div","position:fixed;left:50%;bottom:20px;transform:translateX(-50%);z-index:100001;background:#0f3d2e;color:#fff;padding:10px 14px;border-radius:12px;font:600 14px sans-serif;box-shadow:0 4px 18px rgba(0,0,0,.35);display:flex;gap:10px;align-items:center;max-width:94vw","✓ Karte eingebaut. Hat es nicht geklappt?");var u=el("button","background:#fff;color:#0f3d2e;border:0;border-radius:999px;padding:6px 14px;font:700 14px sans-serif;cursor:pointer","↩ Zurück, hat nicht geklappt");u.type="button";u.onclick=function(){u.disabled=true;u.textContent="Mache rückgängig …";post("sab_stelle_zurueck",{neu:""},function(r){if(r.success){location.href=location.pathname}else{u.disabled=false;u.textContent="↩ Zurück, hat nicht geklappt";alert(r.data||"Rückgängig geht hier nicht.")}})};var c=el("button","background:transparent;color:#fff;border:1px solid #fff;border-radius:999px;padding:5px 12px;font:600 13px sans-serif;cursor:pointer","OK");c.type="button";c.onclick=function(){b.remove();try{history.replaceState(null,"",location.pathname)}catch(e){}};b.appendChild(u);b.appendChild(c);document.body.appendChild(b)})();'
           . 'function oeffne(o,asin){var ov=el("div","position:fixed;inset:0;z-index:100000;background:rgba(0,0,0,.55);display:flex;align-items:flex-start;justify-content:center;padding:40px 12px;overflow:auto");'
           . 'var bx=el("div","box-sizing:border-box;background:#fff;color:#222;max-width:640px;width:100%;border-radius:10px;padding:18px;font:14px/1.4 sans-serif;box-shadow:0 8px 30px rgba(0,0,0,.4)");ov.appendChild(bx);'
           . 'ov.onclick=function(e){if(e.target===ov){ov.remove()}};document.body.appendChild(ov);'
           . 'bx.appendChild(el("h3","margin:0 0 6px;font-size:18px","Produkt an dieser Stelle tauschen"));var inf=el("p","margin:0 0 10px;color:#555","Lade Vorschläge …");bx.appendChild(inf);'
           . 'var lst=el("div","");bx.appendChild(lst);'
           . 'function tausche(neu){inf.textContent="Tausche …";post("sab_stelle_tausch",{ord:o,asin:asin,neu:neu},function(r){if(r.success){inf.textContent="Getauscht. Seite wird neu geladen, die Stelle ist markiert …";location.href=location.pathname+"?sab_zeige="+encodeURIComponent(r.data.neu)+"&sab_nr="+r.data.nr}else{inf.textContent="Nicht möglich: "+r.data;inf.style.color="#a00"}})}'
           . 'post("sab_stelle_kand",{ord:o,asin:asin},function(r){if(!r.success){inf.textContent=r.data;inf.style.color="#a00";return}'
           . 'inf.textContent="Jetzt: "+r.data.alt+". Nur diese Stelle im Artikel wird getauscht (mit Sicherung)."+(r.data.asin?"":" Der Kurzlink wird durch die Produktadresse der eingegebenen ASIN ersetzt.");var H="https://"+r.data.host,lk=function(t,u){var a=el("a","display:inline-block;margin:4px 12px 0 0;color:#2271b1",t);a.href=u;a.target="_blank";a.rel="noopener";return a};var ar=el("div","");if(r.data.asin){ar.appendChild(lk("Dieses Produkt bei Amazon ansehen ↗",H+"/dp/"+r.data.asin))}ar.appendChild(lk("Bei Amazon suchen: „"+(r.data.suche||r.data.alt)+"“ ↗",H+"/s?k="+encodeURIComponent(r.data.suche||r.data.alt)));inf.parentNode.insertBefore(ar,inf.nextSibling);'
           . 'r.data.liste.forEach(function(c){var row=el("div","display:flex;flex-wrap:wrap;gap:10px;align-items:center;padding:8px 0;border-top:1px solid #eee");'
           . 'if(c.img){var im=el("img","width:56px;height:56px;object-fit:contain;flex:none");im.src=c.img;row.appendChild(im)}'
           . 'var tx=el("div","flex:1;min-width:0");tx.appendChild(el("strong","",c.name||c.asin));tx.appendChild(el("div","font-size:12px;color:#555","Score "+(c.score===null?"?":c.score)+(c.preis?" · "+c.preis:"")+" · "+c.quelle+(c.ok?"":" · nicht lieferbar")));tx.appendChild(lk("bei Amazon ansehen ↗",H+"/dp/"+c.asin));row.appendChild(tx);'
           . 'var bt=el("button","padding:6px 12px;border:0;border-radius:6px;background:#2271b1;color:#fff;cursor:pointer;font-weight:600","Einsetzen");bt.onclick=function(){tausche(c.asin)};row.appendChild(bt);lst.appendChild(row)});'
           . 'if(!r.data.liste.length){lst.appendChild(el("p","","Keine passenden Vorschläge. Gib unten eine ASIN ein."))}'
           . 'var sw=el("div","padding-top:10px;margin-top:6px;border-top:1px solid #eee");sw.appendChild(el("strong","","Im Bestand suchen:"));var si=el("input","display:block;width:100%;box-sizing:border-box;margin-top:4px;padding:6px;border:1px solid #bbb;border-radius:6px");si.placeholder="Name, Stichwort oder ASIN, schon ab zwei Buchstaben";si.type="search";var so=el("div","");sw.appendChild(si);sw.appendChild(so);bx.appendChild(sw);'
           . 'function nz(x){return x.toLowerCase().replace(/(\d+(?:[.,]\d+)?)[\s-]*(volt|amperestunden?|ah|mah|watt|liter|kg|ml|cm|mm|v|w|l)(?![a-zäöüß])/g,function(a,n,u){var m={volt:"v",amperestunde:"ah",amperestunden:"ah",watt:"w",liter:"l"};return n+(m[u]||u)})}'
           . 'si.oninput=function(){var q=nz(si.value).trim().split(/\s+/).filter(Boolean);so.textContent="";if(!q.length||si.value.trim().length<2){return}var rs=[];(r.data.ps||[]).forEach(function(p){var h=nz(p[0]+" "+p[1]+" "+p[2]),c=0;q.forEach(function(w){if(h.indexOf(w)>=0){c++}});if(c&&p[0]!==asin){rs.push([c,p])}});'
           . 'rs.sort(function(a,b){return b[0]-a[0]||b[1][3]-a[1][3]});rs.slice(0,8).forEach(function(x){var p=x[1],row=el("div","display:flex;gap:8px;align-items:center;padding:5px 0;border-bottom:1px solid #f0f0f0");var tx=el("div","flex:1;min-width:0");tx.appendChild(el("strong","",p[1]||p[2]||p[0]));tx.appendChild(el("div","font-size:12px;color:#555",(p[3]>=0?"Score "+p[3]+" · ":"")+p[0]));tx.appendChild(lk("bei Amazon ansehen ↗",H+"/dp/"+p[0]));row.appendChild(tx);'
           . 'var bt=el("button","padding:6px 12px;border:0;border-radius:6px;background:#2271b1;color:#fff;cursor:pointer;font-weight:600","Einsetzen");bt.type="button";bt.onclick=function(){tausche(p[0])};row.appendChild(bt);so.appendChild(row)});if(!rs.length){so.appendChild(el("p","margin:6px 0;color:#555","Kein Treffer im Bestand."))}};'
           . 'var fr=el("div","display:flex;flex-wrap:wrap;gap:8px;align-items:center;padding:8px 0 10px;margin-bottom:6px;border-bottom:1px solid #eee;max-width:100%");var ip=el("input","flex:1 1 100%;min-width:0;box-sizing:border-box;padding:6px;border:1px solid #bbb;border-radius:6px");ip.placeholder="Eigene ASIN oder Amazon-Produktlink einfügen";var b2=el("button","padding:6px 12px;border:0;border-radius:6px;background:#2271b1;color:#fff;cursor:pointer;font-weight:600","Einsetzen");b2.onclick=function(){tausche(ip.value.trim())};var b4=el("button","padding:6px 10px;border:1px solid #2271b1;border-radius:6px;background:#fff;color:#2271b1;cursor:pointer","Bei Amazon ansehen");b4.type="button";b4.onclick=function(){var v=ip.value.trim(),m=/(?:\/dp\/|\/gp\/product\/|\/product\/)([A-Za-z0-9]{10})/.exec(v);v=m?m[1]:v.toUpperCase();if(v){window.open(H+"/dp/"+encodeURIComponent(v),"_blank","noopener")}};fr.appendChild(ip);fr.appendChild(b4);fr.appendChild(b2);bx.insertBefore(fr,lst);'
           . 'if(r.data.zurueck){var zu=el("a","display:inline-block;margin-top:10px;color:#a00;cursor:pointer;text-decoration:underline","Letzten Tausch in diesem Artikel rückgängig machen");zu.onclick=function(){post("sab_stelle_zurueck",{},function(q){if(q.success){location.reload()}else{inf.textContent=q.data;inf.style.color="#a00"}})};bx.appendChild(zu)}'
           . '});}'
           . 'function sp(x){return !!(x.closest&&!x.closest("td,th")&&x.closest(".wp-block-column,.wp-block-columns"))}function mk(e){var o=e.getAttribute("data-sab-ord");if(!o||seen[o]){return}seen[o]=1;var box=e.closest(".sab-karte,.sab-produkt,td")||e.parentNode;if(getComputedStyle(box).position==="static"){box.style.position="relative"}'
           . 'var b=el("button","position:absolute;top:4px;right:4px;z-index:50;font:600 12px sans-serif;padding:3px 8px;border:1px solid #2271b1;border-radius:12px;background:#fff;color:#2271b1;cursor:pointer;opacity:.9","⇄ tauschen");b.type="button";b.className="sab-tb";b.setAttribute("data-o",o);b.title="Nur für dich sichtbar (angemeldet)";b.onclick=function(ev){ev.preventDefault();ev.stopPropagation();oeffne(o,e.getAttribute("data-sab-asin"))};box.appendChild(b);'
           . 'if(C.e){var b3=el("button","position:absolute;top:30px;right:4px;z-index:50;font:600 12px sans-serif;padding:3px 8px;border:1px solid #2271b1;border-radius:12px;background:#fff;color:#2271b1;cursor:pointer;opacity:.9","✎ bearbeiten");b3.type="button";b3.title="Öffnet den Editor an dieser Stelle (neuer Tab)";b3.onclick=function(ev){ev.preventDefault();ev.stopPropagation();window.open(C.e+encodeURIComponent(e.getAttribute("data-sab-asin")),"_blank")};box.appendChild(b3)}'
           . 'if(!e.closest(".sab-karte")&&!sp(e)){var b5=el("button","position:absolute;top:"+(C.e?56:30)+"px;right:4px;z-index:50;font:600 12px sans-serif;padding:3px 8px;border:1px solid #2271b1;border-radius:12px;background:#fff;color:#2271b1;cursor:pointer;opacity:.9","▦ Karte");b5.type="button";b5.className="sab-kb";b5.setAttribute("data-o",o);b5.title="Macht aus Bild und Textlink dieses Produkts eine Karte (ein Link, mit Sicherung)";b5.onclick=function(ev){ev.preventDefault();ev.stopPropagation();b5.textContent="⏳ Karte wird gebaut …";b5.disabled=true;post("sab_stelle_karte",{ord:o,asin:e.getAttribute("data-sab-asin")},function(r){if(r.success){location.href=location.pathname+"?sab_zeige="+encodeURIComponent(r.data.asin)+"&sab_nr="+r.data.nr}else{b5.disabled=false;b5.textContent="▦ Karte";alert(r.data)}})};box.appendChild(b5)}}'
           . 'var es=document.querySelectorAll("[data-sab-ord]");for(var i=0;i<es.length;i++){mk(es[i])}'
           . 'var pr={};for(var q=0;q<es.length;q++){var pe=es[q],pa=pe.getAttribute("data-sab-asin");if(!pa||pe.closest(".sab-karte")){continue}(pr[pa]=pr[pa]||{i:[],t:[]})[pe.querySelector("img")?"i":"t"].push(pe)}'
           . 'Object.keys(pr).forEach(function(pa){var g=pr[pa];if(g.i.length!==1||!g.t.length){return}var im=g.i[0],oi=im.getAttribute("data-sab-ord");[im].concat(g.t).forEach(function(x){var hb=document.querySelectorAll(".sab-kb[data-o=\""+x.getAttribute("data-sab-ord")+"\"]");for(var h=0;h<hb.length;h++){hb[h].style.display="none"}});'
           . 'if(sp(im)){var w2=el("div","text-align:center;margin:6px 0"),l2=el("a","font:600 12px sans-serif;color:#2271b1","▦ Steht in Spalten (keine Tabelle): im Umbau-Reiter prüfen ↗");l2.href=C.um||"#";l2.target="_blank";l2.rel="noopener";w2.appendChild(l2);var b2=im.closest("p,figure,li,.wp-block-image")||im.parentNode;if(b2.parentNode){b2.parentNode.insertBefore(w2,b2.nextSibling)}return}'
           . 'var wr=el("div","text-align:center;margin:6px 0");var bk=el("button","font:600 13px sans-serif;padding:5px 14px;border:1px solid #2271b1;border-radius:14px;background:#fff;color:#2271b1;cursor:pointer","▦ Bild und Textlink zu EINER Karte");bk.type="button";bk.title="Macht aus Bild, Titel und Textlink dieses Produkts eine Karte mit nur einem Link (mit Sicherung, Rückgängig-Leiste danach)";'
           . 'bk.onclick=function(ev){ev.preventDefault();ev.stopPropagation();bk.textContent="⏳ Karte wird gebaut …";bk.disabled=true;post("sab_stelle_karte",{ord:oi,asin:pa},function(r){if(r.success){location.href=location.pathname+"?sab_zeige="+encodeURIComponent(r.data.asin)+"&sab_nr="+r.data.nr+"&sab_neu=karte"}else{bk.disabled=false;bk.textContent="▦ Bild und Textlink zu EINER Karte";alert(r.data)}})};wr.appendChild(bk);var vs=el("button","font:600 13px sans-serif;padding:5px 12px;margin-left:6px;border:1px dashed #2271b1;border-radius:14px;background:#f4f9fd;color:#2271b1;cursor:pointer","👁 Vorschau: was kommt in die Karte?");vs.type="button";wr.appendChild(vs);var fr0=null,mk0=[];function vz(){if(fr0){return}var bl0=im.closest("p,figure,li,.wp-block-image")||im.parentNode;var pv=bl0.previousElementSibling,tt=null;if(pv&&!pv.querySelector("a,img")){var px=(pv.textContent||"").replace(/\s+/g," ").trim();if(px&&px.length<=120&&(/^H[2-6]$/.test(pv.tagName)||(pv.tagName==="P"&&px.length<=100&&!/[.:;]$/.test(px)&&(pv.querySelector("strong,b")||/center/i.test((pv.getAttribute("class")||"")+(pv.getAttribute("style")||"")))))){tt=pv}}mk0=(tt?[tt]:[]).concat([bl0],g.t);mk0.forEach(function(x){x.setAttribute("data-sab-vo",x.style.outline||"");x.style.outline="3px solid #2a8a4a";x.style.outlineOffset="3px"});var w=Math.min(680,wr.parentNode.clientWidth||680),dk=window.innerWidth>=600,h=(dk?300:230)+150,pz=Math.round(h/Math.max(300,window.innerHeight)*100);fr0=el("div","box-sizing:border-box;max-width:100%;margin:6px auto;border:2px dashed #2a8a4a;border-radius:8px;background:rgba(42,138,74,.08);text-align:center;font:600 12px/1.4 sans-serif;color:#1d5d33;padding:6px 10px","Die Karte wird ca. "+w+" × "+h+" px groß (etwa "+pz+" % der Bildschirmhöhe). Grün umrandet ist, was hineinkommt ("+(tt?"Titel „"+(tt.textContent||"").replace(/\\s+/g," ").trim().slice(0,60)+"“, ":"kein Titel über dem Bild erkannt, ")+"Bild, Textlink).");wr.appendChild(fr0)}function vw(){if(!fr0){return}mk0.forEach(function(x){x.style.outline=x.getAttribute("data-sab-vo")||"";x.style.outlineOffset="";x.removeAttribute("data-sab-vo")});fr0.remove();fr0=null;mk0=[]}vs.onclick=function(ev){ev.preventDefault();ev.stopPropagation();if(fr0){vw()}else{vz()}};bk.onmouseenter=vz;bk.onmouseleave=vw;'
           . 'var bl=im.closest("p,figure,li,.wp-block-image")||im.parentNode;if(bl.parentNode){bl.parentNode.insertBefore(wr,bl.nextSibling)}});'
           . 'var hs=document.querySelectorAll("a[href]"),cn={},al={},kz={};for(var j=0;j<hs.length;j++){var a=hs[j],hr=a.getAttribute("href")||"",m=/(?:\/dp\/|\/gp\/product\/|\/product\/)([A-Z0-9]{10})(?![A-Za-z0-9])/.exec(hr);var as=m?m[1]:a.getAttribute("data-sab-asin");if(!as&&/^https?:\/\/(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)\//i.test(hr)&&!a.closest("#wpadminbar")&&a.closest("article,.entry-content,.hentry,main,.post")){kz[hr]=(kz[hr]||0)+1;(function(a,hr,nth){var sp=el("span","display:inline-block;margin-left:4px;white-space:nowrap");function kn2(t,f,tb){var b=el("button","font:600 11px sans-serif;padding:1px 7px;margin-right:3px;border:1px solid #2271b1;border-radius:10px;background:#fff;color:#2271b1;cursor:pointer",t);b.type="button";if(tb){b.className="sab-tb"}b.onclick=function(ev){ev.preventDefault();ev.stopPropagation();f()};sp.appendChild(b)}kn2("⇄ tauschen",function(){cur={nth:nth,txt:a.textContent.replace(/\s+/g," ").trim(),kurz:hr};oeffne(0,"")},1);if(C.e){kn2("✎ bearbeiten",function(){window.open(C.e+encodeURIComponent(hr.replace(/[?#].*$/,"").replace(/\/+$/,"").split("/").pop()),"_blank")})}var ik=C.ko.indexOf(hr)>=0;kn2(ik?"✓ so gelassen – wieder prüfen":"✓ okay, so lassen",function(){var fd=new FormData();fd.append("action","sab_kurz_ok");fd.append("n",C.n);fd.append("post",C.p);fd.append("kurz",hr);fd.append("ok",ik?"0":"1");fetch(C.u,{method:"POST",body:fd,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(r){if(r.success){location.reload()}})});a.parentNode.insertBefore(sp,a.nextSibling)})(a,hr,kz[hr]);continue}if(!as){continue}al[as]=(al[as]||0)+1;'
           . 'if(a.hasAttribute("data-sab-asin")||a.closest("[data-sab-ord],#wpadminbar,.sab-karte,.sab-produkt")||!a.closest("article,.entry-content,.hentry,main,.post")){continue}cn[as]=(cn[as]||0)+1;'
           . '(function(a,as,nth,nr){var sp=el("span","display:inline-block;margin-left:4px;white-space:nowrap");function kn(t,f){var b=el("button","font:600 11px sans-serif;padding:1px 7px;margin-right:3px;border:1px solid #2271b1;border-radius:10px;background:#fff;color:#2271b1;cursor:pointer",t);b.type="button";if(t.indexOf("tauschen")>0){b.className="sab-tb";b.setAttribute("data-o","h"+nth+as)}b.onclick=function(ev){ev.preventDefault();ev.stopPropagation();f()};sp.appendChild(b);return b}'
           . 'kn("⇄ tauschen",function(){cur={nth:nth,txt:a.textContent.replace(/\s+/g," ").trim()};oeffne(0,as)});'
           . 'var kb=kn("＋ Karte",function(){cur={nth:nth,txt:a.textContent.replace(/\s+/g," ").trim()};kb.textContent="⏳ Karte wird gebaut …";kb.disabled=true;post("sab_stelle_karte",{asin:as,ord:0},function(r){if(r.success){kb.textContent="✓ Karte da";location.href=location.pathname+"?sab_zeige="+encodeURIComponent(r.data.asin)+"&sab_nr="+r.data.nr+"&sab_neu=karte"}else{kb.disabled=false;kb.textContent="＋ Karte";alert(r.data)}})});kb.title="Fügt unter dem Absatz eine Karte mit Bild und Link ein (mit Sicherung, rückgängig im Tausch-Fenster)";'
           . 'if(C.e){kn("✎ bearbeiten",function(){window.open(C.e+encodeURIComponent(as)+"&sab_nr="+nr,"_blank")})}'
           . 'a.parentNode.insertBefore(sp,a.nextSibling)})(a,as,cn[as],al[as])}'
           . 'function abBtn(box,top,left,t,title,f){var b=el("button","position:absolute;top:"+top+"px;"+(left?"left":"right")+":4px;z-index:50;font:600 12px sans-serif;padding:3px 8px;border:1px solid #8a5a00;border-radius:12px;background:#fff;color:#8a5a00;cursor:pointer;opacity:.9",t);b.type="button";b.title=title;b.onclick=function(ev){ev.preventDefault();ev.stopPropagation();f(b)};if(getComputedStyle(box).position==="static"){box.style.position="relative"}box.appendChild(b);return b}'
           . 'function abAus(id,b){b.textContent="…";post("sab_ab_schalten",{id:id,an:0},function(r){if(r.success){location.reload()}else{b.textContent="Fehler";alert(r.data)}})}'
           . 'var xs=document.querySelectorAll(".sab-karten[data-sab-abx]"),sx={};for(var xi=0;xi<xs.length;xi++){var x=xs[xi],xid=x.getAttribute("data-sab-abx");if(sx[xid]||x.hasAttribute("data-sab-pool")){continue}sx[xid]=1;(function(x,xid,on){abBtn(x,112,1,"🎲 Zufallspool starten","Aus den vier Produkten sieht jeder Besucher zufällig zwei (nur für dich sichtbar)",function(b){if(!confirm("Zufallspool starten? Besucher sehen dann 2 zufällige von diesen 4 Produkten. Ein laufender Paar-Test an diesem Block endet.")){return}b.textContent="…";post("sab_pool",{id:xid,tun:"start"},function(r){if(r.success){location.reload()}else{b.textContent="🎲 Zufallspool starten";alert(r.data)}})});abBtn(x,82,1,on?"⚖ A/B-Test läuft: beenden":"⚖ A/B-Test starten","Viererblock als A/B-Test: Besucher sehen nur eines der beiden Paare (nur für dich sichtbar)",function(b){if(on){if(confirm("A/B-Test beenden? Die Zahlen bleiben gespeichert.")){abAus(xid,b)}return}if(!confirm("A/B-Test starten? Besucher sehen dann je zur Hälfte nur das erste oder das zweite Paar. Ziel: 1000 Besuche.")){return}b.textContent="…";post("sab_ab_schalten",{id:xid,an:1},function(r){if(r.success){location.reload()}else{b.textContent="⚖ A/B-Test starten";alert(r.data)}})})})(x,xid,x.hasAttribute("data-sab-ab"))}'
           . 'document.addEventListener("click",function(e){var b=e.target.closest&&e.target.closest(".sab-pool-panel button[data-sab-pa]");if(!b){return}e.preventDefault();var p=b.closest(".sab-pool-panel"),t=b.getAttribute("data-sab-pa"),i=p.querySelector("input");if(t==="aus"&&!confirm("Pool beenden? Dann erscheinen wieder alle vier Produkte.")){return}if(t==="weg"&&!confirm("Dieses Produkt aus dem Pool nehmen?")){return}b.disabled=true;post("sab_pool",{id:p.getAttribute("data-sab-pp"),tun:t,asin:t==="dazu"?(i?i.value:""):(b.getAttribute("data-asin")||"")},function(r){if(r.success){location.reload()}else{b.disabled=false;alert(r.data)}})});'
           . 'function abOeffne(o,asin,id){var ov=el("div","position:fixed;inset:0;z-index:100000;background:rgba(0,0,0,.55);display:flex;align-items:flex-start;justify-content:center;padding:40px 12px;overflow:auto");'
           . 'var bx=el("div","box-sizing:border-box;background:#fff;color:#222;max-width:640px;width:100%;border-radius:10px;padding:18px;font:14px/1.4 sans-serif;box-shadow:0 8px 30px rgba(0,0,0,.4)");ov.appendChild(bx);ov.onclick=function(e){if(e.target===ov){ov.remove()}};document.body.appendChild(ov);'
           . 'var BS="padding:6px 12px;border:0;border-radius:6px;background:#8a5a00;color:#fff;cursor:pointer;font-weight:600";bx.appendChild(el("h3","margin:0 0 6px;font-size:18px","A/B-Test: dieses Produkt gegen ein anderes"));var inf=el("p","margin:0 0 10px;color:#555","");bx.appendChild(inf);'
           . 'if(id){inf.textContent="Für dieses Produkt läuft ein Test. Zahlen: Plugin, Reiter A/B-Tests und Statistik.";var st=el("button",BS,"Test beenden");st.type="button";st.onclick=function(){abAus(id,st)};bx.appendChild(st);return}'
           . 'inf.textContent="Lade Vorschläge …";var lst=el("div","");bx.appendChild(lst);'
           . 'function los(neu){if(!confirm("A/B-Test starten? Besucher sehen dann je zur Hälfte das jetzige Produkt oder dieses. Ziel: 1000 Besuche.")){return}inf.style.color="#555";inf.textContent="Starte …";post("sab_ab_einzel",{asin:asin,neu:neu},function(r){if(r.success){location.reload()}else{inf.textContent="Nicht möglich: "+r.data;inf.style.color="#a00"}})}'
           . 'function zeile(c,sub){var row=el("div","display:flex;flex-wrap:wrap;gap:10px;align-items:center;padding:8px 0;border-top:1px solid #eee");if(c.img){var im=el("img","width:56px;height:56px;object-fit:contain;flex:none");im.src=c.img;row.appendChild(im)}var tx=el("div","flex:1;min-width:0");tx.appendChild(el("strong","",c.name||c.asin));tx.appendChild(el("div","font-size:12px;color:#555",sub));row.appendChild(tx);var bt=el("button",BS,"Dagegen testen");bt.type="button";bt.onclick=function(){los(c.asin)};row.appendChild(bt);return row}'
           . 'post("sab_ab_kand",{ord:o,asin:asin},function(r){if(!r.success){inf.textContent=r.data;inf.style.color="#a00";return}inf.textContent="Jetzt: "+r.data.alt+". Vorgeschlagen werden nur Produkte, die noch nicht in diesem Artikel stehen, ohne tötende oder verletzende Produkte. Der Artikel bleibt unverändert; beide Produkte zählen Klicks, danach siehst du den Sieger.";'
           . 'var fr=el("div","display:flex;gap:8px;padding:0 0 10px");var ip=el("input","flex:1;padding:6px;border:1px solid #bbb;border-radius:6px");ip.placeholder="Eigene ASIN oder Amazon-Produktlink einfügen";var b2=el("button",BS,"Starten");b2.type="button";b2.onclick=function(){los(ip.value)};fr.appendChild(ip);fr.appendChild(b2);lst.appendChild(fr);'
           . 'r.data.liste.forEach(function(c){lst.appendChild(zeile(c,"Warum: "+c.warum+(c.preis?" · "+c.preis:"")))});'
           . 'var si=el("input","display:block;width:100%;box-sizing:border-box;margin-top:8px;padding:6px;border:1px solid #bbb;border-radius:6px");si.type="search";si.placeholder="Im Bestand suchen: Name, Stichwort oder ASIN";var so=el("div","");bx.appendChild(si);bx.appendChild(so);'
           . 'si.oninput=function(){var q=si.value.toLowerCase().trim().split(/\s+/).filter(Boolean);so.textContent="";if(!q.length||si.value.trim().length<2){return}var rs=[];(r.data.ps||[]).forEach(function(p){var h=(p[0]+" "+p[1]+" "+p[2]).toLowerCase(),c=0;q.forEach(function(w){if(h.indexOf(w)>=0){c++}});if(c&&p[0]!==asin){rs.push([c,p])}});rs.sort(function(a,b){return b[0]-a[0]||b[1][3]-a[1][3]});rs.slice(0,8).forEach(function(x){var p=x[1];so.appendChild(zeile({asin:p[0],name:p[1]||p[2]||p[0]},(p[3]>=0?"Score "+p[3]+" · ":"")+p[0]))});if(!rs.length){so.appendChild(el("p","margin:6px 0;color:#555","Kein Treffer im Bestand."))}}})}'
           . 'function abBlock(k,as,id){var ov=el("div","position:fixed;inset:0;z-index:100000;background:rgba(0,0,0,.55);display:flex;align-items:flex-start;justify-content:center;padding:40px 12px;overflow:auto");'
           . 'var bx=el("div","box-sizing:border-box;background:#fff;color:#222;max-width:680px;width:100%;border-radius:10px;padding:18px;font:14px/1.4 sans-serif;box-shadow:0 8px 30px rgba(0,0,0,.4)");ov.appendChild(bx);ov.onclick=function(e){if(e.target===ov){ov.remove()}};document.body.appendChild(ov);'
           . 'var BS="padding:6px 12px;border:0;border-radius:6px;background:#8a5a00;color:#fff;cursor:pointer;font-weight:600";bx.appendChild(el("h3","margin:0 0 6px;font-size:18px","A/B-Test: diesen Zweierblock gegen einen anderen"));var inf=el("p","margin:0 0 10px;color:#555","");bx.appendChild(inf);'
           . 'if(id){inf.textContent="Für diesen Block läuft ein Test. Zahlen: Plugin, Reiter A/B-Tests und Statistik.";var st=el("button",BS,"Test beenden");st.type="button";st.onclick=function(){abAus(id,st)};bx.appendChild(st);return}'
           . 'inf.textContent="Lade Vorschläge …";var lst=el("div","");bx.appendChild(lst);'
           . 'function los(b){if(!confirm("A/B-Test starten? Besucher sehen dann je zur Hälfte den jetzigen oder den anderen Zweierblock. Ziel: 1000 Besuche.")){return}inf.style.color="#555";inf.textContent="Starte …";post("sab_ab_block",{a:as.join(","),b:b.join(",")},function(r){if(r.success){location.reload()}else{inf.textContent="Nicht möglich: "+r.data;inf.style.color="#a00"}})}'
           . 'post("sab_ab_blockkand",{},function(r){if(!r.success){inf.textContent=r.data;inf.style.color="#a00";return}inf.textContent=r.data.liste.length?"Vorschläge: Zweierblöcke, die auf deinen Seiten schon vorkommen, mit gutem Score, nicht schon in diesem Artikel, ohne tötende oder verletzende Produkte.":"Keine passenden Blöcke gefunden. Trage unten zwei ASINs ein.";'
           . 'r.data.liste.forEach(function(c){var row=el("div","display:flex;flex-wrap:wrap;gap:10px;align-items:center;padding:8px 0;border-top:1px solid #eee");c.prod.forEach(function(p){if(p.img){var im=el("img","width:56px;height:56px;object-fit:contain;flex:none");im.src=p.img;row.appendChild(im)}});var tx=el("div","flex:1;min-width:0");tx.appendChild(el("strong","",c.prod.map(function(p){return p.name||p.asin}).join(" + ")));tx.appendChild(el("div","font-size:12px;color:#555","Warum: "+c.warum));row.appendChild(tx);var bt=el("button",BS,"Dagegen testen");bt.type="button";bt.onclick=function(){los(c.asins)};row.appendChild(bt);lst.appendChild(row)});'
           . 'var fr=el("div","display:flex;gap:8px;padding:10px 0 0");var ip=el("input","flex:1;padding:6px;border:1px solid #bbb;border-radius:6px");ip.placeholder="Zwei ASINs oder Amazon-Links, mit Komma getrennt";var b2=el("button",BS,"Starten");b2.type="button";b2.onclick=function(){los(ip.value.split(","))};fr.appendChild(ip);fr.appendChild(b2);bx.appendChild(fr)})}'
           . 'var zb=document.querySelectorAll(".sab-karten");for(var zi=0;zi<zb.length;zi++){(function(k){if(k.hasAttribute("data-sab-pool")||k.hasAttribute("data-sab-abx")||(k.hasAttribute("data-sab-ab")&&!k.closest(".sab-ab-e"))){return}var cs=k.querySelectorAll(":scope > .sab-karte");if(cs.length!==2){return}var v=k.getAttribute("data-sab-abv");if(v==="B"){return}var as=[];for(var ci=0;ci<2;ci++){var l=cs[ci].querySelector("a[data-sab-asin]");if(l){as.push(l.getAttribute("data-sab-asin"))}}if(as.length!==2){return}var w=k.closest(".sab-ab-e");abBtn(k,82,1,w?"⚖ Block-Test läuft":"⚖ Block testen","Diesen Zweierblock gegen einen anderen testen (nur für dich sichtbar)",function(){abBlock(k,as,w?w.getAttribute("data-sab-abe"):"")})})(zb[zi])}'
           . 'var ks=document.querySelectorAll(".sab-karte");for(var qi=0;qi<ks.length;qi++){(function(k){var l=k.querySelector("a[data-sab-ord]");if(!l||k.closest(".sab-karten[data-sab-ab],.sab-karten[data-sab-pool]")){return}var vb=k.closest(".sab-ab-ep");if(vb&&vb.getAttribute("data-v")==="B"){return}var w=k.closest(".sab-ab-e"),o=l.getAttribute("data-sab-ord"),as=l.getAttribute("data-sab-asin");if(getComputedStyle(k).position==="static"){k.style.position="relative"}abBtn(k,56,0,w?"⚖ A/B läuft":"⚖ A/B-Test","Dieses Produkt gegen ein anderes testen (nur für dich sichtbar)",function(){abOeffne(o,as,w?w.getAttribute("data-sab-abe"):"")})})(ks[qi])}'
           . '})();</script>';
    }


    

    

    

    /** Phantomprodukte: ASINs, die in Listen/Regeln des Plugins stehen, aber in keinem veröffentlichten Artikel. @return array<string,string[]> ASIN => Listen, in denen sie stehen */
    

    

    

    

    

    

    /** Sprung zur Stelle: ?sab_zeige=ASIN öffnet den Artikel und markiert die Stelle (nur für angemeldete Redakteure). */
    public static function zeige_skript(): void {
        $a = isset($_GET['sab_zeige']) ? preg_replace('/[^A-Za-z0-9]/', '', (string) wp_unslash($_GET['sab_zeige'])) : '';   // ASIN oder Kurzlink-Kennung (Groß- und Kleinschreibung zählt)
        if (strlen($a) < 5 || strlen($a) > 12 || !function_exists('is_user_logged_in') || !is_user_logged_in() || !current_user_can('edit_posts')) { return; }
        $eid = function_exists('get_queried_object_id') ? (int) get_queried_object_id() : 0;
        $ed = $eid && current_user_can('edit_post', $eid) ? admin_url('post.php?post=' . $eid . '&action=edit&sab_zeige=' . rawurlencode($a)) : '';
        $nr = max(1, (int) ($_GET['sab_nr'] ?? 1));
        $kc = $eid && current_user_can('edit_post', $eid) && self::kontrolle_stellen_ids($eid, strtoupper($a)) ? wp_json_encode(['u' => admin_url('admin-ajax.php'), 'n' => wp_create_nonce('sab_stelle'), 'p' => $eid, 'a' => strtoupper($a), 'w' => admin_url('admin.php?page=sab-austausch'), 'v' => self::kontrolle_code($eid, strtoupper($a)), 't' => self::kontrolle_tab_id($eid, strtoupper($a)) !== '']) : 'null';   // gerade im Frontend getauscht und noch nicht bestätigt
        echo '<script>(function(){' . self::balken_js() . 'var OKX=' . ($eid && current_user_can('edit_post', $eid) ? wp_json_encode(['u' => admin_url('admin-ajax.php'), 'n' => wp_create_nonce('sab_stelle'), 'p' => $eid, 'w' => admin_url('admin.php?page=sab-austausch')]) : 'null') . ',KC=' . $kc . ',ed=' . wp_json_encode($ed) . ',a=' . wp_json_encode($a) . ',idx=' . ($nr - 1) . ',s=document.querySelectorAll("[data-sab-weg=\\""+a+"\\"],[data-sab-asin=\\""+a+"\\"],.entry-content a[href*=\\""+a+"\\"]");'
           . 's=(function(l){var o=[],bk="p,div,td,li,figure,h1,h2,h3,h4,h5,h6,section",ck="td,li,.sab-karte,.sab-produkt,.wp-block-column",last=null,lc=null;for(var i=0;i<l.length;i++){var b=l[i].closest(bk)||l[i].parentNode,c=l[i].closest(ck);if(last&&(b===last||(c&&c===lc))){continue}last=b;lc=c;o.push(l[i])}return o})(Array.prototype.slice.call(s));'
           . 'var b=document.createElement("div");b.style.cssText="position:fixed;left:0;right:0;top:0;z-index:99999;background:#d63638;color:#fff;padding:8px 16px;font:600 14px/1.4 sans-serif;text-align:center;display:flex;flex-wrap:wrap;gap:8px 10px;justify-content:center;align-items:center;max-height:45vh;overflow:auto;box-sizing:border-box";'
           . 'var t=document.createElement("span");t.style.cssText="flex:1 1 100%";b.appendChild(t);document.body.appendChild(b);'
           . 'function btn(x,f){var e=document.createElement("a");e.textContent=x;e.href="#";e.style.cssText="background:#fff;color:#d63638;padding:5px 12px;border-radius:4px;text-decoration:none;white-space:nowrap";e.onclick=function(ev){ev.preventDefault();f(e)};b.appendChild(e);return e}'
           . 'if(!s.length){t.textContent="Im sichtbaren Text steht "+a+" nicht"+(ed?"; ich öffne den Editor an der Stelle ...":" (vielleicht in einem Bild oder Code-Block).");if(ed){setTimeout(function(){location.href=ed},1200)}return}'
           . 'if(idx>=s.length){idx=0}'
           . 'for(var i=0;i<s.length;i++){s[i].style.outline="4px solid #d63638";s[i].style.background="#fde8e8";}'
           . 'var le=null;function zeige(n){idx=(n+s.length)%s.length;t.textContent="Hier steht "+a+(s.length>1?" (Stelle "+(idx+1)+" von "+s.length+")":" (1 Stelle)");'
           . 'for(var i=0;i<s.length;i++){s[i].style.outlineColor=i===idx?"#000":"#d63638"}s[idx].scrollIntoView({block:"center"});if(le){le.href=ed+"&sab_nr="+(idx+1)}}'
           . 'if(s.length>1){btn("◀ vorige",function(){zeige(idx-1)});btn("nächste ▶",function(){zeige(idx+1)})}'
           . 'btn("⇄ Hier tauschen",function(){var o=s[idx].closest("[data-sab-ord]"),q=o?document.querySelector("button.sab-tb[data-o=\""+o.getAttribute("data-sab-ord")+"\"]"):null;if(!q){var bx=s[idx].closest(".sab-karte,.sab-produkt,td")||s[idx].parentNode;q=bx&&bx.querySelector("button.sab-tb")}if(q){q.scrollIntoView({block:"center"});q.click()}else{t.textContent="Hier gibt es keinen Tauschen-Knopf (feste Stelle im Text): bitte im Editor bearbeiten."}});'
           . 'function kpost(act,f){var X=sabBalken("Arbeitet");var fd=new FormData();fd.append("action",act);fd.append("n",KC.n);fd.append("post",KC.p);fd.append("neu",KC.a);fetch(KC.u,{method:"POST",body:fd,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(r){X();f(r)}).catch(function(){X();t.textContent="Verbindungsfehler"})}'
           . 'if(OKX&&/^[A-Z0-9]{10}$/.test(a)){var ob=btn("✓ Ist okay so, kann bleiben",function(){var fd=new FormData();fd.append("action","sab_stelle_belassen");fd.append("n",OKX.n);fd.append("post",OKX.p);fd.append("neu",a);fetch(OKX.u,{method:"POST",body:fd,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(r){if(r.success){t.textContent="Gemerkt: "+a+" bleibt, bis sich Score oder Lieferbarkeit deutlich ändern. Zurück: Reiter Austausch, Abschnitt „Als okay belassen“.";ob.style.display="none"}else{t.textContent=r.data}}).catch(function(){t.textContent="Verbindungsfehler"})});ob.title="Nimmt das Produkt aus der Austausch-Liste, solange sich Score und Lieferbarkeit nicht stark ändern (rückgängig im Reiter Austausch)"}'
           . 'if(KC&&KC.v&&KC.v.nachher){btn("Code anzeigen",function(e){var d=document.getElementById("sab-code");if(d){d.remove();return}d=document.createElement("textarea");d.id="sab-code";d.readOnly=true;d.style.cssText="position:fixed;left:8px;right:8px;top:56px;height:42vh;z-index:99998;font:12px monospace;padding:8px";d.value="VORHER:\n"+KC.v.vorher+"\n\nNACHHER:\n"+KC.v.nachher;document.body.appendChild(d);d.select()})}'
           . 'if(KC){var ok=btn("✓ Kontrolliert, passt",function(){kpost("sab_stelle_ok",function(r){if(r.success){location.href=r.data.weiter}else{t.textContent=r.data}})});ok.style.cssText+=";font-weight:700;font-size:16px;padding:8px 18px;order:-2";var rg=btn("✗ Passt nicht, rückgängig"+(KC.t?" (alle Artikel dieses Tauschs)":""),function(){kpost("sab_stelle_zurueck",function(r){if(r.success){location.href=r.data.weiter}else{t.textContent=r.data}})});rg.style.cssText+=";font-weight:700;font-size:16px;padding:8px 18px;order:-2"}'
           . 'if(ed){le=btn("Im Editor bearbeiten",function(e){window.open(e.href,"_blank")});le.href=ed+"&sab_nr="+(idx+1);le.target="_blank";le.onclick=null}'
           . 'var x=btn("×",function(){b.remove()});setTimeout(function(){zeige(idx)},300)})();</script>';
    }

    /** [amz_startseite land="es"]Bei Amazon stöbern[/amz_startseite]: Link zur Amazon-Startseite mit der Partner-ID des Landes (Länder-Umschaltung und Klickstatistik laufen mit, Kennung STARTSEITE). */
    public static function sc_startseite($a, $inhalt = ''): string {
        $a = shortcode_atts(['land' => '', 'class' => '', 'tag' => ''], (array) $a);
        $land = self::land($a['land']); $tag = self::tag_erlaubt((string) $a['tag']) ?: self::tag($land);
        if (!isset(self::LAENDER[$land])) { return esc_html((string) $inhalt); }
        $link = 'https://' . self::LAENDER[$land][0] . '/' . ($tag !== '' ? '?tag=' . rawurlencode($tag) : '');
        $cls = trim(preg_replace('/[^A-Za-z0-9 _-]/', '', (string) $a['class']));
        self::$genutzt = true; self::$links++;
        return '<a' . ($cls ? ' class="' . esc_attr($cls) . '"' : '') . ' href="' . esc_url($link) . '" data-sab-asin="STARTSEITE" data-sab-home="1" target="_blank" rel="nofollow sponsored noopener">' . esc_html(trim((string) $inhalt) !== '' ? (string) $inhalt : 'Amazon') . '</a>';
    }

    public static function sc_link($a, $inhalt = ''): string {
        $a = shortcode_atts(['asin' => '', 'land' => '', 'class' => '', 'tag' => ''], $a);
        $orig = self::asin($a['asin']);
        $asin = self::getauscht($orig);
        $p = self::produkt($asin, self::land($a['land']));
        if ($asin !== $orig && trim((string) $inhalt) !== '') { $inhalt = self::name_tauschen((string) $inhalt, $orig, $asin, self::land($a['land']), $p); }
        $weg_ = $p && !empty($p['weg']);   // Amazon kennt das Produkt (angeblich) nicht: der Link bleibt trotzdem klickbar (Besucher nie ohne Link), Redakteure sehen die Markierung
        $link = $p['link'] ?? '';
        if (!$link) { // Amazon nicht erreichbar und kein frischer Stand: schlichter Link mit Partner-ID
            $land = self::land($a['land']); $tag = self::tag($land);
            if (strlen($asin) !== 10) { return esc_html($inhalt); }   // ohne ASIN gibt es nichts zu verlinken
            $link = 'https://' . self::LAENDER[$land][0] . '/dp/' . $asin . ($tag !== '' ? '?tag=' . rawurlencode($tag) : '');   // auch ohne Partner-ID für dieses Land bleibt der Textlink klickbar (der Scan meldet die fehlende ID)
        }
        if (trim(strip_tags((string) $inhalt)) === '') { $inhalt = (string) ((self::produkte()[$asin] ?? '') ?: ($p['titel'] ?? '') ?: (self::BUTTON_TEXT[self::land($a['land'])] ?? self::BUTTON_TEXT['de'])); }   // nie ein Link ohne sichtbaren Text
        $link = self::lnk($link, (string) $a['tag']);
        $cls = trim(preg_replace('/[^A-Za-z0-9 _-]/', '', (string) $a['class']));
        $a_html = '<a' . ($cls ? ' class="' . esc_attr($cls) . '"' : '') . ' href="' . esc_url($link) . '"' . self::a_attr($asin) . '>' . esc_html($inhalt ?: ($p['titel'] ?? '')) . '</a>';
        return $weg_ ? self::weg_marker($asin, $a_html) : $a_html;
    }

    /** [amz_rezension asin="…" land="co.uk"]Rezensionen ansehen[/amz_rezension]: Link auf die Rezensionsseite des Produkts bei Amazon (Partner-ID des Landes). Es werden keine Rezensionstexte gespeichert oder angezeigt. */
    public static function sc_rezension($a, $inhalt = ''): string {
        $a = shortcode_atts(['asin' => '', 'land' => '', 'class' => ''], $a);
        $asin = self::getauscht(self::asin($a['asin'])); $land = self::land($a['land']); $tag = self::tag($land);
        if (strlen($asin) !== 10 || !isset(self::LAENDER[$land])) { return esc_html((string) $inhalt); }
        $cls = trim(preg_replace('/[^A-Za-z0-9 _-]/', '', (string) $a['class']));
        $link = 'https://' . self::LAENDER[$land][0] . '/dp/' . $asin . ($tag !== '' ? '?tag=' . rawurlencode($tag) : '') . '#customerReviews';   // Sprungmarke auf der Produktseite: /product-reviews/ verlangt bei Amazon inzwischen die Anmeldung
        self::$genutzt = true; self::$links++;
        return '<a' . ($cls ? ' class="' . esc_attr($cls) . '"' : '') . ' href="' . esc_url($link) . '"' . self::a_attr($asin) . '>' . esc_html(trim((string) $inhalt) !== '' ? (string) $inhalt : 'Rezensionen ansehen') . '</a>';
    }

    /** Art einer Amazon-Adresse ohne Produktseite: „startseite“ (Amazon-Startseite), „rezension“ (/product-reviews/ASIN, /dp/ASIN#customerReviews), „liste“ (steht in der Ausnahmeliste „Amazon-Seite, kein Produkt“), sonst leer. */
    public static function seite_art(string $url): string {
        $url = html_entity_decode(trim($url));
        if (!preg_match('#^https?://(?:www\.)?amazon\.(es|de|fr|it|co\.uk|com|ca|com\.au)(/[^?\#]*)?(\?[^\#]*)?(\#.*)?$#i', $url, $m)) { return ''; }
        $pfad = $m[2] ?? '';
        if (preg_match('#^/product-reviews/[A-Za-z0-9]{10}(?:/|$)#i', $pfad) || (preg_match('#/dp/[A-Za-z0-9]{10}#i', $pfad) && stripos($m[4] ?? '', 'customerReviews') !== false)) { return 'rezension'; }
        if ($pfad === '' || $pfad === '/') { return 'startseite'; }
        if (preg_match('#^/s/?$#', $pfad) && preg_match('#[?&](?:k|field-keywords)=#', $m[3] ?? '')) { return 'suche'; }
        foreach (preg_split('/\R/', (string) get_option('sab_amz_seiten', '')) as $z) {
            $z = trim($z); if ($z === '') { continue; }
            $kern = preg_replace('#[?\#].*$#', '', $url);
            if ($z === $url || $z === $kern || (substr($z, -1) === '*' && strpos($url, rtrim($z, '*')) === 0)) { return 'liste'; }
        }
        return '';
    }

    /** Ergänzt beim Anzeigen an jedem Amazon- und eBay-Link das Wort „sponsored“ im rel, wenn es fehlt. Vorhandene Angaben bleiben, gespeichert wird nichts. */
    public static function sponsored_ergaenzen($c) {
        if (!is_string($c) || is_feed() || (stripos($c, 'amazon.') === false && stripos($c, 'amzn.') === false && stripos($c, '//a.co') === false && stripos($c, 'ebay.') === false)) { return $c; }
        $c2 = preg_replace_callback('#<a\s[^>]*href=(["\'])https?://(?:[a-z0-9-]+\.)*(?:amazon\.[a-z.]{2,6}|amzn\.(?:to|eu|asia)|a\.co|ebay\.[a-z.]{2,6}|ebay\.us|ebay\.to)(?:[/?\#][^"\']*)?\1[^>]*>#i', static function ($m) {
            if (preg_match('#\srel=(["\'])(.*?)\1#i', $m[0], $r)) {
                return preg_match('#\bsponsored\b#i', $r[2]) ? $m[0] : str_replace($r[0], ' rel=' . $r[1] . trim($r[2] . ' sponsored') . $r[1], $m[0]);
            }
            return preg_replace('#^<a\s#i', '<a rel="sponsored" ', $m[0]);
        }, $c);
        return is_string($c2) ? $c2 : $c;
    }

    

    // ---------- A/B-Test der Viererblöcke (zwei Zweierblöcke gegeneinander, ohne Cookie, ohne IP) ----------

    const AB_ZIEL = 1000;   // Standardziel: Besuche (Einblendungen) insgesamt je Test
    public static int $ab_n = 0;
    public static ?array $ab_ctx = null;
    public static array $ab_gesehen = [];

    public static function ab_optionen(): array {
        $o = get_option('sab_ab', []); if (!is_array($o)) { return []; }
        foreach ($o as $id => $x) { if (is_array($x) && !empty($x['bw']) && !empty($x['c'])) { $o[$id]['c'] = []; } }   // Bewegungstest: früher stand dort ein Platzhalter „bw“, der als Produkt „BW“ in Listen auftauchte
        return $o;
    }

    public static function ab_editor(): bool { return function_exists('is_user_logged_in') && is_user_logged_in() && current_user_can('edit_posts'); }

    public static function ab_aktiv(): array {
        static $k = null, $m = [];
        $opt = self::ab_optionen();
        if ($k === $opt) { return $m; }
        $out = [];
        foreach ($opt as $id => $o) { if (!empty($o['an']) && preg_match('/^[a-f0-9]{8}$/', (string) $id)) { $out[(string) $id] = $o; } }
        $k = $opt; return $m = $out;
    }

    public static function seiten_tabelle(): string { global $wpdb; return $wpdb->prefix . 'sab_seiten'; }

    public static function ab_tabelle(): string { global $wpdb; return $wpdb->prefix . 'sab_ab_ansicht'; }

    /** ASINs aus einer Liste von [amz_karte]-Platzhaltern. */
    public static function ab_karten_asins(array $karten): array {
        $as = [];
        foreach ($karten as $k) { if (preg_match('/\basin\s*=\s*["\']?([A-Za-z0-9]{10})/', $k, $m)) { $as[] = strtoupper($m[1]); } }
        return $as;
    }

    /**
     * Viererblöcke eines Artikels: zwei benachbarte Kartenblöcke mit je zwei Produkten oder ein Kartenblock mit vier Produkten.
     * Das Paar mit dem kleineren ASIN-Schlüssel ist immer „A“, so zählen gleiche Blöcke auf mehreren Seiten zusammen.
     * @return array<int,array{s:int,e:int,id:string,p:array}> p = zwei Einträge in Artikelreihenfolge [v => Buchstabe, k => Karten, asins => …]
     */
    public static function ab_finde(string $c): array {
        $out = [];
        if (stripos($c, '[amz_karten') === false || !preg_match_all('#\[amz_karten(?:\s[^\]]*)?\](.*?)\[/amz_karten\]#is', $c, $km, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) { return $out; }
        $bl = [];
        foreach ($km as $m) {
            preg_match_all('#\[amz_karte\b[^\]]*\]#i', $m[1][0], $kk);
            $bl[] = ['s' => $m[0][1], 'e' => $m[0][1] + strlen($m[0][0]), 'k' => $kk[0], 'ab' => stripos($m[0][0], ' ab=') !== false];
        }
        $n = count($bl);
        for ($i = 0; $i < $n; $i++) {
            $b = $bl[$i];
            if ($b['ab']) { continue; }
            $f = null;
            if (count($b['k']) === 4) {
                $f = self::ab_einheit($b['s'], $b['e'], array_slice($b['k'], 0, 2), array_slice($b['k'], 2, 2));
            } elseif (count($b['k']) === 2 && isset($bl[$i + 1]) && count($bl[$i + 1]['k']) === 2 && !$bl[$i + 1]['ab']) {
                $gap = substr($c, $b['e'], $bl[$i + 1]['s'] - $b['e']);
                if (preg_match('#^(?:\s|<p[^>]*>|</p>|<br\s*/?>|<hr(?:\s[^>]*)?/?>|&nbsp;|<!--.*?-->)*$#is', $gap)) {
                    $f = self::ab_einheit($b['s'], $bl[$i + 1]['e'], $b['k'], $bl[$i + 1]['k']);
                    if ($f) { $i++; }
                }
            }
            if ($f) { $out[] = $f; }
        }
        return $out;
    }

    public static function ab_einheit(int $s, int $e, array $ka, array $kb): ?array {
        $a = self::ab_karten_asins($ka); $b = self::ab_karten_asins($kb);
        if (count($a) !== 2 || count($b) !== 2 || count(array_unique($a)) !== 2 || count(array_unique($b)) !== 2 || array_intersect($a, $b)) { return null; }
        $sa = $a; sort($sa); $sb = $b; sort($sb);
        $ka_ = implode(',', $sa); $kb_ = implode(',', $sb);
        $tausch = strcmp($ka_, $kb_) > 0;
        return ['s' => $s, 'e' => $e, 'id' => substr(md5($tausch ? $kb_ . '|' . $ka_ : $ka_ . '|' . $kb_), 0, 8),
                'p' => [['v' => $tausch ? 'B' : 'A', 'k' => $ka, 'asins' => $a], ['v' => $tausch ? 'A' : 'B', 'k' => $kb, 'asins' => $b]]];
    }

    /** the_content (vor den Platzhaltern): Kartenblöcke eines laufenden Tests bekommen die Test-Kennung; Inhalt und Datenbank bleiben unverändert. */
    public static function ab_inhalt($c) {
        if (!is_string($c) || stripos($c, '[amz_karten') === false || (function_exists('is_feed') && is_feed())) { return $c; }
        $akt = self::ab_aktiv(); $ed = self::ab_editor(); $pools = self::pool_aktiv();
        if (!$akt && !$ed && !$pools) { return $c; }
        $neu = ''; $pos = 0;
        foreach (self::ab_finde($c) as $f) {
            $neu .= substr($c, $pos, $f['s'] - $pos); $pos = $f['e'];
            if (!empty($pools[$f['id']])) {   // Zufallspool hat Vorrang: aus zwei Zweierblöcken wird ein Block
                preg_match_all('#\[amz_karte\b[^\]]*\]#i', substr($c, $f['s'], $f['e'] - $f['s']), $kk);
                $neu .= '[amz_karten poolid="' . $f['id'] . '"]' . implode('', $kk[0]) . '[/amz_karten]';
                continue;
            }
            if (empty($akt[$f['id']])) {   // kein Test: nur für angemeldete Redakteure eine Markierung, damit der Knopf „A/B-Test starten“ erscheint
                $neu .= $ed ? preg_replace('#\[amz_karten\]#i', '[amz_karten abx="' . $f['id'] . '"]', substr($c, $f['s'], $f['e'] - $f['s'])) : substr($c, $f['s'], $f['e'] - $f['s']);
                continue;
            }
            $o = ++self::$ab_n;
            foreach ($f['p'] as $i => $p) { $neu .= '[amz_karten ab="' . $f['id'] . '" abv="' . $p['v'] . '" abo="' . $o . '" abi="' . ($i + 1) . '"' . ($ed ? ' abx="' . $f['id'] . '"' : '') . ']' . implode('', $p['k']) . '[/amz_karten]'; }
        }
        return $pos ? $neu . substr($c, $pos) : $c;
    }

    /** Kontext für sc_karten: Kennung des Tests, Zweier-Block und das Skript, das einen der beiden zeigt. */
    public static function ab_karten_start($a): ?array {
        if (!is_array($a) || empty($a['ab']) || !preg_match('/^[a-f0-9]{8}$/', (string) $a['ab']) || !in_array($a['abv'] ?? '', ['A', 'B'], true)) { return null; }
        return ['id' => (string) $a['ab'], 'v' => (string) $a['abv'], 'o' => max(1, (int) ($a['abo'] ?? 1)), 'i' => ((int) ($a['abi'] ?? 1)) === 2 ? 2 : 1];
    }

    public static function ab_skript(array $ab): string {
        if (!self::ab_editor()) {
            return '<script>(function(o,id){var t=document.querySelector(\'template[data-sab-abt="\'+o+\'"]\'),a=document.querySelector(\'.sab-karten[data-sab-abo="\'+o+\'"]\');if(!t||!a)return;var bot=' . self::AB_BOT_JS . ',f=(location.search.match(/[?&]sab_ab=([AB])/)||[])[1],b=t.content.firstElementChild,bv=b?b.getAttribute("data-sab-abv"):"B",av=a.getAttribute("data-sab-abv"),i=bot?0:(f?(av===f?0:1):(Math.random()<.5?0:1));'
                . 'if(i===1&&b){a.parentNode.replaceChild(t.content.cloneNode(true),a)}'
                . 'if(!f&&!bot){(window.sabAB=window.sabAB||[]).push({b:id,v:i?bv:av})}})(' . (int) $ab['o'] . ',' . wp_json_encode($ab['id']) . ');</script>';
        }
        // Angemeldete Redakteure sehen beide Paare mit den Zahlen dazwischen und werden nicht gezählt; ?sab_ab=A oder B zeigt die Ansicht der Besucher
        return '<script>(function(o){var f=(location.search.match(/[?&]sab_ab=([AB])/)||[])[1];if(!f)return;'
            . 'var p=document.querySelectorAll(\'.sab-karten[data-sab-abo="\'+o+\'"]\');if(p.length!==2)return;'
            . 'p[p[0].getAttribute("data-sab-abv")===f?1:0].style.setProperty("display","none","important");'
            . 'var z=document.querySelector(\'.sab-ab-zahlen[data-sab-abz="\'+o+\'"]\');if(z)z.style.display="none"})(' . (int) $ab['o'] . ');</script>';
    }

    /** Nur für angemeldete Redakteure: Zwischenstand des Tests, steht zwischen den beiden Paaren (Zahlen über alle Seiten mit diesem Block). */
    public static function ab_zwischenstand(array $ab): string {
        static $z = null;
        if ($z === null) { $z = self::ab_zahlen(); }
        $id = $ab['id']; $o = self::ab_optionen()[$id] ?? []; $d = $z[$id] ?? [];
        $ziel = max(1, (int) ($o['ziel'] ?? self::AB_ZIEL));
        $r = self::ab_bewerten((int) ($d['v']['A']['n'] ?? 0), (int) ($d['v']['A']['k'] ?? 0), (int) ($d['v']['B']['n'] ?? 0), (int) ($d['v']['B']['k'] ?? 0), $ziel);
        [, $kurz, $lang] = self::ab_status_text($r);
        $oben = $ab['v'] === 'A' ? 'B' : 'A';   // $ab gehört zum unteren Paar
        $zeile = static function (string $v, string $wo) use ($r): string {
            $n = (int) $r['n' . $v]; $k = (int) $r['k' . $v];
            return '<div style="margin:2px 0"><strong>Paar ' . $v . ' (' . $wo . '):</strong> ' . number_format($n, 0, ',', '.') . ' Aufrufe · ' . number_format($k, 0, ',', '.') . ' Klicks · ' . self::ab_pct((float) $r['p' . $v]) . '</div>';
        };
        $seit = !empty($o['start']) ? gmdate('d.m.Y', (int) strtotime($o['start'] . ' 00:00:00 UTC')) : '';
        return '<div class="sab-ab-zahlen" data-sab-abz="' . (int) $ab['o'] . '" style="margin:.6em 0;padding:10px 12px;border:2px dashed #8a5a00;border-radius:12px;background:#fffaf0;color:#3a2a00;font:14px/1.45 system-ui,sans-serif;text-align:center">'
            . '<div style="font-weight:700">⚖ A/B-Test · nur für dich sichtbar</div>'
            . $zeile($oben, 'oben') . $zeile($ab['v'], 'unten')
            . '<div style="margin-top:4px"><strong>' . esc_html($kurz) . '.</strong> ' . esc_html($lang) . '</div>'
            . '<div style="font-size:12px;opacity:.8">' . ($seit !== '' ? 'Seit ' . $seit . ' · ' : '') . number_format((int) $r['gesamt'], 0, ',', '.') . ' von ' . number_format($ziel, 0, ',', '.') . ' Aufrufen · alle Seiten mit diesem Block zusammen</div>'
            . '</div>';
    }


    // ---------- ABC-Karte (ab 0.99.0): EINE kleine Karte statt mehrerer großer; die Produkte sind die Varianten A, B, C ----------
    // [amz_abc asins="ASIN1,ASIN2,ASIN3" t1="Kurzname 1" t2="…" t3="…"]. Besucher sehen eines der Produkte (Bild, Titel, ganze Karte ist ein Link, rel sponsored nofollow noopener).
    // Crawler sehen im HTML nur eine Variante (wechselt täglich). Angemeldete Redakteure sehen darunter die Auswertung (nur für sie, nicht gezählt); ?sab_ab=A, B oder C zeigt die Besuchersicht.
    const ABC_CSS = '.sab-abc{max-width:560px;margin:1em auto}.sab-abc .sab-karte-einzel{max-width:none;margin:0;padding:10px 14px;border:1px solid #dfe6d8;border-radius:12px;background:#fff;box-shadow:0 1px 6px rgba(40,70,30,.08)}'
        . '.sab-abc .sab-karte-einzel a.sab-bild{display:grid;grid-template-columns:110px minmax(0,1fr);grid-template-rows:auto auto;align-items:center;column-gap:14px;row-gap:6px;text-align:left}'
        . '.sab-abc .sab-karte-einzel a.sab-bild>img{grid-column:1;grid-row:1/3;width:110px!important;height:110px!important;object-fit:contain;margin:0!important;max-width:100%}'
        . '.sab-abc .sab-karte-einzel a.sab-bild>.sab-karte-titel{grid-column:2;grid-row:1;align-self:end;display:block;-webkit-line-clamp:unset;font-size:1em;line-height:1.3;margin:0;text-align:left}'
        . '.sab-abc .sab-karte-einzel a.sab-bild>.sab-karte-cta{grid-column:2;grid-row:2;align-self:start;justify-self:start;margin:0;text-align:left;display:flex;flex-direction:column;align-items:flex-start;gap:4px;font-size:.85em}'
        . '.sab-abc .sab-etikett{display:none}';

    public static function abc_anmelden(string $id, array $as): void {
        $opt = self::ab_optionen();
        if (isset($opt[$id])) { return; }
        $opt[$id] = ['an' => 1, 'ziel' => self::AB_ZIEL, 'start' => gmdate('Y-m-d'), 'a' => [$as[0]], 'b' => [$as[1]], 'c' => isset($as[2]) ? [$as[2]] : [], 'abc' => 1];
        update_option('sab_ab', $opt, false); delete_transient('sab_alle_asins');
    }

    public static function sc_abc($a = [], $inhalt = ''): string {
        $a = shortcode_atts(['asins' => '', 't1' => '', 't2' => '', 't3' => ''], (array) $a);
        $as = [];
        foreach (explode(',', (string) $a['asins']) as $x) { $x = self::asin(trim($x)); if (strlen($x) === 10 && !in_array($x, $as, true)) { $as[] = $x; } }
        $as = array_slice($as, 0, 3);
        if (count($as) < 2 || (function_exists('is_feed') && is_feed())) { return ''; }
        $id = substr(md5('abc|' . implode(',', $as)), 0, 8);
        self::$genutzt = true; self::$karten = true;
        $panes = []; self::$ab_in = true; $o = ++self::$ab_n;
        foreach ($as as $i => $asin) {
            self::$ab_ctx = ['slot' => 'ab-' . $id, 'var' => chr(65 + $i)];
            $h = self::sc_karte(['asin' => $asin, 'stil' => 'einzel', 'titel' => (string) $a['t' . ($i + 1)]]);
            if ($h === '') { self::$ab_ctx = null; self::$ab_in = false; return ''; }
            $panes[] = $h;
        }
        self::$ab_ctx = null; self::$ab_in = false;
        self::abc_anmelden($id, $as);
        $zahlen = self::ab_editor() ? self::abc_zahlen($id, $as) : '';
        return '<style id="sab-abc-css-' . $o . '">' . self::ABC_CSS . '</style><div class="sab-abc">' . self::ab_huelle($id, $panes, $o) . $zahlen . '</div>';
    }

    /** Auswertung für angemeldete Redakteure (A/B/C: Aufrufe, Klicks, Klickrate, Stand). */
    public static function abc_zahlen(string $id, array $as): string {
        $z = self::ab_zahlen(); $d = $z[$id] ?? []; $o = self::ab_optionen()[$id] ?? [];
        $ziel = max(1, (int) ($o['ziel'] ?? self::AB_ZIEL));
        $g = []; foreach (['A', 'B', 'C'] as $i => $v) { if (isset($as[$i])) { $g[$v] = [(int) ($d['v'][$v]['n'] ?? 0), (int) ($d['v'][$v]['k'] ?? 0)]; } }
        $r = self::ab_bewerten_n($g, $ziel, $id);
        $zeilen = '';
        foreach ($g as $v => [$n, $k]) {
            $link = esc_url(add_query_arg('sab_ab', $v));
            $zeilen .= '<div style="margin:2px 0"><strong>' . $v . '</strong> (<a href="' . $link . '">ansehen</a>) ' . esc_html($as[ord($v) - 65]) . ': ' . number_format($n, 0, ',', '.') . ' Aufrufe · ' . number_format($k, 0, ',', '.') . ' Klicks · ' . self::ab_pct($n > 0 ? $k / $n : 0.0) . '</div>';
        }
        [, $kurz, $lang] = self::ab_status_text($r);
        $seit = !empty($o['start']) ? gmdate('d.m.Y', (int) strtotime($o['start'] . ' 00:00:00 UTC')) : '';
        return '<div class="sab-ab-zahlen" style="margin:.6em 0;padding:8px 12px;border:2px dashed #8a5a00;border-radius:12px;background:#fffaf0;color:#3a2a00;font:13px/1.45 system-ui,sans-serif">'
            . '<div style="font-weight:700">⚖ ABC-Test · nur für dich sichtbar, nicht gezählt</div>' . $zeilen
            . '<div style="margin-top:4px"><strong>' . esc_html($kurz) . '.</strong> ' . esc_html($lang) . '</div>'
            . '<div style="font-size:12px;opacity:.8">' . ($seit !== '' ? 'Seit ' . $seit . ' · ' : '') . number_format((int) $r['gesamt'], 0, ',', '.') . ' von ' . number_format($ziel, 0, ',', '.') . ' Aufrufen</div></div>';
    }


    // ---------- Button-Test (ab 0.99.2): seitenweit, Variante wechselt mit dem Kalendertag (UTC), nichts wird gespeichert ----------
    // Vier Varianten (ab 0.99.15), alle Text „Angebot bei Amazon“, kleiner als bisher: A = Grün dezent (weiß, grüner Rand, Crawler sehen immer A), B = Grün auffällig (gefüllt), C = Orange dezent, D = Orange auffällig (gefüllt).
    // Alle Besucher sehen am selben Tag dieselbe Variante: kein Cookie, kein localStorage, keine Einwilligung nötig. Die Texte werden nur auf deutschen Seiten getauscht.
    // Vorschau für Administratoren: ?sab_button=A, B oder C. Ein/Aus: Reiter Werbeanteil, Haken „Button-Test“.
    const BUTTON_ID = 'b7e5a002';
    const BTN_CSS = 'html[data-sab-btn] .sab-karte-cta-l,html[data-sab-btn] .sab-karte-btn,html[data-sab-btn] .sab-wbtn{font-size:.88em!important;padding:.3em .8em!important;min-height:0!important;line-height:1.2!important;font-weight:500!important;box-shadow:none!important;white-space:nowrap!important;gap:.8em!important;column-gap:.9em!important;text-align:center!important;justify-content:center!important}html[data-sab-btn] .sab-karte-cta-l svg,html[data-sab-btn] .sab-karte-cta-l .sab-pfeil{margin-left:.5em!important}'
        . 'html[data-sab-btn=A] .sab-karte-cta-l,html[data-sab-btn=A] .sab-karte-btn,html[data-sab-btn=A] .sab-wbtn{background:#fff!important;color:#1f5f4a!important;border:1px solid #a9c8ac!important}'
        . 'html[data-sab-btn=B] .sab-karte-cta-l,html[data-sab-btn=B] .sab-karte-btn,html[data-sab-btn=B] .sab-wbtn{background:#1f5f4a!important;color:#fff!important;border:1px solid #1f5f4a!important}'
        . 'html[data-sab-btn=C] .sab-karte-cta-l,html[data-sab-btn=C] .sab-karte-btn,html[data-sab-btn=C] .sab-wbtn{background:#fff!important;color:#a14a08!important;border:1px solid #efc08f!important}'
        . 'html[data-sab-btn=D] .sab-karte-cta-l,html[data-sab-btn=D] .sab-karte-btn,html[data-sab-btn=D] .sab-wbtn{background:#b85408!important;color:#fff!important;border:1px solid #b85408!important}'
        . 'html[data-sab-btn=A] body .sab-wb a.sab-wbtn{background:#fff!important;color:#1f5f4a!important;border:1px solid #a9c8ac!important}html[data-sab-btn=B] body .sab-wb a.sab-wbtn{background:#1f5f4a!important;color:#fff!important;border:1px solid #1f5f4a!important}html[data-sab-btn=C] body .sab-wb a.sab-wbtn{background:#fff!important;color:#a14a08!important;border:1px solid #efc08f!important}html[data-sab-btn=D] body .sab-wb a.sab-wbtn{background:#b85408!important;color:#fff!important;border:1px solid #b85408!important}';

    public static function button_vorschau(): string {
        return (isset($_GET['sab_button']) && preg_match('/^[ABCD]$/', (string) $_GET['sab_button']) && current_user_can('manage_options')) ? (string) $_GET['sab_button'] : '';
    }

    public static function button_anmelden(): void {
        $opt = self::ab_optionen();
        if (!empty($opt[self::BUTTON_ID]['an'])) { return; }
        $o = $opt[self::BUTTON_ID] ?? ['ziel' => 2000, 'a' => [], 'b' => [], 'c' => [], 'btn' => 1];
        $o['an'] = 1; $o['btn'] = 1; if (empty($o['start'])) { $o['start'] = gmdate('Y-m-d'); }
        $opt[self::BUTTON_ID] = $o; update_option('sab_ab', $opt, false); delete_transient('sab_alle_asins');
    }

    public static function button_skript(): void {
        if (is_admin() || (function_exists('is_feed') && is_feed())) { return; }
        $vor = self::button_vorschau(); $an = get_option('sab_btn_test') === '1';
        if (!$an && $vor === '') { return; }
        if (!self::$genutzt && !self::$karten && !self::$widget_benutzt) { return; }
        if ($an) { self::button_anmelden(); }
        $de = strncasecmp((string) get_locale(), 'de', 2) === 0 ? 'true' : 'false';
        $ed = self::ab_editor() ? 'true' : 'false';
        echo '<style id="sab-btn-css">' . self::BTN_CSS . '</style><script id="sab-btn-js">(function(I,P,DE,ED){var d=document,h=d.documentElement,bot=' . self::AB_BOT_JS . ',v=P||(bot?"A":"ABCD".charAt(Math.floor(Date.now()/864e5)%4)),T={A:"Angebot bei Amazon",B:"Angebot bei Amazon",C:"Angebot bei Amazon",D:"Angebot bei Amazon"},n=0;h.setAttribute("data-sab-btn",v);'
            . 'function ap(){var i,s=d.querySelectorAll(".sab-karte-cta-l,.sab-karte-btn,.sab-wbtn");for(i=0;i<s.length;i++){var e=s[i];if(e.getAttribute("data-sb"))continue;e.setAttribute("data-sb","1");n++;if(DE&&T[v]&&/Amazon/i.test(e.textContent)&&!e.children.length)e.textContent=T[v]}'
            . 'var a=d.querySelectorAll("a[data-sab-asin]:not([data-sab-slot])");for(i=0;i<a.length;i++){a[i].setAttribute("data-sab-slot","ab-"+I);a[i].setAttribute("data-sab-var",v)}}'
            . 'ap();if(d.readyState==="loading")d.addEventListener("DOMContentLoaded",ap);setTimeout(ap,800);setTimeout(ap,2500);'
            . 'if(window.MutationObserver){try{new MutationObserver(function(){ap()}).observe(d.documentElement,{childList:true,subtree:true})}catch(x){}}'
            . 'if(!bot&&!P&&!ED){(window.sabAB=window.sabAB||[]).push({b:I,v:v})}})(' . wp_json_encode(self::BUTTON_ID) . ',' . wp_json_encode($vor) . ',' . $de . ',' . $ed . ');</script>';
        if (self::ab_editor() && $an) { echo self::button_zahlen(); }
    }

    /** Kleines Feld unten links, nur für Angemeldete: Zahlen der drei Button-Typen. */
    public static function button_zahlen(): string {
        $z = self::ab_zahlen(); $d = $z[self::BUTTON_ID] ?? []; $o = self::ab_optionen()[self::BUTTON_ID] ?? [];
        $ziel = max(1, (int) ($o['ziel'] ?? 3000));
        $g = []; foreach (['A', 'B', 'C', 'D'] as $v) { $g[$v] = [(int) ($d['v'][$v]['n'] ?? 0), (int) ($d['v'][$v]['k'] ?? 0)]; }
        $r = self::ab_bewerten_n($g, $ziel, self::BUTTON_ID);
        $nm = ['A' => 'A Grün dezent', 'B' => 'B Grün auffällig', 'C' => 'C Orange dezent', 'D' => 'D Orange auffällig'];
        $zeilen = '';
        foreach ($g as $v => [$n, $k]) { $zeilen .= '<div>' . esc_html($nm[$v]) . ': ' . number_format($n, 0, ',', '.') . ' Aufrufe · ' . number_format($k, 0, ',', '.') . ' Klicks · ' . self::ab_pct($n > 0 ? $k / $n : 0.0) . '</div>'; }
        [, $kurz] = self::ab_status_text($r);
        $heute = ['A', 'B', 'C', 'D'][((int) floor(time() / 86400)) % 4];
        return '<details class="sab-ab-zahlen" style="position:fixed;left:10px;bottom:10px;z-index:99998;max-width:360px;padding:4px 10px;border:2px dashed #8a5a00;border-radius:12px;background:#fffaf0;color:#3a2a00;font:12px/1.45 system-ui,sans-serif;box-shadow:0 2px 8px rgba(0,0,0,.2)">'
            . '<summary style="cursor:pointer;font-weight:700">⚖ Button-Test · heute: ' . $heute . '</summary><div style="padding:4px 0 6px">' . $zeilen . '<div><strong>' . esc_html($kurz) . '</strong> · ' . number_format((int) $r['gesamt'], 0, ',', '.') . ' von ' . number_format($ziel, 0, ',', '.') . '</div>'
            . '<div style="font-size:11px;opacity:.8">Nur für dich sichtbar. Vorschau: ?sab_button=A, B, C oder D · Je Tag eine Variante, nichts wird gespeichert.</div></div></details>';
    }

    // ---------- Zufallspool: aus mehreren Produkten eines Viererblocks sieht jeder Besucher zwei ----------
    // Im HTML stehen nur zwei Amazon-Links. Die übrigen Karten liegen ohne href in <template>. Gezählt wird eine Sichtung erst,
    // wenn die Karte mindestens zur Hälfte eine Sekunde lang im Bild war (oder angeklickt wurde). Keine Extra-Anfrage beim Anzeigen.
    const POOL_MAX = 12;

    public static function pool_alle(): array { $o = get_option('sab_pool', []); return is_array($o) ? $o : []; }

    public static function pool_aktiv(): array {
        return array_filter(self::pool_alle(), fn($o) => !empty($o['an']) && count((array) ($o['p'] ?? [])) >= 2);
    }

    public static function pool_tabelle(): string { global $wpdb; return $wpdb->prefix . 'sab_pool'; }

    public static function pool_db(): void {
        global $wpdb;
        if (!isset($wpdb) || get_option('sab_pool_db') === '1') { return; }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $t = self::pool_tabelle();
        dbDelta("CREATE TABLE $t (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            block CHAR(8) NOT NULL,
            asin CHAR(10) NOT NULL,
            tag DATE NOT NULL,
            pfad VARCHAR(190) NOT NULL DEFAULT '',
            n INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY zaehler (block, asin, tag, pfad)
        ) {$wpdb->get_charset_collate()};");
        update_option('sab_pool_db', '1', false);
    }

    /** Vom Messskript: gesehene Karten. Nur Produkte eines laufenden Pools, je Meldung höchstens acht. */
    public static function pool_zaehlen(array $liste, string $pfad): void {
        global $wpdb;
        $akt = self::pool_aktiv(); if (!$akt) { return; }
        $pf = self::pfad_sauber($pfad); $tag = gmdate('Y-m-d'); $z = [];
        foreach (array_slice($liste, 0, 8) as $e) {
            if (!is_array($e)) { continue; }
            $b = (string) ($e['b'] ?? ''); $a = (string) ($e['a'] ?? '');
            if (!preg_match('/^[a-f0-9]{8}$/', $b) || empty($akt[$b]) || !in_array($a, (array) $akt[$b]['p'], true)) { continue; }
            $z[] = $wpdb->prepare('(%s, %s, %s, %s, 1)', $b, $a, $tag, $pf);
        }
        if (!$z) { return; }
        self::pool_db();
        $wpdb->query('INSERT INTO ' . self::pool_tabelle() . ' (block, asin, tag, pfad, n) VALUES ' . implode(', ', $z) . ' ON DUPLICATE KEY UPDATE n = n + 1');
    }

    /** Sichtungen und Klicks je Produkt seit dem Start. @return array<string,array{n:int,k:int}> */
    public static function pool_zahlen(string $id, array $o): array {
        global $wpdb; $out = [];
        foreach ((array) ($o['p'] ?? []) as $a) { $out[(string) $a] = ['n' => 0, 'k' => 0]; }
        if (!isset($wpdb) || !method_exists($wpdb, 'get_results')) { return $out; }
        self::pool_db();
        $seit = (string) ($o['start'] ?? gmdate('Y-m-d'));
        foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT asin, SUM(n) n FROM ' . self::pool_tabelle() . ' WHERE block = %s AND tag >= %s GROUP BY asin', $id, $seit), ARRAY_A) as $r) { if (isset($out[$r['asin'] ?? ''])) { $out[$r['asin']]['n'] = (int) $r['n']; } }
        foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT asin, COUNT(*) n FROM ' . self::klicktabelle() . ' WHERE slot = %s AND ts >= %s GROUP BY asin', 'pool-' . $id, $seit . ' 00:00:00'), ARRAY_A) as $r) { if (isset($out[$r['asin'] ?? ''])) { $out[$r['asin']]['k'] = (int) $r['n']; } }
        return $out;
    }

    /** Eine Karte des Pools; Klicks tragen den Platz „pool-<id>“. */
    public static function pool_karte(string $id, string $shortcode): string {
        self::$ab_in = true; self::$ab_ctx = ['slot' => 'pool-' . $id, 'var' => ''];
        $h = do_shortcode($shortcode);
        self::$ab_ctx = null; self::$ab_in = false;
        return strpos(ltrim($h), '<div class="sab-karte') === 0 ? $h : '';
    }

    /** Ersetzt den Viererblock. Leer = Pool nicht nutzbar, dann bleibt der Block wie im Artikel. */
    public static function pool_html(string $id, string $inhalt): string {
        $o = self::pool_aktiv()[$id] ?? null; if (!$o) { return ''; }
        $ed = self::ab_editor();
        preg_match_all('#\[amz_karte\b[^\]]*\]#i', $inhalt, $m);
        $eigen = [];
        foreach ($m[0] as $sc) { $x = self::ab_karten_asins([$sc]); if ($x) { $eigen[$x[0]] = $sc; } }
        // erst die Produkte aus dem Artikel in ihrer Reihenfolge, dann die hinzugefügten (die zählen nicht als Stelle im Artikel)
        $pool = array_map('strval', (array) $o['p']);
        $reihe = array_merge(array_values(array_intersect(array_keys($eigen), $pool)), array_values(array_diff($pool, array_keys($eigen))));
        $karten = [];
        foreach ($reihe as $a) {
            $drin = isset($eigen[$a]);
            if (!$drin) { self::$ord_aus = true; }
            $h = self::pool_karte($id, $drin ? $eigen[$a] : '[amz_karte asin="' . $a . '"]');
            self::$ord_aus = false;
            if ($h === '' || (!$ed && strpos($h, 'class="sab-weg"') !== false)) { continue; }   // nicht lieferbar: Besucher bekommen es nicht
            $karten[$a] = $h;
        }
        if (count($karten) < 2) { return ''; }
        self::$genutzt = true; self::$karten = true;
        $auf = '<div class="sab-karten" style="grid-template-columns:repeat(2,minmax(0,1fr))" data-sab-pool="' . $id . '" data-sab-abx="' . $id . '">';
        if ($ed) { return self::pool_panel($id, $o, true) . $auf . implode('', $karten) . '</div>'; }
        $auf = str_replace(' data-sab-abx="' . $id . '"', '', $auf);
        // Zwei Karten offen (wechseln täglich), der Rest ohne Link im <template>
        $schl = array_keys($karten); $n = count($schl); $s = self::ab_tagesvariante($n);
        $offen = [$schl[$s], $schl[($s + 1) % $n]];
        $h = ''; $rest = '';
        foreach ($karten as $a => $k) {
            if (in_array($a, $offen, true)) { $h .= $k; } else { $rest .= str_replace(' href="', ' data-sab-h="', $k); }
        }
        return $auf . $h . '</div>' . ($rest !== '' ? '<template data-sab-pt="' . $id . '">' . $rest . '</template>' : '') . self::pool_js($id);
    }

    public static function pool_js(string $id): string {
        // Definition steht bei jeder Box dabei (mit „||“): so fehlt sie auch dann nicht, wenn ein anderes Plugin den Inhalt vorab einmal rendert
        $s = 'window.sabPool=window.sabPool||function(id,U){if(' . self::AB_BOT_JS . ')return;'
               . 'var all=document.querySelectorAll(\'.sab-karten[data-sab-pool="\'+id+\'"]\'),b=all[all.length-1],ts=document.querySelectorAll(\'template[data-sab-pt="\'+id+\'"]\'),t=ts[ts.length-1];if(!b)return;'
               . 'var L=[].slice.call(b.children),i,j,x;if(t)L=L.concat([].slice.call(t.content.cloneNode(true).children));'
               . 'for(i=L.length-1;i>0;i--){j=Math.floor(Math.random()*(i+1));x=L[i];L[i]=L[j];L[j]=x}L=L.slice(0,2);'
               . 'while(b.firstChild)b.removeChild(b.firstChild);'
               . 'L.forEach(function(k){[].forEach.call(k.querySelectorAll("[data-sab-h]"),function(a){a.setAttribute("href",a.getAttribute("data-sab-h"))});b.appendChild(k);'
               . 'var l=k.querySelector("a[data-sab-asin]"),done=0,tm;if(!l)return;'
               . 'function Z(){if(done)return;done=1;try{navigator.sendBeacon(U,new Blob([JSON.stringify({id:Math.random().toString(36).slice(2,10),pool:[{b:id,a:l.getAttribute("data-sab-asin")}],pfad:location.pathname})],{type:"text/plain"}))}catch(e){}}'
               . 'k.addEventListener("click",Z,true);k.addEventListener("auxclick",Z,true);'
               . 'if(window.IntersectionObserver){var o=new IntersectionObserver(function(es){var e=es[es.length-1];clearTimeout(tm);if(e.intersectionRatio>=.5)tm=setTimeout(function(){if(document.visibilityState!=="hidden"){Z();o.disconnect()}},1000)},{threshold:[0,.5]});o.observe(k)}})};';
        return '<script>' . $s . 'window.sabPool(' . wp_json_encode($id) . ',' . wp_json_encode(esc_url_raw(rest_url('sab/v1/m'))) . ')</script>';
    }

    /** Nur für Redakteure: Zahlen je Produkt, beste Klickrate oben; mit $knoepfe Produkt entfernen/hinzufügen und Pool beenden. */
    public static function pool_panel(string $id, array $o, bool $knoepfe): string {
        $z = self::pool_zahlen($id, $o);
        $rate = fn($x) => $x['n'] > 0 ? min(1.0, $x['k'] / $x['n']) : 0.0;
        uasort($z, fn($a, $b) => [$rate($b), $b['n']] <=> [$rate($a), $a['n']]);
        $min = $z ? min(array_column($z, 'n')) : 0; $klicks = array_sum(array_column($z, 'k'));
        $reif = $min >= 500 && $klicks >= 10; $best = $z ? $rate(reset($z)) : 0.0;
        $seit = !empty($o['start']) ? gmdate('d.m.Y', (int) strtotime($o['start'] . ' 00:00:00 UTC')) : '';
        $kn = 'font:600 12px sans-serif;padding:2px 8px;border:1px solid #8a5a00;border-radius:10px;background:#fff;color:#8a5a00;cursor:pointer';
        $h = '<div class="sab-pool-panel" data-sab-pp="' . $id . '" style="margin:.6em 0;padding:10px 12px;border:2px dashed #8a5a00;border-radius:12px;background:#fffaf0;color:#3a2a00;font:14px/1.45 system-ui,sans-serif">'
           . '<div style="font-weight:700">🎲 Zufallspool · nur für dich sichtbar</div>'
           . '<div style="font-size:12px;opacity:.8">Besucher sehen zufällig 2 von ' . count($z) . '. Sichtung = 1 Sekunde im Bild.' . ($seit !== '' ? ' Seit ' . $seit . '.' : '') . '</div>';
        $i = 0;
        foreach ($z as $a => $x) {
            $p = self::produkt((string) $a, self::land(''));
            $name = (string) (self::produkte()[$a] ?? ($p['titel'] ?? $a));
            $marke = '';
            if ($reif && $i === 0 && $best > 0) { $marke = ' <strong>★ vorn</strong>'; }
            elseif ($reif && $best > 0 && self::rn_wilson_oben((float) $x['k'], (float) $x['n']) < $best) { $marke = ' <strong style="color:#a00">klar schwächer</strong>'; }
            $h .= '<div style="display:flex;flex-wrap:wrap;gap:4px 10px;align-items:center;padding:5px 0;border-top:1px solid #eadfc4">'
                . '<span style="flex:1 1 180px;min-width:0;overflow-wrap:anywhere">' . esc_html(mb_substr($name, 0, 60)) . '</span>'
                . '<span style="white-space:nowrap">' . number_format($x['n'], 0, ',', '.') . ' Sichtungen · ' . number_format($x['k'], 0, ',', '.') . ' Klicks · <strong>' . self::ab_pct($rate($x)) . '</strong>' . $marke . '</span>'
                . ($knoepfe && count($z) > 2 ? '<button type="button" style="' . $kn . '" data-sab-pa="weg" data-asin="' . esc_attr((string) $a) . '">entfernen</button>' : '')
                . '</div>';
            $i++;
        }
        if (!$reif) { $h .= '<div style="margin-top:4px">Noch zu früh für ein Urteil (ab 500 Sichtungen je Produkt und 10 Klicks).</div>'; }
        if ($knoepfe) {
            $h .= '<div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px">'
                . (count($z) < self::POOL_MAX ? '<input type="text" placeholder="ASIN oder Amazon-Link" style="flex:1 1 160px;min-width:0;padding:4px 6px;border:1px solid #bbb;border-radius:6px"><button type="button" style="' . $kn . '" data-sab-pa="dazu">+ dazunehmen</button>' : '')
                . '<button type="button" style="' . $kn . '" data-sab-pa="aus">Pool beenden</button></div>';
        }
        return $h . '</div>';
    }

    

    

    // ---- Mathe: zwei Klickraten vergleichen ----

    /** Standardnormalverteilung, Verteilungsfunktion (Abramowitz/Stegun 26.2.17, Fehler < 1e-7). */
    public static function ab_phi(float $x): float {
        $t = 1 / (1 + 0.2316419 * abs($x)); $d = 0.3989423 * exp(-$x * $x / 2);
        $p = $d * $t * (0.3193815 + $t * (-0.3565638 + $t * (1.781478 + $t * (-1.821256 + $t * 1.330274))));
        return $x > 0 ? 1 - $p : $p;
    }

    /** Wilson-Bereich (95 %) für eine Rate. @return array{0:float,1:float} */
    public static function ab_wilson(int $k, int $n): array {
        if ($n < 1) { return [0.0, 0.0]; }
        $z = 1.959964; $p = $k / $n; $z2 = $z * $z;
        $mitte = ($p + $z2 / (2 * $n)) / (1 + $z2 / $n);
        $halb = $z * sqrt($p * (1 - $p) / $n + $z2 / (4 * $n * $n)) / (1 + $z2 / $n);
        return [max(0.0, $mitte - $halb), min(1.0, $mitte + $halb)];
    }

    /** Besuche je Variante, damit eine Rate $p1 gegen $p2 mit 80 % Trefferquote (5 % Fehlalarm) erkannt wird. */
    public static function ab_bedarf(float $p1, float $p2): ?int {
        $d = abs($p1 - $p2);
        if ($d < 1e-9 || $p1 <= 0 && $p2 <= 0) { return null; }
        $n = pow(1.959964 + 0.841621, 2) * ($p1 * (1 - $p1) + $p2 * (1 - $p2)) / ($d * $d);
        return $n > 5000000 ? null : (int) ceil($n);
    }

    /**
     * Kleinster Unterschied (absolut), den ein Test mit $n Besuchen je Variante bei der Rate $p mit 80 % Trefferquote erkennt.
     */
    public static function ab_kleinster_unterschied(float $p, int $n): float {
        if ($n < 1 || $p <= 0 || $p >= 1) { return 0.0; }
        return (1.959964 + 0.841621) * sqrt(2 * $p * (1 - $p) / $n);
    }

    /**
     * Auswertung eines Tests. n = Einblendungen, k = Klicks je Variante; $ziel = Besuche insgesamt.
     * @return array<string,mixed>
     */
    public static function ab_bewerten(int $nA, int $kA, int $nB, int $kB, int $ziel = self::AB_ZIEL): array {
        $pA = $nA > 0 ? min(1, $kA / $nA) : 0.0; $pB = $nB > 0 ? min(1, $kB / $nB) : 0.0;
        $r = ['nA' => $nA, 'kA' => $kA, 'nB' => $nB, 'kB' => $kB, 'pA' => $pA, 'pB' => $pB, 'ziel' => $ziel, 'gesamt' => $nA + $nB];
        $r['sdA'] = sqrt($pA * (1 - $pA)); $r['sdB'] = sqrt($pB * (1 - $pB));   // Streuung eines einzelnen Besuchs (Klick ja/nein)
        $r['seA'] = $nA > 0 ? sqrt($pA * (1 - $pA) / $nA) : 0.0; $r['seB'] = $nB > 0 ? sqrt($pB * (1 - $pB) / $nB) : 0.0;   // Standardfehler der Rate
        $r['ciA'] = self::ab_wilson($kA, $nA); $r['ciB'] = self::ab_wilson($kB, $nB);
        $r['fortschritt'] = $ziel > 0 ? min(1, ($nA + $nB) / $ziel) : 1.0;
        $r['status'] = 'leer'; $r['sieger'] = ''; $r['p_wert'] = null; $r['wahrsch_A'] = null; $r['diff'] = $pA - $pB; $r['diff_ci'] = [0.0, 0.0]; $r['noch'] = null; $r['kleinster'] = null;
        if ($nA < 1 || $nB < 1) { return $r; }
        $sd = sqrt($r['seA'] ** 2 + $r['seB'] ** 2);
        $r['diff_ci'] = [$r['diff'] - 1.959964 * $sd, $r['diff'] + 1.959964 * $sd];
        // Zweiseitiger Test auf gleiche Raten (gemeinsame Rate unter der Annahme „kein Unterschied“)
        $pg = ($kA + $kB) / ($nA + $nB); $se0 = sqrt($pg * (1 - $pg) * (1 / $nA + 1 / $nB));
        if ($se0 > 0) { $z = $r['diff'] / $se0; $r['z'] = $z; $r['p_wert'] = min(1.0, 2 * (1 - self::ab_phi(abs($z)))); }
        // Wahrscheinlichkeit „A ist wirklich besser“: Beta-Verteilungen (Gleichverteilung als Startwissen), Normalnäherung der Differenz
        $aA = 1 + $kA; $bA = 1 + $nA - $kA; $aB = 1 + $kB; $bB = 1 + $nB - $kB;
        $mA = $aA / ($aA + $bA); $mB = $aB / ($aB + $bB);
        $vA = $aA * $bA / ((($aA + $bA) ** 2) * ($aA + $bA + 1)); $vB = $aB * $bB / ((($aB + $bB) ** 2) * ($aB + $bB + 1));
        $r['wahrsch_A'] = self::ab_phi(($mA - $mB) / sqrt($vA + $vB));
        $mehr = max($r['wahrsch_A'], 1 - $r['wahrsch_A']); $vorn = $r['wahrsch_A'] >= 0.5 ? 'A' : 'B';
        $r['sicherheit'] = $mehr; $r['vorn'] = $vorn;
        $nm = min($nA, $nB);
        $nb = self::ab_bedarf($pA, $pB);
        $r['noch'] = $nb === null ? null : max(0, $nb - $nm);
        $r['bedarf'] = $nb;
        $pm = ($pA + $pB) / 2;
        $r['kleinster'] = $pm > 0 ? self::ab_kleinster_unterschied($pm, (int) max(1, $ziel / 2)) : null;   // bei Ziel-Besuchen, je Hälfte
        if ($nA + $nB < $ziel) { $r['status'] = 'laeuft'; return $r; }
        if ($kA + $kB < 10) { $r['status'] = 'wenig'; return $r; }
        if ($r['p_wert'] !== null && $r['p_wert'] < 0.05) { $r['status'] = 'klar'; $r['sieger'] = $vorn; }
        elseif ($mehr >= 0.90) { $r['status'] = 'tendenz'; $r['sieger'] = $vorn; }
        else { $r['status'] = 'gleich'; }
        return $r;
    }


    // ---- Einzelprodukt-Test: eine Karte gegen ein anderes Produkt (nur [amz_karte]) ----
    public static bool $ab_in = false;

    /** Laufender Test für diese ASIN: ['id' => …, 'b' => ASIN] oder null. */
    const ETIKETT_ID = 'e7a90001';
    /** Partnernetzwerke (Nicht-Amazon, nicht eBay), deren Links der Reiter Partnerlinks zählt; dazu jeder externe Link mit rel=sponsored. */
    const PARTNER_NETZE = 'awin1\\.com|(?:^|\\.)awin\\.com|zenaps\\.com|tradedoubler|adcell|belboon|partnerize|prf\\.hn|effiliation|webgains|digistore24|tarifcheck|financeads|ad\\.zanox';
    const BEWEGUNG_ID = 'e7a90002';
    public static string $bw_var = '';
    const ETIKETT_TEXTE = ['de' => 'Empfehlung', 'es' => 'Recomendado', 'fr' => 'Recommandé', 'it' => 'Consigliato', 'co.uk' => 'Recommended', 'com' => 'Recommended', 'ca' => 'Recommended', 'com.au' => 'Recommended'];

    /** Etikett-Test (Reiter A/B-Tests): ein Test für alle Einzelkarten, mit und ohne kleines Etikett. Nie für tötende oder gesperrte Produkte. @return array{id:string,text:string}|null */
    public static function etikett_test(string $asin): ?array {
        $o = (array) get_option('sab_etikett', []); if (empty($o['an'])) { return null; }
        $ab = self::ab_optionen()[self::ETIKETT_ID] ?? null; if (!$ab || empty($ab['an'])) { return null; }
        $land = self::land(''); $text = trim((string) ($o['text'] ?? '')) !== '' ? trim((string) $o['text']) : (self::ETIKETT_TEXTE[$land] ?? 'Recommended');
        $namen = self::produkte(); $st = get_option('sab_uebersicht_stand_' . $land); $it = is_array($st) ? (array) ($st['items'] ?? []) : [];
        if (self::toetend(($namen[$asin] ?? '') . ' ' . (string) ($it[$asin]['titel'] ?? ''))) { return null; }
        if (in_array($asin, array_map('strtoupper', array_map('strval', (array) get_option('sab_rot_sperre', []))), true)) { return null; }
        return ['id' => self::ETIKETT_ID, 'text' => $text];
    }

    public static function etikett_html(array $a, array $et): string {
        self::$ab_in = true; $o = ++self::$ab_n;
        self::$ab_ctx = ['slot' => 'ab-' . $et['id'], 'var' => 'A']; $ha = self::sc_karte($a);
        $b = $a; $b['etikett'] = $et['text'];
        self::$ab_ctx = ['slot' => 'ab-' . $et['id'], 'var' => 'B']; $hb = self::sc_karte($b);
        self::$ab_ctx = null; self::$ab_in = false;
        if ($ha === '' || $hb === '') { return ''; }
        return self::ab_huelle($et['id'], [$ha, $hb], $o);
    }

    

    /** Bewegungstest für Buch-Widgets in der Seitenleiste: A ohne Bewegung, B Wackeln und Glanz, C Insekt landet auf Blume. Aus per Standard. */
    public static function bewegung_test(): ?array {
        if (empty(((array) get_option('sab_bewegung', []))['an'])) { return null; }
        $ab = self::ab_optionen()[self::BEWEGUNG_ID] ?? null;
        return ($ab && !empty($ab['an'])) ? ['id' => self::BEWEGUNG_ID] : null;
    }

    public static function bewegung_html(array $a, array $bw): string {
        self::$ab_in = true; $o = ++self::$ab_n; $panes = [];
        foreach (['A', 'B', 'C'] as $v) {
            self::$ab_ctx = ['slot' => 'ab-' . $bw['id'], 'var' => $v]; self::$bw_var = $v;
            $h = self::sc_widget($a);
            $panes[] = $h === '' ? '' : '<div class="sab-bw-' . $v . '" style="display:contents">' . $h . '</div>';
        }
        self::$ab_ctx = null; self::$ab_in = false; self::$bw_var = '';
        foreach ($panes as $x) { if ($x === '') { return ''; } }
        return self::ab_huelle($bw['id'], $panes, $o);
    }

    

    

    

    public static function ab_einzel(string $asin): ?array {
        foreach (self::ab_aktiv() as $id => $o) {
            if (!empty($o['e']) && ($o['a'][0] ?? '') === $asin && strlen((string) ($o['b'][0] ?? '')) === 10) { return ['id' => $id, 'b' => (string) $o['b'][0]]; }
        }
        return null;
    }

    /** Zwei Karten in einer Hülle (display:contents, bleibt im Raster eine Zelle); das Skript zeigt eine davon. */
    public static function ab_einzel_html(array $a, array $ez): string {
        self::$ab_in = true; $o = ++self::$ab_n;
        self::$ab_ctx = ['slot' => 'ab-' . $ez['id'], 'var' => 'A']; $ha = self::sc_karte($a);
        $b = $a; $b['asin'] = $ez['b']; $b['titel'] = ''; $b['ebay'] = ''; $b['campid'] = '';
        self::$ab_ctx = ['slot' => 'ab-' . $ez['id'], 'var' => 'B']; $hb = self::sc_karte($b);
        self::$ab_ctx = null; self::$ab_in = false;
        if ($ha === '' || $hb === '') { return ''; }
        return self::ab_huelle($ez['id'], [$ha, $hb], $o);
    }

    /** Zwei Varianten in einer Hülle (display:contents, bleibt im Raster oder in der Seitenleiste eine Zelle); das Skript zeigt eine davon. */
    /** Crawler-Skript-Teil: Suchmaschinen und Automaten bekommen nie eine andere Variante als A (und keine Messung). */
    public const AB_BOT_JS = '/bot|crawl|spider|slurp|headless|lighthouse|facebookexternalhit|preview/i.test(navigator.userAgent)||navigator.webdriver';

    /** Welche Variante steht heute im HTML (für Crawler)? Wechselt jeden Tag der Reihe nach: Tag 1 A, Tag 2 B, Tag 3 C, dann wieder A. */
    public static ?int $ab_tag = null;
    public static function ab_tagesvariante(int $n): int { return $n < 2 ? 0 : (self::$ab_tag ?? (int) floor(time() / 86400)) % $n; }

    public static function ab_huelle(string $id, array $panes, int $o): string {
        if (!self::ab_editor()) {   // Besucher und Crawler: im HTML steht nur Variante A mit Link; B und C liegen inaktiv (ohne Links) in <template> und werden nur im Browser eines Besuchers eingesetzt
            $h = ''; $pn = array_values($panes); $tv = self::ab_tagesvariante(count($pn));
            foreach ($pn as $i => $x) { $h .= $i === $tv ? '<div class="sab-ab-ep" data-v="' . chr(65 + $i) . '" style="display:contents">' . $x . '</div>' : '<template data-v="' . chr(65 + $i) . '">' . $x . '</template>'; }
            return '<div class="sab-ab-e" data-sab-abe="' . esc_attr($id) . '" data-sab-abo="' . $o . '" style="display:contents">' . $h . '</div>'
                . '<script>(function(o,id){var w=document.querySelector(\'.sab-ab-e[data-sab-abo="\'+o+\'"]\');if(!w)return;var bot=' . self::AB_BOT_JS . ',ts=w.querySelectorAll("template"),n=ts.length+1,f=(location.search.match(/[?&]sab_ab=([ABC])/)||[])[1],i=bot?0:(f?-2:Math.floor(Math.random()*n)),vis=w.querySelector(".sab-ab-ep"),v=vis.getAttribute("data-v");if(f&&f!==v){for(var q=0;q<ts.length;q++){if(ts[q].getAttribute("data-v")===f){i=q+1}}}if(i<0){i=0}'
                . 'if(i>0){var t=ts[i-1],d=document.createElement("div");d.className="sab-ab-ep";d.setAttribute("data-v",t.getAttribute("data-v"));d.style.display="contents";d.appendChild(t.content.cloneNode(true));w.replaceChild(d,vis);v=t.getAttribute("data-v")}'
                . 'if(!f&&!bot){(window.sabAB=window.sabAB||[]).push({b:id,v:v})}})(' . $o . ',' . wp_json_encode($id) . ');</script>';
        }
        $ed = self::ab_editor() ? 'true' : 'false'; $h = '';
        foreach (array_values($panes) as $i => $x) { $h .= '<div class="sab-ab-ep" data-v="' . chr(65 + $i) . '" style="display:' . ($i === 0 ? 'contents' : 'none') . '">' . $x . '</div>'; }
        return '<div class="sab-ab-e" data-sab-abe="' . esc_attr($id) . '" data-sab-abo="' . $o . '" style="display:contents">' . $h . '</div>'
            . '<script>(function(o,id,ed){var w=document.querySelector(\'.sab-ab-e[data-sab-abo="\'+o+\'"]\');if(!w)return;var p=w.children,n=p.length,f=(location.search.match(/[?&]sab_ab=([ABC])/)||[])[1],i=f?Math.min(n-1,f.charCodeAt(0)-65):(ed?0:Math.floor(Math.random()*n)),j;'
            . 'for(j=0;j<n;j++){p[j].style.setProperty("display",j===i?"contents":"none","important")}'
            . 'if(!f&&!ed){(window.sabAB=window.sabAB||[]).push({b:id,v:p[i].getAttribute("data-v")})}})(' . $o . ',' . wp_json_encode($id) . ',' . $ed . ');</script>';
    }

    // ---- Widget-Test (Seitenleiste): Buch-Karte gegen ein anderes Produkt ----
    public static function ab_widget(string $asin): ?array {
        foreach (self::ab_aktiv() as $id => $o) {
            if (!empty($o['w']) && ($o['a'][0] ?? '') === $asin && strlen((string) ($o['b'][0] ?? '')) === 10) { return ['id' => $id, 'f' => (array) ($o['wf'] ?? []), 'b' => (string) $o['b'][0], 'c' => strlen((string) ($o['c'][0] ?? '')) === 10 ? (string) $o['c'][0] : '', 'fc' => (array) ($o['wfc'] ?? [])]; }
        }
        return null;
    }

    public static function ab_widget_html(array $a, array $wz): string {
        self::$ab_in = true; $o = ++self::$ab_n;
        self::$ab_ctx = ['slot' => 'ab-' . $wz['id'], 'var' => 'A']; $ha = self::sc_widget($a);
        $b = $a; $b['asin'] = $wz['b']; $b['alt_text'] = ''; $b['alt_url'] = '';
        foreach (['titel', 'text', 'marke', 'knopf'] as $k) { $b[$k] = (string) ($wz['f'][$k] ?? ''); }
        self::$ab_ctx = ['slot' => 'ab-' . $wz['id'], 'var' => 'B']; $hb = self::sc_widget($b);
        $panes = [$ha, $hb];
        if ($wz['c'] !== '') {
            $c = $a; $c['asin'] = $wz['c']; $c['alt_text'] = ''; $c['alt_url'] = '';
            foreach (['titel', 'text', 'marke', 'knopf'] as $k) { $c[$k] = (string) ($wz['fc'][$k] ?? ''); }
            self::$ab_ctx = ['slot' => 'ab-' . $wz['id'], 'var' => 'C']; $panes[] = self::sc_widget($c);
        }
        self::$ab_ctx = null; self::$ab_in = false;
        foreach ($panes as $x) { if ($x === '') { return ''; } }
        return self::ab_huelle($wz['id'], $panes, $o);
    }

    

    


    // ---- Zweierblock-Test: ein Zweierblock gegen einen anderen Zweierblock (nicht im Artikel, nur zur Ausgabe) ----
    public static bool $ord_aus = false;

    public static function ab_karten_asins_roh(string $inhalt): array {
        preg_match_all('#\[amz_karte\b[^\]]*\]#i', $inhalt, $m);
        return self::ab_karten_asins($m[0]);
    }

    public static function ab_zweier(array $asins): ?array {
        sort($asins);
        foreach (self::ab_aktiv() as $id => $o) {
            if (empty($o['z'])) { continue; }
            $a = (array) ($o['a'] ?? []); sort($a);
            if ($a === $asins && count((array) ($o['b'] ?? [])) === 2) { return ['id' => $id, 'b' => array_values((array) $o['b'])]; }
        }
        return null;
    }

    public static function ab_zweier_html($a, string $inhalt, array $zz, array $asins): string {
        self::$ab_in = true; $o = ++self::$ab_n;
        $ha = self::sc_karten(['ab' => $zz['id'], 'abv' => 'A', 'abo' => (string) $o, 'abi' => '1'], $inhalt);
        $ib = ''; foreach ($zz['b'] as $x) { $ib .= '[amz_karte asin="' . $x . '"]'; }
        self::$ord_aus = true;   // die eingeblendeten Karten zählen nicht in der Reihenfolge der Stellen im Artikel
        $hb = self::sc_karten(['ab' => $zz['id'], 'abv' => 'B', 'abo' => (string) $o, 'abi' => '1'], $ib);
        self::$ord_aus = false; self::$ab_in = false;
        return $ha === '' || $hb === '' ? '' : self::ab_huelle($zz['id'], [$ha, $hb], $o);
    }

    

    

    

    

    

    


    /**
     * Auswertung mit drei Varianten (A, B, C). Gesamttest auf gleiche Klickraten (Chi-Quadrat, 2 Freiheitsgrade, p = e^(−χ²/2)),
     * danach die beste Variante gegen jede andere (Zweistichproben-z, Bonferroni: p mal 2) und die Wahrscheinlichkeit, die beste zu sein (Simulation).
     * @param array<string,array{0:int,1:int}> $g Buchstabe => [Einblendungen, Klicks]
     * @return array<string,mixed>
     */
    public static function ab_bewerten_n(array $g, int $ziel = self::AB_ZIEL, string $saat = 'x'): array {
        $r = ['multi' => true, 'ziel' => $ziel, 'v' => [], 'gesamt' => 0, 'status' => 'leer', 'sieger' => '', 'chi_p' => null, 'vorn' => '', 'bestwahrsch' => [], 'vgl' => [], 'noch' => null, 'kleinster' => null];
        $N = $K = 0; $min = PHP_INT_MAX;
        foreach ($g as $b => [$n, $k]) {
            $p = $n > 0 ? min(1, $k / $n) : 0.0;
            $r['v'][$b] = ['n' => $n, 'k' => $k, 'p' => $p, 'sd' => sqrt($p * (1 - $p)), 'se' => $n > 0 ? sqrt($p * (1 - $p) / $n) : 0.0, 'ci' => self::ab_wilson($k, $n)];
            $N += $n; $K += $k; $min = min($min, $n);
        }
        $r['gesamt'] = $N; $r['fortschritt'] = $ziel > 0 ? min(1, $N / $ziel) : 1.0;
        if ($min < 1) { return $r; }
        $pg = $K / $N; $chi = 0.0;
        if ($pg > 0 && $pg < 1) { foreach ($r['v'] as $x) { $chi += pow($x['k'] - $x['n'] * $pg, 2) / ($x['n'] * $pg * (1 - $pg)); } $r['chi'] = $chi; $df = count($r['v']) - 1; $r['chi_p'] = $df <= 1 ? (2 * (1 - self::ab_phi(sqrt($chi)))) : ($df === 2 ? exp(-$chi / 2) : (2 * (1 - self::ab_phi(sqrt($chi)))) + sqrt(2 * $chi / M_PI) * exp(-$chi / 2)); }
        uasort($r['v'], fn($a, $b) => $b['p'] <=> $a['p']);   // beste zuerst
        $letters = array_keys($r['v']); $best = $letters[0]; $r['vorn'] = $best; $zweite = $letters[1];
        foreach (array_slice($letters, 1) as $b) {
            $x = $r['v'][$b]; $y = $r['v'][$best];
            $pp = ($x['k'] + $y['k']) / ($x['n'] + $y['n']); $se0 = sqrt($pp * (1 - $pp) * (1 / $x['n'] + 1 / $y['n']));
            $z = $se0 > 0 ? ($y['p'] - $x['p']) / $se0 : 0.0; $pw = $se0 > 0 ? 2 * (1 - self::ab_phi(abs($z))) : 1.0;
            $r['vgl'][$b] = ['p' => min(1.0, $pw), 'p_korr' => min(1.0, $pw * (count($letters) - 1)), 'diff' => $y['p'] - $x['p']];
        }
        // Wahrscheinlichkeit, die beste zu sein (Normalnäherung der Beta-Verteilungen, feste Saat => stabile Anzeige)
        mt_srand(crc32($saat)); $zaehl = array_fill_keys($letters, 0); $T = 6000;
        $par = [];
        foreach ($r['v'] as $b => $x) { $a1 = 1 + $x['k']; $b1 = 1 + $x['n'] - $x['k']; $par[$b] = [$a1 / ($a1 + $b1), sqrt($a1 * $b1 / ((($a1 + $b1) ** 2) * ($a1 + $b1 + 1)))]; }
        for ($t = 0; $t < $T; $t++) {
            $bm = -1.0; $bb = '';
            foreach ($par as $b => [$m, $sd]) { $u1 = (mt_rand(1, 2147483646)) / 2147483647; $u2 = mt_rand(1, 2147483646) / 2147483647; $v = $m + $sd * sqrt(-2 * log($u1)) * cos(2 * M_PI * $u2); if ($v > $bm) { $bm = $v; $bb = $b; } }
            $zaehl[$bb]++;
        }
        foreach ($zaehl as $b => $c) { $r['bestwahrsch'][$b] = $c / $T; }
        $r['sicherheit'] = $r['bestwahrsch'][$best];
        $za = 2.241403; $zb = 0.841621;   // zweiseitig 5 % geteilt durch 2 Vergleiche, Trefferquote 80 %
        $p1 = $r['v'][$best]['p']; $p2 = $r['v'][$zweite]['p'];
        $d = abs($p1 - $p2);
        $r['noch'] = null;
        if ($d > 1e-9) { $nb = pow($za + $zb, 2) * ($p1 * (1 - $p1) + $p2 * (1 - $p2)) / ($d * $d); if ($nb < 5000000) { $r['bedarf'] = (int) ceil($nb); $r['noch'] = max(0, (int) ceil($nb) - $r['v'][$zweite]['n']); } }
        $pm = $pg; $nj = max(1, (int) ($ziel / 3));
        $r['kleinster'] = $pm > 0 && $pm < 1 ? ($za + $zb) * sqrt(2 * $pm * (1 - $pm) / $nj) : null;
        if ($N < $ziel) { $r['status'] = 'laeuft'; return $r; }
        if ($K < 10) { $r['status'] = 'wenig'; return $r; }
        $alle = true; $einer = false; foreach ($r['vgl'] as $q) { if ($q['p_korr'] >= 0.05) { $alle = false; } else { $einer = true; } }
        if ($r['chi_p'] !== null && $r['chi_p'] < 0.05 && $alle) { $r['status'] = 'klar'; $r['sieger'] = $best; }
        elseif ($r['chi_p'] !== null && $r['chi_p'] < 0.05 && $einer) { $r['status'] = 'teils'; }
        elseif ($r['sicherheit'] >= 0.90) { $r['status'] = 'tendenz'; $r['sieger'] = $best; }
        else { $r['status'] = 'gleich'; }
        return $r;
    }

    /** Einblendungen und Klicks aller Tests, je Test ab dessen Startdatum. @return array<string,array> */
    public static function ab_zahlen(): array {
        global $wpdb;
        $opt = self::ab_optionen(); $out = [];
        if (!isset($wpdb) || !$opt) { return $out; }
        $min = gmdate('Y-m-d');
        foreach ($opt as $id => $o) { $min = min($min, (string) ($o['start'] ?? $min)); }
        $ta = self::ab_tabelle(); $tk = self::klicktabelle();
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT block, var, pfad, tag, SUM(n) n FROM $ta WHERE tag >= %s GROUP BY block, var, pfad, tag", $min), ARRAY_A) as $r) {
            $id = (string) $r['block']; if (!isset($opt[$id]) || (string) $r['tag'] < (string) ($opt[$id]['start'] ?? '')) { continue; }
            $v = in_array($r['var'], ['A', 'B', 'C', 'D'], true) ? (string) $r['var'] : 'A';
            $out[$id]['v'][$v]['n'] = ($out[$id]['v'][$v]['n'] ?? 0) + (int) $r['n'];
            $out[$id]['s'][$r['pfad']][$v]['n'] = ($out[$id]['s'][$r['pfad']][$v]['n'] ?? 0) + (int) $r['n'];
            $out[$id]['t'][$r['tag']][$v]['n'] = ($out[$id]['t'][$r['tag']][$v]['n'] ?? 0) + (int) $r['n'];
        }
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT slot, var, pfad, DATE(ts) d, COUNT(*) n, SUM(zurueck_s IS NOT NULL) z FROM $tk WHERE slot LIKE 'ab-%%' AND ts >= %s GROUP BY slot, var, pfad, DATE(ts)", $min . ' 00:00:00'), ARRAY_A) as $r) {
            $id = substr((string) $r['slot'], 3); if (!isset($opt[$id]) || (string) $r['d'] < (string) ($opt[$id]['start'] ?? '')) { continue; }
            $v = in_array($r['var'], ['A', 'B', 'C', 'D'], true) ? (string) $r['var'] : 'A';
            $out[$id]['v'][$v]['k'] = ($out[$id]['v'][$v]['k'] ?? 0) + (int) $r['n'];
            $out[$id]['v'][$v]['z'] = ($out[$id]['v'][$v]['z'] ?? 0) + (int) $r['z'];
            $out[$id]['s'][$r['pfad']][$v]['k'] = ($out[$id]['s'][$r['pfad']][$v]['k'] ?? 0) + (int) $r['n'];
            $out[$id]['t'][$r['d']][$v]['k'] = ($out[$id]['t'][$r['d']][$v]['k'] ?? 0) + (int) $r['n'];
        }
        foreach ($out as $id => &$d) { if (!empty($opt[$id]['c']) || !empty($opt[$id]['bw']) || !empty($opt[$id]['btn'])) { $d['r'] = self::ab_bewerten_n(['A' => [(int) ($d['v']['A']['n'] ?? 0), (int) ($d['v']['A']['k'] ?? 0)], 'B' => [(int) ($d['v']['B']['n'] ?? 0), (int) ($d['v']['B']['k'] ?? 0)], 'C' => [(int) ($d['v']['C']['n'] ?? 0), (int) ($d['v']['C']['k'] ?? 0)]] + (!empty($opt[$id]['btn']) ? ['D' => [(int) ($d['v']['D']['n'] ?? 0), (int) ($d['v']['D']['k'] ?? 0)]] : []), max(1, (int) ($opt[$id]['ziel'] ?? self::AB_ZIEL)), (string) $id); continue; } $d['r'] = self::ab_bewerten((int) ($d['v']['A']['n'] ?? 0), (int) ($d['v']['A']['k'] ?? 0), (int) ($d['v']['B']['n'] ?? 0), (int) ($d['v']['B']['k'] ?? 0), max(1, (int) ($opt[$id]['ziel'] ?? self::AB_ZIEL))); } unset($d);
        return $out;
    }

    

    

    

    public static function ab_pct(float $x, int $dez = 1): string { return number_format($x * 100, $dez, ',', '.') . ' %'; }

    public static function ab_status_text(array $r): array {
        switch ($r['status']) {
            case 'klar': return ['ok', 'Klarer Sieger: Paar ' . $r['sieger'], 'Der Unterschied ist so groß, dass er sehr wahrscheinlich nicht vom Zufall kommt.'];
            case 'tendenz': return ['mid', 'Tendenz zu Paar ' . $r['sieger'], 'Paar ' . $r['sieger'] . ' liegt vorn, aber noch nicht sicher genug. Weiter messen.'];
            case 'teils': return ['mid', 'Teilweise klar: Variante ' . $r['vorn'] . ' liegt vorn', 'Die beste Variante ist von mindestens einer anderen sicher besser, aber nicht von allen. Weiter messen oder die schwächste Variante streichen.'];
            case 'gleich': return ['mid', 'Kein erkennbarer Unterschied', 'Beide Paare sind gleich gut oder der Unterschied ist kleiner als messbar. Du kannst das Paar nehmen, das dir besser gefällt.'];
            case 'wenig': return ['mid', 'Zu wenige Klicks', 'Das Besuchsziel ist erreicht, aber es gab weniger als 10 Klicks. Erst mehr Besuche abwarten.'];
            case 'laeuft':
                $h = !empty($r['vorn']) && ($r['sicherheit'] ?? 0) >= 0.8 ? ' Bisher liegt Paar ' . $r['vorn'] . ' vorn.' : '';
                return ['run', 'Läuft', 'Noch ' . max(0, $r['ziel'] - $r['gesamt']) . ' Besuche bis zum Ziel.' . $h];
            default: return ['run', 'Noch keine Daten', 'Sobald Besucher die Seite aufrufen, erscheinen hier die Zahlen.'];
        }
    }

    

    

    

    

    

    

    

    

    

    /** REST: Einblendungen (Browser hat per Zufall ein Paar gewählt). Nur Summen je Test, Paar, Tag und Seite. */
    public static function ab_ansichten_zaehlen(array $liste, string $pfad): void {
        global $wpdb;
        $akt = self::ab_aktiv(); if (!$akt) { return; }
        $t = self::ab_tabelle(); $pf = self::pfad_sauber($pfad); $tag = gmdate('Y-m-d'); $gesehen = [];
        $zeilen = [];
        foreach (array_slice($liste, 0, 8) as $e) {
            $b = (string) ($e['b'] ?? ''); $v = (string) ($e['v'] ?? '');
            if (!preg_match('/^[a-f0-9]{8}$/', $b) || !in_array($v, ['A', 'B', 'C', 'D'], true) || empty($akt[$b])) { continue; }
            $zeilen[] = $wpdb->prepare("(%s, %s, %s, %s, 1)", $b, $v, $tag, $pf);
        }
        if ($zeilen) { $wpdb->query("INSERT INTO $t (block, var, tag, pfad, n) VALUES " . implode(', ', $zeilen) . " ON DUPLICATE KEY UPDATE n = n + 1"); }   // eine Abfrage für alle Tests der Seite
    }

    // ---------- Eigene Klickmessung (ohne Cookies, ohne IP, ohne Besucher-Kennung) ----------

    public static function heattabelle(): string { global $wpdb; return $wpdb->prefix . 'sab_heat'; }
    public static function klicktabelle(): string { global $wpdb; return $wpdb->prefix . 'sab_klicks'; }

    

    public static function rest(): void {
        register_rest_route('sab/v1', '/m', [
            'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => [__CLASS__, 'messen'],
        ]);
        register_rest_route('sab/v1', '/rn', [
            'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => [__CLASS__, 'rn_rest'],
        ]);
        register_rest_route('sab/v1', '/heat', [
            'methods' => 'GET', 'permission_callback' => fn() => current_user_can('edit_posts'), 'callback' => [__CLASS__, 'heat_lesen'],
        ]);
    }

    /** Nimmt Klick (asin, typ, ...) oder Rückkehr (kid, s) entgegen. Antwortet immer leer. */
    /** Gehört der Besucher zu einem angemeldeten Redakteur oder Admin? Auch bei zwischengespeicherten Seiten, denn das Anmelde-Cookie kommt mit der Messung mit. */
    public static function ist_redaktion(): bool {
        if (function_exists('is_user_logged_in') && is_user_logged_in() && current_user_can('edit_posts')) { return true; }
        if (function_exists('wp_validate_auth_cookie') && function_exists('user_can')) {
            $uid = (int) wp_validate_auth_cookie('', 'logged_in');
            if ($uid > 0 && user_can($uid, 'edit_posts')) { return true; }
        }
        return false;
    }

    public static function messen($req) {
        global $wpdb;
        if (self::ist_redaktion()) { return new WP_REST_Response(null, 204); }   // eigene Klicks verzerren die Statistik
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (!isset($wpdb) || $ua === '' || preg_match('/bot|crawl|spider|slurp|headless/i', $ua)) { return new WP_REST_Response(null, 204); }
        $d = json_decode((string) $req->get_body(), true);
        if (!is_array($d) || !preg_match('/^[a-z0-9]{6,8}$/', (string) ($d['id'] ?? '')) || !self::messung_erlaubt()) { return new WP_REST_Response(null, 204); }
        $t = self::klicktabelle();
        if (isset($d['ab']) && is_array($d['ab'])) {
            self::ab_ansichten_zaehlen($d['ab'], (string) ($d['pfad'] ?? ''));
        }
        if (isset($d['pool'])) { if (is_array($d['pool'])) { self::pool_zaehlen($d['pool'], (string) ($d['pfad'] ?? '')); } return new WP_REST_Response(null, 204); }
        if (isset($d['wg'])) { self::wg_zaehlen((string) $d['wg'], !empty($d['k'])); return new WP_REST_Response(null, 204); }
        if (isset($d['hm'])) { self::heat_speichern($d); return new WP_REST_Response(null, 204); }
        if (isset($d['pv'])) {   // Seitenaufruf mit Produkten: nur Summe je Seite und Tag, ohne Besucherkennung
            $wpdb->query($wpdb->prepare("INSERT INTO " . self::seiten_tabelle() . " (tag, pfad, n) VALUES (%s, %s, 1) ON DUPLICATE KEY UPDATE n = n + 1", gmdate('Y-m-d'), self::pfad_sauber((string) ($d['pfad'] ?? ''))));
        } elseif (isset($d['pl'])) {   // Klick auf einen Partnerlink (Awin u. a.): nur Zähler je Seite und Zielhost, ohne Besucherkennung
            $host = substr(preg_replace('/[^a-z0-9.-]/', '', strtolower((string) $d['pl'])), 0, 60); $pf = self::pfad_sauber((string) ($d['pfad'] ?? ''));
            if ($host !== '' && $pf !== '') {
                $z = (array) get_option('sab_pl_klicks', []);
                if (isset($z[$pf][$host]) || count($z) < 600) { $z[$pf][$host] = ['n' => (int) ($z[$pf][$host]['n'] ?? 0) + 1, 'zuletzt' => gmdate('Y-m-d')]; update_option('sab_pl_klicks', $z, false); }
            }
        } elseif (isset($d['s'])) {
            $sek = (int) $d['s'];
            if ($sek > 0 && $sek <= 3 * HOUR_IN_SECONDS) {
                $wpdb->query($wpdb->prepare("UPDATE $t SET zurueck_s=%d WHERE kid=%s AND zurueck_s IS NULL", $sek, $d['id']));
            }
        } else {
            $asin = self::asin((string) ($d['asin'] ?? ''));
            if (strlen($asin) === 10 && ($asin === 'STARTSEITE' || in_array($asin, self::alle_asins(), true))) {
                $typ = in_array($d['typ'] ?? '', ['bild', 'box', 'text'], true) ? $d['typ'] : 'text';
                $wpdb->insert($t, [
                    'ts' => gmdate('Y-m-d H:i:s'), 'kid' => $d['id'], 'asin' => $asin,
                    'slot' => substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($d['slot'] ?? '')), 0, 40),
                    'var' => substr(preg_replace('/[^A-D]/', '', (string) ($d['var'] ?? '')), 0, 1),
                    'typ' => $typ, 'pfad' => self::pfad_sauber((string) ($d['pfad'] ?? '')),
                    'anker' => substr(preg_replace('/[^A-Za-z0-9_.:-]/', '', (string) ($d['anker'] ?? '')), 0, 80),
                    'herkunft' => preg_match('/^[A-Z]{2}$/', (string) ($d['h'] ?? '')) ? (string) $d['h'] : '',   // Land des Besuchers, nur aus Zeitzone/Browsersprache (keine IP, kein Cookie)
                    'ziel_land' => preg_match('/^(?:de|es|fr|it|co\.uk|com|ca|com\.au)$/', (string) ($d['zl'] ?? '')) ? (string) $d['zl'] : '',   // Amazon-Land, in das der Klick wirklich ging
                    'ziel_asin' => preg_match('/^[A-Z0-9]{10}$/', (string) ($d['za'] ?? '')) ? (string) $d['za'] : '',   // tatsächlich ausgelieferte ASIN (leer bei Suchlink)
                    'ziel' => preg_match('/^(com|ca|com\.au):[ash]$/', (string) ($d['z'] ?? '')) ? (string) $d['z'] : '',   // Länder-Umschaltung: Zielstore und a = ASIN im Land, s = Suche
                ]);
            }
        }
        return new WP_REST_Response(null, 204);
    }

    /** Heatmap: speichert je Seite, Tag und Gerät nur Zähler (Lesetiefe, Verweilsekunden je Zwanzigstel der Seite, Klickpunkte im Raster). Keine Besucherkennung, keine IP. */
    public static function heat_speichern(array $d): void {
        global $wpdb;
        if (!isset($wpdb) || get_option('sab_heat', '1') === '0') { return; }
        $pfad = self::pfad_sauber((string) ($d['pfad'] ?? ''));
        if ($pfad === '') { return; }
        $dev = ($d['dev'] ?? '') === 'm' ? 'm' : 'd'; $tag = gmdate('Y-m-d'); $z = [];
        if (!empty($d['f'])) {
            $z[] = ['v', 0, 0, 1, 0];
            for ($b = 0, $max = max(0, min(19, (int) ($d['r'] ?? 0))); $b <= $max; $b++) { $z[] = ['r', 0, $b, 1, 0]; }
        }
        $sum = 0;
        foreach (array_slice((array) ($d['z'] ?? []), 0, 20, true) as $b => $sek) {
            $b = (int) $b; $sek = min(900 - $sum, max(0, (int) $sek));
            if ($b < 0 || $b > 19 || $sek < 1) { continue; }
            $sum += $sek; $z[] = ['z', 0, $b, 1, $sek];
        }
        foreach (array_slice((array) ($d['k'] ?? []), 0, 20) as $k) {
            if (is_array($k) && count($k) === 2) { $z[] = ['k', max(0, min(19, (int) $k[0])), max(0, min(49, (int) $k[1])), 1, 0]; }
        }
        if (!$z) { return; }
        $t = self::heattabelle(); $teile = [];
        foreach ($z as [$typ, $px, $py, $n, $sek]) { $teile[] = $wpdb->prepare('(%s,%s,%s,%s,%d,%d,%d,%d)', $tag, $pfad, $dev, $typ, $px, $py, $n, $sek); }
        $wpdb->query("INSERT INTO $t (tag, pfad, dev, typ, px, py, n, s) VALUES " . implode(',', $teile) . ' ON DUPLICATE KEY UPDATE n = n + VALUES(n), s = s + VALUES(s)');
        if (!get_transient('sab_heat_auf')) {   // einmal am Tag: Zähler älter als 90 Tage löschen
            set_transient('sab_heat_auf', 1, DAY_IN_SECONDS);
            $wpdb->query($wpdb->prepare("DELETE FROM $t WHERE tag < %s", gmdate('Y-m-d', time() - 90 * DAY_IN_SECONDS)));
        }
    }

    /** Heatmap-Daten einer Seite (nur Redaktion): v = Aufrufe, r = Anteil, der das jeweilige Zwanzigstel erreicht, z = mittlere Sekunden je Aufruf, k = Klickpunkte [x, y, n]. */
    public static function heat_lesen($req) {
        global $wpdb;
        $pfad = substr((string) wp_parse_url((string) $req->get_param('pfad'), PHP_URL_PATH), 0, 190);
        $dev = (string) $req->get_param('dev'); $dev = in_array($dev, ['d', 'm'], true) ? $dev : '';
        $t = self::heattabelle(); $von = gmdate('Y-m-d', time() - 90 * DAY_IN_SECONDS);
        $out = ['v' => 0, 'r' => array_fill(0, 20, 0), 'z' => array_fill(0, 20, 0), 'k' => []];
        if (!isset($wpdb) || $pfad === '') { return new WP_REST_Response($out, 200); }
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT typ, px, py, SUM(n) n, SUM(s) s FROM $t WHERE pfad = %s AND tag >= %s" . ($dev ? ' AND dev = %s' : '') . ' GROUP BY typ, px, py', ...($dev ? [$pfad, $von, $dev] : [$pfad, $von])), ARRAY_A);
        foreach ($rows as $r) { if ($r['typ'] === 'v') { $out['v'] = (int) $r['n']; } }
        foreach ($rows as $r) {
            $n = (int) $r['n']; $px = (int) $r['px']; $py = (int) $r['py'];
            if ($r['typ'] === 'r' && $py < 20 && $out['v'] > 0) { $out['r'][$py] = round($n / $out['v'], 3); }
            elseif ($r['typ'] === 'z' && $py < 20 && $out['v'] > 0) { $out['z'][$py] = round((int) $r['s'] / $out['v'], 1); }
            elseif ($r['typ'] === 'k') { $out['k'][] = [$px, $py, $n]; }
        }
        return new WP_REST_Response($out, 200);
    }

    /** Kleines Skript, nur auf Seiten mit Produkten. Misst Klick und die Zeit bis zur Rückkehr in den Tab. */
    public static function messskript(): void {
        if (function_exists('is_user_logged_in') && is_user_logged_in() && current_user_can('edit_posts')) { return; }   // angemeldete Redakteure werden nicht gemessen
        if (!self::$genutzt) { $pc = (function_exists('is_singular') && is_singular()) ? (string) get_post_field('post_content', get_the_ID()) : ''; if ($pc === '' || (!self::partner_links($pc) && !self::ebay_stellen($pc))) { return; } }   // nur Seiten mit Produkten, Partnerlinks oder eBay-Links
        $url = esc_url_raw(rest_url('sab/v1/m'));
        echo '<script>(function(){var U=' . wp_json_encode($url) . ',p=null;'
           . 'function S(o){try{navigator.sendBeacon(U,new Blob([JSON.stringify(o)],{type:"text/plain"}))}catch(e){}}'
           . 'function L(){var t="",l=(navigator.languages&&navigator.languages[0])||navigator.language||"",x=l.split("-")[1]||"";try{t=Intl.DateTimeFormat().resolvedOptions().timeZone||""}catch(e){}'
           . 'var m={"Europe/Berlin":"DE","Europe/Vienna":"AT","Europe/Zurich":"CH","Europe/Madrid":"ES","Atlantic/Canary":"ES","Europe/Paris":"FR","Europe/Rome":"IT","Europe/London":"GB","Europe/Dublin":"IE","Europe/Amsterdam":"NL","Europe/Brussels":"BE","Europe/Luxembourg":"LU","Europe/Lisbon":"PT","Europe/Warsaw":"PL","Europe/Prague":"CZ","Europe/Stockholm":"SE","Europe/Copenhagen":"DK","Europe/Oslo":"NO","Europe/Helsinki":"FI","Europe/Budapest":"HU","Europe/Athens":"GR","America/New_York":"US","America/Chicago":"US","America/Denver":"US","America/Los_Angeles":"US","America/Toronto":"CA","America/Vancouver":"CA","America/Mexico_City":"MX","America/Sao_Paulo":"BR","America/Argentina/Buenos_Aires":"AR","America/Bogota":"CO","America/Santiago":"CL","America/Lima":"PE","Australia/Sydney":"AU","Australia/Melbourne":"AU","Australia/Brisbane":"AU","Australia/Perth":"AU","Pacific/Auckland":"NZ"};'
           . 'return m[t]||(/^[A-Za-z]{2}$/.test(x)?x.toUpperCase():"")}'
           . 'function H(a){var r="",h=document.querySelectorAll("h2[id],h3[id],h4[id]"),i;for(i=0;i<h.length;i++){if(h[i].compareDocumentPosition(a)&4)r=h[i].id}return r}'
           . 'function Z(){var o={id:Math.random().toString(36).slice(2,10),pv:1,pfad:location.pathname};if(window.sabAB&&window.sabAB.length){o.ab=window.sabAB}S(o);V()}'
           . 'function G(el,k){S({id:Math.random().toString(36).slice(2,10),wg:el.getAttribute("data-sab-wg"),k:k})}'
           . 'function V(){if(!window.IntersectionObserver)return;var w=document.querySelectorAll(".sab-wb[data-sab-wg]"),i,o=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){o.unobserve(e.target);G(e.target,0)}})},{threshold:.5});for(i=0;i<w.length;i++)o.observe(w[i])}'
           . 'document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest(".sab-wb[data-sab-wg] a[data-sab-asin]");if(a)G(a.closest(".sab-wb"),1)},true);'
           . 'function W(){(window.requestIdleCallback||function(f){setTimeout(f,1500)})(Z)}'
           . 'if(document.readyState==="complete"){W()}else{addEventListener("load",W)}'
           . 'var NR=new RegExp(' . wp_json_encode(self::PARTNER_NETZE) . ',"i");'
           . 'document.addEventListener("click",function(e){var q=e.target.closest&&e.target.closest("a[href]");if(q&&!q.hasAttribute("data-sab-asin")&&q.hostname&&q.hostname!==location.hostname&&!/amazon\\.|amzn\\.|(^|\\.)a\\.co$/i.test(q.hostname)&&(NR.test(q.hostname)||/ebay\\./i.test(q.hostname)||/sponsored/.test(q.rel||""))){S({id:Math.random().toString(36).slice(2,10),pl:q.hostname,pfad:location.pathname})}},true);'
           . 'document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest("a[data-sab-asin]");if(!a)return;'
           . 'var id=Math.random().toString(36).slice(2,10),c=a.classList;'
           . 'S({id:id,asin:a.getAttribute("data-sab-asin"),slot:a.getAttribute("data-sab-slot")||"",var:a.getAttribute("data-sab-var")||"",typ:(e.target.closest&&e.target.closest(".sab-karte-btn,.sab-karte-titel,.sab-karte-cta"))?"text":c.contains("sab-bild")?"bild":c.contains("sab-link")?"box":"text",pfad:location.pathname,anker:H(a),z:a.getAttribute("data-sab-z")||"",h:L(),zl:(a.href.match(/amazon\.(co\.uk|com\.au|com|ca|de|fr|it|es)\//i)||[0,""])[1].toLowerCase(),za:((a.href.match(/\/(?:dp|gp\/product)\/([A-Za-z0-9]{10})/)||[0,""])[1]).toUpperCase()});'
           . 'p={id:id,t:Date.now(),h:false}},true);'
           . (self::heat_bei_statistik() ? '' : self::heat_skript())   // Heatmap nur, wenn die Statistik sie nicht übernommen hat (keine doppelte Erfassung)
           . 'document.addEventListener("visibilitychange",function(){if(!p)return;'
           . 'if(document.visibilityState==="hidden"){p.h=true;return}'
           . 'if(p.h){S({id:p.id,s:Math.round((Date.now()-p.t)/1000)});p=null}});})();</script>';
    }

    /** Heatmap-Teil des Messskripts (unverändert seit 0.93): Lesetiefe, Verweilsekunden je Zwanzigstel, Klickpunkte. */
    public static function heat_skript(): string {
        return ''
           . 'var D=document.documentElement,hz={},hk=[],hm=0,hs=0,hf=1,dv=innerWidth<768?"m":"d",hid=Math.random().toString(36).slice(2,10);'
           . 'function dh(){return Math.max(D.scrollHeight,document.body?document.body.scrollHeight:0,1)}'
           . 'function bd(y){return Math.max(0,Math.min(19,Math.floor(y/dh()*20)))}'
           . 'setInterval(function(){if(document.visibilityState!=="visible"||hs>=900)return;hs++;var b=bd(scrollY+innerHeight/2);hz[b]=(hz[b]||0)+1;hm=Math.max(hm,bd(scrollY+innerHeight-1))},1000);'
           . 'document.addEventListener("click",function(e){if(hk.length<20)hk.push([Math.min(19,Math.floor(e.pageX/Math.max(D.clientWidth,1)*20)),Math.min(49,Math.floor(e.pageY/dh()*50))])},true);'
           . 'function HS(){if(!hs&&!hk.length)return;var o={id:hid,hm:1,pfad:location.pathname,dev:dv,z:hz,k:hk};if(hf){o.f=1;o.r=hm;hf=0}S(o);hz={};hk=[];hs=0}'
           . 'addEventListener("pagehide",HS);document.addEventListener("visibilitychange",function(){if(document.visibilityState==="hidden")HS()});';
    }

    

    

    // ---------- Übersicht (nur Verwaltung, eigene Abfrage, beeinflusst die Seitenausgabe nicht) ----------

    /** Alle bekannten ASINs: Produktliste, Ersatzlisten und ASINs aus Shortcodes in veröffentlichten Beiträgen. */
    /** ASINs, die in diesem Artikel NUR als Textlink direkt unter dem Bild eines anderen Produkts stehen (dasselbe Produktfeld, anderes Produkt): Das Bild bestimmt das Produkt, ein kaputter Textlink löst keinen Austausch aus. */
    public static function nur_textlink_neben_bild(string $c): array {
        $bild = []; $text = [];
        if (preg_match_all('#\[amz_bild\b[^\]]*\basin="([A-Za-z0-9]{10})"#i', $c, $m, PREG_OFFSET_CAPTURE)) { foreach ($m[1] as [$a, $o]) { $bild[] = [$o, strtoupper($a)]; } }
        if (preg_match_all('#<a\b[^>]*(?:dp|gp/product)/([A-Za-z0-9]{10})[^>]*>\s*<img#i', $c, $m, PREG_OFFSET_CAPTURE)) { foreach ($m[1] as [$a, $o]) { $bild[] = [$o, strtoupper($a)]; } }
        if (preg_match_all('#\[amz_link\b[^\]]*\basin="([A-Za-z0-9]{10})"#i', $c, $m, PREG_OFFSET_CAPTURE)) { foreach ($m[1] as [$a, $o]) { $text[] = [$o, strtoupper($a)]; } }
        if (preg_match_all('#<a\b[^>]*(?:dp|gp/product)/([A-Za-z0-9]{10})[^>]*>(?!\s*<img)#i', $c, $m, PREG_OFFSET_CAPTURE)) { foreach ($m[1] as [$a, $o]) { $text[] = [$o, strtoupper($a)]; } }
        if (!$bild || !$text) { return []; }
        usort($bild, fn($x, $y) => $x[0] <=> $y[0]);
        $bildAsins = array_column($bild, 1); $nurText = []; $auchBild = [];
        foreach ($text as [$o, $a]) {
            if (in_array($a, $bildAsins, true)) { continue; }
            $vor = null;
            foreach ($bild as [$bo, $ba]) { if ($bo < $o) { $vor = [$bo, $ba]; } else { break; } }
            if (!$vor || $o - $vor[0] > 1200) { continue; }
            if (strripos(substr($c, $vor[0], $o - $vor[0]), '<hr') !== false) { continue; }   // anderer Abschnitt
            $nurText[$a] = ($nurText[$a] ?? 0) + 1;
        }
        return array_keys($nurText);
    }

    public static function alle_asins(): array {
        $c = get_transient('sab_alle_asins');
        if (is_array($c)) { return $c; }
        $alle = array_merge(array_keys(self::produkte()), self::rn_pool_asins());   // Rotations-Pool: Klicks müssen zugeordnet werden
        foreach (self::pool_alle() as $o_) { foreach ((array) ($o_['p'] ?? []) as $x_) { $alle[] = (string) $x_; } }   // Zufallspool: Klicks müssen zugeordnet werden
        foreach (self::ab_optionen() as $o_) { foreach (['a', 'b', 'c'] as $l_) { foreach ((array) ($o_[$l_] ?? []) as $x_) { $alle[] = (string) $x_; } } }   // A/B-Test: beide Seiten, damit Klicks gezählt werden
        foreach (self::slots() as $liste) { $alle = array_merge($alle, $liste); }
        foreach (self::tests() as $liste) { $alle = array_merge($alle, $liste); }
        $alle = array_merge($alle, array_values(self::tausch_regeln()));
        foreach (self::gruppen() as $liste) { $alle = array_merge($alle, $liste); }
        foreach (self::amz_alternativen() as $l) { $alle = array_merge($alle, $l['liste']); }   // Amazons Alternativen mit abfragen (Score)
        foreach (self::such_kandidaten() as $l) { $alle = array_merge($alle, $l['liste']); }
        foreach (self::auch_gekauft() as $l) { $alle = array_merge($alle, $l['liste']); }   // Mitgekauftes mit abfragen (Score)
        foreach (self::claude_empfehlungen() as $l) { $alle[] = $l[0]; }
        foreach (self::ersatz_liste() as $e) { $alle[] = $e['asin']; }   // Ersatz-Datenbank mit abfragen (Score)
        global $wpdb;
        if (isset($wpdb) && method_exists($wpdb, 'get_col')) {
            $host = preg_quote(preg_replace('#^www\.#', '', self::LAENDER[self::land('')][0]), '#');   // nur Links ins Land dieser Webseite, sonst sähen Produkte anderer Länder „unbekannt“ aus
            $rows = $wpdb->get_col("SELECT post_content FROM {$wpdb->posts} WHERE post_status='publish' AND post_type IN ('post','page') AND (post_content LIKE '%[amz\\_%' OR post_content LIKE '%[aawp%' OR post_content LIKE '%[amazon %' OR post_content LIKE '%amazon.%')");
            foreach ((array) $rows as $c) {
                $tx = self::nur_textlink_neben_bild((string) $c); $vor_n = count($alle);
                if (preg_match_all('#https?://(?:www\.)?' . $host . '/(?:[^"\'\s<>]*/)?(?:dp|gp/product)/([A-Za-z0-9]{10})#', $c, $m)) { $alle = array_merge($alle, array_map('strtoupper', $m[1])); }   // feste Links
                // alle Plugin-Shortcodes mit asin="..." (bild, link, produkt) und die AAWP-Zeilen (fields/box/link, mehrere ASINs mit Komma)
                if (preg_match_all('/\[amz_(?:bild|link|produkt|karte|titel|hinweis|rezension)\b[^\]]*?\basin=["\']([A-Za-z0-9]{10})["\']/', $c, $m)) { $alle = array_merge($alle, array_map([__CLASS__, 'asin'], $m[1])); }   // auch Karten ([amz_karte]) und Titel, einfache Anführungszeichen
                if (preg_match_all('/\[(?:aawp|amazon)\b[^\]]*\b(?:fields|box|link)=["\']([^"\']+)["\']/', $c, $m)) {
                    foreach ($m[1] as $liste) { foreach (explode(',', $liste) as $a) { $a = substr(self::asin($a), 0, 10); if (strlen($a) === 10) { $alle[] = $a; } } }
                }
                if ($tx) { $alle = array_merge(array_slice($alle, 0, $vor_n), array_diff(array_slice($alle, $vor_n), $tx)); }   // Textlink-Reste neben einem funktionierenden Bild lösen keinen Austausch aus
            }
        }
        $alle = array_map('strval', array_values(array_unique(array_filter($alle))));   // reine Ziffern (Bücher) werden von PHP zu Zahlen: Amazon lehnt sie dann als ungültig ab
        set_transient('sab_alle_asins', $alle, 10 * MINUTE_IN_SECONDS);
        return $alle;
    }

    /** Holt Details für die Übersicht (höchstens 1 Stunde zwischengespeichert, Amazon-Regel für Angebote). */
    /**
     * Daten für Übersicht, Problemprodukte und Umbau. Es wird immer der letzte Stand sofort gezeigt; ist er älter als eine Stunde oder wird
     * „Neu laden“ geklickt, holt ein Hintergrundauftrag (WP-Cron) die neuen Daten. Nur beim allerersten Mal wartet die Seite auf Amazon.
     */
    /** Fehlen im letzten Abruf Produkte, die inzwischen in Artikeln stehen (z. B. nach einem Tausch)? Dann einmal frisch holen, höchstens alle 10 Minuten. */
    public static function stand_luecke(string $land): bool {
        $st = get_option("sab_uebersicht_stand_{$land}");
        if (!is_array($st) || empty($st['items']) || get_transient('sab_luecke_' . $land)) { return false; }
        foreach (self::alle_asins() as $a) {
            if (!isset($st['items'][$a])) { set_transient('sab_luecke_' . $land, 1, 10 * MINUTE_IN_SECONDS); return true; }
        }
        return false;
    }

    public static function uebersicht_daten(string $land, bool $frisch = false): array {
        if (!$frisch && !defined('SAB_SYNC') && self::stand_luecke($land)) { $frisch = true; }
        return self::mit_verlauf(self::mit_preisindex(self::mit_kat_schaetzung(self::mit_manuell(self::uebersicht_daten_roh($land, $frisch)))));
    }

    public static function uebersicht_daten_roh(string $land, bool $frisch = false): array {
        $key = "sab_uebersicht_{$land}";
        $c = get_transient($key);
        if (is_array($c) && !$frisch) { return $c; }
        $stand = get_option("sab_uebersicht_stand_{$land}");
        if (is_array($stand) && !empty($stand['items']) && !defined('SAB_SYNC')) {
            self::im_hintergrund('sab_uebersicht_holen', [$land]);
            $stand['im_hintergrund'] = true;
            return $stand;
        }
        return self::uebersicht_holen($land);
    }

    /** Hintergrundauftrag: neue Daten bei Amazon holen und als Stand speichern. */
    public static function uebersicht_holen($land): array {
        $land = (string) $land;
        if (!isset(self::LAENDER[$land])) { return ['fehler' => 'Land unbekannt.', 'items' => []]; }
        $key = "sab_uebersicht_{$land}";
        delete_transient($key);
        if (function_exists('set_time_limit') && !defined('SAB_SYNC')) { @set_time_limit(300); }   // 380 Produkte = 38 Anfragen im Sekundentakt: das braucht länger als die üblichen 30 Sekunden
        $token = self::token($land); $tag = self::tag($land);
        if (!$token || !$tag) { return ['fehler' => self::zugang_fehler($land, (bool) $token) ?: 'Zugangsdaten oder Partner-ID fehlen.', 'items' => []]; }
        $mp = self::LAENDER[$land][0]; $items = []; $fehler = '';
        $ressourcen = ['images.primary.large', 'images.variants.large', 'itemInfo.title',
                        'offersV2.listings.availability', 'offersV2.listings.price', 'offersV2.listings.isBuyBoxWinner',
                        'offersV2.listings.merchantInfo', 'offersV2.listings.dealDetails', 'offersV2.listings.type',
                        'browseNodeInfo.browseNodes', 'browseNodeInfo.websiteSalesRank'];
        $abfrage = function (array $paket) use ($token, $mp, $tag, $ressourcen) {
            return self::api_post([
                'timeout' => 15,
                'headers' => ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json', 'x-marketplace' => $mp],
                'body'    => wp_json_encode(['itemIds' => array_map('strval', $paket), 'itemIdType' => 'ASIN', 'marketplace' => $mp, 'partnerTag' => $tag, 'resources' => $ressourcen]),
            ]);
        };
        $ok_pakete = 0; $ungueltig = []; $unsicher = [];   // ungültig = Amazon weist die ASIN eindeutig ab; unsicher = Abruf gescheitert oder ohne Antwort (nie als „Amazon kennt es nicht“ werten)
        $alt_stand = get_option("sab_uebersicht_stand_{$land}"); $alt_items = is_array($alt_stand) ? (array) ($alt_stand['items'] ?? []) : [];
        $code_von = fn($r) => is_wp_error($r) ? 0 : (int) wp_remote_retrieve_response_code($r);
        foreach (array_chunk(self::alle_asins(), 10) as $paket) {
            $r = $abfrage($paket); $code = $code_von($r);
            $antworten = [];
            if ($code === 200) { $antworten[] = json_decode(wp_remote_retrieve_body($r), true); }
            elseif (count($paket) > 1 && in_array($code, [400, 404, 422], true)) {
                // ein ungültiger Eintrag lässt das ganze Paket scheitern: einzeln nachfragen, damit der Rest nicht verloren geht
                foreach ($paket as $einzeln) {
                    $r1 = $abfrage([$einzeln]); $c1 = $code_von($r1);
                    if ($c1 === 200) { $antworten[] = json_decode(wp_remote_retrieve_body($r1), true); }
                    elseif (in_array($c1, [400, 404, 422], true)) { $ungueltig[] = (string) $einzeln; }
                    else { $unsicher[] = (string) $einzeln; $fehler = 'Amazon-Abfrage fehlgeschlagen (Code ' . ($c1 ?: 'Netz') . ')'; }
                }
                if (!$antworten) { continue; }
            } else {
                foreach ($paket as $a_) { $unsicher[] = (string) $a_; }
                $fehler = 'Amazon-Abfrage fehlgeschlagen (Code ' . ($code ?: 'Netz') . '): ' . (is_wp_error($r) ? $r->get_error_message() : mb_substr((string) wp_remote_retrieve_body($r), 0, 900));
                continue;
            }
            $ok_pakete++;
            foreach ($antworten as $j) {
            foreach ((array) ($j['itemsResult']['items'] ?? []) as $it) {
                $l = self::bestes_angebot($it);
                $bilder = [];
                if (!empty($it['images']['primary']['large']['url'])) { $bilder[] = $it['images']['primary']['large']['url']; }
                foreach ((array) ($it['images']['variants'] ?? []) as $v) { if (!empty($v['large']['url'])) { $bilder[] = $v['large']['url']; } }
                $items[self::asin($it['asin'] ?? '')] = [
                    'titel'    => $it['itemInfo']['title']['displayValue'] ?? '',
                    'bilder'   => $bilder,
                    'lieferbar'=> (bool) $l,
                    'status'   => (string) ($l['availability']['type'] ?? ''),
                    'meldung'  => (string) ($l['availability']['message'] ?? ''),
                    'kaufen'   => $l ? (isset($l['isBuyBoxWinner']) ? (bool) $l['isBuyBoxWinner'] : null) : false,
                    'preis'    => self::preis_von($l),
                    'verkaeufer' => self::verkaeufer_von($l),
                    'diag'     => self::diagnose($it),
                    'spar'     => self::spar_von($l),
                    'deal'     => self::deal_von($it),
                    'kategorie' => self::rang_von($it)[0], 'rang' => self::rang_von($it)[1],
                    'roh'      => mb_substr((string) wp_json_encode($it['offersV2'] ?? null), 0, 1800),
                ];
            }
            // Fehlermeldungen innerhalb einer 200er-Antwort: nur „ungültig/nicht zugänglich“ gilt als eindeutig, alles andere (Drosselung, Störung) als unsicher
            foreach ((array) ($j['errors'] ?? []) as $er) {
                $ec = (string) ($er['code'] ?? '');
                if (preg_match_all('/\b[0-9A-Z]{10}\b/', (string) ($er['message'] ?? ''), $am)) {
                    foreach ($am[0] as $a_) { if (in_array($a_, array_map('strval', $paket), true) && !isset($items[$a_])) { if (preg_match('/Invalid|NotAccessible|NoResults|NotFound|NotExist/i', $ec)) { $ungueltig[] = $a_; } else { $unsicher[] = $a_; } } }
                }
            }
            }
            foreach ($paket as $a_) { $a_ = (string) $a_; if (!isset($items[$a_]) && !in_array($a_, $ungueltig, true) && !in_array($a_, $unsicher, true)) { $unsicher[] = $a_; } }   // keine Antwort zu diesem Produkt: unsicher, nicht „unbekannt“
        }
        $unsicher = array_values(array_unique($unsicher)); $ungueltig = array_values(array_unique($ungueltig));
        foreach ($unsicher as $a_) { if (isset($alt_items[$a_])) { $items[$a_] = $alt_items[$a_]; $items[$a_]['veraltet'] = (int) ($alt_stand['ts'] ?? 0); } }   // letzten bekannten Stand behalten
        update_option('sab_ungueltige_asins', $ungueltig, false);
        update_option('sab_unsicher_asins', $unsicher, false);
        $teil = '';
        if ($fehler !== '' && $ok_pakete > 0) { $teil = $fehler; $fehler = ''; }
        if ($unsicher && $teil === '' && $ok_pakete > 0) { $teil = count($unsicher) . ' Produkt(e) lieferte Amazon beim letzten Abruf keine Antwort (Drosselung oder Störung). Der letzte bekannte Stand bleibt stehen.'; }
        if ($teil !== '') { update_option('sab_uebersicht_teilfehler', $teil . ($unsicher ? ' Neuer Versuch in 5 Minuten.' : ''), false); } else { delete_option('sab_uebersicht_teilfehler'); }
        if ($unsicher && function_exists('wp_schedule_single_event') && !wp_next_scheduled('sab_uebersicht_holen', [$land])) { wp_schedule_single_event(time() + 300, 'sab_uebersicht_holen', [$land]); }
        // Bewertungen liefert diese Schnittstelle nicht (Antwort immer ohne Werte): keine Abfrage mehr, das spart Abfragen (Limit 1 pro Sekunde)
        $bew = ['fehler' => '', 'werte' => []];
        $out = ['fehler' => $fehler, 'items' => $items, 'bewertungen' => $bew];
        $out['ts'] = time();
        if (!$fehler) { self::bildfehler_aus_stand($items, $ungueltig); set_transient($key, $out, HOUR_IN_SECONDS); update_option("sab_uebersicht_stand_{$land}", $out, false); self::mit_verlauf(self::mit_preisindex(self::mit_kat_schaetzung(self::mit_manuell($out))), true); }
        return $out;
    }

    /** Reiter „Score“: wie der Score berechnet wird, Gewichte ändern, Rechenbeispiele mit echten Produkten. */
    

    

    

    /** Rückkehr-Anteil ehrlich: unter MIN_RUECK Klicks ist eine Prozentzahl nur Zufall. */
    

    

    

    

    

    

    /** Fundstellen je ASIN: Artikel/Seiten dieser Webseite und wie oft das Produkt dort vorkommt (Shortcode, AAWP oder fester Link). */
    public static function fundstellen(array $asins): array {
        global $wpdb;
        $out = [];
        if (!isset($wpdb) || !$asins) { return $out; }
        $rows = $wpdb->get_results("SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status='publish' AND post_type IN ('post','page') AND (post_content LIKE '%amazon.%' OR post_content LIKE '%[amz\\_%' OR post_content LIKE '%[aawp%' OR post_content LIKE '%[amazon %' OR post_content LIKE '%amzn.to%')", ARRAY_A);
        foreach ((array) $rows as $r) {
            $c = (string) $r['post_content'];
            $ohne = preg_replace('#\[amz_(bild|produkt|link)\b[^\]]*\].*?\[/amz_\1\]|\[(?:amz_[a-z]+|aawp|amazon)\b[^\]]*\]#is', '', $c);   // ohne Plugin-Platzhalter: was übrig bleibt, sind feste Links
            foreach ($asins as $a) {
                $n = substr_count($c, $a);
                if ($n > 1) { $n = max(1, count(self::stellen_gruppen($c, $a))); }
                if ($n > 0) { $out[$a][(int) $r['ID']] = ['titel' => (string) $r['post_title'], 'n' => $n, 'fest' => substr_count($ohne, $a)]; }
            }
        }
        return $out;
    }

    // ---------- Schutz vor doppelten Produkten (nebeneinander oder zu nah nacheinander) ----------

    const NAH = 3000;       // Zeichen im Artikeltext: dasselbe Produkt noch einmal im Abstand darunter gilt als „zu nah“
    const NAH_EINS = 700;   // Bild und Link im selben Block zählen zusammen als eine Anzeige

    /**
     * Findet im Artikeltext dasselbe Produkt an zwei Stellen, die sich zu nahe sind:
     * „nebeneinander“ = in zwei Spalten derselben Tabelle, „nah“ = zwei getrennte Anzeigen im Abstand unter NAH Zeichen.
     * @return array<int,array{asin:string,art:string,abstand:int}>
     */
    public static function doppel_funde(string $c): array {
        $out = []; $re = '#(?:asin|fields|box|link|data-sab-asin)\s*=\s*["\']?([A-Z0-9]{10})\b|/(?:dp|gp/product|product)/([A-Z0-9]{10})\b#i';
        $id = function (array $x): string { return strtoupper(($x[1] ?? '') !== '' ? $x[1] : ($x[2] ?? '')); };
        $tabellen = [];
        if (preg_match_all('#<table\b.*?</table>#is', $c, $tm, PREG_OFFSET_CAPTURE)) {
            foreach ($tm[0] as [$t, $off]) {
                $tabellen[] = [$off, $off + strlen($t)]; $spalten = [];
                preg_match_all('#<tr\b.*?</tr>#is', $t, $rows);
                foreach ($rows[0] as $row) {
                    preg_match_all('#<t[dh]\b.*?</t[dh]>#is', $row, $cs);
                    foreach ($cs[0] as $i => $cell) {
                        if (preg_match_all($re, $cell, $m, PREG_SET_ORDER)) { foreach ($m as $x) { $spalten[$id($x)][$i] = 1; } }
                    }
                }
                foreach ($spalten as $a => $sp) { if (count($sp) > 1) { $out[] = ['asin' => (string) $a, 'art' => 'nebeneinander', 'abstand' => 0]; } }
            }
        }
        if (preg_match_all($re, $c, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            $iv = [];
            foreach ($m as $x) {
                $a = $id(array_map(fn($v) => $v[0], $x)); $p = (int) $x[0][1]; $s = $p; $e = $p;
                foreach ($tabellen as $ti => [$ts, $te]) { if ($p >= $ts && $p <= $te) { $s = $ts; $e = $te; break; } }   // eine Tabelle zählt als eine Anzeige
                $iv[$a][] = [$s, $e];
            }
            foreach ($iv as $a => $liste) {
                usort($liste, fn($x, $y) => $x[0] <=> $y[0]);
                $gr = [$liste[0]];
                foreach (array_slice($liste, 1) as [$s, $e]) {
                    $l = count($gr) - 1;
                    if ($s - $gr[$l][1] <= self::NAH_EINS) { $gr[$l][1] = max($gr[$l][1], $e); } else { $gr[] = [$s, $e]; }
                }
                for ($i = 1; $i < count($gr); $i++) {
                    $abst = $gr[$i][0] - $gr[$i - 1][1];
                    if ($abst < self::NAH) { $out[] = ['asin' => (string) $a, 'art' => 'nah', 'abstand' => $abst]; }
                }
            }
        }
        return $out;
    }

    const HAUFEN_MAX = 2;   // höchstens so viele Produktkarten direkt hintereinander, dann muss Text folgen
    const HAUFEN_TEXT = 150; // weniger Text (Zeichen) zwischen zwei Karten gilt als „direkt hintereinander“

    

    

    

    /** Würde der Tausch $neu_c gegenüber $c ein Produkt $asin neu in eine zu nahe Doppelung bringen? */
    public static function doppel_neu(string $c, string $neu_c, string $asin): bool {
        $z = fn(string $t) => count(array_filter(self::doppel_funde($t), fn($f) => $f['asin'] === $asin));
        return $z($neu_c) > $z($c);
    }

    

    

    

    

    

    // ---------- Liste „Amazon kennt das Produkt nicht (mehr)“ mit Seiten und Ersatzvorschlag aus den Favoriten ----------

    /** Stichwort-Arten: gleiche Art in altem und neuem Namen heißt „passt“ (de/es/en). */
    const ARTEN = [
        'Kupfer' => 'kupfer|cobre|copper', 'Zaun/Barriere' => 'zaun|valla|cerca|fence|barrier|barrera', 'Elektro' => 'elektr|eléctric|electric',
        'Falle/Köder' => 'falle|trampa|trap|cebo|köder|bait', 'Granulat/Pellets' => 'granul|pellet', 'Solar' => 'solar', 'Nematoden' => 'nematod',
        'Handschuhe' => 'guante|handschuh|glove', 'Licht' => 'lampe|licht|luz|light|linterna', 'Hochbeet' => 'hochbeet|bancal|raised bed|jardinera',
        'Spray' => 'spray|repelente|abwehr', 'Zecken' => 'zecken|garrapat|\btick\b', 'Insekten' => 'insekten|insecto|bienen|abeja|\bbee\b', 'Vögel' => 'vogel|vögel|\bave\b|aves|bird', 'Teich' => 'teich|estanque|pond',
    ];

    public static function arten(string $text): array {
        $out = [];
        foreach (self::ARTEN as $name => $re) { if (preg_match('/(?:' . $re . ')/iu', $text)) { $out[] = $name; } }
        return $out;
    }

    

    /** Haben zwei Texte ähnliche Wörter (Tippfehler und Beugungen wie „estanque“ / „estaques“)? */
    public static function aehnliche_woerter(string $x, string $y): bool {
        $voll = function (string $t): array { return array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($t)), fn($w) => mb_strlen($w) >= 5)); };
        foreach ($voll($x) as $a) {
            foreach ($voll($y) as $b) {
                $a1 = mb_substr($a, 0, 12); $b1 = mb_substr($b, 0, 12);
                if (levenshtein($a1, $b1) <= (int) floor(min(mb_strlen($a1), mb_strlen($b1)) / 3)) { return true; }
            }
        }
        return false;
    }

    public static function woerter(string $text): array {
        $stop = ['para', 'contra', 'with', 'from', 'pack', 'stück', 'cm', 'set', 'und', 'für', 'mit', 'gegen', 'unidades', 'metros', 'meter'];
        $out = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text)) as $w) { if (mb_strlen($w) >= 5 && !in_array($w, $stop, true)) { $out[mb_substr($w, 0, 6)] = 1; } }
        return array_keys($out);
    }

    /** Name für die Anzeige: Kurzname, Amazon-Titel, letzter bekannter Titel, Ausfallliste, sonst der Name laut Artikel (Tabellenzeile oder Überschrift). */
    /** Allgemeine Linktexte („Angebot bei Amazon“, „Zum Angebot“, „hier“) sind kein Produktname. */
    const GENERISCHE_WOERTER = ['offer', 'offers', 'angebot', 'angebote', 'zum', 'zur', 'zu', 'das', 'der', 'die', 'bei', 'auf', 'at', 'on', 'in', 'amazon', 'view', 'see', 'check', 'price', 'prices', 'preis', 'preise', 'prüfen', 'ansehen', 'buy', 'now', 'click', 'here', 'hier', 'klick', 'klicken', 'jetzt', 'kaufen', 'bestellen', 'mehr', 'erfahren', 'more', 'details', 'info', 'infos', 'the', 'a', 'an', 'product', 'produkt', 'link', 'button', 'shop', 'get', 'it', 'for', 'für', 'to', 'oferta', 'ofertas', 'en', 'ver', 'precio', 'comprar', 'aquí', 'aqui', 'voir', 'sur', 'prix', 'acheter', 'ici', 'offre', 'offres', 'offerta', 'su', 'vedi', 'prezzo', 'acquista', 'qui', 'com', 'de', 'uk', 'and', 'und'];

    

    public static function generischer_linktext(string $n): bool {
        $t = trim(mb_strtolower(preg_replace('/[^\p{L}\p{N}. ]+/u', ' ', preg_replace('/\.(com|de|co\.uk|fr|it|es|ca|com\.au)\b/i', '', $n))));
        if ($t !== '') {   // Linktext besteht nur aus Aufforderungs-/Amazon-Wörtern (mehrsprachig) oder steht in der eigenen Liste: kein Produkttitel
            foreach (preg_split('/\R/', (string) get_option('sab_generische_linktexte', '')) as $z) { if (trim($z) !== '' && $t === trim(mb_strtolower(preg_replace('/[^\p{L}\p{N}. ]+/u', ' ', $z)))) { return true; } }
            $nur = true; foreach (preg_split('/\s+/u', trim(preg_replace('/\s+/u', ' ', str_replace('.', ' ', $t)))) as $w) { if ($w !== '' && !in_array($w, self::GENERISCHE_WOERTER, true)) { $nur = false; break; } }
            if ($nur) { return true; }
        }
        return (bool) preg_match('/^\s*(?:(?:zum\s+|das\s+)?angebote?(?:\s+(?:bei|auf)\s+amazon)?|(?:bei|auf)\s+amazon(?:\s+ansehen)?|jetzt\s+(?:ansehen|kaufen|bestellen)|hier(?:\s+(?:ansehen|klicken|kaufen))?|mehr\s+erfahren|zum\s+produkt|preis\s+prüfen|preis\s+ansehen|link|amazon)\s*[.:!›»→>]*\s*$/iu', $n);
    }

    /** Zahlen mit Einheit (12 V, 10 Ah, 20 W, 5 l) in einheitlicher Schreibweise („12v“, „10ah“). Nur Verwaltung. @return string[] */
    public static function technik_begriffe(string $t): array {
        $u = ['volt' => 'v', 'v' => 'v', 'ah' => 'ah', 'amperestunde' => 'ah', 'amperestunden' => 'ah', 'mah' => 'mah', 'watt' => 'w', 'w' => 'w', 'liter' => 'l', 'l' => 'l', 'kg' => 'kg', 'ml' => 'ml', 'cm' => 'cm', 'mm' => 'mm'];
        $o = [];
        if (preg_match_all('/(\d+(?:[.,]\d+)?)[\s-]*(volt|amperestunden?|ah|mah|watt|liter|kg|ml|cm|mm|v|w|l)(?![\p{L}])/u', mb_strtolower($t), $m, PREG_SET_ORDER)) { foreach ($m as $x) { $o[$x[1] . $u[$x[2]]] = 1; } }
        return array_keys($o);
    }

    public static function anzeige_name(string $asin, array $d, array $fund): string {
        static $memo = [];
        if (isset($memo[$asin])) { return $memo[$asin]; }
        $n = (string) ((self::produkte()[$asin] ?? '') ?: ($d['items'][$asin]['titel'] ?? ''));
        if ($n === '') { $alt = get_option('sab_alt_' . self::land('') . '_' . $asin); $n = is_array($alt) ? (string) ($alt['titel'] ?? '') : ''; }
        if ($n === '') { $n = (string) (((array) get_option('sab_ausfall', []))[$asin]['name'] ?? ''); }
        if ($n === '' && !empty($fund[$asin])) {
            foreach (array_slice(array_keys($fund[$asin]), 0, 4) as $pid) {
                $post = get_post((int) $pid);
                if ($post) { $n = self::kontext_titel((string) $post->post_content, $asin); if ($n !== '') { break; } }
            }
        }
        if (self::generischer_linktext($n) || strpos($n, '[') !== false) { $n = ''; }   // Shortcode-Reste nie als Name
        return $memo[$asin] = $n;
    }

    /**
     * Bester Favorit als Ersatz: nur Produkte mit Favoriten-Markierung, die lieferbar sind und zur Art des alten Produkts passen
     * (gleiche Produktgruppe, gleiche Stichwort-Art oder mindestens zwei gemeinsame Wörter). Danach zählen Score, Bewertung, Prime und Lieferzeit.
     * @return array{asin?:string,name?:string,score?:int,chips?:array,warn?:array,fehlt?:string}
     */
    /** Produkte, die Tiere töten oder verletzen (Schneckenkorn, Gift, Fallen) oder Kieselgur/Eierschalen: werden nie empfohlen und tauchen im Austausch nicht auf. */
    public static function toetend(string $t): bool {
        return (bool) preg_match('/molusqui|antilimac|limacida|cebo\b|veneno|metaldeh|fosfato f[eé]rrico|schneckenkorn|schneckengift|slug\s*(?:pellets?|killer|x\b)|ferramol|matababos|mata\s*(?:babosas|caracoles|limacos)|trampa[^.]{0,40}(?:babosa|caracol|limaco)|insecticida|pesticida|plaguicida|herbicida|raticida|rodenticida|diatom|kieselgur/iu', $t);
    }

    

    

    

    /** „Empfehlung von Claude“: Zeilen „ALTE-ASIN | NEUE-ASIN | Begründung“ (Einstellung unter der Liste). */
    public static function claude_empfehlungen(): array {
        $out = [];
        foreach (preg_split('/\R/', (string) get_option('sab_claude_empf', '')) as $z) {
            $t = array_map('trim', explode('|', $z));
            $a = self::asin($t[0] ?? ''); $b = self::asin($t[1] ?? '');
            if (strlen($a) === 10 && strlen($b) === 10) { $out[$a] = [$b, $t[2] ?? '']; }
        }
        return $out;
    }

    

    /** Listen: Produkte, die Amazon nicht mehr kennt, und Produkte, die nicht verfügbar sind, je mit Artikeln und Häufigkeit. */
    

    

    


    // ---------- Tausch-Assistent: Austausch dauerhaft in die Artikel schreiben (mit Sicherung und Rückgängig) ----------

    /** Name des Produkts laut Artikel: Text einer anderen Zeile derselben Tabellenspalte (ohne Link/Bild), sonst fetter Text oder Überschrift kurz davor. */
    public static function kontext_titel(string $c, string $asin): string {
        $q = preg_quote($asin, '#');
        // Karte mit eigenem Titel: [amz_karte asin="…" titel="…"]
        if (preg_match('#\[amz_karte\b[^\]]*\basin="' . $q . '"[^\]]*\btitel="([^"]+)"#i', $c, $m) || preg_match('#\[amz_karte\b[^\]]*\btitel="([^"]+)"[^\]]*\basin="' . $q . '"#i', $c, $m)) { $t = trim(html_entity_decode($m[1])); if ($t !== '') { return $t; } }
        $t = self::kontext_titel_basis($c, $asin);
        if ($t === '' && preg_match('#\[amz_link\b[^\]]*\basin="' . $q . '"[^\]]*\]([^\[]{3,140})\[/amz_link\]#i', $c, $m)) { $t = trim(html_entity_decode(strip_tags($m[1]))); }   // Linktext als letzter Ausweg
        return $t;
    }

    public static function kontext_titel_basis(string $c, string $asin): string {
        $pos = strpos($c, $asin);
        if ($pos === false) { return ''; }
        if (preg_match_all('#<table\b.*?</table>#is', $c, $tm, PREG_OFFSET_CAPTURE)) {
            foreach ($tm[0] as [$t, $off]) {
                if ($pos < $off || $pos > $off + strlen($t)) { continue; }
                preg_match_all('#<tr\b.*?</tr>#is', $t, $rows);
                $ci = null; $zellen = [];
                foreach ($rows[0] as $ri => $row) {
                    preg_match_all('#<t[dh]\b.*?</t[dh]>#is', $row, $cs);
                    foreach ($cs[0] as $i => $cell) { $zellen[$ri][$i] = $cell; if ($ci === null && strpos($cell, $asin) !== false) { $ci = $i; } }
                }
                if ($ci !== null) {
                    foreach ($zellen as $r) {
                        $cell = $r[$ci] ?? '';
                        if ($cell === '' || strpos($cell, $asin) !== false || preg_match('#<a\b|<img\b|\[#i', $cell)) { continue; }
                        $tx = trim(html_entity_decode(strip_tags($cell)));
                        if (mb_strlen($tx) >= 5 && mb_strlen($tx) <= 140 && !preg_match('#https?://#', $tx)) { return $tx; }
                    }
                }
            }
        }
        // Steht die ASIN in einem [amazon …]/[aawp …]-Block, nennt meist die Zeile DANACH das Produkt („Weiße Ginsengwurzel: Angebot bei Amazon“)
        if (preg_match('#\[(?:amazon|aawp)\b[^\]]*' . preg_quote($asin, '#') . '[^\]]*\]#i', $c, $sm, PREG_OFFSET_CAPTURE)) {
            $nach = substr($c, $sm[0][1] + strlen($sm[0][0]), 400);
            foreach (array_slice(preg_split('#</?(?:p|h[1-6]|div|li|td|th|tr|br|figure|figcaption|ul|ol|table)\b[^>]*>#i', $nach), 0, 3) as $teil) {
                $tx = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/\[[^\]]*\]/', ' ', (string) $teil)), ENT_QUOTES, 'UTF-8')));
                if ($tx === '') { continue; }
                if (($dp = mb_strpos($tx, ':')) !== false && $dp >= 3 && self::generischer_linktext(trim(mb_substr($tx, $dp + 1)))) { $tx = trim(mb_substr($tx, 0, $dp)); }
                if (mb_strlen($tx) >= 5 && mb_strlen($tx) <= 140 && !preg_match('#https?://|\[#', $tx) && !self::generischer_linktext($tx)) { return $tx; }
                break;
            }
        }
        // Nur der unmittelbare Text vor der Stelle (nie die Überschrift des Absatzes weiter oben): letzter Textblock direkt davor, höchstens zwei Blöcke zurück
        $vor = substr($c, max(0, $pos - 400), min($pos, 400));
        $vor = preg_replace('#(?:\[(?:amz_|amazon|aawp)[^\]]*|<a\b[^>]*)$#i', '', $vor);
        $vor = preg_replace('#<a\b[^>]*>\s*<img\b[^>]*>\s*</a>|\[(?:amz_[a-z]+|amazon|aawp)\b[^\]]*\](?:\[/amz_[a-z]+\])?|<img\b[^>]*>#i', ' ', $vor);
        $bl = array_reverse(preg_split('#</?(?:p|h[1-6]|div|li|td|th|tr|br|figure|figcaption|ul|ol|table)\b[^>]*>#i', $vor));
        $n = 0;
        foreach ($bl as $t) {
            $tx = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $t))));
            if ($tx === '') { continue; }
            if (++$n > 2) { break; }
            if (mb_strlen($tx) >= 5 && mb_strlen($tx) <= 140 && !preg_match('#https?://|\[#', $tx) && !self::generischer_linktext($tx)) { return $tx; }
        }
        return '';
    }

    /** Austausch im Text: ASIN überall (Platzhalter, Links, aawp), dazu der alte Name durch den neuen. @return array{0:string,1:int} [neuer Text, Zahl der Ersetzungen] */
    public static function tausch_text(string $c, string $alt, string $neu, array $alte_namen, string $neuer_name): array {
        $n = substr_count($c, $alt);
        $c = str_replace($alt, $neu, $c);
        if ($neuer_name !== '') {
            // Der Text von Textlinks („Angebot bei Amazon“) bleibt, wie er ist; Namen werden nur außerhalb von Links ersetzt (Tabellen, Überschriften, Fließtext).
            $teile = preg_split('#(<a\b[^>]*>.*?</a>|\[amz_link\b[^\]]*\](?:(?!\[amz_link\b|\[/amz_link\]).)*\[/amz_link\]|\[amz_link\b[^\]]*\])#is', $c, -1, PREG_SPLIT_DELIM_CAPTURE);
            foreach (array_unique(array_filter(array_map('trim', $alte_namen))) as $name) {
                if (mb_strlen($name) < 6 || $name === $neuer_name) { continue; }
                foreach ($teile as $ti => $tt) {
                    if ($ti % 2 === 1 || strpos($tt, $name) === false) { continue; }
                    $n += substr_count($tt, $name); $teile[$ti] = str_replace($name, $neuer_name, $tt);
                }
            }
            $c = implode('', $teile);
        }
        return [$c, $n];
    }

    /**
     * Beim Tausch ALT => NEU: Kurzlinks (amzn.to …) in einer Tabellenspalte, in der ALT steht, werden zu [amz_link] mit NEU,
     * aber nur, wenn der Kurzlink sich eindeutig als ALT auflösen lässt. Zeigt er auf ein anderes Produkt oder lässt er sich nicht auflösen, bleibt er unverändert und es gibt einen Hinweis.
     * @return array{0:string,1:int,2:array} [Text, ersetzte Kurzlinks, Hinweise]
     */
    public static function tausch_kurzlinks(string $c, string $alt, string $neu, string $neuer_name = ''): array {
        $n = 0; $hinweise = [];
        if (!preg_match('#amzn\.to|amzn\.eu|a\.co/|link\.amazon/#i', $c)) { return [$c, 0, []]; }
        $c = preg_replace_callback('#<table\b.*?</table>#is', function ($t) use ($alt, $neu, $neuer_name, &$n, &$hinweise) {
            if (strpos($t[0], $alt) === false || !preg_match_all('#<tr\b.*?</tr>#is', $t[0], $rows)) { return $t[0]; }
            $spalten = []; $asins = [];
            foreach ($rows[0] as $row) {
                if (!preg_match_all('#<t[dh]\b.*?</t[dh]>#is', $row, $cs)) { continue; }
                foreach ($cs[0] as $ci => $cell) {
                    if (strpos($cell, $alt) !== false) { $spalten[$ci] = 1; }
                    foreach (self::zelle_asins($cell) as $u) { $asins[$ci][$u[0]] = 1; }
                }
            }
            if (!$spalten) { return $t[0]; }
            $ci = -1;
            return preg_replace_callback('#<tr\b.*?</tr>#is', function ($rm) use ($spalten, $asins, $alt, $neu, $neuer_name, &$n, &$hinweise) {
                $ci = -1;
                return preg_replace_callback('#<(t[dh])\b([^>]*)>(.*?)</\1>#is', function ($cm) use (&$ci, $spalten, $asins, $alt, $neu, $neuer_name, &$n, &$hinweise) {
                    $ci++;
                    // Titel der Spalte: reiner Text unter dem Bild gehört zum Bildprodukt und bekommt den neuen Namen
                    if (isset($spalten[$ci]) && $neuer_name !== '' && $cm[1] === 'td' && stripos($cm[3], '<a') === false && stripos($cm[3], '<img') === false && strpos($cm[3], '[') === false && ($tx = trim(html_entity_decode(strip_tags($cm[3])))) !== '' && mb_strlen($tx) >= 5 && mb_strlen($tx) <= 140 && $tx !== $neuer_name) {
                        $n++;
                        return '<' . $cm[1] . $cm[2] . '>' . (strpos($cm[3], '<') === false ? esc_html($neuer_name) : preg_replace('#>([^<>]{5,})<#u', '>' . str_replace(['\\', '$'], ['\\\\', '\\$'], esc_html($neuer_name)) . '<', $cm[3], 1)) . '</' . $cm[1] . '>';
                    }
                    if (!isset($spalten[$ci]) || !preg_match('#<a\b[^>]*href=(["\'])(https?://(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/[^"\']*)\1[^>]*>(.*?)</a>#is', $cm[3], $k)) { return $cm[0]; }
                    if (self::kurz_ok($k[2])) { return $cm[0]; }   // bewusst so gelassen
                    $u = self::umbau_url($k[2], true);
                    if (!$u) {
                        // nicht auflösbar (z. B. Amazon sperrt die Abfrage): steht in der Spalte nur dieses eine Produkt, gehört der Kurzlink zu ihm
                        if (count($asins[$ci] ?? []) !== 1 || !isset($asins[$ci][$alt]) || !self::tag(self::land(''))) { $hinweise[] = 'Kurzlink ' . html_entity_decode($k[2]) . ' ließ sich nicht auflösen, bitte von Hand prüfen'; return $cm[0]; }
                        $u = [self::land(''), $alt];
                        $hinweise[] = 'Kurzlink ' . html_entity_decode($k[2]) . ' ließ sich nicht auflösen, steht aber allein mit ' . $alt . ' in einer Spalte und wurde mitgetauscht';
                    }
                    if ($u[1] !== $alt) { $hinweise[] = 'Kurzlink ' . html_entity_decode($k[2]) . ' zeigte auf ' . $u[1] . ' statt auf das Bildprodukt ' . $alt . ' und wurde nach dem Bild ersetzt'; }   // das Bild bestimmt den Textlink
                    if (!self::tag($u[0])) { return $cm[0]; }
                    $text = trim(html_entity_decode(strip_tags($k[3])));
                    if ($text === '') { return $cm[0]; }
                    $n++;
                    $neuer = '[amz_link asin="' . $neu . '" land="' . $u[0] . '"]' . str_replace(['[', ']'], '', $text) . '[/amz_link]';
                    return '<' . $cm[1] . $cm[2] . '>' . str_replace($k[0], $neuer, $cm[3]) . '</' . $cm[1] . '>';
                }, $rm[0]);
            }, $t[0]);
        }, $c);
        // Textlinks außerhalb von Tabellen: ein Kurzlink direkt unter dem Produkt (gleicher Abschnitt, kein anderes Produkt dazwischen) gehört zu ihm
        $tab = [];
        if (preg_match_all('#<table\b.*?</table>#is', $c, $tm, PREG_OFFSET_CAPTURE)) { foreach ($tm[0] as [$tt, $off]) { $tab[] = [$off, $off + strlen($tt)]; } }
        $re = '#(?:asin|fields|box|link|data-sab-asin)\s*=\s*["\']?([A-Z0-9]{10})\b|/(?:dp|gp/product|product)/([A-Z0-9]{10})\b#i';
        $c = preg_replace_callback('#<a\b[^>]*href=(["\'])(https?://(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/[^"\']*)\1[^>]*>(.*?)</a>#is', function ($m) use (&$c, $tab, $re, $alt, $neu, &$n, &$hinweise) {
            $pos = strpos($c, $m[0]);
            foreach ($tab as [$ts, $te]) { if ($pos !== false && $pos >= $ts && $pos <= $te) { return $m[0]; } }
            if ($pos === false) { return $m[0]; }
            $vor = substr($c, max(0, $pos - 1200), min($pos, 1200));
            if (($hr = strripos($vor, '<hr')) !== false) { $vor = substr($vor, $hr); }   // nur im selben Abschnitt
            if (!preg_match_all($re, $vor, $am, PREG_SET_ORDER)) { return $m[0]; }
            $last = $am[count($am) - 1]; $nah = strtoupper(($last[1] ?? '') !== '' ? $last[1] : ($last[2] ?? ''));
            if ($nah !== $alt) { return $m[0]; }
            $u = self::umbau_url($m[2], true);
            if ($u && $u[1] !== $alt) { $hinweise[] = 'Textlink ' . html_entity_decode($m[2]) . ' zeigt auf ' . $u[1] . ' statt ' . $alt . ', unverändert gelassen'; return $m[0]; }
            $land = $u ? $u[0] : self::land('');
            if (!self::tag($land)) { return $m[0]; }
            $text = trim(html_entity_decode(strip_tags($m[3])));
            if ($text === '') { return $m[0]; }
            $n++;
            if (!$u) { $hinweise[] = 'Textlink ' . html_entity_decode($m[2]) . ' ließ sich nicht auflösen, steht aber direkt unter ' . $alt . ' und wurde mitgetauscht'; }
            return '[amz_link asin="' . $neu . '" land="' . $land . '"]' . str_replace(['[', ']'], '', $text) . '[/amz_link]';
        }, $c);
        return [$c, $n, array_values(array_unique($hinweise))];
    }

    /** Schreibt den Austausch in alle Artikel (jeweils mit Sicherung). @return array{0:int,1:int,2:string,3:array} [Artikel, Kurzlinks ohne ASIN, Fehler, wegen Doppelung übersprungene Artikel] */
    /** Satz, in dem ein reiner Textlink (ohne Bild) steht: Grenzen im Rohtext, der Satz mit {{LINK}} statt des Links (zum Bearbeiten) und der Link selbst. Null, wenn nicht eindeutig. */
    public static function satz_mit_link(string $c, string $asin, int $ab = 0): ?array {
        $i = strpos($c, $asin, $ab); if ($i === false) { return null; }
        $kopf = substr($c, 0, $i); $a1 = strrpos($kopf, '[amz_link'); $a2 = strrpos($kopf, '<a ');
        if ($a2 !== false && ($a1 === false || $a2 > $a1)) { $e = stripos($c, '</a>', $i); if ($e === false) { return null; } $s = $a2; $e += 4; }
        elseif ($a1 !== false) { $cl = strpos($c, ']', $a1); if ($cl === false) { return null; } $e = $cl + 1; $zu = strpos($c, '[/amz_link]', $e); if ($zu !== false && $zu === strpos($c, '[', $e)) { $e = $zu + 11; } $s = $a1; }
        else { return null; }
        if ($e < $i || $e - $s > 700) { return null; }
        $link = substr($c, $s, $e - $s);
        if (preg_match('/<img|\[amz_(bild|karte|box)/i', $link)) { return null; }
        $grenze = '/(?:[.!?:]\s+|\n|<\/?(?:p|li|br|h[1-6]|div|td|th|tr|ul|ol)\b[^>]*>)/i';
        $v0 = max(0, $s - 500); $vor = substr($c, $v0, $s - $v0); $von = 0;
        if (preg_match_all($grenze, $vor, $m, PREG_OFFSET_CAPTURE)) { $l = end($m[0]); $von = $l[1] + strlen($l[0]); } elseif ($v0 > 0) { return null; }
        $nach = substr($c, $e, 500);
        if (!preg_match($grenze, $nach, $m2, PREG_OFFSET_CAPTURE)) { return null; }
        $bis = $m2[0][1] + (preg_match('/^[.!?:]/', $m2[0][0]) ? 1 : 0);
        $vorn = substr($vor, $von); $hinten = substr($nach, 0, $bis);
        if (preg_match('/<a\s|\[amz_|\[aawp/i', $vorn . $hinten) || trim(strip_tags($vorn . $hinten)) === '') { return null; }
        $tags = [];   // alle anderen Tags/Shortcodes im Satz werden zu ⟦1⟧, ⟦2⟧ …, damit im Textfeld nur Klartext steht
        $mask = function ($t) use (&$tags) { return preg_replace_callback('/<[^>]+>|\[[^\]]+\]/u', function ($m) use (&$tags) { $tags[] = $m[0]; return '⟦' . count($tags) . '⟧'; }, $t); };
        return ['start' => $v0 + $von, 'ende' => $e + $bis, 'link' => $link, 'maske' => $mask($vorn) . '【LINK】' . $mask($hinten), 'ord' => substr_count(substr($c, 0, $s), $asin) + 1, 'linkende' => $e, 'tags' => $tags, 'linktext' => $link[0] === '[' ? trim(strip_tags(preg_match('/\](.*)\[\/amz_link\]$/s', $link, $lt) ? $lt[1] : (preg_match('/\btext\s*=\s*["\']([^"\']*)["\']/i', $link, $lt) ? $lt[1] : ''))) : trim(strip_tags($link))];
    }

    

    /** Alle Textlink-Stellen eines Produkts in einem Artikel (höchstens 8), jede mit Satz. @return array<int,array> */
    /** Fundstellen einer ASIN im Artikel als Liste der laufenden Nummern (1, 2 …) des jeweils ersten Vorkommens. Bild- und Textlink direkt nebeneinander (nur Tags/Leerraum dazwischen, kein Absatz-/Listenwechsel) sind eine Stelle. */
    public static function stellen_gruppen(string $c, string $asin): array {
        $ords = []; $ab = 0; $nr = 0; $prev_end = -1; $gruppe_offen = false; $prev_bild = false;
        while (($p = strpos($c, $asin, $ab)) !== false) {
            $nr++; $ab = $p + 1;
            if ($p < $prev_end) { continue; }   // steht im selben Link/Platzhalter wie das vorige Vorkommen
            $kopf = substr($c, 0, $p); $a1 = strrpos($kopf, '[amz_'); $a2 = strrpos($kopf, '<a ');
            $s = $p; $e = $p + strlen($asin);
            if ($a2 !== false && ($a1 === false || $a2 > $a1) && ($z = stripos($c, '</a>', $p)) !== false && $z - $a2 < 900) { $s = $a2; $e = $z + 4; }
            elseif ($a1 !== false && ($cl = strpos($c, ']', $a1)) !== false && $cl >= $p && $cl - $a1 < 600) {
                $s = $a1; $e = $cl + 1;
                if (preg_match('/^\[(amz_[a-z_]+)/', substr($c, $a1, 30), $nm)) { $zu = strpos($c, '[/' . $nm[1] . ']', $e); if ($zu !== false && $zu - $e < 600 && strpos(substr($c, $e, $zu - $e), '[') === false) { $e = $zu + strlen($nm[1]) + 3; } }
            }
            $gleich = false;
            $teil = substr($c, $s, $e - $s); $ist_bild = stripos($teil, '<img') !== false || preg_match('/^\[amz_(?:bild|produkt)\b/', $teil);
            if ($prev_end >= 0 && $s >= $prev_end) {
                $gap = substr($c, $prev_end, $s - $prev_end);
                if (strlen($gap) < 400 && !preg_match('#</p>|<p[\s>]|</?li\b|<h[1-6]\b|</?t[rdh]\b#i', $gap)) {
                    $txt = trim(str_replace("\xC2\xA0", ' ', html_entity_decode(strip_tags(preg_replace('/\[[^\]]*\]/', '', $gap)))));
                    // Bildlink, kurzer Titel (nur durch <br> getrennt), Textlink derselben Zelle: eine Stelle
                    if ($txt === '' || ($prev_bild && !$ist_bild && mb_strlen($txt) <= 160 && !preg_match('#[.!?]\s*$#u', $txt))) { $gleich = true; }
                }
            }
            if (!$gleich) { $ords[] = $nr; }
            $prev_end = $e; $prev_bild = $ist_bild;
        }
        return $ords;
    }

    public static function satz_stellen(string $c, string $asin): array {
        $out = []; $ab = 0; $grp = self::stellen_gruppen($c, $asin);
        while (count($out) < 8 && ($i = strpos($c, $asin, $ab)) !== false) {
            $sm = self::satz_mit_link($c, $asin, $ab);
            if ($sm && $sm['linkende'] > $i) { $g_ = array_filter($grp, fn($x) => $x <= $sm['ord']); $sm['ord'] = $g_ ? max($g_) : $sm['ord']; $out[] = $sm; $ab = $sm['linkende']; } else { $ab = $i + 1; }
        }
        return $out;
    }

    

    /** eBay-Host passend zum Amazon-Land dieser Webseite. */
    public static function ebay_host(string $land): string {
        return ['de' => 'www.ebay.de', 'fr' => 'www.ebay.fr', 'es' => 'www.ebay.es', 'it' => 'www.ebay.it', 'co.uk' => 'www.ebay.co.uk', 'com' => 'www.ebay.com'][$land] ?? 'www.ebay.de';
    }

    /** Bearbeitbarer Satz auf der Austausch-Karte (nur bei Textlinks). */
    public static function satz_feld_html(string $alt, array $f, string $name = ''): string {
        $felder = ''; $j = 0; $land = self::land(''); $erster = null;
        foreach (array_slice(array_keys($f), 0, 3, true) as $pid) {
            $post = get_post((int) $pid); if (!$post) { continue; }
            $st = self::satz_stellen((string) $post->post_content, $alt); if (!$st) { continue; }
            $erster = $erster ?? $st[0];
            foreach ($st as $k => $sm) {
                if (++$j > 6) { break 2; }
                $v = add_query_arg(['sab_zeige' => $alt, 'sab_nr' => $sm['ord']], (string) get_permalink((int) $post->ID));
                $e = admin_url('post.php?post=' . (int) $post->ID . '&action=edit&sab_zeige=' . rawurlencode($alt) . '&sab_nr=' . (int) $sm['ord']);
                $felder .= '<div style="margin:8px 0 0"><strong>' . (count($st) > 1 || count($f) > 1 ? 'Stelle ' . ($k + 1) . ' von ' . count($st) . ' in „' . esc_html(get_the_title($post)) . '“' : 'Satz im Artikel „' . esc_html(get_the_title($post)) . '“') . '</strong> (Link: „' . esc_html($sm['linktext']) . '“) '
                    . '<a class="button button-small" href="' . esc_url($v) . '" target="_blank" rel="noopener">ansehen ↗</a> <a class="button button-small" href="' . esc_url($e) . '" target="_blank" rel="noopener">im Editor bearbeiten ↗</a>'
                    . '<div style="margin:6px 0 0;padding:6px 8px;background:#fff;border:1px solid #dcdcde;border-radius:4px;font-size:15px;line-height:1.5"><small style="color:#50575e">So liest sich der Satz auf der Seite (Link gelb):</small><br>' . preg_replace('/⟦\d+⟧/u', '', str_replace('【LINK】', '<mark style="background:#fff3a3;padding:0 3px">' . esc_html($sm['linktext']) . '</mark>', esc_html($sm['maske']))) . '</div><small style="color:#50575e">Zum Ändern das Feld darunter benutzen. Dort steht der Satz mit Platzhaltern: 【LINK】 = hier sitzt der Link, ⟦1⟧ = Formatierung wie fett oder kursiv.</small><textarea name="sab_satz[' . esc_attr($alt) . '][' . $j . ']" rows="3" style="width:100%;margin-top:4px;font-size:15px;line-height:1.5;background:#fff">' . esc_textarea($sm['maske']) . '</textarea><input type="hidden" name="sab_satz_alt[' . esc_attr($alt) . '][' . $j . ']" value="' . esc_attr($sm['maske']) . '"></div>';
            }
        }
        if ($felder === '') { return ''; }
        $term = self::suchtext_aus_satz($name, $alt, self::text_vor_stelle($alt, $f));
        return '<div style="margin:10px 0 0;max-width:760px;padding:8px 10px;border:1px solid #c5d9ed;border-radius:6px;background:#f6fafe"><strong>Textlink: Satz anpassen</strong><br><small>Der Satz steht hier als Klartext. <strong>【LINK】</strong> ist der Link (sein Text bleibt, wie er ist) und muss genau einmal drinbleiben; ⟦1⟧ … sind Formatierungen, die du stehen lassen oder löschen kannst. Geändert wird nur dieser Satz, vorher wird der Artikel gesichert (Rückgängig).</small>' . $felder
            . '<div style="margin:10px 0 0;padding-top:8px;border-top:1px solid #c5d9ed"><label><strong>eBay als Ausweichlink:</strong> Suchbegriff <input type="text" name="sab_ebay_term[' . esc_attr($alt) . ']" value="' . esc_attr($term) . '" size="30"></label> '
            . '<button class="button" name="sab_ebay_ein" value="' . esc_attr($alt) . '" title="Setzt hinter jeden Textlink dieses Produkts „oder bei eBay“ (eBay-Suche mit Partner-ID); der Artikel wird vorher gesichert">„oder bei eBay“ dahinter einfügen</button> <a class="button" href="' . esc_url('https://' . self::ebay_host($land) . '/sch/i.html?_nkw=' . rawurlencode($term)) . '" target="_blank" rel="noopener">Bei eBay ansehen ↗</a></div></div>';
    }

    

    

    

    /** Geänderter Satz für den nächsten Tausch: [Satz vorher mit {{LINK}}, Satz nachher]. */
    public static $satz_aend = null;

    

    

    

    

    

    

    

    

    

    

    // ---------- Umbau-Werkzeug: feste Amazon-Links in Artikeln => Plugin-Platzhalter ----------

    /** Seite der Gesamtvorschau, die nach einem Tausch wieder geöffnet wird. */
    public static int $vorschau_seite = 1;
    public static int $vorschau_ab = 0;   // Gesamtvorschau: Artikel-ID, ab der die Seite beginnt (hält die Reihenfolge stabil, auch wenn zwischendurch Artikel umgebaut werden)

    const UMBAU_MAX = 30;       // Artikel, die per Häkchen auf einmal umgebaut werden dürfen
    const UMBAU_PROSEITE = 15; // Artikel pro Durchgang (kurz genug gegen Zeitlimits)

    /** Löst einen Amazon-Kurzlink (Sitestripe, amzn.to / amzn.eu) über seine Weiterleitung auf die Produkt-URL auf; Ergebnis 30 Tage gemerkt. */
    /** Zähler: Kurzlinks, die in diesem Durchgang wegen der Abruf-Grenze noch nicht aufgelöst wurden. */
    public static $kurz_offen = 0;

    public static function kurzlink_aufloesen(string $url): string {
        static $budget = 40;   // höchstens so viele neue Abrufe pro Seitenaufruf, der Rest folgt beim nächsten Klick
        $key = 'sab_kurz_' . md5($url);
        $c = get_transient($key);
        if ($c !== false) { return (string) $c; }
        if (get_transient($key . '_f') !== false) { return ''; }   // vor kurzem nicht entscheidbar: nicht bei jedem Klick wieder lange warten
        static $start = 0.0; if ($start === 0.0) { $start = microtime(true); }
        if ($budget <= 0 || microtime(true) - $start > 8) { self::$kurz_offen++; return ''; }   // Zeitgrenze: lieber beim nächsten Klick weitermachen als in einen PHP-Zeitfehler zu laufen
        $budget--;
        $r = wp_safe_remote_head($url, ['timeout' => 4, 'redirection' => 6]);
        $ziel = '';
        if (!is_wp_error($r)) {
            $o = $r['http_response'] ?? null;
            $ziel = ($o && method_exists($o, 'get_response_object') && !empty($o->get_response_object()->url)) ? (string) $o->get_response_object()->url : '';
        }
        if (($ziel === '' || preg_match('#^https?://(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/#i', $ziel)) && !is_wp_error($r) || ($ziel === '' && is_wp_error($r))) {   // Weiterleitung nicht verfolgt (z. B. neues link.amazon-Format): Location-Köpfe von Hand folgen, notfalls mit GET
            $u = $url;
            for ($i = 0; $i < 6 && microtime(true) - $start <= 14; $i++) {
                $rr = wp_safe_remote_get($u, ['timeout' => 3, 'redirection' => 0, 'headers' => ['Range' => 'bytes=0-0']]);
                if (is_wp_error($rr)) { break; }
                $loc = wp_remote_retrieve_header($rr, 'location'); if (is_array($loc)) { $loc = (string) end($loc); }
                if ($loc === '' || $loc === null) { if ($i > 0) { $ziel = $u; } break; }
                if (strpos((string) $loc, 'http') !== 0) { $loc = preg_replace('#^(https?://[^/]+).*$#', '$1', $u) . '/' . ltrim((string) $loc, '/'); }
                $u = (string) $loc; $ziel = $u;
                if (!preg_match('#^https?://(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/#i', $u)) { break; }
            }
        }
        if ($ziel === '' && !is_wp_error($r)) { set_transient($key . '_f', 1, 10 * MINUTE_IN_SECONDS); return ''; }   // nicht entscheidbar, später nochmal
        set_transient($key, $ziel, $ziel === '' ? DAY_IN_SECONDS : 30 * DAY_IN_SECONDS);
        return $ziel;
    }

    /** Zwei bis drei Kurznamen-Vorschläge aus dem Amazon-Titel (lang mit Merkmal, nur Produktart, Anfang des Titels); innen mit drei Leerzeichen wie in der Produktliste. */
    public static function kurzname_varianten(string $titel): array {
        $a = self::kurzname_aus_titel($titel); if ($a === '') { return []; }
        $v = [$a];
        $art = trim(explode(' | ', $a)[0]);
        if ($art !== '' && $art !== $a) { $v[] = $art; }
        $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($titel))));
        $t = trim(preg_split('/\s[-–|]\s|[,(]/u', $t, 2)[0]);
        $kurz = trim(implode(' ', array_slice(preg_split('/\s+/u', $t), 0, 5)), " -–|,");
        if ($kurz !== '' && !in_array($kurz, $v, true) && mb_strlen($kurz) <= 45) { $v[] = $kurz; }
        return array_slice(array_values(array_unique($v)), 0, 3);
    }

    

    

    

    /** Hinweis an Kandidaten ohne Handdaten: Score ist vorsichtig zu lesen, die Helfersitzung trägt Prime/Sterne nach. */
    public static function handdaten_hinweis(string $asin): string {
        static $m = null; if ($m === null) { $m = self::manuell_daten(); }
        return isset($m[$asin]) ? '' : '<br><small style="color:#8a5a00" title="Prime, Sterne und Anzahl fehlen noch; sie stehen in der Liste „Handdaten fehlen“ (Reiter Score) für die Helfersitzung">Handdaten ungeprüft, Score vorsichtig lesen</small>';
    }

    /** Kurzname im Stil „Produktart | Merkmal“: Marke und Beiwerk fallen weg, hinten steht eine aussagekräftige Zahl (Anzahl oder Maß), z. B. „Cuello de caracol | Set de 12“. */
    public static function kurzname_aus_titel(string $t): string {
        $t = self::titel_ohne_marke($t);
        if ($t === '') { return ''; }
        $merk = '';
        if (preg_match('/(\d+(?:[.,]\d+)?\s*(?:m|cm|mm)\s*x\s*\d+(?:[.,]\d+)?\s*(?:m|cm|mm)|\d+(?:[.,]\d+)?(?:\s*x\s*\d+(?:[.,]\d+)?){1,2}\s*(?:m|cm|mm))\b/iu', $t, $m)) {
            $merk = str_replace('.', ',', $m[1]);
            if (preg_match('/(?:m|cm|mm)\s*x\s*\d/i', $merk)) { $merk = preg_replace('/(\d)\s*(cm|mm|m)\b/i', '$1 $2', preg_replace('/\s*x\s*/i', ' x ', $merk)); }   // 20 m x 50 mm
            else { $merk = preg_replace('/\s*x\s*/i', 'x', $merk); $merk = preg_replace('/\s*(cm|mm|m)$/i', ' $1', $merk); }   // 196x76x97 cm
        }
        elseif (preg_match('/(\d+)\s*(?:x\s*)?(?:piezas?|pcs|uds?\.?|unidades|st[üu]ck|pack\b)/iu', $t, $m) || preg_match('/(?:set|juego|paquete|lote)\s+(?:de\s+)?(\d+)/iu', $t, $m)) { $merk = 'Set de ' . $m[1]; }
        elseif (preg_match('/(\d+(?:[.,]\d+)?)\s*(kg|ml|cm|mm|m|l|g)\b/iu', $t, $m)) { $merk = str_replace('.', ',', $m[1]) . ' ' . strtolower($m[2]); }
        if ($merk === '') {   // keine Maße oder Stückzahl erkannt: wenigstens irgendeine Zahl aus dem Titel behalten (Alexander 25.10.)
            if (preg_match('/\b(\d{1,3})\s?-?er\b/iu', $t, $m)) { $merk = $m[1] . 'er'; }
            elseif (preg_match('/(?<![\d.,])(\d{1,4}(?:[.,]\d+)?)(?![\d])\s*(%|teilig|-teilig|stück|x)?/iu', $t, $m) && !preg_match('/^(19|20)\d\d$/', $m[1])) { $merk = str_replace('.', ',', $m[1]) . (($m[2] ?? '') !== '' ? ' ' . ltrim($m[2], '-') : ''); }
        }
        $t0 = $t;
        $t = (string) (preg_replace('/\s+/u', ' ', $t) ?? $t);   // kein gültiges UTF-8: preg_* liefert sonst false/null und count() stürzt ab
        if (preg_match('/^\S+(?:\s\S+)?\s[-–|:]\s+(.{12,})$/u', $t, $mb)) { $t = $mb[1]; }   // „Marke – Produktname“: Marke vorn weglassen
        $w = (array) (preg_split('/\s+/u', $t) ?: [$t]);   // unbekannte Marke vorn ist schon in titel_ohne_marke() entfernt
        $art = trim((string) (preg_split('/\s[-–|]\s|[,:(]|\s(?:con|para|contra|mit|für|de\s+\d)\s/iu', implode(' ', $w), 2) ?: [implode(' ', $w)])[0]);
        $art = (string) (preg_replace('/\s*\d.*$/u', '', $art) ?? $art);   // ab der ersten Zahl abschneiden
        $art = trim(implode(' ', array_slice((array) (preg_split('/\s+/u', $art) ?: [$art]), 0, 5)), " -–|,");
        if ($art === '') { $art = mb_substr($t, 0, 40); }
        if (count((array) (preg_split('/\s+/u', $art) ?: [$art])) < 3) {   // zu kurz, um das Produkt zu beschreiben: mindestens drei Wörter aus dem Titel nehmen
            $lang = trim((string) (preg_replace('/\s*[\d(,].*$/u', '', $t) ?? $t));
            $wl = (array) (preg_split('/\s+/u', $lang !== '' ? $lang : $t) ?: [$t]);
            if (count($wl) < 3) { $wl = (array) (preg_split('/\s+/u', $t) ?: [$t]); }
            $art = trim(implode(' ', array_slice($wl, 0, min(4, max(3, count($wl))))), " -–|,");
        }
        $art = mb_strtoupper(mb_substr($art, 0, 1)) . mb_substr($art, 1);
        return $merk !== '' && stripos($art, $merk) === false ? $art . ' | ' . $merk : $art;
    }

    

    

    /** Kennt Amazon das Produkt laut letztem Abruf der Übersicht nicht mehr? Ohne Abruf oder bei unbekanntem Land: nein. */
    

    public static function asin_weg(string $asin, string $land): bool {
        $mp = self::land('');
        $st = get_option('sab_uebersicht_stand_' . ($land !== '' ? $land : $mp));
        if (is_array($st) && !empty($st['items']) && !isset($st['items'][$asin]) && time() - (int) ($st['ts'] ?? 0) < 2 * HOUR_IN_SECONDS && in_array($asin, self::alle_asins(), true)) { return true; }   // beim letzten Abruf mitgefragt, aber nicht zurückgekommen
        $alt = get_option('sab_alt_' . ($land !== '' ? $land : $mp) . '_' . $asin);
        return is_array($alt) && !empty($alt['weg']);   // beim Anzeigen als „nicht mehr bekannt“ erkannt
    }

    /** Rezensionslink (auch als Kurzlink, wenn aufgelöst werden darf): [Land, ASIN] oder null. */
    public static function rezension_ziel(string $url, bool $aufloesen = false): ?array {
        $url = html_entity_decode(trim($url));
        if ($aufloesen && preg_match('#^https?://(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/#i', $url)) { $url = self::kurzlink_aufloesen($url); if ($url === '') { return null; } }
        if (self::seite_art($url) !== 'rezension') { return null; }
        if (!preg_match('#^https?://(?:www\.)?amazon\.(es|de|fr|it|co\.uk|com|ca|com\.au)/(?:product-reviews|dp)/([A-Za-z0-9]{10})#i', $url, $m)) { return null; }
        return [strtolower($m[1]), strtoupper($m[2])];
    }

    public static function umbau_url(string $url, bool $aufloesen = false): ?array {
        $url = html_entity_decode($url);
        if (preg_match('#^https?://link\.amazon/(?:[^?\#]*/)?(?:dp/|gp/product/|asin=)?\??(B0[A-Z0-9]{8})(?![A-Za-z0-9])#', $url, $lk) || preg_match('#^https?://link\.amazon/[^\#]*[?&]asin=([A-Z0-9]{10})(?![A-Za-z0-9])#i', $url, $lk)) { return [self::land(''), strtoupper($lk[1])]; }   // neues link.amazon-Format mit ASIN in der Adresse: Land der Webseite
        if ($aufloesen && preg_match('#^https?://(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/#i', $url)) { $url = self::kurzlink_aufloesen($url); if ($url === '') { return null; } }
        if (self::seite_art($url) === 'rezension') { return null; }   // Rezensionslinks (/product-reviews/ASIN, #customerReviews) bleiben Rezensionslinks, nie ein Produktlink
        if (!preg_match('#^https?://(?:www\.)?amazon\.(es|de|fr|it|co\.uk|com)/(?:[^?\#]*/)?(?:dp|gp/product|gp/aw/d)/([A-Za-z0-9]{10})#i', $url, $u) && !preg_match('#^https?://(?:www\.)?amazon\.(es|de|fr|it|co\.uk|com)/[^\#]*[?&]asin=([A-Z0-9]{10})(?![A-Za-z0-9])#i', $url, $u)) { return null; }
        return [strtolower($u[1]), strtoupper($u[2])];
    }

    

    

    /** Alle Produkte, die in einer Tabellenzelle stehen: Amazon-Links mit /dp/ASIN, [aawp fields="ASIN"], [amz_bild|produkt|link asin="ASIN"]. @return array<string,array{0:string,1:string}> */
    public static function zelle_asins(string $cell): array {
        $out = [];
        if (preg_match_all('#href=(["\'])(.*?)\1#is', $cell, $hs)) {
            foreach ($hs[2] as $h) { $u = self::umbau_url($h); if ($u) { $out[$u[1] . '|' . $u[0]] = [$u[1], $u[0]]; } }
        }
        if (preg_match_all('#\[(?:aawp|amazon|amz_(?:bild|produkt|link))\b[^\]]*?(?:fields|asin|box)=(?:"|\'|&\#34;|&quot;)?([A-Za-z0-9]{10})\b[^\]]*\]#i', $cell, $ms)) {
            foreach ($ms[1] as $mi => $a) { $a = strtoupper($a); $l = preg_match('#\bland=["\']?([a-z.]+)#i', $ms[0][$mi], $lm) && isset(self::LAENDER[strtolower($lm[1])]) ? strtolower($lm[1]) : self::land(''); $out[$a . '|' . $l] = [$a, $l]; }
        }
        return $out;
    }

    /** Meldungen des Umbaus, warum eine Tabelle bewusst nicht umgebaut wurde (Abweichung zwischen Bild, Link und Titel). */
    public static array $skip_laender = [];
    /** Gründe, warum einzelne Links übersprungen wurden (mit Artikeltitel). */
    public static array $skip_gruende = [];
    public static array $umbau_abw = [];
    /** Hinweise, was der Umbau nach dem Bild angepasst hat (Link oder Titel passten nicht zum Bildprodukt). */
    public static array $umbau_info = [];
    /** Bei Amazon unbekannte ASINs, auf die der Umbau gestoßen ist (die Vorschau bietet dafür einen Ersatz an). */
    public static array $umbau_weg = [];
    /** Meldungstext => Schlüssel, unter dem man die Abweichung als „gewollt, in Ordnung“ bestätigen kann. */
    public static array $umbau_keys = [];
    /** Bild+Textlink-Paare der letzten Analyse: asin => [status (karte|titel_fehlt), titel, text]. Nur für die farbige Vorschau. */
    public static array $paare_log = [];

    

    

    

    /** Rezensionslinks in einer Tabellenzelle ([amz_rezension] oder fester Amazon-Rezensionslink): aus $in entfernen, Text zurückgeben. @return ?array{0:bool,1:string} [gefunden, Text]; null, wenn der Link zu einem anderen Produkt gehört */
    public static function zelle_rez(string &$in, string $asin): ?array {
        $fund = false; $text = '';
        if (preg_match_all('#\[amz_rezension\b([^\]]*)\](.*?)\[/amz_rezension\]#is', $in, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                if (!preg_match('#\basin=(["\'])([A-Za-z0-9]{10})\1#i', $x[1], $am) || strtoupper($am[2]) !== $asin) { return null; }
                $fund = true; if ($text === '') { $text = trim(html_entity_decode(strip_tags($x[2]))); }
                $in = str_replace($x[0], '', $in);
            }
        }
        if (preg_match_all('#\[amz_link\b([^\]]*)\](.*?)\[/amz_link\]#is', $in, $m, PREG_SET_ORDER)) {   // Textlink, dessen Text auf Rezensionen verweist („Rezensionen bei Amazon“)
            foreach ($m as $x) {
                $tx = trim(html_entity_decode(strip_tags($x[2])));
                if (!preg_match('/rezension|reviews?\b|avis\b|reseñas|recensioni|opiniones/iu', $tx) || !preg_match('#\basin=([\"\'])([A-Za-z0-9]{10})\1#i', $x[1], $am) || strtoupper($am[2]) !== $asin) { continue; }
                $fund = true; if ($text === '') { $text = $tx; }
                $in = str_replace($x[0], '', $in);
            }
        }
        if (preg_match_all('#<a\b[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)</a>#is', $in, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                if (stripos($x[3], '<img') !== false || ($rz = self::rezension_ziel($x[2], true)) === null) { continue; }
                if ($rz[1] !== $asin) { return null; }
                $fund = true; if ($text === '') { $text = trim(html_entity_decode(strip_tags($x[3]))); }
                $in = str_replace($x[0], '', $in);
            }
        }
        return [$fund, mb_substr(str_replace(['"', '[', ']'], '', $text), 0, 40)];
    }

    

    

    

    /** Titel, die der Umbau in [amz_titel] verwandelt hat: ASIN => ursprünglicher Text (wird als Kurzname gespeichert). */
    public static array $neue_namen = [];
    public static bool $karten = false;
    public static int $karten_n = 0;

    

    /** Wandelt feste Amazon-Links eines Textes um. @return array{0:string,1:int,2:int} [neuer Text, umgewandelt, übersprungen] */
    /** Ein Platzhalter im src-Attribut eines Bildes wird von WordPress nicht ausgegeben (kaputtes Bild). Hier wird das ganze Bild-Element (samt umgebendem Link) durch den Platzhalter ersetzt, der Bild und Link selbst ausgibt. */
    /** Ein Satzpunkt, der nach dem Umbau allein hinter einer Einzelkarte stehen blieb ([/amz_karten]. oder [/amz_karten]<br>.), wird nicht ausgegeben. */
    public static function karte_punkt($c) {
        if (!is_string($c) || strpos($c, '[/amz_karten]') === false) { return $c; }
        $neu = preg_replace('#(\[amz_karte\b[^\]]*\bstil="einzel"[^\]]*\]\s*\[/amz_karten\])(?:\s*<br\s*/?>)*\s*[.!]+(?=\s*(?:</p>|<|$))#i', '$1', $c);
        return $neu ?? $c;
    }

    public static function attr_reparieren($c) {
        if (!is_string($c) || strpos($c, '[amz_') === false) { return $c; }
        $re = '#(?:<a\b[^>]*>\s*)?<img\b[^>]*?\bsrc=(["\'])(\[amz_bild\b[^\]]*\](?:\[/amz_bild\])?)\1[^>]*>(?:\s*</a>)?#is';
        $neu = preg_replace_callback($re, function ($m) { $sc = $m[2]; return substr($sc, -11) === '[/amz_bild]' ? $sc : $sc . '[/amz_bild]'; }, $c);
        return $neu ?? $c;
    }

    

    

    

    

    

    

    

    
    

    

    

    

    

    

    

    

    

    

    

    

    

    

    

    

    /** Baut einen einzelnen Artikel um (Sicherung vorher). @return array{0:int,1:int,2:int} [umgebaute Links, übersprungen, geändert 0/1] */
    

    

    

    

    

    

    

    /** Hat Shogen diesen Kurzlink als „so lassen“ bestätigt? Dann zählt er nicht als Problem und der Umbau lässt ihn aus. */
    public static function kurz_ok(string $url): bool {
        $l = (array) get_option('sab_kurz_ok', []);
        return $l && in_array(html_entity_decode(trim($url)), $l, true);
    }

    

    

    

    

    

    

    /** Vorschau: jeder Amazon-Link des Artikels vorher und nachher (ohne etwas zu speichern). */
    

    

    

    public static bool $lauf_weiter = false;   // true, wenn die Seite direkt aus einem Klick auf „Alle problemlosen umbauen“ kommt (nur dann macht sie von selbst weiter)

    

    

    public static bool $karten_weiter = false;

    

    

    

    /** Tausch ALT => NEU in allen Artikeln (mit Sicherung, Kurzlinks der Spalte, Titel, Schutz vor Doppelung). @return string Meldung für den Redakteur */
    

    

    /** Amazons „alternative Produkte“ zu nicht mehr verfügbaren Produkten: Zeilen „ALTE-ASIN | ASIN1, ASIN2, ASIN3 | Datum“ (liest die Mac-Sitzung von der Amazon-Seite). */
    public static function amz_alternativen(): array {
        $out = [];
        foreach (preg_split('/\R/', (string) get_option('sab_amz_alt', '')) as $z) {
            $t = array_map('trim', explode('|', $z));
            $a = self::asin($t[0] ?? ''); if (strlen($a) !== 10) { continue; }
            $l = array_values(array_filter(array_map([__CLASS__, 'asin'], explode(',', (string) ($t[1] ?? ''))), fn($x) => strlen($x) === 10));
            if ($l) { $out[$a] = ['liste' => $l, 'datum' => (string) ($t[2] ?? '')]; }
        }
        return $out;
    }

    /** Treffer der Amazon-Suche nach dem Produkttitel (liest die Mac-Sitzung): Zeilen „ALTE-ASIN | ASIN1, ASIN2, ASIN3 | Datum“. */
    /** „Kunden kauften auch“: Zeilen <code>ASIN | ASIN1, ASIN2, … | Datum</code> (von der Mac-Sitzung von der Amazon-Produktseite gelesen). */
    public static function auch_gekauft(): array {
        $out = [];
        foreach (preg_split('/\R/', (string) get_option('sab_auch_gekauft', '')) as $z) {
            $t = array_map('trim', explode('|', $z));
            $a = self::asin($t[0] ?? ''); if (strlen($a) !== 10) { continue; }
            $l = array_values(array_unique(array_filter(array_map([__CLASS__, 'asin'], explode(',', (string) ($t[1] ?? ''))), fn($x) => strlen($x) === 10 && $x !== $a)));
            if ($l) { $out[$a] = ['liste' => $l, 'datum' => (string) ($t[2] ?? '')]; }
        }
        return $out;
    }

    

    /** Einmal-Importe: feste Zeilen, die pro Seite genau einmal ergänzt werden (nur neue ASINs, nichts überschreiben). Ersetzt das Eintippen im Backend. */
    const IMPORTE = [
        '2026-10-26-such-kand' => ['host' => 'schneckenhilfe.de', 'option' => 'sab_such_kand', 'zeilen' => [
            'B08562GF55 | B00B8QSSZY, B0DK7X57NC, B07BHMJKFJ | 2026-10-26',
            'B085631P3W | B00B8QSSZY, B0DK7X57NC, B07BHMJKFJ | 2026-10-26',
            'B01EC7PRMW | B00B8QSSZY, B006DUH03G, B0DK7X57NC | 2026-10-26',
            'B07SC2VNHM | B0DK7X57NC, B00B8QSSZY | 2026-10-26',
            'B07S8XF8P6 | B0DK7X57NC, B00B8QSSZY | 2026-10-26',
            'B06XJ2GV3H | B0CG9Y4Q6F, B09KNCD6G1, B0838CTXD7 | 2026-10-26',
        ]],
        '2026-10-26-such-kand-feder' => ['host' => 'federhilfe.de', 'option' => 'sab_such_kand', 'zeilen' => [
            'B01MU8UQ64 | B004WO8ZIE, B000WFLAMA, B091TXGPP9 | 2026-10-26',
            'B08VKRJ5D4 | B0037YHTMS | 2026-10-26',
            'B09VH7LSN7 | B08CXDRVFQ, B085TM4GRC | 2026-10-26',
            'B07R2DK75K | B0BSLTNV6R, B098D8VG8F, B08SYNFTFG | 2026-10-26',
            'B0769DG96T | B0037YHTMS | 2026-10-26',
            'B0869LW28K | B000WFLAMA, B00OY271L6, B004WO8ZIE | 2026-10-26',
            'B081D5NHVC | B09GBB2GQR, B08PZCCTJ8 | 2026-10-26',
            'B074G11BCW | B0D12L44BN, B08W4P33M6 | 2026-10-26',
            'B08NVW6Z45 | B09GBB2GQR | 2026-10-26',
            'B004SUHRI6 | B0CZ6PJGBQ, B0CZ6WLJHB | 2026-10-26',
            'B005MIBCMK | B0D12L44BN, B0D251WX3G, B0CZ415595 | 2026-10-26',
            'B002RXARXS | B0B2PYMX9F, B00NJQTHJC, B083YSS2MC | 2026-10-26',
            'B09X65D63W | B000WFLAMA, B004WO8ZIE, B091TXGPP9 | 2026-10-26',
            'B01M8KINM2 | B0D12L44BN, B08W4P33M6 | 2026-10-26',
        ]],
        '2026-10-26-such-kand-schnecken-2' => ['host' => 'schneckenhilfe.de', 'option' => 'sab_such_kand', 'zeilen' => [
            'B01EUS5G1U | B0F1DB4ZDL, B0FHRGMQ48, B0F93PWHPV | 2026-10-26',
            'B00D1VO916 | B07ST2P369, B0CDH4R958 | 2026-10-26',
            'B0167513IO | B08JGX3NYM, B08RNM1D5H, B06XDQW7BF | 2026-10-26',
        ]],
        '2026-10-26-such-kand-zecken-1' => ['host' => 'zeckenhilfe.de', 'option' => 'sab_such_kand', 'zeilen' => [
            'B00E5AK7ZE | B001QC34LS, B07FTRT8WN, B07F89JFH6 | 2026-10-26',
            'B008BI50OY | B07PRJFSWC, B07F89JFH6, B001QC34LS | 2026-10-26',
            'B00F0LVLUM | B08DDF49L6, B06VW88X76 | 2026-10-26',
            'B0983557BB | B0DBHR1XK3, B001EJOHYG | 2026-10-26',
        ]],
        '2026-10-26-such-kand-feder-2' => ['host' => 'federhilfe.de', 'option' => 'sab_such_kand', 'zeilen' => [
            'B08KJ9WTDN | B085CX8W6B, B073T9SM39 | 2026-10-26',
            'B0031HDYFM | B0001IP95C, B0001IP95M | 2026-10-26',
        ]],
        '2026-10-26-such-kand-zecken-2' => ['host' => 'zeckenhilfe.de', 'option' => 'sab_such_kand', 'zeilen' => [
            'B01E7I39GW | B07DLVKMT3, B07LG6W18Y, B07SJ6TXYG | 2026-10-26',
            'B00EF3X028 | B01CWAP0F0, B07DJD9DJM, B09W5V82K6 | 2026-10-26',
            'B01CXA3OW0 | B0B5H15521, B093LR5P62, B0F9FV7GKX | 2026-10-26',
        ]],
        '2026-10-26-such-kand-schnecken-3' => ['host' => 'schneckenhilfe.de', 'option' => 'sab_such_kand', 'zusammen' => true, 'zeilen' => [   // PC-Sitzung: bis 8 Kandidaten, neue vor die vorhandenen
            'B00D1VO916 | B07ST2P369, B0CDH4R958, B0944BTD7P, B09419LZSW, B07PRX8YHY, B0872JB5HX, B0C5XYJ9RR, B08L5JYG5B | 2026-10-26',
            'B0167513IO | B08JGX3NYM, B08D6RGB1H, B07HKJZCVL, B08RNM1D5H, B06XDQW7BF, B00VFYMPCQ, B00I4XWO7C, B07HKD8LWQ | 2026-10-26',
        ]],
        '2026-10-26-such-kand-zecken-3' => ['host' => 'zeckenhilfe.de', 'option' => 'sab_such_kand', 'zeilen' => [   // PC-Sitzung: automatisch nach Name (ab 40 %), ungeprüft; Bauart prüft der Austausch beim Anzeigen; nur Produkte ohne bisherige Kandidaten
            'B00EB0SPQG | B008ALWD24, B0F7LDDGNS, B0D4R348MW, B0CP6581P5, B0058WXMSW | 2026-10-26',
            'B00UFMDYP6 | B00U7BTLZM, B09JYZLD6X, B07VRBMWJ9, B01A8D0GSO, B077HXRKJ3 | 2026-10-26',
            'B0061WFSIK | B0CXDTVM3C | 2026-10-26',
            'B00LOCJZCW | B0827XBBVK, B008ALWD24, B00PE5VBAY, B0FC56TKWB | 2026-10-26',
            'B00I227TP2 | B00LAY9ZME, B00LAYA4P6, B01D01RBAC, B01D01QX9W, B01F24W42U | 2026-10-26',
            'B00GYZXS18 | B004EF3SH4, B00GULCCFY | 2026-10-26',
            'B015FPEG2W | B0FBS9C2G2, B01MF5TXQJ, B008ALWD24, B0FC56TKWB | 2026-10-26',
            'B08594YVZ9 | B00JDQQMXQ, B08641NGH6, B0F4QTWRZX, B00JDQT2O2, B08X4TWLL1 | 2026-10-26',
            'B07F86MB3H | B0CD8DQ22Y | 2026-10-26',
            'B00EX6H42E | B00E67W1IM, B09HKSCVQG, B07PRJFSWC, B07F89JFH6, B07CR8FXDY | 2026-10-26',
            'B00UVIDN7S | B07FTRT8WN, B0BVG1CX5H, B0F9PQL5RX, B0CBBS6FQ9 | 2026-10-26',
            'B0831H9G94 | B07DLVKMT3, B07LG6W18Y, B07SJ6TXYG | 2026-10-26',
        ]],
        '2026-10-26-such-kand-feder-5' => ['host' => 'federhilfe.de', 'option' => 'sab_such_kand', 'zusammen' => true, 'zeilen' => [   // PC-Sitzung: bis 8 Kandidaten je Produkt, neue vor die vorhandenen; Bauart prüft der Austausch beim Anzeigen
            'B07R2DK75K | B0D9JTH8DW, B08CB48SX7, B08P4Q969L, B0BSN188DT, B08P5TT7NF, B08SYWXRKF, B0B21K47D4, B0CX5GWWDT | 2026-10-26',
            'B01MU8UQ64 | B0CWP2NJGV, B0CK3W738W, B08P5Q97NF, B0CG6D8KJN, B0CF5QF6DT, B09C8WY395, B0CXJFT8VK, B0CX6GF8HN | 2026-10-26',
            'B074G11BCW | B0D12L44BN, B0DN5Q2PS4, B0D2XBS1LY, B0FG7KJ7NG, B0CRHTL846, B0G2XNQ7PZ, B0C2KZDXSH, B071R8XTHB | 2026-10-26',
            'B07PYHJLMC | B00JA9UJW6, B0DN5Q2PS4, B0D2XBS1LY, B0D679PSYT, B071R8XTHB, B0GJ8L6N6Y, B0GFN8LF9F, B0GS94JRDQ | 2026-10-26',
            'B08NVW6Z45 | B0CFVP59DL, B09GBB2GQR, B096RWQTL1, B08N4GBV35, B0D679PSYT, B08T7QB2RW, B0GGBK6VJ2, B0DKN3RZGD | 2026-10-26',
            'B01M8KINM2 | B07VJ5YW3D, B093XVHQ6D, B0H138BPXC | 2026-10-26',
            'B005MIBCMK | B00JA9UJW6, B00J6C9XMY, B00J6CCT9S, B00J6C1YSK, B00J6C6FHA, B08WHSTTQQ, B0D12L44BN, B0D251WX3G | 2026-10-26',
            'B09X65D63W | B0D946TSVN | 2026-10-26',
            'B002RXARXS | B0D31SBQNG, B0CCNJXPDT, B0FGJFY77V, B0BHSRR2HW, B0B1DJLQKT, B0D31S5W33, B0D31SK5K8 | 2026-10-26',
            'B007BQLV5E | B0BFJL4445, B0CWB19KTM, B003NWTMJC, B07B2JFY22 | 2026-10-26',
            'B09C9NRQJ7 | B0DKCFLFKW, B07VWW2XYX, B0CL2QWS38, B0CG1KT18B, B002CX0BSO, B002SKTJJS, B0CJYHKTLC, B0CJYG9XPZ | 2026-10-26',
            'B08CMNG99T | B08284C5S9, B0842V8K73, B08CMZPR7W, B087D5GG1C, B0CGV7439P, B0D8W312DB, B0D8W1DL9J, B0D8W9878Z | 2026-10-26',
            'B083M2SM3Y | B0CGV7MVHS, B0CGV6D865, B08CMZPR7W, B0CGV7C5Y7, B0CGV9Z17L, B0D8W312DB, B0D8W48747, B0D8VZGBZ4 | 2026-10-26',
            'B083M4K3RL | B0CGV9Z17L, B08CMZPR7W, B0D8W312DB, B0D8W48747, B0D8VZGBZ4, B0CGV7MVHS, B0CGV6D865, B0D8TGMDD5 | 2026-10-26',
            'B083M1B2LT | B0CGV727H2, B0CGV81PGM, B0D8W45HB5, B0D8VZGBZ4, B0D8W1DL9J, B08PL2T4WV, B08CMZPR7W, B0CGV7878N | 2026-10-26',
            'B08CMLN5VM | B0D8W48747, B0CGV7BYBN, B0D8VZGBZ4, B0CGV6D865, B0D8TGXLHJ, B08PL2T4WV, B08CMZPR7W, B0CGV7439P | 2026-10-26',
            'B08CN33RN6 | B0CGV7BYBN, B0D8TGXLHJ, B0D8W48747, B0CGV9Z17L, B0CGV5W9ZQ, B0CGV6D865, B0D8VZGBZ4, B0D8TGMDD5 | 2026-10-26',
            'B07PJLHWKS | B07CZHNJ86, B085DNPH2C, B0CFYC456B, B0CF5L3RWJ, B0CFF9ZC7T, B0CFF5STTZ, B0CGV33WHG, B0CFVJ8QLD | 2026-10-26',
            'B07YLRJWL8 | B0BSLTNV6R, B078WT4BGD, B0BSFWT7TF, B0CFYC456B, B0DB1VBTVV, B0CZ6PJGBQ, B0CFYBVH9J, B0FJRPTLCC | 2026-10-26',
            'B00PEB3WF0 | B00G44JBF6, B0B59SNJHN, B00PEB43KS, B00PEB3R2S, B00G44JKVG, B00G44J804, B00PEB3OWQ, B00HU6IHEI | 2026-10-26',
            'B01GSY9MD2 | B07W3PH15D, B0F83MVZQ7, B0CNKVCSMJ, B0D942HFY6 | 2026-10-26',
            'B0741D4LGG | B0B15C8TC1, B09SLSKYLF, B07FYNYV15, B09ZLBV3DN | 2026-10-26',
            'B00AJGKZC8 | B00AJGL6U8, B0CZTZDYX2, B0CZTZZHKS, B00B0CQEMK, B0DG9BZVL7, B08JVCS5VW, B08FMJFN5X | 2026-10-26',
            'B00OJ7AIT8 | B00ENIOF4C, B00ENIOFG0, B006Z40T0Q, B007FG05WA, B07DNKNZD4, B008MHZ2UQ, B08WLZPZ47, B07LBYHM29 | 2026-10-26',
            'B0869PHW9P | B0CWB19KTM, B08DD2G82Z, B085YCVWPQ, B0CZ6JBSMG | 2026-10-26',
            'B005YCM6OC | B086C4YR95, B002HHP13K | 2026-10-26',
            'B086C4YR95 | B086C979Q8, B01N6KLJIX, B009LI2B1S, B077Z5Q1HR, B0BSFWT7TF, B00P160HWO, B0852S4847, B00W1F4SXW | 2026-10-26',
            'B00WMHPEQE | B00FEDRUSI, B0F5HV4Z42, B07KSN3D53, B00SVAJEV2, B08W5F2GCV, B0BG2C44LP, B0BG2BYCNC, B08W59C3YQ | 2026-10-26',
            'B005VQ8NBQ | B0D8LDTF4Q, B005YCM6OC, B002HHP13K | 2026-10-26',
            'B00G2J026U | B0066N98V2, B00G2J015C, B0066NB19O, B00466F41O, B000WFI9R4, B000WFI9Q0, B004DI9PT2, B00G2IZYSM | 2026-10-26',
            'B009FASV5W | B09DSVWRKX, B016QE4QOE, B00P160HWO, B0BNF4F95W, B0CFF9ZC7T, B0FL6N7KKM, B016QE4JDM, B0H2C1ZNQ1 | 2026-10-26',
            'B09LF76TZD | B09LFFZMVQ, B07MTFDBRF | 2026-10-26',
            'B0073GYFHS | B005YCM6OC, B002HHP13K, B005VQ8NBQ, B081VM8M97, B002AX4N0S, B01JBFUCB6 | 2026-10-26',
            'B002U6IU1S | B0001IP95M, B0001IP93O, B00H6HPSD4, B0001IP94I, B0001IP952, B07QQLLBSC | 2026-10-26',
            'B0037YHTMS | B0F5HW6W31, B07C9W8VCS, B00I03WRXM, B001E50USW, B001P3SUX0, B08M98NC1C, B08M8KF5NT, B08M94PPT8 | 2026-10-26',
            'B00VV8L298 | B00VV8KXZM, B0CG6FVWDP, B00OY274M2, B0BFJL4445, B0CGVGF4X7, B0BG4SQ6TV, B0BVRDFQ3P, B0BFJKGS2G | 2026-10-26',
            'B09X44H5X6 | B0BP7PQ7SG, B09YDLG2FT, B0D8Q8MDRN, B0CK4393LH, B00VV8KXZM, B07QQLLBSC | 2026-10-26',
            'B08M3FKVSL | B0D8PYWZ88, B0CG6FVWDP, B07M85TYQY, B08VS6XFD9, B08YFH81HG, B08YFGDRMX, B091TXGPP9, B0CG6D8KJN | 2026-10-26',
            'B07PJW211S | B07PDHJ4ML, B07MTFDBRF, B0CJV1W2VQ, B07KFLV7MW, B08M66FH21, B09QHRVJPH, B0CWB19KTM, B0BKQBGNDT | 2026-10-26',
            'B08M8KF5NT | B08M98NC1C, B08M94PPT8, B0CGLY63PV | 2026-10-26',
            'B00JPE65Z6 | B0852S4847, B083JMP12D, B0852RPP5V, B083JMTGNJ | 2026-10-26',
            'B01CYS5C7Q | B0CXJFT8VK, B09JLLPD5S, B005446EXY, B0G53K8TSJ, B07BXSP2R8, B01CYS5BX6 | 2026-10-26',
            'B01M3S25LR | B0G574MKHH, B0D1JYSBP1, B01M2ZDF57, B0013V15YA, B00JPE65Z6, B09QHRVJPH, B0B3GZ62ZJ, B09B2FVL2B | 2026-10-26',
            'B09FSPYFYG | B0H2M42DFQ, B0CXJFT8VK, B0CX6GF8HN, B08NW5FH5V, B07BXSP2R8, B0BSHCJRDM, B085N96FZJ, B0CK4393LH | 2026-10-26',
            'B001E52XWI | B01BM4GV64, B000QINBZC, B001GXWHBK, B00VTS9MRE, B01DI733DM, B01BM4GWWW, B01BM4GVZK, B001E50USW | 2026-10-26',
            'B087H6XD97 | B0852S4847, B087D76TK4, B0852RPP5V, B0G5B8RLVF, B084WWSKGP, B0CWB19KTM, B0BN4PF6BS, B0CB2WN4SV | 2026-10-26',
            'B085BPN1BG | B0CTMQ63F8, B09M8YY894, B0CG6D8KJN, B0D946TSVN, B0CXJFT8VK, B0CX6GF8HN, B0DNSMV7TM, B0CLB75SF1 | 2026-10-26',
            'B0816L8XGJ | B07KSN3D53, B0C6LYP7FN, B07KSD9RWJ, B0BR6JQQGM, B0CFY4YNXP, B0CGV7439P, B0CFF5STTZ, B0F6371XT8 | 2026-10-26',
            'B00518JSGI | B00518MI9C, B00518IE86, B07J6NR9SQ | 2026-10-26',
            'B00H6HPSD4 | B0CGLY63PV, B0GZ3CC8J7, B07QMYD8F3 | 2026-10-26',
            'B08M94PPT8 | B08M8KF5NT, B08M98NC1C, B0CGLY63PV | 2026-10-26',
            'B07TBKS6V9 | B083JMT9T6, B083JMTGNJ, B0BFJKGS2G, B0CGLY63PV, B07B2JFY22 | 2026-10-26',
            'B07QMYLZRD | B07QMYD8F3 | 2026-10-26',
            'B084C219C3 | B0CGLY63PV, B0GZ3CC8J7 | 2026-10-26',
            'B000QSGILG | B0001IP95M, B0001IP93O, B0001IP9YS, B0001IP94I, B0001IP934, B00A6F4VFO | 2026-10-26',
            'B0001IP9YS | B0001IP94S, B0001IP94I, B0001IP934, B0001IP95M, B0001IP93O, B000QSINPA, B0001IP95W, B001493YEA | 2026-10-26',
            'B085N96FZJ | B085N89QYT, B08X2WVNGZ, B085N8VNWT, B0D8PYWZ88, B0CF5QF6DT, B0852S4847, B083JMT9T6, B09DSN641T | 2026-10-26',
            'B083Z98H8X | B0D8Q8MDRN, B0842V8K73, B07ZFYKLM4, B0843HQW9V | 2026-10-26',
            'B0CK4393LH | B0CK3W738W, B07KKMMF57, B0CXJFT8VK, B07BXSP2R8, B0D8Q8MDRN, B0BP7PQ7SG | 2026-10-26',
            'B09T1C4YXC | B0D88CGK39, B0C872RHRK, B085N89QYT, B085N96FZJ, B08X2WVNGZ, B085N8VNWT | 2026-10-26',
            'B0G4VTPF2J | B0G4VSWP21 | 2026-10-26',
            'B08W5F2GCV | B00FEDRUSI, B0F5HV4Z42, B07KSN3D53, B07KSD9RWJ, B00SVAJEV2, B0BG2C44LP, B088L46J1S, B0BG2BYCNC | 2026-10-26',
            'B00GQH1OYC | B0F5HWSTJQ | 2026-10-26',
            'B09BYYMVVD | B016QE4QOE, B00EYPPMX2, B08P4Q969L, B0BN4MR55X, B016QE4JDM, B0BN4PF6BS, B09C1NJ6BW, B08P5TT7NF | 2026-10-26',
            'B08SYNFTFG | B08SYNVZRR, B07VWW2XYX, B09NBMR317, B09NBMMS32, B00P160HWO, B086Q9Q3KZ, B0DKCFLFKW, B0FJ2KWW2Y | 2026-10-26',
            'B08F7XF8R1 | B07ZFYKLM4, B0843HQW9V, B08284C5S9, B0842V8K73, B08CMZPR7W, B087D5GG1C, B089M9XX5M, B0DM9DBWV6 | 2026-10-26',
            'B0CS31QGHQ | B0BV29724V, B0B3MPG1N6, B0C5HW1S26, B0DQ6WPHSH, B0DJ2G12RT, B0BV28FRPD, B0GF1MNJN6, B0DSG7X5ZK | 2026-10-26',
            'B00AXXZ1ZI | B07MTFDBRF, B08SYNFTFG, B08K9B8L7F, B00QNT3L30, B08SYNVZRR, B0D1JYSBP1, B07VWW2XYX, B0CFF9ZC7T | 2026-10-26',
            'B003CGXI2G | B073T9SM39, B0CG6D8KJN, B095RBG5SH, B0CZ6WLJHB, B0GXDPM5HP, B0D946TSVN, B09C8VLHWQ, B0CXJFT8VK | 2026-10-26',
            'B096VWTT3F | B084QQS1Y6, B0D31SK5K8 | 2026-10-26',
            'B08BNMHSDM | B0CYSJHJ9R | 2026-10-26',
            'B000QSINPA | B0001IP95M, B0001IP94S, B0001IP9YS, B0001IP94I, B00A6F4VFO, B0001IP95W, B001493YEA, B0001IP952 | 2026-10-26',
            'B00A7EE9Y2 | B000QSINPA | 2026-10-26',
            'B01DAFTNEU | B0GVJP4THF, B0FXRFM3Z4, B0GTND8FD2, B097B5TJQB, B0DXPGTKTK | 2026-10-26',
            'B073YBM8TH | B08HMZ2VLQ, B0B7NZW5XK, B08W8GTWNT, B0C5819971, B0B3HZQW3L, B0FWBYGK4F, B0FWBY8N2P, B0CD7RV9YJ | 2026-10-26',
            'B083M3MJYB | B0CGV7439P, B0D8W48747, B0CGV7BYBN, B0CGV5W9ZQ, B0CGV6D865, B0D8VZGBZ4, B0D8WFHW2H, B0CGV7M582 | 2026-10-26',
            'B08BZTGT4W | B08FTBY4L4, B08FTC6QT5, B08FT8YF5P, B0CFXZNFX9, B0CFXYSQCW, B0CFY4YNXP, B0CFF5STTZ, B085DNPH2C | 2026-10-26',
            'B07GBNVT5K | B00KS3YLKE, B0157V16GS, B00ANZL2UE, B00AA7XCVM, B00N8L397O, B00ANZL56K, B00ANZL59W, B00AA7XD3E | 2026-10-26',
        ]],
        '2026-10-26-such-kand-maulwurf-2' => ['host' => 'maulwurfhilfe.de', 'option' => 'sab_such_kand', 'zusammen' => true, 'zeilen' => [   // Mac-Sitzung: Maulwurf-Schrecken alle Solar (teils 4er-Sets); neue vor die vorhandenen
            'B0H4RCDFW6 | B0H4R83YBT, B0HMGJPJ16, B0H5WH8YWJ, B0HGQ2RZBQ, B0HGQDWB2F, B0H29XCMHV, B0HKXR1BV9, B0GXDQ93CY | 2026-10-26',
            'B07PHCWNH1 | B0H29XCMHV, B0H4R83YBT, B0GXDQ93CY, B0HMGJPJ16, B0HGQ2RZBQ, B0H5KR79XS, B0HKXR1BV9, B0HGQDWB2F | 2026-10-26',
            'B07PH1FNSP | B0H29XCMHV, B0H4R83YBT, B0GXDQ93CY, B0HMGJPJ16, B0HGQ2RZBQ, B0H5KR79XS, B0HKXR1BV9, B0HGQDWB2F | 2026-10-26',
            'B0C3RM9RDH | B0H29XCMHV, B0H4R83YBT, B0GXDQ93CY, B0HMGJPJ16, B0HGQ2RZBQ, B0H5KR79XS, B0HKXR1BV9, B0HGQDWB2F | 2026-10-26',
            'B09DGVNDDG | B00EIP9F8G, B0FXB6V2BG, B08KKCSFV9, B0DFYKKFSB, B0B4PQQVTH, B0D9MFN7CQ, B0FX691X1T, B09HNSLTBJ | 2026-10-26',
            'B09DGTGY8Y | B00EIP9F8G, B0FXB6V2BG, B08KKCSFV9, B0DFYKKFSB, B0B4PQQVTH, B0D9MFN7CQ, B0FX691X1T, B09HNSLTBJ | 2026-10-26',
            'B07K19PB9C | B00EIP9F8G, B0FXB6V2BG, B08KKCSFV9, B0DFYKKFSB, B0B4PQQVTH, B0D9MFN7CQ, B0FX691X1T, B09HNSLTBJ | 2026-10-26',
            'B09Q363DTB | B00EIP9F8G, B0FXB6V2BG, B08KKCSFV9, B0DFYKKFSB, B0B4PQQVTH, B0D9MFN7CQ, B0FX691X1T, B09HNSLTBJ | 2026-10-26',
            'B09WYY1K18 | B0BQLHM1C5, B0C3CRVH74, B07QW9C6NY, B0GGQN4XZ8, B0CQC6Q1TM, B0GSG6ZDGG, B0C5T47S73 | 2026-10-26',
            'B0182BTRI4 | B0BW4BNGCF, B07SWBVL3R, B07PDGRWDB, B0DLH2HJDT, B0G3LVM8FG, B0F24HCM59, B0FR8CSYLD, B0F3JRRJCD | 2026-10-26',
        ]],
        '2026-10-26-such-kand-schnecken-4' => ['host' => 'schneckenhilfe.de', 'option' => 'sab_such_kand', 'zusammen' => true, 'zeilen' => [   // Mac-Sitzung: Schneckenzaun nur 6 Treffer, B07BHMJKFJ/B08SW421HX/B09TTYK5HZ/B006DUH03G wenige Bewertungen (weniger sicher); Saat: Wildblumen-/Bienenweide
            'B08562GF55 | B00UVQQYFI, B00B8QSSZY, B07BHMJKFJ, B08SW421HX, B09TTYK5HZ, B006DUH03G | 2026-10-26',
            'B00D1VO916 | B07MK3Q8G5, B07RD876TC, B07KVM35TW, B07ST2P369, B0GT56XWFJ, B0CDH4R958, B0GTBY1X9P, B0872JB5HX, B0CXGZ14Y5 | 2026-10-26',
        ]],
        '2026-10-26-such-kand-feder-6' => ['host' => 'federhilfe.de', 'option' => 'sab_such_kand', 'zusammen' => true, 'zeilen' => [   // Mac-Sitzung: Nistkasten XXL, Teekannennest (Halbhöhlen); neue vor die vorhandenen
            'B09T1C4YXC | B073T9SM39, B08P5Q97NF, B0CG6D8KJN, B085CX8W6B, B0BSHCJRDM, B0BT46LC5X, B09RTSPDZK, B08NW5FH5V | 2026-10-26',
            'B0731JJNDQ | B091TXGPP9, B0CG6FVWDP, B0D8PYWZ88, B0B29H9TV2, B0BFJL4445, B0001IP93O, B083JMP12D, B09C8VLHWQ | 2026-10-26',
        ]],
        '2026-10-26-korrektur-feder' => ['host' => 'federhilfe.de', 'option' => 'sab_such_kand', 'zeilen' => [], 'ersetzen' => [   // nur wenn die Zeile noch genau so dasteht (von Hand Geändertes bleibt)
            'B01MU8UQ64 | B004WO8ZIE, B000WFLAMA, B091TXGPP9 | 2026-10-26' => 'B01MU8UQ64 | B0CXJFT8VK, B0CX6GF8HN, B0F3P51Q4M | 2026-10-26',
            'B08VKRJ5D4 | B0037YHTMS | 2026-10-26' => '',
        ]],
        '2026-10-26-such-kand-feder-3' => ['host' => 'federhilfe.de', 'option' => 'sab_such_kand', 'zeilen' => [   // PC-Recherche, ab 60 % Namensübereinstimmung; Bauart prüft der Austausch beim Anzeigen gegen den Kontext
            'B07R2DK75K | B0B4C4P424, B0D9JTH8DW, B0B21K47D4 | 2026-10-26',
            'B07PYHJLMC | B00JA9UJW6, B0DN5Q2PS4, B0GH72QN8J | 2026-10-26',
            'B08NVW6Z45 | B0GX1DVKCS, B0CFVP59DL | 2026-10-26',
            'B01M8KINM2 | B07VJ5YW3D, B093XVHQ6D, B0H138BPXC | 2026-10-26',
            'B005MIBCMK | B00J6C6FHA, B00JA9UJW6, B00J6C9XMY | 2026-10-26',
            'B09X65D63W | B0D946TSVN | 2026-10-26',
            'B002RXARXS | B0D31SBQNG, B0FGJFY77V, B0BHSRR2HW | 2026-10-26',
            'B000WFLAKW | B09VXF8MCH, B09PR4L6CM, B09PR7T9MY | 2026-10-26',
            'B079Y526G4 | B01EYG822I, B01EYG7Z3U | 2026-10-26',
            'B08BRGLK3Y | B01MSE1PWU | 2026-10-26',
            'B08CMNG99T | B0D8W48747, B0CGV79TGG, B0CGV639Q7 | 2026-10-26',
            'B083M2SM3Y | B0CGV79TGG, B0CGV7MVHS | 2026-10-26',
            'B083M4K3RL | B0D8TGXLHJ, B0D8VZGBZ4, B0CGV9Z17L | 2026-10-26',
            'B083M1B2LT | B0CGV7878N, B0CGV727H2 | 2026-10-26',
            'B08CMLN5VM | B0CGV7878N, B0D8WFHW2H, B0D8W9878Z | 2026-10-26',
            'B08CN33RN6 | B0CGV7BYBN, B0D8TGXLHJ | 2026-10-26',
            'B09YDLWJKR | B09YDLG2FT, B09JLLPD5S, B09C8WY395 | 2026-10-26',
            'B07PJLHWKS | B07CZHNJ86, B085DNPH2C, B0CFYC456B | 2026-10-26',
            'B00PEB3WF0 | B00G44JKVG, B00G44JBF6, B00PEB43KS | 2026-10-26',
            'B0741D4LGG | B0B15C8TC1, B0FT1BSLBH | 2026-10-26',
            'B00AJGKZC8 | B086VLXGGD, B00AJGL6U8, B08CHMWGYT | 2026-10-26',
            'B00OJ7AIT8 | B006Z40T0Q, B007FG05WA | 2026-10-26',
            'B0869PHW9P | B0CZ6JBSMG | 2026-10-26',
            'B005YCM6OC | B002HHP13K, B005VQ8NBQ, B0CG6D8KJN | 2026-10-26',
            'B086C4YR95 | B08M66FH21, B0CWB1XSR4, B0BLK8NP9Y | 2026-10-26',
            'B005VQ8NBQ | B005YCM6OC, B002HHP13K, B0D8LDTF4Q | 2026-10-26',
            'B009FASV5W | B009X737UQ, B00DL05QHI, B0FR38688H | 2026-10-26',
            'B0073GYFHS | B005YCM6OC, B002HHP13K, B005VQ8NBQ | 2026-10-26',
            'B0037YHTMS | B0F5HW6W31, B07C9W8VCS, B001E50USW | 2026-10-26',
            'B0001IP93O | B09YDLG2FT, B07MCVNPP1, B07QQLLBSC | 2026-10-26',
            'B00VV8L298 | B00VV8KXZM, B0CG6FVWDP, B00OY274M2 | 2026-10-26',
            'B08M3FKVSL | B0CG6FVWDP, B0CGVGF4X7 | 2026-10-26',
            'B07PJW211S | B07PDHJ4ML, B0CG6FVWDP | 2026-10-26',
            'B08M8KF5NT | B08M98NC1C, B08M94PPT8, B0CGLY63PV | 2026-10-26',
            'B01M3S25LR | B0G574MKHH, B01M2ZDF57 | 2026-10-26',
            'B09FSPYFYG | B0CXJFT8VK, B0CX6GF8HN | 2026-10-26',
            'B07MTG2Q59 | B07MTFDBRF, B07KHXBDSQ | 2026-10-26',
            'B085BPN1BG | B0CG6FVWDP, B0D8PYWZ88 | 2026-10-26',
            'B0816L8XGJ | B07KSN3D53, B07KSD9RWJ, B0BR6JQQGM | 2026-10-26',
            'B00518JSGI | B00518MI9C, B00518IE86, B07J6NR9SQ | 2026-10-26',
            'B08M94PPT8 | B08M98NC1C, B08M8KF5NT, B0CGLY63PV | 2026-10-26',
            'B07QMYLZRD | B0GZ3CC8J7, B0CGLY63PV | 2026-10-26',
            'B084C219C3 | B0CGLY63PV, B0GZ3CC8J7 | 2026-10-26',
            'B0001IP9YS | B0001IP94I, B0001IP934, B0001IP95M | 2026-10-26',
            'B085N96FZJ | B08X2WVNGZ, B085N89QYT, B085N8VNWT | 2026-10-26',
            'B0G4VTPF2J | B0G4VSWP21, B085DNPH2C, B0CGV33WHG | 2026-10-26',
            'B08W5F2GCV | B07R4LX23Q, B07KSN3D53, B088L46J1S | 2026-10-26',
            'B00GQH1OYC | B0F5HWSTJQ | 2026-10-26',
            'B09BYYMVVD | B09NBMR317, B09V6H5W6H | 2026-10-26',
            'B08SYNFTFG | B08SYNVZRR, B002SKTJJS | 2026-10-26',
            'B08F7XF8R1 | B0DM9DBWV6, B0843HQW9V | 2026-10-26',
            'B0CS31QGHQ | B0B3MPG1N6, B0C5HW1S26, B0DQ6WPHSH | 2026-10-26',
            'B000QSINPA | B0001IP95M, B0001IP94S, B0001IP9YS | 2026-10-26',
            'B07PK47VMM | B01MSE1PWU | 2026-10-26',
            'B01DAFTNEU | B0GVJP4THF, B0FXRFM3Z4, B097B5TJQB | 2026-10-26',
            'B00AE9TF7G | B08C7YKNQX, B0BXPYC925, B0D53KPHN2 | 2026-10-26',
            'B083M3MJYB | B0CGV7439P, B0CGV7BYBN | 2026-10-26',
            'B08BZTGT4W | B0CFF5STTZ, B08FTBY4L4 | 2026-10-26',
            'B07R6L3RZL | B0CL6H26D2, B0D2XBS1LY, B0D679PSYT | 2026-10-26',
            'B07GBNVT5K | B00ANZL2UE, B00ANZL57Y, B00ANZL1IC | 2026-10-26',
            'B09LFFZMVQ | B016QE4N4M, B00P160MKQ, B075DVVJQB | 2026-10-26',
            'B01KKDI5NA | B0001IP93O, B0001IP95M, B0001IP9YS | 2026-10-26',
        ]],
        '2026-10-26-such-kand-feder-4' => ['host' => 'federhilfe.de', 'option' => 'sab_such_kand', 'zusammen' => true, 'zeilen' => [   // Mac-Sitzung: neue Kandidaten kommen vor die vorhandenen, nichts geht verloren
            'B01MU8UQ64 | B0CXJFT8VK, B0CX6GF8HN, B004WO8ZIE, B0H2FL51W8, B0CK3W738W | 2026-10-26',
            'B08VKRJ5D4 | B07C9W8VCS, B081ZCWS1F, B07QMYD8F3, B07QMYLZRD, B00H6HPSD4 | 2026-10-26',
            'B0769DG96T | B07QMYD8F3, B00H6HPSD4, B0CGLY63PV, B07QMYLZRD | 2026-10-26',
            'B08KJ9WTDN | B00BEE9XJ0, B005YCM6OC, B002HHP13K, B085CX8W6B | 2026-10-26',
            'B09VH7LSN7 | B01617SWTQ, B003HSV67S, B07QJ719WS, B007MO6178, B00H7Z8RNI | 2026-10-26',
            'B07R2DK75K | B00OY271PW, B0B21K47D4, B08FDFY9SL, B0DF57ZQF8 | 2026-10-26',
            'B0869LW28K | B004WO8ZIE, B095RBG5SH, B00OY271L6, B0CK3W738W | 2026-10-26',
            'B00ITDM31E | B00H6HPSD4, B0CGLY63PV | 2026-10-26',
            'B09X65D63W | B0001IP95M, B0001IP94S, B09YDLG2FT | 2026-10-26',
        ]],
        '2026-10-26-kurznamen-feder' => ['host' => 'federhilfe.de', 'option' => 'sab_produkte', 'zeilen' => [
            'B0F3P51Q4M | Nistkasten   2er-Set, 32 mm',
        ]],
        '2026-10-26-kurznamen-feder-2' => ['host' => 'federhilfe.de', 'option' => 'sab_produkte', 'zeilen' => [
            'B07QHYTSXZ | Mehlschwalbennest   Einzelnest, Holzbeton',
            'B0CJJV2HDF | Vogeltränke   Flussstein, frostsicher',
            'B095RBG5SH | Nistkasten   Spechtschutz, nesträubersicher',
            'B0DXLK5NR6 | Vogelfutter   Paprika, eichhörnchenresistent',
            'B0H1WZ5VT1 | Vogeltränke   Granit, rund 27 cm',
            'B0078KSZW0 | Kotbrett   für Mehlschwalbennest',
            'B0BP2HZ72F | Nistkasten   Holzbeton, Kohlmeise',
            'B0CGLQC4CD | Vogeltränke   Granit, frostsicher',
            'B0037YHTMS | Schwalbennest   Esschert',
            'B0DJJL5LYD | Rauchschwalbennest   Nisthilfe',
            'B0DWT2FLMC | Vogelbad   Naturstein, grau',
            'B0D2L4613K | Vogelfutter   Beeren und Früchte, 1 kg',
            'B07MQV13LW | Nistkasten   Holzbeton, grün',
            'B07CHTXRFV | Vogelschreck   Rabe, Kunststoff',
            'B0CR9S4W6B | Eichhörnchenabweiser   für Vogelhaus',
            'B0B4DLTZ1V | Katzenabwehr   Stachelmatten, 12 Stück',
            'B0D8Q8MDRN | Nistkasten   Stare, Metalldach',
            'B0FNKHSCDL | Nisthilfe   Waldkauzröhre, 83 cm',
        ]],
        '2026-10-26-kurznamen-maulwurf' => ['host' => 'maulwurfhilfe.de', 'option' => 'sab_produkte', 'zeilen' => [
            'B0H4R83YBT | Maulwurfschreck   Solar, 2er-Set',
            'B08X2V8FL8 | Nistkasten   Steinkauz, Waldkauz',
            'B075T5TTQB | Maulwurfschreck   Solar mit Erdspieß',
        ]],
        '2026-10-26-kurznamen-schnecken' => ['host' => 'schneckenhilfe.de', 'option' => 'sab_produkte', 'zeilen' => [
            'B07SFV13F2 | Kupferband   50 mm x 30 m',
        ]],
    ];

    

    public static function such_kandidaten(): array {
        $out = [];
        foreach (preg_split('/\R/', (string) get_option('sab_such_kand', '')) as $z) {
            $t = array_map('trim', explode('|', $z));
            $a = self::asin($t[0] ?? ''); if (strlen($a) !== 10) { continue; }
            $l = array_values(array_filter(array_map([__CLASS__, 'asin'], explode(',', (string) ($t[1] ?? ''))), fn($x) => strlen($x) === 10));
            if ($l) { $out[$a] = ['liste' => $l, 'datum' => (string) ($t[2] ?? '')]; }
        }
        return $out;
    }

    /** Link zur Amazon-Suche nach dem Titel des Produkts (damit man sofort sieht, was Amazon dazu anzeigt). */
    /** Suchtext für Amazon: der Produktname, sonst (bei Textlinks ohne echten Namen) das Nomen direkt vor dem Link plus Zahlen mit Einheit, z. B. „Akku 12V 10Ah“; nie die ASIN, wenn der Satz etwas hergibt. */
    public static function suchtext_aus_satz(string $name, string $alt, string $satz): string {
        if (trim($name) !== '' && !self::generischer_linktext($name)) { return $name; }
        $tech = array_map(fn($t) => preg_replace_callback('/[a-z]+$/', fn($m) => $m[0] === 'ah' ? 'Ah' : strtoupper($m[0]), $t), self::technik_begriffe($satz));
        $nom = array_values(array_filter(self::schluesselbegriffe($satz, 8), fn($w) => !preg_match('/^\d/', $w)));
        $nom = array_map(fn($w) => mb_strtoupper(mb_substr($w, 0, 1)) . mb_substr($w, 1), $tech ? array_slice($nom, -1) : array_slice($nom, -2));
        $q = trim(implode(' ', array_merge($nom, array_slice($tech, -2))));
        return $q !== '' ? $q : $alt;
    }

    public static function such_link(string $titel): string {
        return 'https://' . self::LAENDER[self::land('')][0] . '/s?k=' . rawurlencode(mb_substr(trim(preg_replace('/\s+/u', ' ', $titel)), 0, 120));
    }

    /** Welche Produkte getauscht werden müssen: weg (Amazon kennt es nicht), kein Preis/Rang, nicht lieferbar, unklar. @return array<string,string> ASIN => Grund */
    /** Amazon hat die ASIN beim letzten Abruf eindeutig abgewiesen (ungültig/nicht zugänglich). Fehlende Daten durch gescheiterte Abrufe zählen nicht. */
    public static function amazon_unbekannt(string $asin, array $d): bool {
        if (self::bild_frisch(self::land(''), $asin)) { return false; }   // ein frisches Bild liegt vor: das Produkt ist bekannt (Altlast aus früheren Fehlabrufen)
        return !isset($d['items'][$asin]) && in_array($asin, array_map('strval', (array) get_option('sab_ungueltige_asins', [])), true);
    }

    public static function tausch_faelle(array $d, array $trotz): array {
        $out = [];
        foreach (self::alle_asins() as $asin) {
            $x = $d['items'][$asin] ?? null;
            if (!$x) { if (self::amazon_unbekannt((string) $asin, $d)) { $out[$asin] = 'Amazon kennt das Produkt nicht mehr'; } continue; }
            if (isset($trotz[$asin])) { continue; }
            if (($x['preis'] ?? '') === '' && (($x['rang'] ?? null) === null || $x['rang'] > 300000)) { $out[$asin] = 'kein Preis, kein brauchbarer Rang'; continue; }
            if (!self::unklar($x) && (empty($x['lieferbar']) || ($x['status'] ?? '') === 'OUT_OF_STOCK')) { $out[$asin] = 'nicht lieferbar'; }
        }
        return $out;
    }

    /** Die letzten ein bis zwei Sätze (höchstens ~260 Zeichen) vor der ersten Fundstelle des Produkts im Artikel: dort steht oft, welches Produkt gemeint war. */
    /** Schlüsselnomen aus dem Satz vor einem Link (Produktart, nicht Marken): großgeschriebene Wörter, ohne Satzanfangs-Füllwörter und ohne Namen aus mehreren Großwörtern. Nur Verwaltung. @return string[] */
    public static function schluesselbegriffe(string $text, int $max = 6): array {
        $stop = ['möchte','möchten','wenn','dann','auch','dabei','hier','zudem','außerdem','alternativ','besonders','gerne','allerdings','natürlich','jedoch','daher','deshalb','damit','dafür','bitte','tipp','beispiel','beispielsweise','hinweis','achtung','wichtig','unter','anderem','allem','kann','können','sollte','sollten','wer','wir','sie','man','eine','einen','einem','einer','dieser','diese','dieses','jeder','jede','viele','manche','einige','garten','gärten','jahr','jahre','jahren','zeit','euro','amazon','link','produkt','produkte','produkten','empfehlen','empfehlenswert','empfehlung','empfehlungen','wasser','boden','pflanzen','pflanze','tiere','tier'];
        $tok = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        $gross = fn($w) => (bool) preg_match('/^\p{Lu}\p{Ll}{3,}$/u', $w);
        $einheit = ['volt', 'ampere', 'amperestunden', 'amperestunde', 'watt', 'liter', 'meter', 'zentimeter', 'millimeter', 'kilogramm', 'gramm'];
        $out = []; foreach (array_slice(self::technik_begriffe($text), -3) as $tb) { $out[$tb] = 1; }
        foreach ($tok as $i => $w) {
            if (!$gross($w) || in_array(mb_strtolower($w), $stop, true) || in_array(mb_strtolower($w), $einheit, true)) { continue; }
            if (($i > 0 && $gross($tok[$i - 1])) || (isset($tok[$i + 1]) && $gross($tok[$i + 1]) && !in_array(mb_strtolower($tok[$i + 1]), $stop, true))) { continue; }   // Namen wie „Rieger Hoffmann“
            $b = mb_strtolower($w);
            if (mb_strlen($b) >= 9 && preg_match('/(ungen|ionen)$/u', $b)) { $b = mb_substr($b, 0, -2); }
            elseif (mb_strlen($b) >= 8 && substr($b, -2) === 'en') { $b = mb_substr($b, 0, -2); }
            $out[$b] = 1;
        }
        return array_slice(array_keys($out), 0, $max);
    }

    public static function text_vor_stelle(string $asin, array $f): string {
        static $c = [];
        if (isset($c[$asin])) { return $c[$asin]; }
        $c[$asin] = '';
        if (!$f) { return ''; }
        foreach (array_slice(array_keys($f), 0, 3, true) as $pid) {
            $post = get_post((int) $pid); if (!$post) { continue; }
            $t = (string) $post->post_content; $i = strpos($t, $asin); if ($i === false) { continue; }
            $vor = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('/\[[^\]]*\]/', ' ', mb_scrub(substr($t, max(0, $i - 900), min($i, 900))))))));
            if (mb_strlen($vor) < 25) { continue; }
            $teile = preg_split('/(?<=[.!?:])\s+/u', $vor); $out = '';
            while ($teile && mb_strlen($out) < 160) { $out = array_pop($teile) . ($out !== '' ? ' ' . $out : ''); }
            $c[$asin] = mb_strlen($out) > 260 ? '…' . mb_substr($out, -260) : $out; break;
        }
        return $c[$asin];
    }

    /** Text rund um die Stelle, an der ein Produkt im Artikel steht (±600 Zeichen), für „passt der Ersatz inhaltlich?“. Nur bei Produkten auf wenigen Seiten. */
    public static function stellen_kontext(string $asin, array $f): string {
        if (!$f || count($f) > 10) { return ''; }
        $pid = (int) array_key_first($f); $post = get_post($pid); if (!$post) { return ''; }
        $c = (string) $post->post_content; $i = strpos($c, $asin); if ($i === false) { return ''; }
        return trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('/\[[^\]]*\]/', ' ', mb_scrub(substr($c, max(0, $i - 600), 1200))))));
    }

    /**
     * Ersatzkandidaten zu einem Problemprodukt: Amazons Alternativen, Empfehlung, Favoriten und der übrige Katalog des Plugins, gefiltert nach „passt zum ersetzten Produkt“
     * (gleiche Art, gleiche Gruppe oder gemeinsame Wörter, bei Produkten auf wenigen Seiten auch zur Textstelle), gereiht nach Score und Provision (5 % schlägt 3 %).
     * @return array{liste:array,aussortiert:array} liste: bis zu $max Kandidaten, bester zuerst
     */
    /** Entfernt Kandidaten, bei denen der Tausch ALT => Kandidat in einem Artikel eine zu nahe Doppelung ergäbe (gleiche Prüfung wie beim Festschreiben). Prüft die ersten 40, mit demselben Weg wie der Tausch (Artikel pro ALT einmal geladen). */
    public static function ohne_doppel_kandidaten(string $alt, array $liste, array $items = [], array $namen = [], array &$blockiert_liste = []): array {
        global $wpdb; static $cache = [];
        if (!isset($wpdb) || !$liste) { return $liste; }
        if (!isset($cache[$alt])) {
            $cache[$alt] = [];
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','future') AND post_type IN ('post','page') AND post_content LIKE %s", '%' . $wpdb->esc_like($alt) . '%'), ARRAY_A) as $r) { $cache[$alt][] = (string) $r['post_content']; }
        }
        if (!$cache[$alt]) { return $liste; }
        $out = [];
        foreach ($liste as $i => $c) {
            $blockiert = false;
            if (self::gleiche_bauart_nah($alt, (string) $c['asin'], $cache[$alt], $items, $namen)) { $blockiert = true; }   // Produktvielfalt: nicht zweimal dieselbe Bauart nebeneinander
            if (!$blockiert && $i < 40) { foreach ($cache[$alt] as $t) {   // genau der Weg des Tauschs: Kurzlinks der Spalte mitnehmen, dann Text tauschen, dann Doppelungs-Prüfung
                [$t1] = self::tausch_kurzlinks($t, $alt, (string) $c['asin'], ''); [$t2] = self::tausch_text($t1, $alt, (string) $c['asin'], [], '');
                if (self::doppel_neu($t, $t2, (string) $c['asin']) || self::doppel_neu($t, str_replace($alt, (string) $c['asin'], $t), (string) $c['asin'])) { $blockiert = true; break; }
            } }
            if (!$blockiert) { $out[] = $c; } else { $blockiert_liste[] = $c; }
        }
        return $out;
    }

    // ---------- Lernen aus Entscheidungen (datensparsam: nur ASINs, Platz, Quelle; höchstens 500 Einträge) ----------

    

    /** Vorschläge, die für dieses Produkt schon einmal abgelehnt wurden (ein höher gereihter Vorschlag wurde übergangen). @return array<string,int> ASIN => Anzahl */
    public static function lernen_abgelehnt(string $alt): array {
        $o = [];
        foreach ((array) get_option('sab_lern', []) as $e) { if (($e['a'] ?? '') === $alt) { foreach ((array) ($e['ab'] ?? []) as $a) { $o[$a] = ($o[$a] ?? 0) + 1; } } }
        return $o;
    }

    

    /** Auto-Kandidat (nur Anzeige): Quote der letzten 30 mindestens 90 %, Platz 1 mit Score-Abstand 15, Namens-/Textübereinstimmung. */
    public static function lernen_auto(array $c, int $alt_score, array $q): bool {
        return $q['n'] >= 30 && $q['quote'] >= 90 && !empty($c['ok']) && $c['score'] !== null && (int) $c['score'] - $alt_score >= 15 && (int) ($c['aehn'] ?? 0) >= 1 && (int) ($c['passt'] ?? 0) >= 2;
    }

    /** Schlüsselmerkmale eines Produkttexts: Zahl (einzel/doppel), Material, Tierart. Dienen als Ausschluss: widerspricht ein Merkmal, passt der Kandidat nicht. @return array<string,string[]> */
    public static function merkmale(string $t): array {
        $t = mb_strtolower($t); $o = [];
        $reg = [
            'zahl' => ['einzel' => '/einzel|\b1er\b|\bsingle\b|\bindividual\b|\bsimple\b|\bunique\b/u', 'doppel' => '/doppel|\b2er\b|\bdouble\b|\bdoble\b|\bduo\b|\btwin\b|\bzwillings/u'],
            'material' => ['holzbeton' => '/holzbeton|woodcrete|wood\s?concrete|hormig[oó]n de madera/u', 'lehm' => '/lehm|schlamm|\bton\b|\bclay\b|\bmud\b|arcilla|barro|argile/u', 'keramik' => '/keramik|ceramic|cer[aá]mic/u', 'metall' => '/metall|\bmetal\b|stahl|steel/u', 'stein' => '/granit|sandstein|\bstein\b|\bstone\b|piedra/u'],
            'tier' => ['mehlschwalbe' => '/mehlschwalbe/u', 'rauchschwalbe' => '/rauchschwalbe/u', 'schwalbe' => '/schwalbe|swallow|golondrina|hirondelle/u', 'meise' => '/meise|\btit\b|carbonero|m[eé]sange/u', 'star' => '/\bstar(en)?\b|starling/u', 'fledermaus' => '/fledermaus|\bbat\b|murci[eé]lago|chauve/u', 'igel' => '/\bigel|hedgehog|erizo|h[eé]risson/u', 'eule' => '/eule|kauz|\bowl\b|b[uú]ho|hibou/u', 'biene' => '/wildbiene|\bbiene|\bbee\b|abeja|abeille|insektenhotel|insect hotel/u', 'specht' => '/specht|woodpecker|pic\b/u', 'rotkehlchen' => '/rotkehlchen|robin|petirrojo/u']
        ];
        foreach ($reg as $g => $liste) { foreach ($liste as $k => $re) { if (preg_match($re, $t)) { $o[$g][] = $k; } } }
        if (!empty($o['material']) && in_array('holzbeton', $o['material'], true)) { $o['material'] = array_values(array_diff($o['material'], ['holz'])); }
        if (isset($o['tier']) && count($o['tier']) > 1) { $o['tier'] = array_values(array_diff($o['tier'], ['schwalbe'])); }
        return $o;
    }

    /** Widerspricht der Kandidat den Schlüsselmerkmalen des Produkts (Einzel/Doppel, Material, Tierart)? Fehlt ein Merkmal auf einer Seite, gilt es nicht als Widerspruch. */
    public static function merkmal_widerspruch(array $ref, array $cand): bool {
        foreach ($ref as $g => $a) {
            $b = $cand[$g] ?? []; if (!$b) { continue; }
            if ($g === 'tier') {
                $ok = false;
                foreach ($a as $x) { foreach ($b as $y) { if ($x === $y || $x === 'schwalbe' || $y === 'schwalbe') { $ok = true; } } }
                if (!$ok) { return true; }
            } elseif (!array_intersect($a, $b)) { return true; }
        }
        return false;
    }

    /** Steht in der Nähe der Ersetzungsstelle (±2500 Zeichen) schon ein anderes Produkt gleicher Bauart (gleiche Zahl wie Einzel/Doppel oder gleiches Material)? Dann wird der Kandidat nicht vorgeschlagen. */
    public static function gleiche_bauart_nah(string $alt, string $cand, array $artikel, array $items, array $namen): bool {
        $mc = self::merkmale(($namen[$cand] ?? '') . ' ' . (string) ($items[$cand]['titel'] ?? ''));
        $mc = array_intersect_key($mc, ['zahl' => 1, 'material' => 1]); if (!$mc) { return false; }
        foreach ($artikel as $t) {
            $off = 0;
            while (($i = strpos($t, $alt, $off)) !== false) {
                $off = $i + 10;
                $fenster = substr($t, max(0, $i - 2500), 5000 > strlen($t) ? strlen($t) : 5000);
                if (!preg_match_all('/\b(B[0-9A-Z]{9})\b/', $fenster, $m)) { continue; }
                foreach (array_unique($m[1]) as $n) {
                    if ($n === $alt || $n === $cand) { continue; }
                    $mn = self::merkmale(($namen[$n] ?? '') . ' ' . (string) ($items[$n]['titel'] ?? ''));
                    foreach ($mc as $g => $werte) { if (!empty($mn[$g]) && array_intersect($werte, $mn[$g])) { return true; } }
                }
            }
        }
        return false;
    }

    /** Auswahl von zwei bis drei Kurznamen für einen Kandidaten ohne eigenen Kurznamen; der erste ist vorgewählt. Wird beim Tausch als Name im Artikel genutzt. */
    public static function kurzname_wahl_html(string $alt, array $c, array $namen, array $x): string {
        if (($namen[$c['asin']] ?? '') !== '' || empty($x['titel'])) { return ''; }
        $v = self::kurzname_varianten((string) $x['titel']); if (!$v) { return ''; }
        $h = '<span class="sab-kn" style="display:block;margin-top:6px;border-top:1px dashed #ccc;padding-top:4px"><small><strong>Name im Artikel:</strong> kurz, ohne Marke, wenn passend mit Zahl am Ende (z. B. „Schneckenzaun Set Kupfer | 14-teilig“, ohne erzwungene Zahl)</small>';
        foreach ($v as $i => $n) { $h .= '<br><label style="display:inline"><input type="radio" name="sab_kn[' . esc_attr($alt) . '][' . esc_attr($c['asin']) . ']" value="' . esc_attr($n) . '"' . ($i === 0 ? ' checked' : '') . '> <small>' . esc_html($n) . '</small></label>'; }
        return $h . '</span>';
    }

    public static function austausch_kandidaten(string $alt, string $name, array $d, array $trotz, array $fund, int $max = 4): array {
        $items = (array) ($d['items'] ?? []); $namen = self::produkte(); $marken = (array) get_option('sab_marken', []);
        if (self::generischer_linktext($name)) { $name = ''; }   // „Angebot bei Amazon“ sagt nichts über das Produkt
        if (!defined('SAB_SYNC') && get_transient('sab_such_pruefung') === false) {   // eingetragene Suchtreffer ohne Amazon-Daten: Abruf im Hintergrund anstoßen (höchstens alle 10 Minuten)
            foreach (self::such_kandidaten() as $l_) { foreach ($l_['liste'] as $b_) { if (!isset($items[$b_])) { set_transient('sab_such_pruefung', 1, 10 * MINUTE_IN_SECONDS); foreach (array_keys(self::LAENDER) as $ld_) { delete_transient("sab_uebersicht_{$ld_}"); } break 2; } } }
        }
        $q = [];
        foreach ((self::amz_alternativen()[$alt]['liste'] ?? []) as $i => $a) { $q[$a] = 'Amazon-Alternative ' . ($i + 1); }
        foreach ((self::such_kandidaten()[$alt]['liste'] ?? []) as $i => $a) { $q[$a] = $q[$a] ?? 'Amazon-Suche ' . ($i + 1); }
        foreach ((self::auch_gekauft()[$alt]['liste'] ?? []) as $a) { $q[$a] = $q[$a] ?? 'Kunden kauften auch'; }
        foreach (self::ersatz_fuer($alt) as $a => $stt) { $q[$a] = 'Ersatz-Datenbank (' . $stt . ')'; }   // gepflegte Ersatzprodukte der Produktart
        $ce = self::claude_empfehlungen()[$alt] ?? null; if ($ce) { $q[$ce[0]] = 'Empfehlung'; }
        foreach ($marken as $a => $t) { if ($t === 'fav' && !isset($q[$a])) { $q[$a] = 'Favorit'; } }
        foreach (array_keys($namen) as $a) { if (!isset($q[$a])) { $q[$a] = 'Katalog'; } }
        $gruppe = []; foreach (self::gruppen() as $liste) { if (in_array($alt, $liste, true)) { $gruppe = array_merge($gruppe, $liste); } }
        $wn = self::woerter(trim($name . ' ' . (string) ($items[$alt]['titel'] ?? '')));
        $wk = self::woerter(self::text_vor_stelle($alt, $fund[$alt] ?? []));
        $tvs = self::text_vor_stelle($alt, $fund[$alt] ?? []); $tech = self::technik_begriffe($tvs);   // z. B. „12-Volt-10-Ah-Akku“ => 12v, 10ah
        $nom = array_values(array_filter(self::schluesselbegriffe($tvs), fn($w) => !preg_match('/^\d/', $w)));   // Nomen direkt vor dem Link (auch kurze wie „Akku“)
        $refm = self::merkmale(trim($name . ' ' . (string) ($items[$alt]['titel'] ?? '') . ' ' . self::text_vor_stelle($alt, $fund[$alt] ?? [])));   // Schlüsselmerkmale aus Name, Titel und Text vor dem Link   // Hinweise aus dem Satz vor dem Link   // nur der Produktname selbst, ohne Artikeltext: Namensähnlichkeit
        $text = $name;   // der Textzusammenhang bringt nur etwas, wenn der Name fast nichts sagt: sonst ziehen Wörter wie „Schnecken“ aus dem Artikel unpassende Produkte heran
        if (count(self::woerter($name)) < 2) { $text .= ' ' . self::stellen_kontext($alt, $fund[$alt] ?? []); }
        $a1 = self::arten($text); $w1 = self::woerter($text);
        $out = []; $aus = []; $rest = []; $lw = self::lern_daten()['w']; $lf = [];
        foreach ($q as $a => $quelle) {
            $a = (string) $a; if ($a === $alt || ($marken[$a] ?? '') === 'ers' || !isset($items[$a])) { if (($quelle === 'Empfehlung' || strpos($quelle, 'Amazon-Suche') === 0) && $a !== $alt && !isset($items[$a])) { $out[] = ['asin' => $a, 'quelle' => $quelle, 'score' => null, 'x' => [], 'ok' => false, 'passt' => 0, 'rang' => -1, 'ausgeschlossen' => false]; } continue; }
            $x = $items[$a]; $x['trotz'] = isset($trotz[$a]);
            $ok = ($x['preis'] ?? '') !== '' && !empty($x['lieferbar']) && ($x['status'] ?? '') !== 'OUT_OF_STOCK';
            $tc = ($namen[$a] ?? '') . ' ' . (string) ($x['titel'] ?? '');
            if (self::toetend($tc)) { continue; }   // tötende Produkte nie vorschlagen
            if ($refm && self::merkmal_widerspruch($refm, self::merkmale($tc))) { $aus[] = ['asin' => $a, 'quelle' => $quelle, 'titel' => (string) ($x['titel'] ?? '')]; continue; }   // z. B. Einzelnest vs. Doppelnest, Holzbeton vs. Lehm
            $ar = count(array_intersect($a1, self::arten($tc))); $tr = count(array_intersect($w1, self::woerter($tc))) + (self::aehnliche_woerter($text, $tc) ? 1 : 0);
            $ing = in_array($a, $gruppe, true);
            $tk = $wk ? count(array_intersect($wk, self::woerter($tc))) : 0;
            $passt = $ing ? 3 : ($ar >= 1 ? 2 : ($tr >= 3 ? 1 : 0));   // nur zwei gemeinsame Wörter („caracoles“, „protección“) reichen nicht
            $sc = self::score($x)[0]; $pv = self::provision_satz($x);
            $tt = $tech ? count(array_intersect($tech, self::technik_begriffe($tc))) : 0; $nb = 0; $tcl = mb_strtolower($tc);
            foreach ($nom as $w_) { if (mb_strlen($w_) >= 4 && strpos($tcl, $w_) !== false) { $nb++; } }
            if ($tt >= 1 && $nb >= 1) { $passt = max($passt, 2); } elseif ($tt >= 1 || $nb >= 1) { $passt = max($passt, 1); }
            $aehn = count(array_intersect($wn, self::woerter($tc))) + min(2, $tt + $nb); if ($tk >= 2) { $aehn++; if ($passt === 0) { $passt = 1; } } $sim = $wn ? min(1.0, count(array_intersect($wn, self::woerter($tc))) / max(1, count($wn))) : 0.0;
            if ($passt === 0 && ($quelle === 'Kunden kauften auch' || strpos($quelle, 'Amazon-Suche') === 0 || strpos($quelle, 'Ersatz-Datenbank') === 0)) { $passt = 2; }   // von Amazon als zugehörig gezeigt beziehungsweise von Hand geprüft   // von Hand gesucht und geprüft: nicht noch einmal aussortieren
            if ($passt === 0) { $aus[] = ['asin' => $a, 'quelle' => $quelle, 'titel' => (string) ($x['titel'] ?? '')]; if ($ok && $quelle === 'Katalog') { $rest[] = ['asin' => $a, 'quelle' => 'Bestes im Portfolio (Passung unklar)', 'score' => $sc, 'x' => $x, 'ok' => $ok, 'passt' => 0, 'pv' => $pv, 'rang' => $sc, 'ausgeschlossen' => false]; } continue; }
            $gw = $wn ? count(array_intersect($wn, self::woerter($tc))) : 0;   // gemeinsame Titelwörter (ohne Füllwörter): Hauptkriterium der Reihenfolge, danach Score
            $out[] = ['asin' => $a, 'quelle' => $quelle, 'score' => $sc, 'x' => $x, 'ok' => $ok, 'passt' => $passt, 'aehn' => $aehn, 'sim' => $sim, 'gw' => $gw, 'ahs' => min(6, $gw) * 5 + (int) floor(4 * $sim) + min(2, $aehn), 'f' => ($lf = self::lern_merkmale($sim, $passt, self::preiszahl((string) ($items[$alt]['preis'] ?? '')) ?: null, self::preiszahl((string) ($x['preis'] ?? '')) ?: null, (int) $sc, $pv !== null ? (float) $pv : null, $x)), 'lern' => self::lern_summe($lf, $lw), 'pv' => $pv, 'rang' => $sc + 30 * $tt + 10 * $nb + 15 * max(0, ((float) $pv) - 3) + 10 * $ar + 4 * $tr + 12 * $aehn + 40 * $sim + ($quelle === 'Katalog' ? 0 : 3) + ($quelle === 'Ersatz-Datenbank (geprüft)' ? 20 : 0), 'ausgeschlossen' => false];
        }
        // zwei Gruppen: bis zu $max aus dem eigenen Bestand (vom Algorithmus gewählt) und bis zu 2 neue Treffer der Amazon-Suche
        usort($out, fn($p, $q2) => [(int) $q2['ok'], (int) ($q2['ahs'] ?? 0), (float) ($q2['score'] ?? -1), (float) $q2['rang']] <=> [(int) $p['ok'], (int) ($p['ahs'] ?? 0), (float) ($p['score'] ?? -1), (float) $p['rang']]);   // lieferbare zuerst, dann ähnlicher Produktname (Alexander 25.10.), dann Score, bei gleichem Score nach Rang inkl. Provision
        $bl_ = []; $out = self::ohne_doppel_kandidaten($alt, $out, $items, $namen, $bl_);
        foreach ($bl_ as $c_) { $aus[] = ['asin' => $c_['asin'], 'quelle' => $c_['quelle'], 'titel' => (string) ($c_['x']['titel'] ?? ''), 'grund' => 'steht oder passt schon in der Nähe im Artikel (Doppelung)']; }
        $abl = self::lernen_abgelehnt($alt);   // schon einmal übergangene Vorschläge rutschen nach hinten, zweimal abgelehnte fliegen raus
        if ($abl) { $out = array_values(array_filter($out, fn($c) => ($abl[$c['asin']] ?? 0) < 2)); foreach ($out as &$c_) { $c_['abgel'] = (int) ($abl[$c_['asin']] ?? 0); } unset($c_); }   // nur Produkte vorschlagen, die der Austausch auch annehmen würde (keine Doppelung nebeneinander oder zu nah)
        $bestand = []; $neu = [];
        foreach ($out as $c) { if (strpos((string) $c['quelle'], 'Amazon-Suche') === 0) { $c['neu'] = true; $neu[] = $c; } else { $bestand[] = $c; } }
        $bestand = array_values(array_filter($bestand, fn($c) => (int) ($c['passt'] ?? 0) >= 2 || ((int) ($c['passt'] ?? 0) === 1 && (int) ($c['aehn'] ?? 0) >= 1)));   // Bestand nur bei echter Namens-/Typ-Übereinstimmung
        $bs = array_slice($bestand, 0, $max);
        $liste = array_merge($bs, array_slice($neu, 0, $max > 4 ? 6 : max(2, min(4, 6 - count($bs)))));
        if (false && count($liste) < 4 && $rest) {   // nichts Passendes gefunden: wenigstens die stärksten lieferbaren Produkte des Bestands zeigen
            usort($rest, fn($p, $q2) => $q2['score'] <=> $p['score']);
            $liste = array_merge($liste, array_slice($rest, 0, 4 - count($liste)));
        }
        $la_ = self::lern_aktiv();
        usort($liste, fn($p, $q2) => [(int) !empty($q2['neu']), -(int) ($q2['abgel'] ?? 0), (int) $q2['ok'], $la_ ? (int) round(10 * ($q2['lern'] ?? 0)) : 0, (int) ($q2['ahs'] ?? 0), (float) ($q2['score'] ?? -1), (float) $q2['rang']] <=> [(int) !empty($p['neu']), -(int) ($p['abgel'] ?? 0), (int) $p['ok'], $la_ ? (int) round(10 * ($p['lern'] ?? 0)) : 0, (int) ($p['ahs'] ?? 0), (float) ($p['score'] ?? -1), (float) $p['rang']]);   // Bestand und neue Treffer zusammen: oben links ähnlicher Name, dann höchster Score
        return ['liste' => $liste, 'aussortiert' => $aus];   // hat der Bestand wenig Passendes, füllen Treffer der Amazon-Suche auf (bis zu vier)
    }

    // ---------- Haufen entzerren: Produktblöcke dorthin schieben, wo der Artikel über sie schreibt ----------

    const ENTZERREN_ABSTAND = 3500;   // Zeichen Text, die mindestens zwischen zwei Produktblöcken liegen sollen

    

    

    

    

    

    

    

    /** Kleines Bild (Admin-Bereich, direkt von Amazon bzw. aus dem eigenen Bildspeicher) für Austausch-Zeilen. */
    public static function mini_bild(string $asin, array $x, int $px = 64): string {
        $u = !empty($x['bilder'][0]) ? (string) $x['bilder'][0] : '';
        if ($px !== 64) { $h_ = self::mini_bild($asin, $x); return str_replace(['width:64px;height:64px', 'width:64px; height:64px'], ['width:' . $px . 'px;height:' . $px . 'px', 'width:' . $px . 'px;height:' . $px . 'px'], $h_); }
        if ($u === '') { $u2 = wp_upload_dir(); $pfad = self::bild_pfad(self::land(''), $asin, 0); if (is_file($pfad)) { $u = rtrim((string) $u2['baseurl'], '/') . '/sab/' . basename($pfad); } }
        return $u !== '' ? '<img src="' . esc_url($u) . '" alt="" loading="lazy" style="width:64px;height:64px;object-fit:contain;background:#fff;border:1px solid #e3e6e6;border-radius:4px;flex:none">' : '<span style="width:64px;height:64px;flex:none;display:inline-flex;align-items:center;justify-content:center;background:#f6f7f7;border:1px dashed #c3c4c7;border-radius:4px;font-size:10px;color:#888;text-align:center">kein Bild</span>';
    }

    /** Reiter „Austausch“: Produkte, die getauscht werden müssen, nach Priorität, mit bis zu drei passenden Ersatzkandidaten (mit Bild), eigener ASIN und Automatik. */
    

    /** Eine Austausch-Karte zu einem Produkt (Kandidaten, eigene ASIN, Suchknöpfe); gemeinsam für den Reiter Austausch und den Umbau. */
    /** Fertiger Prompt für die Mac-/PC-Sitzung: je Produkt mit zu wenig Vorschlägen alle Angaben, Regeln und das Ausgabeformat; zum Kopieren mit einem Klick. */
    

    

    

    

    public static $tk_sammeln = false; public static $tk_warte = []; public static $tk_toet = [];

    /** Karte wurde per Knopf „Tauschen“ in der Übersicht geöffnet: alle Kandidaten zeigen, auch bei lieferbarem Produkt. */
    public static $tk_manuell = false;

    public static function austausch_karte_html(array $z, array $d, array $trotz, array $namen, string $land, array $fund, array $lq, array &$ohneVorschlag): string {
        $h = '';
        $alt = $z['alt']; $xalt = $d['items'][$alt] ?? [];
        $k = self::austausch_kandidaten($alt, (string) $z['name'], (array) $d, $trotz, $fund, 8);
        if (!self::$tk_manuell && empty($z['bl']) && $z['dr'] < 100 && $z['dr'] < 1000) {   // Produkt ist lieferbar: Ersatz nur, wenn der Score deutlich höher ist
            $salt = (int) self::score(array_merge((array) $xalt, ['trotz' => isset($trotz[$alt])]))[0];
            $k['liste'] = array_values(array_filter($k['liste'], fn($c) => $c['score'] !== null && (int) $c['score'] >= $salt + 10));
        }
        $best = $k['liste'][0] ?? null;
        if (self::$tk_sammeln) {   // Haupt-Austauschliste: nur entscheidbare Karten; Tierschädliches und Produkte ohne Kandidat kommen in eigene Abschnitte
            if ((int) $z['dr'] >= 1000) { self::$tk_toet[] = $z; return ''; }
            if (!$k['liste'] && empty($z['bl'])) {   // 0.94.1: Produkte ohne Bild bleiben oben in „Dringend tauschen“, auch ohne Kandidat (mit Suchknopf), statt unten in „Wartet auf Amazon-Suche“ zu verschwinden
                if ((int) $z['dr'] >= 100) {
                    $z['aus'] = (array) $k['aussortiert']; self::$tk_warte[] = $z;
                    $ohneVorschlag[] = [$alt, $z['name'] !== '' ? (string) $z['name'] : (string) ($xalt['titel'] ?? ''), self::text_vor_stelle((string) $alt, (array) $z['f']), (string) ($xalt['kategorie'] ?? ''), count($k['liste']), (string) ($xalt['titel'] ?? ''), (int) $z['seiten']];
                }
                return '';   // lieferbar und kein besserer Ersatz: keine Karte
            }
        }
        $voraus = false;   // nie vorwählen: getauscht wird nur, was bewusst angeklickt wurde (Alexander 25.10.)
        $wo = '<strong>' . (int) $z['n'] . '×</strong> auf <strong>' . (int) $z['seiten'] . '</strong> Seite' . ($z['seiten'] === 1 ? '' : 'n');
        if ($z['f']) {
            $an = ''; $ed = ''; $nr = 0;
            foreach ($z['f'] as $pid => $f) {
                if (++$nr > 10) { break; }
                $tt = ' title="' . esc_attr((string) ($f['titel'] ?: ('Beitrag ' . $pid)) . ' (' . (int) $f['n'] . '×)') . '"';
                $an .= ' <a href="' . esc_url(add_query_arg('sab_zeige', $alt, (string) get_permalink((int) $pid))) . '" target="_blank" rel="noopener"' . $tt . '>' . ($z['seiten'] === 1 ? esc_html((string) ($f['titel'] ?: ('Beitrag ' . $pid))) : $nr) . '</a>';
                $ed .= ' <a href="' . esc_url(admin_url('post.php?post=' . (int) $pid . '&action=edit&sab_zeige=' . $alt)) . '" target="_blank" rel="noopener"' . $tt . '>' . ($z['seiten'] === 1 ? 'Seite bearbeiten' : $nr) . '</a>';
            }
            $wo .= ' · Stelle ansehen:' . $an . ' · Bearbeiten:' . $ed . ($z['seiten'] > 10 ? ' … (' . $z['seiten'] . ' insgesamt)' : '');
            if (!self::braucht_bild((string) $alt)) { $wo .= ' · <strong>Nur Textlink, kein Bild nötig.</strong> Mit Bild: Stelle ansehen, dann „＋ Karte“ neben dem Link.'; }
        }
        $badge = !empty($z['bl']) ? ' <span style="display:inline-block;padding:1px 9px;border-radius:9px;background:#fcf0f1;color:#8a1f1f;font-weight:700;font-size:12px">ohne Bild</span>' : '';
        if ($best && self::lernen_auto($best, (int) self::score(array_merge((array) $xalt, ['trotz' => isset($trotz[$alt])]))[0], $lq)) { $badge .= ' <span style="display:inline-block;padding:1px 9px;border-radius:9px;background:#e3f4e7;color:#1a7f37;font-weight:700;font-size:12px" title="Würde bei eingeschalteter Automatik getauscht (noch nicht eingeschaltet)">Auto-Kandidat</span>'; }
        $extra = '';
        if (!isset($d['items'][$alt])) { $extra .= '<br><strong style="color:#a00">Amazon liefert für dieses Produkt weder Titel noch Bild.</strong>' . ($z['name'] !== '' ? ' Der Name stammt aus dem Artikel.' : ' Auch im Artikel ist kein Name zu finden: bitte ASIN bei Amazon suchen.'); }
        elseif ((self::produkte()[$alt] ?? '') === '' && empty($d['items'][$alt]['titel']) && $z['name'] !== '') { $extra .= '<br><small>Name aus dem Artikel.</small>'; }
        $tv = self::text_vor_stelle((string) $alt, (array) $z['f']); $sb = self::schluesselbegriffe($tv); if ($tv !== '') { $extra .= '<br><small style="color:#444"><strong>Text davor im Artikel:</strong> „' . esc_html($tv) . '“</small>'; }
        $extra .= '<br><a class="button button-small" href="' . esc_url(self::such_link(self::suchtext_aus_satz((string) $z['name'], (string) $alt, self::text_vor_stelle((string) $alt, (array) $z['f'])))) . '" target="_blank" rel="noopener">' . (self::generischer_linktext((string) $z['name']) || $z['name'] === '' ? 'Bei Amazon nach dem Satz-Begriff suchen' : 'Bei Amazon nach dem Titel suchen') . '</a> <a class="button button-small" href="' . esc_url('https://' . self::ebay_host($land) . '/sch/i.html?_nkw=' . rawurlencode(self::suchtext_aus_satz((string) $z['name'], (string) $alt, self::text_vor_stelle((string) $alt, (array) $z['f'])))) . '" target="_blank" rel="noopener">Bei eBay nach dem Titel suchen</a> <a class="button button-small" href="' . esc_url(self::such_link($alt)) . '" target="_blank" rel="noopener">ASIN bei Amazon suchen</a>';
        $h .= '<div class="sab-tk" style="border:1px solid #c3c4c7;border-radius:8px;background:#fff;padding:10px 14px;margin:0 0 12px;max-width:1100px"><div class="sab-tk-kopf" style="display:flex;gap:12px;align-items:center;margin-bottom:8px">' . self::mini_bild($alt, $xalt)
            . '<div><strong>Zu tauschen:</strong>' . $badge . ' <a href="' . esc_url('https://' . self::LAENDER[$land][0] . '/dp/' . $alt) . '" target="_blank" rel="noopener"><code>' . esc_html($alt) . '</code></a> ' . ($z['name'] !== '' ? esc_html($z['name']) : '<em>Name unbekannt</em>') . '<br><span style="color:#a00;font-size:16px;font-weight:700">' . esc_html($z['grund']) . '</span><br><small style="color:#555" title="Reihenfolge der Liste: Dringlichkeit (0 bis 100) mal Zahl der Seiten">Priorität ' . (int) $z['prio'] . ' = Dringlichkeit ' . (int) $z['dr'] . ' &times; ' . (int) $z['seiten'] . ' Seite' . ($z['seiten'] === 1 ? '' : 'n') . '</small><br>' . $wo . $extra . '</div>' . self::alt_kennzahlen($xalt, $alt, $z['seiten']) . '</div>'
            . '<!--SABOPT' . $alt . '--><div style="display:flex;flex-wrap:wrap;gap:10px">';
        foreach ($k['liste'] as $i => $c) {
            $x = $c['x']; $pv = $c['pv'] ?? null; $nm = ($namen[$c['asin']] ?? '') ?: self::kurzname_aus_titel((string) ($x['titel'] ?? ''));
            $pvStil = $pv !== null && $pv >= 5 ? 'background:#e3f4e7;color:#1a7f37' : ($pv !== null && $pv >= 4 ? 'background:#fdf0d8;color:#8a5a00' : 'background:#eef0f0;color:#333');
            $h .= '<label class="sab-tk-k' . ($i >= 4 ? ' sab-g' . intdiv($i, 4) : '') . '" style="' . ($i >= 4 ? 'display:none;' : '') . 'flex:1 1 300px;max-width:340px;border:1px solid #dcdcde;border-radius:6px;padding:8px;display:flex;gap:8px;cursor:pointer"><input type="radio" name="sab_a[' . esc_attr($alt) . ']" value="' . esc_attr($c['asin']) . '"' . ($voraus && $i === 0 ? ' checked' : '') . '>'
                . '<span style="display:flex;flex-direction:column;gap:6px;align-items:center;flex:none">' . self::mini_bild($c['asin'], $x) . '<button class="button button-primary button-small" name="sab_einzeln" value="' . esc_attr($alt) . '" onclick="this.closest(\'label\').querySelector(\'input[type=radio]\').checked=true" title="Wählt dieses Produkt und tauscht sofort (nur dieses Produkt, mit Sicherung und Rückgängig)">Jetzt tauschen</button></span><span>' . (!empty($c['neu']) ? '<span style="display:inline-block;padding:0 7px;border-radius:9px;background:#dbe9ff;color:#0b3d91;font-size:11px;font-weight:700">NEU durch Amazon-Suche</span><br>' : '<span style="display:inline-block;padding:0 7px;border-radius:9px;background:#eee;color:#444;font-size:11px">aus dem Bestand</span><br>') . '<strong>' . esc_html($nm !== '' ? $nm : '(noch keine Daten)') . '</strong><br><a href="' . esc_url('https://' . self::LAENDER[$land][0] . '/dp/' . $c['asin']) . '" target="_blank" rel="noopener"><code>' . esc_html($c['asin']) . '</code></a> <small><a href="' . esc_url('https://' . self::LAENDER[$land][0] . '/dp/' . $c['asin']) . '" target="_blank" rel="noopener">bei Amazon ansehen ↗</a></small><br>'
                . '<small>' . esc_html($c['quelle']) . ' · <strong>Score ' . ($c['score'] !== null ? (int) $c['score'] : '?') . '</strong>' . (!empty($x['bonus']) ? ' <span style="color:#6a3fb0;font-weight:700" title="Von Hand vergebener Bonus, im Score enthalten">&#9998; ' . ($x['bonus'] > 0 ? '+' : '') . (int) $x['bonus'] . ' manuell</span>' : '') . ($x && ($x['preis'] ?? '') !== '' ? ' · ' . esc_html((string) $x['preis']) : '') . ($x && isset($x['sterne']) && $x['sterne'] !== null ? ' · ' . esc_html(str_replace('.', ',', (string) $x['sterne'])) . ' ★' . (isset($x['anzahl']) && $x['anzahl'] !== null ? ' (' . number_format((int) $x['anzahl'], 0, ',', '.') . ')' : '') : '') . ' · ' . self::prime_zeichen($x && isset($x['prime']) ? $x['prime'] : null) . ($x && isset($x['liefertage']) && $x['liefertage'] !== null ? ' · ' . esc_html(str_replace('.', ',', (string) round((float) $x['liefertage'], 1))) . ' T' : '') . '</small><br>'
                . ($pv !== null ? '<span style="display:inline-block;padding:1px 8px;border-radius:10px;font-weight:700;' . $pvStil . '">' . esc_html(str_replace('.', ',', (string) $pv)) . ' % Provision</span>' : '<span style="color:#a00">Provision unbekannt</span>')
                . (!$c['ok'] ? ' <span style="color:#a00">· nicht lieferbar / keine Daten</span>' : '') . ($x ? '<br>' . self::score_grafik(self::score($x)[2]) . (($sa = (int) (self::score(array_merge($xalt, ['trotz' => isset($trotz[$alt])]))[0] ?? 0)) && $c['score'] !== null ? ' <small style="font-weight:700;color:' . ($c['score'] >= $sa ? '#1a7f37' : '#a00') . '" title="Unterschied zum alten Produkt">' . ($c['score'] - $sa >= 0 ? '+' : '') . ((int) $c['score'] - $sa) . ' gegenüber dem alten</small>' : '') : '') . self::handdaten_hinweis((string) $c['asin']) . self::kurzname_wahl_html($alt, $c, $namen, $x) . '</span></label>';
        }
        if (count($k['liste']) > 4) { $h .= '<p style="flex:1 1 100%;margin:0"><button type="button" class="button sab-weiter" data-n="1">Weitere vier Vorschläge anzeigen</button> <small class="description">(' . count($k['liste']) . ' insgesamt)</small></p>'; }
        if (count($k['liste']) < 4) { $ohneVorschlag[] = [$alt, $z['name'] !== '' ? (string) $z['name'] : (string) ($xalt['titel'] ?? ''), self::text_vor_stelle((string) $alt, (array) $z['f']), (string) ($xalt['kategorie'] ?? ''), count($k['liste']), (string) ($xalt['titel'] ?? ''), (int) $z['seiten']]; }
        $suchtitel = self::suchtext_aus_satz((string) $z['name'], (string) $alt, self::text_vor_stelle((string) $alt, (array) $z['f']));
        if (!$k['liste']) { $h .= '<p style="margin:0"><em>' . ($z['dr'] < 100 ? 'Kein besserer Ersatz im Bestand: das Produkt ist lieferbar, kein Kandidat hat einen deutlich höheren Score.' : 'Kein passender Kandidat gefunden: <strong>Amazon-Suche nötig</strong> (Titel oder Text davor als Suchwort).') . '</em> <a class="button button-small" href="' . esc_url(self::such_link($suchtitel)) . '" target="_blank" rel="noopener">Bei Amazon nach dem Titel suchen</a></p>'; }
        $h .= '</div>'; $optzeile = '<div style="display:flex;flex-wrap:wrap;gap:18px;align-items:center;margin:2px 0 12px;padding:10px 12px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px;font-size:14px"><label><input type="radio" name="sab_a[' . esc_attr($alt) . ']" value=""' . ($voraus ? '' : ' checked') . '> <strong>Nichts tauschen</strong></label><label><input type="radio" name="sab_a[' . esc_attr($alt) . ']" value="__eigen" id="sabr_' . esc_attr($alt) . '"> <strong>Eigene ASIN:</strong> <input type="text" name="sab_eigen[' . esc_attr($alt) . ']" size="40" style="font-size:14px;padding:4px 6px" placeholder="Amazon-Link oder ASIN" oninput="document.getElementById(\'sabr_' . esc_attr($alt) . '\').checked=true"></label><label><strong>Kurzname:</strong> <input type="text" name="sab_eigen_name[' . esc_attr($alt) . ']" size="22" maxlength="60" placeholder="optional, z. B. Teichfolie 4×6 m" oninput="document.getElementById(\'sabr_' . esc_attr($alt) . '\').checked=true"></label><button class="button button-primary" name="sab_einzeln" value="' . esc_attr($alt) . '" title="Tauscht nur dieses Produkt mit der angewählten Karte oder eigenen ASIN">Jetzt tauschen</button>' . (self::$tk_sammeln ? '<button class="button" name="sab_okay" value="' . esc_attr($alt) . '" title="Nimmt das Produkt aus dieser Liste, solange sich Score und Lieferbarkeit nicht stark ändern">✓ Ist okay so, kann bleiben</button>' : '') . (self::$tk_sammeln ? (isset(((array) get_option('sab_austausch_hinten', []))[$alt]) ? '<button class="button" name="sab_vorn" value="' . esc_attr($alt) . '" title="Wieder an die ursprüngliche Stelle der Liste">Wieder nach vorn</button>' : '<button class="button" name="sab_hinten" value="' . esc_attr($alt) . '" title="Stellt das Produkt ans Ende der Liste, damit es beim Durchgehen nicht stört">Ans Ende</button>') : '') . '<a class="button" href="' . esc_url(self::such_link($suchtitel)) . '" target="_blank" rel="noopener">Bei Amazon nach dem Titel suchen</a></div>'; $h = str_replace('<!--SABOPT' . $alt . '-->', $optzeile, $h); $h .= self::satz_feld_html((string) $alt, (array) $z['f'], (string) $z['name']) . '<div class="sab-ps" data-alt="' . esc_attr($alt) . '" style="margin:10px 0 0"><label><strong>Im ganzen Bestand suchen:</strong> <input type="search" class="sab-ps-in" size="34" placeholder="Name, Stichwort oder ASIN eintippen" autocomplete="off" value="' . esc_attr(implode(' ', $sb)) . '"></label> <button type="button" class="button sab-ps-go">Suchen</button>' . ($sb ? '<div style="margin:4px 0"><small>Suchbegriffe aus dem Satz: ' . implode(' ', array_map(fn($w) => '<a href="#" class="sab-ps-chip" data-q="' . esc_attr($w) . '" style="display:inline-block;padding:1px 8px;margin:0 3px 3px 0;border-radius:10px;background:#f0f6fc;border:1px solid #c5d9ed;text-decoration:none">' . esc_html($w) . '</a>', $sb)) . '</small></div>' : '') . '<div class="sab-ps-out" style="margin-top:4px;max-width:760px"></div></div><p style="margin:6px 0 0">' . ''
            . ($k['aussortiert'] ? ' <small class="description">· ' . count($k['aussortiert']) . ' Vorschläge aussortiert, weil sie nicht zum Produkt passen (z. B. „' . esc_html(mb_substr((string) $k['aussortiert'][0]['titel'], 0, 50)) . '“)</small>' : '') . '</p></div>';
        return $h;
    }

    

    /** Automatik: Produkte, die Amazon nicht kennt, bekommen eine Austausch-Regel auf den besten lieferbaren Kandidaten (nur wenn eingeschaltet). */
    public static function auto_tausch(): void {
        if (get_option('sab_auto_tausch') !== '1') { return; }
        $land = self::land(''); $d = self::uebersicht_daten($land, false); if (!empty($d['fehler']) || empty($d['items'])) { return; }
        $trotz = (array) get_option('sab_trotz', []); $schwelle = (int) get_option('sab_auto_schwelle', 55); $regeln = self::tausch_regeln(); $neu_regeln = []; $log = (array) get_option('sab_auto_log', []);
        $fund = self::fundstellen(array_keys(array_filter(self::tausch_faelle((array) $d, $trotz), fn($g) => $g === 'Amazon kennt das Produkt nicht mehr')) ?: ['XXXXXXXXXX']);
        foreach (self::tausch_faelle((array) $d, $trotz) as $alt => $grund) {
            if ($grund !== 'Amazon kennt das Produkt nicht mehr' || isset($regeln[$alt]) || empty($fund[$alt])) { continue; }
            $k = self::austausch_kandidaten($alt, self::anzeige_name($alt, (array) $d, $fund), (array) $d, $trotz, $fund);
            $b = $k['liste'][0] ?? null;
            if (!$b || !$b['ok'] || $b['score'] === null || $b['score'] < $schwelle || $b['passt'] < 1) { continue; }
            $neu_regeln[$alt] = $b['asin']; $log[] = ['ts' => time(), 'alt' => $alt, 'neu' => $b['asin'], 'score' => $b['score']];
        }
        if (!$neu_regeln) { return; }
        $zeilen = []; foreach (array_merge($regeln, $neu_regeln) as $a => $b) { $zeilen[] = $a . ' => ' . $b; }
        update_option('sab_tausch', implode("\n", $zeilen), false); update_option('sab_auto_log', array_slice($log, -50), false); delete_transient('sab_alle_asins');
        $namen = self::produkte(); $pl = [];
        foreach ($neu_regeln as $a => $b) { $pl[$a] = ['neu' => $b, 'alt_name' => self::anzeige_name($a, (array) $d, $fund), 'neu_name' => self::anzeige_name($b, (array) $d, []), 'seiten' => array_map(fn($pid, $f) => ['titel' => (string) ($f['titel'] ?? ''), 'url' => add_query_arg('sab_zeige', $b, (string) get_permalink((int) $pid)), 'edit' => admin_url('post.php?post=' . (int) $pid . '&action=edit&sab_zeige=' . $b)], array_keys((array) ($fund[$a] ?? [])), array_values((array) ($fund[$a] ?? [])))]; }
        self::alarm('auto', 'Produkte automatisch ersetzt', self::auto_mail_text($pl, (string) wp_parse_url(home_url(), PHP_URL_HOST), admin_url('admin.php?page=sab-austausch#sab-auto-log')));
    }

    /** Text der Mail „Produkte automatisch ersetzt“: je Produkt Backend-Link (Kontrolle/Rückgängig) und Frontend-Links zu den Artikeln, in denen getauscht wurde. @param array<string,array> $pl alte ASIN => [neu, alt_name, neu_name, seiten[titel,url,edit]] */
    public static function auto_mail_text(array $pl, string $host, string $backend): string {
        $t = "Seite: $host\nDas Plugin hat Produkte ersetzt, die Amazon nicht mehr kennt (Austausch-Regeln, schreibt nichts in die Artikel):\n";
        foreach ($pl as $alt => $e) {
            $t .= "\n" . ($e['alt_name'] !== '' ? $e['alt_name'] . ' ' : '') . "($alt) => " . ($e['neu_name'] !== '' ? $e['neu_name'] . ' ' : '') . '(' . $e['neu'] . ")\n";
            $t .= "  Backend (Kontrolle, Rückgängig): $backend\n";
            foreach (array_slice((array) $e['seiten'], 0, 5) as $sx) { $t .= '  Artikel „' . $sx['titel'] . '“: ' . $sx['url'] . "\n    im Backend: " . $sx['edit'] . "\n"; }
            if (count((array) $e['seiten']) > 5) { $t .= '  … und ' . (count($e['seiten']) - 5) . " weitere Artikel\n"; }
        }
        return $t . "\nRückgängig: im Backend unter Austausch > „Automatisch getauscht (zur Kontrolle)“ auf „Rückgängig“ klicken. Die Automatik schaltest du dort unter „Automatik“ aus.";
    }

    

    /** Stylesheets und Körperklassen der echten Webseite (von der Startseite gelesen, 6 Stunden gemerkt), damit Vorschauen wie bei Besuchern aussehen. */
    public static string $vorschau_url = '';   // Adresse des Artikels, dessen Vorschau gezeigt wird: Aussehen (Stile, Körperklassen) kommt von genau dieser Seite
    

    

    

    

    public static array $zeiten = [];
    

    

    

    

    

    

    

    public static bool $wie_cache_aus = false;
    

    

    

    // ---------- Widgets in der Seitenleiste umbauen (Umbau-Reiter) ----------

    const WIDGET_OPT = ['widget_block' => ['block', 'content'], 'widget_text' => ['text', 'text'], 'widget_custom_html' => ['custom_html', 'content']];
    public static $wi_vorschau = [];
    public static $wi_meldung = [];

    /** Widgets mit Amazon-/AAWP-Links. @return array<string,array> Widget-ID => Angaben */
    

    

    /** Vorbelegung für die Buch-Karte aus dem alten Widget-Inhalt (Titel, Text, zweiter Link). */
    

    /** Im Frontend (nur für Redakteure): ?sab_widget=block-16 markiert das Widget und scrollt hin; steht es nicht auf der Seite, kommt ein Hinweis. */
    public static function widget_zeige_skript(): void {
        $id = isset($_GET['sab_widget']) ? preg_replace('/[^a-z_0-9-]/', '', (string) wp_unslash($_GET['sab_widget'])) : '';
        if ($id === '' || !function_exists('current_user_can') || !current_user_can('edit_posts')) { return; }
        echo '<script>(function(){var id=' . wp_json_encode($id) . ',e=document.getElementById(id);var b=document.createElement("div");b.style.cssText="position:fixed;left:0;right:0;top:32px;z-index:99999;background:#d63638;color:#fff;padding:8px 16px;font:600 14px sans-serif;text-align:center;cursor:pointer";b.onclick=function(){b.remove()};'
           . 'if(e){e.style.cssText+=";outline:4px solid #d63638;outline-offset:4px;background:#fff3a3";e.scrollIntoView({block:"center"});b.textContent="Hier ist das Widget "+id+" (rot umrandet). Zum Schließen klicken."}else{b.textContent="Das Widget "+id+" steht auf dieser Seite nicht sichtbar. Vielleicht ist die Seitenleiste auf diesem Seitentyp aus: bitte einen anderen Beitrag öffnen."}document.body.appendChild(b)})();</script>';
    }

    

    

    

    

    

    /** Vorschau der Startseiten-Umbauten je Widget (Neuer Inhalt), wird nach „Vorschau“ gezeigt. */
    public static $wi_start = [];

    

    

    // ---------- Sichtbare Shortcode-Reste finden (z. B. image_width="300") im Widget- und Artikeltext) ----------

    public static $textreste = null;

    

    

    

    

    

    

    

    

    

    // ---------- Widgets für die Seitenleiste ----------

    const WIDGET_CSS = '.sab-wb,.sab-wt,.sab-wl{box-sizing:border-box;max-width:340px;margin:0 auto 18px;font-family:inherit}.sab-wb{position:relative;background:#fff;border:1px solid #dfe6d8;border-radius:14px;padding:22px 16px 14px;box-shadow:0 2px 10px rgba(40,70,30,.08);text-align:center}.sab-wb .sab-wtag{position:absolute;top:-8px;left:14px;background:#e8873a;color:#fff;font-size:10px;line-height:14px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;padding:1px 8px;border-radius:999px}.sab-wb .sab-wcover{margin:6px auto 12px}.sab-wb .sab-wcover img{display:block;margin:0 auto;max-height:210px;width:auto;max-width:70%;height:auto;border-radius:4px 10px 10px 4px;box-shadow:-4px 4px 0 #cfd9c7,0 6px 14px rgba(0,0,0,.2)}.sab-wb h4{margin:0 0 6px;font-size:17px;line-height:1.25}.sab-wb p{margin:0 0 12px;font-size:14px;line-height:1.45;color:#44543f}.sab-wb a.sab-wbtn{display:block;background:#2f7a3d;border:1px solid #2f7a3d;color:#fff!important;text-decoration:none!important;font-weight:600;line-height:1.3;padding:9px 12px;border-radius:9px;font-size:14px}.sab-wb a.sab-wbtn:hover{background:#256331;border-color:#256331}.sab-wb a.sab-wbtn:after{content:"";position:absolute;inset:0;border-radius:14px}.sab-wb a.sab-walt{position:relative;z-index:2;display:inline-block;margin-top:9px;font-size:13px;color:#2f7a3d}.sab-wb .sab-wnote{font-size:11px;color:#7b8a76;margin-top:8px}.sab-wt{background:linear-gradient(160deg,#fff7e8,#ffeccb);border-radius:14px;padding:16px;border:1px solid #f1d9a8}.sab-wt b{display:block;font-size:17px;margin-bottom:6px}.sab-wt p{margin:0 0 10px;font-size:14px;line-height:1.45}.sab-wt a{display:inline-block;background:#e8873a;color:#fff!important;text-decoration:none!important;font-weight:700;padding:9px 14px;border-radius:9px;font-size:14px}.sab-wl{background:#fff;border-radius:14px;padding:14px 16px;border:1px solid #dfe6d8}.sab-wl h4{margin:0 0 10px;font-size:16px}.sab-wl ol{margin:0;padding:0;list-style:none;counter-reset:n}.sab-wl li{counter-increment:n;display:flex;gap:10px;align-items:center;padding:8px 0;border-top:1px solid #edf1e9;font-size:14px}.sab-wl li:first-child{border-top:0}.sab-wl li:before{content:counter(n);flex:none;width:24px;height:24px;border-radius:50%;background:#2f7a3d;color:#fff;font-weight:700;display:flex;align-items:center;justify-content:center;font-size:13px}.sab-wl li a{color:inherit;text-decoration:none}.sab-tw,.sab-tier,.sab-perch{display:none}@media (hover:hover) and (pointer:fine) and (min-width:1024px) and (prefers-reduced-motion:no-preference){.sab-wb .sab-wcover{position:relative;overflow:hidden;padding:0 14px 20px;margin:6px -14px -8px}.sab-wb .sab-wcover img{transform-origin:bottom left;animation:sabwip 20s ease-in-out infinite}.sab-wb .sab-wcover::after{content:"";position:absolute;top:0;left:-60%;width:30%;height:100%;pointer-events:none;background:linear-gradient(100deg,transparent,rgba(255,255,255,.55),transparent);transform:skewX(-15deg);animation:sabgl 20s ease-in-out infinite}@keyframes sabwip{0%,38%,46%,100%{transform:none}41%{transform:rotate(-4deg) translateY(-3px)}44%{transform:rotate(1.5deg)}}@keyframes sabgl{0%,80%{left:-60%}92%,100%{left:130%}}.sab-tw{display:block!important;position:relative;left:50%;width:0;height:0;pointer-events:none}.sab-tier{display:block;position:absolute;left:0;top:0;width:34px;height:23px;pointer-events:none;opacity:0;z-index:2}.sab-tier svg{display:block;width:100%;height:100%;overflow:visible}.sab-tier .fw{transform-box:fill-box;transform-origin:50% 50%;animation:sabfl .12s ease-in-out infinite alternate}@keyframes sabfl{to{transform:scaleY(.3)}}.sab-tier .fd{transform-box:fill-box;transform-origin:50% 50%}@supports (offset-path:path("M0 0")){.sab-perch{display:block;position:absolute;z-index:1;pointer-events:none;opacity:0;transform-origin:50% 100%;height:30px;top:-26px;width:36px}.sab-perch svg{display:block;width:100%;height:100%;overflow:visible}.sab-pa{left:77px}.sab-pb{left:-113px}.sab-p3{width:44px;top:-27px}.sab-p3.sab-pa{left:73px}.sab-p3.sab-pb{left:-117px}.sab-t1,.sab-p1{animation-duration:90s}.sab-t2,.sab-p2{animation-duration:110s}.sab-t3,.sab-p3{animation-duration:76s}.sab-tier{offset-path:path("M-150 -70C-100 -150 -50 10 0 -80C50 -170 90 -160 150 -70C210 20 250 -20 340 -100");offset-rotate:auto;animation-name:sabfly;animation-iteration-count:infinite;animation-timing-function:ease-in-out}.sab-tier .fd{animation:sabfd 90s infinite}.sab-t2 .fd{animation-duration:110s}.sab-t3 .fd{animation-duration:76s}.sab-pa{animation-name:sabpa;animation-iteration-count:infinite}.sab-pb{animation-name:sabpb;animation-iteration-count:infinite}.sab-wb:hover .sab-tier{offset-path:path("M-150 -70C-100 -150 -50 10 0 -80C50 -170 90 -160 150 -70C210 20 250 -20 340 -100");animation:sabhov 2.6s ease-in-out 1}@keyframes sabfly{0%,19.9%{opacity:0;offset-path:path("M-150 -150C-110 -200 -70 -90 -30 -140C10 -190 40 -200 60 -110C72 -75 58 -16 95 -15C125 -14 150 -110 210 -85C270 -60 280 -150 340 -120");offset-distance:0%}20%{opacity:1;offset-path:path("M-150 -150C-110 -200 -70 -90 -30 -140C10 -190 40 -200 60 -110C72 -75 58 -16 95 -15C125 -14 150 -110 210 -85C270 -60 280 -150 340 -120");offset-distance:0%}28%,35%{opacity:1;offset-path:path("M-150 -150C-110 -200 -70 -90 -30 -140C10 -190 40 -200 60 -110C72 -75 58 -16 95 -15C125 -14 150 -110 210 -85C270 -60 280 -150 340 -120");offset-distance:57.7%}41%{opacity:1;offset-path:path("M-150 -150C-110 -200 -70 -90 -30 -140C10 -190 40 -200 60 -110C72 -75 58 -16 95 -15C125 -14 150 -110 210 -85C270 -60 280 -150 340 -120");offset-distance:100%}41.3%{opacity:0;offset-path:path("M-150 -150C-110 -200 -70 -90 -30 -140C10 -190 40 -200 60 -110C72 -75 58 -16 95 -15C125 -14 150 -110 210 -85C270 -60 280 -150 340 -120");offset-distance:100%}41.4%,69.9%{opacity:0;offset-path:path("M150 -150C110 -200 70 -90 30 -140C-10 -190 -40 -200 -60 -110C-72 -75 -58 -16 -95 -15C-125 -14 -150 -110 -210 -85C-270 -60 -280 -150 -340 -120");offset-distance:0%}70%{opacity:1;offset-path:path("M150 -150C110 -200 70 -90 30 -140C-10 -190 -40 -200 -60 -110C-72 -75 -58 -16 -95 -15C-125 -14 -150 -110 -210 -85C-270 -60 -280 -150 -340 -120");offset-distance:0%}78%,85%{opacity:1;offset-path:path("M150 -150C110 -200 70 -90 30 -140C-10 -190 -40 -200 -60 -110C-72 -75 -58 -16 -95 -15C-125 -14 -150 -110 -210 -85C-270 -60 -280 -150 -340 -120");offset-distance:57.7%}91%{opacity:1;offset-path:path("M150 -150C110 -200 70 -90 30 -140C-10 -190 -40 -200 -60 -110C-72 -75 -58 -16 -95 -15C-125 -14 -150 -110 -210 -85C-270 -60 -280 -150 -340 -120");offset-distance:100%}91.3%,100%{opacity:0;offset-path:path("M150 -150C110 -200 70 -90 30 -140C-10 -190 -40 -200 -60 -110C-72 -75 -58 -16 -95 -15C-125 -14 -150 -110 -210 -85C-270 -60 -280 -150 -340 -120");offset-distance:100%}}@keyframes sabfd{0%,27.5%{transform:none}28.5%,34.5%{transform:scaleY(.5)}35.5%,77.5%{transform:none}78.5%,84.5%{transform:scaleY(.5)}85.5%,100%{transform:none}}@keyframes sabpa{0%,14%{opacity:0;transform:scale(0)}18%,42%{opacity:1;transform:scale(1)}46%,100%{opacity:0;transform:scale(0)}}@keyframes sabpb{0%,64%{opacity:0;transform:scale(0)}68%,92%{opacity:1;transform:scale(1)}96%,100%{opacity:0;transform:scale(0)}}@keyframes sabhov{0%{opacity:0;offset-distance:0%}8%{opacity:1}92%{opacity:1}100%{opacity:0;offset-distance:100%}}}}.sab-bw-A .sab-wcover img,.sab-bw-A .sab-wcover::after,.sab-bw-C .sab-wcover img,.sab-bw-C .sab-wcover::after{animation:none!important}';
    public static $widget_css = false;
    public static $widget_benutzt = false;

    /** Sicherheitsnetz: Das Widget-CSS steht auch im Seitenfuß, falls das erste Widget ohne CSS ausgegeben oder sein Ergebnis verworfen wurde (Besucher sahen sonst Karten ohne Gestaltung). */
    public static function widget_css_fuss(): void {
        if (!self::$widget_benutzt) { return; }
        $f = (string) get_option('sab_widget_knopffarbe', '');   // z. B. #3a6ea5: eigene Knopffarbe
        $ex = preg_match('/^#[0-9a-fA-F]{6}$/', $f) ? '.sab-wb a.sab-wbtn{background:' . $f . ';border-color:' . $f . '}.sab-wb a.sab-wbtn:hover{filter:brightness(.88)}' : '';
        echo '<style id="sab-widget-fuss">' . self::WIDGET_CSS . $ex . '</style>';
    }

    /** Kleines Tierchen (Biene, Schmetterling, Libelle), das ab und zu am Desktop durchs Widget fliegt; reines CSS, je Buch fest (nach ASIN), also cache-sicher. */
    public static function widget_tier(string $asin): string {
        if (self::$bw_var !== '') { if (self::$bw_var !== 'C') { return ''; } } elseif (get_option('sab_widget_tiere') !== '1') { return ''; }   // Tierchen nur auf Wunsch: Hotfix 0.92.12, auf manchen Seiten griff das CSS nicht und die Tiere standen riesig da
        $t = [1 => '<svg viewBox="0 0 48 32"><g class="fd"><g class="fw"><path d="M25 12C24 6 27 1.5 32 1.5 35 3 33 9 29 12.5Z" fill="#e3f0f8" fill-opacity=".65" stroke="#8aa9bd" stroke-width=".4"/><path d="M27 12C27 8 29 4 31 2.5" fill="none" stroke="#8aa9bd" stroke-width=".3"/><path d="M22 12.5C19 8 20 4 23 4 26 5 25 9 23.5 12.5Z" fill="#e3f0f8" fill-opacity=".6" stroke="#8aa9bd" stroke-width=".4"/><g transform="matrix(1 0 0 -1 0 32)"><path d="M25 12C24 6 27 1.5 32 1.5 35 3 33 9 29 12.5Z" fill="#e3f0f8" fill-opacity=".65" stroke="#8aa9bd" stroke-width=".4"/><path d="M27 12C27 8 29 4 31 2.5" fill="none" stroke="#8aa9bd" stroke-width=".3"/><path d="M22 12.5C19 8 20 4 23 4 26 5 25 9 23.5 12.5Z" fill="#e3f0f8" fill-opacity=".6" stroke="#8aa9bd" stroke-width=".4"/></g></g></g><g stroke="#2b2118" stroke-width=".6" fill="none"><path d="M28 11L26 7.5M31 11.5L33 8.5M25.5 12L22.5 9.5"/><g transform="matrix(1 0 0 -1 0 32)"><path d="M28 11L26 7.5M31 11.5L33 8.5M25.5 12L22.5 9.5"/></g></g><ellipse cx="15" cy="16" rx="11.5" ry="6.2" fill="#c8902a"/><path d="M10.5 10.3v11.4M15 9.8v12.4M19.5 10.3v11.4" stroke="#3a2a1a" stroke-width="2.3"/><path d="M4 16H1.5" stroke="#2b2118" stroke-width="1"/><ellipse cx="14" cy="13" rx="8" ry="1.6" fill="#fff" fill-opacity=".25"/><circle cx="28.5" cy="16" r="5.2" fill="#8a6a30" stroke="#d9b45a" stroke-width="1"/><ellipse cx="36.5" cy="16" rx="3.6" ry="4" fill="#2b2118"/><ellipse cx="37" cy="13.8" rx="1.6" ry="2" fill="#4a3a30"/><ellipse cx="37" cy="18.2" rx="1.6" ry="2" fill="#4a3a30"/><circle cx="37.4" cy="13.2" r=".5" fill="#fff"/><circle cx="37.4" cy="18.8" r=".5" fill="#fff"/><path d="M39 14.3Q42 11 45 12M39 17.7Q42 21 45 20" stroke="#2b2118" fill="none" stroke-width=".7"/></svg>', 2 => '<svg viewBox="0 0 48 32"><g class="fd"><g class="fw"><path d="M34 15.5C35 8 31 2 25 1.5 20 1.5 18 6 21 10.5 24 14 30 15.5 34 15.5Z" fill="#b53a1c" stroke="#2a1d17" stroke-width="1.3"/><path d="M27 16C22 12.5 14 8 10 11 8 13.5 13 16 18 16.5Z" fill="#9c2f19" stroke="#2a1d17" stroke-width="1.3"/><path d="M33 15L25 3M33 15L21.5 6M32 15.3L20.5 9M27 15.8L13 10.5M26 16L11 13" stroke="#2a1d17" stroke-width=".6" fill="none"/><circle cx="24.5" cy="5.6" r="2.6" fill="#f2d24a"/><circle cx="24.5" cy="5.6" r="1.9" fill="#2a1d17"/><circle cx="24.5" cy="5.6" r="1.1" fill="#3d6fc4"/><circle cx="15" cy="12.4" r="1.4" fill="#3d6fc4" stroke="#2a1d17" stroke-width=".5"/><g transform="matrix(1 0 0 -1 0 32)"><path d="M34 15.5C35 8 31 2 25 1.5 20 1.5 18 6 21 10.5 24 14 30 15.5 34 15.5Z" fill="#b53a1c" stroke="#2a1d17" stroke-width="1.3"/><path d="M27 16C22 12.5 14 8 10 11 8 13.5 13 16 18 16.5Z" fill="#9c2f19" stroke="#2a1d17" stroke-width="1.3"/><path d="M33 15L25 3M33 15L21.5 6M32 15.3L20.5 9M27 15.8L13 10.5M26 16L11 13" stroke="#2a1d17" stroke-width=".6" fill="none"/><circle cx="24.5" cy="5.6" r="2.6" fill="#f2d24a"/><circle cx="24.5" cy="5.6" r="1.9" fill="#2a1d17"/><circle cx="24.5" cy="5.6" r="1.1" fill="#3d6fc4"/><circle cx="15" cy="12.4" r="1.4" fill="#3d6fc4" stroke="#2a1d17" stroke-width=".5"/></g></g></g><path d="M13 16H37" stroke="#2a1d17" stroke-width="2.6" stroke-linecap="round"/><path d="M16 15.2v1.6M19 15.2v1.6M22 15.2v1.6M25 15.2v1.6" stroke="#8a7a70" stroke-width=".6"/><circle cx="38.5" cy="16" r="2.2" fill="#2a1d17"/><circle cx="39.2" cy="15.3" r=".5" fill="#8a7a70"/><path d="M39.5 14.8Q43 10 46 11M39.5 17.2Q43 22 46 21" stroke="#2a1d17" fill="none" stroke-width=".6"/><circle cx="46.2" cy="11" r=".9" fill="#2a1d17"/><circle cx="46.2" cy="21" r=".9" fill="#2a1d17"/></svg>', 3 => '<svg viewBox="0 0 48 32"><g class="fd"><g class="fw"><path d="M31 15C29 9 30 4 33.5 1.2 37 3 37.5 9 35.5 14.5Z" fill="#dcecf4" fill-opacity=".5" stroke="#6f93a8" stroke-width=".5"/><path d="M33 14L33.5 2.5M32 12L35 4M34 13.5L36.2 6" stroke="#6f93a8" stroke-width=".3" fill="none"/><rect x="33" y="1.6" width="1.3" height="2" fill="#3a2a20"/><path d="M28.5 15.2C23 11.5 21.5 6 25 2.8 29.5 4 32 9.5 31 14.5Z" fill="#dcecf4" fill-opacity=".5" stroke="#6f93a8" stroke-width=".5"/><path d="M29.5 14.5L25.3 3.5M28.5 13L28.5 4.8M30 14L24 7" stroke="#6f93a8" stroke-width=".3" fill="none"/><rect x="24.8" y="3" width="1.3" height="2" fill="#3a2a20"/><g transform="matrix(1 0 0 -1 0 32)"><path d="M31 15C29 9 30 4 33.5 1.2 37 3 37.5 9 35.5 14.5Z" fill="#dcecf4" fill-opacity=".5" stroke="#6f93a8" stroke-width=".5"/><path d="M33 14L33.5 2.5M32 12L35 4M34 13.5L36.2 6" stroke="#6f93a8" stroke-width=".3" fill="none"/><rect x="33" y="1.6" width="1.3" height="2" fill="#3a2a20"/><path d="M28.5 15.2C23 11.5 21.5 6 25 2.8 29.5 4 32 9.5 31 14.5Z" fill="#dcecf4" fill-opacity=".5" stroke="#6f93a8" stroke-width=".5"/><path d="M29.5 14.5L25.3 3.5M28.5 13L28.5 4.8M30 14L24 7" stroke="#6f93a8" stroke-width=".3" fill="none"/><rect x="24.8" y="3" width="1.3" height="2" fill="#3a2a20"/></g></g></g><path d="M31 14.7L4.5 15.5 2 16 4.5 16.5 31 17.3Z" fill="#46a6e0"/><path d="M9 14.8v2.4M13 14.8v2.4M17 14.7v2.6M21 14.7v2.6M25 14.6v2.8M3 15.4v1.2" stroke="#14232e" stroke-width="1.1"/><ellipse cx="33.5" cy="16" rx="4.6" ry="3.2" fill="#2f86c6"/><path d="M30 13.8L37 14.3M30 18.2L37 17.7" stroke="#14232e" stroke-width=".9"/><path d="M31 13.5L35 18.5M33.5 13L37 17.5" stroke="#1d4a36" stroke-width=".6"/><path d="M32 13L30 10.5M34 13L35.5 10.8M32 19L30 21.5M34 19L35.5 21.2" stroke="#1d2a30" stroke-width=".5"/><rect x="38" y="13" width="3.4" height="6" rx="1.4" fill="#14232e"/><ellipse cx="40.2" cy="12.6" rx="2.3" ry="2.4" fill="#4fb0d8"/><ellipse cx="40.2" cy="19.4" rx="2.3" ry="2.4" fill="#4fb0d8"/><circle cx="40.8" cy="12" r=".6" fill="#fff"/><circle cx="40.8" cy="18.8" r=".6" fill="#fff"/></svg>'];
        $n = (crc32($asin) % 3) + 1;
        $p = [1 => ['<svg viewBox="0 0 36 30"><path d="M18 14V30" stroke="#4b8a3a" stroke-width="1.6"/><ellipse cx="22" cy="24" rx="4" ry="1.8" fill="#5fa04a" transform="rotate(-25 22 24)"/><g fill="#fff" stroke="#d6d6d6" stroke-width=".4"><ellipse cx="18" cy="5" rx="2" ry="4.5"/><ellipse cx="18" cy="5" rx="2" ry="4.5" transform="rotate(45 18 10)"/><ellipse cx="18" cy="5" rx="2" ry="4.5" transform="rotate(90 18 10)"/><ellipse cx="18" cy="5" rx="2" ry="4.5" transform="rotate(135 18 10)"/><ellipse cx="18" cy="5" rx="2" ry="4.5" transform="rotate(180 18 10)"/><ellipse cx="18" cy="5" rx="2" ry="4.5" transform="rotate(225 18 10)"/><ellipse cx="18" cy="5" rx="2" ry="4.5" transform="rotate(270 18 10)"/><ellipse cx="18" cy="5" rx="2" ry="4.5" transform="rotate(315 18 10)"/></g><circle cx="18" cy="10" r="3" fill="#f5c400"/></svg>', '<svg viewBox="0 0 36 30"><path d="M18 15V30" stroke="#4b8a3a" stroke-width="1.6"/><g fill="#d8322b"><circle cx="13" cy="8" r="5.2"/><circle cx="23" cy="8" r="5.2"/><circle cx="14" cy="13" r="4.6"/><circle cx="22" cy="13" r="4.6"/></g><circle cx="18" cy="10.5" r="2.2" fill="#2b2118"/></svg>'], 2 => ['<svg viewBox="0 0 36 30"><path d="M18 14V30" stroke="#4b8a3a" stroke-width="1.6"/><g fill="#e56aa0" stroke="#c24a82" stroke-width=".3"><ellipse cx="18" cy="4.5" rx="1.8" ry="5"/><ellipse cx="18" cy="4.5" rx="1.8" ry="5" transform="rotate(36 18 10)"/><ellipse cx="18" cy="4.5" rx="1.8" ry="5" transform="rotate(72 18 10)"/><ellipse cx="18" cy="4.5" rx="1.8" ry="5" transform="rotate(108 18 10)"/><ellipse cx="18" cy="4.5" rx="1.8" ry="5" transform="rotate(144 18 10)"/><ellipse cx="18" cy="4.5" rx="1.8" ry="5" transform="rotate(180 18 10)"/><ellipse cx="18" cy="4.5" rx="1.8" ry="5" transform="rotate(216 18 10)"/><ellipse cx="18" cy="4.5" rx="1.8" ry="5" transform="rotate(252 18 10)"/><ellipse cx="18" cy="4.5" rx="1.8" ry="5" transform="rotate(288 18 10)"/><ellipse cx="18" cy="4.5" rx="1.8" ry="5" transform="rotate(324 18 10)"/></g><circle cx="18" cy="10" r="2.6" fill="#f5c400"/></svg>', '<svg viewBox="0 0 36 30"><path d="M18 14V30" stroke="#4b8a3a" stroke-width="1.6"/><g fill="#9b6fc4"><circle cx="18" cy="4" r="2.6"/><circle cx="14" cy="7" r="2.6"/><circle cx="22" cy="7" r="2.6"/><circle cx="18" cy="9" r="2.8"/><circle cx="12" cy="11" r="2.4"/><circle cx="24" cy="11" r="2.4"/><circle cx="18" cy="14" r="2.4"/></g></svg>'], 3 => ['<svg viewBox="0 0 44 30"><ellipse cx="22" cy="24" rx="20" ry="5.5" fill="#6bb6d6" fill-opacity=".85"/><path d="M22 17 29 13A9 3.4 0 1 1 22 17Z" fill="#4f9a4a"/><ellipse cx="22" cy="17" rx="9" ry="3.4" fill="#4f9a4a"/><g fill="#f4a6c4" stroke="#d676a0" stroke-width=".3"><ellipse cx="22" cy="12" rx="2" ry="4.5"/><ellipse cx="22" cy="12" rx="2" ry="4.5" transform="rotate(40 22 15)"/><ellipse cx="22" cy="12" rx="2" ry="4.5" transform="rotate(-40 22 15)"/></g></svg>', '<svg viewBox="0 0 44 30"><ellipse cx="22" cy="24" rx="20" ry="5.5" fill="#6bb6d6" fill-opacity=".85"/><path d="M13 21C14 14 30 13 31 21Z" fill="#8d9096"/><path d="M16 18C19 15 25 15 28 17" stroke="#b9bcc2" stroke-width="1" fill="none"/></svg>']][$n];
        return '<span class="sab-tw" style="display:none" aria-hidden="true"><i class="sab-tier sab-t' . $n . '" aria-hidden="true">' . $t[$n] . '</i><i class="sab-perch sab-pa sab-p' . $n . '" aria-hidden="true">' . $p[0] . '</i><i class="sab-perch sab-pb sab-p' . $n . '" aria-hidden="true">' . $p[1] . '</i></span>';
    }

    /**
     * [amz_widget typ="buch" asin="…" marke="Buchtipp" titel="…" text="…" knopf="…" alt_text="oder bei Thalia ansehen" alt_url="https://…" hinweis="Werbung · Partnerlink"]
     * [amz_widget typ="tipp" titel="…" text="…" knopf="Zu den Tipps" url="https://…"]
     * [amz_widget typ="liste" titel="Beliebt diese Woche"]Text|https://…  (eine Zeile je Eintrag, Link ist optional)[/amz_widget]
     * Buch-Karte: Bild und Knopf sind EIN Affiliate-Link (das Bild ist kein eigener Link, der Knopf deckt die ganze Karte ab).
     */
    /** Wird gerade eine Seitenleiste ausgegeben? Und steht die Rotation auf dieser Seite schon? */
    public static bool $in_leiste = false;
    public static bool $rot_fertig = false;
    // ---------- Zahlen je Seitenleisten-Widget ----------
    // Gespeichert in der Tabelle der Rotation: ort „w“ = Sichtung, „k“ = Klick. Die Rotation selbst rechnet nur mit s, a und e.

    public static $wg_asin = '';

    public static function wg_zaehlen(string $asin, bool $klick): void {
        global $wpdb;
        $a = self::asin($asin); if (strlen($a) !== 10) { return; }
        if (!in_array($a, self::wg_asins(), true)) { return; }   // nur ASINs aus den Widgets; bewusst ohne alle_asins(), das alle Artikel durchsuchen kann
        self::rn_db();
        $wpdb->query($wpdb->prepare("INSERT INTO " . self::rn_tabelle() . " (asin, ort, tag, n) VALUES (%s, %s, %s, 1) ON DUPLICATE KEY UPDATE n = n + 1", $a, $klick ? 'k' : 'w', gmdate('Y-m-d')));
    }

    /** ASINs aus den Text-, HTML- und Block-Widgets (Optionen, die WordPress ohnehin lädt). */
    public static function wg_asins(): array {
        $c = '';
        foreach (['widget_block', 'widget_text', 'widget_custom_html'] as $o) {
            foreach ((array) get_option($o, []) as $w) { if (is_array($w)) { $c .= ' ' . (string) ($w['content'] ?? '') . ' ' . (string) ($w['text'] ?? ''); } }
        }
        if (!preg_match_all('/\[amz_widget\b[^\]]*?\basin=["\']?([A-Za-z0-9]{10})/', $c, $m)) { return []; }
        return array_map([__CLASS__, 'asin'], $m[1]);
    }

    /** Eine Abfrage je Aufruf des Widget-Bildschirms. @return array<string,string> ASIN => fertige Zeile */
    public static function wg_zeilen(): array {
        static $z = null; if ($z !== null) { return $z; }
        global $wpdb; $z = []; $w = [];
        if (!isset($wpdb) || !current_user_can('edit_theme_options')) { return $z; }
        self::rn_db();
        foreach ((array) $wpdb->get_results("SELECT asin, ort, SUM(n) n, MIN(tag) t FROM " . self::rn_tabelle() . " WHERE ort IN ('w','k') GROUP BY asin, ort", ARRAY_A) as $r) {
            $a = (string) $r['asin']; $w[$a][(string) $r['ort']] = (int) $r['n'];
            $w[$a]['t'] = isset($w[$a]['t']) ? min($w[$a]['t'], (string) $r['t']) : (string) $r['t'];
        }
        foreach ($w as $a => $x) { $z[$a] = self::wg_text((int) ($x['w'] ?? 0), (int) ($x['k'] ?? 0), (string) $x['t']); }
        return $z;
    }

    /** Angemeldet im Frontend: dieselbe Zeile direkt unter der Karte. Besucher bekommen nichts und lösen keine Abfrage aus. */
    public static function wg_admin_zeile(string $asin): string {
        if (strlen($asin) !== 10 || !function_exists('is_user_logged_in') || !is_user_logged_in() || !current_user_can('edit_theme_options')) { return ''; }
        $z = self::wg_zeilen();
        return '<div class="sab-wg-zahlen" style="' . esc_attr('box-sizing:border-box;max-width:340px;margin:-12px auto 18px;text-align:left;' . str_replace(['margin:6px 0 2px;', 'font:13px/1.5'], ['', 'font:12px/1.5'], self::WG_STIL)) . '">' . esc_html($z[$asin] ?? self::WG_LEER) . '</div>';
    }

    public static function wg_text(int $sicht, int $klicks, string $seit): string {
        $zahl = fn(int $n): string => number_format($n, 0, ',', '.');
        return 'Sichtungen: ' . $zahl($sicht) . ' · Klicks: ' . $zahl($klicks) . ' · Klickrate: ' . ($sicht > 0 ? number_format(100 * $klicks / $sicht, 2, ',', '.') . "\u{00A0}%" : '–') . ' · seit ' . date('d.m.Y', (int) strtotime($seit . ' 00:00:00 UTC'));
    }

    const WG_LEER = 'Sichtungen: 0 · Klicks: 0 · noch nichts gezählt';
    const WG_STIL = 'margin:6px 0 2px;padding:5px 9px;border-left:3px solid #2271b1;background:#f0f6fc;color:#1d2327;font:13px/1.5 -apple-system,BlinkMacSystemFont,sans-serif';

    /** Klassischer Widget-Bildschirm und Text-/HTML-Widgets im Block-Bildschirm: Zeile unter den Feldern. */
    public static function wg_im_formular($widget, $ret, $instance): void {
        $c = (string) ($instance['text'] ?? '') . ' ' . (string) ($instance['content'] ?? '');
        if (!preg_match_all('/\[amz_widget\b[^\]]*?\basin=["\']?([A-Za-z0-9]{10})/', $c, $m)) { return; }
        $z = self::wg_zeilen();
        foreach (array_unique($m[1]) as $a) { $a = strtoupper($a); echo '<p style="' . esc_attr(self::WG_STIL) . '">' . esc_html($z[$a] ?? self::WG_LEER) . '</p>'; }
    }

    

    public static function leiste_an(): void { self::$in_leiste = true; }
    public static function leiste_aus(): void { self::$in_leiste = false; }

       // ab 0.96.0 nie mehr: das Bücher-Widget bleibt, die Rotation ist ein eigener Baustein
    

    /** Reiter „Rotation“: feste Plätze, automatische Top-Produkte, Sperrliste. */
    /** Partnerlinks (Nicht-Amazon, nicht eBay) in einem Text: Liste aus Host und Adresse. Eigene Domain und Plugin-Links zählen nicht. */
    public static function partner_links(string $c): array {
        $out = []; $eigen = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
        if (!preg_match_all('#<a\b([^>]*)\bhref=(["\'])(.*?)\2([^>]*)>#is', $c, $m, PREG_SET_ORDER)) { return $out; }
        foreach ($m as $x) {
            $u = html_entity_decode($x[3]); $h = strtolower((string) wp_parse_url($u, PHP_URL_HOST));
            if ($h === '' || $h === $eigen || preg_match('#amazon\.|amzn\.|ebay\.|(?:^|\.)a\.co$#i', $h)) { continue; }
            if (preg_match('#(?:' . self::PARTNER_NETZE . ')#i', $h) || preg_match('#\brel=["\'][^"\']*sponsored#i', $x[1] . ' ' . $x[4])) { $out[] = ['host' => $h, 'url' => $u]; }
        }
        return $out;
    }

    /** Anzahl eBay-Stellen in einem Text: [amz_ebay], Karten mit eBay-Link (ebay= oder campid=) und feste eBay-Links. */
    public static function ebay_stellen(string $c): int {
        $n = (int) preg_match_all('#\[amz_ebay\b#i', $c);
        $n += (int) preg_match_all('#\[amz_karte\b[^\]]*\b(?:ebay|campid)=#i', $c);
        $n += (int) preg_match_all('#<a\b[^>]*href=(["\'])[^"\']*//[^/"\']*ebay\.[^"\']*\1#i', $c);
        return $n;
    }

    

    

    

    // ---------- Produkt-Rotation (neu ab 0.96.0) ----------
    // Im HTML der Seite steht nur ein leerer Platzhalter, KEIN Produkt und KEIN Link: Suchmaschinen und Roboter sehen nichts.
    // Echte Besucher holen das Produkt, sobald der Platz im Bild erscheint (REST sab/v1/rn). Dort wird auch die Sichtung gezählt.

    public static int $rn_n = 0;
    public static bool $rn_skript = false;
    public static array $rn_ende_post = [];

    /** Einstellungen der Rotation (Reiter „Rotation“). */
    public static function rn_set(): array {
        $s = (array) get_option('sab_rn_set', []);
        return [
            'gruppe' => max(3, min(12, (int) ($s['gruppe'] ?? 8))),
            'min'    => max(100, min(5000, (int) ($s['min'] ?? 500))),
            's' => 1,
            'a' => max(1, min(20, (int) ($s['w_a'] ?? 5))),
            'e' => max(1, min(20, (int) ($s['w_e'] ?? 5))),
            'ende'  => (string) ($s['ende'] ?? '0') === '1',
            'tag'   => trim((string) ($s['tag'] ?? '')),
            'ueber' => trim((string) ($s['ueber'] ?? '')),
            'text'  => trim((string) ($s['text'] ?? '')),
        ];
    }

    /** Pool (bis 20 Produkte) in Reihenfolge. Beim ersten Start werden die festen Plätze der alten Rotation übernommen. @return array<int,array{asin:string,status:string,marke:string,titel:string,text:string,knopf:string}> */
    public static function rn_pool(): array {
        $p = get_option('sab_rn_pool', null);
        if (!is_array($p)) {
            $p = [];
            $alt = (array) get_option('sab_rot_fest', []); usort($alt, fn($x, $y) => (int) ($x['pos'] ?? 0) <=> (int) ($y['pos'] ?? 0));
            foreach ($alt as $f) { $p[] = ['asin' => (string) ($f['asin'] ?? ''), 'status' => 'dabei', 'marke' => (string) ($f['marke'] ?? ''), 'titel' => (string) ($f['titel'] ?? ''), 'text' => (string) ($f['text'] ?? ''), 'knopf' => (string) ($f['knopf'] ?? '')]; }
        }
        $sperre = array_map('strtoupper', array_map('strval', (array) get_option('sab_rot_sperre', []))); $out = []; $da = [];
        foreach ($p as $x) {
            $a = self::asin((string) ($x['asin'] ?? ''));
            if (strlen($a) !== 10 || isset($da[$a]) || in_array($a, $sperre, true)) { continue; }
            $da[$a] = 1;
            $out[] = ['asin' => $a, 'status' => ($x['status'] ?? '') === 'raus' ? 'raus' : 'dabei', 'marke' => (string) ($x['marke'] ?? ''), 'titel' => (string) ($x['titel'] ?? ''), 'text' => (string) ($x['text'] ?? ''), 'knopf' => (string) ($x['knopf'] ?? '')];
        }
        return array_slice($out, 0, 20);
    }

    public static function rn_pool_asins(): array { return array_column(self::rn_pool(), 'asin'); }

    /** Die gerade gezeigten Produkte: die ersten N des Pools, die nicht aussortiert sind. Fällt eines weg, rückt das nächste aus der Reserve nach. */
    public static function rn_gruppe(array $pool, array $set): array {
        return array_slice(array_values(array_filter($pool, fn($x) => $x['status'] !== 'raus')), 0, (int) $set['gruppe']);
    }

    /** Gewichtete Einheiten: eine Sichtung im Artikel zählt (Standard) fünfmal so viel wie eine in der Seitenleiste. */
    public static function rn_expo(array $n, array $set): float {
        return (float) (($n['s'] ?? 0) * $set['s'] + ($n['a'] ?? 0) * $set['a'] + ($n['e'] ?? 0) * $set['e']);
    }

    /** Obere Grenze (Wilson, 95 %) der Klickrate. */
    public static function rn_wilson_oben(float $k, float $e): float {
        if ($e <= 0) { return 1.0; }
        $z = 1.96; $p = min(1.0, $k / $e);
        return min(1.0, ($p + $z * $z / (2 * $e) + $z * sqrt($p * (1 - $p) / $e + $z * $z / (4 * $e * $e))) / (1 + $z * $z / $e));
    }

    /** Sichtungen je Ort und Klicks je Ort pro ASIN. @return array<string,array{n:array,k:array}> */
    public static function rn_werte(bool $frisch = false): array {
        global $wpdb; $o = [];
        if (!isset($wpdb)) { return $o; }
        if (!$frisch) { $c = get_transient('sab_rn_werte'); if (is_array($c)) { return $c; } }
        self::rn_db();
        foreach ((array) $wpdb->get_results("SELECT asin, ort, SUM(n) n FROM " . self::rn_tabelle() . " GROUP BY asin, ort", ARRAY_A) as $r) { $o[(string) $r['asin']]['n'][(string) $r['ort']] = (int) $r['n']; }
        foreach ((array) $wpdb->get_results("SELECT asin, slot, COUNT(*) n FROM " . self::klicktabelle() . " WHERE slot IN ('rn-s','rn-a','rn-e') GROUP BY asin, slot", ARRAY_A) as $r) { $o[(string) $r['asin']]['k'][substr((string) $r['slot'], 3)] = (int) $r['n']; }
        set_transient('sab_rn_werte', $o, 10 * MINUTE_IN_SECONDS);
        return $o;
    }

    public static function rn_tabelle(): string { global $wpdb; return $wpdb->prefix . 'sab_rn'; }

    public static function rn_db(): void {
        global $wpdb;
        if (!isset($wpdb) || get_option('sab_rn_db') === '1') { return; }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $t = self::rn_tabelle();
        dbDelta("CREATE TABLE $t (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            asin CHAR(10) NOT NULL,
            ort CHAR(1) NOT NULL,
            tag DATE NOT NULL,
            n INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY zaehler (asin, ort, tag)
        ) {$wpdb->get_charset_collate()};");
        update_option('sab_rn_db', '1', false);
    }

    /** Welche Produkte der gezeigten Gruppe fliegen raus? Höchstens eines je Prüfung. Nur wenn mindestens drei Produkte die Mindestzahl gewichteter Einheiten haben und die OBERE Grenze der Klickrate des Produkts unter dem Median der anderen liegt. @return array<int,array{asin:string,e:float,k:int,rate:float,median:float}> */
    public static function rn_urteil(array $gruppe_asins, array $werte, array $basis, array $set): array {
        $rows = [];
        foreach ($gruppe_asins as $a) {
            $e = self::rn_expo((array) ($werte[$a]['n'] ?? []), $set) - (float) ($basis[$a]['e'] ?? 0);
            $k = (int) array_sum((array) ($werte[$a]['k'] ?? [])) - (int) ($basis[$a]['k'] ?? 0);
            if ($e >= $set['min']) { $rows[$a] = ['e' => $e, 'k' => max(0, $k)]; }
        }
        if (count($rows) < 3 || count($gruppe_asins) <= 3) { return []; }
        $raten = array_map(fn($r) => $r['k'] / $r['e'], $rows); sort($raten); $n = count($raten);
        $med = $n % 2 ? $raten[intdiv($n, 2)] : ($raten[$n / 2 - 1] + $raten[$n / 2]) / 2;
        if ($med <= 0) { return []; }
        $schlecht = null; $sr = 1.0;
        foreach ($rows as $a => $r) {
            $rate = $r['k'] / $r['e'];
            if (self::rn_wilson_oben((float) $r['k'], $r['e']) < $med && $rate < $sr) { $schlecht = $a; $sr = $rate; }
        }
        return $schlecht === null ? [] : [['asin' => $schlecht, 'e' => $rows[$schlecht]['e'], 'k' => $rows[$schlecht]['k'], 'rate' => $sr, 'median' => $med]];
    }

    /** Aussortieren prüfen (höchstens alle sechs Stunden, beim Abruf und im Reiter). */
    public static function rn_pruefen(bool $erzwingen = false): void {
        if (!$erzwingen && get_transient('sab_rn_gepr')) { return; }
        set_transient('sab_rn_gepr', 1, 6 * HOUR_IN_SECONDS);
        $set = self::rn_set(); $pool = self::rn_pool(); $gr = self::rn_gruppe($pool, $set); $w = self::rn_werte($erzwingen);
        $u = self::rn_urteil(array_column($gr, 'asin'), $w, (array) get_option('sab_rn_basis', []), $set);
        if (!$u) { return; }
        $log = (array) get_option('sab_rn_log', []);
        foreach ($u as $x) {
            foreach ($pool as $i => $p) { if ($p['asin'] === $x['asin']) { $pool[$i]['status'] = 'raus'; } }
            array_unshift($log, ['ts' => gmdate('Y-m-d H:i'), 'asin' => $x['asin'], 'e' => round($x['e']), 'k' => $x['k'], 'rate' => round(100 * $x['rate'], 2), 'med' => round(100 * $x['median'], 2)]);
        }
        update_option('sab_rn_pool', $pool, false); update_option('sab_rn_log', array_slice($log, 0, 50), false);
        delete_transient('sab_rn_werte');
    }

    /** Reihenfolge, in der Produkte probiert werden: zufällig, gewichtet nach der geschätzten Klickrate (neue Produkte bekommen den Durchschnitt). */
    public static function rn_ordnung(array $asins, array $werte, array $set, array $ex = []): array {
        $c = []; foreach ($asins as $a) { if (!in_array($a, $ex, true)) { $c[$a] = 0; } }
        foreach ($c as $a => $_) {
            $e = self::rn_expo((array) ($werte[$a]['n'] ?? []), $set); $k = (int) array_sum((array) ($werte[$a]['k'] ?? []));
            $c[$a] = 1 + 100 * (($k + 0.5) / ($e + 50));
        }
        $out = [];
        while ($c) {
            $s = array_sum($c); $r = mt_rand(0, 100000) / 100000 * $s;
            foreach ($c as $a => $w) { $r -= $w; if ($r <= 0) { break; } }
            $out[] = $a; unset($c[$a]);
        }
        return $out;
    }

    public static function rn_ort(string $o): string {
        $o = strtolower(trim($o));
        if (in_array($o, ['a', 'artikel', 'article', 'inhalt'], true)) { return 'a'; }
        if (in_array($o, ['e', 'ende', 'artikelende', 'end'], true)) { return 'e'; }
        return 's';
    }

    /** Karte (und optional Überschrift mit Text) für ein Produkt. */
    public static function rn_karte(array $p, string $ort, array $set): string {
        self::$widget_css = true; self::$ab_in = false;
        self::$ab_ctx = ['slot' => 'rn-' . $ort, 'var' => ''];
        $h = self::sc_widget(['typ' => 'buch', 'asin' => $p['asin'], 'marke' => $p['marke'], 'titel' => $p['titel'], 'text' => $p['text'], 'knopf' => $p['knopf'], 'tag' => $set['tag']]);
        self::$ab_ctx = null;
        if ($h === '' || stripos($h, '<img') === false) { return ''; }   // ohne Produktbild nie zeigen
        $kopf = ($set['ueber'] !== '' ? '<p class="sab-rn-h" style="margin:0 0 4px;font-weight:700">' . esc_html($set['ueber']) . '</p>' : '') . ($set['text'] !== '' ? '<p class="sab-rn-t" style="margin:0 0 8px">' . esc_html($set['text']) . '</p>' : '');
        return $kopf . $h;
    }

    /** REST: wählt ein Produkt, zählt die Sichtung (nicht für Redakteure, Roboter, über der Mengengrenze) und liefert die Karte. */
    public static function rn_rest($req) {
        global $wpdb;
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $leer = new WP_REST_Response(null, 204);
        if ($ua === '' || preg_match('/bot|crawl|spider|slurp|headless|lighthouse|facebookexternalhit|preview/i', $ua)) { return $leer; }
        $d = json_decode((string) $req->get_body(), true); if (!is_array($d)) { return $leer; }
        $ort = self::rn_ort((string) ($d['ort'] ?? 's'));
        $ex = []; foreach (array_slice((array) ($d['ex'] ?? []), 0, 8) as $x) { $x = strtoupper((string) $x); if (preg_match('/^[A-Z0-9]{10}$/', $x)) { $ex[] = $x; } }
        $set = self::rn_set(); $pool = self::rn_pool(); $gr = self::rn_gruppe($pool, $set);
        if (!$gr) { return $leer; }
        self::rn_pruefen();
        $pool = self::rn_pool(); $gr = self::rn_gruppe($pool, $set); if (!$gr) { return $leer; }
        $by = []; foreach ($gr as $p) { $by[$p['asin']] = $p; }
        foreach (self::rn_ordnung(array_keys($by), self::rn_werte(), $set, $ex) as $a) {
            $h = self::rn_karte($by[$a], $ort, $set); if ($h === '') { continue; }
            if (isset($wpdb) && !self::ist_redaktion() && self::messung_erlaubt()) {
                self::rn_db();
                $wpdb->query($wpdb->prepare("INSERT INTO " . self::rn_tabelle() . " (asin, ort, tag, n) VALUES (%s, %s, %s, 1) ON DUPLICATE KEY UPDATE n = n + 1", $a, $ort, gmdate('Y-m-d')));
            }
            $r = new WP_REST_Response(['h' => $h, 'a' => $a], 200);
            $r->header('Cache-Control', 'no-store, max-age=0');
            return $r;
        }
        return $leer;
    }

    /** [amz_rotation ort="seitenleiste|artikel|ende"]: leerer Platzhalter. Keine Produkte im HTML. */
    public static function sc_rotation($a = [], $inhalt = ''): string {
        $a = shortcode_atts(['ort' => 's'], (array) $a);
        $set = self::rn_set();
        if (!self::rn_gruppe(self::rn_pool(), $set)) { return ''; }
        $css = ''; self::$genutzt = true; self::$widget_benutzt = true;
        if (!self::$widget_css) { self::$widget_css = true; $css = '<style id="sab-widget">' . self::WIDGET_CSS . '</style>'; }
        $h = $css . '<div class="sab-rn" data-o="' . esc_attr(self::rn_ort((string) $a['ort'])) . '" data-n="' . (++self::$rn_n) . '"></div>';
        if (!self::$rn_skript) {
            self::$rn_skript = true;
            $u = esc_url_raw(rest_url('sab/v1/rn'));
            $h .= '<script>(function(U){if(' . self::AB_BOT_JS . ')return;var ex=[],q=Promise.resolve();'
                . 'function go(el){return fetch(U,{method:"POST",headers:{"Content-Type":"text/plain"},body:JSON.stringify({ort:el.getAttribute("data-o"),ex:ex}),credentials:"same-origin"})'
                . '.then(function(r){return r.status===200?r.json():null}).then(function(j){if(j&&j.h){el.innerHTML=j.h;ex.push(j.a)}}).catch(function(){})}'
                . 'function ein(el){if(el.getAttribute("data-d"))return;el.setAttribute("data-d","1");q=q.then(function(){return go(el)})}'
                . 'function init(){var L=document.querySelectorAll(".sab-rn"),i;if(!window.fetch||!window.Promise)return;'
                . 'if(!("IntersectionObserver" in window)){for(i=0;i<L.length;i++)ein(L[i]);return}'
                . 'var io=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){io.unobserve(e.target);ein(e.target)}})},{rootMargin:"200px"});'
                . 'for(i=0;i<L.length;i++)io.observe(L[i])}'
                . 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",init);else init()})(' . wp_json_encode($u) . ');</script>';
        }
        return $h;
    }

    /** Am Artikelende, einmal je Artikel (wenn eingeschaltet und im Artikel nicht schon eine Rotation „ende“ steht). */
    public static function rn_ende(string $c): string {
        if (!function_exists('is_singular') || !is_singular(['post', 'page']) || !in_the_loop() || !is_main_query() || (function_exists('is_feed') && is_feed())) { return $c; }
        $id = (int) get_the_ID();
        if (isset(self::$rn_ende_post[$id]) || !self::rn_set()['ende'] || get_post_meta($id, '_sab_rn_aus', true) || strpos($c, 'data-o="e"') !== false) { return $c; }
        self::$rn_ende_post[$id] = 1;
        return $c . self::sc_rotation(['ort' => 'e']);
    }

    // ---- Reiter „Rotation“ ----

    

    

    /**
     * Titel einer Widget-Karte ohne eigenen Titel. Kurznamen sind für den Artikel geschrieben („Große feste Steine“ im Karbid-Artikel);
     * in der Seitenleiste fehlt dieser Zusammenhang. Kommt kein Wort aus dem Teil vor „|“ im Amazon-Titel vor, gilt ein Kurzname aus dem Amazon-Titel.
     */
    public static function widget_titel(string $asin, string $land): string {
        $kn = (string) (self::produkte()[$asin] ?? '');
        $p = self::produkt($asin, $land); $at = is_array($p) ? (string) ($p['titel'] ?? '') : '';
        if ($at === '') { return $kn; }
        if ($kn === '') { return self::kurzname_aus_titel($at); }
        $kopf = trim((string) preg_split('/\s[|–-]\s/u', $kn, 2)[0]); $low = mb_strtolower($at);
        foreach (preg_split('/[^\p{L}]+/u', mb_strtolower($kopf), -1, PREG_SPLIT_NO_EMPTY) as $w) {
            if (in_array($w, ['große', 'grosse', 'kleine', 'extra', 'feste', 'körnung', 'starke', 'premium', 'profi', 'ideal', 'stück', 'packung'], true)) { continue; }   // allgemeine Wörter sagen nicht, was es ist
            if (mb_strlen($w) >= 5 && mb_strpos($low, mb_substr($w, 0, max(5, mb_strlen($w) - 2))) !== false) { return $kn; }
        }
        $neu = self::kurzname_aus_titel($at); if ($neu === '') { return $kn; }
        $teile = preg_split('/\s\|\s/u', $kn, 2);   // Produktart aus dem Amazon-Titel, die Angabe hinter „|“ aus dem Kurznamen: „Karbid | Körnung 15–25 mm“
        $art = trim((string) preg_replace('/\s*[\d,(].*$/u', '', (string) preg_split('/\s\|\s/u', $neu, 2)[0]));
        return isset($teile[1]) && $art !== '' ? $art . ' | ' . $teile[1] : $neu;
    }

    public static function sc_widget($a, $inhalt = ''): string {
        $a = shortcode_atts(['typ' => 'buch', 'asin' => '', 'land' => '', 'marke' => '', 'titel' => '', 'text' => '', 'knopf' => '', 'alt_text' => '', 'alt_url' => '', 'url' => '', 'hinweis' => '', 'tag' => '', 'asins' => '', 'top' => '', 'gewicht' => '', 'tage' => ''], (array) $a);
        $css = '';
        self::$widget_benutzt = true;
        if (!self::$widget_css) { self::$widget_css = true; $css = '<style id="sab-widget">' . self::WIDGET_CSS . '</style>'; }
        $typ = strtolower(trim((string) $a['typ']));
        if (!self::$ab_in) { self::$wg_asin = self::$in_leiste ? self::asin((string) $a['asin']) : ''; }   // Widget-Zahlen gehören zur ASIN im Shortcode, auch wenn ein Test ein anderes Produkt zeigt
        if ($typ === 'rotation') { return self::sc_rotation(['ort' => 's']); }   // altes Seitenleisten-Widget: jetzt die neue Rotation
        if ($typ === 'tipp') {
            $u = esc_url((string) $a['url']);
            return $css . '<div class="sab-wt"><b>' . esc_html((string) $a['titel']) . '</b>' . ($a['text'] !== '' ? '<p>' . esc_html((string) $a['text']) . '</p>' : '') . ($u !== '' ? '<a href="' . $u . '">' . esc_html($a['knopf'] !== '' ? (string) $a['knopf'] : 'Mehr erfahren') . '</a>' : '') . '</div>';
        }
        if ($typ === 'liste') {
            $li = '';
            foreach (preg_split('/\R/', trim(strip_tags((string) $inhalt))) as $z) {
                $z = trim($z); if ($z === '') { continue; }
                [$t, $u] = array_pad(array_map('trim', explode('|', $z, 2)), 2, '');
                $li .= '<li>' . ($u !== '' && esc_url($u) !== '' ? '<a href="' . esc_url($u) . '">' . esc_html($t) . '</a>' : esc_html($t)) . '</li>';
            }
            return $li === '' ? '' : $css . '<div class="sab-wl">' . ($a['titel'] !== '' ? '<h4>' . esc_html((string) $a['titel']) . '</h4>' : '') . '<ol>' . $li . '</ol></div>';
        }
        $land = self::land($a['land']); $asin = self::getauscht(self::asin($a['asin']));
        if (strlen($asin) !== 10) { return ''; }
        if (!self::$ab_in && !self::$ab_ctx && ($wz = self::ab_widget(self::asin($a['asin'])))) { $wh = self::ab_widget_html($a, $wz); if ($wh !== '') { return $css . $wh; } }
        if (!self::$ab_in && !self::$ab_ctx && ($bw = self::bewegung_test())) { $bh = self::bewegung_html($a, $bw); if ($bh !== '') { return $css . $bh; } }
        $bild = self::sc_bild(['asin' => $asin, 'land' => $land, 'tag' => $a['tag'], 'breite' => '240'], '');
        $img = preg_match('#<img\b[^>]*>#i', $bild, $mi) ? $mi[0] : $bild;   // das Bild ist kein eigener Link: nur der Knopf ist der Affiliate-Link
        $knopf = $a['knopf'] !== '' && $a['knopf'] !== (self::BUTTON_TEXT[$land] ?? '') ? (string) $a['knopf'] : (self::WIDGET_BUTTON_TEXT[$land] ?? self::WIDGET_BUTTON_TEXT['de']);   // auch ein fest eingetragener langer Standardtext wird gekürzt
        $btn = self::sc_link(['asin' => $asin, 'land' => $land, 'class' => 'sab-wbtn', 'tag' => $a['tag']], $knopf);
        $alt = (get_option('sab_widget_alt') === '1' && $a['alt_text'] !== '' && esc_url((string) $a['alt_url']) !== '') ? '<a class="sab-walt" href="' . esc_url((string) $a['alt_url']) . '" target="_blank" rel="nofollow sponsored noopener">' . esc_html((string) $a['alt_text']) . '</a>' : '';
        $titel = $a['titel'] !== '' ? (string) $a['titel'] : self::widget_titel($asin, $land);   // ohne eigenen Titel: Kurzname des Produkts (passend zum Amazon-Titel)
        return $css . '<div class="sab-wb"' . (strlen(self::$wg_asin) === 10 ? ' data-sab-wg="' . esc_attr(self::$wg_asin) . '"' : '') . '>' . ($a['marke'] !== '' ? '<span class="sab-wtag">' . esc_html((string) $a['marke']) . '</span>' : '') . '<div class="sab-wcover">' . $img . '</div>' . self::widget_tier($asin)
            . ($titel !== '' ? '<h4>' . esc_html($titel) . '</h4>' : '') . ($a['text'] !== '' ? '<p>' . esc_html((string) $a['text']) . '</p>' : '') . $btn . $alt
            . (get_option('sab_widget_hinweis') === '1' || $a['hinweis'] !== '' ? '<div class="sab-wnote">' . esc_html($a['hinweis'] !== '' ? (string) $a['hinweis'] : 'Werbung · Partnerlink') . '</div>' : '') . '</div>' . self::wg_admin_zeile(self::$wg_asin);
    }

    

    // ---------- Werbeanteil: wie viel Platz nimmt Amazon-Werbung je Seite ein? ----------

    const WERBUNG_OPT  = 'sab_werbung';   // Messwerte je Beitrag (nicht automatisch geladen)
    const WERBUNG_ZIEL = 22;              // Zielmarke: unter 22 % der Artikelhöhe
    const WERBUNG_ROT  = 27;              // ab hier rot: 10 % Abstand zur 30-%-Grenze des Better-Ads-Standards

    

    

    

    const WERBUNG_JS = <<<'JS'
(function(){
var W=window.sabWM,T=document.getElementById('sab-wm'),stand=document.getElementById('sab-wm-stand'),stopp=document.getElementById('sab-wm-stop'),laeuft=false,halt=false;
function warte(ms){return new Promise(function(r){setTimeout(r,ms)})}
async function seite(url){
  var r=await fetch(url,{credentials:'omit',cache:'no-store'});if(!r.ok)throw new Error('Seite antwortet mit '+r.status);
  var d=new DOMParser().parseFromString(await r.text(),'text/html');
  d.querySelectorAll('script,noscript,meta[http-equiv]').forEach(function(e){e.remove()});
  d.querySelectorAll('iframe').forEach(function(e){e.removeAttribute('src')});
  d.querySelectorAll('link[onload],link[rel=preload][as=style]').forEach(function(e){e.rel='stylesheet';e.media='all'});
  d.querySelectorAll('img').forEach(function(e){e.setAttribute('loading','eager');['src','srcset'].forEach(function(a){var v=e.getAttribute('data-'+a)||e.getAttribute('data-lazy-'+a);if(v)e.setAttribute(a,v)})});
  var b=d.createElement('base');b.href=url;d.head.insertBefore(b,d.head.firstChild);
  return '<!DOCTYPE html>'+d.documentElement.outerHTML;
}
function breite(v){v.sort(function(a,b){return a[0]-b[0]});var s=0,e=-1;v.forEach(function(x){if(x[1]>e){s+=x[1]-Math.max(x[0],e);e=x[1]}});return s}
async function messen(html,B,H){
  var f=document.createElement('iframe');f.setAttribute('sandbox','allow-same-origin');f.setAttribute('aria-hidden','true');
  f.style.cssText='position:fixed;left:-20000px;top:0;border:0;width:'+B+'px;height:'+H+'px';
  document.body.appendChild(f);
  try{
    await new Promise(function(r){f.onload=r;f.srcdoc=html;setTimeout(r,15000)});
    var d=f.contentDocument,win=f.contentWindow,i;
    for(i=0;i<32;i++){if([].every.call(d.images,function(x){return x.complete}))break;await warte(250)}
    await warte(300);
    var re=/(amazon\.[a-z.]{2,6}|amzn\.(to|eu)|link\.amazon)\//i;
    var c=d.querySelector('.entry-content')||d.querySelector('main')||d.body;
    var links=[].filter.call(d.querySelectorAll('a[href]'),function(a){return re.test(a.getAttribute('href'))});
    var el=new Set();
    links.forEach(function(a){var k=a.closest('.sab-karte,.sab-wb,.sab-produkt,figure');if(k){el.add(k)}el.add(a);a.querySelectorAll('img').forEach(function(x){el.add(x)})});
    var S=4,zeilen=new Map();
    el.forEach(function(e){[].forEach.call(e.getClientRects(),function(r){
      var x0=Math.max(0,r.left),x1=Math.min(B,r.right);if(x1-x0<2||r.height<2)return;
      var y0=r.top+win.scrollY,y1=r.bottom+win.scrollY,y;
      for(y=Math.floor(y0/S);y<y1/S;y++){if(!zeilen.has(y))zeilen.set(y,[]);zeilen.get(y).push([x0,x1])}
    })});
    var cr=c.getBoundingClientRect(),oben=cr.top+win.scrollY,unten=oben+cr.height,gh=d.documentElement.scrollHeight;
    var erst=0,alles=0,hoehe=0;
    zeilen.forEach(function(v,y){var yy=y*S,br=breite(v)*S;alles+=br;if(yy<H)erst+=br;
      if(yy>=oben&&yy<unten&&v.some(function(x){return x[1]>cr.left&&x[0]<cr.right}))hoehe+=S});
    var drin=links.filter(function(a){return c.contains(a)}),p=new Set();
    links.forEach(function(a){var h=a.getAttribute('href'),m=h.match(/\/(?:dp|product)\/([A-Z0-9]{10})/);p.add(m?m[1]:h)});
    function proz(n){return Math.max(0,Math.min(100,Math.round(n*100)))}
    return{l:drin.length,s:links.length-drin.length,p:p.size,w:(c.textContent.trim().split(/\s+/)||[]).length,
      inhalt:cr.height>0?proz(hoehe/cr.height):0,ganz:proz(alles/(B*gh)),erster:proz(erst/(B*H))};
  }finally{f.remove()}
}
async function eine(z){
  var html=await seite(z.getAttribute('data-u'));
  var h=await messen(html,390,844),l=await messen(html,1366,768);
  var w={l:h.l,s:h.s,p:h.p,w:h.w,a:h.inhalt,b:l.inhalt,g:h.ganz,f:Math.max(h.erster,l.erster)};
  var fd=new URLSearchParams({action:'sab_werbung',n:W.n,post:z.getAttribute('data-id'),w:JSON.stringify(w)});
  var r=await fetch(W.ajax,{method:'POST',body:fd,credentials:'same-origin'}),j=await r.json();
  if(!j.success)throw new Error('Speichern fehlgeschlagen');
}
async function lauf(zeilen){
  if(laeuft||!zeilen.length)return;laeuft=true;halt=false;stopp.hidden=false;var n=0,fehler=0;
  for(var i=0;i<zeilen.length&&!halt;i++){
    stand.textContent='Messe '+(i+1)+' von '+zeilen.length+' … Bitte diesen Reiter offen lassen.';
    try{await eine(zeilen[i]);n++}catch(e){fehler++;console.warn(zeilen[i].getAttribute('data-u'),e)}
  }
  laeuft=false;stopp.hidden=true;
  stand.textContent=n+' Seiten gemessen'+(fehler?', '+fehler+' mit Fehler':'')+'. Die Tabelle wird neu geladen …';
  if(n&&!fehler){location.reload()}else{stand.textContent=n+' Seiten gemessen, '+fehler+' mit Fehler. Zum Aktualisieren die Seite neu laden.'}
}
function alle(sel){return [].slice.call(T.querySelectorAll(sel))}
document.getElementById('sab-wm-neu').addEventListener('click',function(){lauf(alle('tr[data-neu]'))});
document.getElementById('sab-wm-alle').addEventListener('click',function(){lauf(alle('tr[data-id]'))});
stopp.addEventListener('click',function(){halt=true});
T.addEventListener('click',function(e){var k=e.target.closest('.sab-wm-eins');if(k)lauf([k.closest('tr')])});
window.addEventListener('beforeunload',function(e){if(laeuft&&!halt){e.preventDefault();e.returnValue=''}});
})();
JS;

    // ---------- Verwaltung ----------

    const TABS = [
        'uebersicht'    => 'Übersicht',
        'produkte'      => 'Produkte und Ersatzlisten',
        'statistik'     => 'Statistik',
        'werbung'       => 'Werbeanteil',
        'problem'       => 'Ausfälle und Wartung',
        'austausch'     => 'Austausch',
        'helfer'        => 'Helferaufgaben',
        'laender'       => 'Länder',
        'rotation'      => 'Rotation',
        'ebay'          => 'eBay',
        'partner'       => 'Partnerlinks',
        'lernen'        => 'Lernen',
        'scan'          => 'Seite scannen',
        'kartendesign'  => 'Kartendesign',
        'gruppen'       => 'Produktgruppen',
        'score'         => 'Score',
        'umbau'         => 'Umbau',
        'vorschau'      => 'Vorschau',
        'tests'         => 'A/B-Tests',
        'einstellungen' => 'Einstellungen',
        'widgets'       => 'Widgets',
        'hilfe'         => 'Hilfe',
    ];

    /** Links in der Pluginliste neben „Deaktivieren“. */
    public static function aktionslinks($links): array {
        $neu = [
            '<a href="' . esc_url(admin_url('admin.php?page=sab-einstellungen')) . '">Einstellungen</a>',
            '<a href="' . esc_url(admin_url('admin.php?page=sab')) . '">Übersicht</a>',
            '<a href="' . esc_url(wp_nonce_url(admin_url('admin.php?page=sab-einstellungen&sab_update_jetzt=1'), 'sab_update_jetzt')) . '">Nach Update suchen</a>',
        ];
        return array_merge($neu, (array) $links);
    }

    /**
     * Gutenberg-Block „Amazon-Produkt“ (dynamisch: die Ausgabe kommt beim Anzeigen vom Plugin, so wirken Austausch, Gruppen und Tests).
     * Eingabe pro Zeile: ASIN, Amazon-Adresse oder Kurzlink (amzn.to/…), optional „ | Kurzname“. Mehrere Zeilen = Karten nebeneinander.
     */
    public static function block_registrieren(): void {
        if (!function_exists('register_block_type') || !function_exists('wp_register_script')) { return; }
        wp_register_script('sab-block', '', ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render'], self::VERSION, true);
        wp_add_inline_script('sab-block', self::BLOCK_JS);
        register_block_type('sab/produkt', [
            'api_version'     => 2,
            'title'           => 'Amazon-Produkt (' . self::NAME . ')',
            'category'        => 'widgets',
            'icon'            => 'cart',
            'attributes'      => ['quelle' => ['type' => 'string', 'default' => ''], 'darstellung' => ['type' => 'string', 'default' => 'karte'], 'text' => ['type' => 'string', 'default' => '']],
            'editor_script'   => 'sab-block',
            'render_callback' => [__CLASS__, 'block_ausgabe'],
        ]);
    }

    const BLOCK_JS = <<<'JS'
(function(w){var b=w.wp.blocks,e=w.wp.element.createElement,be=w.wp.blockEditor,c=w.wp.components,SSR=w.wp.serverSideRender;
b.registerBlockType('sab/produkt',{edit:function(p){var a=p.attributes,s=p.setAttributes;
return e('div',be.useBlockProps(),
e(be.InspectorControls,null,e(c.PanelBody,{title:'Darstellung',initialOpen:true},
e(c.SelectControl,{label:'Darstellung',value:a.darstellung,options:[{label:'Karte(n) nebeneinander',value:'karte'},{label:'Nur Bild',value:'bild'},{label:'Nur Button',value:'button'},{label:'Textlink',value:'text'}],onChange:function(v){s({darstellung:v})}}),
e(c.TextControl,{label:'Button-/Linktext (optional)',value:a.text,onChange:function(v){s({text:v})}}))),
e(c.TextareaControl,{label:'Produkt(e): pro Zeile ASIN, Amazon-Adresse oder Kurzlink, optional | Kurzname',value:a.quelle,rows:3,onChange:function(v){s({quelle:v})},placeholder:'B0DZWRJNTV | Cuello anticaracoles - 12 unidades\nhttps://amzn.to/3B0BRT2'}),
a.quelle?e(SSR,{block:'sab/produkt',attributes:a}):null)},save:function(){return null}});})(window);
JS;

    /** Ausgabe des Blocks. */
    public static function block_ausgabe($attrs): string {
        $attrs = (array) $attrs;
        $dar = in_array($attrs['darstellung'] ?? 'karte', ['karte', 'bild', 'button', 'text'], true) ? $attrs['darstellung'] : 'karte';
        $text = trim((string) ($attrs['text'] ?? ''));
        $teile = [];
        foreach (preg_split('/\R/', (string) ($attrs['quelle'] ?? '')) as $z) {
            [$q, $name] = array_pad(array_map('trim', explode('|', $z, 2)), 2, '');
            if ($q === '') { continue; }
            $land = self::land('');
            if (preg_match('#^https?://#i', $q)) { $u = self::umbau_url($q, true); if (!$u) { continue; } [$land, $asin] = $u; }
            else { $asin = substr(self::asin($q), 0, 10); }
            if (strlen($asin) !== 10) { continue; }
            if ($dar === 'bild') { $teile[] = self::sc_bild(['asin' => $asin, 'land' => $land], ''); }
            elseif ($dar === 'button') { $teile[] = self::sc_link(['asin' => $asin, 'land' => $land, 'class' => 'sab-karte-btn'], $text !== '' ? $text : (self::BUTTON_TEXT[$land] ?? self::BUTTON_TEXT['de'])); }
            elseif ($dar === 'text') { $teile[] = self::sc_link(['asin' => $asin, 'land' => $land], $text !== '' ? $text : $name); }
            else { $teile[] = self::sc_karte(['asin' => $asin, 'land' => $land, 'titel' => $name, 'text' => $text], ''); }
        }
        $teile = array_values(array_filter($teile));
        if (!$teile) { return ''; }
        if ($dar !== 'karte') { return implode(' ', $teile); }
        self::$genutzt = true; self::$karten = true;
        return '<div class="sab-karten" style="grid-template-columns:repeat(' . max(1, min(4, count($teile))) . ',minmax(0,1fr))">' . implode('', $teile) . '</div>';
    }

    

    // ---------- Auswertung der Produktblöcke und Endblöcke ----------

    

    

    

    

    

    

    // ---------- Länder-Zuordnung: pro Produkt (Hauptstore) je Land eine ASIN, mit Freigabe ----------

    const LAND_ZIELE = ['com' => 'USA (amazon.com)', 'ca' => 'Kanada (amazon.ca)', 'com.au' => 'Australien (amazon.com.au, auch Neuseeland)'];

    

    

    

    

    

    

    

    

    

    

    

    /**
     * Prüft die freigegebenen Länder-ASINs (ältester Stand zuerst, höchstens $max je Lauf) bei Amazon: Produkt bekannt, kaufbar, Bild vorhanden.
     * Gespeichert wird nur das Ergebnis (ja/nein, Grund, Zeit), nie ein Bild, Titel oder Preis (Amazon-Regel). Fehlt Partner-ID oder Zugang für das Land: „Handdaten fehlen“, kein Ausfall.
     * @return array Neue Ausfälle als Textzeilen
     */
    public static function laender_pruefen(int $max = 30): array {
        $map = (array) get_option('sab_laender_map', []);
        if (!$map) { if (get_option('sab_laender_status')) { update_option('sab_laender_status', [], false); } return []; }
        $st = (array) get_option('sab_laender_status', []); $jobs = [];
        foreach ($map as $uk => $ls) { foreach ((array) $ls as $land => $e) {
            $a = (string) ($e['asin'] ?? ''); if (strlen($a) !== 10 || !isset(self::LAND_ZIELE[$land])) { continue; }
            $jobs[] = [(int) ((($st[$uk][$land]['asin'] ?? '') === $a) ? ($st[$uk][$land]['ts'] ?? 0) : 0), (string) $uk, (string) $land, $a];
        } }
        usort($jobs, fn($x, $y) => $x[0] <=> $y[0]);
        $neu = [];
        foreach (array_slice($jobs, 0, max(1, $max)) as [, $uk, $land, $a]) {
            $alt = (array) ($st[$uk][$land] ?? []); if (($alt['asin'] ?? '') !== $a) { $alt = []; }
            $s = ['asin' => $a, 'ts' => time(), 'ok' => null, 'grund' => ''];
            if (self::tag($land) === '') { $s['grund'] = 'Handdaten fehlen: keine Partner-ID für amazon.' . $land; }
            elseif (self::token($land) === '') { $s['grund'] = 'Handdaten fehlen: Amazon-Zugang für die Region von amazon.' . $land . ' nicht möglich' . (self::$token_fehler !== '' ? ' (' . self::$token_fehler . ')' : ''); }
            else {
                $p = self::abrufen($a, $land, []);
                if ($p === null) { $s['ok'] = $alt['ok'] ?? null; $s['grund'] = ($alt['grund'] ?? '') !== '' ? (string) $alt['grund'] : 'Amazon nicht erreichbar'; }
                elseif (!empty($p['weg'])) { $s['ok'] = false; $s['weg'] = 1; $s['grund'] = 'Amazon kennt die ASIN in diesem Land nicht'; }
                elseif (empty($p['verfuegbar'])) { $s['ok'] = false; $s['grund'] = 'nicht kaufbar'; }
                elseif (empty($p['bild']) || empty($p['link'])) { $s['ok'] = false; $s['grund'] = 'kein Bild'; }
                else { $s['ok'] = true; }
            }
            if ($s['ok'] === false && ($alt['ok'] ?? null) !== false) { $neu[] = $uk . ' → amazon.' . $land . ' ' . $a . ': ' . $s['grund']; }
            $st[$uk][$land] = $s;
        }
        // Reste gelöschter oder geänderter Zuordnungen entfernen
        foreach ($st as $uk => $ls) { foreach ((array) $ls as $land => $x) { if (($map[$uk][$land]['asin'] ?? '') !== ($x['asin'] ?? '#')) { unset($st[$uk][$land]); } } if (empty($st[$uk])) { unset($st[$uk]); } }
        update_option('sab_laender_status', $st, false);
        if ($neu) { self::alarm('laender', 'Länder-Produkte ausgefallen', "Bei Amazon nicht mehr kaufbar oder ohne Bild:\n  " . implode("\n  ", $neu) . "\n\nBitte im Reiter „Länder“ eine neue ASIN eintragen.\nÜbersicht: Seitenleiste > " . self::NAME . " > Länder"); }
        return $neu;
    }

    /** Kartenbilder am Artikelende (.sm-mimg): kleine Größe per srcset, sofort laden statt erst beim Sichtbarwerden, asynchron dekodieren. Keine zusätzlichen Anfragen, nur kleinere Dateien. */
    public static function kartenbilder_schnell($c) {
        if (!is_string($c) || strpos($c, 'sm-mimg') === false || is_admin() || is_feed()) { return $c; }
        return (string) preg_replace_callback('~(<span|<div|<a)([^>]*class="[^"]*\bsm-mimg\b[^"]*"[^>]*>)\s*(<img\b[^>]*>)~i', function ($m) {
            $img = $m[3];
            if (stripos($img, 'srcset=') === false && preg_match('~\bsrc="([^"]+)"~i', $img, $u)) {
                $id = (int) attachment_url_to_postid($u[1]);
                if ($id > 0) {
                    $ss = wp_get_attachment_image_srcset($id, 'medium_large'); 
                    if ($ss) { $img = preg_replace('~<img\b~i', '<img srcset="' . esc_attr($ss) . '" sizes="(min-width:900px) 360px, 92vw"', $img, 1); }
                }
            }
            $img = preg_replace('~\sloading="lazy"~i', ' loading="eager"', $img);
            if (stripos($img, 'decoding=') === false) { $img = preg_replace('~<img\b~i', '<img decoding="async"', $img, 1); }
            return $m[1] . $m[2] . $img;
        }, $c);
    }

    public static function kartenbilder_css(): void {
        if (!is_singular()) { return; }
        echo '<style id="sab-kb">.sm-mimg{background:#cfe6d6}html.dark .sm-mimg,body.dark-mode .sm-mimg,body.nacht .sm-mimg,[data-theme="dark"] .sm-mimg{background:#1f2a24}@media(prefers-color-scheme:dark){.sm-mimg{background:#1f2a24}}.sm-mimg img{aspect-ratio:16/9}</style>';
    }

    

    

    

    

    
}
SAB::init();

} else {
    add_action('admin_notices', function () { echo '<div class="notice notice-warning"><p>1AB Affiliate Help: Die Fassung in „' . esc_html(basename(__DIR__)) . '“ wurde nicht geladen, weil schon eine andere Fassung des Plugins aktiv ist. Bitte nur eine davon aktiv lassen.</p></div>'; });
}
