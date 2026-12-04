'use strict';
const country=document.getElementById('demo-country');
const phone=document.getElementById('demo-phone');
if(country&&phone){
 const sync=()=>{const prefix=country.selectedOptions[0]?.dataset.prefix||'';phone.value=prefix+' 000 000 000';};
 country.addEventListener('change',sync);sync();
}
