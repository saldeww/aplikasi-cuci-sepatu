<?php
session_start();

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/functions/helper.php';

// Pastikan pengguna sudah login
if (!isset($_SESSION['user_id'])) {
  header('Location: login.php');
  exit;
}

$is_logged_in = true;
$user_id = (int) $_SESSION['user_id'];

if (empty($_SESSION['csrf_review'])) {
  $_SESSION['csrf_review'] = bin2hex(random_bytes(32));
}

// Jumlah item di keranjang untuk header
$cart_count = 0;
$stmt_cart = $conn->prepare("SELECT COALESCE(SUM(jumlah), 0) FROM keranjang WHERE user_id = ?");
if ($stmt_cart) {
  $stmt_cart->bind_param("i", $user_id);
  $stmt_cart->execute();
  $cart_count = (int) $stmt_cart->get_result()->fetch_row()[0];
  $stmt_cart->close();
}

// Ambil flash message
$flash = $_SESSION['flash_pesanan'] ?? '';
unset($_SESSION['flash_pesanan']);

// Ambil pesanan pengguna
$stmt = $conn->prepare("
    SELECT
        p.id,
        p.no_pesanan,
        p.nama_lengkap,
        p.no_wa,
        p.alamat_pengantaran,
        p.total_harga,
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
        r.id AS review_id,
        r.rating AS review_rating,
        r.komentar AS review_komentar
    FROM pesanan p
    LEFT JOIN detail_pesanan d ON d.pesanan_id = p.id
    LEFT JOIN layanan l ON l.id = d.layanan_id
    LEFT JOIN reviews r
        ON r.pesanan_id = p.id
        AND r.customer_id = p.user_id
    WHERE p.user_id = ?
    ORDER BY p.created_at DESC, p.id DESC
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();

$pesanan_list = [];

while ($row = $result->fetch_assoc()) {
  $id = (int) $row['id'];

  if (!isset($pesanan_list[$id])) {
    $pesanan_list[$id] = [
      'id' => $id,
      'no_pesanan' => $row['no_pesanan'],
      'nama_lengkap' => $row['nama_lengkap'],
      'no_wa' => $row['no_wa'],
      'alamat_pengantaran' => $row['alamat_pengantaran'],
      'total_harga' => (float) $row['total_harga'],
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

  if ($row['detail_id'] !== null) {
    $snapshot = json_decode($row['addon_snapshot'] ?? '', true);

    if (!is_array($snapshot)) {
      $snapshot = [];
    }

    $addons = $snapshot['addons'] ?? [];

    if (!is_array($addons)) {
      $addons = [];
    }

    $subtotal_item = (float) $row['subtotal'];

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
      'jumlah' => $row['jumlah'],
      'subtotal' => $subtotal_item
    ];
  }
}

$stmt->close();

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
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Outfit:wght@400;500;600;700&family=Roboto+Mono:wght@400;500&display=swap">
  <link rel="stylesheet" href="assets/css/styles.css">

  <style>
    .orders-page {
      max-width: 1050px;
      margin: 0 auto;
    }

    .orders-heading {
      margin-bottom: 28px;
    }

    .orders-heading h1 {
      font-size: clamp(24px, 4vw, 32px);
      font-weight: 800;
      letter-spacing: -0.02em;
      color: #111827;
    }

    .orders-heading p {
      color: #6b7280;
      font-size: 14px;
      line-height: 1.7;
      margin-top: 6px;
    }

    .order-card {
      background: #fff;
      border: 1px solid #e5e7eb;
      border-radius: 18px;
      padding: 24px;
      margin-bottom: 22px;
      box-shadow: 0 3px 12px rgba(15, 23, 42, 0.025);
      transition: border-color 0.2s, box-shadow 0.2s;
    }

    .order-card:hover {
      border-color: #c7d2fe;
      box-shadow: 0 8px 24px rgba(15, 23, 42, 0.055);
    }

    .order-card.is-new {
      border: 2px solid #4f46e5;
      background: linear-gradient(to bottom, #fafaff, #fff 150px);
      box-shadow: 0 8px 25px rgba(79, 70, 229, 0.08);
    }

    .order-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 16px;
      flex-wrap: wrap;
      padding-bottom: 20px;
      border-bottom: 1px solid #f1f5f9;
    }

    .order-number {
      font-family: 'Roboto Mono', monospace;
      font-size: 15px;
      font-weight: 700;
      color: #111827;
      overflow-wrap: anywhere;
    }

    .order-date {
      color: #6b7280;
      font-size: 12px;
      margin-top: 5px;
    }

    .order-statuses {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
    }

    .status {
      display: inline-flex;
      align-items: center;
      padding: 6px 12px;
      border-radius: 999px;
      font-size: 11px;
      font-weight: 700;
      letter-spacing: 0.02em;
      white-space: nowrap;
      background: #f3f4f6;
      color: #374151;
    }

    .status.pending {
      background: #fef3c7;
      color: #92400e;
    }

    .status.success {
      background: #dcfce7;
      color: #166534;
    }

    .status.danger {
      background: #fee2e2;
      color: #991b1b;
    }

    .status.info {
      background: #dbeafe;
      color: #1e40af;
    }

    .order-section-title {
      font-size: 15px;
      font-weight: 750;
      margin: 22px 0 12px;
      color: #111827;
    }

    .order-detail {
      display: flex;
      align-items: flex-start;
      gap: 16px;
      padding: 17px 0;
      border-bottom: 1px solid #f1f5f9;
    }

    .order-detail:last-child {
      border-bottom: 0;
    }

    .order-product-image,
    .order-product-placeholder {
      width: 78px;
      height: 78px;
      flex-shrink: 0;
      border-radius: 12px;
      background: #f3f4f6;
    }

    .order-product-image {
      object-fit: cover;
    }

    .order-product-placeholder {
      display: grid;
      place-items: center;
      color: #9ca3af;
      font-size: 24px;
    }

    .order-product-info {
      flex: 1;
      min-width: 0;
    }

    .order-product-name {
      font-size: 14px;
      font-weight: 750;
      color: #111827;
    }

    .order-product-meta {
      color: #6b7280;
      font-size: 12px;
      line-height: 1.75;
      margin-top: 5px;
    }

    .order-product-note {
      margin-top: 8px;
      padding: 9px 12px;
      background: #f9fafb;
      border-radius: 9px;
      color: #4b5563;
      font-size: 12px;
    }

    .order-product-price {
      text-align: right;
      white-space: nowrap;
      font-size: 14px;
      font-weight: 750;
      color: #111827;
    }

    .order-product-price small {
      display: block;
      color: #6b7280;
      font-size: 12px;
      font-weight: 400;
      margin-top: 4px;
    }

    .order-info {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 18px;
      margin-top: 22px;
      padding: 20px;
      background: #f8fafc;
      border: 1px solid #f1f5f9;
      border-radius: 13px;
    }

    .info-item {
      min-width: 0;
    }

    .info-item small {
      display: block;
      color: #6b7280;
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      margin-bottom: 5px;
    }

    .info-item strong {
      display: block;
      color: #111827;
      font-size: 13px;
      font-weight: 650;
      overflow-wrap: anywhere;
      line-height: 1.6;
    }

    .order-summary-line {
      display: flex;
      justify-content: space-between;
      gap: 12px;
      margin-top: 10px;
      color: #4b5563;
      font-size: 14px;
    }

    .order-summary-line.first {
      margin-top: 18px;
      padding-top: 16px;
      border-top: 1px solid #e5e7eb;
    }

    .order-total {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
      margin-top: 16px;
      padding-top: 16px;
      border-top: 1px solid #e5e7eb;
      font-weight: 800;
      font-size: 16px;
    }

    .order-total strong {
      color: #4f46e5;
      font-size: 20px;
    }

    .order-success {
      padding: 15px 18px;
      border-radius: 12px;
      background: #dcfce7;
      color: #166534;
      margin-bottom: 22px;
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 14px;
    }

    .empty-orders {
      background: #fff;
      padding: 60px 20px;
      border-radius: 18px;
      text-align: center;
      border: 1px solid #e5e7eb;
      box-shadow: 0 5px 20px rgba(15, 23, 42, 0.03);
    }

    .empty-orders-icon {
      width: 64px;
      height: 64px;
      display: grid;
      place-items: center;
      border-radius: 50%;
      background: #eef2ff;
      color: #4f46e5;
      font-size: 28px;
      margin: 0 auto 18px;
    }

    .empty-orders h2 {
      font-size: 21px;
      margin-bottom: 8px;
    }

    .empty-orders p {
      max-width: 420px;
      color: #6b7280;
      margin: 0 auto 22px;
      line-height: 1.7;
    }

    .btn-whatsapp-order {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      width: 100%;
      margin-top: 20px;
      padding: 13px 18px;
      border-radius: 11px;
      background: #25D366;
      color: #fff;
      font-weight: 700;
      font-size: 14px;
      text-decoration: none;
      transition: background 0.2s, transform 0.2s;
    }

    .btn-whatsapp-order:hover {
      background: #1da851;
      transform: translateY(-1px);
    }

    .review-section {
      margin-top: 22px;
      padding: 20px;
      background: #fafaff;
      border: 1px solid #e0e7ff;
      border-radius: 14px;
    }

    .review-section label {
      display: block;
      margin-top: 14px;
      margin-bottom: 6px;
      color: #374151;
      font-size: 13px;
      font-weight: 650;
    }

    .review-section select,
    .review-section textarea {
      box-sizing: border-box;
      width: 100%;
      padding: 12px;
      border: 1px solid #d1d5db;
      border-radius: 10px;
      font: inherit;
      font-size: 14px;
      background: #fff;
      outline: none;
      transition: border-color 0.2s, box-shadow 0.2s;
    }

    .review-section select:focus,
    .review-section textarea:focus {
      border-color: #4f46e5;
      box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }

    .review-section textarea {
      min-height: 96px;
      resize: vertical;
    }

    .btn-review {
      display: inline-flex;
      justify-content: center;
      align-items: center;
      width: 100%;
      padding: 13px;
      margin-top: 14px;
      border: none;
      border-radius: 10px;
      background: #4f46e5;
      color: #fff;
      font: inherit;
      font-size: 14px;
      font-weight: 700;
      cursor: pointer;
      transition: background 0.2s, transform 0.2s;
    }

    .btn-review:hover {
      background: #4338ca;
      transform: translateY(-1px);
    }

    .review-stars {
      color: #f59e0b;
      font-size: 22px;
      letter-spacing: 3px;
    }

    .review-comment {
      margin-top: 8px;
      color: #4b5563;
      line-height: 1.6;
      overflow-wrap: anywhere;
    }

    @media (max-width: 600px) {
      .order-card {
        padding: 17px;
        border-radius: 14px;
      }

      .order-header {
        align-items: flex-start;
        flex-direction: column;
      }

      .order-info {
        grid-template-columns: 1fr;
        padding: 15px;
        gap: 15px;
      }

      .order-detail {
        flex-wrap: wrap;
        gap: 12px;
      }

      .order-product-image,
      .order-product-placeholder {
        width: 64px;
        height: 64px;
      }

      .order-product-price {
        width: 100%;
        text-align: right;
        font-size: 13px;
      }

      .order-product-price small {
        display: inline;
        margin-left: 5px;
      }

      .order-total {
        font-size: 15px;
      }

      .order-total strong {
        font-size: 18px;
      }
    }
  </style>
</head>

<body>

  <!-- Header -->
  <header class="site-header">
    <div class="container">
      <a href="index.php" class="brand">
        <span class="brand-mark">C</span>
        cuci disini
      </a>

      <div class="icon-row">
        <?php if ($is_logged_in): ?>
          <a href="profile.php" class="icon-btn" aria-label="Profil Saya">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
              <circle cx="12" cy="8" r="4" />
              <path d="M4 21c0-4 4-7 8-7s8 3 8 7" />
            </svg>
          </a>
        <?php else: ?>
          <a href="login.php" class="icon-btn" aria-label="Login">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
              <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4" />
              <polyline points="10 17 15 12 10 7" />
              <line x1="15" y1="12" x2="3" y2="12" />
            </svg>
          </a>
        <?php endif; ?>

        <a href="keranjang.php" class="icon-btn icon-btn--cart" aria-label="Keranjang">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M6 2l-2 5v13a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7l-2-5z" />
            <path d="M4 7h16" />
            <path d="M16 11a4 4 0 0 1-8 0" />
          </svg>
          <?php if ($cart_count > 0): ?>
            <span class="count"><?= $cart_count ?></span>
          <?php endif; ?>
        </a>

        <button class="nav-toggle" aria-label="Open menu" aria-expanded="false">≡</button>
      </div>
    </div>
  </header>

  <!-- Category Nav -->
  <nav class="nav-bar" aria-label="Primary">
    <div class="container">
      <a href="layanan.php" class="all-cats">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">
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
        <?php if (!$is_logged_in): ?>
          <a href="login.php">Login</a>
        <?php endif; ?>
      </div>
    </div>
  </nav>

  <!-- Mobile Drawer -->
  <div class="drawer" id="drawer" aria-hidden="true">
    <div class="drawer-head">
      <a href="index.php" class="brand"><span class="brand-mark">C</span> Cuci Disini</a>
      <button class="drawer-close" aria-label="Close menu">Close ✕</button>
    </div>
    <a href="index.php">Home</a>
    <a href="layanan.php">Layanan</a>
    <a href="pesanan.php">Pesanan</a>
    <a href="kontak.php">Kontak</a>
    <a href="feedback.php">Feedback</a>
    <?php if ($is_logged_in): ?>
      <a href="profile.php">Profil Saya</a>
      <a href="logout.php">Keluar</a>
    <?php else: ?>
      <a href="login.php" class="btn btn--indigo" style="margin-top:var(--s5);justify-content:center">Login / Daftar →</a>
    <?php endif; ?>
  </div>

  <main id="main" class="section">
    <div class="container">
      <div class="orders-page">
        <div class="orders-heading">
          <h1>Pesanan Saya</h1>
          <p>Pantau pesanan, rincian layanan, dan status pembayaran kamu.</p>
        </div>

        <?php if ($flash !== ''): ?>
          <div class="order-success">
            <span>✓</span>
            <strong><?= e($flash) ?></strong>
          </div>
        <?php endif; ?>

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
          <?php foreach ($pesanan_list as $pesanan): ?>
            <?php
            $is_new_order = ($filter_id > 0 && $filter_id === $pesanan['id']);
            $status_pesanan = strtolower(trim($pesanan['status_pesanan']));
            $status_pembayaran = strtolower(trim($pesanan['status_pembayaran']));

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

            $status_bayar_class = 'status';
            if (in_array($status_pembayaran, ['paid', 'lunas', 'berhasil'], true)) {
              $status_bayar_class .= ' success';
            } elseif (in_array($status_pembayaran, ['unpaid', 'belum dibayar'], true)) {
              $status_bayar_class .= ' pending';
            } elseif (in_array($status_pembayaran, ['failed', 'gagal'], true)) {
              $status_bayar_class .= ' danger';
            }

            $jumlah_item = count($pesanan['detail']);
            $biaya_pengantaran = $pesanan['total_harga'] - $pesanan['subtotal_layanan'];
            $boleh_review = (
              $status_pembayaran === 'paid' &&
              in_array($status_pesanan, ['selesai', 'completed'], true)
            );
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
                    Dipesan pada <?= date('d M Y, H:i', strtotime($pesanan['created_at'])) ?>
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

              <?php foreach ($pesanan['detail'] as $detail): ?>
                <div class="order-detail">
                  <?php if (!empty($detail['gambar'])): ?>
                    <img
                      src="<?= e($detail['gambar']) ?>"
                      alt="<?= e($detail['nama_layanan']) ?>"
                      class="order-product-image"
                      loading="lazy">
                  <?php else: ?>
                    <div class="order-product-placeholder">🧼</div>
                  <?php endif; ?>

                  <div class="order-product-info">
                    <div class="order-product-name">
                      <?= e($detail['nama_layanan']) ?>
                    </div>

                    <div class="order-product-meta">
                      <?php if ($detail['varian'] !== ''): ?>
                        <div>Varian: <?= e($detail['varian']) ?></div>
                      <?php endif; ?>

                      <?php if ($detail['ukuran'] !== ''): ?>
                        <div>Ukuran: <?= e($detail['ukuran']) ?></div>
                      <?php endif; ?>

                      <?php if (!empty($detail['addons'])): ?>
                        <div>
                          Addon:
                          <?php
                          $addon_names = [];
                          foreach ($detail['addons'] as $addon) {
                            if (is_array($addon) && !empty($addon['nama'])) {
                              $addon_names[] = $addon['nama'];
                            } elseif (is_string($addon) && $addon !== '') {
                              $addon_names[] = $addon;
                            }
                          }
                          echo e(implode(', ', $addon_names));
                          ?>
                        </div>
                      <?php endif; ?>

                      <div>
                        <?= (int) $detail['jumlah'] ?> × <?= formatRupiah($detail['harga_satuan']) ?>
                      </div>
                    </div>

                    <?php if ($detail['catatan'] !== ''): ?>
                      <div class="order-product-note">
                        <strong>Catatan:</strong> <?= e($detail['catatan']) ?>
                      </div>
                    <?php endif; ?>
                  </div>

                  <div class="order-product-price">
                    <?= formatRupiah($detail['subtotal']) ?>
                    <small>Subtotal</small>
                  </div>
                </div>
              <?php endforeach; ?>

              <!-- INFORMASI PESANAN -->
              <h3 class="order-section-title">Informasi Pesanan</h3>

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
                  <strong><?= nl2br(e($pesanan['alamat_pengantaran'])) ?></strong>
                </div>
              </div>

              <!-- RINGKASAN BIAYA -->
              <div class="order-summary-line first">
                <span>Subtotal Layanan</span>
                <span><?= formatRupiah($pesanan['subtotal_layanan']) ?></span>
              </div>

              <div class="order-summary-line">
                <span>Biaya Pengantaran</span>
                <span>
                  <?= $biaya_pengantaran > 0
                    ? formatRupiah($biaya_pengantaran)
                    : '<span style="color:#16a34a;font-weight:700;">Gratis</span>' ?>
                </span>
              </div>

              <div class="order-total">
                <span>Total Pembayaran</span>
                <strong><?= formatRupiah($pesanan['total_harga']) ?></strong>
              </div>

              <a
                href="<?= e(buatLinkWhatsAppPesanan($pesanan)) ?>"
                target="_blank"
                rel="noopener noreferrer"
                class="btn-whatsapp-order">
                <span>💬</span>
                Hubungi Admin via WhatsApp
              </a>

              <?php if ($boleh_review): ?>
                <div class="review-section">
                  <h3 class="order-section-title" style="margin-top:0;">Review Pesanan</h3>

                  <?php if (!empty($pesanan['review_id'])): ?>
                    <div class="review-stars">
                      <?= str_repeat('★', (int) $pesanan['review_rating']) ?>
                      <?= str_repeat('☆', max(0, 5 - (int) $pesanan['review_rating'])) ?>
                    </div>
                    <div style="font-weight:700;margin-top:5px;">
                      Kamu sudah memberikan review.
                    </div>
                    <?php if (!empty($pesanan['review_komentar'])): ?>
                      <div class="review-comment">
                        <?= nl2br(e($pesanan['review_komentar'])) ?>
                      </div>
                    <?php endif; ?>
                  <?php else: ?>
                    <p style="color:#6b7280;font-size:14px;">
                      Pesanan selesai! Bagaimana pengalaman kamu menggunakan layanan kami?
                    </p>

                    <form action="handlers/review_handler.php" method="POST">
                      <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_review']) ?>">
                      <input
                        type="hidden"
                        name="pesanan_id"
                        value="<?= (int) $pesanan['id'] ?>">

                      <label for="rating-<?= $pesanan['id'] ?>">Rating (1–5)</label>
                      <select
                        name="rating"
                        id="rating-<?= $pesanan['id'] ?>"
                        required>
                        <option value="">Pilih rating</option>
                        <option value="5">★★★★★ - Sangat puas</option>
                        <option value="4">★★★★ - Puas</option>
                        <option value="3">★★★ - Cukup</option>
                        <option value="2">★★ - Kurang puas</option>
                        <option value="1">★ - Tidak puas</option>
                      </select>

                      <label for="komentar-<?= $pesanan['id'] ?>">Komentar (opsional)</label>
                      <textarea
                        name="komentar"
                        id="komentar-<?= $pesanan['id'] ?>"
                        rows="3"
                        maxlength="1000"
                        placeholder="Ceritakan pengalaman kamu mencuci sepatu atau barang pribadi di Cuci Disini..."></textarea>

                      <button type="submit" class="btn-review">Kirim Review</button>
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

  <!-- Footer -->
  <footer class="site-footer">
    <div class="container">
      <div class="footer-grid">
        <div class="footer-brand">
          <div class="mark">
            <span class="brand-mark">C</span> Cuci Disini
          </div>
          <p>Cuci sepatu, tas, dan barang pribadi. Sejak 2025.</p>
        </div>

        <div class="footer-col">
          <h4>Akun</h4>
          <ul>
            <?php if ($is_logged_in): ?>
              <li><a href="profile.php">Profil Saya</a></li>
              <li><a href="pesanan.php">Pesanan Saya</a></li>
              <li><a href="keranjang.php">Keranjang</a></li>
              <li><a href="logout.php">Keluar</a></li>
            <?php else: ?>
              <li><a href="login.php">Login</a></li>
              <li><a href="register.php">Daftar Akun</a></li>
              <li><a href="pesanan.php">Pesanan Saya</a></li>
            <?php endif; ?>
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
        <span>© <?= date('Y') ?> Cuci Disini. All rights reserved.</span>
      </div>
    </div>
  </footer>

  <script src="assets/js/main.js" defer></script>
</body>

</html>