"""Read-only HTTP checks for timeline/cycle JSON and input validation."""
import json
import os
from urllib.request import urlopen
from urllib.error import HTTPError
BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:18080') + '/embeds/libracion-lunar.php'
def fetch(query):
    with urlopen(BASE + query) as response:
        assert response.headers.get_content_type() == 'application/json'
        return json.load(response)['samples']
for view in ['topocentric', 'geocentric']:
    samples = fetch(f'?data=timeline&start=1792270800&span=43200&view={view}')
    assert len(samples) == 145
    from datetime import datetime
    start = int(datetime.fromisoformat(samples[0]['datetime']).timestamp())
    end = int(datetime.fromisoformat(samples[-1]['datetime']).timestamp())
    assert end - start == 43200
    next_samples = fetch(f'?data=timeline&start={end}&span=43200&view={view}')
    assert {k:v for k,v in samples[-1].items() if k!='progress'} == {k:v for k,v in next_samples[0].items() if k!='progress'}
    cycle = fetch(f'?data=cycle&start={start}&view={view}&period=night')
    assert len(cycle) > 8000
    assert cycle[0]['illumination'] < .002 and cycle[-1]['illumination'] < .002
for query in ['?data=unknown&start=0', '?data=timeline&start[]=1', '?data=cycle&start=999999999999', '?data=timeline']:
    try:
        urlopen(BASE + query)
        raise AssertionError('Invalid input accepted: ' + query)
    except HTTPError as error:
        assert error.code == 400
print('lunar-appearance HTTP: OK')
