<?php
declare(strict_types=1);
// Approved PDF export. Private storage only; no email or public download.
if(!defined('DIR_PRIVATE')||!function_exists('tmiReviewAdminTarget')){http_response_code(404);exit;}
require_once __DIR__.'/document-brand.php';
const TMI_REPORT_PDF_MAX=10485760;
require_once __DIR__.'/document-cases.php';
function tmiReportPdfHash(string $bytes):string{
 if(strlen($bytes)>TMI_REPORT_PDF_MAX||!str_starts_with($bytes,'%PDF-')||!str_ends_with(rtrim($bytes),"%%EOF"))throw new DomainException('PDF no valido o demasiado grande.');
 return hash('sha256',$bytes);
}
function tmiReportPdfFetch(string $token,string $id):string{
 if(!preg_match('/^[A-Za-z0-9._~+\/-]+$/D',$token))throw new DomainException('Token invalido.');
 $ch=curl_init('https://www.googleapis.com/drive/v3/files/'.rawurlencode(tmiDriveId($id)).'/export?mimeType=application%2Fpdf');
 if(!$ch)throw new RuntimeException('Exportacion no disponible.');
 $bytes='';
 try{
 curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Accept: application/pdf'],CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>30,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_WRITEFUNCTION=>function($ch,string $chunk)use(&$bytes){if(strlen($bytes)+strlen($chunk)>TMI_REPORT_PDF_MAX)return 0;$bytes.=$chunk;return strlen($chunk);}]);
 $ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$type=(string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE);
 if($ok===false||$status!==200||strtolower(trim(explode(';',$type)[0]))!=='application/pdf')throw new DomainException('Google no confirmo la exportacion.');
 tmiReportPdfHash($bytes);return $bytes;
 }finally{curl_close($ch);}
}
function tmiReportPdfPlan(array $r,string $before,string $after,string $bytes):array{
 if(!tmiReportReviewEligible($r)||($r['report_review']['state']??null)!=='approved'||($r['report_review']['document']??null)!==($r['drive_job']['documents']['03']??null)||$before!==$after||($r['report_review']['revision_hash']??null)!==tmiReportReviewRevision($before))throw new DomainException('Aprobacion no vigente.');
 return ['revision_hash'=>tmiReportReviewRevision($before),'pdf_sha256'=>tmiReportPdfHash($bytes),'size'=>strlen($bytes)];
}
function tmiReportPdfPath(string $id,string $hash):string{
 if(!preg_match('/^[a-f0-9]{24}$/D',$id)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||!tmiPreviewPrivateMode(DIR_PRIVATE,0700))throw new DomainException('Ruta privada invalida.');
 return DIR_PRIVATE.'/report-'.$id.'-'.$hash.'.pdf';
}
function tmiReportPdfPersist(string $id,array $p,string $bytes):void{
 $path=tmiReportPdfPath($id,$p['pdf_sha256']);
 if(is_link($path))throw new DomainException('Archivo inseguro.');
 if(file_exists($path)){if(!tmiPreviewPrivateMode($path,0600)||hash_file('sha256',$path)!==$p['pdf_sha256'])throw new DomainException('Archivo existente no confirmado.');return;}
 $tmp=tempnam(DIR_PRIVATE,'report-pdf-');if($tmp===false)throw new RuntimeException('Almacenamiento no disponible.');
 try{if(!chmod($tmp,0600)||file_put_contents($tmp,$bytes)!==strlen($bytes)||hash_file('sha256',$tmp)!==$p['pdf_sha256']||!rename($tmp,$path))throw new RuntimeException('PDF no guardado.');}finally{if(file_exists($tmp))unlink($tmp);}
}
function tmiReportPdfExportApproved(string $id,string $expected):void{
 tmiReviewAdminRequire();
 $s=tmiReviewAdminRead($id);
 if(!hash_equals($s['hash'],$expected)||($s['record']['state']??null)!=='approved'||($s['record']['revision_hash']??null)!==$s['hash'])throw new DomainException('Aprobacion no vigente.');
 $bytes=tmiReportPdfFetch(tmiDriveAccess(),$s['document']);
 $after=tmiReviewAdminRead($id);
 if($after!==$s)throw new DomainException('Documento o autorizacion cambiados durante la exportacion.');
 tmiDocumentCaseStore(function(array &$rows)use($id,$s,$after,$bytes){
 foreach($rows as &$r)if($r['id']===$id){
 if(($r['report_review']??[])!==$s['record']||($r['preparation_authorization']??null)!==$s['authorization'])throw new DomainException('Expediente cambiado.');
 $p=tmiReportPdfPlan($r,$s['revision'],$after['revision'],$bytes);
 tmiReportPdfPersist($id,$p,$bytes);
 $r['report_review']['pdf_export']=$p+['exported_at'=>time()];
 return;
 }throw new DomainException('Reserva no encontrada.');
 });
}
function tmiReportPdfSelfTest():int{
 $r=['id'=>str_repeat('a',24),'environment'=>'live','status'=>'paid','checkout_channel'=>'commercial','service'=>'registros','appointment_status'=>'completed','drive_job'=>['completed_at'=>1,'documents'=>['03'=>'report-fixture-123']]];
 $r['preparation_authorization']=['reference'=>$r['id'],'preparation'=>true,'transcription'=>true,'ai_processing'=>true,'sensitive_data'=>true,'delivery'=>true,'withdrawn'=>false,'evidence_ref'=>'FIXTURE-001'];
 $rev='revision-fixture-1';$r['report_review']=['state'=>'approved','document'=>'report-fixture-123','revision_hash'=>tmiReportReviewRevision($rev)];
 $bytes="%PDF-1.4\nfixture\n%%EOF\n";$n=0;
 $p=tmiReportPdfPlan($r,$rev,$rev,$bytes);if($p['pdf_sha256']!==hash('sha256',$bytes)||$p['size']!==strlen($bytes))throw new LogicException('PDF plan');$n++;
 $reject=function(callable $f)use(&$n){try{$f();}catch(DomainException $e){$n++;return;}throw new LogicException('Unsafe PDF accepted');};
 $reject(fn()=>tmiReportPdfPlan($r,$rev,'revision-fixture-2',$bytes));
 $reject(fn()=>tmiReportPdfPlan($r,$rev,$rev,'{"error":true}'));
 $reject(fn()=>tmiReportPdfHash('%PDF-1.4'));
 $reject(fn()=>tmiReportPdfHash(str_repeat('x',TMI_REPORT_PDF_MAX+1)));
 $bad=$r;$bad['report_review']['state']='pending_review';$reject(fn()=>tmiReportPdfPlan($bad,$rev,$rev,$bytes));
 $bad=$r;$bad['preparation_authorization']['withdrawn']=true;$reject(fn()=>tmiReportPdfPlan($bad,$rev,$rev,$bytes));
 $bad=$r;$bad['report_review']['document']='other-fixture';$reject(fn()=>tmiReportPdfPlan($bad,$rev,$rev,$bytes));
 return $n;
}

