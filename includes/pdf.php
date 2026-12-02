<?php
declare(strict_types=1);

function pdf_ascii(string $value): string
{
    if (function_exists('iconv')) {
        $converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if ($converted !== false) {
            return $converted;
        }
    }
    return preg_replace('/[^\x20-\x7E]/', '?', $value) ?? '';
}

function pdf_escape(string $value): string
{
    return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], pdf_ascii($value));
}

function pdf_report_text(array $rows, string $status, ?string $dari, ?string $sampai, string $query, int $totalUnit, float $totalDenda): string
{
    $prepared = [];
    foreach ($rows as $row) {
        $prepared[] = [
            '#' . $row['id_peminjaman'], $row['peminjam'], $row['nama_alat'], $row['nama_kategori'],
            (string)$row['jumlah'], $row['tgl_pinjam'], $row['tgl_kembali_rencana'],
            $row['tgl_kembali'] ?: '-', number_format((float)$row['denda'], 0, ',', '.'), ucfirst($row['status']),
        ];
    }

    $chunks = array_chunk($prepared, 34);
    if (!$chunks) {
        $chunks = [[]];
    }
    $pages = [];
    $pageCount = count($chunks);
    $x = [24, 58, 150, 267, 345, 379, 444, 509, 573, 642];
    $maxChars = [5, 17, 22, 15, 5, 10, 10, 10, 11, 12];
    $headings = ['No', 'Peminjam', 'Alat', 'Kategori', 'Jml', 'Pinjam', 'Rencana', 'Kembali', 'Denda (Rp)', 'Status'];

    foreach ($chunks as $pageIndex => $pageRows) {
        $commands = ['BT', '/F1 16 Tf', '24 565 Td', '(' . pdf_escape('LAPORAN PEMINJAMAN ALAT') . ') Tj', 'ET'];
        $commands[] = 'BT /F1 8 Tf 24 548 Td (' . pdf_escape('Dicetak: ' . date('d/m/Y H:i')) . ') Tj ET';
        $filterParts = [];
        if ($status !== '') { $filterParts[] = 'Status: ' . ucfirst($status); }
        if ($dari) { $filterParts[] = 'Pinjam dari: ' . $dari; }
        if ($sampai) { $filterParts[] = 'Sampai: ' . $sampai; }
        if ($query !== '') { $filterParts[] = 'Cari: ' . $query; }
        $filterText = $filterParts ? implode(' | ', $filterParts) : 'Filter: Semua data';
        $commands[] = 'BT /F1 8 Tf 24 534 Td (' . pdf_escape($filterText) . ') Tj ET';
        $commands[] = 'BT /F1 9 Tf 24 518 Td (' . pdf_escape('Transaksi: ' . count($rows) . '     Total unit: ' . $totalUnit . '     Total denda: Rp ' . number_format($totalDenda, 0, ',', '.')) . ') Tj ET';
        $commands[] = '0.75 w 24 505 m 818 505 l S';

        foreach ($headings as $i => $heading) {
            $commands[] = 'BT /F1 7.5 Tf ' . $x[$i] . ' 492 Td (' . pdf_escape($heading) . ') Tj ET';
        }
        $commands[] = '0.5 w 24 486 m 818 486 l S';

        foreach ($pageRows as $rowIndex => $row) {
            $y = 473 - ($rowIndex * 12);
            foreach ($row as $i => $value) {
                $value = pdf_ascii((string)$value);
                $limit = $maxChars[$i];
                if (strlen($value) > $limit) {
                    $value = substr($value, 0, max(1, $limit - 3)) . '...';
                }
                $commands[] = 'BT /F1 7 Tf ' . $x[$i] . ' ' . $y . ' Td (' . pdf_escape($value) . ') Tj ET';
            }
            $commands[] = '0.25 w 24 ' . ($y - 4) . ' m 818 ' . ($y - 4) . ' l S';
        }
        $commands[] = 'BT /F1 8 Tf 760 18 Td (' . ($pageIndex + 1) . ' / ' . $pageCount . ') Tj ET';
        $pages[] = implode("\n", $commands);
    }

    $objects = [
        1 => '<< /Type /Catalog /Pages 2 0 R >>',
        3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
    ];
    $pageRefs = [];
    foreach ($pages as $index => $content) {
        $pageId = 4 + ($index * 2);
        $streamId = $pageId + 1;
        $pageRefs[] = $pageId . ' 0 R';
        $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 3 0 R >> >> /Contents ' . $streamId . ' 0 R >>';
        $objects[$streamId] = '<< /Length ' . strlen($content) . ">>\nstream\n" . $content . "\nendstream";
    }
    $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $pageRefs) . '] /Count ' . count($pageRefs) . ' >>';
    ksort($objects);

    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [0];
    foreach ($objects as $id => $object) {
        $offsets[$id] = strlen($pdf);
        $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n";
    }
    $xrefOffset = strlen($pdf);
    $maxId = max(array_keys($objects));
    $pdf .= "xref\n0 " . ($maxId + 1) . "\n0000000000 65535 f \n";
    for ($id = 1; $id <= $maxId; $id++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$id] ?? 0);
    }
    $pdf .= 'trailer' . "\n<< /Size " . ($maxId + 1) . " /Root 1 0 R >>\nstartxref\n" . $xrefOffset . "\n%%EOF";
    return $pdf;
}
