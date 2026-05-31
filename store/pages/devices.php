<?php
require_once __DIR__.'/../../core/db.php';
require_once __DIR__.'/../../core/auth.php';
require_store_login($storeId);

$pageTitle = 'Cihazlar';
$pdo = db();

// ── AJAX ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id  = (int)($_POST['id'] ?? 0);
        $cid = (int)($_POST['customer_id'] ?? 0) ?: null;
        $d   = ['store_id'=>$storeId,'customer_id'=>$cid,
                'brand'=>trim($_POST['brand']??'Apple'),'model'=>trim($_POST['model']??''),
                'imei'=>trim($_POST['imei']??''),'imei2'=>trim($_POST['imei2']??''),
                'serial_no'=>trim($_POST['serial_no']??''),'color'=>trim($_POST['color']??''),
                'storage'=>trim($_POST['storage']??'')];
        if (!$d['model']) { echo json_encode(['ok'=>false,'error'=>'Model zorunludur']); exit; }
        try {
            if ($id) {
                $d['id']=$id;
                $pdo->prepare("UPDATE nx_devices SET customer_id=:customer_id,brand=:brand,model=:model,imei=:imei,imei2=:imei2,serial_no=:serial_no,color=:color,storage=:storage WHERE id=:id AND store_id=:store_id")->execute($d);
            } else {
                $pdo->prepare("INSERT INTO nx_devices (store_id,customer_id,brand,model,imei,imei2,serial_no,color,storage) VALUES (:store_id,:customer_id,:brand,:model,:imei,:imei2,:serial_no,:color,:storage)")->execute($d);
                $id=(int)$pdo->lastInsertId();
            }
            log_activity($storeId,$id?'Cihaz güncellendi':'Cihaz eklendi',$d['brand'].' '.$d['model'],'devices',$id);
            echo json_encode(['ok'=>true,'id'=>$id]);
        } catch(Exception $e) { echo json_encode(['ok'=>false,'error'=>$e->getMessage()]); }
        exit;
    }
    if ($action === 'delete') {
        $id=(int)($_POST['id']??0);
        $pdo->prepare("DELETE FROM nx_devices WHERE id=? AND store_id=?")->execute([$id,$storeId]);
        echo json_encode(['ok'=>true]); exit;
    }
    if ($action === 'search_customer') {
        $q='%'.trim($_POST['q']??'').'%';
        $r=$pdo->prepare("SELECT id,name,phone FROM nx_customers WHERE store_id=? AND (name LIKE ? OR phone LIKE ?) LIMIT 8");
        $r->execute([$storeId,$q,$q]);
        echo json_encode(['ok'=>true,'data'=>$r->fetchAll()]); exit;
    }
    if ($action === 'get_history') {
        $imei=trim($_POST['imei']??'');
        if(!$imei){echo json_encode(['ok'=>true,'data'=>[]]);exit;}
        $r=$pdo->prepare("SELECT tracking_code,device_model,status,service_fee,created_at FROM nx_work_orders WHERE store_id=? AND device_imei=? ORDER BY created_at DESC LIMIT 10");
        $r->execute([$storeId,$imei]);
        echo json_encode(['ok'=>true,'data'=>$r->fetchAll()]); exit;
    }
    echo json_encode(['ok'=>false,'error'=>'Bilinmeyen']); exit;
}

// ── Veriler ───────────────────────────────────────────────
$search   = trim($_GET['q']??'');
$brandFil = trim($_GET['brand']??'');
$custFil  = (int)($_GET['customer_id']??0);
$perPage  = 24;
$curPage  = max(1,(int)($_GET['p']??1));
$offset   = ($curPage-1)*$perPage;

$where=['d.store_id=?']; $params=[$storeId];
if ($search) { $like='%'.$search.'%'; $where[]='(d.model LIKE ? OR d.imei LIKE ? OR d.imei2 LIKE ? OR d.serial_no LIKE ? OR d.color LIKE ? OR c.name LIKE ?)'; array_push($params,$like,$like,$like,$like,$like,$like); }
if ($brandFil) { $where[]='d.brand=?'; $params[]=$brandFil; }
if ($custFil)  { $where[]='d.customer_id=?'; $params[]=$custFil; }
$wStr='WHERE '.implode(' AND ',$where);

$totalStmt=$pdo->prepare("SELECT COUNT(*) FROM nx_devices d LEFT JOIN nx_customers c ON d.customer_id=c.id $wStr");
$totalStmt->execute($params); $totalCount=(int)$totalStmt->fetchColumn();
$pages=max(1,(int)ceil($totalCount/$perPage));

$listStmt=$pdo->prepare("SELECT d.*,c.name AS cust_name,c.phone AS cust_phone FROM nx_devices d LEFT JOIN nx_customers c ON d.customer_id=c.id $wStr ORDER BY d.created_at DESC LIMIT $perPage OFFSET $offset");
$listStmt->execute($params); $devices=$listStmt->fetchAll();

$brands=$pdo->query("SELECT brand,COUNT(*) as cnt FROM nx_devices WHERE store_id=$storeId AND brand!='' GROUP BY brand ORDER BY cnt DESC")->fetchAll();
$totalDevices=(int)$pdo->query("SELECT COUNT(*) FROM nx_devices WHERE store_id=$storeId")->fetchColumn();
$withImei=(int)$pdo->query("SELECT COUNT(*) FROM nx_devices WHERE store_id=$storeId AND imei!='' AND imei IS NOT NULL")->fetchColumn();
$custFilName='';
if($custFil){$cn=$pdo->prepare("SELECT name FROM nx_customers WHERE id=? AND store_id=?");$cn->execute([$custFil,$storeId]);$cn=$cn->fetch();$custFilName=$cn['name']??'';}

