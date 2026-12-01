<?php
session_start();

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/functions/helper.php';

/*
|--------------------------------------------------------------------------
| AUTENTIKASI
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['user_id'])) {
  header('Location: login.php');
  exit;
}

$is_logged_in = true;
$user_id = (int) $_SESSION['user_id'];

/*
|--------------------------------------------------------------------------
| CSRF TOKEN REVIEW
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['csrf_review'])) {
  $_SESSION['csrf_review'] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| JUMLAH KERANJANG
|--------------------------------------------------------------------------
*/

$cart_count = 0;

$stmt_cart = $conn->prepare("
    SELECT COALESCE(SUM(jumlah), 0)
    FROM keranjang
    WHERE user_id = ?
");

if ($stmt_cart) {
  $stmt_cart->bind_param("i", $user_id);
  $stmt_cart->execute();

  $cart_count = (int) $stmt_cart->get_result()->fetch_row()[0];

  $stmt_cart->close();
}

/*
|--------------------------------------------------------------------------
| FLASH MESSAGE
|--------------------------------------------------------------------------
*/

$flash = $_SESSION['flash_pesanan'] ?? '';
unset($_SESSION['flash_pesanan']);

/*
|--------------------------------------------------------------------------
| AMBIL PESANAN, DETAIL, DAN REVIEW
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        p.id,
        p.no_pesanan,
        p.nama_lengkap,
        p.no_wa,
        p.alamat_pengantaran,
        p.total_harga,
        p.biaya_pengantaran,
        p.status_pesanan,
        p.status_pembayaran,
        p.metode_pembayaran,
        p.metode_pengantaran,
        p.jadwal_pelaksanaan,
        p.created_at,

        d.id AS detail_id,
        d.layanan_id,
        d.nama_layanan_snapshot,
        d.nama_varian_snapshot,
        d.ukuran_snapshot,
        d.addon_snapshot,
        d.harga_satuan,
        d.harga_dasar,
        d.harga_tambahan,
        d.jumlah,
        d.subtotal,

        l.gambar,

        (
            SELECT r.id
            FROM reviews r
            WHERE r.pesanan_id = p.id
              AND r.customer_id = p.user_id
            ORDER BY r.created_at DESC, r.id DESC
            LIMIT 1
        ) AS review_id,

        (
            SELECT r.rating
            FROM reviews r
            WHERE r.pesanan_id = p.id
              AND r.customer_id = p.user_id
            ORDER BY r.created_at DESC, r.id DESC
            LIMIT 1
        ) AS review_rating,

        (
            SELECT r.komentar
            FROM reviews r
            WHERE r.pesanan_id = p.id
              AND r.customer_id = p.user_id
            ORDER BY r.created_at DESC, r.id DESC
            LIMIT 1
        ) AS review_komentar

    FROM pesanan p

    LEFT JOIN detail_pesanan d
        ON d.pesanan_id = p.id

    LEFT JOIN layanan l
        ON l.id = d.layanan_id

    WHERE p.user_id = ?

    ORDER BY p.created_at DESC, p.id DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();

$pesanan_list = [];

while ($row = $result->fetch_assoc()) {
  $id = (int) $row['id'];

  /*
    |--------------------------------------------------------------------------
    | INISIALISASI PESANAN
    |--------------------------------------------------------------------------
    */

  if (!isset($pesanan_list[$id])) {
    $pesanan_list[$id] = [
      'id' => $id,
      'no_pesanan' => $row['no_pesanan'],
      'nama_lengkap' => $row['nama_lengkap'],
      'no_wa' => $row['no_wa'],
      'alamat_pengantaran' => $row['alamat_pengantaran'],

      'total_harga' => (float) $row['total_harga'],
      'biaya_pengantaran' => (float) ($row['biaya_pengantaran'] ?? 0),
      'subtotal_layanan' => 0,

      'status_pesanan' => $row['status_pesanan'],
      'status_pembayaran' => $row['status_pembayaran'],
      'metode_pembayaran' => $row['metode_pembayaran'],
      'metode_pengantaran' => $row['metode_pengantaran'],
      'jadwal_pelaksanaan' => $row['jadwal_pelaksanaan'],
      'created_at' => $row['created_at'],

      'detail' => [],

      'review_id' => $row['review_id'],
      'review_rating' => $row['review_rating'],
      'review_komentar' => $row['review_komentar'],
    ];
  }

  /*
    |--------------------------------------------------------------------------
    | DETAIL PESANAN
    |--------------------------------------------------------------------------
    */

  if ($row['detail_id'] !== null) {
    $snapshot = json_decode($row['addon_snapshot'] ?? '', true);

    if (!is_array($snapshot)) {
      $snapshot = [];
    }

    $addons = $snapshot['addons'] ?? [];

    if (!is_array($addons)) {
      $addons = [];
    }

    $subtotal_item = (float) ($row['subtotal'] ?? 0);

    $pesanan_list[$id]['subtotal_layanan'] += $subtotal_item;

    $pesanan_list[$id]['detail'][] = [
      'detail_id' => (int) $row['detail_id'],
      'nama_layanan' => $row['nama_layanan_snapshot'] ?: 'Layanan tidak tersedia',
      'gambar' => $row['gambar'],
      'varian' => $row['nama_varian_snapshot'] ?? '',
      'ukuran' => $row['ukuran_snapshot'] ?? '',
      'addons' => $addons,
      'catatan' => $snapshot['catatan'] ?? '',
      'harga_dasar' => $row['harga_dasar'],
      'harga_tambahan' => $row['harga_tambahan'],
      'harga_satuan' => $row['harga_satuan'],
      'jumlah' => (int) $row['jumlah'],
      'subtotal' => $subtotal_item,
    ];
  }
}

