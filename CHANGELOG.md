# Fast Category Search & Editor — Changelog

## 1.2.2 — WordPress.org slug alignment

- Align the plugin folder, main file, text domain and bundled translation filenames with the WordPress.org-generated slug `fast-category-search-editor-for-woocommerce`.
- Rename the GitHub repository to match the WordPress.org slug while preserving its history and internal plugin hooks; verify WordPress 7.2 compatibility.


## 1.2.1 — WordPress.org submission preparation

Prepare WordPress.org submission metadata, correct the contributor account, include the GPL license, and tidy release documentation. Preserve the 1.2.0 feature fixes.

## 1.2.0 — performance, search accuracy & hardening

- Eliminated product-edit N+1 queries by batch-priming category lineages in the product category metabox and replacing per-segment `edit_term` checks in the saved-path table with a single taxonomy-level capability check.
- Improved numeric and multi-segment path search: `#ID` performs exact ID lookup while bare numeric queries match both exact term ID and category name/slug; ancestor path fragments now match strictly against ancestor segments with bounded multi-batch server-side scanning for repeated leaf names.
- Prevented database errors during lineage priming from poisoning the in-memory lineage map.
- Fixed HTML entity double-escaping (`&amp;`) in product category labels and saved-path fallbacks.
- Hardened category delta saving: globally deleted terms in removal deltas are ignored without aborting valid additions, and WooCommerce's automatic `default_product_cat` re-assignment is no longer flagged as a failed removal.
- Tightened request validation, post-type verification, `current_action()` AJAX routing, and PHPCS compliance; added the `wdg_fcs_remove_metabox_ids` filter for suppressing conflicting third-party metaboxes cleanly.
- Improved accessibility and JS performance: moved interactive subcategory buttons into ARIA `grid`/`row`/`gridcell` markup, restored focus to the search field on Escape, standardized browse-button labels, added dedicated timeout/abort feedback in the product picker, and short-circuited trivial DOM mutations.
- Moved `load_plugin_textdomain()` to `init` for WordPress 6.7+ compatibility and removed unused transient/fallback cache code.

## 1.1.0 — clearer paths and navigation

- Added a Tools / Werkzeuge introduction page.
- Added a saved category-path table in the product editor with category-editor links opening in a new tab.
- Added clear saved/pending-assignment notices and graceful handling when a full path cannot be loaded.

The original explicit-save model remains. The path table shows saved primary-hierarchy assignments; it is not an immediate bulk-unlink control.

## 1.0.3 — text-input composition

Separated composition keystrokes from search navigation. The picker waits for committed input and then searches once, avoiding premature selection while a user is composing text.

## 1.0.2 — handle unknown data explicitly

- Stopped assignment saves when the existing assignments could not be read reliably.
- Reported database search failures instead of presenting them as an ordinary empty result.
- Synchronized the displayed parent label after deletion and allowed Escape to dismiss focused results.

The important distinction is between “no categories assigned” and “assignments could not be read.” Only the former is a valid empty state.

## 1.0.1 — reliable selection and saving

- Fixed late responses, stale Enter selection, Escape races, duplicate debounce work and request cancellation/timeouts.
- Improved accessible labels, keyboard behavior, stable ordering and bounded browse pagination.
- Made save/removal failures visible instead of appearing successful.
- Replaced conflicting category pickers cleanly and preserved assignments outside the displayed results.

## 1.0.0 — initial release

Introduced searchable parent/category pickers, path and ID search, level browsing, keyboard navigation and a classic product-category panel. Product saves used explicit additions/removals. Reduced Yoast primary-category preloading and included English and formal German interfaces.
