<?php
// Teslim Alma Tutanağı — A4 baskı
// $order, $logs(opsiyonel), $storeName, $storePhone değişkenleri tracking.php'den geliyor
$damages = json_decode($order['damage_data'] ?? '[]', true) ?? [];
$accs = array_filter(array_map('trim', explode(',', $order['accessories'] ?? '')));
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<title>Servis Teslim Tutanağı — <?= htmlspecialchars($order['tracking_code']) ?></title>
<style>
*{margin:0;padding:0;box-sizing:border-box;}
body{font-family:'Segoe UI',Arial,sans-serif;font-size:12px;color:#1a1a1a;background:#fff;}
.page{width:210mm;min-height:297mm;margin:0 auto;padding:14mm 16mm;}

/* Başlık */
.header{display:flex;justify-content:space-between;align-items:flex-start;padding-bottom:12px;border-bottom:2.5px solid #1a1a1a;margin-bottom:14px;}
.firm-name{font-size:20px;font-weight:800;letter-spacing:-.02em;}
.firm-sub{font-size:10px;color:#666;margin-top:2px;}
.form-meta{text-align:right;}
.form-meta h1{font-size:14px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;}
.tracking-code{font-size:16px;font-weight:800;font-family:monospace;color:#1a1a1a;margin-top:3px;}
.form-date{font-size:10px;color:#888;margin-top:2px;}

/* İki kolon grid */
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px;}
.info-box{border:1px solid #ddd;border-radius:6px;padding:9px 11px;}
.info-box-title{font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#888;margin-bottom:6px;border-bottom:1px solid #eee;padding-bottom:3px;}
.info-row{display:flex;gap:5px;font-size:11px;padding:2.5px 0;}
.info-label{color:#666;min-width:85px;flex-shrink:0;}
.info-val{font-weight:500;}

/* Aksesuar grid */
.acc-grid{display:flex;flex-wrap:wrap;gap:4px;margin-top:4px;}
.acc-tag{font-size:10px;padding:2px 8px;border:1px solid #ccc;border-radius:100px;background:#f5f5f5;}

/* Hasar bölümü */
.damage-section{border:1px solid #ddd;border-radius:6px;padding:9px 11px;margin-bottom:10px;}
.damage-section-title{font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#888;margin-bottom:6px;}
.damage-item{display:flex;align-items:center;gap:6px;margin-bottom:4px;font-size:11px;}
.damage-dot{width:14px;height:14px;border-radius:50%;background:#d93025;display:flex;align-items:center;justify-content:center;font-size:7px;font-weight:700;color:#fff;flex-shrink:0;}

/* Şikayet kutusu */
.complaint-box{background:#fff8f0;border:1px solid #fde68a;border-radius:6px;padding:9px 11px;margin-bottom:10px;}
.complaint-title{font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#b45309;margin-bottom:4px;}
.complaint-text{font-size:11px;line-height:1.6;}

/* Şartlar */
.terms-box{border:1px solid #ddd;border-radius:6px;padding:9px 11px;margin-bottom:10px;font-size:10px;line-height:1.7;color:#444;}
.terms-box strong{color:#1a1a1a;}

/* İmza bölümü */
.sign-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:16px;}
.sign-box{text-align:center;}
.sign-line{border-top:1px solid #1a1a1a;margin-bottom:5px;margin-top:45px;}
.sign-label{font-size:9px;color:#666;}

/* Onay kutusu */
.consent-row{display:flex;align-items:center;gap:8px;margin-bottom:8px;font-size:11px;}
.chk{width:14px;height:14px;border:1.5px solid #999;border-radius:3px;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
.chk.on{background:#1a1a1a;border-color:#1a1a1a;color:#fff;font-size:8px;}

/* Footer */
.doc-footer{text-align:center;font-size:9px;color:#bbb;margin-top:14px;padding-top:8px;border-top:1px solid #eee;}

/* Baskı */
@media print{
  body{padding:0;}
  .page{padding:12mm 14mm;}
  .no-print{display:none!important;}
  @page{size:A4;margin:0;}
}
</style>
</head>
<body>

<!-- Yazdır butonu -->
<div class="no-print" style="background:#f5f5f5;padding:10px 18px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #ddd;position:sticky;top:0;z-index:10;">
  <span style="font-size:12px;color:#555;">Servis Teslim Tutanağı — <?= htmlspecialchars($order['tracking_code']) ?></span>
  <div style="display:flex;gap:8px;">
    <button onclick="window.print()" style="padding:6px 16px;background:#1a1a1a;color:#fff;border:none;border-radius:6px;font-size:12px;cursor:pointer;font-family:inherit;">🖨 Yazdır / PDF</button>
    <button onclick="window.close()" style="padding:6px 12px;background:#e5e5e5;color:#333;border:none;border-radius:6px;font-size:12px;cursor:pointer;">✕</button>
  </div>
</div>

<div class="page">

  <!-- BAŞLIK -->
  <div class="header">
    <div>
      <div class="firm-name"><?= htmlspecialchars($storeName) ?></div>
      <div class="firm-sub">Apple Teknik Servis<?= $storePhone?' · '.htmlspecialchars($storePhone):'' ?></div>
    </div>
    <div class="form-meta">
      <h1>Servis Teslim Tutanağı</h1>
      <div class="tracking-code"><?= htmlspecialchars($order['tracking_code']) ?></div>
      <div class="form-date"><?= date('d.m.Y H:i', strtotime($order['created_at'])) ?></div>
    </div>
  </div>

  <!-- MÜŞTERİ & CİHAZ -->
  <div class="grid2">
    <div class="info-box">
      <div class="info-box-title">👤 Müşteri Bilgileri</div>
      <div class="info-row"><span class="info-label">Ad Soyad:</span><span class="info-val"><?= htmlspecialchars($order['customer_name']) ?></span></div>
      <?php if($order['customer_phone']): ?><div class="info-row"><span class="info-label">Telefon:</span><span class="info-val" style="font-family:monospace;"><?= htmlspecialchars($order['customer_phone']) ?></span></div><?php endif; ?>
      <?php if($order['customer_tc']): ?><div class="info-row"><span class="info-label">TC Kimlik:</span><span class="info-val" style="font-family:monospace;"><?= htmlspecialchars($order['customer_tc']) ?></span></div><?php endif; ?>
      <div class="info-row"><span class="info-label">Teslim Tarihi:</span><span class="info-val" style="font-family:monospace;"><?= date('d.m.Y H:i', strtotime($order['created_at'])) ?></span></div>
    </div>
    <div class="info-box">
      <div class="info-box-title">📱 Cihaz Bilgileri</div>
      <div class="info-row"><span class="info-label">Model:</span><span class="info-val"><strong><?= htmlspecialchars($order['device_model']) ?></strong></span></div>
      <?php if($order['device_imei']): ?><div class="info-row"><span class="info-label">IMEI:</span><span class="info-val" style="font-family:monospace;font-size:10px;"><?= htmlspecialchars($order['device_imei']) ?></span></div><?php endif; ?>
      <?php if($order['device_serial']??$order['device_serial_no']??''): ?><div class="info-row"><span class="info-label">Seri No:</span><span class="info-val" style="font-family:monospace;"><?= htmlspecialchars($order['device_serial']??$order['device_serial_no']??'') ?></span></div><?php endif; ?>
      <?php if($order['device_color']): ?><div class="info-row"><span class="info-label">Renk:</span><span class="info-val"><?= htmlspecialchars($order['device_color']) ?></span></div><?php endif; ?>
      <?php if($order['device_storage']): ?><div class="info-row"><span class="info-label">Depolama:</span><span class="info-val"><?= htmlspecialchars($order['device_storage']) ?></span></div><?php endif; ?>
      <div class="info-row"><span class="info-label">Genel Durum:</span><span class="info-val"><?= htmlspecialchars($order['device_condition']??'') ?></span></div>
      <div class="info-row"><span class="info-label">Batarya:</span><span class="info-val">%<?= (int)($order['battery_level']??0) ?></span></div>
      <?php if($order['device_password']): ?><div class="info-row"><span class="info-label">Ekran Kilidi:</span><span class="info-val" style="font-family:monospace;"><?= htmlspecialchars($order['device_password']) ?></span></div><?php endif; ?>
    </div>
  </div>

  <!-- ŞİKAYET -->
  <?php if($order['complaint']): ?>
  <div class="complaint-box">
    <div class="complaint-title">⚠ Müşteri Şikayeti</div>
    <div class="complaint-text"><?= nl2br(htmlspecialchars($order['complaint'])) ?></div>
  </div>
  <?php endif; ?>

  <!-- HASAR + AKSESUARLAR -->
  <div class="grid2" style="margin-bottom:10px;">

    <!-- Hasar -->
    <div class="damage-section">
      <div class="damage-section-title">💥 Mevcut Hasar / Çizikler</div>
      <?php if($damages): ?>
        <?php foreach($damages as $i=>$d): ?>
        <div class="damage-item">
          <div class="damage-dot"><?= $i+1 ?></div>
          <span><?= htmlspecialchars($d['label']??'Hasar') ?></span>
          <span style="font-size:9px;color:#888;">(<?= htmlspecialchars($d['device']??'') ?> – %<?= number_format(floatval($d['x']??0),0) ?>, %<?= number_format(floatval($d['y']??0),0) ?>)</span>
        </div>
        <?php endforeach; ?>
      <?php else: ?>
        <div style="font-size:10px;color:#aaa;">Hasar işaretlenmedi — Cihaz hasarsız teslim alındı</div>
      <?php endif; ?>
    </div>

    <!-- Aksesuarlar -->
    <div class="info-box">
      <div class="info-box-title">📦 Teslim Alınan Aksesuarlar</div>
      <?php if($accs): ?>
        <div class="acc-grid">
          <?php foreach($accs as $a): ?>
          <span class="acc-tag"><?= htmlspecialchars($a) ?></span>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div style="font-size:10px;color:#aaa;margin-top:4px;">Aksesuar teslim alınmadı</div>
      <?php endif; ?>
      <?php if($order['accessories_notes']??''): ?>
      <div style="margin-top:6px;font-size:10px;color:#555;"><?= nl2br(htmlspecialchars($order['accessories_notes'])) ?></div>
      <?php endif; ?>
    </div>
  </div>

  <!-- TEKNİSYEN NOTU -->
  <?php if($order['intake_notes']??''): ?>
  <div class="info-box" style="margin-bottom:10px;">
    <div class="info-box-title">🔧 Teknisyen Giriş Notu</div>
    <div style="font-size:11px;line-height:1.6;"><?= nl2br(htmlspecialchars($order['intake_notes'])) ?></div>
  </div>
  <?php endif; ?>

  <!-- SERVİS KABUL ŞARTLARI -->
  <div class="terms-box">
    <strong>Servis Kabul Şartları</strong> — Müşteri, cihazını servise teslim ederek aşağıdaki koşulları kabul etmiş sayılır:
    <ol style="margin:.4rem 0 0 1.1rem;">
      <li>Teslim edilen cihazın yukarıdaki bilgilerle uyumlu olduğunu beyan eder.</li>
      <li>Servis süresince oluşabilecek veri kayıplarından <?= htmlspecialchars($storeName) ?>'in sorumlu olmadığını kabul eder.</li>
      <li>Onaylanmadan servis başlatılmayacağını ve tahmini ücretin değişebileceğini bilir.</li>
      <li>Yukarıda belirtilen hasar ve çiziklerin cihazı teslim etmeden önce mevcut olduğunu kabul eder.</li>
      <li>Teslim tarihinden itibaren 30 gün içinde alınmayan cihazlar için depolama ücreti uygulanır.</li>
    </ol>
  </div>

  <!-- ONAY & İMZA -->
  <div class="consent-row">
    <div class="chk <?= ($order['customer_consent']??0)?'on':'' ?>"><?= ($order['customer_consent']??0)?'✓':'' ?></div>
    <span>Yukarıdaki tüm koşulları okudum, anladım ve kabul ediyorum.</span>
  </div>

  <div class="sign-grid">
    <div class="sign-box">
      <div class="sign-line"></div>
      <div class="sign-label">Müşteri İmzası / <?= htmlspecialchars($order['customer_name']) ?></div>
    </div>
    <div class="sign-box">
      <div class="sign-line"></div>
      <div class="sign-label">Yetkili İmzası / <?= htmlspecialchars($storeName) ?></div>
    </div>
  </div>

  <div class="doc-footer">
    <?= htmlspecialchars($storeName) ?> · <?= date('d.m.Y H:i') ?> · <?= htmlspecialchars($order['tracking_code']) ?> · Bu belge servis teslim tutanağıdır.
  </div>

</div>
</body>
</html>
