"""Local WebGL checks; optionally set CHROMIUM_EXECUTABLE and BASE_URL."""
import os
from playwright.sync_api import sync_playwright
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.environ.get('CHROMIUM_EXECUTABLE'),args=['--no-sandbox','--enable-unsafe-swiftshader'])
    for width,height in [(1000,700),(390,700),(320,568)]:
        page=browser.new_page(viewport={'width':width,'height':height})
        errors=[]
        page.on('pageerror',lambda e:errors.append(str(e)))
        page.goto(os.environ.get('BASE_URL', 'http://127.0.0.1:18080') + '/embeds/libracion-lunar.php?date=2026-10-17&time=21:00&period=night&autoplay=0')
        page.wait_for_selector('[data-libration-state=ready]',timeout=60000)
        root=page.locator('[data-libration-widget]')
        first=page.locator('[data-libration-date]').inner_text()
        page.locator('[data-libration-step="1"]').click()
        assert page.locator('[data-libration-date]').inner_text()!=first
        assert 'progress=' in page.url
        page.locator('summary').click()
        page.locator('[data-libration-size]').uncheck()
        assert float(root.get_attribute('data-size-ratio'))==1
        page.locator('[data-libration-size]').check()
        assert float(root.get_attribute('data-size-ratio'))!=1
        page.select_option('[name=view]','geocentric')
        page.locator('button[type=submit]').click()
        page.wait_for_selector('[data-libration-state=ready]',timeout=60000)
        assert page.locator('[name=view]').input_value()=='geocentric'
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        assert not errors,errors
        page.screenshot(path=f'/tmp/libration-{width}.png')
        print(width,'OK')
        page.close()
    # Execute the production interpolation functions for both perspectives/intervals.
    for period in ['night', 'month']:
        for view in ['topocentric', 'geocentric']:
            page = browser.new_page(viewport={'width': 1000, 'height': 700})
            errors = []
            page.on('pageerror', lambda e: errors.append(str(e)))
            page.goto(os.environ.get('BASE_URL', 'http://127.0.0.1:18080') + f'/embeds/libracion-lunar.php?date=2026-10-17&time=21:00&period={period}&view={view}&autoplay=0')
            page.wait_for_selector('[data-libration-state=ready]', timeout=60000)
            result = page.evaluate("""async () => {
              const THREE = await import('/assets/js/vendor/three.module.min.js');
              const source = await (await fetch('/assets/js/lunar-libration-widget.js')).text();
              const interpolation = source.slice(source.indexOf('function interpolate('), source.indexOf('async function mountLibrationWidget('));
              const {sampleAt, loopSampleAt} = new Function('THREE', 'clamp', interpolation + ';return {sampleAt, loopSampleAt};')(THREE, (v,a,b) => Math.max(a,Math.min(b,v)));
              const payload = JSON.parse(document.querySelector('[data-libration-payload]').textContent);
              const samples = payload.samples;
              const delta = (a,b) => Math.abs(((a-b+540)%360)-180);
              let maxStep = 0, maxMidpointError = 0;
              for (let i=0; i<samples.length-1; i++) {
                const start = sampleAt(samples,i/(samples.length-1));
                const mid = sampleAt(samples,(i+.5)/(samples.length-1));
                const end = sampleAt(samples,(i+1)/(samples.length-1));
                for (const key of ['longitude','latitude','diskAngle']) {
                  maxStep = Math.max(maxStep,delta(start[key],end[key]));
                  maxMidpointError = Math.max(maxMidpointError,Math.abs(delta(start[key],mid[key])-delta(mid[key],end[key])));
                }
              }
              const last = loopSampleAt(samples,1-1e-9,.02), first = sampleAt(samples,0);
              const loopError = Math.max(...['longitude','latitude','diskAngle','distance','diameter','illumination'].map(k=>delta(last[k],first[k])));
              return {maxStep,maxMidpointError,loopError};
            }""")
            assert result['maxStep'] < .1, result
            assert result['maxMidpointError'] < 1e-8, result
            assert result['loopError'] < 1e-6, result
            page.locator('[data-libration-toggle]').click()
            page.wait_for_timeout(500)
            assert float(page.locator('[data-libration-widget]').get_attribute('data-animation-phase')) > 0
            assert not errors, errors
            print(period, view, result, flush=True)
            page.close()
    browser.close()
