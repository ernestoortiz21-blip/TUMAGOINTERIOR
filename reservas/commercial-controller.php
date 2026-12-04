<?php
declare(strict_types=1);
if(!defined('TMI_AGENDA_INTERNAL')||TMI_AGENDA_INTERNAL!==true){http_response_code(404);exit;}
function tmiPublicCommercialRoute(string $step,string $method):never{
    $embedded=($_GET['embed']??null)==='1';
    $embedQuery=$embedded?'&embed=1':'';
    require_once __DIR__.'/../agenda-privada/release-policy.php';
    try{$allowed=tmiPublicReleaseAllowed(tmiReleasePolicyConfig());}catch(Throwable $e){$allowed=false;}
    if(!$allowed){http_response_code(503);echo '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Agenda no disponible</title><link rel="stylesheet" href="/reservas/agenda.css?v=9"><main class="wrap intro"><h1>Agenda todavía no disponible</h1><p>La contratación directa permanece cerrada.</p><a class="button" href="/#reservar">Calendario actual</a></main></html>';exit;}
    // No implicit production authorization. The release flag remains undefined.
    // Same-origin form POSTs must retain Origin; suppress referrers to external providers.
    header('Referrer-Policy: same-origin');
    ini_set('display_errors','0');umask(0077);
    foreach(['legal-core','live-payment-contract','live-ledger','live-transport','google-calendar','live-availability','live-notifications','live-operations','live-calendar','live-checkout','live-return','commercial-checkout','commercial-session','public-availability'] as $module)require_once __DIR__.'/../agenda-privada/'.$module.'.php';
    $h=fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $get=fn(string $k)=>is_string($_GET[$k]??null)?$_GET[$k]:'';
    $post=fn(string $k)=>is_string($_POST[$k]??null)?$_POST[$k]:'';
    $redirect=function(string $to)use($embedQuery):never{header('Location: /reservas/?step='.$to.$embedQuery,true,303);exit;};
    $error='';$body='';$summary='';$draft=[];$zone='Europe/Madrid';$stage='session';
    $card=function(string $service,int $start,int $end,string $zone,string $amount)use($h):string{
        return '<aside class="summary"><img class="session-emblem" src="/assets/umbral-emblema.webp" width="64" height="64" alt=""><p class="eyebrow">TU SESIÓN</p><h2>'.$h(SERVICES[$service][0]).'</h2><div class="session-meta"><p>'.$h((string)SERVICES[$service][1]).' minutos · Google Meet</p><p>'.$h(tmiPreviewLocal($start,$zone,'d/m/Y h:i A')).' – '.$h(tmiPreviewLocal($end,$zone,'d/m/Y h:i A')).'</p><p>'.$h(TMI_ZONES[$zone]).'</p></div><div class="price"><strong>'.$h($amount).' €</strong></div></aside>';
    };
    try{
        $stage='configuration';tmiCommercialPermit();$stage='session';tmiCommercialSessionStart();$stage='legal';
        $legal=tmiLiveLegalConfig();
        if(($legal['approved']??false)!==true||!defined('TMI_LIVE_LEGAL_VERSION')||TMI_LIVE_LEGAL_VERSION!==$legal['terms_version'])throw new DomainException('Condiciones comerciales pendientes.');
        // Reattach a persisted order after a lost response, without creating or capturing anything.
        $stage='reservation_lookup';$existing=tmiCommercialSessionRow($_SESSION);
        if($existing!==null&&!empty($existing['order']))tmiCommercialRecoverBinding($_SESSION,$existing,time());
        if($method==='GET'&&$step==='checkout'&&isset($_SESSION['binding']))$redirect('return');
        if($method==='POST'){
            $stage='origin';
            $origin=$_SERVER['HTTP_ORIGIN']??'';$fetchSite=$_SERVER['HTTP_SEC_FETCH_SITE']??'';
            // Accept an omitted/opaque Origin only with browser-confirmed same-origin metadata.
            // CSRF validation below remains mandatory for every POST.
            if($origin!=='https://tumagointerior.es'&&!((($origin==='')||($origin==='null'))&&$fetchSite==='same-origin'))throw new DomainException('Origen no válido.');
            $stage='csrf';tmiCommercialCsrf($_SESSION,$post('csrf'));
            if($step==='checkout'&&$post('action')==='begin'){
                if(isset($_SESSION['binding']))$redirect('return');
                $stage='rate_limit';tmiCommercialRate('checkout');$stage='form';
                $id=tmiCommercialSessionReference($_SESSION,time());
                $country=null;foreach(tmiLiveCountries() as $c)if($c['code']===$post('country_code')){$country=$c;break;}
                if(!$country)throw new DomainException('País no válido.');
                $data=['name'=>$post('name'),'birth'=>$post('birth'),'email'=>$post('email'),'phone'=>$country['prefix'].' '.$post('phone'),'country'=>$country['name'],'zone'=>$post('zone'),'service'=>$post('service'),'start'=>$post('start'),'terms'=>$post('terms'),'early_service'=>$post('early_service')];
                try{tmiLiveFormValidate($data,time(),false);}catch(DomainException $e){
                    $draft=array_intersect_key($_POST,array_flip(['name','birth','email','phone','country_code','service','zone','start','terms','early_service']));
                    $error='Revisa los datos del formulario. Comprueba el nombre, fecha, teléfono, correo y las condiciones.';
                }
                if($error===''){
                $stage='begin_checkout';$r=tmiCommercialBegin($data,$id,$post('contract_hash'));$stage='bind_order';
                tmiCommercialSessionBind($_SESSION,$r,time());$redirect('payment');
                }
            }
            if($step==='return'&&$post('action')==='resume_order'){
                tmiCommercialRate('resume');
                if($existing===null||$existing['status']!=='held'||isset($existing['order'])||($existing['expires']??0)<=time()||!is_int($_SESSION['checkout_created_at']??null)||time()-$_SESSION['checkout_created_at']>1200)throw new DomainException('No hay retención recuperable.');
                if(($existing['contract_hash']??null)!==hash('sha256',tmiLiveContractSnapshot($legal)))throw new DomainException('Condiciones modificadas.');
                // Same reference and idempotency key, never a new independent order.
                $r=tmiLiveCreateOperation($existing['id']);
                tmiCommercialSessionBind($_SESSION,$r,time());$redirect('payment');
            }
            if($step==='return'&&$post('action')==='capture'){
                tmiCommercialRate('capture');
                $token=$post('token');tmiCommercialReceipt($_SESSION,$token,time());
                tmiLiveReturnExecute($_SESSION['binding'],$token);$redirect('return');
            }
            if($error==='')throw new DomainException('Operación no válida.');
        }
        if($step==='checkout'){
            $service=$error!==''?$post('service'):$get('service');$zone=$error!==''?$post('zone'):$get('zone');$start=$error!==''?$post('start'):$get('slot');$date=$error!==''?date('Y-m-d',(int)$start):$get('date');
            if(!isset(TMI_ZONES[$zone]))$zone='Europe/Madrid';
            if(!isset(SERVICES[$service])||!preg_match('/^[0-9]{9,10}$/D',$start))throw new DomainException('Selecciona un horario.');
            $stage='availability';$slots=tmiPublicAvailableSlots($service,$date);
            if(!in_array(['start'=>(int)$start,'end'=>(int)$start+SERVICES[$service][1]*60],$slots,true))throw new DomainException('Horario no disponible.');
            $contract=tmiLiveContractSnapshot($legal);$hash=hash('sha256',$contract);
            $summary=$card($service,(int)$start,(int)$start+SERVICES[$service][1]*60,$zone,number_format(TMI_SERVICE_PRICES_CENTS[$service]/100,2,',','.'));
            $value=fn(string $k)=>$h(is_string($draft[$k]??null)?$draft[$k]:'');
            $body='<h1>Completa tus datos</h1>'.($error!==''?'<p role="alert" class="form-error">'.$h($error).'</p>':'').'<form class="demo-fields" method="post" action="/reservas/?step=checkout'.$embedQuery.'"><fieldset>';
            foreach(['csrf'=>$_SESSION['csrf'],'action'=>'begin','service'=>$service,'zone'=>$zone,'start'=>$start,'contract_hash'=>$hash] as $k=>$v)$body.='<input type="hidden" name="'.$h($k).'" value="'.$h($v).'">';
            $body.='<label>Nombre completo<input name="name" value="'.$value('name').'" required maxlength="160" autocomplete="name"></label><small>Incluye todos tus nombres y apellidos sin abreviaturas.</small><label>Fecha de nacimiento<input name="birth" type="date" value="'.$value('birth').'" required></label><label>País<select name="country_code" id="commercial-country" required>';
            foreach(tmiLiveCountries() as $c)$body.='<option value="'.$h($c['code']).'" data-prefix="'.$h($c['prefix']).'"'.($c['code']===($draft['country_code']??'ES')?' selected':'').'>'.$h($c['name']).' ('.$h($c['prefix']).')</option>';
            $body.='</select></label><label>WhatsApp<div class="phone-field"><span id="commercial-prefix">+34</span><input name="phone" value="'.$value('phone').'" type="tel" required maxlength="24" autocomplete="tel-national"></div></label><label>Correo electrónico<input name="email" type="email" value="'.$value('email').'" required maxlength="254" autocomplete="email"></label><details><summary>Condiciones de contratación y privacidad</summary><p class="contract-text">'.$h($contract).'</p></details><label class="tick"><input name="terms" type="checkbox" value="1"'.(($draft['terms']??'')==='1'?' checked':'').' required> Acepto las condiciones de contratación y he leído la información de privacidad.</label>';
            if((int)$start-time()<14*86400)$body.='<label class="tick"><input name="early_service" type="checkbox" value="1"'.(($draft['early_service']??'')==='1'?' checked':'').' required> Solicito expresamente el inicio anticipado del servicio y reconozco la pérdida del derecho de desistimiento tras su ejecución íntegra cuando proceda legalmente.</label>';
            $body.='<button class="button" type="submit">Continuar al pago</button></fieldset></form>';
        }elseif($step==='payment'){
            $stage='payment_page';$b=$_SESSION['binding']??[];$token=(string)($b['order']??'');$receipt=tmiCommercialReceipt($_SESSION,$token,time());
            $r=tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFind($rows,$b['id']));
            if($receipt['state']!=='awaiting_payment'||$r['status']!=='order_created')$redirect('return');
            $cfg=tmiLiveTransportConfig();$sdk='https://www.paypal.com/sdk/js?'.http_build_query(['client-id'=>$cfg['paypal_client_id'],'currency'=>'EUR','intent'=>'capture','components'=>'buttons,funding-eligibility','enable-funding'=>'card','locale'=>'es_ES']);unset($cfg);
            header("Content-Security-Policy: default-src 'self'; script-src 'self' https://www.paypal.com https://www.paypalobjects.com; style-src 'self' 'unsafe-inline'; img-src 'self' data: https://*.paypal.com https://*.paypalobjects.com; frame-src https://*.paypal.com; connect-src 'self' https://*.paypal.com; form-action 'self' https://*.paypal.com; frame-ancestors ".($embedded?"'self'":"'none'")."; base-uri 'none'");
            $summary=$card($receipt['service'],$receipt['start'],$receipt['end'],$receipt['zone'],$receipt['amount']);
            $body='<h1>Finaliza tu reserva</h1><p>Elige tu método de pago. No almacenamos los datos de tu tarjeta.</p><div id="commercial-pay-sdk" data-order="'.$h($token).'" data-csrf="'.$h($_SESSION['csrf']).'" data-expires="'.$r['expires'].'"><div id="commercial-wallet"></div><div id="commercial-card"></div><p id="commercial-pay-status" role="status">Cargando métodos de pago…</p></div><script src="'.$h($sdk).'" defer></script><script src="/reservas/payment.js?v=2" defer></script><a class="button outline" href="/reservas/?step=return'.$embedQuery.'">Consultar estado</a>';
        }elseif($step==='return'){$stage='reservation_status';
            if($method==='GET'&&!isset($_SESSION['binding'])&&$existing===null){
                $body='<h1>No encontramos una reserva en esta sesión</h1><p>Este navegador no tiene una referencia de reserva recuperable. Esto no confirma si existe una reserva o un pago en otra sesión.</p><p>Si llegaste a autorizar un pago, comprueba PayPal y tu correo antes de iniciar otra reserva. Si tienes un cargo, contacta con nosotros para comprobarlo.</p><a class="button" href="mailto:tumagointerior@tumagointerior.es">Contactar para verificar mi reserva</a><p><a href="/" target="_top">Volver a la página principal</a></p>';
            }elseif(!isset($_SESSION['binding'])&&$existing!==null&&$existing['status']==='held'&&($existing['expires']??0)>time()&&!isset($existing['order'])){
                $zone=$existing['consultant']['zone']??'Europe/Madrid';if(!isset(TMI_ZONES[$zone]))$zone='Europe/Madrid';
                $summary=$card($existing['service'],$existing['start'],$existing['end'],$zone,tmiLiveExpectedAmount($existing));
                $body='<h1>Continúa tu reserva</h1><p>Tu horario sigue retenido. Recupera la misma solicitud de pago.</p><form method="post" action="/reservas/?step=return'.$embedQuery.'"><input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'"><button class="button" name="action" value="resume_order">Recuperar pago</button></form>';
            }else{
            $token=$get('token')?: (string)($_SESSION['binding']['order']??'');
            $r=tmiCommercialReceipt($_SESSION,$token,time());
            $titles=['confirmed'=>'Tu encuentro está confirmado','calendar_pending'=>'Pago verificado: preparando tu enlace','review'=>'Pago en revisión','expired'=>'Retención finalizada','awaiting_payment'=>'Pago todavía no confirmado','cancelled'=>'Cita cancelada'];
            $summary=$card($r['service'],$r['start'],$r['end'],$r['zone'],$r['amount']);
            $body='<h1>'.$h($titles[$r['state']]??'Estado de reserva').'</h1><p>Referencia: <strong>'.$h($r['reference']).'</strong></p>'.($r['mail_accepted']?'<p>Correo de confirmación aceptado por el servidor de correo.</p>':'');
            if($r['state']==='confirmed'&&$r['meet'])$body.='<a class="button" target="_blank" rel="noopener noreferrer" href="'.$h($r['meet']).'">Acceder a Google Meet</a>';
            elseif(in_array($r['state'],['review','calendar_pending'],true))$body.='<p>No repitas el pago. Actualiza esta página para consultar el estado.</p>';
            elseif($r['state']==='awaiting_payment')$body.='<form method="post" action="/reservas/?step=return'.$embedQuery.'"><input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'"><input type="hidden" name="token" value="'.$h($token).'"><button class="button" name="action" value="capture">Verificar autorización de PayPal</button></form>';
            if($r['state']==='awaiting_payment')$body.='<a class="button outline" href="/reservas/?step=payment'.$embedQuery.'">Volver a los métodos de pago</a>';
            }
            $body.='<p><a href="/reservas/?step=withdrawal" target="_top">Desistir del contrato</a> · <a href="mailto:tumagointerior@tumagointerior.es">Contactar con Tu Mago Interior</a></p>';
        }else throw new DomainException('Ruta no disponible.');
    }catch(Throwable $e){http_response_code(409);$reason=match($e->getMessage()){'Origen no válido.'=>'origin','Solicitud no válida. Actualiza la página.'=>'csrf','Horario no disponible.','Horario no válido.'=>'slot','Live response uncertain','Live response invalid','Live token invalid'=>'provider','Referencia ya utilizada. No se creará otra orden.'=>'reference','No se pudo identificar la reserva.'=>'missing_receipt','Reserva no encontrada.'=>'missing_receipt',default=>$stage};$incident=bin2hex(random_bytes(5));error_log('TMI booking incident='.$incident.' stage='.$stage.' reason='.$reason.' type='.get_class($e).' source='.basename($e->getFile()).':'.$e->getLine());$message=match($reason){'origin','csrf','session'=>'No se ha podido validar la sesión del navegador. Si has llegado desde una red social, abre la web directamente en Safari o Chrome.','slot'=>'El horario seleccionado ya no está disponible o no se ha podido validar.','provider'=>'No se ha podido confirmar la comunicación con el proveedor de pago.','rate_limit'=>'Se han realizado demasiados intentos. Espera antes de volver a intentarlo.','missing_receipt'=>'No se ha podido identificar una reserva vinculada a esta sesión. Si autorizaste un pago, contacta con nosotros antes de repetirlo.',default=>'No se ha podido continuar con la reserva.'};$body='<h1>No se pudo completar la solicitud</h1><p>'.$h($message).'</p><p>Consulta el estado de tu reserva antes de repetir un pago.</p><a class="button" href="/reservas/?step=return'.$embedQuery.'">Consultar estado</a><p class="meta">Código de incidencia: '.$h($incident).' · '.$h($reason).'</p><p><a href="mailto:tumagointerior@tumagointerior.es">Contactar</a></p>';}
    $zoneMarkup='';if($step==='checkout'&&$method==='GET'&&$error===''){$zoneMarkup='<div id="booking-zone" hidden data-zone="'.$h($zone).'"></div><select id="booking-zone-supported" hidden disabled aria-hidden="true">';foreach(TMI_ZONES as $z=>$zn)$zoneMarkup.='<option value="'.$h($z).'">'.$h($zn).'</option>';$zoneMarkup.='</select><script src="/reservas/timezone.js?v=3" defer></script>';}
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Tu reserva · Tu Mago Interior</title><link rel="stylesheet" href="/reservas/agenda.css?v=13"></head><body'.($embedded?' class="embedded-agenda"':'').'>'.$zoneMarkup.'<header><div class="wrap bar"><a class="brand" href="/"><img src="/assets/umbral-emblema.webp" width="48" height="48" alt=""><span>TU MAGO INTERIOR</span></a><a href="/">Volver a la web</a></div></header><main class="wrap commercial-main"><nav class="crumb"><span>01 / Servicio</span><span>02 / Fecha y hora</span><span class="'.($step==='checkout'?'step-current':'').'">03 / Tus datos</span><span class="'.($step==='payment'?'step-current':'').'">04 / Pago</span><span class="'.($step==='return'?'step-current':'').'">05 / Estado de reserva</span></nav>'.($summary!==''?'<section class="demo">'.$summary.'<div class="scheduler commercial-content">'.$body.'</div></section>':'<section class="scheduler commercial-content">'.$body.'</section>').'</main><script src="/reservas/commercial-form.js" defer></script></body></html>';exit;
}
