document.querySelectorAll('[data-record-list]').forEach((form) => {
  const all = form.querySelector('[data-select-all]');
  const count = form.querySelector('[data-selected-count]');
  const actions = form.querySelectorAll('[data-record-action]');
  const targets = () => [...form.querySelectorAll('input[name="records[]"]')];
  const sync = () => {
    const boxes = targets();
    const selected = boxes.filter((item) => item.checked).length;
    all.closest('[data-select-control]').hidden = boxes.length === 0;
    all.checked = boxes.length > 0 && selected === boxes.length;
    all.indeterminate = selected > 0 && !all.checked;
    count.textContent = selected ? '已选 ' + selected + ' 条' : '';
    actions.forEach((button) => { button.disabled = selected === 0; });
  };
  form.addEventListener('change', (event) => {
    if (event.target === all) targets().forEach((item) => { item.checked = all.checked; });
    if (event.target === all || event.target.name === 'records[]') sync();
  });
  form.addEventListener('record-change', sync);
  sync();
});

document.addEventListener('change', (event) => {
  const pageSize = event.target.closest('[data-page-size] select');
  if (pageSize) pageSize.form.requestSubmit();
});

function enableCopy(root) {
  if (navigator.clipboard) root?.querySelectorAll('[data-record-copy]').forEach((button) => { button.hidden = false; });
}

document.querySelectorAll('form[data-live-search]').forEach((form) => {
  const mode = form.dataset.liveSearch;
  const input = form.querySelector('input[type="search"]');
  if (!input) return;

  const delay = mode === 'zones' ? 180 : 420;
  let timer = 0;
  let composing = false;
  let pending = null;

  const buildUrl = () => {
    const url = new URL(form.action);
    const params = new URLSearchParams();
    for (const [key, raw] of new FormData(form)) {
      const value = String(raw);
      if (value.trim() !== '' || key === 'r' || key === 'id' || key === 'browse') {
        params.append(key, value);
      }
    }
    url.search = params.toString();
    return url;
  };

  let lastQuery = buildUrl().searchParams.toString();

  const busyTarget = () => mode === 'records'
    ? document.querySelector('.records-panel')
    : document.querySelector(`[data-live-region="${mode}"]`);

  const applyResponse = (doc) => {
    if (mode === 'records') {
      const total = document.querySelector('[data-record-total]');
      const nextTotal = doc.querySelector('[data-record-total]');
      if (total && nextTotal) {
        total.textContent = nextTotal.textContent;
        total.toggleAttribute('data-unfiltered', nextTotal.hasAttribute('data-unfiltered'));
      }
      const empty = document.querySelector('[data-record-empty]');
      const nextEmpty = doc.querySelector('[data-record-empty]');
      if (empty && nextEmpty) {
        empty.hidden = nextEmpty.hidden;
        empty.replaceChildren(...nextEmpty.cloneNode(true).childNodes);
      }
      const list = document.querySelector('[data-record-list]');
      const nextList = doc.querySelector('[data-record-list]');
      const rows = list?.querySelector('[data-record-rows]');
      const nextRows = nextList?.querySelector('[data-record-rows]');
      if (list && nextList && rows && nextRows) {
        list.hidden = nextList.hidden;
        rows.replaceChildren(...nextRows.cloneNode(true).children);
        enableCopy(rows);
        list.dispatchEvent(new Event('record-change'));
      }
      const pager = document.querySelector('[data-record-pager]');
      const nextPager = doc.querySelector('[data-record-pager]');
      if (pager && nextPager) {
        pager.dataset.page = nextPager.dataset.page;
        pager.dataset.size = nextPager.dataset.size;
        pager.replaceChildren(...nextPager.cloneNode(true).children);
      }
      const sortForm = document.getElementById('record-sort-form');
      const nextSortForm = doc.getElementById('record-sort-form');
      if (sortForm && nextSortForm) {
        sortForm.replaceChildren(...nextSortForm.cloneNode(true).children);
      }
      const filterLinks = form.querySelector('[data-record-filter-links]');
      const nextFilterLinks = doc.querySelector('[data-record-filter-links]');
      if (filterLinks && nextFilterLinks) {
        filterLinks.replaceChildren(...nextFilterLinks.cloneNode(true).children);
      }
      return;
    }

    const region = document.querySelector(`[data-live-region="${mode}"]`);
    const nextRegion = doc.querySelector(`[data-live-region="${mode}"]`);
    if (region && nextRegion) {
      region.replaceChildren(...nextRegion.cloneNode(true).children);
    }
    const count = document.querySelector(`[data-live-count="${mode}"]`);
    const nextCount = doc.querySelector(`[data-live-count="${mode}"]`);
    if (count && nextCount) {
      count.textContent = nextCount.textContent;
    }
  };

  const execute = async () => {
    const url = buildUrl();
    const query = url.searchParams.toString();
    if (query === lastQuery) return;
    pending?.abort();
    const request = new AbortController();
    pending = request;
    const target = busyTarget();
    target?.setAttribute('aria-busy', 'true');
    try {
      const response = await fetch(url, {signal: request.signal});
      if (response.redirected) {
        location.assign(response.url);
        return;
      }
      if (!response.ok) throw new Error('HTTP ' + response.status);
      const html = await response.text();
      if (pending !== request) return;
      const doc = new DOMParser().parseFromString(html, 'text/html');
      applyResponse(doc);
      lastQuery = query;
      history.replaceState(null, '', url);
    } catch (error) {
      if (request.signal.aborted) return;
      const feedback = document.querySelector('[data-record-feedback]');
      if (feedback) feedback.textContent = '实时搜索暂时失败，可点击按钮重试。';
    } finally {
      if (pending === request) target?.removeAttribute('aria-busy');
    }
  };

  const schedule = () => {
    clearTimeout(timer);
    timer = setTimeout(execute, delay);
  };

  input.addEventListener('compositionstart', () => {
    composing = true;
    clearTimeout(timer);
  });
  input.addEventListener('compositionend', () => {
    composing = false;
    schedule();
  });
  input.addEventListener('input', (event) => {
    if (composing || event.isComposing) return;
    schedule();
  });
  form.addEventListener('submit', () => {
    clearTimeout(timer);
    pending?.abort();
  });
});

