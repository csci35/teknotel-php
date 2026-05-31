<?php
// Teslim Formu — Baskı için A4 HTML
// $order, $logs, $storeName, $storePhone değişkenleri tracking.php'den geliyor
$totalParts = 0;
foreach($logs as $l) { if($l['log_type']==='parca') $totalParts += $l['unit_price']*$l['quantity']; }
$warrantyDate = '';
if(($order['warranty_days']??0) > 0 && $order['delivery_date']) {
    $warrantyDate = date('d.m.Y', strtotime($order['delivery_date'].' +'.$order['warranty_days'].' days'));
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<title>Teslim Formu — <?= htmlspecialchars($order['tracking_code']) ?></title>
<style>
*{margin:0;padding:0;box-sizing:border-box;}
body{font-family:'Segoe UI',Arial,sans-serif;font-size:13px;color:#1a1a1a;background:#fff;padding:0;}
.page{width:210mm;min-height:297mm;margin:0 auto;padding:20mm 18mm;}

/* Başlık */
.header{display:flex;justify-content:space-between;align-items:flex-start;padding-bottom:14px;border-bottom:2px solid #1a1a1a;margin-bottom:16px;}
.firm-name{font-size:22px;font-weight:800;letter-spacing:-.02em;color:#1a1a1a;}
.firm-sub{font-size:11px;color:#666;margin-top:3px;}
.form-title{text-align:right;}
.form-title h1{font-size:16px;font-weight:700;color:#1a1a1a;}
.form-title .code{font-size:12px;font-family:monospace;color:#555;margin-top:3px;}
.form-title .date{font-size:11px;color:#888;margin-top:2px;}

/* Bilgi kutuları */
.info-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:14px;}
.info-box{border:1px solid #e5e5e5;border-radius:8px;padding:12px 14px;}
.info-box-title{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#888;margin-bottom:8px;}
.info-row{display:flex;gap:6px;font-size:12px;padding:2px 0;}
.info-label{color:#666;min-width:90px;flex-shrink:0;}
.info-val{font-weight:500;color:#1a1a1a;}

/* Şikayet */
.complaint-box{background:#fff8f0;border:1px solid #fde68a;border-radius:8px;padding:10px 14px;margin-bottom:14px;}
.complaint-box .label{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#b45309;margin-bottom:5px;}
.complaint-box .text{font-size:12px;line-height:1.6;color:#1a1a1a;}

/* İşlem tablosu */
.section-title{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#555;margin-bottom:8px;padding-bottom:4px;border-bottom:1px solid #e5e5e5;}
.log-table{width:100%;border-collapse:collapse;margin-bottom:14px;}
.log-table th{font-size:10px;font-weight:600;text-transform:uppercase;letter-spacing:.07em;color:#888;padding:6px 8px;border-bottom:2px solid #e5e5e5;text-align:left;}
.log-table td{font-size:12px;padding:7px 8px;border-bottom:1px solid #f0f0f0;vertical-align:top;}
.log-table tr:last-child td{border-bottom:none;}
.log-type-badge{display:inline-block;font-size:9px;font-weight:600;padding:2px 7px;border-radius:100px;}
.lt-islem{background:#dbeafe;color:#1e40af;}
.lt-parca{background:#dcfce7;color:#166534;}
.lt-not  {background:#fef3c7;color:#92400e;}

/* Ücret özeti */
.fee-box{border:2px solid #1a1a1a;border-radius:8px;padding:12px 16px;margin-bottom:14px;display:flex;justify-content:space-between;align-items:center;}
.fee-label{font-size:11px;color:#555;}
.fee-amount{font-size:22px;font-weight:800;color:#1a1a1a;}
.fee-method{font-size:11px;color:#555;margin-top:2px;}

/* Garanti */
.warranty-box{background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:10px 14px;margin-bottom:14px;display:flex;align-items:center;gap:10px;}
.warranty-icon{font-size:18px;}
.warranty-text{font-size:12px;color:#166534;}
.warranty-date{font-size:13px;font-weight:700;color:#166534;}

/* İmza */
.sign-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:20px;}
.sign-box{text-align:center;}
.sign-line{border-top:1px solid #1a1a1a;margin-bottom:6px;margin-top:40px;}
.sign-label{font-size:10px;color:#666;}

/* Footer */
.footer{text-align:center;font-size:10px;color:#aaa;margin-top:20px;padding-top:10px;border-top:1px solid #e5e5e5;}

/* Baskı */
@media print{
  body{padding:0;}
  .page{padding:15mm;}
  .no-print{display:none!important;}
  @page{size:A4;margin:0;}
}
</style>
</head>
<body>

<!-- Yazdır butonu -->
<div class="no-print" style="background:#f5f5f5;padding:12px 20px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #ddd;">
  <span style="font-size:13px;color:#555;">Teslim Formu — <?= htmlspecialchars($order['tracking_code']) ?></span>
  <div style="display:flex;gap:8px;">
    <button onclick="window.print()" style="padding:7px 18px;background:#1a1a1a;color:#fff;border:none;border-radius:7px;font-size:13px;cursor:pointer;font-family:inherit;">🖨 Yazdır / PDF</button>
    <button onclick="window.close()" style="padding:7px 14px;background:#e5e5e5;color:#333;border:none;border-radius:7px;font-size:13px;cursor:pointer;">✕ Kapat</button>
  </div>
</div>

<div class="page">
  <!-- BAŞLIK -->
  <div class="header">
    <div>
      <div class="firm-name"><?= htmlspecialchars($storeName) ?></div>
      <div class="firm-sub">Apple Yetkili Teknik Servis<?= $storePhone?' · '.$storePhone:'' ?></div>
    </div>
    <div class="form-title">
      <h1>SERVİS TESLİM FORMU</h1>
      <div class="code"><?= htmlspecialchars($order['tracking_code']) ?></div>
      <div class="date">Teslim: <?= $order['delivery_date']?date('d.m.Y H:i',strtotime($order['delivery_date'])):date('d.m.Y') ?></div>
    </div>
  </div>

  <!-- MÜŞTERİ & CİHAZ BİLGİLERİ -->
  <div class="info-grid">
    <div class="info-box">
      <div class="info-box-title">👤 Müşteri Bilgileri</div>
      <div class="info-row"><span class="info-label">Ad Soyad:</span><span class="info-val"><?= htmlspecialchars($order['customer_name']) ?></span></div>
      <?php if($order['customer_phone']): ?><div class="info-row"><span class="info-label">Telefon:</span><span class="info-val" style="font-family:monospace;"><?= htmlspecialchars($order['customer_phone']) ?></span></div><?php endif; ?>
      <?php if($order['customer_tc']): ?><div class="info-row"><span class="info-label">TC Kimlik:</span><span class="info-val" style="font-family:monospace;"><?= htmlspecialchars($order['customer_tc']) ?></span></div><?php endif; ?>
      <div class="info-row"><span class="info-label">Teslim Tarihi:</span><span class="info-val" style="font-family:monospace;"><?= $order['intake_date']?date('d.m.Y',strtotime($order['intake_date'])):date('d.m.Y',strtotime($order['created_at'])) ?></span></div>
    </div>
    <div class="info-box">
      <div class="info-box-title">📱 Cihaz Bilgileri</div>
      <div class="info-row"><span class="info-label">Model:</span><span class="info-val"><?= htmlspecialchars($order['device_model']) ?></span></div>
      <?php if($order['device_imei']): ?><div class="info-row"><span class="info-label">IMEI/Seri:</span><span class="info-val" style="font-family:monospace;font-size:11px;"><?= htmlspecialchars($order['device_imei']) ?></span></div><?php endif; ?>
      <?php if($order['device_color']): ?><div class="info-row"><span class="info-label">Renk:</span><span class="info-val"><?= htmlspecialchars($order['device_color']) ?></span></div><?php endif; ?>
      <?php if($order['device_storage']): ?><div class="info-row"><span class="info-label">Depolama:</span><span class="info-val"><?= htmlspecialchars($order['device_storage']) ?></span></div><?php endif; ?>
      <?php if($order['device_condition']): ?><div class="info-row"><span class="info-label">Teslim Durumu:</span><span class="info-val"><?= htmlspecialchars($order['device_condition']) ?></span></div><?php endif; ?>
    </div>
  </div>

  <!-- ŞİKAYET -->
  <?php if($order['complaint']): ?>
  <div class="complaint-box">
    <div class="label">⚠ Müşteri Şikayeti</div>
    <div class="text"><?= nl2br(htmlspecialchars($order['complaint'])) ?></div>
  </div>
  <?php endif; ?>

  <!-- YAPILAN İŞLEMLER VE PARÇALAR -->
  <?php
  $islemLogs = array_filter($logs, fn($l)=>$l['log_type']==='islem');
  $parcaLogs = array_filter($logs, fn($l)=>$l['log_type']==='parca');
  $notLogs   = array_filter($logs, fn($l)=>$l['log_type']==='not');
  ?>
  <?php if($logs): ?>
  <div class="section-title">🔧 Yapılan İşlemler ve Kullanılan Parçalar</div>
  <table class="log-table">
    <thead>
      <tr>
        <th style="width:70px;">Tür</th>
        <th>Açıklama / Parça</th>
        <th style="width:50px;text-align:center;">Adet</th>
        <th style="width:80px;text-align:right;">Fiyat</th>
        <th style="width:90px;">Teknisyen</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach($logs as $l): ?>
    <tr>
      <td><span class="log-type-badge lt-<?= $l['log_type'] ?>"><?= $l['log_type']==='islem'?'İşlem':($l['log_type']==='parca'?'Parça':'Not') ?></span></td>
      <td>
        <?php if($l['part_name']): ?><strong><?= htmlspecialchars($l['part_name']) ?></strong><?php endif; ?>
        <?php if($l['description']): ?><div style="color:#555;margin-top:1px;"><?= htmlspecialchars($l['description']) ?></div><?php endif; ?>
      </td>
      <td style="text-align:center;"><?= $l['log_type']==='parca'?($l['quantity']??1):'-' ?></td>
      <td style="text-align:right;font-family:monospace;"><?= $l['unit_price']>0?'₺'.number_format($l['unit_price'],2,',','.'):'-' ?></td>
      <td style="font-size:11px;color:#666;"><?= htmlspecialchars($l['tech_name']??'') ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php else: ?>
  <div class="section-title">🔧 Yapılan İşlemler</div>
  <div style="padding:12px;background:#f5f5f5;border-radius:8px;font-size:12px;color:#888;margin-bottom:14px;">İşlem kaydı girilmemiş.</div>
  <?php endif; ?>

  <!-- TESLIM NOTU -->
  <?php if($order['delivery_notes']): ?>
  <div style="background:#f8f9fa;border:1px solid #e5e5e5;border-radius:8px;padding:10px 14px;margin-bottom:14px;">
    <div style="font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#888;margin-bottom:5px;">📋 Teslim Notu</div>
    <div style="font-size:12px;line-height:1.6;"><?= nl2br(htmlspecialchars($order['delivery_notes'])) ?></div>
  </div>
  <?php endif; ?>

  <!-- ÜCRET ÖZETİ -->
  <?php
  $totalServiceFee = (float)($order['service_fee']??0);
  $partsFee = array_sum(array_map(fn($l)=>$l['log_type']==='parca'?(float)$l['unit_price']*($l['quantity']??1):0, $logs));
  $laborFee = $totalServiceFee - $partsFee;
  ?>
  <div style="border:2px solid #1a1a1a;border-radius:8px;overflow:hidden;margin-bottom:14px;">
    <?php if($partsFee>0): ?>
    <div style="display:flex;justify-content:space-between;padding:8px 14px;border-bottom:1px solid #e5e5e5;">
      <span style="font-size:11px;color:#555;">İşçilik / Servis Ücreti</span>
      <span style="font-size:12px;font-weight:600;font-family:monospace;">₺<?= number_format($laborFee,2,',','.') ?></span>
    </div>
    <div style="display:flex;justify-content:space-between;padding:8px 14px;border-bottom:1px solid #e5e5e5;background:#f9fafb;">
      <span style="font-size:11px;color:#555;">Parça Tutarı</span>
      <span style="font-size:12px;font-weight:600;font-family:monospace;color:#166534;">₺<?= number_format($partsFee,2,',','.') ?></span>
    </div>
    <div style="display:flex;justify-content:space-between;align-items:center;padding:10px 14px;">
      <div>
        <div style="font-size:11px;color:#555;">Genel Toplam</div>
        <?php if($order['payment_method']): ?><div style="font-size:10px;color:#888;">Ödeme: <?= htmlspecialchars($order['payment_method']) ?></div><?php endif; ?>
      </div>
      <div style="font-size:22px;font-weight:800;">₺<?= number_format($totalServiceFee,2,',','.') ?></div>
    </div>
    <?php else: ?>
    <div style="display:flex;justify-content:space-between;align-items:center;padding:12px 16px;">
      <div>
        <div style="font-size:11px;color:#555;">Toplam Servis Ücreti</div>
        <?php if($order['payment_method']): ?><div style="font-size:10px;color:#888;">Ödeme: <?= htmlspecialchars($order['payment_method']) ?></div><?php endif; ?>
      </div>
      <div style="font-size:22px;font-weight:800;">₺<?= number_format($totalServiceFee,2,',','.') ?></div>
    </div>
    <?php endif; ?>
  </div>

  <!-- GARANTİ -->
  <?php if(($order['warranty_days']??0)>0): ?>
  <div class="warranty-box">
    <div class="warranty-icon">🛡️</div>
    <div>
      <div class="warranty-text">Bu servis işlemi <strong><?= $order['warranty_days'] ?> gün</strong> garantilidir.</div>
      <?php if($warrantyDate): ?><div class="warranty-date">Garanti Bitiş: <?= $warrantyDate ?></div><?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <!-- İMZA ALANI -->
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

  <div class="footer">
    Bu form <?= htmlspecialchars($storeName) ?> tarafından düzenlenmiştir. · <?= date('d.m.Y H:i') ?> · <?= htmlspecialchars($order['tracking_code']) ?>
  </div>
</div>

</body>
</html>
