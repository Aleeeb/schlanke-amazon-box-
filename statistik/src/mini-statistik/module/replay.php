<?php
/**
 * 1AB-Test-Statistik – Sitzungs-Wiedergabe (Pro, ab 0.64).
 *
 * Zeichnet bei einem kleinen Teil der Seitenaufrufe auf, wie sich Besucher auf EINER Seite bewegen:
 * Fenstergröße, Scrollen, Mauszeiger/Fingertipp (Position), Klicks (mit Linktext oder Bild-Alt-Text), Tab im Hintergrund.
 * Abgespielt wird über der echten Seite (im Backend, in einem Rahmen), nicht über einer Kopie: es wird also KEIN Seiteninhalt
 * und KEINE Eingabe gespeichert. Keine Tastatur, keine Formularinhalte, keine IP, kein Cookie, keine Wiedererkennung
 * (jede Aufzeichnung = ein Seitenaufruf mit zufälliger Nummer, die nur im Arbeitsspeicher der Seite lebt).
 *
 * Rechtlicher Hinweis (keine Rechtsberatung): Mausbewegungen aufzuzeichnen ist mehr als ein Zähler. Ob das ohne Einwilligung
 * erlaubt ist, ist umstritten (§ 25 TDDDG, DSGVO). Deshalb: standardmäßig aus, nur ein Teil der Aufrufe, kurze Aufbewahrung,
 * und auf Wunsch nur nach Einwilligung (window.msReplayOk = true bzw. Ereignis „ms-replay-ok“ aus dem Cookie-Banner).
 */
if (!defined('ABSPATH')) exit;

class Mini_Statistik_Replay {
    const OPT = 'ms_replay';
    const MAX_LAENGE = 400000; // Zeichen je Aufzeichnung (rund 30 Minuten Bewegung)
    const TYPEN = ['g', 'm', 't', 's', 'c', 'r', 'z', 'h', 'f', 'x'];

    static function init() {
        add_action('rest_api_init', [__CLASS__, 'routes']);
        add_action('mini_statistik_cleanup', [__CLASS__, 'aufraeumen']);
        add_shortcode('ms_wiedergabe_widerspruch', [__CLASS__, 'widerspruch_shortcode']);
        add_filter('show_admin_bar', function ($zeigen) { return isset($_GET['ms_rf']) ? false : $zeigen; }, 99); // Seite im Abspiel-Rahmen ohne obere Leiste
    }

    static function opts() {
        return wp_parse_args((array)get_option(self::OPT, []), ['an' => 0, 'anteil' => 10, 'tage' => 30, 'max_tag' => 200, 'einwilligung' => 0, 'ausschluss' => '']);
    }

    static function aktiv() {
        if (!class_exists('Mini_Statistik_Pro') || !Mini_Statistik_Pro::an()) return false;
        return !empty(self::opts()['an']);
    }

    /** Pfad ausgeschlossen? (eine Zeile je Anfang, z. B. /konto/ oder /kasse/). Reine Funktion. */
    static function ausgeschlossen($pfad, $liste) {
        foreach (preg_split('/\R/', (string)$liste) as $z) { $z = trim($z); if ($z !== '' && $z[0] === '/' && strpos((string)$pfad, $z) === 0) return true; }
        return false;
    }

    static function tabelle() { global $wpdb; return $wpdb->prefix . 'ms_replay'; }

    static function tabelle_anlegen() {
        global $wpdb;
        if (!isset($wpdb)) return;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $t = self::tabelle();
        dbDelta("CREATE TABLE $t (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            rid CHAR(16) NOT NULL,
            tag DATE NOT NULL,
            t0 DATETIME NOT NULL,
            t1 DATETIME NOT NULL,
            pfad VARCHAR(190) NOT NULL DEFAULT '',
            dev CHAR(1) NOT NULL DEFAULT 'd',
            q CHAR(1) NOT NULL DEFAULT 'd',
            w SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            h SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            dauer INT UNSIGNED NOT NULL DEFAULT 0,
            klicks SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            frust SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            ev MEDIUMTEXT NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY rid (rid),
            KEY tag (tag),
            KEY pfad (pfad)
        ) {$wpdb->get_charset_collate()};");
    }

