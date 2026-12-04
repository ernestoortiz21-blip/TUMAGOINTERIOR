<?php
declare(strict_types=1);
// Draft builder for reader-reviewed spiritual practices; no delivery or network calls.
if(!defined('DIR_PRIVATE')||!function_exists('tmiSessionText')){http_response_code(404);exit;}
function tmiPrayerThemes():array{
 return [
 'autovalor'=>['Reconocimiento del propio valor','reconocer mi valor sin depender de la aprobación externa','Reconozco mi valor.','Respeto mis necesidades.','Elijo tratarme con dignidad.'],
 'limites'=>['Límites y reciprocidad','establecer límites conscientes y cultivar relaciones recíprocas','Puedo expresar mis límites con respeto.','Escucho mis necesidades.','Elijo relaciones basadas en la reciprocidad.'],
 'proposito'=>['Claridad y propósito','reconocer mis talentos y elegir acciones coherentes con mis valores','Reconozco mis talentos.','Construyo mi camino con acciones conscientes.','Me permito explorar nuevas posibilidades.'],
 'serenidad'=>['Serenidad y discernimiento','cultivar la serenidad y reconocer mis posibilidades con claridad','Me permito descansar.','Observo mis emociones sin juzgarlas.','Tomo decisiones con calma y discernimiento.'],
 'linaje'=>['Autonomía y vínculos familiares','honrar mis vínculos sin renunciar a mi autonomía','Reconozco mi historia sin quedar definido por ella.','Puedo elegir mi propio camino.','Cultivo vínculos desde el respeto mutuo.'],
 'creatividad'=>['Expresión y creatividad','dar espacio a mi creatividad y expresar mis ideas con libertad responsable','Doy espacio a mi creatividad.','Expreso mis ideas con respeto.','Valoro mi proceso de aprendizaje.']
 ];
}
function tmiPrayerDraft(array $integrated,array $selection):array{
 $report=$integrated['consultant_report']??[];
 if(($report['status']??null)!=='pendiente_revision'||!is_string($report['reference']??null)||!preg_match('/^[a-f0-9]{24}$/D',$report['reference']))throw new DomainException('Informe pendiente de revisión requerido.');
 if(!array_is_list($selection)||count($selection)!==2)throw new DomainException('Selecciona dos temas.');
 $themes=tmiPrayerThemes();$seen=[];$prayers=[];
 $annotations=$integrated['private_annotations']??[];
 foreach($selection as $item){
  $key=$item['theme']??null;$index=$item['annotation_index']??null;
  if(!is_string($key)||!isset($themes[$key])||isset($seen[$key])||!is_int($index)||!isset($annotations[$index])||($item['reader_confirmed']??null)!==true)throw new DomainException('Tema requiere selección y confirmación del lector.');
  $seen[$key]=true;$t=$themes[$key];
  $prayers[]=['title'=>$t[0],'prayer'=>'Divina presencia, acompáñame a '.$t[1].'. Que mis decisiones nazcan del respeto, la conciencia y la libertad. Permíteme reconocer lo que puedo aprender y actuar con responsabilidad en mi vida cotidiana. Así sea.','affirmations'=>array_slice($t,2,3)];
 }
 return ['reference'=>$report['reference'],'status'=>'pendiente_revision','days'=>21,'repetitions_per_day'=>3,'prayers'=>$prayers,'instructions'=>'Realiza ambas oraciones durante 21 días consecutivos, juntas o en distintos momentos del día. Repite cada afirmación tres veces al día. Si omites un día, reinicia desde el día 1 como regla voluntaria del ritual, sin culpa.','disclaimer'=>'Práctica espiritual voluntaria, sin promesas de eficacia ni sustitución de atención profesional.','signature'=>'Con luz y acompañamiento en tu camino, Tu Mago Interior.'];
}
function tmiPrayerSelfTest():int{
 $n=0;$check=function(bool $v)use(&$n){if(!$v)throw new LogicException('Prayer test failed');$n++;};
 $reject=function(callable $fn)use(&$n){try{$fn();}catch(DomainException $e){$n++;return;}throw new LogicException('Invalid prayer selection accepted');};
 $i=['consultant_report'=>['status'=>'pendiente_revision','reference'=>str_repeat('a',24)],'private_annotations'=>[['summary'=>'Tema privado de prueba']]];
 $s=[['theme'=>'autovalor','annotation_index'=>0,'reader_confirmed'=>true],['theme'=>'proposito','annotation_index'=>0,'reader_confirmed'=>true]];
 $p=tmiPrayerDraft($i,$s);$check(count($p['prayers'])===2);$check(count($p['prayers'][0]['affirmations'])===3&&count($p['prayers'][1]['affirmations'])===3);
 $check($p['days']===21&&$p['repetitions_per_day']===3);$check($p['status']==='pendiente_revision');$check(!str_contains(json_encode($p),'Tema privado de prueba'));
 $bad=$s;$bad[1]['theme']='autovalor';$reject(fn()=>tmiPrayerDraft($i,$bad));
 $bad=$s;$bad[1]['reader_confirmed']=false;$reject(fn()=>tmiPrayerDraft($i,$bad));
 $bad=$s;$bad[1]['annotation_index']=2;$reject(fn()=>tmiPrayerDraft($i,$bad));
 return $n;
}
