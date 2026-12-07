<?php
declare(strict_types=1);
// Isolated transport, deliberately not wired to any HTTP action or cron.
if(!defined('DIR_PRIVATE')||!function_exists('tmiReportDeliveryMime')){http_response_code(404);exit;}
function tmiReportTransportPermit():void{
 if(PHP_SAPI!=='cli'||!defined('TMI_REPORT_TRANSPORT_RELEASE')||TMI_REPORT_TRANSPORT_RELEASE!==true)throw new DomainException('Envio documental bloqueado.');
}
function tmiReportTransportClaim(array $r,string $revision,string $bytes,int $now):array{
 $d=$r['report_review']['delivery']??[];
 if(($d['state']??null)!=='prepared_blocked'||$now<=0)throw new DomainException('Entrega no preparada o ya intentada.');
 $expected=tmiReportDeliveryPlan($r,$revision,$d['pdf_sha256']??'', $bytes,$r['consultant']['email']??'',$d['consent_ref']??'',true,$d['prepared_at']??0);
 if($expected!==$d)throw new DomainException('Preparacion modificada.');
 $payload=tmiReportDeliveryMime($r,$d,$bytes,$now);
 $d['state']='attempted';$d['attempted_at']=$now;
 return ['record'=>$d,'payload'=>$payload];
}
function tmiReportTransportFinish(array $d,string $key,bool $accepted,int $now):array{
 if(($d['state']??null)!=='attempted'||!preg_match('/^[a-f0-9]{64}$/D',$key)||($d['message_key']??null)!==$key||!is_int($d['attempted_at']??null)||$now<$d['attempted_at'])throw new DomainException('Resultado de entrega no conciliable.');
 $d['state']=$accepted?'smtp_accepted':'uncertain';$d['finished_at']=$now;
 return $d;
}
// The copy is SMTP-envelope only; never expose an administrator's address in MIME headers.
function tmiReportTransportRecipients(string $recipient,array $cfg):array{
 $valid=static fn(string $address):bool=>strlen($address)<=254&&filter_var($address,FILTER_VALIDATE_EMAIL)!==false&&!preg_match('/[\r\n\x00<>]/',$address);
 if(!$valid($recipient))throw new DomainException('Destinatario documental no valido.');
 $bcc='ernestoortiz21@gmail.com';
 if(!is_string($bcc)||!$valid($bcc))throw new DomainException('Copia documental no valida.');
 return strcasecmp($recipient,$bcc)===0?['<'.$recipient.'>']:['<'.$recipient.'>','<'.$bcc.'>'];
}
function tmiReportTransportSmtp(array $cfg,array $payload):bool{
 tmiReportTransportPermit();
 if(($cfg['report_delivery_enabled']??false)!==true||($cfg['username']??null)!=='tumagointerior@tumagointerior.es'||!is_string($cfg['password']??null)||$cfg['password']==='')throw new DomainException('SMTP documental desactivado.');
 $recipient=$payload['recipient']??'';$body=$payload['body']??'';
 if(!is_string($recipient)||!filter_var($recipient,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n\x00<>]/',$recipient)||!is_string($body)||$body===''||strlen($body)>15000000)throw new DomainException('Mensaje no valido.');
 $envelope=tmiReportTransportRecipients($recipient,$cfg);
 $sender='tumagointerior@tumagointerior.es';$offset=0;
 $ch=curl_init('smtps://smtp.hostinger.com:465');if(!$ch)return false;
 try{
 if(!curl_setopt_array($ch,[CURLOPT_USERNAME=>$sender,CURLOPT_PASSWORD=>$cfg['password'],CURLOPT_MAIL_FROM=>'<'.$sender.'>',CURLOPT_MAIL_RCPT=>$envelope,CURLOPT_UPLOAD=>true,CURLOPT_READFUNCTION=>function($ch,$fd,$length)use($body,&$offset){$part=substr($body,$offset,$length);$offset+=strlen($part);return $part;},CURLOPT_INFILESIZE=>strlen($body),CURLOPT_RETURNTRANSFER=>true,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>40,CURLOPT_FOLLOWLOCATION=>false]))return false;
 $result=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
 return $result!==false&&$status>=200&&$status<300;
 }finally{curl_close($ch);}
}
function tmiReportTransportSelfTest():int{
 $r=['id'=>str_repeat('a',24),'environment'=>'live','status'=>'paid','checkout_channel'=>'commercial','service'=>'registros','appointment_status'=>'completed','consultant'=>['email'=>'synthetic@tumagointerior.es'],'drive_job'=>['completed_at'=>1,'documents'=>['03'=>'report-fixture-123']]];
 $r['preparation_authorization']=['reference'=>$r['id'],'preparation'=>true,'transcription'=>true,'ai_processing'=>true,'sensitive_data'=>true,'delivery'=>true,'withdrawn'=>false,'evidence_ref'=>'FIXTURE-001'];
 $rev='revision-fixture-1';$bytes="%PDF-1.4\nfixture\n%%EOF\n";$hash=tmiReportPdfHash($bytes);$rh=tmiReportReviewRevision($rev);
 $r['report_review']=['state'=>'pdf_ready','document'=>'report-fixture-123','revision_hash'=>$rh,'pdf_sha256'=>$hash,'pdf_export'=>['revision_hash'=>$rh,'pdf_sha256'=>$hash,'size'=>strlen($bytes)]];
 $r['report_review']['brand_approval']=tmiDocumentBrandAttestation($hash,true,1);
 $r['report_review']['delivery']=tmiReportDeliveryPlan($r,$rev,$hash,$bytes,$r['consultant']['email'],'FIXTURE-DELIVERY',true,1);
 $n=0;$ok=function(bool $v)use(&$n){if(!$v)throw new LogicException('Transport test');$n++;};
 $reject=function(callable $f)use(&$n){try{$f();}catch(DomainException $e){$n++;return;}throw new LogicException('Unsafe transport accepted');};
 $reject(fn()=>tmiReportTransportPermit());
 $reject(fn()=>tmiReportTransportSmtp(['report_delivery_enabled'=>true],[]));
 $claim=tmiReportTransportClaim($r,$rev,$bytes,2);$d=$claim['record'];$key=$d['message_key'];
 $ok($d['state']==='attempted'&&$claim['payload']['recipient']===$r['consultant']['email']);
 $ok(tmiReportTransportFinish($d,$key,true,3)['state']==='smtp_accepted');
 $ok(tmiReportTransportFinish($d,$key,false,3)['state']==='uncertain');
 $reject(fn()=>tmiReportTransportFinish($d,str_repeat('b',64),true,3));
 $reject(fn()=>tmiReportTransportFinish($d,$key,true,1));
 foreach(['attempted','smtp_accepted','uncertain'] as $state){$bad=$r;$bad['report_review']['delivery']['state']=$state;$reject(fn()=>tmiReportTransportClaim($bad,$rev,$bytes,4));}
 $reject(fn()=>tmiReportTransportClaim($r,'revision-fixture-2',$bytes,2));
 $bad=$r;$bad['preparation_authorization']['withdrawn']=true;$reject(fn()=>tmiReportTransportClaim($bad,$rev,$bytes,2));
 $bad=$r;$bad['consultant']['email']='other@tumagointerior.es';$reject(fn()=>tmiReportTransportClaim($bad,$rev,$bytes,2));
 $copy='ernestoortiz21@gmail.com';$main='recipient@example.test';
 $ok(tmiReportTransportRecipients($main,[])===['<'.$main.'>','<'.$copy.'>']);
 $ok(tmiReportTransportRecipients($main,['report_delivery_bcc'=>$copy])===['<'.$main.'>','<'.$copy.'>']);
 $ok(tmiReportTransportRecipients(strtoupper($copy),['report_delivery_bcc'=>$copy])===['<'.strtoupper($copy).'>']);
 $ok(!str_contains($claim['payload']['body'],$copy)&&!preg_match('/^Bcc:/mi',$claim['payload']['body']));
 foreach(["a@example.test\r\nCc: b@example.test",'not-an-address',['unexpected']] as $invalid)
  $ok(tmiReportTransportRecipients($main,['report_delivery_bcc'=>$invalid])===['<'.$main.'>','<'.$copy.'>']);
 return $n;
}
