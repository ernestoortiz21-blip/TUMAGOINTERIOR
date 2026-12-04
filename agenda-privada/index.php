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
// OAuth form POST redirects to Google; browsers may apply form-action to redirects.
if(($_GET['step']??null)==='drive'){
 header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self'; form-action 'self' https://accounts.google.com; frame-ancestors 'none'; base-uri 'none'");
}
const PREVIEW_URL='/agenda-privada/';
const TMI_DEMO_CONTACTS=['demo1'=>['Consultante de prueba 1','consultante1@example.invalid','000 000 001'],'demo2'=>['Consultante de prueba 2','consultante2@example.invalid','000 000 002']];
define('TMI_AGENDA_INTERNAL',true);
require_once __DIR__.'/booking-core.php';
require_once __DIR__.'/legal-core.php';
require_once __DIR__.'/commercial-release.php';
require_once __DIR__.'/security.php';
require_once __DIR__.'/release-policy.php';
require_once __DIR__.'/sandbox-payment.php';
require_once __DIR__.'/hosted-payment-links.php';
require_once __DIR__.'/live-payment-contract.php';
require_once __DIR__.'/live-ledger.php';
require_once __DIR__.'/live-transport.php';
require_once __DIR__.'/live-refunds.php';
require_once __DIR__.'/hosted-payment-report.php';
require_once __DIR__.'/google-calendar.php';
require_once __DIR__.'/live-availability.php';
require_once __DIR__.'/confirmation.php';
require_once __DIR__.'/live-notifications.php';
require_once __DIR__.'/live-flow-test.php';
require_once __DIR__.'/live-operations.php';
require_once __DIR__.'/live-calendar.php';
require_once __DIR__.'/live-mail-queue.php';
require_once __DIR__.'/live-appointments.php';
require_once __DIR__.'/live-reschedule.php';
require_once __DIR__.'/live-form.php';
require_once __DIR__.'/live-countries.php';
require_once __DIR__.'/live-checkout.php';
require_once __DIR__.'/public-availability.php';
require_once __DIR__.'/live-return.php';
require_once __DIR__.'/commercial-checkout.php';
require_once __DIR__.'/commercial-session.php';
require_once __DIR__.'/withdrawal.php';
require_once __DIR__.'/consultant-dashboard.php';
require_once __DIR__.'/google-drive.php';
require_once __DIR__.'/drive-oauth.php';
require_once __DIR__.'/drive-resources.php';
require_once __DIR__.'/drive-resource-store.php';
require_once __DIR__.'/drive-picker-view.php';
require_once __DIR__.'/drive-admin.php';
require_once __DIR__.'/consultant-expedient.php';
require_once __DIR__.'/drive-worker.php';
require_once __DIR__.'/drive-queue.php';
require_once __DIR__.'/google-docs.php';
require_once __DIR__.'/report-review-admin.php';
require_once __DIR__.'/report-pdf.php';
require_once __DIR__.'/report-delivery.php';
require_once __DIR__.'/report-transport.php';
require_once __DIR__.'/report-queue.php';
require_once __DIR__.'/consent-admin.php';
require_once __DIR__.'/meet-evidence.php';
require_once __DIR__.'/document-sync.php';
function tmiPreviewH(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function tmiPreviewInput(string $k):string{return is_string($_POST[$k]??null)?$_POST[$k]:'';}
function tmiPreviewQuery(string $k):string{return is_string($_GET[$k]??null)?$_GET[$k]:'';}
function tmiPreviewRedirect(string $date='',string $service='',string $view='book',string $step=''):never{
    $params=[];if($date!=='')$params=['date'=>$date,'service'=>$service];
    if($view==='admin')$params['view']='admin';
    if($step!=='')$params['step']=$step;
    header('Location: '.PREVIEW_URL.($params?'?'.http_build_query($params):''),true,303);exit;
}
// Production credential check only. No order creation, capture or live booking route.
function tmiLivePaypalCheck():string{
    $file=DIR_PRIVATE.'/paypal-live.json';
    if(!tmiPreviewPrivateMode($file,0600)||!is_file($file))throw new DomainException('Falta paypal-live.json privado con permisos 600.');
    try{$raw=@file_get_contents($file);if($raw===false)throw new RuntimeException('Read');$cfg=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(Throwable $e){throw new DomainException('No se pudo leer la configuración privada de PayPal real.');}
    unset($raw);
    if(!is_array($cfg)||($cfg['environment']??null)!=='live'||($cfg['payments_enabled']??null)!==false)throw new DomainException('La configuración debe indicar live y mantener payments_enabled en false.');
    foreach(['paypal_client_id','paypal_client_secret'] as $k){
        $v=$cfg[$k]??null;
        if(!is_string($v)||strlen($v)<15||strlen($v)>300||str_starts_with($v,'PEGAR_')||preg_match('/\s/',$v))throw new DomainException('Credenciales Live incompletas.');
    }
    if(!function_exists('curl_init'))throw new DomainException('cURL no disponible.');
    $ch=curl_init('https://api-m.paypal.com/v1/oauth2/token');
    if(!$ch)throw new DomainException('No se pudo iniciar la conexión.');
    try{
        if(!curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>'grant_type=client_credentials',CURLOPT_HTTPHEADER=>['Accept: application/json','Content-Type: application/x-www-form-urlencoded'],CURLOPT_HTTPAUTH=>CURLAUTH_BASIC,CURLOPT_USERPWD=>$cfg['paypal_client_id'].':'.$cfg['paypal_client_secret'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]))throw new RuntimeException('Options');
        $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
        if($raw===false)throw new DomainException('No se pudo conectar con PayPal Live.');
        if($status!==200)throw new DomainException('PayPal Live no autorizó la conexión (HTTP '.$status.'). Revisa las credenciales.');
        $data=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if(!is_string($data['access_token']??null)||$data['access_token']==='')throw new RuntimeException('Token');
        return 'PayPal Live: autenticación aceptada. No se creó ninguna orden ni se realizó ningún cobro.';
    }catch(DomainException $e){throw $e;}catch(Throwable $e){throw new DomainException('No se pudo completar el diagnóstico de PayPal Live.');}finally{curl_close($ch);unset($cfg,$data,$raw);}
}
function tmiPreviewKey():string{
    if(!tmiPreviewPrivateMode(DIR_PRIVATE,0700)||!tmiPreviewPrivateMode(DIR_PRIVATE.'/config.json',0600))throw new RuntimeException('Permisos');
    $raw=@file_get_contents(DIR_PRIVATE.'/config.json');if($raw===false)throw new RuntimeException('Config');
    $c=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
    $k=$c['sandbox_test_key']??null;
    if(($c['environment']??null)!=='sandbox'||!is_string($k)||!preg_match('/^[a-f0-9]{64}$/D',$k))throw new RuntimeException('Config');
    return $k;
}
function tmiPreviewOverlaps(array $state,int $a,int $b):bool{
    foreach($state as $r)if(!tmiPayExpired($r)&&$r['start']<$b&&$r['end']>$a)return true;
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
            foreach($rows as $r)if(!is_array($r)||!is_string($r['id']??null)||!is_int($r['start']??null)||!is_int($r['end']??null)||!is_string($r['service']??null)||!in_array($r['kind']??null,['demo','block','hold','paid'],true))throw new RuntimeException('Storage');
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
// Explicit, private pilot release. Never enables public access.
try{
    $pilotConfig=tmiLiveTransportConfig();$pilotLegal=tmiLiveLegalConfig();
    if(($pilotConfig['private_pilot']??false)===true&&$pilotLegal['approved']===true&&$pilotLegal['terms_version']==='1.0'&&$pilotLegal['tax_status']==='included'){
        define('TMI_LIVE_RELEASE_APPROVED',true);
        define('TMI_LIVE_LEGAL_VERSION','1.0');
    }
    unset($pilotConfig,$pilotLegal);
}catch(Throwable $e){}
try{tmiCommercialReleaseBoot();}catch(Throwable $e){}
// CLI only: no web route can trigger automatic mail. Same private storage and sandbox guard.
if(PHP_SAPI==='cli'){
    if(($argv[1]??'')==='--report-queue'){
        try{echo json_encode(tmiReportQueueRun(),JSON_THROW_ON_ERROR)."\n";exit(0);}
        catch(Throwable $e){fwrite(STDERR,"Cola documental bloqueada o pendiente de revision.\n");exit(1);}
    }
    if(($argv[1]??'')==='--drive-queue'){
        try{echo json_encode(tmiDriveQueueRun(),JSON_THROW_ON_ERROR)."\n";exit(0);}
        catch(Throwable $e){fwrite(STDERR,"Cola Drive bloqueada o no disponible.\n");exit(1);}
    }
    if(($argv[1]??'')==='--smtp-live-queue'){
        try{
            $result=['recovery'=>tmiLiveRecoveryRun()];
            try{tmiLiveWorkerPermit();}catch(DomainException $e){$result['mail']='blocked';echo json_encode($result,JSON_THROW_ON_ERROR)."\n";exit(0);}
            $result['mail']=tmiLiveMailQueueRun();
            $result['withdrawal_ack']=tmiWithdrawalWorker();
            echo json_encode($result,JSON_THROW_ON_ERROR)."\n";exit(0);
        }
        catch(Throwable $e){fwrite(STDERR,"Cola Live bloqueada o no disponible.\n");exit(1);}
    }
    if(($argv[1]??'')!=='--smtp-queue'){fwrite(STDERR,"Uso: php index.php --smtp-queue\n");exit(2);}
    $worker=null;$stage='configuración Sandbox';
    try{
        tmiPreviewKey();
        $stage='configuración SMTP y extensión cURL';
        $file=DIR_PRIVATE.'/smtp-agenda.json';
        $stage='archivo SMTP privado y permisos 600';
        if(!tmiPreviewPrivateMode($file,0600))throw new RuntimeException('SMTP file');
        $stage='lectura y formato JSON SMTP';
        $raw=@file_get_contents($file);
        if($raw===false)throw new RuntimeException('SMTP read');
        json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        unset($raw);
        $stage='función curl_init';
        if(!function_exists('curl_init'))throw new RuntimeException('cURL function');
        $stage='protocolo SMTPS en PHP CLI';
        if(!in_array('smtps',curl_version()['protocols']??[],true))throw new RuntimeException('SMTPS protocol');
        $stage='validación de campos SMTP';
        $smtp=tmiConfirmationSmtpConfig();
        $stage='activación automation_sandbox';
        if(($smtp['automation_sandbox']??false)!==true)throw new RuntimeException('Automation disabled');
        unset($smtp);
        $stage='permisos del bloqueo de la cola';
        $path=DIR_PRIVATE.'/smtp-worker.lock';
        if(is_link($path))throw new RuntimeException('Worker lock');
        $previousUmask=umask(0077);
        try{$worker=@fopen($path,'c+b');}finally{umask($previousUmask);}
        clearstatcache(true,$path);
        if(!$worker||!tmiPreviewPrivateMode($path,0600))throw new RuntimeException('Worker lock');
        if(!flock($worker,LOCK_EX|LOCK_NB)){echo "Cola ocupada.\n";exit(0);}
        $stage='almacenamiento de reservas y procesamiento de cola';
        echo json_encode(tmiMailQueueRun(),JSON_THROW_ON_ERROR)."\n";
    }catch(Throwable $e){fwrite(STDERR,"Cola SMTP Sandbox no ejecutada. Etapa: ".$stage.". PHP ".PHP_VERSION."; cURL ".(extension_loaded('curl')?'disponible':'no disponible').".\n");exit(1);}
    finally{if(is_resource($worker)){flock($worker,LOCK_UN);fclose($worker);}}
    exit(0);
}
$ready=false;$authed=false;$error='';$state=[];$msg='';$zone='Europe/Madrid';$zoneSet=false;
$view=tmiPreviewQuery('view')==='admin'?'admin':'book';
$step=tmiPreviewQuery('step');if(!in_array($step,['dashboard','details','receipt','payment','google','email','consultantes','expedientes','drive','drive-picker','paypal-live','legal','live-admin','live-form','live-receipt','live-return','release-check','live-method','payment-links','commercial-preview','withdrawals'],true))$step='';
$service=tmiPreviewQuery('service');if(!isset(SERVICES[$service]))$service='tarot';
$date=tmiPreviewQuery('date');if(!tmiPreviewValidDate($date))$date=date('Y-m-d',strtotime('+1 day'));
try{
    $secret=tmiPreviewKey();$ready=true;
    ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');ini_set('session.use_trans_sid','0');
    session_name('TMICALENDAR_PREVIEW');
    session_set_cookie_params(['lifetime'=>0,'path'=>PREVIEW_URL,'secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    if(!session_start())throw new RuntimeException('Session');
    $version=hash('sha256',$secret);
    if(!hash_equals((string)($_SESSION['version']??''),$version)){$_SESSION=[];session_regenerate_id(true);$_SESSION['version']=$version;}
    $_SESSION['csrf']??=bin2hex(random_bytes(32));
    $authed=tmiAdminSessionFresh($_SESSION,time());
    if(!$authed&&isset($_SESSION['auth'])){$_SESSION=['version'=>$version,'csrf'=>bin2hex(random_bytes(32))];session_regenerate_id(true);}
    if($authed)$_SESSION['last_seen']=time();
    $requestedZone=tmiPreviewQuery('tz');
    if($authed&&isset(TMI_ZONES[$requestedZone]))$_SESSION['zone']=$requestedZone;
    $zoneSet=isset($_SESSION['zone'])&&is_string($_SESSION['zone'])&&isset(TMI_ZONES[$_SESSION['zone']]);
    if($zoneSet)$zone=$_SESSION['zone'];
    if($view==='admin')$zone='Europe/Madrid';
    if($authed&&$step==='drive'&&isset($_GET['state'])){
        tmiDriveOAuthCallback(tmiPreviewQuery('state'),tmiPreviewQuery('code'));
        $_SESSION['flash']='Autorización Drive guardada. Falta verificar las plantillas.';
        tmiPreviewRedirect('','','book','drive');
    }
    if($authed&&$step==='google'&&isset($_GET['state'])){
        tmiGoogleCallback();tmiPreviewRedirect('','','book','google');
    }
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!hash_equals($_SESSION['csrf'],tmiPreviewInput('csrf')))throw new DomainException('Solicitud no válida. Actualiza la página.');
        $action=tmiPreviewInput('action');
        if($action==='login'){
            if(time()<($_SESSION['next']??0))throw new DomainException('Espera unos segundos antes de reintentar.');
            $_SESSION['next']=time()+5;
            tmiAdminLoginLimit($secret);
            if(!hash_equals($secret,tmiPreviewInput('key')))throw new DomainException('Clave incorrecta.');
            session_regenerate_id(true);$_SESSION['auth']=true;$_SESSION['auth_at']=time();$_SESSION['last_seen']=time();$_SESSION['csrf']=bin2hex(random_bytes(32));tmiPreviewRedirect('','','book','dashboard');
        }
        if(!$authed)throw new DomainException('Acceso privado requerido.');
        if($action==='consent_bridge_publish'){
            $step='expedientes';
            tmiConsentBridgePublish(tmiPreviewInput('id'),tmiPreviewInput('verified')==='1');
            $_SESSION['flash']='Ficha temporal publicada en Drive. Confirma la autorizacion vigente en ChatGPT antes de iniciar el trabajo.';
            tmiPreviewRedirect('','','book','expedientes');
        }
        if($action==='meet_evidence_save'){
            $step='expedientes';$permissions=[];
            foreach(['preparation','transcription','ai_processing','sensitive_data','delivery'] as $k)$permissions[$k]=tmiPreviewInput($k)==='1';
            tmiMeetEvidenceSave(tmiPreviewInput('id'),tmiPreviewInput('notes_doc'),tmiPreviewInput('notes_location'),tmiPreviewInput('verified')==='1',$permissions,tmiPreviewInput('prior_capture')==='1');
            $_SESSION['flash']='Notas y autorizaciones registradas. Envíos bloqueados.';
            tmiPreviewRedirect('','','book','expedientes');
        }
        if($action==='document_sync'){
            $step='expedientes';
            tmiSyncRegister(tmiPreviewInput('id'),tmiPreviewInput('sync_kind'),tmiPreviewInput('verified')==='1');
            $_SESSION['flash']='Documentos comprobados y registrados.';
            tmiPreviewRedirect('','','book','expedientes');
        }
        if(in_array($action,['consent_record','consent_withdraw'],true)){
            $step='expedientes';$permissions=[];
            foreach(['preparation','transcription','ai_processing','sensitive_data','delivery'] as $k)$permissions[$k]=tmiPreviewInput($k)==='1';
            tmiConsentAdminSave(tmiPreviewInput('id'),$permissions,tmiPreviewInput('evidence_ref'),tmiPreviewInput('verified')==='1',$action==='consent_withdraw');
            $_SESSION['flash']='Consentimiento registrado. Envíos bloqueados.';
            tmiPreviewRedirect('','','book','expedientes');
        }
        if($action==='report_delivery_prepare'){
            $step='expedientes';
            tmiReportDeliveryPrepare(tmiPreviewInput('id'),tmiPreviewInput('review_hash'),tmiPreviewInput('pdf_hash'),tmiPreviewInput('recipient'),tmiPreviewInput('delivery_consent_ref'),tmiPreviewInput('delivery_confirmed')==='1');
            $_SESSION['flash']='Correo preparado. Envío real bloqueado; no se ha enviado ningún mensaje.';
            tmiPreviewRedirect('','','book','expedientes');
        }
        if(in_array($action,['report_pdf_download','report_pdf_visual_approve'],true)){
            $step='expedientes';
            $approve=$action==='report_pdf_visual_approve';
            $bytes=tmiReportPdfReviewedAction(tmiPreviewInput('id'),tmiPreviewInput('review_hash'),tmiPreviewInput('pdf_hash'),$approve,tmiPreviewInput('visual_checked')==='1');
            if(!$approve)tmiReportPdfSendPrivate($bytes);
            $_SESSION['flash']='PDF revisado y aprobado. Envío real bloqueado.';
            tmiPreviewRedirect('','','book','expedientes');
        }
        if($action==='report_pdf_export'){
            $step='expedientes';
            tmiReportPdfExportApproved(tmiPreviewInput('id'),tmiPreviewInput('review_hash'));
            $_SESSION['flash']='PDF exportado a almacenamiento privado. Pendiente de comprobación visual; envío bloqueado.';
            tmiPreviewRedirect('','','book','expedientes');
        }
        if(in_array($action,['report_submit','report_approve'],true)){
            $step='expedientes';
            $kind=$action==='report_submit'?'submit':'approve';
            tmiReviewAdminSave(tmiPreviewInput('id'),$kind,tmiPreviewInput('review_hash'),[
                'session_verified'=>tmiPreviewInput('session_verified')==='1',
                'consent_verified'=>tmiPreviewInput('consent_verified')==='1',
                'source_ref'=>tmiPreviewInput('source_ref'),
                'quality_checked'=>tmiPreviewInput('quality_checked')==='1',
                'reader_confirmed'=>tmiPreviewInput('reader_confirmed')==='1'
            ]);
            $_SESSION['flash']=$kind==='submit'?'Informe presentado a revisión.':'Aprobación registrada. Envío bloqueado.';
            tmiPreviewRedirect('','','book','expedientes');
        }
        if($action==='drive_resources_save'){
            $step='drive-picker';
            if(tmiPreviewInput('reviewed')!=='1'||!is_array($_POST['resource']??null))throw new DomainException('Confirma los recursos seleccionados.');
            tmiDriveResourceSave($_POST['resource']);
            $_SESSION['flash']='Recursos documentales verificados y guardados.';
            tmiPreviewRedirect('','','book','drive');
        }
        if($action==='drive_connect'){
            $step='drive';
            header('Location: '.tmiDriveOAuthStart(),true,303);exit;
        }
        if($action==='consultant_discard'){unset($_SESSION['consultant_demo']);$_SESSION['flash']='Ficha temporal descartada.';tmiPreviewRedirect();}
        if($action==='consultant_preview'){
            $step='consultantes';
            $name=trim(tmiPreviewInput('name'));$birth=tmiPreviewInput('birth');$email=trim(tmiPreviewInput('email'));$phone=trim(tmiPreviewInput('phone'));$country=trim(tmiPreviewInput('country'));$tz=tmiPreviewInput('consultant_zone');$svc=tmiPreviewInput('consultant_service');
            $dob=DateTimeImmutable::createFromFormat('!Y-m-d',$birth);
            if(strlen($name)<3||strlen($name)>160||preg_match('/[\x00-\x1f]/',$name)||!$dob||$dob->format('Y-m-d')!==$birth||$birth>date('Y-m-d')||$birth<'1900-01-01'||strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)||!preg_match('/@example\.(invalid|com)$/iD',$email)||!preg_match('/^[+0-9 ()-]{7,30}$/D',$phone)||strlen($country)<2||strlen($country)>80||!isset(TMI_ZONES[$tz],SERVICES[$svc])||tmiPreviewInput('consent')!=='1')throw new DomainException('Revisa los campos y utiliza exclusivamente datos ficticios con correo example.invalid o example.com.');
            $_SESSION['consultant_demo']=['name'=>$name,'birth'=>$birth,'email'=>$email,'phone'=>$phone,'country'=>$country,'zone'=>$tz,'service'=>$svc,'consent_at'=>time(),'consent_version'=>'sandbox-9.1'];
            $_SESSION['zone']=$tz;
            $_SESSION['flash']='Ficha ficticia validada. Selecciona fecha y hora para vincularla a una reserva Sandbox.';
            tmiPreviewRedirect(date('Y-m-d',strtotime('+1 day')),$svc);
        }
        if($action==='live_order_rejected_review'){
            $step='live-admin';
            $id=tmiPreviewInput('id');
            if($id!=='a7bd5b582a6ae5902b540c6e'||tmiPreviewInput('reviewed')!=='1')throw new DomainException('Confirma la revisión del rechazo.');
            $cfg=tmiLiveTransportConfig();
            if($cfg['payments_enabled']!==false)throw new DomainException('Desactiva los cobros antes de cerrar el rechazo.');
            tmiLiveLedgerStore(function(array &$rows)use($id,$cfg){
                $r=tmiLiveFind($rows,$id);
                if($r['order']!=='3XA7256341676333L'||($r['pilot_one_euro']??false)!==true||$r['status']!=='capture_pending')throw new DomainException('Orden no apta.');
                $fresh=tmiLiveTransportGet($r['order']);
                if(($fresh['status']??null)==='COMPLETED'){tmiLiveFinalize($rows,$id,$fresh,$cfg['merchant_id'],time());return;}
                tmiLiveMarkRejected($rows,$id,$fresh,$cfg['merchant_id'],time(),'admin_422_review');
            });
            unset($_SESSION['live_checkout_id'],$_SESSION['live_return_binding'],$_SESSION['live_form_draft']);
            $_SESSION['flash']='Revisión de PayPal completada. Consulta el estado registrado: rechazo archivado o pago conciliado. No se ha iniciado otro cobro.';
            tmiPreviewRedirect('','','book','live-admin');
        }
        if($action==='live_order_archive_missing'){
            $step='live-admin';
            $id=tmiPreviewInput('id');
            if($id!=='53fda9313306fbe0b120d3e2'||tmiPreviewInput('reviewed')!=='1')throw new DomainException('Confirma la revisión administrativa.');
            $cfg=tmiLiveTransportConfig();
            if($cfg['payments_enabled']!==false)throw new DomainException('Desactiva los cobros antes de archivar.');
            tmiLiveLedgerStore(function(array &$rows)use($id){
                foreach($rows as &$r)if($r['id']===$id){
                    if($r['status']!=='order_created'||($r['pilot_one_euro']??false)!==true||tmiLiveExpectedAmount($r)!=='1.00'||($r['expires']??PHP_INT_MAX)>time()||isset($r['capture'])||$r['order']!=='3E8502346B5901422')throw new DomainException('Referencia no apta para archivo.');
                    try{tmiLiveTransportGet($r['order']);}catch(DomainException $e){
                        if($e->getMessage()!=='PayPal consulta de orden: HTTP 404 · RESOURCE_NOT_FOUND. No se ha realizado ningún cobro.')throw $e;
                        $r['status']='cancelled';$r['closed_at']=time();$r['closure_reason']='pilot_missing_reviewed';$r['closure_paypal_status']='RESOURCE_NOT_FOUND';$r['manual_review_at']=time();$r['manual_review_note']='Administrador declara haber revisado actividad comercial; archivo local, no prueba de ausencia de cobro.';return;
                    }
                    throw new DomainException('La orden vuelve a estar disponible. Consulta su estado antes del cierre.');
                }
                throw new DomainException('Referencia no encontrada.');
            });
            unset($_SESSION['live_checkout_id'],$_SESSION['live_return_binding'],$_SESSION['live_form_draft']);
            $_SESSION['flash']='Orden antigua archivada localmente por revisión administrativa y HTTP 404. Historial conservado; no se ha anulado ni reembolsado ningún pago.';
            tmiPreviewRedirect('','','book','live-admin');
        }
        if($action==='live_order_close'){
            $step='live-admin';
            $id=tmiPreviewInput('id');
            if(!preg_match('/^[a-f0-9]{24}$/D',$id))throw new DomainException('Referencia incorrecta.');
            $cfg=tmiLiveTransportConfig();
            if($cfg['payments_enabled']!==false)throw new DomainException('Desactiva los cobros antes de cerrar la referencia.');
            tmiLiveLedgerStore(function(array &$rows)use($id,$cfg){
                foreach($rows as &$r)if($r['id']===$id){
                    if($r['status']!=='order_created'||isset($r['capture']))throw new DomainException('Estado no apto para cierre.');
                    $order=tmiLiveTransportGet($r['order']);
                    $unit=tmiLiveOrderUnit($order,$r);
                    if(empty($cfg['merchant_id'])||($unit['payee']['merchant_id']??null)!==$cfg['merchant_id']||!in_array($order['status']??null,['CREATED','PAYER_ACTION_REQUIRED','VOIDED'],true)||!empty($unit['payments']['captures'])||!empty($unit['payments']['authorizations']))throw new DomainException('Orden no apta para cierre seguro.');
                    $r['status']='cancelled';$r['closed_at']=time();$r['closure_reason']='pilot_unpaid';$r['closure_paypal_status']=$order['status'];return;
                }
                throw new DomainException('Referencia no encontrada.');
            });
            unset($_SESSION['live_checkout_id'],$_SESSION['live_return_binding'],$_SESSION['live_form_draft']);
            $_SESSION['flash']='Referencia local cerrada sin captura. Orden histórica conservada; no se ha anulado la orden en PayPal.';
            tmiPreviewRedirect('','','book','live-admin');
        }
        if($action==='live_order_resume'){
            $step='live-admin';
            $cfg=tmiLiveTransportConfig();tmiLiveTransportPermit($cfg);
            $id=tmiPreviewInput('id');
            if(!preg_match('/^[a-f0-9]{24}$/D',$id))throw new DomainException('Referencia incorrecta.');
            $r=tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFind($rows,$id));
            if($r['status']!=='order_created'||($r['pilot_one_euro']??false)!==true||tmiLiveExpectedAmount($r)!=='1.00'||($r['expires']??0)<=time())throw new DomainException('Orden no disponible o caducada. No repitas el pago.');
            $o=tmiLiveTransportGet($r['order']);$u=tmiLiveOrderUnit($o,$r);
            if(empty($cfg['merchant_id'])||($u['payee']['merchant_id']??null)!==$cfg['merchant_id']||!in_array($o['status']??null,['CREATED','PAYER_ACTION_REQUIRED','APPROVED'],true)||!empty($u['payments']['captures'])||!empty($u['payments']['authorizations']))throw new DomainException('Orden no apta para continuar. Consulta su estado.');
            $_SESSION['live_return_binding']=['id'=>$r['id'],'order'=>$r['order'],'expires'=>time()+86400];
            if($o['status']==='APPROVED'){tmiPreviewRedirect('','','book','live-return');}
            if(!is_string($r['approval']??null)||!tmiLiveTransportApproval($r['approval']))throw new DomainException('Enlace de pago no válido.');
            tmiPreviewRedirect('','','book','live-method');
        }
        if($action==='hosted_report'){
            $step='payment-links';
            if(time()<($_SESSION['hosted_report_next']??0))throw new DomainException('Espera antes de repetir la consulta.');
            $_SESSION['hosted_report_next']=time()+30;
            $_SESSION['hosted_report_result']=tmiHostedReport(trim(tmiPreviewInput('transaction_id')));
            tmiPreviewRedirect('','','book','payment-links');
        }
        if($action==='live_order_inspect'){
            $step='live-admin';
            $id=tmiPreviewInput('id');
            if(!preg_match('/^[a-f0-9]{24}$/D',$id))throw new DomainException('Referencia incorrecta.');
            if(time()<($_SESSION['live_inspect_next']??0))throw new DomainException('Espera antes de repetir la consulta.');
            $_SESSION['live_inspect_next']=time()+15;
            $r=tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFind($rows,$id));
            $cfg=tmiLiveTransportConfig();
            if($cfg['payments_enabled']!==false)throw new DomainException('Desactiva payments_enabled antes de consultar el piloto pendiente.');
            $order=tmiLiveTransportGet($r['order']??'');
            $unit=tmiLiveOrderUnit($order,$r);
            if(($unit['payee']['merchant_id']??null)!==($cfg['merchant_id']??null)||empty($cfg['merchant_id']))throw new DomainException('Comercio receptor no verificado.');
            $status=$order['status']??'UNKNOWN';
            if(!in_array($status,['CREATED','SAVED','APPROVED','VOIDED','COMPLETED','PAYER_ACTION_REQUIRED'],true))$status='UNKNOWN';
            $caps=$unit['payments']['captures']??[];
            $auths=$unit['payments']['authorizations']??[];
            if(!is_array($caps)||!is_array($auths))throw new DomainException('Respuesta de pagos no verificable.');
            $_SESSION['flash']='PayPal Live: '.$status.' · Capturas: '.count($caps).' · Autorizaciones: '.count($auths).' · Importe: '.tmiLiveExpectedAmount($r).' EUR. Consulta sin cobros ni cambios de estado.';
            tmiPreviewRedirect('','','book','live-admin');
        }
        if($action==='live_checkout_start'){
            $step='live-form';
            tmiLiveTransportPermit(tmiLiveTransportConfig());
            if(!defined('TMI_LIVE_LEGAL_VERSION'))throw new DomainException('Condiciones definitivas pendientes.');
            $id=$_SESSION['live_checkout_id']??null;
            if(!is_string($id)||!preg_match('/^[a-f0-9]{24}$/D',$id))throw new DomainException('Actualiza el formulario.');
            $legal=tmiLiveLegalConfig();
            if($legal['approved']!==true||$legal['terms_version']!==TMI_LIVE_LEGAL_VERSION||!in_array($legal['tax_status'],['included','exempt'],true))throw new DomainException('Configuración legal pendiente.');
            $draft=[];foreach(['name','birth','email','phone','country','zone','start','terms','early_service'] as $k)$draft[$k]=substr(tmiPreviewInput($k),0,254);
            $svc=tmiPreviewInput('service');$d=tmiPreviewInput('date');if(!isset(SERVICES[$svc])||!tmiPreviewValidDate($d))throw new DomainException('Servicio o fecha no válidos.');
            $service=$svc;$date=$d;
            if($svc!=='tarot'||tmiPreviewInput('pilot_ack')!=='1')throw new DomainException('Confirma expresamente el pago real de 1 EUR del piloto.');
            $_SESSION['live_form_draft']=['data'=>$draft,'service'=>$service,'date'=>$date,'expires'=>time()+1800];
            $r=tmiLiveCheckoutBegin($_POST,$id);
            $_SESSION['live_return_binding']=['id'=>$r['id'],'order'=>$r['order'],'expires'=>time()+86400];
            unset($_SESSION['live_form_draft']);
            if(!tmiLiveTransportApproval($r['approval']))throw new DomainException('Enlace de pago no válido.');
            tmiPreviewRedirect('','','book','live-method');
        }
        if($action==='live_return_capture'){
            $step='live-return';
            $binding=$_SESSION['live_return_binding']??[];
            tmiLiveReturnExecute($binding,tmiPreviewInput('token'));
            tmiPreviewRedirect('','','book','live-return');
        }
        if($action==='withdrawal_ack_manual'||$action==='withdrawal_resolved'){
            $step='withdrawals';$id=tmiPreviewInput('id');
            if(tmiPreviewInput('reviewed')!=='1'||!preg_match('/^[a-f0-9]{24}$/D',$id))throw new DomainException('Confirma la revisión.');
            tmiWithdrawalStore(function(array &$rows)use($id,$action){
                foreach($rows as &$r)if($r['id']===$id){
                    if($action==='withdrawal_ack_manual'){if($r['ack']==='attempted')throw new DomainException('Envío automático en curso.');$r['ack']='manual_confirmed';$r['ack_finished_at']=time();}
                    else{if(!in_array($r['ack'],['accepted','manual_confirmed'],true))throw new DomainException('Confirma primero el acuse.');$r['state']='resolved';$r['resolved_at']=time();}
                    return;
                }throw new DomainException('Solicitud no encontrada.');
            });
            $_SESSION['flash']='Revisión registrada. No se modificaron citas ni pagos.';
            tmiPreviewRedirect('','','book','withdrawals');
        }
        if($action==='release_preflight'){
            $step='release-check';
            if(time()<($_SESSION['release_preflight_next']??0))throw new DomainException('Espera antes de repetir la comprobación.');
            $_SESSION['release_preflight_next']=time()+60;
            $out=[];
            $probes=[
                'PayPal autenticación'=>fn()=>tmiLivePaypalCheck(),
                'Google eventos'=>fn()=>tmiLiveCalendarDiagnose(),
                'Google disponibilidad'=>fn()=>tmiLiveRequireGoogleBusy(strtotime('tomorrow'),strtotime('+2 days midnight')),
                'SMTP 465'=>function(){if(!str_contains(tmiConfirmationSmtpDiagnose(),'465: Conexión y NOOP aceptados'))throw new DomainException('SMTP no confirmado.');},
                'Contrato'=>function(){$l=tmiLiveLegalConfig();if($l['approved']!==true||!in_array($l['tax_status'],['included','exempt'],true))throw new DomainException('Configuración pendiente.');tmiLiveContractSnapshot($l);},
                'Flujo simulado'=>fn()=>tmiLiveFlowSelfTest(),
                'Notificaciones'=>fn()=>tmiLiveNotificationSelfTest(),
                'Retorno'=>fn()=>tmiLiveReturnSelfTest(),
                'Registro'=>fn()=>tmiLiveLedgerStore(fn(array &$rows)=>count($rows)),
                'Reprogramación simulada'=>fn()=>tmiLiveRescheduleSelfTest(),
                'Cancelación simulada'=>fn()=>tmiLiveCancelPilotTest(),
                'Conciliación de devoluciones'=>fn()=>tmiLiveRefundSelfTest(),
                'Seguridad de sesión'=>fn()=>tmiAdminSecuritySelfTest(),
                'Bloqueo de publicación'=>fn()=>tmiReleasePolicySelfTest(),
                'Retención pública simulada'=>fn()=>tmiPublicHoldSelfTest(),
                'Contratación comercial'=>fn()=>tmiCommercialSelfTest(),
                'Sesión consultante'=>fn()=>tmiCommercialSessionSelfTest(),
                'Límites de solicitudes'=>fn()=>tmiCommercialRateSelfTest(),
                'Desistimiento simulado'=>fn()=>tmiWithdrawalSelfTest()
            ];
            foreach($probes as $label=>$probe){try{$probe();$out[$label]=true;}catch(Throwable $e){$out[$label]=false;}}
            $_SESSION['release_preflight_result']=['at'=>time(),'checks'=>$out];
            tmiPreviewRedirect('','','book','release-check');
        }
        if($action==='live_return_test'){
            $step='paypal-live';$n=tmiLiveReturnSelfTest();
            $_SESSION['flash']='Retorno PayPal Live: '.$n.' casos superados. Sin cobros ni registros reales.';
            tmiPreviewRedirect('','','book','paypal-live');
        }
        if($action==='live_checkout_test'){
            $step='paypal-live';$n=tmiLiveCheckoutSelfTest();
            $_SESSION['flash']='Conexión formulario y pago: '.$n.' casos superados. Sin reservas ni cobros reales.';
            tmiPreviewRedirect('','','book','paypal-live');
        }
        if($action==='live_form_test'){
            $step='paypal-live';$n=tmiLiveFormSelfTest();
            $_SESSION['flash']='Formulario Live: '.$n.' casos superados. Sin datos persistentes ni cobros.';
            tmiPreviewRedirect('','','book','paypal-live');
        }
        if(in_array($action,['live_form_preview','live_form_slots'],true)){
            $step='live-form';
            $draft=[];foreach(['name','birth','email','phone','country','zone','start','terms','early_service'] as $k)$draft[$k]=substr(tmiPreviewInput($k),0,254);
            $svc=tmiPreviewInput('service');$d=tmiPreviewInput('date');
            if(!isset(SERVICES[$svc]))throw new DomainException('Selecciona el servicio antes de continuar.');
            $service=$svc;if(tmiPreviewValidDate($d))$date=$d;
            $_SESSION['live_form_draft']=['data'=>$draft,'service'=>$service,'date'=>$date,'expires'=>time()+1800];
            if($action==='live_form_slots')tmiPreviewRedirect($date,$service,'book','live-form');
            $f=tmiLiveFormValidate($_POST,time());
            $slots=tmiPreviewSlots(date('Y-m-d',$f['start']),SERVICES[$f['service']][1]);
            if(!in_array(['start'=>$f['start'],'end'=>$f['end']],$slots,true))throw new DomainException('Horario no válido para el servicio.');
            $busy=tmiLiveRequireGoogleBusy($f['start'],$f['end']);
            $rows=tmiLiveLedgerStore(fn(array &$rows)=>$rows);
            if(!tmiLiveSlotFree($rows,$busy,$f['start'],$f['end'],time()))throw new DomainException('Horario no disponible.');
            unset($_SESSION['live_form_draft']);
            $sim=$f;$sim['id']=bin2hex(random_bytes(12));$sim['environment']='live';$sim['status']='held';$payload=tmiLiveOrderPayload($sim);
            $_SESSION['live_form_success']=['service'=>$f['service'],'amount'=>$payload['purchase_units'][0]['amount']['value'],'start'=>$f['start'],'end'=>$f['end']];
            $_SESSION['flash']='Formulario enviado correctamente.  '.SERVICES[$f['service']][0].' · '.number_format($f['price_cents']/100,2,',','.').' EUR. Sin reserva ni cobro.';
            tmiPreviewRedirect($date,$service,'book','live-form');
        }
        if($action==='live_refund_inspect'){
            $step='live-admin';$id=tmiPreviewInput('id');
            if(!preg_match('/^[a-f0-9]{24}$/D',$id)||tmiPreviewInput('reviewed')!=='1')throw new DomainException('Confirma la consulta del reembolso.');
            if(time()<($_SESSION['live_refund_next']??0))throw new DomainException('Espera antes de repetir la consulta.');
            $_SESSION['live_refund_next']=time()+30;
            tmiLiveRefundInspect($id,trim(tmiPreviewInput('refund_id')));
            $_SESSION['flash']='Reembolso íntegro verificado en PayPal y registrado. No se ha emitido ningún reembolso nuevo.';
            tmiPreviewRedirect('','','book','live-admin');
        }
        if($action==='public_hold_test'){
            $step='paypal-live';$n=tmiPublicHoldSelfTest();$_SESSION['flash']='Retención pública simulada: '.$n.' casos superados. Sin reservas ni cobros reales.';tmiPreviewRedirect('','','book','paypal-live');
        }
        if($action==='live_security_test'){
            $step='paypal-live';$n=tmiAdminSecuritySelfTest();$_SESSION['flash']='Seguridad de sesión: '.$n.' casos superados.';tmiPreviewRedirect('','','book','paypal-live');
        }
        if($action==='live_refund_test'){
            $step='paypal-live';$n=tmiLiveRefundSelfTest();
            $_SESSION['flash']='Conciliación de devoluciones: '.$n.' casos superados. Sin consultas ni movimientos reales.';
            tmiPreviewRedirect('','','book','paypal-live');
        }
        if($action==='live_pilot_cancel_execute'){
            $step='live-admin';$id=tmiPreviewInput('id');
            if(!preg_match('/^[a-f0-9]{24}$/D',$id)||tmiPreviewInput('reviewed')!=='1')throw new DomainException('Confirma la cancelación del piloto.');
            tmiLiveCancelPilot($id);
            $_SESSION['flash']='Cita cancelada en Google Calendar. Horario liberado en el registro Live. Pago conservado; devolución pendiente de revisión.';
            tmiPreviewRedirect('','','book','live-admin');
        }
        if(in_array($action,['live_appointment_request','live_appointment_withdraw'],true)){
            $step='live-admin';$id=tmiPreviewInput('id');
            if(!preg_match('/^[a-f0-9]{24}$/D',$id)||tmiPreviewInput('reviewed')!=='1')throw new DomainException('Confirma la solicitud administrativa.');
            if($action==='live_appointment_withdraw'){
                tmiLiveLedgerStore(function(array &$rows)use($id){tmiLiveAppointmentWithdrawRequest($rows,$id,time());});
                $_SESSION['flash']='Solicitud retirada. Cita y pago sin cambios.';
            }else{
                $op=tmiPreviewInput('request_type');$new=null;
                if($op==='reschedule'){
                    $raw=tmiPreviewInput('new_start');
                    $dt=DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i',$raw,new DateTimeZone('Europe/Madrid'));
                    if(!$dt||$dt->format('Y-m-d\\TH:i')!==$raw)throw new DomainException('Fecha y hora de Madrid no válidas.');
                    $new=$dt->getTimestamp();
                }
                tmiLiveAppointmentRequestAdmin($id,$op,$new);
                $_SESSION['flash']='Solicitud registrada para revisión. No se ha modificado la cita ni el pago.';
            }
            tmiPreviewRedirect('','','book','live-admin');
        }
        if(in_array($action,['live_appointment_outcome','live_pilot_stop_notifications'],true)){
            $step='live-admin';
            $id=tmiPreviewInput('id');
            if(!preg_match('/^[a-f0-9]{24}$/D',$id)||tmiPreviewInput('reviewed')!=='1')throw new DomainException('Confirma la operación administrativa.');
            tmiLiveLedgerStore(function(array &$rows)use($action,$id){
                if($action==='live_pilot_stop_notifications'){tmiLivePilotStopNotifications($rows,$id,time());return;}
                tmiLiveAppointmentRecordOutcome($rows,$id,tmiPreviewInput('outcome'),time());
            });
            $_SESSION['flash']=$action==='live_pilot_stop_notifications'?'Avisos pendientes del piloto detenidos. El pago, calendario y mensajes ya enviados se conservan.':'Resultado de la cita registrado. El pago se conserva.';
            tmiPreviewRedirect('','','book','live-admin');
        }
        if($action==='live_reschedule_execute'){
            $step='live-admin';$id=tmiPreviewInput('id');
            if(!preg_match('/^[a-f0-9]{24}$/D',$id)||tmiPreviewInput('reviewed')!=='1')throw new DomainException('Confirma el cambio de fecha.');
            tmiLiveRescheduleExecute($id);
            $_SESSION['flash']='Cita reprogramada y evento verificado. Pago original conservado; avisos recalculados.';
            tmiPreviewRedirect('','','book','live-admin');
        }
        if($action==='live_reschedule_test'){
            $step='paypal-live';$n=tmiLiveRescheduleSelfTest();
            $_SESSION['flash']='Reprogramación simulada: '.$n.' casos superados. Sin cambios en reservas, Google Calendar, correos ni pagos reales.';
            tmiPreviewRedirect('','','book','paypal-live');
        }
        if($action==='live_appointment_test'){
            $step='paypal-live';
            $n=tmiLiveAppointmentSelfTest()+tmiLiveAppointmentAdminTest()+tmiLiveAppointmentRequestTest()+tmiLiveCancelPilotTest();
            $_SESSION['flash']='Gestión de citas Live: '.$n.' casos superados. Sin cambios de citas ni devoluciones reales.';
            tmiPreviewRedirect('','','book','paypal-live');
        }
        if($action==='live_mail_queue_test'){
            $step='paypal-live';
            $n=tmiLiveMailQueueSelfTest();
            $_SESSION['flash']='Cola SMTP Live: '.$n.' casos superados. Sin correos enviados ni registros reales.';
            tmiPreviewRedirect('','','book','paypal-live');
        }
        if($action==='live_calendar_test'){
            $step='paypal-live';
            $n=tmiLiveCalendarSelfTest();
            $_SESSION['flash']='Calendario Live: '.$n.' casos superados. Sin eventos reales creados.';
            tmiPreviewRedirect('','','book','paypal-live');
        }
        if($action==='live_calendar_diagnose'){
            $step='paypal-live';
            tmiLiveCalendarDiagnose();
            $_SESSION['flash']='Google Calendar Live: acceso a eventos del calendario principal confirmado. Sin eventos creados.';
            tmiPreviewRedirect('','','book','paypal-live');
        }
        if($action==='live_operations_test'){
            $step='paypal-live';
            $n=tmiLiveOperationsSelfTest();
            $_SESSION['flash']='Operaciones Live: '.$n.' casos superados. Sin cobros ni registros reales.';
            tmiPreviewRedirect('','','book','paypal-live');
        }
        if($action==='live_flow_test'){
            $step='paypal-live';
            $n=tmiLiveFlowSelfTest();
            $_SESSION['flash']='Flujo integral Live simulado: '.$n.' casos superados. Sin órdenes, cobros, eventos, correos ni registros reales.';
            tmiPreviewRedirect('','','book','paypal-live');
        }
        if($action==='live_notifications_test'){
            $step='paypal-live';
            $n=tmiLiveNotificationSelfTest();
            $_SESSION['flash']='Notificaciones Live: '.$n.' casos superados. Sin correos enviados ni eventos creados.';
            tmiPreviewRedirect('','','book','paypal-live');
        }
        if($action==='live_availability_test'){
            $step='paypal-live';
            $n=tmiLiveAvailabilitySelfTest();
            $from=strtotime('tomorrow');$to=$from+86400;
            tmiLiveRequireGoogleBusy($from,$to);
            $_SESSION['flash']='Disponibilidad Live: '.$n.' casos superados. Consulta real de Google Calendar aceptada. Sin reservas ni cobros reales.';
            tmiPreviewRedirect('','','book','paypal-live');
        }
        if($action==='paypal_live_transport_test'){
            $step='paypal-live';
            $n=tmiLiveTransportSelfTest();
            $cfg=tmiLiveTransportConfig();
            if($cfg['payments_enabled']!==false)throw new DomainException('Mantén payments_enabled en false durante las pruebas.');
            $_SESSION['flash']='Transporte Live: '.$n.' casos superados. Cobros bloqueados; sin órdenes ni capturas reales.';
            tmiPreviewRedirect('','','book','paypal-live');
        }
        if($action==='paypal_live_ledger_test'){
            $step='paypal-live';
            $n=tmiLiveLedgerSelfTest();
            $count=tmiLiveLedgerStore(fn(array &$rows)=>count($rows));
            $_SESSION['flash']='Conciliación: '.$n.' casos superados. Almacenamiento privado accesible; '.$count.' transacciones registradas. Sin cobros reales.';
            tmiPreviewRedirect('','','book','paypal-live');
        }
        if($action==='paypal_live_selftest'){
            $step='paypal-live';
            $_SESSION['flash']='Validación local de pagos reales: '.tmiLiveContractSelfTest().' casos superados. Sin conexión de cobro ni órdenes reales.';
            tmiPreviewRedirect('','','book','paypal-live');
        }
        if($action==='paypal_live_check'){
            $step='paypal-live';
            if(time()<($_SESSION['paypal_live_next']??0))throw new DomainException('Espera antes de repetir la comprobación.');
            $_SESSION['paypal_live_next']=time()+30;
            $_SESSION['flash']=tmiLivePaypalCheck();
            tmiPreviewRedirect('','','book','paypal-live');
        }
        if($action==='smtp_diagnose'){
            $step='google';
            if(time()<($_SESSION['smtp_diag_next']??0))throw new DomainException('Espera antes de repetir el diagnóstico.');
            $_SESSION['smtp_diag_next']=time()+30;
            $_SESSION['flash']=tmiConfirmationSmtpDiagnose();
            tmiPreviewRedirect('','','book','google');
        }
        if($action==='smtp_accelerate_demo'){
            $step='email';$id=tmiPreviewInput('id');
            if($id!=='429c10bcb729c6f117444f5d')throw new DomainException('Prueba acelerada no disponible para esta reserva.');
            $_SESSION['email_preview_id']=$id;
            $cfg=tmiConfirmationSmtpConfig();
            if(($cfg['automation_sandbox']??false)!==true)throw new DomainException('Automatización Sandbox desactivada.');
            unset($cfg);
            tmiPreviewStore(function(array &$rows)use($id){
                $now=time();
                foreach($rows as &$row)if($row['id']===$id&&$row['kind']==='paid'){
                    if(!isset(TMI_DEMO_CONTACTS[$row['profile']??''])||!empty($row['smtp_accelerated_at'])||($row['smtp_queue']['confirm']['status']??'')!=='accepted'||($row['smtp_queue']['24h']['status']??'')!=='pending'||($row['smtp_queue']['1h']['status']??'')!=='pending'||$row['start']<=$now+7200||!is_string($row['meet']??null)||!tmiGoogleMeetValid($row['meet']))throw new DomainException('La reserva no reúne las condiciones de la prueba acelerada.');
                    $row['smtp_accelerated_at']=$now;
                    foreach(['24h'=>0,'1h'=>300] as $type=>$delay){
                        $row['smtp_queue'][$type]['original_due']=$row['smtp_queue'][$type]['due'];
                        $row['smtp_queue'][$type]['due']=$now+$delay;
                    }
                    return;
                }
                throw new DomainException('Reserva de prueba no encontrada.');
            });
            $_SESSION['flash']='Prueba acelerada programada: primer recordatorio ahora y segundo en cinco minutos; se procesan por Cron. No se repetirán en sus fechas originales.';
            tmiPreviewRedirect('','','book','email');
        }
        if(in_array($action,['email_test','email_retry'],true)){
            $step='email';$id=tmiPreviewInput('id');
            if(!preg_match('/^[a-f0-9]{24}$/D',$id))throw new DomainException('Referencia no válida.');
            $row=tmiPreviewStore(fn(array &$rows)=>tmiPayFind($rows,$id));
            if(!$row||$row['kind']!=='paid')throw new DomainException('Solo reservas Sandbox verificadas.');
            $_SESSION['email_preview_id']=$id;
            if($action==='email_retry'&&tmiPreviewInput('confirm_retry')!=='1')throw new DomainException('Confirma que revisaste el buzón antes de repetir.');
            tmiConfirmationTestMail($row,$action==='email_retry');
            $_SESSION['flash']='Correo de prueba aceptado por el servidor SMTP. Comprueba tu bandeja de entrada y spam.';
            tmiPreviewRedirect('','','book','email');
        }
        if(in_array($action,['google_connect','google_busy_connect','google_live_connect','google_calendar','google_sync'],true)){
            $step='google';
            if(in_array($action,['google_connect','google_busy_connect','google_live_connect'],true)){tmiGoogleAuthorize($action!=='google_connect',$action==='google_live_connect');tmiPreviewRedirect('','','book','google');}
            if($action==='google_calendar'){tmiGoogleCreateCalendar();$_SESSION['flash']='Calendario secundario de pruebas creado.';tmiPreviewRedirect('','','book','google');}
            $gid=tmiPreviewInput('id');
            if(!preg_match('/^[a-f0-9]{24}$/D',$gid))throw new DomainException('Reserva no válida.');
            $gr=tmiPreviewStore(fn(array &$rows)=>tmiPayFind($rows,$gid));
            if(!$gr||$gr['kind']!=='paid')throw new DomainException('Solo se sincronizan reservas Sandbox verificadas.');
            tmiGoogleSync($gr);$_SESSION['flash']='Evento de prueba sincronizado. Consulta el estado de Meet.';tmiPreviewRedirect('','','book','google');
        }
        if($action==='logout'){$_SESSION=[];session_destroy();tmiPreviewRedirect();}
        if(in_array($action,['pay_continue','pay_verify','pay_cancel'],true)){
            if($view!=='book')throw new DomainException('Acción no disponible.');
            $step='payment';$id=tmiPayActiveId();if($id==='')throw new DomainException('No hay una orden de esta sesión.');
            if($action==='pay_continue')tmiPayContinue($id);
            if($action==='pay_verify'){
                $submitted=tmiPreviewInput('sandbox_order');
                if($submitted!==''){
                    $pr=tmiPreviewStore(fn(array &$rows)=>tmiPayFind($rows,$id));
                    if(!$pr||!hash_equals((string)($pr['order']??''),$submitted))throw new DomainException('Referencia Sandbox incorrecta.');
                }
                tmiPayVerify($id);
            }
            tmiPreviewStore(function(array &$rows)use($id){
                $r=tmiPayFind($rows,$id);
                if($r&&($r['kind']!=='hold'||!empty($r['capture_started'])))throw new DomainException('No se puede liberar una captura pendiente o completada.');
                $rows=array_values(array_filter($rows,fn($r)=>$r['id']!==$id));
            });
            unset($_SESSION['payment_id']);$_SESSION['flash']='Retención de prueba cancelada. No se ha solicitado ninguna captura.';tmiPreviewRedirect();
        }
        if(in_array($action,['demo','block'],true)){
            if(($action==='block')!==($view==='admin'))throw new DomainException('Acción no disponible en esta vista.');
            $profile=tmiPreviewInput('profile');
            $consultant=$action==='demo'?($_SESSION['consultant_demo']??null):null;
            if($action==='demo'&&(!isset(TMI_DEMO_CONTACTS[$profile])||tmiPreviewInput('consent')!=='1'||tmiPreviewInput('booking_policy')!=='1'))throw new DomainException('Selecciona un perfil ficticio y confirma el modo de pruebas.');
            $d=tmiPreviewInput('date');$s=tmiPreviewInput('service');$start=tmiPreviewInput('start');
            if(!tmiPreviewValidDate($d)||!isset(SERVICES[$s])||!ctype_digit($start))throw new DomainException('Horario no válido.');
            if(is_array($consultant)&&($consultant['service']??null)!==$s)throw new DomainException('El servicio no coincide con la ficha. Actualiza la ficha de prueba o descártala.');
            $date=$d;$service=$s;$choice=null;
            foreach(tmiPreviewSlots($d,SERVICES[$s][1]) as $slot)if((string)$slot['start']===$start)$choice=$slot;
            if($choice===null)throw new DomainException('Horario no válido.');
            if($action==='demo'){
                $step='payment';$active=tmiPayActiveId();
                if($active!==''){
                    $prior=tmiPreviewStore(fn(array &$rows)=>tmiPayFind($rows,$active));
                    if($prior&&$prior['kind']==='hold'&&!tmiPayExpired($prior))throw new DomainException('Tienes una orden pendiente. Continúa o cancela esa prueba antes de iniciar otra.');
                    unset($_SESSION['payment_id']);
                }
                tmiPayConfig();
            }
            $record=tmiPreviewStore(function(array &$rows)use($choice,$s,$action,$profile,$zone,$consultant){
                // Expired historical demo rows are not needed.
                $rows=array_values(array_filter($rows,fn($r)=>!tmiPayExpired($r)&&(in_array($r['kind'],['hold','paid'],true)||$r['end']>=time()-86400*7)));
                if(tmiPreviewOverlaps($rows,$choice['start'],$choice['end']))throw new DomainException('Ese horario ya está ocupado.');
                tmiGoogleRequireFree($choice['start'],$choice['end']);
                if(count($rows)>=500)throw new DomainException('Límite de pruebas alcanzado.');
                $record=['id'=>bin2hex(random_bytes(12)),'kind'=>$action,'service'=>$s,'start'=>$choice['start'],'end'=>$choice['end']];
                if($action==='demo'){$record['kind']='hold';$record['profile']=$profile;$record['zone']=$zone;$record['expires']=time()+1200;$record['capture_started']=false;$record['booking_policy_version']='sandbox-10.3.1';$record['booking_policy_accepted_at']=time();if(is_array($consultant)){$record['consultant_demo']=$consultant;$record['price_catalog_cents']=TMI_SERVICE_PRICES_CENTS[$s];$record['zone']=$consultant['zone'];}}
                $rows[]=$record;return $record;
            });
            if($action==='demo'){
                $_SESSION['payment_id']=$record['id'];
                unset($_SESSION['consultant_demo']);
                tmiPayContinue($record['id']);
            }
            $_SESSION['flash']='Bloqueo de prueba guardado.';tmiPreviewRedirect($d,$s,'admin');
        }
        if($action==='remove'){
            if($view!=='admin')throw new DomainException('Acción reservada a la vista de gestión.');
            $id=tmiPreviewInput('id');
            if(!preg_match('/^[a-f0-9]{24}$/D',$id))throw new DomainException('Registro no válido.');
            tmiPreviewStore(function(array &$rows)use($id){
                $r=tmiPayFind($rows,$id);
                if($r&&(in_array($r['kind'],['paid'],true)||($r['kind']==='hold'&&!empty($r['capture_started']))))throw new DomainException('Registro de pago conservado para conciliación. No se puede borrar.');
                $rows=array_values(array_filter($rows,fn($r)=>$r['id']!==$id));
            });
            $_SESSION['flash']='Horario liberado.';tmiPreviewRedirect($date,$service,'admin');
        }
        throw new DomainException('Acción no válida.');
    }
    $msg=(string)($_SESSION['flash']??'');unset($_SESSION['flash']);
}catch(DomainException $e){$error=$e->getMessage();}
catch(Throwable $e){$error='No se pudo completar la operación. Revisa la configuración privada o vuelve a intentar.';if(!isset($_SESSION['csrf'])){$ready=false;$authed=false;}}
$storageOK=false;
if($authed&&$ready){
    try{$state=tmiPreviewStore(function(array &$rows){$rows=array_values(array_filter($rows,fn($r)=>!tmiPayExpired($r)));return $rows;});$storageOK=true;}
    catch(Throwable $e){$error='No se pudo abrir el almacenamiento privado de pruebas.';}
}
$googleBusy=[];$googleBusyOK=true;$googleBusyEnabled=false;
if($authed&&$storageOK&&($step===''||$step==='details')){
 try{$googleBusyEnabled=tmiGoogleBusyEnabled();if($googleBusyEnabled)$googleBusy=tmiGoogleBusy(strtotime('tomorrow'),strtotime('+31 days midnight'));}
 catch(Throwable $e){$googleBusyOK=false;$error='Disponibilidad de Google no verificable. No se admiten nuevas reservas hasta recuperarla.';}
}
$available=$storageOK&&$googleBusyOK?array_values(array_filter(tmiPreviewSlots($date,SERVICES[$service][1]),fn($s)=>!tmiPreviewOverlaps($state,$s['start'],$s['end'])&&!tmiGoogleBusyOverlap($googleBusy,$s['start'],$s['end']))):[];
usort($state,fn($a,$b)=>$a['start']<=>$b['start']);
$pending=$authed&&$storageOK?tmiPayFind($state,tmiPayActiveId()):null;
$receipt=null;if($authed&&$storageOK&&$view==='book'&&$step==='receipt')foreach($state as $row)if($row['id']===($_SESSION['receipt']??null)&&in_array($row['kind'],['demo','paid'],true)){$receipt=$row;break;}
$emailId=tmiPreviewQuery('id');if($emailId==='')$emailId=(string)($_SESSION['email_preview_id']??'');
$emailRow=$authed&&$storageOK&&$step==='email'&&preg_match('/^[a-f0-9]{24}$/D',$emailId)?tmiPayFind($state,$emailId):null;
if($emailRow&&$emailRow['kind']!=='paid')$emailRow=null;
$csrf=$ready?tmiPreviewH((string)($_SESSION['csrf']??'')):'';
if($authed&&$ready&&$step==='drive-picker'&&$view==='book'){
 // A website-restricted Picker API key requires the HTTPS origin as referrer.
 header('Referrer-Policy: strict-origin-when-cross-origin');
 header("Content-Security-Policy: default-src 'self'; script-src 'self' https://apis.google.com https://www.gstatic.com; style-src 'self' 'unsafe-inline'; img-src 'self' data: https://*.gstatic.com; connect-src 'self' https://apis.google.com https://www.googleapis.com https://picker.googleapis.com; frame-src https://docs.google.com https://drive.google.com https://accounts.google.com https://picker.googleapis.com https://*.googleusercontent.com; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
}
if($authed&&$ready&&$step==='payment'){
 header("Content-Security-Policy: default-src 'self'; script-src 'self' https://www.paypal.com https://*.sandbox.paypal.com https://www.paypalobjects.com; style-src 'self' 'unsafe-inline' https://*.paypal.com https://*.paypalobjects.com; img-src 'self' data: https://*.paypal.com https://*.paypalobjects.com; connect-src 'self' https://*.paypal.com https://*.paypalobjects.com; frame-src https://*.paypal.com https://*.paypalobjects.com; form-action 'self' https://*.sandbox.paypal.com; frame-ancestors 'none'; base-uri 'none'");
}
if($authed&&$ready&&$step==='live-method'){
 header("Content-Security-Policy: default-src 'self'; script-src 'self' https://www.paypal.com https://www.paypalobjects.com; style-src 'self' 'unsafe-inline' https://www.paypal.com https://www.paypalobjects.com; img-src 'self' data: https://*.paypal.com https://*.paypalobjects.com; connect-src 'self' https://*.paypal.com https://*.paypalobjects.com; frame-src https://*.paypal.com https://*.paypalobjects.com; form-action 'self' https://*.paypal.com; frame-ancestors 'none'; base-uri 'none'");
}
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Agenda privada | Tu Mago Interior</title><style>
:root{--ink:#29232a;--muted:#665d67;--accent:#49334e;--pale:#f4edf5;--line:#e7d9be;--gold:#c4a265}*{box-sizing:border-box}body{margin:0;background:#ffffff;color:var(--ink);font:15px/1.5 system-ui,-apple-system,sans-serif}a{color:var(--accent)}button,input,select{font:inherit}button,a,input,select{outline-offset:3px}button:focus-visible,a:focus-visible,input:focus-visible,select:focus-visible{outline:2px solid var(--gold)}.wrap{max-width:1120px;margin:48px auto;padding:0 20px}.top{display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;gap:12px}.brand{font-size:12px;letter-spacing:.13em;text-transform:uppercase;color:var(--muted)}.quiet{border:0;background:none;color:var(--accent);cursor:pointer;padding:7px}.notice{font-size:13px;color:var(--muted);background:#fff;border:1px solid var(--line);border-radius:8px;padding:12px 16px;margin:12px 0}.error{color:#842;border-color:#deb5b5}.shell{background:white;border:1px solid var(--line);border-radius:12px;box-shadow:0 12px 40px #49334e0c;display:grid;grid-template-columns:30% 70%;min-height:530px;overflow:hidden}.details{padding:30px 26px;border-right:1px solid var(--line)}.logo{width:70px;height:70px;object-fit:contain;display:block;margin-bottom:18px}.host{font-weight:600;color:var(--muted);font-size:14px}h1{font-size:27px;line-height:1.2;margin:8px 0 22px;letter-spacing:-.03em}h2{font-size:20px;margin:0 0 20px;letter-spacing:-.02em}h3{font-size:15px;font-weight:600;margin:0 0 16px}.meta{display:flex;align-items:center;gap:9px;color:var(--muted);font-weight:600;margin:12px 0}.meta svg{width:19px;height:19px;stroke:currentColor;fill:none;stroke-width:1.6}.details p{color:var(--muted);font-size:14px;margin:22px 0}.switch{display:block;border:1px solid var(--line);border-radius:8px;padding:10px 12px;text-decoration:none;margin:8px 0;color:var(--ink);font-size:13px}.switch.active{background:var(--pale);border-color:#c4a265;color:var(--accent);font-weight:600}.booking{padding:30px}.bookinggrid{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);gap:26px}.monthbar{display:flex;align-items:center;justify-content:space-between;margin:0 0 16px;gap:8px}.monthbar strong{font-weight:600}.arrows{display:flex;gap:8px}.arrow{display:grid;place-items:center;width:34px;height:34px;border-radius:50%;background:var(--pale);color:var(--accent);text-decoration:none;font-size:23px;line-height:1}.arrow.disabled{background:transparent;color:#b8b0b9}.calendar{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:5px;text-align:center;align-items:center}.weekday{font-size:11px;color:var(--muted);font-weight:600;padding:7px 0}.cell{display:grid;place-items:center;min-width:0;aspect-ratio:1;max-width:46px;width:100%;margin:auto;border-radius:50%;text-decoration:none;font-weight:600;color:var(--accent);background:var(--pale)}.cell:hover{background:#eadcf0}.cell.off{background:none;color:#b8b0b9;font-weight:400}.cell.selected{background:var(--accent);color:white}.tz{margin-top:24px;color:var(--muted);font-size:13px}.tz strong{display:block;color:var(--ink);margin-bottom:5px}.times{max-height:420px;overflow:auto;padding-right:3px}.time{display:block;width:100%;text-align:center;border:1px solid #b49a64;border-radius:7px;padding:12px 8px;color:var(--accent);text-decoration:none;font-weight:600;margin:0 0 9px;background:white}.time:hover{border-color:var(--accent);background:var(--pale)}.time.selected{background:var(--accent);color:white;border-color:var(--accent)}.primary{border:1px solid var(--accent);background:var(--accent);color:white;border-radius:7px;padding:12px 16px;cursor:pointer;font-weight:600}.secondary{border:1px solid #b49a64;background:white;color:var(--accent);border-radius:7px;padding:10px 12px;cursor:pointer}.confirm{display:grid;gap:8px;margin:12px 0}.confirm p{margin:0;font-size:13px;color:var(--muted)}.admin{margin-top:22px;background:white;border:1px solid var(--line);border-radius:10px;padding:18px 22px}.admin summary{cursor:pointer;font-weight:600}.entry{display:flex;align-items:center;justify-content:space-between;gap:12px;border-top:1px solid var(--line);padding:12px 0}.fine{font-size:13px;color:var(--muted)}.login{max-width:440px;margin:70px auto;background:#fff;border:1px solid var(--line);border-radius:12px;padding:32px}.login input{display:block;width:100%;border:1px solid #b49a64;border-radius:7px;padding:12px;margin:8px 0 16px}.footer{margin-top:18px;font-size:13px;color:var(--muted)}@media(max-width:850px){.shell{grid-template-columns:1fr}.details{border-right:0;border-bottom:1px solid var(--line)}.booking{padding:24px}.wrap{margin:20px auto}.details{padding:24px}.details p{margin:14px 0}.logo{width:56px;height:56px}}@media(max-width:520px){.wrap{padding:0 10px}.bookinggrid{grid-template-columns:1fr;gap:24px}.booking,.details{padding:20px}.times{max-height:none}.calendar{gap:4px}.cell{max-width:42px}.entry{align-items:flex-start;flex-direction:column}.login{margin:30px 12px;padding:24px}.top{font-size:12px}}
.navlinks{display:flex;align-items:center;gap:14px;flex-wrap:wrap}.navlinks a{text-decoration:none;font-weight:600}.navlinks form{margin:0}.field{display:block;width:100%;border:1px solid #b49a64;border-radius:7px;padding:12px;margin:6px 0 16px;background:white;color:var(--ink)}.formlabel{font-weight:600;display:block}.profilecard{border:1px solid var(--line);border-radius:8px;padding:14px;margin:10px 0 18px}.profilecard p{margin:4px 0}.consent{display:flex;align-items:flex-start;gap:8px;margin:15px 0;color:var(--muted);font-size:13px}.consent input{margin-top:4px;accent-color:var(--accent)}.receipt{max-width:660px;margin:24px auto;text-align:center;padding:35px;background:white;border:1px solid var(--line);border-radius:12px}.receiptmark{width:56px;height:56px;display:grid;place-items:center;margin:auto;background:var(--pale);color:var(--accent);border-radius:50%;font-size:28px}.receipt dl{text-align:left;margin:24px auto;max-width:430px}.receipt dt{font-size:12px;color:var(--muted);margin-top:12px}.receipt dd{margin:0;font-weight:600}.nextlink{display:inline-block;text-decoration:none}.tz select{width:100%;border:1px solid var(--line);border-radius:6px;padding:8px;background:white;color:var(--ink)}.tz button{margin-top:8px}.timedate{display:block;font-size:11px;font-weight:400}.stats{display:flex;gap:20px;flex-wrap:wrap;margin:16px 0}.stat{padding:10px 16px;border:1px solid var(--line);border-radius:8px}.stat strong{display:block;font-size:24px}.back{display:inline-block;margin-bottom:18px}.steps{font-size:12px;color:var(--muted);margin-bottom:16px}.admin h2{margin-bottom:8px}

/* White brand palette; existing geometry and responsive rules unchanged. */
h1,h2,.monthbar strong{color:var(--accent)}.brand{color:#80602d}.shell,.admin,.login,.receipt{background:#fff}.switch.active{background:#fff;border-color:var(--gold)}.cell.selected,.time.selected,.primary{background:var(--accent);color:#fff;border-color:var(--accent)}.primary:hover{background:#5b3e65;border-color:#5b3e65}.secondary:hover{background:var(--pale);border-color:var(--gold)}.receiptmark{background:#fff;border:1px solid var(--gold);color:var(--accent)}.error{color:#842;border-color:#deb5b5}

/* Brand gold controls, same circular days and rounded buttons. */
:root{--gold:#c4a265;--calendar-soft:#faf5e9;--calendar-ink:#49334e}
.cell:not(.off):not(.selected),.arrow:not(.disabled){background:var(--calendar-soft);color:var(--calendar-ink);box-shadow:inset 0 0 0 1px #e7d9be}
.cell:not(.off):not(.selected):hover,.arrow:not(.disabled):hover{background:#f0e2c6;box-shadow:inset 0 0 0 1px var(--gold)}
.cell.selected,.time.selected,.primary{background:var(--gold);color:#141210;border-color:var(--gold)}
.cell.selected:hover,.time.selected:hover,.primary:hover{background:#e2c38b;color:#141210;border-color:#c4a265}
.cell.off{background:transparent;color:#a69da8}
.time,.secondary{background:#fff;color:#49334e;border-color:var(--gold)}
.time:not(.selected):hover,.secondary:hover{background:var(--calendar-soft);color:#49334e;border-color:var(--gold)}
.switch.active{background:var(--calendar-soft);border-color:var(--gold)}
.receiptmark{background:var(--calendar-soft);color:#80602d;border-color:var(--gold)}
.service-sigil{position:relative;display:grid;place-items:center;isolation:isolate;width:76px;height:76px;margin:0 0 14px;color:#a17b36;background:radial-gradient(circle,#f4edf5,transparent 72%)}
.sigil-orbit{position:absolute;inset:0;width:100%;height:100%;pointer-events:none;overflow:visible}
.service-sigil .service-icon{width:46px;height:46px;position:relative;overflow:visible;transform-origin:center}
.umbral-sigil{width:58px;height:58px;object-fit:contain}
.meta svg{color:#a17b36}
@keyframes tmi-icon-appear{0%{opacity:.55;transform:translateY(7px) scale(.8) rotate(-8deg)}70%{opacity:1;transform:translateY(-2px) scale(1.05) rotate(2deg)}100%{opacity:1;transform:none}}
@keyframes tmi-icon-draw{from{stroke-dashoffset:1}to{stroke-dashoffset:0}}
@keyframes tmi-orbit-enter{0%{opacity:0;transform:rotate(-110deg) scale(.83)}45%{opacity:1}100%{opacity:1;transform:rotate(0) scale(1)}}
@keyframes tmi-slow-orbit{from{transform:rotate(0)}to{transform:rotate(360deg)}}
@keyframes tmi-gentle-float{0%,100%{transform:translateY(0)}50%{transform:translateY(-3px)}}
@media(prefers-reduced-motion:no-preference){
 .service-sigil .service-icon,.umbral-sigil{animation:tmi-icon-appear .95s ease-out both,tmi-gentle-float 8s .95s ease-in-out infinite}
 .service-sigil .sigil-orbit{animation:tmi-orbit-enter 1.45s ease-out both,tmi-slow-orbit 48s 1.45s linear infinite}
 .service-sigil .service-icon path,.service-sigil .service-icon rect,.service-sigil .service-icon circle{stroke-dasharray:1;animation:tmi-icon-draw 1.35s ease-out both}
 .meta svg,.receiptmark{animation:tmi-icon-appear .95s ease-out both}
}
@media(prefers-reduced-motion:reduce){.service-sigil,.service-sigil *,.meta svg,.receiptmark{animation:none!important;stroke-dashoffset:0!important}}
@media(max-width:760px){.logo{margin-left:auto;margin-right:auto}}.time{display:flex;flex-direction:column;text-align:center;align-items:center}.timedate{display:block;font-size:11px;font-weight:400}.tmi-dashboard{max-width:100%;overflow-wrap:anywhere}.tmi-panel-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr));gap:14px;margin:18px 0}.tmi-panel-grid>a,.tmi-panel-grid>div{display:block;padding:20px;border:1px solid #d9cdb5;border-radius:14px;background:#fff;color:#332c22;text-decoration:none}.tmi-panel-grid strong{display:block;font-size:1.25rem;margin-bottom:8px}.tmi-panel-grid>a:focus-visible{outline:3px solid #997a42}.tmi-dashboard details{margin-top:24px}.navlinks{flex-wrap:wrap}</style><script src="/agenda-privada/timezone.js?v=4" defer></script></head><body data-booking-zone="<?=tmiPreviewH($zone)?>" data-booking-view="<?=tmiPreviewH($view)?>" data-booking-step="<?=tmiPreviewH($step)?>" data-booking-authed="<?=$authed?'1':'0'?>"><select id="booking-zone-supported" hidden disabled aria-hidden="true"><?php foreach(TMI_ZONES as $z=>$zn):?><option value="<?=tmiPreviewH($z)?>"><?=tmiPreviewH($zn)?></option><?php endforeach;?></select><main class="wrap">
<div class="top"><div class="brand">Tu Mago Interior · Agenda privada 10.9.39</div><?php if($authed&&$ready):?><nav class="navlinks"><a href="?step=dashboard">Panel de administración</a><a href="<?=PREVIEW_URL?>">Vista de prueba</a><?php if($pending&&$pending['kind']==='hold'):?><a href="?step=payment">Pago pendiente</a><?php endif;?><a href="?view=admin">Gestión de agenda</a><a href="?step=google">Google Calendar</a><a href="?step=expedientes">Consultantes</a><a href="?step=drive">Google Drive</a><a href="?step=consultantes">Ficha de prueba</a><a href="?step=paypal-live">PayPal real</a><a href="?step=legal">Condiciones legales</a><a href="?step=release-check">Lanzamiento</a><a href="?step=live-admin">Reservas reales</a><a href="?step=withdrawals">Desistimientos</a><a href="?step=commercial-preview">Agenda comercial</a><form method="post"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="quiet" name="action" value="logout">Cerrar sesión</button></form></nav><?php endif;?></div>
<p class="notice"><strong>Agenda privada.</strong> <?php if(in_array($step,['live-form','live-method','live-return','live-admin','payment-links','paypal-live','release-check'],true)):?>Área Live: los pagos autorizados pueden ser reales. No utilices datos de prueba bancarios.<?php else:?>Pruebas Sandbox: sin dinero real; los eventos de prueba y correos pueden generarse.<?php endif;?> Calendly sigue activo.</p>
<?php if($error!==''):?><p class="notice error" role="alert"><?=tmiPreviewH($error)?></p><?php endif;?>
<?php if($msg!==''):?><p class="notice" role="status"><?=tmiPreviewH($msg)?></p><?php endif;?>
<?php if(!$ready):?><div class="login"><p>Vista privada no disponible.</p></div>
<?php elseif(!$authed):?><div class="login"><img class="logo" src="/assets/umbral-emblema.webp" alt="Tu Mago Interior"><h1>Acceso privado de administración</h1><form method="post"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="login"><label for="key">Clave privada de pruebas</label><input id="key" name="key" type="password" required autocomplete="off"><button class="primary">Acceder</button></form></div>
<?php else:
$months=['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$weekdays=['lunes','martes','miércoles','jueves','viernes','sábado','domingo'];
$min=date('Y-m-d',strtotime('+1 day'));$max=date('Y-m-d',strtotime('+30 days'));
$month=tmiPreviewQuery('month');if(!preg_match('/^[0-9]{4}-[0-9]{2}$/D',$month)||$month<substr($min,0,7)||$month>substr($max,0,7))$month=substr($date,0,7);
$first=new DateTimeImmutable($month.'-01');$previous=$first->modify('-1 month')->format('Y-m');$next=$first->modify('+1 month')->format('Y-m');
$label=$months[(int)$first->format('n')-1].' '.$first->format('Y');
$selected=tmiPreviewQuery('start');$picked=null;foreach($available as $slot)if((string)$slot['start']===$selected)$picked=$slot;
$link=fn(array $p)=>'?'.tmiPreviewH(http_build_query(array_merge($view==='admin'?['view'=>'admin']:[],$p)));
$nav=function(string $m)use($min,$max,$service,$link){$d=max($min,$m.'-01');if($d>$max)$d=$max;return $link(['date'=>$d,'service'=>$service,'month'=>$m]);};
?>
<?php if($view==='book'&&$step==='dashboard'):?>
<section class="admin tmi-dashboard"><h1>Panel de administración</h1><p>Tu Mago Interior · Gestión privada · Hora de Madrid</p>
<?php $dashboardRows=null;try{$dashboardRows=tmiLiveLedgerStore(fn(array &$rows)=>$rows);}catch(Throwable $e){} ?>
<?php if(is_array($dashboardRows)): $today=0;$upcoming=0;$pendingCount=0;foreach($dashboardRows as $dr){if(($dr['status']??null)==='paid'&&!in_array($dr['appointment_status']??null,['cancelled','completed','no_show'],true)&&is_int($dr['start']??null)){if(date('Y-m-d',$dr['start'])===date('Y-m-d'))$today++;if($dr['start']>=time())$upcoming++;}if(in_array($dr['status']??null,['held','order_created','capture_pending'],true))$pendingCount++;}unset($dr,$dashboardRows);?>
<div class="tmi-panel-grid"><div><strong><?=$today?></strong>Citas pagadas de hoy</div><div><strong><?=$upcoming?></strong>Próximas citas pagadas</div><div><strong><?=$pendingCount?></strong>Registros de pago no finalizados</div></div>
<?php else:?><p class="notice">Registro de reservas no disponible. No se pueden verificar los indicadores.</p><?php endif;?>
<h2>Gestión diaria</h2><div class="tmi-panel-grid">
<a href="?step=live-admin"><strong>Reservas y pagos</strong>Consultar cobros, reprogramar y cancelar citas</a>
<a href="?step=expedientes"><strong>Expedientes</strong>Preparación, consentimiento y revisión documental</a>
<a href="?step=withdrawals"><strong>Desistimientos</strong>Revisar solicitudes pendientes</a>
<a href="?step=drive"><strong>Google Drive</strong>Conexión y plantillas</a>
</div><details><summary>Herramientas técnicas y pruebas</summary><p><a href="?view=admin">Agenda de pruebas</a> · <a href="?step=google">Google Calendar de pruebas</a> · <a href="?step=paypal-live">Diagnóstico PayPal</a> · <a href="?step=release-check">Diagnóstico de lanzamiento</a> · <a href="?step=legal">Condiciones legales</a></p></details></section>
<?php elseif($view==='book'&&$step==='withdrawals'):?>
<section class="admin"><h2>Solicitudes de desistimiento</h2><p>El registro no ejecuta cancelaciones ni devoluciones. Verifica cada solicitud sin limitar los derechos legales. Envía un acuse sin demora cuando el automático no esté confirmado.</p>
<?php try{$requests=tmiWithdrawalStore(fn(array &$rows)=>array_reverse($rows));foreach($requests as $wr):?>
<article class="notice"><h3><?=tmiPreviewH(strtoupper($wr['id']))?></h3><p><?=tmiPreviewH($wr['name'])?> · <?=tmiPreviewH($wr['email'])?></p><p>Contrato: <?=tmiPreviewH($wr['reference'])?> · <?=tmiPreviewH(date('d/m/Y h:i A',$wr['received_at']))?> Madrid</p><p>Estado: <?=tmiPreviewH($wr['state'])?> · Acuse: <?=tmiPreviewH($wr['ack'])?></p>
<?php if($wr['state']!=='resolved'):?><form method="post" action="?step=withdrawals"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($wr['id'])?>"><label><input type="checkbox" name="reviewed" value="1" required> Confirmo que he realizado la gestión correspondiente fuera de este formulario.</label><button name="action" value="withdrawal_ack_manual">Registrar acuse manual enviado</button><button name="action" value="withdrawal_resolved">Registrar solicitud resuelta</button></form><?php endif;?>
</article><?php endforeach;if(!$requests)echo '<p>No hay solicitudes registradas.</p>';}catch(Throwable $e){echo '<p>No se pudo consultar el registro privado.</p>';}?></section>
<?php elseif($view==='book'&&$step==='release-check'):?>
<section class="admin"><h2>Preparación del lanzamiento</h2><p class="notice">Diagnóstico de solo lectura. No habilita cobros.</p>
<?php
$checks=[];$diagnostics=[];
foreach(['PayPal'=>'paypal-live.json','Legal'=>'legal-agenda.json'] as $label=>$filename){
    $path=DIR_PRIVATE.'/'.$filename;
    if(!is_file($path)||is_link($path)){$diagnostics[]=$label.': archivo ausente o no permitido.';continue;}
    if(!tmiPreviewPrivateMode($path,0600)){$diagnostics[]=$label.': permisos distintos de 600.';continue;}
    $raw=@file_get_contents($path,false,null,0,16385);
    if($raw===false||strlen($raw)>16384){$diagnostics[]=$label.': archivo ilegible o demasiado grande.';continue;}
    try{$data=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(Throwable $e){$diagnostics[]=$label.': JSON inválido; revisa comas, comillas y llaves.';unset($raw);continue;}
    unset($raw);
    if(!is_array($data)){$diagnostics[]=$label.': se requiere un objeto JSON.';continue;}
    if($label==='PayPal'){
        if(($data['environment']??null)!=='live')$diagnostics[]='PayPal: environment debe ser live.';
        if(!is_bool($data['payments_enabled']??null))$diagnostics[]='PayPal: payments_enabled debe ser booleano.';
        foreach(['paypal_client_id','paypal_client_secret'] as $k){$v=$data[$k]??null;if(!is_string($v)||strlen($v)<15||strlen($v)>300||preg_match('/\\s/',$v)||str_starts_with($v,'PEGAR_'))$diagnostics[]='PayPal: formato incorrecto de '.$k.'.';}
        if(!is_string($data['merchant_id']??null)||!preg_match('/^[A-Z0-9]{8,40}$/D',$data['merchant_id']))$diagnostics[]='PayPal: merchant_id ausente o incorrecto.';
    }else{
        foreach(['brand','holder','nif','address','postal_code','city','province','country','email','tax_status','terms_version'] as $k){$v=$data[$k]??null;if(!is_string($v)||trim($v)===''||strlen($v)>300||preg_match('/[\\x00-\\x1f]/',$v))$diagnostics[]='Legal: campo incompleto o formato incorrecto: '.$k.'.';}
        if(!is_string($data['postal_code']??null)||!preg_match('/^[0-9]{5}$/D',$data['postal_code']))$diagnostics[]='Legal: postal_code debe contener cinco dígitos entre comillas.';
        if(!is_string($data['email']??null)||!filter_var($data['email'],FILTER_VALIDATE_EMAIL))$diagnostics[]='Legal: email no válido.';
        if(!in_array($data['tax_status']??null,['pending','unknown','included','exempt'],true))$diagnostics[]='Legal: tax_status no reconocido.';
        if(!is_bool($data['approved']??null))$diagnostics[]='Legal: approved debe ser booleano.';
    }
    unset($data,$v);
}
try{$lc=tmiLiveTransportConfig();$checks['Configuración PayPal Live']=true;$checks['Merchant ID presente']=is_string($lc['merchant_id']??null)&&preg_match('/^[A-Z0-9]{8,40}$/D',$lc['merchant_id'])===1;$checks['Pagos desactivados durante preparación']=$lc['payments_enabled']===false;unset($lc);}catch(Throwable $e){$checks['Configuración PayPal Live']=false;}
try{$gd=tmiGoogleState(fn(array &$v)=>$v);$checks['Permisos Google registrados']=!empty($gd['live_events_enabled'])&&!empty($gd['busy_enabled']);unset($gd);}catch(Throwable $e){$checks['Permisos Google registrados']=false;}
try{$sc=tmiConfirmationSmtpConfig();$checks['SMTP Live configurado']=($sc['automation_live']??false)===true;unset($sc);}catch(Throwable $e){$checks['SMTP Live configurado']=false;}
try{tmiLiveLedgerStore(fn(array &$rows)=>count($rows));$checks['Registro privado accesible']=true;}catch(Throwable $e){$checks['Registro privado accesible']=false;}
try{$legal=tmiLiveLegalConfig();$checks['Archivo legal completo y privado']=true;$checks['Fiscalidad determinada']=in_array($legal['tax_status'],['included','exempt'],true);$checks['Aprobación documental registrada']=$legal['approved']===true;unset($legal);}catch(Throwable $e){$checks['Archivo legal completo y privado']=false;}
$checks['Condiciones legales aprobadas para producción']=defined('TMI_LIVE_LEGAL_VERSION');
$checks['Piloto privado autorizado']=defined('TMI_LIVE_RELEASE_APPROVED')&&TMI_LIVE_RELEASE_APPROVED===true;
try{$policy=tmiReleasePolicyConfig();}catch(Throwable $e){$policy=[];}
$checks=array_merge($checks,tmiReleasePolicyChecks($policy));
$checks['Publicación pública autorizada']=tmiPublicReleaseAllowed($policy);
$checks['Nuevos cobros del piloto bloqueados']=!defined('TMI_NEW_PILOT_ALLOWED');
foreach($checks as $label=>$ok):?><p><?=tmiPreviewH($label)?>: <strong><?=$ok?'Correcto':'Pendiente'?></strong></p><?php endforeach;?>
<form method="post" action="?step=release-check"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="primary" name="action" value="release_preflight">Ejecutar comprobación integral sin cobros</button></form>
<?php $pf=$_SESSION['release_preflight_result']??null;if(is_array($pf)):?><h3>Última comprobación integral</h3><p><?=tmiPreviewH(date('d/m/Y h:i A',$pf['at']))?> · Madrid</p><?php foreach($pf['checks'] as $label=>$ok):?><p><?=tmiPreviewH($label)?>: <strong><?=$ok?'Correcto':'Pendiente'?></strong></p><?php endforeach;?><p>No se han creado órdenes ni eventos, ni se han enviado correos. SMTP comprueba conexión, no entrega.</p><?php endif;?>
<?php foreach($diagnostics as $message):?><p class="notice"><?=tmiPreviewH($message)?></p><?php endforeach;?><p>Siguen pendientes la revisión de seguridad, la prueba de extremo a extremo y la publicación pública. Los indicadores de configuración no prueban una transacción ni una entrega real.</p></section>
<?php elseif($view==='book'&&$step==='commercial-preview'):?>
<section class="admin"><h2>Reserva tu encuentro</h2><p class="notice">Vista privada comercial · Tarifas finales. No se crean órdenes ni se cobra dinero. Calendly sigue activo.</p>
<?php foreach(SERVICES as $key=>$svc):?><div class="notice"><h3><?=tmiPreviewH($svc[0])?></h3><p><?=intval($svc[1])?> minutos · Google Meet</p><p><strong><?=number_format(TMI_SERVICE_PRICES_CENTS[$key]/100,2,',','.')?> €</strong> · Impuestos incluidos cuando procedan</p><a class="primary nextlink" href="?step=live-form&amp;service=<?=tmiPreviewH($key)?>">Elegir fecha y hora</a></div><?php endforeach;?>
<p><a href="?step=release-check">Comprobación de lanzamiento</a></p></section>
<?php elseif($view==='book'&&$step==='payment-links'):?>
<section class="admin"><h2>Enlaces de pago PayPal</h2><h3>Consultar pagos de prueba recibidos</h3><p>Solo lectura · últimos dos días · importe positivo de 1 EUR. No asigna pagos a reservas.</p>
<form method="post" action="?step=payment-links"><input type="hidden" name="csrf" value="<?=$csrf?>"><label class="formlabel">ID de transacción del vendedor (opcional)</label><input class="field" name="transaction_id" maxlength="40"><button class="secondary" name="action" value="hosted_report">Consultar transacciones PayPal</button></form>
<?php $report=$_SESSION['hosted_report_result']??null;unset($_SESSION['hosted_report_result']);if(is_array($report)):?><div class="notice"><strong><?=count($report['rows'])?> movimientos de 1 EUR encontrados</strong><p>Consulta: <?=tmiPreviewH($report['checked_at'])?></p><?php foreach($report['rows'] as $tr):?><p>ID: <?=tmiPreviewH($tr['id'])?> · <?=tmiPreviewH($tr['amount'])?><br>Estado PayPal: <?=tmiPreviewH($tr['status'])?> · Tipo: <?=tmiPreviewH($tr['code'])?><br>Fecha: <?=tmiPreviewH($tr['date'])?><br>Referencia adicional: <?=$tr['reference_present']?'Presente':'No informada'?></p><?php endforeach;?><?php if($report['truncated']):?><p>Consulta parcial: utiliza un ID específico.</p><?php endif;?></div><?php endif;?>
<p class="notice">Prueba privada de la página de pago alojada por PayPal. No confirma reservas ni genera citas. Los enlaces comerciales se muestran únicamente como configuración, sin habilitar cobros desde la agenda.</p>
<p>Tarot evolutivo · 30,00 € · Configurado</p>
<p>Registros akáshicos · 65,00 € · Configurado</p>
<p>El Umbral · 60,00 € · Configurado</p>
<p><strong>Prueba de pago · 1,00 €</strong></p>
<p>Prueba de enlace fijo finalizada. No se requieren más pagos por ese enlace.</p>
<p class="fine">Los enlaces fijos son independientes de las reservas. No los utilices para confirmar una cita. Los pagos anteriores se conservan para conciliación administrativa.</p>
<a href="?step=live-admin">Volver a reservas reales</a></section>
<?php elseif($view==='book'&&$step==='live-method'):?>
<section class="admin"><h2>Selecciona tu método de pago</h2>
<?php try{
$cfg=tmiLiveTransportConfig();tmiLiveTransportPermit($cfg);
$binding=$_SESSION['live_return_binding']??[];
$pr=tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFind($rows,(string)($binding['id']??'')));
tmiLiveReturnBinding($binding,$pr,(string)($binding['order']??''),time());
if($pr['status']!=='order_created'||($pr['expires']??0)<=time()||($pr['pilot_one_euro']??false)!==true||tmiLiveExpectedAmount($pr)!=='1.00')throw new DomainException('Orden no disponible.');
$client=$cfg['paypal_client_id'];unset($cfg);
$sdk='https://www.paypal.com/sdk/js?'.http_build_query(['client-id'=>$client,'currency'=>'EUR','intent'=>'capture','components'=>'buttons,funding-eligibility','enable-funding'=>'card','locale'=>'es_ES']);
?>
<p><strong>1,00 EUR · Piloto privado real</strong></p><p>Selecciona PayPal o tarjeta. Esta orden está vinculada a tu reserva. No guardamos los datos de tu tarjeta. No utilices los enlaces de pago fijos para esta reserva.</p>
<div id="tmi-pay-sdk" data-order="<?=tmiPreviewH($pr['order'])?>" data-csrf="<?=$csrf?>">
<div id="tmi-wallet"></div><div id="tmi-card-button"></div>
<p id="tmi-pay-status" role="status">Cargando métodos de pago…</p></div>
<script src="<?=tmiPreviewH($sdk)?>" defer></script><script src="/agenda-privada/live-checkout-sdk.js?v=10922" defer></script>
<p><a href="?step=live-admin">Consultar estado de la reserva</a></p>
<?php }catch(Throwable $e){?><p>Orden no disponible. Consulta el registro antes de volver a pagar.</p><a href="?step=live-admin">Reservas reales</a><?php }?>
</section>
<?php elseif($view==='book'&&$step==='live-return'):?>
<section class="receipt"><h2>Estado de tu reserva</h2><?php
try{
$binding=$_SESSION['live_return_binding']??[];
$rr=tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFind($rows,(string)($binding['id']??'')));
$token=tmiPreviewQuery('token');if($token==='')$token=(string)($binding['order']??'');
tmiLiveReturnBinding($binding,$rr,$token,time());
$rs=tmiLiveReturnState($rr,time());
if($rs['state']==='confirmed'){echo '<h3>¡Tu encuentro está confirmado!</h3><p><a href="'.tmiPreviewH($rr['meet']).'" rel="noreferrer">Acceder a Google Meet</a></p>';}
elseif($rs['paid'])echo '<h3>Pago verificado</h3><p>Estamos preparando tu enlace. No repitas el pago.</p>';
elseif($rs['state']==='review')echo '<p>Pago en revisión. No repitas el pago.</p>';
elseif(($rr['closure_reason']??null)==='pilot_payer_rejected')echo '<p>Pago rechazado por PayPal. No se confirmó la cita. Contacta con el administrador antes de repetir el pago.</p>';
elseif($rs['state']==='expired')echo '<p>Retención caducada. Si has autorizado un pago, contacta con nosotros antes de repetirlo.</p>';
else echo '<p>Pago pendiente de verificar.</p>';
if($rs['mail_accepted'])echo '<p>Correo aceptado por el servidor de envío.</p>';
if(in_array($rs['state'],['awaiting_payment','review'],true)&&tmiPreviewQuery('cancel')!=='1'):?>
<form method="post" action="?step=live-return"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="token" value="<?=tmiPreviewH($token)?>"><button class="primary" name="action" value="live_return_capture">Verificar pago</button></form>
<?php endif;
}catch(Throwable $e){echo '<p>No se pudo identificar la reserva. Contacta con nosotros antes de repetir el pago.</p>';}
?></section>
<?php elseif($view==='book'&&$step==='live-receipt'):?>
<section class="receipt"><p class="notice">Vista ilustrativa privada · No existe una reserva ni un pago real.</p><div class="receiptmark" aria-hidden="true">✓</div><h1>¡Tu encuentro está confirmado!</h1><p>Gracias por reservar este espacio para ti. Cuando tu pago y cita estén verificados, encontrarás aquí los datos de tu sesión.</p><dl><dt>Servicio</dt><dd>Tarot evolutivo</dd><dt>Importe</dt><dd>30,00 EUR</dd><dt>Estado</dt><dd>Ejemplo de pago y cita confirmados</dd></dl><p>La confirmación de producción mostrará el enlace de Google Meet y el estado real del correo.</p><p class="fine">Si el pago necesita revisión, verás un aviso distinto y no deberás repetir el pago. Si el pago está verificado pero falta el enlace Meet, se indicará que la cita está pendiente de sincronización.</p><a class="secondary nextlink" href="?step=paypal-live">Volver a comprobaciones</a></section>
<?php elseif($view==='book'&&$step==='live-form'):?>
<?php
$lf=$_SESSION['live_form_draft']??[];
if(($lf['expires']??0)<time()){unset($_SESSION['live_form_draft']);$lf=[];}
$ld=($lf['service']??null)===$service?($lf['data']??[]):[];
$pilot=false; // Pilot completed. Commercial preview does not accept payments.
$_SESSION['live_checkout_id']??=bin2hex(random_bytes(12));
$lfSlots=[];$lfAvailability=true;
try{$lfSlots=tmiLiveAvailableSlots($service,$date);}catch(Throwable $e){$lfAvailability=false;}
$lv=fn($k)=>tmiPreviewH((string)($ld[$k]??''));
$sent=$_SESSION['live_form_success']??null;unset($_SESSION['live_form_success']);
?>
<section class="admin"><p><a href="?step=commercial-preview">‹ Volver a servicios</a></p><h2>Reserva tu encuentro</h2><p class="notice"><?=$pilot?'Piloto privado: importe real de 1 EUR, distinto de la tarifa comercial. No es Sandbox.':'Vista privada de ensayo. Introduce exclusivamente datos ficticios y correo @example.invalid. No se realizará ningún pago.'?></p><?php if(!$lfAvailability):?><p class="notice">No se pudo verificar la disponibilidad. No se ofrecen horarios hasta recuperar la conexión.</p><?php elseif(!$lfSlots):?><p class="notice">No quedan horarios disponibles en esta fecha. Selecciona otro día y pulsa Consultar horarios.</p><?php endif;?>
<?php if(is_array($sent)):?><div class="notice" role="status"><strong>✓ Formulario y tarifa validados</strong><p><?=tmiPreviewH(SERVICES[$sent['service']][0])?> · <?=tmiPreviewH($sent['amount'])?> EUR</p><p><?=tmiPreviewH(tmiPreviewLocal($sent['start'],$zone,'d/m/Y h:i A'))?> – <?=tmiPreviewH(tmiPreviewLocal($sent['end'],$zone,'h:i A'))?> (<?=tmiPreviewH(TMI_ZONES[$zone])?>)</p><p>Se ha comprobado el importe de la orden simulada. No se ha contactado con PayPal, reservado la cita ni realizado un cobro.</p><a href="?step=commercial-preview">Volver a servicios</a></div><?php else:?>
<?php if(!isset(SERVICES[tmiPreviewQuery('service')])&&!isset(SERVICES[tmiPreviewInput('service')])):?><p>Selecciona primero el servicio desde la agenda.</p><a class="primary nextlink" href="<?=PREVIEW_URL?>">Elegir servicio</a><?php else:?>
<p><strong><?=tmiPreviewH(SERVICES[$service][0])?></strong> · <?=SERVICES[$service][1]?> min · <?=number_format(($pilot?100:TMI_SERVICE_PRICES_CENTS[$service])/100,2,',','.')?> €</p>
<form method="post" action="?step=live-form&amp;service=<?=tmiPreviewH($service)?>&amp;date=<?=tmiPreviewH($date)?>"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="service" value="<?=tmiPreviewH($service)?>">
<label class="formlabel">Fecha (Madrid)</label><input class="field" type="date" name="date" value="<?=tmiPreviewH($date)?>" required><button class="secondary" name="action" value="live_form_slots" formnovalidate>Consultar horarios</button>
<label class="formlabel">Horario local (zona automática)</label><select class="field" name="start" id="live-start" required><option value="">Selecciona un horario</option><?php foreach($lfSlots as $sl):?><option value="<?=$sl['start']?>" <?=((string)$sl['start']===($ld['start']??''))?'selected':''?>><?=tmiPreviewH(tmiPreviewLocal($sl['start'],$zone,'d/m/Y h:i A'))?> – <?=tmiPreviewH(tmiPreviewLocal($sl['end'],$zone,'h:i A'))?> · <?=tmiPreviewH(TMI_ZONES[$zone])?></option><?php endforeach;?></select>
<label class="formlabel">Nombre completo</label><input class="field" name="name" maxlength="160" value="<?=$lv('name')?>" required><p class="fine">Escribe todos tus nombres y apellidos, sin abreviaturas ni apodos.</p>
<label class="formlabel">Fecha de nacimiento</label><input class="field" name="birth" type="date" value="<?=$lv('birth')?>" required>
<label class="formlabel">Correo electrónico</label><input class="field" name="email" type="email" value="<?=$lv('email')?>" placeholder="<?=$pilot?'tu@email.com':'prueba@example.invalid'?>" required>
<label class="formlabel" for="live-country">País</label><select class="field" id="live-country" name="country" required><option value="">Selecciona tu país</option><?php foreach(tmiLiveCountries() as $country):?><option value="<?=tmiPreviewH($country['name'])?>" data-prefix="<?=tmiPreviewH($country['prefix'])?>" <?=($ld['country']??'')===$country['name']?'selected':''?>><?=tmiPreviewH($country['name'].' ('.$country['prefix'].')')?></option><?php endforeach;?></select>
<label class="formlabel" for="live-phone">WhatsApp con prefijo internacional</label><input class="field" id="live-phone" name="phone" type="tel" value="<?=$lv('phone')?>" required>
<input type="hidden" name="zone" value="<?=tmiPreviewH($zone)?>" data-auto-zone><p class="fine">Zona horaria automática: <strong data-zone-label><?=tmiPreviewH(TMI_ZONES[$zone])?></strong></p>
<p>Importe: <strong><?=number_format(($pilot?100:TMI_SERVICE_PRICES_CENTS[$service])/100,2,',','.')?> €</strong> · Google Meet · Impuestos incluidos cuando procedan</p>
<p><a href="?step=legal" target="_blank" rel="noopener">Consultar condiciones y privacidad (borrador)</a>. Reprogramación con al menos 48 horas; sin devolución por inasistencia salvo derechos legales.</p>
<label class="consent"><input type="checkbox" name="terms" value="1" <?=($ld['terms']??'')==='1'?'checked':''?> required> He leído las condiciones de contratación y la información de privacidad de esta prueba.</label>
<label class="consent"><input type="checkbox" name="early_service" value="1" <?=($ld['early_service']??'')==='1'?'checked':''?>> Si mi sesión comienza dentro del plazo legal de desistimiento, solicito expresamente su inicio y conozco que perderé el derecho cuando se ejecute íntegramente conforme a la ley.</label>
<?php if($pilot):?><label class="consent"><input type="checkbox" name="pilot_ack" value="1" required> Confirmo que esta prueba privada realizará un pago real de 1 EUR.</label><button class="primary" name="action" value="live_checkout_start" <?=!$lfAvailability?'disabled':''?>>Reservar y pagar 1,00 € · PayPal Live</button><?php else:?><button class="primary" name="action" value="live_form_preview" <?=!$lfAvailability?'disabled':''?>>Validar reserva de prueba · sin pago</button><?php endif;?></form><script src="/agenda-privada/live-form-ui.js" defer></script>
<?php endif;endif;?></section>
<?php elseif($view==='book'&&$step==='live-admin'):?>
<section class="admin"><h2>Reservas de producción</h2><p><a class="secondary nextlink" href="?step=payment-links">Enlaces de pago PayPal · prueba privada</a></p><?php $resume=$_SESSION['live_resume_url']??null;unset($_SESSION['live_resume_url']);if(is_string($resume)&&tmiLiveTransportApproval($resume)):?><p class="notice"><a class="primary nextlink" href="<?=tmiPreviewH($resume)?>" rel="noreferrer">Continuar en PayPal Live · 1,00 €</a></p><?php endif;?><p class="fine">Registro Live independiente de Sandbox. Gestión privada de citas. Las acciones de resultado no modifican pagos ni devuelven dinero.</p>
<?php
$liveRows=null;
try{$liveRows=tmiLiveLedgerStore(fn(array &$rows)=>$rows);}
catch(Throwable $e){echo '<p class="notice">No se puede consultar el registro privado. Revisa permisos o integridad antes de continuar.</p>';}
if(is_array($liveRows)):
$liveCounts=array_fill_keys(['held','order_created','capture_pending','paid','cancelled'],0);
foreach($liveRows as $lr)$liveCounts[$lr['status']]++;
$liveLabels=['held'=>'Retención','order_created'=>'Orden creada','capture_pending'=>'Captura en revisión','paid'=>'Pago verificado','cancelled'=>'Retención cancelada'];
usort($liveRows,fn(array $a,array $b)=>$b['start']<=>$a['start']);
?>
<div class="notice"><strong><?=count($liveRows)?> registros Live</strong><?php foreach($liveCounts as $key=>$count):?><p><?=tmiPreviewH($liveLabels[$key])?>: <?=$count?></p><?php endforeach;?></div>
<?php if(!$liveRows):?><p>No hay reservas reales registradas.</p><?php endif;?>
<?php foreach($liveRows as $lr): $lc=is_array($lr['consultant']??null)?$lr['consultant']:[]; ?>
<div class="notice"><h3><?=tmiPreviewH(SERVICES[$lr['service']][0])?> · <?=tmiPreviewH($liveLabels[$lr['status']])?></h3>
<p>Referencia: <?=tmiPreviewH($lr['id'])?><br>Madrid: <?=tmiPreviewH(tmiPreviewLocal($lr['start'],'Europe/Madrid','d/m/Y h:i A'))?> – <?=tmiPreviewH(tmiPreviewLocal($lr['end'],'Europe/Madrid','h:i A'))?><br>Importe: <?=tmiPreviewH(tmiLiveExpectedAmount($lr))?> EUR</p>
<p>Estado de cita: <?=tmiPreviewH(is_string($lr['appointment_status']??null)?$lr['appointment_status']:'Sin resultado registrado')?></p><?php if(($lr['refund_review']??null)==='pending'):?><p>Devolución: pendiente de conciliación. No hay devolución íntegra verificada.</p><form method="post" action="?step=live-admin"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($lr['id'])?>"><label class="formlabel">ID de reembolso emitido previamente en PayPal</label><input class="field" name="refund_id" maxlength="40" required><label class="consent"><input type="checkbox" name="reviewed" value="1" required> Verificar un reembolso ya realizado; esta operación no devuelve dinero.</label><button class="secondary" name="action" value="live_refund_inspect">Verificar reembolso íntegro</button></form><?php elseif(($lr['refund_review']??null)==='completed'):?><p>Devolución íntegra verificada: <?=tmiPreviewH(tmiLiveExpectedAmount($lr))?> EUR · <?=tmiPreviewH($lr['refund_id'])?></p><?php endif;?><p>Consultante: <?=tmiPreviewH(is_string($lc['name']??null)?$lc['name']:'No registrado')?><br>Correo: <?=tmiPreviewH(is_string($lc['email']??null)?$lc['email']:'No registrado')?></p>
<?php if(isset($lr['order'])):?><form method="post" action="?step=live-admin"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($lr['id'])?>"><button class="secondary" name="action" value="live_order_inspect">Consultar estado real en PayPal</button></form><?php if($lr['status']==='order_created'&&($lr['pilot_one_euro']??false)===true):?><form method="post" action="?step=live-admin"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($lr['id'])?>"><button class="primary" name="action" value="live_order_resume">Recuperar enlace de pago de 1 €</button></form><?php endif;?><?php if($lr['status']==='order_created'):?><form method="post" action="?step=live-admin"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($lr['id'])?>"><label class="consent"><input type="checkbox" required> Confirmo el cierre local de esta referencia sin pago.</label><button class="secondary" name="action" value="live_order_close">Cerrar referencia local sin cobro</button></form><?php endif;?><?php endif;?>
<?php if($lr['id']==='53fda9313306fbe0b120d3e2'&&$lr['status']==='order_created'&&($lr['expires']??PHP_INT_MAX)<=time()):?><form method="post" action="?step=live-admin"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($lr['id'])?>"><label class="consent"><input type="checkbox" name="reviewed" value="1" required> He revisado la actividad de PayPal y no identifico un cobro de esta orden. Entiendo que el archivo local no equivale a una anulación ni a una prueba definitiva de ausencia de cobro.</label><button class="secondary" name="action" value="live_order_archive_missing">Archivar orden antigua no localizable</button></form><?php endif;?>
<?php if($lr['id']==='a7bd5b582a6ae5902b540c6e'&&$lr['status']==='capture_pending'):?><form method="post" action="?step=live-admin"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($lr['id'])?>"><label class="consent"><input type="checkbox" name="reviewed" value="1" required> He comprobado el error PAYER_CANNOT_PAY (debug ca136a4e8bb8d) y la actividad de PayPal.</label><button class="secondary" name="action" value="live_order_rejected_review">Resolver captura rechazada</button></form><?php endif;?>
<?php if(($lr['closure_reason']??null)==='pilot_payer_rejected'):?><p>Pago rechazado por PayPal. Horario liberado; no se ha confirmado la cita.</p><?php endif;?>
<p>Orden: <?=tmiPreviewH($lr['order']??'Pendiente')?><br>Captura: <?=tmiPreviewH($lr['capture']??'Pendiente')?></p>
<p>Condiciones: <?=tmiPreviewH(is_string($lr['policy_version']??null)?$lr['policy_version']:'No registradas')?><?php if(is_int($lr['policy_accepted_at']??null)):?> · <?=tmiPreviewH(tmiPreviewLocal($lr['policy_accepted_at'],'Europe/Madrid','d/m/Y h:i A'))?><?php endif;?></p>
<p>Calendario: <?=tmiPreviewH(is_string($lr['calendar_status']??null)?$lr['calendar_status']:'Pendiente')?><?php if(is_string($lr['meet']??null)&&tmiGoogleMeetValid($lr['meet'])):?> · <a href="<?=tmiPreviewH($lr['meet'])?>" target="_blank" rel="noopener noreferrer">Abrir Meet</a><?php endif;?></p>
<?php foreach(['confirm'=>'Confirmación','24h'=>'Recordatorio 24 h','1h'=>'Recordatorio 1 h','cancel'=>'Aviso de cancelación'] as $jt=>$jl): $job=$lr['notification_jobs'][$jt]??[];?><p><?=tmiPreviewH($jl)?>: <?=tmiPreviewH(is_string($job['status']??null)?$job['status']:'No programado')?><?php if(is_int($job['due']??null)):?> · <?=tmiPreviewH(tmiPreviewLocal($job['due'],'Europe/Madrid','d/m/Y h:i A'))?><?php endif;?></p><?php endforeach;?>
<?php if(is_array($lr['appointment_request']??null)):$ar=$lr['appointment_request'];$al=['reschedule'=>'Reprogramación','cancel_customer'=>'Cancelación solicitada por consultante','cancel_provider'=>'Cancelación por prestador','statutory_review'=>'Revisión de derechos legales'];?>
<div class="notice"><strong>Solicitud pendiente: <?=tmiPreviewH($al[$ar['action']]??'Revisión')?></strong><?php if(isset($ar['new_start'])):?><p>Nueva fecha propuesta: <?=tmiPreviewH(tmiPreviewLocal($ar['new_start'],'Europe/Madrid','d/m/Y h:i A'))?> (Madrid). No retenida.</p><?php endif;?><p>La cita sigue bloqueada hasta verificar cualquier cambio. No se han realizado devoluciones.</p>
<?php if(in_array($ar['action']??null,['cancel_provider','cancel_customer'],true)&&(($lr['pilot_one_euro']??false)!==true||isset($lr['pilot_notifications_stopped_at']))):?>
<form method="post" action="?step=live-admin"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($lr['id'])?>"><label class="consent"><input type="checkbox" name="reviewed" value="1" required> Confirmo cancelar el evento. Se programará aviso al consultante si es una reserva comercial; no se devolverá dinero automáticamente.</label><button class="primary" name="action" value="live_pilot_cancel_execute"><?=isset($lr['cancellation_in_progress'])?'Reconciliar cancelación':'Ejecutar cancelación'?></button></form>
<?php endif;?>
<?php if(($ar['action']??null)==='reschedule'):?><form method="post" action="?step=live-admin"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($lr['id'])?>"><label class="consent"><input type="checkbox" name="reviewed" value="1" required> Confirmo cambiar la fecha y recalcular los avisos, sin nuevo cobro.</label><button class="primary" name="action" value="live_reschedule_execute"><?=isset($lr['reschedule_in_progress'])?'Reconciliar cambio de fecha':'Ejecutar reprogramación'?></button></form><?php endif;?>
<?php if(!isset($lr['cancellation_in_progress'])&&!isset($lr['reschedule_in_progress'])):?><form method="post" action="?step=live-admin"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($lr['id'])?>"><label class="consent"><input type="checkbox" name="reviewed" value="1" required> Confirmo retirar esta solicitud.</label><button class="secondary" name="action" value="live_appointment_withdraw">Retirar solicitud</button></form><?php else:?><p>Cancelación en revisión; el horario sigue bloqueado.</p><?php endif;?></div>
<?php elseif($lr['status']==='paid'&&($lr['appointment_status']??'scheduled')==='scheduled'&&$lr['start']>time()):?>
<form method="post" action="?step=live-admin"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($lr['id'])?>"><label class="formlabel">Solicitar cambio de cita</label><select class="field" name="request_type" required><option value="">Selecciona</option><?php if($lr['start']-time()>=172800):?><option value="reschedule">Reprogramar</option><option value="cancel_customer">Cancelar a petición del consultante</option><?php endif;?><option value="cancel_provider">Cancelar por Tu Mago Interior</option><option value="statutory_review">Revisar derechos legales o devolución</option></select><label class="formlabel">Nueva fecha y hora Madrid (solo reprogramación)</label><input class="field" type="datetime-local" name="new_start" step="1800"><label class="consent"><input type="checkbox" name="reviewed" value="1" required> Registrar solicitud sin modificar todavía el calendario ni el pago.</label><button class="secondary" name="action" value="live_appointment_request">Registrar solicitud</button></form><?php endif;?>
<?php if($lr['status']==='paid'&&($lr['appointment_status']??'scheduled')==='scheduled'&&$lr['end']<=time()):?>
<form method="post" action="?step=live-admin"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($lr['id'])?>"><label class="formlabel">Resultado de la sesión</label><select class="field" name="outcome" required><option value="">Selecciona</option><option value="completed">Realizada</option><option value="no_show">Inasistencia</option></select><label class="consent"><input type="checkbox" name="reviewed" value="1" required> Confirmo el resultado; no se realizará ninguna devolución.</label><button class="secondary" name="action" value="live_appointment_outcome">Guardar resultado</button></form>
<?php endif;?>
<?php if($lr['status']==='paid'&&($lr['pilot_one_euro']??false)===true&&!isset($lr['pilot_notifications_stopped_at'])):?><form method="post" action="?step=live-admin"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($lr['id'])?>"><label class="consent"><input type="checkbox" name="reviewed" value="1" required> Detener los avisos pendientes de esta prueba; conservar el pago y el evento.</label><button class="secondary" name="action" value="live_pilot_stop_notifications">Detener avisos del piloto</button></form><?php elseif(isset($lr['pilot_notifications_stopped_at'])):?><p>Avisos pendientes del piloto detenidos.</p><?php endif;?>
</div><?php endforeach;endif;?>
<p class="fine">Los resultados se registran después de terminar la cita. La reprogramación y cancelación comercial están preparadas para validación privada. Las devoluciones se revisan por separado.</p></section>
<?php elseif($view==='book'&&$step==='legal'):?>
<section class="admin"><h2>Condiciones de contratación y privacidad · Borrador privado</h2><div class="notice"><strong>No publicar todavía.</strong><p>Pendiente de completar identidad legal del prestador, NIF, domicilio, fiscalidad de precios, conservación de datos y garantías de proveedores. No constituye una política definitiva.</p></div>
<?php try{$legal=tmiLiveLegalConfig();?><h3>Identificación del prestador · Vista privada</h3><dl><?php foreach(['brand'=>'Marca','holder'=>'Titular','nif'=>'Identificación fiscal','address'=>'Domicilio','postal_code'=>'Código postal','city'=>'Localidad','province'=>'Provincia','country'=>'País','email'=>'Contacto','tax_status'=>'Estado fiscal','terms_version'=>'Versión'] as $k=>$label):?><dt><?=tmiPreviewH($label)?></dt><dd><?=tmiPreviewH($legal[$k])?></dd><?php endforeach;?></dl><p>Configuración leída correctamente. Esta lectura no constituye aprobación legal.</p><?php unset($legal);}catch(Throwable $e){?><p class="notice">No se pudo validar el archivo legal privado. Comprueba los campos y permisos 600.</p><?php } ?>
<h3>Contratación</h3><p>Sesiones individuales online de acompañamiento espiritual y reflexión, sin garantía de resultados ni sustitución de asistencia médica, psicológica, jurídica o financiera. El servicio, duración, fecha, zona horaria y precio total se mostrarán antes del pago. La confirmación se emitirá por correo tras verificar el pago.</p>
<h3>Cancelación y reprogramación</h3><p>Solicita cambios con al menos 48 horas de antelación a la hora de inicio. Fuera de plazo no se garantiza la reprogramación. En caso de inasistencia no se devolverá el importe salvo cuando corresponda legalmente. Si Tu Mago Interior cancela, podrás elegir otra fecha o solicitar la devolución íntegra.</p>
<h3>Desistimiento</h3><p>Con carácter general, el consumidor puede desistir durante 14 días naturales desde la contratación. Puede comunicar su decisión inequívoca a tumagointerior@tumagointerior.es. Si solicita expresamente comenzar el servicio dentro de ese plazo y después desiste, podrá corresponder un importe proporcional al servicio efectivamente prestado en los supuestos legales. El derecho se pierde tras la ejecución íntegra cuando concurren los requisitos legales de solicitud expresa y conocimiento de dicha pérdida. Las condiciones de cancelación no restringen derechos irrenunciables.</p>
<h3>Privacidad</h3><p>Finalidades previstas: gestionar la reserva, prestar la sesión, gestionar pagos y comunicaciones operativas. Base prevista: medidas precontractuales y ejecución del contrato; obligaciones legales cuando proceda. Los proveedores previstos son alojamiento y correo Hostinger, PayPal y Google Calendar/Meet. Pendiente de verificar sus funciones, transferencias internacionales y garantías.</p><p>El responsable legal y sus datos de contacto completos deben identificarse antes de publicar. Para ejercer derechos de acceso, rectificación, supresión, limitación, oposición y portabilidad, contacto previsto: tumagointerior@tumagointerior.es. También puede reclamarse ante la AEPD. No se recogerá el motivo íntimo de consulta durante el pago. La grabación y transcripción requieren un procedimiento separado; no se autorizan con la reserva.</p>
<h3>Conservación y separación de datos · Propuesta pendiente de validación</h3><p>Los registros contractuales y fiscales se conservarán durante los plazos legales aplicables. Las fichas de acompañamiento, grabaciones y transcripciones se gestionarán separadamente, con acceso restringido y plazos propios. La fecha de nacimiento se utilizará para preparar la sesión, no se remitirá a PayPal ni al calendario. Antes de publicar deberán documentarse los plazos concretos, las bases jurídicas, las funciones de cada proveedor y las garantías de transferencia internacional. La contratación no autoriza el tratamiento de datos sensibles de la sesión.</p>
<h3>Preparación del desistimiento en línea</h3><p>Antes de la apertura pública se revisará la obligación de ofrecer un mecanismo electrónico de desistimiento y acuse de recibo. Este panel no tramita desistimientos ni devoluciones.</p>
<h3>Vista previa de aceptación</h3><p class="fine">Ejemplo no operativo; las casillas no guardan datos.</p>
<label class="consent"><input type="checkbox" disabled> He leído las condiciones de contratación y cancelación y la información de privacidad.</label>
<label class="consent"><input type="checkbox" disabled> Si la sesión comienza dentro del plazo legal de desistimiento, solicito expresamente su inicio y conozco que perderé el derecho cuando se haya ejecutado íntegramente conforme a la ley.</label>
<p class="fine">La publicidad será opcional y separada. No se solicitará autorización de grabación ni publicidad mediante estas casillas.</p></section>
<?php elseif($view==='book'&&$step==='paypal-live'):?>
<section class="admin"><h2>PayPal real · Preparación</h2><div class="notice"><strong>Cobros reales desactivados</strong><p>Esta comprobación verifica únicamente la autenticación de la API Live. No crea órdenes, no captura dinero y no modifica las reservas Sandbox.</p></div>
<p>Archivo privado: <?=tmiPreviewPrivateMode(DIR_PRIVATE.'/paypal-live.json',0600)?'Detectado con permisos 600':'Pendiente de configurar'?>.</p>
<form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="primary" name="action" value="paypal_live_check">Comprobar conexión PayPal Live</button></form>
<form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="secondary" name="action" value="paypal_live_selftest">Validar reglas de pagos reales</button></form><form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="secondary" name="action" value="paypal_live_ledger_test">Validar registro y conciliación</button></form><form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="secondary" name="action" value="paypal_live_transport_test">Validar transporte de pagos reales</button></form><form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="secondary" name="action" value="live_availability_test">Validar disponibilidad y retenciones</button></form><form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="secondary" name="action" value="live_notifications_test">Validar confirmaciones y recordatorios</button></form><form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="primary" name="action" value="live_flow_test">Validar flujo integral simulado</button></form><form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="primary" name="action" value="live_operations_test">Validar operaciones y recuperación</button></form><form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="secondary" name="action" value="live_calendar_test">Validar calendario y Meet Live</button></form><form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="secondary" name="action" value="live_calendar_diagnose">Comprobar acceso al calendario principal</button></form><form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="secondary" name="action" value="live_mail_queue_test">Validar cola de correos de producción</button></form><form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="secondary" name="action" value="live_appointment_test">Validar cancelaciones e inasistencias</button></form><form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="primary" name="action" value="live_reschedule_test">Validar reprogramación simulada</button></form><form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="secondary" name="action" value="live_refund_test">Validar conciliación de devoluciones</button></form><form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="secondary" name="action" value="live_security_test">Validar seguridad de sesión</button></form><form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="secondary" name="action" value="public_hold_test">Validar retención pública simulada</button></form><form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="secondary" name="action" value="live_form_test">Validar formulario definitivo</button></form><form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="primary" name="action" value="live_checkout_test">Validar conexión formulario y pago</button></form><form method="post" action="?step=paypal-live"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="primary" name="action" value="live_return_test">Validar retorno y confirmación de PayPal</button></form><p><a class="secondary nextlink" href="?step=live-receipt">Ver pantalla de confirmación de prueba</a></p><h3>Tarifas definitivas</h3><?php foreach(SERVICES as $k=>$v):?><p><?=tmiPreviewH($v[0])?> · <?=$v[1]?> min · <?=number_format(TMI_SERVICE_PRICES_CENTS[$k]/100,2,',','.')?> €</p><?php endforeach;?>
<p class="fine">La publicación exige completar el flujo de producción, la protección de datos, la conciliación de pagos y las pruebas de confirmaciones y recordatorios. Calendly continúa activo.</p></section>
<?php elseif($view==='book'&&$step==='drive-picker'):?>
<?php tmiPickerRender($csrf); ?>
<?php elseif($view==='book'&&$step==='drive'):?>
<?php tmiDriveAdminRender($csrf); ?>
<?php elseif($view==='book'&&$step==='expedientes'):?>
<?php if(tmiPreviewQuery('meet_notes')!=='')tmiMeetEvidenceRender(tmiPreviewQuery('meet_notes'),$csrf);elseif(tmiPreviewQuery('sync')!=='')tmiSyncRender(tmiPreviewQuery('sync'),$csrf);elseif(tmiPreviewQuery('consent')!=='')tmiConsentAdminRender(tmiPreviewQuery('consent'),$csrf);elseif(tmiPreviewQuery('review')!=='')tmiReviewAdminRender(tmiPreviewQuery('review'),$csrf);else tmiConsultantDashboardRender(); ?>
<?php elseif($view==='book'&&$step==='consultantes'):?>
<section class="admin"><h2>Ficha del consultante · Vista previa 9.1</h2><div class="notice"><strong>Entorno privado de pruebas</strong><p>Utiliza exclusivamente datos ficticios. Esta pantalla prepara una ficha ficticia en la sesión. Al elegir horario se vincula a la reserva Sandbox y se guarda en el almacenamiento privado de pruebas. No introduzcas datos reales. La política de privacidad definitiva debe aprobarse antes de publicar.</p></div>
<form method="post" action="?step=consultantes"><input type="hidden" name="csrf" value="<?=$csrf?>">
<label class="formlabel" for="cn">Nombre y apellidos completos</label><p class="fine" id="cn-help">Es importante que escribas tu nombre completo, incluyendo todos tus nombres y apellidos. Evita utilizar abreviaturas o apodos.</p><input class="field" id="cn" name="name" maxlength="160" required aria-describedby="cn-help" autocomplete="name" placeholder="Todos tus nombres y apellidos">
<label class="formlabel" for="cb">Fecha de nacimiento</label><input class="field" id="cb" name="birth" type="date" min="1900-01-01" max="<?=date('Y-m-d')?>" required>
<label class="formlabel" for="ce">Correo electrónico ficticio</label><input class="field" id="ce" name="email" type="email" maxlength="254" required placeholder="consultante@example.invalid">
<label class="formlabel" for="cp">WhatsApp con prefijo internacional</label><input class="field" id="cp" name="phone" type="tel" maxlength="30" required placeholder="+00 000 000 000">
<label class="formlabel" for="cc">País</label><select class="field" id="cc" name="country" required><option value="">Selecciona tu país</option><?php foreach(tmiLiveCountries() as $country):?><option value="<?=tmiPreviewH($country['name'])?>" data-prefix="<?=tmiPreviewH($country['prefix'])?>"><?=tmiPreviewH($country['name'])?></option><?php endforeach;?></select>
<input type="hidden" name="consultant_zone" value="<?=tmiPreviewH($zone)?>" data-auto-zone><p class="fine">Zona horaria automática: <strong data-zone-label><?=tmiPreviewH(TMI_ZONES[$zone])?></strong></p>
<label class="formlabel" for="cs">Servicio</label><select class="field" id="cs" name="consultant_service"><?php foreach(SERVICES as $k=>$v):?><option value="<?=tmiPreviewH($k)?>"><?=tmiPreviewH($v[0])?> · <?=$v[1]?> min · <?=number_format(TMI_SERVICE_PRICES_CENTS[$k]/100,2,',','.')?> €</option><?php endforeach;?></select>
<p class="fine">El motivo de consulta se recogerá posteriormente en un espacio privado, si resulta necesario. No introduzcas información sensible en esta prueba.</p>
<label class="consent"><input type="checkbox" name="consent" value="1" required> Confirmo que los datos son ficticios y que esta prueba no crea una cita real.</label>
<button class="primary" name="action" value="consultant_preview">Validar ficha y elegir horario</button></form>
<p><a href="?view=admin">Abrir gestión de reservas simuladas</a></p></section>
<?php elseif($view==='book'&&$step==='email'):?>
<section class="admin"><h2>Correo de confirmación · Vista previa</h2><p class="fine">Solo pruebas privadas. No se envían correos a consultantes ficticios ni a clientes reales. El botón de prueba envía únicamente a tu buzón Gmail de administración.</p>
<?php if($emailRow):?><div style="max-width:640px;margin:20px auto"><?=tmiConfirmationHtml($emailRow,$zone)?></div><p class="fine">Estado de envío SMTP: <?=tmiPreviewH(match($emailRow['smtp_test']??''){'accepted'=>'Aceptado por el servidor de correo (entrega no verificada)','attempted'=>'Intento registrado; comprobar buzón antes de repetir',default=>'Sin enviar'})?></p>
<?php if(!empty($emailRow['smtp_queue'])):?><div class="notice"><strong>Cola automática Sandbox</strong><p>Envíos exclusivos al buzón administrativo. Un intento no confirmado requiere revisión; no se repite automáticamente.</p><?php foreach(['confirm'=>'Confirmación','24h'=>'Recordatorio 24 horas','1h'=>'Recordatorio 1 hora'] as $type=>$label):$job=$emailRow['smtp_queue'][$type]??[];?><p><?=tmiPreviewH($label)?> · <?=tmiPreviewH(isset($job['due'])?date('d/m/Y h:i A',$job['due']).' (Madrid)':'—')?> · <?=tmiPreviewH(match($job['status']??''){'pending'=>'Pendiente','accepted'=>'Aceptado por SMTP','attempted','uncertain'=>'Revisar envío','skipped'=>'Omitido',default=>'Sin registro'})?></p><?php endforeach;?></div>
<?php if(!empty($emailRow['smtp_accelerated_at'])):?><p class="fine">Prueba acelerada activada únicamente para esta reserva ficticia. Los recordatorios no se repetirán en sus fechas originales.</p><?php elseif($emailRow['id']==='429c10bcb729c6f117444f5d'&&($emailRow['smtp_queue']['confirm']['status']??'')==='accepted'&&($emailRow['smtp_queue']['24h']['status']??'')==='pending'&&($emailRow['smtp_queue']['1h']['status']??'')==='pending'&&$emailRow['start']>time()+7200):?><form method="post" action="?step=email"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($emailRow['id'])?>"><p class="fine">Solo esta reserva Sandbox: adelanta ambos recordatorios para probar Cron. No se repetirán en las fechas originales.</p><button class="secondary" name="action" value="smtp_accelerate_demo">Activar prueba acelerada de recordatorios</button></form><?php endif;?>
<?php elseif(empty($emailRow['smtp_test'])&&is_string($emailRow['meet']??null)&&tmiGoogleMeetValid($emailRow['meet'])):?><form method="post" action="?step=email"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($emailRow['id'])?>"><button class="primary" name="action" value="email_test">Enviar prueba SMTP al administrador</button></form><?php elseif(tmiConfirmationRetryAllowed($emailRow)&&is_string($emailRow['meet']??null)&&tmiGoogleMeetValid($emailRow['meet'])):?><form method="post" action="?step=email"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($emailRow['id'])?>"><p><label><input type="checkbox" name="confirm_retry" value="1" required> He revisado Gmail y spam y no he recibido la prueba anterior.</label></p><button class="primary" name="action" value="email_retry">Reintentar envío SMTP (una vez)</button></form><?php elseif(empty($emailRow['meet'])):?><p class="fine">El envío de prueba se habilita cuando Meet está disponible.</p><?php endif;?>
<?php else:?><p>Selecciona una reserva pagada desde Google Calendar.</p><?php endif;?><p><a href="?step=google">Volver a Google Calendar</a></p></section>
<?php elseif($view==='book'&&$step==='google'):
$gs=tmiGoogleStatus();$authurl=$_SESSION['google_auth_url']??'';
?><section class="admin"><h2>Google Calendar y Meet · Pruebas</h2><p class="fine">Conexión independiente de Calendly. Solo se crean eventos transparentes, sin invitados ni recordatorios, en un calendario secundario creado por esta aplicación.</p>
<p><strong>Credenciales OAuth:</strong> <?= $gs['configured']?'Configuradas':'Pendientes'?></p><p><strong>Autorización:</strong> <?= $gs['authorized']?'Guardada (pendiente de comprobar vigencia)':'Pendiente'?></p><p><strong>Calendario:</strong> <?= $gs['calendar']?'Tu Mago Interior · Pruebas':'Pendiente de crear'?></p>
<div class="notice"><strong>Automatización de correo Sandbox</strong><p>Configuración privada: <?php try{$sc=tmiConfirmationSmtpConfig();echo ($sc['automation_sandbox']??false)===true?'Habilitada; requiere tarea Cron activa.':'Desactivada.';}catch(Throwable $e){echo 'No verificable.';}?></p><p>Consulta los estados de confirmación y recordatorios en cada reserva nueva. Las reservas anteriores conservan sus pruebas manuales.</p></div>
<div class="notice"><strong>Diagnóstico de correo SMTP</strong><p>Comprueba los puertos 465 y 587 sin enviar correos ni mostrar credenciales.</p><form method="post" action="?step=google"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="secondary" name="action" value="smtp_diagnose">Comprobar conexión SMTP</button></form></div>
<?php if($gs['configured']&&$gs['authorized']):?>
<div class="notice"><strong>Disponibilidad del calendario principal</strong><p>Consulta solo intervalos ocupados, sin modificar citas. <?php try{echo tmiGoogleBusyEnabled()?'Autorización registrada.':'Todavía en modo simulado.';}catch(Throwable $e){echo 'Estado no verificable.';}?></p>
<form method="post" action="?step=google"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="secondary" name="action" value="google_busy_connect">Autorizar o renovar disponibilidad</button></form><form method="post" action="?step=google"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="secondary" name="action" value="google_live_connect">Autorizar eventos de producción</button></form>
<?php if(is_string($authurl)&&str_starts_with($authurl,'https://accounts.google.com/o/oauth2/v2/auth?')):?><p><a class="primary nextlink" href="<?=tmiPreviewH($authurl)?>" rel="noreferrer">Continuar autorización en Google</a></p><?php endif;?></div>
<?php endif;?>
<?php if($gs['configured']&&!$gs['authorized']):?><form method="post" action="?step=google"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="primary" name="action" value="google_connect">Preparar autorización de Google</button></form>
<?php if(is_string($authurl)&&str_starts_with($authurl,'https://accounts.google.com/o/oauth2/v2/auth?')):?><p><a class="primary nextlink" href="<?=tmiPreviewH($authurl)?>" rel="noreferrer">Autorizar Google Calendar</a></p><?php endif;?>
<?php elseif($gs['configured']&&$gs['authorized']&&!$gs['calendar']):?><form method="post" action="?step=google"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="primary" name="action" value="google_calendar">Crear calendario secundario de pruebas</button></form>
<?php elseif($gs['configured']&&$gs['authorized']&&$gs['calendar']):?><h3>Reservas con pago Sandbox confirmado</h3><?php foreach($state as $r):if($r['kind']!=='paid')continue;?><div class="entry"><div><strong><?=tmiPreviewH(SERVICES[$r['service']][0]??'Servicio')?></strong> · <?=date('d/m/Y h:i A',$r['start'])?> (Madrid)<div class="fine">Ref. <?=tmiPreviewH(strtoupper(substr($r['id'],0,12)))?> · <?=tmiPreviewH($r['google_status']??'Sin sincronizar')?></div><?php if(is_string($r['meet']??null)&&tmiGoogleMeetValid($r['meet'])):?><a href="<?=tmiPreviewH($r['meet'])?>" rel="noreferrer">Abrir Google Meet de prueba</a><?php endif;?><div><a href="?step=email&amp;id=<?=tmiPreviewH($r['id'])?>">Ver correo de confirmación</a></div></div><form method="post" action="?step=google"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($r['id'])?>"><button class="secondary" name="action" value="google_sync"><?=empty($r['google_event'])?'Sincronizar prueba':'Actualizar estado de Meet'?></button></form></div><?php endforeach;?>
<?php endif;?><p class="fine">Las nuevas capturas intentan sincronizarse automáticamente. Si Meet queda pendiente, usa el botón de actualización. La consulta de disponibilidad del calendario principal se activa mediante la autorización indicada arriba. El correo solo se envía al administrador mediante una prueba explícita.</p></section>
<?php elseif($view==='book'&&$step==='payment'):?>
<section class="receipt"><h1>Pago de la reserva de prueba</h1>
<?php if($pending&&in_array($pending['kind'],['hold','paid'],true)):?>
<p><?=tmiPreviewH(SERVICES[$pending['service']][0])?> · <?=tmiPreviewH(tmiPreviewLocal($pending['start'],$zone,'d/m/Y h:i A'))?> (<?=tmiPreviewH(TMI_ZONES[$zone])?>)</p><h2>1,00 € · Sandbox</h2>
<p class="fine"><?=$pending['kind']==='paid'?'Pago verificado.':(!empty($pending['capture_started'])?'Captura en revisión; el horario no se libera automáticamente.':'Horario retenido hasta '.date('h:i A',$pending['expires']).' (Madrid).')?></p>
<form class="confirm" method="post" action="?step=payment"><input type="hidden" name="csrf" value="<?=$csrf?>"><?php if($pending['kind']==='hold'&&empty($pending['capture_started'])):?><?php if(is_string($pending['approval']??null)&&tmiPayApproval($pending['approval'])):?><?php try{$sb=tmiPayConfig();$sbSdk='https://www.paypal.com/sdk/js?'.http_build_query(['client-id'=>$sb['paypal_client_id'],'currency'=>'EUR','intent'=>'capture','components'=>'buttons,funding-eligibility','enable-funding'=>'card','locale'=>'es_ES']);unset($sb);?><div id="tmi-sandbox-sdk" data-order="<?=tmiPreviewH($pending['order'])?>" data-csrf="<?=$csrf?>"><div id="tmi-sandbox-wallet"></div><div id="tmi-sandbox-card"></div><p id="tmi-sandbox-status" role="status">Cargando métodos Sandbox…</p></div><script src="<?=tmiPreviewH($sbSdk)?>" defer></script><script src="/agenda-privada/sandbox-checkout-sdk.js" defer></script><?php }catch(Throwable $e){?><p>No se pudo cargar el SDK Sandbox.</p><?php }?><?php else:?><button class="secondary" name="action" value="pay_continue">Preparar enlace de PayPal Sandbox</button><?php endif;?><?php endif;?><button class="primary" name="action" value="pay_verify">Verificar y capturar pago de prueba</button><?php if($pending['kind']==='hold'&&empty($pending['capture_started'])):?><button class="secondary" name="action" value="pay_cancel">Cancelar retención de prueba</button><?php endif;?></form>
<?php else:?><p>No hay una retención activa en esta sesión. El horario puede haberse liberado.</p><a class="primary nextlink" href="<?=PREVIEW_URL?>">Volver a la agenda</a><?php endif;?></section>
<?php elseif($receipt!==null):
$rp=TMI_DEMO_CONTACTS[$receipt['profile']??'']??['Consultante de prueba','—','—'];
?><section class="receipt"><div class="receiptmark" aria-hidden="true">✓</div><h1>Reserva de prueba confirmada</h1><p>Tu encuentro ha sido guardado en la agenda simulada.</p><dl><dt>Servicio</dt><dd><?=tmiPreviewH(SERVICES[$receipt['service']][0]??'Servicio')?></dd><dt>Fecha y hora local</dt><dd><?=tmiPreviewH(tmiPreviewLocal($receipt['start'],$zone,'d/m/Y h:i A'))?> – <?=tmiPreviewH(tmiPreviewLocal($receipt['end'],$zone,'h:i A'))?> (<?=tmiPreviewH(TMI_ZONES[$zone])?>)</dd><dt>Consultante ficticio</dt><dd><?=tmiPreviewH($receipt['consultant_demo']['name']??$rp[0])?></dd><dt>Referencia</dt><dd><?=tmiPreviewH(strtoupper(substr($receipt['id'],0,12)))?></dd><dt>Estado</dt><dd><?=$receipt['kind']==='paid'?'PayPal Sandbox: captura de 1,00 EUR verificada · sin correo enviado':'Simulación anterior · sin cobro ni correo enviado'?></dd><?php if($receipt['kind']==='paid'):?><dt>Google Calendar y Meet</dt><dd><?=tmiPreviewH($receipt['google_status']??'Pendiente de sincronizar')?></dd><?php if(is_string($receipt['meet']??null)&&tmiGoogleMeetValid($receipt['meet'])):?><dd><a href="<?=tmiPreviewH($receipt['meet'])?>" rel="noreferrer">Abrir Google Meet de prueba</a></dd><?php else:?><dd><a href="?step=google">Consultar o reintentar sincronización</a></dd><?php endif;?><?php endif;?></dl><?php if($receipt['kind']==='paid'):?><p><a class="secondary nextlink" href="?step=email&amp;id=<?=tmiPreviewH($receipt['id'])?>">Ver correo de confirmación</a></p><?php endif;?><a class="primary nextlink" href="<?=PREVIEW_URL?>">Nueva reserva de prueba</a></section>
<?php else:?>
<div class="shell"><aside class="details"><img class="logo" src="/assets/umbral-emblema.webp" alt="Tu Mago Interior"><?php if($service==='tarot'):?><div class="service-sigil" aria-hidden="true"><svg class="sigil-orbit" viewBox="0 0 120 120" fill="none" aria-hidden="true"><circle pathLength="1" cx="60" cy="60" r="55" stroke="currentColor" stroke-opacity=".28" stroke-width=".7"/><circle pathLength="1" cx="60" cy="60" r="48" stroke="currentColor" stroke-opacity=".5" stroke-width=".7" stroke-dasharray="2 7"/><path pathLength="1" d="M60 2v9m-4-4.5h8M60 109v9m-4-4.5h8M2 60h9M109 60h9" stroke="currentColor" stroke-width=".8" opacity=".8"/><path pathLength="1" class="sigil-spark" d="M98 17l2 5 5 2-5 2-2 5-2-5-5-2 5-2z"/><circle pathLength="1" cx="22" cy="98" r="1.5" fill="currentColor"/></svg><svg class="service-icon" viewBox="0 0 80 80" fill="none" stroke="currentColor" stroke-width="1.3" aria-hidden="true"><rect pathLength="1" x="11" y="16" width="37" height="54" rx="3" transform="rotate(-13 30 43)"/><rect pathLength="1" x="31" y="8" width="37" height="54" rx="3" fill="#ffffff"/><circle pathLength="1" cx="49.5" cy="35" r="12"/><path pathLength="1" d="M49.5 18v34M32.5 35h34M41 35l8.5-12 8.5 12-8.5 12z"/></svg></div><?php elseif($service==='registros'):?><div class="service-sigil" aria-hidden="true"><svg class="sigil-orbit" viewBox="0 0 120 120" fill="none" aria-hidden="true"><circle pathLength="1" cx="60" cy="60" r="55" stroke="currentColor" stroke-opacity=".28" stroke-width=".7"/><circle pathLength="1" cx="60" cy="60" r="48" stroke="currentColor" stroke-opacity=".5" stroke-width=".7" stroke-dasharray="2 7"/><path pathLength="1" d="M60 2v9m-4-4.5h8M60 109v9m-4-4.5h8M2 60h9M109 60h9" stroke="currentColor" stroke-width=".8" opacity=".8"/><path pathLength="1" class="sigil-spark" d="M98 17l2 5 5 2-5 2-2 5-2-5-5-2 5-2z"/><circle pathLength="1" cx="22" cy="98" r="1.5" fill="currentColor"/></svg><svg class="service-icon" viewBox="0 0 80 80" fill="none" stroke="currentColor" stroke-width="1.3" aria-hidden="true"><path pathLength="1" d="M40 23C29 14 17 14 7 19v41c13-5 24-2 33 5 9-7 20-10 33-5V19c-10-5-22-5-33 4zM40 23v42M15 30c8-2 15 0 20 4M15 39c8-2 15 0 20 4M45 34c5-4 12-6 20-4M45 43c5-4 12-6 20-4M40 2v12M34 8h12"/><path pathLength="1" d="M40 0l3 8-3 8-3-8z"/></svg></div><?php else:?><div class="service-sigil" aria-hidden="true"><img class="umbral-sigil" src="/assets/umbral-emblema.webp" alt=""></div><?php endif;?><div class="host">Tu Mago Interior</div><h1><?=tmiPreviewH(SERVICES[$service][0])?></h1>
<div class="meta"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 6v6l4 2"/></svg><?=SERVICES[$service][1]?> min</div>
<div class="meta"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3"/></svg>Sesión online</div><p>Un espacio individual de acompañamiento, reflexión y autoconocimiento.</p><div class="fine">Selecciona otro encuentro</div>
<?php foreach(SERVICES as $id=>$item):?><a class="switch <?=$id===$service?'active':''?>" href="<?=$link(['date'=>$date,'service'=>$id,'month'=>$month])?>"><?=tmiPreviewH($item[0])?></a><?php endforeach;?></aside>
<section class="booking">
<?php if($view==='book'&&$step==='details'&&$picked!==null):
$profile=tmiPreviewQuery('profile');if(!isset(TMI_DEMO_CONTACTS[$profile]))$profile='demo1';$contact=TMI_DEMO_CONTACTS[$profile];
?><a class="back" href="<?=$link(['date'=>$date,'service'=>$service])?>">‹ Cambiar fecha y hora</a><div class="steps">1. Fecha y hora · 2. Datos de prueba · 3. Pago Sandbox · 4. Confirmación</div><h2>Introduce tus datos</h2><p><?=tmiPreviewH(tmiPreviewLocal($picked['start'],$zone,'d/m/Y h:i A'))?> – <?=tmiPreviewH(tmiPreviewLocal($picked['end'],$zone,'h:i A'))?> · <?=tmiPreviewH(TMI_ZONES[$zone])?></p><p class="fine">En esta versión solo se admiten perfiles ficticios predefinidos. No se solicita información personal real.</p>
<?php if(is_array($_SESSION['consultant_demo']??null)):$cd=$_SESSION['consultant_demo'];?><div class="notice"><strong>Ficha ficticia vinculada al próximo pago</strong><p><?=tmiPreviewH($cd['name'])?> · <?=tmiPreviewH($cd['email'])?> · <?=tmiPreviewH(SERVICES[$cd['service']][0])?></p><p>El perfil técnico de Sandbox permanece separado; los correos de prueba solo llegan al administrador.</p><form method="post"><input type="hidden" name="csrf" value="<?=$csrf?>"><button class="secondary" name="action" value="consultant_discard">Descartar ficha temporal</button></form></div><?php endif;?><form method="get"><input type="hidden" name="date" value="<?=tmiPreviewH($date)?>"><input type="hidden" name="service" value="<?=tmiPreviewH($service)?>"><input type="hidden" name="start" value="<?=$picked['start']?>"><input type="hidden" name="step" value="details"><label class="formlabel" for="profile">Perfil de prueba</label><select class="field" id="profile" name="profile"><?php foreach(TMI_DEMO_CONTACTS as $pid=>$p):?><option value="<?=$pid?>" <?=$pid===$profile?'selected':''?>><?=tmiPreviewH($p[0])?></option><?php endforeach;?></select><button class="secondary">Cambiar perfil</button></form><div class="profilecard"><p class="fine">Nombre</p><p><?=tmiPreviewH($contact[0])?></p><p class="fine">Correo electrónico</p><p><?=tmiPreviewH($contact[1])?></p><p class="fine">Teléfono ficticio</p><p><?=tmiPreviewH($contact[2])?></p></div>
<form method="post" action="<?=$link(['date'=>$date,'service'=>$service,'start'=>$picked['start'],'step'=>'details','profile'=>$profile])?>"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="date" value="<?=tmiPreviewH($date)?>"><input type="hidden" name="service" value="<?=tmiPreviewH($service)?>"><input type="hidden" name="start" value="<?=$picked['start']?>"><input type="hidden" name="profile" value="<?=tmiPreviewH($profile)?>"><div class="notice"><strong>Política de cancelación, reprogramación e inasistencia · Borrador</strong><p>Para cambiar la fecha de tu sesión, solicita la reprogramación con al menos 48 horas de antelación a la hora de inicio. Las solicitudes recibidas con menos de 48 horas no dan derecho a reprogramación.</p><p>Si no te presentas a la cita, no se devolverá el importe abonado, salvo cuando corresponda legalmente.</p><p>Si Tu Mago Interior cancela la sesión, podrás elegir una nueva fecha o solicitar la devolución íntegra. Estas condiciones no limitan los derechos legales de desistimiento ni otros derechos irrenunciables del consumidor.</p><label class="consent"><input type="checkbox" name="booking_policy" value="1" required> He leído y acepto las condiciones de cancelación, reprogramación e inasistencia de esta prueba.</label></div><label class="consent"><input type="checkbox" name="consent" value="1" required> Entiendo que esta es una simulación de 1,00 EUR en PayPal Sandbox, sin dinero, correo ni cita real.</label><button class="primary" name="action" value="demo">Continuar a PayPal Sandbox · 1,00 €</button></form>
<?php else:?>
<h2><?=$view==='admin'?'Bloquear un horario':'Selecciona una fecha y hora'?></h2><div class="bookinggrid"><div>
<div class="monthbar"><strong><?=tmiPreviewH(ucfirst($label))?></strong><div class="arrows"><?php if($previous>=substr($min,0,7)):?><a class="arrow" aria-label="Mes anterior" href="<?=$nav($previous)?>">‹</a><?php else:?><span class="arrow disabled" aria-hidden="true">‹</span><?php endif;?><?php if($next<=substr($max,0,7)):?><a class="arrow" aria-label="Mes siguiente" href="<?=$nav($next)?>">›</a><?php else:?><span class="arrow disabled" aria-hidden="true">›</span><?php endif;?></div></div>
<div class="calendar" aria-label="Calendario mensual"><?php foreach(['LUN','MAR','MIÉ','JUE','VIE','SÁB','DOM'] as $w):?><span class="weekday"><?=$w?></span><?php endforeach;?>
<?php for($pad=1;$pad<(int)$first->format('N');$pad++):?><span></span><?php endfor;?>
<?php for($n=1;$n<=(int)$first->format('t');$n++):$d=$month.'-'.str_pad((string)$n,2,'0',STR_PAD_LEFT);$free=false;if($storageOK&&$googleBusyOK)foreach(tmiPreviewSlots($d,SERVICES[$service][1]) as $candidate)if(!tmiPreviewOverlaps($state,$candidate['start'],$candidate['end'])&&!tmiGoogleBusyOverlap($googleBusy,$candidate['start'],$candidate['end'])){$free=true;break;}?>
<?php if($free):?><a class="cell <?=$d===$date?'selected':''?>" <?=$d===$date?'aria-current="date"':''?> aria-label="<?=tmiPreviewH($d)?>" href="<?=$link(['date'=>$d,'service'=>$service,'month'=>$month])?>"><?=$n?></a><?php else:?><span class="cell off" aria-label="<?=tmiPreviewH($d)?> no disponible"><?=$n?></span><?php endif;?>
<?php endfor;?></div><div class="tz"><p class="fine">Zona horaria automática: <strong data-zone-label><?=tmiPreviewH(TMI_ZONES[$zone])?></strong></p><p class="fine">Fechas de agenda en Madrid; se indica el día local junto a cada hora.</p></div></div>
<div><h3><?=tmiPreviewH(ucfirst($weekdays[(int)date('N',strtotime($date))-1]).', '.date('j',strtotime($date)).' de '.$months[(int)date('n',strtotime($date))-1])?></h3>
<?php if(!$storageOK):?><p class="fine">Almacenamiento no disponible.</p><?php elseif(!$googleBusyOK):?><p class="fine">Disponibilidad de Google no verificable.</p><?php elseif(!$available):?><p class="fine">No hay horarios disponibles para esta fecha. Selecciona otro día.</p><?php else:?><div class="times"><?php foreach($available as $slot):?><a class="time <?=$picked!==null&&$picked['start']===$slot['start']?'selected':''?>" href="<?=$link(['date'=>$date,'service'=>$service,'month'=>substr($date,0,7),'start'=>$slot['start']])?>"><?=tmiPreviewH(tmiPreviewLocal($slot['start'],$zone))?><small class="timedate"><?=tmiPreviewH(TMI_ZONES[$zone])?></small><?php if(tmiPreviewLocal($slot['start'],$zone,'Y-m-d')!==$date):?><small class="timedate"><?=tmiPreviewH(tmiPreviewLocal($slot['start'],$zone,'d/m'))?></small><?php endif;?></a><?php if($picked!==null&&$picked['start']===$slot['start']):?><div class="confirm"><p><?=tmiPreviewH(tmiPreviewLocal($picked['start'],$zone))?> – <?=tmiPreviewH(tmiPreviewLocal($picked['end'],$zone))?> · <?=tmiPreviewH(TMI_ZONES[$zone])?></p><?php if($view==='admin'):?><form method="post" action="<?=$link(['date'=>$date,'service'=>$service])?>"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="date" value="<?=tmiPreviewH($date)?>"><input type="hidden" name="service" value="<?=tmiPreviewH($service)?>"><input type="hidden" name="start" value="<?=$picked['start']?>"><button class="primary" name="action" value="block">Bloquear horario</button></form><?php else:?><a class="primary nextlink" href="<?=$link(['date'=>$date,'service'=>$service,'start'=>$picked['start'],'step'=>'details'])?>">Siguiente</a><?php endif;?></div><?php endif;?><?php endforeach;?></div><?php endif;?></div></div><?php endif;?></section></div>
<?php if($view==='admin'):?><section class="admin"><h2>Gestión de reservas de prueba</h2><div class="stats"><div class="stat"><strong><?=count(array_filter($state,fn($r)=>in_array($r['kind'],['demo','paid'],true)))?></strong>Reservas simuladas</div><div class="stat"><strong><?=count(array_filter($state,fn($r)=>$r['kind']==='block'))?></strong>Bloqueos</div></div><p class="fine">Las reservas simuladas y bloqueos se comparten entre todos los servicios.</p><?php if(!$state):?><p class="fine">Aún no hay registros simulados.</p><?php endif;?><?php foreach($state as $r):?><div class="entry"><div><strong><?=tmiPreviewH(match($r['kind']){'block'=>'Bloqueo','hold'=>!empty($r['capture_started'])?'Captura en revisión':'Pago pendiente','paid'=>'Pago Sandbox verificado',default=>'Reserva simulada anterior'})?></strong> · <?=tmiPreviewH(SERVICES[$r['service']][0]??'Servicio')?><div class="fine"><?=date('d/m/Y h:i A',$r['start'])?> – <?=date('h:i A',$r['end'])?> · Madrid</div><?php if(is_array($r['consultant_demo']??null)):$cd=$r['consultant_demo'];?><details><summary>Ficha ficticia · <?=tmiPreviewH(strtoupper(substr($r['id'],0,12)))?></summary><p><?=tmiPreviewH($cd['name'])?> · <?=tmiPreviewH($cd['birth'])?></p><p><?=tmiPreviewH($cd['email'])?> · <?=tmiPreviewH($cd['phone'])?></p><p><?=tmiPreviewH($cd['country'])?> · <?=tmiPreviewH($cd['zone'])?></p><p>Tarifa de catálogo: <?=number_format(($r['price_catalog_cents']??0)/100,2,',','.')?> € · Pago Sandbox separado.</p></details><?php endif;?><?php if(isset(TMI_DEMO_CONTACTS[$r['profile']??''])):?><div class="fine"><?=tmiPreviewH(TMI_DEMO_CONTACTS[$r['profile']][0])?></div><?php endif;?></div><form method="post" action="<?=$link(['date'=>$date,'service'=>$service])?>"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="id" value="<?=tmiPreviewH($r['id'])?>"><?php if($r['kind']==='paid'||($r['kind']==='hold'&&!empty($r['capture_started']))):?><span class="fine">Registro protegido</span><?php else:?><button class="secondary" name="action" value="remove">Liberar horario</button><?php endif;?></form></div><?php endforeach;?></section><?php endif;?>
<?php endif;endif;?><p class="footer"><a href="/#reservar">Volver a las reservas actuales</a></p></main></body></html>