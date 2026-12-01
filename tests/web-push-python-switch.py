"""Manual Python sender: all DB/transport/environment inputs are fake."""
import contextlib,io,os,runpy,sys,types
from pathlib import Path
calls=[];flags=[]
class Cursor:
 def execute(self,query,parameters=()):calls.append(query)
 def fetchone(self):return {'valor':flags.pop(0) if len(flags)>1 else flags[0]}
 def fetchall(self):return [{'id':1,'endpoint':'https://push.invalid.test/fake','p256dh':'fake','auth':'fake'}]
class Connection:
 def cursor(self,**kwargs):return Cursor()
 def commit(self):pass
 def close(self):pass
mysql=types.ModuleType('mysql');connector=types.ModuleType('mysql.connector');connector.connect=lambda **kwargs:Connection();connector.Error=type('DatabaseError',(Exception,),{})
mysql.connector=connector
sys.modules['mysql']=mysql;sys.modules['mysql.connector']=connector
sent=[];push=types.ModuleType('pywebpush');push.WebPushException=type('WebPushException',(Exception,),{});push.webpush=lambda **kwargs:sent.append(True);sys.modules['pywebpush']=push
dotenv=types.ModuleType('dotenv');dotenv.load_dotenv=lambda *args,**kwargs:None;sys.modules['dotenv']=dotenv
os.environ.update({'WEB_DB_HOST':'fake','WEB_DB_PORT':'3306','WEB_DB_NAME':'fake','WEB_DB_USER':'fake','WEB_DB_PASSWORD':'fake','WEB_PUSH_VAPID_PRIVATE_KEY':'fake','WEB_PUSH_VAPID_SUBJECT':'mailto:fixture@example.invalid'})
sys.argv=['send-test-push.py']
module=runpy.run_path(str(Path(__file__).resolve().parents[1]/'scripts/send-test-push.py'))
for values,expected in [(['0'],0),(['1'],1),(['1','0'],0)]:
 flags[:]=values;calls.clear();sent.clear()
 with contextlib.redirect_stdout(io.StringIO()):assert module['main']()==0
 assert len(sent)==expected
 if values==['0']:assert all('admin_configuracion_sitio' in sql for sql in calls)
print('OK Python sender: disabled, enabled and disabled between recipient lookup and transport (all inputs mocked)')
