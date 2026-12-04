<?php
declare(strict_types=1);
if(!defined('TMI_AGENDA_INTERNAL')||TMI_AGENDA_INTERNAL!==true){http_response_code(404);exit;}
function tmiCommercialSessionStart():void{
    if(session_status()!==PHP_SESSION_NONE)throw new DomainException('Sesión independiente requerida.');
    ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');ini_set('session.use_trans_sid','0');
    session_name('TMI_BOOKING_CUSTOMER');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/reservas/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    if(!session_start())throw new RuntimeException('Session');
    $_SESSION['csrf']??=bin2hex(random_bytes(32));
}
function tmiCommercialCsrf(array $session,string $token):void{
    if(!is_string($session['csrf']??null)||!preg_match('/^[a-f0-9]{64}$/D',$token)||!hash_equals($session['csrf'],$token))throw new DomainException('Solicitud no válida. Actualiza la página.');
}
function tmiCommercialSessionReference(array &$s,int $now):string{
    // Do not replace an unresolved payment simply by revisiting the form.
    if(isset($s['binding']))throw new DomainException('Consulta primero el estado de tu reserva anterior.');
    if(!isset($s['checkout_id'])){
        $s['checkout_id']=bin2hex(random_bytes(12));$s['checkout_created_at']=$now;
    }
    if(!is_string($s['checkout_id'])||!preg_match('/^[a-f0-9]{24}$/D',$s['checkout_id']))throw new DomainException('Referencia de sesión inválida.');
    return $s['checkout_id'];
}
function tmiCommercialSessionBind(array &$s,array $row,int $now):void{
    if(($s['checkout_id']??null)!==($row['id']??null))throw new DomainException('Referencia ajena a la sesión.');
    $b=tmiCommercialBinding($row,$now);
    if(isset($s['binding'])&&($s['binding']['order']??null)!==$b['order'])throw new DomainException('Orden incompatible con la sesión.');
    $s['binding']=$b;
}
// Recover only a reference already held in the same server-side customer session.
function tmiCommercialRecoverBinding(array &$s,array $row,int $now):void{
    if(!is_int($s['checkout_created_at']??null)||$s['checkout_created_at']>$now||$now-$s['checkout_created_at']>86400||($s['checkout_id']??null)!==($row['id']??null)||($row['checkout_channel']??null)!=='commercial'||!is_string($row['id']??null)||!preg_match('/^[a-f0-9]{24}$/D',$row['id'])||!is_string($row['order']??null)||!preg_match('/^[A-Z0-9]{8,40}$/D',$row['order'])||!in_array($row['status']??null,['order_created','capture_pending','paid','cancelled'],true))throw new DomainException('No se pudo recuperar la reserva.');
    if(isset($s['binding'])){
        if(($s['binding']['id']??null)!==$row['id']||($s['binding']['order']??null)!==$row['order'])throw new DomainException('Referencia incompatible.');
        return;
    }
    $s['binding']=['id'=>$row['id'],'order'=>$row['order'],'expires'=>$s['checkout_created_at']+86400];
}
function tmiCommercialSessionRow(array $s):?array{
    $id=$s['checkout_id']??null;
    if(!is_string($id)||!preg_match('/^[a-f0-9]{24}$/D',$id))return null;
    return tmiLiveLedgerStore(function(array &$rows)use($id){
        foreach($rows as $r)if($r['id']===$id){
            if(($r['checkout_channel']??null)!=='commercial')throw new DomainException('Referencia incompatible.');
            return $r;
        }
        return null;
    });
}
function tmiCommercialReceipt(array $s,string $token,int $now):array{
    $b=$s['binding']??[];
    if(!is_array($b)||!is_string($b['id']??null)||!preg_match('/^[a-f0-9]{24}$/D',$b['id']))throw new DomainException('No se pudo identificar la reserva.');
    $r=tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFind($rows,$b['id']));
    tmiLiveReturnBinding($b,$r,$token,$now);
    if(($r['checkout_channel']??null)!=='commercial')throw new DomainException('Reserva comercial requerida.');
    $state=tmiLiveReturnState($r,$now);
    // Only the minimum receipt fields, no contact details or provider credentials.
    return $state+['reference'=>strtoupper(substr($r['id'],0,12)),'service'=>$r['service'],'amount'=>tmiLiveExpectedAmount($r),'start'=>$r['start'],'end'=>$r['end'],'zone'=>isset(TMI_ZONES[$r['consultant']['zone']??''])?$r['consultant']['zone']:'Europe/Madrid','meet'=>$state['meet_ready']?$r['meet']:null];
}
function tmiCommercialSessionSelfTest():int{
    $now=2000000000;$s=['csrf'=>str_repeat('a',64)];$n=0;
    tmiCommercialCsrf($s,$s['csrf']);$n++;
    $reject=function(callable $fn)use(&$n){try{$fn();}catch(DomainException $e){$n++;return;}throw new LogicException('Invalid session accepted');};
    $reject(fn()=>tmiCommercialCsrf($s,str_repeat('b',64)));
    $id=tmiCommercialSessionReference($s,$now);
    if(tmiCommercialSessionReference($s,$now+1)!==$id)throw new LogicException('Unstable reference');$n++;
    $r=['id'=>$id,'checkout_channel'=>'commercial','status'=>'order_created','expires'=>$now+1200,'order'=>'ORDER123456'];
    $bad=$r;$bad['id']=str_repeat('b',24);$reject(function()use($s,$bad,$now){tmiCommercialSessionBind($s,$bad,$now);});
    tmiCommercialSessionBind($s,$r,$now);
    if($s['binding']['order']!==$r['order'])throw new LogicException('Binding');$n++;
    $reject(function()use($s,$now){tmiCommercialSessionReference($s,$now);});
    $bad=$r;$bad['order']='OTHER12345';$reject(function()use($s,$bad,$now){tmiCommercialSessionBind($s,$bad,$now);});
    $recovery=['checkout_id'=>$id,'checkout_created_at'=>$now-60];
    $paid=$r;$paid['status']='paid';tmiCommercialRecoverBinding($recovery,$paid,$now);
    if($recovery['binding']['order']!==$r['order'])throw new LogicException('Recovery');$n++;
    $old=['checkout_id'=>$id,'checkout_created_at'=>$now-86401];
    $reject(function()use($old,$paid,$now){tmiCommercialRecoverBinding($old,$paid,$now);});
    $foreign=$paid;$foreign['checkout_channel']='pilot';$reject(function()use($recovery,$foreign,$now){tmiCommercialRecoverBinding($recovery,$foreign,$now);});
    $other=$paid;$other['order']='OTHER12345';$reject(function()use($recovery,$other,$now){tmiCommercialRecoverBinding($recovery,$other,$now);});
    return $n;
}
