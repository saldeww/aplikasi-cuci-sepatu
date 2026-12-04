<?php
session_start();
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/functions/helper.php';

$is_logged_in = !empty($_SESSION['user_id']);
$user_id      = $is_logged_in ? (int) $_SESSION['user_id'] : 0;

// Jumlah item di keranjang (hanya jika login)
$cart_count = 0;
if ($is_logged_in && isset($conn) && $conn instanceof mysqli) {
  $stmt = $conn->prepare("SELECT COALESCE(SUM(jumlah), 0) FROM keranjang WHERE user_id = ?");
  if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $cart_count = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();
  }
}

$layanan_unggulan = isset($layanan_list) && is_array($layanan_list)
  ? array_slice($layanan_list, 0, 5)
  : [];

// Data cadangan jika komentar di database masih NULL atau jumlah review berkomentar masih sedikit
$fallback_reviews = [
  [
    'nama'     => 'Satrio Dwi Nugroho',
    'layanan'  => 'Deep Clean Sneakers',
    'rating'   => 5,
    'komentar' => 'Woilah cik ! Sepatu putihku yang kena lumpur balik kinclong lagi, antar jemputnya juga tepat waktu!'
  ],
  [
    'nama'     => 'Ananda Dea Fitria',
    'layanan'  => 'Unyellowing Midsole',
    'rating'   => 5,
    'komentar' => 'Midsole yang tadinya menguning parah jadi cerah lagi, aman nggak merusak lem gak sih ?.'
  ],
  [
    'nama'     => 'Rozalyne',
    'layanan'  => 'Fast Clean Express',
    'rating'   => 5,
    'komentar' => 'Butuh cepet buat acara besoknya, sehari jadi dan wanginya tahan lama.'
  ],
  [
    'nama'     => 'Rais Agung Subakti',
    'layanan'  => 'Full Treatment Suede',
    'rating'   => 5,
    'komentar' => 'Bahan suede aman banget, warna tetap halus dan nggak keras loh ya.'
  ],
  [
    'nama'     => 'Reyhan Hutomo',
    'layanan'  => 'Deep clean suitcase',
    'rating'   => 5,
    'komentar' => 'aman banget loh ya, gua rekomen sih buat yang mau bersihin koper, tas, sepatu, dan barang pribadi lainnya.'
  ],
  [
    'nama'     => 'Reza Auditore',
    'layanan'  => 'Deep clean suitcase',
    'rating'   => 5,
    'komentar' => '5 Ribu ? Anjing Miskin Sulit Susah Ripuh Busung Lapar Homeless Gonorhea Syphilis HIV AIDS Rumah Kardus'
  ],
];

$review_list = [];

$sql_reviews = "
    SELECT
        r.rating,
        r.komentar,
        r.created_at,
        u.nama AS nama_customer,
        (
            SELECT l.nama_layanan
            FROM detail_pesanan dp
            INNER JOIN layanan l ON l.id = dp.layanan_id
            WHERE dp.pesanan_id = r.pesanan_id
            ORDER BY dp.id ASC
            LIMIT 1
        ) AS nama_layanan
    FROM reviews r
    LEFT JOIN users u ON u.id = r.customer_id
    WHERE r.komentar IS NOT NULL
      AND TRIM(r.komentar) <> ''
    ORDER BY r.created_at DESC
    LIMIT 10
";

if (isset($conn) && $conn instanceof mysqli && ($res_reviews = $conn->query($sql_reviews))) {
  while ($row = $res_reviews->fetch_assoc()) {
    $review_list[] = [
      'nama'     => !empty($row['nama_customer']) ? $row['nama_customer'] : 'Pelanggan',
      'layanan'  => !empty($row['nama_layanan']) ? $row['nama_layanan'] : 'Perawatan Sepatu',
      'rating'   => max(1, min(5, (int) ($row['rating'] ?? 5))),
      'komentar' => trim((string) ($row['komentar'] ?? '')),
    ];
  }
  $res_reviews->free();
}

