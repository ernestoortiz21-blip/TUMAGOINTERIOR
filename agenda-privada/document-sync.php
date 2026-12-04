<?php
declare(strict_types=1);
// Register external ChatGPT work on exact pre-created Docs. No AI API or automatic content generation.
if(!defined('DIR_PRIVATE')){http_response_code(404);exit;}
function tmiSyncTarget(array $r,string $slot,array $meta,array $doc):array{
 $id=$r['drive_job']['documents'][$slot]??null;
 if(!is_string($id)||($meta['id']??null)!==$id||($doc['documentId']??null)!==$id||($meta['mimeType']??null)!=='application/vnd.google-apps.document'||($meta['trashed']??null)!==false||($meta['shared']??null)!==false||isset($meta['driveId'])||($meta['parents']??null)!==[$r['drive_job']['folder']??null]||($meta['appProperties']['tmi_ref']??null)!=='TMI-'.$r['id']||($meta['appProperties']['tmi_slot']??null)!==$slot)throw new DomainException('Documento incorrecto o compartido.');
 $text='';foreach($doc['body']['content']??[] as $b)foreach($b['paragraph']['elements']??[] as $e)$text.=$e['textRun']['content']??'';
 if(strlen(trim($text))<100||str_contains($text,'{{TMI_'))throw new DomainException('Documento incompleto.');
 return ['document'=>$id,'hash'=>tmiReportReviewRevision($doc['revisionId']??'')];
}
function tmiSyncEligible(array $r,string $kind):bool{
 if(!tmiConsentEligible($r)||isset($r['cancellation_in_progress'])||isset($r['reschedule_in_progress'])||!isset($r['drive_job']['completed_at'])||(isset($r['drive_job']['attempt'])||isset($r['preparation_job']['attempt']))||isset($r['report_review']))return false;
 if($kind==='preliminary')return ($r['appointment_status']??'scheduled')==='scheduled'&&tmiConsentAllows($r,['preparation','ai_processing','sensitive_data'])&&!isset($r['preparation_job']['completed_at']);
 return $kind==='final'&&!isset($r['report_sync'])&&($r['appointment_status']??null)==='completed'&&isset($r['meet_evidence']['document'])&&tmiConsentAllows($r,['preparation','transcription','ai_processing','sensitive_data'])&&($r['preparation_authorization']['evidence_ref']??null)===$r['meet_evidence']['document'];
}
function tmiSyncRegister(string $id,string $kind,bool $confirmed):void{
 tmiReviewAdminRequire();
 if(!$confirmed||!preg_match('/^[a-f0-9]{24}$/D',$id))throw new DomainException('Confirmacion requerida.');
 $r=tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFind($rows,$id));
 if(!tmiSyncEligible($r,$kind))throw new DomainException('Expediente no apto.');
 $token=tmiDriveAccess();$docs=[];
 foreach($kind==='preliminary'?['02','03']:['03','04','06'] as $slot){
 $doc=tmiDriveId($r['drive_job']['documents'][$slot]??'');
 $m=tmiDriveRequest($token,'GET','/files/'.rawurlencode($doc).'?'.http_build_query(['fields'=>'id,mimeType,trashed,shared,driveId,parents,appProperties']));
 $docs[$slot]=tmiSyncTarget($r,$slot,$m,tmiDocsRequest($token,$doc));
 }
 tmiLiveLedgerStore(function(array &$rows)use($r,$id,$kind,$docs){
 foreach($rows as &$fresh)if($fresh['id']===$id){
 if($fresh!==$r||!tmiSyncEligible($fresh,$kind))throw new DomainException('Expediente cambiado.');
 if($kind==='preliminary')$fresh['preparation_job']=['completed_at'=>time(),'status'=>'preliminar','source'=>'chatgpt_manual','documents'=>$docs];
 else $fresh['report_sync']=['registered_at'=>time(),'source'=>'chatgpt_manual','documents'=>$docs,'notes'=>$fresh['meet_evidence']['document'],'authorization_hash'=>hash('sha256',json_encode($fresh['preparation_authorization'],JSON_THROW_ON_ERROR))];
 return;
 }throw new DomainException('Reserva no encontrada.');
 });
}
function tmiSyncRender(string $id,string $csrf):void{
 tmiReviewAdminRequire();
 echo '<section class="admin"><h2>Sincronizar trabajo documental</h2>';
 try{
 $r=tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFind($rows,$id));
 foreach(['preliminary'=>'Registrar estudio privado e informe preliminar','final'=>'Registrar informe integrado, diario y oraciones'] as $kind=>$label){
 if(!tmiSyncEligible($r,$kind))continue;
 echo '<p>'.tmiPreviewH($label).'</p>';
 foreach($kind==='preliminary'?['02','03']:['03','04','06'] as $slot){$doc=tmiDriveId($r['drive_job']['documents'][$slot]??'');echo '<p><a target="_blank" rel="noopener noreferrer" href="https://docs.google.com/document/d/'.rawurlencode($doc).'/edit">Abrir documento '.tmiPreviewH($slot).'</a></p>';}
 echo '<form method="post" action="?step=expedientes"><input type="hidden" name="csrf" value="'.tmiPreviewH($csrf).'"><input type="hidden" name="id" value="'.tmiPreviewH($id).'"><input type="hidden" name="sync_kind" value="'.$kind.'"><label><input type="checkbox" name="verified" value="1" required> He completado y comprobado estos documentos con el proyecto ChatGPT autorizado.</label><button name="action" value="document_sync">Registrar documentos terminados</button></form>';
 }
 echo '<p>La sincronizacion verifica los archivos existentes; no invoca ChatGPT ni envia correos.</p>';
 }catch(Throwable $e){echo '<p>Expediente no disponible.</p>';}
 echo '<p><a href="?step=expedientes">Volver a expedientes</a></p></section>';
}
function tmiSyncSelfTest():int{
 $r=['id'=>str_repeat('a',24),'environment'=>'live','status'=>'paid','checkout_channel'=>'commercial','service'=>'registros','drive_job'=>['completed_at'=>1,'folder'=>'fixture-folder-123','documents'=>['03'=>'fixture-report-123']]];
 $r['preparation_authorization']=['reference'=>$r['id'],'preparation'=>true,'ai_processing'=>true,'sensitive_data'=>true,'withdrawn'=>false,'evidence_ref'=>'FIXTURE-001'];
 $id='fixture-report-123';$m=['id'=>$id,'mimeType'=>'application/vnd.google-apps.document','shared'=>false,'trashed'=>false,'parents'=>['fixture-folder-123'],'appProperties'=>['tmi_ref'=>'TMI-'.$r['id'],'tmi_slot'=>'03']];
 $doc=['documentId'=>$id,'revisionId'=>'fixture-revision','body'=>['content'=>[['paragraph'=>['elements'=>[['textRun'=>['content'=>str_repeat('Texto ficticio. ',20)]]]]]]]];
 $n=0;$ok=function(bool $v)use(&$n){if(!$v)throw new LogicException('Sync test');$n++;};
 $reject=function(callable $f)use(&$n){try{$f();}catch(DomainException $e){$n++;return;}throw new LogicException('Unsafe sync');};
 $ok(tmiSyncEligible($r,'preliminary'));$ok(!tmiSyncEligible($r,'final'));$ok(tmiSyncTarget($r,'03',$m,$doc)['document']===$id);
 $reject(fn()=>tmiSyncTarget($r,'03',array_replace($m,['shared'=>true]),$doc));
 $reject(fn()=>tmiSyncTarget($r,'03',$m,array_replace($doc,['body'=>['content'=>[]]])));
 $bad=$r;$bad['cancellation_in_progress']=true;$ok(!tmiSyncEligible($bad,'preliminary'));
 $bad=$r;$bad['reschedule_in_progress']=true;$ok(!tmiSyncEligible($bad,'preliminary'));
 $bad=$r;$bad['preparation_authorization']['withdrawn']=true;$ok(!tmiSyncEligible($bad,'preliminary'));
 return $n;
}
