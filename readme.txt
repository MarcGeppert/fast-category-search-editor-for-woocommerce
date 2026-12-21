=== Fast Category Search & Editor for WooCommerce ===
Contributors: geppert
Tags: woocommerce, categories, performance, admin, search
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Replace slow WooCommerce category dropdowns and product category checklists with fast AJAX full-path search — and stop Yoast SEO category bloat.

== Description ==

On WooCommerce stores with 500 to 25,000+ product categories, editing a category or product in WP-Admin quickly grinds to a halt. WordPress renders every single category inside massive `<select>` dropdowns and checkbox checklists, and Yoast SEO serializes the entire category tree into inline JavaScript on every product edit screen.

**Fast Category Search & Editor for WooCommerce** fixes all three bottlenecks cleanly without altering your database schema:

* **Fast AJAX Parent Category Picker:** Intercepts `wp_dropdown_categories()` before WordPress loads the full tree on `Products → Categories` and category edit screens. Search by category name, `#ID`, or ordered path fragments (`Electronics > Audio > Headphones`), or browse level-by-level.
* **Fast Product Category Metabox (Classic Editor):** Displays only the categories currently assigned to a product (with full readable paths) and lets you add or remove categories via paginated AJAX search. Only explicit add/remove deltas are saved on Update — unseen categories are never wiped.
* **Yoast SEO Primary Term Preload Fix:** Scopes `WPSEO_Primary_Term_Admin::map_taxonomies_for_js()` strictly to categories assigned to the current product instead of loading thousands of terms into page HTML.
* **Term Management Tools Compatible:** Automatically optimizes the bulk "Set Parent" dropdown when Term Management Tools is active.
* **Zero Database Bloat & HPOS Ready:** Stores zero custom tables or options, uses a short-lived transient lineage map for instant path resolution, and declares full WooCommerce High-Performance Order Storage (HPOS) compatibility.
* **Bilingual (English & German):** Ships with complete English and formal German (`Sie`) translations out of the box.

Developed by Marc Geppert at [Webdesign Geppert](https://webdesign-geppert.de/).

== Installation ==

1. Upload the `wdg-fast-category-search` folder to `/wp-content/plugins/` or install directly via **Plugins → Add New**.
2. Activate the plugin (requires WooCommerce).
3. Open **Products → Categories** or edit any product — the fast AJAX search picker is active immediately with zero configuration required.

== Frequently Asked Questions ==

= Does this change my product categories or database structure? =
No. It only optimizes the WP-Admin UI and queries. Deactivating the plugin immediately restores standard WordPress dropdowns and checklists.

= Does it work with the WooCommerce Block Product Editor? =
This plugin optimizes the Classic Product Editor metabox and the standard WP-Admin Category screens (`edit-tags.php` and `term.php`).

= Can developers target a custom hierarchical taxonomy? =
Yes. Use the `wdg_fcs_taxonomy` filter to target another hierarchical taxonomy instead of `product_cat`.

== Changelog ==

= 1.1.0 =
* Add a Tools entry and a saved category-path table in product editing with direct links to category editors and clear pending-change notices.

= 1.0.3 =
* Keep input-method composition separate from category search and selection, while searching once after committed text.

= 1.0.2 =
* Stop category saves when assignment reads fail, report search database errors, synchronize the parent label after deletion, and dismiss focused search results with Escape.

= 1.0.1 =
* Fix stale keyboard selection, request cancellation, pagination, accessibility and category-save error handling; replace the known legacy picker cleanly.

= 1.0.0 =
* Initial public release by Marc Geppert (Webdesign Geppert).
* Fast AJAX parent category picker with `#ID`, path-fragment search, level browsing, and keyboard navigation.
* Fast classic product category metabox saving explicit add/remove deltas.
* Object-scoped Yoast SEO Primary Term preload optimization.
* Complete English and formal German (`de_DE` / `de_DE_formal`) translations.
