<?php
declare(strict_types=1);
// Only render within an authenticated, dedicated view.
if(!defined('DIR_PRIVATE')||!function_exists('tmiDriveResourceStore')){http_response_code(404);exit;}
function tmiPickerConfig():array{
 $file=DIR_PRIVATE.'/drive-picker.json';
 if(is_link($file)||!tmiPreviewPrivateMode($file,0600))throw new DomainException('Configuración Picker pendiente.');
 $raw=file_get_contents($file,false,null,0,4097);
 if(!is_string($raw)||strlen($raw)>4096)throw new DomainException('Configuración Picker inválida.');
 $c=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
 if(!is_string($c['project_number']??null)||!preg_match('/^[0-9]{6,20}$/D',$c['project_number'])||!is_string($c['browser_key']??null)||!preg_match('/^[A-Za-z0-9_-]{20,100}$/D',$c['browser_key']))throw new DomainException('Configuración Picker inválida.');
 return $c;
}
function tmiPickerRender(string $csrf):void{
 if(session_status()!==PHP_SESSION_ACTIVE||!tmiAdminSessionFresh($_SESSION,time())){http_response_code(403);return;}
 echo '<section class="admin"><h2>Vinculación documental</h2><p>Selecciona los originales privados. No se modificarán sus contenidos.</p>';
 try{
 $cfg=tmiPickerConfig();$saved=tmiDriveResourceStore();$token=tmiDriveAccess();
 echo '<div id="tmi-picker-config" hidden data-app-id="'.tmiPreviewH($cfg['project_number']).'" data-api-key="'.tmiPreviewH($cfg['browser_key']).'" data-token="'.tmiPreviewH($token).'"></div>';
 echo '<form method="post" action="?step=drive-picker" id="tmi-picker-form"><input type="hidden" name="csrf" value="'.$csrf.'">';
 foreach(tmiDriveResourceSlots() as $slot=>$label){
 $slot=(string)$slot;$id=$saved['resources'][$slot]??'';
 echo '<p><strong>'.tmiPreviewH($label).'</strong> · <span data-label="'.$slot.'">'.($id!==''?'Selección guardada':'Sin seleccionar').'</span></p><input type="hidden" name="resource['.$slot.']" value="'.tmiPreviewH($id).'"><button type="button" class="secondary" data-slot="'.$slot.'" disabled>Seleccionar</button>';
 }
 echo '<p id="tmi-picker-status" role="status">Cargando selector…</p><label><input type="checkbox" name="reviewed" value="1" required> Confirmo que los siete recursos son los originales privados correctos.</label><button class="primary" name="action" value="drive_resources_save">Validar y guardar</button></form>';
 echo '<script defer src="https://apis.google.com/js/api.js"></script><script defer src="/agenda-privada/drive-picker.js"></script>';
 }catch(Throwable $e){echo '<p>Selector no disponible. Revisa la autorización y la configuración privada de Picker.</p>';}
 echo '<p><a href="?step=drive">Volver a Google Drive</a></p></section>';
}
