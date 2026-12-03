(()=>{
 const form=document.getElementById('newsletter-form'),btn=document.getElementById('newsletter-submit'),box=document.getElementById('newsletter-feedback'),title=document.getElementById('newsletter-feedback-title'),status=document.getElementById('newsletter-status'),icon=box?.querySelector('.newsletter-feedback-icon');
 if(!form||!btn||!box||!title||!status||!icon)return;
 let ready=false,busy=false;
 const label='Suscribirme gratuitamente ↗';
 function show(state,heading,message){
  box.dataset.state=state;box.hidden=false;icon.textContent=state==='success'?'✓':state==='error'?'!':'';
  title.textContent=heading;status.textContent=message;
 }
 function hide(){box.hidden=true;title.textContent='';status.textContent='';}
 async function check(){
  try{
   const r=await fetch('/blog/newsletter.php?action=status',{cache:'no-store',headers:{Accept:'application/json'}});
   const data=await r.json();ready=r.ok&&data.ready===true;
   if(ready){btn.disabled=false;hide();}
   else show('error','Suscripciones no disponibles','El servicio no está disponible en este momento. Inténtalo más tarde.');
  }catch(e){show('error','No se pudo conectar','Recarga la página para volver a comprobar la disponibilidad.');}
 }
 btn.disabled=true;check();
 form.addEventListener('submit',async e=>{
  e.preventDefault();if(!ready||busy)return;
  busy=true;btn.disabled=true;btn.textContent='Enviando solicitud…';form.setAttribute('aria-busy','true');
  show('pending','Enviando tu solicitud','Estamos registrando tu solicitud de suscripción.');
  const controller=new AbortController();const timeout=setTimeout(()=>controller.abort(),30000);
  try{
   const r=await fetch(form.action,{method:'POST',body:new FormData(form),cache:'no-store',headers:{Accept:'application/json'},signal:controller.signal});
   const data=await r.json();
   if(r.ok&&data.ok===true){
    form.reset();
    show('success','¡Solicitud enviada correctamente!','Si aún no has confirmado tu suscripción, recibirás un correo de confirmación. El envío puede tardar hasta 30 minutos en condiciones normales. Revisa también la carpeta de spam y confirma tu alta desde el enlace del mensaje.');
   }else{
    show('error','No se pudo completar la solicitud',typeof data.message==='string'?data.message:'Inténtalo de nuevo más tarde.');
   }
  }catch(err){
   show('error','No pudimos comprobar el resultado','No hemos recibido confirmación del servidor. Comprueba tu correo o inténtalo más tarde.');
  }finally{
   clearTimeout(timeout);busy=false;btn.disabled=!ready;btn.textContent=label;form.removeAttribute('aria-busy');
   if(window.innerHeight<box.getBoundingClientRect().bottom)box.scrollIntoView({block:'nearest',behavior:'auto'});
  }
 });
})();