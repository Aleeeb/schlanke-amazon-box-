<?php
/**
 * 1AB-Test-Statistik – Heatmap Plus (ab 0.64): was die Streifen-Heatmap nicht zeigt.
 *
 * 1. Lesetiefe je Überschrift (h2/h3): wie viele Aufrufe erreichen welche Überschrift, wie lange wird darunter gelesen.
 * 2. Produktstellen: wie oft war eine Amazon-/eBay-Stelle wirklich zu sehen (mind. die Hälfte, mind. 1 Sekunde) und wie oft wurde sie geklickt.
 * 3. Klicks je Element (Link, Knopf, Bild) statt nach Koordinaten.
 * 4. Frust-Klicks: 3 Klicks oder mehr in 1 Sekunde auf dieselbe Stelle.
 * 5. Tote Klicks: Klick auf ein Bild ohne Link oder auf etwas, das klickbar aussieht, aber nichts tut.
 * 6. Hinweise: einfache Regeln, die aus den Zahlen Vorschläge machen.
 * 7. Vergleich Handy/Computer und Zeitraum davor; 8. Filter nach Herkunftsart (Suche, Social, KI, andere, direkt).
 *
 * Datenschutz wie die Heatmap: nur Zähler je Seite, Tag, Gerätegruppe, Herkunftsart und Element. Keine IP, kein Cookie,
 * keine Besucherkennung, keine Eingaben aus Formularen. Gespeicherte Texte stammen nur aus der Seite selbst
 * (Überschrift, Linktext, Bild-Alt-Text). Passt damit in „Pure“.
 */
if (!defined('ABSPATH')) exit;

class Mini_Statistik_Heatmap_Plus {
    const ARTEN = ['v' => 'Aufruf', 'h' => 'Überschrift erreicht', 'b' => 'Produktstelle gesehen', 'c' => 'Produktstelle geklickt', 'e' => 'Element geklickt', 'r' => 'Frust-Klick', 't' => 'Toter Klick'];
    const QUELLEN = ['g' => 'Suchmaschinen', 's' => 'Soziale Netze', 'k' => 'KI-Assistenten', 'a' => 'Andere Seiten', 'd' => 'Direkt / unbekannt', 'i' => 'Eigene Seite'];

    static function init() {
        add_action('rest_api_init', [__CLASS__, 'routes']);
        add_action('mini_statistik_cleanup', [__CLASS__, 'aufraeumen']);
    }

    static function tabelle() { global $wpdb; return $wpdb->prefix . 'ms_heat_el'; }

    static function tabelle_anlegen() {
        global $wpdb;
        if (!isset($wpdb)) return;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $t = self::tabelle();
        dbDelta("CREATE TABLE $t (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tag DATE NOT NULL,
            pfad VARCHAR(190) NOT NULL DEFAULT '',
            dev CHAR(1) NOT NULL DEFAULT 'd',
            q CHAR(1) NOT NULL DEFAULT 'd',
            art CHAR(1) NOT NULL,
            eh CHAR(12) NOT NULL DEFAULT '',
            el VARCHAR(120) NOT NULL DEFAULT '',
            n INT UNSIGNED NOT NULL DEFAULT 0,
            s INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY zaehler (tag, pfad, dev, q, art, eh),
            KEY pfad_tag (pfad, tag)
        ) {$wpdb->get_charset_collate()};");
    }

