<?php
require_once __DIR__.'/../../core/db.php';
require_once __DIR__.'/../../core/auth.php';
require_store_login($storeId);

$pageTitle = 'Dashboard';
$pdo = db();

// Kolon güvenliği
try {
    $pdo->exec("ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS service_fee DECIMAL(10,2) DEFAULT 0");
    $pdo->exec("ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS delivery_date TIMESTAMP NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS technician_name VARCHAR(100) DEFAULT ''");
} catch(Exception $e){}

// ── Veriler ───────────────────────────────────────────────
// Bugün
$todayActive   = (int)$pdo->query("SELECT COUNT(*) FROM nx_work_orders WHERE store_id=$storeId AND status IN ('received','diagnosis','repair')")->fetchColumn();
$todayReady    = (int)$pdo->query("SELECT COUNT(*) FROM nx_work_orders WHERE store_id=$storeId AND status='ready'")->fetchColumn();
$todayIn       = (int)$pdo->query("SELECT COUNT(*) FROM nx_work_orders WHERE store_id=$storeId AND DATE(created_at)=CURDATE()")->fetchColumn();
$todayOut      = (int)$pdo->query("SELECT COUNT(*) FROM nx_work_orders WHERE store_id=$storeId AND status='delivered' AND DATE(delivery_date)=CURDATE()")->fetchColumn();
$todayRevenue  = (float)$pdo->query("SELECT COALESCE(SUM(service_fee),0) FROM nx_work_orders WHERE store_id=$storeId AND status='delivered' AND DATE(delivery_date)=CURDATE()")->fetchColumn();

// Bu ay
$monthRevenue  = (float)$pdo->query("SELECT COALESCE(SUM(service_fee),0) FROM nx_work_orders WHERE store_id=$storeId AND status='delivered' AND MONTH(delivery_date)=MONTH(NOW()) AND YEAR(delivery_date)=YEAR(NOW())")->fetchColumn();
$monthOrders   = (int)$pdo->query("SELECT COUNT(*) FROM nx_work_orders WHERE store_id=$storeId AND MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())")->fetchColumn();
$monthNew      = (int)$pdo->query("SELECT COUNT(*) FROM nx_customers WHERE store_id=$storeId AND MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())")->fetchColumn();

// Geçen ay karşılaştırma
$prevRevenue   = (float)$pdo->query("SELECT COALESCE(SUM(service_fee),0) FROM nx_work_orders WHERE store_id=$storeId AND status='delivered' AND MONTH(delivery_date)=MONTH(NOW()-INTERVAL 1 MONTH) AND YEAR(delivery_date)=YEAR(NOW()-INTERVAL 1 MONTH)")->fetchColumn();
$prevOrders    = (int)$pdo->query("SELECT COUNT(*) FROM nx_work_orders WHERE store_id=$storeId AND MONTH(created_at)=MONTH(NOW()-INTERVAL 1 MONTH) AND YEAR(created_at)=YEAR(NOW()-INTERVAL 1 MONTH)")->fetchColumn();

// Toplam
$totalCusts    = (int)$pdo->query("SELECT COUNT(*) FROM nx_customers WHERE store_id=$storeId")->fetchColumn();
$totalDevices  = (int)$pdo->query("SELECT COUNT(*) FROM nx_devices WHERE store_id=$storeId")->fetchColumn();

// Son servisler
$recentOrders  = $pdo->query("SELECT * FROM nx_work_orders WHERE store_id=$storeId ORDER BY created_at DESC LIMIT 8")->fetchAll();

// Teslime hazır
$readyOrders   = $pdo->query("SELECT * FROM nx_work_orders WHERE store_id=$storeId AND status='ready' ORDER BY updated_at ASC LIMIT 5")->fetchAll();

// Teknisyen performansı (bu ay)
$techPerf = $pdo->query("SELECT technician_name,
    COUNT(*) as total,
    SUM(CASE WHEN status='delivered' THEN 1 ELSE 0 END) as completed,
    COALESCE(SUM(CASE WHEN status='delivered' THEN service_fee ELSE 0 END),0) as revenue
    FROM nx_work_orders WHERE store_id=$storeId AND MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW()) AND technician_name!=''
    GROUP BY technician_name ORDER BY revenue DESC LIMIT 5")->fetchAll();

