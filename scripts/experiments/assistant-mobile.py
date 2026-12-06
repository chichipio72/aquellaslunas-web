#!/usr/bin/env python3
"""Publish and administer only the authenticated Android experiment.

The existing FTPS credential is read from the operator environment. The mobile
activation receives only a SHA-256 digest. PHP reads the OpenAI key in hosting.
"""
import argparse
import ftplib
import hashlib
import io
import json
from pathlib import Path
import re
import secrets
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.request

sys.path.insert(0, "/srv/proyectos/aquelloscielos/tools")
from hosting_transport import Account

ROOT = Path(__file__).resolve().parents[2]
ENDPOINT = "android/assistant-experiment/v1/query.php"
CONTINUE_ENDPOINT = "android/assistant-experiment/v1/continue.php"
CATALOG = "content-data/assistant-android-catalog.json"
ADMIN = "admin/asistente-astronomico/index.php"
PILOT_BASE = "f677fca"
REGISTRY_BASE = "7519610"
REGISTRY_FILES = tuple(f"includes/assistant/{name}" for name in (
    "registry-contracts.php", "registry-summary.php", "registry-repository.php", "registry-service.php",
    "registry-http.php", "registry-admin.php", "registry-admin-view.php",
)) + ("android/assistant-experiment/v1/quota.php", "android/assistant-experiment/v1/outcome.php",
      "admin/asistente-astronomico/registro.php", "scripts/migrations/assistant-registry.sql")
REGISTRY_DEPLOY_FILES = REGISTRY_FILES + ("includes/assistant/mobile.php", ENDPOINT, CONTINUE_ENDPOINT, ADMIN)
FILES = tuple(f"includes/assistant/{name}" for name in (
    "accounting.php", "config.php", "contracts.php", "daily.php", "editorial.php",
    "instructions-v2.txt", "knowledge.php", "ledger.php", "mobile.php",
    "model-prices.json", "openai.php", "presentation.php", "prototype.php", "providers.php",
    "prompts.php", "occurrences.php", "moon-observation.php", "instructions-moon-observation.txt",
    "capabilities.php", "continuations.php",
)) + REGISTRY_FILES + (CATALOG, "android/assistant-experiment/v1/.htaccess", ENDPOINT, CONTINUE_ENDPOINT)
UPGRADE_FILES = (
    "includes/assistant/capabilities.php", "includes/assistant/continuations.php", CONTINUE_ENDPOINT,
    "includes/assistant/moon-observation.php", "includes/assistant/instructions-moon-observation.txt",
    "includes/assistant/prompts.php", "includes/assistant/occurrences.php",
    "includes/assistant/contracts.php", "includes/assistant/daily.php", "includes/assistant/ledger.php",
    "includes/assistant/presentation.php", "includes/assistant/prototype.php", "includes/assistant/providers.php",
    "includes/assistant/mobile.php", "includes/assistant/knowledge.php", CATALOG,
    ENDPOINT, ADMIN, "includes/store-admin-navigation.php", "admin/index.php",
) + REGISTRY_FILES

