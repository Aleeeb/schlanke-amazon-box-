<?php
/**
 * Plugin Name: 1AB-Test-Statistik
 * Description: Cookielose, datensparsame Besucherstatistik für mehrere Seiten (Aufrufe, Verweildauer, Scrolltiefe, Klicks auf Partnerlinks, Echtzeit). Eine Seite ist die Zentrale (Hub), die anderen senden dorthin.
 * Version: 0.67.23
 * Requires PHP: 7.4
 */
if (!defined('ABSPATH')) exit;

require_once __DIR__ . '/weiterlesen-modul.php';
require_once __DIR__ . '/test-zentrale.php';
// 0.63: Module (getrennt, damit die Fassung „Pure“ sie einzeln übernehmen kann)
require_once __DIR__ . '/module/ui.php';
require_once __DIR__ . '/module/heatmap.php';
require_once __DIR__ . '/module/drilldown.php';
require_once __DIR__ . '/module/heatmap-plus.php'; // 0.64: Lesetiefe je Überschrift, Produktstellen, Element-, Frust- und tote Klicks, Hinweise
require_once __DIR__ . '/module/pro.php';          // 0.64: Pro-Freischaltung per Code (ohne fremden Server)
require_once __DIR__ . '/module/replay.php';       // 0.64: Sitzungs-Wiedergabe (Pro)

class Mini_Statistik {
    const OPT = 'mini_statistik';
    const VERSION = '0.67.23';
    const DB_VERSION = '25'; // 25: Tabelle mini_statistik_dntlive (anonyme Echtzeit-Einträge für „Do Not Track“, 48 Std.);  24: Tabelle mini_statistik_dnt (anonyme Tagessummen für „Do Not Track“); 23: Spalte ipc (Land aus Server-Kopf, nur bei Aufrufen ohne Bewegungssignal); 22: Popup-Sperre Standard 30 Tage; 21: Heatmap Plus (ms_heat_el) und Sitzungen (ms_replay)
    // 20: Heatmap-Tabelle (sab_heat) anlegen, falls Affiliate Help sie nicht schon angelegt hat
    // Ein gemeinsames Repo mit dem Amazon-Plugin: die Statistik liegt im Unterordner statistik/
    const UPDATE_REPO = 'https://github.com/Aleeeb/schlanke-amazon-box-/';
    const UPDATE_DIR = 'https://github.com/Aleeeb/schlanke-amazon-box-/raw/main/statistik/';
    const UPDATE_JSON = 'https://raw.githubusercontent.com/Aleeeb/schlanke-amazon-box-/main/statistik/update.json';

    static function opts() {
        return wp_parse_args(get_option(self::OPT, []), [
            'mode' => 'off',      // off | hub | client
            'hub_url' => '',      // nur Client: https://hub-seite.de
            'site_key' => '',     // Kennwort dieser Seite, am Hub eingetragen
            'hide_tabs' => [],    // Reiter, die in der Auswertung nicht erscheinen sollen (Schlüssel)
            'def_days' => 30,     // Standardzeitraum der Auswertung in Tagen
            'live_show' => 1,     // Karte „Jetzt“ (Echtzeit) anzeigen
            'live_span' => 30,    // Standardfenster der Echtzeit in Minuten
            'local' => 0,         // nur Sender: Zahlen dieser Seite auch hier speichern und hier auswerten
            'sites' => '',        // nur Hub: eine Zeile je Seite "domain|key"
            'keep_days' => 0,     // nur Hub: Aufbewahrung in Tagen, 0 = unbegrenzt
            'salt_days' => 7,     // nur Hub: so viele Tage bleibt die Besucher-Kennung gültig (1 = täglich neu)
            'mail_status' => 1,   // nur Hub: Mail bei Verschlechterung des Status (höchstens einmal täglich)
            'mail_to' => '',      // nur Hub: Empfänger, leer = Admin-Adresse der Seite
            'mail_alarm' => 1,    // nur Hub: Sofortwarnung bei roten Werten, Fehlern oder fehlenden Messwerten
        ]);
    }

    static function init() {
        register_activation_hook(__FILE__, [__CLASS__, 'activate']);
        add_filter('ab1_wl_eigenes_menue', '__return_false');
        add_filter('ab1_wl_seiten_url', function () { return admin_url('admin.php?page=mini-statistik-weiterlesen'); });
        AB1_Weiterlesen::init();
        Mini_Statistik_Heatmap::init(); // Heatmap (übernommen aus 1AB Affiliate Help)
        Mini_Statistik_Heatmap_Plus::init(); Mini_Statistik_Pro::init(); Mini_Statistik_Replay::init(); // 0.64
        add_action('rest_api_init', [__CLASS__, 'routes']);
        add_action('rest_api_init', ['Mini_Statistik_Tests', 'routen']);
        add_action('wp_footer', [__CLASS__, 'print_script'], 99);
        add_action('admin_footer', [__CLASS__, 'eigenes_geraet']); // 0.67.19: auch im Backend das Gerät markieren (angemeldete Benutzer zählen nie)
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('mini_statistik_cleanup', [__CLASS__, 'cleanup']);
        add_action('ms_status_mail', [__CLASS__, 'status_mail']);
        add_action('ms_status_alarm', [__CLASS__, 'alarm']);
        add_action('admin_bar_menu', [__CLASS__, 'admin_leiste'], 90);
        add_action('wp_ajax_mini_statistik_live', [__CLASS__, 'live']);
        add_action('wp_ajax_mini_statistik_hol', [__CLASS__, 'hol']);
        add_action('wp_ajax_mini_statistik_bericht', [__CLASS__, 'bericht_ajax']);
        add_action('admin_init', [__CLASS__, 'maybe_upgrade']);
        add_filter('pre_set_site_transient_update_plugins', [__CLASS__, 'update_pruefen']);
        add_filter('upgrader_pre_download', [__CLASS__, 'update_summe_pruefen'], 5, 2); // Priorität 5: vor der Prüfung des Amazon-Plugins, damit dessen Summe nie auf unser ZIP angewendet wird
        add_action('ms_update_check', [__CLASS__, 'update_cron']);
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($l) { array_unshift($l, '<a href="' . esc_url(wp_nonce_url(admin_url('admin.php?page=mini-statistik&ms_update_jetzt=1'), 'ms_update_jetzt')) . '">Nach Updates suchen</a>'); return $l; });
        add_action('admin_init', [__CLASS__, 'update_admin']);
    }

    // ---------- Update-Prüfung mit wechselndem Abstand (wie bei 1AB Affiliate Help) ----------

    /** Alter der letzten Neuerung (Sekunden) => Abstand der Prüfung (Sekunden); danach alle 12 Stunden (nach 3 Tagen ohne Neuerung). Viele Versionen nacheinander: Minutentakt. */
    const UPD_STUFEN = [[1800, 60], [7200, 180], [21600, 600], [86400, 1800], [259200, 7200]];

    static function update_intervall() {
        $st = (array)get_option('ms_upd_stat', []); $alter = time() - (int)($st['neu'] ?? 0);
        foreach (self::UPD_STUFEN as $u) { if ($alter <= $u[0]) return $u[1]; }
        return 12 * HOUR_IN_SECONDS; // Ruhestand: höchstens alle 12 Stunden
    }

    /** Merkt, wann zuletzt eine neue Version zu sehen war (bei GitHub oder frisch installiert): davon hängt der Prüfabstand ab. */
    private static function update_merken($json_version) {
        $st = (array)get_option('ms_upd_stat', []); $neu = false;
        if ($json_version !== '' && ($st['json'] ?? '') !== $json_version) { $st['json'] = $json_version; $neu = true; }
        if (($st['inst'] ?? '') !== self::VERSION) { $st['inst'] = self::VERSION; $neu = true; }
        if ($neu) { $st['neu'] = time(); update_option('ms_upd_stat', $st, false); }
    }

    /** Fragt GitHub jetzt (oder wenn der Abstand um ist) nach einer neuen Version und trägt sie sofort bei WordPress ein. @return string neue Version oder leer */
    static function update_nachsehen($jetzt = false) {
        if (!$jetzt && time() < (int)get_option('ms_upd_naechste', 0)) return '';
        delete_transient('ms_update_json');
        $key = plugin_basename(__FILE__);
        $t = get_site_transient('update_plugins'); if (!is_object($t)) $t = new stdClass();
        if (empty($t->checked) || !is_array($t->checked)) $t->checked = [];
        if (!isset($t->checked[$key])) $t->checked[$key] = self::VERSION;
        if (empty($t->last_checked)) $t->last_checked = time();
        foreach (['response', 'no_update'] as $f) { if (!isset($t->$f) || !is_array($t->$f)) $t->$f = []; }
        unset($t->response[$key], $t->no_update[$key]);
        $t = self::update_pruefen($t);
        set_site_transient('update_plugins', $t);
        $st = (array)get_option('ms_update_status', []);
        $abstand = ($st['code'] ?? '200') === '200' ? self::update_intervall() : HOUR_IN_SECONDS; // bei Fehlern (z. B. Repo nicht erreichbar) selten wiederholen
        update_option('ms_upd_naechste', time() + $abstand, false);
        return isset($t->response[$key]) ? (string)$t->response[$key]->new_version : '';
    }

    /** Nur im Admin: Abstand um? Dann nachsehen (ein Optionswert pro Aufruf, im Frontend läuft nichts). Hält die Kette der Hintergrundläufe am Leben. */
    static function update_admin() {
        if (!current_user_can('update_plugins') || (defined('DOING_AJAX') && DOING_AJAX)) return;
        self::update_nachsehen(false);
        if (!wp_next_scheduled('ms_update_check')) wp_schedule_single_event(time() + max(60, self::update_intervall()), 'ms_update_check');
    }

    /** Hintergrundlauf: nachsehen, bei neuer Version und eingeschalteten Auto-Updates nur dieses Plugin einspielen lassen, nächsten Lauf planen. */
    static function update_cron() {
        $neu = self::update_nachsehen(true); $key = plugin_basename(__FILE__);
        if ($neu !== '' && in_array($key, (array)get_site_option('auto_update_plugins', []), true) && function_exists('wp_maybe_auto_update')) {
            $nur = function ($u, $i) use ($key) { return is_object($i) && (string)($i->plugin ?? '') === $key; };
            add_filter('auto_update_plugin', $nur, 99999, 2); wp_maybe_auto_update(); remove_filter('auto_update_plugin', $nur, 99999);
        }
        $st = (array)get_option('ms_update_status', []);
        wp_schedule_single_event(time() + max(60, ($st['code'] ?? '200') === '200' ? self::update_intervall() : HOUR_IN_SECONDS), 'ms_update_check');
    }

    /** Steht in der update-JSON eine SHA-256-Summe, wird das ZIP vor dem Einspielen damit geprüft; bei Abweichung wird nichts installiert. Nur für unser ZIP. */
    static function update_summe_pruefen($reply, $package) {
        if ($reply !== false || !is_string($package) || strpos($package, self::UPDATE_DIR) !== 0) return $reply;
        $m = get_transient('ms_update_json');
        $h = is_array($m) ? strtolower((string)($m['sha256'] ?? '')) : '';
        if (!preg_match('/^[a-f0-9]{64}$/', $h)) return $reply;
        if (!function_exists('download_url')) require_once ABSPATH . 'wp-admin/includes/file.php';
        $file = download_url($package, 300);
        if (is_wp_error($file)) return $file;
        if (!hash_equals($h, (string)hash_file('sha256', $file))) { @unlink($file); return new WP_Error('ms_summe', 'Prüfsumme des Updates stimmt nicht. Es wurde nichts installiert.'); }
        return $file;
    }

    /** Meldet WordPress eine neuere Version aus update.json im GitHub-Repo; das ZIP muss aus diesem Repo stammen. */
    static function update_pruefen($t) {
        if (!is_object($t) || empty($t->checked)) return $t;
        if (isset($_GET['force-check'])) delete_transient('ms_update_json');
        $m = get_transient('ms_update_json');
        if ($m === false) {
            $r = wp_remote_get(self::UPDATE_JSON . '?t=' . time(), ['timeout' => 8]);
            $code = is_wp_error($r) ? $r->get_error_message() : wp_remote_retrieve_response_code($r);
            $m = (!is_wp_error($r) && $code === 200) ? json_decode((string)wp_remote_retrieve_body($r), true) : [];
            update_option('ms_update_status', ['ts' => time(), 'code' => (string)$code, 'version' => is_array($m) ? (string)($m['version'] ?? '') : ''], false);
            self::update_merken(is_array($m) ? (string)($m['version'] ?? '') : '');
            set_transient('ms_update_json', is_array($m) ? $m : [], $m ? max(60, self::update_intervall()) : 5 * MINUTE_IN_SECONDS);
        }
        $v = (string)($m['version'] ?? ''); $zip = (string)($m['zip'] ?? '');
        $key = plugin_basename(__FILE__);
        if ($v === '' || strpos($zip, self::UPDATE_DIR) !== 0) { // Quelle nicht erreichbar: trotzdem als „kein Update“ melden, damit WordPress den Schalter „Automatische Updates“ anbietet
            $t->no_update[$key] = (object)['id' => 'github.com/Aleeeb/schlanke-amazon-box-/statistik', 'slug' => 'mini-statistik', 'plugin' => $key, 'new_version' => self::VERSION, 'package' => '', 'url' => self::UPDATE_REPO];
            return $t;
        }
        $e = (object)['id' => 'github.com/Aleeeb/schlanke-amazon-box-/statistik', 'slug' => 'mini-statistik', 'plugin' => $key, 'new_version' => $v, 'package' => $zip, 'url' => self::UPDATE_REPO];
        if (version_compare($v, self::VERSION, '<=')) $t->no_update[$key] = $e; else $t->response[$key] = $e;
        return $t;
    }

    static function table() { global $wpdb; return $wpdb->prefix . 'mini_statistik'; }
    static function table_ga() { global $wpdb; return $wpdb->prefix . 'mini_statistik_ga'; }
    static function table_dntlive() { global $wpdb; return $wpdb->prefix . 'mini_statistik_dntlive'; } // 0.67.22: anonyme Echtzeit-Einträge, nur 48 Stunden
    static function table_dnt() { global $wpdb; return $wpdb->prefix . 'mini_statistik_dnt'; } // 0.67.21: Do-Not-Track-Besuche und -Klicks, nur anonyme Tagessummen
    static function table_bs() { global $wpdb; return $wpdb->prefix . 'mini_statistik_bs'; } // Roboter-Besuche mit Nummer

    static function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $t = self::table();
        dbDelta("CREATE TABLE $t (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            day DATE NOT NULL,
            ts DATETIME NOT NULL,
            kind VARCHAR(5) NOT NULL DEFAULT 'view',
            site VARCHAR(100) NOT NULL,
            path VARCHAR(255) NOT NULL,
            visitor CHAR(16) NOT NULL,
            ref VARCHAR(100) NOT NULL DEFAULT '',
            device VARCHAR(10) NOT NULL DEFAULT '',
            cc CHAR(2) NOT NULL DEFAULT '',
            target VARCHAR(100) NOT NULL DEFAULT '',
            label VARCHAR(80) NOT NULL DEFAULT '',
            item VARCHAR(20) NOT NULL DEFAULT '',
            img VARCHAR(500) NOT NULL DEFAULT '',
            pn VARCHAR(100) NOT NULL DEFAULT '',
            via VARCHAR(3) NOT NULL DEFAULT '',
            secs SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            scroll TINYINT UNSIGNED NOT NULL DEFAULT 0,
            hum TINYINT UNSIGNED NOT NULL DEFAULT 0,
            ipc CHAR(2) NOT NULL DEFAULT '',
            br VARCHAR(10) NOT NULL DEFAULT '',
            os VARCHAR(10) NOT NULL DEFAULT '',
            lg CHAR(2) NOT NULL DEFAULT '',
            wb TINYINT UNSIGNED NOT NULL DEFAULT 0,
            utm VARCHAR(160) NOT NULL DEFAULT '',
            ld SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            lc SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            cl SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            ip SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            tt SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            fc SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            kb SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            rq SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            cn TINYINT UNSIGNED NOT NULL DEFAULT 0,
            je TINYINT UNSIGNED NOT NULL DEFAULT 0,
            pf TINYINT UNSIGNED NOT NULL DEFAULT 0,
            rf TINYINT UNSIGNED NOT NULL DEFAULT 0,
            hr VARCHAR(200) NOT NULL DEFAULT '',
            bs BIGINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY day_site (day, site),
            KEY ts (ts),
            KEY vis (visitor, day),
            KEY bs (bs)
        ) {$wpdb->get_charset_collate()};");
        $g = self::table_ga();
        dbDelta("CREATE TABLE $g (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            day DATE NOT NULL,
            site VARCHAR(100) NOT NULL,
            path VARCHAR(255) NOT NULL DEFAULT '',
            views INT UNSIGNED NOT NULL DEFAULT 0,
            users INT UNSIGNED NOT NULL DEFAULT 0,
            secs INT UNSIGNED NOT NULL DEFAULT 0,
            to_day DATE NULL DEFAULT NULL,
            dim VARCHAR(12) NOT NULL DEFAULT '',
            val VARCHAR(120) NOT NULL DEFAULT '',
            PRIMARY KEY (id),
            KEY site_day (site, day),
            KEY site_dim (site, dim)
        ) {$wpdb->get_charset_collate()};");
        // Roboter-Besuche: jeder Besuch eines Roboters bekommt eine eigene Nummer (id) und eine laufende Nummer je Roboter (nr).
        // Ohne IP und ohne Besucherkennung: ein Besuch = derselbe Roboter auf derselben Website ohne Pause über 30 Minuten.
        // 0.67.21: Do-Not-Track: nur Summen je Tag, Seite und Ziel. Keine Kennung, keine Uhrzeit, kein Verlauf, kein Browser, keine Herkunft.
        $dn = self::table_dnt();
        dbDelta("CREATE TABLE $dn (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            day DATE NOT NULL,
            k CHAR(32) NOT NULL,
            kind CHAR(1) NOT NULL DEFAULT 'v',
            site VARCHAR(100) NOT NULL,
            path VARCHAR(255) NOT NULL DEFAULT '',
            target VARCHAR(100) NOT NULL DEFAULT '',
            item VARCHAR(20) NOT NULL DEFAULT '',
            n INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY dk (day, k),
            KEY day_site (day, site)
        ) {$wpdb->get_charset_collate()};");
        // 0.67.22: Echtzeit für Do Not Track: ein Eintrag je Aufruf/Klick mit Minute, Seite, Herkunftsdomain und Linkziel. Ohne Kennung, IP, Gerät, Land: einzelne Einträge lassen sich nicht zu einer Person verknüpfen. Werden nach 48 Stunden gelöscht.
        $dl = self::table_dntlive();
        dbDelta("CREATE TABLE $dl (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            ts DATETIME NOT NULL,
            kind CHAR(1) NOT NULL DEFAULT 'v',
            site VARCHAR(100) NOT NULL,
            path VARCHAR(255) NOT NULL DEFAULT '',
            ref VARCHAR(100) NOT NULL DEFAULT '',
            target VARCHAR(100) NOT NULL DEFAULT '',
            item VARCHAR(20) NOT NULL DEFAULT '',
            PRIMARY KEY (id),
            KEY ts_site (ts, site)
        ) {$wpdb->get_charset_collate()};");
        $b = self::table_bs();
        dbDelta("CREATE TABLE $b (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            nr INT UNSIGNED NOT NULL DEFAULT 0,
            site VARCHAR(100) NOT NULL,
            label VARCHAR(80) NOT NULL,
            typ VARCHAR(30) NOT NULL DEFAULT '',
            ua VARCHAR(100) NOT NULL DEFAULT '',
            t0 DATETIME NOT NULL,
            t1 DATETIME NOT NULL,
            p_in VARCHAR(255) NOT NULL DEFAULT '',
            p_out VARCHAR(255) NOT NULL DEFAULT '',
            hits INT UNSIGNED NOT NULL DEFAULT 0,
            js SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            mv TINYINT UNSIGNED NOT NULL DEFAULT 0,
            sc TINYINT UNSIGNED NOT NULL DEFAULT 0,
            cl SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            ct VARCHAR(100) NOT NULL DEFAULT '',
            secs INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY lab (label, site, t1),
            KEY t0 (t0)
        ) {$wpdb->get_charset_collate()};");
        AB1_Weiterlesen::aktivieren();
        Mini_Statistik_Heatmap::tabelle_anlegen(); // gleiche Tabelle wie Affiliate Help: bestehende Daten bleiben
        Mini_Statistik_Heatmap_Plus::tabelle_anlegen(); Mini_Statistik_Replay::tabelle_anlegen(); // 0.64
        if (!wp_next_scheduled('mini_statistik_cleanup')) wp_schedule_event(time() + 3600, 'daily', 'mini_statistik_cleanup');
        if (!wp_next_scheduled('ms_status_mail')) wp_schedule_event(time() + 7200, 'daily', 'ms_status_mail');
        if (!wp_next_scheduled('ms_status_alarm')) wp_schedule_event(time() + 1800, 'hourly', 'ms_status_alarm');
    }

    /** 0.64.3: gespeicherte Popup-Sperre von 7 Tagen (alter Standard) auf 30 Tage heben; eigene andere Werte bleiben. Gibt zurück, ob geändert wurde. */
    static function popup_tage_migrieren() {
        $wl = get_option('ab1_wl_opt');
        if (!is_array($wl) || !isset($wl['pop_tage']) || (int)$wl['pop_tage'] !== 7) return false;
        $wl['pop_tage'] = 30; update_option('ab1_wl_opt', $wl);
        return true;
    }

    static function maybe_upgrade() {
        if (get_option('mini_statistik_db') !== self::DB_VERSION) {
            self::activate();
            global $wpdb; $t = self::table();
            // einmalig: bisherige Zeilen von Besuchern mit Bewegungssignal als „Mensch“ markieren (hum = 1)
            if ($wpdb->get_var("SHOW COLUMNS FROM $t LIKE 'hum'")) $wpdb->query("UPDATE $t a JOIN (SELECT DISTINCT site, day, visitor FROM $t WHERE kind='human') h ON h.site=a.site AND h.day=a.day AND h.visitor=a.visitor SET a.hum=1 WHERE a.hum=0 AND a.kind<>'robot'");
            $wpdb->query("UPDATE $t SET target='Nicht eingeordnet' WHERE kind='robot' AND target='Unbekannt'");
            // 0.61: Zusatz „(nicht in der Liste)“ aus Roboter-Namen entfernen
            $wpdb->query("UPDATE $t SET label=REPLACE(label,' (nicht in der Liste)','') WHERE kind='robot' AND label LIKE '% (nicht in der Liste)'");
            $b_ = self::table_bs(); if ($wpdb->get_var("SHOW TABLES LIKE '" . esc_sql($b_) . "'")) $wpdb->query("UPDATE $b_ SET label=REPLACE(label,' (nicht in der Liste)','') WHERE label LIKE '% (nicht in der Liste)'");
            // 0.64.3: Popup-Sperre war 7 Tage (alter Standard) -> 30 Tage. Eigene, andere Werte bleiben.
            self::popup_tage_migrieren();
            if (get_option('ms_ipc_since') === false) update_option('ms_ipc_since', gmdate('Y-m-d H:i:s'), false); // ab hier gibt es Länder für Roboter
            update_option('mini_statistik_db', self::DB_VERSION, false);
        }
    }

    static function cleanup() {
        global $wpdb;
        $wpdb->query($wpdb->prepare('DELETE FROM ' . self::table_dntlive() . ' WHERE ts < %s', gmdate('Y-m-d H:i:s', time() - 48 * 3600))); // Echtzeit-Einträge Do Not Track: immer nach 48 Std. weg
        $keep = (int)self::opts()['keep_days'];
        if ($keep < 1) return; // 0 = nichts löschen
        $wpdb->query($wpdb->prepare('DELETE FROM ' . self::table() . ' WHERE day < %s', gmdate('Y-m-d', time() - $keep * 86400)));
        $wpdb->query($wpdb->prepare('DELETE FROM ' . self::table_dnt() . ' WHERE day < %s', gmdate('Y-m-d', time() - $keep * 86400)));
    }

    // ---------- Zählskript (alle Seiten) ----------
    /** 0.67.19: angemeldete Benutzer markieren ihr Gerät; Besuche von diesem Gerät zählen auch aus dem Cache nicht */
    static function eigenes_geraet() {
        if (is_user_logged_in()) echo '<script>try{localStorage.setItem("ms_off","1")}catch(e){}</script>';
    }
    static function print_script() {
        $o = self::opts();
        $why = $o['mode'] === 'off' ? 'aus' : (is_admin() ? 'admin' : (is_user_logged_in() ? 'angemeldet' : ((is_preview() || is_customize_preview()) ? 'vorschau' : (($o['mode'] === 'client' && !$o['hub_url']) ? 'keine-zentrale' : 'ok'))));
        echo "\n<!-- mini-statistik " . self::VERSION . " {$o['mode']}" . (self::stores($o) && $o['mode'] === 'client' ? '+lokal' : '') . " {$why} -->\n";
        if ($why === 'angemeldet') echo '<script>try{localStorage.setItem("ms_off","1")}catch(e){}</script>' . "\n"; // eigenes Gerät markieren: Besuche ohne Anmeldung zählen dann auch nicht
        if ($why !== 'ok') return;
        // ?rest_route= funktioniert unabhängig von den Permalink-Einstellungen
        if ($o['mode'] === 'hub') $endpoint = home_url('/?rest_route=/mini-statistik/v1/hit');
        else $endpoint = trailingslashit($o['hub_url']) . '?rest_route=/mini-statistik/v1/hit';
        if ($o['mode'] === 'client' && !$o['hub_url']) return;
        $e2 = '';
        if ($o['mode'] === 'client' && self::stores($o)) { $e2 = $endpoint; $endpoint = home_url('/?rest_route=/mini-statistik/v1/hit'); } // erst hier speichern, zusätzlich an die Zentrale
        $site = wp_parse_url(home_url(), PHP_URL_HOST);
        $key = $o['site_key'];
        if ($o['mode'] === 'hub' && $key === '') $key = self::allowed_sites()[preg_replace('/^www\./', '', strtolower($site))] ?? '';
        $payload = ['e' => $endpoint, 's' => $site, 'k' => $key];
        if ($e2 !== '') $payload['e2'] = $e2;
        $heat = Mini_Statistik_Heatmap::aktiv();
        if ($heat) $payload['hm'] = Mini_Statistik_Heatmap::endpunkt(); // Heatmap: immer an die eigene Seite (Zähler bleiben auf jeder Website)
        if ($heat) $payload['hp'] = Mini_Statistik_Heatmap_Plus::endpunkt(); // 0.64: Überschriften, Produktstellen, Elemente
        $rpl = Mini_Statistik_Replay::payload(); if ($rpl) $payload['rp'] = $rpl; // 0.64 Pro: Sitzungs-Wiedergabe (nur ein Teil der Aufrufe)
        if (is_404()) { $payload['n4'] = 1; $nq = [];
            foreach (['p', 'page_id', 'attachment_id', 'cat', 'tag', 'author', 'm', 'year', 'monthnum', 'name', 'pagename', 'post_type'] as $qk) { if (isset($_GET[$qk]) && is_scalar($_GET[$qk]) && preg_match('/^[A-Za-z0-9_\-]{1,40}$/', (string)$_GET[$qk])) $nq[] = $qk . '=' . $_GET[$qk]; }
            if ($nq) $payload['nq'] = implode('&', array_slice($nq, 0, 3)); }
        if (is_search()) { $payload['q'] = mb_substr((string)get_search_query(false), 0, 100); $payload['f'] = (int)$GLOBALS['wp_query']->found_posts; }
        // Roboter ohne JavaScript sieht nur der Server: Zugriff vermerken (je Roboter und Seite höchstens alle 10 Minuten; der Seitenaufbau wartet nicht darauf)
        $ua_ = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (($sa_ = self::signed_agent()) !== '') { $ua_ = $sa_; } // KI-Agent im echten Browser: als Roboter vermerken (Seite nicht aus dem Cache)
        if (self::is_bot($ua_) && !is_404() && ($bi = self::bot_info($ua_))) {
            $rp = substr(wp_parse_url('http://x' . (string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/', 0, 255);
            $tk = 'ms_rb_' . md5($bi[0] . $rp);
            if (get_transient($tk) === false) {
                set_transient($tk, 1, 600);
                if (self::stores($o)) self::note_robot(preg_replace('/^www\./', '', strtolower($site)), $rp, $ua_, 'srv');
                if ($o['mode'] !== 'hub') wp_remote_post($e2 !== '' ? $e2 : $endpoint, ['blocking' => false, 'timeout' => 0.5, 'headers' => ['Content-Type' => 'text/plain'], 'body' => wp_json_encode(['t' => 'r', 's' => $site, 'k' => $key, 'p' => $rp, 'u' => $ua_])]);
            }
        }
        ?>
<script>(function(){var c=<?php echo wp_json_encode($payload); ?>;if(navigator.doNotTrack==="1"||window.doNotTrack==="1"){/* Do Not Track (0.67.21): nur zählen, nicht verfolgen. Kein Cookie, kein Speicher im Browser, keine Kennung, keine Zeit, kein Verlauf; gesendet werden nur Seitenpfad bzw. Linkziel. Heatmap, Wiedergabe und alle übrigen Messungen bleiben aus. */
if(c.n4)return;var dv=0,dt=["pointermove","pointerdown","touchstart","keydown","wheel"],dp=function(o){try{o.s=c.s;o.k=c.k;var b=new Blob([JSON.stringify(o)],{type:"text/plain"});tx(c.e,b);if(c.e2)tx(c.e2,b);}catch(e){}};
var dh=function(e){if(dv||!e.isTrusted)return;dv=1;dt.forEach(function(n){removeEventListener(n,dh,true);});dp({t:"n",p:location.pathname,r:document.referrer});};
dt.forEach(function(n){addEventListener(n,dh,{capture:true,passive:true});});
var dc=function(e){var a=e.target&&e.target.closest?e.target.closest("a[href]"):null;if(!a||!a.hostname||a.hostname===location.hostname||!e.isTrusted)return;var p=a.pathname||"",m,i="";
if(/amazon|amzn/i.test(a.hostname)){m=p.match(/\/(?:dp|gp\/product|gp\/aw\/d|exec\/obidos\/ASIN|ASIN)\/([A-Z0-9]{10})/i);i=m?m[1].toUpperCase():"";}
else if(/ebay\./i.test(a.hostname)){m=p.match(/\/itm\/(?:[^\/]*\/)?(\d{9,})/)||(a.search||"").match(/[?&]item=(\d{9,})/);i=m?m[1]:"";}
dh(e);dp({t:"nc",p:location.pathname,to:a.hostname,i:i});};
document.addEventListener("click",dc,true);document.addEventListener("auxclick",dc,true);return;}
try{if(localStorage.getItem("ms_off"))return;}catch(e){}
function tx(u,b){try{if(!(navigator.sendBeacon&&navigator.sendBeacon(u,b)))fetch(u,{method:"POST",body:b,keepalive:true,mode:"no-cors"});}catch(e){}}
function send(d){d.s=c.s;d.k=c.k;d.p=location.pathname;try{var b=new Blob([JSON.stringify(d)],{type:"text/plain"});tx(c.e,b);if(c.e2)tx(c.e2,b);}catch(e){}}
var tz="";try{tz=Intl.DateTimeFormat().resolvedOptions().timeZone||"";}catch(e){}
var wd=0;try{wd=(navigator.webdriver===true||/HeadlessChrome|PhantomJS/i.test(navigator.userAgent)||!navigator.languages||!navigator.languages.length)?1:0;}catch(e){}
var sq=c.q||"";if(!sq){try{sq=new URLSearchParams(location.search).get("s")||"";}catch(e){}}
var um="";try{var up=new URLSearchParams(location.search);um=["utm_source","utm_medium","utm_campaign","utm_content","utm_term"].map(function(k){return (up.get(k)||"").replace(/\|/g," ").slice(0,40);}).join("|");if(um==="||||")um="";}catch(e){}
var cls=0,cw=0,cs=0,cl0=0,inp=0,fcp=0,jn=0,rn=0,ec=0;
try{new PerformanceObserver(function(l){l.getEntries().forEach(function(e){if(e.hadRecentInput)return;var t=e.startTime;if(cw&&t-cl0<1000&&t-cs<5000){cw+=e.value;}else{cw=e.value;cs=t;}cl0=t;if(cw>cls)cls=cw;});}).observe({type:"layout-shift",buffered:true});}catch(e){}
try{new PerformanceObserver(function(l){l.getEntries().forEach(function(e){if(e.interactionId&&e.duration>inp)inp=Math.round(e.duration);});}).observe({type:"event",durationThreshold:40,buffered:true});}catch(e){}
try{new PerformanceObserver(function(l){l.getEntries().forEach(function(e){if(e.name==="first-contentful-paint")fcp=Math.round(e.startTime);});}).observe({type:"paint",buffered:true});}catch(e){}
function ps(u){try{var a=new URL(u,location.href);return(a.host===location.host?"":a.host)+a.pathname;}catch(x){return "";}}
function ev(k,x){if(ec>=3)return;ec++;send({t:"e",ek:k,x:String(x).slice(0,120)});}
function rc(t){var u=t.src||t.href||"",g=t.tagName.toLowerCase();try{if(!u||new URL(u,location.href).origin!==location.origin)return;}catch(x){return;}setTimeout(function(){if(document.visibilityState==="hidden")return;fetch(u,{method:"HEAD",cache:"no-store",credentials:"omit"}).then(function(r){var s=r.status;if(s>=400&&s!==405&&s!==501){rn++;ev("r",g+" "+ps(u)+" "+s);}},function(){});},1500);}
addEventListener("error",function(e){var t=e.target;if(t&&t!==window&&t.tagName){if(/^(IMG|SCRIPT|LINK|IFRAME)$/.test(t.tagName))rc(t);return;}if(!e.lineno||/^(chrome|moz|safari-web)-extension:/.test(e.filename||"")||/Could not establish connection|Receiving end does not exist|Script error|ResizeObserver loop/i.test(e.message||""))return;jn++;ev("j",(e.error&&e.error.name||"Error")+" @ "+ps(e.filename||"")+":"+(e.lineno||0));},true);
addEventListener("unhandledrejection",function(){jn++;ev("j","UnhandledRejection");});
function nv(){try{var n=performance.getEntriesByType("navigation")[0],r=performance.getEntriesByType("resource"),i,kb=n?n.transferSize||0:0;for(i=0;i<r.length;i++)kb+=r[i].transferSize||0;return{tt:n?Math.round(n.responseStart):0,kb:Math.round(kb/1024),rq:r.length+1};}catch(x){return{tt:0,kb:0,rq:0};}}
var lcp=0;try{new PerformanceObserver(function(l){var e=l.getEntries();if(e.length)lcp=Math.round(e[e.length-1].startTime);}).observe({type:"largest-contentful-paint",buffered:true});}catch(e){}
send({t:"v",ti:(document.title||"").slice(0,160),r:document.referrer,w:screen.width,z:tz,g:(navigator.language||""),a:wd,q:sq.slice(0,100),f:c.f,n4:c.n4||0,nq:c.nq||"",u:um.slice(0,160),vw:window.innerWidth||screen.width});
var hs=0,hev=["pointermove","pointerdown","touchstart","keydown","wheel"];function hu(e){if(hs||!e.isTrusted)return;hs=1;hev.forEach(function(n){removeEventListener(n,hu,true);});send({t:"h"});}
hev.forEach(function(n){addEventListener(n,hu,{capture:true,passive:true});});
var act=0,last=Date.now(),vis=!document.hidden,sc=0,pend=0,out=0;
function tick(){var n=Date.now();if(vis)act+=n-last;last=n;}
function scrolled(){var h=document.documentElement.scrollHeight||1,p=Math.round(100*((window.pageYOffset||0)+window.innerHeight)/h);if(p>sc)sc=Math.min(100,p);}
var ls=0;function lt(){try{var n=performance.getEntriesByType("navigation")[0];return n&&n.loadEventEnd>0?Math.round(n.loadEventEnd):0;}catch(e){return 0;}}
function flush(){tick();var s=Math.round(act/1000);if(s>=1){var d={t:"t",x:Math.min(s,1800),g:sc};if(!ls){ls=1;d.ld=lt();d.lc=lcp;var m=nv(),cn=(navigator.connection&&navigator.connection.effectiveType)||"";d.tt=m.tt;d.kb=m.kb;d.rq=m.rq;d.cl=Math.round(cls*1000);d.ip=inp;d.fc=fcp;d.je=jn;d.rf=rn;d.cn=cn==="3g"?2:cn==="4g"?3:/2g/.test(cn)?1:0;d.w=window.innerWidth||0;var mq=function(q){try{return matchMedia(q).matches?1:0}catch(e){return 0}};d.pf=mq("(prefers-color-scheme: dark)")+2*((window.devicePixelRatio||1)>=1.5?1:0)+4*mq("(orientation: landscape)")+8*mq("(prefers-reduced-motion: reduce)")+16*((navigator.connection&&navigator.connection.saveData)?1:0);}send(d);act=0;}}
addEventListener("scroll",scrolled,{passive:true});scrolled();
function back(){if(!pend)return;var d=Math.round((Date.now()-out)/1000);pend=0;if(d>=1&&d<=10800)send({t:"b",d:d});}
document.addEventListener("visibilitychange",function(){tick();vis=!document.hidden;last=Date.now();if(document.hidden)flush();else back();});
addEventListener("pageshow",function(e){if(e.persisted){last=Date.now();vis=!document.hidden;back();}});
addEventListener("pagehide",flush);
function item(a){var m,p=a.pathname||"";if(/amazon|amzn/i.test(a.hostname)){m=p.match(/\/(?:dp|gp\/product|gp\/aw\/d|exec\/obidos\/ASIN|ASIN)\/([A-Z0-9]{10})/i);return m?m[1].toUpperCase():"";}
if(/ebay\./i.test(a.hostname)){m=p.match(/\/itm\/(?:[^\/]*\/)?(\d{9,})/)||(a.search||"").match(/[?&]item=(\d{9,})/);return m?m[1]:"";}return "";}
function cl(s){return (s||"").replace(/\s+/g," ").trim();}
function gen(s){return s.length<4||/^(angebot|jetzt|zum |zur |bei |auf amazon|auf ebay|amazon$|ebay$|ansehen|kaufen|mehr|hier$|link|weiter|preis|produkt$)/i.test(s);}
function src(i){if(!i)return "";var c=[i.getAttribute("data-src"),i.getAttribute("data-lazy-src"),i.getAttribute("data-orig-file"),i.currentSrc,i.src,(i.getAttribute("data-srcset")||i.getAttribute("srcset")||"").split(/\s+/)[0]],k,s;for(k=0;k<c.length;k++){s=c[k]||"";if(s.indexOf("//")===0)s=location.protocol+s;if(/^https?:/i.test(s))return s.split("?")[0].slice(0,500);}return "";}
function ph(a){var e=a,k,s,h;for(k=0;k<8&&e;k++){s=e.previousElementSibling;while(s){if(/^H[1-6]$/.test(s.tagName))return cl(s.textContent);h=s.querySelectorAll?s.querySelectorAll("h2,h3,h4"):[];if(h.length)return cl(h[h.length-1].textContent);s=s.previousElementSibling;}e=e.parentElement;}return "";}
function bx(a){var e=a,n=0,h=(a.hostname.split(".").slice(-2,-1)[0]||"x");while(e.parentElement&&n<3){e=e.parentElement;n++;if(e.querySelectorAll('a[href*="'+h+'"]').length>4)return null;if(e.querySelector("img"))return e;}return null;}
function lc(td){var n=0,e=td.previousElementSibling;while(e){n+=e.colSpan||1;e=e.previousElementSibling;}return n;}
function shop(h){return /amazon|amzn/i.test(h)?"a":/ebay\./i.test(h)?"e":"";}
function tbl(a){var td=a.closest("td,th"),t=td&&td.closest("table"),r,c,k,x,j,w,l,e,z;if(!t)return null;c=lc(td);r=td.parentElement.rowIndex;
for(k=r-1;k>=0&&k>=r-6;k--){x=t.rows[k];if(!x)continue;for(j=0;j<x.cells.length;j++){w=lc(x.cells[j]);if(c>=w&&c<w+(x.cells[j].colSpan||1)){l=x.cells[j].querySelectorAll("a[href]");for(e=0;e<l.length;e++){z=item(l[e]);if(z&&shop(l[e].hostname)===shop(a.hostname))return{it:z,i:l[e].querySelector("img")};}}}}return null;}
function tnm(a){var td=a.closest("td,th"),t=td&&td.closest("table"),c,r,k,x,j,w,s,z,o=a.querySelector("img")?[1,-1]:[-1,1];if(!t)return "";c=lc(td);r=td.parentElement.rowIndex;for(z=0;z<2;z++)for(k=1;k<=4;k++){x=t.rows[r+o[z]*k];if(!x)break;for(j=0;j<x.cells.length;j++){w=lc(x.cells[j]);if(c>=w&&c<w+(x.cells[j].colSpan||1)){if(x.cells[j].querySelector("img"))continue;s=cl(x.cells[j].textContent);if(s.length>=8&&!gen(s)&&/[A-Za-z\u00c4\u00d6\u00dc\u00e4\u00f6\u00fc\u00df]{4,}/.test(s))return s;}}}return "";}
function box1(a){var e=a,k,l,j,z,seen,sh=shop(a.hostname);for(k=0;k<7&&e.parentElement;k++){e=e.parentElement;l=e.querySelectorAll("a[href]");seen={};var n=0,hit=null;for(j=0;j<l.length;j++){if(l[j]===a||shop(l[j].hostname)!==sh)continue;z=item(l[j]);if(z&&!seen[z]){seen[z]=1;n++;if(!hit||l[j].querySelector("img"))hit={it:z,i:l[j].querySelector("img")};}}if(n===1)return hit;if(n>1)return null;}return null;}
function nb(a){var l=[].slice.call(document.querySelectorAll("a[href]")).filter(function(x){return shop(x.hostname)===shop(a.hostname)}),k=l.indexOf(a),j,z,e,n;if(k<0)return null;for(j=k-1;j>=0&&j>=k-2;j--){z=item(l[j]);if(z){e=a;for(n=0;n<5&&e.parentElement;n++){e=e.parentElement;if(e.contains(l[j]))return{it:z,i:l[j].querySelector("img")};}return null;}}return null;}
function click(e){var a=e.target&&e.target.closest?e.target.closest("a[href]"):null;if(!a||!a.hostname||a.hostname===location.hostname)return;
var it=item(a),i=a.querySelector("img"),via=i?"img":"txt",b,pn="",l=cl(a.getAttribute("aria-label")||a.textContent||(i&&i.alt)||a.title);
if(it||/amazon|amzn|ebay/i.test(a.hostname)){if(!it){var tt=tbl(a)||box1(a)||nb(a);if(tt){it=tt.it;if(!i)i=tt.i;}}b=bx(a);if(!i&&it)i=document.querySelector('a[href*="'+it+'"] img');if(!i&&b)i=b.querySelector("img");
pn=cl(i&&i.alt);if(gen(pn))pn=cl(a.title);if(gen(pn))pn=tnm(a);if(gen(pn)&&b){var hd=b.querySelector("h1,h2,h3,h4,h5,h6,figcaption")||b.querySelector("strong,b");pn=hd?cl(hd.textContent):"";}if(gen(pn))pn=ph(a);if(gen(l)===false&&gen(pn))pn=l;}
var sc=(/^(amzn\.to|a\.co)$/i.test(a.hostname)&&!item(a))?(a.pathname||"").replace(/^\//,"").split("/")[0].slice(0,12):"";
flush();send({t:"c",to:a.hostname,hp:it?"":(a.pathname||"").slice(0,200),sc:sc,l:l.slice(0,80),i:it,m:src(i),v:via,n:pn.slice(0,100)});pend=1;out=Date.now();}
document.addEventListener("click",click,true);document.addEventListener("auxclick",click,true);
<?php if ($heat) echo Mini_Statistik_Heatmap::skript() . Mini_Statistik_Heatmap_Plus::skript(); if ($rpl) echo Mini_Statistik_Replay::skript(); ?>})();</script>
        <?php
    }

    // ---------- Sammelstelle (Hub) ----------
    static function routes() {
        register_rest_route('mini-statistik/v1', '/hit', [
            'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => [__CLASS__, 'hit'],
        ]);
        register_rest_route('mini-statistik/v1', '/verlauf', [
            'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => [__CLASS__, 'verlauf_rest'],
        ]);
        register_rest_route('mini-statistik/v1', '/live', [
            'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => [__CLASS__, 'live_rest'],
        ]);
        register_rest_route('mini-statistik/v1', '/bericht', [
            'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => [__CLASS__, 'bericht'],
        ]);
    }

    /** Diese Installation speichert Zahlen: die Zentrale, oder eine Seite mit „Eigene Daten“ */
    static function stores($o = null) {
        $o = $o ?: self::opts();
        return $o['mode'] === 'hub' || ($o['mode'] === 'client' && !empty($o['local']) && (string)$o['site_key'] !== '');
    }

    static function own_host() { return preg_replace('/^www\./', '', strtolower((string)wp_parse_url(home_url(), PHP_URL_HOST))); }

    static function allowed_sites() {
        $out = [];
        $o_ = self::opts();
        if ($o_['mode'] === 'client' && self::stores($o_)) return [self::own_host() => (string)$o_['site_key']]; // Seite mit eigenen Daten kennt nur sich selbst
        foreach (preg_split('/\R/', self::opts()['sites']) as $line) {
            $p = array_map('trim', explode('|', $line));
            if (count($p) === 2 && $p[0] !== '' && $p[1] !== '') $out[preg_replace('/^www\./', '', strtolower($p[0]))] = $p[1];
        }
        return $out;
    }

    // Kurzlinks (amzn.to/xxxx) enthalten keine Produktnummer: die Zentrale liest einmal die Weiterleitung und merkt sich die ASIN (Partner-ID und Query werden nie gespeichert)
    static function resolve_short($host, $code) {
        $k = 'ms_sc_' . md5($host . '/' . $code);
        $c = get_transient($k);
        if ($c !== false) return (string)$c;
        $asin = '';
        $r = wp_remote_head('https://' . $host . '/' . $code, ['redirection' => 0, 'timeout' => 4, 'user-agent' => 'Mozilla/5.0 (compatible; MiniStatistik)']);
        if (!is_wp_error($r)) {
            $loc = (string)wp_remote_retrieve_header($r, 'location');
            if (preg_match('~/(?:dp|gp/product|gp/aw/d|exec/obidos/ASIN|ASIN)/([A-Z0-9]{10})~i', $loc, $m)) $asin = strtoupper($m[1]);
        }
        set_transient($k, $asin, $asin !== '' ? 90 * DAY_IN_SECONDS : HOUR_IN_SECONDS);
        return $asin;
    }

    /** 0.67.5: KI-Agenten mit echtem Browser (z. B. ChatGPT-Agent) tragen eine Chrome-Kennung, melden sich aber per Kopfzeile „Signature-Agent“ (Web Bot Auth). Gibt eine Roboter-Kennung zurück oder '' */
    static function signed_agent() {
        $h = (string)($_SERVER['HTTP_SIGNATURE_AGENT'] ?? '');
        if ($h === '') return '';
        if (preg_match('/chatgpt\.com|openai\.com/i', $h)) return 'ChatGPT-User bot (Signature-Agent)';
        if (preg_match('/perplexity/i', $h)) return 'PerplexityBot (Signature-Agent)';
        return 'Bot (Signature-Agent ' . substr(preg_replace('/[^A-Za-z0-9.:\/_-]/', '', $h), 0, 40) . ')';
    }

    static function is_bot($ua) {
        return $ua === '' || preg_match('/bot|crawl|spider|slurp|facebookexternalhit|preview|headless|python|curl|wget|monitor|lighthouse|gtmetrix|pingdom/i', $ua);
    }

    // Roboter erkennen: [Muster im User-Agent, Name, Art, Merkmal]; nur der User-Agent wird ausgewertet, nie eine IP
    static function bot_info($ua) {
        static $L = [
            ['/ki-agent-vermutet/i', 'KI-Agent (vermutet)', 'KI-Crawler', 'Normaler Browser, aber viele Seiten in kurzer Zeit ohne Maus, Touch oder Taste: sehr wahrscheinlich ein KI-Agent (z. B. ChatGPT-Agent, der keine Kopfzeile „Signature-Agent“ mitschickt). Geschätzt aus dem Verhalten, nicht bewiesen.'],
            ['/googlebot|google-inspectiontool|googleother|adsbot-google|mediapartners-google|apis-google|storebot-google/i', 'Google', 'Suchmaschine', 'Googlebot ruft Seiten und robots.txt ab; die echte Herkunft lässt sich nur per Rückwärts-DNS beweisen'],
            ['/google-extended|gemini-deep-research|google-cloudvertexbot/i', 'Google KI', 'KI-Crawler', 'Trainings- und KI-Abruf von Google'],
            ['/bingbot|bingpreview|msnbot/i', 'Bing', 'Suchmaschine', 'Microsoft-Suche, auch Grundlage von Copilot'],
            ['/duckduckbot|duckassistbot/i', 'DuckDuckGo', 'Suchmaschine', ''],
            ['/yandex/i', 'Yandex', 'Suchmaschine', ''], ['/baiduspider/i', 'Baidu', 'Suchmaschine', ''],
            ['/qwantbot|qwant-news/i', 'Qwant', 'Suchmaschine', 'Französische Suchmaschine'], ['/mojeekbot/i', 'Mojeek', 'Suchmaschine', 'Unabhängige Suchmaschine aus Großbritannien'],
            ['/seznambot/i', 'Seznam', 'Suchmaschine', 'Tschechische Suchmaschine'], ['/petalbot/i', 'Petal (Huawei)', 'Suchmaschine', 'Suche von Huawei'],
            ['/sogou/i', 'Sogou', 'Suchmaschine', 'Chinesische Suchmaschine'], ['/coccocbot/i', 'Cốc Cốc', 'Suchmaschine', 'Vietnamesische Suchmaschine'],
            ['/applebot/i', 'Apple', 'Suchmaschine', 'Siri/Spotlight-Suche'],
            ['/gptbot|oai-searchbot|chatgpt-user|openai/i', 'OpenAI (ChatGPT)', 'KI-Crawler', 'GPTBot sammelt Trainingsdaten, ChatGPT-User ruft Seiten auf Nutzerwunsch ab'],
            ['/claudebot|claude-web|claude-user|claude-searchbot|anthropic/i', 'Anthropic (Claude)', 'KI-Crawler', ''],
            ['/perplexity/i', 'Perplexity', 'KI-Crawler', ''],
            ['/bytespider|bytedance|tiktokspider/i', 'ByteDance', 'KI-Crawler', 'Sehr häufig und oft ohne Rücksicht auf robots.txt'],
            ['/ccbot/i', 'Common Crawl', 'KI-Crawler', 'Offenes Webarchiv, Grundlage vieler KI-Modelle'],
            ['/amazonbot/i', 'Amazon', 'KI-Crawler', 'Alexa/Amazon-KI'], ['/meta-externalagent|meta-externalfetcher|facebookbot/i', 'Meta', 'KI-Crawler', ''],
            ['/mistralai|cohere|diffbot|youbot|ai2bot|timpibot|petalbot|omgili|imagesift/i', 'Weitere KI-/Daten-Crawler', 'KI-Crawler', ''],
            ['/ahrefsbot|semrushbot|mj12bot|dotbot|dataforseo|serpstat|screaming frog|blexbot|seokicks|sistrix|barkrowler|rogerbot|seranking/i', 'SEO-Werkzeug', 'SEO-Tool', 'Wertet Links und Rankings für Dritte aus; für dich ohne Nutzen'],
            ['/facebookexternalhit|twitterbot|linkedinbot|pinterest|slackbot|whatsapp|telegrambot|discordbot|skypeuri|embedly|redditbot/i', 'Link-Vorschau', 'Social-Vorschau', 'Wird ausgelöst, wenn jemand deinen Link teilt: ein Hinweis auf geteilte Links'],
            ['/uptimerobot|pingdom|statuscake|site24x7|betterstack|monitor|nagios|zabbix|checkly|hetrix/i', 'Überwachung', 'Überwachung', 'Dienst, der regelmäßig prüft, ob deine Seite erreichbar und schnell ist'],
            ['/lighthouse|gtmetrix|pagespeed|webpagetest/i', 'Geschwindigkeitstest', 'Überwachung', 'Misst die Ladezeit deiner Seite'],
            ['/python|curl|wget|go-http|java\/|okhttp|libwww|scrapy|httpclient|node-fetch|axios|php\/|headlesschrome|phantomjs|puppeteer|playwright/i', 'Skript / Programm', 'Skript', 'Kein Browser: Programmierbibliothek oder Headless-Browser'],
            ['/bot|crawl|spider|slurp|preview/i', 'Sonstiger Roboter', 'Nicht eingeordnet', 'Nennt sich Bot/Crawler, ist aber keinem bekannten Dienst zuzuordnen'],
        ];
        if (trim($ua) === '') return ['Ohne Kennung', 'Nicht eingeordnet', 'Leerer User-Agent: fast immer ein Skript'];
        foreach ($L as $r) {
            if (!preg_match($r[0], $ua)) continue;
            $ua_ = preg_replace('~\+?\(?(?:https?://|www\.)[^\s;)]*~i', ' ', $ua); // Adressen nicht als Namen nehmen
            if ($r[2] === 'Nicht eingeordnet' && preg_match('/([A-Za-z][A-Za-z0-9_\-]*(?:bot|crawl[a-z]*|spider|slurp|preview)[A-Za-z0-9_\-]*|(?:bot|crawl[a-z]*|spider)[A-Za-z0-9_\-]+)/i', $ua_, $m)) {
                // Name aus der Kennung; viele Roboter nennen dort auch eine Info-Adresse
                $info = preg_match('~\+?(https?://[^\s;)]+)~i', $ua, $mu) ? ' Info-Adresse aus der Kennung: ' . mb_substr($mu[1], 0, 80) : '';
                return [mb_substr($m[1], 0, 40), 'Nicht eingeordnet', 'Nennt sich selbst Roboter, ist dem Plugin aber noch nicht bekannt (wer dahintersteht und wozu er Seiten liest, ist nicht eingeordnet).' . $info];
            }
            return [$r[1], $r[2], $r[3]];
        }
        return null;
    }

    // Roboter-Zugriff vermerken (nur Name, Art, Seite, gekürzter User-Agent; keine IP). $ua = User-Agent des Roboters
    static function note_robot($site, $path, $ua, $via) {
        global $wpdb;
        $i = self::bot_info($ua);
        if (!$i) return;
        $path = substr(wp_parse_url('http://x' . (string)$path, PHP_URL_PATH) ?: '/', 0, 255);
        $t = self::table();
        $site = substr($site, 0, 100);
        $bs = self::bot_session($site, $i, $ua, $path, $via === 'js');
        if ($via === 'js' && $wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE kind='robot' AND day=%s AND site=%s AND path=%s AND label=%s AND ts > %s LIMIT 1", gmdate('Y-m-d'), $site, $path, $i[0], gmdate('Y-m-d H:i:s', time() - 600)))) return; // schon serverseitig vermerkt (der Besuch weiß aber jetzt: JavaScript läuft)
        $wpdb->insert($t, ['day' => gmdate('Y-m-d'), 'ts' => gmdate('Y-m-d H:i:s'), 'kind' => 'robot', 'site' => $site, 'path' => $path, 'visitor' => '', 'label' => $i[0], 'target' => $i[1], 'pn' => mb_substr(wp_strip_all_tags($ua), 0, 100), 'via' => $via === 'js' ? 'js' : 'srv', 'bs' => $bs]);
    }

    // Roboter-Besuch finden oder neu anlegen. Gibt die Besuchsnummer (id) zurück.
    // Ein Besuch = derselbe Roboter (Name) auf derselben Website, bis er länger als 30 Minuten nichts mehr abruft.
    // Gespeichert werden weder IP noch Besucherkennung, deshalb ist das auch in der Pure-Fassung ohne Banner möglich.
    const BS_GAP = 1800;
    /** So lange darf ein neuer Aufruf auf das Bewegungssignal (Maus, Touch, Scrollen) warten, bevor er als „ohne Bewegung“ (vermutlich Roboter) gilt */
    const BEWEIS_SEKUNDEN = 60;
    /** 0.67.6: so viele Aufrufe ohne Bewegungssignal innerhalb von KI_FENSTER Sekunden gelten als „KI-Agent (vermutet)“ */
    const KI_MIN = 5;
    const KI_FENSTER = 600;
    /** Name der Gruppe „ohne Bewegung“ im Verlauf und in der Liste der Live-Karte */
    const GHOST = 'ohne Bewegung';
    static function bot_session($site, $info, $ua, $path, $js = false) {
        global $wpdb;
        $b = self::table_bs();
        static $ok = null;
        if ($ok === null) $ok = (bool)$wpdb->get_var("SHOW TABLES LIKE '" . esc_sql($b) . "'");
        if (!$ok) return 0;
        $now = gmdate('Y-m-d H:i:s');
        $id = (int)$wpdb->get_var($wpdb->prepare("SELECT id FROM $b WHERE label=%s AND site=%s AND t1 > %s ORDER BY id DESC LIMIT 1", $info[0], $site, gmdate('Y-m-d H:i:s', time() - self::BS_GAP)));
        if ($id) {
            $wpdb->query($wpdb->prepare("UPDATE $b SET t1=%s, p_out=%s, hits=hits+1, js=js+%d WHERE id=%d", $now, $path, $js ? 1 : 0, $id));
            return $id;
        }
        $nr = 1 + (int)$wpdb->get_var($wpdb->prepare("SELECT MAX(nr) FROM $b WHERE label=%s", $info[0]));
        $wpdb->insert($b, ['nr' => $nr, 'site' => $site, 'label' => mb_substr($info[0], 0, 80), 'typ' => mb_substr($info[1], 0, 30), 'ua' => mb_substr(wp_strip_all_tags($ua), 0, 100), 't0' => $now, 't1' => $now, 'p_in' => $path, 'p_out' => $path, 'hits' => 1, 'js' => $js ? 1 : 0]);
        return (int)$wpdb->insert_id;
    }

    // Was ein Roboter mit JavaScript auf der Seite tut (Bewegung, Scrollen, Verweildauer, Klicks): dem laufenden Besuch zuschreiben
    static function bot_event($site, $ua, $type, $d) {
        global $wpdb;
        $i = self::bot_info($ua);
        if (!$i) return;
        $b = self::table_bs();
        $id = (int)$wpdb->get_var($wpdb->prepare("SELECT id FROM $b WHERE label=%s AND site=%s AND t1 > %s ORDER BY id DESC LIMIT 1", $i[0], substr($site, 0, 100), gmdate('Y-m-d H:i:s', time() - self::BS_GAP)));
        if (!$id) return;
        if ($type === 'h') $wpdb->query($wpdb->prepare("UPDATE $b SET mv=1 WHERE id=%d", $id));
        elseif ($type === 't') $wpdb->query($wpdb->prepare("UPDATE $b SET sc=GREATEST(sc,%d), secs=secs+%d WHERE id=%d", max(0, min(100, (int)($d['g'] ?? 0))), max(0, min(1800, (int)($d['x'] ?? 0))), $id));
        elseif ($type === 'c') {
            $to = preg_replace('/^www\./', '', strtolower(preg_replace('/[^a-z0-9.\-]/i', '', (string)($d['to'] ?? ''))));
            $wpdb->query($wpdb->prepare("UPDATE $b SET cl=cl+1, ct=%s WHERE id=%d", substr($to, 0, 100), $id));
        }
    }

    // Browser und Betriebssystem nur als Familie (Name ohne Version); der User-Agent selbst wird nicht gespeichert
    static function ua_info($ua) {
        $br = 'Andere';
        foreach (['/Edg(e|A|iOS)?\//' => 'Edge', '/OPR\/|Opera/' => 'Opera', '/SamsungBrowser/' => 'Samsung', '/Firefox|FxiOS/' => 'Firefox', '/Brave/' => 'Brave', '/DuckDuckGo/' => 'DuckDuckGo', '/Chrome|CriOS|Chromium/' => 'Chrome', '/Safari/' => 'Safari'] as $re => $n) if (preg_match($re, $ua)) { $br = $n; break; }
        $os = 'Andere';
        foreach (['/iPhone|iPad|iPod/' => 'iOS', '/Android/' => 'Android', '/CrOS/' => 'ChromeOS', '/Windows/' => 'Windows', '/Macintosh|Mac OS X/' => 'macOS', '/Linux|X11/' => 'Linux'] as $re => $n) if (preg_match($re, $ua)) { $os = $n; break; }
        return [$br, $os];
    }

    static function visitor_salt() {
        $days = max(1, min(30, (int)self::opts()['salt_days']));
        $s = get_option('mini_statistik_salt');
        $age = is_array($s) ? (time() - strtotime($s['day'] . ' 00:00:00 UTC')) / 86400 : 999;
        if (!is_array($s) || $age >= $days) { // alter Zufallswert wird überschrieben, alte Kennungen sind danach nicht mehr rückrechenbar
            $s = ['day' => gmdate('Y-m-d'), 'salt' => wp_generate_password(32, true, true)];
            update_option('mini_statistik_salt', $s, false);
        }
        return $s['salt'];
    }

    static function hit(WP_REST_Request $req) {
        $none = new WP_REST_Response(null, 204);
        $o = self::opts();
        if (!self::stores($o)) return $none;
        if (!empty($_COOKIE) && function_exists('wp_validate_auth_cookie') && wp_validate_auth_cookie('', 'logged_in')) return $none; // 0.67.19: angemeldete Benutzer nie zählen (gleiche Domain)
        $d = json_decode($req->get_body(), true);
        if (!is_array($d)) return $none;
        $site = preg_replace('/^www\./', '', strtolower((string)($d['s'] ?? '')));
        $sites = self::allowed_sites();
        if (!isset($sites[$site]) || !hash_equals($sites[$site], (string)($d['k'] ?? ''))) return $none;
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (($sa_ = self::signed_agent()) !== '') $ua = $sa_; // 0.67.5: KI-Agent im echten Browser (Kopfzeile Signature-Agent am Zähl-Aufruf)
        if (($d['t'] ?? '') === 'r') { // Roboter-Meldung einer Sende-Seite (Server an Zentrale), User-Agent steckt in 'u'
            self::note_robot($site, (string)($d['p'] ?? '/'), substr((string)($d['u'] ?? ''), 0, 200), 'srv');
            return $none;
        }
        if (in_array(($d['t'] ?? ''), ['n', 'nc'], true)) { // 0.67.21: Do Not Track: nur anonyme Tagessumme. UA und IP werden hier weder gespeichert noch zu einer Kennung gemacht (der UA dient nur dazu, Roboter nicht mitzuzählen).
            if (!self::is_bot($ua)) self::dnt_count($site, (string)$d['t'], $d);
            return $none;
        }
        if (self::is_bot($ua)) {
            $bt = (string)($d['t'] ?? '');
            if ($bt === 'v') self::note_robot($site, (string)($d['p'] ?? '/'), $ua, 'js'); // Roboter mit JavaScript
            elseif (in_array($bt, ['t', 'h', 'c'], true)) self::bot_event($site, $ua, $bt, $d); // Zeit, Bewegung, Klick: zum Roboter-Besuch
            return $none;
        }
        $type = (string)($d['t'] ?? 'v');
        if (!in_array($type, ['v', 't', 'c', 'b', 'h', 'e'], true)) return $none;

        $ip = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
        $ip = trim(explode(',', $ip)[0]);
        // IP und UA nur als Hash mit regelmäßig wechselndem Zufallswert; die IP selbst wird nie gespeichert
        $visitor = substr(hash('sha256', self::visitor_salt() . '|' . $site . '|' . $ip . '|' . $ua), 0, 16);
        $path = substr(wp_parse_url('http://x' . (string)($d['p'] ?? '/'), PHP_URL_PATH) ?: '/', 0, 255); // ohne Query-String

        $row = ['day' => gmdate('Y-m-d'), 'ts' => gmdate('Y-m-d H:i:s'), 'site' => $site, 'path' => $path, 'visitor' => $visitor];
        if ($type === 'v') {
            $ref = '';
            $rh = wp_parse_url((string)($d['r'] ?? ''), PHP_URL_HOST);
            if ($rh) { $rh = strtolower(preg_replace('/^www\./', '', $rh)); if ($rh !== preg_replace('/^www\./', '', $site)) $ref = substr($rh, 0, 100); }
            $w = (int)($d['w'] ?? 0);
            [$ub, $uo] = self::ua_info($ua);
            $vw = (int)($d['vw'] ?? $w);
            $um = self::utm_clean((string)($d['u'] ?? ''));
            if ($ref === '' && $um !== '') { // kein Referrer (z. B. YouTube-App): Herkunft aus utm_source übernehmen
                $us = strtolower(trim((string)explode('|', $um)[0]));
                $us = preg_replace('/[^a-z0-9.\-]/', '', str_replace(' ', '-', $us));
                $bek = ['youtube' => 'youtube.com', 'yt' => 'youtube.com', 'pinterest' => 'pinterest.com', 'instagram' => 'instagram.com', 'facebook' => 'facebook.com', 'tiktok' => 'tiktok.com', 'reddit' => 'reddit.com', 'whatsapp' => 'whatsapp.com', 'twitter' => 'twitter.com', 'x' => 'x.com', 'linkedin' => 'linkedin.com', 'telegram' => 'telegram.org'];
                if ($us !== '') $ref = substr($bek[$us] ?? $us, 0, 100);
            }
            $row += ['br' => $ub, 'os' => $uo, 'lg' => preg_match('/^([a-z]{2})/i', (string)($d['g'] ?? ''), $lm) ? strtolower($lm[1]) : '', 'wb' => $vw <= 0 ? 0 : ($vw < 400 ? 1 : ($vw < 600 ? 2 : ($vw < 768 ? 3 : ($vw < 1024 ? 4 : ($vw < 1280 ? 5 : ($vw < 1536 ? 6 : 7)))))), 'utm' => $um];
            $row += ['kind' => 'view', 'ipc' => self::ip_country(), 'cc' => self::country(substr(preg_replace('/[^A-Za-z0-9_\/+\-]/', '', (string)($d['z'] ?? '')), 0, 60), substr((string)($d['g'] ?? ''), 0, 12)), 'via' => !empty($d['a']) ? 'bot' : '', 'ref' => $ref, 'device' => $w === 0 ? '' : ($w < 600 ? 'mobil' : ($w < 1024 ? 'tablet' : 'desktop'))];
        } elseif ($type === 'e') { // Fehlermeldung: nur Art, Datei ohne Query, Zeile; keine Texte, Adressen mit Query oder Zahlenreihen
            $txt = substr(preg_replace('/[^A-Za-z0-9_\-\.\/ @:]/', '', (string)($d['x'] ?? '')), 0, 120);
            $txt = preg_replace('/\d{6,}/', '#', $txt);
            if ($txt === '') return $none;
            $row += ['kind' => 'error', 'via' => (($d['ek'] ?? '') === 'r') ? 'res' : 'js', 'hr' => $txt];
        } elseif ($type === 'h') {
            $row += ['kind' => 'human'];
        } elseif ($type === 'b') {
            $row += ['kind' => 'back', 'secs' => max(0, min(10800, (int)($d['d'] ?? 0)))];
        } elseif ($type === 't') {
            $row += ['kind' => 'time', 'secs' => max(0, min(1800, (int)($d['x'] ?? 0))), 'scroll' => max(0, min(100, (int)($d['g'] ?? 0))), 'ld' => max(0, min(65000, (int)($d['ld'] ?? 0))), 'lc' => max(0, min(65000, (int)($d['lc'] ?? 0))), 'cl' => max(0, min(65000, (int)($d['cl'] ?? 0))), 'ip' => max(0, min(65000, (int)($d['ip'] ?? 0))), 'tt' => max(0, min(65000, (int)($d['tt'] ?? 0))), 'fc' => max(0, min(65000, (int)($d['fc'] ?? 0))), 'kb' => max(0, min(65000, (int)($d['kb'] ?? 0))), 'rq' => max(0, min(65000, (int)($d['rq'] ?? 0))), 'cn' => max(0, min(3, (int)($d['cn'] ?? 0))), 'je' => max(0, min(250, (int)($d['je'] ?? 0))), 'rf' => max(0, min(250, (int)($d['rf'] ?? 0))), 'pf' => max(0, min(31, (int)($d['pf'] ?? 0)))];
            $tw = (int)($d['w'] ?? 0); $row['device'] = $tw <= 0 ? '' : ($tw < 600 ? 'mobil' : ($tw < 1024 ? 'tablet' : 'desktop'));
        } else {
            $to = strtolower(preg_replace('/[^a-z0-9.\-]/i', '', (string)($d['to'] ?? '')));
            $to = preg_replace('/^www\./', '', $to);
            if ($to === '') return $none;
            $it = substr(preg_replace('/[^A-Za-z0-9]/', '', (string)($d['i'] ?? '')), 0, 20);
            $sc = substr(preg_replace('/[^A-Za-z0-9]/', '', (string)($d['sc'] ?? '')), 0, 12);
            if ($sc !== '' && ($to === 'amzn.to' || $to === 'a.co')) { $res = self::resolve_short($to, $sc); if ($res !== '') $it = $res; }
            $img = esc_url_raw((string)($d['m'] ?? ''), ['http', 'https']);
            $img = $img ? substr(strtok($img, '?'), 0, 500) : '';
            $hp = (string)strtok((string)($d['hp'] ?? ''), '?#'); $hp = ($it === '' && $sc === '' && $hp !== '' && $hp[0] === '/') ? substr(preg_replace('#[^A-Za-z0-9._~:/%+\-]#', '', $hp), 0, 200) : '';
            $row += ['hr' => $hp, 'kind' => 'click', 'target' => substr($to, 0, 100), 'label' => mb_substr(wp_strip_all_tags((string)($d['l'] ?? '')), 0, 80),
                'item' => $it, 'img' => $img, 'pn' => mb_substr(wp_strip_all_tags((string)($d['n'] ?? '')), 0, 100), 'via' => (($d['v'] ?? '') === 'img') ? 'img' : 'txt'];
        }
        global $wpdb;
        $t = self::table();
        // „Mensch“-Markierung: Bewegungssignal (h) heute schon gesehen? Dann bekommen auch spätere Zeilen hum = 1; kommt das Signal erst jetzt, werden die früheren Zeilen von heute nachgetragen
        $bot_flag = !empty($row['via']) && $row['via'] === 'bot';
        // 0.67.6: KI-Agent ohne Kopfzeile erkennen: viele Aufrufe desselben Browsers in kurzer Zeit, nie ein Bewegungssignal (Maus, Touch, Scrollen) -> als Roboter „KI-Agent (vermutet)“ zählen
        if ($type === 'v' && !$bot_flag) {
            $kt = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE visitor=%s AND day=%s AND site=%s AND kind='view' AND hum=0 AND ts > %s", $visitor, $row['day'], $site, gmdate('Y-m-d H:i:s', time() - self::KI_FENSTER)));
            if ($kt >= self::KI_MIN - 1 && !$wpdb->get_var($wpdb->prepare("SELECT 1 FROM $t WHERE visitor=%s AND day=%s AND kind='human' AND site=%s LIMIT 1", $visitor, $row['day'], $site))) {
                $row['via'] = 'bot'; $bot_flag = true;
                $kp = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT path FROM $t WHERE visitor=%s AND day=%s AND site=%s AND kind='view' AND hum=0 AND via<>'bot' AND ts > %s LIMIT 20", $visitor, $row['day'], $site, gmdate('Y-m-d H:i:s', time() - self::KI_FENSTER)));
                $wpdb->query($wpdb->prepare("UPDATE $t SET via='bot' WHERE visitor=%s AND day=%s AND site=%s AND kind='view' AND hum=0 AND ts > %s", $visitor, $row['day'], $site, gmdate('Y-m-d H:i:s', time() - self::KI_FENSTER)));
                $kp[] = $path;
                foreach (array_unique($kp) as $kp_) self::note_robot($site, (string)$kp_, 'KI-Agent-vermutet bot', 'js');
            } 
        }
        if ($type === 'h') {
            $row['hum'] = 1;
            $wpdb->query($wpdb->prepare("UPDATE $t SET hum=1, ipc='' WHERE visitor=%s AND day=%s AND site=%s AND hum=0", $visitor, $row['day'], $site));
        } elseif (!$bot_flag && $wpdb->get_var($wpdb->prepare("SELECT 1 FROM $t WHERE visitor=%s AND day=%s AND kind='human' AND site=%s LIMIT 1", $visitor, $row['day'], $site))) {
            $row['hum'] = 1; $row['ipc'] = '';
        }
        $wpdb->insert($t, $row);
        if ($type === 'v') { self::note_search_404($d, $row, $bot_flag); if (empty($d['n4'])) self::note_title($site, $path, (string)($d['ti'] ?? '')); }
        return $none;
    }

    /** Höchstzahl verschiedener Zeilen je Tag und Seite in der Do-Not-Track-Tabelle (Schutz vor Müll durch fremde Aufrufe) */
    const DNT_MAX_ZEILEN = 3000;
    const DNT_NAME = 'Do Not Track';

    /**
     * Do Not Track (0.67.21): zählt einen Aufruf („n“) oder einen Klick („nc“) als anonyme Tagessumme.
     * Gespeichert wird nur: Tag, Website, Seitenpfad (ohne Query) bzw. Linkziel (Host, Produktnummer) und die Anzahl.
     * Keine Uhrzeit, keine IP, keine Kennung, keine Herkunft, kein Browser, kein Gerät, kein Land: es lässt sich nichts verknüpfen.
     */
    static function dnt_count($site, $type, $d) {
        global $wpdb;
        $kind = $type === 'nc' ? 'c' : 'v';
        $path = substr(wp_parse_url('http://x' . (string)($d['p'] ?? '/'), PHP_URL_PATH) ?: '/', 0, 255);
        $to = $it = '';
        if ($kind === 'c') {
            $to = preg_replace('/^www\./', '', strtolower(preg_replace('/[^a-z0-9.\-]/i', '', (string)($d['to'] ?? ''))));
            if ($to === '') return;
            $it = substr(preg_replace('/[^A-Za-z0-9]/', '', (string)($d['i'] ?? '')), 0, 20);
            $to = substr($to, 0, 100);
        }
        $t = self::table_dnt();
        $day = gmdate('Y-m-d');
        $k = md5($site . '|' . $kind . '|' . $path . '|' . $to . '|' . $it);
        $exists = $wpdb->get_var($wpdb->prepare("SELECT 1 FROM $t WHERE day=%s AND k=%s LIMIT 1", $day, $k));
        if (!$exists) {
            $rows = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE day=%s AND site=%s", $day, $site));
            if ($rows >= self::DNT_MAX_ZEILEN) { // zu viele verschiedene Ziele: in einer Sammelzeile zusammenfassen
                $path = $kind === 'v' ? '(weitere)' : ''; $to = $kind === 'c' ? '(weitere)' : ''; $it = '';
                $k = md5($site . '|' . $kind . '|' . $path . '|' . $to . '|' . $it);
            }
        }
        $wpdb->query($wpdb->prepare("INSERT INTO $t (day, k, kind, site, path, target, item, n) VALUES (%s, %s, %s, %s, %s, %s, %s, 1) ON DUPLICATE KEY UPDATE n = n + 1", $day, $k, $kind, $site, $path, $to, $it));
        // 0.67.22: Echtzeit-Eintrag (Minute, Seite, Herkunftsdomain, Linkziel), ohne Kennung. Schutz vor Flut: höchstens 3000 Einträge je Seite und Stunde.
        $tl = self::table_dntlive();
        $since = gmdate('Y-m-d H:i:s', time() - 3600);
        if ((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $tl WHERE ts >= %s AND site = %s", $since, $site)) >= 3000) return;
        $ref = '';
        if ($kind === 'v') {
            $rh = wp_parse_url((string)($d['r'] ?? ''), PHP_URL_HOST);
            if ($rh) { $rh = strtolower(preg_replace('/^www\./', '', $rh)); if ($rh !== preg_replace('/^www\./', '', $site)) $ref = substr(preg_replace('/[^a-z0-9.\-]/', '', $rh), 0, 100); }
        }
        $wpdb->insert($tl, ['ts' => gmdate('Y-m-d H:i:00'), 'kind' => $kind, 'site' => $site, 'path' => $path, 'ref' => $ref, 'target' => $to, 'item' => $it]);
    }

    /** Karte „Do Not Track“ in der Übersicht: Aufrufe und Klicks von Besuchern mit eingeschaltetem „Do Not Track“, nur als Summen; mit Anteil an allen Aufrufen und Klicks */
    static function dnt_card($wd, $views, $partner_clicks) {
        global $wpdb;
        $t = self::table_dnt();
        $dv = (int)$wpdb->get_var("SELECT COALESCE(SUM(n),0) FROM $t WHERE kind='v' AND $wd");
        $by = ['Amazon' => 0, 'eBay' => 0, 'Sonstige' => 0];
        foreach ($wpdb->get_results("SELECT target, SUM(n) n FROM $t WHERE kind='c' AND $wd GROUP BY target") as $r) { $p = self::partner($r->target); if ($p !== 'Eigene Seiten') $by[$p] = ($by[$p] ?? 0) + (int)$r->n; }
        $dc = $by['Amazon'] + $by['eBay'];
        if ($dv + $dc + $by['Sonstige'] === 0) return '<div class="ms-card ms-dnt"><h2>Do Not Track</h2><p class="ms-note">Noch keine Aufrufe von Besuchern mit „Do Not Track“ im Zeitraum. Sie werden nur als Zahl gezählt (kein Cookie, keine Kennung, kein Verlauf) und hier und in der Grafik „Aufrufe pro Tag“ grau gezeigt.</p></div>';
        $all = $dv + $views; $pv = $all ? 100 * $dv / $all : 0;
        $ac = $dc + $partner_clicks; $pc = $ac ? 100 * $dc / $ac : 0;
        $o = '<div class="ms-card ms-dnt"><h2>Do Not Track <small>nur gezählt, nicht verfolgt</small></h2><div class="ms-kpis">';
        foreach ([
            [number_format_i18n($dv), 'Aufrufe mit „Do Not Track“'],
            [number_format_i18n($pv, 1) . ' %', 'Anteil an allen Aufrufen (' . number_format_i18n($all) . ')'],
            [number_format_i18n($dc), 'Klicks zu Amazon / eBay mit „Do Not Track“'],
            [$ac ? number_format_i18n($pc, 1) . ' %' : '–', 'Anteil an allen Klicks zu Amazon / eBay (' . number_format_i18n($ac) . ')'],
        ] as $k) $o .= '<div class="ms-kpi"><b>' . esc_html($k[0]) . '</b><span>' . esc_html($k[1]) . '</span></div>';
        $o .= '</div>';
        $o .= '<div class="ms-row"><span class="n">Aufrufe</span><div class="ms-bar"><i style="width:' . round($pv, 1) . '%;background:#9aa0a6"></i></div><span class="v">' . number_format_i18n($pv, 1) . '&nbsp;%</span></div>';
        if ($ac) $o .= '<div class="ms-row"><span class="n">Klicks</span><div class="ms-bar"><i style="width:' . round($pc, 1) . '%;background:#9aa0a6"></i></div><span class="v">' . number_format_i18n($pc, 1) . '&nbsp;%</span></div>';
        $top = $wpdb->get_results("SELECT site, path, SUM(n) n FROM $t WHERE kind='v' AND $wd GROUP BY site, path ORDER BY n DESC LIMIT 8");
        $sites_ = count(array_unique(array_map(fn($x) => $x->site, $top))) > 1;
        $rows = []; foreach ($top as $r) $rows[] = [self::pg_name($r->path, $r->site, $sites_), (int)$r->n];
        ob_start();
        if ($rows) self::bars('Meistbesuchte Seiten mit „Do Not Track“', $rows);
        $o .= ob_get_clean();
        $o .= '<p class="ms-note">Von diesen Besuchern wird nur gezählt, dass es einen Aufruf oder Klick gab: Tag, Seite und Linkziel, sonst nichts. Keine IP-Adresse, keine Kennung, kein Cookie, nichts im Browser, keine Uhrzeit, keine Herkunft, kein Gerät. Deshalb lässt sich nicht sehen, was dieselbe Person sonst getan hat, und Filter wirken auf diese Zahlen nicht. Wie bei den übrigen Zahlen sind Roboter herausgenommen und es zählt nur, wer Maus, Touch, Taste oder Scrollen benutzt hat.</p></div>';
        return $o;
    }

    // Interne Suche und 404-Seiten (nur aus dem Aufruf-Signal; ohne IP, ohne Cookie)
    static function note_search_404($d, $row, $bot) {
        global $wpdb;
        $t = self::table();
        $base = ['day' => $row['day'], 'ts' => $row['ts'], 'site' => $row['site'], 'path' => $row['path'], 'visitor' => $row['visitor'], 'via' => $bot ? 'bot' : '', 'cc' => $row['cc'], 'device' => $row['device']];
        $q = mb_strtolower(trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string)($d['q'] ?? '')))));
        if ($q !== '' && mb_strlen($q) >= 2 && strpos($q, '@') === false && !preg_match('/\d{6,}/', $q) && !preg_match('~https?:|www\.~', $q)) {
            $q = mb_substr($q, 0, 80);
            // Neuladen derselben Suche gilt nicht doppelt
            if (!$wpdb->get_var($wpdb->prepare("SELECT 1 FROM $t WHERE kind='srch' AND visitor=%s AND day=%s AND label=%s AND ts > %s LIMIT 1", $row['visitor'], $row['day'], $q, gmdate('Y-m-d H:i:s', time() - 120)))) {
                $f = isset($d['f']) && $d['f'] !== null && $d['f'] !== '' ? (string)max(0, min(99999, (int)$d['f'])) : '';
                $wpdb->insert($t, $base + ['kind' => 'srch', 'label' => $q, 'item' => $f, 'hum' => $row['hum'] ?? 0]);
            }
        }
        if (!empty($d['n4'])) {
            $rp = wp_parse_url((string)($d['r'] ?? ''));
            $from = !empty($rp['host']) ? strtolower(preg_replace('/^www\./', '', $rp['host'])) . ($rp['path'] ?? '') : '';
            $nq = preg_match('/^[A-Za-z0-9_=&\-]{1,140}$/', (string)($d['nq'] ?? '')) ? (string)$d['nq'] : '';
            if ($nq !== '') $base['path'] = mb_substr($base['path'] . '?' . $nq, 0, 250);
            $wpdb->insert($t, $base + ['kind' => 'e404', 'label' => mb_substr(preg_replace('#[^A-Za-z0-9._~:/%+\-]#', '', $from), 0, 80), 'hum' => $row['hum'] ?? 0]);
        }
    }


    /**
     * Land des Aufrufs aus dem Kopf, den Cloudflare (oder der Server) schon mitschickt. Keine Abfrage, keine IP-Speicherung, nur der Ländercode.
     * Er bleibt nur bei Aufrufen ohne Bewegungssignal stehen (vermutlich Roboter); sobald Maus, Touch oder Taste kommt, wird er wieder geleert.
     */
    static function ip_country() {
        foreach (['HTTP_CF_IPCOUNTRY', 'HTTP_X_COUNTRY_CODE', 'GEOIP_COUNTRY_CODE', 'HTTP_GEOIP_COUNTRY_CODE', 'HTTP_CLOUDFRONT_VIEWER_COUNTRY', 'HTTP_X_VERCEL_IP_COUNTRY'] as $k) {
            if (!empty($_SERVER[$k])) { $c = strtoupper(substr(trim((string)$_SERVER[$k]), 0, 2)); if (preg_match('/^[A-Z][A-Z0-9]$/', $c)) return $c; }
        }
        return self::geo_lookup();
    }

    /** Land aus der mitgelieferten Datei (DB-IP, CC BY 4.0) nach der IP des Aufrufs; reine Dateisuche (Binärsuche), nichts wird gespeichert */
    static function geo_lookup() {
        $ip = trim(explode(',', (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? ''))[0]);
        return self::geo_cc($ip, __DIR__ . '/geo');
    }
    static function geo_cc($ip, $dir) {
        $b = @inet_pton($ip);
        if ($b === false) return '';
        $v6 = strlen($b) === 16;
        if ($v6) { if (strncmp($b, "\0\0\0\0\0\0\0\0\0\0\xff\xff", 12) === 0) { $b = substr($b, 12); $v6 = false; } }
        $f = @fopen($dir . ($v6 ? '/ip6.bin' : '/ip4.bin'), 'rb');
        if (!$f) return '';
        $w = $v6 ? 8 : 4; $rec = $w + 2;
        $key = substr($b, 0, $w);
        $n = (int)(filesize($dir . ($v6 ? '/ip6.bin' : '/ip4.bin')) / $rec);
        $lo = 0; $hi = $n - 1; $cc = '';
        while ($lo <= $hi) {
            $mid = ($lo + $hi) >> 1;
            fseek($f, $mid * $rec);
            $r = fread($f, $rec);
            if (strlen($r) < $rec) break;
            if (strcmp(substr($r, 0, $w), $key) <= 0) { $cc = substr($r, $w, 2); $lo = $mid + 1; } else $hi = $mid - 1;
        }
        fclose($f);
        return preg_match('/^[A-Z]{2}$/', $cc) && $cc !== 'ZZ' ? $cc : '';
    }

    // ---------- Herkunftsland (ohne IP-Abfrage: aus Zeitzone und Browsersprache des Besuchers geschätzt) ----------
    static function country($tz, $lang) {
        static $map = null;
        if ($map === null) $map = [
            'Europe/Berlin'=>'DE','Europe/Busingen'=>'DE','Europe/Vienna'=>'AT','Europe/Zurich'=>'CH','Europe/Vaduz'=>'LI','Europe/Luxembourg'=>'LU','Europe/Amsterdam'=>'NL','Europe/Brussels'=>'BE','Europe/Paris'=>'FR','Europe/Madrid'=>'ES','Atlantic/Canary'=>'ES','Europe/Lisbon'=>'PT','Atlantic/Madeira'=>'PT','Atlantic/Azores'=>'PT','Europe/Rome'=>'IT','Europe/London'=>'GB','Europe/Dublin'=>'IE','Europe/Copenhagen'=>'DK','Europe/Stockholm'=>'SE','Europe/Oslo'=>'NO','Europe/Helsinki'=>'FI','Europe/Warsaw'=>'PL','Europe/Prague'=>'CZ','Europe/Bratislava'=>'SK','Europe/Budapest'=>'HU','Europe/Bucharest'=>'RO','Europe/Sofia'=>'BG','Europe/Athens'=>'GR','Europe/Zagreb'=>'HR','Europe/Ljubljana'=>'SI','Europe/Belgrade'=>'RS','Europe/Sarajevo'=>'BA','Europe/Skopje'=>'MK','Europe/Tirane'=>'AL','Europe/Vilnius'=>'LT','Europe/Riga'=>'LV','Europe/Tallinn'=>'EE','Europe/Kiev'=>'UA','Europe/Kyiv'=>'UA','Europe/Minsk'=>'BY','Europe/Chisinau'=>'MD','Europe/Moscow'=>'RU','Europe/Istanbul'=>'TR','Asia/Istanbul'=>'TR','Atlantic/Reykjavik'=>'IS','Europe/Malta'=>'MT','Asia/Nicosia'=>'CY',
            'America/New_York'=>'US','America/Chicago'=>'US','America/Denver'=>'US','America/Los_Angeles'=>'US','America/Phoenix'=>'US','America/Anchorage'=>'US','Pacific/Honolulu'=>'US','America/Detroit'=>'US','America/Indiana/Indianapolis'=>'US','America/Toronto'=>'CA','America/Vancouver'=>'CA','America/Edmonton'=>'CA','America/Winnipeg'=>'CA','America/Halifax'=>'CA','America/Montreal'=>'CA','America/Mexico_City'=>'MX','America/Sao_Paulo'=>'BR','America/Argentina/Buenos_Aires'=>'AR','America/Buenos_Aires'=>'AR','America/Santiago'=>'CL','America/Bogota'=>'CO','America/Lima'=>'PE','America/Caracas'=>'VE','America/Montevideo'=>'UY',
            'Asia/Tokyo'=>'JP','Asia/Seoul'=>'KR','Asia/Shanghai'=>'CN','Asia/Hong_Kong'=>'HK','Asia/Taipei'=>'TW','Asia/Singapore'=>'SG','Asia/Bangkok'=>'TH','Asia/Jakarta'=>'ID','Asia/Manila'=>'PH','Asia/Kuala_Lumpur'=>'MY','Asia/Ho_Chi_Minh'=>'VN','Asia/Saigon'=>'VN','Asia/Kolkata'=>'IN','Asia/Calcutta'=>'IN','Asia/Karachi'=>'PK','Asia/Dhaka'=>'BD','Asia/Dubai'=>'AE','Asia/Riyadh'=>'SA','Asia/Tehran'=>'IR','Asia/Jerusalem'=>'IL','Asia/Tel_Aviv'=>'IL','Asia/Baghdad'=>'IQ','Asia/Almaty'=>'KZ','Australia/Sydney'=>'AU','Australia/Melbourne'=>'AU','Australia/Brisbane'=>'AU','Australia/Perth'=>'AU','Australia/Adelaide'=>'AU','Pacific/Auckland'=>'NZ','Africa/Johannesburg'=>'ZA','Africa/Cairo'=>'EG','Africa/Lagos'=>'NG','Africa/Nairobi'=>'KE','Africa/Casablanca'=>'MA','Africa/Algiers'=>'DZ','Africa/Tunis'=>'TN',
        ];
        if ($tz !== '' && isset($map[$tz])) return $map[$tz];
        if (preg_match('/^[a-z]{2,3}[-_]([A-Za-z]{2})\b/', $lang, $m)) return strtoupper($m[1]);
        return '';
    }

    static function country_name($cc) {
        static $n = ['DE'=>'Deutschland','AT'=>'Österreich','CH'=>'Schweiz','LI'=>'Liechtenstein','LU'=>'Luxemburg','NL'=>'Niederlande','BE'=>'Belgien','FR'=>'Frankreich','ES'=>'Spanien','PT'=>'Portugal','IT'=>'Italien','GB'=>'Großbritannien','IE'=>'Irland','DK'=>'Dänemark','SE'=>'Schweden','NO'=>'Norwegen','FI'=>'Finnland','PL'=>'Polen','CZ'=>'Tschechien','SK'=>'Slowakei','HU'=>'Ungarn','RO'=>'Rumänien','BG'=>'Bulgarien','GR'=>'Griechenland','HR'=>'Kroatien','SI'=>'Slowenien','RS'=>'Serbien','BA'=>'Bosnien-Herzegowina','MK'=>'Nordmazedonien','AL'=>'Albanien','LT'=>'Litauen','LV'=>'Lettland','EE'=>'Estland','UA'=>'Ukraine','BY'=>'Belarus','MD'=>'Moldau','RU'=>'Russland','TR'=>'Türkei','IS'=>'Island','MT'=>'Malta','CY'=>'Zypern','US'=>'USA','CA'=>'Kanada','MX'=>'Mexiko','BR'=>'Brasilien','AR'=>'Argentinien','CL'=>'Chile','CO'=>'Kolumbien','PE'=>'Peru','VE'=>'Venezuela','UY'=>'Uruguay','JP'=>'Japan','KR'=>'Südkorea','CN'=>'China','HK'=>'Hongkong','TW'=>'Taiwan','SG'=>'Singapur','TH'=>'Thailand','ID'=>'Indonesien','PH'=>'Philippinen','MY'=>'Malaysia','VN'=>'Vietnam','IN'=>'Indien','PK'=>'Pakistan','BD'=>'Bangladesch','AE'=>'Ver. Arab. Emirate','SA'=>'Saudi-Arabien','IR'=>'Iran','IL'=>'Israel','IQ'=>'Irak','KZ'=>'Kasachstan','AU'=>'Australien','NZ'=>'Neuseeland','ZA'=>'Südafrika','EG'=>'Ägypten','NG'=>'Nigeria','KE'=>'Kenia','MA'=>'Marokko','DZ'=>'Algerien','TN'=>'Tunesien'];
        return $n[$cc] ?? $cc;
    }

    /** Adresse der mitgelieferten Flaggen-Datei (nur lokal, keine fremde Anfrage); leer, wenn es für das Land keine gibt */
    static function flag_url($cc) {
        static $have = null;
        if ($have === null) { $have = array(); foreach ((array) glob(plugin_dir_path(__FILE__) . 'flags/*.svg') as $f) $have[basename($f, '.svg')] = 1; }
        $k = strtolower((string) $cc);
        return preg_match('/^[a-z]{2}$/', $k) && isset($have[$k]) ? plugin_dir_url(__FILE__) . 'flags/' . $k . '.svg' : '';
    }

    static function flag($cc) {
        if (!preg_match('/^[A-Z]{2}$/', $cc)) return '';
        return $cc; // Länderkürzel statt Flaggen-Emoji: Windows zeigt Flaggen nicht, WordPress ersetzt sie sonst durch Bilder von fremden Servern (oft kaputt)
    }

    // ---------- Einordnung der Klickziele ----------
    static function partner($host) {
        $h = strtolower(preg_replace('/^www\./', '', $host));
        if (isset(self::allowed_sites()[$h])) return 'Eigene Seiten';
        if (preg_match('/(^|\.)(amazon\.[a-z.]+|amzn\.[a-z]+|a\.co|link\.amazon)$/', $h)) return 'Amazon';
        if (preg_match('/(^|\.)ebay\.[a-z.]+$|(^|\.)ebay\.us$/', $h)) return 'eBay';
        return 'Sonstige';
    }

    // ---------- Echtzeit ----------
    /** erlaubte Zeitfenster der Echtzeitanzeige in Minuten (Standard 30) */
    static function live_span($v) { $v = (int)$v; return in_array($v, [30, 60, 180, 360, 720, 1440], true) ? $v : 30; }

    /** Ajax im Admin: Zentrale liest selbst, Seiten (Modus „Sendet“) fragen die Zentrale nur für sich selbst */
    static function live() {
        if (!current_user_can('manage_options')) wp_send_json_error(null, 403);
        $span = self::live_span($_GET['min'] ?? 30);
        $pure = self::pure_an();
        $bots = !empty($_GET['bots']);
        $o = self::opts();
        if ($o['mode'] === 'client' && !self::stores($o)) {
            if ($o['hub_url'] === '' || $o['site_key'] === '') wp_send_json_error(null, 500);
            $site = preg_replace('/^www\./', '', strtolower((string)wp_parse_url(home_url(), PHP_URL_HOST)));
            $ck = 'ms_lv_' . md5($site . $span . ($pure ? 'p' : '') . ($bots ? 'b' : ''));
            $d = get_transient($ck);
            if ($d === false) {
                $r = wp_remote_post(trailingslashit($o['hub_url']) . '?rest_route=/mini-statistik/v1/live', ['timeout' => 10, 'headers' => ['Content-Type' => 'application/json'], 'body' => wp_json_encode(['s' => $site, 'k' => $o['site_key'], 'min' => $span, 'pure' => $pure ? 1 : 0, 'bots' => $bots ? 1 : 0])]);
                if (is_wp_error($r) || (int)wp_remote_retrieve_response_code($r) !== 200) wp_send_json_error(null, 502);
                $d = json_decode(wp_remote_retrieve_body($r), true);
                if (!is_array($d) || !isset($d['now'])) wp_send_json_error(null, 502);
                set_transient($ck, $d, 8);
            }
            wp_send_json_success($d);
        }
        wp_send_json_success(self::live_data('', $span, $pure, $bots));
    }

    /** Echtzeit-Zahlen; $site leer = alle Seiten */
    static function live_data($site, $span, $pure = false, $bots = false) {
        global $wpdb;
        $t = self::table();
        $sf = $site !== '' ? $wpdb->prepare(' AND site = %s', $site) : '';
        $since = gmdate('Y-m-d H:i:s', time() - $span * 60);
        $cnt = $pure ? 'COUNT(*)' : 'COUNT(DISTINCT visitor)'; // Pure: Aufrufe statt verschiedener Besucher
        // Nur Menschen zählen (wie in der Übersicht): Bewegungssignal vorhanden und nicht als automatisiert gemeldet.
        // Neue Aufrufe bekommen BEWEIS_SEKUNDEN Zeit, das Signal zu liefern: bis dahin „unbestätigt“, danach „ohne Bewegung“ (vermutlich Roboter).
        $hw = $pure ? '' : self::human_where();
        $hwk = $pure ? '' : " AND (kind NOT IN ('view','srch','e404') OR (1=1$hw))";
        $ghost = $pure ? '' : " AND NOT (1=1$hw)";
        $ps = gmdate('Y-m-d H:i:s', time() - self::BEWEIS_SEKUNDEN);
        $now = (int)$wpdb->get_var($wpdb->prepare("SELECT $cnt FROM $t WHERE kind='view' AND ts >= %s$sf$hw", gmdate('Y-m-d H:i:s', time() - 1800)));
        $sites = $wpdb->get_results($wpdb->prepare("SELECT site, $cnt n FROM $t WHERE kind='view' AND ts >= %s$sf$hw GROUP BY site ORDER BY n DESC", gmdate('Y-m-d H:i:s', time() - $span * 60)), ARRAY_A);
        $last = $wpdb->get_results($wpdb->prepare("SELECT ts, kind, site, path, ref, device, cc, target, secs, visitor, item, via, pn, label, hr FROM $t WHERE kind IN ('view','click','back','srch','e404') AND ts >= %s$sf$hwk ORDER BY id DESC LIMIT " . ($span > 60 ? 200 : 30) . "", gmdate('Y-m-d H:i:s', time() - $span * 60)), ARRAY_A);
        // 0.67.22: Do Not Track in der Echtzeit: anonyme Einträge (Minute, Seite, Herkunft, Linkziel), ohne Besucher-Zuordnung
        $dnl = []; $dnow = 0;
        if ($wpdb->get_var('SHOW TABLES LIKE \'' . esc_sql(self::table_dntlive()) . '\'')) {
            $tl = self::table_dntlive();
            $dnl = $wpdb->get_results($wpdb->prepare("SELECT ts, kind, site, path, ref, target, item FROM $tl WHERE ts >= %s$sf ORDER BY id DESC LIMIT 3000", $since), ARRAY_A);
            $dnow = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $tl WHERE kind='v' AND ts >= %s$sf", gmdate('Y-m-d H:i:s', time() - 1800)));
            foreach (array_slice($dnl, 0, $span > 60 ? 200 : 30) as $x) {
                $last[] = ['ts' => $x['ts'], 'kind' => $x['kind'] === 'c' ? 'click' : 'view', 'site' => $x['site'], 'path' => $x['path'], 'ref' => $x['ref'], 'device' => '', 'cc' => '', 'target' => $x['target'], 'secs' => 0, 'visitor' => '', 'item' => $x['item'], 'via' => '', 'pn' => '', 'label' => '', 'hr' => '', 'dnt' => 1];
            }
            usort($last, function ($a, $b) { return strcmp($b['ts'], $a['ts']); });
            $last = array_slice($last, 0, $span > 60 ? 200 : 30);
        }
        $pend = 0; $gh = 0;
        if (!$pure) {
            $pend = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE kind='view' AND ts >= %s$sf$ghost AND via<>'bot' AND ts >= %s", $since, $ps)); // noch unbestätigt
            $gh = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE kind='view' AND ts >= %s$sf$ghost AND (via='bot' OR ts < %s)", $since, $ps)); // ohne Bewegung
        }
        $vclicks = []; $multi = 0; $lab = [];
        if ($pure) {
            $cv_ = 0; foreach ($wpdb->get_results($wpdb->prepare("SELECT target, COUNT(*) n FROM $t WHERE kind='click' AND ts >= %s$sf GROUP BY target", $since)) as $x) { $p_ = self::partner($x->target); if ($p_ === 'Amazon' || $p_ === 'eBay') $cv_ += (int)$x->n; }
        } else {
        foreach ($wpdb->get_results($wpdb->prepare("SELECT site, visitor, COUNT(*) n FROM $t WHERE kind='click' AND ts >= %s$sf GROUP BY site, visitor", gmdate('Y-m-d H:i:s', time() - $span * 60))) as $x) $vclicks[$x->site . '|' . $x->visitor] = (int)$x->n;
        foreach ($vclicks as $n_) if ($n_ > 1) $multi++;
        foreach (array_reverse($last) as &$r) {
            if (!empty($r['dnt'])) continue;
            $vk = $r['site'] . '|' . $r['visitor'];
            if (!isset($lab[$vk])) { $q_ = count($lab); $lab[$vk] = $q_ < 26 ? chr(65 + $q_) : (string)($q_ + 1); }
        }
        unset($r);
        }
        foreach ($last as &$r) {
            $vk = $r['site'] . '|' . $r['visitor'];
            $r['u'] = ($pure || !empty($r['dnt'])) ? '' : $lab[$vk]; $r['uc'] = !empty($r['dnt']) ? 0 : ($vclicks[$vk] ?? 0); unset($r['visitor']);
            $r['ago'] = max(0, time() - strtotime($r['ts'] . ' UTC'));
            $r['partner'] = $r['kind'] === 'click' ? self::partner($r['target']) : '';
            $r['href'] = '';
            if ($r['kind'] === 'click') {
                $hh = preg_match('/^[a-z0-9.\-]+$/', (string)$r['target']) ? $r['target'] : '';
                if ($r['partner'] === 'Amazon' && $r['item'] !== '') $r['href'] = 'https://www.amazon.de/dp/' . $r['item'];
                elseif ($r['partner'] === 'eBay' && $r['item'] !== '') $r['href'] = 'https://www.ebay.de/itm/' . $r['item'];
                elseif (($r['partner'] === 'Sonstige' || $r['partner'] === 'Eigene Seiten') && $hh !== '') $r['href'] = 'https://' . $hh . (preg_match('#^/[A-Za-z0-9._~:/%+\-]*$#', (string)$r['hr']) ? $r['hr'] : '');
                $r['how'] = !empty($r['dnt']) ? '' : ($r['via'] === 'img' ? 'Bild' : 'Text');
            }
            unset($r['via']);
            $r['flag'] = self::flag($r['cc']); $r['fu'] = self::flag_url($r['cc']);
        }
        unset($r);
        if ($bots) { // Roboter (nur auf Wunsch): letzte Einträge, getrennt von Menschen
            $rb = $wpdb->get_results($wpdb->prepare("SELECT ts, site, path, label, target, pn, bs FROM $t WHERE kind='robot' AND ts >= %s$sf ORDER BY id DESC LIMIT 30", $since), ARRAY_A);
            $bsn = []; $bids = array_filter(array_map('intval', array_column($rb, 'bs')));
            if ($bids) foreach ($wpdb->get_results('SELECT id, nr FROM ' . self::table_bs() . ' WHERE id IN (' . implode(',', array_unique($bids)) . ')') as $q_) $bsn[(int)$q_->id] = (int)$q_->nr;
            foreach ($rb as &$x) { if (!empty($bsn[(int)$x['bs']])) $x['label'] .= ' · Besuch #' . $bsn[(int)$x['bs']]; unset($x['bs']); $x['kind'] = 'robot'; $x['ago'] = max(0, time() - strtotime($x['ts'] . ' UTC')); $x['u'] = ''; $x['uc'] = 0; $x['flag'] = ''; $x['partner'] = ''; $x['href'] = ''; }
            unset($x);
            if (!$pure) foreach ($wpdb->get_results($wpdb->prepare("SELECT ts, site, path, cc, device FROM $t WHERE kind='view' AND ts >= %s$sf$ghost AND (via='bot' OR ts < %s) ORDER BY id DESC LIMIT 30", $since, $ps), ARRAY_A) as $g_) { // Besuche ohne Bewegung: vermutlich Roboter, getrennt von den Menschen
                $dv_ = ['mobil' => 'Handy', 'tablet' => 'Tablet', 'desktop' => 'Computer'][$g_['device']] ?? '';
                $rb[] = ['ts' => $g_['ts'], 'site' => $g_['site'], 'path' => $g_['path'], 'label' => self::GHOST, 'target' => trim(self::country_name($g_['cc']) . ' · ' . $dv_, ' ·'), 'kind' => 'robot', 'ago' => max(0, time() - strtotime($g_['ts'] . ' UTC')), 'u' => '', 'uc' => 0, 'flag' => '', 'partner' => '', 'href' => ''];
            }
            $last = array_merge($last, $rb);
            usort($last, function ($a, $b) { return $a['ago'] <=> $b['ago']; });
            $last = array_slice($last, 0, $span > 60 ? 200 : 40);
        }
        foreach ($last as &$x_) $x_['nm'] = self::pg_name($x_['path'] ?? '/', $x_['site'] ?? '', false); unset($x_);
        // Verlauf: je Minute Aufrufe, Besucher und Klicks zu Amazon/eBay (älteste links)
        $bm = $span <= 60 ? 1 : ($span <= 180 ? 5 : ($span <= 360 ? 10 : ($span <= 720 ? 15 : 30))); // Minuten je Balken
        $nb = (int)($span / $bm);
        $bk = array_fill(0, $nb, ['v' => 0, 'c' => 0]);
        $mins = [];
        $pp_ = [];
        foreach ($wpdb->get_results($wpdb->prepare("SELECT ts, kind, target, site, path FROM $t WHERE kind IN ('view','click') AND ts >= %s$sf$hwk", $since)) as $x) {
            $i = $nb - 1 - (int)floor((time() - strtotime($x->ts . ' UTC')) / (60 * $bm));
            if ($i < 0 || $i >= $nb) continue;
            if ($x->kind === 'view') { $bk[$i]['v']++; $k_ = $x->site . $x->path; $pp_[$i][$k_] = ($pp_[$i][$k_] ?? 0) + 1; }
            else { $p = self::partner($x->target); if ($p === 'Amazon' || $p === 'eBay') $bk[$i]['c']++; }
        }
        foreach ($dnl as $x) { // Do Not Track: grauer Teil je Balken (Aufrufe), Klicks zu Amazon/eBay zählen bei den Klicks mit
            $i = $nb - 1 - (int)floor((time() - strtotime($x['ts'] . ' UTC')) / (60 * $bm));
            if ($i < 0 || $i >= $nb) continue;
            if ($x['kind'] === 'v') $bk[$i]['d'] = ($bk[$i]['d'] ?? 0) + 1;
            else { $p = self::partner($x['target']); if ($p === 'Amazon' || $p === 'eBay') $bk[$i]['c']++; }
        }
        // je Balken die meistbesuchten Seiten (Name und Anzahl), höchstens 4
        foreach ($pp_ as $i => $m_) { arsort($m_); $top_ = array_slice($m_, 0, 4, true); $bk[$i]['p'] = []; foreach ($top_ as $k_ => $n_) { $sl_ = strpos($k_, '/'); $bk[$i]['p'][] = [self::pg_name(substr($k_, $sl_), substr($k_, 0, $sl_)), $n_]; } if (count($m_) > 4) $bk[$i]['m'] = count($m_) - 4; }
        $rcol = [];
        if ($bots) { // Roboter im Verlauf: je Balken und Roboter Anzahl, Besuchsnummern und Seiten; gleiche Roboter = gleiche Farbe
            $pal = ['#8c3fb5', '#00a32a', '#d63638', '#0a9396', '#b26200', '#e0457b', '#6b7a00', '#5c6bc0', '#7a5230', '#00838f'];
            $rr = $wpdb->get_results($wpdb->prepare("SELECT ts, site, path, label, bs FROM $t WHERE kind='robot' AND ts >= %s$sf ORDER BY id LIMIT 5000", $since));
            $nrs = []; $ids_ = array_filter(array_unique(array_map(fn($x) => (int)$x->bs, $rr)));
            if ($ids_) foreach ($wpdb->get_results('SELECT id, nr FROM ' . self::table_bs() . ' WHERE id IN (' . implode(',', $ids_) . ')') as $q_) $nrs[(int)$q_->id] = (int)$q_->nr;
            foreach ($rr as $x) {
                $i = $nb - 1 - (int)floor((time() - strtotime($x->ts . ' UTC')) / (60 * $bm));
                if ($i < 0 || $i >= $nb) continue;
                $l = $x->label;
                if (!isset($rcol[$l])) $rcol[$l] = $pal[hexdec(substr(md5($l), 0, 4)) % count($pal)];
                $e = &$bk[$i]['r'][$l]; $e = $e ?? ['n' => 0, 'b' => [], 'p' => []];
                $e['n']++;
                if (!empty($nrs[(int)$x->bs])) $e['b'][$nrs[(int)$x->bs]] = 1;
                if (count($e['p']) < 4) { $pn_ = self::pg_name($x->path, $x->site); if (!in_array($pn_, $e['p'], true)) $e['p'][] = $pn_; }
                unset($e);
            }
            // gleiche Farbe darf nicht zweimal vorkommen, solange die Palette reicht
            $used = []; foreach ($rcol as $l => $c_) { if (isset($used[$c_]) && count($used) < count($pal)) { foreach ($pal as $q_) if (!isset($used[$q_])) { $c_ = $q_; break; } $rcol[$l] = $c_; } $used[$c_] = 1; }
            if (!$pure) foreach ($wpdb->get_results($wpdb->prepare("SELECT ts, site, path FROM $t WHERE kind='view' AND ts >= %s$sf$ghost AND (via='bot' OR ts < %s) ORDER BY id LIMIT 5000", $since, $ps)) as $x) { // ohne Bewegung: eigene graue Gruppe im Verlauf
                $i = $nb - 1 - (int)floor((time() - strtotime($x->ts . ' UTC')) / (60 * $bm));
                if ($i < 0 || $i >= $nb) continue;
                $e = &$bk[$i]['r'][self::GHOST]; $e = $e ?? ['n' => 0, 'b' => [], 'p' => []];
                $e['n']++;
                if (count($e['p']) < 4) { $pn_ = self::pg_name($x->path, $x->site); if (!in_array($pn_, $e['p'], true)) $e['p'][] = $pn_; }
                unset($e);
                $rcol[self::GHOST] = '#8c8f94';
            }
            foreach ($bk as &$b_) if (!empty($b_['r'])) foreach ($b_['r'] as &$e_) { $e_['b'] = array_keys($e_['b']); } unset($b_, $e_);
        }
        $cc = $wpdb->get_results($wpdb->prepare("SELECT cc, $cnt n FROM $t WHERE kind='view' AND ts >= %s$sf$hw AND cc <> '' GROUP BY cc ORDER BY n DESC LIMIT 6", gmdate('Y-m-d H:i:s', time() - $span * 60)), ARRAY_A);
        foreach ($cc as &$c) { $c['name'] = self::country_name($c['cc']); $c['flag'] = self::flag($c['cc']); $c['fu'] = self::flag_url($c['cc']); }
        unset($c);
        return (['now' => $now, 'sites' => $sites, 'last' => $last, 'span' => $span, 'bm' => $bm, 'buckets' => $bk, 'rcol' => (object)$rcol, 'countries' => $cc, 'cv' => $pure ? $cv_ : count($vclicks), 'dn' => $dnow, 'cm' => $multi, 'pure' => $pure ? 1 : 0, 'pending' => $pend, 'gh' => $gh, 'grace' => self::BEWEIS_SEKUNDEN]);
    }

    static function live_box() {
        $url = admin_url('admin-ajax.php?action=mini_statistik_live');
        echo '<div class="ms-card ms-live-card"><h2>Was gerade passiert <small><a href="#" id="ms-s30" class="ms-on">30 Min.</a><a href="#" id="ms-s60">1 Std.</a><a href="#" id="ms-s180">3 Std.</a><a href="#" id="ms-s360">6 Std.</a><a href="#" id="ms-s720">12 Std.</a><a href="#" id="ms-s1440">24 Std.</a> &nbsp; <label style="font-weight:400"><input type="checkbox" id="ms-bots"> Roboter anzeigen</label> &nbsp; <a href="#" id="ms-tg">ausblenden</a></small></h2><div id="ms-live"><p>Lade …</p></div></div>';
        ?>
<script>
(function(){var box=document.getElementById('ms-live'),u=<?php echo wp_json_encode($url); ?>,span=<?php echo (int)self::live_span(self::opts()['live_span']); ?>,more=false,off=false,bots=false,tg=document.getElementById('ms-tg');
try{bots=localStorage.getItem('ms_live_bots')==='1';off=localStorage.getItem('ms_live_off')==='1';var sv=parseInt(localStorage.getItem('ms_live_span'),10);if([30,60,180,360,720,1440].indexOf(sv)>=0)span=sv;}catch(e){}
function vis(){box.style.display=off?'none':'';tg.textContent=off?'einblenden':'ausblenden';box.parentNode.classList.toggle('ms-off',off);}
var bx=document.getElementById('ms-bots');bx.checked=bots;bx.onchange=function(){bots=bx.checked;try{localStorage.setItem('ms_live_bots',bots?'1':'0');}catch(x){}load();};
tg.onclick=function(e){e.preventDefault();off=!off;try{localStorage.setItem('ms_live_off',off?'1':'0');}catch(x){}vis();if(!off)load();};vis();
function flg(o){if(!o.flag)return '';if(o.fu&&/^https?:\/\//.test(o.fu))return '<img class="ms-fl" src="'+esc(o.fu).replace(/"/g,'&quot;')+'" alt="'+esc(o.flag)+'" title="'+esc(o.flag)+'" width="20" height="15" loading="lazy"> ';return '<span class="ms-cc">'+esc(o.flag)+'</span> ';}
function esc(s){var d=document.createElement('div');d.textContent=s==null?'':s;return d.innerHTML;}
function pg(r){var t=r.site+r.path,mu=r.site&&d0&&d0.multi;return '<a class="ms-lp" href="'+esc('https://'+t).replace(/"/g,'&quot;')+'" title="'+esc(t).replace(/"/g,'&quot;')+'" target="_blank" rel="noopener noreferrer">'+esc(r.nm||t)+'</a>'+(mu?' <small class="ms-pg-s">'+esc(String(r.site).replace(/^www\./,'').replace(/\.[a-z.]+$/i,''))+'</small>':'');}
var d0=null;function hm(dt){return dt.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'});}
function when(a){var m=Math.floor(a/60);if(m<1)return 'vor '+a+' s';if(m<60)return 'vor '+m+' min';var dt=new Date(Date.now()-a*1000),td=new Date();return (dt.toDateString()===td.toDateString()?'':'gestern ')+hm(dt)+' Uhr';}
function lbl(m){return m<180?m+' min':(m/60)+' Std.';}
var RK={'Google':'G','Google KI':'G','Bing':'B','DuckDuckGo':'D','OpenAI (ChatGPT)':'AI','Anthropic (Claude)':'C','Apple':'A','Yandex':'Y','Baidu':'Ba','Perplexity':'P','Qwant':'Q','Meta':'M','Petal (Huawei)':'Hu','Seznam':'S','Mojeek':'Mo'};
function rk(k){return RK[k]||'';}
function rsum(x){var t=0,k;if(x.r)for(k in x.r)t+=x.r[k].n;return t;}
function zeit(i,n,bm){var a=(n-1-i)*bm;return a<1?'gerade eben':(bm>1&&a>=60?hm(new Date(Date.now()-(a+bm)*60000))+'–'+hm(new Date(Date.now()-a*60000))+' Uhr':'vor '+a+(bm>1?'–'+(a+bm):'')+' min');}
function chart(b,sp,bm,rc){bm=bm||1;rc=rc||{};var n=b.length,mx=1,i,w=1000/n,h='',rs={},dts=0,Y=(window.innerWidth<600?2.4:1),B=110*Y,M=92*Y,k_;for(i=0;i<n;i++)mx=Math.max(mx,b[i].v+(b[i].d||0)+rsum(b[i]),b[i].c);
h='<svg class="ms-lc" viewBox="0 0 1000 '+(B+30)+'" width="100%" role="img" aria-label="Aufrufe und Klicks pro Minute"><defs><linearGradient id="msg-v" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#5aa5e6"/><stop offset="1" stop-color="#2271b1"/></linearGradient></defs>';
[0.5,1].forEach(function(f){var y=B-M*f,v=mx*f;if(v!==Math.floor(v))return;h+='<line x1="0" x2="1000" y1="'+y+'" y2="'+y+'" stroke="#e6e8eb" stroke-dasharray="3 5"/><text x="0" y="'+(y-4)+'" font-size="11" fill="#a0a5ab">'+v+'</text>';});
h+='<line x1="0" y1="'+B+'" x2="1000" y2="'+B+'" stroke="#c3c4c7"/>';
var sc=(box.clientWidth||600)/1000;
for(i=0;i<n;i++){var vh=Math.round(M*b[i].v/mx),ch=b[i].c,x=i*w,bx=(x+w*0.14).toFixed(1),bw=(w*0.72).toFixed(1),t='<b>'+esc(zeit(i,n,bm))+'</b>',seg='',y0=B-vh,e,rh,kb;
t+='<div><span class="ms-td" style="background:#2271b1"></span>'+b[i].v+(b[i].v===1?' Aufruf':' Aufrufe')+' von Menschen</div>';
if(b[i].d){t+='<div><span class="ms-td" style="background:#9aa0a6"></span>'+b[i].d+' Do Not Track, anonym gezählt</div>';dts+=b[i].d;}
if(b[i].p&&b[i].p.length)t+='<div class="ms-tp">'+b[i].p.map(function(q){return esc(q[0])+(q[1]>1?' ('+q[1]+')':'');}).join(', ')+(b[i].m?' und '+b[i].m+' weitere':'')+'</div>';
if(ch)t+='<div><span class="ms-td" style="background:#d98200"></span>'+ch+(ch===1?' Klick':' Klicks')+' zu Amazon / eBay</div>';
if(vh)seg+='<rect class="ms-bar-v" x="'+bx+'" y="'+(B-vh)+'" width="'+bw+'" height="'+vh+'" rx="3" fill="url(#msg-v)" style="animation-delay:'+(i*12)+'ms"/>';
else if(!b[i].r&&!ch&&!b[i].d)seg+='<rect x="'+bx+'" y="'+(B-2)+'" width="'+bw+'" height="2" rx="1" fill="#e3e5e8"/>';
if(b[i].d){rh=Math.max(3,Math.round(M*b[i].d/mx));y0-=rh;seg+='<rect x="'+bx+'" y="'+y0+'" width="'+bw+'" height="'+(rh-1)+'" rx="2" fill="#9aa0a6" fill-opacity=".9"/>';}
if(b[i].r)for(k_ in b[i].r){e=b[i].r[k_];rh=Math.max(3,Math.round(M*e.n/mx));y0-=rh;rs[k_]=(rs[k_]||0)+e.n;
t+='<div><span class="ms-td" style="background:'+esc(rc[k_]||'#8c8f94')+'"></span>'+(k_==='ohne Bewegung'?'ohne Bewegung (vermutlich Roboter)':'Roboter '+esc(k_))+' <b>'+e.n+'</b>'+(e.b&&e.b.length?' <span class="ms-tp2">(Besuch #'+e.b.join(', #')+')</span>':'')+'</div>'+(e.p&&e.p.length?'<div class="ms-tp">'+e.p.map(esc).join(', ')+'</div>':'');
seg+='<rect class="ms-bar-r" x="'+bx+'" y="'+y0+'" width="'+bw+'" height="'+(rh-1)+'" rx="2" fill="'+esc(rc[k_]||'#8c8f94')+'" fill-opacity=".88"/>';
kb=rk(k_);if(kb&&w*0.72*sc>=(kb.length>1?15:10)&&(rh-1)*sc>=11)seg+='<text class="ms-rk" x="'+(x+w/2).toFixed(1)+'" y="'+(y0+(rh-1)/2).toFixed(1)+'" dy=".35em" text-anchor="middle" font-size="'+(10.5/sc).toFixed(1)+'" font-weight="700" fill="#fff" pointer-events="none">'+kb+'</text>';}
if(ch){var cy=Math.max(11,y0-13),cr=Math.min(11,6+ch*0.8);seg+='<circle cx="'+(x+w/2).toFixed(1)+'" cy="'+cy+'" r="'+cr+'" fill="#d98200" stroke="#fff" stroke-width="2"/>'+(ch>1&&cr>=8?'<text x="'+(x+w/2).toFixed(1)+'" y="'+cy+'" dy=".35em" text-anchor="middle" font-size="11" font-weight="700" fill="#fff" pointer-events="none">'+ch+'</text>':'');}
h+='<g class="ms-col" data-t="'+esc(t).replace(/"/g,'&quot;')+'"><rect class="ms-band" x="'+x.toFixed(1)+'" y="'+(B-M-14)+'" width="'+w.toFixed(1)+'" height="'+(M+14)+'"/>'+seg+'</g>';}
var nt=4,ti;for(ti=1;ti<nt;ti++){var mm=Math.round(sp*ti/nt),tx=(1000*(1-mm/sp)).toFixed(1),tl=sp<=60?'vor '+mm+' min':hm(new Date(Date.now()-mm*60000));h+='<line x1="'+tx+'" x2="'+tx+'" y1="'+B+'" y2="'+(B+5)+'" stroke="#c3c4c7"/><text x="'+tx+'" y="'+(B+22)+'" font-size="13" text-anchor="middle" fill="#646970">'+tl+'</text>';}
h+='<text x="0" y="'+(B+22)+'" font-size="13" fill="#646970">'+(sp<=60?'vor '+lbl(sp):hm(new Date(Date.now()-sp*60000)))+'</text><text x="1000" y="'+(B+22)+'" font-size="13" font-weight="600" text-anchor="end" fill="#2271b1">jetzt</text></svg>';
h+='<p class="ms-note ms-lgd"><span class="ms-leg"><i style="background:#2271b1"></i>Aufrufe pro '+(bm>1?bm+' Min.':'Minute')+'</span><span class="ms-leg"><i style="background:#d98200;border-radius:50%"></i>Klicks zu Amazon / eBay</span>'+(dts?'<span class="ms-leg"><i style="background:#9aa0a6"></i>Do Not Track, anonym gezählt ('+dts+')</span>':'');
Object.keys(rs).sort(function(a,c){return rs[c]-rs[a];}).forEach(function(k){var kb=rk(k);h+='<span class="ms-leg">'+(kb?'<span class="ms-rkl" style="background:'+esc(rc[k]||'#8c8f94')+'">'+kb+'</span>':'<i style="background:'+esc(rc[k]||'#8c8f94')+'"></i>')+esc(k==='ohne Bewegung'?'ohne Bewegung (vermutlich Roboter)':k)+' ('+rs[k]+')</span>';});
h+='</p><p class="ms-note ms-hint">'+(Object.keys(rs).length?'Mit der Maus über eine Spalte fahren (am Handy antippen): Menschen, Roboter, Besuch und Seiten.':'Mit der Maus über eine Spalte fahren (am Handy antippen): welche Seiten besucht wurden.')+'</p>';return h;}
function load(){if(off)return;fetch(u+'&min='+span+(bots?'&bots=1':''),{credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){
if(!j.success){box.innerHTML='<p>Keine Berechtigung.</p>';return;}if(box.querySelector('.ms-col.on'))return;var d=j.data;d0=d;d.multi=(d.sites||[]).length>1||[].concat(d.last||[]).some(function(r,i,a){return a[0]&&r.site!==a[0].site;});
var pu=!!d.pure,h='<div class="ms-now"><span class="ms-big">'+d.now+'</span> '+(pu?'Aufrufe':'Besucher')+' in den letzten 30 Min.<span class="ms-dot"></span>'+(pu?' <span class="ms-pill ms-pure-pill">Pure-Ansicht</span>':'')+(d.dn?' <span class="ms-note">+ '+d.dn+' Do Not Track (anonym gezählt)</span>':'')+'</div>';
h+='<p class="ms-sub">'+(d.span>30?'In den letzten '+lbl(d.span)+': ':'')+(d.sites.map(function(s){return esc(s.site)+': <b>'+s.n+'</b>';}).join(' &nbsp;·&nbsp; ')||'Gerade niemand.')+'</p>';
h+=chart(d.buckets,d.span,d.bm,d.rcol);
if(!pu&&(d.pending||d.gh))h+='<p class="ms-note">'+(d.pending?d.pending+(d.pending===1?' neuer Aufruf wird':' neue Aufrufe werden')+' noch geprüft (Maus, Touch oder Taste innerhalb von '+(d.grace||60)+' Sekunden). ':'')+(d.gh?d.gh+(d.gh===1?' Aufruf ohne':' Aufrufe ohne')+' Bewegung zählen nicht als Mensch'+(bots?'.':' („Roboter anzeigen“ zeigt sie grau).'):'')+'</p>';
h+=pu?'<p class="ms-sub">Klicks zu Amazon / eBay ('+lbl(d.span)+'): <b>'+d.cv+'</b> <span class="ms-note">(wer klickt und wie oft je Person, entfällt in Pure)</span></p>':'<p class="ms-sub">Besucher mit Klick (30 Min.): <b>'+d.cv+'</b>'+(d.cm?', davon <b>'+d.cm+'</b> mit mehreren Klicks':'')+'</p>';
if(d.countries.length)h+='<p class="ms-sub">'+d.countries.map(function(c){return '<span class="ms-pill">'+flg(c)+''+esc(c.name)+' <b>'+c.n+'</b></span>';}).join(' ')+'</p>';
var rs=d.last.map(function(r){var w=when(r.ago),fl=flg(r);
var cc=['#2271b1','#d98200','#00a32a','#8c3fb5','#d63638','#0a9396','#a0a000','#e0457b'][(String(r.u).charCodeAt(0)||0)%8],uc=r.dnt?' <span class="ms-pill" style="background:#e5e5e5;color:#50575e" title="Do Not Track: nur anonym gezählt, keine Wiedererkennung">Do Not Track</span>':(pu?'':' <span class="ms-note"><span style="color:'+cc+'">●</span> Besucher <b style="color:'+cc+'">'+esc(r.u)+'</b></span>');
if(r.kind==='robot')return '<tr style="color:#787c82;background:#f6f7f7"><td class="ms-w">'+w+'</td><td>'+pg(r)+'</td><td colspan="2"><span class="ms-pill" style="background:#e5e5e5;color:#50575e"><svg width="13" height="13" viewBox="0 0 16 16" aria-hidden="true" style="vertical-align:-2px;margin-right:3px"><rect x="2.5" y="4.5" width="11" height="9" rx="2.5" fill="none" stroke="currentColor" stroke-width="1.5"/><circle cx="6" cy="9" r="1.2" fill="currentColor"/><circle cx="10" cy="9" r="1.2" fill="currentColor"/><path d="M8 4.5V2" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>'+(r.label==='ohne Bewegung'?'Vermutlich Roboter (keine Bewegung)':'Roboter: '+esc(r.label))+'</span>'+(r.target?' <span class="ms-note">'+esc(r.target)+'</span>':'')+'</td></tr>';
if(r.kind==='srch')return '<tr><td class="ms-w">'+w+'</td><td>'+pg(r)+uc+'</td><td colspan="2"><span class="ms-pill">suchte: „'+esc(r.label)+'“'+(r.item==='0'?' (keine Treffer)':'')+'</span></td></tr>';
if(r.kind==='e404')return '<tr><td class="ms-w">'+w+'</td><td>'+pg(r)+uc+'</td><td colspan="2"><span class="ms-pill ms-p-eBay">404: Seite gibt es nicht</span>'+(r.label?' <span class="ms-note">von '+esc(r.label)+'</span>':'')+'</td></tr>';
if(r.kind==='back')return '<tr><td class="ms-w">'+w+'</td><td>'+pg(r)+uc+'</td><td colspan="2"><span class="ms-pill">kam zurück nach '+(r.secs<60?r.secs+' s':Math.round(r.secs/60)+' min')+'</span></td></tr>';
var nm=(r.partner==='Sonstige'||r.partner==='Eigene Seiten')?esc(r.target)+(r.label?' · „'+esc(r.label)+'“':' (Bild)'):esc(r.partner)+(r.pn?': '+esc(r.pn.slice(0,50)):(r.item?' '+esc(r.item):''));
return r.kind==='click'?'<tr><td class="ms-w">'+w+'</td><td>'+pg(r)+uc+'</td><td colspan="2"><span class="ms-pill ms-p-'+esc(r.partner)+'">Klick'+(r.how?' ('+esc(r.how)+')':'')+' → '+(r.href?'<a href="'+esc(r.href).replace(/"/g,'&quot;')+'" target="_blank" rel="noopener noreferrer">'+nm+'</a>':nm)+'</span>'+(r.uc>1?' <b style="color:'+cc+'">'+r.uc+' Klicks von Besucher '+esc(r.u)+'</b>':'')+'</td></tr>'
:'<tr><td class="ms-w">'+w+'</td><td>'+pg(r)+uc+'</td><td>'+fl+esc(r.ref||'direkt')+'</td><td>'+esc({desktop:'Computer',mobil:'Handy',tablet:'Tablet'}[r.device]||r.device||'')+'</td></tr>';});h+='<table class="ms-tbl ms-fit ms-live"><tbody>'+rs.slice(0,more?rs.length:3).join('')+'</tbody></table>';if(rs.length>3)h+='<p><a href="#" id="ms-more">'+(more?'weniger anzeigen':(rs.length-3)+' weitere anzeigen')+'</a></p>';
box.innerHTML=h;var sv=box.querySelector('svg');if(sv&&window.msFtip)msFtip(box,sv,function(c){return c.getAttribute('data-t')||'';});var mo=document.getElementById('ms-more');if(mo)mo.onclick=function(e){e.preventDefault();more=!more;load();};}).catch(function(){});}
function mk(){[30,60,180,360,720,1440].forEach(function(n){document.getElementById('ms-s'+n).className=n===span?'ms-on':'';});}
function sw(n,e){e.preventDefault();span=n;try{localStorage.setItem('ms_live_span',String(n));}catch(x){}mk();load();}
[30,60,180,360,720,1440].forEach(function(n){document.getElementById('ms-s'+n).onclick=function(e){sw(n,e);};});mk();
load();setInterval(load,10000);})();
</script>
        <?php
    }


    // ---------- Besucherfluss ----------
    static function flow_report($w, $multi) {
        global $wpdb;
        $t = self::table();
        $rows = $wpdb->get_results("SELECT site, visitor, path, ref, ts FROM $t WHERE kind='view' AND $w ORDER BY site, visitor, ts, id LIMIT 60000");
        $lab = function ($site, $path) use ($multi) { return ($multi ? $site : '') . $path; };
        $visits = []; $cur = null; $prev_ts = 0;
        foreach ($rows as $r) {
            $ts = strtotime($r->ts . ' UTC');
            if ($cur === null || $cur['k'] !== $r->site . '|' . $r->visitor || $ts - $prev_ts > 1800) {
                if ($cur) $visits[] = $cur;
                $cur = ['k' => $r->site . '|' . $r->visitor, 'ref' => $r->ref, 'p' => [], 'lp' => '', 'lt' => 0, 'ft' => $ts];
            }
            $l = $lab($r->site, $r->path);
            if (!$cur['p'] || end($cur['p']) !== $l) $cur['p'][] = $l; // Neuladen zählt nicht als neuer Schritt
            $cur['lp'] = $r->path; $cur['lt'] = $ts; // letzter Aufruf (roher Pfad) für die Ausstiegsanalyse
            $prev_ts = $ts;
        }
        if ($cur) $visits[] = $cur;
        $n = count($visits);
        if (!$n) { ob_start(); self::bars('Besucherfluss', []); return ['kpi' => ob_get_clean(), 'exit' => '', 'grid' => '', 'warn' => '', 'ee' => '']; }
        // Zeit/Scrolltiefe je Besucher und Seite sowie Klicks für die Ausstiegsanalyse
        $tmap = [];
        foreach ($wpdb->get_results("SELECT site, visitor, path, SUM(secs) s, MAX(scroll) g FROM $t WHERE kind='time' AND $w GROUP BY site, visitor, path LIMIT 60000") as $r) $tmap[$r->site . '|' . $r->visitor . '|' . $r->path] = [(int)$r->s, (int)$r->g];
        $cmap = [];
        foreach ($wpdb->get_results("SELECT site, visitor, path, target, ts FROM $t WHERE kind='click' AND $w ORDER BY ts LIMIT 60000") as $r) $cmap[$r->site . '|' . $r->visitor][] = [strtotime($r->ts . ' UTC'), $r->path, self::partner($r->target)];
        $pagecount = []; $ex = []; $en = [];
        $entry = []; $exit = []; $trans = []; $paths = []; $src = []; $single = 0; $steps = 0;
        foreach ($visits as $v) {
            $p = $v['p']; $c = count($p); $steps += $c;
            foreach ($p as $pl) $pagecount[$pl] = ($pagecount[$pl] ?? 0) + 1;
            $last = $p[$c - 1];
            if (!isset($en[$p[0]])) $en[$p[0]] = ['n' => 0, 'single' => 0, 'steps' => 0, 'ck' => 0];
            $en[$p[0]]['n']++; $en[$p[0]]['steps'] += $c; if ($c === 1) $en[$p[0]]['single']++;
            foreach ($cmap[$v['k']] ?? [] as $ck) { if ($ck[0] >= $v['ft'] - 5 && $ck[0] <= $v['lt'] + 1800 && ($ck[2] === 'Amazon' || $ck[2] === 'eBay')) { $en[$p[0]]['ck']++; break; } }
            if (!isset($ex[$last])) $ex[$last] = ['n' => 0, 'shop' => 0, 'ext' => 0, 'secs' => 0, 'ns' => 0, 'scr' => 0, 'nsc' => 0, 'single' => 0];
            $e =& $ex[$last]; $e['n']++;
            if ($c === 1) $e['single']++;
            $tk = $v['k'] . '|' . $v['lp'];
            if (isset($tmap[$tk])) { $e['secs'] += $tmap[$tk][0]; $e['ns']++; $e['scr'] += $tmap[$tk][1]; $e['nsc']++; }
            foreach ($cmap[$v['k']] ?? [] as $ck) {
                if ($ck[1] === $v['lp'] && $ck[0] >= $v['lt'] - 5 && $ck[0] <= $v['lt'] + 1800 && $ck[2] !== 'Eigene Seiten') { if ($ck[2] === 'Sonstige') $e['ext']++; else $e['shop']++; break; }
            }
            unset($e);
            if ($c === 1) $single++;
            $entry[$p[0]] = ($entry[$p[0]] ?? 0) + 1;
            $exit[$p[$c - 1]] = ($exit[$p[$c - 1]] ?? 0) + 1;
            $q = $v['ref'] !== '' ? $v['ref'] : 'direkt / unbekannt';
            $k = $q . '  →  ' . $p[0]; $src[$k] = ($src[$k] ?? 0) + 1;
            for ($i = 0; $i < $c - 1; $i++) { $k = $p[$i] . '  →  ' . $p[$i + 1]; $trans[$k] = ($trans[$k] ?? 0) + 1; }
            if ($c >= 3) { $k = $p[0] . '  →  ' . $p[1] . '  →  ' . $p[2]; $paths[$k] = ($paths[$k] ?? 0) + 1; }
        }
        $top = function ($a, $k = 10) { arsort($a); $o = []; foreach (array_slice($a, 0, $k, true) as $l => $v) $o[] = [$l, $v]; return $o; };
        ob_start();
        echo '<h2 style="margin-top:28px">Besucherfluss</h2><div class="ms-kpis">';
        foreach ([
            [number_format_i18n($n), 'Besuche (Pause über 30 Min = neuer Besuch)'],
            [number_format_i18n(round($steps / $n, 1), 1), 'Ø Seiten pro Besuch'],
            [round(100 * $single / $n) . ' %', 'Besuche mit nur einer Seite'],
            [round(100 * ($n - $single) / $n) . ' %', 'Besucher, die weiterklicken'],
        ] as $k) echo '<div class="ms-kpi"><b>' . esc_html($k[0]) . '</b><span>' . esc_html($k[1]) . '</span></div>';
        echo '</div>'; $kpi_html = ob_get_clean();
        ob_start(); echo '<div class="ms-grid2">';
        self::bars('Häufigste Übergänge (von → nach)', $top($trans, 15), '', true);
        self::bars('Typische Wege (3 Seiten)', $top($paths, 10), '', true);
        self::bars('Woher → auf welcher Seite gelandet', $top($src, 12), '', true);
        echo '</div>'; $grid_html = ob_get_clean();

        // Ein- und Ausstieg für den Anfang der Übersicht
        ob_start();
        uasort($en, fn($a, $b) => $b['n'] <=> $a['n']);
        echo '<div class="ms-grid2"><div class="ms-card ms-wide"><h2>Einstiegsseiten <small>(wo Besucher ankommen)</small></h2><table class="ms-tbl ms-fit ms-stack"><thead><tr><th>Seite</th><th class="num">Einstiege</th><th class="num">Anteil</th><th class="num" title="Besucher ging danach, ohne eine weitere Seite zu öffnen">nur diese Seite</th><th class="num">Ø Seiten</th><th class="num" title="Anteil der Besuche mit Klick zu Amazon oder eBay">Shop-Klick</th></tr></thead><tbody>';
        foreach (array_slice($en, 0, 10, true) as $pg => $e) echo '<tr><td class="ms-pgc">' . self::pg_cell($pg) . '</td><td class="num" data-l="Einstiege"><b>' . (int)$e['n'] . '</b></td><td class="num" data-l="Anteil">' . round(100 * $e['n'] / $n) . ' %</td><td class="num" data-l="nur diese Seite">' . round(100 * $e['single'] / $e['n']) . ' %</td><td class="num" data-l="Ø Seiten">' . number_format_i18n($e['steps'] / $e['n'], 1) . '</td><td class="num" data-l="Klick zu Amazon / eBay">' . round(100 * $e['ck'] / $e['n']) . ' %</td></tr>';
        echo '</tbody></table><p class="ms-note">Einstieg = erste Seite eines Besuchs (Pause über 30 Minuten = neuer Besuch). „Nur diese Seite“ = Besucher ging danach, ohne eine weitere Seite zu öffnen.</p></div>';
        $ex2 = $ex; uasort($ex2, fn($a, $b) => $b['n'] <=> $a['n']);
        echo '<div class="ms-card ms-wide"><h2>Ausstiegsseiten <small>(wo Besucher gehen)</small></h2><table class="ms-tbl ms-fit ms-stack"><thead><tr><th>Seite</th><th class="num">Ausstiege</th><th class="num">Ausstiegsrate</th><th class="num">davon zu Amazon / eBay</th></tr></thead><tbody>';
        foreach (array_slice($ex2, 0, 10, true) as $pg => $e) { $vp = $pagecount[$pg] ?? 0; echo '<tr><td class="ms-pgc">' . self::pg_cell($pg) . '</td><td class="num" data-l="Ausstiege"><b>' . (int)$e['n'] . '</b></td><td class="num" data-l="Ausstiegsrate">' . ($vp ? round(100 * $e['n'] / $vp) . ' %' : '–') . '</td><td class="num" data-l="davon zu Amazon / eBay">' . (int)$e['shop'] . '</td></tr>'; }
        echo '</tbody></table><p class="ms-note">Mehr dazu (Zeit, Scrolltiefe, auffällige Seiten) im Reiter „Verhalten auf den Seiten“.</p></div></div>';
        $ee_html = ob_get_clean();

        // Ausstiege
        ob_start();
        $exits_total = array_sum(array_column($ex, 'n'));
        $avg_rate = $steps ? $exits_total / $steps : 0;
        uasort($ex, fn($a, $b) => $b['n'] <=> $a['n']);
        echo '<div class="ms-card"><h2>Wo verlassen Besucher die Seite?</h2><table class="ms-tbl ms-fit ms-stack"><thead><tr><th>Seite</th><th class="num">Aufrufe</th><th class="num">Ausstiege</th><th class="num">Ausstiegsrate</th><th class="num">davon zu Amazon / eBay</th><th class="num">davon zu anderen externen Seiten</th><th class="num">Ø Zeit auf der Seite</th><th class="num">Ø Scrolltiefe</th><th></th></tr></thead><tbody>';
        foreach (array_slice($ex, 0, 20, true) as $pg => $e) {
            $views_p = $pagecount[$pg] ?? 0; $rate = $views_p ? $e['n'] / $views_p : 0;
            $hint = ($views_p >= 20 && $rate > 1.25 * $avg_rate) ? '<span class="ms-pill ms-p-eBay">auffällig hoch</span>' : '';
            echo '<tr><td class="ms-pgc">' . self::pg_cell($pg) . '</td><td class="num" data-l="Aufrufe">' . (int)$views_p . '</td><td class="num" data-l="Ausstiege"><b>' . (int)$e['n'] . '</b></td><td class="num" data-l="Ausstiegsrate">' . round(100 * $rate) . ' %</td><td class="num" data-l="davon zu Amazon / eBay">' . (int)$e['shop'] . '</td><td class="num" data-l="davon zu anderen externen Seiten">' . (int)$e['ext'] . '</td><td class="num" data-l="Ø Zeit auf der Seite">' . ($e['ns'] ? self::fmt_time($e['secs'] / $e['ns']) : '–') . '</td><td class="num" data-l="Ø Scrolltiefe">' . ($e['nsc'] ? round($e['scr'] / $e['nsc']) . ' %' : '–') . '</td><td>' . $hint . '</td></tr>';
        }
        echo '</tbody></table><p class="ms-note">Ausstieg = letzte Seite eines Besuchs (30 Minuten ohne weiteren Aufruf, oder Klick auf einen externen Link). Die Ausstiegsrate ist der Anteil der Aufrufe einer Seite, nach denen der Besuch dort endet; im Durchschnitt aller Seiten ' . round(100 * $avg_rate) . ' %. „Auffällig hoch" = mehr als das 1,25-Fache des Durchschnitts bei mindestens 20 Aufrufen. Die Zeit und die Scrolltiefe beziehen sich auf die Besuche, die auf dieser Seite enden: Wer früh aufhört zu scrollen, springt eher inhaltlich ab, wer weit gescrollt hat und zu Amazon/eBay geht, hat die Seite erfolgreich genutzt.</p></div>';
        $exit_html = ob_get_clean();
        $warn = count($rows) >= 60000 ? '<p class="ms-note">Hinweis: Es wurden nur die ersten 60.000 Aufrufe ausgewertet. Wähle einen kürzeren Zeitraum.</p>' : '';
        return ['kpi' => $kpi_html, 'exit' => $exit_html, 'grid' => $grid_html, 'warn' => $warn, 'ee' => $ee_html];
    }


    // ---------- Import früherer Daten (Google-Analytics-CSV, nur Tageszahlen) ----------
    /** Seite zu einem GA-Property-Namen finden (z. B. „Slughelp“ → slughelp.com, „Aide_limaces“ → aide-limaces.info); leer = unklar */
    static function site_for_property($prop) {
        $n = fn($x) => preg_replace('/[^a-z0-9]/', '', mb_strtolower((string)$x));
        $p = $n($prop); if ($p === '') return '';
        $found = [];
        foreach (array_keys(self::allowed_sites()) as $d) { $b = $n(preg_replace('/\.[a-z]{2,}$/', '', $d)); if ($b !== '' && ($p === $b || strpos($p, $b) === 0 || strpos($b, $p) === 0)) $found[] = $d; }
        return count($found) === 1 ? $found[0] : '';
    }

    static function ga_num($v) { return (int)preg_replace('/\D/', '', (string)$v); }

    static function ga_date($v) {
        $v = trim((string)$v);
        if (preg_match('/^(\d{4})-?(\d{2})-?(\d{2})$/', $v, $m)) return "$m[1]-$m[2]-$m[3]";
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $v, $m)) return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        return '';
    }

    static function ga_secs($v) {
        $v = trim((string)$v);
        if (preg_match('/^(\d+):(\d{2}):(\d{2})$/', $v, $m)) return $m[1] * 3600 + $m[2] * 60 + $m[3];
        if (preg_match('/^(\d+):(\d{2})$/', $v, $m)) return $m[1] * 60 + $m[2];
        return (int)round((float)str_replace(',', '.', $v));
    }

    static function ga_import($file, $site) {
        global $wpdb;
        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!$lines) return 'Die Datei ist leer oder nicht lesbar.';
        $rows = []; $start = ''; $end = ''; $prop = '';
        foreach ($lines as $l) {
            $l = preg_replace('/^\xEF\xBB\xBF/', '', $l);
            if ($l === '') continue;
            if ($l[0] === '#' && preg_match('/^#\s*(?:property(?:\s*name)?|eigenschaft)\s*:\s*(.+)$/iu', $l, $pm)) $prop = trim($pm[1]);
            if ($l[0] === '#') { // GA4-Kopfzeilen: „# Startdatum: 20231027“, „# Enddatum: 20231123“
                if (preg_match('/(?:startdatum|start date)\s*:\s*(\d{4}-?\d{2}-?\d{2})/iu', $l, $m)) $start = self::ga_date($m[1]);
                if (preg_match('/(?:enddatum|end date)\s*:\s*(\d{4}-?\d{2}-?\d{2})/iu', $l, $m)) $end = self::ga_date($m[1]);
                if (($start === '' || $end === '') && preg_match('/(\d{4}-?\d{2}-?\d{2})\s*[-–—]\s*(\d{4}-?\d{2}-?\d{2})/u', $l, $m)) { $start = self::ga_date($m[1]); $end = self::ga_date($m[2]); } // Erkunden: „# 20261110-20261120“
                continue;
            }
            $rows[] = $l;
        }
        if (count($rows) < 2) return 'Keine Datenzeilen gefunden.';
        if ($prop !== '') { // Kopfzeile „Property: …“ gegen die gewählte Seite prüfen (Verwechslungen verhindern)
            $hit = self::site_for_property($prop);
            if ($hit !== '' && $hit !== $site) return 'Abgebrochen: Laut Kopfzeile gehört die Datei zur Property „' . $prop . '“ (' . $hit . '), ausgewählt ist aber ' . $site . '. Bitte die richtige Seite wählen.';
        }
        $delim = ','; $best = 0;
        foreach ([',', ';', "\t"] as $d) { $c = substr_count($rows[0], $d); if ($c > $best) { $best = $c; $delim = $d; } }
        $head = array_map(fn($h) => mb_strtolower(trim($h)), str_getcsv($rows[0], $delim));
        $col = ['date' => -1, 'month' => -1, 'path' => -1, 'views' => -1, 'users' => -1, 'secs' => -1, 'tot' => -1, 'ev' => -1];
        foreach ($head as $i => $h) {
            if ($col['month'] < 0 && preg_match('/(jahr und monat|jahr-monat|year month|yearmonth|year-month)/u', $h)) $col['month'] = $i;
            elseif ($col['date'] < 0 && preg_match('/^(datum|date|tag|day)(\b|$)/u', $h)) $col['date'] = $i;
            elseif ($col['path'] < 0 && preg_match('/(seitenpfad|page path|pagepath|landingpage|zielseite|^seite$|^page$)/u', $h)) $col['path'] = $i;
            elseif ($col['views'] < 0 && preg_match('/^(aufrufe|views|seitenaufrufe|screen ?page ?views|pageviews|ansichten)/u', $h)) $col['views'] = $i;
            elseif ($col['tot'] < 0 && preg_match('/^(nutzerinteraktionsdauer|user engagement|gesamte interaktionsdauer)/u', $h)) $col['tot'] = $i;
            elseif ($col['secs'] < 0 && preg_match('/(durchschnittliche interaktionsdauer|average engagement time|durchschn\. besuchszeit|avg\. time on page|durchschnittliche verweildauer)/u', $h)) $col['secs'] = $i;
            elseif ($col['users'] < 0 && preg_match('/(aktive nutzer|active users|^nutzer$|^users$|gesamtzahl der nutzer|total users|besucher)/u', $h)) $col['users'] = $i;
            if ($col['ev'] < 0 && preg_match('/^(ereignisanzahl|event count|sitzungen|sessions)$/u', $h)) $col['ev'] = $i;
        }
        // Dimensions-Export (Land, Gerät, Browser, Kanal, Quelle/Medium, Ereignis): nur ohne Seitenpfad
        $dim = ''; $dcol = -1;
        if ($col['path'] < 0) {
            $dimre = ['land' => '/^(land|country)$/u', 'geraet' => '/^(gerätekategorie|device category)$/u', 'browser' => '/^browser$/u', 'kanal' => '/(kanal-?gruppe|channel[ -]?(group|gruppe))/u', 'quelle' => '/(quelle\s*\/\s*-?\s*medium|source\s*\/\s*medium)/u', 'event' => '/^(ereignisname|event name)$/u'];
            foreach ($head as $i => $h) foreach ($dimre as $k => $re) if ($dcol < 0 && preg_match($re, $h)) { $dim = $k; $dcol = $i; }
            if ($dcol >= 0 && $col['views'] < 0) $col['views'] = $col['ev'] >= 0 ? $col['ev'] : $col['users'];
        }
        if ($col['users'] < 0) foreach ($head as $i => $h) if ($col['users'] < 0 && preg_match('/(nutzer|users)/u', $h) && !preg_match('/(neue|new|pro|per|interaktion|engagement)/u', $h)) $col['users'] = $i;
        $found = implode(', ', $head);
        if ($col['views'] < 0) return 'Spalte „Aufrufe“ (englisch: Views) nicht gefunden. Gefundene Spalten: ' . $found;
        $agg = ($col['date'] < 0 && $col['month'] < 0);
        if ($agg && ($start === '' || $end === '')) return 'Der Export hat keine Spalte „Datum“ und in den Kopfzeilen keinen Zeitraum (Startdatum/Enddatum). Bitte den Export mit Datum oder direkt aus der GA-Oberfläche (CSV) erzeugen. Gefundene Spalten: ' . $found;
        $data = []; $min = '9999-99-99'; $max = '0000-00-00';
        foreach (array_slice($rows, 1) as $l) {
            $c = str_getcsv($l, $delim);
            $to = null;
            if ($agg) { $day = $start; $to = $end; }
            elseif ($col['month'] >= 0) {
                $mv = preg_replace('/\D/', '', (string)($c[$col['month']] ?? ''));
                if (strlen($mv) !== 6) continue;
                $day = substr($mv, 0, 4) . '-' . substr($mv, 4, 2) . '-01'; $to = gmdate('Y-m-t', strtotime($day));
            } else {
                $day = self::ga_date($c[$col['date']] ?? '');
                if ($day === '') continue; // Summenzeilen („Insgesamt“) und Leerzeilen
            }
            $val = '';
            if ($dcol >= 0) { $val = mb_substr(trim((string)($c[$dcol] ?? '')), 0, 120); if ($val === '' || preg_match('/^(insgesamt|total|gesamt)$/iu', $val)) continue; }
            $path = $col['path'] >= 0 ? substr(wp_parse_url('http://x' . trim((string)($c[$col['path']] ?? '')), PHP_URL_PATH) ?: '/', 0, 255) : '';
            if ($col['path'] >= 0 && trim((string)($c[$col['path']] ?? '')) === '') continue;
            $us = $col['users'] >= 0 ? self::ga_num($c[$col['users']] ?? 0) : 0;
            $sc = $col['tot'] >= 0 ? self::ga_secs($c[$col['tot']] ?? 0) : ($col['secs'] >= 0 ? self::ga_secs($c[$col['secs']] ?? 0) * max(1, $us) : 0);
            $data[] = [$day, $path, self::ga_num($c[$col['views']] ?? 0), $us, $sc, $to, $dim, $val];
            if ($day < $min) $min = $day; if (($to ?: $day) > $max) $max = $to ?: $day;
        }
        if (!$data) return 'Keine gültigen Zeilen (Datum nicht lesbar). Gefundene Spalten: ' . $found;
        $g = self::table_ga();
        $pc = $col['path'] >= 0 ? "path <> ''" : "path = ''"; // Gesamtzahlen je Tag und Zahlen je Seite ersetzen sich nicht gegenseitig
        // Ersetzt nur Gleiches: Tageswerte desselben Zeitraums, Zeiträume mit gleichem Start und Ende
        $periods = []; foreach ($data as $d) $periods[$d[0] . '|' . ($d[5] ?? '')] = [$d[0], $d[5]];
        if ($agg || $col['month'] >= 0) { foreach ($periods as $pp) $wpdb->query($wpdb->prepare("DELETE FROM $g WHERE site = %s AND dim = %s AND $pc AND day = %s AND to_day = %s", $site, $dim, $pp[0], $pp[1])); }
        else $wpdb->query($wpdb->prepare("DELETE FROM $g WHERE site = %s AND dim = %s AND $pc AND to_day IS NULL AND day BETWEEN %s AND %s", $site, $dim, $min, $max));
        foreach (array_chunk($data, 200) as $chunk) {
            $vals = []; $args = [];
            foreach ($chunk as $d) {
                if ($d[5] === null) { $vals[] = '(%s,%s,%s,%d,%d,%d,NULL,%s,%s)'; array_push($args, $d[0], $site, $d[1], $d[2], $d[3], $d[4], $d[6], $d[7]); }
                else { $vals[] = '(%s,%s,%s,%d,%d,%d,%s,%s,%s)'; array_push($args, $d[0], $site, $d[1], $d[2], $d[3], $d[4], $d[5], $d[6], $d[7]); }
            }
            $wpdb->query($wpdb->prepare("INSERT INTO $g (day, site, path, views, users, secs, to_day, dim, val) VALUES " . implode(',', $vals), $args));
        }
        $dn = ['land' => 'Länder', 'geraet' => 'Geräte', 'browser' => 'Browser', 'kanal' => 'Kanäle', 'quelle' => 'Quellen', 'event' => 'Ereignisse'];
        return count($data) . ' Zeilen importiert' . ($dim !== '' ? ' (' . $dn[$dim] . ')' : '') . ($agg ? ' (Zeitraum ' . $start . ' bis ' . $end . ', Summe je Seite)' : ' (' . $min . ' bis ' . $max . ')') . '. Frühere Importe desselben Zeitraums für diese Seite wurden ersetzt.';
    }

    static function ga_report($sel) {
        global $wpdb;
        $g = self::table_ga();
        $where = $sel ? $wpdb->prepare("WHERE dim = '' AND site = %s", $sel) : "WHERE dim = ''";
        if (!(int)$wpdb->get_var("SELECT COUNT(*) FROM $g $where")) return;
        $mw = ($where ? $where . ' AND ' : 'WHERE ') . '(to_day IS NULL OR SUBSTRING(day, 1, 7) = SUBSTRING(to_day, 1, 7))'; // Tageswerte und Monatssummen
        $per = $wpdb->get_results("SELECT SUBSTRING(day, 1, 7) m, SUM(views) v, SUM(users) u FROM $g $mw GROUP BY SUBSTRING(day, 1, 7) ORDER BY m");
        $rng = $wpdb->get_row("SELECT MIN(day) a, MAX(day) b FROM $g $where");
        echo '<div class="ms-card"><h2>Früherer Zeitraum <small>(aus Google Analytics importiert, ' . esc_html($rng->a . ' bis ' . $rng->b) . ')</small></h2>';
        $mx = 1; foreach ($per as $p) $mx = max($mx, (int)$p->v);
        foreach ($per as $p) echo '<div class="ms-row"><span class="n">' . esc_html($p->m) . '</span><div class="ms-bar"><i style="width:' . round(100 * $p->v / $mx) . '%"></i></div><span class="v">' . number_format_i18n((int)$p->v) . '</span></div>';
        $w2 = $sel ? $wpdb->prepare("WHERE dim = '' AND site = %s AND path <> '' AND to_day IS NULL", $sel) : "WHERE dim = '' AND path <> '' AND to_day IS NULL";
        $top = $wpdb->get_results("SELECT path, SUM(views) v FROM $g $w2 GROUP BY path ORDER BY v DESC LIMIT 15");
        if ($top) {
            echo '<table class="ms-tbl" style="margin-top:12px"><thead><tr><th>Seite</th><th class="num">Aufrufe</th></tr></thead><tbody>';
            foreach ($top as $r) echo '<tr><td class="ms-pgc">' . self::pg_cell($r->path, $sel) . '</td><td class="num">' . number_format_i18n((int)$r->v) . '</td></tr>';
            echo '</tbody></table>';
        }
        echo '<p class="ms-note">Balken = Seitenaufrufe pro Monat laut Google Analytics. Diese Zahlen sind nur Tagessummen aus dem Export und werden nicht mit den eigenen Daten vermischt; Google zählt anders (Cookies, Sitzungen, ohne Bot-Filter dieses Plugins), die Werte sind deshalb nur grob vergleichbar.</p></div>';
        // Zeiträume mit Summen je Seite (Exporte ohne Tageswerte)
        $aw = ($sel ? $wpdb->prepare("WHERE dim = '' AND site = %s AND ", $sel) : "WHERE dim = '' AND ") . "to_day IS NOT NULL AND SUBSTRING(day, 1, 7) <> SUBSTRING(to_day, 1, 7)";
        $pers = $wpdb->get_results("SELECT site, day, to_day, SUM(views) v, SUM(users) u FROM $g $aw GROUP BY site, day, to_day ORDER BY to_day DESC LIMIT 6");
        foreach ($pers as $pr) {
            $tp = $wpdb->get_results($wpdb->prepare("SELECT path, views v, users u FROM $g WHERE dim = '' AND site = %s AND day = %s AND to_day = %s AND path <> '' ORDER BY views DESC LIMIT 10", $pr->site, $pr->day, $pr->to_day));
            echo '<div class="ms-card"><h2>Seiten im Zeitraum <small>(Google-Export ' . esc_html($pr->day . ' bis ' . $pr->to_day . ($sel ? '' : ', ' . $pr->site)) . ': ' . number_format_i18n((int)$pr->v) . ' Aufrufe)</small></h2><table class="ms-tbl"><thead><tr><th>Seite</th><th class="num">Aufrufe</th><th class="num">Nutzer</th></tr></thead><tbody>';
            foreach ($tp as $r) echo '<tr><td class="ms-pgc">' . self::pg_cell($r->path, $pr->site) . '</td><td class="num">' . number_format_i18n((int)$r->v) . '</td><td class="num">' . number_format_i18n((int)$r->u) . '</td></tr>';
            echo '</tbody></table></div>';
        }
    }

    // ---------- Reiter „Vergleich mit Google“: GA-Import gegen eigene Messung ----------
    static function shift_month($d, $m) {
        $dt = new DateTime($d . ' 00:00:00', new DateTimeZone('UTC')); $day = (int)$dt->format('j');
        $dt->modify('first day of this month'); $dt->modify('-' . (int)$m . ' months');
        $dt->setDate((int)$dt->format('Y'), (int)$dt->format('n'), min($day, (int)$dt->format('t')));
        return $dt->format('Y-m-d');
    }

    static function cmp_path($p) { $p = strtolower(trim((string)strtok((string)$p, '?#'))); $p = rtrim($p, '/'); return $p === '' ? '/' : $p; }

    static function cmp_pct($a, $b) { return $b > 0 ? round(100 * ($a - $b) / $b) : null; }

    static function cmp_cell($a, $b) {
        $p = self::cmp_pct($a, $b);
        if ($p === null) return '–';
        $c = abs($p) > 30 ? '#d63638' : (abs($p) > 10 ? '#dba617' : '#00a32a');
        return '<span style="color:' . $c . ';font-weight:600">' . ($p > 0 ? '+' : '') . $p . ' %</span>';
    }

    /** Wert aus einem GA-Dimensionsbericht in denselben Schlüssel wie beim Plugin umsetzen */
    static function cmp_key($dim, $v) {
        $l = mb_strtolower(trim((string)$v));
        if ($l === '' || $l === '(not set)' || $l === '(nicht festgelegt)' || $l === 'unbekannt') return 'unbekannt';
        if ($dim === 'geraet') return in_array($l, ['mobile', 'smartphone', 'mobil'], true) ? 'mobil' : $l;
        if ($dim === 'browser') return preg_match('/^[a-z]+/', $l, $m) ? $m[0] : $l;
        if ($dim === 'kanal') {
            if (preg_match('/social/', $l)) return 'Soziale Netze';
            if (preg_match('/search|suche/', $l)) return 'Suchmaschinen';
            if (preg_match('/direct|direkt/', $l)) return 'Direkt';
            if (preg_match('/referral|verweis/', $l)) return 'Verweise';
            return 'Sonstige';
        }
        if ($dim === 'quelle') { $src = trim(explode('/', $l)[0]); if (in_array($src, ['(direct)', '(direkt)', ''], true)) return mb_strtolower(self::ref_name('')); return mb_strtolower(self::ref_name(preg_replace('/^(www|l|m)\./', '', $src))); }
        return $l;
    }

    /** Masteranalyse: Google-Vergleich aller Seiten in einer Tabelle (Zentrale), eine Zeile je Seite plus Summe und Gesamtkurve */
    static function master_compare($from, $to, $hw, $base, $nav) {
        global $wpdb;
        $t = self::table(); $g = self::table_ga();
        $today = gmdate('Y-m-d');
        $ga = []; // [site][day] = Aufrufe laut Google
        foreach ($wpdb->get_results($wpdb->prepare("SELECT site, day, SUM(CASE WHEN path = '' THEN views ELSE 0 END) a FROM $g WHERE dim = '' AND to_day IS NULL AND day >= %s AND day <= %s GROUP BY site, day", $from, $to)) as $r) if ((int)$r->a > 0) $ga[$r->site][$r->day] = (int)$r->a;
        $gsites = $wpdb->get_col("SELECT DISTINCT site FROM $g ORDER BY site");
        if (!$gsites) return '<p class="ms-note">Noch keine Google-Daten importiert.</p>';
        $first = []; foreach ($wpdb->get_results("SELECT site, MIN(day) d FROM $t WHERE kind='view' GROUP BY site") as $r) $first[$r->site] = $r->d;
        $h = []; foreach ($wpdb->get_results($wpdb->prepare("SELECT site, day, COUNT(*) v FROM $t WHERE kind='view' AND day >= %s AND day <= %s", $from, $to) . $hw . ' GROUP BY site, day') as $r) $h[$r->site][$r->day] = (int)$r->v;
        $x = []; foreach ($wpdb->get_results($wpdb->prepare("SELECT site, day, COUNT(*) t, SUM(CASE WHEN via = 'bot' THEN 1 ELSE 0 END) b FROM $t WHERE kind='view' AND day >= %s AND day <= %s GROUP BY site, day", $from, $to)) as $r) $x[$r->site][$r->day] = [(int)$r->t, (int)$r->b, 0];
        foreach ($wpdb->get_results($wpdb->prepare("SELECT site, day, COUNT(*) n FROM $t WHERE kind='robot' AND via = 'js' AND day >= %s AND day <= %s GROUP BY site, day", $from, $to)) as $r) { $x[$r->site][$r->day] ??= [0, 0, 0]; $x[$r->site][$r->day][2] = (int)$r->n; }
        $imp = []; foreach ($wpdb->get_results("SELECT site, dim, COUNT(*) n, MIN(day) a, MAX(day) b FROM $g GROUP BY site, dim") as $r) $imp[$r->site][$r->dim] = [(int)$r->n, $r->a, $r->b];
        $dimn = ['geraet' => 'Gerät', 'land' => 'Land', 'browser' => 'Browser', 'quelle' => 'Quelle', 'kanal' => 'Kanal', 'ereignis' => 'Ereignisse'];
        $rows = []; $tot = ['g' => 0, 'h' => 0, 'a' => 0, 'r' => 0, 'q' => 0, 'n' => 0]; $curve = [];
        foreach ($gsites as $site) {
            $days = []; foreach (($ga[$site] ?? []) as $d => $v) if (isset($first[$site]) && $d >= $first[$site] && $d < $today) $days[] = $d;
            sort($days);
            $sg = $sh = $sa = $sr = $sq = 0;
            foreach ($days as $d) {
                $hh = $h[$site][$d] ?? 0; $xx = $x[$site][$d] ?? [0, 0, 0]; $q = max(0, $xx[0] - $xx[1] - $hh); $rb = $xx[1] + $xx[2];
                $sg += $ga[$site][$d]; $sh += $hh; $sq += $q; $sr += $rb; $sa += $hh + $q + $rb;
                $curve[$d] ??= [0, 0, 0]; $curve[$d][0] += $ga[$site][$d]; $curve[$d][1] += $hh; $curve[$d][2] += $hh + $q + $rb;
            }
            $tot['g'] += $sg; $tot['h'] += $sh; $tot['a'] += $sa; $tot['r'] += $sr; $tot['q'] += $sq; $tot['n'] += count($days);
            $rows[] = [$site, $days, $sg, $sh, $sq, $sr, $sa];
        }
        ob_start();
        echo '<div class="ms-card"><h2>Masteranalyse: Google gegen Plugin, alle Seiten</h2><p class="ms-note">Zeitraum ' . esc_html($from . ' bis ' . $to) . '. Je Seite nur Tage, an denen Google-Daten importiert sind und das Plugin schon gemessen hat. „Menschen“ wie in der Übersicht; „alles“ = Menschen + ruhige Besucher ohne Bewegung + Roboter mit Skript. Roboteranteil = Roboter und ruhige Besucher an „alles“. Seite anklicken für den Einzelvergleich.</p>';
        echo '<div class="ms-kpis">';
        foreach ([[number_format_i18n($tot['g']), 'Aufrufe laut Google (alle Seiten)'], [number_format_i18n($tot['h']), 'Plugin, nur Menschen'], [self::cmp_cell($tot['h'], $tot['g']), 'Menschen gegenüber Google'], [number_format_i18n($tot['a']), 'Plugin, alle Gruppen'], [self::cmp_cell($tot['a'], $tot['g']), 'alle Gruppen gegenüber Google'], [count($rows), 'Seiten mit Google-Daten']] as $k) echo '<div class="ms-kpi"><b>' . $k[0] . '</b><span>' . esc_html($k[1]) . '</span></div>';
        echo '</div>';
        ksort($curve); $n = count($curve);
        if ($n > 0) {
            $mx = 1; foreach ($curve as $c) $mx = max($mx, $c[0], $c[1], $c[2]);
            $W = 720; $H = 150; $pts = ['#2271b1' => [], '#d63638' => [], '#8c3fb5' => []]; $i = 0;
            foreach ($curve as $d => $c) { $xx = $n > 1 ? 10 + $i * ($W - 20) / ($n - 1) : $W / 2; $i++; $pts['#2271b1'][] = round($xx, 1) . ',' . round($H - 12 - ($H - 24) * $c[0] / $mx, 1); $pts['#d63638'][] = round($xx, 1) . ',' . round($H - 12 - ($H - 24) * $c[1] / $mx, 1); $pts['#8c3fb5'][] = round($xx, 1) . ',' . round($H - 12 - ($H - 24) * $c[2] / $mx, 1); }
            echo '<svg viewBox="0 0 ' . $W . ' ' . $H . '" style="width:100%;max-width:' . $W . 'px;height:auto" role="img" aria-label="Aufrufe je Tag, alle Seiten, Google gegen Plugin">';
            foreach ($pts as $col => $pp) echo '<polyline fill="none" stroke="' . $col . '" stroke-width="2"' . ($col === '#8c3fb5' ? ' stroke-dasharray="5 4"' : '') . ' points="' . implode(' ', $pp) . '"/>';
            echo '</svg><p class="ms-note"><span style="color:#2271b1">■</span> Google &nbsp; <span style="color:#d63638">■</span> Plugin nur Menschen &nbsp; <span style="color:#8c3fb5">■</span> Plugin alle Gruppen &nbsp; (Summe aller Seiten je Tag, Höhe bis ' . number_format_i18n($mx) . ')</p>';
        }
        echo '<table class="ms-tbl"><thead><tr><th>Seite</th><th>Tage verglichen</th><th class="num">Google</th><th class="num">Menschen</th><th class="num">Unterschied</th><th class="num">alles</th><th class="num">Unterschied</th><th class="num">Roboteranteil</th><th>Importiert von Google</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            [$site, $days, $sg, $sh, $sq, $sr, $sa] = $r;
            $st = []; foreach (($imp[$site] ?? []) as $dm => $v) { $lab = $dm === '' ? 'Seiten und Tage' : ($dimn[$dm] ?? $dm); $st[] = esc_html($lab) . ' (' . esc_html($v[1] . ' bis ' . $v[2]) . ')'; }
            echo '<tr><td><a href="' . esc_url(add_query_arg($nav + ['seite' => $site], $base)) . '">' . esc_html($site) . '</a></td><td>' . ($days ? count($days) . ' (' . esc_html($days[0] . ' bis ' . $days[count($days) - 1]) . ')' : '–') . '</td>';
            if ($days) echo '<td class="num">' . number_format_i18n($sg) . '</td><td class="num">' . number_format_i18n($sh) . '</td><td class="num">' . self::cmp_cell($sh, $sg) . '</td><td class="num">' . number_format_i18n($sa) . '</td><td class="num">' . self::cmp_cell($sa, $sg) . '</td><td class="num">' . ($sa > 0 ? round(100 * ($sq + $sr) / $sa) . ' %' : '–') . '</td>';
            else echo '<td colspan="6">keine gemeinsamen Tage im Zeitraum</td>';
            echo '<td>' . implode(', ', $st) . '</td></tr>';
        }
        if ($tot['n']) echo '<tr><td><b>Summe</b></td><td>' . (int)$tot['n'] . ' Seitentage</td><td class="num"><b>' . number_format_i18n($tot['g']) . '</b></td><td class="num"><b>' . number_format_i18n($tot['h']) . '</b></td><td class="num">' . self::cmp_cell($tot['h'], $tot['g']) . '</td><td class="num"><b>' . number_format_i18n($tot['a']) . '</b></td><td class="num">' . self::cmp_cell($tot['a'], $tot['g']) . '</td><td class="num">' . ($tot['a'] > 0 ? round(100 * ($tot['q'] + $tot['r']) / $tot['a']) . ' %' : '–') . '</td><td></td></tr>';
        echo '</tbody></table><p class="ms-note">Grün: bis 10 % Unterschied, gelb: bis 30 %, rot: darüber. Seiten ohne Google-Import fehlen hier (z. B. neue Seiten, die nie Google Analytics hatten).</p></div>';
        return ob_get_clean();
    }

    static function compare_report($sel, $from, $to, $hw, $base, $nav) {
        global $wpdb;
        $t = self::table(); $g = self::table_ga();
        ob_start();
        echo '<div class="ms-card"><h2>Vergleich: Google Analytics gegen dieses Plugin</h2>';
        $gsites = $wpdb->get_col("SELECT DISTINCT site FROM $g ORDER BY site");
        if ($sel === '') {
            echo '<p class="ms-note">Seite oben wählen für den Einzelvergleich, oder unten die Masteranalyse über alle Seiten.</p></div>';
            echo self::master_compare($from, $to, $hw, $base, $nav);
            return ob_get_clean();
        }
        if (!in_array($sel, $gsites, true)) { echo '<p>Für ' . esc_html($sel) . ' wurden noch keine Google-Daten importiert (Einstellungen, „Früheren Zeitraum aus Google Analytics importieren“).</p></div>'; return ob_get_clean(); }
        $today = gmdate('Y-m-d');
        $pfirst = (string)$wpdb->get_var($wpdb->prepare("SELECT MIN(day) FROM $t WHERE kind='view' AND site = %s", $sel));
        $ga = [];
        foreach ($wpdb->get_results($wpdb->prepare("SELECT day, SUM(CASE WHEN path = '' THEN views ELSE 0 END) a, SUM(CASE WHEN path <> '' THEN views ELSE 0 END) b, SUM(CASE WHEN path = '' THEN users ELSE 0 END) u, SUM(CASE WHEN path = '' THEN 1 ELSE 0 END) np FROM $g WHERE site = %s AND dim = '' AND to_day IS NULL AND day >= %s AND day <= %s GROUP BY day ORDER BY day", $sel, $from, $to)) as $r) $ga[$r->day] = [(int)($r->np > 0 ? $r->a : $r->b), $r->np > 0 ? (int)$r->u : null];
        $pl = [];
        foreach ($wpdb->get_results($wpdb->prepare("SELECT day, COUNT(*) v, " . (self::$pure ? '0' : 'COUNT(DISTINCT visitor)') . " u FROM $t WHERE kind='view' AND site = %s AND day >= %s AND day <= %s", $sel, $from, $to) . $hw . ' GROUP BY day') as $r) $pl[$r->day] = [(int)$r->v, (int)$r->u];
        // Roboter getrennt: ruhig (kein Bewegungssignal), als Roboter erkannte Aufrufe (Browser-Automatik), Roboter mit Skript (UA-Liste), Roboter nur serverseitig (Google sieht sie nie)
        $px = [];
        foreach ($wpdb->get_results($wpdb->prepare("SELECT day, COUNT(*) t, SUM(CASE WHEN via = 'bot' THEN 1 ELSE 0 END) b FROM $t WHERE kind='view' AND site = %s AND day >= %s AND day <= %s GROUP BY day", $sel, $from, $to)) as $r) $px[$r->day] = ['t' => (int)$r->t, 'b' => (int)$r->b, 'rj' => 0, 'rs' => 0];
        foreach ($wpdb->get_results($wpdb->prepare("SELECT day, via, COUNT(*) n FROM $t WHERE kind='robot' AND site = %s AND day >= %s AND day <= %s GROUP BY day, via", $sel, $from, $to)) as $r) { $px[$r->day] ??= ['t' => 0, 'b' => 0, 'rj' => 0, 'rs' => 0]; $px[$r->day][$r->via === 'js' ? 'rj' : 'rs'] += (int)$r->n; }
        $grp = function ($d) use ($pl, $px) { $h = $pl[$d][0] ?? 0; $x = $px[$d] ?? ['t' => 0, 'b' => 0, 'rj' => 0, 'rs' => 0]; $q = max(0, $x['t'] - $x['b'] - $h); return ['h' => $h, 'q' => $q, 'r' => $x['b'] + $x['rj'], 'rs' => $x['rs'], 'all' => $h + $q + $x['b'] + $x['rj']]; };
        $days = [];
        foreach ($ga as $d => $x) if ($pfirst !== '' && $d >= $pfirst && $d < $today && $x[0] > 0) $days[] = $d;
        sort($days);
        echo '<p class="ms-note">Seite: <b>' . esc_html($sel) . '</b>. Verglichen wird der gewählte Zeitraum (' . esc_html($from . ' bis ' . $to) . '), nur an Tagen, an denen beide Systeme gemessen haben' . ($pfirst !== '' ? ' (Plugin misst auf dieser Seite seit ' . esc_html($pfirst) . ')' : '') . '. Plugin: „Menschen“ wie in der Übersicht, dazu getrennt „ruhig“ (Besucher ohne Mausbewegung, Scrollen oder Tippen) und „Roboter“ (Browser-Automatik und Roboter mit Skript). Der Schalter „Roboter einbeziehen“ oben gilt hier nicht, alle Gruppen stehen nebeneinander. Tage nach UTC, Google nach der Zeitzone der Property: am Tagesrand sind kleine Verschiebungen normal.</p>';
        if (!$days) {
            echo '<p>In diesem Zeitraum gibt es noch keine Tage mit Zahlen aus beiden Systemen. Für Tage braucht der GA-Export die Spalte „Datum“ (Berichte, Seiten und Bildschirme, zweite Dimension Datum) und der Zeitraum oben muss die Parallelzeit enthalten.</p>';
        } else {
            $sg = $sp = $ug = $up = 0; $ratios = []; $sq = $sr = $sa = $srs = 0;
            foreach ($days as $d) { $a = $ga[$d][0]; $b = $pl[$d][0] ?? 0; $gg = $grp($d); $sq += $gg['q']; $sr += $gg['r']; $sa += $gg['all']; $srs += $gg['rs']; $sg += $a; $sp += $b; $ratios[] = $a > 0 ? $b / $a : 0; if ($ga[$d][1] !== null) { $ug += $ga[$d][1]; $up += $pl[$d][1] ?? 0; } }
            sort($ratios); $med = $ratios[(int)floor((count($ratios) - 1) / 2)];
            echo '<div class="ms-kpis">';
            foreach ([[number_format_i18n($sg), 'Aufrufe laut Google'], [number_format_i18n($sp), 'Aufrufe laut Plugin'], [self::cmp_cell($sp, $sg), 'nur Menschen gegenüber Google'], [number_format_i18n($sa), 'Plugin mit allen Gruppen (Menschen, ruhig, Roboter)'], [self::cmp_cell($sa, $sg), 'Plugin mit allen Gruppen gegenüber Google'], [round(100 * ($med - 1)) . ' %', 'typische Abweichung je Tag (Median)'], [count($days), 'Tage verglichen']] as $k) echo '<div class="ms-kpi"><b>' . $k[0] . '</b><span>' . esc_html($k[1]) . '</span></div>';
            if ($ug > 0 && !self::$pure) echo '<div class="ms-kpi"><b>' . self::cmp_cell($up, $ug) . '</b><span>Besucher Plugin gegenüber Google-Nutzern</span></div>';
            echo '</div>';
            $near = abs($sp - $sg) <= abs($sa - $sg) ? 'nur Menschen' : 'mit allen Gruppen';
            echo '<p><b>Wo liegt die Abweichung?</b> Google zählt ' . number_format_i18n($sg) . ' Aufrufe. Das Plugin zählt ' . number_format_i18n($sp) . ' Menschen, dazu ' . number_format_i18n($sq) . ' ruhige Besucher ohne Bewegung und ' . number_format_i18n($sr) . ' Roboter-Aufrufe, zusammen ' . number_format_i18n($sa) . '. Am nächsten an Google liegt die Zählung <b>' . $near . '</b>. Zusätzlich hat das Plugin ' . number_format_i18n($srs) . ' Roboter-Zugriffe gesehen, die nur den Server abrufen (kein Skript); Google kann sie nicht sehen und sie gehören nicht zur Differenz.</p>';
            $mx = 1; foreach ($days as $d) $mx = max($mx, $ga[$d][0], $pl[$d][0] ?? 0, $grp($d)['all']);
            $n = count($days); $W = 720; $H = 150; $pts = ['#2271b1' => [], '#d63638' => [], '#8c3fb5' => []];
            foreach ($days as $i => $d) { $x = $n > 1 ? 10 + $i * ($W - 20) / ($n - 1) : $W / 2; $pts['#2271b1'][] = round($x, 1) . ',' . round($H - 12 - ($H - 24) * $ga[$d][0] / $mx, 1); $pts['#d63638'][] = round($x, 1) . ',' . round($H - 12 - ($H - 24) * ($pl[$d][0] ?? 0) / $mx, 1); $pts['#8c3fb5'][] = round($x, 1) . ',' . round($H - 12 - ($H - 24) * $grp($d)['all'] / $mx, 1); }
            echo '<svg viewBox="0 0 ' . $W . ' ' . $H . '" style="width:100%;max-width:' . $W . 'px;height:auto" role="img" aria-label="Aufrufe je Tag, Google gegen Plugin">';
            foreach ($pts as $col => $pp) echo '<polyline fill="none" stroke="' . $col . '" stroke-width="2"' . ($col === '#8c3fb5' ? ' stroke-dasharray="5 4"' : '') . ' points="' . implode(' ', $pp) . '"/>';
            echo '</svg><p class="ms-note"><span style="color:#2271b1">■</span> Google &nbsp; <span style="color:#d63638">■</span> Plugin nur Menschen &nbsp; <span style="color:#8c3fb5">■</span> Plugin mit allen Gruppen &nbsp; (Aufrufe je Tag, Höhe bis ' . number_format_i18n($mx) . ')</p>';
            echo '<div style="max-height:420px;overflow:auto"><table class="ms-tbl"><thead><tr><th>Tag</th><th class="num">Google</th><th class="num">Menschen</th><th class="num">Unterschied</th><th class="num">ruhig</th><th class="num">Roboter</th><th class="num">alles</th><th class="num">Unterschied</th><th class="num">Nutzer Google</th><th class="num">Besucher Plugin</th><th class="num">Unterschied</th></tr></thead><tbody>';
            foreach (array_reverse($days) as $d) {
                $a = $ga[$d][0]; $b = $pl[$d][0] ?? 0; $gg = $grp($d);
                echo '<tr><td>' . esc_html(wp_date('D d.m.Y', strtotime($d . ' 12:00:00 UTC'))) . '</td><td class="num">' . number_format_i18n($a) . '</td><td class="num">' . number_format_i18n($b) . '</td><td class="num">' . self::cmp_cell($b, $a) . '</td><td class="num">' . number_format_i18n($gg['q']) . '</td><td class="num">' . number_format_i18n($gg['r']) . '</td><td class="num">' . number_format_i18n($gg['all']) . '</td><td class="num">' . self::cmp_cell($gg['all'], $a) . '</td>';
                if ($ga[$d][1] !== null) echo '<td class="num">' . number_format_i18n($ga[$d][1]) . '</td><td class="num">' . number_format_i18n($pl[$d][1] ?? 0) . '</td><td class="num">' . self::cmp_cell($pl[$d][1] ?? 0, $ga[$d][1]) . '</td></tr>';
                else echo '<td class="num">–</td><td class="num">' . number_format_i18n($pl[$d][1] ?? 0) . '</td><td class="num">–</td></tr>';
            }
            echo '</tbody></table></div>';
            echo '<p class="ms-note">Grün: bis 10 % Unterschied, gelb: bis 30 %, rot: darüber. Plugin höher als Google ist üblich (Werbeblocker und Browser, die Google nicht ausführen lassen, werden vom Plugin trotzdem gezählt). Google höher kann an Robotern liegen, die das Plugin herausfiltert.</p>';
            // Seiten
            $ov0 = $days[0]; $ov1 = $days[count($days) - 1]; $gp = [];
            foreach ($wpdb->get_results($wpdb->prepare("SELECT path, SUM(views) v FROM $g WHERE site = %s AND dim = '' AND to_day IS NULL AND path <> '' AND day >= %s AND day <= %s GROUP BY path", $sel, $ov0, $ov1)) as $r) { $k = self::cmp_path($r->path); $gp[$k] = ($gp[$k] ?? 0) + (int)$r->v; }
            if ($gp) {
                $pp = [];
                foreach ($wpdb->get_results($wpdb->prepare("SELECT path, COUNT(*) v FROM $t WHERE kind='view' AND site = %s AND day >= %s AND day <= %s", $sel, $ov0, $ov1) . $hw . ' GROUP BY path') as $r) { $k = self::cmp_path($r->path); $pp[$k] = ($pp[$k] ?? 0) + (int)$r->v; }
                $all = []; foreach (array_keys($gp + $pp) as $k) $all[$k] = max($gp[$k] ?? 0, $pp[$k] ?? 0); arsort($all);
                echo '<h3>Seiten im Vergleich (' . esc_html($ov0 . ' bis ' . $ov1) . ')</h3><table class="ms-tbl"><thead><tr><th>Seite</th><th class="num">Google</th><th class="num">Plugin</th><th class="num">Unterschied</th></tr></thead><tbody>';
                foreach (array_slice(array_keys($all), 0, 25) as $k) { $a = $gp[$k] ?? 0; $b = $pp[$k] ?? 0; echo '<tr><td>' . esc_html($k) . '</td><td class="num">' . number_format_i18n($a) . '</td><td class="num">' . number_format_i18n($b) . '</td><td class="num">' . ($a === 0 ? 'nur Plugin' : ($b === 0 ? 'nur Google' : self::cmp_cell($b, $a))) . '</td></tr>'; }
                echo '</tbody></table><p class="ms-note">Adressen ohne Parameter und ohne Schrägstrich am Ende verglichen. „Nur Google“ oder „nur Plugin“ heißt: Die Seite kommt im anderen System nicht vor (andere Adresse, Weiterleitung oder zu wenig Besuche).</p>';
            } else echo '<p class="ms-note">Für den Seitenvergleich fehlt ein Export mit Datum und Seitenpfad.</p>';
        }
        echo '</div>';
        // Land, Gerät, Browser, Kanal, Quelle, Ereignis
        $names = ['land' => 'Land', 'geraet' => 'Gerät', 'browser' => 'Browser', 'kanal' => 'Kanal', 'quelle' => 'Quelle', 'event' => 'Ereignis'];
        $rows = $wpdb->get_results($wpdb->prepare("SELECT dim, day, to_day, val, views FROM $g WHERE site = %s AND dim <> '' LIMIT 40000", $sel));
        $grp = [];
        foreach ($rows as $r) {
            if ($r->to_day !== null) { $k = $r->dim . '|' . $r->day . '|' . $r->to_day; $grp[$k]['a'] = $r->day; $grp[$k]['b'] = $r->to_day; }
            else { if ($r->day < $from || $r->day > $to) continue; $k = $r->dim . '|T'; $grp[$k]['a'] = min($grp[$k]['a'] ?? '9999', $r->day); $grp[$k]['b'] = max($grp[$k]['b'] ?? '0000', $r->day); }
            $grp[$k]['d'] = $r->dim; $grp[$k]['v'][$r->val] = ($grp[$k]['v'][$r->val] ?? 0) + (int)$r->views;
        }
        $best = []; foreach ($grp as $x) if (!isset($best[$x['d']]) || $x['b'] > $best[$x['d']]['b']) $best[$x['d']] = $x;
        foreach ($names as $dk => $dn) {
            if (!isset($best[$dk])) continue;
            $x = $best[$dk]; $a = max($x['a'], $pfirst ?: $x['a']); $b = min($x['b'], gmdate('Y-m-d', time() - 86400));
            echo '<div class="ms-card"><h2>' . esc_html($dn) . ' <small>(Google ' . esc_html($x['a'] . ' bis ' . $x['b']) . ($a > $x['a'] || $b < $x['b'] ? ', Plugin ' . esc_html($a . ' bis ' . $b) : '') . ')</small></h2>';
            if ($a > $b) { echo '<p class="ms-note">In diesem Zeitraum hat das Plugin auf dieser Seite noch nichts gemessen.</p></div>'; continue; }
            $pw = $wpdb->prepare("kind='view' AND site = %s AND day >= %s AND day <= %s", $sel, $a, $b) . $hw;
            $pv = [];
            if ($dk === 'event') {
                $pv['page_view'] = (int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE $pw");
                $pw2 = str_replace("kind='view'", "kind='click'", $pw); $pv['click'] = (int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE $pw2");
                $pw3 = str_replace("kind='view'", "kind='time' AND scroll >= 90", $pw); $pv['scroll'] = (int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE $pw3");
                $gv = []; foreach ($x['v'] as $k => $v) $gv[mb_strtolower($k)] = ($gv[mb_strtolower($k)] ?? 0) + $v; arsort($gv);
                echo '<table class="ms-tbl"><thead><tr><th>Ereignis (Google)</th><th class="num">Google</th><th class="num">Plugin</th><th class="num">Unterschied</th></tr></thead><tbody>';
                foreach (array_slice($gv, 0, 15, true) as $k => $v) { $m = $pv[$k] ?? null; echo '<tr><td>' . esc_html($k) . '</td><td class="num">' . number_format_i18n($v) . '</td><td class="num">' . ($m === null ? '–' : number_format_i18n($m)) . '</td><td class="num">' . ($m === null ? '–' : self::cmp_cell($m, $v)) . '</td></tr>'; }
                echo '</tbody></table><p class="ms-note">Das Plugin kennt Aufrufe (page_view), Klicks auf Links (click, Amazon/eBay und andere) und Lesen bis zum Seitenende (scroll, ab 90 %). Die übrigen Google-Ereignisse (session_start, first_visit, user_engagement …) gibt es dort nicht; „Plugin“ zählt Menschen, Google zählt auch automatische Ereignisse.</p></div>';
                continue;
            }
            $sql = ['land' => 'cc', 'geraet' => 'device', 'browser' => 'br', 'kanal' => 'ref', 'quelle' => 'ref'][$dk];
            $lab = []; $cmap = [];
            foreach ($wpdb->get_results("SELECT $sql k, COUNT(*) n FROM $t WHERE $pw GROUP BY $sql") as $r) {
                $k = (string)$r->k;
                if ($dk === 'land') { $key = $k === '' ? 'unbekannt' : $k; $nm = $k === '' ? 'unbekannt' : self::country_name($k); $cmap[mb_strtolower($nm)] = $key; $cmap[mb_strtolower($k)] = $key; if (class_exists('Locale') && $k !== '') { $en = Locale::getDisplayRegion('-' . $k, 'en'); if ($en) $cmap[mb_strtolower($en)] = $key; } $lab[$key] = $nm; }
                elseif ($dk === 'geraet') { $key = $k === '' ? 'unbekannt' : $k; $lab[$key] = $key; }
                elseif ($dk === 'browser') { $key = $k === '' ? 'unbekannt' : (preg_match('/^[a-z]+/', mb_strtolower($k), $m) ? $m[0] : mb_strtolower($k)); $lab[$key] = $k === '' ? 'unbekannt' : $k; }
                elseif ($dk === 'kanal') { $kd = self::ref_kind(strtolower($k)); $key = ['Suchmaschinen' => 'Suchmaschinen', 'Soziale Netze' => 'Soziale Netze', 'Direkt / unbekannt' => 'Direkt'][$kd] ?? 'Verweise'; $lab[$key] = $key; }
                else { $key = mb_strtolower(self::ref_name(strtolower($k))); $lab[$key] = self::ref_name(strtolower($k)); }
                $pv[$key] = ($pv[$key] ?? 0) + (int)$r->n;
            }
            $gv = [];
            foreach ($x['v'] as $k => $v) {
                $key = $dk === 'land' ? ($cmap[mb_strtolower(trim($k))] ?? (in_array(mb_strtolower($k), ['(not set)', '(nicht festgelegt)'], true) ? 'unbekannt' : mb_strtolower($k))) : self::cmp_key($dk, $k);
                $gv[$key] = ($gv[$key] ?? 0) + $v; if (!isset($lab[$key])) $lab[$key] = $dk === 'kanal' ? $key : $k;
            }
            $tg = max(1, array_sum($gv)); $tp = max(1, array_sum($pv)); $all = [];
            foreach (array_keys($gv + $pv) as $k) $all[$k] = max(($gv[$k] ?? 0) / $tg, ($pv[$k] ?? 0) / $tp); arsort($all);
            echo '<table class="ms-tbl"><thead><tr><th>' . esc_html($dn) . '</th><th class="num">Google</th><th class="num">Anteil</th><th class="num">Plugin</th><th class="num">Anteil</th><th class="num">Unterschied</th></tr></thead><tbody>';
            foreach (array_slice(array_keys($all), 0, 12) as $k) {
                $ga_ = $gv[$k] ?? 0; $pl_ = $pv[$k] ?? 0; $sa = round(100 * $ga_ / $tg, 1); $sb = round(100 * $pl_ / $tp, 1); $df = round($sb - $sa, 1);
                echo '<tr><td>' . esc_html($lab[$k] ?? $k) . '</td><td class="num">' . number_format_i18n($ga_) . '</td><td class="num">' . number_format_i18n($sa, 1) . ' %</td><td class="num">' . number_format_i18n($pl_) . '</td><td class="num">' . number_format_i18n($sb, 1) . ' %</td><td class="num">' . ($df > 0 ? '+' : '') . number_format_i18n($df, 1) . ' Pkt.</td></tr>';
            }
            echo '</tbody></table><p class="ms-note">Verglichen werden Anteile, weil Google je nach Bericht Sitzungen, Aufrufe oder Nutzer zählt. Unterschied in Prozentpunkten. ' . ($dk === 'land' ? 'Das Plugin schätzt das Land aus Zeitzone und Sprache; Google nutzt die IP-Adresse. ' : '') . '</p></div>';
        }
        return ob_get_clean();
    }


    // ---------- Eigene Daten: einmalige Übernahme der alten Zahlen von der Zentrale ----------
    /** Zentrale: Zeilen einer Seite in Stücken (id aufsteigend, nur Zeiten vor $before) */
    static function verlauf_data($site, $pos, $before) {
        global $wpdb; $t = self::table(); $g = self::table_ga();
        $pos = max(0, (int)$pos);
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE site = %s AND id > %d AND ts < %s ORDER BY id LIMIT 1500", $site, $pos, $before), ARRAY_A);
        $last = $rows ? (int)end($rows)['id'] : $pos;
        $rest = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE site = %s AND id > %d AND ts < %s", $site, $last, $before));
        $out = ['rows' => $rows, 'last' => $last, 'rest' => $rest];
        if ($pos === 0) $out['ga'] = $wpdb->get_results($wpdb->prepare("SELECT day, site, path, views, users, secs, to_day, dim, val FROM $g WHERE site = %s LIMIT 20000", $site), ARRAY_A);
        return $out;
    }

    static function verlauf_rest(WP_REST_Request $req) {
        $none = new WP_REST_Response(null, 204);
        if (self::opts()['mode'] !== 'hub') return $none;
        $d = json_decode($req->get_body(), true);
        if (!is_array($d)) return $none;
        $site = preg_replace('/^www\./', '', strtolower((string)($d['s'] ?? '')));
        $sites = self::allowed_sites();
        if (!isset($sites[$site]) || !hash_equals($sites[$site], (string)($d['k'] ?? ''))) return new WP_REST_Response(null, 403);
        $before = preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', (string)($d['before'] ?? '')) ? $d['before'] : gmdate('Y-m-d H:i:s');
        return new WP_REST_Response(self::verlauf_data($site, (int)($d['pos'] ?? 0), $before), 200);
    }

    /** Seite: eine Antwort der Zentrale einarbeiten; liefert [fertig, Zeilen insgesamt, Rest] */
    static function hol_apply($j) {
        global $wpdb; $t = self::table(); $g = self::table_ga();
        $st = (array)get_option('ms_local', []);
        $cols = []; foreach ($wpdb->get_results("SHOW COLUMNS FROM $t") as $c) $cols[$c->Field] = 1;
        $n = 0;
        foreach ((array)($j['rows'] ?? []) as $r) { unset($r['id']); $r = array_intersect_key($r, $cols); if ($r) { $wpdb->insert($t, $r); $n++; } }
        if (!empty($j['ga']) && !(int)$wpdb->get_var("SELECT COUNT(*) FROM $g")) {
            $gc = []; foreach ($wpdb->get_results("SHOW COLUMNS FROM $g") as $c) $gc[$c->Field] = 1;
            foreach ($j['ga'] as $r) { $r = array_intersect_key($r, $gc); if ($r) $wpdb->insert($g, $r); }
        }
        $st['pos'] = (int)($j['last'] ?? 0); $st['n'] = (int)($st['n'] ?? 0) + $n; $st['done'] = (int)($j['rest'] ?? 0) > 0 ? 0 : 1;
        update_option('ms_local', $st, false);
        return [$st['done'], $st['n'], (int)($j['rest'] ?? 0)];
    }

    static function hol() {
        if (!current_user_can('manage_options') || !check_ajax_referer('ms_hol', 'n', false)) wp_send_json_error(null, 403);
        $o = self::opts(); $st = (array)get_option('ms_local', []);
        if ($o['mode'] !== 'client' || !self::stores($o) || empty($st['since'])) wp_send_json_error(null, 400);
        if (!empty($st['done'])) wp_send_json_success(['done' => 1, 'n' => (int)($st['n'] ?? 0), 'rest' => 0]);
        $r = wp_remote_post(trailingslashit($o['hub_url']) . '?rest_route=/mini-statistik/v1/verlauf', ['timeout' => 25, 'headers' => ['Content-Type' => 'application/json'], 'body' => wp_json_encode(['s' => self::own_host(), 'k' => $o['site_key'], 'pos' => (int)($st['pos'] ?? 0), 'before' => $st['since']])]);
        if (is_wp_error($r) || (int)wp_remote_retrieve_response_code($r) !== 200) wp_send_json_error(null, 502);
        $j = json_decode(wp_remote_retrieve_body($r), true);
        if (!is_array($j) || !isset($j['rows'])) wp_send_json_error(null, 502);
        [$done, $n, $rest] = self::hol_apply($j);
        wp_send_json_success(['done' => $done, 'n' => $n, 'rest' => $rest]);
    }

    static function hol_box() {
        $st = (array)get_option('ms_local', []);
        if (empty($st['since'])) return;
        echo '<div class="ms-card"><h2>Eigene Daten <small>(seit ' . esc_html($st['since']) . ' UTC zählt diese Seite selbst)</small></h2><p id="ms-hol">' . (!empty($st['done']) ? 'Die bisherigen Zahlen sind von der Zentrale übernommen (' . number_format_i18n((int)($st['n'] ?? 0)) . ' Zeilen).' : 'Die bisherigen Zahlen werden von der Zentrale übernommen …') . '</p></div>';
        if (!empty($st['done'])) return;
        ?>
<script>(function(){var b=document.getElementById('ms-hol'),u=<?php echo wp_json_encode(admin_url('admin-ajax.php?action=mini_statistik_hol&n=' . wp_create_nonce('ms_hol'))); ?>;
function go(){fetch(u,{method:'POST',credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){if(!j.success){b.textContent='Die Zentrale ist gerade nicht erreichbar. Seite später neu laden, es geht dort weiter, wo es aufgehört hat.';return;}
if(j.data.done){b.textContent='Übernahme fertig: '+j.data.n+' Zeilen. Seite neu laden, um alles zu sehen.';}else{b.textContent='Übernommen: '+j.data.n+' Zeilen, noch '+j.data.rest+' …';go();}}).catch(function(){b.textContent='Übernahme unterbrochen. Seite neu laden, dann geht es weiter.';});}go();})();</script>
        <?php
    }

    // ---------- Einstellungen + Übersicht ----------
    static function menu() {
        add_menu_page('1AB-Test-Statistik', '1AB-Test-Statistik', 'manage_options', 'mini-statistik', [__CLASS__, 'page'], 'dashicons-chart-bar', '58.5'); // direkt unter 1AB Affiliate Help (Position 58)
        add_submenu_page('mini-statistik', 'Auswertung', 'Auswertung', 'manage_options', 'mini-statistik', [__CLASS__, 'page']);
        add_submenu_page('mini-statistik', 'Heatmap', 'Heatmap', 'manage_options', 'mini-statistik-heatmap', [__CLASS__, 'heatmap_seite']);
        add_submenu_page('mini-statistik', 'Sitzungen', 'Sitzungen' . (Mini_Statistik_Pro::an() ? '' : ' (Pro)'), 'manage_options', 'mini-statistik-replay', ['Mini_Statistik_Replay', 'seite']); // 0.64
        add_submenu_page('mini-statistik', 'Weiterlesen & Popup', 'Weiterlesen & Popup', 'manage_options', 'mini-statistik-weiterlesen', [__CLASS__, 'weiterlesen_seite']);
        add_submenu_page('mini-statistik', 'Einstellungen', 'Einstellungen', 'manage_options', 'mini-statistik-einstellungen', function () { $_GET['ms_einst'] = '1'; self::page(); });
    }

    /** Eigene Seite „Heatmap“: immer die Daten dieser Website (auch bei Sende-Seiten ohne eigene Daten). */
    static function heatmap_seite() {
        if (!current_user_can('manage_options')) return;
        self::styles();
        echo '<div class="wrap ms"><h1>Heatmap</h1>' . self::heat_html(admin_url('admin.php?page=mini-statistik-heatmap')) . '</div>' . self::sortier_js();
    }

    /** Heatmap-Liste oder Einzelansicht (ms_v = Pfad), Adressen auf Basis von $base. */
    static function heat_html($base, $extra = [], $im_bericht = false) {
        $pfad = isset($_GET['ms_v']) ? Mini_Statistik_Heatmap::pfad(wp_unslash((string)$_GET['ms_v'])) : '';
        $dev = in_array($_GET['hdev'] ?? '', ['d', 'm'], true) ? (string)$_GET['hdev'] : '';
        $mk = function ($q) use ($base, $extra) { $q = array_filter($q + $extra, function ($v) { return $v !== null && $v !== ''; }); return $q ? add_query_arg(array_map('rawurlencode', $q), $base) : $base; };
        $hinweis = '';
        if (!Mini_Statistik_Heatmap::an()) $hinweis = '<div class="notice notice-info inline"><p>Die Heatmap ist ausgeschaltet (Option sab_heat = 0). Vorhandene Daten bleiben sichtbar.</p></div>';
        elseif (!Mini_Statistik_Heatmap::aktiv()) $hinweis = '<div class="notice notice-info inline"><p>' . (class_exists('SAB') ? 'Die Heatmap erfasst gerade noch 1AB Affiliate Help (die Statistik ist hier im Modus „Aus“ oder ohne Zentrale). Die Daten sind dieselben.' : 'Die Statistik ist hier im Modus „Aus“: es kommen keine neuen Heatmap-Daten dazu.') . '</p></div>';
        $o = Mini_Statistik_UI::css() . $hinweis;
        if ($im_bericht) { Mini_Statistik_Drilldown::$base = $base; $o .= '<p class="ms-krumen"><a href="' . esc_url(Mini_Statistik_Drilldown::zurueck_url()) . '">← Übersicht</a></p>'; }
        // 0.64: Herkunft (hq) und Vergleich (hvgl) bleiben beim Wechseln erhalten; darunter Heatmap Plus
        $hf = ['hdev' => $dev, 'hq' => isset(Mini_Statistik_Heatmap_Plus::QUELLEN[$_GET['hq'] ?? '']) ? (string)$_GET['hq'] : '', 'hvgl' => in_array($_GET['hvgl'] ?? '', ['geraet', 'zeit'], true) ? (string)$_GET['hvgl'] : ''];
        $hu = function ($q) use ($mk, $pfad, $hf) { return $mk($q + ['ms_v' => $pfad] + $hf); };
        if ($pfad !== '') return $o . Mini_Statistik_Heatmap_Plus::css() . Mini_Statistik_Heatmap::detail($pfad, $dev, $hu, $mk([])) . Mini_Statistik_Heatmap_Plus::detail($pfad, $hu, $hf);
        return $o . Mini_Statistik_Heatmap_Plus::css() . Mini_Statistik_Heatmap_Plus::top_karte() . Mini_Statistik_Heatmap::liste(function ($p) use ($mk) { return $mk(['ms_v' => $p]); });
    }

    static function weiterlesen_seite() {
        if (!current_user_can('manage_options')) return;
        echo '<div class="wrap">';
        AB1_Weiterlesen::tab();
        echo '</div>';
    }

    static function page() {
        if (!current_user_can('manage_options')) return;
        self::pure_umschalten();
        $um = '';
        if (!empty($_GET['ms_update_jetzt']) && wp_verify_nonce((string)($_GET['_wpnonce'] ?? ''), 'ms_update_jetzt')) {
            $nv = self::update_nachsehen(true);
            if ($nv !== '') {
                $pk = plugin_basename(__FILE__);
                $um = '<div class="notice notice-success inline"><p>Neue Version <b>' . esc_html($nv) . '</b> gefunden (installiert: ' . esc_html(self::VERSION) . '). <a class="button button-primary" href="' . esc_url(wp_nonce_url(self_admin_url('update.php?action=upgrade-plugin&plugin=' . rawurlencode($pk)), 'upgrade-plugin_' . $pk)) . '">Jetzt updaten</a></p></div>';
            } else {
                $us = (array)get_option('ms_update_status', []);
                $um = '<div class="notice ' . (($us['code'] ?? '') === '200' ? 'notice-info' : 'notice-warning') . ' inline"><p>' . (($us['code'] ?? '') === '200' ? 'Kein Update gefunden: Installiert ist die neueste Version (' . esc_html(self::VERSION) . ').' : 'Die Update-Quelle war nicht erreichbar (Antwort ' . esc_html((string)($us['code'] ?? '?')) . '). Später noch einmal versuchen.') . '</p></div>';
            }
        }
        if (isset($_POST['ms_save']) && check_admin_referer('ms_save')) {
            update_option(self::OPT, [
                'mode' => in_array($_POST['mode'] ?? '', ['off', 'hub', 'client'], true) ? $_POST['mode'] : 'off',
                'hub_url' => esc_url_raw(wp_unslash($_POST['hub_url'] ?? '')),
                'site_key' => sanitize_text_field(wp_unslash($_POST['site_key'] ?? '')),
                'local' => empty($_POST['local']) ? 0 : 1,
                'hide_tabs' => array_values(array_intersect(array_keys(self::TAB_NAMES), array_map('sanitize_key', (array)($_POST['hide_tabs'] ?? [])))),
                'def_days' => in_array((int)($_POST['def_days'] ?? 30), [1, 7, 30, 90, 365, 3650], true) ? (int)$_POST['def_days'] : 30,
                'live_show' => empty($_POST['live_show']) ? 0 : 1,
                'live_span' => self::live_span($_POST['live_span'] ?? 30),
                'sites' => sanitize_textarea_field(wp_unslash($_POST['sites'] ?? '')),
                'keep_days' => max(0, min(3650, (int)($_POST['keep_days'] ?? 0))),
                'salt_days' => max(1, min(30, (int)($_POST['salt_days'] ?? 7))),
                'mail_status' => empty($_POST['mail_status']) ? 0 : 1,
                'mail_alarm' => empty($_POST['mail_alarm']) ? 0 : 1,
                'mail_to' => is_email(sanitize_text_field(wp_unslash($_POST['mail_to'] ?? ''))) ? sanitize_text_field(wp_unslash($_POST['mail_to'])) : '',
            ]);
            $st_ = (array)get_option('ms_local', []);
            if (self::stores() && self::opts()['mode'] === 'client' && empty($st_['since'])) update_option('ms_local', ['since' => gmdate('Y-m-d H:i:s'), 'pos' => 0, 'n' => 0, 'done' => 0], false); // ab jetzt zählt die Seite selbst; Älteres kommt einmalig von der Zentrale
            echo '<div class="updated"><p>Gespeichert.</p></div>';
        }
        if (isset($_POST['ms_testmail'])) { $st_ = self::status_calc(); $ok_ = self::status_send($st_, true); echo '<div class="' . ($ok_ ? 'updated' : 'error') . '"><p>' . ($ok_ ? 'Testmail gesendet an ' . esc_html(self::mail_empf()) . '.' : 'Die Testmail konnte nicht gesendet werden (Mailversand der Seite prüfen).') . '</p></div>'; }
        if (isset($_POST['ms_import']) && check_admin_referer('ms_import')) {
            $isite = sanitize_text_field(wp_unslash($_POST['import_site'] ?? ''));
            if (!isset(self::allowed_sites()[$isite])) echo '<div class="error"><p>Bitte eine erlaubte Seite wählen.</p></div>';
            elseif (empty($_FILES['import_file']['tmp_name'][0])) echo '<div class="error"><p>Keine Datei gewählt.</p></div>';
            else foreach ((array)$_FILES['import_file']['tmp_name'] as $fi => $tmp) {
                if ($tmp === '' || !is_uploaded_file($tmp)) continue;
                $fname = sanitize_file_name((string)($_FILES['import_file']['name'][$fi] ?? ''));
                echo '<div class="updated"><p><b>' . esc_html($fname) . ':</b> ' . esc_html(self::ga_import($tmp, $isite)) . '</p></div>';
            }
        }
        if (isset($_POST['ms_utm_vorlage']) && check_admin_referer('ms_utm')) {
            $vl = (array)get_option('ms_utm_vorlagen', []);
            $act = (string)wp_unslash($_POST['ms_utm_vorlage']);
            if (strpos($act, 'del:') === 0) {
                $dk = (int)substr($act, 4);
                if (isset($vl[$dk])) { array_splice($vl, $dk, 1); echo '<div class="updated"><p>Vorlage gelöscht.</p></div>'; }
            } else {
                $nv = ['name' => mb_substr(sanitize_text_field(wp_unslash($_POST['utm_name'] ?? '')), 0, 60)];
                foreach (['source', 'medium', 'campaign', 'content', 'term'] as $uk) $nv[$uk] = mb_substr(sanitize_text_field(wp_unslash($_POST['utm_' . $uk] ?? '')), 0, 40);
                $nv['url'] = esc_url_raw(wp_unslash($_POST['utm_url'] ?? ''));
                if ($nv['name'] === '') $nv['name'] = trim($nv['source'] . ' ' . $nv['medium'] . ' ' . $nv['campaign']);
                if ($nv['name'] === '' || $nv['source'] === '') echo '<div class="error"><p>Für eine Vorlage bitte mindestens die Quelle (utm_source) eintragen.</p></div>';
                else {
                    $vl = array_values(array_filter($vl, function ($x) use ($nv) { return ($x['name'] ?? '') !== $nv['name']; })); // gleicher Name ersetzt die alte Vorlage
                    array_unshift($vl, $nv); $vl = array_slice($vl, 0, 40);
                    echo '<div class="updated"><p>Vorlage „' . esc_html($nv['name']) . '“ gespeichert.</p></div>';
                }
            }
            update_option('ms_utm_vorlagen', array_values($vl), false);
        }
        if (isset($_POST['ms_hide']) && check_admin_referer('ms_hide')) {
            $hid = (array)get_option('mini_statistik_hidden', []);
            $hk = sanitize_text_field(wp_unslash($_POST['pk'] ?? ''));
            if ($_POST['ms_hide'] === 'show') $hid = [];
            elseif ($hk !== '') $hid[] = $hk;
            update_option('mini_statistik_hidden', array_values(array_unique($hid)), false);
        }
        $o = self::opts();
        self::styles();
        echo '<div class="wrap ms"><h1>1AB-Test-Statistik <a class="page-title-action" href="' . esc_url(wp_nonce_url(admin_url('admin.php?page=mini-statistik&ms_update_jetzt=1'), 'ms_update_jetzt')) . '">Nach Updates suchen</a></h1>' . $um;
        self::$settings_html = self::settings_html($o);
        if (self::stores($o) || $o['mode'] === 'client') { if (!empty($o['live_show'])) self::live_box(); self::bericht_platz(); } // Rahmen sofort, Auswertung kommt gleich nach (schnellere Seite)
        else echo self::$settings_html; // Modus „Aus“: keine Auswertung, nur die Einstellungen
        if ($o['mode'] === 'client' && self::stores($o)) self::hol_box();
        echo '</div>';
    }

    /** Haupteinstellungen als eigener Reiter „Einstellungen“ (Zentrale, Seiten mit eigenen Daten; Sender holen sie über den Platzhalter) */
    static function settings_html($o) {
        ob_start();
        echo '<div class="ms-card"><h2>Einstellungen <small>(Hauptschalter und Darstellung dieses Plugins)</small></h2><form method="post">';
        wp_nonce_field('ms_save');
        echo '<table class="form-table">';
        echo '<tr><th>Modus</th><td><select name="mode">';
        foreach (['off' => 'Aus', 'hub' => 'Zentrale (sammelt und zeigt alle Seiten)', 'client' => 'Sendet an die Zentrale'] as $k => $l)
            echo '<option value="' . esc_attr($k) . '"' . selected($o['mode'], $k, false) . '>' . esc_html($l) . '</option>';
        echo '</select></td></tr>';
        echo '<tr><th>Eigene Daten (nur Sender)</th><td><label><input type="checkbox" name="local" value="1"' . checked(!empty($o['local']), true, false) . '> Zahlen dieser Seite auch hier speichern und hier auswerten (ohne Zentrale)</label><p class="description">Die Zentrale bekommt weiterhin alles für den Gesamtüberblick. Beim ersten Einschalten werden die bisherigen Zahlen dieser Seite einmalig von der Zentrale übernommen. Das Kennwort unten muss eingetragen sein.</p></td></tr>';
        echo '<tr><th>Zentrale-Adresse (nur Sender)</th><td><input class="regular-text" name="hub_url" value="' . esc_attr($o['hub_url']) . '" placeholder="https://zentrale.de"></td></tr>';
        echo '<tr><th>Kennwort dieser Seite (nur Sender; die Zentrale nimmt es aus der Liste)</th><td><input class="regular-text" name="site_key" value="' . esc_attr($o['site_key']) . '"></td></tr>';
        echo '<tr><th>Erlaubte Seiten (nur Zentrale)</th><td><textarea name="sites" rows="9" cols="60" placeholder="domain.de|kennwort">' . esc_textarea($o['sites']) . '</textarea><p class="description">Eine Zeile je Seite: <code>domain.de|kennwort</code>. Auch die Zentrale selbst eintragen.</p></td></tr>';
        echo '<tr><th>Darstellung: Reiter ausblenden</th><td>';
        foreach (self::TAB_NAMES as $tk_ => $tn_) { if ($tk_ === 'u' || $tk_ === 'e') continue; echo '<label style="display:inline-block;min-width:230px;margin:2px 12px 2px 0"><input type="checkbox" name="hide_tabs[]" value="' . esc_attr($tk_) . '"' . checked(in_array($tk_, (array)$o['hide_tabs'], true), true, false) . '> ' . esc_html($tn_) . '</label>'; }
        echo '<p class="description">Angehakte Reiter verschwinden aus der Auswertung (Übersicht und Einstellungen bleiben immer). Die Daten werden weiter gesammelt, nur nicht angezeigt.</p></td></tr>';
        echo '<tr><th>Darstellung: Standardzeitraum</th><td><select name="def_days">';
        foreach ([1 => 'Heute', 7 => '7 Tage', 30 => '30 Tage', 90 => '90 Tage', 365 => '1 Jahr', 3650 => 'Alles'] as $dv_ => $dn_) echo '<option value="' . $dv_ . '"' . selected((int)$o['def_days'], $dv_, false) . '>' . esc_html($dn_) . '</option>';
        echo '</select><p class="description">Zeitraum, mit dem die Auswertung startet (oben jederzeit umschaltbar).</p></td></tr>';
        echo '<tr><th>Darstellung: „Was gerade passiert“</th><td><label><input type="checkbox" name="live_show" value="1"' . checked(!empty($o['live_show']), true, false) . '> Karte „Was gerade passiert“ über der Auswertung anzeigen</label> &nbsp; Startfenster: <select name="live_span">';
        foreach ([30 => '30 Min.', 60 => '1 Std.', 180 => '3 Std.', 360 => '6 Std.', 720 => '12 Std.', 1440 => '24 Std.'] as $lv_ => $ln_) echo '<option value="' . $lv_ . '"' . selected((int)$o['live_span'], $lv_, false) . '>' . esc_html($ln_) . '</option>';
        echo '</select></td></tr>';
        echo '<tr><th>Eigene Besuche</th><td>Angemeldete Benutzer werden nie gezählt. Wenn du auf einer Seite angemeldet die Startseite ansiehst, merkt sich dieser Browser das (kleiner Eintrag nur auf deinem Gerät) und zählt dich auch ohne Anmeldung nicht mehr. Einmal pro Seite und Browser nötig; im privaten Fenster zählst du weiter.</td></tr>';
        $us = (array)get_option('ms_update_status', []);
        echo '<tr><th>Updates</th><td>Installiert: ' . esc_html(self::VERSION) . '. ' . ($us ? 'Zuletzt geprüft: ' . esc_html(wp_date('d.m.y H:i', (int)$us['ts'])) . ' (Antwort ' . esc_html((string)$us['code']) . ', neueste Version ' . esc_html((string)($us['version'] ?: '–')) . '). ' : 'Noch nicht geprüft. ') . 'Prüfabstand jetzt: ' . (int)round(self::update_intervall() / 60) . ' Minuten. Kommt längere Zeit nichts Neues, wird seltener geprüft (bis einmal am Tag); bei vielen neuen Versionen im Minutentakt. Automatische Updates schaltest du in der Pluginliste ein.</td></tr>';
        echo '<tr><th>Aufbewahrung (nur Zentrale)</th><td><input type="number" min="0" max="3650" name="keep_days" value="' . (int)$o['keep_days'] . '"> Tage<p class="description">0 = unbegrenzt aufbewahren. Sonst werden Einzeldaten nach so vielen Tagen gelöscht.</p></td></tr>';
        echo '<tr><th>Wiedererkennung (nur Zentrale)</th><td><input type="number" min="1" max="30" name="salt_days" value="' . (int)$o['salt_days'] . '"> Tage<p class="description">So lange wird derselbe Besucher über mehrere Tage erkannt (Wiederkehrer). Danach wird der Zufallswert überschrieben, alte Kennungen lassen sich nicht mehr zuordnen. 1 = nur innerhalb eines Tages.</p></td></tr>';
        echo '<tr><th>Status-Mail (nur Zentrale)</th><td><label><input type="checkbox" name="mail_status" value="1"' . checked(!empty($o['mail_status']), true, false) . '> Mail senden, wenn der Status schlechter wird</label><br><input type="email" class="regular-text" name="mail_to" value="' . esc_attr($o['mail_to']) . '" placeholder="' . esc_attr((string)get_option('admin_email')) . '"><p class="description">Höchstens eine Mail am Tag, nur bei Verschlechterung (grün zu orange oder rot, orange zu rot). Inhalt: Status, Zahlen und Dateinamen von Fehlern, nichts über einzelne Besucher. Leer lassen = Admin-Adresse der Seite. <button class="button" name="ms_testmail" value="1">Testmail senden</button></p></td></tr>';
        echo '<tr><th>Sofortwarnung (nur Zentrale)</th><td><label><input type="checkbox" name="mail_alarm" value="1"' . checked(!empty($o['mail_alarm']), true, false) . '> Sofort mailen bei roten Werten, vielen Fehlern oder wenn eine Seite keine Daten mehr sendet</label><p class="description">Geprüft stündlich, je Grund höchstens eine Mail in 24 Stunden, mit Tipp „Was jetzt tun?“. Gleicher Empfänger wie oben.</p></td></tr>';
        echo '</table><p><button class="button button-primary" name="ms_save" value="1">Speichern</button></p></form>';
        echo Mini_Statistik_Pro::karte(); // 0.64: Pro-Code und Sitzungs-Wiedergabe
        echo self::utm_baukasten_html();
        echo '<details class="ms-card"><summary><b>Datenschutz-Textbaustein zum Kopieren</b></summary><p class="description">Vorschlag für die Datenschutzerklärung dieser Seite, passend zu den Einstellungen. Das ist keine Rechtsberatung: bitte rechtlich prüfen lassen, besonders die Frage, ob für das Auslesen von Browser-Werten eine Einwilligung nötig ist (§ 25 TDDDG).</p><textarea id="ms-ds" readonly rows="14" style="width:100%;max-width:100%;box-sizing:border-box">' . esc_textarea(self::datenschutz_text()) . '</textarea><p><button type="button" class="button" onclick="var t=document.getElementById(\'ms-ds\');t.select();try{navigator.clipboard.writeText(t.value)}catch(e){document.execCommand(\'copy\')}this.textContent=\'Kopiert\'">In die Zwischenablage kopieren</button></p></details>';
        if (self::stores($o)) {
            echo '<hr><h3>Früheren Zeitraum aus Google Analytics importieren</h3><form method="post" enctype="multipart/form-data">';
            wp_nonce_field('ms_import');
            echo '<p>Seite: <select name="import_site" id="ms-isite">';
            $ds_ = array_keys(self::allowed_sites());
            if (count($ds_) > 1) echo '<option value="">– bitte wählen –</option>';
            foreach ($ds_ as $d) echo '<option>' . esc_html($d) . '</option>';
            echo '</select> &nbsp; CSV-Datei: <input type="file" id="ms-ifile" name="import_file[]" multiple accept=".csv,text/csv,text/plain"></p><p class="description">GA4: Berichte, Seiten und Bildschirme (oder Erkunden mit Datum und Seitenpfad), Zeitraum wählen, Export als CSV. Gebraucht werden Datum und Aufrufe, optional Seitenpfad, Nutzer und durchschnittliche Interaktionsdauer. Auch Berichte mit Land, Gerätekategorie, Browser, Standard-Kanalgruppe, Quelle/Medium oder Ereignisname (Aufrufe, Sitzungen oder Ereignisanzahl) werden erkannt und im Reiter „Vergleich“ den eigenen Zahlen gegenübergestellt. Mehrere Dateien auf einmal sind möglich, ein Import desselben Zeitraums ersetzt den früheren.</p><p><button class="button" name="ms_import" value="1">Importieren</button></p></form>';
            echo '<script>(function(){var f=document.getElementById("ms-ifile"),s=document.getElementById("ms-isite");if(!f||!s)return;function n(x){return String(x).toLowerCase().replace(/[^a-z0-9]/g,"");}
f.addEventListener("change",function(){var fl=f.files&&f.files[0];if(!fl||!fl.slice)return;var r=new FileReader();r.onload=function(){var m=String(r.result).match(/^#\\s*(?:property(?:\\s*name)?|eigenschaft)\\s*:\\s*(.+)$/im);if(!m)return;var p=n(m[1]),hit=[];for(var i=0;i<s.options.length;i++){var v=s.options[i].value||s.options[i].text;if(!v)continue;var b=n(v.replace(/\\.[a-z]{2,}$/,""));if(b&&(p===b||p.indexOf(b)===0||b.indexOf(p)===0))hit.push(s.options[i]);}if(hit.length===1){hit[0].selected=true;}};r.readAsText(fl.slice(0,2000));});})();</script>';
        }
        echo '</div>';
        return ob_get_clean();
    }

    static function styles() {
        echo '<style>
.ms{max-width:1100px}.ms-card{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px 20px;margin:16px 0}
.ms-card h2{margin:0 0 10px;font-size:16px}.ms-card h2 small{font-weight:400;color:#646970}
.ms-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,150px),1fr));gap:12px;margin:16px 0}
.ms-kpi{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:14px 16px}.ms-kpi b{display:block;font-size:26px;line-height:1.2}.ms-kpi span{color:#646970;font-size:12px}
.ms-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:16px}
.ms-row{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(0,2fr) 48px;gap:8px;align-items:center;margin:5px 0;font-size:13px}
.ms-grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,480px),1fr));gap:16px}.ms-wide .ms-row .n{white-space:normal;overflow:visible;line-height:1.3}.ms-wide .ms-row{grid-template-columns:minmax(0,3fr) minmax(0,1.2fr) 48px}.ms-row .n{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.ms-row .v{text-align:right;font-variant-numeric:tabular-nums}
.ms-bar{height:10px;background:#f0f0f1;border-radius:5px;overflow:hidden}.ms-bar i{display:block;height:100%;background:#2271b1;border-radius:5px}
.ms-bar.amz i{background:#d98200}.ms-bar.ebay i{background:#c0392b}.ms-bar.oth i{background:#787c82}.ms-bar.own i{background:#00a32a}
.ms-tbl{width:100%;border-collapse:collapse;font-size:13px}.ms-tbl td,.ms-tbl th{padding:6px 8px;border-bottom:1px solid #f0f0f1;text-align:left}.ms-tbl th{color:#646970;font-weight:600}
.ms-tbl td.num,.ms-tbl th.num{text-align:right;font-variant-numeric:tabular-nums}.ms-w{width:80px;color:#646970}
.ms-big{font-size:34px;font-weight:600}.ms-now{display:flex;align-items:baseline;gap:8px}.ms-sub{color:#50575e;margin:4px 0 10px}
.ms-dot{width:9px;height:9px;border-radius:50%;background:#00a32a;display:inline-block;animation:msp 1.6s infinite}@keyframes msp{50%{opacity:.25}}
.ms-pill{display:inline-block;padding:1px 8px;border-radius:10px;font-size:12px;background:#e5e5e5}.ms-p-Amazon{background:#fcefd6;color:#8a5600}.ms-p-eBay{background:#fbe1de;color:#a02a1e}.ms-p-Eigene\ Seiten{background:#d7f0dd;color:#14631f}
.ms-card h2 small a{text-decoration:none;color:#646970}.ms-card h2 small a.ms-on{color:#2271b1;font-weight:600}.ms-d{display:block;font-style:normal;font-size:12px;font-weight:600;margin-top:2px}.ms-g{display:inline-block;font-size:10px;font-weight:700;line-height:1;color:#fff;background:#4285f4;border-radius:3px;padding:1px 3px;margin-left:3px;vertical-align:1px}.ms-bar-v{transform-box:fill-box;transform-origin:bottom;animation:msg .5s ease-out both}@keyframes msg{from{transform:scaleY(0)}}
.ms-nav a{margin-right:12px}.ms-note{color:#646970;font-size:12px}
.ms-pure-an{border-left:4px solid #00a32a}.ms-pure-weg{background:#f6f7f7;color:#8c8f94;border-style:dashed}.ms-pure-weg h2{color:#646970}.ms-pure-pill{background:#e6f4ea;color:#14631f;font-weight:400;vertical-align:2px}
.ms-card{overflow-x:auto;box-sizing:border-box;max-width:100%}.ms-tbl td{word-break:break-word}.ms .regular-text,.ms input[type=text],.ms input[type=url],.ms textarea{max-width:100%;box-sizing:border-box}
@media(max-width:782px){.ms-card{padding:12px}.ms-kpis{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.ms-kpi{padding:10px 12px}.ms-kpi b{font-size:21px}.ms-tbl{min-width:560px;font-size:12px}.ms-tbl td,.ms-tbl th{padding:5px 6px}.ms-row{grid-template-columns:minmax(0,1.2fr) minmax(0,1.4fr) 40px}.ms-wide .ms-row{grid-template-columns:minmax(0,2fr) minmax(0,1fr) 40px}.ms-big{font-size:28px}.ms .form-table,.ms .form-table tbody,.ms .form-table tr,.ms .form-table th,.ms .form-table td{display:block;width:auto;padding:6px 0}.ms-tbl.ms-fit{min-width:0}.ms-tbl.ms-fit td,.ms-tbl.ms-fit th{word-break:normal;overflow-wrap:break-word}.ms-tabs{position:static!important;top:0!important;display:flex!important;flex-wrap:nowrap!important;gap:6px;white-space:nowrap;overflow-x:auto;-webkit-overflow-scrolling:touch;margin:8px 0!important}.ms-tabs a{flex:0 0 auto;white-space:nowrap}.ms-pill{white-space:nowrap}#ms-produkte .ms-tbl td:nth-child(2){min-width:200px}.ms-tabs a.button{margin-bottom:0}.ms-card h2 small{display:block;margin-top:2px}.ms-card h2 small a{display:inline-block;padding:4px 2px}.ms-card:has(.ms-tbl:not(.ms-fit))::after{content:"← Tabelle seitlich wischen →";display:block;font-size:11px;color:#8c8f94;text-align:center;margin-top:4px}}

/* 0.56 Optik: ruhige Karten, größere Bedienelemente, gut lesbare Schrift */
.ms{--ms-ink:#1d2327;--ms-mut:#646970;--ms-line:#e3e5e8;--ms-bg:#fff;--ms-acc:#2271b1;--ms-acc2:#135e96;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;color:var(--ms-ink);line-height:1.5}
.ms h1{font-size:24px;font-weight:700;letter-spacing:-.01em;margin:16px 0 4px}
.ms-card{border:1px solid var(--ms-line);border-radius:14px;box-shadow:0 1px 2px rgba(16,24,40,.05);padding:18px 22px}
.ms-card h2{font-size:17px;font-weight:650;letter-spacing:-.005em;margin:0 0 12px}
.ms-kpi{border:1px solid var(--ms-line);border-radius:14px;box-shadow:0 1px 2px rgba(16,24,40,.05);border-top:3px solid var(--ms-acc);padding:16px 18px}
.ms-kpi b{font-size:28px;font-weight:700;letter-spacing:-.02em}.ms-kpi span{font-size:12.5px;line-height:1.4}
.ms .button,.ms .button-primary,.ms .button-secondary{border-radius:999px;min-height:36px;line-height:34px;padding:0 16px;font-weight:600;font-size:13.5px;transition:background .15s,box-shadow .15s}
.ms .button:not(.button-primary){background:#fff;border-color:#c3c8cf;color:var(--ms-acc2)}.ms .button:not(.button-primary):hover{background:#f0f6fc;border-color:var(--ms-acc)}
.ms .button-primary{background:var(--ms-acc);border-color:var(--ms-acc);box-shadow:0 1px 2px rgba(34,113,177,.3)}.ms .button-primary:hover{background:var(--ms-acc2)}
.ms .button:focus-visible,.ms a:focus-visible,.ms input:focus-visible,.ms select:focus-visible{outline:2px solid var(--ms-acc);outline-offset:2px}
.ms-tbl th{font-size:11.5px;font-weight:650;text-transform:uppercase;letter-spacing:.04em;color:var(--ms-mut);border-bottom:2px solid var(--ms-line)}
.ms-tbl td,.ms-tbl th{padding:9px 10px}.ms-tbl tbody tr:hover{background:#f6f9fc}.ms-tbl td{border-bottom:1px solid #eef0f2}
.ms-bar{height:12px;border-radius:6px}.ms-bar i{border-radius:6px}
.ms select,.ms input[type=text],.ms input[type=number],.ms input[type=url]{min-height:36px;border-radius:8px}
.ms-pill{padding:2px 10px;font-weight:500}.ms-fl{width:20px;height:15px;vertical-align:-2px;border-radius:2px;box-shadow:0 0 0 1px rgba(0,0,0,.15);object-fit:cover}.ms-cc{display:inline-block;min-width:22px;text-align:center;font-size:10px;font-weight:700;line-height:1;background:#e8f0f8;color:#135e96;border-radius:4px;padding:3px 4px}
.ms-tbl td.num,.ms-tbl th.num{white-space:nowrap}.ms-tbl.ms-fit td:last-child{white-space:nowrap}
@media(max-width:782px){.ms-card{border-radius:12px;padding:14px}.ms .button,.ms .button-primary{min-height:40px;line-height:38px;padding:0 14px}.ms-kpi b{font-size:24px}.ms-tbl td,.ms-tbl th{padding:8px 6px}.ms select,.ms input[type=text]{min-height:42px;font-size:16px}}
@media(prefers-reduced-motion:reduce){.ms *{animation:none!important;transition:none!important}}
/* 0.59.1 Seitennamen: kurzer Name, ganze Adresse beim Antippen; Tabellen mit Seitennamen als Karten auf dem Handy */
.ms-pgc{min-width:11em}.ms-tbl td.ms-pgc{word-break:normal;overflow-wrap:break-word}
.ms-pg summary{cursor:pointer;list-style:none;display:block;line-height:1.35}.ms-pg summary::-webkit-details-marker{display:none}
.ms-pg-n{font-weight:500;color:var(--ms-ink,#1d2327)}.ms-pg summary:hover .ms-pg-n{color:var(--ms-acc,#2271b1);text-decoration:underline dotted}
.ms-pg-s{display:inline-block;margin-left:6px;padding:0 6px;border-radius:6px;background:#eef3f8;color:#50575e;font-size:11.5px;vertical-align:1px;white-space:nowrap}
.ms-pg[open] summary{margin-bottom:3px}.ms-pg a,.ms-pg>span{display:block;font-size:12.5px;color:var(--ms-acc2,#135e96);word-break:break-all}
.ms-tbl.ms-stack td.num{white-space:nowrap}.ms-tbl.ms-stack th{text-transform:none;letter-spacing:0;font-size:12.5px}.ms-tbl.ms-stack th.num{white-space:normal;vertical-align:bottom;line-height:1.25;min-width:4.5em;max-width:7.5em;hyphens:auto}.ms-tbl.ms-stack th,.ms-tbl.ms-stack td{padding-left:7px;padding-right:7px}.ms-bs-io{margin:2px 0}.ms-bs-io .ms-pg{display:inline-block;vertical-align:top}
@media(max-width:782px){
.ms-tbl.ms-stack{min-width:0;display:block}.ms-tbl.ms-stack thead{display:none}.ms-tbl.ms-stack tbody{display:block}
.ms-tbl.ms-stack tr{display:flex;flex-wrap:wrap;gap:4px 14px;padding:10px 2px;border-bottom:1px solid var(--ms-line,#e3e5e8)}
.ms-tbl.ms-stack td{display:block;border:0;padding:0!important}.ms-tbl.ms-stack td.ms-pgc{flex:1 0 100%;min-width:0;font-size:16px}
.ms-tbl.ms-stack td.num{text-align:left;font-size:15px}.ms-tbl.ms-stack td[data-l]::before{content:attr(data-l) ": ";color:var(--ms-mut,#646970);font-size:13.5px}
.ms-card:has(.ms-tbl.ms-stack)::after{display:none}.ms-pg a,.ms-pg>span{font-size:14px}.ms-pg-s{font-size:13px}
}
/* 0.61 Roboter im Verlauf */
.ms-rkl{display:inline-block;min-width:16px;height:16px;padding:0 3px;border-radius:4px;color:#fff;font-size:10.5px;font-weight:700;line-height:16px;text-align:center;vertical-align:1px}
.ms-live-card .ms-bar-r,.ms-live-card .ms-bar-v{cursor:pointer}.ms-live-card .ms-bar-r:hover,.ms-live-card .ms-bar-v:hover{fill-opacity:1;filter:brightness(1.12)}
.ms-tip{min-height:1.4em}.ms-tip.on{color:#1d2327;background:#f6f7f7;border-radius:6px;padding:4px 8px}
/* 0.60 Liste „Was gerade passiert“: Zeit schmal, Seite bekommt den Platz */
.ms-live{table-layout:auto;width:100%}.ms-live td{vertical-align:top}.ms-live td.ms-w{white-space:nowrap;width:1%;color:#646970;font-variant-numeric:tabular-nums}
.ms-live td:nth-child(2){min-width:12em}.ms-live .ms-lp{font-weight:500;text-decoration:none}.ms-live .ms-lp:hover{text-decoration:underline}.ms-live td .ms-note{display:block}
@media(max-width:782px){.ms-live,.ms-live tbody{display:block;min-width:0}.ms-live tr{display:flex;flex-wrap:wrap;gap:2px 10px;padding:8px 0;border-bottom:1px solid #eef0f2}.ms-live td{display:block;border:0;padding:0!important;min-width:0!important}.ms-live td.ms-w{flex:0 0 auto;width:auto}.ms-live td:nth-child(2){flex:1 1 60%}.ms-live .ms-pill{white-space:normal;display:inline-block;max-width:100%;overflow-wrap:anywhere}.ms-live td:nth-child(n+3){flex:0 1 auto;color:#50575e}}
/* 0.60 Handy: Balkenzeilen zweizeilig (Name ganz lesbar), Reiterleiste mit Hinweis auf mehr, Diagrammtexte lesbar */
@media(max-width:782px){
.ms-row{grid-template-columns:minmax(0,1fr) auto!important;grid-template-areas:"n n" "b v";row-gap:3px;column-gap:10px}
.ms-row .n{grid-area:n;white-space:normal!important;overflow:visible!important;text-overflow:clip!important;line-height:1.35}.ms-row .ms-bar{grid-area:b}.ms-row .v{grid-area:v;white-space:nowrap;min-width:3em}
.ms-tabs{-webkit-mask-image:linear-gradient(90deg,#000 85%,transparent);mask-image:linear-gradient(90deg,#000 85%,transparent)}
.ms-tabs.ms-end{-webkit-mask-image:none;mask-image:none}
.ms-tbl.ms-stack td.ms-c1{flex:1 0 100%;min-width:0;font-size:16px;font-weight:500;white-space:normal}
}
/* 0.59 Handy: größere, gut lesbare Schrift (Fließtext 16 px, Tabellen und Hinweise mindestens 14 px) */
@media(max-width:782px){
.ms{font-size:16px;line-height:1.55}.ms p,.ms li,.ms summary,.ms label{font-size:16px}
.ms h1{font-size:23px}.ms-card h2{font-size:19px;line-height:1.3}.ms-card h2 small{font-size:14px}
.ms-note{font-size:14.5px;line-height:1.5}
.ms-kpi b{font-size:26px}.ms-kpi span{font-size:14.5px}.ms-d{font-size:14px}
.ms-tbl,.ms-bot .ms-tbl{font-size:15px}.ms-tbl th{font-size:13px;letter-spacing:.02em}.ms-tbl td,.ms-tbl th{padding:10px 8px}
.ms-row{font-size:15px;margin:8px 0}.ms-row .v{font-size:15px}.ms-bar{height:14px}
.ms-pill{font-size:13.5px;padding:3px 10px}.ms-cc,.ms-g{font-size:12px}
.ms .button,.ms .button-primary,.ms .button-secondary{font-size:15.5px;min-height:44px;line-height:42px}
.ms select,.ms input,.ms textarea{font-size:16px}
.ms-tabs a{font-size:15.5px}
.ms [style*="font-size:10px"],.ms [style*="font-size:11px"],.ms [style*="font-size:12px"],.ms [style*="font-size:12.5px"],.ms [style*="font-size:13px"]{font-size:14.5px!important}
.ms-card:has(.ms-tbl:not(.ms-fit))::after{font-size:13px}
}

/* 0.66 kompakter Kopf: Reiter zuerst, dann schmale Leisten */
.ms .ms-live-card.ms-off{padding:5px 12px;margin:6px 0 8px}.ms .ms-live-card.ms-off h2{margin:0;font-size:13px}.ms .ms-live-card.ms-off h2 small a:not(#ms-tg),.ms .ms-live-card.ms-off h2 small label{display:none}
.ms .ms-tabs{margin:8px 0 8px}
.ms .ms-kb{padding:6px 12px;margin:6px 0;display:flex;flex-wrap:wrap;gap:4px 8px;align-items:center}
.ms .ms-kb a{white-space:nowrap}.ms .ms-kb input[type=date],.ms .ms-kb select{min-height:28px;height:28px;padding:0 8px;line-height:1;font-size:13px;width:auto!important}.ms .ms-kb input[type=date]{width:132px!important}.ms .ms-kb form{margin:0!important}
.ms .ms-meta{padding:5px 12px;margin:6px 0;display:flex;flex-wrap:wrap;gap:4px 14px;align-items:center}.ms .ms-meta .ms-zr{line-height:1.4}.ms .ms-kurz{color:#8a5a00}
.ms .ms-sw{display:inline-flex;align-items:center;gap:7px;text-decoration:none;color:#50575e;font-weight:600;cursor:pointer}
.ms .ms-sw i{position:relative;width:34px;height:18px;border-radius:999px;background:#c3c4c7;transition:background .15s}
.ms .ms-sw i:after{content:"";position:absolute;top:2px;left:2px;width:14px;height:14px;border-radius:50%;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.3);transition:left .15s}
.ms .ms-sw.on i{background:#2271b1}.ms .ms-sw.on i:after{left:18px}.ms .ms-sw:focus-visible{outline:2px solid #2271b1;outline-offset:2px;border-radius:4px}
.ms details.ms-fdet,.ms details.ms-stat{display:block;padding:6px 12px;margin:6px 0}.ms details>summary{cursor:pointer;list-style:none}.ms details>summary::-webkit-details-marker{display:none}
.ms details.ms-fdet>summary:after,.ms details.ms-stat>summary:after{content:"▾";float:right;color:#787c82}.ms details[open].ms-fdet>summary:after,.ms details[open].ms-stat>summary:after{content:"▴"}
.ms .ms-fdet .ms-nav{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
.ms .ms-card.ms-pure-an{padding:8px 12px;margin:6px 0}
/* 0.65 Pillen nie umbrechen, Echtzeit-Karte (Zeitfenster als Schalter, Grafik), Tabellen unter Klicks */
.ms-pill{white-space:nowrap}.ms-live .ms-pill{white-space:normal}
#ms-live{position:relative}
.ms .ms-live-card h2 small{font-size:13px}.ms .ms-live-card h2 small a{display:inline-block;padding:2px 10px;margin:0 1px;border-radius:999px;font-weight:500;color:#50575e;text-decoration:none}
.ms .ms-live-card h2 small a:hover{background:#f0f6fc;color:#135e96}.ms .ms-live-card h2 small a.ms-on{background:#2271b1;color:#fff;font-weight:600}
.ms .ms-live-card h2 small a#ms-tg{border:1px solid #dcdcde;color:#646970}
.ms-lc{display:block;margin-top:6px}.ms-lc text{font-family:inherit}
.ms-lgd{display:flex;flex-wrap:wrap;gap:4px 16px;align-items:center;margin:8px 0 2px}.ms-lgd .ms-leg{margin-right:0}.ms-hint{margin:2px 0 10px}
#ms-t-k .ms-tbl th{white-space:normal;vertical-align:bottom;line-height:1.25}
.ms-klick th,.ms-klick td{padding-left:8px;padding-right:8px}.ms-klick td:first-child{white-space:nowrap}
.ms-clamp{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}.ms-clamp1{-webkit-line-clamp:1}
@media(min-width:783px){
#ms-produkte .ms-tbl td{vertical-align:middle}
#ms-produkte .ms-tbl td,#ms-produkte .ms-tbl th{padding-left:6px;padding-right:6px}
#ms-produkte .ms-tbl td:nth-child(2){min-width:210px}
#ms-produkte .ms-tbl td:nth-child(3),#ms-produkte .ms-tbl td:nth-child(10){white-space:nowrap}
#ms-produkte .ms-tbl td:nth-child(9){min-width:120px;max-width:170px}
#ms-produkte .ms-tbl th.num{min-width:3em}
}
</style>';
        echo Mini_Statistik_UI::css() . Mini_Statistik_UI::tip_js(); // 0.63: ruhigere Gestaltung, Drill-down
        // 0.60 Handy-Feinschliff: Tabellen ab 3 Spalten werden Karten, Diagrammbeschriftungen bleiben lesbar, Reiterleiste zeigt „mehr“
        echo '<script>(function(){
function poli(){if(window.innerWidth>782)return;var R=document.querySelector(".ms");if(!R)return;
R.querySelectorAll("table.ms-tbl:not(.ms-stack):not(.ms-nostack)").forEach(function(t){var th=[].map.call(t.querySelectorAll("thead th"),function(x){return x.textContent.trim();});if(th.length<3)return;
t.classList.add("ms-stack");t.querySelectorAll("tbody tr").forEach(function(tr){var c=tr.children;if(c.length!==th.length)return;for(var i=0;i<c.length;i++){if(i===0){if(!c[i].classList.contains("ms-pgc"))c[i].classList.add("ms-c1");}else if(!c[i].hasAttribute("data-l")&&th[i])c[i].setAttribute("data-l",th[i]);}});});
R.querySelectorAll("svg[viewBox]").forEach(function(g){if(g.dataset.msf==g.clientWidth||!g.clientWidth)return;g.dataset.msf=g.clientWidth;if(!g.dataset.vb0)g.dataset.vb0=g.getAttribute("viewBox");g.setAttribute("viewBox",g.dataset.vb0);var vb=g.viewBox.baseVal;if(!vb||!vb.width)return;var k=vb.width/g.clientWidth;if(k<1.15)return;
var T=[].slice.call(g.querySelectorAll("text"));T.forEach(function(x){if(!x.dataset.f0)x.dataset.f0=x.getAttribute("font-size")||"12";x.setAttribute("font-size",Math.max(parseFloat(x.dataset.f0),11*k).toFixed(1));x.style.display="";});
var keep=[];T.reverse().forEach(function(x){var b;try{b=x.getBBox();}catch(e){return;}var p=2*k;for(var i=0;i<keep.length;i++){var c=keep[i];if(b.x<c.x+c.width+p&&c.x<b.x+b.width+p&&b.y<c.y+c.height&&c.y<b.y+b.height){x.style.display="none";return;}}keep.push(b);});
try{var bb=g.getBBox();var x0=Math.min(vb.x,bb.x),y0=Math.min(vb.y,bb.y),x1=Math.max(vb.x+vb.width,bb.x+bb.width),y1=Math.max(vb.y+vb.height,bb.y+bb.height+2);g.setAttribute("viewBox",x0+" "+y0+" "+(x1-x0)+" "+(y1-y0));}catch(e){}});
R.querySelectorAll(".ms-tabs").forEach(function(n){if(n.dataset.msw)return;n.dataset.msw=1;var f=function(){n.classList.toggle("ms-end",n.scrollLeft+n.clientWidth>=n.scrollWidth-4);};n.addEventListener("scroll",f,{passive:true});f();});}
var tm;function sch(){clearTimeout(tm);tm=setTimeout(poli,120);}
document.addEventListener("DOMContentLoaded",function(){poli();var R=document.querySelector(".ms");if(R&&window.MutationObserver)new MutationObserver(sch).observe(R,{childList:true,subtree:true});});window.addEventListener("resize",sch);})();</script>';
    }

    static function bars($title, $rows, $class = '', $wide = false) {
        // $rows: [[label, value, (Link zur Einzelansicht)], ...]
        $max = 1; foreach ($rows as $r) $max = max($max, (int)$r[1]);
        echo '<div class="ms-card' . ($wide ? ' ms-wide' : '') . '"><h2>' . esc_html($title) . '</h2>';
        if (!$rows) echo '<p class="ms-note">Noch keine Daten.</p>';
        foreach ($rows as $r) {
            $cls = $class;
            if (is_array($class)) $cls = $class[$r[0]] ?? '';
            $lab = esc_html(self::pg_label($r[0]));
            if (!empty($r[2])) $lab = '<a class="ms-dd" href="' . esc_url($r[2]) . '">' . $lab . '</a>'; // 0.63: Drill-down
            echo '<div class="ms-row"><span class="n" title="' . esc_attr($r[0]) . '">' . $lab . '</span><div class="ms-bar ' . esc_attr($cls) . '"><i style="width:' . round(100 * (int)$r[1] / $max) . '%"></i></div><span class="v">' . (int)$r[1] . '</span></div>';
        }
        echo '</div>';
    }

    // Klicks nach Seite (Artikel) und nach Website
    static function clicks_by_page($w, $multi) {
        global $wpdb;
        $t = self::table();
        $rows = $wpdb->get_results("SELECT site, path, target, item, pn, label, COUNT(*) n FROM $t WHERE kind='click' AND $w GROUP BY site, path, target, item, pn, label LIMIT 8000");
        $views = []; foreach ($wpdb->get_results("SELECT site, path, COUNT(*) v FROM $t WHERE kind='view' AND $w GROUP BY site, path") as $r) $views[$r->site . $r->path] = (int)$r->v;
        $pg = []; $si = [];
        foreach ($rows as $r) {
            $k = $r->site . $r->path; $pp = self::partner($r->target); $n = (int)$r->n;
            $pg[$k] ??= ['n' => 0, 'Amazon' => 0, 'eBay' => 0, 'Sonstige' => 0, 'Eigene Seiten' => 0, 'prod' => [], 'site' => $r->site];
            $pg[$k]['n'] += $n; $pg[$k][$pp] += $n;
            $nm = $r->pn !== '' ? $r->pn : ($r->label !== '' ? $r->label : ($r->item !== '' ? $r->item : $r->target));
            $pg[$k]['prod'][$nm] = ($pg[$k]['prod'][$nm] ?? 0) + $n;
            $si[$r->site] ??= ['n' => 0, 'Amazon' => 0, 'eBay' => 0, 'Sonstige' => 0, 'Eigene Seiten' => 0]; $si[$r->site]['n'] += $n; $si[$r->site][$pp] += $n;
        }
        uasort($pg, fn($a, $b) => $b['n'] <=> $a['n']); uasort($si, fn($a, $b) => $b['n'] <=> $a['n']);
        $sv = []; foreach ($views as $k => $v) { $site = strstr($k, '/', true); if ($site !== false) $sv[$site] = ($sv[$site] ?? 0) + $v; }
        $out = '';
        if ($multi) {
            $out .= '<div class="ms-card"><h2>Klicks nach Website</h2><table class="ms-tbl"><thead><tr><th>Website</th><th class="num">Klicks</th><th class="num">Amazon</th><th class="num">eBay</th><th class="num">Sonstige</th><th class="num">Aufrufe</th><th class="num">Klickrate</th></tr></thead><tbody>';
            foreach ($si as $site => $x) { $v = $sv[$site] ?? 0; $out .= '<tr><td>' . esc_html($site) . '</td><td class="num"><b>' . $x['n'] . '</b></td><td class="num">' . $x['Amazon'] . '</td><td class="num">' . $x['eBay'] . '</td><td class="num">' . ($x['Sonstige'] + $x['Eigene Seiten']) . '</td><td class="num">' . $v . '</td><td class="num">' . ($v ? round(100 * $x['n'] / $v) . ' %' : '–') . '</td></tr>'; }
            if (!$si) $out .= '<tr><td colspan="7">Noch keine Klicks.</td></tr>';
            $out .= '</tbody></table></div>';
        }
        $out .= '<div class="ms-card"><h2>Klicks nach Seite (Artikel)</h2><div class="ms-scroll"><table class="ms-tbl"><thead><tr><th>Seite</th><th class="num">Klicks</th><th class="num">Amazon</th><th class="num">eBay</th><th class="num">Sonstige</th><th class="num">Aufrufe</th><th class="num">Klickrate</th><th>Meistgeklickt auf dieser Seite</th></tr></thead><tbody>';
        foreach (array_slice($pg, 0, 100, true) as $k => $x) {
            $v = $views[$k] ?? 0; arsort($x['prod']);
            $top = []; foreach (array_slice($x['prod'], 0, 3, true) as $nm => $c) $top[] = esc_html(mb_substr((string)$nm, 0, 50)) . ' (' . (int)$c . ')';
            $out .= '<tr><td><a href="' . esc_url('https://' . $k) . '" target="_blank" rel="noopener noreferrer">' . esc_html($k) . '</a></td><td class="num"><b>' . $x['n'] . '</b></td><td class="num">' . $x['Amazon'] . '</td><td class="num">' . $x['eBay'] . '</td><td class="num">' . ($x['Sonstige'] + $x['Eigene Seiten']) . '</td><td class="num">' . $v . '</td><td class="num">' . ($v ? round(100 * $x['n'] / $v) . ' %' : '–') . '</td><td class="ms-note">' . implode('<br>', $top) . '</td></tr>';
        }
        if (!$pg) $out .= '<tr><td colspan="8">Noch keine Klicks.</td></tr>';
        return $out . '</tbody></table></div><p class="ms-note">Die 100 Seiten mit den meisten Klicks im gewählten Zeitraum. Spaltenköpfe anklicken zum Sortieren.</p></div>';
    }

    // Roboter in der Übersicht: wer sich zu erkennen gibt, wie viele sich verstecken, Geräte
    static function robot_overview($w, $meas, $bots, $quiet, $rdev) {
        global $wpdb;
        $t = self::table();
        $named = []; $tot = 0;
        foreach ($wpdb->get_results("SELECT label, COUNT(*) n FROM $t WHERE kind='robot' AND $w GROUP BY label ORDER BY n DESC LIMIT 30") as $r) { $named[$r->label] = (int)$r->n; $tot += (int)$r->n; }
        if (!$named && $meas < 20) return '';
        ob_start();
        echo '<div class="ms-grid">';
        $rows = []; foreach ($named as $nm => $n) $rows[] = [$nm . ' (' . round(100 * $n / max(1, $tot)) . ' %)', $n];
        self::bars('Roboter, die sich zu erkennen geben', $rows, '', true);
        if ($meas >= 20) {
            $hid = $bots + $quiet;
            self::bars('Roboter, die sich verstecken (Schätzung)', [
                ['als automatisiert gemeldet (' . round(100 * $bots / max(1, $hid)) . ' %)', $bots],
                ['ganz ohne Maus, Touch oder Taste (' . round(100 * $quiet / max(1, $hid)) . ' %)', $quiet],
            ], '', true);
            $dr = []; foreach (['desktop' => 'Desktop', 'mobil' => 'Mobil', 'tablet' => 'Tablet', 'unbekannt' => 'Unbekannt'] as $k => $l) if (!empty($rdev[$k])) $dr[] = [$l . ' (' . round(100 * $rdev[$k] / max(1, $hid)) . ' %)', $rdev[$k]];
            self::bars('Gerät der versteckten Roboter', $dr, '', true);
        }
        echo '</div><p class="ms-note">Zahlen links: Zugriffe von Robotern, die sich selbst benennen (Prozent = Anteil an allen benannten Robotern). Rechts: Besucher, die wie Roboter wirken. „Ohne Maus, Touch oder Taste" fasst die Signale zusammen, einzeln lassen sie sich nicht trennen. Alles sind Schätzungen und stehen nicht in den Besucherzahlen.';
        return ob_get_clean();
    }

    // Seitenname statt langer Adresse: „Kaffee gegen Schnecken“ statt „schneckenhilfe.de/kaffee-gegen-schnecken/“.
    // Antippen oder Klick zeigt die ganze Adresse (mit Link), Maus darüber zeigt sie als Tooltip.
    static $pg_site = '';
    // Seitentitel je Adresse (aus document.title beim Aufruf). Keine personenbezogenen Daten; höchstens 4000 Einträge.
    const TITLES = 'mini_statistik_titel';
    static function titles() {
        static $m = null;
        if ($m === null) { $m = get_option(self::TITLES, []); if (!is_array($m)) $m = []; }
        return $m;
    }
    static function note_title($site, $path, $ti) {
        $ti = trim(html_entity_decode(wp_strip_all_tags($ti), ENT_QUOTES, 'UTF-8'));
        if ($ti === '' || $path === '') return;
        // „Seitenname – Website“ → „Seitenname“
        $parts = preg_split('/\s+[–—|·•»:\-]\s+/u', $ti);
        if (count($parts) > 1) { $last = array_pop($parts); $rest = implode(' – ', $parts); if (mb_strlen($rest) >= 3) $ti = $rest; else $ti = $rest . ' – ' . $last; }
        $ti = mb_substr($ti, 0, 120);
        $k = $site . $path; $m = self::titles();
        if (($m[$k] ?? '') === $ti) return;
        $m = get_option(self::TITLES, []); if (!is_array($m)) $m = [];
        $m[$k] = $ti;
        if (count($m) > 4000) $m = array_slice($m, -3500, null, true);
        update_option(self::TITLES, $m, false);
    }
    static function pg_name($path, $site = '', $mit_site = true) {
        $path = (string)$path;
        $site0 = $site;
        $site = $site !== '' ? $site : self::$pg_site;
        if ($path === '' || $path === '/') {
            // Zentrale mit mehreren Seiten: „Startseite schneckenhilfe“ statt nur „Startseite“
            if ($mit_site && $site0 !== '' && self::$pg_site === '' && self::opts()['mode'] === 'hub' && count(self::allowed_sites()) > 1) return 'Startseite ' . preg_replace('/^www\.|\.[a-z.]+$/i', '', $site0);
            return 'Startseite';
        }
        if ($site !== '') { $m = self::titles(); if (!empty($m[$site . $path])) return $m[$site . $path]; }
        $seg = trim((string)strrchr('/' . trim($path, '/'), '/'), '/');
        $seg = rawurldecode($seg);
        $seg = preg_replace('/\.(html?|php)$/i', '', $seg);
        $seg = trim(preg_replace('/[-_+]+/', ' ', $seg));
        if ($seg === '') return $path;
        if (preg_match('/^\d+$/', $seg)) return 'Seite ' . $seg;
        // häufige Umschreibungen zurück in Umlaute (nur sichere Wortteile)
        $seg = preg_replace(['/ae(?=[bcdfghklmnprstz])/u', '/oe(?=[bcdfghklmnprstz])/u', '/(?<![aeiq])ue(?=[bcdfghklmnprstz])/u'], ['ä', 'ö', 'ü'], $seg);
        $seg = mb_strtoupper(mb_substr($seg, 0, 1)) . mb_substr($seg, 1);
        return mb_strlen($seg) > 70 ? mb_substr($seg, 0, 68) . '…' : $seg;
    }
    static function pg_cell($label, $site = '') {
        $label = (string)$label; $host = (string)$site; $multi = false;
        if ($label !== '' && $label[0] !== '/' && ($sl = strpos($label, '/')) !== false) { $host = substr($label, 0, $sl); $path = substr($label, $sl); $multi = $site === ''; }
        else $path = $label;
        if ($host === '') $host = self::$pg_site;
        $full = $host !== '' ? $host . $path : $path;
        $tag = $multi ? '<small class="ms-pg-s">' . esc_html(preg_replace('/^www\.|\.[a-z.]+$/i', '', $host)) . '</small>' : '';
        return '<details class="ms-pg"><summary title="' . esc_attr($full) . '"><span class="ms-pg-n">' . esc_html(self::pg_name($path, $host, false)) . '</span>' . $tag . '</summary>'
            . ($host !== '' ? '<a href="' . esc_url('https://' . $full) . '" target="_blank" rel="noopener">' . esc_html($full) . '</a>' : '<span>' . esc_html($full) . '</span>')
            . (($dl = Mini_Statistik_Drilldown::url('seite', $full)) !== '' ? '<a class="ms-dd-mehr" href="' . esc_url($dl) . '">Einzelheiten: Verlauf, Herkunft, Klicks →</a>' : '') . '</details>';
    }

    static function pg_label($label) {
        $label = (string)$label;
        if (!preg_match('~(^|\s)([a-z0-9.\-]+\.[a-z]{2,})?/~i', $label)) return $label;
        $out = [];
        foreach (preg_split('/\s+→\s+/u', $label) as $part) {
            if (preg_match('~^([a-z0-9.\-]+\.[a-z]{2,})(/\S*)$~i', $part, $mm)) $out[] = self::pg_name($mm[2], $mm[1]);
            elseif (preg_match('~^/\S*$~', $part)) $out[] = self::pg_name($part);
            else $out[] = $part;
        }
        return implode(' → ', $out);
    }

    static function dauer($s) {
        if ($s < 60) return $s . ' Sek.';
        if ($s < 3600) return round($s / 60) . ' Min.';
        return floor($s / 3600) . ' Std. ' . round(($s % 3600) / 60) . ' Min.';
    }

    // Einzelne Roboter-Besuche mit Nummer: wann, wie lange, Einstieg, Ausstieg, Weg durch die Seiten, Bewegung
    static function bot_sessions_card($w) {
        global $wpdb;
        $t = self::table(); $b = self::table_bs();
        $ids = $wpdb->get_col("SELECT DISTINCT bs FROM $t WHERE kind='robot' AND bs>0 AND $w ORDER BY bs DESC LIMIT 5000");
        if (!$ids) return '<div class="ms-card"><h2>Einzelne Besuche mit Nummer</h2><p class="ms-note">Noch keine nummerierten Besuche. Ab Version 0.59 bekommt jeder Roboter-Besuch eine eigene Nummer; ältere Zugriffe bleiben ohne Nummer.</p></div>';
        $in = implode(',', array_map('intval', $ids));
        $labels = $wpdb->get_col("SELECT label FROM $b WHERE id IN ($in) GROUP BY label ORDER BY COUNT(*) DESC LIMIT 40");
        $ss = $wpdb->get_results("SELECT * FROM $b WHERE id IN ($in) ORDER BY id DESC LIMIT 300");
        $steps = [];
        if ($ss) foreach ($wpdb->get_results('SELECT bs, ts, path, via FROM ' . $t . " WHERE kind='robot' AND bs IN (" . implode(',', array_map(fn($x) => (int)$x->id, $ss)) . ') ORDER BY id LIMIT 20000') as $r) $steps[(int)$r->bs][] = $r;
        ob_start();
        echo '<div class="ms-card ms-bsc"><h2>Einzelne Besuche mit Nummer <small>(die letzten 300 im Zeitraum)</small></h2>';
        echo '<p class="ms-note">Jeder Besuch eines Roboters bekommt eine eigene Nummer, gezählt je Roboter (z. B. „Google #1842“ ist der 1842. Besuch von Google). Ein Besuch endet, wenn der Roboter 30 Minuten lang nichts mehr abruft. Gespeichert werden weder IP noch Besucherkennung.</p>';
        echo '<p class="ms-chips" onclick="var a=event.target.closest(\'.ms-chip\');if(!a)return;var f=a.getAttribute(\'data-l\'),c=this.parentNode,n=0;this.querySelectorAll(\'.ms-chip\').forEach(function(x){x.classList.toggle(\'on\',x===a)});c.querySelectorAll(\'.ms-bs\').forEach(function(d){var s=(!f||d.getAttribute(\'data-l\')===f)&&n<100;if(s)n++;d.style.display=s?\'\':\'none\'})"><button type="button" class="ms-chip on" data-l="">Alle</button>';
        foreach ($labels as $l) echo '<button type="button" class="ms-chip" data-l="' . esc_attr($l) . '">' . esc_html($l) . '</button>';
        echo '</p>'; $k_ = 0;
        foreach ($ss as $x) {
            $dur = max(0, strtotime($x->t1 . ' UTC') - strtotime($x->t0 . ' UTC'));
            $live = strtotime($x->t1 . ' UTC') > time() - self::BS_GAP;
            $act = ((int)$x->mv || (int)$x->sc || (int)$x->cl);
            $st = $steps[(int)$x->id] ?? [];
            $pages = count(array_unique(array_map(fn($r) => $r->path, $st)));
            echo '<details class="ms-bs' . ($act ? ' ms-bs-act' : '') . '" data-l="' . esc_attr($x->label) . '"' . ($k_++ >= 100 ? ' style="display:none"' : '') . '><summary><span class="ms-bs-nr">' . esc_html($x->label) . ' #' . (int)$x->nr . '</span>'
                . ($live ? ' <span class="ms-pill" style="background:#d7f0dd;color:#14631f">gerade da</span>' : '')
                . ($act ? ' <span class="ms-pill" style="background:#fbe1de;color:#a02a1e">bewegt sich</span>' : '')
                . '<span class="ms-bs-meta">' . esc_html(wp_date('d.m.y H:i', strtotime($x->t0 . ' UTC'))) . ' · ' . esc_html(self::dauer($dur)) . ' · ' . (int)$x->hits . ((int)$x->hits === 1 ? ' Abruf' : ' Abrufe') . ($pages ? ', ' . $pages . ($pages === 1 ? ' Seite' : ' Seiten') : '') . ' · ' . esc_html($x->site) . '</span></summary>';
            echo '<div class="ms-bs-body"><div class="ms-bs-io"><b>Einstieg:</b> ' . self::pg_cell($x->p_in, $x->site) . '</div><div class="ms-bs-io"><b>Ausstieg:</b> ' . self::pg_cell($x->p_out, $x->site) . '</div>';
            echo '<p class="ms-note">' . ((int)$x->js ? 'Führte JavaScript aus (' . (int)$x->js . '×).' : 'Ohne JavaScript, holt nur den Quelltext ab.')
                . ((int)$x->mv ? ' Maus, Touch oder Taste erkannt.' : '') . ((int)$x->sc ? ' Gescrollt bis ' . (int)$x->sc . ' %.' : '')
                . ((int)$x->secs ? ' Gemessene Zeit auf Seiten: ' . esc_html(self::dauer((int)$x->secs)) . '.' : '') . ((int)$x->cl ? ' ' . (int)$x->cl . ' Klicks' . ($x->ct !== '' ? ', zuletzt nach ' . esc_html($x->ct) : '') . '.' : '')
                . ' Kennung: <code>' . esc_html($x->ua) . '</code></p>';
            if ($st) {
                echo '<ol class="ms-bs-weg">'; $prev = null;
                foreach (array_slice($st, 0, 60) as $r) {
                    $gap = $prev ? strtotime($r->ts . ' UTC') - strtotime($prev . ' UTC') : null; $prev = $r->ts;
                    echo '<li><span class="ms-note">' . esc_html(wp_date('H:i:s', strtotime($r->ts . ' UTC'))) . ($gap !== null ? ' (+' . esc_html(self::dauer($gap)) . ')' : '') . '</span> <span title="' . esc_attr($x->site . $r->path) . '">' . esc_html(self::pg_name($r->path, $x->site)) . '</span>' . ($r->via === 'js' ? ' <span class="ms-pill">JS</span>' : '') . '</li>';
                }
                if (count($st) > 60) echo '<li class="ms-note">… und ' . (count($st) - 60) . ' weitere Abrufe</li>';
                echo '</ol>';
            }
            echo '</div></details>';
        }
        if (!$ss) echo '<p class="ms-note">Für diesen Roboter gibt es im Zeitraum keine nummerierten Besuche.</p>';
        echo '<p class="ms-note">„Bewegt sich“: Roboter scrollen und klicken normalerweise nicht. Kommt das vor, steckt oft ein ferngesteuerter Browser oder ein Mensch mit ungewöhnlicher Kennung dahinter. Abrufe derselben Seite innerhalb von 10 Minuten werden nur einmal gezählt.</p></div>';
        echo '<style>.ms-chips{display:flex;flex-wrap:wrap;gap:6px}.ms-chip{display:inline-block;padding:4px 12px;border:1px solid var(--ms-line,#dcdcde);border-radius:999px;background:#fff;cursor:pointer;color:#135e96;font-size:13px}.ms-chip.on{background:#2271b1;border-color:#2271b1;color:#fff}.ms-bs{border-top:1px solid #eef0f2;padding:8px 0}.ms-bs summary{cursor:pointer;line-height:1.5}.ms-bs-nr{font-weight:650}.ms-bs-meta{display:block;color:#646970;font-size:13px}.ms-bs-act{border-left:3px solid #d63638;padding-left:8px}.ms-bs-body{padding:6px 0 4px}.ms-bs-body code{white-space:normal;word-break:break-all}.ms-bs-weg{margin:6px 0 0 22px}.ms-bs-weg li{margin:2px 0;overflow-wrap:anywhere}@media(max-width:782px){.ms-chip{padding:8px 14px;font-size:15px}.ms-bs-meta{font-size:14.5px}.ms-bs summary{font-size:16px;padding:4px 0}}</style>';
        return ob_get_clean();
    }

    // Roboter-Statistik (aus User-Agent und Server-Zugriffen; keine IP). Wege und Abstände werden aus der Reihenfolge der Zugriffe geschätzt.
    /**
     * Verdächtige Besuche: Aufrufe ohne Bewegungssignal (oder als automatisiert gemeldet), die als Welle auftreten.
     * Eine Welle = gleiche Seite, gleiches Land, Gerät, Sprache, Browser und System, Abstand zwischen zwei Aufrufen höchstens 15 Minuten.
     * Es wird nichts gelöscht oder verändert; die Liste erklärt nur, warum Besuche nicht als Mensch zählen. Keine IP, nur vorhandene Felder.
     */
    const WELLE_MIN = 8;      // so viele Aufrufe in einer Welle gelten als „Welle“
    const WELLE_LUECKE = 900; // Sekunden: länger Pause = neue Welle
    static function suspect_waves($rows) {
        $g = [];
        foreach ($rows as $r) $g[implode('|', [$r->site, $r->cc, $r->device, $r->lg, $r->br, $r->os])][] = $r;
        $out = [];
        foreach ($g as $list) {
            $run = [];
            $flush = function () use (&$run, &$out) { if ($run) $out[] = self::suspect_run($run); $run = []; };
            foreach ($list as $r) {
                if ($run && strtotime($r->ts . ' UTC') - strtotime(end($run)->ts . ' UTC') > self::WELLE_LUECKE) $flush();
                $run[] = $r;
            }
            $flush();
        }
        return $out;
    }

    static function suspect_run($run) {
        $n = count($run); $f = $run[0]; $l = end($run);
        $paths = []; $direct = 0; $auto = 0;
        foreach ($run as $r) { $paths[$r->path] = ($paths[$r->path] ?? 0) + 1; if ($r->ref === '') $direct++; if ($r->via === 'bot') $auto++; }
        arsort($paths);
        $mins = max(1, (int)round((strtotime($l->ts . ' UTC') - strtotime($f->ts . ' UTC')) / 60));
        $why = [];
        if ($auto * 2 >= $n) $why[] = ['Browser meldet Automatik', 'webdriver, Headless-Kennung oder keine Sprachliste'];
        else $why[] = ['keine Maus, Touch oder Taste', 'kein Bewegungssignal innerhalb von ' . self::BEWEIS_SEKUNDEN . ' Sekunden'];
        if ($n >= self::WELLE_MIN) $why[] = ['Welle: ' . $n . ' Aufrufe in ' . $mins . ' Min.', 'gleiches Land, Gerät, Sprache, Browser und System'];
        if ($n >= 6 && count($paths) <= 3) $why[] = ['nur ' . count($paths) . ($n >= 6 && count($paths) === 1 ? ' Seite' : ' Seiten') . ', oft wiederholt', 'Menschen lesen meist verschiedene Artikel'];
        if ($n >= 5 && $direct * 10 >= $n * 9) $why[] = ['kein Verweis (direkt)', 'kein Referrer: weder Suche noch andere Seite'];
        return ['n' => $n, 'first' => $f->ts, 'last' => $l->ts, 'site' => $f->site, 'cc' => $f->cc, 'device' => $f->device, 'lg' => $f->lg, 'br' => $f->br, 'os' => $f->os, 'paths' => $paths, 'why' => $why, 'score' => count($why)];
    }

    static function suspect_card($w) {
        if (self::$pure) return '';
        global $wpdb;
        $t = self::table();
        $hw = self::human_where();
        $rows = $wpdb->get_results("SELECT ts, site, path, cc, device, lg, br, os, via, ref FROM $t WHERE kind='view' AND $w AND NOT (1=1$hw) AND (via='bot' OR ts < '" . gmdate('Y-m-d H:i:s', time() - self::BEWEIS_SEKUNDEN) . "') ORDER BY site, cc, device, lg, br, os, ts, id LIMIT 20000");
        if (!$rows) return '';
        $waves = array_values(array_filter(self::suspect_waves($rows), function ($x) { return $x['score'] >= 2 && $x['n'] >= 3; }));
        $in = 0; foreach ($waves as $x) $in += $x['n'];
        $single = max(0, count($rows) - $in);
        usort($waves, function ($a, $b) { return strcmp($b['last'], $a['last']); });
        ob_start();
        echo '<div class="ms-card"><h2>Verdächtige Besuche <small>(zählen nicht als Mensch)</small></h2>';
        echo '<p><span class="ms-big">' . number_format_i18n(count($rows)) . '</span> Aufrufe ohne Bewegungssignal im gewählten Zeitraum, davon <b>' . number_format_i18n($in) . '</b> in ' . count($waves) . ($in === 1 || count($waves) === 1 ? ' auffälligen Welle' : ' auffälligen Wellen') . '. Dazu ' . number_format_i18n($single) . ' einzelne Aufrufe, die für eine Liste nicht auffällig genug sind (oft nur ein Mensch, der sofort wieder gegangen ist).</p>';
        if ($waves) {
            echo '<div style="overflow-x:auto"><table class="ms-tbl"><thead><tr><th>Zeit</th><th>Seite</th><th>Land · Gerät · Browser</th><th class="num">Aufrufe</th><th>Aufgerufen</th><th>Gründe</th></tr></thead><tbody>';
            foreach (array_slice($waves, 0, 30) as $x) {
                $pg = []; foreach (array_slice($x['paths'], 0, 3, true) as $p => $c) $pg[] = esc_html(self::pg_name($p, $x['site'], false)) . ' (' . (int)$c . ')';
                $why = ''; foreach ($x['why'] as $y) $why .= '<span class="ms-pill" title="' . esc_attr($y[1]) . '">' . esc_html($y[0]) . '</span> ';
                $dv = ['mobil' => 'Handy', 'tablet' => 'Tablet', 'desktop' => 'Computer'][$x['device']] ?? '';
                $a = wp_date('d.m.y H:i', strtotime($x['first'] . ' UTC')); $z = wp_date('H:i', strtotime($x['last'] . ' UTC'));
                echo '<tr><td>' . esc_html($a . ($a !== wp_date('d.m.y H:i', strtotime($x['last'] . ' UTC')) ? '–' . $z : '')) . '</td><td>' . esc_html($x['site']) . '</td><td>' . esc_html(trim(self::country_name($x['cc']) . ' · ' . $dv . ' · ' . $x['br'] . ' ' . $x['os'] . ($x['lg'] !== '' ? ' · ' . $x['lg'] : ''), ' ·')) . '</td><td class="num"><b>' . (int)$x['n'] . '</b></td><td>' . implode(', ', $pg) . '</td><td>' . $why . '</td></tr>';
            }
            echo '</tbody></table></div>';
        } else echo '<p>Keine auffälligen Wellen gefunden.</p>';
        echo '<p class="ms-note">Eine Welle sind mindestens 3 Aufrufe ohne Maus, Touch oder Taste von Besuchern mit gleichem Land, Gerät, Sprache, Browser und System, höchstens ' . (int)(self::WELLE_LUECKE / 60) . ' Minuten Abstand, plus mindestens ein weiterer Grund. Land und Sprache sind geschätzt (Zeitzone und Browsersprache), es wird keine IP verwendet. Nichts wird gelöscht: Die Aufrufe stehen weiter in der Datenbank, zählen aber nicht in den Besucherzahlen. „Roboter einbeziehen“ zeigt sie wieder.</p></div>';
        return ob_get_clean();
    }

    /** Roboter ohne Namen (ohne Bewegungssignal oder als automatisiert gemeldet) nach Land; Land aus dem Server-Kopf, keine IP gespeichert */
    static function robot_countries($w) {
        if (self::$pure) return '';
        global $wpdb;
        $t = self::table();
        $hw = self::human_where();
        $since = (string)get_option('ms_ipc_since', '');
        if ($since === '') return '';
        $cut = gmdate('Y-m-d H:i:s', time() - self::BEWEIS_SEKUNDEN);
        $rows = $wpdb->get_results($wpdb->prepare("SELECT ipc, COUNT(*) b, SUM(v) a FROM (SELECT site, day, visitor, MAX(ipc) ipc, COUNT(*) v FROM $t WHERE kind='view' AND $w AND NOT (1=1$hw) AND (via='bot' OR ts < %s) AND ts >= %s GROUP BY site, day, visitor) x GROUP BY ipc ORDER BY b DESC LIMIT 300", $cut, $since));
        if (!$rows) return '';
        $tot = 0; $unk = 0; $list = [];
        foreach ($rows as $r) {
            $n = (int)$r->b; $tot += $n;
            if ($r->ipc === '' || $r->ipc === 'XX') { $unk += $n; continue; }
            $list[] = [$r->ipc === 'T1' ? 'Tor-Netzwerk' : self::country_name($r->ipc), $n, (int)$r->a, $r->ipc];
        }
        ob_start();
        echo '<div class="ms-card"><h2>Roboter ohne Namen nach Land</h2>';
        echo '<p><span class="ms-big">' . number_format_i18n($tot) . '</span> Besucher (je Tag gezählt), die sich nicht zu erkennen geben (kein Bewegungssignal oder als automatisiert gemeldet). Gezählt seit ' . esc_html(wp_date('d.m.Y', strtotime($since . ' UTC'))) . '.</p>';
        if ($list) {
            echo '<div style="overflow-x:auto"><table class="ms-tbl"><thead><tr><th>Land</th><th class="num">Besucher</th><th class="num">Aufrufe</th><th class="num">Anteil</th></tr></thead><tbody>';
            foreach ($list as $x) echo '<tr><td>' . esc_html(trim($x[3] . ' ' . $x[0])) . '</td><td class="num"><b>' . number_format_i18n($x[1]) . '</b></td><td class="num">' . number_format_i18n($x[2]) . '</td><td class="num">' . round(100 * $x[1] / max(1, $tot)) . ' %</td></tr>';
            if ($unk) echo '<tr><td>Land nicht ermittelt</td><td class="num"><b>' . number_format_i18n($unk) . '</b></td><td class="num"></td><td class="num">' . round(100 * $unk / max(1, $tot)) . ' %</td></tr>';
            echo '</tbody></table></div>';
        } else echo '<p>Noch kein Land ermittelt. Länder erscheinen für neue Aufrufe nach dem Update.</p>';
        echo '<p class="ms-note">Das Land kommt aus dem Kopf, den Cloudflare mitschickt (CF-IPCountry), sonst aus einer mitgelieferten Länderdatei (DB-IP, CC BY 4.0, <a href="https://db-ip.com" target="_blank" rel="noopener">db-ip.com</a>); es gibt keine Abfrage bei fremden Diensten und die IP-Adresse wird nicht gespeichert. Nur der Ländercode steht bei Aufrufen ohne Maus, Touch oder Taste in der Datenbank; kommt ein Bewegungssignal, wird er gelöscht. Hinter VPN oder Rechenzentren steht das Land des Ausgangspunkts, nicht des Auftraggebers.</p></div>';
        return ob_get_clean();
    }

    static function robot_report($w) {
        global $wpdb;
        $t = self::table();
        $rows = $wpdb->get_results("SELECT ts, label, target, site, path, pn, via FROM $t WHERE kind='robot' AND $w ORDER BY label, site, ts, id LIMIT 20000");
        $typ = []; $bot = []; $total = 0;
        foreach ($rows as $r) {
            $total++; $typ[$r->target] = ($typ[$r->target] ?? 0) + 1;
            $b = &$bot[$r->label];
            if (!isset($b)) $b = ['n' => 0, 'typ' => $r->target, 'pages' => [], 'ua' => $r->pn, 'js' => 0, 'trans' => [], 'gaps' => [], 'days' => [], 'first' => $r->ts, 'last' => $r->ts, 'prev' => null];
            $b['n']++; $b['last'] = $r->ts; $k = $r->site . $r->path;
            $b['pages'][$k] = ($b['pages'][$k] ?? 0) + 1;
            if ($r->via === 'js') $b['js']++;
            $day = substr($r->ts, 0, 10); $b['days'][$day] = ($b['days'][$day] ?? 0) + 1;
            if ($b['prev'] && $b['prev'][0] === $r->site) { // Folgezugriff derselben Roboterart auf derselben Website innerhalb von 10 Minuten = gleicher Lauf
                $gap = strtotime($r->ts . ' UTC') - strtotime($b['prev'][2] . ' UTC');
                if ($gap >= 0 && $gap <= 600) { $tk = $b['prev'][1] . ' → ' . $r->path; if ($b['prev'][1] !== $r->path) $b['trans'][$tk] = ($b['trans'][$tk] ?? 0) + 1; $b['gaps'][] = $gap; }
            }
            $b['prev'] = [$r->site, $r->path, $r->ts];
            unset($b);
        }
        arsort($typ); uasort($bot, fn($a, $b) => $b['n'] <=> $a['n']);
        $bsx = []; // Besuche je Roboter im Zeitraum
        $ids_ = $wpdb->get_col("SELECT DISTINCT bs FROM $t WHERE kind='robot' AND bs>0 AND $w LIMIT 50000");
        if ($ids_) foreach ($wpdb->get_results('SELECT label, nr, hits, t0, t1, mv, sc, cl FROM ' . self::table_bs() . ' WHERE id IN (' . implode(',', array_map('intval', $ids_)) . ')') as $q_) {
            $z_ = $bsx[$q_->label] ?? (object)['n' => 0, 'a' => PHP_INT_MAX, 'z' => 0, 'hs' => 0, 'ds' => 0, 'mv' => 0];
            $z_->n++; $z_->a = min($z_->a, (int)$q_->nr); $z_->z = max($z_->z, (int)$q_->nr); $z_->hs += (int)$q_->hits;
            $z_->ds += max(0, strtotime($q_->t1 . ' UTC') - strtotime($q_->t0 . ' UTC')); $z_->mv += ((int)$q_->mv || (int)$q_->sc || (int)$q_->cl) ? 1 : 0;
            $z_->h = $z_->hs / $z_->n; $z_->d = $z_->ds / $z_->n; $bsx[$q_->label] = $z_;
        }
        ob_start();
        echo '<div class="ms-card"><h2>Roboter auf deinen Seiten</h2><p><span class="ms-big">' . number_format_i18n($total) . '</span> Roboter-Zugriffe im gewählten Zeitraum (nicht in den Besucherzahlen oben enthalten).</p>';
        echo '<p class="ms-note">Erkannt wird nur am Namen, den sich der Roboter selbst gibt (User-Agent). Wer sich als normaler Browser tarnt, fällt hier nicht auf; dafür dient die Roboter-Schätzung in der Übersicht. Gezählt wird, wenn die Seite vom Server neu gebaut wird (nicht bei Seiten aus dem Zwischenspeicher) und wenn der Roboter JavaScript ausführt. Die echte Zahl ist daher eher höher. Gespeichert werden nur Name, Seite, Zeit und gekürzte Kennung, nie IP-Adressen.</p></div>';
        self::bars('Roboter nach Art', array_map(fn($k, $v) => [$k, $v], array_keys($typ), array_values($typ)), '', true);
        echo '<div class="ms-card"><h2>Was bedeuten die Arten?</h2><ul style="margin:0 0 0 18px;list-style:disc">'
            . '<li><b>Suchmaschine</b>: Google, Bing & Co. lesen deine Seiten, damit sie in den Suchergebnissen erscheinen.</li>'
            . '<li><b>KI-Crawler</b>: Dienste wie ChatGPT, Claude, Perplexity lesen Seiten, um Antworten zu geben oder Modelle zu trainieren.</li>'
            . '<li><b>SEO-Tool</b>: Auswertungsdienste (Ahrefs, Semrush …), die Links und Rankings für ihre Kunden sammeln.</li>'
            . '<li><b>Social-Vorschau</b>: Wenn jemand deinen Link teilt, holt Facebook, Pinterest, WhatsApp usw. Titel und Bild für die Vorschau.</li>'
            . '<li><b>Überwachung</b>: Dienste, die regelmäßig nachsehen, ob eine Seite erreichbar und schnell ist (z. B. UptimeRobot, Pingdom). Meist vom Seitenbetreiber oder Hoster beauftragt.</li>'
            . '<li><b>Skript</b>: Selbstgeschriebene Programme oder Headless-Browser, kein Mensch am Bildschirm.</li>'
            . '<li><b>Nicht eingeordnet</b>: Nennt sich selbst Roboter (z. B. „Nocturnebot“), gehört aber zu keinem Dienst, den das Plugin kennt. Das Plugin hat eine eingebaute Liste bekannter Roboter (Google, Bing, KI-Crawler, SEO-Werkzeuge …); alle anderen landen hier mit dem Namen, den sie sich selbst geben. Steht in der Kennung eine Info-Adresse, zeigt das Plugin sie in den Details.</li></ul></div>';
        echo self::bot_sessions_card($w);
        echo '<div class="ms-card"><h2>Welche Roboter und was sie tun <small>(Zeile anklicken für Details)</small></h2>';
        $i = 0;
        foreach (array_slice($bot, 0, 40, true) as $nm => $x) {
            arsort($x['pages']); arsort($x['trans']); ksort($x['days']);
            $info = self::bot_info($x['ua']);
            $med = null; if ($x['gaps']) { sort($x['gaps']); $med = $x['gaps'][(int)floor(count($x['gaps']) / 2)]; }
            echo '<details class="ms-bot"' . ($i++ === 0 ? ' open' : '') . '><summary><b>' . esc_html($nm) . '</b> &nbsp;<span class="ms-pill">' . esc_html($x['typ']) . '</span> &nbsp;' . (int)$x['n'] . ' Zugriffe, ' . count($x['pages']) . ' Seiten</summary><div style="padding:6px 0 14px 14px">';
            if (!empty($bsx[$nm])) { $q_ = $bsx[$nm]; echo '<p><b>' . (int)$q_->n . ((int)$q_->n === 1 ? ' Besuch' : ' Besuche') . '</b> im Zeitraum (Nr. ' . (int)$q_->a . ' bis ' . (int)$q_->z . '), im Schnitt ' . number_format_i18n((float)$q_->h, 1) . ' Abrufe und ' . self::dauer((int)$q_->d) . ' je Besuch' . ((int)$q_->mv ? ', <b style="color:#b32d2e">' . (int)$q_->mv . ' Besuche mit Bewegung, Scrollen oder Klicks</b>' : '') . '.</p>'; }
            echo '<p class="ms-note">' . esc_html($info[2] ?? '') . ' &nbsp;·&nbsp; Kennung: <code>' . esc_html(mb_substr($x['ua'], 0, 100)) . '</code></p>';
            echo '<p>Zuerst gesehen ' . esc_html(wp_date('d.m.y H:i', strtotime($x['first'] . ' UTC'))) . ', zuletzt ' . esc_html(wp_date('d.m.y H:i', strtotime($x['last'] . ' UTC'))) . '. '
                . ($med !== null ? 'Läufe mit mehreren Seiten: typischer Abstand zwischen zwei Abrufen ' . ($med < 60 ? (int)$med . ' Sekunden' : round($med / 60, 1) . ' Minuten') . '. ' : 'Meist ein einzelner Abruf pro Lauf, keine Seite-zu-Seite-Wege erkennbar. ')
                . ($x['js'] ? (int)$x['js'] . ' Zugriffe führten JavaScript aus (kann Seiten wie ein Browser darstellen).' : 'Führt kein JavaScript aus: sieht nur den Text im Quellcode deiner Seite.') . '</p>';
            echo '<div class="ms-grid2"><div><b>Ruft am häufigsten auf</b><table class="ms-tbl"><tbody>';
            foreach (array_slice($x['pages'], 0, 12, true) as $pg => $c) echo '<tr><td class="ms-pgc">' . self::pg_cell($pg) . '</td><td class="num">' . (int)$c . '</td></tr>';
            echo '</tbody></table></div><div><b>Wege von Seite zu Seite</b>';
            if ($x['trans']) { echo '<table class="ms-tbl"><tbody>'; foreach (array_slice($x['trans'], 0, 12, true) as $tr => $c) echo '<tr><td title="' . esc_attr($tr) . '">' . esc_html(self::pg_label($tr)) . '</td><td class="num">' . (int)$c . '</td></tr>'; echo '</tbody></table>'; }
            else echo '<p class="ms-note">Keine aufeinanderfolgenden Abrufe innerhalb von 10 Minuten gesehen.</p>';
            echo '</div></div>';
            if (count($x['days']) > 1) { $dd = []; foreach ($x['days'] as $d => $c) $dd[] = esc_html(wp_date('d.m.', strtotime($d))) . ': ' . (int)$c; echo '<p class="ms-note">Zugriffe pro Tag: ' . implode(' · ', array_slice($dd, -14)) . '</p>'; }
            echo '</div></details>';
        }
        if (!$bot) echo '<p>Noch keine Roboter-Zugriffe erfasst.</p>';
        echo '<p class="ms-note">Zeiten auf der Seite und Scrolltiefe lassen sich bei Robotern nicht messen: Sie bleiben nicht „auf" der Seite, sondern holen sie nur ab. Gemessen wird der Abstand zwischen zwei Abrufen. Wege entstehen aus der Reihenfolge der Abrufe derselben Roboterart auf derselben Website (innerhalb von 10 Minuten); bei mehreren gleichzeitigen Robotern derselben Art können Wege vermischt sein.</p></div>';
        echo '<style>.ms-bot{border-top:1px solid #dcdcde;padding:8px 0}.ms-bot summary{cursor:pointer;line-height:1.5;overflow-wrap:anywhere}.ms-bot code{white-space:normal;overflow-wrap:anywhere;word-break:break-all}.ms-bot .ms-tbl{min-width:0;table-layout:auto}.ms-bot .ms-tbl td{overflow-wrap:anywhere;word-break:break-word;white-space:normal}.ms-bot>div{padding-left:0!important;min-width:0}.ms-bot .ms-grid2{grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr))}.ms-bot .ms-grid2>div{min-width:0}.ms-bot .ms-note{overflow-wrap:anywhere}@media(max-width:700px){.ms-bot .ms-tbl{font-size:12px}}</style>';
        return ob_get_clean();
    }

    /** Zusatzbedingung „nur Menschen“: Bewegungssignal vorhanden (hum=1) und nicht als automatisiert gemeldet. Zeilen aus der Zeit vor dem Signal (je Seite) zählen mit, weil dort nichts unterschieden werden kann. */
    static function human_where() {
        if (self::$pure) return " AND via<>'bot'"; // Pure: das Bewegungssignal lässt sich keinem Aufruf zuordnen, nur die im Browser erkannte Automatik fällt heraus
        static $c = null;
        if ($c !== null) return $c;
        global $wpdb; $t = self::table();
        $since = $wpdb->get_results("SELECT site, MIN(ts) m FROM $t WHERE kind='human' GROUP BY site");
        if (!$since) return $c = " AND via<>'bot'";
        $or = ['hum=1']; $in = [];
        foreach ($since as $r) { $in[] = $wpdb->prepare('%s', $r->site); $or[] = $wpdb->prepare('(site=%s AND ts < %s)', $r->site, $r->m); }
        $or[] = 'site NOT IN (' . implode(',', $in) . ')';
        return $c = " AND via<>'bot' AND (" . implode(' OR ', $or) . ')';
    }

    // Reiter „Suche & 404“: was Besucher auf der Seite suchen und welche Adressen ins Leere führen
    static function search_report($w_all, $multi, $visitors) {
        global $wpdb; $t = self::table();
        $wn = $w_all . " AND via<>'bot'";
        $pure = self::$pure; // Pure: $visitors enthält die Seitenaufrufe, die Spalte „Besucher“ entfällt
        $rows = $wpdb->get_results("SELECT site, label, COUNT(*) n, " . ($pure ? '0' : 'COUNT(DISTINCT visitor)') . " vis, MAX(ts) lt, SUM(item='0') zero, SUM(item<>'') known FROM $t WHERE kind='srch' AND $wn GROUP BY site, label ORDER BY n DESC LIMIT 300");
        $tot = $zero = $known = 0; foreach ($rows as $r) { $tot += (int)$r->n; $zero += (int)$r->zero; $known += (int)$r->known; }
        ob_start();
        echo '<div class="ms-kpis">';
        foreach ([[number_format_i18n($tot), 'Suchanfragen'], [number_format_i18n(count($rows)), 'verschiedene Begriffe'], [$known ? round(100 * $zero / $known) . ' %' : '–', 'Suchen ohne Treffer'], [$visitors ? number_format_i18n(round(100 * $tot / $visitors, 1), 1) : '–', $pure ? 'Suchen je 100 Aufrufe' : 'Suchen je 100 Besucher']] as $k) echo '<div class="ms-kpi"><b>' . esc_html($k[0]) . '</b><span>' . esc_html($k[1]) . '</span></div>';
        echo '</div>';
        echo '<div class="ms-card"><h2>Was Besucher auf der Seite suchen</h2><table class="ms-tbl"><thead><tr><th>Suchbegriff</th>' . ($multi ? '<th>Website</th>' : '') . '<th class="num">Suchen</th>' . ($pure ? '' : '<th class="num">Besucher</th>') . '<th class="num">ohne Treffer</th><th>zuletzt</th></tr></thead><tbody>';
        foreach (array_slice($rows, 0, 100) as $r) echo '<tr><td><b>' . esc_html($r->label) . '</b></td>' . ($multi ? '<td>' . esc_html($r->site) . '</td>' : '') . '<td class="num">' . (int)$r->n . '</td>' . ($pure ? '' : '<td class="num">' . (int)$r->vis . '</td>') . '<td class="num">' . ((int)$r->known ? (int)$r->zero . ' von ' . (int)$r->known : '–') . '</td><td>' . esc_html(wp_date('d.m.y H:i', strtotime($r->lt . ' UTC'))) . '</td></tr>';
        if (!$rows) echo '<tr><td colspan="' . (($multi ? 6 : 5) - ($pure ? 1 : 0)) . '">Noch keine Suchen erfasst. Erfasst wird, was Besucher in das Suchfeld der Seite eingeben (nicht Google). Begriffe mit @, Links oder langen Zahlen werden nie gespeichert.</td></tr>';
        echo '</tbody></table></div>';
        $none = array_filter($rows, fn($r) => (int)$r->zero > 0);
        if ($none) {
            echo '<div class="ms-card"><h2>Gesucht, aber nichts gefunden <small>(Ideen für neue Artikel)</small></h2><table class="ms-tbl"><thead><tr><th>Suchbegriff</th>' . ($multi ? '<th>Website</th>' : '') . '<th class="num">ohne Treffer</th></tr></thead><tbody>';
            usort($none, fn($a, $b) => (int)$b->zero <=> (int)$a->zero);
            foreach (array_slice($none, 0, 30) as $r) echo '<tr><td><b>' . esc_html($r->label) . '</b></td>' . ($multi ? '<td>' . esc_html($r->site) . '</td>' : '') . '<td class="num">' . (int)$r->zero . '</td></tr>';
            echo '</tbody></table></div>';
        }
        // 404
        $e = $wpdb->get_results("SELECT site, path, label, COUNT(*) n, MAX(ts) lt FROM $t WHERE kind='e404' AND $wn GROUP BY site, path, label ORDER BY n DESC LIMIT 1000");
        $pg = [];
        foreach ($e as $r) { $k = $r->site . $r->path; $pg[$k] ??= ['n' => 0, 'from' => [], 'lt' => '']; $pg[$k]['n'] += (int)$r->n; $pg[$k]['from'][$r->label !== '' ? $r->label : 'direkt / unbekannt'] = (int)$r->n; if ($r->lt > $pg[$k]['lt']) $pg[$k]['lt'] = $r->lt; }
        uasort($pg, fn($a, $b) => $b['n'] <=> $a['n']);
        echo '<div class="ms-card"><h2>404: Seiten, die es nicht gibt <small>(' . array_sum(array_column($pg, 'n')) . ' Aufrufe)</small></h2><table class="ms-tbl"><thead><tr><th>Adresse</th><th class="num">Aufrufe</th><th>meist verlinkt von</th><th>zuletzt</th></tr></thead><tbody>';
        foreach (array_slice($pg, 0, 50, true) as $k => $x) { arsort($x['from']); echo '<tr><td>' . esc_html($k) . '</td><td class="num"><b>' . (int)$x['n'] . '</b></td><td>' . esc_html(array_key_first($x['from'])) . '</td><td>' . esc_html(wp_date('d.m.y H:i', strtotime($x['lt'] . ' UTC'))) . '</td></tr>'; }
        if (!$pg) echo '<tr><td colspan="4">Keine 404-Aufrufe erfasst.</td></tr>';
        echo '</tbody></table><p class="ms-note">Erfasst werden Besucher mit JavaScript; Roboter sind herausgenommen. Steht bei „verlinkt von“ eine fremde Adresse, lohnt sich meist eine Weiterleitung auf die richtige Seite.</p></div>';
        return ob_get_clean();
    }

    static function ref_kind($h) {
        if ($h === '') return 'Direkt / unbekannt';
        if (isset(self::allowed_sites()[preg_replace('/^www\./', '', $h)])) return 'Eigene Seiten (intern)';
        if (preg_match('/chatgpt|openai\.com|perplexity|gemini\.google|bard\.google|(^|\.)claude\.ai$|copilot\.microsoft|copilot\.cloud|(^|\.)you\.com$|(^|\.)poe\.com$|mistral\.ai|deepseek|(^|\.)grok\.com$|(^|\.)x\.ai$|(^|\.)meta\.ai$|kagi\.com|phind\.com/', $h)) return 'KI-Assistenten';
        if (preg_match('/google\.|bing\.|duckduckgo|ecosia|yahoo\.|startpage|qwant|brave\.com|yandex|baidu/', $h)) return 'Suchmaschinen';
        if (preg_match('/facebook|instagram|pinterest|(^|\.)t\.co$|twitter|(^|\.)x\.com$|youtube|reddit|tiktok|whatsapp|linkedin|lnkd|mastodon|telegram/', $h)) return 'Soziale Netze';
        return 'Andere Seiten';
    }

    static function ref_name($h) {
        static $m = ['google' => 'Google', 'bing' => 'Bing', 'duckduckgo' => 'DuckDuckGo', 'ecosia' => 'Ecosia', 'yahoo' => 'Yahoo', 'startpage' => 'Startpage', 'qwant' => 'Qwant', 'brave' => 'Brave Search', 'yandex' => 'Yandex', 'baidu' => 'Baidu', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'pinterest' => 'Pinterest', 'youtube' => 'YouTube', 'reddit' => 'Reddit', 'tiktok' => 'TikTok', 'whatsapp' => 'WhatsApp', 'linkedin' => 'LinkedIn', 'lnkd' => 'LinkedIn', 'telegram' => 'Telegram', 'chatgpt' => 'ChatGPT', 'openai' => 'ChatGPT', 'perplexity' => 'Perplexity', 'gemini' => 'Gemini', 'claude.ai' => 'Claude', 'copilot' => 'Copilot', 'mistral' => 'Mistral', 'deepseek' => 'DeepSeek', 'kagi' => 'Kagi', 'phind' => 'Phind', 'mastodon' => 'Mastodon', 't.co' => 'X / Twitter', 'twitter' => 'X / Twitter', 'x.com' => 'X / Twitter'];
        if ($h === '') return 'Direkt / unbekannt';
        foreach ($m as $k => $n) if (strpos($h, $k) !== false) return $n;
        return $h;
    }

    // Reiter „Besucher“: Herkunft genau, Browser, System, Bildschirm, Sprache, Zeit, Ladezeit
    // ---------- Qualität: Core Web Vitals, Gewicht, Fehler (alles im Browser des Besuchers gemessen, ohne Cookie) ----------
    static function p75($a) { if (!$a) return null; sort($a); return $a[(int)floor(0.75 * (count($a) - 1))]; }

    static function qual_cell($v, $good, $bad, $fmt) {
        if ($v === null) return '<span class="ms-note">–</span>';
        $c = $v <= $good ? '#00a32a' : ($v <= $bad ? '#d98200' : '#d63638');
        return '<b style="color:' . $c . '">' . esc_html($fmt($v)) . '</b>';
    }

    static function quality_report($w, $multi) {
        global $wpdb;
        $t = self::table();
        $rows = $wpdb->get_results("SELECT day, device, site, path, lc, cl, ip, tt, fc, kb, rq, cn, je, rf FROM $t WHERE kind='time' AND tt > 0 AND $w LIMIT 60000");
        $s_ = fn($v) => number_format_i18n($v / 1000, 1) . ' s'; $ms = fn($v) => number_format_i18n($v) . ' ms';
        $cls_f = fn($v) => number_format_i18n($v / 1000, 2); $kb_f = fn($v) => $v >= 1000 ? number_format_i18n($v / 1024, 1) . ' MB' : number_format_i18n($v) . ' KB';
        ob_start();
        echo '<div class="ms-card"><h2>Qualität der Seiten <small>(im Browser der Besucher gemessen)</small></h2>';
        if (!$rows) { echo '<p class="ms-note">Noch keine Messwerte. Sie kommen mit Besuchern, die mindestens eine Sekunde auf der Seite bleiben (ab Version 0.45).</p></div>'; return ob_get_clean(); }
        $m = ['lc' => [], 'cl' => [], 'ip' => [], 'tt' => [], 'fc' => [], 'kb' => [], 'rq' => []]; $pages = []; $slow = 0; $je = $rf = 0;
        $dm = ['lc' => [], 'cl' => [], 'ip' => [], 'tt' => []]; $dv = [];
        foreach ($rows as $r) {
            $k = $r->site . $r->path; $pages[$k] ??= ['lc' => [], 'cl' => [], 'ip' => [], 'tt' => [], 'kb' => []];
            if ($r->lc > 0) { $m['lc'][] = (int)$r->lc; $pages[$k]['lc'][] = (int)$r->lc; }
            $m['cl'][] = (int)$r->cl; $pages[$k]['cl'][] = (int)$r->cl;
            if ($r->ip > 0) { $m['ip'][] = (int)$r->ip; $pages[$k]['ip'][] = (int)$r->ip; }
            $m['tt'][] = (int)$r->tt; $pages[$k]['tt'][] = (int)$r->tt;
            if ($r->fc > 0) $m['fc'][] = (int)$r->fc;
            if ($r->kb > 0) { $m['kb'][] = (int)$r->kb; $pages[$k]['kb'][] = (int)$r->kb; $m['rq'][] = (int)$r->rq; }
            $dk_ = $r->device ?: '?';
            if ($r->lc > 0) { $dm['lc'][$r->day][] = (int)$r->lc; $dv[$dk_]['lc'][] = (int)$r->lc; }
            $dm['cl'][$r->day][] = (int)$r->cl; $dv[$dk_]['cl'][] = (int)$r->cl;
            if ($r->ip > 0) { $dm['ip'][$r->day][] = (int)$r->ip; $dv[$dk_]['ip'][] = (int)$r->ip; }
            $dm['tt'][$r->day][] = (int)$r->tt; $dv[$dk_]['tt'][] = (int)$r->tt;
            if ($r->cn > 0 && $r->cn < 3) $slow++;
            $je += (int)$r->je; $rf += (int)$r->rf;
        }
        $n = count($rows);
        echo '<div class="ms-kpis">';
        foreach ([
            ['Größtes Element sichtbar (LCP)', self::qual_cell(self::p75($m['lc']), 2500, 4000, $s_), 'gut bis 2,5 s'],
            ['Springende Seite (CLS)', self::qual_cell(self::p75($m['cl']), 100, 250, $cls_f), 'gut bis 0,10'],
            ['Reaktion auf Klick/Tippen (INP)', self::qual_cell(self::p75($m['ip']), 200, 500, $ms), 'gut bis 200 ms'],
            ['Serverantwort (TTFB)', self::qual_cell(self::p75($m['tt']), 800, 1800, $ms), 'gut bis 0,8 s'],
            ['Erstes Zeichen sichtbar (FCP)', self::qual_cell(self::p75($m['fc']), 1800, 3000, $s_), 'gut bis 1,8 s'],
            ['Seitengewicht (übertragen)', self::qual_cell(self::p75($m['kb']), 1500, 4000, $kb_f), 'Ø ' . ($m['rq'] ? number_format_i18n(array_sum($m['rq']) / count($m['rq']), 0) : '–') . ' Anfragen'],
            ['Fehler (JavaScript / Ressourcen)', '<b>' . number_format_i18n($je) . ' / ' . number_format_i18n($rf) . '</b>', 'in ' . number_format_i18n($n) . ' Messungen'],
            ['Langsame Verbindung (2G/3G)', '<b>' . round(100 * $slow / $n) . ' %</b>', 'nur Chrome/Android meldet das'],
        ] as $k) echo '<div class="ms-kpi"><b>' . $k[1] . '</b><span>' . esc_html($k[0]) . '<br>' . esc_html($k[2]) . '</span></div>';
        echo '</div><p class="ms-note">Alle Werte: 75. Prozentwert, also der Wert, den 3 von 4 Besuchern mindestens so gut hatten (so bewertet Google). Grün = gut, orange = verbesserungswürdig, rot = schlecht. Gemessen werden Besucher, die mindestens eine Sekunde bleiben. Nicht jeder Browser liefert alles (INP: Chrome, Edge; LCP/CLS: nicht Safari/Firefox). Es wird nichts im Browser gespeichert und kein Cookie gesetzt, nur Zahlen ohne Personenbezug.</p></div>';
        echo '<div class="ms-card"><h2>Wie viele Besucher erleben die Seite gut? <small>(Anteil je Messwert)</small></h2>'
            . self::ampel('Hauptinhalt sichtbar (LCP)', $m['lc'], 2500, 4000) . self::ampel('Springende Seite (CLS)', $m['cl'], 100, 250) . self::ampel('Reaktion auf Klick (INP)', $m['ip'], 200, 500) . self::ampel('Serverantwort (TTFB)', $m['tt'], 800, 1800) . self::ampel('Erstes Zeichen (FCP)', $m['fc'], 1800, 3000)
            . '<p class="ms-note">Grün = gut, orange = verbesserungswürdig, rot = schlecht, nach Googles Grenzwerten.</p></div>';
        $dn_ = ['mobil' => 'Handy', 'tablet' => 'Tablet', 'desktop' => 'Computer', '?' => 'unbekannt'];
        if (count($dv) > 1 || !isset($dv['?'])) {
            echo '<div class="ms-card"><h2>Handy gegen Computer</h2><table class="ms-tbl"><thead><tr><th>Gerät</th><th class="num">Messungen</th><th class="num">LCP</th><th class="num">CLS</th><th class="num">INP</th><th class="num">TTFB</th></tr></thead><tbody>';
            foreach ($dn_ as $dk => $dl) { if (!isset($dv[$dk])) continue; $x = $dv[$dk]; echo '<tr><td>' . esc_html($dl) . '</td><td class="num">' . count($x['tt']) . '</td><td class="num">' . self::qual_cell(self::p75($x['lc'] ?? []), 2500, 4000, $s_) . '</td><td class="num">' . self::qual_cell(self::p75($x['cl']), 100, 250, $cls_f) . '</td><td class="num">' . self::qual_cell(self::p75($x['ip'] ?? []), 200, 500, $ms) . '</td><td class="num">' . self::qual_cell(self::p75($x['tt']), 800, 1800, $ms) . '</td></tr>'; }
            echo '</tbody></table></div>';
        }
        echo '<div class="ms-grid">';
        self::trend('Verlauf: Hauptinhalt sichtbar (LCP)', $dm['lc'], 2500, 4000, $s_);
        self::trend('Verlauf: Reaktion auf Klick (INP)', $dm['ip'], 200, 500, $ms);
        self::trend('Verlauf: Serverantwort (TTFB)', $dm['tt'], 800, 1800, $ms);
        self::trend('Verlauf: springende Seite (CLS)', $dm['cl'], 100, 250, $cls_f);
        echo '</div>';
        $list = [];
        foreach ($pages as $k => $x) { if (count($x['tt']) < 3) continue; $list[$k] = $x + ['n' => count($x['tt']), 'lcp' => self::p75($x['lc'])]; }
        uasort($list, fn($a, $b) => ($b['lcp'] ?? 0) <=> ($a['lcp'] ?? 0));
        echo '<div class="ms-card"><h2>Seiten nach Ladegeschwindigkeit <small>(mindestens 3 Messungen, schlechteste zuerst)</small></h2><div class="ms-scroll"><table class="ms-tbl"><thead><tr><th>Seite</th><th class="num">Messungen</th><th class="num">LCP</th><th class="num">CLS</th><th class="num">INP</th><th class="num">TTFB</th><th class="num">Gewicht</th></tr></thead><tbody>';
        foreach (array_slice($list, 0, 30, true) as $k => $x) echo '<tr><td>' . esc_html($k) . '</td><td class="num">' . (int)$x['n'] . '</td><td class="num">' . self::qual_cell($x['lcp'], 2500, 4000, $s_) . '</td><td class="num">' . self::qual_cell(self::p75($x['cl']), 100, 250, $cls_f) . '</td><td class="num">' . self::qual_cell(self::p75($x['ip']), 200, 500, $ms) . '</td><td class="num">' . self::qual_cell(self::p75($x['tt']), 800, 1800, $ms) . '</td><td class="num">' . self::qual_cell(self::p75($x['kb']), 1500, 4000, $kb_f) . '</td></tr>';
        if (!$list) echo '<tr><td colspan="7">Noch zu wenige Messungen je Seite.</td></tr>';
        echo '</tbody></table></div></div>';
        $er = $wpdb->get_results("SELECT via, hr, COUNT(*) n, COUNT(DISTINCT CONCAT(site, path)) p FROM $t WHERE kind='error' AND $w GROUP BY via, hr ORDER BY n DESC LIMIT 25");
        echo '<div class="ms-card"><h2>Fehler auf den Seiten <small>(JavaScript und nicht ladende Dateien)</small></h2><table class="ms-tbl"><thead><tr><th>Art</th><th>Was</th><th class="num">Mal</th><th class="num">Seiten</th></tr></thead><tbody>';
        foreach ($er as $e) echo '<tr><td>' . ($e->via === 'res' ? (preg_match('~\s\d{3}$~', (string)$e->hr) ? 'Datei lädt nicht' : 'Laden abgebrochen (ungeprüft, vor 0.66.2)') : 'JavaScript-Fehler') . '</td><td><code>' . esc_html($e->hr) . '</code></td><td class="num"><b>' . (int)$e->n . '</b></td><td class="num">' . (int)$e->p . '</td></tr>';
        if (!$er) echo '<tr><td colspan="4">Keine Fehler gemeldet.</td></tr>';
        echo '</tbody></table><p class="ms-note">Je Besuch werden höchstens 3 Fehler gemeldet, nur die Art, die Datei (ohne Adressanhang) und die Zeile, nie Fehlertexte oder Eingaben. Ab 0.66.2 wird eine Datei erst nachgeprüft und nur gemeldet, wenn sie wirklich fehlt (Zahl am Ende = Fehlercode, z. B. 404). Abgebrochenes Laden und fremde Dienste zählen nicht mehr.</p></div>';
        return ob_get_clean();
    }

    /** Reiter „Speed“: je Seite/Artikel gemessene Werte mit Hinweisen, dazu Zustand der Seite (PHP, Cache, Cloudflare) */
    static function speed_report($w, $wsite = '') {
        global $wpdb;
        $t = self::table();
        $trend = $wsite !== '' ? self::speed_trend($wsite) : '';
        $rows = $wpdb->get_results("SELECT site, path, device, lc, tt, fc, kb, rq FROM $t WHERE kind='time' AND tt > 0 AND $w LIMIT 60000");
        $s_ = fn($v) => number_format_i18n($v / 1000, 1) . ' s'; $ms = fn($v) => number_format_i18n($v) . ' ms';
        $kb_f = fn($v) => $v >= 1000 ? number_format_i18n($v / 1024, 1) . ' MB' : number_format_i18n($v) . ' KB';
        ob_start();
        echo $trend;
        echo '<div class="ms-card"><h2>Speed <small>(wie schnell laden die Seiten bei echten Besuchern)</small></h2>';
        if (!$rows) { echo '<p class="ms-note">Noch keine Messwerte.</p></div>' . $trend . (self::$remote === null ? self::system_panel() : '<!--MS_SYS-->'); return ob_get_clean(); }
        $pg = array(); $all = array('lc' => array(), 'tt' => array(), 'kb' => array(), 'rq' => array());
        foreach ($rows as $r) {
            $k = $r->site . $r->path; $pg[$k] ??= array('lc' => array(), 'tt' => array(), 'kb' => array(), 'rq' => array(), 'm' => 0, 'n' => 0);
            $pg[$k]['n']++; if ($r->device === 'mobil') $pg[$k]['m']++;
            $pg[$k]['tt'][] = (int) $r->tt; $all['tt'][] = (int) $r->tt;
            if ($r->lc > 0) { $pg[$k]['lc'][] = (int) $r->lc; $all['lc'][] = (int) $r->lc; }
            if ($r->kb > 0) { $pg[$k]['kb'][] = (int) $r->kb; $pg[$k]['rq'][] = (int) $r->rq; $all['kb'][] = (int) $r->kb; $all['rq'][] = (int) $r->rq; }
        }
        echo '<div class="ms-kpis">';
        foreach (array(
            array('Hauptinhalt sichtbar (LCP)', self::qual_cell(self::p75($all['lc']), 2500, 4000, $s_), 'gut bis 2,5 s'),
            array('Serverantwort (TTFB)', self::qual_cell(self::p75($all['tt']), 800, 1800, $ms), 'gut bis 0,8 s'),
            array('Seitengewicht', self::qual_cell(self::p75($all['kb']), 1500, 4000, $kb_f), 'übertragen'),
            array('Anfragen je Seite', '<b>' . ($all['rq'] ? number_format_i18n(self::p75($all['rq'])) : '–') . '</b>', 'Dateien, die geladen werden'),
        ) as $k) echo '<div class="ms-kpi"><b>' . $k[1] . '</b><span>' . esc_html($k[0]) . '<br>' . esc_html($k[2]) . '</span></div>';
        echo '</div></div>';
        $list = array();
        foreach ($pg as $k => $x) { if ($x['n'] < 3) continue; $list[$k] = $x + array('lcp' => self::p75($x['lc']), 'ttp' => self::p75($x['tt']), 'kbp' => self::p75($x['kb']), 'rqp' => self::p75($x['rq'])); }
        uasort($list, fn($a, $b) => ($b['lcp'] ?? 0) <=> ($a['lcp'] ?? 0));
        echo '<div class="ms-card"><h2>Je Seite und Artikel <small>(mindestens 3 Messungen, langsamste zuerst)</small></h2><div class="ms-scroll"><table class="ms-tbl ms-fit"><thead><tr><th>Seite und was hilft</th><th class="num">LCP</th><th class="num">TTFB</th><th class="num">Gewicht</th><th class="num">Anfr.</th></tr></thead><tbody>';
        foreach (array_slice($list, 0, 100, true) as $k => $x) {
            $tip = array();
            if ($x['ttp'] !== null && $x['ttp'] > 800) $tip[] = 'Server antwortet langsam: Seiten-Cache prüfen';
            if ($x['kbp'] !== null && $x['kbp'] > 2500) $tip[] = 'Seite ist schwer: Bilder verkleinern (WebP)';
            if ($x['rqp'] !== null && $x['rqp'] > 90) $tip[] = 'Viele Dateien: Skripte, Schriften und Plugins prüfen';
            if ($x['lcp'] !== null && $x['lcp'] > 2500 && !$tip) $tip[] = 'Hauptbild früh laden, nicht verzögern (kein Lazy Load beim ersten Bild)';
            echo '<tr><td>' . esc_html($k) . '<br><span class="ms-note">' . (int) $x['n'] . ' Messungen · ' . esc_html(implode('; ', $tip) ?: 'gut') . '</span></td><td class="num">' . self::qual_cell($x['lcp'], 2500, 4000, $s_) . '</td><td class="num">' . self::qual_cell($x['ttp'], 800, 1800, $ms) . '</td><td class="num">' . self::qual_cell($x['kbp'], 1500, 4000, $kb_f) . '</td><td class="num">' . ($x['rqp'] !== null ? (int) $x['rqp'] : '–') . '</td></tr>';
        }
        if (!$list) echo '<tr><td colspan="5">Noch zu wenige Messungen je Seite.</td></tr>';
        echo '</tbody></table></div><p class="ms-note">Alle Werte: 75. Prozentwert (so bewertet Google). Die Hinweise sind Faustregeln, keine Garantie.</p></div>';
        echo self::$remote === null ? self::system_panel() : '<!--MS_SYS-->';
        return ob_get_clean();
    }

    /** Speed: Entwicklung über die Zeit (Tag, Woche, Monat, Jahr), Kennzahl, Wert und Skala wählbar */
    static function speed_trend($wsite) {
        global $wpdb;
        $t = self::table();
        $mets = ['lc' => ['Hauptinhalt sichtbar (LCP)', 1000, 's', 2500, 4000], 'tt' => ['Serverantwort (TTFB)', 1, 'ms', 800, 1800], 'ld' => ['Fertig geladen', 1000, 's', 3000, 6000], 'kb' => ['Seitengewicht', 1, 'KB', 1500, 4000]];
        $gk = in_array($_GET['sg'] ?? '', ['t', 'w', 'm', 'j'], true) ? $_GET['sg'] : 't';
        $mk = isset($mets[$_GET['sk'] ?? '']) ? $_GET['sk'] : 'lc';
        $wk = ($_GET['sw'] ?? '') === 'p75' ? 'p75' : 'avg';
        $ty = ($_GET['sd'] ?? '') === 'line' ? 'line' : 'bar';
        $zero = ($_GET['sy'] ?? '') === '1' ? 0 : 1;
        $zdef = ['t' => '30', 'w' => '182', 'm' => '365', 'j' => 'all'];
        $zk = in_array($_GET['sz'] ?? '', ['30', '90', '182', '365', 'all'], true) ? $_GET['sz'] : $zdef[$gk];
        $zs = ['30' => '30 Tage', '90' => '90 Tage', '182' => '6 Monate', '365' => '1 Jahr', 'all' => 'Alles'];
        $m = $mets[$mk];
        $base = self::$remote !== null ? self::REMOTE_BASE : admin_url('admin.php?page=mini-statistik');
        $keep = array_intersect_key($_GET, array_flip(['tage', 'von', 'bis', 'seite', 'bots', 'vgl', 'f_src', 'f_dev', 'f_br', 'f_os', 'f_lg', 'f_cc', 'sg', 'sk', 'sw', 'sd', 'sy', 'sz']));
        $lnk = function ($key, $opts, $cur) use ($keep, $base) { $o = []; foreach ($opts as $v => $n) $o[] = (string)$v === (string)$cur ? '<b>' . esc_html($n) . '</b>' : '<a href="' . esc_url(add_query_arg([$key => $v] + $keep, $base)) . '">' . esc_html($n) . '</a>'; return implode(' · ', $o); };
        $first = (string)$wpdb->get_var("SELECT MIN(day) FROM $t WHERE kind='time' AND tt > 0 AND $wsite");
        $today = gmdate('Y-m-d');
        ob_start();
        echo '<div class="ms-card"><h2>Entwicklung <small>(' . esc_html($m[0]) . ', ' . ($wk === 'p75' ? 'typischer Wert (75 %)' : 'Durchschnitt') . ')</small></h2>';
        echo '<p class="ms-note">Kennzahl: ' . $lnk('sk', ['lc' => 'LCP', 'tt' => 'TTFB', 'ld' => 'Fertig geladen', 'kb' => 'Gewicht'], $mk) . ' &nbsp;|&nbsp; Raster: ' . $lnk('sg', ['t' => 'Tag', 'w' => 'Woche', 'm' => 'Monat', 'j' => 'Jahr'], $gk) . ' &nbsp;|&nbsp; Zeitraum: ' . $lnk('sz', $zs, $zk) . '<br>Wert: ' . $lnk('sw', ['avg' => 'Durchschnitt', 'p75' => '75-%-Wert'], $wk) . ' &nbsp;|&nbsp; Diagramm: ' . $lnk('sd', ['bar' => 'Balken', 'line' => 'Linie'], $ty) . ' &nbsp;|&nbsp; Skala: ' . $lnk('sy', ['0' => 'angepasst', '1' => 'ab 0'], $zero ? '1' : '0') . '</p>';
        if ($first === '') { echo '<p class="ms-note">Noch keine Messwerte.</p></div>'; return ob_get_clean(); }
        $start = $zk === 'all' ? $first : max($first, gmdate('Y-m-d', strtotime($today . ' UTC') - ((int)$zk - 1) * 86400));
        $col = ['lc' => 'lc', 'tt' => 'tt', 'ld' => 'ld', 'kb' => 'kb'][$mk];
        $rows = $wpdb->get_results($wpdb->prepare("SELECT day, $col v FROM $t WHERE kind='time' AND tt > 0 AND $col > 0 AND $wsite AND day >= %s AND day <= %s LIMIT 200000", $start, $today));
        $key = function ($d) use ($gk) {
            if ($gk === 't') return $d;
            if ($gk === 'w') { $ts = strtotime($d . ' 12:00:00 UTC'); return gmdate('Y-m-d', $ts - ((int)gmdate('N', $ts) - 1) * 86400); }
            return $gk === 'm' ? substr($d, 0, 7) : substr($d, 0, 4);
        };
        $b = []; $all = [];
        foreach ($rows as $r) { $b[$key($r->day)][] = (int)$r->v; $all[] = (int)$r->v; }
        // lückenlose Reihe vom Start bis heute
        $ser = []; $d = $start; $guard = 0;
        while ($d <= $today && $guard++ < 4000) {
            $k = $key($d); if (!isset($ser[$k])) $ser[$k] = $b[$k] ?? [];
            $d = gmdate('Y-m-d', strtotime($d . ' 12:00:00 UTC') + 86400);
        }
        $val = function ($a) use ($wk) { if (!$a) return null; return $wk === 'p75' ? self::p75($a) : array_sum($a) / count($a); };
        $fmt = function ($v) use ($m) { if ($v === null) return '–'; return $m[2] === 's' ? number_format_i18n($v / 1000, 1) . ' s' : ($m[2] === 'KB' ? ($v >= 1000 ? number_format_i18n($v / 1024, 1) . ' MB' : number_format_i18n($v) . ' KB') : number_format_i18n($v) . ' ms'); };
        $lab = function ($k) use ($gk) { if ($gk === 't' || $gk === 'w') return substr($k, 8, 2) . '.' . substr($k, 5, 2) . '.'; if ($gk === 'm') return substr($k, 5, 2) . '/' . substr($k, 2, 2); return $k; };
        $tot = $val($all);
        echo '<div class="ms-kpis"><div class="ms-kpi"><b>' . self::qual_cell($wk === 'p75' ? $tot : ($all ? self::p75($all) : null), $m[3], $m[4], $fmt) . '</b><span>Ganze Seite, 75-%-Wert (Google-Wertung)<br>' . esc_html($start . ' bis ' . $today) . '</span></div><div class="ms-kpi"><b>' . esc_html($fmt($all ? array_sum($all) / count($all) : null)) . '</b><span>Ganze Seite, Durchschnitt<br>' . number_format_i18n(count($all)) . ' Messungen</span></div></div>';
        $vals = []; foreach ($ser as $k => $a) $vals[$k] = $val($a);
        $mx = 0; $mn = PHP_INT_MAX; foreach ($vals as $v) if ($v !== null) { $mx = max($mx, $v); $mn = min($mn, $v); }
        if ($mx <= 0) { echo '<p class="ms-note">In diesem Zeitraum keine Messwerte für diese Kennzahl.</p></div>'; return ob_get_clean(); }
        $lo = $zero ? 0 : max(0, $mn - ($mx - $mn) * 0.2); $hi = $mx + ($mx - $lo) * 0.08; if ($hi <= $lo) $hi = $lo + 1;
        $n = count($ser); $W = 1000; $H = 230; $L = 56; $B = 26; $T = 10; $pw = $W - $L - 10; $ph = $H - $B - $T;
        $y = fn($v) => round($T + $ph * (1 - ($v - $lo) / ($hi - $lo)), 1);
        $colr = function ($v) use ($m) { return $v <= $m[3] ? '#00a32a' : ($v <= $m[4] ? '#d98200' : '#d63638'); };
        echo '<svg viewBox="0 0 ' . $W . ' ' . $H . '" width="100%" role="img" aria-label="Entwicklung ' . esc_attr($m[0]) . '">';
        for ($i = 0; $i <= 3; $i++) { $v = $lo + ($hi - $lo) * $i / 3; echo '<line x1="' . $L . '" x2="' . ($W - 10) . '" y1="' . $y($v) . '" y2="' . $y($v) . '" stroke="#dcdcde"/><text x="' . ($L - 6) . '" y="' . ($y($v) + 4) . '" font-size="12" text-anchor="end" fill="#646970">' . esc_html($fmt($v)) . '</text>'; }
        foreach ([$m[3], $m[4]] as $g) if ($g > $lo && $g < $hi) echo '<line x1="' . $L . '" x2="' . ($W - 10) . '" y1="' . $y($g) . '" y2="' . $y($g) . '" stroke="' . ($g === $m[3] ? '#00a32a' : '#d63638') . '" stroke-dasharray="4 4" opacity=".6"/>';
        $bw = $pw / $n; $i = 0; $pts = []; $step = max(1, (int)ceil($n / 12));
        foreach ($vals as $k => $v) {
            $x = $L + $bw * ($i + 0.5);
            if ($v !== null) {
                $tip = esc_html($lab($k) . ': ' . $fmt($v) . ' (' . count($ser[$k]) . ' Messungen)');
                if ($ty === 'bar') echo '<rect x="' . round($L + $bw * $i + $bw * 0.12, 1) . '" y="' . $y($v) . '" width="' . round($bw * 0.76, 1) . '" height="' . max(1, round($T + $ph - $y($v), 1)) . '" fill="' . $colr($v) . '"><title>' . $tip . '</title></rect>';
                else { $pts[] = round($x, 1) . ',' . $y($v); }
            }
            if ($i % $step === 0) echo '<text x="' . round($x, 1) . '" y="' . ($H - 8) . '" font-size="12" text-anchor="middle" fill="#646970">' . esc_html($lab($k)) . '</text>';
            $i++;
        }
        if ($ty === 'line') {
            if (count($pts) > 1) echo '<polyline fill="none" stroke="#2271b1" stroke-width="2.5" points="' . implode(' ', $pts) . '"/>';
            $i = 0; foreach ($vals as $k => $v) { if ($v !== null) echo '<circle cx="' . round($L + $bw * ($i + 0.5), 1) . '" cy="' . $y($v) . '" r="4" fill="' . $colr($v) . '" stroke="#fff" stroke-width="1.5"><title>' . esc_html($lab($k) . ': ' . $fmt($v) . ' (' . count($ser[$k]) . ' Messungen)') . '</title></circle>'; $i++; }
        }
        echo '</svg><p class="ms-note">Grün = gut, orange = verbesserungswürdig, rot = schlecht (gestrichelte Linien: Grenzen nach Google, soweit im Bild). Raster ' . ['t' => 'Tag', 'w' => 'Woche (ab Montag)', 'm' => 'Monat', 'j' => 'Jahr'][$gk] . '. Lücken: keine Messungen in diesem Abschnitt.</p>';
        echo '<details><summary>Zahlen je Abschnitt</summary><div class="ms-scroll"><table class="ms-tbl"><thead><tr><th>Abschnitt</th><th class="num">Messungen</th><th class="num">Durchschnitt</th><th class="num">75-%-Wert</th></tr></thead><tbody>';
        foreach (array_reverse($ser, true) as $k => $a) echo '<tr><td>' . esc_html($lab($k) . ($gk === 'm' || $gk === 'w' ? ' (' . $k . ')' : '')) . '</td><td class="num">' . count($a) . '</td><td class="num">' . esc_html($fmt($a ? array_sum($a) / count($a) : null)) . '</td><td class="num">' . esc_html($fmt($a ? self::p75($a) : null)) . '</td></tr>';
        echo '</tbody></table></div></details></div>';
        return ob_get_clean();
    }

    /** Zustand dieser Seite, der die Geschwindigkeit beeinflusst (nur diese Seite wird einmal je 6 Stunden angefragt, nichts wird gesendet) */
    static function system_panel() {
        $hd = get_transient('ms_sys_head');
        if ($hd === false) {
            $r = wp_remote_get(home_url('/'), array('timeout' => 8, 'redirection' => 3, 'headers' => array('Accept-Encoding' => 'gzip, br'), 'user-agent' => 'mini-statistik-check'));
            $hd = array('ok' => 0);
            if (!is_wp_error($r)) {
                $h = wp_remote_retrieve_headers($r); $g = function ($k) use ($h) { return isset($h[$k]) ? (string) (is_array($h[$k]) ? $h[$k][0] : $h[$k]) : ''; };
                $hd = array('ok' => 1, 'cf' => $g('cf-ray') !== '' || stripos($g('server'), 'cloudflare') !== false, 'cfc' => $g('cf-cache-status'), 'enc' => $g('content-encoding'), 'cc' => $g('cache-control'), 'srv' => $g('server'), 'len' => strlen((string) wp_remote_retrieve_body($r)));
            }
            set_transient('ms_sys_head', $hd, 6 * HOUR_IN_SECONDS);
        }
        $php = PHP_VERSION; $pv = version_compare($php, '8.2', '>=');
        $act = (array) get_option('active_plugins', array()); $np = count($act);
        $oc = function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache();
        $pc = (defined('WP_CACHE') && WP_CACHE) || file_exists(WP_CONTENT_DIR . '/advanced-cache.php');
        $mem = (string) ini_get('memory_limit');
        $ok = '<b style="color:#00a32a">gut</b>'; $mid = '<b style="color:#d98200">prüfen</b>'; $bad = '<b style="color:#c0392b">verbessern</b>';
        $z = array();
        $z[] = array('PHP-Version', esc_html($php), $pv ? $ok : $mid, $pv ? '' : 'Neuere PHP-Version (8.2 oder höher) im Hosting einstellen, das macht den Server spürbar schneller.');
        $z[] = array('Seiten-Cache', $pc ? 'aktiv (Cache-Plugin erkannt)' : 'nicht erkannt', $pc ? $ok : $bad, $pc ? '' : 'Ohne Seiten-Cache baut der Server jede Seite neu. Ein Cache-Plugin oder der Cache des Hosters bringt oft den größten Gewinn.');
        $z[] = array('Objekt-Cache', $oc ? 'aktiv' : 'nein', $oc ? $ok : $mid, $oc ? '' : 'Nur bei großem Datenbankaufwand nötig, bei kleinen Seiten meist nicht.');
        $z[] = array('Aktive Plugins', (string) $np, $np <= 20 ? $ok : $mid, $np <= 20 ? '' : 'Viele Plugins bremsen. Nicht benötigte deaktivieren und löschen.');
        $z[] = array('Speicher-Limit', esc_html($mem), '', '');
        if (!empty($hd['ok'])) {
            $z[] = array('Cloudflare', $hd['cf'] ? 'ja' . ($hd['cfc'] ? ' (Cache-Status: ' . esc_html($hd['cfc']) . ')' : '') : 'nein / nicht erkennbar', $hd['cf'] ? ($hd['cfc'] === 'HIT' ? $ok : $mid) : $mid, $hd['cf'] ? ($hd['cfc'] === 'HIT' ? '' : 'Cloudflare liefert die HTML-Seite nicht aus dem eigenen Cache (Status ' . ($hd['cfc'] ?: 'unbekannt') . '). Mit einer Cache-Regel für Seiten ohne Anmeldung wird das schneller.') : 'Ein CDN wie Cloudflare liefert Dateien näher beim Besucher aus.');
            $z[] = array('Komprimierung', $hd['enc'] ? esc_html($hd['enc']) : 'keine erkannt', $hd['enc'] ? $ok : $bad, $hd['enc'] ? '' : 'Gzip oder Brotli einschalten, die Übertragung wird deutlich kleiner.');
            $z[] = array('Cache-Hinweis der Startseite', esc_html($hd['cc'] ?: 'keiner'), '', '');
        } else $z[] = array('Abruf der Startseite', 'nicht möglich', $mid, 'Cloudflare und Komprimierung konnten nicht geprüft werden.');
        $h = '<div class="ms-card"><h2>Zustand dieser Seite <small>(Einflüsse auf die Geschwindigkeit)</small></h2><table class="ms-tbl ms-fit"><thead><tr><th>Punkt</th><th>Stand und Tipp</th><th>Urteil</th></tr></thead><tbody>';
        foreach ($z as $r) $h .= '<tr><td>' . esc_html($r[0]) . '</td><td>' . $r[1] . ($r[3] !== '' ? '<br><span class="ms-note">' . esc_html($r[3]) . '</span>' : '') . '</td><td>' . $r[2] . '</td></tr>';
        return $h . '</tbody></table><p class="ms-note">Geprüft wird nur die eigene Startseite, höchstens alle 6 Stunden. Es wird nichts an Dritte gesendet.</p></div>';
    }

    // ---------- Grafik-Bausteine (reines SVG/CSS, ohne Bibliothek) ----------
    static function donut($title, $rows, $note = '') {
        $pal = ['#2271b1', '#d98200', '#00a32a', '#8c5bd6', '#c0392b', '#1d9aa6', '#787c82', '#e05d9a'];
        $tot = 0; foreach ($rows as $r) $tot += (int)$r[1];
        echo '<div class="ms-card"><h2>' . esc_html($title) . '</h2>';
        if ($tot < 1) { echo '<p class="ms-note">Noch keine Daten.</p></div>'; return; }
        $c = 2 * M_PI * 40; $off = 0;
        echo '<div class="ms-dn"><svg viewBox="0 0 100 100" width="130" height="130" role="img" aria-label="' . esc_attr($title) . '"><g transform="rotate(-90 50 50)">';
        foreach ($rows as $i => $r) { $len = $c * $r[1] / $tot; echo '<circle cx="50" cy="50" r="40" fill="none" stroke="' . $pal[$i % 8] . '" stroke-width="16" stroke-dasharray="' . round($len, 2) . ' ' . round($c - $len, 2) . '" stroke-dashoffset="' . round(-$off, 2) . '"><title>' . esc_attr($r[0]) . ': ' . round(100 * $r[1] / $tot) . ' %</title></circle>'; $off += $len; }
        echo '</g></svg><ul class="ms-lg">';
        foreach ($rows as $i => $r) echo '<li><i style="background:' . $pal[$i % 8] . '"></i><span>' . esc_html($r[0]) . '</span><b>' . round(100 * $r[1] / $tot) . ' %</b></li>';
        echo '</ul></div>' . ($note ? '<p class="ms-note">' . esc_html($note) . '</p>' : '') . '</div>';
    }

    // Ampelbalken: Anteil gut / verbesserungswürdig / schlecht
    static function ampel($label, $vals, $good, $bad) {
        $n = count($vals); if (!$n) return '';
        $g = $m = $b = 0; foreach ($vals as $v) { if ($v <= $good) $g++; elseif ($v <= $bad) $m++; else $b++; }
        $pg = round(100 * $g / $n); $pb = round(100 * $b / $n); $pm = max(0, 100 - $pg - $pb);
        return '<div class="ms-amp"><span class="n">' . esc_html($label) . '</span><div class="ms-st" title="gut ' . $pg . ' %, verbesserungswürdig ' . $pm . ' %, schlecht ' . $pb . ' %"><i style="width:' . $pg . '%;background:#00a32a"></i><i style="width:' . $pm . '%;background:#d98200"></i><i style="width:' . $pb . '%;background:#c0392b"></i></div><span class="v">' . $pg . ' % gut</span></div>';
    }

    // Verlauf je Tag (75. Prozentwert), Säulen in Ampelfarbe
    static function trend($title, $byday, $good, $bad, $fmt) {
        ksort($byday); $byday = array_slice($byday, -30, 30, true);
        echo '<div class="ms-card"><h2>' . esc_html($title) . '</h2>';
        if (count($byday) < 2) { echo '<p class="ms-note">Für einen Verlauf braucht es Messwerte von mindestens zwei Tagen.</p></div>'; return; }
        $pv = []; foreach ($byday as $d => $a) $pv[$d] = self::p75($a);
        $mx = max(max($pv), $bad * 1.1, 1); $n = count($pv); $bw = 440 / $n; $i = 0;
        $yg = 100 - round(90 * $good / $mx); $yb = 100 - round(90 * $bad / $mx);
        echo '<svg viewBox="0 0 480 130" width="100%" role="img" aria-label="' . esc_attr($title) . '"><line x1="0" x2="470" y1="' . $yg . '" y2="' . $yg . '" stroke="#00a32a" stroke-dasharray="3 3" opacity=".6"/><line x1="0" x2="470" y1="' . $yb . '" y2="' . $yb . '" stroke="#c0392b" stroke-dasharray="3 3" opacity=".6"/>';
        foreach ($pv as $d => $v) {
            $h = max(1, round(90 * $v / $mx)); $col = $v <= $good ? '#00a32a' : ($v <= $bad ? '#d98200' : '#c0392b');
            echo '<rect x="' . round($i * $bw + 1, 1) . '" y="' . (100 - $h) . '" width="' . max(2, round($bw - 2, 1)) . '" height="' . $h . '" rx="2" fill="' . $col . '"><title>' . esc_attr($d . ': ' . $fmt($v)) . '</title></rect>';
            if ($i === 0 || $i === $n - 1 || $i === (int)($n / 2)) echo '<text x="' . round($i * $bw + $bw / 2, 1) . '" y="118" font-size="10" text-anchor="' . ($i === 0 ? 'start' : ($i === $n - 1 ? 'end' : 'middle')) . '" fill="#646970">' . esc_html(substr($d, 5)) . '</text>';
            $i++;
        }
        echo '</svg><p class="ms-note">Gestrichelt: grün = gut, rot = schlecht. Jeder Balken ist ein Tag.</p></div>';
    }

    // Reiter „Browser & Verhalten“: grobe Besucherdaten und Verhalten als Grafiken
    static function browser_report($w) {
        global $wpdb; $t = self::table();
        $grp = function ($col, $nm = null, $lim = 7) use ($wpdb, $t, $w) {
            $o = [];
            foreach ($wpdb->get_results("SELECT $col a, COUNT(*) n FROM $t WHERE kind='view' AND $w GROUP BY $col ORDER BY n DESC LIMIT 60") as $r) { $k = $nm ? $nm($r->a) : ($r->a !== '' ? $r->a : 'unbekannt'); $o[$k] = ($o[$k] ?? 0) + (int)$r->n; }
            arsort($o); $rest = array_slice($o, $lim, null, true); $o = array_slice($o, 0, $lim, true);
            if ($rest) $o['sonstige'] = array_sum($rest);
            $r2 = []; foreach ($o as $k => $v) $r2[] = [$k, $v]; return $r2;
        };
        ob_start();
        echo '<style>.ms-dn{display:flex;gap:18px;align-items:center;flex-wrap:wrap}.ms-lg{list-style:none;margin:0;padding:0;flex:1;min-width:150px}.ms-lg li{display:flex;gap:8px;align-items:center;font-size:13px;margin:3px 0}.ms-lg i{width:10px;height:10px;border-radius:3px;flex:none}.ms-lg span{flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.ms-amp{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(0,3fr) 80px;gap:8px;align-items:center;margin:7px 0;font-size:13px}.ms-st{display:flex;height:14px;border-radius:7px;overflow:hidden;background:#f0f0f1}.ms-st i{display:block;height:100%}.ms-amp .v{text-align:right;font-variant-numeric:tabular-nums}</style>';
        echo '<h2 style="margin:16px 0 0">Wer kommt? <small style="font-weight:400;color:#646970">(grobe Klassen, nie die volle Kennung)</small></h2><div class="ms-grid">';
        self::donut('Gerät', $grp('device', fn($a) => ['mobil' => 'Handy', 'tablet' => 'Tablet', 'desktop' => 'Computer'][$a] ?? 'unbekannt'));
        self::donut('Browser', $grp('br'));
        self::donut('Betriebssystem', $grp('os'));
        $wbn = [0 => 'unbekannt', 1 => 'unter 400 px', 2 => '400–599 px', 3 => '600–767 px', 4 => '768–1023 px', 5 => '1024–1279 px', 6 => '1280–1535 px', 7 => '1536 px +'];
        self::donut('Bildschirmklasse', $grp('wb', fn($a) => $wbn[(int)$a] ?? 'unbekannt'));
        self::donut('Sprache des Browsers', $grp('lg', fn($a) => $a === '' ? 'unbekannt' : (['de' => 'Deutsch', 'en' => 'Englisch', 'fr' => 'Französisch', 'es' => 'Spanisch', 'it' => 'Italienisch', 'nl' => 'Niederländisch', 'pt' => 'Portugiesisch', 'pl' => 'Polnisch', 'ru' => 'Russisch', 'tr' => 'Türkisch'][$a] ?? $a)));
        $cn = $wpdb->get_results("SELECT cn a, COUNT(*) n FROM $t WHERE kind='time' AND cn>0 AND $w GROUP BY cn");
        $cm = [1 => 'sehr langsam (2G)', 2 => 'langsam (3G)', 3 => 'schnell (4G und mehr)']; $cr = []; foreach ($cn as $r) $cr[(int)$r->a] = (int)$r->n; krsort($cr); $rows = []; foreach ($cr as $k => $v) $rows[] = [$cm[$k] ?? '?', $v];
        self::donut('Verbindung', $rows, 'Nur Chrome und Android melden die Verbindungsart.');
        echo '</div>';
        // Darstellung (Bitfeld pf)
        $pf = $wpdb->get_results("SELECT pf, device, COUNT(*) n FROM $t WHERE kind='time' AND tt>0 AND $w GROUP BY pf, device");
        $tot = 0; $bit = [1 => 0, 2 => 0, 4 => 0, 8 => 0, 16 => 0]; $mob = 0; $mland = 0;
        foreach ($pf as $r) { $n = (int)$r->n; $tot += $n; foreach ($bit as $b => $_) if (((int)$r->pf) & $b) $bit[$b] += $n; if ($r->device !== 'desktop') { $mob += $n; if (((int)$r->pf) & 4) $mland += $n; } }
        echo '<div class="ms-card"><h2>Darstellung <small>(Anteil der Besucher mit …)</small></h2>';
        if ($tot < 1) echo '<p class="ms-note">Noch keine Daten (ab Version 0.46).</p>';
        else {
            $lab = [1 => 'Dunkelmodus', 2 => 'Retina-/Hochauflösungs-Bildschirm', 4 => 'Querformat (Fenster breiter als hoch)', 8 => 'Wunsch „weniger Bewegung“', 16 => 'Datensparmodus'];
            foreach ($lab as $b => $l) { $pc = round(100 * $bit[$b] / $tot); echo '<div class="ms-row"><span class="n">' . esc_html($l) . '</span><div class="ms-bar"><i style="width:' . $pc . '%"></i></div><span class="v">' . $pc . '%</span></div>'; }
            if ($mob) echo '<p class="ms-note">Auf Handy und Tablet im Querformat: ' . round(100 * $mland / $mob) . ' %.</p>';
        }
        echo '</div>';
        // Verhalten
        $tm = $wpdb->get_results("SELECT secs, scroll FROM $t WHERE kind='time' AND $w LIMIT 60000");
        echo '<h2 style="margin:24px 0 0">Was machen sie? <small style="font-weight:400;color:#646970">(Verhalten auf den Seiten)</small></h2><div class="ms-grid">';
        $sb = ['unter 25 %' => 0, '25–49 %' => 0, '50–74 %' => 0, '75–100 %' => 0]; $tb = ['unter 10 s' => 0, '10–29 s' => 0, '30–59 s' => 0, '1–3 Minuten' => 0, 'über 3 Minuten' => 0];
        foreach ($tm as $r) { $g = (int)$r->scroll; $sb[$g < 25 ? 'unter 25 %' : ($g < 50 ? '25–49 %' : ($g < 75 ? '50–74 %' : '75–100 %'))]++; $x = (int)$r->secs; $tb[$x < 10 ? 'unter 10 s' : ($x < 30 ? '10–29 s' : ($x < 60 ? '30–59 s' : ($x <= 180 ? '1–3 Minuten' : 'über 3 Minuten')))]++; }
        $mk = function ($a) { $r = []; foreach ($a as $k => $v) $r[] = [$k, $v]; return $r; };
        self::donut('Wie weit wird gescrollt?', $mk($sb), 'Anteil der Seitenaufrufe nach größter Scrolltiefe.');
        self::donut('Aktive Lesezeit je Aufruf', $mk($tb), 'Nur Zeit, in der die Seite sichtbar und bedient wird.');
        $vw = (int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE kind='view' AND $w");
        $ck = $wpdb->get_results("SELECT target, COUNT(*) n FROM $t WHERE kind='click' AND $w GROUP BY target"); $aff = 0; $ext = 0;
        foreach ($ck as $r) { $pp = self::partner($r->target); if ($pp === 'Amazon' || $pp === 'eBay') $aff += (int)$r->n; else $ext += (int)$r->n; }
        if (self::$pure) { $one = $all = 0; } // „Besuche mit nur einer Seite“ braucht die Zuordnung der Aufrufe zu Besuchern
        else { $one = (int)$wpdb->get_var("SELECT COUNT(*) FROM (SELECT 1 FROM $t WHERE kind='view' AND $w GROUP BY site, visitor, day HAVING COUNT(*)=1) x"); $all = (int)$wpdb->get_var("SELECT COUNT(*) FROM (SELECT 1 FROM $t WHERE kind='view' AND $w GROUP BY site, visitor, day) x"); }
        $sr = (int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE kind='srch' AND $w");
        echo '<div class="ms-card"><h2>Kennzahlen</h2><div class="ms-kpis">';
        foreach ([
            [$vw ? number_format_i18n(100 * $aff / $vw, 1) . ' %' : '–', 'Aufrufe mit Klick auf Amazon/eBay', number_format_i18n($aff) . ' Klicks'],
            [$vw ? number_format_i18n(100 * $ext / $vw, 1) . ' %' : '–', 'Aufrufe mit Klick auf andere externe Links', number_format_i18n($ext) . ' Klicks'],
            [$all ? round(100 * $one / $all) . ' %' : '–', 'Besuche mit nur einer Seite', self::$pure ? 'entfällt in Pure' : 'pro Besucher und Tag'],
            [number_format_i18n($sr), 'Suchen auf der Seite', $vw ? number_format_i18n(100 * $sr / $vw, 1) . ' % der Aufrufe' : ''],
        ] as $k) echo '<div class="ms-kpi"><b>' . $k[0] . '</b><span>' . esc_html($k[1]) . '<br>' . esc_html($k[2]) . '</span></div>';
        echo '</div></div></div>';
        echo '<p class="ms-note">Alle Angaben sind grobe Klassen ohne Personenbezug: kein Cookie, keine Speicherung im Browser, keine IP, keine genaue Browserversion, keine Schriftarten- oder Hardware-Liste (kein „Fingerprinting“).</p>';
        return ob_get_clean();
    }

    // ---------- Gesamtstatus (Ampel) und Status-Mail ----------
    const ST_NAME = [0 => 'grau', 1 => 'grün', 2 => 'orange', 3 => 'rot'];

    /** Status der letzten 7 Tage über alle Seiten: [Stufe 0 grau/1 grün/2 orange/3 rot, Gründe[], Messungen] */
    const TIP = [
        'lc' => 'Größtes Bild oder Element verkleinern, Seiten-Cache prüfen, bei Bildern oben auf der Seite kein „Lazy Loading“.',
        'cl' => 'Bildern feste Breite und Höhe geben, nachladenden Boxen und Anzeigen vorab Platz reservieren.',
        'ip' => 'Schwere Skripte oder Plugins suchen: zuletzt aktualisierte Plugins nacheinander testweise abschalten.',
        'tt' => 'Server und Zwischenspeicher prüfen: Seiten-Cache einschalten, Hosting oder Plugins prüfen, die jede Seite langsam aufbauen.',
        'js' => 'Der Dateiname in der Meldung zeigt, welches Plugin oder Theme betroffen ist: dort auf ein Update prüfen oder testweise abschalten.',
        'rf' => 'Bild oder Datei fehlt: Link korrigieren oder ersetzen (zum Beispiel alte Produktbilder), danach Seiten-Cache leeren.',
        'stille' => 'Seite erreichbar? Zählskript noch eingebunden (Theme gewechselt, Cache geleert, Zählung ausgeschaltet)? Zugangsdaten der Seite in den Einstellungen prüfen.',
    ];

    static function status_calc($site = null, $days = 7) {
        global $wpdb; $t = self::table();
        $days = max(1, min(30, (int)$days));
        $from = gmdate('Y-m-d', time() - ($days - 1) * 86400);
        $sq = $site ? $wpdb->prepare(' AND site = %s', $site) : '';
        $rows = $wpdb->get_results($wpdb->prepare("SELECT lc, cl, ip, tt FROM $t WHERE kind='time' AND tt > 0 AND day >= %s", $from) . $sq . ' LIMIT 60000');
        $n = count($rows); $lvl = 1; $why = [];
        $up = function ($l, $txt, $tip = '') use (&$lvl, &$why) { $lvl = max($lvl, $l); $why[] = [$l, $txt, $tip]; };
        if ($n >= 10) {
            $m = ['lc' => [], 'cl' => [], 'ip' => [], 'tt' => []];
            foreach ($rows as $r) { if ($r->lc > 0) $m['lc'][] = (int)$r->lc; $m['cl'][] = (int)$r->cl; if ($r->ip > 0) $m['ip'][] = (int)$r->ip; $m['tt'][] = (int)$r->tt; }
            foreach ([['lc', 'Hauptinhalt sichtbar (LCP)', 2500, 4000, fn($v) => number_format_i18n($v / 1000, 1) . ' s'], ['cl', 'Springende Seite (CLS)', 100, 250, fn($v) => number_format_i18n($v / 1000, 2)], ['ip', 'Reaktion auf Klick (INP)', 200, 500, fn($v) => number_format_i18n($v) . ' ms'], ['tt', 'Serverantwort (TTFB)', 800, 1800, fn($v) => number_format_i18n($v) . ' ms']] as $d) {
                if (count($m[$d[0]]) < 10) continue; $v = self::p75($m[$d[0]]);
                if ($v > $d[3]) $up(3, $d[1] . ' schlecht: ' . $d[4]($v) . ' (75. Prozentwert)', self::TIP[$d[0]]); elseif ($v > $d[2]) $up(2, $d[1] . ' verbesserungswürdig: ' . $d[4]($v), self::TIP[$d[0]]);
            }
        }
        $er = $wpdb->get_results($wpdb->prepare("SELECT site, via, hr, COUNT(*) n, COUNT(DISTINCT visitor) vis FROM $t WHERE kind='error' AND NOT (via='js' AND hr LIKE '%% @ %%:0') AND day >= %s", $from) . $sq . ' GROUP BY site, via, hr ORDER BY n DESC LIMIT 400');
        // Nur Meldungen, bei denen man etwas tun kann: eigene Dateien, bei mindestens 3 verschiedenen Besuchern. Fremddienste (Werbeblocker blockieren Google, Cloudflare, VG Wort …), Einzelfälle (Browser-Erweiterungen) und Fehler ohne Ortsangabe werden gezählt, aber nicht als Problem gewertet.
        $ign = 0; $rfl = []; $jsl = []; $rfn = $jsn = $jsv = 0;
        foreach ($er as $e) {
            $nn = (int)$e->n; $vv = (int)$e->vis;
            if ($e->via === 'res') {
                $own = (bool)preg_match('~^\S+\s+/~', (string)$e->hr);
                if (!$own || $vv < 3 || !preg_match('~\s\d{3}$~', (string)$e->hr)) { $ign += $nn; continue; } // ab 0.66.2 nur nachgeprüfte Fehler (mit Statuscode); abgebrochenes Laden zählt nicht
                $rfl[] = $e; $rfn += $nn;
            } else {
                if (strpos((string)$e->hr, ' @ ') === false || $vv < 3) { $ign += $nn; continue; }
                $jsl[] = $e; $jsn += $nn; $jsv += $vv;
            }
        }
        foreach (array_slice($rfl, 0, 3) as $e) {
            $dat = trim(substr((string)$e->hr, (int)strpos((string)$e->hr, ' ')));
            $up((int)$e->vis >= 10 && (int)$e->n >= 20 ? 3 : 2, 'Auf ' . $e->site . ' lädt ' . ($e->hr !== '' && strpos($e->hr, 'img ') === 0 ? 'das Bild ' : 'die Datei ') . preg_replace('~\s(\d{3})$~', ' nicht (Fehler $1, ', $dat) . (int)$e->n . ' mal, ' . (int)$e->vis . ' Besucher)', self::TIP['rf']);
        }
        if (count($rfl) > 3) $up(2, 'Weitere ' . (count($rfl) - 3) . ' eigene Dateien laden bei mehreren Besuchern nicht (Liste im Reiter „Qualität“)');
        foreach (array_slice($jsl, 0, 2) as $e) {
            $share = $n ? 100 * (int)$e->n / $n : 100;
            $up((int)$e->vis >= 10 && $share >= 5 ? 3 : 2, 'JavaScript-Fehler auf ' . $e->site . ': ' . $e->hr . ' (' . (int)$e->n . ' mal bei ' . (int)$e->vis . ' Besuchern)', self::TIP['js']);
        }
        if ($ign) $why[] = [1, number_format_i18n($ign) . ' weitere Meldungen in ' . $days . ' Tagen sind nicht zu beheben und zählen nicht als Problem: blockierte Fremddienste (Google, Cloudflare, VG Wort durch Werbeblocker), abgebrochenes Laden (Besucher geht vor dem Ende), Einzelfälle und Fehler ohne Ortsangabe.', ''];
        if ($n < 10 && !$er) return [0, [[0, 'Noch zu wenige Messwerte (' . $n . ' in ' . $days . ' Tagen).']], $n];
        if ($lvl === 1) array_unshift($why, [1, 'Nichts zu tun: keine behebbaren Fehler, Ladewerte im grünen Bereich (' . number_format_i18n($n) . ' Messungen in ' . $days . ' Tagen).']);
        usort($why, fn($a, $b) => $b[0] <=> $a[0]);
        return [$lvl, $why, $n];
    }

    static function status_banner($site = null) {
        if (self::opts()['mode'] !== 'hub') return '';
        [$l, $why, $n] = self::status_calc($site);
        $col = [0 => '#787c82', 1 => '#00a32a', 2 => '#d98200', 3 => '#c0392b'][$l];
        $head = [0 => 'Noch keine Aussage', 1 => 'Alles in Ordnung', 2 => 'Achtung: es gibt Hinweise', 3 => 'Problem'][$l];
        $dot = '<span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:' . $col . ';margin-right:7px"></span>';
        $anz = 0; foreach ($why as $w) if ($w[0] >= 2) $anz++;
        $ruhig = '';
        foreach ((array)get_option('ms_stille_ruhig', []) as $sn => $ru) if ((!$site || $sn === $site) && time() - (int)($ru[1] ?? 0) < 4 * 3600) $ruhig .= '<li>' . esc_html($sn . ': ruhig seit ' . (int)$ru[0] . ' Stunden, die Seite ist erreichbar und zählt (meist Nachtpause).') . '</li>';
        $kurz = $l >= 2 ? esc_html($why[0][1]) : esc_html($why[0][1] ?? '');
        $o = '<details class="ms-card ms-stat" style="border-left:5px solid ' . $col . '"' . ($l >= 3 ? ' open' : '') . '><summary>' . $dot . '<b>Status: ' . esc_html($head) . '</b> <span class="ms-note">(7 Tage, ' . ($site ? esc_html($site) : 'alle Seiten') . ')' . ($l >= 2 ? ' · ' . $anz . ' ' . ($anz === 1 ? 'Hinweis' : 'Hinweise') . ', zum Lesen anklicken' : ' · ' . $kurz) . '</span></summary><ul style="margin:8px 0 0 18px;list-style:disc">';
        foreach (array_slice($why, 0, 6) as $w) $o .= '<li>' . esc_html($w[1]) . '</li>';
        $o .= $ruhig . '</ul>';
        $tips = []; foreach ($why as $w) if ($w[0] >= 2 && !empty($w[2])) $tips[$w[2]] = 1;
        if ($tips) { $o .= '<p style="margin:10px 0 0"><b>Was jetzt tun?</b></p><ul style="margin:4px 0 0 18px;list-style:disc">'; foreach (array_slice(array_keys($tips), 0, 4) as $tp) $o .= '<li>' . esc_html($tp) . '</li>'; $o .= '</ul>'; }
        $o .= ($l >= 2 ? '<p style="margin:8px 0 0"><a href="#ms-t-q" onclick="var b=document.querySelector(\'.ms-tabs a[data-t=q]\');if(b){b.click();return false}">Alle Details im Reiter „Qualität“</a></p>' : '') . '</details>';
        return $o;
    }

    static function mail_empf() { $o = self::opts(); return $o['mail_to'] !== '' ? $o['mail_to'] : (string)get_option('admin_email'); }

    static function status_send($st, $test = false) {
        [$l, $why] = $st;
        $site = wp_parse_url(home_url(), PHP_URL_HOST);
        $b = ($test ? "Das ist eine Testmail der 1AB-Test-Statistik.\n\n" : '') . 'Status: ' . strtoupper(self::ST_NAME[$l]) . " (letzte 7 Tage, alle Seiten)\n\n";
        foreach ($why as $w) $b .= '- ' . $w[1] . "\n";
        $tips = []; foreach ($why as $w) if ($w[0] >= 2 && !empty($w[2])) $tips[$w[2]] = 1;
        if ($tips) { $b .= "\nWas jetzt tun?\n"; foreach (array_slice(array_keys($tips), 0, 4) as $tp) $b .= '- ' . $tp . "\n"; }
        $b .= "\nDetails: " . admin_url('admin.php?page=mini-statistik') . "  (Reiter Qualität)\n\nDiese Mail kommt höchstens einmal am Tag und nur, wenn der Status schlechter wird. Abschalten: Einstellungen der 1AB-Test-Statistik.\n";
        return (bool)wp_mail(self::mail_empf(), '[' . $site . '] Statistik-Status: ' . self::ST_NAME[$l], $b);
    }

    static function status_mail() {
        $o = self::opts();
        if ($o['mode'] !== 'hub' || empty($o['mail_status'])) return;
        $st = self::status_calc(); $l = $st[0]; if ($l === 0) return;
        $last = (array)get_option('ms_status_last', ['l' => 1, 'ts' => 0]);
        update_option('ms_status_last', ['l' => $l, 'ts' => (int)($l > (int)$last['l'] ? time() : $last['ts'])], false);
        if ($l >= 2 && $l > (int)$last['l'] && time() - (int)$last['ts'] > 20 * 3600) self::status_send($st);
    }

    // ---------- Eigene Auswertung auf jeder Seite: Bericht kommt fertig von der Zentrale ----------
    const REMOTE_BASE = 'https://ms.invalid/admin.php?page=mini-statistik';
    static $settings_html = ''; // Einstellungen als Reiter-Inhalt (von page() vorbereitet)
    const TAB_NAMES = ['u' => 'Übersicht', 'k' => 'Klicks', 'v' => 'Verhalten auf den Seiten', 'h' => 'Heatmap', 'p' => 'Pfade', 'b' => 'Besucher', 'c' => 'Vergleich mit Google', 'q' => 'Qualität', 'm' => 'Browser & Verhalten', 'x' => 'Speed', 's' => 'Suche & 404', 'r' => 'Roboter', 'w' => 'Weiterlesen & Popup', 'e' => 'Einstellungen'];
    static $remote = null; // gesetzt (Seitenname), während die Zentrale einen Bericht für eine Sende-Seite erzeugt

    // ---------- Pure-Ansicht: zeigt die vorhandenen Daten so, wie sie OHNE Besucherkennung (kein Hash, kein Salz, kein Pseudonym) aussähen ----------
    // Nur Anzeige: die Erfassung läuft unverändert weiter, es wird nichts gelöscht oder umgestellt.
    static $pure = false;
    const PURE_META = 'ms_pure_ansicht';

    /** Merkt sich die Wahl des angemeldeten Admins (je Benutzer). Aufruf aus page(), bevor etwas ausgegeben wird. */
    static function pure_umschalten() {
        if (!isset($_GET['ms_pure']) || !current_user_can('manage_options')) return;
        if ((string)$_GET['ms_pure'] === '1') update_user_meta(get_current_user_id(), self::PURE_META, 1);
        else delete_user_meta(get_current_user_id(), self::PURE_META);
    }

    static function pure_an() { return (bool)get_user_meta(get_current_user_id(), self::PURE_META, true); }

    /** Graue Karte „entfällt in Pure“ an Stelle einer Auswertung, die Besucher wiedererkennen muss */
    static function pure_karte($titel, $warum, $ersatz = '') {
        return '<div class="ms-card ms-pure-weg"><h2>' . esc_html($titel) . ' <span class="ms-pill ms-pure-pill">entfällt in Pure</span></h2><p>' . esc_html($warum) . '</p>' . ($ersatz !== '' ? '<p class="ms-note"><b>Was bleibt:</b> ' . esc_html($ersatz) . '</p>' : '') . '</div>';
    }

    /** Kennzahl-Kachel, die in Pure wegfällt */
    static function pure_kpi($name) {
        return '<div class="ms-kpi ms-pure-weg"><b>–</b><span>' . esc_html($name) . '</span><i class="ms-d" style="color:#8c8f94">entfällt in Pure</i></div>';
    }

    /** Schalter und Erklärung oben in der Auswertung */
    static function pure_leiste($base) {
        $an = self::$pure;
        $url = add_query_arg('ms_pure', $an ? '0' : '1', $base);
        $sw = '<a class="ms-sw' . ($an ? ' on' : '') . '" href="' . esc_url($url) . '" role="switch" aria-checked="' . ($an ? 'true' : 'false') . '" title="' . esc_attr($an ? 'Pure-Ansicht ist an: so sähe die Statistik ohne jede Besucherkennung aus (kein Hash, kein Salz, kein Pseudonym, kein Cookie). Die Erfassung läuft unverändert weiter. Klick: zurück zur vollen Ansicht.' : 'Pure-Ansicht: zeigt dieselben Daten so, wie sie ohne Besucherkennung aussähen (geplante Gratis-Version „1AB Pure Statistics“). Nur Anzeige, ändert nichts an der Erfassung.') . '"><i></i>Pure</a>';
        if (!$an) return [$sw, ''];
        ob_start();
        echo '<details class="ms-card ms-pure-an"><summary><b>Pure ist an: was fällt weg, was bleibt?</b></summary><div class="ms-grid2" style="margin-top:10px"><div><h3 style="margin:0 0 6px;font-size:13px">Bleibt (reine Zähler)</h3><ul style="margin:0 0 0 18px;list-style:disc">'
            . '<li>Seitenaufrufe je Tag, Seite, Herkunft, Kampagne</li><li>Gerät, Browser, System, Sprache, Land (grob), Bildschirmklasse, Wochentag, Uhrzeit</li><li>Ø Verweildauer und Scrolltiefe je Aufruf</li><li>Klicks auf Amazon, eBay und andere Links, meistgeklickte Produkte und Links</li><li>Rückkehr in denselben Tab nach einem Klick (Zeit bis zurück)</li><li>Qualität, Ladezeit, Fehler, Speed, Ampel und Mails</li><li>Interne Suche und 404, benannte Roboter, Vergleich mit Google (Aufrufe)</li><li>Echtzeit als Aufrufe (statt Personen)</li></ul></div>'
            . '<div><h3 style="margin:0 0 6px;font-size:13px">Fällt weg (braucht Wiedererkennung)</h3><ul style="margin:0 0 0 18px;list-style:disc">'
            . '<li>Besucher, Wiederkehrer, Verweildauer je Besucher</li><li>Besuche, Pfade, Einstiegs- und Ausstiegsseiten, Absprungrate</li><li>Anteil der Besucher mit Klick (Ersatz: Klicks je 100 Aufrufe)</li><li>„Kam später wieder“ und Rückkehr je Produkt</li><li>Filter „Nur Besucher mit …“</li><li>Live: Besucher A, B, C und Klicks je Besucher</li><li>Menschen-Erkennung je Aufruf: Aufrufe ohne Bewegung lassen sich nicht mehr herausrechnen, nur als Anteil schätzen. Die Zahlen sind deshalb etwas höher.</li><li>Popup-Sperre „nicht mehr zeigen“ für 30 Tage (einstellbar, Weiterlesen & Popup)</li></ul></div></div>'
            . '<p class="ms-note">Idee für später: Eine Kennung nur für den einzelnen Seitenaufruf (zufällig, nur im Arbeitsspeicher der Seite, nicht gespeichert und nicht wiedererkennbar) könnte Menschen und Roboter auch in Pure je Aufruf trennen und Rückkehr je Produkt zeigen.</p></details>';
        return [$sw, ob_get_clean()];
    }

    /** Zentrale: liefert den fertigen Bericht nur für die anfragende Seite (Seitenschlüssel nötig, 60 Sekunden zwischengespeichert) */
    static function live_rest(WP_REST_Request $req) {
        $none = new WP_REST_Response(null, 204);
        if (self::opts()['mode'] !== 'hub') return $none;
        $d = json_decode($req->get_body(), true);
        if (!is_array($d)) return $none;
        $site = preg_replace('/^www\./', '', strtolower((string)($d['s'] ?? '')));
        $sites = self::allowed_sites();
        if (!isset($sites[$site]) || !hash_equals($sites[$site], (string)($d['k'] ?? ''))) return new WP_REST_Response(null, 403);
        return new WP_REST_Response(self::live_data($site, self::live_span($d['min'] ?? 30), !empty($d['pure']), !empty($d['bots'])), 200);
    }

    static function bericht(WP_REST_Request $req) {
        $none = new WP_REST_Response(null, 204);
        if (self::opts()['mode'] !== 'hub') return $none;
        $d = json_decode($req->get_body(), true);
        if (!is_array($d)) return $none;
        $site = preg_replace('/^www\./', '', strtolower((string)($d['s'] ?? '')));
        $sites = self::allowed_sites();
        if (!isset($sites[$site]) || !hash_equals($sites[$site], (string)($d['k'] ?? ''))) return new WP_REST_Response(null, 403);
        $q = [];
        foreach (['ms_pane', 'tage', 'von', 'bis', 'bots', 'vgl', 'vf', 'vb', 'pure', 'sg', 'sk', 'sw', 'sd', 'sy', 'sz', 'hide', 'f_src', 'f_dev', 'f_br', 'f_os', 'f_lg', 'f_cc', 'ms_d', 'ms_v'] as $k) if (isset($d['q'][$k]) && is_scalar($d['q'][$k])) $q[$k] = substr((string)$d['q'][$k], 0, $k === 'ms_v' ? 300 : 60);
        $q['seite'] = $site;
        $ck = 'ms_rb_' . md5($site . '|' . self::VERSION . '|' . json_encode($q));
        $html = get_transient($ck);
        if ($html === false) {
            $bak = $_GET; $_GET = $q; self::$remote = $site;
            ob_start();
            try { self::report(); $html = ob_get_clean(); } catch (\Throwable $e) { ob_end_clean(); $html = ''; }
            self::$remote = null; $_GET = $bak;
            $html = preg_replace('~<form method="get" style="display:inline">.*?</form>~s', '', $html); // Seitenauswahl entfällt: die Seite sieht nur sich selbst
            $html = preg_replace('~<form method="post".*?</form>~s', '', $html); // keine Schreib-Formulare (z. B. Produkte ausblenden) in der Fernansicht
            if ($html !== '') set_transient($ck, $html, 60);
        }
        return new WP_REST_Response(['v' => self::VERSION, 'html' => $html], 200);
    }

    /** Sende-Seite: holt und zeigt den eigenen Bericht */
    /** Platzhalter für die Auswertung: die Seite erscheint sofort, die Auswertung wird danach geholt und eingesetzt */
    static function bericht_platz() {
        $u = admin_url('admin-ajax.php');
        echo '<div id="ms-rb"><div class="ms-card"><p>Auswertung wird geladen …</p></div></div>';
        ?>
<script>
(function(){var b=document.getElementById('ms-rb');if(!b)return;var q=location.search.replace(/^\?/,'').split('&').filter(function(x){return x&&!/^(page|action|ms_pane)=/.test(x)}).join('&');
function ex(c){c.querySelectorAll('script').forEach(function(o){var n=document.createElement('script');n.text=o.textContent;o.parentNode.replaceChild(n,o);});}
window.msLz=function(k,z){if(z.dataset.busy)return;z.dataset.busy=1;fetch(<?php echo wp_json_encode($u); ?>+'?action=mini_statistik_bericht&ms_pane='+k+(q?'&'+q:''),{credentials:'same-origin'}).then(function(r){return r.text();}).then(function(h){var c=z.parentNode;c.innerHTML=h;ex(c);}).catch(function(){z.dataset.busy='';z.innerHTML='<div class="notice notice-error inline"><p>Konnte nicht geladen werden. Reiter erneut anklicken.</p></div>';});};
fetch(<?php echo wp_json_encode($u); ?>+'?action=mini_statistik_bericht'+(q?'&'+q:''),{credentials:'same-origin'}).then(function(r){return r.text();}).then(function(h){
b.innerHTML=h;ex(b);
}).catch(function(){b.innerHTML='<div class="notice notice-error inline"><p>Die Auswertung konnte nicht geladen werden. Seite neu laden.</p></div>';});})();
</script>
        <?php
    }

    /** Liefert nur die Auswertung (Antwort auf bericht_platz) */
    static function bericht_ajax() {
        if (!current_user_can('manage_options')) { status_header(403); exit; }
        $o = self::opts();
        // Heatmap liegt immer auf dieser Website: Reiter und Einzelansicht hier rechnen, auch wenn der Bericht sonst von der Zentrale kommt
        if (($_GET['ms_pane'] ?? '') === 'h' || ($_GET['ms_d'] ?? '') === 'heat') { echo self::heat_html(admin_url('admin.php?page=mini-statistik'), ['ms_d' => 'heat'] + Mini_Statistik_Drilldown::behalten(), ($_GET['ms_d'] ?? '') === 'heat') . self::sortier_js(); exit; }
        self::$settings_html = self::settings_html($o);
        if (self::stores($o)) self::report();
        elseif ($o['mode'] === 'client') echo self::remote_report();
        exit;
    }

    static function remote_report() {
        $o = self::opts();
        if ($o['hub_url'] === '' || $o['site_key'] === '') return '<div class="notice notice-warning inline"><p>Bitte in den Einstellungen die Adresse der Zentrale und das Kennwort dieser Seite eintragen.</p></div>';
        $q = [];
        foreach (['ms_pane', 'tage', 'von', 'bis', 'bots', 'vgl', 'vf', 'vb', 'sg', 'sk', 'sw', 'sd', 'sy', 'sz', 'hide', 'f_src', 'f_dev', 'f_br', 'f_os', 'f_lg', 'f_cc', 'ms_d', 'ms_v'] as $k) if (isset($_GET[$k]) && is_scalar($_GET[$k])) $q[$k] = sanitize_text_field(wp_unslash((string)$_GET[$k]));
        if (self::pure_an()) $q['pure'] = '1'; // Pure-Ansicht des Admins dieser Seite: die Zentrale rechnet dann ohne Besucherkennung
        if (!isset($q['tage']) && !isset($q['von']) && (int)$o['def_days'] !== 30) $q['tage'] = (string)(int)$o['def_days'];
        if (!empty($o['hide_tabs'])) $q['hide'] = implode(',', array_map('sanitize_key', (array)$o['hide_tabs']));
        $site = preg_replace('/^www\./', '', strtolower((string)wp_parse_url(home_url(), PHP_URL_HOST)));
        $r = wp_remote_post(trailingslashit($o['hub_url']) . '?rest_route=/mini-statistik/v1/bericht', ['timeout' => 20, 'headers' => ['Content-Type' => 'application/json'], 'body' => wp_json_encode(['s' => $site, 'k' => $o['site_key'], 'q' => $q])]);
        if (is_wp_error($r) || (int)wp_remote_retrieve_response_code($r) !== 200) return '<div class="notice notice-error inline"><p>Die Zentrale ist gerade nicht erreichbar oder das Kennwort stimmt nicht (Antwort ' . esc_html(is_wp_error($r) ? 'keine' : (string)wp_remote_retrieve_response_code($r)) . '). Die Daten liegen sicher bei der Zentrale, später noch einmal versuchen.</p></div>';
        $j = json_decode(wp_remote_retrieve_body($r), true);
        $html = is_array($j) ? (string)($j['html'] ?? '') : '';
        if ($html === '') return '<div class="notice notice-info inline"><p>Noch keine Daten für diese Seite.</p></div>';
        return str_replace(array(self::REMOTE_BASE, '<!--MS_SYS-->', '<!--MS_SETTINGS-->'), array(admin_url('admin.php?page=mini-statistik'), self::system_panel(), self::$settings_html), $html) . (isset($q['ms_pane']) ? '' : '<p class="ms-note">Diese Auswertung kommt live von der Zentrale (höchstens 1 Minute alt), hier wird nichts gespeichert.</p>');
    }

    static function admin_leiste($bar) {
        if (!current_user_can('manage_options') || self::opts()['mode'] === 'off') return;
        $bar->add_node(['id' => 'ms-statistik', 'title' => '<span class="ab-icon dashicons dashicons-chart-bar" style="font:normal 20px/1 dashicons;margin-top:2px"></span> <span class="screen-reader-text">Statistik</span>', 'href' => admin_url('admin.php?page=mini-statistik'), 'meta' => ['title' => '1AB-Test-Statistik']]);
    }

    const STILLE_MIN = 8; // ab so vielen Stunden ohne Aufruf wird überhaupt geprüft

    /** Längste ruhige Pause der Seite in den letzten 4 Wochen (Stunden), ohne die laufende Pause: so wird „nachts ist bei kleinen Seiten still“ gelernt */
    static function stille_gelernt($site) {
        global $wpdb; $t = self::table();
        $rows = $wpdb->get_col($wpdb->prepare("SELECT SUBSTR(ts,1,13) std FROM $t WHERE kind='view' AND site = %s AND ts >= %s GROUP BY std ORDER BY std", $site, gmdate('Y-m-d H:i:s', time() - 28 * 86400)));
        if (count($rows) < 20) return 0;
        $max = 0; $prev = null;
        foreach ($rows as $hr) { $x = (int)(strtotime($hr . ':00:00 UTC') / 3600); if ($prev !== null) $max = max($max, $x - $prev - 1); $prev = $x; }
        return $max;
    }

    /** Ruft die Startseite der Seite ab: 'ok' (antwortet, Zählskript im Quelltext), 'down' (Fehlerantwort), 'skript' (antwortet, aber ohne/ausgeschaltetes Zählskript), 'unklar' (Abruf der Zentrale gelingt nicht, sagt nichts über Besucher) */
    static function stille_pruefen($site) {
        $r = wp_remote_get('https://' . $site . '/', ['timeout' => 15, 'redirection' => 3, 'user-agent' => 'Mozilla/5.0 (compatible; 1AB-Statistik-Check)']);
        if (is_wp_error($r)) return ['unklar', 'kein Abruf möglich'];
        $c = (int)wp_remote_retrieve_response_code($r);
        if ($c === 403 || $c === 401 || $c === 429) return ['unklar', 'Antwort ' . $c . ' auf den Abruf der Zentrale'];
        if ($c >= 400) return ['down', 'antwortet mit Fehler ' . $c];
        $body = (string)wp_remote_retrieve_body($r);
        if (stripos($body, 'mini-statistik') === false) return ['skript', 'antwortet normal, aber das Zählskript ist im Quelltext nicht zu finden'];
        if (preg_match('/<!-- mini-statistik [\d.]+ \w+(?:\+lokal)? ([\w-]+) -->/', $body, $m) && $m[1] !== 'ok') return ['skript', 'antwortet normal, aber die Zählung ist dort ausgeschaltet (' . $m[1] . ')'];
        return ['ok', 'antwortet normal, Zählskript vorhanden'];
    }

    /** Seiten ohne Messwerte seit längerem. Erst prüfen, dann mailen: antwortet die Seite normal und zählt sie, ist die Ruhe (meist Nacht) nur ein Hinweis im Status, keine Mail. */
    static function status_stille() {
        global $wpdb; $t = self::table(); $out = []; $ruhig = [];
        foreach ($wpdb->get_results("SELECT site, MAX(ts) lt, COUNT(*) n FROM $t WHERE kind='view' AND ts >= '" . gmdate('Y-m-d H:i:s', time() - 7 * 86400) . "' GROUP BY site") as $r) {
            $h = (time() - strtotime($r->lt . ' UTC')) / 3600;
            if ((int)$r->n < 30 || $h < self::STILLE_MIN) continue;
            $hh = (int)round($h);
            [$z, $was] = self::stille_pruefen($r->site);
            if ($z === 'ok') { $ruhig[$r->site] = [$hh, time()]; continue; }
            if ($z === 'down' || $z === 'skript') { $out[] = [3, 'Seite ' . $r->site . ': seit ' . $hh . ' Stunden keine Aufrufe, und die Zentrale sieht ein Problem: Die Seite ' . $was . '.', self::TIP['stille'], 'problem']; continue; }
            $g = self::stille_gelernt($r->site); $schwelle = min(48, max(self::STILLE_MIN, $g + 3));
            if ($h >= $schwelle) $out[] = [3, 'Keine Aufrufe von ' . $r->site . ' seit ' . $hh . ' Stunden. Das kann nachts normal sein' . ($g > 0 ? ' (die Seite hatte in den letzten 4 Wochen schon Pausen von bis zu ' . $g . ' Stunden)' : '') . '; die Zentrale konnte die Seite gerade nicht selbst abrufen (' . $was . ').', 'Bei Gelegenheit die Seite kurz im Browser öffnen. Lädt sie normal, ist alles in Ordnung.', 'hinweis'];
        }
        update_option('ms_stille_ruhig', $ruhig, false);
        return $out;
    }

    /** Stündlich: Sofortwarnung bei rot (letzte 24 Stunden, mindestens 20 Messungen für Messwerte) oder fehlenden Daten; je gleichem Grund höchstens alle 24 Stunden */
    static function alarm() {
        $o = self::opts();
        if ($o['mode'] !== 'hub' || empty($o['mail_alarm'])) return;
        $st = self::status_calc(null, 1);
        $why = array_values(array_filter($st[1], fn($w) => $w[0] === 3));
        if ($st[2] < 20) $why = array_values(array_filter($why, fn($w) => !preg_match('/\((LCP|CLS|INP|TTFB)\)/', $w[1])));
        $why = array_merge($why, self::status_stille());
        if (!$why) return;
        $sent = (array)get_option('ms_alarm_sent', []); $neu = [];
        foreach ($why as $w) { $h = md5(preg_replace('/\d+/', '#', preg_replace('/, häufigst.*$/su', '', $w[1]))); if (empty($sent[$h]) || time() - (int)$sent[$h] > 86400) $neu[$h] = $w; }
        if (!$neu) return;
        foreach ($neu as $h => $w) $sent[$h] = time();
        foreach ($sent as $h => $ts) if (time() - (int)$ts > 7 * 86400) unset($sent[$h]);
        update_option('ms_alarm_sent', $sent, false);
        $site = wp_parse_url(home_url(), PHP_URL_HOST);
        $problem = false; foreach ($neu as $w) if (($w[3] ?? 'problem') === 'problem') $problem = true;
        $b = $problem ? "Sofortwarnung der 1AB-Test-Statistik:\n\n" : "Ein ruhiger Hinweis der 1AB-Test-Statistik (kein Grund zur Eile):\n\n";
        foreach ($neu as $w) $b .= '- ' . $w[1] . "\n";
        $tips = []; foreach ($neu as $w) if (!empty($w[2])) $tips[$w[2]] = 1;
        if ($tips) { $b .= "\nWas jetzt tun?\n"; foreach (array_slice(array_keys($tips), 0, 4) as $tp) $b .= '- ' . $tp . "\n"; }
        $b .= "\nDetails: " . admin_url('admin.php?page=mini-statistik') . "\n\nDiese Mail kommt je Grund höchstens einmal in 24 Stunden. Abschalten: Einstellungen der 1AB-Test-Statistik.\n";
        wp_mail(self::mail_empf(), '[' . $site . '] Statistik-' . ($problem ? 'Warnung' : 'Hinweis'), $b);
    }

    /** Datenschutz-Textbaustein zum Kopieren (Vorschlag, keine Rechtsberatung) */
    static function datenschutz_text() {
        $o = self::opts();
        $keep = (int)$o['keep_days'] > 0 ? 'Die Einzeldaten werden nach ' . (int)$o['keep_days'] . ' Tagen gelöscht.' : 'Die Einzeldaten werden zur langfristigen Auswertung gespeichert, solange sie dafür gebraucht werden.';
        $z = (int)$o['salt_days'];
        return "Reichweitenmessung und Seitenqualität (1AB-Test-Statistik)\n\n"
            . "Wir messen auf dieser Website anonym, wie sie genutzt wird und wie schnell sie lädt, um Inhalte und Technik zu verbessern. Dafür verwenden wir keine Cookies und speichern nichts auf Ihrem Gerät. Ihre IP-Adresse wird nicht gespeichert.\n\n"
            . "Was gemessen wird: aufgerufene Seite, Herkunftsseite (nur die Domain), Kampagnen-Kennzeichen aus der Adresse (utm-Angaben wie Quelle, Medium, Kampagne, Inhalt, Begriff), grobe Geräteklasse (Handy, Tablet, Computer), Browser und Betriebssystem als grobe Klasse, Sprache, Land (geschätzt aus Zeitzone und Sprache; bei Aufrufen ohne Mausbewegung, Berührung oder Scrollen zusätzlich als Ländercode aus dem Server-Kopf, ohne Speicherung der IP-Adresse und nur bis zu einem späteren Bewegungssignal), Verweildauer, Scrolltiefe, Klicks auf Links zu anderen Websites, Ladezeiten und Messwerte zur Seitenqualität (zum Beispiel Core Web Vitals), Anzahl und Art von Fehlern beim Laden der Seite sowie, ob Dunkelmodus, Querformat oder Datensparmodus eingestellt sind.\n\n"
            . "Zur Erkennung wiederkehrender Besucher wird aus Ihren technischen Angaben ein Kurzwert gebildet, der sich nach " . ($z > 1 ? $z . ' Tagen' : 'einem Tag') . " ändert und sich danach nicht mehr einer Person zuordnen lässt. " . $keep . "\n\n"
            . "Rechtsgrundlage ist unser berechtigtes Interesse an einer sicheren, schnellen und nutzerfreundlichen Website (Art. 6 Abs. 1 lit. f DSGVO). Sie können der Messung widersprechen, indem Sie in Ihrem Browser „Do Not Track“ aktivieren. Dann wird nichts über Ihren Besuch aufgezeichnet und Sie werden nicht wiedererkannt; wir halten nur anonym fest, dass es einen Aufruf einer Seite oder einen Klick auf einen Link gab (Seite, Herkunftsseite als Domain, Linkziel und die Minute, ohne IP-Adresse, Kennung, Cookie, Browser, Gerät oder Land). Einzelne Einträge werden nach 48 Stunden gelöscht, übrig bleiben reine Tageszahlen. Es wird nicht geprüft, ob jemand wiederkommt; die Einträge lassen sich keiner Person zuordnen.\n\n"
            . "Für eine Heatmap zählen wir je Seite ohne Bezug zu einer Person, wie weit gelesen wird (auch je Zwischenüberschrift), welche Produktstellen sichtbar waren und welche Links, Knöpfe und Bilder angeklickt werden.\n\n"
            . (class_exists('Mini_Statistik_Replay') && Mini_Statistik_Replay::aktiv() ? Mini_Statistik_Replay::datenschutz_absatz(!empty(Mini_Statistik_Replay::opts()['einwilligung']), (int)Mini_Statistik_Replay::opts()['tage']) . "\n\n" : "")
            . "Die Daten bleiben auf unseren eigenen Servern und werden nicht an Dritte weitergegeben.";
    }

    /** UTM-Angaben bereinigen: „Quelle|Medium|Kampagne|Inhalt|Begriff“ (ältere Seiten senden nur die ersten drei) */
    static function utm_clean($raw) {
        $raw = wp_strip_all_tags($raw);
        if (trim(str_replace('|', '', $raw)) === '') return '';
        $p = array_slice(explode('|', $raw), 0, 5);
        foreach ($p as $i => $v) $p[$i] = mb_substr(trim(preg_replace('/[^\p{L}\p{N}_.\-+ ]/u', '', $v)), 0, 40);
        while (count($p) > 3 && end($p) === '') array_pop($p); // alte Form bleibt kurz, leere Enden fallen weg
        $s = implode('|', $p);
        return trim(str_replace('|', '', $s)) === '' ? '' : mb_substr($s, 0, 160);
    }

    /** gespeicherten UTM-Wert in seine fünf Teile zerlegen */
    static function utm_teile($s) {
        return array_pad(array_slice(explode('|', (string)$s), 0, 5), 5, '');
    }

    /** Reiter „Besucher“: Kampagnen nach Quelle, Medium, Kampagne, Inhalt und Begriff, dazu Besucher und Klicks nach außen */
    static function kampagnen_report($w) {
        global $wpdb; $t = self::table();
        $rows = $wpdb->get_results("SELECT utm, site, day, visitor FROM $t WHERE kind='view' AND utm<>'' AND $w ORDER BY id DESC LIMIT 20000");
        echo '<div class="ms-card ms-wide"><h2>Kampagnen <small>(Links mit utm-Angaben, z. B. aus YouTube, Pinterest, Newsletter)</small></h2>';
        if (!$rows) {
            echo '<p class="ms-note">Im gewählten Zeitraum kam niemand über einen Link mit utm-Angaben. Solche Links baust du im Reiter „Einstellungen“ unter „Kampagnen-Links bauen“.</p></div>';
            return;
        }
        $kombi = []; $dim = [[], [], [], [], []]; $vis = [];
        foreach ($rows as $r) {
            $tl = self::utm_teile($r->utm); $k = implode('|', $tl);
            $vk = $r->site . '|' . $r->day . '|' . $r->visitor;
            if (!isset($kombi[$k])) $kombi[$k] = ['v' => 0, 'b' => [], 'tl' => $tl];
            $kombi[$k]['v']++; $kombi[$k]['b'][$vk] = 1;
            foreach ($tl as $i => $x) if ($x !== '') $dim[$i][$x] = ($dim[$i][$x] ?? 0) + 1;
            if (preg_match('/^[a-f0-9]{16}$/', $r->visitor)) $vis[$r->visitor] = 1;
        }
        // Klicks nach außen derselben Besucher am selben Tag
        $kl = [];
        foreach (array_chunk(array_keys($vis), 400) as $ch) {
            $in = "'" . implode("','", $ch) . "'";
            foreach ($wpdb->get_results("SELECT site, day, visitor, COUNT(*) n FROM $t WHERE kind='click' AND visitor IN ($in) AND $w GROUP BY site, day, visitor") as $c) $kl[$c->site . '|' . $c->day . '|' . $c->visitor] = (int)$c->n;
        }
        uasort($kombi, function ($a, $b) { return $b['v'] <=> $a['v']; });
        $leer = '<span class="ms-note">–</span>';
        echo '<table class="ms-tbl"><thead><tr><th>Quelle</th><th>Medium</th><th>Kampagne</th><th>Inhalt</th><th>Begriff</th><th class="num">Aufrufe</th><th class="num">Besucher</th><th class="num">Klicks nach außen</th></tr></thead><tbody>';
        foreach (array_slice($kombi, 0, 30, true) as $k) {
            $nk = 0; foreach ($k['b'] as $vk => $_) $nk += $kl[$vk] ?? 0;
            echo '<tr>';
            foreach ($k['tl'] as $x) echo '<td>' . ($x !== '' ? esc_html($x) : $leer) . '</td>';
            echo '<td class="num">' . (int)$k['v'] . '</td><td class="num">' . count($k['b']) . '</td><td class="num">' . (int)$nk . '</td></tr>';
        }
        echo '</tbody></table>';
        if (count($kombi) > 30) echo '<p class="ms-note">Gezeigt werden die 30 häufigsten von ' . count($kombi) . ' Kombinationen.</p>';
        echo '<p class="ms-note">Klicks nach außen: Klicks auf Amazon-, eBay- und andere Links, die dieselben Besucher am selben Tag gemacht haben. Ein „–“ heißt: Diese Angabe stand nicht im Link (ältere Messungen kennen nur Quelle, Medium und Kampagne).</p></div>';
        $nm = ['Kampagne: Quelle (utm_source)', 'Kampagne: Medium (utm_medium)', 'Kampagne: Name (utm_campaign)', 'Kampagne: Inhalt (utm_content)', 'Kampagne: Begriff (utm_term)'];
        echo '<div class="ms-grid">';
        foreach ($dim as $i => $vals) {
            if ($i > 2 && !$vals) continue;
            arsort($vals); $b = []; foreach (array_slice($vals, 0, 12, true) as $x => $n) $b[] = [(string)$x, $n];
            self::bars($nm[$i], $b);
        }
        echo '</div>';
    }

    /** Einstellungen: Kampagnen-Links mit utm-Angaben bauen, mit fertigen und eigenen Vorlagen */
    static function utm_baukasten_html() {
        $fest = [
            ['name' => 'YouTube – Videobeschreibung', 'source' => 'youtube', 'medium' => 'video', 'campaign' => '', 'content' => '', 'term' => ''],
            ['name' => 'YouTube – angepinnter Kommentar', 'source' => 'youtube', 'medium' => 'kommentar', 'campaign' => '', 'content' => '', 'term' => ''],
            ['name' => 'YouTube – Kanalseite / Info', 'source' => 'youtube', 'medium' => 'kanal', 'campaign' => '', 'content' => '', 'term' => ''],
            ['name' => 'YouTube – Shorts', 'source' => 'youtube', 'medium' => 'shorts', 'campaign' => '', 'content' => '', 'term' => ''],
            ['name' => 'Pinterest – Pin', 'source' => 'pinterest', 'medium' => 'social', 'campaign' => '', 'content' => '', 'term' => ''],
            ['name' => 'Facebook – Beitrag', 'source' => 'facebook', 'medium' => 'social', 'campaign' => '', 'content' => '', 'term' => ''],
            ['name' => 'Instagram – Link in der Bio', 'source' => 'instagram', 'medium' => 'bio', 'campaign' => '', 'content' => '', 'term' => ''],
            ['name' => 'Newsletter / E-Mail', 'source' => 'newsletter', 'medium' => 'email', 'campaign' => '', 'content' => '', 'term' => ''],
            ['name' => 'QR-Code (Flyer, Aufkleber)', 'source' => 'qr', 'medium' => 'offline', 'campaign' => '', 'content' => '', 'term' => ''],
            ['name' => 'Andere eigene Webseite', 'source' => 'eigene-seite', 'medium' => 'verweis', 'campaign' => '', 'content' => '', 'term' => ''],
        ];
        $eigen = (array)get_option('ms_utm_vorlagen', []);
        $nach = isset($_POST['ms_utm_vorlage']) && $_POST['ms_utm_vorlage'] === 'save'; // nach dem Speichern bleiben die Felder gefüllt
        $ziele = [home_url('/')];
        foreach (get_posts(['post_type' => ['post', 'page'], 'post_status' => 'publish', 'numberposts' => 60, 'orderby' => 'modified']) as $pp) $ziele[] = get_permalink($pp);
        ob_start();
        echo '<div class="ms-card" id="ms-utm"><h2>Kampagnen-Links bauen <small>(utm-Angaben für YouTube, Pinterest, Newsletter …)</small></h2>';
        echo '<p class="description">Hängt Kennzeichen an einen Link zu dieser Seite. Wer darüber kommt, erscheint im Reiter „Besucher“ unter „Kampagnen“, getrennt nach Quelle, Medium, Kampagne, Inhalt und Begriff, mit Besuchern und Klicks auf Amazon, eBay und Co. Für die Besucher ändert sich nichts.</p>';
        echo '<form method="post">'; wp_nonce_field('ms_utm');
        echo '<p><label>Vorlage: <select id="ms-utm-vl"><option value="">– frei eingeben –</option><optgroup label="Fertige Vorlagen">';
        foreach ($fest as $i => $v) echo '<option value="f' . $i . '">' . esc_html($v['name']) . '</option>';
        echo '</optgroup>';
        if ($eigen) { echo '<optgroup label="Eigene Vorlagen">'; foreach ($eigen as $i => $v) echo '<option value="e' . $i . '">' . esc_html((string)($v['name'] ?? '')) . '</option>'; echo '</optgroup>'; }
        echo '</select></label></p>';
        echo '<table class="form-table">';
        echo '<tr><th><label for="ms-utm-url">Ziel (Seite oder Artikel)</label></th><td><input type="url" class="large-text" id="ms-utm-url" name="utm_url" list="ms-utm-ziele" value="' . esc_attr(home_url('/')) . '"><datalist id="ms-utm-ziele">';
        foreach (array_unique($ziele) as $z) echo '<option value="' . esc_attr($z) . '">';
        echo '</datalist><p class="description">Adresse einfügen oder tippen, die letzten Artikel werden vorgeschlagen.</p></td></tr>';
        $f = [
            'source' => ['Quelle', 'utm_source', 'Woher kommt der Besucher? z. B. youtube, pinterest, newsletter (Pflicht)'],
            'medium' => ['Medium', 'utm_medium', 'Welche Art Link? z. B. video, kommentar, social, email'],
            'campaign' => ['Kampagne', 'utm_campaign', 'Wofür? z. B. schnecken-fruehling-2027, kanal-allgemein'],
            'content' => ['Inhalt', 'utm_content', 'Welches Video oder welcher Link genau? z. B. bierfalle-video, link-oben, link-unten'],
            'term' => ['Begriff', 'utm_term', 'Freies Stichwort oder Variante, z. B. variante-b, nacktschnecken'],
        ];
        foreach ($f as $k => $d) echo '<tr><th><label for="ms-utm-' . $k . '">' . esc_html($d[0]) . ' <code>' . $d[1] . '</code></label></th><td><input type="text" class="regular-text ms-utm-f" id="ms-utm-' . $k . '" name="utm_' . $k . '" data-p="' . $d[1] . '" maxlength="40" value="' . esc_attr($nach ? sanitize_text_field(wp_unslash($_POST['utm_' . $k] ?? '')) : '') . '"><p class="description">' . esc_html($d[2]) . '</p></td></tr>';
        echo '<tr><th>Schreibweise</th><td><label><input type="checkbox" id="ms-utm-norm" checked> vereinheitlichen (klein, Bindestriche statt Leerzeichen, ä → ae)</label><p class="description">Hilft, dass „YouTube“ und „youtube“ nicht als zwei Quellen gezählt werden.</p></td></tr>';
        echo '<tr><th>Fertiger Link</th><td><input type="text" readonly class="large-text code" id="ms-utm-out" onclick="this.select()"><p><button type="button" class="button button-primary" id="ms-utm-copy">Link kopieren</button> <a class="button" id="ms-utm-test" href="#" target="_blank" rel="noopener">Link testen</a> <span class="ms-note" id="ms-utm-hint"></span></p></td></tr>';
        echo '<tr><th><label for="ms-utm-name">Als Vorlage speichern</label></th><td><input type="text" class="regular-text" id="ms-utm-name" name="utm_name" maxlength="60" placeholder="z. B. YouTube Schnecken-Kanal"> <button class="button" name="ms_utm_vorlage" value="save">Vorlage speichern</button><p class="description">Speichert alle Felder oben unter diesem Namen (gleicher Name überschreibt).</p></td></tr>';
        echo '</table>';
        if ($eigen) {
            echo '<p><b>Eigene Vorlagen:</b></p><ul style="margin-top:0">';
            foreach ($eigen as $i => $v) {
                $tl = array_filter([$v['source'] ?? '', $v['medium'] ?? '', $v['campaign'] ?? '', $v['content'] ?? '', $v['term'] ?? ''], 'strlen');
                echo '<li>' . esc_html((string)($v['name'] ?? '')) . ' <span class="ms-note">(' . esc_html(implode(' / ', $tl)) . ')</span> <button class="button-link" style="color:#b32d2e" name="ms_utm_vorlage" value="del:' . (int)$i . '" onclick="return confirm(\'Vorlage löschen?\')">löschen</button></li>';
            }
            echo '</ul>';
        }
        echo '</form></div>';
        $vl = []; foreach ($fest as $i => $v) $vl['f' . $i] = $v; foreach ($eigen as $i => $v) $vl['e' . $i] = $v;
        echo '<script>(function(){var V=' . wp_json_encode($vl) . ',$=function(i){return document.getElementById(i);},ks=["source","medium","campaign","content","term"];if(!$("ms-utm-out"))return;
function nz(x){if(!$("ms-utm-norm").checked)return x.trim();return x.trim().toLowerCase().replace(/ä/g,"ae").replace(/ö/g,"oe").replace(/ü/g,"ue").replace(/ß/g,"ss").replace(/[^a-z0-9_.+\-]+/g,"-").replace(/-+/g,"-").replace(/^-|-$/g,"");}
function bau(){var u=$("ms-utm-url").value.trim(),h=$("ms-utm-hint"),out=$("ms-utm-out");if(!u){out.value="";h.textContent="Bitte ein Ziel eintragen.";return;}var a;try{a=new URL(u);}catch(e){out.value="";h.textContent="Die Zieladresse ist nicht vollständig (mit https:// beginnen).";return;}
ks.forEach(function(k){a.searchParams.delete("utm_"+k);var v=nz($("ms-utm-"+k).value);if(v)a.searchParams.set("utm_"+k,v);});out.value=a.toString();$("ms-utm-test").href=a.toString();
h.textContent=nz($("ms-utm-source").value)?(a.host!==location.host?"Hinweis: Das Ziel liegt auf "+a.host+". Gezählt wird dort, wenn die Statistik dort läuft.":""):"Tipp: Mindestens die Quelle eintragen, sonst wird der Link nicht als Kampagne gezählt.";}
$("ms-utm-vl").addEventListener("change",function(){var v=V[this.value];if(!v)return;ks.forEach(function(k){$("ms-utm-"+k).value=v[k]||"";});if(v.url)$("ms-utm-url").value=v.url;if(this.value.charAt(0)==="e")$("ms-utm-name").value=v.name||"";bau();var c=$("ms-utm-campaign");if(!c.value)c.focus();});
document.querySelectorAll("#ms-utm input").forEach(function(i){i.addEventListener("input",bau);i.addEventListener("change",bau);});
$("ms-utm-copy").addEventListener("click",function(){var o=$("ms-utm-out"),b=this;if(!o.value)return;o.select();try{navigator.clipboard.writeText(o.value);}catch(e){document.execCommand("copy");}b.textContent="Kopiert ✓";setTimeout(function(){b.textContent="Link kopieren";},1600);});
bau();})();</script>';
        return ob_get_clean();
    }

    static function visitors_report($w) {
        global $wpdb; $t = self::table();
        $group = function ($col, $nm = null, $lim = 12) use ($wpdb, $t, $w) {
            $o = [];
            foreach ($wpdb->get_results("SELECT $col a, COUNT(*) n FROM $t WHERE kind='view' AND $w GROUP BY $col ORDER BY n DESC LIMIT 60") as $r) { $k = $nm ? $nm($r->a) : ($r->a !== '' ? $r->a : 'unbekannt'); $o[$k] = ($o[$k] ?? 0) + (int)$r->n; }
            arsort($o); $r2 = []; foreach (array_slice($o, 0, $lim, true) as $k => $v) $r2[] = [$k, $v]; return $r2;
        };
        ob_start();
        self::kampagnen_report($w);
        echo '<div class="ms-grid">';
        self::bars('Herkunft genau', $group('ref', fn($a) => self::ref_name($a), 15));
        self::bars('Browser', $group('br'));
        self::bars('Betriebssystem', $group('os'));
        $wbn = [0 => 'unbekannt', 1 => 'unter 400 px (kleines Handy)', 2 => '400 bis 599 px (Handy)', 3 => '600 bis 767 px (großes Handy, kleines Tablet)', 4 => '768 bis 1023 px (Tablet)', 5 => '1024 bis 1279 px (Laptop klein)', 6 => '1280 bis 1535 px (Laptop/Desktop)', 7 => '1536 px und mehr (großer Bildschirm)'];
        self::bars('Bildschirmklasse (Fensterbreite)', $group('wb', fn($a) => $wbn[(int)$a] ?? 'unbekannt'));
        self::bars('Sprache des Browsers', $group('lg', fn($a) => $a === '' ? 'unbekannt' : (['de' => 'Deutsch', 'en' => 'Englisch', 'fr' => 'Französisch', 'es' => 'Spanisch', 'it' => 'Italienisch', 'nl' => 'Niederländisch', 'pt' => 'Portugiesisch', 'pl' => 'Polnisch', 'ru' => 'Russisch', 'tr' => 'Türkisch'][$a] ?? $a)));
        echo '</div>';
        // Wochentag und Uhrzeit (Ortszeit der Seite)
        $off = function_exists('wp_timezone') ? (int)round(wp_timezone()->getOffset(new DateTime('now')) / 3600) : 0;
        $dow = array_fill(1, 7, 0); $hr = array_fill(0, 24, 0);
        foreach ($wpdb->get_results("SELECT DAYOFWEEK(DATE_ADD(ts, INTERVAL $off HOUR)) d, HOUR(DATE_ADD(ts, INTERVAL $off HOUR)) h, COUNT(*) n FROM $t WHERE kind='view' AND $w GROUP BY d, h") as $r) { $dow[(int)$r->d] += (int)$r->n; $hr[(int)$r->h] += (int)$r->n; }
        $dn = [2 => 'Montag', 3 => 'Dienstag', 4 => 'Mittwoch', 5 => 'Donnerstag', 6 => 'Freitag', 7 => 'Samstag', 1 => 'Sonntag'];
        $rows = []; foreach ($dn as $k => $n) $rows[] = [$n, $dow[$k]];
        echo '<div class="ms-grid">';
        self::bars('Wochentag', $rows);
        $mx = max(1, max($hr));
        echo '<div class="ms-card"><h2>Uhrzeit <small>(Ortszeit der Seite)</small></h2><svg viewBox="0 0 480 120" width="100%" role="img" aria-label="Aufrufe nach Uhrzeit">';
        foreach ($hr as $h => $n) { $bh = round(90 * $n / $mx); echo '<rect x="' . ($h * 20 + 2) . '" y="' . (100 - $bh) . '" width="16" height="' . max($bh, 1) . '" rx="2" fill="#2271b1"><title>' . $h . ' Uhr: ' . $n . ' Aufrufe</title></rect>'; if ($h % 3 === 0) echo '<text x="' . ($h * 20 + 10) . '" y="116" font-size="10" text-anchor="middle" fill="#646970">' . $h . '</text>'; }
        echo '</svg></div></div>';
        // Ladezeit
        $lz = $wpdb->get_row("SELECT COUNT(*) n, AVG(NULLIF(ld,0)) ld, AVG(NULLIF(lc,0)) lc, SUM(lc BETWEEN 1 AND 2500) g, SUM(lc BETWEEN 2501 AND 4000) m, SUM(lc > 4000) b, SUM(lc>0) k FROM $t WHERE kind='time' AND (ld>0 OR lc>0) AND $w");
        echo '<div class="ms-card"><h2>Ladezeit <small>(vom Browser des Besuchers gemessen)</small></h2>';
        if (!$lz || !(int)$lz->n) echo '<p class="ms-note">Noch keine Messwerte. Sie kommen mit Besuchern, die mindestens eine Sekunde auf der Seite bleiben.</p>';
        else {
            echo '<div class="ms-kpis"><div class="ms-kpi"><b>' . ($lz->ld ? number_format_i18n($lz->ld / 1000, 1) . ' s' : '–') . '</b><span>Ø Seite fertig geladen</span></div><div class="ms-kpi"><b>' . ($lz->lc ? number_format_i18n($lz->lc / 1000, 1) . ' s' : '–') . '</b><span>Ø bis der Hauptinhalt sichtbar ist (LCP)</span></div>';
            if ((int)$lz->k) echo '<div class="ms-kpi"><b>' . round(100 * $lz->g / $lz->k) . ' %</b><span>LCP gut (bis 2,5 s)</span></div><div class="ms-kpi"><b>' . round(100 * $lz->b / $lz->k) . ' %</b><span>LCP schlecht (über 4 s)</span></div>';
            echo '</div>';
            $sl = $wpdb->get_results("SELECT site, path, COUNT(*) n, AVG(lc) lc, AVG(NULLIF(ld,0)) ld FROM $t WHERE kind='time' AND lc>0 AND $w GROUP BY site, path HAVING n >= 3 ORDER BY lc DESC LIMIT 10");
            if ($sl) { echo '<table class="ms-tbl"><thead><tr><th>Langsamste Seiten (mind. 3 Messungen)</th><th class="num">Messungen</th><th class="num">Ø LCP</th><th class="num">Ø fertig geladen</th></tr></thead><tbody>'; foreach ($sl as $r) echo '<tr><td class="ms-pgc">' . self::pg_cell($r->site . $r->path) . '</td><td class="num">' . (int)$r->n . '</td><td class="num">' . number_format_i18n($r->lc / 1000, 1) . ' s</td><td class="num">' . ($r->ld ? number_format_i18n($r->ld / 1000, 1) . ' s' : '–') . '</td></tr>'; echo '</tbody></table>'; }
            echo '<p class="ms-note">Gemessen im Browser (Navigation Timing und Largest Contentful Paint). Nicht jeder Browser liefert den LCP (Safari und Firefox teils nicht), die Werte gelten daher für die Browser, die ihn melden.</p>';
        }
        echo '</div>';
        return ob_get_clean();
    }

    static function fmt_time($s) {
        $s = (int)round($s);
        return $s < 60 ? $s . ' s' : floor($s / 60) . ' min ' . ($s % 60) . ' s';
    }

    /** Hinweiskarte: welcher Zeitraum gilt und seit wann je Seite gesammelt wird (zeigt auch zu kurze Datenlage) */
    static function zeitraum_hinweis($from, $to, $days, $sel) {
        global $wpdb;
        $t = self::table();
        $f = function ($d) { return esc_html(date_i18n('j.n.Y', strtotime($d . ' 12:00:00'))); };
        $rows = $wpdb->get_results($wpdb->prepare("SELECT site, MIN(day) von, COUNT(DISTINCT CASE WHEN day >= %s AND day <= %s THEN day END) tage FROM $t WHERE kind='view'" . ($sel ? $wpdb->prepare(' AND site = %s', $sel) : '') . ' GROUP BY site ORDER BY von LIMIT 12', $from, $to));
        $h = '<span class="ms-zr ms-note" title="Wo Pfeile oder Trends stehen, wird mit dem Zeitraum davor gleicher Länge verglichen."><b>' . ($from === $to ? $f($from) : $f($from) . ' bis ' . $f($to)) . '</b> (' . (int)$days . ' ' . ($days === 1 ? 'Tag' : 'Tage') . ')';
        if ($rows) {
            $first = $rows[0]->von; $short = [];
            foreach ($rows as $r) { $need = (int)min($days, max(0, round((strtotime($to) - max(strtotime($from), strtotime($r->von))) / 86400) + 1)); if ((int)$r->tage < $need) $short[] = $r; }
            $h .= ' · Daten seit ' . $f($first) . ' (' . ((int)round((time() - strtotime($first . ' 00:00:00 UTC')) / 86400) + 1) . ' Tage)';
            $kurz = []; foreach ($rows as $r) if ($r->von > $from) $kurz[] = esc_html($r->site) . ' erst seit ' . $f($r->von) . ' (' . (int)$r->tage . ' von ' . (int)$days . ' Tagen)';
            if ($kurz) $h .= ' · <span class="ms-kurz" title="Für diese Seiten liegen im gewählten Zeitraum nicht alle Tage vor.">nicht alle Tage da: ' . implode('; ', array_slice($kurz, 0, 3)) . (count($kurz) > 3 ? ' …' : '') . '</span>';
        } else $h .= ' · noch keine Daten im Zeitraum';
        return $h . '</span>';
    }

    /** Tabellen-Sortierung (unverändert aus 0.62.1: Einheiten wie KB/MB, ms/s und Datum werden richtig sortiert). Eigene Funktion seit 0.63, damit auch Heatmap und Einzelansichten sie nutzen. */
    static function sortier_js() {
        return '<script>(function(){var U={b:1,byte:1,bytes:1,kb:1024,mb:1048576,gb:1073741824,ms:.001,s:1,sek:1,min:60,std:3600,"std.":3600,h:3600,tg:86400,"tg.":86400,tag:86400,tage:86400,"%":1};
function v(c){if(!c)return "";if(c.hasAttribute("data-sort")){var s=c.getAttribute("data-sort"),n0=parseFloat(s);return isNaN(n0)?s.toLowerCase():n0;}
var t=c.textContent.trim().replace(/\\s+/g," ");if(!t)return "";
var m=t.match(/^(\\d{1,2})\\.(\\d{1,2})\\.(\\d{2,4})?(?: (\\d{1,2}):(\\d{2}))?/);if(m&&(m[3]||/^\\d{1,2}\\.\\d{1,2}\\.$/.test(t))){var y=m[3]?(+m[3]<100?2000+ +m[3]:+m[3]):2000;return Date.UTC(y,m[2]-1,+m[1],+(m[4]||0),+(m[5]||0))/1e3;}
var x=t.replace(/ *\\([^)]*\\)$/,"").replace(/ +(schlecht|gut|ok|verbesserungswürdig)$/i,""),re=/^(-?\\d[\\d.]*(?:,\\d+)?) ?(kb|mb|gb|bytes|byte|b|ms|sek|s|min|std\\.?|h|tage|tag|tg\\.?|%)?(?: |$)/i,sum=0,hit=0,r;
while(x&&(r=x.match(re))){var n=parseFloat(r[1].replace(/\\./g,"").replace(",","."));sum+=n*(r[2]?U[r[2].toLowerCase()]:1);hit++;x=x.slice(r[0].length);if(!r[2])break;}
if(hit&&!x)return sum;return t.toLowerCase();}
document.querySelectorAll(".ms-tbl").forEach(function(tb){var b=tb.tBodies[0];if(!b||b.rows.length<2||tb.dataset.s)return;tb.dataset.s="1";tb.querySelectorAll("th").forEach(function(th,i){if(!th.textContent.trim())return;th.style.cursor="pointer";th.title="Zum Sortieren klicken";th.addEventListener("click",function(){var d=th.dataset.d==="a"?-1:1;th.dataset.d=d>0?"a":"d";var r=[].slice.call(b.rows);r.sort(function(x,y){var p=v(x.cells[i]),q=v(y.cells[i]);if(typeof p==="number"&&typeof q!=="number")return -1;if(typeof q==="number"&&typeof p!=="number")return 1;if(typeof p==="string")return p.localeCompare(q,"de")*d;return (p<q?-1:p>q?1:0)*d;});r.forEach(function(x){b.appendChild(x);});});});});})();</script>';
    }

    static function report() {
        global $wpdb;
        $pane = sanitize_key((string)($_GET['ms_pane'] ?? '')); // nur dieser Reiter wird berechnet und ohne Rahmen geliefert
        if (!in_array($pane, ['b', 'c', 'q', 'm', 'x', 's', 'r'], true)) $pane = '';
        $dd = Mini_Statistik_Drilldown::anfrage(); // 0.63: Einzelansicht (Drill-down) statt der Reiter
        if ($dd) $pane = '';
        if ($pane !== '') ob_start();
        $lz = function ($k) use ($pane) { return $pane === $k ? 0 : ($pane === '' ? 1 : 2); }; // 0 = jetzt rechnen, 1 = Platzhalter, 2 = auslassen
        $ph = '<div class="ms-lazy" data-k="%s"><div class="ms-card"><p>Wird geladen …</p></div></div>';
        $t = self::table();
        self::$pure = self::$remote !== null ? !empty($_GET['pure']) : self::pure_an(); // Sende-Seiten melden die Wahl ihres Admins mit
        $pure = self::$pure;
        $sel = isset($_GET['seite']) ? sanitize_text_field(wp_unslash($_GET['seite'])) : '';
        if ($sel === '' && self::$remote === null && self::opts()['mode'] === 'client') $sel = self::own_host(); // Seite mit eigenen Daten: nur diese Seite
        $von = preg_match('/^\d{4}-\d\d-\d\d$/', (string)($_GET['von'] ?? '')) ? $_GET['von'] : '';
        $bis = preg_match('/^\d{4}-\d\d-\d\d$/', (string)($_GET['bis'] ?? '')) ? $_GET['bis'] : '';
        $to = gmdate('Y-m-d'); $custom = false; $yday = (($_GET['tage'] ?? '') === 'gestern');
        if ($von && $bis && $von <= $bis && strtotime($von) && strtotime($bis)) { $from = $von; $to = $bis; $days = (int)round((strtotime($to) - strtotime($from)) / 86400) + 1; $custom = true; }
        elseif ($yday) { $from = $to = gmdate('Y-m-d', time() - 86400); $days = 1; }
        else { $days = isset($_GET['tage']) ? max(1, min(3650, (int)$_GET['tage'])) : (self::$remote === null ? max(1, min(3650, (int)self::opts()['def_days'])) : 30); $from = gmdate('Y-m-d', time() - ($days - 1) * 86400); }
        $w = $sel ? $wpdb->prepare('day >= %s AND day <= %s AND site = %s', $from, $to, $sel) : $wpdb->prepare('day >= %s AND day <= %s', $from, $to);
        $w_all = $w; // alle Zeilen (auch Roboter): nur der Reiter Roboter nutzt das
        self::$pg_site = $sel !== '' ? $sel : (self::opts()['mode'] === 'client' ? self::own_host() : '');
        $incl = !empty($_GET['bots']); // Schalter „Roboter einbeziehen“
        $hw = $incl ? '' : self::human_where();
        // Filter (nur Übersicht, Klicks, Verhalten, Pfade, Suche, Besucher): Aufrufe mit diesen Merkmalen und alles, was dieselben Besucher an diesem Tag getan haben
        $fq = []; $fcond = '';
        foreach (['f_src', 'f_dev', 'f_br', 'f_os', 'f_lg', 'f_cc'] as $fk) { $v = sanitize_text_field(wp_unslash($_GET[$fk] ?? '')); if ($v !== '') $fq[$fk] = $v; }
        if ($pure) $fq = []; // Filter wirken über „dieselben Besucher an diesem Tag“: ohne Kennung nicht möglich
        if ($fq) {
            $fc = [];
            if (isset($fq['f_src'])) {
                $hs = []; foreach ($wpdb->get_col("SELECT DISTINCT ref FROM $t WHERE kind='view' AND $w_all") as $h) if (self::ref_kind(strtolower($h)) === $fq['f_src']) $hs[] = $wpdb->prepare('%s', $h);
                $fc[] = $hs ? 'ref IN (' . implode(',', $hs) . ')' : '1=0';
            }
            foreach (['f_dev' => 'device', 'f_br' => 'br', 'f_os' => 'os', 'f_lg' => 'lg', 'f_cc' => 'cc'] as $fk => $col) if (isset($fq[$fk])) $fc[] = $wpdb->prepare("$col = %s", $fq[$fk] === 'unbekannt' ? '' : $fq[$fk]);
            $fcond = " AND (site, day, visitor) IN (SELECT site, day, visitor FROM $t WHERE kind='view' AND $w_all" . $hw . ' AND ' . implode(' AND ', $fc) . ')';
        }
        $hw .= $fcond;
        $w = $w_all . $hw;
        // 0.67.21: Do Not Track (nur anonyme Tagessummen, deshalb weder filterbar noch einem Besucher zuzuordnen)
        $wd = $wpdb->prepare('day >= %s AND day <= %s', $from, $to) . ($sel ? $wpdb->prepare(' AND site = %s', $sel) : '');
        $dnt_an = !$fq && (bool)$wpdb->get_var('SHOW TABLES LIKE \'' . esc_sql(self::table_dnt()) . '\'');

        $sites = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT site FROM $t WHERE day >= %s AND day <= %s ORDER BY site", $from, $to));
        $base = self::$remote !== null ? self::REMOTE_BASE : admin_url('admin.php?page=mini-statistik');
        Mini_Statistik_Drilldown::$base = $base;
        if ($dd) {
            if ($dd['typ'] === 'heat') { echo '<div class="ms-card"><p class="ms-leer">Die Heatmap wird auf der jeweiligen Website selbst angezeigt (Menü „1AB-Test-Statistik → Heatmap“).</p></div>'; return; }
            echo Mini_Statistik_Drilldown::zeigen($dd, ['w_all' => $w_all, 'hw' => $hw, 'from' => $from, 'to' => $to, 'pure' => $pure]) . self::sortier_js();
            return;
        }
        ob_start(); // Kopfbereich (Zeitraum, Pure, Filter) wird gepuffert und erst unter den Reitern ausgegeben
        echo '<div class="ms-card ms-nav ms-kb"><b>Zeitraum</b> ';
        foreach (['1' => 'Heute', 'gestern' => 'Gestern', '7' => '7 Tage', '30' => '30 Tage', '90' => '90 Tage', '365' => '1 Jahr', '3650' => 'Alles'] as $n => $nl) {
            $on = !$custom && (($n === 'gestern') ? $yday : (!$yday && (int)$n === $days));
            echo '<a href="' . esc_url(add_query_arg(['tage' => $n, 'seite' => $sel, 'bots' => $incl ? 1 : null], $base)) . '">' . ($on ? '<b>' . $nl . '</b>' : $nl) . '</a>';
        }
        echo '<form method="get" style="display:inline-block;margin-right:10px"><input type="hidden" name="page" value="mini-statistik"><input type="hidden" name="seite" value="' . esc_attr($sel) . '">' . ($incl ? '<input type="hidden" name="bots" value="1">' : '') . '<input type="date" name="von" value="' . esc_attr($custom ? $from : '') . '" style="width:140px"> – <input type="date" name="bis" value="' . esc_attr($custom ? $to : '') . '" style="width:140px"> <button class="button button-small">Zeitraum</button></form>';
        echo '<form method="get" style="display:inline"><input type="hidden" name="page" value="mini-statistik"><input type="hidden" name="tage" value="' . ($yday ? 'gestern' : (int)$days) . '">' . ($incl ? '<input type="hidden" name="bots" value="1">' : '') . '' . ($custom ? '<input type="hidden" name="von" value="' . esc_attr($from) . '"><input type="hidden" name="bis" value="' . esc_attr($to) . '">' : '') . '<select name="seite" onchange="this.form.submit()"><option value="">Alle Seiten</option>';
        foreach ($sites as $s) echo '<option' . selected($sel, $s, false) . '>' . esc_html($s) . '</option>';
        echo '</select></form> <a class="button button-small" href="' . esc_url(add_query_arg(['tage' => $yday ? 'gestern' : $days, 'seite' => $sel, 'von' => $custom ? $from : null, 'bis' => $custom ? $to : null, 'bots' => $incl ? null : 1], $base)) . '">' . ($incl ? 'Nur Menschen zeigen' : 'Roboter einbeziehen') . '</a><span class="ms-note" title="' . esc_attr($incl ? 'Menschen und vermutete Roboter zusammen.' : ($pure ? 'Ohne als automatisiert erkannte Aufrufe (Menschen lassen sich in Pure nicht je Aufruf erkennen).' : 'Nur Menschen (Bewegung von Maus, Touch oder Taste erkannt).')) . '">' . ($incl ? 'mit Robotern' : 'nur Menschen') . '</span></div>';
        [$pl_sw, $pl_det] = self::pure_leiste($base);
        echo '<div class="ms-card ms-meta">' . $pl_sw . self::zeitraum_hinweis($from, $to, $days, $sel) . '</div>' . $pl_det;

        if ($pure) $fr = [
            'kpi' => self::pure_karte('Besucherfluss (Besuche, Seiten pro Besuch, Weiterklicken)', 'Ein Besuch besteht aus mehreren Aufrufen desselben Browsers. Ohne Kennung lässt sich nicht erkennen, welche Aufrufe zusammengehören.', 'Aufrufe je Seite und Herkunft (Übersicht), Ø Zeit und Scrolltiefe je Seite (Seiten im Detail).'),
            'grid' => self::pure_karte('Übergänge und typische Wege', 'Wege (Seite A → Seite B) verbinden Aufrufe desselben Besuchers.', 'Woher die Aufrufe kommen (Herkunft je Aufruf).'),
            'exit' => self::pure_karte('Wo verlassen Besucher die Seite?', 'Der Ausstieg ist der letzte Aufruf eines Besuchs, dafür braucht es die Reihenfolge der Aufrufe je Besucher.', 'Klicks auf externe Links je Seite (Reiter Klicks, „Seite / Website“), Ø Zeit und Scrolltiefe je Seite.'),
            'warn' => '',
            'ee' => self::pure_karte('Einstiegs- und Ausstiegsseiten', 'Einstieg und Ausstieg sind die erste und letzte Seite eines Besuchs.', 'Die meistaufgerufenen Seiten und die Herkunft je Aufruf.'),
        ];
        else $fr = self::flow_report($w, !$sel);

        $fopt = function ($col, $name) use ($wpdb, $t, $w_all) { return $wpdb->get_col("SELECT DISTINCT $col FROM $t WHERE kind='view' AND $col<>'' AND $w_all ORDER BY $col LIMIT 60"); };
        if ($pure) echo '<div class="ms-card ms-nav ms-pure-weg ms-kb"><b>Nur Besucher mit: …</b> <span class="ms-pill ms-pure-pill">entfällt in Pure</span> <span class="ms-note">Der Filter zeigt alles, was dieselben Besucher getan haben. Ohne Kennung lassen sich Klicks und Lesezeit keinem gefilterten Aufruf zuordnen.</span></div>';
        else {
        echo '<details class="ms-card ms-kb ms-fdet"' . ($fq ? ' open' : '') . '><summary><b>Filter</b> <span class="ms-note">Nur Besucher mit bestimmter Herkunft, Gerät, Browser …' . ($fq ? ' &nbsp;<b>aktiv: ' . esc_html(implode(', ', $fq)) . '</b>' : '') . '</span></summary><form method="get" class="ms-nav" style="margin-top:8px"><input type="hidden" name="page" value="mini-statistik"><input type="hidden" name="seite" value="' . esc_attr($sel) . '"><input type="hidden" name="tage" value="' . ($yday ? 'gestern' : (int)$days) . '">' . ($custom ? '<input type="hidden" name="von" value="' . esc_attr($from) . '"><input type="hidden" name="bis" value="' . esc_attr($to) . '">' : '') . ($incl ? '<input type="hidden" name="bots" value="1">' : '') . '';
        foreach (['f_src' => ['Herkunft', ['Suchmaschinen', 'Soziale Netze', 'KI-Assistenten', 'Andere Seiten', 'Direkt / unbekannt']], 'f_dev' => ['Gerät', ['mobil', 'tablet', 'desktop']], 'f_br' => ['Browser', $fopt('br', 'br')], 'f_os' => ['System', $fopt('os', 'os')], 'f_lg' => ['Sprache', $fopt('lg', 'lg')], 'f_cc' => ['Land', $fopt('cc', 'cc')]] as $fk => $fd) {
            echo '<select name="' . $fk . '"><option value="">' . esc_html($fd[0]) . ': alle</option>';
            foreach ($fd[1] as $ov) echo '<option value="' . esc_attr($ov) . '"' . selected($fq[$fk] ?? '', $ov, false) . '>' . esc_html($fk === 'f_cc' ? self::country_name($ov) : $ov) . '</option>';
            echo '</select> ';
        }
        echo '<button class="button button-small">Filtern</button>' . ($fq ? ' <a class="button button-small" href="' . esc_url(add_query_arg(['tage' => $yday ? 'gestern' : $days, 'seite' => $sel, 'bots' => $incl ? 1 : null], $base)) . '">Filter aufheben</a> ' : '') . '</form></details>';
        }
        $kopf = ob_get_clean();

        // Aufrufe pro Tag, je Seite farbig gestapelt
        $pal = ['#2271b1', '#d98200', '#00a32a', '#8c3fb5', '#d63638', '#0a9396', '#a0a000', '#e0457b'];
        $rows_d = $wpdb->get_results("SELECT day, site, COUNT(*) n FROM $t WHERE kind='view' AND $w GROUP BY day, site");
        $series = []; $site_tot = [];
        foreach ($rows_d as $r) {
            $key = $days > 120 ? substr($r->day, 0, 7) : $r->day;
            $series[$key][$r->site] = ($series[$key][$r->site] ?? 0) + (int)$r->n;
            $site_tot[$r->site] = ($site_tot[$r->site] ?? 0) + (int)$r->n;
        }
        if ($dnt_an) foreach ($wpdb->get_results("SELECT day, SUM(n) n FROM " . self::table_dnt() . " WHERE kind='v' AND $wd GROUP BY day") as $r) {
            $key = $days > 120 ? substr($r->day, 0, 7) : $r->day;
            $series[$key][self::DNT_NAME] = ($series[$key][self::DNT_NAME] ?? 0) + (int)$r->n;
            $site_tot[self::DNT_NAME] = ($site_tot[self::DNT_NAME] ?? 0) + (int)$r->n;
        }
        arsort($site_tot); $col = []; $ci = 0;
        foreach ($site_tot as $sn => $x_) $col[$sn] = $sn === self::DNT_NAME ? '#9aa0a6' : $pal[$ci++ % count($pal)];
        if ($days <= 120) { $full = []; for ($i = $days - 1; $i >= 0; $i--) { $d = gmdate('Y-m-d', strtotime($to) - $i * 86400); $full[$d] = $series[$d] ?? []; } $series = $full; $unit = 'Tag'; }
        else { ksort($series); $unit = 'Monat'; }
        if (!$series) $series = [gmdate('Y-m-d') => []];
        $tot = array_map('array_sum', $series);
        $max = max(1, max($tot)); $n = count($series); $bw = 1000 / $n; $lab_on = $n <= 45;
        $sec = []; $cut = function ($t) use (&$sec) { $sec[$t] = ($sec[$t] ?? '') . ob_get_clean(); ob_start(); }; ob_start();
        echo '<div class="ms-card"><h2>Aufrufe pro ' . $unit . '</h2><svg viewBox="0 0 1000 190" width="100%" role="img" aria-label="Aufrufe pro ' . $unit . ', nach Seite gestapelt">';
        echo '<line x1="0" y1="150" x2="1000" y2="150" stroke="#dcdcde"/>';
        $i = 0;
        foreach ($series as $d => $parts) {
            $x = $i * $bw; $y = 150; $tip = $d . ': ' . $tot[$d] . ' Aufrufe';
            $dn_ = $parts[self::DNT_NAME] ?? null; unset($parts[self::DNT_NAME]);
            arsort($parts);
            if ($dn_ !== null) $parts[self::DNT_NAME] = $dn_; // Do Not Track liegt immer oben auf dem Balken
            foreach ($parts as $sn => $v) $tip .= "\n" . $sn . ': ' . $v . ($sn === self::DNT_NAME && $tot[$d] > 0 ? ' (' . round(100 * $v / $tot[$d], 1) . ' % der Aufrufe)' : '');
            foreach ($parts as $sn => $v) {
                $h = 125 * $v / $max; $y -= $h;
                echo '<rect x="' . round($x + $bw * 0.12, 1) . '" y="' . round($y, 1) . '" width="' . round($bw * 0.76, 1) . '" height="' . round(max($h, 1), 1) . '" fill="' . $col[$sn] . '"><title>' . esc_html($tip) . '</title></rect>';
            }
            if ($lab_on) {
                if ($tot[$d] > 0) echo '<text x="' . round($x + $bw / 2, 1) . '" y="' . round($y - 4, 1) . '" font-size="' . ($n > 25 ? 10 : 12) . '" text-anchor="middle" fill="#1d2327">' . (int)$tot[$d] . '</text>';
                echo '<text x="' . round($x + $bw / 2, 1) . '" y="168" font-size="10" text-anchor="middle" fill="#646970">' . esc_html($days > 120 ? substr($d, 2) : substr($d, 8) . '.' . substr($d, 5, 2)) . '</text>';
            }
            $i++;
        }
        echo '<text x="0" y="186" font-size="12" fill="#646970">' . esc_html(array_key_first($series)) . '</text><text x="1000" y="186" font-size="12" text-anchor="end" fill="#646970">' . esc_html(array_key_last($series)) . '  (Spitze: ' . $max . ')</text></svg><p class="ms-note">';
        foreach ($col as $sn => $c_) echo '<span style="color:' . $c_ . '">▮</span> ' . esc_html($sn === self::DNT_NAME ? 'Do Not Track, anonym nur gezählt' : $sn) . ' (' . (int)$site_tot[$sn] . ') &nbsp; ';
        echo '</p></div>';

        // Kennzahlen
        $views = (int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE kind='view' AND $w");
        if ($pure) { $visitors = $uniq = $returners = 0; } // ohne Kennung nicht zählbar
        else {
        $visitors = (int)$wpdb->get_var("SELECT COUNT(*) FROM (SELECT DISTINCT day, visitor FROM $t WHERE kind='view' AND $w) x"); // Besucher je Tag (ein Besucher an zwei Tagen zählt zweimal)
        $uniq = (int)$wpdb->get_var("SELECT COUNT(DISTINCT visitor) FROM $t WHERE kind='view' AND $w");
        $returners = (int)$wpdb->get_var("SELECT COUNT(*) FROM (SELECT visitor FROM $t WHERE kind='view' AND $w GROUP BY visitor HAVING COUNT(DISTINCT day) > 1) x");
        }
        $tm = $wpdb->get_row("SELECT SUM(secs) s, AVG(scroll) g FROM $t WHERE kind='time' AND $w");
        $avg_time = $views ? ((int)$tm->s) / $views : 0;
        $clicks = $wpdb->get_results("SELECT site, path, target, label, item, img, pn, via, COUNT(*) n, MAX(ts) lt FROM $t WHERE kind='click' AND $w GROUP BY site, path, target, label, item, img, pn, via ORDER BY n DESC LIMIT 5000");
        // Klicks ohne Produktnummer (Kurzlinks, Suchlinks) einem Produkt mit Nummer zuordnen, wenn Bild oder Produktname auf derselben Seite übereinstimmt
        $by_img = []; $by_pn = [];
        foreach ($clicks as $c) if ($c->item !== '') {
            if ($c->img !== '') $by_img[$c->site . $c->path . '|' . $c->img] = [$c->item, $c->target];
            if ($c->pn !== '') $by_pn[$c->site . $c->path . '|' . strtolower($c->pn)] = [$c->item, $c->target];
        }
        $prod_key = function ($c, $p) use ($by_img, $by_pn) {
            $k = $c->site . $c->path; $item = $c->item; $host = $c->target;
            if ($item === '' && $c->img !== '' && isset($by_img[$k . '|' . $c->img])) [$item, $host] = $by_img[$k . '|' . $c->img];
            if ($item === '' && $c->pn !== '' && isset($by_pn[$k . '|' . strtolower($c->pn)])) [$item, $host] = $by_pn[$k . '|' . strtolower($c->pn)];
            $key = $item !== '' ? $item : ($c->img !== '' ? 'I:' . $c->img : ($c->pn !== '' ? 'N:' . strtolower($c->pn) : 'T:' . strtolower($c->label)));
            return [$p . '|' . $key . ($item === '' && $c->img === '' && $c->pn === '' ? '|' . $c->target : ''), $item, $host];
        };
        $by_partner = []; $products = []; $click_total = 0; $partner_clicks = 0; $click_by_page = []; $top_links = [];
        foreach ($clicks as $c) {
            $p = self::partner($c->target);
            $by_partner[$p] = ($by_partner[$p] ?? 0) + $c->n;
            if ($p === 'Eigene Seiten') continue;
            $click_total += $c->n;
            if ($p === 'Amazon' || $p === 'eBay') $partner_clicks += $c->n;
            $k = $c->site . $c->path; $click_by_page[$k] = ($click_by_page[$k] ?? 0) + $c->n;
            if ($p === 'Amazon' || $p === 'eBay') {
                [$pk, $item, $host] = $prod_key($c, $p);
                if (!isset($products[$pk])) $products[$pk] = ['p' => $p, 'item' => $item, 'host' => $host, 'img' => '', 'n' => 0, 'ni' => 0, 'nt' => 0, 'names' => [], 'labels' => [], 'pages' => [], 'lt' => ''];
                $q =& $products[$pk];
                if ($c->lt > $q['lt']) $q['lt'] = $c->lt;
                $q['n'] += $c->n; if ($c->via === 'img') $q['ni'] += $c->n; else $q['nt'] += $c->n;
                if ($q['img'] === '' && $c->img !== '') $q['img'] = $c->img;
                if ($c->pn !== '') $q['names'][$c->pn] = ($q['names'][$c->pn] ?? 0) + $c->n;
                if ($c->label !== '') $q['labels'][$c->label] = ($q['labels'][$c->label] ?? 0) + $c->n;
                $q['pages'][$k] = ($q['pages'][$k] ?? 0) + $c->n;
                unset($q);
            }
            $top_links[] = [$c->label !== '' ? $c->label : '(Bild/ohne Text)', $p, $c->site . $c->path, (int)$c->n, ($p === 'Amazon' || $p === 'eBay') ? $prod_key($c, $p)[0] : '', '', $c->target];
        }
        arsort($by_partner);
        foreach ($top_links as &$tl) {
            $tl[5] = ''; $tl[7] = '';
            if ($tl[4] !== '' && isset($products[$tl[4]])) {
                $pq = $products[$tl[4]]; arsort($pq['names']); $tl[5] = $pq['names'] ? array_key_first($pq['names']) : '';
                if ($pq['item'] !== '') $tl[7] = $pq['p'] === 'Amazon' ? 'https://www.amazon.de/dp/' . $pq['item'] : 'https://www.ebay.de/itm/' . $pq['item'];
            }
            if ($tl[7] === '' && $tl[1] === 'Sonstige' && preg_match('/^[a-z0-9.\-]+$/i', (string)$tl[6])) $tl[7] = 'https://' . $tl[6];
        }
        unset($tl);

        // Anteil der Besucher mit Klick (je Besucher nur einmal pro Ziel gezählt)
        $vis_click = ['Amazon' => [], 'eBay' => [], 'Sonstige' => [], 'any' => []];
        if ($pure) { // Pure: Klicks je 100 Aufrufe (ein Aufruf mit zwei Klicks zählt zweimal)
            $pn_ = ['Amazon' => 0, 'eBay' => 0, 'Sonstige' => 0, 'any' => 0];
            foreach ($by_partner as $pp => $n_) { if (isset($pn_[$pp])) $pn_[$pp] += $n_; if ($pp === 'Amazon' || $pp === 'eBay') $pn_['any'] += $n_; }
            $pct = function ($k) use ($pn_, $views) { return $views ? round(100 * $pn_[$k] / $views, 1) : 0; };
        } else {
        foreach ($wpdb->get_results("SELECT DISTINCT day, visitor, target FROM $t WHERE kind='click' AND $w LIMIT 50000") as $r) {
            $pp = self::partner($r->target);
            if ($pp === 'Eigene Seiten') continue;
            $vk = $r->day . '|' . $r->visitor; $vis_click[$pp][$vk] = 1;
            if ($pp !== 'Sonstige') $vis_click['any'][$vk] = 1;
        }
        $pct = function ($k) use ($vis_click, $visitors) { return $visitors ? round(100 * count($vis_click[$k]) / $visitors, 1) : 0; };
        }

        // Rückkehr nach Klick auf externe Links
        $ret = ['Amazon' => [], 'eBay' => [], 'Sonstige' => []]; $pret = [];
        $vis_list = []; $back_list = [];
        if (!$pure) { // Rückkehr je Klick braucht die Zuordnung Klick → späterer Aufruf desselben Besuchers
        foreach ($wpdb->get_results("SELECT site, visitor, ts FROM $t WHERE kind='view' AND $w ORDER BY ts LIMIT 60000") as $r) $vis_list[$r->site . '|' . $r->visitor][] = strtotime($r->ts . ' UTC');
        foreach ($wpdb->get_results("SELECT site, visitor, ts, secs FROM $t WHERE kind='back' AND $w ORDER BY ts LIMIT 60000") as $r) $back_list[$r->site . '|' . $r->visitor][] = [strtotime($r->ts . ' UTC'), (int)$r->secs];
        foreach ($wpdb->get_results("SELECT site, path, visitor, target, label, item, img, pn, ts FROM $t WHERE kind='click' AND $w ORDER BY ts LIMIT 30000") as $r) {
            $pp = self::partner($r->target);
            if (!isset($ret[$pp])) continue;
            $ct = strtotime($r->ts . ' UTC'); $kk = $r->site . '|' . $r->visitor; $res = ['n' => 1, 'type' => 'none', 'd' => 0];
            foreach ($back_list[$kk] ?? [] as $b) if ($b[0] >= $ct && $b[0] - $ct <= 10800) { $res['type'] = 'back'; $res['d'] = $b[1] > 0 ? $b[1] : $b[0] - $ct; break; }
            if ($res['type'] === 'none') foreach ($vis_list[$kk] ?? [] as $vt) if ($vt > $ct + 1 && $vt - $ct <= 10800) { $res['type'] = 'view'; $res['d'] = $vt - $ct; break; }
            if ($res['type'] === 'none') foreach ($vis_list[$kk] ?? [] as $vt) if ($vt - $ct > 10800) { $res['type'] = 'later'; $res['d'] = $vt - $ct; break; }
            $ret[$pp][] = $res;
            if ($pp === 'Amazon' || $pp === 'eBay') $pret[$prod_key($r, $pp)[0]][] = $res;
        }
        }
        // Vergleich mit dem Zeitraum davor (gleich lang)
        $dl = function ($cur, $prev, $gm = '') { if ($prev === null || $prev <= 0) return ''; $p = round(100 * ($cur - $prev) / $prev); return $p == 0 ? '<i class="ms-d">± 0 %' . $gm . '</i>' : '<i class="ms-d" style="color:' . ($p > 0 ? '#00a32a' : '#d63638') . '">' . ($p > 0 ? '▲ +' : '▼ ') . $p . ' %' . $gm . '</i>'; };
        $dv = $dvis = $dclk = $dtime = null;
        if ($days < 3650) {
            $vgl = in_array($_GET['vgl'] ?? '', ['monat', 'quartal', 'jahr', 'jahrwt', 'frei'], true) ? $_GET['vgl'] : 'vor';
            $vf = preg_match('/^\d{4}-\d\d-\d\d$/', (string)($_GET['vf'] ?? '')) ? $_GET['vf'] : '';
            $vb = preg_match('/^\d{4}-\d\d-\d\d$/', (string)($_GET['vb'] ?? '')) ? $_GET['vb'] : '';
            if ($vgl === 'frei' && !($vf && $vb && $vf <= $vb && strtotime($vf) && strtotime($vb))) $vgl = 'vor';
            if ($vgl === 'vor') { $pto = gmdate('Y-m-d', strtotime($from) - 86400); $pfrom = gmdate('Y-m-d', strtotime($pto) - ($days - 1) * 86400); }
            elseif ($vgl === 'frei') { $pfrom = $vf; $pto = $vb; }
            elseif ($vgl === 'jahrwt') { $pfrom = gmdate('Y-m-d', strtotime($from) - 364 * 86400); $pto = gmdate('Y-m-d', strtotime($to) - 364 * 86400); } // gleicher Wochentag: 52 Wochen zurück
            else { $mm = $vgl === 'jahr' ? 12 : ($vgl === 'quartal' ? 3 : 1); $pfrom = self::shift_month($from, $mm); $pto = self::shift_month($to, $mm); }
            $wp = ($sel ? $wpdb->prepare('day >= %s AND day <= %s AND site = %s', $pfrom, $pto, $sel) : $wpdb->prepare('day >= %s AND day <= %s', $pfrom, $pto)) . $hw;
            $dv = (int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE kind='view' AND $wp");
            $dvis = $pure ? 0 : (int)$wpdb->get_var("SELECT COUNT(*) FROM (SELECT DISTINCT day, visitor FROM $t WHERE kind='view' AND $wp) x");
            $psecs = (int)$wpdb->get_var("SELECT SUM(secs) FROM $t WHERE kind='time' AND $wp");
            $dtime = $dv ? $psecs / $dv : null;
            $dclk = 0;
            foreach ($wpdb->get_results("SELECT target, COUNT(*) n FROM $t WHERE kind='click' AND $wp GROUP BY target") as $r) { $pp_ = self::partner($r->target); if ($pp_ === 'Amazon' || $pp_ === 'eBay') $dclk += (int)$r->n; }
            // Fehlen für einen Tag (und Seite) eigene Messdaten, gilt der importierte Google-Tageswert (nur Aufrufe und Besucher); wo beide Quellen vorliegen, zählen die eigenen Daten
            $gdays = 0; $gview = 0; $gvis = 0; $gsum = 0;
            $gt = self::table_ga();
            $gw = $sel ? $wpdb->prepare('day >= %s AND day <= %s AND site = %s', $pfrom, $pto, $sel) : $wpdb->prepare('day >= %s AND day <= %s', $pfrom, $pto);
            $own = [];
            foreach ($wpdb->get_results("SELECT DISTINCT site, day FROM $t WHERE kind='view' AND $gw") as $r) $own[$r->site . '|' . $r->day] = 1;
            // Tageswerte aus der Google-Datei „Tage“ (path leer); fehlt sie für einen Tag, werden die Zeilen „Seiten je Tag“ summiert (Aufrufe genau, Nutzer nur näherungsweise)
            foreach ($wpdb->get_results("SELECT site, day, SUM(CASE WHEN path = '' THEN views ELSE 0 END) va, SUM(CASE WHEN path = '' THEN users ELSE 0 END) ua, SUM(CASE WHEN path <> '' THEN views ELSE 0 END) vb, SUM(CASE WHEN path <> '' THEN users ELSE 0 END) ub FROM $gt WHERE dim = '' AND to_day IS NULL AND $gw GROUP BY site, day") as $r) {
                if (isset($own[$r->site . '|' . $r->day])) continue;
                if ((int)$r->va > 0) { $gview += (int)$r->va; $gvis += (int)$r->ua; }
                elseif ((int)$r->vb > 0) { $gview += (int)$r->vb; $gvis += (int)$r->ub; $gsum++; }
                else continue;
                $gdays++;
            }
            if ($gdays > 0) { $dv += $gview; $dvis += $gvis; $dtime = null; $dclk = 0; }
        }
        // Roboter-Schätzung: nur für Seiten und Zeiten, ab denen sie das Signal „Bewegung“ senden (Version 0.23)
        $since_h = [];
        foreach ($wpdb->get_results("SELECT site, MIN(ts) m FROM $t WHERE kind='human' GROUP BY site") as $r_) $since_h[$r_->site] = $r_->m;
        $meas = $bots = $quiet = 0;
        if ($since_h && $pure) { // Pure: nur Summen je Seite. Aufrufe minus automatisiert gemeldete minus Bewegungssignale (eines je Aufruf) = Aufrufe ohne Bewegung
            $rdev = [];
            foreach ($since_h as $s_ => $m_) {
                $vb_ = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) n, SUM(via='bot') b FROM $t WHERE kind='view' AND site=%s AND ts >= %s", $s_, $m_) . " AND $w_all");
                $hn_ = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE kind='human' AND site=%s AND ts >= %s", $s_, $m_) . " AND $w_all");
                $meas += (int)$vb_->n; $bots += (int)$vb_->b; $quiet += max(0, (int)$vb_->n - (int)$vb_->b - $hn_);
            }
        } elseif ($since_h) {
            $hum = [];
            foreach ($wpdb->get_results("SELECT DISTINCT site, day, visitor FROM $t WHERE kind='human' AND $w_all LIMIT 60000") as $r_) $hum[$r_->site . '|' . $r_->day . '|' . $r_->visitor] = 1;
            $rdev = ['mobil' => 0, 'tablet' => 0, 'desktop' => 0, 'unbekannt' => 0];
            foreach ($wpdb->get_results("SELECT site, day, visitor, MIN(ts) m, MAX(via='bot') b, MAX(device) dv FROM $t WHERE kind='view' AND $w_all GROUP BY site, day, visitor LIMIT 60000") as $r_) {
                if (!isset($since_h[$r_->site]) || $r_->m < $since_h[$r_->site]) continue;
                $meas++;
                $dk = $r_->dv !== '' && isset($rdev[$r_->dv]) ? $r_->dv : 'unbekannt';
                if ((int)$r_->b) { $bots++; $rdev[$dk]++; }
                elseif (!isset($hum[$r_->site . '|' . $r_->day . '|' . $r_->visitor])) { $quiet++; $rdev[$dk]++; }
            }
        }
        $rob = $meas ? ($bots + $quiet) / $meas : 0;
        $gmark = !empty($gdays) ? ' <span class="ms-g" title="Vergleichswert zum Teil aus dem Google-Analytics-Import (' . (int)$gdays . ' Tage ohne eigene Messung' . (!empty($gsum) ? ', davon ' . (int)$gsum . ' aus Seiten summiert' : '') . ')">G</span>' : '';
        echo '<div class="ms-kpis">';
        if ($pure) {
            echo self::pure_kpi('Besucher (je Tag gezählt)') . self::pure_kpi('Wiederkehrer');
            foreach ([
                [number_format_i18n($views), 'Seitenaufrufe', $dl($views, $dv, $gmark)],
                [self::fmt_time($avg_time), 'Ø Verweildauer pro Aufruf', $dl($avg_time, $dtime)],
                [round((float)$tm->g) . ' %', 'Ø Scrolltiefe'],
                [number_format_i18n($partner_clicks), 'Klicks zu Amazon / eBay', $dl($partner_clicks, $dclk)],
                [number_format_i18n($pct('any'), 1), 'Klicks zu Amazon oder eBay je 100 Aufrufe (statt Anteil der Besucher)'],
            ] as $k) echo '<div class="ms-kpi"><b>' . esc_html($k[0]) . '</b><span>' . esc_html($k[1]) . '</span>' . ($k[2] ?? '') . '</div>';
            echo self::pure_kpi('Ø Verweildauer pro Besucher und Tag');
        } else
        foreach ([
            [number_format_i18n($visitors), 'Besucher (je Tag gezählt)', $dl($visitors, $dvis, $gmark)],
            [$uniq ? round(100 * $returners / $uniq) . ' %' : '–', 'Wiederkehrer (an mehr als einem Tag, innerhalb von ' . (int)self::opts()['salt_days'] . ' Tagen)'],
            [number_format_i18n($views), 'Seitenaufrufe', $dl($views, $dv, $gmark)],
            [self::fmt_time($avg_time), 'Ø Verweildauer pro Aufruf', $dl($avg_time, $dtime)],
            [self::fmt_time($visitors ? ((int)$tm->s) / $visitors : 0), 'Ø Verweildauer pro Besucher und Tag'],
            [round((float)$tm->g) . ' %', 'Ø Scrolltiefe'],
            [number_format_i18n($partner_clicks), 'Klicks zu Amazon / eBay', $dl($partner_clicks, $dclk)],
            [$pct('any') . ' %', 'Besucher mit Klick auf Amazon oder eBay'],
        ] as $k) echo '<div class="ms-kpi"><b>' . esc_html($k[0]) . '</b><span>' . esc_html($k[1]) . '</span>' . ($k[2] ?? '') . '</div>';
        echo '</div>';
        if ($dnt_an) echo self::dnt_card($wd, $views, $partner_clicks);
        ob_start(); echo '<div class="ms-kpis">';
        if ($meas >= 20) foreach ([
            [round(100 * $rob) . ' %', 'vermutlich Roboter (' . number_format_i18n($bots) . ' als automatisiert gemeldet, ' . number_format_i18n($quiet) . ' ganz ohne Maus, Touch oder Taste; gemessen an ' . number_format_i18n($meas) . ($pure ? ' Aufrufen, Schätzung aus Summen' : ' Besuchern seit Version 0.23') . ')'],
        ] as $k) echo '<div class="ms-kpi"><b>' . esc_html($k[0]) . '</b><span>' . esc_html($k[1]) . '</span>' . ($k[2] ?? '') . '</div>';
        echo '</div>';
        echo self::robot_overview($w_all, $meas, $bots, $quiet, $rdev ?? []);
        $robot_top = ob_get_clean();
        if ($meas >= 20 && !$incl && $pure) echo '<p class="ms-note">Pure: Herausgenommen sind nur die ' . number_format_i18n($bots) . ' als automatisiert gemeldeten Aufrufe. Die geschätzten ' . number_format_i18n($quiet) . ' Aufrufe ohne Bewegung (' . round(100 * $quiet / max(1, $meas)) . ' %) stecken noch in den Zahlen oben, weil sich ohne Kennung nicht sagen lässt, welche es sind.</p>';
        elseif ($meas >= 20 && !$incl) echo '<p class="ms-note">Die Zahlen oben zählen nur Menschen (' . round(100 * $rob) . ' % der Besucher wirken wie Roboter und sind herausgenommen). Alles zu den Robotern steht im Reiter „Roboter“.</p>';
        if ($dv !== null) {
            $vl = ['vor' => 'dem gleich langen Zeitraum davor', 'monat' => 'dem Vormonat', 'quartal' => 'dem Vorquartal', 'jahr' => 'dem Vorjahr', 'jahrwt' => 'dem Vorjahr (gleiche Wochentage)', 'frei' => 'dem gewählten Vergleichszeitraum'];
            $keep = array_intersect_key($_GET, array_flip(['tage', 'von', 'bis', 'seite', 'bots', 'f_src', 'f_dev', 'f_br', 'f_os', 'f_lg', 'f_cc']));
            $lk = []; foreach (['vor' => 'Zeitraum davor', 'monat' => 'Vormonat', 'quartal' => 'Vorquartal', 'jahr' => 'Vorjahr', 'jahrwt' => 'Vorjahr (gleiche Wochentage)'] as $vk => $vn) $lk[] = $vk === $vgl ? '<b>' . $vn . '</b>' : '<a href="' . esc_url(add_query_arg($keep + ['vgl' => $vk], $base)) . '">' . $vn . '</a>';
            $bq = []; $bqs = (string)parse_url($base, PHP_URL_QUERY); if ($bqs !== '') parse_str($bqs, $bq);
            $ff = '<form method="get" action="' . esc_url(strtok($base, '?')) . '" style="display:inline">';
            foreach ($bq + $keep as $hk => $hv) if (is_scalar($hv)) $ff .= '<input type="hidden" name="' . esc_attr($hk) . '" value="' . esc_attr((string)$hv) . '">';
            $ff .= '<input type="hidden" name="vgl" value="frei"><input type="date" name="vf" value="' . esc_attr($vgl === 'frei' ? $pfrom : '') . '"> bis <input type="date" name="vb" value="' . esc_attr($vgl === 'frei' ? $pto : '') . '"> <button class="button button-small">Vergleichen</button></form>';
            echo '<p class="ms-note">Pfeile: Veränderung gegenüber ' . $vl[$vgl] . ' (' . esc_html($pfrom . ' bis ' . $pto) . '). Vergleichen mit: ' . implode(' · ', $lk) . ' · eigener Zeitraum: ' . $ff . '.' . (!empty($gdays) ? ' <span class="ms-g">G</span> = ' . (int)$gdays . ' Tage des Vergleichszeitraums stammen aus dem Google-Analytics-Import (nur Aufrufe und Besucher; Verweildauer und Klicks werden dann nicht verglichen)' . (!empty($gsum) ? '. Bei ' . (int)$gsum . ' Tagen fehlt die Google-Tagesdatei, die Werte sind aus „Seiten je Tag“ summiert: Aufrufe stimmen, Besucher sind nur eine Näherung (zu hoch, weil ein Besucher auf mehreren Seiten mehrfach zählt)' : '') . '. Wo das Plugin selbst gemessen hat, gelten die eigenen Daten.' : '') . ($dv === 0 && $dvis === 0 ? ' Für diesen Vergleichszeitraum liegen weder eigene noch importierte Daten vor.' : '') . '</p>';
        }

        echo $fr['ee'];
        $cut('u');
        // Meistgeklickte Produkte
        $hidden = (array)get_option('mini_statistik_hidden', []);
        $nhid = 0;
        foreach ($hidden as $hk) if (isset($products[$hk])) { unset($products[$hk]); $nhid++; }
        uasort($products, fn($a, $b) => $b['n'] <=> $a['n']);
        $onerr = 'var f=this.dataset.f?this.dataset.f.split(\'|\'):[];if(f.length){this.src=f.shift();this.dataset.f=f.join(\'|\');}else{this.style.visibility=\'hidden\'}';
        $onload = 'if(this.naturalWidth<3){var f=this.dataset.f?this.dataset.f.split(\'|\'):[];if(f.length){this.src=f.shift();this.dataset.f=f.join(\'|\');}else{this.style.visibility=\'hidden\'}}';
        echo '<style>.ms-scroll{max-height:70vh;overflow:auto}#ms-produkte .ms-tbl thead th{position:sticky;top:0;background:#fff;z-index:2;box-shadow:0 1px 0 #dcdcde}</style><div class="ms-card" id="ms-produkte"><h2>Meistgeklickte Produkte (Amazon / eBay)</h2><p class="ms-note">Anzeigen: <select id="ms-plim"><option>10</option><option>25</option><option>50</option><option>100</option></select> Produkte · Spaltenüberschrift anklicken zum Sortieren</p><div class="ms-scroll"><table class="ms-tbl"><thead><tr><th></th><th>Produkt</th><th>Shop</th><th class="num">Klicks</th><th class="num">Bild</th><th class="num">Text</th><th class="num">kamen zurück</th><th class="num">Ø Zeit bis Rückkehr</th><th>Hauptsächlich auf</th><th>Letzter Klick</th><th></th></tr></thead><tbody>';
        foreach (array_slice($products, 0, 100, true) as $pk => $q) {
            arsort($q['names']); arsort($q['labels']); arsort($q['pages']);
            $name = $q['names'] ? array_key_first($q['names']) : ($q['labels'] ? array_key_first($q['labels']) : '(Produkt nicht erkannt)');
            $srcs = [];
            if ($q['img'] !== '') $srcs[] = $q['img'];
            if ($q['p'] === 'Amazon' && $q['item'] !== '') {
                $srcs[] = 'https://m.media-amazon.com/images/P/' . $q['item'] . '.01._SL160_.jpg';
                $srcs[] = 'https://ws-na.amazon-adsystem.com/widgets/q?_encoding=UTF8&MarketPlace=DE&ASIN=' . $q['item'] . '&ServiceVersion=20070822&ID=AsinImage&WS=1&Format=_SL160_';
                $srcs[] = 'https://images-na.ssl-images-amazon.com/images/P/' . $q['item'] . '.03._SL160_.jpg';
            }
            $thumb = $srcs
                ? '<img src="' . esc_url(array_shift($srcs)) . '" data-f="' . esc_attr(implode('|', $srcs)) . '" onerror="' . esc_attr($onerr) . '" onload="' . esc_attr($onload) . '" alt="" width="56" height="56" loading="lazy" referrerpolicy="no-referrer" style="object-fit:contain;border-radius:6px;background:#f6f7f7">'
                : '<div style="width:56px;height:56px;border-radius:6px;background:#f0f0f1;color:#a7aaad;display:flex;align-items:center;justify-content:center;font-size:11px;text-align:center">kein Bild</div>';
            $id = '';
            $unas = ($q['item'] === '' && $q['img'] === '' && !$q['names']);
            if ($unas) $thumb = '<div style="width:56px;height:56px;border-radius:6px;background:#fcf0f1;color:#d63638;display:flex;align-items:center;justify-content:center;font-size:11px;text-align:center">nicht zuordenbar</div>';
            if ($q['item'] !== '') {
                $hh = preg_match('/amzn\.|ebay\.us|link\.amazon/', $q['host']) ? ($q['p'] === 'Amazon' ? 'www.amazon.de' : 'www.ebay.de') : $q['host'];
                $href = $q['p'] === 'Amazon' ? 'https://' . $hh . '/dp/' . $q['item'] : 'https://' . $hh . '/itm/' . $q['item'];
                $id = '<a href="' . esc_url($href) . '" target="_blank" rel="noopener noreferrer">' . esc_html(($q['p'] === 'Amazon' ? 'ASIN ' : 'Artikel-Nr. ') . $q['item']) . '</a>';
            }
            $lbl = array_slice(array_keys($q['labels']), 0, 3);
            $sub = trim(($id ? $id . ' · ' : '') . ($lbl ? 'Linktext: „' . esc_html(implode('“, „', $lbl)) . '“' : ''), ' ·');
            $pr = $pret[$pk] ?? []; $rb = 0; $rd = [];
            foreach ($pr as $x) if ($x['type'] === 'back' || $x['type'] === 'view') { $rb++; $rd[] = $x['d']; }
            $back_cell = $pure ? '<span class="ms-note">entfällt</span>' : ($pr ? '<b>' . round(100 * $rb / count($pr)) . ' %</b>' : '–');
            $time_cell = $pure ? '<span class="ms-note">entfällt</span>' : ($rd ? self::fmt_time(array_sum($rd) / count($rd)) : '–');
            echo '<tr><td style="width:72px">' . $thumb . '</td><td><span class="ms-clamp" title="' . esc_attr($name) . '"><b>' . ($q['item'] !== '' ? Mini_Statistik_Drilldown::link('produkt', $q['item'], esc_html($name)) : esc_html($name)) . '</b></span>' . ($sub ? '<span class="ms-note ms-clamp ms-clamp1" title="' . esc_attr(implode(' | ', array_keys($q['labels']))) . '">' . $sub . '</span>' : '') . '</td><td><span class="ms-pill ms-p-' . esc_attr($q['p']) . '">' . esc_html($q['p']) . '</span></td><td class="num"><b>' . ($q['item'] !== '' ? Mini_Statistik_Drilldown::link('produkt', $q['item'], (string)(int)$q['n']) : (int)$q['n']) . '</b></td><td class="num">' . (int)$q['ni'] . '</td><td class="num">' . (int)$q['nt'] . '</td><td class="num">' . $back_cell . '</td><td class="num">' . $time_cell . '</td><td>' . ($unas ? '' : '<span class="ms-clamp">') . implode('<br>', array_map(function ($pg, $n_) use ($unas) { return '<a href="' . esc_url('https://' . $pg) . '" target="_blank" rel="noopener noreferrer">' . esc_html($pg) . '</a>' . ($unas ? ' (' . (int)$n_ . ')' : ''); }, array_slice(array_keys($q['pages']), 0, $unas ? 4 : 1), array_slice(array_values($q['pages']), 0, $unas ? 4 : 1))) . ($unas ? '' : '</span>') . '</td><td>' . ($q['lt'] ? esc_html(wp_date('d.m.y H:i', strtotime($q['lt'] . ' UTC'))) : '–') . '</td><td><form method="post">' . wp_nonce_field('ms_hide', '_wpnonce', true, false) . '<input type="hidden" name="pk" value="' . esc_attr($pk) . '"><button class="button button-small" name="ms_hide" value="hide" title="Aus dieser Liste ausblenden (Daten bleiben gespeichert)">ausblenden</button></form></td></tr>';
        }
        if (!$products) echo '<tr><td colspan="11">Noch keine Klicks auf Amazon oder eBay.</td></tr>';
        echo '</tbody></table></div>';
        if ($hidden) echo '<form method="post" style="margin-top:8px">' . wp_nonce_field('ms_hide', '_wpnonce', true, false) . '<button class="button button-small" name="ms_hide" value="show">Ausgeblendete Produkte wieder einblenden (' . count($hidden) . ')</button></form>';
        echo '<p class="ms-note">Zeigt bis zu 100 der meistgeklickten Produkte im gewählten Zeitraum (oben „Auswertung"). Produktname und Bild werden beim Klick aus der Seite gelesen. Text- und Kurzlinks werden dem Produkt zugeordnet, wenn auf derselben Seite Bild oder Name übereinstimmen. „Kamen zurück" = innerhalb von 3 Stunden wieder auf deiner Seite; „Ø Zeit" gilt nur für die, die zurückkamen. Bei wenigen Klicks sind die Werte nur grobe Hinweise.</p></div>';

        echo '<div class="ms-card"><h2>' . ($pure ? 'Wie oft wird auf einen ausgehenden Link geklickt? <small>(je 100 Aufrufe)</small>' : 'Welcher Anteil der Besucher klickt auf einen ausgehenden Link?') . '</h2>';
        foreach ([['Amazon', 'amz', 'Amazon'], ['eBay', 'ebay', 'eBay'], ['Sonstige', 'oth', 'andere externe Seiten'], ['any', '', $pure ? 'Amazon oder eBay' : 'Amazon oder eBay (mindestens ein Klick)']] as $b) {
            $v = $pct($b[0]);
            echo '<div class="ms-row"><span class="n">' . esc_html($b[2]) . '</span><div class="ms-bar ' . $b[1] . '"><i style="width:' . min(100, $v * 2) . '%"></i></div><span class="v">' . number_format_i18n($v, 1) . ($pure ? '' : ' %') . '</span></div>';
        }
        echo '<p class="ms-note">' . ($pure ? 'Klicks je 100 Seitenaufrufe im gewählten Zeitraum (Balken auf 50 skaliert). Ohne Kennung lässt sich nicht sagen, wie viele verschiedene Menschen geklickt haben: Wer zweimal klickt, zählt zweimal.' : 'Anteil an allen Besuchern im gewählten Zeitraum (Balken auf 50 % skaliert). Pro Besucher zählt ein Ziel nur einmal.') . '</p></div>';

        if ($pure) { // Pure: Rückkehr nur, wenn der Besucher in denselben Tab zurückkommt (die Seite meldet das selbst, ohne Kennung)
            $bk_ = $wpdb->get_col("SELECT secs FROM $t WHERE kind='back' AND secs > 0 AND $w LIMIT 60000");
            $ck_ = 0; foreach ($by_partner as $pp => $n_) if ($pp !== 'Eigene Seiten') $ck_ += $n_;
            $bk_ = array_map('intval', $bk_); sort($bk_); $m = count($bk_);
            $med = $m ? ($m % 2 ? $bk_[intdiv($m, 2)] : ($bk_[$m / 2 - 1] + $bk_[$m / 2]) / 2) : 0;
            echo '<div class="ms-card"><h2>Was passiert nach dem Klick auf einen externen Link?</h2><div class="ms-kpis">';
            foreach ([[number_format_i18n($ck_), 'Klicks auf externe Links'], [number_format_i18n($m), 'Rückkehr in denselben Tab'], [$ck_ ? round(100 * min($m, $ck_) / $ck_) . ' %' : '–', 'Anteil Rückkehr (grob, alle Ziele zusammen)'], [$m ? self::fmt_time(array_sum($bk_) / $m) : '–', 'Ø Zeit bis zur Rückkehr'], [$m ? self::fmt_time($med) : '–', 'mittlere Zeit (Median)']] as $k) echo '<div class="ms-kpi"><b>' . esc_html($k[0]) . '</b><span>' . esc_html($k[1]) . '</span></div>';
            echo '</div>';
            if ($m) {
                $bk = ['unter 30 s' => 0, '30 s bis 2 min' => 0, '2 bis 5 min' => 0, '5 bis 15 min' => 0, 'über 15 min' => 0];
                foreach ($bk_ as $d) { if ($d < 30) $bk['unter 30 s']++; elseif ($d < 120) $bk['30 s bis 2 min']++; elseif ($d < 300) $bk['2 bis 5 min']++; elseif ($d < 900) $bk['5 bis 15 min']++; else $bk['über 15 min']++; }
                $mx = max($bk); echo '<h3 style="margin:14px 0 6px;font-size:13px">Wie lange dauert es bis zur Rückkehr?</h3>';
                foreach ($bk as $l => $c) echo '<div class="ms-row"><span class="n">' . esc_html($l) . '</span><div class="ms-bar"><i style="width:' . round(100 * $c / max(1, $mx)) . '%"></i></div><span class="v">' . $c . '</span></div>';
            }
            echo '<p class="ms-note">Pure: Die Seite meldet selbst, wenn jemand nach einem Klick in denselben Tab zurückkommt, und wie lange er weg war. Es lässt sich aber nicht mehr sagen, zu welchem Ziel oder Produkt die Rückkehr gehört, und „kam später mit neuem Aufruf wieder“ entfällt ganz.</p></div>';
        } else {
        echo '<div class="ms-card"><h2>Was passiert nach dem Klick auf Amazon / eBay?</h2><table class="ms-tbl ms-fit ms-stack ms-klick"><thead><tr><th>Ziel</th><th class="num" title="Alle Klicks auf dieses Ziel im gewählten Zeitraum">Klicks</th><th class="num" title="Anteil der Klicks, nach denen der Besucher innerhalb von 3 Stunden wieder auf deiner Seite war">Kamen zurück</th><th class="num" title="Die Seite kam beim Zurückgehen sofort aus dem Speicher des Browsers (kein neuer Seitenaufruf)">davon sofort</th><th class="num" title="Der Besucher kam mit einem neuen Seitenaufruf zurück">davon neu geladen</th><th class="num" title="Neuer Besuch desselben Browsers nach mehr als 3 Stunden">später wieder</th><th class="num" title="In dieser Zeit nicht wieder gesehen">nicht zurück</th><th class="num" title="Durchschnittliche Zeit vom Klick bis zur Rückkehr">Ø Zeit</th><th class="num" title="Mittlere Zeit (Median) vom Klick bis zur Rückkehr">Median</th></tr></thead><tbody>';
        $all_d = []; $later_d = [];
        foreach ($ret as $pp => $list) {
            $n = count($list); if (!$n) continue;
            $b = $v = $l = 0; $ds = [];
            foreach ($list as $x) { if ($x['type'] === 'back') { $b++; $ds[] = $x['d']; } elseif ($x['type'] === 'view') { $v++; $ds[] = $x['d']; } elseif ($x['type'] === 'later') { $l++; $later_d[] = $x['d']; } }
            sort($ds); $m = count($ds); $all_d = array_merge($all_d, $ds);
            $med = $m ? ($m % 2 ? $ds[intdiv($m, 2)] : ($ds[$m / 2 - 1] + $ds[$m / 2]) / 2) : 0;
            echo '<tr><td class="ms-c1"><span class="ms-pill ms-p-' . esc_attr($pp) . '">' . esc_html($pp) . '</span></td><td class="num" data-l="Klicks">' . $n . '</td><td class="num" data-l="Kamen zurück"><b>' . round(100 * ($b + $v) / $n) . ' %</b></td><td class="num" data-l="davon sofort">' . $b . '</td><td class="num" data-l="davon neu geladen">' . $v . '</td><td class="num" data-l="später wieder">' . $l . '</td><td class="num" data-l="nicht zurück">' . ($n - $b - $v - $l) . '</td><td class="num" data-l="Ø Zeit">' . ($m ? self::fmt_time(array_sum($ds) / $m) : '–') . '</td><td class="num" data-l="Median">' . ($m ? self::fmt_time($med) : '–') . '</td></tr>';
        }
        if (!array_filter($ret)) echo '<tr><td colspan="9">Noch keine Klicks.</td></tr>';
        echo '</tbody></table>';
        if ($all_d) {
            $bk = ['unter 30 s' => 0, '30 s bis 2 min' => 0, '2 bis 5 min' => 0, '5 bis 15 min' => 0, 'über 15 min' => 0];
            foreach ($all_d as $d) { if ($d < 30) $bk['unter 30 s']++; elseif ($d < 120) $bk['30 s bis 2 min']++; elseif ($d < 300) $bk['2 bis 5 min']++; elseif ($d < 900) $bk['5 bis 15 min']++; else $bk['über 15 min']++; }
            $mx = max($bk); echo '<h3 style="margin:14px 0 6px;font-size:13px">Wie lange dauert es bis zur Rückkehr?</h3>';
            foreach ($bk as $l => $c) echo '<div class="ms-row"><span class="n">' . esc_html($l) . '</span><div class="ms-bar"><i style="width:' . round(100 * $c / max(1, $mx)) . '%"></i></div><span class="v">' . $c . '</span></div>';
        }
        if ($later_d) {
            $lb = ['am selben Tag später (nach über 3 Std.)' => 0, 'nach 1 bis 2 Tagen' => 0, 'nach mehr als 2 Tagen' => 0];
            foreach ($later_d as $d) { if ($d <= 86400) $lb['am selben Tag später (nach über 3 Std.)']++; elseif ($d <= 172800) $lb['nach 1 bis 2 Tagen']++; else $lb['nach mehr als 2 Tagen']++; }
            $mx = max($lb); echo '<h3 style="margin:14px 0 6px;font-size:13px">Wer später wiederkommt: nach wie langer Zeit?</h3>';
            foreach ($lb as $l2 => $c) echo '<div class="ms-row"><span class="n">' . esc_html($l2) . '</span><div class="ms-bar own"><i style="width:' . round(100 * $c / max(1, $mx)) . '%"></i></div><span class="v">' . $c . '</span></div>';
        }
        echo '<p class="ms-note">Gemessen wird die Zeit vom Klick bis zur Rückkehr auf deine Seite, nicht das Verhalten bei Amazon oder eBay selbst. „Kamen zurück" = innerhalb von 3 Stunden; davon „sofort" = die Seite kam beim Zurückgehen aus dem Speicher des Browsers, „neu geladen" = die Seite wurde neu aufgerufen (der Mauszeiger auf der Spaltenüberschrift erklärt es auch). „Später wieder" = neuer Besuch desselben Browsers, erkennbar nur innerhalb der eingestellten Wiedererkennungsdauer (' . (int)self::opts()['salt_days'] . ' Tage). „Nicht zurück" = in dieser Zeit nicht wieder gesehen. Ein anderes Gerät oder Browser wird nicht erkannt.</p></div>';
        }

        $cut('k');
        // Partner-Klicks
        $pc = []; foreach ($by_partner as $k => $v) $pc[] = [$k, (int)$v];
        echo '<div class="ms-grid">';
        self::bars('Klicks nach Ziel', $pc, ['Amazon' => 'amz', 'eBay' => 'ebay', 'Sonstige' => 'oth', 'Eigene Seiten' => 'own']);
        echo '</div>'; $cut('k'); echo '<div class="ms-grid">';
        $ref = $wpdb->get_results("SELECT COALESCE(NULLIF(ref,''),'direkt / unbekannt') a, COUNT(*) n FROM $t WHERE kind='view' AND $w GROUP BY COALESCE(NULLIF(ref,''),'direkt / unbekannt') ORDER BY n DESC LIMIT 10");
        $kinds = [];
        foreach ($wpdb->get_results("SELECT COALESCE(NULLIF(ref,''),'') a, COUNT(*) n FROM $t WHERE kind='view' AND $w GROUP BY COALESCE(NULLIF(ref,''),'')") as $r) {
            $k = self::ref_kind(strtolower($r->a));
            $kinds[$k] = ($kinds[$k] ?? 0) + (int)$r->n;
        }
        arsort($kinds);
        self::bars('Herkunft nach Art', array_map(fn($k, $v) => [$k, $v, Mini_Statistik_Drilldown::url('art', $k)], array_keys($kinds), array_values($kinds)));
        self::bars('Herkunft', array_map(fn($r) => [$r->a, (int)$r->n, Mini_Statistik_Drilldown::url('quelle', $r->a)], $ref));
        $dev = $wpdb->get_results("SELECT COALESCE(NULLIF(device,''),'unbekannt') a, COUNT(*) n FROM $t WHERE kind='view' AND $w GROUP BY COALESCE(NULLIF(device,''),'unbekannt') ORDER BY n DESC");
        $dn_ = ['desktop' => 'Computer', 'mobil' => 'Handy', 'tablet' => 'Tablet', 'unbekannt' => 'unbekannt'];
        self::bars('Geräte', array_map(fn($r) => [$dn_[$r->a] ?? $r->a, (int)$r->n, Mini_Statistik_Drilldown::url('geraet', $r->a)], $dev));
        $cty = $wpdb->get_results("SELECT cc, COUNT(*) n FROM $t WHERE kind='view' AND cc <> '' AND $w GROUP BY cc ORDER BY n DESC LIMIT 10");
        self::bars('Länder (geschätzt)', array_map(fn($r) => [trim(self::flag($r->cc) . ' ' . self::country_name($r->cc)), (int)$r->n, Mini_Statistik_Drilldown::url('land', $r->cc)], $cty));
        echo '</div>';

        $cut('u');
        // Seiten im Detail
        $pv = $wpdb->get_results("SELECT site, path, COUNT(*) v FROM $t WHERE kind='view' AND $w GROUP BY site, path ORDER BY v DESC LIMIT 25");
        $pt = []; foreach ($wpdb->get_results("SELECT site, path, SUM(secs) s, AVG(scroll) g FROM $t WHERE kind='time' AND $w GROUP BY site, path") as $r) $pt[$r->site . $r->path] = $r;
        echo '<div class="ms-card"><h2>Seiten im Detail</h2><table class="ms-tbl ms-fit ms-stack"><thead><tr><th>Seite</th><th class="num">Aufrufe</th><th class="num">Ø Zeit</th><th class="num">Scrolltiefe</th><th class="num">Klicks extern</th><th class="num">Klickrate</th></tr></thead><tbody>';
        foreach ($pv as $r) {
            $k = $r->site . $r->path; $c = $click_by_page[$k] ?? 0; $x = $pt[$k] ?? null;
            echo '<tr><td class="ms-pgc">' . self::pg_cell($k) . '</td><td class="num" data-l="Aufrufe">' . Mini_Statistik_Drilldown::link('seite', $k, (string)(int)$r->v) . '</td><td class="num" data-l="Ø Zeit">' . ($x ? self::fmt_time($x->s / $r->v) : '–') . '</td><td class="num" data-l="Scrolltiefe">' . ($x ? round($x->g) . ' %' : '–') . '</td><td class="num" data-l="Klicks extern">' . (int)$c . '</td><td class="num" data-l="Klickrate">' . round(100 * $c / $r->v) . ' %</td></tr>';
        }
        if (!$pv) echo '<tr><td colspan="6">Noch keine Daten.</td></tr>';
        echo '</tbody></table></div>';

        $cut('v');
        // Meistgeklickte Links
        usort($top_links, fn($a, $b) => $b[3] <=> $a[3]);
        echo '<div class="ms-card"><h2>Meistgeklickte Links <small><a href="#ms-produkte">→ zu den meistgeklickten Produkten</a></small></h2><p class="ms-note">Linktext, Ziel und Produkt öffnen das Ziel des Klicks (Produktseite bzw. Domain); „Auf Seite“ öffnet die Seite, auf der geklickt wurde. Bei Kurzlinks ohne erkannte Produktnummer führt nur die Seite weiter.</p><table class="ms-tbl"><thead><tr><th>Linktext</th><th>Ziel</th><th>Produkt</th><th>Auf Seite</th><th class="num">Klicks</th></tr></thead><tbody>';
        foreach (array_slice($top_links, 0, 20) as $l) {
            $lnk = function ($txt) use ($l) { return $l[7] !== '' ? '<a href="' . esc_url($l[7]) . '" target="_blank" rel="noopener noreferrer">' . esc_html($txt) . '</a>' : esc_html($txt); };
            echo '<tr><td>' . $lnk($l[0]) . '</td><td><span class="ms-pill ms-p-' . esc_attr($l[1]) . '">' . $lnk($l[1]) . '</span></td><td>' . ($l[5] !== '' ? $lnk($l[5]) : '') . '</td><td><a href="' . esc_url('https://' . $l[2]) . '" target="_blank" rel="noopener noreferrer">' . esc_html($l[2]) . '</a></td><td class="num">' . (int)$l[3] . '</td></tr>';
        }
        if (!$top_links) echo '<tr><td colspan="5">Noch keine Klicks.</td></tr>';
        echo '</tbody></table></div>';

        $cut('k');
        $sec['v'] = ($sec['v'] ?? '') . $fr['exit']; $sec['p'] = ($sec['p'] ?? '') . $fr['kpi'] . $fr['grid'] . $fr['warn'];

        self::ga_report($sel);

        $cut('u');
        // Sonstige externe Ziele
        $oth = [];
        foreach ($clicks as $c) {
            if (self::partner($c->target) !== 'Sonstige') continue;
            $o2 =& $oth[strtolower(preg_replace('/^www\./', '', $c->target))];
            if (!$o2) $o2 = ['n' => 0, 'labels' => [], 'pages' => []];
            $o2['n'] += $c->n;
            if ($c->label !== '') $o2['labels'][$c->label] = ($o2['labels'][$c->label] ?? 0) + $c->n;
            $o2['pages'][$c->site . $c->path] = ($o2['pages'][$c->site . $c->path] ?? 0) + $c->n;
            unset($o2);
        }
        uasort($oth, fn($a, $b) => $b['n'] <=> $a['n']);
        echo '<div class="ms-card"><h2>Sonstige externe Links (nicht Amazon/eBay)</h2><table class="ms-tbl"><thead><tr><th>Ziel-Domain</th><th class="num">Klicks</th><th>Linktext</th><th>Meist auf Seite</th></tr></thead><tbody>';
        foreach (array_slice($oth, 0, 30, true) as $h => $x) {
            arsort($x['labels']); arsort($x['pages']);
            echo '<tr><td>' . (preg_match('/^[a-z0-9.\-]+$/i', (string)$h) ? '<a href="' . esc_url('https://' . $h) . '" target="_blank" rel="noopener noreferrer">' . esc_html($h) . '</a>' : esc_html($h)) . '</td><td class="num"><b>' . (preg_match('/^[a-z0-9.\-]+$/i', (string)$h) ? Mini_Statistik_Drilldown::link('ziel', $h, (string)(int)$x['n']) : (int)$x['n']) . '</b></td><td>' . esc_html(implode(' · ', array_slice(array_keys($x['labels']), 0, 3))) . '</td><td><a href="' . esc_url('https://' . array_key_first($x['pages'])) . '" target="_blank" rel="noopener noreferrer">' . esc_html(array_key_first($x['pages'])) . '</a></td></tr>';
        }
        if (!$oth) echo '<tr><td colspan="4">Noch keine Klicks auf sonstige Seiten.</td></tr>';
        echo '</tbody></table></div>';

        $cut('k'); ob_end_clean();
        $tk_ = []; // 0.65: Klicks je Tag, getrennt nach Amazon, eBay und Sonstige (eigene Seiten zählen nicht)
        foreach ($wpdb->get_results("SELECT day, target, COUNT(*) n FROM $t WHERE kind='click' AND $w GROUP BY day, target") as $r_) {
            $p_ = self::partner($r_->target);
            if ($p_ === 'Eigene Seiten') continue;
            if (!isset($tk_[$r_->day])) $tk_[$r_->day] = ['Amazon' => 0, 'eBay' => 0, 'Sonstige' => 0, 'dom' => []];
            $tk_[$r_->day][$p_] += (int)$r_->n;
            if ($p_ === 'Sonstige') { $dm_ = strtolower(preg_replace('/^www\./', '', (string)$r_->target)); $tk_[$r_->day]['dom'][$dm_] = ($tk_[$r_->day]['dom'][$dm_] ?? 0) + (int)$r_->n; }
        }
        $sec['k'] = Mini_Statistik_UI::tagesklicks($tk_, $from, $to) . '<div class="ms-card"><b>Klicks nach:</b> <a href="#" class="button button-primary ms-kvb" data-v="p">Produkt</a> <a href="#" class="button ms-kvb" data-v="s">Seite / Website</a></div><div id="ms-kv-p">' . ($sec['k'] ?? '') . '</div><div id="ms-kv-s" style="display:none">' . self::clicks_by_page($w, !$sel) . '</div><script>(function(){var b=document.querySelectorAll(".ms-kvb");b.forEach(function(x){x.addEventListener("click",function(e){e.preventDefault();var v=x.dataset.v;b.forEach(function(y){y.className="button ms-kvb"+(y===x?" button-primary":"");});document.getElementById("ms-kv-p").style.display=v==="p"?"":"none";document.getElementById("ms-kv-s").style.display=v==="s"?"":"none";});});})();</script>';
        $sec['b'] = $lz('b') ? sprintf($ph, 'b') : self::visitors_report($w);
        $has_ga = (int)$wpdb->get_var("SELECT COUNT(*) FROM " . self::table_ga());
        if ($has_ga) $sec['c'] = $lz('c') ? sprintf($ph, 'c') : self::compare_report($sel, $from, $to, self::human_where(), $base, array_filter(['tage' => $yday ? 'gestern' : $days, 'von' => $custom ? $from : null, 'bis' => $custom ? $to : null, 'bots' => $incl ? 1 : null]));
        $sec['h'] = sprintf($ph, 'h'); // Heatmap: wird immer auf dieser Website nachgeladen (bericht_ajax), auch wenn der Bericht von der Zentrale kommt
        $sec['q'] = $lz('q') ? sprintf($ph, 'q') : self::quality_report($w, !$sel);
        $sec['m'] = $lz('m') ? sprintf($ph, 'm') : self::browser_report($w);
        $sec['x'] = $lz('x') ? sprintf($ph, 'x') : self::speed_report($w, ($sel ? $wpdb->prepare('site = %s', $sel) : '1=1') . $hw);
        $sec['s'] = $lz('s') ? sprintf($ph, 's') : self::search_report($w, !$sel, $pure ? $views : $visitors);
        $sec['r'] = $lz('r') ? sprintf($ph, 'r') : ($robot_top ?? '') . self::suspect_card($w_all) . self::robot_countries($w_all) . self::robot_report($w_all);
        if (self::$remote === null) { ob_start(); AB1_Weiterlesen::tab(); $sec['w'] = ($pure ? self::pure_karte('Weiterlesen & Popup (gehört nicht zu Pure)', 'Das Popup merkt sich so viele Tage lang (Standard 30), wem es schon gezeigt wurde, und die Auswertung je Variante nutzt eine eigene Kennung. Das ist Wiedererkennung und gehört deshalb in die Premium-Version. Die Einstellungen unten funktionieren unverändert.') : '') . ob_get_clean(); }
        $sortjs = self::sortier_js();
        if ($pane !== '') { ob_end_clean(); echo ($sec[$pane] ?? '') . $sortjs; return; }
        $sec['e'] = self::$remote !== null ? '<!--MS_SETTINGS-->' : self::$settings_html;
        $tabs = self::TAB_NAMES;
        if (self::$remote !== null) unset($tabs['w']);
        if (!$has_ga) unset($tabs['c']);
        if ($pure && isset($tabs['b'])) $tabs['b'] = 'Merkmale der Aufrufe';
        $hide = self::$remote !== null ? explode(',', (string)($_GET['hide'] ?? '')) : (array)self::opts()['hide_tabs']; // Sende-Seiten melden ihre Auswahl mit
        foreach ($hide as $hk_) if ($hk_ !== 'u' && $hk_ !== 'e') unset($tabs[$hk_]);
        echo '<style>.ms-pane{display:none}.ms-pane.on{display:block}.ms-tabs{padding:8px 12px;position:sticky;top:32px;z-index:5}.ms-tabs a.button{margin-right:6px}</style><div class="ms-card ms-tabs">';
        foreach ($tabs as $tk => $tn) echo '<a href="#ms-t-' . $tk . '" data-t="' . $tk . '" class="button' . ($tk === 'u' ? ' button-primary' : '') . '">' . esc_html($tn) . '</a>';
        echo '</div>';
        echo self::status_banner(self::$remote) . $kopf;
        foreach ($tabs as $tk => $tn) echo '<div class="ms-pane' . ($tk === 'u' ? ' on' : '') . '" id="ms-t-' . $tk . '">' . ($sec[$tk] ?? '') . '</div>';
        echo '<script>(function(){var a=document.querySelectorAll(".ms-tabs a"),p=document.querySelectorAll(".ms-pane");function show(k){var ok=0;a.forEach(function(x){if(x.dataset.t===k)ok=1;});if(!ok)k="u";a.forEach(function(x){x.className="button"+(x.dataset.t===k?" button-primary":"");});p.forEach(function(x){x.className="ms-pane"+(x.id==="ms-t-"+k?" on":"");});try{localStorage.setItem("ms_tab",k);}catch(e){}var el=document.getElementById("ms-t-"+k),z=el&&el.querySelector(".ms-lazy");if(z&&window.msLz)window.msLz(k,z);}
a.forEach(function(x){x.addEventListener("click",function(e){e.preventDefault();show(x.dataset.t);});});var k="u";try{k=localStorage.getItem("ms_tab")||"u";}catch(e){}' . (!empty($_GET['ms_einst']) ? 'k="e";' : '') . 'show(k);})();</script>';
        echo $sortjs;
        echo '<script>(function(){var s=document.getElementById("ms-plim"),t=document.querySelector("#ms-produkte .ms-tbl");if(!s||!t||!t.tBodies[0])return;var lim=10;try{lim=+localStorage.getItem("ms_plim")||10;}catch(e){}s.value=String(lim);if(!s.value)s.value="10";function ap(){var r=t.tBodies[0].rows,n=+s.value;for(var i=0;i<r.length;i++)r[i].style.display=i<n?"":"none";}
s.onchange=function(){try{localStorage.setItem("ms_plim",s.value);}catch(e){}ap();};t.querySelectorAll("th").forEach(function(th){th.addEventListener("click",function(){setTimeout(ap,0);});});ap();})();</script>';
        echo '<p class="ms-note">' . (self::opts()['keep_days'] > 0 ? 'Einzeldaten werden nach ' . (int)self::opts()['keep_days'] . ' Tagen gelöscht.' : 'Einzeldaten werden unbegrenzt aufbewahrt (einstellbar).') . ' IP-Adressen werden nicht gespeichert. Interne Suchbegriffe und 404-Seiten stehen im Reiter „Suche & 404“ (Suchbegriffe aus Google gibt es nur in der Google Search Console). Klicks werden nur als Zielseite (Domain), Produktnummer, Linktext und Bild-Adresse erfasst, nie mit Partner-IDs oder Query-Strings.' . ($pure ? ' Pure-Ansicht: angezeigt wird nur, was ohne jede Besucherkennung möglich wäre. Gespeichert wird im Hintergrund weiter wie bisher (Kennung ' . (int)self::opts()['salt_days'] . ' Tage).' : ' Derselbe Browser wird ' . (int)self::opts()['salt_days'] . ' Tage lang wiedererkannt, danach ändert sich die Kennung.') . '</p>';
    }
}
Mini_Statistik::init();
