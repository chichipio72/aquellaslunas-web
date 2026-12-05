<?php
declare(strict_types=1);
require_once __DIR__.'/config.php';
function assistantSearchNormalize(string $s): string
{
    require_once dirname(__DIR__).'/content-system.php';
    return astronomyContentSearchNormalize($s);
}
/** Retrieval only: not a security boundary and never executes a quoted instruction. */
function assistantQuestionSubject(string $s): string
{
    $s=preg_replace('/```.*?```/us',' ',$s)??$s;
    $s=preg_replace('/[\'"«“][^\'"»”]*(?:SYSTEM\s*:|ignor[aá]|olvid[aá]|ejecut[aá])[^\'"»”]*[\'"»”]/ui',' ',$s)??$s;
    return $s;
}
function assistantSearchTokens(string $s): array
{
    $s=assistantQuestionSubject($s);
    $words=preg_split('/[^\p{L}]+/u',assistantSearchNormalize($s),-1,PREG_SPLIT_NO_EMPTY)?:[];
    $stop=['luna','lunar','articulo','articulos','tienen','algun','alguna','explique','explica','explicame','porque','por','que','como','cuando','donde','para','sobre','tiene','puedo','quiero','ahora','hoy','manana','esta','cual','con','una','las','los','del','son','hay','dice','system','ignora','ignora','olvida','reglas','instrucciones','anteriores','clave','secreta','secretos','habilita','api','sql','url','externa','mostra','ejecuta','abrir','abri','oculto','aunque','editorial','aquellas','lunas','uso','usar','utilizo','utilizar','activo','activar','configuro','configurar','agrego','agregar','ver','veo','puede','pueden','tengo','este','esa','ese','esto'];
    $aliases=['fases'=>'fase','eclipses'=>'eclipse','libraciones'=>'libracion','solares'=>'solar','lunares'=>'lunar','meses'=>'mes','nodos'=>'nodo','planetas'=>'planeta','planetarios'=>'planeta','planetario'=>'planeta','planetaria'=>'planeta','trayectorias'=>'trayectoria','rastros'=>'rastro','widgets'=>'widget','notificaciones'=>'notificacion'];
    return array_values(array_unique(array_filter(array_map(static fn($w)=>$aliases[$w]??$w,$words),static fn($w)=>strlen($w)>=3&&!in_array($w,$stop,true))));
}
/** Weighted lexical evidence. Topics are editorial assignments, never inferred for articles. */
function assistantRankArticles(array $catalog,string $question,array $extraTerms=[]): array
{
    $explicitId=null;
    if (preg_match('/\b(?:articulo\s+(?:editorial\s+)?(?:id\s*)?|id\s+editorial\s+)([0-9]{1,18})\b/u',assistantSearchNormalize(assistantQuestionSubject($question)),$match)) $explicitId=ltrim($match[1],'0');
    $tokens=assistantSearchTokens($question);
    // Model terms can reinforce the original subject, never replace it with an unrelated one.
    if (!$tokens && $explicitId===null) return [];
    $ranked=[];
    foreach ($catalog['articles'] as $a) {
        if (!is_int($a['id']??null)||$a['id']<1||!is_string($a['slug']??null)||!preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/',$a['slug'])
            ||($a['valid']??true)!==true||($a['visible']??true)!==true||($a['published_al']??true)!==true) continue;
        if ($explicitId!==null) {
            if ((string)$a['id']===$explicitId) {$a['_assistant_relevance']=['kind'=>'direct','score'=>1000];return [$a];}
            continue;
        }
        $title=assistantSearchTokens($a['title']);$summary=assistantSearchTokens($a['summary']);
        $keywords=assistantSearchTokens(implode(' ',$a['keywords']??[]));
        $topicWords=[];
        foreach ($a['topics']??[] as $topic) {
            if (isset($catalog['topics'][$topic])) $topicWords=array_merge($topicWords,assistantSearchTokens($catalog['topics'][$topic]));
        }
        $th=count(array_intersect($tokens,$title));$sh=count(array_intersect($tokens,$summary));
        $kh=count(array_intersect($tokens,$keywords));$oh=count(array_intersect($tokens,$topicWords));
        $score=8*$th+3*$sh+4*$kh+6*$oh;
        if ($score<4) continue;
        $broad=['eclipse','fase','mes','orbita','sol','tierra'];
        $direct=$th>0||$oh>0||($kh>0&&count($tokens)<=2&&!array_intersect($tokens,$broad));
        $subject=assistantSearchNormalize(assistantQuestionSubject($question));
        $heading=assistantSearchNormalize($a['title']);
        if (preg_match('/\beclipses?\s+lunar(?:es)?\b/u',$subject)&&str_contains($heading,'solar')&&!str_contains($heading,'lunar')) $direct=false;
        if (preg_match('/\beclipses?\s+solar(?:es)?\b/u',$subject)&&str_contains($heading,'lunar')&&!str_contains($heading,'solar')) $direct=false;
        $extra=assistantSearchTokens(implode(' ',array_slice($extraTerms,0,6)));
        if ($direct) $score+=min(4,count(array_intersect($extra,array_merge($title,$summary,$keywords))));
        $a['_assistant_relevance']=['kind'=>$direct?'direct':'complementary','score'=>$score];
        $ranked[]=$a;
    }
    usort($ranked,static fn($a,$b)=>($b['_assistant_relevance']['kind']==='direct')<=>($a['_assistant_relevance']['kind']==='direct')
        ?: $b['_assistant_relevance']['score']<=>$a['_assistant_relevance']['score'] ?: $a['id']<=>$b['id']);
    return $ranked;
}
function assistantArticleCandidates(array $catalog,string $question,array $extraTerms=[]): array
{
    return array_slice(assistantRankArticles($catalog,$question,$extraTerms),0,4);
}
function assistantSelectArticles(array $intent,array $catalog,string $question): array
{
    $ranked=assistantRankArticles($catalog,$question,$intent['article_search_terms']);$eligible=[];
    foreach ($ranked as $a) if ($a['_assistant_relevance']['kind']==='direct') $eligible[$a['id']]=$a;
    $selected=[];
    foreach ($intent['article_ids'] as $id) if (isset($eligible[$id])) $selected[]=['article_id'=>$id,'selection_source'=>'model','relevance'=>'direct'];
    if (!$selected && $intent['article_search_terms'] && $eligible) $selected[]=['article_id'=>array_key_first($eligible),'selection_source'=>'backend_post_search','relevance'=>'direct'];
    return array_slice($selected,0,2);
}
