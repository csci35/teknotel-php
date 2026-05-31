<?php
ini_set('display_errors','1');
error_reporting(E_ALL);
require_once __DIR__.'/../../core/db.php';
require_once __DIR__.'/../../core/auth.php';
require_store_login($storeId);

if (!in_array($_SESSION['role'],['manager','superadmin'])) {
    header('Location: '.BASE."/$slug/dashboard"); exit;
}

$pageTitle = 'Raporlar';
$pdo = db();

// Kolon güvenliği
foreach([
    "ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS delivery_date TIMESTAMP NULL DEFAULT NULL",
    "ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS service_fee DECIMAL(10,2) DEFAULT 0",
    "ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS payment_method VARCHAR(50) DEFAULT NULL",
    "ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS technician_name VARCHAR(100) DEFAULT ''",
    "ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS kdv_rate DECIMAL(5,2) DEFAULT 0",
] as $sql){ try{$pdo->exec($sql);}catch(Exception $e){} }

// Donem filtresi
$period   = preg_replace('/[^a-z]/', '', $_GET['period'] ?? 'month');
$dateFrom = preg_replace('/[^0-9\-]/', '', $_GET['from'] ?? '');
$dateTo   = preg_replace('/[^0-9\-]/', '', $_GET['to']   ?? '');

if ($period === 'week') {
    $from = date('Y-m-d', strtotime('-6 days'));
    $to   = date('Y-m-d');
    $label = 'Son 7 Gun';
} elseif ($period === 'quarter') {
    $from = date('Y-m-d', strtotime('-89 days'));
    $to   = date('Y-m-d');
    $label = 'Son 90 Gun';
} elseif ($period === 'year') {
    $from = date('Y-01-01');
    $to   = date('Y-12-31');
    $label = date('Y').' Yili';
} elseif ($period === 'custom' && $dateFrom && $dateTo) {
    $from  = $dateFrom;
    $to    = $dateTo;
    $label = $from.' - '.$to;
} else {
    $from = date('Y-m-01');
    $to   = date('Y-m-d');
    $label = date('Y-m');
}

