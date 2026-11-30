<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Jakarta');

if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'Admin'
) {
    header('Location: ../login.php');
    exit;
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../functions/helper.php';

if (empty($_SESSION['csrf_admin_feedback'])) {
    $_SESSION['csrf_admin_feedback'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_admin_feedback'];

$flash = $_SESSION['flash_admin_feedback'] ?? null;
unset($_SESSION['flash_admin_feedback']);

$kategori_list = [
    'Saran',
    'Keluhan',
    'Apresiasi',
    'Laporan Bug',
    'Lainnya'
];

// Proses hapus feedback (POST + CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $post_token = $_POST['csrf_token'] ?? '';
    $delete_id  = (int) ($_POST['id'] ?? 0);

    if (!is_string($post_token) || !hash_equals($csrf_token, $post_token)) {
        $_SESSION['flash_admin_feedback'] = [
            'type' => 'error',
            'message' => 'Token keamanan tidak valid. Silakan muat ulang halaman.'
        ];
    } elseif ($delete_id > 0) {
        $stmt_del = $conn->prepare("DELETE FROM feedback_saran WHERE id = ?");
        $stmt_del->bind_param("i", $delete_id);
        $stmt_del->execute();
        $affected = $stmt_del->affected_rows;
        $stmt_del->close();

        $_SESSION['csrf_admin_feedback'] = bin2hex(random_bytes(32));
        $_SESSION['flash_admin_feedback'] = [
            'type' => $affected > 0 ? 'success' : 'error',
            'message' => $affected > 0
                ? 'Feedback berhasil dihapus.'
                : 'Data feedback tidak ditemukan.'
        ];
    }

    header('Location: feedback.php');
    exit;
}

$q = trim((string) ($_GET['q'] ?? ''));
$filter_kategori = trim((string) ($_GET['kategori'] ?? ''));
$filter_rating = isset($_GET['rating']) && $_GET['rating'] !== '' ? (int) $_GET['rating'] : 0;
$detail_id = (int) ($_GET['id'] ?? 0);

// Statistik ringkasan
$stats = [
    'total' => 0,
    'avg_rating' => 0.0,
    'kategori' => array_fill_keys($kategori_list, 0)
];

$res_summary = $conn->query("
    SELECT COUNT(*) AS total, COALESCE(AVG(rating), 0) AS avg_rating
    FROM feedback_saran
");
if ($row_sum = $res_summary->fetch_assoc()) {
    $stats['total'] = (int) $row_sum['total'];
    $stats['avg_rating'] = round((float) $row_sum['avg_rating'], 1);
}

$res_kat = $conn->query("
    SELECT kategori, COUNT(*) AS jml
    FROM feedback_saran
    GROUP BY kategori
");
while ($row_kat = $res_kat->fetch_assoc()) {
    $kat_name = $row_kat['kategori'];
    if (isset($stats['kategori'][$kat_name])) {
        $stats['kategori'][$kat_name] = (int) $row_kat['jml'];
    }
}

// Query daftar feedback
$sql = "
    SELECT
        id,
        user_id,
        nama,
        email,
        kategori,
        rating,
        subjek,
        pesan,
        created_at
    FROM feedback_saran
    WHERE 1=1
";
$params = [];
$types = '';

if ($q !== '') {
    $sql .= " AND (nama LIKE ? OR email LIKE ? OR subjek LIKE ? OR pesan LIKE ?)";
    $like = "%{$q}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'ssss';
}

if (in_array($filter_kategori, $kategori_list, true)) {
    $sql .= " AND kategori = ?";
    $params[] = $filter_kategori;
    $types .= 's';
}

if ($filter_rating >= 1 && $filter_rating <= 5) {
    $sql .= " AND rating = ?";
    $params[] = $filter_rating;
    $types .= 'i';
}

$sql .= " ORDER BY created_at DESC, id DESC";

$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$feedback_list = [];
while ($row = $result->fetch_assoc()) {
    $feedback_list[] = $row;
}
$stmt->close();

// Detail feedback terpilih
$feedback_detail = null;
if ($detail_id > 0) {
    $stmt_d = $conn->prepare("SELECT * FROM feedback_saran WHERE id = ? LIMIT 1");
    $stmt_d->bind_param("i", $detail_id);
    $stmt_d->execute();
    $feedback_detail = $stmt_d->get_result()->fetch_assoc();
    $stmt_d->close();
}

function kategoriBadgeClass(string $kategori): string
{
    return match ($kategori) {
        'Apresiasi' => 'success',
        'Keluhan', 'Laporan Bug' => 'danger',
        'Saran' => 'info',
        default => 'neutral'
    };
}

function renderStars(int $rating): string
{
    $rating = max(0, min(5, $rating));
    return str_repeat('★', $rating) . str_repeat('☆', 5 - $rating);
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Feedback Viewer | Cuci Disini</title>
    <meta name="theme-color" content="#4F46E5">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Roboto+Mono:wght@400;500&display=swap" rel="stylesheet">

    <style>
        :root {
            --bg-app: #f6f7fb;
            --bg-surface: #ffffff;
            --bg-subtle: #f8f9fc;
            --ink-primary: #172033;
            --ink-secondary: #596273;
            --ink-muted: #8991a2;
            --accent: #4f46e5;
            --accent-hover: #4338ca;
            --accent-soft: #eef2ff;
            --border-light: #eaecf2;
            --radius-sm: 9px;
            --radius-md: 12px;
            --radius-lg: 16px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: var(--bg-app);
            color: var(--ink-primary);
            line-height: 1.5;
        }

        a {
            color: inherit;
            text-decoration: none;
        }

        .mono {
            font-family: 'Roboto Mono', monospace;
        }

        .sidebar {
            position: fixed;
            inset: 0 auto 0 0;
            width: 248px;
            background: #17172e;
            color: #ffffff;
            padding: 26px 18px;
            z-index: 20;
        }

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-size: 18px;
            font-weight: 800;
            letter-spacing: -0.02em;
            margin-bottom: 34px;
            padding: 0 6px;
        }

        .brand-mark {
            display: inline-grid;
            place-items: center;
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: var(--accent);
            color: #ffffff;
            font-weight: 800;
        }

        .menu-label {
            color: #8585a3;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            margin: 0 10px 10px;
        }

        .menu {
            display: grid;
            gap: 6px;
        }

        .menu a {
            padding: 12px 14px;
            border-radius: 10px;
            color: #c4c4d8;
            font-size: 13px;
            font-weight: 600;
            transition: background 0.15s ease, color 0.15s ease;
        }

        .menu a:hover,
        .menu a.active {
            background: var(--accent);
            color: #ffffff;
        }

        .main {
            margin-left: 248px;
            padding: 32px;
            max-width: 1600px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 24px;
        }

        h1 {
            font-size: 24px;
            font-weight: 800;
            letter-spacing: -0.02em;
        }

        .subtitle {
            color: var(--ink-muted);
            font-size: 13px;
            margin-top: 4px;
        }

        .back-link {
            padding: 10px 16px;
            background: var(--bg-surface);
            border: 1px solid var(--border-light);
            border-radius: var(--radius-sm);
            color: var(--accent);
            font-size: 12px;
            font-weight: 700;
        }

        .back-link:hover {
            border-color: var(--accent);
            background: var(--accent-soft);
        }

        .flash {
            padding: 14px 18px;
            border-radius: var(--radius-md);
            margin-bottom: 18px;
            font-size: 13px;
            font-weight: 600;
        }

        .flash.success {
            background: #dcfce7;
            color: #166534;
        }

        .flash.error {
            background: #fee2e2;
            color: #991b1b;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 14px;
            margin-bottom: 20px;
        }

        .stat-card {
            background: var(--bg-surface);
            border: 1px solid var(--border-light);
            border-radius: var(--radius-lg);
            padding: 16px 18px;
            display: flex;
            flex-direction: column;
            gap: 6px;
            transition: border-color 0.15s ease, transform 0.15s ease;
        }

        .stat-card:hover {
            border-color: var(--accent);
            transform: translateY(-2px);
        }

        .stat-card.active {
            border-color: var(--accent);
            background: var(--accent-soft);
        }

        .stat-card span {
            color: var(--ink-muted);
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .stat-card h3 {
            font-size: 21px;
            font-weight: 800;
            color: var(--ink-primary);
        }

        .toolbar {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            padding: 16px;
            background: var(--bg-surface);
            border: 1px solid var(--border-light);
            border-radius: var(--radius-lg);
            margin-bottom: 18px;
        }

        .toolbar input,
        .toolbar select {
            min-height: 42px;
            padding: 0 12px;
            border: 1px solid #e2e5ed;
            border-radius: var(--radius-sm);
            font: inherit;
            font-size: 13px;
            color: var(--ink-primary);
            background: var(--bg-surface);
            outline: none;
        }

        .toolbar input:focus,
        .toolbar select:focus {
            border-color: var(--accent);
        }

        .toolbar input {
            flex: 1;
            min-width: 200px;
        }

        .toolbar button,
        .reset-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 42px;
            padding: 0 18px;
            border-radius: var(--radius-sm);
            font: inherit;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
        }

        .toolbar button {
            border: 0;
            background: var(--accent);
            color: #ffffff;
        }

        .toolbar button:hover {
            background: var(--accent-hover);
        }

        .reset-link {
            border: 1px solid var(--border-light);
            background: var(--bg-subtle);
            color: var(--ink-secondary);
        }

        .table-card,
        .detail-card {
            background: var(--bg-surface);
            border: 1px solid var(--border-light);
            border-radius: var(--radius-lg);
            overflow: hidden;
            margin-bottom: 22px;
        }

        .table-heading {
            padding: 18px 20px;
            border-bottom: 1px solid #edf0f4;
        }

        .table-heading h2 {
            font-size: 16px;
            font-weight: 700;
        }

        .table-heading p {
            color: var(--ink-muted);
            font-size: 12px;
            margin-top: 4px;
        }

        .table-scroll {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 840px;
        }

        th,
        td {
            padding: 14px 16px;
            text-align: left;
            border-bottom: 1px solid #f0f1f5;
            font-size: 12px;
            vertical-align: middle;
        }

        th {
            background: #fafbfc;
            color: var(--ink-muted);
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .stars {
            color: #f59e0b;
            font-size: 14px;
            letter-spacing: 1px;
            white-space: nowrap;
        }

        .badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
            background: #f1f3f6;
            color: var(--ink-secondary);
        }

        .badge.success {
            background: #dcfce7;
            color: #166534;
        }

        .badge.danger {
            background: #fee2e2;
            color: #991b1b;
        }

        .badge.info {
            background: #dbeafe;
            color: #1e40af;
        }

        .detail-link {
            color: var(--accent);
            font-weight: 700;
            white-space: nowrap;
        }

        .detail-link:hover {
            text-decoration: underline;
        }

        .empty {
            text-align: center;
            padding: 36px;
            color: var(--ink-muted);
            font-size: 13px;
        }

        .detail-card {
            padding: 22px;
        }

        .detail-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            flex-wrap: wrap;
            padding-bottom: 16px;
            margin-bottom: 20px;
            border-bottom: 1px solid #edf0f4;
        }

        .detail-top h2 {
            font-size: 18px;
            font-weight: 800;
            margin-bottom: 4px;
        }

        .detail-top p {
            color: var(--ink-muted);
            font-size: 12px;
        }

        .detail-meta {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 18px;
        }

        .meta-box {
            padding: 14px;
            border-radius: var(--radius-md);
            background: var(--bg-subtle);
            min-width: 0;
        }

        .meta-box small {
            display: block;
            color: var(--ink-muted);
            font-size: 11px;
            margin-bottom: 4px;
        }

        .meta-box strong {
            font-size: 13px;
            overflow-wrap: anywhere;
        }

        .message-box {
            padding: 18px;
            border-radius: var(--radius-md);
            border: 1px solid var(--border-light);
            background: #ffffff;
            font-size: 14px;
            line-height: 1.75;
            color: var(--ink-primary);
            overflow-wrap: anywhere;
        }

        .detail-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 20px;
            padding-top: 16px;
            border-top: 1px solid #edf0f4;
        }

        .btn-delete {
            padding: 10px 16px;
            border: 0;
            border-radius: var(--radius-sm);
            background: #fee2e2;
            color: #991b1b;
            font: inherit;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
        }

        .btn-delete:hover {
            background: #fecaca;
        }

        @media (max-width: 850px) {
            .sidebar {
                position: static;
                width: 100%;
                padding: 16px;
            }

            .brand {
                margin-bottom: 14px;
            }

            .menu-label {
                display: none;
            }

            .menu {
                display: flex;
                overflow-x: auto;
            }

            .menu a {
                white-space: nowrap;
            }

            .main {
                margin-left: 0;
                padding: 20px 16px;
            }
        }

        @media (max-width: 650px) {
            .detail-meta {
                grid-template-columns: 1fr;
            }

            h1 {
                font-size: 20px;
            }
        }

        .sidebar-bottom {
            position: absolute;
            bottom: 25px;
            left: 18px;
            right: 18px;
            padding-top: 18px;
            border-top: 1px solid #30304b;
        }

        .sidebar-bottom a {
            display: block;
            padding: 11px 13px;
            color: #c4c4d8;
            font-size: 13px;
            border-radius: 9px;
        }
    </style>
</head>

<body>
    <aside class="sidebar">
        <a href="../index.php" class="brand">
            <span class="brand-mark">C</span>
            <span>Cuci Disini</span>
        </a>

        <div class="menu-label">Admin Panel</div>
        <aside class="sidebar">
            <div class="brand">
                <span class="brand-mark">C</span>
                Cuci Disini
            </div>

            <div class="menu-label">MENU UTAMA</div>

            <nav class="menu">
                <a href="dashboard.php">⌂ Dashboard</a>
                <a href="pesanan.php">📦 Manajemen Pesanan</a>
                <a href="layanan.php">🧼 Manajemen Layanan</a>
                <a href="feedback.php" class="active">💬 Manajemen Feedback</a>
                <a href="users.php">👤 Manajemen User</a>

                <a href="../index.php">↗ Lihat Website</a>
            </nav>

            <div class="sidebar-bottom">
                <a href="../logout.php">⇥ Keluar dari akun</a>
            </div>
        </aside>
    </aside>

    <main class="main">
        <div class="topbar">
            <div>
                <h1>Feedback &amp; Saran Viewer</h1>
                <p class="subtitle">Tinjau masukan, keluhan, apresiasi, dan laporan pengguna Cuci Disini.</p>
            </div>
            <a href="index.php" class="back-link">← Kembali ke Dashboard</a>
        </div>

        <?php if ($flash): ?>
            <div class="flash <?= e($flash['type'] ?? 'success') ?>">
                <?= e($flash['message'] ?? '') ?>
            </div>
        <?php endif; ?>

        <!-- Ringkasan Statistik -->
        <section class="stats-grid" aria-label="Statistik Feedback">
            <a href="feedback.php" class="stat-card <?= $filter_kategori === '' ? 'active' : '' ?>">
                <span>Total Feedback</span>
                <h3><?= (int) $stats['total'] ?></h3>
            </a>
            <div class="stat-card">
                <span>Rata-rata Rating</span>
                <h3><?= number_format($stats['avg_rating'], 1) ?> / 5.0</h3>
            </div>
            <?php foreach ($kategori_list as $kat): ?>
                <a
                    href="feedback.php?kategori=<?= urlencode($kat) ?>"
                    class="stat-card <?= $filter_kategori === $kat ? 'active' : '' ?>">
                    <span><?= e($kat) ?></span>
                    <h3><?= (int) ($stats['kategori'][$kat] ?? 0) ?></h3>
                </a>
            <?php endforeach; ?>
        </section>

        <!-- Filter & Pencarian -->
        <form class="toolbar" method="GET" action="feedback.php">
            <input
                type="text"
                name="q"
                value="<?= e($q) ?>"
                placeholder="Cari nama, email, judul feedback, atau isi pesan...">

            <select name="kategori">
                <option value="">Semua Kategori</option>
                <?php foreach ($kategori_list as $kat): ?>
                    <option value="<?= e($kat) ?>" <?= $filter_kategori === $kat ? 'selected' : '' ?>>
                        <?= e($kat) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="rating">
                <option value="">Semua Rating</option>
                <?php for ($r = 5; $r >= 1; $r--): ?>
                    <option value="<?= $r ?>" <?= $filter_rating === $r ? 'selected' : '' ?>>
                        <?= $r ?> Bintang
                    </option>
                <?php endfor; ?>
            </select>

            <button type="submit">Filter</button>
            <a href="feedback.php" class="reset-link">Reset</a>
        </form>

        <!-- Daftar Feedback -->
        <section class="table-card">
            <div class="table-heading">
                <h2>Daftar Feedback Masuk</h2>
                <p>Menampilkan <?= count($feedback_list) ?> feedback sesuai filter.</p>
            </div>

            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Pengirim</th>
                            <th>Kategori</th>
                            <th>Rating</th>
                            <th>Judul &amp; Cuplikan</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($feedback_list)): ?>
                            <tr>
                                <td colspan="6" class="empty">Belum ada feedback yang sesuai dengan filter.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($feedback_list as $fb): ?>
                                <?php
                                $cuplikan = mb_strimwidth((string) $fb['pesan'], 0, 95, '...');
                                $detail_query = http_build_query(array_filter([
                                    'q' => $q,
                                    'kategori' => $filter_kategori,
                                    'rating' => $filter_rating > 0 ? $filter_rating : '',
                                    'id' => $fb['id']
                                ]));
                                ?>
                                <tr>
                                    <td class="mono">
                                        <?= e(date('d M Y, H:i', strtotime((string) $fb['created_at']))) ?>
                                    </td>
                                    <td>
                                        <strong><?= e($fb['nama']) ?></strong><br>
                                        <span style="color:var(--ink-muted);">
                                            <?= e($fb['email'] !== '' ? $fb['email'] : ($fb['user_id'] ? 'User #' . (int) $fb['user_id'] : 'Guest')) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge <?= kategoriBadgeClass((string) $fb['kategori']) ?>">
                                            <?= e($fb['kategori']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="stars" title="<?= (int) $fb['rating'] ?> dari 5 bintang">
                                            <?= renderStars((int) $fb['rating']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <strong><?= e($fb['subjek']) ?></strong><br>
                                        <span style="color:var(--ink-secondary);"><?= e($cuplikan) ?></span>
                                    </td>
                                    <td>
                                        <a class="detail-link" href="feedback.php?<?= $detail_query ?>">Lihat →</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Detail Feedback Terpilih -->
        <?php if ($feedback_detail): ?>
            <section class="detail-card">
                <div class="detail-top">
                    <div>
                        <h2><?= e($feedback_detail['subjek']) ?></h2>
                        <p>
                            ID <span class="mono">#<?= (int) $feedback_detail['id'] ?></span> · Dikirim pada
                            <?= e(date('d M Y, H:i', strtotime((string) $feedback_detail['created_at']))) ?>
                        </p>
                    </div>
                    <div>
                        <span class="badge <?= kategoriBadgeClass((string) $feedback_detail['kategori']) ?>">
                            <?= e($feedback_detail['kategori']) ?>
                        </span>
                        <span class="stars" style="margin-left:8px;">
                            <?= renderStars((int) $feedback_detail['rating']) ?> (<?= (int) $feedback_detail['rating'] ?>/5)
                        </span>
                    </div>
                </div>

                <div class="detail-meta">
                    <div class="meta-box">
                        <small>Nama Pengirim</small>
                        <strong><?= e($feedback_detail['nama']) ?></strong>
                    </div>
                    <div class="meta-box">
                        <small>Email</small>
                        <strong><?= e($feedback_detail['email'] !== '' ? $feedback_detail['email'] : '-') ?></strong>
                    </div>
                    <div class="meta-box">
                        <small>Status Akun</small>
                        <strong><?= !empty($feedback_detail['user_id']) ? 'Terdaftar (ID #' . (int) $feedback_detail['user_id'] . ')' : 'Pengunjung (Guest)' ?></strong>
                    </div>
                </div>

                <div class="message-box">
                    <?= nl2br(e($feedback_detail['pesan'])) ?>
                </div>

                <div class="detail-actions">
                    <a href="feedback.php" class="back-link">Tutup Detail</a>

                    <form
                        method="POST"
                        action="feedback.php"
                        onsubmit="return confirm('Yakin ingin menghapus feedback ini?');">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int) $feedback_detail['id'] ?>">
                        <button type="submit" class="btn-delete">Hapus Feedback</button>
                    </form>
                </div>
            </section>
        <?php endif; ?>
    </main>
</body>

</html>