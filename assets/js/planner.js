// Versioned, URL-only map state. Astronomical inputs use the existing PHP query contract.
const plannerReadMapState = (text) => {
  if (!text || text.length > 24000) return null;
  try {
    const state = JSON.parse(text);
    const point = (p) => Array.isArray(p) && p.length === 2
      && p.every((n) => typeof n === 'number' && Number.isFinite(n))
      && Math.abs(p[0]) <= 90 && Math.abs(p[1]) <= 180;
    if (state.v !== 1 || !point(state.center) || !Number.isInteger(state.zoom)
      || state.zoom < 0 || state.zoom > 19 || !Array.isArray(state.points)
      || state.points.length > 100 || !state.points.every(point)
      || !Array.isArray(state.hidden) || state.hidden.length > 60
      || !state.hidden.every((key) => /^[a-z_]+-(rise|instant|set)$/.test(key))) return null;
    return state;
  } catch { return null; }
};

const plannerShareUrl = (href, state, mapState) => {
  const url = new URL(href);
  url.search = new URLSearchParams({
    ...Object.fromEntries(['target','secondary','ra','dec','timezone'].filter(k=>url.searchParams.has(k)).map(k=>[k,url.searchParams.get(k)])),
    date: state.date, time: state.time, lat: state.latitude, lon: state.longitude,...(state.shareTimezone?{timezone:state.shareTimezone,elevation:state.elevation}:{}),
    plan: JSON.stringify(mapState),
  });
  url.hash = '';
  return url.href;
};

const plannerHasPendingChanges = (appliedKey, currentKey) => (
  appliedKey !== null && appliedKey !== currentKey
);

const plannerAppliedMomentSummary = (dateText, time, label, locationName) => (
  label
    ? `${dateText}, ${time} · ${label} · ${locationName}`
    : `Mostrando el cielo del ${dateText} a las ${time} desde ${locationName}.`
);

const plannerApplyCompleteMoment = (
  { date, time, label },
  { isBusy, setValues, markPending, apply },
  trigger = null,
) => {
  if (isBusy()) return false;
  setValues(date, time);
  markPending();
  apply(trigger, label);
  return true;
};

const plannerQuickMoments = (data) => ([
  ['sun', 'rise', '☀', 'Salida del Sol'],
  ['sun', 'set', '☀', 'Puesta del Sol'],
  ['moon', 'rise', '☾', 'Salida de la Luna'],
  ['moon', 'set', '☾', 'Puesta de la Luna'],
]).flatMap(([body, eventName, icon, label]) => {
  const event = data?.[body]?.[eventName];
  return event ? [{ body, icon, label, date: data.date, time: event.time.slice(0, 5) }] : [];
});

