<?php
// setup.php — Tek seferlik kurulum scripti
// Çalıştırdıktan sonra SİL!

require_once __DIR__.'/core/db.php';

$password = 'teknotel2025';
$hash = password_hash($password, PASSWORD_DEFAULT);

try {
    $pdo = db();

    // Superadmin yoksa ekle, varsa hash'i güncelle
    $exists = $pdo->query("SELECT COUNT(*) FROM nx_users WHERE username='superadmin'")->fetchColumn();
    if ($exists) {
        $pdo->prepare("UPDATE nx_users SET password=? WHERE username='superadmin'")->execute([$hash]);
        echo "<p style='color:green'>✓ Superadmin şifresi güncellendi.</p>";
    } else {
        $pdo->prepare("INSERT INTO nx_users (store_id,name,username,password,role) VALUES (NULL,'Süper Admin','superadmin',?,'superadmin')")
            ->execute([$hash]);
        echo "<p style='color:green'>✓ Superadmin oluşturuldu.</p>";
    }

    echo "<p><strong>Kullanıcı adı:</strong> superadmin<br>";
    echo "<strong>Şifre:</strong> $password</p>";
    echo "<p style='color:red'><strong>⚠ Bu dosyayı (setup.php) sunucudan SİL!</strong></p>";
    echo "<p><a href='/teknotel/admin/'>Admin Paneline Git →</a></p>";

} catch(Exception $e) {
    echo "<p style='color:red'>Hata: ".$e->getMessage()."</p>";
    echo "<p>core/db.php dosyasındaki DB bilgilerini kontrol edin.</p>";
}
?>
