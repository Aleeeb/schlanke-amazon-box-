<?php
// Installiert eine lokale Test-WordPress-Seite (SQLite) für die 1AB-Speed-Tests.
define( 'WP_INSTALLING', true );
$_SERVER['HTTP_HOST']   = '127.0.0.1:8899';
$_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
$r = wp_install( '1AB Test', 'admin', 'admin@example.test', true, '', 'testpass-local' );
echo 'installiert, Benutzer ' . $r['user_id'] . "\n";
