"""Local browser regression: python tests/lunar-globe-browser.py [base_url]."""
import json
import math
import os
import sys
from pathlib import Path
from datetime import datetime
from urllib.parse import urlencode
from playwright.sync_api import sync_playwright

base = sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:18080'
artifacts = Path('/tmp/lunar-globe-captures')
artifacts.mkdir(exist_ok=True)
def assert_observational_view(page):
    root = page.locator('[data-lunar-globe]')
    geometry = json.loads(page.locator('[data-globe-geometry]').text_content())
    poles = page.locator('.lunar-globe__pole').evaluate_all('(labels) => labels.map(e => [Number(e.dataset.projectedX), Number(e.dataset.projectedY)])')
    north, south = poles
    actual = math.degrees(math.atan2(north[0] - south[0], south[1] - north[1]))
    expected = geometry['orientation']['lunar_north_screen_angle_degrees']
    assert abs((actual - expected + 180) % 360 - 180) < 1e-7
    direction = json.loads(root.get_attribute('data-subobserver-direction'))
    expected_direction = geometry['surface_geometry']['subobserver']['body_fixed_unit_vector']
    assert max(abs(a - expected_direction[key]) for a, key in zip(direction, ['x', 'y', 'z'])) < 1e-8, 'Both libration coordinates must match the engine'

