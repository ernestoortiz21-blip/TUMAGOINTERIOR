<?php
declare(strict_types=1);
// Production availability primitives, not exposed to customers until release.
if(!defined('DIR_PRIVATE')||!function_exists('tmiLiveLedgerStore')){http_response_code(404);exit;}
function tmiLiveBlocks(array $r,int $now):bool{
    if($r['status']==='paid'&&($r['appointment_status']??null)==='cancelled'&&($r['calendar_status']??null)==='cancelled_verified'&&!isset($r['cancellation_in_progress']))return false;
    if(in_array($r['status'],['paid','capture_pending'],true))return true;
    if($r['status']==='cancelled')return false;
    return !is_int($r['expires']??null)||$r['expires']>$now;
}
function tmiLiveExpire(array &$rows,int $now):int{
    $n=0;
    foreach($rows as &$r)if(in_array($r['status'],['held','order_created'],true)&&is_int($r['expires']??null)&&$r['expires']<=$now){$r['status']='cancelled';$r['cancelled_at']=$now;$n++;}
    unset($r);return $n;
}
function tmiLiveSlotFree(array $rows,array $busy,int $a,int $b,int $now,?string $except=null):bool{
    if($a>=$b||$a<=$now)return false;
    $a-=TMI_BOOKING_BUFFER_SECONDS;$b+=TMI_BOOKING_BUFFER_SECONDS;
    foreach($rows as $r)if($r['id']!==$except&&tmiLiveBlocks($r,$now)&&$r['start']<$b&&$r['end']>$a)return false;
    foreach($rows as $r)if($r['id']!==$except&&isset($r['reschedule_in_progress'])&&$r['reschedule_in_progress']['new_start']<$b&&$r['reschedule_in_progress']['new_end']>$a)return false;
    foreach($busy as $r)if($r['start']<$b&&$r['end']>$a)return false;
    return true;
}
function tmiLiveRequireGoogleBusy(int $a,int $b):array{
    if(!tmiGoogleBusyEnabled())throw new DomainException('Disponibilidad real de Google no autorizada.');
    return tmiGoogleBusy($a-TMI_BOOKING_BUFFER_SECONDS,$b+TMI_BOOKING_BUFFER_SECONDS);
}
// Return only bookable start/end pairs, never event details or customer records.
function tmiLiveAvailableSlots(string $service,string $date):array{
    if(!isset(SERVICES[$service])||!tmiPreviewValidDate($date))throw new DomainException('Servicio o fecha no válidos.');
    $slots=tmiPreviewSlots($date,SERVICES[$service][1]);
    if(!$slots)return [];
    return tmiLiveLedgerStore(function(array &$rows)use($slots,$date){
        $a=strtotime($date.' 00:00:00');$b=strtotime($date.' +1 day');
        $busy=tmiLiveRequireGoogleBusy($a,$b);
        return array_values(array_filter($slots,fn($s)=>tmiLiveSlotFree($rows,$busy,$s['start'],$s['end'],time())));
    });
}
function tmiLiveHoldRecord(string $service,int $start,int $now):array{
    if(!isset(SERVICES[$service],TMI_SERVICE_PRICES_CENTS[$service]))throw new DomainException('Servicio no válido.');
    $chosen=false;
    foreach(tmiPreviewSlots(date('Y-m-d',$start),SERVICES[$service][1]) as $slot)if($slot['start']===$start)$chosen=true;
    if(!$chosen||$start<=$now)throw new DomainException('Horario no válido.');
    return ['id'=>bin2hex(random_bytes(12)),'environment'=>'live','service'=>$service,'price_cents'=>TMI_SERVICE_PRICES_CENTS[$service],'start'=>$start,'end'=>$start+SERVICES[$service][1]*60,'status'=>'held','expires'=>$now+1200,'created_at'=>$now];
}
function tmiLiveHold(string $service,int $start):array{
    tmiLiveTransportPermit(tmiLiveTransportConfig());
    return tmiLiveLedgerStore(function(array &$rows)use($service,$start){
        $now=time();tmiLiveExpire($rows,$now);
        $r=tmiLiveHoldRecord($service,$start,$now);
        $busy=tmiLiveRequireGoogleBusy($r['start'],$r['end']);
        if(!tmiLiveSlotFree($rows,$busy,$r['start'],$r['end'],time()))throw new DomainException('Horario no disponible.');
        $rows[]=$r;return $r;
    });
}
function tmiLiveAvailabilitySelfTest():int{
    $n=0;$now=1000;$a=10000;$b=15400;
    $r=['id'=>str_repeat('a',24),'environment'=>'live','service'=>'tarot','price_cents'=>3000,'start'=>$a,'end'=>$b,'status'=>'held','expires'=>2000];
    $check=function(bool $v)use(&$n){if(!$v)throw new LogicException('Availability test failed');$n++;};
    $check(tmiLiveSlotFree([],[],$a,$b,$now));
    $check(!tmiLiveSlotFree([$r],[],$a,$b,$now));
    $check(!tmiLiveSlotFree([$r],[],$a-100,$a+100,$now));
    $check(!tmiLiveSlotFree([$r],[],$b,$b+100,$now));
    $check(!tmiLiveSlotFree([$r],[],$b+899,$b+1000,$now));
    $check(tmiLiveSlotFree([$r],[],$b+900,$b+1000,$now));
    $check(!tmiLiveSlotFree([], [['start'=>$a,'end'=>$b]],$b+899,$b+1000,$now));
    $check(tmiLiveSlotFree([], [['start'=>$a,'end'=>$b]],$b+900,$b+1000,$now));
    $check(tmiLiveSlotFree([$r],[],$a,$b,2000));
    $check(!tmiLiveSlotFree([], [['start'=>$a,'end'=>$b]],$a,$b,$now));
    $check(tmiLiveSlotFree([$r],[],$a,$b,$now,$r['id']));
    $rows=[$r];$check(tmiLiveExpire($rows,2000)===1&&$rows[0]['status']==='cancelled');
    $r['status']='capture_pending';$rows=[$r];$check(tmiLiveExpire($rows,3000)===0&&!tmiLiveSlotFree($rows,[],$a,$b,3000));
    $r['status']='paid';$check(!tmiLiveSlotFree([$r],[],$a,$b,3000));
    $r['status']='order_created';$rows=[$r];$check(tmiLiveExpire($rows,2000)===1);
    $check(!tmiLiveSlotFree([],[],1000,2000,1000));
    return $n;
}
