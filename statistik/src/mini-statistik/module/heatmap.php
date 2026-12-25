<?php
/**
 * 1AB-Test-Statistik – Heatmap (ab 0.63, übernommen aus 1AB Affiliate Help).
 *
 * Erfassung und Anzeige liegen jetzt hier. Gespeichert wird in DERSELBEN Tabelle wie bisher ({prefix}sab_heat),
 * mit demselben Aufbau und demselben Schalter (Option sab_heat), damit keine Daten verloren gehen und beide
 * Plugins unabhängig voneinander aktualisiert werden können.
 *
 * Absprache mit 1AB Affiliate Help (ab 0.94): Gibt Mini_Statistik_Heatmap::aktiv() true zurück, erfasst Affiliate Help
 * nicht mehr und blendet seine Heatmap-Ansicht aus. Sonst macht Affiliate Help alles wie bisher.
 * Beide Speicherstellen nehmen weiter Daten an (Seiten aus einem Seiten-Cache tragen noch das alte Skript); eine Seite
 * enthält immer nur EIN Heatmap-Skript, daher wird nichts doppelt gezählt.
 *
 * Datenschutz: nur Zähler je Seite, Tag und Gerätegruppe (Handy/Computer). Keine IP, kein Cookie, keine Besucherkennung.
 * Eigenes Modul, ohne Abhängigkeit von der Besucherkennung: passt unverändert in die Fassung „Pure“.
 */
if (!defined('ABSPATH')) exit;

class Mini_Statistik_Heatmap {
    const TAGE = 90;      // so lange werden Zähler aufbewahrt und angezeigt (wie bisher)
    const ABSCHNITTE = 20; // die Seite wird in 20 Streifen geteilt
    const SPALTEN = 20; const ZEILEN = 50; // Klickraster

    static function init() {
        add_action('rest_api_init', [__CLASS__, 'routes']);
        add_action('wp_footer', [__CLASS__, 'overlay'], 101);
        add_action('admin_bar_menu', [__CLASS__, 'leiste'], 91);
    }

    static function tabelle() { global $wpdb; return $wpdb->prefix . 'sab_heat'; }

    /** Heatmap insgesamt eingeschaltet? Gleicher Schalter wie bisher in Affiliate Help (Option sab_heat, Standard an). */
    static function an() { return (string)get_option('sab_heat', '1') !== '0'; }

    /**
     * Erfasst die Statistik die Heatmap gerade wirklich? Nur dann hört 1AB Affiliate Help auf.
     * Bedingung genau wie beim Zählskript: Modus Zentrale, oder Sender mit eingetragener Zentrale.
     */
    static function aktiv() {
        if (!self::an() || !class_exists('Mini_Statistik')) return false;
        // Affiliate Help vor 0.94 kennt die Absprache nicht und würde weiter erfassen: dann bleibt es zuständig (sonst doppelt gezählt)
        if (class_exists('SAB') && !method_exists('SAB', 'heat_bei_statistik')) return false;
        $o = Mini_Statistik::opts();
        return $o['mode'] === 'hub' || ($o['mode'] === 'client' && (string)$o['hub_url'] !== '');
    }

    /** Zeigt die Statistik die Heatmap an (Leiste, Seitenansicht)? Wenn sie erfasst, oder wenn Affiliate Help gar nicht da ist. */
    static function zeigt_an() {
        return self::aktiv() || (self::an() && !class_exists('SAB'));
    }

    /** Tabelle wie in Affiliate Help anlegen (gleicher Aufbau; besteht sie schon, ändert dbDelta nichts). */
    static function tabelle_anlegen() {
        global $wpdb;
        if (!isset($wpdb)) return;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $th = self::tabelle();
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
    }

    static function routes() {
        register_rest_route('mini-statistik/v1', '/heat', [
            'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => [__CLASS__, 'rest_speichern'],
        ]);
        register_rest_route('mini-statistik/v1', '/heat-daten', [
            'methods' => 'GET', 'permission_callback' => function () { return current_user_can('edit_posts'); }, 'callback' => [__CLASS__, 'rest_lesen'],
        ]);
    }

