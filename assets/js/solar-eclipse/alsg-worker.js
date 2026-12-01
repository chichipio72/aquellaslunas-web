import {decodeDistribution, semanticSha256, sha256, parseJson} from './solar-geometry.mjs';
import {digestSHA256} from './sha256-http.js';
const fallback = !globalThis.crypto?.subtle;
if (fallback) Object.defineProperty(globalThis.crypto, 'subtle', {value: {
  digest: async (algorithm, input) => {
    if (algorithm !== 'SHA-256') throw Error('Sólo se admite SHA-256');
    return digestSHA256(input);
  },
}});
self.onmessage = async ({data}) => {
  try {
    const started = performance.now();
    if (!/^[a-f0-9]{64}$/.test(data.expected?.manifestSha256) || await sha256(data.manifest) !== data.expected.manifestSha256) throw Error('SHA-256 del manifiesto incorrecto');
    const manifest = parseJson(new TextDecoder('utf-8', {fatal: true}).decode(data.manifest));
    if (!data.expected.identity?.id || Object.entries(data.expected.identity).some(([key,value])=>manifest.identity[key] !== value)) throw Error('Identidad de eclipse inesperada');
    const decoded = await decodeDistribution(data.geometry, manifest);
    const decodedAt = performance.now();
    const fingerprint = await semanticSha256(decoded);
    if (fingerprint !== manifest.decoded_fingerprint.sha256) throw Error('Huella semántica ALSG incorrecta');
    self.postMessage({decoded, fingerprint, manifest, timing: {
      decodeIntegrityMs: decodedAt - started, semanticMs: performance.now() - decodedAt,
      digestImplementation: fallback ? 'SHA-256 Worker HTTP' : 'Web Crypto',
    }});
  } catch (error) { self.postMessage({error: error.message}); }
};
