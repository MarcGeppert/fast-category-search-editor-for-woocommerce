<?php
/**
 * Discoverability page under Tools for editor features; no separate settings are needed.
 *
 * Copyright (C) 2026 Marc Geppert (Webdesign Geppert)
 *
 * @package WdgFastCategorySearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WDG_FCS_Admin_Page {
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		add_management_page(
			__( 'Fast Category Search', 'fast-category-search-editor-for-woocommerce' ),
			__( 'Fast Category Search', 'fast-category-search-editor-for-woocommerce' ),
			'edit_products',
			'fast-category-search-editor-for-woocommerce',
			array( __CLASS__, 'render' )
		);
	}

	public static function render() {
		if ( ! current_user_can( 'edit_products' ) ) {
			return;
		}
		$tax = get_taxonomy( wdg_fcs_get_taxonomy() );
		echo '<div class="wrap"><h1>' . esc_html__( 'Fast Category Search', 'fast-category-search-editor-for-woocommerce' ) . '</h1>';
		echo '<p>' . esc_html__( 'The fast category picker is available directly in your product and category editors. There are no separate settings to configure.', 'fast-category-search-editor-for-woocommerce' ) . '</p>';
		echo '<h2>' . esc_html__( 'Product editing', 'fast-category-search-editor-for-woocommerce' ) . '</h2><p>' . esc_html__( 'Open a product to search and change its categories. The Category paths table shows saved assignments and links directly to each category editor.', 'fast-category-search-editor-for-woocommerce' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'edit.php?post_type=product' ) ) . '">' . esc_html__( 'Open products', 'fast-category-search-editor-for-woocommerce' ) . '</a></p>';
		if ( $tax && current_user_can( $tax->cap->edit_terms ) ) {
			$url = add_query_arg( array( 'taxonomy' => wdg_fcs_get_taxonomy(), 'post_type' => 'product' ), admin_url( 'edit-tags.php' ) );
			echo '<h2>' . esc_html__( 'Category editing', 'fast-category-search-editor-for-woocommerce' ) . '</h2><p>' . esc_html__( 'Choose a category to edit its name or parent. Parent search supports category names, IDs and full paths.', 'fast-category-search-editor-for-woocommerce' ) . '</p>';
			echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Open product categories', 'fast-category-search-editor-for-woocommerce' ) . '</a></p>';
		}
		echo '</div>';
	}
}
