<?php
require 'config/database.php';
require 'includes/functions.php';

requireLogin('');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    header('Location: my_listings.php');
    exit;
}

$id = (int)($_POST['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM listings WHERE id = ?");
$stmt->execute([$id]);
$listing = $stmt->fetch();

if ($listing && ((int)$listing['seller_id'] === (int)$_SESSION['user_id'] || isAdmin())) {
    // Hanya listing aktif / sudah dihapus admin yang boleh dibersihkan permanen.
    // Listing Menunggu atau Terjual wajib mempertahankan riwayat.
    if (!in_array($listing['status'], ['active', 'removed'], true)) {
        $_SESSION['flash_error'] = 'Listing berstatus "' . statusLabel($listing['status']) . '" tidak bisa dihapus permanen. Batalkan pesanan atau gunakan nonaktif.';
        header('Location: my_listings.php');
        exit;
    }

    // Jangan pernah hapus listing yang punya riwayat transaksi: review/sengketa
    // pembeli ikut terhapus lewat FK cascade. Riwayat harus tetap utuh.
    $stats = listingTransactionStats($pdo, $id);
    if ($stats['total'] > 0) {
        $_SESSION['flash_error'] = 'Listing ini punya riwayat transaksi, jadi tidak bisa dihapus permanen. Riwayat pembeli harus dipertahankan.';
        header('Location: my_listings.php');
        exit;
    }

    // Kumpulkan nama file SEBELUM baris DB dihapus, lalu hapus file hanya
    // setelah commit sukses (kalau DELETE gagal, foto tidak ikut hilang).
    $files = [];
    foreach (listingPhotos($pdo, $id) as $p) {
        $files[] = $p['photo'];
    }
    if (!empty($listing['photo'])) {
        $files[] = $listing['photo'];
    }

    try {
        $pdo->beginTransaction();
        $del = $pdo->prepare("DELETE FROM listings WHERE id = ?");
        $del->execute([$id]);
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['flash_error'] = 'Gagal menghapus listing, coba lagi.';
        header('Location: my_listings.php');
        exit;
    }

    foreach (array_unique($files) as $f) {
        deletePhotoFile($f);
    }
    $_SESSION['flash_success'] = 'Listing dihapus permanen.';
}

header('Location: my_listings.php');
exit;