if (count($review_list) < 6) {
  foreach ($fallback_reviews as $fb) {
    if (count($review_list) >= 6) {
      break;
    }
    $review_list[] = $fb;
  }
}
?>
<!doctype html>
<html lang="id">

<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Cuci Disini | Laundry Sepatu &amp; Barang Pribadi Sukabumi</title>
  <meta name="description" content="Layanan cuci dan perawatan sepatu, tas, serta barang pribadi di Sukabumi. Cepat, bersih, wangi, dan gratis antar jemput." />
  <meta name="theme-color" content="#4F46E5" />
  <link rel="icon" type="image/jpeg" href="assets/img/logo background putih.jpeg" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Outfit:wght@400;500;600;700&family=Roboto+Mono:wght@400;500&display=swap" />
  <link rel="stylesheet" href="assets/css/styles.css" />

  <style>
    /* Review Marquee */
    .review-marquee-section {
      padding-top: 0;
      overflow: hidden;
    }

    .marquee-wrapper {
      position: relative;
      width: 100%;
      overflow: hidden;
      padding: 6px 0 14px;
    }

    .marquee-track {
      display: flex;
      flex-wrap: nowrap;
      gap: 16px;
      width: fit-content;
      will-change: transform;
    }

    .review-card {
      flex: 0 0 300px;
      background: #ffffff;
      border: 1px solid rgba(17, 24, 39, 0.08);
      border-radius: 16px;
      padding: 18px;
      box-shadow: 0 6px 20px rgba(17, 24, 39, 0.04);
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      gap: 10px;
    }

    .review-top {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }

    .review-stars {
      color: #f59e0b;
      font-size: 0.95rem;
      letter-spacing: 1px;
    }

    .review-tag {
      font-size: 0.75rem;
      font-weight: 600;
      color: #4f46e5;
      background: rgba(79, 70, 229, 0.08);
      padding: 4px 10px;
      border-radius: 999px;
      white-space: nowrap;
    }

    .review-quote {
      margin: 0;
      font-size: 0.92rem;
      line-height: 1.5;
      color: #374151;
    }

    .review-author {
      font-size: 0.82rem;
      font-weight: 600;
      color: #111827;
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
          <a href="profile.php" class="icon-btn" aria-label="Profil Saya" title="Profil Saya">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
              <circle cx="12" cy="8" r="4" />
              <path d="M4 21c0-4 4-7 8-7s8 3 8 7" />
            </svg>
          </a>
        <?php else: ?>
          <a href="login.php" class="icon-btn" aria-label="Masuk Akun" title="Masuk Akun">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
              <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4" />
              <polyline points="10 17 15 12 10 7" />
              <line x1="15" y1="12" x2="3" y2="12" />
            </svg>
          </a>
        <?php endif; ?>

        <a href="keranjang.php" class="icon-btn icon-btn--cart" aria-label="Keranjang Belanja" title="Keranjang">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M6 2l-2 5v13a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7l-2-5z" />
            <path d="M4 7h16" />
            <path d="M16 11a4 4 0 0 1-8 0" />
          </svg>
          <?php if ($cart_count > 0): ?>
            <span class="count"><?= $cart_count ?></span>
          <?php endif; ?>
        </a>

        <button class="nav-toggle" aria-label="Buka menu navigasi" aria-expanded="false">≡</button>
      </div>
    </div>
  </header>

  <!-- Primary Navigation -->
  <nav class="nav-bar" aria-label="Navigasi Utama">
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
        <a href="index.php" aria-current="page">Home</a>
        <a href="layanan.php">Layanan</a>
        <a href="pesanan.php">Pesanan</a>
        <a href="kontak.php">Kontak</a>
        <a href="feedback.php">Feedback</a>
        <a href="kebijakan.php">Kebijakan</a>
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
      <button class="drawer-close" aria-label="Tutup menu">Tutup ✕</button>
    </div>
    <a href="index.php">Home</a>
    <a href="layanan.php">Layanan</a>
    <a href="pesanan.php">Cek Pesanan</a>
    <a href="kontak.php">Kontak</a>
    <a href="feedback.php">Feedback</a>
    <a href="kebijakan.php">Kebijakan</a>
    <?php if ($is_logged_in): ?>
      <a href="profile.php">Profil Saya</a>
      <a href="logout.php">Keluar</a>
    <?php else: ?>
      <a href="login.php" class="btn btn--indigo" style="margin-top:var(--s5);justify-content:center;">Login / Daftar →</a>
    <?php endif; ?>
  </div>

  <main id="main">

    <!-- HERO Bento Grid -->
    <section class="hero">
      <div class="container">
        <div class="bento">

          <!-- Card Utama -->
          <article class="bento-card bento-card--lg">
            <div class="sparkle"></div>
            <div>
              <span class="eyebrow">⚡ Laundry Sepatu &amp; Tas · Sukabumi</span>
              <h2>Sepatu bersih seperti baru, tanpa ribet.</h2>
              <p>Perawatan sepatu dan barang pribadi dengan cairan pembersih khusus yang aman untuk semua material. Gratis antar jemput area Sukabumi.</p>
              <a href="layanan.php" class="btn btn--paper">Pilih Layanan
                <svg width="14" height="10" viewBox="0 0 14 10" fill="none" aria-hidden="true">
                  <path d="M1 5h12m0 0L9 1m4 4L9 9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
              </a>
            </div>
            <img class="product" src="assets/img/foto lokasi.jpeg" alt="Workshop Cuci Disini Sukabumi" width="300" />
          </article>

          <!-- Card Deep Clean -->
          <article class="bento-card bento-card--purple">
            <div class="sparkle"></div>
            <span class="eyebrow">Perawatan Menyeluruh</span>
            <h3>Deep Clean<br />Shoes &amp; Bags</h3>
            <a href="layanan.php" class="shop-now">Pesan Sekarang
              <svg width="12" height="10" viewBox="0 0 14 10" fill="none" aria-hidden="true">
                <path d="M1 5h12m0 0L9 1m4 4L9 9" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
            </a>
            <img class="product" src="https://images.unsplash.com/photo-1542291026-7eec264c27ff?w=600&q=80&auto=format&fit=crop" alt="Deep Clean Sepatu" />
          </article>

          <!-- Card Fast Clean -->
          <article class="bento-card bento-card--teal">
            <div class="sparkle"></div>
            <span class="eyebrow">Kilat 24 Jam</span>
            <h3>Fast Clean<br />Express Service</h3>
            <a href="layanan.php" class="shop-now">Pesan Sekarang
              <svg width="12" height="10" viewBox="0 0 14 10" fill="none" aria-hidden="true">
                <path d="M1 5h12m0 0L9 1m4 4L9 9" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
            </a>
          </article>

          <!-- Baris Layanan Spesialis -->
          <div class="bento-row">
            <article class="bento-card bento-card--orange">
              <div class="sparkle"></div>
              <span class="eyebrow">Repaint</span>
              <h3>Restorasi Warna<br />Sepatu Pudar</h3>
              <a href="layanan.php" class="shop-now">Pesan Sekarang
                <svg width="12" height="10" viewBox="0 0 14 10" fill="none" aria-hidden="true">
                  <path d="M1 5h12m0 0L9 1m4 4L9 9" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
              </a>
              <img class="product" src="https://images.unsplash.com/photo-1595950653106-6c9ebd614d3a?w=500&q=80&auto=format&fit=crop" alt="Repaint Sepatu" />
            </article>

            <article class="bento-card bento-card--green">
              <div class="sparkle"></div>
              <span class="eyebrow">Unyellowing</span>
              <h3>Putihkan Kembali<br />Midsole Kuning</h3>
              <a href="layanan.php" class="shop-now">Pesan Sekarang
                <svg width="12" height="10" viewBox="0 0 14 10" fill="none" aria-hidden="true">
                  <path d="M1 5h12m0 0L9 1m4 4L9 9" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
              </a>
              <img class="product" src="https://images.unsplash.com/photo-1600185365483-26d7a4cc7519?w=500&q=80&auto=format&fit=crop" alt="Unyellowing Midsole" />
            </article>

            <article class="bento-card bento-card--black">
              <div class="sparkle"></div>
              <span class="eyebrow">Premium Care</span>
              <h3>Full Treatment<br />Suede &amp; Leather</h3>
              <a href="layanan.php" class="shop-now">Pesan Sekarang
                <svg width="12" height="10" viewBox="0 0 14 10" fill="none" aria-hidden="true">
                  <path d="M1 5h12m0 0L9 1m4 4L9 9" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
              </a>
              <img class="product" src="https://images.unsplash.com/photo-1549298916-b41d501d3772?w=500&q=80&auto=format&fit=crop" alt="Perawatan Bahan Suede dan Kulit" />
            </article>
          </div>

        </div>
      </div>
    </section>

    <!-- LAYANAN UNGGULAN -->
    <section class="section">
      <div class="container">
        <div class="section-head">
          <h2>Layanan Populer</h2>
          <a href="layanan.php" class="view-all">Lihat Semua
            <svg width="14" height="10" viewBox="0 0 14 10" fill="none" aria-hidden="true">
              <path d="M1 5h12m0 0L9 1m4 4L9 9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
          </a>
        </div>

        <div class="products">
          <?php if (empty($layanan_unggulan)): ?>
            <p class="empty-state">Belum ada daftar layanan yang tersedia saat ini.</p>
          <?php else: ?>
            <?php foreach ($layanan_unggulan as $item): ?>
              <?php $detail_url = isset($item['id']) ? 'layanan.php?id=' . (int)$item['id'] : 'layanan.php'; ?>
              <article class="product-card">
                <a href="<?= $detail_url ?>" class="img-wrap">
                  <img src="<?= e($item['gambar']) ?>" alt="<?= e($item['nama_layanan']) ?>" loading="lazy" />
                </a>
                <a href="<?= $detail_url ?>" class="name"><?= e($item['nama_layanan']) ?></a>
                <div class="price">
                  <span class="now"><?= formatRupiah($item['harga']) ?></span>
                </div>
                <a href="<?= $detail_url ?>" class="btn">Pesan Sekarang →</a>
              </article>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <!-- REVIEW BERJALAN (MARQUEE) -->
    <section class="section review-marquee-section" aria-label="Ulasan Pelanggan">
      <div class="container">
        <div class="section-head">
          <h2>Kata Mereka Tentang Cuci Disini</h2>
          <a href="pesanan.php" class="view-all">Sudah Pernah Order ? Tulis Reviewmu disini</a>
        </div>
      </div>

      <div class="marquee-wrapper">
        <div class="marquee-track">
          <?php foreach (array_merge($review_list, $review_list) as $rev): ?>
            <article class="review-card">
              <div class="review-top">
                <span class="review-stars" aria-label="Rating <?= (int)$rev['rating'] ?> dari 5">
                  <?= str_repeat('★', (int)$rev['rating']) ?>
                </span>
                <span class="review-tag"><?= e($rev['layanan']) ?></span>
              </div>
              <p class="review-quote">“<?= e($rev['komentar']) ?>”</p>
              <div class="review-author">— <?= e($rev['nama']) ?></div>
            </article>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- PROMO & MEMBERSHIP BANNER -->
    <section class="section" style="padding-top:0">
      <div class="container">
        <div class="discount-row">
          <article class="discount-card discount-card--watch">
            <span class="meta">LAYANAN ANTAR JEMPUT</span>
            <h3>Gratis Ongkir<br /><span class="pct">Area Kota Sukabumi</span></h3>
            <a href="layanan.php" class="shop-now">Jadwalkan Penjemputan
              <svg width="14" height="10" viewBox="0 0 14 10" fill="none" aria-hidden="true">
                <path d="M1 5h12m0 0L9 1m4 4L9 9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
            </a>
          </article>

          <article class="discount-card discount-card--airpods">
            <span class="meta">MEMBER CUCI DISINI</span>
            <h3>Cuci Disini Club<br /><span class="pct">GRATIS DAFTAR</span></h3>
            <?php if ($is_logged_in): ?>
              <a href="pesanan.php" class="login-now">Pantau Status Cucian →</a>
            <?php else: ?>
              <a href="register.php" class="login-now">Gabung Member Sekarang
                <svg width="14" height="10" viewBox="0 0 14 10" fill="none" aria-hidden="true">
                  <path d="M1 5h12m0 0L9 1m4 4L9 9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
              </a>
            <?php endif; ?>
          </article>
        </div>
      </div>
    </section>

    <!-- CALL TO ACTION -->
    <section class="cta-section" style="background:var(--paper)">
      <div class="container">
        <div class="newsletter">
          <div class="newsletter-grid">
            <div>
              <h2><strong>Don't buy new shoes</strong>, just wash them! 🧼</h2>
              <p>Jangan biarkan noda membandel merusak material sepatu kesayanganmu. Percayakan perawatannya di Cuci Disini — bersih, wangi, dan terawat.</p>
              <a href="layanan.php" class="btn"><strong>Booking Cuci Sekarang →</strong></a>
            </div>
          </div>
        </div>
      </div>
    </section>

  </main>

  <!-- FOOTER -->
  <footer class="site-footer">
    <div class="container">
      <div class="footer-grid">
        <div class="footer-brand">
          <div class="mark">
            <span class="brand-mark">C</span> Cuci Disini
          </div>
          <p>Spesialis cuci &amp; perawatan sepatu, tas, dan barang pribadi di Sukabumi. Sejak 2025.</p>
        </div>

        <div class="footer-col">
          <h4>Akun Pelanggan</h4>
          <ul>
            <?php if ($is_logged_in): ?>
              <li><a href="profile.php">Profil Saya</a></li>
              <li><a href="pesanan.php">Riwayat Pesanan</a></li>
              <li><a href="keranjang.php">Keranjang</a></li>
              <li><a href="logout.php">Keluar</a></li>
            <?php else: ?>
              <li><a href="login.php">Masuk (Login)</a></li>
              <li><a href="register.php">Daftar Member</a></li>
              <li><a href="pesanan.php">Lacak Pesanan</a></li>
            <?php endif; ?>
          </ul>
        </div>

        <div class="footer-col">
          <h4>Informasi &amp; Bantuan</h4>
          <ul>
            <li><a href="layanan.php">Daftar Harga &amp; Layanan</a></li>
            <li><a href="kebijakan.php">Syarat &amp; Kebijakan Cuci</a></li>
            <li><a href="kontak.php">Lokasi &amp; Kontak</a></li>
            <li><a href="feedback.php">Kirim Kritik &amp; Saran</a></li>
          </ul>
        </div>
      </div>

      <div class="footer-bottom">
        <span>© <?= date('Y') ?> Cuci Disini Sukabumi. All rights reserved.</span>
      </div>
    </div>
  </footer>

  <script src="assets/js/main.js" defer></script>
  <script>
    (function() {
      const wrapper = document.querySelector('.marquee-wrapper');
      const track = document.querySelector('.marquee-track');
      if (!wrapper || !track) return;

      let paused = false;
      let offset = 0;
      const speed = 0.2;

      wrapper.addEventListener('mouseenter', () => {
        paused = true;
      });
      wrapper.addEventListener('mouseleave', () => {
        paused = false;
      });

      function step() {
        if (!paused) {
          const halfWidth = track.scrollWidth / 2;
          if (halfWidth > 0) {
            offset += speed;
            if (offset >= halfWidth) {
              offset = 0;
            }
            track.style.transform = `translate3d(-${offset}px, 0, 0)`;
          }
        }
        requestAnimationFrame(step);
      }

      requestAnimationFrame(step);
    })();
  </script>
</body>

</html>