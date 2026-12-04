<?php
declare(strict_types=1);
// No release constant is defined anywhere by this controller.
// Future release requires code approval AND a separate private configuration.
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
 return tmiReviewAdminTarget($r,$m,tmiDocsRequest($token,$id));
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
 return tmiLiveLedgerStore(function(array &$rows)use($r,$id,$claim,$token,$cfg){
 foreach($rows as &$fresh)if($fresh['id']===$id){
  $expected=$r;$expected['report_review']['delivery']=$claim;
  if($fresh!==$expected||!tmiReportQueueConfig())throw new DomainException('Expediente cambiado o envio desactivado.');
  $accepted=false;
  try{
   $rev=tmiReportQueueRevision($fresh,$token);
   $bytes=tmiReportPdfReadBytes($id,$claim['pdf_sha256']);
   $checked=tmiReportTransportClaim($r,$rev,$bytes,$claim['attempted_at']);
   if($checked['record']!==$claim)throw new DomainException('Intento no coincide.');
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
