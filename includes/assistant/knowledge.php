<?php
declare(strict_types=1);
require_once __DIR__.'/config.php';
require_once __DIR__.'/editorial.php';

/** Android owns this document. Read it directly; no fallback copy or manual feature descriptions. */
function assistantValidateAndroidCatalog(array $d): array
{
    if (($d['schema_version']??null)!==1||($d['product']??null)!=='aquellas_lunas'||!is_string($d['catalog_revision']??null)
        ||!is_int($d['audited_build']['version_code']??null)||!is_array($d['features']??null)||!array_is_list($d['features'])
        ||count($d['features'])<1||count($d['features'])>256) throw new RuntimeException('android_catalog_invalid');
    $ids=[];
    foreach ($d['features'] as $f) {
        if (!is_array($f)||!is_string($f['id']??null)||!preg_match('/\A[a-z0-9_.-]+\z/',$f['id'])||isset($ids[$f['id']])) throw new RuntimeException('android_catalog_invalid');
        $ids[$f['id']]=true;
        foreach (['name','section','purpose','information','access_path'] as $k) assistantText($f[$k]??null,4000);
        foreach (['steps','controls','aliases','example_questions'] as $k) {
            if (!is_array($f[$k]??null)||!array_is_list($f[$k])) throw new RuntimeException('android_catalog_invalid');
            foreach ($f[$k] as $s) assistantText($s,4000);
        }
        $a=$f['availability']??null;
        if (!is_array($a)||!array_key_exists('minimum_level',$a)||!in_array($a['minimum_level'],[null,'basic','photography','complete'],true)
            ||!is_bool($a['default_hidden']??null)||!is_array($a['policy_keys']??null)) throw new RuntimeException('android_catalog_invalid');
        foreach (['requirements','limitations'] as $k) assistantText($a[$k]??null,4000);
        if (!is_array($f['navigation']['common_action_ids']??null)||!is_array($f['assistant']['operation_candidates']??null)) throw new RuntimeException('android_catalog_invalid');
    }
    return $d;
}
function assistantAndroidCatalogSnapshot(): array
{
    static $snapshot;
    if ($snapshot!==null) return $snapshot;
    $path=dirname(__DIR__,2).'/docs/asistente-astronomico/catalogo-funcional-android.json';
    if (!is_file($path)) $path=dirname(__DIR__,2).'/content-data/assistant-android-catalog.json';
    if (!is_file($path)||!is_readable($path)||filesize($path)>1048576) throw new RuntimeException('android_catalog_unavailable');
    $raw=file_get_contents($path);
    try {$d=assistantValidateAndroidCatalog(json_decode($raw,true,32,JSON_THROW_ON_ERROR));}
    catch (Throwable) {throw new RuntimeException('android_catalog_invalid');}
    return $snapshot=['document'=>$d,'sha256'=>hash('sha256',$raw)];
}
function assistantAndroidKnowledge(): array {return assistantAndroidCatalogSnapshot()['document'];}
function assistantAndroidFeatureIndex(): array
{
    static $index;
    return $index??=array_column(assistantAndroidKnowledge()['features'],null,'id');
}
function assistantOperationCatalog(bool $observation=false): array
{
    $out=[
        'moon.phase_at'=>['version'=>2,'domain_utc'=>['start'=>'1900-01-01T00:00:00Z','end_exclusive'=>'2101-01-01T00:00:00Z'],
            'time_basis'=>['reference','explicit'],'instant'=>'UTC exact seconds; date without time has no approved representative-day policy',
            'requested_fields'=>['phase','illumination'],'max_tasks'=>1,'feature_ids'=>['sky.day.open']],
        'sun_moon.daily_events'=>['version'=>2,'domain_utc'=>['start'=>'1900-01-01T00:00:00Z','end_exclusive'=>'2101-01-01T00:00:00Z'],
            'time_basis'=>['civil_day','explicit'],'date'=>'observer civil YYYY-MM-DD; whole day must fit UTC domain',
            'day_offset'=>['minimum'=>-366,'maximum'=>366],'bodies'=>['sun','moon'],
            'requested_fields'=>['sun.rise','sun.set','moon.rise','moon.set'],'max_tasks'=>1,'feature_ids'=>['sky.day.open'],
            'limitations'=>'AC diagnostic, Android equivalence unvalidated; missing data is not absence'],
    ];
    if ($observation) {
        $out['sun_moon.daily_events']['relative_time_basis']=['next','previous','time_until'];
        $out['moon.observation']=['version'=>1,
            'domain_utc'=>['start'=>'1900-01-01T00:00:00Z','end_exclusive'=>'2101-01-01T00:00:00Z'],
            'time_basis'=>['current_and_next','visibility_now','next_visibility'],
            'instant'=>'original reference_instant; do not propose another time or civil date',
            'bodies'=>['moon'],'requested_fields'=>[
                'current_and_next'=>['horizon','last_rise','next_set','next_rise','visibility','next_opportunity'],
                'visibility_now'=>['horizon','visibility','next_opportunity'],
                'next_visibility'=>['visibility','next_opportunity']],
            'feature_ids'=>['sky.day.open'],
            'executor'=>'hosting until Android advertises this exact operation and compatible profile',
            'limits'=>['crossings'=>'up to eight civil dates in each direction; strict UTC selection',
                'visibility'=>'existing naked-eye contrast service, seven elapsed days; full window must fit domain'],
            'limitations'=>'rise, upper-limb horizon and favorable naked-eye conditions are different; no weather or local obstacles'];
    }
    foreach ($out as $op=>&$row) $row['feature_ids']=array_values(array_filter($row['feature_ids'],static fn($id)=>
        isset(assistantAndroidFeatureIndex()[$id])&&($op==='moon.observation'||in_array($op,assistantAndroidFeatureIndex()[$id]['assistant']['operation_candidates'],true))));
    unset($row);return $out;
}
function assistantMatchedFeatures(string $question): array
{
    $s=assistantSearchNormalize(assistantQuestionSubject($question));$ids=[];
    if (preg_match('/\b(avisos?|notificaciones?|notificacion|recordatorios?|campana)\b/u',$s)) $ids[]='settings.notifications';
    if (preg_match('/\beclipses?\b/u',$s)&&preg_match('/\b(proxim\w*|visible\w*|cuando)\b/u',$s)) $ids[]='eclipses.open';
    if (preg_match('/\b(ubicacion|ciudad|lugar(?:es)?)\b/u',$s)&&preg_match('/\b(cambi\w*|eleg\w*|configur\w*|guard\w*)\b/u',$s)) $ids[]='settings.location';
    if (preg_match('/\barticulo\s+(?:editorial\s+)?(?:id\s*)?[0-9]+\b/u',$s)) $ids[]='content.search';
    return array_values(array_filter($ids,static fn($id)=>isset(assistantAndroidFeatureIndex()[$id])));
}
function assistantFeatureTokens(string $s): array
{
    $tokens=assistantSearchTokens($s);$n=assistantSearchNormalize(assistantQuestionSubject($s));
    if(preg_match('/\b(luna|lunar|lunares)\b/u',$n)) $tokens[]='lunar';
    if(preg_match('/\b(sol|solar|solares)\b/u',$n)) $tokens[]='solar';
    return array_values(array_unique($tokens));
}
/** Descriptive cards ranked only by the question. */
function assistantRetrieveFeatures(string $question,int $limit=4): array
{
    $limit=max(1,min(4,$limit));$tokens=assistantFeatureTokens($question);$q=assistantSearchNormalize(assistantQuestionSubject($question));
    $forced=assistantMatchedFeatures($question);
    if (preg_match('/\b(fases?|iluminacion|salida|sale|salen|puesta|ponen|amanece)\b/u',$q) && !in_array('settings.notifications',$forced,true) && !str_contains($q,'eclipse') && !preg_match('/\b(widget|widgets|caratula|reloj|wear|mapa|grafico|trayectoria|trayectorias|fotografia|planificador)\b/u',$q)) $forced[]='sky.day.open';
    $ranked=[];
    foreach (assistantAndroidFeatureIndex() as $id=>$f) {
        $text=static fn($s)=>assistantFeatureTokens(is_array($s)?implode(' ',$s):$s);
        $score=8*count(array_intersect($tokens,$text($f['name'])))+7*count(array_intersect($tokens,$text($f['aliases'])))
            +5*count(array_intersect($tokens,$text($f['example_questions'])))+2*count(array_intersect($tokens,$text($f['access_path'])))
            +count(array_intersect($tokens,$text($f['information'].' '.implode(' ',$f['controls']))));
        $name=assistantSearchNormalize($f['name']);
        if (str_contains($q,$name)) $score+=20;
        if (preg_match('/\bwidgets?\b/u',$q)&&$f['section']==='widgets') $score+=20;
        if (str_contains($q,'mapa')&&!preg_match('/ubicacion|coordenad|gps/u',$q)&&str_contains($f['access_path'],'Mapa del cielo')) $score+=12;
        foreach ($f['aliases'] as $alias) {
            $words=$text($alias);if(count($words)>=2&&count(array_intersect($words,$tokens))===count($words)) {$score+=30;break;}
        }
        if (in_array($id,$forced,true)) $score+=1000;
        if ($score<6) continue;
        $ranked[]=['feature'=>$f,'score'=>$score];
    }
    usort($ranked,static fn($a,$b)=>$b['score']<=>$a['score']?:strcmp($a['feature']['id'],$b['feature']['id']));
    if (preg_match('/\bwidgets?\b/u',$q)&&!preg_match('/diferenci|compar|\bentre\b/u',$q)) $ranked=array_values(array_filter($ranked,static fn($r)=>$r['feature']['section']==='widgets'));
    if ($forced) $ranked=array_values(array_filter($ranked,static fn($r)=>in_array($r['feature']['id'],$forced,true)));
    return array_map(static function(array $f):array {
        // Retain technical constraints without treating the owner's factory defaults as device state.
        $notes=[];
        foreach (['requirements','limitations'] as $field) {
            foreach (preg_split('/(?<=[.!?])\s+/u',$f['availability'][$field]) as $sentence) {
                if (!preg_match('/\b(?:nivel(?:es)?|pol[ií]tica|f[aá]brica)\b|\b(?:desde|requiere) (?:b[aá]sico|completo|fotograf[ií]a)\b|\b(?:screen|home|day|night|map)\.[a-z]/iu',$sentence)) {
                    $notes[]=$sentence;
                }
            }
        }
        return array_intersect_key($f,array_flip(['id','section','name','purpose','information','access_path','steps','controls']))
            +['technical_notes'=>$notes];
    },array_slice(array_column($ranked,'feature'),0,min(3,$limit)));
}
function assistantFeatureHelp(string $id): string
{
    $f=assistantAndroidFeatureIndex()[$id];
    return $f['access_path'].': '.implode(' ',$f['steps']).' La app comprueba el acceso en este dispositivo.';
}
function assistantFeatureReferences(array $ids): array
{
    $out=[];$d=assistantAndroidKnowledge();
    foreach (array_unique($ids) as $id) {
        if (!isset(assistantAndroidFeatureIndex()[$id])) continue;$f=assistantAndroidFeatureIndex()[$id];
        $out[]=['feature_id'=>$id,'label'=>$f['name'],'location'=>$f['access_path'],'help'=>assistantFeatureHelp($id),
            'catalog_revision'=>$d['catalog_revision'],'catalog_sha256'=>assistantAndroidCatalogSnapshot()['sha256'],'audited_version_code'=>$d['audited_build']['version_code'],'action_available'=>false,'action_id'=>null];
    }
    return $out;
}