// Cihaz meta
function deviceMeta(string $model): array {
    $m = strtolower($model);
    if (str_contains($m,'iphone'))  return ['📱','#1d1d1f','iPhone'];
    if (str_contains($m,'ipad'))    return ['📟','#0071e3','iPad'];
    if (str_contains($m,'macbook')) return ['💻','#6366f1','MacBook'];
    if (str_contains($m,'mac'))     return ['🖥️','#6366f1','Mac'];
    if (str_contains($m,'watch'))   return ['⌚','#ff375f','Watch'];
    if (str_contains($m,'airpod'))  return ['🎧','#86868b','AirPods'];
    if (str_contains($m,'samsung')) return ['📱','#1428a0','Samsung'];
    if (str_contains($m,'huawei'))  return ['📱','#cf0a2c','Huawei'];
    if (str_contains($m,'xiaomi'))  return ['📱','#ff6900','Xiaomi'];
    return ['📱','#86868b','Cihaz'];
}

// Luhn
function luhnCheck(string $num): bool {
    $num=preg_replace('/\D/','',$num);
    if(strlen($num)<10)return false;
    $sum=0;$alt=false;
    for($i=strlen($num)-1;$i>=0;$i--){
        $n=(int)$num[$i];
        if($alt){$n*=2;if($n>9)$n-=9;}
        $sum+=$n;$alt=!$alt;
    }
    return $sum%10===0;
}

include __DIR__.'/../layout/header.php';
?>

<style>
#toast{position:fixed;top:68px;right:20px;z-index:9999;padding:.65rem 1.1rem;border-radius:10px;font-size:.78rem;font-weight:500;display:none;box-shadow:0 4px 16px rgba(0,0,0,.1);}
#toast.success{background:var(--green);color:#fff;}
#toast.error{background:var(--red);color:#fff;}

/* Stat bar */
.stat-bar{display:grid;grid-template-columns:repeat(3,1fr);gap:.75rem;margin-bottom:1.25rem;}
.stat-card{background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:.9rem 1.1rem;}
.stat-val{font-size:1.5rem;font-weight:800;letter-spacing:-.04em;line-height:1;}
.stat-lbl{font-size:.68rem;color:var(--t3);margin-top:.25rem;}

/* Cihaz kartları */
.dev-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:.85rem;}
.dev-card{background:var(--surface);border:1px solid var(--border);border-radius:14px;overflow:hidden;cursor:pointer;transition:all .18s;position:relative;}
.dev-card:hover{border-color:var(--border2);box-shadow:0 6px 22px rgba(0,0,0,.09);transform:translateY(-2px);}
.dev-card-header{padding:1rem 1.1rem .75rem;display:flex;align-items:flex-start;gap:.75rem;border-bottom:1px solid var(--border);}
.dev-icon-wrap{width:42px;height:42px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.3rem;flex-shrink:0;}
.dev-model{font-size:.88rem;font-weight:700;color:var(--t);margin-bottom:.12rem;line-height:1.3;}
.dev-brand{font-size:.68rem;color:var(--t4);font-weight:500;text-transform:uppercase;letter-spacing:.06em;}
.dev-body{padding:.75rem 1.1rem;}
.dev-field{display:flex;align-items:center;gap:.5rem;font-size:.75rem;padding:.25rem 0;}
.dev-field-label{color:var(--t4);min-width:60px;flex-shrink:0;font-size:.68rem;}
.dev-field-val{color:var(--t2);font-family:var(--fm);font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.dev-footer{padding:.6rem 1.1rem;border-top:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;background:var(--bg);}
.imei-valid{display:inline-flex;align-items:center;gap:.2rem;font-size:.62rem;font-weight:600;padding:.12rem .4rem;border-radius:5px;}
.imei-ok{background:var(--green-dim);color:var(--green);}
.imei-bad{background:rgba(239,68,68,.1);color:var(--red);}

/* Marka sidebar */
.brand-item{display:flex;align-items:center;justify-content:space-between;padding:.5rem .75rem;border-radius:9px;cursor:pointer;transition:background .12s;font-size:.8rem;}
.brand-item:hover{background:var(--bg);}
.brand-item.active{background:var(--blue-dim);color:var(--store-color);font-weight:600;}

/* Detay / Form Drawer */
.side-drawer{display:none;position:fixed;inset:0;z-index:400;}
.side-drawer.open{display:flex;}
.side-overlay{position:absolute;inset:0;background:rgba(0,0,0,.4);backdrop-filter:blur(4px);}
.side-panel{position:absolute;right:0;top:0;bottom:0;width:min(560px,100vw);background:var(--surface);border-left:1px solid var(--border2);display:flex;flex-direction:column;transform:translateX(100%);transition:transform .3s cubic-bezier(.22,1,.36,1);z-index:1;box-shadow:-12px 0 40px rgba(0,0,0,.15);}
.side-drawer.open .side-panel{transform:translateX(0);}
.side-head{display:flex;align-items:center;justify-content:space-between;padding:1rem 1.4rem;border-bottom:1px solid var(--border);flex-shrink:0;}
.side-body{flex:1;overflow-y:auto;}
.side-foot{padding:.85rem 1.4rem;border-top:1px solid var(--border);display:flex;gap:.5rem;flex-shrink:0;}
.side-sec{padding:1rem 1.4rem;border-bottom:1px solid var(--border);}
.side-sec-title{font-size:.62rem;font-weight:700;color:var(--t3);text-transform:uppercase;letter-spacing:.1em;margin-bottom:.7rem;}
.info-row{display:flex;align-items:center;gap:.5rem;font-size:.82rem;padding:.35rem 0;border-bottom:1px solid var(--border);}
.info-row:last-child{border-bottom:none;}
.info-lbl{color:var(--t3);min-width:95px;flex-shrink:0;font-size:.75rem;}
.info-val{color:var(--t);font-weight:500;font-family:var(--fm);}

/* Form */
.brand-pills{display:flex;gap:.4rem;flex-wrap:wrap;}
.brand-pill{padding:.35rem .8rem;border-radius:100px;border:1.5px solid var(--border2);background:var(--bg);font-size:.75rem;font-weight:500;cursor:pointer;transition:all .12s;}
.brand-pill.on{border-color:var(--store-color);background:var(--blue-dim);color:var(--store-color);}

/* IMEI validator */
.imei-wrap{position:relative;}
.imei-badge{position:absolute;right:.75rem;top:50%;transform:translateY(-50%);font-size:.65rem;font-weight:700;padding:.15rem .45rem;border-radius:5px;pointer-events:none;}
.search-res{position:absolute;top:100%;left:0;right:0;background:var(--surface);border:1px solid var(--border2);border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.1);z-index:100;max-height:200px;overflow-y:auto;display:none;}
.search-res-item{padding:.55rem .85rem;cursor:pointer;font-size:.82rem;border-bottom:1px solid var(--border);transition:background .1s;}
.search-res-item:hover{background:var(--bg);}
</style>

