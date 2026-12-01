"""Public local API contract checks; standard library only, read-only."""
import hashlib,json,os,time,urllib.request,urllib.error
BASE=os.environ.get('ECLIPSE_BASE_URL','http://127.0.0.1:18080')
API=BASE+'/android/v1/solar-eclipses.php';ID='cf987ecc-75d7-5018-876c-1bf0ecde44f5'
checks=0

def request(query='',method='GET',headers=None,url=None):
 global checks
 for attempt in range(3):
  try:r=urllib.request.urlopen(urllib.request.Request(url or API+query,method=method,headers=headers or {}))
  except urllib.error.HTTPError as e:r=e
  body=r.read();status=r.status;h=r.headers
  if status==429 and attempt<2:
   time.sleep(min(60,int(h.get('Retry-After','1'))+1));continue
  checks+=1;return status,h,body
 raise AssertionError('Rate limit did not expire')

def conditional(query='',method='GET',expected_type='application/json'):
 status,h,body=request(query,method);assert status==200,(status,body)
 assert h['Content-Type'].startswith(expected_type)
 assert 'no-transform' in h['Cache-Control'] and 'Content-Encoding' not in h
 if method=='GET': assert int(h['Content-Length'])==len(body)
 else: assert body==b''
 tag=h['ETag'];assert tag.startswith('"sha256-')
 for value in [tag,'"unrelated", W/'+tag,'*']:
  s,hh,bb=request(query,method,{'If-None-Match':value});assert s==304 and bb==b'' and hh['ETag']==tag,(s,bb)
 return h,body

h,body=conditional();catalog=json.loads(body);assert catalog['count']==len(catalog['events'])==340
catalog_bytes=len(body);assert catalog_bytes<=524288
assert all(not any(x in json.dumps(e) for x in ['/srv/','storage/']) for e in catalog['events'])
h,body=conditional('?id='+ID);entry=json.loads(body);assert entry['available'] and entry['version']==[1,0]
s,h,b=request('?event_key=solar-eclipse:catalog:nasa-se5k-09566');assert s==200 and json.loads(b)['identity']['id']==ID
_,manifestbody=conditional('?id='+ID+'&resource=manifest');manifest=json.loads(manifestbody)
assert hashlib.sha256(manifestbody).hexdigest()==entry['manifest']['sha256']
for encoding in ['gzip','identity']:
 s,h,b=request('?id='+ID+'&resource=geometry',headers={'Accept-Encoding':encoding})
 assert s==200 and h['Content-Type']=='application/gzip' and 'Content-Encoding' not in h
 assert b[:2]==b'\x1f\x8b' and hashlib.sha256(b).hexdigest()==manifest['data']['compressed_sha256']
 tag=h['ETag'];s,h,b=request('?id='+ID+'&resource=geometry',headers={'If-None-Match':'W/'+tag});assert s==304 and b==b''
conditional('?id='+ID+'&resource=geometry','HEAD','application/gzip')
s,h,b=request('?resource=next&after=2026-11-26T00:00:00Z');assert s==200 and json.loads(b)['event']['identity']['date']=='2027-02-06'
for after in ['1899-12-31T00:00:00Z','2051-01-01T00:00:00Z']:
 s,h,b=request('?resource=next&after='+after);v=json.loads(b);assert s==200 and v['status']=='outside_coverage' and v['event'] is None
for query,expected in [('?id=00000000-0000-0000-0000-000000000000',404),('?id[]=foo',400),('?file=../../.env',400),('?id='+ID+'&event_key=solar-eclipse:catalog:nasa-se5k-09566',400),('?resource=next&after=2026-02-30T00:00:00Z',400)]:
 s,h,b=request(query);assert s==expected and h['Cache-Control']=='no-store';assert 'error' in json.loads(b)
s,h,b=request(method='POST');assert s==405 and h['Allow']=='GET, HEAD'
for file in ['catalog-manifest.json','SHA256SUMS','eclipses/solar-eclipse-2026-08-12/geometry.alsg.gz']:
 s,h,b=request(url=BASE+'/storage/solar-eclipses/'+file);assert s in [403,404]
result={'status':'passed','requests':checks,'catalog_count':340,'catalog_json_bytes':catalog_bytes,'gzip_identity_and_gzip':'exact SHA, no Content-Encoding','ETag':'GET/HEAD strong/weak/list/wildcard 304','storage':'not public','next_2026_11_26':'2027-02-06'}
print(json.dumps(result,indent=2));open('/tmp/solar-geometries-http-results.json','w').write(json.dumps(result,indent=2))