// Son 7 gün gelir
$last7 = [];
for($i=6;$i>=0;$i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $rev = (float)$pdo->query("SELECT COALESCE(SUM(service_fee),0) FROM nx_work_orders WHERE store_id=$storeId AND status='delivered' AND DATE(delivery_date)='$date'")->fetchColumn();
    $last7[] = ['date'=>$date,'label'=>date('D',strtotime($date)),'rev'=>$rev];
}
$maxRev7 = max(array_column($last7,'rev')?:[1]);

// Doğum günleri (bugün)
$birthdays = $pdo->query("SELECT name,phone,birth_date FROM nx_customers WHERE store_id=$storeId AND birth_date IS NOT NULL AND DATE_FORMAT(birth_date,'%m-%d')=DATE_FORMAT(NOW(),'%m-%d') ORDER BY name LIMIT 5")->fetchAll();

// WA şablonları
$waTpls = $pdo->query("SELECT * FROM nx_wa_templates WHERE store_id=$storeId AND is_active=1 ORDER BY sort_order,id")->fetchAll();

$stLbl=['received'=>'Teslim Alındı','diagnosis'=>'Teşhis','repair'=>'Onarımda','ready'=>'Hazır','delivered'=>'Teslim Edildi','cancelled'=>'İptal'];
$stCls=['received'=>'s-received','diagnosis'=>'s-diagnosis','repair'=>'s-repair','ready'=>'s-ready','delivered'=>'s-delivered','cancelled'=>'s-cancelled'];

function changePct($cur,$prev):string{if(!$prev)return $cur>0?'+100%':'—';$p=round(($cur-$prev)/$prev*100,1);return($p>=0?'+':'').$p.'%';}
function changeDir($cur,$prev):bool{return $cur>=$prev;}

$h = (int)date('H');
$greeting = $h < 12 ? 'Günaydın' : ($h < 18 ? 'İyi günler' : 'İyi akşamlar');

include __DIR__.'/../layout/header.php';
?>

<style>
/* KPI Kartlar */
.kpi-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:.85rem;margin-bottom:1.25rem;}
.kpi-card{background:var(--surface);border:1px solid var(--border);border-radius:14px;padding:1.1rem 1.2rem;position:relative;overflow:hidden;transition:all .18s;}
.kpi-card:hover{border-color:var(--border2);box-shadow:0 4px 16px rgba(0,0,0,.07);transform:translateY(-1px);}
.kpi-card::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;border-radius:14px 14px 0 0;}
.kpi-icon{width:38px;height:38px;border-radius:11px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;margin-bottom:.75rem;}
.kpi-val{font-size:1.65rem;font-weight:800;letter-spacing:-.05em;line-height:1;margin-bottom:.2rem;}
.kpi-lbl{font-size:.7rem;color:var(--t3);font-weight:500;}
.kpi-change{display:inline-flex;align-items:center;gap:.2rem;font-size:.65rem;font-weight:700;margin-top:.45rem;padding:.18rem .5rem;border-radius:100px;}
.kpi-change.up{background:var(--green-dim);color:var(--green);}
.kpi-change.down{background:rgba(239,68,68,.1);color:var(--red);}
.kpi-change.neutral{background:var(--bg);color:var(--t4);}

/* Bugün özeti barı */
.today-bar{display:grid;grid-template-columns:repeat(4,1fr);gap:.65rem;margin-bottom:1.25rem;}
.today-item{background:var(--surface);border:1px solid var(--border);border-radius:11px;padding:.75rem 1rem;display:flex;align-items:center;gap:.75rem;cursor:pointer;transition:all .15s;text-decoration:none;}
.today-item:hover{border-color:var(--border2);background:var(--bg);}
.today-item-ico{width:34px;height:34px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:1rem;flex-shrink:0;}
.today-item-val{font-size:1.1rem;font-weight:800;letter-spacing:-.03em;}
.today-item-lbl{font-size:.65rem;color:var(--t3);}

