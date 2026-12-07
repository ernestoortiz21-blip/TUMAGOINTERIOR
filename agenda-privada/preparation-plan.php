<?php
declare(strict_types=1);
// Pure preparation plan. No network calls, storage or delivery.
if(!defined('DIR_PRIVATE')||!function_exists('tmiSpiritualPreliminary')){http_response_code(404);exit;}
require_once __DIR__.'/document-cases.php';
function tmiPreparationPlan(array $r,array $authorization,string $study):array{
 $key=tmiDriveExpedientKey($r);
 if(!tmiDocumentCaseChannel($r)||($r['pilot_one_euro']??false)||($r['service']??null)!=='registros'||isset($r['cancellation_in_progress'])||isset($r['reschedule_in_progress']))throw new DomainException('Reserva de registros no apta.');
 if(($authorization['reference']??null)!==$r['id']||($authorization['preparation']??null)!==true||($authorization['withdrawn']??null)!==false||!is_string($authorization['evidence_ref']??null)||!preg_match('/^[A-Za-z0-9_-]{8,160}$/D',$authorization['evidence_ref']))throw new DomainException('Autorización de preparación pendiente.');
 $job=$r['drive_job']??[];
 if(!isset($job['completed_at'])||isset($job['attempt']))throw new DomainException('Expediente no confirmado.');
 $folder=tmiDriveId($job['folder']??'');$a=tmiDriveId($job['documents']['02']??'');$b=tmiDriveId($job['documents']['03']??'');
 if(count(array_unique([$folder,$a,$b]))!==3)throw new DomainException('Documentos no independientes.');
 $name=$r['consultant']['name']??null;$birth=$r['consultant']['birth']??null;
 if(!is_string($name)||!is_string($birth))throw new DomainException('Datos de nacimiento pendientes.');
 $p=tmiSpiritualPreliminary($name,$birth,$study);$p['consultant_report']['reference']=$r['id'];
 return ['reference'=>$key,'folder'=>$folder,'private'=>['id'=>$a,'payload'=>$p['private_calculations']],'report'=>['id'=>$b,'payload'=>$p['consultant_report']],'status'=>'preliminar'];
}
function tmiPreparationSelfTest():int{
 $r=['id'=>str_repeat('a',24),'environment'=>'live','status'=>'paid','capture'=>'CAPTURE1234','checkout_channel'=>'commercial','service'=>'registros','consultant'=>['name'=>'Alma Ejemplo Luz','birth'=>'1992-03-15','email'=>'hidden@example.invalid'],'drive_job'=>['completed_at'=>1,'folder'=>'folder-fixture-123','documents'=>['02'=>'private-fixture-123','03'=>'report-fixture-123']]];
 $auth=['reference'=>$r['id'],'preparation'=>true,'withdrawn'=>false,'evidence_ref'=>'FIXTURE-001'];$n=0;
 $check=function(bool $v)use(&$n){if(!$v)throw new LogicException('Preparation test failed');$n++;};
 $reject=function(callable $fn)use(&$n){try{$fn();}catch(DomainException $e){$n++;return;}throw new LogicException('Invalid preparation accepted');};
 $p=tmiPreparationPlan($r,$auth,'2026-12-04');
 $check(count($p['report']['payload']['sections'])===10);
 $check(!isset($p['report']['payload']['private_calculations'])&&!str_contains(json_encode($p['report']),'hidden@example.invalid'));
 $check($p['private']['payload']['total']??$p['private']['payload']['name']['total']===54);
 $bad=$auth;$bad['withdrawn']=true;$reject(fn()=>tmiPreparationPlan($r,$bad,'2026-12-04'));
 $bad=$auth;$bad['preparation']=false;$reject(fn()=>tmiPreparationPlan($r,$bad,'2026-12-04'));
 $bad=$r;$bad['service']='tarot';$reject(fn()=>tmiPreparationPlan($bad,$auth,'2026-12-04'));
 $bad=$r;$bad['drive_job']['documents']['03']=$bad['drive_job']['documents']['02'];$reject(fn()=>tmiPreparationPlan($bad,$auth,'2026-12-04'));
 return $n;
}
