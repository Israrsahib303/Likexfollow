(() => {
  const list = document.getElementById('is-thread');
  const status = document.getElementById('is-sync');
  const url = new URL(location.href);
  url.searchParams.set('conversation','1');
  const notice = 'Checking for messages every 15 seconds';
  status.textContent = notice;
  let busy = false;
  const scrollToLast = () => {
    const box = list.querySelector('.is-messages');
    box.scrollTop = box.scrollHeight;
  };
  scrollToLast();
  async function refresh() {
    if (document.hidden || busy || list.dataset.state === 'closed') return;
    busy = true;
    try {
      const res = await fetch(url, {cache:'no-store',redirect:'error',signal:AbortSignal.timeout(12000)});
      if (!res.ok) throw new Error();
      const next = new DOMParser().parseFromString(await res.text(),'text/html').getElementById('is-thread');
      if (!next) throw new Error();
      status.textContent = notice;
      if (!list.isEqualNode(next)) {
        const box = list.querySelector('.is-messages');
        const nearBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 40;
        const position = box.scrollTop;
        list.replaceChildren(...next.childNodes);
        list.dataset.state = next.dataset.state;
        if (nearBottom) scrollToLast();
        else list.querySelector('.is-messages').scrollTop = position;
        if (list.dataset.state === 'closed') {
          status.textContent = 'This ticket is closed.';
          const reply = document.getElementById('is-reply');
          if (reply) {
            reply.querySelectorAll('button').forEach(b => b.hidden = true);
            reply.querySelector('textarea').readOnly = true;
            reply.hidden = !reply.querySelector('textarea').value;
          }
        }
      }
    } catch {
      status.textContent = 'Messages paused. Refresh if the connection does not recover.';
    } finally { busy = false; }
  }
  document.addEventListener('visibilitychange',refresh);
  setInterval(refresh,15000);
})();
