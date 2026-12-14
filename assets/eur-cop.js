/* Tu Mago Interior: equivalencias informativas EUR/COP; no interviene en reservas ni pagos. */
(()=>{'use strict';
 const prices=[...document.querySelectorAll('[data-tmi-cop]')];
 if(!prices.length)return;
 const key='tmi-eur-cop-reference-v1', ttl=15*60*1000;
 const valid=d=>d&&d.base==='EUR'&&d.quote==='COP'&&Number.isFinite(d.rate)&&d.rate>0&&/^\d{4}-\d{2}-\d{2}$/.test(d.date)&&Number.isFinite(d.fetchedAt)&&Date.now()-d.fetchedAt<ttl&&Date.now()-d.fetchedAt>=0&&Date.now()-Date.parse(d.date+'T00:00:00Z')<7*86400000;
 const formatter=new Intl.NumberFormat('es-CO',{maximumFractionDigits:0});
 function show(d){
  const date=d.date.split('-').reverse().join('/');
  for(const node of prices){const eur=Number(node.dataset.tmiCop);if(!Number.isFinite(eur)||eur<=0)continue;node.textContent=' (≈ $'+formatter.format(eur*d.rate)+' COP)';node.title='Tipo de cambio de referencia Frankfurter del '+date+'. El cobro se realiza en EUR; el importe final puede variar según el proveedor de pago.';node.hidden=false;}
  for(const note of document.querySelectorAll('[data-tmi-cop-note]')){note.textContent='Equivalencias aproximadas en pesos colombianos (COP), según el tipo de cambio de referencia del '+date+'. El pago se realiza en euros y el proveedor puede aplicar otro cambio o comisiones.';note.hidden=false;}
 }
 let cached;try{cached=JSON.parse(sessionStorage.getItem(key)||'null');}catch(e){}
 if(valid(cached))show(cached);
 let active=false;
 async function refresh(){
  if(active)return;active=true;
  const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),6000);
  try{
   const response=await fetch('https://api.frankfurter.dev/v2/rate/eur/cop',{credentials:'omit',referrerPolicy:'no-referrer',signal:controller.signal});
   if(!response.ok)throw Error('Tipo de cambio no disponible');
   const d={...await response.json(),fetchedAt:Date.now()};
   if(!valid(d))throw Error('Tipo de cambio inválido o desactualizado');
   cached=d;try{sessionStorage.setItem(key,JSON.stringify(d));}catch(e){}show(d);
  }catch(e){if(!valid(cached)){for(const node of prices)node.hidden=true;for(const note of document.querySelectorAll('[data-tmi-cop-note]')){note.textContent='Conversión a pesos colombianos temporalmente no disponible. El precio y el cobro se mantienen en euros.';note.hidden=false;}}}
  finally{clearTimeout(timeout);active=false;}
 }
 if(!valid(cached))refresh();
 setInterval(()=>{if(!document.hidden&&!valid(cached))refresh();},ttl);
 document.addEventListener('visibilitychange',()=>{if(!document.hidden&&!valid(cached))refresh();});
})();
