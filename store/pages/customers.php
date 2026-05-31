<?php
require_once __DIR__.'/../../core/db.php';
require_once __DIR__.'/../../core/auth.php';
require_store_login($storeId);

$pageTitle = 'Müşteriler';
$pdo = db();

// ── AJAX ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $d  = [
            'store_id'   => $storeId,
            'name'       => trim($_POST['name']       ?? ''),
            'phone'      => trim($_POST['phone']      ?? ''),
            'phone2'     => trim($_POST['phone2']     ?? ''),
            'email'      => trim($_POST['email']      ?? ''),
            'tc_no'      => trim($_POST['tc_no']      ?? ''),
            'birth_date' => trim($_POST['birth_date'] ?? '') ?: null,
            'address'    => trim($_POST['address']    ?? ''),
            'notes'      => trim($_POST['notes']      ?? ''),
            'tags'       => trim($_POST['tags']       ?? ''),
        ];
        if (!$d['name']) { echo json_encode(['ok'=>false,'error'=>'Ad zorunludur']); exit; }
        try {
            if ($id) {
                $d['id'] = $id;
                $pdo->prepare("UPDATE nx_customers SET name=:name,phone=:phone,phone2=:phone2,email=:email,
                    tc_no=:tc_no,birth_date=:birth_date,address=:address,notes=:notes,tags=:tags
                    WHERE id=:id AND store_id=:store_id")->execute($d);
                log_activity($storeId,'Müşteri güncellendi',$d['name'],'customers',$id);
            } else {
                $pdo->prepare("INSERT INTO nx_customers (store_id,name,phone,phone2,email,tc_no,birth_date,address,notes,tags)
                    VALUES (:store_id,:name,:phone,:phone2,:email,:tc_no,:birth_date,:address,:notes,:tags)")->execute($d);
                $id = (int)$pdo->lastInsertId();
                log_activity($storeId,'Yeni müşteri eklendi',$d['name'],'customers',$id);
            }
            echo json_encode(['ok'=>true,'id'=>$id]);
        } catch(Exception $e) { echo json_encode(['ok'=>false,'error'=>$e->getMessage()]); }
        exit;
    }

    if ($action === 'delete') {
        $id=(int)($_POST['id']??0);
        $pdo->prepare("DELETE FROM nx_customers WHERE id=? AND store_id=?")->execute([$id,$storeId]);
        echo json_encode(['ok'=>true]); exit;
    }

    if ($action === 'toggle_blacklist') {
        $id=(int)($_POST['id']??0);
        $on=(int)($_POST['on']??0);
        try { $pdo->exec("ALTER TABLE nx_customers ADD COLUMN IF NOT EXISTS is_blacklisted TINYINT(1) DEFAULT 0"); } catch(Exception $e){}
        $pdo->prepare("UPDATE nx_customers SET is_blacklisted=? WHERE id=? AND store_id=?")->execute([$on,$id,$storeId]);
        echo json_encode(['ok'=>true]); exit;
    }

    if ($action === 'get_orders') {
        $id=(int)($_POST['id']??0);
        $orders=$pdo->prepare("SELECT id,tracking_code,device_model,status,service_fee,created_at,delivery_date FROM nx_work_orders WHERE store_id=? AND customer_id=? ORDER BY created_at DESC LIMIT 20");
        $orders->execute([$storeId,$id]);
        echo json_encode(['ok'=>true,'data'=>$orders->fetchAll()]); exit;
    }

    if ($action === 'get_devices') {
        $id=(int)($_POST['id']??0);
        $devs=$pdo->prepare("SELECT * FROM nx_devices WHERE store_id=? AND customer_id=? ORDER BY created_at DESC LIMIT 20");
        $devs->execute([$storeId,$id]);
        echo json_encode(['ok'=>true,'data'=>$devs->fetchAll()]); exit;
    }

    echo json_encode(['ok'=>false,'error'=>'Bilinmeyen']); exit;
}

// ── Kolon ekle ────────────────────────────────────────────
try { $pdo->exec("ALTER TABLE nx_customers ADD COLUMN IF NOT EXISTS is_blacklisted TINYINT(1) DEFAULT 0"); } catch(Exception $e){}

// ── Veriler ───────────────────────────────────────────────
$perRaw  = (int)($_GET['per'] ?? 25);
$perPage = in_array($perRaw,[25,50,100]) ? $perRaw : 25;
$curPage = max(1,(int)($_GET['p']??1));
$search  = trim($_GET['q']??'');
$tagFil  = trim($_GET['tag']??'');
$offset  = ($curPage-1)*$perPage;

$where=['store_id=?']; $params=[$storeId];
if ($search) { $like='%'.$search.'%'; $where[]='(name LIKE ? OR phone LIKE ? OR phone2 LIKE ? OR email LIKE ? OR tc_no LIKE ?)'; array_push($params,$like,$like,$like,$like,$like); }
if ($tagFil) { $where[]='FIND_IN_SET(?,REPLACE(tags," ",""))'; $params[]=$tagFil; }
$wStr='WHERE '.implode(' AND ',$where);

$totalStmt=$pdo->prepare("SELECT COUNT(*) FROM nx_customers $wStr");
$totalStmt->execute($params); $totalCount=(int)$totalStmt->fetchColumn();
$pages=max(1,(int)ceil($totalCount/$perPage));

$listStmt=$pdo->prepare("SELECT * FROM nx_customers $wStr ORDER BY name ASC LIMIT $perPage OFFSET $offset");
$listStmt->execute($params); $customers=$listStmt->fetchAll();

// İstatistikler
$totalCusts=(int)$pdo->query("SELECT COUNT(*) FROM nx_customers WHERE store_id=$storeId")->fetchColumn();
$newThisMonth=(int)$pdo->query("SELECT COUNT(*) FROM nx_customers WHERE store_id=$storeId AND MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())")->fetchColumn();
$topSpender=$pdo->query("SELECT name,total_spent FROM nx_customers WHERE store_id=$storeId ORDER BY total_spent DESC LIMIT 1")->fetch();

