<?php
// admin/pages/dashboard.php — Super Admin Dashboard
require_once __DIR__.'/../../core/db.php';
require_once __DIR__.'/../../core/auth.php';
require_superadmin();

$pdo = db();

// AJAX işlemleri
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'] ?? '';

    // Mağaza ekle
    if ($action === 'add_store') {
        $name  = trim($_POST['name']  ?? '');
        $slug  = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($_POST['slug'] ?? '')));
        $city  = trim($_POST['city']  ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $color = trim($_POST['color'] ?? '#0071e3');
        if (!$name || !$slug) { echo json_encode(['ok'=>false,'error'=>'Ad ve slug zorunludur']); exit; }
        // Slug kontrolü
        $exists = $pdo->prepare("SELECT id FROM nx_stores WHERE slug=?"); $exists->execute([$slug]);
        if ($exists->fetch()) { echo json_encode(['ok'=>false,'error'=>'Bu slug zaten kullanılıyor']); exit; }
        try {
            $pdo->prepare("INSERT INTO nx_stores (name,slug,city,phone,color) VALUES (?,?,?,?,?)")
                ->execute([$name,$slug,$city,$phone,$color]);
            $storeId = (int)$pdo->lastInsertId();
            // WA şablonlarını kopyala — mevcut nexus sisteminden
            $tpls = [
                ['Cihazınız Hazır','✅',"Merhaba {musteri_adi} :wave:\n\n{cihaz} cihazınız teslim alındı ve servis sürecimiz başladı! :check:\n\nTakip kodunuz: {takip_kodu}\n\nSizi bekliyoruz :smile:\n\n{firma_adi}",'servis',1],
                ['Teşhis Sonucu','🔍',"Merhaba {musteri_adi},\n\n{cihaz} cihazınızın teknik incelemesi tamamlandı. :tool:\n\nTeşhis: {teshis}\nTahmini ücret: {ucret} TL :money:\n\nOnayınızla çalışmaya başlayabiliriz.\n\n{firma_adi}",'servis',2],
                ['Servis Sürecinde','⚙️',"Merhaba {musteri_adi},\n\n{cihaz} cihazınız şu an onarım sürecinde, en kısa sürede tamamlayacağız :tool:\n\nTakip kodunuz: {takip_kodu}\n\n{firma_adi}",'servis',3],
                ['Cihaz Hazır - Teslim','✅',"Merhaba {musteri_adi} :wave:\n\n{cihaz} cihazınız onarımı tamamlandı ve teslime hazır! :party:\n\nTakip kodunuz: {takip_kodu}\n\nSizi bekliyoruz :smile:\n\n{firma_adi}",'servis',4],
                ['Randevu Hatırlatma','📅',"Merhaba {musteri_adi},\n\nYarın {randevu_saati} saatindeki randevunuzu hatırlatmak istedik :cal:\n\n:phone: {firma_telefon}\n\n{firma_adi}",'randevu',5],
                ['Garanti Hatırlatma','🛡️',"Merhaba {musteri_adi},\n\n{cihaz} cihazınızın servis garantisi {garanti_bitis} tarihinde sona eriyor. :shield:\n\nHerhangi bir sorun yaşarsanız lütfen bize ulaşın.\n\n{firma_adi}",'garanti',6],
                ['Doğum Günü','🎂',"Merhaba {musteri_adi}! :party:\n\nDoğum gününüz kutlu olsun! :cake:\nUzun ve sağlıklı yıllar dileriz.\n\n{firma_adi}",'genel',7],
                ['Teşekkür','⭐',"Merhaba {musteri_adi},\n\nSize hizmet vermekten mutluluk duyduk! :pray:\n\nDeneyiminizi değerlendirirseniz çok mutlu oluruz :star:\n\n{firma_adi}",'genel',8],
            ];
            $stmt = $pdo->prepare("INSERT INTO nx_wa_templates (store_id,name,icon,message,category,sort_order) VALUES (?,?,?,?,?,?)");
            foreach ($tpls as $t) $stmt->execute(array_merge([$storeId], $t));
            // Varsayılan kullanıcı oluştur
            $uname = $slug.'admin';
            $pdo->prepare("INSERT INTO nx_users (store_id,name,username,password,role) VALUES (?,?,?,?,?)")
                ->execute([$storeId, $name.' Yöneticisi', $uname, password_hash('nexus2025',PASSWORD_DEFAULT), 'manager']);
            echo json_encode(['ok'=>true,'id'=>$storeId,'slug'=>$slug,'username'=>$uname,'password'=>'nexus2025']);
        } catch(Exception $e) { echo json_encode(['ok'=>false,'error'=>$e->getMessage()]); }
        exit;
    }

    // Mağaza düzenle
    if ($action === 'edit_store') {
        $id    = (int)($_POST['id']??0);
        $name  = trim($_POST['name']  ?? '');
        $city  = trim($_POST['city']  ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $color = trim($_POST['color'] ?? '#0071e3');
        $active= (int)($_POST['is_active']??1);
        $pdo->prepare("UPDATE nx_stores SET name=?,city=?,phone=?,color=?,is_active=? WHERE id=?")
            ->execute([$name,$city,$phone,$color,$active,$id]);
        // Yönetici şifresi değiştir
        $newPass = trim($_POST['manager_password'] ?? '');
        if ($newPass) {
            $pdo->prepare("UPDATE nx_users SET password=? WHERE store_id=? AND role='manager'")
                ->execute([password_hash($newPass, PASSWORD_DEFAULT), $id]);
        }
        echo json_encode(['ok'=>true]); exit;
    }

    // Mağaza sil
    if ($action === 'delete_store') {
        $id = (int)($_POST['id']??0);
        if (!$id) { echo json_encode(['ok'=>false,'error'=>'Geçersiz ID']); exit; }
        // İlişkili verileri sil
        foreach(['nx_work_orders','nx_customers','nx_devices','nx_parts','nx_wa_templates','nx_users','nx_activity_log','nx_settings','nx_order_parts'] as $t) {
            try { $pdo->prepare("DELETE FROM $t WHERE store_id=?")->execute([$id]); } catch(Exception $e){}
        }
        $pdo->prepare("DELETE FROM nx_stores WHERE id=?")->execute([$id]);
        echo json_encode(['ok'=>true]); exit;
    }

    // Kullanıcı ekle
    if ($action === 'add_user') {
        $storeId= (int)($_POST['store_id']??0);
        $name  = trim($_POST['name']  ?? '');
        $uname = trim($_POST['username'] ?? '');
        $pass  = trim($_POST['password'] ?? '');
        $role  = $_POST['role'] ?? 'technician';
        if (!$name||!$uname||!$pass) { echo json_encode(['ok'=>false,'error'=>'Tüm alanlar zorunlu']); exit; }
        try {
            $pdo->prepare("INSERT INTO nx_users (store_id,name,username,password,role) VALUES (?,?,?,?,?)")
                ->execute([$storeId,$name,$uname,password_hash($pass,PASSWORD_DEFAULT),$role]);
            echo json_encode(['ok'=>true,'id'=>$pdo->lastInsertId()]);
        } catch(Exception $e) { echo json_encode(['ok'=>false,'error'=>$e->getMessage()]); }
        exit;
    }

    // Mağazaya giriş (superadmin olarak)
    if ($action === 'enter_store') {
        $slug = preg_replace('/[^a-z0-9_-]/','',trim($_POST['slug']??''));
        $_SESSION['store_slug'] = $slug;
        echo json_encode(['ok'=>true,'url'=>BASE."/$slug/dashboard"]); exit;
    }

    echo json_encode(['ok'=>false,'error'=>'Bilinmeyen işlem']); exit;
}

