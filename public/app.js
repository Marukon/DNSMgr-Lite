document.querySelectorAll('[data-select-all]').forEach((all) => {
  const targets = Array.from(all.form.elements).filter((item) => item.name === 'records[]');
  const sync = () => {
    const selected = targets.filter((item) => item.checked).length;
    all.checked = selected === targets.length;
    all.indeterminate = selected > 0 && !all.checked;
  };
  if (!targets.length) return;
  all.hidden = false;
  all.addEventListener('change', () => targets.forEach((item) => { item.checked = all.checked; }));
  targets.forEach((item) => item.addEventListener('change', sync));
  sync();
});
