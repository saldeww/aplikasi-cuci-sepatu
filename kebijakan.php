<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/functions/helper.php';

$is_logged_in = !empty($_SESSION['user_id']);
$cart_count   = 0;

$items = [
    [
        'id'       => 1,
        'kategori' => 'Ketentuan',
        'judul'    => 'Hasil Pembersihan',
        'isi'      => 'Tidak semua noda dan kotoran dapat dihilangkan sepenuhnya tergantung jenis bahan, usia noda, dan kondisi awal barang.',
        'urutan'   => 1,
    ],
    [
        'id'       => 2,
        'kategori' => 'Ketentuan',
        'judul'    => 'Sistem Antrean',
        'isi'      => 'Tidak menerima pesanan terburu-buru. Semua pengerjaan diproses sesuai urutan antrean agar kualitas tetap terjaga.',
        'urutan'   => 2,
    ],
    [
        'id'       => 3,
        'kategori' => 'Ketentuan',
        'judul'    => 'Penyimpanan Barang',
        'isi'      => 'Barang yang tidak diambil lebih dari satu bulan di luar tanggung jawab penyimpanan toko apabila terjadi kerusakan atau kehilangan.',
        'urutan'   => 3,
    ],
    [
        'id'       => 4,
        'kategori' => 'Durasi',
        'judul'    => 'Cleaning Normal',
        'isi'      => 'Estimasi pengerjaan cleaning normal adalah 1–7 hari kerja tergantung tingkat kekotoran dan jenis material.',
        'urutan'   => 1,
    ],
    [
        'id'       => 5,
        'kategori' => 'Durasi',
        'judul'    => 'Cleaning Overload',
        'isi'      => 'Saat antrean overload, estimasi cleaning dapat menyesuaikan dan akan diinformasikan terlebih dahulu kepada pelanggan.',
        'urutan'   => 2,
    ],
    [
        'id'       => 6,
        'kategori' => 'Durasi',
        'judul'    => 'Repaint Normal',
        'isi'      => 'Estimasi pengerjaan repaint normal adalah 6–7 hari kerja termasuk tahap persiapan, pewarnaan, dan pengeringan.',
        'urutan'   => 3,
    ],
    [
        'id'       => 7,
        'kategori' => 'Durasi',
        'judul'    => 'Repaint Overload',
        'isi'      => 'Saat antrean overload, estimasi repaint dapat mencapai lebih lama sesuai tingkat kerumitan detail warna.',
        'urutan'   => 4,
    ],
    [
        'id'       => 8,
        'kategori' => 'Durasi',
        'judul'    => 'Repair Normal',
        'isi'      => 'Estimasi pengerjaan repair normal adalah 6–7 hari kerja.',
        'urutan'   => 5,
    ],
    [
        'id'       => 9,
        'kategori' => 'Durasi',
        'judul'    => 'Repair Overload',
        'isi'      => 'Saat antrean overload, estimasi repair dapat mencapai lebih lama sesuai kondisi kerusakan.',
        'urutan'   => 6,
    ],
    [
        'id'       => 10,
        'kategori' => 'Garansi',
        'judul'    => 'Garansi Cleaning',
        'isi'      => 'Customer dapat meminta pencucian ulang apabila hasil pembersihan belum sesuai standar maksimal 1x24 jam setelah barang diterima.',
        'urutan'   => 1,
    ],
    [
        'id'       => 11,
        'kategori' => 'Garansi',
        'judul'    => 'Garansi Repaint',
        'isi'      => 'Customer dapat meminta pengerjaan ulang repaint apabila cat mengelupas atau tidak merata sesuai ketentuan garansi.',
        'urutan'   => 2,
    ],
    [
        'id'       => 12,
        'kategori' => 'Garansi',
        'judul'    => 'Garansi Reglue',
        'isi'      => 'Garansi reglue berlaku selama satu bulan sejak barang diterima apabila lem terbuka kembali pada area yang diperbaiki.',
        'urutan'   => 3,
    ],
];

$categories = ['Semua', 'Ketentuan', 'Durasi', 'Garansi'];
$active_tab = trim((string) ($_GET['kategori'] ?? 'Semua'));
if (!in_array($active_tab, $categories, true)) {
    $active_tab = 'Semua';
}

$filtered_items = $active_tab === 'Semua'
    ? $items
    : array_values(array_filter($items, fn($it) => $it['kategori'] === $active_tab));

