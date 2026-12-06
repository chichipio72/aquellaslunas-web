<?php
declare(strict_types=1);

/** Executable registry; informative Android cards never enable an operation. */
const ASSISTANT_MOBILE_LUNAR_REGISTRY='android-debug.3';
const ASSISTANT_CAPABILITIES_REVISION='android-lunar.1';

function assistantMobileBuilds(): array
{
    $base=['product'=>'aquellas_lunas','package'=>'com.aquellaslunas.app.debug','version_code'=>27];
    return [
        'android-debug.1'=>$base+['feature_references'=>false,'lunar_local'=>false,'source_commit'=>null],
        'android-debug.2'=>$base+['feature_references'=>true,'lunar_local'=>false,'source_commit'=>'817e639'],
        ASSISTANT_MOBILE_LUNAR_REGISTRY=>$base+['feature_references'=>true,'lunar_local'=>true,
            'version_name'=>'1.1.2-assistant.3','source_commit'=>'817e639','negotiation'=>'explicit_registry_required'],
    ];
}

/** Returns only a wire operation version the declared, registered build can execute. */
function assistantMobileLocalVersion(array $client,array $task,bool $hostingAll=false): ?int
{
    if ($hostingAll) return null;
    $registry=$client['registry_revision']??'android-debug.1';
    $build=assistantMobileBuilds()[$registry]??null;
    if ($build===null) return null;
    foreach (['product','package','version_code'] as $key) if (isset($client[$key])&&$client[$key]!==$build[$key]) return null;
    if ($task['operation_id']==='moon.phase_at') return 2;
    if ($task['operation_id']==='moon.observation') return $build['lunar_local']?1:null;
    if ($task['operation_id']!=='sun_moon.daily_events') return null;
    if (in_array($task['time_basis'],ASSISTANT_OCCURRENCE_BASES,true)) {
        return $build['lunar_local']&&$task['bodies']===['moon']?3:null;
    }
    return $build['lunar_local']?3:2;
}

function assistantMobileMayContinue(array $task): bool
{
    return ($task['operation_id']==='moon.observation'&&$task['operation_version']===1)
        ||($task['operation_id']==='sun_moon.daily_events'&&$task['operation_version']===3);
}
