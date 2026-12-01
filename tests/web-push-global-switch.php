<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/web-push-astronomy.php';
require_once __DIR__ . '/../includes/web-push-device-config.php';
require_once __DIR__ . '/../includes/scheduled-tasks.php';
require_once __DIR__ . '/../includes/site-sections.php';
require_once __DIR__ . '/../includes/home-notification-links.php';
require_once __DIR__ . '/../includes/capabilities-content.php';
require_once __DIR__ . '/../includes/astronomy-icon.php';

function globalPushAssert(bool $value, string $message): void { if (!$value) throw new RuntimeException($message); }
class GlobalPushTestPDO extends PDO
{
    public array $queries = [];
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        $query = str_replace(['INSERT IGNORE INTO', 'UTC_TIMESTAMP()', 'ON DUPLICATE KEY UPDATE clave = clave'],
            ['INSERT OR IGNORE INTO', 'CURRENT_TIMESTAMP', 'ON CONFLICT(clave) DO NOTHING'], $query);
        $query = str_replace("ON DUPLICATE KEY UPDATE last_started_at = VALUES(last_started_at), last_finished_at = NULL, last_status = 'running', last_error = NULL",
            "ON CONFLICT(task_name) DO UPDATE SET last_started_at=excluded.last_started_at,last_finished_at=NULL,last_status='running',last_error=NULL", $query);
        return parent::prepare($query, $options);
    }
}
$db = new GlobalPushTestPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->exec("CREATE TABLE admin_configuracion_sitio(clave TEXT PRIMARY KEY,valor TEXT,descripcion TEXT);
    CREATE TABLE web_push_subscriptions(id INTEGER PRIMARY KEY,endpoint TEXT,p256dh TEXT,auth TEXT,active INTEGER);
    INSERT INTO web_push_subscriptions VALUES(1,'https://push.invalid.test/one','public-test','auth-test',1);
    CREATE TABLE web_push_device_config(subscription_id INTEGER PRIMARY KEY,device_name TEXT,notifications_enabled INTEGER);
    INSERT INTO web_push_device_config VALUES(1,'Dispositivo conservado',1);
    CREATE TABLE web_push_notification_preferences(subscription_id INTEGER,notification_type TEXT,enabled INTEGER);
    INSERT INTO web_push_notification_preferences VALUES(1,'moonrise',1);
    CREATE TABLE web_push_scheduled_tests(id INTEGER PRIMARY KEY,subscription_id INTEGER,scheduled_at_utc TEXT,respect_quiet_hours INTEGER,status TEXT,processed_at TEXT,error_message TEXT,notification_log_id INTEGER);
    CREATE TABLE web_push_notification_log(id INTEGER PRIMARY KEY AUTOINCREMENT,subscription_id INTEGER,notification_type TEXT,event_key TEXT,event_time_utc TEXT,notification_time_utc TEXT,status TEXT,decision_reason TEXT,attempted_at TEXT,sent_at TEXT,error_message TEXT,title_sent TEXT,body_sent TEXT,target_url_sent TEXT, UNIQUE(subscription_id,notification_type,event_key,event_time_utc));
    CREATE TABLE application_schema_migrations(migration_id TEXT PRIMARY KEY,applied_at TEXT,execution_ms INTEGER,checksum TEXT);
    CREATE TABLE scheduled_task_status(task_name TEXT PRIMARY KEY,last_started_at TEXT,last_finished_at TEXT,last_success_at TEXT,last_status TEXT,last_error TEXT)");
$now = new DateTimeImmutable('2099-01-01 12:00:00', new DateTimeZone('UTC'));
$snapshot = [];
foreach (['web_push_subscriptions','web_push_device_config','web_push_notification_preferences'] as $table) $snapshot[$table] = $db->query('SELECT * FROM ' . $table)->fetchAll();
globalPushAssert(!astronomyWebPushEnabled($db), 'Missing configuration must be disabled.');
astronomySiteConfigInitialize($db);
globalPushAssert(!astronomyWebPushEnabled($db), 'Initial configuration is not disabled.');
$db->queries = [];
$providerCalls = $senderCalls = 0;
$provider = static function () use (&$providerCalls, $now): array { $providerCalls++; $event = $now->modify('+15 minutes'); return [['event_key'=>'safe-future','event_time_utc'=>$event,'event_time_local'=>$event]]; };
$sender = static function () use (&$senderCalls): array { $senderCalls++; return ['success'=>1,'failed'=>0]; };
globalPushAssert(astronomyPushProcess($db, [['unreadable'=>true]], $now, false, $provider, $sender)['sent'] === 0, 'Disabled process did not stop.');
globalPushAssert(astronomyPushProcessScheduledTests($db,$now,false,null,$sender)['pending_due'] === 0, 'Disabled tests queried pending recipients.');
globalPushAssert(astronomyPushRunReminderCycle($db,$now)['disabled'] === true, 'Cycle was not skipped.');
globalPushAssert($providerCalls === 0 && $senderCalls === 0, 'Calculation or send happened while disabled.');
foreach ($db->queries as $query) globalPushAssert(str_contains($query, 'admin_configuracion_sitio'), 'Disabled cycle queried Web Push data.');
foreach ([static fn()=>astronomyWebPushSend($db, [], null, 'Test','Test','./'), static fn()=>astronomyWebPushSaveSubscription($db, [], null), static fn()=>astronomyPushScheduleTest($db,1,1,false,$now), static fn()=>astronomyPushSaveCurrentDevice($db,[],[])] as $action) {
    $blocked = false; try { $action(); } catch (RuntimeException $e) { $blocked = str_contains($e->getMessage(), 'deshabilitadas globalmente'); }
    globalPushAssert($blocked, 'A manual send, subscription or public configuration bypassed the flag.');
}
// A disabled Push cycle must not stop the general scheduler, migrations or operational status.
$otherJob = false;
$run = scheduledTaskRun($db, [['id'=>'20990101_independent','mode'=>'automatic','blocks_tasks'=>false,'run'=>static function(PDO $db) use (&$otherJob):void { $otherJob=true; $db->exec('CREATE TABLE independent_task(id INTEGER)'); }]],
    static fn(PDO $db,DateTimeImmutable $now):array=>astronomyPushRunReminderCycle($db,$now),$now,bootstrap:false);
globalPushAssert($otherJob && $run['migrations']['applied'] === ['20990101_independent'] && $run['notifications']['disabled'], 'General scheduler was stopped.');
globalPushAssert($db->query("SELECT last_status FROM scheduled_task_status WHERE task_name='scheduled_tasks'")->fetchColumn()==='success','Scheduler did not finish successfully.');
// Administrative saves record a resume boundary only on a real disabled -> enabled transition.
astronomySiteConfigUpdate($db, ['notifications.web_push.enabled'=>true]);
globalPushAssert(astronomyWebPushEnabled($db), 'Administrative reactivation failed.');
$firstResume = astronomyWebPushResumedAt($db);
globalPushAssert($firstResume instanceof DateTimeImmutable, 'Reactivation boundary was not persisted.');
$db->prepare('UPDATE admin_configuracion_sitio SET valor=:value WHERE clave=:key')->execute(['value'=>'2099-01-01 11:59:00','key'=>ASTRONOMY_WEB_PUSH_RESUMED_KEY]);
astronomySiteConfigUpdate($db, ['notifications.web_push.enabled'=>true]);
globalPushAssert(astronomyWebPushResumedAt($db)->format('Y-m-d H:i:s')==='2099-01-01 11:59:00','An unrelated save reset the reactivation boundary.');
$type = ['notification_type'=>'moonrise','display_name'=>'Salida de la Luna','available'=>1,'admin_only'=>0,'title_template'=>'Luna','body_template'=>'Sale a las {event_time}','target_url'=>'./', 'default_schedule_mode'=>'before_event','default_lead_minutes'=>15,'default_quiet_policy'=>'omit'];
$device = ['subscription_id'=>1,'device_name'=>'Dispositivo conservado','location_name'=>'Origen','latitude'=>0,'longitude'=>0,'timezone'=>'UTC','notification_type'=>'moonrise','notification_type_config'=>$type,'schedule_mode'=>'before_event','lead_minutes'=>15,'quiet_policy'=>'omit','quiet_start'=>null,'quiet_end'=>null];
$result=astronomyPushProcess($db,[$device],$now,false,$provider,$sender);
globalPushAssert($result['sent']===1 && $providerCalls===1 && $senderCalls===1,'Enabled processor did not invoke its fake sender.');
// Still within the normal lookback, but nominal time precedes reactivation: never catch up.
$oldProvider=static function() use ($now):array { $event=$now->modify('+13 minutes');return [['event_key'=>'before-resume','event_time_utc'=>$event,'event_time_local'=>$event]]; };
$result=astronomyPushProcess($db,[$device],$now,false,$oldProvider,$sender);
globalPushAssert($result['sent']===0 && $senderCalls===1,'Pre-reactivation notification was sent retroactively.');
$expiredProvider=static function() use ($now):array { $event=$now->modify('-1 minute');return [['event_key'=>'expired-event','event_time_utc'=>$event,'event_time_local'=>$event]]; };
$deviceNoLead=array_replace($device,['lead_minutes'=>1]);
globalPushAssert(astronomyPushProcess($db,[$deviceNoLead],$now,false,$expiredProvider,$sender)['sent']===0 && $senderCalls===1,'Expired event was sent.');
// A scheduled test from just before reactivation expires even inside its 10-minute grace period.
$db->exec("INSERT INTO web_push_scheduled_tests VALUES(1,1,'2099-01-01 11:58:30',0,'pending',NULL,NULL,NULL)");
$result=astronomyPushProcessScheduledTests($db,$now,false,null,$sender);
globalPushAssert($result['expired']===1 && $senderCalls===1,'Scheduled test was replayed after reactivation.');
astronomySiteConfigUpdateValues($db,['notifications.web_push.enabled'=>false]);
globalPushAssert(!astronomyWebPushEnabled($db), 'Typed update did not disable Push.');
astronomySiteConfigUpdateValues($db,['notifications.web_push.enabled'=>true]);
globalPushAssert(astronomyWebPushResumedAt($db)->format('Y-m-d H:i:s')!=='2099-01-01 11:59:00','Typed reactivation did not refresh its boundary.');
foreach ($snapshot as $table=>$rows) globalPushAssert($db->query('SELECT * FROM '.$table)->fetchAll()===$rows,'Existing subscription/configuration/preferences changed.');
// Public navigation and editorial rendering react to either state without rewriting menu rows.
$cache = &astronomySiteConfigRuntimeCache();$cache['loaded']=true;$cache['values']=astronomySiteConfigDefaults();
$menu = &astronomySiteMenuRuntimeCache();$menu['menu']=['groups'=>astronomySiteMenuDefaultGroups(),'sections'=>astronomySiteMenuDefaultAssignments(),'source'=>'test'];
$menu['menu']['sections']['notifications']['public_visible']=true;
foreach ([false,true] as $enabled) {
    $cache['values']['notifications.web_push.enabled']=$enabled;
    globalPushAssert(astronomySiteSections(false)['notifications']['menu_enabled']===$enabled,'Public menu ignored the global gate.');
    ob_start();renderHomeNotificationLink('moonrise');$bell=ob_get_clean();globalPushAssert(($bell!=='')===$enabled,'Contextual bell ignored the global gate.');
    ob_start();renderAstronomyCapabilitiesContent(astronomyCapabilitiesContentLoad());$html=ob_get_clean();
    globalPushAssert(str_contains($html,'Configurar avisos')===$enabled,'Capabilities page promotes disabled Push.');
    globalPushAssert(str_contains($html,'Ver eventos para agendar') && str_contains($html,'data-install-trigger'),'Calendar or PWA installation was removed.');
}
echo "OK global Web Push: default off; endpoints' core guards; zero disabled calculations/sends/recipient reads; scheduler continues; administrative toggle persists; existing data preserved; fake sending enabled; no retroactive events/tests; public menu, bells and editorial visibility in both states.\n";
