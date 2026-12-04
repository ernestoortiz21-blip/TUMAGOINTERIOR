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
const onError=()=>say('PayPal no pudo completar la autorización. Consulta el estado antes de reintentar.');
const onCancel=()=>say('Pago no confirmado. Puedes consultar el estado de la reserva.');
async function init(){
 if(!window.paypal){say('No se pudo cargar PayPal.');return;}
 let rendered=false;
 try{const p=paypal.Buttons({fundingSource:paypal.FUNDING.PAYPAL,createOrder,onApprove,onError,onCancel});if(p.isEligible()){await p.render('#tmi-wallet');rendered=true;}}catch(e){}
 let card=false;
 // Standard Checkout: PayPal owns the card form and handles required 3DS.
 try{
 const p=paypal.Buttons({fundingSource:paypal.FUNDING.CARD,createOrder,onApprove,onError,onCancel});
 if(p.isEligible()){await p.render('#tmi-card-button');card=true;rendered=true;}
 }catch(e){say('No se pudo cargar el método de tarjeta. No repitas el pago.');}
 say(card?'Selecciona cómo deseas pagar.':rendered?'PayPal disponible. Tarjeta sin cuenta no disponible para esta operación.':'No se encontraron métodos disponibles. Consulta el estado de la reserva.');
}
init();
})();