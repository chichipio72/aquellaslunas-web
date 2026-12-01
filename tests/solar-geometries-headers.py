"""Read-only audit of every supplied ALSG header, without astronomy calculations."""
import collections,datetime,gzip,hashlib,json,math,struct
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]/'storage/solar-eclipses'
catalog=json.loads((ROOT/'catalog-manifest.json').read_bytes());types=collections.Counter();phases=collections.Counter();sizes=collections.Counter()
for entry in catalog['events']:
 with gzip.open(ROOT/entry['geometry'],'rb') as stream:
  prefix=stream.read(20);assert prefix[:8]==b'ALSG\r\n\x1a\n' and struct.unpack_from('<HH',prefix,8)==(1,0)
  length=struct.unpack_from('<I',prefix,12)[0];assert length<=16*1024*1024
  header=json.loads(stream.read(length))
 assert header['identity']['id']==entry['id'] and header['identity']['event_key']==entry['event_key']
 elements=header['document']['metadata']['elements']
 assert all(math.isfinite(elements[k]) for k in ['delta_t_seconds','t0_tt_hours'])
 assert all(elements['coefficients'][k] and all(math.isfinite(v) for v in elements['coefficients'][k]) for k in ['d','mu'])
 frames=header['document']['frames'];assert frames and header['document']['metadata']['step_seconds']==30
 times=[datetime.datetime.fromisoformat(f[0].replace('Z','+00:00')) for f in frames]
 assert all((b-a).total_seconds()==30 for a,b in zip(times,times[1:]))
 assert all(math.isfinite(f[1]) for f in frames)
 frame_phases={f[3] for f in frames if f[3] is not None};phases.update(frame_phases)
 if entry['type']=='hybrid':assert frame_phases=={'annular','total'}
 if entry['type']=='partial':assert all(f[4] is None and f[2] is None for f in frames)
 types[entry['type']]+=1;sizes[len(frames)]+=1
print(json.dumps({'status':'passed','headers':len(catalog['events']),'types':dict(types),'frame_counts':dict(sizes),'hybrid_both_phases':types['hybrid'],'axis_coefficients':'finite and present for all'},indent=2))