<div id="toast"></div>

<!-- İstatistik Barı -->
<div class="stat-bar">
  <div class="stat-card">
    <div class="stat-val"><?= number_format($totalDevices) ?></div>
    <div class="stat-lbl">📱 Toplam Cihaz</div>
  </div>
  <div class="stat-card">
    <div class="stat-val" style="color:var(--store-color);"><?= number_format($withImei) ?></div>
    <div class="stat-lbl">🔍 IMEI Kayıtlı</div>
  </div>
  <div class="stat-card">
    <div class="stat-val" style="color:var(--green);"><?= count($brands) ?></div>
    <div class="stat-lbl">🏷️ Farklı Marka</div>
  </div>
</div>

<div style="display:grid;grid-template-columns:180px 1fr;gap:1.1rem;align-items:start;">

<!-- Sol: Marka Sidebar -->
<div class="card" style="padding:.65rem;position:sticky;top:72px;">
  <div style="font-size:.65rem;font-weight:700;color:var(--t3);text-transform:uppercase;letter-spacing:.08em;padding:.3rem .75rem .6rem;">Markalar</div>
  <a href="<?= BASE ?>/<?= h($slug) ?>/devices<?= $search?'?q='.urlencode($search):'' ?>" class="brand-item <?= !$brandFil?'active':'' ?>" style="text-decoration:none;color:inherit;">
    <span>Tümü</span><span style="font-size:.7rem;color:var(--t4);"><?= $totalDevices ?></span>
  </a>
  <?php foreach($brands as $b): ?>
  <a href="<?= BASE ?>/<?= h($slug) ?>/devices?brand=<?= urlencode($b['brand']) ?><?= $search?'&q='.urlencode($search):'' ?>" class="brand-item <?= $brandFil===$b['brand']?'active':'' ?>" style="text-decoration:none;color:inherit;">
    <span><?= h($b['brand']) ?></span>
    <span style="font-size:.7rem;color:var(--t4);"><?= $b['cnt'] ?></span>
  </a>
  <?php endforeach; ?>
  <div style="border-top:1px solid var(--border);margin:.5rem 0;"></div>
  <button id="btnAddDev" class="btn btn-primary btn-sm" style="width:100%;justify-content:center;margin-top:.25rem;">
    <i class="ti ti-plus"></i> Cihaz Ekle
  </button>
</div>

