<?php
declare(strict_types=1);
// Delivery is independent of commercial booking; explicit private configuration and human approval remain mandatory.
if(!defined('DIR_PRIVATE')||!function_exists('tmiReportTransportClaim')){http_response_code(404);exit;}
// All release modes require a cutoff, so previously staged mail never starts by accident.
require_once __DIR__.'/document-cases.php';
function tmiReportQueueReleasePolicy(array $data,int $now):?array{
 if(($data['enabled']??false)!==true||!is_int($data['approved_after']??null)||$data['approved_after']<1||$data['approved_after']>$now)return null;
 $mode=$data['mode']??null;
 if($mode==='approved_only')return ['mode'=>$mode,'approved_after'=>$data['approved_after']];
 if($mode!=='pilot'||!is_string($data['reference']??null)||!preg_match('/^[a-f0-9]{24}$/D',$data['reference'])
    ||!is_string($data['recipient_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$data['recipient_sha256']))return null;
 return ['mode'=>$mode,'approved_after'=>$data['approved_after'],'reference'=>$data['reference'],'recipient_sha256'=>$data['recipient_sha256']];
}
function tmiReportQueueConfig():?array{
 if(PHP_SAPI!=='cli'||!defined('TMI_REPORT_TRANSPORT_RELEASE')||TMI_REPORT_TRANSPORT_RELEASE!==true)return null;
 $file=DIR_PRIVATE.'/report-delivery-enabled.json';
 if(is_link($file)||!tmiPreviewPrivateMode(DIR_PRIVATE,0700)||!tmiPreviewPrivateMode($file,0600))return null;
 $raw=file_get_contents($file,false,null,0,4097);
 if(!is_string($raw)||strlen($raw)>4096)return null;
 $data=json_decode($raw,true,8);
 return is_array($data)?tmiReportQueueReleasePolicy($data,time()):null;
}
function tmiReportQueueMatchesRelease(array $record,array $release):bool{
 $plan=$record['report_review']['delivery']??[];
 $prepared=$plan['prepared_at']??null;
 if(!is_int($prepared)||$prepared<$release['approved_after'])return false;
 if($release['mode']==='approved_only')return true;
 return ($record['id']??null)===$release['reference']&&is_string($plan['recipient_hash']??null)
    &&hash_equals($release['recipient_sha256'],$plan['recipient_hash']);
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
 $release=tmiReportQueueConfig();
 if($release===null)return ['status'=>'blocked'];
 $cfg=tmiConfirmationSmtpConfig();
 if(($cfg['report_delivery_enabled']??false)!==true)return ['status'=>'blocked'];
 $r=tmiDocumentCaseStore(function(array &$rows)use($release){foreach($rows as $r)if(tmiReportQueueEligible($r)&&tmiReportQueueMatchesRelease($r,$release))return $r;return null;});
 if($r===null)return ['status'=>'empty'];
 $id=$r['id'];$token=tmiDriveAccess();
 $revision=tmiReportQueueRevision($r,$token);
 $claim=tmiDocumentCaseStore(function(array &$rows)use($r,$id,$revision,$release){
 foreach($rows as &$fresh)if($fresh['id']===$id){
  if($fresh!==$r||!tmiReportQueueEligible($fresh)||tmiReportQueueConfig()!==$release||!tmiReportQueueMatchesRelease($fresh,$release))throw new DomainException('Expediente cambiado.');
  $bytes=tmiReportPdfReadBytes($id,$fresh['report_review']['delivery']['pdf_sha256']);
  $c=tmiReportTransportClaim($fresh,$revision,$bytes,time());
  $fresh['report_review']['delivery']=$c['record'];return $c['record'];
 }throw new DomainException('Reserva no encontrada.');
 });
 // Claim is durable before transport. Any interruption leaves attempted, never retry.
 return tmiDocumentCaseStore(function(array &$rows)use($r,$id,$claim,$token,$release){
 foreach($rows as &$fresh)if($fresh['id']===$id){
  $expected=$r;$expected['report_review']['delivery']=$claim;
  if($fresh!==$expected||tmiReportQueueConfig()!==$release||!tmiReportQueueMatchesRelease($fresh,$release))throw new DomainException('Expediente cambiado o envio desactivado.');
  $accepted=false;
  try{
   $rev=tmiReportQueueRevision($fresh,$token);
   $bytes=tmiReportPdfReadBytes($id,$claim['pdf_sha256']);
   $checked=tmiReportTransportClaim($r,$rev,$bytes,$claim['attempted_at']);
   if($checked['record']!==$claim)throw new DomainException('Intento no coincide.');
   $cfg=tmiConfirmationSmtpConfig();
   if(tmiReportQueueConfig()!==$release||($cfg['report_delivery_enabled']??false)!==true)throw new DomainException('Entrega documental desactivada.');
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
 $ok(tmiReportQueueConfig()===null);$ok(tmiReportQueueRun()===['status'=>'blocked']);$ok(tmiReportQueueEligible($r));
 foreach(['attempted','uncertain','smtp_accepted'] as $s){$bad=$r;$bad['report_review']['delivery']['state']=$s;$ok(!tmiReportQueueEligible($bad));}
 $bad=$r;$bad['preparation_authorization']['withdrawn']=true;$ok(!tmiReportQueueEligible($bad));
 $bad=$r;$bad['report_review']['state']='delivered';$ok(!tmiReportQueueEligible($bad));
 $baseline=['enabled'=>true,'approved_after'=>20];
 $ok(tmiReportQueueReleasePolicy(['enabled'=>true],30)===null);
 $ok(tmiReportQueueReleasePolicy($baseline+['mode'=>'pilot'],30)===null);
 $ok(tmiReportQueueReleasePolicy($baseline+['mode'=>'approved_only'],19)===null);
 $live=tmiReportQueueReleasePolicy($baseline+['mode'=>'approved_only'],30);
 $ok($live!==null&&!tmiReportQueueMatchesRelease($r,$live));
 $hash=hash('sha256','owner@example.test');
 $pilot=tmiReportQueueReleasePolicy($baseline+['mode'=>'pilot','reference'=>$r['id'],'recipient_sha256'=>$hash],30);
 $ok($pilot!==null);
 $ready=$r;$ready['report_review']['delivery']+=['prepared_at'=>20,'recipient_hash'=>$hash];
 $ok(tmiReportQueueMatchesRelease($ready,$pilot));
 $ok(tmiReportQueueMatchesRelease($ready,$live));
 $other=$ready;$other['id']=str_repeat('b',24);$ok(!tmiReportQueueMatchesRelease($other,$pilot));
 $other=$ready;$other['report_review']['delivery']['recipient_hash']=hash('sha256','wrong@example.test');$ok(!tmiReportQueueMatchesRelease($other,$pilot));
 $other=$ready;$other['report_review']['delivery']['prepared_at']=19;$ok(!tmiReportQueueMatchesRelease($other,$pilot)&&!tmiReportQueueMatchesRelease($other,$live));
 return $n;
}
