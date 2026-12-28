<?php
/**
 * Tests über alle Seiten: Jede Seite gibt ihre Test-Zahlen (nur Summen) an die Zentrale heraus, wenn diese den
 * Seiten-Schlüssel mitschickt. Die Zentrale zählt zusammen und zeigt „heute“ und „gesamt“. Es wird nichts kopiert
 * und nichts gelöscht. Tests: dritter Kopf-Knopf (Bereich k3) und Amazon-Button-Test (1AB Affiliate Help).
 */
if (!defined('ABSPATH')) exit;

class Mini_Statistik_Tests {
    const K3_AB = '2026-12-29';   // Erster voller Tag; am 28.12. wurde gebaut und geprüft.
    const BUTTON = 'b7e5a002';    // wie 1AB Affiliate Help, BUTTON_ID

    public static function routen() {
        register_rest_route('mini-statistik/v1', '/tests', array('methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => array(__CLASS__, 'rest')));
    }

    public static function rest($req) {
        $o = Mini_Statistik::opts(); $key = (string) ($o['site_key'] ?? '');
        $d = json_decode($req->get_body(), true);
        if ($key === '' || !is_array($d) || !hash_equals($key, (string) ($d['k'] ?? ''))) return new WP_REST_Response(array('fehler' => 'kein Zugriff'), 403);
        $r = new WP_REST_Response(self::lokal()); $r->header('Cache-Control', 'no-store');
        return $r;
    }

    private static function plus(array &$ziel, $test, $v, $feld, $n, $heute) {
        if (!isset($ziel[$test][$v])) $ziel[$test][$v] = array();
        $ziel[$test][$v][$feld] = ($ziel[$test][$v][$feld] ?? 0) + $n;
        if ($heute) $ziel[$test][$v]['h' . $feld] = ($ziel[$test][$v]['h' . $feld] ?? 0) + $n;
    }

    /** Zahlen dieser Seite: [test][variante][i|c|s] gesamt und [hi|hc|hs] heute (UTC). */
    public static function lokal() {
        global $wpdb;
        $heute = gmdate('Y-m-d'); $out = array('k3' => array(), 'bt' => array());
        $t = $wpdb->prefix . 'ab1_wl_zaehler';
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT tag,variante,ereignis,SUM(n) n FROM $t WHERE bereich='k3' AND tag >= %s GROUP BY tag,variante,ereignis", self::K3_AB), ARRAY_A) as $r)
            self::plus($out, 'k3', $r['variante'], $r['ereignis'], (int) $r['n'], $r['tag'] === $heute);
        $ab = (array) get_option('sab_ab', array()); $start = (string) ($ab[self::BUTTON]['start'] ?? '');
        if ($start !== '') { // Button-Test läuft oder lief auf dieser Seite
            $a = $wpdb->prefix . 'sab_ab_ansicht'; $k = $wpdb->prefix . 'sab_klicks';
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT tag,var,SUM(n) n FROM $a WHERE block=%s AND tag >= %s GROUP BY tag,var", self::BUTTON, $start), ARRAY_A) as $r)
                self::plus($out, 'bt', $r['var'], 'i', (int) $r['n'], $r['tag'] === $heute);
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT DATE(ts) tag,var,COUNT(*) n FROM $k WHERE slot=%s AND ts >= %s GROUP BY DATE(ts),var", 'ab-' . self::BUTTON, $start . ' 00:00:00'), ARRAY_A) as $r)
                self::plus($out, 'bt', $r['var'], 'c', (int) $r['n'], $r['tag'] === $heute);
        }
        return $out;
    }

    /** Zentrale: alle Seiten abfragen (10 Minuten zwischengespeichert). */
    private static function alle() {
        $c = get_transient('ms_tests_alle'); if (is_array($c)) return $c;
        $ich = Mini_Statistik::own_host(); $seiten = array($ich => self::lokal());
        foreach (Mini_Statistik::allowed_sites() as $host => $key) {
            if ($host === $ich) continue;
            $a = null;
            foreach (array($host, 'www.' . $host) as $h) {
                $r = wp_remote_post('https://' . $h . '/?rest_route=/mini-statistik/v1/tests', array('timeout' => 8, 'redirection' => 0, 'headers' => array('Content-Type' => 'application/json'), 'body' => wp_json_encode(array('k' => $key))));
                if (!is_wp_error($r) && (int) wp_remote_retrieve_response_code($r) === 200) { $a = json_decode(wp_remote_retrieve_body($r), true); break; }
            }
            $seiten[$host] = is_array($a) && isset($a['k3']) ? $a : null;
        }
        set_transient('ms_tests_alle', $seiten, 10 * MINUTE_IN_SECONDS);
        return $seiten;
    }

    public static function summe(array $seiten) {
        $s = array('k3' => array(), 'bt' => array());
        foreach ($seiten as $z) foreach (array('k3', 'bt') as $test) foreach ((array) ($z[$test] ?? array()) as $v => $felder)
            foreach ((array) $felder as $f => $n) $s[$test][$v][$f] = ($s[$test][$v][$f] ?? 0) + (int) $n;
        return $s;
    }

    private static function zeilen(array $namen, array $z, $nutzung) {
        $pz = function ($c, $i) { return $i ? number_format_i18n(100 * $c / $i, 2) . ' %' : '–'; };
        $h = '';
        foreach ($namen as $v => $name) {
            $x = $z[$v] ?? array(); $i = (int) ($x['i'] ?? 0); $c = (int) ($x['c'] ?? 0);
            $h .= '<tr><td>' . esc_html($name) . '</td><td>' . (int) ($x['hi'] ?? 0) . ' / ' . (int) ($x['hc'] ?? 0) . '</td><td>' . $i . '</td><td>' . $c . '</td><td>' . $pz($c, $i) . '</td>' . ($nutzung ? '<td>' . (int) ($x['s'] ?? 0) . '</td>' : '') . '</tr>';
        }
        return $h;
    }

    /** Karte für die Zentrale; auf anderen Seiten leer. */
    public static function karte() {
        if (Mini_Statistik::opts()['mode'] !== 'hub') return '';
        $seiten = self::alle(); $s = self::summe($seiten);
        $da = array_keys(array_filter($seiten, 'is_array')); $fehlt = array_diff(array_keys($seiten), $da);
        $kopf = '<thead><tr><th>Variante</th><th>Heute: gezeigt / Klicks</th><th>Gesamt gezeigt</th><th>Gesamt Klicks</th><th>Klickrate</th>';
        $h = '<div class="ab1-karte"><h3>Tests über alle Seiten</h3><p class="d">Zusammengezählt von ' . count($da) . ' von ' . count($seiten) . ' Seiten' . ($fehlt ? ' (keine Antwort: ' . esc_html(implode(', ', $fehlt)) . ')' : '') . '. Stand höchstens 10 Minuten alt, „heute“ nach UTC.</p>';
        $h .= '<h4>Dritter Knopf im Kopf (seit 29.12.)</h4><table class="ab1-t">' . $kopf . '<th>Genutzt</th></tr></thead><tbody>' . self::zeilen(array('a' => 'Unterstützen', 'b' => 'Teilen', 'c' => 'Größere Schrift'), $s['k3'], true) . '</tbody></table>';
        $h .= '<h4>Amazon-Button-Test</h4><table class="ab1-t">' . $kopf . '</tr></thead><tbody>' . self::zeilen(array('A' => 'A Grün dezent', 'B' => 'B Grün auffällig', 'C' => 'C Orange dezent', 'D' => 'D Orange auffällig'), $s['bt'], false) . '</tbody></table>';
        return $h . '</div>';
    }
}
