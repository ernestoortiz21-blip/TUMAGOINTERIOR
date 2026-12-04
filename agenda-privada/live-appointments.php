<?php
declare(strict_types=1);
// Appointment lifecycle rules. Financial state remains unchanged.
if(!defined('DIR_PRIVATE')||!function_exists('tmiLiveSlotFree')){http_response_code(404);exit;}
function tmiLiveAppointmentRule(array $r,string $action,int $now):void{
    if(($r['status']??null)!=='paid'||!is_int($r['start']??null)||!is_int($r['end']??null))throw new DomainException('Reserva pagada requerida.');
    if(isset($r['cancellation_in_progress'])||isset($r['reschedule_in_progress'])||($r['appointment_status']??'scheduled')!=='scheduled')throw new DomainException('Cita no disponible para esta operación.');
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
// Durable administrative request, not a calendar change or a refund.
function tmiLiveAppointmentRequest(array &$rows,string $id,string $action,int $now,?int $newStart,array $busy=[]):array{
    if(!in_array($action,['reschedule','cancel_customer','cancel_provider','statutory_review'],true))throw new DomainException('Solicitud no válida.');
    foreach($rows as &$r)if($r['id']===$id){
        if(isset($r['appointment_request']))throw new DomainException('Ya existe una solicitud pendiente de revisión.');
        $p=tmiLiveAppointmentPlan($r,$action,$now,$newStart);
        if($action==='reschedule'){
            if($p['new_start']<$r['end']&&$p['new_end']>$r['start'])throw new DomainException('Selecciona un horario que no se solape con el anterior.');
            if(!tmiLiveSlotFree($rows,$busy,$p['new_start'],$p['new_end'],$now,$id))throw new DomainException('El nuevo horario no está disponible.');
        }
        $p['state']='pending_review';
        $r['appointment_request']=$p;
        $r['appointment_history'][]=['action'=>'request_'.$action,'at'=>$now];
        return $p;
    }
    throw new DomainException('Reserva no encontrada.');
}
function tmiLiveAppointmentRequestAdmin(string $id,string $action,?int $newStart):array{
    return tmiLiveLedgerStore(function(array &$rows)use($id,$action,$newStart){
        $r=tmiLiveFind($rows,$id);$now=time();$busy=[];
        if($action==='reschedule'){
            $p=tmiLiveAppointmentPlan($r,$action,$now,$newStart);
            if(!in_array(['start'=>$p['new_start'],'end'=>$p['new_end']],tmiPreviewSlots(date('Y-m-d',$p['new_start']),SERVICES[$r['service']][1]),true))throw new DomainException('Selecciona un horario de la agenda.');
            $busy=tmiLiveRequireGoogleBusy($p['new_start'],$p['new_end']);
        }
        return tmiLiveAppointmentRequest($rows,$id,$action,time(),$newStart,$busy);
    });
}
function tmiLiveAppointmentWithdrawRequest(array &$rows,string $id,int $now):void{
    foreach($rows as &$r)if($r['id']===$id&&!isset($r['cancellation_in_progress'])&&!isset($r['reschedule_in_progress'])&&($r['appointment_request']['state']??null)==='pending_review'){
        $r['appointment_history'][]=['action'=>'request_withdrawn','at'=>$now,'request'=>$r['appointment_request']];
        unset($r['appointment_request']);return;
    }
    throw new DomainException('No existe una solicitud pendiente.');
}
// Explicit cancellation; financial state remains independent.
function tmiLiveCancelPrepare(array &$rows,string $id,int $now):void{
    foreach($rows as &$r)if($r['id']===$id){
        $p=$r['appointment_request']??[];
        if($r['status']!=='paid'||($p['state']??null)!=='pending_review'||!in_array($p['action']??null,['cancel_provider','cancel_customer'],true)||($r['appointment_status']??'scheduled')!=='scheduled'||($p['old_start']??null)!==$r['start']||($p['old_end']??null)!==$r['end']||($r['google_event']??null)!=='tmilive'.$id)throw new DomainException('Cancelación no autorizada.');
        if(($r['pilot_one_euro']??false)===true&&!isset($r['pilot_notifications_stopped_at']))throw new DomainException('Detén primero los avisos del piloto.');
        if(isset($r['cancellation_in_progress']))return;
        tmiLiveAppointmentRule($r,$p['action'],$p['requested_at']);
        if($r['start']<=$now)throw new DomainException('Cita iniciada; revisión manual.');
        foreach($r['notification_jobs']??[] as $job)if(($job['status']??null)==='attempted')throw new DomainException('Hay avisos en curso.');
        $r['cancellation_in_progress']=$now;
        return;
    }
    throw new DomainException('Reserva no encontrada.');
}
function tmiLiveCancelFinish(array &$r,int $now):void{
    if(!isset($r['cancellation_in_progress'])||$r['status']!=='paid')throw new DomainException('Cancelación no iniciada.');
    $r['appointment_history'][]=['action'=>$r['appointment_request']['action'],'at'=>$now,'request'=>$r['appointment_request']];
    $r['appointment_status']='cancelled';$r['calendar_status']='cancelled_verified';
    $r['refund_review']='pending';
    foreach($r['notification_jobs']??[] as $type=>$job)if(($job['status']??null)==='pending')$r['notification_jobs'][$type]['status']='skipped';
    $r['cancellation_notice']=($r['pilot_one_euro']??false)===true?'pilot_suppressed':'pending';
    if($r['cancellation_notice']==='pending')$r['notification_jobs']['cancel']=['status'=>'pending','due'=>$now];
    $r['cancelled_appointment_at']=$now;
    unset($r['meet'],$r['appointment_request'],$r['cancellation_in_progress']);
}
function tmiLiveCancelPilot(string $id):void{
    tmiLiveLedgerStore(function(array &$rows)use($id){tmiLiveCancelPrepare($rows,$id,time());});
    // A durable marker survives any remote failure; the slot remains blocked until verification.
    tmiLiveLedgerStore(function(array &$rows)use($id){
        foreach($rows as &$r)if($r['id']===$id){
            tmiLiveCancelPrepare($rows,$id,time());
            $token=tmiLiveCalendarAccess();$path='/calendars/primary/events/tmilive'.$id;
            [$code,$ev]=tmiGoogleApi($path,'GET',$token);
            if($code===200&&($ev['status']??null)!=='cancelled'){
                tmiLiveCalendarVerify($r,$ev);
                if(!empty($ev['attendees']))throw new DomainException('Evento con asistentes; revisión manual.');
                [$deleted,$ignored]=tmiGoogleApi($path.'?sendUpdates=none','DELETE',$token);
                if(!in_array($deleted,[204,410],true))throw new DomainException('Google no confirmó la eliminación.');
                [$code,$ev]=tmiGoogleApi($path,'GET',$token);
            }
            if(!in_array($code,[404,410],true)&&!($code===200&&($ev['id']??null)==='tmilive'.$id&&($ev['status']??null)==='cancelled'))throw new DomainException('Cancelación no verificada; el horario sigue bloqueado.');
            tmiLiveCancelFinish($r,time());return;
        }
        throw new DomainException('Reserva no encontrada.');
    });
}
function tmiLiveCancelPilotTest():int{
    $now=2000000000;$id=str_repeat('a',24);
    $r=['id'=>$id,'status'=>'paid','pilot_one_euro'=>true,'pilot_notifications_stopped_at'=>$now,'google_event'=>'tmilive'.$id,'start'=>$now+172800,'end'=>$now+178200,'capture'=>'CAPTURE1234'];
    $rows=[$r];tmiLiveAppointmentRequest($rows,$id,'cancel_provider',$now,null);
    tmiLiveCancelPrepare($rows,$id,$now);
    if(!tmiLiveBlocks($rows[0],$now))throw new LogicException('Premature release');
    tmiLiveCancelPrepare($rows,$id,$now+1);
    tmiLiveCancelFinish($rows[0],$now+1);
    if(tmiLiveBlocks($rows[0],$now)||$rows[0]['status']!=='paid'||$rows[0]['capture']!==$r['capture']||$rows[0]['refund_review']!=='pending')throw new LogicException('Cancellation test');
    return 5;
}
function tmiLiveAppointmentRequestTest():int{
    $now=2000000000;$id=str_repeat('a',24);$r=['id'=>$id,'status'=>'paid','start'=>$now+172800,'end'=>$now+178200,'capture'=>'CAPTURE1234'];
    $n=0;$check=function(bool $v)use(&$n){if(!$v)throw new LogicException('Request test');$n++;};
    $reject=function(callable $f)use(&$n){try{$f();}catch(DomainException $e){$n++;return;}throw new LogicException('Invalid request accepted');};
    $rows=[$r];$new=$r['start']+86400;
    $p=tmiLiveAppointmentRequest($rows,$id,'reschedule',$now,$new);
    $check($p['state']==='pending_review'&&$p['new_end']===$new+5400);
    $check($rows[0]['start']===$r['start']&&$rows[0]['capture']===$r['capture']);
    $reject(function()use($rows,$id,$now){tmiLiveAppointmentRequest($rows,$id,'cancel_provider',$now,null);});
    tmiLiveAppointmentWithdrawRequest($rows,$id,$now);$check(!isset($rows[0]['appointment_request']));
    $reject(function()use($r,$id,$now,$new){$rows=[$r];tmiLiveAppointmentRequest($rows,$id,'reschedule',$now,$new,[['start'=>$new,'end'=>$new+60]]);});
    $reject(function()use($r,$id,$now,$new){$rows=[$r];tmiLiveAppointmentRequest($rows,$id,'reschedule',$now+1,$new);});
    $rows=[$r];$p=tmiLiveAppointmentRequest($rows,$id,'cancel_provider',$now,null);$check($p['manual_review']&&!$p['automatic_refund']&&$rows[0]['status']==='paid');
    return $n;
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
