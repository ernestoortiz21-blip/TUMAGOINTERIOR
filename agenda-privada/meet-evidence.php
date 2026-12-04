<?php
declare(strict_types=1);
// Evidence association: no interpretation of notes, no automatic consent.
if(!defined('DIR_PRIVATE')){http_response_code(404);exit;}
function tmiMeetEvidencePlan(array $r,string $doc,array $meta,string $location,bool $confirmed,int $now):array{
 if(!tmiConsentEligible($r)||($r['appointment_status']??null)!=='completed'||!$confirmed||$now<=0||!preg_match('/^[A-Za-z0-9_-]{10,160}$/D',$doc)||!preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$location))throw new DomainException('Fuente de sesion no confirmada.');
 $folder=$r['drive_job']['folder']??null;
 if(!is_string($folder)||($meta['id']??null)!==$doc||($meta['mimeType']??null)!=='application/vnd.google-apps.document'||($meta['trashed']??null)!==false||($meta['shared']??null)!==false||isset($meta['driveId'])||($meta['parents']??null)!==[$folder]||in_array($doc,$r['drive_job']['documents']??[],true))throw new DomainException('Copia privada de notas independiente requerida.');
 return ['document'=>$doc,'location'=>$location,'verified_at'=>$now,'source'=>'meet_notes_manual'];
}
function tmiMeetEvidenceSave(string $id,string $doc,string $location,bool $confirmed):void{
 tmiReviewAdminRequire();
 $r=tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFind($rows,$id));
 $doc=tmiDriveId($doc);
 $m=tmiDriveRequest(tmiDriveAccess(),'GET','/files/'.rawurlencode($doc).'?'.http_build_query(['fields'=>'id,mimeType,trashed,shared,driveId,parents']));
 $p=tmiMeetEvidencePlan($r,$doc,$m,$location,$confirmed,time());
 tmiLiveLedgerStore(function(array &$rows)use($r,$id,$p){
 foreach($rows as &$fresh)if($fresh['id']===$id){
 if($fresh!==$r||isset($fresh['meet_evidence']))throw new DomainException('Fuente ya registrada o expediente cambiado.');
 $fresh['meet_evidence']=$p;return;
 }throw new DomainException('Reserva no encontrada.');
 });
}
function tmiMeetEvidenceSelfTest():int{
 $r=['id'=>str_repeat('a',24),'environment'=>'live','status'=>'paid','checkout_channel'=>'commercial','service'=>'registros','appointment_status'=>'completed','drive_job'=>['folder'=>'fixture-folder-123','documents'=>['03'=>'fixture-report-123']]];
 $id='fixture-notes-123';$m=['id'=>$id,'mimeType'=>'application/vnd.google-apps.document','shared'=>false,'trashed'=>false,'parents'=>['fixture-folder-123']];
 $n=0;$reject=function(callable $f)use(&$n){try{$f();}catch(DomainException $e){$n++;return;}throw new LogicException('Unsafe evidence');};
 $p=tmiMeetEvidencePlan($r,$id,$m,'inicio-consentimiento',true,1);if($p['document']!==$id)throw new LogicException('Evidence mismatch');$n++;
 $reject(fn()=>tmiMeetEvidencePlan($r,$id,$m,'inicio',false,1));
 foreach([['shared'=>true],['parents'=>['wrong-folder']],['trashed'=>true]] as $bad)$reject(fn()=>tmiMeetEvidencePlan($r,$id,array_replace($m,$bad),'inicio',true,1));
 $reject(fn()=>tmiMeetEvidencePlan(array_replace($r,['appointment_status'=>'scheduled']),$id,$m,'inicio',true,1));
 return $n;
}
