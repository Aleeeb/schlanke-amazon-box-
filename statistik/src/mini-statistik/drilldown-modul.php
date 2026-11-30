<?php
/**
 * Drill-down der 1AB-Test-Statistik (ab 0.63.0): von jeder Zahl in die Einzelheiten und zurück.
 *
 * Aufruf über die Adresse der Auswertung mit ms_d (Art) und ms_v (Wert), z. B. ...&ms_d=seite&ms_v=beispiel.de/kaffee/
 * Arten: seite (Seite/Beitrag), produkt (Amazon-/eBay-Nummer), quelle (Herkunft, Host), land (Länderkürzel), heat (Heatmap einer Seite, siehe heatmap-modul.php).
 * Zeitraum, Seitenauswahl und „Roboter einbeziehen“ bleiben beim Hinein- und Zurückgehen erhalten.
 *
 * Reine Anzeige, rechnet aus derselben Tabelle wie die Übersicht. In der Pure-Ansicht entfällt alles,
 * was dieselben Besucher wiedererkennen müsste (Besucherzahl, Klicks je Herkunft oder Land); das steht dann grau da.
 * Kein externes JavaScript oder CSS, nichts davon kommt ins Frontend.
 */
if (!defined('ABSPATH')) exit;

class MS_Drill {
    const ARTEN = ['seite' => 'Seite', 'produkt' => 'Produkt', 'quelle' => 'Herkunft', 'land' => 'Land', 'heat' => 'Heatmap'];
    const DIREKT = 'direkt';
    static $ctx = null; // ['base' => Adresse der Auswertung, 'q' => Zeitraum usw.]

    /** Merkt sich Adresse und Zeitraum der laufenden Auswertung, damit Links den Zeitraum behalten */
    static function kontext($base, array $q) {
        self::$ctx = ['base' => (string)$base, 'q' => array_filter($q, function ($v) { return $v !== null && $v !== '' && $v !== false; })];
    }

    /** Wert prüfen; leer = ungültig */
    static function wert($art, $v) {
        $v = trim((string)$v);
        if ($art === 'produkt') return preg_match('/^[A-Za-z0-9]{1,20}$/', $v) ? strtoupper($v) : '';
        if ($art === 'land') return preg_match('/^[A-Za-z]{2}$/', $v) ? strtoupper($v) : '';
        if ($art === 'quelle') { $v = strtolower($v); if ($v === '' || $v === 'direkt / unbekannt' || $v === self::DIREKT) return self::DIREKT; return preg_match('/^[a-z0-9.\-]{1,100}$/', $v) ? $v : ''; }
        if ($art === 'seite' || $art === 'heat') { $v = preg_replace('/[\x00-\x1f\s<>"\'\\\\]/', '', $v); return ($v !== '' && strlen($v) <= 360 && ($art === 'seite' || $v[0] === '/')) ? $v : ''; }
        return '';
    }

    /** Aktuelle Anfrage (aus $_GET), oder null */
    static function anfrage() {
        $art = sanitize_key((string)($_GET['ms_d'] ?? ''));
        if (!isset(self::ARTEN[$art])) return null;
        $v = self::wert($art, wp_unslash((string)($_GET['ms_v'] ?? '')));
        return $v === '' ? null : [$art, $v];
    }

    /** Adresse der Einzelheiten; leer, wenn gerade keine Auswertung läuft */
    static function url($art, $v) {
        if (self::$ctx === null || !isset(self::ARTEN[$art])) return '';
        $v = self::wert($art, $v);
        if ($v === '') return '';
        return add_query_arg(self::$ctx['q'] + ['ms_d' => $art, 'ms_v' => rawurlencode($v)], self::$ctx['base']);
    }

    static function zurueck_url() {
        return self::$ctx === null ? '' : add_query_arg(self::$ctx['q'], self::$ctx['base']);
    }

    /** Link mit Pfeil (für Namen in Tabellen und Balken) */
    static function link($html, $art, $v, $titel = 'Einzelheiten: Verlauf, Herkunft, Klicks') {
        $u = self::url($art, $v);
        return $u === '' ? $html : '<a class="ms-dl" href="' . esc_url($u) . '" title="' . esc_attr($titel) . '">' . $html . '</a>';
    }

