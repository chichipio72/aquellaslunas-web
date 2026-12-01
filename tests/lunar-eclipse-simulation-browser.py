"""Basic local functional checks; no performance audit or production requests."""
from playwright.sync_api import sync_playwright
import os, json
BASE=os.environ.get('ECLIPSE_BASE_URL','http://127.0.0.1:18080')
with sync_playwright() as p:
 b=p.chromium.connect_over_cdp('http://127.0.0.1:19223')
 for mobile in [False,True]:
  c=b.new_context(viewport={'width':390 if mobile else 1440,'height':844 if mobile else 1000},is_mobile=mobile,has_touch=mobile)
  page=c.new_page();errors=[]
  page.on('pageerror',lambda e:errors.append(str(e)))
  page.on('console',lambda m:errors.append(m.text) if m.type=='error' and ('THREE' in m.text or 'Shader' in m.text) else None)
  for day,kind in [('2026-03-03','total'),('2026-08-28','partial'),('2027-02-20','penumbral')]:
   url=f'{BASE}/eclipses.php?filters_submitted=1&start_date={day}&end_date={day}&type_filter=lunar&visibility_filter=all'
   assert page.goto(url,timeout=120000).status==200
   link=page.locator('.eclipse-item > .event-actions .solar-simulation-link').first
   assert link.is_visible() and link.inner_text()=='' and link.get_attribute('aria-label')=='Simulación 3D'
   assert link.get_attribute('title')=='Simulación 3D' and link.locator('svg').count()==1
   if page.locator('[data-location-intro-close]').is_visible():page.locator('[data-location-intro-close]').click()
   link.click();page.wait_for_selector('[data-state=ready],[data-state=error]',timeout=120000)
   root=page.locator('.experiment')
   assert root.get_attribute('data-state')=='ready',page.locator('#load-status').inner_text()
   assert root.get_attribute('data-eclipse-type')==kind
   assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
   counts=json.loads(root.get_attribute('data-visibility-counts'))
   assert counts['none']>0 and counts['penumbra']>0
   assert (counts['totality']>0)==(kind=='total')
   assert (counts['partial']>0)==(kind!='penumbral')
   assert page.locator('#frame-state').inner_text()=={'total':'Totalidad','partial':'Parcialidad','penumbral':'Penumbra'}[kind]
   before=root.get_attribute('data-moon-position')
   page.locator('#timeline').evaluate('(e)=>{e.value=0;e.dispatchEvent(new Event("input"));}')
   assert root.get_attribute('data-moon-position')!=before and page.locator('#frame-state').inner_text()=='Fuera del eclipse'
   assert root.get_attribute('data-visibility-counts')==json.dumps(counts,separators=(',',':'))
   page.locator('#zoom-in').click();page.wait_for_timeout(100)
   view=root.get_attribute('data-view');assert float(view.split(',')[2])>1
   page.locator('#eclipse-map').press('ArrowRight');page.wait_for_timeout(100);assert root.get_attribute('data-view')!=view
   page.locator('#speed').select_option('600');page.locator('#play').click()
   page.wait_for_function('Number(document.querySelector(".experiment").dataset.frame)>0');page.locator('#play').click()
   assert page.locator('#play').inner_text()=='Reproducir'
   page.locator('#maximum').click()
   page.locator('#horizon').uncheck();page.locator('#horizon').check()
   page.locator('#follow-shadow').click();assert root.get_attribute('data-follow-mode')=='moon';page.locator('#follow-shadow').click()
   if kind=='total':page.locator('#eclipse-map').screenshot(path=f'/tmp/lunar-eclipse-{mobile}.png')
   page.locator('#eclipse-detail-return').click();page.wait_for_selector('#eclipses-modal[open]',timeout=120000)
   assert page.locator('#eclipses-modal-content .eclipse-detail-world-map img').count()==1
   assert page.locator('#eclipses-modal-content .eclipse-detail-local').is_visible()
   assert page.locator('#eclipses-modal-content [data-solar-simulation-id]').get_attribute('data-solar-simulation-id')=='lunar-'+day
   print(json.dumps({'date':day,'type':kind,'mobile':mobile,'counts':counts,'result':'passed'}),flush=True)
  assert not errors,errors
  c.close()
 b.close()
