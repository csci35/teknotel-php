<?php
require_once __DIR__.'/../../core/db.php';
require_once __DIR__.'/../../core/auth.php';
require_store_login($storeId);

$pageTitle = 'Parça Stok';
$pdo = db();

// Kolon ekle
try {
    $pdo->exec("ALTER TABLE nx_parts ADD COLUMN IF NOT EXISTS location VARCHAR(50) DEFAULT ''");
    $pdo->exec("ALTER TABLE nx_parts ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
} catch(Exception $e){}

// ── AJAX ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $d  = [
            'store_id'   => $storeId,
            'name'       => trim($_POST['name']       ?? ''),
            'category'   => trim($_POST['category']   ?? ''),
            'brand'      => trim($_POST['brand']       ?? ''),
            'sku'        => trim($_POST['sku']         ?? ''),
            'stock'      => (int)($_POST['stock']      ?? 0),
            'min_stock'  => (int)($_POST['min_stock']  ?? 3),
            'cost_price' => floatval($_POST['cost_price'] ?? 0),
            'sell_price' => floatval($_POST['sell_price'] ?? 0),
            'location'   => trim($_POST['location']   ?? ''),
            'notes'      => trim($_POST['notes']      ?? ''),
        ];
        if (!$d['name']) { echo json_encode(['ok'=>false,'error'=>'Parça adı zorunludur']); exit; }
        try {
            if ($id) {
                $d['id'] = $id;
                $pdo->prepare("UPDATE nx_parts SET name=:name,category=:category,brand=:brand,sku=:sku,
                    stock=:stock,min_stock=:min_stock,cost_price=:cost_price,sell_price=:sell_price,
                    location=:location,notes=:notes WHERE id=:id AND store_id=:store_id")->execute($d);
                log_activity($storeId,'Parça güncellendi',$d['name'],'parts',$id);
            } else {
                $pdo->prepare("INSERT INTO nx_parts (store_id,name,category,brand,sku,stock,min_stock,cost_price,sell_price,location,notes)
                    VALUES (:store_id,:name,:category,:brand,:sku,:stock,:min_stock,:cost_price,:sell_price,:location,:notes)")->execute($d);
                $id = (int)$pdo->lastInsertId();
                log_activity($storeId,'Parça eklendi',$d['name'],'parts',$id);
            }
            echo json_encode(['ok'=>true,'id'=>$id]);
        } catch(Exception $e) { echo json_encode(['ok'=>false,'error'=>$e->getMessage()]); }
        exit;
    }

    if ($action === 'adjust_stock') {
        $id  = (int)($_POST['id']??0);
        $qty = (int)($_POST['qty']??0);
        $op  = $_POST['op']??'add'; // add | sub | set
        if ($op==='add')      $pdo->prepare("UPDATE nx_parts SET stock=stock+? WHERE id=? AND store_id=?")->execute([$qty,$id,$storeId]);
        elseif ($op==='sub')  $pdo->prepare("UPDATE nx_parts SET stock=GREATEST(0,stock-?) WHERE id=? AND store_id=?")->execute([$qty,$id,$storeId]);
        else                  $pdo->prepare("UPDATE nx_parts SET stock=? WHERE id=? AND store_id=?")->execute([$qty,$id,$storeId]);
        $new=$pdo->prepare("SELECT stock FROM nx_parts WHERE id=?");$new->execute([$id]);$new=(int)$new->fetchColumn();
        log_activity($storeId,'Stok güncellendi','#'.$id.' → '.$new,'parts',$id);
        echo json_encode(['ok'=>true,'stock'=>$new]); exit;
    }

    if ($action === 'delete') {
        $id=(int)($_POST['id']??0);
        $pdo->prepare("DELETE FROM nx_parts WHERE id=? AND store_id=?")->execute([$id,$storeId]);
        echo json_encode(['ok'=>true]); exit;
    }

    if ($action === 'toggle') {
        $id=(int)($_POST['id']??0);$on=(int)($_POST['active']??1);
        $pdo->prepare("UPDATE nx_parts SET is_active=? WHERE id=? AND store_id=?")->execute([$on,$id,$storeId]);
        echo json_encode(['ok'=>true]); exit;
    }

    echo json_encode(['ok'=>false,'error'=>'Bilinmeyen']); exit;
}

