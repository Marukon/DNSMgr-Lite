const notice = document.querySelector('[data-notice]');
if (notice) {
  const dismiss = () => notice.remove();
  notice.querySelector('[data-notice-close]')?.addEventListener('click', dismiss);
  setTimeout(dismiss, 5000);
}

const VALUE_HINTS = {
  A: {placeholder: '192.0.2.1', hint: '填写 IPv4 地址'},
  AAAA: {placeholder: '2001:db8::1', hint: '填写 IPv6 地址'},
  CNAME: {placeholder: 'target.example.com', hint: '填写目标域名'},
  MX: {placeholder: 'mail.example.com', hint: '填写邮件服务器域名，并设置 MX 优先级'},
  TXT: {placeholder: 'v=spf1 include:example.com ~all', hint: '填写文本内容，如 SPF、DKIM 或验证串'},
  NS: {placeholder: 'ns1.example.com', hint: '填写权威域名服务器地址'},
  SRV: {placeholder: '10 5 5060 sip.example.com', hint: '格式：优先级 权重 端口 目标主机'},
  CAA: {placeholder: '0 issue "letsencrypt.org"', hint: '格式：标记 标签 "CA 域名"'},
};

function initRecordForm(root) {
  const typeSelect = root?.querySelector('select[name="type"]');
  const valueInput = root?.querySelector('[name="value"]');
  const valueHint = root?.querySelector('[data-record-value-hint]');
  const mxField = root?.querySelector('[data-record-field="mx"]');
  const mxRow = mxField?.closest('[data-record-extra]');
  const syncType = () => {
    const kind = typeSelect?.value || '';
    if (mxField) {
      mxField.hidden = kind !== 'MX';
      if (mxRow) mxRow.hidden = [...mxRow.children].every((el) => el.hidden);
    }
    const meta = VALUE_HINTS[kind];
    if (valueInput) valueInput.placeholder = meta ? meta.placeholder : '';
    if (valueHint) valueHint.textContent = meta ? meta.hint : '';
  };
  if (typeSelect) {
    typeSelect.addEventListener('change', syncType);
    syncType();
  }
  root?.querySelectorAll('[data-ttl-value]').forEach((chip) => {
    chip.addEventListener('click', () => {
      const ttlInput = root.querySelector('[name="ttl"]');
      if (ttlInput) ttlInput.value = chip.dataset.ttlValue;
    });
  });
}
document.querySelectorAll('.measure form, .split form').forEach((form) => {
  if (form.querySelector('select[name="type"]')) initRecordForm(form);
});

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

let refreshRecords = null;

function enableCopy(root) {
  if (navigator.clipboard) root?.querySelectorAll('[data-record-copy], [data-host-copy]').forEach((button) => { button.hidden = false; });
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

  const execute = async (targetUrl = null, force = false) => {
    const url = targetUrl ? new URL(targetUrl, location.href) : buildUrl();
    const query = url.searchParams.toString();
    if (!force && query === lastQuery) return;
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

  if (mode === 'records') {
    refreshRecords = (targetUrl = location.href, force = false) => execute(targetUrl, force);
  }

  const schedule = () => {
    clearTimeout(timer);
    timer = setTimeout(() => execute(), delay);
  };

  form.querySelectorAll('select').forEach((select) => {
    select.addEventListener('change', () => {
      clearTimeout(timer);
      execute();
    });
  });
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
  form.addEventListener('submit', (event) => {
    clearTimeout(timer);
    if (mode === 'records' || mode === 'zones' || mode === 'log') {
      event.preventDefault();
      execute(null, true);
    } else {
      pending?.abort();
    }
  });
});

document.addEventListener('change', (event) => {
  const pageSize = event.target.closest('[data-page-size] select');
  if (!pageSize) return;
  if (refreshRecords) {
    const url = new URL(pageSize.form.action);
    url.search = new URLSearchParams(new FormData(pageSize.form)).toString();
    refreshRecords(url.toString(), true);
  } else {
    pageSize.form.requestSubmit();
  }
});

