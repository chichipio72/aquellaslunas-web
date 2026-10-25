import * as THREE from './vendor/three.module.min.js';
import { lunarExportDateLabel, lunarExportFramePlan, lunarExportTimelinePosition } from './lunar-libration-export-timeline.js';

const axisX = new THREE.Vector3(1, 0, 0);
const axisY = new THREE.Vector3(0, 1, 0);
const axisZ = new THREE.Vector3(0, 0, 1);
const clamp = (value, minimum, maximum) => Math.max(minimum, Math.min(maximum, value));
const EXPORT_FPS = 30;
const EXPORT_BITRATE = 12000000;
const AVC_CODEC_CANDIDATES = ['avc1.64002a', 'avc1.4d402a', 'avc1.42e02a'];
const WATERMARK_FONT_FAMILY = 'Gloria Hallelujah';
const WATERMARK_TEXT = 'Aquellas_Lunas';
let mp4ModuleRequest = null;
let watermarkFontRequest = null;

const loadMp4Module = () => {
  mp4ModuleRequest ||= import('./vendor/mediabunny-mp4-1.61.6.min.js');
  return mp4ModuleRequest;
};

const loadWatermarkFont = () => {
  if (!document.fonts?.load) return Promise.reject(new Error('El navegador no permite verificar la tipografía de la marca de agua.'));
  watermarkFontRequest ||= document.fonts.load(`32px "${WATERMARK_FONT_FAMILY}"`, WATERMARK_TEXT).then((fonts) => {
    if (fonts.length === 0 || !document.fonts.check(`32px "${WATERMARK_FONT_FAMILY}"`, WATERMARK_TEXT)) {
      throw new Error('No se pudo cargar Gloria Hallelujah para la marca de agua.');
    }
  });
  return watermarkFontRequest;
};

async function supportedAvcCodec(width, height) {
  if (!window.isSecureContext) {
    return { codec: null, reason: `WebCodecs requiere HTTPS o localhost; ${window.location.origin} es un contexto HTTP no seguro.` };
  }
  if (typeof VideoEncoder === 'undefined' || typeof VideoEncoder.isConfigSupported !== 'function') {
    return { codec: null, reason: 'Edge no expone VideoEncoder/WebCodecs en este contexto.' };
  }
  const errors = [];
  for (const codec of AVC_CODEC_CANDIDATES) {
    try {
      const result = await VideoEncoder.isConfigSupported({
        codec,
        width,
        height,
        bitrate: EXPORT_BITRATE,
        framerate: EXPORT_FPS,
        latencyMode: 'quality',
        hardwareAcceleration: 'no-preference',
        avc: { format: 'avc' },
      });
      if (result.supported) return { codec, reason: '' };
    } catch (error) {
      errors.push(error instanceof Error ? error.message : String(error));
      // Try the next broadly compatible AVC profile before using the WebM fallback.
    }
  }
  return {
    codec: null,
    reason: errors[0]
      ? `El codificador H.264 rechazó la configuración: ${errors[0]}`
      : 'El navegador no admite H.264 a la resolución y 30 FPS solicitados mediante WebCodecs.',
  };
}

function exportCanceledError() {
  return new DOMException('Exportación cancelada.', 'AbortError');
}

function wallpaperColor(hex, brightness, gradientOffset = 0) {
  const normalized = /^#[0-9a-f]{6}$/i.test(hex) ? hex.slice(1) : '000000';
  const adjustment = Math.round((brightness + gradientOffset) * 255);
  const channels = [0, 2, 4].map((offset) => clamp(parseInt(normalized.slice(offset, offset + 2), 16) + adjustment, 0, 255));
  return `rgb(${channels.join(', ')})`;
}

function paintWallpaperBackground(context, width, height, wallpaper = {}) {
  const color = String(wallpaper.background_color || '#000000');
  const brightness = clamp(Number(wallpaper.background_brightness) || 0, 0, 0.3);
  const gradientStrength = clamp(Number(wallpaper.background_gradient) || 0, 0, 0.3);
  const gradient = context.createLinearGradient(0, 0, width, 0);
  gradient.addColorStop(0, wallpaperColor(color, brightness, -gradientStrength * 0.35));
  gradient.addColorStop(0.5, wallpaperColor(color, brightness, gradientStrength));
  gradient.addColorStop(1, wallpaperColor(color, brightness, -gradientStrength * 0.35));
  context.fillStyle = gradient;
  context.fillRect(0, 0, width, height);
}

function roundedRectanglePath(context, x, y, width, height, radius) {
  const corner = Math.min(radius, width / 2, height / 2);
  context.beginPath();
  context.moveTo(x + corner, y);
  context.lineTo(x + width - corner, y);
  context.quadraticCurveTo(x + width, y, x + width, y + corner);
  context.lineTo(x + width, y + height - corner);
  context.quadraticCurveTo(x + width, y + height, x + width - corner, y + height);
  context.lineTo(x + corner, y + height);
  context.quadraticCurveTo(x, y + height, x, y + height - corner);
  context.lineTo(x, y + corner);
  context.quadraticCurveTo(x, y, x + corner, y);
  context.closePath();
}

function paintLibrationWatermark(context, width, height, enabled) {
  context.clearRect(0, 0, width, height);
  if (!enabled || width <= 0 || height <= 0) return;
  const reelLayout = height / width >= 1.6;
  const fontSize = clamp(Math.round(width * 0.033), 14, 42);
  const iconSize = fontSize * 1.08;
  const gap = fontSize * 0.42;
  const rightMargin = reelLayout ? width * 0.105 : Math.min(width, height) * 0.055;
  const bottomMargin = reelLayout ? height * 0.135 : Math.min(width, height) * 0.055;
  const centerY = height - bottomMargin - iconSize / 2;

  context.save();
  context.globalAlpha = 0.7;
  context.fillStyle = '#d7d9de';
  context.strokeStyle = '#d7d9de';
  context.lineCap = 'round';
  context.lineJoin = 'round';
  context.font = `400 ${fontSize}px "${WATERMARK_FONT_FAMILY}"`;
  context.textAlign = 'right';
  context.textBaseline = 'alphabetic';
  const textMetrics = context.measureText(WATERMARK_TEXT);
  const textWidth = textMetrics.width;
  const textBaseline = centerY + (textMetrics.actualBoundingBoxAscent - textMetrics.actualBoundingBoxDescent) / 2;
  const textRight = width - rightMargin;
  const iconX = textRight - textWidth - gap - iconSize;
  const iconY = centerY - iconSize / 2;
  const lineWidth = Math.max(1.5, iconSize * 0.09);
  context.lineWidth = lineWidth;
  roundedRectanglePath(context, iconX, iconY, iconSize, iconSize, iconSize * 0.24);
  context.stroke();
  context.beginPath();
  context.arc(iconX + iconSize * 0.5, iconY + iconSize * 0.5, iconSize * 0.215, 0, Math.PI * 2);
  context.stroke();
  context.beginPath();
  context.arc(iconX + iconSize * 0.75, iconY + iconSize * 0.25, lineWidth * 0.62, 0, Math.PI * 2);
  context.fill();
  context.fillText(WATERMARK_TEXT, textRight, textBaseline);
  context.restore();
}

function paintLibrationDate(context, width, height, enabled, timestamp, timeZone) {
  if (!enabled || width <= 0 || height <= 0) return;
  const reelLayout = height / width >= 1.6;
  const fontSize = clamp(Math.round(width * 0.031), 14, 40);
  const leftMargin = reelLayout ? width * 0.105 : Math.min(width, height) * 0.055;
  const bottomMargin = reelLayout ? height * 0.135 : Math.min(width, height) * 0.055;
  const centerY = height - bottomMargin - fontSize * 0.54;
  const label = lunarExportDateLabel(timestamp, timeZone);
  const characterWidth = fontSize * 0.64;

  context.save();
  context.globalAlpha = 0.78;
  context.fillStyle = '#d7d9de';
  context.font = `600 ${fontSize}px ui-monospace, SFMono-Regular, Menlo, Consolas, "Liberation Mono", monospace`;
  context.textAlign = 'center';
  context.textBaseline = 'middle';
  context.shadowColor = 'rgba(0, 0, 0, 0.72)';
  context.shadowBlur = Math.max(2, fontSize * 0.16);
  for (let index = 0; index < label.length; index += 1) {
    context.fillText(label[index], leftMargin + characterWidth * (index + 0.5), centerY);
  }
  context.restore();
}

function paintLibrationOverlays(context, width, height, watermarkEnabled, dateEnabled, timestamp, timeZone) {
  paintLibrationWatermark(context, width, height, watermarkEnabled);
  paintLibrationDate(context, width, height, dateEnabled, timestamp, timeZone);
}

