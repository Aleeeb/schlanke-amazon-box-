<?php
/**
 * 1AB-Test-Statistik – Pro-Freischaltung (ab 0.64).
 *
 * Ein Plugin für alle: ohne Code läuft die normale Fassung, mit gültigem Code kommen die Pro-Funktionen dazu
 * (zurzeit: Sitzungs-Wiedergabe). Der Code wird OHNE Anfrage an einen fremden Server geprüft: er ist mit einem
 * geheimen Schlüssel (Ed25519) unterschrieben, im Plugin steht nur der öffentliche Schlüssel zum Prüfen.
 * Codes erzeugt das Werkzeug tools/pro-code.php mit dem geheimen Schlüssel (liegt NICHT im Repo).
 *
 * Code-Aufbau: 1AB-PRO-<Daten>.<Unterschrift> (Base64url). Daten (JSON): d = Domain oder "*" (alle), e = Ablaufdatum (JJJJ-MM-TT) oder "", n = Name.
 * Eintragen: Einstellungen → Pro, oder in der wp-config.php: define('MS_PRO_CODE', '1AB-PRO-...');
 */
if (!defined('ABSPATH')) exit;

class Mini_Statistik_Pro {
    const OPT = 'ms_pro_code';
    const PUB = 'sFwNUJQS14C8Dz53GSnNPkHcC1FVs76MzUgcfFqgqsE='; // öffentlicher Ed25519-Schlüssel (Base64)

    static function init() {
        add_action('admin_init', [__CLASS__, 'speichern']);
    }

    static function code() {
        if (defined('MS_PRO_CODE')) return trim((string)MS_PRO_CODE);
        return trim((string)get_option(self::OPT, ''));
    }

    static function b64d($s) { $s = strtr((string)$s, '-_', '+/'); return (string)base64_decode($s . str_repeat('=', (4 - strlen($s) % 4) % 4), true); }

    /** Prüft einen Code für eine Domain. Reine Funktion (getestet). Liefert ['ok' => bool, 'grund' => Text, 'daten' => [...]] */
    static function pruefen($code, $host, $heute = null, $pub = null) {
        $code = trim((string)$code); $pub = $pub ?? self::PUB; $heute = $heute ?? gmdate('Y-m-d');
        if ($code === '') return ['ok' => false, 'grund' => 'Kein Code eingetragen.', 'daten' => []];
        if (!preg_match('/^1AB-PRO-([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)$/', $code, $m)) return ['ok' => false, 'grund' => 'Der Code hat nicht das richtige Format.', 'daten' => []];
        $roh = self::b64d($m[1]); $sig = self::b64d($m[2]); $pk = base64_decode((string)$pub, true);
        if (!function_exists('sodium_crypto_sign_verify_detached') || strlen((string)$pk) !== 32 || strlen($sig) !== 64) return ['ok' => false, 'grund' => 'Der Code kann auf diesem Server nicht geprüft werden.', 'daten' => []];
        try { $ok = sodium_crypto_sign_verify_detached($sig, $roh, $pk); } catch (\Throwable $e) { $ok = false; }
        if (!$ok) return ['ok' => false, 'grund' => 'Der Code ist ungültig.', 'daten' => []];
        $d = json_decode($roh, true);
        if (!is_array($d)) return ['ok' => false, 'grund' => 'Der Code ist ungültig.', 'daten' => []];
        $host = preg_replace('/^www\./', '', strtolower((string)$host)); $dom = preg_replace('/^www\./', '', strtolower((string)($d['d'] ?? '')));
        if ($dom !== '*' && $dom !== $host && !($dom !== '' && substr($host, -strlen($dom) - 1) === '.' . $dom)) return ['ok' => false, 'grund' => 'Der Code gilt für ' . $dom . ', nicht für diese Website.', 'daten' => $d];
        if (!empty($d['e']) && (string)$d['e'] < $heute) return ['ok' => false, 'grund' => 'Der Code ist am ' . $d['e'] . ' abgelaufen.', 'daten' => $d];
        return ['ok' => true, 'grund' => 'Pro ist freigeschaltet' . (!empty($d['n']) ? ' für ' . $d['n'] : '') . ($dom === '*' ? ' (alle Websites)' : ' (' . $dom . ')') . (!empty($d['e']) ? ', gültig bis ' . $d['e'] : '') . '.', 'daten' => $d];
    }

    /** Ist Pro auf dieser Website aktiv? (einmal je Anfrage gerechnet) */
    static function an() {
        static $an = null;
        if ($an === null) $an = (bool)self::pruefen(self::code(), (string)wp_parse_url(home_url(), PHP_URL_HOST))['ok'];
        return (bool)apply_filters('ms_pro_an', $an);
    }

    static function speichern() {
        if (!isset($_POST['ms_pro_save']) || !current_user_can('manage_options') || !check_admin_referer('ms_pro')) return;
        update_option(self::OPT, preg_replace('/[^A-Za-z0-9_.\-]/', '', (string)wp_unslash($_POST['ms_pro_code'] ?? '')), false);
        if (class_exists('Mini_Statistik_Replay')) Mini_Statistik_Replay::einstellungen_speichern();
    }

    /** Karte „Pro“ in den Einstellungen */
    static function karte() {
        $p = self::pruefen(self::code(), (string)wp_parse_url(home_url(), PHP_URL_HOST));
        $h = '<div class="ms-card" id="ms-pro"><h2>Pro <small>(' . ($p['ok'] ? '<span style="color:#1a7f37">aktiv</span>' : 'nicht aktiv') . ')</small></h2><form method="post">' . wp_nonce_field('ms_pro', '_wpnonce', true, false);
        $h .= '<p>' . esc_html($p['grund']) . '</p>';
        if (defined('MS_PRO_CODE')) $h .= '<p class="ms-note">Der Code steht in der wp-config.php (MS_PRO_CODE) und lässt sich hier nicht ändern.</p>';
        else $h .= '<p><input type="text" class="regular-text" name="ms_pro_code" value="' . esc_attr(self::code()) . '" placeholder="1AB-PRO-…" autocomplete="off" spellcheck="false" style="width:100%;max-width:640px;font-family:monospace"></p>';
        $h .= '<p class="ms-note">Pro enthält zurzeit die Sitzungs-Wiedergabe. Alle anderen Funktionen (auch Heatmap, Lesetiefe je Überschrift, Produktstellen, tote und Frust-Klicks) gibt es ohne Code. Geprüft wird nur hier auf dem Server, ohne Verbindung nach außen.</p>';
        if (class_exists('Mini_Statistik_Replay')) $h .= Mini_Statistik_Replay::einstellungen_html($p['ok']);
        return $h . '<p><button class="button button-primary" name="ms_pro_save" value="1">Speichern</button></p></form></div>';
    }
}
