
<?php

session_start();

date_default_timezone_set('Asia/Jakarta');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../functions/helper.php';

// Redirect helper
function redirectPesanan(string $message, int $pesanan_id = 0): void
{
    $_SESSION['flash_pesanan'] = $message;

    $url = '../pesanan.php';

    if ($pesanan_id > 0) {
        $url .= '#pesanan-' . $pesanan_id;
    }

    header('Location: ' . $url);
    exit;
}

// Hanya izinkan POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../pesanan.php');
    exit;
}

// Autentikasi
if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$user_id = (int) $_SESSION['user_id'];

// Validasi CSRF
$csrf_session = $_SESSION['csrf_review'] ?? '';
$csrf_post = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrf_session) ||
    !is_string($csrf_post) ||
    $csrf_session === '' ||
    !hash_equals($csrf_session, $csrf_post)
) {
    redirectPesanan('Sesi tidak valid atau kadaluarsa. Silakan coba lagi.');
}

// Validasi input
$pesanan_id = filter_input(INPUT_POST, 'pesanan_id', FILTER_VALIDATE_INT);
$rating = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT);
$komentar = trim((string) ($_POST['komentar'] ?? ''));

$pesanan_id = $pesanan_id ?: 0;
$rating = $rating ?: 0;

if ($pesanan_id <= 0) {
    redirectPesanan('Pesanan tidak valid.');
}

if ($rating < 1 || $rating > 5) {
    redirectPesanan(
        'Silakan pilih rating antara 1 sampai 5 bintang.',
        $pesanan_id
    );
}

// Validasi panjang komentar
if (mb_strlen($komentar, 'UTF-8') > 1000) {
    redirectPesanan(
        'Komentar maksimal 1000 karakter.',
        $pesanan_id
    );
}

$komentar_db = $komentar !== '' ? $komentar : null;

try {

    // Verifikasi kepemilikan pesanan
    $stmt = $conn->prepare("
        SELECT
            id,
            status_pesanan,
            status_pembayaran
        FROM pesanan
        WHERE id = ?
          AND user_id = ?
        LIMIT 1
    ");

    $stmt->bind_param("ii", $pesanan_id, $user_id);
    $stmt->execute();

    $pesanan = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$pesanan) {
        redirectPesanan(
            'Pesanan tidak ditemukan atau bukan milik akun kamu.'
        );
    }

    // Validasi status
    $status_pesanan = strtolower(
        trim((string) $pesanan['status_pesanan'])
    );

    $status_pembayaran = strtolower(
        trim((string) $pesanan['status_pembayaran'])
    );

    if ($status_pesanan !== 'selesai') {
        redirectPesanan(
            'Review hanya dapat diberikan setelah pesanan selesai.',
            $pesanan_id
        );
    }

    if ($status_pembayaran !== 'paid') {
        redirectPesanan(
            'Review hanya dapat diberikan untuk pesanan yang sudah lunas.',
            $pesanan_id
        );
    }

    // Simpan review
    // Constraint UNIQUE di database menjadi perlindungan utama
    $stmt = $conn->prepare("
        INSERT INTO reviews (
            pesanan_id,
            customer_id,
            rating,
            komentar,
            created_at
        )
        VALUES (?, ?, ?, ?, NOW())
    ");

    $stmt->bind_param(
        "iiis",
        $pesanan_id,
        $user_id,
        $rating,
        $komentar_db
    );

    $stmt->execute();
    $stmt->close();

    // Regenerasi token CSRF
    $_SESSION['csrf_review'] = bin2hex(random_bytes(32));

    redirectPesanan(
        'Terima kasih! Review kamu berhasil disimpan.',
        $pesanan_id
    );
} catch (mysqli_sql_exception $e) {

    // Error duplicate entry
    if ((int) $e->getCode() === 1062) {
        redirectPesanan(
            'Kamu sudah memberikan review untuk pesanan ini.',
            $pesanan_id
        );
    }

    error_log('Review handler error: ' . $e->getMessage());

    redirectPesanan(
        'Gagal menyimpan review. Silakan coba beberapa saat lagi.',
        $pesanan_id
    );
}
