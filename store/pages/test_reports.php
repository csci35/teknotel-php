<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

echo "PHP OK<br>";
echo "__DIR__: ".__DIR__."<br>";
echo "../../core: ".realpath(__DIR__.'/../../core')."<br>";

$dbPath = __DIR__.'/../../core/db.php';
echo "db.php path: $dbPath<br>";
echo "db.php exists: ".(file_exists($dbPath)?'EVET':'HAYIR')."<br>";

require_once $dbPath;
echo "db.php yüklendi, BASE=".BASE."<br>";

require_once __DIR__.'/../../core/auth.php';
echo "auth.php yüklendi<br>";

echo "storeId var mı: ".(isset($storeId)?'EVET':'HAYIR')."<br>";
if(isset($storeId)) echo "storeId: $storeId<br>";
if(isset($store)) echo "store: ".$store['name']."<br>";

echo "<br>Tüm testler OK - sorun reports.php içinde<br>";

// Şimdi reports.php'yi satır satır test et
$pdo = db();
echo "PDO OK<br>";

$storeId = $storeId ?? 1;
echo "ALTER TABLE test:<br>";
try {
    $pdo->exec("ALTER TABLE nx_work_orders ADD COLUMN IF NOT EXISTS service_fee DECIMAL(10,2) DEFAULT 0");
    echo "service_fee OK<br>";
} catch(Exception $e) { echo "service_fee HATA: ".$e->getMessage()."<br>"; }

echo "Query test:<br>";
try {
    $cnt = $pdo->query("SELECT COUNT(*) FROM nx_work_orders WHERE store_id=$storeId")->fetchColumn();
    echo "work_orders count: $cnt<br>";
} catch(Exception $e) { echo "HATA: ".$e->getMessage()."<br>"; }

echo "<br><strong>Test tamamlandı</strong>";
