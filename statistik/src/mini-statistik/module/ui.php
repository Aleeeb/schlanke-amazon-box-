<?php
/**
 * 1AB-Test-Statistik – Bausteine für die Oberfläche im Backend (ab 0.63).
 * Nur Ausgabe im Backend, kein externes CSS/JS, nichts im Frontend.
 * Eigenes Modul, damit die spätere Fassung „Pure“ es unverändert übernehmen kann.
 */
if (!defined('ABSPATH')) exit;

class Mini_Statistik_UI {

    /** Zusätzliche, ruhigere Gestaltung (ergänzt Mini_Statistik::styles, ersetzt nichts). */
    static function css() {
        return '<style id="ms-ui-063">
/* 0.63 Ruhige Oberfläche und Drill-down */
.ms{--ms-soft:#f6f7f9;--ms-acc-soft:#eaf2fa;--ms-amz:#c77700;--ms-ok:#1a7f37;--ms-bad:#b32d2e}
.ms{background:transparent}.ms-card{box-shadow:none;border-color:#e6e8eb}
.ms-kpi{border-top-width:1px;border-top-color:#e6e8eb;background:var(--ms-soft)}
.ms a.ms-dd{color:inherit;text-decoration:none;border-bottom:1px dotted #9aa3ad}.ms a.ms-dd:hover,.ms a.ms-dd:focus{color:var(--ms-acc2,#135e96);border-bottom-color:currentColor}
.ms a.ms-dd-mehr{display:inline-block;margin-top:4px;font-size:12.5px;font-weight:600;text-decoration:none;color:var(--ms-acc2,#135e96)}
.ms-row .n a.ms-dd{border-bottom:0}.ms-row .n a.ms-dd:hover{text-decoration:underline}
.ms-kopf{display:flex;flex-wrap:wrap;align-items:center;gap:8px 14px}.ms-kopf h2{margin:0;flex:1 1 auto;min-width:12em}
.ms-krumen{font-size:13px;color:var(--ms-mut,#646970);margin:0 0 6px}.ms-krumen a{text-decoration:none}
.ms-typ{display:inline-block;font-size:11.5px;font-weight:600;letter-spacing:.03em;text-transform:uppercase;color:#50575e;background:var(--ms-acc-soft);border-radius:999px;padding:2px 10px;margin-bottom:4px}
.ms-zr a{display:inline-block;margin:2px 10px 2px 0;text-decoration:none}.ms-zr b{display:inline-block;margin:2px 10px 2px 0}
.ms-verlauf rect.v{fill:#7aa7d6}.ms-verlauf rect.c{fill:var(--ms-amz)}.ms-verlauf text{fill:#646970}
.ms-leg{display:inline-flex;align-items:center;gap:4px;margin-right:12px;font-size:12.5px;color:#50575e}.ms-leg i{display:inline-block;width:10px;height:10px;border-radius:2px}
.ms-hm{display:grid;grid-template-columns:minmax(0,260px) minmax(0,1fr);gap:18px;align-items:start}
.ms-hm svg{width:100%;height:auto;border:1px solid #e6e8eb;border-radius:8px;background:#fff}
.ms-hm-tab td,.ms-hm-tab th{padding:4px 8px!important}
.ms-leer{color:var(--ms-mut,#646970);background:var(--ms-soft);border-radius:10px;padding:14px 16px}
@media(max-width:782px){.ms-hm{grid-template-columns:1fr}.ms-hm svg{max-width:320px;margin:0 auto;display:block}.ms-kopf .button{flex:1 1 auto;text-align:center}}
/* 0.65 Diagramme: Infokarte, Spalten-Hervorhebung, Klicks pro Tag */
.ms-ftw{position:relative}
.ms-ftip{position:absolute;z-index:20;pointer-events:none;background:#1d2327;color:#fff;border-radius:10px;padding:9px 12px;font-size:12.5px;line-height:1.5;min-width:150px;max-width:280px;box-shadow:0 8px 24px rgba(16,24,40,.28)}
.ms-ftip[hidden]{display:none}.ms-ftip b{font-weight:650}.ms-ftip>b{display:block;margin-bottom:2px;font-size:13px}.ms-ftip .ms-tt{color:#c3c8cf;margin-bottom:3px}
.ms-td{display:inline-block;width:9px;height:9px;border-radius:50%;margin-right:7px;vertical-align:0}.ms-td.a{background:#d98200}.ms-td.e{background:#c0392b}.ms-td.s{background:#9a9ea4}.ms-tp,.ms-tp2{color:#b4bac2;font-size:12px}.ms-tp{margin:0 0 3px 16px;white-space:normal}
.ms-dc .ms-band,.ms-lc .ms-band{fill:#2271b1;opacity:0;transition:opacity .12s;cursor:pointer}.ms-dc .ms-band.we{opacity:.035}
.ms-dc .ms-col:hover .ms-band,.ms-dc .ms-col.on .ms-band,.ms-lc .ms-col:hover .ms-band,.ms-lc .ms-col.on .ms-band{opacity:.09}
</style>';
    }

    static function kpis(array $items) {
        $h = '<div class="ms-kpis">';
        foreach ($items as $k) $h .= '<div class="ms-kpi"><b>' . (!empty($k[2]) ? $k[0] : esc_html((string)$k[0])) . '</b><span>' . esc_html((string)$k[1]) . '</span></div>';
        return $h . '</div>';
    }

    /** Balkenliste wie Mini_Statistik::bars, aber als Rückgabe und mit Link je Zeile: [Beschriftung (HTML erlaubt, wenn $html), Zahl, Link oder ''] */
    static function balken($titel, array $rows, $html = false, $leer = 'Keine Daten in diesem Zeitraum.') {
        $max = 1; foreach ($rows as $r) $max = max($max, (int)$r[1]);
        $o = '<div class="ms-card"><h2>' . esc_html($titel) . '</h2>';
        if (!$rows) $o .= '<p class="ms-note">' . esc_html($leer) . '</p>';
        foreach ($rows as $r) {
            $lab = $html ? (string)$r[0] : esc_html((string)$r[0]);
            if (!empty($r[2])) $lab = '<a class="ms-dd" href="' . esc_url($r[2]) . '">' . $lab . '</a>';
            $o .= '<div class="ms-row"><span class="n" title="' . esc_attr(wp_strip_all_tags((string)$r[0])) . '">' . $lab . '</span><div class="ms-bar"><i style="width:' . round(100 * (int)$r[1] / $max) . '%"></i></div><span class="v">' . number_format_i18n((int)$r[1]) . '</span></div>';
        }
        return $o . '</div>';
    }

    /**
     * Tagesreihe auffüllen: [Tag => [a, b]] für jeden Tag von $from bis $to (bei mehr als 120 Tagen je Monat).
     * Reine Funktion (getestet).
     */
    static function reihe(array $werte, $from, $to) {
        $tage = (int)round((strtotime($to . ' UTC') - strtotime($from . ' UTC')) / 86400) + 1;
        $out = [];
        if ($tage <= 120) {
            for ($i = 0; $i < $tage; $i++) { $d = gmdate('Y-m-d', strtotime($from . ' UTC') + $i * 86400); $out[$d] = [0, 0]; }
            foreach ($werte as $d => $ab) if (isset($out[$d])) $out[$d] = [(int)($ab[0] ?? 0), (int)($ab[1] ?? 0)];
        } else {
            foreach ($werte as $d => $ab) { $m = substr((string)$d, 0, 7); $out[$m] = [($out[$m][0] ?? 0) + (int)($ab[0] ?? 0), ($out[$m][1] ?? 0) + (int)($ab[1] ?? 0)]; }
            ksort($out);
        }
        return $out;
    }

    /** Zeitverlauf als schlankes SVG: Balken a (z. B. Aufrufe), schmale Balken b (z. B. Klicks) davor. */
    static function verlauf($titel, array $reihe, $name_a = 'Aufrufe', $name_b = 'Klicks') {
        if (!$reihe) $reihe = [gmdate('Y-m-d') => [0, 0]];
        $n = count($reihe); $mx = 1;
        foreach ($reihe as $ab) $mx = max($mx, $ab[0], $ab[1]);
        $bw = 1000 / $n; $i = 0; $sa = 0; $sb = 0;
        $o = '<div class="ms-card"><h2>' . esc_html($titel) . '</h2><svg class="ms-verlauf" viewBox="0 0 1000 170" width="100%" role="img" aria-label="' . esc_attr($titel) . '"><line x1="0" y1="140" x2="1000" y2="140" stroke="#dcdcde"/>';
        foreach ($reihe as $d => $ab) {
            $x = $i * $bw; $sa += $ab[0]; $sb += $ab[1];
            $tip = $d . ': ' . $ab[0] . ' ' . $name_a . ($name_b !== '' ? ', ' . $ab[1] . ' ' . $name_b : '');
            $ha = 120 * $ab[0] / $mx; $hb = 120 * $ab[1] / $mx;
            if ($ab[0] > 0) $o .= '<rect class="v" x="' . round($x + $bw * .1, 1) . '" y="' . round(140 - $ha, 1) . '" width="' . round($bw * .8, 1) . '" height="' . round(max($ha, 1), 1) . '" rx="1.5"><title>' . esc_html($tip) . '</title></rect>';
            if ($ab[1] > 0) $o .= '<rect class="c" x="' . round($x + $bw * .35, 1) . '" y="' . round(140 - $hb, 1) . '" width="' . round($bw * .3, 1) . '" height="' . round(max($hb, 1), 1) . '" rx="1"><title>' . esc_html($tip) . '</title></rect>';
            if ($n <= 31) $o .= '<text x="' . round($x + $bw / 2, 1) . '" y="156" font-size="10" text-anchor="middle">' . esc_html(strlen($d) === 10 ? substr($d, 8) . '.' . substr($d, 5, 2) : substr($d, 2)) . '</text>';
            $i++;
        }
        $o .= '<text x="0" y="168" font-size="11">' . esc_html((string)array_key_first($reihe)) . '</text><text x="1000" y="168" font-size="11" text-anchor="end">' . esc_html((string)array_key_last($reihe)) . ' (Spitze: ' . (int)$mx . ')</text></svg>';
        $o .= '<p class="ms-note"><span class="ms-leg"><i style="background:#7aa7d6"></i>' . esc_html($name_a) . ': ' . number_format_i18n($sa) . '</span>';
        if ($name_b !== '') $o .= '<span class="ms-leg"><i style="background:#c77700"></i>' . esc_html($name_b) . ': ' . number_format_i18n($sb) . '</span>';
        return $o . '</p></div>';
    }
    /** 0.65: Schwebende Infokarte für Diagramme (Maus: Darüberfahren, Handy: Antippen). Ein Skript, einmal je Seite. */
    static function tip_js() {
        return <<<'JS'
<script>(function(){if(window.msFtip)return;
window.msFtip=function(wrap,svg,html){
if(!wrap||!svg||svg.dataset.tp)return;svg.dataset.tp="1";
var tip=document.createElement("div");tip.className="ms-ftip";tip.hidden=true;tip.setAttribute("role","status");wrap.appendChild(tip);var cur=null;
function hide(){if(cur)cur.classList.remove("on");cur=null;tip.hidden=true;}
function show(c){if(!c){hide();return;}if(cur&&cur!==c)cur.classList.remove("on");cur=c;c.classList.add("on");tip.innerHTML=html(c);tip.hidden=false;
var wr=wrap.getBoundingClientRect(),sr=svg.getBoundingClientRect(),b=c.querySelector(".ms-band")||c,cr=b.getBoundingClientRect(),right=(cr.left+cr.width/2-wr.left)<wr.width/2;
tip.style.top=Math.max(0,sr.top-wr.top+6)+"px";
if(right){tip.style.left=(cr.right-wr.left+8)+"px";tip.style.transform="none";}else{tip.style.left=(cr.left-wr.left-8)+"px";tip.style.transform="translateX(-100%)";}}
function col(e){return e.target.closest?e.target.closest(".ms-col"):null;}
svg.addEventListener("pointermove",function(e){if(e.pointerType==="mouse")show(col(e));});
svg.addEventListener("pointerleave",function(e){if(e.pointerType==="mouse")hide();});
svg.addEventListener("click",function(e){var c=col(e);if(e.pointerType==="mouse"&&c===cur)return;show(c===cur?null:c);e.stopPropagation();});
document.addEventListener("click",function(e){if(cur&&!wrap.contains(e.target))hide();});
};})();</script>
JS;
    }

    /** 0.65: Klicks pro Tag (bei mehr als 120 Tagen je Monat), gestapelt nach Amazon, eBay und Sonstige.
     *  $reihe: [Tag => ['Amazon' => n, 'eBay' => n, 'Sonstige' => n, 'dom' => [Domain => n]]]. Gibt HTML zurück. */
    static function tagesklicks(array $reihe, $from, $to, $titel = 'Klicks pro Tag') {
        $tage = (int)round((strtotime($to . ' UTC') - strtotime($from . ' UTC')) / 86400) + 1;
        $mon = $tage > 120;
        $leer = ['Amazon' => 0, 'eBay' => 0, 'Sonstige' => 0, 'dom' => []];
        $ser = [];
        if (!$mon) for ($i = 0; $i < $tage; $i++) $ser[gmdate('Y-m-d', strtotime($from . ' UTC') + $i * 86400)] = $leer;
        else for ($m = strtotime(substr($from, 0, 7) . '-01 UTC'); $m <= strtotime($to . ' UTC'); $m = strtotime('+1 month', $m)) $ser[gmdate('Y-m', $m)] = $leer;
        foreach ($reihe as $d => $x) {
            $k = $mon ? substr((string)$d, 0, 7) : (string)$d;
            if (!$mon && !isset($ser[$k])) continue;
            if (!isset($ser[$k])) $ser[$k] = $leer;
            foreach (['Amazon', 'eBay', 'Sonstige'] as $p) $ser[$k][$p] += (int)($x[$p] ?? 0);
            foreach ((array)($x['dom'] ?? []) as $dm => $n) $ser[$k]['dom'][$dm] = ($ser[$k]['dom'][$dm] ?? 0) + (int)$n;
        }
        ksort($ser);
        if (!$ser) $ser = [gmdate('Y-m-d') => $leer];
        $farbe = ['Amazon' => '#d98200', 'eBay' => '#c0392b', 'Sonstige' => '#787c82'];
        $n = count($ser); $mx = 1; $sum = array_fill_keys(array_keys($farbe), 0); $best = ['', 0]; $gesamt = 0;
        foreach ($ser as $k => $x) { $t = $x['Amazon'] + $x['eBay'] + $x['Sonstige']; $mx = max($mx, $t); $gesamt += $t; foreach ($farbe as $p => $c_) $sum[$p] += $x[$p]; if ($t > $best[1]) $best = [$k, $t]; }
        $wt = ['', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
        $B = 190; $M = 158; $bw = 1000 / $n;
        $fmt = function ($k) use ($mon) { return $mon ? substr($k, 5, 2) . '/' . substr($k, 0, 4) : substr($k, 8, 2) . '.' . substr($k, 5, 2) . '.' . substr($k, 0, 4); };
        $o = '<div class="ms-card"><h2>' . esc_html($titel) . ' <small>(Amazon, eBay und andere externe Seiten)</small></h2><div class="ms-ftw" id="ms-dc-k"><svg class="ms-dc" viewBox="0 0 1000 224" width="100%" role="img" aria-label="' . esc_attr($titel) . ', nach Ziel gestapelt">';
        $o .= '<defs><linearGradient id="msg-a" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#eba02a"/><stop offset="1" stop-color="#d98200"/></linearGradient><linearGradient id="msg-e" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#d9574a"/><stop offset="1" stop-color="#c0392b"/></linearGradient><linearGradient id="msg-s" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#9a9ea4"/><stop offset="1" stop-color="#787c82"/></linearGradient></defs>';
        $kl = ['Amazon' => 'a', 'eBay' => 'e', 'Sonstige' => 's'];
        $grad = ['Amazon' => 'url(#msg-a)', 'eBay' => 'url(#msg-e)', 'Sonstige' => 'url(#msg-s)'];
        foreach ([.5, 1] as $f) { $y = $B - $M * $f; $v = $mx * $f; if ($v != floor($v)) continue; $o .= '<line x1="0" x2="1000" y1="' . round($y, 1) . '" y2="' . round($y, 1) . '" stroke="#e6e8eb" stroke-dasharray="3 5"/><text x="0" y="' . round($y - 4, 1) . '" font-size="11" fill="#a0a5ab">' . (int)$v . '</text>'; }
        $o .= '<line x1="0" y1="' . $B . '" x2="1000" y2="' . $B . '" stroke="#c3c4c7"/>';
        $i = 0; $stepl = $n <= 31 ? 1 : (int)ceil($n / 12);
        foreach ($ser as $k => $x) {
            $x0 = $i * $bw; $t = $x['Amazon'] + $x['eBay'] + $x['Sonstige'];
            $we = !$mon && (int)gmdate('N', strtotime($k . ' UTC')) >= 6;
            $kopf = (!$mon ? $wt[(int)gmdate('N', strtotime($k . ' UTC'))] . ' ' : '') . $fmt($k);
            $tip = '<b>' . esc_html($kopf) . '</b>';
            if ($t === 0) $tip .= '<div>keine Klicks</div>';
            else {
                $tip .= '<div class="ms-tt">' . number_format_i18n($t) . ($t === 1 ? ' Klick' : ' Klicks') . '</div>';
                foreach ($farbe as $p => $c_) if ($x[$p] > 0) {
                    $tip .= '<div><span class="ms-td ' . $kl[$p] . '"></span>' . esc_html($p) . ' <b>' . (int)$x[$p] . '</b> <span class="ms-tp2">(' . round(100 * $x[$p] / $t) . ' %)</span></div>';
                    if ($p === 'Sonstige' && $x['dom']) { arsort($x['dom']); $dl = []; foreach (array_slice($x['dom'], 0, 3, true) as $dm => $dn) $dl[] = esc_html($dm) . ' ' . (int)$dn; $tip .= '<div class="ms-tp">' . implode(' · ', $dl) . (count($x['dom']) > 3 ? ' · …' : '') . '</div>'; }
                }
            }
            $o .= '<g class="ms-col" data-t="' . esc_attr($tip) . '">';
            $o .= '<rect class="ms-band' . ($we ? ' we' : '') . '" x="' . round($x0, 1) . '" y="4" width="' . round($bw, 1) . '" height="' . ($B - 4) . '"/>';
            $y = $B;
            if ($t === 0) $o .= '<rect x="' . round($x0 + $bw * .14, 1) . '" y="' . ($B - 2) . '" width="' . round($bw * .72, 1) . '" height="2" rx="1" fill="#e3e5e8"/>';
            foreach ($farbe as $p => $c_) {
                if ($x[$p] <= 0) continue;
                $h = max(2, $M * $x[$p] / $mx); $y -= $h;
                $o .= '<rect x="' . round($x0 + $bw * .14, 1) . '" y="' . round($y, 1) . '" width="' . round($bw * .72, 1) . '" height="' . round($h - 1, 1) . '" rx="' . ($n > 60 ? 1 : 3) . '" fill="' . $grad[$p] . '"/>';
            }
            if ($n <= 31 && $t > 0) $o .= '<text x="' . round($x0 + $bw / 2, 1) . '" y="' . round($y - 5, 1) . '" font-size="' . ($n > 20 ? 11 : 12.5) . '" font-weight="600" text-anchor="middle" fill="#1d2327" pointer-events="none">' . $t . '</text>';
            if ($i % $stepl === 0) $o .= '<text x="' . round($x0 + $bw / 2, 1) . '" y="' . ($B + 17) . '" font-size="' . ($n > 20 ? 10.5 : 11.5) . '" text-anchor="middle" fill="#646970" pointer-events="none">' . esc_html($mon ? substr($k, 5, 2) . '/' . substr($k, 2, 2) : substr($k, 8, 2) . '.' . substr($k, 5, 2) . '.') . '</text>';
            $o .= '</g>'; $i++;
        }
        if ($n > 31)         $o .= '<text x="0" y="221" font-size="12" fill="#8c8f94">' . esc_html($fmt((string)array_key_first($ser))) . '</text><text x="1000" y="221" font-size="12" text-anchor="end" fill="#8c8f94">' . esc_html($fmt((string)array_key_last($ser))) . '  (Spitze: ' . (int)$mx . ')</text>';
        $o .= '</svg></div>';
        $o .= '<p class="ms-note">';
        foreach ($farbe as $p => $c_) $o .= '<span class="ms-leg"><i style="background:' . $c_ . '"></i>' . esc_html($p) . ' (' . number_format_i18n($sum[$p]) . ')</span>';
        $o .= ' &nbsp; ' . number_format_i18n($gesamt) . ' Klicks' . ($gesamt && !$mon ? ', Ø ' . number_format_i18n($gesamt / $n, 1) . ' pro Tag' : '') . ($best[1] ? ', stärkster ' . ($mon ? 'Monat ' : 'Tag ') . esc_html($fmt($best[0])) . ' (' . (int)$best[1] . ')' : '') . '. Mit der Maus über einen ' . ($mon ? 'Monat' : 'Tag') . ' fahren (am Handy antippen): Dann steht dort, wie viele Klicks wohin gegangen sind. Klicks zwischen den eigenen Seiten zählen hier nicht mit.</p></div>';
        $o .= self::tip_js() . '<script>(function(){var w=document.getElementById("ms-dc-k");if(w&&window.msFtip)msFtip(w,w.querySelector("svg"),function(c){return c.getAttribute("data-t")||"";});})();</script>';
        return $o;
    }
}
