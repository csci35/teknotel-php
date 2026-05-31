<?php
// store/partials/customer_detail.php — Müşteri Detay Kartı
$bd = $cust['birth_date'] ? new DateTime($cust['birth_date']) : null;
$age = $bd ? (new DateTime())->diff($bd)->y : null;
$isBday = $bd && date('m-d') === $bd->format('m-d');
$cTags = array_filter(array_map('trim', explode(',', $cust['tags']??'')));

$stLbl=['received'=>'Teslim Alındı','diagnosis'=>'Teşhis','repair'=>'Onarımda','ready'=>'Hazır','delivered'=>'Teslim Edildi','cancelled'=>'İptal'];
$stCls=['received'=>'s-received','diagnosis'=>'s-diagnosis','repair'=>'s-repair','ready'=>'s-ready','delivered'=>'s-delivered','cancelled'=>'s-cancelled'];
?>
<style>
#toast{position:fixed;top:68px;right:20px;z-index:9999;padding:.65rem 1.1rem;border-radius:10px;font-size:.78rem;font-weight:500;box-shadow:0 4px 16px rgba(0,0,0,.1);display:none;}
#toast.success{background:var(--green);color:#fff;}
#toast.error{background:var(--red);color:#fff;}
.tl-line{position:absolute;left:11px;top:32px;bottom:0;width:1.5px;background:var(--border);}
</style>
<div id="toast"></div>

<!-- Geri + başlık -->
<div style="display:flex;align-items:center;gap:.75rem;margin-bottom:1.5rem;flex-wrap:wrap;">
  <a href="<?= BASE ?>/<?= h($slug) ?>/customers" class="btn btn-outline btn-sm">← Geri</a>
  <span style="font-size:.75rem;color:var(--t3);">Müşteriler /</span>
  <span style="font-size:.88rem;font-weight:500;"><?= h($cust['name']) ?></span>
  <div style="margin-left:auto;display:flex;gap:.5rem;">
    <button onclick="openModal('editModal')" class="btn btn-outline btn-sm"><i class="ti ti-edit"></i> Düzenle</button>
    <button onclick="openWAModal()" class="btn btn-sm" style="background:#25d366;color:#fff;border:none;"><i class="ti ti-brand-whatsapp"></i> WhatsApp</button>
  </div>
</div>

<div style="display:grid;grid-template-columns:280px 1fr;gap:1.25rem;align-items:start;">

