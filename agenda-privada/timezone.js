// Use browser zone on booking screens; never change timestamps or admin schedule.
document.addEventListener('DOMContentLoaded',()=>{
 const supported=document.getElementById('booking-zone-supported');
 if(!supported||document.body.dataset.bookingAuthed!=='1')return;
 const ids=new Map(Array.from(supported.options,o=>[o.value,o.textContent]));
 const aliases={'America/Buenos_Aires':'America/Argentina/Buenos_Aires','Asia/Calcutta':'Asia/Kolkata','Asia/Katmandu':'Asia/Kathmandu','Europe/Kiev':'Europe/Kyiv','Etc/UTC':'UTC','Etc/GMT':'UTC'};
 const current=document.body.dataset.bookingZone;
 let zone=current;
 try{const detected=Intl.DateTimeFormat().resolvedOptions().timeZone;zone=ids.has(aliases[detected])?aliases[detected]:ids.has(detected)?detected:current;}catch(e){}
 if(document.body.dataset.bookingView!=='admin'&&['','live-form','consultantes','details'].includes(document.body.dataset.bookingStep)&&zone&&zone!==current){
  const u=new URL(location.href);u.searchParams.set('tz',zone);location.replace(u.href);return;
 }
 if(document.body.dataset.bookingView==='admin')zone=current;
 document.querySelectorAll('[data-auto-zone]').forEach(el=>{el.value=zone;});
 const country=document.getElementById('cc'),phone=document.getElementById('cp');
 if(country&&phone){let old=country.selectedOptions[0]?.dataset.prefix||'';const sync=()=>{const next=country.selectedOptions[0]?.dataset.prefix||'';if(!next)return;let v=phone.value.trim();if(old&&v.startsWith(old))v=v.slice(old.length).trim();else if(v.startsWith('+'))return;phone.value=next+' '+v;old=next;};country.addEventListener('change',sync);if(!phone.value)sync();}
});