const editor = document.querySelector('[data-record-editor]');
if (editor && typeof editor.showModal === 'function') {
  const heading = editor.querySelector('h1');
  const fields = editor.querySelector('[data-dialog-fields]');
  const message = editor.querySelector('[data-dialog-message]');
  const feedback = document.querySelector('[data-record-feedback]');
  const list = document.querySelector('[data-record-list]');
  let opening;
  let saving = false;
  let invoker;
  let scroll;
  let toast;

  function status(text, error = false) {
    message.textContent = text;
    message.classList.toggle('error', error);
  }

  function notify(text, keep = false) {
    clearTimeout(toast);
    feedback.textContent = text;
    if (!keep) toast = setTimeout(() => { feedback.textContent = ''; }, 3500);
  }

  const total = document.querySelector('[data-record-total]');
  const empty = document.querySelector('[data-record-empty]');
  const pager = document.querySelector('[data-record-pager]');
  const rows = list.querySelector('[data-record-rows]');

  enableCopy(rows);

  function updateRange(delta) {
    const count = Math.max(0, Number(total.textContent) + delta);
    const page = Number(pager.dataset.page);
    const size = Number(pager.dataset.size);
    const shown = rows.querySelectorAll('tr:not([data-outside-filter])').length;
    const first = shown ? (page - 1) * size + 1 : 0;
    const last = shown ? Math.min(first + shown - 1, page * size, count) : 0;
    const jump = pager.querySelector('input[name="page"]');
    const pages = Math.max(1, Math.ceil(count / size));
    total.textContent = count;
    pager.querySelector('[data-record-range]').textContent = shown ? '第 ' + first + '–' + last + ' 条，共 ' + count + ' 条' : '共 ' + count + ' 条';
    if (pages !== Number(jump.max)) {
      jump.max = pages;
      jump.value = Math.min(page, pages);
      pager.querySelector('[data-record-page-count]').textContent = '共 ' + pages + ' 页';
      const nav = pager.querySelector('nav');
      const base = new URLSearchParams(new FormData(jump.form));
      const item = (n, text, current = false) => {
        const usable = n > 0 && n <= pages && !current;
        const node = document.createElement(usable ? 'a' : 'span');
        node.textContent = text;
        if (usable) {
          base.set('page', n);
          node.href = jump.form.action + '?' + base;
        } else {
          node.className = current ? '' : 'muted';
        }
        if (current) node.setAttribute('aria-current', 'page');
        if (text === '…') node.setAttribute('aria-hidden', 'true');
        if (text === String(n)) node.setAttribute('aria-label', '第 ' + n + ' 页');
        return node;
      };
      const start = Math.max(1, Math.min(page - 2, pages - 4));
      const numbers = new Set([1]);
      for (let n = start; n <= Math.min(pages, start + 4); n++) numbers.add(n);
      numbers.add(pages);
      const links = [item(page - 1, '上一页')];
      let previous = 0;
      for (const n of numbers) {
        if (n > previous + 1) links.push(item(0, '…'));
        links.push(item(n, String(n), n === page));
        previous = n;
      }
      links.push(item(page + 1, '下一页'));
      nav.replaceChildren(...links);
    }
  }

  document.addEventListener('click', async (event) => {
    const copy = event.target.closest('[data-record-copy]');
    if (copy) {
      try {
        await navigator.clipboard.writeText(copy.closest('.record-data').querySelector('.record-value').textContent);
        notify('已复制记录值。');
      } catch {
        notify('无法访问剪贴板，可在修改弹窗中复制完整记录值。');
      }
      return;
    }
    const link = event.target.closest('a[data-record-dialog]');
    if (!link || event.defaultPrevented || event.button !== 0 ||
        event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    invoker = link;
    scroll = {top: window.scrollY, left: window.scrollX, behavior: 'instant'};
    heading.textContent = link.dataset.recordDialog;
    fields.replaceChildren();
    status('正在读取…');
    editor.showModal();

    const url = new URL(link.href);
    url.searchParams.set('dialog', '1');
    const request = new AbortController();
    opening = request;
    try {
      const response = await fetch(url, {signal: request.signal});
      if (!response.ok) throw new Error((await response.json()).error);
      if (response.redirected) throw new Error('登录已失效，请重新登录。');
      const content = await response.text();
      if (!editor.open || opening !== request) return;
      fields.innerHTML = content;
      status('');
      const target = link.dataset.recordFocus
        ? fields.querySelector('#record-remark')
        : fields.querySelector('[autofocus], [name="name"]');
      target?.focus();
    } catch (error) {
      if (!editor.open || request.signal.aborted) return;
      status(error instanceof SyntaxError || error instanceof TypeError ? '暂时无法读取记录。' : error.message || '暂时无法读取记录。', true);
      const fallback = document.createElement('a');
      fallback.href = link.href;
      fallback.textContent = '打开完整编辑页';
      fields.replaceChildren(fallback);
    }
  });

  editor.addEventListener('click', (event) => {
    if (event.target.closest('[data-dialog-close]') && !saving) editor.close();
  });
  editor.addEventListener('cancel', (event) => {
    if (saving) event.preventDefault();
  });
  editor.addEventListener('close', () => {
    opening?.abort();
    fields.replaceChildren();
    window.scrollTo(scroll);
  });

  editor.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (saving) return;

    const form = event.target;
    const data = new FormData(form);
    const controls = [...editor.querySelectorAll('input, select, textarea, button')].filter((input) => !input.disabled);
    saving = true;
    controls.forEach((input) => { input.disabled = true; });
    status('正在保存到 DNS 厂商…');
    try {
      const response = await fetch(form.action, {method: 'POST', body: data});
      if (response.redirected) throw new Error('登录已失效，请重新登录。');
      const saved = await response.json();
      if (!response.ok) throw new Error(saved.error || '保存失败，请检查后重试。');

      const previous = invoker.closest('.record-row');
      editor.close();
      if (saved.removed && previous) {
        const neighbor = previous.nextElementSibling || previous.previousElementSibling;
        const delta = previous.hasAttribute('data-outside-filter') ? 0 : -1;
        previous.remove();
        list.hidden = rows.rows.length === 0;
        empty.hidden = !list.hidden;
        if (list.hidden && Number(total.textContent) + delta > 0) {
          empty.querySelector('h3').textContent = '本页没有记录';
          empty.querySelector('p').textContent = '可使用下方页码查看其他记录。';
          empty.hidden = false;
        }
        updateRange(delta);
        (neighbor?.querySelector('[data-record-dialog]') || document.querySelector('.records-heading [data-record-dialog]')).focus({preventScroll: true});
        list.dispatchEvent(new Event('record-change'));
        notify('记录已删除。');
        return;
      }
      if (!saved.row) {
        notify('厂商已保存，暂未读回更新后的记录。请稍后刷新查看。', true);
        return;
      }
      const fragment = document.createElement('tbody');
      fragment.innerHTML = saved.row;
      const next = fragment.rows[0];
      enableCopy(next);
      if (previous) {
        next.toggleAttribute('data-outside-filter', previous.hasAttribute('data-outside-filter'));
        next.querySelector('input[type="checkbox"]').checked = previous.querySelector('input[type="checkbox"]').checked;
        previous.replaceWith(next);
        const focus = invoker.matches('[data-record-focus]') ? '[data-record-focus]'
          : invoker.matches('[data-record-task]:not(.record-delete)') ? '[data-record-task]:not(.record-delete)'
          : invoker.matches('.record-edit') ? '.record-edit' : '.record-host a';
        next.querySelector(focus)?.focus({preventScroll: true});
      } else {
        rows.prepend(next);
        list.hidden = false;
        empty.hidden = true;
        const unfiltered = total.hasAttribute('data-unfiltered');
        next.toggleAttribute('data-outside-filter', !unfiltered);
        updateRange(unfiltered ? 1 : 0);
      }
      list.dispatchEvent(new Event('record-change'));
      window.scrollTo(scroll);
      notify(previous ? '记录已更新。' : '记录已添加到当前列表。');
    } catch (error) {
      status(error instanceof SyntaxError || error instanceof TypeError ? '未收到保存结果，请先核对记录再重试。' : error.message, true);
    } finally {
      saving = false;
      controls.forEach((input) => { input.disabled = false; });
    }
  });
}
