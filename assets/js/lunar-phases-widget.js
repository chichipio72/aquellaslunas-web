(() => {
  'use strict';
  const root = document.querySelector('[data-phase-widget]');
  if (!root) return;
  const find = key => root.querySelector(`[data-phase-${key}]`);
  const orbit = find('orbit'), moon = find('moon'), slider = find('slider'), toggle = find('toggle');
  const names = ['Luna nueva', 'Luna creciente', 'Cuarto creciente', 'Gibosa creciente', 'Luna llena', 'Gibosa menguante', 'Cuarto menguante', 'Luna menguante'];
  const params = new URLSearchParams(location.search);
  const hemisphere = ['north', 'south'].includes(params.get('hemisphere')) ? params.get('hemisphere') : root.dataset.hemisphere;
  root.dataset.hemisphere = hemisphere;
  find('hemisphere').textContent = hemisphere === 'south' ? 'hemisferio sur' : 'hemisferio norte';
  let angle = Math.max(0, Math.min(360, Number(params.get('angle')) || 0));
  let playing = params.get('autoplay') !== '0' && !matchMedia('(prefers-reduced-motion: reduce)').matches;
  let previous = null, hold = angle % 90 === 0 ? 1000 : 0, frame = null, dragging = false;
  const speedValue = Number(params.get('speed'));
  const speed = Number.isFinite(speedValue) && speedValue > 0 ? Math.max(.25, Math.min(4, speedValue)) : 1;
  const observerTimes = ['Mediodía', 'Atardecer', 'Medianoche', 'Amanecer'];
  function renderObserver() {
    // Orbital view is from the north: at the upper limb, prograde daily motion
    // would carry a site out of sunlight (sunset); at the lower limb, into it.
    // We only place a static observer at each phase, never animate daily rotation.
    const cardinal = Math.abs(angle / 90 - Math.round(angle / 90)) < 1e-8;
    const visible = cardinal && (hold > 0 || !playing);
    const observer = find('observer'), line = find('observer-line');
    observer.setAttribute('visibility', visible ? 'visible' : 'hidden');
    line.setAttribute('visibility', visible ? 'visible' : 'hidden');
    find('sight').setAttribute('visibility', visible ? 'hidden' : 'visible');
    const caption = visible ? `Observador · ${observerTimes[Math.round(angle / 90) % 4]}` : '';
    if (find('observer-caption').textContent !== caption) find('observer-caption').textContent = caption;
    if (!visible) return;
    const radians = angle * Math.PI / 180;
    // Keep the person legible in short, narrow embeds; feet stay on the surface.
    const scale = Math.max(1, Math.min(3, .9 / (orbit.getScreenCTM()?.a || 1)));
    observer.setAttribute('transform', `translate(190 170) rotate(${90 - angle}) translate(0 -28) scale(${scale})`);
    const start = 28 + 19 * scale;
    line.setAttribute('x1', 190 + start * Math.cos(radians));
    line.setAttribute('y1', 170 - start * Math.sin(radians));
    line.setAttribute('x2', 190 + 96 * Math.cos(radians));
    line.setAttribute('y2', 170 - 96 * Math.sin(radians));
  }
  function render() {
    const radians = angle * Math.PI / 180;
    const cosine = Math.cos(radians);
    const illumination = (1 - cosine) / 2;
    const normalized = angle % 360;
    const nearest = Math.round(normalized / 90) * 90;
    const name = Math.abs(normalized - nearest) < .05 ? names[(nearest / 45) % 8] : names[Math.floor(normalized / 90) * 2 + 1];
    moon.setAttribute('transform', `translate(${190 + 112 * cosine} ${170 - 112 * Math.sin(radians)})`);
    find('sight').setAttribute('x2', 190 + 112 * cosine);
    find('sight').setAttribute('y2', 170 - 112 * Math.sin(radians));
    // Orthographic sphere: at each y, the limb is sqrt(1-y²) and
    // the terminator is cos(elongation)*sqrt(1-y²). No light on the night side.
    const side = (angle <= 180 ? 1 : -1) * (hemisphere === 'south' ? -1 : 1);
    const points = [];
    for (let i = 0; i <= 180; i++) {
      const t = Math.PI * i / 180;
      points.push(`${150 + side * 112 * Math.sin(t)},${150 - 112 * Math.cos(t)}`);
    }
    for (let i = 180; i >= 0; i--) {
      const t = Math.PI * i / 180;
      points.push(`${150 + side * 112 * cosine * Math.sin(t)},${150 - 112 * Math.cos(t)}`);
    }
    find('lit').setAttribute('d', illumination < 1e-10 ? '' : `M${points.join('L')}Z`);
    const percent = Math.round(illumination * 100);
    find('name').textContent = name;
    find('percent').textContent = `≈ ${percent} % iluminada`;
    find('disk').setAttribute('aria-label', `${name}, ${percent} por ciento iluminada`);
    slider.value = angle;
    slider.setAttribute('aria-valuetext', `${name}, ${percent} % iluminada`);
    root.dataset.angle = angle;
    root.dataset.illumination = illumination;
    renderObserver();
  }
  function tick(now) {
    frame = null;
    const delta = previous === null ? 0 : Math.min(80, now - previous);
    previous = now;
    if (hold > 0) { hold = Math.max(0, hold - delta); renderObserver(); }
    else {
      if (angle >= 360) angle = 0;
      const next = (Math.floor(angle / 90) + 1) * 90;
      angle += delta * .012 * speed;
      if (angle >= next) { angle = next; hold = 1000; }
      render();
    }
    if (playing && !document.hidden) frame = requestAnimationFrame(tick);
  }
  function updatePlayback() {
    cancelAnimationFrame(frame); frame = null; previous = null;
    toggle.textContent = playing ? 'Pausar' : 'Reproducir';
    toggle.setAttribute('aria-pressed', String(playing));
    renderObserver();
    if (playing && !document.hidden) frame = requestAnimationFrame(tick);
  }
  toggle.disabled = slider.disabled = false;
  toggle.addEventListener('click', () => { playing = !playing; updatePlayback(); });
  function seek(value) { playing = false; hold = 0; angle = value; updatePlayback(); render(); }
  slider.addEventListener('input', () => seek(Number(slider.value)));
  function drag(event) {
    const point = new DOMPoint(event.clientX, event.clientY).matrixTransform(orbit.getScreenCTM().inverse());
    seek((Math.atan2(170 - point.y, point.x - 190) * 180 / Math.PI + 360) % 360);
  }
  orbit.addEventListener('pointerdown', event => {
    if (!event.target.closest('[data-phase-moon]')) return;
    dragging = true; orbit.setPointerCapture(event.pointerId); drag(event);
  });
  orbit.addEventListener('pointermove', event => { if (dragging) drag(event); });
  ['pointerup', 'pointercancel', 'lostpointercapture'].forEach(type => orbit.addEventListener(type, () => { dragging = false; }));
  document.addEventListener('visibilitychange', updatePlayback);
  new ResizeObserver(renderObserver).observe(orbit);
  render(); updatePlayback();
})();
