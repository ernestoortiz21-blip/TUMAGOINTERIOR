<?php
declare(strict_types=1);
if(!defined('TMI_AGENDA_INTERNAL')){http_response_code(404);exit;}
function manualStore(callable $fn):mixed{
 $file=DIR_PRIVATE.'/manual-reservations.json';$lock=DIR_PRIVATE.'/manual-reservations.lock';
 if(is_link($file)||is_link($lock))throw new RuntimeException('Almacenamiento inválido');
 $fp=fopen($lock,'c+b');if(!$fp)throw new RuntimeException('Bloqueo');
 try{if(!tmiPreviewPrivateMode($lock,0600)||!flock($fp,LOCK_EX))throw new RuntimeException('Permisos');
 $rows=[];if(is_file($file)){if(!tmiPreviewPrivateMode($file,0600))throw new RuntimeException('Permisos');$rows=json_decode(file_get_contents($file),true,32,JSON_THROW_ON_ERROR);if(!is_array($rows)||!array_is_list($rows))throw new RuntimeException('Registro inválido');}
 $old=$rows;$result=$fn($rows);
 if($old!==$rows){$tmp=tempnam(DIR_PRIVATE,'manual-');if(!$tmp)throw new RuntimeException('Archivo');try{$data=json_encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);if(!chmod($tmp,0600)||file_put_contents($tmp,$data)!==strlen($data)||!rename($tmp,$file))throw new RuntimeException('Escritura');}finally{if(is_file($tmp))unlink($tmp);}}
 return $result;
 }finally{flock($fp,LOCK_UN);fclose($fp);}
}
function manualSave(array $p):string{
 $v=fn($k)=>trim(gs($p[$k]??null));
 $name=$v('name');$birth=$v('birth');$email=$v('email');$phone=$v('phone');$service=$v('service');$zone=$v('zone');$currency=$v('currency');$amount=$v('amount');$method=$v('method');$ref=$v('reference');$meet=$v('meet');$folder=$v('folder');$event=$v('event');$origin=$v('origin');$paid=$v('paid')==='1';
 if($name===''||strlen($name)>200||!isset(SERVICES[$service],TMI_ZONES[$zone])||!in_array($currency,['EUR','COP','USD','GBP'],true)||!in_array($method,['Bancolombia','ABANCA','Wise','PayPal externo','Efectivo','Otro'],true)||!in_array($origin,['Panel','ChatGPT','Otro'],true))throw new DomainException('Datos inválidos');
 if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($phone)>40||strlen($ref)>160||strlen($email)>254)throw new DomainException('Contacto inválido');
 if($service==='tarot'){$birth='';$email='';if($phone==='')throw new DomainException('Teléfono requerido');}
 $b=DateTimeImmutable::createFromFormat('!Y-m-d',$birth);if($service!=='tarot'&&(!$b||$b->format('Y-m-d')!==$birth||$b>new DateTimeImmutable('today')))throw new DomainException('Nacimiento inválido');
 $local=$v('start');$start=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$local,new DateTimeZone($zone));if(!$start||$start->format('Y-m-d\TH:i')!==$local)throw new DomainException('Fecha inválida');
 if(!preg_match('/^[0-9]{1,9}(?:\.[0-9]{1,2})?$/D',$amount))throw new DomainException('Importe inválido');
 $minor=(int)round((float)$amount*100);if($paid&&$minor<=0)throw new DomainException('Importe inválido');
 $paydate=$v('paydate');$pd=DateTimeImmutable::createFromFormat('!Y-m-d',$paydate,new DateTimeZone('Europe/Madrid'));if($paid&&(!$pd||$pd->format('Y-m-d')!==$paydate||$pd>new DateTimeImmutable('today')))throw new DomainException('Fecha de pago inválida');
 if($meet!==''&&!preg_match('~^https://meet\.google\.com/[a-z]{3}-[a-z]{4}-[a-z]{3}$~D',$meet)||$folder!==''&&!preg_match('/^[A-Za-z0-9_-]{10,200}$/D',$folder)||$event!==''&&!preg_match('/^[A-Za-z0-9_-]{5,200}$/D',$event))throw new DomainException('Vínculo inválido');
 $s=$start->getTimestamp();$e=$s+SERVICES[$service][1]*60;
 return manualStore(function(array &$rows)use($name,$birth,$email,$phone,$service,$zone,$currency,$minor,$method,$ref,$meet,$folder,$event,$origin,$paid,$pd,$s,$e){
 foreach($rows as $r){if($event!==''&&($r['google_event']??'')===$event||$ref!==''&&($r['external_reference']??'')===$ref&&($r['payment_method']??'')===$method||$r['start']===$s&&strcasecmp($r['consultant']['name'],$name)===0)throw new DomainException('Reserva ya registrada');if($s<$r['end']&&$e>$r['start'])throw new DomainException('Horario ocupado por otra reserva manual');}
 $id=bin2hex(random_bytes(12));$rows[]=['id'=>$id,'service'=>$service,'start'=>$s,'end'=>$e,'status'=>$paid?'paid':'manual_pending','appointment_status'=>'scheduled','manual'=>true,'origin'=>$origin,'consultant'=>['name'=>$name,'birth'=>$birth,'email'=>$email,'phone'=>$phone,'zone'=>$zone],'price_cents'=>$minor,'currency'=>$currency,'payment_method'=>$method,'external_reference'=>$ref,'paid_at'=>$paid?$pd->getTimestamp():null,'meet'=>$meet,'google_event'=>$event,'drive_job'=>['folder'=>$folder],'created_at'=>time()];return $id;
 });
}
function manualAmount(array $r):string{return number_format($r['price_cents']/100,2,',','.').' '.($r['currency']??'EUR');}
function manualForm(string $csrf):void{$service=gs($_GET['servicio']??null);if(!isset(SERVICES[$service])){echo '<article><h2>¿Qué servicio quieres agendar?</h2>';foreach(SERVICES as $k=>$v)glink($v[0],gu(['p'=>'manual','servicio'=>$k]));echo '</article>';return;} ?>
 <article><h2>Nueva reserva manual</h2><p>Registra un encuentro y su pago externo. Si ya existe en Calendar, introduce su enlace e identificador para vincularlo. Este formulario no crea eventos ni envía correos.</p><form method="post"><input type="hidden" name="csrf" value="<?=gh($csrf)?>">
 <label>Nombre completo<input name="name" required maxlength="200"></label><input type="hidden" name="service" value="<?=gh($service)?>"><h3><?=gh(SERVICES[$service][0])?></h3><?php if($service!=='tarot'):?><label>Fecha de nacimiento<input name="birth" type="date" required></label><label>Correo (opcional)<input name="email" type="email"></label><?php endif;?><label>Teléfono / WhatsApp<input name="phone" type="tel" <?=$service==='tarot'?'required':''?>></label><label>Fecha y hora<input type="datetime-local" name="start" required></label><label>Zona horaria<select name="zone"><?php foreach(TMI_ZONES as $k=>$v):?><option value="<?=gh($k)?>" <?=$k==='Europe/Madrid'?'selected':''?>><?=gh($v)?></option><?php endforeach;?></select></label>
 <label>Importe (sin separador de miles)<input name="amount" type="number" min="0" step="0.01" required></label><label>Moneda<select name="currency"><option>EUR</option><option>COP</option><option>USD</option><option>GBP</option></select></label><label>Método de pago<select name="method"><?php foreach(['Bancolombia','ABANCA','Wise','PayPal externo','Efectivo','Otro'] as $m):?><option><?=gh($m)?></option><?php endforeach;?></select></label><label>Fecha del pago<input name="paydate" type="date" value="<?=date('Y-m-d')?>"></label><?php if($service!=='tarot'):?><label>Referencia del comprobante<input name="reference" maxlength="160"></label><?php endif;?><label>Estado del pago<select name="paid"><option value="1">Recibido y confirmado por administrador</option><option value="0">Pendiente</option></select></label><?php if($service!=='tarot'):?><label>Origen<select name="origin"><option>Panel</option><option>ChatGPT</option><option>Otro</option></select></label><label>Enlace Meet (opcional)<input name="meet" type="url"></label><label>ID evento Calendar (opcional)<input name="event"></label><label>ID carpeta Drive (opcional)<input name="folder"></label><?php else:?><input type="hidden" name="origin" value="Panel"><?php endif;?><button class="primary" name="action" value="manual_save">Guardar reserva manual</button></form></article>
 <?php }

