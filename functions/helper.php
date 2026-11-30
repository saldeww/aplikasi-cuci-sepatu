
<?php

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
    $result = $conn->query("
        SELECT id, nama_layanan, status,harga,gambar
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

// 2. Panggil fungsi untuk mengisi $layanan_list
$layanan_list = layananlist($conn);

// 3. Ambil 5 data pertama untuk layanan unggulan
$layanan_unggulan = array_slice($layanan_list, 0, 5);
function buatLinkWhatsAppPesanan(array $pesanan): string
{
    $nomorAdmin = '6281290863610';

    $pesan = [
        'Halo Admin Cuci Disini, saya ingin mengonfirmasi pesanan.',
        '',
        '*DETAIL PESANAN*',
        'No. Pesanan: ' . $pesanan['no_pesanan'],
        'Nama: ' . $pesanan['nama_lengkap'],
        'No. WhatsApp: ' . $pesanan['no_wa'],
        'Tanggal: ' . date('d-m-Y H:i', strtotime($pesanan['created_at'])),
        '',
        '*RINCIAN LAYANAN*'
    ];

    foreach ($pesanan['detail'] as $index => $detail) {
        $pesan[] = ($index + 1) . '. ' . $detail['nama_layanan'];

        if ($detail['varian'] !== '') {
            $pesan[] = 'Varian: ' . $detail['varian'];
        }

        if ($detail['ukuran'] !== '') {
            $pesan[] = 'Ukuran: ' . $detail['ukuran'];
        }

        if (!empty($detail['addons'])) {
            $namaAddon = [];

            foreach ($detail['addons'] as $addon) {
                if (!empty($addon['nama'])) {
                    $namaAddon[] = $addon['nama'];
                }
            }

            if ($namaAddon) {
                $pesan[] = 'Addon: ' . implode(', ', $namaAddon);
            }
        }

        $pesan[] = 'Jumlah: ' . $detail['jumlah'];
        $pesan[] = 'Subtotal: ' . formatRupiah($detail['subtotal']);

        if ($detail['catatan'] !== '') {
            $pesan[] = 'Catatan: ' . $detail['catatan'];
        }
    }

    $biayaPengantaran = $pesanan['total_harga'] - $pesanan['subtotal_layanan'];

    $pesan[] = '';
    $pesan[] = '*INFORMASI PENGANTARAN*';
    $pesan[] = 'Metode: ' . $pesanan['metode_pengantaran'];
    $pesan[] = 'Jadwal: ' . date('d-m-Y H:i', strtotime($pesanan['jadwal_pelaksanaan']));
    $pesan[] = 'Alamat: ' . $pesanan['alamat_pengantaran'];

    $pesan[] = '';
    $pesan[] = '*PEMBAYARAN*';
    $pesan[] = 'Metode: ' . $pesanan['metode_pembayaran'];
    $pesan[] = 'Status: ' . $pesanan['status_pembayaran'];
    $pesan[] = 'Subtotal layanan: ' . formatRupiah($pesanan['subtotal_layanan']);
    $pesan[] = 'Biaya pengantaran: ' . formatRupiah($biayaPengantaran);
    $pesan[] = 'TOTAL: ' . formatRupiah($pesanan['total_harga']);

    $pesan[] = '';
    $pesan[] = 'Mohon bantuannya untuk konfirmasi pesanan saya. Terima kasih.';

    return 'https://wa.me/' . $nomorAdmin . '?text=' . urlencode(implode("\n", $pesan));
}
?>
