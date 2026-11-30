<?php
session_start();
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../functions/helper.php';

// Hanya izinkan metode POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../pesanan.php');
    exit;
}

// Pastikan pengguna sudah login
if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$user_id = (int) $_SESSION['user_id'];

// Validasi CSRF token (selaras dengan $_SESSION['csrf_review'] di pesanan.php)
$csrf_session = $_SESSION['csrf_review'] ?? '';
$csrf_post    = $_POST['csrf_token'] ?? '';

if ($csrf_session === '' || !hash_equals($csrf_session, $csrf_post)) {
    $_SESSION['flash_pesanan'] = 'Sesi tidak valid atau kadaluarsa. Silakan coba lagi.';
    header('Location: ../pesanan.php');
    exit;
}

// Ambil dan validasi input form
$pesanan_id = isset($_POST['pesanan_id']) ? (int) $_POST['pesanan_id'] : 0;
$rating     = isset($_POST['rating']) ? (int) $_POST['rating'] : 0;
$komentar   = trim((string) ($_POST['komentar'] ?? ''));

if ($pesanan_id <= 0) {
    $_SESSION['flash_pesanan'] = 'Pesanan tidak valid.';
    header('Location: ../pesanan.php');
    exit;
}

if ($rating < 1 || $rating > 5) {
    $_SESSION['flash_pesanan'] = 'Silakan pilih rating antara 1 sampai 5 bintang.';
    header('Location: ../pesanan.php#pesanan-' . $pesanan_id);
    exit;
}

if (mb_strlen($komentar) > 1000) {
    $komentar = mb_substr($komentar, 0, 1000);
}

// Verifikasi kepemilikan dan status pesanan
$stmt = $conn->prepare("
    SELECT id, status_pesanan, status_pembayaran
    FROM pesanan
    WHERE id = ? AND user_id = ?
    LIMIT 1
");
$stmt->bind_param("ii", $pesanan_id, $user_id);
$stmt->execute();
$pesanan = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pesanan) {
    $_SESSION['flash_pesanan'] = 'Pesanan tidak ditemukan atau bukan milik akun kamu.';
    header('Location: ../pesanan.php');
    exit;
}

$status_pesanan    = strtolower(trim((string) $pesanan['status_pesanan']));
$status_pembayaran = strtolower(trim((string) $pesanan['status_pembayaran']));

$is_selesai = in_array($status_pesanan, ['selesai', 'completed'], true);
$is_paid    = in_array($status_pembayaran, ['paid', 'lunas', 'berhasil'], true);

if (!$is_selesai || !$is_paid) {
    $_SESSION['flash_pesanan'] = 'Review hanya dapat diberikan untuk pesanan yang sudah selesai dan lunas.';
    header('Location: ../pesanan.php#pesanan-' . $pesanan_id);
    exit;
}

// Cegah duplikasi review untuk pesanan yang sama
$stmt_check = $conn->prepare("
    SELECT id
    FROM reviews
    WHERE pesanan_id = ? AND customer_id = ?
    LIMIT 1
");
$stmt_check->bind_param("ii", $pesanan_id, $user_id);
$stmt_check->execute();
$existing_review = $stmt_check->get_result()->fetch_assoc();
$stmt_check->close();

if ($existing_review) {
    $_SESSION['flash_pesanan'] = 'Kamu sudah memberikan review untuk pesanan ini.';
    header('Location: ../pesanan.php#pesanan-' . $pesanan_id);
    exit;
}

// Simpan review ke database
$komentar_db = ($komentar !== '') ? $komentar : null;

$stmt_insert = $conn->prepare("
    INSERT INTO reviews (pesanan_id, customer_id, rating, komentar, created_at)
    VALUES (?, ?, ?, ?, NOW())
");
$stmt_insert->bind_param("iiis", $pesanan_id, $user_id, $rating, $komentar_db);

if ($stmt_insert->execute()) {
    // Regenerasi token CSRF setelah sukses submit
    $_SESSION['csrf_review']   = bin2hex(random_bytes(32));
    $_SESSION['flash_pesanan'] = 'Terima kasih! Review kamu berhasil disimpan.';
} else {
    $_SESSION['flash_pesanan'] = 'Gagal menyimpan review. Silakan coba beberapa saat lagi.';
}

$stmt_insert->close();

header('Location: ../pesanan.php#pesanan-' . $pesanan_id);
exit;
