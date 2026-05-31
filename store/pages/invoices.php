<?php
require_once __DIR__.'/../../core/db.php';
require_once __DIR__.'/../../core/auth.php';
require_store_login($storeId);

$pageTitle = 'Faturalar';
$pdo = db();

// Tablo oluştur
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS nx_invoices (
        id            INT AUTO_INCREMENT PRIMARY KEY,
        store_id      INT NOT NULL,
        invoice_no    VARCHAR(50) NOT NULL,
        order_id      INT DEFAULT NULL,
        customer_name VARCHAR(150) DEFAULT '',
        customer_phone VARCHAR(30) DEFAULT '',
        customer_tc   VARCHAR(20) DEFAULT '',
        customer_address TEXT,
        subtotal      DECIMAL(10,2) DEFAULT 0,
        kdv_rate      DECIMAL(5,2) DEFAULT 0,
        kdv_amount    DECIMAL(10,2) DEFAULT 0,
        total         DECIMAL(10,2) DEFAULT 0,
        payment_method VARCHAR(50) DEFAULT '',
        notes         TEXT,
        status        ENUM('draft','issued','paid','cancelled') DEFAULT 'issued',
        issued_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_store(store_id),
        INDEX idx_order(order_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS nx_invoice_items (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        invoice_id  INT NOT NULL,
        description VARCHAR(200) NOT NULL,
        quantity    INT DEFAULT 1,
        unit_price  DECIMAL(10,2) DEFAULT 0,
        total       DECIMAL(10,2) DEFAULT 0,
        INDEX idx_inv(invoice_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS kdv_rate DECIMAL(5,2) DEFAULT 0");
    $pdo->exec("ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS kdv_amount DECIMAL(10,2) DEFAULT 0");
} catch(Exception $e){}

// Fatura prefix
$prefix = store_setting($storeId,'invoice_prefix','FTR');

// ── AJAX ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'] ?? '';

    // Servisten fatura oluştur
    if ($action === 'create_from_order') {
        $orderId = (int)($_POST['order_id']??0);
        $kdvRate = floatval($_POST['kdv_rate']??0);
        $order=$pdo->prepare("SELECT * FROM nx_work_orders WHERE id=? AND store_id=?");
        $order->execute([$orderId,$storeId]); $order=$order->fetch();
        if(!$order){echo json_encode(['ok'=>false,'error'=>'Servis bulunamadı']);exit;}
        // Logs
        $logs=$pdo->prepare("SELECT * FROM nx_order_logs WHERE order_id=? AND store_id=? ORDER BY created_at ASC");
        $logs->execute([$orderId,$storeId]); $logs=$logs->fetchAll();
        // Fatura no
        $lastNo=(int)$pdo->query("SELECT COUNT(*)+1 FROM nx_invoices WHERE store_id=$storeId")->fetchColumn();
        $invoiceNo=$prefix.'-'.date('Y').'-'.str_pad($lastNo,4,'0',STR_PAD_LEFT);
        // Kalemler — loglardan oluştur
        $items=[];
        $subtotal=0;
        $partsTotal=0;
        foreach($logs as $l){
            if($l['log_type']==='not') continue;
            $qty=max(1,(int)($l['quantity']??1));
            $up=floatval($l['unit_price']??0);
            if($l['log_type']==='parca'){
                $desc=$l['part_name']?:($l['description']?:'Parça');
                if($l['description']&&$l['part_name']) $desc.=' · '.$l['description'];
                $items[]=['desc'=>$desc,'qty'=>$qty,'up'=>$up,'total'=>$qty*$up];
                $subtotal+=$qty*$up;
                $partsTotal+=$qty*$up;
            } elseif($l['log_type']==='islem'&&$up>0) {
                $items[]=['desc'=>$l['description']?:'İşlem','qty'=>$qty,'up'=>$up,'total'=>$qty*$up];
                $subtotal+=$qty*$up;
            }
        }
        // İşçilik = service_fee - parça toplamı
        $laborFee=round((float)$order['service_fee']-$partsTotal,2);
        if($laborFee>0){
            array_unshift($items,['desc'=>'İşçilik / Servis Ücreti','qty'=>1,'up'=>$laborFee,'total'=>$laborFee]);
            $subtotal+=$laborFee;
        }
        // Hiç kalem yoksa direkt service_fee kullan
        if(empty($items)&&$order['service_fee']>0){
            $items[]=['desc'=>'Servis Ücreti','qty'=>1,'up'=>(float)$order['service_fee'],'total'=>(float)$order['service_fee']];
            $subtotal=(float)$order['service_fee'];
        }
        // KDV
        $kdvAmt=round($subtotal*$kdvRate/100,2);
        $total=$subtotal+$kdvAmt;
        try {
            $pdo->prepare("INSERT INTO nx_invoices (store_id,invoice_no,order_id,customer_name,customer_phone,customer_tc,customer_address,subtotal,kdv_rate,kdv_amount,total,payment_method,status)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,'issued')")->execute([
                $storeId,$invoiceNo,$orderId,
                $order['customer_name'],$order['customer_phone']??'',$order['customer_tc']??'',
                '',$subtotal,$kdvRate,$kdvAmt,$total,$order['payment_method']??''
            ]);
            $invId=(int)$pdo->lastInsertId();
            foreach($items as $item){
                $pdo->prepare("INSERT INTO nx_invoice_items (invoice_id,description,quantity,unit_price,total) VALUES (?,?,?,?,?)")->execute([$invId,$item['desc'],$item['qty'],$item['up'],$item['total']]);
            }
            // Work order'a KDV kaydet
            $pdo->prepare("UPDATE nx_work_orders SET kdv_rate=?,kdv_amount=? WHERE id=?")->execute([$kdvRate,$kdvAmt,$orderId]);
            log_activity($storeId,'Fatura oluşturuldu',$invoiceNo,'invoices',$invId);

            // DİA otomatik gönderim
            $diaResult = null;
            if (store_setting($storeId,'dia_enabled','0')==='1' && store_setting($storeId,'dia_auto_fatura','0')==='1') {
                require_once __DIR__.'/../../core/dia.php';
                $invObj = ['id'=>$invId,'invoice_no'=>$invoiceNo,'order_id'=>$orderId,
                    'customer_id'=>$order['customer_id']??0,
                    'issued_at'=>date('Y-m-d H:i:s'),
                    'subtotal'=>$subtotal,'kdv_rate'=>$kdvRate,'kdv_amount'=>$kdvAmt,'total'=>$total];
                $diaResult = dia_send_invoice($storeId, $invObj, $items);
            }

            echo json_encode(['ok'=>true,'id'=>$invId,'no'=>$invoiceNo,'dia'=>$diaResult]);
        } catch(Exception $e){echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);}
        exit;
    }

    // Servis ara
    if ($action === 'search_orders') {
        $q='%'.trim($_POST['q']??'').'%';
        $r=$pdo->prepare("SELECT w.id,w.tracking_code,w.customer_name,w.device_model,w.service_fee,w.status,w.delivery_date,
            (SELECT COUNT(*) FROM nx_invoices i WHERE i.order_id=w.id) AS has_invoice
            FROM nx_work_orders w WHERE w.store_id=? AND w.status='delivered'
            AND (w.customer_name LIKE ? OR w.tracking_code LIKE ? OR w.device_model LIKE ?)
            ORDER BY w.delivery_date DESC LIMIT 10");
        $r->execute([$storeId,$q,$q,$q]);
        echo json_encode(['ok'=>true,'data'=>$r->fetchAll()]); exit;
    }

    // Fatura iptal
    if ($action === 'cancel') {
        $id=(int)($_POST['id']??0);
        $pdo->prepare("UPDATE nx_invoices SET status='cancelled' WHERE id=? AND store_id=?")->execute([$id,$storeId]);
        echo json_encode(['ok'=>true]); exit;
    }

    echo json_encode(['ok'=>false,'error'=>'Bilinmeyen']); exit;
}

// Fatura PDF
if (isset($_GET['pdf'])) {
    $id=(int)$_GET['pdf'];
    $inv=$pdo->prepare("SELECT * FROM nx_invoices WHERE id=? AND store_id=?");
    $inv->execute([$id,$storeId]); $inv=$inv->fetch();
    if(!$inv) die('Fatura bulunamadı');
    $items=$pdo->prepare("SELECT * FROM nx_invoice_items WHERE invoice_id=? ORDER BY id");
    $items->execute([$id]); $items=$items->fetchAll();
    $storeName=$store['name'];
    $storePhone=store_setting($storeId,'firm_phone','');
    $storeAddress=store_setting($storeId,'firm_address','');
    include __DIR__.'/../partials/invoice_pdf.php';
    exit;
}

// Veriler
$search    = trim($_GET['q']??'');
$statusFil = trim($_GET['status']??'');
$perPage   = 20;
$curPage   = max(1,(int)($_GET['p']??1));
$offset    = ($curPage-1)*$perPage;

$where=['store_id=?']; $params=[$storeId];
if ($search) { $like='%'.$search.'%'; $where[]='(invoice_no LIKE ? OR customer_name LIKE ?)'; array_push($params,$like,$like); }
if ($statusFil) { $where[]='status=?'; $params[]=$statusFil; }
$wStr='WHERE '.implode(' AND ',$where);

$totalCount=(int)$pdo->prepare("SELECT COUNT(*) FROM nx_invoices $wStr")->execute($params)||0;
$totalStmt=$pdo->prepare("SELECT COUNT(*) FROM nx_invoices $wStr");$totalStmt->execute($params);$totalCount=(int)$totalStmt->fetchColumn();
$pages=max(1,(int)ceil($totalCount/$perPage));
$invStmt=$pdo->prepare("SELECT * FROM nx_invoices $wStr ORDER BY issued_at DESC LIMIT $perPage OFFSET $offset");
$invStmt->execute($params); $invoices=$invStmt->fetchAll();

// İstatistikler
$totalIssued=(int)$pdo->query("SELECT COUNT(*) FROM nx_invoices WHERE store_id=$storeId AND status='issued'")->fetchColumn();
$totalRev=(float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM nx_invoices WHERE store_id=$storeId AND status='issued'")->fetchColumn();
$monthRev=(float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM nx_invoices WHERE store_id=$storeId AND status='issued' AND MONTH(issued_at)=MONTH(NOW()) AND YEAR(issued_at)=YEAR(NOW())")->fetchColumn();
$totalKdv=(float)$pdo->query("SELECT COALESCE(SUM(kdv_amount),0) FROM nx_invoices WHERE store_id=$storeId AND status='issued'")->fetchColumn();

$statusLabels=['issued'=>'Kesildi','draft'=>'Taslak','paid'=>'Ödendi','cancelled'=>'İptal'];
$statusColors=['issued'=>'var(--store-color)','draft'=>'var(--t3)','paid'=>'var(--green)','cancelled'=>'var(--red)'];
$statusBg=['issued'=>'var(--blue-dim)','draft'=>'var(--bg)','paid'=>'var(--green-dim)','cancelled'=>'rgba(239,68,68,.1)'];

include __DIR__.'/../layout/header.php';
?>

<style>
#toast{position:fixed;top:68px;right:20px;z-index:9999;padding:.65rem 1.1rem;border-radius:10px;font-size:.78rem;font-weight:500;display:none;box-shadow:0 4px 16px rgba(0,0,0,.1);}
#toast.success{background:var(--green);color:#fff;}
#toast.error{background:var(--red);color:#fff;}

.stat-bar{display:grid;grid-template-columns:repeat(4,1fr);gap:.75rem;margin-bottom:1.25rem;}
.stat-card{background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:.9rem 1.1rem;}
.stat-val{font-size:1.45rem;font-weight:800;letter-spacing:-.04em;line-height:1;}
.stat-lbl{font-size:.68rem;color:var(--t3);margin-top:.25rem;}

/* Fatura kartları */
.inv-list{display:flex;flex-direction:column;gap:.55rem;}
.inv-card{background:var(--surface);border:1px solid var(--border);border-radius:13px;padding:1rem 1.2rem;transition:all .18s;position:relative;overflow:hidden;}
.inv-card:hover{border-color:var(--border2);box-shadow:0 4px 16px rgba(0,0,0,.07);}
.inv-card.cancelled{opacity:.55;}
.inv-no{font-size:.72rem;font-family:var(--fm);font-weight:700;color:var(--store-color);}
.inv-cust{font-size:.9rem;font-weight:700;margin-bottom:.12rem;}
.inv-device{font-size:.75rem;color:var(--t3);}
.inv-total{font-size:1.15rem;font-weight:800;letter-spacing:-.03em;}
.inv-kdv{font-size:.65rem;color:var(--t3);margin-top:.1rem;}
.status-dot{width:7px;height:7px;border-radius:50%;flex-shrink:0;}

/* Yeni Fatura Modal */
.inv-modal{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);backdrop-filter:blur(6px);z-index:500;align-items:center;justify-content:center;padding:1rem;}
.inv-modal.open{display:flex;}
.inv-modal-card{background:var(--surface);border:1px solid var(--border);border-radius:18px;overflow:hidden;width:min(560px,100vw);max-height:90vh;display:flex;flex-direction:column;}
.inv-modal-head{padding:1.1rem 1.4rem;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;flex-shrink:0;}
.inv-modal-body{flex:1;overflow-y:auto;padding:1.25rem 1.4rem;}
.inv-modal-foot{padding:.85rem 1.4rem;border-top:1px solid var(--border);display:flex;gap:.5rem;flex-shrink:0;}

/* KDV seçici */
.kdv-opts{display:grid;grid-template-columns:repeat(5,1fr);gap:.4rem;margin-top:.4rem;}
.kdv-opt{padding:.55rem .3rem;border-radius:9px;border:1.5px solid var(--border2);background:var(--bg);font-size:.78rem;font-weight:600;cursor:pointer;font-family:var(--f);text-align:center;transition:all .15s;}
.kdv-opt:hover{border-color:var(--border2);background:var(--surface);}
.kdv-opt.on{border-color:var(--store-color);background:var(--blue-dim);color:var(--store-color);}

/* Arama sonuçları */
.order-result{display:flex;align-items:center;gap:.75rem;padding:.65rem .85rem;cursor:pointer;border-bottom:1px solid var(--border);transition:background .1s;}
.order-result:hover{background:var(--bg);}
.order-result:last-child{border-bottom:none;}

/* Özet kutu */
.summary-box{background:var(--bg);border:1px solid var(--border);border-radius:11px;padding:.85rem 1rem;margin-top:.85rem;}
.summary-row{display:flex;justify-content:space-between;font-size:.82rem;padding:.25rem 0;}
.summary-total{display:flex;justify-content:space-between;font-size:.95rem;font-weight:800;padding-top:.5rem;margin-top:.3rem;border-top:2px solid var(--border2);}
</style>

<div id="toast"></div>

<!-- Stat Bar -->
<div class="stat-bar">
  <div class="stat-card">
    <div class="stat-val"><?= $totalIssued ?></div>
    <div class="stat-lbl">🧾 Toplam Fatura</div>
  </div>
  <div class="stat-card">
    <div class="stat-val" style="color:var(--green);font-size:1.2rem;">₺<?= number_format($totalRev,0,'.','.') ?></div>
    <div class="stat-lbl">💰 Toplam Ciro</div>
  </div>
  <div class="stat-card">
    <div class="stat-val" style="color:var(--store-color);font-size:1.2rem;">₺<?= number_format($monthRev,0,'.','.') ?></div>
    <div class="stat-lbl">📅 Bu Ay</div>
  </div>
  <div class="stat-card">
    <div class="stat-val" style="color:var(--orange);font-size:1.2rem;">₺<?= number_format($totalKdv,0,'.','.') ?></div>
    <div class="stat-lbl">🏛️ Toplam KDV</div>
  </div>
</div>

<!-- Üst Bar -->
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.85rem;flex-wrap:wrap;gap:.65rem;">
  <div style="display:flex;align-items:center;gap:.65rem;flex-wrap:wrap;">
    <div style="font-size:.95rem;font-weight:700;">Faturalar</div>
    <span style="font-size:.7rem;color:var(--t3);background:var(--bg);border:1px solid var(--border);border-radius:100px;padding:.12rem .6rem;"><?= $totalCount ?></span>
    <!-- Durum filtresi -->
    <?php foreach([''=>'Tümü','issued'=>'Kesildi','cancelled'=>'İptal'] as $k=>$v): ?>
    <a href="<?= BASE ?>/<?= h($slug) ?>/invoices<?= $k?'?status='.$k:'' ?>" class="btn btn-sm <?= $statusFil===$k?'btn-primary':'btn-outline' ?>" style="border-radius:100px;font-size:.7rem;"><?= $v ?></a>
    <?php endforeach; ?>
  </div>
  <div style="display:flex;gap:.4rem;align-items:center;">
    <div style="display:flex;align-items:center;gap:.4rem;background:var(--bg);border:1px solid var(--border2);border-radius:100px;padding:.38rem .85rem;">
      <i class="ti ti-search" style="font-size:13px;color:var(--t3);"></i>
      <input type="text" id="searchInp" value="<?= h($search) ?>" placeholder="Fatura no, müşteri..."
        style="border:none;background:transparent;outline:none;font-size:.78rem;width:170px;color:var(--t);">
    </div>
    <button id="btnNewInv" class="btn btn-primary btn-sm"><i class="ti ti-plus"></i> Yeni Fatura</button>
  </div>
</div>

<!-- Fatura Listesi -->
<?php if($invoices): ?>
<div class="inv-list">
<?php foreach($invoices as $inv):
  $st=$inv['status'];
  $clr=$statusColors[$st]??'var(--t3)';
  $bg=$statusBg[$st]??'var(--bg)';
  $hasKdv=$inv['kdv_rate']>0;
?>
<div class="inv-card <?= $st==='cancelled'?'cancelled':'' ?>">
  <!-- Durum çizgisi -->
  <div style="position:absolute;top:0;left:0;bottom:0;width:3px;background:<?= $clr ?>;border-radius:13px 0 0 13px;"></div>
  <div style="padding-left:.5rem;">
    <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:.75rem;">
      <div style="flex:1;min-width:0;">
        <div style="display:flex;align-items:center;gap:.55rem;margin-bottom:.3rem;flex-wrap:wrap;">
          <span class="inv-no"><?= h($inv['invoice_no']) ?></span>
          <span style="font-size:.62rem;font-weight:700;padding:.15rem .5rem;border-radius:100px;background:<?= $bg ?>;color:<?= $clr ?>;"><?= $statusLabels[$st]??$st ?></span>
          <?php if($hasKdv): ?><span style="font-size:.62rem;background:rgba(245,158,11,.1);color:#d97706;padding:.15rem .5rem;border-radius:100px;font-weight:600;">KDV %<?= (int)$inv['kdv_rate'] ?></span><?php endif; ?>
        </div>
        <div class="inv-cust"><?= h($inv['customer_name']) ?></div>
        <?php if($inv['order_id']): ?>
        <div class="inv-device" style="display:flex;align-items:center;gap:.35rem;margin-top:.15rem;">
          <i class="ti ti-tool" style="font-size:11px;"></i>
          <span>Servis #<?= $inv['order_id'] ?></span>
          <?php if($inv['payment_method']): ?><span>· <?= h($inv['payment_method']) ?></span><?php endif; ?>
        </div>
        <?php endif; ?>
        <div style="font-size:.65rem;color:var(--t4);margin-top:.2rem;font-family:var(--fm);"><?= date('d.m.Y H:i',strtotime($inv['issued_at'])) ?></div>
      </div>
      <div style="text-align:right;flex-shrink:0;">
        <div class="inv-total" style="color:<?= $st==='cancelled'?'var(--t4)':($hasKdv?'var(--store-color)':'var(--t)') ?>">
          ₺<?= number_format($inv['total'],2,',','.') ?>
        </div>
        <?php if($hasKdv): ?>
        <div class="inv-kdv">
          <span style="color:var(--t3);">Kdv hariç:</span> ₺<?= number_format($inv['subtotal'],2,',','.') ?>
          <span style="color:var(--orange);"> +₺<?= number_format($inv['kdv_amount'],2,',','.') ?></span>
        </div>
        <?php endif; ?>
        <div style="display:flex;gap:.3rem;margin-top:.5rem;justify-content:flex-end;">
          <a href="<?= BASE ?>/<?= h($slug) ?>/invoices?pdf=<?= $inv['id'] ?>" target="_blank" class="btn btn-sm btn-primary" style="font-size:.7rem;padding:.3rem .65rem;">
            <i class="ti ti-file-invoice"></i> PDF
          </a>
          <?php if($st!=='cancelled'): ?>
          <button class="btn btn-ghost btn-sm btn-cancel-inv" data-id="<?= $inv['id'] ?>" style="font-size:.7rem;padding:.3rem .5rem;color:var(--red);">
            <i class="ti ti-x"></i>
          </button>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>
<?php endforeach; ?>
</div>

<!-- Sayfalama -->
<?php if($pages>1): ?>
<div style="display:flex;justify-content:center;gap:.4rem;margin-top:1.25rem;" id="pagination"></div>
<?php endif; ?>

<?php else: ?>
<div class="card" style="text-align:center;padding:5rem 2rem;">
  <div style="font-size:3rem;margin-bottom:1rem;">🧾</div>
  <div style="font-size:.95rem;font-weight:500;color:var(--t2);margin-bottom:.5rem;"><?= $search?'Sonuç bulunamadı':'Henüz fatura yok' ?></div>
  <div style="font-size:.8rem;color:var(--t3);margin-bottom:1.5rem;">Teslim edilen servislerden fatura oluştur</div>
  <button id="btnNewEmpty" class="btn btn-primary"><i class="ti ti-plus"></i> Fatura Oluştur</button>
</div>
<?php endif; ?>

<!-- ── YENİ FATURA MODALİ ──────────────────────────────── -->
<div class="inv-modal" id="invModal">
  <div class="inv-modal-card">
    <div class="inv-modal-head">
      <div>
        <div style="font-size:.9rem;font-weight:700;">Yeni Fatura</div>
        <div style="font-size:.72rem;color:var(--t3);margin-top:.1rem;">Servis kaydından fatura oluştur</div>
      </div>
      <button id="btnModalClose" style="width:28px;height:28px;border-radius:8px;background:var(--bg);border:none;cursor:pointer;color:var(--t3);display:flex;align-items:center;justify-content:center;"><i class="ti ti-x"></i></button>
    </div>
    <div class="inv-modal-body">

      <!-- Servis ara -->
      <div class="fg" style="margin-bottom:1rem;">
        <label>Servis Kaydı Ara <span style="font-weight:400;color:var(--t3);">(sadece teslim edilmiş)</span></label>
        <div style="position:relative;" id="orderSearchWrap">
          <div style="display:flex;align-items:center;gap:.4rem;background:var(--bg);border:1px solid var(--border2);border-radius:9px;padding:.5rem .85rem;">
            <i class="ti ti-search" style="color:var(--t3);font-size:13px;"></i>
            <input type="text" id="orderSearch" placeholder="Müşteri, takip kodu, cihaz..."
              style="border:none;background:transparent;outline:none;font-size:.82rem;width:100%;color:var(--t);">
          </div>
          <div id="orderResults" style="display:none;position:absolute;top:100%;left:0;right:0;background:var(--surface);border:1px solid var(--border2);border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.1);z-index:100;overflow:hidden;max-height:250px;overflow-y:auto;margin-top:3px;"></div>
        </div>
      </div>

      <!-- Seçilen servis bilgisi -->
      <div id="selectedOrder" style="display:none;background:var(--blue-dim);border:1px solid rgba(0,113,227,.2);border-radius:12px;padding:.85rem 1rem;margin-bottom:1rem;">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:.5rem;">
          <div style="flex:1;">
            <div style="font-size:.72rem;color:var(--store-color);font-weight:600;margin-bottom:.35rem;">✓ Servis Seçildi</div>
            <div id="selOrderName" style="font-size:.9rem;font-weight:700;"></div>
            <div id="selOrderDevice" style="font-size:.75rem;color:var(--t2);margin-top:.1rem;"></div>
            <div id="selOrderCode" style="font-size:.65rem;color:var(--t4);font-family:var(--fm);margin-top:.15rem;"></div>
          </div>
          <div style="text-align:right;flex-shrink:0;">
            <div id="selOrderFee" style="font-size:1rem;font-weight:800;color:var(--store-color);"></div>
            <button onclick="ivClearOrder()" style="font-size:.65rem;color:var(--t3);background:none;border:none;cursor:pointer;margin-top:.3rem;">✕ Temizle</button>
          </div>
        </div>
      </div>

      <input type="hidden" id="selOrderId">
      <input type="hidden" id="selOrderFeeVal" value="0">

      <!-- KDV Seçici -->
      <div class="fg" style="margin-bottom:1rem;">
        <label>KDV Oranı</label>
        <div class="kdv-opts" style="grid-template-columns:repeat(2,1fr);">
          <div class="kdv-opt on" data-kdv="0">KDV Yok</div>
          <div class="kdv-opt" data-kdv="20">%20</div>
        </div>
        <input type="hidden" id="selKdv" value="0">
      </div>

      <!-- Özet -->
      <div id="invSummary" style="display:none;" class="summary-box">
        <div style="font-size:.68rem;font-weight:700;color:var(--t3);text-transform:uppercase;letter-spacing:.08em;margin-bottom:.6rem;">Fatura Özeti</div>
        <div id="summaryItems" style="margin-bottom:.5rem;"></div>
        <div class="summary-row" style="color:var(--t3);">
          <span>Ara Toplam</span>
          <span id="summarySubtotal" style="font-family:var(--fm);"></span>
        </div>
        <div class="summary-row" id="summaryKdvRow" style="display:none;color:var(--orange);">
          <span id="summaryKdvLabel">KDV (0%)</span>
          <span id="summaryKdvAmt" style="font-family:var(--fm);"></span>
        </div>
        <div class="summary-total">
          <span>Genel Toplam</span>
          <span id="summaryTotal" style="color:var(--green);font-family:var(--fm);font-size:1.1rem;"></span>
        </div>
      </div>

    </div>
    <div class="inv-modal-foot">
      <button id="btnCreateInv" class="btn btn-primary" style="flex:1;justify-content:center;padding:.8rem;" disabled>
        <i class="ti ti-file-invoice"></i> Fatura Oluştur
      </button>
      <button id="btnModalCancel" class="btn btn-outline" style="padding:.8rem 1rem;">İptal</button>
    </div>
  </div>
</div>

<script>
const SLUG_IV='<?= h($slug) ?>';
const BASE_IV='<?= BASE ?>';
const CUR_PAGE=<?= $curPage ?>;
const TOT_PAGES=<?= $pages ?>;
const SEARCH_Q='<?= addslashes($search) ?>';

function toast(msg,type='success'){const t=document.getElementById('toast');t.textContent=msg;t.className=type;t.style.display='block';clearTimeout(t._t);t._t=setTimeout(()=>t.style.display='none',3500);}

async function ivAjax(data){
  const fd=new FormData();for(const[k,v]of Object.entries(data))fd.append(k,v);
  const r=await fetch(`${BASE_IV}/${SLUG_IV}/invoices`,{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
  const txt=await r.text();try{return JSON.parse(txt);}catch(e){return{ok:false,error:'Sunucu hatası'};}
}

// ── Servis Arama ──────────────────────────────────────────
let _srTimer=null,_selOrder=null,_selKdv=0,_orderMap={};

function ivInitOrderSearch(){
  const inp=document.getElementById('orderSearch');
  inp.addEventListener('input',function(){
    clearTimeout(_srTimer);
    const res=document.getElementById('orderResults');
    if(this.value.length<2){res.style.display='none';return;}
    _srTimer=setTimeout(async()=>{
      const d=await ivAjax({action:'search_orders',q:this.value});
      if(!d.data?.length){res.style.display='none';return;}
      // Order'ları map'e kaydet, sadece id'yi data'ya yaz
      _orderMap={};
      d.data.forEach(o=>_orderMap[o.id]=o);
      res.innerHTML=d.data.map(o=>`
        <div class="order-result" data-id="${o.id}">
          <div style="flex:1;min-width:0;">
            <div style="font-size:.82rem;font-weight:600;">${o.customer_name||''}</div>
            <div style="font-size:.72rem;color:var(--t3);">${o.device_model||''} · <span style="font-family:monospace;">${o.tracking_code||''}</span></div>
          </div>
          <div style="text-align:right;flex-shrink:0;">
            <div style="font-size:.85rem;font-weight:700;color:var(--green);font-family:monospace;">₺${Number(o.service_fee||0).toLocaleString('tr-TR')}</div>
            ${o.has_invoice>0?'<div style="font-size:.6rem;color:var(--orange);">⚠ Fatura var</div>':''}
          </div>
        </div>`).join('');
      res.querySelectorAll('.order-result').forEach(el=>{
        el.addEventListener('click',()=>{
          const id=parseInt(el.dataset.id);
          if(_orderMap[id]) ivSelectOrder(_orderMap[id]);
        });
      });
      res.style.display='block';
    },280);
  });
  document.addEventListener('click',e=>{
    if(!e.target.closest('#orderSearchWrap'))
      document.getElementById('orderResults').style.display='none';
  });
}

function ivSelectOrder(o){
  _selOrder=o;
  document.getElementById('selOrderId').value=o.id;
  document.getElementById('selOrderFeeVal').value=o.service_fee;
  document.getElementById('selOrderName').textContent=o.customer_name;
  document.getElementById('selOrderDevice').textContent=o.device_model;
  document.getElementById('selOrderCode').textContent=o.tracking_code+(o.delivery_date?' · '+new Date(o.delivery_date).toLocaleDateString('tr-TR'):'');
  document.getElementById('selOrderFee').textContent='₺'+Number(o.service_fee).toLocaleString('tr-TR');
  document.getElementById('selectedOrder').style.display='block';
  document.getElementById('orderSearch').value='';
  document.getElementById('orderResults').style.display='none';
  document.getElementById('btnCreateInv').disabled=false;
  ivUpdateSummary();
}

function ivClearOrder(){
  _selOrder=null;
  document.getElementById('selOrderId').value='';
  document.getElementById('selOrderFeeVal').value='0';
  document.getElementById('selectedOrder').style.display='none';
  document.getElementById('invSummary').style.display='none';
  document.getElementById('btnCreateInv').disabled=true;
}

// KDV hesapla
function ivUpdateSummary(){
  if(!_selOrder) return;
  const fee=parseFloat(document.getElementById('selOrderFeeVal').value||0);
  const kdv=_selKdv;
  const kdvAmt=Math.round(fee*kdv/100*100)/100;
  const total=fee+kdvAmt;
  const summDiv=document.getElementById('invSummary');
  summDiv.style.display='block';
  document.getElementById('summarySubtotal').textContent='₺'+fee.toLocaleString('tr-TR',{minimumFractionDigits:2});
  const kdvRow=document.getElementById('summaryKdvRow');
  if(kdv>0){
    kdvRow.style.display='flex';
    document.getElementById('summaryKdvLabel').textContent='KDV (%'+kdv+')';
    document.getElementById('summaryKdvAmt').textContent='+₺'+kdvAmt.toLocaleString('tr-TR',{minimumFractionDigits:2});
  } else {
    kdvRow.style.display='none';
  }
  document.getElementById('summaryTotal').textContent='₺'+total.toLocaleString('tr-TR',{minimumFractionDigits:2});
}

// Modal
function ivOpenModal(){
  _selOrder=null;_selKdv=0;
  document.getElementById('selOrderId').value='';
  document.getElementById('selOrderFeeVal').value='0';
  document.getElementById('selectedOrder').style.display='none';
  document.getElementById('invSummary').style.display='none';
  document.getElementById('orderSearch').value='';
  document.getElementById('btnCreateInv').disabled=true;
  document.querySelectorAll('.kdv-opt').forEach(o=>o.classList.toggle('on',o.dataset.kdv==='0'));
  document.getElementById('selKdv').value='0';
  document.getElementById('invModal').classList.add('open');
  document.body.style.overflow='hidden';
  setTimeout(()=>document.getElementById('orderSearch').focus(),100);
}
function ivCloseModal(){document.getElementById('invModal').classList.remove('open');document.body.style.overflow='';}

async function ivCreateInvoice(){
  const orderId=document.getElementById('selOrderId').value;
  if(!orderId){toast('Servis seçin','error');return;}
  const btn=document.getElementById('btnCreateInv');
  btn.disabled=true;btn.innerHTML='<i class="ti ti-loader-2"></i> Oluşturuluyor...';
  const d=await ivAjax({action:'create_from_order',order_id:orderId,kdv_rate:_selKdv});
  btn.disabled=false;btn.innerHTML='<i class="ti ti-file-invoice"></i> Fatura Oluştur';
  if(d.ok){
    toast('Fatura oluşturuldu: '+d.no);
    ivCloseModal();
    setTimeout(()=>{window.open(`${BASE_IV}/${SLUG_IV}/invoices?pdf=${d.id}`,'_blank');location.reload();},600);
  } else toast(d.error||'Hata','error');
}

async function ivCancelInv(id){
  if(!confirm('Fatura iptal edilsin mi?'))return;
  const d=await ivAjax({action:'cancel',id});
  if(d.ok){toast('İptal edildi');setTimeout(()=>location.reload(),500);}
  else toast(d.error,'error');
}

// DOMContentLoaded
document.addEventListener('DOMContentLoaded',function(){
  ['btnNewInv','btnNewEmpty'].forEach(id=>{const el=document.getElementById(id);if(el)el.addEventListener('click',ivOpenModal);});
  document.getElementById('btnModalClose').addEventListener('click',ivCloseModal);
  document.getElementById('btnModalCancel').addEventListener('click',ivCloseModal);
  document.getElementById('btnCreateInv').addEventListener('click',ivCreateInvoice);
  ivInitOrderSearch();
  // KDV seçici
  document.querySelectorAll('.kdv-opt').forEach(opt=>{
    opt.addEventListener('click',()=>{
      _selKdv=parseFloat(opt.dataset.kdv);
      document.getElementById('selKdv').value=_selKdv;
      document.querySelectorAll('.kdv-opt').forEach(o=>o.classList.toggle('on',o===opt));
      ivUpdateSummary();
    });
  });
  // İptal butonları
  document.querySelectorAll('.btn-cancel-inv').forEach(btn=>{
    btn.addEventListener('click',()=>ivCancelInv(parseInt(btn.dataset.id)));
  });
  // Arama
  document.getElementById('searchInp').addEventListener('keydown',e=>{
    if(e.key==='Enter')location.href=`${BASE_IV}/${SLUG_IV}/invoices?q=${encodeURIComponent(e.target.value)}`;
  });
  // Sayfalama
  const pag=document.getElementById('pagination');
  if(pag){
    if(CUR_PAGE>1){const b=document.createElement('button');b.className='btn btn-outline btn-sm';b.textContent='← Önceki';b.onclick=()=>location.href=`${BASE_IV}/${SLUG_IV}/invoices?p=${CUR_PAGE-1}`;pag.appendChild(b);}
    for(let i=Math.max(1,CUR_PAGE-2);i<=Math.min(TOT_PAGES,CUR_PAGE+2);i++){
      const b=document.createElement('button');b.className='btn btn-sm '+(i===CUR_PAGE?'btn-primary':'btn-outline');b.textContent=i;const p=i;b.onclick=()=>location.href=`${BASE_IV}/${SLUG_IV}/invoices?p=${p}`;pag.appendChild(b);
    }
    if(CUR_PAGE<TOT_PAGES){const b=document.createElement('button');b.className='btn btn-outline btn-sm';b.textContent='Sonraki →';b.onclick=()=>location.href=`${BASE_IV}/${SLUG_IV}/invoices?p=${CUR_PAGE+1}`;pag.appendChild(b);}
  }
  document.addEventListener('keydown',e=>{if(e.key==='Escape')ivCloseModal();});
});
</script>

<?php include __DIR__.'/../layout/footer.php'; ?>
