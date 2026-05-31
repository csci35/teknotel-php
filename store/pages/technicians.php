<?php
require_once __DIR__.'/../../core/db.php';
require_once __DIR__.'/../../core/auth.php';
require_store_login($storeId);

if (!in_array($_SESSION['role'],['manager','superadmin'])) {
    header('Location: '.BASE."/$slug/dashboard"); exit;
}

$pageTitle = 'Teknisyenler';
$pdo = db();

// ── AJAX ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'] ?? '';

    if ($action === 'get_detail') {
        $id = (int)($_POST['id'] ?? 0);
        // Son 6 ay gelir
        $monthly = $pdo->query("SELECT
            DATE_FORMAT(delivery_date,'%Y-%m') AS month,
            DATE_FORMAT(MIN(delivery_date),'%b') AS lbl,
            COUNT(*) AS cnt,
            COALESCE(SUM(service_fee),0) AS revenue
            FROM nx_work_orders
            WHERE technician_id=$id AND store_id=$storeId AND status='delivered'
            AND delivery_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
            GROUP BY DATE_FORMAT(delivery_date,'%Y-%m')
            ORDER BY month ASC")->fetchAll();
        // Son 8 servis
        $recent = $pdo->query("SELECT tracking_code,customer_name,device_model,status,service_fee,created_at,delivery_date
            FROM nx_work_orders WHERE technician_id=$id AND store_id=$storeId
            ORDER BY created_at DESC LIMIT 8")->fetchAll();
        // Tum zaman istatistik
        $allTime = $pdo->query("SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN status='delivered' THEN 1 ELSE 0 END) AS completed,
            COALESCE(SUM(CASE WHEN status='delivered' THEN service_fee ELSE 0 END),0) AS revenue,
            COALESCE(AVG(CASE WHEN status='delivered' AND delivery_date IS NOT NULL THEN DATEDIFF(delivery_date,created_at) ELSE NULL END),0) AS avg_days,
            MIN(created_at) AS first_order
            FROM nx_work_orders WHERE technician_id=$id AND store_id=$storeId")->fetch();
        echo json_encode(['ok'=>true,'monthly'=>$monthly,'recent'=>$recent,'all'=>$allTime]);
        exit;
    }

    if ($action === 'save') {
        $id       = (int)($_POST['id'] ?? 0);
        $name     = trim($_POST['name']     ?? '');
        $username = trim($_POST['username'] ?? '');
        $phone    = trim($_POST['phone']    ?? '');
        $color    = trim($_POST['color']    ?? '#0071e3');
        $role     = in_array($_POST['role']??'',['technician','cashier','manager']) ? $_POST['role'] : 'technician';
        $password = trim($_POST['password'] ?? '');
        if (!$name || !$username) { echo json_encode(['ok'=>false,'error'=>'Ad ve kullanici adi zorunludur']); exit; }
        try {
            if ($id) {
                if ($password) {
                    $pdo->prepare("UPDATE nx_users SET name=?,username=?,phone=?,color=?,role=?,password=? WHERE id=? AND store_id=?")->execute([$name,$username,$phone,$color,$role,password_hash($password,PASSWORD_DEFAULT),$id,$storeId]);
                } else {
                    $pdo->prepare("UPDATE nx_users SET name=?,username=?,phone=?,color=?,role=? WHERE id=? AND store_id=?")->execute([$name,$username,$phone,$color,$role,$id,$storeId]);
                }
            } else {
                $exists=$pdo->prepare("SELECT id FROM nx_users WHERE username=?");
                $exists->execute([$username]);
                if ($exists->fetch()) { echo json_encode(['ok'=>false,'error'=>'Bu kullanici adi alinmis']); exit; }
                if (!$password) { echo json_encode(['ok'=>false,'error'=>'Sifre zorunludur']); exit; }
                $pdo->prepare("INSERT INTO nx_users (store_id,name,username,password,phone,color,role) VALUES (?,?,?,?,?,?,?)")->execute([$storeId,$name,$username,password_hash($password,PASSWORD_DEFAULT),$phone,$color,$role]);
                $id=(int)$pdo->lastInsertId();
            }
            log_activity($storeId,'Kullanici guncellendi',$name.' ('.$role.')','technicians',$id);
            echo json_encode(['ok'=>true,'id'=>$id]);
        } catch(Exception $e) { echo json_encode(['ok'=>false,'error'=>$e->getMessage()]); }
        exit;
    }

    if ($action === 'toggle_active') {
        $id=(int)($_POST['id']??0); $on=(int)($_POST['active']??1);
        $pdo->prepare("UPDATE nx_users SET is_active=? WHERE id=? AND store_id=?")->execute([$on,$id,$storeId]);
        echo json_encode(['ok'=>true]); exit;
    }

    if ($action === 'delete') {
        $id=(int)($_POST['id']??0);
        $active=$pdo->prepare("SELECT COUNT(*) FROM nx_work_orders WHERE technician_id=? AND store_id=? AND status NOT IN ('delivered','cancelled')");
        $active->execute([$id,$storeId]);
        if ((int)$active->fetchColumn()>0) { echo json_encode(['ok'=>false,'error'=>'Aktif servisleri var.']); exit; }
        $pdo->prepare("DELETE FROM nx_users WHERE id=? AND store_id=? AND role!='superadmin'")->execute([$id,$storeId]);
        echo json_encode(['ok'=>true]); exit;
    }

    echo json_encode(['ok'=>false,'error'=>'Bilinmeyen']); exit;
}

// ── Veriler ───────────────────────────────────────────────
$users = $pdo->query("SELECT u.*,
    (SELECT COUNT(*) FROM nx_work_orders w WHERE w.technician_id=u.id AND w.store_id=$storeId AND w.status NOT IN ('delivered','cancelled')) AS active_orders,
    (SELECT COUNT(*) FROM nx_work_orders w WHERE w.technician_id=u.id AND w.store_id=$storeId AND w.status='delivered') AS completed_orders,
    (SELECT COUNT(*) FROM nx_work_orders w WHERE w.technician_id=u.id AND w.store_id=$storeId AND w.status='delivered' AND MONTH(w.delivery_date)=MONTH(NOW()) AND YEAR(w.delivery_date)=YEAR(NOW())) AS month_count,
    (SELECT COALESCE(SUM(w.service_fee),0) FROM nx_work_orders w WHERE w.technician_id=u.id AND w.store_id=$storeId AND w.status='delivered' AND MONTH(w.delivery_date)=MONTH(NOW()) AND YEAR(w.delivery_date)=YEAR(NOW())) AS month_revenue,
    (SELECT COALESCE(SUM(w.service_fee),0) FROM nx_work_orders w WHERE w.technician_id=u.id AND w.store_id=$storeId AND w.status='delivered') AS total_revenue,
    (SELECT COALESCE(AVG(DATEDIFF(w.delivery_date,w.created_at)),0) FROM nx_work_orders w WHERE w.technician_id=u.id AND w.store_id=$storeId AND w.status='delivered' AND w.delivery_date IS NOT NULL) AS avg_days,
    (SELECT COUNT(*) FROM nx_work_orders w WHERE w.technician_id=u.id AND w.store_id=$storeId) AS total_orders
    FROM nx_users u WHERE u.store_id=$storeId AND u.role!='superadmin'
    ORDER BY FIELD(u.role,'manager','technician','cashier'), month_revenue DESC")->fetchAll();

$roleLabels = ['manager'=>'Yonetici','technician'=>'Teknisyen','cashier'=>'Kasiyer'];
$roleColors = ['manager'=>'#6366f1','technician'=>'var(--store-color)','cashier'=>'#22c55e'];
$roleBg     = ['manager'=>'rgba(99,102,241,.1)','technician'=>'var(--blue-dim)','cashier'=>'var(--green-dim)'];
$roleIco    = ['manager'=>'👑','technician'=>'🔧','cashier'=>'💵'];

$totalActive    = (int)$pdo->query("SELECT COUNT(*) FROM nx_work_orders WHERE store_id=$storeId AND status NOT IN ('delivered','cancelled')")->fetchColumn();
$monthTotalRev  = (float)$pdo->query("SELECT COALESCE(SUM(service_fee),0) FROM nx_work_orders WHERE store_id=$storeId AND status='delivered' AND MONTH(delivery_date)=MONTH(NOW()) AND YEAR(delivery_date)=YEAR(NOW())")->fetchColumn();

$maxRev = max(array_column($users,'month_revenue') ?: [1]);

// Rozetler
function badges(array $u): array {
    $b = [];
    if ((float)$u['total_revenue'] > 10000) $b[] = ['🏆','En Yuksek Gelir','#f59e0b'];
    if ((float)$u['avg_days'] > 0 && (float)$u['avg_days'] <= 1.5) $b[] = ['⚡','Hizli Tamir','#06b6d4'];
    if ((int)$u['completed_orders'] >= 50) $b[] = ['🎯','50+ Tamir','#6366f1'];
    if ((int)$u['completed_orders'] >= 100) $b[] = ['💎','100+ Tamir','#f59e0b'];
    if ((int)$u['active_orders'] === 0 && (int)$u['completed_orders'] > 0) $b[] = ['✅','Sifir Bekleme','#22c55e'];
    return array_slice($b,0,3);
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

/* Kullanici kartlari */
.user-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:1rem;}
.user-card{background:var(--surface);border:1px solid var(--border);border-radius:16px;overflow:hidden;transition:all .18s;cursor:pointer;}
.user-card:hover{border-color:var(--border2);box-shadow:0 8px 28px rgba(0,0,0,.1);transform:translateY(-2px);}
.user-card.inactive{opacity:.55;}

/* Avatar buyuk */
.uav{width:60px;height:60px;border-radius:18px;display:flex;align-items:center;justify-content:center;font-size:1.5rem;font-weight:900;color:#fff;flex-shrink:0;position:relative;}
.uav-ring{position:absolute;inset:-3px;border-radius:21px;border:2px solid;opacity:.35;}
.online-dot{position:absolute;bottom:-1px;right:-1px;width:14px;height:14px;border-radius:50%;background:var(--green);border:2.5px solid var(--surface);}
.offline-dot{position:absolute;bottom:-1px;right:-1px;width:14px;height:14px;border-radius:50%;background:var(--border2);border:2.5px solid var(--surface);}

/* Performans bar */
.perf-bar{height:6px;background:var(--bg);border-radius:100px;overflow:hidden;margin:.35rem 0;}
.perf-fill{height:100%;border-radius:100px;transition:width .8s cubic-bezier(.22,1,.36,1);}

/* Stat alt bar */
.user-stats{display:grid;grid-template-columns:repeat(4,1fr);border-top:1px solid var(--border);}
.user-stat{text-align:center;padding:.6rem .3rem;border-right:1px solid var(--border);}
.user-stat:last-child{border-right:none;}
.user-stat-val{font-size:.92rem;font-weight:800;letter-spacing:-.02em;}
.user-stat-lbl{font-size:.55rem;color:var(--t4);text-transform:uppercase;letter-spacing:.06em;margin-top:.06rem;}

/* Rozet */
.badge-chip{display:inline-flex;align-items:center;gap:.25rem;font-size:.62rem;font-weight:700;padding:.18rem .5rem;border-radius:100px;border:1px solid;}

/* Leaderboard */
.lb-row{display:flex;align-items:center;gap:.85rem;padding:.75rem 1rem;border-bottom:1px solid var(--border);transition:background .12s;}
.lb-row:hover{background:var(--bg);}
.lb-row:last-child{border-bottom:none;}
.lb-rank{width:28px;height:28px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:.75rem;font-weight:800;flex-shrink:0;}

/* Detay drawer */
.det-drawer{display:none;position:fixed;inset:0;z-index:500;}
.det-drawer.open{display:flex;}
.det-overlay{position:absolute;inset:0;background:rgba(0,0,0,.4);backdrop-filter:blur(4px);}
.det-panel{position:absolute;right:0;top:0;bottom:0;width:min(580px,100vw);background:var(--surface);border-left:1px solid var(--border2);display:flex;flex-direction:column;transform:translateX(100%);transition:transform .3s cubic-bezier(.22,1,.36,1);z-index:1;box-shadow:-12px 0 40px rgba(0,0,0,.15);}
.det-drawer.open .det-panel{transform:translateX(0);}
.det-head{padding:1.1rem 1.4rem;border-bottom:1px solid var(--border);flex-shrink:0;}
.det-body{flex:1;overflow-y:auto;}
.det-sec{padding:.9rem 1.4rem;border-bottom:1px solid var(--border);}
.det-sec-title{font-size:.62rem;font-weight:700;color:var(--t3);text-transform:uppercase;letter-spacing:.1em;margin-bottom:.65rem;}

/* Mini grafik */
.mini-chart{height:70px;display:flex;align-items:flex-end;gap:4px;}
.mini-col{flex:1;display:flex;flex-direction:column;align-items:center;gap:3px;}
.mini-bar{width:100%;border-radius:4px 4px 0 0;min-height:2px;cursor:pointer;transition:opacity .15s;position:relative;}
.mini-bar:hover{opacity:.75;}
.mini-bar:hover .mini-tip{display:block;}
.mini-tip{display:none;position:absolute;bottom:calc(100%+4px);left:50%;transform:translateX(-50%);background:var(--t);color:var(--surface);padding:.2rem .45rem;border-radius:5px;font-size:.6rem;white-space:nowrap;z-index:10;}
.mini-lbl{font-size:.55rem;color:var(--t4);}

/* Form drawer */
.side-drawer{display:none;position:fixed;inset:0;z-index:600;}
.side-drawer.open{display:flex;}
.side-overlay{position:absolute;inset:0;background:rgba(0,0,0,.45);backdrop-filter:blur(5px);}
.side-panel{position:absolute;right:0;top:0;bottom:0;width:min(480px,100vw);background:var(--surface);border-left:1px solid var(--border2);display:flex;flex-direction:column;transform:translateX(100%);transition:transform .3s cubic-bezier(.22,1,.36,1);z-index:1;}
.side-drawer.open .side-panel{transform:translateX(0);}
.side-head{display:flex;align-items:center;justify-content:space-between;padding:1rem 1.4rem;border-bottom:1px solid var(--border);flex-shrink:0;}
.side-body{flex:1;overflow-y:auto;padding:1.25rem 1.4rem;}
.side-foot{padding:.85rem 1.4rem;border-top:1px solid var(--border);display:flex;gap:.5rem;flex-shrink:0;}
.brand-pill{padding:.35rem .8rem;border-radius:100px;border:1.5px solid var(--border2);background:var(--bg);font-size:.75rem;font-weight:500;cursor:pointer;transition:all .12s;}
.brand-pill.on{border-color:var(--store-color);background:var(--blue-dim);color:var(--store-color);}
.color-swatch{width:26px;height:26px;border-radius:50%;cursor:pointer;border:2.5px solid transparent;transition:all .15s;flex-shrink:0;}
.color-swatch:hover{transform:scale(1.15);}
.color-swatch.on{border-color:var(--t);}
</style>

<div id="toast"></div>

<!-- Stat Bar -->
<div class="stat-bar">
  <div class="stat-card">
    <div class="stat-val"><?= count($users) ?></div>
    <div class="stat-lbl">👥 Toplam Kullanici</div>
  </div>
  <div class="stat-card">
    <div class="stat-val" style="color:var(--store-color);"><?= $totalActive ?></div>
    <div class="stat-lbl">🔧 Aktif Onarim</div>
  </div>
  <div class="stat-card">
    <div class="stat-val" style="color:var(--green);">₺<?= number_format($monthTotalRev,0,'.','.') ?></div>
    <div class="stat-lbl">💰 Bu Ay Gelir</div>
  </div>
</div>

<!-- Leaderboard + Kartlar arasinda gecis -->
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1rem;flex-wrap:wrap;gap:.65rem;">
  <div style="font-size:1rem;font-weight:700;">Teknisyenler & Kullanici Yonetimi</div>
  <div style="display:flex;gap:.4rem;align-items:center;">
    <div style="display:flex;gap:0;background:var(--bg);border:1px solid var(--border);border-radius:100px;padding:.2rem;" id="viewToggle">
      <button class="btn btn-sm active-view" id="viewCards" style="border-radius:100px;padding:.3rem .75rem;font-size:.72rem;background:var(--surface);color:var(--t);border:none;font-family:var(--f);cursor:pointer;box-shadow:0 1px 3px rgba(0,0,0,.1);">
        <i class="ti ti-layout-grid"></i> Kartlar
      </button>
      <button class="btn btn-sm" id="viewLeader" style="border-radius:100px;padding:.3rem .75rem;font-size:.72rem;background:transparent;color:var(--t3);border:none;font-family:var(--f);cursor:pointer;">
        <i class="ti ti-trophy"></i> Leaderboard
      </button>
    </div>
    <button id="btnAddUser" class="btn btn-primary btn-sm"><i class="ti ti-user-plus"></i> Yeni Kullanici</button>
  </div>
</div>

<!-- KART GORUNUMU -->
<div id="secCards">
<?php if($users):?>
<div class="user-grid">
<?php foreach($users as $u):
  $rl=$u['role']; $clr=$roleColors[$rl]??'#86868b'; $bg=$roleBg[$rl]??'var(--bg)';
  $isActive=(bool)$u['is_active'];
  $perfPct=$maxRev>0?min(100,round((float)$u['month_revenue']/$maxRev*100)):0;
  $avgDays=round((float)$u['avg_days'],1);
  $blist=badges($u);
?>
<div class="user-card <?= !$isActive?'inactive':'' ?>" data-id="<?= $u['id'] ?>">
  <div style="height:3px;background:<?= $clr ?>;"></div>
  <div style="padding:1.1rem 1.2rem;">
    <!-- Ust satir -->
    <div style="display:flex;align-items:flex-start;gap:.9rem;margin-bottom:.9rem;">
      <div style="position:relative;">
        <div class="uav" style="background:<?= h($u['color']??$clr) ?>;box-shadow:0 4px 14px <?= h($u['color']??$clr) ?>44;">
          <?= mb_strtoupper(mb_substr($u['name'],0,1,'UTF-8'),'UTF-8') ?>
          <div class="uav-ring" style="border-color:<?= h($u['color']??$clr) ?>;"></div>
        </div>
        <div class="<?= $isActive?'online-dot':'offline-dot' ?>"></div>
      </div>
      <div style="flex:1;min-width:0;">
        <div style="display:flex;align-items:center;gap:.4rem;margin-bottom:.12rem;flex-wrap:wrap;">
          <div style="font-size:.95rem;font-weight:700;"><?= h($u['name']) ?></div>
          <?php if(!$isActive): ?><span style="font-size:.6rem;background:var(--bg);border:1px solid var(--border);color:var(--t4);padding:.1rem .4rem;border-radius:100px;">Pasif</span><?php endif; ?>
        </div>
        <div style="font-size:.7rem;color:var(--t3);font-family:var(--fm);">@<?= h($u['username']) ?></div>
        <?php if($u['phone']): ?><div style="font-size:.68rem;color:var(--t4);margin-top:.1rem;"><?= h($u['phone']) ?></div><?php endif; ?>
        <div style="margin-top:.35rem;">
          <span style="font-size:.65rem;font-weight:700;padding:.2rem .55rem;border-radius:100px;background:<?= $bg ?>;color:<?= $clr ?>;border:1px solid <?= $clr ?>33;"><?= $roleIco[$rl]??'' ?> <?= $roleLabels[$rl]??$rl ?></span>
        </div>
      </div>
      <!-- Bu ay gelir sag ust -->
      <div style="text-align:right;flex-shrink:0;">
        <div style="font-size:.95rem;font-weight:800;color:var(--green);">₺<?= number_format((float)$u['month_revenue'],0,'.','.') ?></div>
        <div style="font-size:.6rem;color:var(--t4);">bu ay</div>
      </div>
    </div>

    <!-- Rozetler -->
    <?php if($blist): ?>
    <div style="display:flex;gap:.3rem;flex-wrap:wrap;margin-bottom:.75rem;">
      <?php foreach($blist as [$ico,$lbl,$bc]): ?>
      <span class="badge-chip" style="color:<?= $bc ?>;border-color:<?= $bc ?>33;background:<?= $bc ?>11;"><?= $ico ?> <?= $lbl ?></span>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Performans bar -->
    <div style="margin-bottom:.6rem;">
      <div style="display:flex;justify-content:space-between;font-size:.68rem;margin-bottom:.25rem;">
        <span style="color:var(--t3);">Bu Ay Performans</span>
        <span style="font-weight:700;color:<?= $clr ?>;"><?= $perfPct ?>%</span>
      </div>
      <div class="perf-bar"><div class="perf-fill" style="width:<?= $perfPct ?>%;background:<?= $clr ?>;"></div></div>
    </div>

    <!-- Son giris -->
    <?php if($u['last_login']): ?>
    <div style="font-size:.65rem;color:var(--t4);margin-bottom:.75rem;display:flex;align-items:center;gap:.3rem;">
      <i class="ti ti-clock" style="font-size:11px;"></i>
      Son giris: <?= date('d.m.Y H:i',strtotime($u['last_login'])) ?>
    </div>
    <?php endif; ?>

    <!-- Butonlar -->
    <div style="display:flex;gap:.35rem;" onclick="event.stopPropagation()">
      <button class="btn btn-outline btn-sm btn-edit-user" data-id="<?= $u['id'] ?>" style="flex:1;justify-content:center;font-size:.72rem;">
        <i class="ti ti-edit"></i> Duzenle
      </button>
      <button class="btn btn-ghost btn-sm btn-toggle" data-id="<?= $u['id'] ?>" data-active="<?= $isActive?0:1 ?>" style="padding:.3rem .5rem;" title="<?= $isActive?'Pasife Al':'Aktive Et' ?>">
        <i class="ti ti-<?= $isActive?'eye-off':'eye' ?>"></i>
      </button>
      <button class="btn btn-ghost btn-sm btn-del-user" data-id="<?= $u['id'] ?>" data-name="<?= h($u['name']) ?>" style="padding:.3rem .5rem;color:var(--red);">
        <i class="ti ti-trash"></i>
      </button>
    </div>
  </div>

  <!-- Alt istatistik bar -->
  <div class="user-stats">
    <div class="user-stat">
      <div class="user-stat-val" style="color:var(--store-color);"><?= (int)$u['active_orders'] ?></div>
      <div class="user-stat-lbl">Aktif</div>
    </div>
    <div class="user-stat">
      <div class="user-stat-val"><?= (int)$u['completed_orders'] ?></div>
      <div class="user-stat-lbl">Tamamlanan</div>
    </div>
    <div class="user-stat">
      <div class="user-stat-val" style="color:var(--green);font-size:.8rem;"><?= (int)$u['month_count'] ?></div>
      <div class="user-stat-lbl">Bu Ay</div>
    </div>
    <div class="user-stat">
      <div class="user-stat-val" style="color:var(--t3);font-size:.8rem;"><?= $avgDays>0?$avgDays.'g':'—' ?></div>
      <div class="user-stat-lbl">Ort.Sure</div>
    </div>
  </div>
</div>
<?php endforeach; ?>
</div>
<?php else: ?>
<div class="card" style="text-align:center;padding:5rem 2rem;">
  <div style="font-size:3rem;margin-bottom:1rem;">👥</div>
  <div style="font-size:.9rem;font-weight:500;color:var(--t2);margin-bottom:1.25rem;">Henuz kullanici yok</div>
  <button id="btnAddEmpty" class="btn btn-primary"><i class="ti ti-user-plus"></i> Kullanici Ekle</button>
</div>
<?php endif; ?>
</div>

<!-- LEADERBOARD GORUNUMU -->
<div id="secLeader" style="display:none;">
  <div class="card" style="padding:0;overflow:hidden;">
    <!-- Baslik -->
    <div style="display:grid;grid-template-columns:40px 1fr repeat(4,100px) 60px;gap:.5rem;padding:.6rem 1rem;background:var(--bg);border-bottom:2px solid var(--border);font-size:.62rem;font-weight:700;color:var(--t4);text-transform:uppercase;letter-spacing:.08em;">
      <div>#</div><div>Kullanici</div>
      <div style="text-align:right;">Bu Ay</div>
      <div style="text-align:right;">Toplam</div>
      <div style="text-align:right;">Servis</div>
      <div style="text-align:right;">Ort.Sure</div>
      <div></div>
    </div>
    <?php
    $sorted = $users;
    usort($sorted, fn($a,$b) => $b['total_revenue'] <=> $a['total_revenue']);
    $lbColors = ['#f59e0b','#86868b','#cd7f32'];
    foreach($sorted as $i=>$u):
      $rl=$u['role']; $clr=$roleColors[$rl]??'#86868b';
      $rankClr=$i<3?$lbColors[$i]:'var(--t4)';
      $rankBg=$i<3?$lbColors[$i].'18':'var(--bg)';
      $avgDays=round((float)$u['avg_days'],1);
    ?>
    <div class="lb-row" data-id="<?= $u['id'] ?>">
      <div style="width:28px;height:28px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:800;background:<?= $rankBg ?>;color:<?= $rankClr ?>;flex-shrink:0;">
        <?= $i===0?'🥇':($i===1?'🥈':($i===2?'🥉':($i+1))) ?>
      </div>
      <div style="display:flex;align-items:center;gap:.65rem;flex:1;min-width:0;">
        <div style="width:32px;height:32px;border-radius:10px;background:<?= h($u['color']??$clr) ?>;display:flex;align-items:center;justify-content:center;font-size:.8rem;font-weight:800;color:#fff;flex-shrink:0;">
          <?= mb_strtoupper(mb_substr($u['name'],0,1,'UTF-8'),'UTF-8') ?>
        </div>
        <div>
          <div style="font-size:.82rem;font-weight:600;"><?= h($u['name']) ?></div>
          <div style="font-size:.65rem;color:var(--t3);">
            <span style="color:<?= $clr ?>;"><?= $roleIco[$rl]??'' ?> <?= $roleLabels[$rl]??$rl ?></span>
            <?php if(!$u['is_active']): ?> · <span style="color:var(--red);">Pasif</span><?php endif; ?>
          </div>
        </div>
      </div>
      <div style="text-align:right;font-size:.8rem;font-weight:700;color:var(--green);font-family:var(--fm);">₺<?= number_format((float)$u['month_revenue'],0,'.','.') ?></div>
      <div style="text-align:right;font-size:.8rem;font-weight:700;font-family:var(--fm);">₺<?= number_format((float)$u['total_revenue'],0,'.','.') ?></div>
      <div style="text-align:right;font-size:.82rem;font-weight:600;"><?= (int)$u['completed_orders'] ?></div>
      <div style="text-align:right;font-size:.78rem;color:var(--t3);"><?= $avgDays>0?$avgDays.'g':'—' ?></div>
      <div style="display:flex;gap:.2rem;justify-content:flex-end;" onclick="event.stopPropagation()">
        <button class="btn btn-ghost btn-sm btn-edit-user" data-id="<?= $u['id'] ?>" style="padding:.25rem .4rem;font-size:.65rem;"><i class="ti ti-edit"></i></button>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- ── DETAY DRAWER ───────────────────────────────────── -->
<div class="det-drawer" id="detDrawer">
  <div class="det-overlay" id="detOverlay"></div>
  <div class="det-panel">
    <div class="det-head">
      <div style="display:flex;align-items:center;gap:.85rem;">
        <div id="detAv" style="width:50px;height:50px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:1.3rem;font-weight:800;color:#fff;"></div>
        <div>
          <div id="detName" style="font-size:.95rem;font-weight:700;"></div>
          <div id="detRole" style="font-size:.72rem;color:var(--t3);margin-top:.12rem;"></div>
        </div>
      </div>
      <div style="display:flex;gap:.4rem;margin-left:auto;">
        <button id="btnDetEdit" class="btn btn-outline btn-sm"><i class="ti ti-edit"></i> Duzenle</button>
        <button id="btnDetClose" style="width:28px;height:28px;border-radius:8px;background:var(--bg);border:none;cursor:pointer;color:var(--t3);display:flex;align-items:center;justify-content:center;"><i class="ti ti-x"></i></button>
      </div>
    </div>
    <div class="det-body" id="detBody">
      <div style="text-align:center;padding:3rem;color:var(--t3);"><i class="ti ti-loader-2" style="font-size:1.5rem;"></i></div>
    </div>
  </div>
</div>

<!-- ── FORM DRAWER ───────────────────────────────────── -->
<div class="side-drawer" id="formDrawer">
  <div class="side-overlay" id="formOverlay"></div>
  <div class="side-panel">
    <div class="side-head">
      <span style="font-size:.9rem;font-weight:700;" id="formTitle">Yeni Kullanici</span>
      <button id="btnFormClose" style="width:28px;height:28px;border-radius:8px;background:var(--bg);border:none;cursor:pointer;color:var(--t3);display:flex;align-items:center;justify-content:center;"><i class="ti ti-x"></i></button>
    </div>
    <div class="side-body">
      <div style="display:flex;flex-direction:column;gap:.85rem;">
        <input type="hidden" id="fId">
        <div class="fg"><label>Ad Soyad *</label><input type="text" id="fName" placeholder="Ahmet Yilmaz"></div>
        <div class="fg">
          <label>Rol</label>
          <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:.5rem;" id="rolePicker">
            <?php foreach(['technician'=>['🔧','Teknisyen'],'cashier'=>['💵','Kasiyer'],'manager'=>['👑','Yonetici']] as $rk=>[$ri,$rl]): ?>
            <div class="brand-pill <?= $rk==='technician'?'on':'' ?>" data-role="<?= $rk ?>" style="text-align:center;padding:.6rem .4rem;border-radius:11px;">
              <div style="font-size:1.1rem;"><?= $ri ?></div>
              <div style="font-size:.72rem;font-weight:600;"><?= $rl ?></div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="col2">
          <div class="fg"><label>Kullanici Adi *</label><input type="text" id="fUsername" autocomplete="off" style="font-family:var(--fm);"></div>
          <div class="fg"><label>Telefon</label><input type="text" id="fPhone" style="font-family:var(--fm);"></div>
        </div>
        <div class="fg">
          <label>Sifre <span id="passHint" style="font-weight:400;color:var(--t4);font-size:.7rem;">(zorunlu)</span></label>
          <div style="position:relative;">
            <input type="password" id="fPassword" autocomplete="new-password" style="padding-right:2.5rem;">
            <button id="btnShowPass" type="button" style="position:absolute;right:.75rem;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--t3);">
              <i class="ti ti-eye" id="passEyeIco"></i>
            </button>
          </div>
        </div>
        <div class="fg">
          <label>Kanban Rengi</label>
          <div style="display:flex;gap:.45rem;flex-wrap:wrap;align-items:center;" id="colorPicker">
            <?php foreach(['#0071e3','#22c55e','#f59e0b','#ef4444','#6366f1','#06b6d4','#f97316','#ec4899','#14b8a6','#8b5cf6'] as $i=>$c): ?>
            <div class="color-swatch <?= $i===0?'on':'' ?>" style="background:<?= $c ?>;" data-color="<?= $c ?>"></div>
            <?php endforeach; ?>
            <input type="color" id="customColor" value="#0071e3" style="width:26px;height:26px;padding:0;border:none;border-radius:50%;cursor:pointer;">
          </div>
          <input type="hidden" id="fColor" value="#0071e3">
          <div style="margin-top:.6rem;display:flex;align-items:center;gap:.6rem;">
            <div id="avPreview" style="width:38px;height:38px;border-radius:11px;background:#0071e3;display:flex;align-items:center;justify-content:center;font-size:.95rem;font-weight:800;color:#fff;transition:background .2s;">A</div>
            <span style="font-size:.7rem;color:var(--t3);">Kanban'da boyle gorunecek</span>
          </div>
        </div>
      </div>
    </div>
    <div class="side-foot">
      <button id="btnSaveUser" class="btn btn-primary" style="flex:1;justify-content:center;padding:.8rem;"><i class="ti ti-device-floppy"></i> Kaydet</button>
      <button id="btnCancelForm" class="btn btn-outline" style="padding:.8rem 1rem;">Iptal</button>
    </div>
  </div>
</div>

<script>
const SLUG_TH='<?= h($slug) ?>';
const BASE_TH='<?= BASE ?>';
const USERS=b64DecodeUTF8('<?= base64_encode(json_encode(array_column($users,null,"id"),JSON_UNESCAPED_UNICODE)) ?>');
const ROLE_LABELS=<?= json_encode($roleLabels,JSON_UNESCAPED_UNICODE) ?>;
const ROLE_COLORS=<?= json_encode($roleColors) ?>;
const ROLE_ICO=<?= json_encode($roleIco,JSON_UNESCAPED_UNICODE) ?>;
const ST_LBL={received:'Teslim Alindi',repair:'Onarimda',ready:'Hazir',delivered:'Teslim Edildi',cancelled:'Iptal'};
const ST_CLS={received:'s-received',repair:'s-repair',ready:'s-ready',delivered:'s-delivered',cancelled:'s-cancelled'};

function toast(msg,type='success'){const t=document.getElementById('toast');t.textContent=msg;t.className=type;t.style.display='block';clearTimeout(t._t);t._t=setTimeout(()=>t.style.display='none',3000);}

async function thAjax(data){
  const fd=new FormData();for(const[k,v]of Object.entries(data))fd.append(k,v);
  const r=await fetch(`${BASE_TH}/${SLUG_TH}/technicians`,{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
  const txt=await r.text();try{return JSON.parse(txt);}catch(e){return{ok:false,error:'Sunucu hatasi'};}
}

// ── Gorunum toggle ────────────────────────────────────────
let _curView='cards';
function setView(v){
  _curView=v;
  document.getElementById('secCards').style.display=v==='cards'?'':'none';
  document.getElementById('secLeader').style.display=v==='leader'?'':'none';
  document.getElementById('viewCards').style.cssText=v==='cards'?'border-radius:100px;padding:.3rem .75rem;font-size:.72rem;background:var(--surface);color:var(--t);border:none;font-family:var(--f);cursor:pointer;box-shadow:0 1px 3px rgba(0,0,0,.1);':'border-radius:100px;padding:.3rem .75rem;font-size:.72rem;background:transparent;color:var(--t3);border:none;font-family:var(--f);cursor:pointer;';
  document.getElementById('viewLeader').style.cssText=v==='leader'?'border-radius:100px;padding:.3rem .75rem;font-size:.72rem;background:var(--surface);color:var(--t);border:none;font-family:var(--f);cursor:pointer;box-shadow:0 1px 3px rgba(0,0,0,.1);':'border-radius:100px;padding:.3rem .75rem;font-size:.72rem;background:transparent;color:var(--t3);border:none;font-family:var(--f);cursor:pointer;';
}

// ── Detay Drawer ──────────────────────────────────────────
let _detUser=null;
async function openDetail(id){
  const u=USERS[id];if(!u)return;_detUser=u;
  const clr=u.color||ROLE_COLORS[u.role]||'#86868b';
  const av=document.getElementById('detAv');
  av.style.background=clr;av.style.boxShadow='0 4px 14px '+clr+'44';
  av.textContent=(u.name||'?').charAt(0).toUpperCase();
  document.getElementById('detName').textContent=u.name||'';
  document.getElementById('detRole').textContent=(ROLE_ICO[u.role]||'')+' '+(ROLE_LABELS[u.role]||u.role)+(u.phone?' · '+u.phone:'');
  document.getElementById('detBody').innerHTML='<div style="text-align:center;padding:3rem;color:var(--t3);"><i class="ti ti-loader-2" style="font-size:1.5rem;"></i></div>';
  document.getElementById('detDrawer').classList.add('open');
  document.body.style.overflow='hidden';
  const d=await thAjax({action:'get_detail',id});
  if(!d.ok){document.getElementById('detBody').innerHTML='<div style="padding:2rem;color:var(--red);">Veri yuklenemedi</div>';return;}
  renderDetail(u,d.monthly||[],d.recent||[],d.all||{});
}

function renderDetail(u,monthly,recent,all){
  const clr=u.color||ROLE_COLORS[u.role]||'#86868b';
  const maxM=Math.max(...monthly.map(m=>parseFloat(m.revenue)||0),1);
  const convRate=all.total>0?Math.round(all.completed/all.total*100):0;
  document.getElementById('detBody').innerHTML=`
    <!-- KPI barı -->
    <div style="display:grid;grid-template-columns:repeat(4,1fr);border-bottom:1px solid var(--border);">
      ${[
        ['Toplam Gelir','₺'+Number(all.revenue||0).toLocaleString('tr-TR'),'var(--green)'],
        ['Tamamlanan',(all.completed||0)+' servis',clr],
        ['Tamamlanma','%'+convRate,'var(--t)'],
        ['Ort.Sure',all.avg_days>0?Math.round(all.avg_days*10)/10+'g':'—','var(--t3)']
      ].map(([l,v,c],i)=>`<div style="text-align:center;padding:.75rem .3rem;${i<3?'border-right:1px solid var(--border);':''}">
        <div style="font-size:1rem;font-weight:800;color:${c};">${v}</div>
        <div style="font-size:.6rem;color:var(--t4);margin-top:.1rem;text-transform:uppercase;letter-spacing:.06em;">${l}</div>
      </div>`).join('')}
    </div>

    <!-- 6 Aylik grafik -->
    <div class="det-sec">
      <div class="det-sec-title">Son 6 Ay Gelir</div>
      ${monthly.length?`<div class="mini-chart">
        ${monthly.map(m=>{
          const pct=maxM>0?Math.max(2,Math.round(parseFloat(m.revenue)/maxM*100)):2;
          return `<div class="mini-col">
            <div style="flex:1;width:100%;display:flex;align-items:flex-end;">
              <div class="mini-bar" style="height:${pct}%;background:${clr}88;">
                <div class="mini-tip">${m.lbl}: ₺${Number(m.revenue).toLocaleString('tr-TR')}</div>
              </div>
            </div>
            <span class="mini-lbl">${m.lbl}</span>
          </div>`;
        }).join('')}
      </div>`:'<div style="text-align:center;padding:1.5rem;color:var(--t4);font-size:.78rem;">Veri yok</div>'}
    </div>

    <!-- Son servisler -->
    <div class="det-sec" style="border-bottom:none;">
      <div class="det-sec-title">Son Servisler</div>
      ${recent.length?recent.map(o=>`
        <div style="display:flex;align-items:center;gap:.65rem;padding:.45rem 0;border-bottom:1px solid var(--border);">
          <span class="badge ${ST_CLS[o.status]||'badge-gray'}" style="font-size:.6rem;flex-shrink:0;">${ST_LBL[o.status]||o.status}</span>
          <div style="flex:1;min-width:0;">
            <div style="font-size:.78rem;font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${o.customer_name} — ${o.device_model}</div>
            <div style="font-size:.63rem;color:var(--t4);font-family:monospace;">${o.tracking_code}</div>
          </div>
          ${o.service_fee>0?`<span style="font-size:.75rem;font-weight:700;color:var(--green);flex-shrink:0;">₺${Number(o.service_fee).toLocaleString('tr-TR')}</span>`:''}
        </div>`).join('')
      :'<div style="text-align:center;padding:1.5rem;color:var(--t4);font-size:.78rem;">Veri yok</div>'}
    </div>
  `;
}

function closeDetail(){document.getElementById('detDrawer').classList.remove('open');document.body.style.overflow='';}

// ── Form ──────────────────────────────────────────────────
let _selColor='#0071e3';
function openForm(id){
  const u=USERS[id]||{};
  document.getElementById('formTitle').textContent=id?'Kullanicii Duzenle':'Yeni Kullanici';
  document.getElementById('fId').value=id||0;
  document.getElementById('fName').value=u.name||'';
  document.getElementById('fUsername').value=u.username||'';
  document.getElementById('fPhone').value=u.phone||'';
  document.getElementById('fPassword').value='';
  document.getElementById('passHint').textContent=id?'(bos birakilirsa degismez)':'(zorunlu)';
  const role=u.role||'technician';
  document.querySelectorAll('#rolePicker .brand-pill').forEach(el=>el.classList.toggle('on',el.dataset.role===role));
  _selColor=u.color||'#0071e3';
  document.getElementById('fColor').value=_selColor;
  document.querySelectorAll('.color-swatch').forEach(s=>s.classList.toggle('on',s.dataset.color===_selColor));
  updateAvPreview(u.name||'',_selColor);
  document.getElementById('formDrawer').classList.add('open');
  document.body.style.overflow='hidden';
  setTimeout(()=>document.getElementById('fName').focus(),100);
}
function closeForm(){document.getElementById('formDrawer').classList.remove('open');document.body.style.overflow='';}
function selectColor(c){
  _selColor=c;document.getElementById('fColor').value=c;
  document.querySelectorAll('.color-swatch').forEach(s=>s.classList.toggle('on',s.dataset.color===c));
  updateAvPreview(document.getElementById('fName').value,c);
}
function updateAvPreview(name,color){
  const av=document.getElementById('avPreview');
  av.style.background=color||'#0071e3';
  av.textContent=(name||'A').charAt(0).toUpperCase();
}

async function saveUser(){
  const name=document.getElementById('fName').value.trim();
  const username=document.getElementById('fUsername').value.trim();
  if(!name||!username){toast('Ad ve kullanici adi zorunlu','error');return;}
  const role=document.querySelector('#rolePicker .brand-pill.on')?.dataset.role||'technician';
  const btn=document.getElementById('btnSaveUser');btn.disabled=true;btn.style.opacity='.6';
  const d=await thAjax({action:'save',id:document.getElementById('fId').value,name,username,role,
    phone:document.getElementById('fPhone').value.trim(),color:_selColor,
    password:document.getElementById('fPassword').value});
  btn.disabled=false;btn.style.opacity='1';
  if(d.ok){toast('Kaydedildi');closeForm();setTimeout(()=>location.reload(),500);}
  else toast(d.error||'Hata','error');
}

async function toggleActive(id,active){
  const d=await thAjax({action:'toggle_active',id,active});
  if(d.ok){toast(active?'Aktive edildi':'Pasife alindi');setTimeout(()=>location.reload(),500);}
  else toast(d.error,'error');
}

async function delUser(id,name){
  if(!confirm('"'+name+'" silinsin mi?'))return;
  const d=await thAjax({action:'delete',id});
  if(d.ok){toast('Silindi');setTimeout(()=>location.reload(),500);}
  else toast(d.error||'Hata','error');
}

// ── DOMContentLoaded ──────────────────────────────────────
document.addEventListener('DOMContentLoaded',function(){
  // Kart tiklama -> detay
  document.querySelectorAll('.user-card[data-id], .lb-row[data-id]').forEach(el=>{
    el.addEventListener('click',()=>openDetail(parseInt(el.dataset.id)));
  });
  // View toggle
  document.getElementById('viewCards').addEventListener('click',()=>setView('cards'));
  document.getElementById('viewLeader').addEventListener('click',()=>setView('leader'));
  // Yeni kullanici
  ['btnAddUser','btnAddEmpty'].forEach(id=>{const el=document.getElementById(id);if(el)el.addEventListener('click',()=>openForm(0));});
  // Duzenle butonlari
  document.querySelectorAll('.btn-edit-user').forEach(btn=>{
    btn.addEventListener('click',e=>{e.stopPropagation();openForm(parseInt(btn.dataset.id));});
  });
  // Toggle aktif
  document.querySelectorAll('.btn-toggle').forEach(btn=>{
    btn.addEventListener('click',e=>{e.stopPropagation();toggleActive(parseInt(btn.dataset.id),parseInt(btn.dataset.active));});
  });
  // Sil
  document.querySelectorAll('.btn-del-user').forEach(btn=>{
    btn.addEventListener('click',e=>{e.stopPropagation();delUser(parseInt(btn.dataset.id),btn.dataset.name);});
  });
  // Detay drawer
  document.getElementById('detOverlay').addEventListener('click',closeDetail);
  document.getElementById('btnDetClose').addEventListener('click',closeDetail);
  document.getElementById('btnDetEdit').addEventListener('click',()=>{closeDetail();openForm(_detUser?.id||0);});
  // Form drawer
  document.getElementById('formOverlay').addEventListener('click',closeForm);
  document.getElementById('btnFormClose').addEventListener('click',closeForm);
  document.getElementById('btnCancelForm').addEventListener('click',closeForm);
  document.getElementById('btnSaveUser').addEventListener('click',saveUser);
  // Rol secici
  document.querySelectorAll('#rolePicker .brand-pill').forEach(el=>{
    el.addEventListener('click',()=>{document.querySelectorAll('#rolePicker .brand-pill').forEach(e=>e.classList.remove('on'));el.classList.add('on');});
  });
  // Renk secici
  document.querySelectorAll('.color-swatch').forEach(s=>{s.addEventListener('click',()=>selectColor(s.dataset.color));});
  document.getElementById('customColor').addEventListener('input',function(){selectColor(this.value);});
  document.getElementById('fName').addEventListener('input',function(){updateAvPreview(this.value,_selColor);});
  // Sifre goster/gizle
  document.getElementById('btnShowPass').addEventListener('click',()=>{
    const inp=document.getElementById('fPassword');const ico=document.getElementById('passEyeIco');
    if(inp.type==='password'){inp.type='text';ico.className='ti ti-eye-off';}
    else{inp.type='password';ico.className='ti ti-eye';}
  });
  // ESC
  document.addEventListener('keydown',e=>{if(e.key==='Escape'){closeDetail();closeForm();}});
});
</script>

<?php include __DIR__.'/../layout/footer.php'; ?>
