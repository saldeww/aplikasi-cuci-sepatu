<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../functions/helper.php';

/**
 * Redirect ke halaman pesanan dengan pesan flash opsional.
 */
function redirectPesanan(string $message = '', int $pesananId = 0): never
{
    if ($message !== '') {
        $_SESSION['flash_pesanan'] = $message;
    }

    $target = '../pesanan.php';
    if ($pesananId > 0) {
        $target .= '#pesanan-' . $pesananId;
    }

    header('Location: ' . $target);
    exit;
}

/**
 * Redirect ke halaman login.
 */
function redirectLogin(): never
{
    header('Location: ../login.php');
    exit;
}

// Hanya proses request POST
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    redirectPesanan();
}

// Pastikan pengguna sudah login
if (empty($_SESSION['user_id'])) {
    redirectLogin();
}

$userId = (int) $_SESSION['user_id'];

// Validasi token CSRF
$csrfSession = $_SESSION['csrf_review'] ?? '';
$csrfPost    = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrfSession) ||
    !is_string($csrfPost) ||
    $csrfSession === '' ||
    !hash_equals($csrfSession, $csrfPost)
) {
    redirectPesanan('Sesi tidak valid atau kedaluwarsa. Silakan muat ulang halaman.');
}

// Ambil dan validasi input form
$pesananId = filter_input(INPUT_POST, 'pesanan_id', FILTER_VALIDATE_INT) ?: 0;
$rating    = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT) ?: 0;
$komentar  = trim((string) ($_POST['komentar'] ?? ''));

if ($pesananId <= 0) {
    redirectPesanan('Pesanan tidak valid.');
}

if ($rating < 1 || $rating > 5) {
    redirectPesanan('Silakan pilih rating antara 1 sampai 5 bintang.', $pesananId);
}

if (mb_strlen($komentar, 'UTF-8') > 1000) {
    redirectPesanan('Komentar maksimal 1000 karakter.', $pesananId);
}

$komentarDb = $komentar !== '' ? $komentar : null;

if (!isset($conn) || !($conn instanceof mysqli)) {
    error_log('Review handler error: koneksi database tidak tersedia.');
    redirectPesanan('Terjadi gangguan koneksi database. Silakan coba lagi.', $pesananId);
}

try {
    // Cek kepemilikan dan kelayakan pesanan untuk direview
    $stmt = $conn->prepare("
        SELECT id, status_pesanan, status_pembayaran
        FROM pesanan
        WHERE id = ? AND user_id = ?
        LIMIT 1
    ");
    $stmt->bind_param('ii', $pesananId, $userId);
    $stmt->execute();
    $pesanan = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$pesanan) {
        redirectPesanan('Pesanan tidak ditemukan atau bukan milik akun kamu.');
    }

    $statusPesanan    = strtolower(trim((string) ($pesanan['status_pesanan'] ?? '')));
    $statusPembayaran = strtolower(trim((string) ($pesanan['status_pembayaran'] ?? '')));

    if ($statusPesanan !== 'selesai') {
        redirectPesanan('Review hanya dapat diberikan setelah pesanan selesai.', $pesananId);
    }

    if ($statusPembayaran !== 'paid') {
        redirectPesanan('Review hanya dapat diberikan untuk pesanan yang sudah lunas.', $pesananId);
    }

    // Simpan review (unik per pesanan_id lewat constraint UNIQUE di database)
    $stmt = $conn->prepare("
        INSERT INTO reviews (pesanan_id, customer_id, rating, komentar, created_at)
        VALUES (?, ?, ?, ?, NOW())
    ");
    $stmt->bind_param('iiis', $pesananId, $userId, $rating, $komentarDb);
    $stmt->execute();
    $stmt->close();

    // Rotasi token CSRF setelah submit sukses
    $_SESSION['csrf_review'] = bin2hex(random_bytes(32));

    redirectPesanan('Terima kasih! Review kamu berhasil disimpan.', $pesananId);
} catch (mysqli_sql_exception $e) {
    if ((int) $e->getCode() === 1062) {
        redirectPesanan('Kamu sudah memberikan review untuk pesanan ini.', $pesananId);
    }

    error_log('Review handler error: ' . $e->getMessage());
    redirectPesanan('Gagal menyimpan review. Silakan coba beberapa saat lagi.', $pesananId);
}
