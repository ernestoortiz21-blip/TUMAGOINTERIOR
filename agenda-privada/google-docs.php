<?php
declare(strict_types=1);
// Draft Google Docs adapter: not connected to production.
if(!defined('DIR_PRIVATE')||!function_exists('tmiDriveId')||!function_exists('tmiGoogleHttp')){http_response_code(404);exit;}
function tmiDocsRequest(string $token,string $id,?array $body=null):array{
 tmiDriveId($id);
 if(!preg_match('/^[A-Za-z0-9._~+\/-]+$/D',$token))throw new DomainException('Token inválido.');
 $url='https://docs.googleapis.com/v1/documents/'.rawurlencode($id).($body===null?'':':batchUpdate');
 [$status,$out]=tmiGoogleHttp($url,$body===null?'GET':'POST',['Authorization: Bearer '.$token,'Accept: application/json','Content-Type: application/json'],$body===null?null:json_encode($body,JSON_THROW_ON_ERROR));
 if($status<200||$status>=300)throw new DomainException('Google Docs no confirmó la operación.');
 return $out;
}
// Exact placeholders only; reject unknown or repeated markers rather than overwrite prose.
function tmiDocsReplacementPlan(array $doc,array $values):array{
 $rev=$doc['revisionId']??null;
 if(!is_string($rev)||$rev==='')throw new DomainException('Revisión del documento no disponible.');
 $allowed=array_map(fn($k)=>'{{TMI_'.$k.'}}', ['NAME','BIRTH','REFERENCE','SERVICE','SESSION_DATE','STATUS','ORIGINAL','NORMALIZED','WORDS','FREQUENCY','LETTER_COUNT','TOTAL','LIFE','EXPRESSION','SOUL','PERSONALITY','BIRTHDAY','MATURITY','ATTITUDE','BALANCE','YEAR','MONTH','LESSONS','DEBTS','ROOTS','PINNACLES','CHALLENGES','AGES','HYPOTHESES','QUESTIONS','STUDY_DATE','STAGE','INTEGRATION',...array_map(fn($i)=>'SECTION_'.$i,range(1,10))]);
 $text='';
 foreach($doc['body']['content']??[] as $block){
  foreach($block['paragraph']['elements']??[] as $e)$text.=$e['textRun']['content']??'';
 }
 $requests=[];
 foreach($values as $marker=>$value){
  if(!in_array($marker,$allowed,true)||!is_string($value)||strlen($value)>16000||!preg_match('//u',$value)||preg_match('/[\x00-\x09\x0B-\x1F\x7F]/',$value)||str_contains($value,'{{TMI_')||substr_count($text,$marker)!==1)throw new DomainException('Marcador ausente, repetido o inválido.');
  $requests[]=['replaceAllText'=>['containsText'=>['text'=>$marker,'matchCase'=>true],'replaceText'=>$value]];
 }
 if(!$requests)throw new DomainException('Sin cambios.');
 return ['writeControl'=>['requiredRevisionId'=>$rev],'requests'=>$requests];
}
function tmiDocsFill(string $token,string $id,array $values):void{
 if(PHP_SAPI!=='cli'||!defined('TMI_DOCS_WORKER_APPROVED')||TMI_DOCS_WORKER_APPROVED!==true)throw new DomainException('Edición Docs bloqueada.');
 $doc=tmiDocsRequest($token,$id);
 if(($doc['documentId']??null)!==$id)throw new DomainException('Documento incorrecto.');
 $plan=tmiDocsReplacementPlan($doc,$values);
 $out=tmiDocsRequest($token,$id,$plan);
 if(count($out['replies']??[])!==count($plan['requests']))throw new DomainException('Cambios sin confirmar.');
 foreach($out['replies'] as $reply)if(($reply['replaceAllText']['occurrencesChanged']??null)!==1)throw new DomainException('Sustitución no confirmada; revisión manual.');
}

function tmiDocsReplacementSelfTest():int{
 $doc=['revisionId'=>'fixture-revision','body'=>['content'=>[['paragraph'=>['elements'=>[['textRun'=>['content'=>'{{TMI_SECTION_1}}']]]]]]]];
 $p=tmiDocsReplacementPlan($doc,['{{TMI_SECTION_1}}'=>'Reflexión preliminar']);
 if(count($p['requests'])!==1||$p['writeControl']['requiredRevisionId']!=='fixture-revision')throw new LogicException('Docs revision guard');
 $n=1;
 foreach([['{{TMI_EXPRESSION}}'=>'9'],['{{TMI_SECTION_1}}'=>'{{TMI_NAME}}'],['{{UNKNOWN}}'=>'x']] as $bad){
  try{tmiDocsReplacementPlan($doc,$bad);throw new LogicException('Invalid marker accepted');}catch(DomainException $e){$n++;}
 }
 return $n;
}
