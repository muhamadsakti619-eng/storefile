<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'security_lib.php';

gss_start_secure_session();

$folder   = __DIR__ . DIRECTORY_SEPARATOR . 'bukti tf';
$jsonFile = $folder . DIRECTORY_SEPARATOR . 'data_bukti.json';

function is_admin_auth(): bool
{
    return !empty($_SESSION['gss_admin_auth']) && $_SESSION['gss_admin_auth'] === true;
}

function send_no_cache_headers(): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

function load_records(string $jsonFile): array
{
    if (!file_exists($jsonFile)) {
        return [];
    }
    $raw  = @file_get_contents($jsonFile);
    $data = json_decode($raw ?: '[]', true);
    return is_array($data) ? $data : [];
}

function save_records(string $jsonFile, array $records): bool
{
    $fp = @fopen($jsonFile, 'c+');
    if (!$fp) {
        return false;
    }
    flock($fp, LOCK_EX);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode(array_values($records), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return true;
}

function mask_wa(string $wa): string
{
    $digits = preg_replace('/[^0-9]/', '', $wa);
    $len    = strlen($digits);
    if ($len <= 6) {
        return '****';
    }
    return substr($digits, 0, 4) . str_repeat('*', max(4, $len - 7)) . substr($digits, -3);
}

function stream_proof_image(string $folder, string $fname): void
{
    $fname = basename($fname);
    if ($fname === '' || !preg_match('/^[A-Za-z0-9_.-]+\.(jpg|jpeg|png|webp|gif)$/i', $fname)) {
        http_response_code(404);
        exit('Not found');
    }
    $path = $folder . DIRECTORY_SEPARATOR . $fname;
    $ext  = gss_validate_image_file($path);
    if ($ext === null) {
        http_response_code(404);
        exit('Not found');
    }
    $mimeMap = [
        'jpg'  => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'gif'  => 'image/gif',
    ];
    header('Content-Type: ' . $mimeMap[$ext]);
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'");
    header('Cache-Control: private, no-store, max-age=0');
    readfile($path);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// Endpoint gambar PUBLIK (hanya untuk order berstatus is_public === true)
if ($method === 'GET' && ($_GET['action'] ?? '') === 'public_image') {
    $id      = preg_replace('/[^A-Za-z0-9_-]/', '', trim((string)($_GET['id'] ?? '')));
    $ref     = preg_replace('/[^A-Za-z0-9_-]/', '', trim((string)($_GET['ref'] ?? '')));
    $records = load_records($jsonFile);
    foreach ($records as $rec) {
        if (empty($rec['is_public'])) {
            continue;
        }
        if (($id !== '' && ($rec['id'] ?? '') === $id) || ($ref !== '' && ($rec['ref'] ?? '') === $ref)) {
            stream_proof_image($folder, (string)($rec['filename'] ?? ''));
        }
    }
    http_response_code(403);
    exit('Forbidden');
}

// Endpoint daftar testimoni PUBLIK (No WA tersensor, tanpa device/IP/lokasi)
if ($method === 'GET' && ($_GET['action'] ?? '') === 'public') {
    header('Content-Type: application/json; charset=utf-8');
    send_no_cache_headers();
    $records     = load_records($jsonFile);
    $publicItems = [];
    foreach ($records as $rec) {
        if (empty($rec['is_public'])) {
            continue;
        }
        $id       = (string)($rec['id'] ?? '');
        $ref      = (string)($rec['ref'] ?? '');
        $cloudUrl = gss_sanitize_cloud_url((string)($rec['cloud_url'] ?? ''));
        $fileUrl  = ($cloudUrl !== '')
            ? $cloudUrl
            : ('api_bukti.php?action=public_image&id=' . rawurlencode($id) . '&ref=' . rawurlencode($ref));

        $publicItems[] = [
            'id'          => $id,
            'ref'         => $ref,
            'produk'      => (string)($rec['produk'] ?? ''),
            'kategori'    => (string)($rec['kategori'] ?? 'Produk Digital GSS'),
            'total_bayar' => (int)($rec['total_bayar'] ?? 0),
            'wa_sensor'   => mask_wa((string)($rec['wa'] ?? '')),
            'catatan'     => (string)($rec['catatan'] ?? ''),
            'status'      => (string)($rec['status'] ?? 'MENUNGGU CEK'),
            'waktu'       => (string)($rec['waktu'] ?? ''),
            'file_url'    => $fileUrl,
        ];
    }
    echo json_encode([
        'success' => true,
        'count'   => count($publicItems),
        'items'   => $publicItems,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// Endpoint gambar KHUSUS ADMIN
if ($method === 'GET' && ($_GET['action'] ?? '') === 'image') {
    if (!is_admin_auth()) {
        http_response_code(403);
        exit('Forbidden');
    }
    stream_proof_image($folder, (string)($_GET['file'] ?? ''));
}

// Endpoint Backup Lengkap (Data + Semua Foto di folder bukti tf) KHUSUS ADMIN
if ($method === 'GET' && ($_GET['action'] ?? '') === 'backup_zip') {
    if (!is_admin_auth()) {
        http_response_code(401);
        exit('Unauthorized');
    }
    send_no_cache_headers();
    $stamp       = date('Ymd-His');
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    if (class_exists('ZipArchive')) {
        $tmpZip = tempnam(sys_get_temp_dir(), 'gssbak_');
        $zip    = new ZipArchive();
        if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
            if (is_file($jsonFile)) {
                $zip->addFile($jsonFile, 'data_bukti.json');
            } else {
                $zip->addFromString('data_bukti.json', '[]');
            }
            $entries = @scandir($folder) ?: [];
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $full = $folder . DIRECTORY_SEPARATOR . $entry;
                $ext  = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                if (is_file($full) && in_array($ext, $allowedExts, true) && gss_validate_image_file($full) !== null) {
                    $zip->addFile($full, $entry);
                }
            }
            $zip->close();
            header('Content-Type: application/zip');
            header('X-Content-Type-Options: nosniff');
            header('Content-Disposition: attachment; filename="backup-gss-bukti-tf-' . $stamp . '.zip"');
            header('Content-Length: ' . filesize($tmpZip));
            readfile($tmpZip);
            @unlink($tmpZip);
            exit;
        }
    }

    // Fallback JSON bundle jika ZipArchive tidak tersedia
    $records  = load_records($jsonFile);
    $filesMap = [];
    $entries  = @scandir($folder) ?: [];
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $full = $folder . DIRECTORY_SEPARATOR . $entry;
        $ext  = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
        if (is_file($full) && in_array($ext, $allowedExts, true) && gss_validate_image_file($full) !== null) {
            $filesMap[$entry] = base64_encode((string)@file_get_contents($full));
        }
    }
    $bundle = json_encode([
        'type'    => 'gss_backup_v1',
        'created' => date('Y-m-d H:i:s'),
        'records' => $records,
        'files'   => $filesMap,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="backup-gss-bukti-tf-' . $stamp . '.json"');
    echo $bundle;
    exit;
}

header('Content-Type: application/json; charset=utf-8');
send_no_cache_headers();

if ($method === 'POST') {
    $rawInput   = file_get_contents('php://input') ?: '{}';
    $jsonInput  = json_decode($rawInput, true);
    if (!is_array($jsonInput)) {
        $jsonInput = [];
    }
    $postAction = (string)($_POST['action'] ?? ($jsonInput['action'] ?? ''));

    if ($postAction === 'login') {
        $clientIp = gss_get_client_ip();
        $rl       = gss_check_rate_limit('login', $clientIp, 5, 600, true);
        if (!$rl['allowed']) {
            http_response_code(429);
            echo json_encode([
                'success' => false,
                'message' => 'Terlalu banyak percobaan login gagal. Coba lagi dalam ' . $rl['retry_after'] . ' detik.',
            ]);
            exit;
        }

        $pw = (string)($jsonInput['password'] ?? ($_POST['password'] ?? ''));
        if ($pw !== '' && gss_verify_admin_password($pw, GSS_ADMIN_PASS_HASH)) {
            gss_reset_rate_limit('login', $clientIp);
            session_regenerate_id(true);
            $_SESSION['gss_admin_auth'] = true;
            $csrf = gss_rotate_csrf_token();
            echo json_encode(['success' => true, 'csrf_token' => $csrf]);
        } else {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Password admin salah!']);
        }
        exit;
    }

    if ($postAction === 'logout') {
        if (is_admin_auth() && !gss_verify_csrf_token($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Token CSRF tidak valid.']);
            exit;
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        echo json_encode(['success' => true]);
        exit;
    }
}

// Semua endpoint admin di bawah ini wajib login admin
if (!is_admin_auth()) {
    http_response_code(401);
    echo json_encode([
        'success'       => false,
        'auth_required' => true,
        'message'       => 'Akses ditolak. Khusus Admin.',
    ]);
    exit;
}

if ($method === 'GET') {
    $records = load_records($jsonFile);
    $q       = trim((string)($_GET['q'] ?? ''));
    $nowTs   = time();

    foreach ($records as &$rec) {
        $fname    = basename((string)($rec['filename'] ?? ''));
        $cloudUrl = gss_sanitize_cloud_url((string)($rec['cloud_url'] ?? ''));
        if ($cloudUrl !== '' && ($fname === '' || !is_file($folder . DIRECTORY_SEPARATOR . $fname))) {
            $rec['file_url'] = $cloudUrl;
        } elseif ($fname !== '') {
            $rec['file_url'] = 'api_bukti.php?action=image&file=' . rawurlencode($fname);
        } else {
            $rec['file_url'] = '';
        }

        $waktuStr = (string)($rec['waktu'] ?? '');
        $waktuTs  = $waktuStr !== '' ? strtotime($waktuStr) : false;
        if ($waktuTs !== false) {
            $rec['waktu_ts'] = $waktuTs;
        }
    }
    unset($rec);

    if ($q !== '') {
        $qLower  = mb_strtolower($q, 'UTF-8');
        $qDigits = preg_replace('/[^0-9]/', '', $q);
        $records = array_values(array_filter($records, function ($item) use ($qLower, $qDigits) {
            $wa     = (string)($item['wa'] ?? '');
            $waNorm = (string)($item['wa_norm'] ?? '');
            $ref    = mb_strtolower((string)($item['ref'] ?? ''), 'UTF-8');
            $produk = mb_strtolower((string)($item['produk'] ?? ''), 'UTF-8');

            if (strpos($ref, $qLower) !== false || strpos($produk, $qLower) !== false) {
                return true;
            }
            if ($qDigits !== '' && (strpos($wa, $qDigits) !== false || strpos($waNorm, $qDigits) !== false)) {
                return true;
            }
            return strpos(mb_strtolower($wa, 'UTF-8'), $qLower) !== false;
        }));
    }

    echo json_encode([
        'success'     => true,
        'csrf_token'  => gss_get_csrf_token(),
        'server_time' => $nowTs,
        'count'       => count($records),
        'items'       => $records,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === 'POST') {
    // Wajib verifikasi CSRF untuk semua perubahan data admin
    if (!gss_verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Token keamanan (CSRF) tidak valid. Muat ulang halaman.']);
        exit;
    }

    if (($_POST['action'] ?? '') === 'restore_bundle') {
        if (!is_dir($folder)) {
            @mkdir($folder, 0755, true);
        }
        if (!isset($_FILES['backup_file']) || $_FILES['backup_file']['error'] !== UPLOAD_ERR_OK) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'File backup (.zip atau .json) wajib dipilih.']);
            exit;
        }
        if ((int)$_FILES['backup_file']['size'] > 25 * 1024 * 1024) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Ukuran file backup maksimal 25 MB.']);
            exit;
        }

        $tmpPath         = $_FILES['backup_file']['tmp_name'];
        $origName        = strtolower((string)($_FILES['backup_file']['name'] ?? ''));
        $restoredFiles   = 0;
        $incomingRecords = [];

        if (substr($origName, -4) === '.zip' && class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            if ($zip->open($tmpPath) !== true) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Gagal membuka file ZIP backup.']);
                exit;
            }
            $maxEntries = min($zip->numFiles, 500);
            for ($i = 0; $i < $maxEntries; $i++) {
                $entryName = (string)$zip->getNameIndex($i);
                $base      = basename($entryName);
                if ($base === '' || strpos($base, '..') !== false) {
                    continue;
                }
                $content = $zip->getFromIndex($i);
                if ($content === false) {
                    continue;
                }
                if ($base === 'data_bukti.json') {
                    $decoded = json_decode($content, true);
                    if (is_array($decoded)) {
                        $incomingRecords = $decoded;
                    }
                } else {
                    if (!preg_match('/^[A-Za-z0-9_.-]+\.(jpg|jpeg|png|webp|gif)$/i', $base)) {
                        continue;
                    }
                    $validExt = gss_validate_image_binary($content);
                    if ($validExt !== null) {
                        @file_put_contents($folder . DIRECTORY_SEPARATOR . $base, $content);
                        $restoredFiles++;
                    }
                }
            }
            $zip->close();
        } else {
            $rawJson = (string)@file_get_contents($tmpPath);
            $bundle  = json_decode($rawJson, true);
            if (!is_array($bundle) || !isset($bundle['records']) || !is_array($bundle['records'])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Format file backup JSON tidak valid.']);
                exit;
            }
            $incomingRecords = $bundle['records'];
            if (!empty($bundle['files']) && is_array($bundle['files'])) {
                $countFiles = 0;
                foreach ($bundle['files'] as $fname => $b64) {
                    if (++$countFiles > 500) {
                        break;
                    }
                    $base = basename((string)$fname);
                    if (!preg_match('/^[A-Za-z0-9_.-]+\.(jpg|jpeg|png|webp|gif)$/i', $base) || !is_string($b64)) {
                        continue;
                    }
                    $bin = base64_decode($b64, true);
                    if ($bin !== false && gss_validate_image_binary($bin) !== null) {
                        @file_put_contents($folder . DIRECTORY_SEPARATOR . $base, $bin);
                        $restoredFiles++;
                    }
                }
            }
        }

        $existing = load_records($jsonFile);
        $byRef    = [];
        foreach ($existing as $ex) {
            if (!empty($ex['ref'])) {
                $byRef[$ex['ref']] = $ex;
            }
        }
        $added = 0;
        foreach ($incomingRecords as $inc) {
            if (!is_array($inc)) {
                continue;
            }
            $sanitized = gss_sanitize_record($inc);
            if ($sanitized === null) {
                continue;
            }
            $r = $sanitized['ref'];
            if (!isset($byRef[$r])) {
                $byRef[$r] = $sanitized;
                $added++;
            }
        }
        $merged = array_values($byRef);
        usort($merged, function ($a, $b) {
            return strcmp((string)($b['waktu'] ?? ''), (string)($a['waktu'] ?? ''));
        });
        save_records($jsonFile, $merged);

        echo json_encode([
            'success'        => true,
            'restored_files' => $restoredFiles,
            'added_records'  => $added,
            'total_records'  => count($merged),
        ]);
        exit;
    }

    // Tolak permintaan non-JSON untuk aksi manajemen order agar mencegah form-based CSRF
    $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if (strpos($contentType, 'application/json') === false) {
        http_response_code(415);
        echo json_encode(['success' => false, 'message' => 'Content-Type harus application/json']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input') ?: '{}', true);
    if (!is_array($input)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Payload JSON tidak valid']);
        exit;
    }

    $action = (string)($input['action'] ?? '');
    $id     = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($input['id'] ?? ''));
    $ref    = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($input['ref'] ?? ''));

    if ($id === '' && $ref === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ID atau Ref diperlukan']);
        exit;
    }

    $records = load_records($jsonFile);
    $updated = false;

    if ($action === 'verify' || $action === 'unverify') {
        $newStatus = ($action === 'verify') ? 'TERVERIFIKASI' : 'MENUNGGU CEK';
        foreach ($records as &$rec) {
            if (($id !== '' && ($rec['id'] ?? '') === $id) || ($ref !== '' && ($rec['ref'] ?? '') === $ref)) {
                $rec['status'] = $newStatus;
                $updated       = true;
            }
        }
        unset($rec);
        if ($updated) {
            save_records($jsonFile, $records);
        }
        echo json_encode(['success' => $updated, 'status' => $newStatus]);
        exit;
    }

    if ($action === 'set_public') {
        $isPublic = !empty($input['is_public']);
        foreach ($records as &$rec) {
            if (($id !== '' && ($rec['id'] ?? '') === $id) || ($ref !== '' && ($rec['ref'] ?? '') === $ref)) {
                $rec['is_public'] = $isPublic;
                $updated          = true;
            }
        }
        unset($rec);
        if ($updated) {
            save_records($jsonFile, $records);
        }
        echo json_encode(['success' => $updated, 'is_public' => $isPublic]);
        exit;
    }

    if ($action === 'update_note') {
        $catatanRaw = trim(str_replace(["\r", "\n", "\0"], ' ', (string)($input['catatan'] ?? '')));
        $catatan    = function_exists('mb_substr') ? mb_substr($catatanRaw, 0, 300, 'UTF-8') : substr($catatanRaw, 0, 300);
        foreach ($records as &$rec) {
            if (($id !== '' && ($rec['id'] ?? '') === $id) || ($ref !== '' && ($rec['ref'] ?? '') === $ref)) {
                $rec['catatan'] = $catatan;
                $updated        = true;
            }
        }
        unset($rec);
        if ($updated) {
            save_records($jsonFile, $records);
        }
        echo json_encode(['success' => $updated, 'catatan' => $catatan]);
        exit;
    }

    if ($action === 'resend_telegram') {
        $sent = false;
        foreach ($records as &$rec) {
            if (($id !== '' && ($rec['id'] ?? '') === $id) || ($ref !== '' && ($rec['ref'] ?? '') === $ref)) {
                $fname     = basename((string)($rec['filename'] ?? ''));
                $imagePath = ($fname !== '') ? ($folder . DIRECTORY_SEPARATOR . $fname) : '';
                $sent      = gss_send_to_telegram($rec, $imagePath);
                if ($sent) {
                    $rec['tg_sent'] = true;
                    $updated        = true;
                }
                break;
            }
        }
        unset($rec);
        if ($updated) {
            save_records($jsonFile, $records);
        }
        echo json_encode(['success' => $sent]);
        exit;
    }

    if ($action === 'delete') {
        $kept = [];
        foreach ($records as $rec) {
            $match = ($id !== '' && ($rec['id'] ?? '') === $id) || ($ref !== '' && ($rec['ref'] ?? '') === $ref);
            if ($match) {
                $updated = true;
                $fname   = basename((string)($rec['filename'] ?? ''));
                if ($fname !== '' && preg_match('/^[A-Za-z0-9_.-]+\.(jpg|jpeg|png|webp|gif)$/i', $fname)) {
                    $filePath = $folder . DIRECTORY_SEPARATOR . $fname;
                    if (is_file($filePath)) {
                        @unlink($filePath);
                    }
                }
            } else {
                $kept[] = $rec;
            }
        }
        if ($updated) {
            save_records($jsonFile, $kept);
        }
        echo json_encode(['success' => $updated]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Action tidak dikenal']);
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'message' => 'Metode tidak didukung']);
