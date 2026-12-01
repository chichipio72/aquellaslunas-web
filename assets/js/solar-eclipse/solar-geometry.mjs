// ALSG 1.0 reference decoder. Browser ES module; no Node imports or astronomy.
export const FORMAT='aquellas-lunas.solar-geometry';
export const VERSION=[1,0];
export const MAX_RAW=128*1024*1024;
const MAX_HEADER=16*1024*1024,MAX_POINTS=5000000,MAX_STREAMS=20000;
const MAGIC=[65,76,83,71,13,10,26,10],UTF8=new TextEncoder();
export const PROFILE={id:'p500-c20-a005-q5q7-delta30-v1',penumbra_max_error_m:500,penumbra_rdp_budget_m:499,
  penumbra_decimal_exponent:5,core_max_error_m:20,core_decimal_exponent:7,core_max_relative_area_change:0.005,
  area_guards:['global','component_net','exterior','hole'],area_models:['cartographic_degrees_squared','WGS84_surface_integral'],
  centers:'original',all_linestring_features:'original',step_seconds:30,fallback:'whole_original_geometry_at_q7',boundary_edges:'explicit_cartographic_bitmask'};
const fail=message=>{throw new Error('ALSG: '+message);};
const integer=(x,min,max)=>Number.isInteger(x)&&x>=min&&x<=max;
const object=x=>x!==null&&typeof x==='object'&&!Array.isArray(x);
function scalarString(s) {
  for(let i=0;i<s.length;i++) {
    const c=s.charCodeAt(i);
    if(c>=0xd800&&c<=0xdbff){const d=s.charCodeAt(++i);if(!(d>=0xdc00&&d<=0xdfff))fail('unpaired surrogate');}
    else if(c>=0xdc00&&c<=0xdfff)fail('unpaired surrogate');
  }
  return s;
}
// Duplicate keys are rejected, unlike JSON.parse. Only the small header and
// manifest use this parser; coordinates are in the binary body.
export function parseJson(text) {
  let at=0;
  const ws=()=>{while(/[\x20\x09\x0a\x0d]/.test(text[at]??'!'))at++;};
  const string=()=>{
    const start=at++;
    while(at<text.length){const c=text[at++];if(c==='"')return scalarString(JSON.parse(text.slice(start,at)));if(c==='\\')at++;}
    return fail('unterminated JSON string');
  };
  const number=/-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?/y;
  const value=depth=>{
    if(depth>64)fail('JSON depth');ws();const c=text[at];
    if(c==='"')return string();
    if(c==='['){at++;ws();const a=[];if(text[at]===']'){at++;return a;}while(true){a.push(value(depth+1));ws();const t=text[at++];if(t===']')return a;if(t!==',')fail('JSON array');}}
    if(c==='{'){
      at++;ws();const o=Object.create(null);if(text[at]==='}'){at++;return o;}
      while(true){ws();if(text[at]!=='"')fail('JSON key');const k=string();if(Object.hasOwn(o,k))fail('duplicate JSON key');ws();if(text[at++]!==':')fail('JSON colon');o[k]=value(depth+1);ws();const t=text[at++];if(t==='}')return o;if(t!==',')fail('JSON object');}
    }
    for(const [token,v] of [['true',true],['false',false],['null',null]])if(text.startsWith(token,at)){at+=token.length;return v;}
    number.lastIndex=at;const match=number.exec(text);if(!match)fail('JSON value');at=number.lastIndex;const n=Number(match[0]);if(!Number.isFinite(n))fail('nonfinite JSON number');return n;
  };
  const result=value(0);ws();if(at!==text.length)fail('trailing JSON');return result;
}
export function sameJson(a,b) {
  if(a===b)return true;
  if(Array.isArray(a))return Array.isArray(b)&&a.length===b.length&&a.every((v,i)=>sameJson(v,b[i]));
  if(object(a)&&object(b)){const ka=Object.keys(a).sort(),kb=Object.keys(b).sort();return sameJson(ka,kb)&&ka.every(k=>sameJson(a[k],b[k]));}
  return false;
}
function validPoint(p) {return Array.isArray(p)&&p.length===2&&p.every(Number.isFinite)&&Math.abs(p[0])<=180&&Math.abs(p[1])<=90;}
function validUtc(s) {if(typeof s!=='string'||s.startsWith('0000')||!/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}Z$/.test(s))return false;const ms=Date.parse(s);return Number.isFinite(ms)&&new Date(ms).toISOString()===s;}

