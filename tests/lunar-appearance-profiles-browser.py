"""Compare lunar visual profiles without changing geometry and verify video export."""
import json
import os
from pathlib import Path
from urllib.request import urlopen

from playwright.sync_api import sync_playwright

BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:18080')
OUT = Path('/tmp/lunar-appearance-profile-checks')
OUT.mkdir(exist_ok=True)

with urlopen(BASE + '/embeds/libracion-lunar.php?data=cycle&start=1792270800') as response:
    samples = json.load(response)['samples']
full = max(samples, key=lambda sample: sample['illumination'])
partial = min(samples, key=lambda sample: abs(sample['illumination'] - 0.5))
instants = {'full': int(__import__('datetime').datetime.fromisoformat(full['datetime']).timestamp()),
            'partial': int(__import__('datetime').datetime.fromisoformat(partial['datetime']).timestamp())}

expected = {
    'nasa': {'textureContrast': 1.08, 'textureSaturation': 0.78, 'ambientIntensity': 0.035, 'normalScaleX': 1, 'glowScale': 0},
    'telescope': {'textureSaturation': 0.05, 'ambientIntensity': 0.02, 'normalScaleX': 1, 'glowScale': 0.08},
}

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(
        executable_path=os.environ.get('CHROMIUM_EXECUTABLE'),
        args=['--no-sandbox', '--enable-unsafe-swiftshader'],
    )
    for phase, instant in instants.items():
        page = browser.new_page(viewport={'width': 1000, 'height': 850})
        errors = []
        page.on('pageerror', lambda error: errors.append(str(error)))
        page.goto(f'{BASE}/embeds/libracion-lunar.php?at={instant}&period=night&autoplay=0&profile=enhanced')
        page.wait_for_selector('[data-libration-state=ready]', timeout=60000)
        root = page.locator('[data-libration-widget]')
        baseline = page.evaluate("""() => {
          const root = document.querySelector('[data-libration-widget]');
          const payload = JSON.parse(document.querySelector('[data-libration-payload]').textContent);
          return {timestamp:root.dataset.renderTimestamp, diameter:root.dataset.diskDiameterFraction,
            sizeRatio:root.dataset.sizeRatio, phase:root.dataset.animationPhase, albedo:payload.textures.albedo,
            parameters:JSON.parse(root.dataset.visualProfileParameters)};
        }""")
        assert root.get_attribute('data-visual-profile') == 'enhanced'
        page.screenshot(path=str(OUT / f'{phase}-enhanced.png'))
        for profile in ['nasa', 'telescope', 'enhanced']:
            page.select_option('[data-libration-profile]', profile, force=True)
            state = page.evaluate("""() => {
              const root = document.querySelector('[data-libration-widget]');
              return {profile:root.dataset.visualProfile, timestamp:root.dataset.renderTimestamp,
                diameter:root.dataset.diskDiameterFraction, sizeRatio:root.dataset.sizeRatio,
                phase:root.dataset.animationPhase, parameters:JSON.parse(root.dataset.visualProfileParameters)};
            }""")
            assert state['profile'] == profile and f'profile={profile}' in page.url
            for key in ['timestamp', 'diameter', 'sizeRatio', 'phase']:
                assert state[key] == baseline[key], (phase, profile, key, state[key], baseline[key])
            if profile in expected:
                for key, value in expected[profile].items():
                    assert state['parameters'][key] == value, (profile, key, state['parameters'])
            if profile != 'enhanced':
                page.screenshot(path=str(OUT / f'{phase}-{profile}.png'))
        assert not errors, errors
        page.close()

    for aspect, profile in [('4:5', 'nasa'), ('9:16', 'telescope')]:
        page = browser.new_page(viewport={'width': 700, 'height': 850})
        page.goto(f"{BASE}/embeds/libracion-lunar.php?at={instants['partial']}&period=night&autoplay=0&speed=8&profile={profile}")
        page.wait_for_selector('[data-libration-state=ready]', timeout=60000)
        page.evaluate("""() => {
          window.exportResult = null; window.exportStarted = null; window.exportError = null;
          window.addEventListener('message', event => {
            if (event.data.type === 'lunar-libration-export-started') window.exportStarted = event.data;
            if (event.data.type === 'lunar-libration-export-complete') window.exportResult = event.data;
            if (event.data.type === 'lunar-libration-export-error') window.exportError = event.data;
          });
        }""")
        page.evaluate("aspect => window.postMessage({type:'lunar-libration-export', aspect}, location.origin)", aspect)
        page.wait_for_function('window.exportStarted || window.exportError', timeout=120000)
        assert not page.evaluate('window.exportError')
        assert page.evaluate('window.exportStarted.profile') == profile
        page.wait_for_function('window.exportResult || window.exportError', timeout=300000)
        result = page.evaluate("""async () => {
          const blob = window.exportResult.blob;
          const url = URL.createObjectURL(blob);
          const video = document.createElement('video'); video.src = url;
          await new Promise((resolve, reject) => { video.onloadedmetadata = resolve; video.onerror = reject; });
          return {profile:window.exportResult.profile, width:video.videoWidth, height:video.videoHeight,
            size:blob.size, selected:document.querySelector('[data-libration-widget]').dataset.visualProfile};
        }""")
        assert result['profile'] == profile and result['selected'] == profile
        assert result['width'] == 1080 and result['height'] == (1920 if aspect == '9:16' else 1350)
        assert result['size'] > 20000, result
        print('video', aspect, profile, result, flush=True)
        page.close()
    browser.close()

print('lunar visual profiles: OK', instants)
