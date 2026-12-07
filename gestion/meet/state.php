<?php
declare(strict_types=1);
if (!defined('DIR_PRIVATE')) { http_response_code(404); exit; }

const MEET_TYPES = ['registros'=>'Registros Akáshicos','tarot'=>'Tarot','umbral'=>'El Umbral','escuela'=>'Escuela espiritual','otras'=>'Otras reuniones','revision'=>'Sin clasificar'];
function meetStore(callable $fn):mixed {
    if (!tmiPreviewPrivateMode(DIR_PRIVATE,0700)) throw new RuntimeException('Directorio privado no disponible');
    $dir=DIR_PRIVATE.'/sesiones-meet';
    $mask=umask(0077);
    try {
        if (!is_dir($dir) && !@mkdir($dir,0700) && !is_dir($dir)) throw new RuntimeException('Directorio no disponible');
        if (!tmiPreviewPrivateMode($dir,0700)) throw new RuntimeException('Permisos privados incorrectos');
        $lock=$dir.'/registro.lock';
        if (is_link($lock)) throw new RuntimeException('Bloqueo no válido');
        $fp=fopen($lock,'c+b');
        if (!$fp) throw new RuntimeException('Bloqueo no disponible');
        try {
            if (!tmiPreviewPrivateMode($lock,0600)||!flock($fp,LOCK_EX)) throw new RuntimeException('Bloqueo no disponible');
            $file=$dir.'/registro.json';
            if (is_link($file)||(file_exists($file)&&!tmiPreviewPrivateMode($file,0600))) throw new RuntimeException('Archivo no válido');
            $rows=is_file($file)?json_decode(file_get_contents($file),true,64,JSON_THROW_ON_ERROR):[];
            $before=$rows;$result=$fn($rows);
            if ($before!==$rows) {
                $json=json_encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
                $tmp=tempnam($dir,'registro-');
                try {
                    if (file_put_contents($tmp,$json)!==strlen($json)||!rename($tmp,$file)) throw new RuntimeException('Registro no guardado');
                } finally { if (is_file($tmp)) unlink($tmp); }
            }
            return $result;
        } finally { fclose($fp); }
    } finally { umask($mask); }
}
// The scanner accepts metadata only. A changed source invalidates consent and any prior output.
function meetDiscover(array &$rows,array $f):bool {
    $id=tmiDriveId($f['id']);$version=$f['modifiedTime']??'';
    if (!is_string($version)||strtotime($version)===false) throw new DomainException('Versión ausente');
    preg_match('/\b([a-z]{3}-[a-z]{4}-[a-z]{3})\b/i',$f['name'],$m);
    if (
        !preg_match('/transcri(?:pt|p[cç]|pci)|notas de gemini|notes by gemini|gemini notes/iu',$f['name'])) return false;
    if (isset($rows[$id]) && ($rows[$id]['version']===$version||$rows[$id]['status']==='excluded')) return false;
    preg_match('~\b(20[0-9]{2})[-/]([0-9]{2})[-/]([0-9]{2})\b~',$f['name'],$date);
    if(isset($rows[$id]) && strtotime($version)<strtotime($rows[$id]['version']))return false;
    $rows[$id]=['meeting_date'=>isset($date[3])?implode('-',array_slice($date,1,3)):null,'id'=>$id,'code'=>isset($m[1])?strtolower($m[1]):'Meet '.substr(hash('sha256',$id),0,8),'version'=>$version,'status'=>'pending','category'=>'revision',
        'case'=>$rows[$id]['case']??null,'detected'=>time()];
    return true;
}
function meetPermit(array $s):bool {
    return $s['status']==='authorized' && ($s['consent']['version']??null)===$s['version']
        && ($s['consent']['professional']??false)===true && !empty($s['consent']['reference']);
}
function meetAuthorize(array &$s,string $reference,string $case,bool $confirmed):void {
    if (!$confirmed||!in_array($s['status'],['pending','review'],true)||!preg_match('/^[\w.-]{5,100}$/D',$reference)
        ||!preg_match('/^(?:manual|[a-f0-9]{24}|EXT-[a-f0-9]{24})$/D',$case)) throw new DomainException('Confirma expediente y consentimiento profesional');
    $s['case']=$case==='manual'?($s['case']??'EXT-'.bin2hex(random_bytes(12))):$case;
    $s['consent']=['reference'=>$reference,'professional'=>true,'version'=>$s['version'],'at'=>time()];
    $s['status']='authorized';
}
function meetBirthEvidence(string $evidence):?string {
    $months=explode(' ','enero febrero marzo abril mayo junio julio agosto septiembre octubre noviembre diciembre');
    if(preg_match('/^(\d{1,2}) de ([a-z]+) del? (\d{4})$/iu',trim($evidence),$d)){
        $month=array_search(strtolower($d[2]),$months,true);
        return $month===false?null:sprintf('%04d-%02d-%02d',$d[3],$month+1,$d[1]);
    }
    if(preg_match('~^(\d{1,2})/(\d{1,2})/(\d{4})$~',trim($evidence),$d))return sprintf('%04d-%02d-%02d',$d[3],$d[2],$d[1]);
    return preg_match('/^\d{4}-\d{2}-\d{2}$/D',$evidence)?$evidence:null;
}
function meetRun(array $s,callable $read,callable $classify):array {
    if (!meetPermit($s)) throw new DomainException('Falta autorización vigente');
    $text=$read($s);
    if (!is_string($text)||trim($text)===''||strlen($text)>180000) throw new DomainException('Fuente requiere revisión');
    $a=$classify($text);
    if (!is_array($a)||!isset(MEET_TYPES[$a['category']??''])) throw new DomainException('Clasificación inválida');
    $quotes=$a['evidence']??[];
    $verified=is_array($quotes)&&count($quotes)>0&&count($quotes)<=4;
    foreach ((array)$quotes as $quote) $verified=$verified&&is_string($quote)&&strlen(trim($quote))>=10&&str_contains($text,$quote);
    if (!$verified||($a['clear_intent']??false)!==true) $a['category']='revision';
    if(isset($s['manual_category'])&&$a['category']!=='otras')$a['category']=$verified?$s['manual_category']:'revision';
    $s['category']=$a['category'];
    $s['status']=$a['category']==='registros'?'drafting':($a['category']==='revision'?'review':'classified');
    if ($a['category']==='registros') {
        $s['analysis']=array_intersect_key($a,array_flip(['name','birth','stated_age','date','evidence','purpose','themes']));
        $s['analysis']['date']=$s['meeting_date']??null;
        if(!is_string($a['name']??null)||!str_contains($text,$a['name'])||empty($s['meeting_date'])
            ||!is_string($a['birth_evidence']??null)||strlen(trim($a['birth_evidence']))<6||!str_contains($text,$a['birth_evidence'])||meetBirthEvidence($a['birth_evidence'])!==($a['birth']??null)){
            $s['status']='review';$s['warning']='Identidad o nacimiento sin evidencia suficiente.';
        }
        $s['source_hash']=hash('sha256',$text);
    }
    return $s;
}

