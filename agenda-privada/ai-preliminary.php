<?php
declare(strict_types=1);
// Provider-neutral AI contract. No network, identifiers, transcription or raw birth date.
if(!defined('DIR_PRIVATE')||!function_exists('tmiSpiritualThemes')){http_response_code(404);exit;}
function tmiAiPreliminaryInput(array $plan,array $authorization):array{
 if(($authorization['ai_preparation']??null)!==true||($authorization['withdrawn']??null)!==false||'TMI-'.($authorization['reference']??'')!==($plan['reference']??null))throw new DomainException('Autorización IA pendiente.');
 $n=$plan['private']['payload'];$themes=tmiSpiritualThemes();$context=[];
 foreach(['life','expression','soul','maturity'] as $k)$context[$k]=$themes[$n['main'][$k]['root']]??throw new DomainException('Tema inválido.');
 $context['current_stage']=$themes[$n['cycles']['year']['root']];
 return ['schema'=>1,'language'=>'es','themes'=>$context,'task'=>'Redacta nueve reflexiones preliminares y una orientación actual. Usa lenguaje espiritual natural, cercano, concreto y condicional. No menciones numerología, números interpretativos, fórmulas o cálculos. No afirmes canalizaciones, presencias, enfermedades, vidas anteriores, conflictos familiares ni intenciones de terceros como hechos. No diagnostiques ni prometas resultados. En memorias usa arquetipos; en guías ofrece símbolos devocionales opcionales; en salud habla solo de bienestar y autocuidado. No redactes oraciones antes de la sesión. Devuelve únicamente JSON con sections (nueve objetos number y text, en orden) y current_stage (texto).','topics'=>array_map(fn($s)=>['number'=>$s['number'],'title'=>$s['title']],array_slice($plan['report']['payload']['sections'],0,9))];
}
function tmiAiPreliminaryValidate(array $output):array{
 if(count($output)!==2||!is_array($output['sections']??null)||!array_is_list($output['sections'])||count($output['sections'])!==9)throw new DomainException('Respuesta IA incompleta.');
 $validate=function($s):string{
  if(!is_string($s)||!preg_match('//u',$s)||strlen($s)<40||strlen($s)>3500||preg_match('/[\x00-\x09\x0B-\x1F\x7F]|{{TMI_|numerolog|pin[aá]culo|camino de vida|n[uú]mero maestro|https?:\/\//iu',$s))throw new DomainException('Texto IA requiere revisión.');
  return trim($s);
 };
 $sections=[];foreach($output['sections'] as $i=>$s){
  if(!is_array($s)||count($s)!==2||($s['number']??null)!==$i+1)throw new DomainException('Orden IA incorrecto.');
  $sections[]=['number'=>$i+1,'text'=>$validate($s['text']??null)];
 }
 return ['sections'=>$sections,'current_stage'=>$validate($output['current_stage']??null),'status'=>'pendiente_revision_ia'];
}
function tmiAiContractSelfTest():int{
 $p=tmiSpiritualPreliminary('Alma Ejemplo Luz','1992-03-15','2026-12-04');$id=str_repeat('a',24);
 $plan=['reference'=>'TMI-'.$id,'private'=>['payload'=>$p['private_calculations']],'report'=>['payload'=>$p['consultant_report']]];
 $auth=['reference'=>$id,'ai_preparation'=>true,'withdrawn'=>false];
 $in=tmiAiPreliminaryInput($plan,$auth);$j=json_encode($in);
 if(str_contains($j,'Alma Ejemplo Luz')||str_contains($j,'1992-03-15')||str_contains($j,$id)||count($in['topics'])!==9)throw new LogicException('AI data minimization');
 $out=['sections'=>array_map(fn($i)=>['number'=>$i,'text'=>'Como reflexión, explorar los recursos personales y las posibilidades de crecimiento.'],range(1,9)),'current_stage'=>'Considerar hábitos de reflexión y decisiones conscientes durante esta etapa.'];
 if(tmiAiPreliminaryValidate($out)['status']!=='pendiente_revision_ia')throw new LogicException('AI output state');
 $n=2;foreach([array_replace($auth,['ai_preparation'=>false]),array_replace($auth,['withdrawn'=>true])] as $bad){try{tmiAiPreliminaryInput($plan,$bad);throw new LogicException('AI without consent');}catch(DomainException $e){$n++;}}
 $bad=$out;$bad['sections'][0]['text']='La numerología demuestra que tu destino está completamente determinado.';try{tmiAiPreliminaryValidate($bad);throw new LogicException('Forbidden output');}catch(DomainException $e){$n++;}
 return $n;
}