    /** Pfad wie in Affiliate Help (pfad_sauber): nur der Pfad, nur erlaubte Zeichen, höchstens 190 Zeichen. Reine Funktion. */
    static function pfad($url) {
        $p = (string)wp_parse_url((string)$url, PHP_URL_PATH);
        return preg_match('#^/[A-Za-z0-9/_.,~%+@:-]*$#', $p) ? substr($p, 0, 190) : '';
    }

    /**
     * Prüft eine Meldung aus dem Browser und macht daraus Zählerzeilen [typ, px, py, n, s]. Reine Funktion (getestet).
     * v = Aufruf, r = Abschnitt erreicht, z = Sekunden im Abschnitt, k = Klickpunkt.
     */
    static function zeilen(array $d) {
        $z = [];
        if (!empty($d['f'])) {
            $z[] = ['v', 0, 0, 1, 0];
            for ($b = 0, $max = max(0, min(self::ABSCHNITTE - 1, (int)($d['r'] ?? 0))); $b <= $max; $b++) $z[] = ['r', 0, $b, 1, 0];
        }
        $sum = 0;
        foreach (array_slice((array)($d['z'] ?? []), 0, self::ABSCHNITTE, true) as $b => $sek) {
            $b = (int)$b; $sek = min(900 - $sum, max(0, (int)$sek));
            if ($b < 0 || $b > self::ABSCHNITTE - 1 || $sek < 1) continue;
            $sum += $sek; $z[] = ['z', 0, $b, 1, $sek];
        }
        foreach (array_slice((array)($d['k'] ?? []), 0, 20) as $k) {
            if (is_array($k) && count($k) === 2) $z[] = ['k', max(0, min(self::SPALTEN - 1, (int)$k[0])), max(0, min(self::ZEILEN - 1, (int)$k[1])), 1, 0];
        }
        return $z;
    }

    /** Gehört die Meldung zu einem angemeldeten Redakteur? (wie in Affiliate Help; auch bei zwischengespeicherten Seiten) */
    static function ist_redaktion() {
        if (function_exists('is_user_logged_in') && is_user_logged_in() && current_user_can('edit_posts')) return true;
        if (function_exists('wp_validate_auth_cookie') && function_exists('user_can')) {
            $uid = (int)wp_validate_auth_cookie('', 'logged_in');
            if ($uid > 0 && user_can($uid, 'edit_posts')) return true;
        }
        return false;
    }

    /** Obergrenze je Minute für die ganze Seite (ohne IP), gleicher Filter wie in Affiliate Help. */
    static function erlaubt() {
        $max = (int)apply_filters('sab_messungen_je_minute', 600);
        if ($max < 1) return true;
        $k = 'ms_heat_rate_' . gmdate('YmdHi'); $n = (int)get_transient($k);
        if ($n >= $max) return false;
        set_transient($k, $n + 1, 2 * MINUTE_IN_SECONDS);
        return true;
    }

    /** Nimmt die Meldung des Zählskripts an. Antwortet immer leer. Speichert auch, wenn gerade Affiliate Help zuständig ist (Seiten aus dem Cache). */
    static function rest_speichern($req) {
        $none = new WP_REST_Response(null, 204);
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (!self::an() || Mini_Statistik::is_bot($ua) || self::ist_redaktion()) return $none;
        $d = json_decode((string)$req->get_body(), true);
        if (!is_array($d) || empty($d['hm']) || !self::erlaubt()) return $none;
        self::speichern($d);
        return $none;
    }

    static function speichern(array $d) {
        global $wpdb;
        if (!isset($wpdb)) return;
        $pfad = self::pfad((string)($d['p'] ?? ($d['pfad'] ?? '')));
        if ($pfad === '') return;
        $z = self::zeilen($d);
        if (!$z) return;
        $dev = ($d['dev'] ?? '') === 'm' ? 'm' : 'd'; $tag = gmdate('Y-m-d');
        $t = self::tabelle(); $teile = [];
        foreach ($z as [$typ, $px, $py, $n, $sek]) $teile[] = $wpdb->prepare('(%s,%s,%s,%s,%d,%d,%d,%d)', $tag, $pfad, $dev, $typ, $px, $py, $n, $sek);
        $wpdb->query("INSERT INTO $t (tag, pfad, dev, typ, px, py, n, s) VALUES " . implode(',', $teile) . ' ON DUPLICATE KEY UPDATE n = n + VALUES(n), s = s + VALUES(s)');
        if (!get_transient('sab_heat_auf')) { // einmal am Tag: Zähler älter als 90 Tage löschen (gleiche Sperre wie Affiliate Help)
            set_transient('sab_heat_auf', 1, DAY_IN_SECONDS);
            $wpdb->query($wpdb->prepare("DELETE FROM $t WHERE tag < %s", gmdate('Y-m-d', time() - self::TAGE * DAY_IN_SECONDS)));
        }
    }

