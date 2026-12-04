<?php
declare(strict_types=1);
// Production notification preparation only; no SMTP calls or calendar writes.
if(!defined('DIR_PRIVATE')||!function_exists('tmiLiveExpectedAmount')){http_response_code(404);exit;}
function tmiLiveNotificationPlan(array $r,int $now):array{
    tmiLiveExpectedAmount($r);
    if(($r['status']??null)!=='paid'||!is_string($r['capture']??null)||!is_int($r['start']??null)||$r['start']<=$now)throw new DomainException('Reserva pagada futura requerida.');
    $jobs=[];
    foreach(['confirm'=>0,'24h'=>86400,'1h'=>3600] as $type=>$lead){
        $due=$type==='confirm'?$now:$r['start']-$lead;
        $jobs[$type]=['due'=>$due,'status'=>$due<$now?'skipped':'pending'];
    }
    return $jobs;
}
function tmiLiveCancellationDraft(array $r):array{
    tmiLiveExpectedAmount($r);
    if(($r['status']??null)!=='paid'||($r['appointment_status']??null)!=='cancelled'||($r['calendar_status']??null)!=='cancelled_verified'||($r['pilot_one_euro']??false)===true)throw new DomainException('Cancelación comercial no verificada.');
    $c=$r['consultant']??[];$email=$c['email']??null;$name=$c['name']??null;$zone=$c['zone']??null;
    if(!is_string($email)||!filter_var($email,FILTER_VALIDATE_EMAIL)||preg_match('/[\\r\\n]/',$email)||!is_string($name)||trim($name)===''||!is_string($zone)||!isset(TMI_ZONES[$zone]))throw new DomainException('Ficha de contacto incompleta.');
    $h=fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $when=tmiPreviewLocal($r['start'],$zone,'d/m/Y h:i A').' ('.TMI_ZONES[$zone].')';
    $html='<div style="font-family:Arial,sans-serif;max-width:600px;margin:auto;border:1px solid #c4a265;padding:24px;color:#49334e"><p>TU MAGO INTERIOR</p><h2>Tu encuentro ha sido cancelado</h2><p>Hola, '.$h($name).'.</p><p>'.$h(SERVICES[$r['service']][0]).'<br>'.$h($when).'<br>Referencia: '.$h(strtoupper(substr($r['id'],0,12))).'</p><p>La cita ya no está programada. La gestión del importe abonado se revisará por separado; este mensaje no confirma una devolución. Tus derechos legales permanecen intactos.</p><p>Contacto: <a href="mailto:tumagointerior@tumagointerior.es">tumagointerior@tumagointerior.es</a></p></div>';
    return ['recipient'=>$email,'subject'=>'Tu encuentro ha sido cancelado · Tu Mago Interior','html'=>$html];
}
function tmiLiveNotificationDraft(array $r,string $type):array{
    if($type==='cancel')return tmiLiveCancellationDraft($r);
    tmiLiveExpectedAmount($r);
    if(($r['status']??null)!=='paid'||!is_string($r['capture']??null)||!in_array($type,['confirm','24h','1h'],true)||!is_string($r['meet']??null)||!tmiGoogleMeetValid($r['meet']))throw new DomainException('Pago y enlace Meet verificados requeridos.');
    $c=$r['consultant']??[];$email=$c['email']??null;$name=$c['name']??null;$zone=$c['zone']??null;
    if(!is_string($email)||!filter_var($email,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$email)||!is_string($name)||trim($name)===''||!is_string($zone)||!isset(TMI_ZONES[$zone]))throw new DomainException('Ficha de contacto incompleta.');
    $h=fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $title=match($type){'confirm'=>!empty($r['notification_revision'])?'Tu encuentro ha sido reprogramado':'Tu encuentro está confirmado','24h'=>'Recordatorio de tu encuentro en 24 horas','1h'=>'Recordatorio de tu encuentro en una hora'};
    $when=tmiPreviewLocal($r['start'],$zone,'d/m/Y h:i A').' – '.tmiPreviewLocal($r['end'],$zone,'d/m/Y h:i A').' ('.TMI_ZONES[$zone].')';
    $html='<div style="font-family:Arial,sans-serif;max-width:600px;margin:auto;border:1px solid #c4a265;padding:24px;color:#49334e"><p style="letter-spacing:2px;color:#80602d">TU MAGO INTERIOR</p><h2>'.$h($title).'</h2><p>Hola, '.$h($name).'.</p><p>'.$h(SERVICES[$r['service']][0]).'<br>'.$h($when).'<br>Referencia: '.$h(strtoupper(substr($r['id'],0,12))).'</p><p>Importe abonado: '.$h(tmiLiveExpectedAmount($r)).' EUR</p><p><a style="background:#c4a265;color:#211827;padding:12px;display:inline-block" href="'.$h($r['meet']).'">Acceder a Google Meet</a></p><p>Para reprogramar, solicita el cambio con al menos 48 horas de antelación. Las solicitudes fuera de plazo no dan derecho a reprogramación. En caso de inasistencia no se devuelve el importe, salvo cuando corresponda legalmente. Si cancelamos nosotros, puedes elegir otra fecha o solicitar la devolución íntegra. Tus derechos legales permanecen intactos.</p><p>Contacto: <a href="mailto:tumagointerior@tumagointerior.es">tumagointerior@tumagointerior.es</a></p></div>';
    if($type==='confirm'&&($r['checkout_channel']??null)==='commercial')$html.='<p><a href="https://tumagointerior.es/reservas/?step=withdrawal">Desistir del contrato</a></p>';
    if($type==='confirm'&&isset($r['contract_snapshot'])){
        $snapshot=$r['contract_snapshot'];$hash=$r['contract_hash']??null;
        if(!is_string($snapshot)||strlen($snapshot)>30000||!is_string($hash)||!hash_equals(hash('sha256',$snapshot),$hash)||!is_int($r['policy_accepted_at']??null)||!is_string($r['policy_version']??null))throw new DomainException('Registro contractual no verificable.');
        $html.='<div style="font-family:Arial,sans-serif;max-width:600px;margin:auto;padding:24px;color:#49334e"><h3>Copia de las condiciones aceptadas</h3><p>Versión: '.$h($r['policy_version']).'<br>Aceptación: '.$h(tmiPreviewLocal($r['policy_accepted_at'],'Europe/Madrid','d/m/Y h:i A')).' (Madrid)<br>Inicio anticipado solicitado: '.(!empty($r['early_service_requested'])?'Sí':'No').'</p><p style="white-space:pre-wrap">'.nl2br($h($snapshot)).'</p></div>';
    }elseif($type==='confirm'&&defined('TMI_LIVE_LEGAL_VERSION')){
        throw new DomainException('Falta la copia contractual de la reserva.');
    }
    return ['recipient'=>$email,'subject'=>$title.' · Tu Mago Interior','html'=>$html];
}
function tmiLiveNotificationSelfTest():int{
    $now=2000000000;
    $r=['id'=>str_repeat('a',24),'environment'=>'live','service'=>'tarot','price_cents'=>3000,'status'=>'paid','capture'=>'CAPTURE1234','start'=>$now+172800,'end'=>$now+178200,'meet'=>'https://meet.google.com/abc-defg-hij','consultant'=>['name'=>'Prueba <nombre>','email'=>'consultante@example.invalid','zone'=>'Europe/Madrid']];
    $n=0;$check=function(bool $v)use(&$n){if(!$v)throw new LogicException('Notification test failed');$n++;};
    $reject=function(callable $fn)use(&$n){try{$fn();}catch(DomainException $e){$n++;return;}throw new LogicException('Invalid notification accepted');};
    $r['contract_snapshot']='Condiciones simuladas';$r['contract_hash']=hash('sha256',$r['contract_snapshot']);$r['policy_version']='test';$r['policy_accepted_at']=$now;
    $p=tmiLiveNotificationPlan($r,$now);
    $check($p['confirm']['due']===$now);$check($p['24h']['due']===$r['start']-86400);$check($p['1h']['due']===$r['start']-3600);
    $check(tmiLiveNotificationPlan($r,$r['start']-1800)['24h']['status']==='skipped');
    foreach(['confirm','24h','1h'] as $type){$d=tmiLiveNotificationDraft($r,$type);$check($d['recipient']==='consultante@example.invalid'&&str_contains($d['html'],'48 horas')&&str_contains($d['html'],'&lt;nombre&gt;')&&str_contains($d['html'],$r['meet']));}
    $bad=$r;$bad['status']='capture_pending';$reject(fn()=>tmiLiveNotificationPlan($bad,$now));$reject(fn()=>tmiLiveNotificationDraft($bad,'confirm'));
    $bad=$r;$bad['meet']='https://example.com';$reject(fn()=>tmiLiveNotificationDraft($bad,'confirm'));
    $bad=$r;$bad['consultant']['email']="x@example.com\r\nBcc: other@example.com";$reject(fn()=>tmiLiveNotificationDraft($bad,'confirm'));
    $reject(fn()=>tmiLiveNotificationDraft($r,'other'));
    $contract=$r;$contract['contract_snapshot']='Condiciones de prueba <texto>';$contract['contract_hash']=hash('sha256',$contract['contract_snapshot']);$contract['policy_version']='test';$contract['policy_accepted_at']=$now;$contract['early_service_requested']=true;
    $d=tmiLiveNotificationDraft($contract,'confirm');
    $check(str_contains($d['html'],'Condiciones de prueba &lt;texto&gt;')&&str_contains($d['html'],'Inicio anticipado solicitado: Sí'));
    $check(!str_contains(tmiLiveNotificationDraft($contract,'24h')['html'],'Condiciones de prueba'));
    $contract['contract_snapshot']='alterado';$reject(fn()=>tmiLiveNotificationDraft($contract,'confirm'));
    return $n;
}
