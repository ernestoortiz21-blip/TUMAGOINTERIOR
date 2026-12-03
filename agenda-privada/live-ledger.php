<?php
declare(strict_types=1);
// Isolated production ledger. No public payment controller is enabled.
if(!defined('DIR_PRIVATE')||!function_exists('tmiLiveExpectedAmount')){http_response_code(404);exit;}
function tmiLiveLedgerValidate(array $rows):void{
    if(!array_is_list($rows))throw new RuntimeException('Invalid ledger');
    $ids=[];$orders=[];$captures=[];
    foreach($rows as $r){
        if(!is_array($r)||!is_string($r['id']??null)||!preg_match('/^[a-f0-9]{24}$/D',$r['id'])||isset($ids[$r['id']]))throw new RuntimeException('Invalid ledger reference');
        tmiLiveExpectedAmount($r);$ids[$r['id']]=true;
        if(!is_int($r['start']??null)||!is_int($r['end']??null)||$r['end']-$r['start']!==SERVICES[$r['service']][1]*60||!in_array($r['status']??null,['held','order_created','capture_pending','paid','cancelled'],true))throw new RuntimeException('Invalid ledger state');
        foreach(['order','capture'] as $key){
            if(!isset($r[$key]))continue;
            $value=$r[$key];
            if(!is_string($value)||!preg_match('/^[A-Z0-9]{8,40}$/D',$value))throw new RuntimeException('Invalid transaction identifier');
            if($key==='order'){if(isset($orders[$value]))throw new RuntimeException('Duplicate order');$orders[$value]=true;}
            else{if(isset($captures[$value]))throw new RuntimeException('Duplicate capture');$captures[$value]=true;}
        }
        if(in_array($r['status'],['order_created','capture_pending','paid'],true)&&empty($r['order']))throw new RuntimeException('Missing order');
        if(($r['status']==='paid')!==isset($r['capture']))throw new RuntimeException('Invalid capture state');
    }
}
function tmiLiveLedgerStore(callable $fn):mixed{
    if(!tmiPreviewPrivateMode(DIR_PRIVATE,0700))throw new RuntimeException('Private directory');
    $lock=DIR_PRIVATE.'/calendar-live.lock';$file=DIR_PRIVATE.'/calendar-live.json';
    if(is_link($lock)||is_link($file))throw new RuntimeException('Unsafe storage');
    $oldMask=umask(0077);
    try{$fp=@fopen($lock,'c+b');}finally{umask($oldMask);}
    if(!$fp)throw new RuntimeException('Ledger lock');
    try{
        clearstatcache(true,$lock);
        if(!tmiPreviewPrivateMode($lock,0600)||!flock($fp,LOCK_EX))throw new RuntimeException('Ledger lock');
        clearstatcache(true,$file);$rows=[];
        if(file_exists($file)){
            if(!is_file($file)||!tmiPreviewPrivateMode($file,0600))throw new RuntimeException('Ledger permissions');
            $raw=@file_get_contents($file);if($raw===false)throw new RuntimeException('Ledger read');
            $rows=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        }
        if(!is_array($rows))throw new RuntimeException('Ledger format');
        tmiLiveLedgerValidate($rows);$before=$rows;$result=$fn($rows);tmiLiveLedgerValidate($rows);
        if($before!==$rows){
            $tmp=tempnam(DIR_PRIVATE,'calendar-live-');
            if($tmp===false)throw new RuntimeException('Ledger temporary file');
            try{
                if(!chmod($tmp,0600))throw new RuntimeException('Ledger permissions');
                $json=json_encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
                if(file_put_contents($tmp,$json)!==strlen($json)||!rename($tmp,$file))throw new RuntimeException('Ledger write');
            }finally{if(file_exists($tmp))@unlink($tmp);}
        }
        return $result;
    }finally{flock($fp,LOCK_UN);fclose($fp);}
}
function tmiLiveLedgerReconcile(array &$rows,string $id,array $order,string $merchant):string{
    tmiLiveLedgerValidate($rows);
    foreach($rows as $i=>$r){
        if($r['id']!==$id)continue;
        if(!in_array($r['status'],['capture_pending','paid'],true))throw new DomainException('Capture not authorized');
        $capture=tmiLiveVerifiedCapture($order,$r,$merchant);
        if($r['status']==='paid'){
            if($r['capture']!==$capture)throw new DomainException('Capture mismatch');
            return 'already_paid';
        }
        foreach($rows as $other)if(($other['capture']??null)===$capture)throw new DomainException('Capture already registered');
        $rows[$i]['capture']=$capture;$rows[$i]['status']='paid';$rows[$i]['paid_at']=time();
        return 'paid';
    }
    throw new DomainException('Unknown reservation');
}
function tmiLiveLedgerSelfTest():int{
    $count=0;
    $reject=function(callable $fn)use(&$count){try{$fn();}catch(DomainException|RuntimeException $e){$count++;return;}throw new LogicException('Negative case accepted');};
    $r=['id'=>str_repeat('a',24),'environment'=>'live','service'=>'tarot','price_cents'=>3000,'start'=>2000000000,'end'=>2000005400,'status'=>'capture_pending','order'=>'ORDER123456'];
    $o=['id'=>$r['order'],'status'=>'COMPLETED','purchase_units'=>[['reference_id'=>$r['id'],'amount'=>['currency_code'=>'EUR','value'=>'30.00'],'payee'=>['merchant_id'=>'MERCHANT123'],'payments'=>['captures'=>[['id'=>'CAPTURE1234','status'=>'COMPLETED','amount'=>['currency_code'=>'EUR','value'=>'30.00']]]]]]];
    $rows=[$r];if(tmiLiveLedgerReconcile($rows,$r['id'],$o,'MERCHANT123')!=='paid')throw new LogicException('Reconciliation failed');$count++;
    $copy=$rows;if(tmiLiveLedgerReconcile($rows,$r['id'],$o,'MERCHANT123')!=='already_paid'||$rows!==$copy)throw new LogicException('Idempotence failed');$count++;
    $bad=$o;$bad['purchase_units'][0]['payments']['captures'][0]['id']='CAPTURE9999';$reject(function()use($rows,$r,$bad){tmiLiveLedgerReconcile($rows,$r['id'],$bad,'MERCHANT123');});
    $bad=$o;$bad['status']='APPROVED';$reject(function()use($r,$bad){$x=[$r];tmiLiveLedgerReconcile($x,$r['id'],$bad,'MERCHANT123');});
    $bad=$r;$bad['status']='cancelled';$reject(function()use($bad,$o){$x=[$bad];tmiLiveLedgerReconcile($x,$bad['id'],$o,'MERCHANT123');});
    $bad=$r;$bad['id']=str_repeat('b',24);$reject(fn()=>tmiLiveLedgerValidate([$r,$bad]));
    $bad=$rows[0];$bad['id']=str_repeat('b',24);$bad['order']='ORDER999999';$reject(fn()=>tmiLiveLedgerValidate([$rows[0],$bad]));
    $bad=$r;$bad['environment']='sandbox';$reject(fn()=>tmiLiveLedgerValidate([$bad]));
    $reject(function()use($r,$o){$x=[$r];tmiLiveLedgerReconcile($x,str_repeat('b',24),$o,'MERCHANT123');});
    $bad=$r;$bad['status']='paid';$reject(fn()=>tmiLiveLedgerValidate([$bad]));
    return $count;
}
