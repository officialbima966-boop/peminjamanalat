<?php
require __DIR__ . '/config.php';
$user  = require_login();
$staff = is_staff($user);
if (!$staff) {
    redirect('peminjaman.php');
}
$idValue = $_GET['id'] ?? '';
$idPeminjaman = is_scalar($idValue) ? filter_var($idValue, FILTER_VALIDATE_INT) : false;
$autoCetak = ($_GET['cetak'] ?? '') === '1';
$backStatus = in_array($_GET['status'] ?? '', ['menunggu', 'disetujui', 'ditolak', 'dikembalikan'], true)
    ? '?status=' . $_GET['status']
    : '';

$sql = 'SELECT p.id_peminjaman, p.jumlah, p.tgl_pengajuan, p.tgl_pinjam, p.tgl_kembali_rencana, p.status,
               p.catatan, a.kode_alat, a.nama_alat, u.nama_lengkap, u.no_telp AS telp_peminjam,
               pt.nama_lengkap AS nama_petugas, pg.tgl_kembali AS tgl_dikembalikan, pg.denda AS denda_final
        FROM peminjaman p
        JOIN alat a ON a.id_alat = p.id_alat
        JOIN users u ON u.id_user = p.id_user
        LEFT JOIN users pt ON pt.id_user = p.id_petugas
        LEFT JOIN pengembalian pg ON pg.id_peminjaman = p.id_peminjaman
        WHERE p.id_peminjaman = ?';
$struk = $idPeminjaman && $idPeminjaman > 0
    ? q_one($sql, [$idPeminjaman])
    : null;

if (!$struk) {
    http_response_code(404);
}

$subJudulMap = [
    'menunggu'     => 'BUKTI PENGAJUAN',
    'disetujui'    => 'STRUK PEMINJAMAN',
    'ditolak'      => 'PENGAJUAN DITOLAK',
    'dikembalikan' => 'STRUK PENGEMBALIAN',
];
$subJudul = $struk ? ($subJudulMap[$struk['status']] ?? 'STRUK PEMINJAMAN') : '';

