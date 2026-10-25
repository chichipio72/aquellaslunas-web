"""Validate deterministic MP4 export, fallback, cancelation and state restoration."""

import json
import os
import struct
import time
from pathlib import Path

from playwright.sync_api import sync_playwright


BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:18080')
OUT = Path('/tmp/lunar-mp4-export-checks')
OUT.mkdir(exist_ok=True)
CHROMIUM = os.environ.get('CHROMIUM_EXECUTABLE')


def top_level_boxes(data):
    boxes = []
    offset = 0
    while offset + 8 <= len(data):
        size = struct.unpack_from('>I', data, offset)[0]
        name = data[offset + 4:offset + 8].decode('latin1')
        if size == 1:
            size = struct.unpack_from('>Q', data, offset + 8)[0]
        elif size == 0:
            size = len(data) - offset
        if size < 8 or offset + size > len(data):
            break
        boxes.append((name, offset, size))
        offset += size
    return boxes


def box_offsets(data, name):
    marker = name.encode('ascii')
    cursor = 0
    offsets = []
    while True:
        marker_offset = data.find(marker, cursor)
        if marker_offset < 4:
            break
        start = marker_offset - 4
        size = struct.unpack_from('>I', data, start)[0]
        if size >= 8 and start + size <= len(data):
            offsets.append(start)
        cursor = marker_offset + 4
    return offsets


def inspect_mp4(path, expected_frames, expected_duration):
    data = path.read_bytes()
    boxes = top_level_boxes(data)
    names = [box[0] for box in boxes]
    assert names[0] == 'ftyp' and 'moov' in names and 'mdat' in names, names
    assert names.index('moov') < names.index('mdat'), names
    assert b'avc1' in data, 'No AVC sample entry found.'

    sample_counts = [struct.unpack_from('>I', data, offset + 16)[0] for offset in box_offsets(data, 'stsz')]
    assert expected_frames in sample_counts, sample_counts

    timing = None
    for offset in box_offsets(data, 'stts'):
        entry_count = struct.unpack_from('>I', data, offset + 12)[0]
        entries = [struct.unpack_from('>II', data, offset + 16 + index * 8) for index in range(entry_count)]
        if sum(count for count, _ in entries) == expected_frames:
            timing = entries
            break
    assert timing is not None, 'No timing table matching the encoded frame count.'
    assert len({delta for _, delta in timing}) == 1, timing

    mdhd_offset = box_offsets(data, 'mdhd')[0]
    version = data[mdhd_offset + 8]
    timescale_offset = mdhd_offset + (28 if version == 1 else 20)
    timescale = struct.unpack_from('>I', data, timescale_offset)[0]
    media_duration = sum(count * delta for count, delta in timing) / timescale
    frame_delta = timing[0][1] / timescale
    assert abs(media_duration - expected_duration) < 1e-6, (media_duration, expected_duration)
    assert abs(frame_delta - 1 / 30) < 1e-9, frame_delta
    return {
        'bytes': len(data),
        'boxes': names,
        'samples': expected_frames,
        'duration': media_duration,
        'frame_delta': frame_delta,
    }


def state(page):
    return page.evaluate("""() => { const root=document.querySelector('[data-libration-widget]'); return {
      timestamp:root.dataset.renderTimestamp, phase:root.dataset.animationPhase,
      profile:root.dataset.visualProfile, parameters:root.dataset.visualProfileParameters,
      button:document.querySelector('[data-libration-toggle]')?.textContent
    }; }""")


def install_events(page):
    page.evaluate("""() => {
      window.exportStarted=null; window.exportProgress=null; window.exportResult=null;
      window.exportError=null; window.exportCanceled=null;
      window.addEventListener('message', event => {
        if(event.data?.type==='lunar-libration-export-started') window.exportStarted=event.data;
        if(event.data?.type==='lunar-libration-export-progress') window.exportProgress=event.data;
        if(event.data?.type==='lunar-libration-export-complete') window.exportResult=event.data;
        if(event.data?.type==='lunar-libration-export-error') window.exportError=event.data;
        if(event.data?.type==='lunar-libration-export-canceled') window.exportCanceled=event.data;
      });
    }""")