/* Import only explicitly tagged appointments from the owner's authenticated primary calendar.
   No guest-private notes, credentials or numerology inputs are written to source control. */
function manualCalendarImport(array $commercial):int{
 require_once __DIR__.'/../agenda-privada/google-calendar.php';
 $state=tmiGoogleState(fn(array &$d)=>$d);
 if(empty($state['live_events_enabled']))throw new DomainException('Permiso Calendar de eventos propios no disponible');
 $token=tmiGoogleAccess($state);$events=[];$page='';$pages=0;
 do{
  $params=['q'=>'TMI-MANUAL-V1','timeMin'=>gmdate('Y-m-d\TH:i:s\Z',time()-30*86400),'timeMax'=>gmdate('Y-m-d\TH:i:s\Z',time()+366*86400),'singleEvents'=>'true','maxResults'=>100];
  if($page!=='')$params['pageToken']=$page;
  [$status,$data]=tmiGoogleApi('/calendars/primary/events?'.http_build_query($params),'GET',$token);
  if($status!==200||!is_array($data['items']??null))throw new RuntimeException('Calendar no disponible');
  foreach($data['items'] as $ev)$events[]=$ev;
  $page=is_string($data['nextPageToken']??null)?$data['nextPageToken']:'';
 }while($page!==''&&++$pages<10);
 $count=manualStore(function(array &$rows)use($events,$commercial){
  $n=0;
  foreach($events as $ev){
   if(($ev['status']??'')!=='confirmed'||($ev['organizer']['self']??false)!==true)continue;
   $eid=$ev['id']??'';$desc=$ev['description']??'';$title=$ev['summary']??'';
   if(!is_string($eid)||!preg_match('/^[a-zA-Z0-9_-]{5,200}$/D',$eid)||!is_string($desc)||!is_string($title))continue;
   if(!preg_match('/^TMI-MANUAL-V1\| (tarot|registros|umbral)\| (EUR|COP|USD|GBP)\| ([0-9]{1,9}(?:\.[0-9]{1,2})?)\| (Bancolombia|ABANCA|Wise|PayPal externo|Efectivo|Otro)\| (paid|pending)\| (\d{4}-\d{2}-\d{2})$/m',$desc,$m))continue;
   if(!preg_match('/^Tu Mago Interior · [^·]+ · (.+)$/uD',$title,$names))continue;
   $service=$m[1];$name=trim($names[1]);$start=strtotime($ev['start']['dateTime']??'');$end=strtotime($ev['end']['dateTime']??'');
   if(!$start||!$end||$end-$start!==SERVICES[$service][1]*60||$name===''||strlen($name)>200)continue;
   $paydate=DateTimeImmutable::createFromFormat('!Y-m-d',$m[6],new DateTimeZone('Europe/Madrid'));
   if(!$paydate||$paydate->format('Y-m-d')!==$m[6]||($m[5]==='paid'&&($paydate>new DateTimeImmutable('today')||(float)$m[3]<=0)))continue;
   $skip=false;foreach($commercial as $r)if(($r['google_event']??'')===$eid||($r['start']??null)===$start&&strcasecmp($r['consultant']['name']??'',$name)===0){$skip=true;break;}
   if($skip)continue;
   foreach($rows as $r)if(($r['google_event']??'')===$eid||$r['start']===$start&&strcasecmp($r['consultant']['name']??'',$name)===0||$start<$r['end']&&$end>$r['start']){$skip=true;break;}
   if($skip)continue;
   $email='';foreach($ev['attendees']??[] as $a)if(empty($a['self'])&&empty($a['organizer'])&&empty($a['resource'])&&filter_var($a['email']??'',FILTER_VALIDATE_EMAIL)){$email=$a['email'];break;}
   $meet=$ev['hangoutLink']??'';if(!is_string($meet)||!tmiGoogleMeetValid($meet))$meet='';
   $rows[]=['id'=>substr(hash('sha256','calendar-manual:'.$eid),0,24),'service'=>$service,'start'=>$start,'end'=>$end,'status'=>$m[5]==='paid'?'paid':'manual_pending','appointment_status'=>'scheduled','manual'=>true,'origin'=>'ChatGPT','consultant'=>['name'=>$name,'birth'=>'','email'=>$email,'phone'=>'','zone'=>'Europe/Madrid'],'price_cents'=>(int)round((float)$m[3]*100),'currency'=>$m[2],'payment_method'=>$m[4],'external_reference'=>'','paid_at'=>$m[5]==='paid'?$paydate->getTimestamp():null,'meet'=>$meet,'google_event'=>$eid,'drive_job'=>['folder'=>''],'created_at'=>time()];$n++;
  }
  return $n;
 });
 // Discover attached meeting documents for existing and newly imported manual cases.
 $cases=manualStore(fn(array &$rows)=>$rows);$byEvent=[];foreach($cases as $case)if(!empty($case['google_event']))$byEvent[$case['google_event']]=$case;
 foreach($events as $ev){$case=$byEvent[$ev['id']??'']??null;if(!$case)continue;foreach($ev['attachments']??[] as $att)if(is_array($att))meetDiscoverCalendarAttachment($case,$ev,$att);}
 return $count;
}

