<?php
require_once __DIR__.'/../../core/db.php';
require_once __DIR__.'/../../core/auth.php';
require_store_login($storeId);

if (!in_array($_SESSION['role'],['manager','superadmin'])) {
    header('Location: '.BASE."/$slug/dashboard"); exit;
}

$pageTitle = 'Ayarlar';
$pdo = db();

// ── AJAX ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'] ?? '';

    // Ayar kaydet (toplu)
    if ($action === 'save_settings') {
        $keys = ['firm_name','firm_phone','firm_email','firm_address','firm_city',
                 'sms_username','sms_password','sms_originator',
                 'warranty_default','invoice_prefix','invoice_note',
                 'working_hours','currency'];
        try {
            $stmt = $pdo->prepare("INSERT INTO nx_settings (store_id,setting_key,setting_val)
                VALUES (?,?,?) ON DUPLICATE KEY UPDATE setting_val=VALUES(setting_val)");
            foreach ($keys as $k) {
                $val = trim($_POST[$k] ?? '');
                $stmt->execute([$storeId, $k, $val]);
            }
            // Mağaza adı ve telefonu nx_stores'a da yaz
            if (isset($_POST['firm_name']) || isset($_POST['firm_phone'])) {
                $pdo->prepare("UPDATE nx_stores SET
                    name=COALESCE(NULLIF(?,''),name),
                    phone=COALESCE(NULLIF(?,''),phone)
                    WHERE id=?")
                    ->execute([trim($_POST['firm_name']??''), trim($_POST['firm_phone']??''), $storeId]);
            }
            log_activity($storeId,'Ayarlar güncellendi','','settings',0);
            echo json_encode(['ok'=>true]);
        } catch(Exception $e) { echo json_encode(['ok'=>false,'error'=>$e->getMessage()]); }
        exit;
    }

    // SMS test
    if ($action === 'test_sms') {
        $phone = trim($_POST['phone'] ?? '');
        if (!$phone) { echo json_encode(['ok'=>false,'error'=>'Telefon numarası girin']); exit; }
        require_once __DIR__.'/../../core/sms.php';
        $res = sms_send($storeId, $phone, 'TEKNOTEL SMS testi başarılı! '.date('H:i'));
        echo json_encode($res); exit;
    }

    // Originator listesi
    if ($action === 'fetch_originators') {
        require_once __DIR__.'/../../core/sms.php';
        $list = sms_originators($storeId);
        echo json_encode(['ok'=>true,'list'=>$list]); exit;
    }

    // SMS bakiye
    if ($action === 'sms_balance') {
        require_once __DIR__.'/../../core/sms.php';
        $bal = sms_balance($storeId);
        echo json_encode(['ok'=>true,'balance'=>$bal]); exit;
    }

    // Şifre değiştir
    if ($action === 'change_password') {
        $old  = $_POST['old_password']  ?? '';
        $new  = trim($_POST['new_password']  ?? '');
        $new2 = trim($_POST['new_password2'] ?? '');
        if (!$old || !$new) { echo json_encode(['ok'=>false,'error'=>'Tüm alanları doldurun']); exit; }
        if ($new !== $new2) { echo json_encode(['ok'=>false,'error'=>'Yeni şifreler eşleşmiyor']); exit; }
        if (strlen($new) < 6) { echo json_encode(['ok'=>false,'error'=>'Şifre en az 6 karakter olmalı']); exit; }
        $user = $pdo->prepare("SELECT password FROM nx_users WHERE id=?");
        $user->execute([$_SESSION['user_id']]); $user=$user->fetch();
        if (!$user || !password_verify($old, $user['password'])) {
            echo json_encode(['ok'=>false,'error'=>'Mevcut şifre hatalı']); exit;
        }
        $pdo->prepare("UPDATE nx_users SET password=? WHERE id=?")->execute([password_hash($new,PASSWORD_DEFAULT),$_SESSION['user_id']]);
        log_activity($storeId,'Şifre değiştirildi','','settings',$_SESSION['user_id']);
        echo json_encode(['ok'=>true]); exit;
    }

    // Yetki kaydet
    if ($action === 'save_permissions') {
        $role = $_POST['role'] ?? '';
        if (!in_array($role,['technician','cashier','manager'])) { echo json_encode(['ok'=>false,'error'=>'Geçersiz rol']); exit; }
        $pages = $_POST['pages'] ?? [];
        if (!is_array($pages)) $pages = [];
        $val = implode(',', array_filter($pages));
        $pdo->prepare("DELETE FROM nx_settings WHERE store_id=? AND setting_key=?")->execute([$storeId,'perm_'.$role]);
        $pdo->prepare("INSERT INTO nx_settings (store_id,setting_key,setting_val) VALUES (?,?,?)")->execute([$storeId,'perm_'.$role,$val]);
        log_activity($storeId,'Yetki güncellendi',$role.' → '.$val,'settings',0);
        echo json_encode(['ok'=>true]); exit;
    }

    // Logo yükle
    if ($action === 'upload_logo') {
        if (!isset($_FILES['logo']) || $_FILES['logo']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['ok'=>false,'error'=>'Dosya yüklenemedi']); exit;
        }
        $file = $_FILES['logo'];
        $allowed = ['image/jpeg','image/png','image/gif','image/webp','image/svg+xml'];
        $mime = mime_content_type($file['tmp_name']);
        if (!in_array($mime, $allowed)) {
            echo json_encode(['ok'=>false,'error'=>'Sadece JPG, PNG, GIF, WebP veya SVG yüklenebilir']); exit;
        }
        if ($file['size'] > 500*1024) {
            echo json_encode(['ok'=>false,'error'=>'Logo en fazla 500KB olabilir']); exit;
        }
        $data = base64_encode(file_get_contents($file['tmp_name']));
        $b64  = 'data:'.$mime.';base64,'.$data;
        $pdo->prepare("DELETE FROM nx_settings WHERE store_id=? AND setting_key='firm_logo'")->execute([$storeId]);
        $pdo->prepare("INSERT INTO nx_settings (store_id,setting_key,setting_val) VALUES (?,?,?)")->execute([$storeId,'firm_logo',$b64]);
        log_activity($storeId,'Logo güncellendi','','settings',0);
        echo json_encode(['ok'=>true,'logo'=>$b64]); exit;
    }

    // Logo sil
    if ($action === 'delete_logo') {
        $pdo->prepare("DELETE FROM nx_settings WHERE store_id=? AND setting_key='firm_logo'")->execute([$storeId]);
        log_activity($storeId,'Logo silindi','','settings',0);
        echo json_encode(['ok'=>true]); exit;
    }
    if ($action === 'save_dia') {
        $keys = ['dia_enabled','dia_server','dia_username','dia_password','dia_firma','dia_donem','dia_auto_fatura','dia_auto_cari'];
        foreach ($keys as $k) {
            $v = trim($_POST[$k] ?? '');
            $pdo->prepare("DELETE FROM nx_settings WHERE store_id=? AND setting_key=?")->execute([$storeId,$k]);
            $pdo->prepare("INSERT INTO nx_settings (store_id,setting_key,setting_val) VALUES (?,?,?)")->execute([$storeId,$k,$v]);
        }
        log_activity($storeId,'DİA ayarları güncellendi','','settings',0);
        echo json_encode(['ok'=>true]); exit;
    }

    // DİA bağlantı testi
    if ($action === 'test_dia') {
        require_once __DIR__.'/../../core/dia.php';
        $dia = new DiaAPI([
            'server'   => trim($_POST['dia_server']   ?? ''),
            'username' => trim($_POST['dia_username'] ?? ''),
            'password' => trim($_POST['dia_password'] ?? ''),
            'firma'    => trim($_POST['dia_firma']    ?? '1'),
            'donem'    => trim($_POST['dia_donem']    ?? '1'),
        ]);
        $r = $dia->testConnection();
        echo json_encode($r); exit;
    }

    // DİA hizmet kartı oluştur
    if ($action === 'dia_ensure_hizmet') {
        require_once __DIR__.'/../../core/dia.php';
        $dia = dia_api($storeId);
        if (!$dia) { echo json_encode(['ok'=>false,'error'=>'DİA aktif değil']); exit; }
        $dia->login();
        $r = $dia->ensureHizmetKart();
        $dia->logout();
        echo json_encode($r); exit;
    }

    echo json_encode(['ok'=>false,'error'=>'Bilinmeyen işlem']); exit;
}

