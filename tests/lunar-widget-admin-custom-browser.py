"""Exercise the admin-side live appearance controls for the libration widget."""
import json
import os
from pathlib import Path

from playwright.sync_api import sync_playwright

BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:18080')
SESSION_ID = os.environ['SESSION_ID']
OUT = Path('/tmp/lunar-widget-admin-custom-checks')
OUT.mkdir(exist_ok=True)


def frame_state(frame):
    return frame.evaluate("""() => {
      const root = document.querySelector('[data-libration-widget]');
      return {
        profile: root.dataset.visualProfile,
        parameters: JSON.parse(root.dataset.visualProfileParameters),
        timestamp: root.dataset.renderTimestamp,
        phase: root.dataset.animationPhase,
        diameter: root.dataset.diskDiameterFraction,
        orientation: root.dataset.presentationOrientation,
        rotation: Number(root.dataset.presentationRotationDegrees),
        playing: document.querySelector('[data-libration-toggle]')?.textContent,
        advancedDisplay: getComputedStyle(document.querySelector('.libration-widget__settings')).display,
        advancedControls: document.querySelectorAll('[data-custom-param]').length,
      };
    }""")


with sync_playwright() as playwright:
    browser_cdp = os.environ.get('BROWSER_CDP')
    browser = (
        playwright.chromium.connect_over_cdp(browser_cdp)
        if browser_cdp
        else playwright.chromium.launch(
            executable_path=os.environ.get('CHROMIUM_EXECUTABLE'),
            args=['--no-sandbox', '--enable-unsafe-swiftshader'],
        )
    )
    context = browser.new_context(viewport={'width': 1440, 'height': 1000})
    context.add_cookies([{
        'name': 'aquellas_lunas_admin',
        'value': SESSION_ID,
        'url': BASE,
    }])
    page = context.new_page()
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.goto(BASE + '/admin/widgets-lunares/')
    page.evaluate('localStorage.clear()')
    page.reload()
    page.wait_for_selector('[data-widget-preview]')
    iframe = page.locator('[data-widget-preview]')
    frame = iframe.element_handle().content_frame()
    frame.wait_for_selector('[data-libration-state=ready]', timeout=60000)

    initial = frame_state(frame)
    assert initial['advancedDisplay'] == 'none'
    assert initial['advancedControls'] >= 18
    assert page.locator('[data-libration-admin-param]').count() >= 18
    assert page.locator('[data-libration-admin-profile]').input_value() == initial['profile']
    assert initial['orientation'] == 'auto' and initial['rotation'] == 180

    if initial['playing'] == 'Pausar':
        frame.locator('[data-libration-toggle]').click()
    page.wait_for_function("document.querySelector('[data-option=autoplay]').value === '0'")
    frozen = frame_state(frame)
    page.wait_for_timeout(250)
    assert frame_state(frame)['timestamp'] == frozen['timestamp']
    original_src = iframe.get_attribute('src')

    page.select_option('[data-libration-admin-orientation]', 'north')
    page.wait_for_function("document.querySelector('[data-widget-preview]').contentDocument.querySelector('[data-libration-widget]').dataset.presentationRotationDegrees === '0'")
    north = frame_state(frame)
    assert north['orientation'] == 'north' and north['timestamp'] == frozen['timestamp']
    assert iframe.get_attribute('src') == original_src
    assert 'orientation=north' in page.locator('[data-widget-url]').input_value()
    page.select_option('[data-libration-admin-orientation]', 'south')
    page.wait_for_function("document.querySelector('[data-widget-preview]').contentDocument.querySelector('[data-libration-widget]').dataset.presentationRotationDegrees === '180'")
    south = frame_state(frame)
    assert south['orientation'] == 'south' and south['timestamp'] == frozen['timestamp']
    page.select_option('[data-libration-admin-orientation]', 'auto')
    page.wait_for_function("document.querySelector('[data-widget-preview]').contentDocument.querySelector('[data-libration-widget]').dataset.presentationOrientation === 'auto'")
    assert frame_state(frame)['timestamp'] == frozen['timestamp']

    page.select_option('[data-libration-admin-profile]', 'custom')
    page.wait_for_function("document.querySelector('[data-widget-preview]').contentDocument.querySelector('[data-libration-widget]').dataset.visualProfile === 'custom'")
    custom_defaults = frame_state(frame)
    assert custom_defaults['parameters']['sunIntensity'] == 2.6
    assert custom_defaults['parameters']['ambientIntensity'] == 0.125
    assert custom_defaults['parameters']['textureBrightness'] == 1.29
    assert custom_defaults['parameters']['normalScale'] == 1
    assert custom_defaults['parameters']['metalness'] == 0.11
    assert custom_defaults['parameters']['backgroundBrightness'] == 0
    assert custom_defaults['parameters']['backgroundGradient'] == 0
    assert custom_defaults['timestamp'] == frozen['timestamp']
    assert iframe.get_attribute('src') == original_src
    page.select_option('[data-libration-admin-profile]', 'enhanced')
    page.wait_for_function("document.querySelector('[data-widget-preview]').contentDocument.querySelector('[data-libration-widget]').dataset.visualProfile === 'enhanced'")

    page.locator('[data-libration-admin-param=sunIntensity]').evaluate("""control => {
      control.value = '4.35'; control.dispatchEvent(new Event('input', {bubbles: true}));
    }""")
    page.wait_for_function("""() => {
      const root = document.querySelector('[data-widget-preview]').contentDocument.querySelector('[data-libration-widget]');
      return root.dataset.visualProfile === 'custom' && JSON.parse(root.dataset.visualProfileParameters).sunIntensity === 4.35;
    }""")
    page.locator('[data-libration-admin-param=sunColor]').evaluate("""control => {
      control.value = '#d8e6ff'; control.dispatchEvent(new Event('input', {bubbles: true}));
    }""")
    page.locator('[data-libration-admin-param=textureContrast]').evaluate("""control => {
      control.value = '1.31'; control.dispatchEvent(new Event('input', {bubbles: true}));
    }""")
    page.locator('[data-libration-admin-param=backgroundBrightness]').evaluate("""control => {
      control.value = '0'; control.dispatchEvent(new Event('input', {bubbles: true}));
    }""")
    page.locator('[data-libration-admin-param=backgroundGradient]').evaluate("""control => {
      control.value = '0.12'; control.dispatchEvent(new Event('input', {bubbles: true}));
    }""")
    custom = frame_state(frame)
    assert custom['profile'] == 'custom'
    assert custom['parameters']['sunColor'] == '#d8e6ff'
    assert custom['parameters']['textureContrast'] == 1.31
    assert custom['parameters']['backgroundBrightness'] == 0
    assert custom['parameters']['backgroundGradient'] == 0.12
    for key in ['timestamp', 'phase', 'diameter']:
        assert custom[key] == frozen[key], (key, frozen[key], custom[key])
    assert iframe.get_attribute('src') == original_src
    assert 'profile=custom' in page.locator('[data-widget-url]').input_value()
    assert 'custom_sun=4.35' in page.locator('[data-widget-url]').input_value()
    assert 'custom_background_brightness=0' in page.locator('[data-widget-url]').input_value()
    assert 'custom_background_gradient=0.12' in page.locator('[data-widget-url]').input_value()

    page.select_option('[data-libration-admin-profile]', 'nasa')
    page.wait_for_function("document.querySelector('[data-widget-preview]').contentDocument.querySelector('[data-libration-widget]').dataset.visualProfile === 'nasa'")
    nasa = frame_state(frame)
    assert nasa['timestamp'] == frozen['timestamp'] and nasa['parameters']['sunIntensity'] == 2.1
    page.locator('[data-libration-admin-param=textureContrast]').evaluate("""control => {
      control.value = '1.42'; control.dispatchEvent(new Event('input', {bubbles: true}));
    }""")
    page.locator('[data-libration-admin-reset]').click()
    page.wait_for_function("""() => JSON.parse(document.querySelector('[data-widget-preview]').contentDocument.querySelector('[data-libration-widget]').dataset.visualProfileParameters).textureContrast === 1.08""")
    reset = frame_state(frame)
    assert reset['profile'] == 'custom' and reset['timestamp'] == frozen['timestamp']

    page.locator('[data-libration-admin-param=topography]').evaluate("""control => {
      control.checked = true; control.dispatchEvent(new Event('input', {bubbles: true}));
    }""")
    page.locator('[data-libration-admin-param=shadows]').evaluate("""control => {
      control.checked = false; control.dispatchEvent(new Event('input', {bubbles: true}));
    }""")
    page.wait_for_function("document.querySelector('[data-widget-preview]').contentDocument.querySelector('[data-libration-widget]').dataset.topographyState === 'ready'", timeout=60000)
    topography = frame_state(frame)
    assert topography['parameters']['topography'] is True
    assert topography['parameters']['shadows'] is False
    assert topography['timestamp'] == frozen['timestamp']

    shared_url = page.locator('[data-widget-url]').input_value()
    assert 'admin_preview=' not in shared_url and 'custom_topography=1' in shared_url
    page.locator('[data-widget-url]').fill(shared_url)
    page.locator('[data-widget-url]').dispatch_event('change')
    frame.wait_for_selector('[data-libration-state=ready]', timeout=60000)
    page.wait_for_function("document.querySelector('[data-libration-admin-profile]').value === 'custom'")
    restored = frame_state(frame)
    assert restored['parameters']['topography'] is True
    assert restored['parameters']['textureContrast'] == 1.08
    assert restored['parameters']['backgroundBrightness'] == 0.03
    assert restored['parameters']['backgroundGradient'] == 0

    page.evaluate("""() => {
      window.adminExportStarted = null;
      window.adminExportCanceled = null;
      window.addEventListener('message', event => {
        if (event.data?.type === 'lunar-libration-export-started') window.adminExportStarted = event.data;
        if (event.data?.type === 'lunar-libration-export-canceled') window.adminExportCanceled = event.data;
      });
    }""")
    page.wait_for_timeout(250)
    pre_export = frame_state(frame)
    page.locator('[data-export-video="4:5"]').click()
    page.wait_for_function('window.adminExportStarted !== null', timeout=60000)
    assert page.evaluate('window.adminExportStarted.profile') == 'custom'
    assert page.evaluate('window.adminExportStarted.parameters.textureContrast') == 1.08
    assert page.evaluate('window.adminExportStarted.parameters.topography') is True
    assert page.evaluate('window.adminExportStarted.parameters.backgroundBrightness') == 0.03
    assert page.evaluate('window.adminExportStarted.parameters.backgroundGradient') == 0
    assert page.evaluate('window.adminExportStarted.texture') == 'preview-normal'
    assert page.evaluate('window.adminExportStarted.orientation') == 'auto'
    assert page.evaluate('window.adminExportStarted.presentationRotationDegrees') == 180
    assert page.evaluate('window.adminExportStarted.format') == 'mp4'
    assert page.locator('[data-cancel-video]').is_visible()
    page.locator('[data-cancel-video]').click()
    page.wait_for_function('window.adminExportCanceled !== null', timeout=120000)
    page.wait_for_function("document.querySelector('[data-video-export-status]').textContent === 'Exportación cancelada.'")
    assert not page.locator('[data-cancel-video]').is_visible()
    assert not page.locator('[data-export-video="4:5"]').is_disabled()
    canceled_state = frame_state(frame)
    assert canceled_state == pre_export, (pre_export, canceled_state)

    layout = page.evaluate("""() => {
      const settingsRect = document.querySelector('.lunar-widget-admin__settings').getBoundingClientRect();
      const previewRect = document.querySelector('.lunar-widget-admin__preview').getBoundingClientRect();
      const settingsNode = document.querySelector('.lunar-widget-admin__settings');
      settingsNode.scrollTop = settingsNode.scrollHeight;
      return {settings: {left: settingsRect.left, right: settingsRect.right},
        preview: {left: previewRect.left, right: previewRect.right},
        scrollable: settingsNode.scrollHeight > settingsNode.clientHeight,
        overflow: document.documentElement.scrollWidth > innerWidth + 1};
    }""")
    assert layout['settings']['right'] <= layout['preview']['left'] + 1
    assert layout['scrollable'] and not layout['overflow']
    page.screenshot(path=str(OUT / 'desktop-live-controls.png'), full_page=True)
    assert not errors, errors

    mobile = context.new_page()
    mobile.set_viewport_size({'width': 390, 'height': 844})
    mobile.goto(BASE + '/admin/widgets-lunares/')
    mobile.wait_for_selector('[data-widget-preview]')
    mobile_frame = mobile.locator('[data-widget-preview]').element_handle().content_frame()
    mobile_frame.wait_for_selector('[data-libration-state=ready]', timeout=60000)
    mobile_layout = mobile.evaluate("""() => ({
      width: innerWidth,
      scrollWidth: document.documentElement.scrollWidth,
      settingsBottom: document.querySelector('.lunar-widget-admin__settings').getBoundingClientRect().bottom,
      previewTop: document.querySelector('.lunar-widget-admin__preview').getBoundingClientRect().top,
    })""")
    assert mobile_layout['scrollWidth'] <= mobile_layout['width'] + 1
    assert mobile_layout['previewTop'] >= mobile_layout['settingsBottom'] - 1
    mobile.screenshot(path=str(OUT / 'mobile-live-controls.png'), full_page=True)
    mobile.close()
    context.close()
    browser.close()

print(json.dumps({'frozen_timestamp': frozen['timestamp'], 'shared_url': shared_url, 'layout': layout, 'artifacts': str(OUT)}, indent=2))
print('lunar widget admin custom controls: OK')
