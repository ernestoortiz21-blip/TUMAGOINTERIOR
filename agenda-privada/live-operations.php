<?php
declare(strict_types=1);
// Server-side orchestration, not exposed by any controller until release review.
if(!defined('DIR_PRIVATE')||!function_exists('tmiLiveLedgerStore')){http_response_code(404);exit;}
function tmiLiveFind(array $rows,string $id):array{
    foreach($rows as $r)if($r['id']===$id)return $r;
    throw new DomainException('Reserva no encontrada.');
}
function tmiLiveOrderResult(array &$rows,string $id,array $response,int $now):array{
    $order=$response['id']??null;
    if(!is_string($order)||!preg_match('/^[A-Z0-9]{8,40}$/D',$order)||!in_array($response['status']??null,['CREATED','PAYER_ACTION_REQUIRED'],true))throw new DomainException('Orden no confirmada.');
    $approval='';
    foreach($response['links']??[] as $l)if(in_array($l['rel']??null,['approve','payer-action'],true)&&is_string($l['href']??null)&&tmiLiveTransportApproval($l['href'])){$approval=$l['href'];break;}
    if($approval==='')throw new DomainException('Enlace de pago no confirmado.');
    foreach($rows as &$r)if($r['id']===$id){
        if($r['status']!=='held'||($r['expires']??0)<=$now||isset($r['order']))throw new DomainException('Retención no disponible.');
        $r['order']=$order;$r['approval']=$approval;$r['status']='order_created';
        tmiLiveLedgerValidate($rows);return $r;
    }
    throw new DomainException('Reserva no encontrada.');
}
function tmiLiveClaimCapture(array &$rows,string $id,array $approved,string $merchant,int $now,array $busy):array{
    foreach($rows as &$r)if($r['id']===$id){
        if($r['status']!=='order_created'||($r['expires']??0)<=$now)throw new DomainException('Captura no autorizada o ya iniciada.');
        $unit=tmiLiveOrderUnit($approved,$r);
        $status=$approved['status']??'UNKNOWN';
        if(!is_string($status)||!preg_match('/^[A-Z_]{1,40}$/D',$status))$status='UNKNOWN';
        if($status!=='APPROVED')throw new DomainException('PayPal: estado de orden '.$status.'. No se ha iniciado una nueva captura.');
        $payee=$unit['payee']['merchant_id']??null;
        if(!is_string($payee)||$merchant===''||!hash_equals($merchant,$payee))throw new DomainException('PayPal: orden APPROVED, pero identificador de comercio '.(is_string($payee)&&$payee!==''?'no coincide':'ausente').'. Captura bloqueada.');
        if(!tmiLiveSlotFree($rows,$busy,$r['start'],$r['end'],$now,$id))throw new DomainException('Horario no disponible.');
        $r['status']='capture_pending';$r['capture_started_at']=$now;return $r;
    }
    throw new DomainException('Reserva no encontrada.');
}
function tmiLiveFinalize(array &$rows,string $id,array $response,string $merchant,int $now):string{
    $result=tmiLiveLedgerReconcile($rows,$id,$response,$merchant);
    foreach($rows as &$r)if($r['id']===$id){
        if(!isset($r['notification_jobs'])&&$r['start']>$now)$r['notification_jobs']=tmiLiveNotificationPlan($r,$now);
        $r['calendar_status']??='pending';return $result;
    }
    throw new RuntimeException('Reservation not found');
}
function tmiLiveCreateOperation(string $id):array{
    tmiLiveTransportPermit(tmiLiveTransportConfig());
    // Hold the ledger lock across the order request; stable request ID prevents duplicate creation within PayPal's retention window.
    return tmiLiveLedgerStore(function(array &$rows)use($id){
        $r=tmiLiveFind($rows,$id);
        if($r['status']==='order_created'&&($r['expires']??0)>time())return $r;
        if($r['status']!=='held'||($r['expires']??0)<=time())throw new DomainException('Retención no disponible.');
        $response=tmiLiveTransportPost($r,'create');
        return tmiLiveOrderResult($rows,$id,$response,time());
    });
}
function tmiLiveMarkRejected(array &$rows,string $id,array $order,string $merchant,int $now,string $source):void{
    foreach($rows as &$r)if($r['id']===$id){
        if($r['status']!=='capture_pending'||isset($r['capture']))throw new DomainException('Estado no apto para cierre de rechazo.');
        $u=tmiLiveOrderUnit($order,$r);
        if($merchant===''||($u['payee']['merchant_id']??null)!==$merchant||!in_array($order['status']??null,['APPROVED','CREATED','PAYER_ACTION_REQUIRED','VOIDED'],true)||!empty($u['payments']['captures'])||!empty($u['payments']['authorizations']))throw new DomainException('Resultado no concluyente. Se mantiene la revisión.');
        $r['status']='cancelled';$r['closed_at']=$now;$r['closure_reason']='pilot_payer_rejected';$r['closure_paypal_status']=$order['status'];$r['rejection_source']=$source;
        return;
    }
    throw new DomainException('Reserva no encontrada.');
}
function tmiLiveCaptureOperation(string $id):string{
    $cfg=tmiLiveTransportConfig();tmiLiveTransportPermit($cfg);
    $merchant=$cfg['merchant_id']??'';
    $r=tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFind($rows,$id));
    // GET is read-only and always precedes any capture. No second POST for an uncertain capture.
    $approved=tmiLiveTransportGet($r['order']??'');
    if(($approved['status']??null)==='COMPLETED')return tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFinalize($rows,$id,$approved,$merchant,time()));
    if($r['status']!=='order_created')throw new DomainException('Captura en revisión; no se repetirá automáticamente.');
    $claimed=tmiLiveLedgerStore(function(array &$rows)use($id,$approved,$merchant){
        $fresh=tmiLiveFind($rows,$id);
        $busy=tmiLiveRequireGoogleBusy($fresh['start'],$fresh['end']);
        return tmiLiveClaimCapture($rows,$id,$approved,$merchant,time(),$busy);
    });
    try{$response=tmiLiveTransportPost($claimed,'capture');}
    catch(TmiLivePayerCannotPay $e){
        $fresh=tmiLiveTransportGet($claimed['order']);
        if(($fresh['status']??null)==='COMPLETED')return tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFinalize($rows,$id,$fresh,$merchant,time()));
        tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveMarkRejected($rows,$id,$fresh,$merchant,time(),'paypal_422'));
        throw new DomainException('Pago rechazado por PayPal. No se confirmó la cita. Selecciona otro medio en una nueva reserva.');
    }
    return tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFinalize($rows,$id,$response,$merchant,time()));
}
// Read-only recovery of previously initiated captures, never a new capture.
function tmiLiveRecoveryRun():array{
    if(PHP_SAPI!=='cli')throw new DomainException('Solo CLI.');
    $cfg=tmiLiveTransportConfig();$merchant=$cfg['merchant_id']??'';
    if(!is_string($merchant)||!preg_match('/^[A-Z0-9]{8,40}$/D',$merchant))throw new DomainException('Comercio no configurado.');
    $counts=['reconciled'=>0,'pending'=>0,'errors'=>0];
    $r=tmiLiveLedgerStore(function(array &$rows){
        $now=time();$eligible=[];
        foreach($rows as $i=>$row)if($row['status']==='capture_pending'&&($row['recovery_attempt_at']??0)<=$now-300)$eligible[]=$i;
        usort($eligible,fn($a,$b)=>($rows[$a]['recovery_attempt_at']??0)<=>($rows[$b]['recovery_attempt_at']??0));
        if(!$eligible)return null;
        $i=$eligible[0];$rows[$i]['recovery_attempt_at']=$now;return $rows[$i];
    });
    if($r===null)return $counts;
    try{
        $response=tmiLiveTransportGet($r['order']);
        if(($response['status']??null)!=='COMPLETED'){$counts['pending']++;return $counts;}
        tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFinalize($rows,$r['id'],$response,$merchant,time()));
        $counts['reconciled']++;
    }catch(Throwable $e){$counts['errors']++;}
    return $counts;
}
function tmiLiveOperationsSelfTest():int{
    $n=0;$now=2000000000;$id=str_repeat('a',24);
    $r=['id'=>$id,'environment'=>'live','service'=>'tarot','price_cents'=>3000,'start'=>$now+172800,'end'=>$now+178200,'status'=>'held','expires'=>$now+1200];
    $check=function(bool $v)use(&$n){if(!$v)throw new LogicException('Operation test failed');$n++;};
    $reject=function(callable $fn)use(&$n){try{$fn();}catch(DomainException $e){$n++;return;}throw new LogicException('Invalid operation accepted');};
    $rows=[$r];$o=['id'=>'ORDER123456','status'=>'CREATED','links'=>[['rel'=>'approve','href'=>'https://www.paypal.com/checkoutnow']]];
    $check(tmiLiveOrderResult($rows,$id,$o,$now)['status']==='order_created');
    $reject(function()use($rows,$id,$o,$now){tmiLiveOrderResult($rows,$id,$o,$now);});
    $u=['reference_id'=>$id,'amount'=>['currency_code'=>'EUR','value'=>'30.00'],'payee'=>['merchant_id'=>'MERCHANT123']];
    $approved=['id'=>'ORDER123456','status'=>'APPROVED','purchase_units'=>[$u]];
    $reject(function()use($rows,$id,$approved,$now){tmiLiveClaimCapture($rows,$id,$approved,'MERCHANT123',$now+1200,[]);});
    $reject(function()use($rows,$id,$approved,$now,$r){tmiLiveClaimCapture($rows,$id,$approved,'MERCHANT123',$now,[['start'=>$r['start'],'end'=>$r['end']]]);});
    $reject(function()use($rows,$id,$approved,$now){tmiLiveClaimCapture($rows,$id,$approved,'OTHER12345',$now,[]);});
    $check(tmiLiveClaimCapture($rows,$id,$approved,'MERCHANT123',$now,[])['status']==='capture_pending');
    $reject(function()use($rows,$id,$approved,$now){tmiLiveClaimCapture($rows,$id,$approved,'MERCHANT123',$now,[]);});
    $u['payments']=['captures'=>[['id'=>'CAPTURE1234','status'=>'COMPLETED','amount'=>['currency_code'=>'EUR','value'=>'30.00']]]];
    $done=['id'=>'ORDER123456','status'=>'COMPLETED','purchase_units'=>[$u]];
    $check(tmiLiveFinalize($rows,$id,$done,'MERCHANT123',$now)==='paid');
    $check(count($rows[0]['notification_jobs'])===3&&$rows[0]['calendar_status']==='pending');
    $copy=$rows;$check(tmiLiveFinalize($rows,$id,$done,'MERCHANT123',$now)==='already_paid'&&$rows===$copy);
    return $n;
}
