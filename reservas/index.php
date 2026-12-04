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
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#141210"><title>Reserva tu encuentro | Tu Mago Interior</title><link rel="stylesheet" href="/reservas/agenda.css?v=1"></head>
<body><a class="skip" href="#principal">Saltar al contenido</a><header><div class="wrap bar"><a class="brand" href="/"><img src="/assets/umbral-emblema.webp" width="48" height="48" alt=""><span>TU MAGO INTERIOR<small>REFLEXIÓN Y AUTOCONOCIMIENTO</small></span></a><a href="/">Volver a la web</a></div></header>
<main id="principal" class="wrap"><section class="intro"><p class="eyebrow">01 / ELIGE TU ENCUENTRO</p><h1>Un espacio para<br><em>volver a ti.</em></h1><p>Selecciona la sesión que mejor encaje contigo. Todos los encuentros se realizan de forma individual y online.</p></section>
<div class="status" role="status"><strong>Próximamente: nuestra nueva agenda.</strong><p>La contratación directa todavía no está habilitada. Puedes reservar ahora mediante el calendario habitual.</p><a class="button" href="/#reservar">Ir al calendario actual</a></div>
<section class="services" aria-label="Servicios y tarifas previstas">
<?php foreach($services as $key=>$s):?><article class="service"><div class="sigil" aria-hidden="true"><span>✧</span></div><p class="eyebrow">SESIÓN INDIVIDUAL · ONLINE</p><h2><?=$h($s[0])?></h2><p><?=$h($s[3])?></p><div class="price"><strong><?=$h($s[2])?> €</strong><span><?=$h($s[1])?> · Google Meet</span></div><a class="detail" href="<?=$h($s[4])?>">Más información <span aria-hidden="true">↗</span></a><a class="button outline" href="/#reservar">Consultar agenda actual</a></article><?php endforeach;?>
</section><p class="footnote">Tarifas previstas para la nueva agenda. Consulta el precio definitivo y las condiciones en el sistema de reserva vigente. Los servicios no sustituyen asistencia profesional.</p></main>
<footer><div class="wrap bar"><span>Tu Mago Interior · tumagointerior.es</span><a href="mailto:tumagointerior@tumagointerior.es">Contacto</a></div></footer></body></html>
