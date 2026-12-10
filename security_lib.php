<?php
/**
 * Library Keamanan Terpusat - GSS TEAM STORE
 */
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . DIRECTORY_SEPARATOR . 'security_config.php';

/**
 * Mulai session PHP dengan atribut cookie yang ketat.
 */
function gss_start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443)
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    @ini_set('session.cookie_httponly', '1');

    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    } else {
        session_set_cookie_params(0, '/; samesite=Strict', '', $isHttps, true);
    }

    session_start();
}

/**
 * Ambil katalog produk resmi beserta harga dasar (dalam Rupiah).
 *
 * @return array<string, array{kategori: string, harga: int}>
 */
function gss_product_catalog(): array
{
    return [
        // Config Fix Lag VVIP
        'Paket 1 (Non-Permanent)' => ['kategori' => 'Config Fix Lag VVIP', 'harga' => 25000],
        'Paket 2 (Non-Permanent)' => ['kategori' => 'Config Fix Lag VVIP', 'harga' => 35000],
        'Paket 3 (Non-Permanent)' => ['kategori' => 'Config Fix Lag VVIP', 'harga' => 50000],
        'Paket 4 (Permanent)'     => ['kategori' => 'Config Fix Lag VVIP', 'harga' => 65000],
        'Paket 5 (Permanent)'     => ['kategori' => 'Config Fix Lag VVIP', 'harga' => 75000],

        // File VIP VVIP
        'AIMLOCK 70%'             => ['kategori' => 'File VIP VVIP', 'harga' => 50000],
        'AIMLOCK 85%'             => ['kategori' => 'File VIP VVIP', 'harga' => 80000],
        'AIMLOCK 100%'            => ['kategori' => 'File VIP VVIP', 'harga' => 100000],
        'BODY LOCK'               => ['kategori' => 'File VIP VVIP', 'harga' => 100000],
        'BODY LOCK HS'            => ['kategori' => 'File VIP VVIP', 'harga' => 150000],
        'DRAG HS 65%'             => ['kategori' => 'File VIP VVIP', 'harga' => 20000],
        'DRAG HS 80%'             => ['kategori' => 'File VIP VVIP', 'harga' => 30000],
        'DRAG HS 95%'             => ['kategori' => 'File VIP VVIP', 'harga' => 50000],
        'HOLOGRAM SG'             => ['kategori' => 'File VIP VVIP', 'harga' => 50000],
        'HOLOGRAM BADAN'          => ['kategori' => 'File VIP VVIP', 'harga' => 50000],

        // Minecraft Edition
        'MINECRAFT ANDROID 8-10'  => ['kategori' => 'Minecraft Edition', 'harga' => 80000],
        'MINECRAFT ANDROID 11-16+' => ['kategori' => 'Minecraft Edition', 'harga' => 100000],

        // Panel VVIP
        'PANEL 3 DAYS'            => ['kategori' => 'Panel VVIP', 'harga' => 50000],
        'PANEL 15 DAYS'           => ['kategori' => 'Panel VVIP', 'harga' => 100000],
        'PANEL PERMANENT'         => ['kategori' => 'Panel VVIP', 'harga' => 350000],

        // File Xit VVIP
        'Xit V1'                  => ['kategori' => 'File Xit VVIP', 'harga' => 12000],
        'Xit V2'                  => ['kategori' => 'File Xit VVIP', 'harga' => 17000],
        'Xit V3'                  => ['kategori' => 'File Xit VVIP', 'harga' => 22000],
        'Xit V4'                  => ['kategori' => 'File Xit VVIP', 'harga' => 33000],
        'Xit V5'                  => ['kategori' => 'File Xit VVIP', 'harga' => 45000],

        // Bypass VVIP
        'BYPASS 5D - SINYAL JELEK'   => ['kategori' => 'Bypass VVIP', 'harga' => 80000],
        'BYPASS PERM - SINYAL JELEK' => ['kategori' => 'Bypass VVIP', 'harga' => 130000],
        'BYPASS 5D - SINYAL BAGUS'   => ['kategori' => 'Bypass VVIP', 'harga' => 100000],
        'BYPASS PERM - SINYAL BAGUS' => ['kategori' => 'Bypass VVIP', 'harga' => 150000],
    ];
}

/**
 * Verifikasi password admin terhadap hash yang tersimpan.
 */
function gss_verify_admin_password(string $input, string $storedHash): bool
{
    if ($input === '' || $storedHash === '') {
        return false;
    }

    if (strpos($storedHash, 'pbkdf2_sha256:') === 0) {
        $parts = explode(':', $storedHash);
        if (count($parts) !== 4) {
            return false;
        }
        $iterations = (int)$parts[1];
        $salt       = $parts[2];
        $expected   = $parts[3];
        if ($iterations < 10000 || $salt === '' || strlen($expected) !== 64) {
            return false;
        }
        $derived = hash_pbkdf2('sha256', $input, $salt, $iterations, 64, false);
        return hash_equals($expected, $derived);
    }

    return password_verify($input, $storedHash);
}

