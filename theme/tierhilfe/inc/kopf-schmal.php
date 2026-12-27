<?php
/**
 * Tierhilfe – schmale Kopfzeile beim Scrollen (Option „kopf_schmal“): lädt js/th-kopf-schmal.js und die Gestaltung dazu.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Skript und Gestaltung.
 */
function tierhilfe_kopf_schmal_dateien() {
	if ( ! tierhilfe_wert( 'kopf_schmal' ) ) {
		return;
	}
	wp_enqueue_script(
		'tierhilfe-kopf-schmal',
		get_template_directory_uri() . '/js/th-kopf-schmal.js',
		array(),
		tierhilfe_version(),
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);
	$css  = '.th-kopf{transition:margin-bottom .2s}.th-kopf__innen,.th-kopf .custom-logo{transition:padding .2s,height .2s}';
	$css .= '.th-kopf.th-schmal{margin-bottom:var(--th-diff,0px);box-shadow:0 4px 18px rgb(0 0 0/.08)}';
	$css .= '.th-kopf.th-schmal .custom-logo-link{transform:none}'; // beta.168: nicht zusätzlich verkleinern (ist-gescrollt in style.css).
	$css .= '@media (min-width:1100px){';
	$css .= '.th-schmal .th-kopf__innen{padding-top:.1rem!important;padding-bottom:.1rem!important;min-height:0!important;flex-wrap:nowrap;gap:.6rem}';
	$css .= '.th-schmal .custom-logo{height:32px!important;width:auto!important}';
	$css .= '.th-schmal .th-menue{flex-wrap:nowrap;gap:0}';
	$css .= '.th-schmal .th-menue a,.th-schmal .th-unter-knopf{font-size:.8rem;min-height:32px!important;padding-top:.1rem!important;padding-bottom:.1rem!important}';
	$css .= '.th-schmal .th-menue>li>a{padding-left:.45rem!important;padding-right:.2rem!important}';
	$css .= '.th-schmal button{min-height:32px!important}.th-schmal .th-menue>li>.th-unter-knopf{margin-left:-.45rem}';
	$css .= '.th-schmal .th-kopf__suche{transform:scale(.7);transform-origin:right center;margin:-8px 0}';
	$css .= '.th-schmal.th-gross .th-kopf__innen{padding-top:.55rem!important;padding-bottom:.55rem!important}';
	$css .= '.th-schmal.th-gross .custom-logo{height:46px!important}';
	$css .= '.th-schmal.th-gross .th-menue>li>a,.th-schmal.th-gross .th-unter-knopf{min-height:46px!important}';
	$css .= '.th-schmal.th-gross .th-kopf__suche{transform:scale(.88)}';
	$css .= '.th-kopf.th-schmal.th-gross{margin-bottom:var(--th-diff-gross,0px)}}';
	$css .= '@media (min-width:1100px){.th-schmal:not(.th-gross) .th-modus-knopf{width:32px!important;height:32px!important;min-width:32px!important;min-height:32px!important}.th-schmal .th-menue>li.menu-cta{margin-left:.5rem}.th-schmal .th-menue>li.menu-cta>a{padding-left:.9rem!important;padding-right:.9rem!important}}'; // beta.168
	$css .= '@media (max-width:1099px){.th-schmal .th-modus-knopf{width:38px!important;height:38px!important;min-width:38px!important;min-height:38px!important}}';
	$css .= '@media (max-width:1099px){';
	$css .= '.th-schmal .th-kopf__innen{padding-top:.15rem!important;padding-bottom:.15rem!important;min-height:0!important;flex-wrap:nowrap!important;justify-content:space-between}';
	$css .= '.th-schmal .custom-logo{height:32px!important;width:auto!important}';
	$css .= '.th-schmal .th-menue-knopf{height:38px;min-height:38px!important;padding:0 .8rem!important;margin:0!important}}';
	$css .= '@media (prefers-color-scheme:dark){.th-kopf.th-schmal :not(picture)>.custom-logo{padding:2px 6px}}';
	wp_add_inline_style( 'tierhilfe', $css );
}
add_action( 'wp_enqueue_scripts', 'tierhilfe_kopf_schmal_dateien', 31 );