$grouped = [];
foreach ($filtered_items as $it) {
    $grouped[$it['kategori']][] = $it;
}
?>
<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Syarat, Durasi &amp; Garansi | Cuci Disini</title>
    <meta name="description" content="Ketentuan layanan, estimasi durasi pengerjaan, dan garansi perawatan sepatu serta barang pribadi di Cuci Disini." />
    <meta name="theme-color" content="#4F46E5" />
    <link rel="icon" type="image/x-icon" href="assets/img/logo background putih.jpeg" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Outfit:wght@400;500;600;700&family=Roboto+Mono:wght@400;500&display=swap" />
    <link rel="stylesheet" href="assets/css/styles.css" />

    <style>
        .tnc-wrap {
            max-width: 980px;
            margin: 0 auto;
        }

        .tnc-hero {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 18px;
            padding: 28px;
            margin-bottom: 22px;
        }

        .tnc-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 999px;
            background: #eef2ff;
            color: #4f46e5;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .tnc-hero h1 {
            font-size: clamp(24px, 4vw, 32px);
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #111827;
        }

        .tnc-hero p {
            color: #6b7280;
            font-size: 14px;
            line-height: 1.7;
            margin-top: 8px;
        }

        .tnc-tabs {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 24px;
        }

        .tnc-tab {
            padding: 9px 16px;
            border-radius: 999px;
            border: 1px solid #e5e7eb;
            background: #ffffff;
            color: #374151;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            transition: all 0.15s ease;
        }

        .tnc-tab:hover {
            border-color: #c7d2fe;
            color: #4f46e5;
        }

        .tnc-tab.active {
            background: #4f46e5;
            border-color: #4f46e5;
            color: #ffffff;
        }

        .tnc-group {
            margin-bottom: 28px;
        }

        .tnc-group-title {
            font-size: 18px;
            font-weight: 800;
            color: #111827;
            margin-bottom: 14px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .tnc-group-count {
            font-family: 'Roboto Mono', monospace;
            font-size: 12px;
            padding: 3px 9px;
            border-radius: 999px;
            background: #f3f4f6;
            color: #4b5563;
        }

        .tnc-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }

        .tnc-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 16px;
            padding: 20px;
            display: flex;
            flex-direction: column;
            gap: 8px;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .tnc-card:hover {
            border-color: #c7d2fe;
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.045);
        }

        .tnc-card-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            font-size: 11px;
            font-weight: 700;
            color: #6b7280;
        }

        .tnc-order {
            font-family: 'Roboto Mono', monospace;
            color: #4f46e5;
            background: #eef2ff;
            padding: 3px 8px;
            border-radius: 6px;
        }

        .tnc-card h3 {
            font-size: 16px;
            font-weight: 750;
            color: #111827;
        }

        .tnc-card p {
            color: #4b5563;
            font-size: 13.5px;
            line-height: 1.7;
        }

        .tnc-cta {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 18px;
            padding: 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
            margin-top: 12px;
        }

        .tnc-cta h2 {
            font-size: 18px;
            font-weight: 800;
            color: #111827;
        }

        .tnc-cta p {
            color: #6b7280;
            font-size: 13px;
            margin-top: 4px;
        }

        @media (max-width: 720px) {
            .tnc-grid {
                grid-template-columns: 1fr;
            }

            .tnc-hero,
            .tnc-card,
            .tnc-cta {
                padding: 18px;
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
                <a href="pesanan.php">Pesanan</a>
                <a href="kontak.php">Kontak</a>
                <a href="feedback.php">Feedback</a>
                <a href="kebijakan.php" aria-current="page">Kebijakan</a>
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
        <a href="kebijakan.php">Kebijakan</a>
        <?php if ($is_logged_in): ?>
            <a href="profile.php">Profil Saya</a>
            <a href="logout.php">Keluar</a>
        <?php else: ?>
            <a href="login.php" class="btn btn--indigo" style="margin-top:var(--s5);justify-content:center">Login / Daftar →</a>
        <?php endif; ?>
    </div>

    <main id="main" class="section">
        <div class="container">
            <div class="tnc-wrap">
                <section class="tnc-hero">
                    <span class="tnc-badge">Informasi Layanan Cuci Disini</span>
                    <h1>Ketentuan, Durasi &amp; Garansi</h1>
                    <p>
                        Informasi transparan mengenai aturan pembersihan, estimasi waktu pengerjaan normal maupun saat antrean padat, serta cakupan garansi layanan kami.
                    </p>
                </section>

                <nav class="tnc-tabs" aria-label="Filter Kategori">
                    <?php foreach ($categories as $cat): ?>
                        <a
                            href="syarat-ketentuan.php<?= $cat === 'Semua' ? '' : '?kategori=' . urlencode($cat) ?>"
                            class="tnc-tab <?= $active_tab === $cat ? 'active' : '' ?>">
                            <?= e($cat) ?>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <?php foreach ($grouped as $kat_name => $kat_items): ?>
                    <section class="tnc-group">
                        <h2 class="tnc-group-title">
                            <span><?= e($kat_name) ?></span>
                            <span class="tnc-group-count"><?= count($kat_items) ?></span>
                        </h2>

                        <div class="tnc-grid">
                            <?php foreach ($kat_items as $row): ?>
                                <article class="tnc-card">
                                    <div class="tnc-card-top">
                                        <span><?= e($row['kategori']) ?></span>
                                        <span class="tnc-order">#<?= (int) $row['urutan'] ?></span>
                                    </div>
                                    <h3><?= e($row['judul']) ?></h3>
                                    <p><?= nl2br(e($row['isi'])) ?></p>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endforeach; ?>

                <section class="tnc-cta">
                    <div>
                        <h2>Siap merawat sepatu &amp; barang pribadi kamu?</h2>
                        <p>Pilih layanan yang sesuai atau hubungi tim kami jika ada pertanyaan khusus.</p>
                    </div>
                    <div style="display:flex;gap:10px;flex-wrap:wrap;">
                        <a href="layanan.php" class="btn">Pesan Layanan →</a>
                        <a href="kontak.php" class="btn btn--paper" style="border:1px solid #e5e7eb;">Hubungi Kami</a>
                    </div>
                </section>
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
                        <li><a href="syarat-ketentuan.php">Ketentuan &amp; Garansi</a></li>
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