<!-- SOL: Profil Kartı -->
<div style="display:flex;flex-direction:column;gap:1rem;">
  <div class="card" style="padding:1.25rem;">
    <!-- Avatar + ad -->
    <div style="text-align:center;padding-bottom:1rem;border-bottom:1px solid var(--border);margin-bottom:1rem;">
      <div style="width:64px;height:64px;border-radius:18px;background:var(--store-color);display:flex;align-items:center;justify-content:center;font-size:1.5rem;font-weight:800;color:#fff;margin:0 auto .75rem;box-shadow:0 4px 16px color-mix(in srgb,var(--store-color) 40%,transparent);">
        <?= mb_strtoupper(mb_substr($cust['name'],0,1,'UTF-8'),'UTF-8') ?>
      </div>
      <div style="font-size:1rem;font-weight:700;"><?= h($cust['name']) ?>
        <?php if($isBday): ?><span style="font-size:1rem;"> 🎂</span><?php endif; ?>
      </div>
      <div style="font-size:.7rem;color:var(--t3);margin-top:.2rem;">Müşteri #<?= str_pad($cust['id'],4,'0',STR_PAD_LEFT) ?></div>
      <?php if($cust['is_blacklisted']): ?>
      <div style="margin-top:.5rem;background:var(--red-dim);color:var(--red);border:1px solid rgba(217,48,37,.2);border-radius:8px;padding:.4rem .75rem;font-size:.72rem;font-weight:500;">⛔ Kara Listede</div>
      <?php endif; ?>
    </div>

    <!-- İletişim -->
    <div style="display:flex;flex-direction:column;gap:.6rem;font-size:.78rem;">
      <?php if($cust['phone']): ?>
      <div style="display:flex;align-items:center;gap:.5rem;">
        <i class="ti ti-phone" style="color:var(--t3);font-size:14px;width:16px;"></i>
        <span style="font-family:var(--fm);"><?= h($cust['phone']) ?></span>
      </div>
      <?php endif; ?>
      <?php if($cust['phone2']): ?>
      <div style="display:flex;align-items:center;gap:.5rem;">
        <i class="ti ti-phone-2" style="color:var(--t3);font-size:14px;width:16px;"></i>
        <span style="font-family:var(--fm);"><?= h($cust['phone2']) ?></span>
      </div>
      <?php endif; ?>
      <?php if($cust['email']): ?>
      <div style="display:flex;align-items:center;gap:.5rem;">
        <i class="ti ti-mail" style="color:var(--t3);font-size:14px;width:16px;"></i>
        <span><?= h($cust['email']) ?></span>
      </div>
      <?php endif; ?>
      <?php if($cust['city']): ?>
      <div style="display:flex;align-items:center;gap:.5rem;">
        <i class="ti ti-map-pin" style="color:var(--t3);font-size:14px;width:16px;"></i>
        <span><?= h($cust['city']) ?></span>
      </div>
      <?php endif; ?>
      <?php if($cust['birth_date']): ?>
      <div style="display:flex;align-items:center;gap:.5rem;color:<?= $isBday?'var(--orange)':'inherit' ?>;">
        <i class="ti ti-cake" style="font-size:14px;width:16px;color:<?= $isBday?'var(--orange)':'var(--t3)' ?>;"></i>
        <span><?= date('d.m.Y',strtotime($cust['birth_date'])) ?> (<?= $age ?> yaş)</span>
      </div>
      <?php endif; ?>
      <?php if($cust['tc_no']): ?>
      <div style="display:flex;align-items:center;gap:.5rem;">
        <i class="ti ti-id" style="color:var(--t3);font-size:14px;width:16px;"></i>
        <span style="font-family:var(--fm);"><?= h($cust['tc_no']) ?></span>
      </div>
      <?php endif; ?>
    </div>

    <!-- Etiketler -->
    <?php if($cTags): ?>
    <div style="display:flex;flex-wrap:wrap;gap:.3rem;margin-top:.85rem;padding-top:.85rem;border-top:1px solid var(--border);">
      <?php foreach($cTags as $tag): ?>
      <span class="tag-pill tag-<?= h($tag) ?>"><?= h($tag) ?></span>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Notlar -->
    <?php if($cust['notes']): ?>
    <div style="margin-top:.85rem;padding:.6rem .75rem;background:var(--bg);border-radius:8px;font-size:.75rem;color:var(--t2);line-height:1.6;border-left:2px solid var(--orange);">
      <?= nl2br(h($cust['notes'])) ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- İstatistikler -->
  <div class="card" style="padding:1rem;display:grid;grid-template-columns:1fr 1fr;gap:.6rem;">
    <div style="text-align:center;padding:.65rem;background:var(--bg);border-radius:9px;">
      <div style="font-size:1.4rem;font-weight:700;color:var(--store-color);"><?= (int)$cust['total_services'] ?></div>
      <div style="font-size:.65rem;color:var(--t3);text-transform:uppercase;letter-spacing:.06em;">Servis</div>
    </div>
    <div style="text-align:center;padding:.65rem;background:var(--bg);border-radius:9px;">
      <div style="font-size:1.4rem;font-weight:700;color:var(--green);">₺<?= number_format($cust['total_spent'],0,'.','.') ?></div>
      <div style="font-size:.65rem;color:var(--t3);text-transform:uppercase;letter-spacing:.06em;">Toplam</div>
    </div>
    <div style="grid-column:1/-1;text-align:center;padding:.65rem;background:var(--bg);border-radius:9px;">
      <div style="font-size:.72rem;color:var(--t3);">Kayıt tarihi</div>
      <div style="font-size:.82rem;font-weight:500;font-family:var(--fm);"><?= date('d.m.Y',strtotime($cust['created_at'])) ?></div>
    </div>
  </div>

  <!-- Kara liste butonu -->
  <?php if(!$cust['is_blacklisted']): ?>
  <button onclick="toggleBlacklist(true)" class="btn btn-ghost btn-sm" style="color:var(--red);justify-content:center;width:100%;">
    <i class="ti ti-ban"></i> Kara Listeye Ekle
  </button>
  <?php else: ?>
  <button onclick="toggleBlacklist(false)" class="btn btn-outline btn-sm" style="justify-content:center;width:100%;">
    <i class="ti ti-check"></i> Kara Listeden Çıkar
  </button>
  <?php endif; ?>
