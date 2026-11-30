<?php
/**
 * 1AB-Test-Statistik – Drill-down (ab 0.63): von jeder Zahl in die Einzelheiten und zurück.
 *
 * Adresse: dieselbe Auswertung plus ms_d (Art) und ms_v (Wert); Zeitraum, Seite, Filter und „Roboter einbeziehen“ bleiben erhalten.
 * Arten: seite (Seite/Beitrag), produkt, ziel (Klickziel-Domain), quelle (Herkunft), art (Herkunftsart), land, geraet, heat (Heatmap).
 * Jede Einzelansicht zeigt: Kennzahlen, Zeitverlauf, Herkunft (Quellen, Länder, Geräte), Seiten und Klicks –
 * jeweils wieder anklickbar. Mit der Pure-Ansicht werden nur Auswertungen ohne Besucherkennung gezeigt.
 * Eigenes Modul ohne Zugriff auf private Teile der Hauptklasse.
 */
if (!defined('ABSPATH')) exit;

class Mini_Statistik_Drilldown {
    const TYPEN = ['seite' => 'Seite / Beitrag', 'produkt' => 'Produkt', 'ziel' => 'Klickziel', 'quelle' => 'Quelle', 'art' => 'Herkunftsart', 'land' => 'Land', 'geraet' => 'Gerät', 'heat' => 'Heatmap'];
    const ARTEN = ['Suchmaschinen', 'Soziale Netze', 'KI-Assistenten', 'Andere Seiten', 'Direkt / unbekannt', 'Eigene Seiten (intern)'];
    const GERAETE = ['desktop' => 'Computer', 'mobil' => 'Handy', 'tablet' => 'Tablet', 'unbekannt' => 'unbekannt'];
    // Diese Parameter bleiben beim Wechsel in die Einzelheiten und zurück erhalten
    const BEHALTEN = ['tage', 'von', 'bis', 'seite', 'bots', 'vgl', 'vf', 'vb', 'f_src', 'f_dev', 'f_br', 'f_os', 'f_lg', 'f_cc'];

    /** Grundadresse der Auswertung (bei der Zentrale für eine Sende-Seite der Platzhalter REMOTE_BASE). Null = keine Links. */
    static $base = null;

    /** Prüft Art und Wert. Reine Funktion (getestet). @return array|null ['typ' => ..., 'wert' => ...] */
    static function pruefen($typ, $wert) {
        $typ = is_string($typ) ? strtolower($typ) : '';
        if (!isset(self::TYPEN[$typ]) || !is_scalar($wert)) return null;
        $w = trim((string)$wert);
        if (strlen($w) > 300) return null;
        switch ($typ) {
            case 'seite': case 'heat':
                // „site/pfad“ oder „/pfad“
                if (!preg_match('~^([a-z0-9.\-]+\.[a-z]{2,})?(/[^\s<>"\'\\\\]*)$~i', $w, $m)) return null;
                $w = strtolower($m[1] ?? '') . $m[2];
                break;
            case 'produkt': if (!preg_match('/^[A-Za-z0-9]{6,20}$/', $w)) return null; break;
            case 'ziel': case 'quelle':
                $w = strtolower($w);
                if ($typ === 'quelle' && ($w === '' || $w === 'direkt / unbekannt')) { $w = ''; break; }
                if (!preg_match('/^[a-z0-9.\-]{1,100}$/', $w)) return null;
                break;
            case 'art': if (!in_array($w, self::ARTEN, true)) return null; break;
            case 'land': $w = strtoupper($w); if (!preg_match('/^[A-Z]{2}$/', $w)) return null; break;
            case 'geraet': if (!isset(self::GERAETE[$w])) return null; break;
        }
        return ['typ' => $typ, 'wert' => $w];
    }

    /** Aktuelle Anfrage (aus $_GET); null = keine Einzelansicht. */
    static function anfrage() {
        if (!isset($_GET['ms_d'])) return null;
        return self::pruefen(sanitize_key((string)$_GET['ms_d']), wp_unslash((string)($_GET['ms_v'] ?? '')));
    }