// ── Mevcut ayarları çek ───────────────────────────────────
$settingKeys = ['firm_name','firm_phone','firm_email','firm_address','firm_city',
                'sms_username','sms_password','sms_originator',
                'warranty_default','invoice_prefix','invoice_note',
                'working_hours','currency'];
$settings = [];
foreach ($settingKeys as $k) $settings[$k] = store_setting($storeId, $k, '');
$firmLogo = store_setting($storeId, 'firm_logo', '');

// Varsayılanlar
if (!$settings['firm_name'])       $settings['firm_name']       = $store['name'];
if (!$settings['firm_phone'])      $settings['firm_phone']      = $store['phone']??'';
if (!$settings['warranty_default'])$settings['warranty_default']= '30';
if (!$settings['invoice_prefix'])  $settings['invoice_prefix']  = 'FTR';
if (!$settings['currency'])        $settings['currency']        = '₺';

// Kullanıcı bilgisi
$currentUser = $pdo->prepare("SELECT * FROM nx_users WHERE id=?");
$currentUser->execute([$_SESSION['user_id']]); $currentUser=$currentUser->fetch();

// Mevcut yetkiler
$permPages = [
    'dashboard'   => 'Dashboard',
    'workorder'   => 'Servis Kaydı',
    'tracking'    => 'Servis Takip',
    'customers'   => 'Müşteriler',
    'devices'     => 'Cihazlar',
    'parts'       => 'Parça Stok',
    'invoices'    => 'Faturalar',
    'reports'     => 'Raporlar',
    'technicians' => 'Teknisyenler',
    'wa_templates'=> 'Mesaj Şablonları',
    'settings'    => 'Ayarlar',
    'blacklist'   => 'Kara Liste',
];
// Varsayılan yetkiler
$defaultPerms = [
    'technician' => ['dashboard','workorder','tracking'],
    'cashier'    => ['dashboard','workorder','tracking','customers','devices','invoices'],
    'manager'    => array_keys($permPages),
];
$perms = [];
foreach (['technician','cashier','manager'] as $r) {
    $saved = store_setting($storeId,'perm_'.$r,'');
    $perms[$r] = $saved ? explode(',',$saved) : $defaultPerms[$r];
}

// DİA ayarları
$diaSettings = [
    'enabled'  => store_setting($storeId,'dia_enabled','0'),
    'server'   => store_setting($storeId,'dia_server',''),
    'username' => store_setting($storeId,'dia_username',''),
    'password' => store_setting($storeId,'dia_password',''),
    'firma'    => store_setting($storeId,'dia_firma','1'),
    'donem'    => store_setting($storeId,'dia_donem','1'),
    'auto_fatura' => store_setting($storeId,'dia_auto_fatura','0'),
    'auto_cari'   => store_setting($storeId,'dia_auto_cari','0'),
];

include __DIR__.'/../layout/header.php';
?>

<style>
#toast{position:fixed;top:68px;right:20px;z-index:9999;padding:.65rem 1.1rem;border-radius:10px;font-size:.78rem;font-weight:500;display:none;box-shadow:0 4px 16px rgba(0,0,0,.1);}
#toast.success{background:var(--green);color:#fff;}
#toast.error{background:var(--red);color:#fff;}
.settings-nav{display:flex;flex-direction:column;gap:.2rem;}
.settings-nav-item{display:flex;align-items:center;gap:.6rem;padding:.6rem .85rem;border-radius:9px;font-size:.8rem;font-weight:500;color:var(--t2);cursor:pointer;border:none;background:transparent;font-family:var(--f);text-align:left;transition:all .12s;width:100%;}
.settings-nav-item:hover{background:var(--bg);color:var(--t);}
.settings-nav-item.active{background:var(--blue-dim);color:var(--store-color);}
.settings-nav-item i{font-size:16px;flex-shrink:0;}
.settings-section{display:none;}
.settings-section.active{display:block;}
.section-title{font-size:1rem;font-weight:700;margin-bottom:.25rem;}
.section-sub{font-size:.78rem;color:var(--t3);margin-bottom:1.5rem;}
.settings-group{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);overflow:hidden;margin-bottom:1.25rem;}
.settings-group-title{padding:.75rem 1.25rem;background:var(--bg);border-bottom:1px solid var(--border);font-size:.7rem;font-weight:600;color:var(--t3);text-transform:uppercase;letter-spacing:.08em;display:flex;align-items:center;gap:.4rem;}
.settings-row{display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;padding:.9rem 1.25rem;border-bottom:1px solid var(--border);}
.settings-row:last-child{border-bottom:none;}
.settings-row-info{flex:1;}
.settings-row-label{font-size:.83rem;font-weight:500;margin-bottom:.15rem;}
.settings-row-desc{font-size:.72rem;color:var(--t3);line-height:1.5;}
.settings-row-control{flex-shrink:0;min-width:220px;}
.settings-row-control input,
.settings-row-control select,
.settings-row-control textarea{width:100%;padding:.5rem .75rem;border:1px solid var(--border2);border-radius:8px;font-size:.82rem;font-family:var(--f);color:var(--t);background:var(--surface);outline:none;transition:border-color .15s;}
.settings-row-control input:focus,
.settings-row-control select:focus,
.settings-row-control textarea:focus{border-color:var(--store-color);}
</style>

