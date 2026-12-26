<?php

defined( 'ABSPATH' ) || exit;

final class MOL_Catalog {

	const OPTION_KEY = 'mindoflove_etsy_catalog';

	public function register() {
		add_action( 'init', array( $this, 'register_category_routes' ) );
		add_action( 'admin_init', array( $this, 'maybe_flush_routes' ) );
		add_filter( 'query_vars', array( $this, 'register_category_query_var' ) );
	}

	/** Etsy verlangt: Angebotsdaten hoechstens 6 Stunden alt anzeigen. */
	const MAX_PRICE_AGE = 6 * HOUR_IN_SECONDS;

	public static function prices_are_fresh() {
		return time() - absint( get_option( 'mindoflove_etsy_last_sync', 0 ) ) <= self::MAX_PRICE_AGE;
	}

	public static function get_items() {
		$items = get_option( self::OPTION_KEY, array() );
		return is_array( $items ) ? $items : array();
	}

	public function register_category_routes() {
		add_rewrite_rule( '^mindoflove/(kalligrafie-originale|drucke-wandkunst|achtsame-kleidung|alltagsbegleiter|sticker-geschenke)/?$', 'index.php?pagename=mindoflove&mol_category=$matches[1]', 'top' );
	}

	/** Nur im Backend: spart auf jeder Besucherseite eine Datenbankabfrage. */
	public function maybe_flush_routes() {
		if ( '0.2.7' !== get_option( 'mindoflove_category_routes_version', '' ) ) {
			flush_rewrite_rules( false );
			update_option( 'mindoflove_category_routes_version', '0.2.7', false );
		}
	}

	public function register_category_query_var( $vars ) {
		$vars[] = 'mol_category';
		return $vars;
	}

	public static function category_definitions() {
		return array(
			'kalligrafie-originale' => __( 'Kalligrafie & Originale', 'mindoflove-etsy-hub' ),
			'drucke-wandkunst'     => __( 'Drucke & Wandkunst', 'mindoflove-etsy-hub' ),
			'achtsame-kleidung'    => __( 'Achtsame Kleidung', 'mindoflove-etsy-hub' ),
			'alltagsbegleiter'     => __( 'Alltagsbegleiter', 'mindoflove-etsy-hub' ),
			'sticker-geschenke'    => __( 'Sticker & Geschenke', 'mindoflove-etsy-hub' ),
		);
	}

	public static function item_category( $item ) {
		$title = isset( $item['title'] ) ? strtolower( $item['title'] ) : '';

		if ( preg_match( '/sticker|decal|label|badge/', $title ) ) {
			return 'sticker-geschenke';
		}

		if ( preg_match( '/t-shirt|tshirt|shirt|hoodie|sweatshirt/', $title ) ) {
			return 'achtsame-kleidung';
		}

		if ( preg_match( '/case|cover|folio|desk mat|mug|clock|necklace/', $title ) ) {
			return 'alltagsbegleiter';
		}

		if ( preg_match( '/print|poster|wall art|canvas|digital download|art print/', $title ) ) {
			return 'drucke-wandkunst';
		}

		return 'kalligrafie-originale';
	}