function glowRgba(hex, alpha) {
  const normalized = /^#[0-9a-f]{6}$/i.test(hex) ? hex.slice(1) : 'dbe5ff';
  const channels = [0, 2, 4].map((offset) => parseInt(normalized.slice(offset, offset + 2), 16));
  return `rgba(${channels.join(', ')}, ${clamp(alpha, 0, 1).toFixed(4)})`;
}

function paintGlowGradient(context, centerX, centerY, moonRadius, outerRadius, color, alpha, softness) {
  if (alpha <= 0 || outerRadius <= moonRadius) return;
  const gradient = context.createRadialGradient(centerX, centerY, moonRadius * 0.55, centerX, centerY, outerRadius);
  const limbStop = Math.min(0.82, moonRadius / outerRadius);
  const fadeStop = limbStop + (1 - limbStop) * (1 - softness * 0.72);
  gradient.addColorStop(0, glowRgba(color, alpha * 0.12));
  gradient.addColorStop(limbStop, glowRgba(color, alpha));
  gradient.addColorStop(Math.min(0.98, fadeStop), glowRgba(color, alpha * 0.2));
  gradient.addColorStop(1, glowRgba(color, 0));
  context.fillStyle = gradient;
  context.fillRect(centerX - outerRadius, centerY - outerRadius, outerRadius * 2, outerRadius * 2);
}

function paintDiffuseGradient(context, centerX, centerY, radius, color, alpha, softness, rotation = 0, stretchX = 1, stretchY = 1) {
  if (alpha <= 0 || radius <= 0) return;
  const fadeStart = 0.12 + (1 - softness) * 0.18;
  const gradient = context.createRadialGradient(0, 0, 0, 0, 0, radius);
  gradient.addColorStop(0, glowRgba(color, alpha * 0.55));
  gradient.addColorStop(fadeStart, glowRgba(color, alpha * 0.42));
  gradient.addColorStop(0.55, glowRgba(color, alpha * 0.14));
  gradient.addColorStop(0.82, glowRgba(color, alpha * 0.035));
  gradient.addColorStop(1, glowRgba(color, 0));
  context.save();
  context.translate(centerX, centerY);
  context.rotate(rotation);
  context.scale(stretchX, stretchY);
  context.fillStyle = gradient;
  context.fillRect(-radius, -radius, radius * 2, radius * 2);
  context.restore();
}

function paintLibrationGlow(context, width, height, moonRadius, wallpaper, illumination, brightLimbRadians, intensityScale = 1) {
  const mode = String(wallpaper.glow_mode || 'off');
  if (mode === 'off') return;
  const intensity = clamp((Number(wallpaper.glow_intensity) || 0) * intensityScale, 0, 1);
  const radiusFactor = clamp(Number(wallpaper.glow_radius) || 1.65, 1.05, 3);
  const softness = clamp(Number(wallpaper.glow_softness) || 0.75, 0.1, 1);
  const color = String(wallpaper.glow_color || '#dbe5ff');
  const directionalWeight = clamp(Number(wallpaper.glow_directional_weight) || 0, 0, 2);
  const symmetricWeight = clamp(Number(wallpaper.glow_symmetric_weight) || 0, 0, 2);
  const fullMoonBoost = clamp(Number(wallpaper.glow_full_moon_boost) || 0, 0, 2);
  const centerX = width / 2;
  const centerY = height / 2;
  const directionX = Math.sin(brightLimbRadians);
  const directionY = -Math.cos(brightLimbRadians);
  const fullOpening = smoothstep(clamp((illumination - 0.78) / 0.22, 0, 1));
  context.save();
  context.globalCompositeOperation = 'screen';
  if (mode === 'sky_diffusion') {
    const phaseOpening = smoothstep(clamp((illumination - 0.08) / 0.8, 0, 1));
    const extent = moonRadius * radiusFactor * (1.12 + phaseOpening * 0.38);
    const directionalAlpha = intensity * 0.48 * directionalWeight * Math.sqrt(illumination) * Math.pow(1 - illumination, 0.42);
    const symmetricAlpha = intensity * 0.32 * (symmetricWeight * Math.pow(illumination, 1.15) + fullMoonBoost * fullOpening);
    const offset = moonRadius * (0.72 - phaseOpening * 0.28);
    const angle = Math.atan2(directionY, directionX);
    paintDiffuseGradient(context, centerX, centerY, extent, color, symmetricAlpha, softness, 0, 1.16, 0.92 + fullOpening * 0.16);
    paintDiffuseGradient(context, centerX + directionX * offset, centerY + directionY * offset, extent * 0.86, color, directionalAlpha, softness, angle, 1.34 - phaseOpening * 0.14, 0.62 + phaseOpening * 0.28);
    paintDiffuseGradient(context, centerX + directionX * offset * 0.45, centerY + directionY * offset * 0.45, extent * 1.08, color, directionalAlpha * 0.34, Math.min(1, softness + 0.15), angle, 1.08, 0.88);
  } else {
    const directionalAlpha = intensity * directionalWeight * Math.sqrt(illumination) * Math.pow(1 - illumination, 0.55);
    const symmetricAlpha = intensity * (symmetricWeight * Math.pow(illumination, 1.2) + fullMoonBoost * fullOpening);
    const outerRadius = moonRadius * radiusFactor * (0.82 + illumination * 0.22);
    const offset = moonRadius * (0.56 - illumination * 0.3);
    paintGlowGradient(context, centerX, centerY, moonRadius, outerRadius, color, symmetricAlpha, softness);
    paintGlowGradient(context, centerX + directionX * offset, centerY + directionY * offset, moonRadius * 0.72, outerRadius, color, directionalAlpha, softness);
  }
  context.restore();
}

function configureTexture(texture, renderer, colorSpace) {
  texture.colorSpace = colorSpace;
  texture.wrapS = THREE.RepeatWrapping;
  texture.anisotropy = Math.min(8, renderer.capabilities.getMaxAnisotropy());
}

function addAppearanceShader(material, appearance) {
  const uniforms = {
    textureContrast: { value: Number(appearance.texture_contrast) },
    textureBrightness: { value: Number(appearance.texture_brightness) },
    textureGamma: { value: Number(appearance.texture_gamma) },
    textureSaturation: { value: Number(appearance.texture_saturation) },
  };
  material.onBeforeCompile = (shader) => {
    Object.assign(shader.uniforms, uniforms);
    shader.fragmentShader = shader.fragmentShader
      .replace('#include <map_pars_fragment>', `#include <map_pars_fragment>
uniform float textureContrast;
uniform float textureBrightness;
uniform float textureGamma;
uniform float textureSaturation;`)
      .replace('#include <map_fragment>', `#include <map_fragment>
diffuseColor.rgb = (diffuseColor.rgb - 0.5) * textureContrast + 0.5;
diffuseColor.rgb *= textureBrightness;
float textureLuma = dot(diffuseColor.rgb, vec3(0.2126, 0.7152, 0.0722));
diffuseColor.rgb = mix(vec3(textureLuma), diffuseColor.rgb, textureSaturation);
diffuseColor.rgb = pow(max(diffuseColor.rgb, vec3(0.0)), vec3(1.0 / textureGamma));`);
  };
  material.customProgramCacheKey = () => 'aquellas-lunas-libration-widget-v1';
  return uniforms;
}

function visualProfiles(appearance, wallpaper) {
  const glow = {
    glowMode: String(wallpaper.glow_mode || 'off'),
    glowColor: String(wallpaper.glow_color || '#dbe5ff'),
    glowRadius: Number(wallpaper.glow_radius || 1.65),
    glowSoftness: Number(wallpaper.glow_softness || 0.75),
    backgroundBrightness: clamp(Number(wallpaper.background_brightness) || 0, 0, 0.3),
    backgroundGradient: clamp(Number(wallpaper.background_gradient) || 0, 0, 0.3),
  };
  return {
    enhanced: {
      ...glow,
      sunIntensity: Number(appearance.sun_intensity),
      ambientIntensity: Number(appearance.ambient_intensity),
      sunColor: '#fff7e8',
      ambientColor: '#73809b',
      textureContrast: Number(appearance.texture_contrast),
      textureBrightness: Number(appearance.texture_brightness),
      textureGamma: Number(appearance.texture_gamma),
      textureSaturation: Number(appearance.texture_saturation),
      exposure: Number(appearance.exposure),
      roughness: 1,
      metalness: 0,
      bumpScale: Number(appearance.bump_scale),
      normalScaleX: Number(appearance.normal_scale_x),
      normalScaleY: Number(appearance.normal_scale_y),
      glowScale: 1,
      topography: false,
      displacementScale: 1,
      shadows: false,
    },
    nasa: {
      ...glow,
      sunIntensity: 2.1,
      ambientIntensity: 0.035,
      sunColor: '#fffaf2',
      ambientColor: '#9098a6',
      textureContrast: 1.08,
      textureBrightness: 1.02,
      textureGamma: 1,
      textureSaturation: 0.78,
      exposure: 1.12,
      roughness: 1,
      metalness: 0,
      bumpScale: 0.025,
      normalScaleX: 1,
      normalScaleY: 1,
      glowScale: 0,
      topography: false,
      displacementScale: 1,
      shadows: false,
    },
    nasa_topography: {
      ...glow,
      sunIntensity: 2.1,
      ambientIntensity: 0.035,
      sunColor: '#fffaf2',
      ambientColor: '#9098a6',
      textureContrast: 1.08,
      textureBrightness: 1.02,
      textureGamma: 1,
      textureSaturation: 0.78,
      exposure: 1.12,
      roughness: 1,
      metalness: 0,
      bumpScale: 0.025,
      normalScaleX: 1,
      normalScaleY: 1,
      glowScale: 0,
      topography: true,
      displacementScale: 1,
      shadows: true,
    },
    telescope: {
      ...glow,
      sunIntensity: 2,
      ambientIntensity: 0.02,
      sunColor: '#fffdf8',
      ambientColor: '#e3e6eb',
      textureContrast: 1.12,
      textureBrightness: 1.04,
      textureGamma: 0.98,
      textureSaturation: 0.05,
      exposure: 1.08,
      roughness: 1,
      metalness: 0,
      bumpScale: 0.022,
      normalScaleX: 1,
      normalScaleY: 1,
      glowScale: 0.08,
      topography: false,
      displacementScale: 1,
      shadows: false,
    },
  };
}

