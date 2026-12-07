<?php
declare(strict_types=1);
if(!defined('DIR_PRIVATE')){http_response_code(404);exit;}
const TMI_DOCUMENT_BRAND_VERSION='TMI-2026-12-07-v1';
const TMI_DOCUMENT_BRAND=[
 'paper'=>'A4','logo'=>'/assets/tmi-emblema-original.webp',
 'cover'=>'#20112E','gold'=>'#D4AF37','accent'=>'#7945A1','cream'=>'#F5EBD8',
 'body'=>'#32283A','page'=>'#FCFAF6','title_font'=>'DejaVu Serif','body_font'=>'DejaVu Sans',
 'cover_title_size'=>34,'body_title_size'=>24,'section_size'=>13,'body_size'=>10.4,
 'cover_layout'=>'Double gold border, centered original emblem, brand, title, recipient and date; Ernesto Ortiz and website at foot.',
 'body_layout'=>'Dark violet header with original emblem and gold brand, gold rule, cream page, purple section titles with gold vertical accent, numbered footer.',
 'scope'=>'All client-facing documents: reports, guides, practices, prayers, confirmations and supporting PDFs, regardless of reservation origin. Internal drafts clearly identified.',
 'content'=>'Preserve approved text exactly; remove only explicitly internal review labels. Never add unsupported content or substitute the emblem.'
];
function tmiDocumentBrandChecklist():string{
 return 'Formato oficial TMI: portada violeta con doble marco dorado, emblema original, nombre y fecha; páginas claras con cabecera violeta y logo, títulos morados, detalles dorados, pie y numeración; texto aprobado intacto.';
}
function tmiDocumentBrandAttestation(string $hash,bool $confirmed,int $now):array{
 if(!$confirmed||$now<=0||!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new DomainException('Confirma la identidad visual oficial del PDF exacto.');
 return ['version'=>TMI_DOCUMENT_BRAND_VERSION,'pdf_sha256'=>$hash,'checked_at'=>$now];
}
function tmiDocumentBrandRequire(array $att,string $hash):void{
 if(($att['version']??null)!==TMI_DOCUMENT_BRAND_VERSION||!is_string($att['pdf_sha256']??null)||!hash_equals($hash,$att['pdf_sha256'])||!is_int($att['checked_at']??null)||$att['checked_at']<=0)throw new DomainException('Documento bloqueado: falta la revisión de identidad gráfica oficial.');
}

// Only Akashic Records trigger the complete post-session report workflow.
function tmiPostSessionReportRequired(string $service):bool{return $service==='registros';}