$tagList=['VIP','Kurumsal','Öğrenci','Düzenli','Garantili','Sorunlu'];
$tagColors=['VIP'=>'#f59e0b','Kurumsal'=>'#6366f1','Öğrenci'=>'#0071e3','Düzenli'=>'#22c55e','Garantili'=>'#06b6d4','Sorunlu'=>'#ef4444'];
$tagBgs=['VIP'=>'rgba(245,158,11,.1)','Kurumsal'=>'rgba(99,102,241,.1)','Öğrenci'=>'var(--blue-dim)','Düzenli'=>'var(--green-dim)','Garantili'=>'rgba(6,182,212,.1)','Sorunlu'=>'rgba(239,68,68,.1)'];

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

/* Müşteri kartları */
.cust-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:.85rem;}
.cust-card{background:var(--surface);border:1px solid var(--border);border-radius:14px;padding:1.1rem 1.2rem;cursor:pointer;transition:all .18s;position:relative;overflow:hidden;}
.cust-card:hover{border-color:var(--border2);box-shadow:0 6px 20px rgba(0,0,0,.08);transform:translateY(-2px);}
.cust-card.blacklisted{opacity:.6;border-color:rgba(239,68,68,.3);background:rgba(239,68,68,.03);}
.cust-avatar{width:44px;height:44px;border-radius:13px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;font-weight:800;color:#fff;flex-shrink:0;}
.cust-name{font-size:.92rem;font-weight:700;color:var(--t);margin-bottom:.12rem;}
.cust-phone{font-size:.75rem;color:var(--t3);font-family:var(--fm);}
.cust-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:.4rem;margin-top:.85rem;}
.cust-stat{text-align:center;padding:.45rem .3rem;background:var(--bg);border-radius:8px;border:1px solid var(--border);}
.cust-stat-val{font-size:.95rem;font-weight:700;letter-spacing:-.02em;}
.cust-stat-lbl{font-size:.58rem;color:var(--t4);text-transform:uppercase;letter-spacing:.06em;margin-top:.08rem;}
.tag-chip{display:inline-flex;align-items:center;gap:.25rem;font-size:.65rem;font-weight:600;padding:.18rem .55rem;border-radius:100px;margin:.15rem .1rem;}

/* Detay Drawer */
.det-drawer{display:none;position:fixed;inset:0;z-index:400;}
.det-drawer.open{display:flex;}
.det-overlay{position:absolute;inset:0;background:rgba(0,0,0,.4);backdrop-filter:blur(4px);}
.det-panel{position:absolute;right:0;top:0;bottom:0;width:min(600px,100vw);background:var(--surface);border-left:1px solid var(--border2);display:flex;flex-direction:column;transform:translateX(100%);transition:transform .3s cubic-bezier(.22,1,.36,1);z-index:1;box-shadow:-12px 0 40px rgba(0,0,0,.15);}
.det-drawer.open .det-panel{transform:translateX(0);}
.det-body{flex:1;overflow-y:auto;}
.det-sec{padding:1rem 1.4rem;border-bottom:1px solid var(--border);}
.det-sec-title{font-size:.62rem;font-weight:700;color:var(--t3);text-transform:uppercase;letter-spacing:.1em;margin-bottom:.7rem;}

/* Form Drawer */
.form-drawer{display:none;position:fixed;inset:0;z-index:500;}
.form-drawer.open{display:flex;}
.form-overlay{position:absolute;inset:0;background:rgba(0,0,0,.45);backdrop-filter:blur(5px);}
.form-panel{position:absolute;right:0;top:0;bottom:0;width:min(520px,100vw);background:var(--surface);border-left:1px solid var(--border2);display:flex;flex-direction:column;transform:translateX(100%);transition:transform .3s cubic-bezier(.22,1,.36,1);z-index:1;}
.form-drawer.open .form-panel{transform:translateX(0);}
.drawer-head{display:flex;align-items:center;justify-content:space-between;padding:1rem 1.4rem;border-bottom:1px solid var(--border);flex-shrink:0;}
.drawer-body{flex:1;overflow-y:auto;padding:1.25rem 1.4rem;}
.drawer-foot{padding:.85rem 1.4rem;border-top:1px solid var(--border);display:flex;gap:.5rem;flex-shrink:0;}

/* Timeline */
.timeline{display:flex;flex-direction:column;gap:0;}
.tl-item{display:flex;gap:.85rem;padding:.55rem 0;}
.tl-dot{width:28px;height:28px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:.72rem;flex-shrink:0;margin-top:.1rem;}
.tl-line{width:2px;background:var(--border);margin:0 auto;flex-shrink:0;min-height:12px;}

/* Etiket seçici */
.tag-picker{display:flex;flex-wrap:wrap;gap:.4rem;}
.tag-opt{display:flex;align-items:center;gap:.35rem;padding:.35rem .75rem;border-radius:100px;border:1.5px solid var(--border2);cursor:pointer;font-size:.75rem;font-weight:500;transition:all .15s;background:var(--bg);}
.tag-opt.on{border-width:2px;}
</style>

<div id="toast"></div>

<!-- İstatistik Barı -->
<div class="stat-bar">
  <div class="stat-card">
    <div class="stat-val"><?= number_format($totalCusts) ?></div>
    <div class="stat-lbl">👥 Toplam Müşteri</div>
  </div>
  <div class="stat-card">
    <div class="stat-val" style="color:var(--store-color);">+<?= $newThisMonth ?></div>
    <div class="stat-lbl">✨ Bu Ay Yeni</div>
  </div>
  <div class="stat-card">
    <?php if($topSpender && $topSpender['total_spent']>0): ?>
    <div class="stat-val" style="color:var(--green);font-size:1.2rem;">₺<?= number_format($topSpender['total_spent'],0,'.','.') ?></div>
    <div class="stat-lbl">🏆 En Çok: <?= h(mb_substr($topSpender['name'],0,18,'UTF-8')) ?></div>
    <?php else: ?>
    <div class="stat-val">—</div>
    <div class="stat-lbl">🏆 En Çok Harcayan</div>
    <?php endif; ?>
  </div>
</div>

