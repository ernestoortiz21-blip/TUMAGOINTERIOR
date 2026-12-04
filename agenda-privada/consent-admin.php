<?php
declare(strict_types=1);
// Manual attestation of separately obtained evidence; never infer consent from payment.
if(!defined('DIR_PRIVATE')){http_response_code(404);exit;}
function tmiConsentEligible(array $r):bool{
 return ($r['environment']??null)==='live'&&($r['status']??null)==='paid'&&($r['checkout_channel']??null)==='commercial'&&($r['pilot_one_euro']??false)===false&&($r['service']??null)==='registros'&&in_array($r['appointment_status']??'scheduled',['scheduled','completed'],true);
}
function tmiConsentRecord(array $r,array $permissions,string $ref,bool $verified,int $now):array{
 if(!tmiConsentEligible($r)||!$verified||$now<=0||!preg_match('/^[A-Za-z0-9_-]{8,160}$/D',$ref)||isset($r['preparation_authorization']))throw new DomainException('Registro de consentimiento no permitido.');
 $out=['reference'=>$r['id'],'evidence_ref'=>$ref,'withdrawn'=>false,'recorded_at'=>$now,'schema'=>1];
 foreach(['preparation','transcription','ai_processing','sensitive_data','delivery'] as $k)$out[$k]=($permissions[$k]??null)===true;
 return $out;
}
function tmiConsentWithdraw(array $r,string $ref,bool $verified,int $now):array{
 $a=$r['preparation_authorization']??[];
 if(!$verified||!preg_match('/^[A-Za-z0-9_-]{8,160}$/D',$ref)||($a['reference']??null)!==($r['id']??null)||($a['withdrawn']??null)!==false||$now<=0)throw new DomainException('Retirada no verificable.');
 $a['withdrawn']=true;$a['withdrawn_at']=$now;$a['withdrawal_ref']=$ref;return $a;
}
function tmiConsentAllows(array $r,array $keys):bool{
 $a=$r['preparation_authorization']??[];
 if(($a['reference']??null)!==($r['id']??null)||($a['withdrawn']??null)!==false||!is_string($a['evidence_ref']??null)||!preg_match('/^[A-Za-z0-9_-]{8,160}$/D',$a['evidence_ref']))return false;
 foreach($keys as $k)if(($a[$k]??null)!==true)return false;
 return true;
}
function tmiConsentAdminSave(string $id,array $p,string $ref,bool $verified,bool $withdraw):void{
 tmiReviewAdminRequire();
 if(!preg_match('/^[a-f0-9]{24}$/D',$id))throw new DomainException('Referencia invalida.');
 tmiLiveLedgerStore(function(array &$rows)use($id,$p,$ref,$verified,$withdraw){
 foreach($rows as &$r)if($r['id']===$id){
 $r['preparation_authorization']=$withdraw?tmiConsentWithdraw($r,$ref,$verified,time()):tmiConsentRecord($r,$p,$ref,$verified,time());return;
 }throw new DomainException('Reserva no encontrada.');
 });
}
function tmiConsentAdminRender(string $id,string $csrf):void{
 tmiReviewAdminRequire();
 echo '<section class="admin"><h2>Consentimientos del expediente</h2>';
 try{
 $r=tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFind($rows,$id));
 $a=$r['preparation_authorization']??null;
 if(!tmiConsentEligible($r)&&$a===null)throw new DomainException('No apto.');
 $labels=['preparation'=>'Preparacion espiritual y numerologica','transcription'=>'Grabacion o transcripcion autorizada','ai_processing'=>'Tratamiento mediante IA (proveedor informado)','sensitive_data'=>'Tratamiento explicito de datos sensibles','delivery'=>'Recepcion del informe por correo'];
 if(($a['withdrawn']??false)===true)echo '<p>Consentimiento retirado. Tratamiento bloqueado. Gestiona conservacion y derechos por separado.</p>';
 else{
 echo '<p>Registra exclusivamente permisos obtenidos del consultante y conserva la evidencia privada. No es un formulario de consentimiento del cliente.</p><form method="post" action="?step=expedientes"><input type="hidden" name="csrf" value="'.tmiPreviewH($csrf).'"><input type="hidden" name="id" value="'.tmiPreviewH($id).'">';
 foreach($labels as $key=>$label){if($a===null)echo '<label><input type="checkbox" name="'.$key.'" value="1"> '.tmiPreviewH($label).'</label>';else echo '<p>'.tmiPreviewH($label).': '.(($a[$key]??false)===true?'Registrado':'No autorizado').'</p>';}
 echo '<label>Referencia de evidencia privada<input name="evidence_ref" minlength="8" maxlength="160" pattern="[A-Za-z0-9_-]+" required></label><label><input type="checkbox" name="verified" value="1" required> He comprobado la evidencia y la identidad del consultante.</label><button name="action" value="'.($a===null?'consent_record':'consent_withdraw').'">'.($a===null?'Registrar permisos':'Registrar retirada de todos los permisos').'</button></form>';
 }
 }catch(Throwable $e){echo '<p>Expediente no disponible.</p>';}
 echo '<p><a href="?step=expedientes">Volver a expedientes</a></p></section>';
}
function tmiConsentSelfTest():int{
 $r=['id'=>str_repeat('a',24),'environment'=>'live','status'=>'paid','checkout_channel'=>'commercial','service'=>'registros'];$n=0;
 $ok=function(bool $v)use(&$n){if(!$v)throw new LogicException('Consent test');$n++;};
 $reject=function(callable $f)use(&$n){try{$f();}catch(DomainException $e){$n++;return;}throw new LogicException('Consent accepted');};
 $reject(fn()=>tmiConsentRecord($r,[],'FIXTURE-001',false,1));
 $reject(fn()=>tmiConsentRecord($r,[],'x',true,1));
 $a=tmiConsentRecord($r,['preparation'=>true,'ai_processing'=>'true'],'FIXTURE-001',true,1);
 $r['preparation_authorization']=$a;$ok(tmiConsentAllows($r,['preparation']));$ok(!tmiConsentAllows($r,['ai_processing']));$ok(!tmiConsentAllows($r,['delivery']));
 $reject(fn()=>tmiConsentRecord($r,[],'FIXTURE-002',true,2));
 $r['preparation_authorization']=tmiConsentWithdraw($r,'FIXTURE-WITHDRAW',true,2);$ok(!tmiConsentAllows($r,['preparation']));
 $reject(fn()=>tmiConsentWithdraw($r,'FIXTURE-WITHDRAW',true,3));
 return $n;
}
