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
