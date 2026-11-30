<div class="scanner-modal" id="barcodeScanner" hidden role="dialog" aria-modal="true" aria-labelledby="scannerTitle">
  <div class="scanner-dialog">
    <div class="scanner-head"><div><span class="scanner-kicker">PEMINDAI KODE</span><h2 id="scannerTitle">Arahkan kamera ke barcode</h2></div><button class="scanner-close" type="button" id="closeBarcodeScan" aria-label="Tutup pemindai">×</button></div>
    <div class="scanner-frame"><video id="barcodeVideo" playsinline muted></video><span class="scanner-target" aria-hidden="true"></span></div>
    <p id="scannerMessage" class="muted" aria-live="polite">Memulai kamera…</p>
    <p class="scanner-fallback">Scanner USB juga dapat digunakan langsung pada kolom yang sedang dipindai.</p>
  </div>
</div>
