"""Local browser validation; no astronomy engine calls or data mutations."""
import json,time,gzip,struct,os
from pathlib import Path
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1];BASE=os.environ.get('ECLIPSE_BASE_URL','http://127.0.0.1:18080')
CAT=json.loads((ROOT/'storage/solar-eclipses/catalog-manifest.json').read_bytes())
DATES=['2026-08-12','2027-02-06','2025-03-29','2023-04-20','2003-05-31','2016-03-09','2013-11-03']
results=[]
with sync_playwright() as p:
 b=p.chromium.connect_over_cdp('http://127.0.0.1:19223')
 for mobile in [False,True]:
  c=b.new_context(viewport={'width':390 if mobile else 1440,'height':844 if mobile else 1000},is_mobile=mobile,has_touch=mobile)
  page=c.new_page();errors=[];requests=[]
  page.on('pageerror',lambda e:errors.append(str(e)))
  page.on('request',lambda r:requests.append(r.url))
  for date in (DATES[:4] if mobile else DATES):
   e=next(e for e in CAT['events'] if e['date']==date)
   with gzip.open(ROOT/'storage/solar-eclipses'/e['geometry'],'rb') as f:
    h=f.read(20);header=json.loads(f.read(struct.unpack_from('<I',h,12)[0]))
   frames=header['document']['frames'];request_start=len(requests)
   response=page.goto(BASE+'/local-tools/solar-eclipses/?id='+e['id']);assert response.status==200
   page.wait_for_selector('[data-state="ready"],[data-state="error"]',timeout=120000)
   assert page.locator('.experiment').get_attribute('data-state')=='ready',page.locator('#load-status').inner_text()
   assert page.locator('#eclipse-select option').count()==340
   assert not page.locator('.geometry-source').is_visible()
   assert page.locator('.experiment').get_attribute('data-eclipse-id')==e['id']
   assert page.locator('html').evaluate('(e)=>e.scrollWidth<=innerWidth'),'Horizontal overflow'
   own=[u for u in requests[request_start:] if 'solar-eclipses.php?' in u]
   assert len(own)==2 and all(e['id'] in u for u in own),own
   assert not any('solar.php' in u for u in requests),'Astronomy engine invoked'
   def frame(i):
    page.locator('#timeline').evaluate('(e,i)=>{e.value=i;e.dispatchEvent(new Event("input",{bubbles:true}));}',i)
    assert page.locator('.experiment').get_attribute('data-frame')==str(i)
   start_sun=page.locator('.experiment').get_attribute('data-sun-direction')
   frame(0); assert page.locator('.experiment').get_attribute('data-sun-direction')!=start_sun
   first_pen=next(i for i,f in enumerate(frames) if f[5] is not None and f[4] is None and f[2] is None)
   frame(first_pen);page.locator('#follow-shadow').click();page.wait_for_timeout(500)
   assert page.locator('.experiment').get_attribute('data-follow-mode')=='penumbra'
   page.locator('#zoom-in').click();zoom=float(page.locator('.experiment').get_attribute('data-view').split(',')[2]);frame(min(first_pen+20,719));page.wait_for_timeout(400)
   assert float(page.locator('.experiment').get_attribute('data-view').split(',')[2])==zoom
   page.locator('#follow-shadow').click()
   if e['type']=='partial':
    assert all(page.locator('#'+i).is_disabled() for i in ['central','totality','umbra'])
   if e['type']=='hybrid':
    for phase,label in [('annular','Antumbra'),('total','Umbra')]:
     frame(next(i for i,f in enumerate(frames) if f[3]==phase and f[4] is not None));assert label in page.locator('#frame-state').inner_text()
   page.locator('#maximum').click();page.locator('#reset-view').click()
   # Check real playback ticks, then pauses without interpolating or skipping frames.
   page.locator('#speed').select_option('600');before=int(page.locator('.experiment').get_attribute('data-frame'));page.locator('#play').click()
   page.wait_for_function('i=>Number(document.querySelector(".experiment").dataset.frame)>i',arg=before,timeout=15000)
   page.locator('#play').click();assert page.locator('#play').get_attribute('aria-pressed')=='false'
   page.locator('#eclipse-map').scroll_into_view_if_needed();page.locator('#eclipse-map').press('ArrowRight');page.wait_for_timeout(800)
   page.locator('#eclipse-map').screenshot(path=f'/tmp/solar-{date}-{"mobile" if mobile else "desktop"}.png')
   metrics=json.loads(page.locator('.experiment').get_attribute('data-metrics'))
   row={'date':date,'type':e['type'],'mobile':mobile,'penumbra_without_center_frame':first_pen,'metrics':metrics,'errors':list(errors)}
   results.append(row);print(json.dumps(row),flush=True)
   assert not errors,errors
  c.close()
 b.close()
Path('/tmp/solar-geometries-browser-results.json').write_text(json.dumps(results,indent=2))
