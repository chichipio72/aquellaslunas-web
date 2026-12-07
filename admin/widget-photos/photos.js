/* Private admin only. One multipart request per photograph, no automatic retries. */
(() => {
  'use strict';
  const root = document.querySelector('[data-widget-photos]');
  if (!root) return;
  const form = root.querySelector('[data-upload-form]');
  const input = root.querySelector('[data-photo-files]');
  const dropzone = root.querySelector('[data-photo-dropzone]');
  const uploadButton = root.querySelector('[data-upload-button]');
  const results = root.querySelector('[data-upload-results]');
  const uploadStatus = root.querySelector('[data-upload-status]');
  const libraryStatus = root.querySelector('[data-library-status]');
  const gallery = root.querySelector('[data-photo-gallery]');
  const csrf = root.dataset.csrf;
  let busy = false;
  let selectedFiles = [];
  const ready = form.dataset.ready === 'true';
  const photoDialog = root.querySelector('[data-photo-dialog]');
  const deleteDialog = root.querySelector('[data-delete-dialog]');
  let enlargedFrom = null;
  let deleteForm = null;
  const element = (tag, text, className) => {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    if (className) node.className = className;
    return node;
  };
  const hidden = (name, value) => {
    const node = document.createElement('input');
    node.type = 'hidden'; node.name = name; node.value = value;
    return node;
  };
  function actionForm(photo, action) {
    const node = document.createElement('form');
    node.method = 'post'; node.action = 'api.php'; node.dataset.photoAction = '';
    node.append(hidden('csrf_token', csrf), hidden('photo_id', photo.id), hidden('action', action));
    if (action === 'availability') node.append(hidden('active', photo.active ? '0' : '1'));
    else { node.dataset.photoDelete = ''; node.dataset.photoName = photo.name; }
    const text = action === 'delete' ? 'Eliminar' : (photo.active ? 'Desactivar' : 'Activar');
    node.append(element('button', text, 'editor-button'));
    return node;
  }
  function photoCard(photo) {
    const card = element('article', undefined, 'widget-photo-card'); card.dataset.photoId = photo.id;
    const link = element('a', undefined, 'widget-photo-preview');
    link.href = `image.php?id=${encodeURIComponent(photo.id)}&variant=full`;
    link.dataset.photoEnlarge = ''; link.dataset.photoName = photo.name;
    const image = document.createElement('img');
    image.src = `image.php?id=${encodeURIComponent(photo.id)}&variant=thumb`;
    image.alt = photo.name; image.loading = 'lazy'; image.decoding = 'async'; link.append(image);
    const actions = element('div', undefined, 'widget-photo-actions');
    actions.append(actionForm(photo, 'availability'), actionForm(photo, 'delete'));
    card.append(link, element('h3', photo.name), element('p', `${photo.width} × ${photo.height} · ${photo.size_text}`),
      element('p', photo.active ? 'Activa' : 'Inactiva', 'store-admin-status'), actions);
    return card;
  }
  let publicationRefresh;
  async function refreshPublications() {
    const panel = root.querySelector('[data-publications-panel]');
    if (!panel) return;
    publicationRefresh?.abort(); publicationRefresh = new AbortController();
    try {
      const response = await fetch('publications.php?fragment=1', {cache: 'no-store', signal: publicationRefresh.signal});
      if (!response.ok) throw new Error('Recargá la página para consultar las publicaciones actualizadas.');
      panel.innerHTML = await response.text();
    } catch (error) { if (error.name !== 'AbortError') libraryStatus.textContent = error.message; }
  }
  function displayLibrary(state) {
    void refreshPublications();
    gallery.replaceChildren(...state.photos.map(photoCard));
    root.querySelector('[data-gallery-empty]').hidden = state.photos.length !== 0;
    const stats = state.stats;
    root.querySelector('[data-photo-stats]').textContent = `${stats.active} disponibles · ${stats.inactive} inactivas · ${stats.total} en total · ${stats.size_text} utilizados`;
    const pagination = root.querySelector('[data-photo-pagination]'); pagination.replaceChildren();
    for (const [label, page] of [['Anterior', state.page - 1], ['Siguiente', state.page + 1]]) {
      if (label === 'Siguiente') pagination.append(element('span', `Página ${state.page} de ${state.pages}`));
      if (page < 1 || page > state.pages) continue;
      const link = element('a', label, 'editor-button'); link.href = `index.php?page=${page}`; pagination.append(link);
    }
    const pending = root.querySelector('[data-pending-deletions]'); pending.replaceChildren();
    root.querySelector('[data-pending-section]').hidden = state.pending_deletions.length === 0;
    for (const photo of state.pending_deletions) {
      const node = actionForm({id: photo.id, name: photo.original_name}, 'delete');
      delete node.dataset.photoDelete;
      node.className = 'widget-photo-actions'; node.append(hidden('confirm', 'yes'));
      node.prepend(element('span', photo.original_name)); node.querySelector('button').textContent = 'Completar eliminación';
      pending.append(node);
    }
  }
  async function refreshLibrary() {
    const response = await fetch('api.php', {headers: {'Accept': 'application/json'}, cache: 'no-store'});
    const body = await response.json();
    if (!response.ok) throw new Error(body.message || 'No se pudo actualizar la biblioteca.');
    displayLibrary(body);
    history.replaceState(null, '', new URL('index.php', location.href));
  }
  function select(files) {
    if (!ready || busy) return;
    selectedFiles = Array.from(files || []);
    uploadButton.disabled = selectedFiles.length === 0;
    uploadStatus.textContent = selectedFiles.length ? `${selectedFiles.length} fotografías seleccionadas.` : '';
  }
  input.addEventListener('change', () => select(input.files));
  dropzone.setAttribute('aria-disabled', ready ? 'false' : 'true');
  dropzone.addEventListener('click', () => { if (ready && !busy) input.click(); });
  dropzone.addEventListener('keydown', event => {
    if ((event.key === 'Enter' || event.key === ' ') && ready && !busy) { event.preventDefault(); input.click(); }
  });
  ['dragenter', 'dragover'].forEach(name => dropzone.addEventListener(name, event => {
    event.preventDefault(); if (ready && !busy) dropzone.classList.add('is-dragging');
  }));
  ['dragleave', 'drop'].forEach(name => dropzone.addEventListener(name, event => {
    event.preventDefault(); dropzone.classList.remove('is-dragging');
  }));
  dropzone.addEventListener('drop', event => select(event.dataTransfer.files));
  function upload(file, row) {
    return new Promise(resolve => {
      const request = new XMLHttpRequest(); request.open('POST', 'upload.php'); request.responseType = 'json'; request.timeout = 120000;
      const data = new FormData(); data.append('csrf_token', csrf); data.append('photo', file);
      row.message.textContent = 'Subiendo…';
      request.upload.addEventListener('progress', event => {
        if (event.lengthComputable) {
          row.progress.value = Math.round(event.loaded * 100 / event.total);
          row.message.textContent = event.loaded === event.total ? 'Optimizando…' : `Subiendo ${row.progress.value}%…`;
        }
      });
      request.addEventListener('loadend', () => {
        const body = request.response || {};
        const success = request.status === 200 && ['success', 'duplicate'].includes(body.status);
        row.node.classList.add(`editor-photo-result--${success ? body.status : 'error'}`);
        if (success) {
          row.progress.value = 100;
          row.message.textContent = body.status === 'duplicate'
            ? `Duplicada: ya existe${body.photo.active ? '' : ' y está inactiva'}.`
            : `Cargada: ${body.photo.width} × ${body.photo.height} · ${body.photo.size_text}.`;
        } else {
          row.progress.hidden = true;
          row.message.textContent = body.message || 'No se confirmó la carga. Podés reintentar: los duplicados se detectan por hash.';
        }
        resolve({ok: success, stop: [401, 403].includes(request.status)});
      });
      request.send(data);
    });
  }
  form.addEventListener('submit', async event => {
    event.preventDefault(); if (!ready || busy || !selectedFiles.length) return;
    busy = true; input.disabled = true; uploadButton.disabled = true; dropzone.setAttribute('aria-disabled', 'true');
    results.replaceChildren();
    const rows = selectedFiles.map(file => {
      const node = element('li', undefined, 'editor-photo-result');
      const message = element('span', 'En espera…'); const progress = element('progress'); progress.max = 100; progress.value = 0;
      progress.setAttribute('aria-label', `Carga de ${file.name}`);
      node.append(element('strong', file.name), document.createTextNode(' — '), message, progress); results.append(node);
      return {file, node, message, progress};
    });
    let successes = 0, failures = 0, stopped = false;
    try {
      for (let index = 0; index < rows.length; index++) {
        const row = rows[index];
        uploadStatus.textContent = `Procesando ${index + 1} de ${rows.length}…`;
        if (stopped || row.file.size > Number(form.dataset.limit) || row.file.size === 0) {
          row.message.textContent = stopped ? 'Sin subir: volvé a ingresar y recargá esta página.' : 'El archivo está vacío o supera el límite por fotografía.';
          row.progress.hidden = true; row.node.classList.add('editor-photo-result--error'); failures++; continue;
        }
        const result = await upload(row.file, row);
        result.ok ? successes++ : failures++; stopped = result.stop;
      }
      uploadStatus.textContent = `Finalizado: ${successes} cargadas o ya existentes; ${failures} con error.`;
      try { await refreshLibrary(); } catch (error) { libraryStatus.textContent = error.message; }
    } finally {
      busy = false; selectedFiles = []; input.value = ''; input.disabled = !ready; dropzone.setAttribute('aria-disabled', ready ? 'false' : 'true');
    }
  });
  async function apply(formNode, confirmed = false) {
    const button = formNode.querySelector('button'); button.disabled = true;
    const data = new FormData(formNode); if (confirmed) data.set('confirm', 'yes');
    try {
      const response = await fetch('api.php', {method: 'POST', headers: {'Accept': 'application/json'}, body: data, cache: 'no-store'});
      const body = await response.json();
      if (!response.ok || body.error) {
        if (body.error === 'cleanup_pending') await refreshLibrary();
        throw new Error(body.message || 'No se pudo completar el cambio.');
      }
      displayLibrary(body); libraryStatus.textContent = 'Cambio guardado.';
    } catch (error) { libraryStatus.textContent = error.message; }
    finally { button.disabled = false; }
  }
  root.addEventListener('submit', event => {
    const action = event.target.closest('[data-photo-action]'); if (!action) return;
    event.preventDefault();
    if (action.hasAttribute('data-photo-delete')) {
      deleteForm = action; root.querySelector('[data-delete-message]').textContent = `Se eliminará «${action.dataset.photoName}» y se liberará su almacenamiento. Esta acción no se puede deshacer.`;
      deleteDialog.showModal(); root.querySelector('[data-cancel-delete]').focus();
    } else apply(action);
  });
  root.querySelector('[data-cancel-delete]').addEventListener('click', () => deleteDialog.close());
  deleteDialog.addEventListener('close', () => { deleteForm = null; });
  root.querySelector('[data-confirm-delete]').addEventListener('click', () => {
    const confirmed = deleteForm; deleteDialog.close(); if (confirmed) apply(confirmed, true);
  });
  root.addEventListener('click', event => {
    const link = event.target.closest('[data-photo-enlarge]');
    if (!link || typeof photoDialog.showModal !== 'function') return;
    event.preventDefault(); enlargedFrom = link;
    root.querySelector('#photo-dialog-title').textContent = link.dataset.photoName;
    const image = root.querySelector('[data-full-photo]'); image.src = link.href; image.alt = link.dataset.photoName;
    photoDialog.showModal(); root.querySelector('[data-close-dialog]').focus();
  });
  root.querySelector('[data-close-dialog]').addEventListener('click', () => photoDialog.close());
  photoDialog.addEventListener('close', () => {
    root.querySelector('[data-full-photo]').removeAttribute('src'); if (enlargedFrom?.isConnected) enlargedFrom.focus();
  });
})();
