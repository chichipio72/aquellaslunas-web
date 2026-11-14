document.querySelectorAll('[data-lunar-widget-builder]').forEach((builder) => {
  const kindControl = builder.querySelector('[data-widget-kind]');
  const preview = builder.querySelector('[data-widget-preview]');
  const urlOutput = builder.querySelector('[data-widget-url]');
  const iframeOutput = builder.querySelector('[data-widget-iframe]');
  const copyStatus = builder.querySelector('[data-widget-copy-status]');
  const previewFrame = builder.querySelector('[data-widget-preview-frame]');
  const videoActions = builder.querySelector('[data-libration-video-actions]');
  const videoStatus = builder.querySelector('[data-video-export-status]');
  const videoButtons = [...builder.querySelectorAll('[data-export-video]')];
  const videoCancelButton = builder.querySelector('[data-cancel-video]');
  const exportLunations = builder.querySelector('[data-export-lunations]');
  const exportDate = builder.querySelector('[data-export-date]');
  const exportDuration = builder.querySelector('[data-export-duration]');
  const librationProfile = builder.querySelector('[data-libration-admin-profile]');
  const librationOrientation = builder.querySelector('[data-libration-admin-orientation]');
  const librationWatermark = builder.querySelector('[data-libration-admin-watermark]');
  const librationCustomControls = [...builder.querySelectorAll('[data-libration-admin-param]')];
  const librationCustomReset = builder.querySelector('[data-libration-admin-reset]');
  const presetsPanel = builder.querySelector('[data-lunar-scene-presets]');
  const presetSelect = builder.querySelector('[data-preset-select]');
  const presetName = builder.querySelector('[data-preset-name]');
  const presetDescription = builder.querySelector('[data-preset-description]');
  const presetStatus = builder.querySelector('[data-preset-status]');
  const presetButtons = [...builder.querySelectorAll('[data-preset-action]')];
  const csrfToken = String(builder.dataset.csrfToken || '');
  const publicBase = String(builder.dataset.publicBase || '').replace(/\/$/, '');
  if (!kindControl || !preview || !urlOutput || !iframeOutput) return;

  const kinds = {
    'lunar-phases': { filename: 'fases-lunares.php', title: '¿Por qué la Luna tiene fases?' },
    'lunar-globe': { filename: 'globo-lunar.php', title: 'Globo lunar · Eje y rotación' },
    libration: { filename: 'libracion-lunar.php', title: 'Libración lunar' },
    'lunar-scene': { filename: 'escena-lunar.php', title: 'Escena lunar configurable' },
    interactive: { filename: 'luna-interactiva.php', title: 'Luna interactiva' },
    'earth-moon': { filename: 'fases-tierra-luna.php', title: 'Fases Tierra–Luna' },
    'daily-motion': { filename: 'luna-cambia-de-lugar.php', title: 'La Luna, noche tras noche, a la misma hora' },
    'full-moon-sizes': { filename: 'lunas-llenas-tamano.php', title: 'Tamaño de próximas lunas llenas' },
    tides: { filename: 'mareas-luna.php', title: 'La Luna y las dos mareas altas' },
    eclipse: { filename: 'eclipse-lunar.php', title: 'Eclipse lunar' },
    'real-lunar-eclipse': { filename: 'eclipse-lunar-real.php', title: 'Eclipse lunar real' },
    'real-solar-eclipse': { filename: 'eclipse-solar-real.php', title: 'Eclipse solar real' },
    'solar-space-eclipse': { filename: 'eclipse-solar-espacio.php', title: 'Eclipse solar desde el espacio' },
  };
  const importedParameters = {};

  const storageKey = 'aquellas-lunas:lunar-widget-builder:v1';
  const restoreState = () => {
    try {
      const state = JSON.parse(localStorage.getItem(storageKey) || 'null');
      if (!state || typeof state !== 'object') return;
      if (typeof state.kind === 'string' && kindControl.querySelector(`option[value="${CSS.escape(state.kind)}"]`)) kindControl.value = state.kind;
      if (exportLunations && ['1', '2', '3', '4'].includes(String(state.exportLunations))) exportLunations.value = String(state.exportLunations);
      if (exportDate && ['0', '1'].includes(String(state.exportDate))) exportDate.value = String(state.exportDate);
      builder.querySelectorAll('[data-widget-options]').forEach((group) => {
        const values = state.options?.[group.dataset.widgetOptions];
        if (!values || typeof values !== 'object') return;
        if (group.dataset.widgetOptions === 'tides' && values.v !== '2') {
          if (['2', '3'].includes(values.step)) values.step = String(Number(values.step) + 1);
          values.v = '2';
        }
        group.querySelectorAll('[data-option]').forEach((control) => {
          const value = values[control.dataset.option];
          if (typeof value !== 'string') return;
          if (control instanceof HTMLSelectElement && ![...control.options].some((option) => option.value === value)) return;
          control.value = value;
        });
      });
    } catch (error) {
      // El generador sigue funcionando con sus defaults si el storage está bloqueado o dañado.
    }
  };
  const persistState = () => {
    const options = {};
    builder.querySelectorAll('[data-widget-options]').forEach((group) => {
      options[group.dataset.widgetOptions] = {};
      group.querySelectorAll('[data-option]').forEach((control) => { options[group.dataset.widgetOptions][control.dataset.option] = control.value; });
    });
    try { localStorage.setItem(storageKey, JSON.stringify({ kind: kindControl.value, exportLunations: exportLunations?.value || '1', exportDate: exportDate?.value || '0', options })); } catch (error) {
      // La persistencia local es una comodidad; nunca debe bloquear preview o generación.
    }
  };
  restoreState();
  let pendingExport = null;
  let exportRequestSent = false;
  let exportFallbackMessage = '';
  let exportSecondsPerLunation = null;
  let previewReady = false;
  let previousKind = kindControl.value;
  const zoomControl = builder.querySelector('[data-libration-zoom]');
  const zoomOutput = builder.querySelector('[data-libration-zoom-value]');
  const speedControl = builder.querySelector('[data-widget-options="libration"] [data-option="speed"]');
  const estimatedSecondsPerLunation = () => exportSecondsPerLunation
    ?? Math.max(4, 30 / Math.max(0.25, Number(speedControl?.value) || 1));
  const formatDuration = seconds => {
    const rounded = Math.round(seconds * 10) / 10;
    if (rounded < 60) return `${Number.isInteger(rounded) ? rounded.toFixed(0) : rounded.toFixed(1)} s`;
    const minutes = Math.floor(rounded / 60);
    const remainder = Math.round(rounded - minutes * 60);
    return remainder > 0 ? `${minutes} min ${remainder} s` : `${minutes} min`;
  };
  const updateExportDuration = () => {
    if (!exportDuration) return;
    const cycles = Math.max(1, Math.min(4, Number(exportLunations?.value) || 1));
    exportDuration.textContent = `Duración estimada: ${formatDuration(estimatedSecondsPerLunation() * cycles)} a 30 FPS.`;
  };
  const updateZoomOutput = () => {
    if (zoomControl && zoomOutput) zoomOutput.textContent = `${Math.round(Number(zoomControl.value) * 100)} %`;
  };

  const activeOptions = () => builder.querySelector(`[data-widget-options="${kindControl.value}"]`);
  const updateLibrationOutput = (search) => {
    const parameters = new URLSearchParams(search);
    parameters.delete('admin_preview');
    const controls = builder.querySelector('[data-widget-options="libration"] [data-option="controls"]');
    if (controls) parameters.set('controls', controls.value);
    const publicUrl = `${publicBase}/embeds/libracion-lunar.php?${parameters}`;
    urlOutput.value = publicUrl;
    iframeOutput.value = `<iframe src="${publicUrl}" title="Libración lunar" loading="lazy" width="100%" height="560" style="border:0;aspect-ratio:1;height:auto" allowfullscreen></iframe>`;
  };
  const syncLibrationAppearance = (data) => {
    if (librationOrientation && typeof data.orientation === 'string' && [...librationOrientation.options].some(option => option.value === data.orientation)) {
      librationOrientation.value = data.orientation;
    }
    if (librationProfile && typeof data.profile === 'string' && [...librationProfile.options].some(option => option.value === data.profile)) {
      librationProfile.value = data.profile;
    }
    if (librationWatermark && typeof data.watermark === 'boolean') librationWatermark.value = data.watermark ? '1' : '0';
    if (Number.isFinite(Number(data.exportSecondsPerLunation))) {
      exportSecondsPerLunation = Number(data.exportSecondsPerLunation);
      updateExportDuration();
    }
    if (!data.parameters || typeof data.parameters !== 'object') return;
    librationCustomControls.forEach((control) => {
      const key = control.dataset.librationAdminParam;
      if (!key || !Object.hasOwn(data.parameters, key)) return;
      const value = data.parameters[key];
      if (control instanceof HTMLInputElement && control.type === 'checkbox') control.checked = value === true;
      else control.value = String(value);
      const output = builder.querySelector(`[data-libration-admin-output="${CSS.escape(key)}"]`);
      if (output) output.textContent = Number(value).toFixed(control.step && Number(control.step) < 0.1 ? 2 : 1);
    });
    if (librationCustomReset) {
      const base = String(data.customBase || 'nasa');
      const label = librationProfile?.querySelector(`option[value="${CSS.escape(base)}"]`)?.textContent || 'perfil de partida';
      librationCustomReset.textContent = `Restablecer ${label}`;
    }
  };
  const sendLibrationAppearance = (message) => {
    if (kindControl.value !== 'libration' || !previewReady) return false;
    preview.contentWindow?.postMessage({ type: 'lunar-libration-appearance', ...message }, window.location.origin);
    return true;
  };
  const setLibrationAppearanceDisabled = disabled => {
    if (librationProfile) librationProfile.disabled = disabled;
    if (librationOrientation) librationOrientation.disabled = disabled;
    if (librationWatermark) librationWatermark.disabled = disabled;
    librationCustomControls.forEach(control => { control.disabled = disabled; });
    if (librationCustomReset) librationCustomReset.disabled = disabled;
    if (exportLunations) exportLunations.disabled = disabled;
    if (exportDate) exportDate.disabled = disabled;
  };
  const isLibrationAppearanceControl = target => target === librationProfile
    || target === librationOrientation
    || target === librationWatermark
    || target === exportLunations
    || target === exportDate
    || librationCustomControls.includes(target);
  const build = () => {
    let previewProgress = null;
    if (kindControl.value === previousKind && ['real-lunar-eclipse', 'real-solar-eclipse', 'solar-space-eclipse'].includes(kindControl.value)) {
      try {
        const previewRoot = preview.contentDocument?.querySelector('[data-real-lunar-eclipse], [data-real-solar-eclipse], [data-solar-space-eclipse]');
        const progressControl = preview.contentDocument?.querySelector('[data-eclipse-progress]');
        if (previewRoot?.dataset.eclipseProgress) previewProgress = Number(previewRoot.dataset.eclipseProgress);
        else if (progressControl) previewProgress = Number(progressControl.value) / 1000;
      } catch (error) {
        previewProgress = null;
      }
    }
    builder.querySelectorAll('[data-widget-options]').forEach((group) => { group.hidden = group !== activeOptions(); });
    const kind = Object.hasOwn(kinds, kindControl.value) ? kindControl.value : 'libration';
    if (presetsPanel) presetsPanel.hidden = kind !== 'lunar-scene';
    if (videoActions) videoActions.hidden = kind !== 'libration';
    if (previewFrame) previewFrame.dataset.aspect = kind === 'libration' ? 'libration' : kind === 'tides' ? 'tides' : kind === 'daily-motion' ? 'daily-motion' : 'default';
    const { filename, title } = kinds[kind];
    const parameters = new URLSearchParams(importedParameters[kind] || '');
    activeOptions()?.querySelectorAll('[data-option]').forEach((control) => parameters.set(control.dataset.option, control.value));
    if (kind === 'tides') parameters.set('v', '2');
    const previewParameters = new URLSearchParams(parameters);
    if (kind === 'libration') {
      previewParameters.set('admin_preview', '1');
      previewParameters.set('controls', '1');
    }
    if (Number.isFinite(previewProgress)) previewParameters.set('_preview_progress', String(previewProgress));
    const relativeUrl = `../../embeds/${filename}?${previewParameters}`;
    const publicUrl = `${publicBase}/embeds/${filename}?${parameters}`;
    const iframe = `<iframe src="${publicUrl}" title="${title}" loading="lazy" width="100%" height="${kind === 'tides' ? Math.round(parseFloat(getComputedStyle(builder).getPropertyValue('--lunar-tides-embed-height'))) || 1080 : kind === 'daily-motion' ? 680 : 560}" style="border:0${kind === 'libration' ? ';aspect-ratio:1;height:auto' : ''}" allowfullscreen></iframe>`;
    previewReady = false;
    preview.src = relativeUrl;
    urlOutput.value = publicUrl;
    iframeOutput.value = iframe;
    previousKind = kind;
  };
  let timer = null;
  const scheduleBuild = () => {
    window.clearTimeout(timer);
    timer = window.setTimeout(build, 180);
  };
  const importUrl = () => {
    let parsed;
    try { parsed = new URL(urlOutput.value.trim(), window.location.href); } catch (error) {
      if (copyStatus) copyStatus.textContent = 'La URL pegada no es válida.';
      return;
    }
    const match = Object.entries(kinds).find(([, definition]) => parsed.pathname.endsWith(`/embeds/${definition.filename}`));
    if (!match) {
      if (copyStatus) copyStatus.textContent = 'La URL no corresponde a uno de los widgets disponibles.';
      return;
    }
    const [kind] = match;
    kindControl.value = kind;
    const group = builder.querySelector(`[data-widget-options="${kind}"]`);
    const extras = new URLSearchParams(parsed.searchParams);
    if (kind === 'tides' && extras.get('v') !== '2') {
      if (['2', '3'].includes(extras.get('step'))) extras.set('step', String(Number(extras.get('step')) + 1));
    }
    if (kind === 'tides') extras.set('v', '2');
    group?.querySelectorAll('[data-option]').forEach((control) => {
      const key = control.dataset.option;
      if (!key || !extras.has(key)) return;
      const value = extras.get(key);
      if (control instanceof HTMLSelectElement && ![...control.options].some((option) => option.value === value)) return;
      control.value = value;
      extras.delete(key);
    });
    extras.delete('_preview_progress');
    importedParameters[kind] = extras.toString();
    updateZoomOutput();
    persistState();
    build();
    if (copyStatus) copyStatus.textContent = `Configuración cargada desde la URL de ${kinds[kind].title}.`;
  };
  let importTimer = null;
  urlOutput.addEventListener('input', () => {
    window.clearTimeout(importTimer);
    importTimer = window.setTimeout(importUrl, 350);
  });
  urlOutput.addEventListener('change', importUrl);
  builder.addEventListener('input', (event) => {
    if (event.target === urlOutput || isLibrationAppearanceControl(event.target)) return;
    persistState();
    scheduleBuild();
  });
  builder.addEventListener('change', (event) => {
    if (event.target === urlOutput || isLibrationAppearanceControl(event.target)) return;
    persistState();
    build();
  });
  librationProfile?.addEventListener('change', () => {
    persistState();
    if (!sendLibrationAppearance({ action: 'profile', value: librationProfile.value })) build();
  });
  librationOrientation?.addEventListener('change', () => {
    persistState();
    if (!sendLibrationAppearance({ action: 'orientation', value: librationOrientation.value })) build();
  });
  librationWatermark?.addEventListener('change', () => {
    persistState();
    if (!sendLibrationAppearance({ action: 'watermark', value: librationWatermark.value === '1' })) build();
  });
  exportLunations?.addEventListener('change', () => {
    persistState();
    updateExportDuration();
  });
  exportDate?.addEventListener('change', () => {
    persistState();
    sendLibrationAppearance({ action: 'dateOverlay', value: exportDate.value === '1' });
  });
  speedControl?.addEventListener('input', () => {
    exportSecondsPerLunation = null;
    updateExportDuration();
  });
  librationCustomControls.forEach((control) => control.addEventListener('input', () => {
    const key = control.dataset.librationAdminParam;
    if (!key) return;
    const value = control instanceof HTMLInputElement && control.type === 'checkbox' ? control.checked
      : control instanceof HTMLInputElement && control.type === 'color' || control instanceof HTMLSelectElement ? control.value
        : Number(control.value);
    if (librationProfile) librationProfile.value = 'custom';
    persistState();
    sendLibrationAppearance({ action: 'parameter', key, value });
  }));
  librationCustomReset?.addEventListener('click', () => sendLibrationAppearance({ action: 'reset' }));
  zoomControl?.addEventListener('input', updateZoomOutput);
  builder.querySelectorAll('[data-copy-target]').forEach((button) => button.addEventListener('click', async () => {
    const value = button.dataset.copyTarget === 'iframe' ? iframeOutput.value : urlOutput.value;
    try {
      await navigator.clipboard.writeText(value);
      if (copyStatus) copyStatus.textContent = button.dataset.copyTarget === 'iframe' ? 'Iframe copiado.' : 'URL copiada.';
    } catch (error) {
      const target = button.dataset.copyTarget === 'iframe' ? iframeOutput : urlOutput;
      target.focus();
      target.select();
      if (copyStatus) copyStatus.textContent = 'Seleccionamos el texto para que puedas copiarlo.';
    }
  }));
  let presets = [];
  const selectedPreset = () => presets.find((preset) => String(preset.id) === presetSelect?.value) || null;
  const updatePresetButtons = () => {
    const selected = selectedPreset();
    presetButtons.forEach((button) => {
      if (button.dataset.presetAction !== 'create') button.disabled = !selected;
    });
  };
  const renderPresets = (selectedId = '') => {
    if (!presetSelect) return;
    presetSelect.replaceChildren(new Option('Seleccionar preset…', ''));
    presets.forEach((preset) => presetSelect.add(new Option(preset.name, String(preset.id))));
    if (selectedId && presets.some((preset) => String(preset.id) === String(selectedId))) presetSelect.value = String(selectedId);
    updatePresetButtons();
  };
  const sceneConfiguration = () => {
    const configuration = {};
    builder.querySelectorAll('[data-widget-options="lunar-scene"] [data-option]').forEach((control) => { configuration[control.dataset.option] = control.value; });
    return configuration;
  };
  const applyPreset = (preset) => {
    const group = builder.querySelector('[data-widget-options="lunar-scene"]');
    group?.querySelectorAll('[data-option]').forEach((control) => {
      const value = preset.configuration?.[control.dataset.option];
      if (value === undefined) return;
      if (control instanceof HTMLSelectElement && ![...control.options].some((option) => option.value === String(value))) return;
      control.value = String(value);
    });
    if (presetName) presetName.value = preset.name || '';
    if (presetDescription) presetDescription.value = preset.description || '';
    persistState();
    build();
  };
  const loadPresets = async (selectedId = '') => {
    if (!presetsPanel) return;
    try {
      const response = await fetch('../api/lunar-scene-presets.php', { headers: { Accept: 'application/json' } });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error || 'No se pudieron cargar los presets.');
      presets = Array.isArray(result.presets) ? result.presets : [];
      renderPresets(selectedId);
    } catch (error) {
      if (presetStatus) presetStatus.textContent = error instanceof Error ? error.message : 'No se pudieron cargar los presets.';
    }
  };
  presetSelect?.addEventListener('change', () => {
    const preset = selectedPreset();
    updatePresetButtons();
    if (preset) {
      applyPreset(preset);
      if (presetStatus) presetStatus.textContent = `Preset “${preset.name}” cargado.`;
    }
  });
  presetButtons.forEach((button) => button.addEventListener('click', async () => {
    const action = String(button.dataset.presetAction || '');
    const selected = selectedPreset();
    if (action === 'delete' && selected && !window.confirm(`¿Eliminar el preset “${selected.name}”?`)) return;
    const form = new FormData();
    form.set('csrf_token', csrfToken);
    form.set('action', action);
    if (selected) form.set('id', String(selected.id));
    if (action === 'create' || action === 'update') {
      form.set('name', presetName?.value || '');
      form.set('description', presetDescription?.value || '');
      form.set('configuration', JSON.stringify(sceneConfiguration()));
    }
    presetButtons.forEach((candidate) => { candidate.disabled = true; });
    try {
      const response = await fetch('../api/lunar-scene-presets.php', { method: 'POST', body: form, headers: { Accept: 'application/json' } });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error || 'No se pudo completar la acción.');
      presets = Array.isArray(result.presets) ? result.presets : [];
      const nextId = result.preset?.id || '';
      renderPresets(nextId);
      if (result.preset) applyPreset(result.preset);
      else {
        if (presetName) presetName.value = '';
        if (presetDescription) presetDescription.value = '';
      }
      const messages = { create: 'Preset guardado.', update: 'Preset actualizado.', duplicate: 'Preset duplicado.', delete: 'Preset eliminado.' };
      if (presetStatus) presetStatus.textContent = messages[action] || 'Acción completada.';
    } catch (error) {
      if (presetStatus) presetStatus.textContent = error instanceof Error ? error.message : 'No se pudo completar la acción.';
      updatePresetButtons();
    }
  }));
  videoButtons.forEach((button) => button.addEventListener('click', () => {
    if (kindControl.value !== 'libration') return;
    videoButtons.forEach((candidate) => { candidate.disabled = true; });
    setLibrationAppearanceDisabled(true);
    pendingExport = {
      aspect: button.dataset.exportVideo === '9:16' ? '9:16' : '4:5',
      lunations: Math.max(1, Math.min(4, Number(exportLunations?.value) || 1)),
      dateOverlay: exportDate?.value === '1',
    };
    exportRequestSent = false;
    exportFallbackMessage = '';
    if (videoCancelButton) {
      videoCancelButton.hidden = false;
      videoCancelButton.disabled = false;
    }
    if (videoStatus) videoStatus.textContent = 'Preparando lunación y texturas para el video…';
    if (preview.contentDocument?.querySelector('[data-libration-state="ready"]')) {
      preview.contentWindow?.postMessage({ type: 'lunar-libration-export', ...pendingExport }, window.location.origin);
      exportRequestSent = true;
    }
  }));
  videoCancelButton?.addEventListener('click', () => {
    if (!exportRequestSent) {
      pendingExport = null;
      videoButtons.forEach((button) => { button.disabled = false; });
      videoCancelButton.hidden = true;
      setLibrationAppearanceDisabled(false);
      if (videoStatus) videoStatus.textContent = 'Exportación cancelada.';
      return;
    }
    videoCancelButton.disabled = true;
    if (videoStatus) videoStatus.textContent = 'Cancelando exportación…';
    preview.contentWindow?.postMessage({ type: 'lunar-libration-export-cancel' }, window.location.origin);
  });
  window.addEventListener('message', (event) => {
    if (event.origin !== window.location.origin || event.source !== preview.contentWindow) return;
    if (event.data?.type === 'lunar-libration-state' && kindControl.value === 'libration' && typeof event.data.search === 'string') {
      const parameters = new URLSearchParams(event.data.search);
      parameters.delete('admin_preview');
      const group = builder.querySelector('[data-widget-options="libration"]');
      group?.querySelectorAll('[data-option]').forEach((control) => {
        const key = control.dataset.option;
        if (!key || key === 'controls' || !parameters.has(key)) return;
        const value = parameters.get(key);
        if (!(control instanceof HTMLSelectElement) || [...control.options].some((option) => option.value === value)) control.value = value;
        parameters.delete(key);
      });
      importedParameters.libration = parameters.toString();
      updateLibrationOutput(event.data.search);
      syncLibrationAppearance(event.data);
      updateZoomOutput();
      persistState();
    }
    if (event.data?.type === 'lunar-libration-ready') {
      previewReady = true;
      sendLibrationAppearance({ action: 'dateOverlay', value: exportDate?.value === '1' });
      if (pendingExport) {
        preview.contentWindow?.postMessage({ type: 'lunar-libration-export', ...pendingExport }, window.location.origin);
        exportRequestSent = true;
      }
    }
    if (event.data?.type === 'lunar-libration-export-started') {
      pendingExport = null;
      const format = event.data.format === 'mp4' ? 'MP4/H.264' : 'WebM alternativo';
      const cycles = Math.max(1, Number(event.data.lunationCount) || 1);
      const duration = Number.isFinite(Number(event.data.duration))
        ? Number(event.data.duration)
        : estimatedSecondsPerLunation() * cycles;
      if (videoStatus) videoStatus.textContent = event.data.format === 'mp4'
        ? `Generando ${format}: ${cycles} ${cycles === 1 ? 'lunación' : 'lunaciones'}, ${formatDuration(duration)}… 0%`
        : `Grabando ${format}: ${cycles} ${cycles === 1 ? 'lunación' : 'lunaciones'}, ${formatDuration(duration)}…${exportFallbackMessage ? ` ${exportFallbackMessage}` : ''}`;
    }
    if (event.data?.type === 'lunar-libration-export-preparing') {
      const loaded = Math.max(0, Number(event.data.loaded) || 0);
      const total = Math.max(1, Number(event.data.total) || 1);
      if (videoStatus) videoStatus.textContent = `Preparando lunación ${loaded} de ${total}…`;
    }
    if (event.data?.type === 'lunar-libration-export-progress') {
      const percentage = Math.max(0, Math.min(100, Math.round(Number(event.data.progress || 0) * 100)));
      const format = event.data.format === 'mp4' ? 'MP4/H.264' : 'WebM alternativo';
      if (videoStatus) videoStatus.textContent = `Generando ${format}… ${percentage}%`;
    }
    if (event.data?.type === 'lunar-libration-export-fallback') {
      exportFallbackMessage = String(event.data.message || 'MP4/H.264 no está disponible. Se generará WebM.');
      if (videoStatus) videoStatus.textContent = exportFallbackMessage;
    }
    if (event.data?.type === 'lunar-libration-export-complete' && event.data.blob instanceof Blob) {
      exportRequestSent = false;
      const objectUrl = URL.createObjectURL(event.data.blob);
      const link = document.createElement('a');
      link.href = objectUrl;
      const extension = event.data.extension === 'mp4' ? 'mp4' : 'webm';
      const cycles = Math.max(1, Number(event.data.lunationCount) || 1);
      link.download = `libracion-lunar-${cycles}-lunacion${cycles === 1 ? '' : 'es'}-${event.data.aspect === '9:16' ? 'vertical' : 'feed'}.${extension}`;
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.setTimeout(() => URL.revokeObjectURL(objectUrl), 30000);
      videoButtons.forEach((button) => { button.disabled = false; });
      if (videoCancelButton) videoCancelButton.hidden = true;
      setLibrationAppearanceDisabled(false);
      if (videoStatus) videoStatus.textContent = `Video ${extension === 'mp4' ? 'MP4/H.264' : 'WebM alternativo'} generado y descargado.${extension === 'webm' && exportFallbackMessage ? ` ${exportFallbackMessage}` : ''}`;
      exportFallbackMessage = '';
    }
    if (event.data?.type === 'lunar-libration-export-canceled') {
      pendingExport = null;
      exportRequestSent = false;
      videoButtons.forEach((button) => { button.disabled = false; });
      if (videoCancelButton) videoCancelButton.hidden = true;
      setLibrationAppearanceDisabled(false);
      if (videoStatus) videoStatus.textContent = 'Exportación cancelada.';
      exportFallbackMessage = '';
    }
    if (event.data?.type === 'lunar-libration-export-error') {
      pendingExport = null;
      exportRequestSent = false;
      videoButtons.forEach((button) => { button.disabled = false; });
      if (videoCancelButton) videoCancelButton.hidden = true;
      setLibrationAppearanceDisabled(false);
      if (videoStatus) videoStatus.textContent = String(event.data.message || 'No se pudo exportar el video.');
      exportFallbackMessage = '';
    }
  });
  updateZoomOutput();
  updateExportDuration();
  loadPresets();
  build();
});
