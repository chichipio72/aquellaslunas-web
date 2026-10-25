"""Check real perigee/apogee framing and linear zoom in WebGL and both video formats."""
import json
import os
from datetime import datetime
from pathlib import Path
from urllib.request import urlopen
from playwright.sync_api import sync_playwright
BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:18080')
OUT = Path('/tmp/lunar-appearance-zoom-checks')
OUT.mkdir(exist_ok=True)
with urlopen(BASE + '/embeds/libracion-lunar.php?data=cycle&start=1792270800') as response:
    samples = json.load(response)['samples']
perigee = min(samples, key=lambda sample: sample['distance'])
apogee = max(samples, key=lambda sample: sample['distance'])
with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.environ.get('CHROMIUM_EXECUTABLE'), args=['--no-sandbox', '--enable-unsafe-swiftshader'])
    for width, height in [(1000, 900), (390, 700)]:
        values = {}
        for event, sample in [('perigee', perigee), ('apogee', apogee)]:
            for zoom in [1, 1.1, 1.2, 1.35]:
                page = browser.new_page(viewport={'width': width, 'height': height})
                instant = int(datetime.fromisoformat(sample['datetime']).timestamp())
                page.goto(BASE + f'/embeds/libracion-lunar.php?at={instant}&period=night&autoplay=0&zoom={zoom}&mode=full')
                page.wait_for_selector('[data-libration-state=ready]', timeout=60000)
                data = page.evaluate("""() => new Promise(resolve => requestAnimationFrame(() => {
                  const root = document.querySelector('[data-libration-widget]');
                  const stage = document.querySelector('[data-libration-stage]').getBoundingClientRect();
                  const canvas = root.querySelector('.libration-widget__canvas');
                  const gl = canvas.getContext('webgl2');
                  const pixels = new Uint8Array(gl.drawingBufferWidth * gl.drawingBufferHeight * 4);
                  gl.readPixels(0,0,gl.drawingBufferWidth,gl.drawingBufferHeight,gl.RGBA,gl.UNSIGNED_BYTE,pixels);
                  const w = gl.drawingBufferWidth, h = gl.drawingBufferHeight;
                  let edge = 0, opaque = 0;
                  for(let y=0;y<h;y++) for(let x=0;x<w;x++) {
                    if(pixels[(y*w+x)*4+3] > 200) {
                      opaque++;
                      if(x===0 || y===0 || x===w-1 || y===h-1) edge++;
                    }
                  }
                  const overlap = [...root.querySelectorAll('.libration-widget__settings,.libration-widget__readout,.libration-widget__controls')].some(el=>{const r=el.getBoundingClientRect();return r.left<stage.right&&r.right>stage.left&&r.top<stage.bottom&&r.bottom>stage.top;});
                  resolve({fraction:Number(root.dataset.diskDiameterFraction),ratio:Number(root.dataset.sizeRatio),edge,opaque,overlap});
                }))""")
                assert data['opaque'] > 1000, data
                assert not data['overlap'], data
                if zoom == 1:
                    assert data['edge'] == 0, data
                    if event == 'perigee':
                        assert .88 <= data['fraction'] <= .92, data
                if zoom == 1.35 and event == 'perigee':
                    assert data['fraction'] > 1 and data['edge'] > 0, data
                values[event, zoom] = data
                page.screenshot(path=str(OUT / f'{width}-{event}-{zoom}.png'))
                print(width, event, zoom, data, flush=True)
                page.close()
        for event in ['perigee', 'apogee']:
            for zoom in [1.1, 1.2, 1.35]:
                assert abs(values[event, zoom]['fraction'] / values[event, 1]['fraction'] - zoom) < 1e-10
        assert abs(values['perigee',1]['fraction'] / values['apogee',1]['fraction'] - perigee['diameter']/apogee['diameter']) < 1e-8
    # Record full lunations in both aspect ratios and zooms. Inspect actual WebGL
    # framing on rendered frames used by the recorder, including peri/apogee.
    for aspect in ['4:5', '9:16']:
        for zoom in [1, 1.35]:
            page = browser.new_page(viewport={'width': 700, 'height': 850})
            page.goto(BASE + f'/embeds/libracion-lunar.php?date=2026-10-17&time=21:00&period=night&autoplay=0&speed=8&zoom={zoom}&mode=full')
            page.wait_for_selector('[data-libration-state=ready]', timeout=60000)
            page.evaluate("""() => {
              window.exportDone=null; window.exportError=null; window.videoFrames=[];
              window.addEventListener('message',event=>{
                if(event.data.type==='lunar-libration-export-complete') window.exportDone=event.data;
                if(event.data.type==='lunar-libration-export-error') window.exportError=event.data;
              });
              const tick=()=>{
                const root=document.querySelector('[data-libration-widget]');
                if(root.classList.contains('is-exporting')) {
                  const c=root.querySelector('.libration-widget__canvas');
                  window.videoFrames.push({fraction:Number(root.dataset.diskDiameterFraction),ratio:Number(root.dataset.sizeRatio),width:c.width,height:c.height});
                }
                if(!window.exportDone&&!window.exportError) requestAnimationFrame(tick);
              };requestAnimationFrame(tick);
            }""")
            page.evaluate("aspect=>window.postMessage({type:'lunar-libration-export',aspect},location.origin)", aspect)
            page.wait_for_function('window.exportDone || window.exportError', timeout=120000)
            result = page.evaluate("""async () => {
              if(window.exportError) return {error:window.exportError};
              const video=document.createElement('video');
              video.src=URL.createObjectURL(window.exportDone.blob);
              await new Promise((resolve,reject)=>{video.onloadedmetadata=resolve;video.onerror=reject;});
              return {error:null,frames:window.videoFrames,width:video.videoWidth,height:video.videoHeight,bytes:Array.from(new Uint8Array(await window.exportDone.blob.arrayBuffer()))};
            }""")
            assert not result['error'], result['error']
            assert result['width'] == 1080 and result['height'] == (1350 if aspect == '4:5' else 1920)
            frames = [f for f in result['frames'] if f['width'] == 1080 and f['height'] == (1350 if aspect=='4:5' else 1920)]
            assert len(frames) > 3
            base = frames[0]['fraction']/frames[0]['ratio']
            assert all(abs(f['fraction']/f['ratio'] - base) < 1e-10 for f in frames)
            if zoom == 1:
                assert .88 <= max(f['fraction'] for f in frames) <= .92
            else:
                assert max(f['fraction'] for f in frames) > 1
            (OUT / f"{aspect.replace(':','-')}-{zoom}.webm").write_bytes(bytes(result['bytes']))
            print('video', aspect, zoom, 'range', min(f['fraction'] for f in frames), max(f['fraction'] for f in frames), flush=True)
            page.close()
    browser.close()
