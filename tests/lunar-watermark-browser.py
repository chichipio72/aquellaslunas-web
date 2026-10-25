"""Fast preview-only checks for the optional libration video watermark."""
import json
import os

from playwright.sync_api import sync_playwright


BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:18080')


def watermark_bounds(page):
    return page.locator('.libration-widget__watermark').evaluate("""canvas => {
      const context = canvas.getContext('2d');
      const pixels = context.getImageData(0, 0, canvas.width, canvas.height).data;
      let left = canvas.width, top = canvas.height, right = -1, bottom = -1, count = 0;
      for (let y = 0; y < canvas.height; y += 2) {
        for (let x = 0; x < canvas.width; x += 2) {
          if (pixels[(y * canvas.width + x) * 4 + 3] === 0) continue;
          left = Math.min(left, x); top = Math.min(top, y);
          right = Math.max(right, x); bottom = Math.max(bottom, y); count += 1;
        }
      }
      return {width: canvas.width, height: canvas.height, left, top, right, bottom, count};
    }""")


with sync_playwright() as playwright:
    endpoint = os.environ.get('BROWSER_CDP')
    browser = playwright.chromium.connect_over_cdp(endpoint) if endpoint else playwright.chromium.launch(
        executable_path=os.environ.get('CHROMIUM_EXECUTABLE'),
        args=['--no-sandbox', '--enable-unsafe-swiftshader'],
    )
    context = browser.new_context(viewport={'width': 1080, 'height': 1350})
    page = context.new_page()
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.goto(BASE + '/embeds/libracion-lunar.php?admin_preview=1&autoplay=0&watermark=1')
    page.wait_for_selector('[data-libration-state="ready"]', timeout=60000)
    page.wait_for_function("document.fonts.check('32px \\\"Gloria Hallelujah\\\"', 'Aquellas_Lunas')")

    feed = watermark_bounds(page)
    assert feed['count'] > 0
    assert 0.035 <= (feed['width'] - feed['right']) / feed['width'] <= 0.09, feed
    assert 0.03 <= (feed['height'] - feed['bottom']) / feed['height'] <= 0.09, feed
    before = page.locator('[data-libration-widget]').evaluate("root => ({timestamp: root.dataset.renderTimestamp, diameter: root.dataset.diskDiameterFraction})")
    page.locator('[data-libration-watermark]').evaluate("control => { control.checked = false; control.dispatchEvent(new Event('change', {bubbles: true})); }")
    page.wait_for_function("document.querySelector('[data-libration-widget]').dataset.watermark === '0'")
    disabled = watermark_bounds(page)
    after = page.locator('[data-libration-widget]').evaluate("root => ({timestamp: root.dataset.renderTimestamp, diameter: root.dataset.diskDiameterFraction})")
    assert disabled['count'] == 0 and before == after
    assert 'watermark=0' in page.url

    page.set_viewport_size({'width': 1080, 'height': 1920})
    page.locator('[data-libration-watermark]').evaluate("control => { control.checked = true; control.dispatchEvent(new Event('change', {bubbles: true})); }")
    page.wait_for_function("document.querySelector('[data-libration-widget]').dataset.watermark === '1'")
    reel = watermark_bounds(page)
    assert reel['count'] > 0
    assert 0.08 <= (reel['width'] - reel['right']) / reel['width'] <= 0.14, reel
    assert 0.11 <= (reel['height'] - reel['bottom']) / reel['height'] <= 0.17, reel
    assert not errors, errors
    context.close()
    browser.close()

print(json.dumps({'feed': feed, 'reel': reel}, indent=2))
print('lunar watermark preview: OK')
