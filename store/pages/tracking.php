<?php
require_once __DIR__.'/../../core/db.php';
require_once __DIR__.'/../../core/auth.php';
require_store_login($storeId);

$pageTitle = 'Servis Takip';
$pdo = db();

// Tablo yoksa oluştur
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS nx_order_logs (
        id INT AUTO_INCREMENT PRIMARY KEY, store_id INT NOT NULL, order_id INT NOT NULL,
        log_type ENUM('islem','parca','not') DEFAULT 'islem',
        description TEXT, part_name VARCHAR(150) DEFAULT '', quantity INT DEFAULT 1,
        unit_price DECIMAL(10,2) DEFAULT 0, tech_name VARCHAR(100) DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_order(order_id), INDEX idx_store(store_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS service_fee DECIMAL(10,2) DEFAULT 0");
    $pdo->exec("ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS payment_method VARCHAR(50) DEFAULT NULL");
    $pdo->exec("ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS delivery_date TIMESTAMP NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS technician_name VARCHAR(100) DEFAULT ''");
    $pdo->exec("ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS delivery_notes TEXT");
    $pdo->exec("ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS warranty_days INT DEFAULT 30");
    $pdo->exec("ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS damage_data TEXT");
    $pdo->exec("ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS customer_consent TINYINT(1) DEFAULT 0");
} catch(Exception $e){}

// ── AJAX ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'] ?? '';

    if ($action === 'update_status') {
        $id=(int)($_POST['id']??0); $st=$_POST['status']??'';
        $allowed=['repair','ready','delivered','cancelled'];
        if(!$id||!in_array($st,$allowed)){echo json_encode(['ok'=>false,'error'=>'Geçersiz']);exit;}
        $row=$pdo->prepare("SELECT * FROM nx_work_orders WHERE id=? AND store_id=?");
        $row->execute([$id,$storeId]); $row=$row->fetch();
        if(!$row){echo json_encode(['ok'=>false,'error'=>'Bulunamadı']);exit;}
        $pdo->prepare("UPDATE nx_work_orders SET status=?,updated_at=NOW() WHERE id=? AND store_id=?")->execute([$st,$id,$storeId]);
        log_activity($storeId,'Durum güncellendi',($row['customer_name']??'').' → '.$st,'tracking',$id);
        echo json_encode(['ok'=>true,'need_payment'=>($st==='delivered'),'row'=>$row]); exit;
    }

    if ($action === 'search_parts') {
        $q='%'.trim($_POST['q']??'').'%';
        $r=$pdo->prepare("SELECT id,name,sell_price,stock,sku,brand FROM nx_parts WHERE store_id=? AND is_active=1 AND stock>0 AND (name LIKE ? OR sku LIKE ? OR brand LIKE ?) ORDER BY name LIMIT 10");
        $r->execute([$storeId,$q,$q,$q]);
        echo json_encode(['ok'=>true,'data'=>$r->fetchAll()]); exit;
    }

    if ($action === 'add_log') {
        $orderId  = (int)($_POST['order_id']??0);
        $logType  = $_POST['log_type']??'islem';
        $desc     = trim($_POST['description']??'');
        $partName = trim($_POST['part_name']??'');
        $partId   = (int)($_POST['part_id']??0);
        $qty      = max(1,(int)($_POST['quantity']??1));
        $price    = floatval($_POST['unit_price']??0);
        $techName = $_SESSION['user_name']??'';
        if(!$orderId||(!$desc&&!$partName)){echo json_encode(['ok'=>false,'error'=>'Açıklama zorunlu']);exit;}
        $check=$pdo->prepare("SELECT id FROM nx_work_orders WHERE id=? AND store_id=?");
        $check->execute([$orderId,$storeId]);
        if(!$check->fetch()){echo json_encode(['ok'=>false,'error'=>'Yetkisiz']);exit;}
        // Stoktan parça seçildiyse
        if ($partId && $logType==='parca') {
            $part=$pdo->prepare("SELECT name,sell_price,stock FROM nx_parts WHERE id=? AND store_id=? AND is_active=1");
            $part->execute([$partId,$storeId]); $part=$part->fetch();
            if (!$part) { echo json_encode(['ok'=>false,'error'=>'Parça bulunamadı']); exit; }
            if ($part['stock'] < $qty) { echo json_encode(['ok'=>false,'error'=>'Yetersiz stok (mevcut: '.$part['stock'].' adet)']); exit; }
            if (!$partName) $partName = $part['name'];
            if (!$price)    $price    = (float)$part['sell_price'];
            $pdo->prepare("UPDATE nx_parts SET stock=stock-? WHERE id=? AND store_id=?")->execute([$qty,$partId,$storeId]);
            log_activity($storeId,'Stoktan parça kullanıldı',$partName.' × '.$qty,'parts',$partId);
        }
        $pdo->prepare("INSERT INTO nx_order_logs (store_id,order_id,log_type,description,part_name,quantity,unit_price,tech_name) VALUES (?,?,?,?,?,?,?,?)")->execute([$storeId,$orderId,$logType,$desc,$partName,$qty,$price,$techName]);
        $logs=$pdo->prepare("SELECT * FROM nx_order_logs WHERE order_id=? AND store_id=? ORDER BY created_at ASC");
        $logs->execute([$orderId,$storeId]); $allLogs=$logs->fetchAll();
        $partTotal=array_sum(array_map(fn($l)=>$l['log_type']==='parca'?(float)$l['unit_price']*$l['quantity']:0,$allLogs));
        echo json_encode(['ok'=>true,'logs'=>$allLogs,'part_total'=>$partTotal]); exit;
    }

    if ($action === 'delete_log') {
        $id=(int)($_POST['id']??0);
        $pdo->prepare("DELETE FROM nx_order_logs WHERE id=? AND store_id=?")->execute([$id,$storeId]);
        echo json_encode(['ok'=>true]); exit;
    }

    if ($action === 'get_logs') {
        $orderId=(int)($_POST['order_id']??0);
        $logs=$pdo->prepare("SELECT * FROM nx_order_logs WHERE order_id=? AND store_id=? ORDER BY created_at ASC");
        $logs->execute([$orderId,$storeId]); $allLogs=$logs->fetchAll();
        $partTotal=array_sum(array_map(fn($l)=>$l['log_type']==='parca'?(float)$l['unit_price']*$l['quantity']:0,$allLogs));
        echo json_encode(['ok'=>true,'logs'=>$allLogs,'part_total'=>$partTotal]); exit;
    }

    if ($action === 'save_payment') {
        $id=(int)($_POST['id']??0);
        $amount=floatval($_POST['amount']??0);
        $method=trim($_POST['method']??'');
        $delNote=trim($_POST['delivery_notes']??'');
        $warranty=(int)($_POST['warranty_days']??30);
        $kdvRate=floatval($_POST['kdv_rate']??0);
        $kdvAmount=floatval($_POST['kdv_amount']??0);
        $row=$pdo->prepare("SELECT * FROM nx_work_orders WHERE id=? AND store_id=?");
        $row->execute([$id,$storeId]); $row=$row->fetch();
        if(!$row){echo json_encode(['ok'=>false,'error'=>'Bulunamadı']);exit;}
        $pdo->prepare("UPDATE nx_work_orders SET status='delivered',service_fee=?,payment_method=?,delivery_date=NOW(),delivery_notes=?,warranty_days=?,kdv_rate=?,kdv_amount=?,updated_at=NOW() WHERE id=? AND store_id=?")->execute([$amount,$method,$delNote,$warranty,$kdvRate,$kdvAmount,$id,$storeId]);
        if($amount>0&&$row['customer_id']){$pdo->prepare("UPDATE nx_customers SET total_spent=total_spent+? WHERE id=? AND store_id=?")->execute([$amount,$row['customer_id'],$storeId]);}
        log_activity($storeId,'Servis teslim edildi',($row['customer_name']??'').' ₺'.$amount,'tracking',$id);
        echo json_encode(['ok'=>true]); exit;
    }

    if ($action === 'assign_tech') {
        $id=(int)($_POST['id']??0); $techId=(int)($_POST['tech_id']??0); $name='';
        if($techId){$t=$pdo->prepare("SELECT name FROM nx_users WHERE id=? AND store_id=?");$t->execute([$techId,$storeId]);$t=$t->fetch();$name=$t['name']??'';}
        $pdo->prepare("UPDATE nx_work_orders SET technician_id=?,technician_name=?,updated_at=NOW() WHERE id=? AND store_id=?")->execute([$techId?:null,$name,$id,$storeId]);
        echo json_encode(['ok'=>true,'name'=>$name]); exit;
    }

    echo json_encode(['ok'=>false,'error'=>'Bilinmeyen']); exit;
}

