<?php
namespace lib;

use function add_action;
use function add_options_page;
use function add_theme_support;
use function current_user_can;
use function dirname;
use function esc_attr;
use function esc_html;
use function esc_html_e;
use function esc_js;
use function get_option;
use function in_array;
use function is_array;
use function load_plugin_textdomain;
use function plugin_basename;
use function register_setting;
use function sanitize_hex_color;
use function sanitize_text_field;
use function sanitize_title;
use function settings_fields;
use function str_replace;
use function strtoupper;
use function submit_button;
use function trim;
use function ucfirst;
use function wp_add_inline_style;
use function wp_enqueue_script;
use function wp_enqueue_style;
use function wp_register_style;
use function wp_unslash;
use function __;

/**
 * WP_Gutenberg_ColorPalette_Editor
 * Handles Gutenberg Color Palette editing
 * part of the WP Gutenberg ColorPalette Editor plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WP_Gutenberg_ColorPalette_Editor {

	private const OPTION_NAME = 'wp_gutenberg_palette';
	private const MENU_SLUG   = 'wp-gutenberg-colors';
	private const TEXT_DOMAIN = 'wp-gutenberg-color-palette-editor';

	public function __construct() {
		add_action( 'plugins_loaded', array( $this, 'load_textdomain' ), 5 );
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'after_setup_theme', array( $this, 'register_gutenberg_palette' ), 20 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_fallback_styles' ), 30 );
	}

	/**
	 * Load translations based on the WordPress language setting.
	 */
	public function load_textdomain(): void {
		// __FILE__ sits inside /lib/, so go up two levels to reach the plugin root.
		$plugin_rel_path = dirname( plugin_basename( __FILE__ ), 2 ) . '/languages';

		load_plugin_textdomain(
			self::TEXT_DOMAIN,
			false,
			$plugin_rel_path
		);
	}

	/**
	 * Default colors on initial setup.
	 */
	private function get_default_palette(): array {
		return array(
			array(
				'name'  => __( 'Primary Color', self::TEXT_DOMAIN ),
				'slug'  => 'primary-color',
				'color' => '#1e73be',
			),
			array(
				'name'  => __( 'Dark Gray', self::TEXT_DOMAIN ),
				'slug'  => 'dark-gray',
				'color' => '#1f2937',
			),
			array(
				'name'  => __( 'Light Gray', self::TEXT_DOMAIN ),
				'slug'  => 'light-gray',
				'color' => '#f3f4f6',
			),
		);
	}

	/**
	 * Load and normalize saved color palette.
	 */
	public function get_palette(): array {
		$saved = get_option( self::OPTION_NAME, null );

		if ( null === $saved ) {
			return $this->get_default_palette();
		}

		if ( ! is_array( $saved ) ) {
			return array();
		}

		return $this->sanitize_palette( $saved );
	}

	/**
	 * Add submenu item under Settings.
	 */
	public function add_settings_page(): void {
		add_options_page(
			__( 'Gutenberg Colors', self::TEXT_DOMAIN ),
			__( 'Gutenberg Colors', self::TEXT_DOMAIN ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register plugin option.
	 */
	public function register_settings(): void {
		register_setting(
			'owpg_settings_group',
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_palette' ),
				'default'           => $this->get_default_palette(),
			)
		);
	}

	/**
	 * Sanitize input rows (name, slug, hex color).
	 */
	public function sanitize_palette( $input ): array {
		if ( ! is_array( $input ) ) {
			return array();
		}

		$clean      = array();
		$used_slugs = array();

		foreach ( $input as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$name     = isset( $row['name'] ) ? sanitize_text_field( wp_unslash( $row['name'] ) ) : '';
			$color    = isset( $row['color'] ) ? sanitize_hex_color( wp_unslash( $row['color'] ) ) : '';
			$raw_slug = isset( $row['slug'] ) && '' !== trim( (string) $row['slug'] )
				? (string) $row['slug']
				: $name;

			$slug = sanitize_title( wp_unslash( $raw_slug ) );

			// Skip completely empty rows.
			if ( '' === $name && '' === $color ) {
				continue;
			}

			if ( '' === $name ) {
				$name = $slug
					? ucfirst( str_replace( '-', ' ', $slug ) )
					: __( 'Color', self::TEXT_DOMAIN );
			}

			if ( '' === $slug ) {
				$slug = sanitize_title( __( 'color', self::TEXT_DOMAIN ) );
			}

			// Ensure slug uniqueness.
			$base_slug = $slug;
			$counter   = 2;
			while ( in_array( $slug, $used_slugs, true ) ) {
				$slug = $base_slug . '-' . $counter;
				$counter++;
			}
			$used_slugs[] = $slug;

			// Fallback color if hex value is invalid.
			if ( ! $color ) {
				$color = '#000000';
			}

			$clean[] = array(
				'name'  => $name,
				'slug'  => $slug,
				'color' => strtoupper( $color ),
			);
		}

		return $clean;
	}

	/**
	 * Enqueue WordPress color picker assets on the settings page.
	 */
	public function enqueue_admin_assets( string $hook ): void {
		if ( 'settings_page_' . self::MENU_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
	}

	/**
	 * Register color palette for the Gutenberg editor.
	 */
	public function register_gutenberg_palette(): void {
		$palette = $this->get_palette();

		if ( empty( $palette ) ) {
			return;
		}

		add_theme_support( 'editor-color-palette', $palette );
	}

	/**
	 * Ensure .has-{slug}-color and .has-{slug}-background-color classes work on the frontend.
	 */
	public function enqueue_frontend_fallback_styles(): void {
		$palette = $this->get_palette();

		if ( empty( $palette ) ) {
			return;
		}

		$css = '';
		foreach ( $palette as $item ) {
			$slug  = esc_attr( $item['slug'] );
			$color = esc_attr( $item['color'] );

			$css .= ".has-{$slug}-color{color:{$color} !important;}";
			$css .= ".has-{$slug}-background-color{background-color:{$color} !important;}";
		}

		if ( '' !== $css ) {
			wp_register_style( 'owpg-frontend-palette', false, array(), '1.3.0' );
			wp_enqueue_style( 'owpg-frontend-palette' );
			wp_add_inline_style( 'owpg-frontend-palette', $css );
		}
	}

	/**
	 * Render the admin settings page.
	 */
	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$palette           = $this->get_palette();
		$name_placeholder  = __( 'e.g. Accent Color', self::TEXT_DOMAIN );
		$slug_placeholder  = __( 'e.g. accent-color', self::TEXT_DOMAIN );
		$remove_button_txt = __( 'Remove', self::TEXT_DOMAIN );
		$option_name_attr  = esc_attr( self::OPTION_NAME );
		$option_name_js    = esc_js( self::OPTION_NAME );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Manage Gutenberg Color Palette', self::TEXT_DOMAIN ); ?></h1>
			<p><?php esc_html_e( 'Configure the colors available in the Gutenberg block editor for text, background, and button colors.', self::TEXT_DOMAIN ); ?></p>

			<form method="post" action="options.php">
				<?php settings_fields( 'owpg_settings_group' ); ?>

				<table class="widefat striped" id="owpg-palette-table" style="max-width: 820px; margin-top: 16px;">
					<thead>
						<tr>
							<th style="width: 28%;"><?php esc_html_e( 'Label', self::TEXT_DOMAIN ); ?></th>
							<th style="width: 24%;"><?php esc_html_e( 'Slug (optional)', self::TEXT_DOMAIN ); ?></th>
							<th style="width: 34%;"><?php esc_html_e( 'Color', self::TEXT_DOMAIN ); ?></th>
							<th style="width: 14%;"><?php esc_html_e( 'Action', self::TEXT_DOMAIN ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( ! empty( $palette ) ) : ?>
							<?php foreach ( $palette as $index => $item ) : ?>
								<tr class="owpg-row">
									<td>
										<input
											type="text"
											name="<?php echo $option_name_attr; ?>[<?php echo esc_attr( (string) $index ); ?>][name]"
											value="<?php echo esc_attr( $item['name'] ); ?>"
											class="regular-text"
											placeholder="<?php echo esc_attr( $name_placeholder ); ?>"
										/>
									</td>
									<td>
										<input
											type="text"
											name="<?php echo $option_name_attr; ?>[<?php echo esc_attr( (string) $index ); ?>][slug]"
											value="<?php echo esc_attr( $item['slug'] ); ?>"
											class="regular-text"
											placeholder="<?php echo esc_attr( $slug_placeholder ); ?>"
										/>
									</td>
									<td>
										<input
											type="text"
											name="<?php echo $option_name_attr; ?>[<?php echo esc_attr( (string) $index ); ?>][color]"
											value="<?php echo esc_attr( $item['color'] ); ?>"
											class="owpg-color-field"
											data-default-color="<?php echo esc_attr( $item['color'] ); ?>"
										/>
									</td>
									<td>
										<button type="button" class="button owpg-remove-row"><?php echo esc_html( $remove_button_txt ); ?></button>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>

				<p style="margin-top: 12px;">
					<button type="button" class="button button-secondary" id="owpg-add-row"><?php esc_html_e( '+ Add Color', self::TEXT_DOMAIN ); ?></button>
				</p>

				<?php submit_button( __( 'Save Color Palette', self::TEXT_DOMAIN ) ); ?>
			</form>
		</div>

		<script>
		(function($) {
			function initColorPickers($context) {
				$context.find('.owpg-color-field').each(function() {
					var $input = $(this);
					if (!$input.hasClass('wp-color-picker')) {
						$input.wpColorPicker();
					}
				});
			}

			function reindexRows() {
				$('#owpg-palette-table tbody tr.owpg-row').each(function(idx) {
					$(this).find('input').each(function() {
						var name = $(this).attr('name');
						if (name) {
							$(this).attr('name', name.replace(/\[\d+\]/, '[' + idx + ']'));
						}
					});
				});
			}

			$(document).ready(function() {
				initColorPickers($(document));

				$('#owpg-add-row').on('click', function() {
					var nextIndex = $('#owpg-palette-table tbody tr.owpg-row').length;
					var rowHtml =
						'<tr class="owpg-row">' +
							'<td><input type="text" name="<?php echo $option_name_js; ?>[' + nextIndex + '][name]" value="" class="regular-text" placeholder="<?php echo esc_js( $name_placeholder ); ?>" /></td>' +
							'<td><input type="text" name="<?php echo $option_name_js; ?>[' + nextIndex + '][slug]" value="" class="regular-text" placeholder="<?php echo esc_js( $slug_placeholder ); ?>" /></td>' +
							'<td><input type="text" name="<?php echo $option_name_js; ?>[' + nextIndex + '][color]" value="#0073AA" class="owpg-color-field" data-default-color="#0073AA" /></td>' +
							'<td><button type="button" class="button owpg-remove-row"><?php echo esc_js( $remove_button_txt ); ?></button></td>' +
						'</tr>';

					var $newRow = $(rowHtml);
					$('#owpg-palette-table tbody').append($newRow);
					initColorPickers($newRow);
				});

				$(document).on('click', '.owpg-remove-row', function() {
					$(this).closest('tr.owpg-row').remove();
					reindexRows();
				});
			});
		})(jQuery);
		</script>
		<?php
	}
}