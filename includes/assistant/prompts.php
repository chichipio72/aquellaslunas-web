<?php
declare(strict_types=1);
require_once __DIR__.'/config.php';

function assistantBaselinePrompt(): array
{
    $text=file_get_contents(__DIR__.'/instructions-v2.txt');
    if ($text===false || $text==='') throw new RuntimeException('prompt_baseline_unavailable');
    return ['id'=>1,'created_at'=>'2026-12-05T22:12:55Z','text'=>$text,'restored_from'=>null];
}

final class AssistantPromptStore
{
    public function __construct(private readonly string $directory) {}

    public function state(): array
    {
        $path=$this->directory.'/versions.json';
        if (!is_file($path)) return ['active'=>1,'versions'=>[1=>assistantBaselinePrompt()]];
        $state=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
        if (!is_array($state) || !is_int($state['active']??null) || !is_array($state['versions']??null)
            || !isset($state['versions'][$state['active']])) throw new RuntimeException('prompt_store_invalid');
        return $state;
    }

    public function version(?int $id=null): array
    {
        $state=$this->state();
        return $state['versions'][$id??$state['active']] ?? throw new InvalidArgumentException('Esa versión no existe.');
    }

    public function change(string $action,int $expected,?int $version=null,?string $text=null): int
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory,0700,true) && !is_dir($this->directory)) {
            throw new RuntimeException('prompt_store_unavailable');
        }
        $lock=fopen($this->directory.'/prompt.lock','c');
        if ($lock===false) throw new RuntimeException('prompt_store_unavailable');
        try {
            if (!flock($lock,LOCK_EX) || !chmod($this->directory.'/prompt.lock',0600)) throw new RuntimeException('prompt_store_unavailable');
            $state=$this->state();
            if ($state['active']!==$expected) throw new InvalidArgumentException('La versión activa cambió. Recargá la página y revisá el historial.');
            if ($action==='activate') {
                if (!isset($state['versions'][$version])) throw new InvalidArgumentException('Esa versión no existe.');
                $state['active']=$version;
                $state['versions'][$version]['last_activated_at']=gmdate('c');
                $id=$version;
            } else {
                $source=$action==='restore'
                    ? ($state['versions'][$version]??throw new InvalidArgumentException('Esa versión no existe.')) : null;
                if (!in_array($action,['draft','restore'],true)) throw new InvalidArgumentException('La acción no es válida.');
                $body=$source['text']??assistantText($text,6000);
                if (strlen($body)>9000) throw new InvalidArgumentException('Las instrucciones son demasiado extensas.');
                $id=max(array_keys($state['versions']))+1;
                $state['versions'][$id]=['id'=>$id,'created_at'=>gmdate('c'),'text'=>$body,'restored_from'=>$source['id']??null];
                if ($source!==null) {
                    $state['active']=$id;
                    $state['versions'][$id]['last_activated_at']=gmdate('c');
                }
            }
            $temp=tempnam($this->directory,'.prompt-');
            if ($temp===false) throw new RuntimeException('prompt_store_unavailable');
            try {
                $json=assistantJson($state);
                if (!chmod($temp,0600) || file_put_contents($temp,$json)!==strlen($json)
                    || !rename($temp,$this->directory.'/versions.json')) throw new RuntimeException('prompt_store_unavailable');
            } finally { if (is_file($temp)) unlink($temp); }
            return $id;
        } finally { fclose($lock); }
    }
}

function assistantMobilePrompts(): AssistantPromptStore
{
    require_once dirname(__DIR__).'/api-config.php';
    return new AssistantPromptStore(isLocalEnvironment()
        ? dirname(__DIR__,2).'/storage/assistant-mobile-prompts'
        : '/home/aquellaslunascom/config/assistant-mobile-prompts');
}
