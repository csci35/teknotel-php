<?php
// store/pages/login.php
require_once __DIR__.'/../../core/db.php';
require_once __DIR__.'/../../core/auth.php';

$error = '';
$timeout = isset($_GET['timeout']);

if ($_SERVER['REQUEST_METHOD']==='POST') {
    $res = attempt_login(
        trim($_POST['username'] ?? ''),
        $_POST['password'] ?? '',
        $storeId
    );
    if ($res['ok']) {
        $_SESSION['store_slug'] = $slug;
        header('Location: '.BASE."/$slug/dashboard"); exit;
    }
    $error = $res['error'];
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Giriş — <?= h($store['name']) ?></title>
<link rel="stylesheet" href="<?= BASE ?>/assets/css/panel.css">
<style>
body{display:flex;align-items:center;justify-content:center;min-height:100vh;background:var(--bg);}
.login-box{background:var(--surface);border:1px solid var(--border);border-radius:20px;padding:2.5rem 2rem;width:100%;max-width:380px;box-shadow:0 8px 40px rgba(0,0,0,.08);}
.login-logo{width:52px;height:52px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:1.3rem;font-weight:800;color:#fff;margin:0 auto 1.25rem;}
.login-name{font-size:1.1rem;font-weight:700;text-align:center;margin-bottom:.25rem;}
.login-sub{font-size:.78rem;color:var(--t3);text-align:center;margin-bottom:2rem;}
.login-box .fg{margin-bottom:1rem;}
.login-box .fg input{width:100%;padding:.75rem 1rem;border-radius:10px;}
</style>
</head>
<body>
<div class="login-box">
  <div class="login-logo" style="background:<?= h($store['color']??'#0071e3') ?>">
    <?= mb_strtoupper(mb_substr($store['name'],0,1,'UTF-8'),'UTF-8') ?>
  </div>
  <div class="login-name"><?= h($store['name']) ?></div>
  <div class="login-sub">Servis Yönetim Paneli</div>

  <?php if($timeout): ?>
  <div class="alert alert-warning" style="margin-bottom:1rem;">Oturum süreniz doldu. Lütfen tekrar giriş yapın.</div>
  <?php endif; ?>
  <?php if($error): ?>
  <div class="alert alert-error" style="margin-bottom:1rem;"><?= h($error) ?></div>
  <?php endif; ?>

  <form method="POST">
    <div class="fg">
      <label>Kullanıcı Adı</label>
      <input type="text" name="username" required autofocus autocomplete="username">
    </div>
    <div class="fg">
      <label>Şifre</label>
      <input type="password" name="password" required autocomplete="current-password">
    </div>
    <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:.85rem;font-size:.88rem;border-radius:10px;margin-top:.5rem;">
      Giriş Yap
    </button>
  </form>
</div>
</body>
</html>
