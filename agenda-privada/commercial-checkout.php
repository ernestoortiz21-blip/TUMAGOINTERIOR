<?php
declare(strict_types=1);
if(!defined('TMI_AGENDA_INTERNAL')||TMI_AGENDA_INTERNAL!==true||!function_exists('tmiLiveCheckoutRecord')){http_response_code(404);exit;}
function tmiCommercialPermit():void{
    if(!tmiPublicReleaseAllowed(tmiReleasePolicyConfig()))throw new DomainException('Contratación comercial todavía bloqueada.');
    tmiLiveTransportPermit(tmiLiveTransportConfig());
}
function tmiCommercialRecord(array $f,string $id,int $now,string $contract,bool $test=false):array{
    if(isset($f['pilot_one_euro'])||!is_string($f['service']??null)||!isset(TMI_SERVICE_PRICES_CENTS[$f['service']])||($f['price_cents']??null)!==TMI_SERVICE_PRICES_CENTS[$f['service']]||trim($contract)===''||strlen($contract)>30000)throw new DomainException('Contrato o tarifa comercial no válidos.');
    $r=tmiLiveCheckoutRecord($f,$id,$now,$test);
    $r['checkout_channel']='commercial';
    $r['contract_snapshot']=$contract;$r['contract_hash']=hash('sha256',$contract);
    return $r;
}
function tmiCommercialBegin(array $post,string $id,string $acceptedHash):array{
    // This function has no public caller until launch review. Never use pilot pricing.
    tmiCommercialPermit();
    $now=time();$legal=tmiLiveLegalConfig();
    if(($legal['approved']??false)!==true||!defined('TMI_LIVE_LEGAL_VERSION')||$legal['terms_version']!==TMI_LIVE_LEGAL_VERSION)throw new DomainException('Condiciones comerciales pendientes.');
    $contract=tmiLiveContractSnapshot($legal);
    if(!hash_equals(hash('sha256',$contract),$acceptedHash))throw new DomainException('Las condiciones han cambiado; revísalas antes de continuar.');
    $f=tmiLiveFormValidate($post,$now,false);
    if(!tmiBookableService($f['service']))throw new DomainException('Selecciona una de las modalidades vigentes.');
    $r=tmiCommercialRecord($f,$id,$now,$contract);
    if(!in_array(['start'=>$r['start'],'end'=>$r['end']],tmiPreviewSlots(date('Y-m-d',$r['start']),SERVICES[$r['service']][1]),true))throw new DomainException('Horario no válido.');
    tmiLiveLedgerStore(function(array &$rows)use($r){
        foreach($rows as $old)if($old['id']===$r['id']&&(($old['checkout_channel']??null)!=='commercial'||($old['contract_hash']??null)!==$r['contract_hash']||($old['early_service_requested']??null)!==$r['early_service_requested']))throw new DomainException('Referencia incompatible. Revisa la reserva anterior.');
        $busy=tmiLiveRequireGoogleBusy($r['start'],$r['end']);
        tmiLiveCheckoutInsert($rows,$r,$busy,time());
    });
    return tmiLiveCreateOperation($id);
}
function tmiCommercialBinding(array $r,int $now):array{
    if(($r['checkout_channel']??null)!=='commercial'||($r['status']??null)!=='order_created'||!is_int($r['expires']??null)||$r['expires']<=$now||!is_string($r['id']??null)||!preg_match('/^[a-f0-9]{24}$/D',$r['id'])||!is_string($r['order']??null)||!preg_match('/^[A-Z0-9]{8,40}$/D',$r['order']))throw new DomainException('Orden comercial no disponible.');
    return ['id'=>$r['id'],'order'=>$r['order'],'expires'=>$now+86400];
}
function tmiCommercialSelfTest():int{
    $now=2000000000;$id=str_repeat('a',24);$n=0;
    $p=['name'=>'Nombre Completo Ficticio','birth'=>'1990-01-01','email'=>'prueba@example.invalid','phone'=>'+34 000 000 000','country'=>'España','zone'=>'Europe/Madrid','service'=>'tarot','start'=>(string)($now+172800),'terms'=>'1','early_service'=>'1'];
    foreach(SERVICES as $key=>$svc){
        $p['service']=$key;$f=tmiLiveFormValidate($p,$now);$r=tmiCommercialRecord($f,$id,$now,'Contrato simulado',true);
        if($r['price_cents']!==TMI_SERVICE_PRICES_CENTS[$key]||$r['checkout_channel']!=='commercial'||$r['contract_hash']!==hash('sha256','Contrato simulado'))throw new LogicException('Commercial record');
        $spec=tmiLiveTransportSpec($r,'create');$body=json_decode($spec['body'],true,16,JSON_THROW_ON_ERROR);
        if(($body['purchase_units'][0]['amount']['value']??null)!==tmiLiveExpectedAmount($r)||($body['purchase_units'][0]['reference_id']??null)!==$id)throw new LogicException('Commercial payload');$n++;
    }
    $reject=function(callable $fn)use(&$n){try{$fn();}catch(DomainException $e){$n++;return;}throw new LogicException('Invalid commercial flow accepted');};
    $bad=$f;$bad['price_cents']=100;$reject(fn()=>tmiCommercialRecord($bad,$id,$now,'Contrato',true));
    $bad=$f;$bad['pilot_one_euro']=true;$reject(fn()=>tmiCommercialRecord($bad,$id,$now,'Contrato',true));
    $reject(fn()=>tmiCommercialRecord($f,$id,$now,'',true));
    $reject(fn()=>tmiCommercialBinding($r,$now));
    $r['status']='order_created';$r['order']='ORDER123456';$b=tmiCommercialBinding($r,$now);
    if($b['id']!==$id||$b['order']!==$r['order'])throw new LogicException('Binding');$n++;
    $reject(fn()=>tmiCommercialBinding($r,$now+1200));
    $reject(fn()=>tmiCommercialPermit());
    return $n;
}
