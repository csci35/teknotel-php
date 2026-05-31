<?php
// admin/index.php — Super Admin Giriş & Router
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');
if (!headers_sent()) header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__.'/../core/db.php';
require_once __DIR__.'/../core/auth.php';

$page = preg_replace('/[^a-z0-9_]/', '', $_GET['p'] ?? 'dashboard');

// Giriş değilse login göster
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'superadmin') {
    $error = '';
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        $res = attempt_login(trim($_POST['username']??''), $_POST['password']??'', null);
        if ($res['ok']) { header('Location: '.BASE.'/admin/'); exit; }
        $error = $res['error'];
    }
    ?>
    <!DOCTYPE html>
    <html lang="tr">
    <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>TEKNOTEL — Süper Admin</title>
    <link rel="stylesheet" href="<?= BASE ?>/assets/css/panel.css">
    <style>
    body{display:flex;align-items:center;justify-content:center;min-height:100vh;background:var(--bg);}
    .login-box{background:var(--surface);border:1px solid var(--border);border-radius:20px;padding:2.5rem 2rem;width:100%;max-width:380px;box-shadow:0 8px 40px rgba(0,0,0,.08);}
    .login-box .fg{margin-bottom:1rem;}
    .login-box .fg input{width:100%;padding:.75rem 1rem;border-radius:10px;}
    </style>
    </head>
    <body>
    <div class="login-box">
      <div style="text-align:center;margin-bottom:1.5rem;">
        <div style="width:52px;height:52px;border-radius:14px;background:#1d1d1f;display:flex;align-items:center;justify-content:center;font-size:1.2rem;font-weight:800;color:#fff;margin:0 auto .75rem;">T</div>
        <div style="font-size:1.1rem;font-weight:700;">TEKNOTEL</div>
        <div style="font-size:.78rem;color:var(--t3);">Süper Yönetici Paneli</div>
      </div>
      <?php if($error): ?><div class="alert alert-error" style="margin-bottom:1rem;"><?= h($error) ?></div><?php endif; ?>
      <form method="POST">
        <div class="fg"><label>Kullanıcı Adı</label><input type="text" name="username" required autofocus></div>
        <div class="fg"><label>Şifre</label><input type="password" name="password" required></div>
        <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:.85rem;font-size:.88rem;border-radius:10px;margin-top:.5rem;">Giriş Yap</button>
      </form>
    </div>
    </body>
    </html>
    <?php exit;
}

// Sayfa yükle
$pageFile = __DIR__.'/pages/'.$page.'.php';
if (!file_exists($pageFile)) $pageFile = __DIR__.'/pages/dashboard.php';
include $pageFile;
