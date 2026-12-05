#!/usr/bin/env python3
"""Extract the original distributed client for a local harness; no network or engine edits."""
from pathlib import Path
import hashlib, json, subprocess
root=Path(__file__).resolve().parents[3]
dir=root/'storage/assistant-evaluation-b8bfc47'
expected=json.loads((root/'docs/asistente-astronomico/evaluacion-2026-12-05/transport-source-hashes.json').read_text())
dir.mkdir(parents=True,exist_ok=True)
for name,digest in expected.items():
    if name not in ['AstronomyClient.php','CurlTransport.php']:
        raise RuntimeError('Unexpected transport file')
    source=subprocess.check_output(['git','show','b8bfc4708e0afdac3cf3b111816308e6cbb6b129:includes/aquellos-cielos/'+name],cwd=root)
    if hashlib.sha256(source).hexdigest()!=digest:
        raise RuntimeError('Original transport hash mismatch')
    # Isolate PHP names from the live working tree, without changing transport behavior.
    source=source.replace(b'namespace AquellosCielos\\Client;',b'namespace AssistantCampaignFrozen\\Client;')
    (dir/name).write_bytes(source)
print('Original client prepared in ignored local storage; namespace isolated; no API calls.')
