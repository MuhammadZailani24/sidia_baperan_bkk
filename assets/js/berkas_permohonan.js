(function(){
  const form=document.querySelector('form[data-sb-form]'); if(!form)return;
  const nationality=document.getElementById('kebangsaan');
  const other=document.getElementById('kebangsaan_lain');
  const companion=document.getElementById('doc_ktp_pendamping');
  function sync(){
    if(nationality&&other){const show=nationality.value==='Yang lain';document.getElementById('sb-nationality-other').hidden=!show;other.required=show;other.disabled=!show;}
    if(companion){const required=['nama_pendamping','hp_pendamping'].some(k=>document.getElementById(k).value.trim()!=='');companion.required=required;document.getElementById('sb-companion-star').hidden=!required;}
  }
  form.addEventListener('input',sync);sync();
  form.querySelectorAll('input[type=file][data-max]').forEach(input=>{
    input.addEventListener('change',()=>{const f=input.files[0];input.setCustomValidity(f&&f.size>Number(input.dataset.max)?'Ukuran file melebihi batas '+(Number(input.dataset.max)/1048576)+' MB.':'');if(!input.checkValidity())input.reportValidity();});
  });
  form.addEventListener('submit',()=>{const btn=form.querySelector('button[type=submit]');if(btn){btn.disabled=true;btn.textContent='Mengirim permohonan…';}});
  window.addEventListener('pageshow',()=>{const btn=form.querySelector('button[type=submit]');if(btn){btn.disabled=false;btn.textContent='Kirim Permohonan';}});
})();
