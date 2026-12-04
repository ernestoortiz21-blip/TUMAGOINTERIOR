<?php
declare(strict_types=1);
// Approved PDF export. Private storage only; no email or public download.
if(!defined('DIR_PRIVATE')||!function_exists('tmiReviewAdminTarget')){http_response_code(404);exit;}
const TMI_REPORT_PDF_MAX=10485760;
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
 tmiLiveLedgerStore(function(array &$rows)use($id,$s,$after,$bytes){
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
 $r['preparation_authorization']=['reference'=>$r['id'],'preparation'=>true,'withdrawn'=>false,'evidence_ref'=>'FIXTURE-001'];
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
