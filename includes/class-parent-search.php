<?php
/**
 * Searchable AJAX parent category selector for WooCommerce category screens.
 *
 * Intercepts wp_dropdown_categories() before WordPress loads thousands of terms
 * into memory, and provides paginated full-path search and level browsing.
 *
 * Copyright (C) 2026 Marc Geppert (Webdesign Geppert)
 *
 * @package WdgFastCategorySearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WDG_FCS_Parent_Search {

	/**
	 * In-memory map of term_id => array{name:string,parent:int}|null for O(depth) path resolution.
	 *
	 * @var array<int,array{name:string,parent:int}|null>|null
	 */
	private static $tree_map = null;

	/**
	 * Register WordPress admin and AJAX hooks.
	 */
	public static function init() {
		add_action( 'pre_get_terms', array( __CLASS__, 'limit_dropdown' ), -1000 );
		add_filter( 'terms_pre_query', array( __CLASS__, 'skip_dropdown_query' ), PHP_INT_MAX, 2 );
		add_filter( 'wp_dropdown_cats', array( __CLASS__, 'render' ), 999, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_wdg_fcs_parent_search', array( __CLASS__, 'ajax_handler' ) );
		add_action( 'wp_ajax_wdg_fcs_parent_browse', array( __CLASS__, 'ajax_handler' ) );

		// Invalidate lightweight lineage cache on structural category changes.
		$tax = wdg_fcs_get_taxonomy();
		add_action( "created_{$tax}", array( __CLASS__, 'invalidate_cache' ), 10, 0 );
		add_action( "edited_{$tax}", array( __CLASS__, 'invalidate_cache' ), 10, 0 );
		add_action( "delete_{$tax}", array( __CLASS__, 'invalidate_cache' ), 10, 0 );
	}

	/**
	 * Clear in-memory lineage map.
	 */
	public static function invalidate_cache() {
		self::$tree_map = null;
	}

	/**
	 * Check whether the current user can edit target taxonomy terms.
	 *
	 * @return bool
	 */
	public static function is_allowed() {
		$tax = get_taxonomy( wdg_fcs_get_taxonomy() );
		return $tax && current_user_can( $tax->cap->edit_terms );
	}

	/**
	 * Check whether we are on the category list or category edit screen.
	 *
	 * @return bool
	 */
	public static function is_target_screen() {
		if ( ! is_admin() || ! function_exists( 'get_current_screen' ) || wp_doing_ajax() || ! self::is_allowed() ) {
			return false;
		}
		$screen = get_current_screen();
		return $screen
			&& wdg_fcs_get_taxonomy() === $screen->taxonomy
			&& in_array( $screen->base, array( 'term', 'edit-tags' ), true );
	}

	/**
	 * Detect whether the active WP_Term_Query originated from wp_dropdown_categories()
	 * for the parent selector, without touching category list tables or exports.
	 *
	 * @return array<string,mixed>|false
	 */
	public static function dropdown_context() {
		if ( ! self::is_target_screen() ) {
			return false;
		}
		$target_tax = wdg_fcs_get_taxonomy();
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Scoped strictly to term/edit-tags screens to identify parent dropdown caller.
		foreach ( debug_backtrace( 0, 16 ) as $frame ) {
			if ( ( $frame['function'] ?? '' ) !== 'wp_dropdown_categories' ) {
				continue;
			}
			$args = $frame['args'][0] ?? array();
			if ( is_string( $args ) ) {
				parse_str( $args, $args );
			}
			if ( ! is_array( $args ) || ( $args['taxonomy'] ?? '' ) !== $target_tax || ( $args['name'] ?? '' ) !== 'parent' ) {
				return false;
			}
			return $args;
		}
		return false;
	}

	/**
	 * Prevent WordPress from running an unbounded tree query for the parent dropdown.
	 *
	 * @param WP_Term_Query $query Term query instance.
	 */
	public static function limit_dropdown( $query ) {
		$target_tax = wdg_fcs_get_taxonomy();
		if ( (array) ( $query->query_vars['taxonomy'] ?? array() ) !== array( $target_tax ) || ! self::dropdown_context() ) {
			return;
		}
		$overrides = array(
			'hierarchical'          => false,
			'child_of'              => 0,
			'parent'                => '',
			'exclude_tree'          => '',
			'exclude'               => array(),
			'include'               => array( 2147483647 ),
			'number'                => 1,
			'pad_counts'            => false,
			'hide_empty'            => false,
			'wdg_fcs_skip_dropdown' => true,
		);
		foreach ( $overrides as $key => $value ) {
			$query->query_vars[ $key ] = $value;
		}
	}

	/**
	 * Short-circuit the dropdown term query cleanly before SQL executes.
	 *
	 * @param array<int,WP_Term>|null $terms Pre-query terms.
	 * @param WP_Term_Query           $query Term query instance.
	 * @return array<int,WP_Term>|null
	 */
	public static function skip_dropdown_query( $terms, $query ) {
		if ( ! empty( $query->query_vars['wdg_fcs_skip_dropdown'] ) && self::dropdown_context() ) {
			return array();
		}
		return $terms;
	}

	/**
	 * Batch-prime term_id => {name, parent} for a set of terms and all their ancestors
	 * in O(depth) tiny SQL queries (~3-6 queries total, zero multi-MB transient bloat on 28k+ trees).
	 *
	 * @param int[] $term_ids Seed term IDs.
	 */
	public static function prime_lineages( $term_ids ) {
		if ( null === self::$tree_map ) {
			self::$tree_map = array();
		}
		global $wpdb;
		$tax     = wdg_fcs_get_taxonomy();
		$pending = array_values( array_unique( array_filter( array_map( 'absint', $term_ids ) ) ) );

		for ( $depth = 0; ! empty( $pending ) && $depth < 32; $depth++ ) {
			$need = array();
			foreach ( $pending as $id ) {
				if ( ! array_key_exists( $id, self::$tree_map ) ) {
					$need[] = $id;
				}
			}
			if ( empty( $need ) ) {
				break;
			}
			$next_pending = array();
			foreach ( array_chunk( $need, 200 ) as $chunk ) {
				$marks  = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
				$params = array_merge( array( $tax ), $chunk );
				$wpdb->last_error = '';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- SQL structure uses internal identifiers and generated placeholders only; all data values are supplied to prepare().
						"SELECT t.term_id, t.name, tt.parent
						 FROM {$wpdb->terms} t
						 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id
						 WHERE tt.taxonomy = %s AND t.term_id IN ({$marks})",
						 // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$params
					)
				);
				if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
					return;
				}
				foreach ( $chunk as $cid ) {
					self::$tree_map[ $cid ] = null;
				}
				foreach ( (array) $rows as $row ) {
					$tid                    = (int) $row->term_id;
					$pid                    = (int) $row->parent;
					self::$tree_map[ $tid ] = array(
						'name'   => html_entity_decode( wp_strip_all_tags( (string) $row->name ), ENT_QUOTES, 'UTF-8' ),
						'parent' => $pid,
					);
					if ( $pid > 0 && ! array_key_exists( $pid, self::$tree_map ) ) {
						$next_pending[ $pid ] = $pid;
					}
				}
			}
			$pending = array_values( $next_pending );
		}
	}

	/**
	 * Resolve full lineage array of [ ['id' => int, 'name' => string, 'parent' => int], ... ] from root to term.
	 *
	 * @param int $term_id Term ID.
	 * @return array<int,array{id:int,name:string,parent:int}>|false
	 */
	public static function get_lineage( $term_id ) {
		$id = absint( $term_id );
		if ( $id <= 0 ) {
			return false;
		}
		if ( null === self::$tree_map ) {
			self::$tree_map = array();
		}
		$seen = array();
		$path = array();

		for ( $depth = 0; $id > 0 && $depth < 128; $depth++ ) {
			if ( isset( $seen[ $id ] ) ) {
				return false;
			}
			$seen[ $id ] = true;

			if ( ! array_key_exists( $id, self::$tree_map ) ) {
				self::prime_lineages( array( $id ) );
			}
			$entry = self::$tree_map[ $id ] ?? null;
			if ( ! is_array( $entry ) ) {
				return false;
			}
			$path[] = array(
				'id'     => $id,
				'name'   => $entry['name'],
				'parent' => $entry['parent'],
			);
			$id     = (int) $entry['parent'];
		}

		return $id > 0 ? false : array_reverse( $path );
	}

	/**
	 * Format a lineage array into a readable breadcrumb path string.
	 *
	 * @param array<int,array{id:int,name:string,parent:int}> $rows Lineage rows.
	 * @return string
	 */
	public static function format_path_label( $rows ) {
		return implode(
			' › ',
			array_map(
				static function ( $row ) {
					return $row['name'];
				},
				$rows
			)
		);
	}

	/**
	 * Replace the native parent <select> markup with the fast AJAX picker.
	 *
	 * @param string              $html Original dropdown HTML.
	 * @param array<string,mixed> $args Dropdown arguments.
	 * @return string
	 */
	public static function render( $html, $args ) {
		$target_tax = wdg_fcs_get_taxonomy();
		if ( ! self::is_target_screen() || ( $args['taxonomy'] ?? '' ) !== $target_tax || ( $args['name'] ?? '' ) !== 'parent' ) {
			return $html;
		}

		$selected = (int) ( $args['selected'] ?? 0 );
		$none     = (int) ( $args['option_none_value'] ?? -1 );
		$is_bulk  = false;

		// Detect Term Management Tools bulk "Set Parent" dropdown cleanly.
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Scoped strictly to parent dropdown rendering.
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 16 ) as $frame ) {
			if ( ( $frame['class'] ?? '' ) === 'CNMD\\TMT\\HTML' && ( $frame['function'] ?? '' ) === 'set_parent' ) {
				$is_bulk = true;
				break;
			}
		}

		$field_id = $is_bulk ? 'wdg-fcs-tmt-parent' : ( ! empty( $args['id'] ) ? (string) $args['id'] : 'parent' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen context for excluding current term.
		$current  = $is_bulk ? 0 : ( isset( $_GET['tag_ID'] ) ? absint( wp_unslash( $_GET['tag_ID'] ) ) : 0 );
		$value    = $selected > 0 ? $selected : $none;

		$none_label = __( '— No parent category —', 'wdg-fast-category-search' );
		$label      = $none_label;

		if ( $selected > 0 ) {
			$rows = self::get_lineage( $selected );
			if ( $rows ) {
				$label = self::format_path_label( $rows );
			} else {
				/* translators: %d: category term ID */
				$label = sprintf( __( 'Existing assignment #%d (path unavailable)', 'wdg-fast-category-search' ), $selected );
			}
		}

		$selected_label = $selected > 0 ? $label . ' [#' . $selected . ']' : $none_label;

		$out  = '<span class="wdg-fcs-parent-picker" data-current="' . esc_attr( (string) $current ) . '" data-bulk="' . ( $is_bulk ? '1' : '0' ) . '">';
		$out .= '<select name="' . esc_attr( (string) $args['name'] ) . '" id="' . esc_attr( $field_id ) . '" class="wdg-fcs-parent-value" aria-label="' . esc_attr__( 'Parent Category', 'wdg-fast-category-search' ) . '">';
		$out .= '<option value="' . esc_attr( (string) $none ) . '"' . selected( $value, $none, false ) . '>' . esc_html( $none_label ) . '</option>';
		if ( $selected > 0 ) {
			$out .= '<option value="' . esc_attr( (string) $selected ) . '" selected="selected">' . esc_html( $selected_label ) . '</option>';
		}
		$out .= '</select>';
		$out .= '<button type="button" class="button wdg-fcs-parent-browse" aria-expanded="false">' . esc_html( $selected_label ) . ' ▾</button>';
		$out .= '<span class="wdg-fcs-parent-search-row">';
		$out .= '<input type="search" class="wdg-fcs-parent-query" role="combobox" aria-haspopup="grid" aria-autocomplete="list" aria-expanded="false" aria-label="' . esc_attr__( 'Search parent category', 'wdg-fast-category-search' ) . '" autocomplete="off" placeholder="' . esc_attr__( 'Name, #ID, or Electronics > Audio > Headphones', 'wdg-fast-category-search' ) . '" />';
		$out .= '<button type="button" class="button wdg-fcs-parent-search">' . esc_html__( 'Search', 'wdg-fast-category-search' ) . '</button>';
		$out .= '</span>';
		$out .= '<span class="wdg-fcs-parent-message" role="status" aria-live="polite">' . esc_html__( 'Current selection stays intact until you explicitly choose another category.', 'wdg-fast-category-search' ) . '</span>';
		$out .= '<span class="wdg-fcs-parent-results" role="grid" aria-label="' . esc_attr__( 'Category search results', 'wdg-fast-category-search' ) . '"></span>';
		$out .= '<button type="button" class="button wdg-fcs-parent-more" hidden>' . esc_html__( 'Load more matches', 'wdg-fast-category-search' ) . '</button>';
		$out .= '<noscript>' . esc_html__( 'Enable JavaScript to search categories. Existing parent assignments remain preserved.', 'wdg-fast-category-search' ) . '</noscript>';
		$out .= '</span>';

		return $out;
	}

	/**
	 * Enqueue parent-picker CSS/JS only on target category screens.
	 */
	public static function enqueue_assets() {
		if ( ! self::is_target_screen() ) {
			return;
		}
		wp_enqueue_style(
			'wdg-fcs-parent-search',
			WDG_FCS_URL . 'assets/css/parent-search.css',
			array(),
			WDG_FCS_VERSION
		);
		wp_enqueue_script(
			'wdg-fcs-parent-search',
			WDG_FCS_URL . 'assets/js/parent-search.js',
			array(),
			WDG_FCS_VERSION,
			true
		);
		wp_localize_script(
			'wdg-fcs-parent-search',
			'wdgFcsParent',
			array(
				'url'   => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'wdg_fcs_parent_search' ),
				'i18n'  => array(
					'minChars'       => __( 'Please enter at least two characters or a category ID.', 'wdg-fast-category-search' ),
					'searching'      => __( 'Searching…', 'wdg-fast-category-search' ),
					'failed'         => __( 'Search failed. Please reload the page and try again.', 'wdg-fast-category-search' ),
					'aborted'        => __( 'Search was cancelled or timed out. Your current selection remains unchanged.', 'wdg-fast-category-search' ),
					'subcategories'  => __( 'Subcategories ›', 'wdg-fast-category-search' ),
					/* translators: %s: category full path label */
					'subcatsAria'    => __( 'Show subcategories of %s', 'wdg-fast-category-search' ),
					'moreAvailable'  => __( 'More matches are available.', 'wdg-fast-category-search' ),
					'selectedNotice' => __( 'Selected. Click Update / Save to apply this assignment.', 'wdg-fast-category-search' ),
				),
			)
		);
	}

	/**
	 * Split a hierarchical search query (`Parent > Child`) into normalized fragments.
	 *
	 * @param string $text Raw query text.
	 * @return string[]
	 */
	public static function parse_search_parts( $text ) {
		$text = html_entity_decode( trim( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = (string) preg_replace( '/\s*\[#\d+\]\s*$/u', '', $text );
		$text = (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $text );
		$parts = preg_split( '/\s*[>›]\s*/u', trim( $text ), -1, PREG_SPLIT_NO_EMPTY );
		return is_array( $parts ) ? $parts : array();
	}

	/**
	 * Keep picker queries bounded, including WordPress parent queries that otherwise
	 * ignore number/offset when hierarchical is false. Scope the clause override to
	 * this exact query; third-party sorting must not destabilize its page boundary.
	 *
	 * @param array $args Term query arguments.
	 * @return array|WP_Error
	 */
	private static function paged_terms( $args ) {
		static $query_id = 0;
		$marker = 'wdg-fcs-' . ++$query_id;
		$args['_wdg_fcs_page'] = $marker;
		// Do not allow a failed empty SQL result to populate the term query cache.
		$args['cache_results'] = false;
		$clauses_filter = static function ( $clauses, $taxonomies, $query_args ) use ( $args, $marker ) {
			if ( ( $query_args['_wdg_fcs_page'] ?? '' ) !== $marker ) {
				return $clauses;
			}
			$clauses['limits']  = 'LIMIT ' . (int) $args['offset'] . ',' . (int) $args['number'];
			$clauses['orderby'] = 'name' === $args['orderby'] ? 'ORDER BY t.name ASC, t.term_id' : 'ORDER BY t.term_id';
			$clauses['order']   = 'ASC';
			return $clauses;
		};
		add_filter( 'terms_clauses', $clauses_filter, PHP_INT_MAX, 3 );
		try {
			global $wpdb;
			$wpdb->last_error = '';
			$terms = get_terms( $args );
			if ( ! empty( $wpdb->last_error ) || ( ! is_array( $terms ) && ! is_wp_error( $terms ) ) ) {
				return new WP_Error( 'wdg_fcs_query_failed', __( 'Search failed. Please reload the page and try again.', 'wdg-fast-category-search' ) );
			}
			return $terms;
		} finally {
			remove_filter( 'terms_clauses', $clauses_filter, PHP_INT_MAX );
		}
	}

	/**
	 * Return multibyte-safe string length.
	 *
	 * @param string $value Input string.
	 * @return int
	 */
	private static function str_len( $value ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
	}

	/**
	 * Match ordered ancestor query fragments strictly against ancestor segments (excluding the leaf).
	 *
	 * @param array<int,array{id:int,name:string,parent:int}> $ancestor_rows  Ancestor lineage segments.
	 * @param string[]                                        $ancestor_parts Ordered query fragments.
	 * @return bool
	 */
	private static function matches_ancestors( $ancestor_rows, $ancestor_parts ) {
		if ( empty( $ancestor_parts ) ) {
			return true;
		}
		$seg_count = count( $ancestor_rows );
		if ( $seg_count < count( $ancestor_parts ) ) {
			return false;
		}
		$seg_idx = 0;
		foreach ( $ancestor_parts as $fragment ) {
			$matched = false;
			while ( $seg_idx < $seg_count ) {
				$seg_name = (string) $ancestor_rows[ $seg_idx ]['name'];
				++$seg_idx;
				$at = function_exists( 'mb_stripos' )
					? mb_stripos( $seg_name, $fragment, 0, 'UTF-8' )
					: stripos( $seg_name, $fragment );
				if ( false !== $at ) {
					$matched = true;
					break;
				}
			}
			if ( ! $matched ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Build a single formatted search result if the term passes blocked and ancestor filters.
	 *
	 * @param int      $term_id        Candidate term ID.
	 * @param int[]    $blocked        Excluded term IDs.
	 * @param string[] $ancestor_parts Ordered ancestor query fragments.
	 * @return array{id:int,text:string}|null
	 */
	private static function build_search_match( $term_id, $blocked, $ancestor_parts ) {
		$rows = self::get_lineage( $term_id );
		if ( ! $rows ) {
			return null;
		}
		if ( ! empty( $blocked ) ) {
			$ids = array_map(
				static function ( $row ) {
					return (int) $row['id'];
				},
				$rows
			);
			if ( array_intersect( $blocked, $ids ) ) {
				return null;
			}
		}
		if ( ! empty( $ancestor_parts ) ) {
			$ancestor_rows = array_slice( $rows, 0, -1 );
			if ( ! self::matches_ancestors( $ancestor_rows, $ancestor_parts ) ) {
				return null;
			}
		}

		return array(
			'id'   => $term_id,
			'text' => self::format_path_label( $rows ) . ' [#' . $term_id . ']',
		);
	}

	/**
	 * Search categories by name, #ID, numeric ID/name, or ordered path fragments with bounded pagination.
	 *
	 * @param string $text    Search query.
	 * @param int    $offset  Pagination offset.
	 * @param int[]  $blocked Excluded term IDs (and their subtrees).
	 * @return array<string,mixed>|WP_Error
	 */
	public static function find( $text, $offset, $blocked ) {
		$text   = trim( $text );
		$offset = max( 0, min( 100000, (int) $offset ) );

		if ( self::str_len( $text ) > 250 ) {
			return new WP_Error( 'length', __( 'Please shorten your search query to 250 characters or fewer.', 'wdg-fast-category-search' ) );
		}

		$parts          = self::parse_search_parts( $text );
		$needle         = $parts ? (string) end( $parts ) : '';
		$ancestor_parts = count( $parts ) > 1 ? array_slice( $parts, 0, -1 ) : array();

		if ( self::str_len( $needle ) < 2 && ! preg_match( '/^#?\d+$/', $needle ) ) {
			return array(
				'results' => array(),
				'next'    => null,
				'message' => __( 'Please enter at least two characters or a category ID.', 'wdg-fast-category-search' ),
			);
		}

		$base_args = array(
			'taxonomy'               => wdg_fcs_get_taxonomy(),
			'hide_empty'             => false,
			'hierarchical'           => false,
			'orderby'                => 'term_id',
			'order'                  => 'ASC',
			'update_term_meta_cache' => false,
		);

		$results = array();

		// Explicit #123 performs an ID-only lookup.
		if ( preg_match( '/^#(\d+)$/', $needle, $id_matches ) ) {
			$explicit_id = (int) $id_matches[1];
			if ( $explicit_id > 0 && 0 === $offset ) {
				$id_args            = $base_args;
				$id_args['include'] = array( $explicit_id );
				$id_args['number']  = 1;
				$id_args['offset']  = 0;
				$id_terms           = self::paged_terms( $id_args );
				if ( is_wp_error( $id_terms ) ) {
					return $id_terms;
				}
				if ( ! empty( $id_terms ) ) {
					self::prime_lineages( array( $explicit_id ) );
					$match = self::build_search_match( $explicit_id, $blocked, $ancestor_parts );
					if ( null !== $match ) {
						$results[] = $match;
					}
				}
			}

			return array(
				'results' => $results,
				'next'    => null,
				'message' => ! empty( $results )
					? __( 'Select a match; changes are saved only when you click Update.', 'wdg-fast-category-search' )
					: __( 'No matching categories found in this range.', 'wdg-fast-category-search' ),
			);
		}

		// Bare digits match BOTH exact term ID (prepended on page 1) and category name/slug search.
		$exact_id = 0;
		if ( preg_match( '/^(\d+)$/', $needle, $bare_matches ) ) {
			$exact_id = (int) $bare_matches[1];
			if ( $exact_id > 0 && 0 === $offset ) {
				$id_args            = $base_args;
				$id_args['include'] = array( $exact_id );
				$id_args['number']  = 1;
				$id_args['offset']  = 0;
				$id_terms           = self::paged_terms( $id_args );
				if ( is_wp_error( $id_terms ) ) {
					return $id_terms;
				}
				if ( ! empty( $id_terms ) ) {
					self::prime_lineages( array( $exact_id ) );
					$match = self::build_search_match( $exact_id, $blocked, $ancestor_parts );
					if ( null !== $match ) {
						$results[] = $match;
					}
				}
			}
		}

		$search_args           = $base_args;
		$search_args['search'] = $needle;
		$batch_size            = 100;
		$max_batches           = 10;
		$limit                 = 20;
		$current_offset        = $offset;
		$has_more              = false;

		for ( $batch = 0; $batch < $max_batches && count( $results ) < $limit; $batch++ ) {
			$search_args['offset'] = $current_offset;
			$search_args['number'] = $batch_size + 1;

			$terms = self::paged_terms( $search_args );
			if ( is_wp_error( $terms ) ) {
				return $terms;
			}

			$batch_has_more = count( $terms ) > $batch_size;
			$candidates     = array_slice( $terms, 0, $batch_size );
			if ( empty( $candidates ) ) {
				$has_more = false;
				break;
			}

			self::prime_lineages(
				array_map(
					static function ( $t ) {
						return (int) $t->term_id;
					},
					$candidates
				)
			);

			$scanned = 0;
			foreach ( $candidates as $term ) {
				++$scanned;
				$tid = (int) $term->term_id;
				if ( $exact_id > 0 && $tid === $exact_id ) {
					continue;
				}
				$match = self::build_search_match( $tid, $blocked, $ancestor_parts );
				if ( null === $match ) {
					continue;
				}
				$results[] = $match;
				if ( count( $results ) >= $limit ) {
					break;
				}
			}

			$current_offset += $scanned;
			$has_more        = $batch_has_more || ( $scanned < count( $candidates ) );
			if ( ! $has_more || $current_offset >= 100000 ) {
				break;
			}
		}

		return array(
			'results' => $results,
			'next'    => ( $has_more && $current_offset < 100000 ) ? $current_offset : null,
			'message' => ! empty( $results )
				? __( 'Select a match; changes are saved only when you click Update.', 'wdg-fast-category-search' )
				: __( 'No matching categories found in this range.', 'wdg-fast-category-search' ),
		);
	}

	/**
	 * Browse siblings or direct children of an anchor category without loading the full tree.
	 *
	 * @param int   $anchor   Anchor category ID (0 = top level).
	 * @param bool  $children Whether to browse children of $anchor (true) or siblings (false).
	 * @param int   $offset   Pagination offset.
	 * @param int[] $blocked  Excluded term IDs.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function browse( $anchor, $children, $offset, $blocked ) {
		$anchor = absint( $anchor );
		$offset = max( 0, min( 100000, (int) $offset ) );

		$rows = $anchor ? self::get_lineage( $anchor ) : array();
		if ( $anchor && ! $rows ) {
			return new WP_Error( 'missing', __( 'This category no longer exists. Please search again.', 'wdg-fast-category-search' ) );
		}

		$parent = $children ? $anchor : ( $anchor ? (int) end( $rows )['parent'] : 0 );
		$terms  = self::paged_terms(
			array(
				'taxonomy'               => wdg_fcs_get_taxonomy(),
				'hide_empty'             => false,
				'hierarchical'           => false,
				'parent'                 => $parent,
				'number'                 => 51,
				'offset'                 => $offset,
				'orderby'                => 'name',
				'order'                  => 'ASC',
				'update_term_meta_cache' => false,
			)
		);
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		$result = array();
		$seen   = array();

		if ( 0 === $offset && ! empty( $rows ) ) {
			foreach ( $rows as $row ) {
				$path = self::get_lineage( (int) $row['id'] );
				if ( ! $path ) {
					continue;
				}
				$ids = array_map(
					static function ( $r ) {
						return (int) $r['id'];
					},
					$path
				);
				if ( ! empty( $blocked ) && array_intersect( $blocked, $ids ) ) {
					continue;
				}
				$seen[ (int) $row['id'] ] = true;
				$result[]                 = array(
					'id'    => (int) $row['id'],
					'text'  => self::format_path_label( $path ) . ' [#' . $row['id'] . ']',
					'group' => __( 'Path', 'wdg-fast-category-search' ),
				);
			}
		}

		$scanned   = 0;
		$level_set = array_slice( $terms, 0, 50 );
		self::prime_lineages(
			array_map(
				static function ( $t ) {
					return (int) $t->term_id;
				},
				$level_set
			)
		);
		foreach ( $level_set as $term ) {
			++$scanned;
			if ( isset( $seen[ (int) $term->term_id ] ) ) {
				continue;
			}
			$path = self::get_lineage( (int) $term->term_id );
			if ( ! $path ) {
				continue;
			}
			$ids = array_map(
				static function ( $r ) {
					return (int) $r['id'];
				},
				$path
			);
			if ( ! empty( $blocked ) && array_intersect( $blocked, $ids ) ) {
				continue;
			}
			$result[] = array(
				'id'    => (int) $term->term_id,
				'text'  => self::format_path_label( $path ) . ' [#' . $term->term_id . ']',
				'group' => $children
					? __( 'Subcategories', 'wdg-fast-category-search' )
					: __( 'Same level', 'wdg-fast-category-search' ),
			);
		}

		return array(
			'results' => $result,
			'next'    => count( $terms ) > $scanned ? $offset + $scanned : null,
			'message' => __( 'Path and categories at this level. Selection only changes when you click a category name.', 'wdg-fast-category-search' ),
		);
	}

	/**
	 * AJAX handler for parent category search and level browsing.
	 */
	public static function ajax_handler() {
		if ( ! self::is_allowed() ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'wdg-fast-category-search' ) ), 403 );
		}
		check_ajax_referer( 'wdg_fcs_parent_search', 'nonce' );

		$raw_q = isset( $_POST['q'] ) ? wp_unslash( $_POST['q'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated & sanitized immediately below.
		if ( ! is_string( $raw_q ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid search query.', 'wdg-fast-category-search' ) ), 400 );
		}

		$raw_exclude = isset( $_POST['exclude'] ) ? (array) wp_unslash( $_POST['exclude'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Mapped through absint immediately below.
		$blocked     = array_values( array_filter( array_map( 'absint', array_slice( $raw_exclude, 0, 250 ) ) ) );
		$offset      = isset( $_POST['offset'] ) ? absint( wp_unslash( $_POST['offset'] ) ) : 0;

		if ( 'wp_ajax_wdg_fcs_parent_browse' === current_action() ) {
			$anchor   = isset( $_POST['anchor'] ) ? absint( wp_unslash( $_POST['anchor'] ) ) : 0;
			$children = ! empty( $_POST['children'] );
			$result   = self::browse( $anchor, $children, $offset, $blocked );
		} else {
			$result = self::find( sanitize_text_field( $raw_q ), $offset, $blocked );
		}

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( $result );
	}
}