<div id="toast"></div>

<div style="display:grid;grid-template-columns:200px 1fr;gap:1.25rem;align-items:start;">

<!-- Sol: Navigasyon -->
<div class="card" style="padding:.65rem;position:sticky;top:72px;">
  <div class="settings-nav">
    <button class="settings-nav-item active" onclick="showSection('firma')" data-sec="firma">
      <i class="ti ti-building"></i> Firma Bilgileri
    </button>
    <button class="settings-nav-item" onclick="showSection('sms')" data-sec="sms">
      <i class="ti ti-message"></i> SMS Ayarları
    </button>
    <button class="settings-nav-item" onclick="showSection('servis')" data-sec="servis">
      <i class="ti ti-tool"></i> Servis Ayarları
    </button>
    <button class="settings-nav-item" onclick="showSection('hesap')" data-sec="hesap">
      <i class="ti ti-user"></i> Hesabım
    </button>
    <button class="settings-nav-item" onclick="showSection('yetkiler')" data-sec="yetkiler">
      <i class="ti ti-shield-lock"></i> Yetki Yönetimi
    </button>
    <button class="settings-nav-item" onclick="showSection('dia')" data-sec="dia">
      <i class="ti ti-building-bank"></i> DİA Muhasebe
    </button>
  </div>
</div>