with sync_playwright() as p:
    options = {'args': ['--no-sandbox', '--enable-unsafe-swiftshader']}
    if os.environ.get('CHROMIUM_EXECUTABLE'):
        options['executable_path'] = os.environ['CHROMIUM_EXECUTABLE']
    browser = p.chromium.launch(**options)
    for width, height in [(1000, 560), (390, 560), (320, 560), (740, 360)]:
        page = browser.new_page(viewport={'width': width, 'height': height})
        errors = []
        page.on('pageerror', lambda error: errors.append(str(error)))
        response = page.goto(base + '/embeds/globo-lunar.php')
        assert response.status == 200
        assert 'noindex' in response.headers['x-robots-tag']
        root = page.locator('[data-lunar-globe]')
        page.wait_for_selector('[data-state=ready]')
        geometry = json.loads(page.locator('[data-globe-geometry]').text_content())
        assert_observational_view(page)
        angle = root.get_attribute('data-angle')
        page.wait_for_timeout(350)
        assert root.get_attribute('data-angle') == angle, 'Must start stationary'
        button = page.get_by_role('button', name='Iniciar rotación')
        button.click()
        page.wait_for_timeout(600)
        assert float(root.get_attribute('data-angle')) > float(angle)
        page.get_by_role('button', name='Pausar rotación').click()
        stopped = root.get_attribute('data-angle')
        page.wait_for_timeout(250)
        assert root.get_attribute('data-angle') == stopped
        view = page.locator('[data-globe-view]')
        yaw = root.get_attribute('data-yaw')
        box = view.bounding_box()
        page.mouse.move(box['x'] + box['width'] / 2, box['y'] + box['height'] / 2)
        page.mouse.down()
        page.mouse.move(box['x'] + box['width'] / 2 + 50, box['y'] + box['height'] / 2 + 20, steps=5)
        page.mouse.up()
        assert root.get_attribute('data-yaw') != yaw
        assert root.get_attribute('data-angle') == stopped, 'Camera drag must not spin the Moon'
        view.focus()
        view.press('ArrowRight')
        assert root.get_attribute('data-yaw') != yaw
        for _ in range(10):
            page.get_by_role('button', name='Acercar cámara').click()
        assert float(root.get_attribute('data-zoom')) == 1.15
        page.get_by_role('button', name='Volver a mi vista').click()
        assert float(root.get_attribute('data-zoom')) == 1
        assert root.get_attribute('data-angle') == angle, 'Restore must also undo illustrative rotation'
        assert root.get_attribute('data-yaw') == '0'
        assert_observational_view(page)
        assert page.get_by_role('button', name='Iniciar rotación').get_attribute('aria-pressed') == 'false'
        for label in page.locator('.lunar-globe__pole').all():
            bounds = label.bounding_box()
            assert bounds['x'] >= 0 and bounds['x'] + bounds['width'] <= width
            assert bounds['y'] >= box['y'] and bounds['y'] + bounds['height'] < box['y'] + box['height']
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        assert not errors, errors
        page.screenshot(path=str(artifacts / f'{width}x{height}.png'))
        page.close()
    # Check actual projected poles and near-side libration for both observer hemispheres.
    for name, latitude, longitude, timezone in [
        ('Buenos-Aires', -34.6037, -58.3816, 'America/Argentina/Buenos_Aires'),
        ('London', 51.5074, -.1278, 'Europe/London'),
    ]:
        context = browser.new_context(viewport={'width': 390, 'height': 560}, has_touch=True)
        cookies = {'astro_latitude': str(latitude), 'astro_longitude': str(longitude),
                   'astro_elevation': '25', 'astro_timezone': timezone,
                   'astro_location_mode': 'manual', 'astro_location_name': name,
                   'astro_location_version': '2'}
        context.add_cookies([{'name': key, 'value': value, 'url': base} for key, value in cookies.items()])
        page = context.new_page()
        errors = []
        page.on('pageerror', lambda error: errors.append(str(error)))
        for index, instant in enumerate(['2026-10-19T00:00:00Z', '2026-10-19T03:00:00Z', '2026-06-01T00:00:00Z']):
            page.goto(base + '/embeds/globo-lunar.php?' + urlencode({'debug_now': instant}))
            page.locator('[data-state=ready]').wait_for()
            geometry = json.loads(page.locator('[data-globe-geometry]').text_content())
            assert datetime.fromisoformat(geometry['datetime']) == datetime.fromisoformat(instant), 'Local debug clock must be enabled for these deterministic cases'
            assert geometry['observer']['latitude'] == latitude
            assert geometry['observer']['longitude'] == longitude
            assert geometry['observer']['timezone'] == timezone
            assert_observational_view(page)
            root = page.locator('[data-lunar-globe]')
            original_angle = root.get_attribute('data-angle')
            view = page.locator('[data-globe-view]')
            touch = context.new_cdp_session(page)
            touch.send('Input.dispatchTouchEvent', {'type': 'touchStart', 'touchPoints': [{'x': 180, 'y': 240}]})
            touch.send('Input.dispatchTouchEvent', {'type': 'touchMove', 'touchPoints': [{'x': 240, 'y': 290}]})
            touch.send('Input.dispatchTouchEvent', {'type': 'touchEnd', 'touchPoints': []})
            touch.detach()
            assert root.get_attribute('data-yaw') != '0'
            page.get_by_role('button', name='Iniciar rotación').click()
            page.wait_for_timeout(200)
            page.get_by_role('button', name='Volver a mi vista').click()
            assert root.get_attribute('data-angle') == original_angle
            assert page.get_by_role('button', name='Iniciar rotación').get_attribute('aria-pressed') == 'false'
            assert_observational_view(page)
            page.screenshot(path=str(artifacts / f'{name}-{index}.png'))
        assert not errors, errors
        context.close()
    # Same sandbox permissions used by the controlled content renderer.
    page = browser.new_page()
    page.goto(base + '/embeds/globo-lunar.php')
    page.set_content(f'<iframe sandbox="allow-scripts allow-same-origin" src="{base}/embeds/globo-lunar.php" width="390" height="560"></iframe>')
    frame = page.frame_locator('iframe')
    frame.locator('[data-state=ready]').wait_for()
    frame.get_by_role('button', name='Iniciar rotación').click()
    assert frame.get_by_role('button', name='Pausar rotación').get_attribute('aria-pressed') == 'true'
    # WebGL failure must leave a useful message and disabled controls.
    page = browser.new_page()
    page.add_init_script("HTMLCanvasElement.prototype.getContext = () => null")
    page.goto(base + '/embeds/globo-lunar.php')
    page.locator('[data-state=error]').wait_for()
    assert page.locator('[data-globe-status]').is_visible()
    assert page.locator('button:enabled').count() == 0
    browser.close()
print('OK: stationary start, rotation/pause, independent camera, bounded zoom, responsive poles, Buenos Aires/London observational orientation and libration, touch/reset, sandbox and WebGL fallback')
