<?php
require __DIR__ . '/config.php';
$user = require_role('admin', 'petugas');

db()->exec('CREATE TABLE IF NOT EXISTS label_cetak_counter (
    id_alat INT NOT NULL PRIMARY KEY,
    nomor_terakhir INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isJson = stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false;
    if (!$isJson) {
        csrf_verify();
        if (($_POST['aksi'] ?? '') === 'hapus') {
            $deleteId = filter_var($_POST['id_alat'] ?? null, FILTER_VALIDATE_INT);
            if ($deleteId === false || $deleteId < 1) {
                set_flash('error', 'Alat tidak ditemukan.');
            } else {
                try {
                    $stmt = db()->prepare('DELETE FROM alat WHERE id_alat = ?');
                    $stmt->execute([$deleteId]);
                    if ($stmt->rowCount()) {
                        q_exec('DELETE FROM label_cetak_counter WHERE id_alat = ?', [$deleteId]);
                        set_flash('ok', 'Alat berhasil dihapus.');
                    } else {
                        set_flash('error', 'Alat tidak ditemukan.');
                    }
                } catch (PDOException $e) {
                    set_flash('error', 'Alat tidak bisa dihapus karena sudah memiliki riwayat peminjaman.');
                }
            }
        }
        redirect('label_barcode.php');
    }

    $raw = file_get_contents('php://input');
    $payload = json_decode($raw ?: '{}', true);
    $token = is_array($payload) ? ($payload['_csrf'] ?? '') : ($_POST['_csrf'] ?? '');
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['ok' => false, 'error' => 'Sesi kedaluwarsa.']));
    }
    $updates = is_array($payload['updates'] ?? null) ? $payload['updates'] : [];
    $stmt = db()->prepare('INSERT INTO label_cetak_counter (id_alat, nomor_terakhir) VALUES (?, ?) ON DUPLICATE KEY UPDATE nomor_terakhir = VALUES(nomor_terakhir)');
    foreach ($updates as $u) {
        $aid = (int)($u['id_alat'] ?? 0);
        $num = max(0, min(99999, (int)($u['nomor_terakhir'] ?? 0)));
        if ($aid > 0) {
            $stmt->execute([$aid, $num]);
        }
    }
    header('Content-Type: application/json; charset=utf-8');
    exit(json_encode(['ok' => true]));
}

$id = (int)($_GET['id'] ?? 0);
$sql = 'SELECT a.id_alat, a.kode_alat, a.barcode, a.nama_alat, k.nama_kategori,
               v.total_aset, COALESCE(c.nomor_terakhir, 0) AS nomor_terakhir
        FROM alat a
        JOIN kategori k ON k.id_kategori = a.id_kategori
        JOIN v_inventaris_alat v ON v.id_alat = a.id_alat
        LEFT JOIN label_cetak_counter c ON c.id_alat = a.id_alat';
$alatList = $id
    ? q_all($sql . ' WHERE a.id_alat = ?', [$id])
    : q_all($sql . ' ORDER BY a.kode_alat');
if (!$alatList) {
    http_response_code(404);
    exit('Alat tidak ditemukan.');
}

