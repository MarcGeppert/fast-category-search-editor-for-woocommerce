# Fast Category Search & Editor — changes from 1.0.0 to 1.1.0

## 1.0.0 — initial build

Introduced searchable parent/category pickers, path and ID search, level browsing, keyboard navigation and a classic product-category panel. Product saves used explicit additions/removals. The build also reduced Yoast primary-category preloading and included English/German interfaces.

## 1.0.1 — reliable selection and saving

- Fixed late responses, stale Enter selection, Escape races, duplicate debounce work and request cancellation/timeouts.
- Improved accessible labels, keyboard behavior, stable ordering and bounded browse pagination.
- Made save/removal failures visible instead of appearing successful.
- Replaced the known legacy picker cleanly and preserved assignments outside the displayed results.

The picker was reworked around the current input and current request, so a response to an earlier search cannot become the user's next selection.

## 1.0.2 — handle unknown data explicitly

- Stopped assignment saves when the existing assignments could not be read reliably.
- Reported database search failures instead of presenting them as an ordinary empty result.
- Synchronized the displayed parent label after deletion and allowed Escape to dismiss focused results.

The important distinction is between “no categories assigned” and “assignments could not be read.” Only the former is a valid empty state.

## 1.0.3 — text-input composition

Separated composition keystrokes from search navigation. The picker waits for committed input and then searches once, avoiding premature selection while a user is composing text.

## 1.1.0 — clearer paths and navigation

- Added a Tools / Werkzeuge introduction page.
- Added a saved category-path table in the product editor with category-editor links opening in a new tab.
- Added clear saved/pending-assignment notices and graceful handling when a full path cannot be loaded.

The original explicit-save model remains. The new path table shows saved primary-hierarchy assignments; it is not an immediate bulk-unlink control.

## Documentation delivery

The accompanying human guide and this history were added after the 1.1.0 functional release. They do not change executable behavior or require a new runtime version.
