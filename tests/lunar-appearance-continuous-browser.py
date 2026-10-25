"""Real WebGL checks for continuous playback, layout and video export."""
import os
from pathlib import Path
from playwright.sync_api import sync_playwright
BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:18080')
OUT = Path('/tmp/lunar-appearance-export-checks')
OUT.mkdir(exist_ok=True)
with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.environ.get('CHROMIUM_EXECUTABLE'), args=['--no-sandbox', '--enable-unsafe-swiftshader'])
    for width, height in [(1000, 900), (390, 700), (320, 568), (740, 400)]:
        page = browser.new_page(viewport={'width': width, 'height': height})
        page.goto(BASE + '/embeds/libracion-lunar.php?date=2026-10-17&time=21:00&period=night&autoplay=0&zoom=1')
        page.wait_for_selector('[data-libration-state=ready]', timeout=60000)
        for opened in [False, True]:
            if opened:
                page.locator('.libration-widget__settings > summary').click()
            bounds = page.evaluate("""() => {
              const root = document.querySelector('[data-libration-widget]');
              const stage = document.querySelector('[data-libration-stage]').getBoundingClientRect();
              const fraction = Number(root.dataset.diskDiameterFraction);
              const diameter = Math.min(stage.width,stage.height)*fraction;
              const disk = {left:stage.x+(stage.width-diameter)/2,right:stage.x+(stage.width+diameter)/2,top:stage.y+(stage.height-diameter)/2,bottom:stage.y+(stage.height+diameter)/2};
              const intersections = [...document.querySelectorAll('.libration-widget__settings,.libration-widget__readout,.libration-widget__controls')].some(el=>{const r=el.getBoundingClientRect();return r.left<disk.right&&r.right>disk.left&&r.top<disk.bottom&&r.bottom>disk.top;});
              const payload = JSON.parse(root.querySelector('[data-libration-payload]').textContent);
              const maxFraction = fraction / Number(root.dataset.sizeRatio) * Math.max(...payload.samples.map(s=>s.diameter)) / payload.animation.reference_diameter;
              return {intersections,fraction,maxFraction,width:document.documentElement.scrollWidth,viewport:innerWidth};
            }""")
            assert not bounds['intersections'], bounds
            assert 0 < bounds['fraction'] < .9 and bounds['maxFraction'] < .9, bounds
            assert bounds['width'] <= bounds['viewport'], bounds
        page.screenshot(path=str(OUT / f'layout-{width}.png'), full_page=True)
        print('layout', width, 'OK', flush=True)
        page.close()
    # Crossing the end must advance dates instead of rewinding, for both time scales.
    for period in ['night', 'month']:
        page = browser.new_page()
        page.goto(BASE + f'/embeds/libracion-lunar.php?date=2026-10-17&time=21:00&period={period}&autoplay=0&speed=8')
        page.wait_for_selector('[data-libration-state=ready]', timeout=60000)
        end = page.evaluate("Date.parse(JSON.parse(document.querySelector('[data-libration-payload]').textContent).samples.at(-1).datetime)")
        page.locator('[data-libration-progress]').evaluate("el=>{el.value='9990';el.dispatchEvent(new Event('input'));}")
        page.locator('[data-libration-toggle]').click()
        page.wait_for_function("end=>Number(document.querySelector('[data-libration-widget]').dataset.renderTimestamp)>end+60000", arg=end, timeout=60000)
        page.locator('[data-libration-toggle]').click()
        selected = page.locator('[data-libration-widget]').get_attribute('data-render-timestamp')
        assert 'at=' in page.url
        page.reload()
        page.wait_for_selector('[data-libration-state=ready]', timeout=60000)
        restored = float(page.locator('[data-libration-widget]').get_attribute('data-render-timestamp'))
        assert abs(restored - float(selected)) < 2000, (restored, selected)
        print('continuous + URL', period, 'OK', flush=True)
        page.close()
    # Record real files, inspect their video dimensions and restore the web instant.
    for aspect, view, mode, angular in [('4:5', 'topocentric', 'realistic', '1'), ('9:16', 'geocentric', 'full', '0')]:
        page = browser.new_page(viewport={'width': 700, 'height': 850})
        errors = []
        page.on('pageerror', lambda error: errors.append(str(error)))
        page.goto(BASE + f'/embeds/libracion-lunar.php?date=2026-10-17&time=21:00&period=night&autoplay=0&speed=8&view={view}&mode={mode}&angular_size={angular}')
        page.wait_for_selector('[data-libration-state=ready]', timeout=60000)
        initial = page.locator('[data-libration-widget]').get_attribute('data-render-timestamp')
        page.evaluate("""() => {
          window.exportResult=null;window.exportError=null;window.exportStarted=false;
          window.addEventListener('message',event=>{
            if(event.data.type==='lunar-libration-export-started') window.exportStarted=true;
            if(event.data.type==='lunar-libration-export-complete') window.exportResult=event.data;
            if(event.data.type==='lunar-libration-export-error') window.exportError=event.data;
          });
        }""")
        page.evaluate("aspect=>window.postMessage({type:'lunar-libration-export',aspect},location.origin)", aspect)
        page.wait_for_function('window.exportStarted || window.exportError', timeout=120000)
        assert not page.evaluate('window.exportError'), page.evaluate('window.exportError')
        page.wait_for_function('window.exportResult || window.exportError', timeout=300000)
        result = page.evaluate("""async () => {
          if(window.exportError) return {error:window.exportError};
          const blob=window.exportResult.blob;
          const url=URL.createObjectURL(blob);
          const video=document.createElement('video');video.src=url;
          await new Promise((resolve,reject)=>{video.onloadedmetadata=resolve;video.onerror=reject;});
          const bytes=Array.from(new Uint8Array(await blob.arrayBuffer()));
          return {width:video.videoWidth,height:video.videoHeight,size:blob.size,aspect:window.exportResult.aspect,texture:document.querySelector('[data-libration-widget]').dataset.exportTexture,bytes};
        }""")
        assert result['width'] == 1080 and result['height'] == (1920 if aspect == '9:16' else 1350), result.keys()
        assert result['size'] > 20000
        assert result['texture'] == 'preview-normal', result['texture']
        assert page.locator('[data-libration-widget]').get_attribute('data-render-timestamp') == initial
        assert not errors, errors
        extension = 'mp4' if bytes(result['bytes'])[4:8] == b'ftyp' else 'webm'
        (OUT / (f'vertical.{extension}' if aspect == '9:16' else f'feed.{extension}')).write_bytes(bytes(result.pop('bytes')))
        print('video', aspect, view, mode, angular, result, flush=True)
        page.close()
    browser.close()
