<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'security_lib.php';

gss_start_secure_session();

ini_set('display_errors', '0');
error_reporting(0);

// Jika file dependensi mode DB tidak tersedia (mode no-db), arahkan aman ke beranda
$requiredLegacy = ['db.php', 'order_store.php', 'telegram_config.php', 'qris_generator.php'];
foreach ($requiredLegacy as $reqFile) {
    if (!is_file(__DIR__ . DIRECTORY_SEPARATOR . $reqFile)) {
        header('Location: index.html', true, 302);
        exit;
    }
}

include 'db.php';
include 'order_store.php';
include 'telegram_config.php';
include 'qris_generator.php';

// Flag mode offline (tanpa database) agar halaman tetap bisa menampilkan QRIS statis
$db_offline = ($conn === false);

// Safe Auto-migration kolom pada tabel pembayaran jika belum ada
try {
    if ($conn) {
        $c1 = @mysqli_query($conn, "SHOW COLUMNS FROM `pembayaran` LIKE 'bukti_tf'");
        if ($c1 && mysqli_num_rows($c1) == 0) {
            @mysqli_query($conn, "ALTER TABLE `pembayaran` ADD COLUMN `bukti_tf` VARCHAR(255) NULL");
        }
        $c2 = @mysqli_query($conn, "SHOW COLUMNS FROM `pembayaran` LIKE 'wa'");
        if ($c2 && mysqli_num_rows($c2) == 0) {
            @mysqli_query($conn, "ALTER TABLE `pembayaran` ADD COLUMN `wa` VARCHAR(50) NULL");
        }
        $c3 = @mysqli_query($conn, "SHOW COLUMNS FROM `pembayaran` LIKE 'email'");
        if ($c3 && mysqli_num_rows($c3) == 0) {
            @mysqli_query($conn, "ALTER TABLE `pembayaran` ADD COLUMN `email` VARCHAR(100) NULL");
        }
        $c4 = @mysqli_query($conn, "SHOW COLUMNS FROM `pembayaran` LIKE 'waktu_dibayar'");
        if ($c4 && mysqli_num_rows($c4) == 0) {
            @mysqli_query($conn, "ALTER TABLE `pembayaran` ADD COLUMN `waktu_dibayar` DATETIME NULL");
        }
    }
} catch (\Throwable $e) {
    // Abaikan error jika kolom sudah ada atau user DB terbatas
}

$ref = isset($_GET['ref']) ? preg_replace('/[^A-Za-z0-9_-]/', '', trim((string)$_GET['ref'])) : '';

$order_found = false;
$data = null;
$total_tagihan = 0;
$kode_perak = 0;
$base_harga = 0;
$qr_chart_url = '';
$product_name = 'Pesanan Digital GSS';
$order_date = date('d M Y H:i');
$waktu_dibayar = '';
$bukti_tf = '';
$wa_buyer = '';
$status_order = 'UNPAID';
$current_step = 2; // Default Step 2: Bayar

if (!empty($ref)) {
    $data = gss_get_order($conn, $ref);
    if (!$data && isset($_GET['produk'])) {
        $fallbackProduk = trim((string)$_GET['produk']);
        $catalog = gss_product_catalog();
        if (isset($catalog[$fallbackProduk])) {
            $fallbackHarga = $catalog[$fallbackProduk]['harga'];
            gss_create_order($conn, $ref, $fallbackProduk, $fallbackHarga);
            $data = gss_get_order($conn, $ref);
        }
    }

    if ($data) {
        $order_found = true;
        
        $status_order = !empty($data['status']) ? strtoupper($data['status']) : 'UNPAID';
        $bukti_tf = !empty($data['bukti_tf']) ? $data['bukti_tf'] : '';
        $wa_buyer = !empty($data['wa']) ? $data['wa'] : '';
        
        // Simpan harga dasar asli ke session
        if (!isset($_SESSION['base_harga_' . $ref])) {
            $_SESSION['base_harga_' . $ref] = (int)$data['harga'];
            $_SESSION['kode_unik_' . $ref] = rand(1, 100);
        } elseif (isset($_SESSION['kode_unik_' . $ref]) && (int)$_SESSION['kode_unik_' . $ref] > 100) {
            $_SESSION['kode_unik_' . $ref] = rand(1, 100);
        }
        
        $kode_perak = (int)$_SESSION['kode_unik_' . $ref];
        $base_harga = (int)$_SESSION['base_harga_' . $ref];
        $total_tagihan = (int)$data['harga'];
        if ($total_tagihan <= $base_harga && $base_harga > 0) {
            $total_tagihan = $base_harga + $kode_perak;
            gss_update_order($conn, $ref, ['harga' => (int)$total_tagihan]);
        }
        
        // String QRIS Statis Toko (QRIS DANA - Xinn Store)
        $qris_toko_statis = "00020101021126570011ID.DANA.WWW011893600915380519083602098051908360303UMI51440014ID.CO.QRIS.WWW0215ID10243644800600303UMI5204549953033605802ID5910Xinn Store6013Kota Surabaya6105602726304EBE0";
        
        // Generate QRIS Otomatis Dinamis
        try {
            $qris_dinamis = generateQRIS($qris_toko_statis, (string)$total_tagihan);
            $qr_chart_url = "https://quickchart.io/qr?size=320&text=" . urlencode($qris_dinamis);
        } catch (\Throwable $e) {
            $qr_chart_url = "qris.jpg";
        }
        
        $product_name = !empty($data['produk']) ? $data['produk'] : 'Mobile Legends';
        $order_date = !empty($data['tanggal']) ? date('d M Y H:i', strtotime($data['tanggal'])) : date('d M Y H:i');
        $waktu_dibayar = !empty($data['waktu_dibayar']) ? date('d M Y H:i', strtotime($data['waktu_dibayar'])) : date('d M Y H:i');
        
        // Penentuan Step halaman:
        // Step 2: Bayar (UNPAID & belum upload bukti)
        // Step 3: Proses (Sudah upload bukti / status PROSES)
        // Step 4: Selesai (Admin sudah verifikasi / status PAID/DONE)
        if ($status_order === 'PAID' || $status_order === 'DONE' || $status_order === 'SUCCESS') {
            $current_step = 4;
        } elseif ($status_order === 'PROSES' || !empty($bukti_tf) || isset($_GET['uploaded'])) {
            $current_step = 3;
        } else {
            $current_step = 2;
        }
    }
}

