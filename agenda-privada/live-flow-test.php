<?php
declare(strict_types=1);
// Integrated in-memory rehearsal. No live network, storage writes or customer data.
if(!defined('DIR_PRIVATE')||!function_exists('tmiLiveNotificationDraft')){http_response_code(404);exit;}
function tmiLiveFlowSelfTest():int{
    $n=0;
    $check=function(bool $v)use(&$n){if(!$v)throw new LogicException('Integrated flow check failed');$n++;};
    $reject=function(callable $fn)use(&$n){try{$fn();}catch(DomainException $e){$n++;return;}throw new LogicException('Invalid flow accepted');};
    $now=2000000000;
    foreach(TMI_SERVICE_PRICES_CENTS as $service=>$cents){
        $id=substr(hash('sha256',$service),0,24);
        $start=$now+172800;$end=$start+SERVICES[$service][1]*60;
        $r=['id'=>$id,'environment'=>'live','service'=>$service,'price_cents'=>$cents,'start'=>$start,'end'=>$end,'status'=>'held','expires'=>$now+1200,'consultant'=>['name'=>'Consultante ficticio','email'=>'consultante@example.invalid','zone'=>'Europe/Madrid'],'policy_version'=>'rehearsal-10.6','policy_accepted_at'=>$now];
        $rows=[];$check(tmiLiveSlotFree($rows,[],$start,$end,$now));
        $rows[]=$r;tmiLiveLedgerValidate($rows);
        $check(!tmiLiveSlotFree($rows,[],$start,$end,$now));
        $create=tmiLiveTransportSpec($r,'create');
        $amount=tmiLiveExpectedAmount($r);
        $check(json_decode($create['body'],true)['purchase_units'][0]['amount']['value']===$amount);
        $r['status']='order_created';$r['order']='ORDER123456';$rows[0]=$r;tmiLiveLedgerValidate($rows);
        $reject(fn()=>tmiLiveTransportSpec($r,'capture'));
        $r['status']='capture_pending';$rows[0]=$r;
        $check(str_ends_with(tmiLiveTransportSpec($r,'capture')['path'],'/capture'));
        $check(tmiLiveExpire($rows,$now+1201)===0);
        $o=['id'=>$r['order'],'status'=>'COMPLETED','purchase_units'=>[['reference_id'=>$id,'amount'=>['currency_code'=>'EUR','value'=>$amount],'payee'=>['merchant_id'=>'MERCHANT123'],'payments'=>['captures'=>[['id'=>'CAPTURE1234','status'=>'COMPLETED','amount'=>['currency_code'=>'EUR','value'=>$amount]]]]]]];
        $bad=$o;$bad['purchase_units'][0]['payments']['captures'][0]['amount']['value']='1.00';
        $reject(function()use($rows,$id,$bad){tmiLiveLedgerReconcile($rows,$id,$bad,'MERCHANT123');});
        $check(tmiLiveLedgerReconcile($rows,$id,$o,'MERCHANT123')==='paid');
        $snapshot=$rows;$check(tmiLiveLedgerReconcile($rows,$id,$o,'MERCHANT123')==='already_paid'&&$rows===$snapshot);
        $paid=$rows[0];$reject(fn()=>tmiLiveNotificationDraft($paid,'confirm'));
        $paid['meet']='https://meet.google.com/abc-defg-hij';
        $jobs=tmiLiveNotificationPlan($paid,$now);
        $check($jobs['24h']['due']===$start-86400&&$jobs['1h']['due']===$start-3600);
        $paid['contract_snapshot']='Condiciones simuladas para pruebas.';$paid['contract_hash']=hash('sha256',$paid['contract_snapshot']);
        $draft=tmiLiveNotificationDraft($paid,'confirm');
        $check($draft['recipient']==='consultante@example.invalid'&&str_contains($draft['html'],'48 horas')&&str_contains($draft['html'],$paid['meet']));
        $check(!tmiLiveSlotFree($rows,[],$start,$end,$now+1201));
    }
    // A real pilot may have defined the legacy transport gate even when payments are disabled.
    // Always verify the configuration kill switch and the separate public release lock.
    $reject(fn()=>tmiLiveTransportPermit(['environment'=>'live','payments_enabled'=>false]));
    $check(!tmiPublicReleaseAllowed(['public_enabled'=>true]));
    if(!defined('TMI_LIVE_RELEASE_APPROVED')||TMI_LIVE_RELEASE_APPROVED!==true)
        $reject(fn()=>tmiLiveTransportPermit(['environment'=>'live','payments_enabled'=>true]));
    return $n;
}
