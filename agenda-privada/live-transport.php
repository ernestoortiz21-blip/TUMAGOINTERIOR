<?php
declare(strict_types=1);
// Prepared transport: no controller calls monetary operations in this release.
if(!defined('DIR_PRIVATE')||!function_exists('tmiLiveOrderPayload')){http_response_code(404);exit;}
function tmiLiveTransportConfig():array{
    $file=DIR_PRIVATE.'/paypal-live.json';
    if(!is_file($file)||!tmiPreviewPrivateMode($file,0600))throw new DomainException('Configuración Live privada no disponible.');
    $raw=@file_get_contents($file);
    if($raw===false)throw new DomainException('Configuración no legible.');
    try{$cfg=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(Throwable $e){throw new DomainException('Configuración Live inválida.');}
    if(!is_array($cfg)||($cfg['environment']??null)!=='live'||!is_bool($cfg['payments_enabled']??null))throw new DomainException('Entorno Live inválido.');
    foreach(['paypal_client_id','paypal_client_secret'] as $k){
        $v=$cfg[$k]??null;
        if(!is_string($v)||strlen($v)<15||strlen($v)>300||preg_match('/\s/',$v)||str_starts_with($v,'PEGAR_'))throw new DomainException('Credenciales Live incompletas.');
    }
    return $cfg;
}
function tmiLiveTransportPermit(array $cfg):void{
    // Deliberate second release gate; cannot be enabled through configuration alone.
    if(($cfg['environment']??null)!=='live'||($cfg['payments_enabled']??null)!==true||!defined('TMI_LIVE_RELEASE_APPROVED')||TMI_LIVE_RELEASE_APPROVED!==true)throw new DomainException('Cobros reales bloqueados.');
}
function tmiLiveTransportSpec(array $r,string $operation):array{
    $payload=tmiLiveOrderPayload($r);
    $id=tmiLiveRequestId($r['id'],$operation);
    if($operation==='create'){
        if(($r['status']??null)!=='held'||isset($r['order']))throw new DomainException('Reserva no admite nueva orden.');
        // Funding-neutral order for the SDK: the buyer selects wallet or hosted card fields.
        $return=($r['checkout_channel']??null)==='commercial'?'https://tumagointerior.es/reservas/?step=return':'https://tumagointerior.es/agenda-privada/?step=live-return';
        $payload['application_context']=['shipping_preference'=>'NO_SHIPPING','user_action'=>'PAY_NOW','return_url'=>$return,'cancel_url'=>$return.'&cancel=1'];
        return ['path'=>'/v2/checkout/orders','request_id'=>$id,'body'=>json_encode($payload,JSON_THROW_ON_ERROR)];
    }
    if(($r['status']??null)!=='capture_pending'||!is_string($r['order']??null)||!preg_match('/^[A-Z0-9]{8,40}$/D',$r['order']))throw new DomainException('Captura no autorizada.');
    return ['path'=>'/v2/checkout/orders/'.$r['order'].'/capture','request_id'=>$id,'body'=>'{}'];
}
function tmiLiveTransportApproval(string $url):bool{
    return parse_url($url,PHP_URL_SCHEME)==='https'&&in_array(parse_url($url,PHP_URL_HOST),['www.paypal.com','paypal.com'],true)&&parse_url($url,PHP_URL_USER)===null&&parse_url($url,PHP_URL_PASS)===null&&parse_url($url,PHP_URL_PORT)===null;
}
final class TmiLivePayerCannotPay extends DomainException {}
function tmiLiveTransportPost(array $r,string $operation):array{
    $cfg=tmiLiveTransportConfig();tmiLiveTransportPermit($cfg);
    $spec=tmiLiveTransportSpec($r,$operation);
    $merchant=$cfg['merchant_id']??null;
    if(!is_string($merchant)||!preg_match('/^[A-Z0-9]{8,40}$/D',$merchant))throw new DomainException('Comercio no configurado.');
    // No implicit capture retry. Caller must reconcile the durable ledger before invoking.
    $request=function(string $path,array $headers,string $body,?array $basic=null):array{
        $ch=curl_init('https://api-m.paypal.com'.$path);
        if(!$ch)throw new RuntimeException('Live transport');
        try{
            $opts=[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2];
            if($basic!==null){$opts[CURLOPT_HTTPAUTH]=CURLAUTH_BASIC;$opts[CURLOPT_USERPWD]=$basic[0].':'.$basic[1];}
            if(!curl_setopt_array($ch,$opts))throw new RuntimeException('Live transport options');
            $raw=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
            if(is_string($raw)&&$code===422&&str_ends_with($path,'/capture')){
                $err=json_decode($raw,true);
                if(($err['name']??null)==='UNPROCESSABLE_ENTITY'&&count($err['details']??[])===1&&($err['details'][0]['issue']??null)==='PAYER_CANNOT_PAY')throw new TmiLivePayerCannotPay('PayPal rechazó el medio de pago.');
            }
            if($raw===false||$code<200||$code>=300)throw new RuntimeException('Live response uncertain');
            $out=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            if(!is_array($out))throw new RuntimeException('Live response invalid');
            return $out;
        }finally{curl_close($ch);}
    };
    $token=$request('/v1/oauth2/token',['Accept: application/json','Content-Type: application/x-www-form-urlencoded'],'grant_type=client_credentials',[$cfg['paypal_client_id'],$cfg['paypal_client_secret']])['access_token']??null;
    if(!is_string($token)||$token===''||preg_match('/[\r\n]/',$token))throw new RuntimeException('Live token invalid');
    return $request($spec['path'],['Authorization: Bearer '.$token,'Content-Type: application/json','PayPal-Request-Id: '.$spec['request_id'],'Prefer: return=representation'],$spec['body']);
}
function tmiLiveTransportGet(string $order):array{
    return tmiLiveTransportRead('orders',$order);
}
function tmiLiveTransportRead(string $kind,string $order):array{
    $prefix=match($kind){'orders'=>'/v2/checkout/orders/','captures'=>'/v2/payments/captures/','refunds'=>'/v2/payments/refunds/',default=>throw new DomainException('Consulta incorrecta.')};
    // Read-only reconciliation remains available when new payments are disabled.
    $cfg=tmiLiveTransportConfig();
    if(!preg_match('/^[A-Z0-9]{8,40}$/D',$order))throw new DomainException('Orden incorrecta.');
    $request=function(string $path,array $opts):array{
        $ch=curl_init('https://api-m.paypal.com'.$path);
        if(!$ch)throw new RuntimeException('Live transport');
        try{
            if(!curl_setopt_array($ch,$opts+[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]))throw new RuntimeException('Live transport options');
            $raw=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
            if($raw===false)throw new DomainException('PayPal: no se pudo establecer la conexión de consulta.');
            if($code<200||$code>=300){
                $err=json_decode($raw,true);
                $name=is_array($err)&&is_string($err['name']??null)&&preg_match('/^[A-Z_]{1,80}$/D',$err['name'])?$err['name']:'';
                $stage=$path==='/v1/oauth2/token'?'autenticación':'consulta de orden';
                throw new DomainException('PayPal '.$stage.': HTTP '.$code.($name!==''?' · '.$name:'').'. No se ha realizado ningún cobro.');
            }
            $out=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            if(!is_array($out))throw new RuntimeException('Live response invalid');
            return $out;
        }finally{curl_close($ch);}
    };
    $token=$request('/v1/oauth2/token',[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>'grant_type=client_credentials',CURLOPT_HTTPHEADER=>['Accept: application/json','Content-Type: application/x-www-form-urlencoded'],CURLOPT_HTTPAUTH=>CURLAUTH_BASIC,CURLOPT_USERPWD=>$cfg['paypal_client_id'].':'.$cfg['paypal_client_secret']])['access_token']??null;
    if(!is_string($token)||$token===''||preg_match('/[\r\n]/',$token))throw new RuntimeException('Live token invalid');
    return $request($prefix.$order,[CURLOPT_HTTPGET=>true,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Accept: application/json']]);
}
function tmiLiveTransportSelfTest():int{
    $n=0;
    $reject=function(callable $fn)use(&$n){try{$fn();}catch(DomainException $e){$n++;return;}throw new LogicException('Negative case accepted');};
    $r=['id'=>str_repeat('a',24),'environment'=>'live','service'=>'tarot','price_cents'=>3000,'status'=>'held'];
    $spec=tmiLiveTransportSpec($r,'create');
    if($spec['path']!=='/v2/checkout/orders'||json_decode($spec['body'],true)['purchase_units'][0]['amount']['value']!=='30.00')throw new LogicException('Create spec');$n++;
    if($spec!==tmiLiveTransportSpec($r,'create'))throw new LogicException('Unstable request');$n++;
    $reject(fn()=>tmiLiveTransportSpec($r,'capture'));
    $reject(fn()=>tmiLiveTransportSpec($r,'refund'));
    $r['status']='capture_pending';$r['order']='ORDER123456';
    $spec=tmiLiveTransportSpec($r,'capture');
    if($spec['path']!=='/v2/checkout/orders/ORDER123456/capture'||$spec['body']!=='{}')throw new LogicException('Capture spec');$n++;
    $reject(fn()=>tmiLiveTransportSpec($r,'create'));
    $reject(fn()=>tmiLiveTransportPermit(['environment'=>'live','payments_enabled'=>false]));
    $reject(fn()=>tmiLiveTransportPermit(['environment'=>'live','payments_enabled'=>true]));
    foreach(['https://www.paypal.com/checkoutnow'=>true,'https://www.sandbox.paypal.com/checkoutnow'=>false,'https://paypal.com.example.com/'=>false,'http://paypal.com/'=>false] as $url=>$valid){if(tmiLiveTransportApproval($url)!==$valid)throw new LogicException('Approval URL');$n++;}
    return $n;
}