MANAGE = r"""
require_once __DIR__.'/includes/assistant/mobile.php';
$mode=$input['mode']??'';
$old=assistantMobileConfig();
$primary=assistantPrivateConfig();
if ($mode==='status') {
    $protected=$old;unset($protected['registry_enabled'],$protected['enabled'],$protected['generation_enabled']);
    $ledger=new AssistantLedger(ASSISTANT_MOBILE_LEDGER,$old['budget_micro_usd']??ASSISTANT_BUDGET_MICRO_USD,ASSISTANT_MOBILE_PRIOR_NANO_USD);
    $continuations=function_exists('assistantMobileContinuations')?assistantMobileContinuations():null;
    if ($continuations!==null) $continuations->purgeExpired();
    echo assistantJson(['enabled'=>($old['enabled']??false)===true,'generation_enabled'=>($old['generation_enabled']??false)===true,
        'model'=>$old['model']??$primary['model'],'expires_at'=>$old['access_expires_at']??null,
        'provider_key_present'=>$primary['openai_api_key']!=='','web_experiment_enabled'=>$primary['enabled'],
        'web_generation_enabled'=>$primary['generation_enabled'],'ledger'=>$ledger->summary(),
        'continuations_inflight'=>$continuations?->inflight()??0,'registry_enabled'=>($old['registry_enabled']??false)===true,
        'protected_configuration_sha256'=>hash('sha256',assistantJson($protected)),
        'prompt_history_sha256'=>hash('sha256',assistantJson(assistantMobilePrompts()->state()))]);
    return;
}
$resume=null;
if ($mode==='registry_enable') {
    if(($old['enabled']??false)||($old['generation_enabled']??false)||($old['quota_renewal_zone']??null)!==null)throw new RuntimeException('Pause the pilot; renewal must remain pending');
    require_once __DIR__.'/includes/web-database.php';
    $config=loadWebDatabaseConfig();$db=getWebDatabaseConnection();
    $identity=$db->query('SELECT @@hostname AS host,DATABASE() AS db')->fetch(PDO::FETCH_ASSOC);
    if($config['host']!=='167.250.5.107'||$identity['host']!=='roma.mariadb'||$identity['db']!=='aquellaslunascom_web'||webDatabaseReadOnly())throw new RuntimeException('Hosting database identity mismatch');
    $db->exec(file_get_contents(__DIR__.'/scripts/migrations/assistant-registry.sql'));
    $count=(int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('assistant_service_state','assistant_daily_quotas','assistant_queries','assistant_materializations') AND ENGINE='InnoDB'")->fetchColumn();
    require_once __DIR__.'/includes/assistant/registry-service.php';
    $settings=(new AssistantRegistryRepository($db))->settings();
    if($count!==4||$settings['daily_limit']!==null||$settings['renewal_zone']!==null)throw new RuntimeException('Registry must be InnoDB, unlimited and renewal pending');
    $next=$old;$next['registry_enabled']=true;
    $resume=['guard'=>hash('sha256',assistantJson($next)),'registry_enabled'=>true,'daily_limit'=>null,'renewal_zone'=>null];
} elseif ($mode==='registry_disable') {
    $next=$old;$next['registry_enabled']=false;$resume=['guard'=>hash('sha256',assistantJson($next))];
} elseif ($mode==='pause_upgrade') {
    $next=$old;
    $resume=['enabled'=>($old['enabled']??false)===true,'generation_enabled'=>($old['generation_enabled']??false)===true];
    $next['enabled']=false;
    $next['generation_enabled']=false;
    $resume['guard']=hash('sha256',assistantJson($next));
} elseif ($mode==='resume_upgrade') {
    if (!is_string($input['guard']??null) || !hash_equals(hash('sha256',assistantJson($old)),$input['guard'])
        || !is_bool($input['enabled']??null) || !is_bool($input['generation_enabled']??null)) {
        throw new RuntimeException('Mobile configuration changed during upgrade');
    }
    $next=$old;
    $next['enabled']=$input['enabled'];
    $next['generation_enabled']=$input['generation_enabled'];
} elseif ($mode==='disable') {
    $next=$old;
    $next['enabled']=false;
    $next['generation_enabled']=false;
} elseif ($mode==='enable') {
    $closed=json_decode(file_get_contents(dirname(ASSISTANT_MOBILE_CONFIG).'/assistant-campaign-20261205-01.json'),true,64,JSON_THROW_ON_ERROR);
    $total=0;
    foreach ($closed['calls']??[] as $row) {
        if (($row['state']??'')!=='settled'||!is_int($row['cost_nano_usd']??null)) throw new RuntimeException('Prior campaign accounting unresolved');
        $total+=$row['cost_nano_usd'];
    }
    if (($closed['closed']??false)!==true || count($closed['calls']??[])!==40 || $total!==ASSISTANT_MOBILE_PRIOR_NANO_USD
        || $primary['openai_api_key']==='' || $primary['enabled'] || $primary['generation_enabled']) throw new RuntimeException('Preflight failed');
    $catalog=assistantAndroidCatalogSnapshot();
    if (!hash_equals($catalog['sha256'],$input['catalog_sha256'])) throw new RuntimeException('Android catalog transfer mismatch');
    $model=$input['model'];
    $refs=assistantPriceReferences()['models'];
    if (($input['approve_reference']??false)===true && $model===ASSISTANT_DEFAULT_MODEL && isset($refs[$model])) {
        $price=$refs[$model]+['responses_structured_output_reviewed'=>true,'revision'=>'mobile-20261205',
            'valid_until'=>gmdate('Y-m-d',$input['expires_at'])];
    } else {
        $price=$primary['approved_prices'][$model]??[];
    }
    assistantPriceRates($price);
    if (($price['responses_structured_output_reviewed']??false)!==true||($price['valid_until']??'')<gmdate('Y-m-d')) throw new RuntimeException('Prices not approved');
    if (!preg_match('/\\A[a-f0-9]{64}\\z/',$input['access_sha256'])||$input['expires_at']<=time()||
        $input['expires_at']>time()+604800||!is_int($input['budget_micro_usd'])||
        $input['budget_micro_usd']<0||$input['budget_micro_usd']>ASSISTANT_BUDGET_MICRO_USD) throw new RuntimeException('Invalid mobile configuration');
    $next=['enabled'=>true,'generation_enabled'=>true,'model'=>$model,'approved_prices'=>[$model=>$price],
        'access_sha256'=>$input['access_sha256'],'access_expires_at'=>$input['expires_at'],'budget_micro_usd'=>$input['budget_micro_usd']];
} else throw new RuntimeException('Invalid operation');
$path=ASSISTANT_MOBILE_CONFIG;
$tmp=tempnam(dirname($path),'.assistant-mobile-');
if ($tmp===false) throw new RuntimeException('Config unavailable');
try {
    if (!chmod($tmp,0600)||file_put_contents($tmp,assistantJson($next),LOCK_EX)===false||!rename($tmp,$path)) {
        throw new RuntimeException('Config unavailable');
    }
} finally { if (is_file($tmp)) unlink($tmp); }
echo assistantJson($resume??['enabled'=>$next['enabled'],'expires_at'=>$next['access_expires_at']??null]);
"""

