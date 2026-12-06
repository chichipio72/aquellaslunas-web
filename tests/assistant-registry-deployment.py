"""Offline tests of directed pilot upgrade, rollback and temporary-helper cleanup."""
import contextlib
import importlib.util
import io
from pathlib import Path
import subprocess
import sys
import tempfile
import types

ROOT=Path(__file__).resolve().parents[1]
sys.modules['hosting_transport']=types.SimpleNamespace(Account=object)
spec=importlib.util.spec_from_file_location('assistant_deployment',ROOT/'scripts/experiments/assistant-mobile.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class Ftp:
    def __init__(self,account):self.account=account
    def nlst(self):return list(self.account.files)
    def quit(self):pass
    def mkd(self,_):pass
    def pwd(self):return '/'
    def cwd(self,_):pass
    def retrbinary(self,command,write):
        p=command[5:]
        if p not in self.account.files:raise m.ftplib.error_perm('550 absent')
        write(self.account.files[p])
    def storbinary(self,command,stream):self.account.files[command[5:]]=stream.read()
    def rename(self,old,new):self.account.files[new]=self.account.files.pop(old)
    def delete(self,path):del self.account.files[path]

class Account:
    url='https://unused.invalid'
    def __init__(self):
        self.files={'.htaccess':(ROOT/'.htaccess').read_bytes()}
        for p in m.REGISTRY_DEPLOY_FILES:
            r=subprocess.run(['git','show',f'{m.REGISTRY_BASE}:{p}'],cwd=ROOT,capture_output=True)
            if r.returncode==0:self.files[p]=r.stdout
        self.enabled=True;self.generation=True;self.registry=False;self.calls=[];self.fail=False
    def connect(self):return Ftp(self)
    def execute_php(self,_,payload):
        f=self.connect();f.storbinary('STOR ac-task-fixture.php',io.BytesIO(b'fixed private helper'))
        mode=payload['mode'];self.calls.append(mode)
        if self.fail and mode=='registry_enable':
            # Simulate a helper failure before its own finally cleanup.
            raise RuntimeError('simulated migration failure')
        f.delete('ac-task-fixture.php')
        if mode=='status':return {'enabled':self.enabled,'generation_enabled':self.generation,'registry_enabled':self.registry,'ledger':{'inflight_calls':0},'continuations_inflight':0}
        if mode=='pause_upgrade':
            result={'enabled':self.enabled,'generation_enabled':self.generation,'guard':'paused'};self.enabled=False;self.generation=False;return result
        if mode=='registry_enable':
            assert not self.enabled and not self.generation
            self.registry=True;return {'guard':'registry'}
        if mode=='registry_disable':self.registry=False;return {'guard':'disabled'}
        if mode=='resume_upgrade':self.enabled=payload['enabled'];self.generation=payload['generation_enabled'];return {}
        raise AssertionError(mode)

original_source=m.source
m.source=lambda _,path:(ROOT/path).read_bytes()
m.verify_anonymous=lambda _:None
m.verify_admin_anonymous=lambda *args:None
with tempfile.TemporaryDirectory(prefix='assistant-deployment-test-') as temporary:
    m.ROOT=Path(temporary)
    # git show needs the actual repository; intercept only those subprocess calls.
    original_run=m.subprocess.run
    m.subprocess.run=lambda args,**kwargs:original_run(args,**(kwargs|{'cwd':ROOT}))
    a=Account();before=dict(a.files)
    with contextlib.redirect_stdout(io.StringIO()):m.deploy(a,'abcdef0',upgrade=True,registry=True)
    assert a.enabled and a.generation and a.registry
    assert a.calls==['status','pause_upgrade','status','registry_enable','status','resume_upgrade']
    assert all(a.files[p]==m.source('abcdef0',p) for p in m.REGISTRY_DEPLOY_FILES)
    assert not any(p.startswith('ac-task-') or p.endswith('.upload') for p in a.files)
    b=Account();before=dict(b.files);b.fail=True
    try:m.deploy(b,'abcdef0',upgrade=True,registry=True)
    except RuntimeError as e:assert str(e)=='simulated migration failure'
    else:raise AssertionError('Failure not propagated')
    assert b.files==before and b.enabled and b.generation and not b.registry
    c=Account();c.files[m.ENDPOINT]=b'foreign change'
    try:m.deploy(c,'abcdef0',upgrade=True,registry=True)
    except RuntimeError as e:assert 'Protected remote change' in str(e)
    else:raise AssertionError('Foreign change overwritten')
    assert c.files[m.ENDPOINT]==b'foreign change' and not c.calls
print('PASS offline directed deployment, protected changes, rollback, preserved flags and helper cleanup; no network')
