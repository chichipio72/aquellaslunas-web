"""Read-only local HTTP/browser checks; artifacts in /tmp, no DB or astronomy calls."""
import hashlib
import json
import base64
import math
import os
from pathlib import Path
from playwright.sync_api import sync_playwright

BASE = 'http://127.0.0.1:18080/local-tools/eclipse-solar-2026/'
SOURCE = os.environ.get('ECLIPSE_SOURCE','alsg')
PAGE = BASE + '?source=' + SOURCE
OUT = Path('/tmp/eclipse-experiment-browser-' + SOURCE)
OUT.mkdir(exist_ok=True)

with sync_playwright() as p:
    options = {'args': ['--no-sandbox']}
    if os.environ.get('CHROMIUM_EXECUTABLE'):
        options['executable_path'] = os.environ['CHROMIUM_EXECUTABLE']
    browser = (p.chromium.connect_over_cdp(os.environ['BROWSER_CDP'])
               if os.environ.get('BROWSER_CDP') else p.chromium.launch(**options))
    original_contexts = list(browser.contexts)
    request = browser.new_context().request
    for query in ['file=../../.env', 'file[]=animation', 'file=generate', 'file=']:
        assert request.get(BASE + 'data.php?' + query).status == 404, query
    assert request.post(BASE + 'data.php?file=animation').status == 405
    assert request.get(BASE + 'solar.php').status == 405
    for dates in [[], ['2025-08-12T17:46:00Z'], ['2026-08-12T25:00:00Z'], ['2026-08-12T17:46:00Z', '2026-08-12T17:47:00Z']]:
        assert request.post(BASE + 'solar.php', data={'instants': dates}).status == 400
    # Independent offline Skyfield/DE421 apparent Sun, ITRS, normalized; sampled
    # 2026-11-25 from the existing API container. This is not a full-epoch accuracy claim.
    solar_references = [
        ('15:00:00', [.6983887984415829, -.6683477718205104, .2560553497075998]),
        ('18:00:00', [.02115531660000223, -.9665994896953425, .25541706892895166]),
        ('20:00:00', [-.46508607545843716, -.847746765124894, .2549909108869307]),
    ]
    for clock, reference in solar_references:
        response = request.post(BASE + 'solar.php', data={'instants': ['2026-08-12T' + clock + 'Z']})
        assert response.status == 200
        direction = response.json()['samples'][0]['direction_earth_fixed']
        values = [direction[k] for k in ['x', 'y', 'z']]
        assert abs(sum(v*v for v in values) - 1) < 1e-8
        degrees = math.degrees(math.acos(max(-1, min(1, sum(x*y for x,y in zip(values, reference))))))
        assert degrees < .01, (clock, degrees)
    assert request.get('http://127.0.0.1:18080/storage/experimental-data/solar-eclipse-2026-08-12/animation.json.gz').status == 403
    manifest = request.get(BASE + 'data.php?file=manifest').json()
    for key, filename in [('animation', 'animation.json.gz'), ('paths', 'paths.geojson.gz')]:
        for encoding in ['gzip', 'identity', 'gzip;q=0']:
            response = request.get(BASE + f'data.php?file={key}', headers={'Accept-Encoding': encoding})
            assert response.status == 200
            # Playwright decodes HTTP Content-Encoding automatically.
            body = response.body()
            if key == 'animation' and encoding == 'gzip': animation = json.loads(body)
            source_hash = manifest['output\\' + filename.removesuffix('.gz')]['sha256']
            assert hashlib.sha256(body).hexdigest() == source_hash, (key, encoding)
            assert response.headers['cache-control'] == 'no-store'
            assert response.headers['x-content-type-options'] == 'nosniff'
        assert request.head(BASE + f'data.php?file={key}').body() == b''

    selected_widths = {int(value) for value in os.environ.get('ECLIPSE_TEST_WIDTHS', '1440,390,320').split(',')}
    for width, height in [(1440, 1000), (390, 844), (320, 568)]:
        if width not in selected_widths:
            continue
        page = browser.new_page(viewport={'width': width, 'height': height},
                                is_mobile=width < 600, has_touch=width < 600)
        errors, failed = [], []
        page.on('pageerror', lambda error: errors.append(str(error)))
        page.on('console', lambda message: errors.append(message.text) if message.type == 'error' else None)
        page.on('response', lambda response: failed.append(response.url) if response.status >= 400 else None)
        page.goto(PAGE)
        page.wait_for_selector('[data-state="ready"]', timeout=60000)
        assert page.locator('.experiment').get_attribute('data-frame') == '334'
        initial_sun = page.locator('.experiment').get_attribute('data-sun-direction')
        assert abs(sum(x*x for x in json.loads(initial_sun))-1) < .00001
        assert '17:46:00' in page.locator('#instant').inner_text()
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        assert page.locator('#eclipse-map canvas').count() == 1
        assert page.locator('.leaflet-container, .leaflet-image-layer').count() == 0
        assert int(page.locator('.experiment').get_attribute('data-mask-width')) >= 2048
        slider = page.locator('#timeline')
        def seek(index):
            slider.evaluate('(element, index) => {element.value=index; element.dispatchEvent(new Event("input", {bubbles:true}));}', index)
            assert page.locator('.experiment').get_attribute('data-frame') == str(index)
        for index in [0, 138, 200, 280, 333, 400, 550, 719]:
            seek(index)
            assert page.locator('#play').inner_text() == 'Reproducir'
            if index in [138, 200, 333]:
                page.locator('#eclipse-map').screenshot(path=str(OUT / f'map-{width}-{index}.png'))
        page.locator('#previous').click()
        assert page.locator('.experiment').get_attribute('data-frame') == '718'
        page.locator('#next').click()
        assert page.locator('.experiment').get_attribute('data-frame') == '719'
        page.locator('#maximum').click()
        page.locator('#speed').select_option('600')
        page.locator('#play').click()
        page.wait_for_timeout(400)
        page.locator('#play').click()
        paused = page.locator('.experiment').get_attribute('data-frame')
        assert int(paused) > 334
        assert initial_sun != page.locator('.experiment').get_attribute('data-sun-direction')
        page.wait_for_timeout(200)
        assert page.locator('.experiment').get_attribute('data-frame') == paused
        # Explore the globe without modifying the current astronomical frame.
        page.locator('#maximum').click()
        map_box = page.locator('#eclipse-map')
        map_box.scroll_into_view_if_needed()
        assert page.locator('.leaflet-control-zoom, #overview, #world').count() == 0
        initial_view = page.locator('.experiment').get_attribute('data-view')
        before = map_box.screenshot()
        box = map_box.bounding_box()
        x, y = box['x'] + box['width'] / 2, box['y'] + box['height'] / 2
        page.mouse.move(x, y)
        page.mouse.down()
        page.mouse.move(x - 100, y + 30, steps=6)
        page.mouse.up()
        page.wait_for_timeout(300)
        assert initial_view != page.locator('.experiment').get_attribute('data-view')
        assert before != map_box.screenshot(), 'Rotation must visibly move the globe'
        assert page.locator('.experiment').get_attribute('data-frame') == '334'
        if width < 600:
            cdp = page.context.new_cdp_session(page)
            prior_touch = page.locator('.experiment').get_attribute('data-view')
            cdp.send('Input.dispatchTouchEvent', {'type': 'touchStart', 'touchPoints': [{'x': x, 'y': y}]})
            for offset in [10, 30, 60]:
                cdp.send('Input.dispatchTouchEvent', {'type': 'touchMove', 'touchPoints': [{'x': x - offset, 'y': y}]})
            cdp.send('Input.dispatchTouchEvent', {'type': 'touchEnd', 'touchPoints': []})
            page.wait_for_timeout(300)
            assert prior_touch != page.locator('.experiment').get_attribute('data-view'), 'Touch must rotate globe'
            cdp.detach()
        page.locator('#zoom-in').click()
        page.wait_for_timeout(200)
        assert float(page.locator('.experiment').get_attribute('data-view').split(',')[2]) > 1
        page.locator('#reset-view').click()
        page.wait_for_timeout(200)
        assert page.locator('.experiment').get_attribute('data-view') == initial_view
        # Country-scale zoom: point the camera at the supplied central location,
        # then enlarge projection without moving the camera inside Earth.
        target_lon, target_lat = animation['frames'][334]['center']
        page.mouse.move(x, y)
        page.mouse.down()
        page.mouse.move(x - (target_lon + 30) / .35, y + (target_lat - 57) / .35, steps=3)
        page.mouse.up()
        page.locator('#zoom-in').evaluate("button => {for(let i=0;i<15;i++) button.click();}")
        page.wait_for_timeout(300)
        assert float(page.locator('.experiment').get_attribute('data-view').split(',')[2]) == 24
        assert float(page.locator('.experiment').get_attribute('data-camera-distance')) > 1
        assert page.locator('.experiment').get_attribute('data-frame') == '334'
        closeup = map_box.screenshot(path=str(OUT / f'regional-{width}.png'))
        pixel = page.evaluate("""async url => {
          const image = new Image(); image.src=url; await image.decode();
          const c=document.createElement('canvas'); c.width=image.width;c.height=image.height;
          const ctx=c.getContext('2d');ctx.drawImage(image,0,0);
          return Array.from(ctx.getImageData(Math.floor(c.width/2),Math.floor(c.height/2),1,1).data);
        }""", 'data:image/png;base64,' + base64.b64encode(closeup).decode())
        assert max(pixel[:3]) < 100, ('Core center must remain dark with 8% transparency', pixel)
        page.locator('#umbra').uncheck()
        page.wait_for_timeout(100)
        assert closeup != map_box.screenshot(), 'Umbra layer must affect regional view'
        page.locator('#umbra').check()
        page.locator('#zoom-out').evaluate("button => {for(let i=0;i<30;i++) button.click();}")
        page.wait_for_timeout(200)
        assert float(page.locator('.experiment').get_attribute('data-view').split(',')[2]) == .5
        page.locator('#reset-view').click()
        page.wait_for_timeout(200)
        assert page.locator('.experiment').get_attribute('data-view') == initial_view
        # Same camera, different supplied samples: shadow itself must move.
        seek(280)
        page.wait_for_timeout(100)
        shadow_before = map_box.screenshot()
        seek(400)
        page.wait_for_timeout(100)
        assert shadow_before != map_box.screenshot(), 'Temporal samples must move shadow'
        assert page.locator('.experiment').get_attribute('data-view') == initial_view
        seek(334)
        for layer in ['umbra', 'penumbra', 'partial', 'central', 'totality', 'cities', 'relief']:
            control = page.locator(f'[data-layer="{layer}"]')
            control.uncheck()
            control.check()
        page.locator('#cities').uncheck()
        # Smooth following changes camera only, preserves zoom, and supports
        # penumbra-only samples without inventing an astronomical shadow center.
        follow = page.locator('#follow-shadow')
        seek(200)
        follow.click()
        assert follow.get_attribute('aria-pressed') == 'true'
        assert page.locator('.experiment').get_attribute('data-follow-mode') == 'penumbra'
        wait_focused = """() => {
          const r=document.querySelector('.experiment'), t=JSON.parse(r.dataset.followTarget || 'null');
          if (!t) return false;
          const [lon,lat]=r.dataset.view.split(',').map(Number).map(x=>x*Math.PI/180);
          const p=[Math.cos(lat)*Math.cos(lon),Math.sin(lat),-Math.cos(lat)*Math.sin(lon)];
          return p.reduce((sum,x,i)=>sum+x*t[i],0)>.99999;
        }"""
        page.wait_for_function(wait_focused, timeout=10000)
        assert page.locator('.experiment').get_attribute('data-frame') == '200'
        map_box.screenshot(path=str(OUT / f'follow-penumbra-{width}.png'))
        page.locator('#zoom-in').evaluate("b => {for(let i=0;i<15;i++) b.click();}")
        seek(334)
        page.wait_for_function(wait_focused, timeout=10000)
        assert page.locator('.experiment').get_attribute('data-follow-mode') == 'center'
        assert float(page.locator('.experiment').get_attribute('data-view').split(',')[2]) == 24
        page.locator('#play').click()
        page.wait_for_timeout(300)
        page.locator('#play').click()
        assert int(page.locator('.experiment').get_attribute('data-frame')) > 334
        assert follow.get_attribute('aria-pressed') == 'true'
        assert float(page.locator('.experiment').get_attribute('data-view').split(',')[2]) == 24
        # Turning off follows no future samples and does not reset orientation/zoom.
        follow.click()
        manual_view = page.locator('.experiment').get_attribute('data-view')
        seek(550)
        page.wait_for_timeout(200)
        assert page.locator('.experiment').get_attribute('data-view') == manual_view
        # No footprint at all: keep the current direction, with explicit status.
        seek(0)
        follow.click()
        assert page.locator('.experiment').get_attribute('data-follow-mode') == 'none'
        page.wait_for_timeout(200)
        assert page.locator('.experiment').get_attribute('data-view') == manual_view
        # Manual input takes over from follow, without changing the data instant.
        map_box.scroll_into_view_if_needed()
        bounds=map_box.bounding_box()
        page.mouse.click(bounds['x']+bounds['width']/2,bounds['y']+bounds['height']/2)
        assert follow.get_attribute('aria-pressed') == 'false'
        assert page.locator('.experiment').get_attribute('data-frame') == '0'
        page.locator('#reset-view').click()
        pen_only=[i for i,f in enumerate(animation['frames']) if f['penumbra'] and not f['umbra_antumbra'] and not f['center']]
        for contact_index in [pen_only[0], pen_only[-1]]:
            seek(contact_index)
            follow.click()
            assert page.locator('.experiment').get_attribute('data-follow-mode') == 'penumbra'
            page.wait_for_function(wait_focused, timeout=10000)
            follow.click()
        page.locator('#reset-view').click()
        seek(334)
        assert page.locator('.experiment').get_attribute('data-sun-direction') == initial_sun
        # Explore the night side; bright map is never camera-relative anymore.
        map_box.focus()
        for _ in range(15): page.keyboard.press('ArrowRight')
        for _ in range(9): page.keyboard.press('ArrowDown')
        page.wait_for_timeout(200)
        assert page.locator('.experiment').get_attribute('data-sun-direction') == initial_sun
        map_box.screenshot(path=str(OUT / f'night-{width}.png'))
        page.locator('#reset-view').click()
        page.wait_for_timeout(200)
        map_box.screenshot(path=str(OUT / f'world-{width}.png'))
        page.evaluate('getSelection().removeAllRanges()')
        page.screenshot(path=str(OUT / f'page-{width}.png'), full_page=True)
        assert not errors, errors
        assert not failed, failed
        print(f'PASS browser {width}x{height}: controls, layers, frames, 3D globe, mouse/touch rotation, zoom, moving shadows, solar lighting, penumbra/center follow, manual takeover, layout; no JS/HTTP errors', flush=True)
        page.close()

    page = browser.new_page(viewport={'width': 1200, 'height': 900})
    page.goto(PAGE)
    page.wait_for_selector('[data-state="ready"]', timeout=60000)
    page.locator('#timeline').evaluate("e => {e.value=200; e.dispatchEvent(new Event('input'));}")
    for width in [768, 390, 320, 1440]:
        page.set_viewport_size({'width': width, 'height': 900})
        page.wait_for_timeout(300)
        assert page.locator('.experiment').get_attribute('data-frame') == '200'
        assert page.evaluate("document.querySelector('#eclipse-map canvas').clientWidth === document.querySelector('#eclipse-map').clientWidth")
    page.close()
    print('PASS resize: globe canvas fits and current sample preserved')

    # Module helper: seam edges omitted while original geometry remains untouched.
    page = browser.new_page()
    page.goto(PAGE)
    page.wait_for_selector('[data-state="ready"]', timeout=60000)
    result = page.evaluate("""async () => {
      const {boundaryLines} = await import(document.querySelector('script[type="module"]').src);
      const data = await (await fetch('data.php?file=animation')).json();
      let edges=0;
      for (const frame of data.frames) for (const geometry of [frame.penumbra, frame.umbra_antumbra]) {
        if (!geometry) continue;
        const before=JSON.stringify(geometry);
        for (const line of boundaryLines(geometry)) for (let i=1;i<line.length;i++) {
          const a=line[i-1], b=line[i]; edges++;
          if (Math.abs(a[1]-b[1])>180) throw Error('Unsplit antimeridian');
          if (Math.abs(a[1])===180 && Math.abs(b[1])===180) throw Error('Seam stroke');
        }
        if (JSON.stringify(geometry)!==before) throw Error('Mutated source geometry');
      }
      return edges;
    }""")
    assert result > 1000
    assert page.locator('.experiment').get_attribute('data-state') == 'ready'
    print(f'PASS all-frame boundary scan: {result} edges, original geometry preserved')
    # Fail visibly, keep transport disabled when either data resource is absent.
    page = browser.new_page()
    page.route('**/data.php?file=' + ('alsg' if SOURCE == 'alsg' else 'animation'), lambda route: route.fulfill(status=503, body='{}'))
    page.goto(PAGE)
    page.wait_for_selector('[data-state="error"]')
    assert page.locator('#play').is_disabled()
    assert 'No se pudo' in page.locator('#load-status').inner_text()
    print('PASS missing-data state, controlled endpoint and original payload hashes')
    page = browser.new_page()
    page.add_init_script("""const originalGetContext = HTMLCanvasElement.prototype.getContext;
      HTMLCanvasElement.prototype.getContext = function(type, ...args) {
        return type.startsWith('webgl') ? null : originalGetContext.call(this, type, ...args);
      };""")
    page.goto(PAGE)
    page.wait_for_selector('[data-state="error"]')
    assert 'WebGL' in page.locator('#load-status').inner_text()
    assert page.locator('#play').is_disabled()
    assert page.locator('.leaflet-container, #eclipse-map img').count() == 0
    print('PASS no-WebGL state: explicit error, no silent 2D fallback')
    for context in browser.contexts:
        # Only contexts created by this test; an attached browser may have an existing tab.
        if context not in original_contexts:
            context.close()
    browser.close()
