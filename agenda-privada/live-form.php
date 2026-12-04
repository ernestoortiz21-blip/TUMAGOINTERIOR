<?php
declare(strict_types=1);
// Private form rehearsal; never persists a Live reservation or contacts external services.
if(!defined('TMI_AGENDA_INTERNAL')||TMI_AGENDA_INTERNAL!==true||!defined('DIR_PRIVATE')){http_response_code(404);exit;}
function tmiLiveFormValidate(array $p,int $now,bool $rehearsal=true):array{
    if(!$rehearsal&&!defined('TMI_LIVE_LEGAL_VERSION'))throw new DomainException('Condiciones definitivas pendientes.');
    $get=fn(string $k)=>is_string($p[$k]??null)?trim($p[$k]):'';
    $name=$get('name');$birth=$get('birth');$email=$get('email');$phone=$get('phone');$country=$get('country');$zone=$get('zone');$service=$get('service');
    $dob=DateTimeImmutable::createFromFormat('!Y-m-d',$birth);
    if(strlen($name)<3||strlen($name)>160||preg_match('/[\x00-\x1f]/',$name)||!$dob||$dob->format('Y-m-d')!==$birth)throw new DomainException('Revisa el nombre y la fecha de nacimiento.');
    if($birth>date('Y-m-d',$now)||$birth<'1900-01-01')throw new DomainException('Fecha de nacimiento no válida.');
    if(strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n\x00]/',$email)||($rehearsal&&!preg_match('/@example\.invalid$/iD',$email)))throw new DomainException('Utiliza un correo válido de prueba terminado en @example.invalid.');
    if(!preg_match('/^[+0-9 ()-]{7,30}$/D',$phone)||strlen($country)<2||strlen($country)>80||preg_match('/[\x00-\x1f]/',$country)||!isset(TMI_ZONES[$zone],SERVICES[$service]))throw new DomainException('Revisa el teléfono, país, zona horaria y servicio.');
    $raw=$get('start');if(!preg_match('/^[0-9]{9,10}$/D',$raw))throw new DomainException('Selecciona un horario.');
    $start=(int)$raw;$end=$start+SERVICES[$service][1]*60;
    if($start<=$now||$get('terms')!=='1')throw new DomainException('Horario o aceptación no válidos.');
    $early=$start-$now<14*86400;
    if($early&&$get('early_service')!=='1')throw new DomainException('Para una cita dentro de los 14 días, confirma la solicitud de inicio anticipado o elige otra fecha.');
    return ['consultant'=>['name'=>$name,'birth'=>$birth,'email'=>$email,'phone'=>$phone,'country'=>$country,'zone'=>$zone],'service'=>$service,'price_cents'=>TMI_SERVICE_PRICES_CENTS[$service],'start'=>$start,'end'=>$end,'policy_version'=>$rehearsal?'draft-10.9':TMI_LIVE_LEGAL_VERSION,'policy_accepted_at'=>$now,'early_service_requested'=>$early,'environment'=>$rehearsal?'rehearsal':'live'];
}
function tmiLiveFormSelfTest():int{
    $now=2000000000;
    $p=['name'=>'Nombre Completo Ficticio','birth'=>'1990-01-01','email'=>'prueba@example.invalid','phone'=>'+00 000 000 000','country'=>'España','zone'=>'Europe/Madrid','service'=>'tarot','start'=>(string)($now+172800),'terms'=>'1','early_service'=>'1'];
    $n=0;$check=function(bool $v)use(&$n){if(!$v)throw new LogicException('Form check failed');$n++;};
    $r=tmiLiveFormValidate($p,$now);
    $check($r['price_cents']===3000&&$r['end']-$r['start']===5400);
    $check($r['early_service_requested']&&$r['policy_accepted_at']===$now);
    foreach(['email'=>'real@example.com','terms'=>'0','early_service'=>'0','birth'=>'1990-02-31','zone'=>'invalid','service'=>'unknown','start'=>(string)$now] as $k=>$v){
        $bad=$p;$bad[$k]=$v;try{tmiLiveFormValidate($bad,$now);}catch(DomainException $e){$n++;continue;}throw new LogicException('Invalid form accepted');
    }
    $p['start']=(string)($now+15*86400);$p['early_service']='0';$check(!tmiLiveFormValidate($p,$now)['early_service_requested']);
    return $n;
}
