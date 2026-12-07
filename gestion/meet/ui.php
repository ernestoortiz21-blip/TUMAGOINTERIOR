<?php
declare(strict_types=1);
if (!defined('TMI_AGENDA_INTERNAL')){http_response_code(404);exit;}
require_once __DIR__.'/state.php';
function meetAction(string $action,array $post):never {
    tmiReviewAdminRequire();
    $id=tmiDriveId(gs($post['doc']??null));
    $case=gs($post['case']??'manual');
    if($action==='meet_authorize'&&preg_match('/^[a-f0-9]{24}$/D',$case)){
        $manual=manualStore(fn(array &$rows)=>array_values(array_filter($rows,fn($r)=>$r['id']===$case)));
        if(!$manual)tmiLiveLedgerStore(fn(array &$rows)=>tmiLiveFind($rows,$case));
    }
    $bytes=meetStore(function(array &$rows)use($post,$case,$id,$action){
        if(!isset($rows[$id]))throw new DomainException();
        $s=&$rows[$id];if(($post['version']??null)!==$s['version'])throw new DomainException();
        switch($action){
        case 'meet_exclude':
            $s=array_intersect_key($s,array_flip(['id','version','code','detected']));
            $s+=['status'=>'excluded','category'=>'otras','case'=>null];break;
        case 'meet_authorize':
            if(str_starts_with($case,'EXT-')&&!in_array($case,array_column($rows,'case'),true))throw new DomainException();
            if($s['status']==='review'&&isset(MEET_TYPES[$post['category']??''])&&$post['category']!=='revision')
                $s['manual_category']=$post['category'];
            meetAuthorize($s,gs($post['ref']??null),$case,($post['confirmed']??null)==='yes');break;
        case 'meet_pdf':
        case 'meet_approve':
            if(!in_array($s['status'],['approved','pending_approval'],true)||!hash_equals($s['pdf'],gs($post['hash']??null)))throw new DomainException();
            $path=DIR_PRIVATE.'/sesiones-meet/'.$s['pdf'].'.pdf';
            if(!tmiPreviewPrivateMode($path,0600)||hash_file('sha256',$path)!==$s['pdf'])throw new DomainException();
            if($action==='meet_pdf')return file_get_contents($path);
            if(($post['reviewed']??null)!=='yes')throw new DomainException();
            $s['brand_approval']=tmiDocumentBrandAttestation($s['pdf'],($post['reviewed']??null)==='yes',time());$s['status']='approved';$s['approved_at']=time();break;
        default:throw new DomainException();
        }
        return null;
    });
    if(is_string($bytes))tmiReportPdfSendPrivate($bytes,true);
    header('Location: '.gu(['p'=>'sesiones']),true,303);exit;
}
// Names are resolved only for the private, authenticated view and are never copied into Meet storage.
function meetPanelIndexNames(array $records,array $wanted,array &$names):void {
    foreach($records as $record){
        $id=$record['id']??'';
        if(!is_string($id)||!isset($wanted[$id]))continue;
        $name=trim(gs($record['consultant']['name']??null));
        if($name==='')continue;
        if(!array_key_exists($id,$names))$names[$id]=$name;
        elseif($names[$id]!==$name)$names[$id]=null;
    }
}
function meetPanelConsultantName(array $session,array $names):string {
    $case=gs($session['case']??null);
    if(($session['status']??null)==='excluded')return '';
    if(preg_match('/^[a-f0-9]{24}$/D',$case))return $names[$case]??'';
    if(preg_match('/^EXT-[a-f0-9]{24}$/D',$case)
        && in_array($session['status']??null,['pending_approval','approved'],true)
        && ($session['consent']['professional']??false)===true
        && !empty($session['consent']['reference'])
        && ($session['consent']['version']??null)===($session['version']??''))
        return trim(gs($session['analysis']['name']??null));
    return '';
}
function meetPanel(string $csrf):void {
    tmiReviewAdminRequire();$rows=meetStore(fn(&$rows)=>array_reverse($rows));
    $wanted=[];$names=[];
    foreach($rows as $s){
        $case=gs($s['case']??null);
        if(($s['status']??null)!=='excluded'&&preg_match('/^[a-f0-9]{24}$/D',$case))$wanted[$case]=true;
    }
    if($wanted){
        try {
            manualStore(function(array &$records)use($wanted,&$names){meetPanelIndexNames($records,$wanted,$names);});
        } catch(Throwable $e) {}
        try {
            if(is_file(DIR_PRIVATE.'/calendar-live.json'))
                tmiLiveLedgerStore(function(array &$records)use($wanted,&$names){meetPanelIndexNames($records,$wanted,$names);});
        } catch(Throwable $e) {}
    }
    $labels=['pending'=>'Pendiente de consentimiento','authorized'=>'Pendiente de clasificación','excluded'=>'Excluida','review'=>'Revisión manual','classified'=>'Clasificada','drafting'=>'Informe en preparación','metadata_pending'=>'Notas localizadas; pendiente verificar Drive','pending_approval'=>'PDF pendiente de aprobación','approved'=>'PDF aprobado'];
    echo '<h2>Sesiones de Meet</h2>';
    if(!$rows)echo '<p>Todavía no hay notas de Gemini o transcripciones detectadas.</p>';
    foreach($rows as $s){
        $name=meetPanelConsultantName($s,$names);
        echo '<article><strong>'.gh($name!==''?$name:$s['code']).'</strong>';
        if($name!=='')echo '<p>Código: '.gh($s['code']).'</p>';
        echo '<p>'.gh($labels[$s['status']]??'Estado por revisar').' · '.gh(MEET_TYPES[$s['category']]).'</p>';
        if($s['case'])echo '<p>Expediente '.gh($s['case']).'</p>';
        if(!empty($s['warning']))echo '<p class="notice">'.gh($s['warning']).'</p>';
        echo '<form method="post"><input type="hidden" name="csrf" value="'.gh($csrf).'"><input type="hidden" name="doc" value="'.gh($s['id']).'"><input type="hidden" name="version" value="'.gh($s['version']).'">';
        if(in_array($s['status'],['pending','review'],true)){
            if($s['status']==='review'){
                echo '<label>Resolución de Ernesto<select name="category"><option value="revision">Volver a evaluar</option>';
                foreach(MEET_TYPES as $key=>$label)if($key!=='revision')echo '<option value="'.gh($key).'">'.gh($label).'</option>';
                echo '</select></label>';
            }
            echo '<label>Expediente existente o manual para crear uno<input name="case" value="'.gh($s['case']??'manual').'"></label><label>Referencia del consentimiento específico para transcripción, IA y datos sensibles<input name="ref" minlength="5" maxlength="100" required></label><label><input type="checkbox" name="confirmed" value="yes" required> Confirmo que es una sesión profesional autorizada para estos fines y para el análisis con Codex y la lectura desde Google Drive.</label><button name="action" value="meet_authorize">Autorizar análisis</button>';
        }
        if(in_array($s['status'],['pending_approval','approved'],true)){
            echo '<input type="hidden" name="hash" value="'.gh($s['pdf']).'"><button formnovalidate formtarget="_blank" name="action" value="meet_pdf">Abrir PDF privado</button>';
            if($s['status']==='pending_approval')echo '<label><input type="checkbox" required name="reviewed" value="yes"> He verificado identidad, contenido y formato oficial TMI: emblema original, portada violeta y dorada, páginas claras, cabecera, pie y numeración; texto aprobado intacto.</label><button name="action" value="meet_approve">Registrar aprobación</button>';
        }
        if($s['status']!=='excluded')echo '<button formnovalidate name="action" value="meet_exclude">Excluir sesión o retirar autorización</button>';
        echo '</form></article>';
    }
}