/* Gelir Grafiği */
.chart-wrap{height:90px;display:flex;align-items:flex-end;gap:6px;padding:0 2px;}
.chart-bar-col{flex:1;display:flex;flex-direction:column;align-items:center;gap:4px;}
.chart-bar-fill{width:100%;border-radius:5px 5px 0 0;transition:height .6s cubic-bezier(.22,1,.36,1);min-height:3px;cursor:pointer;position:relative;}
.chart-bar-fill:hover{opacity:.85;}
.chart-bar-lbl{font-size:.6rem;color:var(--t4);}
.chart-tooltip{position:absolute;bottom:105%;left:50%;transform:translateX(-50%);background:var(--t);color:var(--surface);padding:.25rem .55rem;border-radius:6px;font-size:.65rem;white-space:nowrap;pointer-events:none;opacity:0;transition:opacity .15s;}
.chart-bar-fill:hover .chart-tooltip{opacity:1;}

/* Servis kartları (küçük) */
.order-item{display:flex;align-items:center;gap:.75rem;padding:.6rem 0;border-bottom:1px solid var(--border);cursor:pointer;transition:all .12s;}
.order-item:last-child{border-bottom:none;}
.order-item:hover{background:var(--bg);margin:0 -.5rem;padding:.6rem .5rem;border-radius:8px;border-color:transparent;}
.order-av{width:34px;height:34px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:.85rem;font-weight:700;color:#fff;flex-shrink:0;}

/* Ready card */
.ready-item{display:flex;align-items:center;gap:.75rem;padding:.65rem .9rem;background:var(--surface);border:1px solid var(--border);border-radius:10px;margin-bottom:.4rem;transition:all .15s;}
.ready-item:hover{border-color:var(--green);box-shadow:0 2px 8px rgba(34,197,94,.1);}
.ready-pulse{width:8px;height:8px;border-radius:50%;background:var(--green);animation:pulse 2s infinite;flex-shrink:0;}
@keyframes pulse{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.5;transform:scale(1.4)}}

/* Sektörler */
.section-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:.75rem;}
.section-title{font-size:.82rem;font-weight:700;}
.section-link{font-size:.72rem;color:var(--store-color);text-decoration:none;}
.section-link:hover{text-decoration:underline;}

/* Doğum günü */
.birthday-card{background:linear-gradient(135deg,rgba(245,158,11,.08),rgba(245,158,11,.03));border:1px solid rgba(245,158,11,.25);border-radius:12px;padding:.9rem 1.1rem;}

/* Hızlı aksiyonlar */
.quick-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:.5rem;}
.quick-btn{display:flex;align-items:center;gap:.6rem;padding:.75rem .9rem;background:var(--surface);border:1px solid var(--border);border-radius:11px;cursor:pointer;transition:all .15s;text-decoration:none;font-size:.8rem;font-weight:500;color:var(--t);}
.quick-btn:hover{border-color:var(--store-color);background:var(--blue-dim);color:var(--store-color);}
.quick-btn-ico{width:30px;height:30px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:.88rem;flex-shrink:0;}