<!-- Sağ: İçerik -->
<div>

  <!-- FİRMA BİLGİLERİ -->
  <div class="settings-section active" id="sec-firma">
    <div class="section-title">Firma Bilgileri</div>
    <div class="section-sub">Teslim formlarında ve bildirim mesajlarında kullanılır.</div>

    <!-- LOGO -->
    <div class="settings-group" style="margin-bottom:1rem;">
      <div class="settings-group-title"><i class="ti ti-photo"></i> Firma Logosu</div>
      <div style="padding:1rem 1.1rem;">
        <div style="display:flex;align-items:flex-start;gap:1.25rem;flex-wrap:wrap;">
          <!-- Önizleme -->
          <div id="logoPreviewWrap" style="width:100px;height:100px;border-radius:14px;border:2px dashed var(--border2);display:flex;align-items:center;justify-content:center;overflow:hidden;background:var(--bg);flex-shrink:0;cursor:pointer;transition:all .15s;" onclick="document.getElementById('logoInput').click()">
            <?php if($firmLogo): ?>
            <img id="logoPreviewImg" src="<?= h($firmLogo) ?>" style="width:100%;height:100%;object-fit:contain;padding:6px;">
            <?php else: ?>
            <div id="logoPlaceholder" style="text-align:center;">
              <i class="ti ti-photo-up" style="font-size:1.5rem;color:var(--t4);display:block;margin-bottom:.25rem;"></i>
              <span style="font-size:.6rem;color:var(--t4);">Logo Yükle</span>
            </div>
            <?php endif; ?>
          </div>
          <!-- Sağ taraf -->
          <div style="flex:1;min-width:180px;">
            <div style="font-size:.8rem;font-weight:600;color:var(--t);margin-bottom:.3rem;">Firma Logosu</div>
            <div style="font-size:.72rem;color:var(--t3);margin-bottom:.75rem;line-height:1.6;">
              Sidebar'da ve PDF faturalarda görünür.<br>
              PNG, JPG, SVG · Maks 500KB
            </div>
            <div style="display:flex;gap:.4rem;flex-wrap:wrap;">
              <button type="button" id="btnLogoChoose" class="btn btn-outline btn-sm" onclick="document.getElementById('logoInput').click()">
                <i class="ti ti-upload"></i> <?= $firmLogo?'Değiştir':'Yükle' ?>
              </button>
              <?php if($firmLogo): ?>
              <button type="button" id="btnLogoDelete" class="btn btn-ghost btn-sm" style="color:var(--red);">
                <i class="ti ti-trash"></i> Kaldır
              </button>
              <?php endif; ?>
            </div>
            <div id="logoStatus" style="font-size:.72rem;margin-top:.5rem;display:none;"></div>
          </div>
        </div>
        <input type="file" id="logoInput" accept="image/*" style="display:none;">
      </div>
    </div>
      <div class="settings-group-title"><i class="ti ti-building"></i> Firma</div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Firma / Mağaza Adı</div>
          <div class="settings-row-desc">Teslim formunda ve WA mesajlarında görünür</div>
        </div>
        <div class="settings-row-control">
          <input type="text" id="s_firm_name" value="<?= h($settings['firm_name']) ?>" placeholder="NEXUS İzmir">
        </div>
      </div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Telefon</div>
          <div class="settings-row-desc">Müşteriye gönderilen mesajlarda yer alır</div>
        </div>
        <div class="settings-row-control">
          <input type="text" id="s_firm_phone" value="<?= h($settings['firm_phone']) ?>" placeholder="0232 xxx xx xx" style="font-family:var(--fm);">
        </div>
      </div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">E-posta</div>
        </div>
        <div class="settings-row-control">
          <input type="email" id="s_firm_email" value="<?= h($settings['firm_email']) ?>" placeholder="info@firma.com">
        </div>
      </div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Adres</div>
        </div>
        <div class="settings-row-control">
          <textarea id="s_firm_address" style="min-height:60px;resize:none;"><?= h($settings['firm_address']) ?></textarea>
        </div>
      </div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Şehir</div>
        </div>
        <div class="settings-row-control">
          <input type="text" id="s_firm_city" value="<?= h($settings['firm_city']) ?>" placeholder="İzmir">
        </div>
      </div>
    </div>

    <button onclick="saveFirma()" class="btn btn-primary" id="saveFirmaBtn">
      <i class="ti ti-device-floppy"></i> Firma Bilgilerini Kaydet
    </button>
  </div>

  <!-- SMS AYARLARI -->
  <div class="settings-section" id="sec-sms">
    <div class="section-title">SMS Ayarları</div>
    <div class="section-sub">SosyoMaks API üzerinden SMS gönderimi için gerekli bilgiler.</div>

    <div class="settings-group">
      <div class="settings-group-title"><i class="ti ti-message"></i> SosyoMaks API</div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Kullanıcı Adı</div>
          <div class="settings-row-desc">SosyoMaks panelindeki kullanıcı adı</div>
        </div>
        <div class="settings-row-control">
          <input type="text" id="s_sms_username" value="<?= h($settings['sms_username']) ?>" autocomplete="off">
        </div>
      </div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Şifre</div>
        </div>
        <div class="settings-row-control">
          <input type="password" id="s_sms_password" value="<?= h($settings['sms_password']) ?>" autocomplete="new-password">
        </div>
      </div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Originator (Gönderici Adı)</div>
          <div class="settings-row-desc">SMS'te görünecek gönderici başlığı</div>
        </div>
        <div class="settings-row-control" style="display:flex;gap:.4rem;align-items:flex-start;">
          <div style="flex:1;">
            <input type="text" id="s_sms_originator" value="<?= h($settings['sms_originator']) ?>" placeholder="TEKNOTEL" maxlength="11">
          </div>
          <button onclick="fetchOriginators()" class="btn btn-ghost btn-sm" title="Hesaptaki onaylı originatörleri listele" style="margin-top:1px;">
            <i class="ti ti-list"></i>
          </button>
        </div>
      </div>
      <div id="originatorList" style="display:none;padding:.5rem 1.25rem 0;"></div>
    </div>

    <!-- SMS Test -->
    <div class="settings-group">
      <div class="settings-group-title"><i class="ti ti-send"></i> Test & Bakiye</div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">SMS Bakiyesi</div>
          <div class="settings-row-desc">Kalan kredi miktarı</div>
        </div>
        <div class="settings-row-control" style="display:flex;gap:.5rem;align-items:center;">
          <span id="smsBalanceVal" style="font-size:.9rem;font-weight:600;color:var(--green);font-family:var(--fm);">—</span>
          <button onclick="checkBalance()" class="btn btn-outline btn-sm"><i class="ti ti-refresh"></i> Sorgula</button>
        </div>
      </div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Test SMS Gönder</div>
          <div class="settings-row-desc">Önce kaydet, sonra test et</div>
        </div>
        <div class="settings-row-control" style="display:flex;gap:.5rem;">
          <input type="text" id="testSmsPhone" placeholder="05xx xxx xx xx" style="font-family:var(--fm);flex:1;">
          <button onclick="testSms()" class="btn btn-outline btn-sm" id="testSmsBtn"><i class="ti ti-send"></i> Gönder</button>
        </div>
      </div>
    </div>

    <button onclick="saveSms()" class="btn btn-primary" id="saveSmsBtn">
      <i class="ti ti-device-floppy"></i> SMS Ayarlarını Kaydet
    </button>
  </div>

  <!-- SERVİS AYARLARI -->
  <div class="settings-section" id="sec-servis">
    <div class="section-title">Servis Ayarları</div>
    <div class="section-sub">Servis kayıtları ve fatura için varsayılan değerler.</div>

    <div class="settings-group">
      <div class="settings-group-title"><i class="ti ti-tool"></i> Servis</div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Varsayılan Garanti (gün)</div>
          <div class="settings-row-desc">Yeni servislerde otomatik seçili gelir</div>
        </div>
        <div class="settings-row-control">
          <select id="s_warranty_default">
            <?php foreach([0,7,14,30,90,180,365] as $w): ?>
            <option value="<?= $w ?>" <?= $settings['warranty_default']==$w?'selected':'' ?>>
              <?= $w===0?'Garanti Yok':$w.' Gün' ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Para Birimi</div>
        </div>
        <div class="settings-row-control">
          <select id="s_currency">
            <option value="₺" <?= $settings['currency']==='₺'?'selected':'' ?>>₺ Türk Lirası</option>
            <option value="$" <?= $settings['currency']==='$'?'selected':'' ?>>$ Dolar</option>
            <option value="€" <?= $settings['currency']==='€'?'selected':'' ?>>€ Euro</option>
          </select>
        </div>
      </div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Çalışma Saatleri</div>
          <div class="settings-row-desc">Teslim formunda görünür</div>
        </div>
        <div class="settings-row-control">
          <input type="text" id="s_working_hours" value="<?= h($settings['working_hours']) ?>" placeholder="09:00 - 19:00">
        </div>
      </div>
    </div>

    <div class="settings-group">
      <div class="settings-group-title"><i class="ti ti-receipt"></i> Fatura</div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Fatura Prefix</div>
          <div class="settings-row-desc">Örn: FTR → FTR-2024-0001</div>
        </div>
        <div class="settings-row-control">
          <input type="text" id="s_invoice_prefix" value="<?= h($settings['invoice_prefix']) ?>" placeholder="FTR" maxlength="5" style="font-family:var(--fm);">
        </div>
      </div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Fatura Alt Notu</div>
          <div class="settings-row-desc">Her faturanın altında çıkar</div>
        </div>
        <div class="settings-row-control">
          <textarea id="s_invoice_note" style="min-height:60px;resize:none;" placeholder="Teşekkür ederiz..."><?= h($settings['invoice_note']) ?></textarea>
        </div>
      </div>
    </div>

    <button onclick="saveServis()" class="btn btn-primary" id="saveServisBtn">
      <i class="ti ti-device-floppy"></i> Servis Ayarlarını Kaydet
    </button>
  </div>

  <!-- HESABIM -->
  <div class="settings-section" id="sec-hesap">
    <div class="section-title">Hesabım</div>
    <div class="section-sub">Kişisel bilgiler ve şifre değiştirme.</div>

    <div class="settings-group">
      <div class="settings-group-title"><i class="ti ti-user"></i> Profil</div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Ad Soyad</div>
        </div>
        <div class="settings-row-control">
          <input type="text" value="<?= h($currentUser['name']??'') ?>" disabled style="background:var(--bg);color:var(--t3);">
        </div>
      </div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Kullanıcı Adı</div>
        </div>
        <div class="settings-row-control">
          <input type="text" value="<?= h($currentUser['username']??'') ?>" disabled style="background:var(--bg);color:var(--t3);font-family:var(--fm);">
        </div>
      </div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Rol</div>
        </div>
        <div class="settings-row-control">
          <?php $rl=$currentUser['role']??''; $rlMap=['manager'=>'Yönetici','technician'=>'Teknisyen','cashier'=>'Kasiyer','superadmin'=>'Süper Admin']; ?>
          <div style="padding:.5rem .75rem;background:var(--blue-dim);color:var(--store-color);border-radius:8px;font-size:.8rem;font-weight:500;display:inline-block;">
            <?= $rlMap[$rl]??$rl ?>
          </div>
        </div>
      </div>
    </div>

    <div class="settings-group">
      <div class="settings-group-title"><i class="ti ti-lock"></i> Şifre Değiştir</div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Mevcut Şifre</div>
        </div>
        <div class="settings-row-control">
          <input type="password" id="s_old_pass" autocomplete="current-password">
        </div>
      </div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Yeni Şifre</div>
          <div class="settings-row-desc">En az 6 karakter</div>
        </div>
        <div class="settings-row-control">
          <input type="password" id="s_new_pass" autocomplete="new-password">
        </div>
      </div>
      <div class="settings-row">
        <div class="settings-row-info">
          <div class="settings-row-label">Yeni Şifre (Tekrar)</div>
        </div>
        <div class="settings-row-control">
          <input type="password" id="s_new_pass2" autocomplete="new-password">
        </div>
      </div>
    </div>

    <button onclick="changePassword()" class="btn btn-primary" id="savePassBtn">
      <i class="ti ti-lock"></i> Şifreyi Değiştir
    </button>
  </div>

  <!-- YETKİ YÖNETİMİ -->
  <div class="settings-section" id="sec-yetkiler">
    <div class="section-title">Yetki Yönetimi</div>
    <div class="section-sub">Her rol için hangi sayfalara erişilebileceğini belirleyin. <strong>Yönetici</strong> rolü her zaman tam yetkilidir.</div>

    <?php
    $roleLabels = ['technician'=>'🔧 Teknisyen','cashier'=>'💵 Kasiyer','manager'=>'👑 Yönetici'];
    $roleColors = ['technician'=>'var(--store-color)','cashier'=>'var(--green)','manager'=>'#6366f1'];
    $roleDesc   = [
        'technician' => 'Servis kaydı ve onarım süreciyle ilgilenen teknisyen.',
        'cashier'    => 'Müşteri işlemleri ve faturalarla ilgilenen kasiyer.',
        'manager'    => 'Tüm panel yetkisine sahip yönetici. Değiştirilemez.',
    ];
    foreach (['technician','cashier','manager'] as $role):
        $isManager = $role === 'manager';
    ?>
    <div class="settings-group" style="margin-bottom:1.25rem;">
      <div class="settings-group-title" style="color:<?= $roleColors[$role] ?>;">
        <?= $roleLabels[$role] ?>
        <span style="font-size:.7rem;font-weight:400;color:var(--t3);margin-left:.5rem;"><?= $roleDesc[$role] ?></span>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:.5rem;padding:.85rem;">
        <?php foreach ($permPages as $page => $label):
          $checked = $isManager || in_array($page, $perms[$role]);
          $disabled = $isManager || in_array($page, ['dashboard']); // dashboard her zaman açık
        ?>
        <label style="display:flex;align-items:center;gap:.6rem;padding:.5rem .75rem;background:var(--bg);border:1.5px solid <?= ($checked && !$isManager)?'rgba(0,113,227,.25)':'var(--border)' ?>;border-radius:9px;cursor:<?= $disabled?'not-allowed':'pointer' ?>;transition:all .15s;"
          onmouseover="<?= !$disabled?'this.style.borderColor=\'var(--border2)\'':'' ?>"
          onmouseout="this.style.borderColor='<?= ($checked && !$isManager)?'rgba(0,113,227,.25)':'var(--border)' ?>'">
          <input type="checkbox"
            name="perm_<?= $role ?>[]"
            value="<?= $page ?>"
            data-role="<?= $role ?>"
            <?= $checked ? 'checked' : '' ?>
            <?= $disabled ? 'disabled' : '' ?>
            style="accent-color:<?= $roleColors[$role] ?>;width:15px;height:15px;flex-shrink:0;">
          <span style="font-size:.78rem;font-weight:<?= $checked?'600':'400' ?>;color:<?= $checked?'var(--t)':'var(--t3)' ?>;"><?= $label ?></span>
        </label>
        <?php endforeach; ?>
      </div>
      <?php if(!$isManager): ?>
      <div style="padding:0 .85rem .85rem;">
        <button onclick="savePerms('<?= $role ?>')" class="btn btn-primary btn-sm" id="savePerms_<?= $role ?>">
          <i class="ti ti-device-floppy"></i> <?= $roleLabels[$role] ?> Yetkilerini Kaydet
        </button>
      </div>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>

