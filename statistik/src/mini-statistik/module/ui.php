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
}
