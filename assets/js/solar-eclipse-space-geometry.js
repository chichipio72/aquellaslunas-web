import * as THREE from './vendor/three.module.min.js';
import { interpolateAngleDegrees } from './real-eclipse-controls.js?v=20260819-angular-series';

const signedSample = (sample) => ({...sample, signed_core_radius_at_earth_plane_km: Number(sample.core_radius_at_earth_plane_km) * (sample.core_kind_at_earth_plane === 'umbra' ? 1 : -1)});

export const vector = (value, divisor = 1) => new THREE.Vector3(Number(value.x) / divisor, Number(value.z) / divisor, -Number(value.y) / divisor);

export function interpolateAtTime(samples, timestamp) {
  const times = samples.map((sample) => Date.parse(sample.datetime));
  if (timestamp <= times[0]) return signedSample(samples[0]);
  if (timestamp >= times[times.length - 1]) return signedSample(samples[samples.length - 1]);
  let low = 0; let high = times.length - 1;
  while (high - low > 1) { const middle = Math.floor((low + high) / 2); if (times[middle] <= timestamp) low = middle; else high = middle; }
  const fraction = (timestamp - times[low]) / Math.max(1, times[high] - times[low]);
  const mixValue = (first, second, key = '') => {
    if (typeof first === 'number' && typeof second === 'number') {
      if (key === 'greenwich_sidereal_angle_degrees') return interpolateAngleDegrees(first, second, fraction);
      return first + (second - first) * fraction;
    }
    if (first && second && typeof first === 'object' && typeof second === 'object' && !Array.isArray(first) && !Array.isArray(second)) {
      return Object.fromEntries(Object.keys(first).map((nestedKey) => [nestedKey, mixValue(first[nestedKey], second[nestedKey], nestedKey)]));
    }
    return first;
  };
  const first = signedSample(samples[low]); const second = signedSample(samples[high]);
  return Object.fromEntries(Object.keys(first).map((key) => [key, mixValue(first[key], second[key], key)]));
}


// Adapter for the engine's real samples. No visual distances, colors, camera
// settings or cone meshes enter this frame or the Earth shadow calculation.
export function solarSpacePhysicalFrame(sample) {
  const earthRadius = Number(sample.earth_radius_km);
  const sun = vector(sample.sun_position_inertial_km, earthRadius);
  const moon = vector(sample.moon_position_inertial_km, earthRadius);
  const sunDirection = sun.clone().sub(moon).normalize();
  const moonU = moon.dot(sunDirection);
  const axisOrigin = moon.clone().addScaledVector(sunDirection, -moonU);
  const moonRadius = Number(sample.moon_radius_km) / earthRadius;
  const penumbraAtPlane = Number(sample.penumbra_radius_at_earth_plane_km) / earthRadius;
  const coreAtPlane = Number(sample.signed_core_radius_at_earth_plane_km ?? signedSample(sample).signed_core_radius_at_earth_plane_km) / earthRadius;
  const coreSlope = (moonRadius - coreAtPlane) / moonU;
  const apexU = moonU - moonRadius / coreSlope;
  return {sun, moon, sunDirection, axisOrigin, moonU, moonRadius, penumbraAtPlane, coreAtPlane, apexU,
    surfacePoint: vector(sample.nearest_shadow_surface_point_inertial_km, earthRadius)};
}

// Deliberately schematic. Straight cones share the real axis, but their opening,
// apex and displayed Earth crossings are NOT a second physical prediction.
// The scene never reads a surface shadow point to orient or shape its meshes.
export function solarSpaceSceneGeometry(physical, distanceScale = 3.4) {
  const {sunDirection, axisOrigin, moonRadius} = physical;
  const moonU = Math.max(2.2, Math.min(7, Number(distanceScale)));
  const pointAt = (u) => axisOrigin.clone().addScaledVector(sunDirection, u);
  const moon = pointAt(moonU);
  const sun = moon.clone().addScaledVector(sunDirection, 35);
  // A virtual apex beyond the Earth keeps the compressed scene readable. Its
  // small continuous shift still distinguishes total from annular geometry,
  // while avoiding a sharp crossing close to the displayed Moon.
  const apexU = -1.1 + 0.5 * Math.tanh(physical.apexU);
  const farU = -6;
  const coreSlope = moonRadius / (moonU - apexU);
  // Keep the entire core inside the wider penumbra, including at short visual
  // distances. Both slopes are visual parameters, not physical shadow radii.
  const penumbraSlope = Math.max(0.07, coreSlope + 0.024);
  const section = (u, radius) => ({center: pointAt(u), radius: Math.max(0, radius)});
  const penumbra = [section(moonU, moonRadius), section(farU, moonRadius + (moonU - farU) * penumbraSlope)];
  const umbra = [section(moonU, moonRadius), section(apexU, 0)];
  const antumbra = [section(apexU, 0), section(farU, (apexU - farU) * coreSlope)];
  // Only reveal antumbra when the real core at the sunward side is annular.
  // A short continuous opacity ramp avoids a temporal pop at hybrid transitions.
  const frontU = Math.sqrt(Math.max(0, 1 - axisOrigin.lengthSq()));
  const blend = Math.max(0, Math.min(1, (physical.apexU - frontU) / 0.2));
  const antumbraVisibility = blend * blend * (3 - 2 * blend);
  return {sunDirection, axisOrigin, moon, sun, moonU, apexU, farU, penumbra, umbra, antumbra, antumbraVisibility};
}
