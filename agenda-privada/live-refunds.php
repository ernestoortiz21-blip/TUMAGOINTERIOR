<?php
declare(strict_types=1);
if(!defined('DIR_PRIVATE')||!function_exists('tmiLiveTransportRead')){http_response_code(404);exit;}
function tmiLiveRefundVerify(array $r,array $order,array $capture,array $refund,string $merchant,string $refundId):void{
    if(($r['status']??null)!=='paid'||($r['appointment_status']??null)!=='cancelled'||($r['calendar_status']??null)!=='cancelled_verified'||!in_array($r['refund_review']??null,['pending','completed'],true)||!preg_match('/^[A-Z0-9]{8,40}$/D',$refundId))throw new DomainException('Reserva no disponible para conciliación.');
    $u=tmiLiveOrderUnit($order,$r);$caps=$u['payments']['captures']??[];
    $amount=['currency_code'=>'EUR','value'=>tmiLiveExpectedAmount($r)];
    if($merchant===''||($u['payee']['merchant_id']??null)!==$merchant||count($caps)!==1||($caps[0]['id']??null)!==$r['capture']||($capture['id']??null)!==$r['capture']||($capture['status']??null)!=='REFUNDED'||($capture['amount']['currency_code']??null)!==$amount['currency_code']||($capture['amount']['value']??null)!==$amount['value'])throw new DomainException('Captura íntegramente reembolsada no verificada.');
    if(($refund['id']??null)!==$refundId||($refund['status']??null)!=='COMPLETED'||($refund['amount']['currency_code']??null)!=='EUR'||($refund['amount']['value']??null)!==$amount['value'])throw new DomainException('Reembolso íntegro completado no verificado.');
    $linked=false;
    foreach($refund['links']??[] as $l)if(($l['rel']??null)==='up'&&in_array($l['href']??null,['https://api.paypal.com/v2/payments/captures/'.$r['capture'],'https://api-m.paypal.com/v2/payments/captures/'.$r['capture']],true))$linked=true;
    if(!$linked)throw new DomainException('PayPal no vincula este reembolso con la captura original.');
}
function tmiLiveRefundRecord(array &$rows,string $id,string $refundId,array $order,array $capture,array $refund,string $merchant,int $now):void{
    foreach($rows as $other)if($other['id']!==$id&&($other['refund_id']??null)===$refundId)throw new DomainException('Reembolso ya asociado.');
    foreach($rows as &$r)if($r['id']===$id){
        tmiLiveRefundVerify($r,$order,$capture,$refund,$merchant,$refundId);
        if(($r['refund_review']??null)==='completed'){
            if(($r['refund_id']??null)!==$refundId)throw new DomainException('Reembolso diferente ya registrado.');
            return;
        }
        $r['refund_id']=$refundId;$r['refund_review']='completed';$r['refund_verified_at']=$now;$r['refund_amount_cents']=$r['price_cents'];
        $r['appointment_history'][]=['action'=>'refund_verified','at'=>$now];
        return;
    }
    throw new DomainException('Reserva no encontrada.');
}
function tmiLiveRefundInspect(string $id,string $refundId):void{
    if(!preg_match('/^[A-Z0-9]{8,40}$/D',$refundId))throw new DomainException('Identificador de reembolso no válido.');
    $r=tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFind($rows,$id));
    if(($r['appointment_status']??null)!=='cancelled'||!in_array($r['refund_review']??null,['pending','completed'],true))throw new DomainException('Reserva no disponible para conciliación.');
    $cfg=tmiLiveTransportConfig();$merchant=$cfg['merchant_id']??'';
    $order=tmiLiveTransportGet($r['order']);$capture=tmiLiveTransportRead('captures',$r['capture']);$refund=tmiLiveTransportRead('refunds',$refundId);
    tmiLiveLedgerStore(function(array &$rows)use($id,$refundId,$order,$capture,$refund,$merchant){tmiLiveRefundRecord($rows,$id,$refundId,$order,$capture,$refund,$merchant,time());});
}
function tmiLiveRefundSelfTest():int{
    $id=str_repeat('a',24);$rid='REFUND123456';$merchant='MERCHANT123';$now=2000000000;
    $r=['id'=>$id,'environment'=>'live','service'=>'tarot','price_cents'=>3000,'status'=>'paid','appointment_status'=>'cancelled','calendar_status'=>'cancelled_verified','refund_review'=>'pending','order'=>'ORDER123456','capture'=>'CAPTURE1234'];
    $amount=['currency_code'=>'EUR','value'=>'30.00'];
    $o=['id'=>$r['order'],'purchase_units'=>[['reference_id'=>$id,'amount'=>$amount,'payee'=>['merchant_id'=>$merchant],'payments'=>['captures'=>[['id'=>$r['capture']]]]]]];
    $c=['id'=>$r['capture'],'status'=>'REFUNDED','amount'=>$amount];
    $f=['id'=>$rid,'status'=>'COMPLETED','amount'=>$amount,'links'=>[['rel'=>'up','href'=>'https://api-m.paypal.com/v2/payments/captures/'.$r['capture']]]];
    $rows=[$r];tmiLiveRefundRecord($rows,$id,$rid,$o,$c,$f,$merchant,$now);
    if($rows[0]['refund_review']!=='completed'||$rows[0]['status']!=='paid'||$rows[0]['capture']!==$r['capture'])throw new LogicException('Refund record');
    $copy=$rows;tmiLiveRefundRecord($rows,$id,$rid,$o,$c,$f,$merchant,$now+1);if($copy!==$rows)throw new LogicException('Refund idempotency');
    $n=2;foreach(['status','amount','links'] as $k){$bad=$f;$bad[$k]=match($k){'status'=>'PENDING','amount'=>['currency_code'=>'EUR','value'=>'1.00'],'links'=>[]};try{tmiLiveRefundVerify($r,$o,$c,$bad,$merchant,$rid);}catch(DomainException $e){$n++;continue;}throw new LogicException('Invalid refund accepted');}
    $bad=$c;$bad['status']='PARTIALLY_REFUNDED';try{tmiLiveRefundVerify($r,$o,$bad,$f,$merchant,$rid);}catch(DomainException $e){return $n+1;}throw new LogicException('Partial refund accepted as full');
}
