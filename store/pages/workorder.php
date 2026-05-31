<?php
require_once __DIR__.'/../../core/db.php';
require_once __DIR__.'/../../core/auth.php';
require_store_login($storeId);

$pageTitle = 'Servis Kaydı';
$pdo = db();

// ── AJAX ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'] ?? '';

    if ($action === 'search_customer') {
        $q='%'.trim($_POST['q']??'').'%';
        $r=$pdo->prepare("SELECT id,name,phone,tc_no FROM nx_customers WHERE store_id=? AND (name LIKE ? OR phone LIKE ? OR tc_no LIKE ?) LIMIT 8");
        $r->execute([$storeId,$q,$q,$q]);
        echo json_encode(['ok'=>true,'data'=>$r->fetchAll()]); exit;
    }
    if ($action === 'get_devices') {
        $cid=(int)($_POST['customer_id']??0);
        $r=$pdo->prepare("SELECT id,model,imei,serial_no,color FROM nx_devices WHERE store_id=? AND customer_id=? ORDER BY created_at DESC");
        $r->execute([$storeId,$cid]);
        echo json_encode(['ok'=>true,'data'=>$r->fetchAll()]); exit;
    }
    if ($action === 'save') {
        $code = generate_tracking_code($storeId);
        $techName=''; $techId=(int)($_POST['technician_id']??0);
        if($techId){$t=$pdo->prepare("SELECT name FROM nx_users WHERE id=? AND store_id=?");$t->execute([$techId,$storeId]);$t=$t->fetch();$techName=$t['name']??'';}
        $d=['store_id'=>$storeId,'tracking_code'=>$code,
            'customer_id'=>(int)($_POST['customer_id']??0)?:null,
            'customer_name'=>trim($_POST['customer_name']??''),
            'customer_phone'=>trim($_POST['customer_phone']??''),
            'customer_tc'=>trim($_POST['customer_tc']??''),
            'device_model'=>trim($_POST['device_model']??''),
            'device_imei'=>trim($_POST['device_imei']??''),
            'device_serial'=>trim($_POST['device_serial']??''),
            'device_color'=>trim($_POST['device_color']??''),
            'device_storage'=>trim($_POST['device_storage']??''),
            'device_password'=>trim($_POST['device_password']??''),
            'complaint'=>trim($_POST['complaint']??''),
            'device_condition'=>trim($_POST['device_condition']??'iyi'),
            'battery_level'=>(int)($_POST['battery_level']??100),
            'accessories'=>trim($_POST['accessories']??''),
            'damage_data'=>trim($_POST['damage_data']??'[]'),
            'intake_notes'=>trim($_POST['intake_notes']??''),
            'technician_id'=>$techId?:null,
            'technician_name'=>$techName,
            'estimated_cost'=>0,'estimated_days'=>1,
            'customer_consent'=>(int)($_POST['customer_consent']??0),
            'intake_date'=>date('Y-m-d'),'status'=>'received'];
        if(!$d['customer_name']||!$d['device_model']){echo json_encode(['ok'=>false,'error'=>'Müşteri adı ve cihaz modeli zorunludur']);exit;}
        // Kolon yoksa ekle
        try{$pdo->exec("ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS damage_data TEXT");
            $pdo->exec("ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS customer_consent TINYINT(1) DEFAULT 0");
        }catch(Exception $e){}
        try{
            $pdo->prepare("INSERT INTO nx_work_orders
                (store_id,tracking_code,customer_id,customer_name,customer_phone,customer_tc,
                 device_model,device_imei,device_serial,device_color,device_storage,device_password,
                 complaint,device_condition,battery_level,accessories,damage_data,
                 intake_notes,technician_id,technician_name,estimated_cost,estimated_days,
                 customer_consent,intake_date,status)
                VALUES
                (:store_id,:tracking_code,:customer_id,:customer_name,:customer_phone,:customer_tc,
                 :device_model,:device_imei,:device_serial,:device_color,:device_storage,:device_password,
                 :complaint,:device_condition,:battery_level,:accessories,:damage_data,
                 :intake_notes,:technician_id,:technician_name,:estimated_cost,:estimated_days,
                 :customer_consent,:intake_date,:status)")->execute($d);
            $orderId=$pdo->lastInsertId();
            if($d['customer_id']){$pdo->prepare("UPDATE nx_customers SET total_services=total_services+1 WHERE id=? AND store_id=?")->execute([$d['customer_id'],$storeId]);}
            log_activity($storeId,'Servis kaydı oluşturuldu',$d['customer_name'].' — '.$d['device_model'].' ['.$code.']','workorder',$orderId);
            // WA mesajı
            $waMsg=''; $sendWa=(int)($_POST['send_wa']??0);
            if($sendWa&&$d['customer_phone']){
                try{$tpl=$pdo->query("SELECT message FROM nx_wa_templates WHERE store_id=$storeId AND is_active=1 AND category='servis' ORDER BY sort_order LIMIT 1")->fetch();}catch(Exception $e){$tpl=null;}
                $storeName=$store['name'];
                $trackLink = BASE.'/track?c='.$code;
                $waMsg=$tpl?str_replace(['{musteri_adi}','{cihaz}','{takip_kodu}','{takip_linki}','{firma_adi}'],[$d['customer_name'],$d['device_model'],$code,$trackLink,$storeName],$tpl['message']):"Merhaba {$d['customer_name']},\n\n{$d['device_model']} cihazınız teslim alındı.\nTakip kodunuz: $code\nDurum takibi: $trackLink\n\n$storeName";
            }
            // SMS
            $smsSent=false;$smsError='';
            if((int)($_POST['send_sms']??0)&&$d['customer_phone']){
                require_once __DIR__.'/../../core/sms.php';
                $res=sms_send($storeId,$d['customer_phone'],"Merhaba {$d['customer_name']}, {$d['device_model']} cihaziniz teslim alindi. Takip: $code. {$store['name']}");
                $smsSent=$res['ok'];$smsError=$res['error']??'';
            }
            echo json_encode(['ok'=>true,'id'=>$orderId,'code'=>$code,'wa_msg'=>$waMsg,'wa_phone'=>$d['customer_phone'],'sms_sent'=>$smsSent,'sms_error'=>$smsError]);
        }catch(Exception $e){echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);}
        exit;
    }
    echo json_encode(['ok'=>false,'error'=>'Bilinmeyen']); exit;
}