export function decodeRaw(input) {
  const bytes=input instanceof Uint8Array?input:new Uint8Array(input);
  if(bytes.length<20||bytes.length>MAX_RAW||!MAGIC.every((v,i)=>bytes[i]===v))fail('magic or raw size');
  const view=new DataView(bytes.buffer,bytes.byteOffset,bytes.byteLength);
  if(view.getUint16(8,true)!==1||view.getUint16(10,true)!==0)fail('unsupported version');
  const hs=view.getUint32(12,true),bs=view.getUint32(16,true);
  if(hs>MAX_HEADER||20+hs+bs!==bytes.length)fail('lengths');
  const h=parseJson(new TextDecoder('utf-8',{fatal:true}).decode(bytes.subarray(20,20+hs)));
  if(h.format!==FORMAT||!sameJson(h.version,VERSION)||!sameJson(h.profile,PROFILE))fail('header version/profile');
  if(!object(h.identity)||typeof h.identity.id!=='string'||typeof h.identity.event_key!=='string')fail('identity');
  const descriptors=h.streams;if(!Array.isArray(descriptors)||descriptors.length>MAX_STREAMS)fail('streams');
  let offset=20+hs,total=0;const coordinates=[],flags=[];
  for(const d of descriptors) {
    if(!Array.isArray(d)||d.length!==5)fail('descriptor tuple');
    const [n,exponent,closed,cb,fb]=d;
    if(typeof closed!=='boolean'||!integer(n,closed?3:2,MAX_POINTS)||![5,7].includes(exponent)||!integer(cb,2*n,10*n))fail('descriptor');
    const edges=closed?n:n-1;total+=n;
    if(total>MAX_POINTS||![0,Math.ceil(edges/8)].includes(fb)||offset+cb+fb>bytes.length)fail('stream limits');
    const end=offset+cb,scale=10**exponent,last=[0,0],points=[];
    for(let i=0;i<n;i++) {
      const p=[];
      for(let column=0;column<2;column++) {
        let u=0,multiplier=1,b,count=0;
        do {
          if(offset>=end||count===5)fail('truncated/overlong varint');
          b=bytes[offset++];u+=(b%128)*multiplier;multiplier*=128;count++;
        }while(b>=128);
        if(u>7200000000||(count>1&&b===0))fail('noncanonical/overflowing varint');
        // Bitwise JS operations would truncate these 35-bit ZigZag values.
        const delta=u%2===0?u/2:-(u+1)/2;last[column]+=delta;
        if(Math.abs(last[column])>(column===0?180:90)*scale)fail('coordinate range');
        p.push(last[column]/scale);
      }
      points.push(p);
    }
    if(offset!==end)fail('unused coordinate bytes');
    const mask=[];for(let i=0;i<edges;i++)mask.push(fb?((bytes[offset+Math.floor(i/8)]>>(i%8))&1):0);
    if(fb&&edges%8!==0&&bytes[offset+fb-1]>>(edges%8)!==0)fail('flag padding');offset+=fb;
    if(closed){if(new Set(points.map(p=>p.join(','))).size<3)fail('degenerate ring');points.push([...points[0]]);}
    for(let i=0;i<edges;i++) {
      const a=points[i],b=points[i+1],pole=Math.abs(a[1])===90&&Math.abs(b[1])===90;
      if(Math.abs(a[0]-b[0])>180&&!pole)fail('unsplit antimeridian');
      if(mask[i]&&!((Math.abs(a[0])===180&&a[0]===b[0])||pole))fail('cartographic flag off seam/pole');
    }
    coordinates.push(points);flags.push(mask);
  }
  if(offset!==bytes.length)fail('trailing body bytes');
  const used=new Set(),index=Object.create(null);
  const geom=(g,path)=>{
    if(g===null)return null;
    if(!object(g)||!['Polygon','MultiPolygon','LineString'].includes(g.type))fail('geometry type');
    const ids=[];
    const ring=ref=>{
      if(!object(ref)||Object.keys(ref).length!==1||!integer(ref.r,0,descriptors.length-1)||used.has(ref.r))fail('ring reference');
      const r=ref.r;if(descriptors[r][2]!== (g.type!=='LineString'))fail('closure mismatch');used.add(r);ids.push(r);return coordinates[r];
    };
    let c;
    if(g.type==='LineString')c=ring(g.coordinates);
    else if(g.type==='Polygon'){if(!Array.isArray(g.coordinates)||!g.coordinates.length)fail('empty Polygon');c=g.coordinates.map(ring);}
    else {if(!Array.isArray(g.coordinates))fail('MultiPolygon');c=g.coordinates.map(p=>{if(!Array.isArray(p)||!p.length)fail('empty component');return p.map(ring);});}
    index[path]=ids;return {type:g.type,coordinates:c};
  };
  const doc=h.document,timeline=h.timeline;
  if(!object(doc)||!Array.isArray(doc.frames)||!integer(doc.frames.length,1,10000)||timeline.count!==doc.frames.length||timeline.step_seconds!==30)fail('timeline');
  let previous=null;
  const frames=doc.frames.map((f,i)=>{
    if(!Array.isArray(f)||f.length!==7||!validUtc(f[0])||!Number.isFinite(f[1])||!(f[2]===null||validPoint(f[2]))||![null,'total','annular'].includes(f[3])||!Array.isArray(f[6])||!f[6].every(validPoint))fail('frame');
    const ms=Date.parse(f[0]);if(previous!==null&&ms-previous!==30000)fail('UTC cadence');previous=ms;
    return {utc:f[0],ut1_hours:f[1],center:f[2],central_type:f[3],umbra_antumbra:geom(f[4],`animation.frames.${i}.umbra_antumbra`),penumbra:geom(f[5],`animation.frames.${i}.penumbra`),path_envelope_points:f[6]};
  });
  if(timeline.start_utc!==frames[0].utc||timeline.end_utc!==frames.at(-1).utc)fail('timeline endpoints');
  if(!Array.isArray(doc.features))fail('features');
  const features=doc.features.map((f,i)=>{
    if(!Array.isArray(f)||f.length!==2||!object(f[0]))fail('feature tuple');
    return {type:'Feature',properties:f[0],geometry:geom(f[1],`paths.features.${i}`)};
  });
  if(used.size!==descriptors.length)fail('unreferenced stream');
  return {identity:h.identity,profile:h.profile,provenance:h.provenance,
    animation:{metadata:doc.metadata,frames},
    paths:{type:'FeatureCollection',metadata:doc.path_metadata===null?doc.metadata:doc.path_metadata,features,path_envelope_samples:doc.path_envelope_samples},
    boundary_edges:flags,boundary_index:index};
}

