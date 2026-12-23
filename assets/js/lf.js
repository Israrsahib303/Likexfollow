(() => {
  const toggle = document.querySelector('.lf-toggle');
  const links = document.getElementById('lf-public-links');
  const admin = document.querySelector('.lf-admin .mobile-toggle');
  const sidebar = document.getElementById('lf-sidebar');
  const shade = document.querySelector('.lf-admin-shade');
  const drawer = document.getElementById('drawerPanel');
  const trigger = document.getElementById('hamBtn');
  function showMenu(open) {
    links.classList.toggle('is-open',open);
    toggle.setAttribute('aria-expanded',String(open));
  }
  function showAdmin(open) {
    sidebar.classList.toggle('show',open);
    admin.setAttribute('aria-expanded',String(open));
    shade.classList.toggle('active',open);
    document.body.style.overflow=open?'hidden':'';
    if(open) sidebar.querySelector('a')?.focus(); else admin.focus();
  }
  toggle?.addEventListener('click',()=>showMenu(!links.classList.contains('is-open')));
  admin?.addEventListener('click',()=>showAdmin(!sidebar.classList.contains('show')));
  shade?.addEventListener('click',()=>showAdmin(false));
  document.addEventListener('click',e=>{
    if(toggle && !e.target.closest('.lf-toggle')) showMenu(false);
  });
  if(trigger && drawer) {
    const update=()=>{
      const open=drawer.classList.contains('open');
      trigger.setAttribute('aria-expanded',String(open));
      drawer.inert=!open;
      if(open) drawer.querySelector('button,a')?.focus(); else if(drawer.contains(document.activeElement)) trigger.focus();
    };
    new MutationObserver(update).observe(drawer,{attributes:true,attributeFilter:['class']});
    update();
  }
  document.addEventListener('keydown',e=>{
    if(e.key!=='Escape') return;
    if(links?.classList.contains('is-open')) { showMenu(false); toggle.focus(); }
    if(sidebar?.classList.contains('show')) showAdmin(false);
    if(drawer?.classList.contains('open')) { trigger.click(); trigger.focus(); }
  });
  window.addEventListener('resize',()=>{
    if(innerWidth>1024 && sidebar?.classList.contains('show')) showAdmin(false);
    if(innerWidth>1150 && drawer?.classList.contains('open')) trigger.click();
  });
})();
