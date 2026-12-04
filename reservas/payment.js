(()=>{'use strict';
const root=document.getElementById('commercial-pay-sdk');if(!root)return;
const status=document.getElementById('commercial-pay-status'),order=root.dataset.order,csrf=root.dataset.csrf;
const expiry=Number(root.dataset.expires)*1000;let busy=false;
const returnUrl='/reservas/?step=return'+(new URLSearchParams(location.search).get('embed')==='1'?'&embed=1':'');
const say=s=>{if(status)status.textContent=s;};
const createOrder=()=>!busy&&Number.isFinite(expiry)&&Date.now()<expiry?Promise.resolve(order):Promise.reject(new Error('Retención no disponible'));
const onApprove=async data=>{
 if(busy)return;
 if(data.orderID!==order){say('Referencia incorrecta. No repitas el pago.');return;}
 busy=true;say('Verificando el pago. No cierres esta página.');
 try{
 const body=new URLSearchParams({csrf,action:'capture',token:order});
 const res=await fetch(returnUrl,{method:'POST',credentials:'same-origin',body,redirect:'follow'});
 if(!res.ok)throw Error('response');
 location.assign(returnUrl);
 }catch(e){say('Resultado no confirmado. Consulta el estado antes de intentar otro pago.');}
};
const onCancel=()=>say('Autorización cancelada. Consulta el estado de tu reserva.');
const onError=()=>say('No se pudo completar la autorización. Consulta el estado antes de reintentar.');
async function init(){
 if(!window.paypal){say('No se pudo cargar PayPal.');return;}
 let wallet=false,card=false;
 try{const p=paypal.Buttons({fundingSource:paypal.FUNDING.PAYPAL,createOrder,onApprove,onCancel,onError});if(p.isEligible()){await p.render('#commercial-wallet');wallet=true;}}catch(e){}
 try{const p=paypal.Buttons({fundingSource:paypal.FUNDING.CARD,createOrder,onApprove,onCancel,onError});if(p.isEligible()){await p.render('#commercial-card');card=true;}}catch(e){}
 say(card?'Selecciona cómo deseas pagar.':wallet?'PayPal disponible. El pago con tarjeta sin cuenta no está disponible para esta operación.':'No se encontraron métodos disponibles. Consulta el estado de la reserva.');
}
init();
})();