/* Administrative reconciliation of work completed outside the commercial ledger.
 * Records explicit attestations, not fabricated machine verification or SMTP delivery.
 * All references and personal information remain in private storage.
 */
function manualReconcile(array $post):string{
 $id=gs($post['id']??null);
 if(!preg_match('/^[a-f0-9]{24}$/D',$id)||($post['confirmed']??null)!=='yes')throw new DomainException('Confirma la revisión del expediente.');
 $fields=['preparation'=>'preparation','preliminary'=>'preliminary','session'=>'session','notes'=>'notes','report'=>'report','approval'=>'approval','sent'=>'sent'];
 $refs=[];foreach(['folder','notes_id','report_id'] as $k){$v=trim(gs($post[$k]??null));if($v!==''&&!preg_match('/^[A-Za-z0-9_-]{10,200}$/D',$v))throw new DomainException('Identificador de Drive inválido.');$refs[$k]=$v;}
 $mail=trim(gs($post['mail_ref']??null));if($mail!==''&&!preg_match('/^[A-Za-z0-9._@<>-]{5,240}$/D',$mail))throw new DomainException('Referencia de correo inválida.');
 return manualStore(function(array &$rows)use($id,$post,$fields,$refs,$mail){
  foreach($rows as &$r){if($r['id']!==$id)continue;
   if($r['service']!=='registros'||$r['status']!=='paid')throw new DomainException('Expediente no aplicable.');
   $w=$r['manual_workflow']??[];
   foreach($fields as $key=>$field)if(($post[$key]??null)==='yes')$w[$field]=['at'=>time(),'source'=>'administrator_attested'];
   if(isset($w['session'])&&($r['end']??PHP_INT_MAX)>time())throw new DomainException('La sesión aún no ha terminado.');
   if(isset($w['notes'])&&$refs['notes_id']===''&&empty($w['notes_id']))throw new DomainException('Identifica las notas originales.');
   if(isset($w['sent'])&&(!isset($w['approval'],$w['report'])||($mail===''&&empty($w['mail_ref']))))throw new DomainException('La entrega necesita informe, aprobación y referencia de correo.');
   if($refs['folder']!=='')$r['drive_job']['folder']=$refs['folder'];
   foreach(['notes_id','report_id'] as $k)if($refs[$k]!=='')$w[$k]=$refs[$k];
   if($mail!=='')$w['mail_ref']=$mail;
   if(isset($w['session'])&&($r['appointment_status']??'scheduled')==='scheduled')$r['appointment_status']='completed';
   $r['manual_workflow']=$w;return $id;
  }throw new DomainException('Reserva no encontrada.');
 });
}
function manualWorkflow(array $r,array $meetRows=[]):array{
 $w=$r['manual_workflow']??[];$linked=[];
 foreach($meetRows as $s)if(($s['case']??null)===$r['id']&&($s['status']??'')!=='excluded')$linked[]=$s;
 $notesDetected=(bool)$linked;
 $labels=['preparation'=>'Autorización de preparación registrada','preliminary'=>'Preliminar registrado','session'=>'Sesión realizada','notes'=>'Notas de sesión verificadas','report'=>'Informe preparado para revisión','approval'=>'PDF definitivo aprobado','sent'=>'Correo final enviado'];
 $steps=[];foreach($labels as $key=>$label){$done=isset($w[$key]);if($key==='session')$done=$done||($r['appointment_status']??'')==='completed';$steps[]=['key'=>$key,'label'=>$label,'done'=>$done,'detail'=>$done?(isset($w[$key])?'Confirmado por administrador':'Registrado'):($key==='notes'&&$notesDetected?'Notas localizadas; verificación pendiente':'Pendiente de registro')];}
 return ['steps'=>$steps,'notes_detected'=>$notesDetected,'sent'=>isset($w['sent']),'status'=>isset($w['sent'])?'Envío registrado (confirmación de recepción no disponible)':(isset($w['approval'])?'PDF aprobado; envío pendiente':(isset($w['report'])?'Informe preparado; aprobación pendiente':($notesDetected?'Notas localizadas; verificación pendiente':'Seguimiento pendiente de registro')))];
}
function manualReconcileForm(array $r,string $csrf):void{
 if($r['service']!=='registros'||$r['status']!=='paid')return;$w=$r['manual_workflow']??[];
 echo '<details><summary>Conciliar trabajo ya realizado fuera del panel</summary><p>Registra únicamente etapas comprobadas. Esta acción no genera ni envía documentos.</p><form method="post"><input type="hidden" name="csrf" value="'.gh($csrf).'"><input type="hidden" name="id" value="'.gh($r['id']).'">';
 foreach(manualWorkflow($r)['steps'] as $step)if(!$step['done'])echo '<label><input style="width:auto" type="checkbox" name="'.gh($step['key']).'" value="yes"> '.gh($step['label']).'</label>';
 foreach(['folder'=>'ID carpeta privada Drive','notes_id'=>'ID notas originales','report_id'=>'ID informe final en Drive (si archivado)','mail_ref'=>'Referencia del correo final enviado'] as $k=>$label){$value=$k==='folder'?($r['drive_job']['folder']??''):($w[$k]??'');echo '<label>'.gh($label).'<input name="'.gh($k).'" value="'.gh($value).'"></label>';}
 echo '<label><input style="width:auto" type="checkbox" name="confirmed" value="yes" required> Confirmo que las etapas seleccionadas corresponden a este consultante y están verificadas.</label><button name="action" value="manual_reconcile">Guardar seguimiento comprobado</button></form></details>';
}
