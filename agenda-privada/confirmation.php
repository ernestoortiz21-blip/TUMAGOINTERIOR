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
 $date=$h(tmiPreviewLocal($r['start'],$zone,'d/m/Y H:i').' – '.tmiPreviewLocal($r['end'],$zone,'d/m/Y H:i').' ('.TMI_ZONES[$zone].')');
 $ref=$h(strtoupper(substr($r['id'],0,12)));
 $meet=is_string($r['meet']??null)&&tmiGoogleMeetValid($r['meet'])?'<p style="margin:24px 0"><a style="display:inline-block;background:#49334e;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:6px" href="'.$h($r['meet']).'">Acceder a Google Meet de prueba</a></p>':'<p>Enlace de Meet pendiente.</p>';
 return '<div style="font-family:Arial,sans-serif;color:#29232a;background:#ffffff;padding:16px"><div style="max-width:600px;margin:auto;background:#fff;border:1px solid #c4a265;border-radius:10px;overflow:hidden"><div style="padding:24px;text-align:center;background:#ffffff;color:#49334e;border-bottom:1px solid #e7d9be"><div style="font-size:12px;letter-spacing:2px;color:#80602d">TU MAGO INTERIOR</div><div style="font-family:Georgia,serif;font-size:26px;margin-top:8px">Tu encuentro está confirmado</div></div><div style="padding:26px;line-height:1.6"><p style="color:#49334e;font-size:12px;font-weight:bold">PRUEBA SANDBOX · SIN CITA REAL</p><p>Hola, '.$person.'.</p><p>Gracias por reservar este espacio de reflexión y autoconocimiento.</p><div style="background:#ffffff;border:1px solid #e7d9be;padding:16px;border-radius:7px"><strong>'.$service.'</strong><br>'.$date.'<br>Referencia: '.$ref.'<br>Pago ficticio: 1,00 EUR verificado</div>'.$meet.'<p>Reserva simulada. No se ha cobrado dinero real ni se ha invitado a ningún consultante.</p><p>Tu Mago Interior</p><hr style="border:0;border-top:1px solid #e7d9be"><p style="font-size:12px;color:#665d67">tumagointerior.es · Correo de prueba administrativo</p></div></div></div>';
}
function tmiConfirmationTestMail(array $r):void{
 if($r['kind']!=='paid'||!is_string($r['meet']??null)||!tmiGoogleMeetValid($r['meet']))throw new DomainException('Primero genera el enlace de Google Meet.');
 $id=$r['id'];
 // Mark before sending; do not retry an uncertain mail operation automatically.
 $fresh=tmiPreviewStore(function(array &$rows)use($id){
  foreach($rows as &$row)if($row['id']===$id&&$row['kind']==='paid'){
   if(!empty($row['mail_test']))throw new DomainException('Ya hay un intento de correo registrado para esta reserva.');
   if(!is_string($row['meet']??null)||!tmiGoogleMeetValid($row['meet']))throw new DomainException('Meet no disponible.');
   $row['mail_test']='attempted';$row['mail_test_at']=time();return $row;
  }throw new DomainException('Reserva no encontrada.');
 });
 $subject='=?UTF-8?B?'.base64_encode('[PRUEBA] Tu encuentro está confirmado · Tu Mago Interior').'?=';
 $headers=['From'=>'Tu Mago Interior <tumagointerior@tumagointerior.es>','Reply-To'=>'tumagointerior@tumagointerior.es','MIME-Version'=>'1.0','Content-Type'=>'text/html; charset=UTF-8','Content-Transfer-Encoding'=>'base64'];
 $zone=$_SESSION['zone']??'Europe/Madrid';
 $html=tmiConfirmationHtml($fresh,is_string($zone)?$zone:'Europe/Madrid');
 try{$accepted=mail('ernestoortiz21@gmail.com',$subject,chunk_split(base64_encode($html)),$headers);}catch(Throwable $e){$accepted=false;}
 if(!$accepted)throw new DomainException('El servidor no confirmó el envío. El intento queda registrado para revisión.');
 tmiPreviewStore(function(array &$rows)use($id){foreach($rows as &$row)if($row['id']===$id&&$row['kind']==='paid'){$row['mail_test']='accepted';return;}});
}
