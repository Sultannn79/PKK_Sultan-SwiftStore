<?php
// Batalkan pesanan pending: pending -> active lagi.
// Boleh ditekan oleh penjual (pemilik) atau pembeli yang memesan.
require 'config/database.php';
require 'includes/functions.php';

requireLogin('');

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
        $_SESSION['flash_error'] = 'Listing ini tidak sedang dipesan.';
        header('Location: my_listings.php');
        exit;
    }

    $pend = $pdo->prepare("SELECT * FROM transactions WHERE listing_id = ? AND status = 'pending' ORDER BY created_at DESC LIMIT 1");
    $pend->execute([$id]);
    $trx = $pend->fetch();

    $isSeller = ((int)$listing['seller_id'] === (int)$_SESSION['user_id']) || isAdmin();
    $isBuyer = $trx && ((int)$trx['buyer_id'] === (int)$_SESSION['user_id']);

    if (!$isSeller && !$isBuyer) {
        $pdo->rollBack();
        header('Location: listing.php?id=' . $id);
        exit;
    }

    $upd = $pdo->prepare("UPDATE listings SET status = 'active' WHERE id = ?");
    $upd->execute([$id]);

    $updTrx = $pdo->prepare("UPDATE transactions SET status = 'cancelled' WHERE listing_id = ? AND status = 'pending'");
    $updTrx->execute([$id]);

    $pdo->commit();
    $_SESSION['flash_success'] = 'Pesanan dibatalkan. Listing aktif lagi dan bisa dibeli orang lain.';
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['flash_error'] = 'Gagal membatalkan, coba lagi.';
}

header('Location: listing.php?id=' . $id);
exit;