def export_video(page, aspect, target, timeout=600000):
    before = state(page)
    install_events(page)
    heap_start = page.evaluate("performance.memory?.usedJSHeapSize || 0")
    started_at = time.monotonic()
    page.evaluate("aspect => window.postMessage({type:'lunar-libration-export',aspect},location.origin)", aspect)
    page.wait_for_function('window.exportStarted || window.exportError', timeout=120000)
    assert not page.evaluate('window.exportError'), page.evaluate('window.exportError')
    deadline = time.monotonic() + timeout / 1000
    heap_peak = heap_start
    while time.monotonic() < deadline:
        heap_peak = max(heap_peak, page.evaluate("performance.memory?.usedJSHeapSize || 0"))
        if page.evaluate('Boolean(window.exportResult || window.exportError)'):
            break
        page.wait_for_timeout(250)
    assert page.evaluate('window.exportResult || window.exportError'), 'Export timed out.'
    assert not page.evaluate('window.exportError'), page.evaluate('window.exportError')
    result = page.evaluate("""async () => {
      const {blob,...metadata}=window.exportResult;
      const url=URL.createObjectURL(blob); const video=document.createElement('video'); video.src=url;
      await new Promise((resolve,reject)=>{video.onloadedmetadata=resolve;video.onerror=reject;});
      const media={width:video.videoWidth,height:video.videoHeight,duration:video.duration,size:blob.size,type:blob.type};
      URL.revokeObjectURL(url); return {...metadata,media};
    }""")
    with page.expect_download() as download_info:
        page.evaluate("""() => { const link=document.createElement('a'); link.href=URL.createObjectURL(window.exportResult.blob);
          link.download='export'; link.click(); }""")
    download_info.value.save_as(target)
    after = state(page)
    assert after == before, (before, after)
    result['elapsed_seconds'] = round(time.monotonic() - started_at, 3)
    result['heap_growth_mib'] = round(max(0, heap_peak - heap_start) / 1048576, 2)
    return result