// KPI
try {
    $kpi = $pdo->query("SELECT
        COUNT(*) AS total_orders,
        SUM(CASE WHEN status='delivered' THEN 1 ELSE 0 END) AS delivered,
        COALESCE(SUM(CASE WHEN status='delivered' THEN service_fee ELSE 0 END),0) AS revenue,
        SUM(CASE WHEN status='cancelled' THEN 1 ELSE 0 END) AS cancelled,
        AVG(CASE WHEN status='delivered' AND delivery_date IS NOT NULL THEN DATEDIFF(delivery_date,created_at) ELSE NULL END) AS avg_days,
        AVG(CASE WHEN status='delivered' THEN service_fee ELSE NULL END) AS avg_fee
        FROM nx_work_orders WHERE store_id=$storeId
        AND DATE(created_at) BETWEEN '$from' AND '$to'")->fetch();
} catch(Exception $e) {
    $kpi = ['total_orders'=>0,'delivered'=>0,'revenue'=>0,'cancelled'=>0,'avg_days'=>0,'avg_fee'=>0];
}
if (!$kpi) $kpi = ['total_orders'=>0,'delivered'=>0,'revenue'=>0,'cancelled'=>0,'avg_days'=>0,'avg_fee'=>0];

// Prev period
$dayDiff  = max(1,(int)floor((strtotime($to)-strtotime($from))/86400));
$prevFrom = date('Y-m-d', strtotime("$from -$dayDiff days"));
$prevTo   = date('Y-m-d', strtotime("$from -1 day"));
try {
    $prev = $pdo->query("SELECT
        COALESCE(SUM(CASE WHEN status='delivered' THEN service_fee ELSE 0 END),0) AS revenue,
        COUNT(*) AS total_orders
        FROM nx_work_orders WHERE store_id=$storeId
        AND DATE(created_at) BETWEEN '$prevFrom' AND '$prevTo'")->fetch();
} catch(Exception $e) { $prev=['revenue'=>0,'total_orders'=>0]; }
if (!$prev) $prev=['revenue'=>0,'total_orders'=>0];

// Gelir grafigi
try {
    $revenueData = $pdo->query("SELECT
        DATE(delivery_date) AS grp,
        DATE_FORMAT(delivery_date,'%d.%m') AS lbl,
        COALESCE(SUM(service_fee),0) AS rev,
        COUNT(*) AS cnt
        FROM nx_work_orders WHERE store_id=$storeId AND status='delivered'
        AND DATE(delivery_date) BETWEEN '$from' AND '$to'
        GROUP BY DATE(delivery_date)
        ORDER BY DATE(delivery_date)")->fetchAll();
} catch(Exception $e) { $revenueData=[]; }

// Bos gunleri doldur
$revenueMap = array_column($revenueData, null, 'grp');
$revenueData = [];
$cur = strtotime($from); $end = strtotime($to);
while ($cur <= $end) {
    $d = date('Y-m-d',$cur); $l = date('d.m',$cur);
    $revenueData[] = $revenueMap[$d] ?? ['grp'=>$d,'lbl'=>$l,'rev'=>0,'cnt'=>0];
    $cur = strtotime('+1 day',$cur);
}
$maxRev = max(array_column($revenueData,'rev') ?: [1]);

// Teknisyen
try {
    $techPerf = $pdo->query("SELECT
        CASE WHEN technician_name='' OR technician_name IS NULL THEN 'Atanmamis' ELSE technician_name END AS tech,
        COUNT(*) AS total,
        SUM(CASE WHEN status='delivered' THEN 1 ELSE 0 END) AS completed,
        COALESCE(SUM(CASE WHEN status='delivered' THEN service_fee ELSE 0 END),0) AS revenue,
        AVG(CASE WHEN status='delivered' AND delivery_date IS NOT NULL THEN DATEDIFF(delivery_date,created_at) ELSE NULL END) AS avg_days
        FROM nx_work_orders WHERE store_id=$storeId
        AND DATE(created_at) BETWEEN '$from' AND '$to'
        GROUP BY technician_name ORDER BY revenue DESC LIMIT 8")->fetchAll();
} catch(Exception $e) { $techPerf=[]; }
$maxTechRev = max(array_column($techPerf,'revenue') ?: [1]);

// En cok servis
try {
    $topDevices = $pdo->query("SELECT device_model,COUNT(*) AS cnt,
        COALESCE(SUM(CASE WHEN status='delivered' THEN service_fee ELSE 0 END),0) AS revenue
        FROM nx_work_orders WHERE store_id=$storeId AND device_model!=''
        AND DATE(created_at) BETWEEN '$from' AND '$to'
        GROUP BY device_model ORDER BY cnt DESC LIMIT 8")->fetchAll();
} catch(Exception $e) { $topDevices=[]; }
$maxDevCnt = max(array_column($topDevices,'cnt') ?: [1]);

// Odeme yontemi
try {
    $payMethods = $pdo->query("SELECT
        CASE WHEN payment_method='' OR payment_method IS NULL THEN 'Belirtilmemis' ELSE payment_method END AS method,
        COUNT(*) AS cnt,
        COALESCE(SUM(service_fee),0) AS total
        FROM nx_work_orders WHERE store_id=$storeId AND status='delivered'
        AND DATE(delivery_date) BETWEEN '$from' AND '$to'
        GROUP BY payment_method ORDER BY total DESC")->fetchAll();
} catch(Exception $e) { $payMethods=[]; }
$totalPayRev = max(1, array_sum(array_column($payMethods,'total')));

// Islem loglari
try {
    $topOps = $pdo->query("SELECT description,COUNT(*) AS cnt
        FROM nx_order_logs WHERE store_id=$storeId AND log_type='islem'
        AND description!=''
        AND created_at BETWEEN '$from 00:00:00' AND '$to 23:59:59'
        GROUP BY description ORDER BY cnt DESC LIMIT 8")->fetchAll();
} catch(Exception $e) { $topOps=[]; }

// Hesaplar
$convRate  = $kpi['total_orders']>0 ? round($kpi['delivered']/$kpi['total_orders']*100,1) : 0;
$avgDaily  = $dayDiff>0 ? round((float)$kpi['revenue']/$dayDiff,0) : 0;

function rPct($c,$p):string{ $c=(float)$c; $p=(float)$p; if($p<=0) return '--'; $v=round(($c-$p)/$p*100,1); return ($v>=0?'+':'').$v.'%'; }

include __DIR__.'/../layout/header.php';
?>

<style>
.kpi-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:.85rem;margin-bottom:1.1rem;}
.kpi{background:var(--surface);border:1px solid var(--border);border-radius:14px;padding:1.1rem 1.2rem;}
.kpi-val{font-size:1.55rem;font-weight:800;letter-spacing:-.04em;line-height:1;margin-bottom:.2rem;}
.kpi-lbl{font-size:.7rem;color:var(--t3);}
.kpi-sub{font-size:.65rem;color:var(--t4);margin-top:.25rem;}
.kpi-chg{display:inline-flex;font-size:.65rem;font-weight:700;padding:.15rem .45rem;border-radius:100px;margin-top:.35rem;}
.up{background:var(--green-dim);color:var(--green);}
.dn{background:var(--red-dim);color:var(--red);}
.nt{background:var(--bg);color:var(--t4);}
.rep-card{background:var(--surface);border:1px solid var(--border);border-radius:14px;overflow:hidden;margin-bottom:1rem;}
.rep-head{padding:.8rem 1.1rem;border-bottom:1px solid var(--border);font-size:.82rem;font-weight:700;display:flex;align-items:center;justify-content:space-between;}
.rep-body{padding:.9rem 1.1rem;}
.rep-grid{display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1rem;}
.rep-grid-3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:1rem;margin-bottom:1rem;}
.pbar{height:6px;background:var(--bg);border-radius:100px;overflow:hidden;margin:.3rem 0;}
.pbar-fill{height:100%;border-radius:100px;}
.tab-bar{display:flex;gap:0;background:var(--bg);border:1px solid var(--border);border-radius:100px;padding:.25rem;width:fit-content;margin-bottom:1rem;}
.tab-btn{padding:.4rem .9rem;border-radius:100px;font-size:.75rem;font-weight:500;cursor:pointer;border:none;background:transparent;color:var(--t3);font-family:var(--f);transition:all .15s;text-decoration:none;}
.tab-btn.active{background:var(--surface);color:var(--t);font-weight:600;box-shadow:0 1px 4px rgba(0,0,0,.1);}
.chart-area{height:140px;display:flex;align-items:flex-end;gap:3px;padding-bottom:20px;position:relative;}
.chart-col{flex:1;display:flex;flex-direction:column;align-items:center;height:100%;}
.cbar{width:100%;border-radius:4px 4px 0 0;min-height:2px;position:relative;}
.cbar:hover{opacity:.8;}
.cbar:hover .ctip{display:block;}
.ctip{display:none;position:absolute;bottom:calc(100%+5px);left:50%;transform:translateX(-50%);background:var(--t);color:var(--surface);padding:.25rem .5rem;border-radius:6px;font-size:.62rem;white-space:nowrap;z-index:10;}
.clbl{font-size:.52rem;color:var(--t4);transform:rotate(-35deg);position:absolute;bottom:0;white-space:nowrap;}
.row-item{display:flex;align-items:center;gap:.65rem;padding:.5rem 0;border-bottom:1px solid var(--border);font-size:.78rem;}
.row-item:last-child{border-bottom:none;}
.rank{width:22px;height:22px;border-radius:7px;display:flex;align-items:center;justify-content:center;font-size:.62rem;font-weight:800;flex-shrink:0;}
</style>

<!-- Baslik -->
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1rem;flex-wrap:wrap;gap:.65rem;">
  <div>
    <div style="font-size:1rem;font-weight:700;">Raporlar</div>
    <div style="font-size:.73rem;color:var(--t3);"><?= h($label) ?></div>
  </div>
  <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;">
    <div class="tab-bar">
      <?php foreach(['week'=>'7 Gun','month'=>'Bu Ay','quarter'=>'90 Gun','year'=>'Bu Yil'] as $k=>$v): ?>
      <a href="<?= BASE ?>/<?= h($slug) ?>/reports?period=<?= $k ?>" class="tab-btn <?= $period===$k?'active':'' ?>"><?= $v ?></a>
      <?php endforeach; ?>
    </div>
    <form method="get" style="display:flex;gap:.35rem;align-items:center;">
      <input type="hidden" name="period" value="custom">
      <input type="date" name="from" value="<?= h($from) ?>" style="padding:.35rem .6rem;border:1px solid var(--border2);border-radius:8px;font-size:.75rem;background:var(--surface);color:var(--t);outline:none;">
      <span style="color:var(--t4);font-size:.72rem;">-</span>
      <input type="date" name="to" value="<?= h($to) ?>" style="padding:.35rem .6rem;border:1px solid var(--border2);border-radius:8px;font-size:.75rem;background:var(--surface);color:var(--t);outline:none;">
      <button type="submit" class="btn btn-outline btn-sm">Uygula</button>
    </form>
  </div>
</div>

<!-- KPI -->
<div class="kpi-grid">
<?php
$kpiData = [
  ['Toplam Gelir','₺'.number_format($kpi['revenue'],0,'.','.'),rPct($kpi['revenue'],$prev['revenue']),$kpi['revenue']>=$prev['revenue'],'Prev: ₺'.number_format($prev['revenue'],0,'.','.') ,'#22c55e','var(--green-dim)'],
  ['Servis Sayisi',(int)$kpi['total_orders'],rPct($kpi['total_orders'],$prev['total_orders']),$kpi['total_orders']>=$prev['total_orders'],'Tamamlanan: '.(int)$kpi['delivered'],'#0071e3','var(--blue-dim)'],
  ['Ort. Tamir Suresi',round((float)$kpi['avg_days'],1).' gun',$convRate.'% tamamlandi',true,'Gunluk ort: ₺'.number_format($avgDaily,0,'.','.') ,'#f59e0b','rgba(245,158,11,.1)'],
  ['Ort. Servis Ucreti','₺'.number_format((float)$kpi['avg_fee'],0,'.','.') ,'Iptal: '.(int)$kpi['cancelled'],false,(int)$kpi['total_orders'].' toplam servis','#6366f1','rgba(99,102,241,.1)'],
];
foreach($kpiData as [$lbl,$val,$chg,$up,$sub,$clr,$bg]):
?>
<div class="kpi" style="border-top:3px solid <?= $clr ?>;">
  <div class="kpi-val" style="color:<?= $clr ?>;"><?= $val ?></div>
  <div class="kpi-lbl"><?= $lbl ?></div>
  <div class="kpi-sub"><?= $sub ?></div>
  <span class="kpi-chg <?= $up?'up':'nt' ?>"><?= $chg ?></span>
</div>
<?php endforeach; ?>
</div>

<!-- Gelir Grafigi -->
<div class="rep-card">
  <div class="rep-head">
    <span>Gelir Grafigi</span>
    <span style="font-size:.7rem;color:var(--green);font-weight:800;">₺<?= number_format($kpi['revenue'],0,'.','.') ?> toplam</span>
  </div>
  <div class="rep-body">
    <div class="chart-area">
    <?php foreach($revenueData as $d):
      $h = $maxRev>0 ? max(2,round($d['rev']/$maxRev*100)) : 2;
      $isToday = $d['grp']===date('Y-m-d');
      $clr = $isToday?'var(--store-color)':($d['rev']>0?'rgba(0,113,227,.4)':'var(--border)');
    ?>
    <div class="chart-col" style="position:relative;">
      <div style="flex:1;width:100%;display:flex;align-items:flex-end;">
        <div class="cbar" style="height:<?= $h ?>%;background:<?= $clr ?>;">
          <?php if($d['rev']>0): ?><div class="ctip"><?= $d['lbl'] ?> ₺<?= number_format($d['rev'],0,'.','.') ?></div><?php endif; ?>
        </div>
      </div>
      <span class="clbl"><?= $d['lbl'] ?></span>
    </div>
    <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- 2 kolon -->
<div class="rep-grid">

<!-- Teknisyen -->
<div class="rep-card">
  <div class="rep-head">Teknisyen Performansi</div>
  <div class="rep-body">
  <?php if($techPerf):
    $tc=['#0071e3','#22c55e','#f59e0b','#6366f1','#ef4444','#06b6d4','#f97316','#ec4899'];
    foreach($techPerf as $i=>$t):
      $c=$tc[$i%count($tc)];
      $p=$maxTechRev>0?min(100,round($t['revenue']/$maxTechRev*100)):0;
      $cr=$t['total']>0?round($t['completed']/$t['total']*100):0;
  ?>
  <div class="row-item">
    <div style="width:28px;height:28px;border-radius:8px;background:<?= $c ?>;display:flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:800;color:#fff;flex-shrink:0;">
      <?= mb_strtoupper(mb_substr($t['tech'],0,1,'UTF-8'),'UTF-8') ?>
    </div>
    <div style="flex:1;min-width:0;">
      <div style="display:flex;justify-content:space-between;font-size:.78rem;margin-bottom:.25rem;">
        <span style="font-weight:600;"><?= h($t['tech']) ?></span>
        <span style="color:var(--green);font-weight:700;font-family:var(--fm);">₺<?= number_format($t['revenue'],0,'.','.') ?></span>
      </div>
      <div class="pbar"><div class="pbar-fill" style="width:<?= $p ?>%;background:<?= $c ?>;"></div></div>
      <div style="font-size:.62rem;color:var(--t4);"><?= $t['total'] ?> servis · %<?= $cr ?> tamamlandi<?php if($t['avg_days']): ?> · ort.<?= round($t['avg_days'],1) ?>g<?php endif; ?></div>
    </div>
  </div>
  <?php endforeach; else: ?>
  <div style="text-align:center;padding:2rem;color:var(--t4);font-size:.8rem;">Veri yok</div>
  <?php endif; ?>
  </div>
</div>

<!-- Cihazlar -->
<div class="rep-card">
  <div class="rep-head">En Cok Servis Gelen Cihazlar</div>
  <div class="rep-body">
  <?php if($topDevices):
    $rc=['#f59e0b','#86868b','#cd7f32'];
    foreach($topDevices as $i=>$d):
      $p=$maxDevCnt>0?min(100,round($d['cnt']/$maxDevCnt*100)):0;
      $m=strtolower($d['device_model']);
      $ico=str_contains($m,'iphone')?'📱':(str_contains($m,'ipad')?'📟':(str_contains($m,'mac')?'💻':(str_contains($m,'watch')?'⌚':'📱')));
  ?>
  <div class="row-item">
    <div class="rank" style="background:<?= $i<3?($rc[$i].'18'):('var(--bg)') ?>;color:<?= $i<3?$rc[$i]:'var(--t4)' ?>;"><?= $i+1 ?></div>
    <span><?= $ico ?></span>
    <div style="flex:1;min-width:0;">
      <div style="font-size:.78rem;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= h($d['device_model']) ?></div>
      <div class="pbar" style="height:4px;"><div class="pbar-fill" style="width:<?= $p ?>%;background:var(--store-color);"></div></div>
    </div>
    <div style="text-align:right;flex-shrink:0;">
      <div style="font-size:.82rem;font-weight:700;"><?= $d['cnt'] ?></div>
      <?php if($d['revenue']>0): ?><div style="font-size:.62rem;color:var(--green);">₺<?= number_format($d['revenue'],0,'.','.') ?></div><?php endif; ?>
    </div>
  </div>
  <?php endforeach; else: ?>
  <div style="text-align:center;padding:2rem;color:var(--t4);font-size:.8rem;">Veri yok</div>
  <?php endif; ?>
  </div>
</div>
</div>

<!-- 3 kolon -->
<div class="rep-grid-3">

<!-- Islemler -->
<div class="rep-card">
  <div class="rep-head">Sik Yapilan Islemler</div>
  <div class="rep-body">
  <?php if($topOps):
    $mx=max(array_column($topOps,'cnt') ?: [1]);
    foreach($topOps as $op):
      $p=$mx>0?round($op['cnt']/$mx*100):0;
  ?>
  <div class="row-item" style="flex-direction:column;align-items:flex-start;gap:.25rem;">
    <div style="display:flex;justify-content:space-between;width:100%;font-size:.75rem;">
      <span style="font-weight:500;flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;margin-right:.5rem;"><?= h($op['description']) ?></span>
      <span style="font-weight:700;flex-shrink:0;"><?= $op['cnt'] ?>x</span>
    </div>
    <div class="pbar" style="width:100%;height:4px;"><div class="pbar-fill" style="width:<?= $p ?>%;background:var(--store-color);"></div></div>
  </div>
  <?php endforeach; else: ?>
  <div style="text-align:center;padding:2rem;color:var(--t4);font-size:.8rem;">Veri yok</div>
  <?php endif; ?>
  </div>
</div>

<!-- Odeme -->
<div class="rep-card">
  <div class="rep-head">Odeme Yontemleri</div>
  <div class="rep-body">
  <?php if($payMethods):
    $pc=['#0071e3','#22c55e','#f59e0b','#6366f1','#ef4444'];
    foreach($payMethods as $i=>$pm):
      $p=round($pm['total']/$totalPayRev*100,1);
      $c=$pc[$i%count($pc)];
  ?>
  <div class="row-item">
    <div style="width:10px;height:10px;border-radius:50%;background:<?= $c ?>;flex-shrink:0;"></div>
    <div style="flex:1;min-width:0;">
      <div style="display:flex;justify-content:space-between;font-size:.75rem;margin-bottom:.25rem;">
        <span style="font-weight:500;"><?= h($pm['method']) ?></span>
        <span style="font-weight:700;color:<?= $c ?>;"><?= $p ?>%</span>
      </div>
      <div class="pbar"><div class="pbar-fill" style="width:<?= $p ?>%;background:<?= $c ?>;"></div></div>
      <div style="font-size:.62rem;color:var(--t4);"><?= $pm['cnt'] ?> islem · ₺<?= number_format($pm['total'],0,'.','.') ?></div>
    </div>
  </div>
  <?php endforeach; else: ?>
  <div style="text-align:center;padding:2rem;color:var(--t4);font-size:.8rem;">Veri yok</div>
  <?php endif; ?>
  </div>
</div>

<!-- Ozet -->
<div class="rep-card">
  <div class="rep-head">Ozet</div>
  <div class="rep-body">
  <?php
  $rows=[
    ['Toplam Gelir','₺'.number_format($kpi['revenue'],0,'.','.') ,'var(--green)'],
    ['Servis Sayisi',(int)$kpi['total_orders'].' adet','var(--t)'],
    ['Tamamlanan',(int)$kpi['delivered'].' (%'.$convRate.')','var(--green)'],
    ['Iptal',(int)$kpi['cancelled'].' adet','var(--red)'],
    ['Ort. Ucret','₺'.number_format((float)$kpi['avg_fee'],0,'.','.') ,'var(--t)'],
    ['Ort. Sure',round((float)$kpi['avg_days'],1).' gun','var(--t)'],
    ['Gunluk Ort.','₺'.number_format($avgDaily,0,'.','.') ,'var(--store-color)'],
    ['Donem',$from.' - '.$to,'var(--t4)'],
  ];
  foreach($rows as [$l,$v,$c]):
  ?>
  <div style="display:flex;justify-content:space-between;padding:.35rem 0;border-bottom:1px solid var(--border);font-size:.78rem;">
    <span style="color:var(--t3);"><?= $l ?></span>
    <span style="font-weight:700;color:<?= $c ?>;"><?= $v ?></span>
  </div>
  <?php endforeach; ?>
  </div>
</div>
</div>

<?php include __DIR__.'/../layout/footer.php'; ?>
