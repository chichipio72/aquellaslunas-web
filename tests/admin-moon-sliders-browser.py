"""Local checks for lunar admin sliders; persistence trials restore original values."""
import json
import math
import os
from html.parser import HTMLParser
from pathlib import Path

from playwright.sync_api import sync_playwright

BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:18080')
SESSION_ID = os.environ['SESSION_ID']
OUT = Path(os.environ.get('ARTIFACT_DIR', '/tmp/moon-admin-slider-checks'))
OUT.mkdir(exist_ok=True)


class SettingsParser(HTMLParser):
    def __init__(self, source):
        super().__init__()
        self.values = {}
        self.feed(source)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == 'input' and attrs.get('data-moon-setting-key'):
            self.values[attrs['name']] = attrs['value']


with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.environ.get('CHROMIUM_EXECUTABLE'),
                                args=['--no-sandbox', '--enable-unsafe-swiftshader'])
    context = browser.new_context(viewport={'width': 1490, 'height': 1000})
    context.add_cookies([{'name': 'aquellas_lunas_admin', 'value': SESSION_ID, 'url': BASE}])
    page = context.new_page()
    errors = []
    posts = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.on('request', lambda request: posts.append(request.url) if request.method == 'POST' else None)
    page.goto(BASE + '/admin/luna-portada/')
    page.wait_for_selector('#moon-admin-preview-home.is-rendered', timeout=60000)
    assert page.locator('[data-moon-setting-key][type=number]').count() == 0
    originals = page.locator('[data-moon-settings-form]').evaluate_all(
        "forms => Object.fromEntries(forms.map(f => [f.dataset.moonScope, Object.fromEntries(new FormData(f))]))")
    # Every slider must update its own output and emit a numeric preview payload only to its panel.
    checked = page.evaluate("""() => {
      const checked = {};
      const forms = [...document.querySelectorAll('[data-moon-settings-form]')];
      const events = [];
      document.querySelectorAll('[data-moon-admin-preview]').forEach(preview =>
        preview.addEventListener('moon-three-update', e => events.push({id: preview.id, payload: e.detail})));
      for (const form of forms) {
        const scope = form.dataset.moonScope;
        const controls = [...form.querySelectorAll('input[type=range][data-moon-setting-key]')];
        checked[scope] = controls.length;
        for (const control of controls) {
          const old = control.value;
          const step = Number(control.step);
          control.value = String(Number(old) + step <= Number(control.max) ? Number(old) + step : Number(old) - step);
          const value = Number(control.value);
          events.length = 0;
          control.dispatchEvent(new Event('input', {bubbles:true}));
          const output = control.closest('label').querySelector('output');
          if (output.value !== control.value || output.htmlFor.value !== control.id) throw Error('Output: ' + control.name);
          if (!control.checkValidity() || events.length !== 1 || events[0].id !== form.dataset.moonPreviewTarget) throw Error('Preview target: ' + control.name);
          const suffix = control.dataset.moonSettingKey.split('.moon_three.')[1];
          const payload = events[0].payload;
          let actual = suffix.startsWith('background_') || suffix.startsWith('glow_') ? payload.wallpaper[suffix]
            : suffix.startsWith('high_res_') ? payload.appearance.high_resolution[suffix.replace('high_res_', '')]
            : payload.appearance[suffix];
          if (scope === 'interactive' && ['normal_scale_x','normal_scale_y'].includes(suffix)
            && payload.appearance.relief_mode === 'normal' && payload.appearance.high_resolution.enabled === 'on'
            && payload.appearance.high_resolution.mode === 'high') actual = value; // Existing forced-8K override.
          if (typeof actual !== 'number' || Math.abs(actual - value) > 1e-9) throw Error('Numeric payload: ' + control.name);
          control.value = old;
        }
        form.dispatchEvent(new Event('input', {bubbles:true}));
      }
      return checked;
    }""")
    assert all(count > 0 for count in checked.values()), checked
    # Keyboard preserves the finest existing precision (0.005).
    bump = page.locator('[data-moon-setting-key="home.moon_three.bump_scale"]')
    bump.evaluate("c => {c.value='0.035'; c.dispatchEvent(new Event('input',{bubbles:true}));}")
    bump.focus()
    bump.press('ArrowRight')
    assert bump.input_value() == '0.04'
    bump.press('ArrowLeft')
    assert bump.input_value() == '0.035'
    bump.evaluate("(c,v) => {c.value=v;c.dispatchEvent(new Event('input',{bubbles:true}));}", originals['home']['settings[home.moon_three.bump_scale]'])
    # Switching panels retains their independent drafts.
    for scope in ['favorite', 'interactive', 'home']:
        page.select_option('[data-moon-admin-selector]', scope)
        assert page.locator(f'[data-moon-admin-panel="{scope}"]').is_visible()
        values = page.locator(f'[data-moon-scope="{scope}"]').evaluate('f => Object.fromEntries(new FormData(f))')
        assert values == originals[scope]
    assert not posts, posts
    # A visible render responds immediately, without saving.
    canvas = page.locator('#moon-admin-preview-home canvas')
    before = canvas.screenshot()
    sun = page.locator('[data-moon-setting-key="home.moon_three.sun_intensity"]')
    sun.evaluate("c => {c.value=Number(c.value)>1 ? '0' : '8';c.dispatchEvent(new Event('input',{bubbles:true}));}")
    page.wait_for_timeout(150)
    assert canvas.screenshot() != before
    sun.evaluate("(c,v) => {c.value=v;c.dispatchEvent(new Event('input',{bubbles:true}));}", originals['home']['settings[home.moon_three.sun_intensity]'])
    for name, width in [('desktop',1490), ('mobile',390)]:
        page.set_viewport_size({'width':width, 'height':1000})
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        page.locator('[data-moon-admin-panel=home]').screenshot(path=str(OUT / f'{name}.png'))
    # Exercise the real POST/load path at three-decimal precision, restoring each scope immediately.
    baseline = SettingsParser(context.request.get(BASE + '/admin/luna-portada/').text()).values
    for scope, original in originals.items():
        key = f'settings[{scope}.moon_three.bump_scale]'
        trial = dict(original)
        trial[key] = '0.045' if float(original[key]) == 0.035 else '0.035'
        try:
            response = context.request.post(BASE + '/admin/luna-portada/index.php', form=trial)
            assert response.ok and f'saved={scope}' in response.url, response.url
            loaded = SettingsParser(response.text()).values
            assert math.isclose(float(loaded[key]), float(trial[key]), abs_tol=1e-12)
            for other_key, value in baseline.items():
                if other_key != key:
                    assert math.isclose(float(loaded[other_key]), float(value), abs_tol=1e-12) if not value.startswith('#') else loaded[other_key] == value
        finally:
            restored = context.request.post(BASE + '/admin/luna-portada/index.php', form=original)
            assert restored.ok and f'saved={scope}' in restored.url
    final = SettingsParser(context.request.get(BASE + '/admin/luna-portada/').text()).values
    assert final == baseline
    assert not errors, errors
    print(json.dumps({'sliders_checked':checked, 'precision':0.005, 'persistence':'OK (restored)',
                      'independence':'OK', 'javascript_errors':errors, 'artifacts':str(OUT)}, indent=2))
    context.close()
    browser.close()