// ── PDF / Tutanak ─────────────────────────────────────────
if (isset($_GET['pdf']) || isset($_GET['intake'])) {
    $id=(int)($_GET['pdf']??$_GET['intake']);
    $order=$pdo->prepare("SELECT * FROM nx_work_orders WHERE id=? AND store_id=?");
    $order->execute([$id,$storeId]); $order=$order->fetch();
    if(!$order){die('Kayıt bulunamadı');}
    $logs=$pdo->prepare("SELECT * FROM nx_order_logs WHERE order_id=? AND store_id=? ORDER BY created_at ASC");
    $logs->execute([$id,$storeId]); $logs=$logs->fetchAll();
    $storeName=$store['name'];
    $storePhone=store_setting($storeId,'firm_phone',$store['phone']??'');
    if(isset($_GET['intake'])){include __DIR__.'/../partials/intake_form.php';}
    else{include __DIR__.'/../partials/delivery_form.php';}
    exit;
}

// ── Veriler ───────────────────────────────────────────────
$allActive=$pdo->query("SELECT * FROM nx_work_orders WHERE store_id=$storeId AND status IN ('received','diagnosis','repair') ORDER BY created_at ASC")->fetchAll();
$allReady=$pdo->query("SELECT * FROM nx_work_orders WHERE store_id=$storeId AND status='ready' ORDER BY updated_at ASC")->fetchAll();
$allDelivered=$pdo->query("SELECT * FROM nx_work_orders WHERE store_id=$storeId AND status='delivered' ORDER BY delivery_date DESC LIMIT 30")->fetchAll();

$techs=$pdo->query("SELECT id,name,color FROM nx_users WHERE store_id=$storeId AND role='technician' AND is_active=1")->fetchAll();
$techMap=array_column($techs,null,'id');
$waTpls=$pdo->query("SELECT * FROM nx_wa_templates WHERE store_id=$storeId AND is_active=1 ORDER BY sort_order,id")->fetchAll();

$urlView=(int)($_GET['view']??0);

// İstatistikler
$todayDelivered=(int)$pdo->query("SELECT COUNT(*) FROM nx_work_orders WHERE store_id=$storeId AND status='delivered' AND DATE(delivery_date)=CURDATE()")->fetchColumn();
$todayRevenue=(float)$pdo->query("SELECT COALESCE(SUM(service_fee),0) FROM nx_work_orders WHERE store_id=$storeId AND status='delivered' AND DATE(delivery_date)=CURDATE()")->fetchColumn();
$monthRevenue=(float)$pdo->query("SELECT COALESCE(SUM(service_fee),0) FROM nx_work_orders WHERE store_id=$storeId AND status='delivered' AND MONTH(delivery_date)=MONTH(NOW()) AND YEAR(delivery_date)=YEAR(NOW())")->fetchColumn();

$stLbl=['received'=>'Teslim Alındı','diagnosis'=>'Teşhis','repair'=>'Onarımda','ready'=>'Hazır','delivered'=>'Teslim Edildi','cancelled'=>'İptal'];

include __DIR__.'/../layout/header.php';
?>

<style>
#toast{position:fixed;top:68px;right:20px;z-index:9999;padding:.65rem 1.1rem;border-radius:10px;font-size:.78rem;font-weight:500;display:none;box-shadow:0 4px 16px rgba(0,0,0,.1);}
#toast.success{background:var(--green);color:#fff;}
#toast.error{background:var(--red);color:#fff;}

/* Kanban */
.kb-board{display:grid;grid-template-columns:repeat(3,1fr);gap:1rem;align-items:start;}
.kb-col{background:var(--bg);border:1px solid var(--border);border-radius:14px;overflow:hidden;}
.kb-head{padding:.75rem 1rem;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid var(--border);}
.kb-head-left{display:flex;align-items:center;gap:.5rem;}
.kb-title{font-size:.82rem;font-weight:700;}
.kb-cnt{font-size:.65rem;font-weight:700;padding:.18rem .55rem;border-radius:100px;min-width:22px;text-align:center;}
.kb-body{padding:.65rem;display:flex;flex-direction:column;gap:.5rem;min-height:80px;max-height:calc(100vh - 280px);overflow-y:auto;}

