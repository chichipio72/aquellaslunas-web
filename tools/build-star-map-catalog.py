#!/usr/bin/env python3
"""Export deterministic, immutable web data from the supplied Android SQLite (read only)."""
import hashlib,json,pathlib,sqlite3
ROOT=pathlib.Path(__file__).resolve().parents[1]
SOURCE=ROOT/'docs/referencia-android/mapa-estelar/transferencia-mapa-estelar-web/app/src/main/assets/star-map/aquellas-lunas-stars-test-v1.sqlite'
EXPECTED='afb9046291e013e6f1b0161f85f0a61b0f93f2cf169416a2e97cc3d84cbf9072'
assert hashlib.sha256(SOURCE.read_bytes()).hexdigest()==EXPECTED
con=sqlite3.connect(f'file:{SOURCE}?mode=ro',uri=True);con.row_factory=sqlite3.Row
assert con.execute('pragma quick_check').fetchone()[0]=='ok'
assert con.execute('pragma user_version').fetchone()[0]==1
constellations={r['id']:r['name_es'] for r in con.execute('select * from constellations')}
labels={}
for r in con.execute('select * from labels order by star_id,kind,value'):
 labels.setdefault(r['star_id'],[]).append((r['kind'],r['value']))
stars=[]
for r in con.execute('select * from stars order by id'):
 raw=labels.get(r['id'],[]);aliases=[v for k,v in raw]
 for k,v in raw:
  if k in ['HIP','HD','HR','SAO','FK5','Gaia DR3']: aliases.append(k+' '+v)
  elif k=='WGSN source HIP': aliases.append('HIP '+v)
 aliases+=['ID '+str(r['id']),'Estrella '+str(r['id'])]
 title=r['name'] or next((v for v in aliases[:-2] if any(c.isalpha() for c in v)),aliases[-1])
 point=r['name']
 if not point:
  for kind in ['Bayer','Flamsteed','HR','HD','HIP']:
   val=next((v for k,v in raw if k==kind),None)
   if val: point=(kind+' ' if kind in ['HR','HD','HIP'] else '')+val;break
 stars.append(dict(id=r['id'],title=title,name=point or aliases[-1],ra=r['ra_deg'],dec=r['dec_deg'],m=r['visual_magnitude'],bv=r['bv'],render=r['render_id'],ordinary=bool(r['ordinary_visible'] and r['render_id']==r['id']),constellation=constellations[r['constellation_id']],aliases=list(dict.fromkeys(aliases))))
assert len(stars)==8406 and sum(s['ordinary'] for s in stars)==8387
output=dict(version=1,source_sha256=EXPECTED,stars=stars)
path=ROOT/'assets/data/star-map/stars-v1.json'
path.write_text(json.dumps(output,ensure_ascii=False,separators=(',',':'))+'\n')
print(f'{len(stars)} identities, {sum(s["ordinary"] for s in stars)} points; {path.stat().st_size} bytes; SHA256 {hashlib.sha256(path.read_bytes()).hexdigest()}')
