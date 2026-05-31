<?php
require_once __DIR__.'/../../core/db.php';
require_once __DIR__.'/../../core/auth.php';
require_store_login($storeId);

if (!in_array($_SESSION['role'],['manager','superadmin'])) {
    header('Location: '.BASE."/$slug/dashboard"); exit;
}

$pageTitle = 'Mesaj Şablonları';
$pdo = db();

// SMS şablonları için kolon ekle
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS nx_sms_templates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        store_id INT NOT NULL,
        name VARCHAR(100) NOT NULL,
        message TEXT NOT NULL,
        category VARCHAR(50) DEFAULT 'genel',
        sort_order INT DEFAULT 0,
        is_active TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_store(store_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch(Exception $e){}

// ── AJAX ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'] ?? '';
    $type   = $_POST['type'] ?? 'wa'; // wa | sms
    $table  = $type==='sms' ? 'nx_sms_templates' : 'nx_wa_templates';

    if ($action === 'save') {
        $id       = (int)($_POST['id'] ?? 0);
        $name     = trim($_POST['name']     ?? '');
        $message  = trim($_POST['message']  ?? '');
        $category = trim($_POST['category'] ?? 'genel');
        $icon     = trim($_POST['icon']     ?? '💬');
        $order    = (int)($_POST['sort_order'] ?? 0);
        if (!$name || !$message) { echo json_encode(['ok'=>false,'error'=>'Ad ve mesaj zorunludur']); exit; }
        try {
            if ($id) {
                if ($type==='wa') {
                    $pdo->prepare("UPDATE nx_wa_templates SET name=?,message=?,category=?,icon=?,sort_order=? WHERE id=? AND store_id=?")->execute([$name,$message,$category,$icon,$order,$id,$storeId]);
                } else {
                    $pdo->prepare("UPDATE nx_sms_templates SET name=?,message=?,category=?,sort_order=? WHERE id=? AND store_id=?")->execute([$name,$message,$category,$order,$id,$storeId]);
                }
            } else {
                if ($type==='wa') {
                    $pdo->prepare("INSERT INTO nx_wa_templates (store_id,name,message,category,icon,sort_order) VALUES (?,?,?,?,?,?)")->execute([$storeId,$name,$message,$category,$icon,$order]);
                } else {
                    $pdo->prepare("INSERT INTO nx_sms_templates (store_id,name,message,category,sort_order) VALUES (?,?,?,?,?)")->execute([$storeId,$name,$message,$category,$order]);
                }
                $id=(int)$pdo->lastInsertId();
            }
            log_activity($storeId,'Şablon güncellendi',$name,'templates',$id);
            echo json_encode(['ok'=>true,'id'=>$id]);
        } catch(Exception $e) { echo json_encode(['ok'=>false,'error'=>$e->getMessage()]); }
        exit;
    }

    if ($action === 'toggle') {
        $id=(int)($_POST['id']??0); $on=(int)($_POST['active']??1);
        $pdo->prepare("UPDATE $table SET is_active=? WHERE id=? AND store_id=?")->execute([$on,$id,$storeId]);
        echo json_encode(['ok'=>true]); exit;
    }

    if ($action === 'delete') {
        $id=(int)($_POST['id']??0);
        $pdo->prepare("DELETE FROM $table WHERE id=? AND store_id=?")->execute([$id,$storeId]);
        echo json_encode(['ok'=>true]); exit;
    }

    if ($action === 'test_wa') {
        $phone = trim($_POST['phone'] ?? '');
        $msg   = trim($_POST['message'] ?? '');
        if (!$phone || !$msg) { echo json_encode(['ok'=>false,'error'=>'Telefon ve mesaj gerekli']); exit; }
        $p=preg_replace('/\D/','',$phone);
        if(str_starts_with($p,'0'))$p='90'.substr($p,1);
        if(!str_starts_with($p,'90'))$p='90'.$p;
        echo json_encode(['ok'=>true,'url'=>'https://wa.me/'.$p.'?text='.urlencode($msg)]); exit;
    }

    if ($action === 'test_sms') {
        $phone = trim($_POST['phone'] ?? '');
        $msg   = trim($_POST['message'] ?? '');
        if (!$phone || !$msg) { echo json_encode(['ok'=>false,'error'=>'Telefon ve mesaj gerekli']); exit; }
        require_once __DIR__.'/../../core/sms.php';
        $res = sms_send($storeId, $phone, $msg);
        echo json_encode($res); exit;
    }

    echo json_encode(['ok'=>false,'error'=>'Bilinmeyen']); exit;
}

// ── Veriler ───────────────────────────────────────────────
$waTpls  = $pdo->query("SELECT * FROM nx_wa_templates WHERE store_id=$storeId ORDER BY sort_order,id")->fetchAll();
$smsTpls = $pdo->query("SELECT * FROM nx_sms_templates WHERE store_id=$storeId ORDER BY sort_order,id")->fetchAll();

// Varsayılan değişkenler
$vars = [
    '{musteri_adi}' => 'Müşteri adı',
    '{cihaz}'       => 'Cihaz modeli',
    '{takip_kodu}'  => 'Takip kodu',
    '{takip_linki}' => 'Takip portalı linki',
    '{firma_adi}'   => 'Firma adı',
];

