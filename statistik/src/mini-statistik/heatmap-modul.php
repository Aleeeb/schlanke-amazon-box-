<?php
/**
 * Heatmap-Modul der 1AB-Test-Statistik (ab 0.63.0, übernommen aus 1AB Affiliate Help).
 *
 * Was gespeichert wird: je Seite, Tag und Gerät (Computer/Handy) nur Zähler. Lesetiefe (wie weit nach unten gelesen),
 * Verweilsekunden je Zwanzigstel der Seite und Klickstellen in einem groben Raster (20 × 50 Felder).
 * Keine IP, kein Cookie, keine Besucherkennung, kein Fingerabdruck. Deshalb passt das Modul auch in die spätere Fassung „Pure“.
 *
 * Gleiche Tabelle wie bisher ({prefix}sab_heat) und gleicher Schalter wie bisher (Option sab_heat, '0' = aus):
 * die bisher von 1AB Affiliate Help gesammelten Daten bleiben sichtbar, nichts muss umgezogen werden.
 *
 * Zusammenspiel mit 1AB Affiliate Help (ab 0.94.0): Affiliate Help fragt MS_Heatmap::uebernimmt(). Ist die Antwort ja,
 * gibt es kein eigenes Heatmap-Skript und keine eigene Heatmap-Anzeige mehr aus. Ältere Affiliate-Help-Versionen
 * und Seiten aus dem Seiten-Cache bringen ihr Skript noch mit; dann schweigt das Skript dieses Moduls auf dieser Seite
 * (es erkennt das alte Skript), damit nichts doppelt gezählt wird.
 */
if (!defined('ABSPATH')) exit;

class MS_Heatmap {
    const TAGE = 90;              // so lange bleiben die Zähler (wie bisher)
    const OPT = 'sab_heat';       // gemeinsamer Schalter mit 1AB Affiliate Help
    const DB_OPT = 'ms_heat_db';  // Tabelle angelegt?
    const MARKE_ALT = 'hm:1,pfad'; // steht nur im Heatmap-Skript von 1AB Affiliate Help

    static function init() {
        add_action('rest_api_init', [__CLASS__, 'routes']);
        add_action('wp_footer', [__CLASS__, 'skript'], 98);
        add_action('wp_footer', [__CLASS__, 'overlay'], 101);
        add_action('admin_bar_menu', [__CLASS__, 'leiste'], 91);
        add_action('admin_init', [__CLASS__, 'tabelle']);
    }

    /** Heatmap eingeschaltet? (gemeinsamer Schalter, Standard an) */
    static function an() { return get_option(self::OPT, '1') !== '0'; }

    /** Für 1AB Affiliate Help: übernimmt die Statistik Erfassung und Anzeige? Mit dem Filter ms_heatmap_uebernehmen (false) lässt sich das zurückdrehen. */
    static function uebernimmt() { return (bool)apply_filters('ms_heatmap_uebernehmen', true); }

    static function tabelle_name() { global $wpdb; return $wpdb->prefix . 'sab_heat'; }

    /** Legt die Tabelle an, falls sie fehlt (gleicher Aufbau wie in 1AB Affiliate Help; vorhandene Daten bleiben). */
    static function tabelle($erzwingen = false) {
        global $wpdb;
        if (!isset($wpdb) || (!$erzwingen && get_option(self::DB_OPT) === '1')) return;
        if (!function_exists('dbDelta')) require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $th = self::tabelle_name();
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
        update_option(self::DB_OPT, '1', false);
    }