<!-- Sağ: İçerik -->
<div>
  <!-- Arama + Filtre Bar -->
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.85rem;flex-wrap:wrap;gap:.65rem;">
    <div style="display:flex;align-items:center;gap:.65rem;flex-wrap:wrap;">
      <div style="font-size:.95rem;font-weight:700;"><?= $brandFil?h($brandFil).' Cihazlar':'Tüm Cihazlar' ?></div>
      <span style="font-size:.7rem;color:var(--t3);background:var(--bg);border:1px solid var(--border);border-radius:100px;padding:.12rem .6rem;"><?= $totalCount ?></span>
      <?php if($custFilName): ?>
      <div style="display:flex;align-items:center;gap:.35rem;background:var(--blue-dim);border:1px solid rgba(0,113,227,.2);border-radius:100px;padding:.2rem .65rem;">
        <span style="font-size:.7rem;color:var(--store-color);font-weight:500;">👤 <?= h($custFilName) ?></span>
        <a href="<?= BASE ?>/<?= h($slug) ?>/devices" style="color:var(--store-color);font-size:.7rem;font-weight:600;text-decoration:none;">✕</a>
      </div>
      <?php endif; ?>
    </div>
    <div style="display:flex;align-items:center;gap:.4rem;background:var(--bg);border:1px solid var(--border2);border-radius:100px;padding:.38rem .85rem;">
      <i class="ti ti-search" style="font-size:13px;color:var(--t3);"></i>
      <input type="text" id="searchInp" value="<?= h($search) ?>" placeholder="Model, IMEI, Seri No, Müşteri..."
        style="border:none;background:transparent;outline:none;font-size:.78rem;width:210px;color:var(--t);">
    </div>
  </div>

  <!-- Cihaz Kartları -->
  <?php if($devices): ?>
  <div class="dev-grid">
  <?php foreach($devices as $d):
    [$ico,$clr,$type]=deviceMeta($d['model']);
    $hasImei=!empty($d['imei']);
    $imeiValid=$hasImei&&luhnCheck($d['imei']);
    // Servis sayısı
    $svcCnt=0;
    if($d['imei']){$sc=$pdo->prepare("SELECT COUNT(*) FROM nx_work_orders WHERE store_id=? AND device_imei=?");$sc->execute([$storeId,$d['imei']]);$svcCnt=(int)$sc->fetchColumn();}
  ?>
  <div class="dev-card" data-id="<?= $d['id'] ?>">
    <div class="dev-card-header">
      <div class="dev-icon-wrap" style="background:<?= $clr ?>22;border:1.5px solid <?= $clr ?>33;"><?= $ico ?></div>
      <div style="flex:1;min-width:0;">
        <div class="dev-model"><?= h($d['model']) ?></div>
        <div class="dev-brand"><?= h($d['brand']) ?></div>
        <?php if($d['color']||$d['storage']): ?>
        <div style="font-size:.7rem;color:var(--t3);margin-top:.15rem;"><?= implode(' · ',array_filter([h($d['color']??''),h($d['storage']??'')])) ?></div>
        <?php endif; ?>
      </div>
      <?php if($svcCnt>0): ?>
      <div style="flex-shrink:0;text-align:center;">
        <div style="font-size:.85rem;font-weight:700;color:var(--store-color);"><?= $svcCnt ?></div>
        <div style="font-size:.58rem;color:var(--t4);">Servis</div>
      </div>
      <?php endif; ?>
    </div>
    <div class="dev-body">
      <?php if($d['imei']): ?>
      <div class="dev-field">
        <span class="dev-field-label">IMEI</span>
        <span class="dev-field-val"><?= h($d['imei']) ?></span>
        <span class="imei-valid <?= $imeiValid?'imei-ok':'imei-bad' ?>"><?= $imeiValid?'✓':'✗' ?></span>
      </div>
      <?php endif; ?>
      <?php if($d['imei2']): ?>
      <div class="dev-field">
        <span class="dev-field-label">IMEI 2</span>
        <span class="dev-field-val"><?= h($d['imei2']) ?></span>
      </div>
      <?php endif; ?>
      <?php if($d['serial_no']): ?>
      <div class="dev-field">
        <span class="dev-field-label">Seri No</span>
        <span class="dev-field-val"><?= h($d['serial_no']) ?></span>
      </div>
      <?php endif; ?>
      <?php if(!$d['imei']&&!$d['serial_no']): ?>
      <div style="font-size:.72rem;color:var(--t4);text-align:center;padding:.4rem 0;">IMEI / Seri No girilmemiş</div>
      <?php endif; ?>
    </div>
    <div class="dev-footer">
      <?php if($d['cust_name']): ?>
      <div style="display:flex;align-items:center;gap:.4rem;min-width:0;flex:1;">
        <div style="width:22px;height:22px;border-radius:7px;background:var(--store-color);display:flex;align-items:center;justify-content:center;font-size:.6rem;font-weight:700;color:#fff;flex-shrink:0;">
          <?= mb_strtoupper(mb_substr($d['cust_name'],0,1,'UTF-8'),'UTF-8') ?>
        </div>
        <div style="min-width:0;">
          <div style="font-size:.72rem;font-weight:600;color:var(--t2);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= h($d['cust_name']) ?></div>
          <?php if($d['cust_phone']): ?><div style="font-size:.62rem;color:var(--t4);font-family:var(--fm);"><?= h($d['cust_phone']) ?></div><?php endif; ?>
        </div>
      </div>
      <?php else: ?>
      <span style="font-size:.7rem;color:var(--t4);">Müşteri atanmamış</span>
      <?php endif; ?>
      <div style="display:flex;gap:.25rem;flex-shrink:0;margin-left:.4rem;" onclick="event.stopPropagation()">
        <button class="btn btn-ghost btn-sm btn-edit" data-id="<?= $d['id'] ?>" style="padding:.25rem .45rem;"><i class="ti ti-edit" style="font-size:13px;"></i></button>
        <button class="btn btn-ghost btn-sm btn-del" data-id="<?= $d['id'] ?>" data-model="<?= h($d['model']) ?>" style="padding:.25rem .45rem;color:var(--red);"><i class="ti ti-trash" style="font-size:13px;"></i></button>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
  </div>

  <?php else: ?>
  <div class="card" style="text-align:center;padding:5rem 2rem;">
    <div style="font-size:3rem;margin-bottom:1rem;">📱</div>
    <div style="font-size:.95rem;font-weight:500;color:var(--t2);margin-bottom:.5rem;"><?= $search?'Sonuç bulunamadı':'Henüz cihaz yok' ?></div>
    <div style="font-size:.8rem;color:var(--t3);margin-bottom:1.5rem;"><?= $search?'Farklı bir arama deneyin':'İlk cihazı ekleyerek başla' ?></div>
    <?php if(!$search): ?><button id="btnAddEmpty" class="btn btn-primary"><i class="ti ti-plus"></i> Cihaz Ekle</button><?php endif; ?>
  </div>
  <?php endif; ?>

  <!-- Sayfalama -->
  <?php if($pages>1): ?>
  <div style="display:flex;justify-content:center;gap:.4rem;margin-top:1.25rem;flex-wrap:wrap;" id="pagination"></div>
  <?php endif; ?>
</div>
</div><!-- /grid -->

