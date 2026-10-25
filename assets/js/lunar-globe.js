import * as THREE from './vendor/three.module.min.js';

const root = document.querySelector('[data-lunar-globe]');
const view = root.querySelector('[data-globe-view]');
const status = root.querySelector('[data-globe-status]');
const toggle = root.querySelector('[data-globe-toggle]');
const clamp = (value, min, max) => Math.max(min, Math.min(max, value));

async function initialize() {
  const geometry = JSON.parse(root.querySelector('[data-globe-geometry]').textContent);
  if (!geometry) throw new Error('Observational geometry unavailable');
  const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
  renderer.setPixelRatio(Math.min(devicePixelRatio || 1, 2));
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.domElement.setAttribute('aria-hidden', 'true');
  view.append(renderer.domElement);
  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(38, 1, .1, 30);
  const texture = await new THREE.TextureLoader().loadAsync(root.dataset.albedo);
  texture.colorSpace = THREE.SRGBColorSpace;
  texture.anisotropy = Math.min(8, renderer.capabilities.getMaxAnisotropy());
  const moon = new THREE.Mesh(new THREE.SphereGeometry(1, 96, 64), new THREE.MeshStandardMaterial({ map: texture, roughness: 1 }));
  // Same texture registration as the interactive Moon: north = +Y.
  moon.rotation.y = -Math.PI / 2;
  // Use the same body → longitude → latitude → screen transforms as interactive-moon.js.
  // This frame is topocentric; no hemisphere inversion or artificial north-up view.
  const longitudeGroup = new THREE.Group();
  const latitudeGroup = new THREE.Group();
  const diskGroup = new THREE.Group();
  longitudeGroup.add(moon);
  latitudeGroup.add(longitudeGroup);
  diskGroup.add(latitudeGroup);
  scene.add(diskGroup);
  const subobserver = geometry.surface_geometry.subobserver;
  longitudeGroup.rotation.y = -THREE.MathUtils.degToRad(subobserver.longitude_degrees);
  latitudeGroup.rotation.x = THREE.MathUtils.degToRad(subobserver.latitude_degrees);
  diskGroup.rotation.z = -THREE.MathUtils.degToRad(geometry.orientation.lunar_north_screen_angle_degrees);
  scene.add(new THREE.AmbientLight(0xffffff, 1.6));
  const light = new THREE.DirectionalLight(0xffffff, 2.2);
  scene.add(light);
  const gold = new THREE.MeshBasicMaterial({ color: 0xf4d985 });
  longitudeGroup.add(new THREE.Mesh(new THREE.CylinderGeometry(.012, .012, 2.85, 12), gold));
  const poles = [1, -1].map((sign) => {
    const marker = new THREE.Mesh(new THREE.SphereGeometry(.045, 16, 12), gold);
    marker.position.y = sign * 1.02;
    longitudeGroup.add(marker);
    const label = document.createElement('span');
    label.className = 'lunar-globe__pole';
    label.textContent = sign > 0 ? 'N · Polo norte' : 'S · Polo sur';
    view.append(label);
    return { label, point: new THREE.Vector3(0, sign * 1.62, 0) };
  });
  // Positive rotation around north (+Y): counterclockwise seen from the north.
  // The arc and its tangent arrow share the same increasing angular direction.
  const arcRadius = 1.23;
  const start = -3.45;
  const end = -.35;
  const arcPoint = (angle) => new THREE.Vector3(arcRadius * Math.cos(angle), .08, -arcRadius * Math.sin(angle));
  const points = Array.from({ length: 65 }, (_, i) => arcPoint(start + (end - start) * i / 64));
  longitudeGroup.add(new THREE.Mesh(new THREE.TubeGeometry(new THREE.CatmullRomCurve3(points), 64, .012, 8, false), gold));
  longitudeGroup.add(new THREE.ArrowHelper(new THREE.Vector3(-Math.sin(end), 0, -Math.cos(end)), arcPoint(end), .24, 0xf4d985, .22, .17));

  let yaw = 0, pitch = 0, zoom = 1;
  let running = false, frame = 0, previousTime = null;
  const render = () => {
    const distance = 5.5 / zoom;
    camera.position.set(distance * Math.cos(pitch) * Math.sin(yaw), distance * Math.sin(pitch), distance * Math.cos(pitch) * Math.cos(yaw));
    camera.lookAt(0, 0, 0);
    light.position.copy(camera.position).add(new THREE.Vector3(-2, 3, 1));
    camera.updateMatrixWorld();
    renderer.render(scene, camera);
    for (const { label, point } of poles) {
      const projected = longitudeGroup.localToWorld(point.clone()).project(camera);
      const x = (projected.x + 1) * view.clientWidth / 2;
      const y = (1 - projected.y) * view.clientHeight / 2;
      label.dataset.projectedX = String(x);
      label.dataset.projectedY = String(y);
      // Keep text readable at any roll angle without changing the actual 3D pole positions.
      const marginX = label.offsetWidth / 2 + 6;
      const marginY = label.offsetHeight / 2 + 6;
      label.style.left = `${clamp(x, marginX, view.clientWidth - marginX)}px`;
      label.style.top = `${clamp(y, marginY, view.clientHeight - marginY)}px`;
    }
    // Observable scene state also permits browser regression checks without screenshots alone.
    root.dataset.angle = String(moon.rotation.y);
    root.dataset.yaw = String(yaw);
    root.dataset.zoom = String(zoom);
    root.dataset.subobserverDirection = JSON.stringify(longitudeGroup.worldToLocal(camera.position.clone()).normalize().toArray());
  };
  const resize = () => {
    const width = view.clientWidth, height = view.clientHeight;
    if (!width || !height) return;
    camera.aspect = width / height;
    // Preserve pole labels and axis in narrow/landscape frames.
    camera.fov = THREE.MathUtils.radToDeg(2 * Math.atan(Math.tan(THREE.MathUtils.degToRad(38) / 2) / Math.min(1, camera.aspect)));
    camera.updateProjectionMatrix();
    renderer.setSize(width, height, false);
    render();
  };
  const tick = (time) => {
    if (!running || document.hidden) return;
    if (previousTime !== null) moon.rotation.y += Math.min((time - previousTime) / 1000, .1) * Math.PI * 2 / 60;
    previousTime = time;
    render();
    frame = requestAnimationFrame(tick);
  };
  const schedule = () => {
    cancelAnimationFrame(frame);
    previousTime = null;
    if (running && !document.hidden) frame = requestAnimationFrame(tick);
  };
  toggle.addEventListener('click', () => {
    running = !running;
    toggle.textContent = running ? 'Pausar rotación' : 'Iniciar rotación';
    toggle.setAttribute('aria-pressed', String(running));
    schedule();
  });
  document.addEventListener('visibilitychange', schedule);
  const changeZoom = (delta) => { zoom = clamp(zoom + delta, .85, 1.15); render(); };
  root.querySelectorAll('[data-globe-zoom]').forEach((button) => button.addEventListener('click', () => changeZoom(Number(button.dataset.globeZoom) * .05)));
  root.querySelector('[data-globe-reset]').addEventListener('click', () => {
    // Also undo the illustrative spin: restoring only the camera would leave a false near side.
    running = false;
    toggle.textContent = 'Iniciar rotación';
    toggle.setAttribute('aria-pressed', 'false');
    schedule();
    moon.rotation.y = -Math.PI / 2;
    yaw = 0; pitch = 0; zoom = 1;
    render();
  });
  let pointer = null;
  view.addEventListener('pointerdown', (event) => {
    if (pointer || (event.pointerType === 'mouse' && event.button !== 0)) return;
    pointer = { id: event.pointerId, x: event.clientX, y: event.clientY };
    view.setPointerCapture(event.pointerId);
  });
  view.addEventListener('pointermove', (event) => {
    if (pointer?.id !== event.pointerId) return;
    yaw -= (event.clientX - pointer.x) * .008;
    pitch = clamp(pitch + (event.clientY - pointer.y) * .008, -1.5, 1.5);
    pointer.x = event.clientX; pointer.y = event.clientY;
    render();
  });
  for (const name of ['pointerup', 'pointercancel', 'lostpointercapture']) view.addEventListener(name, (event) => { if (pointer?.id === event.pointerId) pointer = null; });
  view.addEventListener('keydown', (event) => {
    if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', '+', '-', '='].includes(event.key)) return;
    event.preventDefault();
    if (event.key === 'ArrowLeft') yaw -= .12;
    if (event.key === 'ArrowRight') yaw += .12;
    if (event.key === 'ArrowUp') pitch = clamp(pitch + .12, -1.5, 1.5);
    if (event.key === 'ArrowDown') pitch = clamp(pitch - .12, -1.5, 1.5);
    if (['+', '='].includes(event.key)) changeZoom(.05);
    if (event.key === '-') changeZoom(-.05);
    render();
  });
  renderer.domElement.addEventListener('webglcontextlost', (event) => {
    event.preventDefault(); running = false; schedule();
    root.dataset.state = 'error'; status.hidden = false;
    status.textContent = 'Se perdió la vista 3D. Recargá el widget.';
    root.querySelectorAll('button').forEach((button) => { button.disabled = true; });
  });
  new ResizeObserver(resize).observe(view);
  resize();
  status.hidden = true;
  root.querySelectorAll('button').forEach((button) => { button.disabled = false; });
  root.dataset.state = 'ready';
}
initialize().catch(() => {
  root.dataset.state = 'error';
  status.textContent = 'No se pudo preparar la vista lunar. Comprobá la conexión y WebGL, y recargá.';
});
