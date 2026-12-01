<?php
declare(strict_types=1);
/** Canonical pure-PHP widget contract. Distributed unchanged to AC and AL. */
function acWidgetDefinitions(): array
{
    return [
        'hr-diagram'=>['title'=>'Diagrama Hertzsprung–Russell','description'=>'Color, magnitud absoluta y evolución estelar con el catálogo consolidado.','legacy'=>'hertzsprung-russell','height'=>1100,'manual'=>false,'params'=>[
            'star'=>['type'=>'star'], 'hr'=>['type'=>'integer','min'=>1,'max'=>PHP_INT_MAX],
        ]],
        'constellations-time'=>['title'=>'Constelaciones a través del tiempo','description'=>'Movimiento propio de ocho figuras estelares y sus límites didácticos.','legacy'=>'constelaciones-tiempo','height'=>1050,'manual'=>false,'defaults'=>['figure'=>'orion','years'=>'0'],'params'=>[
            'figure'=>['type'=>'enum','values'=>['orion','cassiopeia','carro-mayor','bootes','can-mayor','centauro','lira','aguila']],
            'years'=>['type'=>'integer','min'=>-500000,'max'=>500000],
        ]],
        'sun-earth-moon'=>['title'=>'Sistema Sol–Tierra–Luna','description'=>'Órbitas, fases, meses lunares y geometría de eclipses.','legacy'=>'sol-tierra-luna','height'=>1200,'manual'=>false,'defaults'=>['velocidad'=>'4'],'params'=>[
            'presentation'=>['type'=>'enum','values'=>['tool','article']],
            'fecha'=>['type'=>'date'], 'datetime'=>['type'=>'datetime'], 't0'=>['type'=>'datetime'],
            'modo'=>['type'=>'enum','values'=>['meses','anom','draconico','eclipses']],
            'velocidad'=>['type'=>'integer','min'=>0,'max'=>8], 'zoom'=>['type'=>'number','min'=>1,'max'=>6],
            'vistaTierra'=>['type'=>'enum','values'=>['0.07','0.75','1']],
            'refs'=>['type'=>'set','values'=>['sunline','stars','initialMoon','initialEarth','nodes','apsides','rays']],
            'view'=>['type'=>'enum','values'=>['full','eclipse']],
        ]],
        'galaxy-collision-3d'=>['title'=>'Colisionador de galaxias 3D','description'=>'Escenas N-body precalculadas; cámara, tiempo y calidad interactivos.','legacy'=>'colisiones-galacticas-3d','height'=>1150,'manual'=>true,'defaults'=>['quality'=>'auto'],'params'=>[
            'simulation'=>['type'=>'enum','values'=>['merger-1to1','grazing-1to1','coplanar-near-head-on-1to1','near-head-on-1to1','polar-1to1','prograde-retrograde-1to1']],
            'quality'=>['type'=>'enum','values'=>['auto','25k','50k','100k']],
            'view'=>['type'=>'enum','values'=>['perspective','face','edge','wide']],
            'speed'=>['type'=>'enum','values'=>['0.25','0.5','1','2','4']],
            'visual_debug'=>['type'=>'enum','values'=>['0','1']],
            'vi'=>['type'=>'number','min'=>0.5,'max'=>1.7], 'vg'=>['type'=>'number','min'=>0,'max'=>2],
            'vs'=>['type'=>'number','min'=>0.6,'max'=>1.6], 'vd'=>['type'=>'number','min'=>0,'max'=>1],
            'vh'=>['type'=>'number','min'=>0,'max'=>2], 'dd'=>['type'=>'number','min'=>0.05,'max'=>1],
            'db'=>['type'=>'number','min'=>0.05,'max'=>1], 'dh'=>['type'=>'number','min'=>0.05,'max'=>1],
        ]],
    ];
}

