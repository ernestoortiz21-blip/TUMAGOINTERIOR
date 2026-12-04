(()=>{'use strict';
const root=document.getElementById('tmi-sandbox-sdk');if(!root)return;
const status=document.getElementById('tmi-sandbox-status'),order=root.dataset.order,csrf=root.dataset.csrf;
let busy=false;
const say=s=>{status.textContent=s;};
const createOrder=()=>busy?Promise.reject(new Error('Verificación en curso')):Promise.resolve(order);
const onApprove=data=>{
 if(busy)return;if(data.orderID!==order){say('Referencia incorrecta. No continúes.');return;}
 busy=true;say('Verificando pago simulado…');
 const form=document.createElement('form');form.method='POST';form.action='?step=payment';
 for(const [name,value] of Object.entries({csrf,action:'pay_verify',sandbox_order:order})){const el=document.createElement('input');el.type='hidden';el.name=name;el.value=value;form.append(el);}
 document.body.append(form);form.submit();
};
const onError=()=>say('PayPal Sandbox no pudo completar la autorización. Consulta el estado de la prueba.');
const onCancel=()=>say('Prueba cancelada. No se ha confirmado la reserva.');
async function init(){
 if(!window.paypal){say('No se pudo cargar PayPal Sandbox.');return;}
 let wallet=false,card=false;
 try{const p=paypal.Buttons({fundingSource:paypal.FUNDING.PAYPAL,createOrder,onApprove,onError,onCancel});if(p.isEligible()){await p.render('#tmi-sandbox-wallet');wallet=true;}}catch(e){}
 try{const p=paypal.Buttons({fundingSource:paypal.FUNDING.CARD,createOrder,onApprove,onError,onCancel});if(p.isEligible()){await p.render('#tmi-sandbox-card');card=true;}}catch(e){}
 say(card?'Selecciona un método de prueba. Utiliza exclusivamente datos de tarjeta Sandbox.':wallet?'PayPal Sandbox disponible; tarjeta no elegible para esta prueba.':'No se encontraron métodos de prueba.');
}
init();
})();