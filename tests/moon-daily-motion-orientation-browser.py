"""Compare rendered phase pixels with each sample's own apparent Sun, across hemispheres/views."""
import base64
import io
import json
import math
import os
import re
from urllib.parse import urlencode

from PIL import Image
from playwright.sync_api import sync_playwright

BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:18080')
CASES = [
    ('Buenos Aires · creciente', -34.6037, -58.3816, '2026-03-22', '21:00', 'waxing'),
    ('Buenos Aires · menguante', -34.6037, -58.3816, '2026-10-17', '03:00', 'waning'),
    ('Londres · creciente', 51.5074, -.1278, '2026-03-22', '21:00', 'waxing'),
    ('Londres · menguante', 51.5074, -.1278, '2026-10-17', '03:00', 'waning'),
    ('Sídney · creciente', -33.8688, 151.2093, '2026-06-15', '21:00', 'waxing'),
    ('Nueva York · menguante', 40.7128, -74.006, '2026-06-15', '03:00', 'waning'),
    ('Nairobi · creciente', -1.2864, 36.8172, '2026-01-15', '21:00', 'waxing'),
    ('Singapur · menguante', 1.3521, 103.8198, '2026-01-15', '03:00', 'waning'),
]


def vector(alt, az):
    a, z = math.radians(alt), math.radians(az)
    return math.cos(a)*math.sin(z), math.sin(a), -math.cos(a)*math.cos(z)


def dot(a, b):
    return sum(x*y for x, y in zip(a, b))


def expected_solar_direction(row, camera):
    """Independent differential of perspective projection along the Moon–Sun great circle."""
    az, alt, fov = camera
    a, z = math.radians(alt), math.radians(az)
    forward = vector(alt, az)
    right = math.cos(z), 0, math.sin(z)
    up = -math.sin(a)*math.sin(z), math.cos(a), math.sin(a)*math.cos(z)
    moon = vector(row['altitude'], row['azimuth'])
    sun = vector(row['sun_altitude'], row['sun_azimuth'])
    cosine = dot(sun, moon)
    tangent = tuple(s - cosine*m for s,m in zip(sun,moon))
    depth, x, y = dot(moon,forward), dot(moon,right), dot(moon,up)
    tx, ty, tz = dot(tangent,right), dot(tangent,up), dot(tangent,forward)
    dx, dy = tx*depth-x*tz, -(ty*depth-y*tz)
    norm = math.hypot(dx,dy)
    return dx/norm, dy/norm


def bright_centroid(image, cx, cy):
    """Texture/terminator check on the real canvas, without DOM rings, labels or controls."""
    total = sx = sy = 0
    for y in range(math.floor(cy-16), math.ceil(cy+16)):
        for x in range(math.floor(cx-16), math.ceil(cx+16)):
            dx, dy = x+.5-cx, y+.5-cy
            if dx*dx+dy*dy > 16*16:
                continue
            r,g,b = image.getpixel((x,y))[:3]
            weight = (.2126*r+.7152*g+.0722*b)**2
            total += weight; sx += weight*dx; sy += weight*dy
    assert total > 0
    norm = math.hypot(sx,sy)
    return sx/norm, sy/norm


