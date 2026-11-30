<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Jakarta');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../admin/users.php');
    exit;
}

if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'Admin'
) {
    header('Location: ../login.php');
    exit;
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../functions/user_admin_helper.php';

$currentAdminId = (int) $_SESSION['user_id'];
$csrfSession    = (string) ($_SESSION['csrf_admin_users'] ?? '');
$csrfPost       = (string) ($_POST['csrf_token'] ?? '');
$action         = (string) ($_POST['action'] ?? '');
$targetId       = (int) ($_POST['user_id'] ?? 0);

if ($csrfSession === '' || !hash_equals($csrfSession, $csrfPost)) {
    $_SESSION['flash_admin_users'] = [
        'type' => 'error',
        'message' => 'Token keamanan tidak valid. Silakan muat ulang halaman.',
    ];
    header('Location: ../admin/users.php');
    exit;
}

if ($action === 'update_role') {
    $newRole = trim((string) ($_POST['role'] ?? ''));
    $result  = updateAdminUserRole($conn, $targetId, $currentAdminId, $newRole);
} elseif ($action === 'delete_user') {
    $result = deleteAdminUserAccount($conn, $targetId, $currentAdminId);
} else {
    $result = [
        'type' => 'error',
        'message' => 'Aksi tidak dikenali.',
        'redirect_id' => $targetId > 0 ? $targetId : 0,
    ];
}

$_SESSION['csrf_admin_users'] = bin2hex(random_bytes(32));
$_SESSION['flash_admin_users'] = [
    'type' => $result['type'],
    'message' => $result['message'],
];

$redirectId = (int) ($result['redirect_id'] ?? 0);
$location   = $redirectId > 0
    ? '../admin/users.php?id=' . $redirectId
    : '../admin/users.php';

header('Location: ' . $location);
exit;
