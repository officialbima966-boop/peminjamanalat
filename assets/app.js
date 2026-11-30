(function () {
  // Buka/tutup sidebar di layar kecil
  var btn = document.getElementById('menuBtn');
  var side = document.getElementById('sidebar');
  if (btn && side) {
    var backdrop = document.createElement('button');
    backdrop.type = 'button';
    backdrop.className = 'sidebar-backdrop';
    backdrop.setAttribute('aria-label', 'Tutup menu');
    backdrop.hidden = true;
    document.body.appendChild(backdrop);
    var closeMenu = function () {
      side.classList.remove('open');
      backdrop.hidden = true;
      btn.setAttribute('aria-expanded', 'false');
    };
    btn.addEventListener('click', function () {
      var open = side.classList.toggle('open');
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      backdrop.hidden = !open;
    });
    backdrop.addEventListener('click', closeMenu);
    side.querySelectorAll('.nav a').forEach(function (link) { link.addEventListener('click', closeMenu); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') closeMenu(); });
  }

  // Konfirmasi sebelum aksi berisiko: <form data-confirm="Pesan">
  document.addEventListener('submit', function (ev) {
    var msg = ev.target.getAttribute && ev.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) {
      ev.preventDefault();
    }
  });

  // Perkiraan denda pada form pengembalian (angka final dihitung database)
  var f = document.getElementById('formKembali');
  if (f) {
    var tgl = f.querySelector('[name=tgl_kembali]');
    var out = document.getElementById('perkiraanDenda');
    var rencana = f.getAttribute('data-rencana');
    var jumlah = parseInt(f.getAttribute('data-jumlah'), 10) || 0;
    var tarif = parseInt(f.getAttribute('data-tarif'), 10) || 0;
    var hitung = function () {
      if (!tgl.value || !rencana) { out.textContent = '—'; return; }
      var a = new Date(rencana + 'T00:00:00');
      var b = new Date(tgl.value + 'T00:00:00');
      var hari = Math.max(0, Math.round((b - a) / 86400000));
      var denda = hari * jumlah * tarif;
      out.textContent = hari === 0
        ? 'Tepat waktu, tanpa denda'
        : hari + ' hari terlambat · Rp ' + denda.toLocaleString('id-ID');
    };
    tgl.addEventListener('input', hitung);
    hitung();
  }

  // Saat barcode di-scan, salin nilainya ke kode alat dan tandai untuk sinkronisasi server.
  var barcodeInput = document.getElementById('barcodeAlat');
  var codeInput = document.getElementById('kodeAlat');
  var scannedFlag = document.getElementById('barcodeDipindai');
  if (barcodeInput && codeInput && scannedFlag) {
    barcodeInput.addEventListener('input', function () {
      var value = barcodeInput.value.trim();
      scannedFlag.value = value ? '1' : '0';
      if (value) codeInput.value = value;
      codeInput.setCustomValidity(value.length > 20 ? 'Kode alat dari barcode maksimal 20 karakter.' : '');
    });
  }

  // Pemindai barcode kamera pada katalog (scanner USB tetap berfungsi sebagai input keyboard).
  var scanButton = document.getElementById('startBarcodeScan');
  var scanner = document.getElementById('barcodeScanner');
  if (scanButton && scanner) {
    var video = document.getElementById('barcodeVideo');
    var message = document.getElementById('scannerMessage');
    var stream = null;
    var scanning = false;
    var busy = false;
    var closeScanner = function () {
      scanning = false;
      if (stream) stream.getTracks().forEach(function (track) { track.stop(); });
      stream = null;
      video.srcObject = null;
      scanner.hidden = true;
      scanButton.focus();
    };
    var scanFrame = async function () {
      if (!scanning) return;
      if (!busy && video.readyState >= 2) {
        busy = true;
        try {
          var matches = await window.barcodeDetector.detect(video);
          if (matches.length && matches[0].rawValue) {
            var targetName = scanButton.getAttribute('data-scan-target') || 'q';
            var field = document.querySelector('[name="' + targetName + '"]');
            if (!field) {
              message.textContent = 'Kolom barcode tidak ditemukan pada halaman ini.';
              closeScanner();
              return;
            }
            field.value = matches[0].rawValue;
            field.dispatchEvent(new Event('input', { bubbles: true }));
            closeScanner();
            if (scanButton.getAttribute('data-scan-submit') === '1' && field.form) field.form.requestSubmit();
            return;
          }
        } catch (error) {
          message.textContent = 'Barcode belum terbaca. Coba atur jarak dan pencahayaan.';
        } finally {
          busy = false;
        }
      }
      if (scanning) requestAnimationFrame(scanFrame);
    };
    scanButton.addEventListener('click', async function () {
      scanner.hidden = false;
      message.textContent = 'Meminta akses kamera…';
      if (!('BarcodeDetector' in window) || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        message.textContent = 'Pemindaian kamera belum didukung browser ini. Gunakan scanner USB atau kolom pencarian.';
        return;
      }
      try {
        var supported = await window.BarcodeDetector.getSupportedFormats();
        var formats = ['code_39', 'code_128', 'ean_13', 'ean_8', 'upc_a', 'upc_e'].filter(function (format) { return supported.includes(format); });
        if (!formats.length) throw new Error('Format barcode tidak tersedia.');
        window.barcodeDetector = new window.BarcodeDetector({ formats: formats });
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
        video.srcObject = stream;
        await video.play();
        message.textContent = 'Kamera aktif. Posisikan barcode di dalam bingkai.';
        scanning = true;
        requestAnimationFrame(scanFrame);
      } catch (error) {
        message.textContent = error.name === 'NotAllowedError'
          ? 'Izin kamera ditolak. Izinkan kamera di pengaturan browser untuk memindai.'
          : 'Kamera tidak dapat digunakan. Pastikan kamera tersedia dan halaman dibuka melalui localhost.';
        if (stream) stream.getTracks().forEach(function (track) { track.stop(); });
        stream = null;
      }
    });
    document.getElementById('closeBarcodeScan').addEventListener('click', closeScanner);
    scanner.addEventListener('click', function (event) { if (event.target === scanner) closeScanner(); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && !scanner.hidden) closeScanner(); });
  }
})();
