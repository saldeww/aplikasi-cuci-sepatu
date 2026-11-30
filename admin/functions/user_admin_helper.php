<?php

declare(strict_types=1);

function getAdminUserValidRoles(): array
{
    return ['Customer', 'Admin'];
}

function getAdminUserStats(mysqli $conn): array
{
    $stats = [
        'Total'    => 0,
        'Customer' => 0,
        'Admin'    => 0,
    ];

    $result = $conn->query("SELECT role, COUNT(*) AS total FROM users GROUP BY role");
    while ($row = $result->fetch_assoc()) {
        $role  = (string) ($row['role'] ?? '');
        $count = (int) ($row['total'] ?? 0);
        $stats['Total'] += $count;

        if (isset($stats[$role])) {
            $stats[$role] = $count;
        }
    }

    return $stats;
}

function getAdminUsersList(mysqli $conn, string $q = '', string $role = ''): array
{
    $validRoles = getAdminUserValidRoles();

    $sql = "
        SELECT
            u.id,
            u.nama,
            u.email,
            u.no_wa,
            u.role,
            u.created_at,
            COUNT(p.id) AS total_pesanan,
            COALESCE(SUM(CASE WHEN p.status_pembayaran = 'Paid' THEN p.total_harga ELSE 0 END), 0) AS total_belanja
        FROM users u
        LEFT JOIN pesanan p ON p.user_id = u.id
        WHERE 1=1
    ";

    $params = [];
    $types  = '';

    if ($q !== '') {
        $sql .= " AND (u.nama LIKE ? OR u.email LIKE ? OR u.no_wa LIKE ?)";
        $like = "%{$q}%";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= 'sss';
    }

    if (in_array($role, $validRoles, true)) {
        $sql .= " AND u.role = ?";
        $params[] = $role;
        $types .= 's';
    }

    $sql .= "
        GROUP BY u.id
        ORDER BY
            FIELD(u.role, 'Admin', 'Customer') ASC,
            u.created_at DESC,
            u.id DESC
    ";

    $stmt = $conn->prepare($sql);
    if ($params !== []) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();

    $users = [];
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }
    $stmt->close();

    return $users;
}

function getAdminUserDetail(mysqli $conn, int $userId): ?array
{
    if ($userId <= 0) {
        return null;
    }

    $stmt = $conn->prepare("
        SELECT
            u.*,
            COUNT(p.id) AS total_pesanan,
            COALESCE(SUM(CASE WHEN p.status_pembayaran = 'Paid' THEN p.total_harga ELSE 0 END), 0) AS total_belanja
        FROM users u
        LEFT JOIN pesanan p ON p.user_id = u.id
        WHERE u.id = ?
        GROUP BY u.id
        LIMIT 1
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $user ?: null;
}

function getAdminUserRecentOrders(mysqli $conn, int $userId, int $limit = 5): array
{
    if ($userId <= 0) {
        return [];
    }

    $limit = max(1, min(50, $limit));

    $stmt = $conn->prepare("
        SELECT id, no_pesanan, total_harga, status_pesanan, status_pembayaran, created_at
        FROM pesanan
        WHERE user_id = ?
        ORDER BY created_at DESC, id DESC
        LIMIT ?
    ");
    $stmt->bind_param("ii", $userId, $limit);
    $stmt->execute();
    $result = $stmt->get_result();

    $orders = [];
    while ($row = $result->fetch_assoc()) {
        $orders[] = $row;
    }
    $stmt->close();

    return $orders;
}

function updateAdminUserRole(mysqli $conn, int $targetId, int $currentAdminId, string $newRole): array
{
    $validRoles = getAdminUserValidRoles();

    if ($targetId <= 0) {
        return ['type' => 'error', 'message' => 'ID pengguna tidak valid.', 'redirect_id' => 0];
    }

    if (!in_array($newRole, $validRoles, true)) {
        return ['type' => 'error', 'message' => 'Role yang dipilih tidak valid.', 'redirect_id' => $targetId];
    }

    if ($targetId === $currentAdminId && $newRole !== 'Admin') {
        return [
            'type' => 'error',
            'message' => 'Kamu tidak dapat mengubah role akunmu sendiri menjadi Customer.',
            'redirect_id' => $targetId,
        ];
    }

    $stmt = $conn->prepare("UPDATE users SET role = ? WHERE id = ?");
    $stmt->bind_param("si", $newRole, $targetId);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    if ($affected === 0) {
        return [
            'type' => 'error',
            'message' => 'Pengguna tidak ditemukan atau role sudah sesuai.',
            'redirect_id' => $targetId,
        ];
    }

    return [
        'type' => 'success',
        'message' => 'Role pengguna berhasil diperbarui menjadi ' . $newRole . '.',
        'redirect_id' => $targetId,
    ];
}

function deleteAdminUserAccount(mysqli $conn, int $targetId, int $currentAdminId): array
{
    if ($targetId <= 0) {
        return ['type' => 'error', 'message' => 'ID pengguna tidak valid.', 'redirect_id' => 0];
    }

    if ($targetId === $currentAdminId) {
        return [
            'type' => 'error',
            'message' => 'Kamu tidak dapat menghapus akun yang sedang digunakan.',
            'redirect_id' => $targetId,
        ];
    }

    try {
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        $stmt->bind_param("i", $targetId);
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();

        if ($affected <= 0) {
            return ['type' => 'error', 'message' => 'Pengguna tidak ditemukan.', 'redirect_id' => 0];
        }

        return ['type' => 'success', 'message' => 'Akun pengguna berhasil dihapus.', 'redirect_id' => 0];
    } catch (Throwable $e) {
        error_log('Delete user error: ' . $e->getMessage());
        return [
            'type' => 'error',
            'message' => 'Pengguna tidak dapat dihapus karena masih memiliki data pesanan terkait.',
            'redirect_id' => $targetId,
        ];
    }
}

function userRoleBadgeClass(string $role): string
{
    return $role === 'Admin' ? 'info' : 'success';
}

function orderStatusBadgeClass(string $status): string
{
    return match ($status) {
        'Selesai', 'Paid' => 'success',
        'Dibatalkan' => 'danger',
        'Pending', 'Unpaid' => 'pending',
        'Diproses' => 'info',
        default => 'neutral',
    };
}
