(() => {
  'use strict';

  const cfg = window.wdgFcsProduct;
  if (!cfg) {
    return;
  }
  const i18n = cfg.i18n || {};

  // A legacy box may already have rendered before our normal-context box.
  // Remove it only when the successful replacement is present in the page.
  if (document.querySelector('.wdg-fcs-category-paths[data-replaces-legacy="1"]')) {
    const legacy = document.getElementById('gwtec_category_paths');
    if (legacy) legacy.remove();
  }

  document.querySelectorAll('.wdg-fcs-product-picker').forEach((box, pickerIndex) => {
    const assigned = box.querySelector('.wdg-fcs-product-assigned');
    const results = box.querySelector('.wdg-fcs-product-results');
    const field = box.querySelector('.wdg-fcs-category-changes');
    const input = box.querySelector('.wdg-fcs-product-query');
    const message = box.querySelector('.wdg-fcs-product-message');
    const more = box.querySelector('.wdg-fcs-product-more');

    const initial = new Set(
      Array.from(assigned.querySelectorAll('input[data-id]')).map((el) => Number(el.dataset.id))
    );
    const added = new Set();
    const removed = new Set();
    let next = null;
    let seq = 0;
    let query = '';
    let activeIndex = -1;
    let debounceTimer = null;
    let controller = null;
    let composing = false;
    results.id = results.id || 'wdg-fcs-product-results-' + pickerIndex;
    input.setAttribute('aria-controls', results.id);

    function clearResults() {
      ++seq;
      clearTimeout(debounceTimer);
      if (controller) controller.abort();
      results.replaceChildren();
      more.hidden = true;
      activeIndex = -1;
      input.removeAttribute('aria-activedescendant');
      input.setAttribute('aria-expanded', 'false');
    }

    function writeDelta() {
      field.value = JSON.stringify({
        add: Array.from(added),
        remove: Array.from(removed),
      });
      document.querySelectorAll('.wdg-fcs-category-paths').forEach((overview) => {
        if (overview.dataset.product !== box.dataset.product) return;
        const notice = overview.querySelector('.wdg-fcs-paths-pending');
        if (notice) notice.hidden = added.size === 0 && removed.size === 0;
      });
    }

    function setActive(index) {
      const items = Array.from(results.querySelectorAll('.wdg-fcs-product-result'));
      items.forEach((el) => {
        el.classList.remove('is-active');
        el.setAttribute('aria-selected', 'false');
      });
      input.removeAttribute('aria-activedescendant');
      if (!items.length || index < 0) {
        activeIndex = -1;
        return;
      }
      activeIndex = Math.max(0, Math.min(items.length - 1, index));
      items[activeIndex].classList.add('is-active');
      items[activeIndex].setAttribute('aria-selected', 'true');
      input.setAttribute('aria-activedescendant', items[activeIndex].id);
      items[activeIndex].scrollIntoView({ block: 'nearest' });
    }

    assigned.addEventListener('change', (event) => {
      const cb = event.target;
      if (!cb.matches('input[data-id]')) {
        return;
      }
      const id = Number(cb.dataset.id);
      if (initial.has(id)) {
        if (cb.checked) {
          removed.delete(id);
        } else {
          removed.add(id);
        }
      } else if (cb.checked) {
        added.add(id);
      } else {
        added.delete(id);
      }
      writeDelta();
    });

    function choose(row) {
      const id = Number(row.id);
      let cb = assigned.querySelector('input[data-id="' + id + '"]');
      if (!cb) {
        const label = document.createElement('label');
        label.className = 'wdg-fcs-product-choice';
        cb = document.createElement('input');
        cb.type = 'checkbox';
        cb.dataset.id = String(id);
        const text = document.createElement('span');
        text.textContent = row.text;
        label.append(cb, text);
        assigned.append(label);
      }
      cb.checked = true;
      cb.dispatchEvent(new Event('change', { bubbles: true }));
      clearResults();
      input.focus();
      message.textContent = i18n.selectedNotice || 'Selected. Click Update to save this change.';
    }

    async function search(offset) {
      if (composing) return;
      clearTimeout(debounceTimer);
      if (controller) controller.abort();
      const token = ++seq;
      if (!offset) {
        query = input.value.trim();
        results.replaceChildren();
        activeIndex = -1;
        input.removeAttribute('aria-activedescendant');
        input.setAttribute('aria-expanded', 'false');
      }
      more.hidden = true;
      message.textContent = i18n.searching || 'Searching…';
      controller = new AbortController();
      const requestController = controller;
      const timeout = setTimeout(() => requestController.abort(), 20000);

      try {
        const response = await fetch(cfg.url, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
          body: new URLSearchParams({
            action: 'wdg_fcs_product_category_search',
            nonce: cfg.nonce || '',
            product: box.dataset.product || '0',
            q: query,
            offset: String(offset || 0),
          }),
          signal: requestController.signal,
        });
        const payload = await response.json();
        if (token !== seq) {
          return;
        }
        if (!response.ok || !payload.success) {
          throw new Error((payload.data && payload.data.message) || i18n.failed || 'Search failed.');
        }

        payload.data.results.forEach((row) => {
          const button = document.createElement('button');
          button.type = 'button';
          button.className = 'button wdg-fcs-product-result';
          button.setAttribute('role', 'option');
          button.id = results.id + '-option-' + results.children.length;
          button.setAttribute('aria-selected', 'false');
          button.textContent = row.text;
          button.addEventListener('click', () => choose(row));
          results.append(button);
        });

        next = payload.data.next;
        more.hidden = next === null;
        message.textContent = payload.data.message;
        input.setAttribute('aria-expanded', payload.data.results.length ? 'true' : 'false');
      } catch (err) {
        if (token === seq) {
          message.textContent = err.name === 'AbortError'
            ? i18n.failed || 'Search failed. Please reload the page and try again.'
            : err.message || i18n.failed || 'Search failed.';
        }
      } finally {
        clearTimeout(timeout);
      }
    }

    box.querySelector('.wdg-fcs-product-search').addEventListener('click', () => search(0));

    function scheduleInput(event) {
      clearResults();
      if (composing || (event && event.isComposing)) return;
      const val = input.value.trim();
      if (val.length >= 2 || /^#?\d+$/.test(val)) {
        debounceTimer = setTimeout(() => search(0), 320);
      }
    }
    input.addEventListener('compositionstart', () => {
      composing = true;
      clearResults();
    });
    input.addEventListener('compositionend', () => {
      composing = false;
      scheduleInput();
    });
    input.addEventListener('input', scheduleInput);

    box.addEventListener('keydown', (event) => {
      if (composing || event.isComposing || event.keyCode === 229) return;
      if (event.key === 'Escape') {
        const resultHadFocus = results.contains(document.activeElement);
        clearResults();
        if (resultHadFocus) input.focus();
      }
    });

    input.addEventListener('keydown', (event) => {
      if (composing || event.isComposing || event.keyCode === 229) return;
      const items = Array.from(results.querySelectorAll('.wdg-fcs-product-result'));
      if (event.key === 'ArrowDown' && items.length) {
        event.preventDefault();
        setActive(activeIndex + 1);
      } else if (event.key === 'ArrowUp' && items.length) {
        event.preventDefault();
        setActive(activeIndex <= 0 ? items.length - 1 : activeIndex - 1);

      } else if (event.key === 'Enter') {
        event.preventDefault();
        if (activeIndex >= 0 && items[activeIndex]) {
          items[activeIndex].click();
        } else {
          search(0);
        }
      }
    });

    more.addEventListener('click', () => {
      if (next !== null) {
        search(next);
      }
    });
  });
})();
