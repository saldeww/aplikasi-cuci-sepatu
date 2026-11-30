<?php
session_start();

if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'Admin'
) {
    header('Location: ../login.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../functions/helper.php';

if (empty($_SESSION['csrf_layanan'])) {
    $_SESSION['csrf_layanan'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['csrf_layanan'];

$flash = $_SESSION['flash_layanan'] ?? null;
unset($_SESSION['flash_layanan']);

// Sanitasi & validasi parameter filter
$q = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($q) > 100) {
    $q = mb_substr($q, 0, 100);
}

$kategori = filter_input(INPUT_GET, 'kategori', FILTER_VALIDATE_INT);
$kategori = ($kategori !== false && $kategori > 0) ? $kategori : 0;

$allowed_status = ['Aktif', 'Nonaktif'];
$raw_status = (string) ($_GET['status'] ?? '');
$status = in_array($raw_status, $allowed_status, true) ? $raw_status : '';

// Ambil daftar kategori
$kategori_list = [];
$kategori_result = $conn->query("
    SELECT id, nama
    FROM category
    ORDER BY nama ASC
");

if ($kategori_result instanceof mysqli_result) {
    while ($row = $kategori_result->fetch_assoc()) {
        $kategori_list[] = $row;
    }
    $kategori_result->free();
}

// Ambil statistik layanan
$stats = [
    'total' => 0,
    'aktif' => 0,
    'nonaktif' => 0,
];

$total_result = $conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'Aktif' THEN 1 ELSE 0 END) AS aktif,
        SUM(CASE WHEN status = 'Nonaktif' THEN 1 ELSE 0 END) AS nonaktif
    FROM layanan
");

if ($total_result instanceof mysqli_result) {
    $fetched_stats = $total_result->fetch_assoc();
    if ($fetched_stats) {
        $stats = array_merge($stats, $fetched_stats);
    }
    $total_result->free();
}

// Susun query daftar layanan dengan prepared statement
$sql = "
    SELECT
        l.id,
        l.category_id,
        l.nama_layanan,
        l.deskripsi,
        l.waktu,
        l.harga,
        l.gambar,
        l.badge,
        l.status,
        c.nama AS nama_kategori
    FROM layanan l
    LEFT JOIN category c ON c.id = l.category_id
    WHERE 1=1
";

$params = [];
$types = '';

if ($q !== '') {
    $sql .= " AND (l.nama_layanan LIKE ? OR l.deskripsi LIKE ?)";
    $keyword = "%{$q}%";
    $params[] = $keyword;
    $params[] = $keyword;
    $types .= 'ss';
}

if ($kategori > 0) {
    $sql .= " AND l.category_id = ?";
    $params[] = $kategori;
    $types .= 'i';
}

if ($status !== '') {
    $sql .= " AND l.status = ?";
    $params[] = $status;
    $types .= 's';
}

$sql .= " ORDER BY l.id DESC";

$layanan_list = [];
$stmt = $conn->prepare($sql);

if ($stmt) {
    if ($params) {
        $stmt->bind_param($types, ...$params);
    }

    if ($stmt->execute()) {
        $result = $stmt->get_result();
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $layanan_list[] = $row;
            }
            $result->free();
        }
    }

    $stmt->close();
}

function layananBadgeClass($status)
{
    return $status === 'Aktif' ? 'active' : 'inactive';
}

function resolveGambarSrc($gambar)
{
    $path = trim((string) $gambar);
    if ($path === '') {
        return '';
    }

    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }

    return '../' . ltrim($path, '/');
}