    /** Kleiner Knopf „›“ neben einem Seitennamen */
    static function knopf($art, $v) {
        $u = self::url($art, $v);
        return $u === '' ? '' : '<a class="ms-dk" href="' . esc_url($u) . '" title="Einzelheiten: Verlauf, Herkunft, Klicks" aria-label="Einzelheiten">›</a>';
    }

    /** Bedingungen je Art: v = Aufrufe, z = Zeit/Scrolltiefe, k = Klicks (null = in dieser Ansicht nicht zuordenbar) */
    static function bedingungen($art, $v, $w, $pure) {
        global $wpdb; $t = Mini_Statistik::table();
        if ($art === 'seite') {
            $sl = strpos($v, '/');
            if ($sl === 0) $c = $wpdb->prepare('path = %s', $v);
            else $c = $wpdb->prepare('site = %s AND path = %s', substr($v, 0, (int)$sl), $sl === false ? '/' : substr($v, (int)$sl));
            return ['v' => $c, 'z' => $c, 'k' => $c];
        }
        if ($art === 'produkt') {
            $pg = "(site, path) IN (SELECT DISTINCT site, path FROM $t WHERE kind='click' AND " . $wpdb->prepare('item = %s', $v) . " AND $w)";
            return ['v' => $pg, 'z' => $pg, 'k' => $wpdb->prepare('item = %s', $v)];
        }
        $c = $art === 'quelle' ? $wpdb->prepare('ref = %s', $v === self::DIREKT ? '' : $v) : $wpdb->prepare('cc = %s', $v);
        $gleich = $pure ? null : "(site, day, visitor) IN (SELECT site, day, visitor FROM $t WHERE kind='view' AND $c AND $w)"; // dieselben Besucher am selben Tag
        return ['v' => $c, 'z' => $gleich, 'k' => $gleich];
    }

    static function titel($art, $v, $remote) {
        if ($art === 'seite') { $sl = strpos($v, '/'); return $sl === 0 || $sl === false ? Mini_Statistik::pg_name($v) : Mini_Statistik::pg_name(substr($v, $sl), substr($v, 0, $sl), false); }
        if ($art === 'quelle') return $v === self::DIREKT ? 'Direkt / unbekannt' : Mini_Statistik::ref_name($v) . ($v !== Mini_Statistik::ref_name($v) ? ' (' . $v . ')' : '');
        if ($art === 'land') return Mini_Statistik::country_name($v);
        return $v;
    }

