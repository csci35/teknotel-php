<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($pageTitle ?? 'Panel') ?> — <?= h($store['name']) ?></title>
<link rel="stylesheet" href="<?= BASE ?>/assets/css/panel.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.10.0/dist/tabler-icons.min.css">
<style>:root{--store-color:<?= h($store['color'] ?? '#0071e3') ?>;}</style>
<script>
// UTF-8 safe base64 decode — global olarak tanımla
function b64DecodeUTF8(str){
  try{
    return JSON.parse(decodeURIComponent(atob(str).split('').map(function(c){
      return '%'+('00'+c.charCodeAt(0).toString(16)).slice(-2);
    }).join('')));
  }catch(e){
    try{return JSON.parse(atob(str));}catch(e2){return {};}
  }
}
</script>
</head>
<body>

<!-- Mobile overlay -->
<div class="mob-overlay" id="mobOverlay" onclick="closeSidebar()"></div>

<div class="shell">

<!-- ── SIDEBAR ──────────────────────────────────────── -->
<nav class="sidebar" id="sidebar">
  <div class="sb-head">
    <div class="sb-logo">
      <?php $sideLogo = store_setting($storeId,'firm_logo',''); ?>
      <?php if($sideLogo): ?>
      <div class="sb-logo-icon" style="background:#fff;border:1px solid var(--border);padding:2px;">
        <img src="<?= h($sideLogo) ?>" style="width:100%;height:100%;object-fit:contain;border-radius:6px;">
      </div>
      <?php else: ?>
      <div class="sb-logo-icon" style="background:var(--store-color);">
        <?= mb_strtoupper(mb_substr($store['name'],0,1,'UTF-8'),'UTF-8') ?>
      </div>
      <?php endif; ?>
      <div>
        <div class="sb-logo-name"><?= h($store['name']) ?></div>
        <div class="sb-logo-role"><?= ['manager'=>'Yönetici','technician'=>'Teknisyen','cashier'=>'Kasiyer','superadmin'=>'Süper Admin'][$_SESSION['role']??''] ?? '' ?></div>
      </div>
    </div>
    <button class="mob-close-btn" onclick="closeSidebar()">
      <i class="ti ti-x"></i>
    </button>
  </div>

  <div class="sb-nav">
    <?php
    $slug = $_SESSION['store_slug'] ?? $store['slug'];
    $cur  = $page ?? 'dashboard';
    $role = $_SESSION['role'] ?? '';

    $nav = [
        ['dashboard',  'ti-layout-dashboard',  'Dashboard',      ['manager','technician','cashier','superadmin']],
        ['workorder',  'ti-clipboard-list',     'Servis Kaydı',   ['manager','technician','superadmin']],
        ['tracking',   'ti-layout-columns',     'Servis Takip',   ['manager','technician','superadmin']],
        ['customers',  'ti-users',              'Müşteriler',     ['manager','cashier','superadmin']],
        ['devices',    'ti-device-mobile',      'Cihazlar',       ['manager','cashier','superadmin']],
        ['parts',      'ti-package',            'Parça Stok',     ['manager','cashier','superadmin']],
        ['invoices',   'ti-receipt',            'Fatura',         ['manager','cashier','superadmin']],
        ['reports',    'ti-chart-bar',          'Raporlar',       ['manager','superadmin']],
        ['blacklist',  'ti-ban',                'Kara Liste',     ['manager','superadmin']],
        ['wa_templates','ti-message-2',        'Mesaj Şablonları',['manager','superadmin']],
        ['technicians','ti-tool',               'Teknisyenler',   ['manager','superadmin']],
        ['activity',   'ti-activity',           'Aktivite',       ['manager','superadmin']],
        ['settings',   'ti-settings',           'Ayarlar',        ['manager','superadmin']],
    ];

    $groups = [
        'Servis'          => ['dashboard','workorder','tracking'],
        'Müşteri & Cihaz' => ['customers','devices','parts','invoices','blacklist'],
        'Yönetim'         => ['reports','wa_templates','technicians','activity','settings'],
    ];

    // Dinamik yetki filtresi
    $dynPerm = ($role !== 'superadmin' && $role !== 'manager') ? store_setting($storeId,'perm_'.$role,'') : '';
    $dynAllowed = $dynPerm ? explode(',', $dynPerm) : null;

    foreach ($groups as $groupName => $pages):
        $visibleItems = array_filter($nav, function($n) use ($pages, $role, $dynAllowed) {
            if (!in_array($n[0], $pages)) return false;
            // Dinamik izin varsa onu kullan
            if ($dynAllowed !== null) return in_array($n[0], $dynAllowed);
            // Yoksa sabit rol listesi
            return in_array($role, $n[3]);
        });
        if (!$visibleItems) continue;
    ?>
    <div class="sb-group-label"><?= $groupName ?></div>
    <?php foreach ($visibleItems as $item):
        [$p, $icon, $label] = $item;
        $active = ($cur === $p) ? 'active' : '';
        // Aktif servis sayısı badge (tracking için)
        $badge = '';
        if ($p === 'tracking') {
            try {
                $cnt = db()->prepare("SELECT COUNT(*) FROM nx_work_orders WHERE store_id=? AND status NOT IN ('delivered','cancelled')");
                $cnt->execute([$storeId]);
                $n = (int)$cnt->fetchColumn();
                if ($n > 0) $badge = '<span class="sb-badge">'.$n.'</span>';
            } catch(Exception $e){}
        }
    ?>
    <a href="<?= BASE ?>/<?= $slug ?>/<?= $p ?>" class="sb-item <?= $active ?>">
      <i class="ti <?= $icon ?>"></i>
      <span><?= $label ?></span>
      <?= $badge ?>
    </a>
    <?php endforeach; endforeach; ?>
  </div>

  <div class="sb-foot">
    <?php if ($role === 'superadmin'): ?>
    <a href="<?= BASE ?>/admin/stores" class="sb-foot-link">
      <i class="ti ti-building-store"></i> Tüm Mağazalar
    </a>
    <?php endif; ?>
    <a href="<?= BASE ?>/<?= $slug ?>/logout" class="sb-foot-link sb-logout">
      <i class="ti ti-logout"></i> Çıkış
    </a>
  </div>