// Veriler
$stores = $pdo->query("SELECT s.*, (SELECT COUNT(*) FROM nx_users u WHERE u.store_id=s.id) AS user_count,
    (SELECT COUNT(*) FROM nx_work_orders w WHERE w.store_id=s.id AND w.status NOT IN ('delivered','cancelled')) AS active_orders,
    (SELECT COALESCE(SUM(service_fee),0) FROM nx_work_orders w WHERE w.store_id=s.id AND MONTH(delivery_date)=MONTH(NOW()) AND YEAR(delivery_date)=YEAR(NOW())) AS month_rev
    FROM nx_stores s ORDER BY s.created_at DESC")->fetchAll();

$total_stores  = count($stores);
$total_active  = array_sum(array_column($stores,'active_orders'));
$total_rev     = array_sum(array_column($stores,'month_rev'));
$total_users   = $pdo->query("SELECT COUNT(*) FROM nx_users WHERE role!='superadmin'")->fetchColumn();

// Admin layout
$pageTitle = 'Mağaza Yönetimi';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>TEKNOTEL — Süper Admin</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.10.0/dist/tabler-icons.min.css">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
:root{
  --f:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;
  --bg:#0a0a0a;--bg2:#111;--bg3:#1a1a1a;--bg4:#222;
  --border:rgba(255,255,255,.08);--border2:rgba(255,255,255,.12);
  --t:#fff;--t2:rgba(255,255,255,.7);--t3:rgba(255,255,255,.4);--t4:rgba(255,255,255,.2);
  --accent:#3b82f6;--accent-dim:rgba(59,130,246,.15);
  --green:#22c55e;--green-dim:rgba(34,197,94,.12);
  --orange:#f59e0b;--orange-dim:rgba(245,158,11,.12);
  --red:#ef4444;--red-dim:rgba(239,68,68,.12);
  --radius:14px;--radius-sm:9px;
}
html,body{height:100%;font-family:var(--f);background:var(--bg);color:var(--t);font-size:14px;-webkit-font-smoothing:antialiased;}

/* Layout */
.shell{display:flex;height:100vh;overflow:hidden;}
.sidebar{width:230px;background:var(--bg2);border-right:1px solid var(--border);display:flex;flex-direction:column;flex-shrink:0;}
.main{flex:1;display:flex;flex-direction:column;overflow:hidden;}

/* Sidebar */
.sb-logo{padding:1.25rem 1.1rem;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:.75rem;}
.sb-logo-icon{width:36px;height:36px;background:var(--accent);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:.95rem;font-weight:800;color:#fff;flex-shrink:0;}
.sb-logo-name{font-size:.95rem;font-weight:700;letter-spacing:-.01em;}
.sb-logo-sub{font-size:.6rem;color:var(--t3);text-transform:uppercase;letter-spacing:.08em;margin-top:.1rem;}
.sb-nav{flex:1;padding:.65rem .6rem;}
.sb-item{display:flex;align-items:center;gap:.55rem;padding:.58rem .8rem;font-size:.8rem;color:var(--t3);text-decoration:none;border-radius:8px;transition:all .12s;cursor:pointer;border:none;background:none;width:100%;text-align:left;font-family:var(--f);}
.sb-item:hover{background:var(--bg3);color:var(--t2);}
.sb-item.active{background:var(--accent-dim);color:var(--accent);}
.sb-item i{font-size:17px;flex-shrink:0;}
.sb-foot{padding:.75rem .6rem;border-top:1px solid var(--border);}
.sb-logout{color:rgba(239,68,68,.6)!important;}
.sb-logout:hover{background:var(--red-dim)!important;color:var(--red)!important;}

/* Topbar */
.topbar{height:52px;background:var(--bg2);border-bottom:1px solid var(--border);display:flex;align-items:center;padding:0 1.5rem;gap:.75rem;flex-shrink:0;}
.topbar-title{font-size:.88rem;font-weight:600;color:var(--t2);}
.content{flex:1;overflow-y:auto;padding:1.5rem;}

/* Kartlar */
.card{background:var(--bg2);border:1px solid var(--border);border-radius:var(--radius);}
.stat-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:.75rem;margin-bottom:1.75rem;}
.stat-card{background:var(--bg2);border:1px solid var(--border);border-radius:var(--radius);padding:1.1rem 1.2rem;}
.stat-val{font-size:1.9rem;font-weight:700;letter-spacing:-.04em;line-height:1;margin-bottom:.25rem;}
.stat-label{font-size:.7rem;color:var(--t3);font-weight:500;text-transform:uppercase;letter-spacing:.07em;}
.stat-sub{font-size:.68rem;color:var(--t4);margin-top:.35rem;}

/* Mağaza grid */
.store-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:1rem;}
.store-card{background:var(--bg2);border:1px solid var(--border);border-radius:var(--radius);padding:1.25rem;transition:border-color .15s;}
.store-card:hover{border-color:var(--border2);}

/* Badge */
.badge{display:inline-flex;align-items:center;font-size:.62rem;font-weight:600;padding:.18rem .6rem;border-radius:100px;border:1px solid transparent;}
.badge-green{background:var(--green-dim);color:var(--green);border-color:rgba(34,197,94,.2);}
.badge-gray{background:var(--bg3);color:var(--t3);border-color:var(--border);}
.badge-red{background:var(--red-dim);color:var(--red);border-color:rgba(239,68,68,.2);}

