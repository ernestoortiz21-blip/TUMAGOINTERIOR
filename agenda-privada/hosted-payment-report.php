<?php
declare(strict_types=1);
if(!defined('DIR_PRIVATE')||!function_exists('tmiLiveTransportConfig')){http_response_code(404);exit;}
function tmiHostedReport(string $id=''):array{
 if($id!==''&&!preg_match('/^[A-Z0-9]{8,40}$/D',$id))throw new DomainException('Identificador incorrecto.');
 $cfg=tmiLiveTransportConfig();
 $request=function(string $path,array $opts):array{
 $c=curl_init('https://api-m.paypal.com'.$path);
 try{
 curl_setopt_array($c,$opts+[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25]);
 $raw=curl_exec($c);$code=(int)curl_getinfo($c,CURLINFO_HTTP_CODE);
 if($code===403)throw new DomainException('PayPal HTTP 403: permiso Transaction search no disponible todavía.');
 if(!is_string($raw)||$code<200||$code>=300)throw new DomainException('Consulta PayPal no completada (HTTP '.$code.').');
 $v=json_decode($raw,true,32,JSON_THROW_ON_ERROR);if(!is_array($v))throw new RuntimeException('JSON');return $v;
 }finally{curl_close($c);}
 };
 $token=$request('/v1/oauth2/token',[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>'grant_type=client_credentials',CURLOPT_HTTPAUTH=>CURLAUTH_BASIC,CURLOPT_USERPWD=>$cfg['paypal_client_id'].':'.$cfg['paypal_client_secret'],CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded']])['access_token']??'';
 if(!is_string($token)||$token===''||preg_match('/[\r\n]/',$token))throw new DomainException('Token no disponible.');
 $q=['start_date'=>gmdate('Y-m-d\TH:i:s\Z',time()-172800),'end_date'=>gmdate('Y-m-d\TH:i:s\Z'),'fields'=>'transaction_info','page_size'=>100,'page'=>1];
 if($id!=='')$q['transaction_id']=$id;
 $out=[];$pages=0;
 do{
 $v=$request('/v1/reporting/transactions?'.http_build_query($q,'','&',PHP_QUERY_RFC3986),[CURLOPT_HTTPGET=>true,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Accept: application/json']]);
 $pages=(int)($v['total_pages']??0);
 foreach(($v['transaction_details']??[]) as $row){
 $t=$row['transaction_info']??[];$a=$t['transaction_amount']??[];
 if(($a['currency_code']??'')!=='EUR'||(string)($a['value']??'')!=='1.00')continue;
 $out[]=['id'=>(string)($t['transaction_id']??''),'status'=>(string)($t['transaction_status']??''),'code'=>(string)($t['transaction_event_code']??''),'amount'=>'1.00 EUR','date'=>(string)($t['transaction_initiation_date']??''),'reference_present'=>!empty($t['invoice_id'])||!empty($t['custom_field'])];
 }
 $q['page']++;
 }while($q['page']<=min(5,$pages));
 return ['rows'=>$out,'truncated'=>$pages>5,'checked_at'=>gmdate('c')];
}
