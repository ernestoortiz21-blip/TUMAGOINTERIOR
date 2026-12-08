<?php
declare(strict_types=1);
// Production payment primitives. No public controller, no live orders or capture in this release.
if(!defined('DIR_PRIVATE')||!defined('TMI_SERVICE_PRICES_CENTS')){http_response_code(404);exit;}
function tmiLiveExpectedAmount(array $reservation):string{
    $service=$reservation['service']??null;
    $cents=$reservation['price_cents']??null;
    if(($reservation['environment']??null)!=='live'||!is_string($service)||!isset(TMI_SERVICE_PRICES_CENTS[$service])||!is_int($cents)||(($reservation['pilot_one_euro']??false)===true?($service!=='tarot'||$cents!==100):$cents!==TMI_SERVICE_PRICES_CENTS[$service]))throw new DomainException('Tarifa o entorno incorrectos.');
    return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
}
function tmiLiveOrderPayload(array $reservation):array{
    $id=$reservation['id']??null;
    if(!is_string($id)||!preg_match('/^[a-f0-9]{24}$/D',$id))throw new DomainException('Referencia incorrecta.');
    $amount=tmiLiveExpectedAmount($reservation);
    return ['intent'=>'CAPTURE','purchase_units'=>[['reference_id'=>$id,'custom_id'=>$id,'invoice_id'=>'TMI-'.$id,'description'=>(($reservation['pilot_one_euro']??false)===true?'Prueba privada de reserva':(($reservation['checkout_channel']??null)==='commercial'?'Sesión privada · Tu Mago Interior':SERVICES[$reservation['service']][0])),'amount'=>['currency_code'=>'EUR','value'=>$amount]]]];
}
function tmiLiveOrderUnit(array $order,array $reservation):array{
    $expected=tmiLiveOrderPayload($reservation);
    $id=$reservation['order']??null;
    $units=$order['purchase_units']??null;
    if(!is_string($id)||!preg_match('/^[A-Z0-9]{8,40}$/D',$id)||($order['id']??null)!==$id||!is_array($units)||count($units)!==1||!is_array($units[0]??null))throw new DomainException('Orden incorrecta.');
    $u=$units[0];
    if(($u['reference_id']??null)!==$reservation['id']||($u['amount']['currency_code']??null)!=='EUR'||($u['amount']['value']??null)!==$expected['purchase_units'][0]['amount']['value'])throw new DomainException('Referencia o importe incorrecto.');
    return $u;
}
function tmiLiveVerifiedCapture(array $order,array $reservation,string $merchant):string{
    if($merchant===''||!preg_match('/^[A-Z0-9]{8,40}$/D',$merchant))throw new DomainException('Comercio no configurado.');
    $unit=tmiLiveOrderUnit($order,$reservation);
    $caps=$unit['payments']['captures']??null;
    if(($order['status']??null)!=='COMPLETED'||($unit['payee']['merchant_id']??null)!==$merchant||!is_array($caps)||count($caps)!==1||!is_array($caps[0]??null))throw new DomainException('Captura no verificada.');
    $c=$caps[0];$id=$c['id']??null;
    if(($c['status']??null)!=='COMPLETED'||($c['amount']['currency_code']??null)!=='EUR'||($c['amount']['value']??null)!==tmiLiveExpectedAmount($reservation)||!is_string($id)||!preg_match('/^[A-Z0-9]{8,40}$/D',$id))throw new DomainException('Captura o importe incorrecto.');
    return $id;
}
// Stable operation identifiers for later server-side PayPal-Request-Id headers.
function tmiLiveRequestId(string $id,string $operation):string{
    if(!preg_match('/^[a-f0-9]{24}$/D',$id)||!in_array($operation,['create','capture'],true))throw new DomainException('Operación incorrecta.');
    return 'live-'.$operation.'-'.$id;
}
function tmiLiveContractSelfTest():int{
    $count=0;
    $reject=function(callable $fn)use(&$count){try{$fn();}catch(DomainException $e){$count++;return;}throw new RuntimeException('Negative case accepted');};
    foreach(['tarot'=>'30.00','tarot-15'=>'15.00','tarot-30'=>'25.00','tarot-45'=>'30.00','registros'=>'65.00','umbral'=>'60.00'] as $s=>$amount){
        $r=['id'=>str_repeat('a',24),'environment'=>'live','service'=>$s,'price_cents'=>TMI_SERVICE_PRICES_CENTS[$s],'order'=>'ORDER123456'];
        $o=['id'=>$r['order'],'status'=>'COMPLETED','purchase_units'=>[['reference_id'=>$r['id'],'amount'=>['currency_code'=>'EUR','value'=>$amount],'payee'=>['merchant_id'=>'MERCHANT123'],'payments'=>['captures'=>[['id'=>'CAPTURE1234','status'=>'COMPLETED','amount'=>['currency_code'=>'EUR','value'=>$amount]]]]]]];
        if(tmiLiveOrderPayload($r)['purchase_units'][0]['amount']['value']!==$amount||tmiLiveVerifiedCapture($o,$r,'MERCHANT123')!=='CAPTURE1234')throw new RuntimeException('Positive case failed');$count++;
        $bad=$r;$bad['price_cents']=100;$reject(fn()=>tmiLiveOrderPayload($bad));
        $bad=$r;$bad['environment']='sandbox';$reject(fn()=>tmiLiveOrderPayload($bad));
        $bad=$o;$bad['purchase_units'][0]['payments']['captures'][0]['amount']['value']='1.00';$reject(fn()=>tmiLiveVerifiedCapture($bad,$r,'MERCHANT123'));
        $bad=$o;$bad['purchase_units'][0]['payments']['captures'][0]['status']='PENDING';$reject(fn()=>tmiLiveVerifiedCapture($bad,$r,'MERCHANT123'));
        $bad=$o;$bad['purchase_units'][0]['reference_id']=str_repeat('b',24);$reject(fn()=>tmiLiveVerifiedCapture($bad,$r,'MERCHANT123'));
        $reject(fn()=>tmiLiveVerifiedCapture($o,$r,'OTHER12345'));
    }
    $pilot=['id'=>str_repeat('c',24),'environment'=>'live','service'=>'tarot','price_cents'=>100,'pilot_one_euro'=>true];
    if(tmiLiveExpectedAmount($pilot)!=='1.00')throw new RuntimeException('Pilot amount');$count++;
    $bad=$pilot;$bad['service']='registros';$reject(fn()=>tmiLiveExpectedAmount($bad));
    $bad=$pilot;$bad['price_cents']=3000;$reject(fn()=>tmiLiveExpectedAmount($bad));
    return $count;
}