$categories = ['servis'=>'Servis','hazir'=>'Teslime Hazır','teslim'=>'Teslim','genel'=>'Genel','kampanya'=>'Kampanya'];

$waIcons = ['💬','📱','✅','🔧','📦','🎉','⚠️','📞','🛡️','🔔','💡','🚀'];

include __DIR__.'/../layout/header.php';
?>

<style>
#toast{position:fixed;top:68px;right:20px;z-index:9999;padding:.65rem 1.1rem;border-radius:10px;font-size:.78rem;font-weight:500;display:none;box-shadow:0 4px 16px rgba(0,0,0,.1);}
#toast.success{background:var(--green);color:#fff;}
#toast.error{background:var(--red);color:#fff;}

/* Tab */
.tab-bar{display:flex;gap:0;background:var(--bg);border:1px solid var(--border);border-radius:12px;padding:.3rem;margin-bottom:1.25rem;width:fit-content;}
.tab-btn{padding:.5rem 1.25rem;border-radius:9px;font-size:.82rem;font-weight:600;cursor:pointer;border:none;background:transparent;color:var(--t3);font-family:var(--f);transition:all .15s;}
.tab-btn.active{background:var(--surface);color:var(--t);box-shadow:0 1px 4px rgba(0,0,0,.1);}

/* Şablon kartları */
.tpl-grid{display:flex;flex-direction:column;gap:.65rem;}
.tpl-card{background:var(--surface);border:1px solid var(--border);border-radius:13px;overflow:hidden;transition:all .18s;}
.tpl-card:hover{border-color:var(--border2);box-shadow:0 3px 12px rgba(0,0,0,.07);}
.tpl-card.inactive{opacity:.55;}
.tpl-head{display:flex;align-items:center;gap:.75rem;padding:.85rem 1.1rem;border-bottom:1px solid var(--border);cursor:pointer;}
.tpl-icon{width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;flex-shrink:0;}
.tpl-name{font-size:.85rem;font-weight:700;flex:1;}
.tpl-cat{font-size:.65rem;font-weight:600;padding:.2rem .55rem;border-radius:100px;background:var(--blue-dim);color:var(--store-color);}
.tpl-body{padding:.85rem 1.1rem;background:var(--bg);}
.tpl-msg{font-size:.8rem;line-height:1.7;color:var(--t2);white-space:pre-wrap;font-family:inherit;}
.tpl-var{display:inline;background:rgba(0,113,227,.1);color:var(--store-color);border-radius:4px;padding:.05rem .25rem;font-size:.75rem;font-weight:500;}
.tpl-foot{display:flex;align-items:center;gap:.4rem;padding:.65rem 1.1rem;border-top:1px solid var(--border);flex-wrap:wrap;}

