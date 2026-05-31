<?php
// store/index.php — Mağaza panel router

// ── Encoding ──────────────────────────────────────────────
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');
mb_http_output('UTF-8');
if (!headers_sent()) {
    header('Content-Type: text/html; charset=UTF-8');
}

require_once __DIR__.'/../core/db.php';
require_once __DIR__.'/../core/auth.php';

$slug = preg_replace('/[^a-z0-9_-]/', '', strtolower($_GET['s'] ?? ''));
$page = preg_replace('/[^a-z0-9_.-]/', '', strtolower($_GET['p'] ?? 'dashboard'));

if (!$slug) { header('Location: '.BASE.'/admin/'); exit; }

// Mağazayı bul
$store = db()->prepare("SELECT * FROM nx_stores WHERE slug=? AND is_active=1");
$store->execute([$slug]);
$store = $store->fetch();

if (!$store) {
    http_response_code(404);
    die('<h2>Mağaza bulunamadı: '.$slug.'</h2>');
}

$storeId = (int)$store['id'];

// Giriş sayfası kontrolü
if ($page === '' || $page === 'index.php') $page = 'dashboard';

// Login/logout sayfaları — oturum gerekmez
if ($page === 'login' || $page === 'logout') {
    // Zaten giriş yapmışsa dashboard'a yönlendir
    if ($page === 'login' && isset($_SESSION['user_id'])) {
        header('Location: '.BASE."/$slug/dashboard"); exit;
    }
    $pageFile = __DIR__.'/pages/'.$page.'.php';
    if (file_exists($pageFile)) { include $pageFile; exit; }
}

// Oturum kontrolü — superadmin geçer
if (!isset($_SESSION['user_id'])) {
    header('Location: '.BASE."/$slug/login"); exit;
}

// Sabit kısıtlamalar (dinamik yetki yoksa fallback)
$restricted = [
    'settings'    => ['manager','superadmin'],
    'technicians' => ['manager','superadmin'],
    'reports'     => ['manager','superadmin'],
    'parts'       => ['manager','cashier','superadmin'],
    'invoices'    => ['manager','cashier','superadmin'],
    'customers'   => ['manager','cashier','superadmin'],
    'blacklist'   => ['manager','superadmin'],
    'wa_templates'=> ['manager','superadmin'],
];

$role = $_SESSION['role'] ?? '';

// Dinamik yetki kontrolü — ayarlardan (manager ve superadmin hariç)
if ($role !== 'superadmin' && $role !== 'manager') {
    $savedPerm = store_setting($storeId, 'perm_'.$role, '');
    if ($savedPerm) {
        // Dinamik izin kayıtlı — onu kullan, $restricted'ı atla
        $allowedPages = explode(',', $savedPerm);
        if (!in_array($page, $allowedPages) && !in_array($page, ['login','logout','search'])) {
            header('Location: '.BASE."/$slug/dashboard"); exit;
        }
    } else {
        // Dinamik izin yok — sabit $restricted listesini kullan
        if (isset($restricted[$page])) {
            if (!in_array($role, $restricted[$page])) {
                header('Location: '.BASE."/$slug/dashboard"); exit;
            }
        }
    }
}

// Store slug session'a yaz (logout redirect için)
$_SESSION['store_slug'] = $slug;

// Sayfa dosyasını yükle
$pageFile = __DIR__.'/pages/'.$page.'.php';
if (!file_exists($pageFile)) {
    $pageFile = __DIR__.'/pages/dashboard.php';
}
include $pageFile;
