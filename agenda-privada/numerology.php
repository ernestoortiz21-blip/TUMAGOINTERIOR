<?php
declare(strict_types=1);
// Internal symbolic numerology; no predictions or medical claims.
if(!defined('DIR_PRIVATE')){http_response_code(404);exit;}
function tmiNumReduce(int $n,bool $masters=true):array{
 if($n<0)throw new DomainException('Valor negativo.');
 $steps=[$n];while($n>9&&(!$masters||!in_array($n,[11,22,33],true))){$n=array_sum(array_map('intval',str_split((string)$n)));$steps[]=$n;}
 $root=$n===0?0:1+($n-1)%9;
 return ['value'=>$n,'root'=>$root,'steps'=>$steps];
}
function tmiNumName(string $name):array{
 if(strlen($name)>300||!preg_match('//u',$name))throw new DomainException('Nombre inválido.');
 $map=['á'=>'A','Á'=>'A','é'=>'E','É'=>'E','í'=>'I','Í'=>'I','ó'=>'O','Ó'=>'O','ú'=>'U','Ú'=>'U','ü'=>'U','Ü'=>'U','ñ'=>'N','Ñ'=>'N','à'=>'A','À'=>'A','è'=>'E','È'=>'E','ì'=>'I','Ì'=>'I','ò'=>'O','Ò'=>'O','ù'=>'U','Ù'=>'U','â'=>'A','Â'=>'A','ê'=>'E','Ê'=>'E','î'=>'I','Î'=>'I','ô'=>'O','Ô'=>'O','û'=>'U','Û'=>'U','ä'=>'A','Ä'=>'A','ë'=>'E','Ë'=>'E','ï'=>'I','Ï'=>'I','ö'=>'O','Ö'=>'O'];
 $n=strtoupper(strtr(trim($name),$map));$n=preg_replace("/[ \t'-]+/"," ",$n);
 if(!is_string($n)||!preg_match('/^[A-Z]+(?: [A-Z]+)*$/D',$n))throw new DomainException('Nombre requiere revisión de normalización.');
 $freq=array_fill(1,9,0);$words=[];$all=0;$vowels=0;$consonants=0;$initials=0;$count=0;
 foreach(explode(' ',$n) as $word){
  $letters=[];$sum=0;$v=0;$c=0;
  foreach(str_split($word) as $i=>$letter){
   $value=1+(ord($letter)-65)%9;$freq[$value]++;$count++;$sum+=$value;
   $isVowel=str_contains('AEIOU',$letter);
   if($isVowel)$v+=$value;else $c+=$value;
   if($i===0)$initials+=$value;
   $letters[]=['letter'=>$letter,'value'=>$value,'vowel'=>$isVowel];
  }
  $words[]=['word'=>$word,'letters'=>$letters,'total'=>$sum,'vowels'=>$v,'consonants'=>$c];
  $all+=$sum;$vowels+=$v;$consonants+=$c;
 }
 $weighted=0;foreach($freq as $number=>$quantity)$weighted+=$number*$quantity;
 if($vowels+$consonants!==$all||array_sum($freq)!==$count||$weighted!==$all)throw new LogicException('Control de nombre fallido.');
 return ['original'=>$name,'normalized'=>$n,'words'=>$words,'frequency'=>$freq,'letter_count'=>$count,'total'=>$all,'vowels'=>$vowels,'consonants'=>$consonants,'initials'=>$initials,'missing'=>array_keys(array_filter($freq,fn($x)=>$x===0)),'normalization_note'=>'Tildes y diéresis latinas según mapa explícito; Ñ=N; Y consonante; guiones y apóstrofos separan palabras. Otros caracteres requieren revisión.'];
}
function tmiNumDate(string $date):DateTimeImmutable{
 $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('Europe/Madrid'));
 if(!$d||$d->format('Y-m-d')!==$date||((int)$d->format('Y'))<1)throw new DomainException('Fecha inválida.');
 return $d;
}
function tmiNumDigits(string $s):int{return array_sum(array_map('intval',str_split(preg_replace('/[^0-9]/','',$s))));}
function tmiNumerology(string $name,string $birth,string $study):array{
 $b=tmiNumDate($birth);$s=tmiNumDate($study);if($b>$s)throw new DomainException('Nacimiento posterior al estudio.');
 $n=tmiNumName($name);$day=(int)$b->format('j');$month=(int)$b->format('n');$year=(int)$b->format('Y');
 $reduce=fn(int $x)=>tmiNumReduce($x);$root=fn(int $x)=>tmiNumReduce($x,false)['root'];
 $main=['life'=>$reduce(tmiNumDigits($birth)),'expression'=>$reduce($n['total']),'soul'=>$reduce($n['vowels']),'personality'=>$reduce($n['consonants']),'birthday'=>$reduce($day),'attitude'=>$reduce($day+$month),'balance'=>$reduce($n['initials'])];
 $main['maturity']=$reduce($main['life']['value']+$main['expression']['value']);
 $personalYear=tmiNumReduce($day+$month+(int)$s->format('Y'),false);
 $personalMonth=tmiNumReduce($personalYear['root']+(int)$s->format('n'),false);
 $m=$root($month);$d=$root($day);$a=$root($year);
 $p1=$reduce($m+$d);$p2=$reduce($d+$a);$p3=$reduce($p1['value']+$p2['value']);$p4=$reduce($m+$a);
 $c1=abs($d-$m);$c2=abs($a-$d);$c3=abs($c1-$c2);$c4=abs($a-$m);
 $end=36-$main['life']['root'];$ages=[[0,$end],[$end+1,$end+9],[$end+10,$end+18],[$end+19,null]];
 $debts=[];foreach($main as $label=>$r)foreach($r['steps'] as $x)if(in_array($x,[13,14,16,19],true))$debts[]=['source'=>$label,'value'=>$x,'root'=>$root($x),'category'=>'central'];
 foreach([$p1,$p2,$p3,$p4] as $i=>$r)foreach($r['steps'] as $x)if(in_array($x,[13,14,16,19],true))$debts[]=['source'=>'pinnacle_'.($i+1),'value'=>$x,'root'=>$root($x),'category'=>'secondary'];
 return ['schema'=>1,'birth'=>$birth,'study'=>$study,'name'=>$n,'main'=>$main,'cycles'=>['year'=>$personalYear,'month'=>$personalMonth],'roots'=>['month'=>$m,'day'=>$d,'year'=>$a],'pinnacles'=>[$p1,$p2,$p3,$p4],'challenges'=>[$c1,$c2,$c3,$c4],'ages'=>$ages,'age'=>$b->diff($s)->y,'karmic_debts'=>$debts,'karmic_lessons'=>$n['missing'],'etymology'=>null,'note'=>'Uso interno simbólico. Etimología pendiente de fuente verificable. No atribuir canalizaciones.'];
}
function tmiNumerologySelfTest():int{
 $n=0;$check=function(bool $v)use(&$n){if(!$v)throw new LogicException('Numerology test failed');$n++;};
 $r=tmiNumerology('Alma Ejemplo Luz','1992-03-15','2026-12-04');
 $check($r['main']['life']['value']===3);
 $check($r['name']['total']===54);
 $check($r['name']['vowels']===21&&$r['name']['consonants']===33);
 $check($r['main']['personality']['value']===33);
 $check($r['cycles']['year']['root']===1&&$r['cycles']['month']['root']===4);
 $check(tmiNumName('ÑÁ Y')['normalized']==='NA Y');
 $check(tmiNumName('ÑÁ Y')['consonants']===12);
 $check(tmiNumReduce(29)['value']===11&&tmiNumReduce(29,false)['value']===2);
 $check(tmiNumReduce(33)['root']===6);
 $check($r['ages']===[[0,33],[34,42],[43,51],[52,null]]);
 foreach(['2026-02-30','2026-2-03'] as $bad){try{tmiNumDate($bad);throw new LogicException('Accepted invalid date');}catch(DomainException $e){$n++;}}
 return $n;
}
