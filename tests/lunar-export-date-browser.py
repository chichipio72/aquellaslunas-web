"""Fast preview-only checks for the optional lunar export date overlay."""
import json
import os
import re

from playwright.sync_api import sync_playwright


BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:18080')


def half_bounds(page, side):
    return page.locator('.libration-widget__watermark').evaluate("""(canvas, side) => {
      const context = canvas.getContext('2d');
      const pixels = context.getImageData(0, 0, canvas.width, canvas.height).data;
      const start = side === 'left' ? 0 : Math.floor(canvas.width / 2);
      const end = side === 'left' ? Math.floor(canvas.width / 2) : canvas.width;
      let left = end, top = canvas.height, right = -1, bottom = -1, count = 0;
      for (let y = 0; y < canvas.height; y += 2) {
        for (let x = start; x < end; x += 2) {
          if (pixels[(y * canvas.width + x) * 4 + 3] === 0) continue;
          left = Math.min(left, x); top = Math.min(top, y);
          right = Math.max(right, x); bottom = Math.max(bottom, y); count += 1;
        }
      }
      return {width: canvas.width, height: canvas.height, left, top, right, bottom, count};
    }""", side)


def set_date_overlay(page, enabled):
    page.evaluate("""enabled => window.dispatchEvent(new MessageEvent('message', {
      origin: window.location.origin,
      source: window,
      data: {type: 'lunar-libration-appearance', action: 'dateOverlay', value: enabled},
    }))""", enabled)
    page.wait_for_function(
        "enabled => document.querySelector('[data-libration-widget]').dataset.dateOverlay === (enabled ? '1' : '0')",
        enabled,
    )


with sync_playwright() as playwright:
    browser = playwright.chromium.launch(
        executable_path=os.environ.get('CHROMIUM_EXECUTABLE'),
        args=['--no-sandbox', '--enable-unsafe-swiftshader'],
    )
    context = browser.new_context(viewport={'width': 1080, 'height': 1350})
    page = context.new_page()
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.goto(BASE + '/embeds/libracion-lunar.php?admin_preview=1&autoplay=0&watermark=0')
    page.wait_for_selector('[data-libration-state="ready"]', timeout=60000)
    root = page.locator('[data-libration-widget]')
    before = root.evaluate("node => ({timestamp: node.dataset.renderTimestamp, diameter: node.dataset.diskDiameterFraction})")

    set_date_overlay(page, True)
    date_only = half_bounds(page, 'left')
    assert date_only['count'] > 0
    assert 0.035 <= date_only['left'] / date_only['width'] <= 0.09, date_only
    assert 0.03 <= (date_only['height'] - date_only['bottom']) / date_only['height'] <= 0.09, date_only
    assert re.fullmatch(r'\d{2}/\d{2}/\d{4}', root.get_attribute('data-date-overlay-label'))
    after = root.evaluate("node => ({timestamp: node.dataset.renderTimestamp, diameter: node.dataset.diskDiameterFraction})")
    assert before == after

    page.locator('[data-libration-watermark]').evaluate("control => { control.checked = true; control.dispatchEvent(new Event('change', {bubbles: true})); }")
    page.wait_for_function("document.querySelector('[data-libration-widget]').dataset.watermark === '1'")
    watermark = half_bounds(page, 'right')
    assert watermark['count'] > 0 and date_only['right'] < watermark['left']

    set_date_overlay(page, False)
    assert half_bounds(page, 'left')['count'] == 0
    assert not errors, errors
    context.close()
    browser.close()

print(json.dumps({'date': date_only, 'watermark': watermark}, indent=2))
print('lunar export date preview: OK')
