<?php
require __DIR__ . '/config.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$alat = q_one('SELECT barcode FROM alat WHERE id_alat = ?', [$id]);
if (!$alat) {
    http_response_code(404);
    exit('Barcode tidak ditemukan.');
}

// Code 39: pola sembilan elemen (bar/spasi), dengan tiga elemen lebar.
$patterns = [
    '0'=>'nnnwwnwnn','1'=>'wnnwnnnnw','2'=>'nnwwnnnnw','3'=>'wnwwnnnnn','4'=>'nnnwwnnnw',
    '5'=>'wnnwwnnnn','6'=>'nnwwwnnnn','7'=>'nnnwnnwnw','8'=>'wnnwnnwnn','9'=>'nnwwnnwnn',
    'A'=>'wnnnnwnnw','B'=>'nnwnnwnnw','C'=>'wnwnnwnnn','D'=>'nnnnwwnnw','E'=>'wnnnwwnnn',
    'F'=>'nnwnwwnnn','G'=>'nnnnnwwnw','H'=>'wnnnnwwnn','I'=>'nnwnnwwnn','J'=>'nnnnwwwnn',
    'K'=>'wnnnnnnww','L'=>'nnwnnnnww','M'=>'wnwnnnnwn','N'=>'nnnnwnnww','O'=>'wnnnwnnwn',
    'P'=>'nnwnwnnwn','Q'=>'nnnnnnwww','R'=>'wnnnnnwwn','S'=>'nnwnnnwwn','T'=>'nnnnwnwwn',
    'U'=>'wwnnnnnnw','V'=>'nwwnnnnnw','W'=>'wwwnnnnnn','X'=>'nwnnwnnnw','Y'=>'wwnnwnnnn',
    'Z'=>'nwwnwnnnn','-'=>'nwnnnnwnw','.'=>'wwnnnnwnn',' '=>'nwwnnnwnn','$'=>'nwnwnwnnn',
    '/'=>'nwnwnnnwn','+'=>'nwnnnwnwn','%'=>'nnnwnwnwn','*'=>'nwnnwnwnn',
];
$value = strtoupper((string)$alat['barcode']);
if ($value === '' || strspn($value, '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ-. $/+%') !== strlen($value)) {
    http_response_code(422);
    exit('Isi barcode harus memakai karakter Code 39 (huruf, angka, spasi, - . $ / + %).');
}
$encoded = '*' . $value . '*';
$module = 2;
$quiet = 10 * $module;
$width = $quiet * 2;
foreach (str_split($encoded) as $char) {
    foreach (str_split($patterns[$char]) as $size) $width += ($size === 'w' ? 3 : 1) * $module;
    $width += $module;
}
$height = 72;
$x = $quiet;
$bars = '';
foreach (str_split($encoded) as $char) {
    foreach (str_split($patterns[$char]) as $i => $size) {
        $w = ($size === 'w' ? 3 : 1) * $module;
        if ($i % 2 === 0) $bars .= '<rect x="' . $x . '" y="0" width="' . $w . '" height="52"/>';
        $x += $w;
    }
    $x += $module;
}
header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: private, max-age=300');
echo '<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . '" height="' . $height . '" viewBox="0 0 ' . $width . ' ' . $height . '" role="img" aria-label="Barcode ' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"><rect width="100%" height="100%" fill="white"/><g fill="black">' . $bars . '</g><text x="50%" y="68" text-anchor="middle" font-family="monospace" font-size="12">' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</text></svg>';