<!-- ── DETAY DRAWER ───────────────────────────────────── -->
<div class="side-drawer" id="detDrawer">
  <div class="side-overlay" id="detOverlay"></div>
  <div class="side-panel">
    <div class="side-head">
      <div>
        <div id="detTitle" style="font-size:.92rem;font-weight:700;"></div>
        <div id="detSub" style="font-size:.7rem;color:var(--t3);margin-top:.15rem;"></div>
      </div>
      <div style="display:flex;gap:.4rem;">
        <button id="btnDetEdit" class="btn btn-outline btn-sm"><i class="ti ti-edit"></i> Düzenle</button>
        <button id="btnDetClose" style="width:28px;height:28px;border-radius:8px;background:var(--bg);border:none;cursor:pointer;color:var(--t3);display:flex;align-items:center;justify-content:center;"><i class="ti ti-x"></i></button>
      </div>
    </div>
    <div class="side-body" id="detBody"></div>
  </div>
</div>

<!-- ── FORM DRAWER ───────────────────────────────────── -->
<div class="side-drawer" id="formDrawer">
  <div class="side-overlay" id="formOverlay"></div>
  <div class="side-panel">
    <div class="side-head">
      <span style="font-size:.9rem;font-weight:700;" id="formTitle">Yeni Cihaz</span>
      <button id="btnFormClose" style="width:28px;height:28px;border-radius:8px;background:var(--bg);border:none;cursor:pointer;color:var(--t3);display:flex;align-items:center;justify-content:center;"><i class="ti ti-x"></i></button>
    </div>
    <div class="side-body" style="padding:1.25rem 1.4rem;">
      <input type="hidden" id="fId">
      <div style="display:flex;flex-direction:column;gap:.85rem;">
        <!-- Marka -->
        <div class="fg">
          <label>Marka</label>
          <div class="brand-pills" id="brandPills">
            <?php foreach(['Apple','Samsung','Huawei','Xiaomi','Oppo','Diğer'] as $b): ?>
            <div class="brand-pill <?= $b==='Apple'?'on':'' ?>" data-brand="<?= h($b) ?>"><?= h($b) ?></div>
            <?php endforeach; ?>
          </div>
          <input type="hidden" id="dBrand" value="Apple">
        </div>

        <div class="fg"><label>Model *</label><input type="text" id="dModel" placeholder="iPhone 15 Pro Max, Galaxy S24 Ultra..."></div>
        <div class="col2">
          <div class="fg"><label>Renk</label><input type="text" id="dColor" placeholder="Titan Siyah..."></div>
          <div class="fg"><label>Depolama</label><input type="text" id="dStorage" placeholder="256GB..."></div>
        </div>

        <!-- IMEI 1 -->
        <div class="fg">
          <label>IMEI 1 <span id="imeiHint" style="font-weight:400;color:var(--t4);font-size:.7rem;"></span></label>
          <div class="imei-wrap">
            <input type="text" id="dImei" placeholder="15 haneli IMEI" maxlength="15" style="font-family:var(--fm);padding-right:4rem;">
            <span class="imei-badge" id="imeiBadge" style="display:none;"></span>
          </div>
        </div>
        <div class="fg"><label>IMEI 2 <span style="font-weight:400;color:var(--t4);">(çift SIM)</span></label><input type="text" id="dImei2" placeholder="İkinci IMEI (varsa)" maxlength="15" style="font-family:var(--fm);"></div>
        <div class="fg"><label>Seri No</label><input type="text" id="dSerial" style="font-family:var(--fm);" placeholder="Seri numarası (IMEI yoksa)"></div>

        <!-- Müşteri -->
        <div class="fg">
          <label>Müşteri <span style="font-weight:400;color:var(--t4);">(isteğe bağlı)</span></label>
          <div style="position:relative;" id="custWrap">
            <div style="display:flex;align-items:center;gap:.4rem;background:var(--bg);border:1px solid var(--border2);border-radius:9px;padding:.5rem .85rem;">
              <i class="ti ti-search" style="color:var(--t3);font-size:13px;"></i>
              <input type="text" id="dCustSearch" placeholder="Müşteri ara..." autocomplete="off"
                style="border:none;background:transparent;outline:none;font-size:.82rem;width:100%;color:var(--t);">
              <button id="btnCustClear" style="display:none;background:none;border:none;cursor:pointer;color:var(--t3);padding:.1rem;"><i class="ti ti-x" style="font-size:12px;"></i></button>
            </div>
            <div id="custResults" class="search-res"></div>
          </div>
          <input type="hidden" id="dCustId">
          <div id="custSelected" style="display:none;margin-top:.35rem;padding:.45rem .8rem;background:var(--blue-dim);border-radius:8px;font-size:.78rem;color:var(--store-color);display:flex;align-items:center;gap:.5rem;"></div>
        </div>
      </div>
    </div>
    <div class="side-foot">
      <button id="btnSaveDev" class="btn btn-primary" style="flex:1;justify-content:center;padding:.8rem;">
        <i class="ti ti-device-floppy"></i> Kaydet
      </button>
      <button id="btnCancelForm" class="btn btn-outline" style="padding:.8rem 1rem;">İptal</button>
    </div>
  </div>
</div>

<script>
const SLUG_DV='<?= h($slug) ?>';
const BASE_DV='<?= BASE ?>';
const DEVICES=b64DecodeUTF8('<?= base64_encode(json_encode(array_column($devices,null,"id"),JSON_UNESCAPED_UNICODE)) ?>');
const CUR_PAGE=<?= $curPage ?>;
const TOT_PAGES=<?= $pages ?>;
const SEARCH_Q='<?= addslashes($search) ?>';
const BRAND_F='<?= addslashes($brandFil) ?>';
const CUST_F=<?= (int)$custFil ?>;
const ST_LBL={received:'Teslim Alındı',diagnosis:'Teşhis',repair:'Onarımda',ready:'Hazır',delivered:'Teslim Edildi',cancelled:'İptal'};
const ST_CLS={received:'s-received',repair:'s-repair',ready:'s-ready',delivered:'s-delivered',cancelled:'s-cancelled'};

