<?php
declare(strict_types=1);
if(!defined('DIR_PRIVATE')){http_response_code(404);exit;}
function tmiConfirmationSyncPaid(string $id):void{
 // This is a best-effort attempt after the durable payment commit, never part of the payment transaction.
 try{
  $r=tmiPreviewStore(fn(array &$rows)=>tmiPayFind($rows,$id));
  if(!$r||$r['kind']!=='paid'||(!empty($r['meet'])&&tmiGoogleMeetValid($r['meet'])))return;
  tmiGoogleSync($r);
 }catch(Throwable $e){
  try{tmiPreviewStore(function(array &$rows)use($id){foreach($rows as &$row)if($row['id']===$id&&$row['kind']==='paid'&&empty($row['meet'])){$row['google_status']='Sincronización pendiente · reintentar';return;}});}catch(Throwable $ignored){}
 }
}
function tmiConfirmationHtml(array $r,string $zone='Europe/Madrid'):string{
 if(!isset(TMI_ZONES[$zone]))$zone='Europe/Madrid';
 $h=fn(string $v)=>tmiPreviewH($v);
 $service=$h(SERVICES[$r['service']][0]??'Encuentro');
 $person=$h(TMI_DEMO_CONTACTS[$r['profile']??''][0]??'Consultante de prueba');
 $date=$h(tmiPreviewLocal($r['start'],$zone,'d/m/Y h:i A').' – '.tmiPreviewLocal($r['end'],$zone,'d/m/Y h:i A').' ('.TMI_ZONES[$zone].')');
 $ref=$h(strtoupper(substr($r['id'],0,12)));
 $meet=is_string($r['meet']??null)&&tmiGoogleMeetValid($r['meet'])?'<p style="margin:24px 0"><a style="display:inline-block;background:#c4a265;color:#141210;text-decoration:none;padding:12px 20px;border-radius:6px" href="'.$h($r['meet']).'">Acceder a Google Meet de prueba</a></p>':'<p>Enlace de Meet pendiente.</p>';
 return '<div style="font-family:Arial,sans-serif;color:#29232a;background:#ffffff;padding:16px"><div style="max-width:600px;margin:auto;background:#fff;border:1px solid #c4a265;border-radius:10px;overflow:hidden"><div style="padding:24px;text-align:center;background:#ffffff;color:#49334e;border-bottom:1px solid #e7d9be"><div style="font-size:12px;letter-spacing:2px;color:#80602d">TU MAGO INTERIOR</div><div style="font-family:Georgia,serif;font-size:26px;margin-top:8px">Tu encuentro está confirmado</div></div><div style="padding:26px;line-height:1.6"><p style="color:#49334e;font-size:12px;font-weight:bold">PRUEBA SANDBOX · SIN CITA REAL</p><p>Hola, '.$person.'.</p><p>Gracias por reservar este espacio de reflexión y autoconocimiento.</p><div style="background:#ffffff;border:1px solid #e7d9be;padding:16px;border-radius:7px"><strong>'.$service.'</strong><br>'.$date.'<br>Referencia: '.$ref.'<br>Pago ficticio: 1,00 EUR verificado</div>'.$meet.'<p>Reserva simulada. No se ha cobrado dinero real ni se ha invitado a ningún consultante.</p><p>Tu Mago Interior</p><hr style="border:0;border-top:1px solid #e7d9be"><p style="font-size:12px;color:#665d67">tumagointerior.es · Correo de prueba administrativo</p></div></div></div>';
}
// Separate private SMTP settings; never fall back to unauthenticated mail().
function tmiConfirmationSmtpConfig():array{
 $file=DIR_PRIVATE.'/smtp-agenda.json';
 if(!tmiPreviewPrivateMode($file,0600))throw new DomainException('Falta smtp-agenda.json privado con permisos 600.');
 $cfg=json_decode((string)file_get_contents($file),true,8,JSON_THROW_ON_ERROR);
 if(!is_array($cfg)||($cfg['enabled']??false)!==true||($cfg['username']??null)!=='tumagointerior@tumagointerior.es'||!is_string($cfg['password']??null)||$cfg['password']===''||preg_match('/[\r\n\x00]/',$cfg['password']))throw new DomainException('Configuración SMTP incompleta o desactivada.');
 if(!function_exists('curl_init')||!in_array('smtps',curl_version()['protocols']??[],true))throw new DomainException('El servidor PHP no admite SMTP seguro mediante cURL.');
 return $cfg;
}
// Authenticate and issue NOOP only; no message, recipient or DATA command.
function tmiConfirmationSmtpDiagnose():string{
 $cfg=tmiConfirmationSmtpConfig();$results=[];
 foreach([['smtps://smtp.hostinger.com:465',465],['smtp://smtp.hostinger.com:587',587]] as [$url,$port]){
  $ch=curl_init($url);
  if(!$ch){$results[]=$port.': inicialización fallida';continue;}
  try{
   curl_setopt_array($ch,[CURLOPT_USERNAME=>$cfg['username'],CURLOPT_PASSWORD=>$cfg['password'],CURLOPT_CUSTOMREQUEST=>'NOOP',CURLOPT_NOBODY=>true,CURLOPT_USE_SSL=>CURLUSESSL_ALL,CURLOPT_RETURNTRANSFER=>true,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>10,CURLOPT_FOLLOWLOCATION=>false]);
   $res=curl_exec($ch);$errno=curl_errno($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
   $results[]=$port.': '.(($res!==false&&$status>=200&&$status<300)?'Conexión y NOOP aceptados':'Error cURL '.$errno.' / SMTP '.$status);
  }catch(Throwable $e){$results[]=$port.': error de ejecución PHP';}finally{curl_close($ch);}
 }
 return implode(' · ',$results);
}
function tmiConfirmationSmtpSend(array $cfg,array $r,string $zone,string $type='confirm'):bool{
 $sender='tumagointerior@tumagointerior.es';$recipient='ernestoortiz21@gmail.com';
 $title=match($type){'24h'=>'Recordatorio: tu encuentro en 24 horas','1h'=>'Recordatorio: tu encuentro en una hora',default=>'Tu encuentro está confirmado'};
 $subject='=?UTF-8?B?'.base64_encode('[PRUEBA SMTP] '.$title.' · Tu Mago Interior').'?=';
 $headers=['Date: '.gmdate('D, d M Y H:i:s').' +0000','From: Tu Mago Interior <'.$sender.'>','To: <'.$recipient.'>','Reply-To: '.$sender,'Subject: '.$subject,'Message-ID: <sandbox-'.$type.'-'.$r['id'].'@tumagointerior.es>','MIME-Version: 1.0','Content-Type: text/html; charset=UTF-8','Content-Transfer-Encoding: base64'];
 $html=tmiConfirmationHtml($r,$zone);
 if($type!=='confirm')$html=str_replace(['Tu encuentro está confirmado','Gracias por reservar este espacio de reflexión y autoconocimiento.'],[$title,'Te recordamos tu próximo encuentro de prueba.'],$html);
 $payload=implode("\r\n",$headers)."\r\n\r\n".chunk_split(base64_encode($html),76,"\r\n");
 $offset=0;$ch=curl_init('smtps://smtp.hostinger.com:465');
 if(!$ch)return false;
 try{
  if(!curl_setopt_array($ch,[CURLOPT_USERNAME=>$sender,CURLOPT_PASSWORD=>$cfg['password'],CURLOPT_MAIL_FROM=>'<'.$sender.'>',CURLOPT_MAIL_RCPT=>['<'.$recipient.'>'],CURLOPT_UPLOAD=>true,CURLOPT_READFUNCTION=>function($ch,$fd,$length)use($payload,&$offset){$part=substr($payload,$offset,$length);$offset+=strlen($part);return $part;},CURLOPT_INFILESIZE=>strlen($payload),CURLOPT_RETURNTRANSFER=>true,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25,CURLOPT_FOLLOWLOCATION=>false]))return false;
  $result=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
  return $result!==false&&$status>=200&&$status<300;
 }finally{curl_close($ch);}
}
function tmiConfirmationRetryAllowed(array $r):bool{
 return ($r['id']??'')==='14acb5db734c62170f69c8e7'&&($r['smtp_test']??'')==='attempted'&&empty($r['smtp_retry_at'])&&is_int($r['smtp_test_at']??null)&&time()-$r['smtp_test_at']>=120;
}
function tmiConfirmationTestMail(array $r,bool $retry=false):void{
 if($r['kind']!=='paid'||!is_string($r['meet']??null)||!tmiGoogleMeetValid($r['meet']))throw new DomainException('Primero genera el enlace de Google Meet.');
 $cfg=tmiConfirmationSmtpConfig();$id=$r['id'];
 // Mark before transport: an uncertain delivery is not automatically repeated.
 $fresh=tmiPreviewStore(function(array &$rows)use($id,$retry){
  foreach($rows as &$row)if($row['id']===$id&&$row['kind']==='paid'){
   if(!empty($row['smtp_queue']))throw new DomainException('Esta reserva usa la cola automática de pruebas.');
   if($retry){
    if(!tmiConfirmationRetryAllowed($row))throw new DomainException('Reintento no disponible. Revisa el buzón.');
    $row['smtp_previous_attempt']=['status'=>$row['smtp_test'],'at'=>$row['smtp_test_at']];
    $row['smtp_retry_at']=time();
   }elseif(!empty($row['smtp_test']))throw new DomainException('Ya hay un intento SMTP para esta reserva. Comprueba el buzón antes de repetir.');
   if(!is_string($row['meet']??null)||!tmiGoogleMeetValid($row['meet']))throw new DomainException('Meet no disponible.');
   $row['smtp_test']='attempted';$row['smtp_test_at']=time();return $row;
  }throw new DomainException('Reserva no encontrada.');
 });
 $zone=$_SESSION['zone']??'Europe/Madrid';
 try{$accepted=tmiConfirmationSmtpSend($cfg,$fresh,is_string($zone)?$zone:'Europe/Madrid');}catch(Throwable $e){$accepted=false;}
 if(!$accepted)throw new DomainException('SMTP no confirmó el envío. El intento queda registrado; revisa el buzón y la configuración sin repetir automáticamente.');
 tmiPreviewStore(function(array &$rows)use($id){foreach($rows as &$row)if($row['id']===$id&&$row['kind']==='paid'){$row['smtp_test']='accepted';return;}});
}

/* Automatic sandbox queue: immutable recipient in transport; no old reservations imported.
   Claim persisted before SMTP. Ambiguous results require human review, never automatic resend. */
function tmiMailQueueInit(array &$row,int $now):void{
 if(isset($row['smtp_queue']))return;
 $row['smtp_queue']=[];
 foreach(['confirm'=>0,'24h'=>86400,'1h'=>3600] as $type=>$lead){
  $due=$type==='confirm'?$now:$row['start']-$lead;
  $row['smtp_queue'][$type]=['due'=>$due,'status'=>($type!=='confirm'&&$due<$now)?'skipped':'pending'];
 }
}
function tmiMailQueueRun():array{
 $cfg=tmiConfirmationSmtpConfig();
 if(($cfg['automation_sandbox']??false)!==true)throw new DomainException('Automatización Sandbox no habilitada en configuración privada.');
 $counts=['accepted'=>0,'uncertain'=>0,'skipped'=>0];
 // Retry one missing Meet synchronization per invocation, no SMTP until Meet exists.
 $sync=tmiPreviewStore(function(array &$rows){
  $now=time();
  foreach($rows as &$r)if($r['kind']==='paid'&&!empty($r['smtp_queue'])&&$r['start']>$now&&empty($r['meet'])&&($r['smtp_sync_at']??0)<=$now-300){
   $r['smtp_sync_at']=$now;return $r['id'];
  }
  return null;
 });
 if($sync!==null)tmiConfirmationSyncPaid($sync);
 for($i=0;$i<2;$i++){
  $job=tmiPreviewStore(function(array &$rows)use(&$counts){
   $now=time();
   foreach($rows as &$r){
    if($r['kind']!=='paid'||!is_array($r['smtp_queue']??null))continue;
    foreach(['confirm','24h','1h'] as $type){
     if(($r['smtp_queue'][$type]['status']??'')!=='pending')continue;
     $due=$r['smtp_queue'][$type]['due'];
     if($now>=$r['start']||($type==='24h'&&$now>=$r['start']-3600)){
      $r['smtp_queue'][$type]['status']='skipped';$counts['skipped']++;continue;
     }
     if($due>$now||!is_string($r['meet']??null)||!tmiGoogleMeetValid($r['meet']))continue;
     if($type!=='confirm'&&($r['smtp_queue']['confirm']['status']??'')!=='accepted')continue;
     $r['smtp_queue'][$type]['status']='attempted';
     $r['smtp_queue'][$type]['at']=$now;
     return ['row'=>$r,'type'=>$type];
    }
   }
   return null;
  });
  if($job===null)break;
  $r=$job['row'];$type=$job['type'];$zone=$r['zone']??'Europe/Madrid';
  try{$ok=tmiConfirmationSmtpSend($cfg,$r,is_string($zone)?$zone:'Europe/Madrid',$type);}catch(Throwable $e){$ok=false;}
  $status=$ok?'accepted':'uncertain';
  tmiPreviewStore(function(array &$rows)use($r,$type,$status){
   foreach($rows as &$row)if($row['id']===$r['id']&&($row['smtp_queue'][$type]['status']??'')==='attempted'){
    $row['smtp_queue'][$type]['status']=$status;$row['smtp_queue'][$type]['finished_at']=time();return;
   }
   throw new RuntimeException('Queue state');
  });
  $counts[$status]++;
 }
 return $counts;
}
