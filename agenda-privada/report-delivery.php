<?php
declare(strict_types=1);
// Report delivery preparation only. No SMTP, queue claim, or send endpoint.
if(!defined('DIR_PRIVATE')||!function_exists('tmiReportPdfReviewArtifact')){http_response_code(404);exit;}
require_once __DIR__.'/document-cases.php';
function tmiReportDeliveryPlan(array $r,string $revision,string $pdfHash,string $bytes,string $recipient,string $consentRef,bool $confirmed,int $now):array{
 $old=$r['report_review']??[];
 if(!tmiConsentAllows($r,['delivery'])||($old['state']??null)!=='pdf_ready'||!$confirmed||$now<=0||!preg_match('/^[A-Za-z0-9_-]{8,160}$/D',$consentRef))throw new DomainException('Aprobacion visual y autorizacion de entrega requeridas.');
 tmiReportPdfReviewArtifact($r,$revision,$pdfHash,$bytes);
 tmiDocumentBrandRequire($old['brand_approval']??[],$pdfHash);
 $email=$r['consultant']['email']??null;
 if(!is_string($email)||$email!==$recipient||strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n\x00<>]/',$email)||preg_match('/@(?:example\.(?:com|org|net|invalid)|[^@]*\.(?:invalid|test))$/i',$email))throw new DomainException('Destinatario autorizado no coincide.');
 $recipientHash=hash('sha256',$email);
 $key=hash('sha256',$r['id'].'|'.$old['revision_hash'].'|'.$pdfHash.'|'.$recipientHash);
 return ['state'=>'prepared_blocked','revision_hash'=>$old['revision_hash'],'pdf_sha256'=>$pdfHash,'recipient_hash'=>$recipientHash,'consent_ref'=>$consentRef,'message_key'=>$key,'prepared_at'=>$now];
}
function tmiReportDeliveryMime(array $r,array $plan,string $bytes,int $now):array{
 // Rebuild only from the verified reservation; never accept an arbitrary recipient.
 $email=$r['consultant']['email']??'';
 if(!tmiConsentAllows($r,['delivery'])||($plan['state']??null)!=='prepared_blocked'||!is_string($email)||!filter_var($email,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n\x00<>]/',$email)||($plan['recipient_hash']??null)!==hash('sha256',$email)||($plan['pdf_sha256']??null)!==tmiReportPdfHash($bytes)||($plan['revision_hash']??null)!==($r['report_review']['revision_hash']??null)||($r['report_review']['state']??null)!=='pdf_ready'||!tmiReportReviewEligible($r)||!preg_match('/^[a-f0-9]{64}$/D',$plan['message_key']??''))throw new DomainException('Borrador no vigente.');
 tmiDocumentBrandRequire($r['report_review']['brand_approval']??[],tmiReportPdfHash($bytes));
 $sender='tumagointerior@tumagointerior.es';$boundary='tmi-'.$plan['message_key'];
 $subject='Tu estudio integral del alma — Tu Mago Interior';
 $body="Hola:\r\n\r\nTe comparto tu estudio personalizado y las prácticas de integración de 21 días. Te invito a leerlo a tu ritmo y utilizarlo como espacio de reflexión personal.\r\n\r\nCon luz y acompañamiento en tu camino,\r\nTu Mago Interior";
 $headers=['Date: '.gmdate('D, d M Y H:i:s',$now).' +0000','From: Tu Mago Interior <'.$sender.'>','To: <'.$email.'>','Reply-To: '.$sender,'Subject: =?UTF-8?B?'.base64_encode($subject).'?=','Message-ID: <report-'.$plan['message_key'].'@tumagointerior.es>','MIME-Version: 1.0','Content-Type: multipart/mixed; boundary="'.$boundary.'"'];
 $mime=implode("\r\n",$headers)."\r\n\r\n--".$boundary."\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($body),76,"\r\n")."--".$boundary."\r\nContent-Type: application/pdf; name=\"Estudio-Integral-del-Diseno-del-Alma.pdf\"\r\nContent-Disposition: attachment; filename=\"Estudio-Integral-del-Diseno-del-Alma.pdf\"\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($bytes),76,"\r\n")."--".$boundary."--\r\n";
 return ['recipient'=>$email,'body'=>$mime];
}
function tmiReportDeliveryPrepare(string $id,string $expected,string $pdfHash,string $recipient,string $consentRef,bool $confirmed):void{
 tmiReviewAdminRequire();
 if(!preg_match('/^[a-f0-9]{64}$/D',$expected)||!preg_match('/^[a-f0-9]{64}$/D',$pdfHash))throw new DomainException('Version invalida.');
 $s=tmiReviewAdminRead($id);
 if(!hash_equals($s['hash'],$expected))throw new DomainException('Documento cambiado.');
 tmiDocumentCaseStore(function(array &$rows)use($id,$s,$pdfHash,$recipient,$consentRef,$confirmed){
 foreach($rows as &$r)if($r['id']===$id){
  if(($r['report_review']??[])!==$s['record']||($r['preparation_authorization']??null)!==$s['authorization'])throw new DomainException('Expediente cambiado.');
  $bytes=tmiReportPdfReadBytes($id,$pdfHash);
  if($consentRef!==($r['preparation_authorization']['evidence_ref']??null))throw new DomainException('Referencia de entrega no coincide.');
  $p=tmiReportDeliveryPlan($r,$s['revision'],$pdfHash,$bytes,$recipient,$consentRef,$confirmed,time());
  if(isset($r['report_review']['delivery']))throw new DomainException('Preparacion ya registrada; no duplicar.');
  tmiReportDeliveryMime($r,$p,$bytes,time()); // Validate assembly, then discard message bytes.
  $r['report_review']['delivery']=$p;return;
 }
 throw new DomainException('Reserva no encontrada.');
 });
}
function tmiReportDeliverySelfTest():int{
 $r=['id'=>str_repeat('a',24),'environment'=>'live','status'=>'paid','checkout_channel'=>'commercial','service'=>'registros','appointment_status'=>'completed','consultant'=>['email'=>'synthetic@tumagointerior.es'],'drive_job'=>['completed_at'=>1,'documents'=>['03'=>'report-fixture-123']]];
 $r['preparation_authorization']=['reference'=>$r['id'],'preparation'=>true,'transcription'=>true,'ai_processing'=>true,'sensitive_data'=>true,'delivery'=>true,'withdrawn'=>false,'evidence_ref'=>'FIXTURE-001'];
 $rev='revision-fixture-1';$bytes="%PDF-1.4\nfixture\n%%EOF\n";$hash=tmiReportPdfHash($bytes);$rh=tmiReportReviewRevision($rev);
 $r['report_review']=['state'=>'pdf_ready','document'=>'report-fixture-123','revision_hash'=>$rh,'pdf_sha256'=>$hash,'pdf_export'=>['revision_hash'=>$rh,'pdf_sha256'=>$hash,'size'=>strlen($bytes)]];
 $r['report_review']['brand_approval']=tmiDocumentBrandAttestation($hash,true,1);
 $mail=$r['consultant']['email'];$n=0;
 $ok=function(bool $v)use(&$n){if(!$v)throw new LogicException('Delivery test');$n++;};
 $reject=function(callable $f)use(&$n){try{$f();}catch(DomainException $e){$n++;return;}throw new LogicException('Unsafe delivery preparation');};
 $p=tmiReportDeliveryPlan($r,$rev,$hash,$bytes,$mail,'FIXTURE-DELIVERY',true,1);
 $ok($p['state']==='prepared_blocked'&&!isset($p['sent_at'])&&!str_contains(json_encode($p),$mail));
 $m=tmiReportDeliveryMime($r,$p,$bytes,1);
 $ok($m['recipient']===$mail&&str_contains($m['body'],'Content-Disposition: attachment')&&str_contains($m['body'],base64_encode($bytes)));
 $ok(tmiReportDeliveryPlan($r,$rev,$hash,$bytes,$mail,'FIXTURE-DELIVERY',true,2)['message_key']===$p['message_key']);
 $reject(fn()=>tmiReportDeliveryPlan($r,$rev,$hash,$bytes,$mail,'FIXTURE-DELIVERY',false,1));
 $reject(fn()=>tmiReportDeliveryPlan($r,$rev,$hash,$bytes,'wrong@tumagointerior.es','FIXTURE-DELIVERY',true,1));
 $reject(fn()=>tmiReportDeliveryPlan($r,$rev,$hash,$bytes,$mail,'',true,1));
 $reject(fn()=>tmiReportDeliveryPlan($r,'revision-fixture-2',$hash,$bytes,$mail,'FIXTURE-DELIVERY',true,1));
 $bad=$r;$bad['report_review']['state']='approved';$reject(fn()=>tmiReportDeliveryPlan($bad,$rev,$hash,$bytes,$mail,'FIXTURE-DELIVERY',true,1));
 $bad=$r;$bad['preparation_authorization']['withdrawn']=true;$reject(fn()=>tmiReportDeliveryPlan($bad,$rev,$hash,$bytes,$mail,'FIXTURE-DELIVERY',true,1));
 $bad=$r;$bad['consultant']['email']='fake@example.com';$reject(fn()=>tmiReportDeliveryPlan($bad,$rev,$hash,$bytes,'fake@example.com','FIXTURE-DELIVERY',true,1));
 $reject(fn()=>tmiReportDeliveryMime($r,$p,str_replace('fixture','corrupt',$bytes),1));
 $reject(fn()=>tmiReportReviewTransition($r,'deliver','report-fixture-123',$rev,[],1));
 return $n;
}