    static function routes() {
        register_rest_route('mini-statistik/v1', '/heat-plus', ['methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => [__CLASS__, 'rest_speichern']]);
    }

    static function endpunkt() { return home_url('/?rest_route=/mini-statistik/v1/heat-plus'); }

    /** Text aus der Seite säubern: keine Zahlenreihen (z. B. Telefonnummern), keine Mail-Adressen, höchstens 100 Zeichen. Reine Funktion. */
    static function text($s) {
        $s = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string)$s)));
        $s = preg_replace('/\S+@\S+/u', '…', $s);
        $s = preg_replace('/\d[\d\s\/\-]{6,}\d/u', '…', $s);
        return mb_substr($s, 0, 100);
    }

    /**
     * Meldung aus dem Browser prüfen und in Zählerzeilen [art, el, n, s] zerlegen. Reine Funktion (getestet).
     * h: [[nr, text, sek], ...] erreichte Überschriften; b/c: [schlüssel, ...] gesehene/geklickte Produktstellen; e/r/t: [schlüssel, ...]
     */
    static function zeilen(array $d) {
        $z = [];
        if (!empty($d['f'])) $z[] = ['v', '', 1, 0];
        foreach (array_slice((array)($d['h'] ?? []), 0, 40) as $h) {
            if (!is_array($h) || count($h) < 2) continue;
            $nr = max(0, min(99, (int)$h[0])); $tx = self::text($h[1]);
            if ($tx === '') continue;
            $z[] = ['h', sprintf('%02d', $nr) . '|' . $tx, empty($h[3]) ? 1 : 0, max(0, min(900, (int)($h[2] ?? 0)))];
        }
        foreach (['b', 'c', 'e', 'r', 't'] as $a) {
            foreach (array_slice((array)($d[$a] ?? []), 0, 30) as $k) {
                $k = self::text(is_scalar($k) ? $k : '');
                if ($k !== '') $z[] = [$a, $k, 1, 0];
            }
        }
        return $z;
    }

    static function quelle($q) { return isset(self::QUELLEN[$q]) ? $q : 'd'; }

    static function rest_speichern($req) {
        $none = new WP_REST_Response(null, 204);
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (!Mini_Statistik_Heatmap::an() || Mini_Statistik::is_bot($ua) || Mini_Statistik_Heatmap::ist_redaktion()) return $none;
        $d = json_decode((string)$req->get_body(), true);
        if (!is_array($d) || !Mini_Statistik_Heatmap::erlaubt()) return $none;
        self::speichern($d);
        return $none;
    }

    static function speichern(array $d) {
        global $wpdb;
        if (!isset($wpdb)) return;
        $pfad = Mini_Statistik_Heatmap::pfad((string)($d['p'] ?? ''));
        if ($pfad === '') return;
        $z = self::zeilen($d);
        if (!$z) return;
        $dev = ($d['dev'] ?? '') === 'm' ? 'm' : 'd'; $q = self::quelle((string)($d['q'] ?? '')); $tag = gmdate('Y-m-d');
        $t = self::tabelle(); $teile = [];
        foreach ($z as [$a, $el, $n, $s]) $teile[] = $wpdb->prepare('(%s,%s,%s,%s,%s,%s,%s,%d,%d)', $tag, $pfad, $dev, $q, $a, substr(md5($el), 0, 12), $el, $n, $s);
        $wpdb->query("INSERT INTO $t (tag, pfad, dev, q, art, eh, el, n, s) VALUES " . implode(',', $teile) . ' ON DUPLICATE KEY UPDATE n = n + VALUES(n), s = s + VALUES(s)');
    }

    static function aufraeumen() {
        global $wpdb;
        if (!isset($wpdb)) return;
        $wpdb->query($wpdb->prepare('DELETE FROM ' . self::tabelle() . ' WHERE tag < %s', gmdate('Y-m-d', time() - Mini_Statistik_Heatmap::TAGE * DAY_IN_SECONDS)));
    }

    /** Teil des Zählskripts (läuft nur zusammen mit der Heatmap; nutzt c und tx aus dem Zählskript). Liest nie Eingaben aus Formularen. */
    static function skript() {
        return 'if(c.hp)(function(){var G=innerWidth<768?"m":"d",F=1,HD=[],HS={},BS={},BC=[],E=[],R=[],T=[],BV={},LC=[],cur=-1;'
            // Herkunftsart aus dem Referrer (nur die Art wird gesendet, nicht die Adresse)
            . 'var Q=(function(){var r="";try{r=new URL(document.referrer).hostname}catch(x){}if(!r)return"d";if(r===location.hostname)return"i";'
            . 'if(/chatgpt|openai|perplexity|gemini\\.google|claude\\.ai|copilot|you\\.com|poe\\.com|mistral|deepseek|grok|meta\\.ai|kagi|phind/.test(r))return"k";'
            . 'if(/google\\.|bing\\.|duckduckgo|ecosia|yahoo\\.|startpage|qwant|brave\\.com|yandex|baidu/.test(r))return"g";'
            . 'if(/facebook|instagram|pinterest|(^|\\.)t\\.co$|twitter|(^|\\.)x\\.com$|youtube|reddit|tiktok|whatsapp|linkedin|mastodon|telegram/.test(r))return"s";return"a"})();'
            . 'function tx_(s){return(s||"").replace(/\\s+/g," ").trim().slice(0,90)}'
            . 'function asin(a){var m=(a.href||"").match(/\\/(?:dp|gp\\/product|gp\\/aw\\/d)\\/([A-Z0-9]{10})/i)||(a.href||"").match(/\\/itm\\/(?:[^\\/]*\\/)?(\\d{9,})/);return a.getAttribute("data-sab-asin")||(m?m[1].toUpperCase():"")}'
            . 'function shop(a){return a&&a.hostname&&/amazon\\.|amzn\\.|(^|\\.)a\\.co$|ebay\\./i.test(a.hostname)}'
            // Element beschreiben: Art, Ziel, Text (nie Inhalte aus Eingabefeldern)
            . 'function desc(e){if(!e||!e.tagName)return"";var a=e.closest("a[href]"),b=e.closest("button,[role=button],input[type=submit],summary"),i=e.closest("img");'
            . 'if(a){var h="";try{h=a.hostname===location.hostname?a.pathname:a.hostname}catch(x){}return"Link "+h+" · "+tx_(a.textContent||(a.querySelector("img")&&a.querySelector("img").alt)||a.title)}'
            . 'if(b)return"Knopf · "+tx_(b.textContent||b.value||b.getAttribute("aria-label"));if(i)return"Bild · "+tx_(i.alt||(i.currentSrc||i.src||"").split("/").pop().split("?")[0]);'
            . 'if(/^(INPUT|TEXTAREA|SELECT|LABEL)$/.test(e.tagName))return"";return""}'
            // Überschriften im Inhalt
            // 0.64.3: Positionen der Überschriften werden einmal gemerkt (und alle 20 Sekunden sowie beim Verändern der Fenstergröße aufgefrischt); der Sekundentakt liest dann nur noch scrollY, keine Layout-Daten
            . 'var PS=[],tk=0;function pos(){var y=scrollY;PS=HD.map(function(h){return h.getBoundingClientRect().top+y})}'
            . 'function heads(){var r=document.querySelector("article .entry-content,.entry-content,article,main")||document.body;HD=[].slice.call(r.querySelectorAll("h2,h3")).filter(function(h){return tx_(h.textContent)}).slice(0,40);pos()}'
            . 'function sec(){var y=scrollY+innerHeight*0.4,k=-1,i;for(i=0;i<PS.length;i++){if(PS[i]<=y)k=i;else break}return k}'
            . 'var rz=0;addEventListener("resize",function(){clearTimeout(rz);rz=setTimeout(pos,400)},{passive:true});'
            . 'setInterval(function(){if(document.hidden||!HD.length)return;if(++tk%20===0)pos();var i,b=scrollY+innerHeight;for(i=0;i<PS.length;i++){if(PS[i]<b&&!HS[i])HS[i]={s:0,n:1}}cur=sec();if(cur>=0){HS[cur]=HS[cur]||{s:0,n:1};HS[cur].s++}},1000);'
            // Produktstellen: sichtbar (mind. 50 %) mind. 1 Sekunde
            . 'var PL=[],PK=[];function prods(){var seen={};[].slice.call(document.querySelectorAll("a[href]")).forEach(function(a){if(!shop(a)&&!a.hasAttribute("data-sab-asin"))return;'
            . 'var box=a.closest(".sab-karte,.sab-box,.sab-karten,figure,.wp-block-image,td")||a,id=asin(a)||("Link "+tx_(a.textContent).slice(0,40));if(PL.indexOf(box)>-1)return;seen[id]=(seen[id]||0)+1;'
            . 'var nm=tx_((box.querySelector&&box.querySelector("img")&&box.querySelector("img").alt)||a.textContent).slice(0,50);PL.push(box);PK.push(id+(seen[id]>1?" #"+seen[id]:"")+(nm&&nm!==id?" · "+nm:""))});'
            . 'if(!window.IntersectionObserver)return;var io=new IntersectionObserver(function(es){es.forEach(function(x){var i=PL.indexOf(x.target);if(i<0)return;if(x.isIntersecting){BV[i]=BV[i]||setTimeout(function(){BS[PK[i]]=1;io.unobserve(x.target)},1000)}else if(BV[i]&&!BS[PK[i]]){clearTimeout(BV[i]);BV[i]=0}})},{threshold:0.5});PL.forEach(function(b){io.observe(b)})}'
            // Klicks: Element, Produktstelle, Frust, tot
            . 'document.addEventListener("click",function(e){var el=e.target,d=desc(el),now=Date.now(),a=el.closest&&el.closest("a[href]");'
            . 'for(var i=0;i<PL.length;i++)if(PL[i].contains(el)&&a){if(BC.indexOf(PK[i])<0)BC.push(PK[i]);if(!BS[PK[i]])BS[PK[i]]=1;break}'
            . 'if(d&&E.length<30)E.push(d);'
            . 'LC=LC.filter(function(c){return now-c[0]<1000&&Math.abs(c[1]-e.clientX)<30&&Math.abs(c[2]-e.clientY)<30});LC.push([now,e.clientX,e.clientY]);if(LC.length===3&&R.length<10)R.push(d||("Stelle bei "+Math.round(100*(e.pageY/Math.max(document.documentElement.scrollHeight,1)))+" % der Seite"));'
            . 'var ia=el.closest&&el.closest("a,button,input,select,textarea,label,summary,[onclick],[role=button],[tabindex],video,audio,iframe");'
            . 'if(!ia){var pt=false;try{pt=getComputedStyle(el).cursor==="pointer"}catch(x){}if(el.tagName==="IMG"||pt){var mo=0,ob=null;try{ob=new MutationObserver(function(){mo=1});ob.observe(document.documentElement,{subtree:true,childList:true,attributes:true})}catch(x){}setTimeout(function(){if(ob)ob.disconnect();if(!mo&&T.length<10)T.push(el.tagName==="IMG"?"Bild ohne Link · "+tx_(el.alt||(el.currentSrc||el.src||"").split("/").pop().split("?")[0]):"Sieht klickbar aus · "+tx_(el.textContent).slice(0,60))},700)}}},true);'
            . 'function S(){var h=[],k;for(k in HS)h.push([+k,tx_(HD[k]&&HD[k].textContent),HS[k].s,HS[k].x?1:0]);var b=Object.keys(BS).filter(function(x){return BS[x]===1});'
            . 'if(!F&&!h.length&&!b.length&&!BC.length&&!E.length&&!R.length&&!T.length)return;var o={p:location.pathname,dev:G,q:Q,h:h,b:b,c:BC,e:E,r:R,t:T};if(F){o.f=1;F=0}'
            . 'try{tx(c.hp,new Blob([JSON.stringify(o)],{type:"text/plain"}))}catch(x){}for(k in HS){HS[k].s=0;HS[k].x=1}b.forEach(function(x){BS[x]=2});BC=[];E=[];R=[];T=[]}'
            . 'function go(){heads();prods()}if(document.readyState==="complete")go();else addEventListener("load",go);'
            . 'addEventListener("pagehide",S);document.addEventListener("visibilitychange",function(){if(document.hidden)S()});})();' . "\n";
    }

    // ---------- Klickliste (ab 0.64.3): „Das wurde am meisten angeklickt“ ----------

    /** Gespeicherten Elementnamen („Link amazon.de · Text“, „Bild · alt“, „Knopf · Text“) lesbar machen. Reine Funktion (getestet). */
    static function lesbar($k) {
        $k = trim((string)$k);
        // gespeicherte Namen sind getrimmt: „Link amazon.de ·“ (ohne Text) hat kein Leerzeichen am Ende
        if (preg_match('/^Link(?: (\S+))? ·(?: (.*))?$/su', $k, $m)) {
            $ziel = $m[1] ?? ''; $tx = trim($m[2] ?? '');
            return ['art' => 'Link', 'ziel' => $ziel, 'text' => $tx !== '' ? $tx : ($ziel !== '' ? $ziel : 'Link ohne Text')];
        }
        if (preg_match('/^Bild ohne Link ·(?: (.*))?$/su', $k, $m)) return ['art' => 'Bild', 'ziel' => '', 'text' => trim($m[1] ?? '') !== '' ? trim($m[1]) : 'Bild ohne Link'];
        if (preg_match('/^(Knopf|Bild) ·(?: (.*))?$/su', $k, $m)) return ['art' => $m[1], 'ziel' => '', 'text' => trim($m[2] ?? '') !== '' ? trim($m[2]) : $m[1] . ' ohne Text'];
        return ['art' => 'Stelle', 'ziel' => '', 'text' => $k];
    }

    /** Einfache Zeile: „Link: Text (amazon.de)“ für die Anzeige im Rahmen auf der Seite. */
    static function lesbar_text($k) {
        $l = self::lesbar($k);
        return $l['art'] . ': ' . self::kurz($l['text']) . ($l['ziel'] !== '' ? ' (' . $l['ziel'] . ')' : '');
    }

    /** Meistgeklickte Elemente einer Seite (oder $pfad = '' für die ganze Website) als [[Schlüssel, n], …], absteigend. */
    static function klick_rohdaten($pfad, $dev = '', $limit = 15, $von = null) {
        global $wpdb;
        if (!isset($wpdb) || !self::tabelle_da()) return [];
        $von = $von ?: gmdate('Y-m-d', time() - Mini_Statistik_Heatmap::TAGE * DAY_IN_SECONDS);
        $ck = $pfad === '' ? 'ms_klick_' . (in_array($dev, ['d', 'm'], true) ? $dev : 'x') . '_' . (int)$limit . '_' . $von : ''; // ganze Website: 10 Minuten zwischenspeichern, die Abfrage läuft über alle Seiten
        if ($ck !== '' && ($c = get_transient($ck)) !== false) return (array)$c;
        $w = $wpdb->prepare('art = %s AND tag >= %s', 'e', $von);
        if ($pfad !== '') $w .= $wpdb->prepare(' AND pfad = %s', $pfad);
        if (in_array($dev, ['d', 'm'], true)) $w .= $wpdb->prepare(' AND dev = %s', $dev);
        $rows = (array)$wpdb->get_results('SELECT MAX(el) el, SUM(n) n, COUNT(DISTINCT pfad) seiten FROM ' . self::tabelle() . " WHERE $w GROUP BY eh ORDER BY n DESC LIMIT " . max(1, (int)$limit), ARRAY_A);
        $o = [];
        foreach ($rows as $r) $o[] = [(string)$r['el'], (int)$r['n'], (int)$r['seiten']];
        if ($ck !== '') set_transient($ck, $o, 10 * MINUTE_IN_SECONDS);
        return $o;
    }

    static function tabelle_da() {
        global $wpdb;
        static $da = null;
        if ($da === null) $da = isset($wpdb) && (bool)$wpdb->get_var("SHOW TABLES LIKE '" . esc_sql(self::tabelle()) . "'");
        return $da;
    }

    /** Karte „Das wurde am meisten angeklickt“. $liste = [[Schlüssel, n, Seiten], …]; $alle = Anteil bezogen auf Summe der Liste. Reine Funktion. */
    static function klick_karte($titel, array $liste, $leer, $mit_seiten = false) {
        $o = '<div class="ms-card ms-klickliste"><h2>' . esc_html($titel) . '</h2>';
        if (!$liste) return $o . '<p class="ms-leer">' . esc_html($leer) . '</p></div>';
        $mx = max(1, max(array_column($liste, 1))); $sum = max(1, array_sum(array_column($liste, 1)));
        $o .= '<table class="ms-tbl ms-fit ms-stack"><thead><tr><th class="num">#</th><th>Was wurde angeklickt?</th><th>Wohin</th><th class="num">Klicks</th>' . ($mit_seiten ? '<th class="num">Seiten</th>' : '') . '</tr></thead><tbody>';
        foreach (array_values($liste) as $i => $x) {
            $l = self::lesbar($x[0]);
            $o .= '<tr><td class="num" data-l="#">' . ($i + 1) . '</td><td data-l="Was"><span class="ms-chip ms-art">' . esc_html($l['art']) . '</span> ' . esc_html(self::kurz($l['text'])) . '</td>'
                . '<td data-l="Wohin">' . esc_html($l['ziel']) . '</td>'
                . '<td class="num" data-l="Klicks"><span class="ms-hp-bar"><i style="width:' . round(100 * $x[1] / $mx) . '%"></i></span> <b>' . (int)$x[1] . '</b></td>'
                . ($mit_seiten ? '<td class="num" data-l="Seiten">' . (int)($x[2] ?? 0) . '</td>' : '') . '</tr>';
        }
        return $o . '</tbody></table><p class="ms-note">Klicks auf Links, Knöpfe und Bilder, letzte ' . Mini_Statistik_Heatmap::TAGE . ' Tage (Messung ab Version 0.64). Gleiche Links zählen zusammen. Klicks daneben stehen nur in der Punkte-Übersicht.</p></div>';
    }

    /** Karte für die Übersicht aller Seiten. */
    static function top_karte() {
        return self::klick_karte('Das wird auf dieser Website am meisten angeklickt', self::klick_rohdaten('', '', 15), 'Noch keine Klicks auf Links, Knöpfe oder Bilder gemessen.', true);
    }

    // ---------- Auswertung ----------

    /** Zeilen einer Seite lesen: $von/$bis Datum, $dev '', 'd' oder 'm', $q '' oder Herkunftsart */
    static function rohdaten($pfad, $von, $bis, $dev = '', $q = '') {
        global $wpdb;
        if (!isset($wpdb) || $pfad === '') return [];
        $w = $wpdb->prepare('pfad = %s AND tag >= %s AND tag <= %s', $pfad, $von, $bis);
        if (in_array($dev, ['d', 'm'], true)) $w .= $wpdb->prepare(' AND dev = %s', $dev);
        if ($q !== '' && isset(self::QUELLEN[$q])) $w .= $wpdb->prepare(' AND q = %s', $q);
        return (array)$wpdb->get_results('SELECT art, MAX(el) el, SUM(n) n, SUM(s) s FROM ' . self::tabelle() . " WHERE $w GROUP BY art, eh", ARRAY_A);
    }

    /** Zusammenfassen. Reine Funktion (getestet). */
    static function auswerten(array $rows) {
        $o = ['v' => 0, 'h' => [], 'b' => [], 'c' => [], 'e' => [], 'r' => [], 't' => []];
        foreach ($rows as $r) {
            $a = (string)$r['art']; $n = (int)$r['n'];
            if ($a === 'v') { $o['v'] += $n; continue; }
            if ($a === 'h') { $o['h'][(string)$r['el']] = ['n' => $n + ($o['h'][(string)$r['el']]['n'] ?? 0), 's' => (int)$r['s'] + ($o['h'][(string)$r['el']]['s'] ?? 0)]; continue; }
            if (isset($o[$a])) $o[$a][(string)$r['el']] = ($o[$a][(string)$r['el']] ?? 0) + $n;
        }
        ksort($o['h'], SORT_STRING);
        foreach (['b', 'c', 'e', 'r', 't'] as $a) arsort($o[$a]);
        return $o;
    }

    /** Produktstellen: gesehen, geklickt, Klickrate je Sichtkontakt. Reine Funktion. */
    static function produkte(array $d) {
        $o = [];
        foreach (array_unique(array_merge(array_keys($d['b']), array_keys($d['c']))) as $k) {
            $g = (int)($d['b'][$k] ?? 0); $c = (int)($d['c'][$k] ?? 0); $g = max($g, $c);
            $o[$k] = ['gesehen' => $g, 'klicks' => $c, 'rate' => $g ? $c / $g : 0, 'anteil' => $d['v'] ? min(1, $g / $d['v']) : 0];
        }
        uasort($o, function ($a, $b) { return $b['gesehen'] <=> $a['gesehen']; });
        return $o;
    }

    /** Hinweise aus den Zahlen (einfache Regeln, keine KI). Reine Funktion (getestet). $vgl = dieselbe Seite auf dem anderen Gerät (oder null). */
    static function hinweise(array $d, $vgl = null) {
        $h = []; $v = (int)$d['v'];
        if ($v < 20) return [['info', 'Noch wenige Aufrufe (' . $v . '). Hinweise erscheinen ab 20 Aufrufen mit Messung.']];
        $p = self::produkte($d);
        if ($p) {
            $max_anteil = max(array_column($p, 'anteil'));
            if ($max_anteil < 0.5) $h[] = ['warn', 'Höchstens ' . round(100 * $max_anteil) . ' % der Aufrufe sehen überhaupt eine Produktstelle. Eine Produktbox weiter oben (vor der ersten Überschrift, an der viele aussteigen) bringt meist mehr Klicks.'];
            $raten = array_filter($p, function ($x) { return $x['gesehen'] >= 15; });
            if (count($raten) >= 2) {
                $best = max(array_column($raten, 'rate'));
                foreach ($raten as $k => $x) if ($best > 0 && $x['rate'] < $best / 3) $h[] = ['tipp', '„' . self::kurz($k) . '“ wird oft gesehen (' . $x['gesehen'] . '×), aber selten geklickt (' . number_format_i18n(100 * $x['rate'], 1) . ' %). Die beste Stelle schafft ' . number_format_i18n(100 * $best, 1) . ' %. Bild, Text oder Knopf angleichen?'];
            }
        }
        $vor = null;
        foreach ($d['h'] as $k => $x) {
            $a = $x['n'] / $v;
            if ($vor !== null && $vor[1] - $a >= 0.25) $h[] = ['warn', 'Vor „' . self::kurz($k) . '“ steigen viele aus: ' . round(100 * $vor[1]) . ' % lesen bis „' . self::kurz($vor[0]) . '“, nur ' . round(100 * $a) . ' % kommen weiter.'];
            $vor = [$k, $a];
        }
        foreach ($d['t'] as $k => $n) if ($n >= 5) $h[] = ['tipp', $n . ' tote Klicks auf „' . self::kurz($k) . '“: Besucher erwarten hier einen Link. Verlinken lohnt sich (bei Produktbildern: direkter Partnerlink).'];
        foreach ($d['r'] as $k => $n) if ($n >= 3) $h[] = ['warn', $n . ' Frust-Klicks auf „' . self::kurz($k) . '“: hier klicken Besucher mehrmals schnell, weil nichts passiert. Bitte prüfen.'];
        if (is_array($vgl) && $vgl['v'] >= 20 && $p) {
            $pv = self::produkte($vgl); $a1 = max(array_column($p, 'anteil')); $a2 = $pv ? max(array_column($pv, 'anteil')) : 0;
            if (abs($a1 - $a2) >= 0.2) $h[] = ['info', 'Handy und Computer unterscheiden sich stark: die meistgesehene Produktstelle sehen ' . round(100 * $a1) . ' % gegen ' . round(100 * $a2) . ' % auf dem anderen Gerät.'];
        }
        if (!$h) $h[] = ['ok', 'Keine Auffälligkeiten. Lesetiefe, Produktstellen und Klicks sehen unauffällig aus.'];
        return $h;
    }

    static function kurz($k) { $k = preg_replace('/^\d\d\|/', '', (string)$k); return mb_strlen($k) > 60 ? mb_substr($k, 0, 58) . '…' : $k; }

    /** Abschnitt für die Einzelansicht einer Seite. $url(params) baut Adressen, $f = aktuelle Filter (hdev, hq, hvgl). */
    static function detail($pfad, $url, array $f) {
        $tage = Mini_Statistik_Heatmap::TAGE;
        $bis = gmdate('Y-m-d'); $von = gmdate('Y-m-d', time() - ($tage - 1) * DAY_IN_SECONDS);
        $dev = in_array($f['hdev'] ?? '', ['d', 'm'], true) ? $f['hdev'] : '';
        $q = isset(self::QUELLEN[$f['hq'] ?? '']) ? $f['hq'] : '';
        $vgl = in_array($f['hvgl'] ?? '', ['geraet', 'zeit'], true) ? $f['hvgl'] : '';
        if ($vgl === 'zeit') { $von = gmdate('Y-m-d', time() - 29 * DAY_IN_SECONDS); }
        $d = self::auswerten(self::rohdaten($pfad, $von, $bis, $dev, $q));
        $o = '<div class="ms-card ms-hp-filter"><b>Herkunft:</b> ';
        foreach (['' => 'Alle'] + self::QUELLEN as $k => $n) $o .= $k === $q ? '<b class="ms-chip ms-on">' . esc_html($n) . '</b> ' : '<a class="ms-chip" href="' . esc_url($url(['hq' => $k === '' ? null : $k])) . '">' . esc_html($n) . '</a> ';
        $o .= '<br><b>Vergleich:</b> ';
        foreach (['' => 'kein', 'geraet' => 'Handy ↔ Computer', 'zeit' => 'letzte 30 Tage ↔ 30 Tage davor'] as $k => $n) $o .= $k === $vgl ? '<b class="ms-chip ms-on">' . esc_html($n) . '</b> ' : '<a class="ms-chip" href="' . esc_url($url(['hvgl' => $k === '' ? null : $k])) . '">' . esc_html($n) . '</a> ';
        $o .= '</div>';
        // Vergleichsdaten
        $d2 = null; $lab = ['', ''];
        if ($vgl === 'geraet') { $d = self::auswerten(self::rohdaten($pfad, $von, $bis, 'm', $q)); $d2 = self::auswerten(self::rohdaten($pfad, $von, $bis, 'd', $q)); $lab = ['Handy', 'Computer']; }
        elseif ($vgl === 'zeit') { $d2 = self::auswerten(self::rohdaten($pfad, gmdate('Y-m-d', time() - 59 * DAY_IN_SECONDS), gmdate('Y-m-d', time() - 30 * DAY_IN_SECONDS), $dev, $q)); $lab = ['letzte 30 Tage', '30 Tage davor']; }
        // Hinweise
        $hv = $vgl === 'geraet' ? $d2 : ($dev !== '' ? self::auswerten(self::rohdaten($pfad, $von, $bis, $dev === 'm' ? 'd' : 'm', $q)) : null);
        $o .= '<div class="ms-card"><h2>Hinweise <small>(aus den Zahlen dieser Seite)</small></h2><ul class="ms-hinweise">';
        foreach (self::hinweise($d, $hv) as [$typ, $txt]) $o .= '<li class="ms-hw-' . esc_attr($typ) . '">' . esc_html($txt) . '</li>';
        $o .= '</ul></div>';
        // 1. Überschriften
        $o .= '<div class="ms-card"><h2>Wie weit wird gelesen? <small>(je Überschrift' . ($d2 ? ': ' . esc_html($lab[0]) . ' gegen ' . esc_html($lab[1]) : '') . ')</small></h2>';
        if (!$d['h']) $o .= '<p class="ms-leer">Noch keine Daten zu Überschriften (gemessen werden h2 und h3 im Artikel, ab Version 0.64).</p>';
        else {
            $o .= '<table class="ms-tbl ms-fit ms-hp-h"><thead><tr><th>Überschrift</th><th class="num">erreichen</th>' . ($d2 ? '<th class="num">' . esc_html($lab[1]) . '</th>' : '') . '<th class="num">Ø Lesezeit darunter</th></tr></thead><tbody>';
            foreach ($d['h'] as $k => $x) {
                $a = $d['v'] ? min(1, $x['n'] / $d['v']) : 0; $a2 = ($d2 && $d2['v']) ? min(1, ($d2['h'][$k]['n'] ?? 0) / $d2['v']) : null;
                $o .= '<tr><td>' . esc_html(self::kurz($k)) . '</td><td class="num" data-sort="' . round(100 * $a) . '"><span class="ms-hp-bar"><i style="width:' . round(100 * $a) . '%"></i></span> ' . round(100 * $a) . ' %</td>'
                    . ($d2 ? '<td class="num">' . ($a2 === null ? '–' : round(100 * $a2) . ' %' . self::diff($a, $a2)) . '</td>' : '')
                    . '<td class="num">' . ($x['n'] ? esc_html(Mini_Statistik::fmt_time($x['s'] / max(1, $x['n']))) : '–') . '</td></tr>';
            }
            $o .= '</tbody></table><p class="ms-note">Erreicht = die Überschrift war auf dem Bildschirm. Lesezeit = sichtbare Zeit, während dieser Abschnitt gelesen wurde (Ø je Leser, der ihn erreicht).</p>';
        }
        $o .= '</div>';
        // 2. Produktstellen
        $p = self::produkte($d); $p2 = $d2 ? self::produkte($d2) : [];
        $o .= '<div class="ms-card"><h2>Produktstellen: gesehen und geklickt</h2>';
        if (!$p) $o .= '<p class="ms-leer">Keine Amazon- oder eBay-Stellen mit Messung auf dieser Seite.</p>';
        else {
            $o .= '<table class="ms-tbl ms-fit"><thead><tr><th>Produktstelle</th><th class="num">gesehen</th><th class="num">Anteil der Aufrufe</th><th class="num">Klicks</th><th class="num">Klickrate</th>' . ($d2 ? '<th class="num">Klickrate ' . esc_html($lab[1]) . '</th>' : '') . '</tr></thead><tbody>';
            foreach ($p as $k => $x) {
                $ap = preg_match('/^([A-Z0-9]{10})\b/', $k, $m) && class_exists('Mini_Statistik_Drilldown') ? $m[1] : '';
                $nm = esc_html(self::kurz($k));
                $o .= '<tr><td>' . $nm . '</td><td class="num">' . (int)$x['gesehen'] . '</td><td class="num">' . round(100 * $x['anteil']) . ' %</td><td class="num"><b>' . (int)$x['klicks'] . '</b></td><td class="num">' . number_format_i18n(100 * $x['rate'], 1) . ' %</td>'
                    . ($d2 ? '<td class="num">' . (isset($p2[$k]) ? number_format_i18n(100 * $p2[$k]['rate'], 1) . ' %' : '–') . '</td>' : '') . '</tr>';
            }
            $o .= '</tbody></table><p class="ms-note">Gesehen = mindestens zur Hälfte und mindestens 1 Sekunde auf dem Bildschirm. Klickrate = Klicks je Sichtkontakt: so sieht man, ob eine Stelle schwach ist oder nur zu weit unten steht. „#2“ = dasselbe Produkt an zweiter Stelle.</p>';
        }
        $o .= '</div>';
        // 3.–5. Elemente, Frust, tot
        $o .= '<div class="ms-grid2">' . self::liste_karte('Meistgeklickte Elemente', $d['e'], 'Noch keine Klicks auf Links, Knöpfe oder Bilder.')
            . self::liste_karte('Frust-Klicks', $d['r'], 'Keine Frust-Klicks. Gut so.', 'Mindestens 3 Klicks in 1 Sekunde auf dieselbe Stelle.')
            . self::liste_karte('Tote Klicks', $d['t'], 'Keine toten Klicks.', 'Klick auf ein Bild ohne Link oder auf etwas, das klickbar aussieht, aber nichts tut.') . '</div>';
        return $o;
    }

    static function diff($a, $b) {
        $p = (int)round(100 * ($a - $b));
        return $p === 0 ? '' : ' <i class="ms-d" style="display:inline;color:' . ($p > 0 ? '#1a7f37' : '#b32d2e') . '">(' . ($p > 0 ? '+' : '') . $p . ')</i>';
    }

    static function liste_karte($titel, array $z, $leer, $note = '') {
        $o = '<div class="ms-card ms-wide"><h2>' . esc_html($titel) . '</h2>';
        if (!$z) return $o . '<p class="ms-leer">' . esc_html($leer) . '</p></div>';
        $mx = max(1, max($z));
        foreach (array_slice($z, 0, 12, true) as $k => $n) $o .= '<div class="ms-row"><span class="n" title="' . esc_attr($k) . '">' . esc_html(self::kurz($k)) . '</span><div class="ms-bar"><i style="width:' . round(100 * $n / $mx) . '%"></i></div><span class="v">' . (int)$n . '</span></div>';
        return $o . ($note !== '' ? '<p class="ms-note">' . esc_html($note) . '</p>' : '') . '</div>';
    }

    static function css() {
        return '<style id="ms-hp-064">.ms-chip{display:inline-block;margin:2px 4px 2px 0;padding:3px 11px;border-radius:999px;border:1px solid #c3c8cf;background:#fff;text-decoration:none;font-size:13px;color:#135e96}.ms-chip.ms-on{background:#2271b1;border-color:#2271b1;color:#fff;font-weight:600}
.ms-hp-filter{line-height:2.1}.ms-hinweise{margin:0;padding:0;list-style:none}.ms-hinweise li{padding:8px 12px;border-radius:8px;margin:6px 0;background:#f6f7f9;border-left:4px solid #8c8f94}
.ms-hinweise .ms-hw-warn{border-left-color:#d98200;background:#fdf6ea}.ms-hinweise .ms-hw-tipp{border-left-color:#2271b1;background:#eef5fb}.ms-hinweise .ms-hw-ok{border-left-color:#1a7f37;background:#edf7ef}
.ms-art{margin:0 6px 0 0;padding:1px 9px;font-size:12px;color:#50575e;background:#f0f2f4;border-color:#dcdcde}.ms-klickliste td{vertical-align:middle}.ms-hp-bar{display:inline-block;width:70px;height:8px;border-radius:4px;background:#eef0f2;vertical-align:middle;overflow:hidden}.ms-hp-bar i{display:block;height:100%;background:#2271b1}
@media(max-width:782px){.ms-chip{padding:7px 13px;font-size:15px}.ms-hp-bar{width:44px}}</style>';
    }
}
