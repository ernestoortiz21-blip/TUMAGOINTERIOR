<?php
declare(strict_types=1);
if(!defined('TMI_AGENDA_INTERNAL')||TMI_AGENDA_INTERNAL!==true){http_response_code(404);exit;}
require_once __DIR__.'/commercial-rate.php';
function tmiPublicAvailableSlots(string $service,string $date):array{
    if(!tmiPublicReleaseAllowed(tmiReleasePolicyConfig()))throw new DomainException('Agenda comercial todavía no disponible.');
    if(!tmiBookableService($service)||!tmiPreviewValidDate($date))throw new DomainException('Servicio o fecha no válidos.');
    tmiCommercialRate('availability');
    return tmiLiveAvailableSlots($service,$date);
}
function tmiPublicHoldRehearsal(array $f,array $rows,array $busy,int $now):array{
    // All writes are confined to the local array. Never calls PayPal, Google or storage.
    $r=tmiLiveCheckoutRecord($f,bin2hex(random_bytes(12)),$now,true);
    $r=tmiLiveCheckoutInsert($rows,$r,$busy,$now);
    return ['start'=>$r['start'],'end'=>$r['end'],'price_cents'=>$r['price_cents'],'expires'=>$r['expires'],'state'=>'simulated_hold'];
}
function tmiPublicHoldSelfTest():int{
    $now=2000000000;
    $p=['name'=>'Nombre Completo Ficticio','birth'=>'1990-01-01','email'=>'prueba@example.invalid','phone'=>'+34 000 000 000','country'=>'España','zone'=>'Europe/Madrid','service'=>'tarot','start'=>(string)($now+172800),'terms'=>'1','early_service'=>'1'];
    $f=tmiLiveFormValidate($p,$now);
    $n=0;
    foreach(SERVICES as $key=>$svc){
        $p['service']=$key;$f=tmiLiveFormValidate($p,$now);$r=tmiPublicHoldRehearsal($f,[],[],$now);
        if($r['price_cents']!==TMI_SERVICE_PRICES_CENTS[$key]||$r['end']-$r['start']!==$svc[1]*60||$r['expires']!==$now+1200||$r['state']!=='simulated_hold')throw new LogicException('Hold rehearsal');
        $n++;
    }
    $reject=function(callable $fn)use(&$n){try{$fn();}catch(DomainException $e){$n++;return;}throw new LogicException('Invalid hold accepted');};
    $reject(fn()=>tmiPublicHoldRehearsal($f,[],[['start'=>$f['start'],'end'=>$f['end']]],$now));
    $existing=tmiLiveCheckoutRecord($f,str_repeat('a',24),$now,true);
    $reject(fn()=>tmiPublicHoldRehearsal($f,[$existing],[],$now));
    $r=tmiPublicHoldRehearsal($f,[$existing],[],$now+1200);
    if($r['state']!=='simulated_hold')throw new LogicException('Expired hold not released');$n++;
    $reject(fn()=>tmiPublicAvailableSlots('tarot','2033-01-01'));
    return $n;
}
