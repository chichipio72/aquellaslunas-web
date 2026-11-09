"""Focused web-map preference/event/ground checks; no screenshots or broad exploration.
--case selects only an affected case for a corrective rerun. Leaves Chromium running.
"""
import argparse,json,os
from pathlib import Path
from playwright.sync_api import sync_playwright
parser=argparse.ArgumentParser();parser.add_argument('--case',choices=['all','pure','preferences','events','ground','event-below'],default='all');case=parser.parse_args().case
BASE=os.environ.get('BASE_URL','http://127.0.0.1:18080');CDP=os.environ.get('CHROMIUM_CDP','http://127.0.0.1:19223')
COOKIES={'astro_latitude':'-34.6','astro_longitude':'-58.4','astro_elevation':'0','astro_timezone':'America/Argentina/Buenos_Aires','astro_location_mode':'manual','astro_location_name':'Buenos Aires','astro_location_confirmed':'1'}
URL=BASE+'/mapa-estelar.php?debug_now=2026-11-09T03:00:00Z'
with sync_playwright() as p:
 browser=p.chromium.connect_over_cdp(CDP)
 def context():
  c=browser.new_context(viewport={'width':1100,'height':900});c.add_cookies([{'name':k,'value':v,'url':BASE} for k,v in COOKIES.items()]);return c
 def ready(page):page.wait_for_function("document.querySelector('.star-map-stage').getAttribute('aria-busy')==='false' && document.querySelector('.star-map').dataset.drawn==='true'")
 def load(c,url=URL):
  page=c.new_page();page.goto(url);ready(page);return page
 def visual(page):return page.evaluate("JSON.parse(localStorage.getItem('al.star-map.visual.v1'))")
 def state(page):return page.evaluate("JSON.parse(sessionStorage.getItem('al.star-map.screen.v1'))")
 def options(page,tab='display'):
  if page.locator('#map-options').is_hidden():page.locator('[data-options]').click()
  page.locator(f'[data-tab="{tab}"]').click()
 if case in ['all','pure']:
  c=context();page=load(c)
  count=page.evaluate('''()=>{const C=StarMapCore;let n=0;const ok=(b,m)=>{n++;if(!b)throw Error(m);};
   const d=C.visualPreferences(null);ok(d.layers===96&&d.background==='realistic'&&d.milky&&d.intensity===.65&&d.showGround,'defaults');
   const old={layers:0,background:'black',milky:false,intensity:0,instruments:true,t:123};const a=C.visualPreferences(null,old);ok(a.layers===0&&!a.milky&&a.intensity===0&&a.instruments,'legacy not overwritten');ok(!('t' in a),'no time');
   const b=C.visualPreferences({...old,showGround:false},d);ok(!b.showGround&&b.background==='black','stored precedence');
   const v=C.visualPreferences({layers:Infinity,intensity:NaN,milky:'false',background:'bad'});ok(JSON.stringify(v)===JSON.stringify(d),'invalid values');
   const cam=C.camera({a:0,h:-35,f:60},1),point=C.ray(0,-35);ok(C.project(point,cam).every(x=>Math.abs(x)<1e-12),'below camera center');ok(C.skyPolygon(cam).length===0,'ground clips lower viewport');ok(C.skyPolygon(cam,false).length===4,'lower viewport open');
   ok(C.clipSegment(C.ray(0,-40),C.ray(0,-30),cam)===null,'ground clips segment');ok(C.clipSegment(C.ray(0,-40),C.ray(0,-30),cam,false)!==null,'lower segment visible');ok(!C.arc(C.ray(0,-40),C.ray(0,-30)).length,'default arc clipped');ok(C.arc(C.ray(0,-40),C.ray(0,-30),false).length>1,'lower arc retained');return n;}''')
  print('pure:',count,'assertions OK',flush=True);c.close()
 if case in ['all','preferences']:
  c=context();page=load(c);initial=visual(page);assert initial==dict(layers=96,background='realistic',milky=True,intensity=.65,instruments=False,showGround=True,planets=[],period=6)
  options(page);page.locator('[data-background="black"]').click();page.locator('[data-milky-way]').uncheck();page.locator('[data-intensity]').fill('0.8');page.locator('[data-ground]').uncheck();options(page,'references');page.locator('[data-layer="6"]').uncheck();ready(page)
  saved=visual(page);page.close();page=load(c);assert visual(page)==saved and state(page)['t']==1794193200000
  assert not any(k in state(page) for k in ['layers','background','showGround','intensity']),state(page)
  assert state(page)['circle']=={'z':1,'p':[0,0]},'camera not a permanent preference'
  c.close()
  c=context();c.add_init_script('''if(!sessionStorage.getItem('al.star-map.screen.v1'))sessionStorage.setItem('al.star-map.screen.v1',JSON.stringify({t:1794193200000,live:false,view:'circular',layers:0,background:'black',milky:false,intensity:0,instruments:true,circle:{z:3,p:[0,0]},direction:{a:0,h:30,f:60}}));''');page=load(c)
  assert visual(page)==dict(layers=0,background='black',milky=False,intensity=0,instruments=True,showGround=True,planets=[],period=6)
  assert state(page)['circle']['z']==3
  print('preferences: defaults, new session, camera separation and legacy migration OK',flush=True);c.close()
 if case in ['all','events']:
  c=context()
  for kind,object_id in [('conjunction','Moon'),('solar_eclipse','Sun'),('lunar_eclipse','Moon')]:
   page=load(c,BASE+f'/mapa-estelar.php?event_type={kind}&event_time=2026-08-12T17%3A46%3A03Z&event_id={kind}&event_object=venus&return=%2Feclipses.php%3Fyear%3D2026')
   assert state(page)['selected']['id']==object_id and not state(page)['live']
   assert page.locator('[data-map-back]').get_attribute('href')=='/eclipses.php?year=2026'
   assert page.locator('[data-eclipse-note]').is_visible()==(kind!='conjunction')
   page.locator('[data-step="H"][data-direction="1"]').click();ready(page);t=state(page)['t'];page.reload();ready(page);assert state(page)['t']==t,'context applied only once';page.close()
  print('events: conjunction + solar/lunar eclipse targets, canonical seconds, return and consumed token OK',flush=True);c.close()
 if case=='event-below':
  c=context();c.add_init_script('''localStorage.setItem('al.star-map.visual.v1',JSON.stringify({showGround:false}));sessionStorage.setItem('al.star-map.screen.v1',JSON.stringify({version:2,t:1794193200000,live:false,view:'directional',circle:{z:1,p:[0,0]},direction:{a:0,h:30,f:60}}));''')
  page=load(c,BASE+'/mapa-estelar.php?event_type=lunar_eclipse&event_time=2026-03-03T11%3A33%3A00Z&event_id=below')
  assert state(page)['direction']['h']<0 and visual(page)['showGround']==False
  assert 'Bajo el horizonte' in page.locator('[data-selection-description]').inner_text()
  print('event-below: event honors stored ground-off preference and centers the real Moon below horizon',flush=True)
  c.close()
 if case in ['all','ground']:
  c=context();page=load(c);errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
  options(page);page.locator('[data-background="black"]').click();page.locator('[data-milky-way]').uncheck();page.locator('[data-locate]').click();page.locator('[data-search]').fill('Polaris');page.locator('[data-results] button').filter(has_text='Polaris').first.click()
  assert 'Bajo el horizonte' in page.locator('[data-selection-description]').inner_text();t=state(page)['t'];prefs=visual(page)
  page.locator('[data-show-below]').click();ready(page);assert state(page)['view']=='directional' and state(page)['direction']['h']<0
  assert state(page)['t']==t and visual(page)==prefs,'contextual ground must not persist'
  assert page.locator('[data-restore-ground]').is_visible();assert page.locator('[data-show-below]').is_hidden()
  # The selected below-horizon star is actually drawn at the centered projection.
  drawn=page.locator('canvas').evaluate('''c=>{const x=c.width/2,y=c.height/2,d=c.getContext('2d').getImageData(x-18,y-18,36,36).data;return [...d].some((v,i)=>i%4!==3&&v>100);}''');assert drawn
  page.locator('[data-fullscreen]').click();page.wait_for_function("document.body.classList.contains('star-map-immersive')");assert state(page)['direction']['h']<0
  page.locator('[data-fullscreen]').click();page.wait_for_function("!document.body.classList.contains('star-map-immersive')")
  page.locator('[data-restore-ground]').click();ready(page);assert state(page)['direction']['h']>=0 and visual(page)['showGround']
  options(page);page.locator('[data-ground]').uncheck();ready(page)
  page.locator('[data-options]').click();page.locator('canvas').focus();page.keyboard.press('ArrowDown');assert state(page)['direction']['h']<0
  page.locator('[data-view="circular"]').click();ready(page);assert state(page)['view']=='circular' and visual(page)['showGround']==False
  page.set_viewport_size({'width':390,'height':844});assert page.evaluate('document.documentElement.scrollWidth')<=390
  assert not errors,errors
  print('ground: real below-horizon drawing, temporary override, restore, manual preference, camera, circular and immersion OK',flush=True)
  page.goto(URL);ready(page) # Leave a real map page open for manual review.
 print('Focused QA finished; browser remains running. No screenshots.')
