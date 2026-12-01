"""Real local journeys from existing eclipse cards, desktop and mobile emulation."""
from playwright.sync_api import sync_playwright
from datetime import date,timedelta
from pathlib import Path
import json,os
BASE=os.environ.get('ECLIPSE_BASE_URL','http://127.0.0.1:18080')
CASES=[('2026-08-12','total','cf987ecc-75d7-5018-876c-1bf0ecde44f5',71),('2027-02-06','annular','8bdccaff-65d7-54ad-a169-0e0187e3b046',0),('2025-03-29','partial','e26319e1-74b9-5252-a8b5-b86a36f70ade',104),('2023-04-20','hybrid','d9d7cc94-7318-5fe5-a56a-dab9ffe698ab',71)]
results=[]
with sync_playwright() as p:
 b=p.chromium.connect_over_cdp('http://127.0.0.1:19223')
 for mobile in ([True] if os.environ.get('ECLIPSE_MOBILE_ONLY')=='1' else [False,True]):
  c=b.new_context(viewport={'width':390 if mobile else 1440,'height':844 if mobile else 1000},is_mobile=mobile,has_touch=mobile)
  page=c.new_page();errors=[];requests=[]
  page.on('pageerror',lambda e:errors.append(str(e)));page.on('request',lambda r:requests.append(r.url))
  for day,kind,identity,penumbra_frame in CASES:
   d=date.fromisoformat(day);query=f'filters_submitted=1&start_date={d-timedelta(days=1)}&end_date={d+timedelta(days=1)}&type_filter=solar&visibility_filter=all'
   start=len(requests);r=page.goto(BASE+'/eclipses.php?'+query,timeout=120000);assert r.status==200
   assert not any('solar-eclipses.php' in u or '/solar-eclipse/' in u for u in requests[start:]),'Simulation loaded on list'
   direct=page.locator('.eclipse-item > .event-actions .solar-simulation-link')
   assert direct.is_visible() and direct.get_attribute('data-solar-simulation-id')==identity
   assert direct.inner_text()=='' and direct.get_attribute('aria-label')=='Simulación 3D' and direct.get_attribute('title')=='Simulación 3D' and direct.locator('svg.navigation-icon').count()==1
   if page.locator('[data-location-intro-close]').is_visible(): page.locator('[data-location-intro-close]').click()
   page.locator('.eclipse-item-trigger').first.evaluate('(e)=>e.scrollIntoView({block:"center"})')
   page.locator('.eclipse-item-trigger').first.click()
   assert page.locator('#eclipses-modal-content .eclipse-detail-world-map img').count()==1,'NASA static map lost'
   assert page.locator('#eclipses-modal-content .eclipse-detail-local').is_visible(),'Local visibility lost'
   assert not any('solar-eclipses.php' in u for u in requests[start:]),'Geometry loaded when opening detail'
   link=page.locator('#eclipses-modal-content [data-solar-simulation-id]');assert link.get_attribute('data-solar-simulation-id')==identity
   link.click();page.wait_for_selector('[data-state=ready],[data-state=error]',timeout=120000)
   assert page.locator('.experiment').get_attribute('data-state')=='ready',page.locator('#load-status').inner_text()
   assert page.locator('#eclipse-select').count()==0 and page.locator('#next-global').count()==0
   assert page.locator('.site-header').is_visible() and page.locator('.site-footer').count()==1
   assert page.locator('.experiment').get_attribute('data-eclipse-type')==kind
   assert page.locator('.experiment').get_attribute('data-illumination')=='precalculated-shadow-axis'
   assert page.locator('#timeline').get_attribute('max')=='719'
   assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
   own=[u for u in requests[start:] if 'solar-eclipses.php' in u];assert len(own)==2 and all(identity in u for u in own),own
   def frame(i):page.locator('#timeline').evaluate('(e,i)=>{e.value=i;e.dispatchEvent(new Event("input",{bubbles:true}));}',i)
   sun=page.locator('.experiment').get_attribute('data-sun-direction');frame(penumbra_frame);assert page.locator('.experiment').get_attribute('data-sun-direction')!=sun
   page.locator('#follow-shadow').click();assert page.locator('.experiment').get_attribute('data-follow-mode')=='penumbra'
   page.locator('#zoom-in').click();page.wait_for_timeout(100);zoom=page.locator('.experiment').get_attribute('data-view').split(',')[2];frame(penumbra_frame+1);page.wait_for_timeout(100);assert page.locator('.experiment').get_attribute('data-view').split(',')[2]==zoom
   page.locator('#follow-shadow').click()
   if kind=='partial':assert page.locator('#central').is_disabled() and page.locator('#umbra').is_disabled()
   if kind=='hybrid':
    for i,label in [(197,'Antumbra'),(198,'Umbra')]:frame(i);assert label in page.locator('#frame-state').inner_text()
   page.locator('#maximum').click();page.locator('#speed').select_option('600');before=int(page.locator('.experiment').get_attribute('data-frame'));page.locator('#play').click();page.wait_for_function('i=>Number(document.querySelector(".experiment").dataset.frame)>i',arg=before,timeout=20000);page.locator('#play').click()
   if kind=='total':
    page.locator('#eclipse-map').scroll_into_view_if_needed();page.locator('#eclipse-map').press('ArrowRight');page.wait_for_timeout(600);page.locator('#eclipse-map').screenshot(path=f'/tmp/eclipse-public-{"mobile" if mobile else "desktop"}.png')
   page.locator('#eclipse-detail-return').click();page.wait_for_selector('#eclipses-modal[open]',timeout=120000)
   assert page.locator('#eclipses-modal-content [data-solar-simulation-id]').get_attribute('data-solar-simulation-id')==identity
   assert query in page.url,'Filter context lost'
   assert not errors,errors
   result={'date':day,'type':kind,'mobile':mobile,'card_to_3D_and_back':'passed','lazy_loading':'passed','NASA_map_and_local_visibility':'preserved','controls':'passed','JS_errors':len(errors)};results.append(result);print(json.dumps(result),flush=True)
  c.close()
 # Experiments remain usable after sharing the renderer.
 c=b.new_context();page=c.new_page()
 for path,kind in [('local-tools/solar-eclipses/?id='+CASES[0][2],'catalog'),('local-tools/eclipse-solar-2026/?source=original','pilot')]:
  page.goto(BASE+'/'+path);page.wait_for_selector('[data-state=ready],[data-state=error]',timeout=120000);assert page.locator('.experiment').get_attribute('data-state')=='ready',page.locator('#load-status').inner_text()
  assert (page.locator('#eclipse-select').count()==1)==(kind=='catalog')
  print('Experimental '+kind+' passed',flush=True)
 c.close();b.close()
Path('/tmp/solar-eclipse-public-results.json').write_text(json.dumps(results,indent=2))