$recent=$pdo->query("SELECT * FROM nx_work_orders WHERE store_id=$storeId ORDER BY created_at DESC LIMIT 12")->fetchAll();
$techs=$pdo->query("SELECT id,name FROM nx_users WHERE store_id=$storeId AND role='technician' AND is_active=1 ORDER BY name")->fetchAll();
$waTpls=$pdo->query("SELECT * FROM nx_wa_templates WHERE store_id=$storeId AND is_active=1 ORDER BY sort_order,id")->fetchAll();
$stLbl=['received'=>'Teslim Alındı','diagnosis'=>'Teşhis','repair'=>'Onarımda','ready'=>'Hazır','delivered'=>'Teslim Edildi','cancelled'=>'İptal'];
$stCls=['received'=>'s-received','diagnosis'=>'s-diagnosis','repair'=>'s-repair','ready'=>'s-ready','delivered'=>'s-delivered','cancelled'=>'s-cancelled'];

include __DIR__.'/../layout/header.php';
?>
<style>
#toast{position:fixed;top:68px;right:20px;z-index:9999;padding:.65rem 1.1rem;border-radius:10px;font-size:.78rem;font-weight:500;display:none;box-shadow:0 4px 16px rgba(0,0,0,.1);}
#toast.success{background:var(--green);color:#fff;}
#toast.error{background:var(--red);color:#fff;}
.fs{background:var(--surface);border:1px solid var(--border);border-radius:14px;overflow:hidden;margin-bottom:1rem;}
.fs-head{display:flex;align-items:center;gap:.6rem;padding:.8rem 1.1rem;background:var(--bg);border-bottom:1px solid var(--border);font-size:.82rem;font-weight:600;color:var(--t);}
.fs-head i{font-size:16px;color:var(--store-color);}
.fs-body{padding:1.1rem;}
.search-res{position:absolute;top:100%;left:0;right:0;background:var(--surface);border:1px solid var(--border2);border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.1);z-index:100;overflow:hidden;max-height:220px;overflow-y:auto;}
.search-res-item{padding:.6rem .9rem;cursor:pointer;font-size:.82rem;border-bottom:1px solid var(--border);transition:background .1s;}
.search-res-item:hover{background:var(--bg);}
/* Hasar */
.damage-wrap{position:relative;display:inline-block;user-select:none;}
.damage-dot{position:absolute;width:18px;height:18px;border-radius:50%;background:var(--red);border:2px solid #fff;transform:translate(-50%,-50%);cursor:pointer;box-shadow:0 0 0 2px var(--red);animation:dotPop .25s cubic-bezier(.34,1.56,.64,1);display:flex;align-items:center;justify-content:center;font-size:.55rem;font-weight:700;color:#fff;}
@keyframes dotPop{from{transform:translate(-50%,-50%) scale(0)}to{transform:translate(-50%,-50%) scale(1)}}
/* Aksesuar */
.acc-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:.45rem;}
.acc-item{display:flex;align-items:center;gap:.45rem;padding:.5rem .7rem;background:var(--bg);border:1px solid var(--border);border-radius:8px;cursor:pointer;transition:all .15s;font-size:.78rem;user-select:none;}
.acc-item:hover{border-color:var(--store-color);}
.acc-item.on{background:var(--blue-dim);border-color:rgba(0,113,227,.3);color:var(--store-color);}
/* Toggle */
.toggle-wrap{display:flex;align-items:center;gap:.75rem;padding:.85rem;background:var(--bg);border-radius:10px;border:1px solid var(--border);}
.toggle{position:relative;width:44px;height:24px;flex-shrink:0;}
.toggle input{opacity:0;width:0;height:0;}
.toggle-slider{position:absolute;inset:0;background:var(--border2);border-radius:100px;transition:.3s;}
.toggle-slider:before{position:absolute;content:'';height:18px;width:18px;left:3px;bottom:3px;background:#fff;border-radius:50%;transition:.3s;}
.toggle input:checked+.toggle-slider{background:var(--green);}
.toggle input:checked+.toggle-slider:before{transform:translateX(20px);}
/* Pil */
.bat-bar{height:8px;background:var(--bg);border-radius:100px;overflow:hidden;border:1px solid var(--border);}
.bat-fill{height:100%;border-radius:100px;transition:width .2s,background .2s;}
</style>

<div id="toast"></div>
<div style="display:grid;grid-template-columns:1fr 360px;gap:1.1rem;align-items:start;">

<!-- SOL FORM -->
<div>

<!-- 1. MÜŞTERİ -->
<div class="fs">
  <div class="fs-head"><i class="ti ti-user"></i> 1. Müşteri Bilgileri</div>
  <div class="fs-body">
    <div class="fg" style="margin-bottom:.85rem;position:relative;" id="custSearchWrap">
      <label>Kayıtlı Müşteri Ara</label>
      <input type="text" id="custSearch" placeholder="Ad veya telefon..." autocomplete="off">
      <div class="search-res" id="custResults" style="display:none;"></div>
    </div>
    <input type="hidden" id="fCustId">
    <div class="col2" style="margin-bottom:.65rem;">
      <div class="fg"><label>Ad Soyad *</label><input type="text" id="fCustName" placeholder="Ahmet Yıldırım"></div>
      <div class="fg"><label>TC Kimlik No</label><input type="text" id="fCustTc" placeholder="12345678901" maxlength="11" style="font-family:var(--fm);"></div>
    </div>
    <div class="col2">
      <div class="fg"><label>Telefon</label><input type="text" id="fCustPhone" placeholder="0532 000 00 00" style="font-family:var(--fm);"></div>
      <div class="fg"><label>E-posta</label><input type="email" id="fCustEmail" placeholder="ornek@email.com"></div>
    </div>
  </div>
</div>

<!-- 2. CİHAZ -->
<div class="fs">
  <div class="fs-head"><i class="ti ti-device-mobile"></i> 2. Cihaz Bilgileri</div>
  <div class="fs-body">
    <div id="devSelectWrap" style="display:none;margin-bottom:.85rem;">
      <div class="fg">
        <label>Kayıtlı Cihaz Seç</label>
        <select id="fDevSelect" style="width:100%;padding:.5rem .85rem;border:1px solid var(--border2);border-radius:9px;font-size:.82rem;background:var(--surface);color:var(--t);outline:none;">
          <option value="">— Seç veya altta gir —</option>
        </select>
      </div>
    </div>
    <input type="hidden" id="fDevId">
    <div class="col2" style="margin-bottom:.65rem;">
      <div class="fg"><label>Model *</label><input type="text" id="fDevModel" placeholder="iPhone 17 Pro"></div>
      <div class="fg"><label>IMEI 1</label><input type="text" id="fDevImei" placeholder="352999XXXXXXXXX" maxlength="15" style="font-family:var(--fm);"></div>
    </div>
    <div class="col2" style="margin-bottom:.65rem;">
      <div class="fg"><label>Seri No</label><input type="text" id="fDevSerial" style="font-family:var(--fm);"></div>
      <div class="fg"><label>Renk</label><input type="text" id="fDevColor" placeholder="Siyah Titanyum"></div>
    </div>
    <div class="col2" style="margin-bottom:.65rem;">
      <div class="fg"><label>Depolama</label><input type="text" id="fDevStorage" placeholder="256GB"></div>
      <div class="fg"><label>Ekran Kilidi / Şifre</label><input type="text" id="fDevPassword" placeholder="1234 veya Pattern B2"></div>
    </div>
    <div class="col2">
      <div class="fg">
        <label>Genel Durum</label>
        <select id="fDevCondition">
          <option value="iyi">İyi — Belirgin hasar yok</option>
          <option value="orta">Orta — Hafif çizik/hasar var</option>
          <option value="kötü">Kötü — Ciddi hasar var</option>
          <option value="hasarlı">Hasarlı — Kırık/ezik</option>
        </select>
      </div>
      <div class="fg">
        <label>Pil Seviyesi: <span id="batLabel">—</span></label>
        <div style="display:flex;align-items:center;gap:.65rem;">
          <input type="range" id="fBattery" min="0" max="100" value="0" step="5" style="flex:1;">
          <div class="bat-bar" style="width:70px;"><div class="bat-fill" id="batFill" style="width:0%;background:var(--green);"></div></div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- 3. HASAR HARİTASI -->
<div class="fs">
  <div class="fs-head">
    <i class="ti ti-alert-circle"></i> 3. Hasar İşaretleme
    <span style="margin-left:auto;font-size:.68rem;color:var(--t3);font-weight:400;">Cihaz üzerine tıklayarak hasar noktası ekleyin</span>
  </div>
  <div class="fs-body">
    <div style="display:flex;gap:2rem;align-items:flex-start;flex-wrap:wrap;">
      <div>
        <div style="display:flex;gap:.4rem;margin-bottom:.85rem;flex-wrap:wrap;">
          <button onclick="setDevice('phone')" id="devBtn-phone" class="btn btn-sm btn-primary" style="font-size:.72rem;">📱 Telefon</button>
          <button onclick="setDevice('laptop')" id="devBtn-laptop" class="btn btn-sm btn-outline" style="font-size:.72rem;">💻 Laptop</button>
          <button onclick="setDevice('tablet')" id="devBtn-tablet" class="btn btn-sm btn-outline" style="font-size:.72rem;">📟 Tablet</button>
          <button onclick="setDevice('watch')" id="devBtn-watch" class="btn btn-sm btn-outline" style="font-size:.72rem;">⌚ Watch</button>
        </div>
        <div class="damage-wrap" id="damageWrap" style="cursor:crosshair;">
          <div id="svgPhone"><svg width="120" height="240" viewBox="0 0 120 240"><rect x="5" y="5" width="110" height="230" rx="18" fill="var(--bg)" stroke="var(--border2)" stroke-width="1.5"/><rect x="12" y="20" width="96" height="196" rx="6" fill="var(--bg)" stroke="var(--border)" stroke-width="1"/><rect x="44" y="8" width="32" height="8" rx="4" fill="var(--border2)"/><circle cx="60" cy="228" r="7" fill="var(--border2)"/><rect x="108" y="55" width="5" height="30" rx="2" fill="var(--border2)"/><rect x="7" y="70" width="5" height="20" rx="2" fill="var(--border2)"/><rect x="7" y="95" width="5" height="30" rx="2" fill="var(--border2)"/></svg></div>
          <div id="svgLaptop" style="display:none"><svg width="220" height="160" viewBox="0 0 220 160"><rect x="10" y="5" width="200" height="125" rx="8" fill="var(--bg)" stroke="var(--border2)" stroke-width="1.5"/><rect x="18" y="12" width="184" height="110" rx="4" fill="var(--bg)" stroke="var(--border)" stroke-width="1"/><rect x="0" y="133" width="220" height="22" rx="4" fill="var(--bg)" stroke="var(--border2)" stroke-width="1.5"/><rect x="80" y="137" width="60" height="14" rx="3" fill="var(--border2)"/></svg></div>
          <div id="svgTablet" style="display:none"><svg width="150" height="210" viewBox="0 0 150 210"><rect x="5" y="5" width="140" height="200" rx="12" fill="var(--bg)" stroke="var(--border2)" stroke-width="1.5"/><rect x="13" y="15" width="124" height="178" rx="5" fill="var(--bg)" stroke="var(--border)" stroke-width="1"/><circle cx="75" cy="204" r="4" fill="var(--border2)"/></svg></div>
          <div id="svgWatch" style="display:none"><svg width="100" height="140" viewBox="0 0 100 140"><rect x="35" y="0" width="30" height="35" rx="5" fill="var(--bg)" stroke="var(--border2)" stroke-width="1.5"/><rect x="35" y="105" width="30" height="35" rx="5" fill="var(--bg)" stroke="var(--border2)" stroke-width="1.5"/><rect x="10" y="30" width="80" height="80" rx="18" fill="var(--bg)" stroke="var(--border2)" stroke-width="1.5"/><rect x="17" y="37" width="66" height="66" rx="12" fill="var(--bg)" stroke="var(--border)" stroke-width="1"/></svg></div>
        </div>
        <div style="display:flex;gap:.75rem;margin-top:.65rem;font-size:.72rem;">
          <span style="display:flex;align-items:center;gap:.3rem;color:var(--t2);"><span style="width:10px;height:10px;border-radius:50%;background:var(--red);display:inline-block;"></span>Hasar noktası</span>
          <span style="cursor:pointer;color:var(--t3);" onclick="clearDamages()">🗑️ Temizle</span>
        </div>
      </div>
      <div style="flex:1;min-width:180px;">
        <div style="font-size:.7rem;color:var(--t3);text-transform:uppercase;letter-spacing:.07em;margin-bottom:.55rem;">İşaretlenen Hasarlar</div>
        <div id="damageList" style="display:flex;flex-direction:column;gap:.4rem;min-height:60px;">
          <div id="noDamage" style="font-size:.78rem;color:var(--t4);">Henüz hasar işaretlenmedi</div>
        </div>
        <div style="font-size:.68rem;color:var(--t3);margin-top:.65rem;">💡 Noktaya tıkla → hasar türünü seç</div>
      </div>
    </div>
    <input type="hidden" id="fDamageData" value="[]">
  </div>
</div>

<!-- 4. AKSESUARLAR -->
<div class="fs">
  <div class="fs-head"><i class="ti ti-tag"></i> 4. Teslim Alınan Aksesuarlar</div>
  <div class="fs-body">
    <div class="acc-grid">
      <?php
      $accList=[
        '🔌'=>'Şarj Aleti','🔌'=>'USB-C Kablo','🎧'=>'Kulaklık','📦'=>'Kutu',
        '📎'=>'SIM Aparatı','🛡️'=>'Kılıf','🔋'=>'MagSafe Şarj','🎵'=>'AirPods',
        '⌚'=>'Watch Kordon','🖥️'=>'Ekran Koruyucu','✏️'=>'Apple Pencil','⌨️'=>'Magic Keyboard',
      ];
      $accFinal=[['🔌','Şarj Aleti'],['🔌','USB-C Kablo'],['🎧','Kulaklık'],['📦','Kutu'],
                 ['📎','SIM Aparatı'],['🛡️','Kılıf'],['🔋','MagSafe Şarj'],['🎵','AirPods'],
                 ['⌚','Watch Kordon'],['🖥️','Ekran Koruyucu'],['✏️','Apple Pencil'],['⌨️','Magic Keyboard']];
      foreach($accFinal as [$ico,$nm]):
      ?>
      <div class="acc-item" data-acc="<?= h($nm) ?>" onclick="this.classList.toggle('on')">
        <span style="font-size:.95rem;"><?= $ico ?></span><span><?= h($nm) ?></span>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="fg" style="margin-top:.85rem;">
      <label>Ek Aksesuar / Not</label>
      <textarea id="fAccNotes" style="min-height:50px;" placeholder="Örn: 2 farklı kılıf, şarj kablosu kopuk..."></textarea>
    </div>
  </div>
</div>

<!-- 5. ŞİKAYET -->
<div class="fs">
  <div class="fs-head"><i class="ti ti-message"></i> 5. Şikayet & Servis Bilgileri</div>
  <div class="fs-body">
    <div class="fg" style="margin-bottom:.85rem;"><label>Müşteri Şikayeti *</label><textarea id="fComplaint" style="min-height:80px;" placeholder="Müşterinin anlattığı sorun..."></textarea></div>
    <div class="fg" style="margin-bottom:.85rem;"><label>Teknisyen Giriş Notu</label><textarea id="fIntakeNotes" style="min-height:60px;" placeholder="Teslim anındaki fiziksel durum, ek tespitler..."></textarea></div>
    <div class="fg">
      <label>Teknisyen</label>
      <select id="fTech">
        <option value="">— Atanmadı —</option>
        <?php foreach($techs as $t): ?>
        <option value="<?= $t['id'] ?>"><?= h($t['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>
</div>

<!-- 6. MÜŞTERİ ONAYI -->
<div class="fs">
  <div class="fs-head"><i class="ti ti-pencil"></i> 6. Müşteri Onayı & İmza</div>
  <div class="fs-body">
    <div style="background:var(--bg);border:1px solid var(--border);border-radius:10px;padding:1rem;margin-bottom:1rem;font-size:.78rem;line-height:1.75;color:var(--t2);">
      <strong style="color:var(--t);">Servis Kabul Şartları:</strong> Müşteri aşağıdaki koşulları kabul etmektedir:
      <ol style="margin:.5rem 0 0 1.25rem;display:flex;flex-direction:column;gap:.3rem;">
        <li>Teslim edilen cihazın yukarıdaki bilgilerle uyumlu olduğunu beyan eder.</li>
        <li>Servis süresince veri kaybından şirketimizin sorumlu olmadığını kabul eder.</li>
        <li>Onaylanmadan servis başlatılmayacağını ve tahmini ücretin değişebileceğini bilir.</li>
        <li>Teslim tarihinden itibaren 30 gün içinde alınmayan cihazlar için depolama ücreti uygulanır.</li>
      </ol>
    </div>
    <div class="toggle-wrap">
      <label class="toggle"><input type="checkbox" id="fConsent"><span class="toggle-slider"></span></label>
      <div>
        <div style="font-size:.85rem;font-weight:500;">Müşteri şartları okudu ve kabul etti</div>
        <div style="font-size:.7rem;color:var(--t3);">Fiziki imza tutanak çıktısı üzerine alınacak</div>
      </div>
    </div>
    <div style="display:flex;align-items:center;gap:.6rem;margin-top:.65rem;padding:.65rem .85rem;background:var(--blue-dim);border-radius:8px;border:1px solid rgba(0,113,227,.2);font-size:.78rem;color:var(--store-color);">
      <i class="ti ti-info-circle" style="font-size:14px;flex-shrink:0;"></i>
      Kaydettikten sonra <strong style="margin:0 .3rem;">Tutanak PDF</strong> butonuyla A4 tutanak çıkartın, müşteriye fiziki imzalattırın.
    </div>
  </div>
</div>

<!-- MÜŞTERİ BİLDİRİMİ -->
<div style="border:1px solid var(--border2);border-radius:12px;overflow:hidden;margin-bottom:1rem;">
  <div style="padding:.6rem .9rem;background:var(--bg);border-bottom:1px solid var(--border);font-size:.7rem;font-weight:600;color:var(--t2);display:flex;align-items:center;gap:.4rem;">
    <i class="ti ti-send" style="font-size:13px;"></i> Müşteri Bildirimi
  </div>
  <div style="padding:.75rem .9rem;display:flex;flex-direction:column;gap:.5rem;">
    <label style="display:flex;align-items:center;gap:.65rem;cursor:pointer;">
      <input type="checkbox" id="fSendWA" checked style="accent-color:#25d366;width:15px;height:15px;">
      <div><div style="font-size:.78rem;font-weight:500;">🟢 WhatsApp — Teslim alındı bildirimi</div><div style="font-size:.67rem;color:var(--t3);">Kayıt açılınca WA Web sekmesi açılır</div></div>
    </label>
    <label style="display:flex;align-items:center;gap:.65rem;cursor:pointer;">
      <input type="checkbox" id="fSendSMS" style="accent-color:var(--store-color);width:15px;height:15px;">
      <div><div style="font-size:.78rem;font-weight:500;">📱 SMS — SosyoMaks API</div><div style="font-size:.67rem;color:var(--t3);">Otomatik gönderilir</div></div>
    </label>
  </div>
</div>

<button onclick="saveOrder()" id="saveBtn" class="btn btn-primary" style="width:100%;justify-content:center;padding:.9rem;font-size:.92rem;border-radius:12px;">
  <i class="ti ti-device-floppy"></i> Servis Kaydını Oluştur
</button>
</div>

<!-- SAĞ: Son Kayıtlar -->
<div style="position:sticky;top:72px;">
  <div class="card" style="padding:0;overflow:hidden;">
    <div style="padding:.85rem 1.1rem;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;">
      <div style="font-size:.82rem;font-weight:600;">Son Kayıtlar</div>
      <a href="<?= BASE ?>/<?= h($slug) ?>/tracking" style="font-size:.72rem;color:var(--store-color);text-decoration:none;">Tümü →</a>
    </div>
    <div style="max-height:calc(100vh - 140px);overflow-y:auto;">
    <?php foreach($recent as $r): ?>
    <a href="<?= BASE ?>/<?= h($slug) ?>/tracking?view=<?= $r['id'] ?>"
      style="display:flex;align-items:center;gap:.65rem;padding:.7rem 1rem;border-bottom:1px solid var(--border);text-decoration:none;" onmouseover="this.style.background='var(--bg)'" onmouseout="this.style.background=''">
      <div style="flex:1;min-width:0;">
        <div style="font-size:.8rem;font-weight:500;color:var(--t);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= h($r['customer_name']) ?></div>
        <div style="font-size:.7rem;color:var(--t3);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= h($r['device_model']) ?></div>
        <div style="font-size:.63rem;color:var(--t4);font-family:var(--fm);"><?= h($r['tracking_code']) ?> · <?= date('d.m H:i',strtotime($r['created_at'])) ?></div>
      </div>
      <span class="badge <?= $stCls[$r['status']]??'badge-gray' ?>" style="flex-shrink:0;"><?= $stLbl[$r['status']]??$r['status'] ?></span>
    </a>
    <?php endforeach; ?>
    </div>
  </div>
</div>
</div><!-- /grid -->

<script>
const SLUG_WO='<?= h($slug) ?>';
const BASE_WO='<?= BASE ?>';
const WA_TPLS=b64DecodeUTF8('<?= base64_encode(json_encode($waTpls,JSON_UNESCAPED_UNICODE)) ?>');
const FIRM_NAME='<?= addslashes($store["name"]) ?>';

function toast(msg,type='success'){const t=document.getElementById('toast');t.textContent=msg;t.className=type;t.style.display='block';clearTimeout(t._t);t._t=setTimeout(()=>t.style.display='none',3500);}

async function woAjax(data){
  const fd=new FormData();for(const[k,v]of Object.entries(data))fd.append(k,v);
  const r=await fetch(`${BASE_WO}/${SLUG_WO}/workorder`,{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
  return r.json();
}

// ── Müşteri arama ──
let _ct=null;
document.addEventListener('DOMContentLoaded',function(){
  document.getElementById('custSearch').addEventListener('input',function(){searchCust(this.value);});
  document.getElementById('fBattery').addEventListener('input',function(){
    const v=this.value;
    document.getElementById('batLabel').textContent=v+'%';
    const fill=document.getElementById('batFill');
    fill.style.width=v+'%';
    fill.style.background=v>60?'var(--green)':v>30?'var(--orange)':'var(--red)';
  });
  document.getElementById('fDevSelect').addEventListener('change',fillDevice);
  document.addEventListener('click',e=>{if(!e.target.closest('#custSearchWrap'))document.getElementById('custResults').style.display='none';});
  // Hasar haritası
  document.getElementById('damageWrap').addEventListener('click',onDamageClick);
});

function searchCust(val){
  clearTimeout(_ct);
  const res=document.getElementById('custResults');
  if(val.length<2){res.style.display='none';return;}
  _ct=setTimeout(async()=>{
    const d=await woAjax({action:'search_customer',q:val});
    if(!d.data?.length){res.style.display='none';return;}
    res.innerHTML=d.data.map(c=>{
      const n=(c.name||'').replace(/\\/g,'\\\\').replace(/'/g,"\\'");
      const p=(c.phone||'').replace(/\\/g,'\\\\').replace(/'/g,"\\'");
      const tc=(c.tc_no||'').replace(/\\/g,'\\\\').replace(/'/g,"\\'");
      return `<div class="search-res-item" onclick="selectCust(${c.id},'${n}','${p}','${tc}')">
        <div style="font-weight:500;">${c.name||''}</div>
        <div style="font-size:.7rem;color:var(--t3);font-family:monospace;">${c.phone||''}</div>
      </div>`;
    }).join('');
    res.style.display='block';
  },250);
}

async function selectCust(id,name,phone,tc){
  document.getElementById('fCustId').value=id;
  document.getElementById('fCustName').value=name;
  document.getElementById('fCustPhone').value=phone;
  document.getElementById('fCustTc').value=tc||'';
  document.getElementById('custSearch').value=name;
  document.getElementById('custResults').style.display='none';
  if(id){
    const d=await woAjax({action:'get_devices',customer_id:id});
    const sel=document.getElementById('fDevSelect');
    sel.innerHTML='<option value="">— Seç veya altta gir —</option>';
    if(d.data?.length){
      d.data.forEach(dv=>sel.add(new Option(`${dv.model||'?'}${dv.imei?' ('+dv.imei+')':''}`,JSON.stringify(dv))));
      document.getElementById('devSelectWrap').style.display='block';
    }
  }
}

function fillDevice(){
  const val=document.getElementById('fDevSelect').value;
  if(!val)return;
  try{const dv=JSON.parse(val);
    document.getElementById('fDevModel').value=dv.model||'';
    document.getElementById('fDevImei').value=dv.imei||'';
    document.getElementById('fDevSerial').value=dv.serial_no||'';
    document.getElementById('fDevColor').value=dv.color||'';
  }catch(e){}
}

// ── Hasar haritası ──
let _damages=[],_curDevice='phone';
const _deviceSvgs={phone:'svgPhone',laptop:'svgLaptop',tablet:'svgTablet',watch:'svgWatch'};
const _damageTypes=['Ekran Kırığı','Cam Çatlağı','Çizik','Ezik','Su Hasarı','Tuş Arızası','Konnektör Hasarı','Diğer'];

function setDevice(d){
  _curDevice=d;
  Object.entries(_deviceSvgs).forEach(([k,v])=>document.getElementById(v).style.display=k===d?'':'none');
  document.querySelectorAll('[id^=devBtn-]').forEach(b=>b.className='btn btn-sm '+(b.id==='devBtn-'+d?'btn-primary':'btn-outline'));
  clearDamages();
}

function onDamageClick(e){
  const wrap=document.getElementById('damageWrap');
  const rect=wrap.getBoundingClientRect();
  const x=((e.clientX-rect.left)/rect.width*100).toFixed(1);
  const y=((e.clientY-rect.top)/rect.height*100).toFixed(1);
  if(e.target.closest('.damage-dot'))return;
  // Hasar türü seç
  const type=prompt('Hasar türü seçin:\n'+_damageTypes.map((t,i)=>(i+1)+'. '+t).join('\n')+'\n\nNumara girin (1-'+_damageTypes.length+'):');
  if(!type)return;
  const idx=parseInt(type)-1;
  const label=_damageTypes[idx]||'Hasar';
  const id=Date.now();
  _damages.push({id,x,y,label,device:_curDevice});
  renderDamages();
}

function renderDamages(){
  // Eski dotları temizle
  document.querySelectorAll('.damage-dot').forEach(d=>d.remove());
  const wrap=document.getElementById('damageWrap');
  const list=document.getElementById('damageList');
  const noDmg=document.getElementById('noDamage');
  noDmg.style.display=_damages.length?'none':'block';
  list.innerHTML='<div id="noDamage" style="font-size:.78rem;color:var(--t4);'+ (_damages.length?'display:none':'') +'">Henüz hasar işaretlenmedi</div>';
  _damages.forEach((d,i)=>{
    // Dot
    const dot=document.createElement('div');
    dot.className='damage-dot';dot.title=d.label;dot.textContent=i+1;
    dot.style.left=d.x+'%';dot.style.top=d.y+'%';
    dot.onclick=(e)=>{e.stopPropagation();if(confirm(d.label+' hasarını sil?')){_damages=_damages.filter(x=>x.id!==d.id);renderDamages();}};
    wrap.appendChild(dot);
    // Liste item
    const li=document.createElement('div');
    li.style.cssText='display:flex;align-items:center;gap:.5rem;padding:.35rem .6rem;background:var(--red-dim);border-radius:7px;font-size:.75rem;border:1px solid rgba(217,48,37,.15);';
    li.innerHTML=`<span style="width:18px;height:18px;border-radius:50%;background:var(--red);color:#fff;display:flex;align-items:center;justify-content:center;font-size:.58rem;font-weight:700;flex-shrink:0;">${i+1}</span><span style="flex:1;">${d.label}</span>`;
    list.appendChild(li);
  });
  document.getElementById('fDamageData').value=JSON.stringify(_damages);
}

function clearDamages(){_damages=[];renderDamages();}

// ── Kaydet ──
async function saveOrder(){
  const name=document.getElementById('fCustName').value.trim();
  const model=document.getElementById('fDevModel').value.trim();
  const complaint=document.getElementById('fComplaint').value.trim();
  if(!name){toast('Müşteri adı zorunludur','error');document.getElementById('fCustName').focus();return;}
  if(!model){toast('Cihaz modeli zorunludur','error');document.getElementById('fDevModel').focus();return;}
  if(!complaint){toast('Müşteri şikayeti zorunludur','error');document.getElementById('fComplaint').focus();return;}
  const accs=[...document.querySelectorAll('.acc-item.on')].map(el=>el.dataset.acc).filter(Boolean).join(',');
  const btn=document.getElementById('saveBtn');
  btn.disabled=true;btn.innerHTML='<i class="ti ti-loader-2"></i> Kaydediliyor...';
  const d=await woAjax({
    action:'save',
    customer_id:document.getElementById('fCustId').value||0,
    customer_name:name,
    customer_phone:document.getElementById('fCustPhone').value.trim(),
    customer_tc:document.getElementById('fCustTc').value.trim(),
    device_id:document.getElementById('fDevId').value||0,
    device_model:model,
    device_imei:document.getElementById('fDevImei').value.trim(),
    device_serial:document.getElementById('fDevSerial').value.trim(),
    device_color:document.getElementById('fDevColor').value.trim(),
    device_storage:document.getElementById('fDevStorage').value.trim(),
    device_password:document.getElementById('fDevPassword').value.trim(),
    complaint,
    device_condition:document.getElementById('fDevCondition').value,
    battery_level:document.getElementById('fBattery').value,
    accessories:accs,
    damage_data:document.getElementById('fDamageData').value,
    intake_notes:document.getElementById('fIntakeNotes').value.trim(),
    technician_id:document.getElementById('fTech').value||0,
    customer_consent:document.getElementById('fConsent').checked?1:0,
    send_wa:document.getElementById('fSendWA').checked?1:0,
    send_sms:document.getElementById('fSendSMS').checked?1:0,
  });
  btn.disabled=false;btn.innerHTML='<i class="ti ti-device-floppy"></i> Servis Kaydını Oluştur';
  if(d.ok){
    if(d.sms_sent) toast('Kaydedildi ✓ + SMS gönderildi');
    else if(document.getElementById('fSendSMS').checked && d.sms_error)
      toast('Kaydedildi ✓ — SMS hatası: '+d.sms_error,'error');
    else toast('Servis kaydı oluşturuldu: '+d.code);
    if(d.wa_msg&&d.wa_phone){
      const _e={':wave:':'\uD83D\uDC4B',':party:':'\uD83C\uDF89',':smile:':'\uD83D\uDE0A',':check:':'\u2705'};
      let msg=d.wa_msg;Object.entries(_e).forEach(([k,v])=>msg=msg.replaceAll(k,v));
      let p=(d.wa_phone||'').replace(/\D/g,'');if(p.startsWith('0'))p='90'+p.slice(1);if(!p.startsWith('90'))p='90'+p;
      setTimeout(()=>window.open('https://wa.me/'+p+'?text='+encodeURIComponent(msg),'_blank'),400);
    }
    // Tutanak PDF aç
    setTimeout(()=>{
      window.open(`${BASE_WO}/${SLUG_WO}/tracking?intake=${d.id}`,'_blank');
      location.reload();
    },1000);
  } else toast(d.error||'Hata','error');
}
</script>

<?php include __DIR__.'/../layout/footer.php'; ?>
