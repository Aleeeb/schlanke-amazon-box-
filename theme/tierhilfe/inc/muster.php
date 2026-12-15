<?php
/**
 * Tierhilfe – Block-Muster (Patterns).
 *
 * Aufgabe: die zwei eigenen Bausteine als fertige Muster im Block-Editor anbieten,
 * statt CSS je Seite: „Hinweis-Box (Partnerlinks)“ und „Dank-Karte“.
 * Die Texte sind übersetzbar und lassen sich nach dem Einfügen frei ändern.
 * Gestaltung: style.css, Abschnitt „Eigene Bausteine“ (.th-hinweis, .th-dank / .sh-danke).
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Muster anmelden.
 */
function tierhilfe_muster() {
	if ( ! function_exists( 'register_block_pattern' ) ) {
		return;
	}
	register_block_pattern_category( 'tierhilfe', array( 'label' => __( 'Speed and Light', 'tierhilfe' ) ) );

	$hinweis = esc_html__( 'Some links on this page are affiliate links. If you buy through them, we receive a small commission. The price stays the same for you. Thank you for supporting our work.', 'tierhilfe' );
	register_block_pattern(
		'tierhilfe/hinweis-partner',
		array(
			'title'       => __( 'Notice: affiliate links', 'tierhilfe' ),
			'description' => __( 'Short, friendly notice about affiliate links.', 'tierhilfe' ),
			'categories'  => array( 'tierhilfe' ),
			'content'     => '<!-- wp:group {"className":"th-hinweis","layout":{"type":"constrained"}} --><div class="wp-block-group th-hinweis"><!-- wp:paragraph --><p>' . $hinweis . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->',
		)
	);

	$titel  = esc_html__( 'Thank you for helping', 'tierhilfe' );
	$text   = esc_html__( 'If our tips helped you, you can support this site at no extra cost: simply shop through the following links.', 'tierhilfe' );
	$knopf1 = esc_html__( 'Shop on Amazon', 'tierhilfe' );
	$knopf2 = esc_html__( 'Shop on eBay', 'tierhilfe' );
	$notiz  = esc_html__( 'Affiliate links: the price stays the same for you.', 'tierhilfe' );
	register_block_pattern(
		'tierhilfe/dank-karte',
		array(
			'title'       => __( 'Thank-you card', 'tierhilfe' ),
			'description' => __( 'Card with thanks and two buttons (e.g. Amazon and eBay). Enter the links after inserting.', 'tierhilfe' ),
			'categories'  => array( 'tierhilfe' ),
			'content'     => '<!-- wp:group {"className":"sh-danke th-dank","layout":{"type":"constrained"}} --><div class="wp-block-group sh-danke th-dank">'
				. '<!-- wp:heading {"level":3,"className":"th-dank__titel"} --><h3 class="wp-block-heading th-dank__titel">' . $titel . '</h3><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph -->'
				. '<!-- wp:buttons --><div class="wp-block-buttons">'
				. '<!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#" rel="sponsored nofollow noopener">' . $knopf1 . '</a></div><!-- /wp:button -->'
				. '<!-- wp:button {"className":"is-style-outline"} --><div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="#" rel="sponsored nofollow noopener">' . $knopf2 . '</a></div><!-- /wp:button -->'
				. '</div><!-- /wp:buttons -->'
				. '<!-- wp:paragraph {"className":"th-dank__notiz"} --><p class="th-dank__notiz">' . $notiz . '</p><!-- /wp:paragraph -->'
				. '</div><!-- /wp:group -->',
		)
	);
}
add_action( 'init', 'tierhilfe_muster' );
