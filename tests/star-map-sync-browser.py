"""Focused camera/background synchronization checks, including a delayed CPU fallback.
No screenshots; keeps the review browser running. --case reruns only a failed backend.
"""
import argparse,json,os
from playwright.sync_api import sync_playwright
parser=argparse.ArgumentParser();parser.add_argument('--case',choices=['all','webgl','worker'],default='all');case=parser.parse_args().case
BASE=os.environ.get('BASE_URL','http://127.0.0.1:18080');CDP=os.environ.get('CHROMIUM_CDP','http://127.0.0.1:19223')
COOKIES={'astro_latitude':'-34.6','astro_longitude':'-58.4','astro_elevation':'0','astro_timezone':'America/Argentina/Buenos_Aires','astro_location_mode':'manual','astro_location_name':'Buenos Aires','astro_location_confirmed':'1'}
INSTRUMENT=r'''(mode)=>{
 const pose=()=>{const s=JSON.parse(sessionStorage.getItem('al.star-map.screen.v1'));return JSON.stringify([s.view,s.circle,s.direction]);};
 window.__sync={mismatch:0,frames:0,inFlight:0,maxInFlight:0,requests:0,poses:new Set()};
 const sync=window.__sync, bitmapPoses=new WeakMap();let paintedPose=null;
 const NativeWorker=Worker;
 window.Worker=class extends NativeWorker{
  constructor(...a){super(...a);const jobs=new Map();const post=this.postMessage.bind(this);
   this.postMessage=(m,...rest)=>{if(m.type==='background'){jobs.set(m.request,JSON.stringify([m.camera.view,m.camera.circle,m.camera.direction]));sync.requests++;sync.inFlight++;sync.maxInFlight=Math.max(sync.maxInFlight,sync.inFlight);}return post(m,...rest);};
   let handler;
   Object.defineProperty(this,'onmessage',{set(fn){handler=fn;},get(){return handler;}});
   this.addEventListener('message',e=>{const m=e.data,dispatch=()=>{if(m.type==='background'){sync.inFlight--;bitmapPoses.set(m.bitmap,jobs.get(m.request));}handler?.(e);};if(mode==='worker'&&m.type==='background')setTimeout(dispatch,140);else dispatch();});
  }
 };
 if(mode==='worker'){
  const original=HTMLCanvasElement.prototype.getContext;
  HTMLCanvasElement.prototype.getContext=function(kind,...a){if(kind==='webgl')return null;return original.call(this,kind,...a);};
 }else{
  Object.defineProperty(window,'StarMapBackground',{configurable:true,set(cls){const original=cls.prototype.draw;cls.prototype.draw=function(scene,state,size){const result=original.call(this,scene,state,size);if(result){window.__gpu=this;paintedPose=JSON.stringify([state.view,state.circle,state.direction]);}return result;};Object.defineProperty(window,'StarMapBackground',{value:cls,writable:true,configurable:true});}});
 }
 const drawImage=CanvasRenderingContext2D.prototype.drawImage;
 CanvasRenderingContext2D.prototype.drawImage=function(source,...a){if(this.canvas===document.querySelector('.star-map-stage canvas')&&mode==='worker')paintedPose=bitmapPoses.get(source);return drawImage.call(this,source,...a);};
 const arc=CanvasRenderingContext2D.prototype.arc;
 CanvasRenderingContext2D.prototype.arc=function(x,y,r,...a){if(this.canvas===document.querySelector('.star-map-stage canvas')&&r<=12){sync.frames++;const p=pose();sync.poses.add(p);if(p!==paintedPose)sync.mismatch++;}return arc.call(this,x,y,r,...a);};
}'''
with sync_playwright() as p:
 browser=p.chromium.connect_over_cdp(CDP)
 for mode in (['webgl','worker'] if case=='all' else [case]):
  c=browser.new_context(viewport={'width':1100,'height':900});c.add_cookies([{'name':k,'value':v,'url':BASE} for k,v in COOKIES.items()]);page=c.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
  page.add_init_script('('+INSTRUMENT+')('+json.dumps(mode)+')')
  page.goto(BASE+'/mapa-estelar.php?debug_now=2026-11-09T03:00:00Z')
  page.wait_for_function("document.querySelector('.star-map').dataset.drawn==='true'")
  assert page.locator('.star-map').get_attribute('data-background-backend')==mode
  if mode=='webgl':page.wait_for_function('__gpu.textureReady')
  for view in ['circular','directional']:
   if view=='directional':page.locator('[data-view="directional"]').click()
   box=page.locator('canvas').bounding_box();x=box['x']+box['width']/2;y=box['y']+box['height']/2
   page.mouse.move(x,y);page.mouse.wheel(0,-140);page.mouse.down();page.mouse.move(x+150,y+22,steps=14);page.mouse.up()
   page.wait_for_function('__sync.inFlight===0')
   page.wait_for_timeout(100)
  result=page.evaluate('''()=>({mismatch:__sync.mismatch,starDraws:__sync.frames,poses:__sync.poses.size,requests:__sync.requests,maxInFlight:__sync.maxInFlight})''')
  assert result['starDraws']>10 and result['poses']>2,result
  assert result['mismatch']==0,result
  assert result['requests']==0 if mode=='webgl' else result['maxInFlight']==1,result
  assert not errors,errors
  # Same registered panorama/model as CPU, compared in memory without image artifacts.
  if mode=='webgl':
   compare=page.evaluate('''async()=>{
    const config=JSON.parse(document.querySelector('#star-map-config').textContent),s={...JSON.parse(localStorage.getItem('al.star-map.visual.v1')),...JSON.parse(sessionStorage.getItem('al.star-map.screen.v1'))},C=StarMapCore;
    const worker=new Worker(config.worker),assets={};for(const k of ['core','engine','stars','figures','textureSmall'])assets[k]=new URL(config[k],document.baseURI).href;
    const message=type=>new Promise((resolve,reject)=>{const fn=e=>{if(e.data.type==='error'){worker.removeEventListener('message',fn);reject(Error(e.data.message));}else if(e.data.type===type){worker.removeEventListener('message',fn);resolve(e.data);}};worker.addEventListener('message',fn);});
    let waiting=message('ready');worker.postMessage({type:'init',config:{...assets,starsHash:config.starsHash,textureSmallHash:config.textureSmallHash}});await waiting;
    waiting=message('scene');worker.postMessage({type:'scene',request:1,t:s.t,location:config.location,layers:0});const {scene}=await waiting;
    const camera={view:s.view,circle:s.circle,direction:s.direction,w:480,h:360,r:152};
    waiting=message('background');worker.postMessage({type:'background',request:2,sceneTime:s.t,camera,background:s.background,milky:s.milky,intensity:s.intensity});const {bitmap}=await waiting;
    const probe=new StarMapBackground({...config,texture:config.textureSmall,textureHash:config.textureSmallHash},()=>{},()=>{});probe.draw(scene,s,{...camera,d:1});await new Promise((resolve,reject)=>{const tick=()=>probe.textureReady?resolve():probe.textureFailed?reject(Error('probe texture')):setTimeout(tick,10);tick();});probe.draw(scene,s,{...camera,d:1});const a=document.createElement('canvas'),b=document.createElement('canvas');a.width=b.width=480;a.height=b.height=360;const ca=a.getContext('2d'),cb=b.getContext('2d');ca.drawImage(probe.canvas,0,0);cb.drawImage(bitmap,0,0);let max=0,total=0,n=0,signal=0;for(let y=15;y<360;y+=33)for(let x=15;x<480;x+=37){const v=ca.getImageData(x,y,1,1).data,w=cb.getImageData(x,y,1,1).data;for(let k=0;k<3;k++){const d=Math.abs(v[k]-w[k]);max=Math.max(max,d);signal=Math.max(signal,w[k]);total+=d;n++;}}bitmap.close();worker.terminate();return {max,mean:total/n,samples:n,signal};
   }''')
   assert compare['max']<=8 and compare['mean']<=2 and compare['signal']>5,compare
   print('GPU/CPU mesh color comparison:',compare,flush=True)
  print(mode,result,'OK; stars and background always share the camera.',flush=True)
  c.close()
 print('Synchronization checks complete; no screenshots.')
