<?php
/**
 * Konfigurasi Keamanan Sisi Server - GSS TEAM STORE
 * JANGAN letakkan file ini atau nilainya ke JavaScript publik.
 */
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

// Hash password admin (mendukung format pbkdf2_sha256 atau PHP password_hash() bcrypt/argon2).
// Untuk mengganti password lewat PHP CLI: php -r "echo password_hash('PasswordBaruAnda', PASSWORD_DEFAULT);"
define('GSS_ADMIN_PASS_HASH', 'pbkdf2_sha256:100000:d95bc9ebbfd1dcbb68b41277096e661d:ca0854266b228d4b0f3a6c623800bed9428318b9ec85880e8c722404695d5e4d');

// URL Bot Telegram Cloudflare Worker (disimpan di server, bukan di config.js publik)
define('GSS_TELEGRAM_WORKER_URL', 'https://gss-telegram.muhamadsakti619.workers.dev/');

// Opsional: isi token rahasia yang sama dengan header X-Worker-Secret di Cloudflare Worker Anda
define('GSS_TELEGRAM_WORKER_SECRET', '');

// Set true HANYA jika hosting Anda berada di belakang Cloudflare proxy dan direct origin IP sudah diblokir
define('GSS_TRUST_CLOUDFLARE', false);

// Opsional: isi nama cloud Cloudinary jika diaktifkan, agar cloud_url hanya menerima domain Cloudinary resmi Anda
define('GSS_ALLOWED_CLOUDINARY_CLOUD', '');