/* Butonlar */
.btn{display:inline-flex;align-items:center;gap:.4rem;padding:.5rem 1rem;border-radius:100px;font-size:.78rem;font-weight:500;cursor:pointer;border:none;font-family:var(--f);transition:all .12s;text-decoration:none;line-height:1.2;}
.btn-primary{background:var(--accent);color:#fff;}
.btn-primary:hover{background:#2563eb;}
.btn-outline{background:transparent;border:1px solid var(--border2);color:var(--t2);}
.btn-outline:hover{background:var(--bg3);border-color:var(--border2);}
.btn-danger{background:var(--red);color:#fff;}
.btn-danger:hover{background:#dc2626;}
.btn-ghost{background:transparent;color:var(--t3);border:1px solid var(--border);}
.btn-ghost:hover{background:var(--bg3);color:var(--t2);}
.btn-sm{padding:.3rem .7rem;font-size:.72rem;}
.btn:disabled{opacity:.4;cursor:not-allowed;}

/* Form */
.fg{display:flex;flex-direction:column;gap:.35rem;}
.fg label{font-size:.65rem;font-weight:600;color:var(--t3);text-transform:uppercase;letter-spacing:.07em;}
.fg input,.fg select,.fg textarea{padding:.6rem .9rem;border:1px solid var(--border2);border-radius:var(--radius-sm);font-size:.82rem;font-family:var(--f);color:var(--t);background:var(--bg3);outline:none;transition:border-color .15s;}
.fg input:focus,.fg select:focus,.fg textarea:focus{border-color:var(--accent);}
.fg select option{background:var(--bg3);}
.col2{display:grid;grid-template-columns:1fr 1fr;gap:.75rem;}

/* Modal */
.modal{display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);backdrop-filter:blur(6px);z-index:500;align-items:center;justify-content:center;padding:1rem;}
.modal.open{display:flex;}
.modal-box{background:var(--bg2);border:1px solid var(--border2);border-radius:18px;width:100%;max-width:460px;max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.5);}
.modal-head{display:flex;align-items:center;justify-content:space-between;padding:1.1rem 1.4rem;border-bottom:1px solid var(--border);}
.modal-title{font-size:.9rem;font-weight:600;}
.modal-body{padding:1.4rem;display:flex;flex-direction:column;gap:.85rem;}
.modal-foot{padding:.85rem 1.4rem;border-top:1px solid var(--border);display:flex;gap:.5rem;}
.modal-close{width:28px;height:28px;border-radius:7px;background:var(--bg3);border:1px solid var(--border);cursor:pointer;color:var(--t3);display:flex;align-items:center;justify-content:center;font-size:.9rem;}
.modal-close:hover{color:var(--t);}

/* Toast */
#toast{position:fixed;top:16px;right:16px;z-index:9999;padding:.65rem 1.1rem;border-radius:10px;font-size:.78rem;font-weight:500;display:none;max-width:300px;border:1px solid transparent;}
#toast.success{background:#14532d;color:var(--green);border-color:rgba(34,197,94,.2);}
#toast.error{background:#450a0a;color:var(--red);border-color:rgba(239,68,68,.2);}
#toast.info{background:#1e3a5f;color:#60a5fa;border-color:rgba(96,165,250,.2);}

/* Renk seçici */
.color-dots{display:flex;gap:.4rem;flex-wrap:wrap;margin-top:.4rem;}
.color-dot{width:26px;height:26px;border-radius:50%;cursor:pointer;border:2px solid transparent;transition:all .12s;}
.color-dot:hover,.color-dot.selected{border-color:#fff;transform:scale(1.15);}

@media(max-width:768px){
  .sidebar{display:none;}
  .stat-grid{grid-template-columns:repeat(2,1fr);}
  .store-grid{grid-template-columns:1fr;}
}
</style>
</head>
<body>
<div id="toast"></div>

<div class="shell">

<!-- Sidebar -->
<nav class="sidebar">
  <div class="sb-logo">
    <div class="sb-logo-icon">T</div>
    <div>
      <div class="sb-logo-name">TEKNOTEL</div>
      <div class="sb-logo-sub">Süper Admin</div>
    </div>
  </div>
  <div class="sb-nav">
    <a href="<?= BASE ?>/admin/" class="sb-item active"><i class="ti ti-building-store"></i> Mağazalar</a>
    <a href="<?= BASE ?>/admin/?p=logout" class="sb-item sb-logout" style="margin-top:.25rem;"><i class="ti ti-logout"></i> Çıkış Yap</a>
  </div>
  <div class="sb-foot" style="font-size:.65rem;color:var(--t4);padding:1rem;">
    <?= APP_NAME ?> v<?= APP_VERSION ?> · <?= date('Y') ?>
  </div>
</nav>

<!-- Main -->
<div class="main">
  <div class="topbar">
    <div class="topbar-title">Mağaza Yönetimi</div>
    <div style="margin-left:auto;display:flex;gap:.5rem;">
      <div style="font-size:.72rem;color:var(--t3);align-self:center;"><?= date('d.m.Y H:i') ?></div>
      <button onclick="openModal('addStoreModal')" class="btn btn-primary btn-sm">
        <i class="ti ti-plus"></i> Yeni Mağaza
      </button>
    </div>
  </div>

  <div class="content">

    <!-- İstatistikler -->
    <div class="stat-grid">
      <div class="stat-card">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:.5rem;">
          <div class="stat-val" style="color:var(--accent);"><?= $total_stores ?></div>
          <div style="width:32px;height:32px;background:var(--accent-dim);border-radius:9px;display:flex;align-items:center;justify-content:center;"><i class="ti ti-building-store" style="color:var(--accent);font-size:15px;"></i></div>
        </div>
        <div class="stat-label">Toplam Mağaza</div>
        <div class="stat-sub"><?= count(array_filter($stores,fn($s)=>$s['is_active'])) ?> aktif · <?= count(array_filter($stores,fn($s)=>!$s['is_active'])) ?> pasif</div>
      </div>
      <div class="stat-card">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:.5rem;">
          <div class="stat-val" style="color:var(--orange);"><?= $total_active ?></div>
          <div style="width:32px;height:32px;background:var(--orange-dim);border-radius:9px;display:flex;align-items:center;justify-content:center;"><i class="ti ti-tool" style="color:var(--orange);font-size:15px;"></i></div>
        </div>
        <div class="stat-label">Aktif Servis</div>
        <div class="stat-sub">Tüm mağazalar toplamı</div>
      </div>
      <div class="stat-card">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:.5rem;">
          <div class="stat-val" style="color:var(--green);"><?= number_format((float)$total_rev,0,'.','.') ?> ₺</div>
          <div style="width:32px;height:32px;background:var(--green-dim);border-radius:9px;display:flex;align-items:center;justify-content:center;"><i class="ti ti-chart-line" style="color:var(--green);font-size:15px;"></i></div>
        </div>
        <div class="stat-label">Bu Ay Gelir</div>
        <div class="stat-sub">Teslim edilen servisler</div>
      </div>
      <div class="stat-card">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:.5rem;">
          <div class="stat-val"><?= $total_users ?></div>
          <div style="width:32px;height:32px;background:var(--bg3);border-radius:9px;display:flex;align-items:center;justify-content:center;"><i class="ti ti-users" style="color:var(--t3);font-size:15px;"></i></div>
        </div>
        <div class="stat-label">Kullanıcı</div>
        <div class="stat-sub">Yönetici · Teknisyen · Kasiyer</div>
      </div>
    </div>

    <!-- Mağaza Kartları -->
    <?php if(!$stores): ?>
    <div style="text-align:center;padding:5rem 2rem;background:var(--bg2);border:1px solid var(--border);border-radius:var(--radius);">
      <i class="ti ti-building-store" style="font-size:3rem;color:var(--t4);display:block;margin-bottom:1rem;"></i>
      <div style="font-size:1rem;font-weight:600;color:var(--t2);margin-bottom:.4rem;">Henüz mağaza yok</div>
      <div style="font-size:.8rem;color:var(--t3);margin-bottom:1.5rem;">İlk mağazanı ekleyerek başla</div>
      <button onclick="openModal('addStoreModal')" class="btn btn-primary"><i class="ti ti-plus"></i> Mağaza Ekle</button>
    </div>
    <?php else: ?>
    <div class="store-grid">
    <?php foreach($stores as $s):
      $mgr = $pdo->prepare("SELECT username,last_login FROM nx_users WHERE store_id=? AND role='manager' LIMIT 1");
      $mgr->execute([$s['id']]); $mgr = $mgr->fetch();
    ?>
    <div class="store-card">
      <!-- Kart başlık -->
      <div style="display:flex;align-items:center;gap:.9rem;margin-bottom:1.1rem;">
        <div style="width:46px;height:46px;border-radius:13px;background:<?= h($s['color']) ?>;display:flex;align-items:center;justify-content:center;font-size:1.2rem;font-weight:800;color:#fff;flex-shrink:0;box-shadow:0 4px 12px <?= h($s['color']) ?>44;">
          <?= mb_strtoupper(mb_substr($s['name'],0,1,'UTF-8'),'UTF-8') ?>
        </div>
        <div style="flex:1;min-width:0;">
          <div style="font-size:.95rem;font-weight:700;margin-bottom:.15rem;"><?= h($s['name']) ?></div>
          <div style="font-size:.68rem;color:var(--t4);font-family:monospace;">nyxlab.com.tr/teknotel/<?= h($s['slug']) ?>/</div>
          <?php if($s['city']): ?><div style="font-size:.68rem;color:var(--t3);margin-top:.1rem;"><i class="ti ti-map-pin" style="font-size:11px;"></i> <?= h($s['city']) ?></div><?php endif; ?>
        </div>
        <span class="badge <?= $s['is_active']?'badge-green':'badge-red' ?>">
          <?= $s['is_active']?'Aktif':'Pasif' ?>
        </span>
      </div>

      <!-- İstatistikler -->
      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:.5rem;margin-bottom:1.1rem;">
        <div style="text-align:center;padding:.6rem .4rem;background:var(--bg3);border-radius:9px;border:1px solid var(--border);">
          <div style="font-size:1.25rem;font-weight:700;color:var(--accent);letter-spacing:-.03em;"><?= (int)$s['active_orders'] ?></div>
          <div style="font-size:.6rem;color:var(--t4);text-transform:uppercase;letter-spacing:.06em;margin-top:.1rem;">Aktif</div>
        </div>
        <div style="text-align:center;padding:.6rem .4rem;background:var(--bg3);border-radius:9px;border:1px solid var(--border);">
          <div style="font-size:1.25rem;font-weight:700;color:var(--green);letter-spacing:-.03em;"><?= number_format((float)$s['month_rev'],0) ?></div>
          <div style="font-size:.6rem;color:var(--t4);text-transform:uppercase;letter-spacing:.06em;margin-top:.1rem;">Bu Ay ₺</div>
        </div>
        <div style="text-align:center;padding:.6rem .4rem;background:var(--bg3);border-radius:9px;border:1px solid var(--border);">
          <div style="font-size:1.25rem;font-weight:700;letter-spacing:-.03em;"><?= (int)$s['user_count'] ?></div>
          <div style="font-size:.6rem;color:var(--t4);text-transform:uppercase;letter-spacing:.06em;margin-top:.1rem;">Kullanıcı</div>
        </div>
      </div>

      <?php if($mgr): ?>
      <div style="font-size:.68rem;color:var(--t4);margin-bottom:.85rem;display:flex;align-items:center;gap:.35rem;">
        <i class="ti ti-user" style="font-size:11px;"></i>
        Yönetici: <span style="color:var(--t3);font-family:monospace;"><?= h($mgr['username']) ?></span>
        <?php if($mgr['last_login']): ?>
        · Son giriş: <?= date('d.m.Y', strtotime($mgr['last_login'])) ?>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <!-- Butonlar -->
      <div style="display:flex;gap:.4rem;">
        <button onclick="enterStore('<?= h($s['slug']) ?>')" class="btn btn-primary btn-sm" style="flex:1;justify-content:center;">
          <i class="ti ti-login"></i> Panele Gir
        </button>
        <a href="<?= BASE ?>/<?= h($s['slug']) ?>/dashboard" target="_blank" class="btn btn-ghost btn-sm" title="Yeni sekmede aç">
          <i class="ti ti-external-link"></i>
        </a>
        <button class="btn btn-ghost btn-sm" title="Düzenle"
          data-store='<?= htmlspecialchars(json_encode($s, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>'
          onclick="editStore(JSON.parse(this.dataset.store))">
          <i class="ti ti-settings"></i>
        </button>
        <button class="btn btn-ghost btn-sm" title="Sil" style="color:var(--red);"
          onclick="deleteStore(<?= $s['id'] ?>,'<?= h($s['name']) ?>')">
          <i class="ti ti-trash"></i>
        </button>
      </div>
    </div>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>

  </div><!-- /content -->
</div><!-- /main -->
</div><!-- /shell -->

<!-- Yeni Mağaza Modalı -->
<div class="modal" id="addStoreModal">
  <div class="modal-box">
    <div class="modal-head">
      <div class="modal-title"><i class="ti ti-building-store" style="margin-right:.4rem;"></i>Yeni Mağaza</div>
      <button class="modal-close" onclick="closeModal('addStoreModal')">✕</button>
    </div>
    <div class="modal-body">
      <div class="fg"><label>Mağaza Adı *</label><input type="text" id="sName" placeholder="NEXUS İzmir"></div>
      <div class="fg">
        <label>URL Slug * <span style="font-weight:400;color:var(--t4);text-transform:none;letter-spacing:0;">(nyxlab.com.tr/teknotel/<strong style="color:var(--accent);">izmir</strong>/)</span></label>
        <input type="text" id="sSlug" placeholder="izmir" style="font-family:monospace;" oninput="this.value=this.value.toLowerCase().replace(/[^a-z0-9_-]/g,'')">
      </div>
      <div class="col2">
        <div class="fg"><label>Şehir</label><input type="text" id="sCity" placeholder="İzmir"></div>
        <div class="fg"><label>Telefon</label><input type="text" id="sPhone" style="font-family:monospace;"></div>
      </div>
      <div class="fg">
        <label>Tema Rengi</label>
        <div class="color-dots" id="sColorDots">
          <?php foreach(['#3b82f6','#22c55e','#f59e0b','#ef4444','#8b5cf6','#06b6d4','#f97316','#ec4899'] as $i=>$clr): ?>
          <div class="color-dot <?= $i===0?'selected':'' ?>" style="background:<?= $clr ?>;" onclick="selectColor('<?= $clr ?>','sColorDots','sColor')"></div>
          <?php endforeach; ?>
        </div>
        <input type="hidden" id="sColor" value="#3b82f6">
      </div>
    </div>
    <div class="modal-foot">
      <button onclick="addStore()" class="btn btn-primary" style="flex:1;justify-content:center;padding:.75rem;" id="addStoreBtn">
        <i class="ti ti-plus"></i> Mağazayı Oluştur
      </button>
      <button onclick="closeModal('addStoreModal')" class="btn btn-outline">İptal</button>
    </div>
  </div>
</div>

<!-- Başarı Modalı -->
<div class="modal" id="storeSuccessModal">
  <div class="modal-box">
    <div class="modal-head"><div class="modal-title">✅ Mağaza Oluşturuldu</div></div>
    <div class="modal-body">
      <div style="background:var(--green-dim);border:1px solid rgba(34,197,94,.2);border-radius:10px;padding:1rem;">
        <div style="font-size:.75rem;font-weight:600;color:var(--green);margin-bottom:.6rem;text-transform:uppercase;letter-spacing:.07em;">Giriş Bilgileri</div>
        <div style="font-size:.82rem;color:var(--t2);line-height:2;font-family:monospace;">
          URL: <strong id="ss_url"></strong><br>
          Kullanıcı: <strong id="ss_user"></strong><br>
          Şifre: <strong>nexus2025</strong>
        </div>
      </div>
      <div style="font-size:.75rem;color:var(--orange);background:var(--orange-dim);border:1px solid rgba(245,158,11,.2);border-radius:8px;padding:.65rem .85rem;">
        ⚠ İlk girişten sonra şifreyi değiştirin.
      </div>
    </div>
    <div class="modal-foot">
      <button onclick="enterStore(document.getElementById('ss_slug').value)" class="btn btn-primary" style="flex:1;justify-content:center;">Panele Git →</button>
      <button onclick="closeModal('storeSuccessModal');location.reload()" class="btn btn-outline">Kapat</button>
    </div>
    <input type="hidden" id="ss_slug">
  </div>
</div>

<!-- Düzenle Modalı -->
<div class="modal" id="editStoreModal">
  <div class="modal-box">
    <div class="modal-head">
      <div class="modal-title"><i class="ti ti-settings" style="margin-right:.4rem;"></i>Mağaza Düzenle</div>
      <button class="modal-close" onclick="closeModal('editStoreModal')">✕</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="eId">
      <div class="fg"><label>Mağaza Adı</label><input type="text" id="eName"></div>
      <div class="col2">
        <div class="fg"><label>Şehir</label><input type="text" id="eCity"></div>
        <div class="fg"><label>Telefon</label><input type="text" id="ePhone" style="font-family:monospace;"></div>
      </div>
      <div class="fg">
        <label>Tema Rengi</label>
        <div class="color-dots" id="eColorDots">
          <?php foreach(['#3b82f6','#22c55e','#f59e0b','#ef4444','#8b5cf6','#06b6d4','#f97316','#ec4899'] as $clr): ?>
          <div class="color-dot" style="background:<?= $clr ?>;" onclick="selectColor('<?= $clr ?>','eColorDots','eColor')"></div>
          <?php endforeach; ?>
        </div>
        <input type="hidden" id="eColor" value="#3b82f6">
      </div>
      <div class="fg">
        <label>Durum</label>
        <select id="eActive">
          <option value="1">✅ Aktif</option>
          <option value="0">⏸ Pasif</option>
        </select>
      </div>
      <div style="border-top:1px solid var(--border);padding-top:.85rem;">
        <div class="fg">
          <label>Yönetici Şifresi Değiştir <span style="font-weight:400;text-transform:none;letter-spacing:0;color:var(--t4);">(boş bırakılırsa değişmez)</span></label>
          <input type="password" id="eManagerPass" placeholder="Yeni şifre..." autocomplete="new-password">
        </div>
      </div>
    </div>
    <div class="modal-foot">
      <button onclick="saveEditStore()" class="btn btn-primary" style="flex:1;justify-content:center;padding:.75rem;" id="editStoreBtn">
        Kaydet
      </button>
      <button onclick="closeModal('editStoreModal')" class="btn btn-outline">İptal</button>
    </div>
  </div>
</div>

<script>
function toast(msg,type='success',dur=3000){
  const t=document.getElementById('toast');
  t.textContent=msg;t.className=type;t.style.display='block';
  clearTimeout(t._t);t._t=setTimeout(()=>t.style.display='none',dur);
}
function openModal(id){document.getElementById(id).classList.add('open');}
function closeModal(id){document.getElementById(id).classList.remove('open');}
document.addEventListener('keydown',e=>{if(e.key==='Escape')document.querySelectorAll('.modal.open').forEach(m=>m.classList.remove('open'));});

async function adminAjax(data){
  const fd=new FormData();
  for(const[k,v]of Object.entries(data)) fd.append(k,v);
  const r=await fetch(window.location.href.split('?')[0],{
    method:'POST',
    headers:{'X-Requested-With':'XMLHttpRequest'},
    body:fd
  });
  const text=await r.text();
  try{return JSON.parse(text);}
  catch(e){console.error('Non-JSON:',text);return{ok:false,error:'Sunucu hatası'};}
}

// Renk seçici
function selectColor(color,dotsId,inputId){
  document.getElementById(inputId).value=color;
  document.querySelectorAll('#'+dotsId+' .color-dot').forEach(d=>{
    d.classList.toggle('selected',d.style.background===color||d.style.backgroundColor===color);
  });
}

// Yeni mağaza
async function addStore(){
  const name=document.getElementById('sName').value.trim();
  const slug=document.getElementById('sSlug').value.trim();
  if(!name||!slug){toast('Ad ve slug zorunludur','error');return;}
  const btn=document.getElementById('addStoreBtn');
  btn.disabled=true;btn.innerHTML='<i class="ti ti-loader-2"></i> Oluşturuluyor...';
  const d=await adminAjax({
    action:'add_store',name,slug,
    city:document.getElementById('sCity').value.trim(),
    phone:document.getElementById('sPhone').value.trim(),
    color:document.getElementById('sColor').value
  });
  btn.disabled=false;btn.innerHTML='<i class="ti ti-plus"></i> Mağazayı Oluştur';
  if(d.ok){
    closeModal('addStoreModal');
    document.getElementById('ss_url').textContent='nyxlab.com.tr/teknotel/'+d.slug+'/';
    document.getElementById('ss_user').textContent=d.username;
    document.getElementById('ss_slug').value=d.slug;
    openModal('storeSuccessModal');
  } else toast(d.error||'Hata','error');
}

// Düzenle
function editStore(s){
  document.getElementById('eId').value=s.id;
  document.getElementById('eName').value=s.name||'';
  document.getElementById('eCity').value=s.city||'';
  document.getElementById('ePhone').value=s.phone||'';
  document.getElementById('eColor').value=s.color||'#3b82f6';
  document.getElementById('eActive').value=s.is_active;
  document.getElementById('eManagerPass').value='';
  // Renk noktalarını güncelle
  document.querySelectorAll('#eColorDots .color-dot').forEach(d=>{
    const bg=d.style.backgroundColor||d.style.background;
    d.classList.toggle('selected',bg===s.color||d.style.background===s.color);
  });
  openModal('editStoreModal');
}

async function saveEditStore(){
  const btn=document.getElementById('editStoreBtn');
  btn.disabled=true;btn.textContent='Kaydediliyor...';
  const d=await adminAjax({
    action:'edit_store',
    id:document.getElementById('eId').value,
    name:document.getElementById('eName').value.trim(),
    city:document.getElementById('eCity').value.trim(),
    phone:document.getElementById('ePhone').value.trim(),
    color:document.getElementById('eColor').value,
    is_active:document.getElementById('eActive').value,
    manager_password:document.getElementById('eManagerPass').value.trim(),
  });
  btn.disabled=false;btn.textContent='Kaydet';
  if(d.ok){toast('Kaydedildi ✓');closeModal('editStoreModal');setTimeout(()=>location.reload(),600);}
  else toast(d.error||'Hata','error');
}

// Sil
async function deleteStore(id,name){
  if(!confirm(`"${name}" mağazası ve tüm verileri silinecek.\n\nEmin misiniz?`)) return;
  const code=prompt('Onay için mağaza adını yazın:');
  if(code!==name){toast('İsim eşleşmedi, silme iptal edildi','error');return;}
  const d=await adminAjax({action:'delete_store',id});
  if(d.ok){toast('Mağaza silindi');setTimeout(()=>location.reload(),600);}
  else toast(d.error||'Hata','error');
}

// Panele gir
async function enterStore(slug){
  const d=await adminAjax({action:'enter_store',slug});
  if(d.ok) location.href=d.url;
  else toast(d.error||'Hata','error');
}
</script>
</body>
</html>

<style>
:root{--store-color:#1d1d1f;}
.admin-shell{display:flex;height:100vh;overflow:hidden;}
.admin-sb{width:220px;background:#1d1d1f;display:flex;flex-direction:column;flex-shrink:0;}
.admin-sb-head{padding:1.1rem 1rem;border-bottom:1px solid rgba(255,255,255,.08);}
.admin-sb-logo{font-size:1.05rem;font-weight:800;color:#fff;letter-spacing:-.01em;}
.admin-sb-sub{font-size:.62rem;color:rgba(255,255,255,.4);text-transform:uppercase;letter-spacing:.1em;margin-top:.1rem;}
.admin-sb-nav{flex:1;padding:.5rem 0;}
.admin-sb-item{display:flex;align-items:center;gap:.55rem;padding:.55rem 1rem;font-size:.78rem;color:rgba(255,255,255,.55);text-decoration:none;border-radius:7px;margin:0 .4rem;transition:all .12s;}
.admin-sb-item:hover{background:rgba(255,255,255,.07);color:rgba(255,255,255,.9);}
.admin-sb-item.active{background:rgba(255,255,255,.1);color:#fff;}
.admin-sb-item i{font-size:16px;}
.admin-sb-foot{padding:.75rem;border-top:1px solid rgba(255,255,255,.08);}
.admin-main{flex:1;display:flex;flex-direction:column;overflow:hidden;background:var(--bg);}
.admin-topbar{height:54px;background:var(--surface);border-bottom:1px solid var(--border);display:flex;align-items:center;padding:0 1.25rem;gap:.75rem;}
.admin-content{flex:1;overflow-y:auto;padding:1.5rem;}
.store-card{background:var(--surface);border:1px solid var(--border);border-radius:14px;padding:1.25rem;transition:all .15s;box-shadow:0 1px 3px rgba(0,0,0,.05);}
.store-card:hover{border-color:var(--border2);box-shadow:0 4px 16px rgba(0,0,0,.08);}
.store-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:1rem;}
</style>
</head>
<body>
<div id="toast"></div>

<div class="admin-shell">
<!-- Admin Sidebar -->
<nav class="admin-sb">
  <div class="admin-sb-head">
    <div class="admin-sb-logo">TEKNOTEL</div>
    <div class="admin-sb-sub">Süper Admin</div>
  </div>
  <div class="admin-sb-nav">
    <a href="<?= BASE ?>/admin/" class="admin-sb-item active"><i class="ti ti-building-store"></i> Mağazalar</a>
    <a href="<?= BASE ?>/admin/?p=users" class="admin-sb-item"><i class="ti ti-users"></i> Kullanıcılar</a>
    <a href="<?= BASE ?>/admin/?p=stats" class="admin-sb-item"><i class="ti ti-chart-bar"></i> Genel İstatistik</a>
  </div>
  <div class="admin-sb-foot">
    <a href="<?= BASE ?>/admin/?p=logout" class="admin-sb-item" style="color:rgba(255,100,100,.7);">
      <i class="ti ti-logout"></i> Çıkış
    </a>
  </div>
</nav>

<!-- Admin Main -->
<div class="admin-main">
  <div class="admin-topbar">
    <div style="font-size:.88rem;font-weight:600;">Mağaza Yönetimi</div>
    <div style="margin-left:auto;display:flex;gap:.5rem;">
      <button onclick="openModal('addStoreModal')" class="btn btn-primary btn-sm">
        <i class="ti ti-plus"></i> Yeni Mağaza
      </button>
    </div>
  </div>

  <div class="admin-content">
    <!-- Genel İstatistikler -->
    <div class="stat-grid" style="margin-bottom:1.5rem;">
      <div class="stat-card">
        <div class="stat-top">
          <div><div class="stat-val"><?= $total_stores ?></div><div class="stat-label">Toplam Mağaza</div></div>
          <div class="stat-icon" style="background:var(--blue-dim);color:var(--blue);"><i class="ti ti-building-store"></i></div>
        </div>
        <div class="stat-sub"><?= count(array_filter($stores,fn($s)=>$s['is_active'])) ?> aktif</div>
      </div>
      <div class="stat-card">
        <div class="stat-top">
          <div><div class="stat-val" style="color:var(--store-color);"><?= $total_active ?></div><div class="stat-label">Aktif Servis</div></div>
          <div class="stat-icon" style="background:var(--blue-dim);color:var(--blue);"><i class="ti ti-tool"></i></div>
        </div>
        <div class="stat-sub">Tüm mağazalar</div>
      </div>
      <div class="stat-card">
        <div class="stat-top">
          <div><div class="stat-val" style="color:var(--green);"><?= number_format((float)$total_rev,0,'.','.') ?> ₺</div><div class="stat-label">Bu Ay Gelir</div></div>
          <div class="stat-icon" style="background:var(--green-dim);color:var(--green);"><i class="ti ti-chart-line"></i></div>
        </div>
        <div class="stat-sub">Tüm mağazalar toplamı</div>
      </div>
      <div class="stat-card">
        <div class="stat-top">
          <div><div class="stat-val"><?= $total_users ?></div><div class="stat-label">Toplam Kullanıcı</div></div>
          <div class="stat-icon" style="background:var(--bg);color:var(--t3);"><i class="ti ti-users"></i></div>
        </div>
        <div class="stat-sub">Teknisyen, yönetici, kasiyer</div>
      </div>
    </div>

    <!-- Mağaza Kartları -->
    <?php if(!$stores): ?>
    <div class="card" style="text-align:center;padding:4rem;">
      <i class="ti ti-building-store" style="font-size:3rem;color:var(--t4);display:block;margin-bottom:1rem;"></i>
      <div style="font-size:.95rem;font-weight:500;color:var(--t2);margin-bottom:.5rem;">Henüz mağaza eklenmedi</div>
      <div style="font-size:.8rem;color:var(--t3);margin-bottom:1.5rem;">İlk mağazanı ekleyerek başla</div>
      <button onclick="openModal('addStoreModal')" class="btn btn-primary"><i class="ti ti-plus"></i> Mağaza Ekle</button>
    </div>
    <?php else: ?>
    <div class="store-grid">
    <?php foreach($stores as $s): ?>
    <div class="store-card">
      <div style="display:flex;align-items:flex-start;gap:.85rem;margin-bottom:1rem;">
        <div style="width:42px;height:42px;border-radius:11px;background:<?= h($s['color']) ?>;display:flex;align-items:center;justify-content:center;font-size:1.1rem;font-weight:800;color:#fff;flex-shrink:0;">
          <?= mb_strtoupper(mb_substr($s['name'],0,1,'UTF-8'),'UTF-8') ?>
        </div>
        <div style="flex:1;min-width:0;">
          <div style="font-size:.92rem;font-weight:700;"><?= h($s['name']) ?></div>
          <div style="font-size:.72rem;color:var(--t3);font-family:var(--fm);">domain.com/<?= h($s['slug']) ?>/</div>
          <?php if($s['city']): ?><div style="font-size:.72rem;color:var(--t3);"><?= h($s['city']) ?></div><?php endif; ?>
        </div>
        <span class="badge <?= $s['is_active']?'badge-green':'badge-gray' ?>"><?= $s['is_active']?'Aktif':'Pasif' ?></span>
      </div>

      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:.5rem;margin-bottom:1rem;">
        <div style="text-align:center;padding:.5rem;background:var(--bg);border-radius:8px;">
          <div style="font-size:1.1rem;font-weight:700;color:var(--store-color);"><?= (int)$s['active_orders'] ?></div>
          <div style="font-size:.62rem;color:var(--t3);">Aktif Servis</div>
        </div>
        <div style="text-align:center;padding:.5rem;background:var(--bg);border-radius:8px;">
          <div style="font-size:1.1rem;font-weight:700;color:var(--green);"><?= number_format((float)$s['month_rev'],0,'.','.') ?> ₺</div>
          <div style="font-size:.62rem;color:var(--t3);">Bu Ay</div>
        </div>
        <div style="text-align:center;padding:.5rem;background:var(--bg);border-radius:8px;">
          <div style="font-size:1.1rem;font-weight:700;"><?= (int)$s['user_count'] ?></div>
          <div style="font-size:.62rem;color:var(--t3);">Kullanıcı</div>
        </div>
      </div>

      <div style="display:flex;gap:.4rem;flex-wrap:wrap;">
        <button onclick="enterStore('<?= h($s['slug']) ?>')" class="btn btn-primary btn-sm" style="flex:1;justify-content:center;">
          <i class="ti ti-login"></i> Panele Gir
        </button>
        <a href="<?= BASE ?>/<?= h($s['slug']) ?>/dashboard" target="_blank" class="btn btn-outline btn-sm" title="Yeni sekmede aç">
          <i class="ti ti-external-link"></i>
        </a>
        <button class="btn btn-outline btn-sm"
          data-store='<?= htmlspecialchars(json_encode($s, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>'
          onclick="editStore(JSON.parse(this.dataset.store))">
          <i class="ti ti-settings"></i>
        </button>
      </div>
    </div>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>

  </div>
</div>
</div>

<!-- Yeni Mağaza Modalı -->
<div class="modal" id="addStoreModal">
  <div class="modal-box">
    <div class="modal-head">
      <div class="modal-title">Yeni Mağaza Ekle</div>
      <button class="drawer-close" onclick="closeModal('addStoreModal')"><i class="ti ti-x"></i></button>
    </div>
    <div class="modal-body">
      <div style="display:flex;flex-direction:column;gap:.85rem;">
        <div class="fg"><label>Mağaza Adı *</label><input type="text" id="sName" placeholder="NEXUS Ankara"></div>
        <div class="fg">
          <label>URL Slug * <span style="font-weight:400;color:var(--t3);">(domain.com/<strong>slug</strong>/)</span></label>
          <input type="text" id="sSlug" placeholder="ankara" style="font-family:var(--fm);" oninput="this.value=this.value.toLowerCase().replace(/[^a-z0-9_-]/g,'')">
        </div>
        <div class="col2">
          <div class="fg"><label>Şehir</label><input type="text" id="sCity" placeholder="Ankara"></div>
          <div class="fg"><label>Telefon</label><input type="text" id="sPhone" style="font-family:var(--fm);"></div>
        </div>
        <div class="fg">
          <label>Tema Rengi</label>
          <div style="display:flex;align-items:center;gap:.75rem;">
            <input type="color" id="sColor" value="#0071e3" style="width:48px;height:36px;padding:.1rem;border-radius:8px;border:1px solid var(--border2);cursor:pointer;">
            <div style="display:flex;gap:.4rem;flex-wrap:wrap;">
              <?php foreach(['#0071e3','#1e8a3c','#c45e00','#d93025','#6366f1','#0891b2','#1d1d1f'] as $clr): ?>
              <div onclick="document.getElementById('sColor').value='<?= $clr ?>'" style="width:24px;height:24px;border-radius:50%;background:<?= $clr ?>;cursor:pointer;border:2px solid transparent;transition:border-color .12s;" onmouseover="this.style.borderColor='var(--t)'" onmouseout="this.style.borderColor='transparent'"></div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>
    </div>
    <div class="modal-foot">
      <button onclick="addStore()" class="btn btn-primary" style="flex:1;justify-content:center;padding:.8rem;" id="addStoreBtn">
        <i class="ti ti-plus"></i> Mağazayı Oluştur
      </button>
      <button onclick="closeModal('addStoreModal')" class="btn btn-outline">İptal</button>
    </div>
  </div>
</div>

<!-- Mağaza Başarı Modalı -->
<div class="modal" id="storeSuccessModal">
  <div class="modal-box">
    <div class="modal-head">
      <div class="modal-title">✅ Mağaza Oluşturuldu!</div>
    </div>
    <div class="modal-body">
      <div style="background:var(--green-dim);border:1px solid rgba(30,138,60,.2);border-radius:10px;padding:1rem;margin-bottom:1rem;">
        <div style="font-size:.82rem;font-weight:600;color:var(--green);margin-bottom:.5rem;">Giriş Bilgileri</div>
        <div style="font-size:.78rem;color:var(--t2);line-height:1.8;">
          URL: <strong id="ss_url" style="font-family:var(--fm);"></strong><br>
          Kullanıcı: <strong id="ss_user" style="font-family:var(--fm);"></strong><br>
          Şifre: <strong id="ss_pass" style="font-family:var(--fm);">nexus2025</strong>
        </div>
      </div>
      <div style="font-size:.75rem;color:var(--orange);background:var(--orange-dim);border-radius:8px;padding:.65rem .85rem;">
        ⚠ Şifreyi ilk girişte değiştirmeyi unutmayın.
      </div>
    </div>
    <div class="modal-foot">
      <button onclick="enterStore(document.getElementById('ss_slug').value)" class="btn btn-primary" style="flex:1;justify-content:center;">Panele Git</button>
      <button onclick="closeModal('storeSuccessModal');location.reload()" class="btn btn-outline">Kapat</button>
    </div>
    <input type="hidden" id="ss_slug">
  </div>
</div>

<!-- Mağaza Düzenle Modalı -->
<div class="modal" id="editStoreModal">
  <div class="modal-box">
    <div class="modal-head">
      <div class="modal-title">Mağaza Düzenle</div>
      <button class="drawer-close" onclick="closeModal('editStoreModal')"><i class="ti ti-x"></i></button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="eId">
      <div style="display:flex;flex-direction:column;gap:.85rem;">
        <div class="fg"><label>Mağaza Adı</label><input type="text" id="eName"></div>
        <div class="col2">
          <div class="fg"><label>Şehir</label><input type="text" id="eCity"></div>
          <div class="fg"><label>Telefon</label><input type="text" id="ePhone"></div>
        </div>
        <div class="fg">
          <label>Tema Rengi</label>
          <input type="color" id="eColor" style="width:48px;height:36px;padding:.1rem;border-radius:8px;border:1px solid var(--border2);cursor:pointer;">
        </div>
        <div class="fg">
          <label>Durum</label>
          <select id="eActive">
            <option value="1">Aktif</option>
            <option value="0">Pasif</option>
          </select>
        </div>
      </div>
    </div>
    <div class="modal-foot">
      <button onclick="saveEditStore()" class="btn btn-primary" style="flex:1;justify-content:center;padding:.8rem;">Kaydet</button>
      <button onclick="closeModal('editStoreModal')" class="btn btn-outline">İptal</button>
    </div>
  </div>
</div>

<script src="<?= BASE ?>/assets/js/panel.js?v=<?= APP_VERSION ?>"></script>
<script>
async function adminAjax(data){
  const fd=new FormData();for(const[k,v]of Object.entries(data))fd.append(k,v);
  const r=await fetch(window.location.pathname,{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
  return r.json();
}

async function addStore(){
  const name=document.getElementById('sName').value.trim();
  const slug=document.getElementById('sSlug').value.trim();
  if(!name||!slug){toast('Ad ve slug zorunludur','error');return;}
  const btn=document.getElementById('addStoreBtn');
  btn.disabled=true;btn.textContent='Oluşturuluyor...';
  const d=await adminAjax({action:'add_store',name,slug,city:document.getElementById('sCity').value,phone:document.getElementById('sPhone').value,color:document.getElementById('sColor').value});
  btn.disabled=false;btn.innerHTML='<i class="ti ti-plus"></i> Mağazayı Oluştur';
  if(d.ok){
    closeModal('addStoreModal');
    document.getElementById('ss_url').textContent='domain.com/'+d.slug+'/';
    document.getElementById('ss_user').textContent=d.username;
    document.getElementById('ss_slug').value=d.slug;
    openModal('storeSuccessModal');
  } else toast(d.error||'Hata','error');
}

function editStore(s){
  document.getElementById('eId').value=s.id;
  document.getElementById('eName').value=s.name;
  document.getElementById('eCity').value=s.city||'';
  document.getElementById('ePhone').value=s.phone||'';
  document.getElementById('eColor').value=s.color||'#0071e3';
  document.getElementById('eActive').value=s.is_active;
  openModal('editStoreModal');
}

async function saveEditStore(){
  const d=await adminAjax({action:'edit_store',id:document.getElementById('eId').value,name:document.getElementById('eName').value,city:document.getElementById('eCity').value,phone:document.getElementById('ePhone').value,color:document.getElementById('eColor').value,is_active:document.getElementById('eActive').value});
  if(d.ok){toast('Kaydedildi');closeModal('editStoreModal');setTimeout(()=>location.reload(),500);}
  else toast(d.error,'error');
}

async function enterStore(slug){
  const d=await adminAjax({action:'enter_store',slug});
  if(d.ok) location.href=d.url;
  else toast(d.error||'Hata','error');
}
</script>
</body>
</html>
