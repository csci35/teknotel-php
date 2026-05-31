<?php
/**
 * core/dia.php — DİA Web Servis v3 Entegrasyonu
 * Endpoint: https://{sunucu}.ws.dia.com.tr/api/v3/
 *
 * Gerekli ayarlar (nx_settings):
 *   dia_enabled   → 1
 *   dia_server    → ornek.ws.dia.com.tr
 *   dia_username  → ws_kullanici
 *   dia_password  → sifre
 *   dia_firma     → 1  (firma_kodu)
 *   dia_donem     → 1  (donem_kodu)
 */

class DiaAPI {
    private string $baseUrl;
    private string $username;
    private string $password;
    private int    $firmaKodu;
    private int    $donemKodu;
    private ?string $sessionId = null;
    private array  $log = [];

    public function __construct(array $cfg) {
        $server          = rtrim($cfg['server'] ?? '', '/');
        $this->baseUrl   = "https://{$server}/api/v3/";
        $this->username  = $cfg['username'] ?? '';
        $this->password  = $cfg['password'] ?? '';
        $this->firmaKodu = (int)($cfg['firma']  ?? 1);
        $this->donemKodu = (int)($cfg['donem']  ?? 1);
    }

    // ── HTTP ─────────────────────────────────────────────
    private function post(string $endpoint, array $body): array {
        $url  = $this->baseUrl.$endpoint;
        $json = json_encode($body, JSON_UNESCAPED_UNICODE);
        $ch   = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $resp = curl_exec($ch);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($err) {
            $this->log[] = "CURL hata: $err";
            return ['ok'=>false,'error'=>"Bağlantı hatası: $err"];
        }
        $data = json_decode($resp, true);
        if (!$data) {
            $this->log[] = "JSON parse hatası: $resp";
            return ['ok'=>false,'error'=>'Geçersiz yanıt'];
        }
        $code = $data['code'] ?? '';
        if ($code !== '200' && $code !== 200) {
            $msg = $data['msg'] ?? ($data['message'] ?? 'Bilinmeyen hata');
            $this->log[] = "DİA hata [$code]: $msg";
            return ['ok'=>false,'error'=>$msg,'code'=>$code];
        }
        return ['ok'=>true,'data'=>$data];
    }

    // ── SESSION ───────────────────────────────────────────
    public function login(): bool {
        $r = $this->post('sis/json', [
            'login' => [
                'username'            => $this->username,
                'password'            => $this->password,
                'disconnect_same_user'=> true,
                'lang'                => 'tr',
            ]
        ]);
        if (!$r['ok']) return false;
        $this->sessionId = $r['data']['msg'] ?? null;
        return (bool)$this->sessionId;
    }

    public function logout(): void {
        if (!$this->sessionId) return;
        $this->post('sis/json', ['logout'=>['session_id'=>$this->sessionId]]);
        $this->sessionId = null;
    }

    private function base(): array {
        return [
            'session_id'  => $this->sessionId,
            'firma_kodu'  => $this->firmaKodu,
            'donem_kodu'  => $this->donemKodu,
        ];
    }

    // ── BAĞLANTI TESTİ ────────────────────────────────────
    public function testConnection(): array {
        if (!$this->login()) {
            return ['ok'=>false,'error'=>'Giriş yapılamadı. Sunucu, kullanıcı adı veya şifreyi kontrol edin.'];
        }
        // Basit bir sorgu — cari listesini sınırlı çek
        $r = $this->post('scf/json', [
            'scf_carikart_listele' => $this->base() + ['limit'=>1,'offset'=>0,'filters'=>[],'sorts'=>[]]
        ]);
        $this->logout();
        if ($r['ok']) return ['ok'=>true,'msg'=>'Bağlantı başarılı'];
        return ['ok'=>false,'error'=>$r['error']??'Bağlantı testi başarısız'];
    }

    // ── CARİ KART ─────────────────────────────────────────
    /**
     * Müşteriyi DİA'da cari kart olarak oluştur / güncelle
     * Teknotel müşteri nesnesi → DİA cari kart
     */
    public function upsertCari(array $musteri): array {
        if (!$this->sessionId && !$this->login()) {
            return ['ok'=>false,'error'=>'DİA oturumu açılamadı'];
        }
        $name  = trim($musteri['name'] ?? '');
        $phone = preg_replace('/[^0-9+]/','',$musteri['phone']??'');
        $kod   = 'TT'.str_pad((int)($musteri['id']??0),6,'0',STR_PAD_LEFT);

        // Önce var mı diye bak
        $mevcut = $this->post('scf/json', [
            'scf_carikart_listele' => $this->base() + [
                'filters'=>[['field'=>'carikartkodu','operator'=>'=','value'=>$kod]],
                'limit'=>1,'offset'=>0
            ]
        ]);

        $kart = [
            'carikartkodu' => $kod,
            'unvan'        => $name,
            'telefon1'     => $phone,
            'tckimlikno'   => $musteri['tc_no'] ?? '',
            'aciklama'     => 'Teknotel otomatik kayıt',
        ];
        if (!empty($musteri['email'])) $kart['eposta'] = $musteri['email'];

        $exists = !empty($mevcut['data']['result']);
        if ($exists) {
            $key = $mevcut['data']['result'][0]['_key'];
            $r   = $this->post('scf/json', [
                'scf_carikart_guncelle' => $this->base() + ['_key'=>$key,'kart'=>$kart]
            ]);
        } else {
            $r = $this->post('scf/json', [
                'scf_carikart_ekle' => $this->base() + ['kart'=>$kart]
            ]);
        }

        if ($r['ok']) {
            return ['ok'=>true,'key'=>$r['data']['msg']??null,'new'=>!$exists];
        }
        return $r;
    }

