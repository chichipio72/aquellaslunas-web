import {axisIllumination} from './axis-illumination.js';
import {loadGeometry, geometryBoundaries, loadMetrics, source, catalogMode, viewConfig} from './geometry-loader.js';
import {buildVisibility, paintVisibility, lunarPhase} from './lunar-visibility.js';
import * as THREE from '../vendor/three.module.min.js';
/* Shared globe: supplied solar polygons or lunar positions; no client ephemerides. */
const root = document.querySelector('.experiment');
const $ = (id) => document.getElementById(id);
const lunar = viewConfig.kind === 'lunar' ? viewConfig.lunar : null;
const startedAt = performance.now();
const initial = new URLSearchParams(location.search);
$('geometry-source').onchange = () => {const url=new URL(location.href);url.searchParams.set('source',$('geometry-source').value);location.assign(url);};


// Remove only artificial clipping edges from strokes, never from polygon fills.
// At the pole, different longitudes denote the same physical point.
export function boundaryLines(geometry) {
  const polygons = geometry.type === 'Polygon' ? [geometry.coordinates] : geometry.coordinates;
  const lines = [];
  const flags = geometryBoundaries.get(geometry);
  let ringIndex = 0;
  for (const polygon of polygons) for (const ring of polygon) {
    let line = [];
    for (let i = 1; i < ring.length; i++) {
      const a = ring[i - 1], b = ring[i];
      const seam = flags ? flags[ringIndex][i-1] === 1
        : (Math.abs(a[0]) === 180 && Math.abs(b[0]) === 180)
          || (Math.abs(a[1]) === 90 && Math.abs(b[1]) === 90);
      if (seam) { if (line.length > 1) lines.push(line); line = []; }
      else { if (!line.length) line.push([a[1], a[0]]); line.push([b[1], b[0]]); }
    }
    if (line.length > 1) lines.push(line);
    ringIndex++;
  }
  return lines;
}


