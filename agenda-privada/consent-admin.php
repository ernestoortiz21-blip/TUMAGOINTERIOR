<?php
declare(strict_types=1);
// Manual attestation of separately obtained evidence; never infer consent from payment.
if(!defined('DIR_PRIVATE')){http_response_code(404);exit;}
require_once __DIR__.'/document-cases.php';
function tmiConsentEligible(array $r):bool{
 return ($r['environment']??null)==='live'&&($r['status']??null)==='paid'&&tmiDocumentCaseChannel($r)&&($r['pilot_one_euro']??false)===false&&($r['service']??null)==='registros'&&in_array($r['appointment_status']??'scheduled',['scheduled','completed'],true);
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
 tmiDocumentCaseStore(function(array &$rows)use($id,$p,$ref,$verified,$withdraw){
 foreach($rows as &$r)if($r['id']===$id){
 $r['preparation_authorization']=$withdraw?tmiConsentWithdraw($r,$ref,$verified,time()):tmiConsentRecord($r,$p,$ref,$verified,time());return;
 }throw new DomainException('Reserva no encontrada.');
 });
 if($withdraw){
  try{tmiDocumentCaseStore(function(array &$rows)use($id){foreach($rows as &$r)if($r['id']===$id){
   if(isset($r['drive_job']['documents']['01'],$r['document_handoff'])){tmiConsentBridgeWrite($r,true);$r['document_handoff']['revoked_at']=time();}
   return;
  }});}catch(Throwable $e){throw new DomainException('Retirada registrada localmente. No se pudo invalidar la ficha Drive; detenga todo trabajo ChatGPT y revise la ficha.');}
 }
}
// Private handoff, not an independent authorization source. No automatic AI processing.
function tmiConsentBridgePayload(array $r,int $now,bool $blocked=false):array{
 $id=$r['id']??null;if(!is_string($id)||!preg_match('/^[a-f0-9]{24}$/D',$id)||$now<=0)throw new DomainException('Referencia invalida.');
 $a=$r['preparation_authorization']??[];
 $base=['schema'=>1,'reference'=>'TMI-'.$id,'issued_at'=>$now,'expires_at'=>$now,'state'=>'blocked'];
 if($blocked||!tmiConsentEligible($r)||isset($r['cancellation_in_progress'])||isset($r['reschedule_in_progress'])||!isset($r['drive_job']['completed_at'])||isset($r['drive_job']['attempt'])||isset($r['preparation_job']['attempt'])||!tmiConsentAllows($r,['preparation','ai_processing','sensitive_data']))return $base;
 $stage=($r['appointment_status']??'scheduled')==='completed'?'final':'preliminary';
 if($stage==='final'&&(!tmiConsentAllows($r,['transcription'])||($a['prior_capture_confirmed']??null)!==true||!isset($r['meet_evidence']['document'])||($a['evidence_ref']??null)!==$r['meet_evidence']['document']||isset($r['report_review'])||isset($r['report_sync'])))return $base;
 if($stage==='preliminary'&&isset($r['preparation_job']['completed_at']))return $base;
 $slots=$stage==='final'?['03','04','06']:['02','03'];
 $docs=[];foreach($slots as $slot)$docs[$slot]=tmiDriveId($r['drive_job']['documents'][$slot]??'');
 $base['state']='manual_confirmation_required';$base['expires_at']=$now+900;$base['stage']=$stage;$base['documents']=$docs;$base['evidence_ref']=$a['evidence_ref'];
 $base['authorization_hash']=hash('sha256',json_encode($a,JSON_THROW_ON_ERROR));$base['folder']=tmiDriveId($r['drive_job']['folder']??'');
 if($stage==='final')$base['notes']=tmiDriveId($r['meet_evidence']['document']);
 else{
 $name=$r['consultant']['name']??null;$birth=$r['consultant']['birth']??null;
 if(!is_string($name)||strlen($name)<3||strlen($name)>160||preg_match('/[\x00-\x1f]/',$name)||!is_string($birth)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$birth))throw new DomainException('Datos de preparacion no validos.');
 $base['name']=$name;$base['birth']=$birth;
 }
 return $base;
}
function tmiConsentBridgeWrite(array $r,bool $blocked=false):array{
 $id=tmiDriveId($r['drive_job']['documents']['01']??'');$folder=tmiDriveId($r['drive_job']['folder']??'');
 $token=tmiDriveAccess();
 $meta=tmiDriveRequest($token,'GET','/files/'.rawurlencode($id).'?'.http_build_query(['fields'=>'id,mimeType,trashed,shared,driveId,parents,appProperties']));
 if(($meta['id']??null)!==$id||($meta['mimeType']??null)!=='application/vnd.google-apps.document'||($meta['trashed']??null)!==false||($meta['shared']??null)!==false||isset($meta['driveId'])||($meta['parents']??null)!==[$folder]||($meta['appProperties']['tmi_ref']??null)!=='TMI-'.$r['id']||($meta['appProperties']['tmi_slot']??null)!=='01')throw new DomainException('Ficha privada no confirmada.');
 $doc=tmiDocsRequest($token,$id);$rev=$doc['revisionId']??null;
 if(($doc['documentId']??null)!==$id||!is_string($rev)||$rev==='')throw new DomainException('Revision de ficha no disponible.');
 $payload=tmiConsentBridgePayload($r,time(),$blocked);
 $begin='TMI_BRIDGE_V1_BEGIN';$end='TMI_BRIDGE_V1_END';
 $block=$begin."\n".json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n".$end;
 $text='';foreach($doc['body']['content']??[] as $b)foreach($b['paragraph']['elements']??[] as $e)$text.=$e['textRun']['content']??'';
 if(substr_count($text,$begin)===0&&substr_count($text,$end)===0)$request=['insertText'=>['endOfSegmentLocation'=>(object)[],'text'=>"\n".$block."\n"]];
 else{
 if(substr_count($text,$begin)!==1||substr_count($text,$end)!==1||!preg_match('/TMI_BRIDGE_V1_BEGIN\n[^\n]*\nTMI_BRIDGE_V1_END/u',$text,$m))throw new DomainException('Bloque de intercambio ambiguo.');
 $request=['replaceAllText'=>['containsText'=>['text'=>$m[0],'matchCase'=>true],'replaceText'=>$block]];
 }
 $out=tmiDocsRequest($token,$id,['writeControl'=>['requiredRevisionId'=>$rev],'requests'=>[$request]]);
 if(count($out['replies']??[])!==1)throw new DomainException('Escritura no confirmada.');
 $after=tmiDocsRequest($token,$id);$read='';foreach($after['body']['content']??[] as $b)foreach($b['paragraph']['elements']??[] as $e)$read.=$e['textRun']['content']??'';
 if(($after['documentId']??null)!==$id||substr_count($read,$block)!==1||substr_count($read,$begin)!==1||substr_count($read,$end)!==1)throw new DomainException('Intercambio no verificado.');
 return $payload;
}
function tmiConsentBridgePublish(string $id,bool $verified):void{
 tmiReviewAdminRequire();
 if(!$verified||!preg_match('/^[a-f0-9]{24}$/D',$id))throw new DomainException('Confirmacion requerida.');
 tmiDocumentCaseStore(function(array &$rows)use($id){
 foreach($rows as &$r)if($r['id']===$id){
 $payload=tmiConsentBridgeWrite($r);
 if(($payload['state']??null)!=='manual_confirmation_required')throw new DomainException('No existe una tarea autorizada pendiente.');
 $r['document_handoff']=['stage'=>$payload['stage'],'issued_at'=>$payload['issued_at'],'expires_at'=>$payload['expires_at'],'authorization_hash'=>$payload['authorization_hash'],'documents'=>$payload['documents'],'nonce'=>bin2hex(random_bytes(16))];
 return;
 }throw new DomainException('Reserva no encontrada.');
 });
}
function tmiConsentAdminRender(string $id,string $csrf):void{
 tmiReviewAdminRequire();
 echo '<section class="admin"><h2>Consentimientos del expediente</h2>';
 try{
 $r=tmiDocumentCaseStore(fn(array &$rows)=>tmiLiveFind($rows,$id));
 $a=$r['preparation_authorization']??null;
 if(!tmiConsentEligible($r)&&$a===null)throw new DomainException('No apto.');
 $labels=['preparation'=>'Preparacion espiritual y numerologica','transcription'=>'Grabacion o transcripcion autorizada','ai_processing'=>'Tratamiento mediante IA (proveedor informado)','sensitive_data'=>'Tratamiento explicito de datos sensibles','delivery'=>'Recepcion del informe por correo'];
 if(($a['withdrawn']??false)===true)echo '<p>Consentimiento retirado. Tratamiento bloqueado. Gestiona conservacion y derechos por separado.</p>';
 else{
 echo '<p>Registra exclusivamente permisos obtenidos del consultante y conserva la evidencia privada. No es un formulario de consentimiento del cliente.</p><form method="post" action="?step=expedientes"><input type="hidden" name="csrf" value="'.tmiPreviewH($csrf).'"><input type="hidden" name="id" value="'.tmiPreviewH($id).'">';
 foreach($labels as $key=>$label){if($a===null)echo '<label><input type="checkbox" name="'.$key.'" value="1"> '.tmiPreviewH($label).'</label>';else echo '<p>'.tmiPreviewH($label).': '.(($a[$key]??false)===true?'Registrado':'No autorizado').'</p>';}
 echo '<label>Referencia de evidencia privada<input name="evidence_ref" minlength="8" maxlength="160" pattern="[A-Za-z0-9_-]+" required></label><label><input type="checkbox" name="verified" value="1" required> He comprobado la evidencia y la identidad del consultante.</label><button name="action" value="'.($a===null?'consent_record':'consent_withdraw').'">'.($a===null?'Registrar permisos':'Registrar retirada de todos los permisos').'</button></form>';
 }
 if(($a['withdrawn']??null)===false&&isset($r['drive_job']['completed_at'],$r['drive_job']['documents']['01'])){
 echo '<h3>Intercambio privado con ChatGPT</h3><p>Publica una ficha temporal de trabajo (15 minutos). El titular debe confirmar el consentimiento vigente antes de cada ejecucion en ChatGPT. No activa el procesamiento autonomo.</p><form method="post" action="?step=expedientes"><input type="hidden" name="csrf" value="'.tmiPreviewH($csrf).'"><input type="hidden" name="id" value="'.tmiPreviewH($id).'"><label><input type="checkbox" name="verified" value="1" required> Confirmo la autorizacion vigente para esta tarea concreta.</label><button name="action" value="consent_bridge_publish">Preparar trabajo en ChatGPT</button></form>';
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
 $r['drive_job']=['completed_at'=>1,'folder'=>'fixture-folder-123','documents'=>['02'=>'fixture-study-123','03'=>'fixture-report-123']];
 $ok(tmiConsentBridgePayload($r,3)['state']==='blocked');
 unset($r['preparation_authorization']);
 $r['preparation_authorization']=tmiConsentRecord($r,['preparation'=>true,'ai_processing'=>true,'sensitive_data'=>true],'FIXTURE-002',true,4);
 $r['consultant']=['name'=>'Persona Ficticia','birth'=>'1990-01-01','email'=>'hidden@example.invalid'];
 $p=tmiConsentBridgePayload($r,5);$ok($p['state']==='manual_confirmation_required'&&$p['expires_at']===905&&!isset($p['email'])&&$p['name']==='Persona Ficticia');
 $ok(tmiConsentBridgePayload($r,5,true)['state']==='blocked');
 $bad=$r;$bad['cancellation_in_progress']=true;$ok(tmiConsentBridgePayload($bad,5)['state']==='blocked');
 $bad=$r;$bad['appointment_status']='completed';$ok(tmiConsentBridgePayload($bad,5)['state']==='blocked');
 return $n;
}
