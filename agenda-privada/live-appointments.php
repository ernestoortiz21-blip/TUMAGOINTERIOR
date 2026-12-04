<?php
declare(strict_types=1);
// Appointment lifecycle rules. Financial state remains unchanged.
if(!defined('DIR_PRIVATE')||!function_exists('tmiLiveSlotFree')){http_response_code(404);exit;}
function tmiLiveAppointmentRule(array $r,string $action,int $now):void{
    if(($r['status']??null)!=='paid'||!is_int($r['start']??null)||!is_int($r['end']??null))throw new DomainException('Reserva pagada requerida.');
    if(($r['appointment_status']??'scheduled')!=='scheduled')throw new DomainException('Cita no disponible para esta operación.');
    if(!in_array($action,['reschedule','cancel_customer','cancel_provider','no_show','completed','statutory_review'],true))throw new DomainException('Acción no válida.');
    if(in_array($action,['reschedule','cancel_customer'],true)&&$r['start']-$now<172800)throw new DomainException('Reprogramación o cancelación ordinaria fuera del plazo de 48 horas.');
    if(in_array($action,['no_show','completed'],true)&&$now<$r['end'])throw new DomainException('La sesión todavía no ha terminado.');
    if($action==='cancel_provider'&&$now>=$r['start'])throw new DomainException('Cita iniciada; revisión manual.');
}
function tmiLiveAppointmentPlan(array $r,string $action,int $now,?int $newStart=null):array{
    tmiLiveAppointmentRule($r,$action,$now);
    $plan=['action'=>$action,'requested_at'=>$now,'old_start'=>$r['start'],'old_end'=>$r['end'],'payment_state'=>$r['status'],'automatic_refund'=>false,'calendar_change'=>false,'customer_notice'=>false,'manual_review'=>false];
    switch($action){
        case 'reschedule':
            if($newStart===null||$newStart<=$now||$newStart===$r['start'])throw new DomainException('Nueva fecha no válida.');
            $plan['new_start']=$newStart;$plan['new_end']=$newStart+($r['end']-$r['start']);
            $plan['calendar_change']=true;$plan['customer_notice']=true;break;
        case 'cancel_customer':
        case 'cancel_provider':
            $plan['calendar_change']=true;$plan['customer_notice']=true;$plan['manual_review']=true;break;
        case 'statutory_review':
            $plan['manual_review']=true;break;
    }
    return $plan;
}
function tmiLiveAppointmentRecordOutcome(array &$rows,string $id,string $action,int $now):void{
    if(!in_array($action,['no_show','completed'],true))throw new DomainException('Operación coordinada pendiente.');
    foreach($rows as &$r)if($r['id']===$id){
        tmiLiveAppointmentRule($r,$action,$now);
        $r['appointment_status']=$action;
        $r['appointment_history'][]=['action'=>$action,'at'=>$now];
        foreach($r['notification_jobs']??[] as $type=>$job)if(($job['status']??null)==='pending')$r['notification_jobs'][$type]['status']='skipped';
        return;
    }
    throw new DomainException('Reserva no encontrada.');
}
// Stop future pilot notifications without changing financial or calendar state.
function tmiLivePilotStopNotifications(array &$rows,string $id,int $now):void{
    foreach($rows as &$r)if($r['id']===$id){
        if($r['status']!=='paid'||($r['pilot_one_euro']??false)!==true)throw new DomainException('Solo se permite detener avisos de un piloto pagado.');
        foreach($r['notification_jobs']??[] as $type=>$job)if(($job['status']??null)==='pending')$r['notification_jobs'][$type]['status']='skipped';
        $r['pilot_notifications_stopped_at']=$now;
        return;
    }
    throw new DomainException('Reserva no encontrada.');
}
function tmiLiveAppointmentAdminTest():int{
    $now=2000000000;$id=str_repeat('a',24);
    $r=['id'=>$id,'status'=>'paid','pilot_one_euro'=>true,'capture'=>'CAPTURE1234','start'=>$now+172800,'end'=>$now+178200,'notification_jobs'=>['confirm'=>['status'=>'accepted'],'24h'=>['status'=>'pending'],'1h'=>['status'=>'attempted']]];
    $rows=[$r];tmiLivePilotStopNotifications($rows,$id,$now);
    if($rows[0]['notification_jobs']['24h']['status']!=='skipped'||$rows[0]['notification_jobs']['1h']['status']!=='attempted'||$rows[0]['notification_jobs']['confirm']['status']!=='accepted'||$rows[0]['capture']!==$r['capture']||$rows[0]['status']!=='paid')throw new LogicException('Pilot notification stop failed');
    $rows=[$r];unset($rows[0]['pilot_one_euro']);try{tmiLivePilotStopNotifications($rows,$id,$now);}catch(DomainException $e){return 6;}
    throw new LogicException('Commercial notification stop accepted');
}
function tmiLiveAppointmentSelfTest():int{
    $now=2000000000;
    $r=['id'=>str_repeat('a',24),'environment'=>'live','service'=>'tarot','price_cents'=>3000,'status'=>'paid','capture'=>'CAPTURE1234','start'=>$now+172800,'end'=>$now+178200];
    $n=0;$check=function(bool $v)use(&$n){if(!$v)throw new LogicException('Appointment test failed');$n++;};
    $reject=function(callable $fn)use(&$n){try{$fn();}catch(DomainException $e){$n++;return;}throw new LogicException('Invalid appointment action accepted');};
    $p=tmiLiveAppointmentPlan($r,'reschedule',$now,$r['start']+86400);
    $check($p['new_end']-$p['new_start']===5400&&$p['calendar_change']&&!$p['automatic_refund']);
    $reject(fn()=>tmiLiveAppointmentPlan($r,'reschedule',$now+1,$r['start']+86400));
    $check(tmiLiveAppointmentPlan($r,'cancel_customer',$now)['manual_review']);
    $reject(fn()=>tmiLiveAppointmentPlan($r,'cancel_customer',$now+1));
    $check(tmiLiveAppointmentPlan($r,'cancel_provider',$r['start']-60)['manual_review']);
    $check(tmiLiveAppointmentPlan($r,'statutory_review',$now+1)['manual_review']);
    $reject(fn()=>tmiLiveAppointmentPlan($r,'no_show',$r['end']-1));
    $rows=[$r];$rows[0]['notification_jobs']=['confirm'=>['status'=>'accepted'],'1h'=>['status'=>'pending']];
    tmiLiveAppointmentRecordOutcome($rows,$r['id'],'no_show',$r['end']);
    $check($rows[0]['appointment_status']==='no_show'&&$rows[0]['status']==='paid'&&$rows[0]['capture']===$r['capture']);
    $check($rows[0]['notification_jobs']['confirm']['status']==='accepted'&&$rows[0]['notification_jobs']['1h']['status']==='skipped');
    $reject(fn()=>tmiLiveAppointmentPlan($rows[0],'completed',$r['end']));
    $rows=[$r];tmiLiveAppointmentRecordOutcome($rows,$r['id'],'completed',$r['end']);$check($rows[0]['appointment_status']==='completed');
    $reject(function()use($r,$now){$rows=[$r];tmiLiveAppointmentRecordOutcome($rows,$r['id'],'cancel_provider',$now);});
    return $n;
}