<!-- DİA MUHASEBE -->
<div class="settings-section" id="sec-dia">
  <div class="section-title">DİA Muhasebe Entegrasyonu</div>
  <div class="section-sub">Fatura ve cari kartları otomatik olarak DİA'ya aktarın.</div>

  <div class="settings-group" style="margin-bottom:1rem;">
    <div class="settings-group-title"><i class="ti ti-toggle-right"></i> Entegrasyon Durumu</div>
    <div class="settings-row">
      <div>
        <div class="settings-row-label">DİA Entegrasyonu Aktif</div>
        <div class="settings-row-sub">Kapatırsanız hiçbir veri DİA'ya gönderilmez</div>
      </div>
      <div class="settings-row-right">
        <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;">
          <input type="checkbox" id="diaEnabled" <?= $diaSettings['enabled']==='1'?'checked':'' ?>
            style="width:18px;height:18px;accent-color:var(--store-color);">
          <span style="font-size:.78rem;font-weight:600;" id="diaEnabledLabel"><?= $diaSettings['enabled']==='1'?'Aktif':'Pasif' ?></span>
        </label>
      </div>
    </div>
  </div>

  <div class="settings-group" style="margin-bottom:1rem;">
    <div class="settings-group-title"><i class="ti ti-server"></i> Bağlantı Bilgileri</div>
    <div style="padding:.85rem 1rem;display:flex;flex-direction:column;gap:.75rem;">
      <div class="col2">
        <div class="fg">
          <label>Sunucu Adresi</label>
          <input type="text" id="diaServer" value="<?= h($diaSettings['server']) ?>" placeholder="ornek.ws.dia.com.tr">
          <span style="font-size:.65rem;color:var(--t4);">Sadece domain, https:// olmadan</span>
        </div>
        <div class="fg">
          <label>Kullanıcı Adı</label>
          <input type="text" id="diaUsername" value="<?= h($diaSettings['username']) ?>" autocomplete="off">
        </div>
      </div>
      <div class="col2">
        <div class="fg">
          <label>Şifre</label>
          <div style="position:relative;">
            <input type="password" id="diaPassword" value="<?= h($diaSettings['password']) ?>" autocomplete="new-password" style="padding-right:2.5rem;">
            <button id="btnDiaPass" type="button" style="position:absolute;right:.75rem;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--t3);">
              <i class="ti ti-eye" id="diaPassIco"></i>
            </button>
          </div>
        </div>
        <div class="col2">
          <div class="fg">
            <label>Firma Kodu</label>
            <input type="number" id="diaFirma" value="<?= h($diaSettings['firma']) ?>" min="1" style="font-family:var(--fm);">
          </div>
          <div class="fg">
            <label>Dönem Kodu</label>
            <input type="number" id="diaDonem" value="<?= h($diaSettings['donem']) ?>" min="1" style="font-family:var(--fm);">
          </div>
        </div>
      </div>
      <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap;">
        <button id="btnTestDia" class="btn btn-outline btn-sm"><i class="ti ti-plug"></i> Bağlantıyı Test Et</button>
        <div id="diaTestResult" style="font-size:.75rem;padding:.3rem .65rem;border-radius:7px;display:none;"></div>
      </div>
    </div>
  </div>

  <div class="settings-group" style="margin-bottom:1rem;">
    <div class="settings-group-title"><i class="ti ti-robot"></i> Otomatik Aktarım</div>
    <div class="settings-row">
      <div>
        <div class="settings-row-label">Fatura Oluşunca DİA'ya Gönder</div>
        <div class="settings-row-sub">Teknotel'de fatura kesildiğinde otomatik DİA'ya satış faturası gönderilir</div>
      </div>
      <div class="settings-row-right">
        <input type="checkbox" id="diaAutoFatura" <?= $diaSettings['auto_fatura']==='1'?'checked':'' ?>
          style="width:18px;height:18px;accent-color:var(--store-color);">
      </div>
    </div>
    <div class="settings-row">
      <div>
        <div class="settings-row-label">Yeni Müşteri DİA'ya Cari Aç</div>
        <div class="settings-row-sub">Teknotel'de müşteri eklendiğinde DİA'da otomatik cari kart oluşturulur</div>
      </div>
      <div class="settings-row-right">
        <input type="checkbox" id="diaAutoCari" <?= $diaSettings['auto_cari']==='1'?'checked':'' ?>
          style="width:18px;height:18px;accent-color:var(--store-color);">
      </div>
    </div>
  </div>

  <div class="settings-group" style="margin-bottom:1.25rem;">
    <div class="settings-group-title"><i class="ti ti-tools"></i> İlk Kurulum</div>
    <div style="padding:.85rem 1rem;">
      <div style="font-size:.78rem;color:var(--t2);margin-bottom:.65rem;line-height:1.6;">
        DİA'da <strong>TEKNOTEL-HIZMET</strong> adlı bir hizmet stok kartı oluşturulması gerekiyor.
        Ayarları kaydettikten sonra bu butona <strong>tek seferlik</strong> basın.
      </div>
      <button id="btnDiaHizmet" class="btn btn-outline btn-sm"><i class="ti ti-package"></i> Hizmet Kartı Oluştur</button>
      <div id="diaHizmetResult" style="font-size:.75rem;margin-top:.5rem;display:none;"></div>
    </div>
  </div>

  <button id="saveDiaBtn" class="btn btn-primary"><i class="ti ti-device-floppy"></i> DİA Ayarlarını Kaydet</button>
