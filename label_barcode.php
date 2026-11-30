<?php
require __DIR__ . '/config.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$sql = 'SELECT a.id_alat, a.kode_alat, a.barcode, a.nama_alat, k.nama_kategori FROM alat a JOIN kategori k ON k.id_kategori = a.id_kategori';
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
  .label-options { display: flex; justify-content: space-between; align-items: center; gap: .6rem; margin-bottom: .7rem; color: var(--muted); font-size: .83rem; }
  .label-options label { display: inline-flex; align-items: center; gap: .4rem; }
  .label-options input[type=checkbox] { width: 1rem; height: 1rem; accent-color: #1b3556; }
  .label-options input[type=number] { width: 4.25rem; margin: 0; padding: .32rem .4rem; border: 1px solid #b4c0cb; border-radius: 4px; font: inherit; }
  .barcode-label { position: relative; width: 10cm; max-width: 100%; min-height: 5cm; margin: 0 auto; padding: .55cm; border: 1px dashed #aab5bf; border-radius: 5px; background: linear-gradient(145deg, #fff, #f8fafc); display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; color: #111; }
  .barcode-label::before, .barcode-label::after { content: ''; position: absolute; width: .28cm; height: .28cm; border: 1px solid #b9c4ce; }
  .barcode-label::before { top: .18cm; left: .18cm; border-right: 0; border-bottom: 0; }
  .barcode-label::after { right: .18cm; bottom: .18cm; border-left: 0; border-top: 0; }
  .barcode-label .label-name { max-width: 100%; overflow-wrap: anywhere; font-size: 15pt; font-weight: 700; }
  .barcode-label .label-category { margin-top: .08cm; padding: .06cm .25cm; border-radius: 99px; background: #edf2f7; font-size: 9pt; }
  .barcode-label img { display: block; width: 8.5cm; max-width: 100%; height: auto; max-height: 2.5cm; margin: .2cm auto .05cm; }
  .barcode-label .label-code { font: 11pt monospace; letter-spacing: .12em; }
  .label-card-actions { display: flex; justify-content: flex-end; margin-top: .6rem; }
  .empty-filter { display: none; padding: 2rem; border: 1px dashed var(--line); border-radius: 8px; color: var(--muted); text-align: center; background: var(--surface); }
  #print-area { display: none; }
  @media (max-width: 700px) {
    .label-hero { align-items: flex-start; flex-direction: column; padding: 1.2rem; }
    .label-stats { width: 100%; }
    .label-stat { flex: 1; min-width: 0; }
    .label-toolbar > button, .label-toolbar > a { flex: 1 1 auto; }
  }
  @page { size: 10cm 5cm; margin: 0; }
  @media print {
    .app { display: block; min-height: 0; }
    .main { width: 100%; }
    .label-hero, .label-toolbar, .label-list { display: none !important; }
    #print-area { display: block; }
    #print-area .barcode-label { width: 10cm; height: 5cm; max-width: none; margin: 0; padding: .55cm; border: 0; border-radius: 0; background: #fff; page-break-after: always; break-after: page; }
    #print-area .barcode-label:last-child { page-break-after: auto; break-after: auto; }
    #print-area .barcode-label::before, #print-area .barcode-label::after { display: none; }
    #print-area .barcode-label .label-category { background: transparent; }
  }
</style>
<section class="label-hero">
  <div class="label-hero-copy">
    <p class="label-kicker">Inventaris · Label aset</p>
    <h2>Siapkan label untuk setiap alat</h2>
    <p>Cari alat, tentukan jumlah salinan, lalu cetak sesuai kebutuhan.</p>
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
<?php foreach ($alatList as $alat): ?>
  <div class="label-item" data-search="<?= e(strtolower($alat['nama_alat'] . ' ' . $alat['kode_alat'] . ' ' . $alat['barcode'])) ?>">
    <div class="label-options">
      <label><input class="label-check" type="checkbox" checked> Sertakan label</label>
      <label>Salinan <input class="label-quantity" type="number" min="1" max="100" value="1" aria-label="Jumlah salinan <?= e($alat['nama_alat']) ?>"></label>
    </div>
    <article class="barcode-label">
      <div class="label-name"><?= e($alat['nama_alat']) ?></div>
      <div class="label-category"><?= e($alat['nama_kategori']) ?></div>
      <img src="barcode.php?id=<?= (int)$alat['id_alat'] ?>" alt="Barcode <?= e($alat['barcode']) ?>">
      <div class="label-code"><?= e($alat['kode_alat']) ?></div>
    </article>
    <div class="label-card-actions"><button class="btn btn-sm" type="button" data-print-single>Cetak 1 label ini</button></div>
  </div>
<?php endforeach; ?>
</div>
<div class="empty-filter" id="empty-filter">Tidak ada alat yang cocok dengan pencarian. Coba kata kunci lain.</div>
<div id="print-area" aria-hidden="true"></div>
<script>
(() => {
  const items = [...document.querySelectorAll('.label-item')];
  const search = document.getElementById('label-search');
  const count = document.getElementById('selection-count');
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
  document.getElementById('label-list').addEventListener('input', updateCount);
  document.getElementById('label-list').addEventListener('change', updateCount);
  const printCopies = async (printItems, useQuantities) => {
    const area = document.getElementById('print-area');
    area.replaceChildren();
    printItems.forEach(item => {
      const quantity = useQuantities ? Math.min(100, Math.max(1, Number(item.querySelector('.label-quantity').value) || 1)) : 1;
      for (let i = 0; i < quantity; i++) area.append(item.querySelector('.barcode-label').cloneNode(true));
    });
    await Promise.all([...area.querySelectorAll('img')].map(image => image.decode().catch(() => undefined)));
    window.print();
  };
  document.getElementById('print-selected').addEventListener('click', () => printCopies(selected(), true));
  document.getElementById('label-list').addEventListener('click', event => {
    const button = event.target.closest('[data-print-single]');
    if (button) printCopies([button.closest('.label-item')], false);
  });
  window.addEventListener('afterprint', () => document.getElementById('print-area').replaceChildren());
  updateCount();
})();
</script>
<?php render_footer();
