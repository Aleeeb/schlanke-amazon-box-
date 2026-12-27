<?php
/**
 * 1AB Affiliate Help: eBay-Anbindung (ab 0.99.31).
 *
 * Wird nur geladen, wenn ein [amz_ebay_karte] auf der Seite steht, im Reiter „eBay“ oder im Tages-Cron: Seiten ohne eBay-Karte zahlen nichts.
 * Beim Seitenaufruf gibt es KEINEN Aufruf bei eBay: die Karte liest nur den gespeicherten Eintrag (Option sab_ebay_karten).
 * Aufgefrischt wird im Hintergrund (Cron, höchstens alle 12 Stunden): eBay-Lizenz § 8.1.3 – Angebotsdaten höchstens 6 Stunden, sonstige Inhalte höchstens 24 Stunden alt.
 * Darum: kein Preis und keine Verfügbarkeit auf der Karte. Ist der Eintrag älter als 24 Stunden oder das Angebot beendet, zeigt die Karte nur Titel und eBay-Suchlink, ohne Bild.
 * Bilder werden von eBay geladen (nicht gespeichert); dafür steht ein Satz in der Datenschutzerklärung (siehe datenschutz_satz()).
 */
if (!defined('ABSPATH')) { exit; }

class SAB_Ebay {
    const OPT_KARTEN = 'sab_ebay_karten';
    const MAX_ALTER  = 86400;   // Sekunden: älter als 24 Stunden wird nicht mehr mit Bild gezeigt
    const FRISCH     = 43200;   // Sekunden: der Cron erneuert Einträge, die älter als 12 Stunden sind
    const API        = 'https://api.ebay.com';
    /** Rotation-IDs (mkrid) der eBay-Partner-Links je Marktplatz. Bitte einmal gegen den Link-Generator im Partnernetzwerk prüfen. */
    const MKRID = ['EBAY_DE' => '707-53477-19255-0', 'EBAY_ES' => '1185-53479-19255-0', 'EBAY_FR' => '709-53476-19255-0', 'EBAY_IT' => '724-53478-19255-0', 'EBAY_GB' => '710-53481-19255-0', 'EBAY_US' => '711-53200-19255-0'];
    const SITE  = ['EBAY_DE' => ['www.ebay.de', 77], 'EBAY_ES' => ['www.ebay.es', 186], 'EBAY_FR' => ['www.ebay.fr', 71], 'EBAY_IT' => ['www.ebay.it', 101], 'EBAY_GB' => ['www.ebay.co.uk', 3], 'EBAY_US' => ['www.ebay.com', 0]];

    // ---------- Einstellungen ----------

    public static function id(): string { return defined('SAB_EBAY_CLIENT_ID') ? (string) SAB_EBAY_CLIENT_ID : trim((string) get_option('sab_ebay_client_id', '')); }
    public static function geheim(): string { return defined('SAB_EBAY_CLIENT_SECRET') ? (string) SAB_EBAY_CLIENT_SECRET : trim((string) get_option('sab_ebay_client_secret', '')); }
    public static function bereit(): bool { return self::id() !== '' && self::geheim() !== ''; }
    public static function markt(): string { $m = strtoupper(trim((string) get_option('sab_ebay_markt', 'EBAY_DE'))); return isset(self::SITE[$m]) ? $m : 'EBAY_DE'; }
    public static function campid(): string {
        $c = preg_replace('/\D/', '', (string) get_option('sab_ebay_campid', ''));
        if ($c === '') { $c = preg_replace('/\D/', '', (string) (preg_split('/[\s|=,]+/', trim((string) get_option('sab_ebay_ids', '')))[0] ?? '')); }
        return (string) $c;
    }

    // ---------- Schnittstelle ----------

