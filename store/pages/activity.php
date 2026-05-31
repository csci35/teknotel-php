<?php
require_once __DIR__.'/../../core/db.php';
require_once __DIR__.'/../../core/auth.php';
require_store_login($storeId);

$pageTitle = 'Aktivite Günlüğü';
$pdo = db();

// ── Filtreler ─────────────────────────────────────────────
$search   = trim($_GET['q']     ?? '');
$modFil   = trim($_GET['mod']   ?? '');
$userFil  = trim($_GET['user']  ?? '');
$dateFil  = trim($_GET['date']  ?? ''); // today | week | month
$perPage  = 30;
$curPage  = max(1,(int)($_GET['p'] ?? 1));
$offset   = ($curPage-1)*$perPage;

$where = ['store_id=?'];
$params = [$storeId];

if ($search) {
    $like = '%'.$search.'%';
    $where[] = '(action LIKE ? OR detail LIKE ? OR user_name LIKE ?)';
    array_push($params,$like,$like,$like);
}
if ($modFil)  { $where[] = 'module=?'; $params[] = $modFil; }
if ($userFil) { $where[] = 'user_name=?'; $params[] = $userFil; }
if ($dateFil === 'today') { $where[] = 'DATE(created_at)=CURDATE()'; }
elseif ($dateFil === 'week')  { $where[] = 'created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)'; }
elseif ($dateFil === 'month') { $where[] = 'created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)'; }

$wStr = 'WHERE '.implode(' AND ', $where);

$totalStmt = $pdo->prepare("SELECT COUNT(*) FROM nx_activity_log $wStr");
$totalStmt->execute($params);
$totalCount = (int)$totalStmt->fetchColumn();
$pages = max(1,(int)ceil($totalCount/$perPage));

$logs = $pdo->prepare("SELECT * FROM nx_activity_log $wStr ORDER BY created_at DESC LIMIT $perPage OFFSET $offset");
$logs->execute($params);
$logs = $logs->fetchAll();

// Filtre seçenekleri
$modules = $pdo->query("SELECT DISTINCT module FROM nx_activity_log WHERE store_id=$storeId AND module!='' ORDER BY module")->fetchAll(PDO::FETCH_COLUMN);
$users   = $pdo->query("SELECT DISTINCT user_name FROM nx_activity_log WHERE store_id=$storeId AND user_name!='' ORDER BY user_name")->fetchAll(PDO::FETCH_COLUMN);

// İstatistikler
$todayCount  = (int)$pdo->query("SELECT COUNT(*) FROM nx_activity_log WHERE store_id=$storeId AND DATE(created_at)=CURDATE()")->fetchColumn();
$weekCount   = (int)$pdo->query("SELECT COUNT(*) FROM nx_activity_log WHERE store_id=$storeId AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)")->fetchColumn();
$totalAll    = (int)$pdo->query("SELECT COUNT(*) FROM nx_activity_log WHERE store_id=$storeId")->fetchColumn();

// Modül meta
$modMeta = [
    'customers' => ['icon'=>'ti-users',          'color'=>'#6366f1', 'bg'=>'rgba(99,102,241,.1)',  'label'=>'Müşteri'],
    'workorder' => ['icon'=>'ti-clipboard-list',  'color'=>'#0071e3', 'bg'=>'var(--blue-dim)',      'label'=>'Servis Kaydı'],
    'tracking'  => ['icon'=>'ti-tool',            'color'=>'#f59e0b', 'bg'=>'rgba(245,158,11,.1)', 'label'=>'Servis Takip'],
    'devices'   => ['icon'=>'ti-device-mobile',   'color'=>'#06b6d4', 'bg'=>'rgba(6,182,212,.1)',  'label'=>'Cihaz'],
    'parts'     => ['icon'=>'ti-package',         'color'=>'#22c55e', 'bg'=>'var(--green-dim)',    'label'=>'Parça'],
    'invoices'  => ['icon'=>'ti-file-invoice',    'color'=>'#8b5cf6', 'bg'=>'rgba(139,92,246,.1)', 'label'=>'Fatura'],
    'settings'  => ['icon'=>'ti-settings',        'color'=>'#86868b', 'bg'=>'var(--bg)',           'label'=>'Ayarlar'],
    'templates' => ['icon'=>'ti-message-2',       'color'=>'#25d366', 'bg'=>'rgba(37,211,102,.1)', 'label'=>'Şablon'],
    'technicians'=>['icon'=>'ti-user-check',      'color'=>'#f97316', 'bg'=>'rgba(249,115,22,.1)', 'label'=>'Kullanıcı'],
    'login'     => ['icon'=>'ti-login',           'color'=>'#0071e3', 'bg'=>'var(--blue-dim)',     'label'=>'Giriş'],
];