<!-- Üst Bar -->
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1rem;flex-wrap:wrap;gap:.75rem;">
  <div style="display:flex;align-items:center;gap:.65rem;flex-wrap:wrap;">
    <div style="font-size:1rem;font-weight:700;">Müşteriler</div>
    <span style="font-size:.7rem;color:var(--t3);background:var(--bg);border:1px solid var(--border);border-radius:100px;padding:.12rem .6rem;"><?= $totalCount ?></span>
    <?php if($tagFil): ?>
    <div style="display:flex;align-items:center;gap:.35rem;background:var(--blue-dim);border:1px solid rgba(0,113,227,.2);border-radius:100px;padding:.2rem .65rem;">
      <span style="font-size:.7rem;color:var(--store-color);font-weight:500;"><?= h($tagFil) ?></span>
      <a href="<?= BASE ?>/<?= h($slug) ?>/customers" style="color:var(--store-color);font-size:.7rem;font-weight:600;text-decoration:none;">✕</a>
    </div>
    <?php endif; ?>
  </div>
  <div style="display:flex;gap:.4rem;align-items:center;flex-wrap:wrap;">
    <!-- Arama -->
    <div style="display:flex;align-items:center;gap:.4rem;background:var(--bg);border:1px solid var(--border2);border-radius:100px;padding:.38rem .85rem;">
      <i class="ti ti-search" style="font-size:13px;color:var(--t3);"></i>
      <input type="text" id="searchInp" value="<?= h($search) ?>" placeholder="İsim, telefon, TC..."
        autocomplete="off" style="border:none;background:transparent;outline:none;font-size:.78rem;width:180px;color:var(--t);">
    </div>
    <button id="btnAddCust" class="btn btn-primary btn-sm"><i class="ti ti-user-plus"></i> Yeni Müşteri</button>
  </div>
</div>

<!-- Etiket Filtresi -->
<div style="display:flex;gap:.4rem;flex-wrap:wrap;margin-bottom:1rem;">
  <a href="<?= BASE ?>/<?= h($slug) ?>/customers<?= $search?'?q='.urlencode($search):'' ?>" class="btn btn-sm <?= !$tagFil?'btn-primary':'btn-outline' ?>" style="border-radius:100px;font-size:.72rem;">Tümü</a>
  <?php foreach($tagList as $tg): ?>
  <a href="<?= BASE ?>/<?= h($slug) ?>/customers?tag=<?= urlencode($tg) ?><?= $search?'&q='.urlencode($search):'' ?>"
     class="btn btn-sm" style="border-radius:100px;font-size:.72rem;background:<?= $tagFil===$tg?($tagBgs[$tg]??'var(--bg)'):'' ?>;color:<?= $tagFil===$tg?($tagColors[$tg]??'var(--t)'):'' ?>;border:1.5px solid <?= $tagFil===$tg?($tagColors[$tg]??'var(--border)').'33':'var(--border2)' ?>;">
    <?= h($tg) ?>
  </a>
  <?php endforeach; ?>
</div>

<!-- Müşteri Kartları -->
<?php if($customers): ?>
<div class="cust-grid">
<?php foreach($customers as $c):
  // Avatar rengi — ismin baş harfine göre
  $colors=['#0071e3','#22c55e','#f59e0b','#ef4444','#6366f1','#06b6d4','#f97316','#ec4899','#14b8a6','#8b5cf6'];
  $avatarColor=$colors[abs(crc32($c['name']))%count($colors)];
  $firstLetter=mb_strtoupper(mb_substr($c['name'],0,1,'UTF-8'),'UTF-8');
  $tags=array_filter(array_map('trim',explode(',',$c['tags']??'')));
  $isBlacklisted=(bool)($c['is_blacklisted']??0);
  $totalSvc=(int)($c['total_services']??0);
  $totalSpent=(float)($c['total_spent']??0);
  $daysSince=$c['created_at']?(int)floor((time()-strtotime($c['created_at']))/86400):0;
?>
<div class="cust-card <?= $isBlacklisted?'blacklisted':'' ?>" data-id="<?= $c['id'] ?>">
  <?php if($isBlacklisted): ?>
  <div style="position:absolute;top:.65rem;right:.65rem;font-size:.62rem;font-weight:700;background:rgba(239,68,68,.12);color:var(--red);padding:.2rem .55rem;border-radius:100px;border:1px solid rgba(239,68,68,.25);">⛔ Kara Liste</div>
  <?php endif; ?>

  <div style="display:flex;align-items:flex-start;gap:.85rem;margin-bottom:.85rem;">
    <div class="cust-avatar" style="background:<?= $avatarColor ?>;"><?= $firstLetter ?></div>
    <div style="flex:1;min-width:0;">
      <div class="cust-name"><?= h($c['name']) ?></div>
      <?php if($c['phone']): ?>
      <div class="cust-phone"><?= h($c['phone']) ?></div>
      <?php endif; ?>
      <?php if($c['email']): ?>
      <div style="font-size:.7rem;color:var(--t4);"><?= h($c['email']) ?></div>
      <?php endif; ?>
      <?php if($tags): ?>
      <div style="margin-top:.35rem;">
        <?php foreach($tags as $tg): if(!isset($tagColors[$tg])) continue; ?>
        <span class="tag-chip" style="background:<?= $tagBgs[$tg]??'var(--bg)' ?>;color:<?= $tagColors[$tg]??'var(--t)' ?>;border:1px solid <?= ($tagColors[$tg]??'var(--border)').'22' ?>;">
          <?= h($tg) ?>
        </span>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- İstatistikler -->
  <div class="cust-stats">
    <div class="cust-stat">
      <div class="cust-stat-val" style="color:var(--store-color);"><?= $totalSvc ?></div>
      <div class="cust-stat-lbl">Servis</div>
    </div>
    <div class="cust-stat">
      <div class="cust-stat-val" style="color:var(--green);font-size:<?= $totalSpent>9999?'.75rem':'.95rem' ?>;">
        <?= $totalSpent>0?'₺'.number_format($totalSpent,0,'.','.') :'—' ?>
      </div>
      <div class="cust-stat-lbl">Harcama</div>
    </div>
    <div class="cust-stat">
      <div class="cust-stat-val" style="font-size:.75rem;color:var(--t3);"><?= $daysSince<365?$daysSince.'g':round($daysSince/365,1).'y' ?></div>
      <div class="cust-stat-lbl">Müşteri</div>
    </div>
  </div>

  <!-- Alt: Butonlar -->
  <div style="display:flex;align-items:center;justify-content:space-between;margin-top:.85rem;padding-top:.75rem;border-top:1px solid var(--border);">
    <div style="display:flex;gap:.3rem;">
      <?php if($c['phone']): ?>
      <a href="tel:<?= h($c['phone']) ?>" onclick="event.stopPropagation()" class="btn btn-ghost btn-sm" title="Ara" style="padding:.3rem .5rem;"><i class="ti ti-phone"></i></a>
      <a href="https://wa.me/90<?= preg_replace('/\D/','',$c['phone']) ?>" target="_blank" onclick="event.stopPropagation()" class="btn btn-sm" title="WhatsApp" style="padding:.3rem .5rem;background:#25d366;color:#fff;border:none;"><i class="ti ti-brand-whatsapp"></i></a>
      <?php endif; ?>
    </div>
    <div style="display:flex;gap:.3rem;">
      <button class="btn btn-ghost btn-sm btn-edit-cust" data-id="<?= $c['id'] ?>" title="Düzenle" style="padding:.3rem .5rem;">
        <i class="ti ti-edit"></i>
      </button>
      <a href="<?= BASE ?>/<?= h($slug) ?>/workorder?cust_id=<?= $c['id'] ?>&cust_name=<?= urlencode($c['name']) ?>&cust_phone=<?= urlencode($c['phone']??'') ?>" onclick="event.stopPropagation()" class="btn btn-sm btn-outline" style="font-size:.7rem;padding:.3rem .6rem;">
        <i class="ti ti-clipboard-plus"></i> Servis
      </a>
    </div>
  </div>
