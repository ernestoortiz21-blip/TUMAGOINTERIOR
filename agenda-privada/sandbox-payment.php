<?php
declare(strict_types=1);
const TMI_PAYPAL_BASE='https://api-m.sandbox.paypal.com';
const TMI_PAYPAL_RETURN='https://tumagointerior.es/agenda-privada/?step=payment';
function tmiPayConfig(): array {
    $file = DIR_PRIVATE . '/config.json';
    if (!is_file($file) || !is_readable($file)) throw new RuntimeException('CONFIG_NOT_READABLE');
    $raw = @file_get_contents($file);
    if ($raw === false) throw new RuntimeException('CONFIG_NOT_READABLE');
    try { $c = json_decode($raw, true, 16, JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { throw new RuntimeException('CONFIG_JSON_INVALID'); }
    if (!is_array($c) || ($c['environment'] ?? '') !== 'sandbox') throw new RuntimeException('SANDBOX_REQUIRED');
    foreach (['paypal_client_id','paypal_client_secret'] as $k) {
        if (!is_string($c[$k] ?? null) || strlen($c[$k]) < 15 || strlen($c[$k]) > 300 || str_starts_with($c[$k], 'PEGAR_') || preg_match('/\s/', $c[$k])) throw new RuntimeException('CREDENTIALS_MISSING');
    }
    if (!extension_loaded('curl')) throw new RuntimeException('CURL_MISSING');
    return $c;
}
function tmiPayRequest(string $path, string $method, array $headers, ?string $body = null, ?array $basic = null): array {
    $ch = curl_init(TMI_PAYPAL_BASE . $path);
    if (!$ch) throw new RuntimeException('CURL_INIT');
    $opts = [CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>25,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2];
    if ($body !== null) $opts[CURLOPT_POSTFIELDS] = $body;
    if ($basic !== null) { $opts[CURLOPT_HTTPAUTH]=CURLAUTH_BASIC; $opts[CURLOPT_USERPWD]=$basic[0].':'.$basic[1]; }
    curl_setopt_array($ch,$opts);
    $raw=curl_exec($ch); $code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    if ($raw===false) throw new RuntimeException('PAYPAL_NETWORK');
    if ($code<200 || $code>=300) throw new RuntimeException('PAYPAL_HTTP_'.$code);
    $data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new RuntimeException('PAYPAL_RESPONSE');
    return $data;
}
function tmiPayToken(array $c): string {
    $r=tmiPayRequest('/v1/oauth2/token','POST',['Accept: application/json','Content-Type: application/x-www-form-urlencoded'],'grant_type=client_credentials',[$c['paypal_client_id'],$c['paypal_client_secret']]);
    if (empty($r['access_token']) || !is_string($r['access_token'])) throw new RuntimeException('TOKEN_MISSING');
    return $r['access_token'];
}

function tmiPayGet(string $id):array{
 if(!preg_match('/^[A-Z0-9]{8,40}$/D',$id))throw new RuntimeException('ORDER');
 return tmiPayRequest('/v2/checkout/orders/'.$id,'GET',['Authorization: Bearer '.tmiPayToken(tmiPayConfig()),'Accept: application/json']);
}
function tmiPayApproval(string $u):bool{
 return parse_url($u,PHP_URL_SCHEME)==='https'&&in_array(parse_url($u,PHP_URL_HOST),['www.sandbox.paypal.com','sandbox.paypal.com'],true)&&parse_url($u,PHP_URL_USER)===null&&parse_url($u,PHP_URL_PASS)===null&&parse_url($u,PHP_URL_PORT)===null;
}
function tmiPayCreate(array $r):array{
 $payload=['intent'=>'CAPTURE','purchase_units'=>[['reference_id'=>$r['id'],'description'=>'PRUEBA SANDBOX - '.SERVICES[$r['service']][0],'amount'=>['currency_code'=>'EUR','value'=>'1.00']]],'payment_source'=>['paypal'=>['experience_context'=>['shipping_preference'=>'NO_SHIPPING','user_action'=>'PAY_NOW','return_url'=>TMI_PAYPAL_RETURN.'&result=approved','cancel_url'=>TMI_PAYPAL_RETURN.'&result=cancelled']]]];
 $o=tmiPayRequest('/v2/checkout/orders','POST',['Authorization: Bearer '.tmiPayToken(tmiPayConfig()),'Content-Type: application/json','PayPal-Request-Id: create-'.$r['id'],'Prefer: return=representation'],json_encode($payload,JSON_THROW_ON_ERROR));
 $id=$o['id']??'';if(!is_string($id)||!preg_match('/^[A-Z0-9]{8,40}$/D',$id))throw new RuntimeException('ORDER');
 foreach($o['links']??[] as $l)if(in_array($l['rel']??'',['approve','payer-action'],true)&&is_string($l['href']??null)&&tmiPayApproval($l['href']))return ['order'=>$id,'approval'=>$l['href']];
 throw new RuntimeException('ORDER');
}
function tmiPayUnit(array $o,array $r):array{
 $u=$o['purchase_units'][0]??[];
 if(($o['id']??null)!==$r['order']||count($o['purchase_units']??[])!==1||($u['reference_id']??null)!==$r['id'])throw new RuntimeException('MISMATCH');
 return $u;
}
function tmiPayAmount(array $a):bool{return ($a['currency_code']??null)==='EUR'&&($a['value']??null)==='1.00';}
function tmiPayExpired(array $r):bool{return $r['kind']==='hold'&&empty($r['capture_started'])&&($r['expires']??0)<=time();}
function tmiPayFind(array $rows,string $id):?array{foreach($rows as $r)if($r['id']===$id)return $r;return null;}
function tmiPayActiveId():string{$id=$_SESSION['payment_id']??'';return is_string($id)&&preg_match('/^[a-f0-9]{24}$/D',$id)?$id:'';}
function tmiPayContinue(string $id):never{
 $r=tmiPreviewStore(fn(array &$rows)=>tmiPayFind($rows,$id));
 if(!$r||$r['kind']!=='hold'||tmiPayExpired($r)||!empty($r['capture_started']))throw new DomainException('La retención ya no admite un nuevo pago.');
 try{
  if(empty($r['order'])){
   $order=tmiPayCreate($r);
   $r=tmiPreviewStore(function(array &$rows)use($id,$order){
    foreach($rows as &$row)if($row['id']===$id&&$row['kind']==='hold'&&!tmiPayExpired($row)&&empty($row['capture_started'])){
     if(!empty($row['order'])&&$row['order']!==$order['order'])throw new RuntimeException('MISMATCH');
     $row=array_merge($row,$order);return $row;
    }throw new RuntimeException('EXPIRED');
   });
  }
  if(!tmiPayApproval($r['approval']??''))throw new RuntimeException('ORDER');
 }catch(Throwable $e){throw new DomainException('No se pudo abrir PayPal Sandbox. Puedes reintentar o cancelar la retención.');}
 tmiPreviewRedirect(date('Y-m-d',$r['start']),$r['service'],'book','payment');
}
function tmiPayVerify(string $id):never{
 $r=tmiPreviewStore(fn(array &$rows)=>tmiPayFind($rows,$id));
 if(!$r||!in_array($r['kind'],['hold','paid'],true)||empty($r['order']))throw new DomainException('No hay una orden disponible.');
 if($r['kind']==='paid'){tmiConfirmationSyncPaid($id);$_SESSION['receipt']=$id;unset($_SESSION['payment_id']);tmiPreviewRedirect(date('Y-m-d',$r['start']),$r['service'],'book','receipt');}
 if(tmiPayExpired($r))throw new DomainException('La retención ha caducado. No se realizará la captura.');
 try{$o=tmiPayGet($r['order']);$u=tmiPayUnit($o,$r);}catch(Throwable $e){throw new DomainException('No se pudo consultar la orden. Reintenta la verificación.');}
 if(!in_array($o['status']??'',['APPROVED','COMPLETED'],true))throw new DomainException('La orden todavía no está aprobada.');
 if(($o['status']??'')==='APPROVED'&&!tmiPayAmount($u['amount']??[]))throw new DomainException('Importe incorrecto.');
 $r=tmiPreviewStore(function(array &$rows)use($id,$o){
  foreach($rows as &$row)if($row['id']===$id){
   if($row['kind']==='paid')return $row;
   if($row['kind']!=='hold'||tmiPayExpired($row))throw new DomainException('La retención ha caducado.');
   if(empty($row['capture_started'])&&($o['status']??'')==='APPROVED')tmiGoogleRequireFree($row['start'],$row['end']);
   $row['capture_started']=true;return $row;
  }throw new DomainException('No hay retención disponible.');
 });
 if($r['kind']!=='paid'){
  try{
   $o=tmiPayGet($r['order']);$u=tmiPayUnit($o,$r);
   if(($o['status']??'')==='APPROVED'){
    if(!tmiPayAmount($u['amount']??[]))throw new RuntimeException('MISMATCH');
    $o=tmiPayRequest('/v2/checkout/orders/'.$r['order'].'/capture','POST',['Authorization: Bearer '.tmiPayToken(tmiPayConfig()),'Content-Type: application/json','PayPal-Request-Id: capture-'.$r['id'],'Prefer: return=representation'],'{}');
    $u=tmiPayUnit($o,$r);
   }
   $caps=$u['payments']['captures']??[];$cap=$caps[0]??[];
   if(($o['status']??'')!=='COMPLETED'||count($caps)!==1||($cap['status']??'')!=='COMPLETED'||!tmiPayAmount($cap['amount']??[])||!is_string($cap['id']??null)||!preg_match('/^[A-Z0-9]{8,40}$/D',$cap['id']))throw new RuntimeException('PENDING_OR_MISMATCH');
   tmiPreviewStore(function(array &$rows)use($id,$cap){
    foreach($rows as &$row)if($row['id']===$id&&in_array($row['kind'],['hold','paid'],true)&&!empty($row['capture_started'])){
     if($row['kind']==='paid'&&($row['capture']??null)!==$cap['id'])throw new RuntimeException('MISMATCH');
     if($row['kind']!=='paid'){$row['kind']='paid';$row['capture']=$cap['id'];$row['paid_at']=time();tmiMailQueueInit($row,$row['paid_at']);}return;
    }throw new RuntimeException('STORAGE');
   });
  }catch(Throwable $e){throw new DomainException('Captura aún no verificada. El horario permanece bloqueado; vuelve a verificar. No inicies otro pago.');}
 }
 tmiConfirmationSyncPaid($id);$_SESSION['receipt']=$id;unset($_SESSION['payment_id']);tmiPreviewRedirect(date('Y-m-d',$r['start']),$r['service'],'book','receipt');
}