def tracked_path(path):
    return "docs/asistente-astronomico/catalogo-funcional-android.json" if path == CATALOG else path

def source(revision, path):
    return subprocess.check_output(["git", "show", f"{revision}:{tracked_path(path)}"], cwd=ROOT)

def get(ftp, path):
    out = io.BytesIO()
    try:
        ftp.retrbinary(f"RETR {path}", out.write)
    except ftplib.error_perm as exc:
        if not str(exc).startswith("550"):
            raise
        return None
    return out.getvalue()

def put(ftp, path, data):
    temporary = f"{path}.{secrets.token_hex(8)}.upload"
    try:
        ftp.storbinary(f"STOR {temporary}", io.BytesIO(data))
        ftp.rename(temporary, path)
    except Exception:
        try:
            ftp.delete(temporary)
        except ftplib.error_perm:
            pass
        raise

def checked_php(account, code, payload):
    """Verify deletion of exactly the helper uploaded by this invocation, even on failure."""
    names = []
    original = account.connect
    def capture():
        ftp = original()
        store = ftp.storbinary
        def upload(command, *args, **kwargs):
            if command.startswith("STOR ac-task-"):
                names.append(command[5:])
            return store(command, *args, **kwargs)
        ftp.storbinary = upload
        return ftp
    account.connect = capture
    try:
        return account.execute_php(code, payload)
    finally:
        account.connect = original
        if names:
            ftp = original()
            try:
                for name in names:
                    present = name in {Path(path).name for path in ftp.nlst()}
                    if present:
                        ftp.delete(name)
                    if name in {Path(path).name for path in ftp.nlst()}:
                        raise RuntimeError("Temporary private helper cleanup could not be verified")
            finally:
                ftp.quit()

