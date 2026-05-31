<?php
require_once __DIR__.'/../../core/db.php';
require_once __DIR__.'/../../core/auth.php';
require_store_login($storeId);

header('Content-Type: application/json; charset=utf-8');

// GET veya POST — her ikisini de destekle
$q = trim($_GET['q'] ?? $_POST['q'] ?? '');

if (strlen($q) < 2) {
    echo json_encode(['ok'=>true,'results'=>[]]); exit;
}

$pdo  = db();
$like = '%'.$q.'%';
$base = BASE;
$slug = $store['slug'];
$results = [];

$stLbl = ['received'=>'Teslim Alındı','diagnosis'=>'Teşhis','repair'=>'Onarımda',
          'ready'=>'Hazır','delivered'=>'Teslim Edildi','cancelled'=>'İptal'];

// Müşteriler
$r = $pdo->prepare("SELECT id,name,phone,email FROM nx_customers
    WHERE store_id=? AND (name LIKE ? OR phone LIKE ? OR email LIKE ? OR tc_no LIKE ?)
    LIMIT 4");
$r->execute([$storeId,$like,$like,$like,$like]);
foreach ($r->fetchAll() as $row) {
    $results[] = [
        'type'       => 'customer',
        'title'      => $row['name'],
        'sub'        => $row['phone']??'',
        'badge'      => 'Müşteri',
        'badge_color'=> 'blue',
        'url'        => "$base/$slug/customers?q=".urlencode($row['name']),
    ];
}

// Servis kayıtları
$r = $pdo->prepare("SELECT id,tracking_code,customer_name,device_model,status
    FROM nx_work_orders
    WHERE store_id=? AND (tracking_code LIKE ? OR customer_name LIKE ? OR device_model LIKE ? OR device_imei LIKE ?)
    ORDER BY created_at DESC LIMIT 5");
$r->execute([$storeId,$like,$like,$like,$like]);
foreach ($r->fetchAll() as $row) {
    $results[] = [
        'type'       => 'workorder',
        'title'      => $row['customer_name'].' — '.$row['device_model'],
        'sub'        => ($stLbl[$row['status']] ?? $row['status']).' · '.$row['tracking_code'],
        'badge'      => $row['tracking_code'],
        'badge_color'=> 'gray',
        'url'        => "$base/$slug/tracking?view={$row['id']}",
    ];
}

// Parçalar
$r = $pdo->prepare("SELECT id,name,sku,stock FROM nx_parts
    WHERE store_id=? AND (name LIKE ? OR sku LIKE ? OR brand LIKE ?)
    LIMIT 3");
$r->execute([$storeId,$like,$like,$like]);
foreach ($r->fetchAll() as $row) {
    $results[] = [
        'type'       => 'part',
        'title'      => $row['name'],
        'sub'        => 'Stok: '.$row['stock'].($row['sku']?' · '.$row['sku']:''),
        'badge'      => 'Parça',
        'badge_color'=> 'green',
        'url'        => "$base/$slug/parts?q=".urlencode($row['name']),
    ];
}

echo json_encode(['ok'=>true,'results'=>$results]);
exit;
