<?php
/**
 * Fast AJAX Product Category Metabox + Yoast SEO Primary Term Preload Fix.
 *
 * Replaces only the classic product category checklist metabox with a lightweight
 * assigned-categories list + AJAX search, saving only explicit add/remove deltas.
 * Also scopes Yoast SEO's primary-term JS localization strictly to categories
 * assigned to the current product instead of loading the entire category tree.
 *
 * Copyright (C) 2026 Marc Geppert (Webdesign Geppert)
 *
 * @package WdgFastCategorySearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WDG_FCS_Product_Metabox {

	/**
	 * Register product editor hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes_product', array( __CLASS__, 'replace_metabox' ), PHP_INT_MAX );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_wdg_fcs_product_category_search', array( __CLASS__, 'ajax_search' ) );
		add_action( 'save_post_product', array( __CLASS__, 'save_metabox' ), 30, 3 );
		add_action( 'admin_init', array( __CLASS__, 'protect_delta_request' ) );
		add_action( 'admin_notices', array( __CLASS__, 'save_notice' ) );
		add_action( 'pre_get_terms', array( __CLASS__, 'limit_yoast_primary_term_preload' ), -1000 );
	}

	/**
	 * Scope Yoast SEO's WPSEO_Primary_Term_Admin::map_taxonomies_for_js() query
	 * to only categories currently assigned to this product.
	 *
	 * Prevents 10–30 second editor stalls and huge inline JS payloads on stores
	 * with thousands of product categories while keeping primary-term saving intact.
	 *
	 * @param WP_Term_Query $query Term query object.
	 */
	public static function limit_yoast_primary_term_preload( $query ) {
		if ( ! $query instanceof WP_Term_Query ) {
			return;
		}
		$vars       = $query->query_vars;
		$target_tax = wdg_fcs_get_taxonomy();

		if ( (array) ( $vars['taxonomy'] ?? array() ) !== array( $target_tax )
			|| ( $vars['fields'] ?? '' ) !== 'id=>name'
			|| ! empty( $vars['object_ids'] ) ) {
			return;
		}

		if ( ! is_admin()
			|| ! doing_action( 'admin_enqueue_scripts' )
			|| wp_doing_ajax()
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| wp_doing_cron() ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base || 'product' !== $screen->post_type ) {
			return;
		}

		global $post, $post_ID;
		$product_id = ( is_object( $post ) && isset( $post->ID ) ) ? (int) $post->ID : (int) ( $post_ID ?? 0 );
		if ( $product_id <= 0 || 'product' !== get_post_type( $product_id ) || ! self::is_allowed( $product_id ) ) {
			return;
		}

		$matched = false;
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Scoped strictly to admin_enqueue_scripts on product edit screen.
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 20 ) as $frame ) {
			if ( ( $frame['class'] ?? '' ) === 'WPSEO_Primary_Term_Admin' && ( $frame['function'] ?? '' ) === 'map_taxonomies_for_js' ) {
				$matched = true;
				break;
			}
		}
		if ( ! $matched ) {
			return;
		}

		$overrides = array(
			'object_ids'             => array( $product_id ),
			'hierarchical'           => false,
			'hide_empty'             => false,
			'pad_counts'             => false,
			'child_of'               => 0,
			'parent'                 => '',
			'update_term_meta_cache' => false,
		);
		foreach ( $overrides as $key => $value ) {
			$query->query_vars[ $key ] = $value;
		}
	}

	/**
	 * Verify current user can edit this product and assign categories.
	 *
	 * @param int $product_id Product post ID.
	 * @return bool
	 */
	public static function is_allowed( $product_id ) {
		$tax = get_taxonomy( wdg_fcs_get_taxonomy() );
		return $tax && current_user_can( 'edit_post', $product_id ) && current_user_can( $tax->cap->assign_terms );
	}

	/**
	 * Swap the default classic `product_catdiv` callback with our fast AJAX picker.
	 *
	 * @param WP_Post $post Product post object.
	 */
	public static function replace_metabox( $post ) {
		if ( ! $post instanceof WP_Post || ! self::is_allowed( $post->ID ) ) {
			return;
		}
		$box_id = wdg_fcs_get_taxonomy() . 'div';
		global $wp_meta_boxes;
		$found = false;

		foreach ( array( 'side', 'normal', 'advanced' ) as $context ) {
			// The legacy picker submits a full tax_input list and conflicts with deltas.
			if ( 'product_cat' === wdg_fcs_get_taxonomy() ) {
				remove_meta_box( 'gwtec_fast_product_catdiv', 'product', $context );
			}
			foreach ( array( 'high', 'core', 'default', 'low' ) as $priority ) {
				if ( ! empty( $wp_meta_boxes['product'][ $context ][ $priority ][ $box_id ] ) ) {
					$wp_meta_boxes['product'][ $context ][ $priority ][ $box_id ]['callback'] = array( __CLASS__, 'render_metabox' );
					$found = true;
				}
			}
		}

		if ( ! $found ) {
			add_meta_box(
				$box_id,
				__( 'Product Categories', 'wdg-fast-category-search' ),
				array( __CLASS__, 'render_metabox' ),
				'product',
				'side',
				'default'
			);
		}
		if ( ! function_exists( 'use_block_editor_for_post' ) || ! use_block_editor_for_post( $post ) ) {
			add_meta_box(
				'wdg_fcs_category_paths',
				__( 'Category paths', 'wdg-fast-category-search' ),
				array( __CLASS__, 'render_paths_metabox' ),
				'product',
				'normal',
				'high'
			);
		}
	}

	/**
	 * Read-only overview of saved assignments. This box never submits taxonomy data.
	 * Category editors open separately so unsaved product changes stay in place.
	 *
	 * @param WP_Post $post Product post object.
	 */
	public static function render_paths_metabox( $post ) {
		if ( ! $post instanceof WP_Post || 'product' !== $post->post_type || ! self::is_allowed( $post->ID ) ) {
			return;
		}
		$tax = wdg_fcs_get_taxonomy();
		global $wpdb;
		$wpdb->last_error = '';
		$terms = wp_get_object_terms( $post->ID, $tax, array( 'orderby' => 'name', 'update_term_meta_cache' => false ) );
		if ( is_wp_error( $terms ) || ! is_array( $terms ) || $wpdb->last_error ) {
			echo '<p>' . esc_html__( 'Saved category paths could not be loaded. Reload the product to try again.', 'wdg-fast-category-search' ) . '</p>';
			return;
		}
		WDG_FCS_Parent_Search::prime_lineages( wp_list_pluck( $terms, 'term_id' ) );
		echo '<div class="wdg-fcs-category-paths" data-product="' . esc_attr( (string) $post->ID ) . '" data-replaces-legacy="' . ( 'product_cat' === $tax ? '1' : '0' ) . '">';
		echo '<p class="description">' . esc_html__( 'Saved assignments. Use Product Categories to add or remove categories, then save the product to refresh this table.', 'wdg-fast-category-search' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Category links open in a new tab so your unsaved product changes stay here.', 'wdg-fast-category-search' ) . '</p>';
		echo '<p class="wdg-fcs-paths-pending" role="status" hidden>' . esc_html__( 'Category changes are pending. This table still shows the saved assignments until you save the product.', 'wdg-fast-category-search' ) . '</p>';
		if ( empty( $terms ) ) {
			echo '<p>' . esc_html__( 'No categories saved yet. Select categories in Product Categories, then save the product.', 'wdg-fast-category-search' ) . '</p>';
		} else {
			echo '<table class="widefat striped wdg-fcs-paths-table"><thead><tr><th scope="col">' . esc_html__( 'Category path', 'wdg-fast-category-search' ) . '</th><th scope="col">' . esc_html__( 'Assigned category', 'wdg-fast-category-search' ) . '</th></tr></thead><tbody>';
			foreach ( $terms as $term ) {
				$path = WDG_FCS_Parent_Search::get_lineage( (int) $term->term_id );
				$complete = (bool) $path;
				if ( ! $path ) {
					$path = array( array( 'id' => (int) $term->term_id, 'name' => $term->name ) );
				}
				echo '<tr><td><ol class="wdg-fcs-path-segments">';
				foreach ( $path as $segment ) {
					$id = (int) $segment['id'];
					$name = (string) $segment['name'];
					echo '<li>';
					if ( current_user_can( 'edit_term', $id ) ) {
						$url = add_query_arg( array( 'taxonomy' => $tax, 'tag_ID' => $id, 'post_type' => 'product' ), admin_url( 'term.php' ) );
						/* translators: %s: category name. */
						$label = sprintf( __( 'Edit category: %s (opens in a new tab)', 'wdg-fast-category-search' ), $name );
						echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr( $label ) . '">' . esc_html( $name ) . '</a>';
					} else {
						echo esc_html( $name );
					}
					echo '</li>';
				}
				echo '</ol>';
				if ( ! $complete ) {
					echo '<span class="description">' . esc_html__( 'Full path unavailable.', 'wdg-fast-category-search' ) . '</span>';
				}
				echo '</td><td><strong>' . esc_html( (string) $term->name ) . '</strong><br><span class="description">#' . esc_html( (string) $term->term_id ) . '</span></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
		// Keep the legacy box if permission or loading prevented the replacement.
		if ( 'product_cat' === $tax ) {
			foreach ( array( 'normal', 'advanced', 'side' ) as $context ) {
				remove_meta_box( 'gwtec_category_paths', 'product', $context );
			}
		}
	}

	/** Ignore a stale full-list control only on an authorized, valid delta form. */
	public static function protect_delta_request() {
		$product_id = isset( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0;
		$nonce = isset( $_POST['wdg_fcs_product_categories_nonce'] ) && is_string( $_POST['wdg_fcs_product_categories_nonce'] )
			? sanitize_text_field( wp_unslash( $_POST['wdg_fcs_product_categories_nonce'] ) ) : '';
		$changes = isset( $_POST['wdg_fcs_category_changes'] ) ? wp_unslash( $_POST['wdg_fcs_category_changes'] ) : null;
		if ( $product_id && 'product' === get_post_type( $product_id ) && self::is_allowed( $product_id )
			&& wp_verify_nonce( $nonce, 'wdg_fcs_product_categories_' . $product_id ) && false !== self::parse_changes( $changes ) ) {
			$tax = wdg_fcs_get_taxonomy();
			if ( isset( $_POST['tax_input'] ) && is_array( $_POST['tax_input'] ) ) {
				unset( $_POST['tax_input'][ $tax ] );
			}
			if ( isset( $_REQUEST['tax_input'] ) && is_array( $_REQUEST['tax_input'] ) ) {
				unset( $_REQUEST['tax_input'][ $tax ] );
			}
		}
	}

	/** Display a user/product-bound error after WordPress redirects from a save. */
	public static function save_notice() {
		$product_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		if ( ! $product_id || ! self::is_allowed( $product_id ) ) {
			return;
		}
		$key = 'wdg_fcs_save_error_' . get_current_user_id() . '_' . $product_id;
		if ( get_transient( $key ) ) {
			delete_transient( $key );
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Category changes could not be saved. Please reload this product and check its categories before retrying.', 'wdg-fast-category-search' ) . '</p></div>';
		}
	}

	/** Record an actionable error without exposing database details. */
	private static function save_error( $product_id ) {
		set_transient( 'wdg_fcs_save_error_' . get_current_user_id() . '_' . $product_id, true, 5 * MINUTE_IN_SECONDS );
		return new WP_Error( 'wdg_fcs_save_failed', __( 'Category changes could not be saved. Please reload this product and check its categories before retrying.', 'wdg-fast-category-search' ) );
	}

	/**
	 * Enqueue product metabox CSS/JS only on product edit screens.
	 */
	public static function enqueue_assets() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base || 'product' !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style(
			'wdg-fcs-product-categories',
			WDG_FCS_URL . 'assets/css/product-categories.css',
			array(),
			WDG_FCS_VERSION
		);
		wp_enqueue_script(
			'wdg-fcs-product-categories',
			WDG_FCS_URL . 'assets/js/product-categories.js',
			array(),
			WDG_FCS_VERSION,
			true
		);
		wp_localize_script(
			'wdg-fcs-product-categories',
			'wdgFcsProduct',
			array(
				'url'   => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'wdg_fcs_product_category_search' ),
				'i18n'  => array(
					'searching'      => __( 'Searching…', 'wdg-fast-category-search' ),
					'failed'         => __( 'Search failed. Please reload the page and try again.', 'wdg-fast-category-search' ),
					'selectedNotice' => __( 'Selected. Click Update to save this change.', 'wdg-fast-category-search' ),
				),
			)
		);
	}

	/**
	 * Render the fast product category assignment metabox.
	 *
	 * @param WP_Post $post Product post object.
	 */
	public static function render_metabox( $post ) {
		if ( ! $post instanceof WP_Post || ! self::is_allowed( $post->ID ) ) {
			return;
		}

		$tax   = wdg_fcs_get_taxonomy();
		$terms = wp_get_object_terms(
			$post->ID,
			$tax,
			array(
				'orderby'                => 'name',
				'update_term_meta_cache' => false,
			)
		);

		echo '<div class="wdg-fcs-product-picker" data-product="' . esc_attr( (string) $post->ID ) . '">';
		wp_nonce_field( 'wdg_fcs_product_categories_' . $post->ID, 'wdg_fcs_product_categories_nonce' );
		echo '<input type="hidden" name="wdg_fcs_category_changes" class="wdg-fcs-category-changes" value="' . esc_attr( '{"add":[],"remove":[]}' ) . '" />';
		echo '<p class="description">' . esc_html__( 'Showing assigned categories only. Changes are saved when you click Update.', 'wdg-fast-category-search' ) . '</p>';
		echo '<div class="wdg-fcs-product-assigned">';

		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$path  = WDG_FCS_Parent_Search::get_lineage( (int) $term->term_id );
				$label = $path ? WDG_FCS_Parent_Search::format_path_label( $path ) : $term->name;
				echo '<label class="wdg-fcs-product-choice">';
				echo '<input type="checkbox" data-id="' . esc_attr( (string) $term->term_id ) . '" checked="checked" /> ';
				echo '<span>' . esc_html( $label . ' [#' . $term->term_id . ']' ) . '</span>';
				echo '</label>';
			}
		} else {
			echo '<p class="description">' . esc_html__( 'Existing category assignments could not be loaded and will remain unchanged.', 'wdg-fast-category-search' ) . '</p>';
		}

		echo '</div>';
		echo '<div class="wdg-fcs-product-search-bar">';
		echo '<input type="search" class="wdg-fcs-product-query" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-label="' . esc_attr__( 'Search product category', 'wdg-fast-category-search' ) . '" placeholder="' . esc_attr__( 'Name, #ID, or Electronics > Audio', 'wdg-fast-category-search' ) . '" autocomplete="off" />';
		echo '<button type="button" class="button wdg-fcs-product-search">' . esc_html__( 'Search', 'wdg-fast-category-search' ) . '</button>';
		echo '</div>';
		echo '<p class="wdg-fcs-product-message" role="status" aria-live="polite"></p>';
		echo '<div class="wdg-fcs-product-results" role="listbox"></div>';
		echo '<button type="button" class="button wdg-fcs-product-more" hidden>' . esc_html__( 'Load more matches', 'wdg-fast-category-search' ) . '</button>';
		echo '<noscript>' . esc_html__( 'JavaScript is required to modify categories; all existing assignments remain preserved.', 'wdg-fast-category-search' ) . '</noscript>';
		echo '</div>';
	}

	/**
	 * AJAX handler: search categories from the product edit metabox.
	 */
	public static function ajax_search() {
		check_ajax_referer( 'wdg_fcs_product_category_search', 'nonce' );
		$product_id = isset( $_POST['product'] ) ? absint( wp_unslash( $_POST['product'] ) ) : 0;
		if ( ! self::is_allowed( $product_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'wdg-fast-category-search' ) ), 403 );
		}

		$raw_q = isset( $_POST['q'] ) ? wp_unslash( $_POST['q'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated & sanitized immediately below.
		if ( ! is_string( $raw_q ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid search query.', 'wdg-fast-category-search' ) ), 400 );
		}

		$offset = isset( $_POST['offset'] ) ? absint( wp_unslash( $_POST['offset'] ) ) : 0;
		$result = WDG_FCS_Parent_Search::find( sanitize_text_field( $raw_q ), $offset, array() );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Validate the JSON add/remove delta payload.
	 *
	 * @param mixed $raw Raw JSON string.
	 * @return array{add:int[],remove:int[]}|false
	 */
	public static function parse_changes( $raw ) {
		if ( ! is_string( $raw ) || strlen( $raw ) > 100000 ) {
			return false;
		}
		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) || ! isset( $decoded['add'], $decoded['remove'] ) || ! is_array( $decoded['add'] ) || ! is_array( $decoded['remove'] ) ) {
			return false;
		}
		foreach ( array( 'add', 'remove' ) as $key ) {
			if ( count( $decoded[ $key ] ) > 5000 ) {
				return false;
			}
			foreach ( $decoded[ $key ] as $id ) {
				if ( ! is_int( $id ) || $id <= 0 ) {
					return false;
				}
			}
			$decoded[ $key ] = array_values( array_unique( $decoded[ $key ] ) );
		}
		if ( ! empty( array_intersect( $decoded['add'], $decoded['remove'] ) ) ) {
			return false;
		}
		return $decoded;
	}

	/**
	 * Persist explicit add/remove category changes on product save without overwriting unseen categories.
	 *
	 * @param int     $product_id Product post ID.
	 * @param WP_Post $post       Product post object.
	 * @param bool    $update     Whether this is an existing post update.
	 */
	public static function save_metabox( $product_id, $post, $update ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $product_id ) || ! self::is_allowed( $product_id ) ) {
			return;
		}
		$nonce = isset( $_POST['wdg_fcs_product_categories_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['wdg_fcs_product_categories_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'wdg_fcs_product_categories_' . $product_id ) ) {
			return;
		}

		$raw_changes = isset( $_POST['wdg_fcs_category_changes'] ) ? wp_unslash( $_POST['wdg_fcs_category_changes'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strictly validated by parse_changes() into positive integers.
		$delta       = self::parse_changes( $raw_changes );
		if ( false === $delta ) {
			return self::save_error( $product_id );
		}

		$tax = wdg_fcs_get_taxonomy();
		foreach ( array_merge( $delta['add'], $delta['remove'] ) as $term_id ) {
			$term = get_term( $term_id, $tax );
			if ( ! $term || is_wp_error( $term ) ) {
				return self::save_error( $product_id );
			}
		}

		if ( empty( $delta['add'] ) && empty( $delta['remove'] ) ) {
			return;
		}
		global $wpdb;
		$wpdb->last_error = '';
		$before = wp_get_object_terms( $product_id, $tax, array( 'fields' => 'ids', 'cache_results' => false ) );
		if ( is_wp_error( $before ) || ! is_array( $before ) || ! empty( $wpdb->last_error ) ) {
			return self::save_error( $product_id );
		}
		$before = array_map( 'intval', $before );
		$failed = false;
		if ( ! empty( $delta['add'] ) ) {
			$added = wp_add_object_terms( $product_id, $delta['add'], $tax );
			$failed = is_wp_error( $added );
		}
		if ( ! $failed && ! empty( $delta['remove'] ) ) {
			$removed = wp_remove_object_terms( $product_id, $delta['remove'], $tax );
			$failed = is_wp_error( $removed );
		}
		$wpdb->last_error = '';
		$after = wp_get_object_terms( $product_id, $tax, array( 'fields' => 'ids', 'cache_results' => false ) );
		$after_known = is_array( $after ) && empty( $wpdb->last_error );
		$failed = $failed || ! $after_known;
		if ( $after_known ) {
			$after = array_map( 'intval', $after );
			$failed = $failed || array_diff( $delta['add'], $after ) || array_intersect( $delta['remove'], $after );
		}
		if ( $failed ) {
			// Compensate only touched assignments, preserving unrelated concurrent edits.
			if ( $after_known ) {
				$touched = array_merge( $delta['add'], $delta['remove'] );
				$restore = array_values( array_diff( array_intersect( $before, $touched ), $after ) );
				$undo = array_values( array_diff( array_intersect( $after, $touched ), $before ) );
				if ( $restore ) {
					wp_add_object_terms( $product_id, $restore, $tax );
				}
				if ( $undo ) {
					wp_remove_object_terms( $product_id, $undo, $tax );
				}
			}
			return self::save_error( $product_id );
		}
		delete_transient( 'wdg_fcs_save_error_' . get_current_user_id() . '_' . $product_id );
	}
}
