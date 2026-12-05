<?php
declare(strict_types=1);
if (!defined('DIR_PRIVATE')) {http_response_code(404);exit;}
function meetReport(array $s):array {
    if($s['status']!=='drafting'||$s['category']!=='registros'||empty($s['consent']))throw new DomainException('Informe no autorizado');
    $a=$s['analysis'];$birth=tmiNumDate($a['birth']);$date=tmiNumDate($a['date']);
    if($birth>$date||!is_string($a['name'])||trim($a['name'])==='')throw new DomainException('Identidad pendiente');
    $age=$birth->diff($date)->y;
    $warning=is_int($a['stated_age']??null)&&$a['stated_age']!==$age?"Edad mencionada: ".$a['stated_age'].". Edad según la fecha de nacimiento: $age. Confirmar con Ernesto.":'';
    $study=tmiSpiritualPreliminary($a['name'],$a['birth'],$a['date']);
    $report=$study['consultant_report'];
    $themes=$a['themes']??[];
    if(!is_array($themes)||count(array_unique($themes))!==2||count($themes)!==2)throw new DomainException('Selección de temas pendiente');
    // These are draft suggestions; the human reader must review them before approval.
    $prayers=[];
    foreach($themes as $key){
        $theme=tmiPrayerThemes()[$key]??throw new DomainException('Tema desconocido');
        $prayers[]=$theme[0]."\nDivina presencia, acompáñame a ".$theme[1].". Que pueda elegir con libertad y respeto.\n".implode("\n",array_slice($theme,2,3));
    }
    $report['sections'][9]['text']=implode("\n\n",$prayers)."\nPráctica voluntaria durante 21 días consecutivos. Repite cada afirmación tres veces al día.";
    $blocks=[['title','Estudio integral del diseño del alma'],['body',$a['name'].' · '.$date->format('d/m/Y')],
        ['body','Borrador pendiente de revisión de Ernesto.'],['body',$report['disclaimer']]];
    foreach($a['evidence'] as $quote)$blocks[]=['body','Motivo recogido en la sesión: «'.$quote.'»'];
    foreach($report['sections'] as $item){$blocks[]=['heading',$item['number'].'. '.$item['title']];$blocks[]=['body',$item['text']];}
    $blocks[]=['body',$report['signature']];
    return ['warning'=>$warning,'age'=>$age,'blocks'=>$blocks];
}
function meetPdf(array $blocks):string {
    $logo=file_get_contents(__DIR__.'/emblema.jpg');[$width,$height]=getimagesizefromstring($logo);
    $objects=['','', '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        "<< /Type /XObject /Subtype /Image /Width $width /Height $height /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($logo)." >>\nstream\n".$logo."\nendstream"];
    $pageIds=[];$stream='';$y=0;
    $start=function()use(&$stream,&$y){$stream="q 38 0 0 38 44 751 cm /Brand Do Q\nBT /Bold 16 Tf .27 .18 .31 rg 1 0 0 1 94 765 Tm (Tu Mago Interior) Tj ET\n";$y=720;};
    $end=function()use(&$objects,&$pageIds,&$stream){$page=count($objects)+1;$content=$page+1;$pageIds[]="$page 0 R";
        $objects[]="<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 812] /Resources << /Font << /Body 3 0 R /Bold 4 0 R >> /XObject << /Brand 5 0 R >> >> /Contents $content 0 R >>";
        $objects[]='<< /Length '.strlen($stream)." >>\nstream\n".$stream."endstream";};
    $start();
    foreach($blocks as [$style,$text]){
        $bold=$style!=='body';$font=$bold?'Bold':'Body';$size=$bold?14:11;
        if($y<85&&$bold){$end();$start();}
        $text=iconv('UTF-8','Windows-1252//TRANSLIT',$text);
        foreach(explode("\n",wordwrap($text,$bold?45:72,"\n",true)) as $line){
            if($y<50){$end();$start();}
            $escaped=strtr($line,["\\"=>"\\\\","("=>"\\(",")"=>"\\)"]);
            $stream.="BT /$font $size Tf .20 .17 .21 rg 1 0 0 1 45 $y Tm ($escaped) Tj ET\n";$y-=17;
        }
        $y-=8;
    }
    $end();$objects[0]='<< /Type /Catalog /Pages 2 0 R >>';$objects[1]='<< /Type /Pages /Count '.count($pageIds).' /Kids ['.implode(' ',$pageIds).'] >>';
    $bytes="%PDF-1.4\n";$index=[];foreach($objects as $i=>$obj){$index[]=strlen($bytes);$bytes.=($i+1)." 0 obj\n$obj\nendobj\n";}
    $offset=strlen($bytes);$count=count($objects)+1;$bytes.="xref\n0 $count\n0000000000 65535 f \n";
    foreach($index as $i)$bytes.=sprintf("%010d 00000 n \n",$i);
    return $bytes."trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n$offset\n%%EOF\n";
}
