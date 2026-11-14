(() => {
  'use strict';
  const tabs = [...document.querySelectorAll('[data-usage-tabs] [role="tab"]')];
  const panels = [...document.querySelectorAll('[data-usage-panel]')];
  if (!tabs.length) return;
  const activate = (tab) => {
    tabs.forEach((item) => {
      const active = item === tab;
      item.setAttribute('aria-selected', String(active));
      item.tabIndex = active ? 0 : -1;
    });
    panels.forEach((panel) => { panel.hidden = panel.id !== tab.getAttribute('aria-controls'); });
  };
  tabs.forEach((tab, index) => {
    tab.addEventListener('click', () => activate(tab));
    tab.addEventListener('keydown', (event) => {
      let next;
      if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
      if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length;
      if (event.key === 'Home') next = 0;
      if (event.key === 'End') next = tabs.length - 1;
      if (next === undefined) return;
      event.preventDefault();
      activate(tabs[next]);
      tabs[next].focus();
    });
  });
  document.querySelector('[data-usage-tabs]').hidden = false;
  panels.forEach((panel) => panel.setAttribute('role', 'tabpanel'));
  activate(tabs[0]);
  document.querySelectorAll('[data-usage-row]').forEach((row) => {
    const select = row.querySelector('select');
    const checkbox = row.querySelector('input[type="checkbox"]');
    // Disabled controls are omitted by browsers. A nameless mirror preserves the
    // selected level in the POST only while its visual selector is disabled.
    const mirror = document.createElement('input');
    mirror.type = 'hidden';
    row.append(mirror);
    const sync = () => {
      mirror.value = select.value;
      mirror.disabled = !checkbox.checked;
      mirror.name = select.name;
      select.disabled = checkbox.checked;
    };
    checkbox.addEventListener('change', sync);
    select.addEventListener('change', sync);
    sync();
  });
})();
