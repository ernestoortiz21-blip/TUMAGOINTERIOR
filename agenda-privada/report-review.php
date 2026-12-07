<?php
declare(strict_types=1);
// Pure review state machine. No provider calls, sending or public release.
if(!defined('DIR_PRIVATE')){http_response_code(404);exit;}
require_once __DIR__.'/document-cases.php';
function tmiReportReviewEligible(array $r):bool{
 $a=$r['preparation_authorization']??[];
 return ($r['environment']??null)==='live'&&($r['status']??null)==='paid'&&tmiDocumentCaseChannel($r)&&($r['service']??null)==='registros'&&($r['pilot_one_euro']??false)===false&&($r['appointment_status']??'scheduled')==='completed'&&!isset($r['cancellation_in_progress'])&&!isset($r['reschedule_in_progress'])&&isset($r['drive_job']['completed_at'])&&!isset($r['drive_job']['attempt'])&&!isset($r['preparation_job']['attempt'])&&($a['reference']??null)===($r['id']??null)&&tmiConsentAllows($r,['preparation','transcription','ai_processing','sensitive_data'])&&($a['withdrawn']??null)===false&&is_string($a['evidence_ref']??null)&&trim($a['evidence_ref'])!=='';
}
function tmiReportReviewRevision(string $revision):string{
 if(!preg_match('/^[A-Za-z0-9._-]{8,512}$/D',$revision))throw new DomainException('Revision invalida');
 return hash('sha256',$revision);
}
function tmiReportReviewTransition(array $r,string $action,string $document,string $revision,array $evidence,int $now):array{
 if(!tmiReportReviewEligible($r)||$now<=0||!preg_match('/^[A-Za-z0-9_-]{10,200}$/D',$document)||($r['drive_job']['documents']['03']??null)!==$document)throw new DomainException('Expediente no apto');
 $hash=tmiReportReviewRevision($revision);
 $old=$r['report_review']??[];
 $state=$old['state']??'preliminary';
 if(in_array($old['delivery']['state']??null,['attempted','uncertain','smtp_accepted'],true))throw new DomainException('Intento de entrega previo; conciliacion manual requerida.');
 if($state==='delivered')throw new DomainException('Entrega registrada; revision manual');
 if($action==='return'){
  $reason=trim($evidence['reason']??'');
  if(!in_array($state,['pending_review','approved','pdf_ready'],true)||($old['document']??null)!==$document||($old['revision_hash']??null)!==$hash||$reason===''||strlen($reason)>1200)throw new DomainException('Devolución no aplicable.');
  return ['state'=>'changes_requested','document'=>$document,'revision_hash'=>$hash,'reason'=>$reason,'returned_at'=>$now];
 }
 if($action==='submit'){
  if($state==='changes_requested'&&($old['revision_hash']??null)===$hash)throw new DomainException('Corrige y sincroniza una nueva revisión.');
  if(($evidence['session_verified']??null)!==true||($evidence['consent_verified']??null)!==true||!is_string($evidence['source_ref']??null)||!preg_match('/^[A-Za-z0-9_-]{8,160}$/D',$evidence['source_ref']))throw new DomainException('Sesion o consentimiento no verificado');
  return ['state'=>'pending_review','document'=>$document,'revision_hash'=>$hash,'source_ref'=>$evidence['source_ref'],'submitted_at'=>$now];
 }
 if(($old['document']??null)!==$document||($old['revision_hash']??null)!==$hash)throw new DomainException('Version modificada; presentar nuevamente');
 if($action==='approve'){
  if($state!=='pending_review'||($evidence['reader_confirmed']??null)!==true||($evidence['quality_checked']??null)!==true)throw new DomainException('Revision pendiente');
  $old['state']='approved';$old['approved_at']=$now;return $old;
 }
 if($action==='pdf'){
  if($state!=='approved'||($evidence['visual_checked']??null)!==true||!is_string($evidence['pdf_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$evidence['pdf_sha256']))throw new DomainException('PDF sin verificar');
  $old['state']='pdf_ready';$old['pdf_sha256']=$evidence['pdf_sha256'];$old['pdf_at']=$now;return $old;
 }
 // Real delivery deliberately disabled, even with a valid approval.
 throw new DomainException('Envios reales bloqueados');
}
function tmiReportReviewStatus(array $r):?string{
 if(!tmiReportReviewEligible($r))return null;
 $s=$r['report_review']??[];
 if(($s['document']??null)!==($r['drive_job']['documents']['03']??null)||!is_string($s['revision_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$s['revision_hash']))return null;
 return match($s['state']??null){'changes_requested'=>'report_changes_requested','pending_review'=>'report_pending_review','approved'=>'report_approved','pdf_ready'=>match($s['delivery']['state']??null){'prepared_blocked'=>'report_delivery_prepared','attempted'=>'report_delivery_attempted','uncertain'=>'report_delivery_uncertain',default=>'report_pdf_ready'},'delivered'=>'report_delivered',default=>null};
}
function tmiReportReviewSelfTest():int{
 $r=['id'=>str_repeat('a',24),'environment'=>'live','status'=>'paid','checkout_channel'=>'commercial','service'=>'registros','appointment_status'=>'completed','drive_job'=>['completed_at'=>1,'documents'=>['03'=>'report-fixture-123']]];
 $r['preparation_authorization']=['reference'=>$r['id'],'preparation'=>true,'transcription'=>true,'ai_processing'=>true,'sensitive_data'=>true,'delivery'=>true,'withdrawn'=>false,'evidence_ref'=>'FIXTURE-001'];
 $id='report-fixture-123';$rev='revision-fixture-1';$n=0;
 $ok=function(bool $v)use(&$n){if(!$v)throw new LogicException('Review assertion');$n++;};
 $reject=function(callable $f)use(&$n){try{$f();}catch(DomainException $e){$n++;return;}throw new LogicException('Unsafe review transition');};
 $submit=['session_verified'=>true,'consent_verified'=>true,'source_ref'=>'FIXTURE-SESSION'];
 $approve=['reader_confirmed'=>true,'quality_checked'=>true];
 $pdf=['visual_checked'=>true,'pdf_sha256'=>str_repeat('a',64)];
 $reject(fn()=>tmiReportReviewTransition($r,'approve',$id,$rev,$approve,2));
 $reject(fn()=>tmiReportReviewTransition($r,'submit',$id,$rev,[],2));
 $reject(fn()=>tmiReportReviewTransition($r,'submit','wrong-doc-123',$rev,$submit,2));
 $r['report_review']=tmiReportReviewTransition($r,'submit',$id,$rev,$submit,2);
 $ok(tmiReportReviewStatus($r)==='report_pending_review');
 $reject(fn()=>tmiReportReviewTransition($r,'pdf',$id,$rev,$pdf,3));
 $reject(fn()=>tmiReportReviewTransition($r,'approve',$id,'revision-fixture-2',$approve,3));
 $r['report_review']=tmiReportReviewTransition($r,'approve',$id,$rev,$approve,3);
 $ok(tmiReportReviewStatus($r)==='report_approved');
 $reject(fn()=>tmiReportReviewTransition($r,'pdf',$id,$rev,[],4));
 $r['report_review']=tmiReportReviewTransition($r,'pdf',$id,$rev,$pdf,4);
 $ok(tmiReportReviewStatus($r)==='report_pdf_ready');
 $reject(fn()=>tmiReportReviewTransition($r,'deliver',$id,$rev,[],5));
 $returned=tmiReportReviewTransition($r,'return',$id,$rev,['reason'=>'Corregir conclusión'],5);
 $ok($returned['state']==='changes_requested'&&!isset($returned['pdf_sha256'],$returned['delivery'],$returned['approved_at']));
 $back=$r;$back['report_review']=$returned;
 $reject(fn()=>tmiReportReviewTransition($back,'submit',$id,$rev,$submit,6));
 $ok(tmiReportReviewTransition($back,'submit',$id,'revision-fixture-2',$submit,6)['state']==='pending_review');
 foreach(['attempted','uncertain','smtp_accepted'] as $attempt){
  $back=$r;$back['report_review']['delivery']['state']=$attempt;
  $reject(fn()=>tmiReportReviewTransition($back,'return',$id,$rev,['reason'=>'Corregir'],6));
 }
 $new=tmiReportReviewTransition($r,'submit',$id,'revision-fixture-2',$submit,5);
 $ok($new['state']==='pending_review'&&!isset($new['approved_at'],$new['pdf_sha256']));
 $bad=$r;$bad['preparation_authorization']['withdrawn']=true;
 $reject(fn()=>tmiReportReviewTransition($bad,'submit',$id,$rev,$submit,5));
 $ok(tmiReportReviewStatus($bad)===null);
 $bad=$r;$bad['appointment_status']='cancelled';$reject(fn()=>tmiReportReviewTransition($bad,'submit',$id,$rev,$submit,5));
 $bad=$r;$bad['reschedule_in_progress']=true;$reject(fn()=>tmiReportReviewTransition($bad,'submit',$id,$rev,$submit,5));
 $bad=$r;$bad['appointment_status']='scheduled';$reject(fn()=>tmiReportReviewTransition($bad,'submit',$id,$rev,$submit,5));
 $bad=$r;$bad['pilot_one_euro']=true;$reject(fn()=>tmiReportReviewTransition($bad,'submit',$id,$rev,$submit,5));
 return $n;
}
