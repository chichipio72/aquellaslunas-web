import * as THREE from './vendor/three.module.min.js';

// Open surfaces: two rings for penumbra, a ring plus ONE apex vertex for each
// core cone. No caps, repeated apex rings, zero-area triangles or geometry reallocation.
export function createShadowSurface(material, tip = null, segments = 96) {
  const geometry = new THREE.BufferGeometry();
  const count = tip ? segments + 2 : 2 * (segments + 1);
  geometry.setAttribute('position', new THREE.BufferAttribute(new Float32Array(count * 3), 3));
  geometry.setAttribute('normal', new THREE.BufferAttribute(new Float32Array(count * 3), 3));
  geometry.setAttribute('uv', new THREE.BufferAttribute(new Float32Array(count * 2), 2));
  const indices = [];
  for (let i = 0; i < segments; i++) {
    const end = segments + 1;
    if (tip === 'end') indices.push(i, i + 1, end);
    else if (tip === 'start') indices.push(end, i + 1, i);
    else indices.push(i, i + 1, end + i, i + 1, end + i + 1, end + i);
  }
  geometry.setIndex(indices);
  const mesh = new THREE.Mesh(geometry, material);
  mesh.userData.tip = tip; mesh.frustumCulled = false;
  return mesh;
}

export function updateShadowSurface(mesh, sections, sunDirection) {
  const direction = sunDirection.clone().negate();
  const reference = Math.abs(direction.y) < 0.9 ? new THREE.Vector3(0, 1, 0) : new THREE.Vector3(1, 0, 0);
  const firstAxis = new THREE.Vector3().crossVectors(direction, reference).normalize();
  const secondAxis = new THREE.Vector3().crossVectors(direction, firstAxis).normalize();
  const position = mesh.geometry.getAttribute('position'); const normals = mesh.geometry.getAttribute('normal'); const uv = mesh.geometry.getAttribute('uv');
  const tip = mesh.userData.tip;
  const segments = tip ? position.count - 2 : position.count / 2 - 1;
  const slope = (sections[1].radius - sections[0].radius) / sections[1].center.distanceTo(sections[0].center);
  sections.forEach(({center, radius}, ring) => {
    if ((tip === 'start' && ring === 0) || (tip === 'end' && ring === 1)) {
      position.setXYZ(segments + 1, center.x, center.y, center.z);
      const n = direction.clone().multiplyScalar(tip === 'end' ? 1 : -1); normals.setXYZ(segments + 1, n.x, n.y, n.z); uv.setXY(segments + 1, .5, ring);
      return;
    }
    const offset = tip ? 0 : ring * (segments + 1);
    for (let i = 0; i <= segments; i++) {
      const angle = i / segments * Math.PI * 2;
      const radial = firstAxis.clone().multiplyScalar(Math.cos(angle)).addScaledVector(secondAxis, Math.sin(angle));
      const point = center.clone().addScaledVector(radial, radius);
      const normal = radial.addScaledVector(direction, -slope).normalize();
      normals.setXYZ(offset + i, normal.x, normal.y, normal.z);
      position.setXYZ(offset + i, point.x, point.y, point.z); uv.setXY(offset + i, i / segments, ring);
    }
  });
  position.needsUpdate = true; uv.needsUpdate = true; normals.needsUpdate = true;
}

