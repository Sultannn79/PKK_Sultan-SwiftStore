<?php
// Penjual menekan "Konfirmasi Pembayaran": bukti sudah diverifikasi -> pending -> sold,
// kredensial otomatis terbuka untuk pembeli.
require 'config/database.php';
require 'includes/functions.php';

requireLogin('');
ensurePaymentColumns($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    header('Location: my_listings.php');
    exit;
}

$id = (int)($_POST['id'] ?? 0);

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT * FROM listings WHERE id = ? FOR UPDATE");
    $stmt->execute([$id]);
    $listing = $stmt->fetch();

    if (!$listing || $listing['status'] !== 'pending') {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Listing ini tidak sedang menunggu konfirmasi.';
        header('Location: my_listings.php');
        exit;
    }
    if ((int)$listing['seller_id'] !== (int)$_SESSION['user_id'] && !isAdmin()) {
        $pdo->rollBack();
        header('Location: my_listings.php');
        exit;
    }

    $tstmt = $pdo->prepare("SELECT * FROM transactions WHERE listing_id = ? AND status = 'pending' LIMIT 1 FOR UPDATE");
    $tstmt->execute([$id]);
    $trx = $tstmt->fetch();

    if (!$trx) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Tidak ada pesanan menunggu untuk listing ini.';
        header('Location: my_listings.php');
        exit;
    }
    if (empty($trx['payment_proof'])) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Pembeli belum mengupload bukti pembayaran. Minta pembeli upload dulu sebelum konfirmasi.';
        header('Location: listing.php?id=' . $id);
        exit;
    }

    $upd = $pdo->prepare("UPDATE listings SET status = 'sold' WHERE id = ?");
    $upd->execute([$id]);

    // Update tepat 1 transaksi yang sudah dikunci di atas, bukan semua baris
    // pending milik listing (mencegah efek samping kalau ada data ganda).
    $trxUpd = $pdo->prepare("UPDATE transactions SET status = 'completed', completed_at = NOW() WHERE id = ? AND status = 'pending'");
    $trxUpd->execute([(int)$trx['id']]);
    if ($trxUpd->rowCount() !== 1) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Pesanan sudah berubah status. Muat ulang halaman lalu coba lagi.';
        header('Location: listing.php?id=' . $id);
        exit;
    }

    $pdo->commit();
    $_SESSION['flash_success'] = 'Pembayaran terverifikasi! Data login akun otomatis dibuka untuk pembeli.';
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['flash_error'] = 'Gagal konfirmasi, coba lagi.';
}

header('Location: listing.php?id=' . $id);
exit;