function toast(msg,type='success'){const t=document.getElementById('toast');t.textContent=msg;t.className=type;t.style.display='block';clearTimeout(t._t);t._t=setTimeout(()=>t.style.display='none',3000);}

async function dvAjax(data){
  const fd=new FormData();for(const[k,v]of Object.entries(data))fd.append(k,v);
  const r=await fetch(`${BASE_DV}/${SLUG_DV}/devices`,{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
  const txt=await r.text();try{return JSON.parse(txt);}catch(e){return{ok:false,error:'Sunucu hatası'};}
}

function buildUrl(p){
  let u=`${BASE_DV}/${SLUG_DV}/devices?p=${p}`;
  if(SEARCH_Q) u+='&q='+encodeURIComponent(SEARCH_Q);
  if(BRAND_F) u+='&brand='+encodeURIComponent(BRAND_F);
  if(CUST_F) u+='&customer_id='+CUST_F;
  return u;
}

// Luhn
function luhn(n){n=n.replace(/\D/g,'');if(n.length<10)return false;let s=0,a=false;for(let i=n.length-1;i>=0;i--){let d=+n[i];if(a){d*=2;if(d>9)d-=9;}s+=d;a=!a;}return s%10===0;}

function deviceIcon(model){
  const m=(model||'').toLowerCase();
  if(m.includes('iphone'))return'📱';if(m.includes('ipad'))return'📟';
  if(m.includes('mac'))return'💻';if(m.includes('watch'))return'⌚';
  if(m.includes('airpod'))return'🎧';return'📱';
}

// ── Detay Drawer ──────────────────────────────────────────
let _detDev=null;
async function openDetail(id){
  const d=DEVICES[id];if(!d)return;_detDev=d;
  document.getElementById('detTitle').textContent=d.model;
  document.getElementById('detSub').textContent=[d.brand,d.color,d.storage].filter(Boolean).join(' · ');
  document.getElementById('detBody').innerHTML='<div style="text-align:center;padding:3rem;color:var(--t3);"><i class="ti ti-loader-2" style="font-size:1.5rem;"></i></div>';
  document.getElementById('detDrawer').classList.add('open');
  document.body.style.overflow='hidden';
  const hd=d.imei?await dvAjax({action:'get_history',imei:d.imei}):{ok:true,data:[]};
  const history=hd.data||[];
  const imeiOk=d.imei?luhn(d.imei):null;
  document.getElementById('detBody').innerHTML=`
    <!-- Cihaz Görseli / İkon -->
    <div style="padding:2rem 1.4rem;text-align:center;background:linear-gradient(135deg,var(--bg),var(--surface));border-bottom:1px solid var(--border);">
      <div style="font-size:3.5rem;margin-bottom:.75rem;">${deviceIcon(d.model)}</div>
      <div style="font-size:1rem;font-weight:700;">${d.model}</div>
      <div style="font-size:.75rem;color:var(--t3);margin-top:.2rem;">${[d.brand,d.color,d.storage].filter(Boolean).join(' · ')}</div>
      ${history.length>0?`<div style="margin-top:.75rem;display:inline-flex;align-items:center;gap:.35rem;background:var(--blue-dim);color:var(--store-color);padding:.3rem .75rem;border-radius:100px;font-size:.72rem;font-weight:600;"><i class="ti ti-tool"></i> ${history.length} Servis Kaydı</div>`:''}
    </div>

    <!-- Teknik Bilgiler -->
    <div class="side-sec">
      <div class="side-sec-title">Teknik Bilgiler</div>
      ${d.imei?`<div class="info-row">
        <span class="info-lbl">IMEI 1</span>
        <span class="info-val">${d.imei}</span>
        <span class="imei-valid ${imeiOk?'imei-ok':'imei-bad'}" style="margin-left:auto;">${imeiOk?'✓ Geçerli':'✗ Geçersiz'}</span>
      </div>`:''}
      ${d.imei2?`<div class="info-row"><span class="info-lbl">IMEI 2</span><span class="info-val">${d.imei2}</span></div>`:''}
      ${d.serial_no?`<div class="info-row"><span class="info-lbl">Seri No</span><span class="info-val">${d.serial_no}</span></div>`:''}
      ${d.color?`<div class="info-row"><span class="info-lbl">Renk</span><span class="info-val" style="font-family:var(--f);">${d.color}</span></div>`:''}
      ${d.storage?`<div class="info-row"><span class="info-lbl">Depolama</span><span class="info-val" style="font-family:var(--f);">${d.storage}</span></div>`:''}
      <div class="info-row"><span class="info-lbl">Kayıt</span><span class="info-val" style="font-family:var(--f);">${new Date(d.created_at).toLocaleDateString('tr-TR')}</span></div>
    </div>

    <!-- Müşteri -->
    ${d.cust_name?`<div class="side-sec">
      <div class="side-sec-title">Kayıtlı Müşteri</div>
      <div style="display:flex;align-items:center;gap:.75rem;padding:.5rem 0;">
        <div style="width:36px;height:36px;border-radius:10px;background:var(--store-color);display:flex;align-items:center;justify-content:center;font-size:.9rem;font-weight:700;color:#fff;flex-shrink:0;">${d.cust_name.charAt(0).toUpperCase()}</div>
        <div>
          <div style="font-size:.85rem;font-weight:600;">${d.cust_name}</div>
          ${d.cust_phone?`<div style="font-size:.72rem;color:var(--t3);font-family:monospace;">${d.cust_phone}</div>`:''}
        </div>
        ${d.cust_phone?`<a href="https://wa.me/90${(d.cust_phone||'').replace(/\D/g,'').replace(/^0/,'')}" target="_blank" class="btn btn-sm" style="margin-left:auto;background:#25d366;color:#fff;border:none;padding:.3rem .55rem;"><i class="ti ti-brand-whatsapp"></i></a>`:''}
      </div>
    </div>`:''}

    <!-- Servis Geçmişi -->
    <div class="side-sec" style="${history.length?'':'border-bottom:none;'}">
      <div class="side-sec-title">Servis Geçmişi ${d.imei?'(IMEI bazlı)':''}</div>
      ${history.length?history.map(o=>`
        <div style="display:flex;align-items:center;gap:.65rem;padding:.5rem 0;border-bottom:1px solid var(--border);">
          <span class="badge ${ST_CLS[o.status]||'badge-gray'}" style="font-size:.62rem;flex-shrink:0;">${ST_LBL[o.status]||o.status}</span>
          <div style="flex:1;min-width:0;">
            <div style="font-size:.78rem;font-weight:500;">${o.device_model||'—'}</div>
            <div style="font-size:.65rem;color:var(--t4);font-family:monospace;">${o.tracking_code} · ${new Date(o.created_at).toLocaleDateString('tr-TR')}</div>
          </div>
          ${o.service_fee>0?`<span style="font-size:.78rem;font-weight:700;color:var(--green);flex-shrink:0;">₺${Number(o.service_fee).toLocaleString('tr-TR')}</span>`:''}
        </div>`).join('')
      :'<div style="text-align:center;padding:1.25rem;color:var(--t4);font-size:.8rem;">'+(d.imei?'Bu IMEI ile servis kaydı yok':'IMEI girilmemiş — servis geçmişi takip edilemiyor')+'</div>'}
    </div>

    <!-- Aksiyonlar -->
    <div class="side-sec" style="border-bottom:none;">
      <div class="side-sec-title">Aksiyonlar</div>
      <div style="display:flex;flex-direction:column;gap:.4rem;">
        <a href="${BASE_DV}/${SLUG_DV}/tracking?q=${encodeURIComponent(d.imei||d.model)}" class="btn btn-outline" style="justify-content:flex-start;gap:.6rem;">
          <i class="ti ti-tool"></i> Servis Takibinde Görüntüle
        </a>
        <button id="btnDetDelDev" class="btn btn-outline" style="justify-content:flex-start;gap:.6rem;color:var(--red);border-color:rgba(239,68,68,.2);">
          <i class="ti ti-trash"></i> Cihazı Sil
        </button>
      </div>
    </div>
  `;
  setTimeout(()=>{
    const btnDel=document.getElementById('btnDetDelDev');
    if(btnDel) btnDel.addEventListener('click',()=>delDev(d.id,d.model));
  },50);
}

function closeDetail(){document.getElementById('detDrawer').classList.remove('open');document.body.style.overflow='';}

// ── Form Drawer ───────────────────────────────────────────
function openForm(id){
  const d=DEVICES[id]||{};
  document.getElementById('formTitle').textContent=id?'Cihazı Düzenle':'Yeni Cihaz';
  document.getElementById('fId').value=id||0;
  document.getElementById('dModel').value=d.model||'';
  document.getElementById('dColor').value=d.color||'';
  document.getElementById('dStorage').value=d.storage||'';
  document.getElementById('dImei').value=d.imei||'';
  document.getElementById('dImei2').value=d.imei2||'';
  document.getElementById('dSerial').value=d.serial_no||'';
  selectBrand(d.brand||'Apple');
  clearCust();
  if(d.customer_id&&d.cust_name) selectCust(d.customer_id,d.cust_name,d.cust_phone||'');
  checkImei(d.imei||'');
  document.getElementById('formDrawer').classList.add('open');
  document.body.style.overflow='hidden';
  setTimeout(()=>document.getElementById('dModel').focus(),100);
}

function closeForm(){document.getElementById('formDrawer').classList.remove('open');document.body.style.overflow='';}

function selectBrand(b){
  document.getElementById('dBrand').value=b;
  document.querySelectorAll('.brand-pill').forEach(p=>{p.classList.toggle('on',p.dataset.brand===b);});
}

// IMEI validator
function checkImei(v){
  const badge=document.getElementById('imeiBadge');
  const hint=document.getElementById('imeiHint');
  if(!v){badge.style.display='none';hint.textContent='';return;}
  const ok=luhn(v);
  badge.style.display='block';
  badge.textContent=ok?'✓ Geçerli':'✗ Geçersiz';
  badge.className='imei-badge '+(ok?'imei-ok':'imei-bad');
  hint.textContent=ok?'':'— Luhn kontrolü başarısız';
  hint.style.color=ok?'var(--green)':'var(--red)';
}

// Müşteri arama
let _ct=null;
function searchCust(val){
  clearTimeout(_ct);
  const res=document.getElementById('custResults');
  if(val.length<2){res.style.display='none';return;}
  _ct=setTimeout(async()=>{
    const d=await dvAjax({action:'search_customer',q:val});
    if(!d.data?.length){res.style.display='none';return;}
    res.innerHTML=d.data.map(c=>{
      const n=(c.name||'').replace(/\\/g,'\\\\').replace(/'/g,"\\'");
      const p=(c.phone||'').replace(/\\/g,'\\\\').replace(/'/g,"\\'");
      return `<div class="search-res-item" onclick="selectCust(${c.id},'${n}','${p}')">
        <div style="font-weight:500;">${c.name||''}</div>
        <div style="font-size:.7rem;color:var(--t3);font-family:monospace;">${c.phone||''}</div>
      </div>`;
    }).join('');
    res.style.display='block';
  },250);
}

function selectCust(id,name,phone){
  document.getElementById('dCustId').value=id;
  document.getElementById('dCustSearch').value=name;
  document.getElementById('custResults').style.display='none';
  const sel=document.getElementById('custSelected');
  sel.style.display='flex';
  sel.innerHTML=`<i class="ti ti-user" style="font-size:13px;"></i> ${name}${phone?' · '+phone:''}`;
  document.getElementById('btnCustClear').style.display='block';
}

function clearCust(){
  document.getElementById('dCustId').value='';
  document.getElementById('dCustSearch').value='';
  document.getElementById('custSelected').style.display='none';
  document.getElementById('btnCustClear').style.display='none';
}

async function saveDev(){
  const model=document.getElementById('dModel').value.trim();
  if(!model){toast('Model zorunludur','error');return;}
  const btn=document.getElementById('btnSaveDev');
  btn.disabled=true;btn.style.opacity='.6';
  const d=await dvAjax({
    action:'save',id:document.getElementById('fId').value,
    customer_id:document.getElementById('dCustId').value||0,
    brand:document.getElementById('dBrand').value,model,
    color:document.getElementById('dColor').value.trim(),
    storage:document.getElementById('dStorage').value.trim(),
    imei:document.getElementById('dImei').value.trim(),
    imei2:document.getElementById('dImei2').value.trim(),
    serial_no:document.getElementById('dSerial').value.trim(),
  });
  btn.disabled=false;btn.style.opacity='1';
  if(d.ok){toast('Kaydedildi ✓');closeForm();setTimeout(()=>location.reload(),500);}
  else toast(d.error||'Hata','error');
}

async function delDev(id,model){
  if(!confirm('"'+model+'" silinsin mi?'))return;
  const d=await dvAjax({action:'delete',id});
  if(d.ok){toast('Silindi');closeDetail();setTimeout(()=>location.reload(),500);}
  else toast(d.error,'error');
}

// ── DOMContentLoaded ──────────────────────────────────────
document.addEventListener('DOMContentLoaded',function(){
  // Kart tıklama
  document.querySelectorAll('.dev-card[data-id]').forEach(card=>{
    card.addEventListener('click',()=>openDetail(parseInt(card.dataset.id)));
  });
  // Düzenle butonları
  document.querySelectorAll('.btn-edit').forEach(btn=>{
    btn.addEventListener('click',e=>{e.stopPropagation();openForm(parseInt(btn.dataset.id));});
  });
  // Sil butonları
  document.querySelectorAll('.btn-del').forEach(btn=>{
    btn.addEventListener('click',e=>{e.stopPropagation();delDev(parseInt(btn.dataset.id),btn.dataset.model);});
  });
  // Yeni cihaz
  ['btnAddDev','btnAddEmpty'].forEach(id=>{
    const el=document.getElementById(id);if(el) el.addEventListener('click',()=>openForm(0));
  });
  // Detay drawer
  document.getElementById('detOverlay').addEventListener('click',closeDetail);
  document.getElementById('btnDetClose').addEventListener('click',closeDetail);
  document.getElementById('btnDetEdit').addEventListener('click',()=>{closeDetail();openForm(_detDev?.id||0);});
  // Form drawer
  document.getElementById('formOverlay').addEventListener('click',closeForm);
  document.getElementById('btnFormClose').addEventListener('click',closeForm);
  document.getElementById('btnCancelForm').addEventListener('click',closeForm);
  document.getElementById('btnSaveDev').addEventListener('click',saveDev);
  // Marka pills
  document.querySelectorAll('.brand-pill').forEach(p=>{
    p.addEventListener('click',()=>selectBrand(p.dataset.brand));
  });
  // IMEI validator
  document.getElementById('dImei').addEventListener('input',function(){
    this.value=this.value.replace(/\D/g,'');checkImei(this.value);
  });
  // Müşteri arama
  document.getElementById('dCustSearch').addEventListener('input',function(){searchCust(this.value);});
  document.getElementById('btnCustClear').addEventListener('click',clearCust);
  document.addEventListener('click',e=>{if(!e.target.closest('#custWrap'))document.getElementById('custResults').style.display='none';});
  // Arama
  document.getElementById('searchInp').addEventListener('keydown',e=>{
    if(e.key==='Enter')location.href=`${BASE_DV}/${SLUG_DV}/devices?q=${encodeURIComponent(e.target.value)}&brand=${encodeURIComponent(BRAND_F)}`;
  });
  // Sayfalama
  const pag=document.getElementById('pagination');
  if(pag){
    if(CUR_PAGE>1){const b=document.createElement('button');b.className='btn btn-outline btn-sm';b.textContent='← Önceki';b.onclick=()=>location.href=buildUrl(CUR_PAGE-1);pag.appendChild(b);}
    for(let i=Math.max(1,CUR_PAGE-2);i<=Math.min(TOT_PAGES,CUR_PAGE+2);i++){
      const b=document.createElement('button');b.className='btn btn-sm '+(i===CUR_PAGE?'btn-primary':'btn-outline');b.textContent=i;const p=i;b.onclick=()=>location.href=buildUrl(p);pag.appendChild(b);
    }
    if(CUR_PAGE<TOT_PAGES){const b=document.createElement('button');b.className='btn btn-outline btn-sm';b.textContent='Sonraki →';b.onclick=()=>location.href=buildUrl(CUR_PAGE+1);pag.appendChild(b);}
  }
  // ESC
  document.addEventListener('keydown',e=>{if(e.key==='Escape'){closeDetail();closeForm();}});
});
</script>

<?php include __DIR__.'/../layout/footer.php'; ?>
