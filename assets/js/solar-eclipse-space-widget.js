import * as THREE from './vendor/three.module.min.js';
import { setupTimeline } from './real-eclipse-controls.js?v=20260819-angular-series';

import { createShadowSurface, updateShadowSurface } from './solar-eclipse-space-surfaces.js?v=20261016-didactic-scene';
import { interpolateAtTime, solarSpacePhysicalFrame, solarSpaceSceneGeometry } from './solar-eclipse-space-geometry.js?v=20261017-long-cones';

const clamp = (value, minimum, maximum) => Math.max(minimum, Math.min(maximum, value));

function configureTexture(texture, renderer) {
  texture.colorSpace = THREE.SRGBColorSpace;
  texture.wrapS = THREE.RepeatWrapping;
  texture.anisotropy = Math.min(8, renderer.capabilities.getMaxAnisotropy());
}


function addEclipseShadow(material, uniforms) {
  material.onBeforeCompile = (shader) => {
    Object.assign(shader.uniforms, uniforms);
    shader.vertexShader = shader.vertexShader
      .replace('void main() {', 'varying vec3 vEarthPoint;\nvoid main() {')
      .replace('#include <begin_vertex>', '#include <begin_vertex>\nvEarthPoint = (modelMatrix * vec4(position, 1.0)).xyz;');
    shader.fragmentShader = shader.fragmentShader
      .replace('void main() {', `varying vec3 vEarthPoint;
uniform vec3 eclipseSunPosition;
uniform vec3 eclipseMoonPosition;
uniform float eclipseSunRadius;
uniform float eclipseMoonRadius;
uniform vec3 eclipseSunDirection;
float diskOverlap(float sunRadius, float moonRadius, float separation) {
  if (separation >= sunRadius + moonRadius) return 0.0;
  if (separation <= abs(sunRadius - moonRadius)) return moonRadius >= sunRadius ? 1.0 : (moonRadius * moonRadius) / (sunRadius * sunRadius);
  float sunAngle = acos(clamp((separation * separation + sunRadius * sunRadius - moonRadius * moonRadius) / (2.0 * separation * sunRadius), -1.0, 1.0));
  float moonAngle = acos(clamp((separation * separation + moonRadius * moonRadius - sunRadius * sunRadius) / (2.0 * separation * moonRadius), -1.0, 1.0));
  float triangle = 0.5 * sqrt(max(0.0, (-separation + sunRadius + moonRadius) * (separation + sunRadius - moonRadius) * (separation - sunRadius + moonRadius) * (separation + sunRadius + moonRadius)));
  return (sunRadius * sunRadius * sunAngle + moonRadius * moonRadius * moonAngle - triangle) / (3.14159265 * sunRadius * sunRadius);
}
void main() {`)
      .replace('#include <opaque_fragment>', `
vec3 toSun = eclipseSunPosition - vEarthPoint;
vec3 toMoon = eclipseMoonPosition - vEarthPoint;
float sunAngularRadius = asin(clamp(eclipseSunRadius / length(toSun), 0.0, 1.0));
float moonAngularRadius = asin(clamp(eclipseMoonRadius / length(toMoon), 0.0, 1.0));
float separation = acos(clamp(dot(normalize(toSun), normalize(toMoon)), -1.0, 1.0));
float coverage = diskOverlap(sunAngularRadius, moonAngularRadius, separation);
// Fade only after the Sun clears the local horizon. Keeping the lower edge at
// zero prevents the apparent disk overlap from darkening the night hemisphere.
float solarAltitude = dot(normalize(vEarthPoint), normalize(eclipseSunDirection));
float daylight = smoothstep(0.0, 0.025, max(solarAltitude, 0.0));
// Physical obscuration, independent of visible cone switches and materials.
float eclipseDarkness = 0.94 * clamp(coverage, 0.0, 1.0) * daylight;
outgoingLight *= 1.0 - eclipseDarkness;
gl_FragColor = vec4(outgoingLight, diffuseColor.a);`);
  };
  material.customProgramCacheKey = () => 'aquellas-lunas-solar-space-shadow-v4-dayside-only';
}