    /** Zählerzeilen einer Seite zusammenfassen. Reine Funktion (getestet). v = Aufrufe, r = Anteil je Streifen, z = Ø Sekunden je Streifen, k = Klickpunkte [x, y, n]. */
    static function auswerten(array $rows) {
        $out = ['v' => 0, 'r' => array_fill(0, self::ABSCHNITTE, 0), 'z' => array_fill(0, self::ABSCHNITTE, 0), 'k' => []];
        foreach ($rows as $r) if (($r['typ'] ?? '') === 'v') $out['v'] += (int)$r['n'];
        foreach ($rows as $r) {
            $n = (int)$r['n']; $px = (int)$r['px']; $py = (int)$r['py']; $typ = (string)$r['typ'];
            if ($typ === 'r' && $py < self::ABSCHNITTE && $out['v'] > 0) $out['r'][$py] = round(min(1, $n / $out['v']), 3);
            elseif ($typ === 'z' && $py < self::ABSCHNITTE && $out['v'] > 0) $out['z'][$py] = round((int)$r['s'] / $out['v'], 1);
            elseif ($typ === 'k') $out['k'][] = [$px, $py, $n];
        }
        return $out;
    }

    static function daten($pfad, $dev = '') {
        global $wpdb;
        $leer = self::auswerten([]);
        if (!isset($wpdb) || $pfad === '') return $leer;
        $dev = in_array($dev, ['d', 'm'], true) ? $dev : '';
        $t = self::tabelle(); $von = gmdate('Y-m-d', time() - self::TAGE * DAY_IN_SECONDS);
        $args = $dev ? [$pfad, $von, $dev] : [$pfad, $von];
        $rows = (array)$wpdb->get_results($wpdb->prepare("SELECT typ, px, py, SUM(n) n, SUM(s) s FROM $t WHERE pfad = %s AND tag >= %s" . ($dev ? ' AND dev = %s' : '') . ' GROUP BY typ, px, py', ...$args), ARRAY_A);
        return self::auswerten($rows);
    }

    static function rest_lesen($req) {
        $pfad = substr((string)wp_parse_url((string)$req->get_param('pfad'), PHP_URL_PATH), 0, 190);
        $dev = (string)$req->get_param('dev'); $d = self::daten($pfad, $dev);
        $d['e'] = []; // ab 0.64.3: meistgeklickte Elemente [Schlüssel, Klicks, lesbarer Name] für die Zahlen an den Links
        if (class_exists('Mini_Statistik_Heatmap_Plus')) foreach (Mini_Statistik_Heatmap_Plus::klick_rohdaten($pfad, in_array($dev, ['d', 'm'], true) ? $dev : '', 80) as $x) $d['e'][] = [$x[0], $x[1], Mini_Statistik_Heatmap_Plus::lesbar_text($x[0])];
        return new WP_REST_Response($d, 200);
    }

    /** Teil des Zählskripts (wird in Mini_Statistik::print_script eingefügt, nur wenn aktiv). Gleiches Messverfahren wie bisher. */
    static function skript() {
        return 'if(c.hm)(function(){var D=document.documentElement,Z={},K=[],M=0,N=0,F=1,G=innerWidth<768?"m":"d";'
            . 'function H(){return Math.max(D.scrollHeight,document.body?document.body.scrollHeight:0,1)}'
            . 'function B(y){return Math.max(0,Math.min(19,Math.floor(y/H()*20)))}'
            . 'setInterval(function(){if(document.visibilityState!=="visible"||N>=900)return;N++;var b=B(scrollY+innerHeight/2);Z[b]=(Z[b]||0)+1;M=Math.max(M,B(scrollY+innerHeight-1))},1000);'
            . 'document.addEventListener("click",function(e){if(K.length<20)K.push([Math.min(19,Math.floor(e.pageX/Math.max(D.clientWidth,1)*20)),Math.min(49,Math.floor(e.pageY/H()*50))])},true);'
            . 'function S(){if(!N&&!K.length)return;var o={hm:1,p:location.pathname,dev:G,z:Z,k:K};if(F){o.f=1;o.r=M;F=0}try{tx(c.hm,new Blob([JSON.stringify(o)],{type:"text/plain"}))}catch(e){}Z={};K=[];N=0}'
            . 'addEventListener("pagehide",S);document.addEventListener("visibilitychange",function(){if(document.hidden)S()});})();' . "\n";
    }

