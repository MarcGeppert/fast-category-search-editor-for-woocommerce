<?php
/**
 * Uninstall routine for Fast Category Search & Editor for WooCommerce.
 *
 * Copyright (C) 2026 Marc Geppert (Webdesign Geppert)
 *
 * @package WdgFastCategorySearch
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_transient( 'wdg_fcs_lineage_map_v1' );