export async function sha256(bytes) {
  if(!globalThis.crypto?.subtle)fail('Web Crypto SHA-256 unavailable');
  return [...new Uint8Array(await crypto.subtle.digest('SHA-256',bytes))].map(b=>b.toString(16).padStart(2,'0')).join('');
}
export async function decodeDistribution(input,manifest) {
  const bytes=input instanceof Uint8Array?input:new Uint8Array(input),m=manifest;
  if(m.format!==FORMAT||!sameJson(m.version,VERSION)||m.manifest_schema!=='aquellas-lunas.solar-geometry.manifest.v1')fail('manifest format');
  if(bytes.length!==m.data.compressed_bytes||await sha256(bytes)!==m.data.compressed_sha256)fail('compressed SHA-256/size');
  const reader=new Blob([bytes]).stream().pipeThrough(new DecompressionStream('gzip')).getReader();const chunks=[];let total=0;
  while(true){const {done,value}=await reader.read();if(done)break;total+=value.length;if(total>MAX_RAW){await reader.cancel();fail('inflate limit');}chunks.push(value);}
  const raw=new Uint8Array(total);let at=0;for(const part of chunks){raw.set(part,at);at+=part.length;}
  if(raw.length!==m.data.uncompressed_bytes||await sha256(raw)!==m.data.uncompressed_sha256)fail('uncompressed SHA-256/size');
  const decoded=decodeRaw(raw);
  if(!sameJson(decoded.identity,m.identity)||!sameJson(decoded.profile,m.profile))fail('manifest identity/profile');
  return decoded;
}

export function canonicalBytes(value) {
  const blocks=[];let block=new Uint8Array(65536),at=0,total=0;let view=new DataView(block.buffer);
  const flush=()=>{if(at){blocks.push(block.slice(0,at));total+=at;}block=new Uint8Array(65536);view=new DataView(block.buffer);at=0;};
  const ensure=n=>{if(at+n>block.length)flush();};
  const byte=x=>{ensure(1);block[at++]=x;};
  const u32=x=>{ensure(4);view.setUint32(at,x,true);at+=4;};
  const bytes=b=>{let offset=0;while(offset<b.length){if(at===block.length)flush();const n=Math.min(b.length-offset,block.length-at);block.set(b.subarray(offset,offset+n),at);at+=n;offset+=n;}};
  const cmp=(a,b)=>{const x=UTF8.encode(a),y=UTF8.encode(b);for(let i=0;i<Math.min(x.length,y.length);i++)if(x[i]!==y[i])return x[i]-y[i];return x.length-y.length;};
  const write=v=>{
    if(v===null){byte(0);return;}
    if(typeof v==='boolean'){byte(v?2:1);return;}
    if(typeof v==='number'){if(!Number.isFinite(v))fail('canonical number');byte(3);ensure(8);view.setFloat64(at,v===0?0:v,true);at+=8;return;}
    if(typeof v==='string'){scalarString(v);const b=UTF8.encode(v);byte(4);u32(b.length);bytes(b);return;}
    if(Array.isArray(v)){byte(5);u32(v.length);v.forEach(write);return;}
    if(object(v)){const keys=Object.keys(v).sort(cmp);byte(6);u32(keys.length);for(const k of keys){write(k);write(v[k]);}return;}
    fail('non-JSON canonical value');
  };
  write(value);flush();const out=new Uint8Array(total);let offset=0;for(const b of blocks){out.set(b,offset);offset+=b.length;}return out;
}
export async function semanticSha256(decoded){return sha256(canonicalBytes(decoded));}
