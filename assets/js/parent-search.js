(() => {
  'use strict';

  const cfg = window.wdgFcsParent || {};
  const i18n = cfg.i18n || {};
  const states = new WeakMap();
  let pickerIndex = 0;

  function getState(box) {
    if (!states.has(box)) {
      const results = box.querySelector('.wdg-fcs-parent-results');
      results.id = results.id || 'wdg-fcs-parent-results-' + (++pickerIndex);
      box.querySelector('.wdg-fcs-parent-query').setAttribute('aria-controls', results.id);
      states.set(box, {
        seq: 0,
        next: null,
        controller: null,
        timer: null,
        mode: 'search',
        anchor: 0,
        children: false,
        activeIndex: -1,
        composing: false,
      });
    }
    return states.get(box);
  }

  function setActiveResult(box, index) {
    const s = getState(box);
    const items = Array.from(box.querySelectorAll('.wdg-fcs-parent-result'));
    const input = box.querySelector('.wdg-fcs-parent-query');
    input.removeAttribute('aria-activedescendant');
    items.forEach((el) => {
      el.classList.remove('is-active');
      el.setAttribute('aria-selected', 'false');
    });
    if (!items.length || index < 0) {
      s.activeIndex = -1;
      return;
    }
    const clamped = Math.max(0, Math.min(items.length - 1, index));
    s.activeIndex = clamped;
    items[clamped].classList.add('is-active');
    items[clamped].setAttribute('aria-selected', 'true');
    input.setAttribute('aria-activedescendant', items[clamped].id);
    items[clamped].scrollIntoView({ block: 'nearest' });
  }

  function clearResults(box) {
    const s = getState(box);
    ++s.seq;
    if (s.controller) {
      s.controller.abort();
    }
    clearTimeout(s.timer);
    s.activeIndex = -1;
    box.querySelector('.wdg-fcs-parent-results').replaceChildren();
    box.querySelector('.wdg-fcs-parent-more').hidden = true;
    box.querySelector('.wdg-fcs-parent-browse').setAttribute('aria-expanded', 'false');
    box.querySelector('.wdg-fcs-parent-query').setAttribute('aria-expanded', 'false');
    box.querySelector('.wdg-fcs-parent-query').removeAttribute('aria-activedescendant');
  }

  function syncSelectedLabel(box) {
    const select = box.querySelector('.wdg-fcs-parent-value');
    const option = select.options[select.selectedIndex];
    const label = (option ? option.text : '') + ' ▾';
    const browse = box.querySelector('.wdg-fcs-parent-browse');
    if (browse.textContent !== label) {
      browse.textContent = label;
      clearResults(box);
      box.querySelector('.wdg-fcs-parent-message').textContent = '';
    }
  }

  function selectResult(box, resultButton) {
    const select = box.querySelector('.wdg-fcs-parent-value');
    while (select.options.length > 1) {
      select.remove(1);
    }
    if (Number(resultButton.dataset.id) > 0) {
      select.add(new Option(resultButton.textContent, resultButton.dataset.id, true, true));
    } else {
      select.selectedIndex = 0;
    }
    select.dispatchEvent(new Event('change', { bubbles: true }));

    const browse = box.querySelector('.wdg-fcs-parent-browse');
    browse.textContent = resultButton.textContent + ' ▾';
    clearResults(box);
    box.querySelector('.wdg-fcs-parent-query').focus();
    box.querySelector('.wdg-fcs-parent-message').textContent =
      i18n.selectedNotice || 'Selected. Click Update / Save to apply this assignment.';
  }

  async function runSearch(box, more = false) {
    const s = getState(box);
    if (s.composing) return;
    const queryInput = box.querySelector('.wdg-fcs-parent-query');
    const query = queryInput.value.trim();
    clearTimeout(s.timer);
    if (s.controller) {
      s.controller.abort();
    }
    const seq = ++s.seq;
    const message = box.querySelector('.wdg-fcs-parent-message');
    const results = box.querySelector('.wdg-fcs-parent-results');
    const moreButton = box.querySelector('.wdg-fcs-parent-more');
    const offset = more ? s.next : 0;

    if (!more) {
      results.replaceChildren();
      s.activeIndex = -1;
      queryInput.removeAttribute('aria-activedescendant');
      queryInput.setAttribute('aria-expanded', 'false');
    }
    moreButton.hidden = true;

    if (s.mode === 'search' && query.length < 2 && !/^#?\d+$/.test(query)) {
      message.textContent = i18n.minChars || 'Please enter at least two characters or a category ID.';
      return;
    }

    const body = new URLSearchParams({
      action: s.mode === 'browse' ? 'wdg_fcs_parent_browse' : 'wdg_fcs_parent_search',
      nonce: cfg.nonce || '',
      q: query,
      offset: String(offset || 0),
      anchor: String(s.anchor),
      children: s.children ? '1' : '',
    });

    if (Number(box.dataset.current)) {
      body.append('exclude[]', box.dataset.current);
    }
    if (box.dataset.bulk === '1') {
      document.querySelectorAll('#the-list input[name="delete_tags[]"]:checked').forEach((el) => {
        body.append('exclude[]', el.value);
      });
    }

    s.controller = new AbortController();
    const timeout = setTimeout(() => {
      if (s.controller && s.seq === seq) {
        s.controller.abort();
      }
    }, 20000);

    message.textContent = i18n.searching || 'Searching…';

    try {
      const response = await fetch(cfg.url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
        body,
        signal: s.controller.signal,
      });
      const json = await response.json();
      if (s.seq !== seq) {
        return;
      }
      if (!response.ok || !json.success) {
        throw new Error((json.data && json.data.message) || i18n.failed || 'Search failed.');
      }

      if (!more && s.mode === 'browse') {
        const noneOpt = box.querySelector('.wdg-fcs-parent-value').options[0];
        const noneBtn = document.createElement('button');
        noneBtn.type = 'button';
        noneBtn.className = 'wdg-fcs-parent-result';
        noneBtn.setAttribute('role', 'option');
        noneBtn.id = results.id + '-option-0';
        noneBtn.setAttribute('aria-selected', 'false');
        noneBtn.textContent = noneOpt.text;
        noneBtn.dataset.id = noneOpt.value;
        results.append(noneBtn);
      }

      json.data.results.forEach((item) => {
        const row = document.createElement('span');
        row.className = 'wdg-fcs-parent-result-row';

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'wdg-fcs-parent-result';
        button.setAttribute('role', 'option');
        button.id = results.id + '-option-' + results.children.length;
        button.setAttribute('aria-selected', 'false');
        button.textContent = item.text;
        button.dataset.id = String(item.id);
        row.append(button);

        const nav = document.createElement('button');
        nav.type = 'button';
        nav.className = 'button wdg-fcs-parent-children';
        nav.dataset.id = String(item.id);
        nav.textContent = i18n.subcategories || 'Subcategories ›';
        nav.setAttribute('aria-label', (i18n.subcatsAria || 'Show subcategories of %s').replace('%s', item.text));
        row.append(nav);

        results.append(row);
      });

      s.next = json.data.next;
      moreButton.hidden = s.next === null;
      message.textContent =
        json.data.message + (s.next !== null ? ' ' + (i18n.moreAvailable || 'More matches are available.') : '');
      box.querySelector('.wdg-fcs-parent-browse').setAttribute('aria-expanded', 'true');
      queryInput.setAttribute('aria-expanded', 'true');
    } catch (error) {
      if (s.seq === seq) {
        message.textContent =
          error.name === 'AbortError'
            ? i18n.aborted || 'Search was cancelled or timed out.'
            : error.message;
      }
    } finally {
      clearTimeout(timeout);
    }
  }

  function scheduleInput(input, isComposing = false) {
    const box = input.closest('.wdg-fcs-parent-picker');
    const s = getState(box);
    clearResults(box);
    if (s.composing || isComposing) return;
    s.mode = 'search';
    s.timer = setTimeout(() => runSearch(box), 320);
  }

  document.addEventListener('compositionstart', (event) => {
    if (!event.target.matches('.wdg-fcs-parent-query')) return;
    const box = event.target.closest('.wdg-fcs-parent-picker');
    getState(box).composing = true;
    clearResults(box);
  });
  document.addEventListener('compositionend', (event) => {
    if (!event.target.matches('.wdg-fcs-parent-query')) return;
    getState(event.target.closest('.wdg-fcs-parent-picker')).composing = false;
    scheduleInput(event.target);
  });
  document.addEventListener('input', (event) => {
    if (event.target.matches('.wdg-fcs-parent-query')) {
      scheduleInput(event.target, event.isComposing);
    }
  });

  document.addEventListener('change', (event) => {
    if (event.target.matches('.wdg-fcs-parent-value')) {
      syncSelectedLabel(event.target.closest('.wdg-fcs-parent-picker'));
    }
  });

  document.addEventListener('keydown', (event) => {
    const box = event.target.closest('.wdg-fcs-parent-picker');
    if (!box) {
      return;
    }
    const s = getState(box);
    if (s.composing || event.isComposing || event.keyCode === 229) return;

    if (event.key === 'Escape') {
      clearResults(box);
      return;
    }

    if (event.target.matches('.wdg-fcs-parent-query')) {
      const items = Array.from(box.querySelectorAll('.wdg-fcs-parent-result'));
      if (event.key === 'ArrowDown' && items.length) {
        event.preventDefault();
        setActiveResult(box, s.activeIndex + 1);
      } else if (event.key === 'ArrowUp' && items.length) {
        event.preventDefault();
        setActiveResult(box, s.activeIndex <= 0 ? items.length - 1 : s.activeIndex - 1);
      } else if (event.key === 'Enter') {
        event.preventDefault();
        if (s.activeIndex >= 0 && items[s.activeIndex]) {
          selectResult(box, items[s.activeIndex]);
        } else {
          s.mode = 'search';
          runSearch(box);
        }
      }
    }
  });

  document.addEventListener('click', (event) => {
    const box = event.target.closest('.wdg-fcs-parent-picker');
    if (!box) {
      return;
    }
    if (event.target.closest('.wdg-fcs-parent-search')) {
      getState(box).mode = 'search';
      runSearch(box);
      return;
    }
    if (event.target.closest('.wdg-fcs-parent-browse')) {
      const s = getState(box);
      s.mode = 'browse';
      s.anchor = Math.max(0, Number(box.querySelector('.wdg-fcs-parent-value').value));
      s.children = false;
      runSearch(box);
      return;
    }
    const nav = event.target.closest('.wdg-fcs-parent-children');
    if (nav) {
      const s = getState(box);
      s.mode = 'browse';
      s.anchor = Number(nav.dataset.id);
      s.children = true;
      runSearch(box);
      return;
    }
    if (event.target.closest('.wdg-fcs-parent-more')) {
      runSearch(box, true);
      return;
    }
    const result = event.target.closest('.wdg-fcs-parent-result');
    if (result) {
      selectResult(box, result);
    }
  });

  function enhance(root) {
    if (root.matches && root.matches('.wdg-fcs-parent-picker')) {
      getState(root);
      root.classList.add('wdg-fcs-ready');
    }
    if (root.querySelectorAll) {
      root.querySelectorAll('.wdg-fcs-parent-picker').forEach((box) => {
        getState(box);
        box.classList.add('wdg-fcs-ready');
      });
    }
  }

  enhance(document);
  new MutationObserver((records) => {
    records.forEach((record) => {
      const target = record.target.nodeType === 1 ? record.target : record.target.parentElement;
      const select = target && target.closest('.wdg-fcs-parent-value');
      if (select) {
        syncSelectedLabel(select.closest('.wdg-fcs-parent-picker'));
      }
      record.addedNodes.forEach((node) => {
        if (node.nodeType === 1) {
          enhance(node);
        }
      });
    });
  }).observe(document.body, { childList: true, subtree: true });
})();
