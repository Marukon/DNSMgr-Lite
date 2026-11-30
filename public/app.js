document.querySelectorAll('[data-select-all]').forEach((all) => {
  const targets = Array.from(all.form.elements).filter((item) => item.name === 'records[]');
  const count = all.form.querySelector('[data-selected-count]');
  const actions = all.form.querySelectorAll('[data-record-action]');
  const sync = () => {
    const selected = targets.filter((item) => item.checked).length;
    all.checked = selected === targets.length;
    all.indeterminate = selected > 0 && !all.checked;
    count.textContent = '已选 ' + selected + ' 条';
    actions.forEach((button) => { button.disabled = selected === 0; });
  };
  all.closest('[data-select-control]').hidden = false;
  all.addEventListener('change', () => {
    targets.forEach((item) => { item.checked = all.checked; });
    sync();
  });
  targets.forEach((item) => item.addEventListener('change', sync));
  sync();
});
