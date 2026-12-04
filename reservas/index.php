<?php
declare(strict_types=1);
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; img-src 'self'; form-action 'none'; frame-ancestors 'none'; base-uri 'none'");
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);header('Allow: GET');exit;}
$services=[
'tarot'=>['Tarot evolutivo','90 minutos','30,00','Una sesión de reflexión y autoconocimiento a través del tarot.','/tarot-online/'],
'registros'=>['Registros akáshicos','90 minutos','65,00','Un espacio de exploración espiritual y reflexión personal.','/#servicios'],
'umbral'=>['El Umbral de un Nuevo Ciclo','60 minutos','60,00','Un encuentro para acompañar el cierre y comienzo de una etapa.','/el-umbral/']
];
$h=fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$service=is_string($_GET['service']??null)&&isset($services[$_GET['service']])?$_GET['service']:'';
$zone=is_string($_GET['zone']??null)?$_GET['zone']:'Europe/Madrid';
$zones=['Europe/Madrid'=>'España peninsular','Atlantic/Canary'=>'Islas Canarias','America/Bogota'=>'Colombia','America/Lima'=>'Perú','America/Mexico_City'=>'México (Ciudad de México)','America/Santiago'=>'Chile (Santiago)','America/Argentina/Buenos_Aires'=>'Argentina','America/Caracas'=>'Venezuela','America/Guayaquil'=>'Ecuador','America/New_York'=>'Estados Unidos (Este)','America/Los_Angeles'=>'Estados Unidos (Pacífico)','UTC'=>'UTC'];
if(!isset($zones[$zone]))$zone='Europe/Madrid';
$madrid=new DateTimeZone('Europe/Madrid');$today=new DateTimeImmutable('today',$madrid);
$days=[];for($i=1;$i<=30;$i++){ $d=$today->modify('+'.$i.' days');if($d->format('N')!=='7')$days[$d->format('Y-m-d')]=$d; }
$date=is_string($_GET['date']??null)&&isset($days[$_GET['date']])?$_GET['date']:array_key_first($days);
$slots=[];$duration=$service==='umbral'?60:90;
if($service!==''){
    $intervals=$days[$date]->format('N')==='6'?[['10:00','12:00']]:[['10:00','12:00'],['14:00','16:00'],['18:00','20:00']];
    foreach($intervals as [$a,$b]){ $start=new DateTimeImmutable($date.' '.$a,$madrid);$end=new DateTimeImmutable($date.' '.$b,$madrid);for($t=$start;$t->modify('+'.$duration.' minutes')<=$end;$t=$t->modify('+30 minutes'))$slots[(string)$t->getTimestamp()]=$t; }
}
$selected=is_string($_GET['slot']??null)&&isset($slots[$_GET['slot']])?$_GET['slot']:'';
$url=fn(array $p)=>'/reservas/?'.http_build_query($p);
$local=fn(DateTimeImmutable $d)=>$d->setTimezone(new DateTimeZone($zone))->format('d/m/Y H:i');
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#141210"><title>Reserva tu encuentro | Tu Mago Interior</title><link rel="stylesheet" href="/reservas/agenda.css?v=3"></head>
<body><a class="skip" href="#principal">Saltar al contenido</a><header><div class="wrap bar"><a class="brand" href="/"><img src="/assets/umbral-emblema.webp" width="48" height="48" alt=""><span>TU MAGO INTERIOR<small>REFLEXIÓN Y AUTOCONOCIMIENTO</small></span></a><a href="/">Volver a la web</a></div></header>
<main id="principal" class="wrap"><section class="intro"><p class="eyebrow">01 / ELIGE TU ENCUENTRO</p><h1>Un espacio para<br><em>volver a ti.</em></h1><p>Selecciona la sesión que mejor encaje contigo. Todos los encuentros se realizan de forma individual y online.</p></section>
<div class="status" role="status"><strong>Próximamente: nuestra nueva agenda.</strong><p>La contratación directa todavía no está habilitada. Puedes reservar ahora mediante el calendario habitual.</p><a class="button" href="/#reservar">Ir al calendario actual</a></div>
<?php if($service===''):?><section class="services" aria-label="Servicios y tarifas previstas">
<?php foreach($services as $key=>$s):?><article class="service"><div class="sigil" aria-hidden="true"><span>✧</span></div><p class="eyebrow">SESIÓN INDIVIDUAL · ONLINE</p><h2><?=$h($s[0])?></h2><p><?=$h($s[3])?></p><div class="price"><strong><?=$h($s[2])?> €</strong><span><?=$h($s[1])?> · Google Meet</span></div><a class="detail" href="<?=$h($s[4])?>">Más información <span aria-hidden="true">↗</span></a><a class="button outline" href="<?=$h($url(['service'=>$key]))?>">Ver demostración de agenda</a></article><?php endforeach;?>
</section><?php else:?><nav class="crumb"><a href="/reservas/">← Cambiar servicio</a><span>02 / Fecha y hora</span><span>03 / Resumen</span></nav>
<section class="demo"><div class="summary"><p class="eyebrow">TU SESIÓN</p><h2><?=$h($services[$service][0])?></h2><p><?=$h($services[$service][1])?> · Google Meet</p><div class="price"><strong><?=$h($services[$service][2])?> €</strong></div></div>
<div class="scheduler"><h2>Elige fecha y hora</h2><p>Horarios ilustrativos, no representan disponibilidad real ni bloquean una cita.</p>
<h3>Zona horaria</h3><div class="choices"><?php foreach($zones as $z=>$label):?><a class="choice<?=$z===$zone?' active':''?>" <?=$z===$zone?'aria-current="true"':''?> href="<?=$h($url(['service'=>$service,'date'=>$date,'zone'=>$z]))?>"><?=$h($label)?></a><?php endforeach;?></div>
<h3>Fecha de la agenda (Madrid)</h3><div class="days"><?php foreach($days as $key=>$d):?><a class="choice<?=$key===$date?' active':''?>" <?=$key===$date?'aria-current="date"':''?> href="<?=$h($url(['service'=>$service,'date'=>$key,'zone'=>$zone]))?>"><?=$h($d->format('d/m'))?></a><?php endforeach;?></div>
<h3>Horas en <?=$h($zones[$zone])?></h3><div class="choices"><?php foreach($slots as $key=>$d):?><a class="choice<?=((string)$key===$selected)?' active':''?>" href="<?=$h($url(['service'=>$service,'date'=>$date,'zone'=>$zone,'slot'=>(string)$key]))?>#resumen"><?=$h($local($d))?></a><?php endforeach;?></div>
<?php if($selected!==''):$d=$slots[$selected];?><section class="status recap" id="resumen"><p class="eyebrow">03 / RESUMEN DE DEMOSTRACIÓN</p><h2><?=$h($local($d))?></h2><p>Hasta <?=$h($local($d->modify('+'.$duration.' minutes')))?> · <?=$h($zones[$zone])?></p><p>Madrid: <?=$h($d->format('d/m/Y H:i'))?></p><p>Importe previsto: <?=$h($services[$service][2])?> €</p><div class="demo-fields" aria-label="Vista del formulario futuro"><h3>04 / Datos del consultante</h3><p>Vista previa con datos ficticios. Los campos están deshabilitados y no se envía información.</p><fieldset disabled><label>Nombre completo<input value="Nombre Apellido de prueba" autocomplete="off"></label><label>Fecha de nacimiento<input type="date" value="1990-01-01"></label><label>País<select><option>España (ejemplo)</option></select></label><label>WhatsApp<input value="+34 000 000 000" autocomplete="off"></label><label>Correo electrónico<input type="email" value="prueba@example.invalid" autocomplete="off"></label><label class="tick"><input type="checkbox"> He leído las condiciones de contratación y la información de privacidad (pendientes de publicación).</label><label class="tick"><input type="checkbox"> Solicito expresamente el inicio anticipado del servicio, cuando corresponda.</label><button class="button" type="button" disabled>Continuar al pago · No disponible</button></fieldset></div><a class="button" href="/#reservar">Reservar en la agenda actual</a></section><?php endif;?>
</div></section><?php endif;?><p class="footnote">Tarifas previstas para la nueva agenda. Consulta el precio definitivo y las condiciones en el sistema de reserva vigente. Los servicios no sustituyen asistencia profesional.</p></main>
<footer><div class="wrap bar"><span>Tu Mago Interior · tumagointerior.es</span><a href="mailto:tumagointerior@tumagointerior.es">Contacto</a></div></footer></body></html>
