<?php
declare(strict_types=1);
if(!defined('TMI_AGENDA_INTERNAL')||TMI_AGENDA_INTERNAL!==true){http_response_code(404);exit;}
function tmiPublicCommercialRoute(string $step,string $method):never{
    require_once __DIR__.'/../agenda-privada/release-policy.php';
    try{$allowed=tmiPublicReleaseAllowed(tmiReleasePolicyConfig());}catch(Throwable $e){$allowed=false;}
    if(!$allowed){http_response_code(503);echo '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Agenda no disponible</title><link rel="stylesheet" href="/reservas/agenda.css?v=5"><main class="wrap intro"><h1>Agenda todavía no disponible</h1><p>La contratación directa permanece cerrada.</p><a class="button" href="/#reservar">Calendario actual</a></main></html>';exit;}
    // No implicit production authorization. The release flag remains undefined.
    ini_set('display_errors','0');umask(0077);
    foreach(['legal-core','live-payment-contract','live-ledger','live-transport','google-calendar','live-availability','live-notifications','live-operations','live-calendar','live-checkout','live-return','commercial-checkout','commercial-session','public-availability'] as $module)require_once __DIR__.'/../agenda-privada/'.$module.'.php';
    $h=fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $get=fn(string $k)=>is_string($_GET[$k]??null)?$_GET[$k]:'';
    $post=fn(string $k)=>is_string($_POST[$k]??null)?$_POST[$k]:'';
    $redirect=function(string $to):never{header('Location: /reservas/?step='.$to,true,303);exit;};
    $error='';$body='';
    try{
        tmiCommercialPermit();tmiCommercialSessionStart();
        $legal=tmiLiveLegalConfig();
        if(($legal['approved']??false)!==true||!defined('TMI_LIVE_LEGAL_VERSION')||TMI_LIVE_LEGAL_VERSION!==$legal['terms_version'])throw new DomainException('Condiciones comerciales pendientes.');
        if($method==='POST'){
            if(($_SERVER['HTTP_ORIGIN']??'')!=='https://tumagointerior.es')throw new DomainException('Origen no válido.');
            tmiCommercialCsrf($_SESSION,$post('csrf'));
            if($step==='checkout'&&$post('action')==='begin'){
                $id=tmiCommercialSessionReference($_SESSION,time());
                $country=null;foreach(tmiLiveCountries() as $c)if($c['code']===$post('country_code')){$country=$c;break;}
                if(!$country)throw new DomainException('País no válido.');
                $data=['name'=>$post('name'),'birth'=>$post('birth'),'email'=>$post('email'),'phone'=>$country['prefix'].' '.$post('phone'),'country'=>$country['name'],'zone'=>$post('zone'),'service'=>$post('service'),'start'=>$post('start'),'terms'=>$post('terms'),'early_service'=>$post('early_service')];
                $r=tmiCommercialBegin($data,$id,$post('contract_hash'));
                tmiCommercialSessionBind($_SESSION,$r,time());$redirect('payment');
            }
            if($step==='return'&&$post('action')==='capture'){
                $token=$post('token');tmiCommercialReceipt($_SESSION,$token,time());
                tmiLiveReturnExecute($_SESSION['binding'],$token);$redirect('return');
            }
            throw new DomainException('Operación no válida.');
        }
        if($step==='checkout'){
            $service=$get('service');$date=$get('date');$zone=$get('zone');$start=$get('slot');
            if(!isset(SERVICES[$service],TMI_ZONES[$zone])||!preg_match('/^[0-9]{9,10}$/D',$start))throw new DomainException('Selecciona un horario.');
            $slots=tmiPublicAvailableSlots($service,$date);
            if(!in_array(['start'=>(int)$start,'end'=>(int)$start+SERVICES[$service][1]*60],$slots,true))throw new DomainException('Horario no disponible.');
            $contract=tmiLiveContractSnapshot($legal);$hash=hash('sha256',$contract);
            $body='<h1>Completa tus datos</h1><p>'.$h(SERVICES[$service][0]).' · '.$h(tmiPreviewLocal((int)$start,$zone,'d/m/Y H:i')).' · '.number_format(TMI_SERVICE_PRICES_CENTS[$service]/100,2,',','.').' €</p><form class="demo-fields" method="post" action="/reservas/?step=checkout"><fieldset>';
            foreach(['csrf'=>$_SESSION['csrf'],'action'=>'begin','service'=>$service,'zone'=>$zone,'start'=>$start,'contract_hash'=>$hash] as $k=>$v)$body.='<input type="hidden" name="'.$h($k).'" value="'.$h($v).'">';
            $body.='<label>Nombre completo<input name="name" required maxlength="160" autocomplete="name"></label><small>Incluye todos tus nombres y apellidos sin abreviaturas.</small><label>Fecha de nacimiento<input name="birth" type="date" required></label><label>País<select name="country_code" id="demo-country" required>';
            foreach(tmiLiveCountries() as $c)$body.='<option value="'.$h($c['code']).'" data-prefix="'.$h($c['prefix']).'"'.($c['code']==='ES'?' selected':'').'>'.$h($c['name']).' ('.$h($c['prefix']).')</option>';
            $body.='</select></label><label>WhatsApp (sin prefijo)<input name="phone" type="tel" required maxlength="24" autocomplete="tel-national"></label><label>Correo electrónico<input name="email" type="email" required maxlength="254" autocomplete="email"></label><details><summary>Condiciones de contratación y privacidad</summary><p class="contract-text">'.$h($contract).'</p></details><label class="tick"><input name="terms" type="checkbox" value="1" required> Acepto las condiciones de contratación y he leído la información de privacidad.</label>';
            if((int)$start-time()<14*86400)$body.='<label class="tick"><input name="early_service" type="checkbox" value="1" required> Solicito expresamente el inicio anticipado del servicio y reconozco la pérdida del derecho de desistimiento tras su ejecución íntegra cuando proceda legalmente.</label>';
            $body.='<button class="button" type="submit">Continuar al pago</button></fieldset></form>';
        }elseif($step==='payment'){
            $b=$_SESSION['binding']??[];$token=(string)($b['order']??'');$receipt=tmiCommercialReceipt($_SESSION,$token,time());
            $r=tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFind($rows,$b['id']));
            if($receipt['state']!=='awaiting_payment'||$r['status']!=='order_created')$redirect('return');
            $cfg=tmiLiveTransportConfig();$sdk='https://www.paypal.com/sdk/js?'.http_build_query(['client-id'=>$cfg['paypal_client_id'],'currency'=>'EUR','intent'=>'capture','components'=>'buttons,funding-eligibility','enable-funding'=>'card','locale'=>'es_ES']);unset($cfg);
            header("Content-Security-Policy: default-src 'self'; script-src 'self' https://www.paypal.com https://www.paypalobjects.com; style-src 'self' 'unsafe-inline'; img-src 'self' data: https://*.paypal.com https://*.paypalobjects.com; frame-src https://*.paypal.com; connect-src 'self' https://*.paypal.com; form-action 'self' https://*.paypal.com; frame-ancestors 'none'; base-uri 'none'");
            $body='<h1>Finaliza tu reserva</h1><p>'.$h(SERVICES[$receipt['service']][0]).' · '.$h($receipt['amount']).' EUR</p><div id="commercial-pay-sdk" data-order="'.$h($token).'" data-csrf="'.$h($_SESSION['csrf']).'" data-expires="'.$r['expires'].'"><div id="commercial-wallet"></div><div id="commercial-card"></div><p id="commercial-pay-status" role="status">Cargando métodos de pago…</p></div><script src="'.$h($sdk).'" defer></script><script src="/reservas/payment.js" defer></script><a class="button outline" href="/reservas/?step=return">Consultar estado</a>';
        }elseif($step==='return'){
            $token=$get('token')?: (string)($_SESSION['binding']['order']??'');
            $r=tmiCommercialReceipt($_SESSION,$token,time());
            $titles=['confirmed'=>'Tu encuentro está confirmado','calendar_pending'=>'Pago verificado: preparando tu enlace','review'=>'Pago en revisión','expired'=>'Retención finalizada','awaiting_payment'=>'Pago todavía no confirmado','cancelled'=>'Cita cancelada'];
            $body='<h1>'.$h($titles[$r['state']]??'Estado de reserva').'</h1><p>Referencia: '.$h($r['reference']).' · '.$h(SERVICES[$r['service']][0]).' · '.$h($r['amount']).' EUR</p>';
            if($r['state']==='confirmed'&&$r['meet'])$body.='<a class="button" rel="noreferrer" href="'.$h($r['meet']).'">Acceder a Google Meet</a>';
            elseif(in_array($r['state'],['review','calendar_pending'],true))$body.='<p>No repitas el pago. Actualiza esta página para consultar el estado.</p>';
            elseif($r['state']==='awaiting_payment')$body.='<form method="post" action="/reservas/?step=return"><input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'"><input type="hidden" name="token" value="'.$h($token).'"><button class="button" name="action" value="capture">Verificar autorización de PayPal</button></form>';
            $body.='<p><a href="mailto:tumagointerior@tumagointerior.es">Contactar con Tu Mago Interior</a></p>';
        }else throw new DomainException('Ruta no disponible.');
    }catch(Throwable $e){http_response_code(409);$body='<h1>No se pudo completar la solicitud</h1><p>Consulta el estado de tu reserva antes de repetir un pago.</p><a class="button" href="/reservas/?step=return">Consultar estado</a><p><a href="mailto:tumagointerior@tumagointerior.es">Contactar</a></p>';}
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Tu reserva · Tu Mago Interior</title><link rel="stylesheet" href="/reservas/agenda.css?v=5"></head><body><main class="wrap intro"><p class="eyebrow">TU MAGO INTERIOR · RESERVAS</p>'.$body.'</main></body></html>';exit;
}
