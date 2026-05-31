<?php
// invoice_pdf.php — $inv, $items, $storeName, $storePhone, $storeAddress değişkenleri dışarıdan gelir
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<title>Fatura — <?= htmlspecialchars($inv['invoice_no']) ?></title>
<style>
*{margin:0;padding:0;box-sizing:border-box;}
body{font-family:'Segoe UI',Arial,sans-serif;font-size:12px;color:#1a1a1a;background:#fff;}
.page{width:210mm;min-height:297mm;margin:0 auto;padding:14mm 16mm;}

/* Başlık */
.header{display:flex;justify-content:space-between;align-items:flex-start;padding-bottom:14px;border-bottom:3px solid #1a1a1a;margin-bottom:18px;}
.firm-name{font-size:22px;font-weight:900;letter-spacing:-.02em;}
.firm-sub{font-size:10px;color:#666;margin-top:3px;line-height:1.6;}
.inv-meta{text-align:right;}
.inv-meta h1{font-size:24px;font-weight:900;text-transform:uppercase;letter-spacing:.08em;color:#1a1a1a;}
.inv-no{font-size:13px;font-weight:700;font-family:monospace;margin-top:4px;color:#444;}
.inv-date{font-size:10px;color:#888;margin-top:3px;}

/* Bilgi grid */
.info-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:18px;}
.info-box{padding:10px 14px;background:#f8f8f8;border-radius:7px;border-left:3px solid #1a1a1a;}
.info-box-title{font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.12em;color:#888;margin-bottom:7px;}
.info-row{display:flex;gap:6px;font-size:11px;padding:2px 0;}
.info-label{color:#666;min-width:70px;flex-shrink:0;}
.info-val{font-weight:500;color:#1a1a1a;}

/* Tablo */
.items-table{width:100%;border-collapse:collapse;margin-bottom:16px;}
.items-table thead tr{background:#1a1a1a;color:#fff;}
.items-table th{padding:8px 10px;font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;text-align:left;}
.items-table th:last-child,.items-table td:last-child{text-align:right;}
.items-table th:nth-child(2),.items-table td:nth-child(2){text-align:center;}
.items-table th:nth-child(3),.items-table td:nth-child(3){text-align:right;}
.items-table tbody tr{border-bottom:1px solid #e8e8e8;}
.items-table tbody tr:nth-child(even){background:#fafafa;}
.items-table td{padding:9px 10px;font-size:11px;}
.items-table td:first-child{color:#333;}
.items-table td:nth-child(2){font-family:monospace;color:#555;}
.items-table td:nth-child(3){font-family:monospace;color:#333;}
.items-table td:last-child{font-family:monospace;font-weight:700;}

/* Toplam */
.totals{display:flex;justify-content:flex-end;margin-bottom:18px;}
.totals-box{min-width:240px;border:2px solid #1a1a1a;border-radius:7px;overflow:hidden;}
.totals-row{display:flex;justify-content:space-between;padding:7px 14px;font-size:11px;border-bottom:1px solid #e8e8e8;}
.totals-row:last-child{border-bottom:none;}
.totals-row.kdv{color:#d97706;font-weight:600;}
.totals-row.total{background:#1a1a1a;color:#fff;font-size:14px;font-weight:800;}
.totals-row.total span{font-family:monospace;}

/* Notlar */
.notes-box{background:#fffbf0;border:1px solid #fde68a;border-radius:7px;padding:9px 12px;margin-bottom:14px;font-size:11px;color:#78350f;line-height:1.6;}

/* İmza */
.sign-grid{display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-top:20px;}
.sign-box{text-align:center;}
.sign-line{border-top:1px solid #999;margin-bottom:5px;margin-top:48px;}
.sign-label{font-size:9px;color:#666;}

/* Footer */
.doc-footer{text-align:center;font-size:9px;color:#ccc;margin-top:16px;padding-top:10px;border-top:1px solid #eee;}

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

<div class="no-print" style="background:#f5f5f5;padding:10px 18px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #ddd;position:sticky;top:0;z-index:10;">
  <span style="font-size:12px;color:#555;">Fatura — <?= htmlspecialchars($inv['invoice_no']) ?></span>
  <div style="display:flex;gap:8px;">
    <button onclick="window.print()" style="padding:6px 16px;background:#1a1a1a;color:#fff;border:none;border-radius:6px;font-size:12px;cursor:pointer;">🖨 Yazdır / PDF</button>
    <button onclick="window.close()" style="padding:6px 12px;background:#e5e5e5;color:#333;border:none;border-radius:6px;font-size:12px;cursor:pointer;">✕</button>
  </div>
</div>

<div class="page">

  <!-- BAŞLIK -->
  <div class="header">
    <div>
      <?php
      $pdfLogo = store_setting($storeId,'firm_logo','');
      if($pdfLogo): ?>
      <img src="<?= h($pdfLogo) ?>" style="max-height:55px;max-width:180px;object-fit:contain;margin-bottom:6px;display:block;">
      <?php endif; ?>
      <div class="firm-name"><?= htmlspecialchars($storeName) ?></div>
      <div class="firm-sub">
        <?php if($storePhone): ?>📞 <?= htmlspecialchars($storePhone) ?><br><?php endif; ?>
        <?php if($storeAddress): ?>📍 <?= htmlspecialchars($storeAddress) ?><br><?php endif; ?>
        Apple Teknik Servis
      </div>
    </div>
    <div class="inv-meta">
      <h1>Fatura</h1>
      <div class="inv-no"><?= htmlspecialchars($inv['invoice_no']) ?></div>
      <div class="inv-date">Tarih: <?= date('d.m.Y',strtotime($inv['issued_at'])) ?></div>
      <?php if($inv['payment_method']): ?>
      <div class="inv-date">Ödeme: <?= htmlspecialchars($inv['payment_method']) ?></div>
      <?php endif; ?>
    </div>
  </div>

  <!-- BİLGİLER -->
  <div class="info-grid">
    <div class="info-box">
      <div class="info-box-title">Müşteri Bilgileri</div>
      <div class="info-row"><span class="info-label">Ad Soyad:</span><span class="info-val"><strong><?= htmlspecialchars($inv['customer_name']) ?></strong></span></div>
      <?php if($inv['customer_phone']): ?><div class="info-row"><span class="info-label">Telefon:</span><span class="info-val" style="font-family:monospace;"><?= htmlspecialchars($inv['customer_phone']) ?></span></div><?php endif; ?>
      <?php if($inv['customer_tc']): ?><div class="info-row"><span class="info-label">TC Kimlik:</span><span class="info-val" style="font-family:monospace;"><?= htmlspecialchars($inv['customer_tc']) ?></span></div><?php endif; ?>
      <?php if($inv['customer_address']): ?><div class="info-row"><span class="info-label">Adres:</span><span class="info-val"><?= htmlspecialchars($inv['customer_address']) ?></span></div><?php endif; ?>
    </div>
    <div class="info-box" style="border-left-color:#6366f1;">
      <div class="info-box-title" style="color:#6366f1;">Fatura Detayları</div>
      <div class="info-row"><span class="info-label">Fatura No:</span><span class="info-val" style="font-family:monospace;font-weight:700;"><?= htmlspecialchars($inv['invoice_no']) ?></span></div>
      <div class="info-row"><span class="info-label">Tarih:</span><span class="info-val"><?= date('d.m.Y H:i',strtotime($inv['issued_at'])) ?></span></div>
      <?php if($inv['kdv_rate']>0): ?>
      <div class="info-row"><span class="info-label">KDV Oranı:</span><span class="info-val" style="color:#d97706;font-weight:700;">%<?= (int)$inv['kdv_rate'] ?></span></div>
      <?php else: ?>
      <div class="info-row"><span class="info-label">KDV:</span><span class="info-val" style="color:#888;">KDV Dahil Değil</span></div>
      <?php endif; ?>
      <div class="info-row"><span class="info-label">Durum:</span><span class="info-val">✓ Kesildi</span></div>
    </div>
  </div>

  <!-- KALEMLER -->
  <table class="items-table">
    <thead>
      <tr>
        <th style="width:55%;">Açıklama</th>
        <th style="width:10%;">Adet</th>
        <th style="width:17%;">Birim Fiyat</th>
        <th style="width:18%;">Tutar</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach($items as $item): ?>
      <tr>
        <td><?= htmlspecialchars($item['description']) ?></td>
        <td><?= (int)$item['quantity'] ?></td>
        <td>₺<?= number_format($item['unit_price'],2,',','.') ?></td>
        <td>₺<?= number_format($item['total'],2,',','.') ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <!-- TOPLAM -->
  <div class="totals">
    <div class="totals-box">
      <div class="totals-row">
        <span>Ara Toplam</span>
        <span style="font-family:monospace;font-weight:600;">₺<?= number_format($inv['subtotal'],2,',','.') ?></span>
      </div>
      <?php if($inv['kdv_rate']>0): ?>
      <div class="totals-row kdv">
        <span>KDV (%<?= (int)$inv['kdv_rate'] ?>)</span>
        <span style="font-family:monospace;">+₺<?= number_format($inv['kdv_amount'],2,',','.') ?></span>
      </div>
      <?php endif; ?>
      <div class="totals-row total">
        <span>GENEL TOPLAM</span>
        <span>₺<?= number_format($inv['total'],2,',','.') ?></span>
      </div>
    </div>
  </div>

  <?php if($inv['notes']): ?>
  <div class="notes-box"><strong>Not:</strong> <?= nl2br(htmlspecialchars($inv['notes'])) ?></div>
  <?php endif; ?>

  <!-- İMZA -->
  <div class="sign-grid">
    <div class="sign-box">
      <div class="sign-line"></div>
      <div class="sign-label">Müşteri İmzası / <?= htmlspecialchars($inv['customer_name']) ?></div>
    </div>
    <div class="sign-box">
      <div class="sign-line"></div>
      <div class="sign-label">Yetkili İmzası / <?= htmlspecialchars($storeName) ?></div>
    </div>
  </div>

  <div class="doc-footer">
    <?= htmlspecialchars($storeName) ?> · <?= htmlspecialchars($inv['invoice_no']) ?> · <?= date('d.m.Y') ?> · Bu belge fatura niteliğindedir.
  </div>

</div>
</body>
</html>
