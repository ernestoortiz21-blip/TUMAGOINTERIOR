<?php
declare(strict_types=1);
// Public brand asset only; no session, private files or user information.
ini_set('display_errors','0');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=86400');
$size=match($_GET['size']??'180'){'192'=>192,'512'=>512,default=>180};
$source=__DIR__.'/../assets/tmi-emblema-original.webp';
if(!function_exists('imagecreatefromwebp')||!function_exists('imagepng')||!is_file($source)){
 header('Location: /assets/tmi-emblema-original.webp',true,302);exit;
}
$logo=@imagecreatefromwebp($source);
if(!$logo){header('Location: /assets/tmi-emblema-original.webp',true,302);exit;}
$canvas=imagecreatetruecolor($size,$size);
$bg=imagecolorallocate($canvas,245,242,235);imagefill($canvas,0,0,$bg);
$w=imagesx($logo);$h=imagesy($logo);$scale=($size*0.78)/max($w,$h);
$dw=max(1,(int)round($w*$scale));$dh=max(1,(int)round($h*$scale));
imagecopyresampled($canvas,$logo,(int)(($size-$dw)/2),(int)(($size-$dh)/2),0,0,$dw,$dh,$w,$h);
header('Content-Type: image/png');imagepng($canvas);
