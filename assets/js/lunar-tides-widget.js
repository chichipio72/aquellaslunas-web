document.querySelectorAll('[data-tides-widget]').forEach((widget) => {
  const links = [...widget.querySelectorAll('[data-tides-step]')];
  const previous = widget.querySelector('[data-tides-previous]');
  const next = widget.querySelector('[data-tides-next]');
  const mainSteps = [1, 3, 4];
  let lastMainStep = mainSteps.includes(Number(widget.dataset.step)) ? Number(widget.dataset.step) : 1;
  const returnLink = widget.querySelector('[data-tides-return]');
  const orbitOcean = widget.querySelector('[data-orbit-ocean]');
  const orbitPeriodSeconds = 12;
  const orbitToggle = widget.querySelector('[data-orbit-toggle]');
  const earth = widget.querySelector('[data-orbit-earth]');
  const moon = widget.querySelector('[data-orbit-moon]');
  const axis = widget.querySelector('[data-orbit-axis]');
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  let wantsMotion = !reducedMotion.matches;
  let animationFrame = null;
  let previousTime = null;
  let angle = 0;
  const renderOrbit = () => {
    // Esquema circular de dos cuerpos en oposición y con la misma velocidad angular.
    // La Tierra sólo se traslada. El óvalo independiente gira hacia la Luna.
    const earthX = 320 - 38 * Math.cos(angle);
    const earthY = 140 - 38 * Math.sin(angle);
    const moonX = 320 + 112 * Math.cos(angle);
    const moonY = 140 + 112 * Math.sin(angle);
    earth.setAttribute('transform', `translate(${earthX} ${earthY})`);
    orbitOcean.setAttribute('transform', `translate(${earthX} ${earthY}) rotate(${angle * 180 / Math.PI})`);
    moon.setAttribute('transform', `translate(${moonX} ${moonY})`);
    widget.querySelector('[data-orbit-moon-label]').setAttribute('y', moonY > 140 ? -23 : 33);
    axis.setAttribute('x1', earthX);
    axis.setAttribute('y1', earthY);
    axis.setAttribute('x2', moonX);
    axis.setAttribute('y2', moonY);
  };
  const tick = (time) => {
    if (previousTime !== null) angle = (angle + Math.min((time - previousTime) / 1000, .1) * 2 * Math.PI / orbitPeriodSeconds) % (2 * Math.PI);
    previousTime = time;
    renderOrbit();
    animationFrame = window.requestAnimationFrame(tick);
  };
  const syncAnimation = () => {
    if (animationFrame !== null) window.cancelAnimationFrame(animationFrame);
    animationFrame = null;
    previousTime = null;
    const running = wantsMotion && widget.dataset.step === '2' && !document.hidden;
    orbitToggle.textContent = running ? 'Pausar' : 'Reproducir';
    orbitToggle.setAttribute('aria-pressed', String(running));
    if (running) animationFrame = window.requestAnimationFrame(tick);
  };
  orbitToggle.hidden = false;
  orbitToggle.addEventListener('click', () => { wantsMotion = !wantsMotion; syncAnimation(); });
  reducedMotion.addEventListener('change', () => {
    if (reducedMotion.matches) wantsMotion = false;
    syncAnimation();
  });
  document.addEventListener('visibilitychange', syncAnimation);
  const show = (step) => {
    widget.dataset.step = String(step);
    widget.querySelectorAll('[data-tides-layer]').forEach((layer) => { layer.toggleAttribute('hidden', Number(layer.dataset.tidesLayer) !== step); });
    widget.querySelectorAll('[data-tides-static]').forEach((layer) => { layer.toggleAttribute('hidden', step === 2); });
    widget.querySelector('[data-tides-ocean]').toggleAttribute('hidden', step !== 4);
    const mainIndex = mainSteps.indexOf(step);
    if (mainIndex >= 0) lastMainStep = step;
    returnLink.href = `?v=2&step=${lastMainStep}`;
    links.forEach((link) => {
      if (Number(link.dataset.tidesStep) === step) link.setAttribute('aria-current', 'step');
      else link.removeAttribute('aria-current');
    });
    previous.href = `?v=2&step=${mainSteps[Math.max(0, mainIndex - 1)]}`;
    next.href = `?v=2&step=${mainSteps[Math.min(2, Math.max(0, mainIndex + 1))]}`;
    previous.setAttribute('aria-disabled', String(step === 1));
    next.setAttribute('aria-disabled', String(step === 4));
    widget.querySelector('[data-tides-counter]').textContent = `Paso ${Math.max(0, mainIndex) + 1} de 3`;
    widget.querySelector('#tides-title').textContent = step === 2 ? 'Tierra y Luna: el baricentro' : `Tierra y Luna: ${links[mainIndex].textContent}`;
    widget.querySelector('#tides-desc').textContent = step === 2
      ? 'Ambos cuerpos orbitan en oposición alrededor del baricentro fijo, dentro de la Tierra. El círculo pequeño marca la órbita del centro terrestre; el rombo, el baricentro. La orientación terrestre permanece fija. Distancia lunar comprimida; esquema sin escala.'
      : 'La Luna está a la derecha. A es el lado lejano, B el centro terrestre y C el lado cercano. Tamaños y distancia no están a escala.';
    syncAnimation();
  };
  widget.addEventListener('click', (event) => {
    const link = event.target.closest('[data-tides-step], [data-tides-previous], [data-tides-next], [data-tides-complement], [data-tides-return]');
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    show(Number(new URL(link.href).searchParams.get('step')));
  });
  renderOrbit();
  show(Number(widget.dataset.step));
});
