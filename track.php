<?php
require_once __DIR__.'/core/db.php';
ini_set('default_charset','UTF-8');
header('Content-Type: text/html; charset=UTF-8');

$pdo  = db();
$code = preg_replace('/[^A-Za-z0-9\-]/','',trim($_GET['c']??$_GET['code']??''));
$order=null; $store=null; $logs=[]; $error='';

try{$pdo->exec("CREATE TABLE IF NOT EXISTS nx_order_views (id INT AUTO_INCREMENT PRIMARY KEY,order_id INT,store_id INT,ip VARCHAR(45),viewed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX i(order_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");}catch(Exception $e){}

if($code){
    $stmt=$pdo->prepare("SELECT w.*,s.name AS store_name,s.color AS store_color FROM nx_work_orders w JOIN nx_stores s ON w.store_id=s.id WHERE w.tracking_code=? AND s.is_active=1");
    $stmt->execute([$code]); $order=$stmt->fetch();
    if($order){
        $store=$order;
        $ls=$pdo->prepare("SELECT * FROM nx_order_logs WHERE order_id=? AND store_id=? AND log_type!='not' ORDER BY created_at ASC");
        $ls->execute([$order['id'],$order['store_id']]); $logs=$ls->fetchAll();
        try{$pdo->prepare("INSERT INTO nx_order_views (order_id,store_id,ip) VALUES (?,?,?)")->execute([$order['id'],$order['store_id'],$_SERVER['REMOTE_ADDR']??'']);}catch(Exception $e){}
    } else { $error='Servis kaydı bulunamadı. Takip kodunu kontrol edin.'; }
}

$sc=$order?($store['store_color']??'#0071e3'):'#0071e3';
// stepper index
$stepIdx=['received'=>1,'diagnosis'=>2,'repair'=>3,'ready'=>4,'delivered'=>5,'cancelled'=>0];
$curStep=$order?($stepIdx[$order['status']]??0):0;
$isCancelled=$order&&$order['status']==='cancelled';
$isDelivered=$order&&$order['status']==='delivered';
$isReady=$order&&$order['status']==='ready';

