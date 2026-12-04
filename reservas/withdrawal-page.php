<?php
declare(strict_types=1);
if(!defined('TMI_AGENDA_INTERNAL')||TMI_AGENDA_INTERNAL!==true){http_response_code(404);exit;}
function tmiPublicWithdrawal(string $method):never{
    $h=fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $url='/reservas/?step=withdrawal';
    $body='';$error='';
    if(TMI_PUBLIC_CONTROLLER_APPROVED!==true){
        $body='<h1>Desistimiento</h1><p>La contratación directa todavía no está habilitada. Si deseas desistir de un contrato, envía tu declaración al correo <a href="mailto:tumagointerior@tumagointerior.es">tumagointerior@tumagointerior.es</a>. No necesitas indicar el motivo.</p>';
    }else{
        foreach(['live-payment-contract','live-ledger','commercial-session','commercial-rate','withdrawal'] as $module)require_once __DIR__.'/../agenda-privada/'.$module.'.php';
        try{
            tmiCommercialSessionStart();
            $receipt=$_SESSION['withdrawal_receipt']??null;
            if($method==='GET'&&($_GET['download']??null)==='1'&&is_array($receipt)){
                header('Content-Type: text/plain; charset=UTF-8');header('Content-Disposition: attachment; filename="acuse-desistimiento.txt"');echo tmiWithdrawalReceipt($receipt);exit;
            }
            if($method==='POST'){
                if(($_SERVER['HTTP_ORIGIN']??'')!=='https://tumagointerior.es')throw new DomainException('Origen no válido.');
                tmiCommercialCsrf($_SESSION,is_string($_POST['csrf']??null)?$_POST['csrf']:'');
                $action=$_POST['action']??'';
                if($action==='review'){
                    tmiCommercialRate('withdrawal');$data=tmiWithdrawalInput($_POST);
                    $_SESSION['withdrawal_draft']=['data'=>$data,'at'=>time()];
                    header('Location: '.$url.'&review=1',true,303);exit;
                }
                if($action==='confirm'){
                    $draft=$_SESSION['withdrawal_draft']??[];
                    if(!is_array($draft['data']??null)||($draft['at']??0)<time()-1800)throw new DomainException('Revisa de nuevo tu solicitud.');
                    $data=$draft['data'];
                    $matched=tmiLiveLedgerStore(function(array &$rows)use($data){
                        foreach($rows as $r)if(($r['checkout_channel']??null)==='commercial'&&$r['status']==='paid'&&in_array($data['reference'],[strtoupper($r['id']),strtoupper(substr($r['id'],0,12))],true)&&strcasecmp((string)($r['consultant']['email']??''),$data['email'])===0)return true;
                        return false;
                    });
                    $r=tmiWithdrawalStore(fn(array &$rows)=>tmiWithdrawalRecord($rows,$data,bin2hex(random_bytes(12)),time(),$matched));
                    unset($_SESSION['withdrawal_draft']);
                    $_SESSION['withdrawal_receipt']=$r;
                    header('Location: '.$url.'&received=1',true,303);exit;
                }
                throw new DomainException('Solicitud no válida.');
            }
            if(($_GET['received']??null)==='1'&&is_array($receipt)){
                $body='<h1>Solicitud de desistimiento recibida</h1><p>Referencia de solicitud: <strong>'.$h(strtoupper($receipt['id'])).'</strong></p><p>Fecha y hora: '.$h(gmdate('Y-m-d H:i:s',$receipt['received_at'])).' UTC</p><p>Tu declaración ha quedado registrada. Guarda el acuse de recibo. La gestión del contrato y de cualquier devolución se tramitará por separado.</p><a class="button" href="'.$url.'&amp;download=1">Descargar acuse de recibo</a>';
            }elseif(($_GET['review']??null)==='1'&&is_array($_SESSION['withdrawal_draft']['data']??null)&&($_SESSION['withdrawal_draft']['at']??0)>=time()-1800){
                $d=$_SESSION['withdrawal_draft']['data'];
                $body='<h1>Confirma tu desistimiento</h1><p>Nombre: '.$h($d['name']).'<br>Correo: '.$h($d['email']).'<br>Contrato: '.$h($d['reference']).'</p><p>Confirmo mi decisión de desistir del contrato identificado. No necesito expresar un motivo.</p><form method="post" action="'.$url.'"><input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'"><button class="button" name="action" value="confirm">Confirmar desistimiento</button></form><a class="button outline" href="'.$url.'">Volver y corregir</a>';
            }else{
                $d=$_SESSION['withdrawal_draft']['data']??[];$v=fn($k)=>$h(is_string($d[$k]??null)?$d[$k]:'');
                $body='<h1>Desistir del contrato</h1><p>Identifica tu contrato y comunica tu decisión. No tienes que explicar el motivo.</p><form class="demo-fields" method="post" action="'.$url.'"><fieldset><input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'"><label>Nombre completo<input name="name" value="'.$v('name').'" maxlength="160" required autocomplete="name"></label><label>Correo de contacto<input name="email" type="email" value="'.$v('email').'" maxlength="254" required autocomplete="email"></label><label>Referencia de reserva u otro identificador del contrato<input name="reference" value="'.$v('reference').'" maxlength="80" required></label><label class="tick"><input type="checkbox" name="confirm" value="1" required> Comunico mi decisión de desistir del contrato identificado.</label><button class="button" name="action" value="review">Revisar desistimiento</button></fieldset></form>';
            }
        }catch(Throwable $e){http_response_code(400);$body='<h1>No se pudo registrar la solicitud</h1><p>No se ha confirmado su recepción en este intento. Puedes enviar tu declaración inequívoca por correo sin esperar a resolver esta incidencia.</p><a class="button outline" href="'.$url.'">Volver al formulario</a>';}
        $body.='<p>También puedes ejercer este derecho por correo: <a href="mailto:tumagointerior@tumagointerior.es">tumagointerior@tumagointerior.es</a>.</p>';
    }
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Desistimiento · Tu Mago Interior</title><link rel="stylesheet" href="/reservas/agenda.css?v=10"></head><body><main class="wrap commercial-main"><section class="scheduler commercial-content">'.$body.'</section><p><a href="/">Volver a la web</a></p></main></body></html>';exit;
}