/* WA önizleme balonu */
.wa-bubble{background:#dcf8c6;border-radius:12px 12px 3px 12px;padding:.65rem .9rem;font-size:.8rem;line-height:1.65;color:#1a1a1a;max-width:340px;box-shadow:0 1px 2px rgba(0,0,0,.1);white-space:pre-wrap;word-break:break-word;}
.wa-preview-wrap{background:url("data:image/svg+xml,%3Csvg width='400' height='100' xmlns='http://www.w3.org/2000/svg'%3E%3Crect width='400' height='100' fill='%23e5ddd5'/%3E%3C/svg%3E");border-radius:12px;padding:1.25rem;border:1px solid var(--border);}

/* SMS önizleme */
.sms-bubble{background:var(--blue-dim);border:1px solid rgba(0,113,227,.2);border-radius:12px 12px 3px 12px;padding:.65rem .9rem;font-size:.78rem;line-height:1.65;color:var(--t);max-width:300px;white-space:pre-wrap;word-break:break-word;}

/* Karakter sayacı */
.char-counter{font-size:.68rem;color:var(--t3);}
.char-counter.warn{color:var(--orange);}
.char-counter.over{color:var(--red);font-weight:700;}

/* Değişken rozetleri */
.var-chips{display:flex;flex-wrap:wrap;gap:.35rem;margin-bottom:.65rem;}
.var-chip{font-size:.72rem;font-weight:500;padding:.25rem .65rem;border-radius:7px;background:var(--blue-dim);color:var(--store-color);border:1px solid rgba(0,113,227,.2);cursor:pointer;transition:all .12s;font-family:var(--fm);}
.var-chip:hover{background:var(--store-color);color:#fff;}

/* Drawer */
.side-drawer{display:none;position:fixed;inset:0;z-index:500;}
.side-drawer.open{display:flex;}
.side-overlay{position:absolute;inset:0;background:rgba(0,0,0,.45);backdrop-filter:blur(5px);}
.side-panel{position:absolute;right:0;top:0;bottom:0;width:min(560px,100vw);background:var(--surface);border-left:1px solid var(--border2);display:flex;flex-direction:column;transform:translateX(100%);transition:transform .3s cubic-bezier(.22,1,.36,1);z-index:1;box-shadow:-12px 0 40px rgba(0,0,0,.15);}
.side-drawer.open .side-panel{transform:translateX(0);}
.side-head{display:flex;align-items:center;justify-content:space-between;padding:1rem 1.4rem;border-bottom:1px solid var(--border);flex-shrink:0;}
.side-body{flex:1;overflow-y:auto;padding:1.25rem 1.4rem;}
.side-foot{padding:.85rem 1.4rem;border-top:1px solid var(--border);display:flex;gap:.5rem;flex-shrink:0;}

/* İkon seçici */
.icon-picker{display:flex;flex-wrap:wrap;gap:.35rem;}
.icon-opt{width:34px;height:34px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;cursor:pointer;background:var(--bg);border:1.5px solid var(--border);transition:all .12s;}
.icon-opt:hover{border-color:var(--border2);}
.icon-opt.on{border-color:var(--store-color);background:var(--blue-dim);}

/* Test modal */
.test-modal{display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);backdrop-filter:blur(5px);z-index:600;align-items:center;justify-content:center;padding:1rem;}
.test-modal.open{display:flex;}
</style>

<div id="toast"></div>

<!-- Başlık -->
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.1rem;flex-wrap:wrap;gap:.75rem;">
  <div>
    <div style="font-size:1rem;font-weight:700;">Mesaj Şablonları</div>
    <div style="font-size:.73rem;color:var(--t3);margin-top:.15rem;">WhatsApp ve SMS şablonlarını yönet</div>
  </div>
</div>

<!-- Tab -->
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1rem;flex-wrap:wrap;gap:.65rem;">
  <div class="tab-bar">
    <button class="tab-btn active" id="tabWA" data-tab="wa">
      <svg width="13" height="13" viewBox="0 0 24 24" fill="#25d366" style="vertical-align:-.15em;margin-right:.3rem;"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
      WhatsApp (<?= count($waTpls) ?>)
    </button>
    <button class="tab-btn" id="tabSMS" data-tab="sms">
      <i class="ti ti-message" style="margin-right:.3rem;"></i>
      SMS (<?= count($smsTpls) ?>)
    </button>
  </div>
  <div style="display:flex;gap:.4rem;">
    <button id="btnAddTpl" class="btn btn-primary btn-sm"><i class="ti ti-plus"></i> Yeni Şablon</button>
  </div>
</div>

<!-- Değişkenler Bilgi -->
<div style="display:flex;align-items:center;gap:.65rem;padding:.65rem .9rem;background:var(--blue-dim);border:1px solid rgba(0,113,227,.15);border-radius:10px;margin-bottom:1rem;flex-wrap:wrap;">
  <span style="font-size:.72rem;color:var(--t2);font-weight:500;">Kullanılabilir değişkenler:</span>
  <?php foreach($vars as $v=>$lbl): ?>
  <span style="font-size:.72rem;font-family:var(--fm);background:rgba(0,113,227,.12);color:var(--store-color);padding:.2rem .55rem;border-radius:6px;cursor:pointer;" onclick="navigator.clipboard.writeText('<?= $v ?>').then(()=>toast('Kopyalandı: <?= $v ?>'))">
    <?= $v ?> <span style="color:var(--t3);font-family:var(--f);">· <?= $lbl ?></span>
  </span>
  <?php endforeach; ?>
</div>

<!-- WA Şablonları -->
<div id="secWA">
  <?php if($waTpls): ?>
  <div class="tpl-grid">
  <?php foreach($waTpls as $t):
    $preview = str_replace(array_keys($vars),['Ahmet Yılmaz','iPhone 15 Pro','TT-2024-0042',h($store['name'])],$t['message']);
  ?>
  <div class="tpl-card <?= !$t['is_active']?'inactive':'' ?>" id="wa-card-<?= $t['id'] ?>">
    <div class="tpl-head">
      <div class="tpl-icon" style="background:rgba(37,211,102,.1);"><?= h($t['icon']??'💬') ?></div>
      <div style="flex:1;min-width:0;">
        <div class="tpl-name"><?= h($t['name']) ?></div>
        <div style="font-size:.68rem;color:var(--t3);margin-top:.1rem;"><?= mb_strlen($t['message']) ?> karakter · <?= h($categories[$t['category']]??$t['category']) ?></div>
      </div>
      <?php if(!$t['is_active']): ?>
      <span style="font-size:.62rem;background:var(--bg);border:1px solid var(--border);color:var(--t4);padding:.15rem .45rem;border-radius:100px;">Pasif</span>
      <?php endif; ?>
      <button class="btn btn-ghost btn-sm btn-expand" data-id="<?= $t['id'] ?>" style="padding:.3rem .45rem;color:var(--t3);" title="Önizle">
        <i class="ti ti-chevron-down"></i>
      </button>
    </div>

    <!-- Mesaj önizleme (gizli) -->
    <div class="tpl-body" id="wa-body-<?= $t['id'] ?>" style="display:none;">
      <div style="font-size:.68rem;font-weight:600;color:var(--t3);text-transform:uppercase;letter-spacing:.08em;margin-bottom:.65rem;">WA Önizleme</div>
      <div class="wa-preview-wrap">
        <div class="wa-bubble"><?= nl2br(h($preview)) ?></div>
      </div>
      <div style="font-size:.7rem;color:var(--t4);margin-top:.5rem;">* Değişkenler örnek verilerle dolduruldu</div>
    </div>

    <div class="tpl-foot">
      <button class="btn btn-outline btn-sm btn-edit-tpl" data-id="<?= $t['id'] ?>" data-type="wa">
        <i class="ti ti-edit"></i> Düzenle
      </button>
      <button class="btn btn-sm btn-test-wa" data-id="<?= $t['id'] ?>" style="background:#25d366;color:#fff;border:none;">
        <i class="ti ti-brand-whatsapp"></i> Test
      </button>
      <button class="btn btn-ghost btn-sm btn-toggle-tpl" data-id="<?= $t['id'] ?>" data-type="wa" data-active="<?= $t['is_active']?0:1 ?>" style="margin-left:auto;font-size:.72rem;color:var(--t3);">
        <i class="ti ti-<?= $t['is_active']?'eye-off':'eye' ?>"></i> <?= $t['is_active']?'Pasif Yap':'Aktif Yap' ?>
      </button>
      <button class="btn btn-ghost btn-sm btn-del-tpl" data-id="<?= $t['id'] ?>" data-type="wa" data-name="<?= h($t['name']) ?>" style="color:var(--red);padding:.3rem .5rem;">
        <i class="ti ti-trash"></i>
      </button>
    </div>
  </div>
  <?php endforeach; ?>
  </div>
  <?php else: ?>
  <div class="card" style="text-align:center;padding:4rem 2rem;">
    <div style="font-size:3rem;margin-bottom:1rem;">💬</div>
    <div style="font-size:.9rem;font-weight:500;color:var(--t2);margin-bottom:.5rem;">Henüz WA şablonu yok</div>
    <div style="font-size:.78rem;color:var(--t3);margin-bottom:1.25rem;">Müşterilere göndermek için hazır mesaj şablonları oluştur</div>
    <button id="btnAddWAEmpty" class="btn btn-primary"><i class="ti ti-plus"></i> Şablon Ekle</button>
  </div>
  <?php endif; ?>
</div>

<!-- SMS Şablonları -->
<div id="secSMS" style="display:none;">
  <!-- SMS Bilgi Kartı -->
  <div style="background:linear-gradient(135deg,rgba(0,113,227,.06),rgba(0,113,227,.02));border:1px solid rgba(0,113,227,.15);border-radius:12px;padding:1rem 1.25rem;margin-bottom:1rem;display:grid;grid-template-columns:1fr 1fr 1fr;gap:1rem;text-align:center;">
    <div>
      <div style="font-size:1.1rem;font-weight:800;color:var(--store-color);">160</div>
      <div style="font-size:.68rem;color:var(--t3);">İngilizce maks. karakter</div>
    </div>
    <div>
      <div style="font-size:1.1rem;font-weight:800;color:var(--orange);">155</div>
      <div style="font-size:.68rem;color:var(--t3);">Türkçe maks. karakter</div>
    </div>
    <div>
      <div style="font-size:1.1rem;font-weight:800;color:var(--green);" id="smsBalance">—</div>
      <div style="font-size:.68rem;color:var(--t3);">Kalan kredi <span style="cursor:pointer;color:var(--store-color);" id="btnCheckBal">↻</span></div>
    </div>
  </div>

  <?php if($smsTpls): ?>
  <div class="tpl-grid">
  <?php foreach($smsTpls as $t):
    $charCount = mb_strlen($t['message']);
    $segments = $charCount <= 155 ? 1 : ceil($charCount/149);
    $preview = str_replace(array_keys($vars),['Ahmet Yılmaz','iPhone 15 Pro','TT-2024-0042',h($store['name'])],$t['message']);
  ?>
  <div class="tpl-card <?= !$t['is_active']?'inactive':'' ?>">
    <div class="tpl-head">
      <div class="tpl-icon" style="background:var(--blue-dim);">📱</div>
      <div style="flex:1;min-width:0;">
        <div class="tpl-name"><?= h($t['name']) ?></div>
        <div style="font-size:.68rem;margin-top:.1rem;display:flex;align-items:center;gap:.4rem;">
          <span class="<?= $charCount>155?'char-counter over':'char-counter' ?>"><?= $charCount ?>/155 karakter</span>
          <span style="background:<?= $segments>1?'rgba(245,158,11,.1)':'var(--green-dim)' ?>;color:<?= $segments>1?'var(--orange)':'var(--green)' ?>;padding:.1rem .35rem;border-radius:5px;font-size:.6rem;font-weight:700;"><?= $segments ?> SMS</span>
          <span style="color:var(--t3);"><?= h($categories[$t['category']]??$t['category']) ?></span>
        </div>
      </div>
      <button class="btn btn-ghost btn-sm btn-expand-sms" data-id="<?= $t['id'] ?>" style="padding:.3rem .45rem;color:var(--t3);">
        <i class="ti ti-chevron-down"></i>
      </button>
    </div>

    <!-- SMS önizleme -->
    <div class="tpl-body" id="sms-body-<?= $t['id'] ?>" style="display:none;">
      <div style="font-size:.68rem;font-weight:600;color:var(--t3);text-transform:uppercase;letter-spacing:.08em;margin-bottom:.65rem;">SMS Önizleme</div>
      <div style="padding:1rem;background:var(--bg);border-radius:10px;border:1px solid var(--border);">
        <div class="sms-bubble"><?= nl2br(h($preview)) ?></div>
      </div>
      <div style="margin-top:.5rem;font-size:.7rem;color:var(--t4);">* <?= $charCount ?> karakter · <?= $segments ?> SMS kredisi · Türkçe mod</div>
    </div>

    <div class="tpl-foot">
      <button class="btn btn-outline btn-sm btn-edit-tpl" data-id="<?= $t['id'] ?>" data-type="sms">
        <i class="ti ti-edit"></i> Düzenle
      </button>
      <button class="btn btn-sm btn-test-sms" data-id="<?= $t['id'] ?>" style="background:var(--store-color);color:#fff;border:none;">
        <i class="ti ti-send"></i> Test SMS
      </button>
      <button class="btn btn-ghost btn-sm btn-toggle-tpl" data-id="<?= $t['id'] ?>" data-type="sms" data-active="<?= $t['is_active']?0:1 ?>" style="margin-left:auto;font-size:.72rem;color:var(--t3);">
        <i class="ti ti-<?= $t['is_active']?'eye-off':'eye' ?>"></i> <?= $t['is_active']?'Pasif Yap':'Aktif Yap' ?>
      </button>
      <button class="btn btn-ghost btn-sm btn-del-tpl" data-id="<?= $t['id'] ?>" data-type="sms" data-name="<?= h($t['name']) ?>" style="color:var(--red);padding:.3rem .5rem;">
        <i class="ti ti-trash"></i>
      </button>
    </div>
  </div>
  <?php endforeach; ?>
  </div>
  <?php else: ?>
  <div class="card" style="text-align:center;padding:4rem 2rem;">
    <div style="font-size:3rem;margin-bottom:1rem;">📱</div>
    <div style="font-size:.9rem;font-weight:500;color:var(--t2);margin-bottom:.5rem;">Henüz SMS şablonu yok</div>
    <div style="font-size:.78rem;color:var(--t3);margin-bottom:1.25rem;">SosyoMaks API ile otomatik gönderim için şablon oluştur</div>
    <button id="btnAddSMSEmpty" class="btn btn-primary"><i class="ti ti-plus"></i> Şablon Ekle</button>
  </div>
  <?php endif; ?>
</div>

<!-- ── FORM DRAWER ─────────────────────────────────────── -->
<div class="side-drawer" id="formDrawer">
  <div class="side-overlay" id="formOverlay"></div>
  <div class="side-panel">
    <div class="side-head">
      <span style="font-size:.9rem;font-weight:700;" id="formTitle">Yeni WA Şablonu</span>
      <button id="btnFormClose" style="width:28px;height:28px;border-radius:8px;background:var(--bg);border:none;cursor:pointer;color:var(--t3);display:flex;align-items:center;justify-content:center;"><i class="ti ti-x"></i></button>
    </div>
    <div class="side-body">
      <input type="hidden" id="fId">
      <input type="hidden" id="fType" value="wa">
      <div style="display:flex;flex-direction:column;gap:.85rem;">

        <!-- Ad + Kategori -->
        <div class="col2">
          <div class="fg"><label>Şablon Adı *</label><input type="text" id="fName" placeholder="Teslim Alındı Bildirimi"></div>
          <div class="fg">
            <label>Kategori</label>
            <select id="fCategory" style="width:100%;padding:.5rem .75rem;border:1px solid var(--border2);border-radius:9px;font-size:.82rem;background:var(--surface);color:var(--t);outline:none;">
              <?php foreach($categories as $k=>$v): ?>
              <option value="<?= $k ?>"><?= $v ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <!-- İkon (sadece WA) -->
        <div class="fg" id="iconRow">
          <label>İkon</label>
          <div class="icon-picker" id="iconPicker">
            <?php foreach($waIcons as $i=>$ic): ?>
            <div class="icon-opt <?= $i===0?'on':'' ?>" data-icon="<?= $ic ?>"><?= $ic ?></div>
            <?php endforeach; ?>
          </div>
          <input type="hidden" id="fIcon" value="💬">
        </div>

        <!-- Değişken hızlı ekle -->
        <div class="fg">
          <label>Değişken Ekle <span style="font-weight:400;color:var(--t3);font-size:.7rem;">tıkla → mesaja ekle</span></label>
          <div class="var-chips">
            <?php foreach($vars as $v=>$lbl): ?>
            <span class="var-chip" data-var="<?= $v ?>"><?= $v ?></span>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- Mesaj -->
        <div class="fg">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.4rem;">
            <label style="margin:0;">Mesaj *</label>
            <span id="charCount" class="char-counter">0 karakter</span>
          </div>
          <textarea id="fMessage" placeholder="Merhaba {musteri_adi}, {cihaz} cihazınız..." style="min-height:160px;resize:vertical;line-height:1.65;" oninput="updateCharCount()"></textarea>
        </div>

        <!-- Canlı Önizleme -->
        <div class="fg">
          <label>Canlı Önizleme</label>
          <div id="livePreview" style="padding:1rem;background:var(--bg);border-radius:10px;border:1px solid var(--border);min-height:60px;">
            <div id="livePreviewBubble" style="font-size:.8rem;color:var(--t3);">Mesaj yazmaya başla...</div>
          </div>
        </div>

        <!-- Sıralama -->
        <div class="fg"><label>Sıralama</label><input type="number" id="fOrder" value="0" min="0" style="font-family:var(--fm);"></div>

      </div>
    </div>
    <div class="side-foot">
      <button id="btnSaveTpl" class="btn btn-primary" style="flex:1;justify-content:center;padding:.8rem;">
        <i class="ti ti-device-floppy"></i> Kaydet
      </button>
      <button id="btnCancelForm" class="btn btn-outline" style="padding:.8rem 1rem;">İptal</button>
    </div>
  </div>
</div>

<!-- ── TEST MODAL ──────────────────────────────────────── -->
<div class="test-modal" id="testModal">
  <div style="background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:1.4rem;max-width:420px;width:100%;">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1rem;">
      <div style="font-size:.88rem;font-weight:700;" id="testModalTitle">Test Gönder</div>
      <button id="btnTestClose" style="width:26px;height:26px;border-radius:7px;background:var(--bg);border:none;cursor:pointer;color:var(--t3);display:flex;align-items:center;justify-content:center;"><i class="ti ti-x"></i></button>
    </div>
    <input type="hidden" id="testId">
    <input type="hidden" id="testType">
    <div class="fg" style="margin-bottom:.85rem;">
      <label>Test Telefon Numarası</label>
      <input type="text" id="testPhone" placeholder="05xx xxx xx xx" style="font-family:var(--fm);">
    </div>
    <div class="fg" style="margin-bottom:1rem;">
      <label>Mesaj Önizleme</label>
      <div id="testMsgPreview" style="background:var(--bg);border:1px solid var(--border);border-radius:8px;padding:.65rem .85rem;font-size:.78rem;line-height:1.65;color:var(--t2);white-space:pre-wrap;min-height:50px;"></div>
    </div>
    <div style="display:flex;gap:.5rem;">
      <button id="btnDoTest" class="btn btn-primary" style="flex:1;justify-content:center;">Gönder</button>
      <button id="btnTestCancel" class="btn btn-outline" style="padding:.65rem 1rem;">İptal</button>
    </div>
  </div>
</div>

<script>
const SLUG_TP='<?= h($slug) ?>';
const BASE_TP='<?= BASE ?>';
const WA_TPLS=b64DecodeUTF8('<?= base64_encode(json_encode(array_column($waTpls,null,"id"),JSON_UNESCAPED_UNICODE)) ?>');
const SMS_TPLS=b64DecodeUTF8('<?= base64_encode(json_encode(array_column($smsTpls,null,"id"),JSON_UNESCAPED_UNICODE)) ?>');
const SAMPLE_MAP={'{musteri_adi}':'Ahmet Yılmaz','{cihaz}':'iPhone 15 Pro','{takip_kodu}':'TT-2024-0042','{takip_linki}':'<?= BASE ?>/track?c=TT-2024-0042','{firma_adi}':'<?= addslashes($store["name"]) ?>'};

let _curTab='wa';
let _selIcon='💬';

function toast(msg,type='success'){const t=document.getElementById('toast');t.textContent=msg;t.className=type;t.style.display='block';clearTimeout(t._t);t._t=setTimeout(()=>t.style.display='none',3000);}

async function tpAjax(data){
  const fd=new FormData();for(const[k,v]of Object.entries(data))fd.append(k,v);
  const r=await fetch(`${BASE_TP}/${SLUG_TP}/wa_templates`,{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
  const txt=await r.text();try{return JSON.parse(txt);}catch(e){return{ok:false,error:'Sunucu hatası'};}
}

// Tab
function switchTab(tab){
  _curTab=tab;
  document.getElementById('secWA').style.display=tab==='wa'?'':'none';
  document.getElementById('secSMS').style.display=tab==='sms'?'':'none';
  document.getElementById('tabWA').classList.toggle('active',tab==='wa');
  document.getElementById('tabSMS').classList.toggle('active',tab==='sms');
  if(tab==='sms') checkSMSBalance();
}

// SMS bakiye
async function checkSMSBalance(){
  const el=document.getElementById('smsBalance');
  if(el) el.textContent='...';
  const d=await tpAjax({action:'check_bal',type:'sms'});
}

// Karakter sayacı
function updateCharCount(){
  const msg=document.getElementById('fMessage').value;
  const len=msg.length;
  const isWA=_curTab==='wa'||document.getElementById('fType').value==='wa';
  const max=isWA?4096:155;
  const el=document.getElementById('charCount');
  el.textContent=len+(isWA?' karakter':('/'+max+' karakter'));
  el.className='char-counter'+(len>max?' over':len>max*0.85?' warn':'');
  updateLivePreview(msg);
}

function updateLivePreview(msg){
  const el=document.getElementById('livePreviewBubble');
  if(!msg){el.textContent='Mesaj yazmaya başla...';el.style.color='var(--t3)';return;}
  let preview=msg;
  Object.entries(SAMPLE_MAP).forEach(([k,v])=>preview=preview.replaceAll(k,v));
  const isWA=document.getElementById('fType').value==='wa';
  if(isWA){
    el.innerHTML='';
    const bubble=document.createElement('div');
    bubble.className='wa-bubble';
    bubble.style.cssText='display:inline-block;';
    bubble.textContent=preview;
    el.appendChild(bubble);
  } else {
    el.innerHTML='';
    const bubble=document.createElement('div');
    bubble.className='sms-bubble';
    bubble.style.cssText='display:inline-block;';
    bubble.textContent=preview;
    el.appendChild(bubble);
  }
}

// Form Drawer
function openForm(id,type){
  type=type||_curTab;
  document.getElementById('fType').value=type;
  const isWA=type==='wa';
  const tpl=isWA?WA_TPLS[id]:SMS_TPLS[id];
  document.getElementById('formTitle').textContent=(id?'Şablonu Düzenle':'Yeni Şablon')+' ('+(isWA?'WhatsApp':'SMS')+')';
  document.getElementById('fId').value=id||0;
  document.getElementById('fName').value=tpl?.name||'';
  document.getElementById('fMessage').value=tpl?.message||'';
  document.getElementById('fCategory').value=tpl?.category||'genel';
  document.getElementById('fOrder').value=tpl?.sort_order||0;
  document.getElementById('iconRow').style.display=isWA?'':'none';
  if(isWA){
    _selIcon=tpl?.icon||'💬';
    document.getElementById('fIcon').value=_selIcon;
    document.querySelectorAll('.icon-opt').forEach(o=>o.classList.toggle('on',o.dataset.icon===_selIcon));
  }
  updateCharCount();
  document.getElementById('formDrawer').classList.add('open');
  document.body.style.overflow='hidden';
  setTimeout(()=>document.getElementById('fName').focus(),100);
}

function closeForm(){document.getElementById('formDrawer').classList.remove('open');document.body.style.overflow='';}

async function saveTpl(){
  const name=document.getElementById('fName').value.trim();
  const msg=document.getElementById('fMessage').value.trim();
  const type=document.getElementById('fType').value;
  if(!name||!msg){toast('Ad ve mesaj zorunludur','error');return;}
  const btn=document.getElementById('btnSaveTpl');
  btn.disabled=true;btn.style.opacity='.6';
  const d=await tpAjax({
    action:'save',type,
    id:document.getElementById('fId').value,
    name,message:msg,
    category:document.getElementById('fCategory').value,
    icon:document.getElementById('fIcon').value,
    sort_order:document.getElementById('fOrder').value,
  });
  btn.disabled=false;btn.style.opacity='1';
  if(d.ok){toast('Kaydedildi ✓');closeForm();setTimeout(()=>location.reload(),500);}
  else toast(d.error||'Hata','error');
}

async function toggleTpl(id,type,active){
  const d=await tpAjax({action:'toggle',id,type,active});
  if(d.ok){toast(active?'Aktif edildi':'Pasif yapıldı');setTimeout(()=>location.reload(),400);}
  else toast(d.error,'error');
}

async function delTpl(id,type,name){
  if(!confirm('"'+name+'" silinsin mi?'))return;
  const d=await tpAjax({action:'delete',id,type});
  if(d.ok){toast('Silindi');setTimeout(()=>location.reload(),400);}
  else toast(d.error,'error');
}

// Test Modal
let _testData={};
function openTestModal(id,type){
  const tpl=type==='wa'?WA_TPLS[id]:SMS_TPLS[id];
  if(!tpl)return;
  _testData={id,type,msg:tpl.message};
  document.getElementById('testModalTitle').textContent='Test '+(type==='wa'?'WhatsApp':'SMS')+' Gönder';
  document.getElementById('testId').value=id;
  document.getElementById('testType').value=type;
  document.getElementById('testPhone').value='';
  let preview=tpl.message;
  Object.entries(SAMPLE_MAP).forEach(([k,v])=>preview=preview.replaceAll(k,v));
  document.getElementById('testMsgPreview').textContent=preview;
  document.getElementById('testModal').classList.add('open');
}

function closeTestModal(){document.getElementById('testModal').classList.remove('open');}

async function doTest(){
  const phone=document.getElementById('testPhone').value.trim();
  const type=document.getElementById('testType').value;
  if(!phone){toast('Telefon girin','error');return;}
  const btn=document.getElementById('btnDoTest');
  btn.disabled=true;btn.textContent='Gönderiliyor...';
  if(type==='wa'){
    const d=await tpAjax({action:'test_wa',phone,message:_testData.msg});
    btn.disabled=false;btn.textContent='Gönder';
    if(d.ok){window.open(d.url,'_blank');closeTestModal();toast('WA sekmesi açıldı');}
    else toast(d.error,'error');
  } else {
    const d=await tpAjax({action:'test_sms',phone,message:_testData.msg,type:'sms'});
    btn.disabled=false;btn.textContent='Gönder';
    if(d.ok){closeTestModal();toast('Test SMS gönderildi ✓');}
    else toast(d.error||'SMS gönderilemedi','error');
  }
}

// DOMContentLoaded
document.addEventListener('DOMContentLoaded',function(){
  // Tab
  document.getElementById('tabWA').addEventListener('click',()=>switchTab('wa'));
  document.getElementById('tabSMS').addEventListener('click',()=>switchTab('sms'));

  // Yeni şablon
  document.getElementById('btnAddTpl').addEventListener('click',()=>openForm(0,_curTab));
  ['btnAddWAEmpty','btnAddSMSEmpty'].forEach(id=>{const el=document.getElementById(id);if(el)el.addEventListener('click',()=>openForm(0,id.includes('SMS')?'sms':'wa'));});

  // Form drawer
  document.getElementById('formOverlay').addEventListener('click',closeForm);
  document.getElementById('btnFormClose').addEventListener('click',closeForm);
  document.getElementById('btnCancelForm').addEventListener('click',closeForm);
  document.getElementById('btnSaveTpl').addEventListener('click',saveTpl);

  // İkon seçici
  document.querySelectorAll('.icon-opt').forEach(o=>{
    o.addEventListener('click',()=>{
      _selIcon=o.dataset.icon;
      document.getElementById('fIcon').value=_selIcon;
      document.querySelectorAll('.icon-opt').forEach(x=>x.classList.toggle('on',x===o));
    });
  });

  // Değişken chip tıklama
  document.querySelectorAll('.var-chip').forEach(chip=>{
    chip.addEventListener('click',()=>{
      const ta=document.getElementById('fMessage');
      const v=chip.dataset.var;
      const pos=ta.selectionStart;
      const txt=ta.value;
      ta.value=txt.substring(0,pos)+v+txt.substring(ta.selectionEnd);
      ta.selectionStart=ta.selectionEnd=pos+v.length;
      ta.focus();updateCharCount();
    });
  });

  // Düzenle butonları
  document.querySelectorAll('.btn-edit-tpl').forEach(btn=>{
    btn.addEventListener('click',()=>openForm(parseInt(btn.dataset.id),btn.dataset.type));
  });

  // Toggle
  document.querySelectorAll('.btn-toggle-tpl').forEach(btn=>{
    btn.addEventListener('click',()=>toggleTpl(parseInt(btn.dataset.id),btn.dataset.type,parseInt(btn.dataset.active)));
  });

  // Sil
  document.querySelectorAll('.btn-del-tpl').forEach(btn=>{
    btn.addEventListener('click',()=>delTpl(parseInt(btn.dataset.id),btn.dataset.type,btn.dataset.name));
  });

  // Önizleme expand — WA
  document.querySelectorAll('.btn-expand').forEach(btn=>{
    btn.addEventListener('click',()=>{
      const body=document.getElementById('wa-body-'+btn.dataset.id);
      if(!body)return;
      const open=body.style.display!=='none';
      body.style.display=open?'none':'';
      btn.querySelector('i').className='ti ti-chevron-'+(open?'down':'up');
    });
  });

  // Önizleme expand — SMS
  document.querySelectorAll('.btn-expand-sms').forEach(btn=>{
    btn.addEventListener('click',()=>{
      const body=document.getElementById('sms-body-'+btn.dataset.id);
      if(!body)return;
      const open=body.style.display!=='none';
      body.style.display=open?'none':'';
      btn.querySelector('i').className='ti ti-chevron-'+(open?'down':'up');
    });
  });

  // Test WA
  document.querySelectorAll('.btn-test-wa').forEach(btn=>{
    btn.addEventListener('click',()=>openTestModal(parseInt(btn.dataset.id),'wa'));
  });

  // Test SMS
  document.querySelectorAll('.btn-test-sms').forEach(btn=>{
    btn.addEventListener('click',()=>openTestModal(parseInt(btn.dataset.id),'sms'));
  });

  // Test modal
  document.getElementById('btnTestClose').addEventListener('click',closeTestModal);
  document.getElementById('btnTestCancel').addEventListener('click',closeTestModal);
  document.getElementById('btnDoTest').addEventListener('click',doTest);
  document.getElementById('testPhone').addEventListener('keydown',e=>{if(e.key==='Enter')doTest();});

  // SMS bakiye butonu
  const balBtn=document.getElementById('btnCheckBal');
  if(balBtn) balBtn.addEventListener('click',async()=>{
    const el=document.getElementById('smsBalance');
    el.textContent='...';
    const fd=new FormData();fd.append('action','sms_balance');
    const r=await fetch(`${BASE_TP}/${SLUG_TP}/settings`,{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
    const txt=await r.text();
    try{const js=JSON.parse(txt);el.textContent=js.balance||'—';}catch(e){el.textContent='—';}
  });

  // ESC
  document.addEventListener('keydown',e=>{if(e.key==='Escape'){closeForm();closeTestModal();}});
});
</script>

<?php include __DIR__.'/../layout/footer.php'; ?>
