'use strict';
const timer=document.getElementById('demo-timer');
if(timer){
 const end=Date.now()+1200000;
 const tick=()=>{const left=Math.max(0,Math.ceil((end-Date.now())/1000));timer.textContent=String(Math.floor(left/60)).padStart(2,'0')+':'+String(left%60).padStart(2,'0');if(left===0){clearInterval(interval);document.querySelectorAll('button[name="demo_payment"][value="card"],button[name="demo_payment"][value="paypal"]').forEach(b=>b.disabled=true);}};
 const interval=setInterval(tick,1000);tick();
}
