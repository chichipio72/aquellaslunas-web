"""Read-only local browser comparison; 3 cold loads, paired captures, artifacts in /tmp. No Node/JVM required."""
import os,json,time,statistics,base64,gzip,gc
from pathlib import Path
from playwright.sync_api import sync_playwright
WIDTH=int(os.environ.get('BENCH_WIDTH','1440'));HEIGHT=1000 if WIDTH>600 else 844
OUT=Path('/tmp/alsg-comparison');OUT.mkdir(exist_ok=True)
BASE='http://192.168.1.74:18080/local-tools/eclipse-solar-2026/'
data=json.load(gzip.open(Path(__file__).resolve().parents[1]/'storage/experimental-data/solar-eclipse-2026-08-12/animation.json.gz'))
g=data['frames'][334]['penumbra'];ring=g['coordinates'][0] if g['type']=='Polygon' else g['coordinates'][0][0]
pen_target=next(point for point in ring[len(ring)//3:] if abs(point[0])<170 and abs(point[1])<75)
del data,g,ring;gc.collect()
rows=[];images={};states={}
with sync_playwright() as p:
 b=p.chromium.connect_over_cdp('http://127.0.0.1:19223')
 for source in ['alsg','original']:
  for run in range(3):
   c=b.new_context(viewport={'width':WIDTH,'height':HEIGHT},is_mobile=WIDTH<600,has_touch=WIDTH<600)
   page=c.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
   session=c.new_cdp_session(page);session.send('Network.enable');session.send('Network.setCacheDisabled',{'cacheDisabled':True})
   start=time.perf_counter();page.goto(BASE+'?source='+source);page.wait_for_selector('[data-state="ready"]',timeout=90000);navigation=(time.perf_counter()-start)*1000
   metrics=json.loads(page.locator('.experiment').get_attribute('data-metrics'))
   session.send('HeapProfiler.collectGarbage');heap=session.send('Runtime.getHeapUsage')
   row={'source':source,'run':run,'width':WIDTH,'navigationReadyMs':navigation,**metrics,'residentJSBytes':heap['usedSize'],'embedderHeapBytes':heap.get('embedderHeapUsedSize')}
   if run==0:
    row['renderer']=page.evaluate("""() => {const gl=document.querySelector('#eclipse-map canvas').getContext('webgl2');const ext=gl.getExtension('WEBGL_debug_renderer_info');return ext?gl.getParameter(ext.UNMASKED_RENDERER_WEBGL):gl.getParameter(gl.RENDERER);}""")
    result=page.evaluate("""async () => {
      const root=document.querySelector('.experiment'), slider=document.getElementById('timeline');
      slider.value=250;slider.dispatchEvent(new Event('input'));document.getElementById('speed').value='600';
      document.getElementById('follow-shadow').click();await new Promise(r=>setTimeout(r,600));
      return new Promise(resolve=>{
        let stamps=[],raf=[],active=true,last=null;let tasks=[];
        const po=new PerformanceObserver(list=>tasks.push(...list.getEntries().map(x=>x.duration)));po.observe({entryTypes:['longtask']});
        const tick=t=>{if(!active)return;if(last!==null)raf.push(t-last);last=t;requestAnimationFrame(tick);};requestAnimationFrame(tick);
        const ob=new MutationObserver(records=>{
          if(!records.some(r=>r.attributeName==='data-frame'))return;stamps.push(performance.now());
          if(stamps.length===64){document.getElementById('play').click();active=false;ob.disconnect();po.disconnect();
            const intervals=stamps.slice(1).map((t,i)=>t-stamps[i]).sort((a,b)=>a-b);raf.sort((a,b)=>a-b);
            resolve({samplesPerSecond:63000/(stamps.at(-1)-stamps[0]),sampleIntervalP95Ms:intervals[Math.floor(intervals.length*.95)],rafP95Ms:raf[Math.floor(raf.length*.95)],longTasks:tasks.length,maxLongTaskMs:Math.max(0,...tasks)});
          }
        });ob.observe(root,{attributes:true});document.getElementById('play').click();
      });
    }""")
    row['playback']=result
    page.emulate_media(reduced_motion='reduce')
    def settle():page.evaluate('() => new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)))')
    def seek(i):page.locator('#timeline').evaluate('(e,i)=>{e.value=i;e.dispatchEvent(new Event("input"));}',i);settle()
    def reset():page.locator('#reset-view').evaluate('e=>e.click()');settle()
    def capture(name):
     stage=page.locator('#eclipse-map');stage.scroll_into_view_if_needed();settle();key=source+'-'+name
     png=stage.screenshot(path=str(OUT/f'{WIDTH}-{key}.png'));images[key]=png;states[key]=page.locator('.experiment').get_attribute('data-view')
    reset()
    for frame in [138,200,334,430]:seek(frame);capture('global-'+str(frame))
    reset();seek(200);page.locator('#eclipse-map').focus()
    for _ in range(26):page.keyboard.press('ArrowRight')
    for _ in range(2):page.keyboard.press('ArrowUp')
    settle();capture('antimeridian-200')
    reset();seek(334);page.locator('#follow-shadow').evaluate('e=>e.click()');settle();page.locator('#follow-shadow').evaluate('e=>e.click()');page.locator('#zoom-in').evaluate('e=>{for(let i=0;i<15;i++)e.click();}');settle();capture('core-regional-334')
    reset();seek(334);stage=page.locator('#eclipse-map');stage.scroll_into_view_if_needed();stage.focus()
    for axis,target in [(0,pen_target[0]),(1,pen_target[1])]:
     current=float(page.locator('.experiment').get_attribute('data-view').split(',')[axis]);n=round((target-current)/8)
     key=('ArrowRight' if n>0 else 'ArrowLeft') if axis==0 else ('ArrowUp' if n>0 else 'ArrowDown')
     for _ in range(abs(n)):page.keyboard.press(key)
    settle();lon,lat,z=map(float,page.locator('.experiment').get_attribute('data-view').split(','));rect=stage.bounding_box();x=rect['x']+rect['width']/2;y=rect['y']+rect['height']/2
    page.mouse.move(x,y);page.mouse.down();page.mouse.move(x-(pen_target[0]-lon)/.35,y+(pen_target[1]-lat)/.35,steps=3);page.mouse.up()
    page.locator('#zoom-in').evaluate('e=>{for(let i=0;i<15;i++)e.click();}');settle();capture('penumbra-regional-334')
    if source=='alsg':
     view=page.locator('.experiment').get_attribute('data-view');frame=page.locator('.experiment').get_attribute('data-frame')
     page.locator('#geometry-source').select_option('original');page.wait_for_selector('[data-state="ready"][data-source="original"]',timeout=90000)
     assert page.locator('.experiment').get_attribute('data-view')==view;assert page.locator('.experiment').get_attribute('data-frame')==frame
     row['formatSwitchPreservesState']=True
   assert not errors,errors
   rows.append(row);print(source,run,round(navigation,1),heap['usedSize'],flush=True);c.close()
 c=b.new_context();page=c.new_page();page.goto(BASE);page.wait_for_selector('[data-state="ready"]',timeout=90000)
 comparisons={}
 for key in images:
  if not key.startswith('alsg-'):continue
  other='original-'+key[5:];assert states[key]==states[other],(key,states[key],states[other])
  values=page.evaluate("""async urls=>{
   const image=async url=>{const i=new Image();i.src=url;await i.decode();const c=document.createElement('canvas');c.width=i.width;c.height=i.height;const x=c.getContext('2d');x.drawImage(i,0,0);return x.getImageData(0,0,c.width,c.height).data;};
   const [a,b]=await Promise.all(urls.map(image));let total=0,changed=0,max=0;for(let i=0;i<a.length;i+=4){let delta=0;for(let j=0;j<3;j++){const d=Math.abs(a[i+j]-b[i+j]);total+=d;delta=Math.max(delta,d);}if(delta>8)changed++;max=Math.max(max,delta);}
   return {meanRGBAbsoluteDifference:total/(a.length/4*3),pixelsChangedOver8Fraction:changed/(a.length/4),maxChannelDifference:max};
  }""",['data:image/png;base64,'+base64.b64encode(images[k]).decode() for k in [key,other]])
  comparisons[key[5:]]=values
 c.close();b.close()
report={'width':WIDTH,'height':HEIGHT,'browser':'Chromium existing CDP','runs':rows,'visualComparisons':comparisons,'penumbraTarget':pen_target}
(OUT/f'benchmark-{WIDTH}.json').write_text(json.dumps(report,indent=2));print(json.dumps(report,indent=2),flush=True)
