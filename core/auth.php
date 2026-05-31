<?php
// core/auth.php — Oturum ve yetki yönetimi

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly'=>true,'samesite'=>'Strict']);
    session_start();
}

require_once __DIR__.'/db.php';

// ── Super Admin kontrolü ─────────────────────────────────
function require_superadmin(): void {
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'superadmin') {
        header('Location: '.BASE.'/admin/'); exit;
    }
    if (isset($_SESSION['last_active']) && time() - $_SESSION['last_active'] > 14400) {
        session_destroy();
        header('Location: '.BASE.'/admin/?timeout=1'); exit;
    }
    $_SESSION['last_active'] = time();
}

function require_store_login(int $storeId): void {
    // Giriş yapılmamış
    if (!isset($_SESSION['user_id'])) {
        $slug = $_SESSION['store_slug'] ?? '';
        header('Location: '.BASE."/$slug/login"); exit;
    }
    // Superadmin her mağazaya girebilir
    if ($_SESSION['role'] === 'superadmin') {
        $_SESSION['last_active'] = time();
        return;
    }
    // Farklı mağazaya erişim engeli
    if ((int)$_SESSION['store_id'] !== $storeId) {
        header('Location: '.BASE.'/'); exit;
    }
    // Oturum süresi (4 saat)
    if (isset($_SESSION['last_active']) && time() - $_SESSION['last_active'] > 14400) {
        $slug = $_SESSION['store_slug'] ?? '';
        session_destroy();
        header('Location: '.BASE."/$slug/?timeout=1"); exit;
    }
    $_SESSION['last_active'] = time();
}

// ── Rol kontrolü ─────────────────────────────────────────
function can(string $permission): bool {
    $role = $_SESSION['role'] ?? '';
    $perms = [
        'superadmin'  => ['*'],
        'manager'     => ['dashboard','workorder','tracking','customers','parts','reports','settings','technicians','wa_templates','invoices','blacklist'],
        'technician'  => ['dashboard','workorder','tracking'],
        'cashier'     => ['dashboard','customers','invoices','tracking.view'],
    ];
    $allowed = $perms[$role] ?? [];
    return in_array('*', $allowed) || in_array($permission, $allowed);
}

// ── Giriş işlemi ─────────────────────────────────────────
function attempt_login(string $username, string $password, ?int $storeId = null): array {
    try {
        $pdo = db();
        if ($storeId) {
            $stmt = $pdo->prepare("SELECT * FROM nx_users WHERE username=? AND store_id=? AND is_active=1");
            $stmt->execute([$username, $storeId]);
        } else {
            $stmt = $pdo->prepare("SELECT * FROM nx_users WHERE username=? AND role='superadmin' AND is_active=1");
            $stmt->execute([$username]);
        }
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password'])) {
            return ['ok'=>false,'error'=>'Kullanıcı adı veya şifre hatalı.'];
        }
        session_regenerate_id(true);
        $_SESSION['user_id']    = $user['id'];
        $_SESSION['user_name']  = $user['name'];
        $_SESSION['role']       = $user['role'];
        $_SESSION['store_id']   = $user['store_id'];
        $_SESSION['last_active']= time();
        $pdo->prepare("UPDATE nx_users SET last_login=NOW() WHERE id=?")->execute([$user['id']]);
        return ['ok'=>true,'user'=>$user];
    } catch(Exception $e) {
        return ['ok'=>false,'error'=>'Sistem hatası.'];
    }
}

// ── Çıkış ────────────────────────────────────────────────
function logout(): void {
    session_destroy();
    header('Location: '.BASE.'/admin/'); exit;
}

// ── Mevcut kullanıcı bilgisi ─────────────────────────────
function current_user(): array {
    return [
        'id'       => $_SESSION['user_id']   ?? 0,
        'name'     => $_SESSION['user_name'] ?? '',
        'role'     => $_SESSION['role']      ?? '',
        'store_id' => $_SESSION['store_id']  ?? null,
    ];
}