/* Calendar attachments provide a verified meeting-to-case mapping without reading notes. */
function meetDiscoverCalendarAttachment(array $case,array $event,array $attachment):bool{
 if(($case['service']??null)!=='registros')return false;
 if(($event['organizer']['self']??false)!==true||!empty($event['guestsCanModify'])||($event['status']??'')!=='confirmed'||($case['google_event']??'')!==($event['id']??null)||($case['end']??PHP_INT_MAX)>time())return false;
 if(($attachment['mimeType']??'')!=='application/vnd.google-apps.document'||!preg_match('/notas de gemini|notes by gemini|gemini notes|transcri(?:pt|p[cç]|pci)/iu',$attachment['title']??''))return false;
 $id=$attachment['fileId']??'';if(!is_string($id)||!preg_match('/^[A-Za-z0-9_-]{10,200}$/D',$id))return false;
 // Calendar event timestamp is discovery evidence, not the document revision.
 // An actual Drive revision must be obtained before content authorization.
 return meetStore(function(array &$rows)use($case,$id,$event){
  if(isset($rows[$id])){if(empty($rows[$id]['case'])&&in_array($rows[$id]['status'],['pending','review'],true)){$rows[$id]['case']=$case['id'];return true;}return false;}
  $rows[$id]=['id'=>$id,'version'=>'calendar-metadata-only','code'=>'Meet '.substr(hash('sha256',$id),0,8),'meeting_date'=>date('Y-m-d',$case['start']),'status'=>'metadata_pending','category'=>$case['service'],'case'=>$case['id'],'detected'=>time(),'warning'=>'Notas localizadas en Calendar. Pendiente verificar la versión de Drive y el consentimiento antes del análisis.'];
  return true;
 });
}