def verify_anonymous(account):
    private = (ENDPOINT, CONTINUE_ENDPOINT, "android/assistant-experiment/v1/quota.php", "android/assistant-experiment/v1/outcome.php")
    checks = tuple((path, None if path.endswith('quota.php') else b"{}", {404}) for path in private) + ((CATALOG, None, {403,404}),)
    for path, payload, expected in checks:
        request = urllib.request.Request(f"{account.url}/{path}", data=payload,
                                         headers={"Content-Type":"application/json", "User-Agent":"Mozilla/5.0 AquellasLunasAndroid/1.1.2-assistant.1"})
        try:
            with urllib.request.urlopen(request, timeout=12) as result:
                status = result.status
        except urllib.error.HTTPError as exc:
            status = exc.code
            if path in private:
                response = json.loads(exc.read(1024))
                if response.get("error") != "access_denied":
                    raise RuntimeError("Private route was not reached") from exc
        if status not in expected:
            raise RuntimeError(f"Unexpected anonymous HTTP status for {path}: {status}")

def verify_admin_anonymous(account, path=ADMIN):
    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, req, fp, code, msg, headers, newurl):
            return None
    try:
        request = urllib.request.Request(f"{account.url}/{path}", headers={"User-Agent": "Mozilla/5.0"})
        urllib.request.build_opener(NoRedirect).open(request, timeout=12)
    except urllib.error.HTTPError as exc:
        if exc.code in (302, 303) and re.search(r"(?:^|/)login\.php(?:[?#]|$)", exc.headers.get("Location", "")):
            return
        raise RuntimeError("Unexpected anonymous administration response") from exc
    raise RuntimeError("Administration did not require login")

def deploy(account, revision, *, upgrade=False, registry=False):
    if not re.fullmatch(r"[a-f0-9]{7,40}", revision):
        raise ValueError("Expected a Git commit")
    paths = REGISTRY_DEPLOY_FILES if registry else (UPGRADE_FILES if upgrade else FILES + tuple(path for path in UPGRADE_FILES if path.startswith("admin/") or path == "includes/store-admin-navigation.php"))
    paths = tuple(dict.fromkeys(paths))
    contents = {path: source(revision, path) for path in paths}
    ftp = account.connect()
    restored = []
    resume = None
    registry_activated = False
    try:
        htaccess = (get(ftp, ".htaccess") or b"").decode()
        if any(f"RewriteRule ^{name}(?:/|$) - [F,L,NC]" not in htaccess for name in ("includes", "content-data", "scripts")):
            raise RuntimeError("Hosting protection is missing")
        for folder in ("includes/assistant", "android/assistant-experiment", "android/assistant-experiment/v1", "admin/asistente-astronomico", "scripts", "scripts/migrations"):
            try:
                ftp.mkd(folder)
            except ftplib.error_perm:
                original = ftp.pwd()
                ftp.cwd(folder)
                ftp.cwd(original)
        before = {path: get(ftp, path) for path in paths}
        if upgrade:
            for path, after in contents.items():
                check = subprocess.run(["git", "show", f"{REGISTRY_BASE if registry else PILOT_BASE}:{tracked_path(path)}"], cwd=ROOT, capture_output=True)
                baseline = check.stdout if check.returncode == 0 else None
                if before[path] != baseline and before[path] != after:
                    raise RuntimeError(f"Protected remote change in {path}; merge before uploading")
        status = checked_php(account, MANAGE, {"mode":"status"}) if before[ENDPOINT] is not None else {}
        if status.get("enabled") or status.get("generation_enabled"):
            if not upgrade:
                raise RuntimeError("Disable experimental access before updating")
            if status["ledger"]["inflight_calls"] or status.get("continuations_inflight", 0):
                raise RuntimeError("A pilot request is still running")
            resume = checked_php(account, MANAGE, {"mode":"pause_upgrade"})
            paused_status = checked_php(account, MANAGE, {"mode":"status"})
            if paused_status["ledger"]["inflight_calls"] or paused_status.get("continuations_inflight", 0):
                raise RuntimeError("A pilot request started before the pause")
        backups = ROOT / "storage" / "assistant-mobile-deployments"
        backups.mkdir(mode=0o700, parents=True, exist_ok=True)
        backup = Path(tempfile.mkdtemp(prefix="backup-", dir=backups))
        for path, old in before.items():
            if old is not None:
                target = backup / path
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes(old)
        for path, data in contents.items():
            if before[path] != data:
                put(ftp, path, data)
                restored.append(path)
        if any(get(ftp, path) != data for path, data in contents.items()):
            raise RuntimeError("Transfer verification failed")
        verify_anonymous(account)
        verify_admin_anonymous(account)
        if registry:
            verify_admin_anonymous(account, "admin/asistente-astronomico/registro.php")
        if registry:
            result = checked_php(account, MANAGE, {"mode":"registry_enable"})
            registry_activated = True
            if resume is not None:
                resume['guard'] = result['guard']
        final_status = checked_php(account, MANAGE, {"mode":"status"})
        for key in ('protected_configuration_sha256', 'prompt_history_sha256'):
            if status.get(key) != final_status.get(key):
                raise RuntimeError("Protected configuration or prompt history changed during upgrade")
        if resume is not None:
            checked_php(account, MANAGE, {"mode":"resume_upgrade", **resume})
            resume = None
        print(json.dumps({"deployed_revision": revision, "files":len(contents), "anonymous":404,"registry_enabled":registry_activated,"temporary_helpers_removed":True}))
    except Exception:
        if registry_activated and not status.get('registry_enabled', False):
            result = checked_php(account, MANAGE, {"mode":"registry_disable"})
            if resume is not None:
                resume['guard'] = result['guard']
        for path in reversed(restored):
            if before[path] is None:
                ftp.delete(path)
            else:
                put(ftp, path, before[path])
        if resume is not None:
            checked_php(account, MANAGE, {"mode":"resume_upgrade", **resume})
        raise
    finally:
        ftp.quit()

