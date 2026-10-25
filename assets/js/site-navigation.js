(() => {
    'use strict';
    const root = document.querySelector('[data-site-navigation]');
    if (!root) return;
    const catalog = JSON.parse(root.querySelector('[data-navigation-catalog]').textContent);
    const tools = catalog.tools;
    const key = 'aquellasLunas.navigation.favorites.v1';
    const defaults = catalog.defaults;
    const dialog = root.querySelector('[data-favorites-dialog]');
    const status = dialog?.querySelector('[data-favorites-status]');
    const select = dialog?.querySelector('[name="tool"]');
    let selected = [];
    const normalize = (value) => Array.isArray(value)
        ? [...new Set(value.filter(id => typeof id === 'string'))].slice(0, 5) : [];
    // Retain temporarily hidden choices in storage, but never render an unavailable tool.
    try { selected = normalize(JSON.parse(localStorage.getItem(key))); } catch (_) { /* Defaults remain available. */ }
    const visibleSelected = () => selected.filter(id => Object.hasOwn(tools, id));
    const effective = () => [...new Set([...visibleSelected(), ...defaults])].filter(id => Object.hasOwn(tools, id)).slice(0, 5);
    const control = (label, text, action, disabled = false) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'navigation-control';
        button.textContent = text;
        button.setAttribute('aria-label', label);
        button.disabled = disabled;
        button.addEventListener('click', action);
        return button;
    };
    function save(message) {
        try {
            localStorage.setItem(key, JSON.stringify(selected));
            status.textContent = message;
        } catch (_) {
            status.textContent = 'Los cambios funcionan en esta página, pero el navegador no permite guardarlos.';
        }
        render();
    }
    function render() {
        const ids = effective();
        root.querySelectorAll('[data-favorites-links]').forEach(list => {
            list.replaceChildren(...ids.map(id => {
                const a = document.createElement('a');
                a.href = tools[id].url;
                const icon = root.querySelector(`[data-navigation-tool-icon="${tools[id].icon}"]`);
                const label = document.createElement('span');
                label.textContent = tools[id].label;
                if (icon) a.append(icon.content.cloneNode(true));
                a.append(label);
                a.dataset.favoriteId = id;
                if (id === root.dataset.section) a.setAttribute('aria-current', 'page');
                return a;
            }));
        });
        if (!dialog) return;
        const visible = visibleSelected();
        const list = root.querySelector('[data-favorites-selected]');
        list.replaceChildren(...visible.map((id, index) => {
            const item = document.createElement('li');
            const label = document.createElement('span');
            label.textContent = tools[id].label;
            const actions = document.createElement('span');
            const move = (delta) => {
                const next = [...visible];
                [next[index], next[index + delta]] = [next[index + delta], next[index]];
                selected = next;
                save('Orden guardado.');
                const row = list.children[index + delta];
                (row?.querySelector(delta < 0 ? '[data-up]:not(:disabled)' : '[data-down]:not(:disabled)') || row?.querySelector('button:not(:disabled)'))?.focus();
            };
            const up = control('Subir ' + tools[id].label, '↑', () => move(-1), index === 0);
            up.dataset.up = '';
            const down = control('Bajar ' + tools[id].label, '↓', () => move(1), index === visible.length - 1);
            down.dataset.down = '';
            actions.append(up, down, control('Quitar ' + tools[id].label, 'Quitar', () => {
                selected = selected.filter(value => value !== id);
                save('Elección quitada. Los predeterminados completan los lugares libres.');
                (list.children[Math.min(index, list.children.length - 1)]?.querySelector('button:not(:disabled)') || select).focus();
            }));
            item.append(label, actions);
            return item;
        }));
        const previous = select.value;
        select.replaceChildren(...Object.keys(tools).filter(id => !visible.includes(id)).map(id => new Option(tools[id].label, id)));
        if ([...select.options].some(option => option.value === previous)) select.value = previous;
        select.disabled = visible.length >= 5 || select.options.length === 0;
        root.querySelector('[data-favorites-add] button').disabled = select.disabled;
        root.querySelector('[data-favorites-preview]').textContent = 'Accesos actuales: ' + ids.map(id => tools[id].label).join(' · ');
    }
    if (dialog) {
        let opener;
        document.querySelectorAll('[data-favorites-open]').forEach(button => {
            button.hidden = false;
            button.addEventListener('click', () => {
                opener = button;
                dialog.showModal();
            });
        });
        root.querySelector('[data-favorites-close]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => opener?.focus());
        root.querySelector('[data-favorites-add]').addEventListener('submit', event => {
            event.preventDefault();
            if (visibleSelected().length >= 5 || !Object.hasOwn(tools, select.value)) return;
            selected = [...visibleSelected(), select.value];
            save('Favoritos guardados en este navegador.');
        });
        root.querySelector('[data-favorites-reset]').addEventListener('click', () => {
            selected = [];
            save('Se restauraron los favoritos predeterminados.');
        });
    }
    window.addEventListener('storage', event => {
        if (event.key !== key && event.key !== null) return;
        selected = normalize(event.key === null ? [] : (() => { try { return JSON.parse(event.newValue); } catch (_) { return []; } })());
        render();
    });
    render();
    const header = document.querySelector('.site-header');
    if (header) {
        const updateHeaderHeight = () => root.style.setProperty('--site-header-height', header.getBoundingClientRect().height + 'px');
        updateHeaderHeight();
        if ('ResizeObserver' in window) new ResizeObserver(updateHeaderHeight).observe(header);
        else window.addEventListener('resize', updateHeaderHeight);
    }
    root.dataset.navigationReady = 'true';

    // Record the exact internal origin without rewriting tool URLs or query parameters.
    const pendingKey = 'aquellasLunas.navigation.pending.v1';
    const contextKey = 'aquellasLunas.navigation.context.v1';
    const homeLink = root.querySelector('[data-navigation-group="home"]');
    const base = new URL('.', new URL(homeLink.href));
    const safeUrl = value => {
        try {
            const url = new URL(value, location.href);
            return url.origin === location.origin && url.pathname.startsWith(base.pathname) ? url : null;
        } catch (_) { return null; }
    };
    const identity = url => url.pathname + url.search;
    const back = root.querySelector('[data-navigation-back]');
    try {
        const pending = JSON.parse(sessionStorage.getItem(pendingKey));
        let context = JSON.parse(sessionStorage.getItem(contextKey));
        if (pending?.target === identity(location)) {
            context = pending;
            sessionStorage.setItem(contextKey, JSON.stringify(context));
        } else if (!['reload', 'back_forward'].includes(performance.getEntriesByType('navigation')[0]?.type)) {
            context = null;
            sessionStorage.removeItem(contextKey);
        }
        sessionStorage.removeItem(pendingKey);
        if (back && context?.target === identity(location) && safeUrl(context.from) && context.from !== location.href && typeof context.label === 'string') {
            back.href = context.from;
            back.textContent = '← Volver a ' + context.label;
            if ([...root.querySelectorAll('[data-navigation-group]')].some(link => link.dataset.navigationGroup === context.group)) {
                root.dataset.group = context.group;
                root.querySelectorAll('[data-navigation-group]').forEach(link => {
                    if (link.dataset.navigationGroup === context.group) link.setAttribute('aria-current', 'true');
                    else link.removeAttribute('aria-current');
                });
            }
        }
    } catch (_) { /* The server-rendered group return remains usable. */ }
    document.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target === '_blank' || link.hasAttribute('download')) return;
        const target = safeUrl(link.href);
        if (!target || identity(target) === identity(location)) return;
        try {
            if (link.closest('.primary-navigation, .navigation-favorites') || link.matches('[data-navigation-back]')) {
                sessionStorage.removeItem(pendingKey);
                sessionStorage.removeItem(contextKey);
                return;
            }
            sessionStorage.setItem(pendingKey, JSON.stringify({target: identity(target), from: location.href, label: document.querySelector('main h1')?.textContent.trim().slice(0, 200) || root.dataset.label, group: root.dataset.group}));
        } catch (_) { /* Navigation must also work without browser storage. */ }
    });
})();