with sync_playwright() as playwright:
    browser = playwright.chromium.launch(
        executable_path=CHROMIUM,
        args=['--no-sandbox', '--enable-unsafe-swiftshader'],
    )
    reports = {}

    page = browser.new_page(viewport={'width': 900, 'height': 850}, accept_downloads=True)
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.goto(BASE + '/embeds/libracion-lunar.php?date=2026-10-17&time=21:00&period=night&autoplay=0&speed=8&profile=nasa')
    page.wait_for_selector('[data-libration-state=ready]', timeout=60000)
    feed_path = OUT / 'libracion-feed.mp4'
    feed = export_video(page, '4:5', feed_path)
    assert feed['format'] == 'mp4' and feed['extension'] == 'mp4'
    assert feed['fps'] == 30 and feed['frameCount'] == 120 and feed['duration'] == 4
    assert feed['media']['width'] == 1080 and feed['media']['height'] == 1350
    assert 'avc1' in feed['mimeType'] and feed['media']['type'].startswith('video/mp4')
    feed['file'] = inspect_mp4(feed_path, 120, 4)
    assert feed['elapsed_seconds'] > feed['duration'], feed
    reports['feed'] = feed
    assert not errors, errors
    page.close()

    page = browser.new_page(viewport={'width': 900, 'height': 850}, accept_downloads=True)
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.goto(BASE + '/embeds/libracion-lunar.php?date=2026-10-17&time=21:00&period=night&autoplay=0&speed=8&profile=nasa')
    page.wait_for_selector('[data-libration-state=ready]', timeout=60000)
    page.locator('[data-custom-param=sunColor]').evaluate("el=>{el.value='#d8e6ff';el.dispatchEvent(new Event('input',{bubbles:true}));}")
    page.locator('[data-custom-param=textureContrast]').evaluate("el=>{el.value='1.31';el.dispatchEvent(new Event('input',{bubbles:true}));}")
    page.locator('[data-custom-param=displacementScale]').evaluate("el=>{el.value='1.15';el.dispatchEvent(new Event('input',{bubbles:true}));}")
    page.locator('[data-custom-param=topography]').evaluate("el=>{el.checked=true;el.dispatchEvent(new Event('input',{bubbles:true}));}")
    page.locator('[data-custom-param=shadows]').evaluate("el=>{el.checked=true;el.dispatchEvent(new Event('input',{bubbles:true}));}")
    page.wait_for_function("document.querySelector('[data-libration-widget]').dataset.topographyState === 'ready'", timeout=120000)
    vertical_path = OUT / 'libracion-vertical-topography.mp4'
    vertical = export_video(page, '9:16', vertical_path, timeout=900000)
    assert vertical['format'] == 'mp4' and vertical['frameCount'] == 120
    assert vertical['media']['width'] == 1080 and vertical['media']['height'] == 1920
    assert vertical['profile'] == 'custom' and vertical['parameters']['topography'] is True
    assert vertical['parameters']['shadows'] is True and vertical['parameters']['sunColor'] == '#d8e6ff'
    vertical['file'] = inspect_mp4(vertical_path, 120, 4)
    reports['vertical_topography'] = vertical
    assert not errors, errors
    page.close()

    page = browser.new_page(viewport={'width': 800, 'height': 800})
    page.goto(BASE + '/embeds/libracion-lunar.php?date=2026-10-17&time=21:00&period=night&autoplay=0&speed=8&profile=nasa')
    page.wait_for_selector('[data-libration-state=ready]', timeout=60000)
    frozen = state(page)
    install_events(page)
    page.evaluate("window.postMessage({type:'lunar-libration-export',aspect:'9:16'},location.origin)")
    page.wait_for_function('window.exportProgress?.progress > 0.02 || window.exportError', timeout=120000)
    page.evaluate("window.postMessage({type:'lunar-libration-export-cancel'},location.origin)")
    page.wait_for_function('window.exportCanceled || window.exportError', timeout=120000)
    assert page.evaluate('window.exportCanceled && !window.exportError')
    assert state(page) == frozen
    reports['cancel'] = {'restored': True}
    page.close()

    context = browser.new_context(accept_downloads=True)
    context.add_init_script("Object.defineProperty(globalThis,'VideoEncoder',{value:undefined,configurable:true});")
    page = context.new_page()
    page.goto(BASE + '/embeds/libracion-lunar.php?date=2026-10-17&time=21:00&period=night&autoplay=0&speed=8&profile=nasa')
    page.wait_for_selector('[data-libration-state=ready]', timeout=60000)
    fallback_path = OUT / 'libracion-fallback.webm'
    fallback = export_video(page, '4:5', fallback_path, timeout=180000)
    assert fallback['format'] == 'webm' and fallback['extension'] == 'webm'
    assert fallback['media']['width'] == 1080 and fallback['media']['height'] == 1350
    assert fallback['media']['type'].startswith('video/webm')
    reports['fallback'] = fallback
    context.close()

    context = browser.new_context()
    context.add_init_script("""Object.defineProperty(globalThis,'VideoEncoder',{value:undefined,configurable:true});
      Object.defineProperty(globalThis,'MediaRecorder',{value:undefined,configurable:true});""")
    page = context.new_page()
    page.goto(BASE + '/embeds/libracion-lunar.php?date=2026-10-17&time=21:00&period=night&autoplay=0&speed=8&profile=nasa')
    page.wait_for_selector('[data-libration-state=ready]', timeout=60000)
    frozen = state(page)
    install_events(page)
    page.evaluate("window.postMessage({type:'lunar-libration-export',aspect:'4:5'},location.origin)")
    page.wait_for_function('window.exportError', timeout=120000)
    assert state(page) == frozen
    reports['error_recovery'] = {'restored': True, 'message': page.evaluate('window.exportError.message')}
    context.close()

    browser.close()

print(json.dumps(reports, indent=2, ensure_ascii=False))
print('lunar MP4 export: OK')
