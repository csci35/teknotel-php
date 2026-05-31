  </div><!-- /content -->
</main>
</div><!-- /shell -->

<!-- ── MOBİL BOTTOM TAB BAR ─────────────────────────── -->
<?php $slug = $_SESSION['store_slug'] ?? $store['slug']; $role = $_SESSION['role'] ?? ''; ?>
<nav class="mob-tabbar">
  <a href="<?= BASE ?>/<?= $slug ?>/dashboard" class="mob-tab <?= $page==='dashboard'?'active':'' ?>">
    <i class="ti ti-layout-dashboard"></i><span>Ana Sayfa</span>
  </a>
  <a href="<?= BASE ?>/<?= $slug ?>/workorder" class="mob-tab <?= $page==='workorder'?'active':'' ?>">
    <i class="ti ti-clipboard-list"></i><span>Servis Kaydı</span>
  </a>
  <a href="<?= BASE ?>/<?= $slug ?>/tracking" class="mob-tab <?= $page==='tracking'?'active':'' ?>">
    <i class="ti ti-layout-columns"></i><span>Takip</span>
  </a>
  <?php if(in_array($role,['manager','cashier','superadmin'])): ?>
  <a href="<?= BASE ?>/<?= $slug ?>/customers" class="mob-tab <?= $page==='customers'?'active':'' ?>">
    <i class="ti ti-users"></i><span>Müşteriler</span>
  </a>
  <?php endif; ?>
  <a href="#" class="mob-tab" onclick="openSidebar();return false;">
    <i class="ti ti-menu-2"></i><span>Menü</span>
  </a>
</nav>

<script src="<?= BASE ?>/assets/js/panel.js"></script>
<script>
// Mağaza değişkenleri
const STORE_ID   = <?= (int)$storeId ?>;
const STORE_SLUG = '<?= h($store['slug']) ?>';
const STORE_NAME = '<?= addslashes($store["name"]) ?>';
const USER_ROLE  = '<?= h($_SESSION['role']??'') ?>';

// Global arama
let _gsTimer=null, _gsIdx=-1;
function globalSearchFn(val){
  const cl=document.getElementById('searchClear');
  const kb=document.getElementById('searchKbd');
  if(cl) cl.style.display=val?'block':'none';
  if(kb) kb.style.display=val?'none':'';
  clearTimeout(_gsTimer);
  if(val.length<2){hideSearch();return;}
  _gsTimer=setTimeout(async()=>{
    try {
      const r=await fetch(`<?= BASE ?>/${STORE_SLUG}/search?q=${encodeURIComponent(val)}`,{credentials:'include'});
      const d=await r.json();
      renderSearch(d.results||[],val);
    } catch(e){ hideSearch(); }
  },220);
}
function renderSearch(results,q){
  const drop=document.getElementById('searchDrop');
  _gsIdx=-1;
  if(!results.length){
    drop.innerHTML=`<div class="search-empty">"${q}" için sonuç bulunamadı</div>`;
    drop.style.display='block';return;
  }
  const icons={customer:'ti-user',workorder:'ti-clipboard-list',part:'ti-package'};
  const labels={customer:'Müşteri',workorder:'Servis Kaydı',part:'Parça'};
  let html='',idx=0,lastType='';
  results.forEach(r=>{
    if(r.type!==lastType){
      html+=`<div class="search-group-label">${labels[r.type]||r.type}</div>`;
      lastType=r.type;
    }
    const hl=(t)=>t?t.replace(new RegExp('('+q.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')+')','gi'),'<mark>$1</mark>'):'';
    html+=`<div class="search-item" data-url="${r.url}" data-idx="${idx}">
      <i class="ti ${icons[r.type]||'ti-search'} search-item-icon"></i>
      <div class="search-item-body">
        <div class="search-item-title">${hl(r.title||'')}</div>
        <div class="search-item-sub">${r.sub||''}</div>
      </div>
      ${r.badge?`<span class="search-badge search-badge-${r.badge_color||'gray'}">${r.badge}</span>`:''}
    </div>`;
    idx++;
  });
  drop.innerHTML=html;
  drop.style.display='block';
  // Event delegation ile tıklama
  drop.querySelectorAll('.search-item').forEach(el=>{
    el.addEventListener('mouseenter',()=>{
      _gsIdx=parseInt(el.dataset.idx);
      drop.querySelectorAll('.search-item').forEach((e,i)=>e.classList.toggle('active',i===_gsIdx));
    });
    el.addEventListener('click',()=>goSearch(el.dataset.url));
  });
}
function showSearchDrop(){const d=document.getElementById('searchDrop');if(d&&d.innerHTML)d.style.display='block';}
function hideSearch(){const d=document.getElementById('searchDrop');if(d)d.style.display='none';_gsIdx=-1;}
function clearSearch(){
  const inp=document.getElementById('globalSearch');
  const clr=document.getElementById('searchClear');
  const kbd=document.getElementById('searchKbd');
  if(inp){inp.value='';inp.focus();}
  if(clr)clr.style.display='none';
  if(kbd)kbd.style.display='';
  hideSearch();
}
function goSearch(url){hideSearch();clearSearch();if(url)location.href=url;}
function searchKeyNav(e){
  const drop=document.getElementById('searchDrop');
  if(!drop||drop.style.display==='none')return;
  const items=drop.querySelectorAll('.search-item');
  if(!items.length)return;
  if(e.key==='ArrowDown'){e.preventDefault();_gsIdx=Math.min(_gsIdx+1,items.length-1);items.forEach((el,i)=>el.classList.toggle('active',i===_gsIdx));items[_gsIdx]?.scrollIntoView({block:'nearest'});}
  else if(e.key==='ArrowUp'){e.preventDefault();_gsIdx=Math.max(_gsIdx-1,0);items.forEach((el,i)=>el.classList.toggle('active',i===_gsIdx));items[_gsIdx]?.scrollIntoView({block:'nearest'});}
  else if(e.key==='Enter'){e.preventDefault();const a=_gsIdx>=0?items[_gsIdx]:items[0];if(a)goSearch(a.dataset.url);}
  else if(e.key==='Escape'){clearSearch();}
}
document.addEventListener('click',e=>{if(!e.target.closest('#searchWrap'))hideSearch();});
document.addEventListener('keydown',e=>{
  if((e.metaKey||e.ctrlKey)&&e.key==='k'){e.preventDefault();document.getElementById('globalSearch')?.focus();}
});
</script>
</body>
</html>
