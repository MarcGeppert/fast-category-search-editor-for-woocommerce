<?php
/**
 * Plugin Name:       Fast Category Search & Editor for WooCommerce
 * Plugin URI:        https://webdesign-geppert.de/plugins/wdg-fast-category-search/
 * Description:       Replaces full-tree WooCommerce category parent dropdowns and classic product category checklists with fast AJAX full-path search, and prevents Yoast SEO from preloading thousands of categories on product edit screens.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Tested up to:      7.1
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Webdesign Geppert
 * Author URI:        https://webdesign-geppert.de/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wdg-fast-category-search
 * Domain Path:       /languages
 *
 * Copyright (C) 2026 Marc Geppert (Webdesign Geppert)
 *
 * @package WdgFastCategorySearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WDG_FCS_VERSION', '1.1.0' );
define( 'WDG_FCS_FILE', __FILE__ );
define( 'WDG_FCS_DIR', plugin_dir_path( __FILE__ ) );
define( 'WDG_FCS_URL', plugin_dir_url( __FILE__ ) );
define( 'WDG_FCS_CACHE_KEY', 'wdg_fcs_lineage_map_v1' );

// Declare WooCommerce High-Performance Order Storage (HPOS) compatibility.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

require_once WDG_FCS_DIR . 'includes/class-parent-search.php';
require_once WDG_FCS_DIR . 'includes/class-product-metabox.php';
require_once WDG_FCS_DIR . 'includes/class-admin-page.php';

/**
 * Return the target hierarchical taxonomy (defaults to `product_cat`, filterable).
 *
 * @return string
 */
function wdg_fcs_get_taxonomy() {
	$taxonomy = apply_filters( 'wdg_fcs_taxonomy', 'product_cat' );
	return is_string( $taxonomy ) && '' !== $taxonomy ? sanitize_key( $taxonomy ) : 'product_cat';
}

/**
 * Bootstrap the plugin once all plugins are loaded.
 */
add_action(
	'plugins_loaded',
	static function () {
		load_plugin_textdomain(
			'wdg-fast-category-search',
			false,
			dirname( plugin_basename( __FILE__ ) ) . '/languages'
		);

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					if ( ! current_user_can( 'activate_plugins' ) ) {
						return;
					}
					echo '<div class="notice notice-warning"><p>';
					echo esc_html__( 'Fast Category Search & Editor for WooCommerce requires WooCommerce to be installed and active.', 'wdg-fast-category-search' );
					echo '</p></div>';
				}
			);
			return;
		}

		if ( is_admin() ) {
			WDG_FCS_Parent_Search::init();
			WDG_FCS_Product_Metabox::init();
			WDG_FCS_Admin_Page::init();
		}
	}
);
