<?php
declare(strict_types=1);
// Only included by authenticated agenda; no direct endpoint.
if(!defined('DIR_PRIVATE')){http_response_code(404);exit;}
const TMI_GOOGLE_REDIRECT='https://tumagointerior.es/agenda-privada/?step=google';
const TMI_GOOGLE_SCOPE='https://www.googleapis.com/auth/calendar.app.created';
function tmiGoogleConfig():array{
 $file=DIR_PRIVATE.'/google-oauth.json';
 if(!tmiPreviewPrivateMode($file,0600))throw new DomainException('Falta el archivo OAuth privado de Google con permisos 600.');
 $raw=@file_get_contents($file);if($raw===false)throw new DomainException('No se puede leer OAuth.');
 $cfg=json_decode($raw,true,16,JSON_THROW_ON_ERROR);$w=$cfg['web']??[];
 if(!is_string($w['client_id']??null)||!str_ends_with($w['client_id'],'.apps.googleusercontent.com')||!is_string($w['client_secret']??null)||strlen($w['client_secret'])<10||!in_array(TMI_GOOGLE_REDIRECT,$w['redirect_uris']??[],true))throw new DomainException('Credenciales OAuth o URL de retorno incorrectas.');
 return $w;
}
function tmiGoogleState(callable $fn):mixed{
 $file=DIR_PRIVATE.'/google-state.json';$lock=DIR_PRIVATE.'/google-state.lock';
 if(is_link($file)||is_link($lock))throw new RuntimeException('Google storage');
 $oldMask=umask(0077);
 try{$fp=@fopen($lock,'c+b');}finally{umask($oldMask);}
 if(!$fp)throw new RuntimeException('Google lock');
 try{
  clearstatcache(true,$lock);
  if(!tmiPreviewPrivateMode($lock,0600)||!flock($fp,LOCK_EX))throw new RuntimeException('Google lock');
  $data=[];if(file_exists($file)){if(!tmiPreviewPrivateMode($file,0600))throw new RuntimeException('Google permissions');$data=json_decode((string)file_get_contents($file),true,16,JSON_THROW_ON_ERROR);if(!is_array($data))throw new RuntimeException('Google storage');}
  $old=$data;$out=$fn($data);
  if($data!==$old){$tmp=tempnam(DIR_PRIVATE,'google-state-');if($tmp===false)throw new RuntimeException('Google storage');try{if(!chmod($tmp,0600))throw new RuntimeException('Google permissions');$json=json_encode($data,JSON_THROW_ON_ERROR);if(file_put_contents($tmp,$json)!==strlen($json)||!rename($tmp,$file))throw new RuntimeException('Google storage');}finally{if(file_exists($tmp))@unlink($tmp);}}
  return $out;
 }finally{flock($fp,LOCK_UN);fclose($fp);}
}
function tmiGoogleStatus():array{
 $configured=false;$d=[];try{tmiGoogleConfig();$configured=true;$d=tmiGoogleState(fn(array &$v)=>$v);}catch(Throwable $e){}
 return ['configured'=>$configured,'authorized'=>!empty($d['refresh']),'calendar'=>!empty($d['calendar'])];
}
function tmiGoogleHttp(string $url,string $method,array $headers,?string $body=null):array{
 $ch=curl_init($url);if(!$ch)throw new RuntimeException('Google network');
 $opts=[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2];
 if($body!==null)$opts[CURLOPT_POSTFIELDS]=$body;
 curl_setopt_array($ch,$opts);$raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
 if($raw===false)throw new RuntimeException('Google network');
 if($status===204&&$raw==='')return [$status,[]];
 $r=json_decode($raw,true,32,JSON_THROW_ON_ERROR);return [$status,is_array($r)?$r:[]];
}
function tmiGoogleTokenRequest(array $p):array{
 [$status,$r]=tmiGoogleHttp('https://oauth2.googleapis.com/token','POST',['Content-Type: application/x-www-form-urlencoded','Accept: application/json'],http_build_query($p));
 if($status!==200||!is_string($r['access_token']??null))throw new DomainException('Google no autorizó la conexión. Comprueba las credenciales o renueva la autorización.');
 return $r;
}
const TMI_GOOGLE_BUSY_SCOPE='https://www.googleapis.com/auth/calendar.freebusy';
const TMI_GOOGLE_LIVE_SCOPE='https://www.googleapis.com/auth/calendar.events.owned';
const TMI_GOOGLE_ANALYTICS_SCOPE='https://www.googleapis.com/auth/analytics.readonly';
function tmiGoogleAuthorize(bool $busy=false,bool $live=false,bool $analytics=false):void{
 if($live)$busy=true;
 $c=tmiGoogleConfig();$state=bin2hex(random_bytes(32));$v=bin2hex(random_bytes(32));
 $_SESSION['google_oauth']=['state'=>$state,'verifier'=>$v,'expires'=>time()+600,'busy'=>$busy,'live'=>$live,'analytics'=>$analytics];
 $_SESSION['google_auth_url']='https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(['client_id'=>$c['client_id'],'redirect_uri'=>TMI_GOOGLE_REDIRECT,'response_type'=>'code','scope'=>$analytics?TMI_GOOGLE_ANALYTICS_SCOPE:TMI_GOOGLE_SCOPE.($busy?' '.TMI_GOOGLE_BUSY_SCOPE:'').($live?' '.TMI_GOOGLE_LIVE_SCOPE:''),'access_type'=>'offline','prompt'=>'consent','state'=>$state,'code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$v,true)),'+/','-_'),'='),'code_challenge_method'=>'S256']);
}
function tmiGoogleCallback():void{
 $p=$_SESSION['google_oauth']??[];unset($_SESSION['google_oauth'],$_SESSION['google_auth_url']);
 $state=tmiPreviewQuery('state');$code=tmiPreviewQuery('code');
 if(!is_string($p['state']??null)||!hash_equals($p['state'],$state)||($p['expires']??0)<time()||$code===''||strlen($code)>4096)throw new DomainException('Autorización no completada o caducada. Vuelve a iniciar la conexión.');
 $c=tmiGoogleConfig();
 $r=tmiGoogleTokenRequest(['client_id'=>$c['client_id'],'client_secret'=>$c['client_secret'],'code'=>$code,'code_verifier'=>$p['verifier'],'redirect_uri'=>TMI_GOOGLE_REDIRECT,'grant_type'=>'authorization_code']);
 if(!empty($p['analytics'])){
  if(!is_string($r['refresh_token']??null)||$r['refresh_token']===''||!in_array(TMI_GOOGLE_ANALYTICS_SCOPE,explode(' ',(string)($r['scope']??'')),true))throw new DomainException('Google no concedió acceso persistente a Analytics.');
  [$status,$report]=tmiGoogleHttp('https://analyticsdata.googleapis.com/v1beta/properties/567524109:runRealtimeReport','POST',['Authorization: Bearer '.$r['access_token'],'Content-Type: application/json'],json_encode(['metrics'=>[['name'=>'activeUsers']]],JSON_THROW_ON_ERROR));
  if($status!==200)throw new DomainException('Analytics no autorizó la propiedad de Tu Mago Interior. Comprueba el acceso de la cuenta y la API de datos.');
  tmiGoogleState(function(array &$d)use($r,$c){$d['analytics_refresh']=$r['refresh_token'];$d['analytics_client_hash']=hash('sha256',$c['client_id']);});
  $_SESSION['flash']='Google Analytics conectado y consulta en directo verificada. El calendario conserva su autorización anterior.';return;
 }
 if(!is_string($r['refresh_token']??null)||$r['refresh_token']===''||!in_array(TMI_GOOGLE_SCOPE,explode(' ',(string)($r['scope']??'')),true))throw new DomainException('Google no concedió acceso persistente al calendario de pruebas.');
 if(!empty($p['busy'])){
  if(!in_array(TMI_GOOGLE_BUSY_SCOPE,explode(' ',(string)($r['scope']??'')),true))throw new DomainException('Google no concedió el permiso de disponibilidad.');
  if(!empty($p['live'])&&!in_array(TMI_GOOGLE_LIVE_SCOPE,explode(' ',(string)($r['scope']??'')),true))throw new DomainException('Google no concedió el permiso de eventos propios.');
  $old=tmiGoogleState(fn(array &$d)=>$d);
  if(!empty($old['calendar'])){
   [$status,$cal]=tmiGoogleApi('/calendars/'.rawurlencode($old['calendar']),'GET',$r['access_token']);
   if($status!==200||($cal['id']??null)!==$old['calendar'])throw new DomainException('Usa la misma cuenta Google que creó el calendario de pruebas.');
  }
  tmiGoogleBusyQuery($r['access_token'],time(),time()+3600);
  tmiGoogleState(function(array &$d)use($r,$c,$old,$p){
   if($d!==$old)throw new DomainException('La configuración cambió. Repite la autorización.');
   $d['refresh']=$r['refresh_token'];$d['client_hash']=hash('sha256',$c['client_id']);$d['busy_enabled']=true;$d['live_events_enabled']=!empty($p['live']);
  });
  $_SESSION['flash']='Disponibilidad del calendario principal autorizada.';
 }else{
  tmiGoogleState(function(array &$d)use($r,$c){if(!empty($d['calendar'])||!empty($d['busy_enabled']))throw new DomainException('Ya hay una conexión vinculada. Usa la autorización de disponibilidad.');$d=['refresh'=>$r['refresh_token'],'client_hash'=>hash('sha256',$c['client_id'])];});
  $_SESSION['flash']='Google autorizado. Ahora crea el calendario secundario.';
 }
}
function tmiGoogleAccess(array $d):string{
 $c=tmiGoogleConfig();if(!is_string($d['refresh']??null)||($d['client_hash']??null)!==hash('sha256',$c['client_id']))throw new DomainException('Autoriza primero Google Calendar.');
 $r=tmiGoogleTokenRequest(['client_id'=>$c['client_id'],'client_secret'=>$c['client_secret'],'refresh_token'=>$d['refresh'],'grant_type'=>'refresh_token']);
 return $r['access_token'];
}
function tmiGoogleApi(string $path,string $method,string $token,?array $body=null):array{
 return tmiGoogleHttp('https://www.googleapis.com/calendar/v3'.$path,$method,['Authorization: Bearer '.$token,'Accept: application/json','Content-Type: application/json'],$body===null?null:json_encode($body,JSON_THROW_ON_ERROR));
}
function tmiGoogleCreateCalendar():void{
 // Set an attempt marker before the remote write; ambiguous failures must be reviewed manually.
 $d=tmiGoogleState(function(array &$v){if(!empty($v['calendar'])||!empty($v['creating']))throw new DomainException('Ya hay un calendario o una creación pendiente de revisión.');if(empty($v['refresh']))throw new DomainException('Autoriza Google primero.');$v['creating']=true;return $v;});
 try{$token=tmiGoogleAccess($d);[$status,$r]=tmiGoogleApi('/calendars','POST',$token,['summary'=>'Tu Mago Interior · Pruebas','description'=>'Reservas Sandbox. No usar para citas reales.','timeZone'=>'Europe/Madrid']);
 if($status<200||$status>=300||!is_string($r['id']??null))throw new RuntimeException('Calendar create');
 tmiGoogleState(function(array &$v)use($r){$v['calendar']=$r['id'];unset($v['creating']);});
 }catch(Throwable $e){throw new DomainException('Creación no verificada. Revisa Google Calendar antes de reintentar para evitar duplicados.');}
}
function tmiGoogleMeetValid(string $u):bool{return preg_match('#^https://meet\.google\.com/[a-z]{3}-[a-z]{4}-[a-z]{3}$#D',$u)===1;}
function tmiGoogleSync(array $r):void{
 if(($r['kind']??null)!=='paid'||!preg_match('/^[a-f0-9]{24}$/D',$r['id']))throw new DomainException('Solo pagos de prueba verificados.');
 $d=tmiGoogleState(fn(array &$v)=>$v);
 if(!is_string($d['calendar']??null)||$d['calendar']==='')throw new DomainException('Crea el calendario de pruebas primero.');
 $token=tmiGoogleAccess($d);$calendar=rawurlencode($d['calendar']);$eid='tmi'.$r['id'];
 // Google event IDs accept base32hex; t,m,i and hex digits are valid.
 $path='/calendars/'.$calendar.'/events/'.$eid;
 [$status,$ev]=tmiGoogleApi($path,'GET',$token);
 if($status===404){
  $body=['id'=>$eid,'summary'=>'[PRUEBA] '.(SERVICES[$r['service']][0]??'Encuentro'),'description'=>'Reserva ficticia Sandbox. Ref. '.strtoupper(substr($r['id'],0,12)).'. Sin consultante real.','start'=>['dateTime'=>gmdate('Y-m-d\TH:i:s\Z',$r['start']),'timeZone'=>'Europe/Madrid'],'end'=>['dateTime'=>gmdate('Y-m-d\TH:i:s\Z',$r['end']),'timeZone'=>'Europe/Madrid'],'transparency'=>'transparent','visibility'=>'private','reminders'=>['useDefault'=>false,'overrides'=>[]],'extendedProperties'=>['private'=>['tmi_ref'=>$r['id']]],'conferenceData'=>['createRequest'=>['requestId'=>'tmi-'.$r['id'],'conferenceSolutionKey'=>['type'=>'hangoutsMeet']]]];
  [$status,$ev]=tmiGoogleApi('/calendars/'.$calendar.'/events?conferenceDataVersion=1&sendUpdates=none','POST',$token,$body);
  if($status===409)[$status,$ev]=tmiGoogleApi($path,'GET',$token);
 }
 if($status<200||$status>=300||($ev['id']??null)!==$eid||($ev['extendedProperties']['private']['tmi_ref']??null)!==$r['id'])throw new DomainException('Google no confirmó el evento de prueba. Puedes volver a consultar sin crear otro.');
 $meet=$ev['hangoutLink']??'';$meet=is_string($meet)&&tmiGoogleMeetValid($meet)?$meet:'';
 $conference=$ev['conferenceData']['createRequest']['status']['statusCode']??'pending';
 tmiPreviewStore(function(array &$rows)use($r,$eid,$meet,$conference){foreach($rows as &$row)if($row['id']===$r['id']&&$row['kind']==='paid'){$row['google_event']=$eid;$row['google_status']=$meet!==''?'Meet disponible':($conference==='failure'?'Meet no generado':'Evento creado · Meet pendiente');if($meet!=='')$row['meet']=$meet;return;}throw new RuntimeException('Reserva no encontrada');});
}

