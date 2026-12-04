<?php
declare(strict_types=1);
// Isolated Responses API adapter. Disabled by default; no personal identifiers in request.
if(!defined('DIR_PRIVATE')||!function_exists('tmiAiPreliminaryInput')){http_response_code(404);exit;}
function tmiOpenAiConfig():array{
 $file=DIR_PRIVATE.'/openai-preparation.json';
 if(is_link($file)||!tmiPreviewPrivateMode($file,0600))throw new DomainException('Configuración OpenAI pendiente.');
 $raw=file_get_contents($file,false,null,0,8193);
 if(!is_string($raw)||strlen($raw)>8192)throw new DomainException('Configuración inválida.');
 $c=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
 if(($c['enabled']??null)!==true||!is_string($c['api_key']??null)||!preg_match('/^sk-[A-Za-z0-9_-]{20,300}$/D',$c['api_key'])||!is_string($c['model']??null)||!preg_match('/^gpt-[A-Za-z0-9.-]{1,80}$/D',$c['model']))throw new DomainException('OpenAI no autorizado o configuración inválida.');
 return $c;
}
function tmiOpenAiRequestBody(array $plan,array $auth,string $model):array{
 $input=tmiAiPreliminaryInput($plan,$auth);
 $item=['type'=>'object','properties'=>['number'=>['type'=>'integer'],'text'=>['type'=>'string']],'required'=>['number','text'],'additionalProperties'=>false];
 return ['model'=>$model,'store'=>false,'max_output_tokens'=>6500,'input'=>json_encode($input,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'text'=>['format'=>['type'=>'json_schema','name'=>'tmi_preliminary_v1','strict'=>true,'schema'=>['type'=>'object','properties'=>['sections'=>['type'=>'array','items'=>$item],'current_stage'=>['type'=>'string']],'required'=>['sections','current_stage'],'additionalProperties'=>false]]]];
}
function tmiOpenAiParse(array $response):array{
 if(($response['status']??null)!=='completed'||!is_array($response['output']??null))throw new DomainException('Respuesta incompleta.');
 $texts=[];
 foreach($response['output'] as $item){
  if(($item['type']??null)!=='message')continue;
  foreach($item['content']??[] as $c){
   if(($c['type']??null)==='refusal')throw new DomainException('Respuesta requiere revisión.');
   if(($c['type']??null)==='output_text'&&is_string($c['text']??null))$texts[]=$c['text'];
  }
 }
 if(count($texts)!==1||strlen($texts[0])>40000)throw new DomainException('Respuesta estructurada inválida.');
 return tmiAiPreliminaryValidate(json_decode($texts[0],true,32,JSON_THROW_ON_ERROR));
}
function tmiOpenAiGenerate(array $plan,array $auth):array{
 if(PHP_SAPI!=='cli'||!defined('TMI_AI_WORKER_APPROVED')||TMI_AI_WORKER_APPROVED!==true)throw new DomainException('IA bloqueada.');
 $cfg=tmiOpenAiConfig();$body=tmiOpenAiRequestBody($plan,$auth,$cfg['model']);
 $ch=curl_init('https://api.openai.com/v1/responses');if(!$ch)throw new RuntimeException('API no disponible.');
 try{
 curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$cfg['api_key'],'Content-Type: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>90,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
 $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
 if(!is_string($raw)||strlen($raw)>200000||$status!==200)throw new RuntimeException('OpenAI no confirmó respuesta (HTTP '.$status.').');
 return tmiOpenAiParse(json_decode($raw,true,64,JSON_THROW_ON_ERROR));
 }finally{curl_close($ch);}
}
function tmiOpenAiSelfTest():int{
 $p=tmiSpiritualPreliminary('Alma Ejemplo Luz','1992-03-15','2026-12-04');$id=str_repeat('a',24);
 $plan=['reference'=>'TMI-'.$id,'private'=>['payload'=>$p['private_calculations']],'report'=>['payload'=>$p['consultant_report']]];
 $auth=['reference'=>$id,'ai_preparation'=>true,'withdrawn'=>false];
 $b=tmiOpenAiRequestBody($plan,$auth,'gpt-fixture');
 if($b['store']!==false||str_contains($b['input'],'Alma Ejemplo Luz')||str_contains($b['input'],'1992-03-15'))throw new LogicException('Request privacy');
 $out=['sections'=>array_map(fn($i)=>['number'=>$i,'text'=>'Como reflexión, explorar los recursos personales y las posibilidades de crecimiento.'],range(1,9)),'current_stage'=>'Considerar hábitos de reflexión y decisiones conscientes durante esta etapa.'];
 $r=['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($out,JSON_THROW_ON_ERROR)]]]]];
 if(tmiOpenAiParse($r)['status']!=='pendiente_revision_ia')throw new LogicException('Response validation');
 $n=2;foreach([['status'=>'incomplete'],['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'refusal']]]]]] as $bad){try{tmiOpenAiParse($bad);throw new LogicException('Invalid response accepted');}catch(DomainException $e){$n++;}}
 return $n;
}
