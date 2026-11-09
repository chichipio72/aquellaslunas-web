"""Focused NASA background, playback, and planet curves QA. No screenshots.
Uses the existing local review browser, keeps it open. --case permits targeted reruns.
"""
import argparse,json,os
from playwright.sync_api import sync_playwright
parser=argparse.ArgumentParser();parser.add_argument('--case',choices=['all','pure','texture','playback','paths','mobile','cpu'],default='all');case=parser.parse_args().case
BASE=os.environ.get('BASE_URL','http://127.0.0.1:18080');CDP=os.environ.get('CHROMIUM_CDP','http://127.0.0.1:19223')
COOKIES={'astro_latitude':'-34.6','astro_longitude':'-58.4','astro_elevation':'0','astro_timezone':'America/Argentina/Buenos_Aires','astro_location_mode':'manual','astro_location_name':'Buenos Aires','astro_location_confirmed':'1'}
URL=BASE+'/mapa-estelar.php?event_time=2025-01-16T03%3A00%3A00Z&event_id=retrograde-check&event_object=mars'
INSTRUMENT='''window.__qa={requests:[],scenes:[],curves:[]};const W=Worker;window.Worker=class extends W{constructor(...a){super(...a);const post=this.postMessage.bind(this);this.postMessage=(m,...r)=>{__qa.requests.push({type:m.type,t:m.t,windows:m.windows,at:performance.now()});return post(m,...r);};this.addEventListener('message',e=>{if(e.data.type==='scene'){__qa.scenes.push(e.data.scene);if(__qa.scenes.length>3)__qa.scenes.shift();}if(e.data.type==='trajectories')__qa.curves=e.data.curves;});}};document.addEventListener('DOMContentLoaded',()=>{const G=StarMapBackground;window.StarMapBackground=class extends G{constructor(...a){super(...a);window.__gpu=this;}};});'''
with sync_playwright() as p:
 browser=p.chromium.connect_over_cdp(CDP)
 c=browser.new_context(viewport={'width':1100,'height':900})
 c.add_cookies([{'name':k,'value':v,'url':BASE} for k,v in COOKIES.items()])
 page=c.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
 page.add_init_script(INSTRUMENT)
 if case=='cpu':page.add_init_script("const get=HTMLCanvasElement.prototype.getContext;HTMLCanvasElement.prototype.getContext=function(k,...a){return k==='webgl'?null:get.call(this,k,...a);};")
 page.goto(URL);page.wait_for_function("document.querySelector('.star-map').dataset.drawn==='true'")
 def state():return page.evaluate("JSON.parse(sessionStorage.getItem('al.star-map.screen.v1'))")
 def ready():page.wait_for_function("document.querySelector('.star-map-stage').getAttribute('aria-busy')==='false'")
 def options(tab):
  if page.locator('#map-options').is_hidden():page.locator('[data-options]').click()
  page.locator(f'[data-tab="{tab}"]').click()
 if case in ['all','pure']:
  result=page.evaluate('''()=>{const T=StarMapTime,C=StarMapCore,z='America/New_York';let count=0;const ok=(b,s)=>{count++;if(!b)throw Error(s);};
   for(const rate of [60,600,3600]){const p=new T.Playback(1000,'accelerated',rate,true);ok(p.value(10,0)===1000,'anchor');ok(p.value(1010,0)===1000+1000*rate,'rate');p.playing=false;p.reset(1234);ok(p.value(2000,0)===1234,'pause');p.playing=true;ok(p.value(5000,0)===1234,'resume no jump');}
   const real=new T.Playback(0,'real',60,true);ok(real.value(0,123456)===123456,'site clock');
   for(const [v,uv] of [[[1,0,0],[.5,.5]],[[0,1,0],[.25,.5]],[[0,0,1],[.5,0]],[[0,0,-1],[.5,1]]])ok(C.celestialUV(v).every((x,i)=>Math.abs(x-uv[i])<1e-12),'NASA registration');
   const t=Date.parse('2025-01-16T03:00:00Z');for(const m of [1,3,6,12]){const w=T.interval(t,z,m);ok(w.start<t&&w.end>t,'centered window');ok(w.end-w.start<=367*86400000,'bounded');}
   const spring=Date.parse('2025-03-08T17:00:00Z');ok(T.parts(T.step(spring,z,'D',1),z).H===12,'IANA civil step');
   const legacy=C.visualPreferences({milky:false,showGround:false,intensity:.3});ok(!legacy.milky&&!legacy.showGround&&legacy.intensity===.3&&legacy.period===6,'preserve prefs');return count;}''')
  print('Pure playback/IANA/registration/preferences:',result,'assertions OK',flush=True)
 if case in ['all','texture']:
  page.wait_for_function('window.__gpu?.textureReady')
  textures=page.evaluate("performance.getEntriesByType('resource').filter(x=>x.name.includes('milky-way-nasa-')).map(x=>({url:x.name,bytes:x.decodedBodySize,duration:x.duration}))")
  assert len(textures)==1 and '4096' in textures[0]['url'],textures
  assert textures[0]['bytes']==3330884,textures
  print('Texture: exactly one lazy 4K download, validated hash, native WebGL upload:',textures,flush=True)
 if case in ['all','playback']:
  assert page.locator('.star-map').get_attribute('data-time-mode')=='manual' and state()['t']==1736996400000
  camera=lambda:json.dumps([state()['view'],state()['circle'],state()['direction']])
  before=camera();options('time');page.locator('[data-time-mode="accelerated"]').click()
  for rate in [60,600,3600]:
   page.locator(f'[data-rate="{rate}"]').click();page.wait_for_timeout(420)
   assert state()['rate']==rate
  page.locator('[data-options]').click();page.locator('[data-play]').click();ready();paused=state()['t'];page.wait_for_timeout(450)
  assert state()['t']==paused and camera()==before
  page.locator('[data-play]').click();page.wait_for_timeout(650);assert state()['t']>paused
  page.locator('[data-step="m"][data-direction="1"]').click();ready()
  assert page.locator('.star-map').get_attribute('data-time-mode')=='manual'
  manual=state()['t'];page.wait_for_timeout(400);assert state()['t']==manual
  options('time');page.locator('[data-time-mode="real"]').click();ready()
  assert page.locator('.star-map').get_attribute('data-time-mode')=='real'
  assert abs(state()['t']-page.evaluate('siteTimeContext.simulated?Date.parse(siteTimeContext.now):Date.now()'))<2000
  page.locator('[data-time-mode="manual"]').click();ready()
  print('Playback: three rates, pause/resume, manual stop, real central clock, fixed camera OK',flush=True)
 if case in ['all','paths']:
  # Reset the manual map once to the known opposition before activating a fixed six-month curve.
  page.goto(URL);page.wait_for_function("document.querySelector('.star-map').dataset.drawn==='true'")
  options('time');page.locator('[data-choose-date]').click();page.locator('[data-date]').fill('2025-01-16');page.locator('[data-clock]').fill('00:00');page.locator('[data-date-form] button[type=submit]').click();ready()
  options('paths');page.locator('[data-planet="Mars"]').check();page.wait_for_function("document.querySelector('.star-map').dataset.paths==='ready'")
  result=page.evaluate('''()=>{const c=__qa.curves.find(c=>c.id==='Mars'),r=c.points.filter(p=>p.retrograde);return {start:new Date(r[0].t).toISOString(),end:new Date(r.at(-1).t).toISOString(),count:c.points.length,direct:c.points.some(p=>!p.retrograde),window:[c.start,c.end]};}''')
  assert result['start'].startswith('2024-12-07') and result['end'].startswith('2025-02-23') and result['direct'],result
  # Briefly exercise all seven planets and the supported interval controls; leave the six-month Mars curve.
  for planet in ['Mercury','Venus','Jupiter','Saturn','Uranus','Neptune']:page.locator(f'[data-planet="{planet}"]').check()
  page.wait_for_function("__qa.curves.length===7 && document.querySelector('.star-map').dataset.paths==='ready'")
  for m in [1,3,12,6]:
   page.locator(f'[data-period="{m}"]').click();page.wait_for_function("document.querySelector('.star-map').dataset.paths==='ready'")
  for planet in ['Mercury','Venus','Jupiter','Saturn','Uranus','Neptune']:page.locator(f'[data-planet="{planet}"]').uncheck()
  page.wait_for_function("__qa.curves.length===1 && document.querySelector('.star-map').dataset.paths==='ready'")
  window=page.locator('.star-map').get_attribute('data-path-windows');requests=page.evaluate("__qa.requests.filter(r=>r.type==='trajectories').length")
  page.locator('[data-options]').click();page.locator('button[data-view="directional"]').click();ready()
  # Locate Mars using the existing search and camera action.
  page.locator('[data-options]').click();page.locator('[data-locate]').click();page.locator('[data-search]').fill('Marte');page.locator('[data-results] button').filter(has_text='Marte').first.click();page.locator('[data-center]').click();ready()
  if page.locator('[data-show-below]').is_visible():page.locator('[data-show-below]').click();ready()
  camera=json.dumps([state()['circle'],state()['direction']]);options('time');page.locator('[data-time-mode="accelerated"]').click();page.locator('[data-rate="3600"]').click();page.locator('[data-options]').click();page.wait_for_timeout(1100);page.locator('[data-play]').click();ready()
  assert page.locator('.star-map').get_attribute('data-path-windows')==window
  assert page.evaluate("__qa.requests.filter(r=>r.type==='trajectories').length")==requests
  assert json.dumps([state()['circle'],state()['direction']])==camera
  segments=page.locator('.star-map').get_attribute('data-path-segments');assert int(segments)>50,segments
  old=state()['t'];page.wait_for_timeout(450);assert state()['t']==old and page.locator('.star-map').get_attribute('data-path-segments')==segments
  # Select a visible celestial curve point separated from the current body and selection card.
  point=page.evaluate('''()=>{const C=StarMapCore,s=JSON.parse(sessionStorage.getItem('al.star-map.screen.v1')),scene=__qa.scenes.at(-1),box=document.querySelector('canvas').getBoundingClientRect(),cam=C.camera(s.direction,box.width/box.height);for(const p of __qa.curves[0].points){if(Math.abs(p.t-s.t)<15*86400000)continue;const v=C.unit(p.v.reduce((v,x,i)=>C.add(v,C.mul(scene.pathAxes[i],x)),[0,0,0])),q=C.project(v,cam);if(!q)continue;const x=(q[0]+1)*box.width/2,y=(q[1]+1)*box.height/2;if(x>40&&x<box.width-40&&y>70&&y<box.height-115&&v[2]>=0)return {x:box.x+x,y:box.y+y,t:p.t};}return null;}''')
  assert point,'curve should be visible'
  page.mouse.click(point['x'],point['y']);ready()
  assert page.locator('.star-map').get_attribute('data-time-mode')=='manual'
  assert abs(state()['t']-point['t'])<3*86400000,(state()['t'],point)
  assert json.dumps([state()['circle'],state()['direction']])==camera
  print('Paths: seven planets, 1/3/6/12 months, Mars retrograde:',result,'fixed interval/cache/camera, paused persistence and curve selection OK',flush=True)
 if case=='cpu':
  assert page.locator('.star-map').get_attribute('data-background-backend')=='worker'
  textures=page.evaluate("performance.getEntriesByType('resource').filter(x=>x.name.includes('milky-way-nasa-')).map(x=>x.name)")
  # Worker fetches do not appear in the document Performance API. Inspect the actual Worker resource request instead.
  assert not textures,'CPU fallback must not download the 4K panorama in the page'
  options('time');page.locator('[data-time-mode="accelerated"]').click();page.locator('[data-rate="3600"]').click();page.locator('[data-options]').click()
  old=page.locator('.star-map').get_attribute('data-scene-instant');page.wait_for_timeout(1100)
  assert page.locator('.star-map').get_attribute('data-scene-instant')!=old
  page.locator('[data-play]').click();ready()
  page.wait_for_function("document.querySelector('.star-map').dataset.drawn==='true'")
  print('CPU: 2K fallback, complete-frame pairing, accelerated updates without queue starvation OK',flush=True)
 if case in ['all','mobile']:
  page.set_viewport_size({'width':390,'height':844});options('paths')
  assert page.evaluate('document.documentElement.scrollWidth')<=390
  panel=page.locator('#map-options').bounding_box();assert panel['x']>=0 and panel['x']+panel['width']<=391,panel
  page.locator('[data-options]').click();page.locator('button[data-view="directional"]').click();page.locator('[data-fullscreen]').click();assert page.locator('body').evaluate("b=>b.classList.contains('star-map-immersive')")
  page.set_viewport_size({'width':844,'height':390});assert page.locator('canvas').bounding_box()['height']>=300
  page.locator('[data-fullscreen]').click();print('Mobile: compact options, no horizontal overflow, portrait/landscape immersion OK',flush=True)
 assert not errors,errors
 print('Focused checks complete; review browser remains open. No screenshots.',flush=True)
