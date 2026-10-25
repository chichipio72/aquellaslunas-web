"""Visual, continuity, fallback, performance, and export checks for LOLA topography."""
import json
import os
import time
from datetime import datetime
from pathlib import Path
from urllib.request import urlopen

from PIL import Image, ImageChops, ImageStat
from playwright.sync_api import sync_playwright

BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:18080')
OUT = Path('/tmp/lunar-topography-experiment-checks')
OUT.mkdir(exist_ok=True)

with urlopen(BASE + '/embeds/libracion-lunar.php?data=cycle&start=1792270800') as response:
    samples = json.load(response)['samples']
full_index = max(range(len(samples)), key=lambda index: samples[index]['illumination'])

def nearest(target, start, end):
    return min(range(start, end), key=lambda index: abs(samples[index]['illumination'] - target))

indices = {
    'waxing-thin': nearest(0.10, 0, full_index),
    'waxing-quarter': nearest(0.50, 0, full_index),
    'full': full_index,
    'waning-quarter': nearest(0.50, full_index + 1, len(samples)),
}
instants = {name: int(datetime.fromisoformat(samples[index]['datetime']).timestamp()) for name, index in indices.items()}

def stage_metrics(page):
    return page.evaluate("""() => {
      const root = document.querySelector('[data-libration-widget]');
      return {profile:root.dataset.visualProfile, topography:root.dataset.topographyState,
        timestamp:root.dataset.renderTimestamp, diameter:root.dataset.diskDiameterFraction,
        ratio:root.dataset.sizeRatio, phase:root.dataset.animationPhase,
        triangles:Number(root.dataset.renderTriangles), declaredTriangles:Number(root.dataset.topographyTriangles),
        memoryMib:Number(root.dataset.topographyApproxMemoryMib),
        parameters:JSON.parse(root.dataset.visualProfileParameters)};
    }""")

def frame_sample(page, frames=90):
    return page.evaluate("""frames => new Promise(resolve => {
      const intervals = []; let previous = performance.now();
      const step = now => { intervals.push(now - previous); previous = now;
        if (intervals.length >= frames) resolve(intervals.slice(5)); else requestAnimationFrame(step); };
      requestAnimationFrame(step);
    })""", frames)

def image_difference(first, second):
    image_a = Image.open(first).convert('RGB')
    image_b = Image.open(second).convert('RGB')
    difference = ImageChops.difference(image_a, image_b)
    mean = sum(ImageStat.Stat(difference).mean) / 3
    changed = sum(1 for pixel in difference.convert('L').getdata() if pixel > 3)
    return {'mean_absolute': round(mean, 3), 'changed_fraction': round(changed / (image_a.width * image_a.height), 4)}

