<?php
require __DIR__ . '/config.php';
$user = require_role('admin', 'petugas');
require_once __DIR__ . '/includes/pdf.php';
$statusList = ['menunggu', 'disetujui', 'ditolak', 'dikembalikan'];

$status = in_array($_GET['status'] ?? '', $statusList, true) ? $_GET['status'] : '';
$dari   = parse_date($_GET['dari'] ?? null);
$sampai = parse_date($_GET['sampai'] ?? null);
$q      = trim((string)($_GET['q'] ?? ''));

$where = [];
$params = [];
if ($status !== '') { $where[] = 'status = ?'; $params[] = $status; }
if ($dari)   { $where[] = 'tgl_pinjam >= ?'; $params[] = $dari; }
if ($sampai) { $where[] = 'tgl_pinjam <= ?'; $params[] = $sampai; }
if ($q !== '') {
    $where[] = '(peminjam LIKE ? OR nama_alat LIKE ? OR nama_kategori LIKE ?)';
    $like = '%' . like_escape($q) . '%';
    array_push($params, $like, $like, $like);
}
$rows = q_all(
    'SELECT * FROM v_laporan_peminjaman' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id_peminjaman DESC',
    $params
);

/* ---------- Ekspor CSV ---------- */
if (($_GET['export'] ?? '') === 'csv') {
    $safe = static function ($v): string {
        $v = (string)$v;
        return ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) ? "'" . $v : $v;
    };
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-peminjaman-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['No', 'Peminjam', 'Alat', 'Kategori', 'Jumlah', 'Tgl pinjam', 'Rencana kembali', 'Tgl kembali', 'Denda', 'Status']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['id_peminjaman'], $safe($r['peminjam']), $safe($r['nama_alat']), $safe($r['nama_kategori']),
            $r['jumlah'], $r['tgl_pinjam'], $r['tgl_kembali_rencana'], $r['tgl_kembali'] ?? '', $r['denda'], $r['status'],
        ]);
    }
    fclose($out);
    exit;
}

if (($_GET['export'] ?? '') === 'pdf') {
    $pdf = pdf_report_text($rows, $status, $dari, $sampai, $q, (int)array_sum(array_map(static fn($r) => (int)$r['jumlah'], $rows)), (float)array_sum(array_map(static fn($r) => (float)$r['denda'], $rows)));
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="laporan-peminjaman-' . date('Ymd') . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: no-store, private');
    echo $pdf;
    exit;
}

$totalUnit  = array_sum(array_map(static fn($r) => (int)$r['jumlah'], $rows));
$totalDenda = array_sum(array_map(static fn($r) => (float)$r['denda'], $rows));
$csvUrl = 'laporan.php?' . http_build_query(array_filter(
    ['status' => $status, 'dari' => $dari, 'sampai' => $sampai, 'q' => $q, 'export' => 'csv'],
    static fn($v) => $v !== '' && $v !== null
));
$pdfUrl = 'laporan.php?' . http_build_query(array_filter(
    ['status' => $status, 'dari' => $dari, 'sampai' => $sampai, 'q' => $q, 'export' => 'pdf'],
    static fn($v) => $v !== '' && $v !== null
));

render_header('Laporan peminjaman', 'laporan');
?>
<div class="panel no-print">
  <div class="panel-head">
    <form class="filters" method="get">
      <label>Status
        <select name="status">
          <option value="">Semua</option>
          <?php foreach ($statusList as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>Pinjam dari <input type="date" name="dari" value="<?= e($dari) ?>"></label>
      <label>Sampai <input type="date" name="sampai" value="<?= e($sampai) ?>"></label>
      <label>Cari <input type="text" name="q" value="<?= e($q) ?>" placeholder="Peminjam, alat, kategori"></label>
      <button class="btn" type="submit">Terapkan</button>
      <?php if ($status !== '' || $dari || $sampai || $q !== ''): ?><a class="btn" href="laporan.php">Reset</a><?php endif; ?>
    </form>
    <div class="form-actions" style="margin:0">
      <a class="btn" href="<?= e($csvUrl) ?>">Unduh CSV</a>
      <a class="btn" href="<?= e($pdfUrl) ?>">Unduh PDF</a>
      <button class="btn btn-primary" type="button" onclick="window.print()">Cetak</button>
    </div>
  </div>
</div>

<div class="readout">
  <div><div class="v"><?= count($rows) ?></div><div class="l">Transaksi</div></div>
  <div><div class="v"><?= $totalUnit ?></div><div class="l">Total unit</div></div>
  <div><div class="v" style="font-size:1.5rem;padding-top:.45rem"><?= rupiah($totalDenda) ?></div><div class="l">Total denda</div></div>
</div>

<div class="panel">
  <?php if (!$rows): ?>
    <div class="empty"><h2>Tidak ada data</h2><p>Ubah filter untuk melihat transaksi lain.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>No</th><th>Peminjam</th><th>Alat</th><th>Kategori</th><th class="num">Jumlah</th><th>Pinjam</th><th>Rencana kembali</th><th>Kembali</th><th class="num">Denda</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td>#<?= (int)$r['id_peminjaman'] ?></td><td><?= e($r['peminjam']) ?></td><td><?= e($r['nama_alat']) ?></td><td><?= e($r['nama_kategori']) ?></td>
        <td class="num"><?= (int)$r['jumlah'] ?></td><td><?= tgl($r['tgl_pinjam']) ?></td><td><?= tgl($r['tgl_kembali_rencana']) ?></td>
        <td><?= tgl($r['tgl_kembali']) ?></td><td class="num"><?= (float)$r['denda'] > 0 ? rupiah($r['denda']) : '—' ?></td><td><?= badge($r['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php render_footer();
