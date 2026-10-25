import * as THREE from './vendor/three.module.min.js';
import { skyDirection as direction, moonSpriteRotation } from './moon-daily-motion-orientation.js?v=20261018-solar-tangent';

// Only view geometry lives here. PHP supplies every celestial position, phase and encounter.
const clamp = THREE.MathUtils.clamp;
const radians = THREE.MathUtils.degToRad;
const degrees = THREE.MathUtils.radToDeg;
const MIN_FOV = 80;
const MAX_FOV = 110;

document.querySelectorAll('[data-moon-motion]').forEach((root) => {
  const form = root.querySelector('[data-motion-controls]');
  const navigate = (event) => {
    event.preventDefault();
    if (!form?.reportValidity()) return;
    const url = new URL(location.href);
    url.search = new URLSearchParams(new FormData(form)).toString();
    location.assign(url.href);
  };
  // Handle activation before native form submission: the article sandbox omits allow-forms.
  form?.addEventListener('submit', navigate);
  form?.querySelector('button[type="submit"]')?.addEventListener('click', navigate);
  const source = root.querySelector('[data-motion-payload]');
  if (!source) { root.dataset.motionState = 'empty'; return; }
  let data;
  try { data = JSON.parse(source.textContent); } catch { return; }
  const rows = data.rows;
  if (!rows?.length) return;
  const stage = root.querySelector('[data-motion-stage]');
  const labels = root.querySelector('[data-motion-labels]');
  const status = root.querySelector('[data-motion-status]');
  const previous = root.querySelector('[data-motion-previous]');
  const next = root.querySelector('[data-motion-next]');
  const daySelect = root.querySelector('[data-motion-day]');
  const expand = root.querySelector('[data-motion-expand]');
  let selected = clamp(Number(root.dataset.selected) || 0, 0, rows.length - 1);
  let renderer = null;
  let scene;
  let camera;
  let skyUniforms;
  let queuedFrame = null;
  let manuallyOriented = false;
  const view = { azimuth: 0, altitude: 40, fov: MAX_FOV };
  const visibleRows = rows.map((row, index) => ({ row, index, vector: direction(row.altitude, row.azimuth) })).filter(({ row }) => row.above_horizon);
  const markers = [];
  const moonSprites = [];
  const text = (selector, value) => { const node = root.querySelector(selector); if (node) node.textContent = value; };
  const syncUrl = () => {
    const share = root.querySelector('[data-motion-share]');
    const url = new URL(share.href);
    url.searchParams.set('selected', rows[selected].date);
    url.searchParams.set('az', ((view.azimuth % 360 + 360) % 360).toFixed(2));
    url.searchParams.set('alt', view.altitude.toFixed(2));
    url.searchParams.set('fov', view.fov.toFixed(2));
    share.href = url.href;
    expand.href = url.href;
    history.replaceState(null, '', url.pathname + url.search);
  };
  const orientCamera = () => {
    camera.fov = clamp(view.fov, MIN_FOV, MAX_FOV);
    camera.aspect = stage.clientWidth / Math.max(1, stage.clientHeight);
    camera.lookAt(direction(view.altitude, view.azimuth));
    camera.updateProjectionMatrix();
    camera.updateMatrixWorld();
  };
  const projection = (vector) => {
    const point = vector.clone().project(camera);
    const inFront = vector.dot(camera.getWorldDirection(new THREE.Vector3())) > 0;
    return { point, visible: inFront && point.z >= -1 && point.z <= 1 && Math.abs(point.x) < .97 && Math.abs(point.y) < .96 };
  };
  const frameRoute = () => {
    if (!camera) return;
    let best = { score: -Infinity, azimuth: 0, altitude: 40 };
    // Fit the greatest number of visible daily positions into a wide, natural perspective.
    // No astronomical positions are changed to achieve the framing.
    for (let azimuth = 0; azimuth < 360; azimuth += 15) {
      for (const altitude of [15, 30, 42]) {
        Object.assign(view, { azimuth, altitude, fov: MAX_FOV });
        orientCamera();
        let score = 0;
        visibleRows.forEach(({ vector }) => {
          const { point, visible } = projection(vector);
          if (visible) score += 1 + (Math.abs(point.y) < .65 && Math.abs(point.x) < .88 ? 2 : 0) + .1 * (1 - Math.abs(point.x));
        });
        if (score > best.score) best = { score, azimuth, altitude };
      }
    }
    Object.assign(view, { azimuth: best.azimuth, altitude: best.altitude, fov: MAX_FOV });
    manuallyOriented = false;
    orientCamera();
  };
  const render = () => {
    queuedFrame = null;
    if (!renderer) return;
    const width = Math.max(1, stage.clientWidth);
    const height = Math.max(1, stage.clientHeight);
    renderer.setSize(width, height, false);
    orientCamera();
    const diskPixels = width < 550 ? 30 : 38;
    const forward = camera.getWorldDirection(new THREE.Vector3());
    const pixelsToScale = diskPixels * 2 * Math.tan(radians(view.fov / 2)) / height;
    moonSprites.forEach(({ sprite, row }) => {
      // Disks are deliberately enlarged, but keep the same screen size across the wide field.
      sprite.scale.setScalar(pixelsToScale * Math.max(.1, sprite.position.dot(forward)));
      sprite.material.rotation = moonSpriteRotation(row, camera, width, height);
    });
    markers.forEach(({ element, vector }) => {
      const { point, visible } = projection(vector);
      element.hidden = !visible;
      if (visible) { element.style.left = `${(point.x + 1) * width / 2}px`; element.style.top = `${(1 - point.y) * height / 2}px`; }
    });
    // Move names, never celestial centres, when they would obscure a lunar disk/date.
    const occupied = markers.filter(({ element }) => element.matches('[data-motion-select]') && !element.hidden).map(({ element }) => {
      const x = parseFloat(element.style.left); const y = parseFloat(element.style.top);
      return { left: x - 24, right: x + 24, top: y - 24, bottom: y + 38 };
    });
    const stageBounds = stage.getBoundingClientRect();
    root.querySelectorAll('.moon-motion__top, .moon-motion__camera, .moon-motion__detail, .moon-motion__bottom, .moon-motion__hint').forEach((element) => {
      const box = element.getBoundingClientRect();
      occupied.push({ left: box.left - stageBounds.left, right: box.right - stageBounds.left, top: box.top - stageBounds.top, bottom: box.bottom - stageBounds.top });
    });
    markers.filter(({ element }) => element.dataset.motionTarget && !element.hidden).forEach(({ element }) => {
      const x = parseFloat(element.style.left); const y = parseFloat(element.style.top);
      const w = element.offsetWidth; const h = element.offsetHeight;
      const offsets = [[8, -h - 10], [8, 14], [-w - 10, -h - 10], [-w - 10, 14], [8, 42], [-w - 10, 42]];
      const placement = offsets.find(([dx, dy]) => {
        const box = { left: x + dx, right: x + dx + w, top: y + dy, bottom: y + dy + h };
        return box.left > 3 && box.right < width - 3 && box.top > 3 && box.bottom < height - 3
          && occupied.every((other) => box.right < other.left || box.left > other.right || box.bottom < other.top || box.top > other.bottom);
      });
      if (placement) {
        element.style.transform = `translate(${placement[0]}px, ${placement[1]}px)`;
        occupied.push({ left: x + placement[0], right: x + placement[0] + w, top: y + placement[1], bottom: y + placement[1] + h });
      } else element.hidden = true;
    });
    renderer.render(scene, camera);
    root.dataset.cameraAzimuth = String((view.azimuth % 360 + 360) % 360);
    root.dataset.cameraAltitude = String(view.altitude);
    root.dataset.cameraFov = String(view.fov);
    root.dataset.visibleDisks = String(visibleRows.length);
  };
  const requestRender = () => { if (renderer && queuedFrame === null) queuedFrame = requestAnimationFrame(render); };
  const select = (index, follow = false) => {
    selected = clamp(index, 0, rows.length - 1);
    const row = rows[selected];
    root.dataset.selected = String(selected);
    daySelect.value = String(selected);
    previous.disabled = selected === 0;
    next.disabled = selected === rows.length - 1;
    text('[data-motion-date]', row.full_label);
    text('[data-motion-phase]', `${row.phase} · ${row.illumination.toLocaleString('es-AR')}% iluminada`);
    text('[data-motion-visibility]', `${row.above_horizon ? 'Sobre' : 'Bajo'} el horizonte · altura ${row.altitude.toFixed(1)}°${row.above_horizon ? '' : ' · no visible a esta hora'}`);
    text('[data-motion-encounters]', row.encounters.length
      ? row.encounters.map((e) => `${e.name} a ${e.separation.toLocaleString('es-AR')}°${e.above_horizon ? '' : ' (bajo el horizonte)'}`).join(' · ')
      : 'Sin acercamientos a menos de 10° en esta muestra.');
    root.querySelectorAll('[data-motion-select]').forEach((element) => element.setAttribute('aria-pressed', Number(element.dataset.motionSelect) === selected ? 'true' : 'false'));
    const sun = row.sun_altitude;
    const glow = clamp((sun + 18) / 18, 0, 1);
    if (skyUniforms) {
      skyUniforms.zenith.value.setStyle(`rgb(${Math.round(5 + 19 * glow)},${Math.round(10 + 30 * glow)},${Math.round(24 + 38 * glow)})`);
      skyUniforms.horizon.value.setStyle(`rgb(${Math.round(14 + 78 * glow)},${Math.round(24 + 43 * glow)},${Math.round(43 + 29 * glow)})`);
    }
    const light = sun >= 0 ? 'Sol sobre el horizonte' : sun > -6 ? 'Crepúsculo civil' : sun > -12 ? 'Crepúsculo náutico' : sun > -18 ? 'Crepúsculo astronómico' : 'Noche astronómica';
    text('[data-motion-light]', `${light} · Sol ${sun.toFixed(1)}°`);
    if (follow && camera && row.above_horizon) {
      orientCamera();
      if (!projection(direction(row.altitude, row.azimuth)).visible) {
        view.azimuth = row.azimuth;
        view.altitude = clamp(row.altitude, 12, 78);
        manuallyOriented = true;
      }
    }
    syncUrl();
    requestRender();
  };
  previous.addEventListener('click', () => select(selected - 1, true));
  next.addEventListener('click', () => select(selected + 1, true));
  daySelect.addEventListener('change', () => select(Number(daySelect.value), true));
  try {
    renderer = new THREE.WebGLRenderer({ antialias: true, alpha: false });
    renderer.setPixelRatio(Math.min(devicePixelRatio || 1, 2));
    renderer.outputColorSpace = THREE.SRGBColorSpace;
    renderer.domElement.setAttribute('aria-hidden', 'true');
    stage.prepend(renderer.domElement);
    scene = new THREE.Scene();
    camera = new THREE.PerspectiveCamera(MAX_FOV, 1, .1, 600);
    skyUniforms = { zenith: { value: new THREE.Color('#050a18') }, horizon: { value: new THREE.Color('#14223a') } };
    scene.add(new THREE.Mesh(new THREE.SphereGeometry(500, 48, 32), new THREE.ShaderMaterial({
      side: THREE.BackSide, depthWrite: false, uniforms: skyUniforms,
      vertexShader: 'varying vec3 skyDirection; void main(){skyDirection=position;gl_Position=projectionMatrix*modelViewMatrix*vec4(position,1.0);}',
      fragmentShader: `varying vec3 skyDirection; uniform vec3 zenith; uniform vec3 horizon;
        void main(){float elevation=normalize(skyDirection).y;
          vec3 color=elevation<0.0?vec3(0.008,0.013,0.019):mix(horizon,zenith,pow(max(0.0,elevation),0.55));
          gl_FragColor=vec4(color,1.0);
          #include <colorspace_fragment>
        }`,
    })));
    const addLine = (vectors, material, loop = false) => {
      if (vectors.length < 2) return;
      const line = new (loop ? THREE.LineLoop : THREE.Line)(new THREE.BufferGeometry().setFromPoints(vectors), material);
      if (material.isLineDashedMaterial) line.computeLineDistances();
      scene.add(line);
    };
    [0, 30, 60].forEach((altitude) => {
      const vectors = Array.from({ length: 180 }, (_, i) => direction(altitude, i * 2).multiplyScalar(100));
      addLine(vectors, new THREE.LineBasicMaterial({ color: altitude === 0 ? '#9aaecb' : '#6c82a8', transparent: true, opacity: altitude === 0 ? .7 : .12 }), true);
    });
    const eclipticMaterial = new THREE.LineDashedMaterial({ color: '#dcc17c', transparent: true, opacity: .7, dashSize: 2, gapSize: 1.5 });
    let segment = [];
    data.ecliptic.forEach((p) => {
      if (p === null) { addLine(segment, eclipticMaterial); segment = []; }
      else segment.push(direction(p.altitude_degrees, p.azimuth_degrees).multiplyScalar(99));
    });
    addLine(segment, eclipticMaterial);
    const addLabel = (element, vector) => { labels.append(element); markers.push({ element, vector }); };
    const targetVertices = [];
    const targetColors = [];
    data.targets.filter((target) => target.above_horizon).forEach((target) => {
      const vector = direction(target.altitude, target.azimuth);
      targetVertices.push(...vector.clone().multiplyScalar(100));
      const color = new THREE.Color(target.kind === 'planet' ? '#f1d995' : '#c8dbf7');
      targetColors.push(color.r, color.g, color.b);
      const label = document.createElement('span');
      label.className = `moon-motion__sky-label${target.kind === 'planet' ? ' moon-motion__sky-label--planet' : ''}`;
      label.textContent = target.name;
      label.title = `${target.name} · referencia del ${target.date_label}`;
      label.dataset.motionTarget = target.id;
      addLabel(label, vector);
    });
    const targetsGeometry = new THREE.BufferGeometry();
    targetsGeometry.setAttribute('position', new THREE.Float32BufferAttribute(targetVertices, 3));
    targetsGeometry.setAttribute('color', new THREE.Float32BufferAttribute(targetColors, 3));
    scene.add(new THREE.Points(targetsGeometry, new THREE.PointsMaterial({ size: 4, sizeAttenuation: false, vertexColors: true })));
    [['N', 0], ['E', 90], ['S', 180], ['O', 270]].forEach(([name, azimuth]) => {
      const label = document.createElement('span');
      label.className = 'moon-motion__sky-label moon-motion__sky-label--cardinal';
      label.textContent = name;
      addLabel(label, direction(1.5, azimuth));
    });
    const textureLoader = new THREE.TextureLoader();
    const texturesReady = visibleRows.map(({ row, index, vector }) => new Promise((resolve) => {
      const material = new THREE.SpriteMaterial({ transparent: true, depthTest: false, depthWrite: false });
      const sprite = new THREE.Sprite(material);
      sprite.position.copy(vector).multiplyScalar(100);
      sprite.renderOrder = 5;
      sprite.visible = false;
      scene.add(sprite);
      moonSprites.push({ sprite, row, vector });
      if (row.image) textureLoader.load(row.image, (texture) => {
        texture.colorSpace = THREE.SRGBColorSpace;
        material.map = texture;
        material.needsUpdate = true;
        sprite.visible = true;
        requestRender(); resolve();
      }, undefined, () => { resolve(); });
      else resolve();
      const button = document.createElement('button');
      button.type = 'button'; button.className = 'moon-motion__moon';
      button.dataset.motionSelect = String(index);
      button.setAttribute('aria-label', `${row.full_label}, ${row.phase}`);
      button.setAttribute('aria-pressed', index === selected ? 'true' : 'false');
      const date = document.createElement('span'); date.textContent = row.label; button.append(date);
      button.addEventListener('pointerdown', (event) => event.stopPropagation());
      button.addEventListener('click', () => select(index));
      addLabel(button, vector);
    }));
    frameRoute();
    const params = new URL(location.href).searchParams;
    if (['az', 'alt', 'fov'].every((key) => params.has(key) && Number.isFinite(Number(params.get(key))))) {
      view.azimuth = Number(params.get('az')) % 360;
      view.altitude = clamp(Number(params.get('alt')), 0, 88);
      view.fov = clamp(Number(params.get('fov')), MIN_FOV, MAX_FOV);
      manuallyOriented = true;
    }
    const zoom = (delta) => { view.fov = clamp(view.fov + delta, MIN_FOV, MAX_FOV); manuallyOriented = true; syncUrl(); requestRender(); };
    root.querySelector('[data-motion-reset]').addEventListener('click', () => { frameRoute(); syncUrl(); requestRender(); });
    root.querySelector('[data-motion-zoom-in]').addEventListener('click', () => zoom(-5));
    root.querySelector('[data-motion-zoom-out]').addEventListener('click', () => zoom(5));
    const pointers = new Map();
    let pinch = null;
    const pointerDistance = () => { const points = [...pointers.values()]; return points.length < 2 ? 0 : Math.hypot(points[0].x - points[1].x, points[0].y - points[1].y); };
    stage.addEventListener('pointerdown', (event) => {
      if (event.pointerType === 'mouse' && event.button !== 0) return;
      pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
      stage.setPointerCapture(event.pointerId); stage.classList.add('is-dragging');
      if (pointers.size >= 2) pinch = { distance: pointerDistance(), fov: view.fov };
    });
    stage.addEventListener('pointermove', (event) => {
      const pointer = pointers.get(event.pointerId); if (!pointer) return;
      const dx = event.clientX - pointer.x; const dy = event.clientY - pointer.y;
      pointer.x = event.clientX; pointer.y = event.clientY;
      if (pointers.size >= 2 && pinch?.distance > 0) view.fov = clamp(degrees(2 * Math.atan(Math.tan(radians(pinch.fov / 2)) * pinch.distance / Math.max(1, pointerDistance()))), MIN_FOV, MAX_FOV);
      else { view.azimuth -= dx * .18; view.altitude = clamp(view.altitude + dy * .18, 0, 88); }
      manuallyOriented = true; requestRender();
    });
    const release = (event) => {
      pointers.delete(event.pointerId);
      if (pointers.size < 2) pinch = null;
      if (!pointers.size) { stage.classList.remove('is-dragging'); syncUrl(); }
    };
    ['pointerup', 'pointercancel', 'lostpointercapture'].forEach((name) => stage.addEventListener(name, release));
    stage.addEventListener('wheel', (event) => { event.preventDefault(); zoom(view.fov * (Math.exp(event.deltaY * .001) - 1)); }, { passive: false });
    stage.addEventListener('keydown', (event) => {
      if (event.target !== stage) return;
      const keys = ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', '+', '-', 'Home'];
      if (!keys.includes(event.key)) return;
      event.preventDefault();
      if (event.key === 'Home') frameRoute();
      else if (event.key === '+' || event.key === '-') { zoom(event.key === '+' ? -5 : 5); return; }
      else {
        view.azimuth += event.key === 'ArrowLeft' ? -5 : event.key === 'ArrowRight' ? 5 : 0;
        view.altitude = clamp(view.altitude + (event.key === 'ArrowUp' ? 5 : event.key === 'ArrowDown' ? -5 : 0), 0, 88);
        manuallyOriented = true;
      }
      syncUrl(); requestRender();
    });
    const resize = () => { if (!manuallyOriented) frameRoute(); syncUrl(); requestRender(); };
    const resizeObserver = new ResizeObserver(resize); resizeObserver.observe(stage);
    renderer.domElement.addEventListener('webglcontextlost', (event) => { event.preventDefault(); root.dataset.motionState = 'error'; status.textContent = 'Se interrumpió la vista 3D. Recargá para recuperarla.'; });
    expand.addEventListener('click', (event) => {
      if (!document.fullscreenEnabled) return; // Same URL opens at top level in restricted article iframes.
      event.preventDefault();
      const action = document.fullscreenElement ? document.exitFullscreen() : root.requestFullscreen();
      action.catch(() => { location.assign(expand.href); });
    });
    document.addEventListener('fullscreenchange', () => { expand.textContent = document.fullscreenElement ? 'Reducir' : 'Ampliar'; resize(); });
    Promise.all(texturesReady).then(() => { root.dataset.motionState = 'ready'; status.textContent = ''; requestRender(); });
    select(selected);
    render();
  } catch (error) {
    renderer?.dispose(); renderer = null;
    root.dataset.motionState = 'error';
    status.textContent = 'No pudimos iniciar la vista 3D. Revisá que WebGL esté disponible; podés consultar las fechas con las flechas.';
    select(selected);
  }
});
