<?php
declare(strict_types=1);
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
// Only explicitly selected public booking steps may be framed by our own origin.
$embedded=($_GET['embed']??null)==='1'&&in_array($_GET['step']??'',['','checkout','payment','return'],true)&&in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','POST'],true);
header("Content-Security-Policy: default-src 'self'; style-src 'self'; img-src 'self'; form-action 'self'; frame-ancestors ".($embedded?"'self'":"'none'")."; base-uri 'none'");
if($embedded)header('X-Frame-Options: SAMEORIGIN');
$method=$_SERVER['REQUEST_METHOD']??'GET';if(!in_array($method,['GET','POST'],true)){http_response_code(405);header('Allow: GET, POST');exit;}
date_default_timezone_set('Europe/Madrid');
define('TMI_AGENDA_INTERNAL',true);
require_once __DIR__.'/../agenda-privada/booking-core.php';
require_once __DIR__.'/../agenda-privada/commercial-release.php';
try{tmiCommercialReleaseBoot();}catch(Throwable $e){http_response_code(503);exit('Agenda temporalmente no disponible.');}
require_once __DIR__.'/../agenda-privada/live-form.php';
require_once __DIR__.'/../agenda-privada/live-countries.php';
$step=is_string($_GET['step']??null)?$_GET['step']:'';
if($step==='withdrawal'){require_once __DIR__.'/withdrawal-page.php';tmiPublicWithdrawal($method);}
if($step==='entry'){
    require_once __DIR__.'/entry.php';
    tmiBookingEntry($method);
}
if(in_array($step,['preview-form','preview-payment','preview-receipt'],true)){
    require_once __DIR__.'/preview.php';
    tmiBookingVisualPreview($step,$method);
}

if(in_array($step,['checkout','payment','return'],true)){
    require_once __DIR__.'/commercial-controller.php';
    tmiPublicCommercialRoute($step,$method);
}