render_header('Struk peminjaman', 'peminjaman');
?>
<style>
  .thermal-wrap { display: flex; flex-direction: column; align-items: center; }
  .thermal-wrap .receipt-actions { width: min(100%, 21rem); }
  .thermal-receipt {
    width: min(100%, 21rem);
    margin: 0 auto;
    padding: 1.3rem 1.15rem;
    border: 1px solid #d7dee6;
    background: #fff;
    color: #111;
    font: 12.5px/1.45 "Cascadia Mono", Consolas, "Courier New", var(--font-mono), monospace;
    box-shadow: 0 12px 30px rgba(20, 45, 72, .08);
  }
  .thermal-head { text-align: center; }
  .thermal-title { font-size: 13.5px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
  .thermal-subtitle {
    display: inline-block;
    margin-top: .35rem;
    padding: .18rem .55rem;
    border: 1.5px solid #111;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: .04em;
  }
  .thermal-rule { border: 0; border-top: 1px dashed #222; margin: .7rem 0; }
  .thermal-meta { display: grid; gap: .18rem; }
  .thermal-meta-row { display: grid; grid-template-columns: 5.4rem .6rem minmax(0, 1fr); align-items: start; }
  .thermal-meta-row span:last-child { overflow-wrap: anywhere; font-weight: 600; }
  .thermal-item-title { font-weight: 700; overflow-wrap: anywhere; }
  .thermal-line { display: flex; justify-content: space-between; align-items: baseline; gap: .6rem; margin-top: .18rem; }
  .thermal-line > span:first-child { min-width: 0; overflow-wrap: anywhere; }
  .thermal-line > strong { white-space: nowrap; }
  .thermal-note { font-size: 11.5px; overflow-wrap: anywhere; }
  .thermal-note strong { display: block; margin-bottom: .15rem; }
  .thermal-foot { text-align: center; font-size: 11.5px; line-height: 1.5; }
  .thermal-foot p { margin: 0; }

  @page { size: 64mm 125mm; margin: 2mm; }
  @media print {
    html, body { margin: 0; padding: 0; background: #fff; }
    .app, .main, .content, .thermal-wrap { display: block; width: 100%; max-width: none; min-height: 0; height: auto; margin: 0; padding: 0; }
    .thermal-receipt {
      width: 100%;
      max-width: 60mm;
      margin: 0 auto;
      padding: 2mm 1.5mm;
      border: 0;
      box-shadow: none;
      color: #000;
      font-size: 10.5px;
      line-height: 1.38;
    }
    .thermal-title { font-size: 11.5px; }
    .thermal-subtitle { font-size: 10px; border-color: #000; padding: .8mm 2mm; }
    .thermal-rule { border-top-color: #000; margin: 2mm 0; }
    .thermal-meta-row { grid-template-columns: 17mm 2.5mm minmax(0, 1fr); }
    .thermal-note, .thermal-foot { font-size: 9.5px; }
  }
</style>
<?php if (!$struk): ?>
  <div class="empty">
    <h2>Struk tidak ditemukan</h2>
    <p>Struk tidak tersedia atau Anda tidak memiliki akses ke peminjaman ini.</p>
    <a class="btn btn-primary" href="peminjaman.php<?= e($backStatus) ?>">Kembali ke peminjaman</a>
  </div>
<?php else: ?>
  <div class="thermal-wrap">
    <div class="receipt-actions no-print">
      <a class="btn" href="peminjaman.php<?= e($backStatus) ?>">Kembali ke peminjaman</a>
      <button class="btn btn-primary" type="button" onclick="window.print()">Cetak struk</button>
    </div>
    <article class="thermal-receipt">
      <header class="thermal-head">
        <div class="thermal-title"><?= e(APP_NAME) ?></div>
        <div class="thermal-subtitle"><?= e($subJudul) ?> #<?= (int)$struk['id_peminjaman'] ?></div>
      </header>

      <hr class="thermal-rule">

      <div class="thermal-meta">
        <div class="thermal-meta-row"><span>Peminjam</span><span>:</span><span><?= e($struk['nama_lengkap']) ?></span></div>
        <?php if (!empty($struk['telp_peminjam'])): ?>
          <div class="thermal-meta-row"><span>No Telp</span><span>:</span><span><?= e($struk['telp_peminjam']) ?></span></div>
        <?php endif; ?>
        <div class="thermal-meta-row"><span>Status</span><span>:</span><span><?= e(strtoupper($struk['status'])) ?></span></div>
        <div class="thermal-meta-row"><span>Waktu</span><span>:</span><span><?= e(tgl($struk['tgl_pengajuan'], true)) ?></span></div>
        <?php if (!empty($struk['nama_petugas'])): ?>
          <div class="thermal-meta-row"><span>Petugas</span><span>:</span><span><?= e($struk['nama_petugas']) ?></span></div>
        <?php endif; ?>
      </div>

      <hr class="thermal-rule">

      <div>
        <div class="thermal-item-title">1. <?= e($struk['nama_alat']) ?></div>
        <div class="thermal-line">
          <span>&nbsp;&nbsp;&nbsp;<?= e($struk['kode_alat']) ?></span>
          <strong><?= (int)$struk['jumlah'] ?> unit</strong>
        </div>
      </div>

      <hr class="thermal-rule">

      <div>
        <div class="thermal-line"><span>Total Unit</span><strong><?= (int)$struk['jumlah'] ?></strong></div>
        <div class="thermal-line"><span>Tgl Pinjam</span><strong><?= e(tgl($struk['tgl_pinjam'])) ?></strong></div>
        <div class="thermal-line"><span>Rencana Kembali</span><strong><?= e(tgl($struk['tgl_kembali_rencana'])) ?></strong></div>
        <?php if (!empty($struk['tgl_dikembalikan'])): ?>
          <div class="thermal-line"><span>Tgl Kembali</span><strong><?= e(tgl($struk['tgl_dikembalikan'])) ?></strong></div>
        <?php endif; ?>
        <?php if ((float)($struk['denda_final'] ?? 0) > 0): ?>
          <div class="thermal-line"><span>Denda</span><strong><?= e(rupiah($struk['denda_final'])) ?></strong></div>
        <?php endif; ?>
      </div>

      <?php if (!empty($struk['catatan'])): ?>
        <hr class="thermal-rule">
        <div class="thermal-note">
          <strong>Catatan Petugas:</strong>
          <span><?= e($struk['catatan']) ?></span>
        </div>
      <?php endif; ?>

      <hr class="thermal-rule">

      <footer class="thermal-foot">
        <?php if ($struk['status'] === 'menunggu'): ?>
          <p>Bukti Pengajuan Peminjaman</p>
          <p>Menunggu Persetujuan Petugas</p>
          <p>Alat Belum Diserahkan</p>
        <?php elseif ($struk['status'] === 'disetujui'): ?>
          <p>Peminjaman Telah Disetujui</p>
          <p>Simpan Struk Ini Sebagai Bukti</p>
          <p>Saat Pengembalian Alat</p>
        <?php elseif ($struk['status'] === 'ditolak'): ?>
          <p>Pengajuan Peminjaman Ditolak</p>
          <p>Silakan Hubungi Petugas</p>
        <?php else: ?>
          <p>Alat Telah Dikembalikan</p>
          <p>Terima Kasih Telah Menggunakan</p>
          <p>Layanan Peminjaman Alat</p>
        <?php endif; ?>
      </footer>
    </article>
  </div>
  <?php if ($autoCetak): ?>
    <script>window.addEventListener('load', () => window.print());</script>
  <?php endif; ?>
<?php endif; ?>
<?php render_footer();