document.querySelectorAll('[data-solar-space-eclipse]').forEach(async (root) => {
  const payload = JSON.parse(root.querySelector('[data-real-eclipse-payload]').textContent || '{}');
  const eclipse = payload.eclipse; const options = eclipse.animation; const host = root.querySelector('[data-eclipse-stage]');
  let renderer;
  try { renderer = new THREE.WebGLRenderer({antialias: true, alpha: false, powerPreference: 'high-performance'}); } catch (error) { root.classList.add('has-error'); return; }
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2)); renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.ACESFilmicToneMapping; renderer.toneMappingExposure = Number(options.exposure); renderer.setClearColor(0x01040c, 1);
  renderer.domElement.className = 'solar-space-eclipse__canvas'; host.append(renderer.domElement);
  const scene = new THREE.Scene(); const camera = new THREE.PerspectiveCamera(38, 1, 0.05, 500);
  const earthRadius = Number(eclipse.samples[0].earth_radius_km); const moonRadius = Number(eclipse.samples[0].moon_radius_km) / earthRadius;
  const uniforms = {
    eclipseSunPosition: {value: new THREE.Vector3()}, eclipseMoonPosition: {value: new THREE.Vector3()},
    eclipseSunRadius: {value: Number(eclipse.samples[0].sun_radius_km) / earthRadius}, eclipseMoonRadius: {value: moonRadius},
    eclipseSunDirection: {value: new THREE.Vector3()},
  };
  try {
    const loader = new THREE.TextureLoader(); const [earthTexture, moonTexture] = await Promise.all([loader.loadAsync(payload.textures.earth), loader.loadAsync(payload.textures.moon)]);
    configureTexture(earthTexture, renderer); configureTexture(moonTexture, renderer);
    const earthMaterial = new THREE.MeshStandardMaterial({map: earthTexture, roughness: 0.92, metalness: 0, emissive: 0x8196bc, emissiveMap: earthTexture, emissiveIntensity: 0.12}); addEclipseShadow(earthMaterial, uniforms);
    const earth = new THREE.Mesh(new THREE.SphereGeometry(1, 192, 96), earthMaterial); scene.add(earth);
    // A restrained atmosphere separates the night limb from the background.
    const atmosphere = new THREE.Mesh(new THREE.SphereGeometry(1.025, 64, 32), new THREE.ShaderMaterial({
      vertexShader: `varying vec3 n; varying vec3 v; void main() { vec4 p = modelViewMatrix * vec4(position, 1.0); n = normalize(normalMatrix * normal); v = normalize(-p.xyz); gl_Position = projectionMatrix * p; }`,
      fragmentShader: `varying vec3 n; varying vec3 v; void main() { float rim = pow(1.0 - abs(dot(normalize(n), normalize(v))), 3.0); gl_FragColor = vec4(0.14, 0.32, 0.58, rim * 0.26); }`,
      transparent: true, depthWrite: false, side: THREE.BackSide,
    }));
    scene.add(atmosphere);
    const moonMaterial = new THREE.MeshStandardMaterial({map: moonTexture, roughness: 1, metalness: 0, emissive: 0x939eae, emissiveMap: moonTexture, emissiveIntensity: 0.045});
    const moon = new THREE.Mesh(new THREE.SphereGeometry(moonRadius, 96, 48), moonMaterial); scene.add(moon);
    // Render only the far wall of each nested volume, outside -> inside.
    // Opaque Earth/Moon write depth first; transparent cones never write depth.
    const coneMaterial = (color, opacity, fillWeight, contourWeight, contourSoftness, fades = true) => new THREE.ShaderMaterial({
      uniforms: {
        color: {value: new THREE.Color(color)}, opacity: {value: opacity}, fadeStart: {value: .85},
        fillWeight: {value: fillWeight}, contourWeight: {value: contourWeight}, contourSoftness: {value: contourSoftness},
      },
      vertexShader: `varying vec2 coneUv; varying vec3 coneView; varying vec3 coneNormal;
        void main() { coneUv = uv; vec4 p = modelViewMatrix * vec4(position, 1.0); coneView = p.xyz; coneNormal = normalMatrix * normal; gl_Position = projectionMatrix * p; }`,
      fragmentShader: `uniform vec3 color; uniform float opacity; uniform float fadeStart;
        uniform float fillWeight; uniform float contourWeight; uniform float contourSoftness;
        varying vec2 coneUv; varying vec3 coneView; varying vec3 coneNormal;
        void main() {
          float fade = ${fades ? '1.0 - smoothstep(fadeStart, 1.0, coneUv.y)' : '1.0'};
          float facing = abs(dot(normalize(coneNormal), normalize(-coneView)));
          float silhouette = 1.0 - smoothstep(0.035, contourSoftness, facing);
          float surfaceAlpha = opacity * fade * clamp(fillWeight + contourWeight * silhouette, 0.0, 1.0);
          gl_FragColor = vec4(color, surfaceAlpha);
          #include <tonemapping_fragment>
          #include <colorspace_fragment>
        }`,
      transparent: true, depthWrite: false, depthTest: true, side: THREE.BackSide,
      blending: THREE.NormalBlending, premultipliedAlpha: false, dithering: true,
    });
    // Desaturated normal-blended surfaces read as shadow diagrams. Most of
    // their alpha is reserved for the camera-facing silhouette, not the fill.
    const penumbra = createShadowSurface(coneMaterial(0x697586, Number(options.penumbra_opacity) * 0.42, 0.16, 0.72, 0.34));
    const umbra = createShadowSurface(coneMaterial(0x303948, Number(options.core_opacity) * 0.50, 0.22, 0.66, 0.22, false), 'end');
    const antumbra = createShadowSurface(coneMaterial(0x725d67, Number(options.core_opacity) * 0.34, 0.16, 0.72, 0.26), 'start');
    penumbra.renderOrder = 1; umbra.renderOrder = 2; antumbra.renderOrder = 2; atmosphere.renderOrder = 3;
    scene.add(penumbra, umbra, antumbra);
    const sunlight = new THREE.DirectionalLight(0xfff5df, options.show_terminator ? 4.0 : 0);
    const ambient = new THREE.AmbientLight(0x8ca0c4, options.show_terminator ? Math.max(0.32, Number(options.ambient_intensity)) : Math.max(1.15, Number(options.ambient_intensity)));
    scene.add(sunlight, sunlight.target, ambient);

    // The Sun is a directional reference at an illustrative distance and size.
    const sun = new THREE.Mesh(new THREE.SphereGeometry(0.75, 32, 16), new THREE.MeshBasicMaterial({color: 0xffe4a0, toneMapped: false}));
    scene.add(sun);
    const sunIndicator = root.querySelector('[data-space-sun]');
    const sunArrow = sunIndicator.querySelector('[data-space-sun-arrow]');
    const sunLabel = sunIndicator.querySelector('[data-space-sun-label]');
    const sunDirection = new THREE.Vector3();
    let needsInitialView = true; let activeView = options.follow_shadow ? 'earth' : 'system';
    let currentMoon = new THREE.Vector3();
    const updateSunIndicator = () => {
      camera.updateMatrixWorld();
      const local = sun.position.clone().applyMatrix4(camera.matrixWorldInverse);
      const projected = sun.position.clone().project(camera);
      const inFrame = local.z < 0 && Math.abs(projected.x) < 0.9 && Math.abs(projected.y) < 0.8;
      // Camera-space x/y also remain well-defined when the Sun is behind the observer.
      const angle = Math.atan2(-local.y, local.x);
      sunArrow.style.transform = `rotate(${angle}rad)`;
      sunArrow.textContent = Math.hypot(local.x, local.y) < 0.01 && local.z > 0 ? '⊙' : '➜';
      sunLabel.textContent = inFrame ? 'Sol en la escena' : local.z > 0 ? 'Sol detrás de la vista' : 'Hacia el Sol';
      sunIndicator.dataset.sunInFrame = String(inFrame);
    };

    let yaw = 0.72; let pitch = 0.34; let cameraDistance = 9.4 / Number(options.zoom); let dragging = false; let lastX = 0; let lastY = 0;
    let followShadow = options.follow_shadow === true; const followButton = root.querySelector('[data-space-follow]');
    const cameraTarget = new THREE.Vector3();
    const updateCamera = () => {
      const effectiveDistance = cameraDistance / Math.min(1, camera.aspect);
      const far = Math.max(500, effectiveDistance + 150);
      if (camera.far !== far) { camera.far = far; camera.updateProjectionMatrix(); }
      const cosine = Math.cos(pitch); camera.position.set(cameraTarget.x + Math.sin(yaw) * cosine * effectiveDistance, cameraTarget.y + Math.sin(pitch) * effectiveDistance, cameraTarget.z + Math.cos(yaw) * cosine * effectiveDistance); camera.lookAt(cameraTarget);
    };
    const resetView = () => {
      // A sunlit three-quarter view; the orbit remains free immediately afterwards.
      const side = new THREE.Vector3().crossVectors(sunDirection, new THREE.Vector3(0, 1, 0)).normalize();
      const view = sunDirection.clone().multiplyScalar(0.75).addScaledVector(side, 0.66).normalize();
      yaw = Math.atan2(view.x, view.z); pitch = 0.34;
      cameraDistance = (activeView === 'system' ? Math.max(9.4, currentMoon.length() * 1.8) : 6.5) / Number(options.zoom);
      cameraTarget.copy(activeView === 'system' ? currentMoon.clone().multiplyScalar(.5) : new THREE.Vector3());
    };
    const selectView = (view) => {
      if (view === 'system' && followShadow) { followShadow = false; followButton?.setAttribute('aria-pressed', 'false'); }
      activeView = view; resetView();
      root.querySelectorAll('[data-space-view]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.spaceView === view)));
    };
    root.querySelectorAll('[data-space-view]').forEach(button => button.addEventListener('click', () => selectView(button.dataset.spaceView)));
    root.querySelector('[data-space-reset]')?.addEventListener('click', resetView);
    renderer.domElement.addEventListener('pointercancel', () => { dragging = false; });
    renderer.domElement.addEventListener('lostpointercapture', () => { dragging = false; });
    if (options.rotation === 'free') {
      renderer.domElement.addEventListener('pointerdown', (event) => { dragging = true; lastX = event.clientX; lastY = event.clientY; renderer.domElement.setPointerCapture(event.pointerId); });
      renderer.domElement.addEventListener('pointermove', (event) => { if (!dragging) return; yaw -= (event.clientX - lastX) * 0.006; pitch = clamp(pitch + (event.clientY - lastY) * 0.006, -1.25, 1.25); lastX = event.clientX; lastY = event.clientY; });
      renderer.domElement.addEventListener('pointerup', () => { dragging = false; });
      renderer.domElement.addEventListener('wheel', (event) => { event.preventDefault(); cameraDistance = clamp(cameraDistance * Math.exp(event.deltaY * 0.001), 2.2, 24); }, {passive: false});
    }
    followButton?.addEventListener('click', () => { followShadow = !followShadow; followButton.setAttribute('aria-pressed', String(followShadow)); if (followShadow) selectView('earth'); });
    const resize = () => { const bounds = host.getBoundingClientRect(); renderer.setSize(Math.max(1, bounds.width), Math.max(1, bounds.height), false); camera.aspect = bounds.width / Math.max(1, bounds.height); camera.updateProjectionMatrix(); };
    new ResizeObserver(resize).observe(host); resize();

    setupTimeline(root, payload, (progress, timestamp) => {
      const sample = interpolateAtTime(eclipse.samples, timestamp);
      const physical = solarSpacePhysicalFrame(sample);
      const geometry = solarSpaceSceneGeometry(physical, options.distance_scale);
      const moonPosition = geometry.moon;
      const shadowPoint = physical.surfacePoint;
      sunDirection.copy(geometry.sunDirection); sun.position.copy(geometry.sun);
      currentMoon.copy(moonPosition);
      if (needsInitialView) { selectView(activeView); needsInitialView = false; }
      earth.rotation.y = THREE.MathUtils.degToRad(Number(sample.greenwich_sidereal_angle_degrees));
      // The Earth shader ALWAYS receives uncompressed inertial coordinates.
      uniforms.eclipseSunPosition.value.copy(physical.sun); uniforms.eclipseMoonPosition.value.copy(physical.moon);
      uniforms.eclipseSunDirection.value.copy(physical.sunDirection);
      // Parallel light shares the astronomical Sun–Moon axis, not the visual Sun's
      // geocentric vector (which includes the genuine transverse impact offset).
      sunlight.target.position.copy(moonPosition);
      sunlight.position.copy(moonPosition).addScaledVector(sunDirection, 8);
      moon.position.copy(moonPosition); moon.visible = options.show_moon === true;
      root.dataset.moonRelativePosition = JSON.stringify({timestamp, x: moonPosition.x, y: moonPosition.y, z: moonPosition.z, distance: moonPosition.length()});
      penumbra.visible = options.show_penumbra === true;
      if (penumbra.visible) updateShadowSurface(penumbra, geometry.penumbra, sunDirection);
      umbra.visible = options.show_core === true;
      if (umbra.visible) updateShadowSurface(umbra, geometry.umbra, sunDirection);
      antumbra.visible = options.show_core === true && geometry.antumbraVisibility > 0;
      antumbra.material.uniforms.opacity.value = Number(options.core_opacity) * 0.34 * geometry.antumbraVisibility;
      if (antumbra.visible) updateShadowSurface(antumbra, geometry.antumbra, sunDirection);
      penumbra.material.uniforms.fadeStart.value = (geometry.moonU + 2) / (geometry.moonU - geometry.farU);
      antumbra.material.uniforms.fadeStart.value = Math.max(0, (geometry.apexU + 2) / (geometry.apexU - geometry.farU));
      const restingTarget = activeView === 'system' ? moonPosition.clone().multiplyScalar(.5) : new THREE.Vector3();
      if (!dragging) cameraTarget.lerp(followShadow ? shadowPoint.clone().multiplyScalar(0.55) : restingTarget, followShadow ? 0.12 : 0.08);
      updateCamera(); updateSunIndicator(); renderer.render(scene, camera);
    });
    root.classList.add('is-ready'); root.dataset.spaceEclipseState = 'ready';
  } catch (error) {
    console.error('Widget de eclipse solar desde el espacio:', error); root.classList.add('has-error');
    const loading = root.querySelector('.lunar-widget__loading'); if (loading) loading.textContent = 'No se pudo cargar la visualización.';
  }
});
