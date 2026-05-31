<?php
// core/db.php — Veritabanı bağlantısı ve yardımcı fonksiyonlar

define('DB_HOST', 'localhost');
define('DB_NAME', 'nyxlabco_teknotel');
define('DB_USER', 'nyxlabco_teknotel');
define('DB_PASS', 'Yrhzhybhyn12*');
define('DB_CHARSET', 'utf8mb4');
define('APP_NAME', 'TEKNOTEL');
define('APP_VERSION', '2.0');
define('BASE', '/teknotel');

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "mysql:host=".DB_HOST.";dbname=".DB_NAME.";charset=".DB_CHARSET;
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET NAMES 'utf8mb4' COLLATE 'utf8mb4_unicode_ci'");
        $pdo->exec("SET CHARACTER SET utf8mb4");
    }
    return $pdo;
}

// Mağaza ayarı oku (cache'li)
function store_setting(int $storeId, string $key, string $default = ''): string {
    static $cache = [];
    $ck = $storeId.'.'.$key;
    if (isset($cache[$ck])) return $cache[$ck];
    try {
        $s = db()->prepare("SELECT setting_val FROM nx_settings WHERE store_id=? AND setting_key=?");
        $s->execute([$storeId, $key]);
        $r = $s->fetchColumn();
        $cache[$ck] = $r !== false ? $r : $default;
    } catch(Exception $e) { $cache[$ck] = $default; }
    return $cache[$ck];
}

// Global ayar oku
function global_setting(string $key, string $default = ''): string {
    return store_setting(0, $key, $default);
}

// Aktivite log
function log_activity(int $storeId, string $action, string $detail = '', string $module = '', int $recordId = 0): void {
    try {
        $pdo = db();
        $userId   = (int)($_SESSION['user_id']   ?? 0);
        $userName = $_SESSION['user_name'] ?? 'Sistem';
        $ip = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '')[0]);
        $pdo->prepare("INSERT INTO nx_activity_log (store_id,user_id,user_name,action,module,record_id,detail,ip)
            VALUES (?,?,?,?,?,?,?,?)")
            ->execute([$storeId,$userId,$userName,$action,$module,$recordId,$detail,$ip]);
    } catch(Exception $e) {}
}

// JSON çıktı
function json_out(mixed $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Takip kodu üret
function generate_tracking_code(int $storeId): string {
    $pdo = db();
    do {
        $code = 'NX-'.date('Y').'-'.rand(1000,9999);
        $exists = $pdo->prepare("SELECT id FROM nx_work_orders WHERE store_id=? AND tracking_code=?");
        $exists->execute([$storeId, $code]);
    } while ($exists->fetchColumn());
    return $code;
}

// HTML escape
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