$stmt->close();

/*
|--------------------------------------------------------------------------
| FILTER PESANAN
|--------------------------------------------------------------------------
*/

$filter_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

?>
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <title>Pesanan Saya | Cuci Disini</title>

  <meta name="theme-color" content="#4F46E5">

  <link rel="icon" type="image/x-icon" href="assets/img/logo background putih.jpeg">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

  <link
    rel="stylesheet"
    href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Outfit:wght@400;500;600;700&family=Roboto+Mono:wght@400;500&display=swap">

  <link rel="stylesheet" href="assets/css/styles.css">

  <style>
    /* =====================================================
           HALAMAN PESANAN
        ===================================================== */

    .orders-page {
      width: 100%;
      max-width: 1000px;
      margin: 0 auto;
    }

    .orders-heading {
      margin-bottom: 30px;
    }

    .orders-heading h1 {
      color: #111827;
      font-size: clamp(26px, 4vw, 34px);
      font-weight: 800;
      letter-spacing: -1.2px;
      line-height: 1.2;
    }

    .orders-heading p {
      margin-top: 9px;
      color: #6b7280;
      font-size: 14px;
      line-height: 1.7;
    }

    /* =====================================================
           FLASH MESSAGE
        ===================================================== */

    .order-success {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 15px 18px;
      margin-bottom: 22px;
      border: 1px solid #bbf7d0;
      border-radius: 13px;
      background: #f0fdf4;
      color: #166534;
      font-size: 14px;
    }

    .order-success span {
      display: grid;
      place-items: center;
      width: 28px;
      height: 28px;
      flex-shrink: 0;
      border-radius: 50%;
      background: #dcfce7;
      font-weight: 800;
    }

    /* =====================================================
           ORDER CARD
        ===================================================== */

    .order-card {
      position: relative;
      overflow: hidden;
      padding: 25px;
      margin-bottom: 24px;
      border: 1px solid #e5e7eb;
      border-radius: 18px;
      background: #ffffff;
      box-shadow: 0 4px 18px rgba(15, 23, 42, 0.035);
      transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }

    .order-card:hover {
      border-color: #c7d2fe;
      box-shadow: 0 10px 28px rgba(15, 23, 42, 0.055);
    }

    .order-card.is-new {
      border: 1.5px solid #818cf8;
      background: linear-gradient(145deg, #fafaff 0%, #ffffff 35%);
      box-shadow: 0 8px 28px rgba(79, 70, 229, 0.08);
    }

    .order-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 16px;
      padding-bottom: 20px;
      border-bottom: 1px solid #f1f5f9;
    }

    .order-number {
      color: #111827;
      font-family: 'Roboto Mono', monospace;
      font-size: 14px;
      font-weight: 700;
      overflow-wrap: anywhere;
    }

    .order-date {
      margin-top: 7px;
      color: #9ca3af;
      font-size: 12px;
    }

    /* =====================================================
           STATUS
        ===================================================== */

    .order-statuses {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
    }

    .status {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-height: 29px;
      padding: 6px 11px;
      border-radius: 8px;
      background: #f3f4f6;
      color: #4b5563;
      font-size: 11px;
      font-weight: 750;
      white-space: nowrap;
    }

    .status.pending {
      background: #fffbeb;
      color: #b45309;
    }

    .status.success {
      background: #ecfdf5;
      color: #047857;
    }

    .status.danger {
      background: #fef2f2;
      color: #dc2626;
    }

    .status.info {
      background: #eff6ff;
      color: #2563eb;
    }

    /* =====================================================
           JUDUL BAGIAN
        ===================================================== */

    .order-section-title {
      display: flex;
      align-items: center;
      gap: 8px;
      margin: 24px 0 12px;
      color: #111827;
      font-size: 15px;
      font-weight: 800;
      letter-spacing: -0.2px;
    }

    /* =====================================================
           DETAIL LAYANAN
        ===================================================== */

    .order-detail {
      display: flex;
      align-items: flex-start;
      gap: 16px;
      padding: 18px 0;
      border-bottom: 1px solid #f1f5f9;
    }

    .order-detail:last-child {
      border-bottom: 0;
    }

    .order-product-image,
    .order-product-placeholder {
      width: 82px;
      height: 82px;
      flex-shrink: 0;
      border-radius: 13px;
      background: #f3f4f6;
    }

    .order-product-image {
      object-fit: cover;
      border: 1px solid #f1f5f9;
    }

    .order-product-placeholder {
      display: grid;
      place-items: center;
      color: #9ca3af;
      font-size: 26px;
    }

    .order-product-info {
      flex: 1;
      min-width: 0;
    }

    .order-product-name {
      color: #111827;
      font-size: 14px;
      font-weight: 800;
      line-height: 1.5;
    }

    .order-product-meta {
      margin-top: 7px;
      color: #6b7280;
      font-size: 12px;
      line-height: 1.9;
    }

    .order-product-meta>div {
      overflow-wrap: anywhere;
    }

    .order-product-note {
      padding: 10px 12px;
      margin-top: 10px;
      border: 1px solid #e5e7eb;
      border-radius: 9px;
      background: #f9fafb;
      color: #4b5563;
      font-size: 12px;
      line-height: 1.6;
    }

    .order-product-note strong {
      color: #374151;
    }

    .order-product-price {
      min-width: 105px;
      padding-top: 2px;
      color: #111827;
      font-size: 14px;
      font-weight: 800;
      text-align: right;
      white-space: nowrap;
    }

    .order-product-price small {
      display: block;
      margin-top: 5px;
      color: #9ca3af;
      font-size: 11px;
      font-weight: 500;
    }

    /* =====================================================
           INFORMASI PESANAN
        ===================================================== */

    .order-info {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      overflow: hidden;
      margin-top: 15px;
      padding: 5px 18px;
      border: 1px solid #e5e7eb;
      border-radius: 13px;
      background: #fafafa;
    }

    .info-item {
      min-width: 0;
      padding: 14px 5px;
      border-bottom: 1px solid #f0f0f0;
    }

    .info-item:nth-last-child(-n+2) {
      border-bottom: 0;
    }

    .info-item small {
      display: block;
      margin-bottom: 6px;
      color: #9ca3af;
      font-size: 10px;
      font-weight: 750;
      letter-spacing: 0.07em;
      text-transform: uppercase;
    }

    .info-item strong {
      display: block;
      color: #374151;
      font-size: 13px;
      font-weight: 650;
      line-height: 1.65;
      overflow-wrap: anywhere;
    }

    /* =====================================================
           RINGKASAN BIAYA
        ===================================================== */

    .order-summary-line {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 15px;
      margin-top: 12px;
      color: #6b7280;
      font-size: 13px;
    }

    .order-summary-line span:last-child {
      color: #374151;
      font-weight: 650;
      text-align: right;
    }

    .order-summary-line.first {
      padding-top: 19px;
      margin-top: 20px;
      border-top: 1px dashed #e5e7eb;
    }

    .order-total {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 15px;
      padding-top: 17px;
      margin-top: 16px;
      border-top: 1px solid #e5e7eb;
      color: #111827;
      font-size: 15px;
      font-weight: 800;
    }

    .order-total strong {
      color: #4f46e5;
      font-size: 21px;
      font-weight: 800;
      white-space: nowrap;
    }

    /* =====================================================
           WHATSAPP
        ===================================================== */

    .btn-whatsapp-order {
      display: flex;
      justify-content: center;
      align-items: center;
      gap: 9px;
      width: 100%;
      min-height: 48px;
      padding: 13px 18px;
      margin-top: 22px;
      border: 1px solid #22c55e;
      border-radius: 11px;
      background: #22c55e;
      color: #ffffff;
      font-size: 13px;
      font-weight: 800;
      text-decoration: none;
      transition: all 0.2s ease;
    }

    .btn-whatsapp-order:hover {
      border-color: #16a34a;
      background: #16a34a;
      box-shadow: 0 5px 14px rgba(34, 197, 94, 0.2);
      transform: translateY(-1px);
    }

    .btn-whatsapp-order span {
      font-size: 17px;
    }

    /* =====================================================
           REVIEW
        ===================================================== */

    .review-section {
      padding: 22px;
      margin-top: 24px;
      border: 1px solid #e0e7ff;
      border-radius: 15px;
      background: #fafaff;
    }

    .review-heading {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 12px;
      margin-bottom: 20px;
    }

    .review-heading .order-section-title {
      margin: 0 0 6px;
    }

    .review-description {
      color: #6b7280;
      font-size: 13px;
      line-height: 1.6;
    }

    .review-icon {
      display: grid;
      place-items: center;
      width: 36px;
      height: 36px;
      flex-shrink: 0;
      border-radius: 10px;
      background: #eef2ff;
      color: #4f46e5;
      font-size: 20px;
    }

    .rating-field {
      margin-bottom: 20px;
    }

    .rating-label,
    .comment-field label {
      display: block;
      margin-bottom: 9px;
      color: #374151;
      font-size: 13px;
      font-weight: 750;
    }

    /* Bintang disusun dari kiri 1 sampai 5 */

    .star-rating {
      display: inline-flex;
      flex-direction: row-reverse;
      justify-content: flex-end;
      gap: 5px;
    }

    .star-rating input {
      display: none;
    }

    .star-rating label {
      font-size: 32px;
      color: #d1d5db;
      cursor: pointer;
      transition: color 0.2s ease;
    }

    .star-rating label:hover,
    .star-rating label:hover~label,
    .star-rating input:checked~label {
      color: #f59e0b;
    }

    .star-rating input:focus-visible+label {
      outline: 2px solid #4f46e5;
      outline-offset: 4px;
      border-radius: 3px;
    }

    .rating-hint {
      margin-top: 9px;
      color: #9ca3af;
      font-size: 12px;
    }

    .comment-field {
      margin-bottom: 16px;
    }

    .comment-field label span {
      color: #9ca3af;
      font-size: 11px;
      font-weight: 500;
    }

    .comment-field textarea {
      box-sizing: border-box;
      width: 100%;
      min-height: 100px;
      padding: 12px 14px;
      border: 1px solid #d1d5db;
      border-radius: 10px;
      outline: none;
      background: #ffffff;
      color: #374151;
      font: inherit;
      font-size: 13px;
      line-height: 1.6;
      resize: vertical;
      transition: border-color 0.2s, box-shadow 0.2s;
    }

    .comment-field textarea:focus {
      border-color: #818cf8;
      box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
    }

    .comment-field textarea::placeholder {
      color: #9ca3af;
    }

    .btn-review {
      display: flex;
      justify-content: center;
      align-items: center;
      gap: 9px;
      width: 100%;
      min-height: 46px;
      padding: 12px;
      border: none;
      border-radius: 10px;
      background: #4f46e5;
      color: #ffffff;
      font: inherit;
      font-size: 13px;
      font-weight: 750;
      cursor: pointer;
      transition: background 0.2s, transform 0.2s;
    }

    .btn-review:hover {
      background: #4338ca;
      transform: translateY(-1px);
    }

    .btn-review span {
      font-size: 17px;
    }

    /* REVIEW SUDAH DIKIRIM */

    .review-submitted {
      padding: 16px;
      border: 1px solid #e5e7eb;
      border-radius: 11px;
      background: #ffffff;
    }

    .review-submitted-label {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-bottom: 13px;
      color: #047857;
      font-size: 13px;
      font-weight: 750;
    }

    .review-submitted-label span {
      display: grid;
      place-items: center;
      width: 22px;
      height: 22px;
      border-radius: 50%;
      background: #dcfce7;
    }

    .review-stars {
      color: #f59e0b;
      font-size: 25px;
      letter-spacing: 3px;
    }

    .review-rating-text {
      margin-top: 4px;
      color: #9ca3af;
      font-size: 12px;
    }

    .review-comment {
      padding: 12px;
      margin-top: 13px;
      border-radius: 9px;
      background: #f9fafb;
      color: #4b5563;
      font-size: 13px;
      line-height: 1.7;
      overflow-wrap: anywhere;
    }

    /* =====================================================
           PESANAN KOSONG
        ===================================================== */

    .empty-orders {
      padding: 65px 22px;
      border: 1px solid #e5e7eb;
      border-radius: 18px;
      background: #ffffff;
      box-shadow: 0 4px 18px rgba(15, 23, 42, 0.025);
      text-align: center;
    }

    .empty-orders-icon {
      display: grid;
      place-items: center;
      width: 68px;
      height: 68px;
      margin: 0 auto 20px;
      border-radius: 20px;
      background: #eef2ff;
      color: #4f46e5;
      font-size: 29px;
    }

    .empty-orders h2 {
      margin-bottom: 9px;
      color: #111827;
      font-size: 21px;
      font-weight: 800;
    }

    .empty-orders p {
      max-width: 420px;
      margin: 0 auto 23px;
      color: #6b7280;
      font-size: 13px;
      line-height: 1.8;
    }

    /* =====================================================
           RESPONSIVE
        ===================================================== */

    @media (max-width: 700px) {
      .orders-page {
        max-width: 100%;
      }

      .orders-heading {
        margin-bottom: 22px;
      }

      .order-card {
        padding: 19px;
        margin-bottom: 18px;
        border-radius: 15px;
      }

      .order-header {
        align-items: flex-start;
        flex-direction: column;
        gap: 12px;
      }

      .order-statuses {
        gap: 7px;
      }

      .order-section-title {
        margin-top: 21px;
        font-size: 14px;
      }

      .order-detail {
        flex-wrap: wrap;
        gap: 12px;
        padding: 16px 0;
      }

      .order-product-image,
      .order-product-placeholder {
        width: 66px;
        height: 66px;
        border-radius: 10px;
      }

      .order-product-info {
        flex: 1;
        min-width: 0;
      }

      .order-product-price {
        width: 100%;
        min-width: 0;
        padding: 0 0 0 78px;
        text-align: left;
        font-size: 13px;
      }

      .order-product-price small {
        display: inline;
        margin-left: 5px;
      }

      .order-info {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        padding: 4px 12px;
      }

      .info-item {
        padding: 12px 4px;
      }

      .info-item:nth-last-child(-n+2) {
        border-bottom: 1px solid #f0f0f0;
      }

      .info-item:last-child {
        border-bottom: 0;
      }

      .info-item strong {
        font-size: 12px;
      }

      .order-total strong {
        font-size: 19px;
      }

      .review-section {
        padding: 17px;
      }
    }

    @media (max-width: 400px) {
      .order-card {
        padding: 15px;
      }

      .order-info {
        grid-template-columns: 1fr;
      }

      .info-item,
      .info-item:nth-last-child(-n+2) {
        border-bottom: 1px solid #f0f0f0;
      }

      .info-item:last-child {
        border-bottom: 0;
      }

      .order-total {
        font-size: 13px;
      }

      .order-total strong {
        font-size: 17px;
      }

      .status {
        padding: 5px 9px;
        font-size: 10px;
      }

      .star-rating label {
        font-size: 33px;
      }
    }
  </style>