// Validate the exact stored artifact against the currently approved revision.
function tmiReportPdfReviewArtifact(array $r,string $revision,string $expectedPdf,string $bytes):array{
 $old=$r['report_review']??[];$p=$old['pdf_export']??[];
 $hash=tmiReportReviewRevision($revision);
 if(!tmiReportReviewEligible($r)||!in_array($old['state']??null,['approved','pdf_ready'],true)||($old['document']??null)!==($r['drive_job']['documents']['03']??null)||($old['revision_hash']??null)!==$hash||($p['revision_hash']??null)!==$hash||!preg_match('/^[a-f0-9]{64}$/D',$expectedPdf)||($p['pdf_sha256']??null)!==$expectedPdf||($p['size']??null)!==strlen($bytes)||!hash_equals($expectedPdf,tmiReportPdfHash($bytes)))throw new DomainException('PDF o aprobacion no vigentes.');
 if($old['state']==='pdf_ready'&&($old['pdf_sha256']??null)!==$expectedPdf)throw new DomainException('PDF revisado no coincide.');
 return $p;
}
function tmiReportPdfReadBytes(string $id,string $hash):string{
 $path=tmiReportPdfPath($id,$hash);
 if(is_link($path)||!is_file($path)||!tmiPreviewPrivateMode($path,0600))throw new DomainException('PDF privado no disponible.');
 $bytes=file_get_contents($path,false,null,0,TMI_REPORT_PDF_MAX+1);
 if(!is_string($bytes)||!hash_equals($hash,tmiReportPdfHash($bytes)))throw new DomainException('Integridad del PDF no confirmada.');
 return $bytes;
}
function tmiReportPdfReviewedAction(string $id,string $expected,string $pdfHash,bool $approve,bool $visual):string{
 tmiReviewAdminRequire();
 if(!preg_match('/^[a-f0-9]{64}$/D',$expected)||!preg_match('/^[a-f0-9]{64}$/D',$pdfHash)||($approve&&!$visual))throw new DomainException('Confirmacion de PDF requerida.');
 $s=tmiReviewAdminRead($id);
 if(!hash_equals($s['hash'],$expected))throw new DomainException('El documento ha cambiado.');
 return tmiDocumentCaseStore(function(array &$rows)use($id,$s,$pdfHash,$approve,$visual){
 foreach($rows as &$r)if($r['id']===$id){
  if(($r['report_review']??[])!==$s['record']||($r['preparation_authorization']??null)!==$s['authorization'])throw new DomainException('Expediente cambiado.');
  $bytes=tmiReportPdfReadBytes($id,$pdfHash);
  tmiReportPdfReviewArtifact($r,$s['revision'],$pdfHash,$bytes);
  if($approve){
   $r['report_review']=tmiReportReviewTransition($r,'pdf',$s['document'],$s['revision'],['visual_checked'=>$visual,'pdf_sha256'=>$pdfHash],time());
   $r['report_review']['brand_approval']=tmiDocumentBrandAttestation($pdfHash,$visual,time());
   return '';
  }
  return $bytes;
 }
 throw new DomainException('Reserva no encontrada.');
 });
}
function tmiReportPdfSendPrivate(string $bytes,bool $inline=false):never{
 tmiReportPdfHash($bytes);
 header('Content-Type: application/pdf');
 header('Content-Disposition: '.($inline?'inline':'attachment').'; filename="Estudio-Integral-del-Diseno-del-Alma.pdf"');
 header('Content-Length: '.strlen($bytes));
 header('Cache-Control: no-store, private, max-age=0');
 header('X-Content-Type-Options: nosniff');
 echo $bytes;exit;
}
function tmiReportPdfReviewSelfTest():int{
 $r=['id'=>str_repeat('a',24),'environment'=>'live','status'=>'paid','checkout_channel'=>'commercial','service'=>'registros','appointment_status'=>'completed','drive_job'=>['completed_at'=>1,'documents'=>['03'=>'report-fixture-123']]];
 $r['preparation_authorization']=['reference'=>$r['id'],'preparation'=>true,'transcription'=>true,'ai_processing'=>true,'sensitive_data'=>true,'delivery'=>true,'withdrawn'=>false,'evidence_ref'=>'FIXTURE-001'];
 $rev='revision-fixture-1';$bytes="%PDF-1.4\nfixture\n%%EOF\n";$hash=tmiReportPdfHash($bytes);
 $r['report_review']=['state'=>'approved','document'=>'report-fixture-123','revision_hash'=>tmiReportReviewRevision($rev),'pdf_export'=>['revision_hash'=>tmiReportReviewRevision($rev),'pdf_sha256'=>$hash,'size'=>strlen($bytes)]];
 $n=0;$reject=function(callable $f)use(&$n){try{$f();}catch(DomainException $e){$n++;return;}throw new LogicException('Unsafe PDF review accepted');};
 if(tmiReportPdfReviewArtifact($r,$rev,$hash,$bytes)!==$r['report_review']['pdf_export'])throw new LogicException('Artifact mismatch');$n++;
 $reject(fn()=>tmiReportPdfReviewArtifact($r,'revision-fixture-2',$hash,$bytes));
 $reject(fn()=>tmiReportPdfReviewArtifact($r,$rev,str_repeat('b',64),$bytes));
 $reject(fn()=>tmiReportPdfReviewArtifact($r,$rev,$hash,str_replace('fixture','corrupt',$bytes)));
 $bad=$r;$bad['preparation_authorization']['withdrawn']=true;$reject(fn()=>tmiReportPdfReviewArtifact($bad,$rev,$hash,$bytes));
 $bad=$r;$bad['report_review']['state']='pending_review';$reject(fn()=>tmiReportPdfReviewArtifact($bad,$rev,$hash,$bytes));
 $bad=$r;unset($bad['report_review']['pdf_export']);$reject(fn()=>tmiReportPdfReviewArtifact($bad,$rev,$hash,$bytes));
 $bad=$r;$bad['appointment_status']='cancelled';$reject(fn()=>tmiReportPdfReviewArtifact($bad,$rev,$hash,$bytes));
 $r['report_review']=tmiReportReviewTransition($r,'pdf','report-fixture-123',$rev,['visual_checked'=>true,'pdf_sha256'=>$hash],2);
 if(tmiReportReviewStatus($r)!=='report_pdf_ready'||tmiReportPdfReviewArtifact($r,$rev,$hash,$bytes)!==$r['report_review']['pdf_export'])throw new LogicException('Reviewed artifact mismatch');$n++;
 $bad=$r;$bad['report_review']['pdf_sha256']=str_repeat('b',64);$reject(fn()=>tmiReportPdfReviewArtifact($bad,$rev,$hash,$bytes));
 return $n;
}