function acWidgetParameters(string $id, array $parameters): array
{
    $definition=acWidgetDefinitions()[$id]??throw new InvalidArgumentException('Widget desconocido.');
    $result=[];
    foreach($parameters as $key=>$value){
        if($key==='v') { if(!in_array($value,['1',1],true)) throw new InvalidArgumentException('Versión no soportada.'); continue; }
        if(!isset($definition['params'][$key])||!is_scalar($value)||is_bool($value)) throw new InvalidArgumentException('Parámetro no permitido.');
        $rule=$definition['params'][$key];$text=(string)$value;
        if(strlen($text)>120)throw new InvalidArgumentException('Parámetro demasiado largo.');
        switch($rule['type']){
            case 'enum': if(!in_array($text,$rule['values'],true))throw new InvalidArgumentException('Valor no permitido.');break;
            case 'star':
                if(!in_array($text,['sun','sun-search'],true)&&filter_var($text,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false)throw new InvalidArgumentException('Estrella inválida.');
                break;
            case 'integer':
                $number=filter_var($text,FILTER_VALIDATE_INT);
                if($number===false||$number<$rule['min']||$number>$rule['max'])throw new InvalidArgumentException('Entero fuera de rango.');
                $text=(string)$number;break;
            case 'number':
                if(!is_numeric($text)||!is_finite((float)$text)||(float)$text<$rule['min']||(float)$text>$rule['max'])throw new InvalidArgumentException('Número fuera de rango.');
                $text=(string)(float)$text;break;
            case 'date':
                $date=DateTimeImmutable::createFromFormat('!Y-m-d',$text);
                if(!$date||$date->format('Y-m-d')!==$text||$text<'1980-01-01'||$text>'2070-12-31')throw new InvalidArgumentException('Fecha fuera de rango.');break;
            case 'datetime':
                if(!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d{1,6})?)?(?:Z|[+-]\d{2}:\d{2})$/D',$text))throw new InvalidArgumentException('Instante ISO inválido.');
                try{$date=new DateTimeImmutable($text);}catch(Throwable){throw new InvalidArgumentException('Instante inválido.');}
                $errors=DateTimeImmutable::getLastErrors();
                if(($errors!==false&&($errors['warning_count']||$errors['error_count']))||$date->format('Y')<'1980'||$date->format('Y')>'2070')throw new InvalidArgumentException('Instante fuera de rango.');break;
            case 'set':
                $items=$text===''?[]:explode(',',$text);
                if(count(array_unique($items))!==count($items)||array_diff($items,$rule['values']))throw new InvalidArgumentException('Referencias inválidas.');
                $text=implode(',',array_values(array_intersect($rule['values'],$items)));break;
        }
        $result[$key]=$text;
    }
    ksort($result);return $result;
}

function acWidgetUrl(string $id, array $parameters=[]): string
{
    $parameters=acWidgetParameters($id,$parameters+(acWidgetDefinitions()[$id]['defaults']??[]));
    return 'https://aquelloscielos.com.ar/widgets/'.$id.'/?'.http_build_query(['v'=>'1']+$parameters,'','&',PHP_QUERY_RFC3986);
}

/** Presentation is opt-in per widget; stored descriptors and legacy URLs remain valid. */
function acWidgetArticleUrl(string $id, array $parameters = []): string
{
    if (isset(acWidgetDefinitions()[$id]['params']['presentation'])) $parameters['presentation'] = 'article';
    return acWidgetUrl($id, $parameters);
}

/** Only four exact routes; reject unknown/repeated query keys and encoded path traversal. */
function acWidgetFromUrl(string $url, bool $legacy=false): ?array
{
    $parts=parse_url($url);
    if(!$parts||($parts['scheme']??'')!=='https'||isset($parts['user'],$parts['pass'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['port'])||isset($parts['fragment']))return null;
    $id=null;
    foreach(acWidgetDefinitions() as $candidate=>$definition){
        if(($parts['host']??'')==='aquelloscielos.com.ar'&&($parts['path']??'')==='/widgets/'.$candidate.'/')$id=$candidate;
        if($legacy&&in_array($parts['host']??'',['aquelloscielos.com.ar','chichipiosblog.com.ar'],true)&&($parts['path']??'')==='/astronomia/'.$definition['legacy'].'/')$id=$candidate;
    }
    if($id===null)return null;
    $parameters=[];
    foreach(explode('&',$parts['query']??'') as $pair){
        if($pair==='')continue;$pieces=explode('=',$pair,2);$key=urldecode($pieces[0]);
        if(array_key_exists($key,$parameters))return null;
        $parameters[$key]=urldecode($pieces[1]??'');
    }
    if($legacy){
        if(($parameters['embed']??null)==='1')unset($parameters['embed']);
        if($id==='hr-diagram')unset($parameters['mode'],$parameters['chichipio']);
    }
    try{$parameters=acWidgetParameters($id,$parameters+(acWidgetDefinitions()[$id]['defaults']??[]));$canonical=acWidgetUrl($id,$parameters);}catch(InvalidArgumentException){return null;}
    $definition=acWidgetDefinitions()[$id];
    return ['version'=>1,'kind'=>'interactive-widget','id'=>$id,'parameters'=>$parameters,'url'=>$canonical,'title'=>$definition['title'],
        'height'=>$definition['height'],'fallback'=>['kind'=>'link','url'=>$canonical],'requires_network'=>true];
}
