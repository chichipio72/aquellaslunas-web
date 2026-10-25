"""Focused local PHP/HTML integration checks; no browser or database writes."""
import json
import os
import re
from urllib.parse import urlencode
from urllib.request import urlopen

BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:18080').rstrip('/')


def scene(parameters):
    with urlopen(BASE + '/fotografia.php?' + urlencode(parameters), timeout=60) as response:
        assert response.status == 200
        html = response.read().decode()
    match = re.search(r'window.photographyScene\s*=\s*(\{.*?\});', html)
    assert match, 'Falta payload astronómico'
    assert 'name="initial_scene_resolved" value="1"' in html
    return json.loads(match.group(1)), html


location = {'lat': -34.6037, 'lon': -58.3816, 'elevation': 0}
menu, _ = scene(location)
assert menu['astronomy']['moon']['above_horizon']
if not menu['include_horizon'] and not any(o['selected'] for o in menu['astronomy']['objects']):
    assert abs(menu['framing']['field_of_view']['horizontal_degrees'] - 3.4367160033109148) < 1e-6

manual, _ = scene(location | {'date': '2026-08-28', 'time': '12:00:00', 'focal': 321,
    'orientation': 'vertical', 'aim': 'manual', 'offset_x': .2, 'offset_y': .3})
assert manual['orientation'] == 'vertical'
assert manual['framing']['aim'] == 'manual'
assert manual['framing']['manual_offset'] == {'x_degrees': .2, 'y_degrees': .3}
assert manual['astronomy']['instant'].startswith('2026-08-28T12:00:00')

low, _ = scene(location | {'date': '2026-08-28', 'time': '19:40:00', 'scene': 'moon_alone'})
assert low['include_horizon']
assert low['astronomy']['moon']['above_horizon']
assert low['orientation'] == 'vertical'
assert low['framing']['center'] == low['framing']['automatic_center']
assert all(p['in_frame'] for p in low['framing']['points'])
print('OK HTTP local: entrada de menú, escena baja y URL manual conservada')
