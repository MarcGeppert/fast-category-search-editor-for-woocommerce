(() => {
  'use strict';

  const cfg = window.wdgFcsParent || {};
  const i18n = cfg.i18n || {};
  const states = new WeakMap();
  let pickerIndex = 0;

  function formatBrowseLabel(text) {
    return (text || '') + ' ▾';
  }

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
    const rows = Array.from(box.querySelectorAll('.wdg-fcs-parent-result-row'));
    const input = box.querySelector('.wdg-fcs-parent-query');
    input.removeAttribute('aria-activedescendant');
    rows.forEach((row) => {
      row.setAttribute('aria-selected', 'false');
      const btn = row.querySelector('.wdg-fcs-parent-result');
      if (btn) {
        btn.classList.remove('is-active');
      }
    });
    if (!rows.length || index < 0) {
      s.activeIndex = -1;
      return;
    }
    const clamped = Math.max(0, Math.min(rows.length - 1, index));
    const activeRow = rows[clamped];
    const activeBtn = activeRow.querySelector('.wdg-fcs-parent-result');
    s.activeIndex = clamped;
    activeRow.setAttribute('aria-selected', 'true');
    if (activeBtn) {
      activeBtn.classList.add('is-active');
    }
    input.setAttribute('aria-activedescendant', activeRow.id);
    activeRow.scrollIntoView({ block: 'nearest' });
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
    const label = formatBrowseLabel(option ? option.text : '');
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
    browse.textContent = formatBrowseLabel(resultButton.textContent);
    clearResults(box);
    box.querySelector('.wdg-fcs-parent-query').focus();
    box.querySelector('.wdg-fcs-parent-message').textContent =
      i18n.selectedNotice || 'Selected. Click Update / Save to apply this assignment.';
  }

  function createResultRow(results, id, text, withSubcategories) {
    const row = document.createElement('span');
    row.className = 'wdg-fcs-parent-result-row';
    row.setAttribute('role', 'row');
    row.setAttribute('aria-selected', 'false');
    row.id = results.id + '-row-' + results.children.length;

    const mainCell = document.createElement('span');
    mainCell.className = 'wdg-fcs-parent-cell-main';
    mainCell.setAttribute('role', 'gridcell');

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'wdg-fcs-parent-result';
    button.textContent = text;
    button.dataset.id = String(id);
    mainCell.append(button);
    row.append(mainCell);

    if (withSubcategories) {
      const navCell = document.createElement('span');
      navCell.className = 'wdg-fcs-parent-cell-nav';
      navCell.setAttribute('role', 'gridcell');

      const nav = document.createElement('button');
      nav.type = 'button';
      nav.className = 'button wdg-fcs-parent-children';
      nav.dataset.id = String(id);
      nav.textContent = i18n.subcategories || 'Subcategories ›';
      nav.setAttribute('aria-label', (i18n.subcatsAria || 'Show subcategories of %s').replace('%s', text));
      navCell.append(nav);
      row.append(navCell);
    }

    return row;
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
        results.append(createResultRow(results, noneOpt.value, noneOpt.text, false));
      }

      json.data.results.forEach((item) => {
        results.append(createResultRow(results, item.id, item.text, true));
      });

      s.next = json.data.next;
      moreButton.hidden = s.next === null;
      message.textContent =
        json.data.message + (s.next !== null ? ' ' + (i18n.moreAvailable || 'More matches are available.') : '');
      const hasRows = results.children.length > 0;
      box.querySelector('.wdg-fcs-parent-browse').setAttribute('aria-expanded', hasRows ? 'true' : 'false');
      queryInput.setAttribute('aria-expanded', hasRows ? 'true' : 'false');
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
      const results = box.querySelector('.wdg-fcs-parent-results');
      const moreButton = box.querySelector('.wdg-fcs-parent-more');
      const hadResults = results.children.length > 0;
      const focusInsideResults =
        results.contains(document.activeElement) || document.activeElement === moreButton;
      clearResults(box);
      if (hadResults || focusInsideResults) {
        box.querySelector('.wdg-fcs-parent-query').focus();
      }
      return;
    }

    if (event.target.matches('.wdg-fcs-parent-query')) {
      const rows = Array.from(box.querySelectorAll('.wdg-fcs-parent-result-row'));
      if (event.key === 'ArrowDown' && rows.length) {
        event.preventDefault();
        setActiveResult(box, s.activeIndex + 1);
      } else if (event.key === 'ArrowUp' && rows.length) {
        event.preventDefault();
        setActiveResult(box, s.activeIndex <= 0 ? rows.length - 1 : s.activeIndex - 1);
      } else if (event.key === 'Enter') {
        event.preventDefault();
        if (s.activeIndex >= 0 && rows[s.activeIndex]) {
          const btn = rows[s.activeIndex].querySelector('.wdg-fcs-parent-result');
          if (btn) {
            selectResult(box, btn);
          }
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
    const synced = new Set();
    for (const record of records) {
      if (!record.addedNodes.length && !record.removedNodes.length) {
        continue;
      }
      const target = record.target;
      if (!target || target.nodeType !== 1) {
        continue;
      }
      const select =
        target.tagName === 'SELECT' && target.classList.contains('wdg-fcs-parent-value')
          ? target
          : target.tagName === 'OPTION' &&
              target.parentElement &&
              target.parentElement.classList.contains('wdg-fcs-parent-value')
            ? target.parentElement
            : null;
      if (select) {
        const picker = select.closest('.wdg-fcs-parent-picker');
        if (picker && !synced.has(picker)) {
          synced.add(picker);
          syncSelectedLabel(picker);
        }
      }
      for (const node of record.addedNodes) {
        if (node.nodeType !== 1) {
          continue;
        }
        if (
          node.classList.contains('wdg-fcs-parent-picker') ||
          (node.childElementCount > 0 && node.querySelector('.wdg-fcs-parent-picker'))
        ) {
          enhance(node);
        }
      }
    }
  }).observe(document.body, { childList: true, subtree: true });
})();
