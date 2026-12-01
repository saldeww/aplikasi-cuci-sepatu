<?php
if (!isset($conn)) {
    require_once __DIR__ . '/../config/database.php';
}

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function formatRupiah($harga)
{
    return 'Rp ' . number_format((float) $harga, 0, ',', '.');
}

// 1. Definisi fungsi untuk mengambil daftar layanan aktif
function layananlist($conn)
{
    if (!($conn instanceof mysqli)) {
        return [];
    }

    $result = $conn->query("
        SELECT id, nama_layanan, status, harga, gambar
        FROM layanan
        WHERE status = 'Aktif'
    ");

    $layananList = [];

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $layananList[] = $row;
        }
    }

    return $layananList;
}

// 2. Panggil fungsi untuk mengisi $layanan_list jika $conn tersedia
$layanan_list = isset($conn) ? layananlist($conn) : [];

// 3. Ambil 5 data pertama untuk layanan unggulan
$layanan_unggulan = array_slice($layanan_list, 0, 5);

function buatLinkWhatsAppPesanan(array $pesanan): string
{
    $nomorAdmin = '6281290863610';

    $pesan = [
        'Halo Admin Cuci Disini, saya ingin mengonfirmasi pesanan.',
        '',
        '*DETAIL PESANAN*',
        'No. Pesanan: ' . ($pesanan['no_pesanan'] ?? '-'),
        'Nama: ' . ($pesanan['nama_lengkap'] ?? '-'),
        'No. WhatsApp: ' . ($pesanan['no_wa'] ?? '-'),
        'Tanggal: ' . (!empty($pesanan['created_at']) ? date('d-m-Y H:i', strtotime((string) $pesanan['created_at'])) : '-'),
        '',
        '*RINCIAN LAYANAN*'
    ];

    foreach ($pesanan['detail'] ?? [] as $index => $detail) {
        $pesan[] = ($index + 1) . '. ' . ($detail['nama_layanan'] ?? 'Layanan');

        if (!empty($detail['varian'])) {
            $pesan[] = 'Varian: ' . $detail['varian'];
        }

        if (!empty($detail['ukuran'])) {
            $pesan[] = 'Ukuran: ' . $detail['ukuran'];
        }

        if (!empty($detail['addons']) && is_array($detail['addons'])) {
            $namaAddon = [];

            foreach ($detail['addons'] as $addon) {
                if (is_array($addon) && !empty($addon['nama'])) {
                    $namaAddon[] = $addon['nama'];
                } elseif (is_string($addon) && $addon !== '') {
                    $namaAddon[] = $addon;
                }
            }

            if ($namaAddon) {
                $pesan[] = 'Addon: ' . implode(', ', $namaAddon);
            }
        }

        $pesan[] = 'Jumlah: ' . ($detail['jumlah'] ?? 1);
        $pesan[] = 'Subtotal: ' . formatRupiah($detail['subtotal'] ?? 0);

        if (!empty($detail['catatan'])) {
            $pesan[] = 'Catatan: ' . $detail['catatan'];
        }
    }

    $subtotalLayanan = (float) ($pesanan['subtotal_layanan'] ?? 0);
    $totalHarga      = (float) ($pesanan['total_harga'] ?? 0);
    $biayaPengantaran = $totalHarga - $subtotalLayanan;

    $pesan[] = '';
    $pesan[] = '*INFORMASI PENGANTARAN*';
    $pesan[] = 'Metode: ' . ($pesanan['metode_pengantaran'] ?? '-');
    $pesan[] = 'Jadwal: ' . (!empty($pesanan['jadwal_pelaksanaan']) ? date('d-m-Y H:i', strtotime((string) $pesanan['jadwal_pelaksanaan'])) : '-');
    $pesan[] = 'Alamat: ' . ($pesanan['alamat_pengantaran'] ?? '-');

    $pesan[] = '';
    $pesan[] = '*PEMBAYARAN*';
    $pesan[] = 'Metode: ' . ($pesanan['metode_pembayaran'] ?? '-');
    $pesan[] = 'Status: ' . ($pesanan['status_pembayaran'] ?? '-');
    $pesan[] = 'Subtotal layanan: ' . formatRupiah($subtotalLayanan);
    $pesan[] = 'Biaya pengantaran: ' . formatRupiah($biayaPengantaran);
    $pesan[] = 'TOTAL: ' . formatRupiah($totalHarga);

    $pesan[] = '';
    $pesan[] = 'Mohon bantuannya untuk konfirmasi pesanan saya. Terima kasih.';

    return 'https://wa.me/' . $nomorAdmin . '?text=' . urlencode(implode("\n", $pesan));
}