with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.environ.get('CHROMIUM_EXECUTABLE'), args=['--no-sandbox','--enable-unsafe-swiftshader'])
    context = browser.new_context(viewport={'width':1100,'height':700}, device_scale_factor=1)
    # Read real rendered pixels; production can retain its default drawing-buffer lifecycle.
    context.add_init_script("""const original=HTMLCanvasElement.prototype.getContext;
      HTMLCanvasElement.prototype.getContext=function(kind, options, ...rest){
        if(kind.startsWith('webgl')) options={...options,preserveDrawingBuffer:true};
        return original.call(this,kind,options,...rest);
      };""")
    page = context.new_page()
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    results = []
    samples = []
    for label,lat,lon,date,time,phase in CASES:
        query = {'lat':lat,'lon':lon,'date':date,'time':time,'elevation':250}
        response = context.request.get(BASE + '/embeds/luna-cambia-de-lugar.php?' + urlencode(query))
        assert response.status == 200
        match = re.search(r'<script type="application/json" data-motion-payload>(.*?)</script>',response.text(),re.S)
        assert match, label
        payload = json.loads(match.group(1))
        candidates = [r for r in payload['rows'] if r['above_horizon'] and 8<r['altitude']<80 and 20<r['illumination']<80 and '_'+phase+'_' in r['image']]
        assert candidates, label
        row = min(candidates,key=lambda r:abs(r['illumination']-45)+.15*abs(r['altitude']-40))
        query.update(selected=row['date'],az=row['azimuth'],alt=row['altitude'],fov=100)
        page.goto(BASE+'/embeds/luna-cambia-de-lugar.php?'+urlencode(query))
        page.wait_for_selector('[data-motion-state=ready]',timeout=30000)
        index = next(i for i,r in enumerate(payload['rows']) if r['date']==row['date'])
        entry = {'case':label,'datetime':row['datetime'],'illumination':row['illumination'],'pixel_errors_degrees':[]}
        for view in range(3):
            if view:
                page.mouse.move(900,430)
                page.mouse.down()
                page.mouse.move(1000 if view==1 else 730,480 if view==1 else 370,steps=5)
                page.mouse.up()
            page.evaluate('() => new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)))')
            observation = page.evaluate("""index=>{
              const marker=document.querySelector(`[data-motion-select="${index}"]`);
              const root=document.querySelector('[data-moon-motion]');
              return {x:parseFloat(marker.style.left),y:parseFloat(marker.style.top),hidden:marker.hidden,
                camera:[Number(root.dataset.cameraAzimuth),Number(root.dataset.cameraAltitude),Number(root.dataset.cameraFov)],
                image:document.querySelector('canvas').toDataURL('image/png')};
            }""",index)
            assert not observation['hidden'],label
            image = Image.open(io.BytesIO(base64.b64decode(observation['image'].split(',')[1])))
            observed = bright_centroid(image,observation['x'],observation['y'])
            expected = expected_solar_direction(row,observation['camera'])
            error = math.degrees(math.acos(max(-1,min(1,dot(observed,expected)))))
            entry['pixel_errors_degrees'].append(round(error,2))
            samples.append({'row':row,'camera':observation['camera']})
        results.append(entry)
    print(json.dumps(results,ensure_ascii=False,indent=2),flush=True)
    # Albedo details and 38px rasterization bias the luminous centroid slightly; inversions do not pass.
    assert max(error for result in results for error in result['pixel_errors_degrees']) < 25, 'Rendered illumination does not point toward its own Sun.'
    assert not errors,errors
    # Exact view transform against independent numerical great-circle projection, including camera roll.
    math_errors = page.evaluate("""async samples=>{
      const THREE=await import('/assets/js/vendor/three.module.min.js');
      const {moonSpriteRotation}=await import('/assets/js/moon-daily-motion-orientation.js?v=20261018-solar-tangent');
      const v=(a,z)=>new THREE.Vector3(Math.cos(a*Math.PI/180)*Math.sin(z*Math.PI/180),Math.sin(a*Math.PI/180),-Math.cos(a*Math.PI/180)*Math.cos(z*Math.PI/180));
      const errors=[];
      for(const {row,camera:view} of samples){
        for(const roll of [0,.37,-.8]){
          const camera=new THREE.PerspectiveCamera(view[2],1100/700,.1,600);
          camera.lookAt(v(view[1],view[0]));camera.rotateZ(roll);camera.updateMatrixWorld();
          const moon=v(row.altitude,row.azimuth),sun=v(row.sun_altitude,row.sun_azimuth);
          const tangent=sun.clone().addScaledVector(moon,-sun.dot(moon)).normalize();
          const p=moon.clone().project(camera),q=moon.clone().addScaledVector(tangent,1e-7).project(camera);
          const target=Math.atan2((q.y-p.y)*700,(q.x-p.x)*1100);
          const base=(90-row.texture_bright_limb_angle_degrees)*Math.PI/180;
          const actual=moonSpriteRotation(row,camera,1100,700)+base;
          errors.push(Math.abs(Math.atan2(Math.sin(actual-target),Math.cos(actual-target)))*180/Math.PI);
        }
      }
      return errors;
    }""",samples)
    assert max(math_errors)<1e-4,max(math_errors)
    print('Orientation: real phase pixels + exact solar tangent for 8 location/phase cases and 3 perspectives: OK')
    browser.close()
