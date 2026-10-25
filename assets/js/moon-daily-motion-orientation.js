import { Vector3, MathUtils } from './vendor/three.module.min.js';

const radians = MathUtils.degToRad;

// Presentation coordinates only: east +X, zenith +Y, north -Z.
export function skyDirection(altitude, azimuth) {
  const a = radians(altitude);
  const z = radians(azimuth);
  return new Vector3(Math.cos(a) * Math.sin(z), Math.sin(a), -Math.cos(a) * Math.cos(z));
}

export function moonSpriteRotation(row, camera, width, height) {
  const moon = skyDirection(row.altitude, row.azimuth);
  let tangent;
  if (Number.isFinite(row.bright_limb_angle_degrees)) {
    // Engine angle: clockwise from the local vertical, towards increasing azimuth.
    const a = radians(row.altitude);
    const z = radians(row.azimuth);
    const chi = radians(row.bright_limb_angle_degrees);
    const up = new Vector3(-Math.sin(a) * Math.sin(z), Math.cos(a), Math.sin(a) * Math.cos(z));
    const right = new Vector3(Math.cos(z), 0, Math.sin(z));
    tangent = up.multiplyScalar(Math.cos(chi)).addScaledVector(right, Math.sin(chi));
  } else {
    // At boundary dates the angle helper can be unavailable, but the engine's own Sun/Moon
    // rays remain available. Project their tangent, never a reference-night angle.
    const sun = skyDirection(row.sun_altitude, row.sun_azimuth);
    tangent = sun.addScaledVector(moon, -sun.dot(moon)).normalize();
  }
  const centre = moon.applyMatrix4(camera.matrixWorldInverse);
  tangent.transformDirection(camera.matrixWorldInverse);
  // Differential of x/-z and y/-z, not just a rotation of the projected local vertical.
  // This keeps the illuminated limb aimed along the solar great circle off-axis and under roll.
  const dx = (-centre.z * tangent.x + centre.x * tangent.z) * camera.projectionMatrix.elements[0] * width;
  const dy = (-centre.z * tangent.y + centre.y * tangent.z) * camera.projectionMatrix.elements[5] * height;
  // Textures describe their bright axis clockwise from image-up; SpriteMaterial rotates CCW.
  const textureAxis = radians(90 - row.texture_bright_limb_angle_degrees);
  return Math.atan2(dy, dx) - textureAxis;
}
