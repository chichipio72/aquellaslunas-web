"""Planner location, reference astronomy and desktop/mobile checks against local Docker.
Run in a Python environment with Playwright and Chromium. No database writes.
"""
import json
import sys
from pathlib import Path
from urllib.parse import parse_qs, urlencode, urlsplit
from playwright.sync_api import sync_playwright

base = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:18080').rstrip('/')
artifacts = Path('/tmp/aquellas-planner-captures')
artifacts.mkdir(exist_ok=True)
with sync_playwright() as p:
    browser = p.chromium.launch(args=['--no-sandbox'])
    context = browser.new_context(viewport={'width': 1280, 'height': 1000})
    context.add_init_script("""
      document.addEventListener('DOMContentLoaded', () => {
        const create = AstronomyMap.createObserverMap;
        AstronomyMap.createObserverMap = (...args) => {
          const result = create(...args);
          window.testPlannerMap = result.map;
          return result;
        };
      });
    """)
    page = context.new_page()
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    requests = []
    page.on('request', lambda req: requests.append(parse_qs(urlsplit(req.url).query)) if 'astronomy-directions.php?' in req.url else None)

    def updated():
        page.wait_for_selector('#planner-map-shell[data-map-state="updated"]', timeout=120000)

    def navigate(url):
        assert page.goto(url, wait_until='domcontentloaded').status == 200
        updated()
        intro = page.locator('[data-location-intro-close]')
        if intro.is_visible():
            intro.click()

    def clipboard_url():
        page.evaluate("Object.defineProperty(navigator, 'clipboard', {value: {writeText: async text => {window.sharedPlan = text}}, configurable: true})")
        page.locator('#planner-share').click()
        page.wait_for_function('window.sharedPlan !== undefined')
        return page.evaluate('window.sharedPlan')

    def lines():
        return page.evaluate("""() => {
          const result = [];
          window.testPlannerMap.eachLayer(layer => {
            if (layer.options?.className?.startsWith('planner-direction ')) {
              result.push([layer.options.className, layer.getLatLngs().map(p => [p.lat.toFixed(9), p.lng.toFixed(9)])]);
            }
          });
          return result;
        }""")

    navigate(base + '/planificador.php?date=2026-07-28&time=18:04:23')
    cookies = lambda: {c['name']: c['value'] for c in context.cookies() if c['name'].startswith('astro_')}
    original_cookies = cookies()
    assert page.locator('[name=planner-location-mode][value=usual]').is_checked()
    usual_lat = page.locator('#planner-form').get_attribute('data-usual-latitude')
    usual_lon = page.locator('#planner-form').get_attribute('data-usual-longitude')
    page.locator('[name=planner-location-mode][value=custom]').check()
    coords = page.locator('#planner-location-coordinates')
    coords.locator('[name=latitude]').fill('40.7128')
    coords.locator('[name=longitude]').fill('-74.006')
    with page.expect_navigation(wait_until='domcontentloaded'):
        coords.get_by_role('button', name='Usar coordenadas').click()
    updated()
    assert page.locator('#planner-form').get_attribute('data-timezone') == 'America/New_York'
    assert page.locator('#planner-form [name=time]').input_value() == '18:04:23'
    assert cookies() == original_cookies
    assert page.locator('[name=planner-location-mode][value=custom]').is_checked()

    # Reconstruct multiple observers. Each must have its own calculation and origin.
    state = {'v': 1, 'center': [40.725, -73.99], 'zoom': 13,
             'points': [[40.741, -73.981], [40.75, -73.95]], 'hidden': []}
    navigate(base + '/planificador.php?' + urlencode({'date': '2026-07-28', 'time': '18:04:23', 'lat': 40.7128, 'lon': -74.006, 'plan': json.dumps(state)}))
    assert page.locator('.planner-reference-marker').count() == 2
    assert page.locator('.leaflet-marker-icon:not(.planner-reference-marker)').count() == 1
    assert page.locator('.planner-direction--sun-set').count() == 3
    assert len(set(page.locator('.planner-direction--sun-set').evaluate_all('(ps) => ps.map(p => p.getAttribute("d"))'))) == 3
    for lat, lon in state['points']:
        assert any(float(q['latitude'][0]) == lat and abs(float(q['longitude'][0]) - lon) < 1e-8 for q in requests)
    assert page.locator('.planner-direction-outline').count() == 0
    assert page.locator('.planner-direction').evaluate_all(
        "ps => ps.every(p => Number(p.getAttribute('stroke-width')) <= 3)")
    assert page.locator('.planner-direction--sun-set').first.get_attribute('stroke') != page.locator('.planner-direction--moon-set').first.get_attribute('stroke')
    count = len(requests)
    page.locator('[data-layer-toggle=moon-set]').uncheck()
    assert page.locator('.planner-direction--moon-set').count() == 0
    assert len(requests) == count
    page.locator('[data-layer-toggle=moon-set]').check()
    assert page.locator('.planner-direction--moon-set').count() == 3

    # Change the moment: all three origins must be refreshed.
    before = lines()
    count = len(requests)
    page.locator('#planner-form [name=date]').fill('2026-07-29')
    page.locator('#planner-form [name=time]').fill('19:05:24')
    page.locator('#planner-submit').click()
    updated()
    assert len(requests) == count + 3
    assert all(q['date'] == ['2026-07-29'] and q['time'] == ['19:05:24'] for q in requests[count:])
    assert lines() != before

    # Dragging updates just the moved reference; cached origins are reused.
    marker = page.locator('.planner-reference-marker').first
    marker.scroll_into_view_if_needed()
    box = marker.bounding_box()
    count = len(requests)
    page.mouse.move(box['x'] + box['width'] / 2, box['y'] + box['height'] / 2)
    page.mouse.down()
    page.mouse.move(box['x'] + 80, box['y'] + 50, steps=12)
    page.mouse.up()
    updated()
    assert len(requests) == count + 1
    shared = clipboard_url()
    shared_state = json.loads(parse_qs(urlsplit(shared).query)['plan'][0])
    assert shared_state['points'][0] != state['points'][0]
    before = lines()
    navigate(shared)
    assert page.locator('.planner-reference-marker').count() == 2
    assert lines() == before
    assert cookies() == original_cookies

    # A failed reference calculation cannot silently present stale directions as updated.
    def unavailable_reference(route):
        query = parse_qs(urlsplit(route.request.url).query)
        if float(query['latitude'][0]) != 40.7128:
            route.fulfill(status=503, json={'error': 'Referencia temporalmente no disponible.'})
        else:
            route.continue_()
    page.route('**/astronomy-directions.php?*', unavailable_reference)
    page.locator('#planner-form [name=date]').fill('2026-07-30')
    page.locator('#planner-submit').click()
    page.wait_for_selector('#planner-map-shell[data-map-state="error"]')
    assert page.locator('#planner-error').is_visible()
    assert lines() == before
    page.unroute('**/astronomy-directions.php?*', unavailable_reference)
    page.locator('#planner-map-update').click()
    updated()
    assert page.locator('#planner-error').is_hidden()
    assert page.locator('.planner-direction--sun-set').count() == 3

    # Search uses the same Nominatim service as the general location picker.
    # Stub the external service only; page reload, geographic timezone and astronomy are real.
    page.route('https://nominatim.openstreetmap.org/search?*', lambda route: route.fulfill(json=[{'lat': '-34.6037', 'lon': '-58.3816'}]))
    page.locator('#planner-location-search [name=place]').fill('Buenos Aires')
    with page.expect_navigation(wait_until='domcontentloaded'):
        page.locator('#planner-location-search button').click()
    updated()
    assert page.locator('#planner-form').get_attribute('data-timezone') == 'America/Argentina/Buenos_Aires'
    assert page.locator('#planner-form [name=time]').input_value() == '19:05:24'
    assert page.locator('.planner-reference-marker').count() == 2
    assert cookies() == original_cookies
    # Return to habitual location, retaining the moment and references.
    with page.expect_navigation(wait_until='domcontentloaded'):
        page.locator('[name=planner-location-mode][value=usual]').check()
    updated()
    assert page.locator('#planner-form').get_attribute('data-latitude') == usual_lat
    assert page.locator('#planner-form').get_attribute('data-longitude') == usual_lon
    assert page.locator('.planner-reference-marker').count() == 2
    assert cookies() == original_cookies

    # Desktop and narrow touch view, over the Río de la Plata.
    water = {'v': 1, 'center': [-34.59, -58.34], 'zoom': 11,
             'points': [[-34.52, -58.3]], 'hidden': []}
    url = base + '/planificador.php?' + urlencode({'date': '2026-07-29', 'time': '19:05:24', 'lat': -34.59, 'lon': -58.34, 'plan': json.dumps(water)})
    navigate(url)
    for width in [1280, 390, 320]:
        page.set_viewport_size({'width': width, 'height': 950})
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), width
        for button in ['planner-use-now', 'planner-share', 'planner-add-reference']:
            assert page.locator('#' + button).evaluate('''b => {
              const s = getComputedStyle(b);
              return parseFloat(s.borderTopWidth) >= 1 && s.backgroundColor !== 'rgba(0, 0, 0, 0)' && b.getBoundingClientRect().height >= 44;
            }'''), (width, button)
        page.locator('.planner-controls').screenshot(path=str(artifacts / f'controls-{width}.png'))
        page.locator('#planner-map-shell').screenshot(path=str(artifacts / f'map-{width}.png'))
    # Touch map selection on mobile with a separate context.
    mobile = browser.new_context(viewport={'width': 390, 'height': 844}, is_mobile=True, has_touch=True)
    touch = mobile.new_page()
    touch.on('pageerror', lambda error: errors.append(str(error)))
    assert touch.goto(url, wait_until='domcontentloaded').status == 200
    touch.wait_for_selector('#planner-map-shell[data-map-state="updated"]', timeout=120000)
    intro = touch.locator('[data-location-intro-close]')
    if intro.is_visible(): intro.click()
    touch.locator('#planner-pick-location').tap()
    touch.locator('[data-directions-map]').scroll_into_view_if_needed()
    with touch.expect_navigation(wait_until='domcontentloaded'):
        touch.locator('[data-directions-map]').tap(position={'x': 170, 'y': 120})
    touch.wait_for_selector('#planner-map-shell[data-map-state="updated"]', timeout=120000)
    assert float(touch.locator('#planner-form').get_attribute('data-latitude')) != -34.59
    assert touch.locator('.planner-reference-marker').count() == 1
    assert touch.locator('#planner-form [name=time]').input_value() == '19:05:24'
    assert not errors, errors
    browser.close()
print('OK: ubicación independiente/coordenadas/búsqueda/mapa táctil, cookies intactas, astronomía de referencias, arrastre, fecha/hora, capas, URL y capturas 1280/390/320.')
