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
require_once __DIR__ . '/functions/user_admin_helper.php';

$current_admin_id = (int) $_SESSION['user_id'];

if (empty($_SESSION['csrf_admin_users'])) {
    $_SESSION['csrf_admin_users'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_admin_users'];

$flash = $_SESSION['flash_admin_users'] ?? null;
unset($_SESSION['flash_admin_users']);

$valid_roles = getAdminUserValidRoles();
$q           = trim((string) ($_GET['q'] ?? ''));
$filter_role = trim((string) ($_GET['role'] ?? ''));
$detail_id   = (int) ($_GET['id'] ?? 0);

$stats         = getAdminUserStats($conn);
$users_list    = getAdminUsersList($conn, $q, $filter_role);
$user_detail   = getAdminUserDetail($conn, $detail_id);
$user_pesanan  = $user_detail ? getAdminUserRecentOrders($conn, $detail_id, 5) : [];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manajemen User | Cuci Disini</title>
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
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 14px;
            margin-bottom: 20px;
        }

        .stat-card {
            background: var(--bg-surface);
            border: 1px solid var(--border-light);
            border-radius: var(--radius-lg);
            padding: 18px;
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
            font-size: 22px;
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
            min-width: 210px;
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

        .user-cell {
            display: flex;
            align-items: center;
            gap: 11px;
        }

        .avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: var(--accent-soft);
            color: var(--accent);
            font-weight: 800;
            font-size: 13px;
            display: grid;
            place-items: center;
            flex-shrink: 0;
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

        .badge.pending {
            background: #fef3c7;
            color: #92400e;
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

        .detail-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 20px;
        }

        .detail-info {
            padding: 14px;
            border-radius: var(--radius-md);
            background: var(--bg-subtle);
            min-width: 0;
        }

        .detail-info small {
            display: block;
            color: var(--ink-muted);
            font-size: 11px;
            margin-bottom: 4px;
        }

        .detail-info strong {
            font-size: 13px;
            overflow-wrap: anywhere;
        }

        .sub-heading {
            font-size: 14px;
            font-weight: 800;
            margin: 18px 0 10px;
        }

        .mini-order {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            padding: 12px 14px;
            border: 1px solid var(--border-light);
            border-radius: var(--radius-sm);
            margin-bottom: 8px;
            font-size: 12px;
        }

        .action-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
            margin-top: 22px;
        }

        .action-box {
            padding: 16px;
            border: 1px solid var(--border-light);
            border-radius: var(--radius-md);
            background: var(--bg-subtle);
        }

        .action-box label {
            display: block;
            font-size: 12px;
            font-weight: 800;
            margin-bottom: 8px;
        }

        .action-box select {
            width: 100%;
            height: 42px;
            border: 1px solid #e2e5ed;
            border-radius: 8px;
            padding: 0 10px;
            font: inherit;
            font-size: 13px;
            background: var(--bg-surface);
        }

        .action-box button {
            width: 100%;
            margin-top: 10px;
            height: 40px;
            border: 0;
            border-radius: 8px;
            background: var(--accent);
            color: #ffffff;
            font: inherit;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
        }

        .action-box button:hover {
            background: var(--accent-hover);
        }

        .action-box.danger-box {
            background: #fff8f8;
            border-color: #fee2e2;
        }

        .action-box.danger-box button {
            background: #dc2626;
        }

        .action-box.danger-box button:hover {
            background: #b91c1c;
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

            .detail-grid,
            .action-grid {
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
        <div class="brand">
            <span class="brand-mark">C</span>
            Cuci Disini
        </div>

        <div class="menu-label">MENU UTAMA</div>

        <nav class="menu">
            <a href="dashboard.php">⌂ Dashboard</a>
            <a href="pesanan.php">📦 Manajemen Pesanan</a>
            <a href="layanan.php">🧼 Manajemen Layanan</a>
            <a href="feedback.php">💬 Manajemen Feedback</a>
            <a href="users.php" class="active">👤 Manajemen User</a>

            <a href="../index.php">↗ Lihat Website</a>
        </nav>

        <div class="sidebar-bottom">
            <a href="../logout.php">⇥ Keluar dari akun</a>
        </div>
    </aside>

    <main class="main">
        <div class="topbar">
            <div>
                <h1>Manajemen User</h1>
                <p class="subtitle">Kelola akun pelanggan, hak akses admin, dan riwayat transaksi pengguna.</p>
            </div>
            <a href="dashboard.php" class="back-link">← Kembali</a>
        </div>

        <?php if ($flash): ?>
            <div class="flash <?= e($flash['type'] ?? 'success') ?>">
                <?= e($flash['message'] ?? '') ?>
            </div>
        <?php endif; ?>

        <section class="stats-grid" aria-label="Statistik User">
            <a href="users.php" class="stat-card <?= $filter_role === '' ? 'active' : '' ?>">
                <span>Total Pengguna</span>
                <h3><?= (int) $stats['Total'] ?></h3>
            </a>
            <a href="users.php?role=Customer" class="stat-card <?= $filter_role === 'Customer' ? 'active' : '' ?>">
                <span>Customer</span>
                <h3><?= (int) $stats['Customer'] ?></h3>
            </a>
            <a href="users.php?role=Admin" class="stat-card <?= $filter_role === 'Admin' ? 'active' : '' ?>">
                <span>Admin</span>
                <h3><?= (int) $stats['Admin'] ?></h3>
            </a>
        </section>

        <form class="toolbar" method="GET" action="users.php">
            <input
                type="text"
                name="q"
                value="<?= e($q) ?>"
                placeholder="Cari nama lengkap, email, atau nomor WhatsApp...">

            <select name="role">
                <option value="">Semua Role</option>
                <?php foreach ($valid_roles as $r): ?>
                    <option value="<?= e($r) ?>" <?= $filter_role === $r ? 'selected' : '' ?>>
                        <?= e($r) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit">Filter</button>
            <a href="users.php" class="reset-link">Reset</a>
        </form>

        <section class="table-card">
            <div class="table-heading">
                <h2>Daftar Pengguna</h2>
                <p>Menampilkan <?= count($users_list) ?> akun terdaftar.</p>
            </div>

            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>Pengguna</th>
                            <th>Kontak</th>
                            <th>Role</th>
                            <th>Total Pesanan</th>
                            <th>Total Belanja (Lunas)</th>
                            <th>Bergabung</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($users_list)): ?>
                            <tr>
                                <td colspan="7" class="empty">Tidak ada pengguna yang cocok dengan filter.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($users_list as $u): ?>
                                <?php
                                $inisial = mb_strtoupper(mb_substr(trim((string) ($u['nama'] ?: 'U')), 0, 1));
                                $detail_query = http_build_query(array_filter([
                                    'q'    => $q,
                                    'role' => $filter_role,
                                    'id'   => $u['id'],
                                ]));
                                ?>
                                <tr>
                                    <td>
                                        <div class="user-cell">
                                            <div class="avatar"><?= e($inisial) ?></div>
                                            <div>
                                                <strong><?= e($u['nama']) ?></strong>
                                                <?php if ((int) $u['id'] === $current_admin_id): ?>
                                                    <span style="color:var(--accent);font-size:11px;font-weight:700;"> (Anda)</span>
                                                <?php endif; ?>
                                                <br>
                                                <span class="mono" style="color:var(--ink-muted);">ID #<?= (int) $u['id'] ?></span>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?= e($u['email']) ?><br>
                                        <span style="color:var(--ink-muted);"><?= e($u['no_wa'] ?: '-') ?></span>
                                    </td>
                                    <td>
                                        <span class="badge <?= userRoleBadgeClass((string) $u['role']) ?>">
                                            <?= e($u['role']) ?>
                                        </span>
                                    </td>
                                    <td><strong><?= (int) $u['total_pesanan'] ?></strong> pesanan</td>
                                    <td><strong><?= formatRupiah($u['total_belanja']) ?></strong></td>
                                    <td class="mono">
                                        <?= !empty($u['created_at']) ? e(date('d M Y', strtotime((string) $u['created_at']))) : '-' ?>
                                    </td>
                                    <td>
                                        <a class="detail-link" href="users.php?<?= $detail_query ?>">Kelola →</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <?php if ($user_detail): ?>
            <section class="detail-card">
                <div class="detail-top">
                    <div>
                        <h2><?= e($user_detail['nama']) ?></h2>
                        <p>
                            ID <span class="mono">#<?= (int) $user_detail['id'] ?></span> · Terdaftar sejak
                            <?= !empty($user_detail['created_at']) ? e(date('d M Y, H:i', strtotime((string) $user_detail['created_at']))) : '-' ?>
                        </p>
                    </div>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <span class="badge <?= userRoleBadgeClass((string) $user_detail['role']) ?>">
                            <?= e($user_detail['role']) ?>
                        </span>
                        <a href="users.php" class="back-link">Tutup</a>
                    </div>
                </div>

                <div class="detail-grid">
                    <div class="detail-info">
                        <small>Email</small>
                        <strong><?= e($user_detail['email']) ?></strong>
                    </div>
                    <div class="detail-info">
                        <small>Nomor WhatsApp</small>
                        <strong><?= e($user_detail['no_wa'] ?: '-') ?></strong>
                    </div>
                    <div class="detail-info">
                        <small>Ringkasan Transaksi</small>
                        <strong><?= (int) $user_detail['total_pesanan'] ?> Pesanan · <?= formatRupiah($user_detail['total_belanja']) ?></strong>
                    </div>
                    <?php if (!empty($user_detail['alamat'])): ?>
                        <div class="detail-info" style="grid-column:1/-1;">
                            <small>Alamat Tersimpan</small>
                            <strong><?= nl2br(e($user_detail['alamat'])) ?></strong>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="sub-heading">5 Pesanan Terakhir</div>
                <?php if (empty($user_pesanan)): ?>
                    <p style="color:var(--ink-muted);font-size:13px;">Pengguna ini belum memiliki pesanan.</p>
                <?php else: ?>
                    <?php foreach ($user_pesanan as $up): ?>
                        <div class="mini-order">
                            <div>
                                <strong class="mono"><?= e($up['no_pesanan']) ?></strong>
                                <span style="color:var(--ink-muted);margin-left:8px;">
                                    <?= e(date('d M Y', strtotime((string) $up['created_at']))) ?>
                                </span>
                            </div>
                            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                <span class="badge <?= orderStatusBadgeClass((string) $up['status_pesanan']) ?>">
                                    <?= e($up['status_pesanan']) ?>
                                </span>
                                <span class="badge <?= orderStatusBadgeClass((string) $up['status_pembayaran']) ?>">
                                    <?= e($up['status_pembayaran']) ?>
                                </span>
                                <strong><?= formatRupiah($up['total_harga']) ?></strong>
                                <a class="detail-link" href="pesanan.php?id=<?= (int) $up['id'] ?>">Buka →</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <div class="action-grid">
                    <form class="action-box" method="POST" action="handlers/user_handler.php">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
                        <input type="hidden" name="action" value="update_role">
                        <input type="hidden" name="user_id" value="<?= (int) $user_detail['id'] ?>">

                        <label for="role-select">Ubah Role Pengguna</label>
                        <select id="role-select" name="role" <?= (int) $user_detail['id'] === $current_admin_id ? 'disabled' : '' ?>>
                            <?php foreach ($valid_roles as $r): ?>
                                <option value="<?= e($r) ?>" <?= $user_detail['role'] === $r ? 'selected' : '' ?>>
                                    <?= e($r) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" <?= (int) $user_detail['id'] === $current_admin_id ? 'disabled style="opacity:.55;cursor:not-allowed;"' : '' ?>>
                            Simpan Perubahan Role
                        </button>
                    </form>

                    <form
                        class="action-box danger-box"
                        method="POST"
                        action="handlers/user_handler.php"
                        onsubmit="return confirm('Yakin ingin menghapus akun pengguna ini secara permanen?');">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
                        <input type="hidden" name="action" value="delete_user">
                        <input type="hidden" name="user_id" value="<?= (int) $user_detail['id'] ?>">

                        <label>Zona Berbahaya</label>
                        <p style="font-size:12px;color:var(--ink-secondary);min-height:42px;display:flex;align-items:center;">
                            Hapus akun jika pengguna tidak lagi aktif dan tidak memiliki riwayat transaksi.
                        </p>
                        <button type="submit" <?= (int) $user_detail['id'] === $current_admin_id ? 'disabled style="opacity:.55;cursor:not-allowed;"' : '' ?>>
                            Hapus Pengguna
                        </button>
                    </form>
                </div>
            </section>
        <?php endif; ?>
    </main>
</body>

</html>