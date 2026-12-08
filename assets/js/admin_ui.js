(function(){
  if(!document.body.classList.contains('admin-login')){
    try{if(localStorage.getItem('sidia_theme')==='dark')document.body.classList.add('dark-mode');}catch(e){}
  }
  document.querySelectorAll('.password-toggle').forEach(function(button){
    button.addEventListener('click',function(){
      const input=document.getElementById(button.dataset.target);if(!input)return;
      const show=input.type==='password';input.type=show?'text':'password';
      button.textContent=show?'Sembunyikan':'Lihat';button.setAttribute('aria-pressed',show?'true':'false');
    });
  });
  document.querySelectorAll('[data-admin-theme]').forEach(function(button){
    button.addEventListener('click',function(){
      const dark=document.body.classList.toggle('dark-mode');
      try{localStorage.setItem('sidia_theme',dark?'dark':'light');}catch(e){}
      button.setAttribute('aria-pressed',dark?'true':'false');
    });
    button.setAttribute('aria-pressed',document.body.classList.contains('dark-mode')?'true':'false');
  });
  // Notifikasi status sekali tampil: modal native, dengan pesan inline bila JS/dialog tidak didukung.
  const notice=document.getElementById('status-notice');
  if(notice){
    const fallback=document.getElementById('status-notice-fallback');
    if(typeof notice.showModal==='function'){
      try{
        notice.showModal();
        if(fallback)fallback.hidden=true;
        notice.addEventListener('click',function(event){if(event.target===notice)notice.close();});
      }catch(e){/* Biarkan pesan inline tetap terlihat. */}
    }
    try{
      const url=new URL(window.location.href);
      url.searchParams.delete('notice');
      window.history.replaceState(window.history.state,'',url.toString());
    }catch(e){}
  }
})();
