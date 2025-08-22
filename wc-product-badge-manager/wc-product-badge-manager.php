<?php
/**
 * Plugin Name: WooCommerce Product Badge Manager
 * Description: Add custom badges (e.g., "New", "Best Seller") to products. Configure per product in a settings panel and render badges in product loops and on single product pages.
 * Author: Cryptoball cryptoball7@gmail.com
 * Version: 1.0.0
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * License: GPLv3
 * Text Domain: wc-product-badge-manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! class_exists( 'WC_Product_Badge_Manager' ) ) :
	class WC_Product_Badge_Manager {
		const META_KEY = '_wc_pbm_badges';
		const NONCE    = 'wc_pbm_badges_nonce';

		public function __construct() {
			// Admin UI
			add_action( 'add_meta_boxes', [ $this, 'add_product_metabox' ] );
			add_action( 'save_post_product', [ $this, 'save_product_badges' ], 10, 2 );
			add_action( 'admin_enqueue_scripts', [ $this, 'admin_assets' ] );

			// Frontend rendering
			add_action( 'wp_enqueue_scripts', [ $this, 'frontend_assets' ] );
			add_action( 'woocommerce_before_shop_loop_item_title', [ $this, 'render_badges_on_loop' ], 9 );
			add_action( 'woocommerce_single_product_summary', [ $this, 'render_badges_on_single' ], 5 );

			// Shortcode for manual placement: [wc_pbm_badges id="123" location="loop|single|both"]
			add_shortcode( 'wc_pbm_badges', [ $this, 'shortcode_badges' ] );
		}

		/**
		 * Add the Product Badge Manager metabox to WooCommerce products.
		 */
		public function add_product_metabox() : void {
			add_meta_box(
				'wc-pbm-metabox',
				__( 'Product Badge Manager', 'wc-product-badge-manager' ),
				[ $this, 'render_metabox' ],
				'product',
				'side',
				'high'
			);
		}

		/**
		 * Admin styles/scripts for the metabox repeater UI.
		 */
		public function admin_assets( $hook ) : void {
			// Only load on product edit screens
			if ( in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) {
				wp_enqueue_style( 'wc-pbm-admin', plugin_dir_url( __FILE__ ) . 'assets/wc-pbm-admin.css', [], '1.0.0' );
				wp_enqueue_script( 'wc-pbm-admin', plugin_dir_url( __FILE__ ) . 'assets/wc-pbm-admin.js', [ 'jquery' ], '1.0.0', true );
			}
		}

		/**
		 * Frontend styles for badges.
		 */
		public function frontend_assets() : void {
			wp_enqueue_style( 'wc-pbm-front', plugin_dir_url( __FILE__ ) . 'assets/wc-pbm-front.css', [], '1.0.0' );
		}

		/**
		 * Render the metabox UI.
		 */
		public function render_metabox( $post ) : void {
			$badges = get_post_meta( $post->ID, self::META_KEY, true );
			$badges = is_array( $badges ) ? array_values( $badges ) : [];
			wp_nonce_field( basename( __FILE__ ), self::NONCE );
			?>
			<div class="wc-pbm">
				<p><?php _e( 'Add one or more badges. You can control where they appear and their colors.', 'wc-product-badge-manager' ); ?></p>
				<div class="wc-pbm__rows" data-next-index="<?php echo esc_attr( count( $badges ) ); ?>">
					<?php if ( empty( $badges ) ) : ?>
						<?php echo $this->badge_row_template( 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php else : ?>
						<?php foreach ( $badges as $i => $badge ) : ?>
							<?php echo $this->badge_row_template( $i, $badge ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
				<p>
					<button type="button" class="button wc-pbm__add">+ <?php _e( 'Add badge', 'wc-product-badge-manager' ); ?></button>
				</p>
				<hr/>
				<p class="description">
					<?php _e( 'Badges render before the product title in loops and near the title on single product pages (you can toggle each per badge).', 'wc-product-badge-manager' ); ?>
				</p>
			</div>
			<?php
		}

		/**
		 * Output one badge row (used for both initial render and JS cloning).
		 */
		private function badge_row_template( int $index, array $badge = [] ) : string {
			$defaults = [
				'text'       => '',
				'bg_color'   => '#222222',
				'text_color' => '#ffffff',
				'show_loop'  => '1',
				'show_single'=> '1',
			];
			$badge = wp_parse_args( $badge, $defaults );

			ob_start();
			?>
			<div class="wc-pbm__row" data-index="<?php echo esc_attr( $index ); ?>">
				<p>
					<label>
						<?php _e( 'Label', 'wc-product-badge-manager' ); ?>
						<input type="text" name="wc_pbm[<?php echo esc_attr( $index ); ?>][text]" value="<?php echo esc_attr( $badge['text'] ); ?>" placeholder="<?php esc_attr_e( 'e.g., New, Best Seller', 'wc-product-badge-manager' ); ?>" />
					</label>
				</p>
				<p class="wc-pbm__colors">
					<label>
						<?php _e( 'Background', 'wc-product-badge-manager' ); ?>
						<input type="color" name="wc_pbm[<?php echo esc_attr( $index ); ?>][bg_color]" value="<?php echo esc_attr( $badge['bg_color'] ); ?>" />
					</label>
					<label>
						<?php _e( 'Text', 'wc-product-badge-manager' ); ?>
						<input type="color" name="wc_pbm[<?php echo esc_attr( $index ); ?>][text_color]" value="<?php echo esc_attr( $badge['text_color'] ); ?>" />
					</label>
				</p>
				<p class="wc-pbm__toggles">
					<label>
						<input type="checkbox" name="wc_pbm[<?php echo esc_attr( $index ); ?>][show_loop]" value="1" <?php checked( $badge['show_loop'], '1' ); ?> />
						<?php _e( 'Show in product loops', 'wc-product-badge-manager' ); ?>
					</label>
					<br/>
					<label>
						<input type="checkbox" name="wc_pbm[<?php echo esc_attr( $index ); ?>][show_single]" value="1" <?php checked( $badge['show_single'], '1' ); ?> />
						<?php _e( 'Show on single product page', 'wc-product-badge-manager' ); ?>
					</label>
				</p>
				<p>
					<button type="button" class="button wc-pbm__remove">&times; <?php _e( 'Remove', 'wc-product-badge-manager' ); ?></button>
				</p>
				<hr/>
			</div>
			<?php
			return ob_get_clean();
		}

		/**
		 * Save badges on product save.
		 */
		public function save_product_badges( int $post_id, \WP_Post $post ) : void {
			// Capability & nonce checks
			if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), basename( __FILE__ ) ) ) {
				return;
			}
			if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
				return;
			}
			if ( 'product' !== $post->post_type || ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}

			$raw = isset( $_POST['wc_pbm'] ) ? (array) $_POST['wc_pbm'] : [];
			$clean = [];

			foreach ( $raw as $badge ) {
				$label = isset( $badge['text'] ) ? sanitize_text_field( wp_unslash( $badge['text'] ) ) : '';
				if ( '' === $label ) {
					continue; // Skip empty labels
				}
				$bg   = isset( $badge['bg_color'] ) ? sanitize_hex_color( $badge['bg_color'] ) : '#222222';
				$txt  = isset( $badge['text_color'] ) ? sanitize_hex_color( $badge['text_color'] ) : '#ffffff';
				$loop = ! empty( $badge['show_loop'] ) ? '1' : '0';
				$sing = ! empty( $badge['show_single'] ) ? '1' : '0';

				$clean[] = [
					'text'        => $label,
					'bg_color'    => $bg ?: '#222222',
					'text_color'  => $txt ?: '#ffffff',
					'show_loop'   => $loop,
					'show_single' => $sing,
				];
			}

			if ( ! empty( $clean ) ) {
				update_post_meta( $post_id, self::META_KEY, array_values( $clean ) );
			} else {
				delete_post_meta( $post_id, self::META_KEY );
			}
		}

		/**
		 * Render badges for product loops.
		 */
		public function render_badges_on_loop() : void {
			global $product;
			if ( ! $product instanceof \WC_Product ) {
				return;
			}
			$this->output_badges_html( $product->get_id(), 'loop' );
		}

		/**
		 * Render badges for single product template.
		 */
		public function render_badges_on_single() : void {
			global $product;
			if ( ! $product instanceof \WC_Product ) {
				return;
			}
			$this->output_badges_html( $product->get_id(), 'single' );
		}

		/**
		 * Shortcode handler: [wc_pbm_badges id="123" location="loop|single|both"]
		 */
		public function shortcode_badges( $atts ) : string {
			$atts = shortcode_atts([
				'id'       => 0,
				'location' => 'both',
			], $atts, 'wc_pbm_badges' );

			$product_id = absint( $atts['id'] ) ?: get_the_ID();
			$location   = in_array( $atts['location'], [ 'loop', 'single', 'both' ], true ) ? $atts['location'] : 'both';

			return $this->get_badges_html( $product_id, $location );
		}

		/**
		 * Get sanitized badges and render HTML if any.
		 */
		private function output_badges_html( int $product_id, string $location ) : void {
			$html = $this->get_badges_html( $product_id, $location );
			if ( $html ) {
				echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}

		private function get_badges_html( int $product_id, string $location ) : string {
			$badges = get_post_meta( $product_id, self::META_KEY, true );
			if ( empty( $badges ) || ! is_array( $badges ) ) {
				return '';
			}

			$items = [];
			foreach ( $badges as $badge ) {
				$label = isset( $badge['text'] ) ? wp_kses_post( $badge['text'] ) : '';
				if ( '' === $label ) {
					continue;
				}
				$bg   = isset( $badge['bg_color'] ) ? sanitize_hex_color( $badge['bg_color'] ) : '#222222';
				$txt  = isset( $badge['text_color'] ) ? sanitize_hex_color( $badge['text_color'] ) : '#ffffff';
				$show_loop   = ! empty( $badge['show_loop'] );
				$show_single = ! empty( $badge['show_single'] );

				if ( 'loop' === $location && ! $show_loop ) {
					continue;
				}
				if ( 'single' === $location && ! $show_single ) {
					continue;
				}

				$style = sprintf( 'background:%1$s;color:%2$s;', esc_attr( $bg ), esc_attr( $txt ) );
				$items[] = sprintf( '<span class="wc-pbm-badge" style="%1$s">%2$s</span>', $style, esc_html( $label ) );
			}

			if ( empty( $items ) ) {
				return '';
			}

			$classes = [ 'wc-pbm-badges', 'wc-pbm-badges--' . esc_attr( $location ) ];
			$html  = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" aria-label="Product badges">';
			$html .= implode( '', $items );
			$html .= '</div>';

			/**
			 * Filter the badges HTML output.
			 *
			 * @param string $html      The complete HTML wrapper.
			 * @param int    $product_id Product ID.
			 * @param string $location  "loop" or "single".
			 */
			return apply_filters( 'wc_pbm_badges_html', $html, $product_id, $location );
		}
	}

	// Initialize
	add_action( 'plugins_loaded', function() {
		// Ensure WooCommerce exists
		if ( class_exists( 'WooCommerce' ) ) {
			new WC_Product_Badge_Manager();
		}
	} );
