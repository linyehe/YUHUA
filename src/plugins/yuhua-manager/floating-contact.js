(() => {
  const root=document.getElementById('yh-wa'); if(!root)return;
  const panel=root.querySelector('section'),launch=root.querySelector('.yh-wa-launch'),form=root.querySelector('form'),status=root.querySelector('.yh-wa-status'),submit=form.querySelector('[type=submit]');
  let credentials=null, busy=false, completed=false;
  const close=()=>{panel.hidden=true;launch.setAttribute('aria-expanded','false');launch.focus();};
  launch.addEventListener('click',()=>{if(!panel.hidden)return close();panel.hidden=false;launch.setAttribute('aria-expanded','true');root.querySelector('.yh-wa-close').focus();});
  root.querySelector('.yh-wa-close').addEventListener('click',close);
  root.addEventListener('keydown',e=>{if(e.key==='Escape'&&!panel.hidden)close();});
  async function post(data){const response=await fetch(root.dataset.endpoint,{method:'POST',credentials:'same-origin',body:data});return response.json();}
  form.addEventListener('submit',async e=>{
    e.preventDefault();if(busy||completed||!form.reportValidity())return;
    busy=true;submit.disabled=true;status.textContent='Saving your inquiry…';
    try {
      if(!credentials){const init=await post(new URLSearchParams({action:'yh_widget_init'}));if(!init.success)throw Error();credentials=init.data;}
      const data=new FormData(form);data.set('action','yh_widget_submit');data.set('yh_nonce',credentials.nonce);data.set('yh_token',credentials.token);data.set('source',root.dataset.source);
      const result=await post(data);
      if(!result.success){credentials=null;throw Error();}
      if(result.data.fresh) document.dispatchEvent(new Event('yh:inquiry-created'));
      completed=true;status.textContent='Inquiry saved. Continue in WhatsApp and tap Send to message our team.';
      const link=root.querySelector('.yh-wa-continue');
      link.href=new URL(result.data.url).origin;link.hidden=false;
      link.addEventListener('click',event=>{
        event.preventDefault();
        window.open(result.data.url,'_blank','noopener,noreferrer');
      });
      submit.textContent='Inquiry saved';window.location.assign(result.data.url);
    }catch(error){status.textContent='We could not confirm your submission. Try again, or use the direct WhatsApp link above.';}
    finally{busy=false;submit.disabled=completed;}
  });
})();