function modMeta(string $mod, array $meta): array {
    return $meta[$mod] ?? ['icon'=>'ti-activity','color'=>'var(--t3)','bg'=>'var(--bg)','label'=>$mod];
}

// Zaman formatı
function timeAgo(string $dt): string {
    $diff = time() - strtotime($dt);
    if ($diff < 60)    return $diff.'sn önce';
    if ($diff < 3600)  return (int)($diff/60).'dk önce';
    if ($diff < 86400) return (int)($diff/3600).'sa önce';
    if ($diff < 604800) return (int)($diff/86400).'g önce';
    return date('d.m.Y H:i', strtotime($dt));
}

include __DIR__.'/../layout/header.php';
?>

<style>
#toast{position:fixed;top:68px;right:20px;z-index:9999;padding:.65rem 1.1rem;border-radius:10px;font-size:.78rem;font-weight:500;display:none;box-shadow:0 4px 16px rgba(0,0,0,.1);}
#toast.success{background:var(--green);color:#fff;}
#toast.error{background:var(--red);color:#fff;}

.stat-bar{display:grid;grid-template-columns:repeat(3,1fr);gap:.75rem;margin-bottom:1.25rem;}
.stat-card{background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:.9rem 1.1rem;cursor:pointer;transition:all .15s;}
.stat-card:hover{border-color:var(--border2);}
.stat-card.active{border-color:var(--store-color);background:var(--blue-dim);}
.stat-val{font-size:1.45rem;font-weight:800;letter-spacing:-.04em;line-height:1;}
.stat-lbl{font-size:.68rem;color:var(--t3);margin-top:.25rem;}

/* Log listesi */
.log-list{display:flex;flex-direction:column;gap:0;}
.log-item{display:flex;align-items:flex-start;gap:.85rem;padding:.8rem 1.1rem;border-bottom:1px solid var(--border);transition:background .12s;position:relative;}
.log-item:hover{background:var(--bg);}
.log-item:last-child{border-bottom:none;}
.log-icon{width:34px;height:34px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:.88rem;flex-shrink:0;margin-top:.08rem;}
.log-action{font-size:.83rem;font-weight:600;color:var(--t);margin-bottom:.15rem;}
.log-detail{font-size:.75rem;color:var(--t2);line-height:1.5;}
.log-meta{display:flex;align-items:center;gap:.5rem;margin-top:.3rem;flex-wrap:wrap;}
.log-user{font-size:.68rem;font-weight:600;color:var(--store-color);display:flex;align-items:center;gap:.2rem;}
.log-mod{font-size:.62rem;padding:.12rem .42rem;border-radius:5px;font-weight:600;}
.log-time{font-size:.65rem;color:var(--t4);margin-left:auto;}
.log-record{font-size:.62rem;color:var(--t4);font-family:var(--fm);}

/* Filtre bar */
.filter-bar{display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;margin-bottom:.85rem;}
.filter-chip{display:flex;align-items:center;gap:.3rem;padding:.35rem .75rem;border-radius:100px;border:1.5px solid var(--border2);background:var(--surface);font-size:.72rem;font-weight:500;cursor:pointer;text-decoration:none;color:var(--t2);transition:all .12s;white-space:nowrap;}
.filter-chip:hover{border-color:var(--border2);background:var(--bg);}
.filter-chip.active{border-color:var(--store-color);background:var(--blue-dim);color:var(--store-color);}

/* Timeline çizgi */
.log-item::before{content:'';position:absolute;left:42px;top:54px;bottom:-1px;width:1px;background:var(--border);z-index:0;}
.log-item:last-child::before{display:none;}
</style>

<!-- İstatistik Barı -->
<div class="stat-bar">
  <a href="<?= BASE ?>/<?= h($slug) ?>/activity?date=today<?= $modFil?'&mod='.urlencode($modFil):'' ?>" class="stat-card <?= $dateFil==='today'?'active':'' ?>" style="text-decoration:none;">
    <div class="stat-val" style="color:var(--store-color);"><?= $todayCount ?></div>
    <div class="stat-lbl">📅 Bugün</div>
  </a>
  <a href="<?= BASE ?>/<?= h($slug) ?>/activity?date=week<?= $modFil?'&mod='.urlencode($modFil):'' ?>" class="stat-card <?= $dateFil==='week'?'active':'' ?>" style="text-decoration:none;">
    <div class="stat-val"><?= $weekCount ?></div>
    <div class="stat-lbl">📆 Son 7 Gün</div>
  </a>
  <a href="<?= BASE ?>/<?= h($slug) ?>/activity" class="stat-card <?= !$dateFil&&!$search&&!$modFil?'active':'' ?>" style="text-decoration:none;">
    <div class="stat-val" style="color:var(--t3);"><?= number_format($totalAll) ?></div>
    <div class="stat-lbl">📋 Toplam Kayıt</div>
  </a>
