<?php
declare(strict_types=1);
// Management UI: private, server-rendered, read-only projection of the existing ledger.
ini_set('display_errors','0');
umask(0077);
date_default_timezone_set('Europe/Madrid');
header('Cache-Control: no-store, private, max-age=0');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self'; manifest-src 'self'; script-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
define('TMI_AGENDA_INTERNAL',true);
require_once __DIR__.'/../agenda-privada/booking-core.php';
require_once __DIR__.'/../agenda-privada/security.php';
require_once __DIR__.'/../agenda-privada/live-payment-contract.php';
require_once __DIR__.'/../agenda-privada/live-ledger.php';
require_once __DIR__.'/../agenda-privada/consent-admin.php';
require_once __DIR__.'/../agenda-privada/consultant-dashboard.php';
require_once __DIR__.'/revision.php';
require_once __DIR__.'/manual.php';
require_once __DIR__.'/history-sync.php';
require_once __DIR__.'/fx.php';
require_once __DIR__.'/analytics.php';
require_once __DIR__.'/meet/ui.php';
function gh(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function gs(mixed $v):string{return is_string($v)?$v:'';}
function gm(int $c):string{return number_format($c/100,2,',','.').' €';}
function gu(array $q=[]):string{return '/gestion/index.php'.($q?'?'.http_build_query($q):'');}
function ga(string $step,array $q=[]):string{return '/agenda-privada/?'.http_build_query(['step'=>$step]+$q);}
function ggo():never{header('Location: '.gu(),true,303);exit;}
$ready=false;$auth=false;$error='';$rows=[];$docs=[];$readOk=false;
try{
 $f=DIR_PRIVATE.'/config.json';
 if(!tmiPreviewPrivateMode(DIR_PRIVATE,0700)||!is_file($f)||!tmiPreviewPrivateMode($f,0600))throw new RuntimeException();
 $cfg=json_decode((string)file_get_contents($f),true,16,JSON_THROW_ON_ERROR);
 $key=$cfg['sandbox_test_key']??null;
 if(($cfg['environment']??null)!=='sandbox'||!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key))throw new RuntimeException();
 unset($cfg);
 ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');ini_set('session.use_trans_sid','0');
 session_name('TMIGESTION');
 session_set_cookie_params(['lifetime'=>0,'path'=>'/gestion/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
 if(!session_start())throw new RuntimeException();
 $ready=true;$version=hash('sha256',$key);
 if(!hash_equals($version,gs($_SESSION['version']??null))){$_SESSION=['version'=>$version];session_regenerate_id(true);}
 $_SESSION['csrf']??=bin2hex(random_bytes(32));
 $auth=tmiAdminSessionFresh($_SESSION,time());
 if(!$auth&&isset($_SESSION['auth'])){$_SESSION=['version'=>$version,'csrf'=>bin2hex(random_bytes(32))];session_regenerate_id(true);}
 if($auth)$_SESSION['last_seen']=time();
 if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
  if(!hash_equals($_SESSION['csrf'],gs($_POST['csrf']??null)))throw new DomainException('Solicitud no válida. Actualiza la página.');
  $action=gs($_POST['action']??null);
  if($action==='logout'){
   $_SESSION=[];session_regenerate_id(true);session_destroy();
   setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>'/gestion/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);ggo();
  }
  if($action==='login'&&!$auth){
   if(time()<($_SESSION['next']??0))throw new DomainException('Espera unos segundos antes de reintentar.');
   $_SESSION['next']=time()+5;tmiAdminLoginLimit($key);
   if(!hash_equals($key,gs($_POST['key']??null)))throw new DomainException('Clave incorrecta.');
   session_regenerate_id(true);$_SESSION=['version'=>$version,'auth'=>true,'auth_at'=>time(),'last_seen'=>time(),'csrf'=>bin2hex(random_bytes(32))];ggo();
  }
  if($auth&&$action==='manual_reconcile'){try{$mid=manualReconcile($_POST);header('Location: '.gu(['p'=>'consultantes','id'=>$mid]),true,303);exit;}catch(DomainException $e){$error=$e->getMessage();}}elseif($auth&&$action==='manual_save'){try{$mid=manualSave($_POST);header('Location: '.gu(['p'=>'consultantes','id'=>$mid]),true,303);exit;}catch(Throwable $e){$error='No se pudo guardar: comprueba los datos, el horario o si ya está registrada.';}}else if($auth&&str_starts_with($action,'meet_'))meetAction($action,$_POST);
  if(in_array($action,['manual_save','manual_reconcile'],true)&&$auth){}else if($auth&&str_starts_with($action,'report_')){
   try{gestionReportAction($action,$_POST);}
   catch(Throwable $e){$error='No se pudo registrar la acción documental. Actualiza la revisión y comprueba el estado, el consentimiento y los datos introducidos.';}
  }else throw new DomainException('Operación no disponible.');
 }
}catch(DomainException $e){$error='No se pudo completar la solicitud. Comprueba la clave o vuelve a intentarlo en unos minutos.';}
catch(Throwable $e){$ready=false;$auth=false;$error='El acceso privado no está disponible.';}
unset($key);
$csrf=$ready?gs($_SESSION['csrf']??null):'';
if($auth&&$ready&&gs($_GET['p']??null)==='estadisticas'&&in_array(gs($_GET['ga_live']??null),['1','full'],true)){
 $mode=gs($_GET['ga_live']);$period=gs($_GET['periodo']??null);$today=new DateTimeImmutable('today');$from=match($period){'hoy'=>$today,'mes'=>$today->modify('first day of this month'),'anio'=>$today->setDate((int)$today->format('Y'),1,1),default=>$today->modify('monday this week')};
 $start=$from->format('Y-m-d');$end=$today->format('Y-m-d');$key='ga_'.$start.'_'.$end;$cached=$_SESSION[$key]??null;
 session_write_close();
 try{if($mode==='full'){
 header('Content-Type: text/html; charset=utf-8');
 if(is_array($cached)&&time()-($cached['at']??0)<300&&!empty($cached['history'])){$ga=$cached;}else{$ga=gestionGaData($start,$end);if(session_start()){$_SESSION[$key]=$ga;session_write_close();}}
 gestionGaRender($ga,$start,$end);
 }else{header('Content-Type: application/json; charset=utf-8');$ga=gestionGaRequest(gestionGaToken(),'runRealtimeReport',['metrics'=>[['name'=>'activeUsers']]]);echo json_encode(['users'=>(int)($ga['rows'][0]['metricValues'][0]['value']??0),'time'=>date('H:i:s')]);}}
 catch(Throwable $e){http_response_code(503);if($mode==='full')echo '<p class="notice error">No se pudo consultar Google Analytics. Revisa la autorización o reintenta.</p>';else echo json_encode(['error'=>'Sin conexión']);}exit;
}
if($auth&&$ready&&gs($_GET['sync_fx']??null)==='1'){
 header('Content-Type: application/json; charset=utf-8');
 $last=(int)($_SESSION['fx_sync_at']??0);
 if(time()-$last<300){echo json_encode(['ok'=>true,'changed'=>0]);exit;}
 $_SESSION['fx_sync_at']=time();session_write_close();
 try{$manual=manualStore(fn(array &$m)=>$m);$dates=[];foreach($manual as $r)if(($r['status']??'')==='paid'&&($r['currency']??'')==='COP'&&is_int($r['paid_at']??null))$dates[date('Y-m-d',$r['paid_at'])]=true;
 $dates=array_keys($dates);rsort($dates);$changed=0;$attempted=0;
 foreach($dates as $date){$before=gestionFxRate($date);$file=DIR_PRIVATE.'/fx-cop-'.$date.'.json';$fresh=is_file($file)&&!is_link($file)&&time()-filemtime($file)<3600;if($fresh)continue;if($attempted++>=2)break;$after=gestionFxRate($date,true);if($after!==null&&($before===null||abs($after-$before)>0.000001))$changed++;}
 echo json_encode(['ok'=>true,'changed'=>$changed]);}
 catch(Throwable $e){http_response_code(503);echo json_encode(['ok'=>false]);}exit;
}
if($auth&&$ready&&gs($_GET['sync_history']??null)==='1'){
 header('Content-Type: application/json; charset=utf-8');$id=gs($_GET['id']??null);
 if(!preg_match('/^[a-f0-9]{24}$/D',$id)){http_response_code(400);echo json_encode(['status'=>'invalid']);exit;}
 $last=(int)($_SESSION['history_sync_'.$id]??0);if(time()-$last<30){echo json_encode(['status'=>'throttled']);exit;}
 $_SESSION['history_sync_'.$id]=time();session_write_close();
 try{echo json_encode(tmiHistorySync($id));}catch(Throwable $e){http_response_code(503);echo json_encode(['status'=>'history_unavailable']);}exit;
}
if($auth&&$ready&&gs($_GET['sync_calendar']??null)==='1'){
 header('Content-Type: application/json; charset=utf-8');$last=(int)($_SESSION['manual_sync_at']??0);
 if(time()-$last<60){echo json_encode(['ok'=>true,'added'=>0]);exit;}
 $_SESSION['manual_sync_at']=time();session_write_close();
 try{$all=is_file(DIR_PRIVATE.'/calendar-live.json')?tmiLiveLedgerStore(fn(array &$r)=>$r):[];$commercial=array_values(array_filter($all,fn(array $r)=>($r['checkout_channel']??null)==='commercial'&&($r['pilot_one_euro']??false)===false));$n=manualCalendarImport($commercial);echo json_encode(['ok'=>true,'added'=>$n]);}
 catch(Throwable $e){http_response_code(503);echo json_encode(['ok'=>false,'error'=>'No se pudo sincronizar Calendar']);}exit;
}
if($auth&&$ready&&gs($_GET['p']??null)!=='sesiones'){
 try{
  $source=DIR_PRIVATE.'/calendar-live.json';
  $all=is_file($source)?tmiLiveLedgerStore(fn(array &$r)=>$r):[];
  $rows=array_values(array_filter($all,fn(array $r)=>($r['checkout_channel']??null)==='commercial'&&($r['pilot_one_euro']??false)===false));
  $manual=manualStore(fn(array &$m)=>$m);$meetRows=[];try{$meetRows=meetStore(fn(array &$m)=>$m);}catch(Throwable $e){}
  foreach($manual as $mr)$rows[]=tmiDocumentCaseNormalize($mr);
  $docs=tmiConsultantDashboardRows($rows);unset($all);
  foreach($docs as &$doc){foreach($rows as $mr)if(!empty($mr['manual'])&&strtoupper(substr($mr['id'],0,12))===$doc['reference']&&isset($mr['manual_workflow'])){ $wf=manualWorkflow($mr,$meetRows);if($wf['sent']){$doc['work_status']=$wf['status'];$doc['documents']=count(array_filter([$mr['manual_workflow']['notes_id']??null,$mr['manual_workflow']['report_id']??null]));$doc['expected']=2;$doc['status']='Evidencias históricas archivadas';$doc['review_id']=null;$doc['consent_id']=null;}break;}}unset($doc);
  usort($rows,fn($a,$b)=>$a['start']<=>$b['start']);$readOk=true;
 }catch(Throwable $e){$rows=[];$docs=[];$error='No se pudo leer el registro privado. No se muestran cifras estimadas.';}
}

$pages=['manual'=>['+','Nueva reserva manual'],'sesiones'=>['▤','Sesiones de Meet'],'inicio'=>['⌂','Inicio'],'agenda'=>['▦','Agenda'],'consultantes'=>['♙','Consultantes'],'expedientes'=>['▤','Expedientes'],'pagos'=>['€','Pagos'],'seguimiento'=>['✓','Seguimiento'],'estadisticas'=>['▥','Estadísticas']];
$page=gs($_GET['p']??null);if(!isset($pages[$page]))$page='inicio';
$month=gs($_GET['mes']??null);if(!preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D',$month))$month=date('Y-m');
$day=gs($_GET['dia']??null);if(!preg_match('/^'.preg_quote($month,'/').'-[0-9]{2}$/D',$day))$day='';
$id=gs($_GET['id']??null);$selected=null;
foreach($rows as $r)if($r['id']===$id)$selected=$r;
$payLabels=['held'=>'Retención','order_created'=>'Orden creada','capture_pending'=>'Pago en revisión','paid'=>'Pago verificado','cancelled'=>'Retención cancelada','manual_pending'=>'Pago pendiente'];
$apLabels=['scheduled'=>'Confirmada','completed'=>'Realizada','no_show'=>'Ausencia','cancelled'=>'Cancelada'];
function gstate(array $r):string{global $payLabels,$apLabels;return $r['status']==='paid'?($apLabels[$r['appointment_status']??'scheduled']??'Revisar cita'):($payLabels[$r['status']]??'Revisar');}
// Keep the verified production checkout available for reconciliation, but not as business income.
function gInternalTestPayment(array $r):bool{
 return ($r['id']??null)==='b9c004801830669c2af73e6f'
  && empty($r['manual']) && ($r['checkout_channel']??null)==='commercial'
  && ($r['service']??null)==='tarot' && ($r['price_cents']??null)===3000;
}
function gcard(array $r):void{?>
 <article><div class="line"><strong><?=gh(gs($r['consultant']['name']??null)?:'Consultante sin nombre registrado')?></strong><span class="tag <?=($r['status']==='paid'&&($r['appointment_status']??'scheduled')==='scheduled')?'':'warn'?>"><?=gh(gstate($r))?></span></div>
 <p><?=gh(SERVICES[$r['service']][0])?><br><?=gh(date('d/m/Y · H:i',$r['start']))?> · Madrid</p>
 <div class="line"><span><?=gh($r['status']==='paid'?'Pagado':'Sin pago verificado')?> · <?=gh(!empty($r['manual'])?manualAmount($r).' · '.$r['payment_method']:gm($r['price_cents']))?></span><a class="button" href="<?=gh(gu(['p'=>'consultantes','id'=>$r['id']]))?>">Ver cita ›</a></div></article>
 <?php if(gInternalTestPayment($r)):?><p class="muted">Pago de prueba. No suma al saldo ni a los ingresos.</p><?php endif;?>
<?php }
function gWhatsApp(array $r):?string{if(empty($r['manual'])||!tmiIsTarot($r['service'])||($r['appointment_status']??'')!=='scheduled'||$r['status']!=='paid')return null;$raw=trim(gs($r['consultant']['phone']??null));$digits=preg_replace('/[^0-9]/','',$raw);if(str_starts_with($raw,'00'))$digits=substr($digits,2);elseif(!str_starts_with($raw,'+'))return null;if(!preg_match('/^[1-9][0-9]{7,14}$/D',$digits))return null;$zone=$r['consultant']['zone']??'Europe/Madrid';if(!isset(TMI_ZONES[$zone]))$zone='Europe/Madrid';$dt=(new DateTimeImmutable('@'.$r['start']))->setTimezone(new DateTimeZone($zone));$msg='Hola, '.gs($r['consultant']['name']??null).'. Te confirmo tu sesión de Tarot evolutivo con Tu Mago Interior para el '.$dt->format('d/m/Y').' a las '.$dt->format('H:i').' ('.TMI_ZONES[$zone].'). Tu pago está registrado. Gracias por reservar este espacio. — Ernesto';return 'https://web.whatsapp.com/send?phone='.$digits.'&text='.rawurlencode($msg);}
function glink(string $label,string $url):void{?><a class="button" href="<?=gh($url)?>"><?=gh($label)?> ›</a><?php }
function gempty():void{echo '<p>No hay registros para esta vista.</p>';}
$upcoming=array_values(array_filter($rows,fn($r)=>$r['status']==='paid'&&($r['appointment_status']??'scheduled')==='scheduled'&&$r['start']>=time()));
$pending=array_values(array_filter($rows,fn($r)=>$r['status']==='manual_pending'||$r['status']==='capture_pending'||(in_array($r['status'],['held','order_created'],true)&&($r['expires']??PHP_INT_MAX)>time())));
$paid=array_values(array_filter($rows,fn($r)=>$r['status']==='paid'&&!gInternalTestPayment($r)));
$allPaid=$paid;
$manualPaid=array_values(array_filter($paid,fn($r)=>!empty($r['manual'])));$paid=array_values(array_filter($paid,fn($r)=>empty($r['manual'])));$gross=array_sum(array_column($paid,'price_cents'));$external=[];foreach($manualPaid as $mr)$external[$mr['currency']]=($external[$mr['currency']]??0)+$mr['price_cents'];
$refunds=array_sum(array_map(fn($r)=>($r['refund_review']??null)==='completed'?$r['price_cents']:0,$paid));
$workPending=count(array_filter($docs,fn($d)=>$d['service']===SERVICES['registros'][0]&&!in_array($d['work_status'],['Mensaje aceptado por SMTP; recepción no confirmada','Cita cancelada','Envío registrado (confirmación de recepción no disponible)'],true)));
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#f5f2eb"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="Mi gestión"><meta name="apple-mobile-web-app-status-bar-style" content="default"><link rel="manifest" href="/gestion/manifest.webmanifest"><link rel="apple-touch-icon" sizes="180x180" href="/gestion/app-icon.php?size=180"><meta name="robots" content="noindex,nofollow"><title>Mi espacio de gestión | Tu Mago Interior</title><style>
*{box-sizing:border-box}body{margin:0;background:#f5f2eb;color:#292821;font:16px -apple-system,BlinkMacSystemFont,Arial,sans-serif}main{max-width:950px;margin:auto;padding:calc(24px + env(safe-area-inset-top)) 18px calc(110px + env(safe-area-inset-bottom))}header{display:flex;align-items:center;gap:14px;margin-bottom:24px}.em{font-size:38px;color:#a78a50}h1{font-size:24px;margin:0}small,p{color:#777166;line-height:1.55}h2{font-size:19px;margin:24px 0 14px}button,input,select{font:inherit}button,.button{cursor:pointer;border:1px solid #e0d9ca;background:white;color:#393329;border-radius:12px;padding:12px;text-decoration:none;display:inline-block;text-align:center}button:hover,.button:hover{background:#eee7d9}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.tile,article{background:white;border:1px solid #e6dfd1;border-radius:18px;padding:18px;margin-bottom:12px;overflow-wrap:anywhere}.tile b{display:block;font-size:26px;margin:8px 0}.gold{color:#a78a50}.menu{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.menu a{min-height:84px;display:flex;flex-direction:column;justify-content:center}.menu span{display:block;font-size:26px;margin-bottom:7px}.line{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}.tag{font-size:12px;background:#e6eee4;color:#37603b;padding:6px 9px;border-radius:20px}.warn{background:#f8ecd5;color:#795a20}.primary{background:#9b814b;color:white;border:0}nav{position:fixed;bottom:0;left:0;right:0;background:white;border-top:1px solid #ddd6c9;display:flex;justify-content:center;gap:4px;padding:8px 4px max(8px,env(safe-area-inset-bottom))}nav a{font-size:11px;flex:1;max-width:130px;text-decoration:none;color:#393329;text-align:center;border-radius:10px;padding:8px 2px}nav a[aria-current=page]{background:#eee7d9;color:#795a20}nav span{display:block;font-size:23px}label{display:block;margin:12px 0}input,select{width:100%;padding:12px;border:1px solid #ddd;border-radius:8px}.calendar{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:4px;text-align:center}.calendar a{padding:9px 0}.calendar .has{background:#e8ddc4}.calendar .selected{outline:2px solid #9b814b}.steps{display:grid;gap:8px}.steps div{padding:10px;border-bottom:1px solid #eee}.notice{font-size:13px;background:#eee7d9;padding:12px;border-radius:10px}.error{background:#f8e4de;color:#842}.login{max-width:460px;margin:30px auto}.muted{font-size:13px}.actions{display:flex;gap:8px;flex-wrap:wrap}.actions a{flex:1 1 160px}.spacer{flex:1} @media(min-width:700px){.grid{grid-template-columns:repeat(4,minmax(0,1fr))}.menu{grid-template-columns:repeat(3,minmax(0,1fr))}}
.revision{background:rgba(255,255,255,.82);-webkit-backdrop-filter:blur(14px);backdrop-filter:blur(14px)}.revision form{margin:1rem 0}.revision input[type=checkbox]{width:auto;margin-right:.5rem}.revision textarea{display:block;width:100%;min-height:5rem;font:inherit}.revision summary{cursor:pointer;padding:12px 0}.revision a{color:#745c2c}.revision button{min-height:44px}
</style></head><body><main><header><img src="/assets/tmi-emblema-original.webp" width="48" height="48" alt="" style="object-fit:contain"><div><h1>Tu Mago Interior</h1><small>Mi espacio de gestión</small></div><?php if($auth):?><form method="post" class="spacer" style="text-align:right"><input type="hidden" name="csrf" value="<?=gh($csrf)?>"><button name="action" value="logout">Salir</button></form><?php endif;?></header>
<?php if($error!==''):?><p class="notice error" role="alert"><?=gh($error)?></p><?php endif;?>
<?php if(!$ready):?><article class="login"><h2>Acceso no disponible</h2><p>Comprueba la configuración privada del servidor.</p></article>
<?php elseif(!$auth):?><article class="login"><h2>Tu espacio privado</h2><p>Accede con la clave administrativa de la agenda. Los datos no se cargan hasta verificar tu identidad.</p><form method="post"><input type="hidden" name="csrf" value="<?=gh($csrf)?>"><label for="key">Clave privada</label><input id="key" name="key" type="password" required autocomplete="current-password"><p><button class="primary" name="action" value="login">Acceder</button></p></form></article>
<?php elseif($page==='sesiones'): meetPanel($csrf); ?>
<?php elseif(!$readOk):?><article><h2>Registro no disponible</h2><p>Consulta la agenda administrativa para revisar la configuración.</p><?php glink('Abrir administración',ga('live-admin'));?></article>
<?php else:?>
<?php if(!empty($_SESSION['manual_sync_error'])):?><p class="notice error">No se pudo sincronizar Google Calendar. Las reservas guardadas siguen disponibles.</p><?php endif;?>
<p class="notice">Gestión privada · Reservas comerciales y manuales · No incluye Calendly ni pilotos. Las operaciones se confirman en los módulos administrativos existentes.</p>
<?php if($selected):$r=$selected;$ref=strtoupper(substr($r['id'],0,12));$d=null;foreach($docs as $x)if($x['reference']===$ref)$d=$x;?>
<p><a class="button" href="<?=gh(gu(['p'=>'consultantes']))?>">‹ Volver</a></p><h2>Ficha del encuentro</h2><?php gcard($r);?><article><h3>Referencia <?=gh($ref)?></h3><?php if(!empty($r['manual'])):?><p>Origen: <?=gh($r['origin'])?> · Pago externo</p><p>Fecha de nacimiento: <?=gh($r['consultant']['birth'])?></p><p>Comprobante: <?=gh($r['external_reference'])?></p><?php endif;?><p>Correo: <?=gh(gs($r['consultant']['email']??null)?:'No registrado')?></p><p>Estado del pago: <?=gh($payLabels[$r['status']]??'Revisar')?> · <?=gh(!empty($r['manual'])?manualAmount($r).' · '.$r['payment_method']:gm($r['price_cents']))?></p><p>Devolución: <?=gh(match($r['refund_review']??null){'completed'=>'Íntegra verificada','pending'=>'Pendiente de conciliación',default=>'Sin devolución íntegra registrada'})?></p><p>Calendario y Meet: <?=!empty($r['meet'])?'Enlace registrado':'Enlace pendiente'?></p></article>
<article><h2>Seguimiento</h2><div class="steps"><div>✓ Reserva recibida</div><div><?=$r['status']==='paid'?'✓':'○'?> Pago confirmado</div><?php if($r['service']==='registros'&&!empty($r['manual'])&&isset($r['manual_workflow'])):?><?php foreach(manualWorkflow($r,$meetRows??[])['steps'] as $step):?><div><?=$step['done']?'✓':'○'?> <?=gh($step['label'])?> <small> · <?=gh($step['detail'])?></small></div><?php endforeach;?><?php elseif($r['service']==='registros'):?><div><?=isset($r['preparation_authorization'])&&tmiConsentAllows($r,['preparation'])?'✓':'○'?> Autorización de preparación registrada</div><div><?=isset($r['preparation_job']['completed_at'])?'✓':'○'?> Preliminar registrado</div><div><?=($r['appointment_status']??null)==='completed'?'✓':'○'?> Sesión realizada</div><div><?=isset($r['meet_evidence']['verified_at'])?'✓':'○'?> Notas de sesión verificadas</div><div><?=isset($r['report_sync']['registered_at'])?'✓':'○'?> Informe sincronizado para revisión</div><?php else:?><div><?=($r['appointment_status']??null)==='completed'?'✓':'○'?> Sesión realizada</div><div>No requiere informe posterior.</div><?php endif;?><div><?php if($d):?><?=gh($d['work_status'])?><?php else:?>Flujo documental no registrado<?php endif;?></div></div><?php if(!empty($r['manual'])&&$r['service']==='registros'&&empty($r['manual_workflow']['history_receipt'])):?><p id="history-sync-status" class="muted" role="status">Comprobando evidencias privadas del expediente…</p><?php endif;?></article>
<h2>Gestionar encuentro</h2><?php if(!empty($r['manual'])&&tmiIsTarot($r['service'])):?><article><strong>Confirmación por WhatsApp</strong><p>Teléfono: <?=gh(gs($r['consultant']['phone']??null)?:'No registrado')?></p><?php if($wa=gWhatsApp($r)):?><a class="button primary" href="<?=gh($wa)?>" target="_blank" rel="noopener noreferrer">Enviar confirmación por WhatsApp</a><p class="muted">Abre WhatsApp Web en tu navegador con el mensaje preparado. Revisa y pulsa Enviar.</p><?php else:?><p class="muted">Necesita una cita confirmada y pagada y un número internacional con prefijo + o 00.</p><?php endif;?></article><?php endif;?><div class="actions"><?php if(empty($r['manual'])){glink('Cambiar fecha / cancelar / resultado',ga('live-admin'));glink('Consultar pago / verificar devolución',ga('live-admin'));}if($d&&$d['folder'])glink('Abrir expediente en Drive','https://drive.google.com/drive/folders/'.rawurlencode($d['folder']));if($d&&$d['consent_id']){glink('Consentimientos',ga('expedientes',['consent'=>$d['consent_id']]));glink('Sincronizar documentos',ga('expedientes',['sync'=>$d['consent_id']]));if($d['appointment']==='completed')glink('Vincular notas Meet',ga('expedientes',['meet_notes'=>$d['consent_id']]));}if($d&&$d['review_id'])glink('Revisar informe',gu(['p'=>'expedientes','id'=>$r['id'],'revision'=>'1']));$meet=gs($r['meet']??null);if($r['status']==='paid'&&($r['appointment_status']??'scheduled')==='scheduled'&&preg_match('~^https://meet\.google\.com/[a-z]{3}-[a-z]{4}-[a-z]{3}$~D',$meet))glink('Abrir Google Meet',$meet);?></div><p class="muted">Busca la referencia <?=gh($ref)?> en Reservas reales para ejecutar acciones. Los módulos pueden solicitar de nuevo la clave.</p>
<?php if($d&&$d['review_id']&&gs($_GET['revision']??null)==='1'):?><article class="revision"><?php tmiReviewAdminRender($r['id'],$csrf,true);?></article><?php endif;?>
<?php elseif($page==='manual'): manualForm($csrf); ?>
<?php elseif($page==='inicio'):
$meetPending=meetStore(fn(&$rows)=>count(array_filter($rows,fn($s)=>$s['status']==='pending_approval')));
if($meetPending):?><p class="notice"><a href="<?=gh(gu(['p'=>'sesiones']))?>"><?=gh((string)$meetPending)?> informe(s) de Meet pendientes de aprobación</a></p><?php endif;?>
<p><?php glink('+ Nueva reserva manual',gu(['p'=>'manual']));?></p><h2>Resumen</h2><div class="grid"><?php foreach([['Próximas citas',(string)count($upcoming)],['Pagos pendientes',(string)count($pending)],['Ingresos brutos en euros',gestionEuroLabel($allPaid)],['Expedientes por revisar',(string)$workPending]] as [$label,$value]):?><div class="tile"><small><?=gh($label)?></small><b><?=gh($value)?></b></div><?php endforeach;?></div>
<?php foreach($external as $cur=>$amt):?><article><strong>Pagos externos</strong><p><?=gh(number_format($amt/100,2,',','.').' '.$cur)?></p></article><?php endforeach;?><h2>Mi espacio de trabajo</h2><div class="menu"><?php foreach($pages as $k=>[$icon,$label])if($k!=='inicio'):?><a class="button" href="<?=gh(gu(['p'=>$k]))?>"><span class="gold"><?=gh($icon)?></span><?=gh($label)?></a><?php endif;?></div><h2>Próximos encuentros</h2><?php if(!$upcoming)gempty();foreach(array_slice($upcoming,0,10) as $r)gcard($r);?>
<?php elseif($page==='agenda'):$m=new DateTimeImmutable($month.'-01');$offset=(int)$m->format('N')-1;$prev=$m->modify('-1 month')->format('Y-m');$next=$m->modify('+1 month')->format('Y-m');?>
<h2>Agenda</h2><p><?php glink('+ Nueva reserva manual',gu(['p'=>'manual']));?></p><article><div class="line"><a class="button" href="<?=gh(gu(['p'=>'agenda','mes'=>$prev]))?>">‹</a><strong><?=gh($month)?></strong><a class="button" href="<?=gh(gu(['p'=>'agenda','mes'=>$next]))?>">›</a></div><div class="calendar"><?php foreach(['L','M','X','J','V','S','D'] as $w):?><small><?=gh($w)?></small><?php endforeach;for($i=0;$i<$offset;$i++)echo '<span></span>';for($i=1;$i<=(int)$m->format('t');$i++):$dt=$month.'-'.str_pad((string)$i,2,'0',STR_PAD_LEFT);$has=false;foreach($upcoming as $r)if(date('Y-m-d',$r['start'])===$dt)$has=true;?><a class="button <?=$has?'has':''?> <?=$day===$dt?'selected':''?>" href="<?=gh(gu(['p'=>'agenda','mes'=>$month,'dia'=>$dt]))?>"><?=$i?></a><?php endfor;?></div></article><div class="actions"><?php glink('Ver todo el mes',gu(['p'=>'agenda','mes'=>$month]));glink('Gestionar disponibilidad','/agenda-privada/?view=admin');glink('Google Calendar',ga('google'));?></div><h2><?=gh($day?:$month)?></h2><?php $filtered=array_filter($rows,fn($r)=>$day?date('Y-m-d',$r['start'])===$day:date('Y-m',$r['start'])===$month);if(!$filtered)gempty();foreach($filtered as $r)gcard($r);?>
<?php elseif($page==='expedientes'||$page==='seguimiento'):?><h2><?=gh($pages[$page][1])?></h2><?php if(!$docs)gempty();foreach($docs as $d):?><article><div class="line"><strong><?=gh($d['service'])?></strong><span class="tag warn"><?=gh($d['reference'])?></span></div><p><?=gh(date('d/m/Y · H:i',$d['start']))?> · <?=gh($d['status'])?> · <?=$d['documents']?>/<?=$d['expected']?> documentos</p><p><?=gh($d['work_status'])?></p><div class="actions"><?php foreach($rows as $r)if(strtoupper(substr($r['id'],0,12))===$d['reference']){glink('Ver seguimiento',gu(['p'=>$page,'id'=>$r['id']]));break;}if($d['review_id'])glink('Revisar informe',gu(['p'=>'expedientes','id'=>$d['review_id'],'revision'=>'1']));if($d['folder'])glink('Abrir Drive','https://drive.google.com/drive/folders/'.rawurlencode($d['folder']));?></div></article><?php endforeach;?><div class="actions"><?php glink('Administrar expedientes',ga('expedientes'));glink('Configurar Drive',ga('drive'));?></div>
<?php elseif($page==='estadisticas'):
$period=gs($_GET['periodo']??null);$periods=['hoy'=>'Hoy','semana'=>'Semana','mes'=>'Mes','anio'=>'Año'];if(!isset($periods[$period]))$period='semana';
$today=new DateTimeImmutable('today');$week=$today->modify('monday this week');$from=match($period){'hoy'=>$today,'semana'=>$week,'mes'=>$today->modify('first day of this month'),default=>$today->setDate((int)$today->format('Y'),1,1)};
$until=match($period){'hoy'=>$from->modify('+1 day'),'semana'=>$from->modify('+7 days'),'mes'=>$from->modify('+1 month'),default=>$from->modify('+1 year')};
$inPeriod=fn($t)=>is_int($t)&&$t>=$from->getTimestamp()&&$t<$until->getTimestamp();
$active=fn($r)=>($r['status']??'')==='paid'&&in_array($r['appointment_status']??'scheduled',['scheduled','completed'],true)&&($r['refund_review']??'')!=='completed';
$confirmed=array_values(array_filter($allPaid,fn($r)=>$active($r)&&$inPeriod($r['start'])));
$weekCount=count(array_filter($allPaid,fn($r)=>$active($r)&&$r['start']>=$week->getTimestamp()&&$r['start']<$week->modify('+7 days')->getTimestamp()));
$received=array_values(array_filter($allPaid,fn($r)=>$inPeriod($r['paid_at']??null)));
$unknown=count(array_filter($allPaid,fn($r)=>!is_int($r['paid_at']??null)));
$byCurrency=function(array $entries):array{$totals=[];foreach($entries as $r){$cur=!empty($r['manual'])?($r['currency']??'EUR'):'EUR';$totals[$cur]=($totals[$cur]??0)+$r['price_cents'];}ksort($totals);return $totals;};
$moneyList=function(array $totals):string{if(!$totals)return '0,00 €';$parts=[];foreach($totals as $cur=>$amt)$parts[]=number_format($amt/100,2,',','.').' '.($cur==='EUR'?'€':$cur);return implode(' · ',$parts);};
$periodGross=$byCurrency($received);
?>
<h2>Estadísticas</h2><div class="actions"><?php foreach($periods as $k=>$label):?><a class="button <?=$period===$k?'primary':''?>" <?=$period===$k?'aria-current="true"':''?> href="<?=gh(gu(['p'=>'estadisticas','periodo'=>$k]))?>"><?=gh($label)?></a><?php endforeach;?></div>
<p class="muted"><?=gh($from->format('d/m/Y').' — '.$until->modify('-1 day')->format('d/m/Y'))?> · España peninsular</p>
<h2>Resumen comercial</h2><article><div class="line"><strong>Objetivo semanal</strong><b><?=$weekCount?> / 15 sesiones</b></div><progress value="<?=min(15,$weekCount)?>" max="15" style="width:100%;height:18px;accent-color:#9b814b"></progress><p class="muted">Citas confirmadas o realizadas en la semana actual.</p></article>
<div class="grid"><?php foreach([['Reservas confirmadas o realizadas',(string)count($confirmed)],['Cobros brutos en euros',gestionEuroLabel($received)],['Pagos pendientes actuales',(string)count($pending)],['Sesiones realizadas',(string)count(array_filter($confirmed,fn($r)=>($r['appointment_status']??'')==='completed'))]] as [$label,$value]):?><div class="tile"><small><?=gh($label)?></small><b><?=gh($value)?></b></div><?php endforeach;?></div>
<p class="muted">Reservas por fecha de cita; cobros por fecha de pago. Incluye reservas web y manuales. COP convertido a EUR con TRM colombiana y referencia BCE de la fecha de pago; si falta tasa, se señala el importe sin convertir. Sin descontar devoluciones ni comisiones. <?=$unknown?> cobros históricos sin fecha de pago quedan fuera del filtro.</p>
<p class="muted">Importes originales: <?=gh($moneyList($periodGross))?></p><h2>Audiencia web</h2><section id="ga-dashboard"><div id="ga-content"><article><p role="status">Cargando Google Analytics…</p><p class="muted">Datos pendientes de conexión segura hasta que Google responda.</p></article></div><p><a class="button" href="/agenda-privada/?step=google">Configurar acceso Google Analytics</a></p></section><script src="/gestion/analytics-live.js?v=2" defer></script>
<h2>Rendimiento por servicio</h2><?php foreach(SERVICES as $key=>[$label,$duration]):$n=count(array_filter($confirmed,fn($r)=>$r['service']===$key));$serviceReceipts=array_filter($received,fn($r)=>$r['service']===$key);$c=$byCurrency($serviceReceipts);?><article><strong><?=gh($label)?></strong><div class="line"><span><?=$n?> reservas</span><b><?=gh(gestionEuroLabel($serviceReceipts))?></b></div><progress value="<?=$n?>" max="<?=max(1,count($confirmed))?>" style="width:100%;accent-color:#9b814b"></progress></article><?php endforeach;?>
<h2>Evolución mensual</h2><article><p class="muted">Últimos seis meses · reservas por fecha de cita y cobros por fecha de pago.</p><?php $months=[];for($i=5;$i>=0;$i--){$m=$today->modify('first day of this month')->modify('-'.$i.' months');$end=$m->modify('+1 month');$inside=fn($t)=>is_int($t)&&$t>=$m->getTimestamp()&&$t<$end->getTimestamp();$months[]=[ $m->format('m/Y'),count(array_filter($allPaid,fn($r)=>$active($r)&&$inside($r['start']))),gestionEuroTotals(array_filter($allPaid,fn($r)=>$inside($r['paid_at']??null))) ];}$maxN=max(1,...array_column($months,1));$maxC=1;foreach($months as $entry)$maxC=max($maxC,$entry[2]['eur']);foreach($months as [$label,$n,$c]):?><div style="margin:14px 0"><strong><?=gh($label)?></strong><div class="line"><small>Reservas</small><span><?=$n?></span></div><progress value="<?=$n?>" max="<?=$maxN?>" style="width:100%;accent-color:#9b814b"></progress><div class="line"><small>Cobros brutos en EUR</small><span><?=gh(gm($c['eur']))?><?=$c['missing']?' · '.$c['missing'].' sin conversión':''?></span></div><progress value="<?=$c['eur']?>" max="<?=$maxC?>" style="width:100%;accent-color:#756083"></progress></div><?php endforeach;?><p class="muted">Visitas mensuales pendientes de conexión con Analytics.</p></article>
<?php elseif($page==='pagos'):?><h2><?=gh($pages[$page][1])?></h2><div class="grid"><?php foreach([['Ingresos brutos en euros',gestionEuroLabel($allPaid)],['Cobros PayPal verificados',gm($gross)],['Devoluciones íntegras verificadas',gm($refunds)],['Saldo según registro',gm($gross-$refunds)],['Pagos pendientes',(string)count($pending)]] as [$label,$value]):?><div class="tile"><small><?=gh($label)?></small><b><?=gh($value)?></b></div><?php endforeach;?></div><?php foreach($external as $cur=>$amt):?><article><strong>Pagos externos registrados · <?=gh($cur)?></strong><p><?=gh(number_format($amt/100,2,',','.').' '.$cur)?></p></article><?php endforeach;?><p class="muted">Acumulado histórico del registro comercial; no es saldo bancario ni beneficio. No resta comisiones ni devoluciones parciales no registradas.</p><?php if($page==='estadisticas'):?><h2>Sesiones por servicio</h2><?php foreach(SERVICES as $s=>[$label,$duration]):$subset=array_filter($paid,fn($r)=>$r['service']===$s);?><article><div class="line"><strong><?=gh($label)?></strong><span><?=count($subset)?> pagos · <?=gh(gm(array_sum(array_column($subset,'price_cents'))))?></span></div></article><?php endforeach;?><?php else:?><?php if(!$rows)gempty();foreach(array_reverse($rows) as $r)gcard($r);?><?php endif;?><div class="actions"><?php glink('Reservas y conciliación',ga('live-admin'));glink('Desistimientos',ga('withdrawals'));?></div>
<?php else:?><h2>Consultantes</h2><p class="muted">Reservas comerciales y manuales registradas; abre la ficha de cada encuentro.</p><?php if(!$rows)gempty();foreach(array_reverse($rows) as $r)gcard($r);?><?php endif;?>
<?php endif;?></main><?php if($auth&&$ready):?><nav aria-label="Navegación principal"><?php foreach(['inicio','agenda','consultantes','expedientes','pagos'] as $k):?><a <?=$page===$k?'aria-current="page"':''?> href="<?=gh(gu(['p'=>$k]))?>"><span><?=gh($pages[$k][0])?></span><?=gh($pages[$k][1])?></a><?php endforeach;?></nav><script src="/gestion/panel-sync.js?v=3" defer></script><?php endif;?></body></html>