    /** Erhaltene Parameter der aktuellen Ansicht. */
    static function behalten() {
        $q = [];
        foreach (self::BEHALTEN as $k) if (isset($_GET[$k]) && is_scalar($_GET[$k]) && (string)$_GET[$k] !== '') $q[$k] = sanitize_text_field(wp_unslash((string)$_GET[$k]));
        return $q;
    }

    /** Adresse einer Einzelansicht. Reine Funktion bei gesetzter $base und übergebenen Parametern. */
    static function url($typ, $wert, $q = null) {
        if (self::$base === null) return '';
        $q = $q ?? self::behalten();
        $q['ms_d'] = $typ; $q['ms_v'] = (string)$wert;
        return add_query_arg(array_map('rawurlencode', $q), self::$base);
    }

    /** Adresse zurück zur Übersicht (gleiche Einstellungen, ohne Einzelansicht). */
    static function zurueck_url(array $extra = []) {
        if (self::$base === null) return '';
        $q = self::behalten() + $extra;
        return $q ? add_query_arg(array_map('rawurlencode', $q), self::$base) : self::$base;
    }

    /** Link um bereits fertiges HTML. Ohne $base (z. B. Live-Ansicht) bleibt das HTML unverändert. */
    static function link($typ, $wert, $html, $titel = 'Einzelheiten ansehen') {
        $u = self::url($typ, $wert);
        return $u === '' ? $html : '<a class="ms-dd" href="' . esc_url($u) . '" title="' . esc_attr($titel) . '">' . $html . '</a>';
    }

    /** Hostnamen, die zu einer Herkunftsart gehören (aus den vorhandenen Aufrufen). */
    static function art_hosts($art, $t, $w_all) {
        global $wpdb; $hs = [];
        foreach ((array)$wpdb->get_col("SELECT DISTINCT ref FROM $t WHERE kind='view' AND $w_all") as $h) if (Mini_Statistik::ref_kind(strtolower((string)$h)) === $art) $hs[] = $wpdb->prepare('%s', $h);
        return $hs;
    }

    /**
     * SQL-Bedingungen für eine Einzelansicht.
     * 'v' = Bedingung für Aufrufe (kind='view'), 'k' = für Klicks, 'z' = für Zeitmessungen.
     * null bei 'k'/'z' heißt: nur über „dieselben Besucher am selben Tag“ erreichbar (in Pure nicht möglich).
     */
    static function bedingung($dd, $t, $w_all) {
        global $wpdb;
        $w = $dd['wert'];
        switch ($dd['typ']) {
            case 'seite':
                [$site, $path] = self::seite_teile($w);
                $c = $site !== '' ? $wpdb->prepare('site = %s AND path = %s', $site, $path) : $wpdb->prepare('path = %s', $path);
                return ['v' => $c, 'k' => $c, 'z' => $c];
            case 'produkt': return ['v' => null, 'k' => $wpdb->prepare('item = %s', $w), 'z' => null, 'nur_klick' => 1];
            case 'ziel': return ['v' => null, 'k' => $wpdb->prepare("(target = %s OR target LIKE %s)", $w, '%.' . $wpdb->esc_like($w)), 'z' => null, 'nur_klick' => 1];
            case 'quelle': return ['v' => $wpdb->prepare('ref = %s', $w), 'k' => null, 'z' => null];
            case 'art': $hs = self::art_hosts($w, $t, $w_all); return ['v' => $hs ? 'ref IN (' . implode(',', $hs) . ')' : '1=0', 'k' => null, 'z' => null];
            case 'land': return ['v' => $wpdb->prepare('cc = %s', $w), 'k' => null, 'z' => null];
            case 'geraet': $c = $wpdb->prepare('device = %s', $w === 'unbekannt' ? '' : $w); return ['v' => $c, 'k' => null, 'z' => $c];
        }
        return ['v' => '1=0', 'k' => '1=0', 'z' => '1=0'];
    }