</div>

<!-- SAĞ: Servis Geçmişi -->
<div>
  <div class="card" style="padding:1.25rem;">
    <div class="card-title">
      Servis Geçmişi
      <span class="card-sub"><?= count($orders) ?> kayıt</span>
      <a href="<?= BASE ?>/<?= h($slug) ?>/workorder?customer_id=<?= $cust['id'] ?>" class="btn btn-primary btn-sm" style="margin-left:auto;">
        <i class="ti ti-plus"></i> Yeni İş Emri
      </a>
    </div>

    <?php if($orders): ?>
    <div style="display:flex;flex-direction:column;gap:0;">
    <?php foreach($orders as $idx=>$o):
      $isLast = $idx===count($orders)-1;
      $statusColors=['received'=>'#f59e0b','diagnosis'=>'#3b82f6','repair'=>'#6366f1','ready'=>'#22c55e','delivered'=>'#22c55e','cancelled'=>'#6b7280'];
      $dotC=$statusColors[$o['status']]??'#6b7280';
      $fee=(float)($o['service_fee']??0);
    ?>
    <div style="display:flex;gap:.85rem;padding:.85rem 0;position:relative;">
      <?php if(!$isLast): ?><div class="tl-line"></div><?php endif; ?>
      <!-- Dot -->
      <div style="width:24px;height:24px;border-radius:50%;background:<?= $dotC ?>;display:flex;align-items:center;justify-content:center;flex-shrink:0;z-index:1;margin-top:2px;">
        <?php if(in_array($o['status'],['delivered','ready'])): ?>
        <i class="ti ti-check" style="font-size:11px;color:#fff;"></i>
        <?php elseif($o['status']==='repair'): ?>
        <i class="ti ti-tool" style="font-size:10px;color:#fff;"></i>
        <?php else: ?>
        <div style="width:6px;height:6px;border-radius:50%;background:#fff;"></div>
        <?php endif; ?>
      </div>
      <!-- Kart -->
      <div style="flex:1;min-width:0;background:var(--bg);border:1px solid var(--border);border-radius:11px;padding:.85rem 1rem;<?= in_array($o['status'],['delivered','ready'])?'border-left:3px solid '.$dotC.';':'' ?>">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:.5rem;margin-bottom:.45rem;flex-wrap:wrap;">
          <div style="flex:1;min-width:0;">
            <div style="font-size:.88rem;font-weight:600;">📱 <?= h($o['device_model']?:'Cihaz belirtilmedi') ?></div>
            <div style="display:flex;align-items:center;gap:.4rem;margin-top:.2rem;flex-wrap:wrap;">
              <span style="font-size:.65rem;font-family:var(--fm);background:var(--surface);border:1px solid var(--border);padding:.08rem .4rem;border-radius:4px;color:var(--t3);"><?= h($o['tracking_code']) ?></span>
              <span style="font-size:.68rem;color:var(--t3);"><?= date('d.m.Y',strtotime($o['created_at'])) ?></span>
              <?php if($o['technician_name']): ?><span style="font-size:.68rem;color:var(--t3);">· <?= h($o['technician_name']) ?></span><?php endif; ?>
            </div>
          </div>
          <div style="display:flex;flex-direction:column;align-items:flex-end;gap:.25rem;flex-shrink:0;">
            <span class="badge <?= $stCls[$o['status']]??'badge-gray' ?>"><?= $stLbl[$o['status']]??$o['status'] ?></span>
            <?php if($fee>0): ?>
            <span style="font-size:.9rem;font-weight:700;color:var(--green);font-family:var(--fm);">₺<?= number_format($fee,0,'.','.') ?></span>
            <?php if($o['payment_method']): ?><span style="font-size:.62rem;color:var(--t3);"><?= h($o['payment_method']) ?></span><?php endif; ?>
            <?php endif; ?>
          </div>
        </div>
        <?php if($o['complaint']): ?>
        <div style="display:flex;gap:.4rem;padding:.45rem .65rem;background:var(--orange-dim);border-radius:7px;margin-bottom:.35rem;border-left:2px solid var(--orange);">
          <i class="ti ti-alert-circle" style="color:var(--orange);font-size:12px;flex-shrink:0;margin-top:2px;"></i>
          <div style="font-size:.76rem;color:var(--t2);line-height:1.55;"><strong style="color:var(--orange);">Arıza:</strong> <?= h(mb_substr($o['complaint'],0,120)) ?></div>
        </div>
        <?php endif; ?>
        <?php if($o['technician_notes']): ?>
        <div style="display:flex;gap:.4rem;padding:.45rem .65rem;background:var(--green-dim);border-radius:7px;border-left:2px solid var(--green);">
          <i class="ti ti-check" style="color:var(--green);font-size:12px;flex-shrink:0;margin-top:2px;"></i>
          <div style="font-size:.76rem;color:var(--t2);line-height:1.55;"><strong style="color:var(--green);">Yapılan:</strong> <?= h(mb_substr($o['technician_notes'],0,120)) ?></div>
        </div>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div style="text-align:center;padding:3rem;color:var(--t3);">
      <i class="ti ti-clipboard-list" style="font-size:2.5rem;display:block;margin-bottom:.75rem;"></i>
      Servis kaydı yok
    </div>
    <?php endif; ?>
  </div>
