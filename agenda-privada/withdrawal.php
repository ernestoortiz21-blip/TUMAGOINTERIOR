<?php
declare(strict_types=1);
if(!defined('TMI_AGENDA_INTERNAL')||TMI_AGENDA_INTERNAL!==true){http_response_code(404);exit;}
function tmiWithdrawalInput(array $post):array{
    $get=fn($k)=>is_string($post[$k]??null)?trim($post[$k]):'';
    $name=$get('name');$email=$get('email');$ref=strtoupper($get('reference'));
    if(strlen($name)<2||strlen($name)>160||preg_match('/[\x00-\x1f]/',$name)||strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)||preg_match('/[\x00-\x20<>]/',$email)||strlen($ref)>80||strlen($ref)<1||preg_match('/[\x00-\x1f]/',$ref)||$get('confirm')!=='1')throw new DomainException('Revisa el nombre, correo, referencia y declaración.');
    return ['name'=>$name,'email'=>$email,'reference'=>$ref];
}
function tmiWithdrawalRecord(array &$rows,array $data,string $id,int $now,bool $matched):array{
    foreach($rows as $r)if($r['reference']===$data['reference']&&strcasecmp($r['email'],$data['email'])===0&&$r['name']===$data['name'])return $r;
    if(!preg_match('/^[a-f0-9]{24}$/D',$id))throw new DomainException('Referencia interna incorrecta.');
    $r=$data+['id'=>$id,'received_at'=>$now,'state'=>'pending_review','ack'=>$matched?'pending':'manual','matched'=>$matched];
    $rows[]=$r;return $r;
}
function tmiWithdrawalStore(callable $fn):mixed{
    if(!tmiPreviewPrivateMode(DIR_PRIVATE,0700))throw new RuntimeException('Private directory');
    $file=DIR_PRIVATE.'/withdrawals.json';$lock=DIR_PRIVATE.'/withdrawals.lock';
    if(is_link($file)||is_link($lock))throw new RuntimeException('Unsafe storage');
    $mask=umask(0077);try{$fp=fopen($lock,'c+b');}finally{umask($mask);}
    if(!$fp)throw new RuntimeException('Storage lock');
    try{
        if(!tmiPreviewPrivateMode($lock,0600)||!flock($fp,LOCK_EX))throw new RuntimeException('Storage lock');
        $rows=[];if(is_file($file)){
            if(!tmiPreviewPrivateMode($file,0600))throw new RuntimeException('Storage permissions');
            $rows=json_decode((string)file_get_contents($file),true,16,JSON_THROW_ON_ERROR);
        }
        if(!is_array($rows)||!array_is_list($rows))throw new RuntimeException('Storage data');
        $before=$rows;$out=$fn($rows);
        if($before!==$rows){
            $tmp=tempnam(DIR_PRIVATE,'withdrawals-');if($tmp===false)throw new RuntimeException('Storage temp');
            try{$json=json_encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);if(!chmod($tmp,0600)||file_put_contents($tmp,$json)!==strlen($json)||!rename($tmp,$file))throw new RuntimeException('Storage write');}finally{if(is_file($tmp))unlink($tmp);}
        }
        return $out;
    }finally{flock($fp,LOCK_UN);fclose($fp);}
}
function tmiWithdrawalReceipt(array $r):string{
    return "Tu Mago Interior — Acuse de recibo de desistimiento\nSolicitud: ".strtoupper($r['id'])."\nReferencia del contrato: ".$r['reference']."\nRecibida: ".gmdate('Y-m-d H:i:s',$r['received_at'])." UTC\nDeclaración: comunico mi decisión de desistir del contrato identificado.\nLa recepción queda registrada. Se revisará el contrato y el importe que corresponda sin restringir tus derechos legales. Este acuse no confirma una devolución.\nContacto: tumagointerior@tumagointerior.es\n";
}
function tmiWithdrawalClaim(array &$rows,int $now):?array{
    foreach($rows as &$r)if($r['ack']==='pending'&&$r['matched']===true){
        $email=$r['email'];if(!filter_var($email,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n\x00<>]/',$email)){$r['ack']='manual';continue;}
        $sender='tumagointerior@tumagointerior.es';$r['ack']='attempted';$r['ack_at']=$now;
        $head=['Date: '.gmdate('D, d M Y H:i:s',$now).' +0000','From: Tu Mago Interior <'.$sender.'>','To: <'.$email.'>','Subject: Acuse de recibo de desistimiento','Message-ID: <withdrawal-'.$r['id'].'@tumagointerior.es>','MIME-Version: 1.0','Content-Type: text/plain; charset=UTF-8','Content-Transfer-Encoding: base64'];
        return ['id'=>$r['id'],'recipient'=>$email,'body'=>implode("\r\n",$head)."\r\n\r\n".chunk_split(base64_encode(tmiWithdrawalReceipt($r)),76,"\r\n")];
    }return null;
}
function tmiWithdrawalFinish(array &$rows,string $id,bool $ok,int $now):void{
    foreach($rows as &$r)if($r['id']===$id&&$r['ack']==='attempted'){$r['ack']=$ok?'accepted':'uncertain';$r['ack_finished_at']=$now;return;}
    throw new DomainException('Acuse no identificado.');
}
function tmiWithdrawalWorker():string{
    if(PHP_SAPI!=='cli')throw new DomainException('Solo CLI.');
    tmiLiveWorkerPermit();
    $cfg=tmiConfirmationSmtpConfig();if(($cfg['automation_live']??false)!==true)throw new DomainException('SMTP no habilitado.');
    $job=tmiWithdrawalStore(fn(array &$rows)=>tmiWithdrawalClaim($rows,time()));if($job===null)return 'none';
    try{$ok=tmiLiveMailSend($cfg,$job);}catch(Throwable $e){$ok=false;}
    tmiWithdrawalStore(fn(array &$rows)=>tmiWithdrawalFinish($rows,$job['id'],$ok,time()));
    return $ok?'accepted':'uncertain';
}
function tmiWithdrawalSelfTest():int{
    $now=2000000000;$data=tmiWithdrawalInput(['name'=>'Persona de prueba','email'=>'test@example.invalid','reference'=>'DEMO-1','confirm'=>'1']);
    $rows=[];$r=tmiWithdrawalRecord($rows,$data,str_repeat('a',24),$now,true);
    if(count($rows)!==1||$r['ack']!=='pending')throw new LogicException('Record');
    if(tmiWithdrawalRecord($rows,$data,str_repeat('b',24),$now+1,true)!==$r||count($rows)!==1)throw new LogicException('Duplicate');
    if(!str_contains(tmiWithdrawalReceipt($r),'DEMO-1'))throw new LogicException('Receipt');
    $job=tmiWithdrawalClaim($rows,$now);if($job['id']!==$r['id']||tmiWithdrawalClaim($rows,$now)!==null)throw new LogicException('Claim');
    tmiWithdrawalFinish($rows,$r['id'],true,$now);if($rows[0]['ack']!=='accepted')throw new LogicException('Finish');
    $data['reference']='UNKNOWN';$unknown=tmiWithdrawalRecord($rows,$data,str_repeat('c',24),$now,false);
    if($unknown['ack']!=='manual'||tmiWithdrawalClaim($rows,$now)!==null)throw new LogicException('Manual review');
    return 6;
}
