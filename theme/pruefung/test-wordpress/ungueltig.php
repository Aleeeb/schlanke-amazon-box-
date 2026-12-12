<?php
$_SERVER['HTTP_HOST'] = 'localhost:8099';
require '/root/wp/wp-load.php';
$boese = array( 'th_farbe_leit' => 'red;}</style><script>alert(1)</script>', 'th_radius' => 'abc', 'th_lesebreite' => '9999', 'th_sl_beitrag' => 'xyz', 'th_fuss_spalten' => 99, 'th_kopf_knopf_url' => 'javascript:alert(1)', 'th_kopf_knopf_text' => '<script>x</script>Spenden', 'th_hero_titel' => '<img src=x onerror=alert(1)>Titel', 'th_schrift_text' => '"><script>', 'th_fuss_copyright' => '© {jahr} <b>{name}</b>', 'th_farbpaket' => 'gibtsnicht', 'th_hero_bild' => 'abc', 'th_schrift_eigen' => '../../wp-config.php', 'th_schrift_titel' => 'lokal', 'th_hero_video_webm' => 'x', 'th_hero_bild_handy' => -5, 'th_hero_ausrichtung' => '"><script>alert(2)</script>', 'th_bausteine_immer' => 'vielleicht', 'th_hero_video_handy' => array( 1 ) );
foreach ( $boese as $k => $v ) { set_theme_mod( $k, $v ); }
echo "gesetzt\n";