    /** Die Einzelheiten-Ansicht. $c: t, w (mit Zeitraum, Seite und Menschen-Filter), from, to, days, pure, remote */
    static function ansicht($art, $v, array $c) {
        global $wpdb;
        $t = $c['t']; $w = $c['w']; $pure = !empty($c['pure']);
        $b = self::bedingungen($art, $v, $w, $pure);
        $name = self::titel($art, $v, $c['remote'] ?? null);
        ob_start();
        // Kopf: zurück, Brotkrumen, Name, Zeitraum
        echo '<div class="ms-card ms-dd-kopf"><a class="button ms-zurueck" href="' . esc_url(self::zurueck_url()) . '" data-ms-zurueck="1">← Zurück zur Übersicht</a> <span class="ms-note">Auswertung › ' . esc_html(self::ARTEN[$art]) . '</span>';
        echo '<h2 class="ms-dd-titel">' . esc_html($name) . '</h2>';
        $unter = [];
        if ($art === 'seite' && strpos($v, '/') !== 0) $unter[] = '<a href="' . esc_url('https://' . $v) . '" target="_blank" rel="noopener noreferrer">' . esc_html($v) . ' ↗</a>';
        if ($art === 'produkt') { $pn = (string)$wpdb->get_var("SELECT pn FROM $t WHERE kind='click' AND {$b['k']} AND pn<>'' AND $w GROUP BY pn ORDER BY COUNT(*) DESC LIMIT 1"); if ($pn !== '') $unter[] = esc_html($pn); $unter[] = preg_match('/^\d{9,}$/', $v) ? '<a href="' . esc_url('https://www.ebay.de/itm/' . $v) . '" target="_blank" rel="noopener noreferrer">bei eBay ↗</a>' : '<a href="' . esc_url('https://www.amazon.de/dp/' . $v) . '" target="_blank" rel="noopener noreferrer">bei Amazon ↗</a>'; }
        $f = function ($d) { return date_i18n('j.n.Y', strtotime($d . ' 12:00:00')); };
        $unter[] = 'Zeitraum: ' . esc_html($c['from'] === $c['to'] ? $f($c['from']) : $f($c['from']) . ' bis ' . $f($c['to']));
        echo '<p class="ms-note">' . implode(' · ', $unter) . '</p><p class="ms-dd-wahl">';
        $q0 = self::$ctx['q'] ?? [];
        foreach (['1' => 'Heute', '7' => '7 Tage', '30' => '30 Tage', '90' => '90 Tage', '365' => '1 Jahr', '3650' => 'Alles'] as $n => $nl) {
            $on = empty($q0['von']) && (string)($q0['tage'] ?? '') === (string)$n;
            $u = add_query_arg(array_diff_key($q0, ['von' => 1, 'bis' => 1]) + ['tage' => $n, 'ms_d' => $art, 'ms_v' => rawurlencode($v)], self::$ctx['base'] ?? '');
            echo $on ? '<b class="ms-chip ms-on">' . $nl . '</b> ' : '<a class="ms-chip" href="' . esc_url($u) . '">' . $nl . '</a> ';
        }
        echo '</p></div>';

        // Kennzahlen
        $views = (int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE kind='view' AND {$b['v']} AND $w");
        $besucher = $pure ? null : (int)$wpdb->get_var("SELECT COUNT(*) FROM (SELECT DISTINCT day, visitor FROM $t WHERE kind='view' AND {$b['v']} AND $w) x");
        $zeit = $b['z'] !== null ? $wpdb->get_row("SELECT SUM(secs) s, AVG(scroll) g FROM $t WHERE kind='time' AND {$b['z']} AND $w") : null;
        $klicks = []; $kl_ext = 0;
        if ($b['k'] !== null) {
            $klicks = $wpdb->get_results("SELECT target, item, pn, label, via, COUNT(*) n FROM $t WHERE kind='click' AND {$b['k']} AND $w GROUP BY target, item, pn, label, via ORDER BY n DESC LIMIT 400");
            foreach ($klicks as $r) if (Mini_Statistik::partner($r->target) !== 'Eigene Seiten') $kl_ext += (int)$r->n;
        }
        echo '<div class="ms-kpis">';
        echo '<div class="ms-kpi"><b>' . number_format_i18n($views) . '</b><span>' . ($art === 'produkt' ? 'Aufrufe der Seiten mit diesem Produkt' : 'Aufrufe') . '</span></div>';
        echo $besucher === null ? Mini_Statistik::pure_kpi('Besucher') : '<div class="ms-kpi"><b>' . number_format_i18n($besucher) . '</b><span>Besucher (je Tag)</span></div>';
        echo '<div class="ms-kpi"><b>' . ($zeit && $views ? esc_html(Mini_Statistik::fmt_time((int)$zeit->s / $views)) : '–') . '</b><span>Ø Zeit je Aufruf</span></div>';
        echo '<div class="ms-kpi"><b>' . ($zeit && $zeit->g !== null ? round((float)$zeit->g) . ' %' : '–') . '</b><span>Ø Scrolltiefe</span></div>';
        if ($b['k'] !== null) echo '<div class="ms-kpi"><b>' . number_format_i18n($kl_ext) . '</b><span>Klicks auf externe Links</span></div><div class="ms-kpi"><b>' . ($views ? number_format_i18n(100 * $kl_ext / $views, 1) . ' %' : '–') . '</b><span>Klicks je 100 Aufrufe</span></div>';
        else echo Mini_Statistik::pure_kpi('Klicks dieser Besucher');
        echo '</div>';

        // Zeitverlauf: Aufrufe (Balken) und Klicks (Punkte)
        $gm = $c['days'] > 120;
        $reihe = [];
        foreach ($wpdb->get_results("SELECT day, COUNT(*) n FROM $t WHERE kind='view' AND {$b['v']} AND $w GROUP BY day") as $r) { $k = $gm ? substr($r->day, 0, 7) : $r->day; $reihe[$k]['v'] = ($reihe[$k]['v'] ?? 0) + (int)$r->n; }
        if ($b['k'] !== null) foreach ($wpdb->get_results("SELECT day, target, COUNT(*) n FROM $t WHERE kind='click' AND {$b['k']} AND $w GROUP BY day, target") as $r) { if (Mini_Statistik::partner($r->target) === 'Eigene Seiten') continue; $k = $gm ? substr($r->day, 0, 7) : $r->day; $reihe[$k]['k'] = ($reihe[$k]['k'] ?? 0) + (int)$r->n; }
        echo self::verlauf($reihe, $c['from'], $c['to'], $gm, $art === 'produkt' ? 'Klicks' : 'Aufrufe');

        echo '<div class="ms-grid">';
        // Herkunft
        if ($art !== 'quelle') {
            $rows = [];
            foreach ($wpdb->get_results("SELECT ref a, COUNT(*) n FROM $t WHERE kind='view' AND {$b['v']} AND $w GROUP BY ref ORDER BY n DESC LIMIT 10") as $r) $rows[] = [$r->a === '' ? 'direkt / unbekannt' : $r->a, (int)$r->n, self::url('quelle', $r->a === '' ? self::DIREKT : $r->a)];
            Mini_Statistik::bars('Herkunft', $rows);
        }
        if ($art !== 'land') {
            $rows = [];
            foreach ($wpdb->get_results("SELECT cc, COUNT(*) n FROM $t WHERE kind='view' AND cc<>'' AND {$b['v']} AND $w GROUP BY cc ORDER BY n DESC LIMIT 10") as $r) $rows[] = [trim($r->cc . ' ' . Mini_Statistik::country_name($r->cc)), (int)$r->n, self::url('land', $r->cc)];
            Mini_Statistik::bars('Länder (geschätzt)', $rows);
        }
        $dn = ['desktop' => 'Computer', 'mobil' => 'Handy', 'tablet' => 'Tablet', '' => 'unbekannt'];
        $rows = []; foreach ($wpdb->get_results("SELECT device a, COUNT(*) n FROM $t WHERE kind='view' AND {$b['v']} AND $w GROUP BY device ORDER BY n DESC") as $r) $rows[] = [$dn[$r->a] ?? $r->a, (int)$r->n];
        Mini_Statistik::bars('Geräte', $rows);
        echo '</div>';

        // Seiten (bei Produkt: wo geklickt; sonst: welche Seiten aufgerufen)
        if ($art !== 'seite') {
            if ($art === 'produkt') { $q = "SELECT site, path, COUNT(*) n FROM $t WHERE kind='click' AND {$b['k']} AND $w GROUP BY site, path ORDER BY n DESC LIMIT 25"; $sp = 'Klicks'; $ti = 'Auf welchen Seiten wird es geklickt?'; }
            else { $q = "SELECT site, path, COUNT(*) n FROM $t WHERE kind='view' AND {$b['v']} AND $w GROUP BY site, path ORDER BY n DESC LIMIT 25"; $sp = 'Aufrufe'; $ti = 'Welche Seiten werden aufgerufen?'; }
            $pr = $wpdb->get_results($q);
            echo '<div class="ms-card"><h2>' . esc_html($ti) . '</h2><table class="ms-tbl ms-fit ms-stack"><thead><tr><th>Seite</th><th class="num">' . $sp . '</th></tr></thead><tbody>';
            foreach ($pr as $r) echo '<tr><td class="ms-pgc">' . Mini_Statistik::pg_cell($r->site . $r->path) . '</td><td class="num" data-l="' . $sp . '">' . (int)$r->n . '</td></tr>';
            if (!$pr) echo '<tr><td colspan="2">Keine Daten im Zeitraum.</td></tr>';
            echo '</tbody></table></div>';
        }

        // Klicks: wohin, welches Produkt, Bild oder Text
        if ($b['k'] === null) echo Mini_Statistik::pure_karte('Klicks dieser Besucher', 'Klicks lassen sich einer Herkunft oder einem Land nur über dieselben Besucher zuordnen.', 'Klicks je Seite und je Produkt (über die Seiten oder Produkte erreichbar).');
        else {
            $agg = [];
            foreach ($klicks as $r) {
                $p = Mini_Statistik::partner($r->target);
                $nm = $r->pn !== '' ? $r->pn : ($r->label !== '' ? $r->label : ($r->item !== '' ? $r->item : $r->target));
                $k = $r->item !== '' ? 'i:' . $r->item : 'n:' . $p . '|' . strtolower($nm);
                $agg[$k] ??= ['nm' => $nm, 'p' => $p, 'item' => $r->item, 'n' => 0, 'img' => 0, 'txt' => 0, 'ziel' => $r->target];
                $agg[$k]['n'] += (int)$r->n; $agg[$k][$r->via === 'img' ? 'img' : 'txt'] += (int)$r->n;
            }
            uasort($agg, function ($a, $b) { return $b['n'] <=> $a['n']; });
            echo '<div class="ms-card"><h2>' . ($art === 'produkt' ? 'Klicks auf dieses Produkt' : 'Was wird angeklickt?') . '</h2><table class="ms-tbl ms-fit ms-stack"><thead><tr><th>Ziel</th><th>Art</th><th class="num">Klicks</th><th class="num">über Bild</th><th class="num">über Text</th></tr></thead><tbody>';
            foreach (array_slice($agg, 0, 30, true) as $x) {
                $nm = esc_html(mb_substr((string)$x['nm'], 0, 80));
                if ($x['item'] !== '' && $art !== 'produkt' && ($x['p'] === 'Amazon' || $x['p'] === 'eBay')) $nm = self::link($nm, 'produkt', $x['item']);
                echo '<tr><td class="ms-c1">' . $nm . ($x['p'] === 'Sonstige' ? '<br><span class="ms-note">' . esc_html($x['ziel']) . '</span>' : '') . '</td><td><span class="ms-pill ms-p-' . esc_attr($x['p']) . '">' . esc_html($x['p']) . '</span></td><td class="num" data-l="Klicks"><b>' . (int)$x['n'] . '</b></td><td class="num" data-l="über Bild">' . (int)$x['img'] . '</td><td class="num" data-l="über Text">' . (int)$x['txt'] . '</td></tr>';
            }
            if (!$agg) echo '<tr><td colspan="5">Keine Klicks im Zeitraum.</td></tr>';
            echo '</tbody></table></div>';
            if ($art === 'produkt') {
                $lt = []; foreach ($klicks as $r) if ($r->label !== '') $lt[$r->label] = ($lt[$r->label] ?? 0) + (int)$r->n;
                arsort($lt); $rows = []; foreach (array_slice($lt, 0, 10, true) as $l => $n) $rows[] = [$l, $n];
                if ($rows) Mini_Statistik::bars('Linktexte, die geklickt werden', $rows, '', true);
            }
        }

        // Heatmap dieser Seite (liegt auf der Website selbst)
        if ($art === 'seite') {
            $sl = strpos($v, '/'); $host = $sl ? substr($v, 0, $sl) : ''; $path = $sl === false ? '/' : substr($v, (int)$sl);
            $eigen = $c['remote'] ?? (class_exists('Mini_Statistik') ? Mini_Statistik::own_host() : '');
            if (class_exists('MS_Heatmap') && ($host === '' || preg_replace('/^www\./', '', $host) === $eigen)) {
                $u = add_query_arg(['ms_d' => 'heat', 'ms_v' => rawurlencode($path)], self::$ctx['base'] ?? '');
                echo '<div class="ms-card"><h2>Heatmap dieser Seite</h2><p>Wie weit wird gelesen, wo wird geklickt? <a class="button" href="' . esc_url($u) . '">Heatmap öffnen</a></p></div>';
            }
        }
        echo '<p class="ms-note">Alle Zahlen im gewählten Zeitraum' . ($pure ? ', Pure-Ansicht (ohne Besucherkennung)' : '') . '. Gepunktet unterstrichene Namen führen eine Ebene tiefer, „Zurück“ zur vorigen Ansicht.</p>';
        echo self::zurueck_js();
        return ob_get_clean();
    }

    /** Balken (Aufrufe) und Punkte (Klicks) je Tag oder Monat */
    static function verlauf(array $reihe, $from, $to, $monate, $haupt) {
        $voll = [];
        if (!$monate) { for ($d = strtotime($from . ' 12:00:00 UTC'), $e = strtotime($to . ' 12:00:00 UTC'); $d <= $e; $d += 86400) { $k = gmdate('Y-m-d', $d); $voll[$k] = $reihe[$k] ?? []; } }
        else { ksort($reihe); $voll = $reihe; }
        if (!$voll) $voll = [$to => []];
        $mx = 1; foreach ($voll as $x) $mx = max($mx, (int)($x['v'] ?? 0), (int)($x['k'] ?? 0));
        $n = count($voll); $bw = 1000 / $n; $i = 0; $sv = 0; $sk = 0;
        $h = '<div class="ms-card"><h2>Verlauf <small>(Balken: Aufrufe · orange Striche: Klicks auf externe Links)</small></h2><svg class="ms-vl" viewBox="0 0 1000 170" width="100%" preserveAspectRatio="none" role="img" aria-label="Verlauf"><line x1="0" y1="140" x2="1000" y2="140" stroke="#dcdcde"/>';
        foreach ($voll as $k => $x) {
            $v = (int)($x['v'] ?? 0); $kl = (int)($x['k'] ?? 0); $sv += $v; $sk += $kl;
            $lab = $monate ? substr($k, 5, 2) . '/' . substr($k, 2, 2) : substr($k, 8, 2) . '.' . substr($k, 5, 2) . '.';
            $tip = $lab . ': ' . $v . ' Aufrufe, ' . $kl . ' Klicks';
            $bh = round(120 * $v / $mx, 1);
            if ($v) $h .= '<rect class="ms-bar-v" x="' . round($i * $bw + $bw * .12, 1) . '" y="' . (140 - $bh) . '" width="' . round($bw * .76, 1) . '" height="' . max($bh, 1) . '" rx="2" fill="#2271b1"><title>' . esc_html($tip) . '</title></rect>';
            if ($kl) $h .= '<rect class="ms-vk" x="' . round($i * $bw + $bw * .12, 1) . '" y="' . round(140 - 120 * $kl / $mx - 2, 1) . '" width="' . round($bw * .76, 1) . '" height="4" rx="1" fill="#d98200"><title>' . esc_html($tip) . '</title></rect>';
            if ($n <= 31) $h .= '<text x="' . round($i * $bw + $bw / 2, 1) . '" y="156" font-size="10" text-anchor="middle" fill="#646970">' . esc_html($lab) . '</text>';
            $i++;
        }
        return $h . '</svg><p class="ms-note">' . esc_html(array_key_first($voll) . ' bis ' . array_key_last($voll)) . ' · Summe: ' . $sv . ' Aufrufe, ' . $sk . ' Klicks</p></div>';
    }

    /** „Zurück“ springt in der Browser-Geschichte zurück (gleicher Reiter, gleiche Stelle), sonst zur Übersicht */
    static function zurueck_js() {
        return '<script>(function(){document.querySelectorAll("[data-ms-zurueck]").forEach(function(a){if(a.dataset.w)return;a.dataset.w=1;a.addEventListener("click",function(e){try{if(history.length>1&&document.referrer&&new URL(document.referrer).host===location.host&&/page=mini-statistik/.test(document.referrer)){e.preventDefault();history.back();}}catch(x){}});});})();</script>';
    }
}