function customProfileFromPayload(custom, profiles) {
  if (!custom || typeof custom !== 'object') return null;
  const base = Object.hasOwn(profiles, custom.base) ? custom.base : 'nasa';
  return {
    base,
    values: {
      ...profiles[base],
      sunIntensity: Number(custom.sun_intensity),
      sunColor: String(custom.sun_color),
      ambientIntensity: Number(custom.ambient_intensity),
      ambientColor: String(custom.ambient_color),
      exposure: Number(custom.exposure),
      textureBrightness: Number(custom.texture_brightness),
      textureContrast: Number(custom.texture_contrast),
      textureGamma: Number(custom.texture_gamma),
      textureSaturation: Number(custom.texture_saturation),
      normalScaleX: Number(custom.normal_scale),
      normalScaleY: Number(custom.normal_scale),
      roughness: Number(custom.roughness),
      metalness: Number(custom.metalness),
      glowScale: Number(custom.glow_scale),
      glowMode: String(custom.glow_mode),
      glowColor: String(custom.glow_color),
      glowRadius: Number(custom.glow_radius),
      glowSoftness: Number(custom.glow_softness),
      backgroundBrightness: custom.background_brightness === null || custom.background_brightness === undefined
        ? profiles[base].backgroundBrightness
        : clamp(Number(custom.background_brightness) || 0, 0, 0.3),
      backgroundGradient: custom.background_gradient === null || custom.background_gradient === undefined
        ? profiles[base].backgroundGradient
        : clamp(Number(custom.background_gradient) || 0, 0, 0.3),
      topography: custom.topography === true,
      displacementScale: Number(custom.displacement_scale),
      shadows: custom.shadows === true,
    },
  };
}

function interpolate(first, second, fraction) {
  return first + (second - first) * fraction;
}

function interpolateAngle(first, second, fraction) {
  let difference = (second - first) % 360;
  if (difference > 180) difference -= 360;
  if (difference < -180) difference += 360;
  return first + difference * fraction;
}

function sampleAt(samples, progress) {
  const scaled = clamp(progress, 0, 1) * (samples.length - 1);
  const index = Math.min(samples.length - 2, Math.floor(scaled));
  const fraction = scaled - index;
  const first = samples[index];
  const second = samples[index + 1];
  const sun = new THREE.Vector3(
    interpolate(Number(first.sun.x), Number(second.sun.x), fraction),
    interpolate(Number(first.sun.y), Number(second.sun.y), fraction),
    interpolate(Number(first.sun.z), Number(second.sun.z), fraction),
  ).normalize();
  return {
    distance: interpolate(Number(first.distance), Number(second.distance), fraction),
    diameter: interpolate(Number(first.diameter), Number(second.diameter), fraction),
    longitude: interpolateAngle(Number(first.longitude), Number(second.longitude), fraction),
    latitude: interpolate(Number(first.latitude), Number(second.latitude), fraction),
    diskAngle: interpolateAngle(Number(first.disk_angle), Number(second.disk_angle), fraction),
    illumination: interpolate(Number(first.illumination), Number(second.illumination), fraction),
    timestamp: interpolate(Date.parse(first.datetime), Date.parse(second.datetime), fraction),
    sun,
  };
}

function smoothstep(value) {
  const bounded = clamp(value, 0, 1);
  return bounded * bounded * (3 - 2 * bounded);
}

function loopSampleAt(samples, progress, blendFraction) {
  const forwardSample = sampleAt(samples, progress);
  const blendStart = 1 - blendFraction;
  if (progress <= blendStart) return forwardSample;

  const firstSample = sampleAt(samples, 0);
  const fraction = smoothstep((progress - blendStart) / blendFraction);
  return {
    distance: interpolate(forwardSample.distance, firstSample.distance, fraction),
    diameter: interpolate(forwardSample.diameter, firstSample.diameter, fraction),
    longitude: interpolateAngle(forwardSample.longitude, firstSample.longitude, fraction),
    latitude: interpolate(forwardSample.latitude, firstSample.latitude, fraction),
    diskAngle: interpolateAngle(forwardSample.diskAngle, firstSample.diskAngle, fraction),
    illumination: interpolate(forwardSample.illumination, firstSample.illumination, fraction),
    // El reloj del ciclo sigue avanzando: el blend afecta sólo al estado visual.
    timestamp: forwardSample.timestamp,
    sun: forwardSample.sun.clone().lerp(firstSample.sun, fraction).normalize(),
  };
}

function consecutiveCycleSampleAt(cycles, progress, blendFraction) {
  const position = lunarExportTimelinePosition(progress, cycles.length, blendFraction);
  const forwardSample = sampleAt(cycles[position.cycleIndex], position.cycleProgress);
  if (position.closingBlend <= 0) return forwardSample;
  const firstSample = sampleAt(cycles[0], 0);
  const fraction = smoothstep(position.closingBlend);
  return {
    distance: interpolate(forwardSample.distance, firstSample.distance, fraction),
    diameter: interpolate(forwardSample.diameter, firstSample.diameter, fraction),
    longitude: interpolateAngle(forwardSample.longitude, firstSample.longitude, fraction),
    latitude: interpolate(forwardSample.latitude, firstSample.latitude, fraction),
    diskAngle: interpolateAngle(forwardSample.diskAngle, firstSample.diskAngle, fraction),
    illumination: interpolate(forwardSample.illumination, firstSample.illumination, fraction),
    timestamp: forwardSample.timestamp,
    sun: forwardSample.sun.clone().lerp(firstSample.sun, fraction).normalize(),
  };
}

