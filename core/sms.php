<?php
// core/sms.php — SMSMAX JSON API v2

if (!defined('SMSMAX_ENDPOINT')) {
    define('SMSMAX_ENDPOINT', 'https://test-sosyomaks.com/sms/api/send/json');

    define('SMSMAX_ERRORS', [
        '01' => 'Kimlik doğrulama hatası. Kullanıcı adı veya şifre hatalı.',
        '02' => 'Yetersiz SMS kredisi.',
        '05' => 'Zorunlu parametre eksik.',
        '06' => 'Geçersiz veya tanımsız Originator.',
        '09' => 'Geçersiz tarih/zamanlama.',
        '10' => 'Geçerli alıcı bulunamadı.',
    ]);
}

// ── Telefon normalize (Türkiye) ───────────────────────────
if (!function_exists('sms_normalize_phone')) {

function sms_normalize_phone(string $phone): string {
    $p = preg_replace('/\D/', '', $phone);
    if (strlen($p)===10)                          return $p;
    if (strlen($p)===11 && $p[0]==='0')           return substr($p,1);
    if (strlen($p)===12 && substr($p,0,2)==='90') return substr($p,2);
    return $p;
}

function smsmax_request(string $operation, array $payload): array {
    $body = json_encode(['Operation'=>$operation,'Payload'=>$payload], JSON_UNESCAPED_UNICODE);
    $ch = curl_init(SMSMAX_ENDPOINT);
    curl_setopt_array($ch,[
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    if ($err) return ['ok'=>false,'error'=>'Bağlantı hatası: '.$err];
    $resp = trim($resp);
    $errors = defined('SMSMAX_ERRORS') ? SMSMAX_ERRORS : [];
    if ($code!==200) return ['ok'=>false,'error'=>$errors[$resp] ?? 'API hatası ('.$resp.')','code'=>$resp];
    return ['ok'=>true,'response'=>$resp];
}

function sms_send(int $storeId, string $phone, string $message): array {
    $u = store_setting($storeId,'sms_username');
    $p = store_setting($storeId,'sms_password');
    $o = store_setting($storeId,'sms_originator');
    if (!$u||!$p||!$o) return ['ok'=>false,'error'=>'SMS ayarları eksik. Ayarlar sayfasından yapılandırın.'];
    $nums = array_filter(array_map('sms_normalize_phone', array_map('trim', explode(',', $phone))));
    if (empty($nums)) return ['ok'=>false,'error'=>'Geçerli telefon bulunamadı.'];
    $r = smsmax_request('SingleTextSMS',[
        'UserName'   => $u, 'Password' => $p, 'Originator' => $o,
        'Message'    => $message, 'Numbers' => implode(',',$nums),
        'Turkish'    => true, 'SDate' => '', 'ExDate' => '',
    ]);
    if ($r['ok']) $r['package_id'] = $r['response'];
    return $r;
}

function sms_send_multi(int $storeId, array $messages): array {
    $u = store_setting($storeId,'sms_username');
    $p = store_setting($storeId,'sms_password');
    $o = store_setting($storeId,'sms_originator');
    if (!$u||!$p||!$o) return ['ok'=>false,'error'=>'SMS ayarları eksik.'];
    $arr = [];
    foreach ($messages as $m) {
        $num = sms_normalize_phone($m['phone']??'');
        if ($num) $arr[] = ['Number'=>$num,'Mesgbody'=>$m['message']??''];
    }
    if (empty($arr)) return ['ok'=>false,'error'=>'Geçerli alıcı bulunamadı.'];
    return smsmax_request('MultiTextSMS',[
        'UserName'=>$u,'Password'=>$p,'Originator'=>$o,
        'Turkish'=>true,'Messages'=>$arr,'SDate'=>'','ExDate'=>'',
    ]);
}

function sms_balance(int $storeId): string {
    $u = store_setting($storeId,'sms_username');
    $p = store_setting($storeId,'sms_password');
    if (!$u||!$p) return 'SMS ayarları eksik';
    $r = smsmax_request('UserBalance',['UserName'=>$u,'Password'=>$p]);
    return $r['ok'] ? trim($r['response']).' kredi' : 'Hata: '.($r['error']??'?');
}

function sms_originators(int $storeId): array {
    $u = store_setting($storeId,'sms_username');
    $p = store_setting($storeId,'sms_password');
    if (!$u||!$p) return [];
    $r = smsmax_request('UserOriginators',['UserName'=>$u,'Password'=>$p]);
    if (!$r['ok']) return [];
    return array_filter(array_map('trim', explode(',', trim($r['response'],'"'))));
}

function sms_package_detail(int $storeId, string $packageId): array {
    $u = store_setting($storeId,'sms_username');
    $p = store_setting($storeId,'sms_password');
    $r = smsmax_request('PackageDetail',['UserName'=>$u,'Password'=>$p,'SmsId'=>$packageId]);
    if (!$r['ok']) return [];
    $result = [];
    foreach (explode("\n", trim($r['response'],'"')) as $line) {
        $pts = explode(' ', trim($line));
        if (count($pts)>=2) $result[] = ['phone'=>$pts[0],'status'=>(int)$pts[1]];
    }
    return $result;
}

} // end function_exists guard