endif;

// === Assets (simple defaults) ===
// These tiny assets are inlined as file-creation helpers for convenience when copying this single-file plugin.
// If the CSS/JS files do not exist yet, we create them on the fly when in admin.
add_action( 'admin_init', function () {
	$base = plugin_dir_path( __FILE__ ) . 'assets/';
	if ( ! file_exists( $base ) ) {
		wp_mkdir_p( $base );
	}

	$admin_css = $base . 'wc-pbm-admin.css';
	if ( ! file_exists( $admin_css ) ) {
		file_put_contents( $admin_css, 
			".wc-pbm .wc-pbm__row{border:1px solid #e2e2e2;padding:10px;margin-bottom:10px;background:#fff}.wc-pbm input[type=text]{width:100%}.wc-pbm__colors label{display:inline-block;margin-right:10px}.wc-pbm__remove{color:#a00;border-color:#a00}.wc-pbm__add{margin-top:4px}"
		);
	}

	$front_css = $base . 'wc-pbm-front.css';
	if ( ! file_exists( $front_css ) ) {
		file_put_contents( $front_css,
			".wc-pbm-badges{display:flex;flex-wrap:wrap;gap:6px;margin:6px 0}.wc-pbm-badge{display:inline-block;font-size:12px;line-height:1;padding:6px 8px;border-radius:12px;font-weight:600;letter-spacing:.2px}.wc-pbm-badges--loop{position:relative}.products .product .wc-pbm-badges{margin-bottom:8px}"
		);
	}

	$admin_js = $base . 'wc-pbm-admin.js';
	if ( ! file_exists( $admin_js ) ) {
		file_put_contents( $admin_js, <<<JS
(function($){
	$(function(){
		var wrap = $('.wc-pbm');
		if(!wrap.length) return;

		wrap.on('click', '.wc-pbm__add', function(){
			var rows = wrap.find('.wc-pbm__rows');
			var next = parseInt(rows.attr('data-next-index'), 10) || rows.children().length;
			var tmpl = rows.children().last().clone();
			// reset fields
			tmpl.attr('data-index', next);
			tmpl.find('input').each(function(){
				var name = $(this).attr('name') || '';
				name = name.replace(/\[\d+\]/, '['+next+']');
				$(this).attr('name', name);
				if($(this).attr('type') === 'text') $(this).val('');
				if($(this).attr('type') === 'checkbox') $(this).prop('checked', true);
			});
			rows.append(tmpl);
			rows.attr('data-next-index', next+1);
		});

		wrap.on('click', '.wc-pbm__remove', function(){
			var rows = wrap.find('.wc-pbm__row');
			if(rows.length > 1){ $(this).closest('.wc-pbm__row').remove(); }
		});
	});
})(jQuery);
JS
		);
	}
});
