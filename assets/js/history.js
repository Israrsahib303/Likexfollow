(() => {
  const sync = document.getElementById('history-sync');
  const results = document.getElementById('history-results');
  const url = new URL(location.href);
  url.searchParams.set('view', 'orders');
  const ready = 'Checking for updates every 30 seconds';
  let loading = false;
  sync.textContent = ready;
  async function refresh() {
    if (loading || document.hidden || results.contains(document.activeElement)) return;
    loading = true;
    try {
      const response = await fetch(url, {cache:'no-store', redirect:'error', signal:AbortSignal.timeout(12000)});
      if (!response.ok) throw new Error();
      const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
      const fresh = doc.querySelector('#history-results');
      if (!fresh) throw new Error();
      if (!results.contains(document.activeElement) && !results.isEqualNode(fresh)) {
        results.replaceChildren(...fresh.childNodes);
      }
      sync.textContent = ready;
    } catch {
      sync.textContent = 'Updates paused. Refresh the page if this continues.';
    } finally {
      loading = false;
    }
  }
  setInterval(refresh, 30000);
  document.addEventListener('visibilitychange', refresh);
  function timers() {
    if (document.hidden) return;
    results.querySelectorAll('button[data-wait]').forEach(button => {
      button.deadline ??= Date.now() + Number(button.dataset.wait) * 1000;
      const left = Math.max(0, Math.ceil((button.deadline - Date.now()) / 1000));
      if (left === 0) {
        button.disabled = false;
        button.removeAttribute('data-wait');
        button.textContent = 'Request refill';
        return;
      }
      const time = [Math.floor(left/3600), Math.floor(left/60)%60, left%60];
      button.textContent = 'Refill in ' + time.map(x => String(x).padStart(2,'0')).join(':');
    });
  }
  timers();
  setInterval(timers, 1000);
  results.addEventListener('submit', event => {
    const {confirm:message} = event.target.dataset;
    if (message && !window.confirm(message)) event.preventDefault();
    else if (event.submitter) event.submitter.disabled = true;
  });
  results.addEventListener('click', async event => {
    const button = event.target.closest('[data-copy]');
    if (!button) return;
    try {
      await navigator.clipboard.writeText(button.dataset.copy);
      sync.textContent = 'Copied to clipboard';
      const content = [...button.childNodes];
      button.disabled = true;
      button.textContent = 'Copied';
      setTimeout(() => {
        button.replaceChildren(...content);
        button.disabled = false;
        sync.textContent = ready;
      }, 1600);
    } catch {
      window.prompt('Copy this value', button.dataset.copy);
    }
  });
})();
