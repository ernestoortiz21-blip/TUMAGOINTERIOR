<?php
declare(strict_types=1);
// Draft offline processing: no retrieval, storage or delivery of personal data.
if(!defined('DIR_PRIVATE')||!function_exists('tmiSpiritualPreliminary')){http_response_code(404);exit;}
function tmiSessionText(mixed $v,int $max):string{
 if(!is_string($v)||!preg_match('//u',$v)||strlen($v)>$max||trim($v)===''||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$v))throw new DomainException('Texto de sesión inválido.');
 return trim($v);
}
function tmiSessionRegister(array $input,array $authorization):array{
 if(($authorization['withdrawn']??null)!==false)throw new DomainException('Consentimiento retirado o estado no verificable.');
 foreach(['transcription','ai_processing','sensitive_data'] as $key)if(($authorization[$key]??null)!==true)throw new DomainException('Autorización específica pendiente.');
 if(!is_string($authorization['evidence_ref']??null)||!preg_match('/^[A-Za-z0-9_-]{8,160}$/D',$authorization['evidence_ref']))throw new DomainException('Evidencia de consentimiento pendiente.');
 $ref=$input['reference']??null;
 if(!is_string($ref)||!preg_match('/^[a-f0-9]{24}$/D',$ref)||($authorization['reference']??null)!==$ref)throw new DomainException('Expediente no coincide.');
 $source=tmiSessionText($input['source_ref']??null,300);
 $state=$input['completeness']??null;if(!in_array($state,['complete','partial'],true))throw new DomainException('Estado de transcripción inválido.');
 $date=$input['date']??'';if(!is_string($date))throw new DomainException('Fecha inválida.');tmiNumDate($date);
 $segments=$input['segments']??null;if(!is_array($segments)||!array_is_list($segments)||count($segments)>2000||!$segments)throw new DomainException('Fragmentos no disponibles.');
 $out=[];$last=-1;
 foreach($segments as $i=>$s){
  if(!is_array($s)||!is_int($s['seconds']??null)||$s['seconds']<$last||$s['seconds']>86400||!in_array($s['speaker']??null,['reader','consultant','unknown'],true))throw new DomainException('Fragmento inválido.');
  $last=$s['seconds'];$unclear=($s['unclear']??false)===true||$s['speaker']==='unknown';
  $out[]=['id'=>$i+1,'seconds'=>$last,'speaker'=>$s['speaker'],'text'=>tmiSessionText($s['text']??null,12000),'unclear'=>$unclear];
 }
 return ['reference'=>$ref,'date'=>$date,'source_ref'=>$source,'completeness'=>$state,'authorization_ref'=>$authorization['evidence_ref'],'segments'=>$out];
}
// A human supplies the classifications; literal excerpts are checked against the source.
function tmiSessionIntegrate(array $draft,array $session,array $annotations):array{
 if(($draft['status']??null)!=='preliminar'||count($draft['sections']??[])!==10||($draft['reference']??null)!==($session['reference']??null)||!isset($session['reference']))throw new DomainException('Informe y sesión no coinciden.');
 $segments=array_column($session['segments'],null,'id');$private=[];$sections=$draft['sections'];
 if(count($annotations)>500)throw new DomainException('Demasiadas anotaciones.');
 foreach($annotations as $a){
  $num=$a['section']??null;$sid=$a['segment']??null;
  if(!is_int($num)||$num<1||$num>10||!is_int($sid)||!isset($segments[$sid]))throw new DomainException('Anotación inválida.');
  $s=$segments[$sid];if($s['unclear'])throw new DomainException('Fragmento ambiguo: revisión manual.');
  $quote=tmiSessionText($a['quote']??null,500);
  if(!str_contains($s['text'],$quote))throw new DomainException('Cita no coincide con la fuente.');
  $summary=tmiSessionText($a['summary']??null,4000);
  $private[]=['section'=>$num,'segment'=>$sid,'seconds'=>$s['seconds'],'speaker'=>$s['speaker'],'quote'=>$quote,'summary'=>$summary,'approved_for_report'=>false];
 }
 // No raw quotations, private notes or unapproved annotations enter the consultant report.
 $draft['status']='pendiente_revision';
 $draft['integration']='Mensajes de sesión pendientes de revisión y autorización del lector.';
 return ['private_annotations'=>$private,'consultant_report'=>$draft,'source_completeness'=>$session['completeness']];
}
function tmiSessionSelfTest():int{
 $n=0;$check=function(bool $v)use(&$n){if(!$v)throw new LogicException('Session test failed');$n++;};
 $reject=function(callable $fn)use(&$n){try{$fn();}catch(DomainException $e){$n++;return;}throw new LogicException('Invalid session accepted');};
 $ref=str_repeat('a',24);$auth=['reference'=>$ref,'evidence_ref'=>'TEST-ONLY-001','withdrawn'=>false,'transcription'=>true,'ai_processing'=>true,'sensitive_data'=>true];
 $input=['reference'=>$ref,'source_ref'=>'fixture','date'=>'2026-12-04','completeness'=>'partial','segments'=>[['seconds'=>10,'speaker'=>'reader','text'=>'Reflexión de prueba.'],['seconds'=>20,'speaker'=>'unknown','text'=>'Inaudible','unclear'=>true]]];
 $session=tmiSessionRegister($input,$auth);$check(count($session['segments'])===2);
 $bad=$auth;$bad['withdrawn']=true;$reject(fn()=>tmiSessionRegister($input,$bad));
 $bad=$auth;unset($bad['withdrawn']);$reject(fn()=>tmiSessionRegister($input,$bad));
 $bad=$auth;$bad['ai_processing']=false;$reject(fn()=>tmiSessionRegister($input,$bad));
 $bad=$auth;$bad['reference']=str_repeat('b',24);$reject(fn()=>tmiSessionRegister($input,$bad));
 $draft=tmiSpiritualPreliminary('Alma Ejemplo Luz','1992-03-15','2026-12-04')['consultant_report'];$draft['reference']=$ref;
 $a=['section'=>1,'segment'=>1,'quote'=>'Reflexión de prueba','summary'=>'Tema ficticio'];
 $r=tmiSessionIntegrate($draft,$session,[$a]);$check($r['consultant_report']['status']==='pendiente_revision');
 $check($r['private_annotations'][0]['speaker']==='reader'&&!$r['private_annotations'][0]['approved_for_report']);
 $check(!str_contains(json_encode($r['consultant_report']),'Tema ficticio'));
 $bad=$a;$bad['quote']='Inventada';$reject(fn()=>tmiSessionIntegrate($draft,$session,[$bad]));
 $bad=$a;$bad['segment']=2;$bad['quote']='Inaudible';$reject(fn()=>tmiSessionIntegrate($draft,$session,[$bad]));
 return $n;
}