</div>

</div>
</div>

<script>
const SLUG_ST='<?= h($slug) ?>';
const BASE_ST='<?= BASE ?>';

function toast(msg,type='success'){const t=document.getElementById('toast');t.textContent=msg;t.className=type;t.style.display='block';clearTimeout(t._t);t._t=setTimeout(()=>t.style.display='none',3500);}

async function stAjax(data){
  const fd=new FormData();for(const[k,v]of Object.entries(data))fd.append(k,v);
  const r=await fetch(`${BASE_ST}/${SLUG_ST}/settings`,{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
  const txt=await r.text();try{return JSON.parse(txt);}catch(e){return{ok:false,error:'Sunucu hatası'};}
}

// Sekme geçişi
function showSection(sec){
  document.querySelectorAll('.settings-section').forEach(s=>s.classList.remove('active'));
  document.querySelectorAll('.settings-nav-item').forEach(s=>s.classList.remove('active'));
  document.getElementById('sec-'+sec)?.classList.add('active');
  document.querySelector(`[data-sec="${sec}"]`)?.classList.add('active');
  localStorage.setItem('nx_settings_tab_<?= $storeId ?>',sec);
}
// Kaydedilmiş sekmeyi aç
const _savedTab=localStorage.getItem('nx_settings_tab_<?= $storeId ?>');
if(_savedTab)showSection(_savedTab);

// Firma kaydet
async function saveFirma(){
  const btn=document.getElementById('saveFirmaBtn');
  btn.disabled=true;btn.innerHTML='<i class="ti ti-loader-2"></i> Kaydediliyor...';
  const d=await stAjax({
    action:'save_settings',
    firm_name:document.getElementById('s_firm_name').value,
    firm_phone:document.getElementById('s_firm_phone').value,
    firm_email:document.getElementById('s_firm_email').value,
    firm_address:document.getElementById('s_firm_address').value,
    firm_city:document.getElementById('s_firm_city').value,
    // Diğer alanları boş geç (ON DUPLICATE KEY UPDATE ile korunur)
    sms_username:'',sms_password:'',sms_originator:'',
    warranty_default:'',invoice_prefix:'',invoice_note:'',
    working_hours:'',currency:'',
  });
  btn.disabled=false;btn.innerHTML='<i class="ti ti-device-floppy"></i> Firma Bilgilerini Kaydet';
  if(d.ok)toast('Firma bilgileri kaydedildi ✓');
  else toast(d.error||'Hata','error');
}

// SMS kaydet
async function saveSms(){
  const btn=document.getElementById('saveSmsBtn');
  btn.disabled=true;btn.innerHTML='<i class="ti ti-loader-2"></i> Kaydediliyor...';
  const d=await stAjax({
    action:'save_settings',
    firm_name:'',firm_phone:'',firm_email:'',firm_address:'',firm_city:'',
    sms_username:document.getElementById('s_sms_username').value,
    sms_password:document.getElementById('s_sms_password').value,
    sms_originator:document.getElementById('s_sms_originator').value,
    warranty_default:'',invoice_prefix:'',invoice_note:'',working_hours:'',currency:'',
  });
  btn.disabled=false;btn.innerHTML='<i class="ti ti-device-floppy"></i> SMS Ayarlarını Kaydet';
  if(d.ok)toast('SMS ayarları kaydedildi ✓');
  else toast(d.error||'Hata','error');
}

// Servis kaydet
async function saveServis(){
  const btn=document.getElementById('saveServisBtn');
  btn.disabled=true;btn.innerHTML='<i class="ti ti-loader-2"></i> Kaydediliyor...';
  const d=await stAjax({
    action:'save_settings',
    firm_name:'',firm_phone:'',firm_email:'',firm_address:'',firm_city:'',
    sms_username:'',sms_password:'',sms_originator:'',
    warranty_default:document.getElementById('s_warranty_default').value,
    invoice_prefix:document.getElementById('s_invoice_prefix').value,
    invoice_note:document.getElementById('s_invoice_note').value,
    working_hours:document.getElementById('s_working_hours').value,
    currency:document.getElementById('s_currency').value,
  });
  btn.disabled=false;btn.innerHTML='<i class="ti ti-device-floppy"></i> Servis Ayarlarını Kaydet';
  if(d.ok)toast('Servis ayarları kaydedildi ✓');
  else toast(d.error||'Hata','error');
}

// Originator listesi
async function fetchOriginators(){
  const d=await stAjax({action:'fetch_originators'});
  const wrap=document.getElementById('originatorList');
  if(!d.ok||!d.list?.length){wrap.style.display='none';toast('Originator listesi alınamadı','error');return;}
  wrap.style.display='block';
  wrap.innerHTML='<div style="font-size:.68rem;color:var(--t3);margin-bottom:.4rem;">Tıklayarak seç:</div>'
    +d.list.map(o=>`<button onclick="document.getElementById('s_sms_originator').value='${o}';document.getElementById('originatorList').style.display='none';" style="font-size:.72rem;padding:.25rem .6rem;margin:.15rem .2rem;border-radius:6px;border:1px solid var(--border2);background:var(--bg);cursor:pointer;font-family:var(--fm);">${o}</button>`).join('');
}

// SMS bakiye
async function checkBalance(){
  const btn=document.querySelector('[onclick="checkBalance()"]');
  btn.disabled=true;
  const d=await stAjax({action:'sms_balance'});
  btn.disabled=false;
  if(d.ok)document.getElementById('smsBalanceVal').textContent=d.balance+' kredi';
  else toast(d.error||'Bakiye sorgulanamadı','error');
}

// SMS test
async function testSms(){
  const phone=document.getElementById('testSmsPhone').value.trim();
  if(!phone){toast('Telefon numarası girin','error');return;}
  const btn=document.getElementById('testSmsBtn');
  btn.disabled=true;btn.innerHTML='<i class="ti ti-loader-2"></i>';
  const d=await stAjax({action:'test_sms',phone});
  btn.disabled=false;btn.innerHTML='<i class="ti ti-send"></i> Gönder';
  if(d.ok)toast('Test SMS gönderildi ✓');
  else toast(d.error||'Gönderilemedi','error');
}

// Yetki kaydet
async function savePerms(role){
  const boxes=document.querySelectorAll(`input[data-role="${role}"]:checked`);
  const pages=[...boxes].map(b=>b.value);
  if(!pages.includes('dashboard')) pages.unshift('dashboard');
  const btn=document.getElementById('savePerms_'+role);
  btn.disabled=true;btn.innerHTML='<i class="ti ti-loader-2"></i> Kaydediliyor...';
  const fd=new FormData();
  fd.append('action','save_permissions');
  fd.append('role',role);
  pages.forEach(p=>fd.append('pages[]',p));
  const r=await fetch(`${BASE_ST}/${SLUG_ST}/settings`,{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
  const d=await r.json().catch(()=>({ok:false,error:'Hata'}));
  btn.disabled=false;btn.innerHTML='<i class="ti ti-device-floppy"></i> Kaydet';
  if(d.ok) toast('Yetkiler kaydedildi ✓');
  else toast(d.error||'Hata','error');
}

async function changePassword(){
  const old=document.getElementById('s_old_pass').value;
  const n1=document.getElementById('s_new_pass').value;
  const n2=document.getElementById('s_new_pass2').value;
  if(!old||!n1||!n2){toast('Tüm alanları doldurun','error');return;}
  if(n1!==n2){toast('Yeni şifreler eşleşmiyor','error');return;}
  const btn=document.getElementById('savePassBtn');
  btn.disabled=true;btn.innerHTML='<i class="ti ti-loader-2"></i> Değiştiriliyor...';
  const d=await stAjax({action:'change_password',old_password:old,new_password:n1,new_password2:n2});
  btn.disabled=false;btn.innerHTML='<i class="ti ti-lock"></i> Şifreyi Değiştir';
  if(d.ok){
    toast('Şifre değiştirildi ✓');
    document.getElementById('s_old_pass').value='';
    document.getElementById('s_new_pass').value='';
    document.getElementById('s_new_pass2').value='';
  } else toast(d.error||'Hata','error');
}

// ── Logo ─────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded',function(){
  const inp = document.getElementById('logoInput');
  if(!inp) return;

  inp.addEventListener('change', async function(){
    if(!this.files[0]) return;
    const file = this.files[0];
    const status = document.getElementById('logoStatus');
    const btn = document.getElementById('btnLogoChoose');

    // Anlık önizleme
    const reader = new FileReader();
    reader.onload = e => {
      const wrap = document.getElementById('logoPreviewWrap');
      const ph = document.getElementById('logoPlaceholder');
      let img = document.getElementById('logoPreviewImg');
      if(!img){img=document.createElement('img');img.id='logoPreviewImg';img.style.cssText='width:100%;height:100%;object-fit:contain;padding:6px;';wrap.innerHTML='';wrap.appendChild(img);}
      img.src=e.target.result;
      if(ph) ph.style.display='none';
    };
    reader.readAsDataURL(file);

    // Upload
    btn.disabled=true; btn.innerHTML='<i class="ti ti-loader-2"></i> Yükleniyor...';
    status.style.display='block'; status.style.color='var(--t3)'; status.textContent='Yükleniyor...';

    const fd = new FormData();
    fd.append('action','upload_logo');
    fd.append('logo', file);
    const r = await fetch(`${BASE_ST}/${SLUG_ST}/settings`,{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
    const d = await r.json().catch(()=>({ok:false,error:'Hata'}));

    btn.disabled=false; btn.innerHTML='<i class="ti ti-upload"></i> Değiştir';
    if(d.ok){
      status.style.color='var(--green)'; status.textContent='✓ Logo kaydedildi';
      // Sil butonu ekle
      if(!document.getElementById('btnLogoDelete')){
        const del=document.createElement('button');
        del.type='button'; del.id='btnLogoDelete';
        del.className='btn btn-ghost btn-sm';
        del.style.color='var(--red)';
        del.innerHTML='<i class="ti ti-trash"></i> Kaldır';
        btn.parentNode.appendChild(del);
        del.addEventListener('click', deleteLogo);
      }
      setTimeout(()=>status.style.display='none',2500);
    } else {
      status.style.color='var(--red)'; status.textContent='✗ '+(d.error||'Hata');
    }
  });

  // Drag & drop
  const wrap = document.getElementById('logoPreviewWrap');
  if(wrap){
    wrap.addEventListener('dragover',e=>{e.preventDefault();wrap.style.borderColor='var(--store-color)';wrap.style.background='var(--blue-dim)';});
    wrap.addEventListener('dragleave',()=>{wrap.style.borderColor='';wrap.style.background='';});
    wrap.addEventListener('drop',e=>{
      e.preventDefault(); wrap.style.borderColor=''; wrap.style.background='';
      if(e.dataTransfer.files[0]){inp.files=e.dataTransfer.files;inp.dispatchEvent(new Event('change'));}
    });
  }

  const delBtn = document.getElementById('btnLogoDelete');
  if(delBtn) delBtn.addEventListener('click', deleteLogo);
});

async function deleteLogo(){
  if(!confirm('Logo kaldırılsın mı?')) return;
  const d = await stAjax({action:'delete_logo'});
  if(d.ok){
    const wrap=document.getElementById('logoPreviewWrap');
    wrap.innerHTML='<div id="logoPlaceholder" style="text-align:center;"><i class="ti ti-photo-up" style="font-size:1.5rem;color:var(--t4);display:block;margin-bottom:.25rem;"></i><span style="font-size:.6rem;color:var(--t4);">Logo Yükle</span></div>';
    document.getElementById('btnLogoDelete')?.remove();
    document.getElementById('btnLogoChoose').innerHTML='<i class="ti ti-upload"></i> Yükle';
    toast('Logo kaldırıldı');
  } else toast(d.error||'Hata','error');
}

// ── DİA ──────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded',function(){
  // Enabled toggle label
  const diaChk=document.getElementById('diaEnabled');
  const diaLbl=document.getElementById('diaEnabledLabel');
  if(diaChk&&diaLbl){
    diaChk.addEventListener('change',()=>diaLbl.textContent=diaChk.checked?'Aktif':'Pasif');
  }
  // Şifre gözter/gizle
  const diaPassBtn=document.getElementById('btnDiaPass');
  if(diaPassBtn){
    diaPassBtn.addEventListener('click',()=>{
      const inp=document.getElementById('diaPassword');
      const ico=document.getElementById('diaPassIco');
      if(inp.type==='password'){inp.type='text';ico.className='ti ti-eye-off';}
      else{inp.type='password';ico.className='ti ti-eye';}
    });
  }
  // Bağlantı testi
  const testBtn=document.getElementById('btnTestDia');
  if(testBtn){
    testBtn.addEventListener('click',async()=>{
      const res=document.getElementById('diaTestResult');
      testBtn.disabled=true;testBtn.innerHTML='<i class="ti ti-loader-2"></i> Test ediliyor...';
      const fd=new FormData();
      fd.append('action','test_dia');
      fd.append('dia_server',document.getElementById('diaServer').value);
      fd.append('dia_username',document.getElementById('diaUsername').value);
      fd.append('dia_password',document.getElementById('diaPassword').value);
      fd.append('dia_firma',document.getElementById('diaFirma').value);
      fd.append('dia_donem',document.getElementById('diaDonem').value);
      const r=await fetch(`${BASE_ST}/${SLUG_ST}/settings`,{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
      const d=await r.json().catch(()=>({ok:false,error:'Hata'}));
      testBtn.disabled=false;testBtn.innerHTML='<i class="ti ti-plug"></i> Bağlantıyı Test Et';
      res.style.display='block';
      if(d.ok){res.style.background='var(--green-dim)';res.style.color='var(--green)';res.textContent='✓ '+d.msg;}
      else{res.style.background='var(--red-dim)';res.style.color='var(--red)';res.textContent='✗ '+(d.error||'Hata');}
    });
  }
  // Kaydet
  const saveDia=document.getElementById('saveDiaBtn');
  if(saveDia){
    saveDia.addEventListener('click',async()=>{
      saveDia.disabled=true;saveDia.innerHTML='<i class="ti ti-loader-2"></i> Kaydediliyor...';
      const d=await stAjax({
        action:'save_dia',
        dia_enabled:document.getElementById('diaEnabled').checked?'1':'0',
        dia_server:document.getElementById('diaServer').value.trim(),
        dia_username:document.getElementById('diaUsername').value.trim(),
        dia_password:document.getElementById('diaPassword').value,
        dia_firma:document.getElementById('diaFirma').value,
        dia_donem:document.getElementById('diaDonem').value,
        dia_auto_fatura:document.getElementById('diaAutoFatura').checked?'1':'0',
        dia_auto_cari:document.getElementById('diaAutoCari').checked?'1':'0',
      });
      saveDia.disabled=false;saveDia.innerHTML='<i class="ti ti-device-floppy"></i> DİA Ayarlarını Kaydet';
      if(d.ok) toast('DİA ayarları kaydedildi ✓');
      else toast(d.error||'Hata','error');
    });
  }
  // Hizmet kartı oluştur
  const hizmetBtn=document.getElementById('btnDiaHizmet');
  if(hizmetBtn){
    hizmetBtn.addEventListener('click',async()=>{
      const res=document.getElementById('diaHizmetResult');
      hizmetBtn.disabled=true;hizmetBtn.innerHTML='<i class="ti ti-loader-2"></i> Oluşturuluyor...';
      const d=await stAjax({action:'dia_ensure_hizmet'});
      hizmetBtn.disabled=false;hizmetBtn.innerHTML='<i class="ti ti-package"></i> Hizmet Kartı Oluştur';
      res.style.display='block';
      if(d.ok){res.style.color='var(--green)';res.textContent='✓ TEKNOTEL-HIZMET kartı hazır'+(d.exists?' (zaten vardı)':'');}
      else{res.style.color='var(--red)';res.textContent='✗ '+(d.error||'Hata');}
    });
  }
});
</script>

<?php include __DIR__.'/../layout/footer.php'; ?>
