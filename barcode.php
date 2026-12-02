<?php
require __DIR__ . '/config.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$alat = q_one('SELECT barcode FROM alat WHERE id_alat = ?', [$id]);
if (!$alat) {
    http_response_code(404);
    exit('Barcode tidak ditemukan.');
}

// Code 128 (auto Code Set B / Code Set C untuk kepadatan optimal dan hasil cetak tajam).
$patterns = [
    '212222','222122','222221','121223','121322','131222','122213','122312','132212','221213',
    '221312','231212','112232','122132','122231','113222','123122','123221','223211','221132',
    '221231','213212','223112','312131','311222','321122','321221','312212','322112','322211',
    '212123','212321','232121','111323','131123','131321','112313','132113','132311','211313',
    '231113','231311','112133','112331','132131','113123','113321','133121','313121','211331',
    '231131','213113','213311','213131','311123','311321','331121','312113','312311','332111',
    '314111','221411','431111','111224','111422','121124','121421','141122','141221','112214',
    '112412','122114','122411','142112','142211','241211','221114','413111','241112','134111',
    '111242','121142','121241','114212','124112','124211','411212','421112','421211','212141',
    '214121','412121','111143','111341','131141','114113','114311','411113','411311','113141',
    '114131','311141','411131','211412','211214','211232','2331112',
];

$value = (string)$alat['barcode'];
$seqValue = $_GET['seq'] ?? null;
if ($seqValue !== null) {
    $seq = is_scalar($seqValue) ? filter_var($seqValue, FILTER_VALIDATE_INT) : false;
    if ($seq === false || $seq < 1 || $seq > 99999) {
        http_response_code(400);
        exit('Nomor barcode unit tidak valid.');
    }
    $value .= '-' . str_pad((string)$seq, 4, '0', STR_PAD_LEFT);
}
if ($value === '' || !preg_match('/^[\x20-\x7E]+$/', $value)) {
    http_response_code(422);
    exit('Isi barcode harus memakai karakter ASCII cetak standar.');
}

$codes = [];
$len = strlen($value);
$i = 0;
$useC = (bool)preg_match('/^(?:\d{4,}|\d{2})$/', $value);
$codes[] = $useC ? 105 : 104; // Start C / Start B

while ($i < $len) {
    if ($useC) {
        if ($i + 1 < $len && ctype_digit($value[$i]) && ctype_digit($value[$i + 1])) {
            $codes[] = (int)substr($value, $i, 2);
            $i += 2;
            continue;
        }
        $codes[] = 100; // Switch to Code B
        $useC = false;
    }

    $rest = substr($value, $i);
    if (preg_match('/^\d{6,}/', $rest) || preg_match('/^\d{4,}$/', $rest)) {
        $codes[] = 99; // Switch to Code C
        $useC = true;
        continue;
    }

    $codes[] = ord($value[$i]) - 32;
    $i++;
}

$checksum = $codes[0];
for ($pos = 1, $n = count($codes); $pos < $n; $pos++) {
    $checksum += $pos * $codes[$pos];
}
$codes[] = $checksum % 103;
$codes[] = 106; // Stop

$module = 3;
$quiet = 10 * $module;
$width = $quiet * 2;
foreach ($codes as $code) {
    foreach (str_split($patterns[$code]) as $units) {
        $width += (int)$units * $module;
    }
}

$height = 112;
$barHeight = 100;
$barY = 6;
$x = $quiet;
$bars = '';
foreach ($codes as $code) {
    foreach (str_split($patterns[$code]) as $idx => $units) {
        $w = (int)$units * $module;
        if ($idx % 2 === 0) {
            $bars .= '<rect x="' . $x . '" y="' . $barY . '" width="' . $w . '" height="' . $barHeight . '"/>';
        }
        $x += $w;
    }
}

header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: private, max-age=300');
echo '<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . '" height="' . $height . '" viewBox="0 0 ' . $width . ' ' . $height . '" shape-rendering="crispEdges" role="img" aria-label="Barcode ' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"><rect width="100%" height="100%" fill="#ffffff"/><g fill="#000000">' . $bars . '</g></svg>';
