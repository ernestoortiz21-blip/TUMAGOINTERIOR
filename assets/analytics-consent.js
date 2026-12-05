(() => {
  'use strict';
  const pages = new Set(['/', '/tarot-online/', '/registros-akashicos/', '/el-umbral/', '/blog/', '/blog/por-que-cuesta-soltar-a-alguien/', '/blog/tarot-evolutivo-y-decisiones/']);
  const path = location.pathname.replace(/index\.html$/, '');
  if (!pages.has(path) || location.protocol !== 'https:' || !['tumagointerior.es','www.tumagointerior.es'].includes(location.hostname)) return;
  const key = 'tmi_analytics_consent_v1', id = 'G-FE2J0THH3H', lifetime = 180 * 86400000;
  const read = () => { try { const x = JSON.parse(localStorage.getItem(key)); return x && ['yes','no'].includes(x.choice) && Number.isFinite(x.at) && x.at <= Date.now() && Date.now()-x.at < lifetime ? x.choice : null; } catch (_) { return null; } };
  let choice = read(), started = false, panel;
  let persisted = true;
  window['ga-disable-'+id] = true;
  function clearCookies() {
    for (const entry of document.cookie.split(';')) {
      const name = entry.trim().split('=')[0];
      if (!/^_ga(?:_|$)/.test(name)) continue;
      for (const domain of ['', '; Domain=tumagointerior.es', '; Domain=.tumagointerior.es', '; Domain='+location.hostname]) document.cookie = name+'=; Max-Age=0; Path=/; Secure; SameSite=Lax'+domain;
    }
  }
  function start() {
    if (choice !== 'yes') return;
    if (started) { location.reload(); return; }
    started = true;
    window['ga-disable-'+id] = false;
    window.dataLayer = window.dataLayer || [];
    window.gtag = function(){ window.dataLayer.push(arguments); };
    window.gtag('consent','default',{analytics_storage:'granted',ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied'});
    window.gtag('js',new Date());
    window.gtag('config',id,{send_page_view:false,allow_google_signals:false,allow_ad_personalization_signals:false,page_location:location.origin+path,page_referrer:'',page_title:document.title,cookie_expires:15552000,cookie_update:false});
    window.gtag('event','page_view',{page_location:location.origin+path,page_referrer:'',page_title:document.title});
    const script = document.createElement('script');
    script.async = true; script.referrerPolicy = 'no-referrer';
    script.src = 'https://www.googletagmanager.com/gtag/js?id='+id;
    document.head.appendChild(script);
  }
  function stop() {
    window['ga-disable-'+id] = true;
    // Disable the tag before removing cookies; reload to unload its runtime.
    clearCookies();
  }
  function select(value) {
    choice = value;
    try { localStorage.setItem(key,JSON.stringify({choice:value,at:Date.now()})); } catch (_) { persisted = false; }
    if (!persisted) { choice = 'no'; stop(); panel.hidden = true; if (started) location.replace(location.origin+path); return; }
    if (value === 'yes') { if (!started || window['ga-disable-'+id]) start(); } else { stop(); if (started) { location.reload(); return; } }
    panel.hidden = true;
    document.querySelector('[data-tmi-cookie-settings]')?.focus({preventScroll:true});
  }
  panel = document.createElement('section');
  panel.className = 'tmi-consent-panel'; panel.setAttribute('aria-label','Preferencias de cookies');
  panel.innerHTML = '<div><strong>Tu privacidad, tu decisión</strong><p>Usamos almacenamiento necesario para recordar tu elección. Si aceptas, Google Analytics mide las visitas a páginas públicas. Puedes rechazarlo sin perder ninguna función. <a href="/cookies/">Más información</a>.</p></div><div class="tmi-consent-actions"><button type="button" data-choice="no">Rechazar analítica</button><button type="button" data-choice="yes">Aceptar analítica</button></div>';
  panel.hidden = choice !== null;
  document.body.appendChild(panel);
  panel.addEventListener('click',e=>{ const button=e.target.closest('button[data-choice]'); if(button) select(button.dataset.choice); });
  document.querySelectorAll('[data-tmi-cookie-settings]').forEach(button=>button.addEventListener('click',()=>{panel.hidden=false;panel.querySelector('button').focus();}));
  window.addEventListener('storage',e=>{if(e.key!==key && e.key!==null)return;choice=read();if(choice!=='yes'){stop();if(started){location.reload();return;}panel.hidden=choice!==null;}else if(!started || window['ga-disable-'+id]){start();panel.hidden=true;}});
  if (choice === 'yes') start(); else clearCookies();
})();