</nav>

<!-- ── MAIN ──────────────────────────────────────────── -->
<main class="main">

  <!-- Topbar -->
  <div class="topbar">
    <div class="topbar-left">
      <button class="mob-menu-btn" onclick="openSidebar()">
        <i class="ti ti-menu-2"></i>
      </button>
      <div class="topbar-title"><?= h($pageTitle ?? '') ?></div>
    </div>
    <div class="topbar-right">
      <!-- Global arama -->
      <div class="search-wrap" id="searchWrap">
        <i class="ti ti-search search-icon"></i>
        <input type="text" id="globalSearch" placeholder="Müşteri, IMEI, takip kodu..." autocomplete="off"
          oninput="globalSearchFn(this.value)"
          onkeydown="searchKeyNav(event)"
          onfocus="if(this.value.length>1)showSearchDrop()">
        <kbd class="search-kbd" id="searchKbd">⌘K</kbd>
        <button class="search-clear" id="searchClear" onclick="clearSearch()" style="display:none;">✕</button>
        <div class="search-drop" id="searchDrop"></div>
      </div>
      <!-- Dark mode butonu kaldırıldı -->
      <div class="topbar-user">
        <div class="user-avatar" style="background:var(--store-color);">
          <?= mb_strtoupper(mb_substr($_SESSION['user_name']??'?',0,1,'UTF-8'),'UTF-8') ?>
        </div>
        <span class="user-name"><?= h($_SESSION['user_name']??'') ?></span>
      </div>
    </div>
  </div>

  <!-- İçerik -->
  <div class="content">