render_header('Cetak label barcode', 'barcode');
?>
<style>
  .label-hero { position: relative; overflow: hidden; display: flex; justify-content: space-between; align-items: center; gap: 1.5rem; padding: 1.5rem 1.7rem; margin-bottom: 1rem; border-radius: 10px; color: #fff; background: linear-gradient(115deg, #142c49, #28517b); box-shadow: 0 8px 22px rgba(22,38,58,.14); }
  .label-hero::after { content: ''; position: absolute; right: 2rem; top: -3.4rem; width: 10rem; height: 10rem; border: 1px solid rgba(255,255,255,.12); border-radius: 50%; box-shadow: 0 0 0 1rem rgba(255,255,255,.035), 0 0 0 2rem rgba(255,255,255,.025); }
  .label-hero-copy, .label-stats { position: relative; z-index: 1; }
  .label-kicker { margin: 0 0 .35rem; color: #f0b400; font-size: .76rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; }
  .label-hero h2 { margin: 0; color: #fff; font-size: clamp(1.35rem, 2.5vw, 1.9rem); }
  .label-hero p { margin: .4rem 0 0; color: #d4deea; }
  .label-stats { display: flex; gap: .65rem; }
  .label-stat { min-width: 6rem; padding: .75rem .9rem; border: 1px solid rgba(255,255,255,.18); border-radius: 8px; background: rgba(255,255,255,.08); }
  .label-stat strong { display: block; font: 700 1.45rem/1 var(--font-display); }
  .label-stat span { display: block; margin-top: .3rem; color: #d4deea; font-size: .76rem; }
  .label-toolbar { display: flex; align-items: end; flex-wrap: wrap; gap: .65rem; padding: 1rem; margin-bottom: 1rem; border: 1px solid var(--line); border-radius: 8px; background: var(--surface); box-shadow: 0 3px 12px rgba(22,38,58,.04); }
  .label-toolbar button, .label-toolbar a { min-height: 2.55rem; padding: .58rem .9rem; border: 1px solid #c1ccd7; border-radius: 5px; background: #fff; color: #16263a; font: 600 .9rem var(--font-body); text-decoration: none; cursor: pointer; transition: .15s ease; }
  .label-toolbar button:hover, .label-toolbar a:hover { border-color: #27507f; background: #f3f6f9; }
  .label-toolbar .print-selected { background: #1b3556; color: #fff; border-color: #1b3556; }
  .label-toolbar .print-selected:hover { background: #27507f; }
  .label-toolbar button:disabled { opacity: .45; cursor: not-allowed; }
  .label-search { flex: 1 1 15rem; min-width: min(15rem, 100%); font-size: .82rem; font-weight: 700; color: var(--muted); }
  .label-search input { display: block; width: 100%; height: 2.55rem; margin-top: .3rem; padding: .55rem .7rem; border: 1px solid #b4c0cb; border-radius: 5px; background: #fff; font: 400 .92rem var(--font-body); }
  .selection-count { flex-basis: 100%; color: var(--muted); font-size: .82rem; }
  .label-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 20rem), 1fr)); gap: 1rem; align-items: start; }
  .label-item { min-width: 0; padding: .85rem; border: 1px solid var(--line); border-radius: 9px; background: var(--surface); box-shadow: 0 4px 14px rgba(22,38,58,.055); transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease; }
  .label-item:hover { transform: translateY(-2px); border-color: #a8b9ca; box-shadow: 0 8px 20px rgba(22,38,58,.1); }
  .label-options { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .5rem .65rem; margin-bottom: .7rem; color: var(--muted); font-size: .82rem; }
  .label-options label { display: inline-flex; align-items: center; gap: .35rem; }
  .label-options input[type=checkbox] { width: 1rem; height: 1rem; accent-color: #1b3556; }
  .label-options input[type=number] { width: 4.1rem; margin: 0; padding: .3rem .38rem; border: 1px solid #b4c0cb; border-radius: 4px; font: inherit; }
  .label-option-nums { display: inline-flex; align-items: center; gap: .55rem; margin-left: auto; }
  .barcode-label { position: relative; width: 100%; max-width: 18rem; min-height: 11.5rem; margin: 0 auto; padding: 1rem .9rem; border: 1px dashed #aab5bf; border-radius: 6px; background: linear-gradient(145deg, #fff, #f8fafc); display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; color: #111; }
  .barcode-label::before, .barcode-label::after { content: ''; position: absolute; width: .28cm; height: .28cm; border: 1px solid #b9c4ce; }
  .barcode-label::before { top: .18cm; left: .18cm; border-right: 0; border-bottom: 0; }
  .barcode-label::after { right: .18cm; bottom: .18cm; border-left: 0; border-top: 0; }
  .barcode-label .label-name { max-width: 100%; overflow-wrap: anywhere; font-size: 12pt; font-weight: 700; line-height: 1.25; }
  .barcode-label .label-category { margin-top: .22rem; padding: .12rem .55rem; border-radius: 99px; background: #edf2f7; font-size: 8.5pt; letter-spacing: .04em; text-transform: uppercase; }
  .barcode-label img { display: block; width: 100%; max-width: 15.5rem; height: auto; max-height: 4.5rem; object-fit: contain; margin: .55rem auto .3rem; image-rendering: crisp-edges; }
  .barcode-label .label-code { font: 700 10.5pt/1.2 var(--font-mono), monospace; letter-spacing: .1em; }
  .barcode-label .label-seq { margin-top: .22rem; font: 700 9pt/1.2 var(--font-mono), monospace; color: #1b3556; }
  .label-card-actions { display: flex; justify-content: space-between; align-items: center; gap: .5rem; margin-top: .6rem; }
  .label-delete-form { margin: 0; }
  .empty-filter { display: none; padding: 2rem; border: 1px dashed var(--line); border-radius: 8px; color: var(--muted); text-align: center; background: var(--surface); }
  #print-area { display: none; }
  @media (max-width: 700px) {
    .label-hero { align-items: flex-start; flex-direction: column; padding: 1.2rem; }
    .label-stats { width: 100%; }
    .label-stat { flex: 1; min-width: 0; }
    .label-toolbar > button, .label-toolbar > a { flex: 1 1 auto; }
  }
  @page { size: 64mm 72mm; margin: 0; }
  @media print {
    html, body { margin: 0; padding: 0; min-height: 0; height: auto; background: #fff; }
    .app, .main, .content, #print-area { display: block; width: 100%; max-width: none; min-height: 0; height: auto; margin: 0; padding: 0; }
    .flash, .label-hero, .label-toolbar, .label-list, .empty-filter { display: none !important; }
    #print-area .barcode-label { width: 100%; max-width: 60mm; height: auto; min-height: 0; margin: 0 auto; padding: 3mm 2.5mm; border: 0; border-top: 1.5px solid #000; border-bottom: 1.5px solid #000; border-radius: 0; background: #fff; color: #000; break-inside: avoid; page-break-inside: avoid; page-break-after: always; break-after: page; }
    #print-area .barcode-label:last-child { page-break-after: auto; break-after: auto; }
    #print-area .barcode-label::before, #print-area .barcode-label::after { display: none; }
    #print-area .barcode-label .label-name { font-size: 11pt; line-height: 1.2; color: #000; }
    #print-area .barcode-label .label-category { width: 100%; margin-top: 1mm; padding: 0 0 2mm; border-bottom: 1px dashed #333; border-radius: 0; background: transparent; color: #000; font-size: 7.5pt; line-height: 1.2; letter-spacing: .08em; }
    #print-area .barcode-label img { width: 100%; max-width: 55mm; height: auto; max-height: 18mm; object-fit: contain; margin: 2.5mm auto 1.5mm; image-rendering: crisp-edges; }
    #print-area .barcode-label .label-code { font: 700 10pt/1.2 var(--font-mono), monospace; letter-spacing: .1em; color: #000; }
    #print-area .barcode-label .label-seq { margin-top: 1mm; font: 700 8.5pt/1.2 var(--font-mono), monospace; color: #000; }
  }
</style>
<section class="label-hero">
  <div class="label-hero-copy">
    <p class="label-kicker">Inventaris · Label aset</p>
    <h2>Siapkan label untuk setiap alat</h2>
    <p>Barcode dibuat unik untuk setiap unit. Jumlah label otomatis mengikuti total unit alat.</p>
  </div>
  <div class="label-stats" aria-label="Ringkasan label">
    <div class="label-stat"><strong><?= count($alatList) ?></strong><span>Total alat</span></div>
    <div class="label-stat"><strong id="selected-stat"><?= count($alatList) ?></strong><span>Dipilih</span></div>
    <div class="label-stat"><strong id="copies-stat"><?= count($alatList) ?></strong><span>Salinan</span></div>
  </div>
</section>
<div class="label-toolbar" id="label-toolbar">
  <label class="label-search">Cari alat
    <input id="label-search" type="search" placeholder="Nama alat, kode, atau barcode">
  </label>
  <button type="button" id="select-all">Pilih semua</button>
  <button type="button" id="select-none">Hapus pilihan</button>
  <button type="button" class="print-selected" id="print-selected">Cetak label terpilih</button>
  <?php if (in_array(current_user()['role'] ?? '', ['admin', 'petugas'], true)): ?><a href="alat_form.php?return_to=label_barcode.php">+ Tambah alat</a><?php endif; ?>
  <a href="alat.php">Kembali ke katalog</a>
  <span class="selection-count" id="selection-count" aria-live="polite"></span>
</div>
<div class="label-list" id="label-list">
<?php foreach ($alatList as $alat):
    $nextSeq = (int)$alat['nomor_terakhir'] + 1;
    $seqText = str_pad((string)$nextSeq, 2, '0', STR_PAD_LEFT);
    $copyCount = max(1, min(100, (int)$alat['total_aset']));
?>
  <div class="label-item" data-id="<?= (int)$alat['id_alat'] ?>" data-base-code="<?= e($alat['barcode']) ?>" data-search="<?= e(strtolower($alat['nama_alat'] . ' ' . $alat['kode_alat'] . ' ' . $alat['barcode'])) ?>">
    <div class="label-options">
      <label><input class="label-check" type="checkbox" checked> Sertakan</label>
      <div class="label-option-nums">
        <label>Salinan <input class="label-quantity" type="number" min="1" max="100" value="<?= $copyCount ?>" aria-label="Jumlah salinan <?= e($alat['nama_alat']) ?>"></label>
        <label>No. <input class="label-seq-start" type="number" min="1" max="99999" value="<?= $nextSeq ?>" aria-label="Nomor awal <?= e($alat['nama_alat']) ?>"></label>
      </div>
    </div>
    <article class="barcode-label">
      <div class="label-name"><?= e($alat['nama_alat']) ?></div>
      <div class="label-category"><?= e($alat['nama_kategori']) ?></div>
      <img src="barcode.php?id=<?= (int)$alat['id_alat'] ?>&amp;seq=<?= $nextSeq ?>" alt="Barcode <?= e($alat['barcode'] . '-' . str_pad((string)$nextSeq, 4, '0', STR_PAD_LEFT)) ?>">
      <div class="label-code"><?= e($alat['barcode'] . '-' . str_pad((string)$nextSeq, 4, '0', STR_PAD_LEFT)) ?></div>
      <div class="label-seq">
        <?php if ($alat['kode_alat'] !== $alat['barcode']): ?>Kode: <?= e($alat['kode_alat']) ?> · <?php endif; ?>No. <span data-seq-num><?= $seqText ?></span>
      </div>
    </article>
    <div class="label-card-actions">
      <button class="btn btn-sm" type="button" data-reset-seq>Reset ke 01</button>
      <button class="btn btn-sm" type="button" data-print-single>Cetak 1 label ini</button>
      <form class="label-delete-form" method="post" data-confirm="Hapus alat <?= e($alat['nama_alat']) ?>? Alat yang memiliki riwayat peminjaman tidak dapat dihapus.">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="hapus">
        <input type="hidden" name="id_alat" value="<?= (int)$alat['id_alat'] ?>">
        <button class="btn btn-sm btn-danger" type="submit">Hapus</button>
      </form>
    </div>
  </div>
<?php endforeach; ?>
</div>
<div class="empty-filter" id="empty-filter">Tidak ada alat yang cocok dengan pencarian. Coba kata kunci lain.</div>
<div id="print-area" aria-hidden="true"></div>
<script>
(() => {
  const csrfToken = <?= json_encode(csrf_token(), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const items = [...document.querySelectorAll('.label-item')];
  const search = document.getElementById('label-search');
  const count = document.getElementById('selection-count');
  const formatSeq = num => String(Math.min(99999, Math.max(1, Number(num) || 1))).padStart(2, '0');
  const syncPreviewSeq = item => {
    const input = item.querySelector('.label-seq-start');
    const num = Math.min(99999, Math.max(1, Number(input.value) || 1));
    item.querySelector('[data-seq-num]').textContent = formatSeq(num);
    const serial = String(num).padStart(4, '0');
    const unitCode = `${item.dataset.baseCode}-${serial}`;
    const image = item.querySelector('.barcode-label img');
    image.src = `barcode.php?id=${Number(item.dataset.id)}&seq=${num}`;
    image.alt = `Barcode ${unitCode}`;
    item.querySelector('.label-code').textContent = unitCode;
  };
  const saveCounters = async updates => {
    try {
      await fetch(window.location.pathname + window.location.search, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ _csrf: csrfToken, updates })
      });
    } catch (_) {}
  };
  const selected = () => items.filter(item => item.querySelector('.label-check').checked);
  const updateCount = () => {
    const chosen = selected();
    const total = chosen.length;
    const copies = chosen.reduce((sum, item) => sum + Math.min(100, Math.max(1, Number(item.querySelector('.label-quantity').value) || 1)), 0);
    count.textContent = `${total} dari ${items.length} alat dipilih · ${copies} label akan dicetak`;
    document.getElementById('selected-stat').textContent = total;
    document.getElementById('copies-stat').textContent = copies;
    document.getElementById('print-selected').disabled = total === 0;
  };
  search.addEventListener('input', () => {
    const term = search.value.trim().toLocaleLowerCase('id');
    items.forEach(item => { item.hidden = !item.dataset.search.includes(term); });
    document.getElementById('empty-filter').style.display = items.every(item => item.hidden) ? 'block' : 'none';
  });
  document.getElementById('select-all').addEventListener('click', () => {
    items.forEach(item => { if (!item.hidden) item.querySelector('.label-check').checked = true; });
    updateCount();
  });
  document.getElementById('select-none').addEventListener('click', () => {
    items.forEach(item => { item.querySelector('.label-check').checked = false; });
    updateCount();
  });
  document.getElementById('label-list').addEventListener('input', event => {
    const item = event.target.closest('.label-item');
    if (item && event.target.classList.contains('label-seq-start')) syncPreviewSeq(item);
    updateCount();
  });
  document.getElementById('label-list').addEventListener('change', event => {
    const item = event.target.closest('.label-item');
    if (item && event.target.classList.contains('label-seq-start')) syncPreviewSeq(item);
    updateCount();
  });
  const printCopies = async (printItems, useQuantities) => {
    const area = document.getElementById('print-area');
    area.replaceChildren();
    const updates = [];
    const nextMoves = [];
    printItems.forEach(item => {
      const startInput = item.querySelector('.label-seq-start');
      const startNum = Math.min(99999, Math.max(1, Number(startInput.value) || 1));
      const quantity = useQuantities ? Math.min(100, Math.max(1, Number(item.querySelector('.label-quantity').value) || 1)) : 1;
      for (let i = 0; i < quantity; i++) {
        const clone = item.querySelector('.barcode-label').cloneNode(true);
        const seq = Math.min(99999, startNum + i);
        const serial = String(seq).padStart(4, '0');
        clone.querySelector('[data-seq-num]').textContent = formatSeq(seq);
        clone.querySelector('.label-code').textContent = `${item.dataset.baseCode}-${serial}`;
        const image = clone.querySelector('img');
        image.src = `barcode.php?id=${Number(item.dataset.id)}&seq=${seq}`;
        image.alt = `Barcode ${item.dataset.baseCode}-${serial}`;
        area.append(clone);
      }
      const lastPrinted = Math.min(99999, startNum + quantity - 1);
      updates.push({ id_alat: Number(item.dataset.id), nomor_terakhir: lastPrinted });
      nextMoves.push({ item, startInput, nextNum: Math.min(99999, lastPrinted + 1) });
    });
    await Promise.all([...area.querySelectorAll('img')].map(image => image.decode().catch(() => undefined)));
    await saveCounters(updates);
    nextMoves.forEach(({ item, startInput, nextNum }) => {
      startInput.value = String(nextNum);
      syncPreviewSeq(item);
    });
    window.print();
  };
  document.getElementById('print-selected').addEventListener('click', () => printCopies(selected(), true));
  document.getElementById('label-list').addEventListener('click', event => {
    const resetButton = event.target.closest('[data-reset-seq]');
    if (resetButton) {
      const item = resetButton.closest('.label-item');
      item.querySelector('.label-seq-start').value = '1';
      syncPreviewSeq(item);
      saveCounters([{ id_alat: Number(item.dataset.id), nomor_terakhir: 0 }]);
      return;
    }
    const button = event.target.closest('[data-print-single]');
    if (button) printCopies([button.closest('.label-item')], false);
  });
  window.addEventListener('afterprint', () => document.getElementById('print-area').replaceChildren());
  updateCount();
})();
</script>
<?php render_footer();
