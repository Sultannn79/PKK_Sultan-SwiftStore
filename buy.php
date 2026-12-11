<?php
require 'config/database.php';
require 'includes/functions.php';

requireLogin('');
ensureTrustColumns($pdo);
requireEmailForTransaction($pdo, (int)$_SESSION['user_id']);

// Bersihkan pesanan yang sudah lewat 12 jam dulu, biar jatah yang hangus bebas lagi.
releaseExpiredOrders($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    header('Location: index.php');
    exit;
}

$id = (int)($_POST['id'] ?? 0);

try {
    $pdo->beginTransaction();

    // Kunci baris listing agar 2 pembeli tidak bisa pesan bareng.
    $stmt = $pdo->prepare("SELECT * FROM listings WHERE id = ? FOR UPDATE");
    $stmt->execute([$id]);
    $listing = $stmt->fetch();

    if (!$listing || $listing['status'] !== 'active') {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Listing ini tidak tersedia untuk dibeli (sudah dipesan/terjual).';
        header('Location: index.php');
        exit;
    }
    if ((int)$listing['seller_id'] === (int)$_SESSION['user_id']) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Kamu tidak bisa membeli listingmu sendiri.';
        header('Location: listing.php?id=' . $id);
        exit;
    }

    // Penjual yang disuspend tidak boleh menerima pesanan baru.
    $sellerStmt = $pdo->prepare("SELECT suspended FROM users WHERE id = ? LIMIT 1");
    $sellerStmt->execute([(int)$listing['seller_id']]);
    $sellerRow = $sellerStmt->fetch();
    if ($sellerRow && (int)$sellerRow['suspended'] === 1) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Listing tidak tersedia karena penjual sedang disuspend.';
        header('Location: index.php');
        exit;
    }

    // Kunci baris pembeli agar 2 request bersamaan dari akun yang sama
    // tidak lolos aturan "maks 1 pesanan Menunggu".
    $lockBuyer = $pdo->prepare("SELECT id FROM users WHERE id = ? FOR UPDATE");
    $lockBuyer->execute([(int)$_SESSION['user_id']]);

    // Aturan maks 1: 1 pembeli hanya boleh punya 1 pesanan Menunggu aktif.
    $cnt = $pdo->prepare("SELECT id, listing_id FROM transactions WHERE buyer_id = ? AND status = 'pending' LIMIT 1 FOR UPDATE");
    $cnt->execute([(int)$_SESSION['user_id']]);
    $existing = $cnt->fetch();
    if ($existing) {
        $pdo->rollBack();
        if ((int)$existing['listing_id'] === $id) {
            $_SESSION['flash_error'] = 'Kamu sudah memesan listing ini. Cek Pesanan Saya untuk membatalkan atau hubungi penjual.';
        } else {
            $_SESSION['flash_error'] = 'Kamu masih punya 1 pesanan Menunggu aktif. Selesaikan / batalkan dulu di Pesanan Saya sebelum booking akun lain.';
        }
        header('Location: my_orders.php');
        exit;
    }

    // Catat pesanan sebagai "pending" (Menunggu penjual oke) + kedaluwarsa 12 jam.
    $expiresAt = date('Y-m-d H:i:s', time() + BOOKING_EXPIRE_HOURS * 3600);
    $ins = $pdo->prepare("INSERT INTO transactions (listing_id, buyer_id, seller_id, price, status, expires_at) VALUES (?, ?, ?, ?, 'pending', ?)");
    $ins->execute([$id, $_SESSION['user_id'], $listing['seller_id'], $listing['price'], $expiresAt]);

    $upd = $pdo->prepare("UPDATE listings SET status = 'pending' WHERE id = ?");
    $upd->execute([$id]);

    $pdo->commit();
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['flash_error'] = 'Gagal memesan, coba lagi.';
    header('Location: listing.php?id=' . $id);
    exit;
}

header('Location: listing.php?id=' . $id . '&ordered=1');
exit;
