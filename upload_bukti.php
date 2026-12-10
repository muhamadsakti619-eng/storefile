<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'security_lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Metode harus POST']);
    exit;
}

$clientIp = gss_get_client_ip();
$rl       = gss_check_rate_limit('upload', $clientIp, 6, 600, true);
if (!$rl['allowed']) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Terlalu banyak percobaan upload. Silakan tunggu ' . $rl['retry_after'] . ' detik.',
    ]);
    exit;
}

$folder = __DIR__ . DIRECTORY_SEPARATOR . 'bukti tf';
if (!is_dir($folder)) {
    if (!@mkdir($folder, 0755, true)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Gagal membuat folder bukti tf']);
        exit;
    }
}

function lookup_ip_geo(string $ip): array
{
    if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return [];
    }
    $url = 'https://ipwho.is/' . rawurlencode($ip);
    $raw = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 3,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $res = @curl_exec($ch);
        if (is_string($res)) {
            $raw = $res;
        }
        curl_close($ch);
    } elseif (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create(['http' => ['timeout' => 3]]);
        $res = @file_get_contents($url, false, $ctx);
        if (is_string($res)) {
            $raw = $res;
        }
    }
    if ($raw === '') {
        return [];
    }
    $j = json_decode($raw, true);
    if (!is_array($j) || empty($j['success'])) {
        return [];
    }
    return [
        'city'    => (string)($j['city'] ?? ''),
        'region'  => (string)($j['region'] ?? ''),
        'country' => (string)($j['country'] ?? ''),
        'isp'     => (string)($j['connection']['isp'] ?? ''),
        'lat'     => $j['latitude'] ?? null,
        'lng'     => $j['longitude'] ?? null,
    ];
}

$catalog  = gss_product_catalog();
$refRaw   = trim((string)($_POST['ref'] ?? ''));
$produk   = trim((string)($_POST['produk'] ?? ''));
$kodeUnik = (int)($_POST['kode_unik'] ?? 0);
$waRaw    = trim((string)($_POST['wa'] ?? ''));
$metode   = trim((string)($_POST['metode'] ?? 'QRIS Otomatis'));
$catatan  = trim((string)($_POST['catatan'] ?? ''));
$cloudUrl = gss_sanitize_cloud_url((string)($_POST['cloud_url'] ?? ''));

if ($produk === '' || !isset($catalog[$produk])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Produk tidak valid atau tidak terdaftar di katalog resmi.']);
    exit;
}

// Ambil kategori & harga dasar resmi langsung dari katalog server (anti manipulasi harga)
$kategori   = $catalog[$produk]['kategori'];
$hargaDasar = $catalog[$produk]['harga'];
if ($kodeUnik < 0 || $kodeUnik > 100) {
    $kodeUnik = 0;
}
$totalBayar = $hargaDasar + $kodeUnik;

$refSafe = preg_replace('/[^A-Za-z0-9_-]/', '', $refRaw);
if ($refSafe === '' || strlen($refSafe) > 40) {
    $refSafe = 'GSS-' . strtoupper(base_convert((string)time(), 10, 36)) . random_int(100, 999);
}

$waDigits = preg_replace('/[^0-9]/', '', $waRaw);
if (strlen($waDigits) < 8 || strlen($waDigits) > 16) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Nomor WhatsApp tidak valid (minimal 8 digit).']);
    exit;
}
if (strpos($waDigits, '0') === 0) {
    $waNorm = '62' . substr($waDigits, 1);
} elseif (strpos($waDigits, '8') === 0) {
    $waNorm = '62' . $waDigits;
} else {
    $waNorm = $waDigits;
}

$rawDev = (string)($_POST['device_info'] ?? '{}');
$deviceJson = (strlen($rawDev) <= 4096) ? json_decode($rawDev, true) : [];
if (!is_array($deviceJson)) {
    $deviceJson = [];
}
$deviceJson['user_agent'] = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 260);

if (!isset($_FILES['bukti']) || $_FILES['bukti']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'File foto bukti transfer wajib diupload.']);
    exit;
}

$file = $_FILES['bukti'];
if ((int)$file['size'] <= 0 || (int)$file['size'] > 8 * 1024 * 1024) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Ukuran file maksimal 8 MB.']);
    exit;
}

