#!/usr/bin/env bash
set -euo pipefail
base_url="${1:-http://127.0.0.1:18080}"
work_dir="$(mktemp -d)"
trap 'rm -rf "$work_dir"' EXIT
curl -fsS "$base_url/seccion.php?grupo=events" -o "$work_dir/events"
curl -fsS "$base_url/seccion.php?grupo=explore" -o "$work_dir/explore"
curl -fsS "$base_url/seccion.php?grupo=configuration" -o "$work_dir/settings"
python3 - "$work_dir" <<'PY'
import json, re, sys
from pathlib import Path
root = Path(sys.argv[1])
for name in ['events', 'explore', 'settings']:
    html = (root / name).read_text()
    assert re.findall(r'data-navigation-group="([^"]+)"', html) == ['home', 'events', 'explore', 'configuration', 'about']
    assert 'site-menu-panel' not in html
    data = json.loads(re.search(r'<script type="application/json" data-navigation-catalog>(.*?)</script>', html, re.S).group(1))
    assert 'administration' not in data['tools']
    assert data['defaults'] == [key for key in ['tonight', 'events', 'planner', 'interactive_moon', 'sun_moon'] if key in data['tools']]
assert 'data-install-trigger data-install-source="menu"' in (root / 'settings').read_text()
print('site menu HTTP: ok (read-only)')
PY
invalid_status="$(curl -sS -o "$work_dir/invalid" -w '%{http_code}' "$base_url/seccion.php?grupo=no-existe")"
[[ "$invalid_status" == '404' ]]