</head>

<body>

  <!-- =====================================================
         HEADER
    ====================================================== -->

  <header class="site-header">
    <div class="container">

      <a href="index.php" class="brand">
        <span class="brand-mark">C</span>
        cuci disini
      </a>

      <div class="icon-row">

        <a href="profile.php" class="icon-btn" aria-label="Profil Saya">
          <svg width="20" height="20" viewBox="0 0 24 24"
            fill="none" stroke="currentColor" stroke-width="2"
            stroke-linecap="round">
            <circle cx="12" cy="8" r="4" />
            <path d="M4 21c0-4 4-7 8-7s8 3 8 7" />
          </svg>
        </a>

        <a href="keranjang.php" class="icon-btn icon-btn--cart" aria-label="Keranjang">
          <svg width="20" height="20" viewBox="0 0 24 24"
            fill="none" stroke="currentColor" stroke-width="2"
            stroke-linecap="round" stroke-linejoin="round">
            <path d="M6 2l-2 5v13a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7l-2-5z" />
            <path d="M4 7h16" />
            <path d="M16 11a4 4 0 0 1-8 0" />
          </svg>

          <?php if ($cart_count > 0): ?>
            <span class="count"><?= $cart_count ?></span>
          <?php endif; ?>
        </a>

        <button class="nav-toggle" aria-label="Open menu" aria-expanded="false">
          ≡
        </button>

      </div>
    </div>
  </header>

  <!-- =====================================================
         NAVIGASI
    ====================================================== -->

  <nav class="nav-bar" aria-label="Primary">
    <div class="container">

      <a href="layanan.php" class="all-cats">
        <svg width="16" height="16" viewBox="0 0 24 24"
          fill="none" stroke="currentColor" stroke-width="2.4"
          stroke-linecap="round">
          <line x1="3" y1="6" x2="21" y2="6" />
          <line x1="3" y1="12" x2="21" y2="12" />
          <line x1="3" y1="18" x2="21" y2="18" />
        </svg>
        Semua Layanan
      </a>

      <div class="main-nav">
        <a href="index.php">Home</a>
        <a href="layanan.php">Layanan</a>
        <a href="pesanan.php" aria-current="page">Pesanan</a>
        <a href="kontak.php">Kontak</a>
        <a href="feedback.php">Feedback</a>
        <a href="kebijakan.php">Kebijakan</a>
      </div>

    </div>
  </nav>

  <!-- =====================================================
         MOBILE DRAWER
    ====================================================== -->

  <div class="drawer" id="drawer" aria-hidden="true">

    <div class="drawer-head">
      <a href="index.php" class="brand">
        <span class="brand-mark">C</span>
        Cuci Disini
      </a>

      <button class="drawer-close" aria-label="Close menu">
        Close ✕
      </button>
    </div>

    <a href="index.php">Home</a>
    <a href="layanan.php">Layanan</a>
    <a href="pesanan.php">Pesanan</a>
    <a href="kontak.php">Kontak</a>
    <a href="feedback.php">Feedback</a>
    <a href="kebijakan.php">Kebijakan</a>
    <a href="profile.php">Profil Saya</a>
    <a href="logout.php">Keluar</a>

  </div>

  <!-- =====================================================
         KONTEN UTAMA
    ====================================================== -->

  <main id="main" class="section">
    <div class="container">

      <div class="orders-page">

        <div class="orders-heading">
          <h1>Pesanan Saya</h1>
          <p>
            Pantau pesanan, rincian layanan, dan status pembayaran kamu.
          </p>
        </div>

        <!-- FLASH MESSAGE -->

        <?php if ($flash !== ''): ?>
          <div class="order-success">
            <span>✓</span>
            <strong><?= e($flash) ?></strong>
          </div>
        <?php endif; ?>

        <!-- PESANAN KOSONG -->

        <?php if (empty($pesanan_list)): ?>

          <div class="empty-orders">
            <div class="empty-orders-icon">🧺</div>

            <h2>Belum Ada Pesanan</h2>

            <p>
              Sepertinya kamu belum punya transaksi.
              Yuk, temukan layanan yang cocok untuk barangmu.
            </p>

            <a href="layanan.php" class="btn">
              Jelajahi Layanan
            </a>
          </div>

        <?php else: ?>

          <!-- DAFTAR PESANAN -->

          <?php foreach ($pesanan_list as $pesanan): ?>

            <?php
            $is_new_order = (
              $filter_id > 0 &&
              $filter_id === $pesanan['id']
            );

            $status_pesanan = strtolower(trim((string) $pesanan['status_pesanan']));
            $status_pembayaran = strtolower(trim((string) $pesanan['status_pembayaran']));

            // Jumlah item detail pesanan
            $jumlah_item = count($pesanan['detail']);

            // Status pesanan
            $status_pesanan_class = 'status';

            if ($status_pesanan === 'pending') {
              $status_pesanan_class .= ' pending';
            } elseif ($status_pesanan === 'diproses') {
              $status_pesanan_class .= ' info';
            } elseif (in_array($status_pesanan, ['selesai', 'completed'], true)) {
              $status_pesanan_class .= ' success';
            } elseif (in_array($status_pesanan, ['dibatalkan', 'cancelled'], true)) {
              $status_pesanan_class .= ' danger';
            }

            // Status pembayaran
            $status_bayar_class = 'status';

            if (in_array($status_pembayaran, ['paid', 'lunas', 'berhasil'], true)) {
              $status_bayar_class .= ' success';
            } elseif (in_array($status_pembayaran, ['unpaid', 'belum dibayar'], true)) {
              $status_bayar_class .= ' pending';
            } elseif (in_array($status_pembayaran, ['failed', 'gagal', 'refunded'], true)) {
              $status_bayar_class .= ' danger';
            }

            // Biaya pengantaran dari database
            $biaya_pengantaran = (float) $pesanan['biaya_pengantaran'];

            // Kelayakan memberikan review
            $boleh_review = (
              in_array($status_pembayaran, ['paid', 'lunas', 'berhasil'], true) &&
              in_array($status_pesanan, ['selesai', 'completed'], true)
            );

            // Rating yang tersimpan
            $review_rating = (int) ($pesanan['review_rating'] ?? 0);
            $review_rating = max(0, min(5, $review_rating));
            ?>

            <article
              class="order-card <?= $is_new_order ? 'is-new' : '' ?>"
              id="pesanan-<?= $pesanan['id'] ?>">

              <!-- HEADER PESANAN -->

              <div class="order-header">

                <div>
                  <div class="order-number">
                    <?= e($pesanan['no_pesanan']) ?>
                  </div>

                  <div class="order-date">
                    Dipesan pada
                    <?= !empty($pesanan['created_at'])
                      ? date('d M Y, H:i', strtotime($pesanan['created_at']))
                      : '-' ?>
                  </div>
                </div>

                <div class="order-statuses">

                  <span class="<?= $status_pesanan_class ?>">
                    <?= e($pesanan['status_pesanan']) ?>
                  </span>

                  <span class="<?= $status_bayar_class ?>">
                    <?= e($pesanan['status_pembayaran']) ?>
                  </span>

                </div>
              </div>

              <!-- RINCIAN LAYANAN -->

              <h3 class="order-section-title">
                Rincian Pesanan

                <span style="color:#9ca3af;font-weight:400;font-size:13px;">
                  (<?= $jumlah_item ?> item)
                </span>
              </h3>

              <?php if (!empty($pesanan['detail'])): ?>

                <?php foreach ($pesanan['detail'] as $detail): ?>

                  <div class="order-detail">

                    <?php if (!empty($detail['gambar'])): ?>

                      <img
                        src="<?= e($detail['gambar']) ?>"
                        alt="<?= e($detail['nama_layanan']) ?>"
                        class="order-product-image"
                        loading="lazy">

                    <?php else: ?>

                      <div class="order-product-placeholder">
                        🧼
                      </div>

                    <?php endif; ?>

                    <div class="order-product-info">

                      <div class="order-product-name">
                        <?= e($detail['nama_layanan']) ?>
                      </div>

                      <div class="order-product-meta">

                        <?php if ($detail['varian'] !== ''): ?>
                          <div>
                            Varian:
                            <?= e($detail['varian']) ?>
                          </div>
                        <?php endif; ?>

                        <?php if ($detail['ukuran'] !== ''): ?>
                          <div>
                            Ukuran:
                            <?= e($detail['ukuran']) ?>
                          </div>
                        <?php endif; ?>

                        <?php if (!empty($detail['addons'])): ?>

                          <?php
                          $addon_names = [];

                          foreach ($detail['addons'] as $addon) {
                            if (is_array($addon) && !empty($addon['nama'])) {
                              $addon_names[] = $addon['nama'];
                            } elseif (is_string($addon) && $addon !== '') {
                              $addon_names[] = $addon;
                            }
                          }
                          ?>

                          <?php if (!empty($addon_names)): ?>
                            <div>
                              Addon:
                              <?= e(implode(', ', $addon_names)) ?>
                            </div>
                          <?php endif; ?>

                        <?php endif; ?>

                        <div>
                          <?= (int) $detail['jumlah'] ?>
                          ×
                          <?= formatRupiah($detail['harga_satuan']) ?>
                        </div>

                      </div>

                      <?php if (!empty($detail['catatan'])): ?>

                        <div class="order-product-note">
                          <strong>Catatan:</strong>
                          <?= e($detail['catatan']) ?>
                        </div>

                      <?php endif; ?>

                    </div>

                    <div class="order-product-price">
                      <?= formatRupiah($detail['subtotal']) ?>
                      <small>Subtotal</small>
                    </div>

                  </div>

                <?php endforeach; ?>

              <?php else: ?>

                <p style="color:#9ca3af;font-size:13px;">
                  Detail layanan tidak tersedia.
                </p>

              <?php endif; ?>

              <!-- INFORMASI PESANAN -->

              <h3 class="order-section-title">
                Informasi Pesanan
              </h3>

              <div class="order-info">

                <div class="info-item">
                  <small>Nama Pelanggan</small>
                  <strong><?= e($pesanan['nama_lengkap']) ?></strong>
                </div>

                <div class="info-item">
                  <small>Nomor WhatsApp</small>
                  <strong><?= e($pesanan['no_wa']) ?></strong>
                </div>

                <div class="info-item">
                  <small>Metode Pengantaran</small>
                  <strong><?= e($pesanan['metode_pengantaran']) ?></strong>
                </div>

                <div class="info-item">
                  <small>Jadwal Pelaksanaan</small>

                  <strong>
                    <?= !empty($pesanan['jadwal_pelaksanaan'])
                      ? date('d M Y, H:i', strtotime($pesanan['jadwal_pelaksanaan']))
                      : '-' ?>
                  </strong>
                </div>

                <div class="info-item">
                  <small>Metode Pembayaran</small>
                  <strong><?= e($pesanan['metode_pembayaran']) ?></strong>
                </div>

                <div class="info-item">
                  <small>Status Pembayaran</small>
                  <strong><?= e($pesanan['status_pembayaran']) ?></strong>
                </div>

                <div class="info-item" style="grid-column:1/-1;">
                  <small>Alamat Pengantaran</small>
                  <strong>
                    <?= nl2br(e($pesanan['alamat_pengantaran'])) ?>
                  </strong>
                </div>

              </div>

              <!-- RINGKASAN BIAYA -->

              <div class="order-summary-line first">
                <span>Subtotal Layanan</span>

                <span>
                  <?= formatRupiah($pesanan['subtotal_layanan']) ?>
                </span>
              </div>

              <div class="order-summary-line">
                <span>Biaya Pengantaran</span>

                <span>
                  <?php if ($biaya_pengantaran > 0): ?>

                    <?= formatRupiah($biaya_pengantaran) ?>

                  <?php else: ?>

                    <span style="color:#16a34a;font-weight:700;">
                      Gratis
                    </span>

                  <?php endif; ?>
                </span>
              </div>

              <div class="order-total">
                <span>Total Pembayaran</span>

                <strong>
                  <?= formatRupiah($pesanan['total_harga']) ?>
                </strong>
              </div>

              <!-- WHATSAPP ADMIN -->

              <a
                href="<?= e(buatLinkWhatsAppPesanan($pesanan)) ?>"
                target="_blank"
                rel="noopener noreferrer"
                class="btn-whatsapp-order">

                <span>💬</span>
                Hubungi Admin via WhatsApp

              </a>

              <!-- REVIEW -->

              <?php if ($boleh_review): ?>

                <div class="review-section">

                  <div class="review-heading">

                    <div>
                      <h3 class="order-section-title">
                        Review Pesanan
                      </h3>

                      <p class="review-description">
                        Bagaimana pengalaman kamu menggunakan layanan kami?
                      </p>
                    </div>

                    <span class="review-icon">✦</span>

                  </div>

                  <?php if (!empty($pesanan['review_id'])): ?>

                    <!-- REVIEW SUDAH DIKIRIM -->

                    <div class="review-submitted">

                      <div class="review-submitted-label">
                        <span>✓</span>
                        Review berhasil dikirim
                      </div>

                      <div class="review-stars">
                        <?= str_repeat('★', $review_rating) ?><?= str_repeat('☆', 5 - $review_rating) ?>
                      </div>

                      <div class="review-rating-text">
                        <?= $review_rating ?> dari 5 bintang
                      </div>

                      <?php if (!empty($pesanan['review_komentar'])): ?>

                        <div class="review-comment">
                          <?= nl2br(e($pesanan['review_komentar'])) ?>
                        </div>

                      <?php endif; ?>

                    </div>

                  <?php else: ?>

                    <!-- FORM REVIEW -->

                    <form
                      action="handlers/review_handler.php"
                      method="POST">

                      <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_review']) ?>">

                      <input
                        type="hidden"
                        name="pesanan_id"
                        value="<?= (int) $pesanan['id'] ?>">

                      <div class="rating-field">

                        <label class="rating-label">
                          Berikan Rating
                        </label>

                        <div class="star-rating">

                          <?php for ($i = 5; $i >= 1; $i--): ?>

                            <input
                              type="radio"
                              name="rating"
                              id="rating-<?= (int) $pesanan['id'] ?>-<?= $i ?>"
                              value="<?= $i ?>"
                              required>

                            <label
                              for="rating-<?= (int) $pesanan['id'] ?>-<?= $i ?>"
                              title="<?= $i ?> bintang">
                              ★
                            </label>

                          <?php endfor; ?>

                        </div>

                        <p class="rating-hint">
                          Pilih bintang sesuai pengalaman kamu.
                        </p>

                      </div>

                      <div class="comment-field">

                        <label for="komentar-<?= $pesanan['id'] ?>">
                          Ceritakan Pengalaman Kamu
                          <span>(Opsional)</span>
                        </label>

                        <textarea
                          name="komentar"
                          id="komentar-<?= $pesanan['id'] ?>"
                          rows="3"
                          maxlength="1000"
                          placeholder="Tulis pengalaman kamu menggunakan layanan Cuci Disini..."></textarea>

                      </div>

                      <button
                        type="submit"
                        class="btn-review">

                        Kirim Review
                        <span>→</span>

                      </button>

                    </form>

                  <?php endif; ?>

                </div>

              <?php endif; ?>

            </article>

          <?php endforeach; ?>

        <?php endif; ?>

      </div>
    </div>
  </main>

  <!-- =====================================================
         FOOTER
    ====================================================== -->

  <footer class="site-footer">

    <div class="container">

      <div class="footer-grid">

        <div class="footer-brand">

          <div class="mark">
            <span class="brand-mark">C</span>
            Cuci Disini
          </div>

          <p>
            Cuci sepatu, tas, dan barang pribadi. Sejak 2025.
          </p>

        </div>

        <div class="footer-col">

          <h4>Akun</h4>

          <ul>
            <li><a href="profile.php">Profil Saya</a></li>
            <li><a href="pesanan.php">Pesanan Saya</a></li>
            <li><a href="keranjang.php">Keranjang</a></li>
            <li><a href="logout.php">Keluar</a></li>
          </ul>

        </div>

        <div class="footer-col">

          <h4>Tentang Kami</h4>

          <ul>
            <li><a href="kontak.php">Kontak</a></li>
            <li><a href="feedback.php">Feedback &amp; Saran</a></li>
            <li><a href="layanan.php">Semua Layanan</a></li>
          </ul>

        </div>

      </div>

      <div class="footer-bottom">
        <span>
          © <?= date('Y') ?> Cuci Disini. All rights reserved.
        </span>
      </div>

    </div>

  </footer>

  <script src="assets/js/main.js" defer></script>

</body>

</html>