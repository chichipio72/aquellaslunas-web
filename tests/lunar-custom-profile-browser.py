"""Exercise live custom appearance, paused comparison, URL restore, and export."""
import json
import os
import time
from pathlib import Path

from playwright.sync_api import sync_playwright

BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:18080')
OUT = Path('/tmp/lunar-custom-profile-checks')
OUT.mkdir(exist_ok=True)
URL = BASE + '/embeds/libracion-lunar.php?at=1792270800&period=night&autoplay=0&speed=8&profile=nasa'

def state(page):
    return page.evaluate("""() => { const root=document.querySelector('[data-libration-widget]'); return {
      profile:root.dataset.visualProfile, timestamp:root.dataset.renderTimestamp,
      phase:root.dataset.animationPhase, diameter:root.dataset.diskDiameterFraction,
      parameters:JSON.parse(root.dataset.visualProfileParameters), url:location.href,
      button:document.querySelector('[data-libration-toggle]')?.textContent
    }; }""")

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(
        executable_path=os.environ.get('CHROMIUM_EXECUTABLE'),
        args=['--no-sandbox', '--enable-unsafe-swiftshader'],
    )
    page = browser.new_page(viewport={'width': 1000, 'height': 900})
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.goto(URL)
    page.wait_for_selector('[data-libration-state=ready]', timeout=60000)
    nasa = state(page)
    assert nasa['button'] == 'Reproducir'
    assert nasa['parameters']['sunIntensity'] == 2.1 and nasa['parameters']['normalScaleX'] == 1

    start = time.monotonic()
    page.locator('[data-custom-param=sunIntensity]').evaluate("""control => {
      for (let value=2.15; value<=4.6; value+=0.05) { control.value=String(value); control.dispatchEvent(new Event('input',{bubbles:true})); }
    }""")
    input_seconds = time.monotonic() - start
    page.locator('[data-custom-param=textureContrast]').evaluate("control => { control.value='1.31'; control.dispatchEvent(new Event('input',{bubbles:true})); }")
    page.locator('[data-custom-param=sunColor]').evaluate("control => { control.value='#d8e6ff'; control.dispatchEvent(new Event('input',{bubbles:true})); }")
    custom = state(page)
    assert custom['profile'] == 'custom' and custom['parameters']['sunIntensity'] > 4.5
    assert custom['parameters']['textureContrast'] == 1.31 and custom['parameters']['sunColor'] == '#d8e6ff'
    for key in ['timestamp', 'phase', 'diameter']:
        assert custom[key] == nasa[key], (key, nasa[key], custom[key])
    assert custom['button'] == 'Reproducir' and 'profile=custom' in custom['url'] and 'custom_sun=' in custom['url']
    assert input_seconds < 2.0, input_seconds
    custom_url = custom['url']
    page.locator('.libration-widget__settings').evaluate("panel => { panel.open=true; panel.open=false; }")
    page.wait_for_timeout(150)
    assert state(page)['timestamp'] == nasa['timestamp'] and state(page)['button'] == 'Reproducir'

    for profile, expected in [('enhanced', None), ('nasa', 2.1), ('telescope', 2.0), ('custom', custom['parameters']['sunIntensity'])]:
        page.select_option('[data-libration-profile]', profile, force=True)
        current = state(page)
        assert current['timestamp'] == nasa['timestamp'] and current['phase'] == nasa['phase']
        if expected is not None: assert current['parameters']['sunIntensity'] == expected

    page.locator('[data-custom-reset]').evaluate('button => button.click()')
    reset = state(page)
    assert reset['profile'] == 'custom' and reset['parameters']['sunIntensity'] == 2.1
    assert reset['parameters']['textureContrast'] == 1.08 and reset['parameters']['sunColor'] == '#fffaf2'
    assert reset['timestamp'] == nasa['timestamp'] and reset['button'] == 'Reproducir'

    page.goto(custom_url)
    page.wait_for_selector('[data-libration-state=ready]', timeout=60000)
    restored = state(page)
    assert restored['profile'] == 'custom' and restored['parameters']['textureContrast'] == 1.31
    assert restored['parameters']['sunColor'] == '#d8e6ff' and restored['timestamp'] == nasa['timestamp']
    page.locator('[data-libration-toggle]').click()
    page.wait_for_timeout(500)
    resumed = state(page)
    assert int(resumed['timestamp']) > int(restored['timestamp']) and resumed['parameters'] == restored['parameters']
    page.locator('[data-libration-toggle]').click()
    frozen = state(page)
    page.wait_for_timeout(250)
    assert state(page)['timestamp'] == frozen['timestamp'] and state(page)['button'] == 'Reproducir'

    page.locator('[data-custom-param=topography]').evaluate("control => { control.checked=true; control.dispatchEvent(new Event('input',{bubbles:true})); }")
    page.locator('[data-custom-param=shadows]').evaluate("control => { control.checked=false; control.dispatchEvent(new Event('input',{bubbles:true})); }")
    page.locator('[data-custom-param=displacementScale]').evaluate("control => { control.value='1.2'; control.dispatchEvent(new Event('input',{bubbles:true})); }")
    page.wait_for_function("document.querySelector('[data-libration-widget]').dataset.topographyState === 'ready'", timeout=60000)
    topo = state(page)
    assert topo['parameters']['topography'] is True and topo['parameters']['shadows'] is False
    assert topo['parameters']['displacementScale'] == 1.2 and topo['timestamp'] == frozen['timestamp']
    page.screenshot(path=str(OUT / 'desktop-custom-topography.png'))

    page.locator('[data-custom-param=topography]').evaluate("control => { control.checked=false; control.dispatchEvent(new Event('input',{bubbles:true})); }")
    page.evaluate("""() => {
      window.exportResult=null; window.exportError=null;
      window.addEventListener('message', event => {
        if(event.data.type==='lunar-libration-export-complete') window.exportResult=event.data;
        if(event.data.type==='lunar-libration-export-error') window.exportError=event.data;
      });
      window.postMessage({type:'lunar-libration-export',aspect:'4:5'},location.origin);
    }""")
    page.wait_for_function('window.exportResult || window.exportError', timeout=300000)
    assert not page.evaluate('window.exportError')
    exported = page.evaluate("""async () => { const blob=window.exportResult.blob; const u=URL.createObjectURL(blob);
      const video=document.createElement('video'); video.src=u; await new Promise((ok,no)=>{video.onloadedmetadata=ok;video.onerror=no;});
      const root=document.querySelector('[data-libration-widget]'); return {profile:window.exportResult.profile,width:video.videoWidth,
      height:video.videoHeight,size:blob.size,parameters:JSON.parse(root.dataset.visualProfileParameters)}; }""")
    assert exported['profile'] == 'custom' and exported['width'] == 1080 and exported['height'] == 1350
    assert exported['size'] > 20000 and exported['parameters']['sunColor'] == '#d8e6ff'
    assert not errors, errors
    page.close()

    mobile = browser.new_page(viewport={'width': 390, 'height': 700})
    mobile.goto(custom_url)
    mobile.wait_for_selector('[data-libration-state=ready]', timeout=60000)
    mobile.locator('[data-libration-settings]').count()
    mobile.locator('.libration-widget__settings > summary').click()
    mobile.locator('.libration-widget__custom details').first.locator('summary').click()
    layout = mobile.evaluate("""() => ({scrollWidth:document.documentElement.scrollWidth,width:innerWidth,
      controls:document.querySelectorAll('[data-custom-param]').length})""")
    assert layout['scrollWidth'] <= layout['width'] + 1 and layout['controls'] >= 18
    mobile.screenshot(path=str(OUT / 'mobile-custom-controls.png'), full_page=True)
    mobile.close()
    browser.close()

print(json.dumps({'input_seconds_50_updates': round(input_seconds, 3), 'export': exported, 'artifacts': str(OUT)}, indent=2))
print('lunar custom profile: OK')
