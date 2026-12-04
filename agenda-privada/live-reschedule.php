<?php
declare(strict_types=1);
if(!defined('DIR_PRIVATE')||!function_exists('tmiLiveAppointmentPlan')){http_response_code(404);exit;}
// Pure helpers. No real ledger or network writes are enabled in this release.
function tmiLiveReschedulePrepare(array &$rows,string $id,int $now,array $busy):array{
    foreach($rows as &$r)if($r['id']===$id){
        $p=$r['appointment_request']??[];
        if(($p['action']??null)!=='reschedule'||($p['state']??null)!=='pending_review'||isset($r['reschedule_in_progress'])||($p['old_start']??null)!==$r['start']||($p['old_end']??null)!==$r['end']||($r['calendar_status']??null)!=='meet_ready')throw new DomainException('Solicitud de cambio no válida.');
        tmiLiveAppointmentRule($r,'reschedule',$p['requested_at']);
        if($r['start']<=$now||$p['new_start']<=$now||$p['new_end']-$p['new_start']!==$r['end']-$r['start']||!tmiLiveSlotFree($rows,$busy,$p['new_start'],$p['new_end'],$now,$id))throw new DomainException('Nuevo horario no disponible.');
        foreach($r['notification_jobs']??[] as $job)if(($job['status']??null)==='attempted')throw new DomainException('Aviso en curso; revisión requerida.');
        $r['reschedule_in_progress']=['at'=>$now,'new_start'=>$p['new_start'],'new_end'=>$p['new_end']];
        return $r['reschedule_in_progress'];
    }
    throw new DomainException('Reserva no encontrada.');
}
function tmiLiveRescheduleTarget(array $r):array{
    $p=$r['reschedule_in_progress']??null;
    if(!is_array($p))throw new DomainException('Cambio no iniciado.');
    $r['start']=$p['new_start'];$r['end']=$p['new_end'];return $r;
}
function tmiLiveReschedulePatch(array $r):array{
    $b=tmiLiveCalendarBody(tmiLiveRescheduleTarget($r));
    return ['start'=>$b['start'],'end'=>$b['end']];
}
function tmiLiveRescheduleFinish(array &$r,array $event,int $now):void{
    $target=tmiLiveRescheduleTarget($r);
    $verified=tmiLiveCalendarVerify($target,$event);
    if($verified['calendar_status']!=='meet_ready'||$target['start']<=$now)throw new DomainException('Nuevo evento no confirmado.');
    $jobs=tmiLiveNotificationPlan($target,$now);
    if(isset($r['pilot_notifications_stopped_at']))foreach($jobs as &$job)$job['status']='skipped';
    unset($job);
    $r['appointment_history'][]=['action'=>'reschedule','at'=>$now,'old_start'=>$r['start'],'old_end'=>$r['end'],'new_start'=>$target['start'],'new_end'=>$target['end'],'old_jobs'=>$r['notification_jobs']??[]];
    $r['start']=$target['start'];$r['end']=$target['end'];
    foreach($verified as $k=>$v)$r[$k]=$v;
    $r['notification_jobs']=$jobs;
    $r['notification_revision']=($r['notification_revision']??0)+1;
    unset($r['appointment_request'],$r['reschedule_in_progress']);
}
function tmiLiveRescheduleSelfTest():int{
    $now=2000000000;$id=str_repeat('a',24);$new=$now+259200;
    $r=['id'=>$id,'environment'=>'live','service'=>'tarot','price_cents'=>3000,'status'=>'paid','capture'=>'CAPTURE1234','order'=>'ORDER123456','start'=>$now+172800,'end'=>$now+178200,'calendar_status'=>'meet_ready','meet'=>'https://meet.google.com/abc-defg-hij','notification_jobs'=>['confirm'=>['status'=>'accepted'],'24h'=>['status'=>'pending']]];
    $n=0;$check=function(bool $v)use(&$n){if(!$v)throw new LogicException('Reschedule check');$n++;};
    $reject=function(callable $f)use(&$n){try{$f();}catch(DomainException $e){$n++;return;}throw new LogicException('Invalid reschedule accepted');};
    $rows=[$r];tmiLiveAppointmentRequest($rows,$id,'reschedule',$now,$new);
    $reject(function()use($rows,$id,$now,$new){tmiLiveReschedulePrepare($rows,$id,$now,[['start'=>$new,'end'=>$new+60]]);});
    tmiLiveReschedulePrepare($rows,$id,$now,[]);
    $prepared=$rows[0];$check($prepared['start']===$r['start']);
    $check(tmiLiveReschedulePatch($prepared)===['start'=>['dateTime'=>gmdate('Y-m-d\\TH:i:s\\Z',$new),'timeZone'=>'Europe/Madrid'],'end'=>['dateTime'=>gmdate('Y-m-d\\TH:i:s\\Z',$new+5400),'timeZone'=>'Europe/Madrid']]);
    $old=tmiLiveCalendarBody($r);$old['status']='confirmed';$old['hangoutLink']=$r['meet'];
    $reject(function()use($prepared,$old,$now){tmiLiveRescheduleFinish($prepared,$old,$now);});
    $event=tmiLiveCalendarBody(tmiLiveRescheduleTarget($prepared));$event['status']='confirmed';$event['hangoutLink']=$r['meet'];
    $bad=$event;$bad['hangoutLink']='https://example.com';$reject(function()use($prepared,$bad,$now){tmiLiveRescheduleFinish($prepared,$bad,$now);});
    $pilot=$prepared;$pilot['pilot_notifications_stopped_at']=$now;tmiLiveRescheduleFinish($pilot,$event,$now);$check($pilot['notification_jobs']['confirm']['status']==='skipped');
    tmiLiveRescheduleFinish($prepared,$event,$now);
    $check($prepared['start']===$new&&$prepared['end']===$new+5400);
    $check($prepared['capture']===$r['capture']&&$prepared['order']===$r['order']&&$prepared['price_cents']===3000);
    $check($prepared['notification_jobs']['24h']['due']===$new-86400&&$prepared['notification_jobs']['1h']['due']===$new-3600);
    $check($prepared['notification_revision']===1&&$prepared['appointment_history'][1]['old_jobs']===$r['notification_jobs']);
    $check(!isset($prepared['appointment_request'],$prepared['reschedule_in_progress']));
    $reject(function()use($prepared,$event,$now){tmiLiveRescheduleFinish($prepared,$event,$now);});
    return $n;
}
