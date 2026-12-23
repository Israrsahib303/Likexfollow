(() => {
  const el=id=>document.getElementById('il-'+id);
  let data=JSON.parse(el('series').textContent),metric='n',busy=false;
  function paint(){
    el('from').textContent=data.points[0].label;
    el('count').textContent=data.count.toLocaleString('en');
    el('volume').textContent=data.total;
    el('reconcile').hidden=!data.legacy;
    const max=Math.max(...data.points.map(item=>item[metric]),1);
    el('bars').replaceChildren(...data.points.map((point,i)=>{
      const bar=document.createElement('button');
      bar.type='button';
      const label=point.label+' · '+(metric==='n'?point.n+(point.n===1?' order':' orders'):point.value);
      const show=()=>el('day').textContent=label;
      bar.title=label;
      bar.setAttribute('aria-label',label);
      bar.style.setProperty('--size',point[metric]*100/max+'%');
      bar.style.setProperty('--delay',Math.min(i*20,220)+'ms');
      for(const event of ['pointerenter','focus','click'])bar.addEventListener(event,show);
      return bar;
    }));
    el('day').textContent=data.count?'Select a day':'No orders in this period';
  }
  document.querySelectorAll('[data-metric]').forEach(button=>button.addEventListener('click',()=>{
    metric=button.dataset.metric;
    document.querySelectorAll('[data-metric]').forEach(b=>b.setAttribute('aria-pressed',String(b===button)));
    paint();
  }));
  async function refresh(){
    if(document.hidden||busy)return;
    busy=true;
    const width=el('window').value;
    const endpoint = new URL('index.php',location.href);
    endpoint.searchParams.set('refresh','1');endpoint.searchParams.set('days',width);
    try {
      const r=await fetch(endpoint,{cache:'no-store'});
      if(!r.ok) throw Error();
      const response=await r.json();
      if(response.series && JSON.stringify(response.series)!==JSON.stringify(data)){data=response.series;paint();}
      if(response.buyer){
        const buyer=response.buyer;
        document.querySelectorAll('[data-stat]').forEach(n=>n.textContent=buyer[n.dataset.stat]);
        const rows=el('recent');
        const current=JSON.stringify(buyer.orders);
        if(current!==rows.dataset.current && buyer.orders.length){
          rows.dataset.current=current;
          rows.replaceChildren(...buyer.orders.map(o=>{
            const a=document.createElement('a'),b=document.createElement('b'),s=document.createElement('span');
            a.className='il-recent';a.href='smm_history.php?search='+o.id;
            b.textContent='#'+o.id+' · '+o.name;
            s.textContent=o.state+' · '+o.amount;
            a.append(b,s);
            return a;
          }));
        }
      }
      if(response.tiles) {
        const tiles=document.getElementById('lf-tiles');
        response.tiles.forEach(([name,value],i)=>{
          const node=tiles.children[i]?.querySelector('strong');
          if(node)node.textContent=value;
        });
        const list=document.getElementById('lf-orders');
        if(list && response.orders.length) list.replaceChildren(...response.orders.map(o=>{
          const d=document.createElement('div'),b=document.createElement('b'),s=document.createElement('span');
          d.className='il-recent';b.textContent='#'+o.id+' · '+o.service;s.textContent=o.state;
          d.append(b,s);return d;
        }));
      }
      el('updated').textContent='Updated '+(response.time||response.buyer.time);
    }catch{el('updated').textContent='Refresh failed. Showing previous data.';el('window').value=String(data.points.length);}
    finally{busy=false;if(el('window').value!==width && data.points.length!==+el('window').value)refresh();}
  }
  el('window').addEventListener('change',refresh);
  document.addEventListener('visibilitychange',refresh);
  el('refresh').addEventListener('click',refresh);
  setInterval(refresh,30000);
  paint();
})();
