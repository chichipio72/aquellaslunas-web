<?php
declare(strict_types=1);

/** Import-only extension: compile descriptors to the existing portable Markdown directive. */
function contentEditorPackageWidgetDirectives(mixed $widgets, array &$errors): array
{
    if(!is_array($widgets)||!array_is_list($widgets)){
        $errors[]=contentEditorPackageError('articulo.widgets','Debe ser una lista JSON de widgets.');return [];
    }
    $directives=[];
    foreach($widgets as $index=>$widget){
        $path='articulo.widgets['.$index.']';
        if(!is_object($widget)){$errors[]=contentEditorPackageError($path,'Debe ser un objeto JSON.');continue;}
        contentEditorPackageValidateKeys((array)$widget,['id','version','parameters'],$path,$errors);
        if(!is_string($widget->id??null)||!isset(acWidgetDefinitions()[$widget->id])){
            $errors[]=contentEditorPackageError($path.'.id','Identificador de widget desconocido.');continue;
        }
        if(property_exists($widget,'version')&&$widget->version!==1){
            $errors[]=contentEditorPackageError($path.'.version','Se admite únicamente la versión entera 1.');continue;
        }
        $parameters=property_exists($widget,'parameters')?$widget->parameters:new stdClass();
        if(!is_object($parameters)){$errors[]=contentEditorPackageError($path.'.parameters','Debe ser un objeto JSON de parámetros.');continue;}
        if(property_exists($parameters,'v')){$errors[]=contentEditorPackageError($path.'.parameters.v','La versión se declara en version, no como parámetro.');continue;}
        try{$url=acWidgetUrl($widget->id,(array)$parameters);}
        catch(InvalidArgumentException $error){$errors[]=contentEditorPackageError($path.'.parameters',$error->getMessage());continue;}
        $directives[]='[[embed url="'.$url.'"]]';
    }
    return $directives;
}

function contentEditorPackageCielosExample(): array
{
    return [
        'version'=>1,
        'articulo'=>[
            'slug'=>'ejemplo-estrellas-color-luminosidad', 'version'=>1,'visible'=>true,
            'titulo'=>'Color y luminosidad de las estrellas',
            'resumen'=>'Explorá cómo se relacionan el color y la magnitud absoluta en un diagrama estelar.',
            'imagen_principal'=>null,'palabras_clave'=>['estrellas','diagrama HR'],'relaciones'=>[],
            'topics'=>['astronomy.stars'],'products'=>['aquellos-cielos'],
            'markdown'=>"# Color y luminosidad\n\nEl brillo que percibimos depende también de la distancia. El diagrama utiliza magnitud absoluta para comparar estrellas. Explorá sus regiones y consultá las explicaciones del widget.\n",
            'widgets'=>[['id'=>'hr-diagram','version'=>1,'parameters'=>(object)['hr'=>2491]]],
        ],
        'trivias'=>[[
            'codigo'=>'ejemplo-estrellas-trivia','visible'=>true,
            'pregunta'=>'¿El brillo aparente permite comparar directamente la luminosidad de dos estrellas?','imagen'=>null,
            'opciones'=>[
                ['texto'=>'No, también depende de la distancia.','correcta'=>true,'explicacion'=>'La magnitud absoluta compara el brillo a una distancia de referencia común.'],
                ['texto'=>'Sí, la distancia no influye.','correcta'=>false,'explicacion'=>null],
            ],
        ]],
        'sabias_que'=>[[
            'codigo'=>'ejemplo-estrellas-curiosidad','visible'=>true,
            'frase'=>'¿Sabías que las estrellas más rojas pueden tener luminosidades muy distintas?',
            'detalle'=>'El diagrama separa regiones como la secuencia principal y las gigantes. El color por sí solo no determina la luminosidad.',
            'imagen'=>null,
        ]],
    ];
}