	public static function render_shortcode( $attributes ) {
		// shop="…": weiterer eigener Shop. Ohne diese Angabe bleibt alles wie bisher (MindOfLove).
		$shop = is_array( $attributes ) && ! empty( $attributes['shop'] ) ? sanitize_key( $attributes['shop'] ) : '';
		if ( $shop && 'mindoflove' !== $shop ) {
			return MOL_Shops::render( $shop, shortcode_atts( array( 'limit' => 12, 'title' => '', 'text' => '', 'eyebrow' => '', 'price' => '1' ), $attributes, 'mindoflove_catalog' ) );
		}
		$attributes = shortcode_atts(
			array(
				'limit' => 12,
				'title' => __( 'MindOfLove – Kalligrafie für den Alltag', 'mindoflove-etsy-hub' ),
			),
			$attributes,
			'mindoflove_catalog'
		);

		wp_enqueue_style( 'mindoflove-etsy-hub' );
		$category = sanitize_key( get_query_var( 'mol_category' ) );
		$categories = self::category_definitions();
		$items = self::get_items();

		if ( isset( $categories[ $category ] ) ) {
			$attributes['title'] = $categories[ $category ];
			$items = array_values(
				array_filter(
					$items,
					function( $item ) use ( $category ) {
						return $category === self::item_category( $item );
					}
				)
			);
		}

		$items = array_slice( $items, 0, max( 1, absint( $attributes['limit'] ) ) );

		ob_start();
		?>
		<section class="mol-catalog" aria-label="<?php echo esc_attr( $attributes['title'] ); ?>">
			<header class="mol-catalog__header">
				<p class="mol-catalog__eyebrow"><?php esc_html_e( 'MindOfLove', 'mindoflove-etsy-hub' ); ?></p>
				<h2><?php echo esc_html( $attributes['title'] ); ?></h2>
				<p><?php esc_html_e( 'Kalligrafie, Stille und kleine Erinnerungen für den Alltag.', 'mindoflove-etsy-hub' ); ?></p>
			</header>
			<?php self::render_categories( $category ); ?>

			<?php if ( empty( $items ) ) : ?>
				<p class="mol-catalog__empty"><?php esc_html_e( 'Die erste Kollektion wird gerade vorbereitet. Schau bald wieder vorbei.', 'mindoflove-etsy-hub' ); ?></p>
			<?php else : ?>
				<div class="mol-catalog__grid">
					<?php foreach ( $items as $item ) : ?>
						<?php self::render_item( $item ); ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>
		<?php
		return ob_get_clean();
	}

	private static function render_categories( $active_category ) {
		$categories = self::category_definitions();
		$counts = array_fill_keys( array_keys( $categories ), 0 );

		foreach ( self::get_items() as $item ) {
			$category = self::item_category( $item );
			if ( isset( $counts[ $category ] ) ) {
				$counts[ $category ]++;
			}
		}
		?>
		<nav class="mol-catalog__categories" aria-label="<?php esc_attr_e( 'MindOfLove Kategorien', 'mindoflove-etsy-hub' ); ?>">
			<a class="mol-category-pill<?php echo empty( $active_category ) ? ' is-active' : ''; ?>" href="<?php echo esc_url( home_url( '/mindoflove/' ) ); ?>"><?php esc_html_e( 'Alles ansehen', 'mindoflove-etsy-hub' ); ?><span><?php echo esc_html( count( self::get_items() ) ); ?></span></a>
			<?php foreach ( $categories as $slug => $label ) : ?>
				<?php if ( empty( $counts[ $slug ] ) ) { continue; } ?>
				<a class="mol-category-pill<?php echo $slug === $active_category ? ' is-active' : ''; ?>" href="<?php echo esc_url( home_url( '/mindoflove/' . $slug . '/' ) ); ?>"><?php echo esc_html( $label ); ?><span><?php echo esc_html( $counts[ $slug ] ); ?></span></a>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	private static function render_item( $item ) {
		$title = isset( $item['title'] ) ? $item['title'] : '';
		$url   = isset( $item['url'] ) ? $item['url'] : '';
		$image = isset( $item['image'] ) ? $item['image'] : '';
		$price = isset( $item['price'] ) && self::prices_are_fresh() ? $item['price'] : '';
		?>
		<article class="mol-card">
			<?php if ( $image ) : ?>
				<img class="mol-card__image" src="<?php echo esc_url( $image ); ?>" alt="<?php echo esc_attr( $title ); ?>" loading="lazy" />
			<?php endif; ?>
			<div class="mol-card__body">
				<p class="mol-card__title"><?php echo esc_html( $title ); ?></p>
				<?php if ( $price ) : ?><p class="mol-card__price"><?php echo esc_html( $price ); ?></p><?php endif; ?>
				<?php if ( $url ) : ?>
					<a class="mol-card__link" href="<?php echo esc_url( $url ); ?>" rel="noopener sponsored" target="_blank">
						<?php esc_html_e( 'Bei Etsy ansehen', 'mindoflove-etsy-hub' ); ?>
					</a>
				<?php endif; ?>
			</div>
		</article>
		<?php
	}
}