</div>
<?php endforeach; ?>
</div>

<?php else: ?>
<div class="card" style="text-align:center;padding:5rem 2rem;">
  <i class="ti ti-users" style="font-size:3rem;color:var(--t4);display:block;margin-bottom:1rem;"></i>
  <div style="font-size:.95rem;font-weight:500;color:var(--t2);margin-bottom:.5rem;"><?= $search||$tagFil?'Sonuç bulunamadı':'Henüz müşteri yok' ?></div>
  <div style="font-size:.8rem;color:var(--t3);margin-bottom:1.5rem;"><?= $search?'Farklı bir arama deneyin':'İlk müşteriyi ekleyerek başla' ?></div>
  <?php if(!$search&&!$tagFil): ?>
  <button id="btnAddEmpty" class="btn btn-primary"><i class="ti ti-user-plus"></i> Müşteri Ekle</button>
  <?php endif; ?>
</div>
<?php endif; ?>

<!-- Sayfalama -->
<?php if($pages>1): ?>
<div style="display:flex;align-items:center;justify-content:center;gap:.4rem;margin-top:1.5rem;flex-wrap:wrap;" id="pagination">
</div>
<?php endif; ?>

<!-- ── DETAY DRAWER ───────────────────────────────────────── -->
<div class="det-drawer" id="detDrawer">
  <div class="det-overlay" id="detOverlay"></div>
  <div class="det-panel">
    <div class="drawer-head">
      <div>
        <div id="detName" style="font-size:.95rem;font-weight:700;"></div>
        <div id="detPhone" style="font-size:.72rem;color:var(--t3);font-family:var(--fm);margin-top:.15rem;"></div>
      </div>
      <div style="display:flex;gap:.4rem;">
        <button id="btnDetEdit" class="btn btn-outline btn-sm"><i class="ti ti-edit"></i> Düzenle</button>
        <button id="btnDetClose" style="width:28px;height:28px;border-radius:8px;background:var(--bg);border:none;cursor:pointer;color:var(--t3);display:flex;align-items:center;justify-content:center;"><i class="ti ti-x"></i></button>
      </div>
    </div>
    <div class="det-body" id="detBody"></div>
  </div>
</div>

<!-- ── FORM DRAWER ───────────────────────────────────────── -->
<div class="form-drawer" id="formDrawer">
  <div class="form-overlay" id="formOverlay"></div>
  <div class="form-panel">
    <div class="drawer-head">
      <span style="font-size:.9rem;font-weight:700;" id="formTitle">Yeni Müşteri</span>
      <button id="btnFormClose" style="width:28px;height:28px;border-radius:8px;background:var(--bg);border:none;cursor:pointer;color:var(--t3);display:flex;align-items:center;justify-content:center;"><i class="ti ti-x"></i></button>
    </div>
    <div class="drawer-body">
      <input type="hidden" id="fId">
      <div style="display:flex;flex-direction:column;gap:.85rem;">
        <div class="fg"><label>Ad Soyad *</label><input type="text" id="fName" placeholder="Ahmet Yılmaz"></div>
        <div class="col2">
          <div class="fg"><label>Telefon</label><input type="text" id="fPhone" placeholder="05xx xxx xx xx" style="font-family:var(--fm);"></div>
          <div class="fg"><label>Telefon 2</label><input type="text" id="fPhone2" placeholder="Opsiyonel" style="font-family:var(--fm);"></div>
        </div>
        <div class="col2">
          <div class="fg"><label>E-posta</label><input type="email" id="fEmail"></div>
          <div class="fg"><label>TC Kimlik</label><input type="text" id="fTc" maxlength="11" style="font-family:var(--fm);"></div>
        </div>
        <div class="col2">
          <div class="fg"><label>Doğum Tarihi</label><input type="date" id="fBirth"></div>
          <div class="fg"><label>Şehir / İlçe</label><input type="text" id="fCity" placeholder="İzmir"></div>
        </div>
        <div class="fg"><label>Adres</label><textarea id="fAddress" style="min-height:55px;"></textarea></div>

        <!-- Etiket seçici -->
        <div class="fg">
          <label>Etiketler</label>
          <div class="tag-picker" id="tagPicker">
            <?php foreach($tagList as $tg): ?>
            <div class="tag-opt" data-tag="<?= h($tg) ?>" style="color:<?= $tagColors[$tg]??'var(--t)' ?>;">
              <?= h($tg) ?>
            </div>
            <?php endforeach; ?>
          </div>
          <input type="hidden" id="fTags">
        </div>

        <div class="fg"><label>Notlar</label><textarea id="fNotes" placeholder="Özel not..." style="min-height:55px;"></textarea></div>
      </div>
    </div>
    <div class="drawer-foot">
      <button id="btnSaveCust" class="btn btn-primary" style="flex:1;justify-content:center;padding:.8rem;">Kaydet</button>
      <button id="btnCancelForm" class="btn btn-outline" style="padding:.8rem 1rem;">İptal</button>
    </div>
  </div>