$descriptions=[
'tarot-15'=>['Una pregunta o situación concreta que quieras mirar con claridad.','/tarot-online/'],
 'tarot-30'=>['Explora varios aspectos de una situación personal.','/tarot-online/'],
 'tarot-45'=>['Un espacio más amplio para profundizar en lo que estás viviendo.','/tarot-online/'],
'registros'=>['Un espacio de exploración espiritual y reflexión personal.','/#servicios'],
'umbral'=>['Un encuentro para acompañar el cierre y comienzo de una etapa.','/el-umbral/']
];
$services=[];foreach(SERVICES as $k=>$v)if(tmiBookableService($k))$services[$k]=[$v[0],$v[1].' minutos',number_format(TMI_SERVICE_PRICES_CENTS[$k]/100,2,',','.'),$descriptions[$k][0],$descriptions[$k][1]];
$h=fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$service=is_string($_GET['service']??null)&&isset($services[$_GET['service']])?$_GET['service']:'';
$tarotOnly=($_GET['category']??null)==='tarot'||($_GET['service']??null)==='tarot';
if($tarotOnly&&$service==='')$services=array_intersect_key($services,array_flip(TMI_TAROT_OPTIONS));
$zone=is_string($_GET['zone']??null)?$_GET['zone']:'Europe/Madrid';
$zones=TMI_ZONES;
if(!isset($zones[$zone]))$zone='Europe/Madrid';
$madrid=new DateTimeZone('Europe/Madrid');$today=new DateTimeImmutable('today',$madrid);
$days=[];for($i=1;$i<=30;$i++){ $d=$today->modify('+'.$i.' days');if(tmiPreviewIntervals($d->format('Y-m-d'))!==[])$days[$d->format('Y-m-d')]=$d; }
$date=is_string($_GET['date']??null)&&isset($days[$_GET['date']])?$_GET['date']:array_key_first($days);
require_once __DIR__.'/../agenda-privada/release-policy.php';
$commercial=false;try{$commercial=tmiPublicReleaseAllowed(tmiReleasePolicyConfig());}catch(Throwable $e){}
$slots=[];$duration=$service!==''?SERVICES[$service][1]:90;$availabilityFailed=false;
if($commercial){
    // Production lookup fails closed; never substitute demonstration hours.
    foreach(['live-payment-contract','live-ledger','google-calendar','live-availability','public-availability'] as $module)require_once __DIR__.'/../agenda-privada/'.$module.'.php';
    if($method==='POST'){http_response_code(405);exit('Utiliza el formulario de contratación.');}
    if($service!=='')try{foreach(tmiPublicAvailableSlots($service,$date) as $sl)$slots[(string)$sl['start']]=(new DateTimeImmutable('@'.$sl['start']))->setTimezone($madrid);}catch(Throwable $e){$availabilityFailed=true;}
}else if($service!=='')foreach(tmiPreviewSlots($date,$duration) as $sl)$slots[(string)$sl['start']]=(new DateTimeImmutable('@'.$sl['start']))->setTimezone($madrid);
$selected=is_string($_GET['slot']??null)&&isset($slots[$_GET['slot']])?$_GET['slot']:'';
$url=fn(array $p)=>'/reservas/?'.http_build_query($p+($embedded&&(!isset($p['step'])||in_array($p['step'],['checkout','payment','return'],true))?['embed'=>'1']:[]));
$local=fn(DateTimeImmutable $d)=>$d->setTimezone(new DateTimeZone($zone))->format('d/m/Y h:i A');
$icon=static function(string $name):string{
    $paths=['clock'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>','video'=>'<rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3"/>','globe'=>'<circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/>','calendar'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/>'];
    return '<svg class="booking-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($paths[$name]??'').'</svg>';
};
$monthKeys=[];foreach($days as $d)$monthKeys[$d->format('Y-m')]=true;
$month=$days[$date]->format('Y-m');
if(is_string($_GET['month']??null)&&isset($monthKeys[$_GET['month']]))$month=$_GET['month'];
$monthStart=new DateTimeImmutable($month.'-01',$madrid);
$months=['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$monthLabel=ucfirst($months[(int)$monthStart->format('n')-1]).' '.$monthStart->format('Y');
$prev=$monthStart->modify('-1 month')->format('Y-m');$next=$monthStart->modify('+1 month')->format('Y-m');
$countries=tmiLiveCountries();$countryCode='ES';$demoError='';$demoResult=false;$demoPayment='';
if($method==='POST'){
    // Only the fixed synthetic contact is ever accepted. No session, ledger, or provider call.
    if($selected===''||$service===''){http_response_code(400);exit('Selección no válida.');}
    $origin=$_SERVER['HTTP_ORIGIN']??'';
    if($origin!==''&&$origin!=='https://tumagointerior.es'){http_response_code(403);exit;}
    $countryCode=is_string($_POST['country_code']??null)?$_POST['country_code']:'';
    $country=null;foreach($countries as $c)if($c['code']===$countryCode){$country=$c;break;}
    try{
        if(!$country)throw new DomainException('Selecciona un país.');
        $p=['name'=>'Nombre Apellido de prueba','birth'=>'1990-01-01','email'=>'prueba@example.invalid','phone'=>$country['prefix'].' 000 000 000','country'=>$country['name'],'zone'=>$zone,'service'=>$service,'start'=>$selected,'terms'=>is_string($_POST['terms']??null)?$_POST['terms']:'','early_service'=>is_string($_POST['early_service']??null)?$_POST['early_service']:''];
        // Server constructs synthetic fields; visitor-supplied contact details are ignored.
        $result=tmiLiveFormValidate($p,time(),true);
        $demoResult=$result['price_cents']===TMI_SERVICE_PRICES_CENTS[$service]&&$result['end']-$result['start']===$duration*60;
        $pay=is_string($_POST['demo_payment']??null)?$_POST['demo_payment']:'';
        if($demoResult&&in_array($pay,['card','paypal','review','expired'],true))$demoPayment=$pay;
    }catch(DomainException $e){$demoError=$e->getMessage();}
}
?>
<!doctype html><html lang="es"><head><link rel="icon" type="image/webp" sizes="800x800" href="/assets/tmi-emblema-original.webp"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#ffffff"><title>Reserva tu encuentro | Tu Mago Interior</title><link rel="stylesheet" href="/reservas/agenda.css?v=15"><script src="/reservas/demo-form.js?v=1" defer></script><script src="/reservas/timezone.js?v=4" defer></script><script src="/reservas/calendar-navigation.js?v=1" defer></script><script src="/reservas/demo-payment.js?v=1" defer></script></head>
<body<?=$embedded?' class="embedded-agenda"':''?>><a class="skip" href="#principal">Saltar al contenido</a><header><div class="wrap bar"><a class="brand" href="/"><img src="/assets/umbral-emblema.webp" width="48" height="48" alt=""><span>TU MAGO INTERIOR<small>REFLEXIÓN Y AUTOCONOCIMIENTO</small></span></a><a href="/"<?=$embedded?' target="_top"':''?>>Volver a la web</a></div></header>
<main id="principal" class="wrap"><section class="intro<?=$service!==''?' compact-intro':''?>"><p class="eyebrow">01 / ELIGE TU ENCUENTRO</p><h1>Un espacio para<br><em>volver a ti.</em></h1><p>Selecciona la sesión que mejor encaje contigo. Todos los encuentros se realizan de forma individual y online.</p></section>
<?php if(!$commercial):?><div class="status" role="status"><strong>Próximamente: nuestra nueva agenda.</strong><p>La contratación directa todavía no está habilitada. Puedes reservar ahora mediante el calendario habitual.</p><a class="button"<?=$embedded?' target="_top"':''?> href="/#reservar">Ir al calendario actual</a></div><?php endif;?>
<?php if($service===''):?><section class="services" aria-label="Servicios y tarifas previstas">
<?php foreach($services as $key=>$s):?><article class="service"><div class="sigil" aria-hidden="true"><span>✧</span></div><p class="eyebrow"><?=$key==='tarot-45'?'RECOMENDADA · ':''?>SESIÓN INDIVIDUAL · ONLINE</p><h2><?=$h($s[0])?></h2><p><?=$h($s[3])?></p><div class="price"><strong><?=$h($s[2])?> €</strong><span><?=$h($s[1])?> · Google Meet</span></div><a class="detail"<?=$embedded?' target="_top"':''?> href="<?=$h($s[4])?>">Más información <span aria-hidden="true">↗</span></a><a class="button outline" href="<?=$h($url(['service'=>$key]))?>"><?=$commercial?'Consultar horarios':'Ver demostración de agenda'?></a></article><?php endforeach;?>
</section><?php else:?><nav class="crumb" aria-label="Pasos de reserva"><a href="<?=$h($url([]))?>">← Cambiar servicio</a><span class="step-current">02 / Fecha y hora</span><span>03 / Tus datos</span><span>04 / Pago</span><span>05 / Confirmación</span></nav>
<section class="demo"><aside class="summary"><img class="session-emblem" src="/assets/umbral-emblema.webp" width="64" height="64" alt=""><p class="eyebrow">TU SESIÓN</p><h2><?=$h($services[$service][0])?></h2><div class="session-meta"><p><?=$icon('clock')?> <?=$h($services[$service][1])?></p><p><?=$icon('video')?> Google Meet</p><p><?=$icon('globe')?> <?=$h($zones[$zone])?></p></div><div class="price"><strong><?=$h($services[$service][2])?> €</strong></div><p class="session-desc"><?=$h($services[$service][3])?></p></aside>
<div class="scheduler"><h2>Elige fecha y hora</h2><?php if(!$commercial):?><p class="demo-note">Vista previa · sin reserva ni cobro real.</p><?php endif;?>
<div class="calendar-layout"><div class="calendar-pane"><h3><?=$icon('calendar')?> Fecha de la agenda (Madrid)</h3><div class="month-nav"><?php if(isset($monthKeys[$prev])):?><a class="month-arrow" aria-label="Mes anterior" href="<?=$h($url(['service'=>$service,'date'=>$date,'zone'=>$zone,'month'=>$prev]))?>">‹</a><?php else:?><span class="month-arrow disabled" aria-hidden="true">‹</span><?php endif;?><strong><?=$h($monthLabel)?></strong><?php if(isset($monthKeys[$next])):?><a class="month-arrow" aria-label="Mes siguiente" href="<?=$h($url(['service'=>$service,'date'=>$date,'zone'=>$zone,'month'=>$next]))?>">›</a><?php else:?><span class="month-arrow disabled" aria-hidden="true">›</span><?php endif;?></div>
<div class="month-grid"><?php foreach(['LUN','MAR','MIÉ','JUE','VIE','SÁB','DOM'] as $label):?><span class="weekday"><?=$label?></span><?php endforeach;?><?php for($i=1;$i<(int)$monthStart->format('N');$i++):?><span></span><?php endfor;?><?php for($i=1;$i<=(int)$monthStart->format('t');$i++):$key=$monthStart->modify('+'.($i-1).' days')->format('Y-m-d');if(isset($days[$key])):?><a class="day-button<?=$key===$date?' active':''?>" <?=$key===$date?'aria-current="date"':''?> aria-label="<?=$h($days[$key]->format('d/m/Y'))?>" href="<?=$h($url(['service'=>$service,'date'=>$key,'zone'=>$zone,'month'=>$month]))?>"><?=$i?></a><?php else:?><span class="day-button disabled"><?=$i?></span><?php endif;endfor;?></div>
<div class="zone-auto" id="booking-zone" data-zone="<?=$h($zone)?>"><?=$icon('globe')?><span>Zona horaria: <strong><?=$h($zones[$zone])?></strong></span></div><select id="booking-zone-supported" hidden aria-hidden="true" tabindex="-1" disabled><?php foreach($zones as $z=>$label):?><option value="<?=$h($z)?>"><?=$h($label)?></option><?php endforeach;?></select></div>
<div class="time-pane"><h3><?=$icon('clock')?> Horarios</h3><p class="chosen-date"><?=$h($days[$date]->format('d/m/Y'))?> · <?=$h($zones[$zone])?></p><?php if($availabilityFailed):?><p role="alert">No se pudo consultar la disponibilidad. Inténtalo más tarde.</p><?php elseif(!$slots):?><p>No hay horarios disponibles para esta fecha.</p><?php endif;?>
<div class="time-list"><?php foreach($slots as $key=>$d):?><a class="choice<?=((string)$key===$selected)?' active':''?>" href="<?=$h($url(['service'=>$service,'date'=>$date,'zone'=>$zone,'month'=>$days[$date]->format('Y-m'),'slot'=>(string)$key]))?>#horario"><span class="slot-hour"><?=$h($d->setTimezone(new DateTimeZone($zone))->format('h:i A'))?></span><small class="slot-zone"><?=$h($zones[$zone])?><?php if($d->setTimezone(new DateTimeZone($zone))->format('Y-m-d')!==$date):?> · <?=$h($d->setTimezone(new DateTimeZone($zone))->format('d/m'))?><?php endif;?></small></a><?php endforeach;?></div>
<?php if($selected!==''):?><div id="horario"><a class="button continue-button"<?=($embedded&&!$commercial)?' target="_top"':''?> href="<?=$h($url(['step'=>$commercial?'checkout':'preview-form']+['service'=>$service,'date'=>$date,'zone'=>$zone,'slot'=>$selected]))?>#resumen">Continuar →</a></div><?php endif;?></div></div>
<?php if(!$commercial&&$selected!==''):$d=$slots[$selected];?><section class="status recap" id="resumen"><p class="eyebrow">03 / RESUMEN DE DEMOSTRACIÓN</p><h2><?=$h($local($d))?></h2><p>Hasta <?=$h($local($d->modify('+'.$duration.' minutes')))?> · <?=$h($zones[$zone])?></p><p>Madrid: <?=$h($d->format('d/m/Y h:i A'))?></p><p>Importe previsto: <?=$h($services[$service][2])?> €</p><div class="demo-fields" aria-label="Ensayo de formulario"><h3>04 / Datos del consultante</h3><p>Ensayo con ficha ficticia fija. No introduzcas datos personales. Solo puedes cambiar el país y las opciones de prueba.</p>
<?php if($demoError!==''):?><p role="alert"><?=$h($demoError)?></p><?php endif;?>
<?php if($demoResult):?><div class="status" role="status"><strong>Formulario de prueba validado</strong><p>Tarifa y duración comprobadas por el servidor. No se ha reservado, guardado información ni iniciado un pago.</p></div><?php endif;?>
<?php if($demoResult&&$demoPayment===''):?><section class="payment-demo" aria-labelledby="payment-title"><p class="eyebrow">05 / PAGO SIMULADO</p><h2 id="payment-title">Elige cómo pagar</h2><p>No se solicitarán datos bancarios ni se abrirá PayPal. Ningún horario está retenido realmente.</p><div class="payment-total"><span>Total previsto</span><strong><?=$h($services[$service][2])?> €</strong></div><p class="timer-demo">Retención ilustrativa: <strong id="demo-timer">20:00</strong> <span>· solo demostración</span></p><form method="post" action="<?=$h($url(['service'=>$service,'date'=>$date,'zone'=>$zone,'slot'=>$selected]))?>#resumen"><input type="hidden" name="country_code" value="<?=$h($countryCode)?>"><input type="hidden" name="terms" value="1"><input type="hidden" name="early_service" value="1"><div class="payment-methods"><button class="button" name="demo_payment" value="card">Simular pago con tarjeta</button><button class="button outline" name="demo_payment" value="paypal">Simular pago con PayPal</button><button class="button outline" name="demo_payment" value="review">Simular pago pendiente</button><button class="button outline" name="demo_payment" value="expired">Simular retención caducada</button></div></form></section><?php elseif($demoResult&&$demoPayment!==''):?><section class="payment-demo" role="status"><p class="eyebrow">06 / RESULTADO SIMULADO</p><?php if(in_array($demoPayment,['card','paypal'],true)):?><h2>Confirmación de demostración</h2><p>Pago simulado mediante <?=$demoPayment==='card'?'tarjeta':'PayPal'?>. Importe ilustrativo: <?=$h($services[$service][2])?> €.</p><p>En una reserva real, esta pantalla solo confirmará la cita tras verificar la captura y el enlace de Google Meet. Aquí no se ha creado ninguna cita ni enviado un correo.</p><?php elseif($demoPayment==='review'):?><h2>Verificación pendiente (simulación)</h2><p>En un pago real pendiente de verificar, no repitas el pago. Contacta con nosotros si necesitas ayuda.</p><?php else:?><h2>Tiempo agotado (simulación)</h2><p>En una reserva real sin pago pendiente de verificar, la retención caducada libera el horario. Selecciona otra fecha.</p><?php endif;?><a class="button outline" href="<?=$h($url(['service'=>$service,'date'=>$date,'zone'=>$zone]))?>">Volver a elegir horario</a></section><?php endif;?>
<form method="post" action="<?=$h($url(['service'=>$service,'date'=>$date,'zone'=>$zone,'slot'=>$selected]))?>#resumen"><fieldset><label>Nombre completo<input value="Nombre Apellido de prueba" disabled></label><small>En la agenda definitiva, escribe todos tus nombres y apellidos sin abreviaturas.</small><label>Fecha de nacimiento<input type="date" value="1990-01-01" disabled></label><label>País<select name="country_code" id="demo-country" required><?php foreach($countries as $c):?><option value="<?=$h($c['code'])?>" data-prefix="<?=$h($c['prefix'])?>" <?=$c['code']===$countryCode?'selected':''?>><?=$h($c['name'])?></option><?php endforeach;?></select></label><label>WhatsApp<input id="demo-phone" value="+34 000 000 000" disabled></label><label>Correo electrónico<input type="email" value="prueba@example.invalid" disabled></label><label class="tick"><input type="checkbox" name="terms" value="1" required> Simular aceptación de condiciones y privacidad (borrador).</label><?php if((int)$selected-time()<14*86400):?><label class="tick"><input type="checkbox" name="early_service" value="1" required> Simular solicitud expresa de inicio anticipado del servicio.</label><?php endif;?><button class="button" type="submit">Validar formulario de prueba</button></fieldset></form></div><a class="button" href="/#reservar">Reservar en la agenda actual</a></section><?php endif;?>
</div></section><?php endif;?><p class="footnote">Tarifas previstas para la nueva agenda. Consulta el precio definitivo y las condiciones en el sistema de reserva vigente. Los servicios no sustituyen asistencia profesional.</p></main>
<footer><div class="wrap bar"><span>Tu Mago Interior · tumagointerior.es</span><a href="/reservas/?step=withdrawal">Desistimiento</a><a href="mailto:tumagointerior@tumagointerior.es">Contacto</a></div></footer></body></html>
