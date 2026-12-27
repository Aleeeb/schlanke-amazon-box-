<?php
// php teilen.php quelle.php ausgabe_haupt.php ausgabe_admin.php : verschiebt reine Admin-Methoden der Klasse SAB in SAB_Admin
[$_, $in, $outMain, $outAdm] = $argv;
$src = file_get_contents($in); $t = token_get_all($src); $n = count($t);
$str = fn($q) => is_array($t[$q]) ? $t[$q][1] : $t[$q];
// --- Methoden finden (wie analyse.php)
$depth = 0; $inClass = false; $classDepth = -1; $methods = [];
for ($i = 0; $i < $n; $i++) {
    $x = $t[$i];
    if (is_array($x) && $x[0] === T_CLASS && !$inClass) { $inClass = true; }
    if ($x === '{' || (is_array($x) && in_array($x[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]))) { $depth++; if ($inClass && $classDepth < 0) { $classDepth = $depth; } }
    if ($x === '}') { $depth--; }
    if ($inClass && is_array($x) && $x[0] === T_FUNCTION && $depth === $classDepth) {
        $j = $i + 1; while (is_array($t[$j]) && $t[$j][0] === T_WHITESPACE) $j++; if ($t[$j] === '&') $j++;
        $name = $t[$j][1];
        $s = $i; while ($s > 0 && is_array($t[$s-1]) && in_array($t[$s-1][0], [T_PUBLIC, T_PRIVATE, T_PROTECTED, T_STATIC, T_WHITESPACE, T_FINAL])) $s--; while ($t[$s][0] === T_WHITESPACE) $s++;
        $d = $s; $k = $s - 1; while ($k > 0 && is_array($t[$k]) && $t[$k][0] === T_WHITESPACE) $k--; if (is_array($t[$k]) && $t[$k][0] === T_DOC_COMMENT) { $d = $k; }
        // einzeiliger Kommentar „/** ... */“ direkt davor ist ein Doc-Comment; „//“-Kommentare bleiben bei der Methode vor ihr (harmlos)
        $k = $j; while ($t[$k] !== '{') $k++; $bd = 0; $e = $k;
        for (; $e < $n; $e++) { $y = $t[$e]; if ($y === '{' || (is_array($y) && in_array($y[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]))) $bd++; elseif ($y === '}') { $bd--; if ($bd === 0) break; } }
        $sig = ''; for ($q = $i; $q < $k; $q++) $sig .= $str($q);
        $methods[$name] = ['s' => $d, 'e' => $e, 'sigstart' => $s, 'ref' => (bool) preg_match('/&\s*\$/', $sig) || strpos($sig, '&$') !== false];
        $i = $e; $depth = $classDepth; continue;
    }
}
$range = function ($a, $b) use ($str) { $o = ''; for ($q = $a; $q <= $b; $q++) $o .= $str($q); return $o; };
$body = []; foreach ($methods as $m => $r) $body[$m] = $range($r['s'], $r['e']);
// --- Aufrufgraph
$calls = [];
foreach ($body as $m => $b) { $b2 = preg_replace('/add_(?:action|filter|shortcode)\(\s*\'[^\']+\'\s*,\s*\[\s*(?:__CLASS__|\'SAB\')\s*,\s*\'\w+\'\s*\]/', 'REG', $b); preg_match_all('/(?:self|SAB|__CLASS__|static)::\s*(\w+)\s*\(/', $b2, $mm); preg_match_all('/\[\s*(?:__CLASS__|self::class|\'SAB\')\s*,\s*\'(\w+)\'/', $b2, $m2); $calls[$m] = array_unique(array_merge($mm[1], $m2[1])); }
preg_match_all('/add_(action|filter)\(\s*\'([^\']+)\'\s*,\s*\[\s*(?:__CLASS__|\'SAB\'|SAB::class)\s*,\s*\'(\w+)\'/', $src, $h, PREG_SET_ORDER);
$adminRe = '/^(admin_|wp_ajax_|load-|add_meta_boxes|plugin_action_links|plugin_row_meta|manage_|edit_form|in_admin|wp_dashboard_setup|network_admin|post_row_actions|bulk_actions|handle_bulk|save_post)/';
$root = ['init' => 1];
foreach ($h as $x) { if (!(preg_match($adminRe, $x[2]) && $x[2] !== 'admin_bar_menu')) $root[$x[3]] = 1; }
preg_match_all('/add_shortcode\(\s*\'[^\']+\'\s*,\s*\[\s*(?:__CLASS__|\'SAB\')\s*,\s*\'(\w+)\'/', $src, $sc); foreach ($sc[1] as $m) $root[$m] = 1;
if (preg_match_all('/register_rest_route\([^;]*?\[\s*(?:__CLASS__|\'SAB\')\s*,\s*\'(\w+)\'/s', $src, $rr)) foreach ($rr[1] as $m) $root[$m] = 1;
// von außen (andere Plugin-Dateien, Moduldateien) benutzte Methoden und feste Ausnahmen
$keep = ['karten_css_an', 'ebay_laden', 'sc_ebay_karte', 'ebay_cron', '__callStatic', 'init'];
foreach (glob(dirname($in) . '/{ebay,statistik,speed,seo,anbindung}/*.php', GLOB_BRACE) as $f) { if (preg_match_all('/SAB::(\w+)\s*\(/', file_get_contents($f), $mm)) $keep = array_merge($keep, $mm[1]); }
foreach ($methods as $m => $r) { if ($r['ref']) $keep[] = $m; }
$reach = []; $stack = array_merge(array_keys($root), $keep); while ($stack) { $m = array_pop($stack); if (isset($reach[$m]) || !isset($body[$m])) continue; $reach[$m] = 1; foreach ($calls[$m] as $c) $stack[] = $c; }
$move = []; foreach ($methods as $m => $r) { if (!isset($reach[$m])) $move[$m] = 1; }
fwrite(STDERR, count($move) . " Methoden werden verschoben\n");
// --- Verschobenen Text umschreiben (Token-Ebene)
$rewrite = function (int $a, int $b) use ($t, $str, $move) {
    $o = '';
    for ($q = $a; $q <= $b; $q++) {
        $x = $t[$q];
        if (is_array($x)) {
            if ($x[0] === T_STRING && $x[1] === 'self' && $t[$q + 1] === [T_DOUBLE_COLON, '::'] ?? false) {}
            if ($x[0] === T_STRING && $x[1] === 'self') {
                $nx = $q + 1; while (is_array($t[$nx]) && $t[$nx][0] === T_WHITESPACE) $nx++;
                if (is_array($t[$nx]) && $t[$nx][0] === T_DOUBLE_COLON) {
                    $nn = $nx + 1; while (is_array($t[$nn]) && $t[$nn][0] === T_WHITESPACE) $nn++;
                    $after = $nn + 1; while (isset($t[$after]) && is_array($t[$after]) && $t[$after][0] === T_WHITESPACE) $after++;
                    $isCall = is_array($t[$nn]) && $t[$nn][0] === T_STRING && ($t[$after] ?? '') === '(';
                    $o .= ($isCall && isset($move[$t[$nn][1]])) ? 'self' : 'SAB'; continue;
                }
            }
            if ($x[0] === T_FILE) { $o .= 'SAB_PLUGIN_DATEI'; continue; }
            if ($x[0] === T_DIR) { $o .= 'dirname(SAB_PLUGIN_DATEI)'; continue; }
            if (in_array($x[0], [T_PRIVATE, T_PROTECTED])) { $o .= 'public'; continue; }
            $o .= $x[1];
        } else { $o .= $x; }
    }
    return $o;
};
$adm = ''; $cut = [];
foreach ($move as $m => $_) { $r = $methods[$m]; $adm .= '    ' . ltrim($rewrite($r['s'], $r['e'])) . "\n\n"; $cut[] = [$r['s'], $r['e']]; }
// --- Hauptdatei ohne die verschobenen Methoden
usort($cut, fn($a, $b) => $a[0] <=> $b[0]); $main = ''; $pos = 0;
foreach ($cut as [$a, $b]) { $main .= $range($pos, $a - 1); $pos = $b + 1; }
$main .= $range($pos, $n - 1);
$main = preg_replace('/\bprivate (static|const)\b/', 'public $1', $main);
$main = preg_replace('/\n{4,}/', "\n\n", $main);
file_put_contents($outMain, $main);
$hdr = "<?php\n/**\n * 1AB Affiliate Help: Backend-Teil (ab 0.99.32).\n * Alle Methoden, die nur im Backend gebraucht werden (Reiter, Umbau, Scan, Austausch-Karten, Admin-Ajax), liegen hier und werden erst geladen, wenn eine davon aufgerufen wird.\n * Besucher laden diese Datei nie. Aufruf wie bisher über SAB::name(); die Klasse SAB leitet per __callStatic hierher weiter.\n */\nif (!defined('ABSPATH')) { exit; }\n\nclass SAB_Admin {\n    /** Weiterleitung zurück in die Hauptklasse (für Methoden, die dort geblieben sind). */\n    public static function __callStatic(\$n, \$a) {\n        if (!method_exists('SAB', \$n)) { throw new \\BadMethodCallException('SAB_Admin::' . \$n . ' gibt es nicht'); }\n        return SAB::\$n(...\$a);\n    }\n\n";
file_put_contents($outAdm, $hdr . $adm . "}\n");
file_put_contents('/tmp/verschoben.json', json_encode(array_keys($move)));
