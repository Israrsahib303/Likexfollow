<?php
require_once __DIR__.'/../includes/helpers.php';
require_once __DIR__.'/../includes/AiEngine.php';
requireLogin();
$enabled=($GLOBALS['settings']['ai_tools_enabled']??'1')==='1';
$connection=$enabled?(new AiEngine($db))->current():null;
include '_header.php';
?>
<main class="il-dash il-wrap il-writing">
    <span class="il-kicker">Creator workspace</span>
    <h1 class="il-heading">Service finder & writing tools</h1>
    <?php if (!$enabled):?>
        <section class="il-panel"><p>Writing tools are currently disabled.</p><a class="il-light" href="../services.php">Explore services</a></section>
    <?php else:?>
        <div class="il-split">
            <section class="il-panel">
                <div class="il-section-head"><h2>Choose a tool</h2></div>
                <div class="il-writing-grid">
                <?php foreach (['finder'=>['Service finder','Search for a channel, service or category.']]+AiEngine::TASKS as $id=>[$label,$hint]):
                    if ($id==='notice' || (!$connection && $id!=='finder')) continue;?>
                    <button type="button" data-tool="<?=$id?>" aria-pressed="<?=$id==='finder'?'true':'false'?>" data-hint="<?=lfE($hint)?>" class="il-light"><?=lfIcon(['finder'=>'search','plan'=>'clock','email'=>'send','audit'=>'chart','bio'=>'user','reply'=>'support'][$id]??'spark',17)?> <?=lfE($label)?></button>
                <?php endforeach;?>
                </div>
                <?php if (!$connection):?><p class="il-note">Service search runs on this catalog. AI writing needs a provider connection from the site administrator.</p><?php endif;?>
                <form class="il-form" id="il-brief" method="post" action="ai_helper.php">
                    <input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>"><input type="hidden" name="tool_id" value="finder">
                    <label><span id="il-hint">Search for a channel, service or category.</span>
                        <textarea required name="user_input" rows="4" maxlength="2000" placeholder="Enter details"></textarea></label>
                    <?php if ($connection):?><small id="il-privacy" class="il-note" hidden>Writing requests go to <?=lfE($connection['provider'])?>. Exclude private details. Review the result before publishing.</small><?php endif;?>
                    <button class="il-action">Search catalog</button>
                </form>
            </section>
            <section class="il-panel">
                <div class="il-section-head"><h2>Results</h2><button id="il-copy" type="button" class="il-light" hidden>Copy</button></div>
                <div id="il-output" role="status">Your results will appear here.</div>
            </section>
        </div>
    <?php endif;?>
</main>
<?php if ($enabled):?>
<script>
(()=>{
    const tools=[...document.querySelectorAll('[data-tool]')],form=document.querySelector('#il-brief');
    const btn=form.querySelector('button'),copy=document.querySelector('#il-copy'),out=document.querySelector('#il-output');
    const label=()=>form.elements.tool_id.value==='finder'?'Search catalog':'Generate draft';
    tools.forEach(t=>t.addEventListener('click',()=>{
        tools.forEach(x=>x.setAttribute('aria-pressed',String(x===t)));
        form.elements.tool_id.value=t.dataset.tool;
        document.querySelector('#il-hint').textContent=t.dataset.hint;
        const privacy=document.querySelector('#il-privacy');
        if(privacy) privacy.hidden=t.dataset.tool==='finder';
        btn.textContent=label();
        form.elements.user_input.focus();
    }));
    form.addEventListener('submit',async ev=>{
        ev.preventDefault();if(btn.disabled)return;
        copy.hidden=true;btn.disabled=true;tools.forEach(t=>t.disabled=true);
        out.textContent='Working…';btn.textContent='Working…';
        try{
            const r=await fetch(form.action,{method:'POST',body:new FormData(form)});
            const result=await r.json();
            if(!r.ok){out.textContent=result.error||'Please retry.';return;}
            if(result.services){
                out.replaceChildren();
                if(!result.services.length)out.textContent='No matching services. Try a shorter keyword.';
                result.services.forEach(s=>{
                    const a=document.createElement('a'),wrap=document.createElement('span'),b=document.createElement('b'),info=document.createElement('small');
                    b.textContent='#'+s.id+' · '+s.name;info.textContent=s.rate+' · '+s.range;
                    wrap.append(b,info);a.href='../service.php?id='+s.id;a.className='il-path';a.append(wrap);out.append(a);
                });
            }else{out.textContent=result.reply;copy.hidden=false;copy.textContent='Copy';}
        }catch{out.textContent='Could not reach the tool. Try again.';}
        finally{
            btn.disabled=false;tools.forEach(t=>t.disabled=false);btn.textContent=label();
            if(innerWidth<930)out.scrollIntoView({block:'center'});
        }
    });
    copy.addEventListener('click',async()=>{
        try{await navigator.clipboard.writeText(out.textContent);copy.textContent='Copied';}
        catch{const selection=window.getSelection();selection.selectAllChildren(out);copy.textContent='Selected';}
    });
})();
</script>
<?php endif; include '_footer.php';
