<?php
declare(strict_types=1);
// Preliminary symbolic prompts, never session testimony. No network or document writes.
if(!defined('DIR_PRIVATE')||!function_exists('tmiNumerology')){http_response_code(404);exit;}
function tmiSpiritualThemes():array{
 return [
 1=>['gift'=>'iniciativa y autonomía','shadow'=>'equilibrar independencia y cooperación','practice'=>'tomar decisiones conscientes'],
 2=>['gift'=>'escucha y cooperación','shadow'=>'distinguir sensibilidad y complacencia','practice'=>'expresar necesidades con serenidad'],
 3=>['gift'=>'creatividad y comunicación','shadow'=>'dar continuidad a la expresión personal','practice'=>'reservar espacio para la creatividad'],
 4=>['gift'=>'organización y constancia','shadow'=>'equilibrar estructura y flexibilidad','practice'=>'establecer hábitos sostenibles'],
 5=>['gift'=>'adaptación y exploración','shadow'=>'equilibrar libertad y compromiso','practice'=>'elegir cambios deliberados'],
 6=>['gift'=>'cuidado y responsabilidad','shadow'=>'acompañar sin asumir responsabilidades ajenas','practice'=>'cultivar reciprocidad y autocuidado'],
 7=>['gift'=>'reflexión y discernimiento','shadow'=>'equilibrar introspección y conexión','practice'=>'dedicar tiempo a la reflexión'],
 8=>['gift'=>'gestión y organización de recursos','shadow'=>'distinguir valor personal y resultados','practice'=>'definir objetivos realistas'],
 9=>['gift'=>'comprensión y servicio','shadow'=>'acompañar sin descuidar los límites','practice'=>'cerrar etapas de forma consciente']];
}
function tmiSpiritualPreliminary(string $name,string $birth,string $study):array{
 $n=tmiNumerology($name,$birth,$study);$themes=tmiSpiritualThemes();
 $life=$themes[$n['main']['life']['root']];$expression=$themes[$n['main']['expression']['root']];
 $soul=$themes[$n['main']['soul']['root']]??$life;
 $cycle=$themes[$n['cycles']['year']['root']];
 $maturity=$themes[$n['main']['maturity']['root']];
 $headings=[
 'Sombras y desafíos a sanar','Memorias de vidas pasadas y aprendizaje evolutivo','Dones espirituales y capacidades intuitivas','Guías espirituales, arcángeles y elementos afines','Patrones familiares y sanación del linaje','Abundancia, dinero y vocación profesional','Salud física y biodescodificación emocional','Amor, pareja y dinámica relacional','Misión y propósito álmico y de vida','Protocolo espiritual: oraciones de 21 días'];
 $texts=[
 'Como punto de reflexión, explorar la posibilidad de '.$life['shadow'].'. Revisar si este tema tiene relación con la experiencia personal, sin asumir que exista un bloqueo.',
 'Como ejercicio simbólico, considerar un arquetipo relacionado con '.$maturity['gift'].'. No representa un recuerdo histórico ni una canalización. Cualquier mensaje del lector queda pendiente de la sesión.',
 'Explorar si resuenan talentos vinculados con '.$expression['gift'].' y '.$soul['gift'].'. Cultivar la intuición con discernimiento, sin atribuir capacidades sobrenaturales demostradas.',
 'Identificar durante la sesión los símbolos o asociaciones devocionales que el consultante considere significativos. La identidad de posibles guías queda pendiente de los mensajes del lector; no se presupone su presencia.',
 'Reflexionar sobre las expectativas familiares y la autonomía. Explorar cómo '.$soul['shadow'].' puede orientar la conversación, sin atribuir conflictos, secretos ni acontecimientos a los linajes.',
 'Examinar intereses y habilidades vinculados con '.$expression['gift'].'. Considerar acciones concretas, organización de recursos y valoración del trabajo, sin prometer prosperidad.',
 'Explorar hábitos de descanso, bienestar y cuidado personal. No interpretar síntomas como consecuencia de emociones, energías o experiencias previas. Mantener la atención sanitaria cuando corresponda.',
 'Reflexionar sobre reciprocidad, comunicación y límites. Considerar si '.$soul['shadow'].' es un tema útil para explorar, sin atribuir intenciones a terceros.',
 'Considerar de qué manera '.$life['gift'].' y '.$maturity['gift'].' podrían orientar decisiones y aportaciones significativas. El propósito se construye mediante elecciones personales.',
 'Pendiente de la sesión: seleccionar dos temas de integración confirmados por el lector y el consultante. Redactar dos oraciones y tres afirmaciones por oración; práctica voluntaria durante 21 días.'];
 $sections=[];
 foreach($headings as $i=>$title)$sections[]=['number'=>$i+1,'title'=>$title,'text'=>$texts[$i],'source'=>'hipotesis_preliminar','session_messages'=>null];
 return ['private_calculations'=>$n,'consultant_report'=>['status'=>'preliminar','name'=>$name,'birth'=>$birth,'study'=>$study,'disclaimer'=>'Lectura espiritual y simbólica para la reflexión personal; no constituye diagnóstico ni predicción validada.','sections'=>$sections,'current_stage'=>'Como propuesta para esta etapa, considerar '.$cycle['practice'].'.','integration'=>'Pendiente de la sesión y aprobación del lector.','signature'=>'Con luz y acompañamiento en tu camino, Tu Mago Interior.']];
}
function tmiSpiritualSelfTest():int{
 $r=tmiSpiritualPreliminary('Alma Ejemplo Luz','1992-03-15','2026-12-04');$p=$r['consultant_report'];
 $n=0;$check=function(bool $v)use(&$n){if(!$v)throw new LogicException('Spiritual draft test failed');$n++;};
 $check(count($p['sections'])===10);
 $check(array_column($p['sections'],'number')===range(1,10));
 $check($p['status']==='preliminar');
 $check(!isset($p['private_calculations'])&&!isset($p['main']));
 $check(count(array_filter($p['sections'],fn($x)=>$x['source']==='hipotesis_preliminar'&&$x['session_messages']===null))===10);
 $check(str_contains($p['sections'][9]['text'],'Pendiente de la sesión'));
 $check($p['sections'][6]['title']==='Salud física y biodescodificación emocional');
 $check($r['private_calculations']['main']['expression']['value']===9);
 return $n;
}
