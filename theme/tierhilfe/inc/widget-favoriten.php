<?php
/**
 * Tierhilfe – Widget „Lieblingsartikel“ für den Fuß (oder die Seitenleiste).
 *
 * Aufgabe: Statt langer Linklisten oder von Hand gebauter HTML-Blöcke zeigt dieses Widget drei bis vier Artikel (bis zu vier),
 * die man inhaltlich besonders wertvoll findet, mit kleinem Vorschaubild und Titel. Die Artikel werden im Widget aus einer
 * Liste gewählt; fehlt ein Beitragsbild, erscheint ein ruhiges Platzhalter-Feld. Ohne gewählte (oder veröffentlichte) Artikel
 * zeigt das Widget nichts. Die Gestaltung liegt in css/favoriten.css (wird nur geladen, wenn das Widget aktiv ist).
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Widget „Lieblingsartikel“: bis zu vier ausgewählte Beiträge oder Seiten mit kleinem Bild.
 */
class Tierhilfe_Favoriten_Widget extends WP_Widget {

	const ANZAHL = 4;

	/**
	 * Registriert das Widget.
	 */
	public function __construct() {
		parent::__construct(
			'tierhilfe_favoriten',
			__( 'Speed and Light: Favorite articles', 'tierhilfe' ),
			array(
				'classname'             => 'th-favoriten',
				'show_instance_in_rest' => true,
				'description'           => __( 'Up to four articles you find especially valuable, shown with small pictures.', 'tierhilfe' ),
			)
		);
	}

	/**
	 * Gewählte Artikel in der gewählten Reihenfolge; nur veröffentlichte.
	 *
	 * @param array $instance Einstellungen des Widgets.
	 * @return WP_Post[]
	 */
	private function artikel( $instance ) {
		$ids = isset( $instance['beitraege'] ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) $instance['beitraege'] ) ) ) ) : array();
		if ( ! $ids ) {
			return array();
		}
		return get_posts(
			array(
				'post__in'            => $ids,
				'post_type'           => array( 'post', 'page' ),
				'post_status'         => 'publish',
				'orderby'             => 'post__in',
				'posts_per_page'      => self::ANZAHL,
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			)
		);
	}

	/**
	 * Ausgabe im Frontend.
	 *
	 * @param array $args     Rahmen des Widgets (before_widget usw.).
	 * @param array $instance Einstellungen des Widgets.
	 */
	public function widget( $args, $instance ) {
		$artikel = $this->artikel( (array) $instance );
		if ( ! $artikel ) {
			return;
		}
		$titel = isset( $instance['titel'] ) ? (string) $instance['titel'] : '';
		$titel = (string) apply_filters( 'widget_title', $titel, $instance, $this->id_base );
		echo wp_kses_post( $args['before_widget'] );
		if ( '' !== $titel ) {
			echo wp_kses_post( $args['before_title'] ) . esc_html( $titel ) . wp_kses_post( $args['after_title'] );
		}
		echo '<ul class="th-fav">';
		foreach ( $artikel as $beitrag ) {
			$bild = get_the_post_thumbnail(
				$beitrag,
				'thumbnail',
				array(
					'class'    => 'th-fav__bild',
					'alt'      => '',
					'loading'  => 'lazy',
					'decoding' => 'async',
					'width'    => 60,
					'height'   => 60,
				)
			);
			if ( '' === $bild ) {
				$bild = '<span class="th-fav__bild th-fav__bild--leer" aria-hidden="true"></span>';
			}
			echo '<li><a href="' . esc_url( get_permalink( $beitrag ) ) . '">' . wp_kses_post( $bild ) . '<span class="th-fav__titel">' . esc_html( get_the_title( $beitrag ) ) . '</span></a></li>';
		}
		echo '</ul>';
		echo wp_kses_post( $args['after_widget'] );
	}

	/**
	 * Formular im Backend: Titel und bis zu vier Artikel aus einer Liste.
	 *
	 * @param array $instance Einstellungen des Widgets.
	 * @return string
	 */
	public function form( $instance ) {
		$titel = isset( $instance['titel'] ) ? (string) $instance['titel'] : '';
		$ids   = isset( $instance['beitraege'] ) ? array_map( 'absint', (array) $instance['beitraege'] ) : array();
		$liste = get_posts(
			array(
				'post_type'           => array( 'post', 'page' ),
				'post_status'         => 'publish',
				'orderby'             => 'title',
				'order'               => 'ASC',
				'posts_per_page'      => 400,
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			)
		);
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'titel' ) ); ?>"><?php esc_html_e( 'Title', 'tierhilfe' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'titel' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'titel' ) ); ?>" type="text" value="<?php echo esc_attr( $titel ); ?>">
		</p>
		<?php for ( $i = 0; $i < self::ANZAHL; $i++ ) : ?>
			<?php $aktuell = isset( $ids[ $i ] ) ? $ids[ $i ] : 0; ?>
			<p>
				<label for="<?php echo esc_attr( $this->get_field_id( 'beitrag' . $i ) ); ?>">
					<?php
					/* translators: %d: Nummer des Artikels (1 bis 4). */
					echo esc_html( sprintf( __( 'Article %d', 'tierhilfe' ), $i + 1 ) );
					?>
				</label>
				<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'beitrag' . $i ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'beitraege' ) ); ?>[]">
					<option value="0"><?php esc_html_e( '— none —', 'tierhilfe' ); ?></option>
					<?php foreach ( $liste as $eintrag ) : ?>
						<option value="<?php echo esc_attr( (string) $eintrag->ID ); ?>" <?php selected( $aktuell, $eintrag->ID ); ?>><?php echo esc_html( get_the_title( $eintrag ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
		<?php endfor; ?>
		<?php
		return '';
	}

	/**
	 * Speichern: Titel als Text, Artikel als Zahlen (ohne 0 und Doppelte), höchstens vier.
	 *
	 * @param array $neu Neue Eingaben.
	 * @param array $alt Bisherige Einstellungen.
	 * @return array
	 */
	public function update( $neu, $alt ) {
		unset( $alt );
		$ids = isset( $neu['beitraege'] ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) $neu['beitraege'] ) ) ) ) : array();
		return array(
			'titel'     => isset( $neu['titel'] ) ? sanitize_text_field( $neu['titel'] ) : '',
			'beitraege' => array_slice( $ids, 0, self::ANZAHL ),
		);
	}
}

/**
 * Meldet das Widget bei WordPress an.
 */
function tierhilfe_favoriten_widget_anmelden() {
	register_widget( 'Tierhilfe_Favoriten_Widget' );
}
add_action( 'widgets_init', 'tierhilfe_favoriten_widget_anmelden' );
