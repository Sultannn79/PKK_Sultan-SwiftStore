<?php
// Pembeli memberi rating 1-5 + komentar untuk 1 transaksi SELESAI (1x per transaksi).
require 'config/database.php';
require 'includes/functions.php';

requireLogin('');
ensureTrustTables($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    header('Location: my_orders.php');
    exit;
}

$trxId = (int)($_POST['transaction_id'] ?? 0);
$rating = (int)($_POST['rating'] ?? 0);
$comment = trim($_POST['comment'] ?? '');
$me = (int)$_SESSION['user_id'];

if ($rating < 1 || $rating > 5) {
    $_SESSION['flash_error'] = 'Rating harus 1–5 bintang.';
    header('Location: my_orders.php');
    exit;
}
if (mb_strlen($comment) > 300) {
    $_SESSION['flash_error'] = 'Komentar maksimal 300 karakter.';
    header('Location: my_orders.php');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM transactions WHERE id = ? AND buyer_id = ? AND status = 'completed' LIMIT 1");
$stmt->execute([$trxId, $me]);
$trx = $stmt->fetch();

if (!$trx) {
    $_SESSION['flash_error'] = 'Hanya pembeli transaksi selesai yang bisa memberi ulasan.';
    header('Location: my_orders.php');
    exit;
}

try {
    $check = $pdo->prepare("SELECT id FROM reviews WHERE transaction_id = ? LIMIT 1");
    $check->execute([$trxId]);
    if ($check->fetch()) {
        $_SESSION['flash_error'] = 'Kamu sudah memberi ulasan untuk transaksi ini.';
    } else {
        $ins = $pdo->prepare("INSERT INTO reviews (transaction_id, listing_id, seller_id, buyer_id, rating, comment) VALUES (?, ?, ?, ?, ?, ?)");
        $ins->execute([$trxId, (int)$trx['listing_id'], (int)$trx['seller_id'], $me, $rating, ($comment !== '' ? $comment : null)]);
        $_SESSION['flash_success'] = 'Terima kasih! Ulasanmu membantu pembeli lain menilai penjual ini.';
    }
} catch (PDOException $e) {
    $_SESSION['flash_error'] = 'Gagal menyimpan ulasan, coba lagi.';
}
header('Location: my_orders.php');
exit;
