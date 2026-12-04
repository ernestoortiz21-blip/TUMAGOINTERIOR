<?php
declare(strict_types=1);
// Production calendar writes remain gated; diagnostic is read-only.
if(!defined('DIR_PRIVATE')||!function_exists('tmiLiveLedgerStore')){http_response_code(404);exit;}
function tmiLiveCalendarBody(array $r):array{
    tmiLiveExpectedAmount($r);
    if(($r['status']??null)!=='paid'||!is_string($r['capture']??null)||!preg_match('/^[A-Z0-9]{8,40}$/D',$r['capture'])||!is_string($r['id']??null)||!preg_match('/^[a-f0-9]{24}$/D',$r['id'])||!is_int($r['start']??null)||!is_int($r['end']??null)||$r['end']-$r['start']!==SERVICES[$r['service']][1]*60)throw new DomainException('Reserva pagada válida requerida.');
    return ['id'=>'tmilive'.$r['id'],'summary'=>'Tu Mago Interior · Sesión reservada','description'=>'Referencia: '.$r['id'],'start'=>['dateTime'=>gmdate('Y-m-d\TH:i:s\Z',$r['start']),'timeZone'=>'Europe/Madrid'],'end'=>['dateTime'=>gmdate('Y-m-d\TH:i:s\Z',$r['end']),'timeZone'=>'Europe/Madrid'],'transparency'=>'opaque','visibility'=>'private','reminders'=>['useDefault'=>false,'overrides'=>[]],'extendedProperties'=>['private'=>['tmi_ref'=>$r['id'],'tmi_environment'=>'live']],'conferenceData'=>['createRequest'=>['requestId'=>'tmilive-'.$r['id'],'conferenceSolutionKey'=>['type'=>'hangoutsMeet']]]];
}
function tmiLiveCalendarVerify(array $r,array $ev):array{
    $body=tmiLiveCalendarBody($r);
    if(($ev['id']??null)!==$body['id']||($ev['extendedProperties']['private']['tmi_ref']??null)!==$r['id']||($ev['extendedProperties']['private']['tmi_environment']??null)!=='live'||($ev['status']??null)!=='confirmed'||($ev['transparency']??'opaque')!=='opaque'||strtotime((string)($ev['start']['dateTime']??''))!==$r['start']||strtotime((string)($ev['end']['dateTime']??''))!==$r['end'])throw new DomainException('Evento de producción no verificado.');
    $meet=$ev['hangoutLink']??'';
    $valid=is_string($meet)&&tmiGoogleMeetValid($meet);
    return ['google_event'=>$body['id'],'calendar_status'=>$valid?'meet_ready':(($ev['conferenceData']['createRequest']['status']['statusCode']??'')==='failure'?'meet_failed':'meet_pending'),'meet'=>$valid?$meet:''];
}
function tmiLiveCalendarAccess():string{
    $d=tmiGoogleState(fn(array &$v)=>$v);
    if(empty($d['live_events_enabled'])||empty($d['busy_enabled']))throw new DomainException('Autoriza primero los eventos de producción en Google Calendar.');
    return tmiGoogleAccess($d);
}
function tmiLiveCalendarDiagnose():void{
    $token=tmiLiveCalendarAccess();
    [$status,$ev]=tmiGoogleApi('/calendars/primary/events?maxResults=1&fields=kind','GET',$token);
    if($status!==200||($ev['kind']??null)!=='calendar#events')throw new DomainException('Google no confirmó el acceso a eventos del calendario principal.');
}
function tmiLiveCalendarSync(string $id):array{
    tmiLiveTransportPermit(tmiLiveTransportConfig());
    return tmiLiveLedgerStore(function(array &$rows)use($id){
        $r=tmiLiveFind($rows,$id);if(($r['appointment_status']??'scheduled')!=='scheduled'||(isset($r['cancellation_in_progress'])||isset($r['reschedule_in_progress'])))throw new DomainException('Cita no sincronizable.');$body=tmiLiveCalendarBody($r);
        if($r['start']<=time())throw new DomainException('Cita pasada; revisión manual.');
        $token=tmiLiveCalendarAccess();
        $path='/calendars/primary/events/'.$body['id'];
        [$status,$ev]=tmiGoogleApi($path,'GET',$token);
        if($status===404){
            if(isset($r['google_event']))throw new DomainException('Evento previamente registrado no encontrado; revisión manual.');
            if(tmiGoogleBusyOverlap(tmiGoogleBusyQuery($token,$r['start'],$r['end']),$r['start'],$r['end']))throw new DomainException('Horario ocupado tras el pago; revisión manual.');
            [$status,$ev]=tmiGoogleApi('/calendars/primary/events?conferenceDataVersion=1&sendUpdates=none','POST',$token,$body);
            if($status===409)[$status,$ev]=tmiGoogleApi($path,'GET',$token);
        }
        if($status<200||$status>=300)throw new DomainException('Google no confirmó la cita.');
        $result=tmiLiveCalendarVerify($r,$ev);
        foreach($rows as &$row)if($row['id']===$id){foreach($result as $k=>$v)$row[$k]=$v;return $result;}
        throw new RuntimeException('Reservation not found');
    });
}
function tmiLiveCalendarSelfTest():int{
    $r=['id'=>str_repeat('a',24),'environment'=>'live','service'=>'tarot','price_cents'=>3000,'status'=>'paid','capture'=>'CAPTURE1234','start'=>2000000000,'end'=>2000005400];
    $n=0;$check=function(bool $v)use(&$n){if(!$v)throw new LogicException('Calendar test failed');$n++;};
    $reject=function(callable $fn)use(&$n){try{$fn();}catch(DomainException $e){$n++;return;}throw new LogicException('Invalid calendar event accepted');};
    $b=tmiLiveCalendarBody($r);
    $check($b===tmiLiveCalendarBody($r));$check($b['transparency']==='opaque'&&$b['visibility']==='private');
    $check(!isset($b['attendees'])&&$b['extendedProperties']['private']['tmi_environment']==='live');
    $check(strtotime($b['start']['dateTime'])===$r['start']);
    $bad=$r;$bad['status']='capture_pending';$reject(fn()=>tmiLiveCalendarBody($bad));
    $ev=$b;$ev['status']='confirmed';$check(tmiLiveCalendarVerify($r,$ev)['calendar_status']==='meet_pending');
    $ev['hangoutLink']='https://meet.google.com/abc-defg-hij';$check(tmiLiveCalendarVerify($r,$ev)['calendar_status']==='meet_ready');
    $bad=$ev;$bad['transparency']='transparent';$reject(fn()=>tmiLiveCalendarVerify($r,$bad));
    $bad=$ev;$bad['extendedProperties']['private']['tmi_ref']=str_repeat('b',24);$reject(fn()=>tmiLiveCalendarVerify($r,$bad));
    $bad=$ev;$bad['start']['dateTime']=gmdate('Y-m-d\TH:i:s\Z',$r['start']+60);$reject(fn()=>tmiLiveCalendarVerify($r,$bad));
    $bad=$ev;$bad['hangoutLink']='https://example.com';$check(tmiLiveCalendarVerify($r,$bad)['meet']==='');
    $bad=$ev;$bad['status']='cancelled';$reject(fn()=>tmiLiveCalendarVerify($r,$bad));
    return $n;
}
