import json,hashlib
from pathlib import Path
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1]/'storage/experimental-data/alsg-1.0-solar-eclipse-2026-08-12'
BASE='http://127.0.0.1:18080/local-tools/eclipse-solar-2026/'
with sync_playwright() as p:
 b=p.chromium.connect_over_cdp('http://127.0.0.1:19223');c=b.new_context();page=c.new_page()
 def route(r):
  name=r.request.url.split('/__alsg_tests/',1)[1]
  f=ROOT/'tests/vectors'/name
  assert f.parent==ROOT/'tests/vectors' and f.is_file()
  r.fulfill(status=200,content_type='application/octet-stream',body=f.read_bytes())
 page.route('**/__alsg_tests/*',route)
 page.goto(BASE);page.wait_for_selector('[data-state="ready"]',timeout=90000)
 negative=[f.name for f in sorted((ROOT/'tests/vectors').glob('*.invalid.alsg'))]
 result=page.evaluate('''async negative => {
 const d=await import('./solar-geometry.mjs'),h=await import('./sha256-http.js');
 const bytes=async n=>new Uint8Array(await(await fetch('__alsg_tests/'+n)).arrayBuffer());
 const positive=d.decodeRaw(await bytes('protocol.alsg'));
 const expected=d.parseJson(await(await fetch('__alsg_tests/expected.json')).text());
 if(!d.sameJson(positive,expected))throw Error('positive tree mismatch');
 const digest=await d.semanticSha256(positive),expectedDigest=(await(await fetch('__alsg_tests/expected.sha256')).text()).trim().split(/\\s+/)[0];
 if(digest!==expectedDigest)throw Error('positive semantic fingerprint');
 const rejected=[];for(const n of negative){let error=false;try{d.decodeRaw(await bytes(n));}catch{error=true;}if(!error)throw Error('accepted '+n);rejected.push(n);}
 for(const size of [0,1,3,55,56,63,64,65,127,128,1024,1000000]){
  const input=Uint8Array.from({length:size},(_,i)=>(i*137+239)&255);
  const a=Array.from(new Uint8Array(h.digestSHA256(input))).join(',');
  const native=Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',input))).join(',');
  if(a!==native)throw Error('HTTP SHA adapter '+size);
 }
 const gzip=new Uint8Array(await(await fetch('data.php?file=alsg')).arrayBuffer());
 const manifest=d.parseJson(await(await fetch('data.php?file=alsg-manifest')).text());
 const decoded=await d.decodeDistribution(gzip,manifest);if(await d.semanticSha256(decoded)!==manifest.decoded_fingerprint.sha256)throw Error('distribution fingerprint');
 gzip[gzip.length-8]^=1;const altered=structuredClone(manifest);altered.data.compressed_sha256=await d.sha256(gzip);
 let crcRejected=false;try{await d.decodeDistribution(gzip,altered);}catch{crcRejected=true;}if(!crcRejected)throw Error('CRC accepted');
 const [a,p]=await Promise.all(['animation','paths'].map(async f=>(await fetch('data.php?file='+f)).json()));
 if(!d.sameJson(a.metadata,decoded.animation.metadata))throw Error('metadata');
 for(let i=0;i<a.frames.length;i++)for(const k of ['utc','ut1_hours','center','central_type','path_envelope_points']) if(!d.sameJson(a.frames[i][k],decoded.animation.frames[i][k]))throw Error('protected '+i+' '+k);
 if(!d.sameJson(p.path_envelope_samples,decoded.paths.path_envelope_samples))throw Error('envelope samples');
 const origLines=p.features.filter(f=>f.geometry.type==='LineString'),newLines=decoded.paths.features.filter(f=>f.geometry.type==='LineString');
 if(!d.sameJson(origLines,newLines))throw Error('lines');
 const {boundaryLines}=await import(document.querySelector('script[type="module"]').src);
 const {geometryBoundaries}=await import('./geometry-loader.js');
 const physical={type:'Polygon',coordinates:[[[180,10],[180,11],[179,10],[180,10]]]};
 geometryBoundaries.set(physical,[[0,0,0]]);if(boundaryLines(physical)[0].length!==4)throw Error('physical seam inferred');
 geometryBoundaries.set(physical,[[1,0,0]]);if(boundaryLines(physical)[0].length!==3)throw Error('closure flag ignored');
 return {positive:'passed',negativeRejected:rejected.length,CRC:'rejected',SHA256AdapterCases:12,fullFingerprint:manifest.decoded_fingerprint.sha256,frames:a.frames.length,originalLineStrings:origLines.length,protectedFields:'all identical',explicitFlags:'passed'};
}''',negative)
 print(json.dumps(result,indent=2),flush=True);Path('/tmp/alsg-conformance-results.json').write_text(json.dumps(result,indent=2))
 for enc in ['gzip','identity']:
  r=c.request.get(BASE+'data.php?file=alsg',headers={'Accept-Encoding':enc});assert 'content-encoding' not in r.headers;assert r.headers['content-type']=='application/gzip';assert hashlib.sha256(r.body()).hexdigest()=='9cfcdb7247942746c92ac7f4bbff86b4f7cd3d944be513d1bc0301f20159a329'
 for name in ['CONTRACT.md','tests/vectors/protocol.alsg','reference/solar-geometry.mjs']:
  assert c.request.get('http://127.0.0.1:18080/storage/experimental-data/alsg-1.0-solar-eclipse-2026-08-12/'+name).status==403
 print('HTTP headers and storage privacy passed',flush=True);c.close();b.close()