document.addEventListener('submit', (event) => {
  const jump = event.target.closest('.record-jump');
  if (jump && refreshRecords) {
    event.preventDefault();
    const url = new URL(jump.action);
    url.search = new URLSearchParams(new FormData(jump)).toString();
    refreshRecords(url.toString(), true);
    return;
  }
  const sortForm = event.target.closest('#record-sort-form');
  if (sortForm && refreshRecords && event.submitter?.name === 'order') {
    event.preventDefault();
    const params = new URLSearchParams(new FormData(sortForm));
    params.set('order', event.submitter.value);
    const url = new URL(sortForm.action);
    url.search = params.toString();
    refreshRecords(url.toString(), true);
  }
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

  const batchProgress = document.querySelector('[data-batch-progress]');

  async function runBatch(action, extra = {}) {
    const boxes = [...list.querySelectorAll('input[name="records[]"]:checked')];
    if (!boxes.length) return;
    const ids = boxes.map((item) => item.value);
    const csrf = list.querySelector('input[name="csrf"]')?.value || '';
    const buttons = [...list.querySelectorAll('[data-record-action]')];
    buttons.forEach((b) => { b.disabled = true; });
    const chunkSize = 5;
    let done = 0;
    let success = 0;
    const failed = [];
    for (let i = 0; i < ids.length; i += chunkSize) {
      const slice = ids.slice(i, i + chunkSize);
      if (batchProgress) batchProgress.textContent = `正在处理 ${done} / ${ids.length}…`;
      const body = new FormData();
      body.append('csrf', csrf);
      body.append('action', action);
      if (action === 'delete') body.append('confirm', '1');
      for (const [k, v] of Object.entries(extra)) body.append(k, String(v));
      slice.forEach((id) => body.append('records[]', id));
      try {
        const res = await fetch(list.action, {method: 'POST', body, headers: {'X-Requested-With': 'fetch'}});
        if (res.redirected) {
          location.assign(res.url);
          return;
        }
        const json = await res.json();
        if (!res.ok) throw new Error(json.error || '批量操作失败');
        success += Number(json.success || 0);
        if (Array.isArray(json.failed)) failed.push(...json.failed);
      } catch (err) {
        failed.push({message: err.message || '请求失败'});
      }
      done += slice.length;
    }
    if (batchProgress) batchProgress.textContent = '';
    if (refreshRecords) await refreshRecords(location.href, true);
    if (failed.length) {
      notify(`已完成 ${success} 条，失败 ${failed.length} 条。`, true);
    } else {
      notify(`已完成 ${success} 条记录。`);
    }
  }

  list.addEventListener('submit', (event) => {
    const action = event.submitter?.value;
    if (!action) return;
    event.preventDefault();
    if (action === 'delete') {
      const selectedCount = list.querySelectorAll('input[name="records[]"]:checked').length;
      if (!selectedCount) return;
      const taskTemplate = document.querySelector('template[data-record-task-template]');
      if (taskTemplate) {
        invoker = event.submitter;
        scroll = {top: window.scrollY, left: window.scrollX, behavior: 'instant'};
        heading.textContent = '批量删除解析记录';
        const fragment = taskTemplate.content.cloneNode(true);
        const form = fragment.querySelector('form');
        form.dataset.batchSubmit = 'delete';
        form.querySelector('p').textContent = `将从 DNS 厂商处删除所选 ${selectedCount} 条解析记录。`;
        form.querySelectorAll('[data-task-verb]').forEach((node) => { node.textContent = '删除'; });
        form.querySelector('[data-task-submit]').classList.add('danger');
        fields.replaceChildren(fragment);
        status('');
        editor.showModal();
        fields.querySelector('[autofocus]')?.focus();
        return;
      }
    }
    runBatch(action);
  });

  document.addEventListener('click', async (event) => {
    const pageLink = event.target.closest('[data-record-pager] .record-page-links a');
    if (pageLink && refreshRecords && !event.defaultPrevented && event.button === 0 &&
        !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
      event.preventDefault();
      refreshRecords(pageLink.href, true);
      return;
    }
    const batchRemarkBtn = event.target.closest('[data-batch-remark]');
    if (batchRemarkBtn) {
      const tpl = document.querySelector('template[data-record-batch-remark-template]');
      if (!tpl) return;
      invoker = batchRemarkBtn;
      scroll = {top: window.scrollY, left: window.scrollX, behavior: 'instant'};
      heading.textContent = '批量修改备注';
      const fragment = tpl.content.cloneNode(true);
      fragment.querySelector('form').dataset.batchSubmit = 'remark';
      fields.replaceChildren(fragment);
      initRecordForm(fields);
      status('');
      editor.showModal();
      fields.querySelector('[autofocus]')?.focus();
      return;
    }
    const copyHost = event.target.closest('[data-host-copy]');
    if (copyHost) {
      try {
        await navigator.clipboard.writeText(copyHost.closest('.record-host').querySelector('a').textContent);
        notify('已复制主机记录。');
      } catch {
        notify('无法访问剪贴板。');
      }
      return;
    }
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
    const url = new URL(link.href);
    const task = url.searchParams.get('task');
    const rowEl = link.closest('.record-row');
    let record = null;
    if (rowEl?.dataset.record) {
      try { record = JSON.parse(rowEl.dataset.record); } catch {}
    }
    url.searchParams.set('dialog', '1');

    const formTemplate = document.querySelector('template[data-record-form-template]');
    const remarkTemplate = document.querySelector('template[data-record-remark-template]');
    const taskTemplate = document.querySelector('template[data-record-task-template]');

    if (task && record && taskTemplate) {
      const verb = {open: '启用', pause: '暂停', delete: '删除'}[task];
      if (verb) {
        const fragment = taskTemplate.content.cloneNode(true);
        const form = fragment.querySelector('form');
        const actionUrl = new URL(url);
        actionUrl.searchParams.delete('task');
        form.action = actionUrl.toString();
        form.setAttribute('aria-label', verb + '解析记录');
        form.querySelector('input[name="intent"]').value = task;
        form.querySelectorAll('[data-task-verb]').forEach((node) => { node.textContent = verb; });
        form.querySelector('[data-task-name]').textContent = record.name;
        form.querySelector('[data-task-type]').textContent = record.type;
        form.querySelector('[data-task-submit]').classList.toggle('danger', task === 'delete');
        fields.replaceChildren(fragment);
        status('');
        editor.showModal();
        fields.querySelector('[autofocus]')?.focus();
        return;
      }
    }

    if (!task && formTemplate && (record || !url.searchParams.get('rid'))) {
      const fragment = formTemplate.content.cloneNode(true);
      const wrap = fragment.querySelector('.record-dialog-forms');
      const form = wrap.querySelector('form');
      form.action = url.toString();
      if (record) {
        const setSelect = (name, value, fallbackLabel) => {
          const select = form.querySelector(`select[name="${name}"]`);
          if (!select) {
            const input = form.querySelector(`[name="${name}"]`);
            if (input) input.value = value;
            return;
          }
          const text = String(value);
          if (![...select.options].some((opt) => opt.value === text)) {
            select.add(new Option(fallbackLabel || text, text));
          }
          select.value = text;
        };
        const setField = (name, value) => {
          const input = form.querySelector(`[name="${name}"]`);
          if (input) input.value = value ?? '';
        };
        setField('name', record.name);
        setSelect('type', record.type);
        setField('value', record.value);
        setSelect('line', record.line, record.line || '默认');
        setField('ttl', record.ttl);
        setField('mx', record.mx);
        setField('weight', record.weight);
        setField('mode', record.mode);
        setField('remark', record.remark);
        if (remarkTemplate) {
          const stack = document.createElement('div');
          stack.className = 'stack';
          const remarkFragment = remarkTemplate.content.cloneNode(true);
          const remarkForm = remarkFragment.querySelector('form');
          remarkForm.action = url.toString();
          remarkForm.querySelector('[name="remark"]').value = record.remark ?? '';
          stack.append(remarkFragment);
          wrap.append(stack);
        }
      }
      fields.replaceChildren(fragment);
      initRecordForm(fields);
      status('');
      editor.showModal();
      const target = link.dataset.recordFocus
        ? fields.querySelector('#record-remark')
        : fields.querySelector('[autofocus], [name="name"]');
      target?.focus();
      return;
    }

    fields.replaceChildren();
    status('正在读取…');
    editor.showModal();

    const request = new AbortController();
    opening = request;
    try {
      const response = await fetch(url, {signal: request.signal});
      if (!response.ok) throw new Error((await response.json()).error);
      if (response.redirected) throw new Error('登录已失效，请重新登录。');
      const content = await response.text();
      if (!editor.open || opening !== request) return;
      fields.innerHTML = content;
      initRecordForm(fields);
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
    if (form.dataset.batchSubmit) {
      const action = form.dataset.batchSubmit;
      const extra = action === 'remark' ? {remark: form.querySelector('[name="remark"]')?.value ?? ''} : {};
      editor.close();
      runBatch(action, extra);
      return;
    }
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
        notify('厂商已保存，正在重新读取记录…');
        if (refreshRecords) {
          setTimeout(() => { refreshRecords(location.href, true); }, 1500);
        }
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

document.querySelectorAll('[data-zone-sort]').forEach((form) => {
  const tbody = form.querySelector('[data-zone-sort-rows]');
  const wrap = form.querySelector('.zone-sort-wrap');
  const status = form.querySelector('[data-zone-sort-status]');
  if (!tbody) return;

  const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const rows = () => [...tbody.querySelectorAll('.zone-sort-row')];
  let announceTimer = 0;

  const announce = (text) => {
    if (!status) return;
    clearTimeout(announceTimer);
    if (Object.hasOwn(Element.prototype, 'moveBefore')) {
      if (status.textContent === text) status.textContent = '';
      status.textContent = text;
    } else {
      status.textContent = '';
      announceTimer = setTimeout(() => { status.textContent = text; }, 60);
    }
  };

  const moveRow = (row, reference) => {
    if (Object.hasOwn(Element.prototype, 'moveBefore')) {
      tbody.moveBefore(row, reference);
    } else if (reference) {
      reference.before(row);
    } else {
      tbody.append(row);
    }
  };

  const syncRows = () => {
    const list = rows();
    const last = list.length - 1;
    list.forEach((row, index) => {
      const rank = row.querySelector('[data-zone-rank]');
      if (rank) rank.textContent = String(index + 1);
      const topBtn = row.querySelector('[data-zone-move="top"]');
      const upBtn = row.querySelector('[data-zone-move="up"]');
      const downBtn = row.querySelector('[data-zone-move="down"]');
      if (topBtn) topBtn.disabled = index === 0;
      if (upBtn) upBtn.disabled = index === 0;
      if (downBtn) downBtn.disabled = index === last;
    });
  };

  const finishAnimations = () => {
    rows().forEach((row) => row.getAnimations().forEach((anim) => anim.finish()));
  };

  const measureRects = () => {
    const map = new Map();
    rows().forEach((row) => map.set(row, row.getBoundingClientRect()));
    return map;
  };

  const animateFlip = (beforeRects, draggedRow = null, draggedStartTop = null) => {
    const list = rows();
    if (prefersReducedMotion() || list.length > 150) return;
    list.forEach((row) => {
      const oldRect = beforeRects.get(row);
      if (!oldRect) return;
      const newRect = row.getBoundingClientRect();
      const startTop = row === draggedRow && draggedStartTop !== null ? draggedStartTop : oldRect.top;
      const dy = startTop - newRect.top;
      if (Math.abs(dy) < 0.5) return;
      row.animate(
        [{translate: `0 ${dy}px`}, {translate: '0 0'}],
        {duration: 180, easing: 'cubic-bezier(.2, .8, .2, 1)'}
      );
    });
  };

  const applyButtonMove = (row, direction, triggerBtn = null) => {
    const list = rows();
    const index = list.indexOf(row);
    if (index < 0) return;
    let targetIndex = index;
    let reference = null;
    if (direction === 'top') {
      if (index === 0) return;
      targetIndex = 0;
      reference = list[0];
    } else if (direction === 'up') {
      if (index === 0) return;
      targetIndex = index - 1;
      reference = list[index - 1];
    } else if (direction === 'down') {
      if (index >= list.length - 1) return;
      targetIndex = index + 1;
      reference = list[index + 2] ?? null;
    }
    finishAnimations();
    const before = measureRects();
    moveRow(row, reference);
    syncRows();
    row.scrollIntoView({block: 'nearest', inline: 'nearest'});
    animateFlip(before);
    if (triggerBtn) {
      if (!triggerBtn.disabled) {
        triggerBtn.focus({preventScroll: true});
      } else {
        const fallback = row.querySelector(direction === 'down' ? '[data-zone-move="up"]' : '[data-zone-move="down"]');
        fallback?.focus({preventScroll: true});
      }
    }
    announce(`已将 ${row.dataset.zoneName || '域名'} 移至第 ${targetIndex + 1} 位`);
  };

  form.addEventListener('click', (event) => {
    const btn = event.target.closest('[data-zone-move]');
    if (!btn) return;
    const row = btn.closest('.zone-sort-row');
    if (row) applyButtonMove(row, btn.dataset.zoneMove, btn);
  });

  form.addEventListener('keydown', (event) => {
    const handle = event.target.closest('[data-zone-handle]');
    if (!handle || !event.altKey) return;
    if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return;
    event.preventDefault();
    const row = handle.closest('.zone-sort-row');
    if (!row) return;
    applyButtonMove(row, event.key === 'ArrowUp' ? 'up' : 'down');
    handle.focus({preventScroll: true});
  });

  let drag = null;

  const clearDropMarker = () => {
    delete tbody.dataset.drop;
    tbody.style.removeProperty('--drop-x');
    tbody.style.removeProperty('--drop-y');
    tbody.style.removeProperty('--drop-w');
  };

  const findDropSlot = (clientY) => {
    const list = rows();
    const dragIndex = list.indexOf(drag.row);
    const siblings = list.filter((r) => r !== drag.row);
    let insertBefore = null;
    for (const sibling of siblings) {
      const rect = sibling.getBoundingClientRect();
      if (clientY < rect.top + rect.height / 2) {
        insertBefore = sibling;
        break;
      }
    }
    const targetIndex = insertBefore ? list.indexOf(insertBefore) : list.length;
    const isSameSlot = targetIndex === dragIndex || targetIndex === dragIndex + 1;
    if (isSameSlot) {
      clearDropMarker();
      return {reference: drag.row.nextElementSibling, changed: false, targetIndex: dragIndex};
    }
    const tbodyRect = tbody.getBoundingClientRect();
    let y = tbodyRect.bottom;
    if (insertBefore) {
      y = insertBefore.getBoundingClientRect().top;
    } else if (siblings.length) {
      y = siblings[siblings.length - 1].getBoundingClientRect().bottom;
    }
    tbody.dataset.drop = '1';
    tbody.style.setProperty('--drop-x', `${tbodyRect.left}px`);
    tbody.style.setProperty('--drop-y', `${y - 1}px`);
    tbody.style.setProperty('--drop-w', `${tbodyRect.width}px`);
    const finalIndex = targetIndex > dragIndex ? targetIndex - 1 : targetIndex;
    return {reference: insertBefore, changed: true, targetIndex: finalIndex};
  };

  const updateDraggedPosition = () => {
    if (!drag) return;
    const scrollDelta = (wrap ? wrap.scrollTop : window.scrollY) - drag.startScroll;
    const dy = (drag.lastClientY - drag.startY) + scrollDelta;
    drag.row.style.translate = `0 ${dy}px`;
    drag.slot = findDropSlot(drag.lastClientY);
  };

  const autoScrollStep = () => {
    if (!drag) return;
    const container = wrap && wrap.scrollHeight > wrap.clientHeight ? wrap : null;
    if (container) {
      const rect = container.getBoundingClientRect();
      const zone = Math.min(48, rect.height / 3);
      let delta = 0;
      if (drag.lastClientY < rect.top + zone) {
        delta = -Math.min(18, Math.max(4, (rect.top + zone - drag.lastClientY) * 0.35));
      } else if (drag.lastClientY > rect.bottom - zone) {
        delta = Math.min(18, Math.max(4, (drag.lastClientY - (rect.bottom - zone)) * 0.35));
      }
      if (delta !== 0) {
        container.scrollTop += delta;
        updateDraggedPosition();
      }
    }
    drag.raf = requestAnimationFrame(autoScrollStep);
  };

  const endDrag = (commit) => {
    if (!drag) return;
    const state = drag;
    drag = null;
    cancelAnimationFrame(state.raf);
    document.removeEventListener('pointermove', onPointerMove);
    document.removeEventListener('pointerup', onPointerUp);
    document.removeEventListener('pointercancel', onPointerCancel);
    document.removeEventListener('keydown', onDragKeyDown);
    document.documentElement.classList.remove('is-zone-dragging');
    clearDropMarker();

    const currentTop = state.row.getBoundingClientRect().top;
    state.row.classList.remove('is-dragged');
    state.row.style.removeProperty('translate');

    if (commit && state.slot?.changed) {
      finishAnimations();
      const before = measureRects();
      moveRow(state.row, state.slot.reference);
      syncRows();
      state.row.scrollIntoView({block: 'nearest', inline: 'nearest'});
      animateFlip(before, state.row, currentTop);
      state.handle.focus({preventScroll: true});
      announce(`已将 ${state.row.dataset.zoneName || '域名'} 移至第 ${state.slot.targetIndex + 1} 位`);
    } else {
      if (!prefersReducedMotion()) {
        const finalTop = state.row.getBoundingClientRect().top;
        const dy = currentTop - finalTop;
        if (Math.abs(dy) >= 0.5) {
          state.row.animate(
            [{translate: `0 ${dy}px`}, {translate: '0 0'}],
            {duration: 160, easing: 'cubic-bezier(.2, .8, .2, 1)'}
          );
        }
      }
      if (!commit) announce(`已取消调整 ${state.row.dataset.zoneName || '域名'} 的顺序`);
    }
  };

  const onPointerMove = (event) => {
    if (!drag || event.pointerId !== drag.pointerId) return;
    drag.lastClientY = event.clientY;
    updateDraggedPosition();
  };

  const onPointerUp = (event) => {
    if (!drag || event.pointerId !== drag.pointerId) return;
    endDrag(true);
  };

  const onPointerCancel = (event) => {
    if (!drag || event.pointerId !== drag.pointerId) return;
    endDrag(false);
  };

  const onDragKeyDown = (event) => {
    if (event.key === 'Escape' && drag) {
      event.preventDefault();
      endDrag(false);
    }
  };

  tbody.addEventListener('pointerdown', (event) => {
    const handle = event.target.closest('[data-zone-handle]');
    if (!handle || drag || event.button !== 0) return;
    const row = handle.closest('.zone-sort-row');
    if (!row) return;
    event.preventDefault();
    finishAnimations();
    try { handle.setPointerCapture(event.pointerId); } catch {}
    drag = {
      pointerId: event.pointerId,
      handle,
      row,
      startY: event.clientY,
      lastClientY: event.clientY,
      startScroll: wrap ? wrap.scrollTop : window.scrollY,
      slot: null,
      raf: 0,
    };
    row.classList.add('is-dragged');
    document.documentElement.classList.add('is-zone-dragging');
    document.addEventListener('pointermove', onPointerMove);
    document.addEventListener('pointerup', onPointerUp);
    document.addEventListener('pointercancel', onPointerCancel);
    document.addEventListener('keydown', onDragKeyDown);
    updateDraggedPosition();
    drag.raf = requestAnimationFrame(autoScrollStep);
  });

  tbody.addEventListener('lostpointercapture', (event) => {
    if (drag && event.pointerId === drag.pointerId) {
      endDrag(true);
    }
  });
});