/* Teknisyen */
.tech-row{display:flex;align-items:center;gap:.65rem;padding:.5rem 0;border-bottom:1px solid var(--border);}
.tech-row:last-child{border-bottom:none;}
.tech-av{width:30px;height:30px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:.75rem;font-weight:700;color:#fff;flex-shrink:0;}
.tech-bar{height:5px;border-radius:100px;overflow:hidden;background:var(--bg);flex:1;}
.tech-bar-fill{height:100%;border-radius:100px;background:var(--store-color);transition:width .6s cubic-bezier(.22,1,.36,1);}

#toast{position:fixed;top:68px;right:20px;z-index:9999;padding:.65rem 1.1rem;border-radius:10px;font-size:.78rem;font-weight:500;display:none;box-shadow:0 4px 16px rgba(0,0,0,.1);}
#toast.success{background:var(--green);color:#fff;}
#toast.error{background:var(--red);color:#fff;}

@keyframes spin{to{transform:rotate(360deg)}}
.spin{animation:spin 1s linear infinite;display:inline-block;}
</style>

<div id="toast"></div>

<!-- Karşılama -->
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.25rem;flex-wrap:wrap;gap:.75rem;">
  <div>
    <div style="font-size:1.2rem;font-weight:800;letter-spacing:-.02em;"><?= $greeting ?>, <?= h(explode(' ',$_SESSION['user_name']??'')[0]) ?> 👋</div>
    <div style="font-size:.78rem;color:var(--t3);margin-top:.2rem;"><?= date('d F Y, l') ?> · <?= h($store['name']) ?></div>
  </div>
  <?php if($birthdays): ?>
  <div style="display:flex;align-items:center;gap:.5rem;background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.25);border-radius:100px;padding:.45rem 1rem;font-size:.78rem;color:#d97706;">
    🎂 Bugün <?= count($birthdays) ?> müşterinin doğum günü!
    <button id="btnBdayWA" class="btn btn-sm" style="background:#d97706;color:#fff;border:none;font-size:.68rem;padding:.2rem .55rem;border-radius:6px;">WA Gönder</button>
  </div>
  <?php endif; ?>
</div>

<!-- KPI Kartlar -->
<div class="kpi-grid">
  <?php
  $kpis = [
    ['label'=>'Bu Ay Gelir','val'=>'₺'.number_format($monthRevenue,0,',','.'),'icon'=>'💰','color'=>'#22c55e','bg'=>'var(--green-dim)',
     'change'=>changePct($monthRevenue,$prevRevenue),'up'=>changeDir($monthRevenue,$prevRevenue),'sub'=>'Geçen aya göre'],
    ['label'=>'Bu Ay Servis','val'=>$monthOrders,'icon'=>'🔧','color'=>'var(--store-color)','bg'=>'var(--blue-dim)',
     'change'=>changePct($monthOrders,$prevOrders),'up'=>changeDir($monthOrders,$prevOrders),'sub'=>'Geçen aya göre'],
    ['label'=>'Toplam Müşteri','val'=>number_format($totalCusts),'icon'=>'👥','color'=>'#6366f1','bg'=>'rgba(99,102,241,.1)',
     'change'=>'+'.$monthNew.' bu ay','up'=>true,'sub'=>'Yeni kayıt'],
    ['label'=>'Teslime Hazır','val'=>$todayReady,'icon'=>'✅','color'=>'#f59e0b','bg'=>'rgba(245,158,11,.1)',
     'change'=>$todayReady>0?$todayReady.' cihaz bekliyor':'Hazır bekleyen yok','up'=>false,'sub'=>'Müşteri bildirilsin'],
  ];
  $borderColors=['#22c55e','var(--store-color)','#6366f1','#f59e0b'];
  foreach($kpis as $i=>$k): ?>
  <div class="kpi-card" style="--bc:<?= $borderColors[$i] ?>;" onclick="location.href='<?= BASE ?>/<?= h($slug) ?>/<?= $i===3?'tracking':'reports' ?>'">
    <div style="position:absolute;top:0;left:0;right:0;height:3px;background:<?= $borderColors[$i] ?>;border-radius:14px 14px 0 0;"></div>
    <div class="kpi-icon" style="background:<?= $k['bg'] ?>;"><?= $k['icon'] ?></div>
    <div class="kpi-val"><?= $k['val'] ?></div>
    <div class="kpi-lbl"><?= $k['label'] ?></div>
    <div class="kpi-change <?= $k['up']?'up':'neutral' ?>">
      <?= $k['up']?'↑':'→' ?> <?= $k['change'] ?>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Bugün Özeti -->
<div class="today-bar">
  <a class="today-item" href="<?= BASE ?>/<?= h($slug) ?>/tracking">
    <div class="today-item-ico" style="background:rgba(245,158,11,.1);">🔧</div>
    <div><div class="today-item-val"><?= $todayActive ?></div><div class="today-item-lbl">Aktif Onarım</div></div>
  </a>
  <a class="today-item" href="<?= BASE ?>/<?= h($slug) ?>/workorder">
    <div class="today-item-ico" style="background:var(--blue-dim);">📥</div>
    <div><div class="today-item-val"><?= $todayIn ?></div><div class="today-item-lbl">Bugün Giren</div></div>
  </a>
  <a class="today-item" href="<?= BASE ?>/<?= h($slug) ?>/tracking?status=delivered">
    <div class="today-item-ico" style="background:var(--green-dim);">📤</div>
    <div><div class="today-item-val"><?= $todayOut ?></div><div class="today-item-lbl">Bugün Teslim</div></div>
  </a>
  <a class="today-item" href="<?= BASE ?>/<?= h($slug) ?>/reports">
    <div class="today-item-ico" style="background:var(--green-dim);">💵</div>
    <div><div class="today-item-val" style="color:var(--green);font-size:.95rem;">₺<?= number_format($todayRevenue,0,',','.') ?></div><div class="today-item-lbl">Bugün Gelir</div></div>
  </a>
</div>

<!-- Ana İçerik Grid -->
<div style="display:grid;grid-template-columns:1fr 340px;gap:1rem;">

<!-- SOL KOLON -->
<div style="display:flex;flex-direction:column;gap:1rem;">

  <!-- Gelir Grafiği -->
  <div class="card" style="padding:1.25rem;">
    <div class="section-head">
      <div>
        <div class="section-title">Son 7 Gün Gelir</div>
        <div style="font-size:.7rem;color:var(--t3);margin-top:.15rem;">Günlük teslim geliri</div>
      </div>
      <div style="text-align:right;">
        <div style="font-size:1rem;font-weight:700;color:var(--green);">₺<?= number_format(array_sum(array_column($last7,'rev')),0,',','.') ?></div>
        <div style="font-size:.65rem;color:var(--t4);">7 günlük toplam</div>
      </div>
    </div>
    <div class="chart-wrap">
      <?php foreach($last7 as $day):
        $h = $maxRev7>0 ? max(4,round($day['rev']/$maxRev7*100)) : 4;
        $isToday = $day['date']===date('Y-m-d');
        $clr = $isToday?'var(--store-color)':($day['rev']>0?'rgba(0,113,227,.35)':'var(--border)');
      ?>
      <div class="chart-bar-col">
        <div class="chart-bar-fill" style="height:<?= $h ?>%;background:<?= $clr ?>;">
          <?php if($day['rev']>0): ?>
          <div class="chart-tooltip">₺<?= number_format($day['rev'],0,',','.') ?></div>
          <?php endif; ?>
        </div>
        <div class="chart-bar-lbl" style="<?= $isToday?'color:var(--store-color);font-weight:600;':'' ?>"><?= $day['label'] ?></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Son Servisler + Teknisyen -->
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">

    <!-- Son Servisler -->
    <div class="card" style="padding:1.1rem 1.25rem;">
      <div class="section-head">
        <div class="section-title">Son Servisler</div>
        <a href="<?= BASE ?>/<?= h($slug) ?>/tracking" class="section-link">Tümü →</a>
      </div>
      <?php
      $colors=['#0071e3','#22c55e','#f59e0b','#ef4444','#6366f1','#06b6d4','#f97316','#ec4899'];
      foreach($recentOrders as $r):
        $c=$colors[abs(crc32($r['customer_name']))%count($colors)];
        $fl=mb_strtoupper(mb_substr($r['customer_name'],0,1,'UTF-8'),'UTF-8');
      ?>
      <a href="<?= BASE ?>/<?= h($slug) ?>/tracking?view=<?= $r['id'] ?>" class="order-item" style="text-decoration:none;color:inherit;">
        <div class="order-av" style="background:<?= $c ?>;"><?= $fl ?></div>
        <div style="flex:1;min-width:0;">
          <div style="font-size:.8rem;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= h($r['customer_name']) ?></div>
          <div style="font-size:.7rem;color:var(--t3);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= h($r['device_model']) ?></div>
        </div>
        <div style="text-align:right;flex-shrink:0;">
          <span class="badge <?= $stCls[$r['status']]??'badge-gray' ?>" style="font-size:.6rem;"><?= $stLbl[$r['status']]??$r['status'] ?></span>
          <div style="font-size:.62rem;color:var(--t4);margin-top:.2rem;"><?= date('d.m H:i',strtotime($r['created_at'])) ?></div>
        </div>
      </a>
      <?php endforeach; ?>
      <?php if(!$recentOrders): ?>
      <div style="text-align:center;padding:2rem;color:var(--t4);font-size:.8rem;">Henüz servis kaydı yok</div>
      <?php endif; ?>
    </div>

    <!-- Teknisyen Performansı -->
    <div class="card" style="padding:1.1rem 1.25rem;">
      <div class="section-head">
        <div class="section-title">Teknisyen (Bu Ay)</div>
        <a href="<?= BASE ?>/<?= h($slug) ?>/reports" class="section-link">Rapor →</a>
      </div>
      <?php if($techPerf):
        $maxRev=max(array_column($techPerf,'revenue')?:[1]);
        $techColors=['#0071e3','#22c55e','#f59e0b','#6366f1','#ef4444'];
        foreach($techPerf as $i=>$t):
          $pct=$maxRev>0?round($t['revenue']/$maxRev*100):0;
          $tc=$techColors[$i%count($techColors)];
      ?>
      <div class="tech-row">
        <div class="tech-av" style="background:<?= $tc ?>;"><?= mb_strtoupper(mb_substr($t['technician_name'],0,1,'UTF-8'),'UTF-8') ?></div>
        <div style="flex:1;min-width:0;">
          <div style="display:flex;justify-content:space-between;font-size:.75rem;margin-bottom:.3rem;">
            <span style="font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:90px;"><?= h($t['technician_name']) ?></span>
            <span style="color:var(--green);font-weight:700;font-family:var(--fm);flex-shrink:0;">₺<?= number_format($t['revenue'],0,',','.') ?></span>
          </div>
          <div class="tech-bar"><div class="tech-bar-fill" style="width:<?= $pct ?>%;background:<?= $tc ?>;"></div></div>
          <div style="font-size:.62rem;color:var(--t4);margin-top:.2rem;"><?= $t['completed'] ?>/<?= $t['total'] ?> tamamlandı</div>
        </div>
      </div>
      <?php endforeach; ?>
      <?php else: ?>
      <div style="text-align:center;padding:2rem;color:var(--t4);font-size:.8rem;">Bu ay teknisyen verisi yok</div>
      <?php endif; ?>
    </div>

  </div>
</div>

<!-- SAĞ KOLON -->
<div style="display:flex;flex-direction:column;gap:1rem;">

  <!-- Hızlı Aksiyonlar -->
  <div class="card" style="padding:1.1rem 1.25rem;">
    <div class="section-head" style="margin-bottom:.65rem;">
      <div class="section-title">Hızlı İşlemler</div>
    </div>
    <div class="quick-grid">
      <a href="<?= BASE ?>/<?= h($slug) ?>/workorder" class="quick-btn">
        <div class="quick-btn-ico" style="background:var(--blue-dim);">📋</div>
        <span>Yeni Servis</span>
      </a>
      <a href="<?= BASE ?>/<?= h($slug) ?>/customers" class="quick-btn">
        <div class="quick-btn-ico" style="background:rgba(99,102,241,.1);">👤</div>
        <span>Müşteri Ekle</span>
      </a>
      <a href="<?= BASE ?>/<?= h($slug) ?>/tracking" class="quick-btn">
        <div class="quick-btn-ico" style="background:rgba(245,158,11,.1);">📊</div>
        <span>Servis Takip</span>
      </a>
      <a href="<?= BASE ?>/<?= h($slug) ?>/devices" class="quick-btn">
        <div class="quick-btn-ico" style="background:rgba(34,197,94,.1);">📱</div>
        <span>Cihaz Ekle</span>
      </a>
    </div>
  </div>

  <!-- Teslime Hazır -->
  <?php if($readyOrders): ?>
  <div class="card" style="padding:1.1rem 1.25rem;">
    <div class="section-head">
      <div style="display:flex;align-items:center;gap:.5rem;">
        <div class="ready-pulse"></div>
        <div class="section-title">Teslime Hazır</div>
        <span style="font-size:.65rem;background:var(--green-dim);color:var(--green);padding:.12rem .45rem;border-radius:100px;font-weight:700;"><?= count($readyOrders) ?></span>
      </div>
      <a href="<?= BASE ?>/<?= h($slug) ?>/tracking" class="section-link">Tümü →</a>
    </div>
    <?php foreach($readyOrders as $r): ?>
    <div class="ready-item">
      <div class="ready-pulse" style="margin-left:0;"></div>
      <div style="flex:1;min-width:0;">
        <div style="font-size:.8rem;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= h($r['customer_name']) ?></div>
        <div style="font-size:.7rem;color:var(--t3);"><?= h($r['device_model']) ?></div>
      </div>
      <div style="display:flex;gap:.3rem;flex-shrink:0;">
        <?php if($r['customer_phone']??''): ?>
        <a href="https://wa.me/90<?= preg_replace('/\D/','',$r['customer_phone']) ?>" target="_blank" class="btn btn-sm" style="background:#25d366;color:#fff;border:none;padding:.25rem .45rem;font-size:.68rem;">
          <i class="ti ti-brand-whatsapp"></i>
        </a>
        <?php endif; ?>
        <a href="<?= BASE ?>/<?= h($slug) ?>/tracking?view=<?= $r['id'] ?>" class="btn btn-ghost btn-sm" style="padding:.25rem .45rem;font-size:.68rem;">
          <i class="ti ti-arrow-right"></i>
        </a>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- Doğum Günleri -->
  <?php if($birthdays): ?>
  <div class="birthday-card">
    <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:.75rem;">
      <span style="font-size:1.2rem;">🎂</span>
      <div>
        <div style="font-size:.82rem;font-weight:700;color:#d97706;">Bugün Doğum Günü</div>
        <div style="font-size:.68rem;color:#b45309;"><?= count($birthdays) ?> müşteri</div>
      </div>
    </div>
    <?php foreach($birthdays as $bd): ?>
    <div style="display:flex;align-items:center;justify-content:space-between;padding:.4rem 0;border-bottom:1px solid rgba(245,158,11,.15);">
      <div>
        <div style="font-size:.8rem;font-weight:600;"><?= h($bd['name']) ?></div>
        <?php if($bd['phone']): ?><div style="font-size:.68rem;color:#b45309;font-family:var(--fm);"><?= h($bd['phone']) ?></div><?php endif; ?>
      </div>
      <?php if($bd['phone']): ?>
      <a href="https://wa.me/90<?= preg_replace('/\D/','',$bd['phone']) ?>?text=<?= urlencode('🎂 Doğum gününüz kutlu olsun! '.h($store['name'])) ?>" target="_blank" class="btn btn-sm" style="background:#25d366;color:#fff;border:none;padding:.25rem .5rem;font-size:.68rem;">
        <i class="ti ti-brand-whatsapp"></i>
      </a>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- Sistem Durumu -->
  <div class="card" style="padding:1rem 1.25rem;">
    <div class="section-title" style="margin-bottom:.75rem;">Sistem Durumu</div>
    <?php
    $statusItems=[
        ['Toplam Müşteri',$totalCusts.' kayıt','#22c55e'],
        ['Toplam Cihaz',$totalDevices.' cihaz','#0071e3'],
        ['Aktif Onarım',$todayActive.' servis','#f59e0b'],
        ['PHP Versiyon',PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION,'#6366f1'],
    ];
    foreach($statusItems as [$lbl,$val,$clr]):
    ?>
    <div style="display:flex;align-items:center;justify-content:space-between;padding:.38rem 0;border-bottom:1px solid var(--border);font-size:.78rem;">
      <span style="color:var(--t3);"><?= $lbl ?></span>
      <span style="font-weight:600;color:<?= $clr ?>;"><?= $val ?></span>
    </div>
    <?php endforeach; ?>
  </div>

</div>
</div>

<script>
const SLUG_DB='<?= h($slug) ?>';
const BASE_DB='<?= BASE ?>';
const BDAYS=b64DecodeUTF8('<?= base64_encode(json_encode($birthdays,JSON_UNESCAPED_UNICODE)) ?>');
const WA_TPLS=b64DecodeUTF8('<?= base64_encode(json_encode($waTpls,JSON_UNESCAPED_UNICODE)) ?>');
const FIRM='<?= addslashes($store["name"]) ?>';

function toast(msg,type='success'){const t=document.getElementById('toast');t.textContent=msg;t.className=type;t.style.display='block';clearTimeout(t._t);t._t=setTimeout(()=>t.style.display='none',3000);}

document.addEventListener('DOMContentLoaded',function(){
  // Doğum günü WA
  const bdBtn=document.getElementById('btnBdayWA');
  if(bdBtn) bdBtn.addEventListener('click',()=>{
    BDAYS.forEach((bd,i)=>{
      if(!bd.phone)return;
      setTimeout(()=>{
        const msg='🎂 '+bd.name+' Hanım/Bey, doğum gününüz kutlu olsun! Sizinle çalışmaktan mutluluk duyuyoruz. '+FIRM;
        let p=(bd.phone||'').replace(/\D/g,'');if(p.startsWith('0'))p='90'+p.slice(1);if(!p.startsWith('90'))p='90'+p;
        window.open('https://wa.me/'+p+'?text='+encodeURIComponent(msg),'_blank');
      },i*600);
    });
    toast('WA sekmeleri açılıyor...');
  });
});
</script>

<?php include __DIR__.'/../layout/footer.php'; ?>
