<?php
declare(strict_types=1);
if(!defined('TMI_AGENDA_INTERNAL')||TMI_AGENDA_INTERNAL!==true){http_response_code(404);exit;}
// Private legal configuration. Reading it never authorizes payment.
function tmiLiveLegalConfig():array{
    $file=DIR_PRIVATE.'/legal-agenda.json';
    if(!is_file($file)||!tmiPreviewPrivateMode($file,0600))throw new DomainException('Archivo legal privado no disponible o permisos incorrectos.');
    $raw=file_get_contents($file);
    if($raw===false||strlen($raw)>16384)throw new DomainException('Archivo legal no válido.');
    $v=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if(!is_array($v))throw new DomainException('Configuración legal no válida.');
    foreach(['brand','holder','nif','address','postal_code','city','province','country','email','tax_status','terms_version'] as $k){
        if(!is_string($v[$k]??null)||trim($v[$k])===''||strlen($v[$k])>300||preg_match('/[\\x00-\\x1f]/',$v[$k]))throw new DomainException('Campo legal incompleto: '.$k);
    }
    if(!filter_var($v['email'],FILTER_VALIDATE_EMAIL)||!preg_match('/^[0-9]{5}$/D',$v['postal_code'])||!in_array($v['tax_status'],['pending','unknown','included','exempt'],true)||!is_bool($v['approved']??null))throw new DomainException('Formato legal incorrecto.');
    return $v;
}
function tmiLiveContractSnapshot(array $legal):string{
    return implode("\n",[
        'Tu Mago Interior — Condiciones de contratación, versión '.$legal['terms_version'],
        'Prestador: '.$legal['holder'].' · NIF: '.$legal['nif'],
        'Domicilio: '.$legal['address'].', '.$legal['postal_code'].' '.$legal['city'].', '.$legal['province'].', '.$legal['country'],
        'Contacto: '.$legal['email'],
        'Sesiones individuales online de acompañamiento espiritual y reflexión mediante Google Meet, sin garantía de resultados ni sustitución de asistencia profesional. Precios finales en EUR, impuestos incluidos cuando procedan.',
        'Reprogramación: solicita el cambio al menos 48 horas antes de la cita. Fuera de plazo no se garantiza la reprogramación. Inasistencia sin devolución salvo obligación legal. Si el prestador cancela, nueva fecha o devolución íntegra.',
        'Desistimiento: con carácter general, 14 días naturales desde la contratación. Comunica tu decisión inequívoca al correo indicado, con tu referencia de reserva. Si solicitas expresamente el inicio anticipado y desistes tras el inicio, podrá corresponder un importe proporcional al servicio efectivamente prestado en los supuestos legales. El derecho se pierde tras la ejecución íntegra cuando concurren los requisitos legales. Los derechos imperativos prevalecen.',
        'Modelo facultativo de desistimiento: A la atención del prestador indicado: comunico que desisto del contrato de prestación del servicio [servicio], contratado el [fecha]. Nombre, domicilio, fecha y referencia de reserva. Firma únicamente si se presenta en papel.',
        'Privacidad: los datos de reserva y contacto se tratan para gestionar la contratación, prestación, pagos y comunicaciones operativas, y para cumplir obligaciones legales. Proveedores previstos: Hostinger, PayPal y Google Calendar/Meet. Puedes ejercer acceso, rectificación, supresión, limitación, oposición y portabilidad mediante el correo indicado y reclamar ante la AEPD. No se autoriza publicidad, grabación ni transcripción mediante la reserva.',
        'La revisión de conservación, transferencias y garantías de proveedores sigue pendiente; este texto no habilita la publicación.'
    ]);
}
