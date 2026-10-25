"""Responsive navigation regression, against local Docker; no database mutations.
Run with a Python environment containing Playwright and Chromium:
python tests/site-navigation-browser.py [base_url]
"""
import json
import sys
from pathlib import Path
from playwright.sync_api import sync_playwright

base = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:18080').rstrip('/')
artifacts = Path('/tmp/aquellas-navigation-captures')
artifacts.mkdir(exist_ok=True)
key = 'aquellasLunas.navigation.favorites.v1'
def ids(page):
    return page.locator('.navigation-favorites__inline a').evaluate_all('(links) => links.map(a => a.dataset.favoriteId)')

def ready(page, path):
    response = page.goto(base + path, wait_until='domcontentloaded')
    assert response.status == 200, (path, response.status)
    page.wait_for_selector('[data-site-navigation][data-navigation-ready="true"]', state='attached')
    intro = page.locator('[data-location-intro-close]')
    if intro.is_visible(): intro.click()
    return response

with sync_playwright() as p:
    browser = p.chromium.launch(args=['--no-sandbox', '--enable-unsafe-swiftshader'])
    errors = []
    for width, height in [(320, 640), (390, 760), (768, 1024), (1024, 768), (1100, 800), (1280, 800), (1440, 900), (1600, 1000)]:
        for scheme in ['dark', 'light']:
            page = browser.new_page(viewport={'width': width, 'height': height}, color_scheme=scheme)
            page.on('pageerror', lambda e: errors.append(str(e)))
            ready(page, '/seccion.php?grupo=events')
            nav = page.locator('.primary-navigation')
            assert nav.locator('a').all_text_contents() == ['Inicio', 'Eventos', 'Explorar', 'Ajustes', 'Sobre']
            assert nav.locator('[aria-current]').get_attribute('data-navigation-group') == 'events'
            assert page.locator('.navigation-card').count() > 0
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), (width, scheme)
            box = nav.bounding_box()
            if width < 1100:
                assert abs(box['y'] + box['height'] - height) < 2
                assert not page.locator('.navigation-favorites').is_visible()
            else:
                assert box['y'] < 200
                assert page.locator('.navigation-favorites').is_visible()
                assert page.locator('.navigation-favorites__inline a:visible').count() == 5
                assert page.locator('.navigation-favorites__inline a svg').count() == 5
                assert page.locator('.navigation-favorites details, .navigation-favorites button').count() == 0
                favorite_box = page.locator('.navigation-favorites').bounding_box()
                assert favorite_box['height'] < box['height'], (width, 'favorite row is not compact')
                rows = page.locator('.navigation-favorites__inline a').evaluate_all('(links) => links.map(a => Math.round(a.getBoundingClientRect().top))')
                assert len(set(rows)) == 1, (width, 'favorites wrapped into multiple rows')
                # Keep both rows together with the sticky main header while scrolling.
                page.evaluate('window.scrollTo(0, 300)')
                page.wait_for_timeout(100)
                header_box = page.locator('.site-header').bounding_box()
                sticky_box = page.locator('.primary-navigation').bounding_box()
                assert abs(sticky_box['y'] - header_box['y'] - header_box['height']) < 2
                assert page.locator('.navigation-favorites').bounding_box()['y'] < height
                page.evaluate('window.scrollTo(0, 0)')
            assert ids(page) == ['tonight', 'events', 'planner', 'interactive_moon', 'sun_moon']
            brand = page.locator('.brand').bounding_box()
            context = page.locator('.header-context').bounding_box()
            assert brand['x'] + brand['width'] <= context['x'] + 1, (width, 'header overlap')
            page.screenshot(path=str(artifacts / f'{width}-{scheme}.png'), full_page=True)
            for group in ['explore', 'configuration', 'about']:
                page.locator(f'[data-navigation-group="{group}"]').click()
                page.wait_for_url('**/seccion.php?grupo=' + group, wait_until='domcontentloaded')
                assert page.locator('.primary-navigation [aria-current]').get_attribute('data-navigation-group') == group
            page.close()
    print('Responsive, two OS color schemes and five destinations: OK')

    favorite_context = browser.new_context(viewport={'width': 1600, 'height': 1000})
    page = favorite_context.new_page()
    page.on('pageerror', lambda e: errors.append(str(e)))
    ready(page, '/seccion.php?grupo=configuration')
    page.locator('.navigation-personalization [data-favorites-open]').click()
    dialog = page.locator('[data-favorites-dialog]')
    for tool in ['interactive_moon', 'planner']:
        page.select_option('#favorite-tool', tool)
        page.locator('[data-favorites-add] button').click()
    assert ids(page) == ['interactive_moon', 'planner', 'tonight', 'events', 'sun_moon']
    page.get_by_role('button', name='Subir Planificador', exact=True).click()
    assert ids(page)[:2] == ['planner', 'interactive_moon']
    page.get_by_role('button', name='Quitar Planificador', exact=True).click()
    assert ids(page) == ['interactive_moon', 'tonight', 'events', 'planner', 'sun_moon']
    page.keyboard.press('Escape')
    assert not dialog.is_visible()
    page.reload(wait_until='domcontentloaded')
    assert ids(page)[0] == 'interactive_moon'
    # Corrupt storage and unavailable entries never cause broken URLs or duplicates.
    page.evaluate('(key) => localStorage.setItem(key, JSON.stringify(["unknown", "planner", "planner", null, "<img> "]))', key)
    page.reload(wait_until='domcontentloaded')
    assert ids(page) == ['planner', 'tonight', 'events', 'interactive_moon', 'sun_moon']
    page.locator('.navigation-personalization [data-favorites-open]').click()
    page.get_by_role('button', name='Restablecer predeterminados').click()
    assert ids(page) == ['tonight', 'events', 'planner', 'interactive_moon', 'sun_moon']
    # Five explicit selections cap the editor; order is preserved.
    for tool in ['interactive_moon', 'planner', 'tonight', 'events', 'sun_moon']:
        page.select_option('#favorite-tool', tool)
        page.locator('[data-favorites-add] button').click()
    assert page.locator('[data-favorites-add] button').is_disabled()
    assert ids(page) == ['interactive_moon', 'planner', 'tonight', 'events', 'sun_moon']
    # A second tab receives storage updates.
    second = page.context.new_page()
    ready(second, '/seccion.php?grupo=explore')
    page.get_by_role('button', name='Restablecer predeterminados').click()
    second.wait_for_function('document.querySelector(".navigation-favorites__inline a").dataset.favoriteId === "tonight"')
    second.close()
    page.keyboard.press('Escape')
    # A favorite is a normal one-click link, and the row persists on its destination.
    page.locator('.navigation-favorites__inline [data-favorite-id="planner"]').click()
    page.wait_for_url('**/planificador.php', wait_until='domcontentloaded')
    assert page.locator('.navigation-favorites__inline a:visible').count() == 5
    assert page.locator('[data-favorites-open], [data-favorites-dialog]').count() == 0
    print('Favorite choices, order, removal, defaults, persistence, direct links and cross-tab updates: OK')

    # Follow a real card and return to the exact index origin.
    ready(page, '/seccion.php?grupo=explore')
    tool = page.locator('.navigation-card[href="luna-interactiva.php"]')
    assert tool.count() == 1
    tool.click()
    page.wait_for_url('**/luna-interactiva.php')
    back = page.locator('[data-navigation-back]')
    assert back.inner_text() == '← Volver a Explorar'
    assert back.get_attribute('href') == base + '/seccion.php?grupo=explore'
    page.reload(wait_until='domcontentloaded')
    assert back.inner_text() == '← Volver a Explorar'
    back.click()
    page.wait_for_url('**/seccion.php?grupo=explore')
    # Existing internal links preserve source query and fragment, with no tool URL mutation.
    ready(page, '/seccion.php?grupo=about&context=prueba#origen')
    page.evaluate('''() => {
        const a=document.createElement('a'); a.href='luna-interactiva.php?feature=tycho';
        a.id='test-internal-link'; a.textContent='Ir a la Luna'; document.querySelector('main').append(a);
    }''')
    page.locator('#test-internal-link').click()
    page.wait_for_url('**/luna-interactiva.php?feature=tycho')
    assert page.locator('[data-navigation-back]').get_attribute('href') == base + '/seccion.php?grupo=about&context=prueba#origen'
    assert page.locator('.primary-navigation [aria-current]').get_attribute('data-navigation-group') == 'about'
    print('Internal origin, return, reload and exact URL parameters: OK')
    page.close()

    # Direct tool URL and disabled storage remain usable.
    context = browser.new_context(viewport={'width': 390, 'height': 760})
    page = context.new_page()
    page.on('pageerror', lambda e: errors.append(str(e)))
    page.add_init_script('''Object.defineProperty(window, 'localStorage', {get(){throw new Error('denied')}});
        Object.defineProperty(window, 'sessionStorage', {get(){throw new Error('denied')}});''')
    ready(page, '/luna-interactiva.php?feature=tycho')
    assert page.locator('[data-navigation-back]').get_attribute('href') == 'seccion.php?grupo=explore'
    ready(page, '/seccion.php?grupo=configuration')
    page.locator('.navigation-personalization [data-favorites-open]').click()
    page.select_option('#favorite-tool', 'planner')
    page.locator('[data-favorites-add] button').click()
    assert 'no permite guardarlos' in page.locator('[data-favorites-status]').inner_text()
    assert ids(page)[0] == 'planner'
    context.close()
    # Without JavaScript: primary links, index cards and defaults remain real anchors.
    context = browser.new_context(java_script_enabled=False)
    page = context.new_page()
    response = page.goto(base + '/seccion.php?grupo=explore')
    assert response.status == 200
    assert page.locator('.navigation-card[href="luna-interactiva.php"]').count() == 1
    assert page.locator('.primary-navigation a').count() == 5
    context.close()
    # A fresh direct visit in the same tab must not reuse a previous origin.
    page = favorite_context.new_page()
    ready(page, '/seccion.php?grupo=about')
    page.locator('.navigation-card[href="acerca-del-sitio.php"]').click()
    page.wait_for_url('**/acerca-del-sitio.php')
    assert page.locator('[data-navigation-back]').inner_text() == '← Volver a Sobre'
    ready(page, '/acerca-del-sitio.php')
    assert page.locator('[data-navigation-back]').get_attribute('href') == 'seccion.php?grupo=about'
    page.close()
    # Validate the /astro/ installation prefix and a nested tool without publishing.
    context = browser.new_context(viewport={'width': 1280, 'height': 800})
    def prefix_proxy(route):
        route.fulfill(response=route.fetch(url=base + '/' + route.request.url.split('/astro/', 1)[1]))
    context.route(base + '/astro/**', prefix_proxy)
    page = context.new_page()
    ready(page, '/astro/seccion.php?grupo=explore')
    page.locator('.navigation-card[href="luna-interactiva.php"]').click()
    page.wait_for_url('**/astro/luna-interactiva.php')
    assert page.locator('[data-navigation-back]').get_attribute('href') == base + '/astro/seccion.php?grupo=explore'
    ready(page, '/astro/explorador/')
    assert page.locator('[data-navigation-group="home"]').get_attribute('href') == '../index.php'
    assert page.locator('[data-navigation-back]').get_attribute('href') == '../seccion.php?grupo=explore'
    page.locator('[data-navigation-group="explore"]').click()
    page.wait_for_url('**/astro/seccion.php?grupo=explore')
    context.close()
    print('Direct revisit and /astro/ prefix with a nested tool: OK')

    # Tool overlays retain room above the new bottom bar.
    page = browser.new_page(viewport={'width': 390, 'height': 760})
    ready(page, '/planificador.php')
    trigger = page.locator('#planner-featured-trigger')
    if trigger.is_visible():
        trigger.click()
        panel = page.locator('#planner-featured-panel').bounding_box()
        bar = page.locator('.primary-navigation').bounding_box()
        assert panel['y'] + panel['height'] < bar['y'], 'Planner picker overlaps navigation'
        page.get_by_role('button', name='Cerrar selector', exact=True).click()
    # Exercise the existing calendar menu styles independently of event availability.
    page.evaluate('''() => {
        const menu=document.createElement('div'); menu.className='calendar-menu'; menu.id='calendar-fixture';
        menu.innerHTML='<a href="#">Google Calendar</a><a href="#">Outlook</a><a href="#">Apple Calendar</a>';
        document.body.append(menu);
    }''')
    menu = page.locator('#calendar-fixture').bounding_box()
    bar = page.locator('.primary-navigation').bounding_box()
    assert menu['y'] + menu['height'] < bar['y'], 'Calendar menu overlaps navigation'
    page.close()
    # Explicit light component palette, in addition to OS schemes tested above.
    page = browser.new_page(viewport={'width': 1600, 'height': 1000})
    ready(page, '/seccion.php?grupo=configuration')
    page.evaluate("document.documentElement.dataset.theme='light'")
    assert page.locator('.primary-navigation').evaluate("el => getComputedStyle(el).backgroundColor") == 'rgb(245, 247, 251)'
    page.locator('.navigation-personalization [data-favorites-open]').click()
    assert page.locator('[data-favorites-dialog]').evaluate("el => getComputedStyle(el).backgroundColor") == 'rgb(255, 255, 255)'
    assert page.locator('.navigation-index h1').evaluate("el => getComputedStyle(el).color") == 'rgb(25, 37, 59)'
    page.screenshot(path=str(artifacts / 'explicit-light-favorites.png'))
    page.close()
    print('Planner/calendar overlays and explicit light component palette: OK')
    assert not errors, errors
    browser.close()
print('Direct links, blocked storage, no JavaScript and no page errors: OK')
print('Screenshots:', artifacts)