function tmiGoogleBusyQuery(string $token,int $from,int $to):array{
 [$status,$response]=tmiGoogleApi('/freeBusy','POST',$token,[
  'timeMin'=>gmdate('Y-m-d\\TH:i:s\\Z',$from),'timeMax'=>gmdate('Y-m-d\\TH:i:s\\Z',$to),
  'timeZone'=>'Europe/Madrid','items'=>[['id'=>'primary']]
 ]);
 $calendars=$response['calendars']??null;
 if($status!==200||!is_array($calendars)||count($calendars)!==1)throw new DomainException('Google no confirmó la disponibilidad.');
 $calendar=reset($calendars);
 if(!is_array($calendar)||!empty($calendar['errors'])||!is_array($calendar['busy']??null))throw new DomainException('Google no confirmó la disponibilidad del calendario principal.');
 $out=[];
 foreach($calendar['busy'] as $period){
  if(!is_array($period)||!is_string($period['start']??null)||!is_string($period['end']??null))throw new DomainException('Respuesta de disponibilidad no válida.');
  $a=strtotime($period['start']);$b=strtotime($period['end']);
  if($a===false||$b===false||$b<=$a)throw new DomainException('Intervalo de disponibilidad no válido.');
  $out[]=['start'=>$a,'end'=>$b];
 }
 return $out;
}
function tmiGoogleBusyEnabled():bool{
 return tmiGoogleState(fn(array &$d)=>!empty($d['busy_enabled']));
}
function tmiGoogleBusy(int $from,int $to):array{
 $d=tmiGoogleState(fn(array &$d)=>$d);
 if(empty($d['busy_enabled']))return [];
 try{return tmiGoogleBusyQuery(tmiGoogleAccess($d),$from,$to);}
 catch(Throwable $e){throw new DomainException('Disponibilidad de Google no verificable. Reautoriza o inténtalo de nuevo.');}
}
function tmiGoogleBusyOverlap(array $busy,int $a,int $b):bool{
 foreach($busy as $r)if($r['start']<$b&&$r['end']>$a)return true;
 return false;
}
function tmiGoogleRequireFree(int $a,int $b):void{
 if(tmiGoogleBusyOverlap(tmiGoogleBusy($a,$b),$a,$b))throw new DomainException('Ese horario está ocupado en Google Calendar. Elige otro.');
}
