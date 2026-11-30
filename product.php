<?php

session_start();
date_default_timezone_set('Asia/Jakarta');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/functions/helper.php';

// ID layanan
$layanan_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$layanan_id || $layanan_id < 1) {
    header('Location: index.php');
    exit;
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Ambil layanan
$stmt = $conn->prepare("
    SELECT
        l.*,
        c.nama AS nama_kategori
    FROM layanan l
    LEFT JOIN category c ON c.id = l.category_id
    WHERE l.id = ? AND l.status = 'Aktif'
    LIMIT 1
");

$stmt->bind_param("i", $layanan_id);
$stmt->execute();

$layanan = $stmt->get_result()->fetch_assoc();

if (!$layanan) {
    http_response_code(404);
    exit('Layanan tidak ditemukan atau sudah tidak tersedia.');
}

// Ambil varian aktif
$stmt = $conn->prepare("
    SELECT id, nama_varian, durasi_label, harga
    FROM layanan_varian
    WHERE layanan_id = ? AND status = 'Aktif'
    ORDER BY urutan ASC, id ASC
");

$stmt->bind_param("i", $layanan_id);
$stmt->execute();
$varian_list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Ambil ukuran aktif
$stmt = $conn->prepare("
    SELECT id, kode_ukuran, nama_ukuran, harga_tambahan
    FROM layanan_ukuran
    WHERE layanan_id = ? AND status = 'Aktif'
    ORDER BY urutan ASC, id ASC
");

$stmt->bind_param("i", $layanan_id);
$stmt->execute();
$ukuran_list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Ambil add-on aktif
$stmt = $conn->prepare("
    SELECT id, nama_addon, deskripsi, harga, wajib
    FROM layanan_addon
    WHERE layanan_id = ? AND status = 'Aktif'
    ORDER BY urutan ASC, id ASC
");

$stmt->bind_param("i", $layanan_id);
$stmt->execute();
$addon_list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Ambil ringkasan rating
$stmt = $conn->prepare("
    SELECT
        COUNT(DISTINCT r.id) AS total_review,
        COALESCE(AVG(r.rating), 0) AS rata_rating
    FROM reviews r
    INNER JOIN pesanan p ON p.id = r.pesanan_id
    INNER JOIN detail_pesanan dp ON dp.pesanan_id = p.id
    WHERE dp.layanan_id = ?
      AND p.status_pesanan = 'Selesai'
");

$stmt->bind_param("i", $layanan_id);
$stmt->execute();
$rating_summary = $stmt->get_result()->fetch_assoc();

$total_review = (int) $rating_summary['total_review'];
$rata_rating = (float) $rating_summary['rata_rating'];

// Distribusi rating
$distribusi = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];

$stmt = $conn->prepare("
    SELECT
        r.rating,
        COUNT(DISTINCT r.id) AS total
    FROM reviews r
    INNER JOIN pesanan p ON p.id = r.pesanan_id
    INNER JOIN detail_pesanan dp ON dp.pesanan_id = p.id
    WHERE dp.layanan_id = ?
      AND p.status_pesanan = 'Selesai'
    GROUP BY r.rating
");

$stmt->bind_param("i", $layanan_id);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $distribusi[(int) $row['rating']] = (int) $row['total'];
}

// Ambil daftar review
$stmt = $conn->prepare("
    SELECT DISTINCT
        r.id,
        r.rating,
        r.komentar,
        r.created_at,
        u.nama AS nama_customer
    FROM reviews r
    INNER JOIN pesanan p ON p.id = r.pesanan_id
    INNER JOIN detail_pesanan dp ON dp.pesanan_id = p.id
    LEFT JOIN users u ON u.id = r.customer_id
    WHERE dp.layanan_id = ?
      AND p.status_pesanan = 'Selesai'
    ORDER BY r.created_at DESC
");

$stmt->bind_param("i", $layanan_id);
$stmt->execute();

$reviews = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Helper tampilan
function rupiah($value)
{
    return 'Rp ' . number_format((float) $value, 0, ',', '.');
}

function stars($rating)
{
    $rating = max(0, min(5, (int) $rating));
    return str_repeat('★', $rating) . str_repeat('☆', 5 - $rating);
}

$gambar = trim($layanan['gambar'] ?? '');
$gambar_fallback = 'assets/images/no-image.png';

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title><?= e($layanan['nama']); ?> | Cuci Disini</title>

    <link rel="stylesheet" href="assets/css/styles.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --primary: #4f46e5;
            --primary-dark: #4338ca;
            --text: #1f2937;
            --muted: #6b7280;
            --border: #e5e7eb;
            --surface: #ffffff;
            --background: #f8fafc;
            --star: #f59e0b;
        }

        body {
            background: var(--background);
            color: var(--text);
            font-family: 'Plus Jakarta Sans', sans-serif;
        }

        .product-container {
            width: min(1160px, calc(100% - 36px));
            margin: 35px auto 70px;
        }

        .breadcrumb {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            align-items: center;
            color: var(--muted);
            font-size: 13px;
            margin-bottom: 24px;
        }

        .breadcrumb a {
            color: var(--primary);
            text-decoration: none;
        }

        .product-card,
        .review-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 20px;
        }

        .product-card {
            display: grid;
            grid-template-columns: 0.95fr 1.05fr;
            gap: 38px;
            padding: 30px;
        }

        .product-image {
            position: sticky;
            top: 25px;
            height: fit-content;
            overflow: hidden;
            border-radius: 16px;
            background: #f1f5f9;
            aspect-ratio: 1 / 1;
        }

        .product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .product-content {
            min-width: 0;
        }

        .category-label {
            display: inline-flex;
            align-items: center;
            padding: 7px 12px;
            background: #eef2ff;
            color: var(--primary);
            border-radius: 30px;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 15px;
        }

        .product-title {
            font-size: clamp(25px, 3vw, 32px);
            font-weight: 800;
            line-height: 1.3;
            margin: 0 0 12px;
        }

        .product-meta {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            font-size: 13px;
            color: var(--muted);
            margin-bottom: 20px;
        }

        .rating-inline {
            color: var(--star);
            font-weight: 800;
        }

        .product-description {
            color: #64748b;
            line-height: 1.8;
            font-size: 14px;
            margin-bottom: 22px;
        }

        .price-box {
            background: #f5f3ff;
            border: 1px solid #e0e7ff;
            border-radius: 14px;
            padding: 18px;
            margin-bottom: 24px;
        }

        .price-caption {
            color: var(--muted);
            font-size: 12px;
            margin-bottom: 7px;
        }

        .price-value {
            color: var(--primary);
            font-size: 27px;
            font-weight: 800;
        }

        .option-section {
            margin-bottom: 23px;
        }

        .option-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 12px;
        }

        .option-heading h3 {
            margin: 0;
            font-size: 14px;
            font-weight: 800;
        }

        .option-heading span {
            color: var(--muted);
            font-size: 11px;
        }

        .variant-list,
        .size-list {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }

        .option-item {
            position: relative;
        }

        .option-item input {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }

        .option-item label {
            display: flex;
            flex-direction: column;
            gap: 5px;
            height: 100%;
            padding: 13px;
            border: 1px solid var(--border);
            border-radius: 12px;
            cursor: pointer;
            transition: .2s ease;
        }

        .option-item label strong {
            font-size: 13px;
        }

        .option-item label small {
            color: var(--muted);
            font-size: 11px;
        }

        .option-item input:checked+label {
            border-color: var(--primary);
            background: #f5f3ff;
            box-shadow: 0 0 0 1px var(--primary);
        }

        .option-item input:focus-visible+label {
            outline: 3px solid #c7d2fe;
        }

        .addon-list {
            display: grid;
            gap: 10px;
        }

        .addon-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 13px 14px;
            border: 1px solid var(--border);
            border-radius: 12px;
        }

        .addon-info {
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }

        .addon-info input {
            width: 17px;
            height: 17px;
            margin-top: 2px;
            accent-color: var(--primary);
        }

        .addon-info strong {
            display: block;
            font-size: 13px;
        }

        .addon-info small {
            display: block;
            color: var(--muted);
            font-size: 11px;
            margin-top: 4px;
        }

        .addon-price {
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        .required-label {
            color: var(--primary);
            font-size: 10px;
            font-weight: 800;
        }

        .product-actions {
            display: flex;
            gap: 12px;
            margin-top: 28px;
        }

        .btn-primary,
        .btn-secondary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 48px;
            padding: 12px 20px;
            border-radius: 12px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 800;
            text-decoration: none;
            cursor: pointer;
            transition: .2s ease;
        }

        .btn-primary {
            flex: 1;
            color: white;
            background: var(--primary);
            border: 1px solid var(--primary);
        }

        .btn-primary:hover {
            background: var(--primary-dark);
        }

        .btn-secondary {
            color: var(--primary);
            background: white;
            border: 1px solid #c7d2fe;
        }

        .btn-secondary:hover {
            background: #f5f3ff;
        }

        .info-note {
            margin-top: 14px;
            font-size: 11px;
            color: var(--muted);
            line-height: 1.6;
        }

        /* Review */
        .review-section {
            margin-top: 35px;
        }

        .review-card {
            padding: 28px;
        }

        .section-heading {
            margin-bottom: 24px;
        }

        .section-heading h2 {
            margin: 0 0 7px;
            font-size: 22px;
            font-weight: 800;
        }

        .section-heading p {
            margin: 0;
            color: var(--muted);
            font-size: 13px;
        }

        .review-summary {
            display: grid;
            grid-template-columns: 190px 1fr;
            gap: 35px;
            padding: 24px;
            background: #fafafa;
            border: 1px solid var(--border);
            border-radius: 15px;
            margin-bottom: 25px;
        }

        .rating-total {
            text-align: center;
            border-right: 1px solid var(--border);
            padding-right: 25px;
        }

        .rating-number {
            display: block;
            font-size: 48px;
            font-weight: 800;
            line-height: 1.2;
        }

        .rating-stars {
            color: var(--star);
            letter-spacing: 2px;
            margin: 7px 0;
        }

        .rating-total small {
            color: var(--muted);
            font-size: 11px;
        }

        .rating-bars {
            display: grid;
            gap: 9px;
            align-content: center;
        }

        .rating-row {
            display: grid;
            grid-template-columns: 35px 1fr 30px;
            align-items: center;
            gap: 10px;
            font-size: 11px;
            color: var(--muted);
        }

        .rating-track {
            height: 7px;
            overflow: hidden;
            background: #e5e7eb;
            border-radius: 20px;
        }

        .rating-fill {
            height: 100%;
            background: var(--star);
            border-radius: 20px;
        }

        .review-list {
            display: grid;
            gap: 0;
        }

        .review-item {
            padding: 20px 0;
            border-bottom: 1px solid var(--border);
        }

        .review-item:last-child {
            border-bottom: 0;
        }

        .review-user {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .review-avatar {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #eef2ff;
            color: var(--primary);
            font-size: 15px;
            font-weight: 800;
        }

        .review-user strong {
            display: block;
            font-size: 13px;
        }

        .review-date {
            display: block;
            margin-top: 4px;
            font-size: 11px;
            color: var(--muted);
        }

        .review-stars {
            color: var(--star);
            margin-top: 10px;
            letter-spacing: 2px;
            font-size: 14px;
        }

        .review-comment {
            margin: 9px 0 0;
            color: #475569;
            font-size: 13px;
            line-height: 1.8;
            white-space: pre-line;
        }

        .verified {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: #059669;
            font-size: 10px;
            font-weight: 700;
            margin-top: 8px;
        }

        .empty-review {
            text-align: center;
            padding: 35px 15px;
            color: var(--muted);
        }

        .empty-review strong {
            display: block;
            color: var(--text);
            margin-bottom: 7px;
        }

        @media (max-width: 760px) {
            .product-container {
                width: min(100% - 24px, 560px);
                margin-top: 20px;
            }

            .product-card {
                grid-template-columns: 1fr;
                gap: 22px;
                padding: 16px;
            }

            .product-image {
                position: static;
                max-height: 390px;
            }

            .product-title {
                font-size: 24px;
            }

            .review-card {
                padding: 18px;
            }

            .review-summary {
                grid-template-columns: 1fr;
                gap: 20px;
            }

            .rating-total {
                border-right: 0;
                border-bottom: 1px solid var(--border);
                padding: 0 0 20px;
            }

            .product-actions {
                flex-direction: column;
            }
        }

        @media (max-width: 420px) {

            .variant-list,
            .size-list {
                grid-template-columns: 1fr;
            }

            .price-value {
                font-size: 24px;
            }
        }
    </style>
</head>

<body>

    <?php
    // Jika project memiliki navbar terpisah, include di sini.
    // Contoh: require_once __DIR__ . '/includes/navbar.php';
    ?>

    <main class="product-container">

        <nav class="breadcrumb">
            <a href="index.php">Beranda</a>
            <span>/</span>
            <span><?= e($layanan['nama_kategori'] ?? 'Layanan'); ?></span>
            <span>/</span>
            <span><?= e($layanan['nama_layanan']); ?></span>
        </nav>

        <section class="product-card">

            <div class="product-image">
                <?php if ($gambar !== ''): ?>
                    <img
                        src="<?= e($gambar); ?>"
                        alt="<?= e($layanan['nama_layanan']); ?>"
                        onerror="this.onerror=null;this.src='<?= e($gambar_fallback); ?>';">
                <?php else: ?>
                    <div style="height:100%;display:grid;place-items:center;color:#94a3b8;">
                        Gambar tidak tersedia
                    </div>
                <?php endif; ?>
            </div>

            <div class="product-content">

                <span class="category-label">
                    <?= e($layanan['nama_kategori'] ?? 'Layanan'); ?>
                </span>

                <h1 class="product-title">
                    <?= e($layanan['nama_layanan']); ?>
                </h1>

                <div class="product-meta">
                    <span class="rating-inline">
                        ★ <?= number_format($rata_rating, 1); ?>
                    </span>

                    <span><?= number_format($total_review); ?> ulasan</span>

                    <?php if (!empty($layanan['badge'])): ?>
                        <span>• <?= e($layanan['badge']); ?></span>
                    <?php endif; ?>
                </div>

                <p class="product-description">
                    <?= nl2br(e($layanan['deskripsi'] ?? '')); ?>
                </p>

                <div class="price-box">
                    <div class="price-caption">Estimasi harga layanan</div>

                    <div class="price-value" id="totalPrice">
                        <?= rupiah($layanan['harga']); ?>
                    </div>

                    <div class="price-caption" id="durationText">
                        Estimasi: <?= e($layanan['waktu'] ?? 'Sesuai antrean'); ?>
                    </div>
                </div>

                <form action="keranjang.php" method="POST" id="productForm">

                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="layanan_id" value="<?= (int) $layanan_id; ?>">

                    <?php if (!empty($varian_list)): ?>
                        <div class="option-section">

                            <div class="option-heading">
                                <h3>Pilih Paket Pengerjaan</h3>
                                <span>Wajib dipilih</span>
                            </div>

                            <div class="variant-list">

                                <?php foreach ($varian_list as $index => $varian): ?>
                                    <div class="option-item">

                                        <input
                                            type="radio"
                                            name="varian_id"
                                            id="variant_<?= (int) $varian['id']; ?>"
                                            value="<?= (int) $varian['id']; ?>"
                                            data-price="<?= (float) $varian['harga']; ?>"
                                            data-duration="<?= e($varian['durasi_label'] ?? ''); ?>"
                                            <?= $index === 0 ? 'checked' : ''; ?>
                                            required>

                                        <label for="variant_<?= (int) $varian['id']; ?>">
                                            <strong><?= e($varian['nama_varian']); ?></strong>

                                            <small>
                                                <?= e($varian['durasi_label'] ?? ''); ?>
                                            </small>

                                            <small>
                                                <?= rupiah($varian['harga']); ?>
                                            </small>
                                        </label>

                                    </div>
                                <?php endforeach; ?>

                            </div>
                        </div>
                    <?php else: ?>
                        <p style="color:#dc2626;font-size:13px;">
                            Varian layanan belum tersedia.
                        </p>
                    <?php endif; ?>

                    <?php if (!empty($ukuran_list)): ?>
                        <div class="option-section">

                            <div class="option-heading">
                                <h3>Pilih Ukuran</h3>
                                <span>Wajib dipilih</span>
                            </div>

                            <div class="size-list">

                                <?php foreach ($ukuran_list as $index => $ukuran): ?>
                                    <div class="option-item">

                                        <input
                                            type="radio"
                                            name="ukuran_id"
                                            id="size_<?= (int) $ukuran['id']; ?>"
                                            value="<?= (int) $ukuran['id']; ?>"
                                            data-price="<?= (float) $ukuran['harga_tambahan']; ?>"
                                            <?= $index === 0 ? 'checked' : ''; ?>
                                            required>

                                        <label for="size_<?= (int) $ukuran['id']; ?>">
                                            <strong>
                                                <?= e($ukuran['nama_ukuran']); ?>
                                                (<?= e($ukuran['kode_ukuran']); ?>)
                                            </strong>

                                            <small>
                                                Tambahan:
                                                <?= rupiah($ukuran['harga_tambahan']); ?>
                                            </small>
                                        </label>

                                    </div>
                                <?php endforeach; ?>

                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($addon_list)): ?>
                        <div class="option-section">

                            <div class="option-heading">
                                <h3>Tambahan Perawatan</h3>
                                <span>Opsional sesuai kebutuhan</span>
                            </div>

                            <div class="addon-list">

                                <?php foreach ($addon_list as $addon): ?>
                                    <div class="addon-item">

                                        <div class="addon-info">

                                            <input
                                                type="checkbox"
                                                name="addon_ids[]"
                                                id="addon_<?= (int) $addon['id']; ?>"
                                                value="<?= (int) $addon['id']; ?>"
                                                data-price="<?= (float) $addon['harga']; ?>"
                                                <?= (int) $addon['wajib'] === 1 ? 'checked required' : ''; ?>>

                                            <label for="addon_<?= (int) $addon['id']; ?>">
                                                <strong>
                                                    <?= e($addon['nama_addon']); ?>

                                                    <?php if ((int) $addon['wajib'] === 1): ?>
                                                        <span class="required-label">WAJIB</span>
                                                    <?php endif; ?>
                                                </strong>

                                                <?php if (!empty($addon['deskripsi'])): ?>
                                                    <small><?= e($addon['deskripsi']); ?></small>
                                                <?php endif; ?>
                                            </label>

                                        </div>

                                        <span class="addon-price">
                                            +<?= rupiah($addon['harga']); ?>
                                        </span>

                                    </div>
                                <?php endforeach; ?>

                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="product-actions">

                        <button
                            type="submit"
                            class="btn-primary"
                            <?= empty($varian_list) ? 'disabled' : ''; ?>>
                            Tambahkan ke Keranjang
                        </button>

                        <a href="index.php" class="btn-secondary">
                            Kembali
                        </a>

                    </div>

                    <p class="info-note">
                        Harga di atas merupakan estimasi berdasarkan pilihan layanan.
                        Jumlah pesanan, catatan, dan checkout dapat dikelola melalui keranjang.
                    </p>

                </form>

            </div>
        </section>

        <!-- REVIEW -->
        <section class="review-section" id="reviews">

            <div class="review-card">

                <div class="section-heading">
                    <h2>Ulasan Pelanggan</h2>
                    <p>
                        Pengalaman pelanggan yang telah menyelesaikan pesanan layanan ini.
                    </p>
                </div>

                <div class="review-summary">

                    <div class="rating-total">

                        <span class="rating-number">
                            <?= number_format($rata_rating, 1); ?>
                        </span>

                        <div class="rating-stars">
                            <?= stars((int) round($rata_rating)); ?>
                        </div>

                        <small>
                            Berdasarkan <?= number_format($total_review); ?> ulasan
                        </small>

                    </div>

                    <div class="rating-bars">

                        <?php for ($bintang = 5; $bintang >= 1; $bintang--): ?>

                            <?php
                            $jumlah = $distribusi[$bintang];
                            $persentase = $total_review > 0
                                ? ($jumlah / $total_review) * 100
                                : 0;
                            ?>

                            <div class="rating-row">

                                <span><?= $bintang; ?> ★</span>

                                <div class="rating-track">
                                    <div
                                        class="rating-fill"
                                        style="width:<?= $persentase; ?>%">
                                    </div>
                                </div>

                                <span><?= $jumlah; ?></span>

                            </div>

                        <?php endfor; ?>

                    </div>
                </div>

                <div class="review-list">

                    <?php if (!empty($reviews)): ?>

                        <?php foreach ($reviews as $review): ?>

                            <?php
                            $nama_customer = trim($review['nama_customer'] ?? '');
                            $inisial = $nama_customer !== ''
                                ? strtoupper(substr($nama_customer, 0, 1))
                                : '?';
                            ?>

                            <article class="review-item">

                                <div class="review-user">

                                    <div class="review-avatar">
                                        <?= e($inisial); ?>
                                    </div>

                                    <div>
                                        <strong>
                                            <?= e($nama_customer ?: 'Pelanggan'); ?>
                                        </strong>

                                        <span class="review-date">
                                            <?= date('d M Y', strtotime($review['created_at'])); ?>
                                        </span>
                                    </div>

                                </div>

                                <div class="review-stars">
                                    <?= stars($review['rating']); ?>
                                </div>

                                <?php if (!empty($review['komentar'])): ?>
                                    <p class="review-comment">
                                        <?= e($review['komentar']); ?>
                                    </p>
                                <?php else: ?>
                                    <p class="review-comment" style="color:#94a3b8;">
                                        Pelanggan memberikan rating tanpa komentar.
                                    </p>
                                <?php endif; ?>

                                <span class="verified">
                                    ✓ Pesanan terverifikasi
                                </span>

                            </article>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <div class="empty-review">
                            <strong>Belum ada ulasan</strong>
                            Jadilah pelanggan pertama yang memberikan ulasan untuk layanan ini.
                        </div>

                    <?php endif; ?>

                </div>

            </div>

        </section>

    </main>

    <script>
        const totalPrice = document.getElementById('totalPrice');
        const durationText = document.getElementById('durationText');

        const formatRupiah = (number) => {
            return new Intl.NumberFormat('id-ID', {
                style: 'currency',
                currency: 'IDR',
                maximumFractionDigits: 0
            }).format(number);
        };

        function updatePrice() {
            let total = 0;

            const selectedVariant = document.querySelector(
                'input[name="varian_id"]:checked'
            );

            if (selectedVariant) {
                total += Number(selectedVariant.dataset.price || 0);

                const duration = selectedVariant.dataset.duration;

                if (duration) {
                    durationText.textContent = 'Estimasi: ' + duration;
                }
            }

            const selectedSize = document.querySelector(
                'input[name="ukuran_id"]:checked'
            );

            if (selectedSize) {
                total += Number(selectedSize.dataset.price || 0);
            }

            document.querySelectorAll(
                'input[name="addon_ids[]"]:checked'
            ).forEach((addon) => {
                total += Number(addon.dataset.price || 0);
            });

            totalPrice.textContent = formatRupiah(total);
        }

        document.querySelectorAll(
            '#productForm input'
        ).forEach((input) => {
            input.addEventListener('change', updatePrice);
        });

        updatePrice();
    </script>

</body>

</html>