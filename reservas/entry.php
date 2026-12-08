<?php
declare(strict_types=1);
if(!defined('TMI_AGENDA_INTERNAL')||TMI_AGENDA_INTERNAL!==true){http_response_code(404);exit;}
function tmiBookingLegacyTarget(string $service):string{
    return match($service){
        'tarot'=>'https://calendly.com/ernestoortiz21/sesion-de-registros-akashicos-clone',
        'registros'=>'https://calendly.com/ernestoortiz21/30min',
        'umbral'=>'https://wa.me/34641852808?text=Hola%2C%20me%20gustar%C3%ADa%20reservar%20la%20lectura%20El%20Umbral%20de%20un%20Nuevo%20Ciclo%202026%E2%80%932027.',
        default=>'/'};
}
function tmiBookingEntry(string $method):never{
    if($method!=='GET'){http_response_code(405);header('Allow: GET');exit;}
    $service=is_string($_GET['service']??null)?$_GET['service']:'';
    if(!isset(SERVICES[$service])){header('Location: /#reservar',true,302);exit;}
    if($service==='tarot'){$tags=['category'=>'tarot'];foreach(['utm_source','utm_medium','utm_campaign','utm_content','utm_term'] as $k){$v=$_GET[$k]??null;if(is_string($v)&&preg_match('/^[a-zA-Z0-9._~-]{1,120}$/D',$v))$tags[$k]=$v;}header('Location: /reservas/?'.http_build_query($tags),true,302);exit;}
    try{
        $p=tmiReleasePolicyConfig();
        $target=$p['website_booking_target']??'legacy';
        if($target==='legacy'){
            if(in_array($service,TMI_TAROT_OPTIONS,true))throw new DomainException('Modalidad nueva pendiente de agenda comercial.');
            $destination=tmiBookingLegacyTarget($service);
            // Preserve only permitted campaign labels on the existing Calendly links.
            if($service!=='umbral'){
                $tags=[];foreach(['utm_source','utm_medium','utm_campaign','utm_content','utm_term'] as $k){
                    $v=$_GET[$k]??null;if(is_string($v)&&preg_match('/^[a-zA-Z0-9._~-]{1,120}$/D',$v))$tags[$k]=$v;
                }
                if($tags)$destination.='?'.http_build_query($tags);
            }
            header('Location: '.$destination,true,302);exit;
        }
        // Never silently reopen the old calendar after a commercial cutover.
        if($target!=='commercial'||!tmiPublicReleaseAllowed($p))throw new DomainException('Closed');
        require_once __DIR__.'/../agenda-privada/live-payment-contract.php';
        require_once __DIR__.'/../agenda-privada/live-transport.php';
        tmiLiveTransportPermit(tmiLiveTransportConfig());
        tmiLiveWorkerPermit();
        header('Location: /reservas/?'.http_build_query(['service'=>$service]),true,302);exit;
    }catch(Throwable $e){
        http_response_code(503);header('Retry-After: 300');
        echo '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Agenda temporalmente no disponible</title><link rel="stylesheet" href="/reservas/agenda.css?v=10"><main class="wrap intro"><h1>Agenda temporalmente no disponible</h1><p>Estamos revisando la disponibilidad. No se ha iniciado ningún pago.</p><a class="button" href="mailto:tumagointerior@tumagointerior.es">Contactar</a></main></html>';exit;
    }
}