    /** „site/pfad“ → [site, pfad]; „/pfad“ → ['', pfad]. Reine Funktion. */
    static function seite_teile($w) {
        $w = (string)$w;
        if ($w !== '' && $w[0] !== '/' && ($p = strpos($w, '/')) !== false) return [substr($w, 0, $p), substr($w, $p)];
        return ['', $w === '' ? '/' : $w];
    }

    /** Überschrift der Einzelansicht. */
    static function name($dd, $t, $w) {
        global $wpdb;
        $v = $dd['wert'];
        switch ($dd['typ']) {
            case 'seite': case 'heat': [$s, $p] = self::seite_teile($v); return Mini_Statistik::pg_name($p, $s, true);
            case 'produkt':
                $pn = $wpdb->get_var($wpdb->prepare("SELECT pn FROM $t WHERE kind='click' AND item = %s AND pn <> '' GROUP BY pn ORDER BY COUNT(*) DESC LIMIT 1", $v));
                return $pn ? (string)$pn : 'Produkt ' . $v;
            case 'quelle': return $v === '' ? 'Direkt / unbekannt' : Mini_Statistik::ref_name($v);
            case 'land': return Mini_Statistik::country_name($v);
            case 'geraet': return self::GERAETE[$v] ?? $v;
        }
        return $v;
    }