if (!is_uploaded_file($file['tmp_name'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Upload file tidak valid.']);
    exit;
}

// Validasi gambar nyata sebelum disimpan ke folder bukti tf
$ext = gss_validate_image_file($file['tmp_name']);
if ($ext === null) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Format file harus gambar asli (JPG, PNG, WEBP, atau GIF).']);
    exit;
}

$timestamp = date('Ymd-His');
$filename  = sprintf('TF_%s_%s_%s.%s', $timestamp, $waNorm, $refSafe, $ext);
$destPath  = $folder . DIRECTORY_SEPARATOR . $filename;

if (!@move_uploaded_file($file['tmp_name'], $destPath)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal menyimpan file ke folder bukti tf.']);
    exit;
}

// Fallback Watermark Server-side (logo.jpg tengah 50% opacity)
$alreadyWatermarked = (($_POST['watermarked'] ?? '0') === '1');
$logoPath           = __DIR__ . DIRECTORY_SEPARATOR . 'logo.jpg';
if (!$alreadyWatermarked && extension_loaded('gd') && is_file($logoPath)) {
    try {
        $srcImg = null;
        if ($ext === 'jpg') {
            $srcImg = @imagecreatefromjpeg($destPath);
        } elseif ($ext === 'png') {
            $srcImg = @imagecreatefrompng($destPath);
        } elseif ($ext === 'webp' && function_exists('imagecreatefromwebp')) {
            $srcImg = @imagecreatefromwebp($destPath);
        } elseif ($ext === 'gif') {
            $srcImg = @imagecreatefromgif($destPath);
        }

        $wmImg = @imagecreatefromjpeg($logoPath);
        if ($srcImg && $wmImg) {
            $sw = imagesx($srcImg);
            $sh = imagesy($srcImg);
            $lw = imagesx($wmImg);
            $lh = imagesy($wmImg);

            $targetW = (int)round(min($sw, $sh) * 0.48);
            if ($targetW < 60) {
                $targetW = (int)round($sw * 0.5);
            }
            $targetH = (int)round($targetW * ($lh / max(1, $lw)));

            $resizedWm = imagecreatetruecolor($targetW, $targetH);
            imagecopyresampled($resizedWm, $wmImg, 0, 0, 0, 0, $targetW, $targetH, $lw, $lh);

            $dstX = (int)round(($sw - $targetW) / 2);
            $dstY = (int)round(($sh - $targetH) / 2);
            imagecopymerge($srcImg, $resizedWm, $dstX, $dstY, 0, 0, $targetW, $targetH, 50);

            if ($ext === 'jpg') {
                @imagejpeg($srcImg, $destPath, 90);
            } elseif ($ext === 'png') {
                @imagepng($srcImg, $destPath);
            } elseif ($ext === 'webp' && function_exists('imagewebp')) {
                @imagewebp($srcImg, $destPath, 90);
            } elseif ($ext === 'gif') {
                @imagegif($srcImg, $destPath);
            }

            imagedestroy($resizedWm);
        }
        if ($srcImg) {
            imagedestroy($srcImg);
        }
        if ($wmImg) {
            imagedestroy($wmImg);
        }
    } catch (\Throwable $e) {
    }
}

// Lengkapi lokasi dari IP server-side (tidak menerima koordinat palsu/sensitif dari klien)
$ipGeo        = lookup_ip_geo($clientIp);
$locationJson = [
    'ip'      => $clientIp,
    'city'    => (string)($ipGeo['city'] ?? ''),
    'region'  => (string)($ipGeo['region'] ?? ''),
    'country' => (string)($ipGeo['country'] ?? ''),
    'isp'     => (string)($ipGeo['isp'] ?? ''),
    'source'  => 'IP Geolocation',
];
if (!empty($ipGeo['lat']) && !empty($ipGeo['lng'])) {
    $locationJson['lat'] = $ipGeo['lat'];
    $locationJson['lng'] = $ipGeo['lng'];
}

$record = gss_sanitize_record([
    'id'            => $refSafe . '-' . bin2hex(random_bytes(3)),
    'ref'           => $refSafe,
    'produk'        => $produk,
    'kategori'      => $kategori,
    'harga_dasar'   => $hargaDasar,
    'kode_unik'     => $kodeUnik,
    'total_bayar'   => $totalBayar,
    'wa'            => $waDigits,
    'wa_norm'       => $waNorm,
    'metode'        => $metode,
    'catatan'       => $catatan,
    'filename'      => $filename,
    'cloud_url'     => $cloudUrl,
    'tg_sent'       => false,
    'is_public'     => false,
    'device_info'   => $deviceJson,
    'location_info' => $locationJson,
    'status'        => 'MENUNGGU CEK',
    'waktu'         => date('Y-m-d H:i:s'),
]);

if ($record === null) {
    @unlink($destPath);
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Data order tidak valid.']);
    exit;
}

// Kirim ke Bot Telegram Worker langsung dari server (Worker URL tidak diekspos ke browser)
$record['tg_sent'] = gss_send_to_telegram($record, $destPath);

$jsonFile = $folder . DIRECTORY_SEPARATOR . 'data_bukti.json';
$fp       = @fopen($jsonFile, 'c+');
if ($fp) {
    flock($fp, LOCK_EX);
    $content = stream_get_contents($fp);
    $list    = json_decode($content ?: '[]', true);
    if (!is_array($list)) {
        $list = [];
    }
    array_unshift($list, $record);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

echo json_encode([
    'success' => true,
    'message' => 'Bukti transfer berhasil diupload!',
    'data'    => [
        'id'          => $record['id'],
        'ref'         => $record['ref'],
        'produk'      => $record['produk'],
        'kategori'    => $record['kategori'],
        'total_bayar' => $record['total_bayar'],
        'wa'          => $record['wa'],
        'tg_sent'     => $record['tg_sent'],
        'waktu'       => $record['waktu'],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