$has_filter = ($q !== '' || $kategori > 0 || $status !== '');
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manajemen Layanan | Cuci Disini</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        *,
        *::before,
        *::after {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: #f6f7fb;
            color: #172033;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        button,
        input,
        select {
            font: inherit;
        }

        .sidebar {
            position: fixed;
            inset: 0 auto 0 0;
            width: 245px;
            padding: 27px 18px;
            background: #17172e;
            color: white;
        }

        .brand {
            font-size: 19px;
            font-weight: 800;
            margin-bottom: 40px;
        }

        .brand span {
            display: inline-grid;
            place-items: center;
            width: 37px;
            height: 37px;
            margin-right: 8px;
            border-radius: 11px;
            background: #6366f1;
        }

        .menu-label {
            color: #8585a3;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1px;
            margin: 0 10px 12px;
        }

        .menu {
            display: grid;
            gap: 7px;
        }

        .menu a {
            padding: 13px;
            border-radius: 10px;
            color: #c4c4d8;
            font-size: 13px;
            font-weight: 600;
        }

        .menu a:hover,
        .menu a.active {
            background: #6366f1;
            color: white;
        }

        .main {
            margin-left: 245px;
            padding: 32px;
            max-width: 1600px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 26px;
        }

        h1 {
            font-size: 24px;
            font-weight: 800;
        }

        .subtitle {
            color: #8991a2;
            font-size: 12px;
            margin-top: 6px;
        }

        .primary-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 17px;
            border: 0;
            border-radius: 10px;
            background: #4f46e5;
            color: white;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
        }

        .primary-btn:hover {
            background: #4338ca;
        }

        .flash {
            padding: 14px 17px;
            border-radius: 11px;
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

        .stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }

        .stat-card {
            padding: 19px;
            border: 1px solid #eaecf2;
            border-radius: 14px;
            background: white;
        }

        .stat-card small {
            color: #8991a2;
            font-size: 11px;
            font-weight: 600;
        }

        .stat-card strong {
            display: block;
            margin-top: 9px;
            font-size: 25px;
            font-weight: 800;
        }

        .stat-card .green {
            color: #16a34a;
        }

        .stat-card .gray {
            color: #64748b;
        }

        .filter-card {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
            padding: 16px;
            background: white;
            border: 1px solid #eaecf2;
            border-radius: 14px;
            margin-bottom: 18px;
        }

        .filter-card input,
        .filter-card select {
            min-height: 42px;
            padding: 0 12px;
            border: 1px solid #e2e5ed;
            border-radius: 9px;
            background: white;
            font-size: 12px;
            outline: none;
        }

        .filter-card input {
            flex: 1;
            min-width: 180px;
        }

        .filter-card button {
            min-height: 42px;
            padding: 0 17px;
            border: 0;
            border-radius: 9px;
            background: #eef2ff;
            color: #4338ca;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
        }

        .filter-card button:hover {
            background: #e0e7ff;
        }

        .reset-btn {
            display: inline-flex;
            align-items: center;
            min-height: 42px;
            padding: 0 14px;
            border-radius: 9px;
            background: #f1f3f6;
            color: #475569;
            font-size: 12px;
            font-weight: 700;
        }

        .reset-btn:hover {
            background: #e2e8f0;
        }

        .table-card {
            overflow: hidden;
            background: white;
            border: 1px solid #eaecf2;
            border-radius: 15px;
        }

        .table-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            padding: 19px 20px;
            border-bottom: 1px solid #edf0f4;
        }

        .table-heading h2 {
            font-size: 15px;
        }

        .table-heading p {
            color: #9299a8;
            font-size: 11px;
            margin-top: 5px;
        }

        .table-scroll {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 850px;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 14px 16px;
            border-bottom: 1px solid #f0f1f5;
            text-align: left;
            font-size: 11px;
        }

        th {
            background: #fafbfc;
            color: #8991a2;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: .4px;
        }

        .service {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 210px;
        }

        .service img,
        .service-placeholder {
            width: 54px;
            height: 54px;
            flex-shrink: 0;
            border-radius: 10px;
            object-fit: cover;
            background: #f1f3f6;
        }

        .service strong {
            display: block;
            color: #202a3d;
            font-size: 12px;
        }

        .service small {
            display: block;
            margin-top: 5px;
            color: #9299a8;
            font-size: 10px;
        }

        .price {
            font-weight: 800;
            white-space: nowrap;
        }

        .badge {
            display: inline-block;
            padding: 6px 9px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
        }

        .badge.active {
            background: #dcfce7;
            color: #166534;
        }

        .badge.inactive {
            background: #f1f3f6;
            color: #64748b;
        }

        .actions {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .edit-btn,
        .toggle-btn,
        .delete-btn {
            padding: 8px 10px;
            border: 0;
            border-radius: 8px;
            font-size: 10px;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
            text-decoration: none;
            display: inline-block;
        }

        .edit-btn {
            background: #eef2ff;
            color: #4338ca;
        }

        .toggle-btn {
            background: #f1f3f6;
            color: #475569;
        }

        .delete-btn {
            background: #fee2e2;
            color: #991b1b;
        }

        .delete-btn:hover {
            background: #fecaca;
        }

        .empty {
            padding: 40px;
            text-align: center;
            color: #9299a8;
        }

        @media(max-width: 850px) {
            .sidebar {
                position: static;
                width: 100%;
                padding: 16px;
            }

            .brand {
                margin-bottom: 17px;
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
                margin: 0;
                padding: 22px 15px;
            }
        }

        @media(max-width: 550px) {
            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }

            h1 {
                font-size: 20px;
            }

            .stats {
                gap: 8px;
            }

            .stat-card {
                padding: 13px;
            }

            .stat-card strong {
                font-size: 21px;
            }

            .stat-card small {
                font-size: 10px;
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
        <div class="brand"><span>C</span> Cuci Disini</div>

        <div class="menu-label">MENU UTAMA</div>

        <aside class="sidebar">
            <div class="brand">
                <span class="brand-mark">C</span>
                Cuci Disini
            </div>

            <div class="menu-label">MENU UTAMA</div>

            <nav class="menu">
                <a href="dashboard.php">⌂ Dashboard</a>
                <a href="pesanan.php">📦 Manajemen Pesanan</a>
                <a href="layanan.php" class="active">🧼 Manajemen Layanan</a>
                <a href="feedback.php">💬 Manajemen Feedback</a>
                <a href="users.php">👤 Manajemen User</a>

                <a href="../index.php">↗ Lihat Website</a>
            </nav>

            <div class="sidebar-bottom">
                <a href="../logout.php">⇥ Keluar dari akun</a>
            </div>
        </aside>
    </aside>

    <main class="main">

        <header class="topbar">
            <div>
                <h1>Manajemen Layanan</h1>
                <p class="subtitle">
                    Atur katalog, harga, varian, ukuran, dan layanan tambahan.
                </p>
            </div>

            <a href="tambah_layanan.php" class="primary-btn">
                + Tambah Layanan
            </a>
        </header>

        <?php if ($flash): ?>
            <div class="flash <?= e($flash['type'] ?? 'success') ?>">
                <?= e($flash['message'] ?? '') ?>
            </div>
        <?php endif; ?>

        <section class="stats">
            <div class="stat-card">
                <small>Total Layanan</small>
                <strong><?= (int) ($stats['total'] ?? 0) ?></strong>
            </div>

            <div class="stat-card">
                <small>Layanan Aktif</small>
                <strong class="green"><?= (int) ($stats['aktif'] ?? 0) ?></strong>
            </div>

            <div class="stat-card">
                <small>Layanan Nonaktif</small>
                <strong class="gray"><?= (int) ($stats['nonaktif'] ?? 0) ?></strong>
            </div>
        </section>

        <form method="GET" class="filter-card">
            <input
                type="search"
                name="q"
                maxlength="100"
                placeholder="Cari nama atau deskripsi layanan..."
                value="<?= e($q) ?>">

            <select name="kategori">
                <option value="0">Semua kategori</option>

                <?php foreach ($kategori_list as $cat): ?>
                    <option
                        value="<?= (int) $cat['id'] ?>"
                        <?= $kategori === (int) $cat['id'] ? 'selected' : '' ?>>
                        <?= e($cat['nama_layanan']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="status">
                <option value="">Semua status</option>
                <option value="Aktif" <?= $status === 'Aktif' ? 'selected' : '' ?>>
                    Aktif
                </option>
                <option value="Nonaktif" <?= $status === 'Nonaktif' ? 'selected' : '' ?>>
                    Nonaktif
                </option>
            </select>

            <button type="submit">Terapkan Filter</button>

            <?php if ($has_filter): ?>
                <a href="layanan.php" class="reset-btn">Reset</a>
            <?php endif; ?>
        </form>

        <section class="table-card">
            <div class="table-heading">
                <div>
                    <h2>Daftar Layanan</h2>
                    <p><?= count($layanan_list) ?> layanan ditemukan</p>
                </div>
            </div>

            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>Layanan</th>
                            <th>Kategori</th>
                            <th>Harga Dasar</th>
                            <th>Durasi</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (!$layanan_list): ?>
                            <tr>
                                <td colspan="6" class="empty">
                                    Belum ada layanan atau tidak ada hasil pencarian.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($layanan_list as $item): ?>
                                <?php $gambarSrc = resolveGambarSrc($item['gambar'] ?? ''); ?>
                                <tr>
                                    <td>
                                        <div class="service">
                                            <?php if ($gambarSrc !== ''): ?>
                                                <img
                                                    src="<?= e($gambarSrc) ?>"
                                                    alt="<?= e($item['nama_layanan']) ?>">
                                            <?php else: ?>
                                                <div class="service-placeholder"></div>
                                            <?php endif; ?>

                                            <div>
                                                <strong><?= e($item['nama_layanan']) ?></strong>
                                                <small>
                                                    <?= e($item['badge'] ?: 'Tanpa badge') ?>
                                                </small>
                                            </div>
                                        </div>
                                    </td>

                                    <td><?= e($item['nama_kategori'] ?? 'Tanpa kategori') ?></td>

                                    <td class="price"><?= formatRupiah($item['harga']) ?></td>

                                    <td><?= e($item['waktu'] ?: '-') ?></td>

                                    <td>
                                        <span class="badge <?= layananBadgeClass($item['status']) ?>">
                                            <?= e($item['status']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="actions">
                                            <a href="edit_layanan.php?id=<?= (int) $item['id'] ?>" class="edit-btn">
                                                Edit
                                            </a>

                                            <form
                                                action="handlers/layanan_handler.php"
                                                method="POST"
                                                onsubmit="return confirm('Yakin ingin mengubah status layanan ini?')">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                                <input type="hidden" name="aksi" value="toggle_status">
                                                <input type="hidden" name="layanan_id" value="<?= (int) $item['id'] ?>">
                                                <button type="submit" class="toggle-btn">
                                                    <?= $item['status'] === 'Aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>
                                                </button>
                                            </form>

                                            <form
                                                action="handlers/layanan_handler.php"
                                                method="POST"
                                                onsubmit="return confirmDeleteLayanan(this)">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                                <input type="hidden" name="aksi" value="hapus">
                                                <input type="hidden" name="layanan_id" value="<?= (int) $item['id'] ?>">
                                                <button
                                                    type="submit"
                                                    class="delete-btn"
                                                    data-nama="<?= e($item['nama_layanan']) ?>">
                                                    Hapus
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

    </main>

    <script>
        function confirmDeleteLayanan(form) {
            const btn = form.querySelector('.delete-btn');
            const nama = btn ? (btn.dataset.nama || 'layanan ini') : 'layanan ini';
            return confirm('Hapus layanan ' + JSON.stringify(nama) + '?\nTindakan ini tidak dapat dibatalkan.');
        }
    </script>

</body>

</html>