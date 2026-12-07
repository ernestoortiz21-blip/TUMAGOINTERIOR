<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
define('DIR_PRIVATE',sys_get_temp_dir());
foreach(['google-drive','numerology','spiritual-draft','session-processing','prayer-draft'] as $m)require __DIR__.'/../agenda-privada/'.$m.'.php';
require __DIR__.'/../gestion/meet/state.php';require __DIR__.'/../gestion/meet/report.php';
function check($v){if(!$v)throw new RuntimeException('Fallo en línea '.debug_backtrace()[0]['line']);}
$f=['id'=>'doc-ficticio-123','name'=>'abc-defg-hij (2026-12-05 19:52) - Transcript','modifiedTime'=>'2026-12-05T19:00:00Z'];$rows=[];
check(meetDiscover($rows,$f));check(!meetDiscover($rows,$f));$s=$rows[$f['id']];
$touch=0;
try{meetRun($s,function()use(&$touch){$touch++;},fn()=>[]);throw new LogicException();}catch(DomainException $e){}
check($touch===0);$excluded=$s;$excluded['status']='excluded';check(!meetPermit($excluded));
meetAuthorize($s,'TEST-ONLY-001','manual',true);check(meetPermit($s)&&str_starts_with($s['case'],'EXT-'));
$text='Sol Ejemplo nació el 16 de octubre del 2000. Quiero explorar mi propósito y mis vínculos.';
$a=['category'=>'registros','clear_intent'=>true,'evidence'=>['Quiero explorar mi propósito y mis vínculos.'],'name'=>'Sol Ejemplo','birth'=>'2000-10-16','birth_evidence'=>'16 de octubre del 2000','stated_age'=>22,'themes'=>['limites','proposito']];
foreach(array_keys(MEET_TYPES) as $category){
 $out=meetRun($s,fn()=>$text,fn()=>array_replace($a,['category'=>$category]));
 check($out['category']===$category);
 if($category!=='registros')check(!isset($out['analysis']));
}
check(meetRun($s,fn()=>$text,fn()=>array_replace($a,['clear_intent'=>false]))['status']==='review');
check(meetRun($s,fn()=>$text,fn()=>array_replace($a,['evidence'=>['Una cita inventada.']]))['status']==='review');
$r=meetReport(meetRun($s,fn()=>$text,fn()=>$a));check($r['age']===26&&str_contains($r['warning'],'22'));
check(count(array_filter($r['blocks'],fn($v)=>$v[0]==='heading'))===10);
$b=meetPdf($r['blocks']);check(str_starts_with($b,'%PDF-')&&str_contains($b,'/Brand Do')&&substr_count($b,'Divina presencia')===2&&!str_contains($b,'numerolog'));
$rows[$f['id']]=$s;check(meetDiscover($rows,array_replace($f,['modifiedTime'=>'2026-12-06T00:00:00Z'])));check(!meetPermit($rows[$f['id']]));
echo "Privacidad, seis estados de clasificación, ambigüedad, edad, informe privado y revocación por cambio: OK\n";

define('TMI_AGENDA_INTERNAL',true);
require __DIR__.'/../gestion/meet/ui.php';
function gs(mixed $v):string{return is_string($v)?$v:'';}
$known=str_repeat('a',24);$other=str_repeat('b',24);$names=[];
meetPanelIndexNames([
 ['id'=>$known,'consultant'=>['name'=>'  Ángela Ejemplo  ']],
 ['id'=>$other,'consultant'=>['name'=>'Persona ajena']],
],[$known=>true],$names);
check($names===[$known=>'Ángela Ejemplo']);
check(meetPanelConsultantName(['status'=>'metadata_pending','case'=>$known],$names)==='Ángela Ejemplo');
check(meetPanelConsultantName(['status'=>'excluded','case'=>$known],$names)==='');
check(meetPanelConsultantName(['status'=>'pending','case'=>$other],$names)==='');
meetPanelIndexNames([['id'=>$known,'consultant'=>['name'=>'Nombre en conflicto']]],[$known=>true],$names);
check(meetPanelConsultantName(['status'=>'metadata_pending','case'=>$known],$names)==='');
$ext=meetRun($s,fn()=>$text,fn()=>$a);
check(meetPanelConsultantName($ext,[])==='');
$ext['status']='pending_approval';
check(meetPanelConsultantName($ext,[])==='Sol Ejemplo');
$ext['status']='approved';
check(meetPanelConsultantName($ext,[])==='Sol Ejemplo');
$ext['version']='changed';
check(meetPanelConsultantName($ext,[])==='');
echo "Identidad en tarjetas privadas: vínculo exacto, consentimiento vigente y fallback seguro: OK\n";
