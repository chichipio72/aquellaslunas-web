// Usage: node tests/solar-eclipse-space-geometry.mjs [base_url | payloads.json]
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import * as THREE from '../assets/js/vendor/three.module.min.js';
import { createShadowSurface, updateShadowSurface } from '../assets/js/solar-eclipse-space-surfaces.js';
import { solarSpacePhysicalFrame, solarSpaceSceneGeometry, interpolateAtTime, vector } from '../assets/js/solar-eclipse-space-geometry.js';
const source = process.argv[2] || 'http://127.0.0.1:18080';
const payloads = source.endsWith('.json') ? JSON.parse(readFileSync(source, 'utf8')) : await Promise.all(['2026-08-12', '2026-02-17', '2025-03-29', '2023-04-20'].map(async date => {
  const response = await fetch(`${source}/embeds/eclipse-solar-espacio.php?date=${date}&autoplay=0`);
  assert(response.ok);
  return JSON.parse((await response.text()).match(/<script type="application\/json" data-real-eclipse-payload>(.*?)<\/script>/s)[1]);
}));
const near = (a, b, tolerance = 1e-9) => assert(Math.abs(a-b)<tolerance, `${a} != ${b}`);
let cases=0;
for (const payload of payloads) {
  const {samples, maximum, classification}=payload.eclipse;
  const times=samples.map(s=>Date.parse(s.datetime));
  times.push(Date.parse(maximum));
  for(let i=1;i<samples.length;i++) times.push((Date.parse(samples[i-1].datetime)+Date.parse(samples[i].datetime))/2);
  const physicalBranches=new Set();
  for(const instant of times) {
    const sample=interpolateAtTime(samples,instant), p=solarSpacePhysicalFrame(sample);
    const snapshot=JSON.stringify(p);
    const earthRadius=sample.earth_radius_km;
    near(p.sun.distanceTo(vector(sample.sun_position_inertial_km,earthRadius)),0);
    near(p.moon.distanceTo(vector(sample.moon_position_inertial_km,earthRadius)),0);
    near(p.sunDirection.distanceTo(p.sun.clone().sub(p.moon).normalize()),0);
    near(p.coreAtPlane,sample.signed_core_radius_at_earth_plane_km/earthRadius);
    if(p.axisOrigin.lengthSq()<1) physicalBranches.add(p.apexU>Math.sqrt(1-p.axisOrigin.lengthSq())?'antumbra':'umbra');
    for(const distance of [2.2,3.4,7]) {
      const g=solarSpaceSceneGeometry(p,distance), d=p.sunDirection;
      near(g.moon.dot(d),distance);
      near(g.sun.clone().sub(g.moon).normalize().dot(d),1);
      near(g.moon.clone().sub(p.axisOrigin).cross(d).length(),0);
      assert.equal(JSON.stringify(p),snapshot,'Scene mutated physical frame');
      assert.equal(JSON.stringify(g),JSON.stringify(solarSpaceSceneGeometry({...p,surfacePoint:new THREE.Vector3(100,-20,77)},distance)),'Cones depend on a surface point');
      assert(g.apexU<g.moonU && g.farU<g.apexU);
      assert(g.apexU < -0.59 && g.apexU > -1.61,'Virtual apex left its long-cone range');
      assert(g.antumbraVisibility>=0 && g.antumbraVisibility<=1);
      near(g.umbra[1].center.distanceTo(g.antumbra[0].center),0);
      for(const u of [g.moonU,g.apexU,0,g.farU]) {
        const penR=g.penumbra[0].radius+(g.penumbra[1].radius-g.penumbra[0].radius)*(g.moonU-u)/(g.moonU-g.farU);
        const coreR=Math.abs(u-g.apexU)*p.moonRadius/(g.moonU-g.apexU);
        assert(penR+1e-10>=coreR,'Core escaped the penumbra');
      }
      for(const [name,tip] of [['penumbra',null],['umbra','end'],['antumbra','start']]) {
        const sections=g[name]; assert.equal(sections.length,2,'Cone has an internal kink');
        near(sections[1].center.clone().sub(sections[0].center).normalize().dot(d),-1);
        for(const section of sections) {
          near(section.center.clone().sub(p.axisOrigin).cross(d).length(),0);
          assert(Number.isFinite(section.radius) && section.radius>=0);
        }
        if(name==='penumbra') assert(sections[1].radius>sections[0].radius);
        if(name==='umbra') {near(sections[1].radius,0);assert(sections[0].radius>0);}
        if(name==='antumbra') {near(sections[0].radius,0);assert(sections[1].radius>0);}
        if(distance===3.4) {
          const mesh=createShadowSurface(new THREE.MeshBasicMaterial(),tip);
          updateShadowSurface(mesh,sections,d);
          const attr=mesh.geometry.getAttribute('position'), idx=mesh.geometry.index;
          const a=new THREE.Vector3(),b=new THREE.Vector3(),c=new THREE.Vector3();
          for(let i=0;i<idx.count;i+=3) {
            a.fromBufferAttribute(attr,idx.getX(i));b.fromBufferAttribute(attr,idx.getX(i+1));c.fromBufferAttribute(attr,idx.getX(i+2));
            const n=b.clone().sub(a).cross(c.clone().sub(a));assert(n.lengthSq()>1e-18,'Degenerate triangle');
            const center=a.clone().add(b).add(c).divideScalar(3);
            const radial=center.clone().sub(p.axisOrigin).addScaledVector(d,-center.dot(d));
            assert(n.dot(radial)>0,'Inverted face');
          }
          mesh.geometry.dispose();mesh.material.dispose();
        }
      }
      const visualCoreSlope=p.moonRadius/(g.moonU-g.apexU);
      const visualPenumbraSlope=(g.penumbra[1].radius-g.penumbra[0].radius)/(g.moonU-g.farU);
      assert(visualCoreSlope<0.105,'Didactic core closes too sharply');
      assert(visualPenumbraSlope<0.13,'Didactic penumbra opens too sharply');
      assert(visualPenumbraSlope>visualCoreSlope,'Penumbra must remain wider than the core');
      if(instant===Date.parse(maximum) && distance===3.4) {
        if(classification==='annular') assert(g.antumbraVisibility>.9);
        if(classification==='total' || classification==='partial') near(g.antumbraVisibility,0);
        for(const [yaw,pitch] of [[0,.3],[1.2,-.7],[3.4,.6],[5,-.2]]) {
          const camera=new THREE.PerspectiveCamera(38,1.5,.05,500);
          camera.position.set(9*Math.sin(yaw)*Math.cos(pitch),9*Math.sin(pitch),9*Math.cos(yaw)*Math.cos(pitch));
          camera.lookAt(0,0,0);camera.updateMatrixWorld();
          const [a,b,c]=[g.sun,g.moon,g.penumbra[1].center].map(v=>v.clone().project(camera));
          near((b.x-a.x)*(c.y-a.y)-(b.y-a.y)*(c.x-a.x),0,1e-7);
        }
      }
      cases++;
    }
  }
  if(classification==='hybrid') assert.deepEqual([...physicalBranches].sort(),['antumbra','umbra']);
}
const a={...payloads[0].eclipse.samples[0],datetime:'2026-01-01T00:00:00Z',core_radius_at_earth_plane_km:10,core_kind_at_earth_plane:'umbra'};
const b={...a,datetime:'2026-01-01T00:00:10Z',core_kind_at_earth_plane:'antumbra'};
near(interpolateAtTime([a,b],Date.parse('2026-01-01T00:00:05Z')).signed_core_radius_at_earth_plane_km,0);
console.log(`solar-eclipse-space-geometry: OK (${cases} cases; physical/scene separation, total/annular/partial/hybrid)`);
