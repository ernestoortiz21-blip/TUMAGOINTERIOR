(()=>{const keys=['utm_source','utm_medium','utm_campaign','utm_content','utm_term'],input=new URLSearchParams(location.search),tags={};
for(const key of keys){const v=input.get(key);if(v&&/^[a-zA-Z0-9._~-]{1,120}$/.test(v))tags[key]=v;}
if(!tags.utm_source){try{const ref=new URL(document.referrer);if(/(^|\.)tiktok\.com$/.test(ref.hostname)){tags.utm_source='tiktok';tags.utm_medium='social';}else if(/(^|\.)instagram\.com$/.test(ref.hostname)){tags.utm_source='instagram';tags.utm_medium='social';}else if(/(^|\.)google\.[a-z.]+$/.test(ref.hostname)){tags.utm_source='google';tags.utm_medium='organic';}else if(location.pathname.startsWith('/blog/')&&ref.origin!==location.origin){tags.utm_source='blog';tags.utm_medium='referral';}}catch(e){if(location.pathname.startsWith('/blog/')){tags.utm_source='blog';tags.utm_medium='referral';}}}
for(const a of document.querySelectorAll('a[href]')){try{const raw=a.getAttribute('href');if(!raw||raw.startsWith('#'))continue;const url=new URL(a.href);if(url.origin===location.origin){if(url.pathname.startsWith('/blog/newsletter.php')||url.pathname.endsWith('.xml'))continue;for(const k of keys)if(tags[k]&&!url.searchParams.has(k))url.searchParams.set(k,tags[k]);}else continue;a.href=url.href;}catch(e){}}

})();
;(()=>{'use strict';
if(typeof HTMLDialogElement==='undefined'||typeof HTMLDialogElement.prototype.showModal!=='function')return;
let modal,frame,external,trigger,oldOverflow='';
function build(){
 modal=document.createElement('dialog');modal.className='tmi-glass-booking';modal.setAttribute('aria-labelledby','tmi-glass-title');
 modal.innerHTML='<div class="tmi-glass-head"><div><small>TU MAGO INTERIOR</small><h2 id="tmi-glass-title">Reserva tu encuentro</h2></div><button type="button" class="tmi-glass-close" aria-label="Cerrar agenda">×</button></div><iframe title="Agenda de Tu Mago Interior" class="tmi-glass-frame" allow="payment" referrerpolicy="no-referrer"></iframe><div class="tmi-glass-foot"><a class="tmi-glass-direct" href="/reservas/">Abrir agenda en página completa ↗</a></div>';
 document.body.append(modal);frame=modal.querySelector('iframe');external=modal.querySelector('.tmi-glass-direct');
 frame.addEventListener('load',()=>{try{const u=new URL(frame.contentWindow.location.href);if(u.origin!==location.origin||u.pathname!=='/reservas/')return;u.searchParams.delete('embed');u.searchParams.delete('token');external.href=u.href;}catch(e){}});
 modal.querySelector('button').addEventListener('click',()=>modal.close());
 modal.addEventListener('close',()=>{frame.removeAttribute('src');document.documentElement.style.overflow=oldOverflow;trigger?.focus({preventScroll:true});trigger=null;});
 modal.addEventListener('click',e=>{if(e.target===modal){const r=modal.getBoundingClientRect();if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom)modal.close();}});
}
document.addEventListener('click',e=>{
 if(e.defaultPrevented||e.button!==0||e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;
 const a=e.target.closest?.('a[href]');if(!a||a.hasAttribute('download')||a.target==='_blank')return;
 let url;try{url=new URL(a.href,location.href);}catch{return;}
 if(url.origin!==location.origin||url.pathname!=='/reservas/'||url.searchParams.get('step')!=='entry'||!['tarot','tarot-15','tarot-30','tarot-45','registros','umbral'].includes(url.searchParams.get('service')))return;
 if(!modal)build();if(modal.open)return;
 e.preventDefault();trigger=a;external.href=url.href;
 const calendar=new URL('/reservas/',location.origin);if(url.searchParams.get('service')==='tarot')calendar.searchParams.set('category','tarot');else calendar.searchParams.set('service',url.searchParams.get('service'));calendar.searchParams.set('embed','1');
 for(const k of ['utm_source','utm_medium','utm_campaign','utm_content','utm_term'])if(url.searchParams.has(k))calendar.searchParams.set(k,url.searchParams.get(k));
 frame.src=calendar.href;oldOverflow=document.documentElement.style.overflow;document.documentElement.style.overflow='hidden';modal.showModal();modal.querySelector('button').focus();
});
})();
