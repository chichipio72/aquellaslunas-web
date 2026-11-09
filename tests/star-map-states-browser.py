"""Failure/retry, contextual event, hit testing, offline after load and camera QA; no screenshots."""
import json,os
from playwright.sync_api import sync_playwright
BASE=os.environ.get('BASE_URL','http://127.0.0.1:18080')
CDP=os.environ.get('CHROMIUM_CDP','http://127.0.0.1:19223')
COOKIES={'astro_latitude':'-34.6','astro_longitude':'-58.4','astro_elevation':'0','astro_timezone':'America/Argentina/Buenos_Aires','astro_location_mode':'manual','astro_location_name':'Buenos Aires','astro_location_confirmed':'1'}
with sync_playwright() as p:
 b=p.chromium.connect_over_cdp(CDP);c=b.new_context(viewport={'width':1100,'height':900});c.add_cookies([{'name':k,'value':v,'url':BASE} for k,v in COOKIES.items()]);page=c.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
 # Observe Worker data without adding debug APIs to the production implementation.
 page.add_init_script('''const OriginalWorker=Worker;window.Worker=class extends OriginalWorker {constructor(...args){super(...args);this.addEventListener('message',e=>{if(e.data.type==='scene')window.__testScene=e.data.scene;if(e.data.type==='background')window.__backgroundDone=Date.now();});}};''')
 def load(url=''):
  page.goto(BASE+'/mapa-estelar.php'+url);page.wait_for_function("document.querySelector('.star-map').dataset.drawn==='true'")
 def state():return page.evaluate("({...JSON.parse(localStorage.getItem('al.star-map.visual.v1')),...JSON.parse(sessionStorage.getItem('al.star-map.screen.v1'))})")
 def ready():page.wait_for_function("document.querySelector('.star-map-stage').getAttribute('aria-busy')==='false'")
 def options():
  if page.locator('#map-options').is_hidden():page.locator('[data-options]').click()
 def locate(q):
  options();page.locator('[data-locate]').click();page.locator('[data-search]').fill(q);page.wait_for_timeout(400)
 # Canonical event seconds preserved; token consumed only once.
 url='?event_time=2026-11-11T04%3A37%3A27Z&event_id=example&return=%2Feventos.php'
 load(url);assert state()['live'] is False and state()['selected']=={'type':'body','id':'Moon','located':True}
 assert page.locator('[data-map-back]').get_attribute('href')=='/eventos.php'
 page.locator('[data-step="H"][data-direction="1"]').click();ready();t=state()['t'];page.reload();ready();assert state()['t']==t
 # Manual picker changes only after apply and has no independent zone.
 box=page.locator('[data-step="now"]').bounding_box();page.mouse.move(box['x']+box['width']/2,box['y']+box['height']/2);page.mouse.down();page.wait_for_timeout(470);page.mouse.up();assert page.locator('[data-date-dialog]').is_visible()
 page.locator('[data-date]').fill('2026-11-10');page.locator('[data-clock]').fill('03:00');page.locator('[data-date-form] [type="submit"]').click();ready();assert state()['t']==1794290400000
 # Orion framing is independent of magnitude.
 options();page.locator('[data-tab="display"]').click();page.locator('[data-magnitude]').fill('-1.5');locate('ORIÓN');page.locator('[data-results] button').filter(has_text='Orion').first.click();ready();assert state()['layers']&32
 assert page.locator('[data-selection-title]').inner_text()=='Orion';assert 'Sobre el horizonte' in page.locator('[data-selection-description]').inner_text()
 # Every Orion anchor fits circular viewport; geometry remains independent of point filter.
 geom=page.evaluate('''()=>{const C=StarMapCore,s=({...JSON.parse(localStorage.getItem('al.star-map.visual.v1')),...JSON.parse(sessionStorage.getItem('al.star-map.screen.v1'))}),f=__testScene.constellations.find(f=>f.id==='Ori'),r=document.querySelector('canvas').getBoundingClientRect(),radius=Math.min(r.width,r.height)/2-28;return {h:f.vectors.map(v=>v[2]),points:f.vectors.map(v=>{const p=C.disk(v);return [r.width/2+radius*(p[0]*s.circle.z+s.circle.p[0]),r.height/2+radius*(p[1]*s.circle.z+s.circle.p[1])];}),w:r.width,hgt:r.height};}''')
 assert all(h>=0 for h in geom['h']);assert all(0<=x<=geom['w'] and 0<=y<=geom['hgt'] for x,y in geom['points'])
 # Switch, gesture, focal zoom, reset; selection and instant are preserved.
 page.locator('[data-view="directional"]').click();before=state();canvas=page.locator('canvas');box=canvas.bounding_box();page.mouse.move(box['x']+box['width']/2,box['y']+box['height']/2);page.mouse.down();page.mouse.move(box['x']+box['width']/2+60,box['y']+box['height']/2+40,steps=4);page.mouse.up();assert state()['direction']!=before['direction'] and state()['t']==before['t'];page.mouse.wheel(0,-180);page.wait_for_timeout(100);assert state()['direction']['f']<before['direction']['f'];page.locator('[data-reset]').click();assert state()['direction']=={'a':0,'h':30,'f':60}
 page.locator('[data-view="circular"]').click();page.locator('[data-reset]').click();assert state()['circle']=={'z':1,'p':[0,0]}
 # Real multi-touch dispatch: pinch changes zoom without browser page zoom.
 box=page.locator('canvas').bounding_box();cx=box['x']+box['width']/2;cy=box['y']+box['height']/2
 cdp=c.new_cdp_session(page)
 def touch(kind,distance):
  cdp.send('Input.dispatchTouchEvent',{'type':kind,'touchPoints':[] if kind=='touchEnd' else [{'x':cx-distance,'y':cy,'id':1},{'x':cx+distance,'y':cy,'id':2}]})
 touch('touchStart',30);touch('touchMove',60);page.wait_for_timeout(80);touch('touchEnd',0)
 assert 1.95<state()['circle']['z']<2.05,state()['circle']
 assert max(abs(x) for x in state()['circle']['p'])<1e-8,state()['circle']
 page.locator('[data-reset]').click()
 page.locator('[data-view="directional"]').click();page.locator('[data-reset]').click()
 before=state()['direction'];box=page.locator('canvas').bounding_box();cx=box['x']+box['width']/2;cy=box['y']+box['height']/2
 touch('touchStart',30);touch('touchMove',60);page.wait_for_timeout(80);touch('touchEnd',0)
 after=state()['direction'];assert abs(after['a']-before['a'])<1e-8 and abs(after['h']-before['h'])<1e-8,(before,after)
 assert after['f']<before['f']
 page.locator('[data-view="circular"]').click();page.locator('[data-reset]').click()
 # Select a real allowed body directly from its rendered position. Bodies beat stars.
 options();page.locator('[data-tab="display"]').click();page.locator('[data-magnitude-default]').click();page.locator('[data-options]').click()
 target=page.evaluate('''()=>{const e=document.querySelector('canvas'),r=e.getBoundingClientRect(),radius=Math.min(r.width,r.height)/2-28,o=__testScene.objects.find(o=>o.v[2]>.01&&!['Uranus','Neptune'].includes(o.id)),p=StarMapCore.disk(o.v);return {id:o.id,x:r.x+r.width/2+radius*p[0],y:r.y+r.height/2+radius*p[1]};}''')
 page.mouse.click(target['x'],target['y']);assert state()['selected']['type']=='body' and state()['selected']['id']==target['id']
 # No network required for scene changes after resources loaded (excluding delayed texture).
 c.set_offline(True);page.locator('[data-step="m"][data-direction="1"]').click();ready();assert state()['t']==1794290460000;c.set_offline(False)
 # Catalog corruption fails explicitly, retry restores; this does not become an empty sky.
 page.route('**/stars-v1.json*',lambda route:route.fulfill(status=200,body='{}',content_type='application/json'))
 page.reload();page.wait_for_function("document.querySelector('[data-map-status]').textContent.includes('No se pudo abrir el catálogo')")
 assert page.locator('[data-map-status] button').inner_text()=='Reintentar'
 page.unroute('**/stars-v1.json*');page.locator('[data-map-status] button').click();ready();assert page.locator('[data-map-status]').is_hidden()
 # Reload the Worker with texture disabled so its first load can be tested.
 options();page.locator('[data-tab="display"]').click();page.locator('[data-milky-way]').uncheck();page.reload();ready()
 # Texture failure is local to the optional layer; retry recovers and clears the error.
 page.route('**/milky-way-diffuse-v1.webp*',lambda route:route.fulfill(status=503,body=''))
 options();page.locator('[data-tab="display"]').click();page.locator('[data-milky-way]').check();page.wait_for_function("document.querySelector('.star-map-layer-error').textContent.includes('Vía Láctea')")
 assert page.locator('.star-map').get_attribute('data-drawn')=='true'
 page.unroute('**/milky-way-diffuse-v1.webp*');page.locator('.star-map-layer-error button').click();page.wait_for_function("document.querySelector('.star-map-layer-error').hidden")
 # No scene update occurs from graphical-only controls.
 t=page.locator('.star-map').get_attribute('data-scene-instant');options();page.locator('[data-intensity]').fill('0.9');assert page.locator('.star-map').get_attribute('data-scene-instant')==t
 # Unavailable constellation geometry must not block the stellar catalog.
 page.route('**/constellations-modern-v1.json*',lambda route:route.fulfill(status=503,body=''))
 page.reload();ready();assert page.locator('.star-map').get_attribute('data-figures')=='0'
 assert 'constelaciones' in page.locator('.star-map-layer-error').inner_text()
 assert page.locator('.star-map').get_attribute('data-points')=='8387'
 page.unroute('**/constellations-modern-v1.json*');page.locator('.star-map-layer-error button').click();ready()
 assert page.locator('.star-map').get_attribute('data-figures')=='88' and page.locator('.star-map-layer-error').is_hidden()
 assert not errors,errors
 print('Event token/canonical time, picker, Orion, gestures, body picking, offline interaction, catalog/figures/texture retries and two-view multi-touch: OK')
 c.close();b.close()