    /**
     * Einzelansicht ausgeben.
     * $k: w_all (Zeitraum + Seite), hw (Menschen-/Filterbedingung), from, to, pure
     */
    static function zeigen($dd, array $k) {
        global $wpdb;
        $t = Mini_Statistik::table();
        $w = $k['w_all'] . $k['hw']; $pure = !empty($k['pure']);
        $c = self::bedingung($dd, $t, $k['w_all']);
        $titel = self::name($dd, $t, $w);
        $o = Mini_Statistik_UI::css();

        // Kopf: Zurück, Art, Name, Zeitraum
        $o .= '<div class="ms-card"><p class="ms-krumen"><a href="' . esc_url(self::zurueck_url()) . '">← Übersicht</a> &nbsp;·&nbsp; <a href="#" onclick="history.back();return false">Zurück</a></p>';
        $o .= '<span class="ms-typ">' . esc_html(self::TYPEN[$dd['typ']]) . '</span><div class="ms-kopf"><h2>' . esc_html($titel) . '</h2>';
        if ($dd['typ'] === 'seite') { [$s_, $p_] = self::seite_teile($dd['wert']); if ($s_ !== '') $o .= '<a class="button" href="' . esc_url('https://' . $s_ . $p_) . '" target="_blank" rel="noopener">Seite öffnen</a>'; }
        if ($dd['typ'] === 'produkt') $o .= '<a class="button" href="' . esc_url((strlen($dd['wert']) === 10 ? 'https://www.amazon.de/dp/' : 'https://www.ebay.de/itm/') . $dd['wert']) . '" target="_blank" rel="noopener noreferrer">Beim Shop ansehen</a>';
        $o .= '</div><p class="ms-zr">';
        $q0 = self::behalten(); unset($q0['tage'], $q0['von'], $q0['bis']);
        $akt = (string)($_GET['tage'] ?? ''); if ($akt === '' && empty($_GET['von'])) $akt = (string)(int)Mini_Statistik::opts()['def_days'];
        foreach (['1' => 'Heute', '7' => '7 Tage', '30' => '30 Tage', '90' => '90 Tage', '365' => '1 Jahr', '3650' => 'Alles'] as $n => $nl) {
            $u = self::url($dd['typ'], $dd['wert'], ['tage' => $n] + $q0);
            $o .= ($akt === (string)$n && empty($_GET['von'])) ? '<b>' . $nl . '</b>' : '<a href="' . esc_url($u) . '">' . $nl . '</a>';
        }
        $o .= '<span class="ms-note">' . esc_html(self::datum($k['from']) . ' bis ' . self::datum($k['to'])) . '</span></p></div>';

        // Besucher-Verknüpfung: Klicks und Zeit von Besuchern, deren Aufrufe passen (nur ohne Pure)
        $vjoin = function ($vc) use ($t, $w) { return "(site, day, visitor) IN (SELECT site, day, visitor FROM $t WHERE kind='view' AND $w AND $vc)"; };
        $kc = $c['k'] ?? null; $zc = $c['z'] ?? null; $vc = $c['v'] ?? null;
        if ($kc === null && $vc !== null && !$pure) $kc = $vjoin($vc);
        if ($zc === null && $vc !== null && !$pure) $zc = $vjoin($vc);
        // Produkt/Ziel: Aufrufe = Aufrufe der Seiten, auf denen geklickt wurde
        $seiten_k = [];
        if (!empty($c['nur_klick'])) {
            foreach ((array)$wpdb->get_results("SELECT site, path, COUNT(*) n FROM $t WHERE kind='click' AND $w AND $kc GROUP BY site, path ORDER BY n DESC LIMIT 200") as $r) $seiten_k[$r->site . $r->path] = (int)$r->n;
        }

        // Kennzahlen
        $kp = [];
        if ($vc !== null) {
            $views = (int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE kind='view' AND $w AND $vc");
            $kp[] = [number_format_i18n($views), 'Seitenaufrufe'];
            if (!$pure) $kp[] = [number_format_i18n((int)$wpdb->get_var("SELECT COUNT(*) FROM (SELECT DISTINCT day, visitor FROM $t WHERE kind='view' AND $w AND $vc) x")), 'Besucher (je Tag gezählt)'];
            if ($zc !== null) { $tm = $wpdb->get_row("SELECT SUM(secs) s, AVG(scroll) g FROM $t WHERE kind='time' AND $w AND $zc"); $kp[] = [$views ? Mini_Statistik::fmt_time((int)($tm->s ?? 0) / $views) : '–', 'Ø Zeit je Aufruf']; if ($dd['typ'] === 'seite') $kp[] = [round((float)($tm->g ?? 0)) . ' %', 'Ø Scrolltiefe']; }
        }
        $kl = ['n' => 0, 'p' => 0, 'img' => 0];
        if ($kc !== null) {
            foreach ((array)$wpdb->get_results("SELECT target, via, COUNT(*) n FROM $t WHERE kind='click' AND $w AND $kc GROUP BY target, via") as $r) {
                $pp = Mini_Statistik::partner($r->target); if ($pp === 'Eigene Seiten') continue;
                $kl['n'] += (int)$r->n; if ($pp === 'Amazon' || $pp === 'eBay') $kl['p'] += (int)$r->n; if ($r->via === 'img') $kl['img'] += (int)$r->n;
            }
            $kp[] = [number_format_i18n($kl['n']), 'Klicks auf externe Links'];
            if (!empty($c['nur_klick'])) {
                $kp[] = [$kl['n'] ? round(100 * $kl['img'] / $kl['n']) . ' %' : '–', 'davon über das Bild'];
                $kp[] = [number_format_i18n(count($seiten_k)), 'Seiten mit Klicks'];
                if ($seiten_k) { $vs = self::views_der_seiten(array_keys($seiten_k), $t, $w); if ($vs) $kp[] = [number_format_i18n(100 * $kl['n'] / $vs, 1), 'Klicks je 100 Aufrufe dieser Seiten']; }
            } elseif (isset($views) && $views) $kp[] = [number_format_i18n(100 * $kl['p'] / $views, 1), 'Klicks zu Amazon/eBay je 100 Aufrufe'];
        }
        $o .= Mini_Statistik_UI::kpis($kp);

        // Zeitverlauf
        $reihe = [];
        if ($vc !== null) foreach ((array)$wpdb->get_results("SELECT day, COUNT(*) n FROM $t WHERE kind='view' AND $w AND $vc GROUP BY day") as $r) $reihe[$r->day][0] = (int)$r->n;
        if ($kc !== null) foreach ((array)$wpdb->get_results("SELECT day, COUNT(*) n FROM $t WHERE kind='click' AND $w AND $kc GROUP BY day") as $r) $reihe[$r->day][1] = (int)$r->n;
        $o .= $vc !== null ? Mini_Statistik_UI::verlauf('Zeitverlauf', Mini_Statistik_UI::reihe($reihe, $k['from'], $k['to']), 'Aufrufe', $kc !== null ? 'Klicks' : '')
                           : Mini_Statistik_UI::verlauf('Zeitverlauf (Klicks)', Mini_Statistik_UI::reihe(array_map(function ($x) { return [$x[1] ?? 0, 0]; }, $reihe), $k['from'], $k['to']), 'Klicks', '');

        // Herkunft der Aufrufe (bzw. der klickenden Besucher)
        $hv = $vc;
        if ($hv === null && $kc !== null && !$pure) $hv = "(site, day, visitor) IN (SELECT site, day, visitor FROM $t WHERE kind='click' AND $w AND $kc)";
        $o .= '<div class="ms-grid">';
        if ($hv !== null) {
            if ($dd['typ'] !== 'quelle') {
                $rows = [];
                foreach ((array)$wpdb->get_results("SELECT ref, COUNT(*) n FROM $t WHERE kind='view' AND $w AND $hv GROUP BY ref ORDER BY n DESC LIMIT 10") as $r) $rows[] = [$r->ref === '' ? 'Direkt / unbekannt' : Mini_Statistik::ref_name($r->ref), (int)$r->n, self::url('quelle', $r->ref === '' ? 'direkt / unbekannt' : $r->ref)];
                $o .= Mini_Statistik_UI::balken(!empty($c['nur_klick']) ? 'Woher kamen die Klickenden?' : 'Herkunft', $rows);
            }
            if ($dd['typ'] !== 'land') {
                $rows = [];
                foreach ((array)$wpdb->get_results("SELECT cc, COUNT(*) n FROM $t WHERE kind='view' AND cc <> '' AND $w AND $hv GROUP BY cc ORDER BY n DESC LIMIT 10") as $r) $rows[] = [trim(Mini_Statistik::flag($r->cc) . ' ' . esc_html(Mini_Statistik::country_name($r->cc))), (int)$r->n, self::url('land', $r->cc)];
                $o .= Mini_Statistik_UI::balken('Länder (geschätzt)', $rows, true);
            }
            if ($dd['typ'] !== 'geraet') {
                $rows = [];
                foreach ((array)$wpdb->get_results("SELECT COALESCE(NULLIF(device,''),'unbekannt') a, COUNT(*) n FROM $t WHERE kind='view' AND $w AND $hv GROUP BY a ORDER BY n DESC") as $r) $rows[] = [self::GERAETE[$r->a] ?? $r->a, (int)$r->n, self::url('geraet', $r->a)];
                $o .= Mini_Statistik_UI::balken('Geräte', $rows);
            }
        } else {
            $o .= '<div class="ms-card ms-pure-weg"><h2>Herkunft</h2><p class="ms-note">In der Pure-Ansicht lässt sich ein Klick keinem Aufruf zuordnen, daher keine Herkunft je Produkt oder Ziel.</p></div>';
        }
        $o .= '</div>';

        // Seiten (nicht bei Seite selbst)
        if ($dd['typ'] !== 'seite') {
            $rows = [];
            if (!empty($c['nur_klick'])) { foreach (array_slice($seiten_k, 0, 15, true) as $sp => $n) $rows[] = [esc_html(Mini_Statistik::pg_label($sp)), $n, self::url('seite', $sp)]; $tt = 'Auf diesen Seiten wurde geklickt'; }
            else { foreach ((array)$wpdb->get_results("SELECT site, path, COUNT(*) n FROM $t WHERE kind='view' AND $w AND $vc GROUP BY site, path ORDER BY n DESC LIMIT 15") as $r) $rows[] = [esc_html(Mini_Statistik::pg_label($r->site . $r->path)), (int)$r->n, self::url('seite', $r->site . $r->path)]; $tt = 'Meistgelesene Seiten'; }
            $o .= Mini_Statistik_UI::balken($tt, $rows, true);
        }

        // Klicks: Produkte und Ziele
        if ($kc !== null && empty($c['nur_klick'])) {
            $pr = []; $zi = [];
            foreach ((array)$wpdb->get_results("SELECT item, target, MAX(pn) pn, MAX(label) lb, COUNT(*) n FROM $t WHERE kind='click' AND $w AND $kc GROUP BY item, target ORDER BY n DESC LIMIT 300") as $r) {
                $pp = Mini_Statistik::partner($r->target); if ($pp === 'Eigene Seiten') continue;
                $host = strtolower(preg_replace('/^www\./', '', (string)$r->target));
                $zi[$host] = ($zi[$host] ?? 0) + (int)$r->n;
                if ($r->item !== '' && ($pp === 'Amazon' || $pp === 'eBay')) { $nm = $r->pn !== '' ? $r->pn : ($r->lb !== '' ? $r->lb : $r->item); $pr[$r->item] = [$nm . ' (' . $pp . ')', ($pr[$r->item][1] ?? 0) + (int)$r->n, self::url('produkt', $r->item)]; }
            }
            uasort($pr, function ($a, $b) { return $b[1] <=> $a[1]; }); arsort($zi);
            $o .= '<div class="ms-grid">' . Mini_Statistik_UI::balken('Geklickte Produkte', array_slice(array_values($pr), 0, 12), false, 'Keine Klicks auf erkannte Produkte.');
            $rows = []; foreach (array_slice($zi, 0, 10, true) as $h => $n) $rows[] = [$h, $n, self::url('ziel', $h)];
            $o .= Mini_Statistik_UI::balken('Klickziele', $rows, false, 'Keine Klicks auf externe Links.') . '</div>';
        } elseif ($kc === null && $vc !== null) {
            $o .= '<div class="ms-card ms-pure-weg"><h2>Klicks</h2><p class="ms-note">Pure: Klicks lassen sich keiner Herkunft, keinem Land und keinem Gerät zuordnen.</p></div>';
        }
        if (!empty($c['nur_klick']) && $kc !== null) {
            $rows = [];
            foreach ((array)$wpdb->get_results("SELECT label, COUNT(*) n FROM $t WHERE kind='click' AND label <> '' AND $w AND $kc GROUP BY label ORDER BY n DESC LIMIT 10") as $r) $rows[] = [$r->label, (int)$r->n, ''];
            $o .= Mini_Statistik_UI::balken('Linktexte', $rows);
        }

        // Seite: Heatmap
        if ($dd['typ'] === 'seite') {
            [$s_, $p_] = self::seite_teile($dd['wert']);
            $eigen = $s_ === '' || $s_ === Mini_Statistik::own_host() || Mini_Statistik::$remote !== null;
            $o .= '<div class="ms-card"><h2>Heatmap dieser Seite</h2><p>' . ($eigen
                ? '<a class="button" href="' . esc_url(self::url('heat', $p_)) . '">Heatmap öffnen</a> <span class="ms-note">Lesetiefe, Lesezeit je Abschnitt und Klickstellen (letzte 90 Tage).</span>'
                : '<span class="ms-note">Die Heatmap liegt auf der Website selbst: </span><a href="' . esc_url('https://' . $s_ . '/wp-admin/admin.php?page=mini-statistik-heatmap&ms_v=' . rawurlencode($p_)) . '" target="_blank" rel="noopener">dort öffnen</a>') . '</p></div>';
        }
        $o .= '<p class="ms-note">Alle Zahlen beziehen sich auf den gewählten Zeitraum' . ($pure ? ' (Pure-Ansicht: ohne Besucherkennung)' : '') . '. Namen und Balken antippen führt eine Ebene tiefer, „← Übersicht“ wieder zurück.</p>';
        return $o;
    }

    static function views_der_seiten(array $seiten, $t, $w) {
        global $wpdb; $in = [];
        foreach (array_slice($seiten, 0, 200) as $sp) { [$s, $p] = self::seite_teile($sp); $in[] = $wpdb->prepare('(%s, %s)', $s, $p); }
        return $in ? (int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE kind='view' AND $w AND (site, path) IN (" . implode(',', $in) . ')') : 0;
    }

    static function datum($d) { return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', (string)$d, $m) ? $m[3] . '.' . $m[2] . '.' . $m[1] : (string)$d; }
}
