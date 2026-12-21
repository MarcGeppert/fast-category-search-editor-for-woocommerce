# Fast Category Search & Editor for WooCommerce

**Version 1.2.0 · Webdesign Geppert**

## What is this plugin?

A faster way to choose product categories inside WordPress administration. It replaces long category dropdowns and checklists with a search field and readable category paths.

Its job is everyday editing: finding the right category and assigning it to the right product, even when the shop has thousands of similarly named categories.

## Who is this for?

- Shop owners and catalogue teams working with large or deeply nested category trees.
- Agencies maintaining WooCommerce stores where opening a product or choosing a parent category feels slow.
- Editors who need to distinguish categories with the same name in different branches.

It targets the classic WooCommerce product editor and standard WordPress category screens. The newer block product editor is outside this interface's scope.

## What does it do?

- Searches categories by name, ID or ordered fragments of a path. You can also browse one level at a time.
- Replaces the parent-category dropdown in category editing with an on-demand picker.
- Shows a product's assigned categories and lets you add or remove assignments. Changes take effect when the product is saved.
- Saves explicit additions and removals, so categories that were not displayed are not accidentally discarded.
- Shows a separate table of saved category paths. Each path segment links to its category editor in a new tab; pending assignment changes are clearly marked.
- Reduces the category data loaded by the supported Yoast primary-category integration and optimizes the supported Term Management Tools parent dropdown.
- Supports keyboard selection, Escape dismissal and text-input composition without selecting stale search results.

## What benefits does it bring exactly?

| Everyday problem | Practical benefit |
|---|---|
| A dropdown contains thousands of categories. | Search requests load relevant results instead of rendering the whole list first. |
| Several branches contain a category named “Accessories.” | Full paths help the editor choose the intended branch. |
| An editor only sees part of a product's assignments. | Explicit add/remove handling preserves unseen assignments. |
| The editor needs to inspect a parent category. | A direct link opens its editor without losing the open product page. |

For example, searching `Electronics > Audio` is more useful than scrolling through every “Audio” entry in a large retail catalogue.

## Where do I use it?

Find its introduction under **Tools / Werkzeuge → Fast Category Search**. The actual controls appear under **Products / Produkte → Categories / Kategorien** and in the classic product editor. There are no separate settings to configure.

The saved-path table reflects the native primary-parent hierarchy. It does not enumerate additional secondary paths created by third-party multi-parent extensions. This plugin improves editing; it does not add storefront live search or reorganize the catalogue automatically.

**Requirements:** WordPress 6.2+, PHP 7.4+ and WooCommerce. English and formal German interfaces are included.


## Release and support

Version 1.2.1 is based on the 1.2.0 feature release, with WordPress.org submission preparation.

[Report an issue](https://github.com/MarcGeppert/wdg-fast-category-search/issues). Do not post passwords or customer data.

Licensed under GPL-2.0-or-later; see [LICENSE](LICENSE). WordPress.org contributor: [geppert](https://profiles.wordpress.org/geppert/).