</div>

</div><!-- /grid -->

<!-- Düzenle Modalı -->
<div class="modal" id="editModal">
  <div class="modal-box" style="max-width:520px;">
    <div class="modal-head">
      <div class="modal-title">Müşteriyi Düzenle</div>
      <button class="drawer-close" onclick="closeModal('editModal')"><i class="ti ti-x"></i></button>
    </div>
    <div class="modal-body">
      <div class="fg"><label>Ad Soyad *</label><input type="text" id="eName" value="<?= h($cust['name']) ?>"></div>
      <div class="col2">
        <div class="fg"><label>Telefon</label><input type="text" id="ePhone" value="<?= h($cust['phone']??'') ?>" style="font-family:var(--fm);"></div>
        <div class="fg"><label>Telefon 2</label><input type="text" id="ePhone2" value="<?= h($cust['phone2']??'') ?>" style="font-family:var(--fm);"></div>
      </div>
      <div class="col2">
        <div class="fg"><label>E-posta</label><input type="email" id="eEmail" value="<?= h($cust['email']??'') ?>"></div>
        <div class="fg"><label>TC Kimlik</label><input type="text" id="eTc" value="<?= h($cust['tc_no']??'') ?>" style="font-family:var(--fm);"></div>
      </div>
      <div class="col2">
        <div class="fg"><label>Doğum Tarihi</label><input type="date" id="eBirth" value="<?= h($cust['birth_date']??'') ?>"></div>
        <div class="fg"><label>Şehir</label><input type="text" id="eCity" value="<?= h($cust['city']??'') ?>"></div>
      </div>
      <div class="fg"><label>Notlar</label><textarea id="eNotes" style="min-height:65px;"><?= h($cust['notes']??'') ?></textarea></div>
      <!-- Etiketler -->
      <div class="fg">
        <label>Etiketler</label>
        <div style="display:flex;flex-wrap:wrap;gap:.4rem;" id="eTagPicker">
          <?php
          $activeTags = array_filter(array_map('trim',explode(',',$cust['tags']??'')));
          foreach($presets as $pt):
            [$bg,$clr]=explode(',',$tagColors[$pt]);
            $chk=in_array($pt,$activeTags);
          ?>
          <label style="display:flex;align-items:center;gap:.3rem;padding:.3rem .7rem;border-radius:100px;cursor:pointer;font-size:.75rem;font-weight:500;border:1.5px solid <?= $clr ?>44;background:<?= $bg ?>;color:<?= $clr ?>;user-select:none;transition:box-shadow .12s;<?= $chk?'box-shadow:0 0 0 2px '.$clr.';':'' ?>" class="tag-label">
            <input type="checkbox" name="etag" value="<?= $pt ?>" <?= $chk?'checked':'' ?> style="display:none;" onchange="this.closest('.tag-label').style.boxShadow=this.checked?'0 0 0 2px <?= $clr ?>':'none'">
            <?= $pt ?>
          </label>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <div class="modal-foot">
      <button onclick="saveEdit()" class="btn btn-primary" style="flex:1;justify-content:center;padding:.8rem;">Kaydet</button>
      <button onclick="closeModal('editModal')" class="btn btn-outline">İptal</button>
    </div>
  </div>
