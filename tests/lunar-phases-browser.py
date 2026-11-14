"""Local browser checks: geometry, controls, holds, layouts and offline bundle."""
from datetime import datetime
import math
import os
from pathlib import Path
from playwright.sync_api import sync_playwright

BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:18080')
OUT = Path('/tmp/lunar-phases-checks')
OUT.mkdir(exist_ok=True)
with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.environ.get('CHROMIUM_EXECUTABLE'), args=['--no-sandbox'])
    page = browser.new_page()
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    requests = []
    page.on('request', lambda request: requests.append(request.url))
    page.goto(BASE + '/embeds/fases-lunares.php?autoplay=0&hemisphere=north')
    page.wait_for_function("!document.querySelector('button').disabled")
    assert all('?v=' in url for url in requests if '/assets/' in url), requests
    assert len(requests) == 3, requests  # Document + local CSS + local JS only.
    for angle in [0, 45, 90, 135, 180, 225, 270, 315, 360]:
        page.locator('input').evaluate("(el, a) => {el.value=a; el.dispatchEvent(new Event('input'));}", angle)
        state = page.evaluate("""() => {
          const root=document.querySelector('main');
          const lit=document.querySelector('[data-phase-lit]');
          let bright=0, disk=0;
          for(let y=-111;y<112;y+=2) for(let x=-111;x<112;x+=2) {
            if(x*x+y*y>112*112) continue;
            disk++;
            if(lit.isPointInFill(new DOMPoint(150+x,150+y))) bright++;
          }
          return {illumination:Number(root.dataset.illumination), area:bright/disk,
            moon:document.querySelector('[data-phase-moon]').getAttribute('transform'),
            name:document.querySelector('[data-phase-name]').textContent,
            left:lit.isPointInFill(new DOMPoint(80,150)),right:lit.isPointInFill(new DOMPoint(220,150))};
        }""")
        if angle % 90 == 0:
            expected = ['Mediodía','Atardecer','Medianoche','Amanecer'][int(angle / 90) % 4]
            assert page.locator('[data-phase-observer-caption]').inner_text() == 'Observador · ' + expected
            assert page.locator('[data-phase-observer]').get_attribute('visibility') == 'visible'
            # Feet remain on the surface, and observer-to-Moon line is radial.
            geometry = page.evaluate("""() => {
              const person=document.querySelector('[data-phase-observer]');
              const foot=new DOMPoint(0,0).matrixTransform(person.transform.baseVal.consolidate().matrix);
              const line=document.querySelector('[data-phase-observer-line]');
              return {x:foot.x,y:foot.y,x2:Number(line.getAttribute('x2')),y2:Number(line.getAttribute('y2'))};
            }""")
            assert abs(geometry['x'] - (190+28*math.cos(math.radians(angle)))) < .001
            assert abs(geometry['y'] - (170-28*math.sin(math.radians(angle)))) < .001
            assert abs(geometry['x2'] - (190+96*math.cos(math.radians(angle)))) < .001
            assert abs(geometry['y2'] - (170-96*math.sin(math.radians(angle)))) < .001
        else:
            assert page.locator('[data-phase-observer]').get_attribute('visibility') == 'hidden'
            assert page.locator('[data-phase-observer-caption]').inner_text() == ''
        fraction = (1 - math.cos(math.radians(angle))) / 2
        assert abs(state['illumination'] - fraction) < 1e-10
        assert abs(state['area'] - fraction) < .015, (angle, state)
        if angle == 90:
            assert state['right'] and not state['left'] and state['name'] == 'Cuarto creciente'
        if angle == 270:
            assert state['left'] and not state['right'] and state['name'] == 'Cuarto menguante'
        if angle == 0:
            assert state['area'] == 0 and state['name'] == 'Luna nueva'
    # Automatic default location is Buenos Aires; southern presentation flips
    # only the observed disk, preserving phase, illumination and orbital geometry.
    south = browser.new_page()
    south.goto(BASE + '/embeds/fases-lunares.php?autoplay=0&angle=90')
    south.wait_for_function("!document.querySelector('button').disabled")
    assert south.locator('main').get_attribute('data-hemisphere') == 'south'
    assert south.locator('[data-phase-hemisphere]').inner_text() == 'hemisferio sur'
    for angle, left in [(90,True),(270,False)]:
        south.locator('input').evaluate("(el,a)=>{el.value=a;el.dispatchEvent(new Event('input'));}",angle)
        assert south.locator('[data-phase-lit]').evaluate('(el)=>el.isPointInFill(new DOMPoint(80,150))') == left
        assert south.locator('[data-phase-lit]').evaluate('(el)=>el.isPointInFill(new DOMPoint(220,150))') != left
        assert abs(float(south.locator('main').get_attribute('data-illumination'))-.5)<1e-10
    south.close()
    for width, height in [(1200,600),(800,450),(390,844),(320,480),(844,390),(600,600),(280,560)]:
        page.set_viewport_size({'width':width, 'height':height})
        layout = page.evaluate("""() => {
          const figures=[...document.querySelectorAll('figure')].map(el=>el.getBoundingClientRect().toJSON());
          return {w:document.documentElement.scrollWidth,h:document.documentElement.scrollHeight,figures,
            controls:document.querySelector('button').getBoundingClientRect().toJSON(),
            footer:document.querySelector('footer').getBoundingClientRect().toJSON()};
        }""")
        assert layout['w'] <= width and layout['h'] <= height, (width,height,layout)
        assert layout['controls']['height'] >= 44 and layout['footer']['bottom'] <= height
        a,b=layout['figures']
        assert (b['x'] >= a['right']) if width>height else (b['y'] >= a['bottom'])
        assert all(f['height'] > 60 for f in layout['figures'])
        page.screenshot(path=str(OUT / f'{width}x{height}.png'))
        if (width,height) in [(320,480),(1200,600)]:
            for cardinal in [0,90,180,270]:
                page.locator('input').evaluate("(el,a)=>{el.value=a;el.dispatchEvent(new Event('input'));}",cardinal)
                assert page.locator('[data-phase-observer-caption]').is_visible()
                assert page.locator('[data-phase-observer]').is_visible()
                page.screenshot(path=str(OUT / f'observer-{width}x{height}-{cardinal}.png'))
            page.locator('input').evaluate("el=>{el.value=360;el.dispatchEvent(new Event('input'));}")

    # Drag using the actual transformed SVG coordinates, including touch-sized target.
    page.set_viewport_size({'width':1000,'height':600})
    page.locator('input').evaluate("el=>{el.value=0;el.dispatchEvent(new Event('input'));}")
    coords = page.evaluate("""() => {
      const m=document.querySelector('[data-phase-orbit]').getScreenCTM();
      return [[302,170],[190,58]].map(([x,y])=>new DOMPoint(x,y).matrixTransform(m).toJSON());
    }""")
    page.mouse.move(coords[0]['x'],coords[0]['y']); page.mouse.down()
    page.mouse.move(coords[1]['x'],coords[1]['y']); page.mouse.up()
    assert abs(float(page.locator('main').get_attribute('data-angle'))-90) < .01
    # Deterministic animation: dwell at each cardinal phase, continuous forward wrap.
    page.clock.install(time=datetime(2026, 11, 8, 12, 0, 0))
    page.clock.pause_at(datetime(2026, 11, 8, 12, 0, 1))
    page.goto(BASE + '/embeds/fases-lunares.php?speed=4')
    page.wait_for_function("!document.querySelector('button').disabled")
    for target in [0,90,180,270,360]:
        for _ in range(250):
            if abs(float(page.locator('main').get_attribute('data-angle'))-target) < .001:
                break
            page.clock.run_for(32)
        else:
            raise AssertionError(('Cardinal phase never reached', target))
        assert page.locator('[data-phase-observer]').get_attribute('visibility') == 'visible'
        frozen = page.locator('main').get_attribute('data-angle')
        page.clock.run_for(500)
        assert page.locator('main').get_attribute('data-angle') == frozen, target
        page.clock.run_for(600)
        assert page.locator('[data-phase-observer]').get_attribute('visibility') == 'hidden'
        assert page.locator('[data-phase-observer-line]').get_attribute('visibility') == 'hidden'
    page.get_by_role('button', name='Pausar', exact=True).click()
    frozen = page.locator('main').get_attribute('data-angle')
    page.clock.run_for(2000)
    assert page.locator('main').get_attribute('data-angle') == frozen
    assert not errors, errors
    # Existing article container and sandbox: no custom height protocol needed.
    host = browser.new_page()
    for width in [1200,390,320]:
        host.set_viewport_size({'width':width,'height':900})
        host.set_content(f'<link rel="stylesheet" href="{BASE}/assets/css/styles.css"><div class="content-embed"><iframe src="{BASE}/embeds/fases-lunares.php?autoplay=0" sandbox="allow-scripts allow-same-origin allow-top-navigation-by-user-activation"></iframe></div>')
        embedded = host.frames[1]
        embedded.wait_for_function("!document.querySelector('button').disabled")
        assert embedded.evaluate('document.documentElement.scrollHeight<=innerHeight && document.documentElement.scrollWidth<=innerWidth')
    mobile = browser.new_context(viewport={'width':390,'height':844}, is_mobile=True, has_touch=True, reduced_motion='reduce')
    touch = mobile.new_page()
    touch.goto(BASE + '/embeds/fases-lunares.php')
    touch.wait_for_function("!document.querySelector('button').disabled")
    assert touch.get_by_role('button', name='Reproducir', exact=True).is_visible()
    box = touch.locator('input').bounding_box()
    touch.touchscreen.tap(box['x']+box['width']/2, box['y']+box['height']/2)
    assert 140 < float(touch.locator('main').get_attribute('data-angle')) < 220
    touch.get_by_role('button', name='Reproducir', exact=True).tap()
    assert touch.get_by_role('button', name='Pausar', exact=True).is_visible()
    mobile.close()
    # Bundle is also loadable without PHP/network (same relative file layout).
    offline = browser.new_context(offline=True)
    local = offline.new_page()
    local.goto(Path('embeds/fases-lunares.html').resolve().as_uri() + '?autoplay=0&hemisphere=south')
    local.wait_for_function("!document.querySelector('button').disabled")
    local.locator('input').evaluate("el=>{el.value=180;el.dispatchEvent(new Event('input'));}")
    assert local.locator('[data-phase-name]').inner_text() == 'Luna llena'
    assert local.locator('main').get_attribute('data-hemisphere') == 'south'
    browser.close()
print(f'Fases lunares: OK. Capturas: {OUT}')
