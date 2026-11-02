"""Functional URL round-trip against local Docker; no storage writes."""
import json
import sys
from urllib.parse import urlencode, urlsplit, parse_qs
from pathlib import Path
from playwright.sync_api import sync_playwright

base = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:18080').rstrip('/')
with sync_playwright() as p:
    browser = p.chromium.launch(args=['--no-sandbox'])
    page = browser.new_page(viewport={'width': 1280, 'height': 900})
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    # Run the existing JS regressions in a real JS engine.
    for implementation, test in [('assets/js/planner.js', 'tests/planner-state.js'), ('assets/js/astro-map.js', 'tests/planner-map.js')]:
        page.evaluate('() => { ' + Path(implementation).read_text() + '\n' + Path(test).read_text() + ' }')
    state = {'v': 1, 'center': [40.74, -73.98], 'zoom': 14,
             'points': [[40.741, -73.981], [40.742, -73.982]], 'hidden': ['moon-set', 'sun-rise']}
    page.evaluate('() => { ' + Path('assets/js/planner.js').read_text() + """
      const valid = {v: 1, center: [0, 0], zoom: 12, points: [], hidden: []};
      if (!plannerReadMapState(JSON.stringify(valid))) throw Error('Valid state rejected');
      for (const bad of [null, {}, {...valid, v: 2}, {...valid, zoom: 20},
        {...valid, center: [91, 0]}, {...valid, points: [[0, 181]]},
        {...valid, points: Array(101).fill([0, 0])}, {...valid, hidden: ['unknown']}]) {
        if (plannerReadMapState(JSON.stringify(bad))) throw Error('Invalid state accepted');
      }
    }""")
    params = {'date': '2026-07-28', 'time': '18:04:23', 'lat': '40.7128', 'lon': '-74.006', 'plan': json.dumps(state)}
    requests = []
    page.on('request', lambda req: requests.append(req.url) if 'astronomy-directions.php?' in req.url else None)
    def ready(url):
        response = page.goto(url, wait_until='domcontentloaded')
        assert response.status == 200
        page.wait_for_selector('#planner-map-shell[data-map-state="updated"]', timeout=120000)
    ready(base + '/planificador.php?' + urlencode(params))
    assert page.locator('#planner-form').get_attribute('data-timezone') == 'America/New_York'
    assert page.locator('[name=time]').input_value() == '18:04:23'
    assert page.locator('.leaflet-marker-icon').count() == 3
    assert not page.locator('[data-layer-toggle=moon-set]').is_checked()
    query = parse_qs(urlsplit(requests[-1]).query)
    assert query['timezone'] == ['America/New_York'] and query['time'] == ['18:04:23']
    # Deterministic clipboard rejection exercises the manual-copy fallback.
    page.evaluate("Object.defineProperty(navigator, 'clipboard', {value: {writeText: async () => {throw Error('denied')}}, configurable: true})")
    page.locator('#planner-share').click()
    page.wait_for_selector('#planner-share-url', state='visible')
    shared = page.locator('#planner-share-url').input_value()
    shared_query = parse_qs(urlsplit(shared).query)
    roundtrip = json.loads(shared_query['plan'][0])
    assert roundtrip['zoom'] == state['zoom'] and set(roundtrip['hidden']) == set(state['hidden'])
    for actual, expected in zip([roundtrip['center']] + roundtrip['points'], [state['center']] + state['points']):
        assert all(abs(a - b) < 0.0001 for a, b in zip(actual, expected)), (actual, expected)
    page.evaluate("Object.defineProperty(navigator, 'clipboard', {value: {writeText: async text => {window.copiedPlan = text}}, configurable: true})")
    page.locator('#planner-share').click()
    page.wait_for_function("window.copiedPlan !== undefined")
    assert page.evaluate('window.copiedPlan') == shared
    assert page.locator('#planner-share-fallback').is_hidden()
    ready(shared)
    assert page.locator('.leaflet-marker-icon').count() == 3
    # References and date remain editable after opening the link.
    page.locator('.leaflet-marker-icon').nth(1).click()
    assert page.locator('.leaflet-marker-icon').count() == 2
    page.locator('[name=time]').fill('19:05:24')
    page.locator('#planner-submit').click()
    page.wait_for_selector('#planner-map-shell[data-map-state="updated"]')
    assert parse_qs(urlsplit(requests[-1]).query)['time'] == ['19:05:24']
    page.locator('#planner-add-reference').click()
    page.locator('[data-directions-map]').click(position={'x': 220, 'y': 160})
    assert page.locator('.leaflet-marker-icon').count() == 3
    for width in [390, 1280]:
        page.set_viewport_size({'width': width, 'height': 900})
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), width
    # Bad/partial inputs must leave a usable page.
    ready(base + '/planificador.php?date=invalid&time[]=bad&lat=999&lon=no&plan=%7Bbad')
    assert page.locator('#planner-share-status').inner_text()
    assert page.locator('.leaflet-marker-icon').count() == 1
    ready(base + '/planificador.php')
    assert page.locator('.leaflet-marker-icon').count() == 1
    assert not errors, errors
    browser.close()
print('Planificador: regresiones, reconstrucción URL, zona horaria, referencias editables, fallback, parámetros inválidos y responsive OK')
