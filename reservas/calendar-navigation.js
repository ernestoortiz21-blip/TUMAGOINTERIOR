(()=>{'use strict';
let controller=null;
async function navigate(url,historyMode='push'){
 const pane=document.querySelector('.time-pane'),grid=document.querySelector('.calendar-pane');
 if(!pane||!grid){location.assign(url);return;}
 if(controller)controller.abort();
 const req=new AbortController();controller=req;
 pane.setAttribute('aria-busy','true');
 let notice=pane.querySelector('[data-calendar-loading]');
 if(!notice){notice=document.createElement('p');notice.dataset.calendarLoading='1';notice.setAttribute('role','status');pane.prepend(notice);}
 notice.textContent='Consultando horarios…';
 try{
 const response=await fetch(url,{signal:req.signal,credentials:'same-origin',cache:'no-store'});
 if(!response.ok)throw Error('HTTP');
 const doc=new DOMParser().parseFromString(await response.text(),'text/html');
 const nextPane=doc.querySelector('.time-pane'),nextGrid=doc.querySelector('.calendar-pane');
 if(!nextPane||!nextGrid)throw Error('Invalid calendar');
 if(controller!==req)return;
 const oldMonth=grid.querySelector('.month-nav'),newMonth=nextGrid.querySelector('.month-nav');
 const oldDays=grid.querySelector('.month-grid'),newDays=nextGrid.querySelector('.month-grid');
 if(!oldDays||!newDays||!oldMonth||!newMonth)throw Error('Invalid days');
 if(oldMonth.textContent!==newMonth.textContent){oldMonth.replaceWith(newMonth);oldDays.replaceWith(newDays);}
 else{
 const active=newDays.querySelector('[aria-current="date"]');
 oldDays.querySelectorAll('a.day-button').forEach(a=>{const selected=active&&a.getAttribute('aria-label')===active.getAttribute('aria-label');a.classList.toggle('active',!!selected);if(selected)a.setAttribute('aria-current','date');else a.removeAttribute('aria-current');});
 }
 pane.replaceWith(nextPane);
 const oldRecap=document.querySelector('.recap#resumen'),newRecap=doc.querySelector('.recap#resumen');
 if(oldRecap)oldRecap.remove();
 if(newRecap)document.querySelector('.calendar-layout').after(newRecap);
 if(historyMode==='push')history.pushState({tmiCalendar:true},'',url);
 }catch(e){if(e.name==='AbortError'||controller!==req)return;notice.textContent='No se pudieron actualizar los horarios. Vuelve a seleccionar el día.';pane.querySelectorAll('.time-list a,.continue-button').forEach(a=>{a.removeAttribute('href');a.setAttribute('aria-disabled','true');});}
 finally{if(controller===req){pane.removeAttribute('aria-busy');controller=null;}}
}
document.addEventListener('click',e=>{
 const a=e.target.closest('.month-grid a.day-button,.month-nav a.month-arrow,.time-list a.choice');
 if(!a||!a.hasAttribute('href')||e.defaultPrevented||e.button!==0||e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;
 const url=new URL(a.href,location.href);
 if(url.origin!==location.origin||url.searchParams.has('step'))return;
 e.preventDefault();navigate(url.href);
});
window.addEventListener('popstate',()=>{if(document.querySelector('.calendar-layout'))navigate(location.href,'none');});
})();