#!/usr/bin/env python3
"""One authorized campaign only. Temporary fixed PHP via existing FTPS transport.
Never reads the OpenAI key; only a server-side configuration loader can read it.
Each generation index is durably reserved once, with no billable retry.
"""
from pathlib import Path
import sys, json, re, base64, hashlib
sys.path.insert(0, '/srv/proyectos/aquelloscielos/tools')
from hosting_transport import Account

ROOT = Path(__file__).resolve().parents[3]
DIRECTORY = ROOT / 'docs/asistente-astronomico/evaluacion-2026-12-05'
MANIFEST = DIRECTORY / 'manifest.json'

def main():
    if sys.argv[1:] not in [['preflight'], ['count'], ['execute-authorized-campaign'], ['snapshot'], ['close']]:
        raise SystemExit('Use preflight, count, execute-authorized-campaign, snapshot or close; no arbitrary question/model arguments.')
    action = sys.argv[1]
    manifest = json.loads(MANIFEST.read_text())
    corpus = ROOT / 'docs/asistente-astronomico/preguntas-prototipo.json'
    if manifest['corpus_sha256'] != hashlib.sha256(corpus.read_bytes()).hexdigest():
        raise RuntimeError('Corpus changed')
    for name, digest in manifest['prototype_source_sha256'].items():
        if hashlib.sha256((ROOT / 'includes/assistant' / name).read_bytes()).hexdigest() != digest:
            raise RuntimeError('Prototype changed')
    source = Path(__file__).with_name('runner.php').read_text()
    source = re.sub(r'^<\?php\s*declare\(strict_types=1\);\s*', '', source)
    encoded = base64.b64encode(MANIFEST.read_bytes()).decode()
    code = "define('ASSISTANT_CAMPAIGN_GUARDED',true);\n" + source
    code += "\ntry { $manifest=json_decode(base64_decode('" + encoded + "'),true,64,JSON_THROW_ON_ERROR); echo campaignJson(assistantCampaignRun($input,$manifest)); } catch (Throwable $e) { echo campaignJson(['runner_error'=>in_array($e->getMessage(),['budget_exhausted','inflight_or_uncertain_request','campaign_closed','campaign_not_open','input_not_verified','general_generation_must_remain_disabled','manifest_mismatch'],true)?$e->getMessage():'campaign_failed']); }\n"
    account = Account('al')
    original_connect = account.connect
    uploaded = []
    cleanup_log = DIRECTORY / 'temporary-cleanup.json'
    cleanup = json.loads(cleanup_log.read_text()) if cleanup_log.exists() else []
    def connect_recorded():
        ftp = original_connect()
        original_store = ftp.storbinary
        def store(cmd, *args, **kwargs):
            if not re.fullmatch(r'STOR ac-task-[0-9a-f]{24}\.php', cmd):
                raise RuntimeError('Unexpected temporary path')
            uploaded.append(cmd[5:])
            return original_store(cmd, *args, **kwargs)
        ftp.storbinary = store
        return ftp
    account.connect = connect_recorded
    def call(payload):
        previous = len(uploaded)
        result = None
        try:
            result = account.execute_php(code, payload)
            return result
        finally:
            # Independent check even if upload, HTTP, JSON parsing or helper deletion failed.
            ftp = original_connect()
            try:
                existing = {name for name, _ in ftp.mlsd()}
                for name in uploaded[previous:]:
                    if name in existing:
                        ftp.delete(name)
                remaining = {name for name, _ in ftp.mlsd()}
                for name in uploaded[previous:]:
                    removed = name not in remaining
                    cleanup.append({'action': payload['action'], 'index': payload.get('index'), 'file': name, 'removed_verified_ftps': removed})
                    if not removed:
                        raise RuntimeError('Temporary cleanup failed')
            finally:
                ftp.quit()
                cleanup_log.write_text(json.dumps(cleanup, ensure_ascii=False, indent=2) + '\n')
    def omit_opaque(value):
        if isinstance(value, dict):
            return {k: omit_opaque(v) for k, v in value.items() if k != 'encrypted_content'} | ({'opaque_reasoning_omitted': True} if 'encrypted_content' in value else {})
        if isinstance(value, list):
            return [omit_opaque(v) for v in value]
        return value
    def save(name, value):
        value = omit_opaque(value)
        (DIRECTORY / name).write_text(json.dumps(value, ensure_ascii=False, indent=2) + '\n')
    if action in ['preflight', 'snapshot', 'close']:
        result = call({'action': action})
        save({'preflight': 'preflight.json', 'snapshot': 'hosting-state.json', 'close': 'hosting-state.json'}[action], result)
        print(json.dumps(result if action == 'preflight' else {'closed': result.get('closed'), 'calls': len(result.get('calls', [])), 'runner_error': result.get('runner_error')}, ensure_ascii=False), flush=True)
        return
    if action == 'count':
        for index, row in enumerate(manifest['requests']):
            result = call({'action': 'count', 'index': index})
            save('count-%02d.json' % index, result)
            print(json.dumps({'index': index, 'case': row['case_id'], 'model': row['model'], 'count': result.get('input_tokens'), 'error': result.get('error') or result.get('runner_error')}, ensure_ascii=False), flush=True)
            if not isinstance(result.get('input_tokens'), int) or not 0 < result['input_tokens'] <= manifest['reserved_input_tokens']:
                raise RuntimeError('Cannot guarantee preventive reservation: no generation started')
        return
    try:
        for index, row in enumerate(manifest['requests']):
            result = call({'action': 'generate', 'index': index})
            save('response-%02d.json' % index, result)
            receipt = result.get('receipt', {})
            print(json.dumps({'index': index, 'case': row['case_id'], 'model': row['model'], 'state': receipt.get('state'), 'http': receipt.get('result', {}).get('http_status'), 'cost_usd': receipt.get('cost_nano_usd', 0) / 1e9, 'replayed': result.get('replayed'), 'error': result.get('runner_error')}, ensure_ascii=False), flush=True)
            if receipt.get('state') != 'settled' or result.get('runner_error'):
                break  # Unknown charge / reservation: no additional billable requests.
    finally:
        # Read-only recovery + terminal close are not inference calls.
        # If the runner was interrupted, subsequent invocations only replay durable receipts.
        state = call({'action': 'close'})
        save('hosting-state.json', state)
        print(json.dumps({'campaign_closed': state.get('closed'), 'recorded_calls': len(state.get('calls', []))}), flush=True)

if __name__ == '__main__':
    main()
