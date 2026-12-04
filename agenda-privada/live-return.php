<?php
declare(strict_types=1);
// Return handling primitives. No public payment endpoint enabled by this release.
if(!defined('DIR_PRIVATE')||!function_exists('tmiLiveCaptureOperation')){http_response_code(404);exit;}
function tmiLiveReturnBinding(array $binding,array $r,string $token,int $now):void{
    if(!is_string($binding['id']??null)||!is_string($binding['order']??null)||!is_int($binding['expires']??null)||$binding['expires']<$now||!preg_match('/^[A-Z0-9]{8,40}$/D',$token)||!hash_equals($binding['id'],$r['id']??'')||!hash_equals($binding['order'],$token)||!hash_equals($r['order']??'',$token)||($r['environment']??null)!=='live')throw new DomainException('No se pudo identificar la reserva. Contacta con nosotros antes de repetir el pago.');
}
function tmiLiveReturnState(array $r,int $now):array{
    tmiLiveExpectedAmount($r);
    $paid=($r['status']??null)==='paid'&&is_string($r['capture']??null)&&preg_match('/^[A-Z0-9]{8,40}$/D',$r['capture'])===1;
    $cancelled=($r['appointment_status']??null)==='cancelled';
    $changing=!empty($r['reschedule_in_progress'])||!empty($r['cancellation_in_progress']);
    $meet=$paid&&!$cancelled&&!$changing&&($r['calendar_status']??null)==='meet_ready'&&is_string($r['meet']??null)&&tmiGoogleMeetValid($r['meet']);
    $mail=$paid&&($r['notification_jobs']['confirm']['status']??null)==='accepted';
    $state=$paid?($cancelled?'cancelled':($changing?'review':($meet?'confirmed':'calendar_pending'))):match($r['status']??''){
        'capture_pending'=>'review',
        'held','order_created'=>(($r['expires']??0)>$now?'awaiting_payment':'expired'),
        'cancelled'=>'expired',
        default=>'review'
    };
    return ['state'=>$state,'paid'=>$paid,'meet_ready'=>$meet,'mail_accepted'=>$mail];
}
function tmiLiveReturnExecute(array $binding,string $token):array{
    tmiLiveTransportPermit(tmiLiveTransportConfig());
    $r=tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFind($rows,(string)($binding['id']??'')));
    tmiLiveReturnBinding($binding,$r,$token,time());
    if(in_array($r['status'],['order_created','capture_pending'],true)){
        // On uncertainty never claim success or automatically issue another capture.
        try{tmiLiveCaptureOperation($r['id']);}catch(DomainException $e){throw $e;}catch(Throwable $e){throw new DomainException('PayPal: resultado de verificación no confirmado. No repitas el pago; consulta el estado de la orden.');}
    }
    $fresh=tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFind($rows,$r['id']));
    tmiLiveReturnBinding($binding,$fresh,$token,time());
    return tmiLiveReturnState($fresh,time());
}
function tmiLiveReturnSelfTest():int{
    $now=2000000000;
    $r=['id'=>str_repeat('a',24),'environment'=>'live','service'=>'tarot','price_cents'=>3000,'status'=>'order_created','order'=>'ORDER123456','expires'=>$now+1200];
    $b=['id'=>$r['id'],'order'=>$r['order'],'expires'=>$now+86400];
    $n=0;$check=function(bool $v)use(&$n){if(!$v)throw new LogicException('Return test failed');$n++;};
    $reject=function(callable $fn)use(&$n){try{$fn();}catch(DomainException $e){$n++;return;}throw new LogicException('Invalid return accepted');};
    tmiLiveReturnBinding($b,$r,$r['order'],$now);$n++;
    $reject(fn()=>tmiLiveReturnBinding($b,$r,'OTHER12345',$now));
    $reject(fn()=>tmiLiveReturnBinding($b,$r,$r['order'],$now+86401));
    $bad=$b;$bad['id']=str_repeat('b',24);$reject(fn()=>tmiLiveReturnBinding($bad,$r,$r['order'],$now));
    $check(tmiLiveReturnState($r,$now)['state']==='awaiting_payment');
    $check(tmiLiveReturnState($r,$now+1200)['state']==='expired');
    $r['status']='capture_pending';$check(tmiLiveReturnState($r,$now)['state']==='review');
    $r['status']='paid';$r['capture']='CAPTURE1234';$check(tmiLiveReturnState($r,$now)['state']==='calendar_pending');
    $r['calendar_status']='meet_ready';$r['meet']='https://meet.google.com/abc-defg-hij';$check(tmiLiveReturnState($r,$now)['state']==='confirmed');
    $check(!tmiLiveReturnState($r,$now)['mail_accepted']);
    $r['notification_jobs']=['confirm'=>['status'=>'accepted']];$check(tmiLiveReturnState($r,$now)['mail_accepted']);
    $r['meet']='https://example.com';$check(tmiLiveReturnState($r,$now)['state']==='calendar_pending');
    $r['meet']='https://meet.google.com/abc-defg-hij';$r['appointment_status']='cancelled';
    $state=tmiLiveReturnState($r,$now);$check($state['state']==='cancelled'&&!$state['meet_ready']&&$state['paid']);
    unset($r['appointment_status']);$r['reschedule_in_progress']=['start'=>$now+3600];
    $state=tmiLiveReturnState($r,$now);$check($state['state']==='review'&&!$state['meet_ready']);
    return $n;
}
