/* Expansión progresiva sobre la misma página autenticada; los GET nunca marcan lectura. */
(() => {
  'use strict';
  const busy = new WeakSet();

  async function loadConversation(details, link, append = false) {
    if (busy.has(details)) return;
    busy.add(details);
    const panel = details.querySelector('.comments-admin__panel');
    const status = link.parentElement.querySelector('[data-comments-loading]');
    panel.setAttribute('aria-busy', 'true');
    if (status) status.textContent = 'Cargando historial…';
    try {
      const url = new URL(link.href, window.location.href);
      if (url.origin !== window.location.origin) throw new Error('Origen inválido');
      const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store'});
      if (!response.ok) throw new Error('Historial no disponible');
      const document = new DOMParser().parseFromString(await response.text(), 'text/html');
      const content = document.querySelector(`[data-comments-content="${details.dataset.commentsConversation}"]`);
      if (!content) throw new Error('Sesión vencida o conversación no disponible');
      if (append) {
        const current = panel.querySelector('[data-comments-messages]');
        const next = content.querySelector('[data-comments-messages]');
        const firstNewId = next.querySelector('[data-message-id]')?.dataset.messageId;
        for (const message of [...next.children]) {
          const id = message.dataset.messageId;
          if (id && !current.querySelector(`[data-message-id="${id}"]`)) current.append(message);
        }
        panel.querySelector('[data-comments-pagination]').replaceWith(content.querySelector('[data-comments-pagination]'));
        // Actualizar sólo el límite de lectura de los mensajes que acabamos de presentar.
        for (const name of ['read_through', 'through_message_id']) {
          const through = content.querySelector(`input[name="${name}"]`);
          if (through) panel.querySelectorAll(`input[name="${name}"]`).forEach(input => { input.value = through.value; });
        }
        // Mantener el borrador y su clave idempotente; devolver foco a la página añadida.
        if (firstNewId) {
          const first = current.querySelector(`[data-message-id="${firstNewId}"]`);
          first.tabIndex = -1;
          first.focus({preventScroll: true});
        }
      } else {
        panel.replaceChildren(content);
        details.dataset.commentsLoaded = '';
      }
    } catch (error) {
      if (status) status.textContent = 'No se pudo cargar. Usá el enlace para abrir o reintentar.';
    } finally {
      panel.removeAttribute('aria-busy');
      busy.delete(details);
    }
  }

  document.addEventListener('toggle', event => {
    const details = event.target;
    if (!details.matches('[data-comments-conversation]') || !details.open || details.hasAttribute('data-comments-loaded')) return;
    const link = details.querySelector('[data-comments-load]');
    if (link) loadConversation(details, link);
  }, true);

  document.addEventListener('click', event => {
    const link = event.target.closest('a[data-comments-more]');
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
    const details = link.closest('[data-comments-conversation]');
    if (!details) return;
    event.preventDefault();
    loadConversation(details, link, true);
  });
})();