    /** Adresse für das Zählskript (eigene Seite, unabhängig von der Zentrale: die Heatmap bleibt auf jeder Seite selbst). */
    static function endpunkt() { return home_url('/?rest_route=/mini-statistik/v1/heat'); }

    /** Schalter in der oberen Leiste (nur Frontend, nur Redaktion). Alter Schalter ?sab_heat=1 funktioniert weiter. */
    static function leiste($bar) {
        if (!is_object($bar) || is_admin() || !self::zeigt_an() || !current_user_can('edit_posts')) return;
        $an = isset($_GET['ms_heat']) || isset($_GET['sab_heat']);
        $url = $an ? remove_query_arg(['ms_heat', 'sab_heat']) : add_query_arg('ms_heat', '1');
        $bar->add_node(['id' => 'ms-heat', 'title' => '<span class="ab-icon dashicons dashicons-visibility" style="font:normal 20px/1 dashicons;margin-top:2px"></span> <span class="screen-reader-text">' . ($an ? 'Heatmap aus' : 'Heatmap') . '</span>', 'href' => $url, 'meta' => ['title' => $an ? 'Heatmap ausblenden' : 'Heatmap dieser Seite zeigen']]);
    }

    /** Heatmap über der Seite (nur Redaktion, nur mit ?ms_heat=1 oder ?sab_heat=1). */
    static function overlay() {
        if ((!isset($_GET['ms_heat']) && !isset($_GET['sab_heat'])) || !self::zeigt_an() || !function_exists('is_user_logged_in') || !is_user_logged_in() || !current_user_can('edit_posts')) return;
        $u = esc_url_raw(rest_url('mini-statistik/v1/heat-daten')); $nonce = wp_create_nonce('wp_rest');
        $back = admin_url('admin.php?page=mini-statistik-heatmap');
        echo '<script>(function(){var U=' . wp_json_encode($u) . ',N=' . wp_json_encode($nonce) . ',BK=' . wp_json_encode($back) . ',P=location.pathname,dev="",box=null,pan=null,dots=null;'
           . 'function dh(){return Math.max(document.documentElement.scrollHeight,document.body.scrollHeight)}'
           . 'function go(){fetch(U+(U.indexOf("?")<0?"?":"&")+"pfad="+encodeURIComponent(P)+(dev?"&dev="+dev:""),{headers:{"X-WP-Nonce":N},credentials:"same-origin"}).then(function(r){return r.json()}).then(draw)}'
           // Elementbeschreibung wie im Zählskript (gleiche Schlüssel), nie Eingaben aus Formularen
           . 'function tx_(s){return(s||"").replace(/\\s+/g," ").trim().slice(0,90)}'
           . 'function desc(e){var a=e.closest("a[href]"),b=e.closest("button,[role=button],input[type=submit],summary"),i=e.closest("img");'
           . 'if(a){var h="";try{h=a.hostname===location.hostname?a.pathname:a.hostname}catch(x){}return"Link "+h+" · "+tx_(a.textContent||(a.querySelector("img")&&a.querySelector("img").alt)||a.title)}'
           . 'if(b)return"Knopf · "+tx_(b.textContent||b.value||b.getAttribute("aria-label"));if(i)return"Bild · "+tx_(i.alt||(i.currentSrc||i.src||"").split("/").pop().split("?")[0]);return""}'
           . 'function draw(d){if(box)box.remove();var H=dh(),W=document.documentElement.clientWidth,mx=Math.max.apply(null,d.z.concat([1])),E=d.e||[];if(dots===null)dots=!E.length;'
           . 'box=document.createElement("div");box.style.cssText="position:absolute;left:0;top:0;width:"+W+"px;height:"+H+"px;pointer-events:none;z-index:99990";'
           . 'd.z.forEach(function(z,i){var t=z/mx,b=document.createElement("div");b.style.cssText="position:absolute;left:0;right:0;top:"+(i*5)+"%;height:5%;background:hsla("+Math.round(220-t*220)+",90%,50%,"+(0.10+t*0.28)+");border-top:1px dashed rgba(0,0,0,.12)";'
           . 'b.innerHTML="<span style=\"position:absolute;right:6px;top:2px;background:rgba(0,0,0,.7);color:#fff;font:12px/1.3 sans-serif;padding:2px 6px;border-radius:4px\">"+Math.round((d.r[i]||0)*100)+" % erreichen · Ø "+z.toFixed(1).replace(".",",")+" s</span>";box.appendChild(b)});'
           . 'if(dots){var km=Math.max.apply(null,d.k.map(function(k){return k[2]}).concat([1]));'
           . 'd.k.forEach(function(k){var s=10+Math.round(24*k[2]/km),c=document.createElement("div");c.style.cssText="position:absolute;border-radius:50%;background:rgba(220,0,0,.45);box-shadow:0 0 8px rgba(220,0,0,.6);width:"+s+"px;height:"+s+"px;left:calc("+(k[0]*5+2.5)+"% - "+s/2+"px);top:calc("+(k[1]*2+1)+"% - "+s/2+"px)";c.title=k[2]+" Klick(s) in diesem Rasterfeld";box.appendChild(c)})}'
           // Zahlen direkt an den Links, Knöpfen und Bildern
           . 'var em={},emx=1,shown=0;E.forEach(function(x){em[x[0]]=x[1];if(x[1]>emx)emx=x[1]});'
           . 'if(E.length)[].slice.call(document.querySelectorAll("a[href],button,[role=button],input[type=submit],summary,img")).forEach(function(el){'
           . 'if(el.closest("#wpadminbar"))return;if(el.tagName==="IMG"&&el.closest("a[href],button,[role=button],summary"))return;var k=desc(el).slice(0,100);if(!k||!em[k])return;var r=el.getBoundingClientRect();if(r.width<4||r.height<4)return;'
           . 'var n=em[k],b=document.createElement("div");b.textContent=n;b.title=n+" Klick(s) (90 Tage): "+k;b.style.cssText="position:absolute;left:"+Math.round(r.right+scrollX)+"px;top:"+Math.round(r.top+scrollY)+"px;transform:translate(-100%,-40%);min-width:22px;text-align:center;box-sizing:border-box;background:hsl("+Math.round(50-40*n/emx)+",95%,"+(n/emx>.5?"42%":"52%")+");color:"+(n/emx>.5?"#fff":"#111")+";font:700 12px/1 sans-serif;padding:4px 7px;border-radius:999px;border:2px solid #fff;box-shadow:0 1px 6px rgba(0,0,0,.45);pointer-events:auto";box.appendChild(b);shown++});'
           . 'document.body.appendChild(box);'
           . 'if(!pan){pan=document.createElement("div");pan.style.cssText="position:fixed;right:12px;bottom:12px;z-index:99991;background:#fff;color:#111;font:13px/1.45 sans-serif;padding:10px 12px;border-radius:10px;box-shadow:0 2px 14px rgba(0,0,0,.25);max-width:300px;max-height:70vh;overflow:auto";document.body.appendChild(pan)}'
           . 'var top5=E.slice(0,5).map(function(x){return "<div style=\"display:flex;gap:8px\"><b style=\"min-width:24px;text-align:right\">"+x[1]+"</b><span>"+String(x[2]).replace(/[&<>]/g,function(c){return{"&":"&amp;","<":"&lt;",">":"&gt;"}[c]})+"</span></div>"}).join("");'
           . 'pan.innerHTML="<b>Heatmap</b> · "+d.v+" Aufrufe (90 Tage)<br>Streifen: blau = kurz, rot = lange gelesen."+(E.length?"<br>Zahl am Link = Klicks darauf.":"")+"<br>"+["","d","m"].map(function(x,i){return "<a href=\"#\" data-d=\""+x+"\" style=\"margin-right:8px;"+(dev===x?"font-weight:700":"")+"\">"+["Alle","Computer","Handy"][i]+"</a>"}).join("")'
           . '+"<br><label style=\"cursor:pointer\"><input type=\"checkbox\" id=\"ms-hm-dots\""+(dots?" checked":"")+"> Klickpunkte (grobes Raster)</label>"'
           . '+(top5?"<div style=\"margin-top:6px;padding-top:6px;border-top:1px solid #dcdcde\"><b>Am meisten angeklickt</b>"+top5+"</div>":"")'
           . '+(d.v<30?"<br><i>Noch wenige Daten.</i>":"")+"<br><a href=\""+BK+"&ms_v="+encodeURIComponent(P)+"\">Einzelheiten im Backend</a>";'
           . 'pan.querySelectorAll("a[data-d]").forEach(function(a){a.onclick=function(e){e.preventDefault();dev=a.getAttribute("data-d");go()}});'
           . 'var cb=pan.querySelector("#ms-hm-dots");if(cb)cb.onchange=function(){dots=cb.checked;draw(d)}}'
           . 'if(document.readyState==="complete")go();else addEventListener("load",go);})();</script>';
    }