/**
 * Ambil atau buat token CSRF untuk sesi admin saat ini.
 */
function gss_get_csrf_token(): string
{
    if (empty($_SESSION['gss_csrf_token']) || !is_string($_SESSION['gss_csrf_token'])) {
        $_SESSION['gss_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['gss_csrf_token'];
}

/**
 * Putar ulang token CSRF (dipanggil saat login).
 */
function gss_rotate_csrf_token(): string
{
    $_SESSION['gss_csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['gss_csrf_token'];
}

/**
 * Verifikasi token CSRF dari header X-CSRF-Token atau field POST csrf_token.
 */
function gss_verify_csrf_token(?string $postFallback = null): bool
{
    $sessionToken = $_SESSION['gss_csrf_token'] ?? '';
    if (!is_string($sessionToken) || $sessionToken === '') {
        return false;
    }
    $clientToken = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $postFallback ?? '');
    if ($clientToken === '') {
        return false;
    }
    return hash_equals($sessionToken, $clientToken);
}

/**
 * Ambil IP klien yang tepercaya (anti IP-spoofing header).
 */
function gss_get_client_ip(): string
{
    if (defined('GSS_TRUST_CLOUDFLARE') && GSS_TRUST_CLOUDFLARE && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $cfIp = trim((string)$_SERVER['HTTP_CF_CONNECTING_IP']);
        if (filter_var($cfIp, FILTER_VALIDATE_IP)) {
            return $cfIp;
        }
    }
    $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
}

/**
 * Rate limiter berbasis file dengan flock untuk mencegah brute-force dan spam.
 *
 * @return array{allowed: bool, retry_after: int}
 */
function gss_check_rate_limit(string $bucket, string $ip, int $maxAttempts, int $windowSeconds, bool $increment = true): array
{
    $folder = __DIR__ . DIRECTORY_SEPARATOR . 'bukti tf';
    if (!is_dir($folder)) {
        @mkdir($folder, 0755, true);
    }

    $safeBucket = preg_replace('/[^a-z0-9_-]/i', '', $bucket);
    $file = $folder . DIRECTORY_SEPARATOR . '.ratelimit_' . $safeBucket . '.json';
    $key  = hash('sha256', $safeBucket . '|' . $ip);
    $now  = time();

    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return ['allowed' => true, 'retry_after' => 0];
    }

    flock($fp, LOCK_EX);
    $raw  = stream_get_contents($fp);
    $data = json_decode($raw ?: '{}', true);
    if (!is_array($data)) {
        $data = [];
    }

    // Bersihkan entri kedaluwarsa agar ukuran file tetap kecil
    foreach ($data as $k => $entry) {
        if (!is_array($entry) || (($entry['reset_at'] ?? 0) < $now)) {
            unset($data[$k]);
        }
    }

    $entry = $data[$key] ?? ['count' => 0, 'reset_at' => $now + $windowSeconds];
    if (($entry['reset_at'] ?? 0) <= $now) {
        $entry = ['count' => 0, 'reset_at' => $now + $windowSeconds];
    }

    $allowed    = true;
    $retryAfter = 0;

    if ((int)$entry['count'] >= $maxAttempts) {
        $allowed    = false;
        $retryAfter = max(1, (int)$entry['reset_at'] - $now);
    } elseif ($increment) {
        $entry['count'] = (int)$entry['count'] + 1;
        $data[$key]     = $entry;
    }

    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    return ['allowed' => $allowed, 'retry_after' => $retryAfter];
}

/**
 * Reset counter rate-limit untuk key tertentu (misal setelah login berhasil).
 */
function gss_reset_rate_limit(string $bucket, string $ip): void
{
    $folder     = __DIR__ . DIRECTORY_SEPARATOR . 'bukti tf';
    $safeBucket = preg_replace('/[^a-z0-9_-]/i', '', $bucket);
    $file       = $folder . DIRECTORY_SEPARATOR . '.ratelimit_' . $safeBucket . '.json';
    if (!is_file($file)) {
        return;
    }
    $key = hash('sha256', $safeBucket . '|' . $ip);
    $fp  = @fopen($file, 'c+');
    if (!$fp) {
        return;
    }
    flock($fp, LOCK_EX);
    $data = json_decode(stream_get_contents($fp) ?: '{}', true);
    if (is_array($data) && isset($data[$key])) {
        unset($data[$key]);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($data));
        fflush($fp);
    }
    flock($fp, LOCK_UN);
    fclose($fp);
}