function mountAstroPlanner(root,config={}) {
  const abort=new AbortController(),listen=(node,type,fn,options={})=>node.addEventListener(type,fn,{...(typeof options==='boolean'?{capture:options}:options),signal:abort.signal});
  root.querySelectorId=id=>root.querySelector('#'+id);
  const form = root.querySelector('#planner-form');
  if(!form||form.dataset.mounted)return;form.dataset.mounted='1';
  const targetNames=JSON.parse(form.dataset.targets||'{"sun":"Sol","moon":"Luna"}'),targetIds=Object.keys(targetNames);
  const mapElement = root.querySelector('[data-directions-map]');
  const submitButton = root.querySelectorId('planner-submit');
  const useNowButton = root.querySelectorId('planner-use-now');
  const pending = root.querySelectorId('planner-pending');
  const loading = root.querySelectorId('planner-loading');
  const errorBox = root.querySelectorId('planner-error');
  const summary = root.querySelectorId('planner-summary');
  const featuredDate = root.querySelectorId('planner-featured-date');
  const featuredEnhancement = root.querySelectorId('planner-featured-enhancement');
  const featuredTrigger = root.querySelectorId('planner-featured-trigger');
  const featuredPanel = root.querySelectorId('planner-featured-panel');
  const featuredBackdrop = root.querySelectorId('planner-featured-backdrop');
  const featuredOptions = featuredPanel?.querySelector('.planner-featured-options');
  const quickTimes = root.querySelectorId('planner-quick-times');
  const quickTimeButtons = quickTimes?.querySelector('[data-quick-time-buttons]');
  const mapShell = root.querySelectorId('planner-map-shell');
  const mapOverlay = root.querySelectorId('planner-map-overlay');
  const mapOverlayTitle = root.querySelectorId('planner-map-overlay-title');
  const mapOverlayDetail = root.querySelectorId('planner-map-overlay-detail');
  const mapUpdateButton = root.querySelectorId('planner-map-update');
  const mapSpinner = mapOverlay?.querySelector('.planner-map-spinner');
  if (!form || !mapElement || !submitButton || typeof L === 'undefined' || typeof AstronomyMap === 'undefined') {
    if (errorBox) {
      errorBox.textContent = 'No se pudo cargar el mapa.';
      errorBox.hidden = false;
    }
    return;
  }

  const latitude = Number(form.dataset.latitude);
  const longitude = Number(form.dataset.longitude);
  const timezone = form.dataset.timezone;
  const locationName = form.dataset.locationName;
  const observerMap = AstronomyMap.createObserverMap(mapElement, latitude, longitude, { zoom: 12 });
  if (!observerMap) return;
  const { map } = observerMap;
  const shareButton = root.querySelectorId('planner-share');
  const referenceButton = root.querySelectorId('planner-add-reference');
  const shareStatus = root.querySelectorId('planner-share-status');
  const mapParameter = new URL(window.location.href).searchParams.get('plan');
  const restoredMapState = plannerReadMapState(mapParameter);
  if (mapParameter !== null && !restoredMapState) {
    shareStatus.textContent = 'El enlace contiene un estado de mapa inválido. Podés continuar con la planificación disponible.';
  }
  const references = new Set();
  const numberReferences = () => {
    Array.from(references).forEach((marker, index) => {
      marker.setIcon(L.divIcon({
        className: 'planner-reference-marker',
        html: `<span><b>${index + 1}</b></span>`, iconSize: [28, 28], iconAnchor: [14, 14],
      }));
      marker.bindTooltip(`Referencia ${index + 1} · tocar para eliminar`, { direction: 'top' });
    });
  };
  const addReference = (point) => {
    const marker = L.marker(point, { draggable: true, title: 'Referencia (tocar para eliminar)' }).addTo(map);
    references.add(marker);
    marker.on('click', () => {
      if (requestInProgress) return;
      map.removeLayer(marker);
      references.delete(marker);
      numberReferences();
      clearLayers();
      requestDirections();
    });
    marker.on('dragend', () => { clearLayers(); requestDirections(); });
    numberReferences();
  };
  restoredMapState?.points.forEach(addReference);
  const layerToggles = Array.from(root.querySelectorAll('[data-layer-toggle]'));
  if (restoredMapState) layerToggles.forEach((toggle) => {
    toggle.checked = !restoredMapState.hidden.includes(toggle.dataset.layerToggle);
  });
  referenceButton && listen(referenceButton,'click', () => {
    if (requestInProgress) return;
    const active = referenceButton.getAttribute('aria-pressed') !== 'true';
    pickLocationButton?.setAttribute('aria-pressed', 'false');
    referenceButton.setAttribute('aria-pressed', String(active));
    shareStatus.textContent = active ? 'Tocá el mapa para marcar una referencia.' : '';
  });
  map.on('click', (event) => {
    if (requestInProgress || mapShell?.dataset.mapState !== 'updated') return;
    if (pickLocationButton?.getAttribute('aria-pressed') === 'true') {
      applyLocation(event.latlng.lat, event.latlng.wrap().lng);
      return;
    }
    if (referenceButton?.getAttribute('aria-pressed') !== 'true') return;
    if (references.size >= 100) {
      shareStatus.textContent = 'Podés marcar hasta 100 referencias.';
      return;
    }
    addReference(event.latlng);
    referenceButton.setAttribute('aria-pressed', 'false');
    shareStatus.textContent = 'Referencia agregada.';
    requestDirections();
  });
  let restoredViewApplied = false;
  const layers = new Map();
  let appliedKey = null;
  let appliedData = null;
  let appliedReferences = [];
  const directionsCache = new Map();
  let activeController = null;
  let requestInProgress = false;
  let appliedMomentLabel = null;
  const visualDistanceMetres = 12000;

  const styles = {
    'sun-rise': { color: '#ffd36a', weight: 2, dashArray: '2 7', label: '☀ Salida' },
    'sun-instant': { color: '#ff9f43', weight: 3, label: '☀ Posición' },
    'sun-set': { color: '#e8793e', weight: 2, dashArray: '10 7', label: '☀ Puesta' },
    'moon-rise': { color: '#8438c7', weight: 2, dashArray: '2 7', label: '☾ Salida' },
    'moon-instant': { color: '#b51c91', weight: 3, label: '☾ Posición' },
    'moon-set': { color: '#5030a6', weight: 2, dashArray: '10 7', label: '☾ Puesta' },
  };
  for(const [i,id]of targetIds.entries())for(const ev of ['rise','instant','set'])if(!styles[id+'-'+ev])styles[id+'-'+ev]={color:['#79b8dd','#e7b96b','#c399d7'][i%3],weight:ev==='instant'?3:2,dashArray:ev==='instant'?null:'4 6',label:targetNames[id]+' · '+ev};
  const formatNumber = (value) => Number(value).toLocaleString('es-AR', {
    minimumFractionDigits: 1, maximumFractionDigits: 1,
  });
  const formatClock = (value) => value ? value.slice(0, 5) : '—';
  const dateLabel = (value) => {
    const [year, month, day] = value.split('-').map(Number);
    return new Intl.DateTimeFormat('es-AR', { dateStyle: 'long', timeZone: 'UTC' })
      .format(new Date(Date.UTC(year, month - 1, day)));
  };
  const compactDate = (value) => value.split('-').reverse().join('/');
  const mapInteractionHandlers = [
    'dragging', 'touchZoom', 'doubleClickZoom', 'scrollWheelZoom', 'boxZoom', 'keyboard',
  ];
  const setMapInteractions = (enabled) => {
    mapInteractionHandlers.forEach((name) => {
      const handler = map[name];
      if (handler && typeof handler[enabled ? 'enable' : 'disable'] === 'function') {
        handler[enabled ? 'enable' : 'disable']();
      }
    });
    references.forEach((marker) => {
      if (enabled) marker.dragging.enable();
      else marker.dragging.disable();
    });
    if (referenceButton) referenceButton.disabled = !enabled;
    if (pickLocationButton) pickLocationButton.disabled = !enabled;
    mapElement.querySelectorAll('.leaflet-control a, .leaflet-control button').forEach((control) => {
      if (!enabled) {
        if (!control.hasAttribute('data-planner-tabindex')) {
          control.dataset.plannerTabindex = control.getAttribute('tabindex') ?? '';
        }
        control.setAttribute('tabindex', '-1');
        control.setAttribute('aria-disabled', 'true');
      } else {
        const previous = control.dataset.plannerTabindex;
        if (previous === undefined || previous === '') control.removeAttribute('tabindex');
        else control.setAttribute('tabindex', previous);
        control.removeAttribute('aria-disabled');
        delete control.dataset.plannerTabindex;
      }
    });
  };
  const setMapState = (state) => {
    if (!mapShell || !mapOverlay || !mapOverlayTitle || !mapOverlayDetail || !mapUpdateButton || !mapSpinner) return;
    mapShell.dataset.mapState = state;
    const updated = state === 'updated';
    mapOverlay.hidden = updated;
    setMapInteractions(updated);
    mapSpinner.hidden = state !== 'loading';
    mapUpdateButton.hidden = state === 'loading';
    mapUpdateButton.disabled = state === 'loading';
    if (state === 'pending') {
      mapOverlayTitle.textContent = 'Hay cambios sin aplicar';
      mapOverlayDetail.textContent = appliedData
        ? `El mapa todavía muestra el ${compactDate(appliedData.date)} a las ${appliedData.time.slice(0, 5)}.`
        : 'Confirmá la fecha y la hora para actualizar el mapa.';
      mapUpdateButton.textContent = 'Actualizar mapa';
    } else if (state === 'loading') {
      mapOverlayTitle.textContent = 'Actualizando mapa…';
      mapOverlayDetail.textContent = appliedData
        ? 'Mientras tanto se conservan los datos anteriores.'
        : 'Estamos cargando las direcciones.';
    } else if (state === 'error') {
      mapOverlayTitle.textContent = 'No se pudo actualizar';
      mapOverlayDetail.textContent = appliedData
        ? 'Se siguen mostrando los datos anteriores.'
        : 'No fue posible cargar las direcciones.';
      mapUpdateButton.textContent = 'Reintentar';
      mapUpdateButton.hidden = false;
      mapUpdateButton.disabled = false;
    }
  };
  const queryState = () => ({
    ...Object.fromEntries(['target','secondary','ra','dec'].filter(k=>form.elements[k]).map(k=>[k,form.elements[k].value])),
    date: form.elements.date.value,
    time: form.elements.time.value,
    latitude,
    longitude,
    timezone,
    ...(form.dataset.profile==='general'?{shareTimezone:timezone,elevation:form.dataset.elevation}:{}),
  });
  const referencePoints = () => Array.from(references, (marker) => {
    const point = marker.getLatLng().wrap();
    return [point.lat, point.lng];
  });
  const stateKey = (state) => JSON.stringify([state, referencePoints()]);
  const updateDirty = () => {
    const isPending = plannerHasPendingChanges(appliedKey, stateKey(queryState()));
    pending.hidden = !isPending;
    if (!requestInProgress) {
      setMapState(isPending ? 'pending' : 'updated');
      if (!isPending && appliedKey !== null) errorBox.hidden = true;
    }
    if (quickTimes) {
      quickTimes.hidden = !appliedData || form.elements.date.value !== appliedData.date;
    }
  };
  listen(form.elements.date,'input', updateDirty);
  listen(form.elements.time,'input', updateDirty);

  const zonedNow = () => {
    const effectiveNow = globalThis.siteTimeContext?.simulated
      ? new Date(globalThis.siteTimeContext.now)
      : new Date();
    const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', {
      timeZone: timezone,
      year: 'numeric', month: '2-digit', day: '2-digit',
      hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
    }).formatToParts(effectiveNow).filter((part) => part.type !== 'literal').map((part) => [part.type, part.value]));
    return { date: `${parts.year}-${parts.month}-${parts.day}`, time: `${parts.hour}:${parts.minute}` };
  };
  featuredDate && listen(featuredDate,'change', () => {
    if (!featuredDate.value) return;
    form.elements.date.value = featuredDate.value;
    updateDirty();
  });

  const setupFeaturedPicker = () => {
    if (!featuredDate || featuredDate.disabled || featuredDate.options.length <= 1
      || !featuredEnhancement || !featuredTrigger || !featuredPanel || !featuredOptions || !featuredBackdrop) return;
    const closeButtons = featuredPanel.querySelectorAll('[data-featured-close]');
    const close = (restoreFocus = true) => {
      featuredPanel.hidden = true;
      featuredBackdrop.hidden = true;
      featuredTrigger.setAttribute('aria-expanded', 'false');
      document.body.classList.remove('featured-picker-open');
      if (restoreFocus) featuredTrigger.focus();
    };
    const open = () => {
      featuredPanel.hidden = false;
      featuredBackdrop.hidden = false;
      featuredTrigger.setAttribute('aria-expanded', 'true');
      document.body.classList.add('featured-picker-open');
      const selected = featuredOptions.querySelector(`[data-featured-date="${featuredDate.value}"]`);
      (selected || featuredOptions.querySelector('[data-featured-date]'))?.focus();
    };
    Array.from(featuredDate.children).forEach((group) => {
      if (!(group instanceof HTMLOptGroupElement)) return;
      const section = document.createElement('section');
      section.className = 'planner-featured-group';
      const heading = document.createElement('h4');
      heading.textContent = group.label;
      section.append(heading);
      const list = document.createElement('div');
      list.className = 'planner-featured-group-list';
      Array.from(group.children).forEach((option, index) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.dataset.featuredDate = option.value;
        button.textContent = option.textContent;
        if (index >= 8) {
          button.hidden = true;
          button.dataset.featuredExtra = 'true';
        }
        listen(button,'click', () => {
          featuredDate.value = option.value;
          featuredDate.dispatchEvent(new Event('change', { bubbles: true }));
          featuredTrigger.textContent = option.textContent;
          close();
        });
        list.append(button);
      });
      section.append(list);
      if (group.children.length > 8) {
        const more = document.createElement('button');
        more.type = 'button';
        more.className = 'planner-featured-more';
        more.textContent = `Ver más (${group.children.length - 8})`;
        listen(more,'click', () => {
          list.querySelectorAll('[data-featured-extra]').forEach((item) => { item.hidden = false; });
          more.remove();
        });
        section.append(more);
      }
      featuredOptions.append(section);
    });
    featuredDate.classList.add('is-enhanced');
    featuredEnhancement.hidden = false;
    listen(featuredTrigger,'click', () => (
      featuredTrigger.getAttribute('aria-expanded') === 'true' ? close() : open()
    ));
    listen(featuredBackdrop,'click', () => close());
    closeButtons.forEach((button) => listen(button,'click', () => close()));
    listen(document,'keydown', (event) => {
      if (event.key === 'Escape' && !featuredPanel.hidden) {
        event.preventDefault();
        close();
      }
    });
  };
  setupFeaturedPicker();

  const clearLayers = () => {
    layers.forEach((layer) => map.removeLayer(layer));
    layers.clear();
  };
  const addDirection = (key, azimuth, origin, referenceIndex = null) => {
    const endpoint = AstronomyMap.destinationPoint(origin.latitude, origin.longitude, azimuth, visualDistanceMetres);
    const style = styles[key];
    const path = [[origin.latitude, origin.longitude], endpoint];
    const options = { weight: style.weight, dashArray: style.dashArray || null, opacity: 1 };
    const line = L.polyline(path, {
      ...options, color: style.color, className: `planner-direction planner-direction--${key}`,
    }).bindTooltip(`${referenceIndex === null ? 'Observador' : `Referencia ${referenceIndex + 1}`} · ${style.label} · ${formatNumber(azimuth)}°`, {
      permanent: referenceIndex === null, direction: 'center',
    });
    let group = layers.get(key);
    if (!group) {
      group = L.layerGroup();
      layers.set(key, group);
      const toggle = root.querySelector(`[data-layer-toggle="${key}"]`);
      if (!toggle || toggle.checked) group.addTo(map);
    }
    group.addLayer(line);
  };
  const renderDirections = (data, referenceIndex = null) => {
    for (const bodyKey of targetIds) {
      const body = data[bodyKey];
      if (body.rise) addDirection(`${bodyKey}-rise`, body.rise.azimuth_degrees, data.observer, referenceIndex);
      if (body.instant.above_horizon) addDirection(`${bodyKey}-instant`, body.instant.azimuth_degrees, data.observer, referenceIndex);
      if (body.set) addDirection(`${bodyKey}-set`, body.set.azimuth_degrees, data.observer, referenceIndex);
    }
  };
  const eventMarkup = (bodyLabel, eventLabel, value, eventName) => value
    ? `<div><dt>${eventLabel}</dt><dd>${formatClock(value.time)} · Azimut ${formatNumber(value.azimuth_degrees)}°</dd></div>`
    : `<div><dt>${eventLabel}</dt><dd>${bodyLabel} no ${eventName} durante este día civil.</dd></div>`;
  const renderBody = (bodyKey, bodyLabel, eventBodyLabel, body, selectedTime) => {
    const target = root.querySelector(`[data-body-results="${bodyKey}"]`);
    const instant = body.instant;
    target.innerHTML = `<dl>
      ${eventMarkup(bodyLabel, `Salida ${eventBodyLabel}`, body.rise, 'sale')}
      <div><dt>${bodyLabel} a las ${selectedTime}</dt><dd>Azimut ${formatNumber(instant.azimuth_degrees)}° · Altura ${formatNumber(instant.altitude_degrees)}°<br>${instant.above_horizon ? 'Visible sobre el horizonte' : `${bodyLabel} está debajo del horizonte a esta hora.`}</dd></div>
      ${eventMarkup(bodyLabel, `Puesta ${eventBodyLabel}`, body.set, 'se pone')}
    </dl>`;
  };
  const renderQuickTimes = (data) => {
    if (!quickTimes || !quickTimeButtons) return;
    quickTimeButtons.replaceChildren();
    plannerQuickMoments(data).forEach(({ body, icon, label, date, time }) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = `planner-quick-time planner-quick-time--${body}`;
      button.innerHTML = `<span aria-hidden="true">${icon}</span><span>${label}</span><strong>${time}</strong>`;
      const isApplied = appliedMomentLabel === label;
      button.classList.toggle('is-applied', isApplied);
      button.setAttribute('aria-pressed', isApplied ? 'true' : 'false');
      listen(button,'click', () => {
        applyCompleteMoment(date, time, label, button);
      });
      quickTimeButtons.append(button);
    });
    quickTimes.hidden = quickTimeButtons.childElementCount === 0;
  };
  const render = (data) => {
    clearLayers();
    renderDirections(data);
    appliedReferences.forEach((reference, index) => renderDirections(reference, index));
    for (const bodyKey of targetIds) {
      const body = data[bodyKey];
      renderBody(
        bodyKey,
        form.dataset.profile==='general'?targetNames[bodyKey]:(bodyKey==='sun'?'El Sol':'La Luna'),
        form.dataset.profile==='general'?'de '+targetNames[bodyKey]:(bodyKey==='sun'?'del Sol':'de la Luna'),
        body,
        data.time.slice(0, 5),
      );
    }
    summary.textContent = plannerAppliedMomentSummary(
      dateLabel(data.date),
      data.time.slice(0, 5),
      appliedMomentLabel,
      locationName,
    );
    renderQuickTimes(data);
    useNowButton?.classList.toggle('is-applied', appliedMomentLabel === 'Ahora');
    useNowButton?.setAttribute('aria-pressed', appliedMomentLabel === 'Ahora' ? 'true' : 'false');
    if (featuredDate) featuredDate.selectedIndex = 0;
    if (featuredTrigger) featuredTrigger.textContent = 'Elegir fecha destacada…';
    if (restoredMapState && !restoredViewApplied) {
      map.setView(restoredMapState.center, restoredMapState.zoom);
      restoredViewApplied = true;
    }
  };

  root.querySelectorAll('[data-layer-toggle]').forEach((toggle) => {
    listen(toggle,'change', () => {
      const layer = layers.get(toggle.dataset.layerToggle);
      if (!layer) return;
      toggle.checked ? layer.addTo(map) : map.removeLayer(layer);
    });
  });

  const requestDirections = async (trigger = submitButton, momentLabel = null) => {
    if (requestInProgress || !form.reportValidity()) return;
    const state = queryState();
    const key = stateKey(state);
    if (key === appliedKey && appliedData) {
      appliedMomentLabel = momentLabel;
      render(appliedData);
      pending.hidden = true;
      setMapState('updated');
      return;
    }
    activeController?.abort();
    activeController = new AbortController();
    const controller = activeController;
    requestInProgress = true;
    submitButton.disabled = true;
    useNowButton.disabled = true;
    quickTimeButtons?.querySelectorAll('button').forEach((button) => { button.disabled = true; });
    trigger?.classList.add('is-applying');
    mapUpdateButton.disabled = true;
    loading.hidden = false;
    errorBox.hidden = true;
    setMapState('loading');
    try {
      const fetchDirections = async (observer) => {
        controller.signal.throwIfAborted();
        const params = { ...state, latitude: observer[0], longitude: observer[1] };
        const cacheKey = JSON.stringify(params);
        if (directionsCache.has(cacheKey)) return directionsCache.get(cacheKey);
        const url = new URL(form.dataset.directionsUrl||'astronomy-directions.php', window.location.href);
        url.search = new URLSearchParams(params);
        const response = await fetch(url, { signal: controller.signal, cache: 'no-store' });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || 'No se pudieron cargar las direcciones.');
        if (directionsCache.size >= 200) directionsCache.delete(directionsCache.keys().next().value);
        directionsCache.set(cacheKey, data);
        return data;
      };
      const points = referencePoints();
      const data = await fetchDirections([latitude, longitude]);
      // Keep all observers at the same wall time AND timezone: one physical instant.
      // Limit concurrency so a shared URL cannot launch 100 simultaneous requests.
      const referenceData = new Array(points.length);
      let next = 0;
      await Promise.all(Array.from({ length: Math.min(4, points.length) }, async () => {
        while (next < points.length) {
          const index = next++;
          referenceData[index] = await fetchDirections(points[index]);
        }
      }));
      appliedReferences = referenceData;
      appliedData = data;
      appliedKey = key;
      appliedMomentLabel = momentLabel;
      render(data);
      const stillMatches = stateKey(queryState()) === appliedKey;
      pending.hidden = stillMatches;
      setMapState(stillMatches ? 'updated' : 'pending');
      if (trigger === mapUpdateButton && stillMatches) submitButton.focus();
    } catch (error) {
      controller.abort();
      if (error.name !== 'AbortError') {
        const remainsPending = plannerHasPendingChanges(appliedKey, stateKey(queryState()));
        if (appliedKey !== null && !remainsPending) {
          errorBox.hidden = true;
          pending.hidden = true;
          setMapState('updated');
        } else {
          errorBox.textContent = error.message || 'No se pudieron cargar las direcciones.';
          errorBox.hidden = false;
          pending.hidden = appliedKey === null;
          setMapState('error');
          if (trigger === mapUpdateButton) mapUpdateButton.focus();
        }
      }
    } finally {
      requestInProgress = false;
      submitButton.disabled = false;
      useNowButton.disabled = false;
      quickTimeButtons?.querySelectorAll('button').forEach((button) => { button.disabled = false; });
      trigger?.classList.remove('is-applying');
      mapUpdateButton.disabled = false;
      loading.hidden = true;
    }
  };
  const applyCompleteMoment = (date, time, label, trigger) => {
    plannerApplyCompleteMoment(
      { date, time, label },
      {
        isBusy: () => requestInProgress,
        setValues: (selectedDate, selectedTime) => {
          form.elements.date.value = selectedDate;
          form.elements.time.value = selectedTime;
        },
        markPending: updateDirty,
        apply: requestDirections,
      },
      trigger,
    );
  };
  useNowButton?.setAttribute('aria-pressed', 'false');
  useNowButton && listen(useNowButton,'click', () => {
    const now = zonedNow();
    applyCompleteMoment(now.date, now.time, 'Ahora', useNowButton);
  });
  listen(form,'submit', (event) => {
    event.preventDefault();
    if(form.elements.target){const u=new URL(sharedUrl());for(const k of ['target','secondary','ra','dec'])u.searchParams.set(k,form.elements[k].value);window.location.assign(u);return;}
    requestDirections(submitButton);
  });
  const sharedUrl = (observer = queryState(), recenter = false) => {
    const center = map.getCenter().wrap();
    return plannerShareUrl(window.location.href, observer, {
      v: 1, center: recenter ? [Number(observer.latitude), Number(observer.longitude)] : [center.lat, center.lng],
      zoom: map.getZoom(), points: referencePoints(),
      hidden: layerToggles.filter((toggle) => !toggle.checked).map((toggle) => toggle.dataset.layerToggle),
    });
  };
  const locationStatus = root.querySelectorId('planner-location-status');
  const customLocation = root.querySelectorId('planner-custom-location');
  const pickLocationButton = root.querySelectorId('planner-pick-location');
  const applyLocation = (lat, lon, usual = false) => {
    if (!form.reportValidity()) return;
    const latitude = Number(lat);
    const longitude = Number(lon);
    if (!Number.isFinite(latitude) || !Number.isFinite(longitude)
      || Math.abs(latitude) > 90 || Math.abs(longitude) > 180) {
      locationStatus.textContent = 'Revisá las coordenadas de la ubicación.';
      return;
    }
    const url = new URL(sharedUrl({ ...queryState(), latitude, longitude }, true));
    if (usual) { url.searchParams.delete('lat'); url.searchParams.delete('lon'); }
    window.location.assign(url.href);
  };
  root.querySelectorAll('[name="planner-location-mode"]').forEach((radio) => {
    listen(radio,'change', () => {
      const usual = radio.value === 'usual';
      customLocation.hidden = usual;
      pickLocationButton.setAttribute('aria-pressed', 'false');
      if (usual) applyLocation(form.dataset.usualLatitude, form.dataset.usualLongitude, true);
    });
  });
  root.querySelectorId('planner-location-coordinates')?.addEventListener('submit', (event) => {
    event.preventDefault();
    const fields = event.currentTarget.elements;
    applyLocation(fields.latitude.value, fields.longitude.value);
  });
  pickLocationButton && listen(pickLocationButton,'click', () => {
    const active = pickLocationButton.getAttribute('aria-pressed') !== 'true';
    pickLocationButton.setAttribute('aria-pressed', String(active));
    referenceButton.setAttribute('aria-pressed', 'false');
    locationStatus.textContent = active ? 'Tocá el mapa para elegir el observador principal.' : '';
    if (active) mapElement.scrollIntoView({ behavior: 'smooth', block: 'center' });
  });
  root.querySelectorId('planner-location-search')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const searchForm = event.currentTarget;
    const button = searchForm.querySelector('button');
    button.disabled = true;
    locationStatus.textContent = 'Buscando localidad…';
    try {
      const url = new URL('https://nominatim.openstreetmap.org/search');
      url.search = new URLSearchParams({ format: 'jsonv2', q: searchForm.elements.place.value.trim(), limit: 1, 'accept-language': 'es' });
      const response = await fetch(url, { headers: { Accept: 'application/json' } });
      const results = response.ok ? await response.json() : [];
      if (!results.length) throw new Error('No encontramos esa localidad.');
      applyLocation(results[0].lat, results[0].lon);
    } catch {
      locationStatus.textContent = 'No se pudo encontrar la localidad. Podés usar el mapa o las coordenadas.';
    } finally {
      button.disabled = false;
    }
  });
  shareButton && listen(shareButton,'click', async () => {
    if (!form.reportValidity()) return;
    const url = sharedUrl();
    const fallback = root.querySelectorId('planner-share-fallback');
    const output = root.querySelectorId('planner-share-url');
    output.value = url;
    try {
      await navigator.clipboard.writeText(url);
      fallback.hidden = true;
      shareStatus.textContent = 'Enlace de la planificación copiado.';
    } catch {
      fallback.hidden = false;
      output.focus();
      output.select();
      shareStatus.textContent = 'Copiá el enlace seleccionado para compartir la planificación.';
    }
  });
  mapUpdateButton && listen(mapUpdateButton,'click', () => requestDirections(mapUpdateButton));
  requestDirections();
  return root.astroPlanner={destroy(){activeController?.abort();abort.abort();map.remove();delete form.dataset.mounted;}};
}
globalThis.AstroPlanner={mount:mountAstroPlanner};
document.addEventListener('DOMContentLoaded',()=>{const root=document.querySelector('.planner-page');if(root)mountAstroPlanner(root)});
