<?php
declare(strict_types=1);
// Delivery is independent of commercial booking; explicit private configuration and human approval remain mandatory.
if(!defined('DIR_PRIVATE')||!function_exists('tmiReportTransportClaim')){http_response_code(404);exit;}
function tmiReportQueueConfig():bool{
 if(PHP_SAPI!=='cli'||!defined('TMI_REPORT_TRANSPORT_RELEASE')||TMI_REPORT_TRANSPORT_RELEASE!==true)return false;
 $file=DIR_PRIVATE.'/report-delivery-enabled.json';
 if(is_link($file)||!tmiPreviewPrivateMode(DIR_PRIVATE,0700)||!tmiPreviewPrivateMode($file,0600))return false;
 $raw=file_get_contents($file,false,null,0,4097);
 return is_string($raw)&&strlen($raw)<=4096&&(json_decode($raw,true,8,JSON_THROW_ON_ERROR)['enabled']??false)===true;
}
function tmiReportQueueEligible(array $r):bool{
 return tmiConsentAllows($r,['delivery'])&&tmiReportReviewEligible($r)&&($r['report_review']['state']??null)==='pdf_ready'&&($r['report_review']['delivery']['state']??null)==='prepared_blocked';
}
function tmiReportQueueRevision(array $r,string $token):string{
 $id=tmiDriveId($r['drive_job']['documents']['03']??'');
 $m=tmiDriveRequest($token,'GET','/files/'.rawurlencode($id).'?'.http_build_query(['fields'=>'id,mimeType,trashed,shared,driveId,parents,appProperties']));
 $rev=tmiReviewAdminTarget($r,$m,tmiDocsRequest($token,$id));
 if(!tmiReviewSynced($r,tmiReportReviewRevision($rev)))throw new DomainException('Sincronizacion no vigente.');
 foreach(['04','06'] as $slot){
  $doc=tmiDriveId($r['drive_job']['documents'][$slot]??'');
  $meta=tmiDriveRequest($token,'GET','/files/'.rawurlencode($doc).'?'.http_build_query(['fields'=>'id,mimeType,trashed,shared,driveId,parents,appProperties']));
  if(tmiSyncTarget($r,$slot,$meta,tmiDocsRequest($token,$doc))!==($r['report_sync']['documents'][$slot]??null))throw new DomainException('Documentos de sesion modificados.');
 }
 if(($r['report_review']['delivery']['consent_ref']??null)!==($r['preparation_authorization']['evidence_ref']??null))throw new DomainException('Evidencia de entrega no coincide.');
 return $rev;
}
function tmiReportQueueRun():array{
 if(!tmiReportQueueConfig())return ['status'=>'blocked'];
 $cfg=tmiConfirmationSmtpConfig();
 if(($cfg['report_delivery_enabled']??false)!==true)return ['status'=>'blocked'];
 $r=tmiLiveLedgerStore(function(array &$rows){foreach($rows as $r)if(tmiReportQueueEligible($r))return $r;return null;});
 if($r===null)return ['status'=>'empty'];
 $id=$r['id'];$token=tmiDriveAccess();
 $revision=tmiReportQueueRevision($r,$token);
 $claim=tmiLiveLedgerStore(function(array &$rows)use($r,$id,$revision){
 foreach($rows as &$fresh)if($fresh['id']===$id){
  if($fresh!==$r||!tmiReportQueueEligible($fresh))throw new DomainException('Expediente cambiado.');
  $bytes=tmiReportPdfReadBytes($id,$fresh['report_review']['delivery']['pdf_sha256']);
  $c=tmiReportTransportClaim($fresh,$revision,$bytes,time());
  $fresh['report_review']['delivery']=$c['record'];return $c['record'];
 }throw new DomainException('Reserva no encontrada.');
 });
 // Claim is durable before transport. Any interruption leaves attempted, never retry.
 return tmiLiveLedgerStore(function(array &$rows)use($r,$id,$claim,$token){
 foreach($rows as &$fresh)if($fresh['id']===$id){
  $expected=$r;$expected['report_review']['delivery']=$claim;
  if($fresh!==$expected||!tmiReportQueueConfig())throw new DomainException('Expediente cambiado o envio desactivado.');
  $accepted=false;
  try{
   $rev=tmiReportQueueRevision($fresh,$token);
   $bytes=tmiReportPdfReadBytes($id,$claim['pdf_sha256']);
   $checked=tmiReportTransportClaim($r,$rev,$bytes,$claim['attempted_at']);
   if($checked['record']!==$claim)throw new DomainException('Intento no coincide.');
   $cfg=tmiConfirmationSmtpConfig();
   if(!tmiReportQueueConfig()||($cfg['report_delivery_enabled']??false)!==true)throw new DomainException('Entrega documental desactivada.');
   $accepted=tmiReportTransportSmtp($cfg,$checked['payload']);
  }catch(Throwable $e){}
  $fresh['report_review']['delivery']=tmiReportTransportFinish($claim,$claim['message_key'],$accepted,time());
  if($accepted)$fresh['report_review']['state']='delivered';
  return ['status'=>$accepted?'smtp_accepted':'uncertain'];
 }throw new DomainException('Reserva no encontrada.');
 });
}
function tmiReportQueueSelfTest():int{
 $r=['id'=>str_repeat('a',24),'environment'=>'live','status'=>'paid','checkout_channel'=>'commercial','service'=>'registros','appointment_status'=>'completed','drive_job'=>['completed_at'=>1],'preparation_authorization'=>['reference'=>str_repeat('a',24),'preparation'=>true,'transcription'=>true,'ai_processing'=>true,'sensitive_data'=>true,'delivery'=>true,'withdrawn'=>false,'evidence_ref'=>'FIXTURE-001'],'report_review'=>['state'=>'pdf_ready','delivery'=>['state'=>'prepared_blocked']]];
 $n=0;$ok=function(bool $v)use(&$n){if(!$v)throw new LogicException('Queue test');$n++;};
 $ok(tmiReportQueueConfig()===false);$ok(tmiReportQueueRun()===['status'=>'blocked']);$ok(tmiReportQueueEligible($r));
 foreach(['attempted','uncertain','smtp_accepted'] as $s){$bad=$r;$bad['report_review']['delivery']['state']=$s;$ok(!tmiReportQueueEligible($bad));}
 $bad=$r;$bad['preparation_authorization']['withdrawn']=true;$ok(!tmiReportQueueEligible($bad));
 $bad=$r;$bad['report_review']['state']='delivered';$ok(!tmiReportQueueEligible($bad));
 return $n;
}
