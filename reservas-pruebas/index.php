<?php
declare(strict_types=1);
/* Isolated Sandbox prototype. Never accepts live credentials or real bookings. */
const PRIVATE_DIR = __DIR__ . '/../../.tmi-reservas';
const PAYPAL_BASE = 'https://api-m.sandbox.paypal.com';
const RETURN_URL = 'https://tumagointerior.es/reservas-pruebas/';
const TEST_AMOUNT = '1.00';
const TEST_CURRENCY = 'EUR';
function config(): array {
    $file = PRIVATE_DIR . '/config.json';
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
function request(string $path, string $method, array $headers, ?string $body = null, ?array $basic = null): array {
    $ch = curl_init(PAYPAL_BASE . $path);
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
function accessToken(array $c): string {
    $r=request('/v1/oauth2/token','POST',['Accept: application/json','Content-Type: application/x-www-form-urlencoded'],'grant_type=client_credentials',[$c['paypal_client_id'],$c['paypal_client_secret']]);
    if (empty($r['access_token']) || !is_string($r['access_token'])) throw new RuntimeException('TOKEN_MISSING');
    return $r['access_token'];
}
function safeCode(Throwable $e): string {
    $m=$e->getMessage();
    return preg_match('/^(CONFIG_NOT_READABLE|CONFIG_JSON_INVALID|SANDBOX_REQUIRED|CREDENTIALS_MISSING|CURL_MISSING|CURL_INIT|PAYPAL_NETWORK|PAYPAL_HTTP_[0-9]{3}|PAYPAL_RESPONSE|TOKEN_MISSING)$/D',$m)?$m:'CONFIG_OR_RESPONSE_INVALID';
}
if (PHP_SAPI==='cli') {
    try {
        $c=config();
        echo "Config privada: OK\nEntorno: Sandbox (solo pruebas)\n";
        $dirMode=fileperms(PRIVATE_DIR);$fileMode=fileperms(PRIVATE_DIR.'/config.json');
        if ($dirMode===false||$fileMode===false||($dirMode&0077)!==0||($fileMode&0077)!==0) echo "AVISO: revisar permisos de carpeta 700 y archivo 600.\n";
        accessToken($c);
        echo "PayPal Sandbox: CONEXION CORRECTA\nNo se ha creado ninguna orden ni efectuado ningun pago.\n";
        exit(0);
    } catch (Throwable $e) { echo 'PayPal Sandbox: ERROR '.safeCode($e)."\n"; exit(1); }
}
ini_set('display_errors','0');
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
function h(string $s): string {return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function uuid(): string {return bin2hex(random_bytes(16));}
function post(string $key): string {return is_string($_POST[$key]??null)?$_POST[$key]:'';}
function redirectTo(string $url): never {header('Location: '.$url,true,303);exit;}
$c=[];$ready=false;$error='';$notice='R0';
try {
    $c=config();
    if (($c['enabled']??false)!==true) { $notice='R3'; }
    elseif (!is_string($c['sandbox_test_key']??null) || !preg_match('/^[a-f0-9]{64}$/D',$c['sandbox_test_key'])) { $notice='R4'; }
    else {
        $dm=@fileperms(PRIVATE_DIR); $fm=@fileperms(PRIVATE_DIR.'/config.json');
        if ($dm===false || $fm===false || ($dm&0777)!==0700 || ($fm&0777)!==0600) { $notice='R5'; }
        else { $ready=true; $notice='OK'; }
    }
} catch(Throwable $e) {
    $notice=match($e->getMessage()) {
        'CONFIG_NOT_READABLE'=>'R1',
        'CONFIG_JSON_INVALID'=>'R2',
        'SANDBOX_REQUIRED','CREDENTIALS_MISSING'=>'R6',
        'CURL_MISSING'=>'R7',
        default=>'R0'
    };
}
// Payment smoke test completed; keep endpoint closed until explicitly re-enabled in code.
$ready=false; $notice='R8';
if ($ready) {
    session_name('TMIRESERVAS_TEST');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/reservas-pruebas/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    session_start();
    $keyVersion=hash('sha256',$c['sandbox_test_key']);
    if (!hash_equals((string)($_SESSION['key_version']??''),$keyVersion)) {
        $_SESSION=[];session_regenerate_id(true);$_SESSION['key_version']=$keyVersion;
    }
    $_SESSION['csrf']??=uuid();
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if (!hash_equals($_SESSION['csrf'],post('csrf'))) {http_response_code(400);$error='Solicitud no válida.';}
        else {
            $action=post('action');
            try {
                if ($action==='unlock' && !($_SESSION['unlocked']??false)) {
                    if (time()<(int)($_SESSION['next_unlock']??0)) throw new RuntimeException('WAIT');
                    $_SESSION['next_unlock']=time()+5;
                    if (!hash_equals($c['sandbox_test_key'],post('key'))) throw new RuntimeException('KEY');
                    session_regenerate_id(true);$_SESSION['unlocked']=true;$_SESSION['csrf']=uuid();redirectTo(RETURN_URL);
                }
                if (!($_SESSION['unlocked']??false)) throw new RuntimeException('LOCKED');
                if ($action==='create') {
                    if (!empty($_SESSION['order']) && empty($_SESSION['completed'])) throw new RuntimeException('ACTIVE');
                    if (time()<(int)($_SESSION['next_create']??0)) throw new RuntimeException('WAIT');
                    $_SESSION['next_create']=time()+30;
                    $services=['tarot'=>'Tarot evolutivo','registros'=>'Registros akáshicos','umbral'=>'El Umbral de un Nuevo Ciclo'];
                    $service=post('service');$slot=post('slot');
                    if (!isset($services[$service])||!in_array($slot,['demo-1','demo-2','demo-3'],true)) throw new RuntimeException('INVALID');
                    $ref=uuid();
                    $payload=['intent'=>'CAPTURE','purchase_units'=>[['reference_id'=>$ref,'description'=>'PRUEBA SANDBOX - '.$services[$service],'amount'=>['currency_code'=>TEST_CURRENCY,'value'=>TEST_AMOUNT]]],'payment_source'=>['paypal'=>['experience_context'=>['shipping_preference'=>'NO_SHIPPING','user_action'=>'PAY_NOW','return_url'=>RETURN_URL.'?result=approved','cancel_url'=>RETURN_URL.'?result=cancelled']]]];
                    $order=request('/v2/checkout/orders','POST',['Authorization: Bearer '.accessToken($c),'Content-Type: application/json','PayPal-Request-Id: '.$ref,'Prefer: return=representation'],json_encode($payload,JSON_THROW_ON_ERROR));
                    $id=$order['id']??'';
                    if (!is_string($id)||!preg_match('/^[A-Z0-9]{8,40}$/D',$id)) throw new RuntimeException('ORDER');
                    $approval='';
                    foreach($order['links']??[] as $link){if(in_array($link['rel']??'',['approve','payer-action'],true)){ $u=$link['href']??'';if(is_string($u)&&parse_url($u,PHP_URL_SCHEME)==='https'&&in_array(parse_url($u,PHP_URL_HOST),['www.sandbox.paypal.com','sandbox.paypal.com'],true)){$approval=$u;break;} }}
                    if ($approval==='') throw new RuntimeException('ORDER');
                    $_SESSION['order']=['id'=>$id,'ref'=>$ref,'service'=>$service,'slot'=>$slot,'capture_request'=>uuid(),'created'=>time(),'approval'=>$approval];
                    unset($_SESSION['completed']);redirectTo($approval);
                }
                if ($action==='capture') {
                    $o=$_SESSION['order']??null;
                    if (!is_array($o)) throw new RuntimeException('ORDER');
                    if (!empty($_SESSION['completed'])) redirectTo(RETURN_URL.'?result=done');
                    $token=accessToken($c);
                    $r=request('/v2/checkout/orders/'.rawurlencode($o['id']),'GET',['Authorization: Bearer '.$token,'Accept: application/json']);
                    if (($r['id']??'')!==$o['id'] || !in_array($r['status']??'',['APPROVED','COMPLETED'],true)) throw new RuntimeException('NOT_APPROVED');
                    $unit=$r['purchase_units'][0]??[];
                    if (count($r['purchase_units']??[])!==1||($unit['reference_id']??'')!==$o['ref']||($unit['amount']['currency_code']??'')!==TEST_CURRENCY||($unit['amount']['value']??'')!==TEST_AMOUNT) throw new RuntimeException('MISMATCH');
                    if (($r['status']??'')!=='COMPLETED') {
                        $r=request('/v2/checkout/orders/'.rawurlencode($o['id']).'/capture','POST',['Authorization: Bearer '.$token,'Content-Type: application/json','PayPal-Request-Id: '.$o['capture_request'],'Prefer: return=representation'],'{}');
                    }
                    $u=$r['purchase_units'][0]??[];$cap=$u['payments']['captures'][0]??[];
                    if (($r['id']??'')!==$o['id']||($r['status']??'')!=='COMPLETED'||count($r['purchase_units']??[])!==1||($u['reference_id']??'')!==$o['ref']||count($u['payments']['captures']??[])!==1||($cap['status']??'')!=='COMPLETED'||($cap['amount']['currency_code']??'')!==TEST_CURRENCY||($cap['amount']['value']??'')!==TEST_AMOUNT) throw new RuntimeException('PENDING_OR_MISMATCH');
                    $_SESSION['completed']=true;redirectTo(RETURN_URL.'?result=done');
                }
                if ($action==='reset') {unset($_SESSION['order'],$_SESSION['completed']);redirectTo(RETURN_URL);}
            } catch(Throwable $e){$error=match($e->getMessage()){'KEY'=>'Clave de pruebas incorrecta.','WAIT'=>'Espera unos segundos antes de reintentar.','ACTIVE'=>'Hay una orden de prueba en curso. Puedes continuar o reiniciarla.','NOT_APPROVED'=>'La orden todavía no está aprobada.','PENDING_OR_MISMATCH'=>'El pago de prueba no se ha verificado como completado. No se ha registrado ninguna cita.','MISMATCH'=>'La orden no coincide con la prueba.','INVALID'=>'Selecciona un servicio y horario de ejemplo.',default=>'No se pudo completar la operación de prueba. Revisa la configuración y vuelve a intentar.'};}
        }
    }
}
$unlocked=$ready&&($_SESSION['unlocked']??false);$o=$unlocked?($_SESSION['order']??null):null;$done=$unlocked&&($_SESSION['completed']??false);
$csrf=$ready?h($_SESSION['csrf']):'';
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Agenda de pruebas | Tu Mago Interior</title><style>
*{box-sizing:border-box}body{margin:0;background:#f8f5f8;color:#35263e;font:16px/1.6 system-ui,sans-serif}main{max-width:760px;margin:40px auto;padding:30px;background:white;border:1px solid #d6bd8b}h1{font:2.4rem Georgia,serif;margin:12px 0;color:#49334e}label{display:block;font-weight:600;margin-top:16px}select,input{font:inherit;width:100%;padding:12px;border:1px solid #b5a2bd;background:white;color:#35263e}button,.btn{font:inherit;display:inline-block;text-decoration:none;background:#49334e;color:#fff4db;border:1px solid #c4a265;padding:12px 20px;cursor:pointer;margin-top:15px}.note{padding:15px;background:#f3e8f4}.error{padding:12px;border:1px solid #b45;color:#842}.fine{font-size:.85rem;color:#615567}img{width:75px}a{color:#49334e}form{margin-top:12px}@media(max-width:600px){main{margin:12px;padding:20px}}
</style></head><body><main><img src="/assets/umbral-emblema.webp" alt="Tu Mago Interior"><h1>Reserva tu encuentro</h1><p class="note"><strong>Entorno de pruebas.</strong> Esta agenda no ofrece horarios reales, no registra citas y no admite dinero real. No introduzcas datos personales reales.</p>
<?php if($error!==''):?><p class="error" role="alert"><?=h($error)?></p><?php endif;?>
<?php if(!$ready):?><p>El entorno de pruebas aún está desactivado.</p><p class="fine">Referencia de diagnóstico: <?=h($notice)?> · Versión 2.</p><p><a href="/#reservar">Volver a las reservas actuales</a></p>
<?php elseif(!$unlocked):?><form method="post"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="unlock"><label for="key">Clave privada de pruebas</label><input id="key" name="key" type="password" required autocomplete="off"><button>Acceder</button></form>
<?php elseif($done):?><p class="note" role="status">Pago de Sandbox verificado por el servidor: 1,00 EUR de prueba. No se ha registrado ninguna cita real.</p><form method="post"><input type="hidden" name="csrf" value="<?=$csrf?>"><button name="action" value="reset">Nueva prueba</button></form>
<?php elseif(is_array($o)):?><p>Hay una orden de prueba en curso. Si ya la aprobaste en PayPal, verifica el resultado.</p><form method="post"><input type="hidden" name="csrf" value="<?=$csrf?>"><button name="action" value="capture">Verificar y capturar pago de prueba</button></form><p><a href="<?=h($o['approval'])?>">Continuar en PayPal Sandbox</a></p><form method="post"><input type="hidden" name="csrf" value="<?=$csrf?>"><button name="action" value="reset">Reiniciar prueba</button></form>
<?php else:?><form method="post"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="create"><label for="service">Servicio de ejemplo</label><select name="service" id="service"><option value="tarot">Tarot evolutivo · 90 min</option><option value="registros">Registros akáshicos · 90 min</option><option value="umbral">El Umbral · 60 min</option></select><label for="slot">Horario ficticio</label><select id="slot" name="slot"><option value="demo-1">Ejemplo A · 15:00</option><option value="demo-2">Ejemplo B · 17:00</option><option value="demo-3">Ejemplo C · 19:00</option></select><p><strong>Importe ficticio: 1,00 EUR</strong></p><button>Continuar a PayPal Sandbox</button></form><?php endif;?>
<p class="fine">La agenda pública actual sigue funcionando con sus enlaces de reserva habituales.</p></main></body></html>