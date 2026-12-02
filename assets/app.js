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
    var alatForm = codeInput.form;
    var isNewTool = alatForm && alatForm.getAttribute('data-new-item') === '1';
    if (isNewTool && !barcodeInput.value) barcodeInput.value = codeInput.value;
    if (isNewTool) {
      codeInput.addEventListener('input', function () {
        scannedFlag.value = '0';
        barcodeInput.value = codeInput.value;
        codeInput.setCustomValidity('');
      });
    }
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

  // Notifikasi pengajuan peminjaman real-time untuk petugas/admin
  var notifWrap = document.getElementById('notifWrap');
  var notifToggle = document.getElementById('notifToggle');
  var notifPanel = document.getElementById('notifPanel');
  var notifBadge = document.getElementById('notifBadge');
  var notifList = document.getElementById('notifList');
  if (notifWrap && notifToggle && notifPanel && notifBadge && notifList) {
    var csrfToken = notifWrap.getAttribute('data-notif-csrf') || '';
    var lastCount = parseInt(notifWrap.getAttribute('data-notif-count') || '0', 10) || 0;
    var navPinjam = document.getElementById('navPinjamCount');
    var navKembali = document.getElementById('navKembaliCount');

    var setBadge = function (el, count) {
      if (!el) return;
      el.textContent = String(count);
      el.hidden = count <= 0;
    };

    var makeHidden = function (name, value) {
      var input = document.createElement('input');
      input.type = 'hidden';
      input.name = name;
      input.value = value;
      return input;
    };

    var renderNotifItems = function (items) {
      if (notifPanel.querySelector('details.tolak[open]')) return;
      notifList.replaceChildren();
      if (!items.length) {
        var empty = document.createElement('p');
        empty.className = 'notif-empty';
        empty.textContent = 'Belum ada pengajuan peminjaman menunggu.';
        notifList.appendChild(empty);
        return;
      }
      items.forEach(function (it) {
        var box = document.createElement('div');
        box.className = 'notif-item';

        var head = document.createElement('div');
        head.className = 'notif-item-head';
        var who = document.createElement('strong');
        who.textContent = it.peminjam;
        var num = document.createElement('small');
        num.textContent = '#' + it.id_peminjaman;
        head.appendChild(who);
        head.appendChild(num);

        var meta = document.createElement('div');
        meta.className = 'notif-item-meta';
        meta.textContent = it.nama_alat + ' (' + it.jumlah + ' unit) · Pinjam ' + it.tgl_pinjam;

        var actions = document.createElement('div');
        actions.className = 'notif-item-actions';

        var approveForm = document.createElement('form');
        approveForm.method = 'post';
        approveForm.action = 'peminjaman.php';
        approveForm.appendChild(makeHidden('_csrf', csrfToken));
        approveForm.appendChild(makeHidden('aksi', 'setujui'));
        approveForm.appendChild(makeHidden('id_peminjaman', String(it.id_peminjaman)));
        var approveBtn = document.createElement('button');
        approveBtn.className = 'btn btn-sm btn-ok';
        approveBtn.type = 'submit';
        approveBtn.textContent = 'Setujui';
        approveForm.appendChild(approveBtn);

        var details = document.createElement('details');
        details.className = 'tolak';
        var summary = document.createElement('summary');
        summary.className = 'btn btn-sm btn-danger';
        summary.textContent = 'Tolak';
        details.appendChild(summary);

        var rejectForm = document.createElement('form');
        rejectForm.method = 'post';
        rejectForm.action = 'peminjaman.php';
        rejectForm.appendChild(makeHidden('_csrf', csrfToken));
        rejectForm.appendChild(makeHidden('aksi', 'tolak'));
        rejectForm.appendChild(makeHidden('id_peminjaman', String(it.id_peminjaman)));
        var field = document.createElement('label');
        field.className = 'field';
        field.style.margin = '0 0 .45rem';
        field.textContent = 'Alasan penolakan';
        var textarea = document.createElement('textarea');
        textarea.name = 'catatan';
        textarea.maxLength = 255;
        textarea.required = true;
        field.appendChild(textarea);
        rejectForm.appendChild(field);
        var rejectBtn = document.createElement('button');
        rejectBtn.className = 'btn btn-sm btn-danger';
        rejectBtn.type = 'submit';
        rejectBtn.textContent = 'Tolak pengajuan';
        rejectForm.appendChild(rejectBtn);
        details.appendChild(rejectForm);

        actions.appendChild(approveForm);
        actions.appendChild(details);
        box.appendChild(head);
        box.appendChild(meta);
        box.appendChild(actions);
        notifList.appendChild(box);
      });
    };

    var showToast = function (item) {
      var prev = document.querySelector('.notif-toast');
      if (prev) prev.remove();
      var toast = document.createElement('div');
      toast.className = 'notif-toast';
      toast.setAttribute('role', 'status');
      var text = document.createElement('span');
      text.textContent = item
        ? 'Pengajuan baru dari ' + item.peminjam + ' (' + item.nama_alat + ')'
        : 'Ada pengajuan peminjaman baru menunggu persetujuan.';
      var link = document.createElement('a');
      link.href = 'peminjaman.php?status=menunggu';
      link.textContent = 'Tinjau';
      var close = document.createElement('button');
      close.type = 'button';
      close.setAttribute('aria-label', 'Tutup notifikasi');
      close.textContent = '×';
      close.addEventListener('click', function () { toast.remove(); });
      toast.appendChild(text);
      toast.appendChild(link);
      toast.appendChild(close);
      document.body.appendChild(toast);
      setTimeout(function () { if (toast.parentNode) toast.remove(); }, 8000);
    };

    notifToggle.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = notifPanel.hidden;
      notifPanel.hidden = !open;
      notifToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.addEventListener('click', function (e) {
      if (!notifPanel.hidden && !notifWrap.contains(e.target)) {
        notifPanel.hidden = true;
        notifToggle.setAttribute('aria-expanded', 'false');
      }
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !notifPanel.hidden) {
        notifPanel.hidden = true;
        notifToggle.setAttribute('aria-expanded', 'false');
      }
    });

    setInterval(function () {
      if (document.visibilityState !== 'visible') return;
      fetch('notifikasi.php', { credentials: 'same-origin' })
        .then(function (res) { return res.ok ? res.json() : null; })
        .then(function (data) {
          if (!data || typeof data.menunggu_pinjam !== 'number') return;
          setBadge(navPinjam, data.menunggu_pinjam);
          setBadge(navKembali, data.menunggu_kembali || 0);
          setBadge(notifBadge, data.menunggu_pinjam);
          notifToggle.classList.toggle('has-unread', data.menunggu_pinjam > 0);
          renderNotifItems(Array.isArray(data.items) ? data.items : []);
          if (data.menunggu_pinjam > lastCount) {
            showToast(Array.isArray(data.items) && data.items.length ? data.items[0] : null);
          }
          lastCount = data.menunggu_pinjam;
        })
        .catch(function () {});
    }, 5000);
  }
})();
