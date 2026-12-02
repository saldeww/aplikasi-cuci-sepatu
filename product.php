<?php

session_start();
date_default_timezone_set('Asia/Jakarta');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/functions/helper.php';

/*
|--------------------------------------------------------------------------
| Validasi ID layanan
|--------------------------------------------------------------------------
*/

$layanan_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$layanan_id || $layanan_id < 1) {
    header('Location: index.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| CSRF Token
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| Helper tampilan
|--------------------------------------------------------------------------
*/

$rupiah = static function ($value): string {
    return 'Rp ' . number_format((float) $value, 0, ',', '.');
};

$stars = static function ($rating): string {
    $rating = max(0, min(5, (int) round((float) $rating)));

    return str_repeat('★', $rating) . str_repeat('☆', 5 - $rating);
};

$formatTanggal = static function ($date): string {
    $timestamp = strtotime((string) $date);

    return $timestamp ? date('d M Y', $timestamp) : '-';
};

$inisialNama = static function ($nama): string {
    $nama = trim((string) $nama);

    if ($nama === '') {
        return '?';
    }

    if (function_exists('mb_substr')) {
        return mb_strtoupper(mb_substr($nama, 0, 1, 'UTF-8'), 'UTF-8');
    }

    return strtoupper(substr($nama, 0, 1));
};

/*
|--------------------------------------------------------------------------
| Ambil detail layanan
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT
        l.*,
        c.nama AS nama_kategori
    FROM layanan l
    LEFT JOIN category c ON c.id = l.category_id
    WHERE l.id = ?
      AND l.status = 'Aktif'
    LIMIT 1
");

$stmt->bind_param("i", $layanan_id);
$stmt->execute();

$layanan = $stmt->get_result()->fetch_assoc();

if (!$layanan) {
    http_response_code(404);
    exit('Layanan tidak ditemukan atau sudah tidak tersedia.');
}

/*
|--------------------------------------------------------------------------
| Ambil varian aktif
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT
        id,
        nama_varian,
        durasi_label,
        harga
    FROM layanan_varian
    WHERE layanan_id = ?
      AND status = 'Aktif'
    ORDER BY urutan ASC, id ASC
");

$stmt->bind_param("i", $layanan_id);
$stmt->execute();

$varian_list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

/*
|--------------------------------------------------------------------------
| Ambil ukuran aktif
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT
        id,
        kode_ukuran,
        nama_ukuran,
        harga_tambahan
    FROM layanan_ukuran
    WHERE layanan_id = ?
      AND status = 'Aktif'
    ORDER BY urutan ASC, id ASC
");

$stmt->bind_param("i", $layanan_id);
$stmt->execute();

$ukuran_list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

/*
|--------------------------------------------------------------------------
| Ambil addon aktif
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT
        id,
        nama_addon,
        deskripsi,
        harga,
        wajib
    FROM layanan_addon
    WHERE layanan_id = ?
      AND status = 'Aktif'
    ORDER BY urutan ASC, id ASC
");

$stmt->bind_param("i", $layanan_id);
$stmt->execute();

$addon_list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

/*
|--------------------------------------------------------------------------
| Ringkasan rating
|--------------------------------------------------------------------------
|
| Menggunakan EXISTS agar satu review tidak terhitung berkali-kali
| ketika satu pesanan memiliki beberapa detail layanan.
|
*/

$stmt = $conn->prepare("
    SELECT
        COUNT(*) AS total_review,
        COALESCE(AVG(r.rating), 0) AS rata_rating
    FROM reviews r
    INNER JOIN pesanan p
        ON p.id = r.pesanan_id
    WHERE p.status_pesanan = 'Selesai'
      AND EXISTS (
          SELECT 1
          FROM detail_pesanan dp
          WHERE dp.pesanan_id = p.id
            AND dp.layanan_id = ?
      )
");

$stmt->bind_param("i", $layanan_id);
$stmt->execute();

$rating_summary = $stmt->get_result()->fetch_assoc();

$total_review = (int) ($rating_summary['total_review'] ?? 0);
$rata_rating = (float) ($rating_summary['rata_rating'] ?? 0);

/*
|--------------------------------------------------------------------------
| Distribusi rating
|--------------------------------------------------------------------------
*/

$distribusi = [
    1 => 0,
    2 => 0,
    3 => 0,
    4 => 0,
    5 => 0
];

$stmt = $conn->prepare("
    SELECT
        r.rating,
        COUNT(*) AS total
    FROM reviews r
    INNER JOIN pesanan p
        ON p.id = r.pesanan_id
    WHERE p.status_pesanan = 'Selesai'
      AND EXISTS (
          SELECT 1
          FROM detail_pesanan dp
          WHERE dp.pesanan_id = p.id
            AND dp.layanan_id = ?
      )
    GROUP BY r.rating
");

$stmt->bind_param("i", $layanan_id);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $rating = (int) $row['rating'];

    if (isset($distribusi[$rating])) {
        $distribusi[$rating] = (int) $row['total'];
    }
}

/*
|--------------------------------------------------------------------------
| Daftar review
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT
        r.id,
        r.rating,
        r.komentar,
        r.created_at,
        u.nama AS nama_customer
    FROM reviews r
    INNER JOIN pesanan p
        ON p.id = r.pesanan_id
    LEFT JOIN users u
        ON u.id = r.customer_id
    WHERE p.status_pesanan = 'Selesai'
      AND EXISTS (
          SELECT 1
          FROM detail_pesanan dp
          WHERE dp.pesanan_id = p.id
            AND dp.layanan_id = ?
      )
    ORDER BY r.created_at DESC, r.id DESC
");

$stmt->bind_param("i", $layanan_id);
$stmt->execute();

$reviews = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

/*
|--------------------------------------------------------------------------
| Layanan lainnya
|--------------------------------------------------------------------------
|
| Layanan satu kategori ditampilkan lebih dahulu.
| Jika jumlahnya kurang dari 4, kategori lain ikut ditampilkan.
|
| Rating menggunakan EXISTS agar tidak terjadi duplikasi review.
|
*/

$category_id = (int) ($layanan['category_id'] ?? 0);

$stmt = $conn->prepare("
    SELECT
        l.id,
        l.nama_layanan,
        l.gambar,
        l.deskripsi,
        l.harga,
        l.waktu,
        l.badge,
        c.nama AS nama_kategori,

        COALESCE(
            (
                SELECT MIN(lv.harga)
                FROM layanan_varian lv
                WHERE lv.layanan_id = l.id
                  AND lv.status = 'Aktif'
            ),
            l.harga
        ) AS harga_mulai,

        (
            SELECT COUNT(*)
            FROM reviews r
            INNER JOIN pesanan p
                ON p.id = r.pesanan_id
            WHERE p.status_pesanan = 'Selesai'
              AND EXISTS (
                  SELECT 1
                  FROM detail_pesanan dp
                  WHERE dp.pesanan_id = p.id
                    AND dp.layanan_id = l.id
              )
        ) AS total_review,

        (
            SELECT COALESCE(AVG(r.rating), 0)
            FROM reviews r
            INNER JOIN pesanan p
                ON p.id = r.pesanan_id
            WHERE p.status_pesanan = 'Selesai'
              AND EXISTS (
                  SELECT 1
                  FROM detail_pesanan dp
                  WHERE dp.pesanan_id = p.id
                    AND dp.layanan_id = l.id
              )
        ) AS rata_rating

    FROM layanan l

    LEFT JOIN category c
        ON c.id = l.category_id

    WHERE l.status = 'Aktif'
      AND l.id != ?

    ORDER BY
        CASE
            WHEN l.category_id = ? THEN 0
            ELSE 1
        END,
        l.id DESC

    LIMIT 4
");

$stmt->bind_param("ii", $layanan_id, $category_id);
$stmt->execute();

$layanan_lain = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

/*
|--------------------------------------------------------------------------
| Gambar
|--------------------------------------------------------------------------
*/

$gambar = trim((string) ($layanan['gambar'] ?? ''));

$gambar_fallback = 'assets/images/no-image.png';

$nama_layanan = $layanan['nama_layanan'];

$nama_kategori = $layanan['nama_kategori'] ?? 'Layanan';

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <meta name="description" content="<?= e($layanan['deskripsi'] ?? 'Detail layanan Cuci Disini.'); ?>">

    <title><?= e($nama_layanan); ?> | Cuci Disini</title>

    <link rel="stylesheet" href="assets/css/styles.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <style>
        :root {
            --primary: #4f46e5;
            --primary-dark: #4338ca;
            --primary-light: #eef2ff;

            --text: #1f2937;
            --muted: #6b7280;

            --border: #e5e7eb;
            --surface: #ffffff;
            --background: #f8fafc;

            --star: #f59e0b;
            --success: #059669;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--background);
            color: var(--text);
            font-family: 'Plus Jakarta Sans', sans-serif;
        }

        button,
        input {
            font-family: inherit;
        }

        .product-container {
            width: min(1160px, calc(100% - 36px));
            margin: 35px auto 70px;
        }

        /* Breadcrumb */

        .breadcrumb {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 9px;
            margin-bottom: 24px;

            color: var(--muted);
            font-size: 12px;
        }

        .breadcrumb a {
            color: var(--primary);
            text-decoration: none;
        }

        .breadcrumb a:hover {
            text-decoration: underline;
        }

        /* Main product */

        .product-card,
        .review-card,
        .related-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 20px;
        }

        .product-card {
            display: grid;
            grid-template-columns: 0.95fr 1.05fr;
            align-items: start;
            gap: 38px;
            padding: 30px;
        }

        .product-image {
            position: sticky;
            top: 25px;

            width: 100%;
            aspect-ratio: 1 / 1;

            overflow: hidden;
            border-radius: 16px;
            background: #f1f5f9;
        }

        .product-image img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .image-placeholder {
            display: grid;
            width: 100%;
            height: 100%;
            min-height: 250px;
            place-items: center;

            color: #94a3b8;
            font-size: 13px;
        }

        .product-content {
            min-width: 0;
        }

        .category-label {
            display: inline-flex;
            align-items: center;

            padding: 7px 12px;
            margin-bottom: 15px;

            background: var(--primary-light);
            color: var(--primary);

            border-radius: 30px;

            font-size: 11px;
            font-weight: 800;
        }

        .product-title {
            margin: 0 0 12px;

            font-size: clamp(25px, 3vw, 32px);
            font-weight: 800;
            line-height: 1.3;
            overflow-wrap: anywhere;
        }

        .product-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;

            margin-bottom: 20px;

            color: var(--muted);
            font-size: 12px;
        }

        .rating-inline {
            color: var(--star);
            font-weight: 800;
        }

        .product-description {
            margin: 0 0 22px;

            color: #64748b;
            font-size: 13px;
            line-height: 1.9;
        }

        /* Price */

        .price-box {
            padding: 18px;
            margin-bottom: 24px;

            background: #f5f3ff;
            border: 1px solid #e0e7ff;
            border-radius: 14px;
        }

        .price-caption {
            color: var(--muted);
            font-size: 11px;
        }

        .price-value {
            margin: 6px 0;

            color: var(--primary);
            font-size: 27px;
            font-weight: 800;
        }

        /* Options */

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
            font-size: 13px;
            font-weight: 800;
        }

        .option-heading span {
            color: var(--muted);
            font-size: 10px;
        }

        .variant-list,
        .size-list {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }

        .option-item {
            position: relative;
            min-width: 0;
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
            font-size: 12px;
        }

        .option-item label small {
            color: var(--muted);
            font-size: 10px;
        }

        .option-item input:checked+label {
            background: #f5f3ff;
            border-color: var(--primary);
            box-shadow: 0 0 0 1px var(--primary);
        }

        .option-item input:focus-visible+label {
            outline: 3px solid #c7d2fe;
        }

        /* Addons */

        .addon-list {
            display: grid;
            gap: 10px;
        }

        .addon-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;

            padding: 13px 14px;

            border: 1px solid var(--border);
            border-radius: 12px;
        }

        .addon-info {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            min-width: 0;
        }

        .addon-info input {
            flex-shrink: 0;
            width: 17px;
            height: 17px;
            margin-top: 2px;
            accent-color: var(--primary);
        }

        .addon-info label {
            cursor: pointer;
        }

        .addon-info strong {
            display: block;
            font-size: 12px;
        }

        .addon-info small {
            display: block;
            margin-top: 4px;

            color: var(--muted);
            font-size: 10px;
            line-height: 1.5;
        }

        .addon-price {
            flex-shrink: 0;

            font-size: 11px;
            font-weight: 800;
            white-space: nowrap;
        }

        .required-label {
            color: var(--primary);
            font-size: 9px;
            font-weight: 800;
        }

        /* Buttons */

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

            font-size: 12px;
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

        .btn-primary:disabled {
            opacity: .5;
            cursor: not-allowed;
        }

        .btn-secondary {
            color: var(--primary);
            background: white;
            border: 1px solid #c7d2fe;
        }

        .btn-secondary:hover {
            background: var(--primary-light);
        }

        .info-note {
            margin: 14px 0 0;

            color: var(--muted);
            font-size: 10px;
            line-height: 1.7;
        }

        /* Section heading */

        .review-section,
        .related-section {
            margin-top: 35px;
        }

        .section-heading {
            margin-bottom: 22px;
        }

        .section-heading h2 {
            margin: 0 0 7px;
            font-size: 21px;
            font-weight: 800;
        }

        .section-heading p {
            margin: 0;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.7;
        }

        /* Reviews */

        .review-card {
            padding: 28px;
        }

        .review-summary {
            display: grid;
            grid-template-columns: 190px 1fr;
            gap: 35px;

            padding: 24px;
            margin-bottom: 25px;

            background: #fafafa;
            border: 1px solid var(--border);
            border-radius: 15px;
        }

        .rating-total {
            padding-right: 25px;
            text-align: center;
            border-right: 1px solid var(--border);
        }

        .rating-number {
            display: block;
            font-size: 46px;
            font-weight: 800;
            line-height: 1.2;
        }

        .rating-stars {
            margin: 7px 0;
            color: var(--star);
            letter-spacing: 2px;
        }

        .rating-total small {
            color: var(--muted);
            font-size: 10px;
        }

        .rating-bars {
            display: grid;
            align-content: center;
            gap: 9px;
        }

        .rating-row {
            display: grid;
            grid-template-columns: 35px 1fr 30px;
            align-items: center;
            gap: 10px;

            color: var(--muted);
            font-size: 10px;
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
            flex-shrink: 0;
            align-items: center;
            justify-content: center;

            width: 42px;
            height: 42px;

            background: var(--primary-light);
            color: var(--primary);

            border-radius: 50%;

            font-size: 14px;
            font-weight: 800;
        }

        .review-user strong {
            display: block;
            font-size: 12px;
        }

        .review-date {
            display: block;
            margin-top: 4px;

            color: var(--muted);
            font-size: 10px;
        }

        .review-stars {
            margin-top: 10px;

            color: var(--star);
            letter-spacing: 2px;
            font-size: 13px;
        }

        .review-comment {
            margin: 9px 0 0;

            color: #475569;
            font-size: 12px;
            line-height: 1.8;

            white-space: pre-line;
            overflow-wrap: anywhere;
        }

        .verified {
            display: inline-flex;
            align-items: center;
            gap: 5px;

            margin-top: 9px;

            color: var(--success);
            font-size: 10px;
            font-weight: 700;
        }

        .empty-review {
            padding: 35px 15px;
            text-align: center;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.7;
        }

        .empty-review strong {
            display: block;
            margin-bottom: 7px;
            color: var(--text);
            font-size: 14px;
        }

        /* Related services */

        .related-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px;
        }

        .related-card {
            min-width: 0;
            overflow: hidden;
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .related-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 28px rgba(15, 23, 42, .07);
        }

        .related-image {
            position: relative;
            width: 100%;
            aspect-ratio: 1 / .78;
            overflow: hidden;
            background: #f1f5f9;
        }

        .related-image img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform .3s ease;
        }

        .related-card:hover .related-image img {
            transform: scale(1.04);
        }

        .related-image-placeholder {
            display: grid;
            width: 100%;
            height: 100%;
            place-items: center;
            color: #94a3b8;
            font-size: 11px;
        }

        .related-content {
            padding: 15px;
        }

        .related-category {
            display: inline-block;
            margin-bottom: 8px;

            color: var(--primary);
            font-size: 9px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .4px;
        }

        .related-title {
            display: -webkit-box;
            min-height: 38px;
            margin: 0 0 8px;

            color: var(--text);
            font-size: 12px;
            font-weight: 800;
            line-height: 1.6;

            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .related-description {
            display: -webkit-box;
            min-height: 34px;
            margin: 0 0 10px;

            color: var(--muted);
            font-size: 10px;
            line-height: 1.7;

            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .related-rating {
            display: flex;
            align-items: center;
            gap: 5px;

            margin-bottom: 10px;

            font-size: 10px;
        }

        .related-rating strong {
            color: var(--star);
        }

        .related-rating span {
            color: var(--muted);
        }

        .related-price-label {
            color: var(--muted);
            font-size: 9px;
        }

        .related-price {
            margin: 3px 0 12px;

            color: var(--primary);
            font-size: 15px;
            font-weight: 800;
        }

        .related-duration {
            margin-bottom: 12px;
            color: var(--muted);
            font-size: 10px;
        }

        .related-button {
            display: flex;
            align-items: center;
            justify-content: center;

            width: 100%;
            min-height: 38px;
            padding: 9px;

            background: var(--primary-light);
            color: var(--primary);

            border-radius: 9px;

            font-size: 10px;
            font-weight: 800;
            text-decoration: none;

            transition: .2s ease;
        }

        .related-button:hover {
            background: var(--primary);
            color: white;
        }

        .empty-related {
            grid-column: 1 / -1;

            padding: 30px 15px;
            text-align: center;

            background: white;
            border: 1px solid var(--border);
            border-radius: 15px;

            color: var(--muted);
            font-size: 12px;
        }

        /* Responsive */

        @media (max-width: 900px) {
            .related-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }

            .product-card {
                gap: 25px;
                padding: 22px;
            }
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
                padding: 0 0 20px;
                border-right: 0;
                border-bottom: 1px solid var(--border);
            }

            .product-actions {
                flex-direction: column;
            }

            .related-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 12px;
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

            .related-content {
                padding: 12px;
            }

            .related-price {
                font-size: 13px;
            }
        }
    </style>
