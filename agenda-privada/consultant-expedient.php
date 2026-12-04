<?php
declare(strict_types=1);
// Draft: invoke only from a gated administrative worker with a verified ledger record.
if(!defined('DIR_PRIVATE')||!function_exists('tmiDriveRequest')){http_response_code(404);exit;}
function tmiExpedientTemplates(string $service):array{
 return match($service){
 'tarot','umbral'=>['01'=>'Ficha y consentimiento','04'=>'Diario de sesión','07'=>'Revisión y seguimiento'],
 'registros'=>['01'=>'Ficha y consentimiento','02'=>'Estudio numerológico privado','03'=>'Informe preliminar','04'=>'Transcripción y diario de sesión','06'=>'Oraciones y afirmaciones','07'=>'Revisión y seguimiento'],
 default=>throw new DomainException('Servicio desconocido.')};
}
function tmiExpedientLookup(string $token,string $parent,string $key,?string $slot=null):?array{
 tmiDriveId($parent);
 if(!preg_match('/^TMI-[a-f0-9]{24}$/D',$key)||($slot!==null&&!preg_match('/^0[1-7]$/D',$slot)))throw new DomainException('Referencia inválida.');
 $q="'".$parent."' in parents and trashed = false and appProperties has { key='tmi_ref' and value='".$key."' }";
 if($slot!==null)$q.=" and appProperties has { key='tmi_slot' and value='".$slot."' }";
 else $q.=" and mimeType = 'application/vnd.google-apps.folder'";
 $r=tmiDriveRequest($token,'GET','/files?'.http_build_query(['q'=>$q,'fields'=>'nextPageToken,incompleteSearch,files(id,name,mimeType,parents,appProperties)','pageSize'=>100,'spaces'=>'drive']));
 if(($r['incompleteSearch']??false)||!empty($r['nextPageToken'])||!is_array($r['files']??null)||count($r['files'])>1)throw new DomainException('Búsqueda Drive ambigua; revisión manual.');
 $f=$r['files'][0]??null;
 if($f!==null)tmiDriveId($f['id']??'');
 return $f;
}
// Produces a plan, deliberately performs no writes. An eventual worker must persist
// an attempt marker before every remote write and reconcile ambiguous results.
function tmiExpedientPlan(string $token,array $r,string $parent,array $templateIds):array{
 $key=tmiDriveExpedientKey($r);$slots=tmiExpedientTemplates($r['service']??'');
 foreach($slots as $slot=>$name)tmiDriveId($templateIds[$slot]??'');
 $folder=tmiExpedientLookup($token,$parent,$key);$plan=[];
 foreach($slots as $slot=>$name){
  $old=$folder===null?null:tmiExpedientLookup($token,$folder['id'],$key,$slot);
  if($old!==null&&($old['mimeType']??null)!=='application/vnd.google-apps.document')throw new DomainException('Documento inesperado.');
  $plan[$slot]=['template'=>$templateIds[$slot],'name'=>$name,'existing'=>$old['id']??null];
 }
 return ['reference'=>$key,'parent'=>$parent,'folder'=>$folder['id']??null,'documents'=>$plan];
}
