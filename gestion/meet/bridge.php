<?php
declare(strict_types=1);
// Only the dedicated local connector can submit metadata or a result.
// It cannot grant consent, approve a PDF, read the ledger or send messages.
define('TMI_AGENDA_INTERNAL',true);
require __DIR__.'/../../agenda-privada/booking-core.php';
require __DIR__.'/../../agenda-privada/google-drive.php';
foreach(['numerology','spiritual-draft','session-processing','prayer-draft'] as $name) require __DIR__.'/../../agenda-privada/'.$name.'.php';
require __DIR__.'/state.php';
require __DIR__.'/report.php';
header('Cache-Control: no-store');
header('Content-Type: application/json');
try {
    if($_SERVER['REQUEST_METHOD']!=='POST')throw new DomainException();
    $file=DIR_PRIVATE.'/meet-bridge.key';
    if(!tmiPreviewPrivateMode($file,0600))throw new DomainException();
    $raw=file_get_contents('php://input',false,null,0,350001);
    $ts=$_SERVER['HTTP_X_TMI_TIME']??'';
    $sig=$_SERVER['HTTP_X_TMI_SIGNATURE']??'';
    if(strlen($raw)>350000||!ctype_digit($ts)||abs(time()-(int)$ts)>90||!hash_equals(hash_hmac('sha256',$ts."\n".$raw,trim(file_get_contents($file))),$sig))throw new DomainException();
    $req=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    $result=meetStore(function(array &$rows)use($req){
        switch($req['op']??''){
        case 'discover':
            $count=0;
            foreach($req['files'] as $f)if(meetDiscover($rows,$f))$count++;
            return ['discovered'=>$count];
        case 'jobs':
            $jobs=[];
            foreach($rows as $s)if(meetPermit($s))$jobs[]=['id'=>$s['id'],'version'=>$s['version']];
            return ['jobs'=>array_slice($jobs,0,8)];
        case 'result':
            $id=tmiDriveId($req['id']);$s=$rows[$id]??throw new DomainException();
            if($s['version']!==$req['version']||!meetPermit($s))throw new DomainException();
            $s=meetRun($s,fn()=>$req['source'],fn()=>$req['analysis']);
            if($s['status']==='drafting'){
                try {
                    $report=meetReport($s);
                    $bytes=meetPdf($report['blocks']);$sha=hash('sha256',$bytes);
                    $path=DIR_PRIVATE.'/sesiones-meet/'.$sha.'.pdf';
                    $tmp=tempnam(dirname($path),'pdf-');
                    try{
                        if(file_put_contents($tmp,$bytes)!==strlen($bytes)||hash_file('sha256',$tmp)!==$sha||!rename($tmp,$path))throw new RuntimeException();
                    }finally{if(is_file($tmp))unlink($tmp);}
                    $s['pdf']=$sha;$s['warning']=$report['warning'];$s['status']='pending_approval';
                }catch(DomainException|ValueError|TypeError $e){$s['status']='review';$s['warning']='Revisar identidad, fechas o selección de temas.';}
            }
            $rows[$id]=$s;
            return ['status'=>$s['status'],'category'=>$s['category'],'warning'=>$s['warning']??'','pdf'=>$s['pdf']??null];
        default:throw new DomainException();
        }
    });
    echo json_encode($result,JSON_THROW_ON_ERROR);
}catch(Throwable $e){http_response_code(403);echo '{"status":"rechazado"}';}