</div>

<script>
const SLUG_CU='<?= h($slug) ?>';
const BASE_CU='<?= BASE ?>';
const CUSTS=b64DecodeUTF8('<?= base64_encode(json_encode(array_column($customers,null,"id"),JSON_UNESCAPED_UNICODE)) ?>');
const CUR_PAGE=<?= $curPage ?>;
const TOT_PAGES=<?= $pages ?>;
const SEARCH_Q='<?= addslashes($search) ?>';
const TAG_F='<?= addslashes($tagFil) ?>';
const PER_PAGE=<?= $perPage ?>;
const TAG_COLORS={VIP:'#f59e0b',Kurumsal:'#6366f1',"Öğrenci":'#0071e3',"Düzenli":'#22c55e',"Garantili":'#06b6d4',"Sorunlu":'#ef4444'};
const ST_LBL={received:'Teslim Alındı',diagnosis:'Teşhis',repair:'Onarımda',ready:'Hazır',delivered:'Teslim Edildi',cancelled:'İptal'};
const ST_CLS={received:'s-received',repair:'s-repair',ready:'s-ready',delivered:'s-delivered',cancelled:'s-cancelled'};

function toast(msg,type='success'){const t=document.getElementById('toast');t.textContent=msg;t.className=type;t.style.display='block';clearTimeout(t._t);t._t=setTimeout(()=>t.style.display='none',3000);}