</div>

<!-- WA Modalı -->
<div class="modal" id="waModal">
  <div class="modal-box">
    <div class="modal-head">
      <div class="modal-title"><i class="ti ti-brand-whatsapp" style="color:#25d366;margin-right:.4rem;"></i>WhatsApp Mesajı</div>
      <button class="drawer-close" onclick="closeModal('waModal')"><i class="ti ti-x"></i></button>
    </div>
    <div class="modal-body">
      <div style="background:var(--bg);border:1px solid var(--border);border-radius:10px;padding:.7rem .9rem;font-size:.82rem;">
        <div style="font-weight:500;"><?= h($cust['name']) ?></div>
        <div style="font-size:.72rem;color:var(--t3);font-family:var(--fm);"><?= h($cust['phone']??'') ?></div>
      </div>
      <div id="waTplList" style="display:flex;flex-direction:column;gap:.4rem;max-height:160px;overflow-y:auto;"></div>
      <div class="fg">
        <label>Mesaj</label>
        <textarea id="waMsg" style="min-height:120px;font-size:.82rem;line-height:1.7;" oninput="document.getElementById('waPrev').textContent=this.value"></textarea>
      </div>
      <div style="background:#e8f5e9;border:1px solid #c8e6c9;border-radius:10px;padding:.75rem;font-size:.78rem;line-height:1.7;color:#1a1a1a;white-space:pre-wrap;min-height:40px;" id="waPrev"></div>
    </div>
    <div class="modal-foot">
      <button onclick="sendWAMsg()" style="flex:1;padding:.85rem;background:#25d366;color:#fff;border:none;border-radius:100px;font-size:.88rem;font-weight:600;cursor:pointer;">WhatsApp Web'de Aç</button>
      <button onclick="closeModal('waModal')" class="btn btn-outline">İptal</button>
    </div>
  </div>
</div>

<script>
const CUST_ID=<?= (int)$cust['id'] ?>;
const CUST_PHONE='<?= addslashes($cust['phone']??'') ?>';
const CUST_NAME='<?= addslashes($cust['name']) ?>';
const WA_TPLS=<?= json_encode($waTpls,JSON_UNESCAPED_UNICODE) ?>;
const FIRM_NAME='<?= addslashes(store_setting($storeId,'firm_name',htmlspecialchars_decode(h($store['name'])))) ?>';
const SLUG_='<?= h($slug) ?>';
const BASE_='<?= BASE ?>';

function toast(msg,type='success'){const t=document.getElementById('toast');t.textContent=msg;t.className=type;t.style.display='block';clearTimeout(t._t);t._t=setTimeout(()=>t.style.display='none',3000);}
async function ajax(data){const fd=new FormData();for(const[k,v]of Object.entries(data))fd.append(k,v);const r=await fetch(`${BASE_}/${SLUG_}/customers`,{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});return r.json();}
function openModal(id){document.getElementById(id).classList.add('open');}
function closeModal(id){document.getElementById(id).classList.remove('open');}