function tAgo(string $dt):string{
    $d=time()-strtotime($dt);
    if($d<60) return $d.'sn önce';
    if($d<3600) return (int)($d/60).'dk önce';
    if($d<86400) return (int)($d/3600).'sa önce';
    return date('d.m.Y',strtotime($dt));
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1">
<title><?= $order?h($order['tracking_code']).' — Servis Takip':'Servis Takip' ?></title>
<meta name="robots" content="noindex,nofollow">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.10.0/dist/tabler-icons.min.css">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
:root{
  --c:<?= h($sc) ?>;
  --f:'Inter',system-ui,sans-serif;
  --bg:#f0f2f5;
  --surface:#ffffff;
  --surface2:#f8f9fa;
  --border:#e8eaed;
  --border2:#d1d5db;
  --t:#0f0f0f;
  --t2:#374151;
  --t3:#6b7280;
  --t4:#9ca3af;
  --green:#059669;
  --green-bg:#ecfdf5;
  --red:#dc2626;
  --red-bg:#fef2f2;
  --blue-bg:#eff6ff;
  --shadow-sm:0 1px 3px rgba(0,0,0,.06),0 1px 2px rgba(0,0,0,.04);
  --shadow:0 4px 16px rgba(0,0,0,.08),0 1px 4px rgba(0,0,0,.04);
  --shadow-lg:0 20px 48px rgba(0,0,0,.12),0 4px 12px rgba(0,0,0,.06);
}

html,body{font-family:var(--f);background:var(--bg);color:var(--t);min-height:100vh;-webkit-font-smoothing:antialiased;}

@keyframes fadeUp{from{opacity:0;transform:translateY(16px);}to{opacity:1;transform:translateY(0);}}
@keyframes scaleIn{from{opacity:0;transform:scale(.97);}to{opacity:1;transform:scale(1);}}
@keyframes pulse{0%,100%{box-shadow:0 0 0 0 var(--c)40;}70%{box-shadow:0 0 0 8px var(--c)00;}}
@keyframes spin{to{transform:rotate(360deg);}}
@keyframes slideRight{from{width:0}to{width:100%}}

/* ── BG subtle ── */
body::before{content:'';position:fixed;inset:0;background:radial-gradient(ellipse 80% 60% at 20% -10%,var(--c)08,transparent),radial-gradient(ellipse 60% 40% at 80% 110%,var(--c)05,transparent);pointer-events:none;z-index:0;}

.wrap{position:relative;z-index:1;max-width:520px;margin:0 auto;padding:1.5rem 1.25rem 4rem;}

/* ── TOP BAR ── */
.topbar{display:flex;align-items:center;justify-content:space-between;margin-bottom:2.25rem;animation:fadeUp .5s ease;}
.brand{display:flex;align-items:center;gap:.65rem;}
.brand-mark{width:36px;height:36px;border-radius:11px;background:var(--c);display:flex;align-items:center;justify-content:center;font-size:.9rem;font-weight:900;color:#fff;box-shadow:0 4px 12px var(--c)40,inset 0 1px 0 rgba(255,255,255,.2);}
.brand-name{font-size:.9rem;font-weight:700;color:var(--t);}
.brand-sub{font-size:.62rem;color:var(--t4);}
.live-badge{display:flex;align-items:center;gap:.4rem;font-size:.62rem;font-weight:700;padding:.3rem .75rem;border-radius:100px;background:var(--surface);border:1px solid var(--border);color:var(--t3);box-shadow:var(--shadow-sm);}
.live-dot{width:6px;height:6px;border-radius:50%;background:#22c55e;box-shadow:0 0 6px #22c55e;}

/* ── SEARCH ── */
.search-card{background:var(--surface);border-radius:24px;box-shadow:var(--shadow-lg);overflow:hidden;animation:scaleIn .4s ease;}
.search-hero{padding:2.5rem 2rem 1.5rem;text-align:center;border-bottom:1px solid var(--border);}
.search-illo{width:72px;height:72px;border-radius:20px;background:linear-gradient(135deg,var(--c)15,var(--c)08);border:1.5px solid var(--c)20;display:flex;align-items:center;justify-content:center;margin:0 auto 1.1rem;position:relative;}
.search-illo::after{content:'';position:absolute;inset:-5px;border-radius:24px;border:1px dashed var(--c)20;}
.search-illo i{font-size:1.8rem;color:var(--c);}
.search-title{font-size:1.15rem;font-weight:800;letter-spacing:-.03em;color:var(--t);margin-bottom:.35rem;}
.search-sub{font-size:.78rem;color:var(--t3);line-height:1.65;}
.search-body{padding:1.5rem 2rem 2rem;}
.search-label{font-size:.65rem;font-weight:700;color:var(--t3);text-transform:uppercase;letter-spacing:.1em;margin-bottom:.5rem;}
.search-field{display:flex;align-items:center;gap:.35rem;background:var(--surface2);border:1.5px solid var(--border);border-radius:14px;padding:.3rem .3rem .3rem 1rem;transition:all .2s;}
.search-field:focus-within{border-color:var(--c);background:#fff;box-shadow:0 0 0 4px var(--c)12;}
.search-field input{flex:1;border:none;background:transparent;outline:none;font-family:var(--f);font-size:.92rem;font-weight:600;color:var(--t);letter-spacing:.06em;padding:.5rem 0;}
.search-field input::placeholder{color:var(--t4);font-weight:400;}
.search-go{padding:.55rem 1.15rem;background:var(--c);border:none;border-radius:10px;color:#fff;font-size:.8rem;font-weight:700;cursor:pointer;font-family:var(--f);display:flex;align-items:center;gap:.35rem;transition:all .15s;}
.search-go:hover{opacity:.9;transform:scale(.98);}
.err-box{margin-top:.85rem;padding:.75rem 1rem;background:var(--red-bg);border:1px solid #fecaca;border-radius:12px;font-size:.78rem;color:var(--red);display:flex;align-items:center;gap:.5rem;}
.search-tip{margin-top:1rem;font-size:.7rem;color:var(--t4);text-align:center;line-height:1.7;}

/* ── READY BANNER ── */
.ready-banner{background:linear-gradient(135deg,#ecfdf5,#d1fae5);border:1.5px solid #6ee7b7;border-radius:20px;padding:1.1rem 1.25rem;margin-bottom:1rem;display:flex;align-items:center;gap:.85rem;box-shadow:0 4px 16px rgba(5,150,105,.12);animation:fadeUp .4s ease;}
.ready-icon{width:46px;height:46px;border-radius:14px;background:#fff;display:flex;align-items:center;justify-content:center;font-size:1.35rem;box-shadow:0 2px 8px rgba(5,150,105,.2);flex-shrink:0;}
.ready-title{font-size:.9rem;font-weight:800;color:#065f46;margin-bottom:.15rem;}
.ready-sub{font-size:.73rem;color:#047857;}

/* ── MAIN CARD ── */
.main-card{background:var(--surface);border-radius:24px;box-shadow:var(--shadow-lg);overflow:hidden;margin-bottom:1rem;animation:fadeUp .5s ease;}

/* Card top */
.card-top{padding:1.5rem 1.5rem 1.25rem;position:relative;overflow:hidden;}
.card-top::before{content:'';position:absolute;top:-60px;right:-60px;width:200px;height:200px;background:radial-gradient(circle,var(--c)12,transparent 65%);border-radius:50%;pointer-events:none;}
.card-top::after{content:'';position:absolute;bottom:0;left:0;right:0;height:1px;background:linear-gradient(90deg,transparent,var(--border),transparent);}
.track-chip{display:inline-flex;align-items:center;gap:.35rem;font-size:.6rem;font-weight:800;color:var(--c);text-transform:uppercase;letter-spacing:.12em;background:var(--c)10;border:1px solid var(--c)20;border-radius:100px;padding:.25rem .65rem;margin-bottom:.7rem;}
.device-name{font-size:1.25rem;font-weight:900;letter-spacing:-.04em;color:var(--t);line-height:1.2;margin-bottom:.2rem;}
.cust-name{font-size:.78rem;color:var(--t3);font-weight:500;}
.status-pill{display:inline-flex;align-items:center;gap:.4rem;font-size:.72rem;font-weight:700;padding:.38rem .9rem;border-radius:100px;margin-top:.75rem;}
.sp-received{background:#eff6ff;color:#2563eb;border:1px solid #bfdbfe;}
.sp-diagnosis{background:#f5f3ff;color:#7c3aed;border:1px solid #ddd6fe;}
.sp-repair{background:#fffbeb;color:#d97706;border:1px solid #fde68a;}
.sp-ready{background:#ecfdf5;color:#059669;border:1px solid #a7f3d0;}
.sp-delivered{background:#f9fafb;color:#6b7280;border:1px solid #e5e7eb;}
.sp-cancelled{background:var(--red-bg);color:var(--red);border:1px solid #fecaca;}
.status-desc{font-size:.72rem;color:var(--t3);margin-top:.35rem;}

/* Stepper */
.stepper{padding:1.25rem 1.5rem 1.25rem;background:var(--surface2);display:flex;align-items:flex-start;}
.stp{display:flex;flex-direction:column;align-items:center;gap:.3rem;flex:1;position:relative;}
.stp-ball{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:700;transition:all .3s;flex-shrink:0;}
.done .stp-ball{background:var(--c);color:#fff;box-shadow:0 2px 8px var(--c)40;}
.active .stp-ball{background:var(--c);color:#fff;box-shadow:0 2px 12px var(--c)50;animation:pulse 2s infinite;}
.pending .stp-ball{background:#f3f4f6;color:#d1d5db;border:2px solid #e5e7eb;}
.stp-label{font-size:.52rem;font-weight:600;color:var(--t4);text-align:center;line-height:1.25;white-space:nowrap;}
.active .stp-label{color:var(--c);font-weight:700;}
.done .stp-label{color:var(--t3);}
.stp-bar{flex:1;height:2.5px;background:#e5e7eb;margin:13px 3px 0;border-radius:2px;overflow:hidden;}
.stp-bar .fill{height:100%;background:linear-gradient(90deg,var(--c),var(--c)cc);border-radius:2px;transition:width .6s ease;}

/* ── INFO GRID ── */
.info-grid{display:grid;grid-template-columns:1fr 1fr;gap:.6rem;margin-bottom:.6rem;}
.info-tile{background:var(--surface);border:1px solid var(--border);border-radius:18px;padding:1rem 1.1rem;box-shadow:var(--shadow-sm);transition:all .15s;}
.info-tile:hover{box-shadow:var(--shadow);border-color:var(--c)25;}
.tile-lbl{font-size:.58rem;font-weight:700;color:var(--t4);text-transform:uppercase;letter-spacing:.1em;margin-bottom:.3rem;}
.tile-val{font-size:.92rem;font-weight:800;color:var(--t2);}
.tile-val.accent{color:var(--c);}
.tile-val.green{color:var(--green);}

/* ── WARRANTY ── */
.warranty-tile{background:linear-gradient(135deg,#eff6ff,#f0f9ff);border:1.5px solid #bfdbfe;border-radius:18px;padding:.9rem 1.1rem;margin-bottom:.6rem;display:flex;align-items:center;gap:.75rem;box-shadow:0 2px 8px rgba(59,130,246,.08);}
.warranty-ico{width:40px;height:40px;border-radius:12px;background:#fff;border:1px solid #bfdbfe;display:flex;align-items:center;justify-content:center;font-size:1.2rem;flex-shrink:0;box-shadow:0 1px 4px rgba(59,130,246,.1);}
.warranty-title{font-size:.82rem;font-weight:800;color:#1d4ed8;margin-bottom:.12rem;}
.warranty-sub{font-size:.68rem;color:#3b82f6;}

/* ── TIMELINE ── */
.tl-card{background:var(--surface);border:1px solid var(--border);border-radius:20px;overflow:hidden;margin-bottom:.6rem;box-shadow:var(--shadow-sm);animation:fadeUp .65s ease;}
.tl-header{display:flex;align-items:center;justify-content:space-between;padding:.85rem 1.1rem;border-bottom:1px solid var(--border);}
.tl-header-left{display:flex;align-items:center;gap:.45rem;font-size:.78rem;font-weight:700;color:var(--t2);}
.tl-count{font-size:.6rem;background:var(--surface2);border:1px solid var(--border);border-radius:100px;padding:.1rem .45rem;color:var(--t4);}
.tl-list{padding:.25rem .5rem;}
.tl-item{display:flex;gap:.75rem;padding:.65rem .6rem;position:relative;}
.tl-item:not(:last-child)::after{content:'';position:absolute;left:23px;top:44px;bottom:-4px;width:1.5px;background:var(--border);}
.tl-dot{width:28px;height:28px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:.72rem;flex-shrink:0;}
.tl-body{flex:1;}
.tl-name{font-size:.82rem;font-weight:600;color:var(--t);margin-bottom:.05rem;}
.tl-sub{font-size:.72rem;color:var(--t3);line-height:1.5;}
.tl-bottom{display:flex;align-items:center;justify-content:space-between;margin-top:.18rem;}
.tl-time{font-size:.62rem;color:var(--t4);}
.tl-price{font-size:.72rem;font-weight:800;color:var(--c);}

/* ── COMPLAINT ── */
.complaint-card{background:var(--surface);border:1px solid var(--border);border-radius:18px;padding:1rem 1.1rem;margin-bottom:.6rem;box-shadow:var(--shadow-sm);animation:fadeUp .7s ease;}
.complaint-lbl{font-size:.58rem;font-weight:700;color:var(--t4);text-transform:uppercase;letter-spacing:.1em;margin-bottom:.45rem;}
.complaint-text{font-size:.82rem;color:var(--t2);line-height:1.7;}

/* ── ACTIONS ── */
.actions{display:grid;grid-template-columns:1fr 1fr;gap:.6rem;margin-top:.6rem;animation:fadeUp .8s ease;}
.act-btn{display:flex;align-items:center;justify-content:center;gap:.45rem;padding:.85rem;border-radius:16px;font-size:.78rem;font-weight:700;cursor:pointer;font-family:var(--f);border:none;transition:all .18s;letter-spacing:.01em;}
.act-btn:active{transform:scale(.97);}
.btn-refresh{background:var(--surface);border:1.5px solid var(--border);color:var(--t2);box-shadow:var(--shadow-sm);}
.btn-refresh:hover{background:var(--surface2);border-color:var(--border2);}
.btn-share{background:var(--c);color:#fff;box-shadow:0 4px 14px var(--c)35;}
.btn-share:hover{box-shadow:0 6px 20px var(--c)50;transform:translateY(-1px);}

/* ── FOOTER ── */
.portal-footer{text-align:center;padding:2.5rem 0 .5rem;font-size:.67rem;color:var(--t4);display:flex;align-items:center;justify-content:center;gap:.75rem;}
.footer-sep{width:3px;height:3px;border-radius:50%;background:var(--border2);}

@media(max-width:400px){
  .wrap{padding:1rem .85rem 3rem;}
  .search-hero{padding:2rem 1.5rem 1.25rem;}
  .search-body{padding:1.25rem 1.5rem 1.5rem;}
  .info-grid{grid-template-columns:1fr;}
  .device-name{font-size:1.1rem;}
}
</style>
</head>
<body>
<div class="wrap">

<!-- Topbar -->
<div class="topbar">
  <div class="brand">
    <?php
    $portalLogo = $store ? store_setting($store['store_id']??$storeId??0,'firm_logo','') : '';
    if($portalLogo): ?>
    <div class="brand-mark" style="background:#f5f5f7;border:1px solid #e5e5ea;padding:3px;">
      <img src="<?= h($portalLogo) ?>" style="width:100%;height:100%;object-fit:contain;border-radius:7px;">
    </div>
    <?php else: ?>
    <div class="brand-mark"><?= $store?mb_strtoupper(mb_substr($store['store_name'],0,1,'UTF-8'),'UTF-8'):'S' ?></div>
    <?php endif; ?>
    <div>
      <div class="brand-name"><?= $store?h($store['store_name']):'Servis Takip' ?></div>
      <div class="brand-sub">Servis Takip Portalı</div>
    </div>
  </div>
  <div class="live-badge"><div class="live-dot"></div> CANLI</div>
</div>

<?php if(!$order): ?>

<!-- Arama -->
<div class="search-card">
  <div class="search-hero">
    <div class="search-illo"><i class="ti ti-device-mobile-search"></i></div>
    <div class="search-title">Servis Sorgulama</div>
    <div class="search-sub">SMS ile gönderilen takip kodunuzu girerek<br>cihazınızın anlık durumunu öğrenin</div>
  </div>
  <div class="search-body">
    <div class="search-label">Takip Kodu</div>
    <form method="get" action="">
      <div class="search-field">
        <i class="ti ti-scan" style="color:var(--t4);font-size:1rem;flex-shrink:0;"></i>
        <input type="text" name="c" value="<?= h($code) ?>" placeholder="TT-2024-1234"
          autocomplete="off" autocapitalize="characters" spellcheck="false">
        <button type="submit" class="search-go"><i class="ti ti-arrow-right"></i> Sorgula</button>
      </div>
      <?php if($error): ?>
      <div class="err-box"><i class="ti ti-alert-circle"></i> <?= h($error) ?></div>
      <?php endif; ?>
    </form>
    <div class="search-tip">Takip kodunuz size SMS veya WhatsApp ile iletilmiştir<br>Yardım için servisimizi arayabilirsiniz</div>
  </div>
</div>

<?php else:
$st=$order['status'];
$stLabels=['received'=>'Teslim Alındı','diagnosis'=>'Teşhis','repair'=>'Onarımda','ready'=>'Teslime Hazır','delivered'=>'Teslim Edildi','cancelled'=>'İptal'];
$stIcons=['received'=>'ti-clipboard-check','diagnosis'=>'ti-stethoscope','repair'=>'ti-tool','ready'=>'ti-checks','delivered'=>'ti-star','cancelled'=>'ti-x'];
$stDescs=['received'=>'Cihazınız servisimize başarıyla teslim alındı.','diagnosis'=>'Cihazınız teknik inceleme aşamasında.','repair'=>'Cihazınız onarım sürecinde, tamamlanınca bilgi verilecek.','ready'=>'Cihazınız hazır! En kısa sürede uğrayabilirsiniz.','delivered'=>'Cihazınız başarıyla teslim edildi, sağlıklı kullanımlar!','cancelled'=>'Servis kaydı iptal edildi.'];
?>

<!-- Hazır Banner -->
<?php if($isReady): ?>
<div class="ready-banner">
  <div class="ready-icon">🎉</div>
  <div>
    <div class="ready-title">Cihazınız Teslime Hazır!</div>
    <div class="ready-sub">Onarım tamamlandı, sizi bekliyoruz.</div>
  </div>
</div>
<?php endif; ?>

<!-- Ana Kart -->
<div class="main-card">
  <div class="card-top">
    <div class="track-chip"><i class="ti ti-scan" style="font-size:.72rem;"></i> <?= h($order['tracking_code']) ?></div>
    <div class="device-name"><?= h($order['device_model']) ?></div>
    <div class="cust-name"><?= h($order['customer_name']) ?></div>
    <div class="status-pill sp-<?= $st ?>">
      <i class="ti <?= $stIcons[$st]??'ti-circle' ?>" style="font-size:.78rem;"></i>
      <?= $stLabels[$st]??$st ?>
    </div>
    <div class="status-desc"><?= $stDescs[$st]??'' ?></div>
  </div>

  <?php if(!$isCancelled): ?>
  <!-- Stepper -->
  <div class="stepper">
    <?php
    $steps=[
      [1,'received','Alındı','ti-clipboard-check'],
      [2,'diagnosis','Teşhis','ti-stethoscope'],
      [3,'repair','Onarım','ti-tool'],
      [4,'ready','Hazır','ti-checks'],
      [5,'delivered','Teslim','ti-star'],
    ];
    foreach($steps as $idx=>[$num,$sk,$sl,$si]):
      $done = $curStep > $num;
      $active = $curStep === $num;
      $cls = $done?'done':($active?'active':'pending');
      if($idx>0):
        $fillPct = $done ? 100 : 0;
    ?>
    <div class="stp-bar"><div class="fill" style="width:<?= $fillPct ?>%;"></div></div>
    <?php endif; ?>
    <div class="stp <?= $cls ?>">
      <div class="stp-ball">
        <?php if($done): ?><i class="ti ti-check" style="font-size:.8rem;"></i>
        <?php elseif($active): ?><i class="ti <?= $si ?>" style="font-size:.78rem;"></i>
        <?php else: ?><?= $num ?><?php endif; ?>
      </div>
      <div class="stp-label"><?= $sl ?></div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<!-- Info Tiles -->
<div class="info-grid">
  <div class="info-tile">
    <div class="tile-lbl">Giriş Tarihi</div>
    <div class="tile-val"><?= date('d.m.Y',strtotime($order['created_at'])) ?></div>
  </div>
  <?php if($isDelivered && $order['delivery_date']): ?>
  <div class="info-tile">
    <div class="tile-lbl">Teslim Tarihi</div>
    <div class="tile-val green"><?= date('d.m.Y',strtotime($order['delivery_date'])) ?></div>
  </div>
  <?php elseif($order['estimated_days']): ?>
  <div class="info-tile">
    <div class="tile-lbl">Tahmini Süre</div>
    <div class="tile-val accent"><?= (int)$order['estimated_days'] ?> İş Günü</div>
  </div>
  <?php else: ?>
  <div class="info-tile">
    <div class="tile-lbl">Durum</div>
    <div class="tile-val accent"><?= $stLabels[$st]??$st ?></div>
  </div>
  <?php endif; ?>

  <?php if($isDelivered && $order['service_fee']>0): ?>
  <div class="info-tile">
    <div class="tile-lbl">Servis Ücreti</div>
    <div class="tile-val green">₺<?= number_format((float)$order['service_fee'],0,'.','.') ?></div>
  </div>
  <?php elseif(!$isDelivered && $order['estimated_cost']>0): ?>
  <div class="info-tile">
    <div class="tile-lbl">Tahmini Ücret</div>
    <div class="tile-val accent">₺<?= number_format((float)$order['estimated_cost'],0,'.','.') ?></div>
  </div>
  <?php endif; ?>

  <?php if($order['device_imei']): ?>
  <div class="info-tile">
    <div class="tile-lbl">IMEI</div>
    <div class="tile-val" style="font-family:monospace;font-size:.78rem;letter-spacing:.04em;"><?= h(substr($order['device_imei'],0,6)) ?>•••••••••</div>
  </div>
  <?php endif; ?>
</div>

<!-- Garanti -->
<?php if($isDelivered && (int)$order['warranty_days']>0):
  $wEnd=strtotime('+'.(int)$order['warranty_days'].' days',strtotime($order['delivery_date']));
  $wLeft=(int)ceil(($wEnd-time())/86400);
?>
<div class="warranty-tile">
  <div class="warranty-ico">🛡️</div>
  <div>
    <div class="warranty-title"><?= $wLeft>0?'Garanti '.$wLeft.' Gün Kaldı':'Garanti Süresi Doldu' ?></div>
    <div class="warranty-sub"><?= (int)$order['warranty_days'] ?> günlük garanti · Bitiş: <?= date('d.m.Y',$wEnd) ?></div>
  </div>
</div>
<?php endif; ?>

<!-- Timeline -->
<?php if($logs): ?>
<div class="tl-card">
  <div class="tl-header">
    <div class="tl-header-left">
      <i class="ti ti-timeline" style="color:var(--c);font-size:.9rem;"></i>
      İşlem Geçmişi
    </div>
    <div class="tl-count"><?= count($logs) ?> kayıt</div>
  </div>
  <div class="tl-list">
    <?php
    $tlMeta=['islem'=>['ti-tool','#eff6ff','#2563eb'],'parca'=>['ti-package','#ecfdf5','#059669'],'durum'=>['ti-flag','#fffbeb','#d97706'],'odeme'=>['ti-credit-card','#f5f3ff','#7c3aed']];
    foreach($logs as $log):
      [$ico,$bg,$clr]=$tlMeta[$log['log_type']]??['ti-circle','#f9fafb','#9ca3af'];
      $price=(float)($log['unit_price']??0)*max(1,(int)($log['quantity']??1));
      $showP=in_array($log['log_type'],['islem','parca'])&&$price>0;
      $name=$log['part_name']?:($log['description']??'İşlem');
    ?>
    <div class="tl-item">
      <div class="tl-dot" style="background:<?= $bg ?>;color:<?= $clr ?>;border:1px solid <?= $clr ?>30;">
        <i class="ti <?= $ico ?>"></i>
      </div>
      <div class="tl-body">
        <div class="tl-name"><?= h($name) ?></div>
        <?php if($log['description']&&$log['part_name']): ?>
        <div class="tl-sub"><?= h($log['description']) ?></div>
        <?php endif; ?>
        <div class="tl-bottom">
          <div class="tl-time"><?= tAgo($log['created_at']) ?></div>
          <?php if($showP): ?><div class="tl-price">₺<?= number_format($price,0,'.','.') ?></div><?php endif; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<!-- Şikayet -->
<?php if($order['complaint']): ?>
<div class="complaint-card">
  <div class="complaint-lbl">Bildirilen Arıza</div>
  <div class="complaint-text"><?= nl2br(h($order['complaint'])) ?></div>
</div>
<?php endif; ?>

<!-- Actions -->
<div class="actions">
  <button class="act-btn btn-refresh" onclick="location.reload()">
    <i class="ti ti-refresh"></i> Yenile
  </button>
  <button class="act-btn btn-share"
    onclick="if(navigator.share){navigator.share({title:'Servis Takip',url:location.href});}else{navigator.clipboard.writeText(location.href);this.innerHTML='<i class=\'ti ti-check\'></i> Kopyalandı!';setTimeout(()=>this.innerHTML='<i class=\'ti ti-share\'></i> Paylaş',2000);}">
    <i class="ti ti-share"></i> Paylaş
  </button>
</div>

<?php endif; ?>

<!-- Footer -->
<div class="portal-footer">
  <span><?= $store?h($store['store_name']):'Teknotel' ?></span>
  <div class="footer-sep"></div>
  <span>Servis Takip</span>
  <div class="footer-sep"></div>
  <span><?= date('Y') ?></span>
</div>

</div>
</body>
</html>