</div>

<!-- Üst Bar -->
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.85rem;flex-wrap:wrap;gap:.65rem;">
  <div style="display:flex;align-items:center;gap:.65rem;flex-wrap:wrap;">
    <div style="font-size:.95rem;font-weight:700;">Aktivite Günlüğü</div>
    <span style="font-size:.7rem;color:var(--t3);background:var(--bg);border:1px solid var(--border);border-radius:100px;padding:.12rem .6rem;"><?= number_format($totalCount) ?></span>
  </div>
  <div style="display:flex;align-items:center;gap:.4rem;background:var(--bg);border:1px solid var(--border2);border-radius:100px;padding:.38rem .85rem;">
    <i class="ti ti-search" style="font-size:13px;color:var(--t3);"></i>
    <input type="text" id="searchInp" value="<?= h($search) ?>" placeholder="İşlem, detay, kullanıcı..."
      style="border:none;background:transparent;outline:none;font-size:.78rem;width:200px;color:var(--t);">
  </div>
</div>

<!-- Filtre Bar -->
<div class="filter-bar">
  <!-- Modül filtreleri -->
  <a href="<?= BASE ?>/<?= h($slug) ?>/activity<?= $dateFil?'?date='.$dateFil:'' ?>" class="filter-chip <?= !$modFil?'active':'' ?>">
    <i class="ti ti-layout-grid" style="font-size:11px;"></i> Tümü
  </a>
  <?php foreach($modules as $m):
    $mm=modMeta($m,$modMeta);
  ?>
  <a href="<?= BASE ?>/<?= h($slug) ?>/activity?mod=<?= urlencode($m) ?><?= $dateFil?'&date='.$dateFil:'' ?>" class="filter-chip <?= $modFil===$m?'active':'' ?>" style="<?= $modFil===$m?'border-color:'.$mm['color'].';color:'.$mm['color'].';background:'.$mm['bg']:'' ?>">
    <i class="ti <?= $mm['icon'] ?>" style="font-size:11px;"></i> <?= $mm['label'] ?>
  </a>
  <?php endforeach; ?>

  <?php if($users): ?>
  <div style="width:1px;height:20px;background:var(--border);margin:0 .2rem;"></div>
  <select id="userFilter" style="padding:.3rem .65rem;border:1.5px solid var(--border2);border-radius:100px;font-size:.72rem;background:var(--surface);color:var(--t);outline:none;cursor:pointer;">
    <option value="">👤 Tüm Kullanıcılar</option>
    <?php foreach($users as $u): ?>
    <option value="<?= h($u) ?>" <?= $userFil===$u?'selected':'' ?>><?= h($u) ?></option>
    <?php endforeach; ?>
  </select>
  <?php endif; ?>
</div>

<!-- Log Listesi -->
<?php if($logs): ?>
<div class="card" style="padding:0;overflow:hidden;">
  <div class="log-list">
  <?php foreach($logs as $log):
    $mm = modMeta($log['module']??'',$modMeta);
    $ago = timeAgo($log['created_at']);
    $fullDate = date('d.m.Y H:i:s', strtotime($log['created_at']));
  ?>
  <div class="log-item">
    <div class="log-icon" style="background:<?= $mm['bg'] ?>;border:1px solid <?= $mm['color'] ?>22;">
      <i class="ti <?= $mm['icon'] ?>" style="color:<?= $mm['color'] ?>;font-size:15px;"></i>
    </div>
    <div style="flex:1;min-width:0;position:relative;z-index:1;">
      <div class="log-action"><?= h($log['action']) ?></div>
      <?php if($log['detail']??''): ?>
      <div class="log-detail"><?= h($log['detail']) ?></div>
      <?php endif; ?>
      <div class="log-meta">
        <?php if($log['user_name']): ?>
        <span class="log-user">
          <i class="ti ti-user" style="font-size:10px;"></i>
          <?= h($log['user_name']) ?>
        </span>
        <?php endif; ?>
        <?php if($log['module']): ?>
        <span class="log-mod" style="background:<?= $mm['bg'] ?>;color:<?= $mm['color'] ?>;"><?= $mm['label'] ?></span>
        <?php endif; ?>
        <?php if($log['record_id']??0): ?>
        <span class="log-record">#<?= $log['record_id'] ?></span>
        <?php endif; ?>
        <?php if($log['ip']??''): ?>
        <span style="font-size:.62rem;color:var(--t4);font-family:var(--fm);"><?= h($log['ip']) ?></span>
        <?php endif; ?>
        <span class="log-time" title="<?= $fullDate ?>"><?= $ago ?></span>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
  </div>

  <!-- Sayfalama -->
  <?php if($pages>1): ?>
  <div style="display:flex;align-items:center;justify-content:space-between;padding:.75rem 1.25rem;border-top:1px solid var(--border);flex-wrap:wrap;gap:.5rem;">
    <span style="font-size:.72rem;color:var(--t3);"><?= number_format($totalCount) ?> kayıt · Sayfa <?= $curPage ?>/<?= $pages ?></span>
    <div style="display:flex;gap:.3rem;" id="pagination"></div>
  </div>
  <?php endif; ?>