    static function routes() {
        register_rest_route('mini-statistik/v1', '/heat', [
            ['methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => [__CLASS__, 'messen']],
            ['methods' => 'GET', 'permission_callback' => function () { return current_user_can('edit_posts'); }, 'callback' => [__CLASS__, 'lesen_rest']],
        ]);
    }

    static function pfad_sauber($url) {
        $p = (string)wp_parse_url((string)$url, PHP_URL_PATH);
        return preg_match('#^/[A-Za-z0-9/_.,~%+@:-]*$#', $p) ? substr($p, 0, 190) : '';
    }

    /** Angemeldete Redaktion? Auch bei Seiten aus dem Cache, denn das Anmelde-Cookie kommt mit der Messung mit (wird nur geprüft, nie gespeichert). */
    static function ist_redaktion() {
        if (function_exists('is_user_logged_in') && is_user_logged_in() && current_user_can('edit_posts')) return true;
        if (function_exists('wp_validate_auth_cookie') && function_exists('user_can')) {
            $uid = (int)wp_validate_auth_cookie('', 'logged_in');
            if ($uid > 0 && user_can($uid, 'edit_posts')) return true;
        }
        return false;
    }

    /** Obergrenze je Minute für die ganze Seite (ohne IP): schützt die Datenbank. Filter ms_heat_je_minute, Standard 600. */
    static function erlaubt() {
        $max = (int)apply_filters('ms_heat_je_minute', 600);
        if ($max < 1) return true;
        $k = 'ms_heat_rate_' . gmdate('YmdHi'); $n = (int)get_transient($k);
        if ($n >= $max) return false;
        set_transient($k, $n + 1, 120);
        return true;
    }

    static function messen($req) {
        $leer = class_exists('WP_REST_Response') ? new WP_REST_Response(null, 204) : null;
        if (!self::an() || self::ist_redaktion()) return $leer;
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if ($ua === '' || preg_match('/bot|crawl|spider|slurp|headless|preview|python|curl|wget|lighthouse/i', $ua)) return $leer;
        $d = json_decode((string)$req->get_body(), true);
        if (!is_array($d) || !self::erlaubt()) return $leer;
        self::speichern($d);
        return $leer;
    }

    /** Zerlegt eine Messung in Zähler-Zeilen [typ, px, py, n, s]. Werte außerhalb des Rasters werden verworfen. */
    static function zeilen(array $d) {
        $z = [];
        if (!empty($d['f'])) {   // erste Meldung dieses Seitenaufrufs: Aufruf und Lesetiefe
            $z[] = ['v', 0, 0, 1, 0];
            for ($b = 0, $max = max(0, min(19, (int)($d['r'] ?? 0))); $b <= $max; $b++) $z[] = ['r', 0, $b, 1, 0];
        }
        $sum = 0;
        foreach (array_slice((array)($d['z'] ?? []), 0, 20, true) as $b => $sek) {
            $b = (int)$b; $sek = min(900 - $sum, max(0, (int)$sek));
            if ($b < 0 || $b > 19 || $sek < 1) continue;
            $sum += $sek; $z[] = ['z', 0, $b, 1, $sek];
        }
        foreach (array_slice((array)($d['k'] ?? []), 0, 20) as $k) {
            if (is_array($k) && count($k) === 2) $z[] = ['k', max(0, min(19, (int)$k[0])), max(0, min(49, (int)$k[1])), 1, 0];
        }
        return $z;
    }

    static function speichern(array $d) {
        global $wpdb;
        if (!isset($wpdb) || !self::an()) return;
        $pfad = self::pfad_sauber((string)($d['pfad'] ?? ''));
        if ($pfad === '') return;
        $z = self::zeilen($d);
        if (!$z) return;
        if (get_option(self::DB_OPT) !== '1') self::tabelle();
        $dev = ($d['dev'] ?? '') === 'm' ? 'm' : 'd'; $tag = gmdate('Y-m-d');
        $t = self::tabelle_name(); $teile = [];
        foreach ($z as [$typ, $px, $py, $n, $sek]) $teile[] = $wpdb->prepare('(%s,%s,%s,%s,%d,%d,%d,%d)', $tag, $pfad, $dev, $typ, $px, $py, $n, $sek);
        $wpdb->query("INSERT INTO $t (tag, pfad, dev, typ, px, py, n, s) VALUES " . implode(',', $teile) . ' ON DUPLICATE KEY UPDATE n = n + VALUES(n), s = s + VALUES(s)');
        if (!get_transient('sab_heat_auf')) {   // einmal am Tag: Zähler älter als 90 Tage löschen (gleicher Merker wie in Affiliate Help)
            set_transient('sab_heat_auf', 1, 86400);
            $wpdb->query($wpdb->prepare("DELETE FROM $t WHERE tag < %s", gmdate('Y-m-d', time() - self::TAGE * 86400)));
        }
    }

    /** Daten einer Seite: v = Aufrufe, r = Anteil, der das Zwanzigstel erreicht, z = mittlere Sekunden je Aufruf, k = Klickpunkte [x, y, n], t = Aufrufe je Tag. */
    static function lesen($pfad, $dev = '', $tage = self::TAGE) {
        global $wpdb;
        $pfad = self::pfad_sauber((string)$pfad);
        $dev = in_array($dev, ['d', 'm'], true) ? $dev : '';
        $out = ['v' => 0, 'r' => array_fill(0, 20, 0), 'z' => array_fill(0, 20, 0), 'k' => [], 't' => []];
        if (!isset($wpdb) || $pfad === '') return $out;
        $t = self::tabelle_name(); $von = gmdate('Y-m-d', time() - (int)$tage * 86400);
        $args = $dev ? [$pfad, $von, $dev] : [$pfad, $von];
        $rows = (array)$wpdb->get_results($wpdb->prepare("SELECT typ, px, py, SUM(n) n, SUM(s) s FROM $t WHERE pfad = %s AND tag >= %s" . ($dev ? ' AND dev = %s' : '') . ' GROUP BY typ, px, py', ...$args), ARRAY_A);
        foreach ($rows as $r) if ($r['typ'] === 'v') $out['v'] += (int)$r['n'];
        foreach ($rows as $r) {
            $n = (int)$r['n']; $px = (int)$r['px']; $py = (int)$r['py'];
            if ($r['typ'] === 'r' && $py < 20 && $out['v'] > 0) $out['r'][$py] = round($n / $out['v'], 3);
            elseif ($r['typ'] === 'z' && $py < 20 && $out['v'] > 0) $out['z'][$py] = round((int)$r['s'] / $out['v'], 1);
            elseif ($r['typ'] === 'k') $out['k'][] = [$px, $py, $n];
        }
        foreach ((array)$wpdb->get_results($wpdb->prepare("SELECT tag, SUM(n) n FROM $t WHERE pfad = %s AND tag >= %s AND typ = 'v'" . ($dev ? ' AND dev = %s' : '') . ' GROUP BY tag ORDER BY tag', ...$args), ARRAY_A) as $r) $out['t'][(string)$r['tag']] = (int)$r['n'];
        return $out;
    }

    static function lesen_rest($req) {
        $out = self::lesen((string)wp_parse_url((string)$req->get_param('pfad'), PHP_URL_PATH), (string)$req->get_param('dev'));
        unset($out['t']);
        return new WP_REST_Response($out, 200);
    }

    /** Alle Seiten mit Heatmap-Daten: Aufrufe, Ø Lesetiefe (Prozent der Seite), Ø Sekunden, Klicks */
    static function seiten($tage = self::TAGE, $lim = 200) {
        global $wpdb;
        if (!isset($wpdb)) return [];
        $t = self::tabelle_name(); $von = gmdate('Y-m-d', time() - (int)$tage * 86400);
        $s = [];
        foreach ((array)$wpdb->get_results($wpdb->prepare("SELECT pfad, typ, SUM(n) n, SUM(s) s FROM $t WHERE tag >= %s AND typ IN ('v','r','z','k') GROUP BY pfad, typ", $von), ARRAY_A) as $r) {
            $p = (string)$r['pfad']; $s[$p] ??= ['v' => 0, 'r' => 0, 's' => 0, 'k' => 0];
            if ($r['typ'] === 'v') $s[$p]['v'] += (int)$r['n'];
            elseif ($r['typ'] === 'r') $s[$p]['r'] += (int)$r['n'];
            elseif ($r['typ'] === 'z') $s[$p]['s'] += (int)$r['s'];
            else $s[$p]['k'] += (int)$r['n'];
        }
        $o = [];
        foreach ($s as $p => $x) {
            if ($x['v'] < 1) continue;
            $o[$p] = ['v' => $x['v'], 'tiefe' => (int)min(100, round(5 * $x['r'] / $x['v'])), 'sek' => round($x['s'] / $x['v'], 1), 'k' => $x['k']];
        }
        uasort($o, function ($a, $b) { return $b['v'] <=> $a['v']; });
        return array_slice($o, 0, $lim, true);
    }

    // ---------- Frontend: kleines Zählskript (inline, keine Datei, keine fremde Adresse) ----------

    static function skript() {
        if (!self::an() || is_admin() || (function_exists('is_user_logged_in') && is_user_logged_in())) return;
        if ((function_exists('is_preview') && is_preview()) || (function_exists('is_customize_preview') && is_customize_preview()) || (function_exists('is_feed') && is_feed()) || (function_exists('is_404') && is_404())) return;
        echo self::skript_html(home_url('/?rest_route=/mini-statistik/v1/heat'));
    }

    /** Das Skript selbst (ohne Cookie, ohne Speicher im Browser außer dem Lesen der Markierung „eigenes Gerät“ der Statistik). */
    static function skript_html($u) {
        return '<script>(function(){if(navigator.doNotTrack==="1")return;try{if(localStorage.getItem("ms_off"))return}catch(e){}'
            . 'var U=' . wp_json_encode($u) . ',D=document.documentElement,hz={},hk=[],tf=0,hs=0,hf=1,dv=innerWidth<768?"m":"d";'
            // Steht das alte Heatmap-Skript von 1AB Affiliate Help auf der Seite (ältere Version oder Seite aus dem Cache), zählt nur das alte: keine doppelte Erfassung
            . 'function alt(){var s=document.scripts,i;for(i=0;i<s.length;i++)if((s[i].text||"").indexOf("hm:"+"1,pfad")>-1)return 1;return 0}'
            . 'function dh(){return Math.max(D.scrollHeight,document.body?document.body.scrollHeight:0,1)}'
            . 'function bd(y){return Math.max(0,Math.min(19,Math.floor(y/dh()*20)))}'
            . 'setInterval(function(){if(document.visibilityState!=="visible"||hs>=900)return;hs++;var b=bd(scrollY+innerHeight/2);hz[b]=(hz[b]||0)+1;tf=Math.max(tf,bd(scrollY+innerHeight-1))},1000);'
            . 'document.addEventListener("click",function(e){if(hk.length<20)hk.push([Math.min(19,Math.floor(e.pageX/Math.max(D.clientWidth,1)*20)),Math.min(49,Math.floor(e.pageY/dh()*50))])},true);'
            . 'function HS(){if((!hs&&!hk.length)||alt())return;var o={pfad:location.pathname,dev:dv,z:hz,k:hk};if(hf){o.f=1;o.r=tf;hf=0}try{navigator.sendBeacon(U,new Blob([JSON.stringify(o)],{type:"text/plain"}))}catch(e){}hz={};hk=[];hs=0}'
            . 'addEventListener("pagehide",HS);document.addEventListener("visibilitychange",function(){if(document.visibilityState==="hidden")HS()});})();</script>';
    }

    // ---------- Anzeige auf der Seite selbst (nur angemeldete Redaktion, nur mit ?ms_heat=1 oder dem alten ?sab_heat=1) ----------

    static function leiste($bar) {
        if (!is_object($bar) || is_admin() || !self::an() || !current_user_can('edit_posts')) return;
        $an = isset($_GET['ms_heat']) || isset($_GET['sab_heat']);
        $url = $an ? remove_query_arg(['ms_heat', 'sab_heat']) : add_query_arg('ms_heat', '1');
        $eltern = (method_exists($bar, 'get_node') && $bar->get_node('ms-statistik')) ? 'ms-statistik' : false;
        $bar->add_node(['id' => 'ms-heat', 'parent' => $eltern, 'title' => $an ? 'Heatmap ausblenden' : 'Heatmap dieser Seite zeigen', 'href' => $url]);
    }

    static function overlay() {
        if (!(isset($_GET['ms_heat']) || isset($_GET['sab_heat'])) || !function_exists('is_user_logged_in') || !is_user_logged_in() || !current_user_can('edit_posts')) return;
        $u = home_url('/?rest_route=/mini-statistik/v1/heat'); $nonce = wp_create_nonce('wp_rest');
        echo '<script>(function(){var U=' . wp_json_encode($u) . ',N=' . wp_json_encode($nonce) . ',P=location.pathname,dev="",box=null,pan=null;'
           . 'function dh(){return Math.max(document.documentElement.scrollHeight,document.body.scrollHeight)}'
           . 'function go(){fetch(U+"&pfad="+encodeURIComponent(P)+(dev?"&dev="+dev:""),{headers:{"X-WP-Nonce":N},credentials:"same-origin"}).then(function(r){return r.json()}).then(draw)}'
           . 'function draw(d){if(box)box.remove();var H=dh(),W=document.documentElement.clientWidth,mx=Math.max.apply(null,d.z.concat([1]));'
           . 'box=document.createElement("div");box.style.cssText="position:absolute;left:0;top:0;width:"+W+"px;height:"+H+"px;pointer-events:none;z-index:99990";'
           . 'd.z.forEach(function(z,i){var t=z/mx,b=document.createElement("div");b.style.cssText="position:absolute;left:0;right:0;top:"+(i*5)+"%;height:5%;background:hsla("+Math.round(220-t*220)+",90%,50%,"+(0.12+t*0.3)+");border-top:1px dashed rgba(0,0,0,.15)";'
           . 'b.innerHTML="<span style=\"position:absolute;right:6px;top:2px;background:rgba(0,0,0,.72);color:#fff;font:12px/1.3 sans-serif;padding:2px 6px;border-radius:3px\">"+Math.round((d.r[i]||0)*100)+" % erreichen · Ø "+z.toFixed(1).replace(".",",")+" s</span>";box.appendChild(b)});'
           . 'var km=Math.max.apply(null,d.k.map(function(k){return k[2]}).concat([1]));'
           . 'd.k.forEach(function(k){var s=10+Math.round(24*k[2]/km),c=document.createElement("div");c.style.cssText="position:absolute;border-radius:50%;background:rgba(220,0,0,.45);box-shadow:0 0 8px rgba(220,0,0,.6);width:"+s+"px;height:"+s+"px;left:calc("+(k[0]*5+2.5)+"% - "+s/2+"px);top:calc("+(k[1]*2+1)+"% - "+s/2+"px)";c.title=k[2]+" Klick(s)";box.appendChild(c)});'
           . 'document.body.appendChild(box);'
           . 'if(!pan){pan=document.createElement("div");pan.style.cssText="position:fixed;right:12px;bottom:12px;z-index:99991;background:#fff;color:#111;font:13px/1.4 sans-serif;padding:10px 12px;border-radius:8px;box-shadow:0 2px 12px rgba(0,0,0,.3);max-width:260px";document.body.appendChild(pan)}'
           . 'pan.innerHTML="<b>Heatmap</b> · "+d.v+" Aufrufe (90 Tage)<br>Streifen: blau = kurz, rot = lange gelesen. Punkte: Klicks.<br>"+["","d","m"].map(function(x,i){return "<a href=\"#\" data-d=\""+x+"\" style=\"margin-right:8px;"+(dev===x?"font-weight:700":"")+"\">"+["Alle","Computer","Handy"][i]+"</a>"}).join("")+(d.v<30?"<br><i>Noch wenige Daten.</i>":"");'
           . 'pan.querySelectorAll("a").forEach(function(a){a.onclick=function(e){e.preventDefault();dev=a.getAttribute("data-d");go()}})}'
           . 'addEventListener("load",go);})();</script>';
    }

    // ---------- Anzeige im Backend: Liste aller Seiten und Einzelheiten je Seite ----------

    static function detail_url($pfad, $dev = '') {
        $q = ['ms_d' => 'heat', 'ms_v' => rawurlencode((string)$pfad)];
        if ($dev !== '') $q['ms_hd'] = $dev;
        return add_query_arg($q, admin_url('admin.php?page=mini-statistik'));
    }

    static function name($pfad) {
        return class_exists('Mini_Statistik') ? Mini_Statistik::pg_name($pfad, Mini_Statistik::own_host(), false) : $pfad;
    }

    /** Reiter „Heatmap“: alle Seiten mit Daten, jede Zeile führt in die Einzelheiten */
    static function reiter() {
        $s = self::seiten();
        $h = '<div class="ms-card"><h2>Heatmap <small>(letzte ' . self::TAGE . ' Tage, nur diese Website)</small></h2>';
        if (!self::an()) $h .= '<p class="ms-note">Die Heatmap ist ausgeschaltet (Option <code>sab_heat</code> = 0).</p>';
        if (!$s) return $h . '<p class="ms-note">Noch keine Heatmap-Daten. Sie entstehen, sobald Besucher Seiten lesen (ohne Cookie, ohne IP).</p></div>';
        $h .= '<table class="ms-tbl ms-fit ms-stack"><thead><tr><th>Seite</th><th class="num">Aufrufe</th><th class="num">Ø Lesetiefe</th><th class="num">Ø Zeit</th><th class="num">Klicks</th></tr></thead><tbody>';
        foreach ($s as $p => $x) {
            $h .= '<tr><td class="ms-pgc"><a class="ms-dl" href="' . esc_url(self::detail_url($p)) . '">' . esc_html(self::name($p)) . '</a><br><span class="ms-note">' . esc_html($p) . '</span></td>'
                . '<td class="num" data-l="Aufrufe">' . (int)$x['v'] . '</td><td class="num" data-l="Ø Lesetiefe">' . (int)$x['tiefe'] . ' %</td><td class="num" data-l="Ø Zeit">' . esc_html(self::zeit($x['sek'])) . '</td><td class="num" data-l="Klicks">' . (int)$x['k'] . '</td></tr>';
        }
        return $h . '</tbody></table><p class="ms-note">Seitenname anklicken: Lesetiefe, Verweildauer je Abschnitt, Klickkarte und Verlauf. Gespeichert werden nur Zähler je Seite, Tag und Gerät.</p></div>';
    }

    static function zeit($s) {
        $s = (int)round((float)$s);
        return $s < 60 ? $s . ' s' : floor($s / 60) . ' min ' . ($s % 60) . ' s';
    }

    /** Einzelheiten einer Seite (Drill-down) */
    static function detail($pfad, $dev = '', $zurueck = '') {
        $pfad = self::pfad_sauber((string)$pfad);
        $dev = in_array($dev, ['d', 'm'], true) ? $dev : '';
        $zurueck = $zurueck !== '' ? $zurueck : admin_url('admin.php?page=mini-statistik');
        $h = '<div class="ms-dd-kopf ms-card"><a class="button ms-zurueck" href="' . esc_url($zurueck) . '" data-ms-zurueck="1">← Zurück</a> <span class="ms-note">Auswertung › Heatmap</span>';
        if ($pfad === '') return $h . '<h2>Unbekannte Seite</h2></div>';
        $d = self::lesen($pfad, $dev);
        $ansehen = add_query_arg('ms_heat', '1', home_url($pfad));
        $h .= '<h2 class="ms-dd-titel">' . esc_html(self::name($pfad)) . '</h2><p class="ms-note">' . esc_html($pfad) . ' · letzte ' . self::TAGE . ' Tage · <a href="' . esc_url($ansehen) . '" target="_blank" rel="noopener">Heatmap auf der Seite ansehen ↗</a></p><p class="ms-dd-wahl">';
        foreach (['' => 'Alle Geräte', 'd' => 'Computer', 'm' => 'Handy'] as $k => $l) $h .= $k === $dev ? '<b class="ms-chip ms-on">' . $l . '</b> ' : '<a class="ms-chip" href="' . esc_url(self::detail_url($pfad, $k)) . '">' . $l . '</a> ';
        $h .= '</p></div>';
        $tiefe = 0; foreach ($d['r'] as $r) $tiefe += $r;
        $sek = array_sum($d['z']); $kl = 0; foreach ($d['k'] as $k) $kl += $k[2];
        $h .= '<div class="ms-kpis"><div class="ms-kpi"><b>' . (int)$d['v'] . '</b><span>Aufrufe</span></div><div class="ms-kpi"><b>' . ($d['v'] ? (int)min(100, round(5 * $tiefe)) . ' %' : '–') . '</b><span>Ø Lesetiefe</span></div><div class="ms-kpi"><b>' . ($d['v'] ? esc_html(self::zeit($sek)) : '–') . '</b><span>Ø Zeit je Aufruf</span></div><div class="ms-kpi"><b>' . (int)$kl . '</b><span>Klicks (alle Stellen)</span></div></div>';
        if (!$d['v']) return $h . '<div class="ms-card"><p class="ms-note">Für diese Seite gibt es im Zeitraum noch keine Heatmap-Daten.</p></div>';
        // Lesetiefe und Verweildauer je Zwanzigstel
        $mx = max(0.1, max($d['z']));
        $h .= '<div class="ms-grid2"><div class="ms-card"><h2>Wie weit wird gelesen? <small>(je 5 % der Seite)</small></h2><table class="ms-tbl ms-fit ms-nostack ms-heat-t"><thead><tr><th>Abschnitt</th><th class="num">erreichen</th><th class="num">Ø Zeit</th></tr></thead><tbody>';
        for ($i = 0; $i < 20; $i++) {
            $t = $d['z'][$i] / $mx; $farbe = 'hsl(' . round(220 - 220 * $t) . ',70%,' . round(92 - 30 * $t) . '%)';
            $h .= '<tr><td><span class="ms-heat-b" style="background:' . $farbe . '"></span>' . ($i * 5) . '–' . ($i * 5 + 5) . ' %</td><td class="num">' . round(100 * $d['r'][$i]) . ' %</td><td class="num">' . esc_html(str_replace('.', ',', (string)$d['z'][$i])) . ' s</td></tr>';
        }
        $h .= '</tbody></table><p class="ms-note">Oben = Anfang der Seite. Farbe: blau = kurz, rot = lange gelesen.</p></div>';
        // Klickkarte: die Seite als Hochformat, jeder Punkt ein Feld des Rasters
        $km = 1; foreach ($d['k'] as $k) $km = max($km, $k[2]);
        $h .= '<div class="ms-card"><h2>Wo wird geklickt?</h2><svg class="ms-heat-k" viewBox="0 0 200 500" role="img" aria-label="Klickkarte der Seite"><rect x="0" y="0" width="200" height="500" rx="6" fill="#f6f7f7" stroke="#dcdcde"/>';
        for ($y = 1; $y < 10; $y++) $h .= '<line x1="0" x2="200" y1="' . ($y * 50) . '" y2="' . ($y * 50) . '" stroke="#e3e5e8" stroke-dasharray="3 3"/><text x="4" y="' . ($y * 50 - 3) . '" font-size="9" fill="#8c8f94">' . ($y * 10) . ' %</text>';
        foreach ($d['k'] as $k) { $r = 3 + round(9 * $k[2] / $km, 1); $h .= '<circle cx="' . ($k[0] * 10 + 5) . '" cy="' . ($k[1] * 10 + 5) . '" r="' . $r . '" fill="rgba(214,54,56,.55)" stroke="#fff" stroke-width="1"><title>' . (int)$k[2] . ' Klick(s)</title></circle>'; }
        $h .= '</svg><p class="ms-note">Größere Punkte = mehr Klicks an dieser Stelle. Die Breite entspricht dem Bildschirm, die Höhe der ganzen Seite.</p></div></div>';
        // Verlauf: Aufrufe je Tag
        $h .= self::verlauf_svg($d['t']);
        return $h;
    }

    static function verlauf_svg(array $tage) {
        $reihe = [];
        for ($i = self::TAGE - 1; $i >= 0; $i--) { $t = gmdate('Y-m-d', time() - $i * 86400); $reihe[$t] = (int)($tage[$t] ?? 0); }
        $mx = max(1, max($reihe)); $n = count($reihe); $bw = 1000 / $n; $i = 0;
        $h = '<div class="ms-card"><h2>Aufrufe mit Heatmap-Messung je Tag</h2><svg class="ms-vl" viewBox="0 0 1000 150" width="100%" preserveAspectRatio="none" role="img" aria-label="Verlauf"><line x1="0" y1="130" x2="1000" y2="130" stroke="#dcdcde"/>';
        foreach ($reihe as $t => $v) {
            $bh = round(115 * $v / $mx, 1);
            if ($v) $h .= '<rect x="' . round($i * $bw + $bw * .12, 1) . '" y="' . (130 - $bh) . '" width="' . round($bw * .76, 1) . '" height="' . max($bh, 1) . '" rx="1.5" fill="#2271b1"><title>' . esc_html(substr($t, 8, 2) . '.' . substr($t, 5, 2) . '.: ' . $v) . '</title></rect>';
            $i++;
        }
        return $h . '</svg><p class="ms-note">' . esc_html(array_key_first($reihe) . ' bis ' . array_key_last($reihe)) . ' · Spitze: ' . $mx . ' am Tag</p></div>';
    }
}
MS_Heatmap::init();