// ── Veriler ───────────────────────────────────────────────
$search   = trim($_GET['q']??'');
$catFil   = trim($_GET['cat']??'');
$stockFil = trim($_GET['stock']??''); // low | out | ok
$perPage  = 30;
$curPage  = max(1,(int)($_GET['p']??1));
$offset   = ($curPage-1)*$perPage;

$where=['store_id=?']; $params=[$storeId];
if ($search) { $like='%'.$search.'%'; $where[]='(name LIKE ? OR sku LIKE ? OR brand LIKE ?)'; array_push($params,$like,$like,$like); }
if ($catFil) { $where[]='category=?'; $params[]=$catFil; }
if ($stockFil==='out')  $where[]='stock=0';
if ($stockFil==='low')  $where[]='stock>0 AND stock<=min_stock';
if ($stockFil==='ok')   $where[]='stock>min_stock';
$wStr='WHERE '.implode(' AND ',$where);

$totalStmt=$pdo->prepare("SELECT COUNT(*) FROM nx_parts $wStr");
$totalStmt->execute($params); $totalCount=(int)$totalStmt->fetchColumn();
$pages=max(1,(int)ceil($totalCount/$perPage));

$parts=$pdo->prepare("SELECT * FROM nx_parts $wStr ORDER BY is_active DESC,name ASC LIMIT $perPage OFFSET $offset");
$parts->execute($params); $parts=$parts->fetchAll();

// Kategoriler
$cats=$pdo->query("SELECT category,COUNT(*) as cnt FROM nx_parts WHERE store_id=$storeId AND category!='' GROUP BY category ORDER BY cnt DESC")->fetchAll();

// İstatistikler
$totalParts  = (int)$pdo->query("SELECT COUNT(*) FROM nx_parts WHERE store_id=$storeId AND is_active=1")->fetchColumn();
$lowStock    = (int)$pdo->query("SELECT COUNT(*) FROM nx_parts WHERE store_id=$storeId AND is_active=1 AND stock>0 AND stock<=min_stock")->fetchColumn();
$outOfStock  = (int)$pdo->query("SELECT COUNT(*) FROM nx_parts WHERE store_id=$storeId AND is_active=1 AND stock=0")->fetchColumn();
$totalValue  = (float)$pdo->query("SELECT COALESCE(SUM(stock*cost_price),0) FROM nx_parts WHERE store_id=$storeId AND is_active=1")->fetchColumn();

// Kar marjı hesabı
function margin($cost,$sell):string {
    if(!$cost||!$sell) return '—';
    $m=round(($sell-$cost)/$sell*100,1);
    return $m.'%';
}

include __DIR__.'/../layout/header.php';
?>

<style>
#toast{position:fixed;top:68px;right:20px;z-index:9999;padding:.65rem 1.1rem;border-radius:10px;font-size:.78rem;font-weight:500;display:none;box-shadow:0 4px 16px rgba(0,0,0,.1);}
#toast.success{background:var(--green);color:#fff;}
#toast.error{background:var(--red);color:#fff;}

/* Stat bar */
.stat-bar{display:grid;grid-template-columns:repeat(4,1fr);gap:.75rem;margin-bottom:1.25rem;}
.stat-card{background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:.9rem 1.1rem;cursor:pointer;transition:all .15s;}
.stat-card:hover{border-color:var(--border2);}
.stat-card.active{border-color:var(--store-color);background:var(--blue-dim);}
.stat-val{font-size:1.45rem;font-weight:800;letter-spacing:-.04em;line-height:1;}
.stat-lbl{font-size:.68rem;color:var(--t3);margin-top:.25rem;}

