# Fast Category Search & Editor for WooCommerce

Read the [plain-language plugin guide](PLUGIN-GUIDE.md) and [version history](CHANGELOG.md).

**Author:** Marc Geppert — [Webdesign Geppert](https://webdesign-geppert.de/)  
**License:** GPL-2.0-or-later  
**Requires:** WordPress 6.2+, PHP 7.4+, WooCommerce

Replaces unbounded WooCommerce category parent `<select>` dropdowns and classic product category checkbox checklists with fast AJAX full-path search (`Name`, `#ID`, `Parent > Child`), and scopes Yoast SEO's primary-term JS preload strictly to categories assigned to the active product.

## Highlights

- **Zero full-tree queries** on `edit-tags.php` and `term.php` parent dropdowns (including Term Management Tools bulk parent assignment).
- **Delta-only product category saving** on the classic product edit screen — unseen categories can never be accidentally overwritten.
- **Yoast SEO Primary Term speedup** — eliminates multi-second stalls on stores with thousands of categories.
- **Keyboard accessible** (`ArrowUp`, `ArrowDown`, `Enter`, `Escape`) with zero external JS dependencies.
- **HPOS compatible** and fully internationalized (**English** + **German formal `Sie`**).

## Developer Hook

```php
add_filter( 'wdg_fcs_taxonomy', static function () {
    return 'product_cat';
} );
```


## 1.1.0

Add a Tools entry and a saved category-path table in product editing with direct links to category editors and clear pending-change notices.

## Download and installation

Download the plugin ZIP from [GitHub Releases](https://github.com/MarcGeppert/wdg-fast-category-search/releases). In WordPress, open **Plugins → Add New → Upload Plugin**, select the ZIP, install it, and activate it. See [the plugin guide](PLUGIN-GUIDE.md) for requirements and use.

## Support and publishing status

Report reproducible problems or feature requests through [GitHub Issues](https://github.com/MarcGeppert/wdg-fast-category-search/issues). Include your WordPress, PHP, WooCommerce (if applicable), and plugin versions. Do not include passwords, access tokens, or customer data.

WordPress.org author: [geppert](https://profiles.wordpress.org/geppert/). This repository does not imply WordPress.org directory approval. GitHub releases alone do not enable automatic updates in WordPress.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE) for the GNU GPL version 2 text; the plugin may be used under version 2 or any later version.
