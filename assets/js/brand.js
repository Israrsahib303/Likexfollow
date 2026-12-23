(() => {
  const root = document.documentElement, config = window.ilConfig;
  const key = 'appearance:' + config.base;
  function mode(value) {
    root.dataset.mode = value === 'dark' ? 'dark' : 'light';
    document.querySelectorAll('.il-mode').forEach(button => {
      button.setAttribute('aria-pressed',String(root.dataset.mode==='dark'));
      button.title=root.dataset.mode==='dark'?'Use light mode':'Use dark mode';
    });
  }
  root.classList.add('il-site');
  root.dataset.area=config.area;
  root.dataset.motion=config.motion?'on':'off';
  try { mode(localStorage.getItem(key) || config.mode); } catch { mode(config.mode); }
  addEventListener('storage',event=>{if (event.key===key) mode(event.newValue || config.mode);});
  addEventListener('DOMContentLoaded',()=>{
    if (!document.querySelector('.il-mode')) {
      const button=document.createElement('button');
      button.className='il-mode il-docked';
      button.type='button';
      button.setAttribute('aria-label','Switch color theme');
      button.innerHTML='<svg width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" fill="none"><circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 1 0 18Z" fill="currentColor"/></svg>';
      document.body.append(button);
    }
    mode(root.dataset.mode);
    document.querySelectorAll('.il-mode').forEach(btn=>btn.addEventListener('click',()=>{
      mode(root.dataset.mode==='light'?'dark':'light');
      try { localStorage.setItem(key,root.dataset.mode); } catch {}
    }));
    const motion=config.motion && !matchMedia('(prefers-reduced-motion: reduce)').matches;
    if(motion && 'IntersectionObserver' in window){
      const observer=new IntersectionObserver(entries=>entries.forEach(entry=>{
        if(!entry.isIntersecting)return;
        const el=entry.target;
        observer.unobserve(el);
        el.classList.add('il-visible');
        if(el.dataset.count && /^\d+$/.test(el.dataset.count)) {
          const start=performance.now(), amount=Number(el.dataset.count);
          const tick=now=>{
            const t=Math.min(1,(now-start)/700);
            el.textContent=Math.round(amount*(1-(1-t)**3)).toLocaleString('en');
            if(t<1)requestAnimationFrame(tick);
          };
          requestAnimationFrame(tick);
        }
      }),{threshold:.06});
      document.querySelectorAll('[data-enter],[data-count]').forEach(el=>observer.observe(el));
    }
    const capsule=document.querySelector('.neo-capsule');
    if (capsule) {
      const inner=capsule.querySelector('.nav-inner'), desk=capsule.querySelector('.desk-menu');
      const fit=()=>{
        capsule.classList.remove('is-condensed');
        const logo=inner.querySelector('.logo-area');
        if (desk.clientWidth && (desk.scrollWidth>desk.clientWidth+3 || logo.scrollWidth>logo.clientWidth+3 ||
            logo.clientWidth<88 || inner.scrollWidth>inner.clientWidth+3)) capsule.classList.add('is-condensed');
      };
      fit();window.addEventListener('resize',fit);
      if (document.fonts) document.fonts.ready.then(fit);
      window.addEventListener('load',fit,{once:true});
    }
    const menu=document.querySelector('#il-find');
    if (menu) {
      const field=menu.querySelector('input');
      const items=Array.from(menu.querySelectorAll('a'));
      const empty=menu.querySelector('p');
      function search(){
        const term=field.value.toLowerCase().trim();
        items.forEach(a=>a.hidden=!a.textContent.toLowerCase().includes(term));
        empty.hidden=items.some(a=>!a.hidden);
      }
      function open(){ if(menu.open)return;
        if (document.getElementById('drawerPanel')?.classList.contains('open')) document.getElementById('hamBtn')?.click();
        if (document.getElementById('lf-sidebar')?.classList.contains('show')) document.querySelector('.lf-admin .mobile-toggle')?.click();
 field.value=''; search(); menu.showModal(); field.focus(); }
      document.querySelectorAll('[data-find]').forEach(btn=>btn.addEventListener('click',open));
      menu.addEventListener('click',e=>{if(e.target===menu)menu.close();});
      field.addEventListener('input',search);
      field.addEventListener('keydown',e=>{if(e.key==='Enter')items.find(a=>!a.hidden)?.click();});
      document.addEventListener('keydown',e=>{if((e.metaKey||e.ctrlKey)&&e.key.toLowerCase()==='k'){e.preventDefault();open();}});
    }
  });
})();