    // ---------- Backend ----------

    /** Liste der Seiten mit Heatmap-Daten (letzte 90 Tage, diese Website). $link(pfad) liefert die Adresse der Einzelansicht. */
    static function liste($link, $grenze = 100) {
        global $wpdb;
        $t = self::tabelle(); $von = gmdate('Y-m-d', time() - self::TAGE * DAY_IN_SECONDS);
        if (!self::tabelle_da()) return '<div class="ms-card"><h2>Heatmap</h2><p class="ms-leer">Noch keine Heatmap-Daten auf dieser Website.</p></div>';
        $rows = (array)$wpdb->get_results($wpdb->prepare("SELECT pfad, SUM(CASE WHEN typ='v' THEN n ELSE 0 END) v, SUM(CASE WHEN typ='r' THEN n ELSE 0 END) r, SUM(CASE WHEN typ='z' THEN s ELSE 0 END) s, SUM(CASE WHEN typ='k' THEN n ELSE 0 END) k, SUM(CASE WHEN typ='v' AND dev='m' THEN n ELSE 0 END) m FROM $t WHERE tag >= %s GROUP BY pfad ORDER BY v DESC LIMIT %d", $von, (int)$grenze), ARRAY_A);
        $o = '<div class="ms-card"><h2>Heatmap: Seiten dieser Website <small>(letzte 90 Tage)</small></h2>';
        if (!$rows) return $o . '<p class="ms-leer">Noch keine Heatmap-Daten. Sie entstehen, sobald Besucher Seiten lesen.</p></div>';
        $o .= '<table class="ms-tbl ms-fit ms-stack"><thead><tr><th>Seite</th><th class="num">Aufrufe</th><th class="num">Ø Lesetiefe</th><th class="num">Ø Lesezeit</th><th class="num">Klicks</th><th class="num">Handy</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $v = (int)$r['v']; $u = $link((string)$r['pfad']);
            $tiefe = $v ? min(100, round(100 * (int)$r['r'] / $v / self::ABSCHNITTE)) : 0;
            $o .= '<tr><td class="ms-pgc"><a class="ms-dd" href="' . esc_url($u) . '">' . esc_html(Mini_Statistik::pg_name((string)$r['pfad'], Mini_Statistik::own_host(), false)) . '</a><br><span class="ms-note">' . esc_html((string)$r['pfad']) . '</span></td>'
                . '<td class="num" data-l="Aufrufe"><a class="ms-dd" href="' . esc_url($u) . '">' . number_format_i18n($v) . '</a></td>'
                . '<td class="num" data-l="Ø Lesetiefe">' . ($v ? $tiefe . ' %' : '–') . '</td>'
                . '<td class="num" data-l="Ø Lesezeit">' . ($v ? esc_html(Mini_Statistik::fmt_time((int)$r['s'] / $v)) : '–') . '</td>'
                . '<td class="num" data-l="Klicks">' . number_format_i18n((int)$r['k']) . '</td>'
                . '<td class="num" data-l="Handy">' . ($v ? round(100 * (int)$r['m'] / $v) . ' %' : '–') . '</td></tr>';
        }
        $o .= '</tbody></table><p class="ms-note">Lesetiefe: wie weit die Besucher im Schnitt kommen. Lesezeit: sichtbare Zeit auf der Seite. Nur Zähler, keine IP, kein Cookie. Zeile antippen für die Einzelheiten.</p></div>';
        return $o;
    }

    static function tabelle_da() {
        global $wpdb;
        static $da = null;
        if ($da === null) $da = isset($wpdb) && (bool)$wpdb->get_var("SHOW TABLES LIKE '" . esc_sql(self::tabelle()) . "'");
        return $da;
    }

    /** Aufrufe je Tag einer Seite (Zeitverlauf). */
    static function tage($pfad, $dev = '') {
        global $wpdb;
        $t = self::tabelle(); $von = gmdate('Y-m-d', time() - self::TAGE * DAY_IN_SECONDS); $out = [];
        $dev = in_array($dev, ['d', 'm'], true) ? $dev : '';
        $args = $dev ? [$pfad, $von, $dev] : [$pfad, $von];
        foreach ((array)$wpdb->get_results($wpdb->prepare("SELECT tag, SUM(CASE WHEN typ='v' THEN n ELSE 0 END) v, SUM(CASE WHEN typ='k' THEN n ELSE 0 END) k FROM $t WHERE pfad = %s AND tag >= %s" . ($dev ? ' AND dev = %s' : '') . ' GROUP BY tag', ...$args), ARRAY_A) as $r) $out[(string)$r['tag']] = [(int)$r['v'], (int)$r['k']];
        return $out;
    }

    /** Seitenbild als SVG: 20 Streifen (Farbe = Lesezeit), Klickpunkte, rechts der Anteil, der den Streifen erreicht. Reine Funktion. */
    static function svg(array $d) {
        $W = 200; $Hh = 500; $sh = $Hh / self::ABSCHNITTE;
        $mx = max(array_merge($d['z'], [1]));
        $o = '<svg viewBox="0 0 ' . ($W + 60) . ' ' . $Hh . '" role="img" aria-label="Heatmap: Lesezeit je Abschnitt und Klickstellen"><defs><radialGradient id="msglut"><stop offset="0" stop-color="#d00000" stop-opacity=".75"/><stop offset="55%" stop-color="#d00000" stop-opacity=".35"/><stop offset="100%" stop-color="#d00000" stop-opacity="0"/></radialGradient></defs>';
        foreach ($d['z'] as $i => $z) {
            $t = $z / $mx; $hue = (int)round(220 - $t * 220);
            $o .= '<rect x="0" y="' . round($i * $sh, 1) . '" width="' . $W . '" height="' . round($sh, 1) . '" fill="hsl(' . $hue . ',85%,' . (int)round(92 - $t * 40) . '%)"><title>Abschnitt ' . ($i * 5) . '–' . ($i * 5 + 5) . ' %: ' . round(100 * ($d['r'][$i] ?? 0)) . ' % erreichen, Ø ' . number_format_i18n($z, 1) . ' s</title></rect>';
            $o .= '<text x="' . ($W + 6) . '" y="' . round($i * $sh + $sh * .7, 1) . '" font-size="11" fill="#50575e">' . round(100 * ($d['r'][$i] ?? 0)) . ' %</text>';
        }
        $km = 1; foreach ($d['k'] as $k) $km = max($km, (int)$k[2]);
        foreach ($d['k'] as $k) {
            $rad = 6 + 12 * (int)$k[2] / $km; // weicher Fleck: nahe Felder verschmelzen, statt wie Perlen auf einer Schnur zu wirken
            $o .= '<circle cx="' . round(($k[0] + .5) * $W / self::SPALTEN, 1) . '" cy="' . round(($k[1] + .5) * $Hh / self::ZEILEN, 1) . '" r="' . round($rad, 1) . '" fill="url(#msglut)"><title>' . (int)$k[2] . ' Klick(s) in diesem Rasterfeld</title></circle>';
        }
        return $o . '</svg>';
    }

    /** Adresse der Seite mit eingeschalteter Heatmap (Pfad enthält schon ein mögliches Unterverzeichnis). Reine Funktion. */
    static function seiten_url($pfad) {
        $h = (string)home_url('/');
        $basis = (string)wp_parse_url($h, PHP_URL_SCHEME) . '://' . (string)wp_parse_url($h, PHP_URL_HOST) . (($p = wp_parse_url($h, PHP_URL_PORT)) ? ':' . (int)$p : '');
        return $basis . $pfad . '?ms_heat=1';
    }

    /** Einzelansicht einer Seite im Backend. $url(params) baut Adressen (Gerät wechseln), $zurueck = Adresse der Liste. */
    static function detail($pfad, $dev, $url, $zurueck) {
        $pfad = self::pfad($pfad);
        $o = '<div class="ms-card"><p class="ms-krumen"><a href="' . esc_url($zurueck) . '">← Heatmap: alle Seiten</a></p><span class="ms-typ">Heatmap</span><div class="ms-kopf"><h2>' . esc_html($pfad !== '' ? Mini_Statistik::pg_name($pfad, Mini_Statistik::own_host(), false) : 'Seite') . '</h2>';
        if ($pfad === '') return $o . '</div><p class="ms-leer">Diese Seite ist unbekannt.</p></div>';
        $o .= '<a class="button" href="' . esc_url(self::seiten_url($pfad)) . '" target="_blank" rel="noopener">Auf der Seite ansehen</a></div>';
        $o .= '<p class="ms-zr">';
        foreach (['' => 'Alle Geräte', 'd' => 'Computer', 'm' => 'Handy'] as $k => $n) $o .= $dev === $k ? '<b>' . esc_html($n) . '</b>' : '<a href="' . esc_url($url(['hdev' => $k === '' ? null : $k])) . '">' . esc_html($n) . '</a>';
        $o .= '</p></div>';
        $d = self::daten($pfad, $dev);
        $sek = array_sum($d['z']); $tiefe = 0; foreach ($d['r'] as $x) $tiefe += $x; $tiefe = min(100, round(100 * $tiefe / self::ABSCHNITTE));
        $kl = 0; foreach ($d['k'] as $k) $kl += (int)$k[2];
        $o .= Mini_Statistik_UI::kpis([[number_format_i18n($d['v']), 'Aufrufe (90 Tage)'], [$d['v'] ? $tiefe . ' %' : '–', 'Ø Lesetiefe'], [$d['v'] ? Mini_Statistik::fmt_time($sek) : '–', 'Ø Lesezeit je Aufruf'], [number_format_i18n($kl), 'Klicks auf der Seite']]);
        if (!$d['v'] && !$d['k']) return $o . '<div class="ms-card"><p class="ms-leer">Für diese Seite gibt es in den letzten 90 Tagen noch keine Heatmap-Daten.</p></div>';
        if (class_exists('Mini_Statistik_Heatmap_Plus')) $o .= Mini_Statistik_Heatmap_Plus::klick_karte('Das wurde am meisten angeklickt', Mini_Statistik_Heatmap_Plus::klick_rohdaten($pfad, $dev, 15), 'Noch keine Klicks auf Links, Knöpfe oder Bilder gemessen.');
        $o .= Mini_Statistik_UI::verlauf('Zeitverlauf (Aufrufe und Klicks je Tag)', Mini_Statistik_UI::reihe(self::tage($pfad, $dev), gmdate('Y-m-d', time() - (self::TAGE - 1) * DAY_IN_SECONDS), gmdate('Y-m-d')));
        $o .= '<div class="ms-card"><h2>Wo wird gelesen und geklickt? <small>(grobe Übersicht)</small></h2><div class="ms-hm"><div>' . self::svg($d) . '<p class="ms-note">Oben = Seitenanfang. Blau = kurz, rot = lange gelesen (Streifen). Rote Flecken = Klicks: Die Seite ist in ein grobes Raster geteilt (20 Spalten, 50 Zeilen), jeder Fleck steht für ein Rasterfeld und ist umso größer, je mehr Klicks dort waren. Was genau geklickt wurde, steht in der Liste oben. Rechts: Anteil der Aufrufe, die so weit kommen.</p></div>';
        $o .= '<table class="ms-tbl ms-fit ms-hm-tab ms-nostack"><thead><tr><th>Abschnitt</th><th class="num">erreichen</th><th class="num">Ø Sek.</th></tr></thead><tbody>';
        foreach ($d['z'] as $i => $z) $o .= '<tr><td>' . ($i * 5) . '–' . ($i * 5 + 5) . ' %</td><td class="num">' . round(100 * ($d['r'][$i] ?? 0)) . ' %</td><td class="num">' . number_format_i18n($z, 1) . ' s</td></tr>';
        $o .= '</tbody></table></div>';
        if ($d['v'] < 30) $o .= '<p class="ms-note">Noch wenige Daten: die Werte schwanken noch stark.</p>';
        return $o . '</div>';
    }
}
