<?php
declare(strict_types=1);
// Production queue, explicitly gated and independent of Sandbox.
if(!defined('DIR_PRIVATE')||!function_exists('tmiLiveCalendarSync')){http_response_code(404);exit;}
function tmiLiveMailPayload(array $r,string $type,int $now):array{
    $d=tmiLiveNotificationDraft($r,$type);
    $recipient=$d['recipient'];$sender='tumagointerior@tumagointerior.es';
    if(!preg_match('/^[a-f0-9]{24}$/D',$r['id'])||preg_match('/[\r\n\x00<>]/',$recipient)||preg_match('/@(?:example\.(?:com|org|net|invalid)|[^@]*\.invalid|[^@]*\.test)$/i',$recipient))throw new DomainException('Destinatario de producción no válido.');
    $headers=['Date: '.gmdate('D, d M Y H:i:s',$now).' +0000','From: Tu Mago Interior <'.$sender.'>','To: <'.$recipient.'>','Reply-To: '.$sender,'Subject: =?UTF-8?B?'.base64_encode($d['subject']).'?=','Message-ID: <live-'.$type.'-'.$r['id'].(!empty($r['notification_revision'])?'-r'.(int)$r['notification_revision']:'').'@tumagointerior.es>','MIME-Version: 1.0','Content-Type: text/html; charset=UTF-8','Content-Transfer-Encoding: base64'];
    return ['recipient'=>$recipient,'body'=>implode("\r\n",$headers)."\r\n\r\n".chunk_split(base64_encode($d['html']),76,"\r\n")];
}
function tmiLiveMailClaim(array &$rows,int $now):?array{
    foreach($rows as &$r){
        if($r['status']!=='paid'||isset($r['cancellation_in_progress'])||isset($r['reschedule_in_progress'])||!is_array($r['notification_jobs']??null))continue;
        if(($r['appointment_status']??null)==='cancelled'){
            $job=$r['notification_jobs']['cancel']??[];
            if(($job['status']??null)==='pending'&&is_int($job['due']??null)&&$job['due']<=$now){
                try{$payload=tmiLiveMailPayload($r,'cancel',$now);}catch(DomainException $e){$r['notification_jobs']['cancel']['status']='review';$r['cancellation_notice']='review';continue;}
                $r['notification_jobs']['cancel']['status']='attempted';$r['notification_jobs']['cancel']['at']=$now;$r['cancellation_notice']='attempted';
                return ['id'=>$r['id'],'type'=>'cancel','payload'=>$payload];
            }
            continue;
        }
        if(($r['appointment_status']??'scheduled')!=='scheduled')continue;
        foreach(['confirm','24h','1h'] as $type){
            $job=$r['notification_jobs'][$type]??[];
            if(($job['status']??null)!=='pending'||!is_int($job['due']??null))continue;
            if($r['start']<=$now||($type==='24h'&&$now>=$r['start']-3600)){
                $r['notification_jobs'][$type]['status']='skipped';continue;
            }
            if($job['due']>$now||($r['calendar_status']??null)!=='meet_ready')continue;
            if($type!=='confirm'&&($r['notification_jobs']['confirm']['status']??null)!=='accepted')continue;
            try{$payload=tmiLiveMailPayload($r,$type,$now);}catch(DomainException $e){$r['notification_jobs'][$type]['status']='review';continue;}
            $r['notification_jobs'][$type]['status']='attempted';
            $r['notification_jobs'][$type]['at']=$now;
            return ['id'=>$r['id'],'type'=>$type,'payload'=>$payload];
        }
    }
    return null;
}
function tmiLiveMailFinish(array &$rows,string $id,string $type,bool $ok,int $now):void{
    foreach($rows as &$r)if($r['id']===$id&&($r['notification_jobs'][$type]['status']??null)==='attempted'){
        $r['notification_jobs'][$type]['status']=$ok?'accepted':'uncertain';
        $r['notification_jobs'][$type]['finished_at']=$now;if($type==='cancel')$r['cancellation_notice']=$ok?'accepted':'uncertain';return;
    }
    throw new DomainException('Estado de notificación no válido.');
}
function tmiLiveMailSend(array $cfg,array $payload):bool{
    tmiLiveWorkerPermit();
    if(($cfg['automation_live']??false)!==true)throw new DomainException('SMTP Live no habilitado.');
    $sender='tumagointerior@tumagointerior.es';$recipient=$payload['recipient'];$body=$payload['body'];$offset=0;
    $ch=curl_init('smtps://smtp.hostinger.com:465');if(!$ch)return false;
    try{
        if(!curl_setopt_array($ch,[CURLOPT_USERNAME=>$sender,CURLOPT_PASSWORD=>$cfg['password'],CURLOPT_MAIL_FROM=>'<'.$sender.'>',CURLOPT_MAIL_RCPT=>strcasecmp($recipient,'ernestoortiz21@gmail.com')===0?['<'.$recipient.'>']:['<'.$recipient.'>','<ernestoortiz21@gmail.com>'],CURLOPT_UPLOAD=>true,CURLOPT_READFUNCTION=>function($ch,$fd,$length)use($body,&$offset){$part=substr($body,$offset,$length);$offset+=strlen($part);return $part;},CURLOPT_INFILESIZE=>strlen($body),CURLOPT_RETURNTRANSFER=>true,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25,CURLOPT_FOLLOWLOCATION=>false]))return false;
        $result=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
        return $result!==false&&$status>=200&&$status<300;
    }finally{curl_close($ch);}
}
function tmiLiveMailQueueRun():array{
    if(PHP_SAPI!=='cli')throw new DomainException('Solo CLI.');
    tmiLiveWorkerPermit();
    $cfg=tmiConfirmationSmtpConfig();
    if(($cfg['automation_live']??false)!==true)throw new DomainException('SMTP Live no habilitado.');
    $counts=['accepted'=>0,'uncertain'=>0,'calendar_pending'=>0];
    $sync=tmiLiveLedgerStore(function(array &$rows){
        $now=time();
        foreach($rows as &$r)if($r['status']==='paid'&&($r['appointment_status']??'scheduled')==='scheduled'&&!isset($r['cancellation_in_progress'])&&!isset($r['reschedule_in_progress'])&&$r['start']>$now&&($r['calendar_status']??null)!=='meet_ready'&&($r['calendar_attempt_at']??0)<=$now-300){
            $r['calendar_attempt_at']=$now;return $r['id'];
        }return null;
    });
    if($sync!==null){try{tmiLiveCalendarSync($sync);}catch(Throwable $e){$counts['calendar_pending']++;}}
    for($i=0;$i<2;$i++){
        $job=tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveMailClaim($rows,time()));
        if($job===null)break;
        try{$ok=tmiLiveMailSend($cfg,$job['payload']);}catch(Throwable $e){$ok=false;}
        tmiLiveLedgerStore(function(array &$rows)use($job,$ok){tmiLiveMailFinish($rows,$job['id'],$job['type'],$ok,time());});
        $counts[$ok?'accepted':'uncertain']++;
    }
    return $counts;
}
function tmiLiveMailQueueSelfTest():int{
    $now=2000000000;$r=['id'=>str_repeat('a',24),'environment'=>'live','service'=>'tarot','price_cents'=>3000,'status'=>'paid','capture'=>'CAPTURE1234','start'=>$now+172800,'end'=>$now+178200,'meet'=>'https://meet.google.com/abc-defg-hij','calendar_status'=>'meet_ready','consultant'=>['name'=>'Prueba ficticia','email'=>'synthetic@tmi-rehearsal.invalid','zone'=>'Europe/Madrid']];
    $n=0;$check=function(bool $v)use(&$n){if(!$v)throw new LogicException('Queue test failed');$n++;};
    $r['contract_snapshot']='Condiciones simuladas';$r['contract_hash']=hash('sha256',$r['contract_snapshot']);$r['policy_version']='test';$r['policy_accepted_at']=$now;
    $r['notification_jobs']=tmiLiveNotificationPlan($r,$now);
    $rows=[$r];$check(tmiLiveMailClaim($rows,$now)===null&&$rows[0]['notification_jobs']['confirm']['status']==='review');
    // Synthetic address below is used only to construct bytes; no transport is invoked.
    $r['consultant']['email']='synthetic@tumagointerior.es';
    $rows=[$r];$job=tmiLiveMailClaim($rows,$now);
    $check($job!==null&&$job['type']==='confirm');
    $check(str_contains($job['payload']['body'],'Message-ID: <live-confirm-'.$r['id'].'@tumagointerior.es>'));
    $check($job['payload']['recipient']===$r['consultant']['email']);
    $check(tmiLiveMailClaim($rows,$now)===null);
    tmiLiveMailFinish($rows,$r['id'],'confirm',false,$now);
    $check($rows[0]['notification_jobs']['confirm']['status']==='uncertain');
    $check(tmiLiveMailClaim($rows,$r['start']-86400)===null);
    $rows=[$r];$rows[0]['calendar_status']='meet_pending';$check(tmiLiveMailClaim($rows,$now)===null);
    $rows=[$r];tmiLiveMailClaim($rows,$now);tmiLiveMailFinish($rows,$r['id'],'confirm',true,$now);
    $check(tmiLiveMailClaim($rows,$r['start']-86400)['type']==='24h');
    $rows=[$r];$check(tmiLiveMailClaim($rows,$r['start'])===null&&$rows[0]['notification_jobs']['confirm']['status']==='skipped');
    return $n;
}