    /** Anwendungs-Token (Client-Credentials), 2 Stunden gültig, hier im Zwischenspeicher. @return string|\WP_Error-ähnlich: leerer String bei Fehler, Grund in self::$fehler */
    public static $fehler = '';
    public static function token(): string {
        $t = get_transient('sab_ebay_token');
        if (is_string($t) && $t !== '') { return $t; }
        if (!self::bereit()) { self::$fehler = 'App-ID und Cert-ID fehlen.'; return ''; }
        $r = wp_remote_post(self::API . '/identity/v1/oauth2/token', ['timeout' => 15, 'headers' => ['Content-Type' => 'application/x-www-form-urlencoded', 'Authorization' => 'Basic ' . base64_encode(self::id() . ':' . self::geheim())],
            'body' => ['grant_type' => 'client_credentials', 'scope' => 'https://api.ebay.com/oauth/api_scope']]);
        if (is_wp_error($r)) { self::$fehler = 'Keine Verbindung zu eBay: ' . $r->get_error_message(); return ''; }
        $j = json_decode((string) wp_remote_retrieve_body($r), true);
        if (wp_remote_retrieve_response_code($r) !== 200 || empty($j['access_token'])) { self::$fehler = 'eBay lehnt die Schlüssel ab' . (!empty($j['error_description']) ? ': ' . $j['error_description'] : '.'); return ''; }
        set_transient('sab_ebay_token', (string) $j['access_token'], max(300, (int) ($j['expires_in'] ?? 7200) - 300));
        return (string) $j['access_token'];
    }

