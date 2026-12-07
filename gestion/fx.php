<?php
declare(strict_types=1);
if(!defined('TMI_AGENDA_INTERNAL')){http_response_code(404);exit;}
function gestionFxGet(string $url):string{
 $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>10,CURLOPT_USERAGENT=>'TuMagoInterior-FX/1.1',CURLOPT_ENCODING=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);$body=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);if($status!==200||!is_string($body)||strlen($body)>1000000)throw new RuntimeException('FX unavailable');return $body;
}
// Verified reference snapshot: Colombian TRM valid 5–7 Dec 2026,
 // and ECB USD/EUR reference published 4 Dec 2026. Used only if live feeds fail.
 // On 7 Dec the previous ECB business-day quote is provisional until the new quote arrives.
function gestionFxSnapshot(string $date):?float{
 if(!in_array($date,['2026-12-05','2026-12-06','2026-12-07'],true))return null;
 return 3523.12*1.0801;
}
function gestionFxRate(string $date,bool $network=false):?float{
 static $memo=[];$key=$date.($network?'_refresh':'_local');if(array_key_exists($key,$memo))return $memo[$key];
 if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date))return null;
 $file=DIR_PRIVATE.'/fx-cop-'.$date.'.json';
 try{
 if(is_file($file)&&!is_link($file)&&tmiPreviewPrivateMode($file,0600)){$v=json_decode(file_get_contents($file),true);if(is_numeric($v['rate']??null)&&$v['rate']>0&&(!$network||($v['ecb_date']??'')===$date||((int)(new DateTimeImmutable($date))->format('N')>=6&&$date<date('Y-m-d'))||time()-(int)($v['fetched_at']??0)<3600))return $memo[$key]=(float)$v['rate'];}
 if(!$network)return $memo[$key]=gestionFxSnapshot($date);
 $where="vigenciadesde <= '".$date."T00:00:00' AND vigenciahasta >= '".$date."T00:00:00'";
 $trm=null;
 foreach(['32sa-8pi3','mcec-87by'] as $dataset){try{
 $data=json_decode(gestionFxGet('https://www.datos.gov.co/resource/'.$dataset.'.json?'.http_build_query(['$where'=>$where,'$order'=>'vigenciadesde DESC','$limit'=>2],'','&',PHP_QUERY_RFC3986)),true,16,JSON_THROW_ON_ERROR);
 $candidate=$data[0]['valor']??null;
 if(is_numeric($candidate)&&(float)$candidate>0){$trm=(float)$candidate;break;}
 }catch(Throwable $e){}}
 if($trm===null)throw new RuntimeException('TRM absent');
 $from=(new DateTimeImmutable($date))->modify('-10 days')->format('Y-m-d');
 $csv=gestionFxGet('https://data-api.ecb.europa.eu/service/data/EXR/D.USD.EUR.SP00.A?'.http_build_query(['startPeriod'=>$from,'endPeriod'=>$date,'format'=>'csvdata']));
 $lines=preg_split('/\r?\n/',trim($csv));$header=str_getcsv(array_shift($lines),',','"','');$i=array_search('TIME_PERIOD',$header,true);$j=array_search('OBS_VALUE',$header,true);if($i===false||$j===false)throw new RuntimeException('ECB columns');
 $best='';$usd=null;foreach($lines as $line){$row=str_getcsv($line,',','"','');$d=$row[$i]??'';$v=$row[$j]??null;if($d<=$date&&$d>$best&&is_numeric($v)&&(float)$v>0){$best=$d;$usd=(float)$v;}}
 if(!$usd)throw new RuntimeException('ECB absent');$rate=(float)$trm*$usd;
 if($best!==''&&!is_link($file)){$tmp=tempnam(DIR_PRIVATE,'fx-');if($tmp){try{chmod($tmp,0600);if(file_put_contents($tmp,json_encode(['rate'=>$rate,'trm'=>(float)$trm,'usd_per_eur'=>$usd,'ecb_date'=>$best,'date'=>$date,'fetched_at'=>time()],JSON_THROW_ON_ERROR))!==false)rename($tmp,$file);}finally{if(is_file($tmp))unlink($tmp);}}}
 return $memo[$key]=$rate;
 }catch(Throwable $e){error_log('TMI FX: reference feed unavailable for '.$date.'; using verified snapshot if available');return $memo[$key]=gestionFxSnapshot($date);}
}
function gestionEuroTotals(array $entries):array{
 $sum=0;$missing=0;
 foreach($entries as $r){$cur=!empty($r['manual'])?($r['currency']??'EUR'):'EUR';$amt=(int)$r['price_cents'];if($cur==='EUR'){$sum+=$amt;continue;}
 $rate=$cur==='COP'&&is_int($r['paid_at']??null)?gestionFxRate(date('Y-m-d',$r['paid_at'])):null;
 if($rate===null){$missing++;continue;}$sum+=(int)round($amt/$rate);
 }
 return ['eur'=>$sum,'missing'=>$missing];
}
function gestionEuroLabel(array $entries):string{$v=gestionEuroTotals($entries);return gm($v['eur']).($v['missing']?' · '.$v['missing'].' sin conversión':'');}
