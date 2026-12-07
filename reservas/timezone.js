(()=>{'use strict';
const display=document.getElementById('booking-zone'), supported=document.getElementById('booking-zone-supported');
if(!display||!supported)return;
const url=new URL(location.href), ids=new Set(Array.from(supported.options,o=>o.value));
const aliases={'America/Buenos_Aires':'America/Argentina/Buenos_Aires','America/Indianapolis':'America/Indiana/Indianapolis','Asia/Calcutta':'Asia/Kolkata','Asia/Katmandu':'Asia/Kathmandu','Europe/Kiev':'Europe/Kyiv','America/Godthab':'America/Nuuk','Etc/UTC':'UTC','Etc/GMT':'UTC'};
let saved=null;try{saved=sessionStorage.getItem('tmi_booking_manual_zone');}catch(e){}
const explicit=url.searchParams.get('zone');
const detected=Intl.DateTimeFormat().resolvedOptions().timeZone;
const auto=aliases[detected]||detected;
const desired=ids.has(saved)?saved:ids.has(explicit)?explicit:ids.has(auto)?auto:display.dataset.zone;
if(desired!==display.dataset.zone){url.searchParams.set('zone',desired);location.replace(url.href);return;}
supported.hidden=false;supported.disabled=false;supported.removeAttribute('aria-hidden');supported.removeAttribute('tabindex');
supported.setAttribute('aria-label','Selecciona tu país o zona horaria');
const preferred=['America/Bogota','Europe/Madrid','Atlantic/Canary','America/Mexico_City','America/Lima','America/Guayaquil','America/Caracas','America/Santiago','America/Argentina/Buenos_Aires'];
const options=Array.from(supported.options);options.sort((a,b)=>{const rank=v=>preferred.includes(v)?preferred.indexOf(v):preferred.length;return rank(a.value)-rank(b.value)||a.text.localeCompare(b.text,'es');});supported.replaceChildren(...options);
supported.value=desired;
const label=document.createElement('label');label.htmlFor=supported.id;label.textContent='¿No es tu hora local? Selecciona tu país o zona horaria:';
const wrapper=document.createElement('div');wrapper.append(label,supported);display.after(wrapper);
supported.addEventListener('change',()=>{if(!ids.has(supported.value))return;try{sessionStorage.setItem('tmi_booking_manual_zone',supported.value);}catch(e){}url.searchParams.set('zone',supported.value);location.replace(url.href);});
})();
