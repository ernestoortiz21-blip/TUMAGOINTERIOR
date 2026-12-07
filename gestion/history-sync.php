<?php
declare(strict_types=1);
if(!defined('TMI_AGENDA_INTERNAL')){http_response_code(404);exit;}
/* Private historical receipts are display-only: never grant consent, approve
 * a new revision, or schedule a delivery. Source must be an owner-only file
 * within the configured private consultantes directory. */
function tmiHistoryPrivate(array $m,string $mime):bool{
 return ($m['mimeType']??null)===$mime&&($m['trashed']??null)===false&&($m['shared']??null)===false&&empty($m['driveId'])&&($m['ownedByMe']??null)===true;
}
function tmiHistoryValidate(array $r,array $h,array $receipt,array $folder,array $notes,array $pdf,string $parent):bool{
 if(($r['service']??null)!=='registros'||!tmiDocumentManualPaid($r)||($r['end']??PHP_INT_MAX)>time()||($r['appointment_status']??'scheduled')==='cancelled'||($h['schema']??null)!==1||($h['purpose']??null)!=='historical_display_only'||($h['case']??null)!==$r['id']||empty($r['google_event'])||($h['calendar_event']??null)!==$r['google_event'])return false;
 if(!tmiHistoryPrivate($receipt,'application/vnd.google-apps.document')||!tmiHistoryPrivate($folder,'application/vnd.google-apps.folder')||!tmiHistoryPrivate($notes,'application/vnd.google-apps.document')||!tmiHistoryPrivate($pdf,'application/pdf'))return false;
 if(($folder['id']??null)!==($h['folder']??null)||($folder['parents']??null)!==[$parent]||($receipt['parents']??null)!==[$h['folder']]||($notes['parents']??null)!==[$h['folder']]||($pdf['parents']??null)!==[$h['folder']]||($notes['id']??null)!==($h['notes']??null)||($pdf['id']??null)!==($h['pdf']??null)||!is_string($h['pdf_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$h['pdf_sha256'])||($pdf['sha256Checksum']??null)!==$h['pdf_sha256'])return false;
 if(!in_array($h['sender']??null,['gmail','hostinger'],true)||!is_string($h['approval_ref']??null)||!is_string($h['sent_ref']??null)||!preg_match('/^[A-Za-z0-9._@<>-]{5,240}$/D',$h['approval_ref'])||!preg_match('/^[A-Za-z0-9._@<>-]{5,240}$/D',$h['sent_ref']))return false;
 $stages=$h['stages']??null;if(!is_array($stages)||!array_is_list($stages)||array_diff($stages,['preparation','preliminary','session','notes','report','approval','sent'])||array_diff(['session','notes','report','approval','sent'],$stages))return false;
 return true;
}
// Optional handoff from the hosting administrator for a verified private
// historical receipt outside the website's per-file OAuth visibility. This
// is a display-only source and is never writable from an HTTP request.
function tmiHistoryServerEvidence(string $id):?array{
 if(!preg_match('/^[a-f0-9]{24}$/D',$id))throw new DomainException('Referencia inválida.');
 $file=DIR_PRIVATE.'/history-verified-'.$id.'.json';
 if(!file_exists($file)&&!is_link($file))return null;
 // A hosting-file-manager file may be 0644. The containing directory
 // must still be 0700, with the same owner and no public traversal.
 $mode=@fileperms($file);$owner=@fileowner($file);
 if(!tmiPreviewPrivateMode(DIR_PRIVATE,0700)||!is_dir(DIR_PRIVATE)||!is_file($file)||is_link($file)
    ||$mode===false||($mode&0022)!==0||$owner===false||$owner!==@fileowner(DIR_PRIVATE))
  throw new DomainException('Evidencia local no privada.');
 $raw=file_get_contents($file,false,null,0,8193);
 if(!is_string($raw)||strlen($raw)>8192)throw new DomainException('Evidencia local inválida.');
 $e=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
 if(!is_array($e)||($e['format']??null)!=='owner_verified_history_v1')throw new DomainException('Formato histórico inválido.');
 foreach(['history','receipt','folder','notes','pdf'] as $k){
  if(!is_array($e[$k]??null))throw new DomainException('Evidencia local incompleta.');
  if($k!=='history')tmiDriveId($e[$k]['id']??'');
 }
 return $e;
}
function tmiHistorySync(string $id):array{
 if(!preg_match('/^[a-f0-9]{24}$/D',$id))throw new DomainException('Referencia inválida.');
 $r=manualStore(function(array &$rows)use($id){foreach($rows as $r)if($r['id']===$id)return $r;return null;});
 if(!$r||$r['service']!=='registros'||!tmiDocumentManualPaid($r)||($r['end']??PHP_INT_MAX)>time())return ['status'=>'not_applicable'];
 if(isset($r['manual_workflow']['history_receipt']))return ['status'=>'already_registered'];
 require_once __DIR__.'/../agenda-privada/google-calendar.php';
 require_once __DIR__.'/../agenda-privada/google-drive.php';
 require_once __DIR__.'/../agenda-privada/drive-oauth.php';
 require_once __DIR__.'/../agenda-privada/drive-resources.php';
 require_once __DIR__.'/../agenda-privada/drive-resource-store.php';
 require_once __DIR__.'/../agenda-privada/google-docs.php';
 $saved=tmiDriveResourceStore();$parent=tmiDriveId($saved['resources']['parent']??'');
 $e=tmiHistoryServerEvidence($id);$replaceEmpty=null;
 if($e!==null){
  $h=$e['history'];$receipt=$e['receipt'];$folder=$e['folder'];$notes=$e['notes'];$pdf=$e['pdf'];
  $prior=$e['previous_empty_folder']??null;
  if($prior!==null){
   if(!is_array($prior)||($prior['empty_verified']??null)!==true||!tmiHistoryPrivate($prior,'application/vnd.google-apps.folder')||($prior['parents']??null)!==[$parent])throw new DomainException('Carpeta anterior no verificada.');
   $replaceEmpty=tmiDriveId($prior['id']??'');
  }
 }else{
 $token=tmiDriveAccess();
 $fields='id,name,mimeType,parents,trashed,shared,driveId,ownedByMe,sha256Checksum';
 $q="name = 'TMI-HISTORY-".$id."' and trashed = false";
 $result=tmiDriveRequest($token,'GET','/files?'.http_build_query(['q'=>$q,'fields'=>'nextPageToken,incompleteSearch,files('.$fields.')','pageSize'=>10,'spaces'=>'drive']));
 if(!empty($result['incompleteSearch'])||!empty($result['nextPageToken'])||count($result['files']??[])>1)throw new DomainException('Recibo ambiguo.');
 $receipt=$result['files'][0]??null;if(!$receipt)return ['status'=>'receipt_not_visible'];
 if(!tmiHistoryPrivate($receipt,'application/vnd.google-apps.document')||count($receipt['parents']??[])!==1)throw new DomainException('Recibo no privado.');
 $get=fn(string $f)=>tmiDriveRequest($token,'GET','/files/'.rawurlencode(tmiDriveId($f)).'?'.http_build_query(['fields'=>$fields]));
 $folder=$get($receipt['parents'][0]);if(!tmiHistoryPrivate($folder,'application/vnd.google-apps.folder')||($folder['parents']??null)!==[$parent])throw new DomainException('Carpeta no autorizada.');
 $doc=tmiDocsRequest($token,tmiDriveId($receipt['id']));$body='';foreach($doc['body']['content']??[] as $b)foreach($b['paragraph']['elements']??[] as $e)$body.=$e['textRun']['content']??'';
 if(strlen($body)>8192||!preg_match('/^TMI_HISTORY_V1_BEGIN\n([^\n]+)\nTMI_HISTORY_V1_END\s*$/D',$body,$m))throw new DomainException('Recibo inválido.');
 $h=json_decode($m[1],true,8,JSON_THROW_ON_ERROR);
 if(($h['folder']??null)!==$folder['id']||($h['case']??null)!==$id||($h['calendar_event']??null)!==($r['google_event']??null))throw new DomainException('Recibo no corresponde.');
 $notes=$get($h['notes']??'');$pdf=$get($h['pdf']??'');
 }
 if(!tmiHistoryValidate($r,$h,$receipt,$folder,$notes,$pdf,$parent))throw new DomainException('Evidencias históricas no confirmadas.');
 return manualStore(function(array &$rows)use($r,$h,$receipt,$replaceEmpty){foreach($rows as &$fresh)if($fresh['id']===$r['id']){
 if(isset($fresh['manual_workflow']['history_receipt']))return ['status'=>'already_registered'];
 $previous=$fresh['drive_job']['folder']??'';
 $relink=!empty($previous)&&$previous!==$h['folder'];
 if($fresh!==$r||isset($fresh['report_review'])||isset($fresh['report_sync'])||
   ($relink&&($previous!==$replaceEmpty||!empty($fresh['drive_job']['documents'])||!empty($fresh['manual_workflow'])||!empty($fresh['document_handoff']))))throw new DomainException('Expediente cambiado; no se sobreescribe.');
 $w=$fresh['manual_workflow']??[];foreach($h['stages'] as $s)$w[$s]=['at'=>time(),'source'=>'historical_receipt'];
 if($relink)$w['previous_folder']=$previous;
 $w['history_receipt']=$receipt['id'];$w['notes_id']=$h['notes'];$w['report_id']=$h['pdf'];$w['mail_ref']=$h['sent_ref'];$w['approval_ref']=$h['approval_ref'];$w['sender']=$h['sender'];$w['pdf_sha256']=$h['pdf_sha256'];
 $fresh['manual_workflow']=$w;$fresh['drive_job']['folder']=$h['folder'];
 if(($fresh['appointment_status']??'scheduled')==='scheduled')$fresh['appointment_status']='completed';
 return ['status'=>'registered'];
 }throw new DomainException('Referencia no encontrada.');});
}

/** Bounded, CLI-only reconciliation of verified private history files. Never sends mail. */
function tmiHistoryServerQueue():array{
 $sum=['registered'=>0,'blocked'=>0];
 if(PHP_SAPI!=='cli'||!tmiPreviewPrivateMode(DIR_PRIVATE,0700))return $sum;
 $paths=glob(DIR_PRIVATE.'/history-verified-*.json',GLOB_NOSORT);
 if(!$paths)return $sum;
 $pending=manualStore(function(array &$rows):array{
  $ids=[];foreach($rows as $r)if(!isset($r['manual_workflow']['history_receipt'])&&is_string($r['id']??null))$ids[$r['id']]=true;
  return $ids;
 });
 $attempts=0;
 foreach($paths as $p){
  if(!preg_match('/^history-verified-([a-f0-9]{24})\.json$/D',basename($p),$m)||!isset($pending[$m[1]]))continue;
  if($attempts++>=5)break;
  try{
   if(tmiHistoryServerEvidence($m[1])===null)continue;
   $out=tmiHistorySync($m[1]);
   if(($out['status']??null)==='registered')$sum['registered']++;
  }catch(Throwable $e){$sum['blocked']++;$sum['reason']=match($e->getMessage()){'Evidencia local no privada.'=>'private_file','Formato histórico inválido.','Evidencia local inválida.','Evidencia local incompleta.'=>'receipt_format','Vuelve a validar los recursos.'=>'drive_configuration','Carpeta anterior no verificada.'=>'previous_folder_not_verified','Evidencias históricas no confirmadas.'=>'evidence_binding','Expediente cambiado; no se sobreescribe.'=>'case_conflict',default=>$e instanceof JsonException?'receipt_json':'dependency_or_storage'};}
 }
 return $sum;
}
