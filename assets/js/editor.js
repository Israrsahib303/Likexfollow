(() => {
 const form=document.querySelector('#il-brand-form'), preview=document.querySelector('#il-preview');
 const keys={theme_primary:'primary',theme_hover:'deep',theme_accent:'accent',bg_color:'canvas',card_color:'paper',text_color:'ink',text_muted_color:'muted'};
 const presets={iris:['#6324ce','#4820a6','#a482fb','#faf9ff','#ffffff','#201634','#665d79'],plum:['#782195','#4e1366','#d38ae9','#fff9ff','#ffffff','#331e40','#715879'],orchid:['#4e39d7','#3921ac','#ab95ff','#f7f6ff','#ffffff','#1e1d42','#605c79']};
 function update(){
   const f=form.elements, dark=f.theme_default.value==='dark';
   const night={canvas:'#100b1d',paper:'#20172e',ink:'#faf7ff',muted:'#c1b7d4'};
   for (const [key,name] of Object.entries(keys)) preview.style.setProperty('--il-'+name,dark && night[name] || f[key].value);
   preview.style.setProperty('--il-grad','linear-gradient(128deg,var(--il-primary),var(--il-deep))');
   preview.style.setProperty('--il-font',(f.ui_font.value==='System'?'system-ui':f.ui_font.value)+',system-ui,sans-serif');
   preview.style.setProperty('--il-r',f.ui_radius.value+'px');
   preview.querySelectorAll('[data-field]').forEach(node=>node.textContent=f[node.dataset.field].value);
   document.getElementById('il-owner-sample').hidden=!f.show_owner.checked;
   document.querySelectorAll('[data-image]').forEach(img=>{
      const field=f[img.dataset.image],file=field.files[0];
      img.hidden=!!f['remove_'+img.dataset.image]?.checked || (img.dataset.image==='owner_image' && !file && !f.remove_owner_image);
      if(file && field.dataset.file!==file.name+file.lastModified){
        if(img.src.startsWith('blob:')) URL.revokeObjectURL(img.src);
        img.src=URL.createObjectURL(file);
        field.dataset.file=file.name+file.lastModified;
      }
   });
 }
 form.addEventListener('input',update);
 form.querySelectorAll('[data-preset]').forEach(btn=>btn.addEventListener('click',()=>{
   Object.keys(keys).forEach((k,i)=>form.elements[k].value=presets[btn.dataset.preset][i]);
   update();
 }));
 update();
})();