</head>

<body>

    <?php
    /*
     * Jika project memiliki navbar terpisah, include di sini.
     *
     * Contoh:
     * require_once __DIR__ . '/includes/navbar.php';
     */
    ?>

    <main class="product-container">

        <!-- BREADCRUMB -->

        <nav class="breadcrumb" aria-label="Breadcrumb">

            <a href="index.php">Beranda</a>

            <span>/</span>

            <span><?= e($nama_kategori); ?></span>

            <span>/</span>

            <span><?= e($nama_layanan); ?></span>

        </nav>

        <!-- DETAIL LAYANAN -->

        <section class="product-card">

            <div class="product-image">

                <?php if ($gambar !== ''): ?>

                    <img
                        src="<?= e($gambar); ?>"
                        alt="<?= e($nama_layanan); ?>"
                        onerror="this.onerror=null;this.src='<?= e($gambar_fallback); ?>';">

                <?php else: ?>

                    <div class="image-placeholder">
                        Gambar tidak tersedia
                    </div>

                <?php endif; ?>

            </div>

            <div class="product-content">

                <span class="category-label">
                    <?= e($nama_kategori); ?>
                </span>

                <h1 class="product-title">
                    <?= e($nama_layanan); ?>
                </h1>

                <div class="product-meta">

                    <span class="rating-inline">
                        ★ <?= number_format($rata_rating, 1); ?>
                    </span>

                    <span>
                        <?= number_format($total_review); ?> ulasan
                    </span>

                    <?php if (!empty($layanan['badge'])): ?>

                        <span>
                            • <?= e($layanan['badge']); ?>
                        </span>

                    <?php endif; ?>

                </div>

                <p class="product-description">
                    <?= !empty($layanan['deskripsi'])
                        ? nl2br(e($layanan['deskripsi']))
                        : 'Informasi detail layanan belum tersedia.'; ?>
                </p>

                <!-- HARGA -->

                <div class="price-box">

                    <div class="price-caption">
                        Estimasi total harga
                    </div>

                    <div class="price-value" id="totalPrice">
                        <?= $rupiah($layanan['harga']); ?>
                    </div>

                    <div class="price-caption" id="durationText">
                        Estimasi:
                        <?= e($layanan['waktu'] ?? 'Sesuai antrean'); ?>
                    </div>

                </div>

                <!-- FORM KERANJANG -->

                <form
                    action="keranjang.php"
                    method="POST"
                    id="productForm">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']); ?>">

                    <input
                        type="hidden"
                        name="action"
                        value="add">

                    <input
                        type="hidden"
                        name="layanan_id"
                        value="<?= (int) $layanan_id; ?>">

                    <!-- VARIAN -->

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

                                            <strong>
                                                <?= e($varian['nama_varian']); ?>
                                            </strong>

                                            <small>
                                                <?= e($varian['durasi_label'] ?? 'Durasi belum ditentukan'); ?>
                                            </small>

                                            <small>
                                                <?= $rupiah($varian['harga']); ?>
                                            </small>

                                        </label>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        </div>

                    <?php else: ?>

                        <p style="color:#dc2626;font-size:12px;">
                            Varian layanan belum tersedia. Silakan hubungi admin.
                        </p>

                    <?php endif; ?>

                    <!-- UKURAN -->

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
                                                <?= $rupiah($ukuran['harga_tambahan']); ?>
                                            </small>

                                        </label>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        </div>

                    <?php endif; ?>

                    <!-- ADDON -->

                    <?php if (!empty($addon_list)): ?>

                        <div class="option-section">

                            <div class="option-heading">

                                <h3>Tambahan Perawatan</h3>

                                <span>Pilih sesuai kebutuhan</span>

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

                                                        <span class="required-label">
                                                            WAJIB
                                                        </span>

                                                    <?php endif; ?>

                                                </strong>

                                                <?php if (!empty($addon['deskripsi'])): ?>

                                                    <small>
                                                        <?= e($addon['deskripsi']); ?>
                                                    </small>

                                                <?php endif; ?>

                                            </label>

                                        </div>

                                        <span class="addon-price">
                                            +<?= $rupiah($addon['harga']); ?>
                                        </span>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        </div>

                    <?php endif; ?>

                    <!-- ACTION -->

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
                        Harga akan menyesuaikan pilihan paket, ukuran, dan tambahan
                        perawatan. Total akhir tetap akan divalidasi kembali oleh
                        sistem saat pesanan diproses.
                    </p>

                </form>

            </div>

        </section>

        <!-- ULASAN PELANGGAN -->

        <section class="review-section" id="reviews">

            <div class="review-card">

                <div class="section-heading">

                    <h2>Ulasan Pelanggan</h2>

                    <p>
                        Pengalaman pelanggan yang telah menyelesaikan pesanan
                        layanan ini.
                    </p>

                </div>

                <!-- RINGKASAN RATING -->

                <div class="review-summary">

                    <div class="rating-total">

                        <span class="rating-number">
                            <?= number_format($rata_rating, 1); ?>
                        </span>

                        <div class="rating-stars">
                            <?= $stars($rata_rating); ?>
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

                                <span>
                                    <?= $bintang; ?> ★
                                </span>

                                <div class="rating-track">

                                    <div
                                        class="rating-fill"
                                        style="width:<?= round($persentase, 2); ?>%">
                                    </div>

                                </div>

                                <span>
                                    <?= $jumlah; ?>
                                </span>

                            </div>

                        <?php endfor; ?>

                    </div>

                </div>

                <!-- DAFTAR REVIEW -->

                <div class="review-list">

                    <?php if (!empty($reviews)): ?>

                        <?php foreach ($reviews as $review): ?>

                            <?php
                            $nama_customer = trim($review['nama_customer'] ?? '');

                            $inisial = $inisialNama($nama_customer);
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
                                            <?= e($formatTanggal($review['created_at'])); ?>
                                        </span>

                                    </div>

                                </div>

                                <div class="review-stars">
                                    <?= $stars($review['rating']); ?>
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

                            Jadilah pelanggan pertama yang memberikan ulasan
                            untuk layanan ini.

                        </div>

                    <?php endif; ?>

                </div>

            </div>

        </section>

        <!-- LAYANAN LAINNYA -->

        <section class="related-section">

            <div class="section-heading">

                <h2>Layanan Lainnya</h2>

                <p>
                    Temukan layanan perawatan sepatu lainnya dari Cuci Disini.
                </p>

            </div>

            <div class="related-grid">

                <?php if (!empty($layanan_lain)): ?>

                    <?php foreach ($layanan_lain as $item): ?>

                        <?php
                        $gambar_item = trim((string) ($item['gambar'] ?? ''));

                        $deskripsi_item = trim((string) ($item['deskripsi'] ?? ''));

                        $rating_item = (float) ($item['rata_rating'] ?? 0);

                        $review_item = (int) ($item['total_review'] ?? 0);
                        ?>

                        <article class="related-card">

                            <!-- GAMBAR -->

                            <div class="related-image">

                                <?php if ($gambar_item !== ''): ?>

                                    <img
                                        src="<?= e($gambar_item); ?>"
                                        alt="<?= e($item['nama_layanan']); ?>"
                                        loading="lazy"
                                        onerror="this.onerror=null;this.src='<?= e($gambar_fallback); ?>';">

                                <?php else: ?>

                                    <div class="related-image-placeholder">
                                        Gambar tidak tersedia
                                    </div>

                                <?php endif; ?>

                            </div>

                            <!-- INFORMASI -->

                            <div class="related-content">

                                <span class="related-category">
                                    <?= e($item['nama_kategori'] ?? 'Layanan'); ?>
                                </span>

                                <h3 class="related-title">
                                    <?= e($item['nama_layanan']); ?>
                                </h3>

                                <p class="related-description">
                                    <?= e($deskripsi_item ?: 'Layanan perawatan sepatu dari Cuci Disini.'); ?>
                                </p>

                                <div class="related-rating">

                                    <strong>
                                        ★ <?= number_format($rating_item, 1); ?>
                                    </strong>

                                    <span>
                                        (<?= number_format($review_item); ?> ulasan)
                                    </span>

                                </div>

                                <div class="related-price-label">
                                    Harga mulai dari
                                </div>

                                <div class="related-price">
                                    <?= $rupiah($item['harga_mulai']); ?>
                                </div>

                                <div class="related-duration">
                                    Estimasi:
                                    <?= e($item['waktu'] ?? 'Sesuai antrean'); ?>
                                </div>

                                <a
                                    href="<?= e($_SERVER['PHP_SELF']); ?>?id=<?= (int) $item['id']; ?>"
                                    class="related-button">

                                    Lihat Detail

                                </a>

                            </div>

                        </article>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="empty-related">
                        Belum ada layanan lainnya yang tersedia.
                    </div>

                <?php endif; ?>

            </div>

        </section>

    </main>

    <!-- JAVASCRIPT -->

    <script>
        const totalPrice = document.getElementById('totalPrice');
        const durationText = document.getElementById('durationText');
        const productForm = document.getElementById('productForm');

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

            /*
             * Harga varian
             */

            if (selectedVariant) {

                total += Number(selectedVariant.dataset.price || 0);

                const duration = selectedVariant.dataset.duration;

                if (duration) {
                    durationText.textContent = 'Estimasi: ' + duration;
                } else {
                    durationText.textContent = 'Estimasi: Sesuai antrean';
                }

            }

            /*
             * Harga ukuran
             */

            const selectedSize = document.querySelector(
                'input[name="ukuran_id"]:checked'
            );

            if (selectedSize) {
                total += Number(selectedSize.dataset.price || 0);
            }

            /*
             * Harga addon
             */

            document.querySelectorAll(
                'input[name="addon_ids[]"]:checked'
            ).forEach((addon) => {

                total += Number(addon.dataset.price || 0);

            });

            /*
             * Tampilkan total
             */

            totalPrice.textContent = formatRupiah(total);
        }

        /*
         * Update harga ketika pilihan berubah
         */

        if (productForm) {

            productForm.querySelectorAll('input').forEach((input) => {

                input.addEventListener('change', updatePrice);

            });

        }

        /*
         * Jalankan saat halaman pertama dibuka
         */

        updatePrice();
    </script>

</body>

</html>