// Admin Contact WA Link
$wa_admin_num = "6289518550441";
$wa_confirm_text = "Halo Admin GSS TEAM, saya ingin konfirmasi pesanan #" . $ref . " - Produk: " . $product_name . " - Total: Rp " . number_format($total_tagihan, 0, ',', '.');
$link_wa_admin = "https://wa.me/" . $wa_admin_num . "?text=" . urlencode($wa_confirm_text);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>
        <?php 
            if (!$order_found) echo "Pesanan Tidak Ditemukan - GSS TEAM";
            elseif ($current_step === 4) echo "Pesanan Selesai - #" . htmlspecialchars($ref);
            elseif ($current_step === 3) echo "Pembayaran Diterima - #" . htmlspecialchars($ref);
            else echo "Selesaikan Pembayaran - #" . htmlspecialchars($ref);
        ?>
    </title>
    <link rel="icon" type="image/jpeg" href="logo.jpg">
    
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="vendor/fontawesome/css/all.min.css?v=6.4.0">
    
    <style>
        :root {
            --bg-dark: #07110d;
            --bg-card: #10241c;
            --bg-card-inner: #091510;
            --cyan-primary: #34d399;
            --cyan-border: rgba(52, 211, 153, 0.4);
            --cyan-glow: rgba(16, 185, 129, 0.28);
            --blue-accent: #059669;
            --green-wa: #00c853;
            --green-wa-hover: #00e676;
            --text-white: #ffffff;
            --text-sub: #9fb7ad;
            --border-card: rgba(52, 211, 153, 0.22);
            --radius-main: 16px;
            --radius-inner: 12px;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            -webkit-tap-highlight-color: transparent;
        }

        body {
            background-color: var(--bg-dark);
            background-image: 
                radial-gradient(circle at 50% -20%, rgba(16, 185, 129, 0.18) 0%, transparent 60%),
                radial-gradient(circle at 100% 100%, rgba(52, 211, 153, 0.08) 0%, transparent 50%);
            font-family: 'Plus Jakarta Sans', sans-serif;
            color: var(--text-white);
            min-height: 100vh;
            padding: 24px 14px;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        /* Container Layout */
        .container {
            width: 100%;
            max-width: 900px;
            margin: 0 auto;
        }

        /* Breadcrumb / Top Title */
        .page-top-header {
            margin-bottom: 20px;
        }

        .breadcrumb {
            font-size: 0.8rem;
            color: var(--text-sub);
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .breadcrumb a {
            color: var(--text-sub);
            text-decoration: none;
        }

        .breadcrumb a:hover {
            color: var(--cyan-primary);
        }

        .status-chip-row {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 10px;
        }

        .status-chip {
            background: rgba(52, 211, 153, 0.12);
            color: var(--cyan-primary);
            border: 1px solid var(--cyan-border);
            font-size: 0.75rem;
            font-weight: 700;
            padding: 4px 12px;
            border-radius: 20px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .status-chip .dot {
            width: 7px;
            height: 7px;
            background: var(--cyan-primary);
            border-radius: 50%;
            box-shadow: 0 0 8px var(--cyan-primary);
        }

        .ref-chip {
            font-family: monospace;
            font-size: 0.8rem;
            color: var(--text-sub);
            font-weight: 600;
        }

        .page-title {
            font-size: 1.6rem;
            font-weight: 800;
            color: var(--text-white);
            letter-spacing: -0.5px;
        }

        /* Alert Banner Top (Bukti berhasil diupload) */
        .alert-banner-success {
            background: rgba(0, 200, 83, 0.1);
            border: 1px solid rgba(0, 200, 83, 0.4);
            border-radius: var(--radius-inner);
            padding: 14px 18px;
            font-size: 0.88rem;
            font-weight: 600;
            color: #69f0ae;
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
        }

        /* Progress Stepper Bar (4 Step Exact Match) */
        .stepper-card {
            background: var(--bg-card);
            border: 1px solid var(--border-card);
            border-radius: var(--radius-main);
            padding: 20px;
            margin-bottom: 24px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.4);
        }

        .stepper-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: relative;
        }

        .step-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            position: relative;
            z-index: 2;
            flex: 1;
        }

        .step-circle {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: #091510;
            border: 2px solid #173a2c;
            color: var(--text-sub);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.82rem;
            font-weight: 700;
            margin-bottom: 6px;
            transition: all 0.3s ease;
        }

        .step-item.completed .step-circle {
            background: var(--cyan-primary);
            border-color: var(--cyan-primary);
            color: #042116;
            box-shadow: 0 0 12px var(--cyan-glow);
        }

        .step-item.active .step-circle {
            background: var(--blue-accent);
            border-color: var(--cyan-primary);
            color: #ffffff;
            box-shadow: 0 0 15px var(--cyan-glow);
        }

        .step-label {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--text-sub);
        }

        .step-item.completed .step-label,
        .step-item.active .step-label {
            color: var(--text-white);
            font-weight: 700;
        }

        /* Connecting Line between steps */
        .stepper-line-track {
            position: absolute;
            top: 16px;
            left: 12%;
            right: 12%;
            height: 2px;
            background: #173a2c;
            z-index: 1;
        }

        .stepper-line-fill {
            height: 100%;
            background: var(--cyan-primary);
            transition: width 0.4s ease;
        }

        /* Tab Switcher Metode Pembayaran */
        .tab-btn-method {
            background: var(--bg-card-inner);
            border: 1px solid var(--border-card);
            color: var(--text-sub);
            padding: 12px;
            border-radius: var(--radius-inner);
            font-size: 0.85rem;
            font-weight: 700;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.25s ease;
        }

        .tab-btn-method:hover {
            color: var(--text-white);
            border-color: var(--cyan-primary);
        }

        .tab-btn-method.active {
            background: linear-gradient(90deg, #34d399, #059669);
            color: #042116;
            border-color: var(--cyan-primary);
            box-shadow: 0 4px 15px rgba(16, 185, 129, 0.3);
        }

        /* Grid 2 Column (Left Content, Right Ringkasan) */
        .grid-layout {
            display: grid;
            grid-template-columns: 1.4fr 1fr;
            gap: 20px;
        }

        @media (max-width: 768px) {
            .grid-layout {
                grid-template-columns: 1fr;
            }
        }

        /* Main Card Box */
        .card-box {
            background: var(--bg-card);
            border: 1px solid var(--border-card);
            border-radius: var(--radius-main);
            padding: 22px;
            margin-bottom: 20px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.4);
        }

        .card-box-title {
            font-size: 1rem;
            font-weight: 700;
            color: var(--text-white);
            margin-bottom: 18px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-box-title i {
            color: var(--cyan-primary);
        }

        /* QRIS Viewport & Details */
        .qris-center-wrap {
            text-align: center;
        }

        .qr-frame {
            background: #ffffff;
            border-radius: 14px;
            padding: 14px;
            display: inline-block;
            margin: 0 auto 12px auto;
            box-shadow: 0 6px 20px rgba(0,0,0,0.5);
        }

        .qr-frame img {
            width: 220px;
            height: 220px;
            display: block;
            margin: 0 auto;
        }

        .qr-store-name {
            font-size: 0.78rem;
            color: var(--text-sub);
            margin-bottom: 14px;
        }

        .qr-store-name strong {
            color: var(--text-white);
        }

        /* Total Pay Box (Big Cyan Banner) */
        .total-pay-box {
            background: rgba(16, 185, 129, 0.12);
            border: 1.5px solid var(--cyan-primary);
            border-radius: var(--radius-inner);
            padding: 16px;
            text-align: center;
            margin-bottom: 18px;
            box-shadow: inset 0 0 15px rgba(52, 211, 153, 0.1);
        }

        .total-pay-label {
            font-size: 0.72rem;
            font-weight: 800;
            color: var(--cyan-primary);
            letter-spacing: 1.5px;
            text-transform: uppercase;
            margin-bottom: 4px;
        }

        .total-pay-amount {
            font-size: 1.85rem;
            font-weight: 800;
            color: var(--text-white);
        }

        /* Instructions Box */
        .instructions-box {
            background: var(--bg-card-inner);
            border-radius: var(--radius-inner);
            padding: 14px 16px;
            font-size: 0.78rem;
            color: var(--text-sub);
            line-height: 1.6;
            border: 1px solid rgba(255, 255, 255, 0.05);
        }

        .instructions-box strong {
            color: var(--text-white);
            display: block;
            margin-bottom: 8px;
            font-size: 0.8rem;
            letter-spacing: 0.5px;
        }

        .instructions-box ol {
            padding-left: 18px;
        }

        .instructions-box li {
            margin-bottom: 4px;
        }

        /* Upload Form Controls */
        .form-label {
            font-size: 0.82rem;
            font-weight: 700;
            color: var(--text-white);
            margin-bottom: 8px;
            display: block;
        }

        .file-input-wrapper {
            background: var(--bg-card-inner);
            border: 1px dashed var(--cyan-border);
            border-radius: var(--radius-inner);
            padding: 12px 14px;
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            transition: all 0.25s ease;
            position: relative;
        }

        .file-input-wrapper:hover {
            border-color: var(--cyan-primary);
            background: rgba(52, 211, 153, 0.05);
        }

        .file-input-real {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
        }

        .btn-choose-file {
            background: #173a2c;
            color: var(--text-white);
            font-size: 0.78rem;
            font-weight: 700;
            padding: 8px 14px;
            border-radius: 6px;
            pointer-events: none;
            white-space: nowrap;
        }

        .file-chosen-text {
            font-size: 0.8rem;
            color: var(--text-sub);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .btn-submit-proof {
            width: 100%;
            background: linear-gradient(90deg, #34d399, #059669);
            color: #042116;
            border: none;
            padding: 14px;
            border-radius: var(--radius-inner);
            font-size: 0.95rem;
            font-weight: 800;
            letter-spacing: 0.5px;
            cursor: pointer;
            margin-top: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            box-shadow: 0 4px 18px rgba(16, 185, 129, 0.35);
            transition: all 0.25s ease;
        }

        .btn-submit-proof:hover {
            filter: brightness(1.15);
            transform: translateY(-1px);
        }

        /* Display Uploaded Image in Step 3 / 4 */
        .proof-display-card {
            background: var(--bg-card-inner);
            border: 1px solid var(--border-card);
            border-radius: var(--radius-inner);
            padding: 16px;
            text-align: center;
            margin-top: 14px;
        }

        .proof-img {
            max-width: 100%;
            max-height: 380px;
            border-radius: 8px;
            border: 1px solid var(--cyan-border);
            object-fit: contain;
            box-shadow: 0 4px 20px rgba(0,0,0,0.5);
        }

        /* Right Side Summary Card */
        .summary-card {
            background: var(--bg-card);
            border: 1px solid var(--border-card);
            border-radius: var(--radius-main);
            padding: 22px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.4);
        }

        .summary-title {
            font-size: 1rem;
            font-weight: 700;
            color: var(--text-white);
            margin-bottom: 16px;
            padding-bottom: 12px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 7px 0;
            font-size: 0.82rem;
        }

        .summary-label {
            color: var(--text-sub);
        }

        .summary-value {
            color: var(--text-white);
            font-weight: 600;
            text-align: right;
        }

        .summary-total-row {
            margin-top: 14px;
            padding-top: 14px;
            border-top: 1px dashed rgba(255, 255, 255, 0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .total-cyan-text {
            font-size: 1.35rem;
            font-weight: 800;
            color: var(--cyan-primary);
        }

        /* Green WhatsApp Action Button */
        .btn-wa-green {
            width: 100%;
            background: var(--green-wa);
            color: #ffffff;
            font-weight: 800;
            font-size: 0.9rem;
            padding: 14px;
            border-radius: var(--radius-inner);
            text-decoration: none;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: 16px;
            box-shadow: 0 4px 18px rgba(0, 200, 83, 0.35);
            transition: all 0.25s ease;
        }

        .btn-wa-green:hover {
            background: var(--green-wa-hover);
            transform: translateY(-1px);
        }

        /* Security Card (Aman & Terpercaya) */
        .security-card {
            background: var(--bg-card-inner);
            border: 1px solid var(--border-card);
            border-radius: var(--radius-inner);
            padding: 14px 16px;
            margin-top: 16px;
            font-size: 0.78rem;
        }

        .security-title {
            color: var(--text-white);
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 6px;
            margin-bottom: 4px;
        }

        .security-desc {
            color: var(--text-sub);
            line-height: 1.4;
            font-size: 0.74rem;
        }

        /* Back to Home Link Footer */
        .btn-back-home {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: var(--text-sub);
            font-size: 0.82rem;
            font-weight: 600;
            text-decoration: none;
            margin-top: 24px;
            transition: color 0.2s;
        }

        .btn-back-home:hover {
            color: var(--cyan-primary);
        }

        /* Error Screen */
        .error-box {
            text-align: center;
            padding: 40px 20px;
        }
    </style>
</head>
<body>

<div class="container">

    <?php if (!$order_found): ?>

        <?php if ($db_offline): ?>
            <!-- Mode Offline (Tanpa Database): QRIS Statis Tetap Muncul -->
            <?php
            $qris_toko_statis = "00020101021126570011ID.DANA.WWW011893600915380519083602098051908360303UMI51440014ID.CO.QRIS.WWW0215ID10243644800600303UMI5204549953033605802ID5910Xinn Store6013Kota Surabaya6105602726304EBE0";
            $offline_total = 50000;
            try {
                $qris_dinamis_offline = generateQRIS($qris_toko_statis, (string) $offline_total);
                $qr_chart_url_offline = "https://quickchart.io/qr?size=320&text=" . urlencode($qris_dinamis_offline);
            } catch (\Throwable $e) {
                $qr_chart_url_offline = "qris.jpg";
            }
            $ref_offline = htmlspecialchars($ref ?: 'OFFLINE-' . time());
            ?>
            <div class="card-box error-box">
                <i class="fa-solid fa-qrcode" style="font-size: 3rem; color: #34d399; margin-bottom: 14px;"></i>
                <h2 style="font-size: 1.3rem; margin-bottom: 10px;">Mode Offline - Bayar QRIS</h2>
                <p style="font-size: 0.85rem; color: var(--text-sub); margin-bottom: 20px;">
                    Database tidak tersedia. Silakan scan QRIS statis di bawah untuk pembayaran.
                </p>
                <div class="qris-center-wrap">
                    <div class="qr-frame">
                        <img src="<?php echo htmlspecialchars($qr_chart_url_offline); ?>" onerror="this.onerror=null;this.src='qris.jpg';" alt="QRIS Offline">
                    </div>
                    <div class="qr-store-name">
                        QRIS DANA &bull; <strong>Xinn Store (Offline)</strong>
                    </div>
                </div>
                <div class="total-pay-box">
                    <div class="total-pay-label">NOMINAL</div>
                    <div class="total-pay-amount">Rp <?php echo number_format($offline_total, 0, ',', '.'); ?></div>
                </div>
                <div class="instructions-box">
                    <strong>CARA BAYAR OFFLINE:</strong>
                    <ol>
                        <li>Scan QRIS di atas dengan DANA/e-wallet/mobile banking.</li>
                        <li>Transfer sesuai nominal, lalu kirim bukti ke admin via WhatsApp.</li>
                    </ol>
                </div>
                <a href="<?php echo htmlspecialchars($link_wa_admin, ENT_QUOTES, 'UTF-8'); ?>" class="btn-wa-green" style="display: inline-flex; width: auto; padding: 12px 24px; margin-top: 14px;">
                    <i class="fa-brands fa-whatsapp"></i> Konfirmasi ke Admin WA
                </a>
                <a href="index.php" class="btn-back-home" style="margin-top: 10px; display: inline-flex; width: auto;">
                    <i class="fa-solid fa-arrow-left"></i> Kembali ke Beranda
                </a>
            </div>
        <?php else: ?>
            <!-- Transaksi Tidak Ditemukan -->
            <div class="card-box error-box">
                <i class="fa-solid fa-triangle-exclamation" style="font-size: 3rem; color: #f59e0b; margin-bottom: 14px;"></i>
                <h2 style="font-size: 1.3rem; margin-bottom: 10px;">Transaksi Tidak Ditemukan</h2>
                <p style="font-size: 0.85rem; color: var(--text-sub); margin-bottom: 20px;">
                    Tautan pembayaran ini tidak valid atau telah kedaluwarsa. Silakan lakukan pemesanan ulang di halaman utama.
                </p>
                <a href="index.php" class="btn-wa-green" style="display: inline-flex; width: auto; padding: 12px 24px;">
                    <i class="fa-solid fa-arrow-left"></i> Kembali ke Beranda
                </a>
            </div>
        <?php endif; ?>

    <?php else: ?>

        <!-- Top Header & Breadcrumb -->
        <div class="page-top-header">
            <?php if ($current_step >= 3): ?>
                <div class="breadcrumb">
                    <a href="index.php">Beranda</a> / <span>Cek Pesanan</span> / <span>#<?php echo htmlspecialchars($ref); ?></span>
                </div>
                <div class="status-chip-row">
                    <div class="status-chip">
                        <span class="dot"></span>
                        <span><?php echo ($current_step === 4) ? 'Pesanan Selesai' : 'Pembayaran Diterima'; ?></span>
                    </div>
                    <span class="ref-chip">#<?php echo htmlspecialchars($ref); ?></span>
                </div>
                <h1 class="page-title"><?php echo ($current_step === 4) ? 'Pesanan Selesai' : 'Pembayaran Diterima'; ?></h1>
            <?php else: ?>
                <h1 class="page-title">Selesaikan Pembayaran</h1>
            <?php endif; ?>
        </div>

        <!-- Alert Banner jika Step 3 / Step 4 -->
        <?php if ($current_step === 3): ?>
            <div class="alert-banner-success">
                <i class="fa-solid fa-circle-check" style="font-size: 1.2rem;"></i>
                <span>Bukti pembayaran berhasil diupload. Pesananmu sedang diverifikasi.</span>
            </div>
        <?php elseif ($current_step === 4): ?>
            <div class="alert-banner-success" style="background: rgba(0, 200, 83, 0.15); color: #00e676;">
                <i class="fa-solid fa-circle-check" style="font-size: 1.2rem;"></i>
                <span>Pembayaran telah diverifikasi oleh Admin. Transaksi Selesai!</span>
            </div>
        <?php endif; ?>

        <!-- Horizontal Stepper Progress Bar (4 Step Exact Match) -->
        <div class="stepper-card">
            <div class="stepper-bar">
                <div class="stepper-line-track">
                    <div class="stepper-line-fill" style="width: <?php echo ($current_step == 2 ? '33%' : ($current_step == 3 ? '66%' : '100%')); ?>;"></div>
                </div>

                <!-- Step 1: Order -->
                <div class="step-item completed">
                    <div class="step-circle"><i class="fa-solid fa-check"></i></div>
                    <span class="step-label">Order</span>
                </div>

                <!-- Step 2: Bayar -->
                <div class="step-item <?php echo ($current_step > 2 ? 'completed' : ($current_step == 2 ? 'active' : '')); ?>">
                    <div class="step-circle">
                        <?php echo ($current_step > 2 ? '<i class="fa-solid fa-check"></i>' : '2'); ?>
                    </div>
                    <span class="step-label">Bayar</span>
                </div>

                <!-- Step 3: Proses -->
                <div class="step-item <?php echo ($current_step > 3 ? 'completed' : ($current_step == 3 ? 'active' : '')); ?>">
                    <div class="step-circle">
                        <?php echo ($current_step > 3 ? '<i class="fa-solid fa-check"></i>' : '3'); ?>
                    </div>
                    <span class="step-label">Proses</span>
                </div>

                <!-- Step 4: Selesai -->
                <div class="step-item <?php echo ($current_step == 4 ? 'active completed' : ''); ?>">
                    <div class="step-circle">
                        <?php echo ($current_step == 4 ? '<i class="fa-solid fa-check"></i>' : '4'); ?>
                    </div>
                    <span class="step-label">Selesai</span>
                </div>
            </div>
        </div>

        <!-- Layout Grid 2 Kolom -->
        <div class="grid-layout">
            
            <!-- Kolom Kiri: Form / Status Pembayaran -->
            <div>

                <?php if ($current_step === 2): ?>

                    <!-- STEP 2: SCAN QRIS / TRANSFER DANA & UPLOAD BUKTI -->

                    <!-- Tab Switcher Metode Pembayaran -->
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 16px;">
                        <button type="button" class="tab-btn-method active" id="tab-btn-qris" onclick="switchPayMethod('qris')">
                            <i class="fa-solid fa-qrcode"></i> QRIS DANA
                        </button>
                        <button type="button" class="tab-btn-method" id="tab-btn-dana" onclick="switchPayMethod('dana')">
                            <i class="fa-solid fa-wallet"></i> No. DANA
                        </button>
                    </div>

                    <!-- Box (1A) Scan QRIS DANA untuk Bayar -->
                    <div class="card-box" id="pay-area-qris">
                        <div class="card-box-title">
                            <i class="fa-solid fa-qrcode"></i>
                            <span>(1) Scan QRIS DANA untuk Bayar</span>
                        </div>

                        <div class="qris-center-wrap">
                            <div class="qr-frame">
                                <img src="<?php echo htmlspecialchars($qr_chart_url); ?>" onerror="this.onerror=null;this.src='qris.jpg';" alt="QRIS DANA">
                            </div>
                            <div class="qr-store-name">
                                QRIS DANA &bull; <strong>Xinn Store</strong>
                            </div>
                        </div>

                        <div class="total-pay-box">
                            <div class="total-pay-label">TOTAL BAYAR</div>
                            <div class="total-pay-amount">Rp <?php echo number_format($total_tagihan, 0, ',', '.'); ?></div>
                            <button type="button" onclick="copyText('<?php echo $total_tagihan; ?>', 'Nominal Tagihan Tersalin!')" style="background: rgba(52, 211, 153, 0.15); border: 1px solid var(--cyan-primary); color: var(--cyan-primary); padding: 6px 14px; border-radius: 6px; font-size: 0.78rem; font-weight: 700; cursor: pointer; margin-top: 8px;">
                                <i class="fa-regular fa-copy"></i> Salin Nominal
                            </button>
                        </div>

                        <div class="instructions-box">
                            <strong>INSTRUKSI PEMBAYARAN QRIS DANA:</strong>
                            <ol>
                                <li>Scan kode QRIS DANA di atas dengan aplikasi DANA, e-wallet lain, atau mobile banking.</li>
                                <li>Pastikan nominal sesuai (jangan diubah).</li>
                                <li>Upload bukti transfer di bawah.</li>
                                <li>Pesanan akan diproses 5–15 menit setelah verifikasi.</li>
                            </ol>
                        </div>
                    </div>

                    <!-- Box (1B) Transfer No. DANA Direct -->
                    <div class="card-box" id="pay-area-dana" style="display: none;">
                        <div class="card-box-title">
                            <i class="fa-solid fa-wallet" style="color: #118eea;"></i>
                            <span>(1) Transfer via No. DANA</span>
                        </div>

                        <div style="background: linear-gradient(135deg, rgba(17, 142, 234, 0.15), rgba(0, 119, 255, 0.05)); border: 1.5px solid rgba(17, 142, 234, 0.5); border-radius: var(--radius-inner); padding: 18px; text-align: center; margin-bottom: 16px;">
                            <div style="font-size: 0.78rem; font-weight: 700; color: var(--text-sub); margin-bottom: 6px; letter-spacing: 1px;">NOMOR DANA TUJUAN:</div>
                            <div style="font-family: monospace; font-size: 1.7rem; font-weight: 800; color: #118eea; letter-spacing: 2px; margin-bottom: 12px; user-select: all;">
                                085151629006
                            </div>
                            <button type="button" onclick="copyText('085151629006', 'Nomor DANA 085151629006 Tersalin!')" style="width: 100%; background: #118eea; color: #ffffff; border: none; padding: 13px; border-radius: 8px; font-weight: 800; font-size: 0.9rem; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; box-shadow: 0 4px 14px rgba(17, 142, 234, 0.4);">
                                <i class="fa-regular fa-copy"></i> Salin Nomor DANA (085151629006)
                            </button>
                        </div>

                        <div class="total-pay-box" style="border-color: #118eea; background: rgba(17, 142, 234, 0.1);">
                            <div class="total-pay-label" style="color: #118eea;">NOMINAL TRANSFER WAJIB</div>
                            <div class="total-pay-amount">Rp <?php echo number_format($total_tagihan, 0, ',', '.'); ?></div>
                            <button type="button" onclick="copyText('<?php echo $total_tagihan; ?>', 'Nominal Transfer Tersalin!')" style="background: rgba(17, 142, 234, 0.2); border: 1px solid #118eea; color: #118eea; padding: 6px 14px; border-radius: 6px; font-size: 0.78rem; font-weight: 700; cursor: pointer; margin-top: 8px;">
                                <i class="fa-regular fa-copy"></i> Salin Nominal
                            </button>
                        </div>

                        <div class="instructions-box" style="border-left: 3px solid #118eea;">
                            <strong>INSTRUKSI TRANSFER DANA:</strong>
                            <ol>
                                <li>Buka aplikasi DANA di smartphone Anda.</li>
                                <li>Pilih menu <strong>Kirim / Transfer</strong> ke nomor: <strong style="color: #118eea;">085151629006</strong>.</li>
                                <li>Masukkan nominal transfer pas: <strong style="color: #118eea;">Rp <?php echo number_format($total_tagihan, 0, ',', '.'); ?></strong>.</li>
                                <li>Screenshot bukti transfer & upload pada form di bawah.</li>
                            </ol>
                        </div>
                    </div>

                    <!-- Box (2) Upload Bukti Pembayaran -->
                    <div class="card-box">
                        <div class="card-box-title">
                            <i class="fa-solid fa-upload"></i>
                            <span>(2) Upload Bukti Pembayaran</span>
                        </div>

                        <form action="kirim_telegram.php" method="POST" enctype="multipart/form-data" onsubmit="const btn=this.querySelector('.btn-submit-proof'); if(btn){btn.disabled=true; btn.innerHTML='<i class=\'fa-solid fa-spinner fa-spin\'></i> MENGIRIM BUKTI...';}">
                            <input type="hidden" name="ref" value="<?php echo htmlspecialchars($ref); ?>">
                            <input type="hidden" name="total_bayar" value="<?php echo $total_tagihan; ?>">
                            <input type="hidden" name="produk_fallback" value="<?php echo htmlspecialchars($product_name); ?>">
                            <input type="hidden" id="input_metode" name="metode_pembayaran" value="QRIS DANA">

                            <div style="margin-bottom: 14px;">
                                <label class="form-label" for="wa_buyer">Nomor WhatsApp Aktif *</label>
                                <input type="tel" 
                                       id="wa_buyer" 
                                       name="wa_buyer" 
                                       value="<?php echo htmlspecialchars($wa_buyer); ?>" 
                                       placeholder="081234567890" 
                                       required
                                       style="width: 100%; padding: 12px 14px; background: var(--bg-card-inner); border: 1px solid var(--border-card); border-radius: var(--radius-inner); color: #fff; font-size: 0.88rem; outline: none;">
                            </div>

                            <div>
                                <label class="form-label">Foto Bukti Transfer *</label>
                                <div class="file-input-wrapper">
                                    <input type="file" 
                                           name="bukti_tf" 
                                           class="file-input-real" 
                                           accept="image/*" 
                                           required 
                                           onchange="updateFileName(this)">
                                    <span class="btn-choose-file">Choose File</span>
                                    <span class="file-chosen-text" id="file-name-text">No file chosen</span>
                                </div>
                            </div>

                            <button type="submit" class="btn-submit-proof">
                                <i class="fa-solid fa-circle-info"></i> KIRIM BUKTI
                            </button>
                        </form>
                    </div>

                <?php elseif ($current_step === 3): ?>

                    <!-- STEP 3: PESANAN SEDANG DIPROSES (POTO 2) -->
                    <div class="card-box">
                        <div class="card-box-title">
                            <i class="fa-solid fa-gear fa-spin" style="color: var(--cyan-primary);"></i>
                            <span>Pesanan sedang diproses</span>
                        </div>
                        <p style="font-size: 0.85rem; color: var(--text-sub); margin-bottom: 16px; line-height: 1.6;">
                            Bukti pembayaran sudah diterima. Bukti sedang dicek admin, mohon cek nomor WhatsApp yang Anda isikan ini: <strong style="color: var(--cyan-primary); font-size: 0.95rem; font-family: monospace; letter-spacing: 0.5px;"><?php echo !empty($wa_buyer) ? htmlspecialchars($wa_buyer) : 'Nomor WA'; ?></strong>
                        </p>

                        <!-- Display Produk Pilihan Buyer -->
                        <div style="background: var(--bg-card-inner); border: 1px solid var(--border-card); border-radius: var(--radius-inner); padding: 12px 16px; margin-bottom: 18px; display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;">
                            <span style="font-size: 0.82rem; color: var(--text-sub); font-weight: 600; display: flex; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-box-open" style="color: var(--cyan-primary);"></i> Produk Dipilih:
                            </span>
                            <strong style="font-size: 0.92rem; color: #ffffff; font-weight: 700;"><?php echo htmlspecialchars($product_name); ?></strong>
                        </div>

                        <div style="font-size: 0.78rem; font-weight: 700; color: var(--text-white); margin-bottom: 8px; letter-spacing: 0.5px;">
                            BUKTI PEMBAYARAN
                        </div>

                        <div class="proof-display-card">
                            <?php if (!empty($bukti_tf) && file_exists('uploads/' . $bukti_tf)): ?>
                                <img src="uploads/<?php echo htmlspecialchars($bukti_tf); ?>" class="proof-img" alt="Bukti Transfer Buyer">
                            <?php else: ?>
                                <div style="padding: 30px; color: var(--text-sub); font-size: 0.85rem;">
                                    <i class="fa-solid fa-image" style="font-size: 2rem; margin-bottom: 8px; display: block; color: var(--cyan-primary);"></i>
                                    Bukti Pembayaran Berhasil Diterima
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                <?php elseif ($current_step === 4): ?>

                    <!-- STEP 4: PESANAN SELESAI -->
                    <div class="card-box">
                        <div class="card-box-title">
                            <i class="fa-solid fa-circle-check" style="color: #00c853;"></i>
                            <span>Pesanan Telah Selesai</span>
                        </div>
                        <p style="font-size: 0.85rem; color: var(--text-sub); margin-bottom: 16px; line-height: 1.5;">
                            Bukti pembayaran telah diverifikasi dan disetujui oleh admin. Terima kasih telah berbelanja di <strong>GSS TEAM</strong>.
                        </p>

                        <!-- Display Produk Pilihan Buyer -->
                        <div style="background: var(--bg-card-inner); border: 1px solid var(--border-card); border-radius: var(--radius-inner); padding: 12px 16px; margin-bottom: 18px; display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;">
                            <span style="font-size: 0.82rem; color: var(--text-sub); font-weight: 600; display: flex; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-box-open" style="color: #00c853;"></i> Produk Dipilih:
                            </span>
                            <strong style="font-size: 0.92rem; color: #ffffff; font-weight: 700;"><?php echo htmlspecialchars($product_name); ?></strong>
                        </div>

                        <div style="font-size: 0.78rem; font-weight: 700; color: var(--text-white); margin-bottom: 8px; letter-spacing: 0.5px;">
                            BUKTI PEMBAYARAN TERDIVERIFIKASI
                        </div>

                        <div class="proof-display-card">
                            <?php if (!empty($bukti_tf) && file_exists('uploads/' . $bukti_tf)): ?>
                                <img src="uploads/<?php echo htmlspecialchars($bukti_tf); ?>" class="proof-img" alt="Bukti Transfer Verified">
                            <?php else: ?>
                                <div style="padding: 20px; color: #00c853; font-weight: 700;">
                                    <i class="fa-solid fa-shield-halved" style="font-size: 2rem; margin-bottom: 8px; display: block;"></i>
                                    PEMBAYARAN TERVERIFIKASI
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                <?php endif; ?>

                <a href="index.php" class="btn-back-home">
                    <i class="fa-solid fa-arrow-left"></i> Kembali ke Beranda
                </a>

            </div>

            <!-- Kolom Kanan: Info Keamanan -->
            <div>
                <!-- Security Card -->
                <div class="security-card" style="margin-top: 0;">
                    <div class="security-title">
                        <i class="fa-solid fa-shield-halved" style="color: var(--cyan-primary);"></i>
                        <span>Aman & Terpercaya</span>
                    </div>
                    <div class="security-desc">
                        Pembayaran via QRIS DANA atau No. DANA resmi. Pesanan diproses otomatis setelah bukti diverifikasi admin.
                    </div>
                </div>
            </div>

        </div>

    <?php endif; ?>

</div>

<script>
    function switchPayMethod(method) {
        const qrisArea = document.getElementById('pay-area-qris');
        const danaArea = document.getElementById('pay-area-dana');
        const btnQris = document.getElementById('tab-btn-qris');
        const btnDana = document.getElementById('tab-btn-dana');
        const inputMetode = document.getElementById('input_metode');

        if (method === 'dana') {
            if (qrisArea) qrisArea.style.display = 'none';
            if (danaArea) danaArea.style.display = 'block';
            if (btnQris) btnQris.classList.remove('active');
            if (btnDana) btnDana.classList.add('active');
            if (inputMetode) inputMetode.value = 'No. DANA (085151629006)';
        } else {
            if (qrisArea) qrisArea.style.display = 'block';
            if (danaArea) danaArea.style.display = 'none';
            if (btnQris) btnQris.classList.add('active');
            if (btnDana) btnDana.classList.remove('active');
            if (inputMetode) inputMetode.value = 'QRIS DANA';
        }
    }

    function copyText(text, message) {
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(() => {
                showToast(message || 'Berhasil Disalin!');
            }).catch(() => fallbackCopy(text, message));
        } else {
            fallbackCopy(text, message);
        }
    }

    function fallbackCopy(text, message) {
        const temp = document.createElement('textarea');
        temp.value = text;
        temp.style.position = 'fixed';
        temp.style.opacity = '0';
        document.body.appendChild(temp);
        temp.select();
        try {
            document.execCommand('copy');
            showToast(message || 'Berhasil Disalin!');
        } catch (e) {
            alert('Hasil Salin: ' + text);
        }
        document.body.removeChild(temp);
    }

    function showToast(msg) {
        let t = document.getElementById('copy-toast');
        if (!t) {
            t = document.createElement('div');
            t.id = 'copy-toast';
            t.style.cssText = 'position:fixed; bottom:24px; left:50%; transform:translateX(-50%); background:#00c853; color:#ffffff; padding:10px 22px; border-radius:30px; font-size:0.85rem; font-weight:800; z-index:99999; box-shadow:0 6px 20px rgba(0,200,83,0.5); opacity:0; transition:all 0.3s ease; pointer-events:none; font-family:sans-serif;';
            document.body.appendChild(t);
        }
        t.innerText = '✅ ' + msg;
        t.style.opacity = '1';
        t.style.transform = 'translateX(-50%) translateY(-10px)';
        setTimeout(() => {
            t.style.opacity = '0';
            t.style.transform = 'translateX(-50%) translateY(0)';
        }, 2200);
    }

    function updateFileName(input) {
        const textEl = document.getElementById('file-name-text');
        if (input.files && input.files[0]) {
            textEl.innerText = input.files[0].name;
            textEl.style.color = '#34d399';
        } else {
            textEl.innerText = 'No file chosen';
            textEl.style.color = 'var(--text-sub)';
        }
    }

    // Auto-polling status pesanan secara Real-Time via cek_status.php
    <?php if ($order_found): ?>
    <?php
    $pending_relay_tb = null;
    $relay_url_tb = isset($tg_relay_url) ? trim((string)$tg_relay_url) : '';
    if ($relay_url_tb !== '' && $current_step >= 3 && !empty($ref)) {
        if (isset($_SESSION['pending_tg_relay'][$ref])) {
            $pending_relay_tb = $_SESSION['pending_tg_relay'][$ref];
        } else {
            $safe_ref_tb = preg_replace('/[^a-zA-Z0-9_-]/', '', $ref);
            if ($safe_ref_tb !== '') {
                $from_file_tb = gss_load_json('pending_tg_' . $safe_ref_tb . '.json');
                if (!empty($from_file_tb['ref'])) {
                    $pending_relay_tb = $from_file_tb;
                }
            }
        }
    }
    ?>
    <?php if ($pending_relay_tb && $relay_url_tb !== ''): ?>
    (async function relayPendingFromOrderPage() {
        const relayUrl = <?php echo json_encode($relay_url_tb); ?>;
        const payload = <?php echo json_encode($pending_relay_tb); ?>;
        try {
            const form = new FormData();
            form.append('ref', payload.ref || '');
            form.append('produk', payload.produk || '');
            form.append('metode', payload.metode || '');
            form.append('harga_format', payload.harga_format || '');
            form.append('wa', payload.wa || '');
            form.append('pendapatan', payload.pendapatan || '');
            form.append('is_malaysia', payload.is_malaysia || '0');
            form.append('proof_url', payload.proof_url || '');
            if (payload.proof_file) {
                try {
                    const imgRes = await fetch('uploads/' + encodeURIComponent(payload.proof_file));
                    if (imgRes.ok) {
                        const blob = await imgRes.blob();
                        form.append('photo', blob, payload.proof_file);
                    }
                } catch (e) {}
            }
            const tgRes = await fetch(relayUrl, { method: 'POST', body: form });
            const tgJson = await tgRes.json().catch(() => null);
            if (tgJson && tgJson.ok) {
                fetch('cek_status.php?mark_tg_sent=1&ref=' + encodeURIComponent(payload.ref)).catch(() => {});
            }
        } catch (err) {}
    })();
    <?php endif; ?>
    (function initRealtimeCheck() {
        const ref = <?php echo json_encode($ref, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const currentStep = <?php echo (int)$current_step; ?>;
        if (!ref) return;

        setInterval(function() {
            fetch('cek_status.php?ref=' + encodeURIComponent(ref))
            .then(res => res.json())
            .then(data => {
                if (!data || data.status === 'error') return;

                // Jika status di DB berubah menjadi PAID (disetujui admin), reload otomatis ke Step 4 (Selesai)
                if ((data.status === 'PAID' || data.is_paid) && currentStep < 4) {
                    window.location.reload();
                } 
                // Jika status di DB berubah menjadi PROSES (setelah upload), reload otomatis ke Step 3
                else if ((data.status === 'PROSES' || data.is_proses) && currentStep < 3) {
                    window.location.reload();
                }
            })
            .catch(() => {});
        }, 3000); // Poll setiap 3 detik
    })();
    <?php endif; ?>
</script>

</body>
</html>