"""Local Moon forecast integration: python tests/moon-visibility-browser.py [base_url]."""
import os
import sys
from pathlib import Path
from urllib.parse import urlencode
from playwright.sync_api import sync_playwright

base = sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:18080'
artifacts = Path('/tmp/moon-visibility-captures')
artifacts.mkdir(exist_ok=True)
with sync_playwright() as p:
    options = {'args': ['--no-sandbox', '--enable-unsafe-swiftshader']}
    if os.environ.get('CHROMIUM_EXECUTABLE'):
        options['executable_path'] = os.environ['CHROMIUM_EXECUTABLE']
    browser = p.chromium.launch(**options)
    context = browser.new_context()
    context.add_cookies([
        {'name': name, 'value': value, 'url': base}
        for name, value in {
            'astro_latitude': '-34.6037', 'astro_longitude': '-58.3816', 'astro_elevation': '25',
            'astro_timezone': 'America/Argentina/Buenos_Aires', 'astro_location_mode': 'manual',
            'astro_location_name': 'Buenos Aires', 'astro_location_version': '2',
        }.items()
    ])
    # Avoid external weather/analytics in this local presentation test.
    context.route('**/*', lambda route: route.continue_() if route.request.url.startswith(base) else route.abort())
    page = context.new_page()
    for width in [1440, 768, 390, 320]:
        page.set_viewport_size({'width': width, 'height': 1000})
        rendered = []
        for filename, card in [('index.php', '.home-v2-moon'), ('cielo-de-hoy.php', '.today-summary')]:
            response = page.goto(base + '/' + filename + '?' + urlencode({'debug_now': '2026-11-09T04:00:00Z'}), wait_until='domcontentloaded')
            assert response.status == 200
            block = page.locator(card + ' .moon-next-visibility')
            block.wait_for()
            assert block.locator('.moon-next-visibility__interval').inner_text().startswith('Mar 10 nov, de 19:30 a 20:55')
            assert block.locator('.moon-next-visibility__detail').inner_text() == 'Difícil de distinguir al principio · Baja al oeste'
            rendered.append(block.inner_text())
            assert block.evaluate('(e) => !!(e.compareDocumentPosition(e.parentElement.querySelector(".moon-horizon-heading")) & Node.DOCUMENT_POSITION_FOLLOWING)')
            # The existing local diagnostics table can overflow; scope this regression to the changed card.
            assert page.locator(card).evaluate('(e) => e.scrollWidth <= e.clientWidth + 1'), f'Card overflow: {filename} {width}'
            box = block.bounding_box()
            assert box['x'] >= 0 and box['x'] + box['width'] <= width + 1
            summary = page.locator(card + (' .home-v2-situation' if filename == 'index.php' else ' .today-lead')).inner_text()
            assert 'Su próxima salida no implica' in summary
            page.locator(card).screenshot(path=str(artifacts / f'{filename}-{width}.png'))
        assert rendered[0] == rendered[1], 'Home/Today forecast mismatch'
    # Once visible and for an ordinary rise, both surfaces suppress the forecast block.
    for instant in ['2026-11-10T22:33:00Z', '2026-11-24T15:00:00Z']:
        for filename, card in [('index.php', '.home-v2-moon'), ('cielo-de-hoy.php', '.today-summary')]:
            response = page.goto(base + '/' + filename + '?' + urlencode({'debug_now': instant}), wait_until='domcontentloaded')
            assert response.status == 200
            assert page.locator(card + ' .moon-next-visibility').count() == 0
    browser.close()
print('Moon visibility browser: OK (1440, 768, 390, 320px; both pages, visible and ordinary-rise suppression)')
