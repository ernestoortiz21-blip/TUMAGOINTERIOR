<?php
declare(strict_types=1);
// Newsletter propia. Los datos y la configuración nunca están en public_html.
const SITE = 'https://tumagointerior.es';
const PRIVATE_DIR = __DIR__ . '/../../.tmi-newsletter';
const CONSENT_VERSION = '2026-12-03';
const DAY = 86400;
function config(): array {
    $dir = realpath(PRIVATE_DIR);
    $root = realpath(__DIR__ . '/..');
    if (!$dir || !$root || $dir === $root || strpos($dir, $root . DIRECTORY_SEPARATOR) === 0 || !is_readable($dir . '/config.json') || !is_writable($dir)) {
        throw new RuntimeException('Private directory or configuration unavailable');
    }
    $c = json_decode((string)file_get_contents($dir . '/config.json'), true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($c) || empty($c['enabled']) || !filter_var($c['sender'] ?? '', FILTER_VALIDATE_EMAIL)
        || !preg_match('/@tumagointerior\.es$/i', $c['sender']) || !filter_var($c['privacy_email'] ?? '', FILTER_VALIDATE_EMAIL)
        || !is_string($c['controller'] ?? null) || trim($c['controller']) === '' || !is_string($c['secret'] ?? null)
        || !preg_match('/^[a-f0-9]{64}$/i', $c['secret']) || !function_exists('mail') || !function_exists('simplexml_load_file')) {
        throw new RuntimeException('Newsletter not configured');
    }
    $c['dir'] = $dir;
    return $c;
}
function state(array $c, callable $fn) {
    $lock = fopen($c['dir'] . '/state.lock', 'c+');
    if (!$lock) throw new RuntimeException('Lock unavailable');
    chmod($c['dir'] . '/state.lock', 0600);
    $tmp = null;
    try {
        if (!flock($lock, LOCK_EX)) throw new RuntimeException('Lock unavailable');
        $file = $c['dir'] . '/state.json';
        $s = is_file($file) ? json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) :
            ['subscribers'=>[], 'jobs'=>[], 'seen'=>[], 'rates'=>[], 'sent'=>[], 'initialized'=>false, 'last_run'=>0];
        if (!is_array($s) || !isset($s['subscribers'], $s['jobs'], $s['seen'], $s['rates'], $s['sent'], $s['initialized'], $s['last_run'])) throw new RuntimeException('Invalid state');
        $value = $fn($s);
        $tmp = tempnam($c['dir'], 'state-');
        if (!$tmp || !chmod($tmp, 0600) || file_put_contents($tmp, json_encode($s, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) === false || !rename($tmp, $file)) throw new RuntimeException('Write unavailable');
        $tmp = null;
        return $value;
    } finally { if ($tmp && is_file($tmp)) unlink($tmp); flock($lock, LOCK_UN); fclose($lock); }
}
function token(): string { return bin2hex(random_bytes(32)); }
function removeSub(array &$s, string $id): void {
    unset($s['subscribers'][$id]);
    foreach ($s['jobs'] as $key=>$job) if ($job['id'] === $id) unset($s['jobs'][$key]);
}
function clean(array &$s, int $now): void {
    foreach ($s['subscribers'] as $id=>$sub) if ($sub['status']==='pending' && $sub['requested'] < $now-7*DAY) removeSub($s, $id);
    foreach ($s['rates'] as $key=>$times) {
        $times = array_values(array_filter($times, fn($t)=>$t>$now-DAY));
        if ($times) $s['rates'][$key]=$times; else unset($s['rates'][$key]);
    }
    $s['sent'] = array_values(array_filter($s['sent'], fn($t)=>$t>$now-DAY));
}
function html(string $s): string {return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');}
function endpoint(string $action, string $token=''): string { return SITE.'/blog/newsletter.php?action='.$action.($token!==''?'&token='.$token:''); }
function security(): void {
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow');
    header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
}
function page(string $title, string $body, int $status=200): void {
    http_response_code($status); header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.html($title).' | Tu Mago Interior</title><link rel="stylesheet" href="/assets/blog.css"></head><body><main class="article"><a href="/blog/"><img src="/assets/umbral-emblema.webp" alt="Tu Mago Interior" width="64" height="64"></a><h1>'.html($title).'</h1>'.$body.'<p><a href="/blog/">Volver al blog</a></p></main></body></html>';
}
function jsonResponse(array $value, int $status=200): void {http_response_code($status);header('Content-Type: application/json; charset=UTF-8');echo json_encode($value,JSON_UNESCAPED_UNICODE);}
function ready(array $s): bool {return $s['initialized'] && $s['last_run'] >= time()-3600;}
function feed(): array {
    $xml = simplexml_load_file(__DIR__.'/feed.xml', 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    if (!$xml || !isset($xml->channel)) throw new RuntimeException('Invalid RSS');
    $posts=[];
    foreach ($xml->channel->item as $item) {
        $url=trim((string)$item->link);
        if (!preg_match('~^https://tumagointerior\.es/blog/[a-z0-9-]+/$~D',$url)) continue;
        $date=strtotime((string)$item->pubDate);
        if ($date===false || $date>time()) continue;
        $title=trim(strip_tags((string)$item->title));
        if ($title==='') continue;
        $posts[hash('sha256',$url)]=['title'=>$title,'url'=>$url,'description'=>trim(strip_tags((string)$item->description)),'published'=>$date];
    }
    if (!$posts) throw new RuntimeException('No valid RSS posts');
    return $posts;
}
function deliver(array $c, string $to, string $subject, string $body, string $unsubscribe=''): bool {
    if (!filter_var($to,FILTER_VALIDATE_EMAIL)) return false;
    $headers=['From'=>'Tu Mago Interior <'.$c['sender'].'>','Reply-To'=>$c['privacy_email'],'MIME-Version'=>'1.0','Content-Type'=>'text/plain; charset=UTF-8','Content-Transfer-Encoding'=>'base64'];
    if ($unsubscribe!=='') $headers['List-Unsubscribe']='<'.$unsubscribe.'>';
    $subject='=?UTF-8?B?'.base64_encode(preg_replace('/[\r\n]+/',' ',$subject)).'?=';
    return mail($to,$subject,chunk_split(base64_encode($body)), $headers);
}
// Web requests can process only their own confirmation; campaigns remain CLI-only.
function processJob(array $c, ?string $onlyKey=null): ?bool {
    return state($c,function(array &$s)use($c,$onlyKey){
                $now=time();clean($s,$now);
                if(count($s['sent'])>=80) return null;
                // Confirmaciones primero. Se limita el número de intentos incluso si el MTA falla.
                $keys=$onlyKey===null?array_keys($s['jobs']):(isset($s['jobs'][$onlyKey])?[$onlyKey]:[]);
                usort($keys,fn($a,$b)=>($s['jobs'][$a]['kind']==='confirm'?0:1)<=>($s['jobs'][$b]['kind']==='confirm'?0:1) ?: $s['jobs'][$a]['created']<=>$s['jobs'][$b]['created']);
                foreach($keys as $key){
                    $j=$s['jobs'][$key];$sub=$s['subscribers'][$j['id']]??null;
                    if($onlyKey!==null && $j['kind']!=='confirm')continue;
                    if(!$sub || $j['created']<$now-7*DAY || ($j['kind']==='post'&&$sub['status']!=='active') || ($j['kind']==='confirm'&&$sub['status']!=='pending')){unset($s['jobs'][$key]);continue;}
                    if($j['due']>$now)continue;
                    $s['sent'][]=$now;
                    if($j['kind']==='confirm'){
                        $subject='Confirma tu suscripción a Tu Mago Interior';
                        $body="Hola,\n\nHas solicitado recibir las nuevas lecturas de Tu Mago Interior. Para confirmar tu suscripción, abre este enlace y pulsa confirmar:\n".endpoint('confirm',$sub['confirm_token'])."\n\nEl enlace caduca en 7 días. Si no solicitaste la suscripción, puedes ignorar este mensaje.\n\nTu Mago Interior\n".SITE;
                        $unsub='';
                    }else{
                        $post=$j['post'];$subject=$post['title'];
                        $unsub=endpoint('unsubscribe',$sub['unsubscribe_token']);
                        $body="Una nueva reflexión en Tu Mago Interior\n\n".$post['title']."\n\n".$post['description']."\n\nLeer el artículo:\n".$post['url']."\n\nRecibes este mensaje porque confirmaste tu suscripción al blog.\nCancelar suscripción: ".$unsub."\n\nTu Mago Interior\n".SITE;
                    }
                    // Se mantiene el bloqueo durante la entrega para que una baja no compita con este envío.
                    $ok=deliver($c,$sub['email'],$subject,$body,$unsub);
                    if($ok)unset($s['jobs'][$key]);
                    else{++$j['attempts'];if($j['attempts']>=5)unset($s['jobs'][$key]);else{$j['due']=$now+min(DAY,3600*(2**($j['attempts']-1)));$s['jobs'][$key]=$j;}}
                    return $ok;
                }
                return null;
            });
}
function worker(array $c): void {
    $guard=fopen($c['dir'].'/worker.lock','c+');
    if (!$guard || !flock($guard, LOCK_EX|LOCK_NB)) {echo "Worker already running\n";return;}
    chmod($c['dir'].'/worker.lock',0600);
    try {
        $posts=feed();
        $now=time();
        state($c,function(array &$s)use($posts,$now){
            clean($s,$now);
            foreach($posts as $key=>$post) {
                if(isset($s['seen'][$key])) continue;
                $s['seen'][$key]=$now;
                if (!$s['initialized']) continue;
                foreach($s['subscribers'] as $id=>$sub) if($sub['status']==='active' && $sub['confirmed'] <= $now) {
                    $jobKey='post-'.$key.'-'.$id;
                    $s['jobs'][$jobKey]=['id'=>$id,'kind'=>'post','post'=>$post,'due'=>$now,'attempts'=>0,'created'=>$now];
                }
            }
            $s['initialized']=true;$s['last_run']=$now;
        });
        $attempted=0;$accepted=0;
        for($i=0;$i<8;$i++){
            $jobResult=processJob($c);
            if($jobResult===null)break;
            $attempted++;if($jobResult)$accepted++;
        }
        echo "Newsletter: intentos=$attempted aceptados_por_servidor=$accepted\n";
    } finally {flock($guard,LOCK_UN);fclose($guard);}
}
if(PHP_SAPI==='cli'){
    try{$c=config();if(($argv[1]??'')==='--status'){echo json_encode(state($c,fn(&$s)=>['active'=>count(array_filter($s['subscribers'],fn($v)=>$v['status']==='active')),'pending'=>count(array_filter($s['subscribers'],fn($v)=>$v['status']==='pending')),'queued'=>count($s['jobs']),'ready'=>ready($s)]),JSON_UNESCAPED_UNICODE)."\n";}else worker($c);}catch(Throwable $e){fwrite(STDERR,"Newsletter: configuración o ejecución no disponible.\n");exit(1);}exit;
}
security();
$action=is_string($_GET['action']??null)?$_GET['action']:'';
$method=$_SERVER['REQUEST_METHOD']??'GET';
try {
    $c=config();
    if($action==='status'&&$method==='GET'){jsonResponse(['ready'=>state($c,fn(&$s)=>ready($s))]);exit;}
    if($action==='privacy'&&$method==='GET'){
        page('Privacidad de la suscripción','<p>Responsable: '.html($c['controller']).'. Contacto: <a href="mailto:'.html($c['privacy_email']).'">'.html($c['privacy_email']).'</a>.</p><p>Usamos tu correo para confirmar el alta y avisarte de nuevas publicaciones del blog. La base del tratamiento es tu consentimiento. Conservamos el correo mientras mantengas tu suscripción; las solicitudes sin confirmar caducan a los siete días. Los registros técnicos para limitar abusos se conservan un máximo de 24 horas. El alojamiento y el servicio de correo pueden tratar datos para prestar esos servicios.</p><p>Puedes retirar tu consentimiento en cualquier momento con el enlace de baja de los mensajes, o solicitar acceso, rectificación, supresión, limitación, oposición o portabilidad por escrito al contacto indicado. También puedes presentar una reclamación ante la Agencia Española de Protección de Datos.</p>');exit;
    }
    if($action==='subscribe'&&$method==='POST'){
        $email=$_POST['email']??null;
        $wantsJson=strpos($_SERVER['HTTP_ACCEPT']??'','application/json')!==false;
        $reply=function(string $message,int $status=200)use($wantsJson){if($wantsJson)jsonResponse(['ok'=>$status<400,'message'=>$message],$status);else page($status<400?'Revisa tu correo':'No se pudo completar','<p>'.html($message).'</p>',$status);};
        if(!is_string($email)||strlen($email)>254||!filter_var(trim($email),FILTER_VALIDATE_EMAIL)||($_POST['consent']??'')!=='yes'){
            $reply('Introduce un correo válido y acepta recibir las publicaciones.',400);exit;
        }
        if(!empty($_POST['website'])){$reply('Si la solicitud es válida, recibirás un mensaje de confirmación.');exit;}
        $email=trim($email);
        $id=hash_hmac('sha256',strtolower($email),$c['secret']);
        $ip=hash_hmac('sha256',$_SERVER['REMOTE_ADDR']??'unknown',$c['secret']);
        $result=state($c,function(array &$s)use($id,$ip,$email){
            $now=time();clean($s,$now);
            if(!ready($s))return 'unavailable';
            $times=$s['rates'][$ip]??[];
            if(count($times)>=12||count(array_filter($times,fn($t)=>$t>$now-3600))>=4)return 'rate';
            $s['rates'][$ip][]=$now;
            $old=$s['subscribers'][$id]??null;
            if($old&&($old['status']==='active'||$old['requested']>$now-3600))return 'ok';
            if(count($s['subscribers'])>=10000)return 'unavailable';
            if($old)removeSub($s,$id);
            $s['subscribers'][$id]=['email'=>$email,'status'=>'pending','requested'=>$now,'confirmed'=>0,'consent_version'=>CONSENT_VERSION,'confirm_token'=>token(),'unsubscribe_token'=>token()];
            $s['jobs']['confirm-'.$id]=['id'=>$id,'kind'=>'confirm','created'=>$now,'due'=>$now,'attempts'=>0];return 'ok';
        });
        if($result==='unavailable')$reply('La suscripción por correo no está disponible en este momento.',503);
        elseif($result==='rate')$reply('Demasiadas solicitudes. Inténtalo más tarde.',429);
        else {
            // Persist first, then process only the validated address's own queued confirmation.
            // Shared lock, daily quota and retry schedule prevent concurrent duplicates.
            try { processJob($c,'confirm-'.$id); }
            catch(Throwable $e) { error_log('Newsletter: immediate confirmation deferred'); }
            $reply('Solicitud recibida. Si falta confirmar tu alta, revisa tu correo y la carpeta de spam. Intentamos enviar la confirmación de inmediato; si el envío se retrasa, el sistema lo reintentará automáticamente.');
        }
        exit;
    }
    if(in_array($action,['confirm','unsubscribe'],true)){
        $t=$_GET['token']??'';
        if(!is_string($t)||!preg_match('/^[a-f0-9]{64}$/D',$t)){page('Enlace no válido','<p>El enlace no es válido o ha caducado.</p>',400);exit;}
        $confirm=$action==='confirm';
        if($method==='GET'){
            page($confirm?'Confirma tu suscripción':'Cancelar suscripción','<p>'.($confirm?'Confirma que deseas recibir las nuevas publicaciones.':'Pulsa el botón para dejar de recibir las novedades del blog.').'</p><form method="post" action="'.html(endpoint($action,$t)).'"><button class="btn" type="submit">'.($confirm?'Confirmar suscripción':'Confirmar baja').'</button></form>');exit;
        }
        if($method==='POST'){
            $found=state($c,function(array &$s)use($t,$confirm){
                $now=time();clean($s,$now);
                foreach($s['subscribers'] as $id=>$sub){
                    $key=$confirm?'confirm_token':'unsubscribe_token';
                    if(!isset($sub[$key])||!hash_equals($sub[$key],$t))continue;
                    if(!$confirm){removeSub($s,$id);return true;}
                    if($sub['status']!=='pending')return false;
                    $s['subscribers'][$id]['status']='active';$s['subscribers'][$id]['confirmed']=$now;
                    unset($s['subscribers'][$id]['confirm_token'],$s['jobs']['confirm-'.$id]);return true;
                }return false;
            });
            if(!$found){page('Enlace no disponible','<p>El enlace ha caducado o ya se ha utilizado.</p>',400);exit;}
            page($confirm?'¡Bienvenido al blog!':'Suscripción cancelada','<p>'.($confirm?'Tu suscripción está confirmada. Te avisaremos de las próximas publicaciones.':'Has dejado de recibir las novedades y tu dirección se ha eliminado de la lista.').'</p>');exit;
        }
    }
    page('Suscripción al blog','<p>Regresa al blog para suscribirte a nuestras novedades.</p>',404);
} catch(Throwable $e){
    if($action==='status'){jsonResponse(['ready'=>false],503);}
    elseif($action==='subscribe'&&strpos($_SERVER['HTTP_ACCEPT']??'','application/json')!==false){jsonResponse(['ok'=>false,'message'=>'La suscripción por correo todavía no está disponible.'],503);}
    else page('Suscripción no disponible','<p>La suscripción por correo todavía no está disponible. Puedes seguir leyendo el blog.</p>',503);
}
