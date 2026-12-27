<?php
/**
 * 1AB Affiliate Help: Backend-Teil (ab 0.99.32).
 * Alle Methoden, die nur im Backend gebraucht werden (Reiter, Umbau, Scan, Austausch-Karten, Admin-Ajax), liegen hier und werden erst geladen, wenn eine davon aufgerufen wird.
 * Besucher laden diese Datei nie. Aufruf wie bisher über SAB::name(); die Klasse SAB leitet per __callStatic hierher weiter.
 */
if (!defined('ABSPATH')) { exit; }

class SAB_Admin {
    /** Weiterleitung zurück in die Hauptklasse (für Methoden, die dort geblieben sind). */
    public static function __callStatic($n, $a) {
        if (!method_exists('SAB', $n)) { throw new \BadMethodCallException('SAB_Admin::' . $n . ' gibt es nicht'); }
        return SAB::$n(...$a);
    }

    /** Setzt den Status (neu/geprüft) einer Zeile der Ersatz-Datenbank; übrige Zeilen bleiben unverändert. @return array{0:string,1:bool} [neuer Text, geändert] */
    public static function ersatz_status_setzen(string $text, string $art, string $land, string $asin, string $status): array {
        $zeilen = preg_split('/\R/', $text); $geaendert = false;
        foreach ($zeilen as $i => $z) {
            $t = array_map('trim', explode('|', $z));
            if (($t[0] ?? '') === $art && SAB::land_schluessel($t[1] ?? '') === $land && SAB::asin($t[2] ?? '') === $asin) {
                while (count($t) < 4) { $t[] = ''; }
                $t[3] = $status; if (($t[4] ?? '') === '' ) { $t[4] = gmdate('Y-m-d'); } $zeilen[$i] = implode(' | ', $t); $geaendert = true;
            }
        }
        return [implode("\n", $zeilen), $geaendert];
    }

    /** Erwartete Partner-IDs je Land (Einstellungen und, auf Slughelp, die bekannten acht). @return array<string,string[]> */
    public static function scan_erwartet(): array {
        $o = [];
        foreach (array_merge(SAB::slughelp_ids(), SAB::tags()) as $l => $t) { if ($t !== '') { $o[(string) $l][$t] = $t; } }
        foreach (preg_split('/\R/', (string) get_option('sab_tags_extra', '')) as $z) { $z = trim(preg_split('/[\s|=,]+/', trim($z))[0] ?? ''); if ($z !== '') { $o['*'][$z] = $z; } }   // eigene Zusatz-IDs: gelten in jedem Shop als in Ordnung
        return array_map('array_values', $o);
    }

    public static function scan_neu(): array {
        return ['artikel' => 0, 'links' => 0, 'laender' => [], 'ids' => [], 'kurz' => ['n' => 0, 'posts' => []], 'probleme' => [], 'asin' => []];
    }

    public static function scan_ajax_ok(): void {
        if (!current_user_can('manage_options') || !check_ajax_referer('sab_scan', 'n', false)) { wp_send_json_error(['text' => 'Keine Berechtigung.'], 403); }
        if (function_exists('set_time_limit')) { @set_time_limit(60); }
    }

    /** Scan: „Als eigene ID hinzufügen“. Trägt die ID bei den weiteren Partner-IDs ein und nimmt sie aus dem gespeicherten Ergebnis. */
    public static function ajax_scan_id(): void {
        self::scan_ajax_ok();
        $tag = (string) wp_unslash($_POST['tag'] ?? '');
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9-]{2,39}$/', $tag)) { wp_send_json_error(['text' => 'Ungültige ID.']); return; }
        $ex = (string) get_option('sab_tags_extra', ''); $da = false;
        foreach (preg_split('/\R/', $ex) as $z) { if (trim(preg_split('/[\s|=,]+/', trim($z))[0] ?? '') === $tag) { $da = true; } }
        if (!$da) { update_option('sab_tags_extra', trim($ex . "\n" . $tag), false); }
        $s = (array) get_option('sab_scan', []); $n = 0;
        if (!empty($s['erg']['probleme'])) {
            $neu = []; foreach ((array) $s['erg']['probleme'] as $p) { if (($p['typ'] ?? '') === 'unbekannt' && ($p['tag'] ?? '') === $tag) { $n++; } else { $neu[] = $p; } }
            $s['erg']['probleme'] = $neu; if (isset($s['erg']['ids'][$tag])) { $s['erg']['ids'][$tag]['klasse'] = 'ok'; }
            update_option('sab_scan', $s, false);
        }
        wp_send_json_success(['n' => $n]);
    }

    public static function ajax_scan_start(): void {
        self::scan_ajax_ok(); global $wpdb;
        $ids = array_map('intval', (array) $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_status IN ('publish','future') AND post_type IN ('post','page') AND (post_content LIKE '%amazon.%' OR post_content LIKE '%amzn.%' OR post_content LIKE '%[amz\\_%' OR post_content LIKE '%[aawp%' OR post_content LIKE '%[amazon %' OR post_content LIKE '%a.co/%') ORDER BY ID"));
        update_option('sab_scan', ['ids' => $ids, 'pos' => 0, 'erg' => self::scan_neu(), 'ts' => time(), 'fertig' => false], false);
        wp_send_json_success(['pos' => 0, 'gesamt' => count($ids), 'fertig' => !$ids]);
    }

    public static function ajax_scan_schritt(): void {
        self::scan_ajax_ok();
        $s = (array) get_option('sab_scan', []); if (empty($s['ids']) || !empty($s['fertig'])) { wp_send_json_success(['pos' => count((array) ($s['ids'] ?? [])), 'gesamt' => count((array) ($s['ids'] ?? [])), 'fertig' => true]); }
        $erw = self::scan_erwartet(); $e = (array) $s['erg']; $pos = (int) $s['pos'];
        foreach (array_slice($s['ids'], $pos, SAB::SCAN_SCHRITT) as $pid) { $c = (string) get_post_field('post_content', (int) $pid); SAB::scan_text($c, (int) $pid, $erw, $e); $pos++; }
        $fertig = $pos >= count($s['ids']);
        update_option('sab_scan', ['ids' => $s['ids'], 'pos' => $pos, 'erg' => $e, 'ts' => $s['ts'], 'fertig' => $fertig], false);
        wp_send_json_success(['pos' => $pos, 'gesamt' => count($s['ids']), 'fertig' => $fertig]);
    }

    /** CSV-Export (Semikolon, drei Tabellen: Top-Probleme, ASIN-Details, Fundstellen). */
    public static function scan_csv(): void {
        if (!current_user_can('manage_options') || !wp_verify_nonce((string) ($_GET['_wpnonce'] ?? ''), 'sab_scan_csv')) { wp_die('Keine Berechtigung.'); }
        $s = (array) get_option('sab_scan', []); $e = (array) ($s['erg'] ?? self::scan_neu());
        header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="scan-' . gmdate('Y-m-d') . '.csv"');
        echo "\xEF\xBB\xBF" . self::scan_csv_text($e);
        exit;
    }

    public static function scan_csv_text(array $e): string {
        $z = function (array $f) { return implode(';', array_map(fn($v) => '"' . str_replace('"', '""', (string) $v) . '"', $f)) . "\n"; };
        $o = $z(['Top-Probleme']) . $z(['Art', 'Grund', 'ASIN', 'Partner-ID', 'Shop', 'Artikel-ID']);
        foreach ((array) ($e['probleme'] ?? []) as $p) { $o .= $z([$p['typ'], $p['grund'], $p['asin'], $p['tag'], $p['land'], $p['pid']]); }
        $o .= "\n" . $z(['ASIN-Details']) . $z(['ASIN', 'Links', 'Shops', 'Artikel']);
        foreach ((array) ($e['asin'] ?? []) as $a => $x) { $o .= $z([$a, $x['n'], implode(',', array_keys((array) $x['laender'])), implode(',', array_keys((array) $x['posts']))]); }
        $o .= "\n" . $z(['Partner-IDs']) . $z(['Partner-ID', 'Links', 'Shop', 'Einstufung']);
        foreach ((array) ($e['ids'] ?? []) as $t => $x) { $o .= $z([$t, $x['n'], $x['land'], $x['klasse']]); }
        $o .= "\n" . $z(['Kurzlinks (amzn.to u. a.), kein Alarm']) . $z(['Links', 'Artikel']);
        foreach ((array) ($e['kurz']['posts'] ?? []) as $pid => $n) { $o .= $z([$n, $pid]); }
        return $o;
    }

    public static function scan_html(): string {
        $s = (array) get_option('sab_scan', []); $e = isset($s['erg']) ? (array) $s['erg'] : null; $fertig = !empty($s['fertig']);
        $nonce = wp_create_nonce('sab_scan'); $gesamt = count((array) ($s['ids'] ?? [])); $pos = (int) ($s['pos'] ?? 0);
        $h = '<h2>Seite scannen</h2><p class="description">Geht alle Artikel mit Amazon-Links durch (in Etappen zu je ' . SAB::SCAN_SCHRITT . ' Artikeln, nur auf Klick, ohne Last für Besucher). Gezeigt werden nur die Ausreißer; normale Partner-IDs je Land aus den Einstellungen gelten als in Ordnung, Kurzlinks stehen in einer eigenen Gruppe ohne Alarm.</p>'
            . '<p><button type="button" class="button button-primary button-hero" id="sab-scan-knopf">' . ($e && !$fertig && $gesamt ? 'Scan fortsetzen (' . $pos . ' von ' . $gesamt . ')' : 'Seite jetzt scannen') . '</button> <span id="sab-scan-t" style="font-weight:600"></span></p><progress id="sab-scan-p" max="100" value="0" style="width:100%;max-width:760px;height:22px;display:none"></progress>'
            . '<script>(function(){var k=document.getElementById("sab-scan-knopf"),p=document.getElementById("sab-scan-p"),t=document.getElementById("sab-scan-t"),A=' . wp_json_encode(admin_url('admin-ajax.php')) . ',N=' . wp_json_encode($nonce) . ',weiter=' . ($e && !$fertig && $gesamt ? 'true' : 'false') . ',f=0;'
            . 'function post(a,ok,bad){var x=new XMLHttpRequest();x.open("POST",A);x.setRequestHeader("Content-Type","application/x-www-form-urlencoded");x.timeout=90000;x.onload=function(){var j=null;try{j=JSON.parse(x.responseText)}catch(e){}if(x.status===200&&j&&j.success){ok(j.data)}else{bad()}};x.onerror=bad;x.ontimeout=bad;x.send("action="+a+"&n="+encodeURIComponent(N))}'
            . 'function zeig(s){p.style.display="block";p.max=Math.max(1,s.gesamt);p.value=s.pos;t.textContent="Artikel "+s.pos+" von "+s.gesamt}'
            . 'function schritt(){post("sab_scan_schritt",function(s){f=0;zeig(s);if(s.fertig){t.textContent="Fertig, Ergebnis wird geladen …";setTimeout(function(){location.reload()},800)}else{schritt()}},function(){f++;if(f<4){setTimeout(schritt,2000)}else{t.textContent="Unterbrochen. Bitte auf Fortsetzen klicken.";k.disabled=false;weiter=true;k.textContent="Scan fortsetzen"}})}'
            . 'k.onclick=function(){k.disabled=true;f=0;if(weiter){schritt()}else{post("sab_scan_start",function(s){zeig(s);if(s.fertig){location.reload()}else{schritt()}},function(){t.textContent="Start nicht möglich.";k.disabled=false})}};})();</script>';
        if (!$e || (!$fertig && !$e['artikel'])) { return $h . '<p>Noch kein Scan vorhanden.</p>'; }
        $erw = self::scan_erwartet(); $namen = SAB::produkte();
        $nprob = count($e['probleme']); [$nbild, $nbild_st] = self::bildfehler_zaehlen();
        $karte = function (string $zahl, string $text, string $farbe = '#1d2327') { return '<div style="flex:1 1 150px;max-width:220px;background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:12px 16px"><div style="font-size:30px;font-weight:700;color:' . $farbe . '">' . $zahl . '</div><div style="color:#50575e">' . $text . '</div></div>'; };
        $h .= '<p class="description">Stand: ' . esc_html(wp_date('d.m.Y H:i', (int) ($s['ts'] ?? time()))) . ($fertig ? '' : ' (unvollständig: Scan nicht zu Ende gelaufen)') . '</p><div style="display:flex;flex-wrap:wrap;gap:12px;margin:12px 0">'
            . $karte((string) (int) $e['artikel'], 'Artikel gescannt') . $karte((string) (int) $e['links'], 'Amazon-Links') . $karte((string) count($e['asin']), 'verschiedene Produkte')
            . $karte((string) (int) $e['kurz']['n'], 'Kurzlinks (kein Alarm)', '#50575e') . ((int) ($e['ausnahmen'] ?? 0) ? $karte((string) (int) $e['ausnahmen'], 'Hilfe-/Datenschutzlinks (ohne ID ok)', '#50575e') : '') . $karte((string) $nprob, 'Ausreißer', $nprob ? '#b32d2e' : '#1a7f37') . $karte((string) $nbild, 'Produkte ohne Bild' . ($nbild ? ' (auf ' . (int) $nbild_st . ' Stellen)' : ''), $nbild ? '#b32d2e' : '#1a7f37') . '</div>';
        // Balken je Partner-ID
        $max = 1; foreach ($e['ids'] as $x) { $max = max($max, (int) $x['n']); }
        $farbe = ['ok' => '#1a7f37', 'fremdland' => '#dba617', 'unbekannt' => '#b32d2e', 'ohne' => '#b32d2e'];
        $h .= '<h3>Partner-IDs</h3><table class="widefat" style="max-width:820px"><tbody>';
        uasort($e['ids'], fn($a, $b) => $b['n'] <=> $a['n']);
        foreach ($e['ids'] as $t => $x) { $h .= '<tr><td style="width:190px"><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:' . $farbe[$x['klasse']] . ';margin-right:6px"></span><code>' . esc_html((string) $t) . '</code> <small>amazon.' . esc_html((string) $x['land']) . '</small></td><td><div style="background:#f0f0f1;border-radius:4px"><div style="width:' . max(2, (int) round(100 * $x['n'] / $max)) . '%;background:' . $farbe[$x['klasse']] . ';color:#fff;font-size:12px;padding:1px 6px;border-radius:4px;white-space:nowrap">' . (int) $x['n'] . '</div></div></td></tr>'; }
        $h .= '</tbody></table><p class="description"><span style="color:#1a7f37">&#9679;</span> erwartete ID des Landes · <span style="color:#dba617">&#9679;</span> ID eines anderen Landes · <span style="color:#b32d2e">&#9679;</span> unbekannt oder ohne ID.</p>';
        // Balken je Shop
        arsort($e['laender']); $mx = max(1, max($e['laender'] ?: [1]));
        $h .= '<h3>Links je Amazon-Shop</h3><table class="widefat" style="max-width:820px"><tbody>';
        foreach ($e['laender'] as $l => $n) { $h .= '<tr><td style="width:190px">amazon.' . esc_html((string) $l) . '</td><td><div style="background:#f0f0f1;border-radius:4px"><div style="width:' . max(2, (int) round(100 * $n / $mx)) . '%;background:#2271b1;color:#fff;font-size:12px;padding:1px 6px;border-radius:4px">' . (int) $n . '</div></div></td></tr>'; }
        $h .= '</tbody></table>';
        // Ausreißer
        $h .= '<h3>Ausreißer (' . $nprob . ')</h3>';
        if (!$e['probleme']) { $h .= '<p style="color:#1a7f37;font-size:16px"><strong>&#10003; Keine Ausreißer: alle Links tragen die erwartete Partner-ID ihres Landes.</strong></p>'; }
        else {
            $h .= '<table class="widefat striped" style="max-width:1100px"><thead><tr><th></th><th>Problem</th><th>Produkt</th><th>Artikel</th></tr></thead><tbody>';
            foreach (array_slice($e['probleme'], 0, 150) as $p) {
                $titel = (string) get_the_title((int) $p['pid']); $fe = add_query_arg('sab_zeige', $p['asin'], (string) get_permalink((int) $p['pid']));
                $su = (string) ($p['such'] ?? ''); $ed = admin_url('post.php?post=' . (int) $p['pid'] . '&action=edit' . ($su !== '' ? '&sab_suche=' . rawurlencode($su) . '&sab_nr=' . max(1, (int) ($p['nr'] ?? 1)) : ''));
                $h .= '<tr data-tag="' . esc_attr($p['typ'] === 'unbekannt' ? (string) $p['tag'] : '') . '"><td><span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:' . ($p['typ'] === 'fremdland' ? '#dba617' : '#b32d2e') . '"></span></td><td>' . esc_html($p['grund']) . ($p['typ'] === 'unbekannt' && (string) $p['tag'] !== '' ? '<br><button type="button" class="button button-small sab-id-ok" data-tag="' . esc_attr((string) $p['tag']) . '">Als eigene ID hinzufügen</button>' : '') . '</td><td>' . ($p['asin'] !== '' ? '<code>' . esc_html($p['asin']) . '</code> ' . esc_html((string) ($namen[$p['asin']] ?? '')) : '–') . '</td><td><a href="' . esc_url($fe) . '" target="_blank" rel="noopener">' . esc_html($titel !== '' ? $titel : ('Beitrag ' . $p['pid'])) . '</a> · <a href="' . esc_url($ed) . '" target="_blank" rel="noopener" title="Öffnet den Artikel und springt zur Stelle">bearbeiten</a></td></tr>';
            }
            $h .= '</tbody></table><script>(function(){var A=' . wp_json_encode(admin_url('admin-ajax.php')) . ',N=' . wp_json_encode($nonce) . ',b=document.querySelectorAll(".sab-id-ok");for(var i=0;i<b.length;i++){b[i].onclick=function(){var t=this.getAttribute("data-tag"),me=this;me.disabled=true;me.textContent="…";var fd=new FormData();fd.append("action","sab_scan_id");fd.append("n",N);fd.append("tag",t);fetch(A,{method:"POST",body:fd,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(j){if(j&&j.success){var r=document.querySelectorAll("tr[data-tag]");for(var k=0;k<r.length;k++){if(r[k].getAttribute("data-tag")===t){r[k].remove()}}}else{me.disabled=false;me.textContent="Nicht möglich, nochmal versuchen"}}).catch(function(){me.disabled=false;me.textContent="Verbindungsfehler"})}}})();</script>' . (count($e['probleme']) > 150 ? '<p class="description">Die ersten 150 sind gezeigt, der CSV-Export enthält alle.</p>' : '');
        }
        if ($e['kurz']['n']) { $h .= '<h3>Kurzlinks (amzn.to u. a.): ' . (int) $e['kurz']['n'] . ' in ' . count($e['kurz']['posts']) . ' Artikeln, kein Alarm</h3><p class="description">Sie tragen die Partner-ID im Ziel und werden hier nicht bewertet. Auflösen und ersetzen: Reiter Umbau.</p>'; }
        return $h . '<p><a class="button" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=sab_scan_csv'), 'sab_scan_csv')) . '">Ergebnis als CSV herunterladen</a></p>';
    }

    /** Ein Lernschritt: Gewählter Kandidat gegen die abgelehnten (höher gereihten); Gewichte wandern zu den Merkmalen, in denen der Gewählte besser ist. Grenzen 0 bis 3. */
    public static function lern_schritt(array $w, array $gewaehlt, array $abgelehnte, float $rate = SAB::LERN_RATE): array {
        if (!$abgelehnte) { return $w; }
        foreach ($w as $k => $g) {
            $diff = 0.0; foreach ($abgelehnte as $a) { $diff += (float) ($gewaehlt[$k] ?? 0) - (float) ($a[$k] ?? 0); }
            $w[$k] = max(0.0, min(3.0, $g + $rate * $diff / count($abgelehnte)));
        }
        return $w;
    }

    /** „Keiner davon passt“: Merkmale, in denen die gezeigten Kandidaten überdurchschnittlich waren, verlieren leicht Gewicht. */
    public static function lern_ablehnen(array $w, array $gezeigte, float $rate = SAB::LERN_RATE): array {
        if (!$gezeigte) { return $w; }
        foreach ($w as $k => $g) {
            $m = 0.0; foreach ($gezeigte as $f) { $m += (float) ($f[$k] ?? 0); } $m /= count($gezeigte);
            $w[$k] = max(0.0, min(3.0, $g - $rate * 0.5 * ($m - 0.5)));
        }
        return $w;
    }

    /** Export: nur Gewichte, Rundenzahl und Version, keine ASINs, Artikel oder Besucherdaten. */
    public static function lern_export(): string {
        $ld = SAB::lern_daten();
        return (string) wp_json_encode(['format' => 1, 'stand' => gmdate('Y-m-d'), 'plugin' => SAB::VERSION, 'runden' => $ld['runden'], 'w' => array_map(fn($g) => round($g, 3), $ld['w'])]);
    }

    /** Erledigte Testprodukte (bei „passt“ gespeichert), eingeklappt unten im Reiter. */
    public static function lernen_erledigt_html(array $namen): string {
        $dn = (array) get_option('sab_lern_done', []); if (!$dn) { return ''; }
        $h = '<details style="margin:12px 0"><summary><strong>Erledigt (' . count($dn) . ')</strong></summary><ul style="margin:6px 0 6px 18px;list-style:disc">';
        foreach (array_reverse($dn, true) as $a => $z) { $h .= '<li>' . esc_html(($namen[$a] ?? '') ?: (string) $a) . ' <code>' . esc_html((string) $a) . '</code> · ' . esc_html((string) ($z['t'] ?? '')) . ' · passend: ' . esc_html(implode(', ', array_map(fn($q) => ($namen[$q] ?? '') ?: (string) $q, (array) ($z['n'] ?? [])))) . '</li>'; }
        return $h . '</ul><form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="lernen"><input type="hidden" name="sab_form" value="lernen_done_leer"><button class="button button-small">Liste leeren</button></form></details>';
    }

    /** Reiter „Lernen“: Statistik, Gewichte, Ausfallsimulation. */
    public static function lernen_html(): string {
        $ld = SAB::lern_daten(); $w = $ld['w']; $land = SAB::land(''); $d = (array) SAB::uebersicht_daten($land, false); $namen = SAB::produkte();
        $sim = (array) get_option('sab_lern_sim', []);
        $pl = array_values(array_filter(array_column($ld['log'], 'p'), fn($p) => is_numeric($p))); $letzte = array_slice($pl, -30); $e1 = count(array_filter($letzte, fn($p) => (int) $p === 1));
        $h = '<h2>Lernen: Ausfall simulieren</h2><p class="description">Ein Produkt wird nur zum Üben als ausgefallen angenommen (es wird nichts geändert). Du sagst, welcher Vorschlag passt; daraus verschiebt das Plugin die Gewichte seiner Auswahl (Titelähnlichkeit, Produktart, Preis, Score, Provision, Lieferung). Gespeichert werden nur diese Gewichte, keine Besucherdaten. Ab ' . SAB::LERN_AKTIV_AB . ' Runden fließen sie in die Reihenfolge im Austausch ein.</p>';
        $h .= '<p><strong>Runden:</strong> ' . $ld['runden'] . ' · <strong>Platz 1 gewählt (letzte ' . count($letzte) . '):</strong> ' . ($letzte ? round(100 * $e1 / count($letzte)) . ' %' : '–') . ' · <strong>Einfluss auf den Austausch:</strong> ' . (SAB::lern_aktiv() ? '<span style="color:#1a7f37">aktiv</span>' : 'noch nicht aktiv') . '</p><table class="widefat striped" style="max-width:560px"><tbody>';
        foreach ($w as $k => $g) { $h .= '<tr><td style="width:180px">' . esc_html(SAB::LERN_NAMEN[$k]) . '</td><td><span style="display:inline-block;height:12px;width:' . (int) round(100 * $g) . 'px;background:#2271b1"></span> ' . esc_html(str_replace('.', ',', (string) round($g, 2))) . '</td></tr>'; }
        $h .= '</tbody></table><form method="post" style="margin:8px 0">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="lernen"><input type="hidden" name="sab_form" value="lernen_reset"><button class="button button-small">Gewichte zurücksetzen</button></form>';
        $h .= '<h3>Lernstand teilen</h3><p class="description">Export enthält nur die sechs Gewichte, die Rundenzahl und die Version, keine Produkte, Artikel oder Besucherdaten. Eine fremde Lerndatei einfügen mischt ihre Gewichte nach Rundenzahl ein.</p><textarea readonly rows="3" class="large-text code" onclick="this.select()">' . esc_textarea(self::lern_export()) . '</textarea>'
            . '<form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="lernen"><input type="hidden" name="sab_form" value="lernen_import"><textarea name="sab_lern_json" rows="3" class="large-text code" placeholder="Lerndatei der anderen Seite hier einfügen"></textarea><p><button class="button">Importieren</button></p></form>'
            . '<form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="lernen"><input type="hidden" name="sab_form" value="lernen_repo"><p><label><input type="checkbox" name="sab_lern_repo" value="1"' . (get_option('sab_lern_repo') ? ' checked' : '') . '> Gemeinsame Lerndatei aus dem Repo täglich abrufen (reiner Download, es werden keine Daten gesendet)</label> <button class="button">Speichern</button> <button class="button" name="sab_jetzt" value="1">Jetzt abrufen</button></p></form>';
        $fm = function (string $form, array $extra = [], string $text = '', string $klasse = 'button') { $i = ''; foreach ($extra as $k => $v) { $i .= '<input type="hidden" name="' . esc_attr($k) . '" value="' . esc_attr((string) $v) . '">'; } return '<form method="post" style="display:inline">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="lernen"><input type="hidden" name="sab_form" value="' . $form . '">' . $i . '<button class="' . $klasse . '">' . esc_html($text) . '</button></form> '; };
        // Gewichte von Hand einstellen (Alexander 24.11.): Standard bleibt, das Lernen verschiebt sie weiter
        $gf = '<h3>Gewichte von Hand einstellen</h3><p class="description">Wie wichtig ist was bei der Frage „passt dieses Produkt als Ersatz?“ (Titelähnlichkeit, Produktart, Preisnähe) und bei der Reihenfolge der Vorschläge (Score, Provision, Lieferung/Prime)? 0 bis 3, größer = wichtiger.</p><form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="lernen"><input type="hidden" name="sab_form" value="lernen_gewichte"><p>';
        foreach (SAB::LERN_NAMEN as $k => $nm) { $gf .= '<label style="display:inline-block;margin:0 12px 6px 0">' . esc_html($nm) . ' <input type="number" step="0.1" min="0" max="3" style="width:70px" name="sab_lw[' . esc_attr($k) . ']" value="' . esc_attr((string) round((float) $w[$k], 2)) . '"></label>'; }
        $h .= $gf . '<button class="button">Gewichte speichern</button></p></form>';
        if (empty($sim['alt'])) {
            $schw = self::lern_schwelle(); $trotz = (array) get_option('sab_trotz', []); $sc = [];
            foreach (SAB::alle_asins() as $a) { if (isset($d['items'][$a])) { $sc[$a] = (int) SAB::score(array_merge($d['items'][$a], ['trotz' => isset($trotz[$a])]))[0]; } }
            $fertig = (array) get_option('sab_lern_done', []); asort($sc); $schwach = array_keys(array_filter($sc, fn($v, $k) => $v < $schw && !isset($fertig[$k]), ARRAY_FILTER_USE_BOTH)); $fund = SAB::fundstellen($schwach);
            $h .= '<h3>Produkte mit schwachem Score</h3><form method="post" style="margin:6px 0">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="lernen"><input type="hidden" name="sab_form" value="lernen_schwelle"><label>Zeige Produkte mit Score unter <input type="number" min="1" max="100" style="width:70px" name="sab_lern_schwelle" value="' . (int) $schw . '"></label> <button class="button">Übernehmen</button></form>';
            if (!$schwach) { return $h . '<p><em>Keine offenen Produkte unter dieser Schwelle.</em></p>' . self::lernen_erledigt_html($namen); }
            $h .= '<p class="description">' . count($schwach) . ' Produkte, schwächste zuerst. „Testen“ zeigt das Produkt groß und dazu bis zu 12 Ersatzvorschläge; es wird nichts geändert.</p><table class="widefat striped" style="max-width:1100px"><thead><tr><th></th><th>Produkt</th><th>Score</th><th>Daten</th><th>Seiten</th><th></th></tr></thead><tbody>';
            foreach (array_slice($schwach, 0, 40) as $a) {
                $x = (array) $d['items'][$a];
                $h .= '<tr><td style="width:72px">' . self::amazon_link($a, SAB::mini_bild($a, $x)) . '</td><td>' . self::amazon_link($a, '<strong>' . esc_html(SAB::anzeige_name($a, $d, [])) . '</strong> &#8599;', 'color:#2271b1;text-decoration:none') . '<br><code>' . esc_html($a) . '</code></td><td><strong>' . (int) $sc[$a] . '</strong></td><td><small>' . self::lern_datenzeile($x) . '</small></td><td>' . count((array) ($fund[$a] ?? [])) . '</td><td>' . $fm('lernen_start', ['sab_alt' => $a], 'Testen', 'button button-primary') . '</td></tr>';
            }
            return $h . '</tbody></table>' . (count($schwach) > 40 ? '<p class="description">Die ersten 40 sind gezeigt; Schwelle senken, um die schlechtesten zuerst zu sehen.</p>' : '') . self::lernen_erledigt_html($namen);
        }
        $alt = (string) $sim['alt']; $liste = (array) $sim['liste']; $pos = (int) ($sim['pos'] ?? 0); $xa = (array) ($d['items'][$alt] ?? []); $trotz = (array) get_option('sab_trotz', []);
        $sca = $xa ? (int) SAB::score(array_merge($xa, ['trotz' => isset($trotz[$alt])]))[0] : 0;
        $h .= '<div style="border:2px solid #b32d2e;background:#fff8f8;padding:12px 16px;margin:12px 0"><h3 style="margin-top:0">Dieses Produkt soll ersetzt werden:</h3><div style="display:flex;gap:16px;align-items:center">' . self::amazon_link($alt, SAB::mini_bild($alt, $xa, 140)) . '<div><p style="font-size:15px;margin:0 0 4px">' . self::amazon_link($alt, '<strong>' . esc_html(SAB::anzeige_name($alt, $d, [])) . '</strong> &#8599;', 'color:#2271b1;text-decoration:none') . ' <code>' . esc_html($alt) . '</code></p><p style="margin:0 0 4px">Score <strong>' . $sca . '</strong>' . (isset($xa['preis']) && $xa['preis'] !== '' ? ' · ' . esc_html((string) $xa['preis']) : '') . '</p><p style="margin:0"><small>' . self::lern_datenzeile($xa) . '</small></p></div></div></div>';
        $h .= '<div style="border:2px solid #2271b1;background:#fff;padding:8px 16px;margin:12px 0"><h3>Welcher Vorschlag passt als Ersatz?</h3><div style="display:flex;flex-wrap:wrap;gap:12px">';
        $gezeigt = 0;
        $kachel = function (string $t, string $v) { return '<span style="flex:1 1 90px;min-width:90px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px;padding:4px 6px;text-align:center"><span style="display:block;font-size:11px;color:#50575e">' . esc_html($t) . '</span><span style="display:block;font-size:18px;font-weight:700">' . esc_html($v) . '</span></span>'; };
        $h .= '<form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="lernen"><input type="hidden" name="sab_form" value="lernen_passt"><div style="display:flex;flex-wrap:wrap;gap:12px">';
        foreach (array_slice($liste, $pos, SAB::LERN_ANZAHL, true) as $i => $c) {
            $a = (string) $c['asin']; $x = (array) ($d['items'][$a] ?? []); $f = (array) ($c['f'] ?? []); $gezeigt++;
            $pc = function (string $k) use ($f) { return round(100 * (float) ($f[$k] ?? 0)) . ' %'; };
            $st = isset($x['sterne']) && $x['sterne'] !== null ? '★ ' . str_replace('.', ',', (string) $x['sterne']) : '★ –';
            $an = isset($x['anzahl']) && $x['anzahl'] !== null ? (string) (int) $x['anzahl'] : '–';
            $lt = isset($x['liefertage']) && $x['liefertage'] !== null ? 'Ø ' . str_replace('.', ',', (string) round((float) $x['liefertage'], 1)) . ' Tage' : '–';
            $h .= '<div style="border:1px solid #c3c4c7;padding:10px;flex:1 1 320px;max-width:100%;box-sizing:border-box"><div style="display:flex;gap:10px;align-items:center">' . self::amazon_link($a, SAB::mini_bild($a, $x)) . '<span style="flex:1;min-width:0">' . self::amazon_link($a, '<strong>' . esc_html(($namen[$a] ?? '') ?: SAB::kurzname_aus_titel((string) ($x['titel'] ?? ''))) . '</strong> &#8599;', 'color:#2271b1;text-decoration:none') . '<br><small>' . esc_html((string) ($x['preis'] ?? '')) . ' · <code>' . esc_html($a) . '</code></small></span><span style="text-align:center;flex:none"><span style="display:block;font-size:34px;line-height:1;font-weight:800;color:#2271b1">' . (int) ($c['score'] ?? 0) . '</span><small>Score</small></span></div>'
                . '<div style="display:flex;flex-wrap:wrap;gap:6px;margin:8px 0">' . $kachel('Titel', $pc('titel')) . $kachel('Produktart', $pc('art')) . $kachel('Preis', $pc('preis')) . $kachel('Provision', $pc('prov')) . $kachel('Lieferung/Prime', $pc('liefer')) . '</div>'
                . '<div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px">' . $kachel('Sterne', $st) . $kachel('Bewertungen', $an) . $kachel('Lieferzeit', $lt) . '</div>'
                . '<p style="margin:4px 0"><small>' . self::lern_datenzeile($x) . '</small></p>'
                . '<label style="display:block;font-size:16px;font-weight:600;padding:6px 0"><input type="checkbox" name="sab_rang[]" value="' . (int) $i . '" style="width:22px;height:22px;margin-right:8px"> passt</label></div>';
        }
        $h .= '</div>' . ($gezeigt ? '<p><button class="button button-primary button-large">Auswahl speichern (alle angehakten passen)</button></p>' : '') . '</form>';
        $h .= '<p>' . ($gezeigt ? $fm('lernen_keiner', ['sab_pos' => $pos], 'keiner davon passt') : '<em>Keine weiteren Vorschläge.</em> ') . $fm('lernen_ende', [], 'Simulation beenden') . '</p></div>' . self::lernen_erledigt_html($namen);
        return $h;
    }

    /** Schwelle für „schwacher Score“ im Reiter Lernen (Standard 40). */
    public static function lern_schwelle(): int { return max(1, min(100, (int) get_option('sab_lern_schwelle', 40))); }

    /** Link zur Amazon-Produktseite im Land dieser Webseite (Backend, ohne Partner-Tag, damit eigene Klicks nicht zählen). */
    public static function amazon_link(string $asin, string $inner, string $stil = 'text-decoration:none;color:inherit'): string {
        $l = SAB::land(''); if (!isset(SAB::LAENDER[$l]) || !preg_match('/^[A-Z0-9]{10}$/', $asin)) { return $inner; }
        return '<a href="' . esc_url('https://' . SAB::LAENDER[$l][0] . '/dp/' . $asin) . '" target="_blank" rel="noopener noreferrer" title="Bei Amazon ansehen" style="' . $stil . '">' . $inner . '</a>';
    }

    /** Kurze Datenzeile eines Produkts wie in der Übersicht: Sterne, Prime, Lieferzeit, Versand, Provision. */
    public static function lern_datenzeile(array $x): string {
        $t = [];
        $t[] = isset($x['sterne']) && $x['sterne'] !== null ? '&#9733; ' . esc_html(str_replace('.', ',', (string) $x['sterne'])) . ' (' . (int) ($x['anzahl'] ?? 0) . ')' : 'Sterne fehlen';
        $t[] = SAB::prime_zeichen($x['prime'] ?? null, !empty($x['prime_unsicher']));
        $t[] = isset($x['liefertage']) && $x['liefertage'] !== null ? '&#128666; ' . esc_html(str_replace('.', ',', (string) round((float) $x['liefertage'], 1))) . ' T' : 'Lieferzeit fehlt';
        $t[] = isset($x['lieferkosten']) && $x['lieferkosten'] !== null ? ((float) $x['lieferkosten'] <= 0 ? 'Versand gratis' : 'Versand ' . esc_html(str_replace('.', ',', (string) $x['lieferkosten']))) : 'Versand ?';
        $pv = SAB::provision_satz($x); $t[] = $pv !== null ? esc_html(str_replace('.', ',', (string) $pv)) . ' % Prov.' : 'Provision fehlt';
        return implode(' · ', $t);
    }

    /** Produkte, die auf mehr als einer Seite stehen und einen niedrigen Score haben (schwächste zuerst). @param array<string,int> $scores @param array<string,int> $seiten @return string[] */
    public static function ersatz_auftraege(array $scores, array $seiten, int $schwelle = SAB::ERSATZ_SCORE, int $min_seiten = 2): array {
        $o = [];
        foreach ($scores as $a => $sc) { if (($seiten[$a] ?? 0) >= $min_seiten && $sc < $schwelle) { $o[(string) $a] = (int) $sc; } }
        asort($o);
        return array_keys($o);
    }

    /** Suchauftrag für die PC-/Mac-Sitzung: oft verwendete Produkte mit niedrigem Score; Ergebnis im Format der Ersatz-Datenbank plus Handdaten (8 Felder). */
    public static function ersatz_auftrag_html(array $d): string {
        $land = SAB::land(''); $trotz = (array) get_option('sab_trotz', []); $namen = SAB::produkte(); $sc = []; $alle = SAB::alle_asins();
        foreach ($alle as $a) { if (isset($d['items'][$a])) { $sc[$a] = (int) SAB::score(array_merge($d['items'][$a], ['trotz' => isset($trotz[$a])]))[0]; } }
        $fund = SAB::fundstellen(array_keys($sc)); $seiten = []; foreach ($fund as $a => $f) { $seiten[$a] = count($f); }
        $schw = self::lern_schwelle(); $liste = self::ersatz_auftraege($sc, $seiten, $schw, 1);   // alle Produkte unter der Schwelle aus dem Reiter Lernen, auch wenn sie nur auf einer Seite stehen
        if (!$liste) { return '<p class="description">Gezielte Ersatzsuche: keine Produkte mit Score unter ' . $schw . '.</p>'; }
        $host = preg_replace('#^www\.#', '', strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST))); $dat = gmdate('Y-m-d');
        $p = "Aufgabe: Suche bei Amazon (" . SAB::LAENDER[$land][0] . ") für die folgenden Produkte der Seite $host je 8 bis 12 Ersatzprodukte, möglichst fast dasselbe Produkt (ähnlicher Titel, gleiche Produktart, ähnlicher Preis), die besser sind (mehr Sterne, mehr Bewertungen, Prime oder schnelle Lieferung, niedrige Lieferkosten, hohe Provision). Regeln: mindestens ca. 4 Sterne und 30 Bewertungen, lieferbar, keine tötenden oder verletzenden Produkte (keine Netze, Fallen, Gift, Kieselgur, Eierschalen), möglichst auch in UK/USA (ggf. CA/AU) erhältlich. Lies für jeden Ersatz die Handdaten und die Provision (SiteStripe) aus.\n\n"
           . "Ausgabe 1 (Ersatz-Datenbank), je Ersatz eine Zeile: `Produktart | $land | ASIN | neu | $dat | Quelle`. Produktart = die ALTE ASIN des Produkts unten.\nAusgabe 2 (Handdaten), je Ersatz eine Zeile: `ASIN | Sterne | Anzahl | Prime ja/nein | Lieferzeit je Stadt | $dat | Provision % | Lieferkosten (Betrag, 0 oder gratis)`.\nNichts live ändern; die Zeilen gehen an den Plugin-Thread.\n\nProdukte (" . count($liste) . "):\n";
        foreach (array_slice($liste, 0, 40) as $i => $a) { $p .= ($i + 1) . '. ' . $a . ' | ' . trim(preg_replace('/\s+/', ' ', ($namen[$a] ?? '') ?: mb_substr((string) ($d['items'][$a]['titel'] ?? ''), 0, 90))) . ' | Score ' . $sc[$a] . ' | auf ' . $seiten[$a] . " Seiten\n"; }
        return '<h4>Gezielte Ersatzsuche (' . count($liste) . ' Produkte)</h4><p class="description">Produkte mit einem Score unter ' . $schw . ' (Schwelle im Reiter Lernen). Auftrag für die PC-/Mac-Sitzung, zum Kopieren:</p><textarea readonly rows="8" class="large-text code">' . esc_textarea($p) . '</textarea>';
    }

    /** Übersicht der Ersatz-Datenbank: Score und Handdaten je Eintrag, Knopf „geprüft“, und Lücken (Produktarten mit weniger als zwei Ersatzprodukten im Land dieser Webseite). */
    public static function ersatz_html(): string {
        $liste = SAB::ersatz_liste(); $land = SAB::land(''); $d = (array) SAB::uebersicht_daten($land, false); $namen = SAB::produkte(); $trotz = (array) get_option('sab_trotz', []);
        $h = '<h4>Stand der Ersatz-Datenbank (' . count($liste) . ' Einträge, Land dieser Webseite: ' . esc_html($land) . ')</h4>';
        if ($liste) {
            $h .= '<table class="widefat striped" style="max-width:980px"><thead><tr><th>Produktart</th><th>Land</th><th>Produkt</th><th>Score</th><th>Daten</th><th>Status</th></tr></thead><tbody>';
            foreach ($liste as $e) {
                $x = $d['items'][$e['asin']] ?? null; $sc = $x ? SAB::score(array_merge($x, ['trotz' => isset($trotz[$e['asin']])]))[0] : null; $t = [];
                if ($x) {
                    if (isset($x['sterne']) && $x['sterne'] !== null) { $t[] = '&#9733; ' . esc_html(str_replace('.', ',', (string) $x['sterne'])) . ' (' . (int) ($x['anzahl'] ?? 0) . ')'; } else { $t[] = 'Sterne fehlen'; }
                    $t[] = SAB::prime_zeichen($x['prime'] ?? null, !empty($x['prime_unsicher']));
                    $t[] = isset($x['liefertage']) && $x['liefertage'] !== null ? '&#128666; ' . esc_html(str_replace('.', ',', (string) round((float) $x['liefertage'], 1))) . ' T' : 'Lieferzeit fehlt';
                    $t[] = isset($x['lieferkosten']) && $x['lieferkosten'] !== null ? ((float) $x['lieferkosten'] <= 0 ? 'Versand gratis' : 'Versand ' . esc_html(str_replace('.', ',', (string) $x['lieferkosten']))) : 'Versand ?';
                    $pv = SAB::provision_satz($x); $t[] = $pv !== null ? esc_html(str_replace('.', ',', (string) $pv)) . ' % Prov.' : 'Provision fehlt';
                }
                $knopf = '<form method="post" style="display:inline">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="score"><input type="hidden" name="sab_form" value="ersatz_pruef"><input type="hidden" name="sab_art" value="' . esc_attr($e['art']) . '"><input type="hidden" name="sab_land" value="' . esc_attr($e['land']) . '"><input type="hidden" name="sab_asin" value="' . esc_attr($e['asin']) . '"><input type="hidden" name="sab_status" value="' . ($e['status'] === 'geprüft' ? 'neu' : 'geprüft') . '"><button class="button button-small">' . ($e['status'] === 'geprüft' ? 'Prüfung zurücknehmen' : 'als geprüft markieren') . '</button></form>';
                $h .= '<tr><td>' . esc_html($e['art']) . '</td><td>' . esc_html($e['land']) . '</td><td><code>' . esc_html($e['asin']) . '</code> ' . esc_html(($namen[$e['asin']] ?? '') ?: mb_substr((string) ($x['titel'] ?? ''), 0, 60)) . '</td><td>' . ($sc === null ? '<em>Amazon-Daten fehlen noch</em>' : (int) $sc) . '</td><td><small>' . ($t ? implode(' · ', $t) : '') . '</small></td><td>' . ($e['status'] === 'geprüft' ? '<strong style="color:#1a7f37">geprüft</strong> ' : 'neu ') . $knopf . '</td></tr>';
            }
            $h .= '</tbody></table>';
        }
        $luecken = [];
        foreach (SAB::gruppen() as $name => $asins) {
            $n = 0; foreach ($liste as $e) { if ($e['land'] === $land && $e['status'] === 'geprüft' && mb_strtolower($e['art']) === mb_strtolower($name)) { $n++; } }
            if ($n < 2) { $luecken[] = '<li><strong>' . esc_html($name) . '</strong>: ' . $n . ' geprüft' . ($n === 0 ? ' (keine Reserve)' : ' (nur eine Reserve)') . '</li>'; }
        }
        $h .= self::ersatz_auftrag_html($d);
        if ($luecken) { $h .= '<p><strong>Lücken</strong> (Produktarten mit weniger als zwei geprüften Ersatzprodukten im Land ' . esc_html($land) . '):</p><ul style="columns:2;max-width:860px">' . implode('', array_slice($luecken, 0, 60)) . '</ul>'; }
        return $h;
    }

    /** Sucht einen Schlüssel beliebig tief (für Felder, deren genaue Lage Amazon ändern kann, z. B. isPrimeEligible). */
    public static function finde(array $a, string $key) {
        foreach ($a as $k => $v) {
            if ($k === $key) { return $v; }
            if (is_array($v) && ($r = self::finde($v, $key)) !== null) { return $r; }
        }
        return null;
    }

    /** Roter Hinweis auf den Seiten des Plugins, solange Produkte offen sind, die Amazon nicht mehr kennt. */
    public static function alarm_hinweis(): void {
        if (!function_exists('current_user_can') || !current_user_can('manage_options') || strpos((string) ($_GET['page'] ?? ''), 'sab') !== 0) { return; }
        $ab_ = (array) get_option('sab_score_abfall', []);
        if ($ab_) { echo '<div class="notice notice-info inline" style="padding:4px 12px;margin:6px 0"><p style="margin:2px 0"><small>' . count($ab_) . ' Produkt(e) mit Score-Abfall (nur ein Hinweis, kein Muss): <a href="' . esc_url(admin_url('admin.php?page=sab-austausch')) . '">im Austausch ansehen</a></small></p></div>'; }
        $al = (array) get_option('sab_alarm', []); if (!$al) { return; }
        echo '<div class="notice notice-info inline" style="padding:4px 12px;margin:6px 0"><p style="margin:2px 0"><small>' . count($al) . ' Produkt(e), die Amazon nicht mehr kennt (nur ein Hinweis): <a href="' . esc_url(admin_url('admin.php?page=sab-austausch')) . '">im Austausch ansehen</a></small></p></div>';
    }

    /** Produkte ohne Handdaten oder mit Handdaten älter als 30 Tage: [ASIN => Hinweis]. */
    public static function handdaten_fehlen(array $d): array {
        $m = SAB::manuell_daten(); $out = [];
        $erledigt = array_flip(array_merge(array_keys(SAB::tausch_regeln()), array_column((array) get_option('sab_tausch_log', []), 'alt')));   // schon ersetzt: nicht mehr messen
        foreach (SAB::alle_asins() as $a) {
            if (isset($erledigt[$a])) { continue; }
            $it = $d['items'][$a] ?? null;
            $weg = !$it || (empty($it['lieferbar']) && empty($it['trotz'])) || ($it['status'] ?? '') === 'OUT_OF_STOCK' || ($it['preis'] ?? '') === '';
            if (isset($m[$a]) && (!empty($m[$a]['gelesen_weg']) || ($weg && (string) ($m[$a]['manuell_stand'] ?? '') !== ''))) { continue; }   // einmal gelesen und bei Amazon nicht verfügbar: bleibt weg, nicht erneut suchen
            if (!isset($m[$a])) { $out[$a] = 'keine Handdaten'; continue; }
            $st = (string) ($m[$a]['manuell_stand'] ?? ''); $t = $st !== '' ? strtotime($st) : false;
            if (!$t) { $out[$a] = 'ohne Datum'; }
            elseif (time() - $t > 30 * DAY_IN_SECONDS) { $out[$a] = 'Stand ' . $st . ', älter als 30 Tage'; }
            else {
                $fehlt = [];
                if ($m[$a]['sterne'] === null && empty($m[$a]['ohne_bewertung'])) { $fehlt[] = 'Sterne'; }
                if ($m[$a]['liefertage'] === null) { $fehlt[] = 'Lieferzeit'; }
                if ($fehlt) { $out[$a] = 'es fehlen: ' . implode(', ', $fehlt); }
            }
        }
        return $out;
    }

    /** Zeichnet den Verlauf der Scores als kleine Balken (Sparkline) nach Farbe. */
    public static function sparkline(array $reihe): string {
        if (!$reihe) { return ''; }
        $h = '<span class="sab-spark" title="Score pro Tag, letzte ' . count($reihe) . ' Tage">';
        foreach (array_slice($reihe, -30) as $v) { $h .= '<i style="height:' . max(2, (int) round(max(0, min(100, $v)) * 0.16)) . 'px;background:' . SAB::score_farbe((int) $v) . '"></i>'; }
        return $h . '</span>';
    }

    /** Potenzial zum Ausbauen: guter Score, sauber lieferbar, wenige Seiten; Favoriten zählen mehr. [Zahl, Begründung] */
    public static function potenzial(array $x, int $score, int $seiten, bool $fav): array {
        $nicht = empty($x['trotz']) && (empty($x['lieferbar']) || ($x['status'] ?? '') === 'OUT_OF_STOCK' || ($x['preis'] ?? '') === '');
        if ($nicht || $score < 60) { return [0, '']; }
        if (array_key_exists('manuell_stand', $x) && ($x['prime'] ?? null) === null && empty($x['prime_unsicher'])) { return [0, '']; }
        if (isset($x['liefertage']) && $x['liefertage'] !== null && (float) $x['liefertage'] > 7) { return [0, '']; }
        if ($seiten >= 10) { return [0, 'kommt schon auf ' . $seiten . ' Seiten vor']; }
        $p = (int) round(($score - 50) * (10 - $seiten) / 10 * ($fav ? 1.5 : 1));
        return [$p, 'Score ' . $score . ', erst auf ' . $seiten . ' Seiten' . ($fav ? ', Favorit' : '')];
    }

    /** Einstellbare Werte der Dringlichkeit (Reiter Score). */
    public static function dringlichkeit_werte(): array {
        $o = (array) get_option('sab_dringlichkeit', []); $out = [];
        foreach (SAB::DRINGLICHKEIT_STANDARD as $k => $std) { $out[$k] = isset($o[$k]) && is_numeric($o[$k]) ? (float) $o[$k] : $std; }
        return $out;
    }

    public static function tausch_dringlichkeit(array $x, int $score, bool $braucht_bild = true): int {
        $nicht = empty($x['trotz']) && (empty($x['lieferbar']) || ($x['status'] ?? '') === 'OUT_OF_STOCK' || ($x['preis'] ?? '') === '');
        if ($nicht || ($braucht_bild && array_key_exists('bilder', $x) && empty($x['bilder']) && empty($x['bild']))) { return 100; }   // nicht lieferbar, kein Preis oder kein Bild
        $q = self::dringlichkeit_werte();
        $primeUnklar = array_key_exists('manuell_stand', $x) && ($x['prime'] ?? null) === null;
        if ($primeUnklar && (($x['preis'] ?? '') === '' || ($x['kaufen'] ?? null) === false)) { return 100; }   // ohne Preis oder Buy Box und ohne Prime: wohl nicht mehr zu haben
        $d = max(0, $score < $q['schwelle'] ? (int) round(($q['schwelle'] - $score) * $q['faktor']) : 0);
        if (isset($x['liefertage']) && $x['liefertage'] !== null && (float) $x['liefertage'] > $q['tage']) { $d = max($d, $q['tage_dr']); }
        if (isset($x['sterne']) && $x['sterne'] !== null && (float) $x['sterne'] < $q['sterne']) { $d = max($d, $q['sterne_dr']); }
        return min(100, $d);
    }

    public static function scorezelle(array $x): string {
        [$p, $h] = SAB::score($x);
        $farbe = SAB::score_farbe($p);
        return '<strong style="color:' . $farbe . ';font-size:1.2em">' . $p . '</strong>' . ($h !== '' ? '<br><small>' . esc_html($h) . '</small>' : '');
    }

    /** Sortieren per Klick auf die Überschrift und feststehende Kopfzeile für alle Tabellen mit der Klasse „sab-sort2“. */
    public static function tabellenhilfe(): string {
        return '<style>table.sab-sort2 thead th{position:sticky;top:32px;z-index:3;background:#f6f7f7;cursor:pointer;box-shadow:0 1px 0 #c3c4c7}table.sab-sort2 thead th.sab-auf:after{content:" \\25B2"}table.sab-sort2 thead th.sab-ab:after{content:" \\25BC"}</style>'
             . '<script>(function(){var sp=new URLSearchParams(location.search),sk=sp.get("sab_sort"),sd=sp.get("sab_dir")||"desc";function v(c){if(!c)return "";var d=c.getAttribute("data-v");if(d!==null)return d===""?"":parseFloat(d);var i=c.querySelector("input[type=checkbox]");if(i)return i.checked?1:0;var t=c.textContent.trim().toLowerCase();var n=parseFloat(t.replace(/\\./g,"").replace(",",".").replace(/[^0-9.\\-]/g,""));return isNaN(n)||!/^[^a-z]*[0-9]/.test(t)?t:n}'
             . 'document.querySelectorAll("table.sab-sort2").forEach(function(T){var H=T.tHead&&T.tHead.rows[0];if(!H)return;T.sabK=[];[].forEach.call(H.cells,function(th,i){if(sk&&th.getAttribute("data-sort")===sk){th.classList.add(sd==="asc"?"sab-auf":"sab-ab")}th.addEventListener("click",function(){if(th.getAttribute("data-sort")){var u=new URL(location.href),nd=(u.searchParams.get("sab_sort")===th.getAttribute("data-sort"))?(sd==="desc"?"asc":"desc"):"desc";u.searchParams.set("sab_sort",th.getAttribute("data-sort"));u.searchParams.set("sab_dir",nd);u.searchParams.set("sab_s","1");location.href=u.toString();return}var b=T.tBodies[0],r=[].slice.call(b.rows),d;'
             . 'var num=r.some(function(e){var x=v(e.cells[i]);return typeof x==="number"});var alt=T.sabK.filter(function(k){return k.i===i})[0];d=alt?-alt.d:(num?-1:1);'
             . '[].forEach.call(H.cells,function(x){x.classList.remove("sab-auf","sab-ab")});th.classList.add(d===1?"sab-auf":"sab-ab");'
             . 'T.sabK=[{i:i,d:d}].concat(T.sabK.filter(function(k){return k.i!==i}));'   // frühere Sortierungen bleiben als Zweit- und Drittordnung erhalten
             . 'r.sort(function(x,y){for(var q=0;q<T.sabK.length;q++){var k=T.sabK[q],a=v(x.cells[k.i]),c=v(y.cells[k.i]);if(a===""&&c!=="")return 1;if(c===""&&a!=="")return -1;if(a<c)return -k.d;if(a>c)return k.d}return 0});r.forEach(function(e){b.appendChild(e)})})})})})();</script>';
    }

    public static function sparzeile(array $x): string {
        $sp = (array) ($x['spar'] ?? []);
        if (empty($sp['streich']) && empty($sp['ersparnis'])) { return ''; }
        return '<br><small><s>' . esc_html($sp['streich'] ?: '') . '</s> ' . ($sp['ersparnis'] ? 'spart ' . esc_html($sp['ersparnis']) : '') . (isset($sp['prozent']) ? ' (' . (int) $sp['prozent'] . ' %)' : '') . '</small>';
    }

    public static function primezelle(array $x): string {
        return !empty($x['deal']) ? '<strong style="color:#c7511f">' . esc_html($x['deal']) . '</strong>' : '–';
    }

    /** Verkaufsrang je Kategorie: niedrig = wird oft gekauft. Grobe Farbe als Hinweis (Rang gilt nur innerhalb der Kategorie). */
    public static function rangzelle(array $x): string {
        $r = $x['rang'] ?? null; $k = (string) ($x['kategorie'] ?? '');
        if ($r === null && $k === '') { return '–'; }
        $farbe = $r === null ? '#555' : ($r <= 5000 ? '#1a7f37' : ($r <= 50000 ? '#b36b00' : '#a00'));
        return esc_html($k) . ($r !== null ? '<br><strong style="color:' . $farbe . '">Platz ' . number_format((int) $r, 0, ',', '.') . '</strong>' : '');
    }

    /** Zelle „Prov.“ der Übersicht: Satz der Kategorie und geschätzte Provision pro Verkauf. */
    public static function provisionszelle(array $x): string {
        $pv = SAB::provision_satz($x);
        if ($pv === null) { return '<td class="sab-zahl" data-v=""><span style="display:inline-block;padding:2px 8px;border-radius:10px;background:#fbe3e3;color:#a00;font-weight:700" title="Weder am Produkt (Handdaten, 7. Feld) noch in der Kategorietabelle (Reiter Score) steht ein Satz">fehlt</span></td>'; }
        [$bg, $fg] = $pv >= 7 ? ['#e3f4e7', '#1a7f37'] : ($pv >= 4 ? ['#fdf0d8', '#8a5a00'] : ['#fbe3e3', '#a00']);
        $pz = SAB::preiszahl((string) ($x['preis'] ?? '')); preg_match('/[€£$]/u', (string) ($x['preis'] ?? ''), $w);
        return '<td class="sab-zahl" data-v="' . $pv . '"><span style="display:inline-block;padding:2px 8px;border-radius:10px;font-size:15px;font-weight:700;background:' . $bg . ';color:' . $fg . '" title="' . (isset($x['provision']) && $x['provision'] !== null ? 'am Produkt gelesen (SiteStripe)' : 'laut Kategorie') . '">' . esc_html(str_replace('.', ',', (string) $pv)) . ' %</span>'
             . ($pz !== null ? '<br><small>≈ ' . esc_html(number_format($pz * $pv / 100, 2, ',', '.') . ' ' . ($w[0] ?? '')) . ' je Verkauf</small>' : '')
             . (isset($x['provision']) && $x['provision'] !== null && ($pk = SAB::provision_kategorie($x)) !== null && abs($pk - (float) $x['provision']) > 0.001 ? '<br><small style="color:#a00" title="Der am Produkt gelesene Satz weicht von der Kategorietabelle ab: Amazon hat Sätze geändert oder das Produkt ist eine Ausnahme">≠ Kategorie ' . esc_html(str_replace('.', ',', (string) $pk)) . ' %</small>' : '') . '</td>';
    }

    public static function lieferzelle(array $x): string {
        $st = (string) ($x['status'] ?? ''); $msg = trim((string) ($x['meldung'] ?? ''));
        if (!empty($x['trotz']) && ($st === 'OUT_OF_STOCK' || empty($x['lieferbar']))) { return '<strong style="color:#1a7f37">ja</strong><br><small>von dir auf Amazon geprüft (Schnittstelle meldet: ' . esc_html($msg ?: 'nicht auf Lager') . ')</small>'; }
        $zusatz = $msg !== '' ? '<br><small>' . esc_html($msg) . '</small>' : '';
        if (empty($x['lieferbar'])) { return '<strong style="color:#a00">nein</strong><br><small>Amazon liefert kein Angebot</small>'; }
        if (SAB::unklar($x)) {
            return '<strong style="color:#b36b00">unklar</strong><br><small>Amazon meldet „' . esc_html($msg ?: 'nicht auf Lager') . '“, aber ohne Preis und Verkäufer. Bitte auf Amazon selbst prüfen; das Plugin zeigt das Produkt weiter.' . (isset($x['rang']) && $x['rang'] <= 20000 ? ' Der Verkaufsrang ' . number_format((int) $x['rang'], 0, ',', '.') . ' spricht dafür, dass es lieferbar ist.' : '') . '</small>'
                 . '<details><summary><small>Rohdaten</small></summary><code style="font-size:10px;word-break:break-all">' . esc_html((string) ($x['roh'] ?? '')) . '</code></details>';
        }
        if ($st === 'OUT_OF_STOCK') {
            return '<strong style="color:#a00">nein</strong><br><small>Amazon: nicht auf Lager (Standard-Lieferort)</small>' . $zusatz
                 . '<details><summary><small>Rohdaten</small></summary><code style="font-size:10px;word-break:break-all">' . esc_html((string) ($x['roh'] ?? '')) . '</code></details>';
        }
        if ($st === 'IN_STOCK' || $st === '') { return 'ja' . $zusatz; }
        return '<strong style="color:#b36b00">eingeschränkt</strong><br><small>' . esc_html($st) . '</small>' . $zusatz; // z. B. Lieferzeit, Vorbestellung
    }

    /** Neue Produkte aus dem Tausch, deren Kurzname noch der automatische (oder keiner) ist. Erledigte verschwinden von selbst. */
    public static function name_offen_html(): string {
        $of = (array) get_option('sab_name_offen', []); if (!$of) { return ''; }
        $prod = SAB::produkte(); $rest = []; $zeilen = [];
        foreach ($of as $a => $auto) {
            $akt = (string) ($prod[$a] ?? '');
            if ($akt !== '' && $akt !== (string) $auto) { continue; }   // inzwischen ein eigener Name vergeben
            $rest[$a] = $auto;
            $zeilen[] = '<li><a href="' . esc_url('https://' . SAB::LAENDER[SAB::land('')][0] . '/dp/' . $a) . '" target="_blank" rel="noopener"><code>' . esc_html((string) $a) . '</code></a> · jetzt: ' . ($akt !== '' ? esc_html($akt) : '<em>kein Name</em>') . '</li>';
        }
        if (count($rest) !== count($of)) { update_option('sab_name_offen', $rest, false); }
        if (!$rest) { return ''; }
        return '<div class="notice notice-warning inline"><p><strong>Kurzname prüfen (' . count($rest) . '):</strong> Diese neu getauschten Produkte haben noch keinen eigenen Kurznamen (Stil „Produktart | Merkmal“). Die Mac-Sitzung trägt ihn bei „Produkte und Ersatzlisten“ ein.</p><ul style="margin-left:18px;list-style:disc">' . implode('', array_slice($zeilen, 0, 40)) . '</ul></div>';
    }

    public static function kurz_wort(string $t, int $n = 3): string {
        $w = preg_split('/\s+/u', trim(strip_tags($t)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return implode(' ', array_slice($w, 0, $n)) . (count($w) > $n ? ' …' : '');
    }

    /** Rote Warnung über fehlenden Produktbildern (Priorität vor allem anderen). Behobene Fälle verschwinden von selbst. */
    public static function bildfehler_html(): string {
        $l = (array) get_option('sab_bildfehler', []); if (!$l) { return ''; }
        $land = SAB::land(''); $rest = []; $nach = []; $budget = 4;
        foreach ($l as $k => $e) {
            $of_ = SAB::bild_noch_offen($e, $land, $budget); if ($of_ === false) { continue; }   // Bild ist inzwischen da
            if ($of_ === null) { $rest[$k] = $e; continue; }   // Abruf läuft noch: behalten, aber noch nicht melden
            if ((int) $e['post'] <= 0 || get_post_status((int) $e['post']) !== 'publish') { continue; }   // Vorschau außerhalb eines Artikels oder Artikel nicht mehr veröffentlicht: keine Warnung
            $rest[$k] = $e; $nach[$e['asin']][] = (int) $e['post'];
        }
        if (count($rest) !== count($l)) { update_option('sab_bildfehler', $rest, false); }
        if (!$rest || !$nach) { return ''; }   // nichts Gesichertes zu melden (Abrufe laufen noch): keine leere rote Meldung „(0 Produkte)“
        uasort($nach, fn($x, $y) => count($y) <=> count($x));   // die auf den meisten Seiten stehen zuerst
        $zeilen = [];
        foreach (array_slice($nach, 0, 40, true) as $asin => $posts) {
            $links = [];
            foreach (array_slice($posts, 0, 4) as $pid) {
                $c_ = (string) get_post_field('post_content', $pid); $o_ = SAB::stellen_gruppen($c_, (string) $asin); $nr = (int) ($o_[0] ?? 1);
                $tt = self::kurz_wort((string) (get_the_title($pid) ?: ('Beitrag ' . $pid)));
                $links[] = '<a href="' . esc_url(add_query_arg(['sab_zeige' => $asin, 'sab_nr' => $nr], (string) get_permalink($pid))) . '" target="_blank" rel="noopener" title="Seite ansehen, springt zur Stelle">' . esc_html($tt) . '</a> (<a href="' . esc_url(admin_url('post.php?post=' . (int) $pid . '&action=edit&sab_zeige=' . rawurlencode((string) $asin) . '&sab_nr=' . $nr)) . '" target="_blank" rel="noopener">Editor</a>)';
            }
            $alt_ = get_option("sab_alt_{$land}_{$asin}"); $ti = (string) (SAB::produkte()[$asin] ?? '') ?: (string) (is_array($alt_) ? ($alt_['titel'] ?? '') : '');
            $zeilen[] = '<li><a href="' . esc_url('https://' . SAB::LAENDER[$land][0] . '/dp/' . $asin) . '" target="_blank" rel="noopener"><code>' . esc_html($asin) . '</code></a>' . ($ti !== '' ? ' ' . esc_html(self::kurz_wort($ti, 8)) : '') . ' auf ' . count($posts) . ' Seite(n): ' . implode(', ', $links) . (count($posts) > 4 ? ' …' : '') . '</li>';
        }
        return '<div class="notice notice-error" style="border-left-width:8px"><p><strong>Produktbilder fehlen (' . count($nach) . ' Produkte):</strong> An diesen Stellen bekommen Besucher kein Bild. Das hat Vorrang vor allem anderen: Produkt ersetzen oder Bild bei Amazon prüfen.</p><ul style="margin-left:18px;list-style:disc">' . implode('', $zeilen) . '</ul><p><a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=sab-austausch')) . '">Zum Austausch: dringend tauschen</a></p></div>';
    }

    /** Erklärtext, den jeder Benutzer ausblenden (und wieder einblenden) kann. $schluessel: kurzer Name des Texts, $reiter: Reiter für den Rücksprung. */
    public static function hinweis_box(string $schluessel, string $reiter, string $html): string {
        $uid = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        $aus = (array) (((array) get_option('sab_hinweis_aus', []))[$uid] ?? []);
        // Die Knöpfe stehen oft in einem schon vorhandenen Formular des Reiters (keine verschachtelten Formulare): sie senden nur sab_hinweis=aus|an:Schlüssel.
        $f = static function (string $akt, string $text) use ($schluessel): string {
            return '<button class="button button-small" name="sab_hinweis" value="' . $akt . ':' . esc_attr($schluessel) . '">' . $text . '</button>';
        };
        if (in_array($schluessel, $aus, true)) { return '<p style="margin:4px 0"><small class="description">Erklärung ausgeblendet.</small> ' . $f('an', 'Erklärung einblenden') . '</p>'; }
        return '<div style="max-width:900px;padding:2px 12px;background:#f6f7f7;border-left:4px solid #2271b1;margin:8px 0">' . $html . '<p style="margin:4px 0 8px">' . $f('aus', 'Verstanden, ausblenden') . '</p></div>';
    }

    public static function hinweis_setzen(): void {
        if (!preg_match('/^(aus|an):([a-z0-9_]{1,30})$/', (string) wp_unslash($_POST['sab_hinweis'] ?? ''), $m)) { return; }
        $uid = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        $alle = (array) get_option('sab_hinweis_aus', []); $l = (array) ($alle[$uid] ?? []);
        $l = $m[1] === 'aus' ? array_values(array_unique(array_merge($l, [$m[2]]))) : array_values(array_diff($l, [$m[2]]));
        $alle[$uid] = $l; update_option('sab_hinweis_aus', $alle, false);
    }

    /** Fehlende Produktbilder zählen (nur Artikel, die noch veröffentlicht sind und deren Bild noch fehlt): [Produkte, Stellen]. */
    public static function bildfehler_zaehlen(): array {
        $l = (array) get_option('sab_bildfehler', []); if (!$l) { return [0, 0]; }
        $land = SAB::land(''); $asins = []; $stellen = 0; $budget = 1;
        foreach ($l as $e) {
            if (SAB::bild_noch_offen($e, $land, $budget) !== true) { continue; }
            if ((int) $e['post'] <= 0 || get_post_status((int) $e['post']) !== 'publish') { continue; }
            $asins[$e['asin']] = 1; $stellen++;
        }
        return [count($asins), $stellen];
    }

    /** Dashboard-Kasten in WordPress: fehlende Produktbilder auf einen Blick. */
    public static function dashboard_widget(): void {
        if (!current_user_can('edit_posts')) { return; }
        wp_add_dashboard_widget('sab_bilder', SAB::NAME . ': Produktbilder', [__CLASS__, 'dashboard_inhalt']);
    }

    public static function dashboard_inhalt(): void {
        $h = self::bildfehler_html();
        echo $h !== '' ? $h : '<p style="color:#1a7f37"><strong>Alle Produktbilder sind da.</strong></p>';
        echo '<p><a href="' . esc_url(admin_url('admin.php?page=sab-austausch')) . '">Zum Austausch</a> · <a href="' . esc_url(admin_url('admin.php?page=sab')) . '">Zur Übersicht</a></p>';
    }

    /** Roter Hinweis in jedem Admin-Bildschirm, solange irgendwo ein Produktbild fehlt (im Plugin selbst und im Dashboard steht die ausführliche Warnung). */
    public static function bild_hinweis(): void {
        if (!current_user_can('edit_posts')) { return; }
        $s = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($s && (strpos((string) $s->id, 'sab') !== false || $s->id === 'dashboard')) { return; }
        [$pr, $st] = self::bildfehler_zaehlen(); if ($pr === 0) { return; }
        echo '<div class="notice notice-error"><p><strong>' . esc_html(SAB::NAME) . ':</strong> ' . (int) $pr . ' Produkt(e) ohne Bild auf ' . (int) $st . ' Stelle(n) in Artikeln. <a href="' . esc_url(admin_url('admin.php?page=sab-austausch')) . '">Jetzt ansehen</a></p></div>';
    }

    /** Kurze Zeiten in Sekunden, ab einer Minute in Minuten. */
    public static function dauer_text(float $sek): string {
        return $sek < 60 ? (int) round($sek) . ' Sek.' : str_replace('.', ',', (string) round($sek / 60, 1)) . ' Min.';
    }

    public static function pruef_stand(array $lauf): array {
        $n = count($lauf['liste']); $pos = (int) $lauf['pos'];
        $e = $lauf['ergebnis'] ?? null;
        if (!empty($lauf['fertig'])) { $text = 'Fertig. ' . ($e['text'] ?? ''); }
        elseif ($lauf['phase'] === 'produkte') { $asin = (string) ($lauf['liste'][$pos] ?? ''); $name = ($asin !== '' ? (SAB::produkte()[$asin] ?? '') : ''); $text = 'Prüfe Produkt ' . min($n, $pos + 1) . ' von ' . $n . ($name !== '' ? ': ' . $name : ($asin !== '' ? ': ' . $asin : '')); }
        elseif ($lauf['phase'] === 'uebersicht') { $text = 'Alle ' . $n . ' Produkte sind geprüft. Jetzt wird die Übersicht bei Amazon aktualisiert (kann eine halbe Minute dauern) …'; }
        else { $text = 'Fast fertig, Ergebnis wird gespeichert …'; }
        return ['pos' => ($lauf['phase'] === 'produkte' ? $pos : ($lauf['phase'] === 'uebersicht' ? $n : $n + 1)), 'gesamt' => $n + 1, 'fertig' => !empty($lauf['fertig']), 'text' => $text];
    }

    public static function pruef_ajax_ok(): void {
        if (!current_user_can('manage_options') || !check_ajax_referer('sab_pruef', 'n', false)) { wp_send_json_error(['text' => 'Keine Berechtigung.'], 403); }
        if (function_exists('ignore_user_abort')) { ignore_user_abort(true); }
        if (function_exists('set_time_limit')) { @set_time_limit(120); }
    }

    public static function ajax_pruef_start(): void {
        self::pruef_ajax_ok();
        SAB::alte_bilder_loeschen();
        delete_transient('sab_alle_asins');
        $lauf = SAB::pruef_neuer_lauf();
        if (!$lauf['liste']) { wp_send_json_error(['text' => 'Es wurden keine Produkte zum Prüfen gefunden. Geprüft wird Amazon ' . SAB::LAENDER[$lauf['land']][0] . ' (Standardland in den Einstellungen): In den Artikeln müssen Links zu diesem Shop stehen oder Produkte in der Produktliste. Bitte Standardland und Partner-IDs prüfen.']); }
        update_option('sab_pruef_lauf', $lauf, false);
        wp_send_json_success(self::pruef_stand($lauf));
    }

    public static function ajax_pruef_schritt(): void {
        self::pruef_ajax_ok();
        $lauf = get_option('sab_pruef_lauf');
        if (!is_array($lauf) || !isset($lauf['liste'])) { wp_send_json_error(['text' => 'Keine Prüfung gestartet.']); }
        if (empty($lauf['fertig'])) {
            if ($lauf['phase'] === 'produkte') {
                $ende = microtime(true) + 15; $n = count($lauf['liste']);
                while ($lauf['pos'] < $n && microtime(true) < $ende) { SAB::pruef_eins((string) $lauf['liste'][$lauf['pos']], $lauf); $lauf['pos']++; }
                if ($lauf['pos'] >= $n) { $lauf['phase'] = 'uebersicht'; }
            } elseif ($lauf['phase'] === 'uebersicht') {
                SAB::uebersicht_holen($lauf['land']);   // hält den täglichen Score-Verlauf fest
                $lauf['phase'] = 'abschluss';
            } else {
                SAB::pruef_abschluss($lauf);
                $lauf['fertig'] = true;
                $text = count($lauf['liste']) . ' Produkte geprüft, ' . $lauf['ok'] . ' in Ordnung, ' . $lauf['schlecht'] . ' ausgefallen' . ($lauf['neu'] ? ' (neu: ' . count($lauf['neu']) . ')' : '') . ($lauf['unerreichbar'] ? ', ' . $lauf['unerreichbar'] . ' von Amazon nicht erreichbar' : '') . '.';
                $lauf['ergebnis'] = ['ts' => time(), 'dauer' => time() - (int) $lauf['id'], 'text' => $text];
                update_option('sab_pruef_ergebnis', $lauf['ergebnis'], false);
            }
            update_option('sab_pruef_lauf', $lauf, false);
        }
        wp_send_json_success(self::pruef_stand($lauf));
    }

    /** Oberer Teil des Reiters „Ausfälle und Wartung“: Prüfung mit Fortschritt, von dir markierte Produkte, Seiten mit vielen Links, Liste der Ausfälle. */
    public static function ausfall_html(): string {
        ob_start();
        echo self::pruef_html();
        $ers = array_keys(array_filter((array) get_option('sab_marken', []), fn($t) => $t === 'ers'));
        if ($ers) {   // schon getauscht (Regel oder Festschreibung) oder in keinem Artikel mehr: nicht mehr aufführen
            $erledigt = array_merge(array_keys(SAB::tausch_regeln()), array_column((array) get_option('sab_tausch_log', []), 'alt'));
            $ers = array_values(array_filter($ers, fn($a) => !in_array($a, $erledigt, true)));
            $fs = $ers ? SAB::fundstellen($ers) : [];
            $ers = array_values(array_filter($ers, fn($a) => !empty($fs[$a])));
        }
        if ($ers) {
            $namen = SAB::produkte();
            echo '<h2>Bitte austauschen (von dir markiert)</h2><ul>';
            foreach ($ers as $a) { echo '<li><code>' . esc_html($a) . '</code> ' . esc_html($namen[$a] ?? '') . ' <small>(auf ' . count($fs[$a]) . ' Seiten)</small></li>'; }
            echo '</ul><p class="description">Nimm den Reiter „Austausch“, dann gilt der Ersatz überall. Getauschte Produkte und solche, die in keinem Artikel mehr stehen, verschwinden aus dieser Liste.</p>';
        }
        $lw = array_filter((array) get_option('sab_linkwarnung', []), fn($x) => ($x['n'] ?? 0) >= SAB::LINK_WARNUNG);
        if ($lw) {
            echo '<div class="notice notice-warning inline"><p><strong>Seiten mit ' . SAB::LINK_WARNUNG . ' oder mehr Partnerlinks:</strong></p><ul>';
            foreach ($lw as $pid => $x) {
                echo '<li><a href="' . esc_url((string) get_permalink((int) $pid)) . '">' . esc_html((string) get_the_title((int) $pid)) . '</a>: ' . (int) $x['n'] . ' Links</li>';
            }
            echo '</ul></div>';
        }
        echo self::laender_probleme_html();
        echo '<h2>Ausgefallene Produkte</h2>';
        $liste = (array) get_option('sab_ausfall', []);
        $st = get_option('sab_uebersicht_stand_' . SAB::land('')); $nm = SAB::produkte();
        if (is_array($st) && !empty($st['items'])) {   // auch Produkte, die Amazon gar nicht mehr kennt, stehen hier (nach dem letzten Abruf der Übersicht)
            foreach (SAB::alle_asins() as $a) {
                if (!isset($st['items'][$a]) && !isset($liste[$a]) && SAB::amazon_unbekannt((string) $a, $st)) { $liste[$a] = ['name' => ($nm[$a] ?? ''), 'grund' => 'Amazon kennt das Produkt nicht mehr', 'seit' => (int) ($st['ts'] ?? time()), 'ersatz' => '', 'seite' => '']; }
            }
        }
        if (!$liste) { echo '<p>Keine.</p>'; }
        else {
            echo '<table class="widefat striped"><thead><tr><th>ASIN</th><th>Name</th><th>Grund</th><th>Seit</th><th>Ersatz</th><th>Artikel</th></tr></thead><tbody>';
            foreach ($liste as $asin => $x) {
                echo '<tr><td>' . esc_html($asin) . '</td><td>' . esc_html($x['name']) . '</td><td>' . esc_html($x['grund']) . '</td><td>'
                   . esc_html(wp_date('d.m.Y', $x['seit'])) . '</td><td>' . esc_html($x['ersatz'] ? $x['ersatz'] . ' (bitte Passung prüfen)' : '–')
                   . '</td><td>' . ($x['seite'] ? '<a href="' . esc_url($x['seite']) . '">' . esc_html($x['seite']) . '</a>' : '–') . '</td></tr>';
            }
            echo '</tbody></table>';
        }
        return (string) ob_get_clean();
    }

    /** Knopf, Fortschrittsbalken und Ergebnis der letzten Prüfung (Reiter „Ausfälle und Wartung“). */
    public static function pruef_html(): string {
        $lauf = get_option('sab_pruef_lauf'); $erg = get_option('sab_pruef_ergebnis');
        $offen = is_array($lauf) && isset($lauf['liste']) && empty($lauf['fertig']) && time() - (int) $lauf['id'] < 2 * HOUR_IN_SECONDS;
        $h = '<div id="sab-pruef" style="max-width:760px;margin:12px 0 18px"><p><button type="button" class="button button-primary button-hero" id="sab-pruef-knopf" data-offen="' . ($offen ? '1' : '') . '">'
           . ($offen ? 'Prüfung fortsetzen (' . (int) $lauf['pos'] . ' von ' . count($lauf['liste']) . ')' : 'Jetzt alle prüfen') . '</button></p>'
           . '<div id="sab-pruef-balken" style="display:none"><progress id="sab-pruef-p" max="100" value="0" style="width:100%;height:28px"></progress>'
           . '<p id="sab-pruef-t" style="font-size:16px;font-weight:600;margin:6px 0"></p><p class="description">Bitte diese Seite offen lassen. Die Prüfung dauert etwa 1 bis 3 Minuten. Das Ergebnis steht danach hier.</p></div>';
        if (is_array($erg) && !empty($erg['ts'])) {
            $h .= '<div class="notice notice-info inline" style="margin:8px 0"><p style="font-size:14px"><strong>Letzte Prüfung:</strong> ' . esc_html(wp_date('d.m.Y H:i', (int) $erg['ts'])) . ' (Dauer ' . self::dauer_text((float) ($erg['dauer'] ?? 0)) . '). ' . esc_html((string) ($erg['text'] ?? '')) . '</p></div>';
        }
        $h .= '</div><script>(function(){var k=document.getElementById("sab-pruef-knopf");if(!k)return;var A=' . wp_json_encode(admin_url('admin-ajax.php')) . ',N=' . wp_json_encode(wp_create_nonce('sab_pruef')) . ',b=document.getElementById("sab-pruef-balken"),p=document.getElementById("sab-pruef-p"),t=document.getElementById("sab-pruef-t"),f=0;'
           . 'function post(a,ok,bad){var x=new XMLHttpRequest();x.open("POST",A);x.setRequestHeader("Content-Type","application/x-www-form-urlencoded");x.timeout=120000;x.onload=function(){var j=null;try{j=JSON.parse(x.responseText)}catch(e){}if(x.status===200&&j&&j.success){ok(j.data)}else{bad()}};x.onerror=bad;x.ontimeout=bad;x.send("action="+a+"&n="+encodeURIComponent(N))}'
           . 'function zeig(s){b.style.display="block";p.max=s.gesamt;p.value=s.pos;t.textContent=s.text}'
           . 'function schritt(){post("sab_pruef_schritt",function(s){f=0;zeig(s);if(s.fertig){setTimeout(function(){location.reload()},1500)}else{schritt()}},function(){f++;if(f<4){setTimeout(schritt,2000)}else{t.textContent="Unterbrochen. Bitte auf Fortsetzen klicken.";k.disabled=false;k.setAttribute("data-offen","1");k.textContent="Prüfung fortsetzen"}})}'
           . 'k.onclick=function(){k.disabled=true;f=0;b.style.display="block";t.textContent="Starte …";if(k.getAttribute("data-offen")){schritt()}else{post("sab_pruef_start",function(s){zeig(s);schritt()},function(){t.textContent="Start nicht möglich. Bitte Seite neu laden.";k.disabled=false})}};})();</script>';
        return $h;
    }

    public static function wochenmail_text(array $klicks, array $ausfall, array $warn): string {
        return SAB::wochenmail_text_aus(SAB::wochenmail_daten($klicks, 0, [], $ausfall, []));
    }

    /**
     * Knopf „Alle Bilder jetzt prüfen/nachladen“: holt für jedes Produkt der Seite ohne frisches Bild das Produkt neu (höchstens ~20 Sekunden je Klick)
     * und bereinigt Warnlisten-Einträge, die damit erledigt sind. @return string Meldung
     */
    public static function bilder_nachladen(): string {
        $land = SAB::land(''); $ende = microtime(true) + 20; $geholt = 0; $fehlt = 0; $offen = 0;
        delete_transient('sab_alle_asins');
        foreach (SAB::alle_asins() as $asin) {
            $asin = (string) $asin; if (!SAB::asin($asin) || SAB::bild_frisch($land, $asin)) { continue; }
            if (microtime(true) > $ende) { $offen++; continue; }
            SAB::holen($asin, $land);
            if (SAB::bild_frisch($land, $asin)) { $geholt++; } else { $fehlt++; }
        }
        $bf = (array) get_option('sab_bildfehler', []);
        foreach ($bf as $k => $e) { $a = (string) ($e['asin'] ?? strtok((string) $k, '|')); if ($a !== '' && SAB::bild_frisch($land, $a)) { unset($bf[$k]); } }
        update_option('sab_bildfehler', $bf, false);
        foreach (array_keys(SAB::LAENDER) as $l_) { delete_transient("sab_uebersicht_{$l_}"); }
        return $geholt . ' Bilder nachgeladen, ' . $fehlt . ' Produkte haben bei Amazon weiter kein Bild' . ($offen ? ', ' . $offen . ' noch offen: bitte noch einmal klicken' : ' (alles geprüft)') . '.';
    }

    /** Nur im Admin: Abstand um? Dann nachsehen (ein Optionswert pro Aufruf, im Frontend läuft nichts). Dazu die Kette der Hintergrundläufe am Leben halten. */
    public static function update_admin(): void {
        if (!current_user_can('update_plugins') || (defined('DOING_AJAX') && DOING_AJAX)) { return; }
        SAB::update_nachsehen(false);
        if (!wp_next_scheduled('sab_update_check')) { wp_schedule_single_event(time() + max(60, SAB::update_intervall()), 'sab_update_check'); }
    }

    /** Karten, die an ihrer Stelle kaum geklickt werden: [[pid, asin, seit, sichtungen, klicks], …], schlechteste zuerst. 6 Stunden zwischengespeichert. */
    public static function kaum_geklickt(bool $frisch = false): array {
        $c = $frisch ? false : get_transient('sab_kaum');
        if (is_array($c)) { return $c; }
        global $wpdb; $out = [];
        if (!isset($wpdb) || !method_exists($wpdb, 'prepare')) { return $out; }
        $rate = max(1, (int) apply_filters('sab_kaum_rate', SAB::KAUM_RATE)); $min = max(1, (int) apply_filters('sab_kaum_min', SAB::KAUM_MIN));
        $sicht = [];
        foreach ((array) get_option('sab_karte_seit', []) as $pid => $liste) {
            $pid = (int) $pid; if ($pid <= 0 || !function_exists('get_permalink') || (function_exists('get_post_status') && get_post_status($pid) !== 'publish')) { continue; }
            $pfad = SAB::pfad_sauber((string) get_permalink($pid)); if ($pfad === '') { continue; }
            foreach ((array) $liste as $asin => $seit) {
                $asin = (string) $asin; if (SAB::getauscht($asin) !== $asin || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $seit)) { continue; }   // nur das tatsächlich angezeigte Produkt
                $sk = $pfad . '|' . $seit;
                if (!isset($sicht[$sk])) { $sicht[$sk] = (int) $wpdb->get_var($wpdb->prepare('SELECT COALESCE(SUM(n),0) FROM ' . SAB::seiten_tabelle() . ' WHERE pfad = %s AND tag >= %s', $pfad, $seit)); }
                if ($sicht[$sk] < $min) { continue; }
                $k = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . SAB::klicktabelle() . ' WHERE pfad = %s AND asin = %s AND ts >= %s', $pfad, $asin, $seit . ' 00:00:00'));
                if ($k * $rate < $sicht[$sk]) { $out[] = [$pid, $asin, (string) $seit, $sicht[$sk], $k]; }
            }
        }
        usort($out, fn($a, $b) => ($a[4] / max(1, $a[3])) <=> ($b[4] / max(1, $b[3])) ?: $b[3] <=> $a[3]);
        set_transient('sab_kaum', $out, 6 * HOUR_IN_SECONDS);
        return $out;
    }

    /** Austausch-Reiter: Abschnitt „Wird kaum geklickt“ mit Link direkt zur Stelle (dort „⇄ tauschen“). */
    public static function kaum_geklickt_html(array $namen): string {
        $l = self::kaum_geklickt(!empty($_GET['sab_kaum_neu']));
        $rate = max(1, (int) apply_filters('sab_kaum_rate', SAB::KAUM_RATE)); $min = max(1, (int) apply_filters('sab_kaum_min', SAB::KAUM_MIN));
        $fz = fn(int $x): string => number_format($x, 0, ',', '.');
        $h = '<h3 style="margin-top:1.5em">Wird kaum geklickt (' . count($l) . ')</h3><p class="description" style="max-width:820px">Karten mit weniger als 1 Klick auf ' . $fz($rate) . ' Sichtungen an ihrer Stelle, gezählt ab dem Tag, seit dem das Produkt dort steht. Bewertet wird erst ab ' . $fz($min) . ' Sichtungen. Nach einem Tausch beginnt die Zählung neu, die Zeile verschwindet dann. Stand höchstens 6 Stunden alt, <a href="' . esc_url(add_query_arg('sab_kaum_neu', '1')) . '">jetzt neu berechnen</a>.</p>';
        if (!$l) { return $h . '<p>Keine Karte liegt darunter.</p>'; }
        $h .= '<table class="widefat striped" style="max-width:980px"><thead><tr><th>Seite</th><th>Produkt</th><th>steht dort seit</th><th>Sichtungen</th><th>Klicks</th><th>Klickrate</th><th></th></tr></thead><tbody>';
        foreach (array_slice($l, 0, 50) as [$pid, $asin, $seit, $v, $k]) {
            $url = (string) get_permalink($pid); $t = function_exists('get_the_title') ? (string) get_the_title($pid) : '';
            $h .= '<tr><td><a href="' . esc_url($url) . '" target="_blank" rel="noopener">' . esc_html($t !== '' ? $t : $url) . '</a></td><td>' . esc_html((string) ($namen[$asin] ?? '')) . ' <code>' . esc_html($asin) . '</code></td><td>' . esc_html(date('d.m.Y', (int) strtotime($seit . ' 00:00:00 UTC'))) . '</td><td>' . $fz($v) . '</td><td>' . $fz($k) . '</td><td>' . ($k > 0 ? '1 zu ' . $fz((int) round($v / $k)) : 'kein Klick') . '</td>'
                . '<td><a class="button button-small" href="' . esc_url(add_query_arg('sab_zeige', $asin, $url)) . '" target="_blank" rel="noopener">Stelle zeigen und tauschen</a></td></tr>';
        }
        return $h . '</tbody></table>' . (count($l) > 50 ? '<p class="description">Gezeigt werden die 50 schwächsten von ' . count($l) . '.</p>' : '');
    }

    /** Im Bearbeiten-Fenster (klassischer Editor): ?sab_zeige=ASIN schaltet auf „Text“, markiert die Stelle im Code und scrollt direkt dorthin. */
    public static function zeige_editor_skript(): void {
        $a = isset($_GET['sab_zeige']) ? preg_replace('/[^A-Za-z0-9]/', '', (string) wp_unslash($_GET['sab_zeige'])) : '';
        $su = isset($_GET['sab_suche']) ? preg_replace('/[^A-Za-z0-9_.:\/=?&%-]/', '', (string) wp_unslash($_GET['sab_suche'])) : '';   // freier Suchtext (z. B. Partner-ID mit Bindestrich) aus dem Scan
        if ($su !== '' && strlen($su) >= 3 && strlen($su) <= 80) { $a = $su; }
        if (strlen($a) < 3 || strlen($a) > 80 || !current_user_can('edit_posts')) { return; }
        $k = max(0, (int) ($_GET['sab_nr'] ?? 1) - 1);   // 1. , 2. … Stelle desselben Produkts im Artikel
        echo '<script>(function(){var a=' . wp_json_encode($a) . ',k=' . $k . ';'
           . 'function ban(t){var b=document.createElement("div");b.style.cssText="position:fixed;left:180px;right:0;top:32px;z-index:99999;background:#d63638;color:#fff;padding:8px 16px;font:600 14px sans-serif;text-align:center";b.textContent=t;b.onclick=function(){b.remove()};document.body.appendChild(b)}'
           . 'function gb(n){n=n||0;var wd=window.wp&&wp.data;var be=wd&&wd.select("core/block-editor");var bl=be?be.getBlocks():[];if(!bl.length){if(n<25){setTimeout(function(){gb(n+1)},400)}else{ban("Der Editor ist nicht geladen; bitte mit Strg+F nach "+a+" suchen.")}return}'
           . 'function fi(l,o){for(var i=0;i<l.length;i++){var b=l[i],t=JSON.stringify(b.attributes||{})+String(b.originalContent||"");if(t.indexOf(a)>=0){o.push(b)}fi(b.innerBlocks||[],o)}return o}'
           . 'var fl=fi(bl,[]),f=fl[k]||fl[0];if(!f){ban("Im Text habe ich "+a+" nicht gefunden (vielleicht über einen Platzhalter oder eine Austausch-Regel).");return}'
           . 'wd.dispatch("core/block-editor").selectBlock(f.clientId);setTimeout(function(){var e=document.getElementById("block-"+f.clientId);if(!e){var fr=document.querySelector("iframe[name=editor-canvas]");e=fr&&fr.contentDocument&&fr.contentDocument.getElementById("block-"+f.clientId)}if(e){e.scrollIntoView({block:"center"})}},300);ban(a+" steht im markierten Block ("+f.name+"). Zum Schließen klicken.")}'
           . 'function hl(el){var o=el.style.cssText;el.style.cssText+=";background:#fff3a3;outline:3px solid #d63638";setTimeout(function(){el.style.cssText=o},6000)}'
           . 'function vis(n){n=n||0;var ed=window.tinyMCE&&tinyMCE.get&&tinyMCE.get("content");if(!ed||!ed.getBody()||!ed.getBody().innerHTML){if(n<30){setTimeout(function(){vis(n+1)},400)}else{txt()}return}'
           . 'var body=ed.getBody(),w=ed.getDoc().createTreeWalker(body,NodeFilter.SHOW_TEXT,null),nd,hit=null,c=0,h1=null;while((nd=w.nextNode())){if(nd.nodeValue.indexOf(a)>=0){if(!h1){h1=nd}if(c++===k){hit=nd;break}}}if(!hit){hit=h1}'
           . 'var qa=body.querySelectorAll("[href*=\""+a+"\"],[data-mce-href*=\""+a+"\"],[src*=\""+a+"\"]");var el=hit?hit.parentNode:(qa[k]||qa[0]);'
           . 'if(!el){txt();return}'
           . 'if(hit){var r=ed.getDoc().createRange(),i=hit.nodeValue.indexOf(a);r.setStart(hit,i);r.setEnd(hit,i+a.length);ed.selection.setRng(r)}'
           . 'var fr=document.getElementById("content_ifr"),rc=el.getBoundingClientRect();'
           . 'try{el.scrollIntoView({block:"center"})}catch(e){}'
           . 'if(fr){window.scrollTo(0,Math.max(0,fr.getBoundingClientRect().top+window.pageYOffset+rc.top-220))}'
           . 'hl(el);ban(a+" steht hier (gelb markiert, Ansicht Visuell). Zum Schließen klicken.")}'
           . 'function txt(){var t=document.getElementById("content");if(!t){return}'
           . 'if(window.switchEditors&&document.getElementById("wp-content-wrap")&&document.getElementById("wp-content-wrap").className.indexOf("tmce-active")>=0){try{switchEditors.go("content","html")}catch(e){}}'
           . 'setTimeout(function(){var v=t.value,i=v.indexOf(a),p=i,c=0;while(i>=0&&c<k){var j=v.indexOf(a,p+1);if(j<0){break}p=j;i=j;c++}if(i<0){ban("Im Text habe ich "+a+" nicht gefunden (vielleicht über einen Platzhalter oder eine Austausch-Regel).");return}'
           . 'var z=v.slice(0,i).split("\n").length,tz=v.split("\n").length;'
           . 'var m=document.createElement("div"),cs=getComputedStyle(t);m.style.cssText="position:absolute;visibility:hidden;white-space:pre-wrap;word-wrap:break-word;top:0;left:-9999px;width:"+t.clientWidth+"px;font:"+cs.font+";padding:"+cs.padding+";letter-spacing:"+cs.letterSpacing;m.textContent=v.slice(0,i);document.body.appendChild(m);var h=m.offsetHeight;m.remove();'
           . 'document.getElementById("wp-content-editor-container").scrollIntoView({block:"start"});t.focus();t.setSelectionRange(i,i+a.length);t.scrollTop=Math.max(0,h-t.clientHeight/2);'
           . 'ban(a+" steht in Zeile "+z+" von "+tz+" (markiert). Zum Schließen klicken.")},600)}'
           . 'function los(){var ta=document.getElementById("content");if(!ta){gb();return}'
           . 'var wrap=document.getElementById("wp-content-wrap");if(wrap&&wrap.className.indexOf("html-active")>=0&&window.switchEditors){try{switchEditors.go("content","tmce")}catch(e){}}'
           . 'vis()}'
           . 'if(document.readyState==="complete"){setTimeout(los,600)}else{window.addEventListener("load",function(){setTimeout(los,600)})}})();</script>';
    }

    /** Alle gezählten Platzhalter eines Artikeltexts in der Reihenfolge, in der WordPress sie ausführt. @return array<int,array{0:string,1:int}> [Text, Position] */
    public static function stellen_finden(string $c): array {
        $out = [];
        if (!preg_match_all('/' . get_shortcode_regex(SAB::ORD_TAGS) . '/', $c, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) { return $out; }
        foreach ($m as $x) {
            if (($x[1][0] ?? '') === '[' && ($x[6][0] ?? '') === ']') { continue; }   // [[amz_…]] wird von WordPress nicht ausgeführt
            $out[] = [$x[0][0], (int) $x[0][1]];
        }
        return $out;
    }

    public static function stelle_pruefen(): array {
        check_ajax_referer('sab_stelle', 'n');
        $pid = (int) ($_POST['post'] ?? 0);
        if (!$pid || !current_user_can('edit_post', $pid)) { wp_send_json_error('Keine Berechtigung.'); }
        $ord = (int) ($_POST['ord'] ?? 0); $asin = SAB::asin((string) ($_POST['asin'] ?? ''));
        $post = get_post($pid); if (!$post) { wp_send_json_error('Artikel nicht gefunden.'); }
        $c = (string) $post->post_content; $st = self::stellen_finden($c);
        $nth = (int) ($_POST['nth'] ?? 0);
        if ($ord < 1 && $nth > 0 && strlen($asin) === 10) {   // fest eingetragener Textlink (<a href=…/dp/ASIN>) ohne Platzhalter: n-ter solcher Link, Linktext muss stimmen
            if (!preg_match_all('#<a\b[^>]*\bhref=(["\'])[^"\']*(?<![A-Za-z0-9])' . preg_quote($asin, '#') . '(?![A-Za-z0-9])[^"\']*\1[^>]*>(.*?)</a>#is', $c, $hm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) || !isset($hm[$nth - 1])) { wp_send_json_error('Der Link passt nicht mehr zum Artikeltext. Bitte die Seite neu laden.'); }
            $h = $hm[$nth - 1]; $norm = fn($t) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $t))));
            if ($norm($h[2][0]) !== $norm(wp_unslash((string) ($_POST['txt'] ?? '')))) { wp_send_json_error('Der Link passt nicht mehr zum Artikeltext. Bitte die Seite neu laden.'); }
            return [$post, $c, $st, 0, $h[0][0], (int) $h[0][1], $asin, $asin];
        }
        if ($ord < 1 || !isset($st[$ord - 1])) { wp_send_json_error('Die Stelle passt nicht mehr zum Artikeltext. Bitte die Seite neu laden.'); }
        [$tag, $pos] = $st[$ord - 1];
        $quelle = '';
        if (preg_match_all('/\b[A-Z0-9]{10}\b/', $tag, $tm)) { foreach (array_unique($tm[0]) as $t) { if (SAB::getauscht($t) === $asin) { $quelle = $t; break; } } }
        if ($quelle === '') { wp_send_json_error('An dieser Stelle steht keine feste ASIN (vermutlich eine Ersatzliste/Slot). Bitte im Reiter „Produkte und Ersatzlisten“ ändern.'); }
        return [$post, $c, $st, $ord, $tag, $pos, $quelle, $asin];
    }

    public static function titel_an_stelle(string $c, int $pos, int $len): string {
        $zeile = function (string $t): string {
            $t = preg_replace('/\[[^\]]*\]/', ' ', $t); $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8')));
            if ($t === '' || mb_strlen($t) > 140 || mb_strlen($t) < 3) { return ''; }
            if (preg_match('/^(angebot|jetzt|zum angebot|preis|bei amazon|ansehen|hier|mehr|link|button|ab\s+[\d.,]+|[\d.,\s€$£]+$)/iu', $t) || SAB::generischer_linktext($t)) { return ''; }
            if (($dp = mb_strpos($t, ':')) !== false && $dp >= 3 && SAB::generischer_linktext(trim(mb_substr($t, $dp + 1)))) { $t = trim(mb_substr($t, 0, $dp)); }   // „Name: Angebot bei Amazon“ → Name
            return trim(implode(' ', array_slice(preg_split('/\s+/u', $t), 0, 10)), " :–-|");
        };
        $blk = '#</?(?:p|h[1-6]|div|li|td|th|tr|br|figure|figcaption|ul|ol|table)\b[^>]*>#i';
        $zelle = '#</?(?:td|th|tr|table|tbody|thead)\b[^>]*>|<!--\s*/?wp:(?:column|columns|table)\b#i';   // Zellen-/Spaltengrenzen: Titel anderer Zellen zählen nie
        $kopf = substr($c, max(0, $pos - 3000), min(3000, $pos)); $nach = substr($c, $pos + $len, 3000);   // weit genug, damit Anfang und Ende der Zelle auch bei viel Markup gefunden werden
        $in_zelle = false; SAB::$tas_zelle = false;
        if (preg_match_all($zelle, $kopf, $zm, PREG_OFFSET_CAPTURE)) { $l_ = end($zm[0]); $kopf = substr($kopf, $l_[1] + strlen($l_[0])); $in_zelle = !preg_match('#^</(?:td|th|tr|table)#i', $l_[0]) || false; if (preg_match('#^<(?:td|th)\b#i', $l_[0]) || preg_match('#wp:column#i', $l_[0])) { $in_zelle = true; } }
        if (preg_match($zelle, $nach, $zn, PREG_OFFSET_CAPTURE)) { $nach = substr($nach, 0, $zn[0][1]); }
        SAB::$tas_zelle = $in_zelle;
        if ($in_zelle) { $kopf = substr($kopf, -1500); if (preg_match('#<a\b|\[amz_#i', $nach, $nl, PREG_OFFSET_CAPTURE)) { $nach = substr($nach, 0, $nl[0][1]); } }   // in der Zelle steht der Titel zwischen Bildlink und Textlink, nie hinter dem nächsten Link (eBay) und nie außerhalb der Zelle
        // Steht vor der Stelle ein Link/Platzhalter desselben Produkts (Bild- oder Produktlink, auch wenn Amazon kein Bild mehr liefert), gilt zuerst der Text dazwischen (Zweier-Tabelle: Titel zwischen Bild- und Textlink). Andere Bilder in der Nähe zählen nie.
        if (preg_match('/\b([A-Z0-9]{10})\b/', substr($c, $pos, $len), $am)) {
            $as = preg_quote($am[1], '#'); $ende = -1;
            if (preg_match_all('#<a\b[^>]*' . $as . '[^>]*>.*?</a>#is', $kopf, $m1, PREG_OFFSET_CAPTURE)) { $l_ = end($m1[0]); $ende = max($ende, $l_[1] + strlen($l_[0])); }
            if (preg_match_all('#\[(?:amz_[a-z]+|amazon|aawp)\b[^\]]*' . $as . '[^\]]*\](?:(?:(?!\[amz_).){0,600}?\[/amz_[a-z]+\])?#is', $kopf, $m2, PREG_OFFSET_CAPTURE)) { $l_ = end($m2[0]); $ende = max($ende, $l_[1] + strlen($l_[0])); }
            if ($ende >= 0) { foreach (array_slice(preg_split($blk, substr($kopf, $ende)), 0, 4) as $teil) { $z = $zeile((string) $teil); if ($z !== '') { return $z; } } }
        }
        if (!$in_zelle) {   // Textlink mitten im Absatz: der Satz direkt davor erklärt, was man unter dem Link findet
            $sp_ = preg_split($blk, $kopf); $seg = (string) end($sp_);
            $txt = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/\[[^\]]*\]/', ' ', $seg)), ENT_QUOTES, 'UTF-8')));
            if ($txt !== '' && (preg_match('/[.!?:;,]/u', rtrim($txt, '.!?:;, ')) || count(preg_split('/\s+/u', $txt)) > 6)) { $z_ = self::satz_titel($txt); if ($z_ !== '') { return $z_; } }
        }
        $vor = array_values(array_filter(array_reverse(preg_split($blk, $kopf)), fn($x) => trim(strip_tags((string) $x)) !== '')); $dahinter = array_values(array_filter(preg_split($blk, $nach), fn($x) => trim(strip_tags((string) $x)) !== ''));
        $reihen = $in_zelle ? [$dahinter] : [$vor, $dahinter];   // Tabellen-/Spaltenzelle: Titel steht nach dem Bild; nur bei Einzelprodukten davor
        foreach ($reihen as $liste) { foreach (array_slice($liste, 0, 2) as $teil) { $z = $zeile((string) $teil); if ($z !== '') { return $z; } } }
        return '';
    }

    /** Suchtitel für „Bei Amazon suchen“: derselbe wie im Reiter Austausch (bekannter Produktname), sonst der Titel an der Stelle, sonst Schlüsselbegriffe aus dem Satz davor. */
    public static function suche_titel(string $asin, array $d, array $fund, string $an_stelle, bool $zelle = false): string {
        if ($zelle && $an_stelle !== '') { return $an_stelle; }   // Tabellenzelle: Titel zwischen Bildlink und Textlink derselben Zelle ist maßgeblich
        $nm = SAB::anzeige_name($asin, $d, $fund);
        if (trim($nm) !== '' && !SAB::generischer_linktext($nm)) { return $nm; }
        return $an_stelle !== '' ? $an_stelle : SAB::suchtext_aus_satz('', $asin, SAB::text_vor_stelle($asin, $fund[$asin] ?? []));
    }

    /** Frontend-Stelle mit nicht auflösbarem Kurzlink: n-ter Link mit genau dieser Adresse, Linktext muss stimmen. @return array{0:WP_Post,1:string,2:string,3:int,4:string} [Beitrag, Inhalt, Link-HTML, Position, Adresse] */
    public static function kurz_stelle(): array {
        check_ajax_referer('sab_stelle', 'n');
        $pid = (int) ($_POST['post'] ?? 0);
        if (!$pid || !current_user_can('edit_post', $pid)) { wp_send_json_error('Keine Berechtigung.'); }
        $kurz = html_entity_decode((string) wp_unslash($_POST['kurz'] ?? '')); $nth = max(1, (int) ($_POST['nth'] ?? 1));
        if (!preg_match('#^https?://(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/#i', $kurz)) { wp_send_json_error('Das ist kein Kurzlink.'); }
        $post = get_post($pid); if (!$post) { wp_send_json_error('Artikel nicht gefunden.'); }
        $c = (string) $post->post_content; $hit = [];
        if (preg_match_all('#<a\b[^>]*\bhref=(["\'])(.*?)\1[^>]*>(.*?)</a>#is', $c, $hm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) { foreach ($hm as $h) { if (html_entity_decode($h[2][0]) === $kurz) { $hit[] = $h; } } }
        if (!isset($hit[$nth - 1])) { wp_send_json_error('Der Link passt nicht mehr zum Artikeltext. Bitte die Seite neu laden.'); }
        $h = $hit[$nth - 1]; $norm = fn($t) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $t))));
        if ($norm($h[3][0]) !== $norm(wp_unslash((string) ($_POST['txt'] ?? '')))) { wp_send_json_error('Der Link passt nicht mehr zum Artikeltext. Bitte die Seite neu laden.'); }
        return [$post, $c, $h[0][0], (int) $h[0][1], $kurz];
    }

    public static function ajax_stelle_kand(): void {
        if (!empty($_POST['kurz'])) {
            [$post, $c_, $tag_, $pos_] = self::kurz_stelle();
            $land = SAB::land(''); $d = SAB::uebersicht_daten($land, false); $namen = SAB::produkte(); $trotz = (array) get_option('sab_trotz', []);
            $vor = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/\[[^\]]*\]/', ' ', substr($c_, max(0, $pos_ - 500), min(500, $pos_)))))));
            $teile = preg_split('/(?<=[.!?:;])\s+/u', $vor); $w = array_values(array_filter(preg_split('/\s+/u', trim((string) end($teile), " .!?:;–-"))));
            $suche = count($w) >= 2 ? implode(' ', array_slice($w, -8)) : trim(html_entity_decode(strip_tags($tag_)));
            $ps = []; foreach (SAB::alle_asins() as $a_) { $ps[] = [(string) $a_, (string) ($namen[$a_] ?? ''), mb_substr((string) ($d['items'][$a_]['titel'] ?? ''), 0, 90), isset($d['items'][$a_]) ? (int) SAB::score(array_merge((array) $d['items'][$a_], ['trotz' => isset($trotz[$a_])]))[0] : -1]; }
            wp_send_json_success(['alt' => 'Kurzlink „' . mb_substr(trim(strip_tags($tag_)), 0, 40) . '“', 'asin' => '', 'suche' => $suche, 'host' => SAB::LAENDER[$land][0], 'liste' => [], 'ps' => $ps, 'zurueck' => (bool) get_post_meta($post->ID, '_sab_stelle_backup', true)]);
        }
        [$post, $c_, , , $tag_, $pos_, , $asin] = self::stelle_pruefen();
        $land = SAB::land(''); $d = SAB::uebersicht_daten($land, false); $trotz = (array) get_option('sab_trotz', []);
        $fund = SAB::fundstellen([$asin]); $namen = SAB::produkte();
        $name = ($namen[$asin] ?? '') ?: SAB::kurzname_aus_titel((string) ($d['items'][$asin]['titel'] ?? ''));
        $k = SAB::austausch_kandidaten($asin, (string) $name, (array) $d, $trotz, $fund, 8);
        $out = [];
        foreach ($k['liste'] as $c) {
            $x = (array) $c['x'];
            $img = !empty($x['bilder'][0]) ? (string) $x['bilder'][0] : '';
            $out[] = ['asin' => $c['asin'], 'name' => ($namen[$c['asin']] ?? '') ?: SAB::kurzname_aus_titel((string) ($x['titel'] ?? '')), 'score' => $c['score'], 'preis' => (string) ($x['preis'] ?? ''), 'img' => $img, 'quelle' => $c['quelle'], 'ok' => (bool) $c['ok']];
        }
        $ps = []; foreach (SAB::alle_asins() as $a_) { $ps[] = [(string) $a_, (string) ($namen[$a_] ?? ''), mb_substr((string) ($d['items'][$a_]['titel'] ?? ''), 0, 90), isset($d['items'][$a_]) ? (int) SAB::score(array_merge((array) $d['items'][$a_], ['trotz' => isset($trotz[$a_])]))[0] : -1]; }
        wp_send_json_success(['alt' => $name ?: $asin, 'asin' => $asin, 'suche' => self::suche_titel($asin, (array) $d, $fund, $ts_ = self::titel_an_stelle($c_, $pos_, strlen($tag_)), SAB::$tas_zelle), 'host' => SAB::LAENDER[$land][0], 'liste' => $out, 'ps' => $ps, 'zurueck' => (bool) get_post_meta($post->ID, '_sab_stelle_backup', true)]);
    }

    /**
     * Titel des alten Produkts an der Stelle durch den des neuen ersetzen, nur wenn er eindeutig erkannt ist:
     * Einzelprodukt = ein fetter Text (strong/b) unmittelbar vor dem Bild(link); Zelle = Text zwischen Bild(link) und Textlink derselben Zelle.
     * Alles andere bleibt unverändert. @return array{0:string,1:bool} [neuer Text, ersetzt]
     */
    public static function titel_ersetzen(string $c, string $neutitel, bool $zelle): array {
        $neutitel = trim(preg_replace('/\s+/u', ' ', strip_tags($neutitel)));
        if ($neutitel === '' || mb_strlen($neutitel) > 140) { return [$c, false]; }
        $nt = htmlspecialchars($neutitel, ENT_NOQUOTES, 'UTF-8');
        if ($zelle) {
            $re = '#(\[/amz_bild\]|\[amz_produkt\b[^\]]*\]|<img\b[^>]*>\s*</a>)(\s*(?:<br\s*/?>\s*)+(?:<(?:strong|b)\b[^>]*>)?)([^<\[\]]{5,140})((?:</(?:strong|b)>)?\s*(?:<br\s*/?>\s*)+)(?=<a\b|\[amz_link)#i';
            if (preg_match_all($re, $c) !== 1) { return [$c, false]; }
            return [preg_replace_callback($re, fn($m) => $m[1] . $m[2] . $nt . $m[4], $c, 1), true];
        }
        $re = '#(<(strong|b)\b[^>]*>)([^<\[\]]{5,140})(</\2>)((?:\s|<br\s*/?>|</p>|</div>|<p\b[^>]*>|<div\b[^>]*>)*)$#i';
        if (!preg_match($re, $c, $m, PREG_OFFSET_CAPTURE)) { return [$c, false]; }
        if (preg_match('#https?://#', $m[3][0])) { return [$c, false]; }
        return [substr($c, 0, $m[3][1]) . $nt . substr($c, $m[3][1] + strlen($m[3][0])), true];
    }

    public static function kd_speichern(): string {
        SAB::$kd_cache = false;
        if (!empty($_POST['kd_reset'])) { delete_option('sab_kd'); return 'Kartendesign zurückgesetzt: Karten sehen wieder aus wie vorher.'; }
        $pre = sanitize_key(wp_unslash($_POST['kd_preset'] ?? ''));
        if (!isset(SAB::KD_PRESETS[$pre])) { return 'Bitte ein Design wählen.'; }
        $f = (string) wp_unslash($_POST['kd_farbe'] ?? ''); $f = preg_match('/^#[0-9a-f]{6}$/i', $f) ? strtolower($f) : '#2271b1';
        $g = (string) wp_unslash($_POST['kd_gimmick'] ?? ''); if (!isset(SAB::KD_GIMMICKS[$g])) { $g = ''; }
        update_option('sab_kd', ['preset' => $pre, 'farbe' => $f, 'ecken' => max(0, min(28, (int) ($_POST['kd_ecken'] ?? 10))), 'gimmick' => $g, 'seite' => (($_POST['kd_seite'] ?? 'r') === 'l') ? 'l' : 'r'], false);
        return 'Kartendesign gespeichert. Es gilt für alle Karten (einzeln und mehrere) auf der ganzen Website.';
    }

    /** Reiter „Kartendesign“: fertige Designs mit Vorschau, Farbe, Ecken und Tierchen; gilt für alle Karten. */
    public static function kd_html(): string {
        $o = SAB::kd_opt() ?: ['preset' => 'dezent', 'stil' => 'dezent', 'preis' => false, 'daten' => false, 'farbe' => '#2271b1', 'ecken' => 10, 'gimmick' => '', 'seite' => 'r'];
        $aktiv = SAB::kd_opt() !== null;
        $h = '<h2>Kartendesign</h2><p class="description">Wähle ein Design, eine Farbe und die Rundung der Ecken. Die Vorschau ändert sich sofort; erst „Speichern“ übernimmt es für alle Karten (einzeln und nebeneinander). Preis und „Lieferbar“ kommen nur aus der Amazon-Abfrage (höchstens 1 Tag alt, mit Datum); Bewertungen zeigen wir nicht an, das erlaubt Amazon nicht.' . ($aktiv ? '' : ' <strong>Noch nichts gespeichert: die Karten sehen aus wie bisher.</strong>') . '</p>';
        $h .= '<style>' . SAB::KARTE_CSS . SAB::KD_CSS . '.kd-vor{margin:0 0 14px;padding:12px;border:2px solid #dcdcde;border-radius:8px;background:#f6f7f7;max-width:520px}.kd-vor label{display:block;font-weight:600;margin-bottom:6px}.kd-vor .sab-karten{margin:14px 0 0}.kd-ph{height:70px;width:100%;background:#e3e6e6;border-radius:6px;display:flex;align-items:center;justify-content:center;color:#777;font-size:12px}.kd-sw{width:30px;height:30px;border-radius:50%;border:2px solid #fff;box-shadow:0 0 0 1px #888;cursor:pointer;padding:0;margin:0 4px 4px 0}.kd-gim label{display:inline-block;margin:0 10px 6px 0}</style>';
        $h .= '<form method="post" id="kd-form">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="kartendesign"><input type="hidden" name="sab_form" value="kartendesign">';
        $h .= '<h3>1. Design</h3><div style="display:flex;flex-wrap:wrap;gap:0 18px">';
        foreach (SAB::KD_PRESETS as $k => $pr) {
            $h .= '<div class="kd-vor"><label><input type="radio" name="kd_preset" value="' . esc_attr($k) . '"' . ($o['preset'] === $k ? ' checked' : '') . '> ' . esc_html($pr[0]) . '</label><div class="kd-box" style="' . esc_attr(SAB::kd_vars($o)) . '"><div class="sab-karten" style="grid-template-columns:repeat(2,minmax(0,1fr))">';
            for ($i = 1; $i <= 2; $i++) {
                $h .= '<div class="sab-karte sab-kd-' . $pr[1] . '"><div class="kd-ph">Produktbild</div><div class="sab-karte-titel">Beispielprodukt ' . $i . ' für den Garten</div>'
                    . ($pr[2] ? '<div class="sab-karte-preis">19,99 €<small>Stand ' . esc_html(date_i18n('d.m.Y')) . ', Preis kann sich ändern</small></div>' : '') . ($pr[3] ? '<div class="sab-karte-daten">✓ Lieferbar bei Amazon</div>' : '') . '<span class="sab-karte-btn">Bei Amazon ansehen</span></div>';
            }
            $h .= '</div></div></div>';
        }
        $h .= '</div><h3>2. Farbe</h3><p>';
        foreach (SAB::KD_FARBEN as $gruppe => $fs) {
            $h .= '<strong>' . esc_html($gruppe) . ':</strong> ';
            foreach ($fs as $f) { $h .= '<button type="button" class="kd-sw" data-f="' . esc_attr($f) . '" style="background:' . esc_attr($f) . '" title="' . esc_attr($f) . '"></button>'; }
            $h .= ' &nbsp; ';
        }
        $h .= '<br>Eigene Farbe: <input type="color" name="kd_farbe" value="' . esc_attr($o['farbe']) . '"></p>';
        $h .= '<h3>3. Ecken</h3><p><input type="range" name="kd_ecken" min="0" max="28" value="' . (int) $o['ecken'] . '"> <span id="kd-ev">' . (int) $o['ecken'] . '</span> px (0 = eckig)</p>';
        $h .= '<h3>4. Tierchen (optional)</h3><p class="kd-gim">';
        foreach (SAB::KD_GIMMICKS as $g => $n) { $h .= '<label><input type="radio" name="kd_gimmick" value="' . esc_attr($g) . '"' . ($o['gimmick'] === $g ? ' checked' : '') . '> ' . ($g !== '' ? $g . ' ' : '') . esc_html($n) . '</label>'; }
        $h .= '<br>Seite: <label><input type="radio" name="kd_seite" value="l"' . ($o['seite'] === 'l' ? ' checked' : '') . '> links</label> <label><input type="radio" name="kd_seite" value="r"' . ($o['seite'] !== 'l' ? ' checked' : '') . '> rechts</label></p>';
        $h .= '<p><button class="button button-primary">Speichern</button> <button class="button" name="kd_reset" value="1" onclick="return confirm(\'Wieder wie vorher?\')">Zurücksetzen (wie bisher)</button></p></form>';
        $h .= '<script>(function(){var f=document.getElementById("kd-form");function lum(h){var r=parseInt(h.substr(1,2),16),g=parseInt(h.substr(3,2),16),b=parseInt(h.substr(5,2),16);return .299*r+.587*g+.114*b>150?"#1a1a1a":"#ffffff"}'
           . 'function upd(){var c=f.kd_farbe.value,r=f.kd_ecken.value,g=f.kd_gimmick.value,l=f.kd_seite.value==="l";document.getElementById("kd-ev").textContent=r;var v="--kd:"+c+";--kdh:"+c+"18;--kdt:"+lum(c)+";--kr:"+r+"px;"+(g?"--kg:\\""+g+"\\";"+(l?"--kgl:12px;--kgr:auto;":"--kgr:12px;--kgl:auto;"):"");var b=f.querySelectorAll(".kd-box");for(var i=0;i<b.length;i++){b[i].style.cssText=v}}'
           . 'f.addEventListener("input",upd);f.addEventListener("change",upd);var s=f.querySelectorAll(".kd-sw");for(var i=0;i<s.length;i++){s[i].onclick=function(){f.kd_farbe.value=this.getAttribute("data-f");upd()}}upd()})();</script>';
        return $h;
    }

    /** Frontend „＋ Karte“: setzt hinter den Absatz mit dem Textlink eine einzelne Karte (Bild + Textlink) desselben Produkts. Mit Sicherung, Rückgängig wie beim Tausch. */
    public static function ajax_stelle_karte(): void {
        [$post, $c, $st, $ord, $tag, $pos, $quelle, $asin] = self::stelle_pruefen();
        $fest = $ord < 1 && stripos($tag, '<a') === 0;
        $ph_bild = $ord > 0 && preg_match('/^\[amz_bild\b/i', $tag) === 1;
        $ph_text = $ord > 0 && preg_match('/^\[amz_link\b/i', $tag) === 1;
        if (!$fest && !$ph_bild && !$ph_text) { wp_send_json_error('Hier steht schon eine Karte oder Box. „Karte“ gibt es nur für Bild- und Textlinks.'); }
        if (!SAB::hat_bild(SAB::produkt($asin, SAB::land(''))) && !self::neues_produkt_vorladen($asin)) { wp_send_json_error('Amazon liefert zu ' . $asin . ' gerade kein Bild. Keine Karte eingefügt. Bitte später noch einmal versuchen.'); }
        $land = '';
        if ($fest && preg_match('/\bhref=(["\'])(.*?)\1/is', $tag, $hm)) { foreach (SAB::LAENDER as $k => $v) { if (stripos($hm[2], $v[0]) !== false) { $land = $k; break; } } }
        elseif (!$fest && preg_match('/\bland=["\']([a-z.]+)["\']/i', $tag, $lm) && isset(SAB::LAENDER[strtolower($lm[1])])) { $land = strtolower($lm[1]); }
        $kopf = static function (string $titel, bool $einzel = false) use ($asin, $land): string { return '[amz_karten][amz_karte asin="' . $asin . '"' . ($land !== '' && $land !== SAB::land('') ? ' land="' . $land . '"' : '') . ($titel !== '' ? ' titel="' . $titel . '"' : '') . ($einzel ? ' stil="einzel"' : '') . '][/amz_karten]'; };
        $c2 = null;
        // Steht die Stelle in einer Produkttabelle: die ganze Tabelle wird zu Karten (Bild, Titel, Textlink, Knopf je Spalte EIN Link), nicht nur der angeklickte Link
        if (preg_match_all('#<table\b.*?</table>#is', $c, $tms, PREG_OFFSET_CAPTURE)) {
            foreach ($tms[0] as [$tab, $tp]) {
                if ($pos < $tp || $pos >= $tp + strlen($tab)) { continue; }
                $neu = self::tabellen_zu_karten($tab); if ($neu === $tab) { $neu = self::tabelle_zu_karten_platzhalter($tab) ?? $tab; }
                if ($neu === $tab || strpos($neu, '[amz_karten]') !== 0) { break; }
                $von = $tp; $bis = $tp + strlen($tab);
                if (preg_match('#(?:<!--\s*wp:table[^>]*-->\s*)?<figure\b[^>]*>\s*$#i', substr($c, 0, $von), $fm) && preg_match('#^\s*</figure>(?:\s*<!--\s*/wp:table\s*-->)?#i', substr($c, $bis), $fe)) { $von -= strlen($fm[0]); $bis += strlen($fe[0]); }
                if (strpos($c, '<!-- wp:') !== false) { $neu = "<!-- wp:shortcode -->\n" . $neu . "\n<!-- /wp:shortcode -->"; }
                $c2 = substr($c, 0, $von) . $neu . substr($c, $bis);
                break;
            }
        }
        if ($c2 === null) { [$ce, $ne] = self::endblock_zu_karten($c, $asin); if ($ne > 0 && $ce !== $c) { $c2 = self::karten_luft($ce); } }   // Endblock: die ganze Produktgruppe
        if ($c2 === null && ($ph_bild || $ph_text)) {   // Bild und Textlink desselben Produkts, auch durch Absatz getrennt: EINE Einzelkarte (Titel, Bild, Satz mit Angebots-Link)
            [$cp, $np] = self::paare_zu_einzelkarten($c, $asin, true);
            if ($np > 0 && $cp !== $c) { $c2 = self::karten_luft($cp); }
        }
        $pb = $c2 === null ? self::partner_bereich($c, $pos, strlen($tag), $quelle) : null;
        if ($c2 !== null) { /* Tabelle umgebaut */ }
        elseif ($pb) {   // getrennter Bild- und Textlink desselben Produkts: beide werden zu EINER Karte (ein Affiliate-Link)
            $gap = ''; $inner = substr($c, $pb[0], $pb[1] - $pb[0]);
            $gt = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/\[[^\]]*\]/', ' ', preg_replace(['#<a\b[^>]*>.*?</a>#is', '#\[amz_(bild|link)\b[^\]]*\].*?\[/amz_\1\]#is'], ' ', $inner))))));
            if (preg_match('/^(?:klick(?:e)?\s+auf\s+das\s+bild|zum|zur|hier|angebot|mehr|bei amazon|ansehen)\b/iu', $gt) || SAB::generischer_linktext($gt)) { $gt = ''; }
            if ($gt !== '' && mb_strlen($gt) <= 90) { $gap = str_replace(['"', '[', ']'], '', $gt); }
            $vor = substr($c, 0, $pb[0]);
            // Produkttitel steht als eigene Zeile über dem Bild (Einzelprodukt): wird zum Kartentitel und aus dem Artikel genommen, damit er nicht doppelt steht
            if ($gap === '' && preg_match('#(?:<!--\s*wp:(?:paragraph|heading)[^>]*-->\s*)?<(p|h[1-6])\b[^>]*>((?:(?!</?(?:p|h[1-6])\b).)*?)</\1>\s*(?:<!--\s*/wp:(?:paragraph|heading)\s*-->\s*)?$#is', $vor, $tm0, PREG_OFFSET_CAPTURE) && !preg_match('#<a\b|\[|<img#i', $tm0[2][0])) {
                $tt0 = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($tm0[2][0]), ENT_QUOTES, 'UTF-8')));
                if (mb_strlen($tt0) >= 3 && mb_strlen($tt0) <= 90 && !preg_match('/[.!?]\s*$/u', $tt0) && !SAB::generischer_linktext($tt0)) { $gap = str_replace(['"', '[', ']'], '', $tt0); $vor = substr($vor, 0, $tm0[0][1]); }
            }
            if (preg_match('#\[amz_link\b[^\]]*\](.*?)\[/amz_link\]|<a\b[^>]*>(?!\s*<img)(.*?)</a>#is', $inner, $ltm)) { $lt0 = trim(html_entity_decode(strip_tags($ltm[1] !== '' ? $ltm[1] : ($ltm[2] ?? '')))); } else { $lt0 = ''; }
            $alt0 = self::titel_davor($vor, strlen($vor), $asin, trim($lt0 . ' ' . $gap));   // Titel steht anders gebaut (fette Zeile, Zusatz im Text): trotzdem nicht stehen lassen
            if ($alt0) { $vor = substr($vor, 0, $alt0[0]); if ($gap === '') { $gap = str_replace(['"', '[', ']'], '', $alt0[1]); } }
            $c2 = $vor . $kopf($gap, true) . substr($c, $pb[1]);
        } elseif ($ph_bild) {
            $c2 = substr($c, 0, $pos) . $kopf('') . substr($c, $pos + strlen($tag));
        } else {
            $sc = $kopf('');
            if (strpos($c, '<!-- wp:') !== false) { $sc = "<!-- wp:shortcode -->\n" . $sc . "\n<!-- /wp:shortcode -->"; }
            $ende = $pos + strlen($tag); $ins = $ende;
            $pe = stripos($c, '</p>', $ende);
            if ($pe !== false && $pe - $ende < 3000) {
                $zw = substr($c, $ende, $pe - $ende);
                if (!preg_match('#<p[\s>]|</?li\b|</?td\b|</?div\b#i', $zw)) { $ins = $pe + 4; if (preg_match('#\G\s*<!-- /wp:paragraph -->#', $c, $m2, 0, $ins)) { $ins += strlen($m2[0]); } }
            }
            $c2 = substr($c, 0, $ins) . "\n\n" . $sc . "\n\n" . substr($c, $ins);
        }
        $b = (array) get_post_meta($post->ID, '_sab_stelle_backup', true);
        $b = array_slice(array_merge($b, [['ts' => time(), 'hash' => md5($c2), 'vorher' => $c, 'alt' => $asin, 'neu' => $asin]]), -5);
        update_post_meta($post->ID, '_sab_stelle_backup', wp_slash($b));
        wp_update_post(['ID' => $post->ID, 'post_content' => wp_slash($c2)]);
        delete_transient('sab_alle_asins');
        wp_send_json_success(['asin' => $asin, 'nr' => max(1, (int) ($_POST['nth'] ?? 1))]);
    }

    /**
     * Bild und Textlink desselben Produkts, die direkt nebeneinander stehen (nur kurzer Titel/Zeilenumbruch dazwischen, kein Absatz-, Listen-, Zellen-, Spalten- oder Überschriftenwechsel),
     * gehören zusammen und werden zusammen getauscht. Im Zweifel (anderes Produkt dazwischen, zwei mögliche Partner) wird NICHT gekoppelt.
     * @return array{0:int,1:int}|null [von, bis] des gemeinsamen Bereichs
     */
    public static function partner_bereich(string $c, int $pos, int $len, string $asin): ?array {
        $el = [];
        foreach (self::stellen_finden($c) as [$t, $p]) { $el[$p] = [$p, $p + strlen($t), $t]; }
        if (preg_match_all('#<a\b[^>]*>.*?</a>#is', $c, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$t, $p]) { $drin = false; foreach ($el as $e) { if ($p >= $e[0] && $p < $e[1]) { $drin = true; break; } } if (!$drin) { $el[$p] = [$p, $p + strlen($t), $t]; } }
        }
        ksort($el); $el = array_values($el); $i = -1;
        foreach ($el as $k => $e) { if ($e[0] === $pos) { $i = $k; break; } }
        if ($i < 0 || $asin === '') { return null; }
        $bild = fn(string $t): bool => stripos($t, '<img') !== false || preg_match('/^\[amz_(?:bild|produkt)\b/', $t) === 1 || preg_match('/^\[(?:aawp|amazon)\b[^\]]*value=["\'](?:thumb|image|thumbnail)/i', $t) === 1;
        if (preg_match('/^\[amz_karte\b/', $el[$i][2])) { return null; }
        $ich = $bild($el[$i][2]); $kand = [];
        foreach ([$i - 1, $i + 1] as $j) {
            if (!isset($el[$j]) || strpos($el[$j][2], $asin) === false || preg_match('/^\[amz_karte\b/', $el[$j][2]) || $bild($el[$j][2]) === $ich) { continue; }
            [$a, $b] = $j < $i ? [$el[$j][1], $el[$i][0]] : [$el[$i][1], $el[$j][0]];
            $gap = substr($c, $a, $b - $a);
            if (strlen($gap) >= 600 || preg_match('#</?(?:h[1-6]|li|ul|ol|td|th|tr|table|hr|section|blockquote)\b|<!--\s*/?wp:(?:column|columns|table|heading|list|group)#i', $gap)) { continue; }   // Absatz-, Zeilen- und Bildumbruch zwischen Bild und Text (Einzelprodukt: Bild, darunter „Klick auf das Bild zum“ + Textlink) gehört noch zum Paar
            $txt = trim(str_replace("\xC2\xA0", ' ', html_entity_decode(strip_tags(preg_replace('/\[[^\]]*\]/', '', $gap)))));
            if (mb_strlen($txt) > 160 || preg_match('#[.!?]\s*$#u', $txt) || preg_match('#[A-Z0-9]{10}#', $gap)) { continue; }
            $kand[] = $j;
        }
        if (count($kand) !== 1) { return null; }
        $j = $kand[0];
        return [min($el[$i][0], $el[$j][0]), max($el[$i][1], $el[$j][1])];
    }

    public static function ajax_stelle_tausch(): void {
        if (!empty($_POST['kurz'])) {
            [$post, $c, $tag, $pos, $kurz] = self::kurz_stelle();
            $neu = self::asin_aus_text((string) wp_unslash($_POST['neu'] ?? ''));
            if (strlen($neu) !== 10) { wp_send_json_error('Bitte eine gültige ASIN oder einen Amazon-Produktlink (mit /dp/…) angeben. Kurzlinks wie amzn.to enthalten keine ASIN.'); }
            if (!self::neues_produkt_vorladen($neu)) { wp_send_json_error('Amazon liefert zu ' . $neu . ' gerade kein Bild oder keine Daten. Nicht getauscht. Bitte Link prüfen oder in ein paar Minuten noch einmal versuchen.'); }
            $u = SAB::umbau_url((string) wp_unslash($_POST['neu'] ?? '')); $land = $u ? $u[0] : SAB::land('');
            if (!isset(SAB::LAENDER[$land])) { $land = SAB::land(''); }
            $neu_tag = preg_replace('#(\bhref=(["\']))(.*?)(\2)#is', '${1}https://' . SAB::LAENDER[$land][0] . '/dp/' . $neu . '${4}', $tag, 1);
            if ($neu_tag === null || $neu_tag === $tag) { wp_send_json_error('Nichts geändert.'); }
            $c2 = substr($c, 0, $pos) . $neu_tag . substr($c, $pos + strlen($tag));
            $b = (array) get_post_meta($post->ID, '_sab_stelle_backup', true);
            $b = array_slice(array_merge($b, [['ts' => time(), 'hash' => md5($c2), 'vorher' => $c, 'alt' => 'Kurzlink', 'neu' => $neu]]), -5);
            update_post_meta($post->ID, '_sab_stelle_backup', wp_slash($b));
            wp_update_post(['ID' => $post->ID, 'post_content' => wp_slash($c2)]);
            delete_transient('sab_alle_asins');
            $kk = (array) get_option('sab_kontrolle', []);
            $kk[(string) time() . substr(md5($kurz . $neu), 0, 4)] = ['ts' => time(), 'art' => 'stelle', 'pid' => (int) $post->ID, 'alt' => 'Kurzlink', 'neu' => $neu, 'vorher' => mb_substr($tag, 0, 900), 'nachher' => mb_substr($neu_tag, 0, 900), 'stellen' => [['pid' => (int) $post->ID, 'titel' => (string) $post->post_title, 'satz' => '', 'n' => 1, 'ords' => []]]];
            update_option('sab_kontrolle', array_slice($kk, -20, null, true), false);
            wp_send_json_success(['n' => 1, 'nr' => 1, 'neu' => $neu, 'titel' => 'unverändert (Kurzlink)']);
        }
        [$post, $c, $st, $ord, $tag, $pos, $quelle, $asin] = self::stelle_pruefen();
        $neu = self::asin_aus_text((string) wp_unslash($_POST['neu'] ?? ''));
        if (strlen($neu) !== 10 || $neu === $asin) { wp_send_json_error('Bitte eine gültige, andere ASIN oder einen Amazon-Produktlink (mit /dp/…) angeben. Kurzlinks wie amzn.to enthalten keine ASIN.'); }
        if (!self::neues_produkt_vorladen($neu)) { wp_send_json_error('Amazon liefert zu ' . $neu . ' gerade kein Bild oder keine Daten, oder das Bild ließ sich nicht speichern. Nicht getauscht. Bitte Link prüfen oder in ein paar Minuten noch einmal versuchen.'); }
        $bf_ = (array) get_option('sab_bildfehler', []); foreach (array_keys($bf_) as $k_) { if (strpos((string) $k_, $neu . '|') === 0) { unset($bf_[$k_]); } } update_option('sab_bildfehler', $bf_, false);
        $namen = SAB::produkte(); $neuer = (string) ($namen[$neu] ?? '');
        $alte = array_filter([(string) ($namen[$asin] ?? ''), (string) ($namen[$quelle] ?? '')]);
        // gleiche Tabellenzelle: alle zählenden Platzhalter desselben Produkts mitnehmen (Bild, Titel, Link)
        $von = $pos; $bis = $pos + strlen($tag); $in_td = false;
        $td0 = strripos(substr($c, 0, $pos), '<td'); $td1 = strripos(substr($c, 0, $pos), '</td>');
        if ($td0 !== false && ($td1 === false || $td1 < $td0)) {
            $e = stripos($c, '</td>', $pos);
            if ($e !== false) { $von = $td0; $bis = $e; $in_td = true; }
        }
        // Titel mit tauschen (nur eindeutig erkannte): neuer Produktname, sonst Kurzname aus dem Amazon-Titel
        $pn = SAB::produkt($neu, SAB::land(''), false, true); $ntitel = $neuer !== '' ? $neuer : SAB::kurzname_aus_titel((string) ($pn['titel'] ?? ''));
        $titel_ok = false; $c_vor = $c;
        if (!$in_td && (preg_match('/^\[amz_(?:bild|produkt)\b/', $tag) || stripos($tag, '<img') !== false)) {   // Einzelprodukt: fetter Text direkt vor dem Bild
            [$pre, $titel_ok] = self::titel_ersetzen(substr($c, 0, $pos), $ntitel, false);
            if ($titel_ok) { $d_ = strlen($pre) - $pos; $c = $pre . substr($c, $pos); $von += $d_; $bis += $d_; $pos += $d_; }
        }
        if (!$in_td && ($pb = self::partner_bereich($c, $pos, strlen($tag), $quelle))) { $von = $pb[0]; $bis = $pb[1]; }   // Bild und Textlink desselben Produkts direkt nebeneinander: zusammen tauschen
        $seg = substr($c, $von, $bis - $von);
        $seg2 = preg_replace('/\btitel="[^"]*"/u', '', $seg);   // dein alter Titel passt nicht zum neuen Produkt
        if ($in_td) { [$seg2, $titel_ok] = self::titel_ersetzen($seg2, $ntitel, true); }
        [$seg3, $n] = SAB::tausch_text($seg2, $quelle, $neu, $alte, $neuer);
        if ($n === 0 || $seg3 === $seg) { wp_send_json_error('Nichts geändert.'); }
        $c2 = substr($c, 0, $von) . $seg3 . substr($c, $bis);
        $b = (array) get_post_meta($post->ID, '_sab_stelle_backup', true);
        $b = array_slice(array_merge($b, [['ts' => time(), 'hash' => md5($c2), 'vorher' => $c_vor, 'alt' => $asin, 'neu' => $neu]]), -5);
        update_post_meta($post->ID, '_sab_stelle_backup', wp_slash($b));
        wp_update_post(['ID' => $post->ID, 'post_content' => wp_slash($c2)]);
        delete_transient('sab_alle_asins');
        $sj0 = SAB::satz_mit_link($c2, $neu); $kk = (array) get_option('sab_kontrolle', []);   // auch Tausch an einer Stelle im Frontend kommt in die Kontrollliste
        $kk[(string) time() . substr(md5($asin . $neu), 0, 4)] = ['ts' => time(), 'art' => 'stelle', 'pid' => (int) $post->ID, 'alt' => $asin, 'neu' => $neu, 'vorher' => mb_substr($seg, 0, 900), 'nachher' => mb_substr($seg3, 0, 900), 'stellen' => [['pid' => (int) $post->ID, 'titel' => (string) $post->post_title, 'satz' => $sj0 ? mb_substr(str_replace('【LINK】', '【' . $sj0['linktext'] . '】', $sj0['maske']), 0, 300) : '', 'n' => count(SAB::stellen_gruppen($c2, $neu)), 'ords' => SAB::stellen_gruppen($c2, $neu)]]];
        update_option('sab_kontrolle', array_slice($kk, -20, null, true), false);
        wp_send_json_success(['n' => $n, 'nr' => substr_count(substr($c2, 0, $von), $neu) + 1, 'neu' => $neu, 'titel' => $titel_ok ? 'ersetzt' : 'nicht eindeutig erkannt, unverändert']);
    }

    /** „Ist okay so, kann bleiben“: Produkt verschwindet aus der Austausch-Liste, bis sich sein Score deutlich verschlechtert oder es nicht mehr lieferbar ist. */
    public static function belassen_setzen(string $asin, bool $an): void {
        $o = (array) get_option('sab_austausch_okay', []);
        if ($an) {
            $d = SAB::uebersicht_daten(SAB::land(''), false); $x = $d['items'][$asin] ?? null;
            $xx = $x ? array_merge((array) $x, ['trotz' => isset(((array) get_option('sab_trotz', []))[$asin])]) : null;
            $sc = $xx ? (int) SAB::score($xx)[0] : -1;
            $dr0 = $xx ? self::tausch_dringlichkeit($xx, max(0, $sc)) : 0;
            $o[$asin] = ['ts' => time(), 'score' => $sc, 'hart' => $dr0 >= 100 ? 1 : 0];   // hart: schon beim Klick „dringend“ (z. B. ohne Preis/Prime unklar): bewusst belassen, bleibt ausgeblendet
        } else { unset($o[$asin]); }
        update_option('sab_austausch_okay', $o, false);
    }

    /** Gilt „bleiben“ noch? Nein bei nicht lieferbar/dringend (dr >= 100) oder wenn der Score um 15 Punkte und mehr unter den gemerkten gefallen ist. */
    public static function belassen_gilt(string $asin, int $dr, int $score_jetzt, array $o): bool {
        if (!isset($o[$asin])) { return false; }
        if ($dr >= 100 && empty($o[$asin]['hart'])) { return false; }
        $alt = (int) ($o[$asin]['score'] ?? -1);
        return $alt < 0 || $score_jetzt >= $alt - 15;
    }

    public static function ajax_stelle_belassen(): void {
        check_ajax_referer('sab_stelle', 'n');
        $pid = (int) ($_POST['post'] ?? 0); $asin = SAB::asin((string) ($_POST['neu'] ?? ''));
        if (!$pid || !current_user_can('edit_post', $pid) || strlen($asin) !== 10) { wp_send_json_error('Keine Berechtigung.'); }
        self::belassen_setzen($asin, true);
        wp_send_json_success(['weiter' => admin_url('admin.php?page=sab-austausch')]);
    }

    public static function ajax_stelle_ok(): void {
        check_ajax_referer('sab_stelle', 'n');
        $pid = (int) ($_POST['post'] ?? 0); $neu = SAB::asin((string) ($_POST['neu'] ?? ''));
        if (!$pid || !current_user_can('edit_post', $pid)) { wp_send_json_error('Keine Berechtigung.'); }
        $kk = (array) get_option('sab_kontrolle', []); foreach (SAB::kontrolle_stellen_ids($pid, $neu) as $id) { unset($kk[$id]); }
        update_option('sab_kontrolle', $kk, false);
        wp_send_json_success(['weiter' => admin_url('admin.php?page=sab-austausch')]);
    }

    public static function ajax_stelle_zurueck(): void {
        check_ajax_referer('sab_stelle', 'n');
        $pid = (int) ($_POST['post'] ?? 0);
        if (!$pid || !current_user_can('edit_post', $pid)) { wp_send_json_error('Keine Berechtigung.'); }
        $tab = SAB::kontrolle_tab_id($pid, SAB::asin((string) ($_POST['neu'] ?? '')));
        if ($tab !== '') {   // Tausch aus dem Reiter Austausch: ganzen Tausch zurücknehmen (alle betroffenen Artikel)
            [$ok, $skip] = self::tausch_zurueck($tab);
            if ($ok < 1) { wp_send_json_error('Nichts zurückgesetzt: ' . ($skip ? 'die Artikel wurden seitdem geändert (bitte unter „Versionen“ zurückgehen).' : 'keine Sicherung gefunden.')); }
            $kk = (array) get_option('sab_kontrolle', []); unset($kk[$tab]); update_option('sab_kontrolle', $kk, false);
            wp_send_json_success(['weiter' => admin_url('admin.php?page=sab-austausch')]);
        }
        $b = (array) get_post_meta($pid, '_sab_stelle_backup', true); $post = get_post($pid);
        $l = end($b);
        if (!$post || !$l) { wp_send_json_error('Es gibt nichts rückgängig zu machen.'); }
        if (md5((string) $post->post_content) !== ($l['hash'] ?? '')) { wp_send_json_error('Der Artikel wurde seitdem geändert; Rückgängig ist zu riskant. Bitte über „Bearbeiten“ prüfen.'); }
        wp_update_post(['ID' => $pid, 'post_content' => wp_slash((string) $l['vorher'])]);
        array_pop($b); update_post_meta($pid, '_sab_stelle_backup', wp_slash($b));
        $kk = (array) get_option('sab_kontrolle', []); foreach (SAB::kontrolle_stellen_ids($pid, (string) ($l['neu'] ?? '')) as $id) { unset($kk[$id]); } update_option('sab_kontrolle', $kk, false);
        wp_send_json_success(['alt' => $l['alt'] ?? '', 'neu' => $l['neu'] ?? '', 'weiter' => admin_url('admin.php?page=sab-austausch')]);
    }

    /** Auf der Plugin-Seite im Verwaltungsbereich: Zeigt nach dem Absenden eines Formulars (Tauschen, Umbauen, …) nach kurzem Warten den Fortschrittsbalken, bis die Seite neu geladen ist. */
    public static function balken_admin(): void {
        if (strpos((string) ($_GET['page'] ?? ''), 'sab') !== 0 || !current_user_can('manage_options')) { return; }
        echo '<script>(function(){' . SAB::balken_js()
           . 'function lern(){try{var r=JSON.parse(sessionStorage.getItem("sabbal")||"null");sessionStorage.removeItem("sabbal");if(r&&r[0]&&Date.now()-r[1]<300000){var d=(Date.now()-r[1])/1000,o=parseFloat(localStorage.getItem("sabbal:"+r[0]))||0;localStorage.setItem("sabbal:"+r[0],String(o>0?Math.round((o+d)/2*10)/10:Math.round(d*10)/10))}}catch(e){}}lern();'
           . 'function los(t){try{sessionStorage.setItem("sabbal",JSON.stringify([t,Date.now()]))}catch(e){}setTimeout(function(){sabBalken(t)},300)}'
           . 'document.addEventListener("submit",function(e){var f=e.target;if(!f||String(f.method).toLowerCase()!=="post"||f.target==="_blank"||f.hasAttribute("data-sab-kein")){return}'
           . 'var b=e.submitter,t=(b&&(b.textContent||b.value)||"").replace(/\s+/g," ").trim();t=t?t.replace(/[.…]+$/,""):"Arbeitet";los(t)});'
           . 'document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest("a[href]");if(!a||a.target==="_blank"||e.defaultPrevented||e.button||e.ctrlKey||e.metaKey||e.shiftKey){return}'
           . 'var h=a.getAttribute("href")||"";if(h.indexOf("page=sab")<0||!/[?&](vorschau|alle_vorschau|entzerren|wied|ab)=/.test(h)){return}'
           . 'var t=(a.textContent||"").replace(/\s+/g," ").trim().replace(/[.…]+$/,"");los(t?t.slice(0,60):"Lade Vorschau")})})();</script>';
    }

    /** Durchsucht alle Artikel nach Partner-IDs (Amazon: tag=, tracking_id; eBay: campid) und zählt Stellen und Artikel. @return array{amazon:array,ebay:array} */
    public static function ids_scan(): array {
        global $wpdb; $out = ['amazon' => [], 'ebay' => [], 'ohne' => []];
        if (!isset($wpdb)) { return $out; }
        $rows = $wpdb->get_results("SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','future') AND post_type IN ('post','page') AND (post_content LIKE '%tag=%' OR post_content LIKE '%tracking_id%' OR post_content LIKE '%campid%' OR post_content LIKE '%amazon.%' OR post_content LIKE '%amzn.%')", ARRAY_A);
        foreach ((array) $rows as $r) {
            $c = html_entity_decode((string) $r['post_content']);
            $f = [];
            if (preg_match_all('/\btracking_id=["\']?([A-Za-z0-9][A-Za-z0-9\-]{2,39})/', $c, $m)) { foreach ($m[1] as $i) { $f['amazon'][$i][] = (int) $r['ID']; } }
            if (preg_match_all('/\btag=["\']([A-Za-z0-9][A-Za-z0-9\-]{2,39}-\d{2})["\']/', $c, $m)) { foreach ($m[1] as $i) { $f['amazon'][$i][] = (int) $r['ID']; } }
            if (preg_match_all('/[?&;]tag=([A-Za-z0-9][A-Za-z0-9\-]{2,39}-\d{2})\b/', $c, $m)) { foreach ($m[1] as $i) { $f['amazon'][$i][] = (int) $r['ID']; } }
            if (preg_match_all('/\bcampid=["\']?(\d{8,12})/', $c, $m)) { foreach ($m[1] as $i) { $f['ebay'][$i][] = (int) $r['ID']; } }
            if (preg_match_all('#https?://(?:www\.)?(?:amazon\.[a-z.]{2,6}|amzn\.(?:to|eu))/[^\s"\'<>\]]*#i', $c, $m)) {
                foreach ($m[0] as $u) { if (!preg_match('/[?&;]tag=[A-Za-z0-9\-]+-\d{2}/', $u)) { $out['ohne'][(int) $r['ID']] = ['titel' => (string) $r['post_title'], 'n' => ($out['ohne'][(int) $r['ID']]['n'] ?? 0) + 1, 'bsp' => $out['ohne'][(int) $r['ID']]['bsp'] ?? $u]; } }
            }
            foreach ($f as $art => $ids) { foreach ($ids as $i => $pids) { $o = &$out[$art][$i]; $o = $o ?? ['stellen' => 0, 'artikel' => []]; $o['stellen'] += count($pids); foreach ($pids as $pid) { $o['artikel'][$pid] = (string) $r['post_title']; } unset($o); } }
        }
        foreach (['amazon','ebay'] as $k) { $l = &$out[$k]; uasort($l, fn($a, $b) => $b['stellen'] <=> $a['stellen']); unset($l); }
        return $out;
    }

    /** Liste der im Inhalt gefundenen IDs; markiert, welche schon in den Einstellungen stehen, und übernimmt die übrigen auf Knopfdruck. */
    public static function ids_html(): string {
        $sc = self::ids_scan();
        $am_bekannt = array_values(SAB::tags());
        foreach (preg_split('/\R/', (string) get_option('sab_tags_extra', '')) as $z) { $z = trim(preg_split('/[\s|=,]+/', trim($z))[0] ?? ''); if ($z !== '') { $am_bekannt[] = $z; } }
        $eb_bekannt = [];
        foreach (preg_split('/\R/', (string) get_option('sab_ebay_ids', '')) as $z) { $z = trim(preg_split('/[\s|=,]+/', trim($z))[0] ?? ''); if ($z !== '') { $eb_bekannt[] = $z; } }
        $h = '<h2>Im Inhalt gefundene Partner-IDs</h2><p class="description">Das Plugin hat alle Artikel und Seiten nach Partner-IDs durchsucht. Eingetragene IDs sind grün markiert. „Übernehmen“ trägt die übrigen unten bei „Weitere Partner-IDs“ beziehungsweise „eBay-Kampagnen-IDs“ ein; die Standard-ID bleibt unverändert.</p>';
        $h .= '<form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="einstellungen"><input type="hidden" name="sab_form" value="ids_uebernehmen">';
        $neu = 0;
        foreach (['amazon' => 'Amazon (tag, tracking_id)', 'ebay' => 'eBay (campid)'] as $art => $titel) {
            $h .= '<h3>' . esc_html($titel) . '</h3>';
            if (!$sc[$art]) { $h .= '<p>Keine gefunden.</p>'; continue; }
            $h .= '<table class="widefat striped" style="max-width:760px"><thead><tr><th>ID</th><th>Stellen</th><th>Artikel</th><th>Stand</th></tr></thead><tbody>';
            foreach ($sc[$art] as $id => $d) {
                $bek = in_array((string) $id, $art === 'amazon' ? $am_bekannt : $eb_bekannt, true); if (!$bek) { $neu++; }
                $h .= '<tr><td><code>' . esc_html((string) $id) . '</code></td><td>' . (int) $d['stellen'] . '</td><td>' . count($d['artikel']) . '</td><td>' . ($bek ? '<span style="color:#1a7f37;font-weight:700">eingetragen</span>' : '<span style="color:#b36b00;font-weight:700">noch nicht eingetragen</span>') . '</td></tr>';
            }
            $h .= '</tbody></table>';
        }
        $h .= '<h3>Amazon-Links ohne Partner-ID</h3>';
        if (!$sc['ohne']) { $h .= '<p>Keine gefunden: Alle fest eingetragenen Amazon-Links tragen eine ID.</p>'; }
        else {
            $h .= '<p class="description">Diese Artikel enthalten Amazon-Links, die kein tag= haben und so keine Provision bringen. Am besten durch ein Plugin-Shortcode ersetzen (Reiter Umbau).</p><table class="widefat striped" style="max-width:900px"><thead><tr><th>Artikel</th><th>Links</th><th>Beispiel</th></tr></thead><tbody>';
            foreach ($sc['ohne'] as $pid => $d) { $h .= '<tr><td><a href="' . esc_url(get_edit_post_link($pid)) . '">' . esc_html($d['titel']) . '</a></td><td>' . (int) $d['n'] . '</td><td><code style="word-break:break-all">' . esc_html(mb_substr($d['bsp'], 0, 90)) . '</code></td></tr>'; }
            $h .= '</tbody></table>';
        }
        $h .= '<p><button class="button"' . ($neu ? '' : ' disabled') . '>Fehlende IDs übernehmen' . ($neu ? ' (' . $neu . ')' : '') . '</button></p></form>';
        return $h;
    }

    /** Neu einlesen: Artikel und Zwischenspeicher frisch prüfen, Warnungen zu Produkten entfernen, die in keinem Artikel mehr stehen. */
    public static function umbau_scan(): string {
        delete_transient('sab_alle_asins'); delete_transient('sab_such_pruefung');
        foreach (array_keys(SAB::LAENDER) as $l_) { delete_transient("sab_uebersicht_{$l_}"); delete_transient("sab_luecke_{$l_}"); }
        $alle = array_flip(SAB::alle_asins());
        $bf = (array) get_option('sab_bildfehler', []); $bw = 0;
        foreach ($bf as $k => $e) {
            $pid = (int) ($e['post'] ?? 0); $po = $pid > 0 ? get_post($pid) : null;
            if (!$po || !in_array($po->post_status, ['publish', 'future'], true) || (string) ($e['asin'] ?? '') === '' || strpos((string) $po->post_content, (string) $e['asin']) === false) { unset($bf[$k]); $bw++; }
        }
        update_option('sab_bildfehler', $bf, false);
        $no = (array) get_option('sab_name_offen', []); $nw = 0;
        foreach (array_keys($no) as $k) { if (!isset($alle[(string) $k])) { unset($no[$k]); $nw++; } }
        update_option('sab_name_offen', $no, false);
        $al = (array) get_option('sab_alarm', []); $aw = 0;
        foreach (array_keys($al) as $k) { if (!isset($alle[(string) $k])) { unset($al[$k]); $aw++; } }
        update_option('sab_alarm', $al, false);
        $ar = count(self::umbau_artikelliste());
        return 'Neu eingelesen: ' . $ar . ' Artikel mit Amazon-Links, ' . count($alle) . ' Produkte in Artikeln und Listen. Entfernt: ' . $bw . ' veraltete Bildwarnung(en), ' . $nw . ' Namenshinweis(e), ' . $aw . ' Alarm(e) zu Produkten, die in keinem Artikel mehr stehen. Die Amazon-Daten werden beim nächsten Aufruf frisch geholt.';
    }

    /** Steht die ASIN irgendwo in Verwendung? Artikel/Seiten in jedem Status (auch Entwurf, privat), Widgets (Bücher, Seitenleiste), A/B-Tests. Schutz vor dem Löschen. */
    public static function asin_verwendet(string $a): ?string {
        global $wpdb;
        if (isset($wpdb) && method_exists($wpdb, 'get_var') && method_exists($wpdb, 'prepare')) {
            $n = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status NOT IN ('trash','auto-draft','inherit') AND post_type NOT IN ('revision') AND post_content LIKE %s", '%' . $wpdb->esc_like($a) . '%'));
            if ($n > 0) { return 'in ' . $n . ' Artikel(n) oder Seiten (auch Entwurf/privat)'; }
        }
        foreach (array_keys(SAB::WIDGET_OPT) as $o) { if (stripos(wp_json_encode((array) get_option($o, [])), $a) !== false) { return 'in einem Widget'; } }
        foreach (SAB::ab_optionen() as $t) { foreach (['a', 'b', 'c'] as $l) { if (in_array($a, array_map('strval', (array) ($t[$l] ?? [])), true)) { return 'in einem A/B-Test'; } } }
        return null;
    }

    public static function phantome_finden(): array {
        $fund = SAB::fundstellen(SAB::alle_asins() ?: ['XXXXXXXXXX']);
        $quellen = ['sab_produkte' => 'Produktliste', 'sab_slots' => 'Ersatzlisten', 'sab_tests' => 'Tests', 'sab_gruppen' => 'Gruppen', 'sab_tausch' => 'Tausch-Regeln', 'sab_ersatz' => 'Ersatz-Datenbank', 'sab_amz_alt' => 'Amazons Alternativen', 'sab_such_kand' => 'Suchtreffer', 'sab_auch_gekauft' => 'Mitgekauft', 'sab_manuell' => 'Handdaten', 'sab_claude_empf' => 'Empfehlungen'];
        $out = [];
        foreach (SAB::alle_asins() as $a) {
            $a = (string) $a; if (strlen($a) !== 10 || !empty($fund[$a]) || self::asin_verwendet($a) !== null) { continue; }
            $wo = [];
            foreach ($quellen as $o => $n) { if (stripos((string) get_option($o, ''), $a) !== false) { $wo[] = $n; } }
            foreach (['sab_marken' => 'Markierung', 'sab_trotz' => '„trotzdem behalten“', 'sab_bonus' => 'Bonus', 'sab_austausch_hinten' => 'ans Ende geschoben', 'sab_austausch_okay' => 'okay belassen'] as $o => $n) { if (isset(((array) get_option($o, []))[$a])) { $wo[] = $n; } }
            $out[$a] = $wo ?: ['Test- oder Alarmliste'];
        }
        return $out;
    }

    /** Phantomprodukte, 20 Minuten zwischengespeichert; der Schlüssel enthält den Stand der Artikel und aller Listen, jede Änderung rechnet also neu. */
    public static function phantome_cached(): array {
        global $wpdb;
        $stand = isset($wpdb) ? (string) $wpdb->get_var("SELECT CONCAT(MAX(post_modified_gmt), '|', COUNT(*)) FROM {$wpdb->posts} WHERE post_status IN ('publish','future')") : '';
        $opt = []; foreach (['sab_produkte', 'sab_slots', 'sab_tests', 'sab_gruppen', 'sab_tausch', 'sab_ersatz', 'sab_amz_alt', 'sab_such_kand', 'sab_auch_gekauft', 'sab_manuell', 'sab_claude_empf', 'sab_marken', 'sab_trotz', 'sab_bonus', 'sab_austausch_hinten', 'sab_austausch_okay', 'widget_block', 'widget_text', 'widget_custom_html'] as $o) { $opt[] = get_option($o, ''); }
        $ck = 'sab_phantome_' . md5(SAB::VERSION . $stand . serialize($opt) . serialize(SAB::ab_optionen()) . count((array) SAB::alle_asins()));
        $c = get_transient($ck);
        if (is_array($c)) { return $c; }
        $c = self::phantome_finden(); set_transient($ck, $c, 20 * MINUTE_IN_SECONDS);
        return $c;
    }

    public static function phantome_html(): string {
        $ph = self::phantome_cached();
        $h = '<h3 style="margin-top:1.5em">Phantomprodukte (' . count($ph) . ')</h3><p class="description" style="max-width:820px">Produkte, die in Listen oder Regeln des Plugins stehen, aber in keinem veröffentlichten Artikel oder keiner Seite. Sie können nichts blockieren, tauchen aber manchmal in Zählungen auf. Mit dem Knopf fliegen sie aus allen Listen (Produktliste, Ersatzlisten, Gruppen, Tausch-Regeln, Markierungen).</p>';
        if (!$ph) { return $h . '<p>Keine.</p>'; }
        $h .= '<form method="post" action="' . esc_url(admin_url('admin.php?page=sab-umbau')) . '">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="phantome"><ul style="list-style:disc;margin-left:18px">';
        foreach ($ph as $a => $wo) { $h .= '<li><code>' . esc_html($a) . '</code> ' . esc_html((string) (SAB::produkte()[$a] ?? '')) . ' <small>· steht in: ' . esc_html(implode(', ', $wo)) . '</small></li>'; }
        return $h . '</ul><input type="hidden" name="sab_phantome" value="' . esc_attr(implode(',', array_keys($ph))) . '"><button class="button" onclick="return confirm(\'' . count($ph) . ' Phantomprodukte aus allen Listen entfernen?\')">Alle aus den Listen entfernen</button></form>';
    }

    /** Knopf „Neu scannen“ oben auf Umbau und Austausch. */
    public static function scan_knopf_html(string $tab): string {
        return '<form method="post" style="margin:8px 0 12px">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="' . esc_attr($tab) . '"><input type="hidden" name="sab_form" value="umbau_scan"><button class="button button-primary">&#8635; Neu scannen</button> <span class="description">Liest alle Artikel und die Produktliste neu ein und entfernt Anzeigen zu Produkten, die in keinem Artikel mehr stehen (nach Änderungen am Artikel).</span></form>';
    }

    /** Entfernt ASINs aus allen Listen (Produkte, Handdaten, Slots, Tests, Gruppen, Tausch, Alternativen, Kandidaten, Markierungen); Rückgabe: Zahl der entfernten ASINs. */
    public static function verwaiste_entfernen(array $asins): int {
        if (!$asins) { return 0; }
        $set = array_flip($asins);
        $schluessel = ['sab_produkte', 'sab_manuell', 'sab_ersatz', 'sab_amz_alt', 'sab_such_kand', 'sab_auch_gekauft', 'sab_claude_empf'];   // erste Spalte = ASIN: ganze Zeile weg
        foreach ($schluessel as $o) {
            $neu = [];
            foreach (preg_split('/\R/', (string) get_option($o, '')) as $z) { $k = SAB::asin(trim(explode('|', $z)[0])); if ($k !== '' && isset($set[$k])) { continue; } $neu[] = $z; }
            update_option($o, implode("\n", $neu), false);
        }
        $neu = [];
        foreach (preg_split('/\R/', (string) get_option('sab_tausch', '')) as $z) { if (preg_match('/\b(' . implode('|', array_map('preg_quote', $asins)) . ')\b/i', $z)) { continue; } $neu[] = $z; }
        update_option('sab_tausch', implode("\n", $neu), false);
        foreach (['sab_slots' => ',', 'sab_tests' => '|', 'sab_gruppen' => ','] as $o => $tr) {   // Liste hinter dem Namen: ASIN herausnehmen, leere Zeilen weg
            $neu = [];
            foreach (preg_split('/\R/', (string) get_option($o, '')) as $z) {
                if (strpos($z, ':') === false) { $neu[] = $z; continue; }
                [$name, $liste] = explode(':', $z, 2);
                $teile = array_values(array_filter(array_map('trim', explode($tr, $liste)), fn($t) => $t !== '' && !isset($set[SAB::asin($t)])));
                if ($teile) { $neu[] = trim($name) . ': ' . implode($tr === '|' ? ' | ' : ', ', $teile); }
            }
            update_option($o, implode("\n", $neu), false);
        }
        foreach (['sab_marken', 'sab_trotz', 'sab_bonus'] as $o) { update_option($o, array_diff_key((array) get_option($o, []), $set), false); }
        delete_transient('sab_alle_asins');
        return count($asins);
    }

    /** Ergänzt an Amazon-Startseiten- und Rezensionslinks fehlende Partner-ID des Landes und rel="sponsored nofollow noopener". @return array{0:string,1:int} */
    public static function seitenlinks_ergaenzen(string $c): array {
        $n = 0;
        $c2 = preg_replace_callback('#<a\b([^>]*)>#i', function ($m) use (&$n) {
            if (!preg_match('#href=(["\'])(.*?)\1#is', $m[1], $h)) { return $m[0]; }
            $u = html_entity_decode($h[2]); $art = SAB::seite_art($u);
            if ($art !== 'startseite' && $art !== 'rezension' && $art !== 'suche') { return $m[0]; }
            $land = preg_match('#amazon\.(es|de|fr|it|co\.uk|com\.au|com|ca)#i', $u, $lm) ? strtolower($lm[1]) : ''; $tag = $land !== '' ? SAB::tag($land) : '';
            $neu_u = $u;
            if ($tag !== '' && !preg_match('#[?&]tag=#', $u)) { $anker = ''; if (strpos($u, '#') !== false) { [$u0, $anker] = explode('#', $u, 2); $anker = '#' . $anker; } else { $u0 = $u; } $neu_u = $u0 . (strpos($u0, '?') === false ? '?' : '&') . 'tag=' . rawurlencode($tag) . $anker; }
            $attr = $m[1];
            if ($neu_u !== $u) { $attr = str_replace($h[0], 'href=' . $h[1] . esc_url_raw($neu_u) . $h[1], $attr); }
            if (preg_match('#\brel=(["\'])(.*?)\1#i', $attr, $r)) { $rel = $r[2]; foreach (['sponsored', 'nofollow', 'noopener'] as $w) { if (!preg_match('#\b' . $w . '\b#i', $rel)) { $rel .= ' ' . $w; } } $attr = str_replace($r[0], 'rel=' . $r[1] . trim($rel) . $r[1], $attr); }
            else { $attr .= ' rel="sponsored nofollow noopener"'; }
            if ($attr === $m[1]) { return $m[0]; }
            $n++; return '<a' . $attr . '>';
        }, $c);
        return [is_string($c2) ? $c2 : $c, $n];
    }

    /** Liste der Pools für den Reiter „A/B-Tests“. */
    public static function pool_tab_html(): string {
        $akt = SAB::pool_aktiv(); if (!$akt) { return ''; }
        $scan = self::ab_scan(); $h = '<h3 style="margin-top:2em">Laufende Zufallspools (' . count($akt) . ')</h3><p class="description">Produkte hinzufügen oder entfernen: auf einer der Seiten angemeldet an der Box.</p>';
        foreach ($akt as $id => $o) {
            $s = $scan[$id]['seiten'] ?? [];
            $h .= '<div style="max-width:760px">' . SAB::pool_panel((string) $id, $o, false) . ($s ? '<p>Gefunden in: ' . self::bloecke_artikel_links($s, 8) . '</p>' : '') . '</div>';
        }
        return $h;
    }

    /** Knöpfe an der Box: Pool starten, Produkt dazu oder weg, beenden. Ein neuer Pool startet mit den vier Produkten der Box. */
    public static function ajax_pool(): void {
        check_ajax_referer('sab_stelle', 'n');
        $pid = (int) ($_POST['post'] ?? 0);
        if (!$pid || !current_user_can('edit_post', $pid)) { wp_send_json_error('Keine Berechtigung.'); }
        $id = (string) ($_POST['id'] ?? ''); $tun = (string) ($_POST['tun'] ?? '');
        if (!preg_match('/^[a-f0-9]{8}$/', $id)) { wp_send_json_error('Ungültiger Block.'); }
        $alle = SAB::pool_alle(); $o = $alle[$id] ?? [];
        if ($tun === 'start') {
            $post = get_post($pid); $f = null;
            if ($post) { foreach (SAB::ab_finde((string) $post->post_content) as $x) { if ($x['id'] === $id) { $f = $x; break; } } }
            if (!$f) { wp_send_json_error('Der Viererblock steht nicht mehr so im Artikel.'); }
            if (count((array) ($o['p'] ?? [])) < 2) { $o['p'] = array_merge($f['p'][0]['asins'], $f['p'][1]['asins']); }
            $o['an'] = 1; $o['start'] = $o['start'] ?? gmdate('Y-m-d');
            $ab = SAB::ab_optionen(); if (!empty($ab[$id]['an'])) { $ab[$id]['an'] = 0; update_option('sab_ab', $ab, false); }   // Paar-Test und Pool schließen sich aus
            SAB::pool_db();
        } elseif (!$o) {
            wp_send_json_error('Für diese Box läuft kein Pool.');
        } elseif ($tun === 'aus') {
            $o['an'] = 0;
        } elseif ($tun === 'weg') {
            $o['p'] = array_values(array_diff((array) $o['p'], [SAB::asin((string) ($_POST['asin'] ?? ''))]));
            if (count($o['p']) < 2) { wp_send_json_error('Mindestens zwei Produkte müssen bleiben.'); }
        } elseif ($tun === 'dazu') {
            $neu = self::asin_aus_text((string) wp_unslash($_POST['asin'] ?? ''));
            if (strlen($neu) !== 10) { wp_send_json_error('Bitte eine ASIN oder einen Amazon-Link mit /dp/… eingeben.'); }
            if (in_array($neu, (array) $o['p'], true)) { wp_send_json_error('Das Produkt ist schon im Pool.'); }
            if (count((array) $o['p']) >= SAB::POOL_MAX) { wp_send_json_error('Höchstens ' . SAB::POOL_MAX . ' Produkte.'); }
            if (!self::neues_produkt_vorladen($neu)) { wp_send_json_error('Amazon liefert zu ' . $neu . ' gerade kein Bild oder keine Daten.'); }
            $o['p'][] = $neu;
        } else { wp_send_json_error('Unbekannte Aktion.'); }
        $alle[$id] = $o; update_option('sab_pool', $alle, false); delete_transient('sab_alle_asins');
        wp_send_json_success(['an' => (int) $o['an'], 'n' => count($o['p'])]);
    }

    /** Schalter im Reiter A/B-Tests: Etikett-Test an/aus, Text. Legt den Test an (Standard aus) oder pausiert ihn; Zahlen bleiben. */
    public static function etikett_speichern(): string {
        $an = !empty($_POST['sab_etk_an']); $text = sanitize_text_field(wp_unslash((string) ($_POST['sab_etk_text'] ?? '')));
        update_option('sab_etikett', ['an' => $an ? 1 : 0, 'text' => mb_substr($text, 0, 24)], false);
        $opt = SAB::ab_optionen(); $o = $opt[SAB::ETIKETT_ID] ?? ['ziel' => SAB::AB_ZIEL, 'a' => [], 'b' => [], 'et' => 1];
        if ($an && (empty($o['an']) || empty($o['start']))) { $o['start'] = gmdate('Y-m-d'); }
        $o['an'] = $an ? 1 : 0; $o['et'] = 1; $o['a'] = []; $o['b'] = [];
        $o['ziel'] = max(100, (int) ($_POST['sab_etk_ziel'] ?? ($o['ziel'] ?? SAB::AB_ZIEL)));
        $opt[SAB::ETIKETT_ID] = $o; update_option('sab_ab', $opt, false); delete_transient('sab_alle_asins');
        return $an ? 'Etikett-Test läuft: alle Einzelkarten zeigen je zur Hälfte mit und ohne Etikett (Crawler sehen eine Variante pro Tag).' : 'Etikett-Test aus. Die Zahlen bleiben gespeichert.';
    }

    public static function bewegung_speichern(): string {
        $an = !empty($_POST['sab_bw_an']);
        update_option('sab_bewegung', ['an' => $an ? 1 : 0], false);
        $opt = SAB::ab_optionen(); $o = $opt[SAB::BEWEGUNG_ID] ?? ['ziel' => SAB::AB_ZIEL, 'a' => [], 'b' => [], 'c' => [], 'et' => 1, 'bw' => 1];
        if ($an && (empty($o['an']) || empty($o['start']))) { $o['start'] = gmdate('Y-m-d'); }
        delete_transient('sab_alle_asins'); $o['an'] = $an ? 1 : 0; $o['et'] = 1; $o['bw'] = 1; $o['a'] = []; $o['b'] = []; $o['c'] = [];
        $o['ziel'] = max(100, (int) ($_POST['sab_bw_ziel'] ?? ($o['ziel'] ?? SAB::AB_ZIEL)));
        $opt[SAB::BEWEGUNG_ID] = $o; update_option('sab_ab', $opt, false); delete_transient('sab_alle_asins');
        return $an ? 'Bewegungstest läuft: Buch-Widgets zeigen je zu einem Drittel keine Bewegung, Wackeln mit Glanz oder Insekt auf Blume (Crawler sehen eine Variante pro Tag; wer „Bewegung reduzieren“ eingestellt hat, sieht in jeder Variante keine).' : 'Bewegungstest aus. Die Zahlen bleiben gespeichert.';
    }

    public static function bewegung_formular_html(): string {
        $o = (array) get_option('sab_bewegung', []); $ab = SAB::ab_optionen()[SAB::BEWEGUNG_ID] ?? [];
        $z = SAB::ab_zahlen()[SAB::BEWEGUNG_ID]['v'] ?? [];
        $t = '';
        foreach (['A' => 'Keine Bewegung', 'B' => 'Wackeln und Glanz', 'C' => 'Insekt landet auf Blume'] as $v => $n) {
            $b = (int) ($z[$v]['n'] ?? 0); $k = (int) ($z[$v]['k'] ?? 0);
            $t .= '<tr><td>' . $v . ': ' . esc_html($n) . '</td><td>' . $b . '</td><td>' . $k . '</td><td>' . ($b ? number_format_i18n(100 * $k / $b, 2) . ' %' : '–') . '</td></tr>';
        }
        return '<div style="border:1px solid #c3c4c7;background:#fff;padding:10px 16px;margin:12px 0;max-width:900px"><h3 style="margin-top:0">Bewegungstest: wirken die Bewegungen am Buch in der Seitenleiste?</h3>'
            . '<p class="description">Gilt für Buch-Widgets (<code>[amz_widget typ="buch"]</code>) und nur am Desktop mit Maus. Ein Drittel der Besucher sieht keine Bewegung, ein Drittel das Wackeln und den Glanz, ein Drittel ein Insekt, das zu einer Blume fliegt, landet und wieder wegfliegt. Wer „Bewegung reduzieren“ eingestellt hat, sieht in jeder Variante nichts Bewegtes. Gezählt werden Sichtungen und Klicks ohne Cookie.</p>'
            . '<form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="tests"><input type="hidden" name="sab_form" value="bewegung">'
            . '<label><input type="checkbox" name="sab_bw_an" value="1"' . (!empty($o['an']) ? ' checked' : '') . '> <strong>Bewegungstest läuft</strong></label> '
            . '<label style="margin-left:14px">Ziel <input type="number" min="100" step="100" name="sab_bw_ziel" value="' . (int) ($ab['ziel'] ?? SAB::AB_ZIEL) . '" style="width:80px"> Besuche</label> '
            . '<button class="button button-primary" style="margin-left:14px">Speichern</button></form>'
            . '<table class="widefat striped" style="max-width:600px;margin-top:10px"><thead><tr><th>Variante</th><th>Sichtungen</th><th>Klicks</th><th>Klickrate</th></tr></thead><tbody>' . $t . '</tbody></table></div>';
    }

    public static function etikett_formular_html(): string {
        $o = (array) get_option('sab_etikett', []); $ab = SAB::ab_optionen()[SAB::ETIKETT_ID] ?? [];
        return '<div style="border:1px solid #c3c4c7;background:#fff;padding:10px 16px;margin:12px 0;max-width:900px"><h3 style="margin-top:0">Etikett-Test: wirkt ein kleines Etikett an der Karte?</h3>'
            . '<p class="description">Ein Test für alle Einzelkarten zusammen: die eine Hälfte der Besucher sieht die Karte mit kleinem Aufkleber (zum Beispiel „' . esc_html(SAB::ETIKETT_TEXTE[SAB::land('')] ?? 'Recommended') . '“), die andere ohne. Gezählt werden Klicks je Variante, ohne Cookie. Tötende und gesperrte Produkte bekommen nie ein Etikett. Crawler sehen eine Variante pro Tag.</p>'
            . '<form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="tests"><input type="hidden" name="sab_form" value="etikett">'
            . '<label><input type="checkbox" name="sab_etk_an" value="1"' . (!empty($o['an']) ? ' checked' : '') . '> <strong>Etikett-Test läuft</strong></label> '
            . '<label style="margin-left:14px">Text <input type="text" name="sab_etk_text" maxlength="24" value="' . esc_attr((string) ($o['text'] ?? '')) . '" placeholder="' . esc_attr(SAB::ETIKETT_TEXTE[SAB::land('')] ?? 'Recommended') . '" style="width:150px"></label> '
            . '<label style="margin-left:14px">Ziel <input type="number" min="100" step="100" name="sab_etk_ziel" value="' . (int) ($ab['ziel'] ?? SAB::AB_ZIEL) . '" style="width:80px"> Besuche</label> '
            . '<button class="button button-primary" style="margin-left:14px">Speichern</button></form></div>';
    }

    /** Formular im Umbau-Reiter unter einem fertigen Widget: Test starten oder beenden. */
    public static function ab_widget_form_html(string $id, array $w): string {
        if (!preg_match('#\[amz_widget\b[^\]]*\btyp="buch"[^\]]*\basin="([A-Za-z0-9]{10})"#', (string) $w['inhalt'], $m) && !preg_match('#\[amz_widget\b[^\]]*\basin="([A-Za-z0-9]{10})"[^\]]*\btyp="buch"#', (string) $w['inhalt'], $m)) { return ''; }
        $asin = strtoupper($m[1]); $lauf = null;
        foreach (SAB::ab_aktiv() as $tid => $o) { if (!empty($o['w']) && ($o['a'][0] ?? '') === $asin) { $lauf = [$tid, $o]; } }
        $kopf = '<form method="post" action="' . esc_url(admin_url('admin.php?page=sab-umbau#sab-w-' . $id)) . '" style="margin-top:8px;border-top:1px solid #eee;padding-top:8px">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="ab_widget"><input type="hidden" name="sab_wid" value="' . esc_attr($id) . '"><input type="hidden" name="sab_abw_asin" value="' . esc_attr($asin) . '">';
        if ($lauf) {
            return $kopf . '<strong>&#9878; A/B-Test läuft:</strong> ' . esc_html($asin) . ' gegen ' . esc_html((string) $lauf[1]['b'][0]) . (!empty($lauf[1]['c'][0]) ? ' gegen ' . esc_html((string) $lauf[1]['c'][0]) : '') . ' (Zahlen im Reiter A/B-Tests und in der Statistik) <button class="button" name="sab_abw" value="stop:' . esc_attr($lauf[0]) . '" onclick="return confirm(\'Test beenden? Die Zahlen bleiben gespeichert.\')">Test beenden</button></form>';
        }
        return $kopf . '<details><summary><strong>&#9878; A/B-Test: dieses Widget gegen ein anderes Produkt</strong></summary><p class="description">Besucher sehen je zur Hälfte (mit dritter Variante je zu einem Drittel) diese Karte oder die Karte mit dem anderen Produkt. Das Widget selbst bleibt unverändert. Leere Felder bleiben leer (außer dem Titel, der dann der Kurzname des Produkts ist).</p>'
            . '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:8px">'
            . '<label>ASIN oder Amazon-Link des anderen Produkts<br><input type="text" name="sab_abw_neu" style="width:100%"></label><label>Etikett<br><input type="text" name="sab_abw_marke" style="width:100%"></label><label>Titel<br><input type="text" name="sab_abw_titel" style="width:100%"></label><label>Kurztext<br><input type="text" name="sab_abw_text" style="width:100%"></label><label>Knopftext (leer = Standard)<br><input type="text" name="sab_abw_knopf" style="width:100%"></label></div>'
            . '<p class="description" style="margin-top:10px"><strong>Dritte Variante (optional, A/B/C-Test):</strong> ASIN leer lassen für einen reinen A/B-Test.</p><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:8px">'
            . '<label>ASIN oder Amazon-Link<br><input type="text" name="sab_abw_c_neu" style="width:100%"></label><label>Etikett<br><input type="text" name="sab_abw_c_marke" style="width:100%"></label><label>Titel<br><input type="text" name="sab_abw_c_titel" style="width:100%"></label><label>Kurztext<br><input type="text" name="sab_abw_c_text" style="width:100%"></label><label>Knopftext (leer = Standard)<br><input type="text" name="sab_abw_c_knopf" style="width:100%"></label></div>'
            . '<p><button class="button button-primary" name="sab_abw" value="start" onclick="return confirm(\'A/B-Test starten? Besucher sehen dann je zur Hälfte die eine oder die andere Karte. Ziel: 1000 Besuche.\')">Test starten</button></p></details></form>';
    }

    /** Speichern aus dem Umbau-Reiter. @return string Meldung */
    public static function ab_widget_speichern(): string {
        $akt = (string) ($_POST['sab_abw'] ?? ''); $opt = SAB::ab_optionen();
        if (strpos($akt, 'stop:') === 0) {
            $tid = substr($akt, 5);
            if (!isset($opt[$tid])) { return 'Test nicht gefunden.'; }
            $opt[$tid]['an'] = 0; update_option('sab_ab', $opt, false); delete_transient('sab_alle_asins');
            return 'A/B-Test beendet, die Zahlen bleiben gespeichert.';
        }
        $asin = SAB::asin((string) ($_POST['sab_abw_asin'] ?? '')); $neu = self::asin_aus_text((string) wp_unslash($_POST['sab_abw_neu'] ?? ''));
        if (strlen($asin) !== 10 || strlen($neu) !== 10 || $neu === $asin) { return 'Bitte ein anderes Produkt eintragen (gültige ASIN oder Amazon-Link mit /dp/…). Nichts gestartet.'; }
        foreach (SAB::ab_aktiv() as $o) { if (!empty($o['w']) && ($o['a'][0] ?? '') === $asin) { return 'Für dieses Widget läuft schon ein Test.'; } }
        if (!self::neues_produkt_vorladen($neu)) { return 'Amazon liefert zu ' . $neu . ' gerade kein Bild oder keine Daten. Nichts gestartet.'; }
        $feld = function (string $pre) use ($neu): array {
            $t = sanitize_text_field(wp_unslash($_POST[$pre . 'titel'] ?? ''));
            return ['titel' => $t, 'text' => sanitize_text_field(wp_unslash($_POST[$pre . 'text'] ?? '')), 'marke' => sanitize_text_field(wp_unslash($_POST[$pre . 'marke'] ?? '')), 'knopf' => sanitize_text_field(wp_unslash($_POST[$pre . 'knopf'] ?? ''))];
        };
        $wf = $feld('sab_abw_'); if ($wf['titel'] === '') { $wf['titel'] = (string) (SAB::produkte()[$neu] ?? ''); }
        $c = ''; $wfc = [];
        if (trim((string) wp_unslash($_POST['sab_abw_c_neu'] ?? '')) !== '') {
            $c = self::asin_aus_text((string) wp_unslash($_POST['sab_abw_c_neu']));
            if (strlen($c) !== 10 || $c === $asin || $c === $neu) { return 'Die dritte Variante braucht ein weiteres, anderes Produkt (gültige ASIN oder Amazon-Link mit /dp/…). Nichts gestartet.'; }
            if (!self::neues_produkt_vorladen($c)) { return 'Amazon liefert zu ' . $c . ' gerade kein Bild oder keine Daten. Nichts gestartet.'; }
            $wfc = $feld('sab_abw_c_'); if ($wfc['titel'] === '') { $wfc['titel'] = (string) (SAB::produkte()[$c] ?? ''); }
        }
        $id = substr(md5('w|' . $asin . '|' . $neu . ($c !== '' ? '|' . $c : '')), 0, 8);
        $opt[$id] = ['an' => 1, 'ziel' => SAB::AB_ZIEL, 'start' => gmdate('Y-m-d'), 'a' => [$asin], 'b' => [$neu], 'w' => 1, 'wf' => $wf];
        if ($c !== '') { $opt[$id]['c'] = [$c]; $opt[$id]['wfc'] = $wfc; }
        update_option('sab_ab', $opt, false); delete_transient('sab_alle_asins');
        return 'A/B' . ($c !== '' ? '/C' : '') . '-Test gestartet: ' . $asin . ' gegen ' . $neu . ($c !== '' ? ' gegen ' . $c : '') . '. Die Zahlen erscheinen im Reiter A/B-Tests.';
    }

    /** Grund, warum ein Produkt als Gegner vorgeschlagen wird (aus Quelle, Passung, Score, eigenen Klicks). */
    public static function ab_warum(array $c, array $kz, array $gruppe): string {
        $q = (string) ($c['quelle'] ?? ''); $t = [];
        if (in_array($c['asin'], $gruppe, true)) { $t[] = 'gehört zur selben Produktgruppe'; }
        elseif ((int) ($c['passt'] ?? 0) >= 2) { $t[] = 'gleiche Produktart'; }
        elseif ((int) ($c['passt'] ?? 0) === 1) { $t[] = 'ähnlicher Name'; }
        $t[] = 'Quelle: ' . $q;
        if (isset($c['score']) && $c['score'] !== null) { $t[] = 'Score ' . (int) $c['score'] . ' von 100'; }
        $k = (int) ($kz[$c['asin']]['n'] ?? 0);
        $t[] = $k > 0 ? $k . ' Klicks bisher auf deinen Seiten' : 'noch keine Klicks bei dir (neu im Test)';
        $t[] = !empty($c['ok']) ? 'lieferbar' : 'Lieferbarkeit unklar';
        return implode(' · ', $t);
    }

    /** Frontend: Gegner für ein einzelnes Produkt vorschlagen (wie beim Tauschen, aber ohne Produkte, die schon im Artikel stehen, mit Begründung). */
    public static function ajax_ab_kand(): void {
        [$post, $c_, , , $tag_, $pos_, , $asin] = self::stelle_pruefen();
        $land = SAB::land(''); $d = SAB::uebersicht_daten($land, false); $trotz = (array) get_option('sab_trotz', []);
        $fund = SAB::fundstellen([$asin]); $namen = SAB::produkte();
        $name = ($namen[$asin] ?? '') ?: SAB::kurzname_aus_titel((string) ($d['items'][$asin]['titel'] ?? ''));
        $k = SAB::austausch_kandidaten($asin, (string) $name, (array) $d, $trotz, $fund, 12);
        $kz = self::klickzahlen(); $out = [];
        $gruppe = []; foreach (SAB::gruppen() as $liste) { if (in_array($asin, $liste, true)) { $gruppe = array_merge($gruppe, $liste); } }
        foreach ($k['liste'] as $c) {
            if (stripos($c_, (string) $c['asin']) !== false) { continue; }   // steht schon im Artikel: kein Gegner
            $x = (array) $c['x'];
            $out[] = ['asin' => $c['asin'], 'name' => ($namen[$c['asin']] ?? '') ?: SAB::kurzname_aus_titel((string) ($x['titel'] ?? '')), 'score' => $c['score'], 'preis' => (string) ($x['preis'] ?? ''), 'img' => !empty($x['bilder'][0]) ? (string) $x['bilder'][0] : '', 'quelle' => $c['quelle'], 'ok' => (bool) $c['ok'], 'warum' => self::ab_warum($c, $kz, $gruppe)];
        }
        $ps = []; foreach (SAB::alle_asins() as $a_) { if (stripos($c_, (string) $a_) !== false) { continue; } $ps[] = [(string) $a_, (string) ($namen[$a_] ?? ''), mb_substr((string) ($d['items'][$a_]['titel'] ?? ''), 0, 90), isset($d['items'][$a_]) ? (int) SAB::score(array_merge((array) $d['items'][$a_], ['trotz' => isset($trotz[$a_])]))[0] : -1]; }
        wp_send_json_success(['alt' => $name ?: $asin, 'liste' => $out, 'ps' => $ps]);
    }

    /** Frontend: Gegner für einen Zweierblock vorschlagen: andere Zweierblöcke, die auf deiner Webseite schon vorkommen, mit gutem Score. */
    public static function ajax_ab_blockkand(): void {
        check_ajax_referer('sab_stelle', 'n');
        $pid = (int) ($_POST['post'] ?? 0);
        if (!$pid || !current_user_can('edit_post', $pid)) { wp_send_json_error('Keine Berechtigung.'); }
        $post = get_post($pid); if (!$post) { wp_send_json_error('Artikel nicht gefunden.'); }
        $c_ = (string) $post->post_content; $land = SAB::land(''); $d = SAB::uebersicht_daten($land, false); $items = (array) ($d['items'] ?? []); $namen = SAB::produkte(); $trotz = (array) get_option('sab_trotz', []); $kz = self::klickzahlen();
        $bl = self::bloecke_daten(); $out = [];
        foreach ((array) ($bl['bloecke'][2] ?? []) as $b) {
            $as = (array) $b['asins']; if (count($as) !== 2) { continue; }
            $skip = false; $sum = 0; $kl = 0; $prod = [];
            foreach ($as as $a) {
                $x = $items[$a] ?? null; $tc = ($namen[$a] ?? '') . ' ' . (string) ($x['titel'] ?? '');
                if (!$x || stripos($c_, (string) $a) !== false || SAB::toetend($tc) || empty($x['lieferbar'])) { $skip = true; break; }
                $sc = (int) SAB::score(array_merge((array) $x, ['trotz' => isset($trotz[$a])]))[0]; $sum += $sc; $kl += (int) ($kz[$a]['n'] ?? 0);
                $prod[] = ['asin' => $a, 'name' => ($namen[$a] ?? '') ?: SAB::kurzname_aus_titel((string) ($x['titel'] ?? '')), 'img' => !empty($x['bilder'][0]) ? (string) $x['bilder'][0] : '', 'score' => $sc];
            }
            if ($skip) { continue; }
            $out[] = ['asins' => $as, 'prod' => $prod, 'rang' => $sum / 2 + min(10, (int) $b['n']), 'warum' => 'Steht als Zweierblock schon in ' . count((array) $b['posts']) . ' Artikel(n) · Ø Score ' . (int) round($sum / 2) . ' von 100 · beide lieferbar · ' . $kl . ' Klicks bisher · keines steht schon in diesem Artikel'];
        }
        usort($out, fn($p, $q) => $q['rang'] <=> $p['rang']);
        wp_send_json_success(['liste' => array_slice($out, 0, 6)]);
    }

    /** Frontend: Zweierblock-Test starten. */
    public static function ajax_ab_block(): void {
        check_ajax_referer('sab_stelle', 'n');
        $pid = (int) ($_POST['post'] ?? 0);
        if (!$pid || !current_user_can('edit_post', $pid)) { wp_send_json_error('Keine Berechtigung.'); }
        $post = get_post($pid);
        $a = array_values(array_unique(array_filter(array_map([__CLASS__, 'asin'], explode(',', (string) wp_unslash($_POST['a'] ?? ''))))));
        $b = array_values(array_unique(array_filter(array_map([__CLASS__, 'asin_aus_text'], array_map('trim', explode(',', (string) wp_unslash($_POST['b'] ?? '')))))));
        if (!$post || count($a) !== 2 || count($b) !== 2 || array_intersect($a, $b)) { wp_send_json_error('Bitte zwei andere Produkte für den zweiten Block wählen.'); }
        foreach ($a as $x) { if (stripos((string) $post->post_content, $x) === false) { wp_send_json_error('Der Block steht nicht mehr so im Artikel. Bitte die Seite neu laden.'); } }
        if (SAB::ab_zweier($a)) { wp_send_json_error('Für diesen Block läuft schon ein Test.'); }
        foreach ($b as $x) { if (!self::neues_produkt_vorladen($x)) { wp_send_json_error('Amazon liefert zu ' . $x . ' gerade kein Bild oder keine Daten. Nicht gestartet.'); } }
        $sa = $a; sort($sa); $sb = $b; sort($sb);
        $id = substr(md5('z|' . implode(',', $sa) . '|' . implode(',', $sb)), 0, 8);
        $opt = SAB::ab_optionen();
        $opt[$id] = ['an' => 1, 'ziel' => SAB::AB_ZIEL, 'start' => gmdate('Y-m-d'), 'a' => $a, 'b' => $b, 'z' => 1];
        update_option('sab_ab', $opt, false); delete_transient('sab_alle_asins');
        wp_send_json_success(['id' => $id]);
    }

    /** Frontend-Knopf: Test an oder aus. Viererblock starten (Block muss im Artikel stehen) oder einen laufenden Test beenden. */
    public static function ajax_ab_schalten(): void {
        check_ajax_referer('sab_stelle', 'n');
        $pid = (int) ($_POST['post'] ?? 0);
        if (!$pid || !current_user_can('edit_post', $pid)) { wp_send_json_error('Keine Berechtigung.'); }
        $id = (string) ($_POST['id'] ?? '');
        if (!preg_match('/^[a-f0-9]{8}$/', $id)) { wp_send_json_error('Ungültiger Test.'); }
        $opt = SAB::ab_optionen(); $o = $opt[$id] ?? [];
        if (empty($_POST['an'])) {
            if (!$o) { wp_send_json_error('Test nicht gefunden.'); }
            $o['an'] = 0; $opt[$id] = $o; update_option('sab_ab', $opt, false); delete_transient('sab_alle_asins');
            wp_send_json_success(['an' => 0]);
        }
        if (!$o) {
            $post = get_post($pid); $f = null;
            if ($post) { foreach (SAB::ab_finde((string) $post->post_content) as $x) { if ($x['id'] === $id) { $f = $x; break; } } }
            if (!$f) { wp_send_json_error('Der Viererblock steht nicht mehr so im Artikel.'); }
            $pa = $f['p'][0]['v'] === 'A' ? $f['p'][0] : $f['p'][1]; $pb = $f['p'][0]['v'] === 'A' ? $f['p'][1] : $f['p'][0];
            $o = ['a' => $pa['asins'], 'b' => $pb['asins'], 'ziel' => SAB::AB_ZIEL];
        }
        if (empty($o['an']) || empty($o['start'])) { $o['start'] = gmdate('Y-m-d'); }
        $o['an'] = 1; $opt[$id] = $o; update_option('sab_ab', $opt, false); delete_transient('sab_alle_asins');
        wp_send_json_success(['an' => 1]);
    }

    /** Frontend-Knopf an einer Karte: dieses Produkt tritt gegen ein anderes an. */
    public static function ajax_ab_einzel(): void {
        check_ajax_referer('sab_stelle', 'n');
        $pid = (int) ($_POST['post'] ?? 0);
        if (!$pid || !current_user_can('edit_post', $pid)) { wp_send_json_error('Keine Berechtigung.'); }
        $asin = SAB::asin((string) wp_unslash($_POST['asin'] ?? '')); $neu = self::asin_aus_text((string) wp_unslash($_POST['neu'] ?? ''));
        $post = get_post($pid);
        if (strlen($asin) !== 10 || strlen($neu) !== 10 || $neu === $asin) { wp_send_json_error('Bitte ein anderes Produkt wählen (gültige ASIN oder Amazon-Link mit /dp/…).'); }
        if (!$post || stripos((string) $post->post_content, $asin) === false) { wp_send_json_error('Das Produkt steht nicht mehr so im Artikel. Bitte die Seite neu laden.'); }
        if (SAB::ab_einzel($asin)) { wp_send_json_error('Für dieses Produkt läuft schon ein Test.'); }
        if (!self::neues_produkt_vorladen($neu)) { wp_send_json_error('Amazon liefert zu ' . $neu . ' gerade kein Bild oder keine Daten. Nicht gestartet.'); }
        $id = substr(md5('e|' . $asin . '|' . $neu), 0, 8);
        $opt = SAB::ab_optionen();
        $opt[$id] = ['an' => 1, 'ziel' => SAB::AB_ZIEL, 'start' => gmdate('Y-m-d'), 'a' => [$asin], 'b' => [$neu], 'e' => 1];
        update_option('sab_ab', $opt, false); delete_transient('sab_alle_asins');
        wp_send_json_success(['id' => $id]);
    }

    /** Alle Viererblöcke der Webseite (Cache 15 Min.): id => [asins => [A, B], seiten => [post_id => Titel]] */
    public static function ab_scan(bool $neu = false): array {
        $c = get_transient('sab_ab_scan');
        if (is_array($c) && !$neu) { return $c; }
        global $wpdb; $out = [];
        if (isset($wpdb)) {
            foreach ((array) $wpdb->get_results("SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status='publish' AND post_type IN ('post','page') AND post_content LIKE '%[amz\\_karten%'", ARRAY_A) as $r) {
                foreach (SAB::ab_finde((string) $r['post_content']) as $f) {
                    $a = $f['p'][0]['v'] === 'A' ? $f['p'][0] : $f['p'][1]; $b = $f['p'][0]['v'] === 'A' ? $f['p'][1] : $f['p'][0];
                    $out[$f['id']]['asins'] = ['A' => $a['asins'], 'B' => $b['asins']];
                    $out[$f['id']]['seiten'][(int) $r['ID']] = (string) $r['post_title'];
                }
            }
        }
        set_transient('sab_ab_scan', $out, 15 * MINUTE_IN_SECONDS);
        return $out;
    }

    public static function ab_pfad_von(int $id): string { $l = get_permalink($id); return $l ? (string) wp_parse_url($l, PHP_URL_PATH) : ''; }

    public static function ab_produkt_html(string $asin): string {
        $namen = SAB::produkte(); $land = SAB::land('');
        $p = SAB::produkt($asin, $land, false, false);
        $nm = (string) ($namen[$asin] ?? ($p['titel'] ?? $asin));
        $bild = $p ? SAB::bild_url($p, $asin, $land) : '';
        return '<span class="sab-ab-prod">' . ($bild !== '' ? '<img src="' . esc_url($bild) . '" alt="" loading="lazy">' : '<span class="sab-ab-leer"></span>') . '<span>' . esc_html(mb_substr($nm, 0, 60)) . '<br><code>' . esc_html($asin) . '</code></span></span>';
    }

    public static function ab_css(): string {
        return '<style>.sab-ab-karte{border:1px solid #dcdcde;border-radius:10px;background:#fff;padding:14px 16px;margin:14px 0;max-width:1100px}'
            . '.sab-ab-kopf{display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;justify-content:space-between;margin:0 0 10px}'
            . '.sab-ab-badge{display:inline-block;padding:3px 10px;border-radius:999px;font-weight:600;font-size:12px}.sab-ab-badge.ok{background:#d9f2e0;color:#0a5c25}.sab-ab-badge.mid{background:#fff1cc;color:#6b4b00}.sab-ab-badge.run{background:#e1ecf7;color:#17446d}'
            . '.sab-ab-paare{display:grid;grid-template-columns:1fr 1fr;gap:12px}@media(max-width:782px){.sab-ab-paare{grid-template-columns:1fr}}'
            . '.sab-ab-paar{border:1px solid #e0e0e0;border-radius:8px;padding:10px;border-left-width:6px}.sab-ab-paar.a{border-left-color:#2271b1}.sab-ab-paar.b{border-left-color:#e68a00}.sab-ab-paar.c{border-left-color:#2f9e55}.sab-ab-bereich i.c{background:#2f9e55}.sab-ab-balken .c{background:#2f9e55}.sab-ab-paar.sieg{background:#f4fbf6;box-shadow:0 0 0 2px #46b450 inset}'
            . '.sab-ab-paar h4{margin:0 0 6px;font-size:14px}.sab-ab-prod{display:flex;gap:8px;align-items:center;margin:4px 0;font-size:12px}.sab-ab-prod img{width:44px;height:44px;object-fit:contain;background:#fff;border:1px solid #eee;border-radius:4px}.sab-ab-leer{width:44px;height:44px;background:#f0f0f1;border-radius:4px;display:inline-block}'
            . '.sab-ab-zahl{font-size:24px;font-weight:700;line-height:1.1;margin:8px 0 0}.sab-ab-klein{color:#50575e;font-size:12px}'
            . '.sab-ab-balken{height:12px;background:#eef0f2;border-radius:6px;overflow:hidden;margin:6px 0}.sab-ab-balken i{display:block;height:100%}.sab-ab-balken .a{background:#2271b1}.sab-ab-balken .b{background:#e68a00}.sab-ab-balken .z{background:#46b450}'
            . '.sab-ab-bereich{position:relative;height:14px;background:#f0f0f1;border-radius:7px;margin:6px 0 2px}.sab-ab-bereich i{position:absolute;top:3px;height:8px;border-radius:4px;opacity:.85}.sab-ab-bereich i.a{background:#2271b1}.sab-ab-bereich i.b{background:#e68a00}'
            . '.sab-ab-erkl{background:#f6f7f7;border-radius:8px;padding:8px 12px;margin:10px 0 0;font-size:13px}.sab-ab-erkl p{margin:.4em 0}</style>';
    }

    /** Eine Test-Karte: Produkte beider Paare, Score, Fortschritt, Bereiche, Urteil, Seiten und Verlauf. */
    public static function ab_karte_html(string $id, array $o, array $z, bool $voll): string {
        if (!empty($o['c']) || !empty($o['bw']) || !empty($o['btn'])) { return self::ab_karte_multi_html($id, $o, $z, $voll); }
        $r = $z['r'] ?? SAB::ab_bewerten(0, 0, 0, 0, max(1, (int) ($o['ziel'] ?? SAB::AB_ZIEL)));
        [$kl, $titel, $erkl] = SAB::ab_status_text($r);
        $h = '<div class="sab-ab-karte"><div class="sab-ab-kopf"><strong>Test ' . esc_html($id) . '</strong><span class="sab-ab-badge ' . $kl . '">' . esc_html($titel) . '</span></div>';
        $h .= '<p class="sab-ab-klein" style="margin:0 0 8px">' . esc_html($erkl) . '</p>';
        $h .= '<div class="sab-ab-balken" title="Fortschritt zum Ziel"><i class="z" style="width:' . round($r['fortschritt'] * 100) . '%"></i></div>';
        $h .= '<p class="sab-ab-klein" style="margin:0 0 10px">' . (int) $r['gesamt'] . ' von ' . (int) $r['ziel'] . ' Besuchen (' . round($r['fortschritt'] * 100) . ' %) · Start ' . esc_html(date_i18n('d.m.Y', strtotime((string) ($o['start'] ?? 'now')))) . '</p>';
        $h .= '<div class="sab-ab-paare">';
        $maxp = max(0.0001, $r['pA'], $r['pB'], $r['ciA'][1], $r['ciB'][1]);
        foreach (['A', 'B'] as $v) {
            $l = strtolower($v); $asins = (array) ($o[$l] ?? []);
            $n = $r['n' . $v]; $k = $r['k' . $v]; $p = $r['p' . $v]; $ci = $r['ci' . $v];
            $sieg = $r['status'] === 'klar' && $r['sieger'] === $v;
            $h .= '<div class="sab-ab-paar ' . $l . ($sieg ? ' sieg' : '') . '"><h4>' . (!empty($o['btn']) ? ['A' => 'Dezent, weiß mit Rand (A)', 'B' => 'Auffälliger, grün gefüllt (B)'][$v] : (!empty($o['bw']) ? ['A' => 'Keine Bewegung (A)', 'B' => 'Wackeln und Glanz (B)', 'C' => 'Insekt auf Blume (C)'][$v] : (!empty($o['kk']) ? ($v === 'A' ? 'Große Karte (A)' : 'Schmale Querkarte (B)') : (!empty($o['et']) ? ($v === 'A' ? 'Ohne Etikett (A)' : 'Mit Etikett (B)') : 'Paar ' . $v)))) . ($sieg ? ' &#127942;' : '') . '</h4>';
            foreach ($asins as $a) { $h .= self::ab_produkt_html((string) $a); }
            $h .= '<div class="sab-ab-zahl">' . SAB::ab_pct($p) . '</div><div class="sab-ab-klein">Klickrate: ' . (int) $k . ' Klicks bei ' . (int) $n . ' Einblendungen</div>';
            $h .= '<div class="sab-ab-bereich" title="95 %-Bereich der wahren Klickrate"><i class="' . $l . '" style="left:' . round(100 * $ci[0] / $maxp / 1.05, 1) . '%;width:' . max(1, round(100 * ($ci[1] - $ci[0]) / $maxp / 1.05, 1)) . '%"></i></div>';
            $h .= '<div class="sab-ab-klein">Wahrscheinlich zwischen ' . SAB::ab_pct($ci[0]) . ' und ' . SAB::ab_pct($ci[1]) . ' (±' . SAB::ab_pct($r['se' . $v], 2) . ' Streuung)</div></div>';
        }
        $h .= '</div>';
        if ($r['p_wert'] !== null) {
            $h .= '<p style="margin:12px 0 0"><strong>Verlässlichkeit:</strong> ' . ($r['wahrsch_A'] >= 0.5 ? 'Paar A' : 'Paar B') . ' ist mit <strong>' . SAB::ab_pct($r['sicherheit'], 0) . '</strong> Wahrscheinlichkeit wirklich besser'
               . ' · Zufallswert (p) ' . number_format((float) $r['p_wert'], 3, ',', '.') . ' · Unterschied A minus B: ' . ($r['diff'] >= 0 ? '+' : '−') . number_format(abs($r['diff']) * 100, 2, ',', '.') . ' Prozentpunkte (95 %-Bereich ' . number_format($r['diff_ci'][0] * 100, 2, ',', '.') . ' bis ' . number_format($r['diff_ci'][1] * 100, 2, ',', '.') . ')</p>';
            if ($r['noch'] !== null && $r['status'] !== 'klar') { $h .= '<p class="sab-ab-klein" style="margin:4px 0 0">Wenn der heutige Abstand bleibt, braucht der Test noch etwa ' . (int) $r['noch'] . ' Besuche je Paar, um ihn sicher zu erkennen.</p>'; }
            if ($r['kleinster'] !== null) { $h .= '<p class="sab-ab-klein" style="margin:4px 0 0">Mit ' . (int) $r['ziel'] . ' Besuchen erkennt der Test nur Unterschiede ab etwa ' . number_format($r['kleinster'] * 100, 1, ',', '.') . ' Prozentpunkten (bei dieser Klickrate).</p>'; }
        }
        if ($voll) {
            if (!empty($z['s'])) {
                $h .= '<details style="margin:10px 0 0"><summary><strong>Seiten, auf denen der Test läuft (' . count($z['s']) . ')</strong></summary><table class="widefat striped" style="margin-top:6px"><thead><tr><th>Seite</th><th>A: Einbl.</th><th>A: Klicks</th><th>B: Einbl.</th><th>B: Klicks</th></tr></thead><tbody>';
                foreach ($z['s'] as $pf => $d) { $h .= '<tr><td>' . esc_html((string) $pf) . '</td><td>' . (int) ($d['A']['n'] ?? 0) . '</td><td>' . (int) ($d['A']['k'] ?? 0) . '</td><td>' . (int) ($d['B']['n'] ?? 0) . '</td><td>' . (int) ($d['B']['k'] ?? 0) . '</td></tr>'; }
                $h .= '</tbody></table></details>';
            }
            if (!empty($z['t']) && count($z['t']) > 1) { $h .= self::ab_verlauf_svg($z['t']); }
        }
        return $h . '</div>';
    }

    /** Test-Karte mit drei Varianten. */
    public static function ab_karte_multi_html(string $id, array $o, array $z, bool $voll): string {
        $ziel = max(1, (int) ($o['ziel'] ?? SAB::AB_ZIEL));
        $vier = !empty($o['btn']);
        $r = $z['r'] ?? SAB::ab_bewerten_n(['A' => [0, 0], 'B' => [0, 0], 'C' => [0, 0]] + ($vier ? ['D' => [0, 0]] : []), $ziel, $id);
        [$kl, $titel, $erkl] = SAB::ab_status_text($r);
        $h = '<div class="sab-ab-karte"><div class="sab-ab-kopf"><strong>Test ' . esc_html($id) . ' (' . ($vier ? 'vier' : 'drei') . ' Varianten)</strong><span class="sab-ab-badge ' . $kl . '">' . esc_html($titel) . '</span></div>';
        $h .= '<p class="sab-ab-klein" style="margin:0 0 8px">' . esc_html($erkl) . '</p>';
        $h .= '<div class="sab-ab-balken" title="Fortschritt zum Ziel"><i class="z" style="width:' . round(($r['fortschritt'] ?? 0) * 100) . '%"></i></div>';
        $h .= '<p class="sab-ab-klein" style="margin:0 0 10px">' . (int) $r['gesamt'] . ' von ' . $ziel . ' Besuchen (' . round(($r['fortschritt'] ?? 0) * 100) . ' %) · Start ' . esc_html(date_i18n('d.m.Y', strtotime((string) ($o['start'] ?? 'now')))) . '</p>';
        $h .= '<div class="sab-ab-paare" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr))">';
        $max = 0.0001; foreach ($r['v'] as $x) { $max = max($max, $x['p'], $x['ci'][1]); }
        foreach ($vier ? ['A', 'B', 'C', 'D'] : ['A', 'B', 'C'] as $b) {
            $l = strtolower($b); $x = $r['v'][$b] ?? ['n' => 0, 'k' => 0, 'p' => 0.0, 'se' => 0.0, 'ci' => [0.0, 0.0]];
            $sieg = $r['status'] === 'klar' && $r['sieger'] === $b;
            $h .= '<div class="sab-ab-paar ' . $l . ($sieg ? ' sieg' : '') . '"><h4>' . (!empty($o['btn']) ? ['A' => 'Grün dezent (A)', 'B' => 'Grün auffällig (B)', 'C' => 'Orange dezent (C)', 'D' => 'Orange auffällig (D)'][$b] : (!empty($o['bw']) ? ['A' => 'Keine Bewegung (A)', 'B' => 'Wackeln und Glanz (B)', 'C' => 'Insekt auf Blume (C)'][$b] : 'Variante ' . $b)) . ($sieg ? ' &#127942;' : '') . '</h4>';
            foreach ((array) ($o[$l] ?? []) as $a) { $h .= self::ab_produkt_html((string) $a); }
            $h .= '<div class="sab-ab-zahl">' . SAB::ab_pct($x['p']) . '</div><div class="sab-ab-klein">Klickrate: ' . (int) $x['k'] . ' Klicks bei ' . (int) $x['n'] . ' Einblendungen</div>'
               . '<div class="sab-ab-bereich" title="95 %-Bereich der wahren Klickrate"><i class="' . $l . '" style="left:' . round(100 * $x['ci'][0] / $max / 1.05, 1) . '%;width:' . max(1, round(100 * ($x['ci'][1] - $x['ci'][0]) / $max / 1.05, 1)) . '%"></i></div>'
               . '<div class="sab-ab-klein">Wahrscheinlich zwischen ' . SAB::ab_pct($x['ci'][0]) . ' und ' . SAB::ab_pct($x['ci'][1]) . ' (±' . SAB::ab_pct($x['se'], 2) . ' Streuung)</div>'
               . (isset($r['bestwahrsch'][$b]) ? '<div class="sab-ab-klein"><strong>' . SAB::ab_pct($r['bestwahrsch'][$b], 0) . '</strong> Wahrscheinlichkeit, die beste zu sein</div>' : '') . '</div>';
        }
        $h .= '</div>';
        if ($r['chi_p'] !== null) {
            $h .= '<p style="margin:12px 0 0"><strong>Verlässlichkeit:</strong> Gesamttest „sind die ' . ($vier ? 'vier' : 'drei') . ' Varianten überhaupt verschieden?“: Zufallswert p = ' . number_format((float) $r['chi_p'], 3, ',', '.') . ($r['chi_p'] < 0.05 ? ' (ja, Unterschiede sind wahrscheinlich echt)' : ' (nein, das kann Zufall sein)') . '.</p>';
            foreach ($r['vgl'] as $b => $q) { $h .= '<p class="sab-ab-klein" style="margin:3px 0 0">Beste (' . esc_html($r['vorn']) . ') gegen ' . esc_html($b) . ': Vorsprung ' . number_format($q['diff'] * 100, 2, ',', '.') . ' Prozentpunkte, p = ' . number_format($q['p'], 3, ',', '.') . ', nach Korrektur für zwei Vergleiche ' . number_format($q['p_korr'], 3, ',', '.') . ($q['p_korr'] < 0.05 ? ' (sicher besser)' : ' (noch nicht sicher)') . '</p>'; }
            if ($r['noch'] !== null && $r['status'] !== 'klar') { $h .= '<p class="sab-ab-klein" style="margin:4px 0 0">Wenn der heutige Abstand bleibt, braucht der Test noch etwa ' . (int) $r['noch'] . ' Besuche je Variante, um die beste von der zweitbesten sicher zu trennen.</p>'; }
            if ($r['kleinster'] !== null) { $h .= '<p class="sab-ab-klein" style="margin:4px 0 0">Mit ' . $ziel . ' Besuchen (etwa ' . (int) ($ziel / ($vier ? 4 : 3)) . ' je Variante) erkennt der Test nur Unterschiede ab etwa ' . number_format($r['kleinster'] * 100, 1, ',', '.') . ' Prozentpunkten.</p>'; }
        }
        if ($voll) {
            if (!empty($z['s'])) {
                $h .= '<details style="margin:10px 0 0"><summary><strong>Seiten, auf denen der Test läuft (' . count($z['s']) . ')</strong></summary><table class="widefat striped" style="margin-top:6px"><thead><tr><th>Seite</th><th>A: Einbl./Klicks</th><th>B: Einbl./Klicks</th><th>C: Einbl./Klicks</th>' . ($vier ? '<th>D: Einbl./Klicks</th>' : '') . '</tr></thead><tbody>';
                foreach ($z['s'] as $pf => $d) { $h .= '<tr><td>' . esc_html((string) $pf) . '</td>'; foreach ($vier ? ['A', 'B', 'C', 'D'] : ['A', 'B', 'C'] as $b) { $h .= '<td>' . (int) ($d[$b]['n'] ?? 0) . ' / ' . (int) ($d[$b]['k'] ?? 0) . '</td>'; } $h .= '</tr>'; }
                $h .= '</tbody></table></details>';
            }
            if (!empty($z['t']) && count($z['t']) > 1) { $h .= self::ab_verlauf_svg($z['t']); }
        }
        return $h . '</div>';
    }

    /** Verlauf: Klickrate A und B über die Tage (aufsummiert). */
    public static function ab_verlauf_svg(array $t): string {
        ksort($t); $nA = $kA = $nB = $kB = $nC = $kC = 0; $pts = [];
        foreach ($t as $d => $x) {
            $nA += (int) ($x['A']['n'] ?? 0); $kA += (int) ($x['A']['k'] ?? 0); $nB += (int) ($x['B']['n'] ?? 0); $kB += (int) ($x['B']['k'] ?? 0); $nC += (int) ($x['C']['n'] ?? 0); $kC += (int) ($x['C']['k'] ?? 0);
            $pts[] = [$nA > 0 ? $kA / $nA : 0, $nB > 0 ? $kB / $nB : 0, $nC > 0 ? $kC / $nC : 0];
        }
        $max = max(0.001, max(array_map('max', $pts))); $n = count($pts); $w = 560; $hh = 110;
        $lin = ['', '', '']; $hatC = $nC > 0;
        foreach ($pts as $i => $p) { $x = 8 + ($w - 16) * ($n > 1 ? $i / ($n - 1) : 0); foreach ([0, 1, 2] as $j) { $lin[$j] .= round($x, 1) . ',' . round($hh - 8 - ($hh - 24) * $p[$j] / $max, 1) . ' '; } }
        return '<details open style="margin:10px 0 0"><summary><strong>Verlauf der Klickrate</strong> <span class="sab-ab-klein">(aufsummiert, höchster Wert ' . SAB::ab_pct($max) . ')</span></summary><svg viewBox="0 0 ' . $w . ' ' . $hh . '" style="width:100%;max-width:700px;height:auto;background:#fff;border:1px solid #e0e0e0;border-radius:6px" role="img" aria-label="Verlauf der Klickrate"><polyline fill="none" stroke="#2271b1" stroke-width="2.5" points="' . $lin[0] . '"/><polyline fill="none" stroke="#e68a00" stroke-width="2.5" points="' . $lin[1] . '"/>' . ($hatC ? '<polyline fill="none" stroke="#2f9e55" stroke-width="2.5" points="' . $lin[2] . '"/>' : '') . '</svg><p class="sab-ab-klein" style="margin:2px 0 0"><span style="color:#2271b1">&#9632;</span> Paar A &nbsp; <span style="color:#e68a00">&#9632;</span> Paar B' . ($hatC ? ' &nbsp; <span style="color:#2f9e55">&#9632;</span> Variante C' : '') . '</p></details>';
    }

    public static function ab_erklaerung_html(): string {
        return '<details class="sab-ab-erkl"><summary><strong>So lese ich die Zahlen</strong></summary>'
            . '<p><strong>Drei Varianten (A/B/C):</strong> Zuerst prüft ein Gesamttest, ob die drei Klickraten überhaupt verschieden sind (Zufallswert unter 0,05). Dann wird die beste Variante gegen jede andere verglichen; weil dabei zwei Vergleiche laufen, wird der Zufallswert verdoppelt, damit der Test nicht zu leicht „Sieger“ ruft. „Klarer Sieger“ gibt es nur, wenn die beste von beiden anderen sicher besser ist. Außerdem steht dort, mit welcher Wahrscheinlichkeit jede Variante die beste ist. Drei Varianten brauchen mehr Besuche als zwei; bei 1000 Besuchen (etwa 333 je Variante) sieht man nur große Unterschiede.</p>'
            . '<p><strong>Klickrate</strong> = Klicks geteilt durch Einblendungen. Eine Einblendung zählt, wenn ein Besucher die Seite mit dem Block öffnet und ihm ein Paar gezeigt wird (ohne Cookie, ohne IP).</p>'
            . '<p><strong>Streuung (±)</strong> ist der Standardfehler: So weit kann die gemessene Rate vom wahren Wert abweichen. Er sinkt mit der Wurzel der Besuche: Mit viermal so vielen Besuchen halbiert sich die Streuung. Die Standardabweichung eines einzelnen Besuchs (Klick ja oder nein) ist √(Rate × (1 − Rate)); bei 4 % Klickrate sind das rund 20 Prozentpunkte, deshalb braucht man viele Besuche.</p>'
            . '<p><strong>Bereich (95 %)</strong>: Der wahre Wert liegt mit 95 % Sicherheit in diesem Bereich. Überlappen sich die Bereiche stark, ist noch nichts entschieden.</p>'
            . '<p><strong>Verlässlichkeit</strong>: Die Prozentzahl sagt, wie wahrscheinlich das vorne liegende Paar wirklich besser ist. Ab 95 % und erreichtem Besuchsziel zeigt der Test „klarer Sieger“, ab 90 % „Tendenz“. Der Zufallswert p ist die Gegenprobe: Ist p unter 0,05, ist ein Zufall unwahrscheinlich.</p>'
            . '<p><strong>Wichtig:</strong> Nicht zwischendurch aufhören, weil gerade ein Paar vorne liegt. Wer oft nachschaut und bei Glück stoppt, bekommt zu oft falsche Sieger. Deshalb wird erst nach dem Besuchsziel ein Sieger erklärt (Start: 1000 Besuche insgesamt, also etwa 500 je Paar). Bei Klickraten um 3 bis 5 % erkennen 1000 Besuche nur große Unterschiede (ungefähr doppelt so viele Klicks); kleinere brauchen mehrere tausend Besuche. Die Zeile „Mit … Besuchen erkennt der Test nur Unterschiede ab …“ zeigt das für jeden Test.</p>'
            . '<p>Ein Besucher kann mehrere Karten anklicken; gezählt werden Klicks. Beide Paare haben gleich viele Karten, daher bleibt der Vergleich fair.</p></details>';
    }

    /** Reiter „A/B-Tests“: laufende Tests, alle gefundenen Viererblöcke zum Einschalten, Ziele. */
    public static function ab_tab_html(): string {
        $opt = SAB::ab_optionen(); $zahlen = SAB::ab_zahlen(); $scan = self::ab_scan(!empty($_POST['sab_ab_neu']));
        $h = self::ab_css() . self::etikett_formular_html() . self::bewegung_formular_html() . '<h2>A/B-Test der Viererblöcke</h2>'
           . '<p>Ein Viererblock (zwei Zweierblöcke nebeneinander) wird geteilt: Jeder Besucher sieht nur eins der beiden Paare, per Zufall (etwa 50:50), ohne Cookie und ohne IP. Gezählt werden Einblendungen und Klicks je Paar. Im HTML stehen beide Paare, der Artikel in der Datenbank bleibt unverändert. Zum Ansehen: <code>?sab_ab=A</code> oder <code>?sab_ab=B</code> an die Adresse hängen (zählt nicht mit).</p>';
        $lauf = []; $andere = [];
        foreach ($opt as $id => $o) { if (!empty($o['an'])) { $lauf[$id] = $o; } else { $andere[$id] = $o; } }
        $h .= '<h3>Laufende Tests (' . count($lauf) . ')</h3>';
        if (!$lauf) { $h .= '<p>Noch kein Test läuft. Unten die Blöcke auswählen und speichern.</p>'; }
        uasort($lauf, fn($a, $b) => strcmp((string) ($b['start'] ?? ''), (string) ($a['start'] ?? '')));
        foreach ($lauf as $id => $o) {
            $h .= self::ab_karte_html((string) $id, $o, $zahlen[$id] ?? [], true);
            $s = $scan[$id]['seiten'] ?? [];
            if ($s) { $h .= '<p class="sab-ab-klein" style="margin:-8px 0 0 4px">Gefunden in: ' . self::bloecke_artikel_links($s, 8) . '</p>'; }
        }
        $h .= self::pool_tab_html();
        $h .= self::ab_erklaerung_html();
        $h .= self::ab_seiten_html();
        $h .= '<h3 style="margin-top:2em">Alle Viererblöcke (' . count($scan) . ')</h3><p class="description">Gefunden in veröffentlichten Artikeln: zwei benachbarte Kartenblöcke mit je zwei Produkten oder ein Kartenblock mit vier. Neu eingefügte Blöcke erscheinen nach „Neu suchen“. Ziel = Besuche insgesamt.</p>'
           . '<form method="post" style="margin:0 0 8px">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="tests"><button class="button" name="sab_ab_neu" value="1">Neu suchen</button></form>'
           . '<form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="tests"><input type="hidden" name="sab_form" value="ab">';
        if (!$scan && !$opt) { $h .= '<p>Keine Viererblöcke gefunden. Sie entstehen im Reiter Umbau, wenn Tabellen zu Karten werden.</p>'; }
        $ids = array_unique(array_merge(array_keys($scan), array_keys($opt)));
        $h .= '<table class="widefat striped" style="max-width:1100px"><thead><tr><th style="width:60px">Test</th><th>Paar A</th><th>Paar B</th><th>Seiten</th><th style="width:90px">Ziel</th></tr></thead><tbody>';
        foreach ($ids as $id) {
            if (!empty(($opt[$id] ?? [])['et'])) { continue; }
            $o = $opt[$id] ?? []; $asins = $scan[$id]['asins'] ?? ['A' => (array) ($o['a'] ?? []), 'B' => (array) ($o['b'] ?? [])];
            $h .= '<tr><td data-l="Test"><label><input type="checkbox" name="sab_ab_an[' . esc_attr($id) . ']" value="1"' . (!empty($o['an']) ? ' checked' : '') . '> <strong>an</strong></label><br><small><code>' . esc_html($id) . '</code></small>' . (!empty($o['e']) ? '<br><small>Einzelprodukt</small>' : '') . (!empty($o['w']) ? '<br><small>Widget</small>' : '') . (!empty($o['z']) ? '<br><small>Zweierblock</small>' : '') . '</td>';
            foreach (['A', 'B'] as $v) { $h .= '<td data-l="Paar ' . $v . '">'; foreach ($asins[$v] as $a) { $h .= self::ab_produkt_html((string) $a); } if ($v === 'B' && !empty($o['c'])) { $h .= '<p class="sab-ab-klein" style="margin:6px 0 2px"><strong>Variante C:</strong></p>'; foreach ((array) $o['c'] as $a) { $h .= self::ab_produkt_html((string) $a); } } $h .= '</td>'; }
            $s = $scan[$id]['seiten'] ?? [];
            $h .= '<td data-l="Seiten">' . ($s ? self::bloecke_artikel_links($s, 6) : '<em>nicht mehr gefunden</em>') . '</td>'
               . '<td data-l="Ziel"><input type="number" min="100" step="100" name="sab_ab_ziel[' . esc_attr($id) . ']" value="' . (int) ($o['ziel'] ?? SAB::AB_ZIEL) . '" style="width:80px"></td></tr>';
        }
        $h .= '</tbody></table><p><button class="button button-primary">Speichern</button> <button class="button" name="sab_ab_null" value="1" onclick="return confirm(\'Zähler der angehakten Tests auf null setzen und neu starten?\')">Zähler der angehakten Tests neu starten</button></p></form>';
        return $h;
    }

    /** Seiten mit Aufrufen, Klicks und Klickrate (eigene Zählung, ohne Cookie/IP); schwache Seiten mit vielen Besuchen zuerst im Blick. */
    public static function ab_seiten_html(): string {
        global $wpdb;
        if (!isset($wpdb)) { return ''; }
        $tage = in_array((int) ($_GET['tage'] ?? 30), [7, 30, 90, 365], true) ? (int) ($_GET['tage'] ?? 30) : 30;
        $ab = gmdate('Y-m-d', time() - ($tage - 1) * DAY_IN_SECONDS);
        $tp = SAB::seiten_tabelle(); $tk = SAB::klicktabelle(); $z = [];
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT pfad, SUM(n) n FROM $tp WHERE tag >= %s GROUP BY pfad", $ab), ARRAY_A) as $r) { $z[(string) $r['pfad']]['v'] = (int) $r['n']; }
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT pfad, COUNT(*) n FROM $tk WHERE ts >= %s GROUP BY pfad", $ab . ' 00:00:00'), ARRAY_A) as $r) { $z[(string) $r['pfad']]['k'] = (int) $r['n']; }
        $fr = (string) get_option('sab_seiten_start', '');
        if ($fr === '') { $fr = gmdate('Y-m-d'); update_option('sab_seiten_start', $fr, false); }
        $lauf = [];
        foreach (self::ab_scan() as $id => $d) { if (!empty(SAB::ab_aktiv()[$id])) { foreach ($d['seiten'] as $pid => $t) { $pf = self::ab_pfad_von((int) $pid); if ($pf !== '') { $lauf[$pf] = ($lauf[$pf] ?? 0) + 1; } } } }
        $v = $k = 0; foreach ($z as $d) { $v += (int) ($d['v'] ?? 0); $k += (int) ($d['k'] ?? 0); }
        $mittel = $v > 0 ? $k / $v : 0;
        $h = '<h3 style="margin-top:2em">Seiten: Aufrufe und Klickrate</h3><p class="description">Das Plugin zählt selbst, wie oft eine Seite mit Produkten aufgerufen wird (nur Summe je Seite und Tag, ohne Cookie und IP) und wie viele Klicks auf Produkte kommen. Die Zählung der Aufrufe läuft seit ' . esc_html(date_i18n('d.m.Y', strtotime($fr))) . '; davor gibt es nur Klicks. Aufrufe von Redakteuren und Robotern zählen nicht.</p><p>Zeitraum: ';
        foreach ([7 => '7 Tage', 30 => '30 Tage', 90 => '90 Tage', 365 => 'Jahr'] as $t => $l) { $h .= ($t === $tage ? '<strong>' . esc_html($l) . '</strong>' : '<a href="' . esc_url(add_query_arg(['page' => 'sab-tests', 'tage' => $t], admin_url('admin.php'))) . '">' . esc_html($l) . '</a>') . ' &nbsp; '; }
        if (!$z) { return $h . '</p><p>Noch keine Daten.</p>'; }
        $h .= '</p><p><strong>' . (int) $v . '</strong> Aufrufe, <strong>' . (int) $k . '</strong> Klicks, Klickrate im Schnitt <strong>' . SAB::ab_pct($mittel) . '</strong>. Rot: mindestens 100 Aufrufe und weniger als die Hälfte der durchschnittlichen Klickrate. Dort lohnt sich ein A/B-Test am meisten (Seite öffnen, als Redakteur die Knöpfe nutzen).</p>';
        $h .= '<table class="widefat striped sab-sort2" style="max-width:1000px"><thead><tr><th>Seite</th><th>Aufrufe</th><th>Klicks</th><th>Klickrate</th><th>Läufe Tests</th><th>Hinweis</th></tr></thead><tbody>';
        uasort($z, fn($a, $b) => ((int) ($b['v'] ?? 0)) <=> ((int) ($a['v'] ?? 0)));
        foreach (array_slice($z, 0, 300, true) as $pf => $d) {
            $vv = (int) ($d['v'] ?? 0); $kk = (int) ($d['k'] ?? 0); $r = $vv > 0 ? $kk / $vv : null;
            $schwach = $vv >= 100 && $r !== null && $r < $mittel * 0.5;
            $h .= '<tr><td data-l="Seite"><a href="' . esc_url(home_url((string) $pf)) . '" target="_blank" rel="noopener">' . esc_html((string) $pf ?: '/') . '</a></td><td data-l="Aufrufe" data-v="' . $vv . '">' . $vv . '</td><td data-l="Klicks" data-v="' . $kk . '">' . $kk . '</td>'
               . '<td data-l="Klickrate" data-v="' . ($r === null ? '' : round($r * 100, 3)) . '"' . ($schwach ? ' style="color:#a00;font-weight:700"' : '') . '>' . ($r === null ? '–' : SAB::ab_pct($r)) . '</td><td data-l="Tests" data-v="' . (int) ($lauf[$pf] ?? 0) . '">' . (int) ($lauf[$pf] ?? 0) . '</td>'
               . '<td data-l="Hinweis">' . ($schwach ? '<span style="color:#a00">schwach bei vielen Besuchen: A/B-Test starten</span>' : ($vv < 100 ? '<span class="sab-ab-klein">noch wenig Aufrufe</span>' : '')) . '</td></tr>';
        }
        return $h . '</tbody></table>' . self::tabellenhilfe();
    }

    /** Statistik-Reiter: Zwischenstand aller Tests mit Zahlen, gut sichtbar über den Klickzahlen. */
    public static function ab_statistik_html(): string {
        $opt = SAB::ab_optionen(); if (!$opt) { return ''; }
        $zahlen = SAB::ab_zahlen(); $zeilen = [];
        foreach ($opt as $id => $o) { if (empty($o['an']) && empty($zahlen[$id])) { continue; } $zeilen[$id] = $o; }
        if (!$zeilen) { return ''; }
        $h = self::ab_css() . '<h2>A/B-Tests: Zwischenstand</h2><p class="description">Viererblöcke als Test. Mehr Einstellungen im Reiter A/B-Tests.</p>';
        foreach ($zeilen as $id => $o) { $h .= self::ab_karte_html((string) $id, $o, $zahlen[$id] ?? [], false); }
        return $h . self::ab_erklaerung_html() . '<hr style="margin:20px 0">';
    }

    /** Speichern im Reiter: Haken, Ziele, Neustart. Merkt die ASINs der Paare, damit die Karte auch bleibt, wenn der Block aus dem Artikel verschwindet. */
    public static function ab_speichern(): string {
        $opt = SAB::ab_optionen(); $scan = self::ab_scan();
        $an = (array) ($_POST['sab_ab_an'] ?? []); $zl = (array) ($_POST['sab_ab_ziel'] ?? []);
        $null = !empty($_POST['sab_ab_null']);
        foreach (array_unique(array_merge(array_keys($scan), array_keys($opt))) as $id) {
            if (!preg_match('/^[a-f0-9]{8}$/', (string) $id) || !empty(($opt[$id] ?? [])['et'])) { continue; }   // der Etikett-Test hat sein eigenes Formular
            $o = $opt[$id] ?? [];
            $neu = isset($an[$id]);
            $o['ziel'] = max(100, (int) ($zl[$id] ?? ($o['ziel'] ?? SAB::AB_ZIEL)));
            if ($neu && (empty($o['an']) || empty($o['start']))) { $o['start'] = gmdate('Y-m-d'); }
            elseif ($neu && $null) { $o['start'] = gmdate('Y-m-d'); }
            if (isset($scan[$id]['asins'])) { $o['a'] = $scan[$id]['asins']['A']; $o['b'] = $scan[$id]['asins']['B']; }
            $o['an'] = $neu ? 1 : 0;
            if (!$neu && empty($o['start'])) { continue; }   // nie gestartet: nicht speichern
            $opt[$id] = $o;
        }
        update_option('sab_ab', $opt, false);
        return $null ? 'Gespeichert, Zähler der angehakten Tests neu gestartet (gezählt wird ab heute).' : 'Gespeichert.';
    }

    public static function tabelle(): void {
        global $wpdb;
        if (!isset($wpdb) || get_option('sab_db_version') === '8') { return; }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $t = SAB::klicktabelle();
        dbDelta("CREATE TABLE $t (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            ts DATETIME NOT NULL,
            kid CHAR(8) NOT NULL,
            asin CHAR(10) NOT NULL,
            slot VARCHAR(40) NOT NULL DEFAULT '',
            typ VARCHAR(5) NOT NULL DEFAULT '',
            var CHAR(1) NOT NULL DEFAULT '',
            pfad VARCHAR(190) NOT NULL DEFAULT '',
            anker VARCHAR(80) NOT NULL DEFAULT '',
            ziel VARCHAR(10) NOT NULL DEFAULT '',
            herkunft CHAR(2) NOT NULL DEFAULT '',
            ziel_land VARCHAR(6) NOT NULL DEFAULT '',
            ziel_asin CHAR(10) NOT NULL DEFAULT '',
            zurueck_s INT UNSIGNED NULL,
            PRIMARY KEY (id),
            KEY asin (asin),
            KEY kid (kid)
        ) {$wpdb->get_charset_collate()};");
        $ta = SAB::ab_tabelle();
        dbDelta("CREATE TABLE $ta (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            block CHAR(8) NOT NULL,
            var CHAR(1) NOT NULL,
            tag DATE NOT NULL,
            pfad VARCHAR(190) NOT NULL DEFAULT '',
            n INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY zaehler (block, var, tag, pfad)
        ) {$wpdb->get_charset_collate()};");
        $tp = SAB::seiten_tabelle();
        dbDelta("CREATE TABLE $tp (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tag DATE NOT NULL,
            pfad VARCHAR(190) NOT NULL DEFAULT '',
            n INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY zaehler (tag, pfad)
        ) {$wpdb->get_charset_collate()};");
        $th = SAB::heattabelle();
        dbDelta("CREATE TABLE $th (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tag DATE NOT NULL,
            pfad VARCHAR(190) NOT NULL DEFAULT '',
            dev CHAR(1) NOT NULL DEFAULT 'd',
            typ CHAR(1) NOT NULL,
            px TINYINT UNSIGNED NOT NULL DEFAULT 0,
            py TINYINT UNSIGNED NOT NULL DEFAULT 0,
            n INT UNSIGNED NOT NULL DEFAULT 0,
            s INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY zaehler (tag, pfad, dev, typ, px, py)
        ) {$wpdb->get_charset_collate()};");
        update_option('sab_db_version', '8', false);
    }

    /** Kennzahlen je ASIN: Klicks gesamt, Bild/Text, Rückkehr, mittlere Zeit bis zur Rückkehr. */
    public static function klickzahlen(): array {
        global $wpdb;
        if (!isset($wpdb)) { return []; }
        $t = SAB::klicktabelle();
        $out = [];
        foreach ((array) $wpdb->get_results("SELECT asin, COUNT(*) n, SUM(typ='bild') b, SUM(typ<>'bild') x, SUM(zurueck_s IS NOT NULL) z, AVG(zurueck_s) m FROM $t GROUP BY asin", ARRAY_A) as $r) {
            $out[(string) ($r['asin'] ?? '')] = $r;
        }
        return $out;
    }

    /** Klicks je Test-Variante */
    public static function testzahlen(): array {
        global $wpdb;
        if (!isset($wpdb)) { return []; }
        $t = SAB::klicktabelle();
        return (array) $wpdb->get_results("SELECT slot, var, COUNT(*) n, SUM(zurueck_s IS NOT NULL) z FROM $t WHERE var<>'' GROUP BY slot, var ORDER BY slot, var", ARRAY_A);
    }

    /** Ganz oben im Reiter Score: wie die Priorität (Reihenfolge in Übersicht und Austausch) entsteht, mit echtem Beispiel, Live-Rechner und einstellbarer Dringlichkeit. */
    public static function prio_erklaerung_html(array $w): string {
        $land = SAB::land(''); $d = SAB::uebersicht_daten($land, false); $q = self::dringlichkeit_werte();
        $bsp = null;
        foreach ((array) ($d['items'] ?? []) as $asin => $x) {
            $x['trotz'] = false; [$sc, , $det] = SAB::score($x); $dr = self::tausch_dringlichkeit($x, $sc, SAB::braucht_bild((string) $asin));
            if ($dr > 0 && $dr < 100 && (!$bsp || $dr > $bsp['dr'])) { $bsp = ['asin' => (string) $asin, 'x' => $x, 'sc' => $sc, 'det' => $det, 'dr' => $dr]; }
        }
        $h = '<div style="background:#fff;border:2px solid #2271b1;border-radius:8px;padding:14px 18px;margin:10px 0 20px;max-width:1000px"><h2 style="margin-top:0">So entsteht die Priorität (Reihenfolge in Übersicht und Austausch)</h2>'
           . '<p style="font-size:15px"><strong>Priorität = Dringlichkeit × Zahl der Seiten, auf denen das Produkt steht.</strong> Wer oben steht, wird zuerst getauscht.</p>'
           . '<ol><li><strong>Dringlichkeit (0 bis 100):</strong> Nicht lieferbar, ohne Preis oder Status unklar = 100. Sonst gilt der Score: Liegt er unter <strong>' . (int) $q['schwelle'] . '</strong>, wächst die Dringlichkeit um <strong>' . str_replace('.', ',', (string) $q['faktor']) . '</strong> Punkte je fehlendem Score-Punkt. Dazu kommen Untergrenzen: Lieferzeit über <strong>' . str_replace('.', ',', (string) $q['tage']) . '</strong> Tage = mindestens <strong>' . (int) $q['tage_dr'] . '</strong>, Sterne unter <strong>' . str_replace('.', ',', (string) $q['sterne']) . '</strong> = mindestens <strong>' . (int) $q['sterne_dr'] . '</strong>.</li>'
           . '<li><strong>Score (0 bis 100):</strong> gewichtete Summe aus Rang, Buy Box, Angebot, Preis, Streichpreis, Aktion, Bewertung, Konstanz, Prime, Lieferzeit und Provision. <a href="#sab-gewichte">Die Gewichte stellst du weiter unten ein.</a></li>'
           . '<li><strong>Seiten:</strong> Wie oft das Produkt in veröffentlichten Artikeln vorkommt. Ein Produkt auf 20 Seiten ist 20-mal wichtiger als eines auf einer Seite.</li></ol>';
        if ($bsp) {
            $ns = count(SAB::fundstellen([$bsp['asin']])[$bsp['asin']] ?? []); $nm = (SAB::produkte()[$bsp['asin']] ?? '') ?: SAB::kurzname_aus_titel((string) ($bsp['x']['titel'] ?? ''));
            $faktoren = array_map(fn($z) => ['n' => $z[0], 'f' => (float) $z[2]], $bsp['det']);
            $bonus = (int) ($bsp['x']['bonus'] ?? 0);
            $h .= '<h3>Beispiel mit einem echten Produkt: ' . esc_html($nm ?: $bsp['asin']) . ' <small>(' . esc_html($bsp['asin']) . ')</small></h3>'
               . '<p>Score <strong id="sab-bsp-score">' . (int) $bsp['sc'] . '</strong> → Dringlichkeit <strong id="sab-bsp-dr">' . (int) $bsp['dr'] . '</strong> (' . (int) $q['schwelle'] . ' − Score) × ' . str_replace('.', ',', (string) $q['faktor']) . ' · steht auf <strong>' . $ns . '</strong> Seite(n) → <strong>Priorität <span id="sab-bsp-prio">' . ($bsp['dr'] * $ns) . '</span></strong>.</p>'
               . '<p><strong>Live-Rechner:</strong> Ändere hier ein Gewicht, und du siehst sofort, wie sich der Score dieses Produkts und seine Priorität ändern. Gespeichert wird erst weiter unten mit „Gewichte speichern“.</p><div style="display:flex;flex-wrap:wrap;gap:8px 16px">';
            foreach (SAB::SCORE_NAMEN as $k => $name) {
                $h .= '<label style="width:210px;font-size:12px">' . esc_html($name) . ' <input type="number" min="0" class="sab-lw" data-k="' . esc_attr($k) . '" value="' . (int) ($w[$k] ?? 0) . '" style="width:70px"></label>';
            }
            $keys = array_keys(SAB::SCORE_STANDARD);
            $fj = [];
            foreach ($bsp['det'] as $i => $z) { $fj[$keys[$i] ?? $i] = (float) $z[2]; }
            $h .= '</div><script>(function(){var F=' . wp_json_encode($fj) . ',B=' . $bonus . ',NS=' . max(1, $ns) . ',SCH=' . (float) $q['schwelle'] . ',FAK=' . (float) $q['faktor'] . ';var els=document.querySelectorAll(".sab-lw");function rechne(){var sum=0,roh=0;els.forEach(function(e){var k=e.getAttribute("data-k"),g=Math.max(0,+e.value||0);if(F.hasOwnProperty(k)){sum+=g;roh+=g*F[k]}else{sum+=g}});'
               . 'var r=sum>0?100*roh/sum:0,sc=Math.round(50+(r-45)*2.2)+B;sc=Math.max(-10,Math.min(110,sc));var dr=sc<SCH?Math.round((SCH-sc)*FAK):0;dr=Math.min(100,dr);document.getElementById("sab-bsp-score").textContent=sc;document.getElementById("sab-bsp-dr").textContent=dr;document.getElementById("sab-bsp-prio").textContent=dr*NS}'
               . 'els.forEach(function(e){e.addEventListener("input",rechne)});})();</script><p class="description">Der Rechner nutzt die Faktoren dieses Produkts von heute (ohne Konstanz, falls sie fehlt) und gilt ungefähr genauso wie die echte Rechnung. Er zeigt nur die Wirkung.</p>';
        } else { $h .= '<p><em>Zurzeit gibt es kein Produkt mit mittlerer Dringlichkeit für ein Beispiel.</em></p>'; }
        $h .= '<h3>Dringlichkeit einstellen</h3><form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="score"><input type="hidden" name="sab_form" value="dringlichkeit"><div style="display:flex;flex-wrap:wrap;gap:8px 18px">';
        $lab = ['schwelle' => 'Score-Schwelle', 'faktor' => 'Punkte je fehlendem Score-Punkt', 'tage' => 'Lieferzeit ab (Tage)', 'tage_dr' => 'dann Dringlichkeit mindestens', 'sterne' => 'Sterne unter', 'sterne_dr' => 'dann Dringlichkeit mindestens'];
        foreach ($lab as $k => $t) { $h .= '<label style="font-size:12px">' . esc_html($t) . '<br><input type="text" name="sab_dr[' . esc_attr($k) . ']" value="' . esc_attr(str_replace('.', ',', (string) $q[$k])) . '" size="6"></label>'; }
        $h .= '</div><p><button class="button button-primary">Dringlichkeit speichern</button> <button class="button" name="sab_dr_std" value="1">Standard</button></p></form></div>';
        return $h;
    }

    public static function score_html(): string {
        $land = SAB::land(''); $w = SAB::score_gewichte(); $summe = array_sum($w);
        $h = self::prio_erklaerung_html($w) . '<h2 id="sab-gewichte">Score: so wird gerechnet</h2><p>Der Score (0 bis 100) vergleicht ähnliche Produkte. Er sagt nicht, wie gut ein Produkt ist, sondern wie gut es sich nach den Amazon-Daten verkauft und wie verlässlich es lieferbar ist. Jeder Posten bekommt einen Faktor von 0 (schlecht) bis 1 (sehr gut) und wird mit seinem Gewicht multipliziert. Die Summe wird auf 100 umgerechnet, damit die Gewichte keine feste Summe brauchen.</p>'
           . '<form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="score"><input type="hidden" name="sab_form" value="score">'
           . '<table class="widefat striped" style="max-width:860px"><thead><tr><th>Posten</th><th style="width:110px">Gewicht</th><th>Wie der Faktor entsteht</th></tr></thead><tbody>';
        $erkl = [
            'rang'    => '1 bei Platz 100 oder besser, 0 ab Platz 500.000, dazwischen gleichmäßig auf der Zehnerlogarithmus-Skala (Platz 10.000 ist deutlich besser als 100.000). Mit bekannter Kategoriegröße zählt der Anteil (Platz geteilt durch Zahl der Produkte), sonst der Platz selbst; in Nicht-Garten-Kategorien ohne bekannte Größe zu 70 %. Ohne Rang ist der Score auf 60 begrenzt.',
            'buybox'  => '1, wenn Amazon einen Kaufen-Button (Buy Box) für dieses Produkt vergibt, sonst 0.',
            'angebot' => '1 lieferbar (oder von dir als lieferbar bestätigt), 0,7 wenige Stück, 0,5 eingeschränkt, 0 kein Angebot.',
            'preis'   => 'Preis geteilt durch den mittleren Preis der Produktgruppe (sonst der Kategorie, mindestens drei Produkte): 1 bei 70 % oder weniger, 0 bei 150 % oder mehr. Ohne Vergleich 0,5.',
            'streich' => '1, wenn Amazon einen durchgestrichenen Preis (Ersparnis) zeigt.',
            'deal'    => '1 bei einer Aktion, einem Coupon oder einem Deal.',
            'bewertung' => 'Sterne und Anzahl von Hand eingetragen (unten). Wenige Bewertungen zählen vorsichtig: 4,0 Sterne ist der Mittelwert. 3 Sterne ergibt 0, 5 Sterne 1. Ohne Angabe 0,5.',
            'konstanz' => 'Das Plugin hält jeden Tag den Score (ohne diesen Posten) fest. Zählt der Anteil der Tage mit Score ab 60 in den letzten 30 Tagen: 100 % ergibt 1, 0 % ergibt 0. Ein Produkt, das nur an einem guten Tag glänzt, kommt so nicht nach oben. Erst ab 5 aufgezeichneten Tagen, vorher 0,5.',
            'prime'   => 'Prime von Hand eingetragen (die Amazon-Schnittstelle liefert es nicht): ja 1, nein 0, unbekannt 0,5.',
            'liefer'  => 'Durchschnittliche Lieferzeit in Tagen zu den eingetragenen Hauptstädten: 1 Tag oder weniger ergibt 1, 7 Tage oder mehr 0. Ohne Angabe 0,5.',
        ];
        foreach (SAB::SCORE_NAMEN as $k => $name) {
            $h .= '<tr><td><strong>' . esc_html($name) . '</strong></td><td><input type="number" min="0" max="1000000" name="sab_w[' . esc_attr($k) . ']" value="' . (int) ($w[$k] ?? 0) . '" style="width:100px"> <small>(' . round(100 * ($w[$k] ?? 0) / max(1, $summe)) . ' %)</small></td><td><small>' . esc_html($erkl[$k] ?? '') . '</small></td></tr>';
        }
        $h .= '</tbody></table><p><button class="button button-primary">Gewichte speichern</button> <button class="button" name="sab_score_std" value="1">Auf Standard zurücksetzen</button> <span class="description">Standard: Rang 27, Buy Box 18, Angebot 13, Preis 9, Streichpreis 9, Deal 4, Bewertung 10, Konstanz 10.</span></p></form>';
        $h .= '<h3 style="margin-top:2em">Größe der Kategorien</h3><p class="description">Ein Rang zählt im Verhältnis zur Zahl der Produkte der Kategorie (Platz 69 von 800 ist weniger als Platz 69 von 500.000). Amazon liefert die Größe nicht, sie lässt sich aber auf der Kategorie-Seite („x Ergebnisse“) ablesen. Eine Zeile pro Kategorie: <code>Kategoriename | Anzahl Produkte</code>, z. B. <code>Jardín | 1500000</code>. Ohne Angabe schätzt das Plugin die Größe: Jardín fest 1,5 Mio., andere Kategorien aus dem doppelten größten Rang deiner Produkte (mindestens 2000). Eingetragene Zahlen haben Vorrang.</p>'
           . '<form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="score"><input type="hidden" name="sab_form" value="katgroesse">'
           . '<textarea name="sab_kat_groesse" rows="5" class="large-text code">' . esc_textarea((string) get_option('sab_kat_groesse', '')) . '</textarea><p><button class="button button-primary">Kategoriegrößen speichern</button></p></form>';
        $h .= '<h3 style="margin-top:2em">Provision je Kategorie</h3><p class="description">Amazon zahlt je Kategorie einen anderen Satz (Partnerkonto, „Gebührentabelle“). Eine Zeile pro Kategorie: <code>Kategoriename | Prozent</code>, z. B. <code>Jardín | 7</code>. Eine Zeile <code>* | 3</code> gilt für alle anderen. Die Übersicht zeigt dann den Satz und die geschätzte Provision pro Verkauf. Im Score zählt sie erst, wenn du oben das Gewicht „Provision“ über 0 setzt (10 % und mehr = volle Punktzahl).</p>'
           . '<form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="score"><input type="hidden" name="sab_form" value="provision">'
           . '<textarea name="sab_provision" rows="5" class="large-text code">' . esc_textarea((string) get_option('sab_provision', '')) . '</textarea><p><button class="button button-primary">Provisionen speichern</button></p></form>';
        $d0 = SAB::uebersicht_daten($land, false); $fehlt = self::handdaten_fehlen($d0); $nm0 = SAB::produkte();
        if ($fehlt) {
            $h .= '<h3 style="margin-top:2em">Handdaten fehlen (' . count($fehlt) . ')</h3><p class="description">Für diese Produkte fehlen Sterne, Prime oder Lieferzeit oder sie sind älter als 30 Tage. Der montägliche Rundgang sammelt sie für ' . (SAB::land('') === 'de' ? 'Berlin (10115) und München (80331)' : 'Madrid und Barcelona') . '.</p><ul style="columns:2;max-width:860px">';
            foreach ($fehlt as $a => $t) { $h .= '<li><code>' . esc_html($a) . '</code> ' . esc_html(($nm0[$a] ?? '') ?: mb_substr((string) ($d0['items'][$a]['titel'] ?? ''), 0, 40)) . ' <small>(' . esc_html($t) . ')</small></li>'; }
            $h .= '</ul>';
            $zl = ''; $host_ = preg_replace('#^www\.#', '', strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST)));
            foreach ($fehlt as $a => $t) { $zl .= $a . ' | ' . $host_ . ' | ' . trim(str_replace('|', ' ', ($nm0[$a] ?? '') ?: mb_substr((string) ($d0['items'][$a]['titel'] ?? ''), 0, 70))) . ' | ' . SAB::land('') . "\n"; }
            $h .= '<p class="description"><strong>Liste für die Helfersitzung</strong> (ASIN | Seite | Titel | Land), zum Kopieren:</p><textarea readonly rows="' . min(10, count($fehlt) + 1) . '" class="large-text code">' . esc_textarea($zl) . '</textarea>';
        }
        $h .= '<h3 style="margin-top:2em">Von Hand gepflegte Daten</h3><p class="description">Die Amazon-Schnittstelle liefert keine Sterne, kein Prime und keine Lieferzeit. Trag sie hier ein, eine Zeile pro Produkt: <code>ASIN | Sterne | Anzahl Bewertungen | Prime (ja/nein) | Lieferzeit in Tagen je Hauptstadt | Datum | Provision in % | Lieferkosten (Betrag, „gratis“ oder leer)</code>, zum Beispiel <code>B001AUKTYG | 4,1 | 588 | ja | ' . (SAB::land('') === 'de' ? 'Berlin 2, München 3, Hamburg 2' : 'Madrid 2, Barcelona 3, Sevilla 2') . ' | 2026-10-24 | 3</code>. Die Provision steht in der SiteStripe auf der Amazon-Seite (Tarif); sie gilt für dieses Produkt und geht der Kategorietabelle vor. Leere Felder sind erlaubt. Hohe Lieferkosten ziehen den Score nach unten, gratis oder Prime nicht. Die Angaben erscheinen als Chips in der Übersicht und fließen in den Score ein (Gewicht oben).</p>'
           . '<form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="score"><input type="hidden" name="sab_form" value="manuell">'
           . '<textarea name="sab_manuell" rows="10" class="large-text code">' . esc_textarea((string) get_option('sab_manuell', '')) . '</textarea><p><button class="button button-primary">Handdaten speichern</button></p></form>';
        $h .= '<h3 style="margin-top:2em">Ersatz-Datenbank</h3><p class="description">Geprüfte Ersatzprodukte, aus denen der Austausch zuerst schöpft. Eine Zeile pro Ersatzprodukt: <code>Produktart | Land | ASIN | Status (neu/geprüft) | Stand | Quelle</code>, z. B. <code>Schneckenzaun | co.uk | B0EXAMPLE1 | geprüft | 2026-10-27 | PC-Sitzung</code>. „Produktart“ ist der Name einer Produktgruppe (Reiter Gruppen) oder eine ASIN (Ersatz nur für dieses Produkt). Sterne, Provision, Lieferzeit und Lieferkosten der Ersatzprodukte stehen oben bei den Handdaten. Geprüfte Einträge werden im Austausch bevorzugt; es zählt nur das Land dieser Webseite (' . esc_html(SAB::land('')) . ').</p>'
           . '<form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="score"><input type="hidden" name="sab_form" value="ersatz">'
           . '<textarea name="sab_ersatz" rows="8" class="large-text code">' . esc_textarea((string) get_option('sab_ersatz', '')) . '</textarea><p><button class="button button-primary">Ersatz-Datenbank speichern</button></p></form>' . self::ersatz_html();
        $d = SAB::uebersicht_daten($land, false);
        $h .= self::stand_hinweis($d);
        if (!empty($d['items'])) {
            $liste = [];
            foreach ($d['items'] as $a => $x) { $x['trotz'] = isset(((array) get_option('sab_trotz', []))[$a]); $liste[$a] = [SAB::score($x), $x]; }
            uasort($liste, fn($p, $q) => $q[0][0] <=> $p[0][0]);
            $auswahl = [];
            if ($liste) { $k = array_keys($liste); $auswahl[] = $k[0]; $auswahl[] = $k[intdiv(count($k), 2)]; $auswahl[] = $k[count($k) - 1]; }
            $namen = SAB::produkte();
            $h .= '<h3 style="margin-top:2em">Rechenbeispiele mit echten Produkten</h3><p class="description">Ein sehr gutes, ein mittleres und ein schwaches Produkt aus deiner Liste, mit den aktuellen Gewichten.</p>';
            foreach (array_unique($auswahl) as $a) {
                [$sc, $sch, $det] = $liste[$a][0];
                $h .= '<h4>' . esc_html(($namen[$a] ?? '') ?: mb_substr((string) ($liste[$a][1]['titel'] ?? ''), 0, 60)) . ' <code>' . esc_html($a) . '</code> &rarr; Score <strong>' . $sc . '</strong></h4>'
                    . '<table class="widefat striped" style="max-width:860px"><thead><tr><th>Posten</th><th>Daten</th><th>Faktor</th><th>Gewicht</th><th>Punkte</th></tr></thead><tbody>';
                foreach ($det as [$n, $g, $fa, $pt, $info]) { $h .= '<tr><td>' . esc_html($n) . '</td><td>' . esc_html($info) . '</td><td>' . number_format($fa, 2, ',', '') . '</td><td>' . (int) $g . '</td><td>' . number_format($pt, 1, ',', '') . '</td></tr>'; }
                $h .= '</tbody></table>' . ($sch !== '' ? '<p class="description">' . esc_html($sch) . '</p>' : '');
            }
        }
        return $h;
    }

    /** Hinweiszeile zum Alter der Daten (Übersicht, Problemprodukte, Umbau). */
    public static function stand_hinweis(array $d): string {
        if (empty($d['ts'])) { return ''; }
        $min = max(0, (int) round((time() - (int) $d['ts']) / 60));
        return '<p class="description">Stand: vor ' . ($min < 60 ? $min . ' Min.' : round($min / 60, 1) . ' Std.') . (!empty($d['im_hintergrund']) ? ' &ndash; neue Daten werden gerade im Hintergrund geholt, bitte die Seite in ein bis zwei Minuten neu öffnen.' : '') . '</p>';
    }

    /** Aufrufe (laut Seitenzähler) der Artikel, in denen ein Produkt steht, ab einem Datum: ASIN => Aufrufe. Eine Stunde zwischengespeichert. */
    public static function aufrufe_je_asin(string $von): array {
        global $wpdb;
        $key = 'sab_aufr_' . md5($von . gmdate('YmdH'));
        $c = get_transient($key);
        if (is_array($c)) { return $c; }
        $out = [];
        if (!isset($wpdb)) { return $out; }
        $ts = SAB::seiten_tabelle(); $views = [];
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT pfad, SUM(n) v FROM $ts WHERE tag >= %s GROUP BY pfad", $von), ARRAY_A) as $r) { $views[(string) ($r['pfad'] ?? '')] = (int) ($r['v'] ?? 0); }
        $rows = (array) $wpdb->get_results("SELECT ID, post_content FROM " . ($wpdb->posts ?? $wpdb->prefix . 'posts') . " WHERE post_status='publish' AND post_type IN ('post','page') AND (post_content LIKE '%[amz\\_%' OR post_content LIKE '%[aawp%' OR post_content LIKE '%[amazon %' OR post_content LIKE '%amazon.%')", ARRAY_A);
        foreach ($rows as $r) {
            if (!isset($r['ID'], $r['post_content'])) { continue; }
            $pf = (string) parse_url((string) get_permalink((int) $r['ID']), PHP_URL_PATH); $v = $views[$pf] ?? 0;
            if ($v < 1) { continue; }
            $cn = (string) $r['post_content']; $as = [];
            if (preg_match_all('#\[amz_[a-z]+\b[^\]]*?\basin=["\']([A-Za-z0-9]{10})["\']#', $cn, $m)) { $as = array_merge($as, $m[1]); }
            if (preg_match_all('#(?:dp|gp/product)/([A-Za-z0-9]{10})#', $cn, $m)) { $as = array_merge($as, $m[1]); }
            if (preg_match_all('#\[(?:aawp|amazon)\b[^\]]*\b(?:box|link|fields)=["\']([A-Za-z0-9]{10})#i', $cn, $m)) { $as = array_merge($as, $m[1]); }
            foreach (array_unique(array_map('strtoupper', $as)) as $a) { $out[$a] = ($out[$a] ?? 0) + $v; }
        }
        set_transient($key, $out, HOUR_IN_SECONDS);
        return $out;
    }

    /** „bei 120 Aufrufen = 2,5 %“ für die Produktzeile der Statistik. */
    public static function klickrate_text(int $klicks, int $aufrufe): string {
        if ($aufrufe < 1) { return '<small title="Für die Seiten, auf denen das Produkt steht, gibt es in diesem Zeitraum keine Aufrufe im Seitenzähler.">Aufrufe unbekannt</small>'; }
        $pz = str_replace('.', ',', (string) round(100 * $klicks / $aufrufe, 1)) . ' %';
        return '<small title="Aufrufe der Artikel, in denen das Produkt steht, im gewählten Zeitraum. Klickrate = Klicks geteilt durch Aufrufe.">bei ' . $aufrufe . ' Aufrufen = ' . esc_html($pz) . '</small>';
    }

    public static function rueck_text(int $n, int $z): string {
        if ($n < 10) { return '<span style="color:#787c82">zu wenig Daten (' . $z . ' von ' . $n . ')</span>'; }
        return round(100 * $z / $n) . ' % <span style="color:#787c82">(' . $z . ' von ' . $n . ')</span>';
    }

    /** Reiter „Statistik“: Klicks pro Tag (Balken antippbar), meistgeklickte Produkte mit Bild, Score und aufklappbaren Seiten. Nur Verwaltung. */
    public static function statistik_html(): string {
        global $wpdb;
        if (!isset($wpdb)) { return '<p>Keine Datenbank.</p>'; }
        $ks_meldung = '';
        if (!empty($_POST['sab_karte_neu']) && check_admin_referer('sab_karte_neu')) {
            $ks_n = SAB::karte_seit_ermitteln($_POST['sab_karte_neu'] === 'heute');
            $ks_meldung = '<div class="notice notice-success inline"><p>' . ($_POST['sab_karte_neu'] === 'heute' ? 'Alle Karten zählen ab heute neu (' . (int) $ks_n . ' Produktstellen).' : 'Startdaten ermittelt (' . (int) $ks_n . ' Produktstellen ohne Datum ergänzt).') . '</p></div>';
        }
        $tage = in_array((int) ($_GET['tage'] ?? 30), [7, 30, 90], true) ? (int) ($_GET['tage'] ?? 30) : 30;
        $t = SAB::klicktabelle();
        $ab = gmdate('Y-m-d 00:00:00', time() - ($tage - 1) * DAY_IN_SECONDS);
        $pro = [];
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT DATE(ts) d, COUNT(*) n FROM $t WHERE ts >= %s GROUP BY DATE(ts)", $ab), ARRAY_A) as $r) { $pro[$r['d']] = (int) $r['n']; }
        $werte = []; $max = 1; $summe = 0;
        for ($i = $tage - 1; $i >= 0; $i--) {
            $d = gmdate('Y-m-d', time() - $i * DAY_IN_SECONDS);
            $werte[$d] = $pro[$d] ?? 0; $max = max($max, $werte[$d]); $summe += $werte[$d];
        }
        $br = 900; $hoch = 160; $bw = $br / $tage;
        $svg = '<svg id="sab-bal" viewBox="0 0 ' . $br . ' ' . ($hoch + 22) . '" style="width:100%;height:auto;background:#fff;border:1px solid #dcdcde;border-radius:6px;cursor:pointer" role="img" aria-label="Klicks pro Tag">';
        $svg .= '<text x="4" y="12" font-size="11" fill="#555">höchster Tag: ' . $max . ' Klicks</text>';
        $k = 0;
        foreach ($werte as $d => $n) {
            $h = (int) round(($hoch - 22) * $n / $max); $x = $k * $bw;
            $txt = wp_date('d.m.Y', strtotime($d . ' 12:00:00 UTC')) . ': ' . $n . ($n === 1 ? ' Klick' : ' Klicks');
            $svg .= '<g class="sab-b" data-t="' . esc_attr($txt) . '"><rect x="' . round($x, 1) . '" y="18" width="' . round($bw, 1) . '" height="' . ($hoch - 18) . '" fill="transparent"/>'
                . '<rect x="' . round($x + 1, 1) . '" y="' . ($hoch - $h) . '" width="' . round(max($bw - 2, 1), 1) . '" height="' . max($h, $n ? 1 : 0) . '" rx="2" fill="#2271b1"><title>' . esc_html($txt) . '</title></rect>';
            if ($tage <= 14 && $n) { $svg .= '<text x="' . round($x + $bw / 2, 1) . '" y="' . ($hoch - $h - 3) . '" font-size="12" text-anchor="middle" fill="#1d2327">' . $n . '</text>'; }
            $svg .= '</g>';
            if ($k % max(1, (int) ceil($tage / 10)) === 0) { $svg .= '<text x="' . round($x, 1) . '" y="' . ($hoch + 14) . '" font-size="10" fill="#555">' . esc_html(wp_date('d.m.', strtotime($d . ' 12:00:00 UTC'))) . '</text>'; }
            $k++;
        }
        $svg .= '</svg><p id="sab-bal-info" style="margin:6px 0 0;font-weight:600;min-height:1.5em">Balken antippen: Klicks dieses Tages</p>'
            . '<script>(function(){var s=document.getElementById("sab-bal"),i=document.getElementById("sab-bal-info");if(!s)return;s.addEventListener("click",function(e){var g=e.target.closest&&e.target.closest(".sab-b");if(g)i.textContent=g.getAttribute("data-t")})})();</script>';

        $ziel_h = '';
        $zr = (array) $wpdb->get_results($wpdb->prepare("SELECT ziel, COUNT(*) n FROM $t WHERE ts >= %s AND ziel <> '' GROUP BY ziel ORDER BY n DESC", $ab), ARRAY_A);
        if ($zr) {
            $zn = ['com' => 'USA', 'ca' => 'Kanada', 'com.au' => 'Australien/Neuseeland']; $zs = 0; $zz = '';
            foreach ($zr as $r) { [$lz, $art] = explode(':', (string) ($r['ziel'] ?? '')) + ['', '']; $zs += (int) $r['n']; $zz .= '<tr><td>' . esc_html($zn[$lz] ?? $lz) . '</td><td>' . ($art === 'a' ? 'direkt zur ASIN im Land' : 'zur Suche im Land') . '</td><td>' . (int) $r['n'] . '</td></tr>'; }
            $ziel_h = '<h3 style="margin-top:1.5em">Umgeleitete Klicks (Besucher aus anderen Ländern)</h3><p class="description">' . $zs . ' von ' . $summe . ' Klicks (' . ($summe ? round(100 * $zs / $summe) : 0) . ' %) gingen über die Länder-Umschaltung zum Amazon des Besucherlandes.</p><table class="widefat striped" style="max-width:560px"><thead><tr><th>Ziel</th><th>wohin</th><th>Klicks</th></tr></thead><tbody>' . $zz . '</tbody></table>';
        } elseif (get_option('sab_geo') === '1') { $ziel_h = '<h3 style="margin-top:1.5em">Umgeleitete Klicks</h3><p class="description">Die Länder-Umschaltung ist an, in diesem Zeitraum gab es aber noch keine umgeleiteten Klicks.</p>'; }
        // Daten je Produkt und je Seite
        $zeilen = (array) $wpdb->get_results($wpdb->prepare("SELECT asin, COUNT(*) n, SUM(typ='bild') b, SUM(typ<>'bild') x, SUM(zurueck_s IS NOT NULL) z, AVG(zurueck_s) m FROM $t WHERE ts >= %s GROUP BY asin ORDER BY n DESC", $ab), ARRAY_A);
        $seiten = [];
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT asin, pfad, anker, COUNT(*) n FROM $t WHERE ts >= %s GROUP BY asin, pfad, anker ORDER BY n DESC", $ab), ARRAY_A) as $r) { $seiten[$r['asin']][] = $r; }
        $land = SAB::land('');
        $cache = get_transient("sab_uebersicht_{$land}");   // nur lesen, nie neu holen
        if (!is_array($cache)) { $cache = get_option("sab_uebersicht_stand_{$land}"); }
        $items = is_array($cache) ? (array) ($cache['items'] ?? []) : [];
        $namen = SAB::produkte(); $trotz = (array) get_option('sab_trotz', []);
        $gz = 0; foreach ($zeilen as $r) { $gz += (int) $r['z']; }
        $us = (array) get_option('sab_update_status', []);
        $lz = [];   // je Hauptprodukt: Besucherland, Zielland, ausgelieferte ASIN
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT asin, herkunft, ziel_land, ziel_asin, COUNT(*) n FROM $t WHERE ts >= %s AND (herkunft <> '' OR ziel_land <> '') GROUP BY asin, herkunft, ziel_land, ziel_asin ORDER BY n DESC", $ab), ARRAY_A) as $r) { $lz[$r['asin']][] = $r; }

        $h = '<h2>Statistik</h2><style>.sab-st-k{display:flex;gap:10px;align-items:center;padding:10px;cursor:pointer;list-style:none}.sab-st-k::-webkit-details-marker{display:none}.sab-st-p{background:#fff;border:1px solid #dcdcde;border-radius:8px;margin:0 0 8px}.sab-st-p[open]{border-color:#2271b1}.sab-st-z{flex:1;min-width:0}.sab-st-z b{display:block;overflow-wrap:anywhere}.sab-st-z small{color:#50575e}.sab-st-n{font-size:20px;font-weight:700;text-align:right;min-width:128px}.sab-st-n small{display:block;font-size:11px;font-weight:400;color:#50575e}.sab-st-s{padding:0 10px 10px 10px;border-top:1px solid #f0f0f1}.sab-st-s li{margin:6px 0;overflow-wrap:anywhere}.sab-sc{display:inline-block;padding:1px 7px;border-radius:10px;background:#f0f6fc;color:#0a4b78;font-size:12px;font-weight:600}</style>'
          . '<p>Zeitraum: ';
        foreach ([7, 30, 90] as $z) { $h .= ($z === $tage ? '<strong>' . $z . ' Tage</strong>' : '<a href="' . esc_url(add_query_arg(['page' => 'sab-statistik', 'tage' => $z], admin_url('admin.php'))) . '">' . $z . ' Tage</a>') . ' · '; }
        $h .= '<strong>' . $summe . '</strong> Klicks gesamt. Gezählt werden Klicks auf Plugin-Links; Bots und angemeldete Redakteure werden ausgelassen.</p>' . $svg . $ziel_h
          . '<p class="description">Update-Prüfung: ' . ($us ? esc_html(wp_date('d.m.Y H:i', (int) $us['ts']) . ', Antwort ' . $us['code'] . ', Version im Repo ' . ($us['version'] ?: '–')) : 'noch nicht gelaufen') . '</p>';
        $h .= '<h3 style="margin-top:1.5em">Meistgeklickte Produkte</h3><p class="description">Auf ein Produkt tippen: darunter stehen die Seiten, von denen die Klicks kamen (mit Sprung zur Stelle im Artikel, soweit die Stelle erfasst ist). '
          . '<strong>Zurück</strong> = Besucher kam nach dem Klick in den Tab der Webseite zurück. Das wird nur gemessen, wenn der Besucher später zurückkehrt; wer Amazon im selben Tab weiterbenutzt oder den Tab schließt, zählt nicht mit. '
          . 'Darum ist die Zahl bei wenigen Klicks Zufall (1 von 1 = 100 %), erst ab 10 Klicks wird ein Prozentwert gezeigt. Insgesamt: ' . self::rueck_text($summe, $gz) . '.</p>';
        if (!$zeilen) { return $h . '<p>Noch keine Klicks in diesem Zeitraum.</p>'; }
        $home = untrailingslashit(home_url());
        $aufr = self::aufrufe_je_asin(gmdate('Y-m-d', time() - ($tage - 1) * DAY_IN_SECONDS));
        foreach ($zeilen as $r) {
            $a = (string) $r['asin']; $n = (int) $r['n']; $z = (int) $r['z']; $x = $items[$a] ?? [];
            $name = ($namen[$a] ?? '') ?: mb_substr(trim((string) ($x['titel'] ?? '')), 0, 80);
            if ($name === '') { $name = $a; }
            $score = '';
            if ($x) { $x['trotz'] = isset($trotz[$a]); $score = ' <span class="sab-sc" title="Score aus der Übersicht">Score ' . (int) SAB::score($x)[0] . '</span>'; }
            $bild = $x ? SAB::mini_bild($a, $x) : SAB::mini_bild($a, []);
            $h .= '<details class="sab-st-p"><summary class="sab-st-k">' . str_replace('width:64px;height:64px', 'width:44px;height:44px', $bild)
                . '<span class="sab-st-z"><b>' . esc_html($name) . '</b><small><code>' . esc_html($a) . '</code>' . $score . '</small>'
                . '<small style="display:block;margin-top:2px">Bild ' . (int) $r['b'] . ' · Text/Button ' . (int) $r['x'] . ' · Anteil ' . round(100 * $n / max($summe, 1)) . ' % · Zurück: ' . self::rueck_text($n, $z) . ($z ? ' · Ø ' . esc_html(self::dauer_text((float) $r['m'])) : '') . '</small></span>'
                . '<span class="sab-st-n">' . $n . '<small>Klicks</small>' . self::klickrate_text($n, (int) ($aufr[$a] ?? 0)) . '</span></summary><div class="sab-st-s"><p class="description" style="margin:8px 0 2px">Seiten, von denen die Klicks kamen:</p><ol style="margin:0 0 0 18px">';
            $k = 0;
            foreach ((array) ($seiten[$a] ?? []) as $sr) {
                if (++$k > 15) { break; }
                $pf = (string) ($sr['pfad'] ?? ''); $an = (string) ($sr['anker'] ?? '');
                $titel = '';
                if ($pf !== '' && function_exists('url_to_postid') && ($pid = (int) url_to_postid($home . $pf)) > 0) { $titel = (string) get_the_title($pid); }
                $url = $home . $pf . ($an !== '' ? '#' . $an : '');
                $h .= '<li><a href="' . esc_url($url) . '" target="_blank" rel="noopener">' . esc_html($titel !== '' ? $titel : ($pf !== '' ? $pf : '(unbekannte Seite)')) . '</a> &ndash; <strong>' . (int) $sr['n'] . '</strong>'
                    . ($an !== '' ? ' <small>(Stelle: ' . esc_html($an) . ')</small>' : ' <small>(Stelle nicht erfasst)</small>') . '</li>';
            }
            $h .= '</ol>';
            if (!empty($lz[$a])) {
                $h .= '<p class="description" style="margin:10px 0 2px">Woher die Besucher kamen und wohin der Klick ging (Land aus Zeitzone/Sprache, keine IP):</p><table class="widefat striped" style="max-width:640px"><thead><tr><th>Besucher aus</th><th>Amazon-Land</th><th>ausgelieferte ASIN</th><th>Klicks</th></tr></thead><tbody>';
                foreach (array_slice($lz[$a], 0, 20) as $lr) {
                    $za = (string) $lr['ziel_asin'];
                    $h .= '<tr><td>' . esc_html($lr['herkunft'] !== '' ? $lr['herkunft'] : '?') . '</td><td>' . esc_html($lr['ziel_land'] !== '' ? 'amazon.' . $lr['ziel_land'] : '?') . '</td><td>' . ($za === '' ? '<em>Suche</em>' : '<code>' . esc_html($za) . '</code>' . ($za === $a ? '' : ' <small>(andere ASIN)</small>')) . '</td><td>' . (int) $lr['n'] . '</td></tr>';
                }
                $h .= '</tbody></table>';
            }
            $h .= '</div></details>';
        }
        $ks_m = (array) get_option('sab_karte_seit', []); $ks_z = 0; foreach ($ks_m as $ks_x) { $ks_z += count((array) $ks_x); }
        $h .= '<h3 style="margin-top:2em">Zählung je Karte</h3>' . $ks_meldung . '<p class="description" style="max-width:820px">Der Kreis an jeder Karte (nur für Redakteure sichtbar) zählt Sichtungen und Klicks ab dem Tag, seit dem das Produkt an dieser Stelle steht, ohne Zeitgrenze. Kommt ein anderes Produkt hin (Editor, Austausch oder Austausch-Regel), beginnt die Zählung an diesem Tag neu. '
            . 'Für Produkte, die schon vorher da waren, hat das Plugin einmalig das Datum aus dem Versionsverlauf des Artikels ermittelt (frühestens ab Beginn der Aufrufzählung am ' . esc_html(date_i18n('d.m.Y', strtotime(SAB::zaehl_start()))) . '). Bekannt: ' . (int) $ks_z . ' Produktstellen.</p>'
            . '<form method="post">' . wp_nonce_field('sab_karte_neu', '_wpnonce', true, false)
            . '<button class="button" name="sab_karte_neu" value="fehlende">Fehlende Startdaten ermitteln</button> '
            . '<button class="button" name="sab_karte_neu" value="heute" onclick="return confirm(\'Alle Karten auf allen Seiten zählen ab heute neu. Die bisherigen Startdaten gehen verloren. Fortfahren?\')">Alle Karten ab heute neu zählen</button></form>';
        return $h;
    }

    /**
     * Ersatzvorschlag für ein Produkt: das Produkt mit dem höchsten Score aus derselben Produktgruppe, sonst aus derselben Amazon-Kategorie;
     * nur Produkte mit Preis, Buy Box und Verfügbarkeit (oder von dir bestätigt).
     * @return array{0:string,1:int,2:string}|null [ASIN, Score, Name]
     */
    public static function empfehlung(string $asin, array $items, array $trotz): ?array {
        $kandidaten = [];
        foreach (SAB::gruppen() as $liste) { if (in_array($asin, $liste, true)) { $kandidaten = array_merge($kandidaten, $liste); } }
        if (!$kandidaten) {
            $kat = (string) ($items[$asin]['kategorie'] ?? '');
            if ($kat !== '') { foreach ($items as $a => $x) { if ((string) ($x['kategorie'] ?? '') === $kat) { $kandidaten[] = (string) $a; } } }
        }
        $namen = SAB::produkte(); $beste = null;
        foreach (array_unique($kandidaten) as $a) {
            $x = $items[$a] ?? null;
            if (!$x || $a === $asin) { continue; }
            $x['trotz'] = isset($trotz[$a]);
            $ok = ($x['preis'] ?? '') !== '' && !empty($x['kaufen']) && !empty($x['lieferbar']) && ($x['status'] ?? '') !== 'OUT_OF_STOCK';
            if (!$ok && empty($x['trotz'])) { continue; }
            $sc = SAB::score($x)[0];
            if ($beste === null || $sc > $beste[1]) { $beste = [(string) $a, $sc, ($namen[$a] ?? '') ?: mb_substr((string) ($x['titel'] ?? ''), 0, 70)]; }
        }
        return $beste;
    }

    /** Reiter „Produktgruppen“: ähnliche Produkte nebeneinander, nach Score geordnet, mit Vorschlag für Ersatzliste und A/B-Test. */
    public static function gruppen_html(): string {
        $land = SAB::land('');
        $gr = SAB::gruppen();
        $h = '<h2>Produktgruppen</h2><form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false)
           . '<input type="hidden" name="sab_tab" value="gruppen"><input type="hidden" name="sab_form" value="gruppen">'
           . '<p>Pro Zeile: <code>Gruppenname: ASIN1, ASIN2, ASIN3</code>, zum Beispiel <code>Kupferband: B07YCJ4YZJ, B08JLM6JG6</code>. Ein Produkt kann in mehreren Gruppen stehen.</p>'
           . '<textarea name="sab_gruppen" rows="6" class="large-text code" placeholder="Kupferband: B07YCJ4YZJ, B08JLM6JG6">' . esc_textarea((string) get_option('sab_gruppen', '')) . '</textarea>'
           . '<p><button class="button button-primary">Gruppen speichern</button></p></form>';
        if (!$gr) { return $h . '<p>Noch keine Gruppen angelegt.</p>'; }
        $d = SAB::uebersicht_daten($land, !empty($_POST['sab_neu']));
        $h .= self::stand_hinweis($d);
        if (!empty($d['fehler'])) { return $h . '<div class="notice notice-error inline"><p>' . esc_html($d['fehler']) . '</p></div>'; }
        $namen = SAB::produkte(); $trotz = (array) get_option('sab_trotz', []);
        $h .= '<p class="description">Stand höchstens 1 Stunde alt. Jede Zeile zeigt dieselben Angaben wie die Übersicht (Score, Status, Preis, Provision, Rang, Seiten, Klicks, Details). Die Provision je Verkauf entscheidet bei gleich guten Produkten. Innerhalb einer Gruppe ähnlicher Produkte ist der Vergleich aussagekräftig.</p>';
        $kz = self::klickzahlen(); $fund = SAB::fundstellen(array_values(array_unique(array_merge(...array_values($gr))))); $dp = 'https://' . SAB::LAENDER[$land][0] . '/dp/';
        $h .= self::uebersicht_css();
        foreach ($gr as $name => $asins) {
            $zeilen = [];
            foreach ($asins as $a) {
                $x = $d['items'][$a] ?? null;
                if ($x) { $x['trotz'] = isset($trotz[$a]); }
                $zeilen[] = ['asin' => $a, 'x' => $x, 'score' => $x ? SAB::score($x)[0] : -1];
            }
            usort($zeilen, fn($p, $q) => $q['score'] <=> $p['score']);
            $h .= '<h3 style="margin-top:1.5em">' . esc_html($name) . ' (' . count($zeilen) . ')</h3>' . self::uebersicht_kopf(false);
            $gut = [];
            foreach ($zeilen as $i => $z) {
                $x = $z['x'];
                if (!$x) { $h .= '<tr><td><code>' . esc_html($z['asin']) . '</code> ' . esc_html($namen[$z['asin']] ?? '') . '</td><td colspan="2"><strong style="color:#a00">Amazon kennt das Produkt nicht (mehr)</strong></td><td colspan="8"></td></tr>'; continue; }
                $brauchbar = !empty($x['trotz']) || (!empty($x['lieferbar']) && ($x['status'] ?? '') !== 'OUT_OF_STOCK') || (SAB::unklar($x) && isset($x['rang']) && $x['rang'] <= 20000);
                if ($brauchbar) { $gut[] = $z['asin']; }
                $h .= self::uebersicht_zeile($z['asin'], $x, $namen, $kz, $fund, $dp, false);
            }
            $h .= '</tbody></table>' . self::tabellenhilfe();
            if ($gut) {
                $slot = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $name));
                $h .= '<p><strong>Vorschlag Ersatzliste (beste zuerst):</strong> <code>' . esc_html($slot . ': ' . implode(', ', $gut)) . '</code>'
                    . (count($gut) >= 2 ? '<br><strong>A/B-Test mit den zwei Besten:</strong> <code>' . esc_html($gut[0] . ' gegen ' . $gut[1]) . '</code>' : '') . '</p>';
            } else {
                $h .= '<p><strong>Kein Produkt dieser Gruppe ist derzeit brauchbar</strong>, bitte neue Produkte suchen.</p>';
            }
        }
        return $h . self::bild_gross_html();
    }

    /**
     * Findet Haufen: mehr als HAUFEN_MAX Produktkarten (Tabellenspalten, [amz_bild], [amz_produkt], [amz_karte], [aawp] mit Bild) ohne echten Text dazwischen.
     * @return array<int,array{anzahl:int,pos:int}>
     */
    public static function haufen_funde(string $c): array {
        $re = '#(?:asin|fields|box|link|data-sab-asin)\s*=\s*["\']?([A-Z0-9]{10})\b|/(?:dp|gp/product|product)/([A-Z0-9]{10})\b#i';
        $karte = '#\[(?:amz_bild|amz_produkt|amz_karte|amz_karten)\b|\[(?:aawp|amazon)\b[^\]]*(?:thumb|image|box|grid|table)#i';
        $units = []; $tabellen = [];
        if (preg_match_all('#<table\b.*?</table>#is', $c, $tm, PREG_OFFSET_CAPTURE)) {
            foreach ($tm[0] as [$t, $off]) {
                $tabellen[] = [$off, $off + strlen($t)]; $ids = [];
                preg_match_all('#<t[dh]\b.*?</t[dh]>#is', $t, $cs);
                foreach ($cs[0] as $cell) {
                    if (!preg_match($karte, $cell) || !preg_match_all($re, $cell, $m, PREG_SET_ORDER)) { continue; }
                    foreach ($m as $x) { $ids[strtoupper(($x[1] ?? '') !== '' ? $x[1] : ($x[2] ?? ''))] = 1; }
                }
                if ($ids) { $units[] = [$off, $off + strlen($t), count($ids)]; }
            }
        }
        $kbl = [];   // [amz_karten]-Blöcke: eine Einheit mit so vielen Produkten, wie Karten darin stehen (nicht zusätzlich die einzelnen Karten zählen)
        if (preg_match_all('#\[amz_karten\].*?\[/amz_karten\]#is', $c, $km, PREG_OFFSET_CAPTURE)) {
            foreach ($km[0] as [$t, $off]) { $n = preg_match_all('#\[amz_karte\b#i', $t); $kbl[] = [$off, $off + strlen($t)]; $units[] = [$off, $off + strlen($t), max(1, $n)]; }
        }
        if (preg_match_all('#\[(amz_bild|amz_produkt|amz_karte|aawp|amazon)\b[^\]]*\]#i', $c, $sm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($sm as $x) {
                $p = (int) $x[0][1]; $in = false;
                foreach ($tabellen as [$ts, $te]) { if ($p >= $ts && $p <= $te) { $in = true; break; } }
                foreach ($kbl as [$ks, $ke]) { if ($p >= $ks && $p < $ke) { $in = true; break; } }
                if ($in || !preg_match($karte, $x[0][0])) { continue; }
                $end = $p + strlen($x[0][0]);
                $z = stripos($c, '[/' . $x[1][0] . ']', $end);
                if ($z !== false && $z - $end < 3000) { $end = $z + strlen($x[1][0]) + 3; }
                $units[] = [$p, $end, 1];
            }
        }
        usort($units, fn($a, $b) => $a[0] <=> $b[0]);
        $out = []; $cl = null;
        foreach ($units as [$s, $e, $n]) {
            if ($cl !== null && $s >= $cl['ende']) {
                $zw = trim(preg_replace('/\s+/u', ' ', strip_tags(preg_replace('/\[[^\]]*\]/', ' ', substr($c, $cl['ende'], $s - $cl['ende'])))));
                if (mb_strlen($zw) < SAB::HAUFEN_TEXT) { $cl['anzahl'] += $n; $cl['ende'] = max($cl['ende'], $e); continue; }
            } elseif ($cl !== null) { $cl['anzahl'] += $n; $cl['ende'] = max($cl['ende'], $e); continue; }
            if ($cl !== null && $cl['anzahl'] > SAB::HAUFEN_MAX) { $out[] = ['anzahl' => $cl['anzahl'], 'pos' => $cl['pos'], 'ende' => $cl['ende']]; }
            $cl = ['anzahl' => $n, 'pos' => $s, 'ende' => $e];
        }
        if ($cl !== null && $cl['anzahl'] > SAB::HAUFEN_MAX) { $out[] = ['anzahl' => $cl['anzahl'], 'pos' => $cl['pos'], 'ende' => $cl['ende']]; }
        return $out;
    }

    /**
     * Aufteilungs-Vorschau für einen Haufen (nur Lesen): je Tabelle die Überschrift davor und die Produkte mit Kategorie, Score und Provision,
     * dazu ein Vorschlag, die Produkte zu Paaren aus verschiedenen Kategorien zu ordnen (bester Score und beste Provision zuerst).
     * @return array{tabellen:array,paare:array,gleich:int,ohne_text:int}
     */
    public static function haufen_plan(string $c, array $f, array $d): array {
        $out = ['tabellen' => [], 'paare' => [], 'gleich' => 0, 'ohne_text' => 0];
        $alle = [];
        if (!preg_match_all('#<table\b.*?</table>#is', $c, $tm, PREG_OFFSET_CAPTURE)) { return $out; }
        $vorher = max(0, (int) $f['pos'] - 300);
        foreach ($tm[0] as [$t, $off]) {
            if ($off < $f['pos'] || $off > $f['ende']) { continue; }
            $kopf = trim(preg_replace('/\s+/u', ' ', strip_tags(preg_replace('/\[[^\]]*\]/', ' ', substr($c, $vorher, max(0, $off - $vorher))))));
            $vorher = $off + strlen($t);
            $spalten = [];
            preg_match_all('#<tr\b.*?</tr>#is', $t, $rows);
            foreach ($rows[0] as $row) {
                preg_match_all('#<t[dh]\b.*?</t[dh]>#is', $row, $cs);
                foreach ($cs[0] as $ci => $cell) { foreach (SAB::zelle_asins($cell) as $u) { $spalten[$ci][$u[0]] = 1; } }
            }
            $prod = [];
            foreach ($spalten as $sp) {
                $a = (string) array_key_first($sp); $x = $d['items'][$a] ?? [];
                $prod[] = ['asin' => $a, 'kat' => (string) ($x['kategorie'] ?? ''), 'score' => $x ? SAB::score($x)[0] : 0, 'prov' => $x ? SAB::provision_satz($x) : null];
                $alle[$a] = end($prod);
            }
            $gleich = count($prod) === 2 && $prod[0]['kat'] !== '' && $prod[0]['kat'] === $prod[1]['kat'];
            if ($gleich) { $out['gleich']++; }
            if (mb_strlen($kopf) < SAB::HAUFEN_TEXT) { $out['ohne_text']++; }
            $out['tabellen'][] = ['kopf' => mb_substr($kopf, -90), 'produkte' => $prod, 'gleich' => $gleich];
        }
        // Vorschlag: Paare aus verschiedenen Kategorien, bestes Produkt zuerst mit dem besten Partner anderer Kategorie
        $rest = $alle; uasort($rest, fn($a, $b) => ($b['score'] + 3 * (float) $b['prov']) <=> ($a['score'] + 3 * (float) $a['prov']));
        while ($rest) {
            $gruppen = [];   // Kategorie => ASINs (beste zuerst); ohne bekannte Kategorie zählt jedes Produkt für sich
            foreach ($rest as $a => $x) { $gruppen[$x['kat'] !== '' ? $x['kat'] : '#' . $a][] = $a; }
            uasort($gruppen, fn($x, $y) => count($y) <=> count($x));   // stabil: bei Gleichstand bleibt die Reihenfolge nach Score
            $ks = array_values($gruppen);
            $a1 = $ks[0][0]; $p1 = $rest[$a1]; unset($rest[$a1]);
            $a2 = isset($ks[1]) ? $ks[1][0] : ($ks[0][1] ?? null);
            $p2 = $a2 !== null ? $rest[$a2] : null; if ($a2 !== null) { unset($rest[$a2]); }
            $out['paare'][] = $p2 ? [$p1, $p2] : [$p1];
        }
        return $out;
    }

    public static function haufen_plan_html(array $plan, array $namen, array $d): string {
        $z = function (array $p) use ($namen, $d): string {
            $n = ($namen[$p['asin']] ?? '') ?: mb_substr((string) ($d['items'][$p['asin']]['titel'] ?? ''), 0, 40);
            return '<code>' . esc_html($p['asin']) . '</code> ' . esc_html($n) . ' <small>(' . esc_html($p['kat'] !== '' ? $p['kat'] : 'Kategorie unbekannt') . ', Score ' . (int) $p['score'] . ', Prov. ' . ($p['prov'] !== null ? str_replace('.', ',', (string) $p['prov']) . ' %' : '?') . ')</small>';
        };
        $h = '<p><strong>Jetzt:</strong></p><ol>';
        foreach ($plan['tabellen'] as $t) {
            $h .= '<li>' . ($t['kopf'] !== '' ? '„' . esc_html($t['kopf']) . '“ ' : '<em>ohne Überschrift</em> ') . ($t['gleich'] ? '<strong style="color:#b36b00">(beide aus derselben Kategorie)</strong>' : '') . '<ul style="margin:2px 0 6px 16px">';
            foreach ($t['produkte'] as $p) { $h .= '<li>' . $z($p) . '</li>'; }
            $h .= '</ul></li>';
        }
        $h .= '</ol><p><strong>Vorschlag (Paare aus verschiedenen Kategorien, dazwischen jeweils Text):</strong></p><ol>';
        foreach ($plan['paare'] as $pa) { $h .= '<li><ul style="margin:2px 0 6px 16px">'; foreach ($pa as $p) { $h .= '<li>' . $z($p) . '</li>'; } $h .= '</ul></li>'; }
        return $h . '</ol><p class="description">Nur eine Vorschau, nichts wird geändert. Zwischen den Paaren braucht es einen kurzen Text zum Thema; den Text schreibt ihr oder Claude schlägt ihn vor.</p>';
    }

    /** Spätere Anzeige eines zu nah wiederholten Produkts: Bereich [von, bis] des Absatzes bzw. der Tabelle der zweiten Stelle. @return int[]|null */
    public static function wied_stelle(string $c, string $asin): ?array {
        $re = '#(?:asin|fields|box|link|data-sab-asin)\s*=\s*["\']?([A-Z0-9]{10})\b|/(?:dp|gp/product|product)/([A-Z0-9]{10})\b#i'; $tab = []; $iv = [];
        if (preg_match_all('#<table\b.*?</table>#is', $c, $tm, PREG_OFFSET_CAPTURE)) { foreach ($tm[0] as [$t, $off]) { $tab[] = [$off, $off + strlen($t)]; } }
        if (!preg_match_all($re, $c, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) { return null; }
        foreach ($m as $x) {
            if (strtoupper(($x[1][0] ?? '') !== '' ? $x[1][0] : ($x[2][0] ?? '')) !== $asin) { continue; }
            $p = (int) $x[0][1]; $s = $p; $e = $p + strlen($x[0][0]);
            foreach ($tab as [$ts, $te]) { if ($p >= $ts && $p <= $te) { $s = $ts; $e = $te; break; } }
            $iv[] = [$s, $e, $s !== $p];
        }
        if (count($iv) < 2) { return null; }
        usort($iv, fn($a, $b) => $a[0] <=> $b[0]);
        $gr = [$iv[0]];
        foreach (array_slice($iv, 1) as $v) { $l = count($gr) - 1; if ($v[0] - $gr[$l][1] <= SAB::NAH_EINS) { $gr[$l][1] = max($gr[$l][1], $v[1]); } else { $gr[] = $v; } }
        for ($i = 1; $i < count($gr); $i++) {
            if ($gr[$i][0] - $gr[$i - 1][1] >= SAB::NAH) { continue; }
            [$s, $e, $tabelle] = $gr[$i];
            if (!$tabelle) {   // Absatz um die Stelle: ab letztem Absatzende bis zum nächsten
                $vor = substr($c, 0, $s); $b = 0;
                foreach (['</p>', '</table>', '</h2>', '</h3>', '</h4>', "\n\n", '[/amz_karten]'] as $t) { $q = strripos($vor, $t); if ($q !== false) { $b = max($b, $q + strlen($t)); } }
                $nach = substr($c, $e); $n = strlen($nach);
                foreach (['</p>', "\n\n", '</table>'] as $t) { $q = stripos($nach, $t); if ($q !== false) { $n = min($n, $q + ($t === "\n\n" ? 0 : strlen($t))); } }
                $s = min($s, $b); $e += $n;
            }
            return [$s, $e];
        }
        return null;
    }

    /** Ersetzt NUR die spätere, zu nahe Anzeige von ALT durch NEU (die erste bleibt). @return array{0:string,1:bool} */
    public static function wiederholung_ersetzen(string $c, string $alt, string $neu, array $alte_namen = [], string $neuer_name = ''): array {
        $st = self::wied_stelle($c, $alt);
        if (!$st) { return [$c, false]; }
        [$seg3, $n] = SAB::tausch_text(substr($c, $st[0], $st[1] - $st[0]), $alt, $neu, $alte_namen, $neuer_name);
        if ($n < 1) { return [$c, false]; }
        $c2 = substr($c, 0, $st[0]) . $seg3 . substr($c, $st[1]);
        $z = fn(string $t, string $a) => count(array_filter(SAB::doppel_funde($t), fn($f) => $f['asin'] === $a));
        if ($z($c2, $alt) >= $z($c, $alt) || SAB::doppel_neu($c, $c2, $neu)) { return [$c, false]; }   // muss die Wiederholung wirklich beseitigen und darf keine neue Doppelung erzeugen
        return [$c2, true];
    }

    /** Panel „Wiederholung ersetzen“: ähnliche Produkte als Variante für die zweite Stelle; Einsetzen nur nach Klick (Freigabe), danach Rückgängig. */
    public static function wiederholung_html(int $pid, string $alt): string {
        $post = get_post($pid); if (!$post) { return '<p>Artikel nicht gefunden.</p>'; }
        $c = (string) $post->post_content; $d = (array) SAB::uebersicht_daten(SAB::land(''), false); $trotz = (array) get_option('sab_trotz', []); $namen = SAB::produkte();
        $fund = SAB::fundstellen([$alt]); $h = '<h3>Wiederholung ersetzen: „' . esc_html($post->post_title) . '“</h3>';
        $b = (array) get_post_meta($pid, '_sab_wied_backup', true); $l = end($b);
        if ($l && md5($c) === ($l['hash'] ?? '')) { $h .= '<form method="post" style="margin:8px 0">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="wied_zurueck"><input type="hidden" name="sab_id" value="' . $pid . '"><button class="button">Rückgängig: ' . esc_html((string) ($l['neu'] ?? '')) . ' wieder durch ' . esc_html((string) ($l['alt'] ?? '')) . ' ersetzen</button></form>'; }
        $st = self::wied_stelle($c, $alt);
        if (!$st) { return $h . '<p>Keine zu nahe Wiederholung von <code>' . esc_html($alt) . '</code> (mehr) in diesem Artikel.</p>'; }
        $kontext = trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('/\[[^\]]*\]/', ' ', mb_scrub(substr($c, max(0, $st[0] - 300), 300))))));
        $h .= '<p>Das Produkt <strong>' . esc_html(SAB::anzeige_name($alt, $d, $fund)) . '</strong> (<code>' . esc_html($alt) . '</code>) steht weniger als ' . SAB::NAH . ' Zeichen nach seiner ersten Anzeige noch einmal. Nur die <strong>zweite</strong> Stelle (hinter „… ' . esc_html(mb_substr($kontext, -140)) . '“) wird ersetzt, die erste bleibt. Es wird nichts gespeichert, bevor du „Freigeben“ klickst.</p>';
        $k = SAB::austausch_kandidaten($alt, SAB::anzeige_name($alt, $d, $fund), $d, $trotz, $fund, 8); $n = 0; $h .= '<div style="display:flex;flex-wrap:wrap;gap:12px">';
        foreach ($k['liste'] as $cd) {
            if ($n >= 4) { break; }
            if (empty($cd['x']) || empty($cd['ok']) || (int) ($cd['passt'] ?? 0) < 2) { continue; }
            $nn = (string) ($namen[$cd['asin']] ?? ''); [$c2, $ok] = self::wiederholung_ersetzen($c, $alt, (string) $cd['asin'], [(string) ($namen[$alt] ?? '')], $nn);
            if (!$ok) { continue; }
            $n++;
            $h .= '<form method="post" style="border:1px solid #c3c4c7;background:#fff;padding:8px;width:260px">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="wied_los"><input type="hidden" name="sab_id" value="' . $pid . '"><input type="hidden" name="sab_alt" value="' . esc_attr($alt) . '"><input type="hidden" name="sab_neu" value="' . esc_attr((string) $cd['asin']) . '"><input type="hidden" name="sab_hash" value="' . md5($c) . '">'
                . '<div style="display:flex;gap:8px;align-items:center">' . SAB::mini_bild((string) $cd['asin'], (array) $cd['x']) . '<span><strong>' . esc_html($nn ?: SAB::kurzname_aus_titel((string) ($cd['x']['titel'] ?? ''))) . '</strong><br><small>Score ' . (int) $cd['score'] . ' · <code>' . esc_html((string) $cd['asin']) . '</code></small></span></div>'
                . '<p style="margin:6px 0 0"><button class="button button-primary">Freigeben und einsetzen</button></p></form>';
        }
        $h .= '</div>';
        if (!$n) { $h .= '<p><em>Keine passende Variante im Bestand gefunden (gleiche Produktart, lieferbar, ohne neue Doppelung). Bitte unter „Austausch“ nach einem anderen Zaun suchen oder die Stelle von Hand ändern.</em></p>'; }
        return $h;
    }

    /** Artikel (Titel), die durch den Tausch ALT => NEU eine Doppelung von NEU bekämen. */
    public static function doppel_durch_tausch(string $alt, string $neu): array {
        global $wpdb; $out = [];
        if (!isset($wpdb)) { return $out; }
        $rows = $wpdb->get_results($wpdb->prepare("SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','future') AND post_type IN ('post','page') AND post_content LIKE %s", '%' . $wpdb->esc_like($alt) . '%'), ARRAY_A);
        foreach ((array) $rows as $r) {
            $c = (string) $r['post_content'];
            if (SAB::doppel_neu($c, str_replace($alt, $neu, $c), $neu)) { $out[] = (string) $r['post_title']; }
        }
        return $out;
    }

    /** Liste im Reiter „Ausfälle und Wartung“: Artikel mit demselben Produkt nebeneinander oder zu nah nacheinander (nach Anwendung der Austausch-Regeln). */
    public static function doppel_html(array $d): string {
        global $wpdb;
        $h = '<h3>Doppelte Produkte</h3><p class="description">Dasselbe Produkt darf nie nebeneinander stehen und nicht zu nah nacheinander (weniger als ' . SAB::NAH . ' Zeichen Text dazwischen) erscheinen. Geprüft werden alle Artikel samt Austausch-Regeln.</p>';
        if (!isset($wpdb)) { return $h; }
        $regeln = SAB::tausch_regeln(); $namen = SAB::produkte(); $zeilen = []; $n = 0; $hfz = []; $hfn = 0; $nm0 = $namen;
        $rows = $wpdb->get_results("SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status='publish' AND post_type IN ('post','page') AND (post_content LIKE '%amazon.%' OR post_content LIKE '%[amz\\_%' OR post_content LIKE '%[aawp%' OR post_content LIKE '%[amazon %')", ARRAY_A);
        foreach ((array) $rows as $r) {
            $c = (string) $r['post_content'];
            for ($i = 0; $i < 3 && $regeln; $i++) { $c = strtr($c, $regeln); }
            foreach (self::haufen_funde($c) as $f) {
                $hfn++;
                if (count($hfz) < 60) { $hfz[] = '<tr><td><a href="' . esc_url(admin_url('post.php?post=' . (int) $r['ID'] . '&action=edit')) . '">' . esc_html((string) $r['post_title']) . '</a></td><td><strong style="color:#a00">' . (int) $f['anzahl'] . ' Produkte</strong> am Stück (ab Zeichen ' . (int) $f['pos'] . ' im Text) <a class="button button-small" href="' . esc_url(add_query_arg(['page' => 'sab-umbau', 'entzerren' => (int) $r['ID']], admin_url('admin.php'))) . '">Entzerren (Vorschau)</a><details><summary>Aufteilung ansehen</summary>' . self::haufen_plan_html(self::haufen_plan($c, $f, $d), $nm0, $d) . '</details></td></tr>'; }
            }
            foreach (SAB::doppel_funde($c) as $f) {
                $n++;
                if (count($zeilen) < 60) {
                    $name = ($namen[$f['asin']] ?? '') ?: (string) ($d['items'][$f['asin']]['titel'] ?? '');
                    $zeilen[] = '<tr><td><a href="' . esc_url(admin_url('post.php?post=' . (int) $r['ID'] . '&action=edit')) . '">' . esc_html((string) $r['post_title']) . '</a></td><td><code>' . esc_html($f['asin']) . '</code> ' . esc_html($name) . '</td><td>'
                        . ($f['art'] === 'nebeneinander' ? '<strong style="color:#a00">nebeneinander</strong> (zwei Spalten derselben Tabelle)' : '<strong style="color:#b36b00">zu nah</strong> (nur ' . (int) $f['abstand'] . ' Zeichen Abstand) <a class="button button-small" href="' . esc_url(add_query_arg(['page' => 'sab-umbau', 'wied' => (int) $r['ID'], 'wasin' => $f['asin']], admin_url('admin.php'))) . '#sab-wied">Wiederholung ersetzen</a>') . '</td></tr>';
                }
            }
        }
        $hh = '';
        if ($hfz) { $hh = '<h3>Zu viele Produkte auf einem Haufen</h3><p class="description">Mehr als ' . SAB::HAUFEN_MAX . ' Produktkarten direkt hintereinander (weniger als ' . SAB::HAUFEN_TEXT . ' Zeichen Text dazwischen). Besser: Blöcke mit höchstens ' . SAB::HAUFEN_MAX . ' Produkten, dazwischen Text. Mehrere Zweierblöcke lassen sich später im A/B-Test gegeneinander antreten.</p><table class="widefat striped"><thead><tr><th>Artikel</th><th>Karten am Stück</th></tr></thead><tbody>' . implode('', $hfz) . '</tbody></table>' . ($hfn > 60 ? '<p class="description">Es werden nur die ersten 60 gezeigt.</p>' : ''); }
        if (!$n) { return $h . '<p style="color:#1a7f37"><strong>Keine Doppelungen gefunden.</strong></p>' . $hh; }
        return $hh . $h . '<p><strong style="color:#a00">' . $n . ' Doppelung(en) gefunden.</strong> Bitte im Artikel eines der beiden Produkte durch ein anderes ersetzen.</p><table class="widefat striped"><thead><tr><th>Artikel</th><th>Produkt</th><th>Problem</th></tr></thead><tbody>' . implode('', $zeilen) . '</tbody></table>' . ($n > 60 ? '<p class="description">Es werden nur die ersten 60 gezeigt.</p>' : '');
    }

    /** Werkstoffe, die ein Text nennt (Metall, Plastik, Kupfer, Holz, Glas, Keramik). */
    public static function materialien(string $text): array {
        $m = ['Metall' => 'metal|metál|acero|galvaniz|stahl|eisen|aluminio|aluminium|zink|inox', 'Plastik' => 'plást|plast|pvc|kunststoff|polietileno|polypropyl|resina', 'Kupfer' => 'kupfer|cobre|copper', 'Holz' => 'madera|holz|bambú|bambu|wooden', 'Glas' => 'vidrio|glas\\b|cristal', 'Keramik' => 'cerámica|ceramica|keramik|barro|ton\\b'];
        $out = [];
        foreach ($m as $k => $re) { if (preg_match('/(?:' . $re . ')/iu', $text)) { $out[] = $k; } }
        return $out;
    }

    /** Satz direkt vor einem Textlink → Produktbegriff („…you can order fresh sheep wool here.“ → „fresh sheep wool“). Füllwörter am Ende fallen weg; nach Wörtern wie order/kaufen beginnt der Begriff. */
    public static function satz_titel(string $s): string {
        $s = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/\[[^\]]*\]/', ' ', $s)), ENT_QUOTES, 'UTF-8')));
        $s = preg_replace('/[\s.!?:;,–—-]+$/u', '', $s); $q = preg_split('/[.!?:;—]\s+/u', $s); $s = trim((string) end($q));
        $w = preg_split('/\s+/u', $s, -1, PREG_SPLIT_NO_EMPTY);
        while ($w && preg_match('/^(here|hier|now|jetzt|there|dort|click|klick|link|ici|aquí|aqui|qui|on|at|bei|auf|via|amazon|offer|angebot|the|a|an|and|or|und|oder|der|die|das|ein|eine|el|la|le)$/iu', preg_replace('/[^\p{L}\p{N}.]/u', '', (string) end($w)))) { array_pop($w); }
        $s = implode(' ', $w);
        if (preg_match_all('/\b(?:order|buy|get|find|purchase|shop|kaufen|kauf|bestellen|bestellst|findest|erhältst|erhaeltst|comprar|compras|encuentras|acheter|trouver|trouve|ordina|compra|trovi)\b/iu', $s, $m, PREG_OFFSET_CAPTURE)) {
            $l = end($m[0]); $nach = trim(substr($s, $l[1] + strlen($l[0])));
            $s = $nach !== '' ? $nach : trim(substr($s, 0, $l[1]));
        } else { $s = implode(' ', array_slice($w, -4)); }
        $s = preg_replace('/^(?:the|a|an|some|our|ein|eine|einen|den|das|el|la|los|las|un|una|le|les|des)\s+/iu', '', trim($s));
        return mb_strlen($s) >= 3 ? mb_substr($s, 0, 80) : '';
    }

    /** Welcher Begriff im Namen/Titel hat die Tierschutz-Prüfung ausgelöst? (leer = keiner) */
    public static function toetend_wort(string $a, array $d): string {
        $t = (string) (SAB::produkte()[$a] ?? '') . ' ' . (string) ($d['items'][$a]['titel'] ?? '');
        return preg_match('/molusqui|antilimac|limacida|cebo\b|veneno|metaldeh|fosfato f[eé]rrico|schneckenkorn|schneckengift|slug\s*(?:pellets?|killer|x\b)|ferramol|matababos|mata\s*(?:babosas|caracoles|limacos)|trampa[^.]{0,40}(?:babosa|caracol|limaco)|insecticida|pesticida|plaguicida|herbicida|raticida|rodenticida|diatom|kieselgur/iu', $t, $m) ? $m[0] : '';
    }

    public static function toetend_asin(string $a, array $d): bool {
        return SAB::toetend((string) (SAB::produkte()[$a] ?? '') . ' ' . (string) ($d['items'][$a]['titel'] ?? ''));
    }

    public static function fav_vorschlag(string $alt, string $altname, array $d, array $trotz, array $fund): array {
        $favs = array_keys(array_filter((array) get_option('sab_marken', []), fn($t) => $t === 'fav'));
        if (!$favs) { return ['fehlt' => 'Noch keine Favoriten markiert (Reiter Übersicht).']; }
        $namen = SAB::produkte(); $items = (array) ($d['items'] ?? []);
        $gruppe = []; foreach (SAB::gruppen() as $liste) { if (in_array($alt, $liste, true)) { $gruppe = array_merge($gruppe, $liste); } }
        $alt_arten = SAB::arten($altname); $alt_w = SAB::woerter($altname);
        if (!$gruppe && $altname === '') { return ['fehlt' => 'Name des alten Produkts unbekannt, bitte selbst eintragen.']; }
        $beste = null;
        foreach ($favs as $a) {
            $x = $items[$a] ?? null;
            if (!$x || $a === $alt) { continue; }
            $x['trotz'] = isset($trotz[$a]);
            $ok = ($x['preis'] ?? '') !== '' && !empty($x['kaufen']) && !empty($x['lieferbar']) && ($x['status'] ?? '') !== 'OUT_OF_STOCK';
            if (!$ok && empty($x['trotz'])) { continue; }
            if (($x['prime'] ?? null) === false) { continue; }
            if (isset($x['sterne']) && $x['sterne'] !== null && (float) $x['sterne'] < 3.9) { continue; }
            $text = ($namen[$a] ?? '') . ' ' . ($x['titel'] ?? '');
            if (SAB::toetend($text)) { continue; }
            $gl = array_intersect($alt_arten, SAB::arten($text)); $wl = array_intersect($alt_w, SAB::woerter($text));
            $passt = ($gruppe && in_array($a, $gruppe, true)) ? 100 : 0;
            $passt += 40 * min(2, count($gl)) + 8 * min(3, count($wl));
            if (!($gruppe && in_array($a, $gruppe, true)) && !$gl && count($wl) < 2) { continue; }
            $sc = SAB::score($x)[0];
            $rang = $passt + $sc + (($x['prime'] ?? null) === true ? 5 : 0) + (isset($x['liefertage']) && $x['liefertage'] !== null && $x['liefertage'] <= 7 ? 5 : 0) + (isset($x['sterne']) && $x['sterne'] !== null && $x['sterne'] >= 4.2 ? 5 : 0);
            if ($beste === null || $rang > $beste[0]) { $beste = [$rang, $a, $x, $sc, $gl, $wl, $gruppe && in_array($a, $gruppe, true)]; }
        }
        if ($beste === null) { return ['fehlt' => 'Kein passender lieferbarer Favorit gefunden.']; }
        [, $a, $x, $sc, $gl, $wl, $ing] = $beste;
        $chips = [];
        $chips[] = $ing ? 'gleiche Produktgruppe' : ($gl ? 'Art: ' . implode(', ', $gl) : 'gemeinsame Wörter: ' . count($wl));
        $chips[] = isset($x['sterne']) && $x['sterne'] !== null ? str_replace('.', ',', (string) $x['sterne']) . ' ★' . (isset($x['anzahl']) ? ' (' . (int) $x['anzahl'] . ')' : '') : 'Bewertung unbekannt';
        $chips[] = isset($x['prime']) && $x['prime'] !== null ? 'Prime' : 'Prime unbekannt';
        $chips[] = isset($x['liefertage']) && $x['liefertage'] !== null ? 'Lieferzeit Ø ' . str_replace('.', ',', (string) round((float) $x['liefertage'], 1)) . ' Tage' : 'Lieferzeit unbekannt';
        $warn = [];
        if (isset($x['liefertage']) && $x['liefertage'] !== null && $x['liefertage'] > 7) { $warn[] = 'Lieferzeit über 7 Tage'; }
        foreach (($fund[$alt] ?? []) as $pid => $f) {
            if (($fund[$a][$pid]['n'] ?? 0) > 0 && $f['n'] + $fund[$a][$pid]['n'] > 2) { $warn[] = 'Auf „' . ($f['titel'] ?: ('Beitrag ' . $pid)) . '“ gäbe es dann mehr als 2 Links zu diesem Produkt'; }
        }
        return ['asin' => $a, 'name' => ($namen[$a] ?? '') ?: SAB::kurzname_aus_titel((string) ($x['titel'] ?? '')), 'score' => $sc, 'chips' => $chips, 'warn' => array_slice($warn, 0, 3)];
    }

    public static function weg_html(array $weg, array $d, array $fund, array $trotz, string $dp): string {
        $h = '<h3>Amazon kennt das Produkt nicht (mehr) (' . count($weg) . ')</h3><p class="description">Je Produkt: wie oft es auf wie vielen Seiten steht, und ein Ersatz aus deinen Favoriten (vom Plugin nach Art, Bewertung, Prime und Lieferzeit gewählt). „Freigeben“ schreibt den Tausch dauerhaft in die Artikel (vorher Sicherung, Rückgängig weiter unten).</p>';
        if (!$weg) { return $h . '<p>Keine.</p>'; }
        usort($weg, fn($a, $b) => array_sum(array_column($fund[$b] ?? [], 'n')) <=> array_sum(array_column($fund[$a] ?? [], 'n')));
        $claude = SAB::claude_empfehlungen(); $namen = SAB::produkte();
        $h .= '<table class="widefat striped sab-sort2"><thead><tr><th>Produkt</th><th>Vorkommen</th><th>Ersatz und Freigabe</th></tr></thead><tbody>';
        foreach ($weg as $asin) {
            $f = $fund[$asin] ?? []; $n = (int) array_sum(array_column($f, 'n')); $fest = (int) array_sum(array_column($f, 'fest'));
            $name = SAB::anzeige_name($asin, $d, $fund);
            $li = '';
            foreach ($f as $pid => $x) { $li .= '<li><a href="' . esc_url((string) get_permalink($pid)) . '">' . esc_html($x['titel'] ?: ('Beitrag ' . $pid)) . '</a> (' . (int) $x['n'] . '×' . (!empty($x['fest']) ? ', ' . (int) $x['fest'] . ' fest' : '') . ')</li>'; }
            $liste = !$f ? '–' : (count($f) <= 5 ? '<ul style="margin:4px 0 0">' . $li . '</ul>' : '<details><summary>Seiten anzeigen (' . count($f) . ')</summary><ul style="margin:4px 0 0">' . $li . '</ul></details>');
            $v = self::fav_vorschlag($asin, $name, $d, $trotz, $fund);
            $c = $claude[$asin] ?? null;
            if ($c && self::toetend_asin((string) $c[0], $d)) { $c = null; }
            $vorbelegt = $c ? $c[0] : ($v['asin'] ?? '');
            $vname = $c ? (($namen[$c[0]] ?? '') ?: SAB::kurzname_aus_titel((string) ($d['items'][$c[0]]['titel'] ?? ''))) : ($v['name'] ?? '');
            $z = '<td>';
            if (!empty($v['asin'])) {
                $nx = $d['items'][$v['asin']] ?? [];
                $z .= '<strong>Vorschlag aus Favoriten:</strong> ' . (!empty($nx['bilder'][0]) ? '<img src="' . esc_url($nx['bilder'][0]) . '" alt="" style="width:36px;height:36px;object-fit:contain;vertical-align:middle;margin-right:4px">' : '')
                    . '<a href="' . esc_url($dp . $v['asin']) . '" target="_blank" rel="noopener"><code>' . esc_html($v['asin']) . '</code></a> ' . esc_html($v['name']) . '<br><small>Score ' . (int) $v['score'] . ' &middot; ' . esc_html(implode(' · ', $v['chips'])) . '</small>';
                foreach ($v['warn'] as $w) { $z .= '<br><small style="color:#a00">' . esc_html($w) . '</small>'; }
            } else { $z .= '<strong>' . esc_html($v['fehlt'] ?? 'Kein Vorschlag.') . '</strong>'; }
            if ($c) { $z .= '<br><strong>Empfehlung von Claude:</strong> <code>' . esc_html($c[0]) . '</code> ' . esc_html($c[1]); }
            $z .= '<form method="post" style="margin-top:6px">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="problem"><input type="hidden" name="sab_form" value="tausch_fest"><input type="hidden" name="sab_alt" value="' . esc_attr($asin) . '">'
                . '<label>Neue ASIN: <input type="text" name="sab_neu" size="12" maxlength="10" placeholder="B0…" value="' . esc_attr($vorbelegt) . '"></label> '
                . '<label>Name im Artikel: <input type="text" name="sab_name" class="regular-text" style="max-width:240px" value="' . esc_attr($vname) . '"></label> '
                . '<button class="button button-primary">Freigeben und in ' . count($f) . ' Artikel schreiben</button></form></td>';
            $h .= '<tr><td><a href="' . esc_url($dp . $asin) . '" target="_blank" rel="noopener"><code>' . esc_html($asin) . '</code></a><br><strong>' . ($name !== '' ? esc_html($name) : '<em>Name unbekannt</em>') . '</strong></td>'
                . '<td><strong>' . $n . '×</strong> auf <strong>' . count($f) . '</strong> Seite' . (count($f) === 1 ? '' : 'n') . ($fest ? '<br><small style="color:#a00">' . $fest . ' davon feste Links (Tausch ersetzt die ASIN im Text; Kurzlinks erst im Reiter „Umbau“)</small>' : '') . $liste . '</td>' . $z . '</tr>';
        }
        $h .= '</tbody></table>' . self::tabellenhilfe();
        $h .= '<details style="margin:10px 0"><summary>Empfehlungen von Claude eintragen</summary><form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="problem"><input type="hidden" name="sab_form" value="claude_empf">'
            . '<p class="description">Pro Zeile: <code>ALTE-ASIN | NEUE-ASIN | Begründung</code>. Die neue ASIN wird dann beim Produkt vorbelegt.</p><textarea name="sab_claude_empf" rows="4" class="large-text code">' . esc_textarea((string) get_option('sab_claude_empf', '')) . '</textarea><p><button class="button">Speichern</button></p></form></details>';
        return $h;
    }

    /** Fragt Amazon für eine einzige ASIN ab und gibt Code und rohe Antwort zurück (ohne Zugangsdaten): zeigt, warum ein Produkt „nicht bekannt“ ist. */
    public static function asin_rohantwort(string $eingabe): string {
        $liste = array_slice(array_filter(array_map([__CLASS__, 'asin'], preg_split('/[\s,;]+/', $eingabe))), 0, 10); $asin = implode(', ', $liste);
        $land = SAB::land(''); $mp = SAB::LAENDER[$land][0] ?? ''; $token = SAB::token($land); $tag = SAB::tag($land);
        if (!$token || !$tag) { return SAB::zugang_fehler($land, (bool) $token) ?: 'Zugangsdaten oder Partner-ID fehlen.'; }
        $r = SAB::api_post([
            'timeout' => 15,
            'headers' => ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json', 'x-marketplace' => $mp],
            'body'    => wp_json_encode(['itemIds' => array_values($liste), 'itemIdType' => 'ASIN', 'marketplace' => $mp, 'partnerTag' => $tag, 'resources' => ['images.primary.large', 'images.variants.large', 'itemInfo.title', 'offersV2.listings.availability', 'offersV2.listings.price', 'offersV2.listings.isBuyBoxWinner', 'offersV2.listings.merchantInfo', 'offersV2.listings.dealDetails', 'offersV2.listings.type', 'browseNodeInfo.browseNodes', 'browseNodeInfo.websiteSalesRank']]),
        ]);
        if (is_wp_error($r)) { return 'Netzfehler: ' . $r->get_error_message(); }
        return 'Antwort von Amazon für ' . $asin . ' (Code ' . wp_remote_retrieve_response_code($r) . '): ' . mb_substr((string) wp_remote_retrieve_body($r), 0, 4000);
    }

    public static function asin_diag_html(): string {
        return '<hr style="margin:2em 0"><h3>Eine ASIN bei Amazon nachfragen</h3><form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="problem"><input type="hidden" name="sab_form" value="asin_diag">'
            . '<p class="description">Zeigt die rohe Antwort der Schnittstelle, zum Beispiel für ein Buch, das als „Amazon kennt das Produkt nicht“ gilt.</p>'
            . '<p><input type="text" name="sab_diag_asin" size="40" maxlength="130" placeholder="ASIN (mehrere mit Komma)"> <button class="button">Rohantwort zeigen</button></p></form>';
    }

    public static function problem_html(): string {
        $land = SAB::land('');
        $d = SAB::uebersicht_daten($land, !empty($_POST['sab_neu']));
        $namen = SAB::produkte();
        $h = self::bildfehler_html() . self::name_offen_html() . '<h2>Problemprodukte (' . esc_html($land) . ')</h2>'
           . (get_option('sab_uebersicht_teilfehler', '') !== '' ? '<div class="notice notice-warning inline"><p><strong>Beim letzten Abruf gab es Fehler (einige Produkte fehlen deshalb):</strong> ' . esc_html((string) get_option('sab_uebersicht_teilfehler', '')) . '</p></div>' : '')
           . ((array) get_option('sab_ungueltige_asins', []) ? '<div class="notice notice-info inline"><p>Von Amazon als ungültig abgewiesen: <code>' . esc_html(implode(', ', (array) get_option('sab_ungueltige_asins', []))) . '</code></p></div>' : '')
           . '<p class="description">Stand höchstens 1 Stunde alt. Gezählt werden die Produkte, die per Plugin-Platzhalter (<code>[amz_…]</code>, <code>[aawp]</code>) eingebunden sind, samt allen Stellen in Artikeln dieser Webseite, auch feste Links.</p>'
           . '<form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="problem"><p><button class="button" name="sab_neu" value="1">Neu laden</button></p></form>';
        $h .= self::stand_hinweis($d);
        if (!empty($d['fehler'])) { return $h . '<div class="notice notice-error inline"><p>' . esc_html($d['fehler']) . '</p></div>'; }
        $weg = []; $nv = []; $uk = []; $wa = []; $trotz = (array) get_option('sab_trotz', []);
        foreach (SAB::alle_asins() as $asin) {
            $x = $d['items'][$asin] ?? null;
            if (!$x) { if (SAB::amazon_unbekannt((string) $asin, (array) $d)) { $weg[] = $asin; } continue; }   // fehlt es nur im Zwischenspeicher (frisch getauscht), ist es nicht „unbekannt“
            if (isset(((array) get_option('sab_trotz', []))[$asin])) { continue; }  // von dir als lieferbar bestätigt
            if (($x['preis'] ?? '') === '' && (($x['rang'] ?? null) === null || $x['rang'] > 300000)) { $wa[] = $asin; continue; }   // kein Preis und kein (oder ein sehr schlechter) Rang: wahrscheinlich nicht mehr kaufbar
            if (SAB::unklar($x)) { $uk[] = $asin; } elseif (empty($x['lieferbar']) || ($x['status'] ?? '') === 'OUT_OF_STOCK') { $nv[] = $asin; }
        }
        $favs = array_keys(array_filter((array) get_option('sab_marken', []), fn($t) => $t === 'fav'));
        // Priorität 1 zusätzlich: Prime-Status trotz Messung unklar (meist nicht mehr oder gerade nicht verfügbar); Priorität 2: Status klar, aber sehr schlechter Score
        $p1x = []; $p2x = []; $grund2 = []; $vorher = array_merge($weg, $nv, $uk, $wa);
        foreach ((array) ($d['items'] ?? []) as $a_ => $x_) {
            $a_ = (string) $a_; if (in_array($a_, $vorher, true) || isset($trotz[$a_])) { continue; }
            if (array_key_exists('manuell_stand', $x_) && ($x_['prime'] ?? null) === null && (($x_['preis'] ?? '') === '' || ($x_['kaufen'] ?? null) === false)) { $p1x[] = $a_; continue; }   // „Prime unklar“ allein ist nur ein Hinweis (Shogen 27.10.): nur mit fehlendem Preis oder ohne Buy Box ein Problem
            $gr_ = [];
            if (SAB::score($x_)[0] < 35) { $gr_[] = 'sehr schlechter Score (' . SAB::score($x_)[0] . ')'; }
            if (isset($x_['liefertage']) && $x_['liefertage'] !== null && (float) $x_['liefertage'] > 14) { $gr_[] = 'Lieferzeit ' . round((float) $x_['liefertage']) . ' Tage'; }
            if (isset($x_['sterne']) && $x_['sterne'] !== null && (float) $x_['sterne'] < 3.5) { $gr_[] = 'nur ' . str_replace('.', ',', (string) $x_['sterne']) . ' Sterne'; }
            if ($gr_) { $p2x[] = $a_; $grund2[$a_] = implode(', ', $gr_); }
        }
        $fund = SAB::fundstellen(array_merge($weg, $nv, $uk, $wa, $favs, $p1x, $p2x));
        $empf = [];
        foreach (array_merge($weg, $wa, $nv, $uk, $p1x, $p2x) as $a) { $e = self::empfehlung($a, (array) ($d['items'] ?? []), $trotz); if ($e) { $empf[$a] = $e; } }
        $dp = 'https://' . SAB::LAENDER[$land][0] . '/dp/';
        $tabelle = function (array $asins, string $leer, bool $tausch = false) use ($fund, $namen, $dp, $d, $empf): string {
            if (!$asins) { return '<p>' . esc_html($leer) . '</p>'; }
            usort($asins, fn($a, $b) => array_sum(array_column($fund[$b] ?? [], 'n')) <=> array_sum(array_column($fund[$a] ?? [], 'n')));
            $t = '<table class="widefat striped sab-sort2"><thead><tr><th>ASIN / Name</th><th>Stellen gesamt</th><th>Artikel (Anzahl im Artikel)</th>' . ($tausch ? '<th>Empfehlung (hoher Score, gleiche Gruppe/Kategorie)</th><th>Austauschen gegen (neue ASIN)</th>' : '') . '</tr></thead><tbody>';
            foreach ($asins as $asin) {
                $f = $fund[$asin] ?? [];
                $titel = SAB::anzeige_name($asin, (array) $d, $fund);
                $li = '';
                foreach ($f as $pid => $x) { $li .= '<li><a href="' . esc_url((string) get_permalink($pid)) . '">' . esc_html($x['titel'] ?: ('Beitrag ' . $pid)) . '</a>: ' . (int) $x['n'] . '×' . (!empty($x['fest']) ? ' <span style="color:#a00">(davon ' . (int) $x['fest'] . ' feste Links, noch kein Platzhalter)</span>' : '') . '</li>'; }
                $t .= '<tr><td><a href="' . esc_url($dp . $asin) . '" target="_blank" rel="noopener"><code>' . esc_html($asin) . '</code></a><br><strong>' . esc_html($titel) . '</strong></td>'
                    . '<td>' . (int) array_sum(array_column($f, 'n')) . (array_sum(array_column($f, 'fest')) ? '<br><small style="color:#a00">' . (int) array_sum(array_column($f, 'fest')) . ' davon feste Links: erst im Reiter „Umbau“ umwandeln</small>' : '') . '</td><td>' . ($li ? '<ul style="margin:0">' . $li . '</ul>' : '–') . '</td>'
                    . ($tausch ? '<td>' . (isset($empf[$asin]) ? '<a href="' . esc_url($dp . $empf[$asin][0]) . '" target="_blank" rel="noopener"><code>' . esc_html($empf[$asin][0]) . '</code></a> ' . esc_html($empf[$asin][2]) . '<br><small>Score ' . (int) $empf[$asin][1] . '</small><br><label><input type="checkbox" name="sab_empf[' . esc_attr($asin) . ']" value="' . esc_attr($empf[$asin][0]) . '"> Empfehlung übernehmen</label>' : '–') . '</td>'
                        . '<td><input type="text" name="sab_neu_asin[' . esc_attr($asin) . ']" size="12" maxlength="10" placeholder="B0…"></td>' : '') . '</tr>';
            }
            return $t . '</tbody></table>' . self::tabellenhilfe();
        };
        $faelle = [];
        foreach ($weg as $a) { $faelle[$a] = 'Amazon kennt das Produkt nicht mehr'; }
        foreach ($wa as $a) { $faelle[$a] = 'Kein Preis und kein brauchbarer Rang'; }
        foreach ($nv as $a) { $faelle[$a] = 'Nicht lieferbar'; }
        foreach ($p1x as $a) { $faelle[$a] = 'Priorität 1: Prime-Status unklar, vermutlich nicht verfügbar'; }
        foreach ($p2x as $a) { $faelle[$a] = 'Priorität 2: ' . ($grund2[$a] ?? 'schwach'); }
        $gew = function ($a) use ($fund, $d, $p2x) { $n = array_sum(array_column($fund[$a] ?? [], 'n')); return in_array($a, $p2x, true) ? self::tausch_dringlichkeit((array) $d['items'][$a], SAB::score((array) $d['items'][$a])[0], SAB::braucht_bild((string) $a)) * $n : 1000000 + $n; };
        uksort($faelle, fn($a, $b) => $gew($b) <=> $gew($a));
        $h .= self::doppel_html((array) $d) . '<hr style="margin:2em 0">' . self::weg_html($weg, (array) $d, $fund, $trotz, $dp) . '<hr style="margin:2em 0">' . '<p class="description">Der alte Tausch-Assistent ist durch die Austausch-Ansicht ersetzt (dieselbe wie im Reiter „Austausch“):</p>' . self::austausch_html() . '<hr style="margin:2em 0"><h3>Alle Problemprodukte als Liste</h3>';
        $h .= '<form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="problem"><input type="hidden" name="sab_form" value="tausch_neu">'
;
        $h .= '<h3 style="margin-top:2em">Wahrscheinlich austauschen: kein Preis und kein Verkaufsrang (' . count($wa) . ')</h3><p class="description">Diese Produkte haben weder Preis noch einen brauchbaren Rang (leer oder schlechter als Platz 300.000). Erfahrungsgemäß sind sie bei Amazon nicht mehr kaufbar. Rechts steht, wenn möglich, ein Ersatz mit hohem Score. Bitte vor dem Austausch kurz auf Amazon nachsehen.</p>' . $tabelle($wa, 'Keine.', true);
        $h .= '<h3 style="margin-top:2em">Nicht verfügbar / nicht auf Lager (' . count($nv) . ')</h3>' . $tabelle($nv, 'Keine.', true);
        $h .= '<h3 style="margin-top:2em">Unklar: Amazon meldet „nicht auf Lager“, aber ohne Preis und Verkäufer (' . count($uk) . ')</h3><p class="description">Hier stimmt die Schnittstelle oft nicht mit der Amazon-Seite überein (Beispiel: auf Amazon lieferbar, in der Schnittstelle „No disponible“). Bitte auf Amazon selbst nachsehen. Das Plugin zeigt diese Produkte weiter.</p>' . $tabelle($uk, 'Keine.', true);
        $h .= '<p><button class="button button-primary">Austauschen</button></p></form>';
        return $h;
    }

    /** Textfeld-Inhalt zurück in Rohtext: 【LINK】 => Link, ⟦n⟧ => ursprüngliches Tag; sonst nichts Fremdes (Eingetipptes < > wird entfernt). Null bei unbekanntem Platzhalter oder wenn der Link nicht genau einmal vorkommt. */
    public static function satz_roh(string $neu, array $sm): ?string {
        if (substr_count($neu, '【LINK】') !== 1 || mb_strlen($neu) > 1500) { return null; }
        $teile = preg_split('/(【LINK】|⟦\d+⟧)/u', $neu, -1, PREG_SPLIT_DELIM_CAPTURE); $o = '';
        foreach ($teile as $t) {
            if ($t === '【LINK】') { $o .= $sm['link']; }
            elseif (preg_match('/^⟦(\d+)⟧$/u', $t, $m)) { $i = (int) $m[1] - 1; if (!isset($sm['tags'][$i])) { return null; } $o .= $sm['tags'][$i]; }
            else { $o .= htmlspecialchars(strip_tags($t), ENT_NOQUOTES, 'UTF-8', false); }
        }
        return $o;
    }

    /** eBay-Suchlink als Ausweichlink hinter jeden Textlink des Produkts setzen (nur dort, wo noch keiner steht). Null, wenn nichts zu tun ist. */
    public static function ebay_hinter_textlink(string $c, string $alt, string $term, string $host): ?string {
        $term = trim(str_replace(['"', '[', ']'], '', $term)); if ($term === '') { return null; }
        $ins = ' [amz_ebay asin="' . $alt . '" suche="' . $term . '" host="' . $host . '"]oder bei eBay[/amz_ebay]';
        $st = SAB::satz_stellen($c, $alt); $n = 0;
        for ($k = count($st) - 1; $k >= 0; $k--) {
            $e = $st[$k]['linkende'];
            if (preg_match('/^\s*\[amz_ebay\b/', substr($c, $e, 40))) { continue; }
            $c = substr($c, 0, $e) . $ins . substr($c, $e); $n++;
        }
        return $n ? $c : null;
    }

    /** „oder bei eBay“ hinter die Textlinks des Produkts setzen (mit Sicherung, Rückgängig und Kontrollliste). */
    public static function ebay_einfuegen(string $alt, string $term): string {
        global $wpdb;
        if (!isset($wpdb) || strlen($alt) !== 10 || $term === '') { return 'eBay-Link nicht eingefügt: Suchbegriff fehlt.'; }
        $rows = $wpdb->get_results($wpdb->prepare("SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','future') AND post_type IN ('post','page') AND post_content LIKE %s", '%' . $wpdb->esc_like($alt) . '%'), ARRAY_A);
        $log = (array) get_option('sab_tausch_log', []); $id = (string) time() . substr(md5($alt . 'ebay'), 0, 4); $posts = []; $stellen = []; $host = SAB::ebay_host(SAB::land(''));
        foreach ((array) $rows as $r) {
            $pid = (int) $r['ID']; $c = (string) $r['post_content']; $nc = self::ebay_hinter_textlink($c, $alt, $term, $host);
            if ($nc === null) { continue; }
            update_post_meta($pid, '_sab_tausch_' . $id, wp_slash($c));
            wp_update_post(['ID' => $pid, 'post_content' => wp_slash($nc)]);
            $posts[$pid] = md5($nc); $stellen[] = ['pid' => $pid, 'titel' => (string) $r['post_title'], 'satz' => '', 'n' => substr_count($nc, '[amz_ebay asin="' . $alt . '"')];
        }
        if (!$posts) { return 'Kein eBay-Link eingefügt: keine Textlinks gefunden oder dort steht schon einer.'; }
        $log[$id] = ['ts' => time(), 'alt' => $alt, 'neu' => $alt, 'name' => 'eBay-Link', 'posts' => $posts, 'hinweise' => []];
        update_option('sab_tausch_log', array_slice($log, -50, null, true), false);
        $kk = (array) get_option('sab_kontrolle', []); $kk[$id] = ['ts' => time(), 'alt' => $alt, 'neu' => $alt, 'stellen' => $stellen]; update_option('sab_kontrolle', array_slice($kk, -20, null, true), false);
        return '„oder bei eBay“ in ' . count($posts) . ' Artikel(n) eingefügt (Suche: ' . $term . '). Siehe Kontrollliste oben.';
    }

    /** Kontrollliste nach einem Tausch: Stellen zum Ansehen im Frontend (Sprung per ?sab_zeige), bei ein bis zwei Stellen mit dem Satz; „Bestätigt“ blendet aus. */
    public static function kontrolle_html(string $tab): string {
        $kk = (array) get_option('sab_kontrolle', []); if (!$kk) { return ''; }
        $h = '<div class="notice notice-success" style="padding:10px 14px"><p><strong>Getauscht, bitte kontrollieren:</strong> Klick auf „Stelle ansehen“ öffnet den Artikel und springt zum Link (rot markiert). Fehlt dort der Link, meldet die Seite oben „Im sichtbaren Text steht … nicht“.</p>';
        foreach (array_reverse($kk, true) as $id => $e) {
            $st = (array) ($e['stellen'] ?? []); $neu = (string) $e['neu'];
            $h .= '<div style="border-top:1px solid #c3e6cb;padding:8px 0"><strong><code>' . esc_html($e['alt']) . '</code> &rarr; <code>' . esc_html($neu) . '</code></strong> <small>(' . count($st) . ' Artikel, ' . esc_html(wp_date('d.m. H:i', (int) $e['ts'])) . ')</small>';
            foreach (array_slice($st, 0, 12) as $x) {
                $url = add_query_arg('sab_zeige', $neu, (string) get_permalink((int) $x['pid']));
                $h .= '<div style="margin:6px 0 0">' . ($x['satz'] !== '' && count($st) <= 2 ? '<div style="background:#fff;border:1px solid #c3e6cb;border-radius:6px;padding:6px 10px;margin:0 0 4px;max-width:760px">' . esc_html($x['satz']) . '<br><small style="color:#555">【…】 = Link mit diesem Text</small></div>' : '')
                    . esc_html($x['titel']) . ' <small>(' . (int) $x['n'] . '×)</small>';
                $ords = array_slice(array_values(array_map('intval', (array) ($x['ords'] ?? []))) ?: range(1, max(1, min(8, (int) $x['n']))), 0, 8); $nst = count($ords);
                foreach ($ords as $k0 => $k) {
                    $lab = $nst > 1 ? 'Stelle ' . ($k0 + 1) . ' ' : '';
                    $h .= ' <span style="display:inline-block;margin:2px 6px 2px 0"><a class="button button-small" href="' . esc_url(add_query_arg('sab_nr', $k, $url)) . '" target="_blank" rel="noopener">' . esc_html($lab) . 'ansehen ↗</a> <a class="button button-small" href="' . esc_url(admin_url('post.php?post=' . (int) $x['pid'] . '&action=edit&sab_zeige=' . rawurlencode($neu) . '&sab_nr=' . $k)) . '" target="_blank" rel="noopener">' . esc_html($lab) . 'bearbeiten ↗</a></span>';
                }
                $h .= '</div>';
            }
            if (count($st) > 12) { $h .= '<p class="description">… und ' . (count($st) - 12) . ' weitere Artikel.</p>'; }
            $h .= '<form method="post" style="margin:8px 0 0">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="' . esc_attr($tab) . '"><input type="hidden" name="sab_form" value="kontrolle_ok"><input type="hidden" name="sab_id" value="' . esc_attr((string) $id) . '"><button class="button button-primary">Kontrolliert, in Ordnung</button> <button class="button" name="sab_form" value="kontrolle_zurueck" style="color:#b32d2e;border-color:#b32d2e" title="Stellt die Artikel auf den Stand vor dem Tausch zurück (nur wenn sie seitdem nicht geändert wurden)">Nicht in Ordnung, rückgängig machen</button></form></div>';
        }
        return $h . '</div>';
    }

    /** Prüft nach einer Satzänderung, ob alle Links noch heil sind. Leer = in Ordnung, sonst der Grund. */
    public static function link_pruefung(string $vorher, string $nachher, string $alt, string $neu): string {
        $b = fn($t) => [substr_count($t, '<a '), substr_count($t, '</a>'), substr_count($t, '[amz_link'), substr_count($t, '[/amz_link]')];
        if ($b($vorher) !== $b($nachher)) { return 'Zahl der Links hat sich geändert'; }
        if (substr_count($nachher, $neu) < substr_count($vorher, $alt)) { return 'neue ASIN steht seltener im Artikel als die alte'; }
        $sms = SAB::satz_stellen($nachher, $neu); $sos = SAB::satz_stellen($vorher, $alt);
        if (count($sms) < count($sos)) { return 'im Satz ist kein Textlink mehr zu erkennen'; }
        foreach ($sos as $k => $so) { if (($sms[$k]['linktext'] ?? null) !== $so['linktext']) { return 'der Linktext hat sich geändert'; } }
        foreach ($sms as $sm) {
        $l = $sm['link'];
        $ok = stripos($l, '<a ') === 0 ? (bool) preg_match('#^<a\b[^>]*\bhref\s*=\s*["\']https?://[^"\']+["\'][^>]*>.*</a>$#is', $l) : (bool) preg_match('#^\[amz_link\b[^\]]*\basin\s*=\s*["\']?' . preg_quote($neu, '#') . '#i', $l);
        if (!$ok) { return 'der Link hat keine gültige Adresse'; }
        }
        return '';
    }

    public static function tausch_festschreiben(string $alt, string $neu, string $neuer_name, array $alte_namen): array {
        global $wpdb;
        if (!isset($wpdb) || strlen($alt) !== 10 || strlen($neu) !== 10 || $alt === $neu) { return [0, 0, 'Ungültige Angabe.', [], []]; }
        $rows = $wpdb->get_results($wpdb->prepare("SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','future') AND post_type IN ('post','page') AND post_content LIKE %s", '%' . $wpdb->esc_like($alt) . '%'), ARRAY_A);
        $log = (array) get_option('sab_tausch_log', []); $id = (string) (time()) . substr(md5($alt . $neu), 0, 4); $posts = []; $stellen = []; $kurz = 0; $doppel = []; $hinweise = [];
        foreach ((array) $rows as $r) {
            $pid = (int) $r['ID']; $c = (string) $r['post_content'];
            $c_arb = $c; $hw0 = [];
            if (SAB::$satz_aend) {   // Sätze anpassen: nur wenn sie im Artikel noch genau so stehen wie angezeigt
                $ers = []; $benutzt = [];
                foreach (SAB::satz_stellen($c, $alt) as $sm) {
                    foreach (SAB::$satz_aend as $pi => $paar) {
                        if (isset($benutzt[$pi]) || $sm['maske'] !== $paar[0]) { continue; }
                        $roh = self::satz_roh($paar[1], $sm);
                        if ($roh !== null) { $ers[] = [$sm, $roh]; $benutzt[$pi] = 1; }
                        break;
                    }
                }
                usort($ers, fn($p1, $p2) => $p2[0]['start'] <=> $p1[0]['start']);
                foreach ($ers as [$sm, $roh]) { $c_arb = substr($c_arb, 0, $sm['start']) . $roh . substr($c_arb, $sm['ende']); $hw0[] = 'Satz angepasst'; }
            }
            [$c1, $nk1, $hw] = SAB::tausch_kurzlinks($c_arb, $alt, $neu, $neuer_name); $hw = array_merge($hw0, $hw);   // Kurzlinks derselben Spalte mitnehmen, sonst zeigt der Textlink aufs alte Produkt
            [$neu_c, $n] = SAB::tausch_text($c1, $alt, $neu, $alte_namen, $neuer_name); $n += $nk1;
            if ($n === 0 || $neu_c === $c) { continue; }
            if ($hw0 && ($pf = self::link_pruefung($c, $neu_c, $alt, $neu)) !== '') {   // Satz geändert: danach muss genau derselbe funktionierende Link im Satz stehen, sonst bleibt der Artikel unberührt
                $hinweise[] = ($r['post_title'] ?? ('Beitrag ' . $pid)) . ': NICHT getauscht, Linkprüfung fehlgeschlagen (' . $pf . '). Der Artikel ist unverändert.'; continue;
            }
            if (SAB::doppel_neu($c, $neu_c, $neu)) { $doppel[] = (string) ($r['post_title'] ?? ('Beitrag ' . $pid)); continue; }   // Schutz: kein Produkt doppelt nebeneinander oder zu nah
            update_post_meta($pid, '_sab_tausch_' . $id, wp_slash($c));
            wp_update_post(['ID' => $pid, 'post_content' => wp_slash($neu_c)]);
            $posts[$pid] = md5($neu_c);
            $sj0 = SAB::satz_mit_link($neu_c, $neu); $stellen[] = ['pid' => $pid, 'titel' => (string) ($r['post_title'] ?? ('Beitrag ' . $pid)), 'satz' => $sj0 ? mb_substr(str_replace('【LINK】', '【' . $sj0['linktext'] . '】', $sj0['maske']), 0, 300) : '', 'n' => count(SAB::stellen_gruppen($neu_c, $neu)), 'ords' => SAB::stellen_gruppen($neu_c, $neu)];
            foreach ($hw as $w) { $hinweise[] = ($r['post_title'] ?? ('Beitrag ' . $pid)) . ': ' . $w; }
            if ($hw0) { foreach (SAB::satz_stellen($neu_c, $neu) as $sj) { $hinweise[] = 'Satz jetzt: ' . mb_substr(str_replace('【LINK】', '[Link „' . $sj['linktext'] . '“]', $sj['maske']), 0, 260); } }
            $kurz += preg_match_all('#amzn\.to|amzn\.eu|a\.co/|link\.amazon/#i', $neu_c);
        }
        if ($neuer_name !== '' && !isset(SAB::produkte()[$neu])) { update_option('sab_produkte', trim((string) get_option('sab_produkte', '')) . "\n" . $neu . ' | ' . $neuer_name, false); }
        if ($stellen) { $kk = (array) get_option('sab_kontrolle', []); $kk[$id] = ['ts' => time(), 'alt' => $alt, 'neu' => $neu, 'stellen' => $stellen]; update_option('sab_kontrolle', array_slice($kk, -20, null, true), false); }
        $log[$id] = ['ts' => time(), 'alt' => $alt, 'neu' => $neu, 'name' => $neuer_name, 'posts' => $posts, 'hinweise' => array_slice($hinweise, 0, 6)];
        update_option('sab_tausch_log', array_slice($log, -50, null, true), false);
        delete_transient('sab_alle_asins'); delete_transient('sab_luecke_' . SAB::land(''));   // die neue ASIN beim nächsten Aufruf der Übersicht neu abfragen
        return [count($posts), $kurz, '', $doppel, $hinweise];
    }

    /** Macht einen festgeschriebenen Austausch rückgängig (nur Artikel, die seitdem nicht von Hand geändert wurden). @return array{0:int,1:int} [zurückgesetzt, übersprungen] */
    public static function tausch_zurueck(string $id): array {
        $log = (array) get_option('sab_tausch_log', []); $e = $log[$id] ?? null; $ok = 0; $skip = 0;
        if (!$e) { return [0, 0]; }
        foreach ((array) $e['posts'] as $pid => $hash) {
            $post = get_post((int) $pid); $alt = get_post_meta((int) $pid, '_sab_tausch_' . $id, true);
            if (!$post || $alt === '' || md5((string) $post->post_content) !== $hash) { $skip++; continue; }
            wp_update_post(['ID' => (int) $pid, 'post_content' => wp_slash((string) $alt)]);
            delete_post_meta((int) $pid, '_sab_tausch_' . $id); $ok++;
        }
        unset($log[$id]); update_option('sab_tausch_log', $log, false); delete_transient('sab_alle_asins');
        return [$ok, $skip];
    }

    /** Fenster oben im Reiter „Ausfälle und Wartung“: je Problemprodukt ein Vorschlag, per Klick freigeben. */
    public static function assistent_html(array $faelle, array $d, array $empf, array $fund, string $dp): string {
        $namen = SAB::produkte(); $skip = (array) get_option('sab_tausch_skip', []); $log = (array) get_option('sab_tausch_log', []);
        $h = '<h3>Tausch-Assistent</h3><p class="description">Für jedes Produkt, das Amazon nicht mehr kennt oder das nicht lieferbar ist, steht hier ein Vorschlag. „Freigeben“ schreibt den Austausch dauerhaft in die Artikel (ASIN, Link und Name). Vorher wird jeder Artikel gesichert, „Rückgängig“ unten stellt ihn wieder her. Kurzlinks (amzn.to) ohne ASIN bleiben erst unverändert, die wandelt der Reiter „Umbau“ um.</p>';
        $n = 0; $style = 'border:1px solid #c3c4c7;border-radius:8px;background:#fff;padding:10px 14px;margin:0 0 10px;max-width:980px;display:flex;gap:16px;flex-wrap:wrap';
        foreach ($faelle as $alt => $grund) {
            if (isset($skip[$alt])) { continue; }
            $f = $fund[$alt] ?? []; if (!$f) { continue; }
            $x = $d['items'][$alt] ?? null; $e = $empf[$alt] ?? null; $n++;
            $kn = ''; if (!$x) { $pid = (int) array_key_first($f); $post = get_post($pid); $kn = $post ? SAB::kontext_titel((string) $post->post_content, $alt) : ''; }
            $altname = ($namen[$alt] ?? '') ?: ($x['titel'] ?? '') ?: $kn ?: SAB::anzeige_name($alt, $d, $fund);
            $li = ''; foreach (array_slice($f, 0, 6, true) as $pid => $a) { $li .= '<li>' . esc_html($a['titel'] ?: ('Beitrag ' . $pid)) . ' (' . (int) $a['n'] . '×)</li>'; }
            $h .= '<form method="post" style="' . $style . '">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="problem"><input type="hidden" name="sab_form" value="tausch_fest"><input type="hidden" name="sab_alt" value="' . esc_attr($alt) . '">'
               . '<div style="flex:1 1 300px"><strong style="color:#a00">' . esc_html($grund) . '</strong><br><a href="' . esc_url($dp . $alt) . '" target="_blank" rel="noopener"><code>' . esc_html($alt) . '</code></a> ' . esc_html($altname) . ($kn !== '' && !$x ? '<br><small>Name laut Artikel: „' . esc_html($kn) . '“</small>' : '') . '<ul style="margin:6px 0 0;font-size:12px">' . $li . (count($f) > 6 ? '<li>… und ' . (count($f) - 6) . ' weitere</li>' : '') . '</ul></div>'
               . '<div style="flex:1 1 320px">';
            if ($e) {
                $nx = $d['items'][$e[0]] ?? [];
                $vorschlag = ($namen[$e[0]] ?? '') ?: $e[2];
                $h .= '<strong>Vorschlag:</strong> ' . (!empty($nx['bilder'][0]) ? '<img src="' . esc_url($nx['bilder'][0]) . '" alt="" style="width:40px;height:40px;object-fit:contain;vertical-align:middle;margin-right:6px">' : '') . '<a href="' . esc_url($dp . $e[0]) . '" target="_blank" rel="noopener"><code>' . esc_html($e[0]) . '</code></a><br><small>Score ' . (int) $e[1] . ' &middot; ' . esc_html((string) ($nx['preis'] ?? '')) . '</small>'
                    . '<input type="hidden" name="sab_neu" value="' . esc_attr($e[0]) . '"><br><label>Name im Artikel: <input type="text" name="sab_name" value="' . esc_attr($vorschlag) . '" class="regular-text" style="max-width:260px"></label>';
            } else {
                $h .= '<strong>Kein Ersatz in der Gruppe gefunden.</strong><br><label>Neue ASIN: <input type="text" name="sab_neu" size="12" maxlength="10" placeholder="B0…"></label><br><label>Name im Artikel: <input type="text" name="sab_name" class="regular-text" style="max-width:260px"></label>';
            }
            $h .= '<p style="margin:8px 0 0"><button class="button button-primary">Freigeben und in ' . count($f) . ' Artikel schreiben</button> <button class="button" name="sab_zurueckstellen" value="1">Zurückstellen</button></p></div></form>';
            if ($n >= 10) { $h .= '<p class="description">Weitere Vorschläge erscheinen, sobald diese erledigt sind.</p>'; break; }
        }
        if ($n === 0) { $h .= '<p>Keine offenen Vorschläge.</p>'; }
        if ($log) {
            $h .= '<h4>Zuletzt festgeschrieben</h4><ul>';
            foreach (array_reverse($log, true) as $id => $e) {
                $h .= '<li><form method="post" style="display:inline">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="problem"><input type="hidden" name="sab_form" value="tausch_zurueck"><input type="hidden" name="sab_id" value="' . esc_attr((string) $id) . '">'
                    . esc_html(gmdate('d.m. H:i', (int) $e['ts'])) . ': <code>' . esc_html($e['alt']) . '</code> &rarr; <code>' . esc_html($e['neu']) . '</code> in ' . count((array) $e['posts']) . ' Artikeln <button class="button button-small">Rückgängig</button></form>' . (!empty($e['hinweise']) ? '<br><small style="color:#8a5a00">' . esc_html(implode(' | ', (array) $e['hinweise'])) . '</small>' : '') . '</li>';
                if (count($log) > 8) { break; }
            }
            $h .= '</ul>';
        }
        return $h;
    }

    public static function markenzellen(string $asin): string {
        $m = (array) get_option('sab_marken', []); $t = $m[$asin] ?? '';
        return '<td><input type="checkbox" name="sab_fav[' . esc_attr($asin) . ']" value="1"' . ($t === 'fav' ? ' checked' : '') . '></td>'
             . '<td><input type="checkbox" name="sab_ers[' . esc_attr($asin) . ']" value="1"' . ($t === 'ers' ? ' checked' : '') . '></td>'
             . '<td><input type="checkbox" name="sab_trotz[' . esc_attr($asin) . ']" value="1"' . (isset(((array) get_option('sab_trotz', []))[$asin]) ? ' checked' : '') . '></td>'
             . '<td data-v="' . (int) (((array) get_option('sab_bonus', []))[$asin] ?? 0) . '"><input type="number" step="1" name="sab_bonus[' . esc_attr($asin) . ']" value="' . (int) (((array) get_option('sab_bonus', []))[$asin] ?? 0) . '" style="width:56px"></td>';
    }

    public static function klickzellen(?array $k): string {
        if (!$k) { return '<td>0</td><td>–</td><td>–</td>'; }
        $z = (int) $k['z']; $n = (int) $k['n'];
        return '<td>' . $n . ' (' . (int) $k['b'] . '/' . (int) $k['x'] . ')</td><td>' . $z . ($n ? ' (' . round(100 * $z / $n) . ' %)' : '') . '</td>'
             . '<td>' . ($z ? esc_html(self::dauer_text((float) $k['m'])) : '–') . '</td>';
    }

    /** Stil der Produkttabelle (Übersicht und Produktgruppen). */
    public static function uebersicht_css(): string {
        return '<style>table.sab-uebers td{vertical-align:middle;padding:6px 8px}table.sab-uebers .sab-thumb{width:48px;height:48px;object-fit:contain;background:#fff;border:1px solid #e3e6e6;border-radius:4px}'
            . 'table.sab-uebers .sab-bal{display:inline-block;height:8px;border-radius:4px;vertical-align:middle;margin-right:6px}table.sab-uebers .sab-zahl{text-align:right;white-space:nowrap}'
            . 'table.sab-uebers .sab-chip{display:inline-block;padding:1px 6px;border-radius:9px;font-size:11px;margin:1px 2px 1px 0;background:#eef0f0;color:#333}table.sab-uebers .sab-chip.ok{background:#e3f4e7;color:#1a7f37}table.sab-uebers .sab-chip.warn{background:#fdf0d8;color:#8a5a00}table.sab-uebers .sab-chip.bad{background:#fbe3e3;color:#a00}'
            . 'table.sab-uebers .sab-name{max-width:340px}table.sab-uebers details summary{cursor:pointer;color:#2271b1}.sab-bildspalte{width:52px;flex:none}.sab-minis{display:flex;gap:2px;margin-top:2px;width:52px;overflow-x:auto;scrollbar-width:none}.sab-minis::-webkit-scrollbar{display:none}table.sab-uebers .sab-mini{width:14px;height:14px;object-fit:contain;border:1px solid #e3e6e6;border-radius:2px;cursor:pointer;background:#fff;flex:none}#sab-gross{position:fixed;z-index:100000;right:16px;top:60px;width:300px;max-width:80vw;background:#fff;border:1px solid #c3c4c7;box-shadow:0 4px 18px rgba(0,0,0,.25);border-radius:8px;padding:6px;display:none}#sab-gross img{width:100%;height:auto;display:block}.sab-spark{display:inline-flex;align-items:flex-end;gap:1px;height:16px}.sab-spark i{display:block;width:3px;border-radius:1px}</style>';
    }

    /** Kopf der Produkttabelle; ohne Markierungsspalten (Fav., Ers., Trotzdem) in den Produktgruppen. */
    public static function uebersicht_kopf(bool $marken): string {
        $k = '<table class="widefat striped sab-sort2 sab-uebers"><thead><tr><th>Produkt</th><th title="0 bis 100, gewichtet nach den Einstellungen im Reiter Score">Score</th><th>Status</th><th class="sab-zahl">Preis</th><th class="sab-zahl" title="Provision laut Kategorie (Tabelle im Reiter Score) und geschätzter Betrag pro Verkauf">Prov.</th><th class="sab-zahl">Rang</th><th class="sab-zahl" title="Auf wie vielen Seiten das Produkt verlinkt ist, wie oft insgesamt (Bild und Button zählen je einmal) und das Maximum auf einer Seite. Kurzlinks ohne ASIN werden nicht erkannt. „allgemein“ = auf mehr als 10 Seiten.">Seiten</th><th class="sab-zahl" title="Priorität zum Tauschen = Dringlichkeit mal Seiten. Dringlichkeit 100: nicht lieferbar, kein Preis oder Prime-Status unklar. Sonst nur bei schwachem Score (unter 35), sehr langer Lieferzeit (über 14 Tage) oder unter 3,5 Sternen. Gute Produkte haben Priorität 0, egal wie oft sie vorkommen.">Prio.</th><th class="sab-zahl" title="Potenzial zum Ausbauen: guter Score (ab 60), lieferbar, Prime geklärt, Lieferzeit höchstens 7 Tage und noch auf wenigen Seiten. Favoriten zählen anderthalbfach. Hohe Zahl = Kandidat, öfter einzubauen.">Potenzial</th><th class="sab-zahl" title="Klicks insgesamt (Bild/Text), wie viele kamen zurück">Klicks</th><th title="Favorit: in Ersatzlisten bevorzugt">Fav.</th><th title="Ersetzen: rutscht ans Ende der Ersatzlisten">Ers.</th><th title="Du hast auf Amazon geprüft: lieferbar, obwohl die Schnittstelle etwas anderes meldet">Trotzdem</th><th title="Fester Bonus (oder Malus) in Punkten, wird zum Score addiert. Für Produkte, die du bewusst nach vorn stellen willst.">Bonus</th><th>Mehr</th></tr></thead><tbody>';
        $k = preg_replace_callback('#<th([^>]*)>(Score|Preis|Prov\.|Rang|Seiten|Prio\.)</th>#u', function ($m) { $key = ['Score' => 'score', 'Preis' => 'preis', 'Prov.' => 'prov', 'Rang' => 'rang', 'Seiten' => 'seiten', 'Prio.' => 'prio'][$m[2]]; return '<th' . $m[1] . ' data-sort="' . $key . '">' . $m[2] . '</th>'; }, $k);   // Klick auf diese Spaltenköpfe sortiert die ganze Liste (nicht nur die sichtbare Seite)
        return $marken ? $k : preg_replace('#<th title="Favorit.*?</th><th title="Ersetzen.*?</th><th title="Du hast.*?</th><th title="Fester Bonus.*?</th>#s', '', $k);
    }

    /** Großansicht der Mini-Bilder (Klick auf ein kleines Bild). */
    public static function bild_gross_html(): string {
        return '<div id="sab-gross"><img alt=""></div><script>(function(){var g=document.getElementById("sab-gross"),i=g&&g.querySelector("img");document.addEventListener("click",function(e){var t=e.target;if(t.classList&&t.classList.contains("sab-mini")){i.src=t.src;g.style.display="block";e.preventDefault()}else if(g&&g.style.display==="block"&&!g.contains(t)){g.style.display="none"}})})();</script>';
    }

    /** Eine Zeile der Produkttabelle mit allen Angaben (Score, Status, Preis, Provision, Rang, Seiten, Prio., Klicks, Details). */
    public static function uebersicht_zeile(string $asin, array $x, array $namen, array $kz, array $fund, string $dp, bool $marken): string {
            [$sc, $sch] = SAB::score($x);
            $farbe = SAB::score_farbe($sc);
            $bild = !empty($x['bilder'][0]) ? '<a href="' . esc_url($dp . $asin) . '" target="_blank" rel="noopener"><img class="sab-thumb" loading="lazy" src="' . esc_url($x['bilder'][0]) . '" alt=""></a>' : '';
            $lief = !empty($x['trotz']) ? ['ok', 'lieferbar (geprüft)'] : (empty($x['lieferbar']) ? ['bad', 'kein Angebot'] : (SAB::unklar($x) ? ['warn', 'unklar'] : (($x['status'] ?? '') === 'OUT_OF_STOCK' ? ['bad', 'nicht auf Lager'] : ((($x['status'] ?? '') === 'IN_STOCK' || ($x['status'] ?? '') === '') ? ['ok', 'lieferbar'] : ['warn', 'eingeschränkt']))));
            $mini = '';
            foreach (array_slice((array) ($x['bilder'] ?? []), 1, 5) as $bu) { $mini .= '<img class="sab-mini" loading="lazy" src="' . esc_url($bu) . '" alt="" title="Klicken: groß ansehen">'; }
            $bild = '<div class="sab-bildspalte">' . $bild . ($mini !== '' ? '<div class="sab-minis">' . $mini . '</div>' : '') . '</div>';
            $chips = '<span class="sab-chip ' . $lief[0] . '">' . esc_html($lief[1]) . '</span>'
                   . '<span class="sab-chip ' . (($x['kaufen'] ?? null) ? 'ok' : 'bad') . '" title="Buy Box = Kaufen-Button">Buy Box ' . (($x['kaufen'] ?? null) === null ? '?' : (($x['kaufen']) ? 'ja' : 'nein')) . '</span>'
                   . (isset($x['lieferkosten']) && $x['lieferkosten'] !== null ? '<span class="sab-chip ' . ((float) $x['lieferkosten'] <= 0 ? 'ok' : ((float) $x['lieferkosten'] >= 5 ? 'bad' : 'warn')) . '" title="Lieferkosten laut Handdaten (8. Feld)">' . ((float) $x['lieferkosten'] <= 0 ? 'Versand gratis' : 'Versand ' . esc_html(str_replace('.', ',', (string) round((float) $x['lieferkosten'], 2)))) . '</span>' : '')
                   . (!empty($x['deal']) ? '<span class="sab-chip warn">' . esc_html($x['deal']) . '</span>' : '')
                   . (isset($x['sterne']) && $x['sterne'] !== null ? '<span class="sab-chip" title="von Hand gepflegt' . (!empty($x['manuell_stand']) ? ', Stand ' . esc_attr($x['manuell_stand']) : '') . '">★ ' . esc_html(str_replace('.', ',', (string) $x['sterne'])) . ' (' . (int) ($x['anzahl'] ?? 0) . ')</span>' : '')
                   . '<span class="sab-chip" style="padding:0;background:none">' . SAB::prime_zeichen(isset($x['prime']) ? $x['prime'] : null, !empty($x['prime_unsicher'])) . '</span>'
                   . (isset($x['liefertage']) && $x['liefertage'] !== null ? '<span class="sab-chip ' . ($x['liefertage'] <= 3 ? 'ok' : ($x['liefertage'] >= 7 ? 'bad' : 'warn')) . '" title="Lieferzeit Ø in Tagen: ' . esc_attr((string) ($x['liefertext'] ?? '')) . '">&#128666; ' . esc_html(str_replace('.', ',', (string) round((float) $x['liefertage'], 1))) . ' T</span>' : '');
            if (((!isset($x['sterne']) || $x['sterne'] === null) && empty($x['ohne_bewertung']) || ((!isset($x['prime']) || $x['prime'] === null) && empty($x['prime_unsicher'])) || !isset($x['liefertage']) || $x['liefertage'] === null) && !(!empty($x['manuell_stand']) && ($lief[0] === 'bad' || !empty($x['gelesen_weg'])))) { $chips .= '<span class="sab-chip warn" title="Sterne, Prime oder Lieferzeit fehlen (Reiter Score, Handdaten)">Handdaten fehlen</span>'; }
            $sp = (array) ($x['spar'] ?? []);
            $preis = ($x['preis'] ?? '') !== '' ? '<strong>' . esc_html($x['preis']) . '</strong>' . (!empty($sp['streich']) ? '<br><small><s>' . esc_html($sp['streich']) . '</s>' . (isset($sp['prozent']) ? ' &minus;' . (int) $sp['prozent'] . ' %' : '') . '</small>' : '') : '–';
            $rang = isset($x['rang']) && $x['rang'] !== null ? '<span title="' . esc_attr((string) ($x['kategorie'] ?? '')) . '">' . number_format((int) $x['rang'], 0, ',', '.') . '</span>' : '–';
            $fs = $fund[$asin] ?? []; $ns = count($fs); $nl = array_sum(array_column($fs, 'n')); $mx = $fs ? max(array_column($fs, 'n')) : 0;
            $seiten = $ns ? '<span title="' . esc_attr($nl . ' Links insgesamt, höchstens ' . $mx . ' auf einer Seite') . '"><strong>' . $ns . '</strong> <small>(' . $nl . '×' . ($mx > 2 ? ', max <b style="color:#a00">' . $mx . '</b>' : ', max ' . $mx) . ')</small>' . ($ns > 10 ? ' <span class="sab-chip">allgemein</span>' : '') . '</span>' : '0';
            $dr = self::tausch_dringlichkeit($x, $sc, SAB::braucht_bild((string) $asin)); $prio = $dr * $ns;
            [$pot, $potwhy] = self::potenzial($x, $sc, $ns, (((array) get_option('sab_marken', []))[$asin] ?? '') === 'fav');
            $k = $kz[$asin] ?? null; $nk = $k ? (int) $k['n'] : 0;
            $klick = $k ? '<span title="Bild ' . (int) $k['b'] . ', Text/Button ' . (int) $k['x'] . '; zurückgekommen ' . (int) $k['z'] . '">' . $nk . '</span>' : '0';
            $mehr = '<details><summary>Details</summary><div style="max-width:420px;font-size:12px">'
                  . '<p><a href="' . esc_url($dp . $asin) . '" target="_blank" rel="noopener">' . esc_html($x['titel'] ?? '') . '</a></p>'
                  . '<p>Verkäufer: ' . esc_html(($x['verkaeufer'] ?? '') ?: '–') . '</p>'
                  . '<p>Kategorie: ' . esc_html((string) ($x['kategorie'] ?? '–')) . ($sch !== '' ? '<br><em>' . esc_html($sch) . '</em>' : '') . '</p>'
                  . '<p>' . self::lieferzelle($x) . '</p>'
                  . ((($x['preis'] ?? '') === '' || ($x['verkaeufer'] ?? '') === '') ? '<p style="color:#a00">' . esc_html($x['diag'] ?? '') . '</p><details><summary>Rohdaten</summary><code style="font-size:10px;word-break:break-all">' . esc_html((string) ($x['roh'] ?? '')) . '</code></details>' : '')
                  . '</div></details>';
            return '<tr><td class="sab-name"><div style="display:flex;gap:8px;align-items:center">' . $bild . '<div><strong>' . esc_html(($namen[$asin] ?? '') ?: mb_substr((string) ($x['titel'] ?? ''), 0, 60)) . '</strong><br><small><a href="' . esc_url($dp . $asin) . '" target="_blank" rel="noopener"><code>' . esc_html($asin) . '</code></a></small><br><a class="button button-small" style="margin-top:3px" href="' . esc_url(admin_url('admin.php?page=sab-austausch&sab_tausche=' . rawurlencode((string) $asin)) . '#sab-tausche') . '" title="Öffnet die Austauschkarte für dieses Produkt: Vorschläge, Suche bei Amazon, ASIN oder Amazon-Link eingeben">&#8644; Tauschen</a></div></div></td>'
               . '<td data-v="' . $sc . '" title="Zahl und Balken: Score heute (etwa 0 bis 100). Die kleinen Striche darunter: Score an den einzelnen Tagen, ein Strich pro Tag seit der ersten Prüfung."><span class="sab-bal" style="width:' . max(4, (int) round(max(0, min(100, $sc)) * 0.6)) . 'px;background:' . $farbe . '"></span><strong style="color:' . $farbe . '">' . $sc . '</strong>' . (!empty($x['bonus']) ? ' <small style="color:#6a3fb0;font-weight:700" title="Von Hand vergebener Bonus, im Score enthalten">&#9998; ' . ($x['bonus'] > 0 ? '+' : '') . (int) $x['bonus'] . ' manuell</small>' : '') . (isset($x['k_anteil']) ? '<br><small title="Tage mit Score ab ' . SAB::K_SCHWELLE . ' in den letzten ' . (int) $x['k_tage'] . ' Tagen">' . round(100 * $x['k_anteil']) . ' % gut</small>' : '') . (!empty($x['k_reihe']) ? '<br>' . self::sparkline($x['k_reihe']) : '') . '</td>'
               . '<td>' . $chips . '</td><td class="sab-zahl" data-v="' . esc_attr((string) (SAB::preiszahl((string) ($x['preis'] ?? '')) ?? '')) . '">' . $preis . '</td>'
               . self::provisionszelle($x)
               . '<td class="sab-zahl" data-v="' . (isset($x['rang']) ? (int) $x['rang'] : '') . '">' . $rang . '</td><td class="sab-zahl" data-v="' . $ns . '">' . $seiten . '</td><td class="sab-zahl" data-v="' . $prio . '">' . ($prio > 0 ? '<strong style="color:' . ($prio >= 1500 ? '#a00' : ($prio >= 500 ? '#b36b00' : '#555')) . '">' . $prio . '</strong>' : '–') . '</td><td class="sab-zahl" data-v="' . $pot . '" title="' . esc_attr($potwhy) . '">' . ($pot > 0 ? '<strong style="color:#2e7d32">' . $pot . '</strong>' : '–') . '</td><td class="sab-zahl" data-v="' . $nk . '">' . $klick . '</td>'
               . ($marken ? self::markenzellen($asin) : '') . '<td>' . $mehr . '</td></tr>';
    }

    public static function uebersicht_html(): string {
        $land = SAB::land('');
        if (!empty($_POST['sab_neu'])) { delete_transient('sab_alle_asins'); }   // Produktliste aus den Artikeln neu einlesen
        $d = SAB::uebersicht_daten($land, !empty($_POST['sab_neu']));
        $namen = SAB::produkte(); $ja = fn($v) => $v === null ? '?' : ($v ? '<strong style="color:#1a7f37">ja</strong>' : '<strong style="color:#a00">nein</strong>');
        $h = self::bildfehler_html() . '<h2>Übersicht aller Produkte (' . esc_html($land) . ')</h2>'
           . self::hinweis_box('uebersicht', 'uebersicht', '<p class="description">Alle Produkte dieser Seite mit Bild, Preis, Score und Priorität. Der Stand ist höchstens 1 Stunde alt. Bilder kommen hier im Admin direkt von Amazon; Besucher bekommen sie vom eigenen Server. Die Lieferzeit liefert die Amazon-Schnittstelle nicht, sie ist nur auf der Amazon-Seite für deine Lieferadresse sichtbar.</p>'
           . '<p class="description"><strong>Reihenfolge:</strong> nach Priorität = Dringlichkeit (0 bis 100: nicht lieferbar, kein Bild oder Status unklar = 100, sonst schwacher Score, lange Lieferzeit oder wenig Sterne) mal Zahl der Seiten, auf denen das Produkt steht. Oben steht also, was auf vielen Seiten dringend geprüft werden sollte. Spaltenkopf anklicken sortiert anders.</p>'
           . '<p class="description"><strong>Womit es weitergeht:</strong> <em>Austausch</em> ersetzt schwache oder fehlende Produkte, <em>Umbau</em> wandelt alte Links und Widgets (AAWP, feste Links, Kurzlinks) in Plugin-Platzhalter und Karten um, <em>Widgets</em> hat fertige Vorlagen für die Seitenleiste, <em>A/B-Tests</em> vergleicht Produkte oder Blöcke, <em>Statistik</em> zeigt Klicks, Herkunftsland und ausgelieferte Produkte. Rot oben stehen nur fehlende Produktbilder, alles andere sind kleine graue Hinweise.</p>')
           . '<p><button class="button" name="sab_neu" value="1">Übersicht neu laden</button></p>';
        $h .= self::stand_hinweis($d);
        if (!empty($d['fehler'])) { $h .= '<div class="notice notice-warning inline"><p>' . esc_html($d['fehler']) . '</p></div>'; }
        if (!empty($d['fehler'])) { return $h; }
        if (get_option('sab_uebersicht_teilfehler', '') !== '') { $h .= '<div class="notice notice-warning inline"><p><strong>Abruf bei Amazon unvollständig:</strong> ' . esc_html((string) get_option('sab_uebersicht_teilfehler', '')) . '</p></div>'; }
        $kz = self::klickzahlen(); $fund = SAB::fundstellen(SAB::alle_asins()); $dp = 'https://' . SAB::LAENDER[$land][0] . '/dp/';
        $h .= self::uebersicht_css() . '<!--SABPAGER-->';
        $h .= self::uebersicht_kopf(true);
        $zl = []; $unbenutzt = [];
        foreach (SAB::alle_asins() as $asin) {
            $x = $d['items'][$asin] ?? null; $ns = count($fund[$asin] ?? []);
            if ($x) { $x['trotz'] = isset(((array) get_option('sab_trotz', []))[$asin]); }
            if (!$x && !SAB::amazon_unbekannt((string) $asin, (array) $d)) {   // Abruf gescheitert oder noch nicht abgefragt: nicht als „unbekannt“ melden
                $zl[] = ['asin' => $asin, 'prio' => 0, 'dr' => 0, 'sc' => -1, 'v' => ['score' => null, 'preis' => null, 'prov' => null, 'rang' => null, 'seiten' => $ns, 'prio' => 0], 'h' => '<tr><td><code>' . esc_html($asin) . '</code> ' . esc_html($namen[$asin] ?? '') . '</td><td colspan="2"><em>Amazon hat noch nicht geantwortet (Abruf wird wiederholt)</em></td><td colspan="7"></td>' . self::markenzellen($asin) . '<td></td></tr>'];
                continue;
            }
            if (!$x) {
                if ($ns === 0) { $unbenutzt[] = $asin; continue; }   // Amazon kennt es nicht und es steht auf keiner Seite: kein Handlungsbedarf, nicht ganz oben anzeigen
                $m_ = SAB::manuell_daten()[$asin] ?? null;
                $hd = $m_ ? '<span class="sab-chip" title="von Hand gepflegt">Handdaten: ' . ($m_['sterne'] !== null ? '★ ' . esc_html(str_replace('.', ',', (string) $m_['sterne'])) . ($m_['anzahl'] !== null ? ' (' . (int) $m_['anzahl'] . ')' : '') : 'keine Sterne') . ($m_['prime'] ? ' · Prime' : '') . ($m_['liefertext'] !== '' ? ' · ' . esc_html($m_['liefertext']) : ' · nicht lieferbar') . ($m_['provision'] !== null ? ' · ' . esc_html(str_replace('.', ',', (string) $m_['provision'])) . ' %' : '') . '</span>' : '';
                $zl[] = ['asin' => $asin, 'prio' => 100 * $ns, 'dr' => 100, 'sc' => -1, 'v' => ['score' => null, 'preis' => null, 'prov' => $m_['provision'] ?? null, 'rang' => null, 'seiten' => $ns, 'prio' => 100 * $ns], 'h' => '<tr><td><code>' . esc_html($asin) . '</code> ' . esc_html($namen[$asin] ?? '') . '</td><td colspan="2"><strong style="color:#a00">Amazon kennt das Produkt nicht (mehr)</strong> <small>· steht auf ' . $ns . ' Seite(n), im Reiter Austausch ersetzen</small><details><summary style="cursor:pointer;color:#2271b1">Seiten anzeigen</summary>' . self::fundstellen_links($asin, $fund[$asin] ?? []) . '</details></td><td colspan="7">' . $hd . '</td>' . self::markenzellen($asin) . '<td></td></tr>'];
                continue;
            }
            $sc = SAB::score($x)[0];
            $pr_ = $ns > 0 ? self::tausch_dringlichkeit($x, $sc, SAB::braucht_bild((string) $asin)) * $ns : ($sc >= 60 ? $sc - 50 : -1);
            $zl[] = ['asin' => $asin, 'v' => ['score' => $sc, 'preis' => SAB::preiszahl((string) ($x['preis'] ?? '')) ?: null, 'prov' => SAB::provision_satz($x), 'rang' => isset($x['rang']) && $x['rang'] !== null ? (int) $x['rang'] : null, 'seiten' => $ns, 'prio' => $pr_], 'prio' => $ns > 0 ? self::tausch_dringlichkeit($x, $sc) * $ns : ($sc >= 60 ? $sc - 50 : -1), 'dr' => self::tausch_dringlichkeit($x, $sc), 'sc' => $sc, 'h' => self::uebersicht_zeile($asin, $x, $namen, $kz, $fund, $dp, true)];
        }
        usort($zl, fn($a, $b) => [(int) ($b['dr'] >= 100 && $b['prio'] > 0), $b['prio'], $b['dr'], $a['sc']] <=> [(int) ($a['dr'] >= 100 && $a['prio'] > 0), $a['prio'], $a['dr'], $b['sc']]);   // wichtigste zuerst, dann dringlichste, dann schwächster Score
        $sk = (string) ($_GET['sab_sort'] ?? ''); $sdir = ($_GET['sab_dir'] ?? 'desc') === 'asc' ? 1 : -1;
        if (in_array($sk, ['score', 'preis', 'prov', 'rang', 'seiten', 'prio'], true)) {   // Klick auf den Spaltenkopf: ganze Liste danach sortieren, Produkte ohne Wert immer ans Ende
            $zl = array_map(null, array_keys($zl), $zl);
            usort($zl, function ($a, $b) use ($sk, $sdir) {
                $x = $a[1]['v'][$sk] ?? null; $y = $b[1]['v'][$sk] ?? null;
                if ($x === null && $y === null) { return $a[0] <=> $b[0]; }
                if ($x === null) { return 1; } if ($y === null) { return -1; }
                return ($x <=> $y) * $sdir ?: ($a[0] <=> $b[0]);
            });
            $zl = array_map(fn($p) => $p[1], $zl);
        }
        $gesamt = count($zl);
        $pp = isset($_GET['sab_pp']) ? (string) $_GET['sab_pp'] : '25'; $pp = $pp === 'alle' ? max(1, $gesamt) : (in_array((int) $pp, [10, 25, 50, 100], true) ? (int) $pp : 25);
        $seiten_n = max(1, (int) ceil($gesamt / $pp)); $sn = max(1, min($seiten_n, (int) ($_GET['sab_s'] ?? 1)));
        $zeigen = array_slice($zl, ($sn - 1) * $pp, $pp);
        foreach ($zeigen as $z) { $h .= $z['h']; }
        $liste_feld = '<input type="hidden" name="sab_zeile_liste" value="' . esc_attr(implode(',', array_map(fn($z) => $z['asin'] ?? '', $zeigen))) . '">';
        $pager = '<p class="sab-pager"><strong>' . $gesamt . ' Produkte</strong> · Seite ' . $sn . ' von ' . $seiten_n . ' · ';
        if ($sn > 1) { $pager .= '<a class="button" href="' . esc_url(add_query_arg(['sab_s' => $sn - 1, 'sab_pp' => $_GET['sab_pp'] ?? 25])) . '">‹ zurück</a> '; }
        if ($sn < $seiten_n) { $pager .= '<a class="button" href="' . esc_url(add_query_arg(['sab_s' => $sn + 1, 'sab_pp' => $_GET['sab_pp'] ?? 25])) . '">weiter ›</a> '; }
        $pager .= ' pro Seite: ';
        foreach ([10, 25, 50, 100, 'alle'] as $o) { $pager .= '<a href="' . esc_url(add_query_arg(['sab_s' => 1, 'sab_pp' => $o])) . '"' . (($o === 'alle' ? ($pp === max(1, $gesamt) && ($_GET['sab_pp'] ?? '') === 'alle') : $pp === $o) ? ' style="font-weight:700"' : '') . '>' . $o . '</a> '; }
        $pager .= '</p>';
        $nb = $unbenutzt ? '<details style="margin:10px 0"><summary>' . count($unbenutzt) . ' Produkt(e), die Amazon nicht kennt und die auf keiner Seite stehen (nicht in der Tabelle)</summary><p><code>' . esc_html(implode(', ', $unbenutzt)) . '</code></p><input type="hidden" name="sab_orphan_liste" value="' . esc_attr(implode(',', $unbenutzt)) . '"><p><button class="button" name="sab_orphans" value="1" onclick="return confirm(\'' . count($unbenutzt) . ' verwaiste Produkte aus allen Listen entfernen? Das lässt sich nicht rückgängig machen.\')">Verwaiste Produkte entfernen (' . count($unbenutzt) . ')</button></p></details>' : '';
        $h = str_replace('<!--SABPAGER-->', $pager, $h);
        return $h . '</tbody></table>' . $pager . $liste_feld . $nb . self::bild_gross_html() . self::tabellenhilfe() . '<p><button class="button button-primary" name="sab_markieren" value="1">Markierungen speichern</button> <span class="description">Favorit: wird in Ersatzlisten bevorzugt. Ersetzen: rutscht ans Ende und steht unter „Ausfälle und Wartung“.</span></p>';
    }

    /** AAWP-Reste: Bestandteile eines Artikels, die das Plugin NICHT ersetzt (Tabellen, Grids, Bestseller-/Neuheitenlisten, Preis-/Bewertungsfelder, AAWP-Blöcke). Nur lesen. @return string[] */
    public static function aawp_reste(string $c): array {
        $o = [];
        if (preg_match_all('/\[(aawp|amazon)\b([^\]]*)\]/i', $c, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $a = (array) shortcode_parse_atts(trim($x[2]));
                $a = array_change_key_case($a, CASE_LOWER);
                if (!empty($a['box']) || !empty($a['link'])) { continue; }   // Box und Textlink deckt das Plugin ab
                $v = strtolower(trim((string) ($a['value'] ?? 'thumb')));
                if (!empty($a['fields']) && in_array($v, ['thumb', 'image', 'thumbnail', 'title', 'button'], true)) { continue; }
                $o[] = mb_substr($x[0], 0, 120);
            }
        }
        if (preg_match_all('/<!--\s*wp:aawp[^>]*-->/i', $c, $m)) { foreach ($m[0] as $b) { $o[] = 'Block ' . mb_substr($b, 0, 100); } }
        if (preg_match('/class="[^"]*\baawp-?[a-z-]*/i', $c, $m)) { $o[] = 'AAWP-HTML (' . mb_substr($m[0], 0, 80) . ')'; }
        return $o;
    }

    public static function aawp_reste_html(): string {
        global $wpdb;
        $h = '<hr style="margin:2em 0"><h3>AAWP-Reste (Voraussetzung zum Abschalten von AAWP)</h3><p class="description">Nur lesen. Zeigt Artikel mit AAWP-Bestandteilen, die dieses Plugin nicht ersetzt. Sind es null, kann AAWP auf dieser Seite abgeschaltet werden (zusätzlich AAWP-Widgets unter Design &rarr; Widgets und in der Seitenleiste prüfen, die stehen nicht im Artikeltext).</p>';
        if (!isset($wpdb)) { return $h; }
        $rows = (array) $wpdb->get_results("SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','future') AND post_type IN ('post','page') AND (post_content LIKE '%[aawp%' OR post_content LIKE '%[amazon %' OR post_content LIKE '%wp:aawp%' OR post_content LIKE '%aawp%')", ARRAY_A);
        $zeilen = ''; $n = 0; $alle = 0;
        foreach ($rows as $r) {
            $res = self::aawp_reste((string) $r['post_content']); $alle++;
            if (!$res) { continue; }
            $n++;
            $zeilen .= '<tr><td><a href="' . esc_url(admin_url('post.php?post=' . (int) $r['ID'] . '&action=edit')) . '" target="_blank" rel="noopener">' . esc_html($r['post_title'] ?: ('Beitrag ' . $r['ID'])) . '</a></td><td>' . count($res) . '</td><td><code>' . esc_html(implode(' | ', array_slice($res, 0, 4))) . '</code></td></tr>';
        }
        $h .= '<p><strong>' . $alle . ' Artikel mit AAWP-Text geprüft, ' . $n . ' mit nicht ersetzten Bestandteilen.</strong></p>';
        if ($zeilen !== '') { $h .= '<table class="widefat striped"><thead><tr><th>Artikel</th><th>Anzahl</th><th>Beispiele</th></tr></thead><tbody>' . $zeilen . '</tbody></table>'; }
        // Widgets (Seitenleiste, Fuß): AAWP-Shortcodes und -Klassen stehen dort, nicht im Artikeltext
        $wz = ''; $wn = 0;
        foreach (self::widgets_finden() as $id => $w) {
            if (!preg_match('/\[(?:aawp|amazon)\b|wp:aawp|\baawp-?[a-z-]*/i', (string) $w['inhalt'], $wm)) { continue; }
            $wn++; $wz .= '<li><code>' . esc_html($id) . '</code> ' . esc_html(mb_substr($wm[0], 0, 60)) . ' · <a href="' . esc_url(admin_url('admin.php?page=sab-umbau#sab-w-' . $id)) . '">im Umbau-Reiter</a></li>';
        }
        $h .= '<p><strong>' . $wn . ' Widget' . ($wn === 1 ? '' : 's') . ' mit AAWP-Bestandteilen.</strong></p>' . ($wz !== '' ? '<ul style="list-style:disc;margin-left:18px">' . $wz . '</ul>' : '');
        $h .= '<p><strong>Gesamt: ' . ($n + $wn === 0 ? 'nichts mehr, AAWP kann auf dieser Seite abgeschaltet werden.' : ($n + $wn) . ' Stelle' . ($n + $wn === 1 ? '' : 'n') . ' offen, AAWP noch nicht abschalten.') . '</strong></p>';
        return $h;
    }

    /** ASIN aus eingefügtem Amazon-Link (…/dp/ASIN, …/gp/product/ASIN) oder reiner ASIN. */
    public static function asin_aus_text(string $t): string {
        $t = trim($t);
        if (preg_match('#(?:/dp/|/gp/product/|/gp/aw/d/|/product/|/ASIN/|[?&]asin=)([A-Za-z0-9]{10})(?![A-Za-z0-9])#i', $t, $m)) { return strtoupper($m[1]); }
        if (preg_match('#\b([A-Za-z0-9]{10})\b#', $t, $m) && preg_match('#\d|^B#i', $m[1]) && !preg_match('#^https?$#i', $m[1])) { return strtoupper($m[1]); }
        return SAB::asin($t);
    }

    /** „Kurzname (ASIN)“ für Meldungen: Kurzname aus der Produktliste oder Amazon-Titel aus dem letzten Abruf, sonst nur die ASIN. */
    public static function produktbeschreibung(string $asin): string {
        $n = (string) (SAB::produkte()[$asin] ?? '');
        if ($n === '') { $st = get_option('sab_uebersicht_stand_' . SAB::land('')); $n = is_array($st) ? mb_substr((string) ($st['items'][$asin]['titel'] ?? ''), 0, 60) : ''; }
        return ($n !== '' ? '„' . $n . '“ ' : '') . $asin;
    }

    /** Wohin ein Kurzlink führt, lesbar: Produktname aus der Zieladresse (Teil vor /dp/) und ASIN. */
    public static function kurzlink_ziel_text(string $url, string $asin): string {
        $ziel = (string) get_transient('sab_kurz_' . md5(html_entity_decode($url)));
        $slug = preg_match('#amazon\.[a-z.]+/([^/?]+)/(?:dp|gp/product)/#i', $ziel, $m) ? trim(str_replace('-', ' ', rawurldecode($m[1]))) : '';
        return ($slug !== '' ? '„' . mb_substr($slug, 0, 60) . '“ ' : '') . $asin;
    }

    /** Umbau trotz „Amazon kennt das Produkt nicht“: Standard ja. Die Stelle zeigt dann „Momentan nicht verfügbar“, der Austausch kommt später mit Vorrang. Merkt das Produkt für die Austauschkarte in der Vorschau. */
    public static function weg_umbauen(string $asin): bool {
        if (get_option('sab_weg_umbauen', '1') !== '1') { return false; }
        SAB::$umbau_weg[$asin] = 1;
        SAB::$umbau_info[] = 'Produkt ' . $asin . ' kennt Amazon nicht mehr: wird trotzdem umgebaut und zeigt „Momentan nicht verfügbar“, bitte danach mit Vorrang tauschen';
        return true;
    }

    /**
     * Tabellen: Lässt sich ein Kurzlink nicht als Produkt auflösen, steht aber in derselben Spalte (z. B. Zeilen darüber) ein Bild-/Textlink
     * mit /dp/ASIN, wird der Kurzlink auf diese Produktadresse gesetzt. Gibt es in der Spalte mehrere verschiedene ASINs, bleibt er unverändert.
     */
    public static function kurzlink_spaltenhilfe(string $c): string {
        if (stripos($c, '<table') === false || !preg_match('#amzn\.to|amzn\.eu|a\.co/|link\.amazon/#i', $c)) { return $c; }
        return preg_replace_callback('#<table\b.*?</table>#is', function ($t) {
            if (!preg_match_all('#<tr\b.*?</tr>#is', $t[0], $rows)) { return $t[0]; }
            $spalten = [];   // Spaltennummer => [asin|land => true]
            $zellen = [];
            foreach ($rows[0] as $ri => $row) {
                if (!preg_match_all('#<t[dh]\b.*?</t[dh]>#is', $row, $cs)) { continue; }
                foreach ($cs[0] as $ci => $cell) {
                    $zellen[$ri][$ci] = $cell;
                    foreach (SAB::zelle_asins($cell) as $k => $u) { $spalten[$ci][$k] = true; }
                }
            }
            $out = $t[0];
            foreach ($zellen as $ri => $cs) {
                foreach ($cs as $ci => $cell) {
                    if (empty($spalten[$ci]) || count($spalten[$ci]) !== 1 || !preg_match('#href=(["\'])(https?://(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/[^"\']*)\1#i', $cell, $k)) { continue; }
                    if (SAB::kurz_ok($k[2]) || SAB::umbau_url($k[2], true)) { continue; }   // bewusst so gelassen oder lässt sich selbst auflösen: nichts ändern
                    [$asin, $land] = explode('|', array_key_first($spalten[$ci]));
                    $getauscht = array_merge(array_values(SAB::tausch_regeln()), array_column((array) get_option('sab_tausch_log', []), 'neu'));
                    if (in_array($asin, $getauscht, true)) { SAB::$umbau_abw[] = 'Kurzlink ' . html_entity_decode($k[2]) . ' steht in einer Spalte mit getauschtem Produkt ' . $asin . ', nicht geraten'; continue; }   // im Zweifel nichts ersetzen
                    $neu = str_replace($k[2], 'https://www.amazon.' . $land . '/dp/' . $asin, $cell);
                    $out = str_replace($cell, $neu, $out);
                }
            }
            return $out;
        }, $c);
    }

    /**
     * Textlink-Kurzlink, der sich nicht auflösen lässt (z. B. link.amazon), steht aber im selben Abschnitt unter genau einem Produkt:
     * er bekommt die Produktadresse dieses Produkts. Nicht bei getauschten oder bei Amazon unbekannten Produkten.
     */
    public static function kurzlink_nachbarhilfe(string $c): string {
        if (!preg_match('#amzn\.to|amzn\.eu|a\.co/|link\.amazon/#i', $c)) { return $c; }
        $tab = [];
        if (preg_match_all('#<table\b.*?</table>#is', $c, $tm, PREG_OFFSET_CAPTURE)) { foreach ($tm[0] as [$tt, $off]) { $tab[] = [$off, $off + strlen($tt)]; } }
        $re = '#(?:asin|fields|box|link|data-sab-asin)\s*=\s*["\']?([A-Z0-9]{10})\b|/(?:dp|gp/product|product)/([A-Z0-9]{10})\b#i';
        $orig = $c; $getauscht = array_merge(array_values(SAB::tausch_regeln()), array_column((array) get_option('sab_tausch_log', []), 'neu'));
        return preg_replace_callback('#<a\b([^>]*)href=(["\'])(https?://(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/[^"\']*)\2([^>]*)>(.*?)</a>#is', function ($m) use ($orig, $tab, $re, $getauscht) {
            $pos = strpos($orig, $m[0]);
            if ($pos === false) { return $m[0]; }
            foreach ($tab as [$ts, $te]) { if ($pos >= $ts && $pos <= $te) { return $m[0]; } }
            if (SAB::kurz_ok($m[3]) || SAB::umbau_url($m[3], true)) { return $m[0]; }   // bewusst so gelassen oder lässt sich selbst auflösen: nichts ändern
            $vor = substr($orig, max(0, $pos - 1200), min($pos, 1200));
            if (($hr = strripos($vor, '<hr')) !== false) { $vor = substr($vor, $hr); }
            if (!preg_match_all($re, $vor, $am, PREG_SET_ORDER)) { return $m[0]; }
            $ids = [];
            foreach ($am as $x) { $ids[strtoupper(($x[1] ?? '') !== '' ? $x[1] : ($x[2] ?? ''))] = 1; }
            if (count($ids) !== 1) { return $m[0]; }
            if (stripos($vor, '[amz_link') !== false) { return $m[0]; }   // das Produkt hat schon einen Textlink
            if (preg_match_all('#<a\b[^>]*href=["\'][^"\']*(?:amazon|amzn)[^"\']*["\'][^>]*>(.*?)</a>#is', $vor, $al)) { foreach ($al[1] as $in) { if (stripos($in, '<img') === false) { return $m[0]; } } }   // dito (Bild-Links zählen nicht)
            $asin = (string) array_key_first($ids); $land = SAB::land('');
            if (in_array($asin, $getauscht, true)) { SAB::$umbau_abw[] = 'Kurzlink ' . html_entity_decode($m[3]) . ' steht unter getauschtem Produkt ' . $asin . ', nicht geraten'; return $m[0]; }
            if (!self::umbau_ok('weg:' . $asin) && SAB::asin_weg($asin, $land) && !self::weg_umbauen($asin)) { SAB::$umbau_keys[SAB::$umbau_abw[] = 'Kurzlink ' . html_entity_decode($m[3]) . ' steht unter ' . $asin . ', das Amazon nicht mehr kennt, nicht geraten'] = 'weg:' . $asin; SAB::$umbau_weg[$asin] = 1; return $m[0]; }
            return '<a' . $m[1] . 'href=' . $m[2] . 'https://' . SAB::LAENDER[$land][0] . '/dp/' . $asin . $m[2] . $m[4] . '>' . $m[5] . '</a>';
        }, $c);
    }

    /** Hat der Redakteur diese Abweichung als gewollt bestätigt? */
    public static function umbau_ok(string $key): bool { return in_array($key, (array) get_option('sab_umbau_ok', []), true); }

    /** Knopf „Ist okay, so lassen“ hinter einer Meldung der Umbau-Vorschau. */
    public static function ok_knopf(string $text, int $id): string {
        $k = SAB::$umbau_keys[$text] ?? '';
        if ($k === '') { return ''; }
        return ' <form method="post" style="display:inline">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="umbau_ok"><input type="hidden" name="sab_key" value="' . esc_attr($k) . '"><input type="hidden" name="sab_vorschau" value="' . $id . '"><button class="button button-small" title="Das Plugin merkt sich: Diese Abweichung ist gewollt und wird nicht mehr beanstandet.">Ist okay, so lassen</button></form>';
    }

    /** Passt der Titeltext aus dem Artikel erkennbar nicht zum bekannten Namen des Produkts? Unbekannt oder unklar heißt: kein Einwand. */
    public static function titel_passt_nicht(string $asin, string $land, string $text): bool {
        $bekannt = (string) (SAB::produkte()[$asin] ?? '');
        $st = get_option("sab_uebersicht_stand_{$land}");
        $am = is_array($st) ? (string) ($st['items'][$asin]['titel'] ?? '') : '';
        if ($bekannt === '' && $am === '') { return false; }
        $a1 = SAB::arten($text); $w1 = SAB::woerter($text);
        // Material: Metall gegen Plastik, Kupfer, Holz … (eine Metall-Zaunbeschreibung unter einem Plastikzaun ist falsch, auch wenn beides „Zaun“ heißt)
        $m1 = self::materialien($text); $m2 = [];
        foreach (array_filter([$bekannt, $am]) as $name) { $m2 = array_merge($m2, self::materialien($name)); }
        if ($m1 && $m2 && !array_intersect($m1, $m2)) { return true; }
        foreach (array_filter([$bekannt, $am]) as $name) {
            $a2 = SAB::arten($name); $w2 = SAB::woerter($name);
            if (($a1 && $a2 && array_intersect($a1, $a2)) || array_intersect($w1, $w2) || SAB::aehnliche_woerter($text, $name)) { return false; }   // irgendein Name passt
        }
        return count($w1) >= 2;
    }

    /**
     * Produkttabelle (Spalten mit je einer ASIN: Bild, Titel, Kurzlink, eBay) => [amz_karten] mit je einer [amz_karte] pro Spalte.
     * Unverändert bleibt die Tabelle, wenn eine Spalte nicht eindeutig ist oder ein auflösbarer Kurzlink auf ein anderes Produkt zeigt als das Bild.
     */
    public static function tabellen_zu_karten(string $c, string $nur = ''): string {
        if (stripos($c, '<table') === false || get_option('sab_karten_umbau') === '0') { return $c; }
        return preg_replace_callback('#<table\b.*?</table>#is', function ($t) use ($nur) {
            if (!preg_match_all('#<tr\b.*?</tr>#is', $t[0], $rows)) { return $t[0]; }
            $spalten = []; $zellen = [];
            foreach ($rows[0] as $ri => $row) {
                if (!preg_match_all('#<t[dh]\b.*?</t[dh]>#is', $row, $cs)) { return $t[0]; }
                foreach ($cs[0] as $ci => $cell) { $zellen[$ri][$ci] = $cell; foreach (SAB::zelle_asins($cell) as $k => $u) { $spalten[$ci][$k] = $u; } }
            }
            $anz = max(array_map('count', $zellen) ?: [0]);
            ksort($spalten);   // Spaltenreihenfolge links vor rechts
            if ($anz < 1 || count($spalten) !== $anz) { return $t[0]; }
            foreach ($spalten as $sp) { if (count($sp) !== 1) { return $t[0]; } }
            $karten = []; $alle = [];
            foreach ($spalten as $sp) { $alle[] = array_values($sp)[0][0]; }
            $dd = array_unique(array_diff_assoc($alle, array_unique($alle))); sort($dd); $dk = 'dupl:' . implode(',', $dd);
            if (count($alle) !== count(array_unique($alle)) && !self::umbau_ok($dk)) { SAB::$umbau_keys[SAB::$umbau_abw[] = 'Dasselbe Produkt steht in zwei Spalten einer Tabelle (' . implode(', ', $dd) . '), Tabelle nicht umgebaut'] = $dk; return $t[0]; }
            foreach ($spalten as $ci => $sp) {
                [$asin, $land] = array_values($sp)[0];
                if ($nur !== '' && $asin !== $nur) { return $t[0]; }
                if (!SAB::tag($land)) { return $t[0]; }
                if (!self::umbau_ok('weg:' . $asin) && SAB::asin_weg($asin, $land) && !self::weg_umbauen($asin)) { SAB::$umbau_keys[SAB::$umbau_abw[] = 'Produkt ' . $asin . ' ist bei Amazon nicht mehr bekannt, Tabelle nicht umgebaut (erst tauschen)'] = 'weg:' . $asin; SAB::$umbau_weg[$asin] = 1; return $t[0]; }
                $titel = ''; $attr = ''; $text = ''; $rez = null; $eigen_bild = '';
                foreach ($zellen as $ri => $zs) {
                    $cell = $zs[$ci] ?? ''; $in = preg_replace('#^<t[dh]\b[^>]*>|</t[dh]>$#i', '', $cell);
                    if ($eigen_bild === '' && stripos($in, '[amz_bild') === false && !preg_match('#<a\b[^>]*href=["\'][^"\']*(?:amazon\.|amzn\.|a\.co/|link\.amazon)#i', $in) && preg_match('#<img\b[^>]*\bsrc=(["\'])(https?://[^"\'\s<>]+)\1#i', $in, $im_)) { $eigen_bild = html_entity_decode($im_[2]); }   // eigenes Produktfoto in der Spalte (kein Amazon-Bild): bleibt als Kartenbild
                    if (($zr = SAB::zelle_rez($in, $asin)) === null) { SAB::$umbau_abw[] = 'Tabelle: ein Rezensionslink in der Spalte gehört zu einem anderen Produkt als das Bild (' . $asin . '), Tabelle nicht umgebaut'; return $t[0]; }
                    if ($zr[0] && $rez === null) { $rez = $zr[1]; }
                    if (strpos($in, '[') !== false && stripos($in, '[amz_') !== false) { return $t[0]; }
                    if (preg_match('#href=(["\'])(https?://(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/[^"\']*)\1#i', $in, $k)) {
                        if (SAB::kurz_ok($k[2])) { return $t[0]; }   // bewusst so gelassen
                        $u = SAB::umbau_url($k[2], true);
                        if ($u && $u[1] !== $asin) { SAB::$umbau_info[] = 'Bild bestimmt das Produkt: Kurzlink ' . preg_replace('#^https?://#', '', html_entity_decode($k[2])) . ' führte zu ' . self::kurzlink_ziel_text($k[2], $u[1]) . ', die Karte nimmt das Bildprodukt ' . self::produktbeschreibung($asin); }   // der Link folgt dem Bild
                        $text = trim(strip_tags($in));
                        if (preg_match('/^(ver|see|voir|vedi|zum angebot)\b[^<]{0,25}(amazon|angebot|oferta)\W*$/iu', $text)) { $text = ''; }   // Standardtext: der Knopf nimmt den eingestellten Text (A/B-Test), sonst wirken Karten uneinheitlich
                    } elseif (preg_match('#href=(["\'])(https?://(?:www\.)?(ebay\.[a-z.]+)/sch/[^"\']*)\1[^>]*>(.*?)</a>#is', $in, $e)) {
                        parse_str((string) parse_url(html_entity_decode($e[2]), PHP_URL_QUERY), $q);
                        $attr .= ' host="www.' . strtolower($e[3]) . '"' . (!empty($q['campid']) ? ' campid="' . preg_replace('/\D/', '', (string) $q['campid']) . '"' : '')
                              . (!empty($q['customid']) ? ' customid="' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) $q['customid']) . '"' : '')
                              . (!empty($q['_nkw']) ? ' suche="' . str_replace(['"', '[', ']'], '', trim((string) $q['_nkw'])) . '"' : '')
                              . (trim(strip_tags($e[4])) !== '' ? ' ebay_text="' . str_replace(['"', '[', ']'], '', trim(strip_tags($e[4]))) . '"' : '');
                    } elseif ($titel === '' && stripos($in, '<a') === false && stripos($in, '<img') === false && stripos($in, '[aawp') === false && stripos($in, '[amazon') === false) {
                        $x = trim(html_entity_decode(strip_tags($in)));
                        if ($x !== '' && mb_strlen($x) <= 140) { $titel = $x; }
                    }
                }
                if ($titel !== '' && !self::umbau_ok('titel:' . $asin . ':' . md5($titel)) && self::titel_passt_nicht($asin, $land, $titel)) { SAB::$umbau_keys[SAB::$umbau_info[] = 'Bild bestimmt den Titel: „' . mb_substr($titel, 0, 60) . '“ weicht vom Namen ab bei ' . self::produktbeschreibung($asin) . ', die Karte zeigt dessen eigenen Namen'] = 'titel:' . $asin . ':' . md5($titel); $titel = ''; }
                if ($titel !== '') { SAB::$neue_namen[$asin] = SAB::$neue_namen[$asin] ?? $titel; }
                $karten[] = '[amz_karte asin="' . $asin . '" land="' . $land . '"' . ($titel !== '' ? ' titel="' . str_replace(['"', '[', ']'], '', $titel) . '"' : '') . ($text !== '' ? ' text="' . str_replace(['"', '[', ']'], '', $text) . '"' : '') . ($attr !== '' ? ' ebay="1"' . $attr : '') . ($rez !== null ? ' rez="1"' . ($rez !== '' ? ' rez_text="' . $rez . '"' : '') : '') . ($eigen_bild !== '' ? ' eigenbild="' . esc_attr($eigen_bild) . '"' : '') . ']';
            }
            SAB::$karten_n += count($karten);
            return '[amz_karten]' . implode('', $karten) . '[/amz_karten]';
        }, $c);
    }

    /**
     * Produkttabelle, die schon Plugin-Platzhalter enthält ([amz_bild], [amz_titel], [amz_link], [amz_ebay]) oder feste Links: je Spalte EINE Karte.
     * Bild, Titel, Textlink und Knopf verschmelzen zu einem Link; Titel aus [amz_titel titel=…] oder dem Klartext der Zelle. Null, wenn eine Spalte nicht eindeutig ist.
     */
    public static function tabelle_zu_karten_platzhalter(string $tab): ?string {
        if (!preg_match_all('#<tr\b.*?</tr>#is', $tab, $rows)) { return null; }
        $sp = []; $z = [];
        foreach ($rows[0] as $ri => $row) {
            if (!preg_match_all('#<t[dh]\b.*?</t[dh]>#is', $row, $cs)) { return null; }
            foreach ($cs[0] as $ci => $cell) { $z[$ri][$ci] = $cell; foreach (SAB::zelle_asins($cell) as $k => $u) { $sp[$ci][$k] = $u; } }
        }
        $anz = max(array_map('count', $z) ?: [0]);
        ksort($sp);   // Spaltenreihenfolge: links vor rechts, auch wenn das erste Produkt erst in einer späteren Zeile erkannt wird
        if ($anz < 1 || count($sp) !== $anz) { return null; }
        $alle = [];
        foreach ($sp as $ci_ => $s_) {
            if (count($s_) > 1) {   // zwei Produkte in einer Spalte: das Bild bestimmt das Produkt, ein abweichender Textlink/eBay-Link wird ignoriert (Karte nimmt das Bildprodukt)
                $ba = [];
                foreach ($z as $zs_) { if (preg_match_all('#\[amz_bild\b[^\]]*\basin="([A-Za-z0-9]{10})"#i', (string) ($zs_[$ci_] ?? ''), $bm_)) { foreach ($bm_[1] as $b_) { $ba[strtoupper($b_)] = 1; } } }
                if (count($ba) !== 1) { return null; }
                $bk = (string) array_key_first($ba);
                $sp[$ci_] = $s_ = array_filter($s_, fn($u_) => strtoupper((string) $u_[0]) === $bk);
                if (count($s_) !== 1) { return null; }
                SAB::$umbau_info[] = 'Tabelle: in einer Spalte standen zwei verschiedene Produkte; das Bild bestimmt das Produkt (' . $bk . '), der abweichende Link wird nicht übernommen';
            }
            $alle[] = array_values($s_)[0][0];
        }
        if (count($alle) !== count(array_unique($alle))) { return null; }
        $karten = [];
        foreach ($sp as $ci => $s_) {
            [$asin, $land] = array_values($s_)[0];
            if (!SAB::tag($land)) { return null; }
            $titel = ''; $ebay = ''; $rez = null; $eigen_bild = '';
            foreach ($z as $zs) {
                $in = preg_replace('#^<t[dh]\b[^>]*>|</t[dh]>$#i', '', $zs[$ci] ?? '');
                if ($eigen_bild === '' && stripos($in, '[amz_bild') === false && !preg_match('#<a\b[^>]*href=["\'][^"\']*(?:amazon\.|amzn\.|a\.co/|link\.amazon)#i', $in) && preg_match('#<img\b[^>]*\bsrc=(["\'])(https?://[^"\'\s<>]+)\1#i', $in, $im_)) { $eigen_bild = html_entity_decode($im_[2]); }   // eigenes Produktfoto in der Spalte bleibt als Kartenbild
                if (($zr = SAB::zelle_rez($in, $asin)) === null) { return null; }
                if ($zr[0] && $rez === null) { $rez = $zr[1]; }
                if (preg_match('#\[amz_(?:karte|karten|widget|startseite)\b#', $in)) { return null; }
                if (preg_match('#\[amz_titel\b[^\]]*?\btitel=(["\'])(.*?)\1#', $in, $tm)) { $titel = $titel !== '' ? $titel : trim($tm[2]); }
                elseif (preg_match('#href=(["\'])(https?://(?:www\.)?(ebay\.[a-z.]+)/sch/[^"\']*)\1[^>]*>(.*?)</a>#is', $in, $e)) {
                    parse_str((string) parse_url(html_entity_decode($e[2]), PHP_URL_QUERY), $q);
                    $ebay = ' ebay="1" host="www.' . strtolower($e[3]) . '"' . (!empty($q['campid']) ? ' campid="' . preg_replace('/\D/', '', (string) $q['campid']) . '"' : '') . (!empty($q['_nkw']) ? ' suche="' . str_replace(['"', '[', ']'], '', trim((string) $q['_nkw'])) . '"' : '') . (trim(strip_tags($e[4])) !== '' ? ' ebay_text="' . str_replace(['"', '[', ']'], '', trim(strip_tags($e[4]))) . '"' : '');
                } elseif (preg_match('#\[amz_ebay\b([^\]]*)\](.*?)\[/amz_ebay\]#is', $in, $e)) {
                    $at = array_change_key_case((array) shortcode_parse_atts(trim($e[1])), CASE_LOWER);
                    $ebay = ' ebay="1"' . (!empty($at['host']) ? ' host="' . esc_attr((string) $at['host']) . '"' : '') . (!empty($at['campid']) ? ' campid="' . preg_replace('/\D/', '', (string) $at['campid']) . '"' : '') . (!empty($at['suche']) ? ' suche="' . str_replace(['"', '[', ']'], '', (string) $at['suche']) . '"' : '') . (trim(strip_tags($e[2])) !== '' ? ' ebay_text="' . str_replace(['"', '[', ']'], '', trim(strip_tags($e[2]))) . '"' : '');
                } elseif ($titel === '' && stripos($in, '<a') === false && stripos($in, '<img') === false && strpos($in, '[') === false) {
                    $x = trim(html_entity_decode(strip_tags($in)));
                    if ($x !== '' && mb_strlen($x) <= 140) { $titel = $x; }
                }
            }
            $karten[] = '[amz_karte asin="' . $asin . '" land="' . $land . '"' . ($titel !== '' ? ' titel="' . str_replace(['"', '[', ']'], '', $titel) . '"' : '') . $ebay . ($rez !== null ? ' rez="1"' . ($rez !== '' ? ' rez_text="' . $rez . '"' : '') : '') . ($eigen_bild !== '' ? ' eigenbild="' . esc_attr($eigen_bild) . '"' : '') . ']';
        }
        return '[amz_karten]' . implode('', $karten) . '[/amz_karten]';
    }

    /**
     * H4-Überschriften unmittelbar vor einem Produkt-Kartenblock oder einer Produkttabelle werden zu fettem Text (<p><strong>…</strong></p>):
     * eine Überschrift pro Produkt ist für SEO nicht sinnvoll, besonders wenn es davor keine H3 gibt. H4 mitten im Text sowie H2/H3 bleiben unberührt.
     * @return array{0:string,1:int} [neuer Text, Anzahl]
     */
    public static function h4_zu_fett(string $c): array {
        if (stripos($c, '<h4') === false) { return [$c, 0]; }
        $n = 0;
        $neu = preg_replace_callback('#(<!--\s*wp:heading\s*\{[^}]*"level"\s*:\s*4[^}]*\}\s*-->\s*)?<h4\b[^>]*>((?:(?!</h4>).)*?)</h4>(\s*<!--\s*/wp:heading\s*-->)?(\s*)(?=(?:<!--\s*wp:(?:shortcode|html|table)[^>]*-->\s*)?(?:<figure\b[^>]*>\s*)?(?:<table\b|\[amz_(?:karten|produkt|karte)\b))#is', function ($m) use (&$n) {
            $in = trim($m[2]); if (trim(strip_tags($in)) === '') { return $m[0]; }
            $n++;
            $p = '<p class="sab-vortitel">' . preg_replace('#^<(strong|b)\b[^>]*>(.*)</\1>$#is', '$2', $in) . '</p>';
            return ($m[1] !== '' ? "<!-- wp:paragraph -->\n" . $p . "\n<!-- /wp:paragraph -->" : $p) . ($m[4] !== '' ? $m[4] : "\n\n");
        }, $c);
        return $neu === null ? [$c, 0] : [$neu, $n];
    }

    /**
     * Tabellen mit Produktspalten (Bild-Link mit ASIN, darunter Titel als reiner Text, dann Kurzlink, dann eBay-Suchlink):
     * Der Titeltext wird zu [amz_titel], der eBay-Link zu [amz_ebay]; so wechseln beide mit, wenn die ASIN getauscht wird.
     */
    public static function tabellen_umbau(string $c, string $nur = ''): string {
        if (stripos($c, '<table') === false) { return $c; }
        return preg_replace_callback('#<table\b.*?</table>#is', function ($t) use ($nur) {
            if (!preg_match_all('#<tr\b.*?</tr>#is', $t[0], $rows)) { return $t[0]; }
            $spalte = []; $bildzeile = [];
            foreach ($rows[0] as $ri => $row) {
                if (!preg_match_all('#<t[dh]\b.*?</t[dh]>#is', $row, $cs)) { continue; }
                foreach ($cs[0] as $ci => $cell) {
                    foreach (SAB::zelle_asins($cell) as $k => $u) { $spalte[$ci][$k] = $u; $bildzeile[$ci] = min($bildzeile[$ci] ?? 99, $ri); }
                }
            }
            $ri = -1;
            return preg_replace_callback('#<tr\b.*?</tr>#is', function ($rm) use (&$ri, $spalte, $bildzeile, $nur) {
                $ri++; $ci = -1;
                return preg_replace_callback('#<(t[dh])\b([^>]*)>(.*?)</\1>#is', function ($cm) use (&$ci, $ri, $spalte, $bildzeile, $nur) {
                    $ci++;
                    if (empty($spalte[$ci]) || count($spalte[$ci]) !== 1) { return $cm[0]; }
                    [$asin, $land] = array_values($spalte[$ci])[0];
                    if ($nur !== '' && $asin !== $nur) { return $cm[0]; }
                    $in = $cm[3];
                    if (strpos($in, '[') !== false || !SAB::tag($land)) { return $cm[0]; }
                    // eBay-Suchlink
                    if (preg_match('#^(.*?)<a\b[^>]*href=(["\'])(https?://(?:www\.)?(ebay\.[a-z.]+)/sch/[^"\']*)\2[^>]*>(.*?)</a>(.*)$#is', $in, $e)) {
                        $url = html_entity_decode($e[3]); parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
                        $suche = trim((string) ($q['_nkw'] ?? ''));
                        $attr = ' asin="' . $asin . '" land="' . $land . '" host="www.' . strtolower($e[4]) . '"'
                              . (!empty($q['campid']) ? ' campid="' . preg_replace('/\D/', '', (string) $q['campid']) . '"' : '')
                              . (!empty($q['customid']) ? ' customid="' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) $q['customid']) . '"' : '')
                              . ($suche !== '' ? ' suche="' . str_replace(['"', '[', ']'], '', $suche) . '"' : '');
                        $txt = trim(strip_tags($e[5])); if ($txt === '') { return $cm[0]; }
                        return '<' . $cm[1] . $cm[2] . '>' . $e[1] . '[amz_ebay' . $attr . ']' . str_replace(['[', ']'], '', $txt) . '[/amz_ebay]' . $e[6] . '</' . $cm[1] . '>';
                    }
                    // Titeltext: reiner Text unter dem Bild-Link, ohne Links und Bilder
                    if ($cm[1] === 'td' && $ri > ($bildzeile[$ci] ?? 99) && stripos($in, '<a') === false && stripos($in, '<img') === false) {
                        $txt = trim(html_entity_decode(strip_tags($in)));
                        if ($txt !== '' && mb_strlen($txt) <= 140) {
                            SAB::$neue_namen[$asin] = SAB::$neue_namen[$asin] ?? $txt;
                            return '<' . $cm[1] . $cm[2] . '>[amz_titel asin="' . $asin . '" land="' . $land . '" titel="' . str_replace(['"', '[', ']'], '', $txt) . '"]</' . $cm[1] . '>';
                        }
                    }
                    return $cm[0];
                }, $rm[0]);
            }, $t[0]);
        }, $c);
    }

    public static function umbau_text(string $c, string $nur = ''): array {
        $fest = []; $enb = 0;
        if ($nur === '') { [$c, $enb] = self::endblock_zu_karten($c); }   // Endblock zuerst, solange Bilder, Titel und Knöpfe noch beieinander stehen
        // bereits vorhandene Plugin-Platzhalter schützen
        $c_orig = $c;
        $c = preg_replace_callback('#\[amz_(bild|produkt|link|ebay)\b[^\]]*\].*?\[/amz_\1\]#is', function ($m) use (&$fest) {
            // die Marke behält Produkt und Art, damit spätere Schritte (Nachbarhilfe) wissen, was dort stand
            $k = "\0SAB" . count($fest) . ($m[1] === 'link' ? '[amz_link' : '') . (preg_match('/asin=["\']?([A-Za-z0-9]{10})/', $m[0], $am) ? ' asin="' . strtoupper($am[1]) . '"' : '') . "\0"; $fest[$k] = $m[0]; return $k;
        }, $c);
        if ($c === null) { $c = $c_orig; $fest = []; }
        SAB::$karten_n = 0;
        $c0 = $c; $c = self::tabellen_zu_karten($c, $nur); if (!is_string($c)) { $c = $c0; SAB::$umbau_abw[] = 'Schritt tabellen_zu_karten abgebrochen (PCRE-Grenze), Artikel nicht vollständig geprüft'; }
        // AAWP- und [amazon]-Platzhalter => Plugin-Platzhalter: fields+thumb => [amz_bild], box => [amz_produkt], link => [amz_link]; tracking_id bleibt als tag, image="2|3" als bild
        $vor_aawp = $c;
        $c = preg_replace_callback('#\[(aawp|amazon)\b([^\]]*)\](?:([^\[]{0,1500})\[/\1\])?#is', function ($m) use ($nur) {
            $x = html_entity_decode($m[2]);
            $land = SAB::land('');
            if (!SAB::tag($land)) { return $m[0]; }
            $tg = preg_match('#\btracking_id=["\']([A-Za-z0-9\-]{3,40})["\']#i', $x, $tm) ? SAB::tag_erlaubt($tm[1]) : '';
            $tagattr = $tg !== '' ? ' tag="' . $tg . '"' : '';
            if (preg_match('#\bbox=["\']?([A-Za-z0-9]{10})["\'\s/]#i', $x . ' ', $b)) {
                $asin = strtoupper($b[1]);
                if ($nur !== '' && $asin !== $nur) { return $m[0]; }
                SAB::$karten_n++;
                return '[amz_produkt asin="' . $asin . '" land="' . $land . '"' . $tagattr . ']';
            }
            if (preg_match('#\blink=["\']?([A-Za-z0-9]{10})["\'\s/]#i', $x . ' ', $l)) {
                $asin = strtoupper($l[1]);
                if ($nur !== '' && $asin !== $nur) { return $m[0]; }
                $text = isset($m[3]) && trim(strip_tags($m[3])) !== '' ? trim(strip_tags($m[3])) : (preg_match('#\btitle=(["\'])(.*?)\1#is', $x, $tt) ? trim($tt[2]) : '');
                SAB::$karten_n++;
                return '[amz_link asin="' . $asin . '" land="' . $land . '"' . $tagattr . ']' . str_replace(['[', ']'], '', $text) . '[/amz_link]';
            }
            if (!preg_match('#\bfields=["\']?([A-Za-z0-9]{10})["\'\s]#i', $x . ' ', $f) || !preg_match('#\bvalue=["\']?(thumb|image|thumbnail)\b#i', $x)) { return $m[0]; }
            $asin = strtoupper($f[1]);
            if ($nur !== '' && $asin !== $nur) { return $m[0]; }
            $w = preg_match('#\bimage_width=["\']?(\d{2,4})#i', $x, $bw) ? ' breite="' . min(SAB::AAWP_BILD_MAX, (int) $bw[1]) . '"' : '';
            $bi = preg_match('#\bimage=["\']?([23])\b#', $x, $bm) ? ' bild="' . $bm[1] . '"' : '';
            SAB::$karten_n++;
            return '[amz_bild asin="' . $asin . '" land="' . $land . '"' . $w . $bi . $tagattr . '][/amz_bild]';
        }, $c);
        if ($c === null) { $c = $vor_aawp; }   // PCRE-Fehler (zu langer Artikel): lieber nichts umbauen als abbrechen
        $c0 = $c; $c = self::kurzlink_spaltenhilfe($c); if (!is_string($c)) { $c = $c0; SAB::$umbau_abw[] = 'Schritt kurzlink_spaltenhilfe abgebrochen (PCRE-Grenze), Artikel nicht vollständig geprüft'; }
        $c0 = $c; $c = self::kurzlink_nachbarhilfe($c); if (!is_string($c)) { $c = $c0; SAB::$umbau_abw[] = 'Schritt kurzlink_nachbarhilfe abgebrochen (PCRE-Grenze), Artikel nicht vollständig geprüft'; }
        $c0 = $c; $c = self::tabellen_umbau($c, $nur); if (!is_string($c)) { $c = $c0; SAB::$umbau_abw[] = 'Schritt tabellen_umbau abgebrochen (PCRE-Grenze), Artikel nicht vollständig geprüft'; }
        $n = 0; $skip = 0;
        if ($nur === '') { [$c_s, $n_s] = self::seitenlinks_ergaenzen($c); $c = $c_s; $n += $n_s; }   // Startseiten- und Rezensionslinks: Partner-ID des Landes und rel ergänzen
        $c = preg_replace_callback('#<a\b([^>]*)>(.*?)</a>#is', function ($m) use (&$n, &$skip, $nur) {
            if (!preg_match('#href=(["\'])(.*?)\1#is', $m[1], $h)) { return $m[0]; }
            if ($nur === '' && ($rz = SAB::rezension_ziel($h[2], true)) && SAB::tag($rz[0]) && strpos($m[2], '[') === false && stripos($m[2], '<img') === false && trim(strip_tags($m[2])) !== '') {   // Rezensionslink: Baustein statt fester Adresse
                $cr = preg_match('#class=(["\'])(.*?)\1#is', $m[1], $clr) ? trim(preg_replace('/[^A-Za-z0-9 _-]/', '', $clr[2])) : '';
                $n++; return '[amz_rezension asin="' . $rz[1] . '" land="' . $rz[0] . '"' . ($cr !== '' ? ' class="' . $cr . '"' : '') . ']' . trim(html_entity_decode(strip_tags($m[2]))) . '[/amz_rezension]';
            }
            $u = SAB::umbau_url($h[2], true);
            if (!$u) { return $m[0]; }
            [$land, $asin] = $u;
            if ($nur !== '' && $asin !== $nur) { return $m[0]; }
            if (!SAB::tag($land) || strpos($m[2], '[') !== false) {
                $skip++;
                if (!SAB::tag($land)) { SAB::$skip_laender[$land] = 1; SAB::$skip_gruende[] = 'Link zu ' . $asin . ' im Shop amazon.' . $land . ': keine Partner-ID für diesen Shop eingetragen'; }
                else { SAB::$skip_gruende[] = 'Link zu ' . $asin . ' (Text „' . mb_substr(trim(strip_tags($m[2])), 0, 30) . '“): der Linktext enthält eckige Klammern/Platzhalter (Sonderinhalt), bitte von Hand ansehen'; }
                return $m[0];
            }
            if (!self::umbau_ok('weg:' . $asin) && SAB::asin_weg($asin, $land) && !self::weg_umbauen($asin)) { SAB::$umbau_keys[SAB::$umbau_abw[] = 'Link „' . mb_substr(trim(strip_tags($m[2])), 0, 40) . '“ zeigt auf ' . $asin . ', das Amazon nicht mehr kennt, nicht umgebaut (erst das Produkt tauschen)'] = 'weg:' . $asin; SAB::$umbau_weg[$asin] = 1; $skip++; return $m[0]; }
            $cls = '';
            if (preg_match('#class=(["\'])(.*?)\1#is', $m[1], $cl)) { $cls = trim(preg_replace('/[^A-Za-z0-9 _-]/', '', $cl[2])); }
            $attr = ' asin="' . $asin . '" land="' . $land . '"' . ($cls !== '' ? ' class="' . $cls . '"' : '');
            if (stripos($m[2], '<img') !== false) { $n++; return '[amz_bild' . $attr . ']' . $m[0] . '[/amz_bild]'; }
            $text = trim(html_entity_decode(strip_tags($m[2])));
            if ($text === '') { $skip++; SAB::$skip_gruende[] = 'Link zu ' . $asin . ' ohne Linktext und ohne Bild, nicht umbaubar'; return $m[0]; }
            $n++;
            return '[amz_link' . $attr . ']' . str_replace(['[', ']'], '', $text) . '[/amz_link]';
        }, $c);
        $h4n = 0; if ($nur === '') { [$c, $h4n] = self::h4_zu_fett($c); }
        $c = SAB::attr_reparieren(strtr($c, $fest));
        $pn = 0; if ($nur === '') { [$c, $pn] = self::paare_zu_einzelkarten($c); }   // getrenntes Bild + Textlink => eine Einzelkarte
        return [self::karten_luft($c), $n + SAB::$karten_n + $h4n + $pn + $enb, $skip];
    }

    /** Gehört der Bereich [von, bis) allein zu einem Block (nur Absatz-/Bild-Hüllen drumherum)? @return ?array{0:int,1:int,2:bool} [Start, Ende, mit Block-Kommentaren] */
    public static function paar_huelle(string $c, int $von, int $bis): ?array {
        $fenster = max(0, $von - 400); $vor = substr($c, $fenster, $von - $fenster); $nach = substr($c, $bis, 400);
        $s = $von; $e = $bis; $ko = 0; $kc = 0; $tags = []; $zu = [];
        if (preg_match('#(?:<!--\s*wp:[a-z/-]+[^>]*-->\s*|<(?:p|figure|div|center)\b[^>]*>\s*)+$#i', $vor, $m, PREG_OFFSET_CAPTURE)) {
            $s = $fenster + $m[0][1];
            preg_match_all('#<!--\s*wp:|<(p|figure|div|center)\b#i', $m[0][0], $mm); $ko = substr_count($m[0][0], '<!--'); $tags = array_map('strtolower', array_filter($mm[1]));
        }
        if (preg_match('#^(?:\s*<br\s*/?>)*(?:\s*</(?:p|figure|div|center)>|\s*<!--\s*/wp:[a-z-]+\s*-->)+#i', $nach, $m)) {
            $e = $bis + strlen($m[0]);
            preg_match_all('#</(p|figure|div|center)>#i', $m[0], $mm); $kc = substr_count($m[0], '<!--'); $zu = array_map('strtolower', $mm[1]);
        } elseif (preg_match('#^(?:\s*<br\s*/?>)+#i', $nach, $m) && !$tags && !$ko) { $e = $bis; }
        if (array_values(array_reverse($tags)) !== array_values($zu) || $ko !== $kc) { return null; }
        return [$s, $e, $ko > 0];
    }

    /** eBay-Links ([amz_ebay] oder fester eBay-Link) im Absatz des Textlinks: von $von bis zum nächsten </p>. Nur wenn sie zum selben Produkt gehören. @return array<int,array{0:string,1:array,2:string}> [voller Text, Attribute, Linktext] */
    public static function ebay_im_absatz(string $c, int $von, int $bis, string $asin): array {
        $pe = stripos($c, '</p>', $bis); if ($pe === false) { return []; }
        $reg = substr($c, $von, $pe - $von); $out = [];
        if (preg_match_all('#\[amz_ebay\b([^\]]*)\](.*?)\[/amz_ebay\]#is', $reg, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $at = [];
                if (preg_match_all('#\b([a-z_]+)=(["\'])(.*?)\2#i', $x[1], $am, PREG_SET_ORDER)) { foreach ($am as $y) { $at[strtolower($y[1])] = html_entity_decode($y[3]); } }
                if (isset($at['asin']) && strtoupper($at['asin']) !== strtoupper($asin)) { continue; }
                $out[] = [$x[0], $at, trim(html_entity_decode(strip_tags($x[2])))];
            }
        }
        if (preg_match_all('#<a\b[^>]*href=(["\'])([^"\']*ebay\.[^"\']*)\1[^>]*>(.*?)</a>#is', $reg, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $at = []; $hr = html_entity_decode($x[2]);   // fester eBay-Link: Land, Partner-ID und Suchbegriff mitnehmen (sonst landet der Link der Karte auf der Standard-Seite ohne Partner-ID)
                if (preg_match('#^https?://(?:www\.)?(ebay\.[a-z.]+)/#i', $hr, $hm)) { $at['host'] = 'www.' . strtolower($hm[1]); }
                parse_str((string) wp_parse_url($hr, PHP_URL_QUERY), $q);
                if (!empty($q['campid'])) { $at['campid'] = preg_replace('/\D/', '', (string) $q['campid']); }
                if (!empty($q['customid'])) { $at['customid'] = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $q['customid']); }
                if (!empty($q['_nkw'])) { $at['suche'] = str_replace(['"', '[', ']'], '', trim((string) $q['_nkw'])); }
                $out[] = [$x[0], $at, trim(html_entity_decode(strip_tags($x[3])))];
            }
        }
        return $out;
    }

    /** Eigener kurzer Absatz direkt NACH dem Hinweissatz, der nur einen eBay-Link enthält („Alternative Angebote bei eBay.“, ES/FR/EN/IT ebenso). @return ?array{0:int,1:array,2:string} [Länge ab $pos, Attribute, Linktext] */
    public static function ebay_zeile_danach(string $c, int $pos, string $asin): ?array {
        if (!preg_match('#^\s*(?:<!--\s*wp:paragraph[^>]*-->\s*)?<p\b[^>]*>((?:(?!</?p\b).)*?)</p>(?:\s*<!--\s*/wp:paragraph\s*-->)?#is', substr($c, $pos, 900), $m)) { return null; }
        $in = $m[1];
        $e = self::ebay_im_absatz('<p>' . $in . '</p>', 3, 3 + strlen($in), $asin);
        if (count($e) !== 1) { return null; }
        $rest = preg_replace('#\[amz_ebay\b[^\]]*\].*?\[/amz_ebay\]|<a\b[^>]*>.*?</a>#is', '', $in);
        if (stripos($rest, '[amz_') !== false || stripos($rest, '<img') !== false) { return null; }
        $rest = trim(html_entity_decode(strip_tags($rest)));
        if (mb_strlen($rest) > 60 || mb_strlen(trim(html_entity_decode(strip_tags($in)))) > 110) { return null; }
        return [strlen($m[0]), $e[0][1], $e[0][2]];
    }

    /** Kurzlink (amzn.to, link.amazon …) in der Tabelle um $pos, den das Plugin nicht auflösen konnte; sonst ''. */
    public static function tabelle_kurzlink(string $c, int $pos): string {
        $a1 = strripos(substr($c, 0, $pos), '<table'); if ($a1 === false) { return ''; }
        $e = stripos($c, '</table>', $pos); $blk = substr($c, $a1, ($e === false ? strlen($c) : $e) - $a1);
        if (preg_match_all('#<a\b[^>]*href=(["\'])(https?://(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/[^"\']*)\1#i', $blk, $m)) { foreach ($m[2] as $u) { if (!SAB::kurz_ok($u) && !SAB::umbau_url($u, true)) { return html_entity_decode($u); } } }
        return '';
    }

    /** Steht im selben Tabellenzeilen- oder Spaltenblock wie $pos noch ein anderes Produkt (Karte, Bild oder Textlink mit anderer ASIN)? */
    public static function nachbar_produkt(string $c, int $pos, string $asin): bool {
        $vor = substr($c, 0, $pos); $s = 0; $e = strlen($c);
        $a1 = max((int) strripos($vor, '<table'), (int) strripos($vor, '<!-- wp:columns'));   // ganze Tabelle bzw. alle Spalten (nicht nur die Zeile): Nachbar kann in einer anderen Zeile stehen
        if ($a1 === 0 && stripos($vor, '<table') !== 0 && stripos($vor, '<!-- wp:columns') !== 0) { return false; }
        $s = $a1; $m = preg_match('#</table>|<!--\s*/wp:columns\s*-->#i', $c, $x, PREG_OFFSET_CAPTURE, $pos);
        if ($m) { $e = $x[0][1]; }
        $blk = substr($c, $s, $e - $s);
        if (preg_match_all('#\[amz_(?:karte|bild|link)\b[^\]]*\basin="([A-Za-z0-9]{10})"#i', $blk, $mm)) {
            foreach ($mm[1] as $x1) { if (strtoupper($x1) !== strtoupper($asin)) { return true; } }
        }
        $ohne = preg_replace('#\[amz_(?:karte|bild|link)\b[^\]]*\basin="' . preg_quote($asin, '#') . '"[^\]]*\](?:.*?\[/amz_(?:bild|link)\])?#is', '', $blk);
        return (bool) preg_match('#<a\b[^>]*href=["\'][^"\']*(?:amazon\.|amzn\.|a\.co/|link\.amazon)#i', (string) $ohne);   // Nachbar ist noch ein fester Amazon-Link (Kurzlink)
    }

    /** Steht die Stelle $pos in einer Spalte neben einem anderen Inhalt (WordPress-Spalten, Tabellenzelle, Flex-/Grid-Gruppe, Kartenreihe)? Dann würde eine große Einzelkarte das Layout sprengen. @return string Klartext-Grund oder '' */
    public static function in_spalten(string $c, int $pos): string {
        $vor = substr($c, 0, $pos);
        $d = fn(string $re, string $re2): int => (int) preg_match_all($re, $vor) - (int) preg_match_all($re2, $vor);
        if ($d('#<!--\s*wp:column\b#i', '#<!--\s*/wp:column\s*-->#i') > 0) { return 'in einer Spalte neben einem anderen Inhalt (WordPress-Spalten)'; }
        if ($d('#<t[dh]\b#i', '#</t[dh]>#i') > 0) { return 'in einer Tabellenzelle (zwei Produkte nebeneinander)'; }
        if ($d('#\[amz_karten\b#i', '#\[/amz_karten\]#i') > 0) { return 'in einer Kartenreihe'; }
        // Gruppen und Container mit Flex oder Grid (Block-Kommentar mit Layout flex/grid oder Inline-Stil), noch nicht geschlossen
        $st = [];
        if (preg_match_all('#<!--\s*(/?)wp:group\b([^>]*?)-->|<(/?)div\b([^>]*)>#i', $vor, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $zu = ($x[1] ?? '') === '/' || (($x[3] ?? '') === '/');
                if ($zu) { array_pop($st); continue; }
                $attr = (string) (($x[2] ?? '') !== '' ? $x[2] : ($x[4] ?? ''));
                if (substr(trim((string) ($x[0] ?? '')), 0, 4) === '<!--') { $st[] = preg_match('#"type"\s*:\s*"(?:flex|grid)"|is-layout-(?:flex|grid)#i', $attr) ? 1 : 0; }
                else { $st[] = preg_match('#display\s*:\s*(?:flex|grid|inline-flex)|is-layout-(?:flex|grid)|wp-block-columns|wp-block-column\b#i', $attr) ? 1 : 0; }
            }
        }
        if (array_sum($st) > 0) { return 'in einem Container mit mehreren Spalten (Flex oder Grid)'; }
        return '';
    }

    /** Kurze, ehrliche Überschrift für den Grund, warum ein Paar nicht umgebaut wird (nicht immer „mitten im Satz“). */
    public static function paar_kurz_test(string $g): string { return self::paar_kurz($g); }

    public static function paar_kurz(string $grund): string {
        if (strpos($grund, 'Tabelle') !== false || strpos($grund, 'Spalte') !== false || strpos($grund, 'Container') !== false || strpos($grund, 'Kartenreihe') !== false) { return 'Steht in Tabelle/Spalte (bleibt)'; }
        if (strpos($grund, 'längerer Text') !== false || strpos($grund, 'Text oder andere') !== false) { return 'Textlink mitten im Satz'; }
        return 'Nicht sauber lösbar';
    }

    /** Warum ist um den Platzhalter [von, bis) kein eigener kurzer Absatz zu finden? Klartext für die Vorschau (statt immer „mitten im Satz“). */
    public static function paar_grund(string $c, int $von, int $bis, bool $ist_bild): string {
        $wer = $ist_bild ? 'Das Bild' : 'Der Textlink';
        $vor = substr($c, 0, $von); $ps = null; $o = strrpos($vor, '<p');
        while ($o !== false) { if (preg_match('#^<p(?:\s[^>]*)?>#i', substr($c, $o, 300))) { $ps = $o; break; } $o = $o > 0 ? strrpos($vor, '<p', $o - strlen($vor) - 1) : false; }
        if ($ps === null || stripos(substr($c, $ps, $von - $ps), '</p>') !== false) { return $wer . ' steht nicht in einem eigenen Absatz (z. B. in einer Liste, Tabelle, Spalte, Gruppe oder Überschrift)'; }
        $pe = stripos($c, '</p>', $bis); if ($pe === false) { return $wer . ' steht in einem Absatz ohne Ende'; }
        $innen = substr($c, $ps, $pe - $ps);
        $ohne = str_replace(substr($c, $von, $bis - $von), '', $innen);
        if (strpos($ohne, '[amz_') !== false || stripos($ohne, '<a ') !== false) { return 'Im Absatz ' . ($ist_bild ? 'des Bildes' : 'des Textlinks') . ' steht noch ein anderer Link'; }
        $rest = trim(html_entity_decode(strip_tags($ohne)));
        if (mb_strlen($rest) > 80) { return 'Im Absatz ' . ($ist_bild ? 'des Bildes' : 'des Textlinks') . ' steht ein längerer Text (' . mb_strlen($rest) . ' Zeichen, erlaubt sind 80)'; }
        return $wer . ' ist in einem Absatz, der sich nicht sauber lösen lässt';
    }

    /** Der ganze Absatz um einen Platzhalter, wenn daneben höchstens ein kurzer Restsatz steht (z. B. „Klick auf das Bild zum …“). @return ?array{0:int,1:int,2:bool} */
    public static function paar_absatz(string $c, int $von, int $bis, array $weg = []): ?array {
        $vor = substr($c, 0, $von);
        $ps = null; $o = strrpos($vor, '<p');
        while ($o !== false) { if (preg_match('#^<p(?:\s[^>]*)?>#i', substr($c, $o, 300))) { $ps = $o; break; } $o = $o > 0 ? strrpos($vor, '<p', $o - strlen($vor) - 1) : false; }
        if ($ps === null || stripos(substr($c, $ps, $von - $ps), '</p>') !== false) { return null; }
        $pe = stripos($c, '</p>', $bis);
        if ($pe === false) { return null; }
        $innen = substr($c, $ps, $pe - $ps);
        if (preg_match('#<p\b#i', substr($innen, 2))) { return null; }
        foreach ($weg as $w) { $innen = str_replace($w, '', $innen); }
        $ohne = str_replace(substr($c, $von, $bis - $von), '', $innen);
        $rest = trim(html_entity_decode(strip_tags($ohne)));
        if (mb_strlen($rest) > 80 && mb_strlen($rest) <= 220 && self::hinweissatz_beginn($rest)) { $rest = ''; }   // der bekannte Satz „Klick auf das Bild …“ (in jeder Sprache) darf länger sein
        if (mb_strlen($rest) > 80 || strpos($ohne, '[amz_') !== false || stripos($ohne, '<a ') !== false) { return null; }
        $e = $pe + 4; $s = $ps; $komm = false;
        if (preg_match('#<!--\s*wp:paragraph[^>]*-->\s*$#i', substr($c, max(0, $ps - 120), min(120, $ps)), $m1) && preg_match('#^\s*<!--\s*/wp:paragraph\s*-->#i', substr($c, $e, 60), $m2)) { $s = $ps - strlen($m1[0]); $e += strlen($m2[0]); $komm = true; }
        return [$s, $e, $komm];
    }

    /** Position des passenden </div> für ein offenes <div>, dessen Inhalt bei $von beginnt (verschachtelte Divs werden mitgezählt). */
    public static function div_ende(string $c, int $von): ?int {
        $tiefe = 1; $pos = $von;
        while (preg_match('#<(/?)div\b[^>]*>#i', $c, $m, PREG_OFFSET_CAPTURE, $pos)) {
            $tiefe += $m[1][0] === '/' ? -1 : 1;
            if ($tiefe === 0) { return $m[0][1]; }
            $pos = $m[0][1] + strlen($m[0][0]);
        }
        return null;
    }

    /** Eine Gruppe „sm-prods“ des Endblocks: jeder Kasten „sm-prod“ (Bild, Titel, Knöpfe, eBay) wird eine Karte. @return ?array{0:string,1:string[]} [Kartenblock, ASINs] oder null, wenn der Aufbau nicht eindeutig ist */
    public static function endblock_karten(string $inner): ?array {
        $karten = []; $alle = []; $off = 0; $rest = '';
        while (preg_match('#<div\b[^>]*\bclass=(["\'])(?:[^"\']*\s)?sm-prod(?:\s[^"\']*)?\1[^>]*>#i', $inner, $m, PREG_OFFSET_CAPTURE, $off)) {
            $s0 = $m[0][1]; $i0 = $s0 + strlen($m[0][0]); $e0 = self::div_ende($inner, $i0);
            if ($e0 === null) { return null; }
            $rest .= substr($inner, $off, $s0 - $off); $off = $e0 + 6;
            $p = substr($inner, $i0, $e0 - $i0);
            $as = []; $land = '';
            if (preg_match_all('#\[amz_(?:bild|link|produkt|karte)\b[^\]]*\basin="([A-Za-z0-9]{10})"([^\]]*)\]#i', $p, $mm, PREG_SET_ORDER)) {   // auch eine schon gesetzte Karte im Produktkasten gilt als Produkt (halb umgebauter Endblock)
                foreach ($mm as $x) { $as[strtoupper($x[1])] = 1; if ($land === '' && preg_match('#\bland="([a-z.]+)"#i', $x[2], $lm)) { $land = strtolower($lm[1]); } }
            }
            if (preg_match_all('#<a\b[^>]*href=(["\'])(.*?)\1#is', $p, $hh)) {
                foreach ($hh[2] as $u) { $r = SAB::umbau_url($u, true); if ($r) { $as[$r[1]] = 1; if ($land === '') { $land = $r[0]; } } }
            }
            if (count($as) > 1 && preg_match_all('#\[amz_karte\b[^\]]*\basin="([A-Za-z0-9]{10})"#i', $p, $kk_) && count(array_unique(array_map('strtoupper', $kk_[1]))) === 1) {   // der Kasten enthält schon eine Karte: sie bestimmt das Produkt, ein abweichender Link darin wird ignoriert
                $as = [strtoupper($kk_[1][0]) => 1]; SAB::$umbau_info[] = 'Endblock: Produktkasten mit Karte ' . strtoupper($kk_[1][0]) . ' und abweichendem Link: die Karte bestimmt das Produkt';
            }
            if (count($as) !== 1) { SAB::$umbau_abw[] = 'Endblock: ein Produktkasten hat ' . (count($as) ?: 'kein') . ' erkennbare Produkte, der Endblock wird nicht umgebaut'; return null; }
            $asin = (string) array_key_first($as); $alle[] = $asin;
            if (!SAB::tag($land !== '' ? $land : SAB::land(''))) { return null; }
            $titel = preg_match('#<p\b[^>]*\bclass=(["\'])[^"\']*\bsm-ptitle\b[^"\']*\1[^>]*>(.*?)</p>#is', $p, $tm) ? trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($tm[2]), ENT_QUOTES, 'UTF-8'))) : '';
            $ebay = '';
            if (preg_match('#\[amz_ebay\b([^\]]*)\](.*?)\[/amz_ebay\]#is', $p, $e)) {
                $at = array_change_key_case((array) shortcode_parse_atts(trim($e[1])), CASE_LOWER);
                $ebay = ' ebay="1"' . (!empty($at['host']) ? ' host="' . esc_attr((string) $at['host']) . '"' : '') . (!empty($at['campid']) ? ' campid="' . preg_replace('/\D/', '', (string) $at['campid']) . '"' : '') . (!empty($at['suche']) ? ' suche="' . str_replace(['"', '[', ']'], '', (string) $at['suche']) . '"' : '');
            } elseif (preg_match('#<a\b[^>]*href=(["\'])(https?://(?:www\.)?(ebay\.[a-z.]+)/[^"\']*)\1[^>]*>#i', $p, $e)) {
                parse_str((string) wp_parse_url(html_entity_decode($e[2]), PHP_URL_QUERY), $q);
                $ebay = ' ebay="1" host="www.' . strtolower($e[3]) . '"' . (!empty($q['campid']) ? ' campid="' . preg_replace('/\D/', '', (string) $q['campid']) . '"' : '') . (!empty($q['_nkw']) ? ' suche="' . str_replace(['"', '[', ']'], '', trim((string) $q['_nkw'])) . '"' : '');
            }
            $karten[] = '[amz_karte asin="' . $asin . '"' . ($land !== '' && $land !== SAB::land('') ? ' land="' . $land . '"' : '') . ($titel !== '' ? ' titel="' . str_replace(['"', '[', ']'], '', mb_substr($titel, 0, 120)) . '"' : '') . $ebay . ']';
        }
        $rest .= substr($inner, $off);
        if (!$karten || trim(preg_replace('#<!--.*?-->#s', '', $rest)) !== '') { return null; }   // fremder Inhalt neben den Produktkästen: nicht raten
        return ['[amz_karten]' . implode('', $karten) . '[/amz_karten]', $alle];
    }

    /**
     * Endblock am Artikelende: jede Produktgruppe „sm-prods“ (Kästen „sm-prod“ mit Bild, Titel, Knopf und eBay-Link) wird als Ganzes zu EINEM Kartenblock ([amz_karten] mit je einer [amz_karte]). Der Rahmen „sm-box“ und die Artikel-Empfehlungen bleiben.
     * @param string $nur nur die Gruppe, die dieses Produkt enthält (Klick auf „Karte“ im Frontend)
     * @return array{0:string,1:int} [neuer Text, Zahl der umgebauten Gruppen]
     */
    public static function endblock_zu_karten(string $c, string $nur = ''): array {
        $nt = 0;
        if ($nur === '' && stripos($c, '<table') !== false && stripos($c, '[amz_') !== false && get_option('sab_karten_umbau') !== '0') {   // Produkttabellen mit Plugin-Platzhaltern (Bild, Titel, Textlink, Rezensionen, eBay): je Spalte eine Karte, solange Bild und Textlink noch beieinander stehen
            $c = preg_replace_callback('#<table\b.*?</table>#is', function ($t) use (&$nt) {
                if (stripos($t[0], '[amz_') === false) { return $t[0]; }
                $neu = self::tabelle_zu_karten_platzhalter($t[0]);
                if ($neu === null) { return $t[0]; }
                $nt++; SAB::$umbau_info[] = 'Produkttabelle mit Platzhaltern wird zu Karten (je Spalte eine Karte)'; return $neu;
            }, $c) ?? $c;
        }
        [$c, $ng] = self::endblock_gruppen($c, $nur);
        return [$c, $ng + $nt];
    }

    public static function endblock_gruppen(string $c, string $nur = ''): array {
        if (stripos($c, 'sm-prod') === false || get_option('sab_endblock_umbauen', '1') === '0') { return [$c, 0]; }
        $n = 0; $off = 0;
        while (preg_match('#<div\b[^>]*\bclass=(["\'])(?:[^"\']*\s)?sm-prods(?:\s[^"\']*)?\1[^>]*>#i', $c, $m, PREG_OFFSET_CAPTURE, $off)) {
            $s0 = $m[0][1]; $i0 = $s0 + strlen($m[0][0]); $e0 = self::div_ende($c, $i0);
            if ($e0 === null) { break; }
            $off = $e0 + 6;
            $r = self::endblock_karten(substr($c, $i0, $e0 - $i0));
            if ($r === null || ($nur !== '' && !in_array(strtoupper($nur), $r[1], true))) { continue; }
            $c = substr($c, 0, $s0) . $r[0] . substr($c, $e0 + 6); $n++; $off = $s0 + strlen($r[0]);
            SAB::$umbau_info[] = 'Endblock: Produktgruppe mit ' . count($r[1]) . ' Produkten (' . implode(', ', $r[1]) . ') wird als Ganzes zu Karten, mit Titel und eBay-Link';
        }
        return [$c, $n];
    }

    /** Lesbarer Code: Kartenblöcke stehen mit Leerzeile zu den Nachbarblöcken (für Menschen und Maschinen leichter zu lesen, die Ausgabe auf der Seite ändert sich nicht). */
    public static function karten_luft(string $c): string {
        $c = preg_replace('#(</(?:p|h[1-6]|div|figure|table|ul|ol|blockquote)>|-->)[ \t]*(\[amz_karten\b)#i', "$1\n\n$2", $c) ?? $c;
        $c = preg_replace('#(\[/amz_karten\])[ \t]*(<(?:p|h[1-6]|div|figure|table|ul|ol|blockquote|!--)\b|<!--)#i', "$1\n\n$2", $c) ?? $c;
        return $c;
    }

    /** Beginnt der Text mit dem Hinweissatz „Klick auf das Bild führt zum …“ (DE, ES, FR, IT, EN)? */
    public static function hinweissatz_beginn(string $t): bool {
        $t = mb_strtolower(trim($t));
        foreach (SAB::EINZEL_TEXT as $et) { $b = mb_strtolower(rtrim((string) $et[0])); if ($b !== '' && mb_strpos($t, $b) === 0) { return true; } }
        return (bool) preg_match('/^(?:klick(?:e)?\s+auf\s+das\s+bild|clic\s+en\s+la\s+imagen|clic\s+sur\s+l.image|clicca\s+sull.immagine|click(?:ing)?\s+(?:on\s+)?the\s+image)/iu', $t);
    }

    /** Steht direkt vor Position $pos eine kurze Überschrift/Fettzeile ohne Link, die zum Produkt passt? @return ?array{0:int,1:string} [Start, Text] */
    public static function titel_davor(string $c, int $pos, string $asin, string $linktext): ?array {
        $fenster = max(0, $pos - 600); $vor = substr($c, $fenster, $pos - $fenster);
        // Satz mit einem Titel in Anführungszeichen direkt vor dem Doppelpunkt („… im Buch „Chanting from the heart: Sutras and Chants“:“): der Titel in den Anführungszeichen wird Kartentitel, der Satz bleibt stehen
        if (preg_match('#(?:<hr\b[^>]*>|</p>|</h[1-6]>)\s*((?:(?!<hr|<p\b|<h[1-6]|\[amz_|<a\b)[^<]){3,400}?)\s*(?:<hr\b[^>]*>\s*)?$#isu', $vor, $q_) || preg_match('#<p\b[^>]*>((?:(?!</?p\b|\[amz_|<a\b).){3,400}?)</p>\s*(?:<!--[^>]*-->\s*)?(?:<hr\b[^>]*>\s*)?$#isu', $vor, $q_)) {
            $qt = trim(html_entity_decode(strip_tags((string) $q_[1]), ENT_QUOTES, 'UTF-8'));
            if (preg_match('/[„“"]([^„“”"]{3,110})[“”"]\s*:\s*$/u', $qt, $qq_)) { return [$pos, trim($qq_[1])]; }
        }
        // Der Block unmittelbar über dem Bild ist der Titel des Bildes: Überschrift (h2 bis h6), fette Zeile oder zentrierte kurze Zeile.
        // Kein Wortvergleich mit dem Linktext mehr: eigene Titel dürfen frei formuliert sein.
        $re = '#(?:<!--\s*wp:(?:heading|paragraph)[^>]*-->\s*)?(?:<(h[2-6])\b[^>]*>((?:(?!</h[1-6]>).)*?)</\1>|<p\b([^>]*)>((?:(?!</?p\b).)*?)</p>)\s*(?:<!--\s*/wp:(?:heading|paragraph)\s*-->\s*)?$#is';
        if (!preg_match($re, $vor, $m, PREG_OFFSET_CAPTURE)) { return null; }
        $kopf = ($m[2][0] ?? '') !== '';
        $inner = $kopf ? $m[2][0] : ($m[4][0] ?? '');
        if (preg_match('#<a\b[^>]*href=["\'][^"\']*(?:amazon\.|amzn\.|a\.co/|link\.amazon|ebay\.)#i', $inner) || stripos($inner, '[amz_') !== false || stripos($inner, '<img') !== false) { return null; }   // Link auf eine eigene Seite im Titel („Slug Collars | …“, nur ein Teil verlinkt) ist erlaubt, ein Amazon-/eBay-Link nicht
        $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($inner), ENT_QUOTES, 'UTF-8')));
        if ($t === '' || mb_strlen($t) > 120) { return null; }
        if (stripos($inner, '<a ') !== false) { SAB::$umbau_info[] = 'Der alte Titel „' . mb_substr($t, 0, 50) . '“ enthielt einen Link auf eine eigene Seite; mit dem alten Titel über der Karte entfällt dieser Link (bitte bei Bedarf an anderer Stelle im Text verlinken)'; }
        if ($kopf && in_array(strtolower((string) $m[1][0]), ['h2', 'h3'], true)) {   // h2/h3 gliedern den Artikel: nur als Titel nehmen, wenn sie zum Produkt passen (sonst bliebe die Gliederung nicht stehen)
            $norm = static function (string $x): array { return array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($x)), static function ($w) { return mb_strlen($w) > 2; })); };
            $tw = $norm($t); $ok = false;
            foreach ([$linktext, (string) (SAB::produkte()[$asin] ?? '')] as $k) { $kw = $norm($k); if ($tw && $kw && ($g = count(array_intersect($tw, $kw))) > 0 && $g >= 0.6 * min(count($tw), count($kw))) { $ok = true; } }
            if (!$ok) { return null; }
        }
        if (!$kopf) {   // Absatz: nur wenn er wie ein Titel aussieht (fett oder zentriert, kurz, kein Satz mit Punkt am Ende)
            $fett = preg_match('#<(?:strong|b)\b#i', $inner) === 1;
            $mitte = preg_match('#text-align\s*:\s*center|has-text-align-center|aligncenter#i', (string) ($m[3][0] ?? '')) === 1;
            if (!$fett && !$mitte) { return null; }
            if (mb_strlen($t) > 100 || (preg_match('/[.;]$/u', $t) && !preg_match('/\b(?:etc|usw|bzw|ca|inkl|ggf|z\. ?B)\.$/iu', $t) && strpos($t, '|') === false)) { return null; }   // Satz mit Punkt ist kein Titel; „… für Kleinmeisen etc.“ oder ein Titel mit senkrechtem Strich schon
            $t = rtrim($t, " \t:");   // „Selbstklebendes Kupferband:“ ist ein Titel; der Doppelpunkt gehört nicht in den Kartentitel
            if ($t === '') { return null; }
        }
        return [$fenster + $m[0][1], $t];
    }

    /** Steht über dem Bild noch ein Text, der wie ein Titel aussieht (Überschrift, fette oder zentrierte kurze Zeile), den titel_davor() nicht als Titel genommen hat? Dann würde die Karte einen zweiten Titel bekommen. @return string der verdächtige Text oder '' */
    public static function titel_verdacht(string $c, int $pos): string {
        $fenster = max(0, $pos - 600); $vor = substr($c, $fenster, $pos - $fenster);
        $re = '#(?:<!--\s*wp:(?:heading|paragraph)[^>]*-->\s*)?(?:<(h[2-6])\b[^>]*>((?:(?!</h[1-6]>).)*?)</\1>|<p\b([^>]*)>((?:(?!</?p\b).)*?)</p>)\s*(?:<!--\s*/wp:(?:heading|paragraph)\s*-->\s*)?$#is';
        if (!preg_match($re, $vor, $m)) { return ''; }
        $kopf = ($m[2] ?? '') !== ''; $inner = $kopf ? $m[2] : ($m[4] ?? '');
        if (stripos($inner, '[amz_') !== false || stripos($inner, '<img') !== false) { return ''; }
        $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($inner), ENT_QUOTES, 'UTF-8')));
        if ($t === '' || mb_strlen($t) > 140) { return ''; }
        if (!$kopf && preg_match('#<(?:strong|b)\b#i', $inner) !== 1 && preg_match('#text-align\s*:\s*center|has-text-align-center|aligncenter#i', (string) ($m[3] ?? '')) !== 1) { return ''; }
        return $t;
    }

    /**
     * Bild und Textlink desselben Produkts, die getrennt im Artikel stehen ([amz_bild] und kurz danach [amz_link]), werden EINE Einzelkarte
     * (Titel, Bild, „Klick auf das Bild führt zum Angebot bei Amazon“ als ein Link). Nur wenn der Textlink in einem eigenen kurzen Absatz steht.
     * @return array{0:string,1:int}
     */
    public static function paare_zu_einzelkarten(string $c, string $nur = '', bool $erzwingen = false): array {   // $nur: nur dieses Produkt (Klick auf „Karte“ im Frontend), $erzwingen: auch ohne erkannten Titel und bei Textlink im Satz
        if (get_option('sab_paare_umbauen', '1') === '0' || stripos($c, '[amz_link') === false || stripos($c, '[amz_bild') === false) { return [$c, 0]; }
        $n = 0; $versucht = []; $titel_asin = [];
        for ($runde = 0; $runde < 60; $runde++) {
            if (!preg_match_all('#\[amz_bild\b([^\]]*)\basin="([A-Za-z0-9]{10})"([^\]]*)\].*?\[/amz_bild\]#is', $c, $A, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) { break; }
            if (!preg_match_all('#\[amz_link\b[^\]]*\basin="([A-Za-z0-9]{10})"[^\]]*\](.*?)\[/amz_link\]#is', $c, $B, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) { break; }
            $getan = false;
            foreach ($A as $a) {
                $aoff = $a[0][1]; $aend = $aoff + strlen($a[0][0]); $asin = strtoupper($a[2][0]);
                if ($nur !== '' && $asin !== strtoupper($nur)) { continue; }
                foreach ($B as $b) {
                    $boff = $b[0][1];
                    if ($boff < $aend) { continue; }
                    $fremd = strtoupper($b[1][0]) !== $asin;
                    if ($fremd && !self::fremdlink_passt($c, $A, $B, $aend, $boff, $asin, strtoupper($b[1][0]))) { continue; }
                    $lueck = substr($c, $aend, $boff - $aend); $gt = null;
                    if ($boff - $aend <= 1500 && preg_match('#^(?:\s|<!--.*?-->|</p>|</figure>|</div>)*(?:<(h[2-5])\b[^>]*>(.*?)</\1>|<p\b[^>]*>\s*<(?:strong|b)>(.*?)</(?:strong|b)>\s*</p>)(?:\s|<!--.*?-->)*(?:<p\b[^>]*>[^<]*)?$#is', $lueck, $lm) && stripos($lm[0], '<a ') === false && stripos($lm[0], '[amz_') === false) {   // Titel steht ZWISCHEN Bild und Textlink: wird Kartentitel
                        $gtt = trim(html_entity_decode(strip_tags($lm[2] !== '' ? $lm[2] : ($lm[3] ?? '')), ENT_QUOTES, 'UTF-8'));
                        if ($gtt !== '' && mb_strlen($gtt) <= 120) { $gt = $gtt; }
                    }
                    if ($gt === null && ($boff - $aend > 1500 || preg_match('#<hr|<h[1-6]\b|\[amz_(?:karte|karten|produkt|bild)\b|\[/amz_karten#i', $lueck))) { break; }
                    $sig = md5($a[0][0] . $b[0][0]) . ":" . $aoff;
                    if (isset($versucht[$sig])) { break; }
                    $versucht[$sig] = 1;
                    $klein = false;
                    if (($sp = self::in_spalten($c, $aoff)) !== '' && !self::umbau_ok('spalte:' . $asin) && $nur === '' && !$erzwingen && self::nachbar_produkt($c, $aoff, $asin)) { $klein = true; $sp = ''; SAB::$umbau_info[] = 'Produkt ' . $asin . ' steht neben einem anderen Produkt: es wird eine kleine Karte wie die Nachbarkarte, keine große Einzelkarte'; }
                    if ($sp !== '' && !self::umbau_ok('spalte:' . $asin)) {   // große Einzelkarte nur, wenn das Produkt allein steht: in Zweierboxen bleibt es, wie es ist
                        $text0 = mb_substr(trim(html_entity_decode(strip_tags($b[2][0]))), 0, 40);
                        $grund = 'Das Produkt steht ' . $sp . '. Eine große Einzelkarte würde das Layout verschieben, deshalb bleibt es unverändert';
                        $msg = 'Bild und Textlink („' . $text0 . '“) zu ' . $asin . ' nicht umgebaut: ' . $grund . '.';
                        SAB::$umbau_keys[SAB::$umbau_abw[] = $msg] = 'spalte:' . $asin; SAB::$paare_log[$asin] = ['schwierig', '', $text0, '', $grund, $msg];
                        continue 2;
                    }
                    $bend = $boff + strlen($b[0][0]);
                    $text = mb_substr(trim(html_entity_decode(strip_tags($b[2][0]))), 0, 40);
                    $ebl = self::ebay_im_absatz($c, min($aoff, $boff), $bend, $asin);   // eBay-Link im Hinweissatz („… (eBay)“): wandert in die Karte, der Satz entfällt ganz
                    $ebw = array_column($ebl, 0);
                    $as = self::paar_absatz($c, $aoff, $aend, array_merge([$b[0][0]], $ebw));   // Bild und Textlink im selben Absatz
                    $same = $as !== null && $boff < $as[1];
                    if ($same) { $as_ = $as; $bs = null; }
                    else { $as_ = self::paar_huelle($c, $aoff, $aend); $bs = self::paar_absatz($c, $boff, $bend, $ebw); }
                    $nurtext = false;
                    if ($as_ === null || (!$same && $bs === null)) {
                        $wahl = ((array) get_option('sab_paar_wahl', []))[$asin] ?? '';
                        if (($wahl === 'text' || $erzwingen) && $as_ !== null && !$same) { $nurtext = true; $bs = null; }   // Karte ersetzt das Bild, der Textlink bleibt als normaler Text im Satz
                        else {
                            if (self::umbau_ok('satz:' . $asin)) { continue 2; }
                            $ctx = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('#\[amz_link\b[^\]]*\](.*?)\[/amz_link\]#is', '»$1«', substr($c, max(0, $boff - 140), 300))))));
                            $grund = $as_ === null ? 'Das Bild steht nicht allein in seinem Absatz oder Block (z. B. Text oder andere Elemente direkt daneben)' : self::paar_grund($c, $boff, $bend, false);
                            if (($kl_ = self::tabelle_kurzlink($c, $aoff)) !== '') { $grund = 'Die Tabelle enthält einen Kurzlink (' . preg_replace('#^https?://#', '', $kl_) . '), den das Plugin nicht auflösen kann; deshalb kann sie nicht zu Karten werden. Bitte den Kurzlink durch ASIN oder vollen Amazon-Link ersetzen, dann wird die ganze Tabelle zu Karten und ein eigenes Foto in der Spalte bleibt erhalten'; }
                            $msg = 'Bild und Textlink („' . $text . '“) zu ' . $asin . ' stehen getrennt und lassen sich nicht sicher zusammenführen: ' . $grund . '.';
                            SAB::$umbau_keys[SAB::$umbau_abw[] = $msg] = 'satz:' . $asin; SAB::$paare_log[$asin] = ['schwierig', '', $text, $ctx, $grund, $msg];
                            continue 2;
                        }
                    }
                    $zl = null;   // eigener Absatz „Alternative Angebote bei eBay.“ direkt unter dem Hinweissatz: gehört zur Karte
                    if (!$nurtext) { $zl = self::ebay_zeile_danach($c, $same ? $as_[1] : $bs[1], $asin); if ($zl && !$ebl) { $ebl = [['', $zl[1], $zl[2]]]; $ebw = []; } }
                    $land = preg_match('#\bland="([a-z.]+)"#i', $a[1][0] . ' ' . $a[3][0], $lm) ? ' land="' . strtolower($lm[1]) . '"' : '';
                    $tag = preg_match('#\btag="([A-Za-z0-9\-]{3,40})"#', $a[1][0] . ' ' . $a[3][0], $tm) ? ' tag="' . $tm[1] . '"' : '';
                    $karte = '[amz_karten][amz_karte asin="' . $asin . '"' . $land . $tag . ' stil="einzel"][/amz_karten]';
                    if ($ebl && ($same || $bs !== null)) {   // der eBay-Link des Hinweissatzes gehört jetzt der Karte
                        $e0 = $ebl[0]; $ea = ' ebay="1"';
                        foreach (['host', 'campid', 'suche', 'customid'] as $ek) { if (($e0[1][$ek] ?? '') !== '') { $ea .= ' ' . $ek . '="' . esc_attr($e0[1][$ek]) . '"'; } }
                        if (($e0[2] ?? '') !== '') { $ea .= ' ebay_text="' . esc_attr(mb_substr($e0[2], 0, 40)) . '"'; }
                        $karte = str_replace(' stil="einzel"', $ea . ' stil="einzel"', $karte);
                        SAB::$umbau_info[] = 'Hinweissatz zu ' . $asin . ' mit Amazon- und eBay-Link entfällt, der eBay-Link („' . mb_substr($e0[2], 0, 30) . '“) steht jetzt an der Karte';
                    }
                    $alt = self::titel_davor($c, $as_[0], $asin, $text);   // alter Titel direkt über dem Bild: die Karte hat ihren eigenen
                    $eigen = trim((string) (((array) get_option('sab_paar_titel', []))[$asin] ?? ''));
                    if ($eigen === '' && $gt !== null) { $eigen = $gt; }
                    if ($eigen === '' && $alt) { $eigen = (string) $alt[1]; }   // der Titel, der über dem Bild stand, ist der Kartentitel (kein automatisch erzeugter)
                    if ($eigen === '' && isset($titel_asin[$asin])) { $eigen = $titel_asin[$asin]; SAB::$umbau_info[] = 'Dasselbe Produkt ' . $asin . ' steht noch einmal ohne Titel: die Karte nimmt den Titel der ersten Stelle („' . mb_substr($eigen, 0, 50) . '“)'; }
                    elseif ($eigen !== '') { $titel_asin[$asin] = $eigen; }
                    if ($eigen !== '') { $karte = str_replace(' stil="einzel"', ' titel="' . esc_attr($eigen) . '" stil="einzel"', $karte); }
                    if ($klein) { $karte = str_replace(' stil="einzel"', '', $karte); }
                    if ($eigen === '' && !$alt && trim((string) (SAB::produkte()[$asin] ?? '')) !== '') { SAB::$umbau_info[] = 'Kein Titel über dem Bild bei ' . $asin . ': die Karte zeigt den Kurznamen aus der Produktliste („' . mb_substr(trim((string) SAB::produkte()[$asin]), 0, 60) . '“)'; }   // Kurzname aus „Produkte und Ersatzlisten“ (Handdaten) ersetzt den fehlenden Titel; die Karte folgt späteren Änderungen am Kurznamen
                    if (!$alt && $gt === null && !$erzwingen && !self::umbau_ok('paar:' . $asin) && ($vd_ = self::titel_verdacht($c, $as_[0])) !== '') {   // über dem Bild steht ein Titel, der nicht erkannt wurde: nicht still einen zweiten Titel in die Karte setzen
                        $msg = 'Bild und Textlink („' . $text . '“) zu ' . $asin . ': über dem Bild steht „' . mb_substr($vd_, 0, 60) . '“, das wie ein Titel aussieht, aber nicht als Titel erkannt wurde. Die Karte würde einen zweiten Titel bekommen, deshalb nicht umgewandelt. Unten den Titel eintragen oder bestätigen.';
                        SAB::$umbau_keys[SAB::$umbau_abw[] = $msg] = 'paar:' . $asin; SAB::$paare_log[$asin] = ['titel_fehlt', '', $text];
                        continue 2;
                    }
                    if (!$alt && $eigen === '' && !$erzwingen && get_option('sab_paar_ohne_titel', '0') !== '1' && !self::umbau_ok('paar:' . $asin) && trim((string) (SAB::produkte()[$asin] ?? '')) === '') {   // kein Titel erkannt: nicht raten, Redakteur entscheidet in der Vorschau
                        $msg = 'Bild und Textlink („' . $text . '“) zu ' . $asin . ': über dem Bild wurde kein Titel erkannt, nicht umgewandelt. Unten den Titel eintragen oder bestätigen.';
                        SAB::$umbau_keys[SAB::$umbau_abw[] = $msg] = 'paar:' . $asin; SAB::$paare_log[$asin] = ['titel_fehlt', '', $text];
                        continue 2;
                    }
                    SAB::$paare_log[$asin] = ['karte', $alt ? $alt[1] : $eigen, $text];
                    if ($alt) { $as_[0] = $alt[0]; SAB::$umbau_info[] = 'Alter Titel „' . mb_substr($alt[1], 0, 50) . '“ über der Karte entfernt (die Karte zeigt ihn selbst)'; self::namen_merken([$asin => $alt[1]]); }
                    if ($as_[2]) { $karte = "<!-- wp:shortcode -->\n" . $karte . "\n<!-- /wp:shortcode -->"; }
                    if ($nurtext) { $c = substr($c, 0, $as_[0]) . $karte . ($gt !== null ? '' : substr($c, $as_[1], $boff - $as_[1])) . $b[2][0] . substr($c, $bend); }
                    elseif ($same) { $c = substr($c, 0, $as_[0]) . $karte . substr($c, $as_[1]); }
                    else { $c = substr($c, 0, $as_[0]) . $karte . ($gt !== null ? '' : substr($c, $as_[1], $bs[0] - $as_[1])) . substr($c, $bs[1]); }
                    if ($zl) {   // die eBay-Zeile unter der Karte entfällt (der Link steckt jetzt in der Karte)
                        $kz = strpos($c, $karte, $as_[0]);
                        if ($kz !== false) { $kze = $kz + strlen($karte); $nz = self::ebay_zeile_danach($c, $kze, $asin); if ($nz) { $c = substr($c, 0, $kze) . substr($c, $kze + $nz[0]); SAB::$umbau_info[] = 'Zeile „' . mb_substr($zl[2], 0, 40) . '“ unter dem Hinweissatz entfällt, der eBay-Link steht jetzt an der Karte'; } }
                    }
                    $kp = strpos($c, $karte, $as_[0]);   // Satzpunkt, der hinter dem Textlink stehen blieb, mit entfernen
                    if ($kp !== false) {
                        $ke = $kp + strlen($karte);
                        $c = substr($c, 0, $ke) . preg_replace('#^(?:\s*<br\s*/?>)*\s*[.!]+(?=\s*(?:<|$))|^\s*(?:<!--\s*wp:paragraph[^>]*-->\s*)?<p\b[^>]*>\s*[.!]+\s*</p>(?:\s*<!--\s*/wp:paragraph\s*-->)?#i', '', substr($c, $ke), 1);
                    }
                    $n++; SAB::$umbau_info[] = 'Bild und Textlink' . ($text !== '' ? ' („' . $text . '“)' : '') . ' zu ' . $asin . ' zu einer Einzelkarte zusammengeführt' . ($fremd ? ' (Achtung: der Textlink führte zu ' . strtoupper($b[1][0]) . ', einem anderen Produkt als das Bild; die Karte nimmt das Bildprodukt ' . $asin . ')' : '');
                    $getan = true; break 2;
                }
            }
            if (!$getan) { break; }
        }
        return [$c, $n];
    }

    /** Bild und Textlink mit UNTERSCHIEDLICHER ASIN gehören trotzdem zusammen, wenn der Textlink der nächste Link nach dem Bild ist, im Hinweissatz („Klick auf das Bild …“) steht und weder das Bild einen eigenen Textlink noch der Textlink ein eigenes Bild hat. */
    public static function fremdlink_passt(string $c, array $A, array $B, int $aend, int $boff, string $asin, string $basin): bool {
        foreach ($B as $b2) { $o = $b2[0][1]; if ($o > $aend && $o < $boff) { return false; } if ($o > $aend && $o - $aend <= 1500 && strtoupper($b2[1][0]) === $asin) { return false; } }   // dazwischen oder danach hat das Bild einen eigenen Textlink
        foreach ($A as $a2) { if (strtoupper($a2[2][0]) === $basin) { return false; } if ($a2[0][1] > $aend && $a2[0][1] < $boff) { return false; } }   // der Textlink hat ein eigenes Bild, oder ein anderes Bild liegt dazwischen
        $vor = substr($c, max(0, $boff - 400), min(400, $boff)); $po = strripos($vor, '<p');
        $satz = trim(html_entity_decode(strip_tags($po === false ? $vor : substr($vor, $po))));
        return $satz !== '' && self::hinweissatz_beginn($satz);
    }

    /** Analyse (nur Lesen): je ASIN Anzahl Stellen und Artikel, und was bereits im Plugin läuft. */
    public static function umbau_analyse(): array {
        global $wpdb;
        $out = ['asins' => [], 'artikel' => 0, 'kurz' => 0, 'fertig' => 0];
        if (!isset($wpdb)) { return $out; }
        $rows = $wpdb->get_results("SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status='publish' AND post_type IN ('post','page') AND post_content LIKE '%amazon.%'", ARRAY_A);
        foreach ((array) $rows as $r) {
            $c = (string) $r['post_content'];
            $out['fertig'] += preg_match_all('#\[amz_(?:bild|link|produkt)\b#', $c);
            $c = preg_replace('#\[amz_(bild|produkt|link)\b[^\]]*\].*?\[/amz_\1\]#is', '', $c);
            $out['kurz'] += preg_match_all('#href=["\']https?://amzn\.to/#i', $c);
            if (!preg_match_all('#<a\b[^>]*href=(["\'])(.*?)\1#is', $c, $m)) { continue; }
            $hat = false;
            foreach ($m[2] as $url) {
                $u = SAB::umbau_url($url);
                if (!$u) { continue; }
                $hat = true;
                $k = $u[1] . '|' . $u[0];
                $out['asins'][$k] = $out['asins'][$k] ?? ['asin' => $u[1], 'land' => $u[0], 'stellen' => 0, 'artikel' => []];
                $out['asins'][$k]['stellen']++;
                $out['asins'][$k]['artikel'][(int) $r['ID']] = $r['post_title'];
            }
            if ($hat) { $out['artikel']++; }
        }
        uasort($out['asins'], fn($a, $b) => $b['stellen'] <=> $a['stellen']);
        return $out;
    }

    /** Ein Durchgang: nächste Artikel umbauen, Original vorher in der Meta-Sicherung ablegen. */
    public static function umbau_lauf(string $nur): string {
        global $wpdb;
        if (!isset($wpdb)) { return 'Keine Datenbank.'; }
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_status='publish' AND p.post_type IN ('post','page') AND (p.post_content LIKE %s OR p.post_content LIKE %s OR p.post_content LIKE '%%link.amazon%%')
             AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key='_sab_umbau_geprueft' AND m.meta_value=%s) ORDER BY p.ID LIMIT %d",
            '%amazon.%', '%amzn.%', $nur !== '' ? $nur : 'alle', SAB::UMBAU_PROSEITE));
        $geaendert = 0; $links = 0; $skip = 0; SAB::$umbau_abw = []; SAB::$umbau_info = []; SAB::$skip_gruende = [];
        foreach ((array) $ids as $id) {
            $post = get_post((int) $id);
            if (!$post) { continue; }
            [$n, $sk, $gea] = self::umbau_artikel((int) $id, $nur);
            $links += $n; $skip += $sk; $geaendert += $gea;
        }
        delete_transient('sab_alle_asins');
        $rest = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_status='publish' AND p.post_type IN ('post','page') AND (p.post_content LIKE %s OR p.post_content LIKE %s OR p.post_content LIKE '%%link.amazon%%')
             AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key='_sab_umbau_geprueft' AND m.meta_value=%s)",
            '%amazon.%', '%amzn.%', $nur !== '' ? $nur : 'alle'));
        return count((array) $ids) . ' Artikel geprüft, ' . $geaendert . ' geändert, ' . $links . ' Links umgebaut'
             . ($skip ? ', ' . $skip . ' Links übersprungen: ' . (SAB::$skip_gruende ? implode(' | ', array_slice(array_unique(SAB::$skip_gruende), 0, 8)) : 'Grund unbekannt') : '')
             . '. ' . ($rest ? 'Noch ' . $rest . ' Artikel offen: bitte nochmal klicken.' : 'Fertig.')
             . (SAB::$umbau_info ? ' Nach dem Bild angepasst: ' . implode(' | ', array_slice(array_unique(SAB::$umbau_info), 0, 8)) . '.' : '')
             . (SAB::$umbau_abw ? ' NICHT umgebaut wegen Abweichung (bitte von Hand klären): ' . implode(' | ', array_slice(array_unique(SAB::$umbau_abw), 0, 8)) . '.' : '');
    }

    /** Bisherige Titeltexte als Kurznamen in der Produktliste merken (nur wo noch keiner steht); so bleibt der Wortlaut des Artikels erhalten. */
    public static function namen_merken(array $neu): void {
        if (!$neu) { return; }
        $vorhanden = SAB::produkte(); $zeilen = trim((string) get_option('sab_produkte', ''));
        foreach ($neu as $asin => $name) {
            if (($vorhanden[$asin] ?? '') !== '') { continue; }
            $name = trim(str_replace(['|', "\n", "\r"], ' ', $name));
            $zeilen = preg_replace('/^' . preg_quote($asin, '/') . '\s*(\|.*)?$/m', '', $zeilen);
            $zeilen = trim($zeilen . "\n" . $asin . ' | ' . $name);
        }
        update_option('sab_produkte', trim(preg_replace('/\n{2,}/', "\n", $zeilen)));
    }

    /** Findet einen [amz_…]-Platzhalter innerhalb eines HTML-Tags (z. B. in src, href, data-src); liefert einen kurzen Ausschnitt oder ''. */
    public static function platzhalter_im_tag(string $c): string {
        return preg_match('#<[a-z][a-z0-9]*\b(?:[^>\[]|\[(?!amz_))*\[amz_[^>]*>#i', $c, $m) ? mb_substr($m[0], 0, 120) : '';
    }

    /** Holt für alle neu entstehenden Plugin-Platzhalter die Produktdaten und nennt die ASINs, die danach kein Bild hätten. @return string[] */
    public static function umbau_bildpruefung(string $alt, string $neu): array {
        $land = SAB::land(''); $ohne = []; $geholt = 0;
        $vorher = []; if (preg_match_all('/\[amz_(?:produkt|bild)\b[^\]]*\basin="([A-Za-z0-9]{10})"/', $alt, $m0)) { $vorher = array_flip(array_map('strtoupper', $m0[1])); }
        if (!preg_match_all('/\[amz_(?:produkt|bild)\b[^\]]*\basin="([A-Za-z0-9]{10})"/', $neu, $m)) { return []; }
        foreach (array_unique(array_map('strtoupper', $m[1])) as $a) {
            if (isset($vorher[$a])) { continue; }
            $a = SAB::getauscht($a);
            if (get_option('sab_weg_umbauen', '1') === '1' && SAB::asin_weg($a, $land)) { continue; }   // unbekanntes Produkt: Platzhalter statt Abbruch
            if (!get_transient("sab_{$land}_{$a}")) { if ($geholt >= 25) { continue; } $geholt++; }
            if (!SAB::hat_bild(SAB::produkt($a, $land, false, true))) { $ohne[] = $a; }
        }
        return $ohne;
    }

    public static function umbau_artikel(int $id, string $nur = ''): array {
        $post = get_post($id);
        if (!$post) { return [0, 0, 0]; }
        SAB::$kurz_offen = 0;
        SAB::$neue_namen = [];
        $abw0 = count(SAB::$umbau_abw); $info0 = count(SAB::$umbau_info); $skg0 = count(SAB::$skip_gruende);
        [$neu, $n, $sk] = self::umbau_text((string) $post->post_content, $nur);
        for ($i = $abw0; $i < count(SAB::$umbau_abw); $i++) { SAB::$umbau_abw[$i] = $post->post_title . ': ' . SAB::$umbau_abw[$i]; }
        for ($i = $skg0; $i < count(SAB::$skip_gruende); $i++) { SAB::$skip_gruende[$i] = $post->post_title . ': ' . SAB::$skip_gruende[$i]; }
        for ($i = $info0; $i < count(SAB::$umbau_info); $i++) { SAB::$umbau_info[$i] = $post->post_title . ': ' . SAB::$umbau_info[$i]; }
        $gea = 0;
        if ($n > 0 && $neu !== $post->post_content) {
            if (self::platzhalter_im_tag($neu) && !self::platzhalter_im_tag((string) $post->post_content)) {   // Platzhalter innerhalb eines HTML-Tags (Attribut) gibt WordPress nicht aus
                SAB::$umbau_abw[] = $post->post_title . ': NICHT umgebaut, weil ein Platzhalter in einem HTML-Attribut gelandet wäre (' . self::platzhalter_im_tag($neu) . ').';
                return [0, $sk, 0];
            }
            $ohne = self::umbau_bildpruefung((string) $post->post_content, $neu);
            if ($ohne) {   // nie umbauen, wenn danach irgendwo ein Produktbild fehlen würde
                SAB::$umbau_abw[] = $post->post_title . ': NICHT umgebaut, weil für ' . implode(', ', $ohne) . ' bei Amazon kein Bild geliefert wird. Dort bitte zuerst das Produkt ersetzen.';
                return [0, $sk, 0];
            }
            self::namen_merken(SAB::$neue_namen);
            if (get_post_meta($id, '_sab_umbau_backup', true) === '') { update_post_meta($id, '_sab_umbau_backup', wp_slash($post->post_content)); }
            wp_update_post(['ID' => $id, 'post_content' => wp_slash($neu)]);
            $gea = 1;
        }
        if (SAB::$kurz_offen === 0) { update_post_meta($id, '_sab_umbau_geprueft', $nur !== '' ? $nur : 'alle'); }  // sonst beim nächsten Klick weitermachen
        delete_transient('sab_alle_asins');
        return [$n, $sk, $gea];
    }

    /** Ein Artikel zurück auf den Zustand vor dem Umbau. */
    public static function umbau_zurueck_artikel(int $id): string {
        $alt = get_post_meta($id, '_sab_umbau_backup', true);
        if ($alt === '' || $alt === false) { return 'Für diesen Artikel gibt es keine Sicherung.'; }
        wp_update_post(['ID' => $id, 'post_content' => wp_slash($alt)]);
        delete_post_meta($id, '_sab_umbau_backup'); delete_post_meta($id, '_sab_umbau_geprueft');
        delete_transient('sab_alle_asins');
        return 'Artikel wieder auf den Zustand vor dem Umbau gesetzt.';
    }

    /** Artikel mit festen Amazon-Links (inkl. Kurzlinks): ID, Titel, Anzahl Links, Kurzlinks, umgebaut ja/nein. */
    public static function umbau_artikelliste(): array {
        global $wpdb;
        $out = [];
        if (!isset($wpdb)) { return $out; }
        $rows = $wpdb->get_results("SELECT ID, post_title, post_content, post_status FROM {$wpdb->posts} WHERE post_status IN ('publish','future') AND post_type NOT IN ('revision','attachment','nav_menu_item','customize_changeset','oembed_cache','wp_template','wp_template_part','wp_global_styles','wp_navigation','wp_block') AND (post_content LIKE '%amazon.%' OR post_content LIKE '%amzn.%' OR post_content LIKE '%link.amazon%' OR post_content LIKE '%[aawp%' OR post_content LIKE '%[amazon %') ORDER BY ID", ARRAY_A);
        foreach ((array) $rows as $r) {
            $c = (string) $r['post_content'];
            $c = preg_replace('#\[amz_(bild|produkt|link)\b[^\]]*\].*?\[/amz_\1\]#is', '', $c);
            $fest = 0; $kurz = 0;
            if (preg_match_all('/\[(?:aawp|amazon)\b[^\]]*\b(?:box|link|fields)=/i', $c, $mm)) { $fest += count($mm[0]); }   // AAWP- und [amazon]-Platzhalter zählen als umzubauen
            if (preg_match_all('#<a\b[^>]*href=(["\'])(.*?)\1#is', $c, $m)) {
                foreach ($m[2] as $url) {
                    if (SAB::umbau_url($url) || (SAB::rezension_ziel($url) && SAB::tag(SAB::rezension_ziel($url)[0]))) { $fest++; } elseif (preg_match('#^https?://(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/#i', html_entity_decode($url)) && !SAB::kurz_ok($url)) { $kurz++; }
                }
            }
            $gesichert = get_post_meta((int) $r['ID'], '_sab_umbau_backup', true) !== '';
            $fertig = $gesichert && $fest + $kurz === 0;   // „umgebaut“ erst, wenn kein fester Link und kein Kurzlink mehr übrig ist (sonst bliebe ein halb umgebauter Artikel unsichtbar)
            if ($fest + $kurz > 0 || $gesichert) { $out[] = ['id' => (int) $r['ID'], 'titel' => (string) $r['post_title'], 'fest' => $fest, 'kurz' => $kurz, 'fertig' => $fertig, 'teil' => $gesichert && !$fertig, 'status' => (string) ($r['post_status'] ?? 'publish')]; }
        }
        usort($out, fn($a, $b) => [(int) $a['fertig'], $b['fest'] + $b['kurz'], $a['id']] <=> [(int) $b['fertig'], $a['fest'] + $a['kurz'], $b['id']]);   // offene Artikel oben, die mit den meisten Links zuerst
        return $out;
    }

    /** Alle noch offenen festen Links, Kurzlinks und AAWP-Platzhalter eines Artikels mit Sprung ins Frontend und in den Editor (markiert die Stelle). */
    public static function umbau_links_html(int $pid): string {
        $post = get_post($pid); if (!$post) { return ''; }
        $c = (string) preg_replace('#\[amz_(bild|produkt|link)\b[^\]]*\].*?\[/amz_\1\]#is', '', (string) $post->post_content);
        $items = [];
        if (preg_match_all('#<a\b[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)</a>#is', $c, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $url = html_entity_decode($x[2]); $txt = trim(html_entity_decode(strip_tags($x[3]))); if ($txt === '') { $txt = '(Bild)'; }
                if (($u = SAB::umbau_url($x[2])) !== null) { $items[] = ['fest', $txt, $url, (string) $u[1]]; }
                elseif (($rz = SAB::rezension_ziel($x[2])) !== null) { $items[] = ['rez', $txt, $url, (string) $rz[1]]; }
                elseif (preg_match('#^https?://(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/([A-Za-z0-9]+)#i', $url, $km) && !SAB::kurz_ok($x[2])) { $items[] = ['kurz', $txt, $url, (string) $km[1]]; }
            }
        }
        if (preg_match_all('/\[(?:aawp|amazon)\b[^\]]*\b(?:box|link|fields)=["\']([A-Za-z0-9]{10})/i', $c, $am)) { foreach ($am[1] as $a_) { $items[] = ['aawp', '[aawp-Platzhalter]', '', strtoupper($a_)]; } }
        if (!$items) { return ''; }
        $kennung_n = []; $li = '';
        foreach (array_slice($items, 0, 30) as [$art, $txt, $url, $k]) {
            $k = preg_replace('/[^A-Za-z0-9]/', '', $k); $kennung_n[$k] = ($kennung_n[$k] ?? 0) + 1;
            $fe = add_query_arg(['sab_zeige' => $k, 'sab_nr' => $kennung_n[$k]], (string) get_permalink($pid));
            $be = admin_url('post.php?post=' . $pid . '&action=edit&sab_zeige=' . rawurlencode($k) . '&sab_nr=' . $kennung_n[$k]);
            $li .= '<li><strong>' . esc_html(['fest' => 'fester Link', 'rez' => 'Rezensionslink', 'kurz' => 'Kurzlink', 'aawp' => 'AAWP'][$art]) . '</strong> „' . esc_html(mb_substr($txt, 0, 40)) . '“ <code>' . esc_html($k) . '</code> <a href="' . esc_url($fe) . '" target="_blank" rel="noopener">Frontend ↗</a> · <a href="' . esc_url($be) . '" target="_blank" rel="noopener">Editor ↗</a></li>';
        }
        return '<details style="margin-top:4px"><summary><small>Links dieses Artikels (' . count($items) . ')</small></summary><ul style="margin:4px 0 0 16px;list-style:disc">' . $li . '</ul></details>';
    }

    /** ASIN aus der aufgelösten Zieladresse (Produkt-Rezensionsseite /product-reviews/ASIN, sonst jede Adresse mit ASIN). */
    public static function kurzlink_ziel_asin(string $kurz): string {
        $z = SAB::kurzlink_aufloesen($kurz);
        return preg_match('#/(?:product-reviews|dp|gp/product|gp/aw/d|review/[^/]*/[^/]*)/([A-Z0-9]{10})(?![A-Za-z0-9])#i', $z, $m) || preg_match('#[?&]asin=([A-Z0-9]{10})#i', $z, $m) ? strtoupper($m[1]) : '';
    }

    public static function kurz_ok_setzen(string $url, bool $ok): void {
        $url = html_entity_decode(trim($url));
        if (!preg_match('#^https?://(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/#i', $url)) { return; }
        $l = array_values(array_diff((array) get_option('sab_kurz_ok', []), [$url]));
        if ($ok) { $l[] = $url; }
        update_option('sab_kurz_ok', array_slice($l, -500), false);
    }

    public static function ajax_kurz_ok(): void {
        check_ajax_referer('sab_stelle', 'n');
        $pid = (int) ($_POST['post'] ?? 0);
        if (!$pid || !current_user_can('edit_post', $pid)) { wp_send_json_error('Keine Berechtigung.'); }
        self::kurz_ok_setzen((string) wp_unslash($_POST['kurz'] ?? ''), (string) ($_POST['ok'] ?? '1') === '1');
        wp_send_json_success(['ok' => (string) ($_POST['ok'] ?? '1') === '1']);
    }

    /** Warum lässt sich ein Kurzlink nicht auf ein Produkt umbauen? Nutzt nur das, was schon im Zwischenspeicher steht oder jetzt (mit Abrufgrenze) aufgelöst wird. */
    public static function kurzlink_grund(string $kurz): string {
        $z = SAB::kurzlink_aufloesen($kurz);
        if ($z === '') { return 'der Kurzlink lässt sich nicht auflösen (Amazon antwortet nicht oder gibt keine Zieladresse heraus).'; }
        $tag = preg_match('/[?&]tag=([A-Za-z0-9\-]{3,40})/', $z, $tm) ? $tm[1] : '';
        $pid = $tag !== '' ? 'Partner-ID im Ziel: <code>' . esc_html($tag) . '</code>.' : 'keine Partner-ID im Ziel erkennbar.';
        if (preg_match('#/(?:gp/customer-reviews|gp/aw/cr|product-reviews|review/|customer-reviews)#i', $z)) {
            $ra = self::kurzlink_ziel_asin($kurz);
            return '<strong>Link zu den Rezensionen' . ($ra !== '' ? ' des Produkts ' . esc_html($ra) : '') . ', kein Produktlink.</strong> Das Plugin lässt ihn unverändert (keine Umwandlung, kein Tracking durch das Plugin). Entweder so lassen (der Partner-Tag steckt im Kurzlink), oder unten durch den Produktlink' . ($ra !== '' ? ' (ASIN schon eingetragen)' : '') . ' ersetzen; ' . $pid . ' Ziel: <code style="word-break:break-all">' . esc_html(mb_substr($z, 0, 140)) . '</code>';
        }
        return 'das Ziel ist keine Produktseite mit /dp/ASIN. ' . $pid . ' Ziel: <code style="word-break:break-all">' . esc_html(mb_substr($z, 0, 140)) . '</code>';
    }

    /** Kurzlinks (amzn.to …) eines Artikels, die sich nicht als Produkt auflösen lassen: Textumgebung, Sprung zur Stelle und Feld für ASIN oder Amazon-Link. */
    public static function kurzlink_liste_html(int $id, string $rueck = ''): string {
        $post = get_post($id); if (!$post) { return ''; }
        $c = preg_replace('#\[amz_(bild|produkt|link)\b[^\]]*\].*?\[/amz_\1\]#is', '', (string) $post->post_content);
        if (!preg_match_all('#<a\b[^>]*href=(["\'])(https?://(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/[^"\']*)\1[^>]*>(.*?)</a>#is', $c, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) { return ''; }
        $h = ''; $gesehen = []; $ok_liste = '';
        foreach ($m as $x) {
            $u = html_entity_decode($x[2][0]);
            if (isset($gesehen[$u]) || SAB::umbau_url($u, true)) { continue; }
            if (($sa_ = SAB::seite_art(SAB::kurzlink_aufloesen($u))) !== '') { $gesehen[$u] = 1; $ok_liste .= '<li><code style="word-break:break-all">' . esc_html($u) . '</code> <small>(' . ($sa_ === 'rezension' ? 'Rezensionsseite eines Produkts, gültiger Produktlink' : 'Amazon-Seite, kein Produkt, gewollt') . ')</small></li>'; continue; }
            if (SAB::kurz_ok($u)) { $gesehen[$u] = 1; $ok_liste .= '<li><code style="word-break:break-all">' . esc_html($u) . '</code> <form method="post" style="display:inline">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="kurzlink_ok"><input type="hidden" name="sab_aus" value="1"><input type="hidden" name="sab_kurz" value="' . esc_attr($u) . '">' . $rueck . '<button class="button button-small">Wieder prüfen</button></form></li>'; continue; }
            $gesehen[$u] = 1;
            $vor = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/\[[^\]]*\]/', ' ', substr($c, max(0, $x[0][1] - 500), min(500, $x[0][1])))))));
            $vor = mb_strlen($vor) > 140 ? '… ' . mb_substr($vor, -140) : $vor;
            $lt = trim(html_entity_decode(strip_tags($x[3][0])));
            $kenn = preg_match('#/([A-Za-z0-9]{5,12})$#', rtrim(explode('?', $u)[0], '/'), $kn) ? $kn[1] : '';
            $h .= '<li style="margin:6px 0"><div><code style="word-break:break-all">' . esc_html($u) . '</code> · Linktext „' . esc_html(mb_substr($lt, 0, 60)) . '“</div>'
                . '<div class="description">Davor im Text: ' . esc_html($vor !== '' ? $vor : '(nichts)') . '</div>'
                . '<div>Grund: ' . self::kurzlink_grund($u) . ' '
                . ($kenn !== '' ? '<a href="' . esc_url(add_query_arg('sab_zeige', $kenn, (string) get_permalink($id))) . '" target="_blank" rel="noopener">Stelle im Frontend ansehen</a> · <a href="' . esc_url(admin_url('post.php?post=' . $id . '&action=edit&sab_zeige=' . rawurlencode($kenn))) . '" target="_blank" rel="noopener">Im Editor bearbeiten</a>' : '') . '</div>'
                . '<div style="margin:4px 0 0">' . self::kurzlink_suche_html($vor, $lt) . '</div>'
                . '<form method="post" style="margin:4px 0 0">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="kurzlink_setzen"><input type="hidden" name="sab_id" value="' . $id . '"><input type="hidden" name="sab_kurz" value="' . esc_attr($u) . '">' . $rueck
                . '<input type="text" name="sab_asin" value="' . esc_attr(self::kurzlink_ziel_asin($u)) . '" placeholder="ASIN oder Amazon-Produktlink (mit /dp/…)" style="width:340px" required> <button class="button button-small button-primary">Diesen Kurzlink ersetzen</button></form>'
                . '<form method="post" style="margin:4px 0 0">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="kurzlink_ok"><input type="hidden" name="sab_kurz" value="' . esc_attr($u) . '">' . $rueck . '<button class="button button-small" title="Das Plugin merkt sich: Dieser Link ist gewollt, zählt nicht mehr als Problem und wird beim Umbau ausgelassen.">Ist okay, so lassen</button></form></li>';
        }
        $ok_html = $ok_liste !== '' ? '<details style="margin:6px 0"><summary>Als „so lassen“ bestätigte Kurzlinks in diesem Artikel</summary><ul style="margin:6px 0 0 16px">' . $ok_liste . '</ul></details>' : '';
        return $ok_html . ($h === '' ? '' : '<div style="background:#fff8e5;border:1px solid #dba617;padding:6px 12px;margin:8px 0;max-width:900px"><strong>Kurzlinks, die das Plugin nicht lösen kann:</strong> Mit ASIN oder Amazon-Link ersetzen, danach lässt sich der Artikel umbauen.<ul style="margin:6px 0 0 16px">' . $h . '</ul></div>');
    }

    /** Suchfeld + Knopf „Bei Amazon suchen“ (neuer Tab): Begriff aus dem Text direkt vor dem Kurzlink, sonst der Linktext; steht eine ASIN im Eingabefeld darunter, wird nach ihr gesucht. */
    public static function kurzlink_suche_html(string $vor, string $linktext): string {
        $vor = function_exists('mb_scrub') ? mb_scrub($vor) : $vor;   // abgeschnittene Mehrbyte-Zeichen (Umlaute) am Anfang des Textstücks lassen preg_split mit /u sonst scheitern
        $teile = (array) preg_split('/(?<=[.!?:;])\s+/u', trim($vor)); $frag = trim((string) end($teile), " .!?:;–-");
        $w = array_values(array_filter((array) preg_split('/\s+/u', $frag)));
        $term = count($w) >= 2 ? implode(' ', array_slice($w, -8)) : '';
        if ($term === '' && $linktext !== '' && !SAB::generischer_linktext($linktext)) { $term = $linktext; }
        $base = 'https://' . SAB::LAENDER[SAB::land('')][0] . '/s?k=';
        return '<input type="text" value="' . esc_attr($term) . '" style="width:340px" aria-label="Suchbegriff"> <button type="button" class="button button-small" onclick="var f=this.closest(\'li\'),a=f&&f.querySelector(\'input[name=sab_asin]\'),q=(a&&a.value.trim())||this.previousElementSibling.value;window.open(' . esc_attr(wp_json_encode($base)) . '+encodeURIComponent(q),\'_blank\',\'noopener\')">Bei Amazon suchen</button> <span class="description">(Begriff änderbar; steht unten eine ASIN, wird nach ihr gesucht)</span>';
    }

    /** Ersetzt einen Kurzlink im Artikel durch die Produktadresse zur eingegebenen ASIN (WordPress legt dabei eine Revision an). */
    public static function kurzlink_setzen(int $id, string $kurz, string $eingabe): string {
        $post = get_post($id);
        if (!$post || !current_user_can('edit_post', $id)) { return 'Artikel nicht gefunden oder keine Berechtigung.'; }
        if (!preg_match('#^https?://(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/#i', $kurz)) { return 'Das ist kein Kurzlink.'; }
        $asin = self::asin_aus_text($eingabe);
        if (strlen($asin) !== 10) { return 'Bitte eine gültige ASIN oder einen Amazon-Produktlink mit /dp/… eingeben (Kurzlinks enthalten keine ASIN).'; }
        $u = SAB::umbau_url($eingabe); $land = $u ? $u[0] : SAB::land('');
        if (!isset(SAB::LAENDER[$land])) { $land = SAB::land(''); }
        $c = (string) $post->post_content; $neu_url = 'https://' . SAB::LAENDER[$land][0] . '/dp/' . $asin;
        $n = substr_count($c, $kurz) + substr_count($c, htmlspecialchars($kurz, ENT_QUOTES)) + substr_count($c, str_replace('&', '&#038;', $kurz));
        if ($n < 1) { return 'Der Kurzlink steht nicht mehr im Artikel.'; }
        $c2 = str_replace([$kurz, htmlspecialchars($kurz, ENT_QUOTES), str_replace('&', '&#038;', $kurz)], $neu_url, $c);
        wp_update_post(['ID' => $id, 'post_content' => wp_slash($c2)]);
        delete_transient('sab_alle_asins');
        return 'Kurzlink ersetzt durch ' . $neu_url . ' (' . $n . '×). Der Artikel kann jetzt umgebaut werden; die alte Fassung steht unter „Versionen“.';
    }

    /** Links „Stelle ansehen“ zu einer Meldung des Umbaus: Kurzlink-Kennungen und ASINs aus dem Meldungstext, der Sprung markiert die Stelle im Artikel und scrollt dorthin. */
    public static function ort_links(string $text, int $id): string {
        $n = [];
        if (preg_match_all('#(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/([A-Za-z0-9]{5,12})#', $text, $m)) { $n = array_merge($n, $m[1]); }
        if (preg_match_all('/\b(B0[A-Z0-9]{8}|[0-9]{9}[0-9X])\b/', $text, $m)) { $n = array_merge($n, $m[1]); }
        $url = (string) get_permalink($id); $out = '';
        foreach (array_slice(array_values(array_unique($n)), 0, 3) as $x) {
            $out .= ' <a href="' . esc_url(add_query_arg('sab_zeige', $x, $url)) . '" target="_blank" rel="noopener">Stelle ansehen (' . esc_html($x) . ')</a>';
        }
        return $out . ($out !== '' ? ' · <a href="' . esc_url(admin_url('post.php?post=' . $id . '&action=edit&sab_zeige=' . rawurlencode((string) $n[0]))) . '" target="_blank" rel="noopener">Bearbeiten (springt zur Stelle)</a>' : '');
    }

    /** Je Artikel mit dem Produkt: „Stelle ansehen“ (öffnet den Artikel und markiert die Stelle) und „Bearbeiten“. */
    public static function fundstellen_links(string $asin, array $fund): string {
        if (!$fund) { return ''; }
        $h = '<ul style="margin:4px 0 6px 16px;font-size:12px">'; $i = 0;
        foreach ($fund as $pid => $f) {
            if (++$i > 8) { $h .= '<li>… und ' . (count($fund) - 8) . ' weitere</li>'; break; }
            $u = add_query_arg('sab_zeige', $asin, (string) get_permalink((int) $pid));
            $h .= '<li>' . esc_html($f['titel'] ?: ('Beitrag ' . $pid)) . ' (' . (int) $f['n'] . '×): <a href="' . esc_url($u) . '" target="_blank" rel="noopener">Stelle ansehen</a> · <a href="' . esc_url(admin_url('post.php?post=' . (int) $pid . '&action=edit&sab_zeige=' . rawurlencode($asin))) . '" target="_blank" rel="noopener">Bearbeiten (springt zur Stelle)</a></li>';
        }
        return $h . '</ul>';
    }

    /**
     * Vorschau für mehrere offene Artikel auf einmal (je Seite UMBAU_PROSEITE): Status je Artikel, alle Problemprodukte mit Ersatzkasten (je ASIN einmal)
     * und ein Knopf, der nur die Artikel ohne Problem umbaut.
     */
    public static function umbau_uebersicht_html(int $ab): string {
        $ab = max(0, $ab); SAB::$vorschau_ab = $ab;
        $offen = array_values(array_filter(self::umbau_artikelliste(), fn($a) => !$a['fertig']));
        usort($offen, fn($a, $b) => $a['id'] <=> $b['id']);   // feste Reihenfolge nach ID: Umbauen verschiebt nichts, „Nächste“ überspringt keinen Artikel
        $gesamt = count($offen);
        $rest = array_values(array_filter($offen, fn($a) => $a['id'] > $ab));
        $liste = array_slice($rest, 0, SAB::UMBAU_PROSEITE);
        $h = '<h3>Vorschau für die offenen Artikel (' . $gesamt . ' Artikel offen' . ($ab > 0 ? ', weiter nach Artikel-Nr. ' . $ab : '') . ')</h3><p class="description">Es wird nichts gespeichert. Jeder Artikel wird so geprüft wie beim Umbau. „Bereit“ heißt: kein Problem gefunden. Probleme siehst du unten, dort kannst du auch Ersatz für Produkte wählen, die Amazon nicht mehr kennt.</p>';
        $zeilen = []; $bereit = []; $wegAlle = []; $kurzOffen = 0; $nProb = 0; $letzte = $ab; $geprueft = 0; $muster = [];
        $t_start = microtime(true); $uebrig = 0;
        foreach ($liste as $a) {
            if (microtime(true) - $t_start > 20) { $uebrig++; continue; }   // Zeitgrenze: Der Rest kommt auf der nächsten Seite (sie beginnt nach dem letzten geprüften Artikel)
            $letzte = (int) $a['id']; $geprueft++;
            $post = get_post($a['id']); if (!$post) { continue; }
            SAB::$umbau_abw = []; SAB::$umbau_info = []; SAB::$umbau_weg = []; SAB::$umbau_keys = []; SAB::$kurz_offen = 0; SAB::$neue_namen = []; SAB::$skip_laender = []; SAB::$skip_gruende = [];
            try { self::umbau_text((string) $post->post_content); }
            catch (\Throwable $e) { SAB::$umbau_abw[] = 'Prüfung abgebrochen: ' . $e->getMessage(); }
            $abw = array_values(array_unique(SAB::$umbau_abw)); $info = count(array_unique(SAB::$umbau_info)); $kurzOffen += SAB::$kurz_offen;
            foreach (array_unique(array_merge(array_map(fn($x) => 'A|' . $x, $abw), array_map(fn($x) => 'I|' . $x, SAB::$umbau_info))) as $mx) { $mk = $mx[0] . '|' . mb_substr(preg_replace('/„[^“]*“|\([^)]*\)|\b[A-Z0-9]{10}\b|\d+/u', '…', substr($mx, 2)), 0, 110); $muster[$mk]['n'] = ($muster[$mk]['n'] ?? 0) + 1; if (count($muster[$mk]['ids'] ?? []) < 3) { $muster[$mk]['ids'][] = (int) $a['id']; } }
            foreach (SAB::$umbau_weg as $w => $_) { $wegAlle[$w] = ($wegAlle[$w] ?? 0) + 1; }
            if ($abw) { $nProb++; $status = '<strong style="color:#a00">Problem (' . count($abw) . ')</strong>'; }
            elseif (SAB::$kurz_offen) { $status = '<strong style="color:#b36b00">noch nicht fertig geprüft</strong>'; }
            else { $status = '<strong style="color:#1a7f37">bereit</strong>' . ($info ? ' <small>(' . $info . ' Anpassung' . ($info === 1 ? '' : 'en') . ' nach dem Bild)</small>' : ''); $bereit[] = (int) $a['id']; }
            $meld = ''; foreach (array_slice($abw, 0, 3) as $m) { $meld .= '<li>' . esc_html($m) . self::ort_links($m, (int) $a['id']) . '</li>'; }
            $kl_ = self::kurzlink_liste_html((int) $a['id'], '<input type="hidden" name="sab_alle_vorschau" value="1"><input type="hidden" name="sab_ab" value="' . (int) $ab . '">');
            $zeilen[] = [$abw ? 1 : 0, '<tr><td><a href="' . esc_url((string) get_permalink($a['id'])) . '" target="_blank" rel="noopener">' . esc_html($a['titel'] ?: ('Beitrag ' . $a['id'])) . '</a> <small><a href="' . esc_url(admin_url('post.php?post=' . (int) $a['id'] . '&action=edit')) . '" target="_blank" rel="noopener">Bearbeiten ↗</a></small>' . self::umbau_links_html((int) $a['id']) . '</td><td>' . $status . '</td><td>' . ($meld !== '' ? '<ul style="margin:0 0 0 14px">' . $meld . (count($abw) > 3 ? '<li>… und ' . (count($abw) - 3) . ' weitere</li>' : '') . '</ul>' : '–') . $kl_ . '</td><td><a class="button" href="' . esc_url(add_query_arg(['page' => 'sab-umbau', 'vorschau' => $a['id']], admin_url('admin.php'))) . '">Einzelvorschau</a></td></tr>'];
        }
        $h .= '<table class="widefat striped"><thead><tr><th>Artikel</th><th>Status</th><th>Probleme</th><th></th></tr></thead><tbody>' . ($zeilen ? implode('', array_column((function (array $z) { usort($z, fn($a, $b) => $a[0] <=> $b[0]); return $z; })($zeilen), 1)) : '<tr><td colspan="4">Keine weiteren offenen Artikel.</td></tr>') . '</tbody></table>';
        $nGeprueft = $geprueft;
        $h = str_replace('</h3><p class="description">Es wird nichts gespeichert.', '</h3><p style="font-size:15px"><strong>Diese Seite: ' . count($bereit) . ' bereit · ' . $nProb . ' mit Problem · ' . max(0, $nGeprueft - count($bereit) - $nProb) . ' noch nicht fertig geprüft' . ($uebrig ? ' · ' . $uebrig . ' ungeprüft (Zeitgrenze)' : '') . '</strong> (' . $gesamt . ' offen insgesamt). Umbau in zwei Stufen: <strong>Stufe 1</strong> baut nur die Artikel ohne Problem um (oben „Alle problemlosen umbauen“ erledigt das für alle Artikel auf einmal), <strong>Stufe 2</strong> sind die Artikel mit Problem, sobald das Ersatzprodukt getauscht ist.</p><p class="description">Es wird nichts gespeichert.', $h);
        if ($muster) {   // Muster-Übersicht: was der Umbau auf dieser Seite tut und wo er unsicher ist
            uasort($muster, fn($x, $y) => $y['n'] <=> $x['n']);
            $h .= '<details open style="max-width:1000px;margin:10px 0;background:#fff;border:1px solid #c3c4c7;padding:6px 12px"><summary style="font-weight:600;cursor:pointer">Muster-Übersicht dieser Seite (' . count($muster) . ' verschiedene Muster)</summary><table class="widefat striped" style="margin:8px 0"><thead><tr><th>Art</th><th>Muster</th><th>Artikel</th><th>Beispiele</th></tr></thead><tbody>';
            foreach (array_slice($muster, 0, 40, true) as $mk => $mv) {
                $ist_abw = $mk[0] === 'A'; $bsp = '';
                foreach ($mv['ids'] as $bid) { $bsp .= '<a href="' . esc_url(admin_url('post.php?post=' . $bid . '&action=edit')) . '" target="_blank" rel="noopener">' . $bid . '</a> '; }
                $h .= '<tr><td>' . ($ist_abw ? '<strong style="color:#a00">unsicher, bleibt unberührt</strong>' : '<span style="color:#1a7f37">wird umgebaut</span>') . '</td><td>' . esc_html(substr($mk, 2)) . '</td><td>' . (int) $mv['n'] . '</td><td>' . $bsp . '</td></tr>';
            }
            $h .= '</tbody></table><p class="description" style="margin:0 0 6px">Nur zum Ansehen. „Unsicher“ heißt: Der Umbau fasst diese Stelle nicht an, sie braucht Handarbeit oder eine neue Regel.</p></details>';
        }
        if ($uebrig) { $h .= '<p><strong>' . $uebrig . ' Artikel dieser Seite wurden wegen der Zeitgrenze noch nicht geprüft.</strong> Sie kommen auf der nächsten Seite dran.</p>'; }
        if ($kurzOffen) { $h .= '<p><strong>' . $kurzOffen . ' Kurzlinks wurden noch nicht aufgelöst</strong> (Abrufgrenze pro Aufruf), bitte diese Seite noch einmal öffnen.</p>'; }
        if ($wegAlle) {
            arsort($wegAlle);
            $h .= self::umbau_ersatz_html(array_keys($wegAlle), 0, '');
        }
        if ($bereit) {
            $h .= '<form method="post" style="margin:14px 0">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="umbau_viele"><input type="hidden" name="sab_alle_vorschau" value="1"><input type="hidden" name="sab_ab" value="' . (int) $ab . '">';
            foreach ($bereit as $i) { $h .= '<input type="hidden" name="sab_ids[]" value="' . $i . '">'; }
            $h .= '<button class="button button-primary button-hero">Stufe 1: diese ' . count($bereit) . ' Artikel ohne Problem jetzt umbauen</button> <span class="description">Jeder Artikel wird vorher gesichert, Rückgängig geht in der Liste. Artikel mit Problem bleiben unberührt.</span></form>';
        } else { $h .= '<p><em>Auf dieser Seite ist kein Artikel bereit, deshalb gibt es hier keinen Umbau-Knopf. Erst die Probleme oben lösen (bei Kurzlinks: ASIN oder Link eintragen), danach diese Seite neu laden.</em></p>'; }
        $nav = '';
        if ($ab > 0) { $nav .= '<a class="button" href="' . esc_url(add_query_arg(['page' => 'sab-umbau', 'alle_vorschau' => 1, 'ab' => 0], admin_url('admin.php'))) . '">« Zum Anfang</a> '; }
        if ($geprueft && count(array_filter($rest, fn($a) => $a['id'] > $letzte)) > 0) { $nav .= '<a class="button" href="' . esc_url(add_query_arg(['page' => 'sab-umbau', 'alle_vorschau' => 1, 'ab' => $letzte], admin_url('admin.php'))) . '">Nächste ' . SAB::UMBAU_PROSEITE . ' Artikel »</a>'; }
        return $h . ($nav !== '' ? '<p>' . $nav . '</p>' : '');
    }

    public static function umbau_lauf_stand(): array {
        return array_merge(['aktiv' => false, 'umgebaut' => 0, 'versuche' => [], 'probleme' => [], 'start' => 0, 'ende' => 0, 'rest' => 0], (array) get_option('sab_umbau_lauf', []));
    }

    /**
     * Stufe 1 des Umbaus: alle Artikel ohne Problem umbauen, Problemartikel (unbekannte Produkte, Abweichungen, Duplikate …) merken und überspringen.
     * Arbeitet in Schritten von etwa 30 Sekunden; die Seite macht von selbst weiter, bis nichts mehr zu prüfen ist.
     */
    public static function umbau_problemlos_schritt(bool $neu): string {
        $l = $neu ? ['aktiv' => true, 'umgebaut' => 0, 'versuche' => [], 'probleme' => [], 'start' => time(), 'ende' => 0, 'rest' => 0] : self::umbau_lauf_stand();
        $t0 = microtime(true); $umg = 0; $rest = 0;
        foreach (self::umbau_artikelliste() as $a) {
            $id = (int) $a['id'];
            if ($a['fertig'] || isset($l['probleme'][$id])) { continue; }
            if (microtime(true) - $t0 > 30) { $rest++; continue; }
            $post = get_post($id); if (!$post) { continue; }
            $problem = function (array $m, array $weg) use (&$l, $id, $a): void { $l['probleme'][$id] = ['t' => (string) $a['titel'], 'm' => array_slice(array_values(array_unique($m)), 0, 4), 'weg' => array_values(array_map('strval', array_keys($weg)))]; };
            SAB::$umbau_abw = []; SAB::$umbau_info = []; SAB::$umbau_weg = []; SAB::$umbau_keys = []; SAB::$kurz_offen = 0; SAB::$neue_namen = [];
            try { self::umbau_text((string) $post->post_content); }
            catch (\Throwable $e) { SAB::$umbau_abw[] = 'Prüfung abgebrochen: ' . $e->getMessage(); }
            if (SAB::$umbau_abw) { $problem(SAB::$umbau_abw, SAB::$umbau_weg); continue; }
            if (SAB::$kurz_offen) {   // Kurzlinks werden pro Aufruf nur zum Teil aufgelöst: im nächsten Schritt weiter
                $v = (int) ($l['versuche'][$id] ?? 0) + 1; $l['versuche'][$id] = $v;
                if ($v >= 10) { $problem(['Kurzlinks konnten nicht aufgelöst werden.'], []); } else { $rest++; }
                continue;
            }
            SAB::$umbau_abw = []; SAB::$umbau_info = []; SAB::$skip_gruende = []; $gea = 0; $sk = 0;
            try { [$n, $sk, $gea] = self::umbau_artikel($id); }
            catch (\Throwable $e) { SAB::$umbau_abw[] = 'Umbau abgebrochen (' . $e->getMessage() . '), Artikel unverändert'; }
            if (SAB::$umbau_abw) { $problem(SAB::$umbau_abw, SAB::$umbau_weg); }
            elseif ($gea) { $umg++; $l['umgebaut'] = (int) $l['umgebaut'] + 1; }
            else { $problem(['Nichts umgebaut' . ($sk ? ' (' . $sk . ' übersprungen: ' . (SAB::$skip_gruende ? implode(' | ', array_slice(array_unique(SAB::$skip_gruende), 0, 4)) : 'Grund unbekannt') . ')' : '') . '.'], []); }
        }
        $l['rest'] = $rest;
        if ($rest === 0) { $l['aktiv'] = false; $l['ende'] = time(); }
        update_option('sab_umbau_lauf', $l, false);
        SAB::$lauf_weiter = $rest > 0;
        return $umg . ' Artikel ohne Problem umgebaut (insgesamt in diesem Lauf: ' . $l['umgebaut'] . '). ' . count($l['probleme']) . ' Problemartikel bleiben unberührt und stehen unten.' . ($rest > 0 ? ' Noch ' . $rest . ' Artikel zu prüfen, es geht gleich automatisch weiter.' : ' Der Lauf ist fertig.');
    }

    /** Stufe 2: Artikel, in denen Bild und Textlink zu Einzelkarten werden, in Schritten umbauen. Probleme (Titel fehlt, Satzmitte, Abweichung, Fehler) bleiben unberührt und werden gemerkt. */
    public static function karten_lauf_schritt(bool $neu): string {
        global $wpdb;
        $l = $neu ? ['umgebaut' => 0, 'probleme' => [], 'start' => time(), 'rest' => 0, 'aktiv' => true] : array_merge(['umgebaut' => 0, 'probleme' => [], 'rest' => 0, 'aktiv' => false], (array) get_option('sab_karten_lauf', []));
        if (!isset($wpdb)) { return 'Keine Datenbank.'; }
        $rows = (array) $wpdb->get_results("SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','future') AND post_type IN ('post','page') AND post_content LIKE '%[amz\\_bild%' AND post_content LIKE '%[amz\\_link%' ORDER BY ID LIMIT 400", ARRAY_A);
        $t0 = microtime(true); $umg = 0; $rest = 0;
        foreach ($rows as $r) {
            $id = (int) $r['ID'];
            if (isset($l['probleme'][$id])) { continue; }
            if (microtime(true) - $t0 > 30) { $rest++; continue; }
            SAB::$paare_log = []; SAB::$umbau_abw = []; SAB::$umbau_info = []; SAB::$umbau_weg = []; SAB::$umbau_keys = []; SAB::$kurz_offen = 0; SAB::$neue_namen = [];
            $titel = (string) ($r['post_title'] ?: 'Beitrag ' . $id);
            try { [$cc0, $ne0] = self::endblock_zu_karten((string) $r['post_content']); [, $n] = self::paare_zu_einzelkarten($cc0); $n += $ne0; } catch (\Throwable $e) { continue; }
            $fehlt = 0; $schw = 0; foreach (SAB::$paare_log as $pl) { if ($pl[0] === 'titel_fehlt') { $fehlt++; } elseif ($pl[0] === 'schwierig') { $schw++; } }
            if (!$n && !$fehlt && !$schw) { continue; }   // nichts zu tun (schon erledigt)
            if ($fehlt || $schw) { $l['probleme'][$id] = ['t' => $titel, 'm' => [$fehlt ? 'Titel über dem Bild fehlt (' . $fehlt . ')' : 'Nicht umgebaut: Bild/Textlink nicht sauber lösbar (' . $schw . '), Grund in der Vorschau']]; continue; }
            SAB::$paare_log = []; SAB::$umbau_abw = []; SAB::$umbau_info = []; SAB::$umbau_weg = []; SAB::$umbau_keys = [];
            try { self::umbau_text((string) $r['post_content']); } catch (\Throwable $e) { SAB::$umbau_abw[] = 'Prüfung abgebrochen: ' . $e->getMessage(); }
            if (SAB::$umbau_abw) { $l['probleme'][$id] = ['t' => $titel, 'm' => array_slice(array_values(array_unique(SAB::$umbau_abw)), 0, 3)]; continue; }
            SAB::$umbau_abw = []; SAB::$skip_gruende = [];
            try { [, , $gea] = self::umbau_artikel($id); } catch (\Throwable $e) { SAB::$umbau_abw[] = 'Umbau abgebrochen (' . $e->getMessage() . '), Artikel unverändert'; $gea = 0; }
            if (SAB::$umbau_abw) { $l['probleme'][$id] = ['t' => $titel, 'm' => array_slice(array_values(array_unique(SAB::$umbau_abw)), 0, 3)]; }
            elseif ($gea) { $umg++; $l['umgebaut']++; }
            else { $l['probleme'][$id] = ['t' => $titel, 'm' => ['Nichts umgebaut.']]; }
        }
        $l['rest'] = $rest; if ($rest === 0) { $l['aktiv'] = false; $l['ende'] = time(); }
        update_option('sab_karten_lauf', $l, false);
        SAB::$karten_weiter = $rest > 0;
        return $umg . ' Artikel mit Karten umgebaut (in diesem Lauf: ' . $l['umgebaut'] . '). ' . count($l['probleme']) . ' Artikel bleiben zur Einzelkontrolle.' . ($rest > 0 ? ' Es geht gleich automatisch weiter.' : ' Der Lauf ist fertig.');
    }

    /** Stand und Problemliste der Stufe 2 (Karten). */
    public static function karten_lauf_html(): string {
        $l = (array) get_option('sab_karten_lauf', []);
        if (!$l) { return ''; }
        $h = '<div style="margin:8px 0;padding:8px 12px;background:#f6f7f7;border-left:4px solid #2271b1;max-width:900px"><strong>Stufe 2, letzter Lauf:</strong> ' . (int) ($l['umgebaut'] ?? 0) . ' Artikel umgebaut, ' . count((array) ($l['probleme'] ?? [])) . ' zur Einzelkontrolle' . (!empty($l['aktiv']) ? ' (Lauf nicht beendet)' : '') . '.';
        if (!empty($l['aktiv']) && (int) ($l['rest'] ?? 0) > 0) {
            $h .= '<form method="post" id="sab-karten-weiter" style="margin-top:6px">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="karten_lauf_weiter"><button class="button button-primary">Weiter</button> <span class="description">' . (SAB::$karten_weiter ? 'Die Seite macht gleich von selbst weiter. Bitte offen lassen.' : 'Der Lauf wurde unterbrochen: mit „Weiter“ geht es dort weiter.') . '</span></form>' . (SAB::$karten_weiter ? '<script>setTimeout(function(){var f=document.getElementById("sab-karten-weiter");if(f){f.submit();}},1500);</script>' : '');
        }
        if (!empty($l['probleme'])) {
            $h .= '<table class="widefat striped" style="margin-top:8px"><thead><tr><th>Artikel zur Einzelkontrolle</th><th>Grund</th><th></th></tr></thead><tbody>';
            foreach ((array) $l['probleme'] as $pid => $pr) {
                $h .= '<tr><td><a href="' . esc_url((string) get_permalink((int) $pid)) . '" target="_blank" rel="noopener">' . esc_html((string) ($pr['t'] ?? '')) . '</a></td><td>' . esc_html(implode(' | ', (array) ($pr['m'] ?? []))) . '</td><td><a class="button button-small" href="' . esc_url(add_query_arg(['page' => 'sab-umbau', 'vorschau' => (int) $pid], admin_url('admin.php')) . '#sab-vorschau') . '">Einzelvorschau</a></td></tr>';
            }
            $h .= '</tbody></table>';
        }
        return $h . '</div>';
    }

    /** Anzeige zum Lauf „Alle problemlosen umbauen“: Stand, Weiter-Knopf, danach die Problemartikel und deren Problemprodukte (zuletzt). */
    public static function umbau_lauf_html(bool $mit_karten): string {
        $l = self::umbau_lauf_stand();
        if (!$l['start']) { return ''; }
        $np = count($l['probleme']);
        $h = '<div style="border:2px solid #2271b1;background:#fff;padding:8px 16px;margin:12px 0;max-width:1100px"><h3 style="margin:.4em 0">Alle problemlosen umbauen: ' . ($l['aktiv'] ? 'läuft' : 'fertig') . '</h3>'
           . '<p><strong>' . (int) $l['umgebaut'] . '</strong> Artikel umgebaut, <strong>' . $np . '</strong> Problemartikel übersprungen' . ($l['aktiv'] ? ', <strong>' . (int) $l['rest'] . '</strong> noch zu prüfen' : '') . '. Gestartet ' . esc_html(wp_date('d.m. H:i', (int) $l['start'])) . ($l['ende'] ? ', beendet ' . esc_html(wp_date('d.m. H:i', (int) $l['ende'])) : '') . '.</p>';
        if ($l['aktiv']) {
            $h .= '<form method="post" id="sab-lauf-weiter">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="umbau_problemlos_weiter"><button class="button button-primary">Weiter</button> <span class="description">' . (SAB::$lauf_weiter ? 'Die Seite macht gleich von selbst weiter. Bitte offen lassen.' : 'Der Lauf wurde unterbrochen: mit „Weiter“ geht es dort weiter, wo er aufgehört hat.') . '</span></form>'
                . (SAB::$lauf_weiter ? '<script>setTimeout(function(){var f=document.getElementById("sab-lauf-weiter");if(f){f.submit();}},1500);</script>' : '');
        }
        $h .= '</div>';
        if ($np && !$l['aktiv']) {
            $h .= '<h3>Problemartikel (' . $np . '), zuletzt zu klären</h3><p class="description">Diese Artikel wurden nicht angefasst. Meist fehlt ein Ersatz für ein Produkt, das Amazon nicht mehr kennt: unten gleich tauschen, dann „Alle problemlosen umbauen“ erneut starten.</p><table class="widefat striped" style="max-width:1100px"><thead><tr><th>Artikel</th><th>Problem</th><th></th></tr></thead><tbody>';
            foreach ($l['probleme'] as $pid => $pr) {
                $m = ''; foreach ((array) $pr['m'] as $t) { $m .= '<li>' . esc_html($t) . self::ort_links($t, (int) $pid) . '</li>'; }
                $h .= '<tr><td><a href="' . esc_url((string) get_permalink((int) $pid)) . '" target="_blank" rel="noopener">' . esc_html($pr['t'] ?: ('Beitrag ' . $pid)) . '</a></td><td><ul style="margin:0 0 0 14px">' . $m . '</ul>' . self::kurzlink_liste_html((int) $pid) . '</td><td><a class="button" href="' . esc_url(add_query_arg(['page' => 'sab-umbau', 'vorschau' => (int) $pid], admin_url('admin.php'))) . '">Einzelvorschau</a></td></tr>';
            }
            $h .= '</tbody></table>';
            if ($mit_karten) {
                $zaehl = [];
                foreach ($l['probleme'] as $pr) { foreach ((array) $pr['weg'] as $w) { $zaehl[(string) $w] = ($zaehl[(string) $w] ?? 0) + 1; } }
                arsort($zaehl);
                if ($zaehl) { $h .= '<h3>Problemprodukte (' . count($zaehl) . '): Ersatz wählen</h3>' . self::umbau_ersatz_html(array_keys($zaehl), 0, '', 10, 'lauf'); }
            }
        }
        return $h;
    }

    /** Neues Produkt vor dem Tausch holen: Daten und Bild in allen Ländern mit Partner-ID speichern (Artikel können ein eigenes Land haben). Wahr, wenn es im Standardland samt Bild da ist. */
    public static function neues_produkt_vorladen(string $neu): bool {
        $std = SAB::land(''); $ok = false;
        $laender = array_values(array_unique(array_merge([$std], array_filter(array_keys(SAB::tags()), fn($l) => isset(SAB::LAENDER[$l])))));
        foreach ($laender as $l) {
            $pn = SAB::produkt($neu, $l, true, true);
            if (!SAB::hat_bild($pn)) { continue; }
            $u = SAB::bild_url($pn, $neu, $l, 0, true);
            if ($l === $std && $u !== '') { $ok = true; }
        }
        return $ok;
    }

    public static function tausch_ausfuehren(string $alt, string $neu, string $name): string {
        if (!self::neues_produkt_vorladen($neu)) { return 'NICHT getauscht: Für ' . $neu . ' liefert Amazon kein Bild oder keinen Link, oder das Bild ließ sich nicht speichern (Produkt unbekannt oder Abruf fehlgeschlagen). Bitte ein anderes Ersatzprodukt wählen oder in einer Minute noch einmal versuchen.'; }
        update_option('sab_ungueltige_asins', array_values(array_diff(array_map('strval', (array) get_option('sab_ungueltige_asins', [])), [$neu])), false);   // Amazon hat das neue Produkt gerade geliefert: nie als „unbekannt“ führen, bis die Übersicht es selbst kennt
        $d0 = SAB::uebersicht_daten(SAB::land(''), false); $f0 = SAB::fundstellen([$alt]); $an = [(string) (SAB::produkte()[$alt] ?? ''), (string) ($d0['items'][$alt]['titel'] ?? '')];
        if (!$an[1] && !empty($f0[$alt])) { $p0 = get_post((int) array_key_first($f0[$alt])); $an[] = $p0 ? SAB::kontext_titel((string) $p0->post_content, $alt) : ''; }
        $eigenerName = $name !== '';
        if ($name === '') { $name = ($m = (SAB::produkte()[$neu] ?? '')) !== '' ? $m : SAB::kurzname_aus_titel((string) ($d0['items'][$neu]['titel'] ?? '')); }
        if ((SAB::produkte()[$neu] ?? '') === '' && !$eigenerName) {   // neues Produkt ohne eigenen Kurznamen: Liste „Kurzname prüfen“, die Mac-Sitzung vergibt einen guten Namen
            $of = (array) get_option('sab_name_offen', []); $of[$neu] = $name; update_option('sab_name_offen', $of, false);
        }
        [$na, $nk, $fe, $ue, $hi] = self::tausch_festschreiben($alt, $neu, $name, $an);
        $meldung = $fe !== '' ? $fe : $alt . ' → ' . $neu . ' in ' . $na . ' Artikel(n) geschrieben.' . ($nk ? ' In diesen Artikeln stehen noch ' . $nk . ' Kurzlinks, die erst der Umbau erfasst.' : '');
        if (!empty($hi)) { $meldung .= ' Hinweise: ' . implode(' | ', array_slice($hi, 0, 6)) . '.'; }
        if (!empty($ue)) { $meldung .= ' NICHT getauscht (Produkt stünde dort doppelt nebeneinander oder zu nah): ' . implode('; ', array_slice($ue, 0, 8)) . '.'; }
        return $meldung;
    }

    /** Wie oft jede ASIN in den „Kunden kauften auch“-Listen vorkommt, höchste zuerst. @return array<string,int> */
    public static function auch_haeufigkeit(): array {
        $z = [];
        foreach (SAB::auch_gekauft() as $l) { foreach ($l['liste'] as $a) { $z[$a] = ($z[$a] ?? 0) + 1; } }
        arsort($z);
        return $z;
    }

    public static function einmal_importe(?string $host = null, ?array $importe = null): void {
        if (!current_user_can('manage_options')) { return; }
        $host = preg_replace('/^www\./', '', strtolower($host ?? (string) wp_parse_url(home_url(), PHP_URL_HOST)));
        $fertig = (array) get_option('sab_importe_erledigt', []);
        $neu = false;
        foreach ($importe ?? SAB::IMPORTE as $id => $j) {
            if (in_array($id, $fertig, true) || $j['host'] !== $host) { continue; }
            $txt = rtrim((string) get_option($j['option'], ''));
            $vorhanden = [];
            foreach (preg_split('/\R/', $txt) as $z) { $vorhanden[SAB::asin(explode('|', $z)[0])] = true; }
            if (!empty($j['zusammen'])) {   // vorhandene Zeile desselben Produkts: Kandidatenlisten vereinen (neue zuerst)
                $zl = array_map('rtrim', preg_split('/\R/', $txt));
                foreach ($j['zeilen'] as $k_ => $z) {
                    $t_ = array_map('trim', explode('|', $z)); $a_ = SAB::asin($t_[0] ?? '');
                    foreach ($zl as $i_ => $alt_z) {
                        $o_ = array_map('trim', explode('|', $alt_z));
                        if (SAB::asin($o_[0] ?? '') !== $a_ || $a_ === '') { continue; }
                        $neu_l = array_filter(array_map('trim', explode(',', (string) ($t_[1] ?? ''))));
                        $alt_l = array_filter(array_map('trim', explode(',', (string) ($o_[1] ?? ''))));
                        $zl[$i_] = $a_ . ' | ' . implode(', ', array_values(array_unique(array_merge($neu_l, $alt_l)))) . ' | ' . ($t_[2] ?? ($o_[2] ?? ''));
                        unset($j['zeilen'][$k_]); break;
                    }
                }
                $txt = implode("\n", $zl);
            }
            foreach ($j['zeilen'] as $z) {
                $a = SAB::asin(explode('|', $z)[0]);
                if ($a !== '' && !isset($vorhanden[$a])) { $txt .= ($txt === '' ? '' : "\n") . $z; $vorhanden[$a] = true; }
            }
            foreach ((array) ($j['ersetzen'] ?? []) as $von => $nach) {
                $zl = array_map('rtrim', preg_split('/\R/', $txt)); $i = array_search($von, $zl, true);
                if ($i !== false) { if ($nach === '') { unset($zl[$i]); } else { $zl[$i] = $nach; } $txt = implode("\n", $zl); }
            }
            update_option($j['option'], $txt, false);
            $fertig[] = $id; $neu = true;
        }
        if ($neu) {
            update_option('sab_importe_erledigt', $fertig, false);
            delete_transient('sab_alle_asins'); foreach (array_keys(SAB::LAENDER) as $l_) { delete_transient("sab_uebersicht_{$l_}"); }
        }
    }

    /** Merkt sich einen Tausch: Platz des gewählten Produkts im Ranking, Quelle und die höher gereihten (= abgelehnten) Vorschläge. */
    public static function lernen_merken(string $alt, string $neu): void {
        try {
            $d = (array) SAB::uebersicht_daten(SAB::land(''), false); $trotz = (array) get_option('sab_trotz', []); $fund = SAB::fundstellen([$alt]);
            $k = SAB::austausch_kandidaten($alt, SAB::anzeige_name($alt, $d, $fund), $d, $trotz, $fund);
            $platz = 0; $q = 'eigene'; $dif = 0; $ab = [];
            foreach ($k['liste'] as $i => $c) {
                if ($c['asin'] === $neu) { $platz = $i + 1; $q = strpos((string) $c['quelle'], 'Amazon') === 0 ? 'amazon' : 'bestand'; $dif = (int) ($c['score'] ?? 0) - (int) (SAB::score(array_merge((array) ($d['items'][$alt] ?? []), ['trotz' => isset($trotz[$alt])]))[0] ?? 0); break; }
                $ab[] = $c['asin'];
            }
            if (!$platz) { $ab = []; }
            $log = (array) get_option('sab_lern', []);
            $log[] = ['t' => gmdate('Y-m-d'), 'a' => $alt, 'n' => $neu, 'p' => $platz, 'q' => $q, 'd' => $dif, 'ab' => array_slice($ab, 0, 5)];
            update_option('sab_lern', array_slice($log, -500), false);
        } catch (\Throwable $e) { /* Lernen darf den Tausch nie stören */ }
    }

    /** Trefferquote: wie oft war Platz 1 die Wahl (letzte 30 Tausche aus dem Ranking). @return array{n:int,eins:int,quote:int} */
    public static function lernen_quote(): array {
        $l = array_values(array_filter((array) get_option('sab_lern', []), fn($e) => (int) ($e['p'] ?? 0) > 0));
        $l = array_slice($l, -30); $eins = count(array_filter($l, fn($e) => (int) $e['p'] === 1));
        return ['n' => count($l), 'eins' => $eins, 'quote' => $l ? (int) round(100 * $eins / count($l)) : 0];
    }

    /** Produktblöcke eines Artikels: Tabellen und [amz_karten]-Blöcke samt Beschriftung davor. @return array<int,array{s:int,e:int,html:string,asins:array}> nach Position */
    public static function entz_einheiten(string $c): array {
        $e = [];
        if (preg_match_all('#<table\b.*?</table>#is', $c, $tm, PREG_OFFSET_CAPTURE)) {
            foreach ($tm[0] as [$t, $off]) { if (preg_match('#\[(?:amz_(?:bild|produkt|karte|karten|link|titel)|aawp|amazon)\b|amazon\.|amzn\.#i', $t)) { $e[] = ['s' => $off, 'e' => $off + strlen($t), 'html' => $t]; } }
        }
        if (preg_match_all('#\[amz_karten\].*?\[/amz_karten\]#is', $c, $km, PREG_OFFSET_CAPTURE)) {
            foreach ($km[0] as [$t, $off]) { $e[] = ['s' => $off, 'e' => $off + strlen($t), 'html' => $t]; }
        }
        if (preg_match_all('#\[(amz_bild|amz_produkt|amz_karte|aawp|amazon)\b[^\]]*\]#i', $c, $sm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {   // einzelne Platzhalter außerhalb von Tabellen und Kartenblöcken zählen wie in der Wartungsliste mit
            foreach ($sm as $x) {
                $p = (int) $x[0][1]; $in = false;
                foreach ($e as $u0) { if ($p >= $u0['s'] && $p < $u0['e']) { $in = true; break; } }
                if ($in || !preg_match('#\[(?:amz_bild|amz_produkt|amz_karte)\b|\[(?:aawp|amazon)\b[^\]]*(?:thumb|image|box|grid|table)#i', $x[0][0])) { continue; }
                $s0 = $p; $e0 = $p + strlen($x[0][0]);
                $z = stripos($c, '[/' . $x[1][0] . ']', $e0);
                if ($z !== false && $z - $e0 < 3000) { $e0 = $z + strlen($x[1][0]) + 3; }
                if (preg_match('#<p[^>]*>\s*$#i', substr($c, max(0, $s0 - 80), min($s0, 80)), $pm) && preg_match('#^\s*</p>#i', substr($c, $e0, 20), $pn)) { $s0 -= strlen($pm[0]); $e0 += strlen($pn[0]); }
                $e[] = ['s' => $s0, 'e' => $e0, 'html' => substr($c, $s0, $e0 - $s0)];
            }
        }
        usort($e, fn($a, $b) => $a['s'] <=> $b['s']);
        $re = '#(?:asin|fields|box|link|data-sab-asin)\s*=\s*["\']?([A-Z0-9]{10})\b|/(?:dp|gp/product|product)/([A-Z0-9]{10})\b#i';
        foreach ($e as &$u) {
            $vor = substr($c, max(0, $u['s'] - 320), min($u['s'], 320));
            if (preg_match('#(?:<p[^>]*>\s*)?<strong>[^<]{2,100}</strong>(?:\s*<br\s*/?>)?(?:\s*</p>)?\s*$#i', $vor, $m) || preg_match('#<h[3-6][^>]*>[^<]{2,100}</h[3-6]>\s*$#i', $vor, $m)) { $u['s'] -= strlen($m[0]); }
            $u['html'] = substr($c, $u['s'], $u['e'] - $u['s']);
            $u['asins'] = [];
            if (preg_match_all($re, $u['html'], $am, PREG_SET_ORDER)) { foreach ($am as $x) { $u['asins'][strtoupper(($x[1] ?? '') !== '' ? $x[1] : ($x[2] ?? ''))] = 1; } }
            $u['asins'] = array_keys($u['asins']);
        }
        unset($u);
        return $e;
    }

    /**
     * Zerlegt einen Block mit mehr als zwei Produkten (Kartenblock oder Tabelle mit mehr als zwei Produktspalten) in Paare:
     * das erste Paar bleibt, die weiteren werden eigene Zweierblöcke (ein übrig bleibendes einzelnes Produkt wird ein Einerblock).
     * @return array{bleibt:string,extra:string[]}|null
     */
    public static function entz_zerlegen(string $html): ?array {
        if (preg_match('#^(.*?)\[amz_karten\](.*)\[/amz_karten\](.*)$#is', $html, $m)) {
            $teile = preg_split('#(?=\[amz_karte\b)#i', $m[2], -1, PREG_SPLIT_NO_EMPTY);
            if (!$teile || count($teile) <= SAB::HAUFEN_MAX) { return null; }
            $paare = array_chunk($teile, 2); $extra = [];
            foreach (array_slice($paare, 1) as $pp) { $extra[] = '[amz_karten]' . implode('', $pp) . '[/amz_karten]'; }
            return ['bleibt' => $m[1] . '[amz_karten]' . implode('', $paare[0]) . '[/amz_karten]' . $m[3], 'extra' => $extra];
        }
        if (preg_match('#^(.*?)(<table\b[^>]*>)(.*)</table>(.*)$#is', $html, $m) && stripos($m[3], '<table') === false && stripos($m[3], 'colspan') === false && stripos($m[3], 'rowspan') === false) {
            if (!preg_match_all('#(<tr\b[^>]*>)(.*?)</tr>#is', $m[3], $rm, PREG_SET_ORDER)) { return null; }
            $zeilen = []; $n = null;
            foreach ($rm as $r) {
                if (!preg_match_all('#(<t[dh]\b[^>]*>.*?</t[dh]>)#is', $r[2], $cm)) { return null; }
                if ($n === null) { $n = count($cm[1]); } elseif ($n !== count($cm[1])) { return null; }
                $zeilen[] = [$r[1], $cm[1]];
            }
            if ($n === null || $n <= SAB::HAUFEN_MAX) { return null; }
            $tb = stripos($m[3], '<tbody') !== false;
            $bau = function (array $spalten) use ($zeilen, $m, $tb): string {
                $o = '';
                foreach ($zeilen as [$tr, $cells]) { $o .= $tr . implode('', array_map(fn($i) => $cells[$i], $spalten)) . '</tr>'; }
                return $m[2] . ($tb ? '<tbody>' . $o . '</tbody>' : $o) . '</table>';
            };
            $paare = array_chunk(range(0, $n - 1), 2); $extra = [];
            foreach (array_slice($paare, 1) as $pp) { $extra[] = $bau($pp); }
            return ['bleibt' => $m[1] . $bau($paare[0]) . $m[4], 'extra' => $extra];
        }
        return null;
    }

    /** ASINs eines Blocks (ein Eintrag je Produkt). */
    public static function entz_asins(string $html): array {
        $re = '#(?:asin|fields|box|link|data-sab-asin)\s*=\s*["\']?([A-Z0-9]{10})\b|/(?:dp|gp/product|product)/([A-Z0-9]{10})\b#i'; $o = [];
        if (preg_match_all($re, $html, $am, PREG_SET_ORDER)) { foreach ($am as $x) { $o[strtoupper(($x[1] ?? '') !== '' ? $x[1] : ($x[2] ?? ''))] = 1; } }
        return array_keys($o);
    }

    /** Stellen im Text, an denen ein Block stehen darf: nach einem Absatz, einer Überschrift oder Leerzeile, außerhalb von Tabellen, Listen, Bildunterschriften usw. @return int[] */
    public static function entz_stellen(string $c): array {
        $out = []; $tiefe = 0;
        if (!preg_match_all('#<(/?)(table|ul|ol|figure|blockquote|div|details|pre|script|style)\b[^>]*>|\[caption[^\]]*\]|\[/caption\]|\[amz_karten\]|\[/amz_karten\]|</p>|</h[1-6]>|\r?\n[ \t]*\r?\n#i', $c, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) { return $out; }
        foreach ($m as $x) {
            $t = strtolower($x[0][0]); $pos = (int) $x[0][1] + strlen($x[0][0]);
            if (preg_match('#^<(table|ul|ol|figure|blockquote|div|details|pre|script|style)\b#', $t) || $t === '[amz_karten]' || strpos($t, '[caption') === 0) { $tiefe++; }
            elseif (preg_match('#^</(table|ul|ol|figure|blockquote|div|details|pre|script|style)>#', $t) || $t === '[/amz_karten]' || $t === '[/caption]') { $tiefe = max(0, $tiefe - 1); if ($tiefe === 0) { $out[] = $pos; } }
            elseif ($tiefe === 0 && !preg_match('#^</h[1-6]>#', $t)) { $out[] = $pos; }   // nicht direkt hinter eine Überschrift: sie soll bei ihrem Text bleiben
        }
        return array_values(array_unique($out));
    }

    /**
     * Plan zum Entzerren: In jedem Haufen (mehr als HAUFEN_MAX Produkte ohne Text dazwischen) bleibt der erste Block stehen, die übrigen wandern
     * an die Stelle, an der der Artikel am meisten über ihre Produkte schreibt, mit möglichst großem Abstand zu anderen Blöcken.
     * @return array{neu:string,schritte:array,haufen:int}
     */
    public static function entzerren_plan(string $c, array $d, array $namen): array {
        $u = self::entz_einheiten($c); $haufen = []; $cl = [];
        foreach ($u as $i => $x) {
            if ($cl && $i > 0) {
                $zw = trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('/\[[^\]]*\]/', ' ', mb_scrub(substr($c, $u[$i - 1]['e'], max(0, $x['s'] - $u[$i - 1]['e'])))))));
                if ($x['s'] < $u[$i - 1]['e'] || mb_strlen($zw) < SAB::HAUFEN_TEXT) { $cl[] = $i; continue; }
                $haufen[] = $cl; $cl = [];
            }
            $cl[] = $i;
        }
        if ($cl) { $haufen[] = $cl; }
        $bewegen = []; $teilen = [];
        foreach ($haufen as $h) {
            $anz = 0; foreach ($h as $i) { $anz += max(1, count($u[$i]['asins'])); }
            if ($anz <= SAB::HAUFEN_MAX) { continue; }
            foreach ($h as $k => $i) {
                if ($k > 0) { $bewegen[] = $i; }
                elseif (self::entz_zerlegen($u[$i]['html']) !== null) { $teilen[] = $i; }   // der erste Block bleibt, hat er mehr als zwei Produkte, wird er aufgeteilt
            }
        }
        $res = ['neu' => $c, 'schritte' => [], 'haufen' => count(array_filter($haufen, fn($h) => count($h) > 1 || self::entz_zerlegen($u[$h[0]]['html']) !== null))];
        if (!$bewegen && !$teilen) { return $res; }
        // Blöcke herausnehmen bzw. verkleinern (von hinten nach vorn), Überreste nach Doppel-Trennlinien aufräumen
        $rest = $c; $raus = [];
        $ops = [];
        foreach ($bewegen as $i) {
            $z = self::entz_zerlegen($u[$i]['html']);
            if ($z) { foreach ($z['extra'] as $n => $ex) { $raus[sprintf('%05d-%02d', $i, $n + 1)] = array_merge($u[$i], ['html' => $ex, 'asins' => self::entz_asins($ex)]); } $raus[sprintf('%05d-00', $i)] = array_merge($u[$i], ['html' => $z['bleibt'], 'asins' => self::entz_asins($z['bleibt'])]); }
            else { $raus[sprintf('%05d-00', $i)] = $u[$i]; }
            $ops[] = [$u[$i]['s'], $u[$i]['e'], ''];
        }
        foreach ($teilen as $i) {
            $z = self::entz_zerlegen($u[$i]['html']);
            foreach ($z['extra'] as $n => $ex) { $raus[sprintf('%05d-%02d', $i, $n + 1)] = array_merge($u[$i], ['html' => $ex, 'asins' => self::entz_asins($ex)]); }
            $ops[] = [$u[$i]['s'], $u[$i]['e'], $z['bleibt']];
        }
        usort($ops, fn($a, $b) => $b[0] <=> $a[0]);
        foreach ($ops as [$os, $oe, $ersatz]) { $rest = substr($rest, 0, $os) . $ersatz . substr($rest, $oe); }
        $rest = preg_replace('#(<hr\s*/?>\s*){2,}#i', '<hr />' . "\n", $rest);
        $stellen = self::entz_stellen($rest); $plaetze = [];   // bereits vergebene Stellen
        // Wörter, die fast überall im Artikel vorkommen (z. B. „Pflanzen“, „Schnecken“), sagen nichts über die passende Stelle
        $flach = preg_replace('/\s+/', ' ', strip_tags(preg_replace('/\[[^\]]*\]/', ' ', mb_scrub($rest)))); $stuecke = str_split($flach, 1500); $haeufigkeit = [];
        foreach ($stuecke as $st1) { foreach (SAB::woerter($st1) as $w) { $haeufigkeit[$w] = ($haeufigkeit[$w] ?? 0) + 1; } }
        $haeufig = array_keys(array_filter($haeufigkeit, fn($n) => $n >= max(3, 0.4 * count($stuecke))));
        $feste = self::entz_einheiten($rest);
        ksort($raus);
        foreach ($raus as $i => $blk) {
            $text = ''; foreach ($blk['asins'] as $a) { $text .= ' ' . ($namen[$a] ?? '') . ' ' . (string) ($d['items'][$a]['titel'] ?? ''); }
            preg_match_all('/titel="([^"]*)"/u', $blk['html'], $tt); $text .= ' ' . implode(' ', $tt[1]) . ' ' . trim(strip_tags(preg_replace('/\[[^\]]*\]/', ' ', $blk['html'])));
            $w1 = array_values(array_diff(SAB::woerter($text), $haeufig)); $a1 = SAB::arten($text);
            $beste = null;
            foreach ($stellen as $pos) {
                $txt = function (int $von, int $len) use ($rest): string { return trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('/\[[^\]]*\]/', ' ', mb_scrub(substr($rest, max(0, $von), max(0, $len))))))); };
                $f1 = $txt($pos - 400, min($pos, 400)); $f2 = $txt($pos - 900, min($pos - 400, 500)); $fenster = trim($f2 . ' ' . $f1);   // nur Text davor: der Block steht HINTER dem Absatz, der von seinen Produkten handelt
                $tr = 2 * count(array_intersect($w1, SAB::woerter($f1))) + count(array_intersect($w1, SAB::woerter($f2))); $ar = count(array_intersect($a1, SAB::arten($f1))) + count(array_intersect($a1, SAB::arten($f2)));
                $abst = PHP_INT_MAX;
                foreach (array_merge($feste, array_map(fn($p) => ['s' => $p, 'e' => $p], $plaetze)) as $f) { $abst = min($abst, $pos <= $f['s'] ? $f['s'] - $pos : ($pos >= $f['e'] ? $pos - $f['e'] : 0)); }
                if ($abst === 0) { continue; }
                $wert = 10 * $tr + 25 * $ar + ($abst >= SAB::ENTZERREN_ABSTAND ? min($abst, 20000) / 1000 : -1000 + (int) ($abst / 10));
                if ($beste === null || $wert > $beste['wert']) { $beste = ['pos' => $pos, 'wert' => $wert, 'tr' => $tr, 'ar' => $ar, 'abst' => $abst === PHP_INT_MAX ? 99999 : $abst, 'fenster' => $fenster]; }
            }
            if ($beste === null) { continue; }
            $plaetze[] = $beste['pos'];
            $res['schritte'][] = ['unit' => $blk, 'pos' => $beste['pos'], 'tr' => $beste['tr'], 'ar' => $beste['ar'], 'abst' => $beste['abst'], 'kontext' => mb_substr($beste['fenster'], max(0, mb_strlen($beste['fenster']) - 330), 300), 'danach' => mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('/\[[^\]]*\]/', ' ', mb_scrub(substr($rest, $beste['pos'], 700)))))), 0, 110)];
        }
        if (!$res['schritte']) { return $res; }
        $ins = $res['schritte']; usort($ins, fn($a, $b) => $b['pos'] <=> $a['pos']);
        $neu = $rest;
        foreach ($ins as $st) { $neu = substr($neu, 0, $st['pos']) . "\n\n" . trim($st['unit']['html']) . "\n\n" . substr($neu, $st['pos']); }
        $neu = preg_replace('#(<hr\s*/?>\s*){2,}#i', '<hr />' . "\n", $neu);
        $res['neu'] = $neu;
        return $res;
    }

    /** Artikeltext ohne Produktblöcke, Trennlinien und Leerraum: vor und nach dem Entzerren muss er identisch sein. */
    public static function text_ohne_bloecke(string $c): string {
        $u = self::entz_einheiten($c);
        foreach (array_reverse($u) as $x) { $c = substr($c, 0, $x['s']) . substr($c, $x['e']); }
        return preg_replace('#\s+|<hr\s*/?>#i', '', $c);
    }

    /** Vorschau mit Zahlen und Textstellen; Knopf zum Anwenden (mit Sicherung) und zum Zurücksetzen. */
    public static function entzerren_vorschau_html(int $id): string {
        $post = get_post($id); if (!$post) { return '<p>Artikel nicht gefunden.</p>'; }
        $c = (string) $post->post_content; $d = SAB::uebersicht_daten(SAB::land(''), false); $namen = SAB::produkte();
        $plan = self::entzerren_plan($c, (array) $d, $namen);
        $h = '<h3>Haufen entzerren: „' . esc_html($post->post_title) . '“</h3>';
        $zur = get_post_meta($id, '_sab_entzerren_backup', true) !== '';
        if ($zur) { $h .= '<form method="post" style="margin:8px 0">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="entzerren_zurueck"><input type="hidden" name="sab_id" value="' . $id . '"><button class="button">Entzerren rückgängig machen</button> <span class="description">Stellt den Artikel auf den Stand vor dem Entzerren.</span></form>'; }
        if (!$plan['schritte']) { return $h . '<p>' . ($plan['haufen'] ? 'Es gibt einen Haufen, aber ich finde keine geeignete Stelle zum Verschieben.' : 'In diesem Artikel steht kein Haufen (mehr als ' . SAB::HAUFEN_MAX . ' Produkte ohne Text dazwischen).') . '</p>'; }
        $gleich = self::text_ohne_bloecke($c) === self::text_ohne_bloecke($plan['neu']);
        $h .= '<p><strong>Es wird kein Text eingefügt, geändert oder gelöscht</strong>, nur Produktblöcke werden verschoben, und zwar ans Ende eines Absatzes (nie direkt hinter eine Überschrift). Kontrolle: Artikeltext ohne Produktblöcke vorher und nachher ' . ($gleich ? '<span style="color:#1a7f37;font-weight:700">identisch &#10003;</span>' : '<span style="color:#a00;font-weight:700">NICHT identisch, bitte nicht anwenden</span>') . '. Es wird nichts gespeichert, bevor du „Jetzt entzerren“ klickst. Je Haufen bleibt der erste Block stehen, die anderen wandern dorthin, wo der Artikel über ihre Produkte schreibt, mit möglichst viel Abstand zu anderen Blöcken (Ziel: mindestens ' . SAB::ENTZERREN_ABSTAND . ' Zeichen Text).</p><ol>';
        foreach ($plan['schritte'] as $st) {
            $pn = []; foreach ($st['unit']['asins'] as $a) { $pn[] = '<code>' . esc_html($a) . '</code> ' . esc_html(($namen[$a] ?? '') ?: SAB::kurzname_aus_titel((string) ($d['items'][$a]['titel'] ?? ''))); }
            $h .= '<li><strong>Block mit ' . implode(' und ', $pn ?: ['(ohne erkennbare ASIN)']) . '</strong><br><span style="color:#666">Bisher: ab Zeichen ' . (int) $st['unit']['s'] . ' (Haufen)</span><br>Neu: <strong>hinter</strong> <em>„… ' . esc_html($st['kontext']) . '“</em>' . (($st['danach'] ?? '') !== '' ? '<br><strong>vor</strong> <em>„' . esc_html($st['danach']) . ' …“</em>' : '') . '<br><small>' . ((int) $st['tr'] + (int) $st['ar'] === 0 ? 'Passung: keine thematisch passende Stelle gefunden, deshalb gleichmäßig verteilt' : 'Passung: ' . (int) $st['tr'] . ' gemeinsame Wörter, ' . (int) $st['ar'] . ' gleiche Produktart') . ' · Abstand zum nächsten Block: ' . ($st['abst'] >= 99999 ? 'sehr groß' : (int) $st['abst'] . ' Zeichen') . ($st['abst'] < SAB::ENTZERREN_ABSTAND ? ' <span style="color:#a00">(weniger als gewünscht)</span>' : '') . '</small></li>';
        }
        $h .= '</ol><form method="post" style="margin:12px 0">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="entzerren_los"><input type="hidden" name="sab_id" value="' . $id . '"><input type="hidden" name="sab_hash" value="' . md5($c) . '"><button class="button button-primary button-hero"' . ($gleich ? '' : ' disabled') . '>Jetzt entzerren</button> <span class="description">Der Artikel wird vorher gesichert, danach siehst du ihn mit „Stelle ansehen“ im Browser.</span></form>';
        return $h;
    }

    /** Suchfeld „Im ganzen Bestand suchen“, „Weitere vier Vorschläge“ und Handy-Darstellung der Austausch-Karten (gemeinsam für Austausch und Umbau). */
    public static function austausch_skript(array $d, array $trotz, array $namen, string $land): string {
        $ps = []; foreach (SAB::alle_asins() as $a_) { $ps[] = [(string) $a_, (string) ($namen[$a_] ?? ''), mb_substr((string) ($d['items'][$a_]['titel'] ?? ''), 0, 90), isset($d['items'][$a_]) ? (int) SAB::score(array_merge((array) $d['items'][$a_], ['trotz' => isset($trotz[$a_])]))[0] : -1]; }
        $out = '<script>window.SAB_PS=' . wp_json_encode($ps) . ';window.SAB_DP=' . wp_json_encode('https://' . SAB::LAENDER[$land][0] . '/dp/') . ';'
            . "function sabNz(x){return x.toLowerCase().replace(/(\\d+(?:[.,]\\d+)?)[\\s-]*(volt|amperestunden?|ah|mah|watt|liter|kg|ml|cm|mm|v|w|l)(?![a-zäöüß])/g,function(a,n,u){var m={volt:'v',amperestunde:'ah',amperestunden:'ah',watt:'w',liter:'l'};return n+(m[u]||u)});}"
            . "function sabRun(w){var t=w.querySelector('.sab-ps-in'),out=w.querySelector('.sab-ps-out'),q=sabNz(t.value).trim().split(/\\s+/).filter(Boolean),alt=w.getAttribute('data-alt'),r=[],h='';if(!q.length){out.innerHTML='';return;}"
            . "for(var i=0;i<window.SAB_PS.length;i++){var p=window.SAB_PS[i],hay=sabNz(p[0]+' '+p[1]+' '+p[2]),c=0;if(p[0]===alt){continue;}for(var j=0;j<q.length;j++){if(hay.indexOf(q[j])>=0){c++;}}if(c){r.push([c,p]);}}"
            . "r.sort(function(a,b){return b[0]-a[0]||b[1][3]-a[1][3]});r=r.slice(0,8);"
            . "r.forEach(function(x){var p=x[1];h+='<div style=\"display:flex;gap:8px;align-items:center;padding:3px 0;border-bottom:1px solid #eee\"><button type=\"button\" class=\"button button-small sab-ps-pick\" data-asin=\"'+p[0]+'\" data-name=\"'+(p[1]||p[2]).replace(/\"/g,'')+'\">wählen</button><span><strong>'+(p[1]||p[2]||'(ohne Name)').replace(/</g,'&lt;')+'</strong> <small>'+(q.length>1?x[0]+' von '+q.length+' Begriffen · ':'')+(p[3]>=0?'Score '+p[3]+' · ':'')+p[0]+'</small></span> <a href=\"'+window.SAB_DP+p[0]+'\" target=\"_blank\" rel=\"noopener\">bei Amazon ansehen ↗</a></div>';});"
            . "out.innerHTML=h||'<em>Kein Treffer im Bestand.</em>';}"
            . "document.addEventListener('input',function(e){var t=e.target;if(t.classList&&t.classList.contains('sab-ps-in')){sabRun(t.closest('.sab-ps'));}});"
            . "document.addEventListener('keydown',function(e){var t=e.target;if(e.key==='Enter'&&t.classList&&t.classList.contains('sab-ps-in')){e.preventDefault();sabRun(t.closest('.sab-ps'));}});"
            . "document.addEventListener('click',function(e){var t=e.target;if(!t.closest){return;}var g=t.closest('.sab-ps-go'),c=t.closest('.sab-ps-chip');if(g){e.preventDefault();sabRun(g.closest('.sab-ps'));}if(c){e.preventDefault();var w=c.closest('.sab-ps');w.querySelector('.sab-ps-in').value=c.getAttribute('data-q');sabRun(w);}});"
            . "document.querySelectorAll('.sab-ps').forEach(function(w){if(w.querySelector('.sab-ps-in').value){sabRun(w);}});"
            . "document.addEventListener('click',function(e){var b=e.target;if(!b.classList||!b.classList.contains('sab-ps-pick')){return;}var w=b.closest('.sab-ps'),alt=w.getAttribute('data-alt');document.querySelector('input[name=\"sab_eigen['+alt+']\"]').value=b.getAttribute('data-asin');var nf=document.querySelector('input[name=\"sab_eigen_name['+alt+']\"]');if(nf&&!nf.value){nf.value=b.getAttribute('data-name');}document.getElementById('sabr_'+alt).checked=true;w.querySelector('.sab-ps-out').innerHTML='<strong>Gewählt: '+b.getAttribute('data-asin')+'</strong> (steht unter „Eigene ASIN“, dann „Jetzt tauschen“)';});</script>";
        $out .= '<style>@media(max-width:782px){.sab-tk{padding:8px!important;overflow:hidden}.sab-tk,.sab-tk *{max-width:100%;box-sizing:border-box;overflow-wrap:anywhere}.sab-tk-kopf{flex-direction:column;align-items:flex-start!important}.sab-tk-k{flex:1 1 100%!important;max-width:none!important}.sab-tk input[type=text]{width:100%!important;max-width:100%!important;size:auto}.sab-tk .sab-ps-out>div{flex-wrap:wrap}}</style>';
        $out .= '<script>document.addEventListener("click",function(e){var t=e.target;if(!t.closest)return;var b=t.closest(".sab-weiter");if(b){var k=+b.getAttribute("data-n"),c=b.closest(".sab-tk");c.querySelectorAll(".sab-g"+k).forEach(function(x){x.style.display="flex"});b.setAttribute("data-n",k+1);if(!c.querySelector(".sab-g"+(k+1)))b.style.display="none";return}var kb=t.closest(".sab-kopieren");if(kb){var ta=document.getElementById(kb.getAttribute("data-ziel"));if(ta){ta.select();try{(navigator.clipboard?navigator.clipboard.writeText(ta.value):Promise.reject()).catch(function(){document.execCommand("copy")})}catch(x){document.execCommand("copy")}var ok=kb.parentNode.querySelector(".sab-kopiert");if(ok)ok.style.display="inline"}return}var r=t.closest(".sab-kn input");if(r){var l=r.closest(".sab-tk-k");if(l){var a=l.querySelector("input[name^=sab_a]");if(a)a.checked=true}}});</script>';
        return $out;
    }

    /** Merkt sich Produkte, für die der Austausch (fast) keinen passenden Ersatz findet („Ersatz gesucht“); Einträge mit wieder genug Kandidaten fallen weg. Schreibt nur bei Änderung. @param array<int,array> $liste Zeilen wie in ersatz_prompt_html */
    public static function ersatz_gesucht_merken(array $liste, array $gruppen = [], string $land = ''): array {
        $alt = (array) get_option('sab_ersatz_gesucht', []); $neu = $alt; $jetzt = time();
        foreach ($liste as $r) {
            $a = (string) $r[0]; $art = ''; foreach ($gruppen as $gn => $asins) { if (in_array($a, $asins, true)) { $art = (string) $gn; break; } }
            if ((int) $r[4] >= 2) { unset($neu[$a]); continue; }
            $neu[$a] = ['name' => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $r[1])), 0, 120), 'art' => $art !== '' ? $art : (string) $r[3], 'land' => $land, 'seiten' => (int) $r[6], 'kontext' => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $r[2])), 0, 120), 'n' => (int) $r[4], 'ts' => (int) ($alt[$a]['ts'] ?? $jetzt)];
        }
        foreach ($neu as $a => $e) { if ($jetzt - (int) $e['ts'] > 45 * DAY_IN_SECONDS) { unset($neu[$a]); } }
        if ($neu != $alt) { update_option('sab_ersatz_gesucht', $neu, false); }
        return $neu;
    }

    /** Abschnitt „Ersatz gesucht“ für die Helferaufgaben: Liste und kopierbare Zeilen. */
    public static function ersatz_gesucht_html(array $gesucht): string {
        $im_bestand = array_flip(SAB::alle_asins()); $gesucht = array_filter($gesucht, fn($k) => isset($im_bestand[$k]), ARRAY_FILTER_USE_KEY);
        if (!$gesucht) { return ''; }
        $land = SAB::land(''); $host = preg_replace('#^www\.#', '', strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST))); $z = '';
        $h = '<h3 style="margin-top:2em">Ersatz gesucht (' . count($gesucht) . ')</h3><p class="description">Hier hat das Plugin selbst festgestellt, dass der Bestand und die Ersatz-Datenbank keinen (oder nur einen) passenden Ersatz kennen. Die Helfer-Sitzungen suchen bei Amazon (' . esc_html(SAB::LAENDER[$land][0]) . ') nach dem Titel und tragen den Fund in die Ersatz-Datenbank ein (Reiter Score) und die Handdaten nach. Keine tötenden oder verletzenden Produkte.</p><table class="widefat striped" style="max-width:980px"><thead><tr><th>Produkt</th><th>Produktart</th><th>Seiten</th><th>Kandidaten</th></tr></thead><tbody>';
        foreach ($gesucht as $a => $e) {
            $h .= '<tr><td><code>' . esc_html((string) $a) . '</code> ' . esc_html((string) $e['name']) . '</td><td>' . esc_html((string) $e['art']) . '</td><td>' . (int) $e['seiten'] . '</td><td>' . (int) $e['n'] . '</td></tr>';
            $z .= str_replace('|', '/', (string) $e['art']) . ' | ' . $land . ' | ' . $a . ' | ' . str_replace('|', ' ', (string) $e['name']) . ' | ' . $host . ' | ' . str_replace('|', ' ', (string) $e['kontext']) . "\n";
        }
        return $h . '</tbody></table><p class="description"><strong>Auftragszeilen zum Kopieren</strong> (Produktart | Land | ALTE ASIN | Titel | Seite | Text vor dem Link). Antwort der Sitzung je Fund im Format der Ersatz-Datenbank: <code>Produktart | Land | NEUE ASIN | neu | Datum | Quelle</code>:</p><textarea readonly rows="' . min(10, count($gesucht) + 1) . '" class="large-text code" onclick="this.select()">' . esc_textarea($z) . '</textarea>';
    }

    public static function ersatz_prompt_html(array $liste): string {
        $gs = self::ersatz_gesucht_html(self::ersatz_gesucht_merken($liste, SAB::gruppen(), SAB::land('')));
        if (!$liste) { return $gs; }
        $host = preg_replace('#^www\.#', '', strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST))); $dat = gmdate('Y-m-d');
        usort($liste, fn($a, $b) => ((int) $a[4] <=> (int) $b[4]));
        $p = "Aufgabe: Suche bei Amazon (" . SAB::LAENDER[SAB::land('')][0] . ") Ersatzprodukte für die folgenden Produkte der Seite $host. Zu jedem Produkt mindestens 8, besser 12 Kandidaten, die zum Produkt passen.\n\n"
           . "Regeln: gleiche Bauart wie im Kontext (Einzel bleibt Einzel, Doppel bleibt Doppel; Material und Tierart müssen passen), mindestens 4 Sterne und 30 Bewertungen (wenige Bewertungen sind ok, wenn sie sehr gut sind), Prime wenn möglich, lieferbar, keine tötenden oder verletzenden Produkte (keine Netze, Fallen, Gift, Kieselgur, Eierschalen, Salz, Leim), möglichst auch in UK/USA erhältlich. Nimm Amazons „ähnliche Produkte“ zuerst, sonst suche mit Titel oder dem im Kontext genannten Produkt. Amazon nur normal ansehen, nichts auslesen, was Amazons Bedingungen verbietet.\n\n"
           . "Ausgabe: je Produkt eine Zeile im Format `ALTE-ASIN | NEU1, NEU2, NEU3, ... | $dat` (nur ASINs). Die Zeilen gehen an den Plugin-Thread zum Einbau in „Treffer der Amazon-Suche“.\n\nProdukte (" . count($liste) . "):\n";
        foreach ($liste as $i => $r) {
            $mk = []; foreach (SAB::merkmale($r[1] . ' ' . $r[5] . ' ' . $r[2]) as $g => $w) { $mk[] = $g . ': ' . implode('/', $w); }
            $p .= ($i + 1) . '. ' . $r[0] . ' | Titel/Name: ' . (SAB::generischer_linktext((string) $r[1]) || trim((string) $r[1]) === '' ? '(Textlink ohne Produktnamen: Satz davor beachten)' : trim(preg_replace('/\s+/', ' ', $r[1]))) . ($r[3] !== '' ? ' | Kategorie: ' . $r[3] : '') . ' | Seite: ' . $host . ' (' . (int) $r[6] . ' Artikel) | Text davor: ' . ($r[2] !== '' ? '„' . trim(preg_replace('/\s+/', ' ', $r[2])) . '“' : '–') . (($sbg = SAB::schluesselbegriffe((string) $r[2])) ? ' | Suchbegriffe aus dem Satz: ' . implode(', ', $sbg) : '') . ($mk ? ' | Merkmale: ' . implode(', ', $mk) : '') . ' | bisher ' . (int) $r[4] . ' Vorschläge' . "\n";
        }
        return '<div class="notice notice-info inline" style="padding:8px 14px"><p><strong>Prompt für die Suche-Sitzung (' . count($liste) . ' Produkte mit weniger als 4 Vorschlägen).</strong> Mit einem Klick kopieren und im Hauptthread einfügen.</p><textarea readonly id="sab-prompt" rows="6" class="large-text code">' . esc_textarea($p) . '</textarea><p><button type="button" class="button button-primary sab-kopieren" data-ziel="sab-prompt">Prompt kopieren</button> <a class="button" download="suchauftrag-' . esc_attr($host) . '-' . esc_attr($dat) . '.txt" href="data:text/plain;charset=utf-8,' . rawurlencode($p) . '">als Datei herunterladen</a> <span class="description sab-kopiert" style="display:none">Kopiert.</span></p></div>' . $gs;
    }

    /** Eigene Abschnitte unter der Austauschliste: Produkte ohne Kandidat („Wartet auf Amazon-Suche“) und Tierschädliches („Entscheidung nötig“). */
    public static function austausch_abschnitte_html(array $d, string $land): string {
        $h = '';
        if (SAB::$tk_warte) {
            $h .= '<h3 style="margin-top:2em">Wartet auf Amazon-Suche (' . count(SAB::$tk_warte) . ')</h3><p class="description">Für diese Produkte gibt es noch keinen einzigen Kandidaten. Sie stehen im Suchauftrag unten; sobald die Treffer eingetragen sind, erscheinen sie oben als Karte.</p><ul>';
            foreach (SAB::$tk_warte as $z) { $h .= '<li><code>' . esc_html($z['alt']) . '</code> ' . esc_html($z['name'] !== '' ? $z['name'] : 'Name unbekannt') . ' <small>(' . esc_html($z['grund']) . '; ' . (int) $z['seiten'] . ' Seite' . ($z['seiten'] === 1 ? '' : 'n') . ')</small>' . (!empty($z['aus']) ? ' <small style="color:#8a5a00">· ' . count($z['aus']) . ' Kandidaten aussortiert' . (!empty($z['aus'][0]['grund']) ? ' (' . esc_html($z['aus'][0]['grund']) . ')' : ' (passen nicht zum Satz/Produkt)') . ', z. B. ' . esc_html(mb_substr((string) $z['aus'][0]['titel'], 0, 50)) . '</small>' : '') . ' <a href="' . esc_url(SAB::such_link(SAB::suchtext_aus_satz((string) $z['name'], (string) $z['alt'], SAB::text_vor_stelle((string) $z['alt'], (array) $z['f'])))) . '" target="_blank" rel="noopener">bei Amazon suchen ↗</a>';
                $nr = 0; foreach ((array) $z['f'] as $pid => $f) { if (++$nr > 3) { break; } $h .= ' · <a href="' . esc_url(admin_url('post.php?post=' . (int) $pid . '&action=edit&sab_zeige=' . $z['alt'])) . '" target="_blank" rel="noopener">' . esc_html($f['titel'] ?: ('Beitrag ' . $pid)) . '</a>' . ' (<a href="' . esc_url(add_query_arg('sab_zeige', $z['alt'], (string) get_permalink((int) $pid))) . '" target="_blank" rel="noopener"><strong>im Frontend tauschen</strong></a>)'; }
                $h .= '</li>'; }
            $h .= '</ul>';
        }
        if (SAB::$tk_toet) {
            $h .= '<h3 style="margin-top:2em;color:#8a1f1f">Tierschädlich, Entscheidung nötig: ersetzen, löschen oder lassen (' . count(SAB::$tk_toet) . ')</h3><p class="description">Diese Produkte können Tiere töten oder verletzen. Sie werden nie automatisch ersetzt oder vorgeschlagen; du entscheidest je Produkt.</p><ul>';
            foreach (SAB::$tk_toet as $z) {
                $li = ''; $nr = 0;
                foreach ((array) $z['f'] as $pid => $f) { if (++$nr > 6) { break; } $li .= ' <a href="' . esc_url(admin_url('post.php?post=' . (int) $pid . '&action=edit&sab_zeige=' . $z['alt'])) . '" target="_blank" rel="noopener">' . esc_html($f['titel'] ?: ('Beitrag ' . $pid)) . '</a>' . ' (<a href="' . esc_url(add_query_arg('sab_zeige', $z['alt'], (string) get_permalink((int) $pid))) . '" target="_blank" rel="noopener"><strong>im Frontend tauschen</strong></a>)'; }
                $h .= '<li><code>' . esc_html($z['alt']) . '</code> ' . esc_html($z['name'] !== '' ? $z['name'] : 'Name unbekannt') . ' <small>(' . esc_html($z['grund']) . ')</small><br><small>Artikel:' . $li . '</small></li>';
            }
            $h .= '</ul>';
        }
        SAB::$tk_warte = []; SAB::$tk_toet = [];
        return $h;
    }

    public static function austausch_html(bool $helfer = false): string {
        $land = SAB::land(''); $d = SAB::uebersicht_daten($land, false); $trotz = (array) get_option('sab_trotz', []); $namen = SAB::produkte();
        $h = '<h2>Austausch: Produkte ersetzen, die Amazon nicht mehr liefert</h2>' . '<form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="austausch"><input type="hidden" name="sab_form" value="hinweis_leer">' . self::hinweis_box('austausch', 'austausch', '<p class="description">Hauptaufgabe des Plugins neben der Ausgabe von Bildern, Links und Karten: Produkte, die bei Amazon fehlen, rechtzeitig durch passende ersetzen. Zu jedem Problemprodukt zeigt das Plugin bis zu vier <strong>passende</strong> Kandidaten aus dem eigenen Bestand plus neue Treffer der Amazon-Suche (zwei, bei wenig Passendem im Bestand bis zu vier) (gleiche Art oder Gruppe, bei Spezialprodukten auch zur Textstelle) aus Amazons Alternativen, Favoriten und dem Katalog, geordnet nach Score; der höhere Provisionssatz zählt stark (5 % schlägt 3 %, es sei denn der Score ist deutlich schlechter). Du kannst einen wählen oder eine eigene ASIN eintragen.</p>') . '</form>';
        $h .= self::scan_knopf_html('austausch') . '<form method="post" style="margin:8px 0">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="austausch"><input type="hidden" name="sab_form" value="bilder_nachladen"><button class="button">Alle Bilder jetzt prüfen und nachladen</button> <span class="description">Holt für alle Produkte dieser Seite ohne frisches Bild das Bild sofort und räumt erledigte Warnungen auf. Die Zahl in „Produkte ohne Bild“ unten zeigt, was noch fehlt.</span></form>';
        $h .= self::kaum_geklickt_html($namen);
        if (!empty($d['fehler'])) { return $h . '<div class="notice notice-error inline"><p>' . esc_html($d['fehler']) . '</p></div>'; }
        $faelle = SAB::tausch_faelle((array) $d, $trotz);
        $fund = SAB::fundstellen(array_keys($faelle) ?: ['XXXXXXXXXX']);
        $zeilen = [];
        $dring = [];   // Dringlichkeit 0 bis 100 je Produkt: nicht lieferbar/unklar = 100, sonst schwacher Score, lange Lieferzeit, wenige Sterne
        $marken = (array) get_option('sab_marken', []);
        foreach (SAB::alle_asins() as $a0) {
            $x0 = $d['items'][$a0] ?? null;
            if (self::toetend_asin((string) $a0, (array) $d)) { $dring[$a0] = 100; if (!isset($faelle[$a0])) { $faelle[$a0] = 'Tierschutz'; } continue; }
            if (!$x0) { if (SAB::amazon_unbekannt((string) $a0, (array) $d)) { $dring[$a0] = 100; } continue; }
            $x0['trotz'] = isset($trotz[$a0]);
            if (empty($x0['bild']) && empty($x0['bilder']) && SAB::bild_frisch($land, (string) $a0)) { $x0['bild'] = 'lokal'; $x0['bilder'] = ['lokal']; }   // Bild liegt bereits auf dem Server: nicht als „ohne Bild“ melden
            $sc0 = SAB::score($x0)[0]; $dr0 = self::tausch_dringlichkeit($x0, $sc0, SAB::braucht_bild((string) $a0));
            if (($marken[$a0] ?? '') === 'ers') { $dr0 = max($dr0, 100); }
            if ($dr0 > 0) {
                $dring[$a0] = $dr0;
                if (!isset($faelle[$a0])) {
                    $faelle[$a0] = ($marken[$a0] ?? '') === 'ers' ? 'von dir als „Ersetzen“ markiert' : ($sc0 < 35 ? 'sehr schwacher Score (' . $sc0 . ')' : (isset($x0['liefertage']) && (float) $x0['liefertage'] > 14 ? 'Lieferzeit über 14 Tage' : (isset($x0['sterne']) && $x0['sterne'] !== null && (float) $x0['sterne'] < 3.5 ? 'unter 3,5 Sterne' : 'Prime-Status unklar (bei Amazon nicht erkennbar)')));
                }
            }
        }
        // 0.94.1: Produkte, an deren Stelle Besucher kein Bild sehen („Momentan nicht verfügbar“), gehören immer in den Austausch, auch wenn Amazon sie nicht eindeutig abgewiesen hat
        self::bildfehler_html();   // räumt erledigte und veraltete Einträge der Warnliste auf
        foreach ((array) get_option('sab_bildfehler', []) as $e_) {
            $a_ = strtoupper((string) ($e_['asin'] ?? ''));
            if (!preg_match('/^[A-Z0-9]{10}$/', $a_) || SAB::getauscht($a_) !== $a_) { continue; }
            $dring[$a_] = max((int) ($dring[$a_] ?? 0), 100);
            if (!isset($faelle[$a_])) { $faelle[$a_] = 'kein Bild: Besucher sehen „Momentan nicht verfügbar“'; }
        }
        foreach (SAB::alle_asins() as $a_) {   // Amazon liefert keine Daten, kein eigenes Bild auf dem Server: an der Stelle steht nur der Platzhalter
            $a_ = (string) $a_;
            if (isset($d['items'][$a_]) || isset($faelle[$a_]) || SAB::getauscht($a_) !== $a_ || !SAB::braucht_bild($a_) || is_file(SAB::bild_pfad($land, $a_, 0))) { continue; }
            $dring[$a_] = 100; $faelle[$a_] = 'Amazon liefert weder Titel noch Bild, kein eigenes Bild vorhanden';
        }
        $fund = SAB::fundstellen(array_keys($faelle) ?: ['XXXXXXXXXX']);
        foreach ($faelle as $alt => $grund) {
            $f = $fund[$alt] ?? []; $seiten = count($f); $n = (int) array_sum(array_column($f, 'n'));
            if ($seiten === 0) { continue; }   // steht in keinem Artikel: kein Handlungsbedarf
            $toet = self::toetend_asin((string) $alt, (array) $d);   // steht schon in Artikeln, obwohl es Tiere töten kann: ganz nach oben, Ersatz suchen
            $zeilen[] = ['alt' => $alt, 'grund' => $toet ? 'Tierschutz-Prüfung: Begriff „' . self::toetend_wort((string) $alt, (array) $d) . '“ im Titel, bitte prüfen' : $grund, 'seiten' => $seiten, 'n' => $n, 'name' => (preg_match('/^\s*(angebote?\s+bei\s+amazon|bei\s+amazon|amazon|hier|jetzt|zum\s+produkt|ansehen|link)\b/iu', (string) SAB::anzeige_name($alt, (array) $d, $fund)) ? '' : SAB::anzeige_name($alt, (array) $d, $fund)), 'prio' => $toet ? 1000 * max(1, $seiten) : ($dring[$alt] ?? 100) * max(1, $seiten), 'dr' => $toet ? 1000 : ($dring[$alt] ?? 100), 'f' => $f];
        }
        $okay = (array) get_option('sab_austausch_okay', []); $okay_liste = [];
        if ($okay) {   // „Ist okay so, kann bleiben“: ausblenden, solange Score und Lieferbarkeit sich nicht stark ändern
            $zeilen = array_values(array_filter($zeilen, function ($z_) use ($okay, $d, $trotz, &$okay_liste) {
                $a_ = (string) $z_['alt']; $x_ = $d['items'][$a_] ?? null;
                $sc_ = $x_ ? (int) SAB::score(array_merge((array) $x_, ['trotz' => isset($trotz[$a_])]))[0] : 0;
                if (self::belassen_gilt($a_, (int) $z_['dr'], $sc_, $okay)) { $okay_liste[$a_] = [$z_, $sc_]; return false; }
                return true;
            }));
        }
        usort($zeilen, fn($a, $b) => [(int) ($b['dr'] >= 100), $b['prio'], $b['n']] <=> [(int) ($a['dr'] >= 100), $a['prio'], $a['n']]);   // zuerst alles Nicht-Lieferbare/ohne Bild, darin nach Priorität; danach der Rest
        // Produkte ohne Bild (laut Warnliste, von Amazon unbekannt oder ohne Bild und ohne eigenes Bild) kommen als eigene Dringend-Liste nach oben: zuerst die auf den meisten Seiten
        // Warnliste wurde oben schon aufgeräumt (0.94.1)
        $bf = []; foreach ((array) get_option('sab_bildfehler', []) as $e_) { $bf[(string) ($e_['asin'] ?? '')] = 1; }
        $zb = []; $zr = [];
        foreach ($zeilen as $z_) {
            $a_ = (string) $z_['alt'];
            $xi_ = $d['items'][$a_] ?? null; $unl_ = $xi_ && (empty($xi_['lieferbar']) || ($xi_['status'] ?? '') === 'OUT_OF_STOCK');   // nicht lieferbar: Amazon liefert dann oft keine Bild-URL, das Produkt hat aber eins; es steht ohnehin als „nicht lieferbar“ da
            $z_['bl'] = !$xi_ || (!$unl_ && SAB::braucht_bild($a_) && (isset($bf[$a_]) || (empty($xi_['bilder']) && !is_file(SAB::bild_pfad($land, $a_, 0)) && SAB::braucht_bild($a_))));
            if ($z_['bl']) { $zb[] = $z_; } else { $zr[] = $z_; }
        }
        usort($zb, fn($a, $b) => [$b['seiten'], $b['n']] <=> [$a['seiten'], $a['n']]);
        $hinten = (array) get_option('sab_austausch_hinten', []);   // vom Nutzer ans Ende geschoben
        // 0.94.2: Produkte ohne Bild bleiben immer vorn in „Dringend tauschen“, auch wenn sie früher ans Ende geschoben wurden (Besucher sehen dort kein Bild)
        $zh = array_values(array_filter($zr, fn($z_) => isset($hinten[(string) $z_['alt']])));
        $zr = array_values(array_filter($zr, fn($z_) => !isset($hinten[(string) $z_['alt']])));
        $zeilen = array_merge($zb, $zr, $zh); $nb = count($zb); $nvorn = count($zb) + count($zr);
        $schwelle = (int) get_option('sab_auto_schwelle', 55); $ladeLimit = min(60, $nb + 10);
        $h .= self::austausch_skript($d, $trotz, $namen, $land);
        $h .= '<form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="austausch"><input type="hidden" name="sab_form" value="austausch_viele">'
            . '<h3>Zu tauschen <!--SAB_ZZ-->, wichtigste zuerst</h3><p class="description">Vorausgewählt ist der beste Kandidat ab Score ' . $schwelle . ' mit lieferbarem Angebot. „Nichts tauschen“ lässt das Produkt unverändert. Reihenfolge: zuerst alles, was nicht lieferbar ist, keinen Preis oder kein Bild hat, nach Seitenzahl; danach lieferbare Produkte mit schwachem Score. Es werden immer die ' . $ladeLimit . ' obersten gezeigt; jedes getauschte Produkt rückt das nächste nach, bis nur noch gute Produkte übrig sind.</p>';
        $zaehler = 0; $kopf_a = $kopf_b = $kopf_c = false; $lq = self::lernen_quote(); $ohneVorschlag = [];
        $h .= '<p><button class="button button-primary button-hero" name="sab_form" value="ersatz_suchen">Ersatz suchen</button> <span class="description">Bewertet Bestand und eingetragene Amazon-Treffer neu (nach Titel, Kategorie und Text davor), bis zu 12 Vorschläge je Produkt, 4 auf einmal. Wo zu wenig gefunden wird, steht der Prompt für die Sitzung ganz unten.</span></p><!--SAB_HINWEIS-->';
        $h .= '<!--SAB_H-->';
        $h .= '<p style="font-size:14px"><strong>Amazon-Treffer im Plugin:</strong> ' . count(SAB::such_kandidaten()) . ' Produkte mit Suchtreffern, ' . count((array) get_option('sab_importe_erledigt', [])) . ' Importe eingespielt.</p>';
        $h .= '<!--/SAB_H-->';
        $h .= '<p style="font-size:14px"><strong>Trefferquote der Vorschläge:</strong> ' . ($lq['n'] ? 'Platz 1 gewählt: ' . $lq['eins'] . ' von ' . $lq['n'] . ' (' . $lq['quote'] . ' %)' : 'noch keine Tausche gemerkt') . '. <span class="description">Gemerkt werden nur ASINs und der Platz im Ranking (höchstens 500 Einträge). Übergangene Vorschläge rutschen für dasselbe Produkt nach hinten. ' . ($lq['n'] >= 30 && $lq['quote'] >= 90 ? 'Grün markierte Karten würden bei eingeschalteter Automatik getauscht (noch nicht eingeschaltet).' : 'Eine Auto-Markierung gibt es ab 30 Tauschen mit 90 % Platz 1.') . '</span></p>';
        $h .= '<!--SAB_H-->';
        $h .= '<p class="description">Vor jeder Austauschrunde sucht die Mac-Sitzung zu jedem Produkt bei Amazon nach dem Titel und trägt die besten Treffer mit Score und Provision unten ein (Quelle „Amazon-Suche“).</p>';
        $h .= '<!--/SAB_H-->';
        $man = SAB::asin((string) ($_GET['sab_tausche'] ?? ''));   // 1.0: Knopf „Tauschen“ in der Übersicht öffnet die Austauschkarte für genau dieses Produkt
        if ($man !== '' && in_array($man, array_map('strval', SAB::alle_asins()), true)) {
            $fm = SAB::fundstellen([$man]); $fm_ = $fm[$man] ?? []; $nm_ = SAB::anzeige_name($man, (array) $d, $fm);
            $zm = ['alt' => $man, 'grund' => 'Von dir in der Übersicht zum Tauschen gewählt', 'seiten' => count($fm_), 'n' => (int) array_sum(array_column($fm_, 'n')), 'name' => (preg_match('/^\s*(angebote?\s+bei\s+amazon|bei\s+amazon|amazon|hier|jetzt|zum\s+produkt|ansehen|link)\b/iu', (string) $nm_) ? '' : (string) $nm_), 'prio' => 0, 'dr' => 0, 'f' => $fm_, 'bl' => false];
            $dm = []; SAB::$tk_manuell = true;
            $h .= '<div id="sab-tausche" style="border-left:4px solid #2271b1;padding-left:10px;margin:14px 0"><h3 style="margin-top:0">Gewähltes Produkt tauschen</h3>' . ($zm['seiten'] ? '' : '<p class="description">Dieses Produkt steht in keinem Artikel; ein Tausch ändert nichts.</p>') . SAB::austausch_karte_html($zm, $d, $trotz, $namen, $land, $fm, $lq, $dm) . '</div>';
            SAB::$tk_manuell = false;
        }
        $pos = 0;   // 0.94.2: Position in der Liste für die Zwischenüberschriften (zählt auch Produkte ohne Karte); $zaehler zählt nur gezeigte Karten
        foreach ($zeilen as $z) {
            if ($man !== '' && (string) $z['alt'] === $man) { continue; }   // steht schon oben als gewählte Karte
            $pos++;
            if ($nb > 0 && !$kopf_a) { $kopf_a = true; $h .= '<h3 style="margin:18px 0 6px;color:#8a1f1f">Dringend tauschen: Produkte ohne Bild (' . (int) $nb . '), zuerst die auf den meisten Seiten</h3><p class="description">Hier bekommen Besucher kein Bild. Oben stehen die Produkte, die auf vielen Seiten vorkommen.</p>'; }
            if ($nb > 0 && $pos > $nb && $nvorn > $nb && !$kopf_b) { $kopf_b = true; $h .= '<h3 style="margin:22px 0 6px">Weitere Produkte zu tauschen</h3>'; }
            if ($zh && $pos > $nvorn && !$kopf_c) { $kopf_c = true; $h .= '<h3 style="margin:22px 0 6px;color:#555">Ans Ende geschoben (' . count($zh) . ')</h3><p class="description">Diese Produkte hast du zurückgestellt. Mit „Wieder nach vorn“ stehen sie wieder in der Reihenfolge oben.</p>'; }
            if (++$zaehler > $ladeLimit) { $h .= '<p class="description">… und ' . (count($zeilen) - $ladeLimit) . ' weitere (erst diese erledigen).</p>'; break; }
            SAB::$tk_sammeln = true; $kh = SAB::austausch_karte_html($z, $d, $trotz, $namen, $land, $fund, $lq, $ohneVorschlag); SAB::$tk_sammeln = false;
            if ($kh === '') { $zaehler--; } else { $h .= $kh; }
        }
        $n_karten = max(0, min($zaehler, $ladeLimit)); $n_warte = count(SAB::$tk_warte); $n_toet = count(SAB::$tk_toet);
        $h = str_replace('<!--SAB_ZZ-->', '(' . count($zeilen) . ' Produkte: ' . $n_karten . ' als Karte' . ($n_warte ? ', ' . $n_warte . ' warten auf die Amazon-Suche' : '') . ($n_toet ? ', ' . $n_toet . ' tierschädlich mit Entscheidung nötig' : '') . (count($zeilen) > $ladeLimit ? ', Rest später' : '') . '; ein Produkt zählt einmal, egal wie viele Bild- und Textlinks es hat)', $h);
        $h .= self::austausch_abschnitte_html($d, $land);
        if ($okay_liste) {
            $h .= '<h3 style="margin:22px 0 6px;color:#555">Als okay belassen (' . count($okay_liste) . ')</h3><p class="description">Diese Produkte hast du als „Ist okay so, kann bleiben“ markiert. Sie kommen von selbst zurück, wenn der Score um 15 Punkte oder mehr fällt oder das Produkt nicht mehr lieferbar ist.</p><ul>';
            foreach ($okay_liste as $a_ => [$z_, $sc_]) { $h .= '<li><code>' . esc_html($a_) . '</code> ' . esc_html((string) $z_['name']) . ' <small>(Score jetzt ' . (int) $sc_ . ', gemerkt ' . (int) ($okay[$a_]['score'] ?? 0) . ')</small> <button class="button button-small" name="sab_okay_weg" value="' . esc_attr($a_) . '">Wieder prüfen</button></li>'; }
            $h .= '</ul>';
        }
        $h .= ($zeilen ? '<p><button class="button button-primary button-hero">Auswahl tauschen (jeweils mit Sicherung)</button> <span class="description">Der Tausch gilt in allen Artikeln, Titel und Textlinks folgen dem neuen Bildprodukt. Bis zu 10 pro Klick.</span></p>' : '<p>Nichts zu tauschen.</p>') . '</form>';
        $pr_ = self::ersatz_prompt_html($ohneVorschlag); $no_ = self::name_offen_html();   // Hilfsmittel für die Suche-Sitzung stehen unten, damit die Tauschliste oben beginnt
        $h = str_replace('<!--SAB_HINWEIS-->', ($pr_ !== '' || $no_ !== '') ? '<p class="description">Aufgaben für die Helfer-Sitzungen (Suche-Prompt, Kurznamen prüfen) stehen im Reiter <a href="' . esc_url(admin_url('admin.php?page=sab-helfer')) . '">Helferaufgaben</a>.</p>' : '', $h);
        $h .= '<!--SAB_H--><div id="sab-unten">' . $pr_ . $no_ . '</div>';
        // Austauschliste: Amazons Alternativen im Überblick
        $alts = SAB::amz_alternativen();
        $h .= '<h3 style="margin-top:2em">Amazons Alternativen (Austauschliste)</h3><form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="austausch"><input type="hidden" name="sab_form" value="amz_alt">'
            . '<p class="description">Eine Zeile pro Produkt: <code>ALTE-ASIN | ASIN1, ASIN2, ASIN3 | Datum</code>. Das sind die „alternativen Produkte“, die Amazon auf der Seite eines nicht mehr verfügbaren Produkts zeigt. Die Mac-Sitzung liest sie beim Rundgang und trägt sie hier ein. Nur passende werden oben vorgeschlagen.</p>'
            . '<textarea name="sab_amz_alt" rows="6" class="large-text code">' . esc_textarea((string) get_option('sab_amz_alt', '')) . '</textarea><p><button class="button">Speichern</button> <span class="description">' . count($alts) . ' Produkte mit Alternativen.</span></p></form>';
        $h .= '<p class="description" style="margin-top:2em">Für Fortgeschrittene: <a href="' . esc_url(admin_url('admin.php?page=sab-produkte')) . '">Kurznamen, Ersatzlisten und Austausch-Regeln von Hand bearbeiten</a>.</p>';
        $h .= '<h3 style="margin-top:2em">Treffer der Amazon-Suche</h3><form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="austausch"><input type="hidden" name="sab_form" value="such_kand">'
            . '<p class="description">Wo Amazon keine Alternativen zeigt: Die Mac-Sitzung sucht bei Amazon nach dem Titel des Produkts und trägt hier die besten passenden Treffer ein (gleiches Format: <code>ALTE-ASIN | ASIN1, ASIN2, ASIN3 | Datum</code>). Sie erscheinen oben als „Amazon-Suche“.</p>'
            . '<textarea name="sab_such_kand" rows="5" class="large-text code">' . esc_textarea((string) get_option('sab_such_kand', '')) . '</textarea><p><button class="button">Speichern</button> <span class="description">' . count(SAB::such_kandidaten()) . ' Produkte mit Suchtreffern.</span></p></form>';
        $ag = SAB::auch_gekauft(); $hf = self::auch_haeufigkeit();
        $h .= '<h3 style="margin-top:2em">Kunden kauften auch</h3><form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="austausch"><input type="hidden" name="sab_form" value="auch_gekauft">'
            . '<p class="description">Auf jeder Amazon-Produktseite steht „Kunden, die dies gekauft haben, kauften auch“. Die Mac-Sitzung trägt diese Produkte hier ein (Format: <code>ASIN | ASIN1, ASIN2, ASIN3 | Datum</code>, die ersten etwa zehn). Das Plugin zählt, wie oft ein Produkt vorkommt, ermittelt den Score und schlägt häufig Mitgekauftes beim Austausch vor.</p>'
            . '<textarea name="sab_auch_gekauft" rows="5" class="large-text code">' . esc_textarea((string) get_option('sab_auch_gekauft', '')) . '</textarea><p><button class="button">Speichern</button> <span class="description">' . count($ag) . ' Produkte mit Mitgekauftem.</span></p></form>';
        if ($hf) {
            $h .= '<h4>Am häufigsten mitgekauft</h4><form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="austausch"><input type="hidden" name="sab_form" value="auch_uebernehmen"><table class="widefat striped" style="max-width:860px"><thead><tr><th>Produkt</th><th>Vorkommen</th><th>Score</th><th>Stand</th></tr></thead><tbody>';
            foreach (array_slice($hf, 0, 20, true) as $a => $n) {
                $x = $d['items'][$a] ?? null; $im = isset($namen[$a]);
                $sc = $x ? SAB::score($x)[0] : null;
                $t = ($namen[$a] ?? '') ?: SAB::kurzname_aus_titel((string) ($x['titel'] ?? ''));
                $h .= '<tr><td><code>' . esc_html($a) . '</code> ' . esc_html($t) . ($n >= 3 && !$im ? ' <strong style="color:#b36b00">Häufung</strong>' : '') . '</td><td>' . (int) $n . '×</td><td>' . ($sc === null ? '–' : (int) $sc) . '</td><td>' . ($im ? 'im Portfolio' : '<label><input type="checkbox" name="sab_auch_neu[]" value="' . esc_attr($a) . '"> aufnehmen</label>') . '</td></tr>';
            }
            $h .= '</tbody></table><p><button class="button">Angekreuzte in die Produktliste aufnehmen</button></p></form>';
        }
        $h .= '<!--/SAB_H-->';
        // Automatik
        $auto = get_option('sab_auto_tausch') === '1'; $log = (array) get_option('sab_auto_log', []);
        $h .= '<h3 style="margin-top:2em">Automatik</h3><form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="austausch"><input type="hidden" name="sab_form" value="austausch_auto">'
            . '<p><label><input type="checkbox" name="sab_auto_tausch" value="1"' . ($auto ? ' checked' : '') . '> Produkte, die Amazon nicht mehr kennt, im täglichen Lauf selbst ersetzen</label></p>'
            . '<p>Nur wenn der beste passende Kandidat lieferbar ist und mindestens Score <input type="number" name="sab_auto_schwelle" min="0" max="100" value="' . $schwelle . '" style="width:70px"> hat. Das Plugin legt dann eine <strong>Austausch-Regel</strong> an (Reiter „Produkte und Ersatzlisten“): Sie wirkt sofort auf alle Platzhalter, schreibt aber nichts in die Artikel. Rückgängig: Regel löschen. Du bekommst eine Mail.</p>'
            . '<p><button class="button">Speichern</button></p></form>';
        if ($log) {
            $nf = SAB::tausch_regeln();
            $h .= '<h4 id="sab-auto-log">Automatisch getauscht (zur Kontrolle)</h4><p class="description">Links das alte, rechts das neue Produkt. „Rückgängig“ löscht die Austausch-Regel, das alte Produkt erscheint dann wieder. Ist alles geprüft, kannst du die Liste leeren (die Tausche bleiben).</p>';
            $h .= '<form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="austausch"><input type="hidden" name="sab_form" value="auto_log">';
            $h .= '<table class="widefat striped" style="max-width:1000px"><thead><tr><th>Wann</th><th>Vorher</th><th>Nachher</th><th>Score</th><th></th></tr></thead><tbody>';
            $fa = SAB::fundstellen(array_values(array_unique(array_column($log, 'alt'))) ?: ['XXXXXXXXXX']);
            foreach (array_slice(array_reverse($log), 0, 30) as $e) {
                $xa = $d['items'][$e['alt']] ?? []; $xn = $d['items'][$e['neu']] ?? [];
                $na = ($namen[$e['alt']] ?? '') ?: SAB::kurzname_aus_titel((string) ($xa['titel'] ?? '')); $nn = ($namen[$e['neu']] ?? '') ?: SAB::kurzname_aus_titel((string) ($xn['titel'] ?? ''));
                $aktiv = ($nf[$e['alt']] ?? '') === $e['neu'];
                $h .= '<tr><td>' . esc_html(wp_date('d.m. H:i', (int) $e['ts'])) . '</td>'
                    . '<td><div style="display:flex;gap:8px;align-items:center">' . SAB::mini_bild($e['alt'], $xa) . '<span><strong>' . esc_html($na ?: $e['alt']) . '</strong><br><code>' . esc_html($e['alt']) . '</code><br><small>auf ' . count($fa[$e['alt']] ?? []) . ' Seiten</small></span></div></td>'
                    . '<td><div style="display:flex;gap:8px;align-items:center">' . SAB::mini_bild($e['neu'], $xn) . '<span><strong>' . esc_html($nn ?: $e['neu']) . '</strong><br><code>' . esc_html($e['neu']) . '</code></span></div></td>'
                    . '<td>' . (int) $e['score'] . '</td><td>' . ($aktiv ? '<button class="button" name="auto_zurueck" value="' . esc_attr($e['alt']) . '">Rückgängig</button>' : '<small>zurückgenommen</small>') . '</td></tr>';
            }
            $h .= '</tbody></table><p><button class="button" name="auto_leeren" value="1" onclick="return confirm(\'Liste leeren? Die Tausche bleiben bestehen.\')">Liste leeren (geprüft)</button></p></form>';
        }
        preg_match_all('/<!--SAB_H-->(.*?)<!--\/SAB_H-->/s', $h, $mm);
        if ($helfer) { return '<h2>Helferaufgaben</h2><p class="description">Was die Helfer-Sitzungen (Mac/PC) erledigen: Suchtreffer, Alternativen und Kurznamen eintragen. Hier gebündelt, damit die anderen Reiter frei bleiben.</p>' . str_replace('name="sab_tab" value="austausch"', 'name="sab_tab" value="helfer"', implode('', $mm[1])); }
        $h = preg_replace('/<!--SAB_H-->.*?<!--\/SAB_H-->/s', '', $h);
        return $h;
    }

    /** Zu Produkten, die Amazon nicht mehr kennt: Ersatz-ASIN eingeben oder den Vorschlag (Favorit mit hohem Score, passende Art) übernehmen; tauscht in allen Artikeln, danach öffnet sich die Vorschau neu. */
    public static function umbau_ersatz_html(array $weg, int $id, string $c, int $limit = 0, string $kontext = ''): string {
        $land = SAB::land(''); $d = SAB::uebersicht_daten($land, false); $trotz = (array) get_option('sab_trotz', []); $namen = SAB::produkte();
        $fund = SAB::fundstellen(array_values(array_unique($weg)) ?: ['XXXXXXXXXX']);
        $kontext = $kontext !== '' ? $kontext : ($id > 0 ? 'einzel' : 'gesamt');
        $karten = []; $uebrig = 0; $lq = self::lernen_quote(); $ohneVorschlag = [];
        foreach ($weg as $alt) {
            $f = $fund[$alt] ?? []; if (!$f && $kontext === 'lauf') { continue; }   // steht in keinem Artikel mehr (schon getauscht): nichts zu tun
            if ($limit > 0 && count($karten) >= $limit) { $uebrig++; continue; }
            $name = ($namen[$alt] ?? '') ?: ($c !== '' ? SAB::kontext_titel($c, $alt) : '');
            if ($name === '') { $name = SAB::anzeige_name((string) $alt, (array) $d, $fund); }
            $xalt = (array) ($d['items'][$alt] ?? []);
            $bl = !isset($d['items'][$alt]) || (empty($xalt['bilder']) && !is_file(SAB::bild_pfad($land, (string) $alt, 0)));
            $z = ['alt' => (string) $alt, 'grund' => 'Amazon kennt dieses Produkt nicht (mehr). Es kann nicht umgebaut werden und hat bei Besuchern kein Bild.', 'seiten' => count($f), 'n' => (int) array_sum(array_column($f, 'n')), 'name' => (string) $name, 'dr' => 100, 'prio' => 100 * max(1, count($f)), 'f' => $f, 'bl' => $bl];
            $karten[] = SAB::austausch_karte_html($z, (array) $d, $trotz, $namen, $land, $fund, $lq, $ohneVorschlag);
        }
        if (!$karten) { return ''; }
        $h = '<div class="notice notice-warning inline"><p><strong>Produkte, die Amazon nicht mehr kennt: Ersatz wählen</strong> (dieselben Karten wie im Reiter „Austausch“, mit Vorschlägen, eigener ASIN und Suche bei Amazon). Getauscht wird in allen Artikeln, danach läuft die Prüfung neu.</p></div>'
            . self::austausch_skript((array) $d, $trotz, $namen, $land)
            . '<form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="austausch_viele">'
            . ($kontext === 'einzel' ? '<input type="hidden" name="sab_vorschau" value="' . (int) $id . '">' : ($kontext === 'gesamt' ? '<input type="hidden" name="sab_alle_vorschau" value="1"><input type="hidden" name="sab_ab" value="' . (int) SAB::$vorschau_ab . '">' : ''))
            . implode('', $karten)
            . ($uebrig ? '<p class="description">… und ' . $uebrig . ' weitere Produkte (erst diese erledigen, dann „Alle problemlosen umbauen“ erneut starten).</p>' : '')
            . '<p><button class="button button-primary button-hero">Auswahl tauschen (jeweils mit Sicherung)</button> <span class="description">Bis zu 10 pro Klick. Oder an einer Karte „Jetzt tauschen“.</span></p></form>';
        return $h;
    }

    public static function theme_kopf(): array {
        $url = SAB::$vorschau_url !== '' ? SAB::$vorschau_url : home_url('/'); $ck = 'sab_theme_kopf' . (SAB::$vorschau_url !== '' ? '_' . md5($url) : '');
        $c = get_transient($ck);
        if (is_array($c)) { return $c; }
        $kopf = ''; $klasse = '';
        $r = wp_remote_get($url, ['timeout' => 8]);
        if (!is_wp_error($r) && wp_remote_retrieve_response_code($r) === 200) {
            $html = (string) wp_remote_retrieve_body($r);
            $head = preg_match('#<head\b.*?</head>#is', $html, $m) ? $m[0] : '';
            if (preg_match_all('#<link\b[^>]*rel=["\']stylesheet["\'][^>]*>#i', $head, $m)) { $kopf .= implode("\n", $m[0]); }
            if (preg_match_all('#<style\b[^>]*>.*?</style>#is', $head, $m)) { $kopf .= implode("\n", $m[0]); }
            if (preg_match('#<body\b[^>]*class=["\']([^"\']*)#i', $html, $m)) { $klasse = SAB::$vorschau_url !== '' ? trim($m[1]) : trim(str_replace(['home', 'blog'], '', $m[1])) . ' single single-post'; }
        }
        $out = ['kopf' => $kopf, 'klasse' => $klasse];
        set_transient($ck, $out, $kopf === '' ? MINUTE_IN_SECONDS : 6 * HOUR_IN_SECONDS);
        return $out;
    }

    /** Dieselben Stile wie auf der Webseite (Bausteine, Karten, Kartendesign, Bildgröße), damit die Vorschau genau so aussieht wie das Ergebnis im Frontend. */
    public static function vorschau_css(): string {
        if (get_option('sab_karten_css') === '0') { return ''; }
        $bm = max(120, min(800, (int) (get_option('sab_bild_max') ?: 240))); $kd = SAB::kd_opt();
        return '<style>' . SAB::KARTEN_CSS . 'a.sab-bild img{max-width:' . $bm . 'px;max-height:' . $bm . 'px;object-fit:contain}</style><style>' . SAB::KARTE_CSS . ($kd ? SAB::KD_CSS . '.sab-karte{' . SAB::kd_vars($kd) . '}' : '') . '</style>';
    }

    /** Artikeltext so aufbereiten wie WordPress beim Ausliefern (Blöcke, Absätze, Shortcodes in derselben Reihenfolge wie the_content). */
    public static function wie_seite(string $t): string {
        if (function_exists('do_blocks')) { $t = do_blocks($t); }
        $t = wpautop($t);
        if (function_exists('shortcode_unautop')) { $t = shortcode_unautop($t); }
        return do_shortcode($t);
    }

    /** Drehender Kreis mit Erklärung: erscheint sofort (Ausgabe wird vorab gesendet), solange der Reiter noch rechnet. */
    public static function lade_hinweis(string $text): string {
        $h = '<div id="sab-lade" style="max-width:640px;margin:24px 0;padding:16px 20px;background:#fff;border:1px solid #c3c4c7;border-left:4px solid #2271b1;border-radius:4px;display:flex;gap:16px;align-items:center"><style>@keyframes sabdreh{to{transform:rotate(360deg)}}</style><span style="flex:none;width:34px;height:34px;border:4px solid #dcdcde;border-top-color:#2271b1;border-radius:50%;animation:sabdreh .9s linear infinite" aria-hidden="true"></span><div><strong>Einen Moment bitte …</strong><br><span style="color:#50575e">' . esc_html($text) . '</span></div></div>';
        echo $h; $h = '';
        if (!defined('SAB_SYNC')) { while (@ob_get_level() > 0) { @ob_end_flush(); } @flush(); }   // nur im echten Betrieb vorab senden (im Test würde das den Zwischenspeicher leeren)
        return '';
    }

    public static function zeit(string $n, callable $f) { $t = microtime(true); $r = $f(); SAB::$zeiten[$n] = round((microtime(true) - $t) * 1000); return $r; }

    public static function lade_hinweis_ende(): string {
        return '<script>(function(){var l=document.getElementById("sab-lade");if(l){l.parentNode.removeChild(l)}})()</script>';
    }

    /** Zeigt HTML in einem eigenen Rahmen mit dem Aussehen der Webseite; das Admin-Aussehen kann so nichts verzerren (z. B. riesige Symbole). */
    public static function vorschau_rahmen(string $inhalt): string {
        $t = self::theme_kopf();
        $warn = $t['kopf'] === '' ? '<p style="margin:0 0 4px;color:#a00;font-size:12px"><strong>Achtung:</strong> Das Aussehen der Webseite konnte nicht geladen werden (Startseite nicht abrufbar). Größen und Layout in dieser Vorschau sind deshalb nicht verlässlich.</p>' : '';
        $css = self::vorschau_css();
        $doc = '<!doctype html><html><head><meta charset="utf-8"><base href="' . esc_url(home_url('/')) . '" target="_blank">' . $t['kopf'] . $css . '<style>body{margin:0;padding:12px;background:#fff}.sab-chg{outline:2px solid #d63638;outline-offset:2px;background:rgba(214,54,56,.08);cursor:help}.sab-chg-b{display:inline-block;max-width:100%}.sab-chg-i{display:inline}</style></head><body class="' . esc_attr($t['klasse']) . '"><div class="site-content"><div class="inside-article"><div class="entry-content">' . preg_replace('#<script\b.*?</script>#is', '', $inhalt) . '</div></div></div></body></html>';
        return $warn . '<iframe class="sab-umb-rahmen" sandbox="allow-same-origin" loading="lazy" style="width:100%;height:320px;border:1px solid #dcdcde;background:#fff" srcdoc="' . esc_attr($doc) . '" onload="try{this.style.height=Math.min(900,this.contentDocument.documentElement.scrollHeight+10)+\'px\'}catch(e){}"></iframe>';
    }

    /** Rot markiert, was der Umbau ändert: im Vorher die alten Boxen und Links, im Nachher die neuen Plugin-Karten (nur Vorschau, mit Erklärung beim Darüberfahren). */
    public static function aenderungen_markieren(string $vorher, string $nachher): array {
        $mark = function (string $t, string $re, string $titel, string $art, string $gegen): string {
            return preg_replace_callback($re, function ($m) use ($titel, $art, $gegen) {
                if (strpos($gegen, $m[0]) !== false) { return $m[0]; }   // kommt auch auf der anderen Seite unverändert vor: keine Änderung
                $t = $titel;
                if (preg_match('/asin="([A-Za-z0-9]{10})"/', $m[0], $a) || preg_match('/\b(?:box|link|fields)=["\']?([A-Za-z0-9]{10})/', $m[0], $a) || preg_match('#/(?:dp|gp/product)/([A-Za-z0-9]{10})#', $m[0], $a)) { $t .= ' (Produkt ' . strtoupper($a[1]) . ')'; }
                return '<span class="sab-chg sab-chg-' . $art . '" title="' . esc_attr($t) . '">' . $m[0] . '</span>';
            }, $t);
        };
        $v = $mark($vorher, '#\[(aawp|amazon)\b[^\]]*\](?:(?:(?!\[(?:aawp|amazon)\b).)*?\[/\1\])?#is', 'Wird ersetzt: alte AAWP-/Amazon-Box, danach Plugin-Karte', 'b', $nachher);
        $v = $mark($v, '#<a\b[^>]*href=["\'][^"\']*(?:amazon\.|amzn\.)[^"\']*["\'][^>]*>.*?</a>#is', 'Wird ersetzt: fester Amazon-Link, danach Plugin-Link mit Partner-ID', 'i', $nachher);
        $n = $mark($nachher, '#\[amz_(produkt|bild|link|ebay)\b[^\]]*\](?:(?:(?!\[amz_).)*?\[/amz_\1\])?#is', 'Neu: Plugin-Karte oder -Link (Daten, Bild und Partner-ID kommen aus dem Plugin)', 'b', $vorher);
        return [$v, $n];
    }

    /** Einzelvorschau; ein Fehler im Artikel erscheint als Hinweis statt als kritischer Fehler der ganzen Seite. */
    public static function umbau_vorschau(int $id): string {
        try { return self::umbau_vorschau_roh($id); }
        catch (\Throwable $e) { return '<div class="notice notice-error inline"><p><strong>Die Vorschau dieses Artikels ist abgebrochen:</strong> ' . esc_html($e->getMessage()) . ' (' . esc_html(basename($e->getFile())) . ':' . (int) $e->getLine() . '). Der Artikel wurde nicht verändert.</p></div>'; }
        finally { SAB::$vorschau_url = ''; }
    }

    public static function umbau_vorschau_roh(int $id): string {
        $post = get_post($id);
        if (!$post) { return '<p>Artikel nicht gefunden.</p>'; }
        $c = (string) $post->post_content;
        SAB::$vorschau_url = (string) get_permalink($id);
        SAB::$umbau_abw = []; SAB::$umbau_info = []; SAB::$umbau_weg = []; SAB::$umbau_keys = []; SAB::$kurz_offen = 0; SAB::$neue_namen = [];
        SAB::$skip_laender = []; SAB::$paare_log = [];
        [$neu, $n, $sk] = self::umbau_text($c);   // der ganze Artikel auf einmal, wie beim echten Umbau (Tabellenspalten und Nachbarn sind sichtbar)
        $zu = '<a class="button" style="float:right" href="' . esc_url(admin_url('admin.php?page=sab-umbau')) . '">✕ Vorschau schließen</a>';
        $h = $zu . '<h3 style="margin-top:6px">Vorschau für „' . esc_html($post->post_title) . '“</h3><p class="description">Es wird nichts gespeichert. Gezeigt wird das Ergebnis für den ganzen Artikel, so wie der Umbau ihn schreiben würde.</p>';
        if (get_post_meta($id, '_sab_umbau_backup', true) !== '') { $h .= '<form method="post" style="margin:6px 0 10px;padding:8px 12px;background:#fff8e5;border-left:4px solid #dba617">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="umbau_zurueck_einzeln"><input type="hidden" name="sab_id" value="' . (int) $id . '"><strong>Dieser Artikel wurde schon umgebaut.</strong> <button class="button" onclick="return confirm(\'Auf den Zustand vor dem ersten Umbau zurücksetzen? Spätere Handänderungen gehen dabei verloren (in den WordPress-Versionen bleiben sie).\')">↩ Rückgängig (Zustand vor dem Umbau)</button></form>'; }
        if (SAB::$skip_laender) { $h .= '<div class="notice notice-error inline"><p><strong>Keine Partner-ID für: ' . esc_html(implode(', ', array_keys(SAB::$skip_laender))) . '.</strong> Links zu diesen Amazon-Ländern werden deshalb nicht umgebaut. Bitte unter Einstellungen die Partner-ID dieses Shops eintragen.</p></div>'; }
        $knopf = '<form method="post" style="margin:10px 0">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="umbau_einzeln"><input type="hidden" name="sab_id" value="' . (int) $id . '"><button class="button button-primary button-hero">Jetzt so umbauen</button> <span class="description">Der Artikel wird vorher gesichert, Rückgängig geht in der Liste.</span></form>';
        $h .= $knopf;
        if (SAB::$umbau_info) { $h .= '<div class="notice notice-info inline"><p><strong>Das Bild bestimmt das Produkt, daher angepasst:</strong></p><ul>' . implode('', array_map(fn($x) => '<li>' . esc_html($x) . self::ort_links($x, $id) . self::ok_knopf($x, $id) . '</li>', array_unique(SAB::$umbau_info))) . '</ul></div>'; }
        if (SAB::$umbau_abw) { $h .= '<div class="notice notice-warning inline"><p><strong>Wird bewusst nicht umgebaut (bitte von Hand klären):</strong></p><ul>' . implode('', array_map(fn($x) => '<li>' . esc_html($x) . self::ort_links($x, $id) . self::ok_knopf($x, $id) . '</li>', array_unique(SAB::$umbau_abw))) . '</ul></div>'; }
        $h .= self::paare_panel_html($id, $neu);
        $h .= self::kurzlink_liste_html($id, '<input type="hidden" name="sab_vorschau" value="' . $id . '">');
        if (SAB::$umbau_weg) { $h .= self::umbau_ersatz_html(array_keys(SAB::$umbau_weg), $id, $c, 0, 'einzel'); }
        if (SAB::$kurz_offen) { $h .= '<p><strong>' . (int) SAB::$kurz_offen . ' Kurzlinks wurden noch nicht aufgelöst</strong> (Abrufgrenze), bitte die Vorschau noch einmal öffnen.</p>'; }
        // Vorher / Nachher nebeneinander: der Artikel wird an den Trennlinien in Abschnitte geteilt, jeder Abschnitt einzeln umgebaut und gezeigt, wenn er sich ändert
        // Karten brauchen Produktdaten: fehlen sie im Zwischenspeicher, würde die Karte leer bleiben. Daher jetzt (höchstens 20 Abrufe) holen.
        $vl = SAB::land(''); $geholt = 0; $unbrauchbar = [];
        if (preg_match_all('/\[amz_(?:produkt|bild|link)\b[^\]]*\basin="([A-Za-z0-9]{10})"/', $neu, $mm)) {
            foreach (array_unique(array_map([__CLASS__, 'asin'], $mm[1])) as $pa) {
                if (!get_transient("sab_{$vl}_{$pa}")) { if ($geholt >= 20) { continue; } $geholt++; }
                if (get_option('sab_weg_umbauen', '1') === '1' && SAB::asin_weg($pa, $vl)) { continue; }
                if (!SAB::hat_bild(SAB::produkt($pa, $vl, false, true))) { $unbrauchbar[] = $pa; }
            }
        }
        if (($pt = self::platzhalter_im_tag($neu)) !== '' && self::platzhalter_im_tag($c) === '') { $h .= '<div class="notice notice-error inline"><p><strong>ACHTUNG: Platzhalter in einem HTML-Attribut, so würde kein Bild erscheinen. Der Umbau wird für diesen Artikel verweigert:</strong> <code>' . esc_html($pt) . '</code></p></div>'; }
        if ($unbrauchbar) { $h .= '<div class="notice notice-error inline"><p><strong>ACHTUNG, kein Bild bei Amazon: Dieser Artikel wird NICHT umgebaut, solange diese Produkte darin neu entstehen würden:</strong> ' . esc_html(implode(', ', $unbrauchbar)) . '</p></div>'; }
        $abschnitte = preg_split('#(?=<hr\b)#i', $c); $zeilen = []; $i = 0;
        foreach ($abschnitte as $ab) {
            [$nab] = self::umbau_text($ab);
            if ($nab === $ab) { continue; }
            $i++;
            // nur der geänderte Bereich (gemeinsamer Anfang und gemeinsames Ende werden weggelassen), sonst sieht man bei langen Abschnitten nichts
            $la = strlen($ab); $lb = strlen($nab); $pre = 0; $maxp = min($la, $lb);
            while ($pre < $maxp && $ab[$pre] === $nab[$pre]) { $pre++; }
            $suf = 0; $maxs = min($la, $lb) - $pre;
            while ($suf < $maxs && $ab[$la - 1 - $suf] === $nab[$lb - 1 - $suf]) { $suf++; }
            $von = max(0, $pre - 80);
            $zeig = function (string $t, int $len) use ($von, $suf): string { $ende = $len - $suf + 80; return ($von > 0 ? '… ' : '') . substr($t, $von, min(8000, max(0, $ende - $von))) . ($len - $suf + 80 < $len ? ' …' : ''); };
            $kurz = fn(string $t, int $len) => '<code style="word-break:break-all;white-space:pre-wrap;font-size:11px;display:block;max-height:420px;overflow:auto">' . esc_html($zeig($t, $len)) . '</code>';
            $titelz = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($ab))), 0, 60) ?: 'Abschnitt ' . $i;
            // grafische Ansicht: beide Fassungen so gezeigt, wie Besucher sie sehen würden (höchstens 12 Abschnitte, wegen der Ladezeit)
            [$abm, $nabm] = self::aenderungen_markieren($ab, $nab);
            $bild = fn(string $t) => self::vorschau_rahmen(self::wie_seite($t));
            $grafisch = $i <= 12;
            $code = '<details style="margin-top:6px"><summary style="cursor:pointer;color:#2271b1">HTML-Code zeigen</summary>';
            $zeilen[] = '<tr><td style="background:#f6f7f7"><strong>' . esc_html($titelz) . '</strong></td></tr>'
                . '<tr><td style="vertical-align:top"><div style="font-weight:700;color:#1a7f37;margin-bottom:4px">NACHHER (so würde es aussehen)</div>' . ($grafisch ? $bild($nabm) . $code . $kurz($nab, $lb) . '</details>' : $kurz($nab, $lb)) . '</td></tr>'
                . '<tr><td style="vertical-align:top"><div style="font-weight:700;color:#8a2424;margin-bottom:4px">VORHER (so steht es jetzt im Artikel)</div>' . ($grafisch ? $bild($abm) . $code . $kurz($ab, $la) . '</details>' : $kurz($ab, $la)) . '</td></tr>';
        }
        $h .= '' . self::vorschau_css() . '<style>.sab-umb-bild img{max-width:100%;height:auto}</style><p><strong>Abschnitte, die sich ändern (' . count($zeilen) . '):</strong> zuerst nachher, darunter vorher, so wie Besucher es sehen (bei den ersten 12 Abschnitten als Bild im Aussehen der Webseite, den HTML-Code gibt es per Klick). Die Vorher-Seite zeigt, was jetzt im Artikel steht.</p><table class="widefat striped"><tbody>' . ($zeilen ? implode('', $zeilen) : '<tr><td>Nichts.</td></tr>') . '</tbody></table>';
        $rest = [];
        if (preg_match_all('#<a\b[^>]*>.*?</a>#is', preg_replace('#\[amz_(bild|produkt|link)\b[^\]]*\].*?\[/amz_\1\]#is', '', $neu), $m)) {
            foreach ($m[0] as $a) { if (preg_match('#href=(["\'])(.*?)\1#is', $a, $hh) && preg_match('#amazon\.|amzn\.|a\.co/|link\.amazon#i', $hh[2])) { $rest[] = '<li><code style="word-break:break-all">' . esc_html(mb_substr($a, 0, 300)) . '</code></li>'; } }
        }
        $okl = (array) get_option('sab_umbau_ok', []);
        if ($okl) {
            $h .= '<details style="margin:8px 0"><summary>Als gewollt bestätigte Abweichungen (' . count($okl) . ')</summary><ul>';
            foreach (array_slice($okl, -30, null, true) as $ix => $k) {
                $h .= '<li><code>' . esc_html($k) . '</code> <form method="post" style="display:inline">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="umbau_ok_weg"><input type="hidden" name="sab_key" value="' . esc_attr($k) . '"><input type="hidden" name="sab_vorschau" value="' . $id . '"><button class="button button-small">Wieder prüfen</button></form></li>';
            }
            $h .= '</ul></details>';
        }
        return $h . $knopf . '<p><strong>Amazon-Links, die unverändert bleiben (' . count($rest) . '):</strong></p>' . ($rest ? '<ul>' . implode('', $rest) . '</ul><p class="description">Das sind Links ohne erkennbares Produkt oder ohne Partner-ID für das Land, Kurzlinks, die sich nicht eindeutig zuordnen lassen, oder Produkte, die Amazon nicht mehr kennt.</p>' : '<p>Keine.</p>');
    }

    /** Liste aller Artikel mit Bild und Textlink zum selben Produkt (Karte möglich / Titel fehlt / Textlink mitten im Satz). Nur Lesen. */
    public static function paare_liste_html(): string {
        global $wpdb;
        if (!isset($wpdb)) { return ''; }
        $stand = (string) $wpdb->get_var("SELECT CONCAT(MAX(post_modified_gmt), '|', COUNT(*)) FROM {$wpdb->posts} WHERE post_status IN ('publish','future') AND post_type IN ('post','page')");
        $ck = 'sab_paare_liste_' . md5(SAB::VERSION . $stand . serialize([get_option('sab_umbau_ok'), get_option('sab_paar_wahl'), get_option('sab_paar_titel'), get_option('sab_tags'), get_option('sab_karten_lauf')]) . (SAB::$wie_cache_aus ? microtime() : ''));
        $zw = get_transient($ck);
        if (is_string($zw) && $zw !== '') { return $zw; }
        $erg = self::paare_liste_roh();
        set_transient($ck, $erg, 20 * MINUTE_IN_SECONDS);
        return $erg;
    }

    public static function paare_liste_roh(): string {
        global $wpdb;
        $rows = (array) $wpdb->get_results("SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','future') AND post_type IN ('post','page') AND post_content LIKE '%[amz\\_bild%' AND post_content LIKE '%[amz\\_link%' ORDER BY ID LIMIT 400", ARRAY_A);
        $z = []; $sum = [0, 0, 0];
        foreach ($rows as $r) {
            SAB::$paare_log = []; SAB::$umbau_abw = []; SAB::$umbau_info = []; SAB::$umbau_keys = [];
            try { [$cc0, $ne0] = self::endblock_zu_karten((string) $r['post_content']); [, $n] = self::paare_zu_einzelkarten($cc0); $n += $ne0; } catch (\Throwable $e) { continue; }
            $fehlt = 0; $schw = 0; foreach (SAB::$paare_log as $l) { if ($l[0] === 'titel_fehlt') { $fehlt++; } elseif ($l[0] === 'schwierig') { $schw++; } }
            if (!$n && !$fehlt && !$schw) { continue; }
            $sum[0] += $n; $sum[1] += $fehlt; $sum[2] += $schw;
            $ampel = $schw ? '#d63638' : ($fehlt ? '#dba617' : '#1a7f37');
            $z[] = '<tr><td><span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:' . $ampel . '"></span></td><td><a href="' . esc_url((string) get_permalink((int) $r['ID'])) . '" target="_blank" rel="noopener">' . esc_html((string) ($r['post_title'] ?: 'Beitrag ' . $r['ID'])) . '</a></td><td>' . $n . '</td><td>' . $fehlt . '</td><td>' . $schw . '</td><td><a class="button button-small" href="' . esc_url(add_query_arg(['page' => 'sab-umbau', 'vorschau' => (int) $r['ID']], admin_url('admin.php')) . '#sab-vorschau') . '">Vorschau</a></td></tr>';
        }
        SAB::$paare_log = []; SAB::$umbau_abw = []; SAB::$umbau_info = []; SAB::$umbau_keys = [];
        if (!$z) { return '<p>Keine Artikel mit Bild und Textlink zum selben Produkt gefunden (nur Artikel, in denen der Umbau schon <code>[amz_bild]</code> und <code>[amz_link]</code> gesetzt hat; neue Artikel zuerst über die Vorschau umbauen).</p>'; }
        $stufe2 = '';
        if ($sum[0] > 0) {
            $stufe2 = '<form method="post" style="margin:10px 0;padding:8px 12px;background:#fff;border:1px solid #c3c4c7;max-width:900px">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="karten_lauf_start"><p style="margin:0 0 6px"><strong>Stufe 2: alle grünen Karten auf einmal umbauen.</strong> Das Plugin baut nur Artikel um, in denen jedes Bild-und-Textlink-Paar mit erkanntem Titel zur Karte wird und nichts beanstandet wird (jeweils mit Sicherung, Rückgängig pro Artikel). Gelbe und rote bleiben unberührt und stehen danach getrennt zur Einzelkontrolle.</p><p style="margin:0 0 8px"><label><input type="checkbox" name="sab_bestaetigt" value="1" required> Ja, alle grünen Karten jetzt umbauen</label></p><button class="button button-primary">Alle grünen Karten umbauen</button></form>';
        }
        return $stufe2 . self::karten_lauf_html() . '<p><strong>' . count($z) . ' Artikel</strong>: ' . $sum[0] . ' Paare werden zur Karte, bei ' . $sum[1] . ' fehlt der Titel (gelb), ' . $sum[2] . ' lassen sich nicht sauber umbauen (rot; Grund in der Vorschau). Nur zum Ansehen, es wird nichts geändert. Reine Textlinks ohne Bild bleiben, wie sie sind.</p><table class="widefat striped" style="max-width:900px"><thead><tr><th></th><th>Artikel</th><th>Wird Karte</th><th>Titel fehlt</th><th>Nicht umgebaut</th><th></th></tr></thead><tbody>' . implode('', $z) . '</tbody></table>';
    }

    /** Farbige Übersicht der Bild+Textlink-Paare (grün = Titel erkannt, rot = kein Titel, Redakteur entscheidet) und der doppelten Elemente nach dem Umbau. */
    public static function paare_panel_html(int $id, string $neu): string {
        $h = '';
        if (SAB::$paare_log) {
            $chip = static function (string $t, string $f): string { return '<span style="display:inline-block;padding:2px 8px;border-radius:10px;margin:0 4px 0 0;font-size:12px;background:' . $f . ';color:#fff">' . esc_html($t) . '</span>'; };
            $h .= '<div class="notice notice-info inline" style="padding:8px 12px"><p><strong>Bild und Textlink zu einer Karte (' . count(SAB::$paare_log) . '):</strong> <span class="description">grün = alles erkannt, rot = Titel über dem Bild fehlt, dort entscheidest du.</span></p>';
            foreach (SAB::$paare_log as $asin => $l) {
                $ok = $l[0] === 'karte'; $schw = $l[0] === 'schwierig';
                $h .= '<div style="border-left:4px solid ' . ($ok ? '#1a7f37' : '#d63638') . ';padding:4px 10px;margin:6px 0;background:#fff">'
                    . $chip($ok ? 'Titel: ' . mb_substr((string) $l[1], 0, 50) : ($schw ? self::paar_kurz((string) ($l[4] ?? '')) : 'Titel fehlt'), $ok ? '#1a7f37' : '#d63638') . $chip('Bild', '#1a7f37') . $chip('Textlink „' . mb_substr((string) $l[2], 0, 30) . '“', '#2271b1') . ' <code>' . esc_html($asin) . '</code>';
                if ($schw) {
                    $h .= '<div style="margin:6px 0;color:#a00;font-size:13px"><strong>Grund:</strong> ' . esc_html((string) ($l[4] ?? '')) . '</div><div style="margin:6px 0;padding:6px 8px;background:#f6f7f7;font-size:13px">…' . esc_html((string) ($l[3] ?? '')) . '…</div>'
                        . '<form method="post" style="display:inline">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="umbau_paar_wahl"><input type="hidden" name="sab_asin" value="' . esc_attr($asin) . '"><input type="hidden" name="sab_vorschau" value="' . $id . '"><button class="button button-small button-primary" title="Das Bild wird zur Karte (mit dem einen Link). Der Textlink im Satz bleibt als normaler Text ohne Link stehen.">Karte setzen, Satz ohne Link lassen</button></form>'
                        . self::ok_knopf((string) ($l[5] ?? ''), $id);
                } elseif (!$ok) {
                    $h .= '<form method="post" style="margin-top:6px">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="umbau_paar_titel"><input type="hidden" name="sab_asin" value="' . esc_attr($asin) . '"><input type="hidden" name="sab_vorschau" value="' . $id . '">'
                        . '<input type="text" name="sab_titel" class="regular-text" placeholder="Titel der Karte, z. B. Kurzname des Produkts" value="' . esc_attr(mb_substr(SAB::kurztitel((string) (SAB::produkte()[$asin] ?? '')), 0, 70)) . '"> <button class="button button-small button-primary">Diesen Titel nehmen und umwandeln</button></form>'
                        . self::ok_knopf('Bild und Textlink („' . $l[2] . '“) zu ' . $asin . ': über dem Bild wurde kein Titel erkannt, nicht umgewandelt. Unten den Titel eintragen oder bestätigen.', $id);
                }
                $h .= '</div>';
            }
            $h .= '</div>';
        }
        $dop = self::karten_doppelt_in($neu, $id);
        if ($dop) {
            $h .= '<div class="notice notice-warning inline"><p><strong>Nach dem Umbau würden doppelte Elemente stehen:</strong></p><ul>';
            foreach ($dop as $d) { $h .= '<li><code>' . esc_html($d['asin']) . '</code>: ' . esc_html($d['grund']) . '</li>'; }
            $h .= '</ul></div>';
        }
        return $h;
    }

    /** Alles zurück: Originaltext aus der Sicherung wiederherstellen. */
    public static function umbau_zurueck(): string {
        global $wpdb;
        if (!isset($wpdb)) { return 'Keine Datenbank.'; }
        $ids = $wpdb->get_col("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_sab_umbau_backup'");
        foreach ((array) $ids as $id) {
            $alt = get_post_meta($id, '_sab_umbau_backup', true);
            if ($alt !== '') { wp_update_post(['ID' => (int) $id, 'post_content' => wp_slash($alt)]); }
            delete_post_meta($id, '_sab_umbau_backup');
        }
        $wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE meta_key='_sab_umbau_geprueft'");
        delete_transient('sab_alle_asins');
        return count((array) $ids) . ' Artikel auf den Zustand vor dem Umbau zurückgesetzt.';
    }

    /** Art einer Amazon-Adresse in einem Widget: startseite, rezension, suche, liste, andere (Amazon-Seite ganz ohne Produkt) oder '' (Produktlink, kein Amazon). Kurzlinks werden aufgelöst. @return array{0:string,1:string} [Art, aufgelöste Adresse] */
    public static function widget_seitenart(string $u): array {
        $u = html_entity_decode(trim($u));
        if (preg_match('#^https?://(?:amzn\.to|amzn\.eu|a\.co|link\.amazon)/#i', $u)) {
            if (SAB::umbau_url($u)) { return ['', $u]; }   // ASIN in der Adresse: Produkt
            $z = SAB::kurzlink_aufloesen($u); if ($z === '') { return ['', $u]; }
            $u = $z;
        }
        $a = SAB::seite_art($u); if ($a !== '') { return [$a, $u]; }
        if (preg_match('#^https?://(?:[a-z0-9-]+\.)*amazon\.[a-z.]{2,6}(?:[/?\#]|$)#i', $u) && !SAB::umbau_url($u) && !preg_match('#(?:/dp/|/gp/product/|/gp/aw/d/|[?&]asin=)[A-Za-z0-9]{10}#i', $u)) { return ['andere', $u]; }
        return ['', $u];
    }

    public static function widgets_finden(): array {
        $out = []; $sb = (array) get_option('sidebars_widgets', []);
        foreach (SAB::WIDGET_OPT as $opt => [$typ, $feld]) {
            foreach ((array) get_option($opt, []) as $nr => $w) {
                if (!is_int($nr) || !is_array($w)) { continue; }
                $c = (string) ($w[$feld] ?? '');
                $id = $typ . '-' . $nr;
                // nur echte Amazon-Adressen oder AAWP zählen (ein eBay-Link mit „amazon“ im Suchwort oder [amz_ebay] ist kein Amazon-Link)
                $re_alt = '#https?://(?:[a-z0-9-]+\.)*(?:amazon\.[a-z.]{2,6}|amzn\.(?:to|eu)|a\.co)(?:[/?\#"\'\s]|$)|aawp|\[amazon\b#i';
                // Links auf die Amazon-Startseite (ohne Produkt) sind keine alten Produktlinks: eigene Liste, Umbau zu [amz_startseite]
                $start = [];
                $c_alt = preg_replace_callback('#<a\b[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)</a>#is', function ($m) use (&$start) {
                    $u = html_entity_decode($m[2]);
                    [$art_, $uz_] = self::widget_seitenart($u);
                    if ($art_ === '') { return $m[0]; }
                    $start[] = ['url' => $u, 'art' => $art_, 'text' => trim(html_entity_decode(strip_tags($m[3])))];
                    return ' ';
                }, $c);
                $hat_alt = preg_match($re_alt, preg_replace('#\[amz_widget\b[^\]]*\]#', '', (string) $c_alt), $tm) === 1;
                if (!$hat_alt && !$start && !preg_match('#\[amz_(?:widget|karten?|bild|link|produkt)\b#', $c)) { continue; }
                $leiste = '';
                foreach ($sb as $sn => $ids) { if (is_array($ids) && in_array($id, $ids, true)) { $leiste = (string) $sn; break; } }
                $asins = [];
                foreach (['#(?:dp|gp/product)/([A-Za-z0-9]{10})#', '#aawp-product-asin=["\']([A-Za-z0-9]{10})#', '#\[(?:aawp|amazon)\b[^\]]*\b(?:box|fields|link)=["\']([A-Za-z0-9]{10})#i', '#[?&]asin=([A-Za-z0-9]{10})#i', '#\[amz_[a-z]+\b[^\]]*\basin=["\']([A-Za-z0-9]{10})#'] as $re) { if (preg_match_all($re, $c, $m)) { foreach ($m[1] as $a_) { $asins[strtoupper($a_)] = 1; } } }
                $lk = [];
                if (preg_match_all('#<a\b[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)</a>#is', $c, $am_, PREG_SET_ORDER)) {
                    foreach ($am_ as $a_) {
                        $u_ = html_entity_decode($a_[2]);
                        if (!preg_match('#^https?://(?:[a-z0-9-]+\.)*(?:amazon\.[a-z.]{2,6}|amzn\.(?:to|eu)|a\.co|link\.amazon)(?:[/?\#]|$)#i', $u_) || self::widget_seitenart($u_)[0] !== '') { continue; }
                        $uu = SAB::umbau_url($a_[2]);
                        $lk[] = ['url' => $u_, 'text' => trim(html_entity_decode(strip_tags($a_[3]))), 'asin' => $uu ? (string) $uu[1] : '', 'kurz' => (bool) preg_match('#amzn\.|a\.co/|link\.amazon#i', $u_)];
                    }
                }
                $out[$id] = ['links' => $lk, 'start' => $start, 'ok' => ((array) get_option('sab_widget_ok', []))[$id] ?? '' , 'id' => $id, 'opt' => $opt, 'nr' => $nr, 'feld' => $feld, 'inhalt' => $c, 'leiste' => $leiste, 'asins' => array_map('strval', array_keys($asins)), 'fertig' => !$hat_alt, 'treffer' => $hat_alt ? trim((string) $tm[0], " \"'\t\r\n#") : '', 'block' => $typ === 'block'];
            }
        }
        return $out;
    }

    /** Eine Seite, auf der die Seitenleiste erscheint (neuester Beitrag; die Startseite hat oft keine). */
    public static function widget_testseite(): string {
        $p = function_exists('get_posts') ? get_posts(['numberposts' => 1, 'post_type' => 'post', 'post_status' => 'publish']) : [];
        return $p ? (string) get_permalink($p[0]) : home_url('/');
    }

    public static function widget_felder(array $w): array {
        $c = (string) $w['inhalt'];
        $titel = ''; $text = ''; $alt_u = ''; $alt_t = '';
        $roh = static fn(string $h): string => trim(preg_replace('/\s+/u', ' ', preg_replace('#\[/?[A-Za-z_][^\]]*\]#', ' ', html_entity_decode(strip_tags($h)))));   // Shortcode-Reste ([amazon …], [aawp …]) sind nie Text
        if (preg_match('#<(?:h[1-6]|strong|b)\b[^>]*>(.*?)</(?:h[1-6]|strong|b)>#is', $c, $m)) { $titel = $roh($m[1]); }
        if (preg_match_all('#<p\b[^>]*>(.*?)</p>#is', $c, $pm)) { foreach ($pm[1] as $p_) { $t = $roh($p_); if (mb_strlen($t) >= 25 && $t !== $titel) { $text = $t; break; } } }
        if (preg_match_all('#<a\b[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)</a>#is', $c, $am, PREG_SET_ORDER)) {
            foreach ($am as $a_) { if (!preg_match('#amazon\.|amzn\.|aawp|/dp/#i', $a_[2]) && ($t = trim(html_entity_decode(strip_tags($a_[3])))) !== '' && mb_strlen($t) <= 60) { $alt_u = html_entity_decode($a_[2]); $alt_t = $t; break; } }
        }
        return ['asin' => (string) ($w['asins'][0] ?? ''), 'marke' => 'Buchtipp', 'titel' => mb_substr(self::textrest_sauber($titel), 0, 90), 'text' => mb_substr(self::textrest_sauber($text), 0, 220), 'knopf' => '', 'alt_text' => $alt_t, 'alt_url' => $alt_u];
    }

    public static function widget_code(array $f): string {
        $q = fn(string $v): string => str_replace(['"', '[', ']'], ['″', '(', ')'], trim($v));
        $a = ['typ' => 'buch', 'asin' => SAB::asin($f['asin'] ?? '')];
        foreach (['marke', 'titel', 'text', 'knopf', 'alt_text'] as $k) { if (self::textrest_sauber((string) ($f[$k] ?? '')) !== '') { $a[$k] = $q(self::textrest_sauber((string) $f[$k])); } }
        if (esc_url((string) ($f['alt_url'] ?? '')) !== '') { $a['alt_url'] = esc_url_raw((string) $f['alt_url']); }
        $o = '[amz_widget'; foreach ($a as $k => $v) { $o .= ' ' . $k . '="' . $v . '"'; } return $o . ']';
    }

    public static function widget_speichern(string $id, string $inhalt): bool {
        foreach (SAB::WIDGET_OPT as $opt => [$typ, $feld]) {
            if (strpos($id, $typ . '-') !== 0) { continue; }
            $nr = (int) substr($id, strlen($typ) + 1); $o = (array) get_option($opt, []);
            if (!isset($o[$nr]) || !is_array($o[$nr])) { return false; }
            $o[$nr][$feld] = $inhalt; update_option($opt, $o); return true;
        }
        return false;
    }

    /** Formularverarbeitung: vorschau (nichts gespeichert), speichern (mit Sicherung), zurueck. */
    public static function widget_umbau_lauf(): string {
        $m = self::widget_umbau_innen();
        $id = preg_replace('/[^a-z_0-9-]/', '', (string) wp_unslash($_POST['sab_wid'] ?? ''));
        if ($id !== '') { SAB::$wi_meldung[$id] = $m; }
        return $m;
    }

    /** Ersetzt Links auf die Amazon-Startseite durch [amz_startseite] (Partner-ID des Landes, Länder-Umschaltung, Klickstatistik). @return array{0:string,1:int} */
    public static function widget_start_umbauen(string $c): array {
        $n = 0;
        $neu = preg_replace_callback('#<a\b([^>]*)href=(["\'])(.*?)\2([^>]*)>(.*?)</a>#is', function ($m) use (&$n) {
            [$art, $u] = self::widget_seitenart(html_entity_decode($m[3]));   // $u: bei Kurzlinks die aufgelöste Adresse
            if ($art !== 'startseite' && $art !== 'rezension') { return $m[0]; }
            $land = preg_match('#amazon\.(es|de|fr|it|co\.uk|com\.au|com|ca)#i', $u, $lm) ? strtolower($lm[1]) : '';
            $cls = preg_match('#\bclass=(["\'])(.*?)\1#i', $m[1] . $m[4], $cm) ? trim(preg_replace('/[^A-Za-z0-9 _-]/', '', $cm[2])) : '';
            $text = trim(preg_replace('/\s+/u', ' ', strip_tags($m[5], '<strong><em><b><i>')));
            if ($text === '') { return $m[0]; }
            $n++;
            $lt = ($land !== '' && $land !== SAB::land('') ? ' land="' . $land . '"' : '') . ($cls !== '' ? ' class="' . $cls . '"' : '');
            $text = str_replace(['[', ']'], ['(', ')'], $text);
            if ($art === 'rezension') {
                $asin = self::asin_aus_text($u); if (strlen($asin) !== 10) { $n--; return $m[0]; }
                return '[amz_rezension asin="' . $asin . '"' . $lt . ']' . $text . '[/amz_rezension]';
            }
            return '[amz_startseite' . $lt . ']' . $text . '[/amz_startseite]';
        }, $c);
        return [(string) $neu, $n];
    }

    public static function widget_umbau_innen(): string {
        $id = preg_replace('/[^a-z_0-9-]/', '', (string) wp_unslash($_POST['sab_wid'] ?? '')); $akt = (string) ($_POST['sab_wakt'] ?? '');
        $alle = self::widgets_finden(); $bk = (array) get_option('sab_widget_backup', []);
        if ($akt === 'ok' || $akt === 'ok_weg') {
            $okl = (array) get_option('sab_widget_ok', []);
            if ($akt === 'ok' && isset($alle[$id])) { $okl[$id] = md5((string) $alle[$id]['inhalt']); $m = 'Widget ' . $id . ' bleibt, wie es ist (wird nicht mehr als offen gezählt, solange sich der Inhalt nicht ändert).'; }
            else { unset($okl[$id]); $m = 'Widget ' . $id . ' wird wieder als offen geführt.'; }
            update_option('sab_widget_ok', $okl, false); SAB::$wi_meldung[$id] = $m; return $m;
        }
        if ($akt === 'zurueck') {
            if (!isset($bk[$id])) { return 'Keine Sicherung für dieses Widget.'; }
            $ok = self::widget_speichern($id, (string) $bk[$id]['vorher']); unset($bk[$id]); update_option('sab_widget_backup', $bk, false);
            return $ok ? 'Widget ' . $id . ' wieder auf den Zustand vorher gesetzt.' : 'Widget nicht gefunden.';
        }
        if (!isset($alle[$id])) { return 'Widget nicht gefunden.'; }
        if ($akt === 'start_vorschau' || $akt === 'start') {
            [$neu, $n] = self::widget_start_umbauen((string) $alle[$id]['inhalt']);
            if ($n < 1) { return 'Im Widget ' . $id . ' steht kein Link auf die Amazon-Startseite, den man umbauen könnte.'; }
            if ($akt === 'start_vorschau') { SAB::$wi_start[$id] = $neu; SAB::$wi_meldung[$id] = 'Vorschau unten (' . $n . ' Startseiten-Link' . ($n === 1 ? '' : 's') . '). Es wurde nichts gespeichert.'; return SAB::$wi_meldung[$id]; }
            $bk[$id] = ['ts' => time(), 'vorher' => $alle[$id]['inhalt']]; update_option('sab_widget_backup', $bk, false);
            if (!self::widget_speichern($id, $neu)) { return 'Widget nicht gespeichert.'; }
            delete_transient('sab_alle_asins');
            return 'Widget ' . $id . ': ' . $n . ' Startseiten-Link' . ($n === 1 ? '' : 's') . ' umgebaut (Sicherung gespeichert, Rückgängig unten). Bitte im Frontend ansehen.';
        }
        $f = []; foreach (['asin', 'marke', 'titel', 'text', 'knopf', 'alt_text', 'alt_url'] as $k) { $f[$k] = sanitize_text_field(wp_unslash($_POST['sab_w_' . $k] ?? '')); }
        if (strlen(SAB::asin($f['asin'])) !== 10) { SAB::$wi_vorschau[$id] = $f; SAB::$wi_meldung[$id] = 'Es fehlt eine gültige ASIN (10 Zeichen). Im Widget steht kein Link mit ASIN, vermutlich ein Kurzlink oder Bild. Bitte die ASIN des Produkts von Hand eintragen.'; return SAB::$wi_meldung[$id]; }
        SAB::$wi_vorschau[$id] = $f;
        if ($akt !== 'speichern') { SAB::$wi_meldung[$id] = 'Vorschau unten. Es wurde nichts gespeichert.'; return SAB::$wi_meldung[$id]; }
        if (!self::neues_produkt_vorladen(SAB::asin($f['asin']))) { return 'Amazon liefert zu ' . $f['asin'] . ' gerade kein Bild oder keine Daten. Nicht umgebaut.'; }
        $code = self::widget_code($f); if ($alle[$id]['block']) { $code = "<!-- wp:shortcode -->\n" . $code . "\n<!-- /wp:shortcode -->"; }
        $bk[$id] = ['ts' => time(), 'vorher' => $alle[$id]['inhalt']]; update_option('sab_widget_backup', $bk, false);
        if (!self::widget_speichern($id, $code)) { return 'Widget nicht gespeichert.'; }
        delete_transient('sab_alle_asins'); unset(SAB::$wi_vorschau[$id]);
        return 'Widget ' . $id . ' umgebaut (Sicherung gespeichert, Rückgängig unten). Bitte im Frontend ansehen.';
    }

    public static function umbau_widgets_html(): string {
        $ws = self::widgets_finden(); if (!$ws) { return ''; }
        $bk = (array) get_option('sab_widget_backup', []);
        $offen = array_filter($ws, fn($w) => !$w['fertig'] && !($w['ok'] !== '' && $w['ok'] === md5((string) $w['inhalt'])));
        $h = '<h3 style="margin-top:1.5em">Widgets in der Seitenleiste (' . count($offen) . ' mit alten Amazon-Links)</h3><p class="description" style="max-width:820px">Hier stehen Widgets (Block-, Text- und HTML-Widgets) mit Amazon- oder AAWP-Links. Die Buch-Karte unten ist vorbelegt; Felder ändern, „Vorschau“ ansehen und erst dann „Umbauen“. Vor dem Speichern wird der alte Inhalt gesichert, „Rückgängig“ stellt ihn wieder her.</p>';
        foreach ($ws as $id => $w) {
            $f = isset(SAB::$wi_vorschau[$id]) ? SAB::$wi_vorschau[$id] : self::widget_felder($w);
            $ign = $w['ok'] !== '' && $w['ok'] === md5((string) $w['inhalt']);
            $h .= '<div id="sab-w-' . esc_attr($id) . '" style="border:1px solid #c3c4c7;border-radius:8px;background:#fff;padding:10px 14px;margin:0 0 12px;max-width:1000px' . (isset(SAB::$wi_meldung[$id]) ? ';border-color:#2271b1;border-width:2px' : '') . '">' . (isset(SAB::$wi_meldung[$id]) ? '<p style="margin:0 0 8px;padding:6px 10px;background:#f0f6fc;border-left:4px solid #2271b1;font-weight:600">' . esc_html(SAB::$wi_meldung[$id]) . '</p>' : '') . '<strong>' . esc_html($id) . '</strong>' . ($w['leiste'] !== '' ? ' · Bereich <code>' . esc_html($w['leiste']) . '</code>' : '') . ' · ASIN: ' . ($w['asins'] ? esc_html(implode(', ', $w['asins'])) : '<em>keine gefunden</em>')
                . ($w['fertig'] ? ' · <span style="color:#1a7f37;font-weight:700">schon umgebaut</span>' : ($ign ? ' · <span style="color:#50575e;font-weight:700">bleibt so (von dir bestätigt)</span>' : ' · <span style="color:#a00;font-weight:700">alte Links</span>'))
                . ' · <a href="' . esc_url(admin_url('widgets.php')) . '" target="_blank" rel="noopener">Widgets bearbeiten ↗</a> · <a href="' . esc_url(add_query_arg('sab_widget', $id, self::widget_testseite())) . '" target="_blank" rel="noopener">Im Frontend ansehen (Widget wird markiert) ↗</a>' . ($w['treffer'] !== '' ? '<br><small>Erkannt wegen: <code>' . esc_html(mb_substr((string) $w['treffer'], 0, 80)) . '</code></small>' : '');
            if (!$w['fertig'] && $w['links']) {
                $h .= '<ul style="margin:6px 0 0 16px;list-style:disc">';
                foreach ($w['links'] as $lk_) { $h .= '<li><a href="' . esc_url($lk_['url']) . '" target="_blank" rel="noopener">' . esc_html(mb_substr($lk_['url'], 0, 90)) . '</a> „' . esc_html(mb_substr($lk_['text'], 0, 40)) . '“ · ' . ($lk_['asin'] !== '' ? 'ASIN <code>' . esc_html($lk_['asin']) . '</code>' : ($lk_['kurz'] ? '<span style="color:#b36b00">Kurzlink: ASIN nicht erkennbar, bitte von Hand eintragen</span>' : '<span style="color:#b36b00">keine ASIN erkennbar</span>')) . '</li>'; }
                $h .= '</ul>';
            }
            if (!$w['fertig']) {
                $h .= '<form method="post" action="' . esc_url(admin_url('admin.php?page=sab-umbau#sab-w-' . $id)) . '" style="margin-top:6px">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="widget_umbau"><input type="hidden" name="sab_wid" value="' . esc_attr($id) . '"><button class="button" name="sab_wakt" value="' . ($ign ? 'ok_weg' : 'ok') . '">' . ($ign ? 'wieder als offen führen' : 'Ist okay so (nicht umbauen)') . '</button></form>';
                $h .= '<details style="margin-top:6px"><summary>Alter Inhalt</summary><pre style="white-space:pre-wrap;max-height:160px;overflow:auto;background:#f6f7f7;padding:6px;font-size:12px">' . esc_html(mb_substr((string) $w['inhalt'], 0, 1500)) . '</pre></details>'
                    . '<form method="post" action="' . esc_url(admin_url('admin.php?page=sab-umbau#sab-w-' . $id)) . '" style="margin-top:8px">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="widget_umbau"><input type="hidden" name="sab_wid" value="' . esc_attr($id) . '">'
                    . '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:8px">';
                foreach (['asin' => 'ASIN des Buchs', 'marke' => 'Etikett (z. B. Buchtipp)', 'titel' => 'Titel', 'text' => 'Kurztext', 'knopf' => 'Knopftext (leer = Standard)', 'alt_text' => 'zweiter Link: Text (z. B. Thalia)', 'alt_url' => 'zweiter Link: Adresse'] as $k => $l) {
                    $h .= '<label>' . esc_html($l) . '<br><input type="text" name="sab_w_' . esc_attr($k) . '" value="' . esc_attr((string) ($f[$k] ?? '')) . '" style="width:100%"></label>';
                }
                $h .= '</div><p><button class="button" name="sab_wakt" value="vorschau">Vorschau</button> <button class="button button-primary" name="sab_wakt" value="speichern">Umbauen</button></p></form>';
                if (isset(SAB::$wi_vorschau[$id]) && strlen(SAB::asin((string) ($f['asin'] ?? ''))) === 10) { $h .= '<div style="background:#f1f3ee;padding:14px;border-radius:8px"><div style="width:300px">' . do_shortcode(self::widget_code($f)) . '</div></div>'; }
            }
            if (!empty($w['start'])) {
                $h .= '<div style="margin-top:8px;padding:8px 10px;background:#f1f6ee;border:1px solid #cfe2c8;border-radius:6px"><strong>Link auf eine Amazon-Seite ohne Produkt (Startseite oder Rezensionen)</strong> (' . count($w['start']) . '): ' . esc_html(implode(', ', array_map(fn($x) => '„' . mb_substr($x['text'], 0, 30) . '“', $w['start']))) . '. Das ist kein Produktlink und zählt nicht als alter Link. Du kannst ihn durch den Link des Plugins ersetzen (Startseite oder Rezensionen, mit Partner-ID des Landes, Länder-Umschaltung, Klickstatistik).'
                    . '<form method="post" action="' . esc_url(admin_url('admin.php?page=sab-umbau#sab-w-' . $id)) . '" style="margin-top:6px">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="widget_umbau"><input type="hidden" name="sab_wid" value="' . esc_attr($id) . '"><button class="button" name="sab_wakt" value="start_vorschau">Vorschau</button> <button class="button button-primary" name="sab_wakt" value="start">Link umbauen</button></form>';
                if (isset(SAB::$wi_start[$id])) { $h .= '<p style="margin:8px 0 2px"><strong>Neuer Inhalt:</strong></p><pre style="white-space:pre-wrap;max-height:160px;overflow:auto;background:#fff;padding:6px;font-size:12px">' . esc_html(SAB::$wi_start[$id]) . '</pre><div style="background:#fff;padding:8px;border-radius:6px">' . do_shortcode(wp_kses_post(SAB::$wi_start[$id])) . '</div>'; }
                $h .= '</div>';
            }
            if ($w['fertig']) { $h .= self::ab_widget_form_html((string) $id, $w); }
            if (isset($bk[$id])) { $h .= '<form method="post" action="' . esc_url(admin_url('admin.php?page=sab-umbau#sab-w-' . $id)) . '" style="margin-top:8px">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="widget_umbau"><input type="hidden" name="sab_wid" value="' . esc_attr($id) . '"><button class="button" name="sab_wakt" value="zurueck">Rückgängig (alter Inhalt von ' . esc_html(wp_date('d.m.Y H:i', (int) $bk[$id]['ts'])) . ')</button></form>'; }
            $h .= '</div>';
        }
        return $h;
    }

    /** Alte AAWP-Reste im Text: „(amazon fields=… image_width=…)“ und lose Attribute (auch mit typografischen Anführungszeichen). */
    public static function textrest_entfernen(string $t): string {
        $t = preg_replace('/\(\s*(?:amazon|aawp)\b[^)]*\)/iu', ' ', $t);
        $t = preg_replace('/\b(?:fields|value|box|tracking_id|image_(?:size|width|height))\s*=\s*["“”″\']?[^\s"“”″\')\]]*["“”″\']?\)?/u', ' ', (string) $t);
        return (string) preg_replace('/ {2,}/u', ' ', (string) $t);
    }

    /** Für einen Kurztext/Titel: Reste entfernen, Leerraum glätten. */
    public static function textrest_sauber(string $t): string { return trim(preg_replace('/\s+/u', ' ', self::textrest_entfernen($t))); }

    /** Bereinigt Widget-/Artikeltext: nur Textstücke (nicht Tags, nicht Shortcodes) und die Attribute text/titel/alt_text von [amz_widget]. */
    public static function textrest_bereinigen(string $c): string {
        $teile = preg_split('/(<[^>]*>|\[[^\[\]]*\])/u', $c, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($teile as $i => $t) {
            if ($t === '' || $t[0] === '<') { continue; }
            if ($t[0] === '[') {
                if (strpos($t, '[amz_widget') === 0) { $teile[$i] = preg_replace_callback('/\b(text|titel|alt_text)="([^"]*)"/u', fn($m) => $m[1] . '="' . self::textrest_sauber($m[2]) . '"', $t); }
                continue;
            }
            $teile[$i] = self::textrest_entfernen($t);
        }
        return implode('', $teile);
    }

    /** Text ohne Tags und ohne vollständige [Klammern]: was dann noch wie Shortcode-Attribute aussieht, wird den Besuchern vermutlich als Text gezeigt. @return array<int,array{wo:string,treffer:string,link:string,edit:string}> */
    public static function textreste_finden(): array {
        $pruefen = function (string $c): string {
            if (self::textrest_bereinigen($c) === $c) { return ''; }   // nichts, was die Bereinigung ändern würde (auch Reste in Attributen von [amz_widget] zählen)
            return preg_match('/\(\s*(?:amazon|aawp)\b[^)]*\)|\b(?:image_(?:size|width|height)|fields|value|tracking_id)\s*=\s*[^\s<>\[\]]{0,30}/iu', html_entity_decode($c, ENT_QUOTES, 'UTF-8'), $m) ? trim($m[0]) : 'Rest';
        };
        $out = [];
        foreach (SAB::WIDGET_OPT as $opt => [$typ, $feld]) {
            foreach ((array) get_option($opt, []) as $nr => $w) {
                if (!is_int($nr) || !is_array($w)) { continue; }
                if (($tr = $pruefen((string) ($w[$feld] ?? ''))) !== '') { $id = $typ . '-' . $nr; $out[] = ['typ' => 'widget', 'id' => $id, 'wo' => 'Widget ' . $id, 'treffer' => $tr, 'link' => add_query_arg('sab_widget', $id, self::widget_testseite()), 'edit' => admin_url('widgets.php')]; }
            }
        }
        global $wpdb;
        if (isset($wpdb)) {
            $rows = $wpdb->get_results("SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','future') AND post_type IN ('post','page') AND (post_content LIKE '%image\\_width%' OR post_content LIKE '%image\\_size%' OR post_content LIKE '%image\\_height%' OR post_content LIKE '%tracking\\_id%' OR post_content LIKE '%fields=%' OR post_content LIKE '%value=%')", ARRAY_A);
            foreach ((array) $rows as $r) {
                if (($tr = $pruefen((string) $r['post_content'])) !== '') { $out[] = ['typ' => 'post', 'id' => (string) (int) $r['ID'], 'wo' => 'Artikel „' . ((string) $r['post_title'] ?: ('Beitrag ' . $r['ID'])) . '“', 'treffer' => $tr, 'link' => (string) get_permalink((int) $r['ID']), 'edit' => admin_url('post.php?post=' . (int) $r['ID'] . '&action=edit')]; }
            }
        }
        return $out;
    }

    /** Reparieren-Knopf der Textrest-Suche: Reste entfernen, alten Inhalt vorher sichern. */
    public static function textrest_fix(): string {
        $typ = (string) ($_POST['sab_typ'] ?? ''); $id = preg_replace('/[^a-z_0-9-]/', '', (string) wp_unslash($_POST['sab_wid'] ?? ''));
        if ($typ === 'widget') {
            $roh = null;
            foreach (SAB::WIDGET_OPT as $opt => [$t_, $feld]) { if (strpos($id, $t_ . '-') === 0) { $roh = ((array) (((array) get_option($opt, []))[(int) substr($id, strlen($t_) + 1)] ?? []))[$feld] ?? null; } }
            if ($roh === null) { return 'Widget nicht gefunden.'; }
            $neu = self::textrest_bereinigen((string) $roh);
            if ($neu === $roh) { return 'Nichts zu ändern in ' . $id . '.'; }
            $bk = (array) get_option('sab_widget_backup', []); $bk[$id] = ['ts' => time(), 'vorher' => (string) $roh]; update_option('sab_widget_backup', $bk, false);
            return self::widget_speichern($id, $neu) ? 'Reste in ' . $id . ' entfernt (alter Inhalt gesichert, im Umbau-Reiter beim Widget „Rückgängig“).' : 'Widget nicht gespeichert.';
        }
        $pid = (int) $id; $post = $pid > 0 ? get_post($pid) : null;
        if (!$post || !current_user_can('edit_post', $pid)) { return 'Artikel nicht gefunden.'; }
        $c = (string) $post->post_content; $c2 = self::textrest_bereinigen($c);
        if ($c2 === $c) { return 'Nichts zu ändern.'; }
        $b = (array) get_post_meta($pid, '_sab_stelle_backup', true);
        $b = array_slice(array_merge($b, [['ts' => time(), 'hash' => md5($c2), 'vorher' => $c, 'alt' => 'Textrest', 'neu' => 'Textrest']]), -5);
        update_post_meta($pid, '_sab_stelle_backup', wp_slash($b)); wp_update_post(['ID' => $pid, 'post_content' => wp_slash($c2)]);
        return 'Reste im Artikel entfernt (mit Sicherung, WordPress-Revision vorhanden).';
    }

    /** Nur lesen: Karten, neben denen dasselbe Produkt noch einmal als Link/Bild/Karte oder als alter Titel steht (Reste von Hand-Umbauten). @return array<int,array{id:int,titel:string,asin:string,grund:string}> */
    public static function karten_doppelt_in(string $c, int $id = 0, string $titel = ''): array {
        $out = [];
        if (!preg_match_all('#\[amz_karte\b[^\]]*\basin="([A-Za-z0-9]{10})"[^\]]*\]#i', $c, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) { return $out; }
        foreach ($m as $k) {
            $asin = strtoupper($k[1][0]); $o = $k[0][1]; $e = $o + strlen($k[0][0]);
            $vor = substr($c, max(0, $o - 800), min(800, $o)); $nach = substr($c, $e, 800);
            $nach = preg_replace('#^.*?\[/amz_karten\]#s', '', $nach, 1);
            $rest = $vor . ' ' . $nach;
            $g = [];
            if (preg_match('#\[amz_(?:link|bild)\b[^\]]*\basin="' . $asin . '"#i', $rest)) { $g[] = 'dasselbe Produkt steht daneben noch als Link oder Bild'; }
            if (preg_match('#<a\b[^>]*(?:dp|gp/product)/' . $asin . '#i', $rest)) { $g[] = 'daneben steht noch ein fester Amazon-Link auf dasselbe Produkt'; }
            if (preg_match('#\[amz_karte\b[^\]]*\basin="' . $asin . '"#i', $nach)) { $g[] = 'dieselbe Karte steht gleich noch einmal'; }
            if (preg_match('#\[amz_karten\b[^\]]*\]((?:(?!\[/amz_karten\]).)*\[amz_karte\b[^\]]*\basin="' . $asin . '"(?:(?!\[/amz_karten\]).)*)\[/amz_karten\]#is', $c, $bl, 0, max(0, $o - 400)) && substr_count($bl[1], '[amz_karte ') > 1 && stripos($k[0][0], 'stil="einzel"') !== false) { $g[] = 'eine Einzelkarte steckt in einem Block mit mehreren Karten (zwei Buttons übereinander)'; }
            if (self::titel_davor($c, $o, $asin, '') !== null) { $g[] = 'direkt davor steht noch ein alter Titel'; }
            if ($g) { $nr = 1 + preg_match_all('#\basin="' . $asin . '"#i', substr($c, 0, $o)); $lm = preg_match('#\bland="([a-z.]+)"#i', $k[0][0], $lx) ? strtolower($lx[1]) : ''; $out[] = ['id' => $id, 'titel' => $titel, 'asin' => $asin, 'grund' => implode('; ', $g), 'nr' => $nr, 'land' => $lm]; }
        }
        return $out;
    }

    /** Klappt einen Abschnitt der Umbau-Seite zu; offen nur, wenn dort etwas zu tun ist. */
    public static function umbau_falte(string $titel, string $html, bool $offen, string $stand = ''): string {
        if (trim($html) === '') { return ''; }
        return '<details' . ($offen ? ' open' : '') . ' style="max-width:1050px;margin:8px 0;background:#fff;border:1px solid ' . ($offen ? '#d63638' : '#c3c4c7') . ';border-radius:6px;padding:4px 12px"><summary style="cursor:pointer;font-weight:600;padding:6px 0">' . esc_html($titel) . ($stand !== '' ? ' <span style="color:#50575e">· ' . esc_html($stand) . '</span>' : ($offen ? ' <span style="color:#d63638">· hier ist etwas zu tun</span>' : ' <span style="color:#1a7f37">· nichts zu tun</span>')) . '</summary>' . $html . '</details>';
    }

    public static function karten_doppelt_html(): string {
        global $wpdb;
        if (!isset($wpdb)) { return ''; }
        $rows = (array) $wpdb->get_results("SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status='publish' AND post_type IN ('post','page') AND post_content LIKE '%[amz\\_karte%'", ARRAY_A);
        $l = [];
        foreach ($rows as $r) { foreach (self::karten_doppelt_in((string) $r['post_content'], (int) $r['ID'], (string) $r['post_title']) as $x) { $l[] = $x; } }
        $h = '<h3 style="margin-top:1.5em">Karten mit etwas Doppeltem daneben (' . count($l) . ')</h3><p class="description" style="max-width:820px">Nur zum Ansehen. Hier stehen Karten, neben denen dasselbe Produkt noch einmal als Link, Bild, zweite Karte oder alter Titel steht, meist Reste von Umbauten von Hand.</p>';
        if (!$l) { return $h . '<p><strong style="color:#1a7f37">Nichts Doppeltes gefunden.</strong></p>'; }
        $h .= '<ul style="margin:6px 0 0 16px;list-style:disc">';
        foreach (array_slice($l, 0, 80) as $x) {
            $ld = isset(SAB::LAENDER[$x['land'] ?? '']) ? $x['land'] : SAB::land('');
            $ze = ['sab_zeige' => $x['asin'], 'sab_nr' => max(1, (int) ($x['nr'] ?? 1))];
            $h .= '<li><strong>' . esc_html(mb_substr($x['titel'], 0, 60)) . '</strong> · <a href="' . esc_url('https://' . SAB::LAENDER[$ld][0] . '/dp/' . $x['asin']) . '" target="_blank" rel="noopener" title="Produkt bei Amazon ansehen"><code>' . esc_html($x['asin']) . '</code></a>: ' . esc_html($x['grund'])
                . ' · <a href="' . esc_url(add_query_arg($ze, admin_url('post.php?post=' . (int) $x['id'] . '&action=edit'))) . '" target="_blank" rel="noopener" title="Springt im Editor zur Stelle">im Editor ↗</a> · <a href="' . esc_url(add_query_arg($ze, (string) get_permalink($x['id']))) . '" target="_blank" rel="noopener" title="Seite ansehen, die Stelle wird markiert">ansehen ↗</a></li>';
        }
        return $h . '</ul>';
    }

    public static function umbau_textreste_html(): string {
        $h = '<form method="post" action="' . esc_url(admin_url('admin.php?page=sab-umbau#sab-textreste')) . '" style="margin:10px 0">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="textreste"><button class="button">Nach sichtbaren Shortcode-Resten suchen</button> <span class="description">Sucht in Widgets und Artikeln nach Textstücken wie <code>image_width="300")</code>, die Besucher als Text sehen könnten.</span></form>';
        if (SAB::$textreste === null) { return $h; }
        $h .= '<div id="sab-textreste" style="max-width:1000px;padding:8px 12px;background:#fff;border:1px solid ' . (SAB::$textreste ? '#d63638' : '#c3c4c7') . '">';
        if (!SAB::$textreste) { return $h . '<strong style="color:#1a7f37">Keine sichtbaren Shortcode-Reste gefunden.</strong></div>'; }
        $h .= '<strong>' . count(SAB::$textreste) . ' Fundstelle(n):</strong><ul style="margin:6px 0 0 16px;list-style:disc">';
        foreach (array_slice(SAB::$textreste, 0, 60) as $t) { $h .= '<li>' . esc_html($t['wo']) . ': <code>' . esc_html(mb_substr($t['treffer'], 0, 70)) . '</code> <a href="' . esc_url($t['link']) . '" target="_blank" rel="noopener">ansehen ↗</a> · <a href="' . esc_url($t['edit']) . '" target="_blank" rel="noopener">bearbeiten ↗</a> <form method="post" action="' . esc_url(admin_url('admin.php?page=sab-umbau#sab-textreste')) . '" style="display:inline" onsubmit="return confirm(\'Reste in diesem Text entfernen? Der alte Inhalt wird gesichert.\')">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="textrest_fix"><input type="hidden" name="sab_typ" value="' . esc_attr($t['typ']) . '"><input type="hidden" name="sab_wid" value="' . esc_attr($t['id']) . '"><button class="button button-small">Reparieren</button></form></li>'; }
        return $h . '</ul></div>';
    }

    /** Block-Bildschirm: Zeile unter jedem Block mit Widget-Shortcode (eigener Kasten, nichts wird überdeckt). Nur auf widgets.php geladen. */
    public static function wg_block_skript(): void {
        $cfg = wp_json_encode(['z' => (object) SAB::wg_zeilen(), 'leer' => SAB::WG_LEER, 's' => SAB::WG_STIL]);
        echo '<script>(function(C){var w=window.wp;if(!w||!w.hooks||!w.element)return;var h=w.element.createElement;'
           . 'w.hooks.addFilter("editor.BlockEdit","sab/widget-zahlen",function(E){return function(p){var a=p.attributes||{},t=String(a.text||a.content||""),r=/\\[amz_widget\\b[^\\]]*?\\basin=["\u201c\u201e\u2033]?([A-Za-z0-9]{10})/g,m,k=[h(E,Object.assign({key:"e"},p))],st={};'
           . 'C.s.split(";").forEach(function(d){var i=d.indexOf(":");if(i>0)st[d.slice(0,i).replace(/-(\\w)/g,function(x,c){return c.toUpperCase()})]=d.slice(i+1)});'
           . 'while((m=r.exec(t))){var s=m[1].toUpperCase();k.push(h("div",{key:s+m.index,style:st},C.z[s]||C.leer))}'
           . 'return h(w.element.Fragment,null,k)}})})(' . $cfg . ');</script>';
    }

    /** Bücher-Widgets der Seitenleiste mit der Rotation zusammenlegen? Ohne eigene Einstellung an, sobald die Rotation im Reiter eingerichtet wurde. */
    public static function rot_buecher_an(): bool { return false; }

    public static function rot_name(string $a, array $items): string {
        return (string) ((SAB::produkte()[$a] ?? '') ?: SAB::kurzname_aus_titel((string) ($items[$a]['titel'] ?? '')) ?: $a);
    }

    /** Amazon-Stellen in einem Text (Plugin-Platzhalter und feste Amazon-Links), nur zum Vergleich mit eBay. */
    public static function amazon_stellen(string $c): int {
        return (int) preg_match_all('#\[amz_(?:link|bild|produkt|karte)\b#i', $c) + (int) preg_match_all('#<a\b[^>]*href=(["\'])[^"\']*(?:amazon\.|amzn\.)[^"\']*\1#i', $c);
    }

    /** eBay-Auswertung für den Reiter Partnerlinks: Stellen und Klicks je Artikel, Klickrate, beste und schwächste, Anteil an Amazon. */
    public static function ebay_html(array $rows, array $kl): string {
        global $wpdb;
        $views = []; $azk = [];
        if (isset($wpdb)) {
            foreach ((array) $wpdb->get_results("SELECT pfad, SUM(n) n FROM " . SAB::seiten_tabelle() . " GROUP BY pfad", ARRAY_A) as $r) { $views[(string) ($r['pfad'] ?? '')] = (int) ($r['n'] ?? 0); }
            foreach ((array) $wpdb->get_results("SELECT pfad, COUNT(*) n FROM " . SAB::klicktabelle() . " GROUP BY pfad", ARRAY_A) as $r) { $azk[(string) ($r['pfad'] ?? '')] = (int) ($r['n'] ?? 0); }
        }
        $art = []; $sumE = 0; $sumA = 0; $kE = 0; $kA = 0;
        foreach ($rows as $r) {
            $c = (string) $r['post_content']; $e = SAB::ebay_stellen($c); $a = self::amazon_stellen($c);
            $pf = SAB::pfad_sauber((string) get_permalink((int) $r['ID']));
            $ke = 0; foreach ($kl[$pf] ?? [] as $hn => $z) { if (preg_match('#ebay\.#i', (string) $hn)) { $ke += (int) ($z['n'] ?? 0); } }
            $ka = (int) ($azk[$pf] ?? 0); $v = (int) ($views[$pf] ?? 0);
            $sumA += $a; $kA += $ka;
            if (!$e) { continue; }
            $sumE += $e; $kE += $ke;
            $art[] = ['id' => (int) $r['ID'], 't' => (string) ($r['post_title'] ?: 'Beitrag ' . $r['ID']), 'e' => $e, 'k' => $ke, 'v' => $v, 'ka' => $ka, 'rate' => $v > 0 ? $ke / $v : null];
        }
        $h = '<h3>eBay im Detail</h3>';
        if (!$art) { return $h . '<p>Keine eBay-Links in veröffentlichten Artikeln gefunden.</p>'; }
        $pr = fn(int $a, int $b): string => $b > 0 ? number_format_i18n(100 * $a / $b, 1) . ' %' : '–';
        $h .= '<p><strong>' . count($art) . '</strong> Artikel mit zusammen <strong>' . $sumE . '</strong> eBay-Stellen (Amazon: ' . $sumA . ' Stellen) · eBay-Klicks: <strong>' . $kE . '</strong>, Amazon-Klicks: <strong>' . $kA . '</strong> · Anteil eBay an allen Klicks: <strong>' . $pr($kE, $kE + $kA) . '</strong> · Anteil eBay an allen Stellen: <strong>' . $pr($sumE, $sumE + $sumA) . '</strong>.</p><p class="description">Klickrate = eBay-Klicks je Seitenaufruf in den Artikeln (Seitenaufrufe zählt das Plugin nur auf Seiten mit Produkten). eBay-Klicks werden ab Einspielen dieser Version gezählt, Amazon-Klicks und Seitenaufrufe ab Beginn der Messung. Die Zeiträume sind deshalb nicht gleich lang.</p>';
        $mit = array_values(array_filter($art, fn($x) => $x['v'] >= 20));
        usort($mit, fn($a, $b) => $b['rate'] <=> $a['rate']);
        $zeile = fn(array $x): string => '<tr><td><a href="' . esc_url((string) get_permalink($x['id'])) . '" target="_blank" rel="noopener">' . esc_html($x['t']) . '</a></td><td>' . $x['e'] . '</td><td>' . $x['k'] . '</td><td>' . $x['v'] . '</td><td>' . ($x['rate'] === null ? '–' : number_format_i18n(100 * $x['rate'], 2) . ' %') . '</td><td>' . $x['ka'] . '</td></tr>';
        $kopf = '<table class="widefat striped" style="max-width:900px"><thead><tr><th>Artikel</th><th>eBay-Stellen</th><th>eBay-Klicks</th><th>Aufrufe</th><th>Klickrate</th><th>Amazon-Klicks</th></tr></thead><tbody>';
        if (count($mit) >= 2) {
            $h .= '<h4>Beste Artikel (mindestens 20 Aufrufe)</h4>' . $kopf . implode('', array_map($zeile, array_slice($mit, 0, 5))) . '</tbody></table>';
            $h .= '<h4>Schwächste Artikel</h4>' . $kopf . implode('', array_map($zeile, array_slice(array_reverse($mit), 0, 5))) . '</tbody></table>';
        }
        usort($art, fn($a, $b) => [$b['k'], $b['e']] <=> [$a['k'], $a['e']]);
        return $h . '<h4>Alle Artikel mit eBay-Links</h4>' . $kopf . implode('', array_map($zeile, $art)) . '</tbody></table>';
    }

    /** Reiter Partnerlinks: wie viele Awin- und andere Partnerlinks stehen in den Artikeln, und wie oft werden sie geklickt (Zähler ab Einspielen dieser Version). */
    public static function partner_html(): string {
        global $wpdb;
        $kl = (array) get_option('sab_pl_klicks', []);
        $rows = isset($wpdb) ? (array) $wpdb->get_results("SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','future') AND post_type IN ('post','page') AND post_content LIKE '%href%' ORDER BY ID LIMIT 2000", ARRAY_A) : [];
        $art = []; $hosts = [];
        foreach ($rows as $r) {
            $pl = SAB::partner_links((string) $r['post_content']); if (!$pl) { continue; }
            $pf = SAB::pfad_sauber((string) get_permalink((int) $r['ID'])); $k = 0; $hh = [];
            foreach ($kl[$pf] ?? [] as $hn => $z) { if (!preg_match('#ebay\\.#i', (string) $hn)) { $k += (int) ($z['n'] ?? 0); } }
            foreach ($pl as $l) { $hh[$l['host']] = ($hh[$l['host']] ?? 0) + 1; $hosts[$l['host']]['links'] = ($hosts[$l['host']]['links'] ?? 0) + 1; $hosts[$l['host']]['art'][$r['ID']] = 1; }
            $art[] = ['id' => (int) $r['ID'], 't' => (string) ($r['post_title'] ?: 'Beitrag ' . $r['ID']), 'n' => count($pl), 'h' => $hh, 'k' => $k];
        }
        foreach ($kl as $pf => $hs) { foreach ($hs as $hn => $z) { if (preg_match('#ebay\\.#i', (string) $hn)) { continue; } $hosts[$hn]['k'] = ($hosts[$hn]['k'] ?? 0) + (int) ($z['n'] ?? 0); } }
        usort($art, fn($a, $b) => [$b['k'], $b['n']] <=> [$a['k'], $a['n']]);
        $sum_l = array_sum(array_column($art, 'n')); $sum_k = array_sum(array_column($art, 'k'));
        $h = '<h2>Partnerlinks (Awin und andere, ohne Amazon und eBay)</h2><p class="description">Zählt Links zu Partnernetzwerken wie Awin und jeden externen Link mit <code>rel="sponsored"</code> in veröffentlichten Artikeln. Klicks werden ohne Cookie und ohne IP als Zähler je Seite und Zielseite gezählt, und zwar ab dem Einspielen dieser Version.</p>'
            . '<p><strong>' . count($art) . '</strong> Artikel mit zusammen <strong>' . (int) $sum_l . '</strong> Partnerlinks · <strong>' . (int) $sum_k . '</strong> Klicks bisher.</p>';
        if (!$art) { return $h . '<p>Keine Partnerlinks gefunden.</p>' . self::ebay_html($rows, $kl); }
        $h .= '<h3>Nach Zielseite</h3><table class="widefat striped" style="max-width:700px"><thead><tr><th>Zielseite</th><th>Links</th><th>Artikel</th><th>Klicks</th></tr></thead><tbody>';
        uasort($hosts, fn($a, $b) => [(int) ($b['k'] ?? 0), (int) ($b['links'] ?? 0)] <=> [(int) ($a['k'] ?? 0), (int) ($a['links'] ?? 0)]);
        foreach ($hosts as $hn => $x) { $h .= '<tr><td>' . esc_html((string) $hn) . '</td><td>' . (int) ($x['links'] ?? 0) . '</td><td>' . count((array) ($x['art'] ?? [])) . '</td><td>' . (int) ($x['k'] ?? 0) . '</td></tr>'; }
        $h .= '</tbody></table><h3>Nach Artikel</h3><table class="widefat striped sab-sort2" style="max-width:1000px"><thead><tr><th>Artikel</th><th>Links</th><th>Zielseiten</th><th>Klicks</th></tr></thead><tbody>';
        foreach ($art as $a) {
            $hs = []; foreach ($a['h'] as $hn => $n) { $hs[] = esc_html((string) $hn) . ' ×' . (int) $n; }
            $h .= '<tr><td><a href="' . esc_url((string) get_permalink($a['id'])) . '" target="_blank" rel="noopener">' . esc_html($a['t']) . '</a> <small><a href="' . esc_url(admin_url('post.php?post=' . $a['id'] . '&action=edit')) . '" target="_blank" rel="noopener">Bearbeiten ↗</a></small></td><td>' . (int) $a['n'] . '</td><td>' . implode(', ', $hs) . '</td><td>' . (int) $a['k'] . '</td></tr>';
        }
        return $h . '</tbody></table>' . self::ebay_html($rows, $kl);
    }

    public static function rn_html(): string {
        SAB::rn_db();
        $set = SAB::rn_set(); $pool = SAB::rn_pool(); $gr = array_column(SAB::rn_gruppe($pool, $set), 'asin');
        $w = SAB::rn_werte(true); $basis = (array) get_option('sab_rn_basis', []); $log = (array) get_option('sab_rn_log', []);
        $sperre = array_values(array_unique(array_map('strtoupper', array_map('strval', (array) get_option('sab_rot_sperre', [])))));
        $st = get_option('sab_uebersicht_stand_' . SAB::land('')); $items = is_array($st) ? (array) ($st['items'] ?? []) : [];
        $host = SAB::LAENDER[SAB::land('')][0] ?? 'www.amazon.de';
        $f = fn(string $form, string $extra = ''): string => '<form method="post"' . ($extra !== '' ? ' ' . $extra : '') . '>' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="rotation"><input type="hidden" name="sab_form" value="' . esc_attr($form) . '">';
        $pr = fn(float $x): string => number_format_i18n(100 * $x, 2) . ' %';
        $h = '<h2>Rotation: Produkte wechseln, Platz überall einsetzbar</h2><p class="description" style="max-width:900px">Ein Platz zeigt ein Produkt aus dem Pool, zufällig und nach Klickrate gewichtet. <strong>Im HTML der Seite steht kein Produkt und kein Link</strong>, Suchmaschinen und Roboter sehen nichts. Besucher bekommen das Produkt erst, wenn der Platz im Bild ist; dort wird auch die Sichtung gezählt. Einsetzen: <code>[amz_rotation ort="seitenleiste"]</code> (Seitenleisten-Widget „Text“ oder „Eigenes HTML“), <code>[amz_rotation ort="artikel"]</code> mitten im Artikel, <code>[amz_rotation ort="ende"]</code> am Artikelende oder unten automatisch (Haken). Das alte <code>[amz_widget typ="rotation"]</code> funktioniert weiter und ist die Seitenleiste.</p>';
        $h .= $f('rn_einst') . '<h3>Einstellungen</h3><table class="form-table" style="max-width:900px"><tbody>'
            . '<tr><th>Amazon-Kennung der Rotation</th><td><input type="text" name="rn_tag" value="' . esc_attr($set['tag']) . '" class="regular-text code" placeholder="z. B. rattenhilfe-21"> <span class="description">Gilt nur für die Rotation, ersetzt die Kennung aus der Einstellung der Seite und aus der wp-config. Leer: Standardkennung der Seite.</span></td></tr>'
            . '<tr><th>Überschrift und Text</th><td><input type="text" name="rn_ueber" value="' . esc_attr($set['ueber']) . '" class="regular-text" placeholder="Überschrift (leer = keine)"><br><input type="text" name="rn_text" value="' . esc_attr($set['text']) . '" class="large-text" placeholder="Text darunter (leer = keiner)" style="margin-top:4px"></td></tr>'
            . '<tr><th>Gezeigte Produkte</th><td><input type="number" name="rn_gruppe" min="3" max="12" value="' . (int) $set['gruppe'] . '" style="width:70px"> von bis zu 20 im Pool. Der Rest ist Reserve und rückt nach, wenn eines aussortiert wird.</td></tr>'
            . '<tr><th>Aussortieren ab</th><td><input type="number" name="rn_min" min="100" max="5000" step="50" value="' . (int) $set['min'] . '" style="width:80px"> gewichteten Einheiten pro Produkt. Aussortiert wird höchstens ein Produkt je Prüfung, nur wenn mindestens drei Produkte so weit sind und die obere Grenze seiner Klickrate unter dem Median der Gruppe liegt.</td></tr>'
            . '<tr><th>Gewicht einer Sichtung</th><td>Seitenleiste 1 · Artikel <input type="number" name="rn_wa" min="1" max="20" value="' . (int) $set['a'] . '" style="width:60px"> · Artikelende <input type="number" name="rn_we" min="1" max="20" value="' . (int) $set['e'] . '" style="width:60px"> <span class="description">Eine Sichtung im Artikel zählt so oft wie eine in der Seitenleiste; die Seitenleiste wird kaum geklickt.</span></td></tr>'
            . '<tr><th>Artikelende</th><td><label><input type="checkbox" name="rn_ende" value="1"' . ($set['ende'] ? ' checked' : '') . '> Am Ende jedes Artikels automatisch eine Rotation (einmal je Artikel; pro Artikel abschaltbar mit dem Feld <code>_sab_rn_aus</code>)</label></td></tr>'
            . '</tbody></table><p><button class="button button-primary">Speichern</button></p></form>';
        $h .= $f('rn_pool') . '<h3>Pool (' . count($pool) . ' von 20)</h3><table class="widefat striped" style="max-width:1250px"><thead><tr><th style="width:60px">Platz</th><th>Produkt</th><th>Status</th><th>Sichtungen S / A / E</th><th>Einheiten</th><th>Klicks</th><th>Klickrate</th><th>Etikett, Titel, Text, Knopf (leer = automatisch)</th><th style="width:60px">Weg</th></tr></thead><tbody>';
        foreach ($pool as $i => $p) {
            $a = $p['asin']; $n = (array) ($w[$a]['n'] ?? []); $k = (int) array_sum((array) ($w[$a]['k'] ?? [])); $e = SAB::rn_expo($n, $set);
            $stt = $p['status'] === 'raus' ? 'aussortiert' : (in_array($a, $gr, true) ? 'gezeigt' : 'Reserve');
            $h .= '<tr><td><input type="number" name="rn_pos[' . esc_attr($a) . ']" min="1" max="99" value="' . ($i + 1) . '" style="width:54px"></td>'
                . '<td><strong>' . esc_html(self::rot_name($a, $items)) . '</strong><br><small><code>' . esc_html($a) . '</code> · <a href="' . esc_url('https://' . $host . '/dp/' . $a) . '" target="_blank" rel="noopener">bei Amazon ↗</a></small></td>'
                . '<td>' . esc_html($stt) . ($p['status'] === 'raus' ? '<br><label><input type="checkbox" name="rn_zurueck[]" value="' . esc_attr($a) . '"> zurückholen</label>' : '') . '</td>'
                . '<td>' . (int) ($n['s'] ?? 0) . ' / ' . (int) ($n['a'] ?? 0) . ' / ' . (int) ($n['e'] ?? 0) . '</td><td>' . (int) round($e) . '</td><td>' . $k . '</td><td>' . ($e > 0 ? $pr($k / $e) : '–') . '</td>'
                . '<td><input type="text" name="rn_marke[' . esc_attr($a) . ']" value="' . esc_attr($p['marke']) . '" placeholder="Etikett" style="width:100px"> <input type="text" name="rn_titel[' . esc_attr($a) . ']" value="' . esc_attr($p['titel']) . '" placeholder="Titel" style="width:150px"> <input type="text" name="rn_text_p[' . esc_attr($a) . ']" value="' . esc_attr($p['text']) . '" placeholder="Kurztext" style="width:150px"> <input type="text" name="rn_knopf[' . esc_attr($a) . ']" value="' . esc_attr($p['knopf']) . '" placeholder="Knopf" style="width:100px"></td>'
                . '<td><input type="checkbox" name="rn_weg[]" value="' . esc_attr($a) . '"></td></tr>';
        }
        if (!$pool) { $h .= '<tr><td colspan="9"><em>Noch kein Produkt im Pool.</em></td></tr>'; }
        $h .= '</tbody></table><p><label>Produkt hinzufügen (ASIN oder Amazon-Link, eine pro Zeile): <br><textarea name="rn_neu" rows="3" class="large-text code" style="max-width:520px"></textarea></label></p>'
            . '<p class="description">Einheiten = Sichtungen mit den Gewichten oben. Klicks aller Plätze zusammen. Nur lieferbare Produkte mit Bild werden gezeigt.</p><p><button class="button button-primary">Pool speichern</button></p></form>';
        $h .= '<h3>Protokoll: automatisch aussortiert</h3>';
        if ($log) {
            $h .= '<table class="widefat striped" style="max-width:800px"><thead><tr><th>Wann (UTC)</th><th>Produkt</th><th>Einheiten</th><th>Klicks</th><th>Klickrate</th><th>Median</th></tr></thead><tbody>';
            foreach (array_slice($log, 0, 20) as $l) { $h .= '<tr><td>' . esc_html((string) $l['ts']) . '</td><td>' . esc_html(self::rot_name((string) $l['asin'], $items)) . ' <code>' . esc_html((string) $l['asin']) . '</code></td><td>' . (int) $l['e'] . '</td><td>' . (int) $l['k'] . '</td><td>' . esc_html((string) $l['rate']) . ' %</td><td>' . esc_html((string) $l['med']) . ' %</td></tr>'; }
            $h .= '</tbody></table>';
        } else { $h .= '<p class="description">Noch nichts aussortiert.</p>'; }
        $h .= '<h3>Sperrliste: nie empfehlen</h3>';
        foreach ($sperre as $a) { $h .= $f('rn_frei', 'style="display:inline"') . '<input type="hidden" name="rn_asin" value="' . esc_attr($a) . '"><code>' . esc_html($a) . '</code> <button class="button button-small">Freigeben</button></form> '; }
        if (!$sperre) { $h .= '<p class="description">Noch nichts gesperrt.</p>'; }
        $h .= $f('rn_sperre', 'style="margin-top:10px"') . '<label>Produkt sperren (ASIN oder Link): <input type="text" name="rn_asin" style="width:320px"></label> <button class="button">Sperren</button></form>';
        return $h;
    }

    public static function rn_speichern(string $form): string {
        $sperre = array_values(array_unique(array_map('strtoupper', array_map('strval', (array) get_option('sab_rot_sperre', [])))));
        $asin = self::asin_aus_text((string) wp_unslash($_POST['rn_asin'] ?? ''));
        if ($form === 'rn_sperre') {
            if (strlen($asin) !== 10) { return 'Keine gültige ASIN. Nichts gesperrt.'; }
            $sperre[] = $asin; update_option('sab_rot_sperre', array_values(array_unique($sperre)), false); delete_transient('sab_rn_werte');
            return $asin . ' gesperrt: wird nie gezeigt.';
        }
        if ($form === 'rn_frei') { update_option('sab_rot_sperre', array_values(array_diff($sperre, [$asin])), false); return $asin . ' freigegeben.'; }
        if ($form === 'rn_einst') {
            $o = ['tag' => preg_match('/^[A-Za-z0-9][A-Za-z0-9\-]{2,39}$/', trim((string) wp_unslash($_POST['rn_tag'] ?? ''))) ? trim((string) wp_unslash($_POST['rn_tag'])) : '',
                'ueber' => sanitize_text_field(wp_unslash($_POST['rn_ueber'] ?? '')), 'text' => sanitize_text_field(wp_unslash($_POST['rn_text'] ?? '')),
                'gruppe' => max(3, min(12, (int) ($_POST['rn_gruppe'] ?? 8))), 'min' => max(100, min(5000, (int) ($_POST['rn_min'] ?? 500))),
                'w_a' => max(1, min(20, (int) ($_POST['rn_wa'] ?? 5))), 'w_e' => max(1, min(20, (int) ($_POST['rn_we'] ?? 5))), 'ende' => !empty($_POST['rn_ende']) ? '1' : '0'];
            $fehler = trim((string) wp_unslash($_POST['rn_tag'] ?? '')) !== '' && $o['tag'] === '' ? ' Die Kennung war ungültig und wurde leer gelassen.' : '';
            update_option('sab_rn_set', $o, false); delete_transient('sab_rn_werte'); delete_transient('sab_alle_asins');
            return 'Einstellungen gespeichert.' . $fehler;
        }
        if ($form !== 'rn_pool') { return ''; }
        $pool = SAB::rn_pool(); $weg = array_map('strtoupper', array_map('strval', (array) ($_POST['rn_weg'] ?? []))); $zur = array_map('strtoupper', array_map('strval', (array) ($_POST['rn_zurueck'] ?? [])));
        $g = fn(string $k, string $a): string => sanitize_text_field(wp_unslash((string) (((array) ($_POST[$k] ?? []))[$a] ?? '')));
        $w = SAB::rn_werte(true); $set = SAB::rn_set(); $basis = (array) get_option('sab_rn_basis', []); $neu = [];
        foreach ($pool as $p) {
            $a = $p['asin']; if (in_array($a, $weg, true)) { continue; }
            $status = $p['status'];
            if ($status === 'raus' && in_array($a, $zur, true)) { $status = 'dabei'; $basis[$a] = ['e' => SAB::rn_expo((array) ($w[$a]['n'] ?? []), $set), 'k' => (int) array_sum((array) ($w[$a]['k'] ?? []))]; }   // zurückgeholt: Zählung beginnt neu
            $neu[] = ['asin' => $a, 'status' => $status, 'pos' => max(1, min(99, (int) $g('rn_pos', $a))), 'marke' => $g('rn_marke', $a), 'titel' => $g('rn_titel', $a), 'text' => $g('rn_text_p', $a), 'knopf' => $g('rn_knopf', $a)];
        }
        usort($neu, fn($x, $y) => $x['pos'] <=> $y['pos']);
        $msg = 'Pool gespeichert.'; $sperre = array_map('strtoupper', array_map('strval', (array) get_option('sab_rot_sperre', [])));
        foreach (preg_split('/\R/', (string) wp_unslash($_POST['rn_neu'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $z) {
            $na = self::asin_aus_text($z);
            if (strlen($na) !== 10) { $msg .= ' „' . esc_html(mb_substr(trim($z), 0, 40)) . '“ war keine gültige ASIN.'; continue; }
            if (in_array($na, $sperre, true)) { $msg .= ' ' . $na . ' steht auf der Sperrliste.'; continue; }
            if (in_array($na, array_column($neu, 'asin'), true)) { continue; }
            if (count($neu) >= 20) { $msg .= ' Pool voll (20), ' . $na . ' nicht aufgenommen.'; continue; }
            $neu[] = ['asin' => $na, 'status' => 'dabei', 'pos' => 99, 'marke' => '', 'titel' => '', 'text' => '', 'knopf' => ''];
        }
        foreach ($neu as $i => $p) { unset($neu[$i]['pos']); }
        update_option('sab_rn_pool', array_values($neu), false); update_option('sab_rn_basis', $basis, false);
        delete_transient('sab_rn_werte'); delete_transient('sab_alle_asins');
        return $msg;
    }

    /** Reiter „Widgets“: fertige Vorlagen für die Seitenleiste mit Vorschau und Kopierfeld (Shortcode in ein Text- oder HTML-Widget einfügen). */
    public static function widgets_html(): string {
        $asin = ''; foreach (array_keys(SAB::produkte()) as $k) { $asin = (string) $k; break; }
        $demo = $asin !== '' ? $asin : 'B000000000';
        $vorlagen = [
            ['Buch-Karte (ersetzt die alte Buch-Box)', 'Bild und Knopf sind zusammen EIN Affiliate-Link, die ganze Karte ist klickbar. Die ASIN des Buchs eintragen; Bild und Link folgen einem Austausch automatisch.',
             '[amz_widget typ="buch" asin="' . $demo . '" marke="Buchtipp" titel="Ein Lob der Unordnung im Garten" text="Wie aus Laub, Totholz und Steinen Verstecke für Igel, Kröten und Laufkäfer werden. Diese Tiere fressen Schnecken für dich." knopf="Bei Amazon ansehen" alt_text="oder bei Thalia ansehen" alt_url="https://www.thalia.de/"]'],
            ['Buch-Karte kurz (ohne zweiten Link)', 'Für Seiten mit nur einem Händler.',
             '[amz_widget typ="buch" asin="' . $demo . '" marke="Zum Weiterlesen" titel="Titel des Buchs" text="Ein bis zwei Sätze, warum sich das Buch lohnt."]'],
            ['Tipp mit Frage', 'Orange Box mit Frage und Knopf zu einem Artikel (kein Affiliate-Link).',
             '[amz_widget typ="tipp" titel="Schnecken im Beet? 🐌" text="Diese drei Dinge helfen am schnellsten. Ohne Gift, und die Tiere bleiben unverletzt." knopf="Zu den Tipps" url="' . esc_url(home_url('/')) . '"]'],
            ['Einfacher Amazon-Link (Startseite)', 'Ein Textlink zur Amazon-Startseite mit der Partner-ID des Landes, mit Länder-Umschaltung und Klickstatistik (Kennung STARTSEITE). Passt als ruhiger Ersatz für alte Startseiten-Kurzlinks in der Seitenleiste.',
             '[amz_startseite]Bei Amazon stöbern[/amz_startseite]'],
            ['Top-3-Liste', 'Nummerierte Liste, jede Zeile: Text|Adresse (Adresse ist optional).',
             "[amz_widget typ=\"liste\" titel=\"Beliebt diese Woche\"]\nSchneckenkragen aus Kupfer|" . esc_url(home_url('/')) . "\nElektrischer Schneckenzaun|" . esc_url(home_url('/')) . "\nIgelhaus für den Garten|" . esc_url(home_url('/')) . "\n[/amz_widget]"],
        ];
        $h = '<h2>Widgets für die Seitenleiste</h2><p class="description" style="max-width:760px">Fertige, ansprechende Vorlagen. So geht es: Unter Design &rarr; Widgets ein „Text“- oder „Eigenes HTML“-Widget in die Seitenleiste ziehen und den Shortcode aus dem Feld einfügen. Texte, Titel und ASIN kannst du frei ändern. Die Vorschau unten ist so breit wie eine Seitenleiste (300 px).</p>';
        $h .= '<style>' . SAB::WIDGET_CSS . '.sab-wv{display:flex;flex-wrap:wrap;gap:24px;align-items:flex-start;margin:0 0 22px;padding:16px;background:#f1f3ee;border:1px solid #dcdcde;border-radius:8px;max-width:1000px}.sab-wv .v{width:300px;flex:none}.sab-wv .c{flex:1;min-width:280px}.sab-wv textarea{width:100%;min-height:110px;font-family:monospace;font-size:12px}</style>';
        foreach ($vorlagen as $i => [$name, $hilfe, $code]) {
            $h .= '<div class="sab-wv"><div class="v">' . do_shortcode($code) . '</div><div class="c"><h3 style="margin-top:0">' . esc_html($name) . '</h3><p class="description">' . esc_html($hilfe) . '</p><textarea id="sab-wc' . (int) $i . '" readonly onclick="this.select()">' . esc_textarea($code) . '</textarea><p><button type="button" class="button" onclick="var t=document.getElementById(\'sab-wc' . (int) $i . '\');t.select();try{document.execCommand(\'copy\');this.textContent=\'Kopiert ✓\'}catch(e){}">Shortcode kopieren</button></p></div></div>';
        }
        return $h;
    }

    /** gruen: unter 22 %; gelb: 22 bis 26 %; rot: ab 27 % (Artikel oder erster Bildschirm). */
    public static function werbung_ampel(int $handy, int $laptop, int $erster): string {
        $m = max($handy, $laptop);
        if ($m >= SAB::WERBUNG_ROT || $erster >= SAB::WERBUNG_ROT) { return 'rot'; }
        return $m >= SAB::WERBUNG_ZIEL ? 'gelb' : 'gruen';
    }

    /** Speichert das im Browser gemessene Ergebnis einer Seite. */
    public static function ajax_werbung(): void {
        check_ajax_referer('sab_werbung', 'n');
        if (!current_user_can('manage_options')) { wp_send_json_error('Keine Berechtigung.'); }
        $id = (int) ($_POST['post'] ?? 0);
        $w = json_decode((string) wp_unslash($_POST['w'] ?? ''), true);
        if ($id < 1 || !is_array($w)) { wp_send_json_error('Keine Messwerte.'); }
        $e = [];
        foreach (['l', 's', 'p', 'w'] as $k) { $e[$k] = max(0, min(100000, (int) ($w[$k] ?? 0))); }        // Links im Artikel, Links außerhalb, Produkte, Wörter
        foreach (['a', 'b', 'g', 'f'] as $k) { $e[$k] = max(0, min(100, (int) ($w[$k] ?? 0))); }          // Artikel Handy, Artikel Laptop, ganze Seite Handy, erster Bildschirm
        $e['ts'] = time();
        $alle = (array) get_option(SAB::WERBUNG_OPT, []);
        $alle[$id] = $e;
        update_option(SAB::WERBUNG_OPT, $alle, false);
        wp_send_json_success($e);
    }

    /** Reiter „Werbeanteil“: Tabelle aller veröffentlichten Beiträge und Seiten; gemessen wird nur auf Knopfdruck. */
    public static function werbung_html(): string {
        $alle = (array) get_option(SAB::WERBUNG_OPT, []);
        $posts = get_posts(['post_type' => ['post', 'page'], 'post_status' => 'publish', 'numberposts' => -1]);
        $namen = ['gruen' => ['#1e8e3e', 'grün'], 'gelb' => ['#e8a200', 'gelb'], 'rot' => ['#c5221f', 'rot']];
        $z = []; $zahl = ['gruen' => 0, 'gelb' => 0, 'rot' => 0]; $offen = 0;
        $zelle = function (string $titel, $wert, string $anzeige, string $stil = ''): string {
            return '<td data-l="' . esc_attr($titel) . '" data-v="' . esc_attr((string) $wert) . '"' . ($stil !== '' ? ' style="' . $stil . '"' : '') . '>' . $anzeige . '</td>';
        };
        foreach ((array) $posts as $po) {
            $id = (int) $po->ID; $m = $alle[$id] ?? null; $url = (string) get_permalink($id);
            $alt = $m && strtotime((string) ($po->post_modified_gmt ?? '') . ' UTC') > (int) $m['ts'];
            $neu = !$m || $alt;
            if ($neu) { $offen++; }
            $titel = '<a href="' . esc_url($url) . '" target="_blank" rel="noopener">' . esc_html((string) get_the_title($id)) . '</a>';
            $attr = ' data-id="' . $id . '" data-u="' . esc_url($url) . '"' . ($neu ? ' data-neu="1"' : '');
            $stand = ($m ? esc_html(date_i18n('d.m.y', (int) $m['ts'])) . ($alt ? ' <small>(seitdem geändert)</small>' : '') : '–') . ' <button type="button" class="button button-small sab-wm-eins">messen</button>';
            $titel .= '<br><small><a href="' . esc_url($url . (strpos($url, '?') === false ? '?' : '&') . 'sab_flach=1') . '" target="_blank" rel="noopener">mit flachen Karten ansehen</a></small>';
            if (!$m) {
                $z[] = [-2, '<tr' . $attr . '>' . $zelle('Ampel', '', '–') . $zelle('Seite', '', $titel) . str_repeat('<td data-v="">–</td>', 8) . $zelle('gemessen', '', $stand) . '</tr>'];
                continue;
            }
            $hat = $m['l'] + $m['s'] > 0;
            $a = self::werbung_ampel((int) $m['a'], (int) $m['b'], (int) $m['f']); if ($hat) { $zahl[$a]++; }
            $max = max((int) $m['a'], (int) $m['b']);
            $je = $m['l'] > 0 ? (int) round($m['w'] / $m['l']) : '';
            $z[] = [$hat ? $max : -1, '<tr' . $attr . '>'
                . $zelle('Ampel', $max, $hat ? '<span style="color:' . $namen[$a][0] . ';font-weight:700;white-space:nowrap">● ' . $namen[$a][1] . '</span>' : '<span style="color:#666">ohne Werbung</span>')
                . $zelle('Seite', '', $titel)
                . $zelle('Links im Artikel', $m['l'], (string) (int) $m['l'])
                . $zelle('Links außerhalb', $m['s'], (string) (int) $m['s'])
                . $zelle('Produkte', $m['p'], (string) (int) $m['p'])
                . $zelle('Wörter je Link', $je, $je === '' ? '–' : (string) $je)
                . $zelle('Artikel Handy', $m['a'], (int) $m['a'] . ' %')
                . $zelle('Artikel Laptop', $m['b'], (int) $m['b'] . ' %')
                . $zelle('Ganze Seite Handy', $m['g'], (int) $m['g'] . ' %')
                . $zelle('Erster Bildschirm', $m['f'], (int) $m['f'] . ' %')
                . $zelle('gemessen', $m['ts'], $stand) . '</tr>'];
        }
        usort($z, fn($x, $y) => $y[0] <=> $x[0]);
        $h = '<h2>Werbeanteil je Seite</h2><p class="description">Wie viel Platz nehmen Amazon-Links samt Karten, Bildern und Widgets ein? Ziel: unter ' . SAB::WERBUNG_ZIEL . ' % der Artikelhöhe. <strong>Grün</strong> unter ' . SAB::WERBUNG_ZIEL . ' %, <strong>gelb</strong> ab ' . SAB::WERBUNG_ZIEL . ' %, <strong>rot</strong> ab ' . SAB::WERBUNG_ROT . ' % (es zählt der höhere Wert von Handy und Laptop, auch der erste Bildschirm). '
           . 'Gemessen wird in deinem Browser, so wie Besucher die Seite ohne Skripte sehen. Für Besucher ändert sich nichts. Die Werte sind eigene Näherungen, keine Zahlen von Google.</p>'
           . '<form method="post" style="background:#fff;border:1px solid #c3c4c7;padding:8px 12px;max-width:900px">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false)
           . '<input type="hidden" name="sab_tab" value="werbung"><input type="hidden" name="sab_form" value="flach">'
           . '<label style="margin-right:18px"><input type="checkbox" name="sab_btn_an" value="1"' . (get_option('sab_btn_test') === '1' ? ' checked' : '') . '> <strong>Button-Test</strong> (4 Farben im Tageswechsel: Grün/Orange, dezent/auffällig; vorher ansehen: <code>?sab_button=D</code>)</label>' . '<label style="margin-right:18px"><input type="checkbox" name="sab_kompakt_an" value="1"' . (get_option('sab_karten_kompakt') === '1' ? ' checked' : '') . '> <strong>Kleine Einzelkarten</strong> (ca. 130 px hoch, Vorschau: <code>?sab_kompakt=1</code>)</label>' . '<label><input type="checkbox" name="sab_flach_an" value="1"' . (get_option('sab_karten_flach') === '1' ? ' checked' : '') . '> <strong>Flache Karten für alle Besucher</strong> (Bild links, Text rechts)</label> <button class="button">Speichern</button>'
           . '<p class="description" style="margin:4px 0 0">Erst ansehen: unter jedem Seitentitel steht „mit flachen Karten ansehen“ (sieht nur ein Administrator). Nach dem Umschalten den Seiten-Cache leeren und neu messen.</p></form>'
           . '<p><strong style="color:#c5221f">● ' . $zahl['rot'] . ' rot</strong> &nbsp; <strong style="color:#e8a200">● ' . $zahl['gelb'] . ' gelb</strong> &nbsp; <strong style="color:#1e8e3e">● ' . $zahl['gruen'] . ' grün</strong> &nbsp; ' . $offen . ' noch nicht oder nicht mehr aktuell gemessen</p>'
           . '<p><button type="button" class="button button-primary" id="sab-wm-neu">Neue und geänderte messen (' . $offen . ')</button> <button type="button" class="button" id="sab-wm-alle">Alle messen</button> <button type="button" class="button" id="sab-wm-stop" hidden>Anhalten</button> <span id="sab-wm-stand" role="status"></span></p>'
           . '<table class="widefat striped sab-sort2" id="sab-wm"><thead><tr><th>Ampel</th><th>Seite</th><th>Links im Artikel</th><th>Links außerhalb</th><th>Produkte</th><th>Wörter je Link</th><th>Artikel Handy</th><th>Artikel Laptop</th><th>Ganze Seite Handy</th><th>Erster Bildschirm</th><th>gemessen</th></tr></thead><tbody>'
           . implode('', array_column($z, 1)) . '</tbody></table>';
        $cfg = ['ajax' => admin_url('admin-ajax.php'), 'n' => wp_create_nonce('sab_werbung')];
        return $h . '<script>window.sabWM=' . wp_json_encode($cfg) . ';' . SAB::WERBUNG_JS . '</script>' . self::tabellenhilfe();
    }

    /** Eigener Punkt "1AB Affiliate Help" in der Seitenleiste des Backends, mit einem Untermenü je Reiter. */
    public static function menue(): void {
        add_menu_page(SAB::NAME, SAB::NAME, 'manage_options', 'sab', [__CLASS__, 'seite'], 'dashicons-cart', 58);
        foreach (SAB::TABS as $k => $name) {
            // „Produkte und Ersatzlisten“ (Kurznamen, Austauschregeln) wird kaum noch gebraucht: nicht im Menü, nur über den Link unten im Austausch-Reiter
            add_submenu_page($k === 'produkte' ? null : 'sab', $name . ' - ' . SAB::NAME, $name, 'manage_options', $k === 'uebersicht' ? 'sab' : 'sab-' . $k, [__CLASS__, 'seite']);
        }
    }

    /** Der Endblock („sm-world“) eines Artikels: Anfang und Ende (ausgewogene div-Klammern) oder null. @return int[]|null */
    public static function endblock_von(string $c): ?array {
        if (!preg_match('#<div\b[^>]*class="[^"]*\bsm-world\b[^"]*"[^>]*>#i', $c, $m, PREG_OFFSET_CAPTURE)) { return null; }
        $s = (int) $m[0][1]; $tiefe = 0; $pos = $s;
        if (!preg_match_all('#<(/?)div\b[^>]*>#i', $c, $dm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE, $s)) { return null; }
        foreach ($dm as $x) {
            $tiefe += $x[1][0] === '/' ? -1 : 1; $pos = (int) $x[0][1] + strlen($x[0][0]);
            if ($tiefe === 0) { return [$s, $pos]; }
        }
        return [$s, strlen($c)];
    }

    /**
     * Zählt die Produktblöcke (nach Zahl der Produkte: 1, 2, 3, 4 und mehr) und die Endblock-Varianten in den übergebenen Artikeln.
     * @param array<int,array{id:int,title:string,content:string}> $posts
     * @return array{artikel:int,mit_end:int,bloecke:array,end:array}
     */
    public static function bloecke_aus_inhalten(array $posts): array {
        $out = ['artikel' => count($posts), 'mit_end' => 0, 'bloecke' => [1 => [], 2 => [], 3 => [], 4 => []], 'end' => []];
        foreach ($posts as $p) {
            $c = (string) $p['content']; $id = (int) $p['id'];
            if ($e = self::endblock_von($c)) {
                $eh = substr($c, $e[0], $e[1] - $e[0]); $as = self::entz_asins($eh); sort($as); $k = md5(implode(',', $as));
                $out['mit_end']++;
                if (!isset($out['end'][$k])) { $out['end'][$k] = ['n' => 0, 'asins' => $as, 'html' => mb_substr($eh, 0, 60000), 'posts' => []]; }
                $out['end'][$k]['n']++; $out['end'][$k]['posts'][$id] = (string) $p['title'];
                $c = substr($c, 0, $e[0]) . substr($c, $e[1]);
            }
            foreach (self::entz_einheiten($c) as $u) {
                $as = $u['asins']; sort($as); $n = max(1, count($as)); $g = min(4, $n); $k = implode(',', $as) . '#' . $n;
                if (!isset($out['bloecke'][$g][$k])) { $out['bloecke'][$g][$k] = ['n' => 0, 'asins' => $as, 'html' => mb_substr((string) $u['html'], 0, 6000), 'posts' => []]; }
                $out['bloecke'][$g][$k]['n']++; $out['bloecke'][$g][$k]['posts'][$id] = (string) $p['title'];
            }
        }
        foreach ($out['bloecke'] as $g => &$liste) { uasort($liste, fn($a, $b) => $b['n'] <=> $a['n']); } unset($liste);
        uasort($out['end'], fn($a, $b) => $b['n'] <=> $a['n']);
        return $out;
    }

    public static function bloecke_daten(): array {
        $c = get_transient('sab_bloecke_daten');
        if (is_array($c) && empty($_POST['sab_bloecke_neu'])) { return $c; }
        global $wpdb; $posts = [];
        if (isset($wpdb)) {
            foreach ((array) $wpdb->get_results("SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status='publish' AND post_type IN ('post','page') AND (post_content LIKE '%[amz\\_%' OR post_content LIKE '%[aawp%' OR post_content LIKE '%[amazon %' OR post_content LIKE '%amazon.%' OR post_content LIKE '%sm-world%')") as $r) { $posts[] = ['id' => (int) $r->ID, 'title' => (string) $r->post_title, 'content' => (string) $r->post_content]; }
        }
        $d = self::bloecke_aus_inhalten($posts); $d['ts'] = time();
        set_transient('sab_bloecke_daten', $d, 15 * MINUTE_IN_SECONDS);
        return $d;
    }

    public static function bloecke_artikel_links(array $posts, int $max = 12): string {
        $l = []; $i = 0;
        foreach ($posts as $id => $t) {
            if (++$i > $max) { $l[] = '… und ' . (count($posts) - $max) . ' weitere'; break; }
            $l[] = '<a href="' . esc_url((string) get_permalink((int) $id)) . '" target="_blank" rel="noopener">' . esc_html(mb_substr($t !== '' ? $t : 'Beitrag ' . $id, 0, 45)) . '</a> <small><a href="' . esc_url(admin_url('post.php?post=' . (int) $id . '&action=edit')) . '" target="_blank" rel="noopener">Bearbeiten</a></small>';
        }
        return implode(' · ', $l);
    }

    public static function bloecke_auswertung_html(): string {
        $d = self::bloecke_daten(); $namen = SAB::produkte(); $titel = [1 => 'Einerblöcke (ein Produkt)', 2 => 'Zweierblöcke (zwei Produkte nebeneinander)', 3 => 'Dreierblöcke', 4 => 'Viererblöcke und größer (werden beim Entzerren geteilt)'];
        $h = '<h2>Auswertung: Produktblöcke in den Artikeln</h2><form method="post" style="margin:0 0 8px">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="vorschau"><button class="button" name="sab_bloecke_neu" value="1">Neu berechnen</button> <span class="description">' . (int) $d['artikel'] . ' Artikel mit Produkten ausgewertet, Stand vor ' . max(0, (int) round((time() - (int) ($d['ts'] ?? time())) / 60)) . ' Min. Es wird nichts geändert.</span></form>';
        $h .= '<table class="widefat striped" style="max-width:760px"><thead><tr><th>Blockart</th><th>Blöcke gesamt</th><th>verschiedene Kombinationen</th><th>Artikel</th></tr></thead><tbody>';
        foreach ($d['bloecke'] as $g => $liste) {
            $ges = array_sum(array_column($liste, 'n')); $art = [];
            foreach ($liste as $b) { foreach ($b['posts'] as $id => $t) { $art[$id] = 1; } }
            $h .= '<tr><td>' . esc_html($titel[$g]) . '</td><td><strong>' . (int) $ges . '</strong></td><td>' . count($liste) . '</td><td>' . count($art) . '</td></tr>';
        }
        $h .= '<tr><td>Endblock („sm-world“)</td><td><strong>' . (int) $d['mit_end'] . '</strong></td><td>' . count($d['end']) . ' Varianten</td><td>' . (int) $d['mit_end'] . '</td></tr></tbody></table>';
        foreach ($d['bloecke'] as $g => $liste) {
            if (!$liste) { continue; }
            $h .= '<details style="margin:12px 0"' . ($g >= 3 ? ' open' : '') . '><summary><strong>' . esc_html($titel[$g]) . '</strong>: ' . count($liste) . ' Kombinationen (die häufigsten zuerst, höchstens 30)</summary>';
            $i = 0;
            foreach ($liste as $b) {
                if (++$i > 30) { break; }
                $pn = []; foreach ($b['asins'] as $a) { $pn[] = esc_html(($namen[$a] ?? '') ?: $a); }
                $h .= '<div style="border:1px solid #dcdcde;border-radius:6px;background:#fff;padding:8px 10px;margin:8px 0;max-width:1100px"><p style="margin:0 0 6px"><strong>' . (int) $b['n'] . '×</strong> in ' . count($b['posts']) . ' Artikel(n) · ' . implode(' + ', $pn ?: ['(ohne erkennbare ASIN)']) . '</p>'
                    . '<div style="max-height:240px;overflow:auto;border:1px dashed #ccd0d4;padding:6px;margin:0 0 6px">' . do_shortcode(wpautop((string) $b['html'])) . '</div>'
                    . '<p style="margin:0;font-size:12px">' . self::bloecke_artikel_links($b['posts']) . '</p></div>';
            }
            $h .= '</details>';
        }
        $h .= '<h3>Endblock-Varianten</h3>';
        if (!$d['end']) { $h .= '<p>Kein Artikel hat einen Endblock („sm-world“).</p>'; }
        $i = 0;
        foreach ($d['end'] as $b) {
            if (++$i > 12) { break; }
            $pn = []; foreach ($b['asins'] as $a) { $pn[] = esc_html(($namen[$a] ?? '') ?: $a); }
            $h .= '<div style="border:1px solid #dcdcde;border-radius:6px;background:#fff;padding:8px 10px;margin:8px 0;max-width:1100px"><p style="margin:0 0 6px"><strong>Variante ' . $i . ':</strong> ' . (int) $b['n'] . ' Artikel · ' . count($b['asins']) . ' Produkte: ' . implode(', ', $pn) . '</p>'
                . '<details><summary>Endblock so ansehen, wie er vorkommt</summary><div style="max-height:420px;overflow:auto;border:1px dashed #ccd0d4;padding:6px;margin:6px 0">' . do_shortcode((string) $b['html']) . '</div></details>'
                . '<p style="margin:6px 0 0;font-size:12px">' . self::bloecke_artikel_links($b['posts']) . '</p></div>';
        }
        return $h;
    }

    /** Vorschau mit echten Daten: jeder Slot und jedes Produkt als Karte und als Bild, so wie die Besucher es sehen. */
    public static function vorschau_html(): string {
        $h = '<p>So sehen Besucher die Karten (echte Bilder und Texte aus dem Zwischenspeicher). Läuft ein A/B-Test, zeigt die Vorschau die Variante, die dieser Seite zugeteilt wäre.</p>';
        if (get_option('sab_karten_css') !== '0') { $h .= '<style>' . SAB::KARTEN_CSS . '</style>'; }
        $h .= self::bloecke_auswertung_html();
        $land = SAB::land('');
        $slots = array_merge(SAB::slots(), SAB::tests());
        if ($slots) {
            $h .= '<h2>Slots</h2>';
            foreach (array_keys($slots) as $sn) { $h .= '<h3>' . esc_html($sn) . '</h3>' . SAB::sc_produkt(['slot' => (string) $sn, 'land' => $land], ''); }
        }
        $h .= '<h2>Einzelne Produkte</h2>';
        foreach (SAB::produkte() as $asin => $name) {
            $h .= '<h3>' . esc_html($name !== '' ? $name : $asin) . ' <small>' . esc_html($asin) . '</small></h3>'
                . SAB::sc_produkt(['asin' => (string) $asin, 'land' => $land], '')
                . '<p><small>Nur Bild:</small> ' . SAB::sc_bild(['asin' => (string) $asin, 'land' => $land, 'breite' => '120'], '') . '</p>';
        }
        return $h;
    }

    public static function laender_such_url(string $land, string $text): string {
        return 'https://www.amazon.' . $land . '/s?k=' . rawurlencode(trim(preg_replace('/\s+/u', ' ', str_replace('|', ' ', $text))));
    }

    /** Eine Zeile je Vorschlag: UK-ASIN | Land | ASIN | Titel | Sterne | Anzahl | Prime (ja/nein) | Lieferung | Preis | Hinweis (Bauart/Material). Neue Vorschläge warten auf die Freigabe, nichts wirkt vorher. */
    public static function laender_import(string $text): string {
        $v = (array) get_option('sab_laender_vorschlag', []); $n = 0; $skip = 0;
        foreach (preg_split('/\R/', $text) as $z) {
            $t = array_map('trim', explode('|', $z)); if (count($t) < 3) { continue; }
            $uk = SAB::asin($t[0]); $land = SAB::land_schluessel($t[1]); $a = self::asin_aus_text($t[2]);
            if (strlen($uk) !== 10 || strlen($a) !== 10 || !isset(SAB::LAND_ZIELE[$land]) || $a === $uk) { $skip++; continue; }
            foreach ((array) ($v[$uk][$land] ?? []) as $e) { if (($e['asin'] ?? '') === $a) { continue 2; } }
            $v[$uk][$land][] = ['asin' => $a, 'titel' => mb_substr($t[3] ?? '', 0, 140), 'sterne' => $t[4] ?? '', 'anzahl' => $t[5] ?? '', 'prime' => strtolower($t[6] ?? ''), 'liefer' => mb_substr($t[7] ?? '', 0, 60), 'preis' => mb_substr($t[8] ?? '', 0, 30), 'hinweis' => mb_substr($t[9] ?? '', 0, 200), 'ts' => time()];
            $n++;
        }
        update_option('sab_laender_vorschlag', $v, false);
        return $n . ' Vorschläge aufgenommen (warten auf Freigabe)' . ($skip ? ', ' . $skip . ' Zeilen übersprungen (Format oder Land unbekannt)' : '') . '.';
    }

    public static function laender_speichern(): string {
        $uk = SAB::asin((string) ($_POST['sab_uk'] ?? '')); $land = SAB::land_schluessel((string) ($_POST['sab_land'] ?? ''));
        $akt = (string) wp_unslash($_POST['sab_la'] ?? '');
        if (strlen($uk) !== 10 || !isset(SAB::LAND_ZIELE[$land])) { return 'Eintrag nicht gefunden.'; }
        $map = (array) get_option('sab_laender_map', []); $v = (array) get_option('sab_laender_vorschlag', []);
        if (strpos($akt, 'ok|') === 0 || strpos($akt, 'ab|') === 0) {
            $a = SAB::asin(substr($akt, 3)); $rest = []; $gew = null;
            foreach ((array) ($v[$uk][$land] ?? []) as $e) { if (($e['asin'] ?? '') === $a) { $gew = $e; } else { $rest[] = $e; } }
            $v[$uk][$land] = $rest; if (!$rest) { unset($v[$uk][$land]); } if (empty($v[$uk])) { unset($v[$uk]); }
            update_option('sab_laender_vorschlag', $v, false);
            if (strpos($akt, 'ok|') === 0 && $gew) { $map[$uk][$land] = $gew; update_option('sab_laender_map', $map, false); return $land . ': ' . $a . ' freigegeben. Besucher von dort bekommen diesen Link (wenn die Länder-Umschaltung an ist).'; }
            return 'Vorschlag abgelehnt.';
        }
        if ($akt === 'weg') { unset($map[$uk][$land]); if (empty($map[$uk])) { unset($map[$uk]); } update_option('sab_laender_map', $map, false); return 'Zuordnung für ' . $land . ' entfernt: dort gibt es jetzt nur die Suche.'; }
        if ($akt === 'eigen') {
            $a = self::asin_aus_text((string) wp_unslash($_POST['sab_eigen'] ?? ''));
            if (strlen($a) !== 10) { return 'Keine gültige ASIN oder kein Amazon-Produktlink erkannt (Kurzlinks wie amzn.to enthalten keine ASIN).'; }
            $map[$uk][$land] = ['asin' => $a, 'titel' => '', 'sterne' => '', 'anzahl' => '', 'prime' => '', 'liefer' => '', 'preis' => '', 'ts' => time(), 'eigen' => 1];
            update_option('sab_laender_map', $map, false);
            return $land . ': ' . $a . ' eingetragen und freigegeben. Bitte kurz bei Amazon ansehen, ob es passt.';
        }
        return '';
    }

    /** Wie oft jede ASIN in veröffentlichten Artikeln vorkommt (Stellen, nicht Artikel); 10 Minuten zwischengespeichert. @return array<string,int> */
    public static function haeufigkeiten(array $asins): array {
        $z = get_transient('sab_haeufigkeit');
        if (!is_array($z)) {
            $z = [];
            foreach (SAB::fundstellen(array_values(array_map('strval', $asins))) as $a => $posts) { $z[(string) $a] = array_sum(array_map(fn($f) => (int) ($f['n'] ?? 0), (array) $posts)); }
            set_transient('sab_haeufigkeit', $z, 10 * MINUTE_IN_SECONDS);
        }
        return $z;
    }

    public static function laender_zeile(string $uk, array $x, string $name, array $map, array $vor, array $sta = [], int $vorkommen = 0): string {
        $such = $name !== '' ? $name : (string) ($x['titel'] ?? '');
        $sc = isset($x['titel']) ? SAB::score(array_merge($x, ['trotz' => false]))[0] : null;
        $prime = isset($x['prime']) && $x['prime'] !== null ? ($x['prime'] ? 'Prime ja' : 'Prime nein') : 'Prime unbekannt';
        $st = isset($x['sterne']) && $x['sterne'] !== null ? str_replace('.', ',', (string) $x['sterne']) . ' ★ (' . (int) ($x['anzahl'] ?? 0) . ')' : '';
        $h = '<div style="border:1px solid #c3c4c7;border-radius:8px;background:#fff;padding:12px 14px;margin:0 0 14px;max-width:1150px"><div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">' . SAB::mini_bild($uk, $x)
           . '<div style="flex:1;min-width:220px"><strong>' . esc_html($such !== '' ? mb_substr($such, 0, 80) : $uk) . '</strong> <small>(Hauptstore)</small>' . ($vorkommen > 0 ? ' · <small><strong>' . $vorkommen . '×</strong> in Artikeln</small>' : '') . '<br><small><a href="' . esc_url('https://' . SAB::LAENDER[SAB::land('')][0] . '/dp/' . $uk) . '" target="_blank" rel="noopener"><code>' . esc_html($uk) . '</code></a>'
           . ($sc !== null ? ' · Score ' . (int) $sc : '') . ' · ' . esc_html($prime) . ($st !== '' ? ' · ' . esc_html($st) : '') . (!empty($x['preis']) ? ' · ' . esc_html((string) $x['preis']) : '') . '</small></div></div>'
           . '<div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:10px">';
        foreach (SAB::LAND_ZIELE as $land => $lname) {
            $m = $map[$land] ?? null; $vl = (array) ($vor[$land] ?? []); usort($vl, fn($p, $q) => self::laender_vorschlag_wert($q) <=> self::laender_vorschlag_wert($p));
            $h .= '<form method="post" style="flex:1 1 320px;min-width:280px;border:1px solid ' . (($sta[$land]['ok'] ?? null) === false && $m ? '#d63638' : ($m ? '#8fd19e' : '#dcdcde')) . ';border-radius:6px;padding:8px 10px;background:' . (($sta[$land]['ok'] ?? null) === false && $m ? '#fcf0f1' : ($m ? '#f3fbf5' : '#fafafa')) . '">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false)
               . '<input type="hidden" name="sab_tab" value="laender"><input type="hidden" name="sab_form" value="laender"><input type="hidden" name="sab_uk" value="' . esc_attr($uk) . '"><input type="hidden" name="sab_land" value="' . esc_attr($land) . '">'
               . '<strong>' . esc_html($lname) . '</strong>';
            if ($m) {
                $h .= '<div style="margin:4px 0"><span style="color:#1a7f37;font-weight:600">freigegeben:</span> <a href="' . esc_url('https://www.amazon.' . $land . '/dp/' . $m['asin']) . '" target="_blank" rel="noopener"><code>' . esc_html($m['asin']) . '</code> ansehen ↗</a>'
                   . self::laender_details($m) . self::laender_status_text((array) ($sta[$land] ?? []), (string) $m['asin']) . '<br><button class="button button-small" name="sab_la" value="weg">entfernen</button></div>';
            } else { $h .= '<div style="margin:4px 0;color:#8a5a00">noch keine ASIN: Besucher bekommen nur die Suche in diesem Land.</div>'; }
            foreach ($vl as $e) {
                $h .= '<div style="margin:6px 0;padding:6px;background:#fff8e1;border-radius:4px"><small>Vorschlag:</small> <a href="' . esc_url('https://www.amazon.' . $land . '/dp/' . $e['asin']) . '" target="_blank" rel="noopener"><code>' . esc_html($e['asin']) . '</code> ansehen ↗</a>'
                   . (($e['titel'] ?? '') !== '' ? '<br><small>' . esc_html($e['titel']) . '</small>' : '') . self::laender_details($e)
                   . '<br><button class="button button-small button-primary" name="sab_la" value="ok|' . esc_attr($e['asin']) . '">✓ freigeben</button> <button class="button button-small" name="sab_la" value="ab|' . esc_attr($e['asin']) . '">✗ ablehnen</button></div>';
            }
            $h .= '<p style="margin:6px 0"><a class="button button-small" href="' . esc_url(self::laender_such_url($land, $such)) . '" target="_blank" rel="noopener">Nach UK-Titel suchen ↗</a></p>'
               . '<p style="margin:4px 0"><input type="text" name="sab_eigen" placeholder="Eigene ASIN oder Amazon-Link" style="width:100%"> <button class="button button-small" name="sab_la" value="eigen">übernehmen</button></p></form>';
        }
        return $h . '</div></div>';
    }

    public static function laender_details(array $e): string {
        $t = [];
        if (($e['sterne'] ?? '') !== '') { $t[] = esc_html(($e['sterne']) . ' ★' . (($e['anzahl'] ?? '') !== '' ? ' (' . $e['anzahl'] . ')' : '')); }
        if (($e['prime'] ?? '') !== '') { $t[] = in_array($e['prime'], ['ja', 'yes', '1'], true) ? 'Prime ja' : 'Prime ' . esc_html($e['prime']); }
        if (($e['liefer'] ?? '') !== '') { $t[] = esc_html($e['liefer']); }
        if (($e['preis'] ?? '') !== '') { $t[] = esc_html($e['preis']); }
        $h = $t ? ' <small>· ' . implode(' · ', $t) . '</small>' : '';
        if (($e['hinweis'] ?? '') !== '') { $h .= '<br><small style="color:#50575e">Bauart/Material: ' . esc_html($e['hinweis']) . '</small>'; }
        $w = self::laender_warnungen($e);
        if ($w) { $h .= '<br><small style="color:#b32d2e">⚠ ' . esc_html(implode(' · ', $w)) . '</small>'; }
        return $h;
    }

    /** Regeln von Shogen als Hinweise (keine Sperre): ab ca. 4 Sternen, ab ca. 30 Bewertungen, Prime/schnelle Lieferung, nichts Tötendes, kein Kieselgur/Eierschalen. */
    public static function laender_warnungen(array $e): array {
        $w = []; $st = (float) str_replace(',', '.', (string) ($e['sterne'] ?? '')); $n = (int) preg_replace('/\D/', '', (string) ($e['anzahl'] ?? ''));
        if (($e['sterne'] ?? '') !== '' && $st < 4.0) { $w[] = 'unter 4 Sterne'; }
        if (($e['anzahl'] ?? '') !== '' && $n < 30) { $w[] = 'unter 30 Bewertungen (ok, wenn sehr gut)'; }
        if (($e['prime'] ?? '') !== '' && !in_array(strtolower((string) $e['prime']), ['ja', 'yes', '1'], true)) { $w[] = 'kein Prime'; }
        if (preg_match('/schneckenkorn|gift|falle|k[öo]der|kieselgur|diatom|eierschal|egg\s?shell|pellet|poison|killer|\btrap|\bbait/iu', (string) ($e['titel'] ?? '') . ' ' . (string) ($e['hinweis'] ?? ''))) { $w[] = 'tötend/wirkungslos laut Regeln? bitte prüfen'; }
        return $w;
    }

    /** Reihenfolge der Vorschläge: Prime, Sterne, Anzahl der Bewertungen (beste zuerst). */
    public static function laender_vorschlag_wert(array $e): float {
        $st = (float) str_replace(',', '.', (string) ($e['sterne'] ?? '')); $n = (int) preg_replace('/\D/', '', (string) ($e['anzahl'] ?? ''));
        return (in_array(strtolower((string) ($e['prime'] ?? '')), ['ja', 'yes', '1'], true) ? 100 : 0) + $st * 10 + min(30, $n) / 10 - 5 * count(self::laender_warnungen($e));
    }

    /** Stand der Prüfung einer freigegebenen Länder-ASIN (Zeile im Länder-Kasten). */
    public static function laender_status_text(array $s, string $asin): string {
        if (empty($s) || ($s['asin'] ?? '') !== $asin) { return '<br><small style="color:#646970">noch nicht geprüft (täglicher Lauf oder „Länder jetzt prüfen“)</small>'; }
        $d = esc_html(wp_date('d.m. H:i', (int) ($s['ts'] ?? 0)));
        if (($s['ok'] ?? null) === true) { return '<br><small style="color:#1a7f37">✓ bei Amazon geprüft (' . $d . '): kaufbar, Bild da</small>'; }
        if (($s['ok'] ?? null) === false) { return '<br><small style="color:#b32d2e;font-weight:600">⚠ Ausfall (' . $d . '): ' . esc_html((string) ($s['grund'] ?? '')) . '</small>'; }
        return '<br><small style="color:#8a5a00">' . esc_html((string) ($s['grund'] ?? 'nicht geprüft')) . ' (' . $d . ')</small>';
    }

    /** Anzahl und Liste der Länder-ASINs mit Ausfall: [[uk, land, asin, grund, ts], …]. */
    public static function laender_probleme(): array {
        $map = (array) get_option('sab_laender_map', []); $st = (array) get_option('sab_laender_status', []); $o = [];
        foreach ($map as $uk => $ls) { foreach ((array) $ls as $land => $e) {
            $s = (array) ($st[$uk][$land] ?? []);
            if (($s['ok'] ?? null) === false && ($s['asin'] ?? '') === ($e['asin'] ?? '#')) { $o[] = [(string) $uk, (string) $land, (string) $e['asin'], (string) ($s['grund'] ?? ''), (int) ($s['ts'] ?? 0)]; }
        } }
        return $o;
    }

    public static function laender_probleme_html(): string {
        $p = self::laender_probleme(); if (!$p) { return ''; }
        $nm = SAB::produkte(); $h = '<div class="notice notice-error inline"><p><strong>Länder-ASINs mit Ausfall (' . count($p) . '):</strong> Besucher aus diesem Land bekommen weiter den Link, solange Amazon die ASIN noch kennt; bitte im Reiter „Länder“ eine neue ASIN eintragen.</p><ul>';
        foreach ($p as [$uk, $land, $a, $g, $ts]) { $h .= '<li>' . esc_html(($nm[$uk] ?? '') ?: $uk) . ' (<code>' . esc_html($uk) . '</code>) · amazon.' . esc_html($land) . ' <a href="' . esc_url('https://www.amazon.' . $land . '/dp/' . $a) . '" target="_blank" rel="noopener"><code>' . esc_html($a) . '</code> ↗</a>: ' . esc_html($g) . '</li>'; }
        return $h . '</ul></div>';
    }

    /** Gespeicherte Länder-Daten auf die erwartete Form bringen (Land => Eintrag bzw. Liste von Einträgen mit ASIN); alles andere wird beim Anzeigen ignoriert statt abzustürzen. */
    public static function laender_bereinigen($d, bool $liste): array {
        $o = [];
        foreach ((array) $d as $uk => $ls) {
            if (!is_array($ls)) { continue; }
            foreach ($ls as $l => $e) {
                if (!is_array($e) || !isset(SAB::LAND_ZIELE[$l])) { continue; }
                $es = isset($e['asin']) ? [$e] : $e; $ok = [];
                foreach ($es as $x) { if (is_array($x) && !empty($x['asin']) && is_string($x['asin'])) { $ok[] = $x; } }
                if (!$ok) { continue; }
                $o[(string) $uk][$l] = $liste ? $ok : $ok[0];
            }
        }
        return $o;
    }

    public static function laender_html(): string {
        $map = self::laender_bereinigen(get_option('sab_laender_map', []), false); $vor = self::laender_bereinigen(get_option('sab_laender_vorschlag', []), true);
        $land = SAB::land(''); $d = SAB::uebersicht_daten($land, false); $items = (array) ($d['items'] ?? []); $namen = SAB::produkte();
        $h = '<h2>Länder: eigene Produkte für Besucher aus anderen Ländern</h2><p class="description">Bild, Titel und Preis kommen immer vom Hauptstore (' . esc_html(SAB::LAENDER[$land][0]) . '). Wer aus den USA, Kanada oder Australien/Neuseeland kommt, wird beim Klick zur freigegebenen ASIN in seinem Land geleitet, ohne ASIN zur Suche dort. Das Land erkennt der Browser aus Sprache und Zeitzone, ohne IP.</p>';
        if (get_option('sab_geo') !== '1') { $h .= '<div class="notice notice-warning inline"><p>Die Länder-Umschaltung ist aus (Einstellungen). Zuordnungen wirken erst, wenn sie an ist.</p></div>'; }
        $n_vor = 0; foreach ($vor as $l) { foreach ($l as $es) { $n_vor += count($es); } }
        $h .= '<p><strong>' . count($map) . '</strong> Produkte mit Zuordnung · <strong>' . $n_vor . '</strong> Vorschläge warten auf Freigabe</p>';
        $q = isset($_GET['q']) ? trim(sanitize_text_field(wp_unslash($_GET['q']))) : '';
        $h .= '<form method="get" style="margin:0 0 12px"><input type="hidden" name="page" value="sab-laender"><input type="search" name="q" value="' . esc_attr($q) . '" placeholder="Produkt suchen (Name oder ASIN)" style="min-width:260px"> <button class="button">Suchen</button></form>';
        $liste = []; $hf = self::haeufigkeiten(array_map('strval', SAB::alle_asins()));
        foreach (SAB::alle_asins() as $a) {
            $a = (string) $a; if (!isset($items[$a])) { continue; }
            $nm = (string) ($namen[$a] ?? '') ?: SAB::kurzname_aus_titel((string) ($items[$a]['titel'] ?? ''));
            if ($q !== '' && stripos($nm . ' ' . $a . ' ' . (string) ($items[$a]['titel'] ?? ''), $q) === false) { continue; }
            $liste[] = [$a, $nm, (int) isset($vor[$a]) * 2 + (int) isset($map[$a]), (int) ($hf[$a] ?? 0)];
        }
        $sta = (array) get_option('sab_laender_status', []);
        // Erledigt = in allen drei Ländern freigegeben und kein Ausfall gemeldet: nach unten, aufklappbar
        $offen = []; $fertig = [];
        foreach ($liste as $r) {
            $m_ = (array) ($map[$r[0]] ?? []); $ok_ = true;
            foreach (SAB::LAND_ZIELE as $l_ => $ln_) { if (empty($m_[$l_]['asin']) || (($sta[$r[0]][$l_]['ok'] ?? null) === false)) { $ok_ = false; } }
            if ($ok_) { $fertig[] = $r; } else { $offen[] = $r; }
        }
        // zuerst Ausfälle, dann offene Vorschläge, dann Rest (nach Name)
        usort($offen, function ($x, $y) use ($sta) { $px = (int) !empty(array_filter((array) ($sta[$x[0]] ?? []), fn($z) => ($z['ok'] ?? null) === false)); $py = (int) !empty(array_filter((array) ($sta[$y[0]] ?? []), fn($z) => ($z['ok'] ?? null) === false)); return [$py, $y[3], $y[2], $x[1]] <=> [$px, $x[3], $x[2], $y[1]]; });   // zuerst Ausfälle, dann nach Häufigkeit in Artikeln (häufigste zuerst), dann Vorschläge, dann Name
        usort($fertig, fn($x, $y) => [$y[3], $x[1]] <=> [$x[3], $y[1]]);
        $h .= self::laender_probleme_html();
        $h .= '<form method="post" style="margin:0 0 12px">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="laender"><input type="hidden" name="sab_form" value="laender_pruefen"><button class="button">Länder jetzt prüfen</button> <span class="description">Fragt die freigegebenen ASINs bei Amazon ab (Produkt bekannt, kaufbar, Bild da). Gespeichert wird nur das Ergebnis, kein Bild. Läuft auch im täglichen Lauf.</span></form>';
        if (!$offen && $fertig) { $h .= '<p><strong>Alles erledigt:</strong> alle Produkte haben in allen drei Ländern eine ASIN.</p>'; }
        foreach (array_slice($offen, 0, 30) as [$a, $nm]) { $h .= self::laender_zeile($a, (array) $items[$a], $nm, (array) ($map[$a] ?? []), (array) ($vor[$a] ?? []), (array) ($sta[$a] ?? []), (int) ($hf[$a] ?? 0)); }
        if (count($offen) > 30) { $h .= '<p class="description">… und ' . (count($offen) - 30) . ' weitere offene: oben nach Name oder ASIN suchen.</p>'; }
        if ($fertig) {
            $h .= '<details style="margin:1.5em 0"><summary style="cursor:pointer;font-weight:600">Erledigt (' . count($fertig) . '): in USA, Kanada und Australien freigegeben</summary><div style="margin-top:12px">';
            foreach (array_slice($fertig, 0, 60) as [$a, $nm]) { $h .= self::laender_zeile($a, (array) $items[$a], $nm, (array) ($map[$a] ?? []), (array) ($vor[$a] ?? []), (array) ($sta[$a] ?? []), (int) ($hf[$a] ?? 0)); }
            if (count($fertig) > 60) { $h .= '<p class="description">… und ' . (count($fertig) - 60) . ' weitere: oben suchen.</p>'; }
            $h .= '</div></details>';
        }
        $h .= '<h3 style="margin-top:2em">Vorschläge einer Mac/PC-Sitzung einfügen</h3><form method="post">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="laender"><input type="hidden" name="sab_form" value="laender_import">'
            . '<p class="description">Eine Zeile je Vorschlag: <code>UK-ASIN | Land (com, ca oder com.au) | ASIN im Land | Titel | Sterne | Anzahl Bewertungen | Prime (ja/nein) | Lieferung | Preis | Hinweis (Bauart, Material, Größe)</code>. Die letzten Felder dürfen leer sein. Vorschläge wirken erst nach deiner Freigabe oben.</p>'
            . '<textarea name="sab_la_text" rows="5" class="large-text code"></textarea><p><button class="button">Vorschläge aufnehmen</button></p></form>';
        return $h;
    }

    /** Eingabefelder: je Shop eine Partner-ID (statt Textzeilen, die man falsch schreiben kann). */
    public static function partner_felder_html(): string {
        $t = SAB::tags(); $h = '<table>';
        foreach (SAB::PARTNER_SHOPS as $k => $n) { $h .= '<tr><td style="padding:2px 10px 2px 0">' . esc_html($n) . '</td><td><input type="text" name="sab_tag_f[' . esc_attr($k) . ']" class="regular-text code" value="' . esc_attr((string) ($t[$k] ?? '')) . '" placeholder="z. B. meinname-21"></td></tr>'; }
        return $h . '</table>';
    }

    public static function land_auswahl_html(): string {
        $akt = SAB::standardland_roh(); $h = '<select name="sab_default_land">';
        foreach (SAB::LAENDER as $k => $v) { $h .= '<option value="' . esc_attr($k) . '"' . ($k === $akt ? ' selected' : '') . '>' . esc_html($v[0]) . '</option>'; }
        return $h . '</select>';
    }

    public static function seite(): void {
        if (!current_user_can('manage_options')) { return; }
        $tabs = SAB::TABS;
        $seite = sanitize_key((string) ($_GET['page'] ?? ''));
        $tab = sanitize_key((string) ($_POST['sab_tab'] ?? ($_GET['tab'] ?? (strpos($seite, 'sab-') === 0 ? substr($seite, 4) : 'uebersicht'))));
        if ($tab === 'ausfaelle') { $tab = 'problem'; }   // beide Reiter sind zusammengelegt
        if (!isset($tabs[$tab])) { $tab = 'uebersicht'; }

        $meldung = '';
        $update_knopf = '';
        if (!empty($_GET['sab_update_jetzt']) && wp_verify_nonce((string) ($_GET['_wpnonce'] ?? ''), 'sab_update_jetzt')) {
            $nv = SAB::update_nachsehen(true);
            $meldung = $nv !== '' ? 'Neue Version ' . $nv . ' gefunden: sie steht jetzt unter Plugins zum Aktualisieren bereit.' : 'Kein Update gefunden: Installiert ist die neueste Version (' . SAB::VERSION . ').';
            if ($nv !== '') { $pk = plugin_basename(SAB_PLUGIN_DATEI); $update_knopf = ' <a class="button button-primary" href="' . esc_url(wp_nonce_url(self_admin_url('update.php?action=upgrade-plugin&plugin=' . rawurlencode($pk)), 'upgrade-plugin_' . $pk)) . '">Jetzt updaten</a> <a class="button" href="' . esc_url(admin_url('plugins.php')) . '">Zur Plugin-Seite</a>'; }
        }
        if (!empty($_POST['sab_form']) && check_admin_referer('sab_speichern')) {
            $form = sanitize_key((string) $_POST['sab_form']);
            if (!empty($_POST['sab_hinweis'])) { self::hinweis_setzen(); }   // Erklärung aus-/einblenden (Knopf im Formular des Reiters)
            if ($form === 'flach') {
                update_option('sab_karten_flach', !empty($_POST['sab_flach_an']) ? '1' : '0');
                update_option('sab_karten_kompakt', !empty($_POST['sab_kompakt_an']) ? '1' : '0');
                update_option('sab_btn_test', !empty($_POST['sab_btn_an']) ? '1' : '0');
                $meldung = !empty($_POST['sab_flach_an']) ? 'Flache Karten sind an. Bitte den Seiten-Cache leeren.' : 'Flache Karten sind aus. Bitte den Seiten-Cache leeren.';
            } elseif ($form === 'kontrolle_zurueck') {
                $kid = (string) ($_POST['sab_id'] ?? ''); $kk = (array) get_option('sab_kontrolle', []); $e = $kk[$kid] ?? null;
                if (!$e) { $meldung = 'Eintrag nicht gefunden.'; }
                elseif (($e['art'] ?? '') === 'stelle') {   // Tausch an einer Stelle im Frontend: Sicherung des Artikels
                    $pid = (int) ($e['pid'] ?? 0); $b = (array) get_post_meta($pid, '_sab_stelle_backup', true); $post = get_post($pid); $l = end($b);
                    if (!$post || !$l) { $meldung = 'Keine Sicherung gefunden. Bitte im Artikel unter „Versionen“ die Version vor dem Tausch laden.'; }
                    elseif (md5((string) $post->post_content) !== ($l['hash'] ?? '')) { $meldung = 'Der Artikel wurde seitdem geändert; Rückgängig ist zu riskant. Bitte im Artikel unter „Versionen“ die Version vor dem Tausch laden.'; }
                    else { wp_update_post(['ID' => $pid, 'post_content' => wp_slash((string) $l['vorher'])]); array_pop($b); update_post_meta($pid, '_sab_stelle_backup', wp_slash($b)); unset($kk[$kid]); update_option('sab_kontrolle', $kk, false); $meldung = 'Rückgängig gemacht: ' . $e['alt'] . ' steht wieder im Artikel.'; }
                } else {
                    [$ok, $skip] = self::tausch_zurueck($kid);
                    if ($ok > 0) { unset($kk[$kid]); update_option('sab_kontrolle', $kk, false); }
                    $meldung = $ok > 0 ? 'Rückgängig gemacht in ' . $ok . ' Artikel(n)' . ($skip ? ', ' . $skip . ' übersprungen, weil sie seitdem von Hand geändert wurden (dort bitte unter „Versionen“ zurückgehen).' : '.') : 'Nichts zurückgesetzt: ' . ($skip ? 'die Artikel wurden seitdem geändert (bitte unter „Versionen“ die Version vor dem Tausch laden).' : 'keine Sicherung gefunden.');
                }
            } elseif ($form === 'etikett') {
                $meldung = self::etikett_speichern();
            } elseif ($form === 'bewegung') {
                $meldung = self::bewegung_speichern();
            } elseif ($form === 'kartendesign') {
                $meldung = self::kd_speichern();
            } elseif (strpos((string) $form, 'rn_') === 0) {
                $meldung = self::rn_speichern((string) $form);
            } elseif ($form === 'laender') {
                $meldung = self::laender_speichern();
            } elseif ($form === 'laender_pruefen') {
                $nn_ = SAB::laender_pruefen(60); $pp_ = count(self::laender_probleme());
                $meldung = 'Länder-ASINs geprüft: ' . ($pp_ ? $pp_ . ' mit Ausfall (unten rot markiert)' : 'kein Ausfall') . ($nn_ ? ', davon neu: ' . count($nn_) : '') . '.';
            } elseif ($form === 'laender_import') {
                $meldung = self::laender_import((string) wp_unslash($_POST['sab_la_text'] ?? ''));
            } elseif ($form === 'kontrolle_ok') {
                $kk = (array) get_option('sab_kontrolle', []); unset($kk[(string) ($_POST['sab_id'] ?? '')]); update_option('sab_kontrolle', $kk, false); $meldung = 'Kontrolle bestätigt.';
            } elseif ($form === 'produkte') {
                update_option('sab_produkte', sanitize_textarea_field(wp_unslash($_POST['sab_produkte'] ?? '')), false);
                update_option('sab_slots', sanitize_textarea_field(wp_unslash($_POST['sab_slots'] ?? '')), false);
                update_option('sab_tausch', sanitize_textarea_field(wp_unslash($_POST['sab_tausch'] ?? '')), false);
                delete_transient('sab_alle_asins');
                $meldung = 'Gespeichert.';
            } elseif ($form === 'ab') {
                $meldung = self::ab_speichern();
            } elseif ($form === 'tests') {
                update_option('sab_tests', sanitize_textarea_field(wp_unslash($_POST['sab_tests'] ?? '')), false);
                update_option('sab_bildtests', sanitize_textarea_field(wp_unslash($_POST['sab_bildtests'] ?? '')), false);
                $meldung = 'Gespeichert.';
            } elseif ($form === 'einstellungen') {
                update_option('sab_client_id', sanitize_text_field(wp_unslash($_POST['sab_client_id'] ?? '')), false);
                $geheim = sanitize_text_field(wp_unslash($_POST['sab_client_secret'] ?? ''));
                if ($geheim !== '') { update_option('sab_client_secret', $geheim, false); } // leer = unverändert
                if (isset($_POST['sab_tag_f']) && is_array($_POST['sab_tag_f'])) {   // ein Feld je Shop; andere, früher von Hand eingetragene Länder bleiben erhalten
                    $feld = []; foreach (SAB::PARTNER_SHOPS as $k_ => $n_) { $v_ = trim(sanitize_text_field(wp_unslash((string) ($_POST['sab_tag_f'][$k_] ?? ''))), " \t\"'"); if ($v_ !== '') { $feld[$k_] = $v_; } }
                    $zeilen_ = []; foreach (SAB::tags() as $k_ => $v_) { if (!isset(SAB::PARTNER_SHOPS[$k_])) { $zeilen_[] = $k_ . '=' . $v_; } }
                    foreach ($feld as $k_ => $v_) { $zeilen_[] = $k_ . '=' . $v_; }
                    update_option('sab_tags', implode("\n", $zeilen_), false);
                } else { update_option('sab_tags', sanitize_textarea_field(wp_unslash($_POST['sab_tags'] ?? '')), false); }
                update_option('sab_tags_extra', sanitize_textarea_field(wp_unslash($_POST['sab_tags_extra'] ?? '')), false);
                update_option('sab_ebay_ids', sanitize_textarea_field(wp_unslash($_POST['sab_ebay_ids'] ?? '')), false);
                $dl_ = SAB::land_schluessel(sanitize_text_field(wp_unslash($_POST['sab_default_land'] ?? 'de'))); update_option('sab_default_land', isset(SAB::LAENDER[$dl_]) ? $dl_ : 'de', false);
                update_option('sab_geo', !empty($_POST['sab_geo']) ? '1' : '0', false);
                update_option('sab_geo_angem', !empty($_POST['sab_geo_angem']) ? '1' : '0', false);
                update_option('sab_hinweis_auto', !empty($_POST['sab_hinweis_auto']) ? '1' : '0', false);
                update_option('sab_karten_css', !empty($_POST['sab_karten_css']) ? '1' : '0', false);
                if (isset($_POST['sab_eigenbilder'])) { update_option('sab_eigenbilder', sanitize_textarea_field(wp_unslash($_POST['sab_eigenbilder'])), false); }
                update_option('sab_heimat_liste', sanitize_textarea_field(wp_unslash($_POST['sab_heimat_liste'] ?? '')), false);
                update_option('sab_generische_linktexte', sanitize_textarea_field(wp_unslash($_POST['sab_generische_linktexte'] ?? '')), false);
                update_option('sab_weg_umbauen', !empty($_POST['sab_weg_umbauen']) ? '1' : '0', false);
                update_option('sab_strikt', !empty($_POST['sab_strikt']) ? '1' : '0', false);
                update_option('sab_preis_test', !empty($_POST['sab_preis_test']) ? '1' : '0', false);
                update_option('sab_btn_a', sanitize_text_field(wp_unslash($_POST['sab_btn_a'] ?? '')), false);
                update_option('sab_btn_b', sanitize_text_field(wp_unslash($_POST['sab_btn_b'] ?? '')), false);
                update_option('sab_mail_an', sanitize_email(wp_unslash($_POST['sab_mail_an'] ?? '')), false);
                update_option('sab_update_mail', !empty($_POST['sab_update_mail']) ? '1' : '0', false);
                update_option('sab_amz_seiten', sanitize_textarea_field(wp_unslash($_POST['sab_amz_seiten'] ?? '')), false);
                update_option('sab_hinweis_text', sanitize_text_field(wp_unslash($_POST['sab_hinweis_text'] ?? '')), false);
                delete_transient('sab_token_' . md5(SAB::LAENDER['de'][1]));
                delete_transient('sab_token_' . md5(SAB::LAENDER['com'][1]));
                $meldung = 'Gespeichert.';
            } elseif ($form === 'tausch_neu') {
                $regeln = SAB::tausch_regeln(); $neu = []; $fehler = [];
                $eingabe = (array) ($_POST['sab_neu_asin'] ?? []);
                foreach ((array) ($_POST['sab_empf'] ?? []) as $alt => $nw) { if (trim((string) ($eingabe[$alt] ?? '')) === '') { $eingabe[$alt] = $nw; } }   // angekreuzte Empfehlung, wenn nichts selbst eingetragen
                foreach ($eingabe as $alt => $nw) {
                    $alt = SAB::asin((string) $alt); $nw = SAB::asin((string) $nw);
                    if ($nw === '') { continue; }
                    if (strlen($nw) !== 10 || strlen($alt) !== 10 || $alt === $nw) { $fehler[] = $alt . ' → ' . $nw; continue; }
                    if ($dop = self::doppel_durch_tausch($alt, $nw)) { $fehler[] = $alt . ' → ' . $nw . ' (stünde doppelt in: ' . implode('; ', array_slice($dop, 0, 5)) . ')'; continue; }
                    $regeln[$alt] = $nw; $neu[] = $alt . ' => ' . $nw;
                }
                if ($neu) {
                    $zeilen = [];
                    foreach ($regeln as $a => $b) { $zeilen[] = $a . ' => ' . $b; }
                    update_option('sab_tausch', implode("\n", $zeilen), false);
                    delete_transient('sab_alle_asins');
                }
                $meldung = $neu ? count($neu) . ' Austausch-Regel(n) angelegt: ' . implode(', ', $neu) . '.' : 'Nichts eingetragen.';
                if ($fehler) { $meldung .= ' Nicht angelegt (ungültig oder Doppelung): ' . implode(', ', $fehler) . '.'; }
            } elseif ($form === 'tausch_fest') {
                $alt = SAB::asin((string) ($_POST['sab_alt'] ?? '')); $neu = SAB::asin((string) ($_POST['sab_neu'] ?? ''));
                if (!empty($_POST['sab_zurueckstellen'])) { $sk = (array) get_option('sab_tausch_skip', []); $sk[$alt] = time(); update_option('sab_tausch_skip', $sk, false); $meldung = 'Zurückgestellt: ' . $alt . '.'; }
                else {
                    $meldung = self::tausch_ausfuehren($alt, $neu, trim(sanitize_text_field(wp_unslash($_POST['sab_name'] ?? ''))));
                }
            } elseif ($form === 'asin_diag') {
                $da = trim((string) wp_unslash($_POST['sab_diag_asin'] ?? ''));
                $meldung = $da !== '' ? self::asin_rohantwort($da) : 'Bitte eine ASIN eintragen (mehrere mit Komma, höchstens 10).';
            } elseif ($form === 'ab_widget') {
                $meldung = self::ab_widget_speichern();
            } elseif ($form === 'textrest_fix') {
                $meldung = self::textrest_fix(); SAB::$textreste = self::textreste_finden();
            } elseif ($form === 'textreste') {
                SAB::$textreste = self::textreste_finden(); $meldung = SAB::$textreste ? count(SAB::$textreste) . ' Fundstelle(n) mit sichtbaren Shortcode-Resten, Liste im Umbau-Reiter unten bei den Widgets.' : 'Keine sichtbaren Shortcode-Reste gefunden.';
            } elseif ($form === 'widget_umbau') {
                $meldung = self::widget_umbau_lauf();
            } elseif ($form === 'umbau_scan') {
                $meldung = self::umbau_scan();
            } elseif ($form === 'phantome') {
                $kand = array_values(array_filter(array_map([__CLASS__, 'asin'], explode(',', (string) ($_POST['sab_phantome'] ?? '')))));
                $fund = SAB::fundstellen($kand ?: ['XXXXXXXXXX']);
                $weg = []; $bleibt = [];
                foreach ($kand as $a) { $v = empty($fund[$a]) ? self::asin_verwendet($a) : 'in einem Artikel'; if ($v === null) { $weg[] = $a; } else { $bleibt[] = $a . ' (' . $v . ')'; } }   // nur, was nirgends verwendet wird
                $meldung = self::verwaiste_entfernen($weg) . ' Phantomprodukte aus allen Listen entfernt.' . ($bleibt ? ' Nicht entfernt, weil sie benutzt werden: ' . implode(', ', $bleibt) . '.' : '');
                delete_transient('sab_alle_asins');
            } elseif ($form === 'ersatz_suchen') {
                delete_transient('sab_alle_asins'); delete_transient('sab_such_pruefung'); foreach (array_keys(SAB::LAENDER) as $l_) { delete_transient("sab_uebersicht_{$l_}"); }
                $meldung = 'Ersatz wird neu gesucht: Bestand und Amazon-Treffer werden neu bewertet, die Daten der Treffer holt das Plugin im Hintergrund. Oben auf der Seite steht der Prompt für Produkte, die noch zu wenig Vorschläge haben.';
            } elseif ($form === 'austausch_viele' && !empty($_POST['sab_such_anfrage'])) {
                update_option('sab_such_anfrage', gmdate('Y-m-d H:i'), false);
                $meldung = 'Angefordert. Die Mac-Sitzung sucht vor der nächsten Austauschrunde bei Amazon und trägt die Treffer hier ein.';
            } elseif ($form === 'austausch_viele') {
                $hv = SAB::asin((string) ($_POST['sab_hinten'] ?? '')); $vo = SAB::asin((string) ($_POST['sab_vorn'] ?? '')); $eb = SAB::asin((string) ($_POST['sab_ebay_ein'] ?? ''));
                $ok1 = SAB::asin((string) ($_POST['sab_okay'] ?? '')); $ok0 = SAB::asin((string) ($_POST['sab_okay_weg'] ?? ''));
                if ($ok1 !== '' || $ok0 !== '') {
                    self::belassen_setzen($ok1 !== '' ? $ok1 : $ok0, $ok1 !== '');
                    $meldung = $ok1 !== '' ? $ok1 . ' bleibt, wie es ist, und steht nicht mehr in der Liste (unten unter „Als okay belassen“ wieder holbar).' : $ok0 . ' wird wieder geprüft.';
                } elseif ($eb !== '') {
                    $meldung = self::ebay_einfuegen($eb, trim(sanitize_text_field(wp_unslash((string) ($_POST['sab_ebay_term'][$eb] ?? '')))));
                } elseif ($hv !== '' || $vo !== '') {
                    $hl = (array) get_option('sab_austausch_hinten', []);
                    if ($hv !== '') { $hl[$hv] = time(); $meldung = $hv . ' steht jetzt am Ende der Liste.'; } else { unset($hl[$vo]); $meldung = $vo . ' steht wieder in der normalen Reihenfolge.'; }
                    update_option('sab_austausch_hinten', $hl, false);
                } else {
                $m = []; $n = 0;
                $wahl = (array) ($_POST['sab_a'] ?? []); $eigen = (array) ($_POST['sab_eigen'] ?? []); $enamen = (array) ($_POST['sab_eigen_name'] ?? []);
                $nur_alt = SAB::asin((string) ($_POST['sab_einzeln'] ?? ''));   // „Jetzt tauschen“ an einer Karte: nur dieses Produkt
                foreach (array_keys($wahl + $eigen) as $alt) {
                    $alt0 = $alt; $eigenWahl = ($wahl[$alt] ?? '') === '__eigen';
                    if ($nur_alt !== '' && SAB::asin((string) $alt) !== $nur_alt) { continue; }
                    $neu = ($wahl[$alt] ?? '') === '__eigen' ? self::asin_aus_text((string) ($eigen[$alt] ?? '')) : SAB::asin((string) ($wahl[$alt] ?? ''));   // eigene ASIN: auch ein eingefügter Amazon-Link genügt
                    $alt = SAB::asin((string) $alt);
                    if (strlen($alt) !== 10 || strlen($neu) !== 10 || $alt === $neu) { continue; }
                    if (++$n > 10) { $m[] = 'Weitere beim nächsten Klick.'; break; }
                    $kn = $eigenWahl ? trim(sanitize_text_field(wp_unslash((string) ($enamen[$alt0] ?? '')))) : '';
                    if (!$eigenWahl) { $kw = $_POST['sab_kn'][$alt0][$neu] ?? ($_POST['sab_kn'][$alt][$neu] ?? ''); if (is_string($kw)) { $kn = trim(sanitize_text_field(wp_unslash($kw))); } }   // gewählter Kurzname-Vorschlag
                    self::lernen_merken($alt, $neu);
                    SAB::$satz_aend = null;
                    $san = (array) ($_POST['sab_satz_alt'][$alt0] ?? []); $snn = (array) ($_POST['sab_satz'][$alt0] ?? []); $paare = [];
                    foreach ($san as $ki => $sa0) {
                        $sa = (string) wp_unslash($sa0); $sn = (string) wp_unslash($snn[$ki] ?? '');
                        if ($sa === '' || $sn === '' || $sn === $sa) { continue; }
                        if (substr_count($sn, '【LINK】') === 1 && mb_strlen($sn) <= 1500) { $paare[] = [$sa, $sn]; }
                        else { $m[] = 'Satz NICHT geändert: 【LINK】 muss genau einmal vorkommen.'; }
                    }
                    SAB::$satz_aend = $paare ?: null;
                    $m[] = self::tausch_ausfuehren($alt, $neu, mb_substr($kn, 0, 60));
                }
                $meldung = $m ? implode(' ', $m) : 'Nichts angehakt.';
                }
            } elseif ($form === 'entzerren_los') {
                $pid = (int) ($_POST['sab_id'] ?? 0); $post = $pid ? get_post($pid) : null;
                if (!$post || md5((string) $post->post_content) !== (string) ($_POST['sab_hash'] ?? '')) { $meldung = 'Der Artikel hat sich inzwischen geändert, bitte die Vorschau neu öffnen.'; }
                else {
                    $plan = self::entzerren_plan((string) $post->post_content, (array) SAB::uebersicht_daten(SAB::land(''), false), SAB::produkte());
                    if (!$plan['schritte'] || $plan['neu'] === (string) $post->post_content) { $meldung = 'Nichts zu entzerren.'; }
                    elseif (self::text_ohne_bloecke((string) $post->post_content) !== self::text_ohne_bloecke($plan['neu'])) { $meldung = 'Abgebrochen: die Kontrolle (Text ohne Produktblöcke) war nicht identisch, es wurde nichts gespeichert.'; }
                    else {
                        if (get_post_meta($pid, '_sab_entzerren_backup', true) === '') { update_post_meta($pid, '_sab_entzerren_backup', wp_slash((string) $post->post_content)); }
                        wp_update_post(['ID' => $pid, 'post_content' => wp_slash($plan['neu'])]);
                        $meldung = count($plan['schritte']) . ' Block/Blöcke verschoben. Bitte den Artikel ansehen; Rückgängig steht in der Vorschau.';
                    }
                }
            } elseif ($form === 'wied_los') {
                $pid = (int) ($_POST['sab_id'] ?? 0); $post = $pid ? get_post($pid) : null; $alt = SAB::asin((string) ($_POST['sab_alt'] ?? '')); $neu = SAB::asin((string) ($_POST['sab_neu'] ?? ''));
                if (!$post || !current_user_can('edit_post', $pid) || strlen($alt) !== 10 || strlen($neu) !== 10) { $meldung = 'Ungültige Angaben.'; }
                elseif (md5((string) $post->post_content) !== (string) ($_POST['sab_hash'] ?? '')) { $meldung = 'Der Artikel hat sich inzwischen geändert, bitte die Vorschau neu öffnen.'; }
                elseif (!self::neues_produkt_vorladen($neu)) { $meldung = 'Amazon liefert zu ' . $neu . ' gerade kein Bild oder keine Daten. Nicht getauscht.'; }
                else {
                    $namen = SAB::produkte(); [$c2, $ok] = self::wiederholung_ersetzen((string) $post->post_content, $alt, $neu, [(string) ($namen[$alt] ?? '')], (string) ($namen[$neu] ?? ''));
                    if (!$ok) { $meldung = 'Nichts geändert (keine passende Stelle oder es würde eine neue Doppelung entstehen).'; }
                    else {
                        $b = (array) get_post_meta($pid, '_sab_wied_backup', true);
                        $b = array_slice(array_merge($b, [['ts' => time(), 'hash' => md5($c2), 'vorher' => (string) $post->post_content, 'alt' => $alt, 'neu' => $neu]]), -5);
                        update_post_meta($pid, '_sab_wied_backup', wp_slash($b));
                        wp_update_post(['ID' => $pid, 'post_content' => wp_slash($c2)]); delete_transient('sab_alle_asins');
                        $meldung = 'Die zweite Stelle von ' . $alt . ' ist jetzt ' . $neu . '. Rückgängig steht unten in der Vorschau; bitte den Artikel ansehen.';
                    }
                }
            } elseif ($form === 'wied_zurueck') {
                $pid = (int) ($_POST['sab_id'] ?? 0); $post = $pid ? get_post($pid) : null; $b = $pid ? (array) get_post_meta($pid, '_sab_wied_backup', true) : []; $l = end($b);
                if (!$post || !current_user_can('edit_post', $pid) || !$l) { $meldung = 'Keine Sicherung vorhanden.'; }
                elseif (md5((string) $post->post_content) !== ($l['hash'] ?? '')) { $meldung = 'Der Artikel wurde seitdem geändert; Rückgängig ist zu riskant. Bitte unter „Versionen“ zurückgehen.'; }
                else { wp_update_post(['ID' => $pid, 'post_content' => wp_slash((string) $l['vorher'])]); array_pop($b); update_post_meta($pid, '_sab_wied_backup', wp_slash($b)); delete_transient('sab_alle_asins'); $meldung = 'Rückgängig gemacht: ' . ($l['alt'] ?? '') . ' steht wieder an der zweiten Stelle.'; }
            } elseif ($form === 'entzerren_zurueck') {
                $pid = (int) ($_POST['sab_id'] ?? 0); $alt = $pid ? get_post_meta($pid, '_sab_entzerren_backup', true) : '';
                if ($alt !== '' && $alt !== false) { wp_update_post(['ID' => $pid, 'post_content' => wp_slash($alt)]); delete_post_meta($pid, '_sab_entzerren_backup'); $meldung = 'Entzerren rückgängig gemacht.'; } else { $meldung = 'Keine Sicherung vorhanden.'; }
            } elseif ($form === 'amz_alt') {
                update_option('sab_amz_alt', sanitize_textarea_field(wp_unslash($_POST['sab_amz_alt'] ?? '')), false); delete_transient('sab_alle_asins');
                $meldung = 'Alternativen gespeichert.';
            } elseif ($form === 'such_kand') {
                update_option('sab_such_kand', sanitize_textarea_field(wp_unslash($_POST['sab_such_kand'] ?? '')), false); delete_transient('sab_alle_asins'); foreach (array_keys(SAB::LAENDER) as $l_) { delete_transient("sab_uebersicht_{$l_}"); }   // neue ASINs sofort im Hintergrund abfragen
                $meldung = 'Suchtreffer gespeichert.';
            } elseif ($form === 'auch_gekauft') {
                update_option('sab_auch_gekauft', sanitize_textarea_field(wp_unslash($_POST['sab_auch_gekauft'] ?? '')), false); delete_transient('sab_alle_asins'); foreach (array_keys(SAB::LAENDER) as $l_) { delete_transient("sab_uebersicht_{$l_}"); }
                $meldung = 'Mitgekauftes gespeichert.';
            } elseif ($form === 'auch_uebernehmen') {
                $dd = SAB::uebersicht_daten(SAB::land(''), false); $nn = 0; $prod = SAB::produkte(); $txt = rtrim((string) get_option('sab_produkte', ''));
                foreach ((array) ($_POST['sab_auch_neu'] ?? []) as $a) { $a = SAB::asin((string) $a); if (strlen($a) !== 10 || isset($prod[$a])) { continue; } $txt .= "\n" . $a . ' | ' . SAB::kurzname_aus_titel((string) ($dd['items'][$a]['titel'] ?? '')); $nn++; }
                update_option('sab_produkte', ltrim($txt), false); delete_transient('sab_alle_asins');
                $meldung = $nn . ' Produkte in die Produktliste aufgenommen (Kurznamen bitte prüfen).';
            } elseif ($form === 'austausch_auto') {
                update_option('sab_auto_tausch', !empty($_POST['sab_auto_tausch']) ? '1' : '0', false);
                update_option('sab_auto_schwelle', max(0, min(100, (int) ($_POST['sab_auto_schwelle'] ?? 55))), false);
                $meldung = 'Automatik gespeichert: ' . (!empty($_POST['sab_auto_tausch']) ? 'an' : 'aus') . '.';
            } elseif ($form === 'auto_log') {
                if (!empty($_POST['auto_leeren'])) { update_option('sab_auto_log', [], false); $meldung = 'Liste geleert. Die Tausche bleiben bestehen.'; }
                elseif (!empty($_POST['auto_zurueck'])) {
                    $alt = SAB::asin((string) $_POST['auto_zurueck']); $zeilen = [];
                    foreach (SAB::tausch_regeln() as $a => $b) { if ($a !== $alt) { $zeilen[] = $a . ' => ' . $b; } }
                    update_option('sab_tausch', implode("\n", $zeilen), false); delete_transient('sab_alle_asins');
                    $meldung = 'Rückgängig: ' . $alt . ' erscheint wieder.';
                }
            } elseif ($form === 'ids_uebernehmen') {
                $sc = self::ids_scan(); $am = []; $eb = [];
                $a0 = array_values(SAB::tags()); foreach (preg_split('/\R/', (string) get_option('sab_tags_extra', '')) as $z) { $z = trim(preg_split('/[\s|=,]+/', trim($z))[0] ?? ''); if ($z !== '') { $a0[] = $z; } }
                $e0 = []; foreach (preg_split('/\R/', (string) get_option('sab_ebay_ids', '')) as $z) { $z = trim(preg_split('/[\s|=,]+/', trim($z))[0] ?? ''); if ($z !== '') { $e0[] = $z; } }
                foreach ($sc['amazon'] as $id => $d) { if (!in_array((string) $id, $a0, true)) { $am[] = $id . ' (' . $d['stellen'] . ' Stellen)'; } }
                foreach ($sc['ebay'] as $id => $d) { if (!in_array((string) $id, $e0, true)) { $eb[] = $id . ' (' . $d['stellen'] . ' Stellen)'; } }
                if ($am) { update_option('sab_tags_extra', trim((string) get_option('sab_tags_extra', '') . "\n" . implode("\n", $am)), false); }
                if ($eb) { update_option('sab_ebay_ids', trim((string) get_option('sab_ebay_ids', '') . "\n" . implode("\n", $eb)), false); }
                $meldung = count($am) + count($eb) . ' IDs übernommen.';
            } elseif ($form === 'umbau_viele') {
                $ids = array_slice(array_unique(array_map('intval', (array) ($_POST['sab_ids'] ?? []))), 0, SAB::UMBAU_MAX);
                SAB::$umbau_abw = []; SAB::$umbau_info = []; $ok = 0; $links = 0; $uebersprungen = []; $t_u = microtime(true); $nicht_dran = 0;
                foreach ($ids as $pid) {
                    if ($pid < 1) { continue; }
                    if (microtime(true) - $t_u > 40) { $nicht_dran++; continue; }   // Zeitgrenze: Rest beim nächsten Klick
                    $abw0 = count(SAB::$umbau_abw);
                    try { [$n, $sk, $gea] = self::umbau_artikel($pid); }
                    catch (\Throwable $e) { SAB::$umbau_abw[] = get_the_title($pid) . ': Umbau abgebrochen (' . $e->getMessage() . '), Artikel unverändert'; $n = 0; $sk = 0; $gea = 0; }
                    if (count(SAB::$umbau_abw) > $abw0) { $uebersprungen[] = (string) get_the_title($pid); }
                    $ok += $gea; $links += $n;
                }
                $meldung = $ok . ' Artikel umgebaut (' . $links . ' Links bzw. Blöcke).' . ($nicht_dran ? ' ' . $nicht_dran . ' Artikel blieben wegen der Zeitgrenze offen, bitte erneut markieren.' : '') . ($uebersprungen ? ' Mit Hinweis, bitte ansehen: ' . implode('; ', array_slice($uebersprungen, 0, 6)) . '.' : '');
            } elseif ($form === 'umbau_ok' || $form === 'umbau_ok_weg') {
                $k = sanitize_text_field(wp_unslash($_POST['sab_key'] ?? '')); $okl = (array) get_option('sab_umbau_ok', []);
                if ($k !== '' && preg_match('/^(titel|dupl|weg|paar|satz):[A-Za-z0-9,:]+$/', $k)) {
                    $okl = array_values(array_diff($okl, [$k]));
                    if ($form === 'umbau_ok') { $okl[] = $k; }
                    update_option('sab_umbau_ok', $okl, false);
                    $meldung = $form === 'umbau_ok' ? 'Gemerkt: Diese Abweichung ist gewollt und wird beim Umbau nicht mehr beanstandet.' : 'Die Abweichung wird wieder geprüft.';
                }
            } elseif ($form === 'umbau_paar_wahl') {
                $pa = SAB::asin((string) wp_unslash($_POST['sab_asin'] ?? ''));
                if (strlen($pa) === 10) { $mw = (array) get_option('sab_paar_wahl', []); $mw[$pa] = 'text'; update_option('sab_paar_wahl', $mw, false); $meldung = 'Gemerkt für ' . $pa . ': Das Bild wird zur Karte, der Textlink im Satz bleibt Text ohne Link. Unten siehst du die Vorschau.'; }
            } elseif ($form === 'umbau_paar_titel') {
                $pa = SAB::asin((string) wp_unslash($_POST['sab_asin'] ?? '')); $tt = trim(sanitize_text_field(wp_unslash($_POST['sab_titel'] ?? '')));
                if (strlen($pa) === 10 && $tt !== '') { $mp = (array) get_option('sab_paar_titel', []); $mp[$pa] = mb_substr($tt, 0, 120); update_option('sab_paar_titel', $mp, false); $meldung = 'Titel für ' . $pa . ' gemerkt. In der Vorschau siehst du jetzt die fertige Karte.'; }
            } elseif ($form === 'kurzlink_setzen') {
                $meldung = self::kurzlink_setzen((int) ($_POST['sab_id'] ?? 0), esc_url_raw(html_entity_decode((string) wp_unslash($_POST['sab_kurz'] ?? ''))), sanitize_text_field(wp_unslash($_POST['sab_asin'] ?? '')));
            } elseif ($form === 'bilder_nachladen') {
                $meldung = self::bilder_nachladen();
            } elseif ($form === 'kurzlink_ok') {
                self::kurz_ok_setzen(esc_url_raw(html_entity_decode((string) wp_unslash($_POST['sab_kurz'] ?? ''))), empty($_POST['sab_aus']));
                $meldung = empty($_POST['sab_aus']) ? 'Gemerkt: Dieser Kurzlink bleibt so und zählt nicht mehr als Problem.' : 'Der Kurzlink wird wieder geprüft.';
            } elseif ($form === 'claude_empf') {
                update_option('sab_claude_empf', sanitize_textarea_field(wp_unslash($_POST['sab_claude_empf'] ?? '')), false);
                $meldung = 'Empfehlungen gespeichert.';
            } elseif ($form === 'tausch_zurueck') {
                [$ok, $sk] = self::tausch_zurueck(sanitize_text_field(wp_unslash($_POST['sab_id'] ?? '')));
                $meldung = $ok . ' Artikel zurückgesetzt' . ($sk ? ', ' . $sk . ' übersprungen (seitdem von Hand geändert)' : '') . '.';
            } elseif ($form === 'provision') {
                update_option('sab_provision', sanitize_textarea_field(wp_unslash($_POST['sab_provision'] ?? '')), false);
                $meldung = 'Provisionen gespeichert.';
            } elseif ($form === 'katgroesse') {
                update_option('sab_kat_groesse', sanitize_textarea_field(wp_unslash($_POST['sab_kat_groesse'] ?? '')), false);
                $meldung = 'Kategoriegrößen gespeichert.';
            } elseif ($form === 'manuell') {
                update_option('sab_manuell', sanitize_textarea_field(wp_unslash($_POST['sab_manuell'] ?? '')), false);
                $meldung = 'Handdaten gespeichert.';
            } elseif ($form === 'ersatz') {
                update_option('sab_ersatz', sanitize_textarea_field(wp_unslash($_POST['sab_ersatz'] ?? '')), false); delete_transient('sab_alle_asins'); foreach (array_keys(SAB::LAENDER) as $l_) { delete_transient("sab_uebersicht_{$l_}"); }
                $meldung = 'Ersatz-Datenbank gespeichert (' . count(SAB::ersatz_liste()) . ' Einträge).';
            } elseif ($form === 'lernen_import') {
                [, $meldung] = SAB::lern_import((string) wp_unslash($_POST['sab_lern_json'] ?? ''));
            } elseif ($form === 'lernen_repo') {
                update_option('sab_lern_repo', !empty($_POST['sab_lern_repo']) ? 1 : 0, false);
                $meldung = !empty($_POST['sab_jetzt']) ? SAB::lern_abruf(true) : 'Einstellung gespeichert.';
            } elseif ($form === 'lernen_reset') {
                delete_option('sab_lern_w'); delete_option('sab_lern_sim'); $meldung = 'Gewichte zurückgesetzt.';
            } elseif ($form === 'lernen_ende') {
                delete_option('sab_lern_sim'); $meldung = 'Simulation beendet.';
            } elseif ($form === 'lernen_start') {
                $d = (array) SAB::uebersicht_daten(SAB::land(''), false); $trotz = (array) get_option('sab_trotz', []); $alt = SAB::asin((string) ($_POST['sab_alt'] ?? '')); $gef = false;
                if ($alt && isset($d['items'][$alt])) {   // das Produkt wählt jetzt der Mensch (vorher Zufall, daher passten die Vorschläge oft nicht)
                    $fund = SAB::fundstellen([$alt]); $k = SAB::austausch_kandidaten($alt, SAB::anzeige_name($alt, $d, $fund), $d, $trotz, $fund, SAB::LERN_ANZAHL)['liste']; $l = [];
                    foreach ($k as $c) { if (!empty($c['x']) && !empty($c['f'])) { $l[] = ['asin' => $c['asin'], 'f' => $c['f'], 'lern' => (float) $c['lern'], 'score' => (int) ($c['score'] ?? 0)]; } }
                    if (count($l) >= 1) { usort($l, fn($p, $q) => $q['lern'] <=> $p['lern']); update_option('sab_lern_sim', ['alt' => $alt, 'liste' => array_slice($l, 0, SAB::LERN_ANZAHL), 'pos' => 0], false); $gef = true; }
                }
                $meldung = $gef ? '' : 'Für dieses Produkt gibt es noch keine Vorschläge. Bitte erst den Ersatzpool füllen (Reiter Score, gezielte Ersatzsuche).';
            } elseif ($form === 'lernen_schwelle') {
                update_option('sab_lern_schwelle', max(1, min(100, (int) ($_POST['sab_lern_schwelle'] ?? 40))), false); $meldung = 'Schwelle gespeichert.';
            } elseif ($form === 'lernen_gewichte') {
                $ld = SAB::lern_daten(); $w2 = $ld['w'];
                foreach ($w2 as $k => $g) { $v = str_replace(',', '.', (string) wp_unslash($_POST['sab_lw'][$k] ?? '')); if (is_numeric($v)) { $w2[$k] = max(0.0, min(3.0, (float) $v)); } }
                SAB::lern_speichern($w2, $ld['runden'], $ld['log']); $meldung = 'Gewichte gespeichert.';
            } elseif ($form === 'lernen_done_leer') {
                delete_option('sab_lern_done'); $meldung = 'Liste geleert.';
            } elseif ($form === 'lernen_passt') {
                $sim = (array) get_option('sab_lern_sim', []); $l = (array) ($sim['liste'] ?? []);
                $ra = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['sab_rang'] ?? [])), fn($r) => isset($l[$r])))); sort($ra);
                if (!$l) { $meldung = 'Keine laufende Simulation.'; }
                elseif (!$ra) { $meldung = 'Bitte mindestens einen Vorschlag mit „passt“ anhaken (oder „keiner davon passt“).'; }
                else {
                    $ld = SAB::lern_daten(); $w2 = $ld['w']; $rate = SAB::LERN_RATE / count($ra);   // mehrere Treffer teilen sich einen Schritt
                    foreach ($ra as $r) {
                        $abg = []; foreach ($l as $j => $q) { if ($j < $r && !in_array($j, $ra, true)) { $abg[] = $q['f']; } }
                        $voll = (bool) $abg; if (!$abg) { foreach ($l as $j => $q) { if ($j > $r && !in_array($j, $ra, true) && count($abg) < 2) { $abg[] = $q['f']; } } }
                        $w2 = self::lern_schritt($w2, (array) $l[$r]['f'], $abg, $voll ? $rate : $rate / 2);
                    }
                    $log = $ld['log']; $log[] = ['t' => gmdate('Y-m-d'), 'p' => $ra[0] + 1];
                    SAB::lern_speichern($w2, $ld['runden'] + 1, $log);
                    $fertig = (array) get_option('sab_lern_done', []); $fertig[(string) $sim['alt']] = ['t' => gmdate('Y-m-d'), 'n' => array_map(fn($r) => (string) $l[$r]['asin'], $ra)]; update_option('sab_lern_done', array_slice($fertig, -200, null, true), false);
                    delete_option('sab_lern_sim');
                    $meldung = 'Gemerkt (' . count($ra) . ' passend). Das Plugin hat seine Gewichte angepasst; das Produkt steht unter „Erledigt“.';
                }
            } elseif ($form === 'lernen_keiner') {
                $sim = (array) get_option('sab_lern_sim', []); $pos = (int) ($_POST['sab_pos'] ?? 0); $l = (array) ($sim['liste'] ?? []);
                if ($l) {
                    $ld = SAB::lern_daten(); $w2 = self::lern_ablehnen($ld['w'], array_column(array_slice($l, $pos, SAB::LERN_ANZAHL), 'f'));
                    if ($pos + SAB::LERN_ANZAHL >= count($l)) { $log = $ld['log']; $log[] = ['t' => gmdate('Y-m-d'), 'p' => 0]; SAB::lern_speichern($w2, $ld['runden'] + 1, $log); delete_option('sab_lern_sim'); $meldung = 'Keiner passte; das ist gemerkt.'; }
                    else { $sim['pos'] = $pos + SAB::LERN_ANZAHL; update_option('sab_lern_sim', $sim, false); SAB::lern_speichern($w2, $ld['runden'], $ld['log']); }
                }
            } elseif ($form === 'ersatz_pruef') {
                [$txt, $ch] = self::ersatz_status_setzen((string) get_option('sab_ersatz', ''), sanitize_text_field(wp_unslash($_POST['sab_art'] ?? '')), SAB::land_schluessel((string) ($_POST['sab_land'] ?? '')), SAB::asin((string) ($_POST['sab_asin'] ?? '')), ($_POST['sab_status'] ?? '') === 'geprüft' ? 'geprüft' : 'neu');
                if ($ch) { update_option('sab_ersatz', $txt, false); } $meldung = $ch ? 'Status gespeichert.' : 'Eintrag nicht gefunden.';
            } elseif ($form === 'dringlichkeit') {
                if (!empty($_POST['sab_dr_std'])) { delete_option('sab_dringlichkeit'); $meldung = 'Dringlichkeit auf den Standard zurückgesetzt.'; }
                else {
                    $o = [];
                    foreach (array_keys(SAB::DRINGLICHKEIT_STANDARD) as $k) { $v = str_replace(',', '.', (string) wp_unslash($_POST['sab_dr'][$k] ?? '')); if (is_numeric($v)) { $o[$k] = max(0, min(1000, (float) $v)); } }
                    update_option('sab_dringlichkeit', $o, false);
                    $meldung = 'Dringlichkeit gespeichert. Die Reihenfolge in Übersicht und Austausch ist sofort neu berechnet.';
                }
            } elseif ($form === 'score') {
                if (!empty($_POST['sab_score_std'])) { delete_option('sab_score_w'); $meldung = 'Gewichte auf den Standard zurückgesetzt.'; }
                else {
                    $w = [];
                    foreach (array_keys(SAB::SCORE_STANDARD) as $k) { $w[$k] = max(0, min(1000000, (int) ($_POST['sab_w'][$k] ?? 0))); }
                    update_option('sab_score_w', $w, false);
                    $meldung = 'Gewichte gespeichert. Die Scores in allen Listen sind sofort neu berechnet.';
                }
            } elseif ($form === 'gruppen') {
                update_option('sab_gruppen', sanitize_textarea_field(wp_unslash($_POST['sab_gruppen'] ?? '')), false);
                delete_transient('sab_alle_asins');
                $meldung = 'Gruppen gespeichert.';
            } elseif ($form === 'marken' && !empty($_POST['sab_orphans'])) {
                $kand = array_values(array_filter(array_map([__CLASS__, 'asin'], explode(',', (string) ($_POST['sab_orphan_liste'] ?? '')))));
                $fund = SAB::fundstellen($kand);
                $weg = array_values(array_filter($kand, fn($a) => empty($fund[$a])));   // nur, was wirklich in keinem Artikel steht
                $meldung = self::verwaiste_entfernen($weg) . ' verwaiste Produkte entfernt.';
            } elseif ($form === 'marken' && !empty($_POST['sab_markieren'])) {
                $gezeigt = array_filter(array_map([__CLASS__, 'asin'], explode(',', (string) ($_POST['sab_zeile_liste'] ?? ''))));   // nur die angezeigte Seite überschreiben, Markierungen der anderen Seiten bleiben
                $behalte = fn($opt) => array_diff_key((array) get_option($opt, []), array_flip($gezeigt));
                $m = $behalte('sab_marken');
                foreach ((array) ($_POST['sab_fav'] ?? []) as $a => $x) { $a = SAB::asin((string) $a); if ($a) { $m[$a] = 'fav'; } }
                foreach ((array) ($_POST['sab_ers'] ?? []) as $a => $x) { $a = SAB::asin((string) $a); if ($a) { $m[$a] = 'ers'; } } // „Ersetzen“ gewinnt
                update_option('sab_marken', $m, false);
                $tr = $behalte('sab_trotz');
                foreach ((array) ($_POST['sab_trotz'] ?? []) as $a => $x) { $a = SAB::asin((string) $a); if ($a) { $tr[$a] = 1; } }
                update_option('sab_trotz', $tr, false);
                $bo = $behalte('sab_bonus');
                foreach ((array) ($_POST['sab_bonus'] ?? []) as $a => $x) { $a = SAB::asin((string) $a); $n = (int) $x; if ($a && $n !== 0) { $bo[$a] = max(-100, min(100, $n)); } }
                update_option('sab_bonus', $bo, false);
                delete_transient('sab_alle_asins');
                $meldung = 'Markierungen gespeichert.';
            } elseif ($form === 'umbau' && !empty($_POST['sab_bestaetigt'])) {
                $meldung = self::umbau_lauf(SAB::asin((string) ($_POST['sab_nur'] ?? '')));
            } elseif ($form === 'umbau_einzeln') {
                SAB::$umbau_abw = []; SAB::$umbau_info = [];
                try { [$n, $sk, $gea] = self::umbau_artikel((int) ($_POST['sab_id'] ?? 0)); }
                catch (\Throwable $e) { SAB::$umbau_abw[] = 'Umbau abgebrochen (' . $e->getMessage() . '), Artikel unverändert'; $n = 0; $sk = 0; $gea = 0; }
                $meldung = ($gea ? $n . ' Link(s) in diesem Artikel umgebaut. Bitte den Artikel ansehen; Rückgängig geht in der Liste.' : 'Nichts umgebaut' . ($sk ? ' (' . $sk . ' übersprungen: ' . (SAB::$skip_gruende ? implode(' | ', array_slice(array_unique(SAB::$skip_gruende), 0, 6)) : 'Grund unbekannt') . ')' : '') . '.')
                    . (SAB::$umbau_info ? ' Nach dem Bild angepasst: ' . implode(' | ', array_slice(array_unique(SAB::$umbau_info), 0, 8)) . '.' : '')
                    . (SAB::$umbau_abw ? ' NICHT umgebaut wegen Abweichung: ' . implode(' | ', array_slice(array_unique(SAB::$umbau_abw), 0, 8)) . '.' : '');
            } elseif ($form === 'umbau_problemlos_start' && !empty($_POST['sab_bestaetigt'])) {
                $meldung = self::umbau_problemlos_schritt(true);
            } elseif ($form === 'karten_lauf_start' && !empty($_POST['sab_bestaetigt'])) {
                $meldung = self::karten_lauf_schritt(true);
            } elseif ($form === 'karten_lauf_weiter') {
                $meldung = self::karten_lauf_schritt(false);
            } elseif ($form === 'umbau_problemlos_weiter') {
                $meldung = self::umbau_problemlos_schritt(false);
            } elseif ($form === 'umbau_zurueck_einzeln') {
                $meldung = self::umbau_zurueck_artikel((int) ($_POST['sab_id'] ?? 0));
            } elseif ($form === 'umbau_zurueck' && !empty($_POST['sab_bestaetigt'])) {
                $meldung = self::umbau_zurueck();
            } elseif ($form === 'jetzt') {
                SAB::pruefen();
                $meldung = 'Prüfung durchgeführt.';
            }
        }

        echo '<style>' . SAB::ADMIN_MOBIL_CSS . '</style><script>document.addEventListener("DOMContentLoaded",function(){document.querySelectorAll(".sab-admin table").forEach(function(t){var h=[];t.querySelectorAll("thead th").forEach(function(x){h.push(x.textContent.trim())});if(!h.length)return;t.querySelectorAll("tbody tr").forEach(function(r){var c=r.children;if(c.length!==h.length)return;for(var i=0;i<c.length;i++){if(h[i]&&!c[i].hasAttribute("data-l"))c[i].setAttribute("data-l",h[i])}})})});</script>';
        echo '<div class="wrap sab-admin"><h1>' . esc_html(SAB::NAME) . ' <small style="font-size:12px;color:#666">Version ' . esc_html(SAB::VERSION) . '</small></h1>';
        if ($meldung) { echo '<div class="notice notice-success"><p>' . esc_html($meldung) . ($update_knopf ?? '') . '</p></div>'; }
        echo self::kontrolle_html($tab);
        echo '<h2 class="nav-tab-wrapper">';
        foreach ($tabs as $k => $name) {
            if ($k === 'produkte' && $tab !== 'produkte') { continue; }
            echo '<a class="nav-tab' . ($k === $tab ? ' nav-tab-active' : '') . '" href="' . esc_url('admin.php?page=' . ($k === 'uebersicht' ? 'sab' : 'sab-' . $k)) . '">' . esc_html($name) . '</a>';
        }
        echo '</h2>';

        if ($tab === 'uebersicht') {
            echo '<form method="post">'; wp_nonce_field('sab_speichern');
            echo '<input type="hidden" name="sab_tab" value="uebersicht"><input type="hidden" name="sab_form" value="marken">';
            echo self::uebersicht_html() . '</form>';
        } elseif ($tab === 'produkte') {
            echo '<form method="post">'; wp_nonce_field('sab_speichern');
            echo '<input type="hidden" name="sab_tab" value="produkte"><input type="hidden" name="sab_form" value="produkte">'
               . '<h2>Produkte</h2><p>Pro Zeile: <code>ASIN | Kurzname</code>. Der Kurzname wird angezeigt (Amazons Titel sind sehr lang).</p>'
               . '<textarea name="sab_produkte" rows="8" class="large-text code">' . esc_textarea((string) get_option('sab_produkte', '')) . '</textarea>'
               . '<h2>Ersatzlisten</h2><p>Pro Zeile: <code>name: ASIN1, ASIN2, ASIN3</code>. Die erste ASIN wird gezeigt, fällt sie aus, die nächste. Favoriten (Reiter Übersicht) rücken nach vorn, „Ersetzen“-Produkte ans Ende. Im Beitrag: <code>[amz_produkt slot="name"]</code></p>'
               . '<textarea name="sab_slots" rows="6" class="large-text code">' . esc_textarea((string) get_option('sab_slots', '')) . '</textarea>'
               . '<h2>Austausch-Regeln (seitenweit)</h2><p>Pro Zeile: <code>ALTE-ASIN =&gt; NEUE-ASIN</code>. Wirkt sofort in allen Artikeln, in denen das Produkt per <code>[amz_bild]</code>, <code>[amz_link]</code> oder Ersatzliste steht. Kein Suchen und Ersetzen in den Texten nötig. Regel löschen = alter Zustand.</p>'
               . '<textarea name="sab_tausch" rows="4" class="large-text code" placeholder="B08BCFRPH5 =&gt; B0CNPW8Y97">' . esc_textarea((string) get_option('sab_tausch', '')) . '</textarea>'
               . '<p><button class="button button-primary">Speichern</button></p></form>';
        } elseif ($tab === 'werbung') {
            echo self::werbung_html();
        } elseif ($tab === 'statistik') {
            echo self::ab_statistik_html();
            echo self::statistik_html();
        } elseif ($tab === 'gruppen') {
            echo self::gruppen_html();
        } elseif ($tab === 'score') {
            echo self::score_html();
        } elseif ($tab === 'austausch') {
            echo self::austausch_html();
        } elseif ($tab === 'partner') {
            echo self::partner_html();
        } elseif ($tab === 'rotation') {
            echo self::rn_html();
        } elseif ($tab === 'ebay') {
            echo SAB::ebay_laden() ? SAB_Ebay::admin_html() : '<p>Das eBay-Modul fehlt (Ordner ebay im Plugin).</p>';
        } elseif ($tab === 'laender') {
            try { echo self::laender_html(); }
            catch (\Throwable $e_) { echo '<div class="notice notice-error inline"><p><strong>Der Reiter „Länder“ konnte nicht aufgebaut werden:</strong> ' . esc_html($e_->getMessage()) . ' (Zeile ' . (int) $e_->getLine() . ')</p></div>'; }
        } elseif ($tab === 'lernen') {
            echo self::lernen_html();
        } elseif ($tab === 'kartendesign') {
            echo self::kd_html();
        } elseif ($tab === 'scan') {
            echo self::scan_html();
        } elseif ($tab === 'helfer') {
            echo self::austausch_html(true);
        } elseif ($tab === 'problem') {
            echo self::ausfall_html() . '<hr style="margin:2em 0">' . self::problem_html() . self::asin_diag_html() . self::aawp_reste_html();
        } elseif ($tab === 'umbau') {
            echo self::lade_hinweis('Der Umbau-Reiter liest gerade alle Artikel und prüft, welche Links und Bilder zu Karten werden können. Das dauert einige Sekunden; es wird dabei nichts verändert.');
            $eid = (int) ($_GET['entzerren'] ?? ($_POST['sab_id'] ?? 0));
            if (!empty($_GET['entzerren']) || (isset($_POST['sab_form']) && in_array($_POST['sab_form'], ['entzerren_los', 'entzerren_zurueck'], true))) { echo '<div id="sab-entzerren" style="border:2px solid #2271b1;padding:8px 16px;margin:12px 0;background:#fff">' . self::entzerren_vorschau_html($eid) . '</div>'; }
            if ((!empty($_GET['wied']) && !empty($_GET['wasin'])) || (isset($_POST['sab_form']) && in_array($_POST['sab_form'], ['wied_los', 'wied_zurueck'], true))) {
                $wp_ = (int) ($_GET['wied'] ?? ($_POST['sab_id'] ?? 0)); $wa_ = SAB::asin((string) ($_GET['wasin'] ?? ($_POST['sab_alt'] ?? '')));
                if (!$wa_ && $wp_ && ($lw_ = (array) get_post_meta($wp_, '_sab_wied_backup', true)) && ($le_ = end($lw_))) { $wa_ = (string) ($le_['alt'] ?? ''); }
                echo '<div id="sab-wied" style="border:2px solid #2271b1;padding:8px 16px;margin:12px 0;background:#fff">' . self::wiederholung_html($wp_, $wa_) . '</div>';
            }
            $liste = self::zeit('umbau_artikelliste', fn() => self::umbau_artikelliste()); $nf = 0; $nk = 0; $nfertig = 0; $nteil = 0;
            foreach ($liste as $a) { $nf += $a['fest']; $nk += $a['kurz']; $nfertig += $a['fertig'] ? 1 : 0; $nteil += !empty($a['teil']) ? 1 : 0; }
            $vid = (int) ($_GET['vorschau'] ?? ($_POST['sab_vorschau'] ?? 0));
            if ($vid || !empty($_GET['alle_vorschau']) || !empty($_POST['sab_alle_vorschau'])) {   // Vorschau ganz oben, damit sie nicht unter den langen Listen verschwindet
                echo '<div id="sab-vorschau" style="border:1px solid #c3c4c7;border-top:4px solid #2271b1;border-radius:4px;box-shadow:0 1px 3px rgba(0,0,0,.08);padding:10px 20px 14px;margin:14px 0;background:#fff;max-width:1200px">';
                if (!empty($_GET['alle_vorschau']) || !empty($_POST['sab_alle_vorschau'])) { echo self::umbau_uebersicht_html((int) ($_GET['ab'] ?? ($_POST['sab_ab'] ?? 0))); }
                if ($vid) { echo self::umbau_vorschau($vid); }
                echo '<p style="margin:12px 0 0"><a class="button" href="' . esc_url(admin_url('admin.php?page=sab-umbau')) . '">✕ Vorschau schließen</a></p></div><script>var v=document.getElementById("sab-vorschau");if(v){v.scrollIntoView();}</script>';
            }
            echo '<h2>Umbau: feste Amazon-Links durch Plugin-Platzhalter ersetzen</h2>' . self::scan_knopf_html('umbau')
               . self::umbau_falte('Phantom-Platzhalter', self::zeit('phantome_html', fn() => self::phantome_html()), false)
               . self::umbau_falte('Widgets in der Seitenleiste', $wh_ = self::zeit('umbau_widgets_html', fn() => self::umbau_widgets_html()), strpos($wh_, 'alte Links</span>') !== false)
               . self::umbau_falte('Bild und Textlink zu Karten (Liste)', self::zeit('paare_liste_html', fn() => self::paare_liste_html()), true)
               . self::umbau_falte('Karten mit etwas Doppeltem daneben', $dh_ = self::zeit('karten_doppelt_html', fn() => self::karten_doppelt_html()), strpos($dh_, '<li>') !== false)
               . self::umbau_falte('Sichtbare Shortcode-Reste im Text', self::zeit('umbau_textreste_html', fn() => self::umbau_textreste_html()), SAB::$textreste !== null && SAB::$textreste !== [], SAB::$textreste === null ? 'noch nicht geprüft, zum Prüfen aufklappen' : '')
               . '<details style="max-width:760px;margin:8px 0"><summary><strong>So funktioniert der Umbau</strong></summary><ol><li><strong>Vorschau ansehen:</strong> Pro Artikel siehst du, welche Links wie umgebaut würden. Es wird nichts gespeichert.</li>'
               . '<li><strong>Umbauen:</strong> Der Artikel wird gesichert (Original in der Sicherung, dazu eine WordPress-Revision) und die Links werden zu <code>[amz_bild]</code> / <code>[amz_link]</code>. Der alte Code bleibt als Rückfall zwischen den Tags.</li>'
               . '<li><strong>Danach</strong> lassen sich Produkte seitenweit tauschen (Reiter „Problemprodukte“), und der Artikel zählt für Statistik und A/B-Tests. <strong>Rückgängig</strong> geht pro Artikel.</li></ol></details>'
               . '<p>Tipp: Zuerst <strong>einen einzelnen Artikel</strong> umbauen und im Browser ansehen. Wenn alles stimmt, unten „Alle auf einmal“.</p>'
               . '<p>Gefunden: <strong>' . count($liste) . '</strong> Artikel (Beiträge, Seiten und Entwürfe) mit Amazon-Links: <strong>' . ($nfertig) . '</strong> vollständig umgebaut, <strong>' . (count($liste) - $nfertig) . '</strong> noch offen' . ($nteil ? ' (davon ' . $nteil . ' teilweise umgebaut, es sind noch Links übrig)' : '') . '. Offen sind noch <strong>' . $nf . '</strong> feste Produkt-Links und <strong>' . $nk . '</strong> Kurzlinks (amzn.to).</p>';
            echo self::umbau_lauf_html(empty($_GET['alle_vorschau']) && empty($_POST['sab_alle_vorschau']) && empty($_GET['vorschau']) && empty($_POST['sab_vorschau']));
            if ($nfertig < count($liste)) {
                echo '<form method="post" style="margin:12px 0;padding:10px 16px;background:#fff;border:1px solid #c3c4c7;max-width:1100px">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false)
                   . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="umbau_problemlos_start"><p style="margin:0 0 6px"><strong>Stufe 1: Alle Artikel ohne Problem auf einmal umbauen.</strong> Das Plugin prüft jeden offenen Artikel wie die Vorschau und baut nur die um, bei denen nichts zu beanstanden ist (jeweils mit Sicherung). Artikel mit Problem, etwa mit einem Produkt, das Amazon nicht mehr kennt, bleiben unberührt und stehen danach getrennt am Ende. Es läuft in Schritten von selbst durch.</p>'
                   . '<p style="margin:0 0 8px"><label><input type="checkbox" name="sab_bestaetigt" value="1" required> Ja, alle Artikel ohne Problem jetzt umbauen</label></p><button class="button button-primary button-hero">Alle problemlosen umbauen</button></form>';
            }
            echo '<p><a class="button button-primary" href="' . esc_url(add_query_arg(['page' => 'sab-umbau', 'alle_vorschau' => 1, 'ab' => 0], admin_url('admin.php'))) . '">Vorschau für alle offenen Artikel (Probleme sehen, dann mehrere auf einmal umbauen)</a></p>';
            if ($liste) {
                $zeile = function (array $a): void {
                    $vu = add_query_arg(['page' => 'sab-umbau', 'vorschau' => $a['id']], admin_url('admin.php'));
                    echo '<tr><td>' . ($a['fertig'] ? '' : '<input type="checkbox" name="sab_ids[]" form="umbau-sammel" value="' . (int) $a['id'] . '" class="sab-wahl">') . '</td><td><a href="' . esc_url((string) get_permalink($a['id'])) . '" target="_blank" rel="noopener">' . esc_html($a['titel'] ?: ('Beitrag ' . $a['id'])) . '</a> <small><a href="' . esc_url(admin_url('post.php?post=' . (int) $a['id'] . '&action=edit')) . '" target="_blank" rel="noopener">Bearbeiten ↗</a></small>' . ($a['fertig'] ? '' : self::umbau_links_html((int) $a['id'])) . '</td><td data-v="' . (int) $a['fest'] . '">' . (int) $a['fest'] . '</td><td data-v="' . (int) $a['kurz'] . '">' . (int) $a['kurz'] . '</td>'
                       . '<td>' . ($a['fertig'] ? '<strong style="color:#1a7f37">umgebaut</strong>' : (!empty($a['teil']) ? '<strong style="color:#b36b00">teilweise umgebaut</strong>' : 'offen')) . ($a['status'] !== 'publish' && $a['status'] !== '' ? ' <small>(' . esc_html(['draft' => 'Entwurf', 'private' => 'privat', 'pending' => 'zur Review', 'future' => 'geplant'][$a['status']] ?? $a['status']) . ')</small>' : '') . '</td><td><a class="button" href="' . esc_url($vu) . '">Vorschau</a> ';
                    echo '<form method="post" style="display:inline">'; wp_nonce_field('sab_speichern');
                    echo '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_id" value="' . (int) $a['id'] . '">'
                       . ($a['fertig'] ? '<input type="hidden" name="sab_form" value="umbau_zurueck_einzeln"><button class="button" onclick="return confirm(\'Diesen Artikel auf den Zustand vor dem ersten Umbau zurücksetzen? Änderungen, die du danach von Hand gemacht hast, gehen dabei verloren (in den WordPress-Versionen bleiben sie).\')">↩ Rückgängig</button>' : '<input type="hidden" name="sab_form" value="umbau_einzeln"><button class="button button-primary">Umbauen</button>')
                       . '</form>' . (!empty($a['teil']) ? ' <form method="post" style="display:inline">' . wp_nonce_field('sab_speichern', '_wpnonce', true, false) . '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_id" value="' . (int) $a['id'] . '"><input type="hidden" name="sab_form" value="umbau_zurueck_einzeln"><button class="button" onclick="return confirm(\'Diesen Artikel auf den Zustand vor dem ersten Umbau zurücksetzen? Änderungen, die du danach von Hand gemacht hast, gehen dabei verloren (in den WordPress-Versionen bleiben sie).\')">↩ Rückgängig</button></form>' : '') . '</td></tr>';
                };
                $kopf = '<table class="widefat striped sab-sort2" style="margin-top:1em"><thead><tr><th style="width:28px"><input type="checkbox" onclick="event.stopPropagation();document.querySelectorAll(\'.sab-wahl\').forEach(function(c){c.checked=this.checked}.bind(this))" title="Alle offenen markieren"></th><th>Artikel</th><th>feste Links</th><th>Kurzlinks</th><th>Stand</th><th>Aktion</th></tr></thead><tbody>';
                $offene = array_values(array_filter($liste, fn($x) => !$x['fertig'])); $fertige = array_values(array_filter($liste, fn($x) => $x['fertig']));
                echo '<h3>Noch offen (' . count($offene) . ')</h3><p class="description">Auf eine Überschrift klicken sortiert die Liste. Häkchen setzen und unten „Markierte umbauen“ klicken (bis zu ' . SAB::UMBAU_MAX . ' auf einmal).</p>' . $kopf;
                foreach ($offene as $a) { $zeile($a); }
                echo '</tbody></table>';
                if ($offene) {
                    echo '<form method="post" id="umbau-sammel" style="margin:10px 0">'; wp_nonce_field('sab_speichern');
                    echo '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="umbau_viele"><button class="button button-primary button-large">Markierte Artikel umbauen</button> <span class="description">Jeder Artikel wird vorher gesichert und kann einzeln zurückgesetzt werden.</span></form>';
                }
                if ($fertige) {
                    echo '<details style="margin-top:1em"><summary><strong>Schon umgebaut (' . count($fertige) . ') – hier steht bei jedem Artikel „↩ Rückgängig“</strong></summary>' . $kopf;
                    foreach ($fertige as $a) { $zeile($a); }
                    echo '</tbody></table></details>';
                }
                echo self::zeit('tabellenhilfe', fn() => self::tabellenhilfe());
            }
            $namen = SAB::produkte(); $an = self::zeit('umbau_analyse', fn() => self::umbau_analyse());
            echo '<details style="margin-top:1.5em"><summary><strong>Alle auf einmal umbauen oder zurücksetzen</strong></summary>';
            echo '<form method="post" style="margin-top:1em">'; wp_nonce_field('sab_speichern');
            echo '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="umbau">'
               . '<p>Nur diese ASIN umbauen (leer = alle): <input type="text" name="sab_nur" size="14"></p>'
               . '<p><label><input type="checkbox" name="sab_bestaetigt" value="1"> Ja, die nächsten ' . SAB::UMBAU_PROSEITE . ' Artikel jetzt umbauen</label></p>'
               . '<p><button class="button button-primary">Umbauen (' . SAB::UMBAU_PROSEITE . ' Artikel pro Klick)</button></p></form>';
            echo '<form method="post">'; wp_nonce_field('sab_speichern');
            echo '<input type="hidden" name="sab_tab" value="umbau"><input type="hidden" name="sab_form" value="umbau_zurueck">'
               . '<p><label><input type="checkbox" name="sab_bestaetigt" value="1"> Ja, alles auf den Zustand vor dem Umbau zurücksetzen</label> <button class="button">Rückgängig</button></p></form>';
            if ($an['asins']) {
                echo '<h3>Produkte in festen Links</h3><table class="widefat striped"><thead><tr><th>ASIN</th><th>Name</th><th>Land</th><th>Stellen</th><th>Artikel</th></tr></thead><tbody>';
                foreach ($an['asins'] as $r) {
                    echo '<tr><td><a href="' . esc_url('https://' . SAB::LAENDER[$r['land']][0] . '/dp/' . $r['asin']) . '" target="_blank" rel="noopener"><code>' . esc_html($r['asin']) . '</code></a></td><td>' . esc_html($namen[$r['asin']] ?? '')
                       . '</td><td>' . esc_html($r['land']) . '</td><td>' . (int) $r['stellen'] . '</td><td>' . count($r['artikel']) . '</td></tr>';
                }
                echo '</tbody></table>';
            }
            echo '</details>' . self::lade_hinweis_ende() . '<!-- sab-zeit ' . esc_html(json_encode(SAB::$zeiten)) . ' -->';
        } elseif ($tab === 'widgets') {
            echo self::widgets_html();
        } elseif ($tab === 'vorschau') {
            echo self::vorschau_html();
        } elseif ($tab === 'tests') {
            echo self::ab_tab_html();
            echo '<details style="margin-top:2em"><summary><strong>Weitere Tests: Ersatzlisten und Bilder</strong></summary>';
            echo '<form method="post">'; wp_nonce_field('sab_speichern');
            echo '<input type="hidden" name="sab_tab" value="tests"><input type="hidden" name="sab_form" value="tests">'
               . '<h2>A/B-Tests</h2><p>Pro Zeile: <code>slot: ASIN-A | ASIN-B</code> (bis zu 4 Varianten). Für diese Ersatzliste (<code>[amz_produkt slot="slot"]</code>) bekommt jeder Artikel fest eine Variante, ohne Cookie und ohne IP. Fällt die Variante aus, springt die Ersatzliste ein. Zeile löschen = Test beendet.</p>'
               . '<textarea name="sab_tests" rows="4" class="large-text code" placeholder="erizos: B0CNPW8Y97 | B08KGPF1ML">' . esc_textarea((string) get_option('sab_tests', '')) . '</textarea>'
               . '<h2>Bild-Tests</h2><p>Pro Zeile: <code>ASIN: 1 | 3</code>. Die Zahlen sind die Bildnummern aus der Übersicht (1 = Hauptbild). Jeder Artikel bekommt fest ein Bild, die Klicks werden je Bild gezählt (in der Tabelle unten als <code>bild-ASIN</code>). Gilt für <code>[amz_produkt]</code> und <code>[amz_bild]</code>.</p>'
               . '<textarea name="sab_bildtests" rows="3" class="large-text code" placeholder="B0CNPW8Y97: 1 | 3">' . esc_textarea((string) get_option('sab_bildtests', '')) . '</textarea>'
               . '<p><button class="button button-primary">Speichern</button></p></form>';
            echo '<h2>Ergebnis</h2>';
            $z = self::testzahlen();
            if (!$z) { echo '<p>Noch keine Klicks.</p>'; }
            else {
                echo '<table class="widefat striped"><thead><tr><th>Ersatzliste</th><th>Variante</th><th>Klicks</th><th>kamen zurück</th></tr></thead><tbody>';
                foreach ($z as $r) { echo '<tr><td>' . esc_html($r['slot']) . '</td><td>' . esc_html($r['var']) . '</td><td>' . (int) $r['n'] . '</td><td>' . (int) $r['z'] . '</td></tr>'; }
                echo '</tbody></table><p class="description">Gezählt werden Klicks, nicht Seitenaufrufe. Die Artikel verteilen sich gleichmäßig auf die Varianten, vergleiche daher erst bei genügend Klicks.</p>';
            }
            echo '</details>';
        } elseif ($tab === 'einstellungen') {
            $us = (array) get_option('sab_update_status', []); $ab = SAB::update_intervall();
            echo '<p class="description"><strong>Update-Prüfung:</strong> letzte Abfrage bei GitHub ' . (!empty($us['ts']) ? 'vor ' . max(0, (int) round((time() - (int) $us['ts']) / 60)) . ' Min.' : 'noch nie') . ', dort liegt Version ' . esc_html((string) ($us['version'] ?? '?')) . ', installiert ist ' . esc_html(SAB::VERSION) . '. Abstand jetzt: ' . ($ab >= DAY_IN_SECONDS ? 'einmal am Tag' : ($ab >= 3600 ? (int) round($ab / 3600) . ' Std.' : (int) round($ab / 60) . ' Min.')) . ' (kürzer, solange oft Updates kommen). <a class="button button-small" href="' . esc_url(wp_nonce_url(admin_url('admin.php?page=sab-einstellungen&sab_update_jetzt=1'), 'sab_update_jetzt')) . '">Jetzt nach Update suchen</a></p>';
            echo self::ids_html();
            echo '<form method="post">'; wp_nonce_field('sab_speichern');
            echo '<input type="hidden" name="sab_tab" value="einstellungen"><input type="hidden" name="sab_form" value="einstellungen">';
            $fest = defined('SAB_CLIENT_ID') && defined('SAB_CLIENT_SECRET');
            echo '<h2>Amazon-Zugang (Creators API)</h2>';
            if ($fest) { echo '<p><em>Die Zugangsdaten stehen in der wp-config.php und haben Vorrang. Die Felder unten werden dann nicht benutzt.</em></p>'; }
            echo '<table class="form-table"><tr><th>Credential ID</th><td><input type="text" name="sab_client_id" class="regular-text" autocomplete="off" value="'
               . esc_attr((string) get_option('sab_client_id', '')) . '"></td></tr>'
               . '<tr><th>Credential Secret</th><td><input type="password" name="sab_client_secret" class="regular-text" autocomplete="new-password" value="" placeholder="'
               . (get_option('sab_client_secret') ? 'gespeichert, leer lassen = unverändert' : '') . '"></td></tr>'
               . '<tr><th>Partner-IDs</th><td>' . self::partner_felder_html() . '<p class="description">Pro Shop eine ID, leer lassen = dort keine. Nicht genutzte Länder einfach leer lassen.</p></td></tr>'
               . '<tr><th>Länder-Umschaltung</th><td><label><input type="checkbox" name="sab_geo" value="1"' . (get_option('sab_geo') === '1' ? ' checked' : '') . '> Amazon-Links für Besucher aus anderen Ländern auf deren Amazon-Shop (Suche nach dem Produktnamen) umstellen</label><p class="description">Erkennung nur im Browser aus Zeitzone und Browsersprache: keine IP, kein Cookie, nichts wird übertragen. Wirkt nur mit je einer Partner-ID pro Land (oben, Zeile <code>ca=…</code>, <code>com.au=…</code>); auf Slughelp sind die bisherigen IDs vorbelegt. Fehlt etwas, bleibt der normale Link.</p><p><label><input type="checkbox" name="sab_geo_angem" value="1"' . (get_option('sab_geo_angem', '0') === '1' ? ' checked' : '') . '> Auch für angemeldete Benutzer umleiten (zum Testen)</label></p><p class="description">Aus (Standard): Wer angemeldet ist, sieht immer den Original-Link im Artikel. Besucher werden unabhängig davon umgeleitet.</p></td></tr>'
               . '<tr><th>Weitere Partner-IDs</th><td><textarea name="sab_tags_extra" rows="3" class="regular-text code">' . esc_textarea((string) get_option('sab_tags_extra', ''))
               . '</textarea><p class="description">Eine ID pro Zeile, zum Beispiel <code>cpflanzhilfe-21</code> (optional mit Notiz dahinter). Nur diese IDs darf ein Platzhalter mit <code>tag="…"</code> oder <code>tracking_id="…"</code> statt der Standard-ID benutzen. Der Umbau übernimmt sie so.</p></td></tr>'
               . '<tr><th>eBay-Kampagnen-IDs</th><td><textarea name="sab_ebay_ids" rows="3" class="regular-text code">' . esc_textarea((string) get_option('sab_ebay_ids', ''))
               . '</textarea><p class="description">Eine Kampagnen-ID (campid) pro Zeile, die erste ist der Standard. Beispiel: <code>5338619899 Standard</code>. Sie gilt, wenn bei einem eBay-Link keine eigene <code>campid</code> steht.</p></td></tr>'
               . '<tr><th>Pflichthinweis</th><td><label><input type="checkbox" name="sab_hinweis_auto" value="1"' . (get_option('sab_hinweis_auto') === '1' ? ' checked' : '')
               . '> automatisch im Fuß jeder Seite mit Partnerlinks</label><br><input type="text" name="sab_hinweis_text" class="large-text" placeholder="leer = Standardsatz je Land" value="'
               . esc_attr((string) get_option('sab_hinweis_text', '')) . '"></td></tr>'
               . '<tr><th>Nur in einem anderen Store</th><td><textarea name="sab_heimat_liste" rows="3" cols="40" class="code" placeholder="B0XXXXXXXX = com">' . esc_textarea((string) get_option('sab_heimat_liste', '')) . '</textarea><p class="description">Produkte, die es im Standard-Store dieser Seite nicht gibt (z. B. nur auf amazon.com). Eine ASIN je Zeile, Land dahinter (com, co.uk, ca …) oder weglassen, dann sucht das Plugin. Bild und Link kommen dann live von diesem Store (Bild höchstens 1 Tag zwischengespeichert), die Länder-Umschaltung lässt den Link in Ruhe. Dafür muss für das Land eine Partner-ID eingetragen sein.</p></td></tr>'
               . '<tr><th>Allgemeine Linktexte</th><td><textarea name="sab_generische_linktexte" rows="3" cols="40" placeholder="Offer on Amazon&#10;Zum Shop vor Ort">' . esc_textarea((string) get_option('sab_generische_linktexte', '')) . '</textarea><p class="description">Ein Linktext je Zeile, der nie als Produkttitel gilt (Standard: Angebot/Offer/Click/Hier … bei Amazon, mehrsprachig). Der Titel kommt dann aus dem Satz vor dem Link.</p></td></tr>'
               . '<tr><th>Karten-Design</th><td><label><input type="checkbox" name="sab_karten_css" value="1"' . (get_option('sab_karten_css') !== '0' ? ' checked' : '')
               . '> kleines Karten-Design für <code>[amz_produkt]</code> laden (weißer Kasten, grüner Button)</label></td></tr>'
               . '<tr><th>Eigene Produktbilder</th><td><textarea name="sab_eigenbilder" rows="3" class="large-text code" placeholder="B0ABCDEFGH | 1234">' . esc_textarea((string) get_option('sab_eigenbilder', '')) . '</textarea><p class="description">Eine Zeile pro Produkt: <code>ASIN | Mediathek-ID oder Bildadresse</code>. Karten dieses Produkts zeigen dann dein Bild statt des Amazon-Bilds (der Link bleibt der Amazon-Link). Einzeln geht auch im Artikel: <code>[amz_karte asin="…" eigenbild="1234"]</code>.</p></td></tr>'
               . '<tr><th>Umbau bei unbekannten Produkten</th><td><label><input type="checkbox" name="sab_weg_umbauen" value="1"' . (get_option('sab_weg_umbauen', '1') === '1' ? ' checked' : '')
               . '> Produkte, die Amazon nicht mehr kennt, trotzdem umbauen: Die Stelle zeigt „Momentan nicht verfügbar“, getauscht wird später mit Vorrang im Reiter Austausch</label></td></tr>'
               . '<tr><th>Nicht verfügbar</th><td><label><input type="checkbox" name="sab_strikt" value="1"' . (get_option('sab_strikt') === '1' ? ' checked' : '')
               . '> Produkte, die Amazons Schnittstelle als „nicht verfügbar“ meldet, wie ausgefallen behandeln und durch den Ersatz aus der Liste ersetzen</label><p class="description">Aus lassen, wenn Amazon die Lieferbarkeit für einen anderen Lieferort prüft als deinen: Dann würde ein lieferbares Produkt fälschlich ersetzt.</p></td></tr>'
               . '<tr><th>Amazon-Seite (kein Produkt)</th><td><textarea name="sab_amz_seiten" rows="3" class="large-text code" placeholder="https://www.amazon.de/b?node=123*">' . esc_textarea((string) get_option('sab_amz_seiten', '')) . '</textarea><p class="description">Ausnahmeliste: Amazon-Adressen ohne Produkt, die gewollt sind (eine pro Zeile, am Ende * erlaubt). Die Amazon-Startseite und Rezensionsseiten (/product-reviews/ASIN) gelten ohnehin als in Ordnung; das Plugin ergänzt dort beim Umbau die Partner-ID des Landes und <code>rel="sponsored nofollow noopener"</code>. Empfohlen: voller Link <code>https://www.amazon.de/?tag=ID</code> statt Kurzlink. Baustein für Rezensionen: <code>[amz_rezension asin="ASIN" land="co.uk"]Rezensionen ansehen[/amz_rezension]</code>. Es werden keine Rezensionstexte gespeichert.</p></td></tr>'
               . '<tr><th>WordPress-Mails zu Plugin-Updates</th><td><label><input type="checkbox" name="sab_update_mail" value="1"' . (get_option('sab_update_mail') === '1' ? ' checked' : '') . '> Mails über erfolgreiche automatische Plugin- und Theme-Updates weiterhin senden</label><p class="description">Aus (Standard): WordPress verschickt keine Mail mehr über erfolgreiche automatische Plugin- und Theme-Updates. Das gilt für alle Plugins und Themes dieser Webseite, nicht nur für dieses. Mails über fehlgeschlagene Updates bleiben an.</p></td></tr>'
               . '<tr><th>Wochenbericht</th><td><input type="email" name="sab_mail_an" class="regular-text" placeholder="leer = keine Mail" value="' . esc_attr((string) get_option('sab_mail_an', '')) . '"><p class="description">Einmal pro Woche eine Mail mit Klicks, Ausfällen und Seiten mit vielen Partnerlinks. An dieselbe Adresse gehen sofort Meldungen, wenn ein Produkt ausfällt oder die Amazon-Schnittstelle nicht antwortet.</p></td></tr>'
               . '<tr><th>Preis-Test</th><td><label><input type="checkbox" name="sab_preis_test" value="1"' . (get_option('sab_preis_test') === '1' ? ' checked' : '')
               . '> A/B-Test: Karte ohne Preis (A) gegen Karte mit Preis (B)</label><p class="description">Jeder Artikel bekommt fest eine Variante; Auswertung unter A/B-Tests als „preis-test“. Hat Vorrang vor dem Button-Test.</p></td></tr>'
               . '<tr><th>Button-Test</th><td><input type="text" name="sab_btn_a" class="regular-text" placeholder="Text A, z. B. Ver oferta en Amazon" value="' . esc_attr((string) get_option('sab_btn_a', '')) . '"> '
               . '<input type="text" name="sab_btn_b" class="regular-text" placeholder="Text B, z. B. Ver precio en Amazon" value="' . esc_attr((string) get_option('sab_btn_b', '')) . '">'
               . '<p class="description">Beide ausfüllen = A/B-Test der Button-Texte (jeder Artikel bekommt fest einen Text; Auswertung unter A/B-Tests als „button-test“). Leer lassen = Standardtext. Gilt nur für Boxen ohne eigenen Text.</p></td></tr>'
               . '<tr><th>Standardland</th><td>' . self::land_auswahl_html() . ' <span class="description">Fehlt dort die Partner-ID, nimmt das Plugin automatisch das erste Land mit ID.</span></td></tr></table>'
               . '<p class="description">Hinweis: Das Secret wird in der Datenbank gespeichert (und taucht in Datenbank-Sicherungen auf). Sicherer ist die wp-config.php.</p>'
               . '<p><button class="button button-primary">Speichern</button></p></form>';
        } else {
            echo '<h2>Hilfe</h2><ul style="list-style:disc;margin-left:1.5em;max-width:60em">'
               . '<li><code>[amz_produkt slot="name"]</code>: Bild, Name und Textlink aus einer Ersatzliste (empfohlen). Zwischen <code>[amz_produkt]…[/amz_produkt]</code> kann der bisherige HTML-Code als Rückfall stehen.</li>'
               . '<li><code>[amz_bild asin="…" land="es"]</code> und <code>[amz_link asin="…"]Text[/amz_link]</code>: einzelnes Bild bzw. Textlink.</li>'
               . '<li><code>land="auto"</code>: Land nach Browsersprache. Mit Seiten-Cache bekommen alle das Land des ersten Abrufs.</li>'
               . '<li><code>[amz_hinweis]</code>: Pflichthinweis, oder automatisch im Fuß (Einstellungen).</li>'
               . '<li><strong>Produkt tauschen, wenn es nicht mehr lieferbar ist:</strong> Reiter „Austausch“ (die Regel wird dort automatisch angelegt). Gilt sofort überall.</li>'
               . '<li><strong>Favorit / Ersetzen:</strong> Kästchen in der Übersicht. Favoriten werden in Ersatzlisten bevorzugt, „Ersetzen“ rutscht ans Ende und steht unter „Ausfälle und Wartung“.</li>'
               . '<li><strong>Umbau:</strong> Reiter „Umbau“ wandelt feste Amazon-Links in Artikeln in Plugin-Platzhalter um (mit Sicherung und Rückgängig).</li>'
               . '<li><strong>A/B-Test:</strong> Reiter „A/B-Tests“. Jeder Artikel bekommt fest eine Variante, Klicks werden je Variante gezählt.</li>'
               . '<li>Bilder, Links und Titel werden höchstens 1 Tag zwischengespeichert. Alle Amazon-Links tragen <code>rel="sponsored nofollow noopener"</code>. Die Klickmessung nutzt keine Cookies und keine IP.</li>'
               . '</ul>';
        }
        echo '</div>';
    }

}