    // ── FATURA ────────────────────────────────────────────
    /**
     * Teknotel fatura → DİA satış faturası
     */
    public function sendFatura(array $invoice, array $items): array {
        if (!$this->sessionId && !$this->login()) {
            return ['ok'=>false,'error'=>'DİA oturumu açılamadı'];
        }

        $cariKod = 'TT'.str_pad((int)($invoice['customer_id']??0),6,'0',STR_PAD_LEFT);
        $kdvOran = (float)($invoice['kdv_rate']  ?? 0);
        $tarih   = date('Y-m-d',strtotime($invoice['issued_at']??'now'));

        // Fatura kalemleri
        $kalemler = [];
        foreach ($items as $item) {
            $tutar = (float)$item['total'];
            if ($tutar <= 0) continue;
            $kalemler[] = [
                '_key_kalemturu' => ['stokkartkodu' => 'TEKNOTEL-HIZMET'],
                'miktar'         => (int)($item['quantity'] ?? 1),
                'birimfiyat'     => (float)$item['unit_price'],
                'kdvoran'        => $kdvOran,
                'aciklama'       => $item['description'] ?? '',
            ];
        }
        if (empty($kalemler)) {
            // Tek kalem — toplam
            $kalemler[] = [
                '_key_kalemturu' => ['stokkartkodu' => 'TEKNOTEL-HIZMET'],
                'miktar'         => 1,
                'birimfiyat'     => (float)$invoice['subtotal'],
                'kdvoran'        => $kdvOran,
                'aciklama'       => 'Teknik Servis Hizmeti',
            ];
        }

        $r = $this->post('scf/json', [
            'scf_fatura_ekle' => $this->base() + [
                'kart' => [
                    '_key_scf_carikart' => ['carikartkodu' => $cariKod],
                    'turu'              => 'SF', // Satış Faturası
                    'tarih'             => $tarih,
                    'belgeno2'          => $invoice['invoice_no'] ?? '',
                    'aciklama'          => 'Teknotel Servis Faturası #'.($invoice['invoice_no']??''),
                    'm_kalemler'        => $kalemler,
                ]
            ]
        ]);

        return $r;
    }

    // ── HIZMET STOK KARTI (ilk kurulumda 1 kez) ──────────
    public function ensureHizmetKart(): array {
        if (!$this->sessionId && !$this->login()) return ['ok'=>false];
        $kod = 'TEKNOTEL-HIZMET';
        $mevcut = $this->post('scf/json', [
            'scf_stokkart_listele' => $this->base() + [
                'filters'=>[['field'=>'stokkartkodu','operator'=>'=','value'=>$kod]],
                'limit'=>1,'offset'=>0
            ]
        ]);
        if (!empty($mevcut['data']['result'])) return ['ok'=>true,'exists'=>true];
        $r = $this->post('scf/json', [
            'scf_stokkart_ekle' => $this->base() + [
                'kart' => [
                    'stokkartkodu' => $kod,
                    'stokadi'      => 'Teknotel Servis Hizmeti',
                    'stoktipi'     => 'H', // Hizmet
                    'kdvoran'      => 20,
                ]
            ]
        ]);
        return $r;
    }

    public function getLogs(): array { return $this->log; }
}

// ── Factory fonksiyonu ────────────────────────────────────
function dia_api(int $storeId): ?DiaAPI {
    $enabled = store_setting($storeId,'dia_enabled','0');
    if ($enabled !== '1') return null;
    return new DiaAPI([
        'server'   => store_setting($storeId,'dia_server',''),
        'username' => store_setting($storeId,'dia_username',''),
        'password' => store_setting($storeId,'dia_password',''),
        'firma'    => store_setting($storeId,'dia_firma','1'),
        'donem'    => store_setting($storeId,'dia_donem','1'),
    ]);
}

/**
 * Fatura oluşturulduğunda DİA'ya gönder
 * invoices.php'de create_from_order sonrası çağır
 */
function dia_send_invoice(int $storeId, array $invoice, array $items): array {
    $dia = dia_api($storeId);
    if (!$dia) return ['ok'=>false,'error'=>'DİA entegrasyonu aktif değil'];
    try {
        $r = $dia->sendFatura($invoice, $items);
        $dia->logout();
        return $r;
    } catch(Exception $e) {
        return ['ok'=>false,'error'=>$e->getMessage()];
    }
}

/**
 * Müşteri eklendiğinde/güncellendiğinde DİA'ya gönder
 */
function dia_sync_customer(int $storeId, array $musteri): array {
    $dia = dia_api($storeId);
    if (!$dia) return ['ok'=>false,'skip'=>true];
    try {
        $r = $dia->upsertCari($musteri);
        $dia->logout();
        return $r;
    } catch(Exception $e) {
        return ['ok'=>false,'error'=>$e->getMessage()];
    }
}
