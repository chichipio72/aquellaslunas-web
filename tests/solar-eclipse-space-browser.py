"""Real WebGL interaction checks. Usage: python tests/solar-eclipse-space-browser.py [base_url] [artifacts]."""
import os
import sys
from pathlib import Path
from playwright.sync_api import sync_playwright

base = sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:18080'
out = Path(sys.argv[2] if len(sys.argv) > 2 else '/tmp/solar-space-captures')
out.mkdir(parents=True, exist_ok=True)
with sync_playwright() as p:
    launch = {'args': ['--no-sandbox', '--enable-unsafe-swiftshader']}
    if os.environ.get('CHROMIUM_EXECUTABLE'):
        launch['executable_path'] = os.environ['CHROMIUM_EXECUTABLE']
    browser = p.chromium.launch(**launch)
    for width, height in [(1000, 700), (390, 700), (320, 568), (740, 400)]:
        print(f'Checking {width}x{height}', flush=True)
        page = browser.new_page(viewport={'width': width, 'height': height})
        errors = []
        page.on('pageerror', lambda e: errors.append(str(e)))
        page.on('console', lambda m: errors.append(m.text) if m.type == 'error' else None)
        page.goto(base + '/embeds/eclipse-solar-espacio.php?date=2026-08-12&autoplay=0')
        page.wait_for_selector('[data-space-eclipse-state=ready]')
        root = page.locator('[data-solar-space-eclipse]')
        layout = page.evaluate("""() => {
          const rect = selector => { const r=document.querySelector(selector).getBoundingClientRect(); return {left:r.left,right:r.right,top:r.top,bottom:r.bottom,width:r.width,height:r.height}; };
          const controls=rect('.solar-space-eclipse__controls');
          const actions=rect('.solar-space-eclipse__actions');
          const transport=rect('.solar-space-eclipse__transport');
          const timeline=rect('.solar-space-eclipse__timeline');
          const contacts=rect('[data-eclipse-contact-marks]');
          const speed=rect('.solar-space-eclipse__speed');
          const note=rect('.solar-space-eclipse__scale-note');
          const buttonTops=[...document.querySelectorAll('.solar-space-eclipse__actions button')].map(button=>button.getBoundingClientRect().top);
          const payload=JSON.parse(document.querySelector('[data-real-eclipse-payload]').textContent).eclipse;
          const start=Date.parse(payload.timeline_start),end=Date.parse(payload.timeline_end);
          const markErrors=[...document.querySelectorAll('[data-eclipse-contact-marks] span')].map(mark=>{
            const expected=contacts.left+Math.max(0,Math.min(1,(Date.parse(payload.contacts[mark.textContent])-start)/(end-start)))*contacts.width;
            const actual=mark.getBoundingClientRect().left+mark.getBoundingClientRect().width/2;
            return Math.abs(actual-expected);
          });
          return {controls,actions,transport,timeline,contacts,speed,note,buttonTops,markErrors,
            contactsBackground:getComputedStyle(document.querySelector('[data-eclipse-contact-marks]')).backgroundColor,
            noteInsideStage:document.querySelector('.solar-space-eclipse__stage').contains(document.querySelector('.solar-space-eclipse__scale-note'))};
        }""")
        assert layout['actions']['bottom'] < layout['transport']['top'] + 1
        assert layout['timeline']['width'] > layout['transport']['width'] * .65
        assert 0 <= layout['speed']['left'] - layout['timeline']['right'] <= 10
        assert abs(layout['speed']['right'] - layout['transport']['right']) < 2
        assert layout['contacts']['right'] < layout['speed']['left']
        assert layout['note']['bottom'] < layout['controls']['top']
        assert layout['noteInsideStage']
        assert layout['contactsBackground'] == 'rgba(0, 0, 0, 0)'
        assert max(layout['markErrors']) < 1.5
        if width > 600:
            assert max(layout['buttonTops']) - min(layout['buttonTops']) < 2
        canvas = page.locator('canvas')
        indicator = page.locator('[data-space-sun]')
        initial = canvas.screenshot()
        initial_moon = root.get_attribute('data-moon-relative-position')
        page.mouse.move(width / 2, height / 2)
        page.mouse.down()
        page.mouse.move(width / 2 + 120, height / 2 + 30, steps=5)
        page.mouse.up()
        assert canvas.screenshot() != initial, 'Orbit must work while paused'
        assert root.get_attribute('data-moon-relative-position') == initial_moon, 'Orbit must not change astronomy'
        page.locator('[data-space-reset]').click()
        page.mouse.move(0, 0)
        assert canvas.screenshot() == initial, 'Reset must restore framing without changing time'
        follow = page.locator('[data-space-follow]')
        follow.click()
        assert follow.get_attribute('aria-pressed') == 'true'
        slider = page.locator('input[data-eclipse-progress]')
        slider.focus()
        slider.press('End')
        assert root.get_attribute('data-moon-relative-position') != initial_moon
        page.locator('[data-eclipse-maximum]').click()
        assert root.get_attribute('data-moon-relative-position') == initial_moon
        follow.click()
        page.locator('[data-space-reset]').click()
        page.locator('[data-eclipse-toggle]').click()
        before = root.get_attribute('data-eclipse-progress')
        page.wait_for_timeout(200)
        assert root.get_attribute('data-eclipse-progress') != before
        page.locator('[data-eclipse-toggle]').click()
        # Sweep a full orbit: the Sun reference must remain visible, including behind the camera.
        page.mouse.move(width / 2, height / 2)
        page.mouse.down()
        page.mouse.move(width / 2, height / 2 - 90, steps=2)
        page.mouse.up()
        seen = set()
        for step in range(16 if width == 1000 else 3):
            page.mouse.move(width / 2, height / 2)
            page.mouse.down()
            page.mouse.move(width / 2 + 68, height / 2, steps=2)
            page.mouse.up()
            page.wait_for_timeout(30)
            assert indicator.is_visible()
            seen.add(indicator.get_attribute('data-sun-in-frame'))
            if indicator.get_attribute('data-sun-in-frame') == 'true' and not (out / f'{width}-sun.png').exists():
                page.screenshot(path=str(out / f'{width}-sun.png'))
        # Narrow portraits have a smaller horizontal field; desktop must see the Sun during the sweep.
        if width == 1000:
            assert seen == {'true', 'false'}, seen
        page.locator('[data-space-reset]').click()
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        for button in page.locator('.solar-space-eclipse__controls button').all():
            bounds = button.bounding_box()
            assert bounds['x'] >= 0 and bounds['y'] + bounds['height'] <= height
        page.screenshot(path=str(out / f'{width}x{height}.png'))
        assert not errors, errors
        page.close()
    for query in ['date=2026-02-17', 'date=2026-08-12&controls=0', 'date=2026-08-12&rotation=locked']:
        page = browser.new_page()
        page.goto(base + '/embeds/eclipse-solar-espacio.php?autoplay=0&' + query)
        page.wait_for_selector('[data-space-eclipse-state=ready]')
        assert page.locator('[data-space-sun]').is_visible()
        page.screenshot(path=str(out / ('variant-' + str(len(list(out.glob('variant*')))) + '.png')))
        page.close()
    if os.environ.get('SOLAR_SPACE_LAYOUT_ONLY') == '1':
        browser.close()
        print('solar-eclipse-space-browser: OK (responsive controls layout)')
        raise SystemExit(0)
    # Instrument this renderer only in the test response: inspect the actual Three.js
    # meshes, light and shader uniforms without adding a public diagnostic API.
    def inspect_renderer(route):
        response = route.fetch()
        source = response.text().replace("root.classList.add('is-ready');", "window.__spaceFrame = {sun, moon, sunlight, earth, penumbra, umbra, antumbra, camera, uniforms, renderer}; root.classList.add('is-ready');")
        source = source.replace('updateCamera(); updateSunIndicator();', 'if (!window.__sideTest) updateCamera(); updateSunIndicator();')
        route.fulfill(response=response, body=source)

    inspect_frame = """async () => {
      const f = window.__spaceFrame;
      const root = document.querySelector('[data-solar-space-eclipse]');
      const payload = JSON.parse(root.querySelector('[data-real-eclipse-payload]').textContent);
      const {interpolateAtTime} = await import('/assets/js/solar-eclipse-space-geometry.js?v=20261017-long-cones');
      const e = payload.eclipse;
      const instant = Date.parse(e.timeline_start) + (Date.parse(e.timeline_end) - Date.parse(e.timeline_start)) * Number(root.dataset.eclipseProgress);
      const s = interpolateAtTime(e.samples, instant);
      const errors = [];
      const near = (a, b, limit = 1e-5) => { if (!Number.isFinite(a) || !Number.isFinite(b) || Math.abs(a - b) > limit) errors.push(`${a} != ${b}`); };
      const real = (v) => f.moon.position.clone().set(v.x, v.z, -v.y).divideScalar(s.earth_radius_km);
      const realMoon = real(s.moon_position_inertial_km), realSun = real(s.sun_position_inertial_km);
      const direction = realSun.clone().sub(realMoon).normalize();
      const origin = realMoon.clone().addScaledVector(direction, -realMoon.dot(direction));
      near(f.sun.position.clone().sub(f.moon.position).normalize().dot(direction), 1);
      near(f.sunlight.position.clone().sub(f.sunlight.target.position).normalize().dot(direction), 1);
      near(f.moon.position.clone().sub(origin).cross(direction).length(), 0);
      near(f.moon.position.dot(direction), e.animation.distance_scale);
      near(f.uniforms.eclipseSunDirection.value.distanceTo(direction),0);
      near(f.uniforms.eclipseSunPosition.value.distanceTo(realSun), 0);
      near(f.uniforms.eclipseMoonPosition.value.distanceTo(realMoon), 0);
      if (f.penumbra.material.depthWrite || !f.penumbra.material.depthTest || f.penumbra.material.side !== 1) errors.push('Invalid transparent depth policy');
      if (f.penumbra.material.blending !== 1 || f.umbra.material.blending !== 1 || f.antumbra.material.blending !== 1) errors.push('Cone surfaces must use normal blending');
      for (const cone of [f.penumbra,f.umbra,f.antumbra]) {
        if (!(cone.material.uniforms.contourWeight.value > cone.material.uniforms.fillWeight.value)) errors.push('Cone fill dominates its contour');
      }
      near(f.earth.rotation.y, s.greenwich_sidereal_angle_degrees * Math.PI / 180);
      const axisU = (v) => v.dot(direction);
      const ringsOf = (mesh) => {
        const attribute = mesh.geometry.getAttribute('position'), tip = mesh.userData.tip;
        const n = tip ? attribute.count - 1 : attribute.count / 2;
        return [0, 1].map(ring => {
          const center = f.moon.position.clone().set(0, 0, 0);
          const isTip = (tip === 'start' && ring === 0) || (tip === 'end' && ring === 1);
          if (isTip) center.fromBufferAttribute(attribute, attribute.count - 1);
          else {
            const offset = tip ? 0 : ring * n;
            for (let j = 0; j < n - 1; j++) center.add(f.moon.position.clone().fromBufferAttribute(attribute, offset + j));
            center.divideScalar(n - 1);
          }
          const radius = isTip ? 0 : f.moon.position.clone().fromBufferAttribute(attribute, tip ? 0 : ring * n).distanceTo(center);
          near(center.clone().sub(origin).cross(direction).length(), 0, 1e-5);
          return {center, radius};
        });
      };
      if (f.renderer.info.render.calls > 8) errors.push('Unexpected extra render passes');
      const pen = ringsOf(f.penumbra);
      const core = [ringsOf(f.umbra), ...(f.antumbra.visible ? [ringsOf(f.antumbra)] : [])];
      near(pen[0].center.distanceTo(f.moon.position), 0);
      near(pen[1].center.clone().sub(pen[0].center).normalize().dot(direction), -1);
      const radiusAt = (rings, u) => {
        for (let i = 1; i < rings.length; i++) {
          const a = rings[i - 1], b = rings[i], au = axisU(a.center), bu = axisU(b.center);
          if (au - bu > 1e-8 && u < au + 1e-6 && u > bu - 1e-6) return a.radius + (b.radius - a.radius) * (au - u) / (au - bu);
        }
        return null;
      };
      near(pen[0].radius,s.moon_radius_km/s.earth_radius_km);
      if (!(pen[1].radius>pen[0].radius)) errors.push('Penumbra must diverge');
      near(core[0][1].radius,0);
      if (f.antumbra.visible) near(core[0][1].center.distanceTo(core[1][0].center),0);
      const projected = [f.sun.position, f.moon.position, pen[1].center].map(v => v.clone().project(f.camera));
      const [a,b,c] = projected;
      near((b.x-a.x)*(c.y-a.y)-(b.y-a.y)*(c.x-a.x), 0, 1e-4);
      return errors;
    }"""
    for date in ['2026-08-12', '2026-02-17', '2025-03-29', '2023-04-20']:
        print(f'Checking rendered alignment {date}', flush=True)
        page = browser.new_page(viewport={'width': 900, 'height': 640})
        errors = []
        page.on('pageerror', lambda e: errors.append(str(e)))
        page.on('console', lambda m: errors.append(m.text) if m.type == 'error' else None)
        page.route('**/assets/js/solar-eclipse-space-widget.js*', inspect_renderer)
        page.goto(base + '/embeds/eclipse-solar-espacio.php?autoplay=0&date=' + date)
        page.wait_for_selector('[data-space-eclipse-state=ready]')
        initial_moon = page.locator('[data-solar-space-eclipse]').get_attribute('data-moon-relative-position')
        for view_name in ['earth', 'system']:
            page.locator('[data-space-view=' + view_name + ']').click()
            assert page.locator('[data-solar-space-eclipse]').get_attribute('data-moon-relative-position') == initial_moon
        for instant in ['start', 'maximum', 'end']:
            if instant == 'maximum':
                page.locator('[data-eclipse-maximum]').click()
            else:
                page.locator('input[data-eclipse-progress]').press('Home' if instant == 'start' else 'End')
            page.evaluate('''() => { window.__sideTest=true; const f=window.__spaceFrame; const d=f.sun.position.clone().sub(f.moon.position).normalize(); const side=d.clone().cross(d.clone().set(0,1,0)).normalize(); const target=f.moon.position.clone().multiplyScalar(.5); f.camera.position.copy(target).addScaledVector(side, f.moon.position.length()*1.2); f.camera.lookAt(target); f.camera.updateMatrixWorld(); f.renderer.render(f.earth.parent,f.camera); }''')
            assert not page.evaluate(inspect_frame)
            page.screenshot(path=str(out / f'side-{date}-{instant}.png'))
            page.evaluate('window.__sideTest=false')
            for view in range(3):
                assert not page.evaluate(inspect_frame), (date, instant, view, page.evaluate(inspect_frame))
                if instant == 'maximum':
                    page.screenshot(path=str(out / f'geometry-{date}-{view}.png'))
                page.mouse.move(450, 300)
                page.mouse.down()
                page.mouse.move(640, 265, steps=2)
                page.mouse.up()
            page.locator('[data-space-reset]').click()
        page.locator('[data-eclipse-maximum]').click()
        page.locator('[data-space-view=earth]').click()
        page.screenshot(path=str(out / f'earth-{date}.png'))
        occlusion = page.evaluate("""() => {
          // Close-up keeps the hybrid core footprint wider than a pixel,
          // avoiding mixed MSAA samples of foreground and occluded walls.
          window.__sideTest=true;
          const f=window.__spaceFrame, d=f.sun.position.clone().sub(f.moon.position).normalize();
          const origin=f.moon.position.clone().addScaledVector(d,-f.moon.position.dot(d));
          const surface=origin.lengthSq()<1 ? origin.clone().addScaledVector(d,Math.sqrt(1-origin.lengthSq())) : origin.clone().normalize();
          f.camera.position.copy(surface).multiplyScalar(1.5); f.camera.lookAt(0,0,0); f.camera.updateMatrixWorld();
          const gl=f.renderer.getContext(), rgba=new Uint8Array(4);
          const read=()=> { f.renderer.render(f.earth.parent,f.camera); gl.readPixels(Math.floor(f.renderer.domElement.width/2), Math.floor(f.renderer.domElement.height/2),1,1,gl.RGBA,gl.UNSIGNED_BYTE,rgba); return Array.from(rgba); };
          const cones=[f.penumbra,f.umbra,f.antumbra], original=cones.map(c=>c.visible);
          const foreground=read();
          // For partial eclipses the core misses Earth and can legitimately lie
          // between this limb-facing camera and Earth. Test the intersecting
          // penumbra separately, and retain that foreground core in the scene.
          if (origin.lengthSq()>1) { f.umbra.visible=false; f.antumbra.visible=false; }
          const visible=cones.map(c=>c.visible), full=read();
          cones.forEach(c=>c.visible=false); const earthOnly=read();
          cones.forEach((c,i)=>c.visible=visible[i]); f.earth.visible=false; const conesOnly=read();
          cones.forEach(c=>c.visible=false); const empty=read();
          f.earth.visible=true; cones.forEach((c,i)=>c.visible=original[i]);
          window.__sideTest=false;
          return {full,earthOnly,conesOnly,empty,foreground};
        }""")
        separation = page.evaluate("""() => {
          window.__sideTest=true;
          const f=window.__spaceFrame;
          const d=f.uniforms.eclipseSunDirection.value.clone();
          const realMoon=f.uniforms.eclipseMoonPosition.value;
          const origin=realMoon.clone().addScaledVector(d,-realMoon.dot(d));
          const surface=origin.lengthSq()<1 ? origin.clone().addScaledVector(d,Math.sqrt(1-origin.lengthSq())) : origin.clone().normalize();
          f.camera.position.copy(surface).multiplyScalar(1.5);f.camera.lookAt(0,0,0);f.camera.updateMatrixWorld();
          const objects=[f.moon,f.sun,f.penumbra,f.umbra,f.antumbra], visible=objects.map(o=>o.visible);
          objects.forEach(o=>o.visible=false);
          const positions=[f.moon.position.clone(),f.sun.position.clone()];
          const gl=f.renderer.getContext(), rgba=new Uint8Array(16*16*4);
          const read=()=> { f.renderer.render(f.earth.parent,f.camera);gl.readPixels(Math.floor(f.renderer.domElement.width/2)-8,Math.floor(f.renderer.domElement.height/2)-8,16,16,gl.RGBA,gl.UNSIGNED_BYTE,rgba);return Array.from(rgba); };
          const before=read();
          f.moon.position.set(100,200,-50);f.sun.position.set(-100,50,80);
          f.penumbra.material.uniforms.opacity.value=0.99;f.umbra.material.uniforms.opacity.value=0.99;
          const after=read();
          f.moon.position.copy(positions[0]);f.sun.position.copy(positions[1]);objects.forEach((o,i)=>o.visible=visible[i]);
          window.__sideTest=false;
          return {before,after};
        }""")
        surface_masks = []
        if date in ['2026-08-12', '2026-02-17']:
            for progress in [350, 500, 650]:
                page.locator('input[data-eclipse-progress]').fill(str(progress))
                surface_masks.append(page.evaluate("""() => {
                  window.__sideTest=true;
                  const f=window.__spaceFrame, uniforms=f.uniforms;
                  const objects=[f.moon,f.sun,f.penumbra,f.umbra,f.antumbra], visible=objects.map(o=>o.visible);
                  objects.forEach(o=>o.visible=false);
                  const d=uniforms.eclipseSunDirection.value.clone().normalize();
                  const realMoon=uniforms.eclipseMoonPosition.value.clone();
                  const origin=realMoon.clone().addScaledVector(d,-realMoon.dot(d));
                  const actualDay=origin.lengthSq()<1 ? origin.clone().addScaledVector(d,Math.sqrt(1-origin.lengthSq())) : d.clone();
                  let tangent=origin.clone();
                  if (tangent.lengthSq()<1e-8) tangent=new f.camera.position.constructor().crossVectors(d,new f.camera.position.constructor(0,1,0));
                  if (tangent.lengthSq()<1e-8) tangent=new f.camera.position.constructor().crossVectors(d,new f.camera.position.constructor(1,0,0));
                  tangent.normalize();
                  const nearNight=d.clone().multiplyScalar(-0.0075).addScaledVector(tangent,Math.sqrt(1-0.0075**2));
                  const nearDay=d.clone().multiplyScalar(0.0125).addScaledVector(tangent,Math.sqrt(1-0.0125**2));
                  const moonRadius=uniforms.eclipseMoonRadius.value;
                  const moonPosition=uniforms.eclipseMoonPosition.value.clone();
                  const gl=f.renderer.getContext(), rgba=new Uint8Array(8*8*4);
                  const pixels=(normal, forceOverlap=false) => {
                    f.camera.position.copy(normal).multiplyScalar(1.5);f.camera.lookAt(0,0,0);f.camera.updateMatrixWorld();
                    if (forceOverlap) {
                      const ray=uniforms.eclipseSunPosition.value.clone().sub(normal).normalize();
                      uniforms.eclipseMoonPosition.value.copy(normal).addScaledVector(ray,realMoon.length());
                    }
                    uniforms.eclipseMoonRadius.value=moonRadius;
                    f.renderer.render(f.earth.parent,f.camera);
                    gl.readPixels(Math.floor(f.renderer.domElement.width/2)-4,Math.floor(f.renderer.domElement.height/2)-4,8,8,gl.RGBA,gl.UNSIGNED_BYTE,rgba);
                    const shadowed=Array.from(rgba);
                    uniforms.eclipseMoonRadius.value=0;
                    f.renderer.render(f.earth.parent,f.camera);
                    gl.readPixels(Math.floor(f.renderer.domElement.width/2)-4,Math.floor(f.renderer.domElement.height/2)-4,8,8,gl.RGBA,gl.UNSIGNED_BYTE,rgba);
                    return {shadowed, clear:Array.from(rgba)};
                  };
                  const actual=pixels(actualDay), night=pixels(nearNight,true), day=pixels(nearDay,true);
                  uniforms.eclipseMoonRadius.value=moonRadius;uniforms.eclipseMoonPosition.value.copy(moonPosition);
                  objects.forEach((o,i)=>o.visible=visible[i]);window.__sideTest=false;
                  return {actual,night,day};
                }"""))
        assert separation['before'] == separation['after'], 'Illustrative geometry affected the physical Earth shader'
        assert occlusion['full'] == occlusion['earthOnly'], ('Earth did not occlude far cone wall',date,occlusion)
        assert occlusion['conesOnly'] != occlusion['empty'], ('Occlusion pixel contains no cone',date,occlusion)
        if date == '2025-03-29':
            assert occlusion['foreground'] != occlusion['earthOnly'], 'Foreground core must remain visible'
        for mask in surface_masks:
            assert mask['night']['shadowed'] == mask['night']['clear'], ('Eclipse darkened the night hemisphere', date)
            assert mask['day']['shadowed'] != mask['day']['clear'], ('Dayside fade suppressed a valid eclipse', date)
        if surface_masks:
            assert any(mask['actual']['shadowed'] != mask['actual']['clear'] for mask in surface_masks), ('No real dayside eclipse was rendered', date)

        assert not errors, errors
        page.close()
    browser.close()
print('solar-eclipse-space-browser: OK')
