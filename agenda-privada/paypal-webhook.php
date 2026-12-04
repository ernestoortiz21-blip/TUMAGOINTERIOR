<?php
declare(strict_types=1);
ini_set('display_errors','0');
umask(0077);
header('Content-Type: application/json');
header('Cache-Control: no-store');
function reply(int $code): never {http_response_code($code);echo json_encode(['accepted'=>$code===200]);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')reply(405);
function ppRequest(string $path,array $opts):array{
 $c=curl_init('https://api-m.paypal.com'.$path);
 try{
 curl_setopt_array($c,$opts+[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15]);
 $raw=curl_exec($c);$status=curl_getinfo($c,CURLINFO_HTTP_CODE);
 if(!is_string($raw)||$status<200||$status>=300)throw new RuntimeException('API');
 $r=json_decode($raw,true,32,JSON_THROW_ON_ERROR);if(!is_array($r))throw new RuntimeException('JSON');return $r;
 }finally{curl_close($c);}
}
try{
 $dir=__DIR__.'/../../.tmi-reservas';
 $file=$dir.'/paypal-live.json';
 if(!is_dir($dir)||is_link($dir)||((fileperms($dir)&0777)!==0700)||!is_file($file)||is_link($file)||((fileperms($file)&0777)!==0600))reply(503);
 $cfg=json_decode(file_get_contents($file),true,16,JSON_THROW_ON_ERROR);
 if(($cfg['environment']??null)!=='live'||!preg_match('/^[A-Z0-9-]{8,80}$/D',$cfg['webhook_id']??'')||!preg_match('/^[A-Z0-9]{8,40}$/D',$cfg['merchant_id']??''))reply(503);
 $raw=file_get_contents('php://input',false,null,0,131073);if(!is_string($raw)||strlen($raw)>131072)reply(413);
 $event=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
 $verify=['webhook_id'=>$cfg['webhook_id'],'webhook_event'=>$event];
 foreach(['auth_algo','cert_url','transmission_id','transmission_sig','transmission_time'] as $k){
 $v=$_SERVER['HTTP_PAYPAL_'.strtoupper($k)]??'';if(!is_string($v)||$v===''||strlen($v)>8192)reply(400);$verify[$k]=$v;
 }
 $token=ppRequest('/v1/oauth2/token',[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>'grant_type=client_credentials',CURLOPT_HTTPAUTH=>CURLAUTH_BASIC,CURLOPT_USERPWD=>$cfg['paypal_client_id'].':'.$cfg['paypal_client_secret'],CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded']])['access_token']??'';
 if(!is_string($token)||$token===''||preg_match('/[\r\n]/',$token))reply(503);
 $v=ppRequest('/v1/notifications/verify-webhook-signature',[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($verify,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Content-Type: application/json']]);
 if(($v['verification_status']??null)!=='SUCCESS')reply(403);
 if(($event['event_type']??null)!=='PAYMENT.CAPTURE.COMPLETED')reply(200);
 $r=$event['resource']??[];
 $id=$r['id']??'';$eid=$event['id']??'';$amount=$r['amount']['value']??'';
 if(!preg_match('/^[A-Z0-9]{8,40}$/D',$id)||!preg_match('/^[A-Z0-9-]{8,100}$/D',$eid)||($r['status']??null)!=='COMPLETED'||!preg_match('/^[0-9]{1,8}\.[0-9]{2}$/D',$amount)||($r['amount']['currency_code']??null)!=='EUR')reply(422);
 // A missing merchant is recorded as unconfirmed, never as an accepted booking payment.
 $merchant=$r['payee']['merchant_id']??null;
 if($merchant!==null&&$merchant!==$cfg['merchant_id'])reply(422);
 $journal=$dir.'/hosted-paypal-events.json';$lock=$journal.'.lock';
 if(is_link($journal)||is_link($lock))reply(503);
 $f=fopen($lock,'c');if(!$f||!flock($f,LOCK_EX))reply(503);
 try{
 $rows=is_file($journal)?json_decode(file_get_contents($journal),true,32,JSON_THROW_ON_ERROR):[];
 if(!is_array($rows))throw new RuntimeException('Journal');
 if(!isset($rows[$id])){
 if(count($rows)>=10000)throw new RuntimeException('Capacity');
 $rows[$id]=['capture_id'=>$id,'event_id'=>$eid,'amount'=>$amount,'currency'=>'EUR','merchant_verified'=>$merchant===$cfg['merchant_id'],'received_at'=>gmdate('c'),'order_id'=>substr((string)($r['supplementary_data']['related_ids']['order_id']??''),0,80),'reference'=>substr((string)($r['custom_id']??''),0,128),'state'=>'unmatched'];
 $tmp=tempnam($dir,'pp-event-');if(!$tmp)throw new RuntimeException('Temp');
 try{$data=json_encode($rows,JSON_THROW_ON_ERROR);if(file_put_contents($tmp,$data)!==strlen($data)||!chmod($tmp,0600)||!rename($tmp,$journal))throw new RuntimeException('Write');}finally{if(is_file($tmp))unlink($tmp);}
 }
 }finally{flock($f,LOCK_UN);fclose($f);}
 reply(200);
}catch(Throwable $e){reply(503);}
