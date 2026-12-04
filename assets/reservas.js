(()=>{const keys=['utm_source','utm_medium','utm_campaign','utm_content','utm_term'],input=new URLSearchParams(location.search),tags={};
for(const key of keys){const v=input.get(key);if(v&&/^[a-zA-Z0-9._~-]{1,120}$/.test(v))tags[key]=v;}
if(!tags.utm_source){try{const ref=new URL(document.referrer);if(/(^|\.)tiktok\.com$/.test(ref.hostname)){tags.utm_source='tiktok';tags.utm_medium='social';}else if(/(^|\.)instagram\.com$/.test(ref.hostname)){tags.utm_source='instagram';tags.utm_medium='social';}else if(/(^|\.)google\.[a-z.]+$/.test(ref.hostname)){tags.utm_source='google';tags.utm_medium='organic';}else if(location.pathname.startsWith('/blog/')&&ref.origin!==location.origin){tags.utm_source='blog';tags.utm_medium='referral';}}catch(e){if(location.pathname.startsWith('/blog/')){tags.utm_source='blog';tags.utm_medium='referral';}}}
for(const a of document.querySelectorAll('a[href]')){try{const raw=a.getAttribute('href');if(!raw||raw.startsWith('#'))continue;const url=new URL(a.href);if(url.origin===location.origin){if(url.pathname.startsWith('/blog/newsletter.php')||url.pathname.endsWith('.xml'))continue;for(const k of keys)if(tags[k]&&!url.searchParams.has(k))url.searchParams.set(k,tags[k]);}else if(url.origin==='https://calendly.com'){for(const k of keys)if(tags[k])url.searchParams.set(k,tags[k]);if(!url.searchParams.has('utm_source'))url.searchParams.set('utm_source','website');if(!url.searchParams.has('utm_medium'))url.searchParams.set('utm_medium','referral');if(!url.searchParams.has('utm_campaign'))url.searchParams.set('utm_campaign','reservas');}else continue;a.href=url.href;}catch(e){}}
const dialog=document.getElementById('service-calendar'),frame=document.getElementById('service-calendar-frame'),direct=document.getElementById('calendar-direct'),status=document.getElementById('calendar-status');if(!dialog||!frame||!direct||!status||typeof dialog.showModal!=='function')return;
let trigger=null,timer=null,run=0,loading=null;
function load(){if(window.Calendly?.initInlineWidget)return Promise.resolve();if(!loading)loading=new Promise((resolve,reject)=>{const s=document.createElement('script');s.src='https://assets.calendly.com/assets/external/widget.js';s.async=true;const timeout=setTimeout(()=>{s.remove();reject(new Error('timeout'));},10000);s.onload=()=>{clearTimeout(timeout);window.Calendly?.initInlineWidget?resolve():reject(new Error('unavailable'));};s.onerror=()=>{clearTimeout(timeout);s.remove();reject(new Error('blocked'));};document.head.append(s);}).catch(e=>{loading=null;throw e;});return loading;}
const fallback='Si el calendario no aparece, usa el enlace para continuar en Calendly.';
document.querySelectorAll('[data-service-booking]').forEach(a=>a.addEventListener('click',async e=>{if(e.metaKey||e.ctrlKey||e.altKey||e.shiftKey)return;e.preventDefault();trigger=a;direct.href=a.href;frame.replaceChildren();status.textContent='Cargando calendario…';dialog.showModal();const current=++run;clearTimeout(timer);try{await load();if(current!==run||!dialog.open)return;const url=new URL(a.href);url.searchParams.set('primary_color','8b6735');window.Calendly.initInlineWidget({url:url.href,parentElement:frame});const iframe=frame.querySelector('iframe');if(iframe){iframe.title='Calendario de reservas de Calendly';const allow=iframe.getAttribute('allow')||'';if(!/\bpayment\b/.test(allow))iframe.setAttribute('allow',allow?allow+'; payment':'payment');}timer=setTimeout(()=>{if(current===run&&dialog.open)status.textContent=fallback;},12000);}catch(err){if(current===run&&dialog.open)status.textContent=fallback;}}));
window.addEventListener('message',e=>{const iframe=frame.querySelector('iframe');if(dialog.open&&iframe&&e.origin==='https://calendly.com'&&e.source===iframe.contentWindow&&typeof e.data?.event==='string'&&e.data.event.startsWith('calendly.')){clearTimeout(timer);status.textContent=e.data.event==='calendly.event_scheduled'?'Tu reserva ha sido registrada por Calendly. Consulta el correo de confirmación.':'';}});
dialog.querySelector('.calendar-close').addEventListener('click',()=>dialog.close());dialog.addEventListener('close',()=>{++run;clearTimeout(timer);frame.replaceChildren();if(trigger)trigger.focus({preventScroll:true});trigger=null;});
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
 if(url.origin!==location.origin||url.pathname!=='/reservas/'||url.searchParams.get('step')!=='entry'||!['tarot','registros','umbral'].includes(url.searchParams.get('service')))return;
 if(!modal)build();if(modal.open)return;
 e.preventDefault();trigger=a;external.href=url.href;
 const calendar=new URL('/reservas/',location.origin);calendar.searchParams.set('service',url.searchParams.get('service'));calendar.searchParams.set('embed','1');
 for(const k of ['utm_source','utm_medium','utm_campaign','utm_content','utm_term'])if(url.searchParams.has(k))calendar.searchParams.set(k,url.searchParams.get(k));
 frame.src=calendar.href;oldOverflow=document.documentElement.style.overflow;document.documentElement.style.overflow='hidden';modal.showModal();modal.querySelector('button').focus();
});
})();
