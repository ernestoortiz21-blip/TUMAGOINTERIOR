<?php
declare(strict_types=1);
// Private calendar preview: no customer data, real appointments or payment operations.
ini_set('display_errors','0');
umask(0077);
date_default_timezone_set('Europe/Madrid');
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
const DIR_PRIVATE=__DIR__.'/../../.tmi-reservas';
const PREVIEW_URL='/agenda-privada/';
const SERVICES=['tarot'=>['Tarot evolutivo',90], 'registros'=>['Registros akáshicos',90], 'umbral'=>['El Umbral de un Nuevo Ciclo',60]];
function tmiPreviewH(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function tmiPreviewInput(string $k):string{return is_string($_POST[$k]??null)?$_POST[$k]:'';}
function tmiPreviewQuery(string $k):string{return is_string($_GET[$k]??null)?$_GET[$k]:'';}
function tmiPreviewRedirect(string $date='',string $service=''):never{
    header('Location: '.PREVIEW_URL.($date!==''?'?'.http_build_query(['date'=>$date,'service'=>$service]):''),true,303);exit;
}
function tmiPreviewPrivateMode(string $file,int $mode):bool{
    $p=@fileperms($file);return $p!==false && ($p&0777)===$mode && !is_link($file);
}
function tmiPreviewKey():string{
    if(!tmiPreviewPrivateMode(DIR_PRIVATE,0700)||!tmiPreviewPrivateMode(DIR_PRIVATE.'/config.json',0600))throw new RuntimeException('Permisos');
    $raw=@file_get_contents(DIR_PRIVATE.'/config.json');if($raw===false)throw new RuntimeException('Config');
    $c=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
    $k=$c['sandbox_test_key']??null;
    if(($c['environment']??null)!=='sandbox'||!is_string($k)||!preg_match('/^[a-f0-9]{64}$/D',$k))throw new RuntimeException('Config');
    return $k;
}
function tmiPreviewValidDate(string $d):bool{
    if(!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$d))return false;
    $v=DateTimeImmutable::createFromFormat('!Y-m-d',$d);
    return $v!==false&&$v->format('Y-m-d')===$d&&$d>=date('Y-m-d',strtotime('+1 day'))&&$d<=date('Y-m-d',strtotime('+30 days'));
}
function tmiPreviewIntervals(string $d):array{
    $w=(int)(new DateTimeImmutable($d))->format('N');
    return $w===7?[]:($w===6?[['10:00','12:00']]:[['10:00','12:00'],['14:00','16:00'],['18:00','20:00']]);
}
function tmiPreviewSlots(string $d,int $duration):array{
    if(!tmiPreviewValidDate($d))return [];
    $out=[];
    foreach(tmiPreviewIntervals($d) as [$from,$to]){
        $a=strtotime("$d $from");$b=strtotime("$d $to");
        for($t=$a;$t+$duration*60<=$b;$t+=1800)$out[]=['start'=>$t,'end'=>$t+$duration*60];
    }
    return $out;
}
function tmiPreviewOverlaps(array $state,int $a,int $b):bool{
    foreach($state as $r)if($r['start']<$b&&$r['end']>$a)return true;
    return false;
}
// Dedicated lock protects the read/check/write transaction across all PHP processes.
function tmiPreviewStore(callable $fn):mixed{
    $lock=DIR_PRIVATE.'/calendar-preview.lock';$file=DIR_PRIVATE.'/calendar-preview.json';
    if(is_link($lock)||is_link($file))throw new RuntimeException('Storage');
    $fp=@fopen($lock,'c+b');if(!$fp)throw new RuntimeException('Storage');
    try{
        if(!tmiPreviewPrivateMode($lock,0600)||!flock($fp,LOCK_EX))throw new RuntimeException('Storage');
        $rows=[];
        if(file_exists($file)){
            if(!tmiPreviewPrivateMode($file,0600))throw new RuntimeException('Storage');
            $raw=file_get_contents($file);if($raw===false)throw new RuntimeException('Storage');
            $rows=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            if(!is_array($rows)||!array_is_list($rows))throw new RuntimeException('Storage');
            foreach($rows as $r)if(!is_array($r)||!is_string($r['id']??null)||!is_int($r['start']??null)||!is_int($r['end']??null)||!is_string($r['service']??null)||!in_array($r['kind']??null,['demo','block'],true))throw new RuntimeException('Storage');
        }
        $old=$rows;$result=$fn($rows);
        if($rows!==$old){
            $tmp=tempnam(DIR_PRIVATE,'calendar-preview-');
            if($tmp===false)throw new RuntimeException('Storage');
            try{
                if(!chmod($tmp,0600))throw new RuntimeException('Storage');
                $json=json_encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
                if(file_put_contents($tmp,$json)!==strlen($json)||!rename($tmp,$file))throw new RuntimeException('Storage');
            }finally{if(file_exists($tmp))@unlink($tmp);}
        }
        return $result;
    }finally{flock($fp,LOCK_UN);fclose($fp);}
}
$ready=false;$authed=false;$error='';$state=[];$msg='';
$service=tmiPreviewQuery('service');if(!isset(SERVICES[$service]))$service='tarot';
$date=tmiPreviewQuery('date');if(!tmiPreviewValidDate($date))$date=date('Y-m-d',strtotime('+1 day'));
try{
    $secret=tmiPreviewKey();$ready=true;
    session_name('TMICALENDAR_PREVIEW');
    session_set_cookie_params(['lifetime'=>0,'path'=>PREVIEW_URL,'secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
    if(!session_start())throw new RuntimeException('Session');
    $version=hash('sha256',$secret);
    if(!hash_equals((string)($_SESSION['version']??''),$version)){$_SESSION=[];session_regenerate_id(true);$_SESSION['version']=$version;}
    $_SESSION['csrf']??=bin2hex(random_bytes(32));
    $authed=($_SESSION['auth']??false)===true;
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!hash_equals($_SESSION['csrf'],tmiPreviewInput('csrf')))throw new DomainException('Solicitud no válida. Actualiza la página.');
        $action=tmiPreviewInput('action');
        if($action==='login'){
            if(time()<($_SESSION['next']??0))throw new DomainException('Espera unos segundos antes de reintentar.');
            $_SESSION['next']=time()+5;
            if(!hash_equals($secret,tmiPreviewInput('key')))throw new DomainException('Clave incorrecta.');
            session_regenerate_id(true);$_SESSION['auth']=true;$_SESSION['csrf']=bin2hex(random_bytes(32));tmiPreviewRedirect();
        }
        if(!$authed)throw new DomainException('Acceso privado requerido.');
        if($action==='logout'){$_SESSION=[];session_destroy();tmiPreviewRedirect();}
        if(in_array($action,['demo','block'],true)){
            $d=tmiPreviewInput('date');$s=tmiPreviewInput('service');$start=tmiPreviewInput('start');
            if(!tmiPreviewValidDate($d)||!isset(SERVICES[$s])||!ctype_digit($start))throw new DomainException('Horario no válido.');
            $date=$d;$service=$s;$choice=null;
            foreach(tmiPreviewSlots($d,SERVICES[$s][1]) as $slot)if((string)$slot['start']===$start)$choice=$slot;
            if($choice===null)throw new DomainException('Horario no válido.');
            tmiPreviewStore(function(array &$rows)use($choice,$s,$action){
                // Expired historical demo rows are not needed.
                $rows=array_values(array_filter($rows,fn($r)=>$r['end']>=time()-86400*7));
                if(tmiPreviewOverlaps($rows,$choice['start'],$choice['end']))throw new DomainException('Ese horario ya está ocupado.');
                if(count($rows)>=500)throw new DomainException('Límite de pruebas alcanzado.');
                $rows[]=['id'=>bin2hex(random_bytes(12)),'kind'=>$action,'service'=>$s,'start'=>$choice['start'],'end'=>$choice['end']];
            });
            $_SESSION['flash']=$action==='demo'?'Reserva simulada guardada. No se ha cobrado nada.':'Bloqueo de prueba guardado.';tmiPreviewRedirect($d,$s);
        }
        if($action==='remove'){
            $id=tmiPreviewInput('id');
            if(!preg_match('/^[a-f0-9]{24}$/D',$id))throw new DomainException('Registro no válido.');
            tmiPreviewStore(function(array &$rows)use($id){$rows=array_values(array_filter($rows,fn($r)=>$r['id']!==$id));});
            $_SESSION['flash']='Horario liberado.';tmiPreviewRedirect($date,$service);
        }
        throw new DomainException('Acción no válida.');
    }
    $msg=(string)($_SESSION['flash']??'');unset($_SESSION['flash']);
}catch(DomainException $e){$error=$e->getMessage();}
catch(Throwable $e){$ready=false;$authed=false;$error='No se pudo abrir la configuración privada. Revisa la clave y los permisos.';}
$storageOK=false;
if($authed&&$ready){
    try{$state=tmiPreviewStore(fn(array &$rows)=>$rows);$storageOK=true;}
    catch(Throwable $e){$error='No se pudo abrir el almacenamiento privado de pruebas.';}
}
$available=$storageOK?array_values(array_filter(tmiPreviewSlots($date,SERVICES[$service][1]),fn($s)=>!tmiPreviewOverlaps($state,$s['start'],$s['end']))):[];
usort($state,fn($a,$b)=>$a['start']<=>$b['start']);
$csrf=$ready?tmiPreviewH((string)($_SESSION['csrf']??'')):'';
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Agenda privada | Tu Mago Interior</title><style>
*{box-sizing:border-box}body{margin:0;background:#f8f5f8;color:#35263e;font:16px/1.5 system-ui,sans-serif}main{max-width:950px;margin:32px auto;padding:32px;background:#fff;border:1px solid #d6bd8b}header{display:flex;align-items:center;gap:18px}header img{width:64px}h1,h2{font-family:Georgia,serif;font-weight:400;color:#49334e}h1{font-size:2rem;margin:0}h2{font-size:1.55rem;margin:24px 0 12px}.tag{font-size:.72rem;text-transform:uppercase;letter-spacing:.13em;color:#75582c}.note{background:#f3e8f4;padding:14px}.error{border:1px solid #b45;padding:12px;color:#842}label{display:block;font-weight:600;margin:12px 0 4px}select,input{font:inherit;width:100%;padding:11px;border:1px solid #b5a2bd;background:white;color:#35263e}button{font:inherit;background:#49334e;color:#fff4db;border:1px solid #c4a265;padding:10px 18px;cursor:pointer;margin-top:12px}button.alt{background:white;color:#49334e}button:focus,a:focus,input:focus,select:focus{outline:2px solid #9a753b;outline-offset:3px}.cols{display:grid;grid-template-columns:1fr 1fr;gap:20px}.days{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:5px;margin:16px 0}.day{display:block;text-align:center;padding:8px 2px;border:1px solid #e8dee9;color:#49334e;text-decoration:none}.day small{display:block;font-size:.7rem}.day[aria-current]{background:#49334e;color:white}.closed{opacity:.55}.entry{display:flex;justify-content:space-between;align-items:center;gap:10px;border-top:1px solid #e6dfe7;padding:12px 0}.entry button{margin:0}.fine{font-size:.85rem;color:#615567}a{color:#49334e}.actions{display:flex;gap:10px;flex-wrap:wrap}@media(max-width:600px){main{margin:8px;padding:16px}.cols{grid-template-columns:1fr}.entry{align-items:flex-start;flex-direction:column}.days{gap:3px}h1{font-size:1.6rem}}
</style></head><body><main><header><img src="/assets/umbral-emblema.webp" alt="Tu Mago Interior"><div><div class="tag">Tu Mago Interior · Vista privada 1.1</div><h1>Tu espacio de reservas</h1></div></header>
<p class="note"><strong>Prototipo de agenda.</strong> Horarios y reservas simulados. No consulta todavía Google Calendar ni citas existentes; no admite pagos ni datos personales. La agenda pública sigue en Calendly.</p>
<?php if($error!==''):?><p class="error" role="alert"><?=tmiPreviewH($error)?></p><?php endif;?>
<?php if($msg!==''):?><p class="note" role="status"><?=tmiPreviewH($msg)?></p><?php endif;?>
<?php if(!$ready):?><p>Vista privada no disponible.</p>
<?php elseif(!$authed):?><form method="post"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="login"><label for="key">Clave privada de pruebas</label><input id="key" name="key" type="password" required autocomplete="off"><button>Acceder</button></form>
<?php else:?>
<form method="post"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="alt" name="action" value="logout">Cerrar sesión</button></form>
<h2>Elige tu encuentro</h2><form method="get"><div class="cols"><div><label for="service">Servicio</label><select name="service" id="service"><?php foreach(SERVICES as $id=>$item):?><option value="<?=tmiPreviewH($id)?>" <?=$service===$id?'selected':''?>><?=tmiPreviewH($item[0])?> · <?=$item[1]?> min</option><?php endforeach;?></select></div><div><label for="date">Fecha (hora de Madrid)</label><input id="date" name="date" type="date" value="<?=tmiPreviewH($date)?>" min="<?=date('Y-m-d',strtotime('+1 day'))?>" max="<?=date('Y-m-d',strtotime('+30 days'))?>" required></div></div><button>Consultar disponibilidad simulada</button></form>
<div class="days" aria-label="Próximos treinta días"><?php $labels=['L','M','X','J','V','S','D'];for($i=1;$i<=30;$i++):$d=date('Y-m-d',strtotime("+$i days"));$w=(int)date('N',strtotime($d));?><a class="day <?=$w===7?'closed':''?>" href="?<?=tmiPreviewH(http_build_query(['date'=>$d,'service'=>$service]))?>" <?=$d===$date?'aria-current="date"':''?> aria-label="<?=tmiPreviewH($d)?>"><small><?=$labels[$w-1]?></small><?=date('d/m',strtotime($d))?></a><?php endfor;?></div>
<h2>Horarios · <?=tmiPreviewH(date('d/m/Y',strtotime($date)))?></h2>
<?php if(!$storageOK):?><p>Almacenamiento no disponible.</p><?php elseif(!$available):?><p>No hay horarios simulados disponibles para esta fecha.</p><?php else:?><form method="post" action="?<?=tmiPreviewH(http_build_query(['date'=>$date,'service'=>$service]))?>"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="date" value="<?=tmiPreviewH($date)?>"><input type="hidden" name="service" value="<?=tmiPreviewH($service)?>"><label for="start">Hora de inicio y fin</label><select id="start" name="start"><?php foreach($available as $slot):?><option value="<?=$slot['start']?>"><?=date('H:i',$slot['start'])?> – <?=date('H:i',$slot['end'])?></option><?php endforeach;?></select><div class="actions"><button name="action" value="demo">Simular reserva</button><button class="alt" name="action" value="block">Bloquear horario de prueba</button></div></form><?php endif;?>
<h2>Administración de pruebas</h2><p class="fine">Los bloqueos y reservas de prueba se comparten entre los tres servicios y permanecen al recargar la página.</p>
<?php if(!$state):?><p>Aún no hay registros simulados.</p><?php endif;?>
<?php foreach($state as $r):?><div class="entry"><div><strong><?=tmiPreviewH($r['kind']==='block'?'Bloqueo':'Reserva simulada')?></strong> · <?=tmiPreviewH(SERVICES[$r['service']][0]??'Servicio')?> <div class="fine"><?=date('d/m/Y H:i',$r['start'])?> – <?=date('H:i',$r['end'])?></div></div><form method="post" action="?<?=tmiPreviewH(http_build_query(['date'=>$date,'service'=>$service]))?>"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($r['id'])?>"><button class="alt" name="action" value="remove">Liberar horario</button></form></div><?php endforeach;?>
<?php endif;?><p class="fine"><a href="/#reservar">Volver a las reservas actuales</a></p></main></body></html>