<?php
declare(strict_types=1);
// Separate CLI queue. No payment, mail, calendar or document content mutations.
if(!defined('DIR_PRIVATE')||!function_exists('tmiExpedientWriteStep')){http_response_code(404);exit;}
require_once __DIR__.'/document-cases.php';
function tmiDriveQueueEligible(array $r,int $now):bool{
 return ($r['environment']??null)==='live'&&($r['status']??null)==='paid'&&tmiDocumentCaseChannel($r)&&($r['pilot_one_euro']??false)===false&&($r['service']??'registros')==='registros'&&($r['appointment_status']??'scheduled')==='scheduled'&&!isset($r['cancellation_in_progress'])&&!isset($r['reschedule_in_progress'])&&!isset($r['drive_job']['completed_at'])&&($r['drive_job']['next_attempt_at']??0)<=$now&&(!tmiDocumentManualPaid($r)||empty($r['manual_workflow'])&&empty($r['drive_job']['folder']));
}
function tmiDriveQueueRun():array{
 if(PHP_SAPI!=='cli'||!tmiPreviewPrivateMode(DIR_PRIVATE,0700))throw new DomainException('Cola Drive privada requerida.');
 $enable=DIR_PRIVATE.'/drive-worker-enabled.json';
 if(is_link($enable)||!tmiPreviewPrivateMode($enable,0600))return ['status'=>'blocked'];
 $raw=file_get_contents($enable,false,null,0,4097);
 if(!is_string($raw)||strlen($raw)>4096|| (json_decode($raw,true,8,JSON_THROW_ON_ERROR)['enabled']??false)!==true)return ['status'=>'blocked'];
 $lock=DIR_PRIVATE.'/drive-worker.lock';if(is_link($lock))throw new RuntimeException('Bloqueo inseguro.');
 $mask=umask(0077);try{$fp=fopen($lock,'c+b');}finally{umask($mask);}
 if(!$fp)throw new RuntimeException('Bloqueo no disponible.');
 try{
 if(!tmiPreviewPrivateMode($lock,0600))throw new RuntimeException('Bloqueo inseguro.');
 if(!flock($fp,LOCK_EX|LOCK_NB))return ['status'=>'busy'];
 $r=tmiDocumentCaseStore(function(array &$rows){
  $eligible=array_values(array_filter($rows,fn($r)=>tmiDriveQueueEligible($r,time())));
  usort($eligible,fn($a,$b)=>($a['drive_job']['next_attempt_at']??0)<=>($b['drive_job']['next_attempt_at']??0));
  return $eligible[0]??null;
 });
 if($r===null)return function_exists('tmiSyncDetectOne')?tmiSyncDetectOne():['status'=>'empty'];
 $id=$r['id'];$saved=tmiDriveResourceStore();$token=tmiDriveAccess();
 $ids=tmiDriveResourceCheck($token,$saved['resources']??[]);$parent=$ids['parent'];unset($ids['parent']);
 if(!defined('TMI_DRIVE_WORKER_APPROVED'))define('TMI_DRIVE_WORKER_APPROVED',true);
 try{
 $result=tmiExpedientWriteStep($id,$token,$parent,$ids);
 tmiDocumentCaseStore(function(array &$rows)use($id,$result){
  foreach($rows as &$row)if($row['id']===$id){
   if($result==='complete')$row['drive_job']['completed_at']=time();
   unset($row['drive_job']['next_attempt_at']);return;
  }
 });
 return ['status'=>$result];
 }catch(Throwable $e){
 tmiDocumentCaseStore(function(array &$rows)use($id){foreach($rows as &$row)if($row['id']===$id){$row['drive_job']['next_attempt_at']=time()+900;return;}});
 return ['status'=>'review_or_retry'];
 }
 }finally{flock($fp,LOCK_UN);fclose($fp);}
}
function tmiDriveQueueSelfTest():int{
 $r=['environment'=>'live','status'=>'paid','checkout_channel'=>'commercial'];$n=0;
 $check=function(bool $v)use(&$n){if(!$v)throw new LogicException('Queue eligibility');$n++;};
 $check(tmiDriveQueueEligible($r,100));
 foreach(['environment'=>'sandbox','status'=>'held','checkout_channel'=>'pilot','pilot_one_euro'=>true,'appointment_status'=>'cancelled','cancellation_in_progress'=>true,'reschedule_in_progress'=>true] as $k=>$v)$check(!tmiDriveQueueEligible(array_replace($r,[$k=>$v]),100));
 $check(!tmiDriveQueueEligible($r+['drive_job'=>['completed_at'=>99]],100));
 $check(!tmiDriveQueueEligible($r+['drive_job'=>['next_attempt_at'=>101]],100));
 return $n;
}
