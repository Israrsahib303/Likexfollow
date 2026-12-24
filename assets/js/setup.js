// Enhancement only. Every step is a native form POST.
(() => {
  const mode = document.querySelector('.mode');
  const setMode = dark => {
    document.documentElement.dataset.mode = dark ? 'dark' : 'light';
    mode.setAttribute('aria-pressed', String(dark));
  };
  let dark = window.matchMedia('(prefers-color-scheme: dark)').matches;
  try {
    const saved = sessionStorage.getItem('lf-setup-mode');
    if (saved) dark = saved === 'dark';
  } catch {}
  setMode(dark);
  mode.hidden = false;
  mode.addEventListener('click', () => {
    setMode(document.documentElement.dataset.mode !== 'dark');
    try { sessionStorage.setItem('lf-setup-mode', document.documentElement.dataset.mode); } catch {}
  });
  document.querySelectorAll('.reveal').forEach(button => {
    const input = document.getElementById(button.getAttribute('aria-controls'));
    button.hidden = false;
    button.addEventListener('click', () => {
      const visible = input.type === 'password';
      input.type = visible ? 'text' : 'password';
      button.setAttribute('aria-pressed', String(visible));
      button.setAttribute('aria-label', (visible ? 'Hide ' : 'Show ') + input.labels[0].textContent.toLowerCase());
    });
  });
  const form = document.querySelector('form');
  if (!form) return;
  const status = form.querySelector('[role=status]');
  form.addEventListener('submit', event => {
    if (event.submitter?.name === 'back') return;
    form.setAttribute('aria-busy', 'true');
    status.textContent = form.elements.dbpass ? 'Checking MySQL…' :
      form.elements.setup ? 'Checking access…' : 'Updating the database. Keep this page open.';
  });
  window.addEventListener('pageshow', () => {
    form.removeAttribute('aria-busy');
    status.textContent = '';
    document.querySelectorAll('.reveal[aria-pressed=true]').forEach(button => button.click());
  });
})();