    /** GET gegen die Browse-API. @return array|null */
    private static function api(string $pfad, array $q = []): ?array {
        $tk = self::token(); if ($tk === '') { return null; }
        $u = self::API . $pfad . ($q ? '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986) : '');
        $r = wp_remote_get($u, ['timeout' => 20, 'headers' => ['Authorization' => 'Bearer ' . $tk, 'X-EBAY-C-MARKETPLACE-ID' => self::markt(), 'Accept-Language' => self::markt() === 'EBAY_DE' ? 'de-DE' : 'en-US']]);
        if (is_wp_error($r)) { self::$fehler = 'Keine Verbindung zu eBay: ' . $r->get_error_message(); return null; }
        $code = (int) wp_remote_retrieve_response_code($r); $j = json_decode((string) wp_remote_retrieve_body($r), true);
        if ($code === 401) { delete_transient('sab_ebay_token'); }
        if ($code === 404) { self::$fehler = 'nicht gefunden'; return ['_404' => true]; }
        if ($code !== 200 || !is_array($j)) { self::$fehler = 'eBay antwortet mit Code ' . $code . (!empty($j['errors'][0]['message']) ? ': ' . $j['errors'][0]['message'] : '') . '.'; return null; }
        return $j;
    }

    /** Eine Antwortzeile der Suche oder eines Einzelabrufs auf das Nötige verkürzen (kein Preis, keine Verkäufernamen). */
    public static function kurz(array $i): array {
        $bild = (string) ($i['image']['imageUrl'] ?? ''); $erst = (string) ($i['itemCreationDate'] ?? '');
        return ['id' => (string) ($i['itemId'] ?? ''), 'titel' => trim(wp_strip_all_tags((string) ($i['title'] ?? ''))), 'bild' => self::bild_gross($bild), 'url' => (string) ($i['itemWebUrl'] ?? ''),
            'seit' => $erst !== '' ? (int) strtotime($erst) : 0, 'proz' => isset($i['seller']['feedbackPercentage']) ? (float) $i['seller']['feedbackPercentage'] : 0.0, 'zahl' => (int) ($i['seller']['feedbackScore'] ?? 0),
            'neu' => stripos((string) ($i['condition'] ?? ''), 'new') !== false || stripos((string) ($i['condition'] ?? ''), 'neu') !== false];
    }

    /** eBay liefert oft s-l225 oder s-l140: wir wollen 500 px; nur wenn die Adresse dem bekannten Muster entspricht. */
    public static function bild_gross(string $u): string {
        if (!preg_match('#^https://i\.ebayimg\.com/#', $u)) { return preg_match('#^https://#', $u) ? $u : ''; }
        return preg_replace('#/s-l\d+\.#', '/s-l500.', $u);
    }

    /**
     * Kandidaten suchen und bewerten. Nur Neuware, Festpreis, Versand nach Deutschland (bzw. Land des Marktes), Verkäufer mit hoher Bewertung, Angebot seit Monaten online.
     * @return array|null Liste (beste zuerst) oder null bei Fehler (Grund in self::$fehler)
     */
    public static function suche(string $begriff, int $min_monate = 6, float $min_proz = 98.0, int $min_zahl = 100): ?array {
        $land = substr(self::markt(), 5, 2);
        $j = self::api('/buy/browse/v1/item_summary/search', ['q' => $begriff, 'limit' => 100,
            'filter' => 'conditions:{NEW},buyingOptions:{FIXED_PRICE},deliveryCountry:' . $land, 'fieldgroups' => 'EXTENDED']);
        if ($j === null) { return null; }
        $out = []; $jetzt = time();
        foreach ((array) ($j['itemSummaries'] ?? []) as $i) {
            $k = self::kurz((array) $i);
            if ($k['id'] === '' || $k['bild'] === '' || $k['url'] === '') { continue; }
            $mon = $k['seit'] > 0 ? ($jetzt - $k['seit']) / (30.4 * DAY_IN_SECONDS) : 0.0;
            $k['monate'] = round($mon, 1); $k['punkte'] = self::punkte($mon, $k['proz'], $k['zahl']);
            $k['passt'] = $mon >= $min_monate && $k['proz'] >= $min_proz && $k['zahl'] >= $min_zahl;
            $out[] = $k;
        }
        usort($out, fn($a, $b) => [$b['passt'], $b['punkte']] <=> [$a['passt'], $a['punkte']]);
        return $out;
    }

    /** 0 bis 100: Alter des Angebots (bis 24 Monate) zählt 50, Bewertung in Prozent 30 (ab 95), Zahl der Bewertungen 20 (bis 5000, logarithmisch). */
    public static function punkte(float $monate, float $proz, int $zahl): float {
        $a = min(1.0, max(0.0, $monate / 24)) * 50; $p = min(1.0, max(0.0, ($proz - 95) / 5)) * 30; $z = min(1.0, log10(max(1, $zahl)) / log10(5000)) * 20;
        return round($a + $p + $z, 1);
    }

    /** Einzelabruf eines Angebots: gleiche Kurzform, 'weg' = true, wenn eBay es nicht mehr kennt oder es beendet ist. */
    public static function einzeln(string $id): ?array {
        $j = self::api('/buy/browse/v1/item/' . rawurlencode($id));
        if ($j === null) { return null; }
        if (!empty($j['_404'])) { return ['weg' => true]; }
        $k = self::kurz($j); $k['weg'] = !empty($j['itemEndDate']) && strtotime((string) $j['itemEndDate']) < time();
        $av = (string) ($j['estimatedAvailabilities'][0]['estimatedAvailabilityStatus'] ?? '');
        if ($av === 'OUT_OF_STOCK') { $k['weg'] = true; }
        return $k;
    }

    // ---------- Gespeicherte Karten ----------

    public static function karten(): array { $k = get_option(self::OPT_KARTEN, []); return is_array($k) ? $k : []; }
    private static function speichern(array $k): void { update_option(self::OPT_KARTEN, $k, false); }

    public static function uebernehmen(string $slug, array $k, string $suche): bool {
        $slug = sanitize_key($slug); if ($slug === '' || empty($k['id'])) { return false; }
        $all = self::karten(); $all[$slug] = ['id' => $k['id'], 'titel' => $k['titel'], 'bild' => $k['bild'], 'url' => $k['url'], 'ts' => time(), 'suche' => $suche, 'seit' => (int) ($k['seit'] ?? 0), 'weg' => false];
        self::speichern($all); return true;
    }
    public static function entfernen(string $slug): void { $all = self::karten(); unset($all[sanitize_key($slug)]); self::speichern($all); }

    /** Cron (täglich) oder Knopf: Einträge erneuern, die älter als 12 Stunden sind. Beendete Angebote verlieren Bild und Adresse (eBay-Lizenz § 8.1.2). @return int Zahl der erneuerten Einträge */
    public static function auffrischen(bool $alle = false): int {
        if (!self::bereit()) { return 0; }
        $all = self::karten(); $n = 0;
        foreach ($all as $slug => $e) {
            if (!$alle && time() - (int) ($e['ts'] ?? 0) < self::FRISCH) { continue; }
            $k = self::einzeln((string) $e['id']);
            if ($k === null) { continue; }   // eBay nicht erreichbar: alter Eintrag bleibt bis 24 Stunden, danach zeigt die Karte kein Bild mehr
            if (!empty($k['weg'])) { $all[$slug]['weg'] = true; $all[$slug]['bild'] = ''; $all[$slug]['url'] = ''; $all[$slug]['ts'] = time(); $n++; continue; }
            $all[$slug] = array_merge($e, ['titel' => $k['titel'] !== '' ? $k['titel'] : $e['titel'], 'bild' => $k['bild'] !== '' ? $k['bild'] : $e['bild'], 'url' => $k['url'] !== '' ? $k['url'] : $e['url'], 'ts' => time(), 'weg' => false]); $n++;
        }
        if ($n) { self::speichern($all); }
        return $n;
    }

    // ---------- Karte im Artikel ----------

    /** Partnerlink zu einem eBay-Angebot (Artikelnummer aus der Adresse, Kennungen wie bei den Suchlinks des Plugins). */
    public static function partnerlink(string $url, string $customid = ''): string {
        $camp = self::campid();
        if (!preg_match('#^https://(?:www\.)?ebay\.[a-z.]+/itm/(?:[^/?]*/)?(\d{9,14})#', $url, $m)) { return $url; }
        [$host, $site] = self::SITE[self::markt()];
        $q = ['mkcid' => 1, 'mkrid' => self::MKRID[self::markt()], 'siteid' => $site];
        if ($camp !== '') { $q += ['campid' => $camp, 'customid' => preg_replace('/[^A-Za-z0-9_-]/', '', $customid), 'toolid' => 10001, 'mkevt' => 1]; }
        return 'https://' . $host . '/itm/' . $m[1] . '?' . http_build_query($q);
    }

    public static function suchlink(string $suche, string $customid = ''): string {
        [$host] = self::SITE[self::markt()]; $camp = self::campid();
        $q = ['_nkw' => $suche, 'mkcid' => 1, 'mkevt' => 1, 'toolid' => 10001]; if ($camp !== '') { $q['campid'] = $camp; }
        if ($customid !== '') { $q['customid'] = preg_replace('/[^A-Za-z0-9_-]/', '', $customid); }
        return 'https://' . $host . '/sch/i.html?' . http_build_query($q);
    }

    /** [amz_ebay_karte id="schornstein-abdeckung" text="…" titel="…"]: nur Lesen aus dem Zwischenspeicher. */
    public static function karte($a): string {
        $a = shortcode_atts(['id' => '', 'titel' => '', 'text' => '', 'suche' => ''], (array) $a);
        $slug = sanitize_key((string) $a['id']); $e = self::karten()[$slug] ?? null;
        if (!$e) { return current_user_can('edit_posts') ? '<div class="sab-karte"><div class="sab-karte-titel">eBay-Karte „' . esc_html($slug) . '“ ist noch nicht angelegt (Reiter eBay).</div></div>' : ''; }
        $frisch = !empty($e['bild']) && !empty($e['url']) && empty($e['weg']) && (time() - (int) ($e['ts'] ?? 0)) <= self::MAX_ALTER;
        $titel = trim((string) $a['titel']) !== '' ? (string) $a['titel'] : (string) ($e['titel'] ?? '');
        if (mb_strlen($titel) > 90) { $titel = rtrim(mb_substr($titel, 0, 88)) . '…'; }
        $suche = trim((string) $a['suche']) !== '' ? (string) $a['suche'] : (string) ($e['suche'] ?? '');
        $cid = 'karte-' . $slug;
        $rel = 'nofollow sponsored noopener'; $btn = trim((string) $a['text']) !== '' ? (string) $a['text'] : 'Angebot bei eBay ansehen';
        if (class_exists('SAB') && method_exists('SAB', 'karten_css_an')) { SAB::karten_css_an(); }
        if ($frisch) {
            $l = esc_url(self::partnerlink((string) $e['url'], $cid));
            return '<div class="sab-karte sab-ebay-karte"><a class="sab-bild" href="' . $l . '" target="_blank" rel="' . $rel . '"><img src="' . esc_url((string) $e['bild']) . '" alt="' . esc_attr($titel) . '" width="500" height="500" loading="lazy" decoding="async" referrerpolicy="no-referrer" style="height:auto">'
                . '<div class="sab-karte-titel">' . esc_html($titel) . '</div><span class="sab-karte-btn">' . esc_html($btn) . '</span></a></div>';
        }
        if ($suche === '') { return ''; }   // beendet oder zu alt und keine Suche hinterlegt: nichts zeigen
        return '<div class="sab-karte sab-ebay-karte"><div class="sab-karte-titel">' . esc_html($titel) . '</div><a class="sab-karte-btn" href="' . esc_url(self::suchlink($suche, $cid)) . '" target="_blank" rel="' . $rel . '">Bei eBay vergleichen</a></div>';
    }

    public static function datenschutz_satz(): string {
        return 'Einzelne Produktkarten zeigen Bilder, die direkt von Servern von eBay (i.ebayimg.com) geladen werden. Dabei erhält eBay Deine IP-Adresse, noch bevor Du etwas anklickst. Beim Klick auf einen eBay-Link gelten die Datenschutzbestimmungen von eBay; der Link enthält eine Partnerkennung, über die ich eine Provision erhalte, wenn Du dort kaufst. Für Dich ändert sich der Preis dadurch nicht.';
    }

    // ---------- Reiter im Backend ----------

    public static function admin_html(): string {
        if (!current_user_can('manage_options')) { return ''; }
        $m = ''; $kand = null; $such = '';
        if (!empty($_POST['sab_ebay_form']) && check_admin_referer('sab_ebay')) {
            $f = sanitize_key((string) $_POST['sab_ebay_form']);
            if ($f === 'zugang') {
                if (!defined('SAB_EBAY_CLIENT_ID')) { update_option('sab_ebay_client_id', sanitize_text_field(wp_unslash($_POST['sab_ebay_client_id'] ?? '')), false); }
                if (!defined('SAB_EBAY_CLIENT_SECRET') && trim((string) wp_unslash($_POST['sab_ebay_client_secret'] ?? '')) !== '') { update_option('sab_ebay_client_secret', sanitize_text_field(wp_unslash($_POST['sab_ebay_client_secret'])), false); }
                update_option('sab_ebay_markt', strtoupper(sanitize_text_field(wp_unslash($_POST['sab_ebay_markt'] ?? 'EBAY_DE'))), false);
                update_option('sab_ebay_campid', preg_replace('/\D/', '', (string) wp_unslash($_POST['sab_ebay_campid'] ?? '')), false);
                delete_transient('sab_ebay_token');
                $m = 'Gespeichert.';
                if (!empty($_POST['testen'])) { $t = self::token(); $m .= $t !== '' ? ' Verbindung zu eBay funktioniert.' : ' ' . self::$fehler; }
                if (self::bereit() && !wp_next_scheduled('sab_ebay_auffrischen')) { wp_schedule_event(time() + 600, 'twicedaily', 'sab_ebay_auffrischen'); }
            } elseif ($f === 'suche') {
                $such = sanitize_text_field(wp_unslash($_POST['suche'] ?? ''));
                $kand = $such !== '' ? self::suche($such, max(0, (int) ($_POST['monate'] ?? 6)), (float) str_replace(',', '.', (string) ($_POST['proz'] ?? '98')), max(0, (int) ($_POST['zahl'] ?? 100))) : null;
                if ($kand === null && $such !== '') { $m = 'Suche fehlgeschlagen: ' . self::$fehler; }
            } elseif ($f === 'nehmen') {
                $k = ['id' => sanitize_text_field(wp_unslash($_POST['k_id'] ?? '')), 'titel' => sanitize_text_field(wp_unslash($_POST['k_titel'] ?? '')), 'bild' => esc_url_raw(wp_unslash($_POST['k_bild'] ?? '')), 'url' => esc_url_raw(wp_unslash($_POST['k_url'] ?? '')), 'seit' => (int) ($_POST['k_seit'] ?? 0)];
                $m = self::uebernehmen((string) wp_unslash($_POST['slug'] ?? ''), $k, sanitize_text_field(wp_unslash($_POST['k_suche'] ?? ''))) ? 'Karte angelegt. Im Artikel: [amz_ebay_karte id="' . esc_html(sanitize_key((string) wp_unslash($_POST['slug']))) . '"]' : 'Bitte einen Namen für die Karte eintragen (Buchstaben, Zahlen, Bindestrich).';
            } elseif ($f === 'weg') { self::entfernen((string) wp_unslash($_POST['slug'] ?? '')); $m = 'Karte entfernt.'; }
            elseif ($f === 'frisch') { $n = self::auffrischen(true); $m = $n . ' Karte(n) aufgefrischt.' . (self::$fehler !== '' ? ' ' . self::$fehler : ''); }
        }
        $h = '<div class="wrap" style="max-width:1100px">' . ($m !== '' ? '<div class="notice notice-info inline"><p>' . $m . '</p></div>' : '');
        $h .= '<h2>eBay-Anbindung</h2><p>Holt Titel und Bild von eBay und baut daraus Karten. Beim Seitenaufruf fragt nichts bei eBay an; aufgefrischt wird zweimal täglich im Hintergrund. Angezeigt werden weder Preis noch Verfügbarkeit (eBay erlaubt nur Daten, die höchstens 6 Stunden alt sind).</p>';
        $h .= '<form method="post">' . wp_nonce_field('sab_ebay', '_wpnonce', true, false) . '<input type="hidden" name="sab_ebay_form" value="zugang"><table class="form-table"><tr><th>App-ID (Client ID)</th><td><input type="text" class="regular-text code" name="sab_ebay_client_id" value="' . esc_attr(self::id()) . '"' . (defined('SAB_EBAY_CLIENT_ID') ? ' disabled' : '') . '></td></tr>'
            . '<tr><th>Cert-ID (Client Secret)</th><td><input type="password" class="regular-text code" name="sab_ebay_client_secret" value="" autocomplete="off" placeholder="' . (self::geheim() !== '' ? '(gespeichert, leer lassen zum Behalten)' : '') . '"' . (defined('SAB_EBAY_CLIENT_SECRET') ? ' disabled' : '') . '><p class="description">Sicherer: in der wp-config.php als SAB_EBAY_CLIENT_ID und SAB_EBAY_CLIENT_SECRET eintragen, das hat Vorrang.</p></td></tr>'
            . '<tr><th>eBay-Seite</th><td><select name="sab_ebay_markt">' . implode('', array_map(fn($k) => '<option value="' . $k . '"' . selected(self::markt(), $k, false) . '>' . esc_html(self::SITE[$k][0]) . '</option>', array_keys(self::SITE))) . '</select></td></tr>'
            . '<tr><th>Kampagnen-ID</th><td><input type="text" name="sab_ebay_campid" value="' . esc_attr(self::campid()) . '" class="regular-text code"><p class="description">Leer = die erste ID aus der eBay-Liste in den Einstellungen.</p></td></tr></table>'
            . '<p><button class="button button-primary">Speichern</button> <button class="button" name="testen" value="1">Speichern und Verbindung testen</button></p></form>';
        if (self::bereit()) {
            $h .= '<hr><h3>Kandidaten suchen</h3><form method="post">' . wp_nonce_field('sab_ebay', '_wpnonce', true, false) . '<input type="hidden" name="sab_ebay_form" value="suche"><p><input type="text" name="suche" value="' . esc_attr($such) . '" class="regular-text" placeholder="z. B. Schornstein Abdeckung Vogelschutz Edelstahl"> '
                . 'Online seit mindestens <input type="number" name="monate" value="6" min="0" style="width:60px"> Monaten, Bewertung ab <input type="text" name="proz" value="98" style="width:50px"> %, mindestens <input type="number" name="zahl" value="100" min="0" style="width:70px"> Bewertungen <button class="button">Suchen</button></p></form>';
            if (is_array($kand)) {
                $h .= '<p>' . count($kand) . ' Treffer, Neuware, Festpreis. Grün = erfüllt Deine Wünsche.</p><table class="widefat striped"><thead><tr><th>Bild</th><th>Titel</th><th>Online seit</th><th>Verkäufer</th><th>Punkte</th><th>Übernehmen</th></tr></thead><tbody>';
                foreach (array_slice($kand, 0, 40) as $k) {
                    $h .= '<tr' . ($k['passt'] ? ' style="background:#eaf6ea"' : '') . '><td><img src="' . esc_url($k['bild']) . '" width="70" height="70" style="object-fit:contain" loading="lazy" referrerpolicy="no-referrer" alt=""></td><td><a href="' . esc_url($k['url']) . '" target="_blank" rel="noopener">' . esc_html($k['titel']) . '</a></td><td>' . esc_html(number_format_i18n($k['monate'], 1)) . ' Monate</td><td>' . esc_html(number_format_i18n($k['proz'], 1)) . ' % · ' . (int) $k['zahl'] . '</td><td>' . esc_html((string) $k['punkte']) . '</td>'
                        . '<td><form method="post">' . wp_nonce_field('sab_ebay', '_wpnonce', true, false) . '<input type="hidden" name="sab_ebay_form" value="nehmen"><input type="hidden" name="k_id" value="' . esc_attr($k['id']) . '"><input type="hidden" name="k_titel" value="' . esc_attr($k['titel']) . '"><input type="hidden" name="k_bild" value="' . esc_attr($k['bild']) . '"><input type="hidden" name="k_url" value="' . esc_attr($k['url']) . '"><input type="hidden" name="k_seit" value="' . (int) $k['seit'] . '"><input type="hidden" name="k_suche" value="' . esc_attr($such) . '">'
                        . '<input type="text" name="slug" placeholder="Name der Karte" style="width:130px"> <button class="button">Als Karte</button></form></td></tr>';
                }
                $h .= '</tbody></table>';
            }
        }
        $all = self::karten();
        $h .= '<hr><h3>Angelegte Karten</h3>';
        if (!$all) { $h .= '<p>Noch keine.</p>'; }
        else {
            $h .= '<table class="widefat striped"><thead><tr><th>Name / Kurzcode</th><th>Titel</th><th>Stand</th><th></th></tr></thead><tbody>';
            foreach ($all as $s => $e) {
                $alt = time() - (int) ($e['ts'] ?? 0); $ok = empty($e['weg']) && $alt <= self::MAX_ALTER;
                $h .= '<tr><td><code>[amz_ebay_karte id="' . esc_html((string) $s) . '"]</code></td><td>' . esc_html((string) ($e['titel'] ?? '')) . '</td><td>' . ($ok ? '<span style="color:#1a7f37">aktuell (vor ' . (int) round($alt / 3600) . ' Std.)</span>' : '<span style="color:#b32d2e">' . (!empty($e['weg']) ? 'Angebot beendet: nur Suchlink' : 'zu alt: nur Suchlink') . '</span>') . '</td>'
                    . '<td><form method="post">' . wp_nonce_field('sab_ebay', '_wpnonce', true, false) . '<input type="hidden" name="sab_ebay_form" value="weg"><input type="hidden" name="slug" value="' . esc_attr((string) $s) . '"><button class="button button-small" onclick="return confirm(\'Karte entfernen?\')">Entfernen</button></form></td></tr>';
            }
            $h .= '</tbody></table><form method="post" style="margin-top:8px">' . wp_nonce_field('sab_ebay', '_wpnonce', true, false) . '<input type="hidden" name="sab_ebay_form" value="frisch"><button class="button">Jetzt alle auffrischen</button></form>';
        }
        $h .= '<hr><h3>Satz für die Datenschutzerklärung (Vorschlag)</h3><p style="max-width:800px;padding:10px;background:#fff;border:1px solid #dcdcde">' . esc_html(self::datenschutz_satz()) . '</p></div>';
        return $h;
    }
}