async function custAjax(data){
  const fd=new FormData();for(const[k,v]of Object.entries(data))fd.append(k,v);
  const r=await fetch(`${BASE_CU}/${SLUG_CU}/customers`,{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
  const txt=await r.text();try{return JSON.parse(txt);}catch(e){return{ok:false,error:'Sunucu hatası'};}
}

function buildUrl(p){
  let u=`${BASE_CU}/${SLUG_CU}/customers?p=${p}`;
  if(SEARCH_Q) u+='&q='+encodeURIComponent(SEARCH_Q);
  if(TAG_F) u+='&tag='+encodeURIComponent(TAG_F);
  u+='&per='+PER_PAGE;
  return u;
}

// ── Detay Drawer ──────────────────────────────────────────
let _detCust=null;
async function openDetail(id){
  const c=CUSTS[id];if(!c)return;_detCust=c;
  document.getElementById('detName').textContent=c.name;
  document.getElementById('detPhone').textContent=c.phone||'';
  document.getElementById('detBody').innerHTML='<div style="text-align:center;padding:3rem;color:var(--t3);"><i class="ti ti-loader-2" style="font-size:1.5rem;"></i></div>';
  document.getElementById('detDrawer').classList.add('open');
  document.body.style.overflow='hidden';
  const [od,dd]=await Promise.all([
    custAjax({action:'get_orders',id}),
    custAjax({action:'get_devices',id}),
  ]);
  renderDetail(c,od.data||[],dd.data||[],'orders');
}

function renderDetail(c,orders,devices,activeTab){
  const tags=(c.tags||'').split(',').map(t=>t.trim()).filter(Boolean);
  const colors=['#0071e3','#22c55e','#f59e0b','#ef4444','#6366f1','#06b6d4','#f97316','#ec4899'];
  const avatarColor=colors[Math.abs(c.name.split('').reduce((a,b)=>a+b.charCodeAt(0),0))%colors.length];
  const totalSpent=Number(c.total_spent||0);

  document.getElementById('detBody').innerHTML=`
    <div style="padding:1.25rem 1.4rem;background:linear-gradient(135deg,var(--bg),var(--surface));border-bottom:1px solid var(--border);display:flex;align-items:center;gap:1rem;">
      <div style="width:56px;height:56px;border-radius:16px;background:${avatarColor};display:flex;align-items:center;justify-content:center;font-size:1.4rem;font-weight:800;color:#fff;flex-shrink:0;box-shadow:0 4px 14px ${avatarColor}44;">${c.name.charAt(0).toUpperCase()}</div>
      <div style="flex:1;min-width:0;">
        <div style="font-size:1rem;font-weight:700;margin-bottom:.25rem;">${c.name}</div>
        <div style="display:flex;flex-wrap:wrap;gap:.3rem;">
          ${c.phone?`<span style="font-size:.75rem;color:var(--t3);font-family:monospace;">${c.phone}</span>`:''}
          ${tags.map(t=>`<span style="font-size:.62rem;font-weight:600;padding:.12rem .45rem;border-radius:100px;background:${TAG_COLORS[t]||'var(--bg)'}22;color:${TAG_COLORS[t]||'var(--t3)'};">${t}</span>`).join('')}
        </div>
      </div>
    </div>
    <div style="display:grid;grid-template-columns:repeat(4,1fr);border-bottom:1px solid var(--border);">
      ${[['Servis',c.total_services||0,'var(--store-color)'],['Harcama',totalSpent>0?'₺'+Number(totalSpent).toLocaleString('tr-TR'):'—','var(--green)'],['Cihaz',devices.length,'#6366f1'],['Gün',Math.floor((Date.now()-new Date(c.created_at).getTime())/86400000),'var(--t3)']].map(([lbl,val,clr],i)=>`<div style="text-align:center;padding:.72rem .3rem;${i<3?'border-right:1px solid var(--border);':''}"><div style="font-size:.98rem;font-weight:800;color:${clr};">${val}</div><div style="font-size:.6rem;color:var(--t4);margin-top:.1rem;text-transform:uppercase;letter-spacing:.06em;">${lbl}</div></div>`).join('')}
    </div>
    <div style="display:flex;border-bottom:1px solid var(--border);background:var(--bg);">
      <button class="det-tab" data-tab="info" style="flex:1;padding:.62rem;font-size:.73rem;font-weight:600;border:none;background:transparent;cursor:pointer;color:${activeTab==='info'?'var(--store-color)':'var(--t3)'};border-bottom:2px solid ${activeTab==='info'?'var(--store-color)':'transparent'};font-family:var(--f);"><i class="ti ti-user" style="margin-right:.25rem;font-size:12px;"></i>Bilgiler</button>
      <button class="det-tab" data-tab="orders" style="flex:1;padding:.62rem;font-size:.73rem;font-weight:600;border:none;background:transparent;cursor:pointer;color:${activeTab==='orders'?'var(--store-color)':'var(--t3)'};border-bottom:2px solid ${activeTab==='orders'?'var(--store-color)':'transparent'};font-family:var(--f);"><i class="ti ti-tool" style="margin-right:.25rem;font-size:12px;"></i>Servisler ${orders.length?`<span style="background:var(--blue-dim);color:var(--store-color);border-radius:100px;padding:.02rem .35rem;font-size:.58rem;font-weight:700;">${orders.length}</span>`:''}</button>
      <button class="det-tab" data-tab="devices" style="flex:1;padding:.62rem;font-size:.73rem;font-weight:600;border:none;background:transparent;cursor:pointer;color:${activeTab==='devices'?'#6366f1':'var(--t3)'};border-bottom:2px solid ${activeTab==='devices'?'#6366f1':'transparent'};font-family:var(--f);"><i class="ti ti-device-mobile" style="margin-right:.25rem;font-size:12px;"></i>Cihazlar ${devices.length?`<span style="background:rgba(99,102,241,.1);color:#6366f1;border-radius:100px;padding:.02rem .35rem;font-size:.58rem;font-weight:700;">${devices.length}</span>`:''}</button>
    </div>

    <div id="tab-info" style="display:${activeTab==='info'?'':'none'};">
      <div class="det-sec">
        <div class="det-sec-title">Kişisel Bilgiler</div>
        <div style="font-size:.82rem;">
          ${c.phone?`<div style="display:flex;align-items:center;gap:.65rem;padding:.4rem 0;border-bottom:1px solid var(--border);"><span style="color:var(--t3);min-width:90px;">Telefon</span><span style="font-family:monospace;font-weight:500;">${c.phone}</span><a href="tel:${c.phone}" class="btn btn-ghost btn-sm" style="margin-left:auto;padding:.2rem .45rem;font-size:.65rem;"><i class="ti ti-phone"></i></a></div>`:''}
          ${c.phone2?`<div style="display:flex;align-items:center;gap:.65rem;padding:.4rem 0;border-bottom:1px solid var(--border);"><span style="color:var(--t3);min-width:90px;">Telefon 2</span><span style="font-family:monospace;">${c.phone2}</span></div>`:''}
          ${c.email?`<div style="display:flex;align-items:center;gap:.65rem;padding:.4rem 0;border-bottom:1px solid var(--border);"><span style="color:var(--t3);min-width:90px;">E-posta</span><span>${c.email}</span></div>`:''}
          ${c.tc_no?`<div style="display:flex;align-items:center;gap:.65rem;padding:.4rem 0;border-bottom:1px solid var(--border);"><span style="color:var(--t3);min-width:90px;">TC No</span><span style="font-family:monospace;">${c.tc_no}</span></div>`:''}
          ${c.birth_date?`<div style="display:flex;align-items:center;gap:.65rem;padding:.4rem 0;border-bottom:1px solid var(--border);"><span style="color:var(--t3);min-width:90px;">Doğum</span><span>${new Date(c.birth_date).toLocaleDateString('tr-TR',{day:'2-digit',month:'long',year:'numeric'})}</span></div>`:''}
          ${c.address?`<div style="display:flex;align-items:flex-start;gap:.65rem;padding:.4rem 0;"><span style="color:var(--t3);min-width:90px;">Adres</span><span style="line-height:1.5;">${c.address}</span></div>`:''}
        </div>
      </div>
      ${c.notes?`<div class="det-sec"><div class="det-sec-title">Notlar</div><div style="font-size:.82rem;color:var(--t2);line-height:1.65;background:var(--bg);border-radius:9px;padding:.7rem .9rem;">${c.notes}</div></div>`:''}
      <div class="det-sec" style="border-bottom:none;">
        <div class="det-sec-title">Aksiyonlar</div>
        <div style="display:flex;flex-direction:column;gap:.4rem;">
          <a href="${BASE_CU}/${SLUG_CU}/workorder?cust_id=${c.id}&cust_name=${encodeURIComponent(c.name)}&cust_phone=${encodeURIComponent(c.phone||'')}" class="btn btn-outline" style="justify-content:flex-start;gap:.6rem;"><i class="ti ti-clipboard-plus"></i> Yeni Servis Kaydı</a>
          ${c.phone?`<a href="https://wa.me/90${(c.phone||'').replace(/\D/g,'').replace(/^0/,'')}" target="_blank" class="btn btn-outline" style="justify-content:flex-start;gap:.6rem;color:#25d366;border-color:rgba(37,211,102,.3);"><i class="ti ti-brand-whatsapp"></i> WhatsApp Gönder</a>`:''}
          <button id="btnToggleBlacklist" class="btn btn-outline" style="justify-content:flex-start;gap:.6rem;color:${c.is_blacklisted?'var(--green)':'var(--red)'};border-color:${c.is_blacklisted?'rgba(34,197,94,.3)':'rgba(239,68,68,.2)'};">
            <i class="ti ti-${c.is_blacklisted?'check':'ban'}"></i> ${c.is_blacklisted?'Kara Listeden Çıkar':'Kara Listeye Al'}
          </button>
          <button id="btnDelCust" class="btn btn-outline" style="justify-content:flex-start;gap:.6rem;color:var(--red);border-color:rgba(239,68,68,.2);"><i class="ti ti-trash"></i> Müşteriyi Sil</button>
        </div>
      </div>
    </div>

    <div id="tab-orders" style="display:${activeTab==='orders'?'':'none'};">
      <div class="det-sec" style="border-bottom:none;">
        ${orders.length?orders.map((o,i)=>`
          <div style="display:flex;align-items:center;gap:.75rem;padding:.65rem 0;border-bottom:1px solid var(--border);">
            <div style="width:30px;height:30px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:.8rem;flex-shrink:0;background:${o.status==='delivered'?'var(--green-dim)':o.status==='ready'?'rgba(34,197,94,.08)':'var(--blue-dim)'};">${o.status==='delivered'?'✓':o.status==='ready'?'✅':'🔧'}</div>
            <div style="flex:1;min-width:0;">
              <div style="font-size:.82rem;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${o.device_model||'—'}</div>
              <div style="display:flex;align-items:center;gap:.4rem;margin-top:.15rem;flex-wrap:wrap;">
                <span class="badge ${ST_CLS[o.status]||'badge-gray'}" style="font-size:.6rem;">${ST_LBL[o.status]||o.status}</span>
                ${o.service_fee>0?`<span style="font-size:.72rem;color:var(--green);font-weight:700;">₺${Number(o.service_fee).toLocaleString('tr-TR')}</span>`:''}
              </div>
              <div style="font-size:.65rem;color:var(--t4);font-family:monospace;margin-top:.1rem;">${o.tracking_code} · ${new Date(o.created_at).toLocaleDateString('tr-TR')}</div>
            </div>
            <div style="display:flex;gap:.25rem;flex-shrink:0;">
              <a href="${BASE_CU}/${SLUG_CU}/tracking?view=${o.id}" target="_blank" class="btn btn-ghost btn-sm" style="padding:.28rem .45rem;font-size:.65rem;" title="Servis Takibinde Aç">
                <i class="ti ti-external-link" style="font-size:12px;"></i>
              </a>
              <a href="${BASE_CU}/${SLUG_CU}/tracking?intake=${o.id}" target="_blank" class="btn btn-ghost btn-sm" style="padding:.28rem .45rem;font-size:.65rem;" title="Teslim Alma Tutanağı">
                <i class="ti ti-file-description" style="font-size:12px;"></i>
              </a>
              ${o.status==='delivered'?`<a href="${BASE_CU}/${SLUG_CU}/tracking?pdf=${o.id}" target="_blank" class="btn btn-sm" style="padding:.28rem .45rem;font-size:.65rem;background:var(--green-dim);color:var(--green);border:1px solid rgba(34,197,94,.25);" title="Teslim Formu PDF">
                <i class="ti ti-file-text" style="font-size:12px;"></i>
              </a>`:''}
            </div>
          </div>`).join('')
        :'<div style="text-align:center;padding:2.5rem;color:var(--t4);font-size:.8rem;">Henüz servis kaydı yok</div>'}
      </div>
    </div>

    <div id="tab-devices" style="display:${activeTab==='devices'?'':'none'};">
      <div class="det-sec" style="border-bottom:none;">
        ${devices.length?`<div style="display:flex;flex-direction:column;gap:.5rem;">
          ${devices.map(d=>{
            const m=(d.model||'').toLowerCase();
            const ico=m.includes('iphone')?'📱':m.includes('ipad')?'📟':m.includes('mac')?'💻':m.includes('watch')?'⌚':m.includes('airpod')?'🎧':'📱';
            const clr=m.includes('iphone')?'#1d1d1f':m.includes('ipad')?'#0071e3':m.includes('mac')?'#6366f1':m.includes('watch')?'#ff375f':'#86868b';
            return `<div style="display:flex;align-items:center;gap:.85rem;padding:.75rem .9rem;background:var(--surface);border:1px solid var(--border);border-radius:11px;">
              <div style="width:38px;height:38px;border-radius:11px;background:${clr}18;border:1.5px solid ${clr}28;display:flex;align-items:center;justify-content:center;font-size:1.1rem;flex-shrink:0;">${ico}</div>
              <div style="flex:1;min-width:0;">
                <div style="font-size:.85rem;font-weight:700;margin-bottom:.18rem;">${d.model}</div>
                <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center;">
                  ${d.color?`<span style="font-size:.68rem;color:var(--t3);">🎨 ${d.color}</span>`:''}
                  ${d.storage?`<span style="font-size:.68rem;color:var(--t3);">💾 ${d.storage}</span>`:''}
                  ${d.imei?`<span style="font-size:.67rem;color:var(--t4);font-family:monospace;">${d.imei}</span>`:''}
                </div>
                ${d.serial_no?`<div style="font-size:.65rem;color:var(--t4);font-family:monospace;margin-top:.1rem;">Seri: ${d.serial_no}</div>`:''}
              </div>
              <a href="${BASE_CU}/${SLUG_CU}/devices" class="btn btn-ghost btn-sm" style="font-size:.65rem;padding:.25rem .45rem;flex-shrink:0;" title="Cihazlar sayfasına git"><i class="ti ti-arrow-right"></i></a>
            </div>`;
          }).join('')}
          <a href="${BASE_CU}/${SLUG_CU}/devices?customer_id=${c.id}" class="btn btn-outline btn-sm" style="justify-content:center;margin-top:.25rem;"><i class="ti ti-device-mobile"></i> Tüm Cihazları Göster</a>
        </div>`
        :`<div style="text-align:center;padding:2.5rem;color:var(--t4);">
          <div style="font-size:2rem;margin-bottom:.65rem;">📱</div>
          <div style="font-size:.82rem;margin-bottom:.5rem;">Kayıtlı cihaz yok</div>
          <a href="${BASE_CU}/${SLUG_CU}/devices" class="btn btn-outline btn-sm">Cihaz Ekle</a>
        </div>`}
      </div>
    </div>
  `;

  setTimeout(()=>{
    document.querySelectorAll('.det-tab').forEach(btn=>{
      btn.addEventListener('click',()=>{
        const tab=btn.dataset.tab;
        document.querySelectorAll('.det-tab').forEach(b=>{b.style.color='var(--t3)';b.style.borderBottomColor='transparent';});
        btn.style.color=tab==='devices'?'#6366f1':'var(--store-color)';
        btn.style.borderBottomColor=tab==='devices'?'#6366f1':'var(--store-color)';
        ['info','orders','devices'].forEach(t=>{const el=document.getElementById('tab-'+t);if(el)el.style.display=t===tab?'':'none';});
      });
    });
    const btnBl=document.getElementById('btnToggleBlacklist');
    if(btnBl) btnBl.addEventListener('click',()=>toggleBlacklist(c.id,!c.is_blacklisted));
    const btnDel=document.getElementById('btnDelCust');
    if(btnDel) btnDel.addEventListener('click',()=>delCust(c.id,c.name));
  },50);
}

function closeDetail(){document.getElementById('detDrawer').classList.remove('open');document.body.style.overflow='';}

// ── Form Drawer ───────────────────────────────────────────
let _selTags=new Set();

function openForm(id){
  const c=CUSTS[id]||{};
  document.getElementById('formTitle').textContent=id?'Müşteriyi Düzenle':'Yeni Müşteri';
  document.getElementById('fId').value=id||0;
  document.getElementById('fName').value=c.name||'';
  document.getElementById('fPhone').value=c.phone||'';
  document.getElementById('fPhone2').value=c.phone2||'';
  document.getElementById('fEmail').value=c.email||'';
  document.getElementById('fTc').value=c.tc_no||'';
  document.getElementById('fBirth').value=c.birth_date||'';
  document.getElementById('fAddress').value=c.address||'';
  document.getElementById('fNotes').value=c.notes||'';
  // Etiketler
  _selTags=new Set((c.tags||'').split(',').map(t=>t.trim()).filter(Boolean));
  updateTagUI();
  document.getElementById('formDrawer').classList.add('open');
  document.body.style.overflow='hidden';
  setTimeout(()=>document.getElementById('fName').focus(),100);
}

function closeForm(){document.getElementById('formDrawer').classList.remove('open');document.body.style.overflow='';}

function updateTagUI(){
  document.querySelectorAll('.tag-opt').forEach(el=>{
    const tag=el.dataset.tag;
    const on=_selTags.has(tag);
    el.classList.toggle('on',on);
    const clr=TAG_COLORS[tag]||'var(--t)';
    el.style.background=on?clr+'18':'var(--bg)';
    el.style.borderColor=on?clr:'var(--border2)';
  });
  document.getElementById('fTags').value=[..._selTags].join(',');
}

async function saveCust(){
  const name=document.getElementById('fName').value.trim();
  if(!name){toast('Ad zorunludur','error');return;}
  const btn=document.getElementById('btnSaveCust');
  btn.disabled=true;btn.style.opacity='.6';
  const d=await custAjax({
    action:'save',id:document.getElementById('fId').value,
    name,phone:document.getElementById('fPhone').value.trim(),
    phone2:document.getElementById('fPhone2').value.trim(),
    email:document.getElementById('fEmail').value.trim(),
    tc_no:document.getElementById('fTc').value.trim(),
    birth_date:document.getElementById('fBirth').value,
    address:document.getElementById('fAddress').value.trim(),
    notes:document.getElementById('fNotes').value.trim(),
    tags:[..._selTags].join(','),
  });
  btn.disabled=false;btn.style.opacity='1';
  if(d.ok){toast('Kaydedildi ✓');closeForm();setTimeout(()=>location.reload(),500);}
  else toast(d.error||'Hata','error');
}

async function delCust(id,name){
  if(!confirm('"'+name+'" silinsin mi? Bu işlem geri alınamaz.'))return;
  const d=await custAjax({action:'delete',id});
  if(d.ok){toast('Silindi');closeDetail();setTimeout(()=>location.reload(),500);}
  else toast(d.error,'error');
}

async function toggleBlacklist(id,on){
  const d=await custAjax({action:'toggle_blacklist',id,on:on?1:0});
  if(d.ok){toast(on?'Kara listeye alındı':'Kara listeden çıkarıldı');closeDetail();setTimeout(()=>location.reload(),500);}
  else toast(d.error,'error');
}

// ── DOMContentLoaded ──────────────────────────────────────
document.addEventListener('DOMContentLoaded',function(){
  // Kart tıklama
  document.querySelectorAll('.cust-card[data-id]').forEach(card=>{
    card.addEventListener('click',()=>openDetail(parseInt(card.dataset.id)));
  });
  // Düzenle butonları
  document.querySelectorAll('.btn-edit-cust').forEach(btn=>{
    btn.addEventListener('click',e=>{e.stopPropagation();openForm(parseInt(btn.dataset.id));});
  });
  // Yeni müşteri
  ['btnAddCust','btnAddEmpty'].forEach(id=>{
    const el=document.getElementById(id);
    if(el) el.addEventListener('click',()=>openForm(0));
  });
  // Detay drawer
  document.getElementById('detOverlay').addEventListener('click',closeDetail);
  document.getElementById('btnDetClose').addEventListener('click',closeDetail);
  document.getElementById('btnDetEdit').addEventListener('click',()=>{closeDetail();openForm(_detCust?.id||0);});
  // Form drawer
  document.getElementById('formOverlay').addEventListener('click',closeForm);
  document.getElementById('btnFormClose').addEventListener('click',closeForm);
  document.getElementById('btnCancelForm').addEventListener('click',closeForm);
  document.getElementById('btnSaveCust').addEventListener('click',saveCust);
  // Etiket seçici
  document.querySelectorAll('.tag-opt').forEach(el=>{
    el.addEventListener('click',()=>{
      const tag=el.dataset.tag;
      if(_selTags.has(tag))_selTags.delete(tag);else _selTags.add(tag);
      updateTagUI();
    });
  });
  // Arama
  document.getElementById('searchInp').addEventListener('keydown',e=>{
    if(e.key==='Enter'){
      const q=e.target.value.trim();
      location.href=`${BASE_CU}/${SLUG_CU}/customers?q=${encodeURIComponent(q)}`;
    }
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
