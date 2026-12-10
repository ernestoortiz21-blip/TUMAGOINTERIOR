<?php
declare(strict_types=1);
// Comment data and moderation tokens remain outside the public web root.
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
const SITE='https://tumagointerior.es';
function reply(array $v,int $code=200): void {http_response_code($code);header('Content-Type: application/json; charset=UTF-8');echo json_encode($v,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);exit;}
function e(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function cfg():array{
 $dir=realpath(__DIR__.'/../../.tmi-newsletter');$root=realpath(__DIR__.'/..');
 if(!$dir||!$root||$dir===$root||strpos($dir,$root.DIRECTORY_SEPARATOR)===0||!is_writable($dir))throw new RuntimeException('Private storage unavailable');
 $c=json_decode((string)file_get_contents($dir.'/config.json'),true,16,JSON_THROW_ON_ERROR);
 if(!is_array($c)||!filter_var($c['sender']??'',FILTER_VALIDATE_EMAIL)||!preg_match('/@tumagointerior\.es$/i',$c['sender'])||!filter_var($c['privacy_email']??'',FILTER_VALIDATE_EMAIL)||!preg_match('/^[a-f0-9]{64}$/i',$c['secret']??''))throw new RuntimeException('Configuration unavailable');
 $c['dir']=$dir;return $c;
}
function state(array $c,callable $fn){
 $lock=fopen($c['dir'].'/comments.lock','c+');if(!$lock)throw new RuntimeException('Lock unavailable');
 chmod($c['dir'].'/comments.lock',0600);$tmp=null;
 try{
  if(!flock($lock,LOCK_EX))throw new RuntimeException('Lock unavailable');
  $path=$c['dir'].'/comments.json';
  $s=is_file($path)?json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR):['comments'=>[],'rates'=>[]];
  if(!is_array($s)||!is_array($s['comments']??null)||!is_array($s['rates']??null))throw new RuntimeException('Invalid state');
  $before=$s;$now=time();
  foreach($s['rates'] as $k=>$times){$s['rates'][$k]=array_values(array_filter($times,fn($t)=>$t>$now-86400));if(!$s['rates'][$k])unset($s['rates'][$k]);}
  foreach($s['comments'] as $id=>$row)if($row['status']==='pending'&&$row['date']<$now-30*86400)unset($s['comments'][$id]);
  $out=$fn($s);
  if($s!==$before){$tmp=tempnam($c['dir'],'comments-');if(!$tmp||!chmod($tmp,0600)||file_put_contents($tmp,json_encode($s,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))===false||!rename($tmp,$path))throw new RuntimeException('Write unavailable');$tmp=null;}
  return $out;
 }finally{if($tmp&&is_file($tmp))unlink($tmp);flock($lock,LOCK_UN);fclose($lock);}
}
function slug($s):string{
 if(!is_string($s)||!preg_match('/^[a-z0-9][a-z0-9-]{0,119}$/D',$s)||!is_file(__DIR__.'/'.$s.'/index.html'))reply(['ok'=>false,'message'=>'Lectura no encontrada.'],404);
 return $s;
}
function page(string $title,string $body,int $code=200):void{
 http_response_code($code);header('Content-Type: text/html; charset=UTF-8');
 echo '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.e($title).'</title><link rel="stylesheet" href="/assets/blog.css"><main class="article"><h1>'.e($title).'</h1>'.$body.'<p><a href="/blog/">Volver al blog</a></p></main></html>';exit;
}
try{
 $c=cfg();$method=$_SERVER['REQUEST_METHOD']??'GET';$action=$_GET['action']??'list';
 if($action==='moderate'){
  $token=$_POST['token']??$_GET['token']??'';
  if(!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token))page('Enlace no válido','<p>El enlace no está disponible.</p>',404);
  $hash=hash('sha256',$token);
  $row=state($c,function(&$s)use($hash,$method){
   foreach($s['comments'] as $id=>$r){if(!hash_equals($r['token'],$hash))continue;
    if($method==='POST'){
     $choice=$_POST['choice']??'';
     if($choice==='approve'){$s['comments'][$id]['status']='approved';return $s['comments'][$id];}
     if($choice==='delete'){unset($s['comments'][$id]);return ['status'=>'deleted'];}
    }return $r;
   }return null;
  });
  if(!$row)page('Comentario no disponible','<p>Ya no existe o ha caducado.</p>',404);
  if($method==='POST')page('Moderación actualizada','<p>'.($row['status']==='deleted'?'Comentario eliminado.':'Comentario publicado.').'</p>');
  page('Moderar reflexión','<p><strong>'.e($row['name']).'</strong> · '.e($row['slug']).'</p><p>'.nl2br(e($row['text'])).'</p><p>Estado: '.($row['status']==='approved'?'Publicado':'Pendiente').'</p><form method="post" action="/blog/comments.php?action=moderate"><input type="hidden" name="token" value="'.e($token).'"><button class="btn" name="choice" value="approve">Aprobar y publicar</button> <button class="btn" name="choice" value="delete">Eliminar</button></form>');
 }
 if($method==='GET'&&$action==='list'){
  $slug=slug($_GET['post']??null);
  $items=state($c,function(&$s)use($slug){$out=[];foreach($s['comments'] as $r)if($r['slug']===$slug&&$r['status']==='approved')$out[]=['name'=>$r['name'],'text'=>$r['text'],'date'=>gmdate('Y-m-d',$r['date'])];return array_slice(array_reverse($out),0,100);});
  reply(['ok'=>true,'comments'=>$items]);
 }
 if($method!=='POST'||$action!=='submit')reply(['ok'=>false,'message'=>'Método no permitido.'],405);
 if(isset($_SERVER['HTTP_ORIGIN'])&&!in_array($_SERVER['HTTP_ORIGIN'],[SITE,'https://www.tumagointerior.es'],true))reply(['ok'=>false,'message'=>'Solicitud no válida.'],403);
 if((int)($_SERVER['CONTENT_LENGTH']??0)>16000)reply(['ok'=>false,'message'=>'Mensaje demasiado largo.'],413);
 $slug=slug($_POST['post']??null);$name=$_POST['name']??'';$text=$_POST['reflection']??'';
 if(!is_string($name)||!is_string($text)||!empty($_POST['website'])||($_POST['consent']??'')!=='yes')reply(['ok'=>false,'message'=>'Revisa los campos y acepta la publicación.'],422);
 $name=trim($name);$text=trim($text);if($name==='')$name='Anónimo';
 if(!preg_match('//u',$name)||!preg_match('//u',$text)||strlen($name)>240||strlen($text)>6000||preg_match('/[\r\n]/',$name)||strlen($text)<3)reply(['ok'=>false,'message'=>'Escribe una reflexión válida (máximo 1500 caracteres).'],422);
 if(function_exists('mb_strlen')&&(mb_strlen($name,'UTF-8')>60||mb_strlen($text,'UTF-8')>1500))reply(['ok'=>false,'message'=>'Revisa la longitud del nombre o la reflexión.'],422);
 $key=hash_hmac('sha256','comments|'.($_SERVER['REMOTE_ADDR']??'unknown'),$c['secret']);$token=bin2hex(random_bytes(32));
 $saved=state($c,function(&$s)use($slug,$name,$text,$key,$token){
  $now=time();$times=$s['rates'][$key]??[];
  if(count($times)>=3||count($s['comments'])>=10000)return false;
  $recent=0;foreach($s['rates'] as $ts)$recent+=count($ts);if($recent>=40)return false;
  $s['rates'][$key][]=$now;$id=bin2hex(random_bytes(16));
  $s['comments'][$id]=['slug'=>$slug,'name'=>$name,'text'=>$text,'date'=>$now,'status'=>'pending','token'=>hash('sha256',$token)];return true;
 });
 if(!$saved)reply(['ok'=>false,'message'=>'Se ha alcanzado el límite de envíos. Inténtalo más tarde.'],429);
 $body="Nueva reflexión pendiente en Tu Mago Interior.\n\nLectura: ".SITE.'/blog/'.$slug."/";
 $body.="\n\nRevisa, aprueba o elimina la reflexión aquí:\n".SITE.'/blog/comments.php?action=moderate&token='.$token."\n\nNo compartas este enlace privado.";
 $headers=['From'=>'Tu Mago Interior <'.$c['sender'].'>','MIME-Version'=>'1.0','Content-Type'=>'text/plain; charset=UTF-8','Content-Transfer-Encoding'=>'base64'];
 $sent=false;try{$sent=@mail($c['privacy_email'],'Nueva reflexion pendiente',chunk_split(base64_encode($body)),$headers);}catch(Throwable $err){}
 if(!$sent){
  state($c,function(&$s)use($token){$hash=hash('sha256',$token);foreach($s['comments'] as $id=>$row)if($row['status']==='pending'&&hash_equals($row['token'],$hash)){unset($s['comments'][$id]);break;}});
  error_log('TMI comments: moderation email delivery failed');
  reply(['ok'=>false,'message'=>'No pudimos registrar tu reflexión en este momento. Inténtalo más tarde.'],503);
 }
 reply(['ok'=>true,'message'=>'Gracias por compartir tu reflexión. Queda pendiente de revisión antes de publicarse.']);
}catch(Throwable $err){error_log('TMI comments: '.$err->getMessage());reply(['ok'=>false,'message'=>'El espacio de reflexiones no está disponible en este momento. Inténtalo más tarde.'],503);}
