(()=>{'use strict';
const root=document.getElementById('tmi-pay-sdk');if(!root)return;
const status=document.getElementById('tmi-pay-status'),order=root.dataset.order,csrf=root.dataset.csrf;
let busy=false;
const say=s=>{status.textContent=s;};
const createOrder=()=>{if(busy)return Promise.reject(new Error('Verificación en curso'));return Promise.resolve(order);};
const onApprove=async data=>{
 if(busy)return;if(data.orderID!==order){say('Referencia incorrecta. No repitas el pago.');return;}
 busy=true;say('Verificando el pago. No cierres esta página.');
 try{const form=new URLSearchParams({csrf,action:'live_return_capture',token:order});
 const res=await fetch('?step=live-return',{method:'POST',credentials:'same-origin',body:form,redirect:'follow'});
 if(!res.ok)throw Error('response');location.assign('?step=live-return');
 }catch(e){say('No se pudo confirmar el resultado. Consulta la reserva antes de volver a pagar.');}
};
const onError=()=>say('PayPal no pudo completar la operación. Consulta el estado antes de reintentar.');
const onCancel=()=>say('Pago no confirmado. Puedes consultar el estado de la reserva.');
async function init(){
 if(!window.paypal){say('No se pudo cargar PayPal.');return;}
 let rendered=false;
 try{const p=paypal.Buttons({fundingSource:paypal.FUNDING.PAYPAL,createOrder,onApprove,onError,onCancel});if(p.isEligible()){await p.render('#tmi-wallet');rendered=true;}}catch(e){}
 let card=false;
 try{
 if(typeof paypal.CardFields==='function'){
 const f=paypal.CardFields({createOrder,onApprove,onError});
 if(f.isEligible()){
 await Promise.all([f.NameField().render('#tmi-card-name'),f.NumberField().render('#tmi-card-number'),f.ExpiryField().render('#tmi-card-expiry'),f.CVVField().render('#tmi-card-cvv')]);
 const section=document.getElementById('tmi-card-section');section.hidden=false;
 const b=document.getElementById('tmi-card-submit');
 b.addEventListener('click',async()=>{if(busy||b.disabled)return;b.disabled=true;try{await f.submit();}catch(e){onError();}finally{if(!busy)b.disabled=false;}});
 card=true;rendered=true;
 }
 }
 }catch(e){}
 if(!card){try{const p=paypal.Buttons({fundingSource:paypal.FUNDING.CARD,createOrder,onApprove,onError,onCancel});if(p.isEligible()){await p.render('#tmi-card-button');card=true;rendered=true;}}catch(e){}}
 say(card?'Selecciona cómo deseas pagar.':rendered?'PayPal disponible. Tarjeta sin cuenta no disponible para esta operación.':'No se encontraron métodos disponibles. Consulta el estado de la reserva.');
}
init();
})();