async function saveEdit(){
  const name=document.getElementById('eName').value.trim();
  if(!name){toast('Ad zorunludur','error');return;}
  const tags=[...document.querySelectorAll('#eTagPicker input:checked')].map(i=>i.value).join(',');
  const d=await ajax({
    action:'save',id:CUST_ID,name,
    phone:document.getElementById('ePhone').value.trim(),
    phone2:document.getElementById('ePhone2').value.trim(),
    email:document.getElementById('eEmail').value.trim(),
    tc_no:document.getElementById('eTc').value.trim(),
    birth_date:document.getElementById('eBirth').value,
    city:document.getElementById('eCity').value.trim(),
    notes:document.getElementById('eNotes').value.trim(),
    tags,
  });
  if(d.ok){toast('Kaydedildi');closeModal('editModal');setTimeout(()=>location.reload(),500);}
  else toast(d.error||'Hata','error');
}

async function toggleBlacklist(on){
  let reason='';
  if(on){reason=prompt('Kara listeye ekleme sebebi (isteğe bağlı):')??'';}
  const d=await ajax({action:'blacklist',id:CUST_ID,on:on?1:0,reason});
  if(d.ok){toast(on?'Kara listeye eklendi':'Kara listeden çıkarıldı');setTimeout(()=>location.reload(),500);}
  else toast(d.error,'error');
}

// WA
const _emoji={':wave:':'\uD83D\uDC4B',':party:':'\uD83C\uDF89',':smile:':'\uD83D\uDE0A',':tool:':'\uD83D\uDD27',':check:':'\u2705',':cal:':'\uD83D\uDCC5',':phone:':'\uD83D\uDCDE',':cake:':'\uD83C\uDF82',':star:':'\u2B50'};
function resolveEmoji(msg){return Object.entries(_emoji).reduce((m,[k,v])=>m.replaceAll(k,v),msg);}
function fillMsg(tpl){return resolveEmoji(tpl.replace(/{musteri_adi}/g,CUST_NAME).replace(/{firma_adi}/g,FIRM_NAME).replace(/\{[^}]+\}/g,''));}

function openWAModal(){
  const list=document.getElementById('waTplList');
  const catC={servis:'#0071e3',randevu:'#c45e00',garanti:'#6e3fbd',genel:'#1e8a3c'};
  const catB={servis:'#e8f0fe',randevu:'#fff0e0',garanti:'#f3e8ff',genel:'#e8f5e9'};
  const catL={servis:'Servis',randevu:'Randevu',garanti:'Garanti',genel:'Genel'};
  list.innerHTML=WA_TPLS.map(t=>`
    <button onclick="pickTpl(${JSON.stringify(t.message)})" style="display:flex;align-items:center;gap:.55rem;padding:.55rem .75rem;background:var(--bg);border:1px solid var(--border);border-radius:9px;cursor:pointer;text-align:left;width:100%;font-family:var(--f);" onmouseover="this.style.borderColor='#25d366'" onmouseout="this.style.borderColor='var(--border)'">
      <span style="font-size:1rem;">${t.icon}</span>
      <div style="flex:1;min-width:0;"><div style="font-size:.78rem;font-weight:500;">${t.name}</div><div style="font-size:.67rem;color:var(--t3);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${t.message.slice(0,55)}...</div></div>
      <span style="font-size:.58rem;padding:.1rem .4rem;border-radius:100px;background:${catB[t.category]||'#f5f5f5'};color:${catC[t.category]||'#555'};">${catL[t.category]||t.category}</span>
    </button>`).join('')||'<div style="text-align:center;color:var(--t3);font-size:.8rem;padding:.75rem;">Şablon yok</div>';
  document.getElementById('waMsg').value='';
  document.getElementById('waPrev').textContent='';
  openModal('waModal');
}
function pickTpl(msg){const filled=fillMsg(msg);document.getElementById('waMsg').value=filled;document.getElementById('waPrev').textContent=filled;}
function sendWAMsg(){
  const msg=document.getElementById('waMsg').value.trim();
  if(!msg){toast('Mesaj boş','error');return;}
  let p=CUST_PHONE.replace(/\D/g,'');
  if(p.startsWith('0'))p='90'+p.slice(1);
  if(!p.startsWith('90'))p='90'+p;
  window.open('https://wa.me/'+p+'?text='+encodeURIComponent(msg),'_blank');
  closeModal('waModal');
}

document.addEventListener('keydown',e=>{if(e.key==='Escape'){closeModal('editModal');closeModal('waModal');}});
</script>
