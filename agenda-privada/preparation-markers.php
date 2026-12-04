<?php
declare(strict_types=1);
// Pure mapping from preparation plan to the two versioned template contracts.
if(!defined('DIR_PRIVATE')||!function_exists('tmiPreparationPlan')){http_response_code(404);exit;}
function tmiPreparationMarkers(array $p):array{
 $n=$p['private']['payload'];$r=$p['report']['payload'];$name=$n['name'];
 $format=fn(array $x)=>implode(' → ',$x['steps']).($x['value']!==$x['root']?' (raíz '.$x['root'].')':'');
 $words=[];foreach($name['words'] as $w){$letters=array_map(fn($l)=>$l['letter'].'='.$l['value'],$w['letters']);$words[]=$w['word'].': '.implode(', ',$letters).'; total '.$w['total'].'; vocales '.$w['vowels'].'; consonantes '.$w['consonants'];}
 $freq=[];foreach($name['frequency'] as $k=>$v)$freq[]=$k.': '.$v;
 $debts=[];foreach($n['karmic_debts'] as $d)$debts[]=$d['source'].' '.$d['value'].'/'.$d['root'].' ('.$d['category'].')';
 $ages=[];foreach($n['ages'] as $i=>$a)$ages[]='P'.($i+1).': '.$a[0].($a[1]===null?' en adelante':'–'.$a[1]);
 $hyp=[];foreach($r['sections'] as $s)$hyp[]=$s['title'].': '.$s['text'];
 $private=['REFERENCE'=>$p['reference'],'NAME'=>$name['original'],'BIRTH'=>tmiNumDate($n['birth'])->format('d/m/Y'),'ORIGINAL'=>$name['original'],'NORMALIZED'=>$name['normalized'],'WORDS'=>implode("\n",$words),'FREQUENCY'=>implode('; ',$freq),'LETTER_COUNT'=>(string)$name['letter_count'],'TOTAL'=>(string)$name['total'],'YEAR'=>$format($n['cycles']['year']),'MONTH'=>$format($n['cycles']['month']),'LESSONS'=>$n['karmic_lessons']?implode(', ',$n['karmic_lessons']):'Ninguna según esta convención','DEBTS'=>$debts?implode('; ',$debts):'Ninguna registrada en los cálculos','ROOTS'=>implode(', ',array_values($n['roots'])),'PINNACLES'=>implode('; ',array_map($format,$n['pinnacles'])),'CHALLENGES'=>implode(', ',$n['challenges']),'AGES'=>implode('; ',$ages),'HYPOTHESES'=>implode("\n",$hyp),'QUESTIONS'=>'¿Qué temas resuenan con tu experiencia? ¿Qué deseas explorar durante la sesión? ¿Qué recursos personales te han ayudado?'];
 foreach(['LIFE'=>'life','EXPRESSION'=>'expression','SOUL'=>'soul','PERSONALITY'=>'personality','BIRTHDAY'=>'birthday','MATURITY'=>'maturity','ATTITUDE'=>'attitude','BALANCE'=>'balance'] as $k=>$v)$private[$k]=$format($n['main'][$v]);
 $report=['NAME'=>$r['name'],'BIRTH'=>tmiNumDate($r['birth'])->format('d/m/Y'),'STUDY_DATE'=>tmiNumDate($r['study'])->format('d/m/Y'),'STATUS'=>'Preliminar — pendiente de sesión y revisión','STAGE'=>$r['current_stage'],'INTEGRATION'=>$r['integration']];
 foreach($r['sections'] as $s)$report['SECTION_'.$s['number']]=$s['text'];
 $wrap=function(array $m){$out=[];foreach($m as $k=>$v)$out['{{TMI_'.$k.'}}']=$v;return $out;};
 return ['private'=>$wrap($private),'report'=>$wrap($report)];
}
function tmiPreparationMarkerSelfTest():int{
 $p=tmiSpiritualPreliminary('Alma Ejemplo Luz','1992-03-15','2026-12-04');
 $m=tmiPreparationMarkers(['reference'=>'TMI-'.str_repeat('a',24),'private'=>['payload'=>$p['private_calculations']],'report'=>['payload'=>$p['consultant_report']]]);
 if(count($m['private'])!==27||count($m['report'])!==16)throw new LogicException('Template marker count');
 if($m['private']['{{TMI_EXPRESSION}}']!=='54 → 9'||isset($m['report']['{{TMI_EXPRESSION}}']))throw new LogicException('Private marker isolation');
 if(!str_contains($m['private']['{{TMI_WORDS}}'],'A=1')||$m['report']['{{TMI_BIRTH}}']!=='15/03/1992')throw new LogicException('Template data mismatch');
 return 4;
}