def main():
    parser = argparse.ArgumentParser()
    commands = parser.add_subparsers(dest="command", required=True)
    deployment = commands.add_parser("deploy")
    deployment.add_argument("revision")
    commands.add_parser("upgrade").add_argument("revision")
    commands.add_parser("registry-upgrade").add_argument("revision")
    commands.add_parser("status")
    commands.add_parser("disable")
    enable = commands.add_parser("enable")
    enable.add_argument("access_sha256")
    enable.add_argument("--hours", type=int, default=168, choices=range(1,169), metavar="1..168")
    enable.add_argument("--budget-micro-usd", type=int, default=5000000)
    enable.add_argument("--model", default="gpt-6-luna")
    enable.add_argument("--approve-reviewed-luna-prices", action="store_true")
    args = parser.parse_args()
    account = Account("al")
    if args.command in ("deploy","upgrade","registry-upgrade"):
        deploy(account, args.revision, upgrade=args.command!="deploy",registry=args.command=="registry-upgrade")
        return
    data = {"mode":args.command}
    if args.command == "enable":
        if not re.fullmatch(r"[a-f0-9]{64}", args.access_sha256):
            raise ValueError("Expected the digest of a temporary access code")
        verify_anonymous(account)
        data.update(access_sha256=args.access_sha256, expires_at=int(time.time()) + 3600 * args.hours,
                    model=args.model, budget_micro_usd=args.budget_micro_usd, approve_reference=args.approve_reviewed_luna_prices,
                    catalog_sha256=hashlib.sha256((ROOT / "docs/asistente-astronomico/catalogo-funcional-android.json").read_bytes()).hexdigest())
    result = checked_php(account, MANAGE, data)
    if args.command == "enable":
        verify_anonymous(account)
    print(json.dumps(result))

if __name__ == "__main__":
    main()