    static function routes() {
        register_rest_route('mini-statistik/v1', '/replay', ['methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => [__CLASS__, 'rest_speichern']]);
    }

    /** Daten für das Zählskript (nur wenn aktiv und Seite nicht ausgeschlossen) */
    static function payload() {
        if (!self::aktiv()) return null;
        $o = self::opts();
        $pfad = (string)wp_parse_url('http://x' . (string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        if (self::ausgeschlossen($pfad, $o['ausschluss'])) return null;
        return ['u' => home_url('/?rest_route=/mini-statistik/v1/replay'), 'a' => max(1, min(100, (int)$o['anteil'])), 'c' => empty($o['einwilligung']) ? 0 : 1];
    }

    /** Ereignisse prüfen: nur bekannte Arten, nur Zahlen (Text nur bei Klicks, gesäubert). Reine Funktion (getestet). */
    static function ereignisse($ev) {
        $o = []; $kl = 0; $fr = 0; $max_t = 0;
        foreach (array_slice((array)$ev, 0, 2000) as $e) {
            if (!is_array($e) || count($e) < 2 || !in_array($e[1], self::TYPEN, true)) continue;
            $t = max(0, min(36000, (int)$e[0])); $a = (string)$e[1];
            $z = [$t, $a];
            if (in_array($a, ['g', 'm', 't', 'c', 'r', 'z'], true)) { $z[] = max(-5000, min(20000, (int)($e[2] ?? 0))); $z[] = max(-5000, min(200000, (int)($e[3] ?? 0))); }
            if ($a === 'g') { $z[] = max(0, min(200000, (int)($e[4] ?? 0))); $z[] = max(0, min(200000, (int)($e[5] ?? 0))); }
            if ($a === 's') $z[] = max(0, min(200000, (int)($e[2] ?? 0)));
            if ($a === 'h') $z[] = empty($e[2]) ? 0 : 1;
            if ($a === 'c' || $a === 'r') { $z[] = Mini_Statistik_Heatmap_Plus::text(is_scalar($e[4] ?? '') ? ($e[4] ?? '') : ''); if ($a === 'c') $kl++; else $fr++; }
            if ($a === 'f') $z[] = preg_match('/^[A-Z]{1,10}$/', (string)($e[2] ?? '')) ? (string)$e[2] : ''; // nur „ein Eingabefeld war aktiv“, nie der Inhalt
            $o[] = $z; $max_t = max($max_t, $t);
        }
        return ['ev' => $o, 'klicks' => $kl, 'frust' => $fr, 'dauer' => (int)round($max_t / 10)];
    }

    static function rest_speichern($req) {
        $none = new WP_REST_Response(null, 204);
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (!self::aktiv() || Mini_Statistik::is_bot($ua) || Mini_Statistik_Heatmap::ist_redaktion()) return $none;
        $d = json_decode((string)$req->get_body(), true);
        if (!is_array($d) || !preg_match('/^[a-f0-9]{16}$/', (string)($d['rid'] ?? ''))) return $none;
        self::speichern($d);
        return $none;
    }

    static function speichern(array $d) {
        global $wpdb;
        $o = self::opts();
        $pfad = Mini_Statistik_Heatmap::pfad((string)($d['p'] ?? ''));
        if ($pfad === '' || self::ausgeschlossen($pfad, $o['ausschluss'])) return;
        $k = 'ms_rp_' . gmdate('Ymd'); $n = (int)get_transient($k);
        if ($n >= max(1, (int)$o['max_tag'])) return;
        if ((int)($d['seq'] ?? 0) === 0) set_transient($k, $n + 1, DAY_IN_SECONDS);
        $e = self::ereignisse($d['ev'] ?? []);
        if (!$e['ev']) return;
        $js = substr(json_encode($e['ev'], JSON_UNESCAPED_UNICODE), 1, -1);
        $jetzt = gmdate('Y-m-d H:i:s');
        $wpdb->query($wpdb->prepare('INSERT INTO ' . self::tabelle() . ' (rid, tag, t0, t1, pfad, dev, q, w, h, dauer, klicks, frust, ev) VALUES (%s,%s,%s,%s,%s,%s,%s,%d,%d,%d,%d,%d,%s)'
            . ' ON DUPLICATE KEY UPDATE ev = IF(CHAR_LENGTH(ev) < ' . self::MAX_LAENGE . ', CONCAT(ev, \',\', VALUES(ev)), ev), t1 = VALUES(t1), dauer = GREATEST(dauer, VALUES(dauer)), klicks = klicks + VALUES(klicks), frust = frust + VALUES(frust)',
            (string)$d['rid'], gmdate('Y-m-d'), $jetzt, $jetzt, $pfad, ($d['dev'] ?? '') === 'm' ? 'm' : 'd', Mini_Statistik_Heatmap_Plus::quelle((string)($d['q'] ?? '')),
            max(0, min(9999, (int)($d['w'] ?? 0))), max(0, min(9999, (int)($d['h'] ?? 0))), $e['dauer'], $e['klicks'], $e['frust'], $js));
    }

    static function aufraeumen() {
        global $wpdb;
        if (!isset($wpdb)) return;
        $wpdb->query($wpdb->prepare('DELETE FROM ' . self::tabelle() . ' WHERE tag < %s', gmdate('Y-m-d', time() - max(1, (int)self::opts()['tage']) * DAY_IN_SECONDS)));
    }

    /** Aufnahme im Browser. Nutzt c (Daten) und tx (Senden) aus dem Zählskript. Keine Tastatur, keine Eingaben, nichts im Browser gespeichert. */
    static function skript() {
        return 'if(c.rp)(function(){var R=c.rp;try{if(localStorage.getItem("ms_rp_off")==="1")return}catch(x){}if(Math.random()*100>=R.a)return;var id="",i,b=new Uint8Array(8);try{crypto.getRandomValues(b)}catch(x){for(i=0;i<8;i++)b[i]=Math.random()*256}for(i=0;i<8;i++)id+=("0"+b[i].toString(16)).slice(-2);'
            . 'var t0=0,EV=[],seq=0,n=0,on=0,lm=0,ls=0,LC=[],G=innerWidth<768?"m":"d",Q=(function(){var r="";try{r=new URL(document.referrer).hostname}catch(x){}if(!r)return"d";if(r===location.hostname)return"i";if(/google\\.|bing\\.|duckduckgo|ecosia|yahoo\\.|startpage|qwant|brave\\.com/.test(r))return"g";if(/facebook|instagram|pinterest|youtube|reddit|tiktok|whatsapp|linkedin|(^|\\.)x\\.com$|t\\.co$/.test(r))return"s";if(/chatgpt|openai|perplexity|gemini|claude\\.ai|copilot/.test(r))return"k";return"a"})();'
            . 'function T(){return Math.round((Date.now()-t0)/100)}function P(e){if(n<6000){EV.push(e);n++}}function DH(){return Math.max(document.documentElement.scrollHeight,document.body?document.body.scrollHeight:0)}'
            . 'function L(e){var a=e.closest&&e.closest("a[href],button,[role=button],summary,img");if(!a)return"";if(/^(INPUT|TEXTAREA|SELECT)$/.test(e.tagName))return"Eingabefeld";var s=a.tagName==="IMG"?(a.alt||"Bild"):(a.textContent||a.getAttribute("aria-label")||(a.querySelector("img")&&a.querySelector("img").alt)||"");return(a.tagName==="A"?"Link: ":a.tagName==="IMG"?"Bild: ":"Knopf: ")+s.replace(/\\s+/g," ").trim().slice(0,60)}'
            . 'function snd(){if(!EV.length)return;try{tx(R.u,new Blob([JSON.stringify({rid:id,seq:seq++,p:location.pathname,dev:G,q:Q,w:innerWidth,h:innerHeight,ev:EV})],{type:"text/plain"}))}catch(x){}EV=[]}'
            . 'function go(){if(on||(R.c&&window.msReplayOk!==true))return;on=1;t0=Date.now();P([0,"g",innerWidth,innerHeight,DH(),Math.round(scrollY)]);'
            . 'addEventListener("mousemove",function(e){var t=Date.now();if(t-lm<100)return;lm=t;P([T(),"m",e.clientX,e.clientY])},{passive:true});'
            . 'addEventListener("touchstart",function(e){var p=e.touches[0];if(p)P([T(),"t",Math.round(p.clientX),Math.round(p.clientY)])},{passive:true});'
            . 'addEventListener("scroll",function(){var t=Date.now();if(t-ls<150)return;ls=t;P([T(),"s",Math.round(scrollY)])},{passive:true});'
            . 'addEventListener("click",function(e){var t=Date.now();LC=LC.filter(function(c){return t-c[0]<1000&&Math.abs(c[1]-e.clientX)<30&&Math.abs(c[2]-e.clientY)<30});LC.push([t,e.clientX,e.clientY]);P([T(),LC.length===3?"r":"c",Math.round(e.clientX),Math.round(e.clientY),L(e.target)]);if(e.target.closest&&e.target.closest("a[href]"))snd()},true);'
            . 'addEventListener("resize",function(){P([T(),"z",innerWidth,innerHeight])});addEventListener("focusin",function(e){if(/^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName))P([T(),"f",e.target.tagName])});'
            . 'document.addEventListener("visibilitychange",function(){P([T(),"h",document.hidden?1:0]);if(document.hidden)snd()});addEventListener("pagehide",snd);setInterval(function(){if(T()>18000){on=0;return}snd()},15000)}'
            . 'if(R.c)addEventListener("ms-replay-ok",function(){window.msReplayOk=true;go()});if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",go);else go();})();' . "\n";
    }

    // ---------- Widerspruch und Datenschutztext (vorbereitet, solange die Wiedergabe aus ist) ----------

    /** Sprache der Texte für Besucher: de, en, fr, es (alles andere englisch). */
    static function sprache() {
        $l = strtolower(substr((string)(function_exists('determine_locale') ? determine_locale() : get_locale()), 0, 2));
        return in_array($l, ['de', 'en', 'fr', 'es'], true) ? $l : 'en';
    }

    static function widerspruch_texte($sp) {
        $t = [
            'de' => ['aus' => 'Aufzeichnung in diesem Browser ausschalten', 'an' => 'Aufzeichnung in diesem Browser wieder erlauben', 'ist_aus' => 'Die Aufzeichnung ist in diesem Browser ausgeschaltet. Ihr Widerspruch wird in diesem Browser gespeichert (nur dieser eine Eintrag, keine Kennung).', 'ist_an' => 'In diesem Browser ist die Aufzeichnung nicht ausgeschaltet.'],
            'en' => ['aus' => 'Turn off recording in this browser', 'an' => 'Allow recording in this browser again', 'ist_aus' => 'Recording is turned off in this browser. Your objection is stored in this browser only (a single entry, no identifier).', 'ist_an' => 'Recording is not turned off in this browser.'],
            'fr' => ['aus' => 'Désactiver l’enregistrement dans ce navigateur', 'an' => 'Autoriser de nouveau l’enregistrement dans ce navigateur', 'ist_aus' => 'L’enregistrement est désactivé dans ce navigateur. Votre opposition est conservée dans ce navigateur uniquement (une seule entrée, sans identifiant).', 'ist_an' => 'L’enregistrement n’est pas désactivé dans ce navigateur.'],
            'es' => ['aus' => 'Desactivar la grabación en este navegador', 'an' => 'Permitir de nuevo la grabación en este navegador', 'ist_aus' => 'La grabación está desactivada en este navegador. Su oposición se guarda solo en este navegador (una única entrada, sin identificador).', 'ist_an' => 'La grabación no está desactivada en este navegador.'],
        ];
        return $t[$sp] ?? $t['en'];
    }

    /** Shortcode [ms_wiedergabe_widerspruch]: Schalter für die Datenschutzerklärung. Speichert nur „ms_rp_off“ im Browser, nichts auf dem Server. */
    static function widerspruch_shortcode() {
        $x = self::widerspruch_texte(self::sprache());
        $id = 'ms-rpw-' . substr(md5(uniqid('', true)), 0, 6);
        return '<div id="' . esc_attr($id) . '" class="ms-rpw"><p class="ms-rpw-s"></p><p><button type="button" class="ms-rpw-b wp-element-button"></button></p></div>'
            . '<script>(function(){var d=document.getElementById(' . wp_json_encode($id) . '),T=' . wp_json_encode($x) . ',s=d.querySelector(".ms-rpw-s"),b=d.querySelector(".ms-rpw-b");'
            . 'function aus(){try{return localStorage.getItem("ms_rp_off")==="1"}catch(e){return false}}'
            . 'function z(){var a=aus();s.textContent=a?T.ist_aus:T.ist_an;b.textContent=a?T.an:T.aus}'
            . 'b.onclick=function(){try{if(aus())localStorage.removeItem("ms_rp_off");else localStorage.setItem("ms_rp_off","1")}catch(e){}z()};z()})();</script>';
    }

    /** Absatz für die Datenschutzerklärung (Deutsch). Wird auch vom Textbaustein der Statistik benutzt. Reine Funktion (getestet). */
    static function datenschutz_absatz($einwilligung, $tage, $anteil = 0) {
        return 'Sitzungs-Wiedergabe: Bei einem Teil der Seitenaufrufe' . ($anteil > 0 ? ' (etwa ' . (int)$anteil . ' %)' : '') . ($einwilligung ? ' (nur mit Ihrer Einwilligung)' : '')
            . ' zeichnen wir für diese eine Seite auf, wie gescrollt, wohin die Maus bewegt und wo geklickt wird (Position, Linktext), dazu die Fenstergröße. Tastatureingaben, Formularinhalte und Ihre IP-Adresse werden nicht erfasst, es gibt keine Kennung über die Seite hinaus und es wird kein Cookie gesetzt. '
            . 'Die Aufzeichnungen werden nach ' . (int)$tage . ' Tagen gelöscht. Sie können der Aufzeichnung jederzeit widersprechen: Aktivieren Sie „Do Not Track“ in Ihrem Browser oder nutzen Sie diesen Schalter:' . "\n\n[ms_wiedergabe_widerspruch]";
    }

    static function datenschutz_absatz_en($einwilligung, $tage, $anteil = 0) {
        return 'Session replay: for a share of page views' . ($anteil > 0 ? ' (about ' . (int)$anteil . ' %)' : '') . ($einwilligung ? ' (only with your consent)' : '')
            . ' we record, for that one page, how it is scrolled, where the mouse moves and where clicks happen (position, link text), plus the window size. Keyboard input, form contents and your IP address are not recorded, there is no identifier beyond the page and no cookie is set. '
            . 'Recordings are deleted after ' . (int)$tage . ' days. You can object to the recording at any time: turn on “Do Not Track” in your browser or use this switch:' . "\n\n[ms_wiedergabe_widerspruch]";
    }

    // ---------- Einstellungen (Teil der Karte „Pro“) ----------

    static function einstellungen_speichern() {
        update_option(self::OPT, [
            'an' => empty($_POST['ms_rp_an']) ? 0 : 1,
            'anteil' => max(1, min(100, (int)($_POST['ms_rp_anteil'] ?? 10))),
            'tage' => max(1, min(90, (int)($_POST['ms_rp_tage'] ?? 30))),
            'max_tag' => max(1, min(2000, (int)($_POST['ms_rp_max'] ?? 200))),
            'einwilligung' => empty($_POST['ms_rp_einw']) ? 0 : 1,
            'ausschluss' => sanitize_textarea_field(wp_unslash($_POST['ms_rp_aus'] ?? '')),
        ], false);
    }

    static function einstellungen_html($pro) {
        $o = self::opts(); $dis = $pro ? '' : ' disabled';
        return '<h3 style="margin-top:18px">Sitzungs-Wiedergabe' . ($pro ? '' : ' <span class="ms-pill">nur mit Pro</span>') . '</h3>'
            . '<p><label><input type="checkbox" name="ms_rp_an" value="1"' . checked(!empty($o['an']), true, false) . $dis . '> Aufzeichnen</label></p>'
            . '<p>Anteil der Seitenaufrufe: <input type="number" min="1" max="100" name="ms_rp_anteil" value="' . (int)$o['anteil'] . '" style="width:80px"' . $dis . '> % &nbsp; höchstens <input type="number" min="1" max="2000" name="ms_rp_max" value="' . (int)$o['max_tag'] . '" style="width:90px"' . $dis . '> Aufzeichnungen am Tag &nbsp; aufbewahren <input type="number" min="1" max="90" name="ms_rp_tage" value="' . (int)$o['tage'] . '" style="width:70px"' . $dis . '> Tage</p>'
            . '<p><label><input type="checkbox" name="ms_rp_einw" value="1"' . checked(!empty($o['einwilligung']), true, false) . $dis . '> Nur nach Einwilligung aufzeichnen</label> <span class="ms-note">(das Cookie-Banner setzt <code>window.msReplayOk = true</code> oder löst das Ereignis <code>ms-replay-ok</code> aus)</span></p>'
            . '<p>Nie aufzeichnen auf (eine Zeile je Adressanfang):<br><textarea name="ms_rp_aus" rows="3" cols="50" placeholder="/konto/&#10;/kasse/"' . $dis . '>' . esc_textarea((string)$o['ausschluss']) . '</textarea></p>'
            . '<p class="ms-note"><b>Was gespeichert wird:</b> Fenstergröße, Scrollen, Position von Maus oder Finger, Klicks mit Linktext. <b>Nicht:</b> Tastatur, Formularinhalte, Seiteninhalt, IP, Cookie. Abgespielt wird über der heutigen Fassung der Seite. '
            . '<b>Rechtlich</b> (keine Rechtsberatung): Mausbewegungen aufzuzeichnen geht über reine Zähler hinaus. Ob das ohne Einwilligung zulässig ist, ist umstritten. Wer ohne Cookie-Banner auskommen will, sollte die Wiedergabe nur mit Einwilligung nutzen oder rechtlich prüfen lassen und sie in der Datenschutzerklärung nennen.</p>'
            . '<details style="margin:8px 0"><summary><b>Widerspruch und Textbaustein für die Datenschutzerklärung</b> <span class="ms-note">(vorbereitet, auch wenn die Aufzeichnung aus ist)</span></summary>'
            . '<p class="ms-note">Schalter für Besucher: Den Kurzcode <code>[ms_wiedergabe_widerspruch]</code> in die Datenschutzerklärung einfügen. Er zeigt einen Knopf „Aufzeichnung in diesem Browser ausschalten“ (Deutsch, Englisch, Französisch, Spanisch je nach Sprache der Seite). Gespeichert wird nur ein Eintrag im Browser des Besuchers, nichts auf dem Server. „Do Not Track“ im Browser wird ebenfalls beachtet. Wirkt nur bei Seiten, die nach dem Widerspruch neu geladen werden.</p>'
            . '<p><b>Deutsch</b><br><textarea readonly rows="7" style="width:100%;max-width:720px" onclick="this.select()">' . esc_textarea(self::datenschutz_absatz(!empty($o['einwilligung']), (int)$o['tage'], (int)$o['anteil'])) . '</textarea></p>'
            . '<p><b>English</b><br><textarea readonly rows="7" style="width:100%;max-width:720px" onclick="this.select()">' . esc_textarea(self::datenschutz_absatz_en(!empty($o['einwilligung']), (int)$o['tage'], (int)$o['anteil'])) . '</textarea></p>'
            . '<p class="ms-note">Vor dem Einschalten bitte rechtlich prüfen lassen (Datenschutzbeauftragte/r oder Anwalt). Das ist keine Rechtsberatung.</p></details>';
    }

    // ---------- Backend: Liste und Abspieler ----------

    static function seite() {
        if (!current_user_can('manage_options')) return;
        Mini_Statistik::styles();
        echo Mini_Statistik_UI::css() . Mini_Statistik_Heatmap_Plus::css() . '<div class="wrap ms"><h1>Sitzungen <span class="ms-pill">Pro</span></h1>';
        if (!Mini_Statistik_Pro::an()) { echo '<div class="ms-card"><p>Die Sitzungs-Wiedergabe gehört zu Pro. Code eintragen unter <a href="' . esc_url(admin_url('admin.php?page=mini-statistik-einstellungen#ms-pro')) . '">Einstellungen → Pro</a>.</p></div></div>'; return; }
        global $wpdb; $t = self::tabelle();
        if (isset($_POST['ms_rp_del']) && check_admin_referer('ms_rp_del')) {
            $r = (string)$_POST['ms_rp_del'];
            if ($r === 'alle') $wpdb->query("DELETE FROM $t"); elseif (preg_match('/^[a-f0-9]{16}$/', $r)) $wpdb->query($wpdb->prepare("DELETE FROM $t WHERE rid = %s", $r));
            echo '<div class="updated"><p>Gelöscht.</p></div>';
        }
        $rid = preg_match('/^[a-f0-9]{16}$/', (string)($_GET['rid'] ?? '')) ? (string)$_GET['rid'] : '';
        if ($rid !== '') { echo self::abspieler($rid) . '</div>'; return; }
        if (empty(self::opts()['an'])) echo '<div class="notice notice-info inline"><p>Die Aufzeichnung ist aus. Einschalten unter <a href="' . esc_url(admin_url('admin.php?page=mini-statistik-einstellungen#ms-pro')) . '">Einstellungen → Pro</a>.</p></div>';
        echo self::liste() . '</div>' . Mini_Statistik::sortier_js();
    }

    static function liste() {
        global $wpdb; $t = self::tabelle(); $base = admin_url('admin.php?page=mini-statistik-replay');
        $w = '1=1'; $f = [];
        $pf = isset($_GET['rpfad']) ? Mini_Statistik_Heatmap::pfad(wp_unslash((string)$_GET['rpfad'])) : '';
        if ($pf !== '') { $w .= $wpdb->prepare(' AND pfad = %s', $pf); $f['rpfad'] = rawurlencode($pf); }
        if (in_array($_GET['rdev'] ?? '', ['d', 'm'], true)) { $w .= $wpdb->prepare(' AND dev = %s', $_GET['rdev']); $f['rdev'] = $_GET['rdev']; }
        if (!empty($_GET['rfrust'])) { $w .= ' AND frust > 0'; $f['rfrust'] = 1; }
        $rows = (array)$wpdb->get_results("SELECT rid, t0, pfad, dev, q, w, h, dauer, klicks, frust FROM $t WHERE $w ORDER BY t0 DESC LIMIT 200", ARRAY_A);
        $o = '<div class="ms-card ms-hp-filter"><b>Zeigen:</b> ';
        foreach (['' => 'alle Geräte', 'd' => 'Computer', 'm' => 'Handy'] as $k => $n) $o .= ($f['rdev'] ?? '') === $k ? '<b class="ms-chip ms-on">' . $n . '</b> ' : '<a class="ms-chip" href="' . esc_url(add_query_arg(array_filter(['rdev' => $k] + $f, 'strlen'), $base)) . '">' . $n . '</a> ';
        $o .= empty($f['rfrust']) ? '<a class="ms-chip" href="' . esc_url(add_query_arg(['rfrust' => 1] + $f, $base)) . '">nur mit Frust-Klicks</a>' : '<a class="ms-chip ms-on" href="' . esc_url(add_query_arg(array_diff_key($f, ['rfrust' => 1]), $base)) . '">nur mit Frust-Klicks ✕</a>';
        if ($pf !== '') $o .= ' <a class="ms-chip ms-on" href="' . esc_url(add_query_arg(array_diff_key($f, ['rpfad' => 1]), $base)) . '">' . esc_html($pf) . ' ✕</a>';
        $o .= '</div><div class="ms-card"><h2>Aufzeichnungen <small>(neueste zuerst, höchstens 200)</small></h2>';
        if (!$rows) return $o . '<p class="ms-leer">Noch keine Aufzeichnungen.</p></div>';
        $o .= '<table class="ms-tbl ms-fit ms-stack"><thead><tr><th>Seite</th><th>Zeit</th><th>Gerät</th><th class="num">Dauer</th><th class="num">Klicks</th><th class="num">Frust</th><th>Herkunft</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $u = add_query_arg(['rid' => $r['rid']], $base);
            $o .= '<tr><td class="ms-pgc"><a class="ms-dd" href="' . esc_url($u) . '">▶ ' . esc_html(Mini_Statistik::pg_name((string)$r['pfad'], Mini_Statistik::own_host(), false)) . '</a> <a class="ms-note" href="' . esc_url(add_query_arg(['rpfad' => rawurlencode((string)$r['pfad'])] + $f, $base)) . '" title="Nur diese Seite">⌕</a></td>'
                . '<td data-l="Zeit">' . esc_html(wp_date('d.m.y H:i', strtotime($r['t0'] . ' UTC'))) . '</td><td data-l="Gerät">' . ($r['dev'] === 'm' ? 'Handy' : 'Computer') . ' <span class="ms-note">' . (int)$r['w'] . '×' . (int)$r['h'] . '</span></td>'
                . '<td class="num" data-l="Dauer">' . esc_html(Mini_Statistik::fmt_time((int)$r['dauer'])) . '</td><td class="num" data-l="Klicks">' . (int)$r['klicks'] . '</td><td class="num" data-l="Frust">' . ((int)$r['frust'] ? '<b style="color:#b32d2e">' . (int)$r['frust'] . '</b>' : '0') . '</td><td data-l="Herkunft">' . esc_html(Mini_Statistik_Heatmap_Plus::QUELLEN[$r['q']] ?? '') . '</td></tr>';
        }
        $o .= '</tbody></table><form method="post" style="margin-top:10px" onsubmit="return confirm(\'Alle Aufzeichnungen löschen?\')">' . wp_nonce_field('ms_rp_del', '_wpnonce', true, false) . '<button class="button" name="ms_rp_del" value="alle">Alle Aufzeichnungen löschen</button></form></div>';
        return $o;
    }

    static function abspieler($rid) {
        global $wpdb; $t = self::tabelle();
        $r = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE rid = %s", $rid), ARRAY_A); $r = $r ? (array)$r : null;
        $zur = admin_url('admin.php?page=mini-statistik-replay');
        if (!$r) return '<div class="ms-card"><p><a href="' . esc_url($zur) . '">← Alle Aufzeichnungen</a></p><p class="ms-leer">Diese Aufzeichnung gibt es nicht (mehr).</p></div>';
        $ev = json_decode('[' . (string)$r['ev'] . ']', true); if (!is_array($ev)) $ev = [];
        usort($ev, function ($a, $b) { return $a[0] <=> $b[0]; });
        $src = add_query_arg('ms_rf', '1', Mini_Statistik_Heatmap::seiten_url((string)$r['pfad']));
        $src = remove_query_arg('ms_heat', $src);
        $daten = json_encode(['ev' => $ev, 'w' => (int)$r['w'] ?: 1280, 'h' => (int)$r['h'] ?: 800], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $o = '<div class="ms-card"><p class="ms-krumen"><a href="' . esc_url($zur) . '">← Alle Aufzeichnungen</a></p><div class="ms-kopf"><h2>' . esc_html(Mini_Statistik::pg_name((string)$r['pfad'], Mini_Statistik::own_host(), false)) . '</h2>'
            . '<form method="post" onsubmit="return confirm(\'Diese Aufzeichnung löschen?\')">' . wp_nonce_field('ms_rp_del', '_wpnonce', true, false) . '<button class="button" name="ms_rp_del" value="' . esc_attr($rid) . '">Löschen</button></form></div>'
            . '<p class="ms-note">' . esc_html(wp_date('d.m.Y H:i', strtotime($r['t0'] . ' UTC'))) . ' · ' . ($r['dev'] === 'm' ? 'Handy' : 'Computer') . ' ' . (int)$r['w'] . '×' . (int)$r['h'] . ' · ' . esc_html(Mini_Statistik::fmt_time((int)$r['dauer'])) . ' · ' . (int)$r['klicks'] . ' Klicks' . ((int)$r['frust'] ? ' · <b style="color:#b32d2e">' . (int)$r['frust'] . ' Frust-Klicks</b>' : '') . ' · Herkunft: ' . esc_html(Mini_Statistik_Heatmap_Plus::QUELLEN[$r['q']] ?? '') . '</p></div>';
        $o .= '<div class="ms-card ms-rp"><div class="ms-rp-st"><button type="button" class="button button-primary" id="ms-rp-play">▶ Abspielen</button> <select id="ms-rp-v"><option value="1">1×</option><option value="2" selected>2×</option><option value="4">4×</option><option value="8">8×</option></select> <label><input type="checkbox" id="ms-rp-skip" checked> Pausen überspringen</label> <span id="ms-rp-zeit" class="ms-note">0:00</span></div>'
            . '<input type="range" id="ms-rp-pos" min="0" max="1000" value="0" style="width:100%">'
            . '<div class="ms-rp-buehne" id="ms-rp-b"><div class="ms-rp-skala" id="ms-rp-s"><iframe id="ms-rp-f" src="' . esc_url($src) . '" sandbox="allow-same-origin" referrerpolicy="same-origin" title="Seite"></iframe><div class="ms-rp-zeiger" id="ms-rp-z"></div><div class="ms-rp-hint" id="ms-rp-h">Tab im Hintergrund</div></div></div>'
            . '<p class="ms-note">Abgespielt wird über der heutigen Fassung der Seite (Inhalte können sich seitdem geändert haben). Rote Kreise = Klicks, dunkelrot = Frust-Klicks. Die Seite im Rahmen ist nur zum Ansehen, Skripte der Seite laufen darin nicht.</p>'
            . '<h3>Ereignisse</h3><ol class="ms-rp-liste" id="ms-rp-l"></ol></div>';
        $o .= '<style>.ms-rp-buehne{position:relative;overflow:hidden;border:1px solid #dcdcde;border-radius:10px;background:#f6f7f7;margin-top:10px}.ms-rp-skala{position:absolute;left:0;top:0;transform-origin:0 0}.ms-rp-skala iframe{border:0;display:block;background:#fff}'
            . '.ms-rp-zeiger{position:absolute;left:0;top:0;width:18px;height:18px;margin:-3px 0 0 -3px;pointer-events:none;background:no-repeat url("data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 18 18%27%3E%3Cpath d=%27M2 1l12 7-5 1.5L6.5 15z%27 fill=%27%23111%27 stroke=%27%23fff%27 stroke-width=%271.2%27/%3E%3C/svg%3E");transition:left .1s linear,top .1s linear}'
            . '.ms-rp-k{position:absolute;width:30px;height:30px;margin:-15px 0 0 -15px;border-radius:50%;border:3px solid #d63638;pointer-events:none;animation:msk 1s ease-out forwards}.ms-rp-k.r{border-color:#8a1f11;background:rgba(214,54,56,.25)}@keyframes msk{from{transform:scale(.3);opacity:1}to{transform:scale(1.4);opacity:0}}'
            . '.ms-rp-hint{display:none;position:absolute;left:50%;top:40%;transform:translate(-50%,-50%);background:rgba(0,0,0,.75);color:#fff;padding:10px 16px;border-radius:8px;font-size:18px}.ms-rp-st{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:8px}'
            . '.ms-rp-liste{max-height:260px;overflow:auto;font-size:13px;margin-left:22px}.ms-rp-liste li{cursor:pointer;padding:2px 0}.ms-rp-liste li:hover{color:#2271b1}.ms-rp-liste li.on{font-weight:600}</style>';
        $o .= '<script>(function(){var D=' . $daten . ',E=D.ev,f=document.getElementById("ms-rp-f"),s=document.getElementById("ms-rp-s"),b=document.getElementById("ms-rp-b"),z=document.getElementById("ms-rp-z"),hh=document.getElementById("ms-rp-h"),pos=document.getElementById("ms-rp-pos"),zt=document.getElementById("ms-rp-zeit"),pl=document.getElementById("ms-rp-play"),vv=document.getElementById("ms-rp-v"),sk=document.getElementById("ms-rp-skip"),L=document.getElementById("ms-rp-l");'
            . 'var W=D.w,H=D.h,end=E.length?E[E.length-1][0]:0,t=0,run=false,last=0,k;'
            . 'f.style.width=W+"px";f.style.height=H+"px";'
            . 'function fit(){k=Math.min(1,(b.clientWidth-2)/W,(window.innerHeight*0.75)/H);s.style.transform="scale("+k+")";s.style.left=Math.max(0,Math.round((b.clientWidth-W*k)/2))+"px";b.style.height=Math.round(H*k)+"px"}fit();addEventListener("resize",fit);'
            . 'function mmss(x){x=Math.round(x/10);return Math.floor(x/60)+":"+("0"+(x%60)).slice(-2)}'
            . 'function scr(y){try{f.contentWindow.scrollTo(0,y)}catch(x){}}'
            . 'function geo(w,h){W=w;H=h;f.style.width=W+"px";f.style.height=H+"px";fit()}'
            . 'function mark(e){var d=document.createElement("div");d.className="ms-rp-k"+(e[1]==="r"?" r":"");d.style.left=e[2]+"px";d.style.top=e[3]+"px";s.appendChild(d);setTimeout(function(){d.remove()},1100)}'
            . 'function apply(e,fx){var a=e[1];if(a==="g"){geo(e[2],e[3]);scr(e[5])}else if(a==="s")scr(e[2]);else if(a==="m"||a==="t"||a==="c"||a==="r"){z.style.left=e[2]+"px";z.style.top=e[3]+"px";if(fx&&(a==="c"||a==="r"))mark(e)}else if(a==="z")geo(e[2],e[3]);else if(a==="h")hh.style.display=e[2]?"block":"none"}'
            . 'function seek(nt){t=nt;hh.style.display="none";for(var i=0;i<E.length&&E[i][0]<=t;i++)apply(E[i],false);last=i;show()}'
            . 'function show(){zt.textContent=mmss(t)+" / "+mmss(end);pos.value=end?Math.round(1000*t/end):0}'
            . 'var tp=0;function loop(ts){if(!run)return;var dt=tp?(ts-tp)/100*(+vv.value):0;tp=ts;t+=dt;'
            . 'if(sk.checked&&last<E.length&&E[last][0]-t>30)t=E[last][0]-5;'
            . 'while(last<E.length&&E[last][0]<=t){apply(E[last],true);last++}show();if(last>=E.length&&t>=end){run=false;pl.textContent="▶ Nochmal";return}requestAnimationFrame(loop)}'
            . 'pl.onclick=function(){if(run){run=false;pl.textContent="▶ Abspielen";return}if(last>=E.length)seek(0);run=true;tp=0;pl.textContent="⏸ Pause";requestAnimationFrame(loop)};'
            . 'pos.oninput=function(){seek(Math.round(end*pos.value/1000))};'
            . 'var nm={c:"Klick",r:"Frust-Klick",h:"Tab",f:"Eingabefeld aktiv",z:"Fenster geändert"};E.forEach(function(e){if(!nm[e[1]])return;var li=document.createElement("li");li.textContent=mmss(e[0])+"  "+nm[e[1]]+(e[1]==="h"?(e[2]?" im Hintergrund":" wieder vorne"):"")+((e[1]==="c"||e[1]==="r")&&e[4]?": "+e[4]:"");li.onclick=function(){seek(Math.max(0,e[0]-20))};L.appendChild(li)});'
            . 'f.addEventListener("load",function(){seek(0)});})();</script>';
        return $o;
    }
}
