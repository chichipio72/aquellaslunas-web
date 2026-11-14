"""Authenticated local UI checks without publishing or screenshots."""
import os
from playwright.sync_api import sync_playwright

base = os.environ.get('BASE_URL', 'http://127.0.0.1:18080')
with sync_playwright() as p:
    browser = p.chromium.connect_over_cdp(os.environ['CHROMIUM_CDP']) if os.environ.get('CHROMIUM_CDP') else p.chromium.launch(executable_path=os.environ.get('CHROMIUM_EXECUTABLE'), args=['--no-sandbox'])
    context = browser.new_context()
    context.add_cookies([{'name': 'aquellas_lunas_admin', 'value': os.environ['SESSION_ID'], 'url': base}])
    page = context.new_page()
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.goto(base + '/astro/admin/android/usage-policy.php')
    page.wait_for_selector('[role=tab]')
    assert page.locator('[data-usage-row]').count() == 49
    assert page.locator('.usage-group').count() == 16
    assert page.locator('.usage-group[open]').count() == 0
    data = "() => [...new FormData(document.querySelector('form.android-admin__form')).entries()]"
    original = page.evaluate(data)
    assert len([key for key, _ in original if key.endswith('[minimum_level]')]) == 49
    # Hidden/disabled rules must still serialize exactly once with their saved level.
    assert len(set(key for key, _ in original if key.startswith('rules['))) == len([key for key, _ in original if key.startswith('rules[')])
    for tab in page.get_by_role('tab').all():
        tab.click()
        panel = page.locator('[role=tabpanel]:visible')
        for group in panel.locator('.usage-group').all():
            group.locator('summary').click()
            assert group.locator('[data-usage-row]').count() > 0
            group.locator('summary').click()
    assert page.evaluate(data) == original
    edits = {}
    for area in ['Inicio', 'Eventos', 'Explorar']:
        page.get_by_role('tab', name=area, exact=True).click()
        group = page.locator('[role=tabpanel]:visible .usage-group').first
        group.locator('summary').click()
        row = group.locator('[data-usage-row]').first
        select = row.locator('select')
        check = row.locator('input[type=checkbox]')
        check.uncheck()
        select.select_option('photography')
        check.check()
        assert select.is_disabled()
        assert select.input_value() == 'photography'
        check.uncheck()
        assert select.is_enabled() and select.input_value() == 'photography'
        edits[select.get_attribute('name')] = 'photography'
        group.locator('summary').click()
    final = dict(page.evaluate(data))
    assert all(final[key] == value for key, value in edits.items())
    assert [(key, value) for key, value in page.evaluate(data) if key not in edits] == [(key, value) for key, value in original if key not in edits]
    page.get_by_role('tab', name='Inicio', exact=True).focus()
    page.keyboard.press('ArrowRight')
    assert page.get_by_role('tab', name='Eventos', exact=True).get_attribute('aria-selected') == 'true'
    # Measure actual layout and control sizes at desktop, narrow and mobile widths.
    for width in [1440, 768, 390, 320]:
        page.set_viewport_size({'width': width, 'height': 900})
        for tab in page.get_by_role('tab').all():
            tab.click()
            for group in page.locator('[role=tabpanel]:visible .usage-group').all():
                group.evaluate('(el) => el.open = true')
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), width
            for select in page.locator('[role=tabpanel]:visible select').all():
                box = select.bounding_box()
                assert box['height'] >= 44 and box['x'] >= 0 and box['x'] + box['width'] <= width
    assert not errors, errors
    # Progressive fallback: native accordions and all fields remain available without JS.
    fallback = browser.new_context(java_script_enabled=False)
    fallback.add_cookies(context.cookies())
    other = fallback.new_page()
    other.goto(base + '/astro/admin/android/usage-policy.php')
    assert other.locator('[data-usage-row] select').count() == 49
    assert other.locator('[data-usage-panel][hidden]').count() == 0
    fallback.close()
    context.close()
    browser.close()
print('PASS 49 rules, 16 groups, tabs/keyboard, preserved FormData, hide/restore level, responsive 1440/768/390/320, no-JS fallback; no publications or screenshots')
