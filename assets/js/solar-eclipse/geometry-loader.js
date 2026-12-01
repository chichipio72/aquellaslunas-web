// Shared catalog/pilot adapter. The reference decoder remains unchanged.
export const viewConfig = JSON.parse(document.getElementById("eclipse-config").textContent);
export const catalogMode = ["catalog","public"].includes(viewConfig.mode);
export const geometryBoundaries = new WeakMap();
export const source = !catalogMode && new URLSearchParams(location.search).get('source') === 'original' ? 'original' : 'alsg';
export const loadMetrics = {source};

async function originalBytes(file) {
  const response = await fetch(`data.php?file=${file}`, {cache: 'no-store'});
  if (!response.ok) throw Error(`No se pudo cargar ${file} (${response.status})`);
  return response.arrayBuffer();
}

export async function loadGeometry() {
  const started = performance.now();
  if (source === 'original') {
    const [a,p] = await Promise.all([originalBytes('animation'), originalBytes('paths')]);
    const downloaded = performance.now();
    const animation = JSON.parse(new TextDecoder('utf-8',{fatal:true}).decode(a));
    const paths = JSON.parse(new TextDecoder('utf-8',{fatal:true}).decode(p));
    Object.assign(loadMetrics, {downloadMs: downloaded-started,
      decodeMs: performance.now()-downloaded, uncompressedBytes: a.byteLength+p.byteLength,
      geometryReadyMs: performance.now()-started, integrity: 'Comparación: originales v1'});
    return {animation, paths, identity:viewConfig.identity};
  }
  const apiURL = value => new URL(value, new URL(viewConfig.api_url || '../../android/v1/solar-eclipses.php',location.href));
  // Catalog requests share the existing nonblocking API rate-limit lock.
  // Fetch in sequence so this page does not contend with itself.
  const manifestResponse = await fetch(catalogMode ? apiURL(viewConfig.entry.manifest.url) : 'data.php?file=alsg-manifest', {cache:'no-cache'});
  const binaryResponse = await fetch(catalogMode ? apiURL(viewConfig.entry.geometry.url) : 'data.php?file=alsg', {cache:'no-cache'});
  if (!binaryResponse.ok || !manifestResponse.ok) throw Error('No se pudo descargar ALSG o su manifiesto');
  if (binaryResponse.headers.get('Content-Encoding')) throw Error('ALSG requiere bytes gzip sin Content-Encoding HTTP');
  if (!binaryResponse.headers.get('Content-Type')?.startsWith('application/gzip')) throw Error('Tipo HTTP ALSG inesperado');
  const [geometry, manifest] = await Promise.all([binaryResponse.arrayBuffer(), manifestResponse.arrayBuffer()]);
  if (new Uint8Array(geometry)[0] !== 31 || new Uint8Array(geometry)[1] !== 139) throw Error('El recurso ALSG ya fue descomprimido por HTTP');
  loadMetrics.downloadMs = performance.now()-started;
  const workerURL = new URL('./alsg-worker.js',import.meta.url);
  workerURL.search = new URL(import.meta.url).search;
  const result = await new Promise((resolve,reject) => {
    const worker = new Worker(workerURL, {type:'module'});
    const deadline = setTimeout(() => {worker.terminate();reject(Error('La verificación ALSG excedió el tiempo de espera'));},60000);
    const finish = () => {clearTimeout(deadline);worker.terminate();};
    worker.onerror = event => {finish();reject(Error(event.message || 'Falló el Worker ALSG'));};
    worker.onmessage = ({data}) => {finish();if(data.error)reject(Error(data.error));else resolve(data);};
    worker.postMessage({geometry,manifest,expected:{manifestSha256:catalogMode ? viewConfig.entry.manifest.sha256 : viewConfig.manifest_sha256,identity:viewConfig.identity}},[geometry,manifest]);
  });
  const d = result.decoded;
  const register = (geometry,key) => {
    if (!geometry) return;
    const indices = d.boundary_index[key];
    if (!indices) throw Error(`Faltan marcas ALSG: ${key}`);
    geometryBoundaries.set(geometry, indices.map(index=>d.boundary_edges[index]));
  };
  d.animation.frames.forEach((frame,i) => {
    register(frame.umbra_antumbra,`animation.frames.${i}.umbra_antumbra`);
    register(frame.penumbra,`animation.frames.${i}.penumbra`);
  });
  d.paths.features.forEach((feature,i)=>register(feature.geometry,`paths.features.${i}`));
  Object.assign(loadMetrics, result.timing, {decodeMs:result.timing.decodeIntegrityMs,
    compressedBytes:result.manifest.data.compressed_bytes, uncompressedBytes:result.manifest.data.uncompressed_bytes,
    geometryReadyMs:performance.now()-started, fingerprint:result.fingerprint, integrity:'SHA-256 gzip/raw + identidad/perfil + AL-C14N1 verificados'});
  return {animation:d.animation,paths:d.paths,identity:result.manifest.identity};
}
