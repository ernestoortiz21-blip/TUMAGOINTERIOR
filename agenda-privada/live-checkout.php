<?php
declare(strict_types=1);
// Checkout adapter. Production remains disabled until legal and operational release.
if(!defined('DIR_PRIVATE')||!function_exists('tmiLiveFormValidate')){http_response_code(404);exit;}
function tmiLiveCheckoutRecord(array $f,string $id,int $now,bool $test=false):array{
    if(($f['environment']??null)!==($test?'rehearsal':'live')||!preg_match('/^[a-f0-9]{24}$/D',$id)||($f['policy_accepted_at']??0)>$now||($f['policy_accepted_at']??0)<$now-1800||($f['start']??0)<=$now||!is_array($f['consultant']??null))throw new DomainException('Ficha de contratación no válida.');
    if(!$test&&(!defined('TMI_LIVE_LEGAL_VERSION')||($f['policy_version']??null)!==TMI_LIVE_LEGAL_VERSION))throw new DomainException('Condiciones definitivas pendientes.');
    $r=$f;$r['id']=$id;$r['environment']='live';$r['status']='held';$r['created_at']=$now;$r['expires']=$now+1200;
    tmiLiveLedgerValidate([$r]);return $r;
}
function tmiLiveCheckoutInsert(array &$rows,array $r,array $busy,int $now):array{
    foreach($rows as $old)if($old['id']===$r['id']){
        if(in_array($old['status'],['held','order_created'],true)&&($old['expires']??0)>$now&&$old['service']===$r['service']&&$old['start']===$r['start']&&($old['consultant']??null)===$r['consultant']&&($old['policy_version']??null)===$r['policy_version'])return $old;
        throw new DomainException('Referencia ya utilizada. No se creará otra orden.');
    }
    tmiLiveExpire($rows,$now);
    if(!tmiLiveSlotFree($rows,$busy,$r['start'],$r['end'],$now))throw new DomainException('Horario no disponible.');
    $rows[]=$r;tmiLiveLedgerValidate($rows);return $r;
}
function tmiLiveCheckoutBegin(array $post,string $id):array{
    // Successful pilot retained for reconciliation; no new charge until commercial release.
    if(!defined('TMI_NEW_PILOT_ALLOWED')||TMI_NEW_PILOT_ALLOWED!==true)throw new DomainException('Piloto finalizado. No se admiten nuevos cobros de prueba.');
    tmiLiveTransportPermit(tmiLiveTransportConfig());
    if(!defined('TMI_LIVE_LEGAL_VERSION'))throw new DomainException('Publicación legal pendiente.');
    $now=time();$f=tmiLiveFormValidate($post,$now,false);
    if($f['service']!=='tarot')throw new DomainException('Solo Tarot en el piloto.');
    $f['price_cents']=100;$f['pilot_one_euro']=true;
    $r=tmiLiveCheckoutRecord($f,$id,$now);
    // Preserve the actual contractual text at acceptance, independently of future edits.
    $legal=tmiLiveLegalConfig();
    if($legal['approved']!==true||$legal['terms_version']!==$f['policy_version'])throw new DomainException('Condiciones no aprobadas.');
    $r['contract_snapshot']=tmiLiveContractSnapshot($legal)."\nPiloto privado: importe real de 1 EUR; no constituye la tarifa comercial del servicio.";
    $r['contract_hash']=hash('sha256',$r['contract_snapshot']);
    if(!in_array(['start'=>$r['start'],'end'=>$r['end']],tmiPreviewSlots(date('Y-m-d',$r['start']),SERVICES[$r['service']][1]),true))throw new DomainException('Horario no válido.');
    // Until a separate public release exists, permit only one private Tarot pilot.
    if($r['service']!=='tarot'||$r['price_cents']!==100)throw new DomainException('El piloto admite únicamente Tarot por 1 EUR.');
    tmiLiveLedgerStore(function(array &$rows)use($r){
        foreach($rows as $existing)if($existing['id']!==$r['id']&&!($existing['status']==='cancelled'&&$existing['service']==='tarot'&&((($existing['closure_reason']??null)==='pilot_unpaid'&&in_array($existing['price_cents'],[100,3000],true)&&in_array($existing['closure_paypal_status']??null,['CREATED','PAYER_ACTION_REQUIRED','VOIDED'],true))||($existing['id']==='53fda9313306fbe0b120d3e2'&&($existing['closure_reason']??null)==='pilot_missing_reviewed'&&($existing['closure_paypal_status']??null)==='RESOURCE_NOT_FOUND'&&is_int($existing['manual_review_at']??null)&&$existing['price_cents']===100)||(($existing['closure_reason']??null)==='pilot_payer_rejected'&&in_array($existing['rejection_source']??null,['paypal_422','admin_422_review'],true)&&$existing['price_cents']===100))&&!isset($existing['capture'])))throw new DomainException('El piloto ya tiene una referencia. Revisión administrativa necesaria antes de otra prueba.');
        $busy=tmiLiveRequireGoogleBusy($r['start'],$r['end']);
        tmiLiveCheckoutInsert($rows,$r,$busy,time());
    });
    return tmiLiveCreateOperation($id);
}
function tmiLiveCheckoutSelfTest():int{
    $now=2000000000;$id=str_repeat('a',24);
    $p=['name'=>'Nombre Completo Ficticio','birth'=>'1990-01-01','email'=>'prueba@example.invalid','phone'=>'+34 000 000 000','country'=>'España','zone'=>'Europe/Madrid','service'=>'tarot','start'=>(string)($now+172800),'terms'=>'1','early_service'=>'1'];
    $f=tmiLiveFormValidate($p,$now);$r=tmiLiveCheckoutRecord($f,$id,$now,true);
    $n=0;$check=function(bool $v)use(&$n){if(!$v)throw new LogicException('Checkout test failed');$n++;};
    $reject=function(callable $fn)use(&$n){try{$fn();}catch(DomainException $e){$n++;return;}throw new LogicException('Invalid checkout accepted');};
    $check($r['consultant']===$f['consultant']&&$r['policy_accepted_at']===$now&&$r['expires']===$now+1200);
    $rows=[];$check(tmiLiveCheckoutInsert($rows,$r,[],$now)===$r&&count($rows)===1);
    $check(tmiLiveCheckoutInsert($rows,$r,[],$now+1)===$r&&count($rows)===1);
    $bad=$r;$bad['id']=str_repeat('b',24);$reject(function()use($rows,$bad,$now){tmiLiveCheckoutInsert($rows,$bad,[],$now);});
    $bad=$r;$bad['consultant']['name']='Otro nombre';$reject(function()use($rows,$bad,$now){tmiLiveCheckoutInsert($rows,$bad,[],$now);});
    $reject(function()use($rows,$r,$now){tmiLiveCheckoutInsert($rows,$r,[],$now+1200);});
    $reject(function()use($r,$now){$rows=[];tmiLiveCheckoutInsert($rows,$r,[['start'=>$r['start'],'end'=>$r['end']]],$now);});
    $reject(fn()=>tmiLiveCheckoutRecord($f,$id,$now,false));
    $check(tmiLiveTransportSpec($r,'create')['path']==='/v2/checkout/orders');
    $reject(fn()=>tmiLiveTransportPermit(['environment'=>'live','payments_enabled'=>true]));
    return $n;
}