/* Kart - Aktif */
.kb-card{background:var(--surface);border:1px solid var(--border);border-radius:11px;padding:.8rem .9rem;cursor:pointer;transition:all .18s;position:relative;}
.kb-card:hover{border-color:var(--border2);box-shadow:0 4px 14px rgba(0,0,0,.08);transform:translateY(-1px);}
.kb-card-name{font-size:.85rem;font-weight:700;color:var(--t);margin-bottom:.18rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.kb-card-device{font-size:.75rem;color:var(--t2);margin-bottom:.25rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.kb-card-code{font-size:.63rem;font-family:var(--fm);color:var(--t4);}
.kb-card-foot{display:flex;align-items:center;justify-content:space-between;margin-top:.55rem;padding-top:.45rem;border-top:1px solid var(--border);}
.kb-tech{display:flex;align-items:center;gap:.3rem;}
.kb-av{width:20px;height:20px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.58rem;font-weight:700;color:#fff;flex-shrink:0;}
.wait-badge{display:inline-flex;align-items:center;gap:.2rem;font-size:.62rem;font-weight:600;padding:.15rem .45rem;border-radius:6px;margin-top:.3rem;}

/* Kart - Teslime Hazır */
.kb-card-ready{border-left:3px solid var(--green);background:linear-gradient(135deg,var(--surface) 0%,rgba(34,197,94,.03) 100%);}
.kb-card-ready:hover{border-color:var(--green);box-shadow:0 4px 14px rgba(34,197,94,.12);}
.ready-pulse{width:8px;height:8px;border-radius:50%;background:var(--green);animation:pulse 2s infinite;flex-shrink:0;}
@keyframes pulse{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.6;transform:scale(1.3)}}

/* Kart - Teslim Edildi */
.kb-card-delivered{background:var(--bg);border-color:var(--border);opacity:.82;}
.kb-card-delivered:hover{opacity:1;box-shadow:0 2px 8px rgba(0,0,0,.05);}
.delivered-fee{font-size:.88rem;font-weight:800;color:var(--green);letter-spacing:-.02em;}
.delivered-method{font-size:.65rem;color:var(--t3);margin-top:.05rem;}

/* Detay Drawer */
.det-drawer{display:none;position:fixed;inset:0;z-index:400;}
.det-drawer.open{display:flex;}
.det-overlay{position:absolute;inset:0;background:rgba(0,0,0,.4);backdrop-filter:blur(4px);}
.det-panel{position:absolute;right:0;top:0;bottom:0;width:min(580px,100vw);background:var(--surface);border-left:1px solid var(--border2);display:flex;flex-direction:column;transform:translateX(100%);transition:transform .3s cubic-bezier(.22,1,.36,1);z-index:1;box-shadow:-12px 0 40px rgba(0,0,0,.15);}
.det-drawer.open .det-panel{transform:translateX(0);}
.det-head{display:flex;align-items:flex-start;justify-content:space-between;padding:1.1rem 1.4rem;border-bottom:1px solid var(--border);flex-shrink:0;}
.det-body{flex:1;overflow-y:auto;}
.det-foot{padding:.9rem 1.4rem;border-top:1px solid var(--border);display:flex;gap:.5rem;flex-shrink:0;flex-wrap:wrap;}
.det-sec{padding:1rem 1.4rem;border-bottom:1px solid var(--border);}
.det-sec-title{font-size:.62rem;font-weight:700;color:var(--t3);text-transform:uppercase;letter-spacing:.1em;margin-bottom:.7rem;}
.info-row{display:flex;align-items:flex-start;gap:.5rem;font-size:.8rem;padding:.28rem 0;}
.info-lbl{color:var(--t3);min-width:110px;flex-shrink:0;font-size:.75rem;}
.info-val{color:var(--t);font-weight:500;}

/* Log listesi */
.log-item{display:flex;align-items:flex-start;gap:.6rem;padding:.55rem 0;border-bottom:1px solid var(--border);}
.log-item:last-child{border-bottom:none;}
.log-ic{width:28px;height:28px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:.8rem;flex-shrink:0;}
.lt-islem{background:var(--blue-dim);}
.lt-parca{background:var(--green-dim);}
.lt-not{background:var(--orange-dim);}
.log-type-btn{border-radius:100px!important;font-size:.72rem!important;}

/* Ödeme Modalı */
.pay-modal{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);backdrop-filter:blur(6px);z-index:600;align-items:center;justify-content:center;padding:1rem;}
.pay-modal.open{display:flex;}
.pay-card{background:var(--surface);border:1px solid var(--border);border-radius:20px;overflow:hidden;max-width:480px;width:100%;}
.pay-method-btn{padding:.55rem .3rem;border-radius:10px;border:1.5px solid var(--border2);background:var(--bg);font-size:.68rem;font-weight:600;cursor:pointer;font-family:var(--f);text-align:center;transition:all .15s;}
.pay-method-btn.sel{border-color:var(--green);background:var(--green-dim);color:var(--green);}

/* İstatistik kartları */
.stat-bar{display:grid;grid-template-columns:repeat(3,1fr);gap:.75rem;margin-bottom:1.1rem;}
.stat-card{background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:.9rem 1.1rem;}
.stat-val{font-size:1.4rem;font-weight:800;letter-spacing:-.04em;line-height:1;}
.stat-lbl{font-size:.68rem;color:var(--t3);margin-top:.25rem;}
</style>

<div id="toast"></div>

<!-- İstatistik Barı -->
<div class="stat-bar">
  <div class="stat-card">
    <div class="stat-val"><?= count($allActive) ?></div>
    <div class="stat-lbl">🔧 Aktif Onarım</div>
  </div>
  <div class="stat-card">
    <div class="stat-val" style="color:var(--green);"><?= count($allReady) ?></div>
    <div class="stat-lbl">✅ Teslime Hazır</div>
  </div>
  <div class="stat-card" style="background:linear-gradient(135deg,var(--surface) 0%,rgba(34,197,94,.05) 100%);">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;">
      <div>
        <div class="stat-val" style="color:var(--green);">₺<?= number_format($todayRevenue,0,'.','.') ?></div>
        <div class="stat-lbl">💰 Bugün Gelir (<?= $todayDelivered ?> servis)</div>
      </div>
      <div style="text-align:right;">
        <div style="font-size:.75rem;font-weight:700;color:var(--t3);">₺<?= number_format($monthRevenue,0,'.','.') ?></div>
        <div style="font-size:.62rem;color:var(--t4);">Bu ay</div>
      </div>
    </div>
  </div>
</div>

<!-- Üst Bar -->
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.85rem;flex-wrap:wrap;gap:.65rem;">
  <div style="display:flex;align-items:center;gap:.65rem;">
    <div style="font-size:1rem;font-weight:700;">Servis Takip</div>
    <span style="font-size:.7rem;color:var(--t3);background:var(--bg);border:1px solid var(--border);border-radius:100px;padding:.12rem .6rem;"><?= count($allActive)+count($allReady) ?> aktif</span>
  </div>
  <a href="<?= BASE ?>/<?= h($slug) ?>/workorder" class="btn btn-primary btn-sm"><i class="ti ti-plus"></i> Yeni Servis Kaydı</a>
</div>

<!-- Kanban -->
<div class="kb-board">

<?php
// ── SÜTUN 1: Aktif Onarım ────────────────────────────────
?>
<div class="kb-col">
  <div class="kb-head" style="border-top:3px solid #f59e0b;">
    <div class="kb-head-left">
      <span style="font-size:1.1rem;">🔧</span>
      <span class="kb-title">Aktif Onarım</span>
    </div>
    <span class="kb-cnt" style="background:rgba(245,158,11,.1);color:#d97706;"><?= count($allActive) ?></span>
  </div>
  <div class="kb-body" id="colActive">
    <?php if(empty($allActive)): ?>
    <div style="text-align:center;padding:2rem .5rem;color:var(--t4);font-size:.78rem;">Aktif servis yok</div>
    <?php endif; ?>
    <?php foreach($allActive as $r):
      $waitDays=(int)floor((time()-strtotime($r['updated_at']))/86400);
      $urgent=$waitDays>=4;$warning=$waitDays>=2&&$waitDays<4;
      $tech=$r['technician_id']?($techMap[$r['technician_id']]??null):null;
      $techColor=$tech['color']??'#86868b';
    ?>
    <div class="kb-card <?= $urgent?'border-color:rgba(217,48,37,.35);':($warning?'border-color:rgba(245,158,11,.35);':'') ?>" data-id="<?= $r['id'] ?>" style="<?= $urgent?'border-color:rgba(217,48,37,.4);':($warning?'border-color:rgba(245,158,11,.35);':'') ?>">
      <div class="kb-card-name"><?= h($r['customer_name']) ?></div>
      <div class="kb-card-device"><?= h($r['device_model']) ?></div>
      <div class="kb-card-code"><?= h($r['tracking_code']) ?></div>
      <?php if($waitDays>0): ?>
      <div class="wait-badge" style="background:<?= $urgent?'rgba(217,48,37,.1)':($warning?'rgba(245,158,11,.1)':'transparent') ?>;color:<?= $urgent?'var(--red)':($warning?'var(--orange)':'var(--t4)') ?>;">
        <?= $urgent?'🔴':($warning?'🟡':'') ?> <?= $waitDays ?>g bekleniyor
      </div>
      <?php endif; ?>
      <div class="kb-card-foot">
        <div class="kb-tech">
          <?php if($tech): ?>
          <div class="kb-av" style="background:<?= h($techColor) ?>;"><?= mb_strtoupper(mb_substr($tech['name'],0,1,'UTF-8'),'UTF-8') ?></div>
          <span style="font-size:.68rem;color:var(--t2);max-width:65px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= h($tech['name']) ?></span>
          <?php else: ?>
          <div class="kb-av" style="background:var(--bg3,#e5e5ea);color:var(--t3);border:1.5px dashed var(--border2);">?</div>
          <span style="font-size:.62rem;color:var(--orange);">Atanmadı</span>
          <?php endif; ?>
        </div>
        <div style="display:flex;align-items:center;gap:.4rem;">
          <span style="font-size:.63rem;color:var(--t4);"><?= date('d.m',strtotime($r['created_at'])) ?></span>
          <button class="btn btn-sm btn-quick-ready" data-id="<?= $r['id'] ?>" style="padding:.2rem .5rem;font-size:.65rem;background:var(--green-dim);color:var(--green);border:none;border-radius:6px;" onclick="event.stopPropagation()">Hazır</button>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
    <button onclick="location.href='<?= BASE ?>/<?= h($slug) ?>/workorder'" class="btn btn-ghost btn-sm" style="width:100%;justify-content:center;border:1.5px dashed var(--border2);margin-top:.25rem;font-size:.72rem;color:var(--t4);" onmouseover="this.style.borderColor='var(--store-color)';this.style.color='var(--store-color)'" onmouseout="this.style.borderColor='var(--border2)';this.style.color='var(--t4)'">
      <i class="ti ti-plus"></i> Yeni Ekle
    </button>
  </div>
</div>

<?php
// ── SÜTUN 2: Teslime Hazır ───────────────────────────────
?>
<div class="kb-col">
  <div class="kb-head" style="border-top:3px solid var(--green);">
    <div class="kb-head-left">
      <div class="ready-pulse"></div>
      <span class="kb-title">Teslime Hazır</span>
    </div>
    <span class="kb-cnt" style="background:var(--green-dim);color:var(--green);"><?= count($allReady) ?></span>
  </div>
  <div class="kb-body">
    <?php if(empty($allReady)): ?>
    <div style="text-align:center;padding:2rem .5rem;color:var(--t4);font-size:.78rem;">Hazır bekleyen yok</div>
    <?php endif; ?>
    <?php foreach($allReady as $r):
      $waitDays=(int)floor((time()-strtotime($r['updated_at']))/86400);
      $tech=$r['technician_id']?($techMap[$r['technician_id']]??null):null;
      $phone=$r['customer_phone']??'';
    ?>
    <div class="kb-card kb-card-ready" data-id="<?= $r['id'] ?>">
      <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:.4rem;">
        <div style="min-width:0;flex:1;">
          <div class="kb-card-name"><?= h($r['customer_name']) ?></div>
          <div class="kb-card-device"><?= h($r['device_model']) ?></div>
          <div class="kb-card-code"><?= h($r['tracking_code']) ?></div>
        </div>
        <?php if($phone): ?>
        <button class="btn btn-sm btn-wa-ready" data-id="<?= $r['id'] ?>" style="background:#25d366;color:#fff;border:none;padding:.28rem .5rem;border-radius:8px;flex-shrink:0;font-size:.68rem;" onclick="event.stopPropagation()" title="WhatsApp Gönder">
          <i class="ti ti-brand-whatsapp"></i>
        </button>
        <?php endif; ?>
      </div>
      <?php if($waitDays>0): ?>
      <div class="wait-badge" style="background:rgba(34,197,94,.08);color:var(--green);">
        ⏳ <?= $waitDays ?> gündür bekliyor
      </div>
      <?php endif; ?>
      <div class="kb-card-foot">
        <div class="kb-tech">
          <?php if($tech): ?>
          <div class="kb-av" style="background:<?= h($tech['color']??'#86868b') ?>;"><?= mb_strtoupper(mb_substr($tech['name'],0,1,'UTF-8'),'UTF-8') ?></div>
          <span style="font-size:.68rem;color:var(--t2);"><?= h($tech['name']) ?></span>
          <?php endif; ?>
        </div>
        <button class="btn btn-sm btn-primary btn-pay" data-id="<?= $r['id'] ?>" style="font-size:.72rem;padding:.28rem .7rem;" onclick="event.stopPropagation()">
          <i class="ti ti-check"></i> Teslim Et
        </button>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<?php
// ── SÜTUN 3: Teslim Edildi ───────────────────────────────
?>
<div class="kb-col">
  <div class="kb-head" style="border-top:3px solid #8b5cf6;">
    <div class="kb-head-left">
      <span style="font-size:1.1rem;">✓</span>
      <span class="kb-title">Teslim Edildi</span>
      <span style="font-size:.65rem;color:var(--t4);">son 30</span>
    </div>
    <span class="kb-cnt" style="background:rgba(139,92,246,.1);color:#7c3aed;"><?= count($allDelivered) ?></span>
  </div>
  <div class="kb-body">
    <?php if(empty($allDelivered)): ?>
    <div style="text-align:center;padding:2rem .5rem;color:var(--t4);font-size:.78rem;">Henüz teslim yok</div>
    <?php endif; ?>
    <?php foreach($allDelivered as $r):
      $fee=(float)($r['service_fee']??0);
      $delDate=$r['delivery_date']?date('d.m.Y',strtotime($r['delivery_date'])):'';
    ?>
    <div class="kb-card kb-card-delivered" data-id="<?= $r['id'] ?>">
      <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:.5rem;">
        <div style="min-width:0;flex:1;">
          <div class="kb-card-name" style="color:var(--t2);"><?= h($r['customer_name']) ?></div>
          <div class="kb-card-device" style="color:var(--t3);"><?= h($r['device_model']) ?></div>
        </div>
        <?php if($fee>0): ?>
        <div style="text-align:right;flex-shrink:0;">
          <div class="delivered-fee">₺<?= number_format($fee,0,'.','.') ?></div>
          <?php if($r['payment_method']): ?>
          <div class="delivered-method"><?= h($r['payment_method']) ?></div>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </div>
      <div style="display:flex;align-items:center;justify-content:space-between;margin-top:.45rem;padding-top:.4rem;border-top:1px solid var(--border);">
        <span style="font-size:.63rem;color:var(--t4);font-family:var(--fm);"><?= $delDate ?></span>
        <div style="display:flex;gap:.3rem;">
          <a href="<?= BASE ?>/<?= h($slug) ?>/tracking?pdf=<?= $r['id'] ?>" target="_blank" onclick="event.stopPropagation()" class="btn btn-ghost btn-sm" style="font-size:.65rem;padding:.2rem .45rem;">
            <i class="ti ti-file-text"></i>
          </a>
          <?php if($r['warranty_days']??0): ?>
          <span style="font-size:.62rem;background:var(--blue-dim);color:var(--store-color);padding:.15rem .45rem;border-radius:5px;">🛡️ <?= $r['warranty_days'] ?>g</span>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

</div><!-- /kb-board -->

<!-- ── DETAY DRAWER ───────────────────────────────────── -->
<div class="det-drawer" id="detDrawer">
  <div class="det-overlay" id="detOverlay"></div>
  <div class="det-panel">
    <div class="det-head">
      <div style="min-width:0;flex:1;">
        <div id="dTitle" style="font-size:.92rem;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"></div>
        <div style="display:flex;align-items:center;gap:.5rem;margin-top:.3rem;flex-wrap:wrap;">
          <span id="dCode" style="font-size:.7rem;color:var(--t3);font-family:var(--fm);"></span>
          <span id="dStatus" class="badge"></span>
        </div>
      </div>
      <div style="display:flex;gap:.4rem;margin-left:.75rem;flex-shrink:0;">
        <a id="dPdfLink" href="#" target="_blank" class="btn btn-ghost btn-sm" style="display:none;font-size:.72rem;"><i class="ti ti-file-text"></i></a>
        <button id="btnDetClose" style="width:28px;height:28px;border-radius:8px;background:var(--bg);border:none;cursor:pointer;color:var(--t3);display:flex;align-items:center;justify-content:center;"><i class="ti ti-x"></i></button>
      </div>
    </div>
    <div class="det-body" id="dBody"></div>
    <div class="det-foot" id="dFoot"></div>
  </div>
</div>

<!-- ── ÖDEME MODALİ ───────────────────────────────────── -->
<div class="pay-modal" id="payModal">
  <div class="pay-card">
    <!-- Başlık -->
    <div style="padding:1.25rem 1.4rem;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:.75rem;">
      <div style="width:42px;height:42px;background:var(--green-dim);border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.2rem;flex-shrink:0;">✅</div>
      <div>
        <div style="font-size:.95rem;font-weight:700;">Servisi Teslim Et</div>
        <div id="paySubtitle" style="font-size:.73rem;color:var(--t3);margin-top:.15rem;"></div>
      </div>
      <button id="btnPayClose" style="margin-left:auto;width:28px;height:28px;border-radius:8px;background:var(--bg);border:none;cursor:pointer;color:var(--t3);display:flex;align-items:center;justify-content:center;"><i class="ti ti-x"></i></button>
    </div>

    <!-- Parça Özeti (varsa) -->
    <div id="payPartSummary" style="display:none;padding:.75rem 1.4rem;background:rgba(34,197,94,.05);border-bottom:1px solid rgba(34,197,94,.15);">
      <div style="font-size:.65rem;font-weight:600;color:var(--t3);text-transform:uppercase;letter-spacing:.07em;margin-bottom:.5rem;">Parça Özeti</div>
      <div id="payPartList" style="font-size:.78rem;color:var(--t2);margin-bottom:.5rem;"></div>
      <div style="display:flex;align-items:center;justify-content:space-between;padding-top:.4rem;border-top:1px solid rgba(34,197,94,.2);">
        <span style="font-size:.75rem;color:var(--t3);">Toplam Parça Tutarı</span>
        <span id="payPartTotal" style="font-size:.88rem;font-weight:700;color:var(--green);font-family:var(--fm);"></span>
      </div>
    </div>

    <div style="padding:1.25rem;display:flex;flex-direction:column;gap:.85rem;">
      <input type="hidden" id="payId">
      <input type="hidden" id="payPartTotalVal" value="0">
      <!-- Servis Ücreti -->
      <div>
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.4rem;">
          <div style="font-size:.65rem;font-weight:600;color:var(--t3);text-transform:uppercase;letter-spacing:.07em;">İşçilik / Servis Ücreti</div>
          <div id="payTotalHint" style="display:none;font-size:.65rem;color:var(--t3);">Parça: <span id="payTotalPartAmt" style="color:var(--green);font-weight:700;"></span></div>
        </div>
        <div style="display:flex;align-items:center;gap:.5rem;background:var(--bg);border:2px solid var(--border2);border-radius:12px;padding:.7rem 1rem;transition:border-color .15s;" id="amtWrap">
          <span style="font-size:1.1rem;font-weight:600;color:var(--t3);">₺</span>
          <input type="number" id="payAmount" placeholder="0.00" min="0" step="50"
            style="border:none;background:transparent;outline:none;font-size:1.5rem;font-weight:700;color:var(--t);width:100%;"
            onfocus="document.getElementById('amtWrap').style.borderColor='var(--green)'"
            onblur="document.getElementById('amtWrap').style.borderColor='var(--border2)'"
            oninput="updatePayTotal()">
        </div>
        <!-- Genel Toplam -->
        <div id="payGrandTotal" style="display:none;margin-top:.5rem;padding:.5rem .75rem;background:var(--green-dim);border-radius:9px;border:1px solid rgba(34,197,94,.2);display:flex;align-items:center;justify-content:space-between;">
          <span style="font-size:.75rem;color:var(--t2);">Genel Toplam (İşçilik + Parça)</span>
          <span id="payGrandTotalAmt" style="font-size:1rem;font-weight:800;color:var(--green);font-family:var(--fm);"></span>
        </div>
        <div style="display:flex;gap:.35rem;flex-wrap:wrap;margin-top:.5rem;">
          <?php foreach([250,500,750,1000,1500,2000,3000] as $a): ?>
          <button onclick="document.getElementById('payAmount').value=<?= $a ?>;updatePayTotal()" style="padding:.25rem .65rem;border-radius:7px;border:1px solid var(--border2);background:var(--bg);font-size:.72rem;font-family:var(--fm);cursor:pointer;transition:all .12s;" onmouseover="this.style.background='var(--blue-dim)'" onmouseout="this.style.background='var(--bg)'">₺<?= number_format($a,0,'.','.') ?></button>
          <?php endforeach; ?>
        </div>
      </div>
      <!-- Ödeme Yöntemi -->
      <div>
        <div style="font-size:.65rem;font-weight:600;color:var(--t3);text-transform:uppercase;letter-spacing:.07em;margin-bottom:.4rem;">Ödeme Yöntemi</div>
        <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:.4rem;" id="payMethods">
          <button class="pay-method-btn" data-m="Nakit">💵<br>Nakit</button>
          <button class="pay-method-btn" data-m="Kredi Kartı">💳<br>Kredi Kartı</button>
          <button class="pay-method-btn" data-m="Banka Kartı">🏦<br>Banka Kartı</button>
          <button class="pay-method-btn" data-m="Havale/EFT">📱<br>Havale</button>
        </div>
      </div>
      <!-- Garanti + KDV + Not -->
      <div class="col2" style="gap:.65rem;">
        <div class="fg">
          <label>Garanti Süresi</label>
          <select id="payWarranty" style="padding:.5rem .75rem;border:1px solid var(--border2);border-radius:8px;font-size:.8rem;background:var(--surface);color:var(--t);outline:none;width:100%;">
            <option value="0">Garanti Yok</option>
            <option value="7">7 Gün</option>
            <option value="14">14 Gün</option>
            <option value="30" selected>30 Gün</option>
            <option value="90">3 Ay</option>
            <option value="180">6 Ay</option>
            <option value="365">1 Yıl</option>
          </select>
        </div>
        <div class="fg">
          <label>Teslim Notu</label>
          <input type="text" id="payNote" placeholder="Opsiyonel not..." style="padding:.5rem .75rem;border:1px solid var(--border2);border-radius:8px;font-size:.8rem;background:var(--surface);color:var(--t);outline:none;width:100%;">
        </div>
      </div>
      <!-- KDV -->
      <div>
        <div style="font-size:.65rem;font-weight:600;color:var(--t3);text-transform:uppercase;letter-spacing:.07em;margin-bottom:.45rem;">KDV Oranı <span style="font-weight:400;color:var(--t4);">(fatura için)</span></div>
        <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:.35rem;" id="kdvBtns">
          <button class="pay-method-btn kdv-pay-btn on" data-kdv="0" style="font-size:.72rem;">KDV Yok</button>
          <button class="pay-method-btn kdv-pay-btn" data-kdv="20" style="font-size:.72rem;">%20</button>
        </div>
        <input type="hidden" id="payKdv" value="0">
        <!-- KDV hesaplanmış toplam -->
        <div id="kdvTotalRow" style="display:none;margin-top:.5rem;padding:.45rem .75rem;background:rgba(245,158,11,.07);border:1px solid rgba(245,158,11,.2);border-radius:8px;display:flex;justify-content:space-between;align-items:center;font-size:.78rem;">
          <span style="color:#d97706;">KDV Dahil Toplam</span>
          <span id="kdvTotalAmt" style="font-weight:800;color:#d97706;font-family:var(--fm);"></span>
        </div>
      </div>
    </div>
    <div style="padding:.9rem 1.4rem;border-top:1px solid var(--border);display:flex;gap:.5rem;">
      <button id="btnConfirmPay" class="btn btn-success" style="flex:1;justify-content:center;padding:.85rem;border-radius:100px;font-size:.88rem;">
        <i class="ti ti-check"></i> Teslim Et & Formu Aç
      </button>
      <button id="btnSkipPay" class="btn btn-outline" style="padding:.85rem 1rem;border-radius:100px;">Ücretsiz</button>
    </div>
  </div>
</div>

<script>
const SLUG_TR='<?= h($slug) ?>';
const BASE_TR='<?= BASE ?>';
const ALL_RECS=b64DecodeUTF8('<?= base64_encode(json_encode(array_merge($allActive,$allReady,$allDelivered),JSON_UNESCAPED_UNICODE)) ?>');
const WA_TPLS=b64DecodeUTF8('<?= base64_encode(json_encode($waTpls,JSON_UNESCAPED_UNICODE)) ?>');
const TECHS=b64DecodeUTF8('<?= base64_encode(json_encode($techs,JSON_UNESCAPED_UNICODE)) ?>');
const FIRM='<?= addslashes($store["name"]) ?>';
const ST_LBL={received:'Teslim Alındı',diagnosis:'Teşhis',repair:'Onarımda',ready:'Hazır',delivered:'Teslim Edildi',cancelled:'İptal'};
const ST_CLS={received:'s-received',diagnosis:'s-diagnosis',repair:'s-repair',ready:'s-ready',delivered:'s-delivered',cancelled:'s-cancelled'};

function toast(msg,type='success'){const t=document.getElementById('toast');t.textContent=msg;t.className=type;t.style.display='block';clearTimeout(t._t);t._t=setTimeout(()=>t.style.display='none',3200);}

async function trAjax(data){
  const fd=new FormData();for(const[k,v]of Object.entries(data))fd.append(k,v);
  const r=await fetch(`${BASE_TR}/${SLUG_TR}/tracking`,{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
  const txt=await r.text();try{return JSON.parse(txt);}catch(e){console.error(txt);return{ok:false,error:'Sunucu hatası'};}
}

// ── DOMContentLoaded ──────────────────────────────────────
document.addEventListener('DOMContentLoaded',function(){
  // Kart tıklama — detay drawer
  document.querySelectorAll('.kb-card[data-id]').forEach(card=>{
    card.addEventListener('click',()=>openDetail(parseInt(card.dataset.id)));
  });
  // Hazır butonu
  document.querySelectorAll('.btn-quick-ready').forEach(btn=>{
    btn.addEventListener('click',e=>{e.stopPropagation();quickReady(parseInt(btn.dataset.id));});
  });
  // WA butonu
  document.querySelectorAll('.btn-wa-ready').forEach(btn=>{
    btn.addEventListener('click',e=>{e.stopPropagation();openWAFor(parseInt(btn.dataset.id));});
  });
  // Teslim Et butonu
  document.querySelectorAll('.btn-pay').forEach(btn=>{
    btn.addEventListener('click',e=>{
      e.stopPropagation();
      const id=parseInt(btn.dataset.id);
      const row=ALL_RECS.find(r=>r.id==id);
      openPayModal(id,row||{});
    });
  });
  // Drawer kapat
  document.getElementById('detOverlay').addEventListener('click',closeDetail);
  document.getElementById('btnDetClose').addEventListener('click',closeDetail);
  // Ödeme modalı
  document.getElementById('btnPayClose').addEventListener('click',closePayModal);
  document.getElementById('btnConfirmPay').addEventListener('click',()=>confirmPayment(false));
  document.getElementById('btnSkipPay').addEventListener('click',()=>confirmPayment(true));
  // Ödeme yöntemi
  document.querySelectorAll('.pay-method-btn').forEach(btn=>{
    if(btn.classList.contains('kdv-pay-btn')) return;
    btn.addEventListener('click',()=>{
      _payMethod=btn.dataset.m;
      document.querySelectorAll('.pay-method-btn:not(.kdv-pay-btn)').forEach(b=>b.classList.remove('sel'));
      btn.classList.add('sel');
    });
  });
  // KDV butonları
  document.querySelectorAll('.kdv-pay-btn').forEach(btn=>{
    btn.addEventListener('click',()=>{
      document.querySelectorAll('.kdv-pay-btn').forEach(b=>b.classList.remove('on'));
      btn.classList.add('on');
      document.getElementById('payKdv').value=btn.dataset.kdv;
      updatePayTotal();
    });
  });
  // ESC
  document.addEventListener('keydown',e=>{
    if(e.key==='Escape'){closeDetail();closePayModal();}
  });
  // URL'de view varsa aç
  <?php if($urlView): ?>
  openDetail(<?= $urlView ?>);
  <?php endif; ?>
});

async function quickReady(id){
  const d=await trAjax({action:'update_status',id,status:'ready'});
  if(d.ok){toast('Teslime hazır işaretlendi ✓');setTimeout(()=>location.reload(),500);}
  else toast(d.error,'error');
}

// ── Detay Drawer ──────────────────────────────────────────
let _curRec=null,_logType='islem';

async function openDetail(id){
  const r=ALL_RECS.find(x=>x.id==id);if(!r)return;_curRec=r;
  const delivered=r.status==='delivered';
  document.getElementById('dTitle').textContent=r.customer_name+' — '+r.device_model;
  document.getElementById('dCode').textContent=r.tracking_code;
  const sc=document.getElementById('dStatus');
  sc.className='badge '+(ST_CLS[r.status]||'badge-gray');sc.textContent=ST_LBL[r.status]||r.status;
  const pl=document.getElementById('dPdfLink');
  if(delivered){pl.href=`${BASE_TR}/${SLUG_TR}/tracking?pdf=${r.id}`;pl.style.display='';}
  else pl.style.display='none';
  document.getElementById('dBody').innerHTML='<div style="text-align:center;padding:3rem;color:var(--t3);"><i class="ti ti-loader-2" style="font-size:1.5rem;animation:spin 1s linear infinite;"></i></div>';
  document.getElementById('detDrawer').classList.add('open');document.body.style.overflow='hidden';
  const ld=await trAjax({action:'get_logs',order_id:id});
  const logs=ld.logs||[];
  renderDetail(r,logs,delivered);
}

function renderDetail(r,logs,delivered){
  const accs=(r.accessories||'').split(',').map(a=>a.trim()).filter(Boolean);
  document.getElementById('dBody').innerHTML=`
    ${delivered?`<div style="background:linear-gradient(135deg,var(--green-dim),rgba(34,197,94,.05));border-bottom:1px solid rgba(34,197,94,.2);padding:1rem 1.4rem;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem;">
      <div>
        <div style="font-size:1.4rem;font-weight:800;color:var(--green);">${r.service_fee>0?'₺'+Number(r.service_fee).toLocaleString('tr-TR'):''}</div>
        <div style="font-size:.72rem;color:var(--t2);">${r.payment_method||''} ${r.warranty_days?'· 🛡️ '+r.warranty_days+' gün garanti':''}</div>
      </div>
      <div style="font-size:.75rem;color:var(--t3);">${r.delivery_date?new Date(r.delivery_date).toLocaleDateString('tr-TR',{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'}):''}</div>
    </div>`:''}

    <div class="det-sec">
      <div class="det-sec-title">Müşteri & Cihaz</div>
      <div class="info-row"><span class="info-lbl">Müşteri</span><span class="info-val">${r.customer_name}</span></div>
      ${r.customer_phone?`<div class="info-row"><span class="info-lbl">Telefon</span><span class="info-val" style="font-family:var(--fm);">${r.customer_phone}</span></div>`:''}
      <div class="info-row"><span class="info-lbl">Cihaz</span><span class="info-val"><strong>${r.device_model}</strong>${r.device_color?' · '+r.device_color:''}</span></div>
      ${r.device_imei?`<div class="info-row"><span class="info-lbl">IMEI</span><span class="info-val" style="font-family:var(--fm);font-size:.75rem;">${r.device_imei}</span></div>`:''}
      ${r.device_password?`<div class="info-row"><span class="info-lbl">Şifre</span><span class="info-val" style="font-family:var(--fm);">${r.device_password}</span></div>`:''}
      ${r.battery_level?`<div class="info-row"><span class="info-lbl">Batarya</span><span class="info-val">%${r.battery_level}</span></div>`:''}
    </div>

    ${r.complaint?`<div class="det-sec">
      <div class="det-sec-title">Müşteri Şikayeti</div>
      <div style="background:rgba(245,158,11,.07);border:1px solid rgba(245,158,11,.2);border-radius:9px;padding:.7rem .9rem;font-size:.8rem;line-height:1.65;color:var(--t2);">${r.complaint}</div>
    </div>`:''}

    ${accs.length?`<div class="det-sec">
      <div class="det-sec-title">Teslim Alınan Aksesuarlar</div>
      <div style="display:flex;flex-wrap:wrap;gap:.35rem;">${accs.map(a=>`<span style="background:var(--blue-dim);color:var(--store-color);border:1px solid rgba(0,113,227,.2);padding:.18rem .65rem;border-radius:100px;font-size:.72rem;">${a}</span>`).join('')}</div>
    </div>`:''}

    <div class="det-sec">
      <div class="det-sec-title">İşlem Geçmişi & Parçalar</div>
      <div id="logList">${renderLogs(logs)}</div>
      ${!delivered?`<div style="margin-top:.85rem;padding-top:.85rem;border-top:1px solid var(--border);">
        <div style="display:flex;gap:.35rem;margin-bottom:.5rem;">
          <button class="log-type-btn btn btn-sm btn-primary" id="lt-islem">🔧 İşlem</button>
          <button class="log-type-btn btn btn-sm btn-outline" id="lt-parca">📦 Parça</button>
          <button class="log-type-btn btn btn-sm btn-outline" id="lt-not">📝 Not</button>
        </div>
        <div id="logFormIslem">
          <textarea id="logDesc" placeholder="Yapılan işlem (örn: Ekran değiştirildi)..." style="width:100%;padding:.55rem .85rem;border:1px solid var(--border2);border-radius:9px;font-size:.8rem;font-family:var(--f);background:var(--surface);color:var(--t);outline:none;resize:vertical;min-height:65px;"></textarea>
        </div>
        <div id="logFormParca" style="display:none;">
          <input type="hidden" id="logPartId">
          <!-- Stok arama -->
          <div style="position:relative;margin-bottom:.4rem;" id="partSearchWrap">
            <div style="display:flex;align-items:center;gap:.35rem;background:var(--blue-dim);border:1px solid rgba(0,113,227,.2);border-radius:8px;padding:.45rem .7rem;">
              <i class="ti ti-search" style="font-size:12px;color:var(--store-color);"></i>
              <input type="text" id="partSearch" placeholder="Stoktan parça ara..." autocomplete="off"
                style="border:none;background:transparent;outline:none;font-size:.78rem;width:100%;color:var(--t);">
              <span style="font-size:.62rem;color:var(--store-color);font-weight:600;white-space:nowrap;">Stoktan Seç</span>
            </div>
            <div id="partResults" style="display:none;position:absolute;top:100%;left:0;right:0;background:var(--surface);border:1px solid var(--border2);border-radius:9px;box-shadow:0 6px 20px rgba(0,0,0,.1);z-index:100;overflow:hidden;max-height:200px;overflow-y:auto;margin-top:2px;"></div>
          </div>
          <!-- Seçili parça bilgisi -->
          <div id="partSelected" style="display:none;padding:.45rem .7rem;background:var(--green-dim);border:1px solid rgba(34,197,94,.2);border-radius:8px;font-size:.75rem;color:var(--green);margin-bottom:.4rem;display:flex;align-items:center;justify-content:space-between;">
            <span id="partSelectedName"></span>
            <button onclick="clearPartSel()" style="background:none;border:none;cursor:pointer;color:var(--green);font-size:.7rem;">✕ Temizle</button>
          </div>
          <!-- Manuel giriş veya düzenleme -->
          <div style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:.4rem;margin-bottom:.4rem;">
            <input type="text" id="logPart" placeholder="Parça adı (manuel)" style="padding:.5rem .7rem;border:1px solid var(--border2);border-radius:8px;font-size:.8rem;background:var(--surface);color:var(--t);outline:none;">
            <input type="number" id="logQty" value="1" min="1" placeholder="Adet" style="padding:.5rem .7rem;border:1px solid var(--border2);border-radius:8px;font-size:.8rem;font-family:var(--fm);background:var(--surface);color:var(--t);outline:none;">
            <input type="number" id="logPrice" placeholder="₺ Birim" min="0" step="10" style="padding:.5rem .7rem;border:1px solid var(--border2);border-radius:8px;font-size:.8rem;font-family:var(--fm);background:var(--surface);color:var(--t);outline:none;">
          </div>
          <input type="text" id="logPartDesc" placeholder="Açıklama (isteğe bağlı)" style="width:100%;padding:.5rem .7rem;border:1px solid var(--border2);border-radius:8px;font-size:.8rem;background:var(--surface);color:var(--t);outline:none;">
        </div>
        <button id="btnAddLog" class="btn btn-primary btn-sm" style="margin-top:.5rem;width:100%;justify-content:center;border-radius:8px;">
          <i class="ti ti-plus"></i> Ekle
        </button>
      </div>`:''}
    </div>

    ${!delivered?`<div class="det-sec">
      <div class="det-sec-title">Teknisyen</div>
      <div style="display:flex;gap:.5rem;">
        <select id="dTech" style="flex:1;padding:.5rem .75rem;border:1px solid var(--border2);border-radius:9px;font-size:.8rem;background:var(--surface);color:var(--t);outline:none;">
          <option value="0">— Atanmadı —</option>
          ${TECHS.map(t=>`<option value="${t.id}" ${t.id==r.technician_id?'selected':''}>${t.name}</option>`).join('')}
        </select>
        <button id="btnAssignTech" class="btn btn-outline btn-sm">Ata</button>
      </div>
    </div>`:''}

    ${r.intake_notes?`<div class="det-sec">
      <div class="det-sec-title">Teknisyen Giriş Notu</div>
      <div style="font-size:.8rem;color:var(--t2);line-height:1.6;">${r.intake_notes}</div>
    </div>`:''}
  `;

  // Footer
  document.getElementById('dFoot').innerHTML=delivered?
    `<a href="${BASE_TR}/${SLUG_TR}/tracking?pdf=${r.id}" target="_blank" class="btn btn-outline" style="flex:1;justify-content:center;"><i class="ti ti-file-text"></i> Teslim Formunu Görüntüle</a>
     ${r.customer_phone?`<button id="btnDetWA" class="btn btn-sm" style="background:#25d366;color:#fff;border:none;padding:.5rem .75rem;border-radius:100px;"><i class="ti ti-brand-whatsapp"></i></button>`:''}`
    :
    `<select id="dStatusSel" style="padding:.5rem .75rem;border:1px solid var(--border2);border-radius:100px;font-size:.78rem;background:var(--surface);color:var(--t);outline:none;font-family:var(--f);">
       <option value="repair" ${['received','diagnosis','repair'].includes(r.status)?'selected':''}>🔧 Aktif Onarım</option>
       <option value="ready" ${r.status==='ready'?'selected':''}>✅ Teslime Hazır</option>
       <option value="delivered">✓ Teslim Edildi</option>
       <option value="cancelled">❌ İptal</option>
     </select>
     <button id="btnUpdateStatus" class="btn btn-primary" style="flex:1;justify-content:center;">Güncelle</button>
     ${r.customer_phone?`<button id="btnDetWA" class="btn btn-sm" style="background:#25d366;color:#fff;border:none;padding:.5rem .75rem;border-radius:100px;"><i class="ti ti-brand-whatsapp"></i></button>`:''}`;

  // Bind events in drawer
  setTimeout(()=>{
    // Log tipi
    ['islem','parca','not'].forEach(lt=>{
      const btn=document.getElementById('lt-'+lt);
      if(btn) btn.addEventListener('click',()=>setLogType(lt));
    });
    // Log ekle
    const btnLog=document.getElementById('btnAddLog');
    if(btnLog) btnLog.addEventListener('click',()=>addLog(r.id));
    // Parça stok arama başlat
    initPartSearch();
    // Teknisyen ata
    const btnTech=document.getElementById('btnAssignTech');
    if(btnTech) btnTech.addEventListener('click',()=>assignTech(r.id));
    // Durum güncelle
    const btnSt=document.getElementById('btnUpdateStatus');
    if(btnSt) btnSt.addEventListener('click',()=>changeStatusFromDrawer(r.id));
    // WA
    const btnWA=document.getElementById('btnDetWA');
    if(btnWA) btnWA.addEventListener('click',()=>openWAFor(r.id));
  },50);
}

function renderLogs(logs){
  if(!logs.length) return '<div style="text-align:center;padding:.85rem;color:var(--t4);font-size:.78rem;">Henüz işlem girilmedi</div>';
  const icons={islem:'🔧',parca:'📦',not:'📝'};
  const cls={islem:'lt-islem',parca:'lt-parca',not:'lt-not'};
  let totalParts=0;
  const items=logs.map(l=>{
    if(l.log_type==='parca'&&l.unit_price>0) totalParts+=l.unit_price*(l.quantity||1);
    return `<div class="log-item" id="log-${l.id}">
      <div class="log-ic ${cls[l.log_type]||''}">${icons[l.log_type]||'📝'}</div>
      <div style="flex:1;min-width:0;">
        ${l.part_name?`<div style="font-size:.8rem;font-weight:600;color:var(--green);">${l.part_name} <span style="font-weight:400;color:var(--t3);">× ${l.quantity||1}${l.unit_price>0?' · ₺'+Number(l.unit_price).toLocaleString('tr-TR'):''}</span></div>`:''}
        ${l.description?`<div style="font-size:.78rem;color:var(--t2);line-height:1.5;">${l.description}</div>`:''}
        <div style="font-size:.64rem;color:var(--t4);margin-top:.2rem;">${l.tech_name||''} · ${new Date(l.created_at).toLocaleString('tr-TR',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'})}</div>
      </div>
      <button onclick="deleteLog(${l.id},${_curRec?.id})" style="width:22px;height:22px;border-radius:6px;background:none;border:none;cursor:pointer;color:var(--t4);" onmouseover="this.style.color='var(--red)'" onmouseout="this.style.color='var(--t4)'"><i class="ti ti-x" style="font-size:11px;"></i></button>
    </div>`;
  }).join('');
  return items+(totalParts>0?`<div style="text-align:right;padding:.5rem 0;font-size:.8rem;font-weight:700;color:var(--green);border-top:1px solid var(--border);margin-top:.3rem;">Toplam Parça: ₺${Number(totalParts).toLocaleString('tr-TR')}</div>`:'');
}

function setLogType(t){
  _logType=t;
  ['islem','parca','not'].forEach(lt=>{
    const b=document.getElementById('lt-'+lt);
    if(b){b.className='log-type-btn btn btn-sm '+(lt===t?'btn-primary':'btn-outline');}
  });
  document.getElementById('logFormIslem').style.display=t==='parca'?'none':'';
  document.getElementById('logFormParca').style.display=t==='parca'?'':'none';
}

async function addLog(orderId){
  let desc='',partName='',qty=1,price=0;
  if(_logType==='parca'){
    partName=document.getElementById('logPart')?.value.trim()||'';
    qty=parseInt(document.getElementById('logQty')?.value||1)||1;
    price=parseFloat(document.getElementById('logPrice')?.value||0);
    desc=document.getElementById('logPartDesc')?.value.trim()||'';
    if(!partName){toast('Parça adı zorunludur','error');return;}
  } else {
    desc=document.getElementById('logDesc')?.value.trim()||'';
    if(!desc){toast('Açıklama zorunludur','error');return;}
  }
  const d=await trAjax({action:'add_log',order_id:orderId,log_type:_logType,
    description:desc,part_name:partName,
    part_id:document.getElementById('logPartId')?.value||0,
    quantity:qty,unit_price:price});
  if(d.ok){
    document.getElementById('logList').innerHTML=renderLogs(d.logs);
    if(document.getElementById('logDesc'))document.getElementById('logDesc').value='';
    if(document.getElementById('logPart'))document.getElementById('logPart').value='';
    if(document.getElementById('logPartDesc'))document.getElementById('logPartDesc').value='';
    if(document.getElementById('logPrice'))document.getElementById('logPrice').value='';
    clearPartSel();
    toast('Eklendi ✓'+(d.part_total>0?' · Parça toplamı: ₺'+Number(d.part_total).toLocaleString('tr-TR'):''));
  } else toast(d.error,'error');
}

async function deleteLog(logId,orderId){
  if(!confirm('Bu kayıt silinsin mi?'))return;
  const d=await trAjax({action:'delete_log',id:logId});
  if(d.ok){
    const ld=await trAjax({action:'get_logs',order_id:orderId});
    document.getElementById('logList').innerHTML=renderLogs(ld.logs||[]);
    toast('Silindi');
  }
}

function closeDetail(){document.getElementById('detDrawer').classList.remove('open');document.body.style.overflow='';}

async function changeStatusFromDrawer(id){
  const st=document.getElementById('dStatusSel')?.value;
  if(!st)return;
  if(st==='delivered'){closeDetail();openPayModal(id,_curRec);return;}
  const d=await trAjax({action:'update_status',id,status:st});
  if(d.ok){toast('Güncellendi');closeDetail();setTimeout(()=>location.reload(),500);}
  else toast(d.error,'error');
}

async function assignTech(id){
  const ti=document.getElementById('dTech')?.value||0;
  const d=await trAjax({action:'assign_tech',id,tech_id:ti});
  if(d.ok){toast('Teknisyen atandı');setTimeout(()=>location.reload(),600);}
  else toast(d.error,'error');
}

// ── WA ────────────────────────────────────────────────────
function openWAFor(id){
  const r=ALL_RECS.find(x=>x.id==id);if(!r||!r.customer_phone)return;
  const tpl=WA_TPLS.find(t=>(t.name||'').includes('Hazır'))||WA_TPLS[0];
  const _em={':wave:':'\uD83D\uDC4B',':party:':'\uD83C\uDF89',':check:':'\u2705',':tool:':'\uD83D\uDD27'};
  const trackLink=`${BASE_TR}/track?c=${r.tracking_code}`;
  let msg=tpl?tpl.message.replace(/{musteri_adi}/g,r.customer_name).replace(/{cihaz}/g,r.device_model).replace(/{takip_kodu}/g,r.tracking_code).replace(/{takip_linki}/g,trackLink).replace(/{firma_adi}/g,FIRM).replace(/\{[^}]+\}/g,''):`Merhaba ${r.customer_name}, ${r.device_model} cihazınız hazır. Takip: ${trackLink} ${FIRM}`;
  Object.entries(_em).forEach(([k,v])=>msg=msg.replaceAll(k,v));
  let p=(r.customer_phone||'').replace(/\D/g,'');if(p.startsWith('0'))p='90'+p.slice(1);if(!p.startsWith('90'))p='90'+p;
  window.open('https://wa.me/'+p+'?text='+encodeURIComponent(msg),'_blank');
}

// ── Parça Stok Arama ──────────────────────────────────────
let _partTimer=null, _selPartId=0, _partMap={};

function initPartSearch(){
  const inp=document.getElementById('partSearch');
  if(!inp)return;
  inp.addEventListener('input',function(){
    clearTimeout(_partTimer);
    const res=document.getElementById('partResults');
    if(this.value.length<2){res.style.display='none';return;}
    _partTimer=setTimeout(async()=>{
      const d=await trAjax({action:'search_parts',q:this.value});
      if(!d.data?.length){res.style.display='none';return;}
      // Parçaları map'e kaydet
      d.data.forEach(p=>{_partMap[p.id]=p;});
      res.innerHTML=d.data.map(p=>`
        <div class="part-result-item" data-pid="${p.id}" style="display:flex;align-items:center;justify-content:space-between;padding:.55rem .85rem;cursor:pointer;border-bottom:1px solid var(--border);transition:background .1s;">
          <div>
            <div style="font-size:.8rem;font-weight:500;">${p.name||''}</div>
            <div style="font-size:.67rem;color:var(--t3);">${p.brand||''} ${p.sku?'· '+p.sku:''} · Stok: <strong style="color:${p.stock<=3?'var(--red)':'var(--green)'}">${p.stock}</strong></div>
          </div>
          <div style="text-align:right;flex-shrink:0;margin-left:.5rem;">
            <div style="font-size:.82rem;font-weight:700;color:var(--green);font-family:monospace;">₺${Number(p.sell_price).toLocaleString('tr-TR')}</div>
          </div>
        </div>`).join('');
      // event listener bağla
      res.querySelectorAll('.part-result-item').forEach(el=>{
        el.addEventListener('mouseenter',()=>el.style.background='var(--bg)');
        el.addEventListener('mouseleave',()=>el.style.background='');
        el.addEventListener('click',()=>{
          const p=_partMap[parseInt(el.dataset.pid)];
          if(p) selectPart(p.id,p.name,p.sell_price,p.stock);
        });
      });
      res.style.display='block';
    },250);
  });
  document.addEventListener('click',e=>{if(!e.target.closest('#partSearchWrap')){const r=document.getElementById('partResults');if(r)r.style.display='none';}});
}

function selectPart(id,name,price,stock){
  _selPartId=id;
  document.getElementById('logPartId').value=id;
  document.getElementById('logPart').value=name;
  document.getElementById('logPrice').value=price;
  document.getElementById('partSearch').value='';
  document.getElementById('partResults').style.display='none';
  const sel=document.getElementById('partSelected');
  sel.style.display='flex';
  document.getElementById('partSelectedName').textContent='✓ '+name+' · Stok: '+stock+' adet · ₺'+Number(price).toLocaleString('tr-TR');
}

function clearPartSel(){
  _selPartId=0;
  document.getElementById('logPartId').value=0;
  document.getElementById('partSelected').style.display='none';
  document.getElementById('partSelectedName').textContent='';
}

// ── Ödeme Toplam Hesaplama ────────────────────────────────
function updatePayTotal(){
  const svc=parseFloat(document.getElementById('payAmount')?.value||0);
  const parts=parseFloat(document.getElementById('payPartTotalVal')?.value||0);
  const subtotal=svc+parts;
  const kdv=parseFloat(document.getElementById('payKdv')?.value||0);
  const kdvAmt=Math.round(subtotal*kdv/100*100)/100;
  const grand=document.getElementById('payGrandTotal');
  const grandAmt=document.getElementById('payGrandTotalAmt');
  const kdvRow=document.getElementById('kdvTotalRow');
  const kdvAm=document.getElementById('kdvTotalAmt');
  if(parts>0&&grand&&grandAmt){
    grand.style.display='flex';
    grandAmt.textContent='₺'+subtotal.toLocaleString('tr-TR');
  }else if(grand){grand.style.display='none';}
  if(kdv>0&&kdvRow&&kdvAm){
    kdvRow.style.display='flex';
    kdvAm.textContent='₺'+(subtotal+kdvAmt).toLocaleString('tr-TR')+'  (KDV: ₺'+kdvAmt.toLocaleString('tr-TR')+')';
  }else if(kdvRow){kdvRow.style.display='none';}
}

// ── Ödeme Modalı ──────────────────────────────────────────
let _payMethod='Nakit';

async function openPayModal(id,row){
  _payMethod='Nakit';
  document.getElementById('payId').value=id;
  document.getElementById('paySubtitle').textContent=(row?.customer_name||'')+' — '+(row?.device_model||'');
  document.getElementById('payAmount').value='';
  document.getElementById('payNote').value='';
  document.getElementById('payWarranty').value='30';
  document.getElementById('payPartTotalVal').value='0';
  document.getElementById('payPartSummary').style.display='none';
  document.getElementById('payGrandTotal').style.display='none';
  document.getElementById('payTotalHint').style.display='none';
  document.getElementById('payKdv').value='0';
  document.getElementById('kdvTotalRow').style.display='none';
  document.querySelectorAll('.kdv-pay-btn').forEach(b=>b.classList.toggle('on',b.dataset.kdv==='0'));
  document.querySelectorAll('.pay-method-btn').forEach(b=>b.classList.remove('sel'));
  const def=document.querySelector('.pay-method-btn[data-m="Nakit"]');
  if(def) def.classList.add('sel');
  document.getElementById('payModal').classList.add('open');
  setTimeout(()=>document.getElementById('payAmount').focus(),100);

  // Parça toplamını getir
  const ld=await trAjax({action:'get_logs',order_id:id});
  const logs=ld.logs||[];
  const partTotal=parseFloat(ld.part_total||0);
  const parcalar=logs.filter(l=>l.log_type==='parca'&&l.unit_price>0);

  document.getElementById('payPartTotalVal').value=partTotal;
  if(partTotal>0){
    document.getElementById('payPartSummary').style.display='block';
    document.getElementById('payPartList').innerHTML=parcalar.map(l=>
      `<div style="display:flex;justify-content:space-between;padding:.2rem 0;">
        <span>📦 ${l.part_name||'Parça'} × ${l.quantity||1}</span>
        <span style="font-family:monospace;font-weight:600;">₺${(l.unit_price*(l.quantity||1)).toLocaleString('tr-TR')}</span>
       </div>`).join('');
    document.getElementById('payPartTotal').textContent='₺'+partTotal.toLocaleString('tr-TR');
    document.getElementById('payTotalHint').style.display='flex';
    document.getElementById('payTotalPartAmt').textContent='₺'+partTotal.toLocaleString('tr-TR');
    updatePayTotal();
  }
}

function closePayModal(){document.getElementById('payModal').classList.remove('open');}

async function confirmPayment(skip){
  const id=document.getElementById('payId').value;
  const svc=skip?0:parseFloat(document.getElementById('payAmount').value||0);
  const parts=parseFloat(document.getElementById('payPartTotalVal').value||0);
  const kdvRate=skip?0:parseFloat(document.getElementById('payKdv')?.value||0);
  const subtotal=svc+parts;
  const kdvAmt=Math.round(subtotal*kdvRate/100*100)/100;
  const amount=skip?0:(subtotal+kdvAmt);
  const method=skip?'':_payMethod;
  const warranty=document.getElementById('payWarranty').value;
  const note=document.getElementById('payNote').value;
  const btn=document.getElementById('btnConfirmPay');
  if(btn){btn.disabled=true;btn.innerHTML='<i class="ti ti-loader-2"></i> Kaydediliyor...';}
  const d=await trAjax({action:'save_payment',id,amount,method,delivery_notes:note,warranty_days:warranty,kdv_rate:kdvRate,kdv_amount:kdvAmt});
  if(btn){btn.disabled=false;btn.innerHTML='<i class="ti ti-check"></i> Teslim Et & Formu Aç';}
  if(d.ok){
    closePayModal();
    toast('Teslim edildi ✓'+(amount>0?' · ₺'+amount.toLocaleString('tr-TR')+(kdvRate>0?' (KDV%'+kdvRate+' dahil)':''):''));
    setTimeout(()=>{window.open(`${BASE_TR}/${SLUG_TR}/tracking?pdf=${id}`,'_blank');location.reload();},700);
  } else toast(d.error,'error');
}

async function quickReady(id){
  const d=await trAjax({action:'update_status',id,status:'ready'});
  if(d.ok){toast('Teslime hazır işaretlendi ✓');setTimeout(()=>location.reload(),500);}
  else toast(d.error,'error');
}

</script>

<?php include __DIR__.'/../layout/footer.php'; ?>