</div>

<?php else: ?>
<div class="card" style="text-align:center;padding:5rem 2rem;">
  <div style="font-size:3rem;margin-bottom:1rem;">📋</div>
  <div style="font-size:.95rem;font-weight:500;color:var(--t2);margin-bottom:.5rem;">
    <?= $search||$modFil?'Sonuç bulunamadı':'Henüz aktivite kaydı yok' ?>
  </div>
  <?php if($search||$modFil): ?>
  <a href="<?= BASE ?>/<?= h($slug) ?>/activity" class="btn btn-outline btn-sm" style="margin-top:.5rem;">Filtreyi Temizle</a>
  <?php endif; ?>
</div>
<?php endif; ?>

<script>
const SLUG_AC='<?= h($slug) ?>';
const BASE_AC='<?= BASE ?>';
const CUR_PAGE=<?= $curPage ?>;
const TOT_PAGES=<?= $pages ?>;
const SEARCH_Q='<?= addslashes($search) ?>';
const MOD_F='<?= addslashes($modFil) ?>';
const USER_F='<?= addslashes($userFil) ?>';
const DATE_F='<?= addslashes($dateFil) ?>';

function buildUrl(p){
  let u=`${BASE_AC}/${SLUG_AC}/activity?p=${p}`;
  if(SEARCH_Q) u+='&q='+encodeURIComponent(SEARCH_Q);
  if(MOD_F) u+='&mod='+encodeURIComponent(MOD_F);
  if(USER_F) u+='&user='+encodeURIComponent(USER_F);
  if(DATE_F) u+='&date='+DATE_F;
  return u;
}

document.addEventListener('DOMContentLoaded',function(){
  // Arama
  document.getElementById('searchInp').addEventListener('keydown',e=>{
    if(e.key==='Enter'){
      const q=e.target.value.trim();
      location.href=`${BASE_AC}/${SLUG_AC}/activity?q=${encodeURIComponent(q)}${MOD_F?'&mod='+encodeURIComponent(MOD_F):''}${DATE_F?'&date='+DATE_F:''}`;
    }
  });

  // Kullanıcı filtresi
  const usel=document.getElementById('userFilter');
  if(usel) usel.addEventListener('change',function(){
    const u=this.value;
    let url=`${BASE_AC}/${SLUG_AC}/activity?`;
    if(u) url+='user='+encodeURIComponent(u)+'&';
    if(MOD_F) url+='mod='+encodeURIComponent(MOD_F)+'&';
    if(DATE_F) url+='date='+DATE_F+'&';
    if(SEARCH_Q) url+='q='+encodeURIComponent(SEARCH_Q);
    location.href=url;
  });

  // Sayfalama
  const pag=document.getElementById('pagination');
  if(pag){
    if(CUR_PAGE>1){
      const b=document.createElement('button');b.className='btn btn-outline btn-sm';
      b.textContent='← Önceki';b.onclick=()=>location.href=buildUrl(CUR_PAGE-1);pag.appendChild(b);
    }
    const start=Math.max(1,CUR_PAGE-2),end=Math.min(TOT_PAGES,CUR_PAGE+2);
    for(let i=start;i<=end;i++){
      const b=document.createElement('button');
      b.className='btn btn-sm '+(i===CUR_PAGE?'btn-primary':'btn-outline');
      b.textContent=i;const p=i;b.onclick=()=>location.href=buildUrl(p);pag.appendChild(b);
    }
    if(CUR_PAGE<TOT_PAGES){
      const b=document.createElement('button');b.className='btn btn-outline btn-sm';
      b.textContent='Sonraki →';b.onclick=()=>location.href=buildUrl(CUR_PAGE+1);pag.appendChild(b);
    }
  }
});
</script>

<?php include __DIR__.'/../layout/footer.php'; ?>
