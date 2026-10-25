"""Playwright real-browser checks. Usage: python tests/lunar-tides-browser.py [base_url] [artifacts]."""
import sys
import math
from pathlib import Path
from playwright.sync_api import sync_playwright

base = sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:18080'
out = Path(sys.argv[2] if len(sys.argv) > 2 else '/tmp/lunar-tides-captures')
out.mkdir(parents=True, exist_ok=True)
with sync_playwright() as p:
    browser = p.chromium.launch(args=['--no-sandbox'])
    for width, height in [(1000, 700), (390, 700), (320, 700), (740, 400)]:
        page = browser.new_page(viewport={'width': width, 'height': height})
        errors = []
        page.on('pageerror', lambda error: errors.append(str(error)))
        response = page.goto(base + '/embeds/mareas-luna.php')
        assert 'noindex' in response.headers['x-robots-tag']
        assert page.locator('meta[name=robots]').get_attribute('content') == 'noindex,nofollow,noarchive'
        lengths = page.locator('svg [data-tides-layer="1"] line').evaluate_all('(arrows) => arrows.map(a => Number(a.getAttribute("x2")) - Number(a.getAttribute("x1")))')
        assert lengths[0] < lengths[1] < lengths[2]
        difference = lengths[1] - lengths[0]
        assert difference == lengths[2] - lengths[1]
        relative_lengths = page.locator('svg [data-tides-layer="3"] line').evaluate_all('(arrows) => arrows.map(a => Number(a.getAttribute("x2")) - Number(a.getAttribute("x1")))')
        assert relative_lengths == [-difference, difference]
        assert page.locator('svg [data-tides-layer="3"] [data-tides-arrow="center"]').count() == 0
        assert page.locator('#tides-arrow').get_attribute('refX') == '10', 'Arrow tip must end at the vector endpoint'
        ocean = page.locator('[data-tides-ocean]')
        earth = page.locator('[data-tides-earth]')
        assert ocean.get_attribute('cx') == earth.get_attribute('cx')
        assert ocean.get_attribute('cy') == earth.get_attribute('cy')
        assert float(ocean.get_attribute('rx')) > float(ocean.get_attribute('ry')) > float(earth.get_attribute('r'))
        bodies = [page.locator('[data-tides-' + body + ']').bounding_box() for body in ['earth', 'moon']]
        for step in [1, 3, 4, 3, 1]:
            page.locator(f'[data-tides-step="{step}"]').click()
            assert page.locator('[data-tides-widget]').get_attribute('data-step') == str(step)
            assert bodies == [page.locator('[data-tides-' + body + ']').bounding_box() for body in ['earth', 'moon']], (width, height, step, bodies, [page.locator('[data-tides-' + body + ']').bounding_box() for body in ['earth', 'moon']])
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
            assert page.locator('[data-tides-ocean]').is_visible() == (step == 4)
            for arrow in page.locator(f'svg [data-tides-layer="{step}"] line').all():
                delta = float(arrow.get_attribute('x2')) - float(arrow.get_attribute('x1'))
                assert (delta < 0) == (step == 3 and arrow.get_attribute('data-tides-arrow') == 'far')
            if step == 3:
                widths = [arrow.bounding_box()['width'] for arrow in page.locator('svg [data-tides-layer="3"] line').all()]
                assert abs(widths[0] - widths[1]) < .001, 'Relative arrows must render equally at every viewport'
            page.screenshot(path=str(out / f'{width}x{height}-step{step}.png'))
        page.locator('[data-tides-next]').click()
        assert page.locator('[data-tides-widget]').get_attribute('data-step') == '3'
        page.locator('[data-tides-next]').click()
        assert page.locator('[data-tides-widget]').get_attribute('data-step') == '4'
        assert page.locator('[data-tides-counter]').inner_text() == 'Paso 3 de 3'
        page.locator('[data-tides-complement]').click()
        assert page.locator('[data-tides-widget]').get_attribute('data-step') == '2'
        assert page.locator('[data-tides-counter]').is_hidden()
        page.locator('[data-tides-return]').click()
        assert page.locator('[data-tides-widget]').get_attribute('data-step') == '4'
        page.locator('[data-tides-step="3"]').click()
        page.locator('[data-tides-previous]').click()
        assert page.locator('[data-tides-widget]').get_attribute('data-step') == '1'
        assert page.locator('[data-tides-complement]').inner_text() == 'Ver animación del baricentro'
        assert page.locator('.tides-widget__supplement h2').first.inner_text() == 'Otra forma de entender las mareas'
        assert not errors, errors
        page.close()
    for width in [1000, 900, 700, 520, 390, 320]:
        page = browser.new_page(viewport={'width': width, 'height': 1020})
        page.goto(base + '/embeds/mareas-luna.php')
        page.set_content(f'<body style="margin:0"><iframe src="{base}/embeds/mareas-luna.php" width="100%" height="1080" style="border:0" sandbox="allow-scripts allow-same-origin allow-top-navigation-by-user-activation"></iframe>')
        frame = page.frames[1]
        frame.wait_for_selector('[data-tides-widget]')
        for step in [1, 3, 4, 2]:
            if step == 2:
                frame.locator('[data-tides-complement]').click()
            else:
                frame.locator(f'[data-tides-step="{step}"]').click()
            assert frame.evaluate('document.documentElement.scrollWidth <= innerWidth')
            page.screenshot(path=str(out / f'iframe-{width}-step{step}.png'))
            assert frame.evaluate('document.querySelector("main").scrollHeight <= innerHeight'), (width, step, frame.evaluate('document.querySelector("main").scrollHeight'))
        page.close()
    # URL IDs preserve their editorial meaning despite the new visible organization.
    page = browser.new_page(viewport={'width': 390, 'height': 700}, reduced_motion='reduce')
    for query, expected in [('step=2', '3'), ('step=3', '4'), ('v=2&step=2', '2'), ('v=2&step=4', '4')]:
        page.goto(base + '/embeds/mareas-luna.php?' + query)
        assert page.locator('[data-tides-widget]').get_attribute('data-step') == expected
    page.goto(base + '/embeds/mareas-luna.php?v=2&step=2')
    toggle = page.locator('[data-orbit-toggle]')
    assert toggle.inner_text() == 'Reproducir'
    earth = page.locator('[data-orbit-earth]')
    initial = earth.get_attribute('transform')
    page.wait_for_timeout(200)
    assert earth.get_attribute('transform') == initial, 'Reduced motion must start paused'
    toggle.click()
    def positions():
        return page.locator('[data-tides-orbit]').evaluate("""(el) => {
            const e = el.querySelector('[data-orbit-earth]').transform.baseVal.consolidate().matrix;
            const m = el.querySelector('[data-orbit-moon]').transform.baseVal.consolidate().matrix;
            const o = el.querySelector('[data-orbit-ocean]').transform.baseVal.consolidate().matrix;
            return {e: [e.e, e.f], m: [m.e, m.f], orientation: [e.a, e.b, e.c, e.d],
                    ocean: [o.e, o.f, o.a, o.b], time: performance.now()};
        }""")
    previous_sample = None
    for sample in range(16):
        page.wait_for_timeout(900)
        pos = positions()
        ex, ey = pos['e'][0] - 320, pos['e'][1] - 140
        mx, my = pos['m'][0] - 320, pos['m'][1] - 140
        assert abs((ex * ex + ey * ey) ** .5 - 38) < .001
        assert abs((mx * mx + my * my) ** .5 - 112) < .001
        assert abs(ex * my - ey * mx) < .01 and ex * mx + ey * my < 0
        assert (ex * ex + ey * ey) ** .5 < 52, 'Barycenter must remain inside Earth'
        assert pos['orientation'] == [1, 0, 0, 1], 'Earth must translate without spin'
        ox, oy, ax, ay = pos['ocean']
        assert abs(ox - pos['e'][0]) < .001 and abs(oy - pos['e'][1]) < .001
        dx, dy = pos['m'][0] - pos['e'][0], pos['m'][1] - pos['e'][1]
        assert abs(ax * dy - ay * dx) < .001, 'Ocean major axis must align with Moon'
        assert ax * dx + ay * dy > 0
        assert page.locator('[data-orbit-ocean] ellipse').get_attribute('rx') == '66'
        assert page.locator('[data-orbit-ocean] ellipse').get_attribute('ry') == '54'
        angle_now = math.atan2(my, mx)
        if previous_sample is not None:
            rotation = (angle_now - previous_sample[0]) % (2 * math.pi)
            elapsed = (pos['time'] - previous_sample[1]) / 1000
            assert abs(rotation / elapsed - 2 * math.pi / 12) < .06, 'Orbit should take 12 seconds'
        previous_sample = (angle_now, pos['time'])
        page.screenshot(path=str(out / f'orbit-moving-{sample}.png'))
    assert earth.get_attribute('transform') != initial
    toggle.click()
    paused = earth.get_attribute('transform')
    page.wait_for_timeout(200)
    assert earth.get_attribute('transform') == paused
    toggle.click()
    page.emulate_media(reduced_motion='no-preference')
    page.wait_for_timeout(100)
    page.emulate_media(reduced_motion='reduce')
    page.wait_for_function('document.querySelector("[data-orbit-toggle]").textContent === "Reproducir"')
    assert toggle.inner_text() == 'Reproducir', 'Changing motion preference must stop animation'
    page.locator('[data-tides-return]').click()
    assert page.locator('[data-tides-widget]').get_attribute('data-step') == '1'
    stopped = earth.get_attribute('transform')
    page.wait_for_timeout(200)
    assert earth.get_attribute('transform') == stopped, 'Animation must stop outside the complement'
    page.close()
    context = browser.new_context(java_script_enabled=False)
    page = context.new_page()
    page.goto(base + '/embeds/mareas-luna.php?step=3')
    assert page.locator('[data-tides-ocean]').is_visible()
    page.locator('[data-tides-complement]').click()
    assert page.locator('[data-tides-widget]').get_attribute('data-step') == '2'
    page.locator('[data-tides-return]').click()
    assert page.locator('[data-tides-widget]').get_attribute('data-step') == '1'
    page.goto(base + '/embeds/mareas-luna.php?step[]=3')
    assert page.locator('[data-tides-widget]').get_attribute('data-step') == '1'
    browser.close()
print('Tides: three-step tour + complement, shared delta, orbital opposition, 12-second period, ocean alignment, fixed orientation, pause/reduced motion, legacy URLs, responsive iframe and no-JS fallback OK')
