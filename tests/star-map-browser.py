"""Map equivalence and interaction QA. Never captures or writes screenshots.
Run with Playwright and an existing local Chromium CDP endpoint.
BASE_URL defaults to Docker PHP; tests never write shared DB or infrastructure.
"""
import json,math,os
from pathlib import Path
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1]
BASE=os.environ.get('BASE_URL','http://127.0.0.1:18080')
CDP=os.environ.get('CHROMIUM_CDP','http://127.0.0.1:19223')
with sync_playwright() as p:
 browser=p.chromium.connect_over_cdp(CDP)
 context=browser.new_context()
 page=context.new_page()
 page.goto(BASE+'/mapa-estelar.php')
 page.add_script_tag(path=str(ROOT/'assets/js/star-map-core.js'))
 page.add_script_tag(path=str(ROOT/'assets/js/star-map-time.js'))
 page.add_script_tag(path=str(ROOT/'assets/vendor/astronomy-engine/astronomy-2.1.19.min.js'))
 math_result=page.evaluate('''async()=>{
 const C=StarMapCore,T=StarMapTime,A=Astronomy;let count=0;
 const ok=(b,m)=>{count++;if(!b)throw Error(m);},near=(a,b,t=1e-10)=>ok(Math.abs(a-b)<t,`${a} != ${b}`);
 [[0,[0,-1]],[90,[-1,0]],[180,[0,1]],[270,[1,0]]].forEach(([a,p])=>C.disk(C.ray(a,0)).forEach((v,i)=>near(v,p[i])));
 C.disk(C.ray(5,90)).forEach(v=>near(v,0));near(C.disk(C.ray(0,45))[1],-.5);
 let z=C.zoom({z:1,p:[0,0]},[.25,-.3],3);near(z.z,3);near(z.p[0],-.5);near(z.p[1],.6);ok(JSON.stringify(C.zoom(z,[0,0],.01))===JSON.stringify({z:1,p:[0,0]}),'zoom reset');
 const camera=C.camera({a:0,h:30,f:60},.5);C.project(C.ray(0,30),camera).forEach(x=>near(x,0));near(C.project(C.ray(0,60),camera)[1],-1);ok(C.project(C.ray(1,30),camera)[0]>0,'east right');ok(C.project(C.ray(0,31),camera)[1]<0,'up');ok(C.project(C.ray(180,-30),camera)===null,'back');
 for(let a=0;a<360;a+=13)for(let h=0;h<=90;h+=7){const v=C.ray(a,h),disk=C.disk(v),inverse=C.diskRay(disk);inverse.forEach((x,i)=>near(x,v[i],1e-12));const q=C.project(v,camera);if(q)C.inverse(q,camera).forEach((x,i)=>near(x,v[i],1e-12));}
 let arc=C.arc(C.ray(0,20),C.ray(0,-20));near(arc.at(-1)[2],0);near(arc.at(-1)[1],1);ok(!C.arc(C.ray(0,-10),C.ray(0,-30)).length,'hidden arc');arc=C.arc(C.ray(0,45),C.ray(180,45));ok(arc.some(v=>v[2]>.99999),'zenith arc');for(let i=1;i<arc.length;i++)ok(Math.acos(C.clamp(C.dot(arc[i],arc[i-1]),-1,1))/C.D<=.500001,'arc resolution');
 for(const f of [0,.01,.25,.5,.75,.99,1])for(const theta of [0,1.3,-2.7]){const p=C.lunarPolygon(f,theta);let area=0;for(let i=0;i<p.length;i++){const a=p[i],b=p[(i+1)%p.length];area+=a[0]*b[1]-a[1]*b[0];}near(Math.abs(area)/2/Math.PI,f,.002);}
 const catalogBytes=await (await fetch('''+json.dumps(BASE+'/assets/data/star-map/stars-v1.json')+''')).arrayBuffer();
 ok(C.sha256(catalogBytes)==='55d35fa3166131d979f733d4942f5715464502192f641fcb0729b4a691c14400','SHA HTTP fallback');
 ok(C.sha256(new TextEncoder().encode('abc'))==='ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad','SHA standard vector');
 const stars=JSON.parse(new TextDecoder().decode(catalogBytes)).stars;
 ok(stars.length===8406,'identities');const points=stars.filter(s=>s.ordinary);ok(points.length===8387,'points');
 const sites=[[-34.6,-58.4],[51.48,0],[35.68,139.65],[90,0],[-90,0]],counts=[];
 for(const [lat,lon] of sites)for(const date of ['2026-11-08T03:00:00Z','2026-06-21T18:00:00Z']){const time=A.MakeTime(new Date(date)),frame=C.frame(A.SiderealTime(time)*15,lat,lon);counts.push(points.filter(s=>frame(s.ra,s.dec)[2]>=0).length);}
 ok(JSON.stringify(counts)===JSON.stringify([4403,4337,4173,3989,4006,4013,4072,4072,4315,4315]),'horizon counts '+counts);
 for(const [lat,lon] of sites)for(const date of ['2026-11-08T03:00:00Z','2026-06-21T18:00:00Z','2000-01-01T12:00:00Z']){const t=A.MakeTime(new Date(date)),obs=new A.Observer(lat,lon,0),fr=C.frame(A.SiderealTime(t)*15,lat,lon);for(const body of ['Sun','Moon','Mercury','Venus','Mars','Jupiter','Saturn','Uranus','Neptune']){const eq=A.Equator(body,t,obs,true,true),h=A.Horizon(t,obs,eq.ra,eq.dec),v=fr(eq.ra*15,eq.dec),hp=C.horizontal(v);near(hp.h,h.altitude,1e-8);if(Math.abs(hp.h)<89.99)near(Math.min(C.wrap(hp.a-h.azimuth),C.wrap(h.azimuth-hp.a)),0,1e-8);ok(eq.dist>0&&Number.isFinite(A.Illumination(body,t).mag),'body photometry/distance');}const rotation=A.Rotation_ECT_EQD(t);for(const lon of [0,90,270]){const eq=A.EquatorFromVector(A.RotateVector(rotation,A.VectorFromSphere(new A.Spherical(0,lon,1),t)));near(eq.dec,lon===0?0:lon===90?23.44:-23.44,.02);}}
 const frame=C.frame(A.SiderealTime(new Date('2026-11-09T03:00Z'))*15,-34.6,-58.4);
 for(const [id,h,a] of [[35310,28.632110,91.231558],[35158,43.860698,132.631250],[34930,24.072298,61.332906],[33409,-33.865198,.047101]]){const s=stars.find(s=>s.id===id),p=C.horizontal(frame(s.ra,s.dec));near(p.h,h,.01);near(p.a,a,.02);}
 // A fixed-frame inverse must preserve texture registration exactly.
 const axes=[frame(0,0),frame(90,0),frame(0,90)];for(let ra=0;ra<=360;ra+=7)for(let dec=-90;dec<=90;dec+=9){const v=frame(ra,dec),eq=axes.map(a=>C.dot(v,a)),p=C.uv(eq),direct=C.uv([Math.cos(dec*C.D)*Math.cos(ra*C.D),Math.cos(dec*C.D)*Math.sin(ra*C.D),Math.sin(dec*C.D)]);p.forEach(x=>ok(Number.isFinite(x)&&x>=0&&x<=1,'finite UV'));p.forEach((x,i)=>near(x,direct[i],1e-6));}
 const registration=await (await fetch('''+json.dumps(BASE+'/assets/data/star-map/milky-way-registration-v1.json')+''')).json();let reserved=[];
 for(const r of registration.references){const eq=[Math.cos(r.dec*C.D)*Math.cos(r.ra*C.D),Math.cos(r.dec*C.D)*Math.sin(r.ra*C.D),Math.sin(r.dec*C.D)],uv=C.uv(eq),lat1=Math.PI/2-Math.PI*uv[1],lat2=Math.PI/2-Math.PI*r.y/3000,lon1=Math.PI-2*Math.PI*uv[0],lon2=Math.PI-2*Math.PI*r.x/6000;const error=Math.acos(C.clamp(Math.sin(lat1)*Math.sin(lat2)+Math.cos(lat1)*Math.cos(lat2)*Math.cos(lon1-lon2),-1,1))/C.D;near(error,r.errorDegrees,1e-7);if(r.role==='held-out'){ok(error<.35,'held-out registration');reserved.push(error);}}
 ok(reserved.length===28,'reserved references');near(Math.sqrt(reserved.reduce((s,x)=>s+x*x,0)/reserved.length),.14024591027125435,1e-7);
 const s=C.ray(90,-4),l=C.ray(180,-30),v=C.ray(90,10),anti=C.ray(270,10);ok(C.background(v,s,l,0).Y>C.background(anti,s,l,0).Y,'twilight direction');const day=C.background(v,C.ray(90,40),l,0),night=C.background(v,C.ray(90,-30),l,0);ok(day.Y>100*night.Y,'day contrast');near(1-C.smooth(day.limit-.7,day.limit+.7,3),0);ok(1-C.smooth(night.limit-.7,night.limit+.7,5)>.9,'night stars');
 for(let h=-20;h<30;h+=.5)ok(Math.abs(C.background(v,C.ray(90,h),l,0).Y-C.background(v,C.ray(90,h+.00001),l,0).Y)<1e-5,'continuous sky');
 [18,20,21.6,22].forEach((s,i)=>near(C.sqm(s),[3.9680555741943446,5.4942081460882894,6.4348269959105515,6.5][i]));
 ok(C.filter(points,-1.5,null).length===0,'magnitude no rounding');const proxima=stars.find(s=>s.id===49473);near(proxima.m,11.01);ok(!proxima.ordinary,'special');const fixture=[{id:1,m:-1.46},{id:2,m:3.2},{id:3,m:6}],filtered=C.filter(fixture,3.2,fixture[2]);ok(filtered.length===3&&filtered[0]===fixture[0],'filter immutable and pin');
 const entries=stars.map(s=>({type:'star',key:'s'+s.id,title:s.title,id:s.id,terms:[...s.aliases,s.title].map(C.normalize)}));for(const q of ['Sirius','sir','HIP32349','HD-48915','HR 2491','SAO151881','FK5 257','Alpha Canis','9 Canis'])ok(C.search(entries,q).some(s=>s.id===35310),'Sirius '+q);
 const utc='UTC',ny='America/New_York',apia='Pacific/Apia',dt=s=>Date.parse(s),iso=t=>new Date(t).toISOString();
 ok(iso(T.step(dt('2026-12-31T23:59:27.123Z'),utc,'m',1))==='2027-01-01T00:00:27.123Z','seconds retained');
 ok(iso(T.step(dt('2024-01-31T14:23Z'),utc,'M',1))==='2024-02-29T14:23:00.000Z','leap');ok(iso(T.step(dt('2025-01-31T14:23Z'),utc,'M',1))==='2025-02-28T14:23:00.000Z','clamp month');
 let t=dt('2026-03-07T17:15Z');near((T.step(t,ny,'D',1)-t)/3600000,23);t=dt('2026-10-31T16:15Z');near((T.step(t,ny,'D',1)-t)/3600000,25);
 ok(iso(T.step(dt('2026-11-01T05:30Z'),ny,'H',1))==='2026-11-01T06:30:00.000Z','overlap elapsed');
 ok(iso(T.step(dt('2026-03-07T07:30Z'),ny,'D',1))==='2026-03-08T07:30:00.000Z','gap shift');ok(T.manual('2026-03-08','02:30',ny).error,'gap manual');ok(T.manual('2026-11-01','01:30',ny).error,'overlap manual');ok(T.manual('2011-12-30','12:00',apia).error,'skipped date');
 const ap=T.manual('2011-12-29','12:00',apia).instant;ok(T.parts(T.step(ap,apia,'D',1),apia).d===31,'Apia step');ok(T.step(dt('1900-01-02T00:00Z'),utc,'m',-1)===null,'lower bound');ok(T.step(dt('2100-12-30T23:59Z'),utc,'m',1)===null,'upper bound');
 return {assertions:count,horizonCounts:counts};
}''')
 print('Math/catalog/time:',math_result)
 context.close()
 context=browser.new_context(viewport={'width':1280,'height':900},has_touch=True)
 context.add_cookies([{'name':k,'value':v,'url':BASE} for k,v in {'astro_latitude':'-34.6','astro_longitude':'-58.4','astro_elevation':'0','astro_timezone':'America/Argentina/Buenos_Aires','astro_location_mode':'manual','astro_location_name':'Buenos Aires','astro_location_confirmed':'1'}.items()])
 page=context.new_page();errors=[];requests=[]
 page.on('pageerror',lambda error:errors.append(str(error)));page.on('request',lambda r:requests.append(r.url))
 page.goto(BASE+'/mapa-estelar.php?debug_now=2026-11-09T03:00:00Z')
 page.wait_for_function("document.querySelector('.star-map').dataset.drawn==='true'")
 assert page.locator('.star-map').get_attribute('data-points')=='8387'
 assert page.locator('[data-milky-way]').is_checked(),'new default enables the texture'
 # The texture is still requested only when enabled; the fresh default now enables it.
 def options():
  if page.locator('#map-options').is_hidden():page.locator('[data-options]').click()
 def locate(q):
  options();page.locator('[data-locate]').click();page.locator('[data-search]').fill(q)
  page.wait_for_timeout(200)
 def state():return page.evaluate("({...JSON.parse(localStorage.getItem('al.star-map.visual.v1')),...JSON.parse(sessionStorage.getItem('al.star-map.screen.v1'))})")
 def change(unit,sign):
  old=page.locator('.star-map').get_attribute('data-scene-instant')
  page.locator(f'[data-step="{unit}"][data-direction="{sign}"]').click()
  page.wait_for_function('(old)=>document.querySelector(".star-map").dataset.sceneInstant!==old',arg=old)
 # Live simulated clock, then fixed elapsed hour.
 assert state()['live'] is True
 change('H',1);assert state()['live'] is False and state()['t']==1794196800000
 # Short click and hold do not double-step. Long press Ahora opens selector only.
 t=state()['t'];b=page.locator('[data-step="now"]');box=b.bounding_box();page.mouse.move(box['x']+box['width']/2,box['y']+box['height']/2);page.mouse.down();page.wait_for_timeout(500);page.mouse.up()
 assert page.locator('[data-date-dialog]').is_visible() and state()['t']==t
 page.locator('[data-date-dialog] [data-close-dialog]').click()
 b=page.locator('[data-step="m"][data-direction="1"]');box=b.bounding_box();page.mouse.move(box['x']+box['width']/2,box['y']+box['height']/2);page.mouse.down();page.wait_for_timeout(510);page.mouse.up();page.wait_for_timeout(150);assert state()['t']==t+60000
 # Reset live (simulated fixed) then locate Polaris below the horizon.
 page.locator('[data-step="now"]').click();page.wait_for_timeout(150)
 locate('Polaris');page.locator('[data-results] button').filter(has_text='Polaris').first.click();assert 'Bajo el horizonte' in page.locator('[data-selection-description]').inner_text();assert state()['circle']['z']>=2
 page.locator('[data-view="directional"]').click();assert state()['direction']['h']<1e-8
 # Search pin: special dim star retains original V.
 locate('Proxima Centauri');page.locator('[data-results] button').first.click();assert '11,01' in page.locator('[data-selection-description]').inner_text()
 # Magnitude persists, reset and mode independence.
 options();page.locator('[data-tab="display"]').click();page.locator('[data-magnitude]').fill('3.2');assert page.locator('[data-magnitude-status]').inner_text()=='Ajuste manual'
 page.locator('[data-instruments="true"]').click();page.locator('[data-locate]').click();page.wait_for_timeout(150);assert page.locator('[data-results] button').count()==9
 page.locator('[data-search-dialog] [data-close-dialog]').click()
 # Enable every layer and the registered texture.
 options();page.locator('[data-tab="references"]').click()
 for box in page.locator('[data-layer]').all():box.check()
 page.wait_for_function("document.querySelector('.star-map-stage').getAttribute('aria-busy')==='false'")
 page.locator('[data-tab="display"]').click();page.locator('[data-milky-way]').check();page.locator('[data-background="realistic"]').click();page.wait_for_timeout(1500)
 assert any('milky-way-nasa-' in url for url in requests)
 assert page.locator('.star-map-layer-error').is_hidden()
 # Restore correctly through navigation/reload.
 before=state();page.reload();page.wait_for_function("document.querySelector('.star-map').dataset.drawn==='true'")
 after=state();assert before==after,(before,after)
 assert page.locator('[data-magnitude]').input_value()=='3.2'
 # Options remain overlays; nine buttons stay on one line and Ahora centered.
 for width,height in [(1280,900),(800,600),(390,844),(328,568),(844,390)]:
  page.set_viewport_size({'width':width,'height':height});page.wait_for_timeout(150)
  layout=page.evaluate('''()=>{const main=document.querySelector('.star-map'),bar=main.querySelector('[data-time-bar]'),buttons=[...bar.querySelectorAll('[data-step]')].map(e=>e.getBoundingClientRect().toJSON()),r=bar.getBoundingClientRect(),canvas=main.querySelector('canvas').getBoundingClientRect();return {width:document.documentElement.scrollWidth,buttons,center:r.x+r.width/2,canvas:canvas.toJSON()};}''')
  assert layout['width']<=width,(width,layout)
  assert max(b['y'] for b in layout['buttons'])-min(b['y'] for b in layout['buttons'])<1
  now=layout['buttons'][4];assert abs(now['x']+now['width']/2-layout['center'])<1
  assert layout['canvas']['width']>0 and layout['canvas']['height']>=220
  print('Viewport checked',width,height)
 # Gesture and keyboard camera controls.
 page.set_viewport_size({'width':1280,'height':900});page.locator('canvas').focus();before=state()['direction'];page.keyboard.press('ArrowRight');assert state()['direction']!=before
 # Fullscreen uses browser native request + CSS fallback, leaves via history.
 page.locator('[data-fullscreen]').click();page.wait_for_timeout(200);assert page.locator('body').evaluate("e=>e.classList.contains('star-map-immersive')")
 page.locator('[data-fullscreen]').click();page.wait_for_timeout(200);assert not page.locator('body').evaluate("e=>e.classList.contains('star-map-immersive')")
 assert not errors,errors
 print('Browser interactions: OK; no JS errors; no screenshots.')
 context.close();browser.close()