async function mountLibrationWidget(container) {
  const data = container.querySelector('[data-libration-payload]');
  if (!data) return;
  let payload;
  try {
    payload = JSON.parse(data.textContent || '');
  } catch (error) {
    console.error('Widget de libración: payload inválido.', error);
    container.dataset.librationState = 'fallback';
    return;
  }
  let samples = Array.isArray(payload.samples) ? payload.samples : [];
  if (samples.length < 2) return;

  let renderer;
  try {
    renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'high-performance' });
  } catch (error) {
    container.dataset.librationState = 'fallback';
    return;
  }
  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(32, 1, 0.1, 100);
  const baseCameraDistance = 4.15;
  const cameraZoom = clamp(Number(payload.animation.zoom || 1), 0.65, 1.35);
  const configuredSize = clamp(Number(payload.appearance.size_percent || 100) / 100, 0.85, 1.2);
  camera.position.set(0, 0, 6);
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = Number(payload.appearance.exposure);
  renderer.domElement.className = 'libration-widget__canvas';
  renderer.domElement.setAttribute('aria-hidden', 'true');

  try {
    const loader = new THREE.TextureLoader();
    const requests = [loader.loadAsync(payload.textures.albedo)];
    if (payload.textures.relief) requests.push(loader.loadAsync(payload.textures.relief));
    const [albedo, relief = null] = await Promise.all(requests);
    configureTexture(albedo, renderer, THREE.SRGBColorSpace);
    if (relief) configureTexture(relief, renderer, THREE.NoColorSpace);
    const materialOptions = { map: albedo, roughness: 1, metalness: 0 };
    if (payload.appearance.relief_mode === 'normal') materialOptions.normalMap = relief;
    if (payload.appearance.relief_mode === 'bump') materialOptions.bumpMap = relief;
    const material = new THREE.MeshStandardMaterial(materialOptions);
    material.bumpScale = Number(payload.appearance.bump_scale);
    material.normalScale.set(Number(payload.appearance.normal_scale_x), Number(payload.appearance.normal_scale_y));
    const appearanceUniforms = addAppearanceShader(material, payload.appearance);

    const baseGeometry = new THREE.SphereGeometry(1, 192, 96);
    const moon = new THREE.Mesh(baseGeometry, material);
    moon.rotation.y = -Math.PI / 2;
    const longitudeGroup = new THREE.Group();
    const latitudeGroup = new THREE.Group();
    const diskGroup = new THREE.Group();
    longitudeGroup.add(moon);
    latitudeGroup.add(longitudeGroup);
    diskGroup.add(latitudeGroup);
    scene.add(diskGroup);
    const sunlight = new THREE.DirectionalLight(0xfff7e8, Number(payload.appearance.sun_intensity));
    sunlight.target.position.set(0, 0, 0);
    const ambientLight = new THREE.AmbientLight(0x73809b, Number(payload.appearance.ambient_intensity));
    scene.add(sunlight, sunlight.target, ambientLight);
    const backgroundCanvas = document.createElement('canvas');
    backgroundCanvas.className = 'libration-widget__background';
    backgroundCanvas.setAttribute('aria-hidden', 'true');
    const watermarkCanvas = document.createElement('canvas');
    watermarkCanvas.className = 'libration-widget__watermark';
    watermarkCanvas.setAttribute('aria-hidden', 'true');
    const stage = container.querySelector('[data-libration-stage]');
    stage.append(backgroundCanvas, renderer.domElement, watermarkCanvas);

    const toggle = container.querySelector('[data-libration-toggle]');
    const progressControl = container.querySelector('[data-libration-progress]');
    const dateOutput = container.querySelector('[data-libration-date]');
    const valuesOutput = container.querySelector('[data-libration-values]');
    const profileControl = container.querySelector('[data-libration-profile]');
    const status = container.querySelector('[data-libration-status]');
    const profiles = visualProfiles(payload.appearance, payload.wallpaper);
    const restoredCustom = customProfileFromPayload(payload.animation.custom || payload.animation.custom_defaults, profiles);
    let customBaseKey = restoredCustom?.base || 'nasa';
    let customValues = restoredCustom?.values || null;
    if (customValues) profiles.custom = customValues;
    let profileKey = Object.hasOwn(profiles, payload.animation.profile) ? payload.animation.profile : 'enhanced';
    let activeProfile = profiles[profileKey];
    let activeWallpaper = { ...payload.wallpaper };
    const customControls = [...container.querySelectorAll('[data-custom-param]')];
    const customReset = container.querySelector('[data-custom-reset]');
    const syncCustomControls = () => {
      customControls.forEach((control) => {
        const key = control.dataset.customParam;
        let value = activeProfile[key];
        if (key === 'normalScale') value = (Number(activeProfile.normalScaleX) + Number(activeProfile.normalScaleY)) / 2;
        if (control instanceof HTMLInputElement && control.type === 'checkbox') control.checked = value === true;
        else control.value = String(value);
        const output = container.querySelector(`[data-custom-output="${CSS.escape(key)}"]`);
        if (output) output.textContent = Number(value).toFixed(control.step && Number(control.step) < 0.1 ? 2 : 1);
      });
      if (customReset) customReset.textContent = `Restablecer ${profileControl?.querySelector(`option[value="${CSS.escape(customBaseKey)}"]`)?.textContent || 'perfil de partida'}`;
    };
    let topographyGeometry = null;
    let topographyTexture = null;
    let topographyRequest = null;
    const topography = payload.topography || {};
    const topographySupported = Boolean(
      payload.textures.topography_height
      && renderer.capabilities.maxVertexTextures > 0
      && renderer.capabilities.maxTextureSize >= Number(topography.texture_width || 4096),
    );
    const disableExperimentalTopography = () => {
      moon.geometry = baseGeometry;
      moon.castShadow = false;
      moon.receiveShadow = false;
      const hadDisplacement = material.displacementMap !== null;
      material.displacementMap = null;
      material.displacementScale = 0;
      material.displacementBias = 0;
      if (hadDisplacement) material.needsUpdate = true;
      sunlight.castShadow = false;
      renderer.shadowMap.enabled = false;
      if (container.dataset.topographyState === 'ready') container.dataset.topographyState = 'inactive';
    };
    const enableExperimentalTopography = () => {
      if (!topographyTexture || !topographyGeometry) return;
      const referenceRadius = Number(topography.reference_radius_meters);
      const datumRadius = Number(topography.datum_radius_meters);
      const metersPerUnit = Number(topography.meters_per_encoded_unit);
      const encodedMaximum = Number(topography.encoded_maximum);
      const changedDisplacement = material.displacementMap !== topographyTexture;
      material.displacementMap = topographyTexture;
      const displacementMultiplier = Number(activeProfile.displacementScale || 1);
      material.displacementScale = metersPerUnit * encodedMaximum / referenceRadius * displacementMultiplier;
      material.displacementBias = (datumRadius - referenceRadius) / referenceRadius * displacementMultiplier;
      if (changedDisplacement) material.needsUpdate = true;
      moon.geometry = topographyGeometry;
      moon.castShadow = activeProfile.shadows === true;
      moon.receiveShadow = activeProfile.shadows === true;
      renderer.shadowMap.enabled = activeProfile.shadows === true;
      renderer.shadowMap.type = THREE.PCFShadowMap;
      sunlight.castShadow = activeProfile.shadows === true;
      sunlight.shadow.mapSize.set(Number(topography.shadow_map_size || 2048), Number(topography.shadow_map_size || 2048));
      sunlight.shadow.camera.left = -1.03;
      sunlight.shadow.camera.right = 1.03;
      sunlight.shadow.camera.top = 1.03;
      sunlight.shadow.camera.bottom = -1.03;
      sunlight.shadow.camera.near = 0.1;
      sunlight.shadow.camera.far = 10;
      sunlight.shadow.bias = -0.00002;
      sunlight.shadow.normalBias = 0.00015;
      sunlight.shadow.camera.updateProjectionMatrix();
      sunlight.shadow.needsUpdate = true;
      container.dataset.topographyState = 'ready';
      container.dataset.topographyTriangles = String(Number(topography.segments_width) * Number(topography.segments_height) * 2);
      container.dataset.topographyApproxMemoryMib = '56';
      if (status?.dataset.topographyMessage === '1') status.textContent = '';
    };
    const ensureExperimentalTopography = async () => {
      if (!topographySupported) {
        container.dataset.topographyState = 'unsupported-fallback';
        if (status) {
          status.dataset.topographyMessage = '1';
          status.textContent = 'Relieve topográfico no disponible: se muestra Natural NASA sin desplazamiento.';
        }
        return false;
      }
      if (!topographyRequest) {
        container.dataset.topographyState = 'loading';
        if (status) {
          status.dataset.topographyMessage = '1';
          status.textContent = 'Cargando relieve topográfico experimental…';
        }
        topographyRequest = loader.loadAsync(payload.textures.topography_height).then((texture) => {
          configureTexture(texture, renderer, THREE.NoColorSpace);
          texture.generateMipmaps = false;
          texture.minFilter = THREE.LinearFilter;
          texture.magFilter = THREE.LinearFilter;
          texture.needsUpdate = true;
          topographyTexture = texture;
          topographyGeometry = new THREE.SphereGeometry(
            1,
            Number(topography.segments_width || 512),
            Number(topography.segments_height || 256),
          );
          return true;
        }).catch(() => {
          container.dataset.topographyState = 'resource-fallback';
          if (status) {
            status.dataset.topographyMessage = '1';
            status.textContent = 'No se pudo cargar el relieve topográfico: se muestra Natural NASA sin desplazamiento.';
          }
          return false;
        });
      }
      const loaded = await topographyRequest;
      if (loaded && activeProfile.topography) enableExperimentalTopography();
      if (!loaded && activeProfile.topography && status) {
        status.dataset.topographyMessage = '1';
        status.textContent = 'No se pudo cargar el relieve topográfico: se muestra Natural NASA sin desplazamiento.';
      }
      return loaded;
    };
    const applyVisualProfile = (key) => {
      profileKey = Object.hasOwn(profiles, key) ? key : 'enhanced';
      activeProfile = profiles[profileKey];
      appearanceUniforms.textureContrast.value = activeProfile.textureContrast;
      appearanceUniforms.textureBrightness.value = activeProfile.textureBrightness;
      appearanceUniforms.textureGamma.value = activeProfile.textureGamma;
      appearanceUniforms.textureSaturation.value = activeProfile.textureSaturation;
      material.roughness = activeProfile.roughness;
      material.metalness = activeProfile.metalness;
      material.bumpScale = activeProfile.bumpScale;
      material.normalScale.set(activeProfile.normalScaleX, activeProfile.normalScaleY);
      renderer.toneMappingExposure = activeProfile.exposure;
      sunlight.color.set(activeProfile.sunColor);
      sunlight.intensity = activeProfile.sunIntensity;
      ambientLight.color.set(activeProfile.ambientColor);
      ambientLight.intensity = activeProfile.ambientIntensity;
      activeWallpaper = {
        ...payload.wallpaper,
        background_brightness: activeProfile.backgroundBrightness,
        background_gradient: activeProfile.backgroundGradient,
        glow_mode: activeProfile.glowMode,
        glow_color: activeProfile.glowColor,
        glow_radius: activeProfile.glowRadius,
        glow_softness: activeProfile.glowSoftness,
      };
      container.dataset.visualProfile = profileKey;
      container.dataset.visualProfileParameters = JSON.stringify(activeProfile);
      if (profileControl) profileControl.value = profileKey;
      syncCustomControls();
      if (activeProfile.topography) {
        void ensureExperimentalTopography().then(() => renderSample());
      } else {
        disableExperimentalTopography();
        if (status?.dataset.topographyMessage === '1') {
          status.textContent = '';
          delete status.dataset.topographyMessage;
        }
      }
    };
    applyVisualProfile(profileKey);
    let playing = payload.animation.autoplay === true;
    let progress = Number(payload.animation.progress || 0);
    let presentationOrientation = ['north', 'south'].includes(payload.animation.orientation) ? payload.animation.orientation : 'auto';
    const presentationRotationFor = orientation => orientation === 'south'
      || (orientation === 'auto' && Number(payload.animation.observer_latitude) < 0) ? 180 : 0;
    let presentationRotationDegrees = presentationRotationFor(presentationOrientation);
    const orientationControl = container.querySelector('[data-libration-orientation]');
    const settingsSummary = container.querySelector('.libration-widget__settings > summary');
    const applyPresentationOrientation = value => {
      presentationOrientation = ['north', 'south'].includes(value) ? value : 'auto';
      presentationRotationDegrees = presentationRotationFor(presentationOrientation);
      container.dataset.presentationOrientation = presentationOrientation;
      container.dataset.presentationRotationDegrees = String(presentationRotationDegrees);
      if (orientationControl) orientationControl.value = presentationOrientation;
      if (settingsSummary) settingsSummary.textContent = `Ajustes · ${payload.animation.view === 'geocentric' ? 'Geocéntrica' : 'Topocéntrica'} · ${presentationRotationDegrees === 180 ? 'sur celeste arriba' : 'norte celeste arriba'}`;
    };
    applyPresentationOrientation(presentationOrientation);
    container.dataset.animationPhase = String(progress);
    const sizeControl = container.querySelector('[data-libration-size]');
    const watermarkControl = container.querySelector('[data-libration-watermark]');
    let angularSize = payload.animation.angular_size === true;
    let watermarkEnabled = payload.animation.watermark !== false;
    let exportDatePreviewEnabled = false;
    const cycleSeconds = Math.max(4, Number(payload.animation.cycle_seconds) / Number(payload.animation.speed));
    const blendFraction = clamp(Number(payload.animation.loop_blend_fraction || 0), 0, 0.1);
    const appearanceParameters = () => ({
      sunIntensity: activeProfile.sunIntensity,
      sunColor: activeProfile.sunColor,
      ambientIntensity: activeProfile.ambientIntensity,
      ambientColor: activeProfile.ambientColor,
      exposure: activeProfile.exposure,
      roughness: activeProfile.roughness,
      metalness: activeProfile.metalness,
      textureBrightness: activeProfile.textureBrightness,
      textureContrast: activeProfile.textureContrast,
      textureGamma: activeProfile.textureGamma,
      textureSaturation: activeProfile.textureSaturation,
      normalScale: (activeProfile.normalScaleX + activeProfile.normalScaleY) / 2,
      glowMode: activeProfile.glowMode,
      glowScale: activeProfile.glowScale,
      glowColor: activeProfile.glowColor,
      glowRadius: activeProfile.glowRadius,
      glowSoftness: activeProfile.glowSoftness,
      backgroundBrightness: activeProfile.backgroundBrightness,
      backgroundGradient: activeProfile.backgroundGradient,
      topography: activeProfile.topography === true,
      displacementScale: activeProfile.displacementScale,
      shadows: activeProfile.shadows === true,
    });
    const postState = (search = window.location.search) => window.parent.postMessage({
      type: 'lunar-libration-state',
      search,
      profile: profileKey,
      customBase: customBaseKey,
      parameters: appearanceParameters(),
      orientation: presentationOrientation,
      presentationRotationDegrees,
      watermark: watermarkEnabled,
      dateOverlay: exportDatePreviewEnabled,
      exportSecondsPerLunation: cycleSeconds,
      playing,
      timestamp: sampleAt(samples, progress).timestamp,
    }, window.location.origin);
    const saveState = () => {
      const url = new URL(window.location.href);
      url.searchParams.set('at', String(Math.round(sampleAt(samples, progress).timestamp / 1000)));
      url.searchParams.set('progress', '0');
      url.searchParams.set('angular_size', angularSize ? '1' : '0');
      url.searchParams.set('watermark', watermarkEnabled ? '1' : '0');
      url.searchParams.set('autoplay', playing ? '1' : '0');
      url.searchParams.set('orientation', presentationOrientation);
      url.searchParams.set('profile', profileKey);
      const customKeys = ['custom_base', 'custom_sun', 'custom_sun_color', 'custom_ambient', 'custom_ambient_color', 'custom_exposure', 'custom_brightness', 'custom_contrast', 'custom_gamma', 'custom_saturation', 'custom_normal', 'custom_roughness', 'custom_metalness', 'custom_glow', 'custom_glow_mode', 'custom_glow_color', 'custom_glow_radius', 'custom_glow_softness', 'custom_background_brightness', 'custom_background_gradient', 'custom_topography', 'custom_displacement', 'custom_shadows'];
      customKeys.forEach(key => url.searchParams.delete(key));
      if (profileKey === 'custom') {
        url.searchParams.set('custom_base', customBaseKey);
        url.searchParams.set('custom_sun', String(activeProfile.sunIntensity));
        url.searchParams.set('custom_sun_color', activeProfile.sunColor);
        url.searchParams.set('custom_ambient', String(activeProfile.ambientIntensity));
        url.searchParams.set('custom_ambient_color', activeProfile.ambientColor);
        url.searchParams.set('custom_exposure', String(activeProfile.exposure));
        url.searchParams.set('custom_brightness', String(activeProfile.textureBrightness));
        url.searchParams.set('custom_contrast', String(activeProfile.textureContrast));
        url.searchParams.set('custom_gamma', String(activeProfile.textureGamma));
        url.searchParams.set('custom_saturation', String(activeProfile.textureSaturation));
        url.searchParams.set('custom_normal', String((activeProfile.normalScaleX + activeProfile.normalScaleY) / 2));
        url.searchParams.set('custom_roughness', String(activeProfile.roughness));
        url.searchParams.set('custom_metalness', String(activeProfile.metalness));
        url.searchParams.set('custom_glow', String(activeProfile.glowScale));
        url.searchParams.set('custom_glow_mode', activeProfile.glowMode);
        url.searchParams.set('custom_glow_color', activeProfile.glowColor);
        url.searchParams.set('custom_glow_radius', String(activeProfile.glowRadius));
        url.searchParams.set('custom_glow_softness', String(activeProfile.glowSoftness));
        url.searchParams.set('custom_background_brightness', String(activeProfile.backgroundBrightness));
        url.searchParams.set('custom_background_gradient', String(activeProfile.backgroundGradient));
        url.searchParams.set('custom_topography', activeProfile.topography ? '1' : '0');
        url.searchParams.set('custom_displacement', String(activeProfile.displacementScale));
        url.searchParams.set('custom_shadows', activeProfile.shadows ? '1' : '0');
      }
      history.replaceState(null, '', url);
      postState(url.search);
    };
    orientationControl?.addEventListener('change', () => {
      applyPresentationOrientation(orientationControl.value);
      saveState();
      renderSample();
    });
    sizeControl?.addEventListener('change', () => { angularSize = sizeControl.checked; saveState(); renderSample(); });
    watermarkControl?.addEventListener('change', async () => {
      watermarkEnabled = watermarkControl.checked;
      if (watermarkEnabled) {
        try {
          await loadWatermarkFont();
          if (status) status.textContent = '';
        } catch (error) {
          watermarkEnabled = false;
          watermarkControl.checked = false;
          if (status) status.textContent = error instanceof Error ? error.message : 'No se pudo cargar la marca de agua.';
        }
      }
      saveState();
      renderSample();
    });
    profileControl?.addEventListener('change', () => {
      if (profileControl.value === 'custom' && !customValues) {
        customBaseKey = profileKey === 'custom' ? 'nasa' : profileKey;
        customValues = { ...activeProfile };
        profiles.custom = customValues;
      }
      applyVisualProfile(profileControl.value);
      saveState();
      renderSample();
    });
    customControls.forEach((control) => control.addEventListener('input', () => {
      if (!customValues || profileKey !== 'custom') {
        customBaseKey = profileKey === 'custom' ? customBaseKey : profileKey;
        customValues = { ...activeProfile };
      }
      const key = control.dataset.customParam;
      const value = control instanceof HTMLInputElement && control.type === 'checkbox' ? control.checked
        : control instanceof HTMLInputElement && control.type === 'color' || control instanceof HTMLSelectElement ? control.value
          : Number(control.value);
      if (key === 'normalScale') {
        customValues.normalScaleX = value;
        customValues.normalScaleY = value;
      } else customValues[key] = value;
      profiles.custom = customValues;
      applyVisualProfile('custom');
      saveState();
      renderSample();
    }));
    customReset?.addEventListener('click', () => {
      customValues = { ...profiles[customBaseKey] };
      profiles.custom = customValues;
      applyVisualProfile('custom');
      saveState();
      renderSample();
    });
    let previousTimestamp = performance.now();
    let exportSession = null;
    let currentBackdrop = { illumination: 0, brightLimbRadians: 0 };

    let preparingExport = false;
    let nextWindow = null;
    const durationOf = (values) => Date.parse(values[values.length - 1].datetime) - Date.parse(values[0].datetime);
    const loadSamples = async (kind, start, span = durationOf(samples) / 1000) => {
      const url = new URL(window.location.href);
      url.searchParams.set('data', kind);
      url.searchParams.set('start', String(Math.round(start / 1000)));
      url.searchParams.set('span', String(Math.round(span)));
      const response = await fetch(url, { credentials: 'same-origin' });
      if (!response.ok) throw new Error('No se pudo preparar el siguiente tramo. Volvé a reproducir para reintentar.');
      const result = await response.json();
      if (!Array.isArray(result.samples) || result.samples.length < 2) throw new Error('Intervalo incompleto.');
      return result.samples;
    };
    const loadExportCycles = async (count, start, session, onProgress) => {
      const cycles = [];
      let cursor = start;
      for (let index = 0; index < count; index += 1) {
        const values = await loadSamples('cycle', cursor);
        if (session.cancelRequested) throw exportCanceledError();
        if (cycles.length > 0) {
          const previousEnd = cycles[cycles.length - 1][cycles[cycles.length - 1].length - 1].datetime;
          if (values[0].datetime !== previousEnd) throw new Error('Las lunaciones consecutivas no comparten el mismo límite de luna nueva.');
        }
        cycles.push(values);
        onProgress?.(index + 1, count);
        cursor = Date.parse(values[values.length - 1].datetime) + 1000;
      }
      return cycles;
    };
    const prepareNext = () => {
      if (nextWindow) return;
      const end = Date.parse(samples[samples.length - 1].datetime);
      const request = { end, values: null, error: null };
      nextWindow = request;
      loadSamples('timeline', end).then(values => { request.values = values; }).catch(error => { request.error = error; });
    };
    const prepareExportResources = async () => {
      if (watermarkEnabled) await loadWatermarkFont();
      if (activeProfile.topography) await ensureExperimentalTopography();
      container.dataset.exportTexture = material.normalMap === relief ? 'preview-normal' : 'preview-material';
    };
    const resize = () => {
      const bounds = stage.getBoundingClientRect();
      const exportCanvas = exportSession?.canvas || null;
      const width = exportCanvas ? exportCanvas.width : Math.max(1, Math.round(bounds.width));
      const height = exportCanvas ? exportCanvas.height : Math.max(1, Math.round(bounds.height));
      renderer.setPixelRatio(exportCanvas ? 1 : Math.min(window.devicePixelRatio || 1, 2));
      renderer.setSize(width, height, false);
      backgroundCanvas.width = width;
      backgroundCanvas.height = height;
      watermarkCanvas.width = width;
      watermarkCanvas.height = height;
      camera.aspect = width / height;
      camera.updateProjectionMatrix();
    };
    const exportVideo = async (aspect, requestedLunations = 1, requestedDateOverlay = false) => {
      if (exportSession || preparingExport) return;
      const lunationCount = clamp(Math.trunc(Number(requestedLunations) || 1), 1, 4);
      const framePlan = lunarExportFramePlan(cycleSeconds, lunationCount, EXPORT_FPS);
      const exportDateEnabled = requestedDateOverlay === true;
      const previousState = { playing, progress };
      const signal = (type, extra = {}) => window.parent.postMessage({ type, ...extra }, window.location.origin);
      preparingExport = true;
      container.classList.add('is-exporting');
      playing = false;
      const session = { mode: 'preparing', cancelRequested: false, canvas: null, output: null, dateOverlay: exportDateEnabled };
      exportSession = session;
      const restore = () => {
        if (exportSession !== session) return;
        exportSession = null;
        preparingExport = false;
        container.classList.remove('is-exporting');
        playing = previousState.playing;
        progress = previousState.progress;
        previousTimestamp = performance.now();
        resize();
        renderSample();
        postState();
      };
      try {
        const videoCycles = await loadExportCycles(
          lunationCount,
          sampleAt(samples, progress).timestamp,
          session,
          (loaded, total) => signal('lunar-libration-export-preparing', { loaded, total, lunationCount }),
        );
        const cycleBounds = videoCycles.map(values => ({
          start: values[0].datetime,
          end: values[values.length - 1].datetime,
        }));
        if (session.cancelRequested) throw exportCanceledError();
        await prepareExportResources();
        if (session.cancelRequested) throw exportCanceledError();
        const vertical = aspect === '9:16';
        const recordingCanvas = document.createElement('canvas');
        recordingCanvas.width = 1080;
        recordingCanvas.height = vertical ? 1920 : 1350;
        const context = recordingCanvas.getContext('2d', { alpha: false });
        if (!context) throw new Error('No se pudo crear el video.');
        Object.assign(session, { context, canvas: recordingCanvas, cycles: videoCycles });
        resize();
        renderSample(consecutiveCycleSampleAt(videoCycles, 0, blendFraction));
        context.drawImage(backgroundCanvas, 0, 0);
        context.drawImage(renderer.domElement, 0, 0);
        context.drawImage(watermarkCanvas, 0, 0);
        const avcSupport = await supportedAvcCodec(recordingCanvas.width, recordingCanvas.height);
        const codec = avcSupport.codec;
        if (session.cancelRequested) throw exportCanceledError();

        if (codec) {
          try {
            const { Output, Mp4OutputFormat, BufferTarget, CanvasSource, Quality } = await loadMp4Module();
            if (session.cancelRequested) throw exportCanceledError();
            const totalFrames = framePlan.frameCount;
            const durationSeconds = framePlan.duration;
            const target = new BufferTarget();
            const output = new Output({
              format: new Mp4OutputFormat({ fastStart: 'reserve' }),
              target,
            });
            const source = new CanvasSource(recordingCanvas, {
              codec: 'avc',
              fullCodecString: codec,
              quality: new Quality({ bitrate: EXPORT_BITRATE, bitrateMode: 'variable' }),
              latencyMode: 'quality',
              hardwareAcceleration: 'no-preference',
              keyFrameInterval: 2,
            });
            output.addVideoTrack(source, {
              frameRate: EXPORT_FPS,
              maximumPacketCount: totalFrames,
              bitrate: EXPORT_BITRATE,
              averageBitrate: EXPORT_BITRATE,
            });
            Object.assign(session, { mode: 'mp4', output, totalFrames, encodedFrames: 0 });
            await output.start();
            signal('lunar-libration-export-started', {
              aspect: vertical ? '9:16' : '4:5', format: 'mp4', extension: 'mp4',
              mimeType: 'video/mp4', fps: EXPORT_FPS, frameCount: totalFrames, duration: durationSeconds,
              lunationCount, cycleBounds,
              profile: profileKey, parameters: appearanceParameters(), orientation: presentationOrientation,
              presentationRotationDegrees, watermark: watermarkEnabled, dateOverlay: exportDateEnabled, texture: container.dataset.exportTexture,
            });
            const progressStep = Math.max(1, Math.floor(totalFrames / 100));
            for (let frameIndex = 0; frameIndex < totalFrames; frameIndex += 1) {
              if (session.cancelRequested) throw exportCanceledError();
              const phase = frameIndex / totalFrames;
              renderSample(consecutiveCycleSampleAt(videoCycles, phase, blendFraction));
              context.drawImage(backgroundCanvas, 0, 0);
              context.drawImage(renderer.domElement, 0, 0);
              context.drawImage(watermarkCanvas, 0, 0);
              await source.add(framePlan.timestampForFrame(frameIndex), 1 / EXPORT_FPS, { keyFrame: frameIndex % (EXPORT_FPS * 2) === 0 });
              session.encodedFrames = frameIndex + 1;
              if (frameIndex === 0 || frameIndex + 1 === totalFrames || (frameIndex + 1) % progressStep === 0) {
                signal('lunar-libration-export-progress', {
                  format: 'mp4', frame: frameIndex + 1, frameCount: totalFrames,
                  progress: (frameIndex + 1) / totalFrames,
                });
              }
              if ((frameIndex + 1) % 4 === 0) await new Promise(resolve => window.setTimeout(resolve, 0));
            }
            source.close();
            await output.finalize();
            if (session.cancelRequested) throw exportCanceledError();
            const mimeType = await output.getMimeType();
            const blob = new Blob([target.buffer], { type: mimeType || 'video/mp4' });
            restore();
            signal('lunar-libration-export-complete', {
              aspect: vertical ? '9:16' : '4:5', format: 'mp4', extension: 'mp4', mimeType,
              fps: EXPORT_FPS, frameCount: totalFrames, duration: durationSeconds,
              lunationCount, cycleBounds,
              profile: profileKey, parameters: appearanceParameters(), orientation: presentationOrientation,
              presentationRotationDegrees, watermark: watermarkEnabled, dateOverlay: exportDateEnabled, texture: container.dataset.exportTexture, blob,
            });
            return;
          } catch (error) {
            if (error?.name === 'AbortError' || session.cancelRequested) throw error;
            if (session.output && session.output.state !== 'finalized') await session.output.cancel().catch(() => {});
            session.output = null;
            session.mode = 'preparing';
            signal('lunar-libration-export-fallback', {
              message: `No se pudo iniciar MP4/H.264: ${error instanceof Error ? error.message : String(error)} Se generará WebM.`,
            });
          }
        } else {
          signal('lunar-libration-export-fallback', {
            message: `${avcSupport.reason} Se generará WebM.`,
          });
        }

        if (typeof MediaRecorder === 'undefined' || typeof HTMLCanvasElement.prototype.captureStream !== 'function') {
          throw new Error('Este navegador no permite exportar MP4/H.264 ni video WebM.');
        }
        const stream = recordingCanvas.captureStream(EXPORT_FPS);
        const mimeType = ['video/webm;codecs=vp9', 'video/webm;codecs=vp8', 'video/webm'].find(type => MediaRecorder.isTypeSupported(type)) || '';
        const recorder = new MediaRecorder(stream, { ...(mimeType ? { mimeType } : {}), videoBitsPerSecond: EXPORT_BITRATE });
        const chunks = [];
        Object.assign(session, {
          mode: 'webm', recorder, stream, track: stream.getVideoTracks()[0], chunks,
          startedAt: performance.now(), durationMilliseconds: framePlan.duration * 1000, lastProgress: -1,
        });
        recorder.addEventListener('dataavailable', event => { if (event.data.size > 0) chunks.push(event.data); });
        recorder.addEventListener('stop', () => {
          stream.getTracks().forEach(track => track.stop());
          if (session.failed) return;
          if (session.cancelRequested) {
            restore();
            signal('lunar-libration-export-canceled', { format: 'webm' });
            return;
          }
          const actualMimeType = recorder.mimeType || 'video/webm';
          const blob = new Blob(chunks, { type: actualMimeType });
          restore();
          signal('lunar-libration-export-complete', {
            aspect: vertical ? '9:16' : '4:5', format: 'webm', extension: 'webm', mimeType: actualMimeType,
            fps: EXPORT_FPS, frameCount: framePlan.frameCount, duration: framePlan.duration,
            lunationCount, cycleBounds,
            profile: profileKey, parameters: appearanceParameters(), orientation: presentationOrientation,
            presentationRotationDegrees, watermark: watermarkEnabled, dateOverlay: exportDateEnabled, texture: container.dataset.exportTexture, blob,
          });
        });
        recorder.addEventListener('error', () => {
          session.failed = true;
          stream.getTracks().forEach(track => track.stop());
          restore();
          signal('lunar-libration-export-error', { message: 'No se pudo grabar el video WebM alternativo.' });
        });
        recorder.start(1000);
        session.track.requestFrame?.();
        signal('lunar-libration-export-started', {
          aspect: vertical ? '9:16' : '4:5', format: 'webm', extension: 'webm', mimeType: recorder.mimeType || 'video/webm',
          fps: EXPORT_FPS, frameCount: framePlan.frameCount, duration: framePlan.duration,
          lunationCount, cycleBounds,
          profile: profileKey, parameters: appearanceParameters(), orientation: presentationOrientation,
          presentationRotationDegrees, watermark: watermarkEnabled, dateOverlay: exportDateEnabled, texture: container.dataset.exportTexture,
        });
      } catch (error) {
        if (session.output && session.output.state !== 'finalized') await session.output.cancel().catch(() => {});
        session.stream?.getTracks().forEach(track => track.stop());
        restore();
        if (error?.name === 'AbortError' || session.cancelRequested) {
          signal('lunar-libration-export-canceled', { format: session.mode === 'mp4' ? 'mp4' : null });
        } else {
          signal('lunar-libration-export-error', { message: error.message || 'No se pudo exportar el video.' });
        }
      }
    };
    const captureExportFrame = timestamp => {
      if (!exportSession || exportSession.mode !== 'webm') return;
      const { context, startedAt, durationMilliseconds, recorder } = exportSession;
      const phase = clamp((timestamp - startedAt) / durationMilliseconds, 0, 1);
      renderSample(consecutiveCycleSampleAt(exportSession.cycles, phase, blendFraction));
      context.drawImage(backgroundCanvas, 0, 0);
      context.drawImage(renderer.domElement, 0, 0);
      context.drawImage(watermarkCanvas, 0, 0);
      exportSession.track.requestFrame?.();
      const percentage = Math.floor(phase * 100);
      if (percentage !== exportSession.lastProgress) {
        exportSession.lastProgress = percentage;
        window.parent.postMessage({
          type: 'lunar-libration-export-progress', format: 'webm', progress: phase,
        }, window.location.origin);
      }
      // captureStream delivers frames asynchronously: allow the exact closing frame
      // to reach the encoder before stopping, even on slower WebGL devices.
      if (phase >= 1 && !exportSession.finishing) {
        exportSession.finishing = true;
        window.setTimeout(() => { if (recorder.state === 'recording') recorder.stop(); }, 200);
      }
    };
    const renderSample = (sample = sampleAt(samples, progress)) => {
      const sizeRatio = angularSize ? sample.diameter / Number(payload.animation.reference_diameter) : 1;
      // Fixed base fits the perigee disk at 100%, including the largest configured size.
      // Zoom is a linear magnification: intentional clipping above 100% is preserved.
      const diameterFraction = (1 / 1.3) * configuredSize * cameraZoom * sizeRatio;
      const radiusInView = diameterFraction * Math.min(1, camera.aspect);
      camera.position.z = Math.sqrt(1 + 1 / (Math.tan(THREE.MathUtils.degToRad(camera.fov / 2)) * radiusInView) ** 2);
      container.dataset.diskDiameterFraction = String(diameterFraction);
      container.dataset.renderTimestamp = String(sample.timestamp);
      container.dataset.sizeRatio = String(sizeRatio);
      container.dataset.watermark = watermarkEnabled ? '1' : '0';
      const dateOverlayEnabled = exportSession?.dateOverlay === true || (!exportSession && exportDatePreviewEnabled);
      container.dataset.dateOverlay = dateOverlayEnabled ? '1' : '0';
      container.dataset.dateOverlayLabel = dateOverlayEnabled ? lunarExportDateLabel(sample.timestamp, payload.animation.timezone) : '';
      const longitudeRotation = -THREE.MathUtils.degToRad(sample.longitude);
      const latitudeRotation = THREE.MathUtils.degToRad(sample.latitude);
      const diskRotation = -THREE.MathUtils.degToRad(sample.diskAngle) + THREE.MathUtils.degToRad(presentationRotationDegrees);
      longitudeGroup.rotation.y = longitudeRotation;
      latitudeGroup.rotation.x = latitudeRotation;
      diskGroup.rotation.z = diskRotation;
      if (payload.animation.illumination === 'full') {
        sunlight.position.set(0, 0, 5);
        currentBackdrop = { illumination: 1, brightLimbRadians: 0 };
      } else {
        sunlight.position.copy(sample.sun)
          .applyAxisAngle(axisY, longitudeRotation)
          .applyAxisAngle(axisX, latitudeRotation)
          .applyAxisAngle(axisZ, diskRotation)
          .multiplyScalar(5);
        currentBackdrop = {
          illumination: clamp(sample.illumination, 0, 1),
          brightLimbRadians: Math.atan2(sunlight.position.x, -sunlight.position.y),
        };
      }
      const backgroundContext = backgroundCanvas.getContext('2d');
      if (backgroundContext) {
        paintWallpaperBackground(backgroundContext, backgroundCanvas.width, backgroundCanvas.height, activeWallpaper);
        paintLibrationGlow(
          backgroundContext,
          backgroundCanvas.width,
          backgroundCanvas.height,
          Math.min(backgroundCanvas.width, backgroundCanvas.height) * diameterFraction / 2,
          activeWallpaper,
          currentBackdrop.illumination,
          currentBackdrop.brightLimbRadians,
          activeProfile.glowScale,
        );
      }
      renderer.render(scene, camera);
      const watermarkContext = watermarkCanvas.getContext('2d');
      if (watermarkContext) paintLibrationOverlays(
        watermarkContext,
        watermarkCanvas.width,
        watermarkCanvas.height,
        watermarkEnabled,
        dateOverlayEnabled,
        sample.timestamp,
        payload.animation.timezone,
      );
      container.dataset.renderTriangles = String(renderer.info.render.triangles);
      if (progressControl && document.activeElement !== progressControl) progressControl.value = String(Math.round(progress * 10000));
      if (dateOutput) dateOutput.textContent = new Intl.DateTimeFormat('es-AR', { dateStyle: 'medium', timeStyle: 'short', timeZone: payload.animation.timezone }).format(new Date(sample.timestamp));
      if (valuesOutput) valuesOutput.textContent = `Libración ${sample.longitude >= 0 ? '+' : ''}${sample.longitude.toFixed(1)}° lon · ${sample.latitude >= 0 ? '+' : ''}${sample.latitude.toFixed(1)}° lat · ${(sample.illumination * 100).toFixed(0)}% iluminada · ${Math.round(sample.distance).toLocaleString('es-AR')} km · ${sample.diameter.toFixed(2)}′`;
    };
    const animate = (timestamp) => {
      const elapsed = Math.min(100, timestamp - previousTimestamp);
      previousTimestamp = timestamp;
      if (exportSession?.mode === 'webm') {
        captureExportFrame(timestamp);
      } else if (!exportSession && !preparingExport) {
        if (playing) {
          progress += elapsed / (cycleSeconds * 1000);
          if (progress >= 0.65) prepareNext();
          if (progress >= 1) {
            if (nextWindow?.values) {
              samples = nextWindow.values;
              nextWindow = null;
              progress -= 1;
              if (status) status.textContent = '';
            } else {
              progress = 1;
              if (status) status.textContent = nextWindow?.error?.message || 'Preparando el siguiente tramo…';
              if (nextWindow?.error) {
                playing = false;
                nextWindow = null;
                if (toggle) toggle.textContent = 'Reproducir';
              }
            }
          }
          container.dataset.animationPhase = String(progress);
        }
        renderSample();
      }
      requestAnimationFrame(animate);
    };
    toggle?.addEventListener('click', () => {
      playing = !playing;
      toggle.textContent = playing ? 'Pausar' : 'Reproducir';
      saveState();
    });
    progressControl?.addEventListener('input', () => {
      playing = false;
      if (toggle) toggle.textContent = 'Reproducir';
      progress = Number(progressControl.value) / 10000;
      container.dataset.animationPhase = String(progress);
      saveState();
      renderSample();
    });
    container.querySelectorAll('[data-libration-step]').forEach((button) => button.addEventListener('click', async () => {
      playing = false;
      if (toggle) toggle.textContent = 'Reproducir';
      const duration = Date.parse(samples[samples.length - 1].datetime) - Date.parse(samples[0].datetime);
      const target = progress + Number(button.dataset.librationStep) * 3600000 / duration;
      if (target < 0 || target > 1) {
        try {
          const offset = target < 0 ? -1 : 1;
          const start = Date.parse(samples[0].datetime) + offset * duration;
          samples = await loadSamples('timeline', start);
          nextWindow = null;
          progress = target - offset;
        } catch (error) {
          if (status) status.textContent = error.message;
          return;
        }
      } else progress = target;
      container.dataset.animationPhase = String(progress);
      saveState();
      renderSample();
    }));
    container.querySelector('form')?.addEventListener('submit', event => {
      const form = event.target;
      if (profileKey === 'custom') {
        const current = new URL(window.location.href);
        current.searchParams.forEach((value, key) => {
          if (!key.startsWith('custom_')) return;
          let hiddenCustom = form.querySelector(`[name="${CSS.escape(key)}"]`);
          if (!hiddenCustom) {
            hiddenCustom = document.createElement('input');
            hiddenCustom.type = 'hidden';
            hiddenCustom.name = key;
            form.append(hiddenCustom);
          }
          hiddenCustom.value = value;
        });
      }
      const at = form.querySelector('[name=at]');
      const hidden = form.querySelector('[name=progress]');
      const unchangedDate = form.querySelector('[name=date]').value === payload.animation.reference_date
        && form.querySelector('[name=time]').value === payload.animation.reference_time;
      if (at && unchangedDate) at.value = String(Math.round(sampleAt(samples, progress).timestamp / 1000));
      else at?.remove();
      if (hidden) hidden.value = '0';
    });
    window.addEventListener('message', (event) => {
      if (event.origin !== window.location.origin || event.source !== window.parent) return;
      if (event.data?.type === 'lunar-libration-export') {
        exportVideo(event.data.aspect === '9:16' ? '9:16' : '4:5', event.data.lunations, event.data.dateOverlay);
      }
      if (event.data?.type === 'lunar-libration-export-cancel' && exportSession) {
        exportSession.cancelRequested = true;
        if (exportSession.mode === 'webm' && exportSession.recorder?.state === 'recording') exportSession.recorder.stop();
      }
      if (event.data?.type === 'lunar-libration-orientation' && !exportSession && !preparingExport) {
        const value = String(event.data.value || '');
        if (['auto', 'north', 'south'].includes(value)) {
          applyPresentationOrientation(value);
          saveState();
          renderSample();
        }
      }
      if (event.data?.type === 'lunar-libration-appearance') {
        if (exportSession || preparingExport) return;
        if (event.data.action === 'orientation') {
          const value = String(event.data.value || '');
          if (['auto', 'north', 'south'].includes(value)) {
            applyPresentationOrientation(value);
            saveState();
            renderSample();
          }
        }
        if (event.data.action === 'watermark') {
          const enabled = event.data.value === true;
          const applyWatermark = () => {
            watermarkEnabled = enabled;
            if (watermarkControl) watermarkControl.checked = enabled;
            saveState();
            renderSample();
          };
          if (enabled) loadWatermarkFont().then(applyWatermark).catch((error) => {
            if (status) status.textContent = error instanceof Error ? error.message : 'No se pudo cargar la marca de agua.';
          });
          else applyWatermark();
        }
        if (event.data.action === 'dateOverlay') {
          exportDatePreviewEnabled = event.data.value === true;
          renderSample();
        }
        if (event.data.action === 'profile' && profileControl) {
          const value = String(event.data.value || '');
          if ([...profileControl.options].some(option => option.value === value)) {
            profileControl.value = value;
            profileControl.dispatchEvent(new Event('change', { bubbles: true }));
          }
        }
        if (event.data.action === 'parameter') {
          const key = String(event.data.key || '');
          const control = customControls.find(candidate => candidate.dataset.customParam === key);
          if (control) {
            if (control instanceof HTMLInputElement && control.type === 'checkbox') {
              control.checked = event.data.value === true;
            } else if (control instanceof HTMLInputElement && control.type === 'color') {
              const value = String(event.data.value || '');
              if (/^#[0-9a-f]{6}$/i.test(value)) control.value = value;
            } else if (control instanceof HTMLSelectElement) {
              const value = String(event.data.value || '');
              if ([...control.options].some(option => option.value === value)) control.value = value;
            } else {
              const value = Number(event.data.value);
              if (!Number.isFinite(value)) return;
              const minimum = Number(control.min);
              const maximum = Number(control.max);
              control.value = String(Math.min(Number.isFinite(maximum) ? maximum : value, Math.max(Number.isFinite(minimum) ? minimum : value, value)));
            }
            control.dispatchEvent(new Event('input', { bubbles: true }));
          }
        }
        if (event.data.action === 'reset') customReset?.click();
      }
    });
    if (watermarkEnabled) await loadWatermarkFont();
    resize();
    new ResizeObserver(resize).observe(stage);
    container.dataset.librationState = 'ready';
    container.classList.add('is-ready');
    window.parent.postMessage({ type: 'lunar-libration-ready' }, window.location.origin);
    postState();
    requestAnimationFrame(animate);
  } catch (error) {
    renderer.dispose();
    container.dataset.librationState = 'fallback';
    console.error('Widget de libración: no se pudo completar el render.', error);
  }
}

document.querySelectorAll('[data-libration-widget]').forEach((container) => mountLibrationWidget(container));
