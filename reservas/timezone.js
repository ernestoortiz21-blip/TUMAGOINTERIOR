(()=>{'use strict';
const zoneDisplay=document.getElementById('booking-zone');
const supported=document.getElementById('booking-zone-supported');
if(!zoneDisplay||!supported)return;
const url=new URL(location.href);
// The browser is authoritative even when a shared URL contains a different zone.

try{
 const aliases={'America/Buenos_Aires':'America/Argentina/Buenos_Aires','America/Indianapolis':'America/Indiana/Indianapolis','Asia/Calcutta':'Asia/Kolkata','Asia/Katmandu':'Asia/Kathmandu','Europe/Kiev':'Europe/Kyiv','America/Godthab':'America/Nuuk','Etc/UTC':'UTC','Etc/GMT':'UTC'};
 const detected=Intl.DateTimeFormat().resolvedOptions().timeZone;
 const supportedIds=new Set(Array.from(supported.options,o=>o.value));
 const zone=supportedIds.has(aliases[detected])?aliases[detected]:detected;
 if(zone&&supportedIds.has(zone)){
   if(zone===zoneDisplay.dataset.zone)return;
   url.searchParams.set('zone',zone);
   location.replace(url.href);
 }
}catch(e){}
})();