/* Stok durumu */
.stock-badge{display:inline-flex;align-items:center;gap:.25rem;font-size:.65rem;font-weight:700;padding:.2rem .55rem;border-radius:6px;}
.stock-ok{background:var(--green-dim);color:var(--green);}
.stock-low{background:rgba(245,158,11,.1);color:#d97706;}
.stock-out{background:rgba(239,68,68,.1);color:var(--red);}

/* Stok bar */
.stock-bar{height:5px;background:var(--bg);border-radius:100px;overflow:hidden;margin-top:.3rem;}
.stock-fill{height:100%;border-radius:100px;transition:width .5s cubic-bezier(.22,1,.36,1);}

/* Parça kartları */
.parts-table{width:100%;}
.parts-table th{font-size:.65rem;font-weight:700;color:var(--t3);text-transform:uppercase;letter-spacing:.08em;padding:.65rem 1rem;border-bottom:2px solid var(--border);text-align:left;white-space:nowrap;}
.parts-table td{padding:.7rem 1rem;border-bottom:1px solid var(--border);font-size:.82rem;vertical-align:middle;}
.parts-table tr:last-child td{border-bottom:none;}
.parts-table tr:hover td{background:var(--bg);}
.parts-table tr.inactive td{opacity:.5;}

/* Stok ayarlayıcı */
.stock-adj{display:flex;align-items:center;gap:.3rem;}
.stock-btn{width:26px;height:26px;border-radius:7px;border:1px solid var(--border2);background:var(--bg);cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:.85rem;font-weight:700;transition:all .12s;}
.stock-btn:hover{background:var(--border2);}
.stock-num{font-size:.9rem;font-weight:700;min-width:32px;text-align:center;font-family:var(--fm);}

/* Kategori sidebar */
.cat-item{display:flex;align-items:center;justify-content:space-between;padding:.45rem .75rem;border-radius:8px;cursor:pointer;font-size:.8rem;transition:background .12s;text-decoration:none;color:inherit;}
.cat-item:hover{background:var(--bg);}
.cat-item.active{background:var(--blue-dim);color:var(--store-color);font-weight:600;}

/* Form drawer */
.side-drawer{display:none;position:fixed;inset:0;z-index:500;}
.side-drawer.open{display:flex;}
.side-overlay{position:absolute;inset:0;background:rgba(0,0,0,.45);backdrop-filter:blur(5px);}
.side-panel{position:absolute;right:0;top:0;bottom:0;width:min(520px,100vw);background:var(--surface);border-left:1px solid var(--border2);display:flex;flex-direction:column;transform:translateX(100%);transition:transform .3s cubic-bezier(.22,1,.36,1);z-index:1;box-shadow:-12px 0 40px rgba(0,0,0,.15);}
.side-drawer.open .side-panel{transform:translateX(0);}
.side-head{display:flex;align-items:center;justify-content:space-between;padding:1rem 1.4rem;border-bottom:1px solid var(--border);flex-shrink:0;}
.side-body{flex:1;overflow-y:auto;padding:1.25rem 1.4rem;}
.side-foot{padding:.85rem 1.4rem;border-top:1px solid var(--border);display:flex;gap:.5rem;flex-shrink:0;}

/* Margin göstergesi */
.margin-pill{font-size:.65rem;font-weight:700;padding:.18rem .5rem;border-radius:6px;margin-left:.35rem;}
.margin-good{background:var(--green-dim);color:var(--green);}
.margin-warn{background:rgba(245,158,11,.1);color:#d97706;}
.margin-bad{background:rgba(239,68,68,.1);color:var(--red);}
</style>

<div id="toast"></div>

<!-- İstatistik Barı -->
<div class="stat-bar">
  <div class="stat-card <?= !$stockFil?'active':'' ?>" id="filterAll">
    <div class="stat-val"><?= $totalParts ?></div>
    <div class="stat-lbl">📦 Toplam Parça</div>
  </div>
  <div class="stat-card <?= $stockFil==='ok'?'active':'' ?>" id="filterOk">
    <div class="stat-val" style="color:var(--green);"><?= $totalParts-$lowStock-$outOfStock ?></div>
    <div class="stat-lbl">✅ Stok Yeterli</div>
  </div>
  <div class="stat-card <?= $stockFil==='low'?'active':'' ?>" id="filterLow">
    <div class="stat-val" style="color:var(--orange);"><?= $lowStock ?></div>
    <div class="stat-lbl">⚠️ Düşük Stok</div>
  </div>
  <div class="stat-card <?= $stockFil==='out'?'active':'' ?>" id="filterOut">
    <div class="stat-val" style="color:var(--red);"><?= $outOfStock ?></div>
    <div class="stat-lbl">🚫 Stok Tükendi</div>
  </div>
</div>

<div style="display:grid;grid-template-columns:180px 1fr;gap:1rem;align-items:start;">

<!-- Sol: Kategori + Stok Değeri -->
<div style="display:flex;flex-direction:column;gap:.75rem;position:sticky;top:72px;">
  <div class="card" style="padding:.65rem;">
    <div style="font-size:.65rem;font-weight:700;color:var(--t3);text-transform:uppercase;letter-spacing:.08em;padding:.3rem .75rem .55rem;">Kategoriler</div>
    <a href="<?= BASE ?>/<?= h($slug) ?>/parts<?= $search?'?q='.urlencode($search):'' ?>" class="cat-item <?= !$catFil?'active':'' ?>">
      <span>Tümü</span><span style="font-size:.7rem;color:var(--t4);"><?= $totalParts ?></span>
    </a>
    <?php foreach($cats as $c): ?>
    <a href="<?= BASE ?>/<?= h($slug) ?>/parts?cat=<?= urlencode($c['category']) ?>" class="cat-item <?= $catFil===$c['category']?'active':'' ?>">
      <span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:110px;"><?= h($c['category']) ?></span>
      <span style="font-size:.7rem;color:var(--t4);"><?= $c['cnt'] ?></span>
    </a>
    <?php endforeach; ?>
    <div style="border-top:1px solid var(--border);margin:.5rem 0;"></div>
    <button id="btnAddPart" class="btn btn-primary btn-sm" style="width:100%;justify-content:center;">
      <i class="ti ti-plus"></i> Parça Ekle
    </button>
  </div>

  <!-- Stok Değeri -->
  <div class="card" style="padding:.9rem 1rem;">
    <div style="font-size:.65rem;font-weight:600;color:var(--t3);text-transform:uppercase;letter-spacing:.08em;margin-bottom:.5rem;">Stok Değeri</div>
    <div style="font-size:1.1rem;font-weight:800;color:var(--green);">₺<?= number_format($totalValue,0,'.','.') ?></div>
    <div style="font-size:.65rem;color:var(--t4);margin-top:.15rem;">Maliyet bazında</div>
  </div>
</div>

<!-- Sağ: Tablo -->
<div>
  <!-- Arama + Üst bar -->
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.85rem;flex-wrap:wrap;gap:.65rem;">
    <div style="display:flex;align-items:center;gap:.65rem;">
      <div style="font-size:.95rem;font-weight:700;"><?= $catFil?h($catFil):'Tüm Parçalar' ?></div>
      <span style="font-size:.7rem;color:var(--t3);background:var(--bg);border:1px solid var(--border);border-radius:100px;padding:.12rem .6rem;"><?= $totalCount ?></span>
    </div>
    <div style="display:flex;align-items:center;gap:.4rem;background:var(--bg);border:1px solid var(--border2);border-radius:100px;padding:.38rem .85rem;">
      <i class="ti ti-search" style="font-size:13px;color:var(--t3);"></i>
      <input type="text" id="searchInp" value="<?= h($search) ?>" placeholder="Parça adı, SKU, marka..."
        style="border:none;background:transparent;outline:none;font-size:.78rem;width:200px;color:var(--t);">
    </div>
  </div>

  <!-- Tablo -->
  <div class="card" style="padding:0;overflow:hidden;">
    <div style="overflow-x:auto;">
    <table class="parts-table">
      <thead>
        <tr>
          <th>Parça</th>
          <th>SKU / Marka</th>
          <th>Stok</th>
          <th style="text-align:center;">Stok Ayarla</th>
          <th style="text-align:right;">Maliyet</th>
          <th style="text-align:right;">Satış</th>
          <th style="text-align:right;">Marj</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach($parts as $p):
        $stockPct = $p['min_stock']>0 ? min(100,round($p['stock']/$p['min_stock']*100)) : ($p['stock']>0?100:0);
        $stockStatus = $p['stock']===0?'out':($p['stock']<=$p['min_stock']?'low':'ok');
        $stockClr = $stockStatus==='out'?'var(--red)':($stockStatus==='low'?'var(--orange)':'var(--green)');
        $stockLbl = $stockStatus==='out'?'Tükendi':($stockStatus==='low'?'Düşük':'Yeterli');
        $margin = $p['cost_price']>0&&$p['sell_price']>0 ? round(($p['sell_price']-$p['cost_price'])/$p['sell_price']*100,1) : null;
        $marginCls = $margin===null?'':($margin>=40?'margin-good':($margin>=20?'margin-warn':'margin-bad'));
      ?>
      <tr class="<?= !$p['is_active']?'inactive':'' ?>">
        <td>
          <div style="font-weight:600;margin-bottom:.15rem;"><?= h($p['name']) ?></div>
          <?php if($p['category']): ?>
          <span style="font-size:.65rem;background:var(--bg);border:1px solid var(--border);color:var(--t3);padding:.1rem .4rem;border-radius:5px;"><?= h($p['category']) ?></span>
          <?php endif; ?>
          <?php if($p['location']): ?>
          <span style="font-size:.65rem;color:var(--t4);margin-left:.25rem;">📍 <?= h($p['location']) ?></span>
          <?php endif; ?>
        </td>
        <td>
          <?php if($p['sku']): ?><div style="font-family:var(--fm);font-size:.75rem;font-weight:500;"><?= h($p['sku']) ?></div><?php endif; ?>
          <?php if($p['brand']): ?><div style="font-size:.7rem;color:var(--t3);"><?= h($p['brand']) ?></div><?php endif; ?>
          <?php if(!$p['sku']&&!$p['brand']): ?><span style="color:var(--t4);">—</span><?php endif; ?>
        </td>
        <td>
          <div style="display:flex;align-items:center;gap:.5rem;">
            <span class="stock-badge stock-<?= $stockStatus ?>"><?= $stockLbl ?></span>
            <span style="font-size:.82rem;font-weight:700;color:<?= $stockClr ?>;font-family:var(--fm);"><?= $p['stock'] ?></span>
          </div>
          <div class="stock-bar" style="width:80px;">
            <div class="stock-fill" style="width:<?= min(100,$stockPct) ?>%;background:<?= $stockClr ?>;"></div>
          </div>
          <div style="font-size:.62rem;color:var(--t4);margin-top:.15rem;">Min: <?= $p['min_stock'] ?></div>
        </td>
        <td>
          <div class="stock-adj" id="adj-<?= $p['id'] ?>">
            <button class="stock-btn btn-stock-sub" data-id="<?= $p['id'] ?>" title="Azalt">−</button>
            <span class="stock-num" id="stock-<?= $p['id'] ?>"><?= $p['stock'] ?></span>
            <button class="stock-btn btn-stock-add" data-id="<?= $p['id'] ?>" title="Artır">+</button>
          </div>
        </td>
        <td style="text-align:right;font-family:var(--fm);font-size:.8rem;">
          <?= $p['cost_price']>0?'₺'.number_format($p['cost_price'],2,',','.'):'—' ?>
        </td>
        <td style="text-align:right;font-family:var(--fm);font-size:.8rem;font-weight:600;">
          <?= $p['sell_price']>0?'₺'.number_format($p['sell_price'],2,',','.'):'—' ?>
        </td>
        <td style="text-align:right;">
          <?php if($margin!==null): ?>
          <span class="margin-pill <?= $marginCls ?>"><?= $margin ?>%</span>
          <?php else: ?><span style="color:var(--t4);">—</span><?php endif; ?>
        </td>
        <td>
          <div style="display:flex;gap:.25rem;">
            <button class="btn btn-ghost btn-sm btn-edit-part" data-id="<?= $p['id'] ?>" style="padding:.3rem .45rem;"><i class="ti ti-edit" style="font-size:13px;"></i></button>
            <button class="btn btn-ghost btn-sm btn-del-part" data-id="<?= $p['id'] ?>" data-name="<?= h($p['name']) ?>" style="padding:.3rem .45rem;color:var(--red);"><i class="ti ti-trash" style="font-size:13px;"></i></button>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if(!$parts): ?>
      <tr><td colspan="8" style="text-align:center;padding:3.5rem;color:var(--t3);">
        <?php if($stockFil==='out'): ?>🚫 Stoku tükenen parça yok<?php
        elseif($stockFil==='low'): ?>⚠️ Düşük stoklu parça yok<?php
        elseif($search): ?>Arama sonucu bulunamadı<?php
        else: ?>Henüz parça eklenmemiş<?php endif; ?>
      </td></tr>
      <?php endif; ?>
      </tbody>
    </table>
    </div>

    <!-- Sayfalama -->
    <?php if($pages>1): ?>
    <div style="display:flex;align-items:center;justify-content:space-between;padding:.75rem 1.25rem;border-top:1px solid var(--border);flex-wrap:wrap;gap:.5rem;">
      <span style="font-size:.72rem;color:var(--t3);"><?= $totalCount ?> parça · <?= $pages ?> sayfa</span>
      <div style="display:flex;gap:.3rem;" id="pagination"></div>
    </div>
    <?php endif; ?>
  </div>

  <?php if($outOfStock>0||$lowStock>0): ?>
  <!-- Uyarı banner -->
  <div style="margin-top:.85rem;padding:.8rem 1rem;background:rgba(245,158,11,.07);border:1px solid rgba(245,158,11,.25);border-radius:11px;display:flex;align-items:center;gap:.75rem;flex-wrap:wrap;">
    <span style="font-size:1rem;">⚠️</span>
    <div style="flex:1;font-size:.78rem;color:#d97706;">
      <?php if($outOfStock>0): ?><strong><?= $outOfStock ?> parça</strong> stoku tükenmiş.<?php endif; ?>
      <?php if($lowStock>0): ?> <strong><?= $lowStock ?> parça</strong> minimum stok altında.<?php endif; ?>
      Sipariş vermeyi unutmayın.
    </div>
    <a href="<?= BASE ?>/<?= h($slug) ?>/parts?stock=out" class="btn btn-sm" style="background:#d97706;color:#fff;border:none;font-size:.72rem;">Tükenenleri Gör</a>
  </div>
  <?php endif; ?>
</div>
</div>

<!-- ── FORM DRAWER ─────────────────────────────────────── -->
<div class="side-drawer" id="formDrawer">
  <div class="side-overlay" id="formOverlay"></div>
  <div class="side-panel">
    <div class="side-head">
      <span style="font-size:.9rem;font-weight:700;" id="formTitle">Yeni Parça</span>
      <button id="btnFormClose" style="width:28px;height:28px;border-radius:8px;background:var(--bg);border:none;cursor:pointer;color:var(--t3);display:flex;align-items:center;justify-content:center;"><i class="ti ti-x"></i></button>
    </div>
    <div class="side-body">
      <input type="hidden" id="fId">
      <div style="display:flex;flex-direction:column;gap:.85rem;">

        <div class="fg"><label>Parça Adı *</label><input type="text" id="fName" placeholder="iPhone 15 Pro Ekran, Batarya..."></div>

        <div class="col2">
          <div class="fg"><label>Kategori</label><input type="text" id="fCategory" placeholder="Ekran, Batarya, Şarj..." list="catList">
            <datalist id="catList"><?php foreach($cats as $c): ?><option value="<?= h($c['category']) ?>"><?php endforeach; ?></datalist>
          </div>
          <div class="fg"><label>Marka</label><input type="text" id="fBrand" placeholder="Apple, Samsung..."></div>
        </div>

        <div class="col2">
          <div class="fg"><label>SKU / Stok Kodu</label><input type="text" id="fSku" placeholder="APL-SCR-001" style="font-family:var(--fm);"></div>
          <div class="fg"><label>Konum <span style="font-weight:400;color:var(--t4);">(raf/çekmece)</span></label><input type="text" id="fLocation" placeholder="A-3, Çekmece 2..."></div>
        </div>

        <div class="col2">
          <div class="fg"><label>Başlangıç Stok</label><input type="number" id="fStock" value="0" min="0" style="font-family:var(--fm);"></div>
          <div class="fg"><label>Minimum Stok <span style="font-weight:400;color:var(--t4);">(uyarı eşiği)</span></label><input type="number" id="fMinStock" value="3" min="0" style="font-family:var(--fm);"></div>
        </div>

        <!-- Fiyat + Marj -->
        <div style="background:var(--bg);border:1px solid var(--border);border-radius:12px;padding:.9rem;">
          <div style="font-size:.65rem;font-weight:700;color:var(--t3);text-transform:uppercase;letter-spacing:.08em;margin-bottom:.65rem;">Fiyatlandırma</div>
          <div class="col2" style="margin-bottom:.5rem;">
            <div class="fg"><label>Maliyet Fiyatı (₺)</label><input type="number" id="fCost" placeholder="0.00" min="0" step="0.01" style="font-family:var(--fm);" oninput="calcMargin()"></div>
            <div class="fg"><label>Satış Fiyatı (₺)</label><input type="number" id="fSell" placeholder="0.00" min="0" step="0.01" style="font-family:var(--fm);" oninput="calcMargin()"></div>
          </div>
          <div style="display:flex;align-items:center;gap:.65rem;font-size:.78rem;">
            <span style="color:var(--t3);">Kar Marjı:</span>
            <span id="marginDisplay" style="font-weight:700;">—</span>
            <span id="marginAmount" style="color:var(--t3);">—</span>
          </div>
        </div>

        <div class="fg"><label>Notlar</label><textarea id="fNotes" style="min-height:55px;" placeholder="Uyumlu modeller, tedarikçi bilgisi..."></textarea></div>
      </div>
    </div>
    <div class="side-foot">
      <button id="btnSavePart" class="btn btn-primary" style="flex:1;justify-content:center;padding:.8rem;">
        <i class="ti ti-device-floppy"></i> Kaydet
      </button>
      <button id="btnCancelForm" class="btn btn-outline" style="padding:.8rem 1rem;">İptal</button>
    </div>
  </div>
</div>

<script>
const SLUG_PT='<?= h($slug) ?>';
const BASE_PT='<?= BASE ?>';
const PARTS=b64DecodeUTF8('<?= base64_encode(json_encode(array_column($parts,null,"id"),JSON_UNESCAPED_UNICODE)) ?>');
const CUR_PAGE=<?= $curPage ?>;
const TOT_PAGES=<?= $pages ?>;
const SEARCH_Q='<?= addslashes($search) ?>';
const CAT_F='<?= addslashes($catFil) ?>';
const STOCK_F='<?= addslashes($stockFil) ?>';

function toast(msg,type='success'){const t=document.getElementById('toast');t.textContent=msg;t.className=type;t.style.display='block';clearTimeout(t._t);t._t=setTimeout(()=>t.style.display='none',3000);}

async function ptAjax(data){
  const fd=new FormData();for(const[k,v]of Object.entries(data))fd.append(k,v);
  const r=await fetch(`${BASE_PT}/${SLUG_PT}/parts`,{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:fd});
  const txt=await r.text();try{return JSON.parse(txt);}catch(e){return{ok:false,error:'Sunucu hatası'};}
}

function buildUrl(p,stock){
  let u=`${BASE_PT}/${SLUG_PT}/parts?p=${p}`;
  if(SEARCH_Q) u+='&q='+encodeURIComponent(SEARCH_Q);
  if(CAT_F) u+='&cat='+encodeURIComponent(CAT_F);
  const s=stock!==undefined?stock:STOCK_F;
  if(s) u+='&stock='+s;
  return u;
}

// Stok hızlı düzenleme
async function adjustStock(id,op,qty){
  const el=document.getElementById('stock-'+id);
  const d=await ptAjax({action:'adjust_stock',id,op,qty:qty||1});
  if(d.ok){
    el.textContent=d.stock;
    el.style.color=d.stock===0?'var(--red)':'var(--t)';
    toast(op==='add'?'+1 stok eklendi':'-1 stok düşüldü');
  } else toast(d.error,'error');
}

// Kar marjı hesapla
function calcMargin(){
  const cost=parseFloat(document.getElementById('fCost').value)||0;
  const sell=parseFloat(document.getElementById('fSell').value)||0;
  const md=document.getElementById('marginDisplay');
  const ma=document.getElementById('marginAmount');
  if(!cost||!sell){md.textContent='—';md.style.color='var(--t3)';ma.textContent='';return;}
  const m=((sell-cost)/sell*100).toFixed(1);
  const profit=(sell-cost).toFixed(2);
  md.textContent=m+'%';
  md.style.color=m>=40?'var(--green)':m>=20?'var(--orange)':'var(--red)';
  ma.textContent='(₺'+profit+' kar)';
  ma.style.color='var(--t3)';
}

// Form Drawer
function openForm(id){
  const p=PARTS[id]||{};
  document.getElementById('formTitle').textContent=id?'Parçayı Düzenle':'Yeni Parça';
  document.getElementById('fId').value=id||0;
  document.getElementById('fName').value=p.name||'';
  document.getElementById('fCategory').value=p.category||'';
  document.getElementById('fBrand').value=p.brand||'';
  document.getElementById('fSku').value=p.sku||'';
  document.getElementById('fLocation').value=p.location||'';
  document.getElementById('fStock').value=p.stock||0;
  document.getElementById('fMinStock').value=p.min_stock||3;
  document.getElementById('fCost').value=p.cost_price||'';
  document.getElementById('fSell').value=p.sell_price||'';
  document.getElementById('fNotes').value=p.notes||'';
  calcMargin();
  document.getElementById('formDrawer').classList.add('open');
  document.body.style.overflow='hidden';
  setTimeout(()=>document.getElementById('fName').focus(),100);
}

function closeForm(){document.getElementById('formDrawer').classList.remove('open');document.body.style.overflow='';}

async function savePart(){
  const name=document.getElementById('fName').value.trim();
  if(!name){toast('Parça adı zorunludur','error');return;}
  const btn=document.getElementById('btnSavePart');
  btn.disabled=true;btn.style.opacity='.6';
  const d=await ptAjax({
    action:'save',id:document.getElementById('fId').value,
    name,category:document.getElementById('fCategory').value.trim(),
    brand:document.getElementById('fBrand').value.trim(),
    sku:document.getElementById('fSku').value.trim(),
    location:document.getElementById('fLocation').value.trim(),
    stock:document.getElementById('fStock').value||0,
    min_stock:document.getElementById('fMinStock').value||3,
    cost_price:document.getElementById('fCost').value||0,
    sell_price:document.getElementById('fSell').value||0,
    notes:document.getElementById('fNotes').value.trim(),
  });
  btn.disabled=false;btn.style.opacity='1';
  if(d.ok){toast('Kaydedildi ✓');closeForm();setTimeout(()=>location.reload(),500);}
  else toast(d.error||'Hata','error');
}

async function delPart(id,name){
  if(!confirm('"'+name+'" silinsin mi?'))return;
  const d=await ptAjax({action:'delete',id});
  if(d.ok){toast('Silindi');setTimeout(()=>location.reload(),500);}
  else toast(d.error,'error');
}

// DOMContentLoaded
document.addEventListener('DOMContentLoaded',function(){
  // Parça ekle
  document.getElementById('btnAddPart').addEventListener('click',()=>openForm(0));
  // Stat kart filtreleri
  document.getElementById('filterAll').addEventListener('click',()=>location.href=buildUrl(1,''));
  document.getElementById('filterOk').addEventListener('click',()=>location.href=buildUrl(1,'ok'));
  document.getElementById('filterLow').addEventListener('click',()=>location.href=buildUrl(1,'low'));
  document.getElementById('filterOut').addEventListener('click',()=>location.href=buildUrl(1,'out'));
  // Düzenle
  document.querySelectorAll('.btn-edit-part').forEach(btn=>{
    btn.addEventListener('click',()=>openForm(parseInt(btn.dataset.id)));
  });
  // Sil
  document.querySelectorAll('.btn-del-part').forEach(btn=>{
    btn.addEventListener('click',()=>delPart(parseInt(btn.dataset.id),btn.dataset.name));
  });
  // Stok + / -
  document.querySelectorAll('.btn-stock-add').forEach(btn=>{
    btn.addEventListener('click',()=>adjustStock(parseInt(btn.dataset.id),'add',1));
  });
  document.querySelectorAll('.btn-stock-sub').forEach(btn=>{
    btn.addEventListener('click',()=>adjustStock(parseInt(btn.dataset.id),'sub',1));
  });
  // Form
  document.getElementById('formOverlay').addEventListener('click',closeForm);
  document.getElementById('btnFormClose').addEventListener('click',closeForm);
  document.getElementById('btnCancelForm').addEventListener('click',closeForm);
  document.getElementById('btnSavePart').addEventListener('click',savePart);
  // Arama
  document.getElementById('searchInp').addEventListener('keydown',e=>{
    if(e.key==='Enter') location.href=`${BASE_PT}/${SLUG_PT}/parts?q=${encodeURIComponent(e.target.value)}&cat=${encodeURIComponent(CAT_F)}`;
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
  document.addEventListener('keydown',e=>{if(e.key==='Escape')closeForm();});
});
</script>

<?php include __DIR__.'/../layout/footer.php'; ?>