try {
  root.dataset.source = source;
  $('geometry-source').value = source;
  if (initial.has('layers')) {
    const checked = new Set(initial.get('layers').split(','));
    for(const input of document.querySelectorAll('[data-layer]')) input.checked = checked.has(input.dataset.layer);
  }
  if ([...$('speed').options].some(option=>option.value===initial.get('speed'))) $('speed').value=initial.get('speed');
  const host = $('eclipse-map');
  let renderer;
  try { renderer = new THREE.WebGLRenderer({antialias: true, alpha: true}); }
  catch { throw new Error('Esta vista necesita WebGL. No se ofrece una vista 2D alternativa.'); }
  renderer.setPixelRatio(Math.min(devicePixelRatio || 1, 1.75));
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.setClearColor(0x030915, 0);
  renderer.domElement.setAttribute('aria-hidden', 'true');
  host.prepend(renderer.domElement);
  renderer.domElement.addEventListener('webglcontextlost', event => {
    event.preventDefault();
    $('load-status').textContent = 'Se perdió el contexto 3D. Recargá la página para recuperar la simulación.';
    root.dataset.state = 'error';
    document.dispatchEvent(new Event('eclipse-renderer-lost'));
  });
  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(38, 1, .1, 30);
  const radians = THREE.MathUtils.degToRad;
  const pointOnGlobe = (lon, lat, radius = 1) => new THREE.Vector3(
    Math.cos(radians(lat)) * Math.cos(radians(lon)), Math.sin(radians(lat)),
    -Math.cos(radians(lat)) * Math.sin(radians(lon))).multiplyScalar(radius);
  const maskWidth = Math.min(4096, renderer.capabilities.maxTextureSize);
  function surfaceCanvas(width = maskWidth, height = width / 2) {
    const canvas = document.createElement('canvas');
    canvas.width = width; canvas.height = height;
    const texture = new THREE.CanvasTexture(canvas);
    texture.generateMipmaps = false;
    texture.minFilter = THREE.LinearFilter;
    texture.magFilter = THREE.LinearFilter;
    texture.wrapS = THREE.RepeatWrapping;
    return {canvas, context: canvas.getContext('2d'), texture};
  }
  const pathsSurface = surfaceCanvas(), shadowSurface = surfaceCanvas();
  const coreSize = Math.min(1024, renderer.capabilities.maxTextureSize);
  const coreSurface = surfaceCanvas(coreSize, coreSize);
  pathsSurface.texture.colorSpace = THREE.SRGBColorSpace;
  // These are presentation masks, not new astronomical states. X follows supplied
  // longitude, Y follows latitude, including supplied polar and antimeridian cuts.
  function polygonPath(geometry) {
    const path = new Path2D();
    const polygons = geometry.type === 'Polygon' ? [geometry.coordinates] : geometry.coordinates;
    for (const polygon of polygons) for (const ring of polygon) {
      ring.forEach(([lon, lat], index) => {
        const x = (lon + 180) / 360 * maskWidth, y = (90 - lat) / 180 * maskWidth / 2;
        if (index === 0) path.moveTo(x, y); else path.lineTo(x, y);
      });
      path.closePath();
    }
    return path;
  }
  function paintPolygon(context, geometry, color) {
    context.fillStyle = color;
    // Each Polygon is filled separately, retaining its holes. MultiPolygon parts
    // are united rather than XOR'd if their rasterized edges touch.
    const parts = geometry.type === 'MultiPolygon' ? geometry.coordinates : [geometry.coordinates];
    for (const coordinates of parts) context.fill(polygonPath({type: 'Polygon', coordinates}), 'evenodd');
  }
  function strokeLines(context, lines, color, width, dash = []) {
    context.beginPath();
    for (const line of lines) for (let i=1;i<line.length;i++) {
      const [latA,lonA]=line[i-1], [latB,lonB]=line[i];
      // Draw a wrapped segment at each map edge, never a line across the globe.
      const wrappedB=lonB+360*Math.round((lonA-lonB)/360);
      for (const shift of [-360,0,360]) {
        context.moveTo((lonA+shift+180)/360*maskWidth,(90-latA)/180*maskWidth/2);
        context.lineTo((wrappedB+shift+180)/360*maskWidth,(90-latB)/180*maskWidth/2);
      }
    }
    context.strokeStyle = color; context.lineWidth = width * maskWidth / 4096;
    context.setLineDash(dash.map(value => value * maskWidth / 4096));
    context.stroke(); context.setLineDash([]);
  }
  const uniforms = {
    eclipsePaths: {value: pathsSurface.texture}, eclipseMasks: {value: shadowSurface.texture},
    eclipseCore: {value: coreSurface.texture}, coreBounds: {value: new THREE.Vector4(0, 0, 1, 1)},
    useLocalCore: {value: 0}, sunDirection: {value: new THREE.Vector3(1, 0, 0)},
    lunarMoon: {value: new THREE.Vector3()}, showHorizon: {value: 1}, showPenumbra: {value: 1}, showUmbra: {value: 1},
  };
  const loader = new THREE.TextureLoader();
  const [earthTexture, reliefTexture] = await Promise.all([
    loader.loadAsync(new URL('../../images/earth/blue-marble-4k.webp',import.meta.url).href),
    loader.loadAsync(new URL('../../images/earth/topography-4k.webp',import.meta.url).href),
  ]);
  earthTexture.colorSpace = THREE.SRGBColorSpace;
  earthTexture.anisotropy = Math.min(8, renderer.capabilities.getMaxAnisotropy());
  const material = new THREE.MeshStandardMaterial({map: earthTexture, bumpMap: reliefTexture,
    bumpScale: .018, roughness: 1, metalness: 0});
  material.onBeforeCompile = shader => {
    Object.assign(shader.uniforms, uniforms);
    shader.vertexShader = shader.vertexShader.replace('void main() {', 'varying vec3 globeSurfacePoint;\nvoid main() {')
      .replace('#include <begin_vertex>', '#include <begin_vertex>\nglobeSurfacePoint = position;');
    shader.fragmentShader = shader.fragmentShader.replace('void main() {',
      'uniform vec3 lunarMoon; uniform float showHorizon; uniform sampler2D eclipsePaths; uniform sampler2D eclipseMasks; uniform sampler2D eclipseCore; uniform vec4 coreBounds; uniform float useLocalCore; uniform float showPenumbra; uniform float showUmbra; uniform vec3 sunDirection; varying vec3 globeSurfacePoint;\nvoid main() {')
      .replace('#include <map_fragment>', `#include <map_fragment>
        vec3 shadowMask = texture2D(eclipseMasks, vMapUv).rgb;
        float penumbra = shadowMask.r * showPenumbra;
        vec2 coreUV = (vMapUv - coreBounds.xy) / coreBounds.zw;
        float insideCore = step(0.0, coreUV.x) * step(coreUV.x, 1.0) * step(0.0, coreUV.y) * step(coreUV.y, 1.0);
        float localCore = texture2D(eclipseCore, clamp(coreUV, 0.0, 1.0)).r * insideCore;
        float umbra = mix(shadowMask.g, localCore, useLocalCore) * showUmbra;
        diffuseColor.rgb = mix(diffuseColor.rgb, diffuseColor.rgb * 0.48 + vec3(0.025, 0.012, 0.05), penumbra);
        vec4 pathColor = texture2D(eclipsePaths, vMapUv);
        diffuseColor.rgb = mix(diffuseColor.rgb, pathColor.rgb, pathColor.a);
      `)
      .replace('#include <opaque_fragment>', `
        float solarCosine = dot(normalize(globeSurfacePoint), sunDirection);
        float daylight = smoothstep(-0.0087, 0.0087, solarCosine);
        // Cool, readable night floor; paths remain readable independently of the
        // solar light. This floor and the narrow visual transition are display choices.
        outgoingLight = mix(diffuseColor.rgb * vec3(0.20, 0.25, 0.40), outgoingLight, daylight);
        outgoingLight = mix(outgoingLight, max(outgoingLight, pathColor.rgb * 0.7), pathColor.a * 0.85);
        // Preserve the requested 8% transparency of the eclipse core on both sides.
        outgoingLight = mix(outgoingLight, vec3(0.001, 0.0015, 0.002), umbra * 0.92);
        #include <opaque_fragment>
      `);
  };
  if (lunar) {
    const compileSolar = material.onBeforeCompile;
    material.onBeforeCompile = shader => {
      compileSolar(shader);
      shader.fragmentShader = shader.fragmentShader
        .replace('max(outgoingLight, pathColor.rgb * 0.7)', 'max(outgoingLight, pathColor.rgb * (0.12 + diffuseColor.rgb * 0.75))')
        .replace('#include <opaque_fragment>', `
        vec3 geoNormal = normalize(globeSurfacePoint);
        float n = 6378.14 / sqrt(1.0 - 0.00669438 * geoNormal.y * geoNormal.y);
        vec3 observer = n * vec3(geoNormal.x, geoNormal.y * (1.0 - 0.00669438), geoNormal.z);
        vec3 lunarRay = lunarMoon - observer;
        float altitudeSine = dot(normalize(lunarRay), geoNormal);
        float aboveHorizon = smoothstep(-0.0005, 0.0005, altitudeSine);
        float horizonLine = 1.0 - smoothstep(0.001, 0.003, abs(altitudeSine));
        outgoingLight = mix(outgoingLight, vec3(1.0), showHorizon * (aboveHorizon * 0.06 + horizonLine * 0.85));
        #include <opaque_fragment>
      `);
    };
  }
  const earth = new THREE.Mesh(new THREE.SphereGeometry(1, 192, 128), material);
  scene.add(earth);
  // A screen-width line stays thin at regional zoom, unlike a contour baked
  // into the global texture. Depth testing hides the far side of the globe.
  const coreOutline = new THREE.LineSegments(new THREE.BufferGeometry(),
    new THREE.LineBasicMaterial({color: 0xfff0b5, toneMapped: false, depthTest: true}));
  coreOutline.renderOrder = 2;
  scene.add(coreOutline);
  // Solar direction comes from the existing PHP engine for each supplied UTC.
  scene.add(new THREE.AmbientLight(0xffffff, .55));
  const light = new THREE.DirectionalLight(0xfff4df, 1.7);
  scene.add(light);
  const cities = [
    ['Reikiavik', 64.1466, -21.9426], ['Nuuk', 64.1835, -51.7216],
    ['Longyearbyen', 78.2232, 15.6469], ['Madrid', 40.4168, -3.7038],
    ['Londres', 51.5074, -.1278], ['París', 48.8566, 2.3522],
    ['Oslo', 59.9139, 10.7522], ['Lisboa', 38.7223, -9.1393],
    ['A Coruña', 43.3623, -8.4115], ['Burgos', 42.3439, -3.6969],
    ['Palma', 39.5696, 2.6502], ['Nueva York', 40.7128, -74.0060],
    ['Ottawa', 45.4215, -75.6972], ['Moscú', 55.7558, 37.6173],
  ].map(([name, lat, lon]) => {
    const label = document.createElement('span'); label.className = 'globe-city'; label.textContent = name;
    host.append(label); return {label, point: pointOnGlobe(lon, lat, 1.003)};
  });
  let homeLongitude = 0, homeLatitude = 0;
  let longitude = homeLongitude, latitude = homeLatitude, zoom = 1, renderRequest = null;
  let following = false, followTarget = null, previousFollowTime = null, activeFrame = null;
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const focusCanvas = document.createElement('canvas');
  focusCanvas.width = 64; focusCanvas.height = 32;
  const focusContext = focusCanvas.getContext('2d', {willReadFrequently: true});
  function setFollowing(enabled) {
    following = enabled; previousFollowTime = null;
    $('follow-shadow').setAttribute('aria-pressed', String(enabled));
    root.dataset.following = String(enabled);
    if (enabled) updateFollowFocus();
    else { followTarget = null; $('follow-status').textContent = 'Orientación manual'; root.dataset.followMode = 'off'; }
    requestView();
  }
  function updateFollowFocus() {
    followTarget = null;
    if (!following || !activeFrame) return;
    if(lunar) {
      const m=activeFrame.moon; followTarget=new THREE.Vector3(m.x,m.z,-m.y).normalize();
      root.dataset.followMode='moon'; root.dataset.followTarget=JSON.stringify(followTarget.toArray());
      $('follow-status').textContent='Siguiendo el hemisferio lunar'; return;
    }
    let mode = 'none';
    if ((activeFrame.umbra_antumbra || activeFrame.penumbra) && Array.isArray(activeFrame.center)) {
      followTarget = pointOnGlobe(...activeFrame.center); mode = 'center';
    } else if (activeFrame.umbra_antumbra || activeFrame.penumbra) {
      // Choose a covered display pixel, not a new astronomical shadow center.
      // Area weighting and 3D directions handle polar and antimeridian footprints.
      focusContext.clearRect(0, 0, 64, 32);
      focusContext.drawImage(shadowSurface.canvas, 0, 0, 64, 32);
      const pixels = focusContext.getImageData(0, 0, 64, 32).data;
      const channel = activeFrame.umbra_antumbra ? 1 : 0;
      let focusMode = channel === 1 ? 'footprint' : 'penumbra';
      let candidates = [], mean = new THREE.Vector3();
      for (let y = 0; y < 32; y++) for (let x = 0; x < 64; x++) {
        if (pixels[(y * 64 + x) * 4 + channel] < 180) continue;
        const lat = 90 - (y + .5) / 32 * 180, lon = (x + .5) / 64 * 360 - 180;
        const direction = pointOnGlobe(lon, lat);
        mean.addScaledVector(direction, Math.cos(radians(lat))); candidates.push(direction);
      }
      // A tiny core may not occupy the coarse grid; fall back to the penumbra.
      if (!candidates.length && channel === 1) {
        focusMode = 'penumbra';
        for (let y = 0; y < 32; y++) for (let x = 0; x < 64; x++) {
          if (pixels[(y * 64 + x) * 4] < 180) continue;
          const lat = 90 - (y + .5) / 32 * 180;
          const direction = pointOnGlobe((x + .5) / 64 * 360 - 180, lat);
          mean.addScaledVector(direction, Math.cos(radians(lat))); candidates.push(direction);
        }
      }
      // Near first/last contact a footprint can be smaller than a display pixel.
      // A supplied boundary vertex still provides a valid viewing reference.
      if (!candidates.length) {
        const geometry = activeFrame.umbra_antumbra || activeFrame.penumbra;
        for (const line of boundaryLines(geometry)) for (const [lat, lon] of line) {
          const direction = pointOnGlobe(lon, lat);
          mean.addScaledVector(direction, Math.max(.000001, Math.cos(radians(lat))));
          candidates.push(direction);
        }
        focusMode = activeFrame.umbra_antumbra ? 'footprint' : 'penumbra';
      }
      if (candidates.length) {
        mean.normalize();
        followTarget = candidates.reduce((best, point) => point.dot(mean) > best.dot(mean) ? point : best);
        mode = focusMode;
      }
    }
    root.dataset.followMode = mode;
    root.dataset.followTarget = followTarget ? JSON.stringify(followTarget.toArray()) : '';
    $('follow-status').textContent = mode === 'center' ? 'Siguiendo el centro suministrado'
      : followTarget ? 'Siguiendo un foco visual de la huella' : 'Sin sombra: se conserva la orientación';
  }
  const clamp = (value, low, high) => Math.max(low, Math.min(high, value));
  function drawView(timestamp = performance.now()) {
    renderRequest = null;
    let moving = false;
    if (following && followTarget) {
      const current = pointOnGlobe(longitude, latitude);
      const gap = current.angleTo(followTarget);
      const dt = previousFollowTime === null ? 1 / 60 : Math.min(.05, Math.max(0, (timestamp - previousFollowTime) / 1000));
      previousFollowTime = timestamp;
      const alpha = reducedMotion.matches || gap < .00001 ? 1
        : 1 - Math.exp(-dt / Math.max(.06, .2 / Math.sqrt(zoom)));
      const rotation = new THREE.Quaternion().setFromUnitVectors(current, followTarget);
      current.applyQuaternion(new THREE.Quaternion().slerp(rotation, alpha)).normalize();
      longitude = THREE.MathUtils.radToDeg(Math.atan2(-current.z, current.x));
      latitude = Math.max(-89.8, Math.min(89.8, THREE.MathUtils.radToDeg(Math.asin(current.y))));
      moving = alpha < 1;
    }
    const halfAngle = Math.atan(Math.tan(radians(camera.fov / 2)) * Math.min(1, camera.aspect));
    // Zoom the projection, not the camera distance: even at country scale the
    // camera stays outside the sphere and the globe may extend past the canvas.
    const distance = 1.13 / Math.sin(halfAngle);
    camera.zoom = zoom; camera.updateProjectionMatrix();
    camera.position.copy(pointOnGlobe(longitude, latitude, distance));
    camera.lookAt(0, 0, 0); camera.updateMatrixWorld();
    renderer.render(scene, camera);
    const occupied = [];
    for (const {label, point} of cities) {
      const front = point.dot(camera.position.clone().sub(point)) > .08;
      const projected = point.clone().project(camera);
      const x = (projected.x + 1) * host.clientWidth / 2, y = (1 - projected.y) * host.clientHeight / 2;
      const bounds = {x, y, right: x + label.textContent.length * 6 + 12};
      const visible = $('cities').checked && front && x > 4 && bounds.right < host.clientWidth - 4
        && y > 6 && y < host.clientHeight - 22
        && !occupied.some(other => Math.abs(y - other.y) < 20 && x < other.right && bounds.right > other.x);
      label.hidden = !visible;
      if (visible) { label.style.left = `${x}px`; label.style.top = `${y}px`; occupied.push(bounds); }
    }
    root.dataset.view = `${longitude.toFixed(3)},${latitude.toFixed(3)},${zoom.toFixed(3)}`;
    root.dataset.cameraDistance = distance.toFixed(6);
    if (moving) requestView();
  }
  function requestView() { if (renderRequest === null && !document.hidden) renderRequest = requestAnimationFrame(drawView); }
  function resize() {
    const width = host.clientWidth, height = host.clientHeight;
    camera.aspect = width / height; camera.updateProjectionMatrix();
    renderer.setSize(width, height, false); requestView();
  }
  new ResizeObserver(resize).observe(host); resize();
  let pointer = null, previous = null;
  renderer.domElement.addEventListener('pointerdown', event => {
    if (pointer !== null || event.button !== 0) return;
    if (following) setFollowing(false);
    pointer = event.pointerId; previous = [event.clientX, event.clientY];
    renderer.domElement.setPointerCapture(pointer);
  });
  renderer.domElement.addEventListener('pointermove', event => {
    if (event.pointerId !== pointer) return;
    longitude -= (event.clientX - previous[0]) * .35 / zoom;
    latitude = clamp(latitude + (event.clientY - previous[1]) * .35 / zoom, -89, 89);
    previous = [event.clientX, event.clientY]; requestView();
  });
  for (const eventName of ['pointerup', 'pointercancel', 'lostpointercapture']) {
    renderer.domElement.addEventListener(eventName, () => { pointer = null; previous = null; });
  }
  const changeZoom = factor => { zoom = clamp(zoom * factor, .5, 24); requestView(); };
  renderer.domElement.addEventListener('wheel', event => {
    event.preventDefault(); changeZoom(Math.exp(-clamp(event.deltaY, -200, 200) * .002));
  }, {passive: false});
  $('zoom-in').onclick = () => changeZoom(1.25);
  $('zoom-out').onclick = () => changeZoom(1 / 1.25);
  $('follow-shadow').onclick = () => setFollowing(!following);
  $('reset-view').onclick = () => { setFollowing(false); longitude = homeLongitude; latitude = homeLatitude; zoom = 1; requestView(); };
  host.addEventListener('keydown', event => {
    if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', '+', '-'].includes(event.key)) return;
    event.preventDefault();
    if (event.key.startsWith('Arrow') && following) setFollowing(false);
    if (event.key === 'ArrowLeft') longitude -= 8 / zoom;
    if (event.key === 'ArrowRight') longitude += 8 / zoom;
    if (event.key === 'ArrowUp') latitude = clamp(latitude + 8 / zoom, -89, 89);
    if (event.key === 'ArrowDown') latitude = clamp(latitude - 8 / zoom, -89, 89);
    if (event.key === '+') changeZoom(1.25);
    if (event.key === '-') changeZoom(1 / 1.25);
    requestView();
  });
  document.addEventListener('visibilitychange', () => { previousFollowTime = null; if (!document.hidden) requestView(); });
  const {animation, paths, identity} = lunar ? {
    animation:{frames:lunar.frames,metadata:{schema:'aquellas-lunas.eclipse-geometry.v1',step_seconds:30}},
    paths:{type:'FeatureCollection',features:[]},identity:viewConfig.identity,
  } : await loadGeometry();
  const visibility = lunar ? buildVisibility(lunar) : null;
  if (lunar) {
    root.dataset.visibilityCounts=JSON.stringify(visibility.counts);
    $('follow-shadow').textContent='Seguir la Luna';
    if(!lunar.contacts.U2) { $('totality').checked=false; $('totality').disabled=true; }
    if(!lunar.contacts.U1) { $('partial').checked=false; $('partial').disabled=true; }
  }
  root.dataset.eclipseId = identity.id; root.dataset.eclipseType = identity.type;
  const typeNames = {total:'total',annular:'anular',partial:'parcial',hybrid:'híbrido',penumbral:'penumbral'};
  const title = `Eclipse ${lunar ? 'lunar' : 'solar'} ${typeNames[identity.type]} · ${identity.date}`;
  $('eclipse-title').textContent = title; document.title = `${title} · ${catalogMode && document.querySelector('.eclipse-simulation-public') ? 'Simulación 3D | Aquellas Lunas' : 'Experimento local'}`;
  $('eclipse-description').textContent = lunar ? 'Visibilidad acumulada y horizonte lunar en movimiento' : `${identity.catalog_id} · Trayectoria y sombras sobre la Tierra`;
  if (catalogMode && $('eclipse-select')) $('eclipse-select').onchange = () => location.assign(`?id=${encodeURIComponent($('eclipse-select').value)}`);
  const frames = animation.frames;
  if (animation.metadata?.schema !== 'aquellas-lunas.eclipse-geometry.v1'
      || animation.metadata.step_seconds !== 30 || !Array.isArray(frames) || !frames.length
      || paths.type !== 'FeatureCollection' || !Array.isArray(paths.features)) {
    throw new Error('Formato de datos experimentales incompatible.');
  }
  const times = frames.map(frame => Date.parse(frame.utc));
  if (times.some((t, i) => !Number.isFinite(t) || (i && t - times[i - 1] !== 30000))) {
    throw new Error('Secuencia temporal inválida.');
  }
  const solar = {samples:frames.map(frame=>({utc:frame.utc,direction_earth_fixed:lunar ? (()=>{const d=frame.sun,r=Math.hypot(d.x,d.y,d.z);return {x:d.x/r,y:d.y/r,z:d.z/r};})() : axisIllumination(animation.metadata.elements,frame.ut1_hours)}))};
  root.dataset.illumination = lunar ? 'php-ephemerides' : 'precalculated-shadow-axis';
  if (solar.samples?.length !== frames.length || solar.samples.some((sample, i) => {
    const d = sample.direction_earth_fixed;
    return sample.utc !== frames[i].utc || !d || ![d.x, d.y, d.z].every(Number.isFinite)
      || Math.abs(Math.hypot(d.x, d.y, d.z) - 1) > .00001;
  })) throw new Error('Serie solar incompatible con las muestras.');
  function drawPaths() {
    const context = pathsSurface.context;
    context.clearRect(0, 0, maskWidth, maskWidth / 2);
    if (lunar) paintVisibility(context, visibility, key => $(key).checked);
    for (const feature of paths.features) {
      const role = feature.properties.role, geometry = feature.geometry;
      if (!geometry) continue;
      if (role === 'partial_visibility_sweep' && $('partial').checked) {
        strokeLines(context, boundaryLines(geometry), '#7de5ff', 2.5, [12, 8]);
      } else if (role === 'total_annular_sweep' && $('totality').checked) {
        paintPolygon(context, geometry, 'rgba(255,129,157,.2)');
      } else if (role === 'central_line' && $('central').checked) {
        strokeLines(context, [geometry.coordinates.map(([lon, lat]) => [lat, lon])], '#ffe68a', 3);
      } else if (role.startsWith('central_path_limit_branch_') && $('totality').checked) {
        strokeLines(context, [geometry.coordinates.map(([lon, lat]) => [lat, lon])], '#ff819d', 2);
      }
    }
    pathsSurface.texture.needsUpdate = true; requestView();
  }
  for (const input of document.querySelectorAll('[data-layer]')) input.onchange = () => {
    if (lunar || ['central', 'totality', 'partial'].includes(input.dataset.layer)) drawPaths();
    uniforms.showPenumbra.value = !lunar && $('penumbra').checked ? 1 : 0;
    uniforms.showUmbra.value = $('umbra').checked ? 1 : 0;
    if(lunar) uniforms.showHorizon.value=$('horizon').checked ? 1 : 0;
    coreOutline.visible = $('umbra').checked;
    material.bumpScale = $('relief').checked ? .018 : 0;
    requestView();
  };
  drawPaths();
  if (lunar) uniforms.showHorizon.value = $('horizon').checked ? 1 : 0;
  uniforms.showPenumbra.value = !lunar && $('penumbra').checked ? 1 : 0;
  uniforms.showUmbra.value = $('umbra').checked ? 1 : 0;
  coreOutline.visible = $('umbra').checked;
  material.bumpScale = $('relief').checked ? .018 : 0;
  const dateFormat = new Intl.DateTimeFormat('es-AR', {timeZone:'UTC',day:'numeric',month:'short',year:'numeric'});
  const clock = new Intl.DateTimeFormat('es-AR', {timeZone: 'UTC', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23'});
  let index = -1, playing = false, timer = null;
  const slider = $('timeline');
  slider.max = String(frames.length - 1);
  $('start-time').textContent = `${clock.format(times[0])} UTC`;
  $('end-time').textContent = `${clock.format(times.at(-1))} UTC`;
  function render(next) {
    next = Math.max(0, Math.min(frames.length - 1, next));
    if (next === index) return;
    index = next;
    const frame = frames[index];
    if(lunar) { uniforms.lunarMoon.value.set(frame.moon.x,frame.moon.z,-frame.moon.y); root.dataset.moonPosition=JSON.stringify(uniforms.lunarMoon.value.toArray()); }
    activeFrame = frame;
    const sun = solar.samples[index].direction_earth_fixed;
    uniforms.sunDirection.value.set(sun.x, sun.z, -sun.y).normalize();
    light.position.copy(uniforms.sunDirection.value).multiplyScalar(10);
    root.dataset.sunDirection = JSON.stringify(uniforms.sunDirection.value.toArray());
    const context = shadowSurface.context;
    context.clearRect(0, 0, maskWidth, maskWidth / 2);
    context.globalCompositeOperation = 'lighter';
    // Red/green encode independent binary coverage, never computed obscuration.
    if (frame.penumbra) paintPolygon(context, frame.penumbra, '#ff0000');
    if (frame.umbra_antumbra) paintPolygon(context, frame.umbra_antumbra, '#00ff00');
    context.globalCompositeOperation = 'source-over';
    uniforms.useLocalCore.value = 0;
    if (frame.umbra_antumbra) {
      const geometry = frame.umbra_antumbra;
      const polygons = geometry.type === 'Polygon' ? [geometry.coordinates] : geometry.coordinates;
      let west = Infinity, east = -Infinity, south = Infinity, north = -Infinity;
      for (const polygon of polygons) for (const ring of polygon) for (const [lon, lat] of ring) {
        west = Math.min(west, lon); east = Math.max(east, lon);
        south = Math.min(south, lat); north = Math.max(north, lat);
      }
      // Only change texture sampling density. For split antimeridian footprints,
      // keep the existing global mask instead of unwrapping or altering polygons.
      if (east - west < 180 && east > west && north > south) {
        const padX = (east - west) * .02, padY = (north - south) * .02;
        west -= padX; east += padX; south -= padY; north += padY;
        uniforms.coreBounds.value.set((west + 180) / 360, (south + 90) / 180,
          (east - west) / 360, (north - south) / 180);
        const coreContext = coreSurface.context;
        coreContext.setTransform(1, 0, 0, 1, 0, 0);
        coreContext.clearRect(0, 0, coreSize, coreSize);
        const scaleX = coreSize * 360 / ((east - west) * maskWidth);
        const scaleY = coreSize * 360 / ((north - south) * maskWidth);
        coreContext.setTransform(scaleX, 0, 0, scaleY,
          -(west + 180) / 360 * maskWidth * scaleX,
          -(90 - north) / 360 * maskWidth * scaleY);
        paintPolygon(coreContext, geometry, '#ffffff');
        coreSurface.texture.needsUpdate = true;
        uniforms.useLocalCore.value = 1;
      }
    }
    const outlineVertices = [];
    if (frame.umbra_antumbra) for (const line of boundaryLines(frame.umbra_antumbra)) {
      for (let i = 1; i < line.length; i++) for (const [lat, lon] of [line[i - 1], line[i]]) {
        pointOnGlobe(lon, lat, 1.0001).toArray(outlineVertices, outlineVertices.length);
      }
    }
    coreOutline.geometry.dispose();
    coreOutline.geometry = new THREE.BufferGeometry();
    coreOutline.geometry.setAttribute('position', new THREE.Float32BufferAttribute(outlineVertices, 3));
    shadowSurface.texture.needsUpdate = true;
    if (following) updateFollowFocus();
    requestView();
    slider.value = String(index);
    slider.setAttribute('aria-valuetext', `${clock.format(times[index])} UTC`);
    $('instant').dateTime = frame.utc;
    $('instant').textContent = `${dateFormat.format(times[index])} · ${clock.format(times[index])} UTC`;
    $('sample-count').textContent = `Muestra ${index + 1} / ${frames.length}`;
    $('frame-state').textContent = lunar ? lunarPhase(frame.utc,lunar.contacts) : frame.umbra_antumbra ? `${frame.central_type === 'annular' ? 'Antumbra' : frame.central_type === 'total' ? 'Umbra' : 'Núcleo'} y penumbra` : frame.penumbra ? 'Sólo penumbra' : 'Sin sombra sobre la Tierra';
    root.dataset.centralType = frame.central_type || 'none';
    root.dataset.frame = String(index);
  }
  function pause() {
    playing = false;
    clearTimeout(timer);
    timer = null;
    $('play').textContent = 'Reproducir';
    $('play').setAttribute('aria-pressed', 'false');
  }
  // One frame per tick, no skipped/interpolated shapes. Slow devices simply play slower.
  function schedule() {
    timer = setTimeout(() => {
      if (!playing) return;
      if (index === frames.length - 1) { pause(); return; }
      render(index + 1);
      schedule();
    }, 30000 / Number($('speed').value));
  }
  $('play').onclick = () => {
    if (playing) { pause(); return; }
    if (index === frames.length - 1) render(0);
    playing = true;
    $('play').textContent = 'Pausar';
    $('play').setAttribute('aria-pressed', 'true');
    schedule();
  };
  document.addEventListener('eclipse-renderer-lost', () => { pause(); setFollowing(false); $('follow-shadow').disabled = true; for (const control of document.querySelectorAll('.experiment-controls button, .experiment-controls input, .experiment-controls select')) control.disabled = true; });
  slider.oninput = () => { pause(); render(Number(slider.value)); };
  $('previous').onclick = () => { pause(); render(index - 1); };
  $('next').onclick = () => { pause(); render(index + 1); };
  // Nearest supplied sample to the catalog maximum; no new geometry.
  const maximumIndex = times.reduce((best, t, i) => Math.abs(t - Date.parse(identity.maximum_utc))
    < Math.abs(times[best] - Date.parse(identity.maximum_utc)) ? i : best, 0);
  $('maximum').onclick = () => { pause(); render(maximumIndex); };
  $('speed').onchange = () => { if (playing) { clearTimeout(timer); schedule(); } };
  document.addEventListener('visibilitychange', () => { if (document.hidden) pause(); });
  for (const control of document.querySelectorAll('.experiment-controls :disabled')) control.disabled = false;
  $('follow-shadow').disabled = false;
  setFollowing(false);
  render(maximumIndex);
  setFollowing(true);
  if (followTarget) {
    homeLongitude = THREE.MathUtils.radToDeg(Math.atan2(-followTarget.z,followTarget.x));
    homeLatitude = clamp(THREE.MathUtils.radToDeg(Math.asin(followTarget.y)),-89,89);
  }
  if (lunar) homeLongitude += 55;
  setFollowing(false); longitude = homeLongitude; latitude = homeLatitude;
  if (!lunar && identity.type === 'partial') {
    for (const id of ['central','totality','umbra']) { $(id).checked = false; $(id).disabled = true; $(id).onchange(); }
  }
  const requestedFrame = Number(initial.get('frame'));
  const requestedView = (initial.get('view') || '').split(',').map(Number);
  if (requestedView.length === 3 && requestedView.every(Number.isFinite)) {
    longitude = requestedView[0]; latitude = clamp(requestedView[1],-89,89); zoom = clamp(requestedView[2],.5,24);
  }
  render(initial.has('frame') && Number.isInteger(requestedFrame) && requestedFrame>=0 && requestedFrame<frames.length ? requestedFrame : maximumIndex);
  if (initial.get('follow') === 'true') setFollowing(true);
  drawView();
  $('geometry-source').onchange = () => {
    pause();
    const url = new URL(location.href);
    url.searchParams.set('source',$('geometry-source').value);
    url.searchParams.set('frame',String(index)); url.searchParams.set('view',[longitude,latitude,zoom].join(','));
    url.searchParams.set('speed',$('speed').value); url.searchParams.set('follow',String(following));
    url.searchParams.set('layers',[...document.querySelectorAll('[data-layer]:checked')].map(input=>input.dataset.layer).join(','));
    location.assign(url);
  };
  const geometryResources = performance.getEntriesByType('resource').filter(entry=>entry.name.includes('data.php?file=') || entry.name.includes('solar-eclipses.php?'));
  loadMetrics.encodedBodyBytes = geometryResources.reduce((sum,entry)=>sum+entry.encodedBodySize,0);
  loadMetrics.transferBytes = geometryResources.reduce((sum,entry)=>sum+entry.transferSize,0);
  loadMetrics.initialReadyMs = performance.now()-startedAt;
  loadMetrics.jsHeapBytes = performance.memory?.usedJSHeapSize ?? null;
  root.dataset.metrics = JSON.stringify(loadMetrics);
  if ($('load-metrics')) $('load-metrics').textContent = JSON.stringify(loadMetrics,null,2);
  root.dataset.maskWidth = String(maskWidth);
  root.dataset.state = 'ready';
  $('load-status').textContent = lunar ? `Globo 3D · ${frames.length} muestras de 30 s · Regiones fijas; horizonte lunar móvil · Arrastrá para rotar.` : `${source === 'alsg' ? 'ALSG 1.0 verificado' : 'Original JSON v1'} · ` + `Globo 3D · ${frames.length} muestras de 30 s · Sin interpolación · Arrastrá para rotar; rueda o botones para acercar.`;
} catch (error) {
  root.dataset.state = 'error';
  $('load-status').textContent = `No se pudo preparar la simulación. ${error.message} Recargá la página para reintentar.`;
  $('frame-state').textContent = 'Simulación no disponible';
}
