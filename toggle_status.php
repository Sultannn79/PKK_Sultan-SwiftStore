<?php
require 'config/database.php';
require 'includes/functions.php';

requireLogin('');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    header('Location: my_listings.php');
    exit;
}

$id = (int)($_POST['id'] ?? 0);
$to = $_POST['to'] ?? '';

if (!in_array($to, ['active', 'sold'], true)) {
    header('Location: my_listings.php');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM listings WHERE id = ?");
$stmt->execute([$id]);
$listing = $stmt->fetch();

if ($listing && ((int)$listing['seller_id'] === (int)$_SESSION['user_id'] || isAdmin())) {
    // Listing yang dihapus admin tidak bisa diaktifkan user — hanya admin via Pulihkan.
    if ($listing['status'] === 'removed' && !isAdmin()) {
        $_SESSION['flash_error'] = 'Listing ini dihapus admin karena: ' . ($listing['removed_reason'] ?? 'melanggar peraturan') . '.';
        header('Location: my_listings.php');
        exit;
    }
    // Kalau sedang pending (Menunggu), jangan ubah langsung dari sini.
    // Penjual harus pakai Konfirmasi Pembayaran / Batalkan Pesanan.
    if ($listing['status'] === 'pending') {
        $_SESSION['flash_error'] = 'Listing sedang dipesan (Menunggu). Pakai Konfirmasi Pembayaran / Batalkan Pesanan.';
        header('Location: listing.php?id=' . $id);
        exit;
    }
    // Cegah penjualan ganda: listing yang sudah terjual via transaksi selesai
    // tidak boleh diaktifkan lagi. (Penjualan manual tanpa transaksi masih boleh dibatalkan.)
    if ($to === 'active' && $listing['status'] === 'sold') {
        $stats = listingTransactionStats($pdo, $id);
        if ($stats['completed'] > 0) {
            $_SESSION['flash_error'] = 'Listing sudah terjual melalui transaksi dan tidak bisa diaktifkan lagi.';
            header('Location: listing.php?id=' . $id);
            exit;
        }
    }
    $upd = $pdo->prepare("UPDATE listings SET status = ? WHERE id = ?");
    $upd->execute([$to, $id]);
    $_SESSION['flash_success'] = $to === 'sold' ? 'Ditandai sebagai terjual.' : 'Listing diaktifkan kembali.';
}

header('Location: my_listings.php');
exit;
