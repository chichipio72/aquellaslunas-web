(() => {
  'use strict';

  document.querySelectorAll('[data-home-tonight-scenes]').forEach((group) => {
    const tabs = Array.from(group.querySelectorAll('[data-home-tonight-scene-tab]'));
    const panels = Array.from(group.querySelectorAll('[data-home-tonight-scene-panel]'));
    if (tabs.length < 2 || panels.length !== tabs.length) return;

    const activate = (index, focus) => {
      tabs.forEach((tab, tabIndex) => {
        const active = tabIndex === index;
        tab.setAttribute('aria-selected', active ? 'true' : 'false');
        tab.tabIndex = active ? 0 : -1;
        panels[tabIndex].hidden = !active;
      });
      if (focus) tabs[index].focus();
    };

    tabs.forEach((tab, index) => {
      tab.addEventListener('click', () => activate(index, false));
      tab.addEventListener('keydown', (event) => {
        if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
        event.preventDefault();
        let next = index;
        if (event.key === 'ArrowLeft') next = (index - 1 + tabs.length) % tabs.length;
        if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
        if (event.key === 'Home') next = 0;
        if (event.key === 'End') next = tabs.length - 1;
        activate(next, true);
      });
    });
    activate(0, false);
  });
})();
