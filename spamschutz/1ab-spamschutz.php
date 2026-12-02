<?php
/**
 * Plugin Name: 1AB Spamschutz
 * Description: Eigener Spamschutz für Kommentare als Ersatz für Akismet: lernender Filter (lernt aus deinen Klicks und von Akismet), Honeypot, Verhaltens- und Inhaltsprüfung. Alles bleibt auf dem eigenen Server. Beobachtungsmodus mit Vergleich zu Akismet.
 * Version: 0.1.2
 * Requires at least: 5.5
 * Requires PHP: 7.4
 * Author: 1AB
 * License: GPL-2.0-or-later
 * Text Domain: 1ab-spamschutz
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'ABSPAM_VER', '0.1.2' );
define( 'ABSPAM_FILE', __FILE__ );
define( 'ABSPAM_REPO', 'https://github.com/Aleeeb/schlanke-amazon-box-/' );
define( 'ABSPAM_JSON', 'https://raw.githubusercontent.com/Aleeeb/schlanke-amazon-box-/main/update-1ab-spamschutz.json' );

/* Notaus: in wp-config.php  define('ABSPAM_OFF', true);  */
require_once __DIR__ . '/inc/core.php';
require_once __DIR__ . '/inc/wp.php';
require_once __DIR__ . '/inc/update.php';
if ( is_admin() ) { require_once __DIR__ . '/inc/admin.php'; }