results = {'phases': {}, 'performance': {}, 'videos': {}}
with sync_playwright() as playwright:
    browser = playwright.chromium.launch(
        executable_path=os.environ.get('CHROMIUM_EXECUTABLE'),
        args=['--no-sandbox', '--enable-unsafe-swiftshader'],
    )
    for phase, instant in instants.items():
        page = browser.new_page(viewport={'width': 1000, 'height': 850})
        errors = []
        page.on('pageerror', lambda error: errors.append(str(error)))
        page.goto(f'{BASE}/embeds/libracion-lunar.php?at={instant}&period=night&autoplay=0&profile=nasa')
        page.wait_for_selector('[data-libration-state=ready]', timeout=60000)
        baseline = stage_metrics(page)
        baseline_path = OUT / f'{phase}-nasa.png'
        page.locator('[data-libration-stage]').screenshot(path=str(baseline_path))
        page.select_option('[data-libration-profile]', 'nasa_topography', force=True)
        page.wait_for_function("document.querySelector('[data-libration-widget]').dataset.topographyState === 'ready'", timeout=60000)
        experimental = stage_metrics(page)
        experimental_path = OUT / f'{phase}-topography.png'
        page.locator('[data-libration-stage]').screenshot(path=str(experimental_path))
        for key in ['timestamp', 'diameter', 'ratio', 'phase']:
            assert experimental[key] == baseline[key], (phase, key, baseline[key], experimental[key])
        for key, value in baseline['parameters'].items():
            if key not in ['topography', 'shadows']: assert experimental['parameters'][key] == value, (phase, key)
        assert baseline['parameters']['topography'] is False and experimental['parameters']['topography'] is True
        assert experimental['declaredTriangles'] == 262144 and experimental['triangles'] >= 262144
        assert experimental['memoryMib'] == 56 and not errors, errors
        results['phases'][phase] = image_difference(baseline_path, experimental_path)
        if phase == 'waxing-quarter':
            nasa_intervals = frame_sample(page)
            page.select_option('[data-libration-profile]', 'nasa', force=True)
            normal_intervals = frame_sample(page)
            page.select_option('[data-libration-profile]', 'nasa_topography', force=True)
            page.click('[data-libration-toggle]')
            before = int(page.locator('[data-libration-widget]').get_attribute('data-render-timestamp'))
            page.wait_for_timeout(1500)
            after = int(page.locator('[data-libration-widget]').get_attribute('data-render-timestamp'))
            assert after > before and page.locator('[data-libration-widget]').get_attribute('data-topography-state') == 'ready'
            results['performance']['desktop'] = {
                'nasa_mean_frame_ms': round(sum(normal_intervals) / len(normal_intervals), 2),
                'topography_mean_frame_ms': round(sum(nasa_intervals) / len(nasa_intervals), 2),
                'animation_advanced_seconds': round((after - before) / 1000, 1),
            }
        page.close()

    mobile = browser.new_page(viewport={'width': 390, 'height': 700})
    mobile.goto(f"{BASE}/embeds/libracion-lunar.php?at={instants['waning-quarter']}&period=night&autoplay=0&profile=nasa_topography")
    mobile.wait_for_function("document.querySelector('[data-libration-widget]').dataset.topographyState === 'ready'", timeout=60000)
    mobile_intervals = frame_sample(mobile)
    mobile.locator('[data-libration-stage]').screenshot(path=str(OUT / 'mobile-waning-quarter-topography.png'))
    mobile_state = stage_metrics(mobile)
    assert mobile_state['triangles'] >= 262144
    results['performance']['mobile'] = {'topography_mean_frame_ms': round(sum(mobile_intervals) / len(mobile_intervals), 2)}
    mobile.close()

    fallback_context = browser.new_context(viewport={'width': 700, 'height': 700})
    fallback = fallback_context.new_page()
    fallback.route('**/lola_16ppd_height_4k.png*', lambda route: route.abort())
    fallback.goto(f"{BASE}/embeds/libracion-lunar.php?at={instants['waxing-quarter']}&period=night&autoplay=0&profile=nasa_topography")
    fallback.wait_for_function("document.querySelector('[data-libration-widget]').dataset.topographyState === 'resource-fallback'", timeout=60000)
    assert 'sin desplazamiento' in fallback.locator('[data-libration-status]').inner_text()
    fallback_context.close()

    for aspect in ['4:5', '9:16']:
        page = browser.new_page(viewport={'width': 700, 'height': 850})
        page.goto(f"{BASE}/embeds/libracion-lunar.php?at={instants['waxing-quarter']}&period=night&autoplay=0&speed=8&profile=nasa_topography")
        page.wait_for_function("document.querySelector('[data-libration-widget]').dataset.topographyState === 'ready'", timeout=60000)
        page.evaluate("""() => {
          window.exportResult = null; window.exportStarted = null; window.exportError = null;
          window.addEventListener('message', event => {
            if (event.data.type === 'lunar-libration-export-started') window.exportStarted = event.data;
            if (event.data.type === 'lunar-libration-export-complete') window.exportResult = event.data;
            if (event.data.type === 'lunar-libration-export-error') window.exportError = event.data;
          });
        }""")
        started = time.monotonic()
        page.evaluate("aspect => window.postMessage({type:'lunar-libration-export', aspect}, location.origin)", aspect)
        page.wait_for_function('window.exportResult || window.exportError', timeout=600000)
        assert not page.evaluate('window.exportError')
        result = page.evaluate("""async () => {
          const blob = window.exportResult.blob; const url = URL.createObjectURL(blob);
          const video = document.createElement('video'); video.src = url;
          await new Promise((resolve, reject) => { video.onloadedmetadata = resolve; video.onerror = reject; });
          return {profile:window.exportResult.profile, width:video.videoWidth, height:video.videoHeight,
            size:blob.size, topography:document.querySelector('[data-libration-widget]').dataset.topographyState};
        }""")
        assert result['profile'] == 'nasa_topography' and result['topography'] == 'ready'
        assert result['width'] == 1080 and result['height'] == (1350 if aspect == '4:5' else 1920)
        assert result['size'] > 20000
        result['wall_seconds'] = round(time.monotonic() - started, 2)
        results['videos'][aspect] = result
        page.close()
    browser.close()

(OUT / 'results.json').write_text(json.dumps(results, indent=2), encoding='utf-8')
print(json.dumps(results, indent=2))
print('lunar topography experiment: OK', OUT)
