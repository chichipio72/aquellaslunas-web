"""Local planetarium checks: PHP data, camera, selection, touch and the real article sandbox."""
import json
import math
import os
import subprocess
from pathlib import Path
from urllib.parse import parse_qs, urlparse

from playwright.sync_api import sync_playwright

BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:18080')
OUT = Path(os.environ.get('ARTIFACT_DIR', '/tmp/moon-motion-planetarium'))
OUT.mkdir(exist_ok=True)
URL = BASE + '/embeds/luna-cambia-de-lugar.php?date=2026-10-17&time=21:00'


def camera(page):
    return page.locator('[data-moon-motion]').evaluate('e => [Number(e.dataset.cameraAzimuth),Number(e.dataset.cameraAltitude),Number(e.dataset.cameraFov)]')


def ready(page):
    page.wait_for_selector('[data-motion-state=ready]', timeout=30000)
    page.wait_for_function("document.querySelector('[data-moon-motion]').dataset.cameraFov !== undefined")


with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.environ.get('CHROMIUM_EXECUTABLE'), args=['--no-sandbox','--enable-unsafe-swiftshader'])
    context = browser.new_context(viewport={'width':1180,'height':680}, has_touch=True)
    page = context.new_page()
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.on('console', lambda message: errors.append(message.text) if message.type == 'error' else None)
    page.goto(URL)
    ready(page)
    payload = page.locator('[data-motion-payload]').evaluate('e=>JSON.parse(e.textContent)')
    rows = payload['rows']
    assert page.locator('canvas').count() == 1
    assert page.locator('[data-motion-select]').count() == sum(r['above_horizon'] for r in rows)
    assert page.locator('.moon-motion__sidebar, .moon-motion__days, .moon-motion__explanation, svg').count() == 0
    initial = camera(page)
    assert initial[1] <= 42 and initial[2] == 110
    # Perspective is a view transformation only: each day retains its original PHP data.
    for i, row in enumerate(rows):
        page.select_option('[data-motion-day]', str(i))
        assert page.locator('[data-motion-date]').inner_text() == row['full_label']
        assert int(page.locator('[data-moon-motion]').get_attribute('data-selected')) == i
        assert page.locator(f'[data-motion-select="{i}"]').count() == int(row['above_horizon'])
        if not row['above_horizon']:
            assert 'no visible' in page.locator('[data-motion-visibility]').inner_text()
    original_index = next(i for i, row in enumerate(rows) if row['date'] == '2026-10-17')
    page.select_option('[data-motion-day]', str(original_index))
    page.locator('[data-motion-reset]').click()
    page.wait_for_function('expected=>Math.abs(Number(document.querySelector("[data-moon-motion]").dataset.cameraAzimuth)-expected)<.01', arg=initial[0])
    # Real pointer drag; neither orbital data nor the chosen date changes.
    page.mouse.move(980,400)
    page.mouse.down()
    page.mouse.move(840,330,steps=8)
    page.mouse.up()
    page.wait_for_function('expected=>Math.abs(Number(document.querySelector("[data-moon-motion]").dataset.cameraAzimuth)-expected)>1', arg=initial[0])
    assert page.locator('[data-motion-date]').inner_text() == rows[original_index]['full_label']
    assert page.locator('[data-motion-payload]').evaluate('e=>JSON.parse(e.textContent)') == payload
    for _ in range(9): page.locator('[data-motion-zoom-in]').click()
    page.wait_for_function('Number(document.querySelector("[data-moon-motion]").dataset.cameraFov)===80')
    for _ in range(9): page.locator('[data-motion-zoom-out]').click()
    page.wait_for_function('Number(document.querySelector("[data-moon-motion]").dataset.cameraFov)===110')
    stage = page.locator('[data-motion-stage]')
    stage.focus()
    for _ in range(20): stage.press('ArrowUp')
    page.wait_for_function('Number(document.querySelector("[data-moon-motion]").dataset.cameraAltitude)===88')
    for _ in range(25): stage.press('ArrowDown')
    page.wait_for_function('Number(document.querySelector("[data-moon-motion]").dataset.cameraAltitude)===0')
    page.locator('[data-motion-reset]').click()
    page.wait_for_function('Number(document.querySelector("[data-moon-motion]").dataset.cameraAltitude)<=42')
    # Click an exposed daily disk, rather than its compact date selector.
    button = page.locator('[data-motion-select]:visible').filter(has_text='18/10')
    button.click()
    assert '18/10/2026' in page.locator('[data-motion-date]').inner_text()
    if page.evaluate('document.fullscreenEnabled'):
        page.locator('[data-motion-expand]').click()
        page.wait_for_function('document.fullscreenElement !== null')
        page.locator('[data-motion-expand]').click()
        page.wait_for_function('document.fullscreenElement === null')
    saved_camera = camera(page)
    shared = page.locator('[data-motion-share]').get_attribute('href')
    assert all(key in parse_qs(urlparse(shared).query) for key in ['date','time','lat','lon','elevation','selected','az','alt','fov'])
    page.goto(shared)
    ready(page)
    assert all(math.isclose(a,b,abs_tol=.011) for a,b in zip(camera(page),saved_camera))
    assert '18/10/2026' in page.locator('[data-motion-date]').inner_text()
    for name, width, height in [('desktop',1180,680),('mobile',390,600),('short-mobile',390,480),('narrow-mobile',320,560)]:
        page.set_viewport_size({'width':width,'height':height})
        page.locator('[data-motion-reset]').click()
        page.evaluate('() => new Promise(resolve => requestAnimationFrame(()=>requestAnimationFrame(resolve)))')
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth && document.documentElement.scrollHeight <= innerHeight'), name
        assert page.locator('[data-motion-stage]').bounding_box()['height'] == height
        assert page.locator('[data-motion-controls]').bounding_box()['y'] >= 0
        page.screenshot(path=str(OUT / f'{name}.png'))
    page.set_viewport_size({'width':390,'height':600})
    page.locator('[data-motion-reset]').click()
    # Two-finger zoom uses the same bounded camera and never changes the daily samples.
    cdp = context.new_cdp_session(page)
    cdp.send('Input.dispatchTouchEvent', {'type':'touchStart','touchPoints':[{'x':90,'y':300,'id':1},{'x':210,'y':300,'id':2}]})
    cdp.send('Input.dispatchTouchEvent', {'type':'touchMove','touchPoints':[{'x':45,'y':300,'id':1},{'x':300,'y':300,'id':2}]})
    cdp.send('Input.dispatchTouchEvent', {'type':'touchEnd','touchPoints':[]})
    page.wait_for_function('Number(document.querySelector("[data-moon-motion]").dataset.cameraFov)<110')
    assert 80 <= camera(page)[2] < 110
    # Render an actual Contenidos embed, without editing an article or broadening its permissions.
    php = 'require "/var/www/html/includes/content-system.php"; echo astronomyContentEmbedHtml(["url"=>"https://aquellaslunas.com.ar/astro/embeds/luna-cambia-de-lugar.php?date=2026-10-17&time=21:00"]);'
    article_embed = subprocess.run(['docker','exec','web-astro','php','-r',php],check=True,capture_output=True,text=True).stdout
    assert 'allow-forms' not in article_embed and 'sandbox=' in article_embed
    def local_asset(route):
        parts = urlparse(route.request.url)
        local = BASE + parts.path.removeprefix('/astro') + ('?' + parts.query if parts.query else '')
        route.fulfill(response=context.request.get(local))
    page.route('https://aquellaslunas.com.ar/astro/**',local_asset)
    page.set_content('<html><head><link rel="stylesheet" href="'+BASE+'/assets/css/styles.css"></head><body><article style="max-width:800px;margin:auto"><h1>Artículo de prueba</h1>'+article_embed+'</article></body></html>')
    frame = page.locator('.content-embed iframe').content_frame
    frame.locator('[data-motion-state=ready]').wait_for(timeout=30000)
    assert frame.locator('[data-moon-motion]').evaluate('e=>document.documentElement.scrollHeight<=innerHeight && document.documentElement.scrollWidth<=innerWidth')
    frame.locator('select[name=time]').select_option('03:00')
    frame.locator('button[type=submit]').click()
    frame.locator('[data-motion-state=ready]').wait_for(timeout=30000)
    frame.locator('[data-motion-date]').filter(has_text='03:00').wait_for()
    frame.locator('[data-motion-next]').click()
    assert '03:00' in frame.locator('[data-motion-date]').inner_text()
    page.set_viewport_size({'width':390,'height':1000})
    frame.locator('[data-motion-controls]').wait_for()
    page.screenshot(path=str(OUT / 'article-mobile.png'),full_page=True)
    page.set_viewport_size({'width':390,'height':600})
    frame.locator('[data-motion-expand]').click()
    page.wait_for_url('https://aquellaslunas.com.ar/astro/embeds/luna-cambia-de-lugar.php?**')
    ready(page)
    assert '03:00' in page.locator('[data-motion-date]').inner_text()
    # Honest empty state at polar daylight, retaining date/location controls.
    page.goto(BASE + '/embeds/luna-cambia-de-lugar.php?date=2026-06-21&lat=78.2232&lon=15.6469')
    assert page.locator('[data-motion-state=empty]').count() == 1
    assert 'sin puesta de Sol' in page.locator('main').inner_text()
    assert not errors, errors
    print(json.dumps({'daily_samples':len(rows),'above_horizon':sum(r['above_horizon'] for r in rows),
                      'camera_drag_reset_zoom_keyboard_touch':'OK','selection_and_shared_camera':'OK',
                      'real_article_sandbox_and_expand':'OK','javascript_errors':errors,'artifacts':str(OUT)},indent=2))
    context.close()
    # WebGL failure still exposes the selected date and supports day navigation.
    fallback = browser.new_context()
    fallback.add_init_script("const get=HTMLCanvasElement.prototype.getContext;HTMLCanvasElement.prototype.getContext=function(type,...args){return type.startsWith('webgl')?null:get.call(this,type,...args)}")
    failed = fallback.new_page()
    failed.goto(URL)
    failed.wait_for_selector('[data-motion-state=error]')
    before = failed.locator('[data-motion-date]').inner_text()
    failed.locator('[data-motion-next]').click()
    assert failed.locator('[data-motion-date]').inner_text() != before
    fallback.close()
    browser.close()
