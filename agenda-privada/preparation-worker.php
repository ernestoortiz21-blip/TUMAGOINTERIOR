<?php
declare(strict_types=1);
// Gated CLI worker. Authorization must be recorded independently of booking terms.
if(!defined('DIR_PRIVATE')||!function_exists('tmiPreparationMarkers')||!function_exists('tmiDocsReplacementPlan')){http_response_code(404);exit;}
require_once __DIR__.'/document-cases.php';
function tmiPreparationTarget(array $plan,string $kind,array $meta):void{
 $slot=match($kind){'private'=>'02','report'=>'03',default=>throw new DomainException('Tipo no permitido.')};
 if(($meta['id']??null)!==$plan[$kind]['id']||($meta['mimeType']??null)!=='application/vnd.google-apps.document'||($meta['trashed']??null)!==false||($meta['shared']??null)!==false||isset($meta['driveId'])||($meta['parents']??null)!==[$plan['folder']]||($meta['appProperties']['tmi_ref']??null)!==$plan['reference']||($meta['appProperties']['tmi_slot']??null)!==$slot||($meta['capabilities']['canEdit']??null)!==true)throw new DomainException('Documento privado del expediente no confirmado.');
}
function tmiPreparationWriteStep(string $id,string $token):string{
 if(PHP_SAPI!=='cli'||!defined('TMI_DOCS_WORKER_APPROVED')||TMI_DOCS_WORKER_APPROVED!==true)throw new DomainException('Preparación bloqueada.');
 if(!preg_match('/^[a-f0-9]{24}$/D',$id))throw new DomainException('Referencia inválida.');
 // Keep the ledger lock through one bounded Docs operation. This serializes the
 // local authorization, cancellation and preparation state transitions.
 // Persist a claim separately before writing; an uncertain result never retries.
 $claim=tmiDocumentCaseStore(function(array &$rows)use($id){
  foreach($rows as &$r)if($r['id']===$id){
   $job=$r['preparation_job']??[];
   if(isset($job['attempt']))throw new DomainException('Intento anterior requiere revisión.');
   if(isset($job['completed_at']))return null;
   $study=$job['study']??date('Y-m-d');
   $plan=tmiPreparationPlan($r,$r['preparation_authorization']??[],$study);
   $kind=!isset($job['done']['private'])?'private':'report';
   if(isset($job['done']['report']))throw new DomainException('Estado documental inconsistente.');
   $nonce=bin2hex(random_bytes(16));
   $job['study']=$study;$job['attempt']=['nonce'=>$nonce,'kind'=>$kind,'at'=>time()];
   $r['preparation_job']=$job;
   return ['nonce'=>$nonce,'kind'=>$kind,'plan'=>$plan,'study'=>$study];
  }
  throw new DomainException('Reserva no encontrada.');
 });
 if($claim===null)return 'complete';
 $kind=$claim['kind'];$plan=$claim['plan'];$docId=$plan[$kind]['id'];
 $meta=tmiDriveRequest($token,'GET','/files/'.rawurlencode($docId).'?'.http_build_query(['fields'=>'id,mimeType,trashed,shared,driveId,parents,appProperties,capabilities(canEdit)']));
 tmiPreparationTarget($plan,$kind,$meta);
 $doc=tmiDocsRequest($token,$docId);
 if(($doc['documentId']??null)!==$docId)throw new DomainException('Documento incorrecto.');
 $values=tmiPreparationMarkers($plan)[$kind];
 $batch=tmiDocsReplacementPlan($doc,$values);
 return tmiDocumentCaseStore(function(array &$rows)use($id,$claim,$kind,$docId,$batch,$token,$plan){
  foreach($rows as &$r)if($r['id']===$id){
   if(($r['preparation_job']['attempt']['nonce']??null)!==$claim['nonce'])throw new DomainException('Intento cambiado.');
   $fresh=tmiPreparationPlan($r,$r['preparation_authorization']??[],$claim['study']);
   if($fresh!==$plan)throw new DomainException('Datos o expediente cambiados.');
   $out=tmiDocsRequest($token,$docId,$batch);
   if(count($out['replies']??[])!==count($batch['requests']))throw new DomainException('Escritura no confirmada.');
   foreach($out['replies'] as $reply)if(($reply['replaceAllText']['occurrencesChanged']??null)!==1)throw new DomainException('Sustitución no confirmada.');
   $r['preparation_job']['done'][$kind]=['id'=>$docId,'at'=>time()];
   unset($r['preparation_job']['attempt']);
   if($kind==='report'){$r['preparation_job']['completed_at']=time();$r['preparation_job']['status']='preliminar';return 'complete';}
   return 'private_created';
  }
  throw new DomainException('Reserva no encontrada.');
 });
}
function tmiPreparationWorkerSelfTest():int{
 $p=['reference'=>'TMI-'.str_repeat('a',24),'folder'=>'fixture-folder-123','private'=>['id'=>'fixture-private-123'],'report'=>['id'=>'fixture-report-123']];
 $m=['id'=>$p['report']['id'],'mimeType'=>'application/vnd.google-apps.document','trashed'=>false,'shared'=>false,'parents'=>[$p['folder']],'appProperties'=>['tmi_ref'=>$p['reference'],'tmi_slot'=>'03'],'capabilities'=>['canEdit'=>true]];
 tmiPreparationTarget($p,'report',$m);$n=1;
 foreach([['shared'=>true],['parents'=>['wrong-folder']],['appProperties'=>['tmi_ref'=>$p['reference'],'tmi_slot'=>'02']],['trashed'=>true],['capabilities'=>['canEdit'=>false]]] as $bad){
  try{tmiPreparationTarget($p,'report',array_replace($m,$bad));throw new LogicException('Invalid target accepted');}catch(DomainException $e){$n++;}
 }
 return $n;
}