/**
 * Validasi URL eksternal (cloud_url) agar aman dan opsional terkunci ke akun Cloudinary.
 */
function gss_sanitize_cloud_url(string $url): string
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 512) {
        return '';
    }
    if (strpos($url, 'https://') !== 0) {
        return '';
    }
    $parts = @parse_url($url);
    if (!is_array($parts) || empty($parts['host'])) {
        return '';
    }
    $host = strtolower((string)$parts['host']);
    if (defined('GSS_ALLOWED_CLOUDINARY_CLOUD') && GSS_ALLOWED_CLOUDINARY_CLOUD !== '') {
        $expectedPrefix = '/' . GSS_ALLOWED_CLOUDINARY_CLOUD . '/';
        if ($host !== 'res.cloudinary.com' || strpos((string)($parts['path'] ?? ''), $expectedPrefix) !== 0) {
            return '';
        }
    } else {
        // Jika Cloudinary tidak dikonfigurasi, tetap tolak host non-Cloudinary agar tidak jadi URL injeksi sembarang
        if ($host !== 'res.cloudinary.com') {
            return '';
        }
    }
    return $url;
}

/**
 * Validasi gambar asli dari file path menggunakan finfo & getimagesize.
 *
 * @return string|null Ekstensi aman ('jpg'|'png'|'webp'|'gif') atau null jika tidak valid
 */
function gss_validate_image_file(string $path): ?string
{
    $mimeMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    if (!is_file($path)) {
        return null;
    }
    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = $finfo ? (string)finfo_file($finfo, $path) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
    }
    $info = @getimagesize($path);
    if (!is_array($info) || empty($info['mime']) || empty($info[0]) || empty($info[1])) {
        return null;
    }
    if ($mime !== '' && $mime !== $info['mime']) {
        return null;
    }
    return $mimeMap[$info['mime']] ?? null;
}

/**
 * Validasi gambar dari string biner (untuk proses restore ZIP/JSON).
 */
function gss_validate_image_binary(string $binary): ?string
{
    if ($binary === '' || strlen($binary) > 10 * 1024 * 1024) {
        return null;
    }
    $mimeMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    if (!function_exists('getimagesizefromstring')) {
        return null;
    }
    $info = @getimagesizefromstring($binary);
    if (!is_array($info) || empty($info['mime']) || empty($info[0]) || empty($info[1])) {
        return null;
    }
    return $mimeMap[$info['mime']] ?? null;
}

/**
 * Sanitasi satu record order/bukti agar aman disimpan dan dirender (anti-XSS / injection).
 */
function gss_sanitize_record(array $raw): ?array
{
    $ref = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($raw['ref'] ?? ''));
    if ($ref === '') {
        return null;
    }
    $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($raw['id'] ?? ''));
    if ($id === '') {
        $id = $ref . '-' . bin2hex(random_bytes(3));
    }
    $waDigits = preg_replace('/[^0-9]/', '', (string)($raw['wa'] ?? ''));
    $waNorm   = preg_replace('/[^0-9]/', '', (string)($raw['wa_norm'] ?? $waDigits));

    $fname = basename((string)($raw['filename'] ?? ''));
    if ($fname !== '' && !preg_match('/^[A-Za-z0-9_.-]+\.(jpg|jpeg|png|webp|gif)$/i', $fname)) {
        $fname = '';
    }

    $statusRaw = strtoupper(trim((string)($raw['status'] ?? 'MENUNGGU CEK')));
    $status    = ($statusRaw === 'TERVERIFIKASI') ? 'TERVERIFIKASI' : 'MENUNGGU CEK';

    $cleanStr = static function ($val, int $maxLen = 200): string {
        $s = trim(str_replace(["\r", "\n", "\0"], ' ', (string)$val));
        return function_exists('mb_substr') ? mb_substr($s, 0, $maxLen, 'UTF-8') : substr($s, 0, $maxLen);
    };

    $devRaw = is_array($raw['device_info'] ?? null) ? $raw['device_info'] : [];
    $device = [];
    foreach (['device_type', 'os', 'model', 'browser', 'screen', 'timezone', 'language', 'user_agent'] as $k) {
        if (isset($devRaw[$k]) && is_scalar($devRaw[$k])) {
            $device[$k] = $cleanStr($devRaw[$k], $k === 'user_agent' ? 260 : 80);
        }
    }

    $locRaw   = is_array($raw['location_info'] ?? null) ? $raw['location_info'] : [];
    $location = [];
    foreach (['ip', 'city', 'region', 'country', 'address', 'isp', 'timezone', 'source'] as $k) {
        if (isset($locRaw[$k]) && is_scalar($locRaw[$k])) {
            $location[$k] = $cleanStr($locRaw[$k], 160);
        }
    }
    if (isset($locRaw['lat']) && is_numeric($locRaw['lat'])) {
        $location['lat'] = (float)$locRaw['lat'];
    }
    if (isset($locRaw['lng']) && is_numeric($locRaw['lng'])) {
        $location['lng'] = (float)$locRaw['lng'];
    }

    return [
        'id'            => $id,
        'ref'           => $ref,
        'produk'        => $cleanStr($raw['produk'] ?? '', 120),
        'kategori'      => $cleanStr($raw['kategori'] ?? 'Produk Digital GSS', 80),
        'harga_dasar'   => max(0, (int)($raw['harga_dasar'] ?? 0)),
        'kode_unik'     => max(0, min(100, (int)($raw['kode_unik'] ?? 0))),
        'total_bayar'   => max(0, (int)($raw['total_bayar'] ?? 0)),
        'wa'            => substr($waDigits, 0, 16),
        'wa_norm'       => substr($waNorm, 0, 16),
        'metode'        => $cleanStr($raw['metode'] ?? 'QRIS Otomatis', 60),
        'catatan'       => $cleanStr($raw['catatan'] ?? '', 300),
        'filename'      => $fname,
        'file_url'      => $fname !== '' ? ('bukti tf/' . $fname) : '',
        'cloud_url'     => gss_sanitize_cloud_url((string)($raw['cloud_url'] ?? '')),
        'tg_sent'       => !empty($raw['tg_sent']),
        'is_public'     => !empty($raw['is_public']),
        'device_info'   => $device,
        'location_info' => $location,
        'status'        => $status,
        'waktu'         => $cleanStr($raw['waktu'] ?? date('Y-m-d H:i:s'), 32),
    ];
}

