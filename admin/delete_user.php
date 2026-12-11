<?php
require '../config/database.php';
require '../includes/functions.php';

requireAdmin('../');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    header('Location: users.php');
    exit;
}

$id = (int)($_POST['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch();

if ($user && $user['role'] !== 'admin') {
    // Jangan hapus user yang punya riwayat transaksi: transaksi, ulasan,
    // dan sengketa akan ikut terhapus lewat FK cascade. Cukup suspend.
    try {
        $cnt = $pdo->prepare("SELECT COUNT(*) c FROM transactions WHERE buyer_id = ? OR seller_id = ?");
        $cnt->execute([$id, $id]);
        $trxCount = (int)($cnt->fetch()['c'] ?? 0);
    } catch (Exception $e) {
        $trxCount = 0;
    }

    if ($trxCount > 0) {
        $_SESSION['flash_error'] = 'User ini punya ' . $trxCount . ' riwayat transaksi, jadi tidak bisa dihapus permanen. Gunakan tombol Suspend agar data pembeli/penjual tetap utuh.';
        header('Location: users.php');
        exit;
    }

    // Kumpulkan nama file sebelum baris DB dihapus.
    $files = [];
    if (!empty($user['avatar'])) {
        $files[] = $user['avatar'];
    }
    $lids = $pdo->prepare("SELECT id, photo FROM listings WHERE seller_id = ?");
    $lids->execute([$id]);
    foreach ($lids->fetchAll() as $lr) {
        foreach (listingPhotos($pdo, (int)$lr['id']) as $p) {
            $files[] = $p['photo'];
        }
        if (!empty($lr['photo'])) {
            $files[] = $lr['photo'];
        }
    }

    try {
        $del = $pdo->prepare("DELETE FROM users WHERE id = ? AND role <> 'admin'");
        $del->execute([$id]);
    } catch (Exception $e) {
        $_SESSION['flash_error'] = 'Gagal menghapus user, coba lagi.';
        header('Location: users.php');
        exit;
    }

    foreach (array_unique($files) as $f) {
        deletePhotoFile($f);
    }
    $_SESSION['flash_success'] = 'User dan seluruh listingnya telah dihapus (tanpa riwayat transaksi).';
}

header('Location: users.php');
exit;
