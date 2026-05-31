// assets/js/panel.js — TEKNOTEL Panel

// Toast bildirimi
function toast(msg, type='success', duration=3000){
  const t=document.getElementById('toast');
  if(!t)return;
  t.textContent=msg;t.className=type;t.style.display='block';
  clearTimeout(t._t);t._t=setTimeout(()=>t.style.display='none',duration);
}

// AJAX helper
async function ajax(url, data){
  const fd=new FormData();
  for(const[k,v]of Object.entries(data)) fd.append(k,v);
  const r=await fetch(url,{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
  return r.json();
}

// Mobil sidebar
function openSidebar(){
  document.getElementById('sidebar').classList.add('open');
  document.getElementById('mobOverlay').classList.add('open');
  document.body.style.overflow='hidden';
}
function closeSidebar(){
  document.getElementById('sidebar').classList.remove('open');
  document.getElementById('mobOverlay').classList.remove('open');
  document.body.style.overflow='';
}

// Swipe to close sidebar
let _tsX=0;
document.addEventListener('DOMContentLoaded',()=>{
  document.getElementById('sidebar')?.addEventListener('touchstart',e=>_tsX=e.touches[0].clientX,{passive:true});
  document.getElementById('sidebar')?.addEventListener('touchend',e=>{if(e.changedTouches[0].clientX-_tsX<-50)closeSidebar();},{passive:true});
});

// Drawer helper
function openDrawer(id){document.getElementById(id)?.classList.add('open');document.body.style.overflow='hidden';}
function closeDrawer(id){document.getElementById(id)?.classList.remove('open');document.body.style.overflow='';}

// Modal helper
function openModal(id){document.getElementById(id)?.classList.add('open');document.body.style.overflow='hidden';}
function closeModal(id){document.getElementById(id)?.classList.remove('open');document.body.style.overflow='';}

// ESC ile kapat
document.addEventListener('keydown',e=>{
  if(e.key==='Escape'){
    document.querySelectorAll('.drawer.open').forEach(d=>d.classList.remove('open'));
    document.querySelectorAll('.modal.open').forEach(m=>m.classList.remove('open'));
    document.body.style.overflow='';
  }
});

// WA Emoji resolver
const _emoji={
  ':wave:':String.fromCodePoint(0x1F44B),
  ':party:':String.fromCodePoint(0x1F389),
  ':smile:':String.fromCodePoint(0x1F60A),
  ':tool:':String.fromCodePoint(0x1F527),
  ':check:':String.fromCodePoint(0x2705),
  ':cal:':String.fromCodePoint(0x1F4C5),
  ':phone:':String.fromCodePoint(0x1F4DE),
  ':cake:':String.fromCodePoint(0x1F382),
  ':star:':String.fromCodePoint(0x2B50),
  ':shield:':String.fromCodePoint(0x1F6E1),
  ':pray:':String.fromCodePoint(0x1F64F),
  ':money:':String.fromCodePoint(0x1F4B0),
};
function resolveEmoji(msg){
  return Object.entries(_emoji).reduce((m,[k,v])=>m.replaceAll(k,v),msg);
}

// WA gönder
function sendWA(phone, message){
  let p=(phone||'').replace(/\D/g,'');
  if(p.startsWith('0')) p='90'+p.slice(1);
  if(!p.startsWith('90')) p='90'+p;
  window.open('https://wa.me/'+p+'?text='+encodeURIComponent(resolveEmoji(message)),'_blank');
}

// Para formatla
function formatMoney(n){
  return '₺'+Number(n||0).toLocaleString('tr-TR',{minimumFractionDigits:0,maximumFractionDigits:2});
}


// UTF-8 safe base64 decode — atob() Latin-1 kullandığı için Türkçe bozuluyor
function b64DecodeUTF8(str){
  try{
    return JSON.parse(decodeURIComponent(atob(str).split('').map(c=>'%'+('00'+c.charCodeAt(0).toString(16)).slice(-2)).join('')));
  }catch(e){
    try{return JSON.parse(atob(str));}catch(e2){return {};}
  }
}