/**
 * Kirim notifikasi & foto bukti transfer ke Telegram Worker dari sisi server.
 */
function gss_send_to_telegram(array $record, string $imagePath = ''): bool
{
    if (!defined('GSS_TELEGRAM_WORKER_URL') || GSS_TELEGRAM_WORKER_URL === '' || !function_exists('curl_init')) {
        return false;
    }

    $dev        = is_array($record['device_info'] ?? null) ? $record['device_info'] : [];
    $loc        = is_array($record['location_info'] ?? null) ? $record['location_info'] : [];
    $devSummary = trim(implode(', ', array_filter([$dev['model'] ?? '', $dev['os'] ?? '', $dev['browser'] ?? ''])));
    $locMain    = $loc['address'] ?? trim(implode(', ', array_filter([$loc['city'] ?? '', $loc['region'] ?? '', $loc['country'] ?? ''])));
    $locSummary = ($locMain !== '' ? $locMain : 'Tidak diketahui') . (!empty($loc['source']) ? ' (' . $loc['source'] . ')' : '');
    $hargaFmt   = 'Rp ' . number_format((int)($record['total_bayar'] ?? 0), 0, ',', '.');

    $postFields = [
        'ref'          => (string)($record['ref'] ?? ''),
        'produk'       => trim((string)($record['kategori'] ?? '') . ' - ' . (string)($record['produk'] ?? '')),
        'metode'       => (string)($record['metode'] ?? 'QRIS Otomatis'),
        'harga_format' => $hargaFmt,
        'wa'           => (string)($record['wa'] ?? ''),
        'pendapatan'   => $hargaFmt,
        'is_malaysia'  => '0',
        'proof_url'    => (string)($record['cloud_url'] ?? ''),
        'device'       => $devSummary,
        'lokasi'       => $locSummary,
    ];
    if (!empty($record['catatan'])) {
        $postFields['catatan'] = (string)$record['catatan'];
    }

    if ($imagePath !== '' && is_file($imagePath)) {
        $ext      = strtolower(pathinfo($imagePath, PATHINFO_EXTENSION));
        $mimeMap  = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];
        $mimeType = $mimeMap[$ext] ?? 'image/jpeg';
        $postFields['photo'] = new CURLFile($imagePath, $mimeType, basename($imagePath));
    }

    $headers = [];
    if (defined('GSS_TELEGRAM_WORKER_SECRET') && GSS_TELEGRAM_WORKER_SECRET !== '') {
        $headers[] = 'X-Worker-Secret: ' . GSS_TELEGRAM_WORKER_SECRET;
    }

    $ch = curl_init(GSS_TELEGRAM_WORKER_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $postFields,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);

    $res      = @curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode < 200 || $httpCode >= 300 || !is_string($res)) {
        return false;
    }
    $json = json_decode($res, true);
    if (is_array($json) && isset($json['ok']) && $json['ok'] === false) {
        return false;
    }
    return true;
}
