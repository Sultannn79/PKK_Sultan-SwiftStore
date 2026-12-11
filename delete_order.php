<?php
// Hapus histori pesanan (struk masing-masing sisi).
// - scope=buyer : yang menghapus pembeli (cek buyer_id milik sendiri)
// - scope=seller: yang menghapus penjual (cek seller_id milik sendiri)
// Hanya untuk status Selesai / Dibatalkan. Yang Menunggu harus pakai Batalkan dulu
// agar kunci listing balik Tersedia dengan benar.
// Kalau dua sisi sudah hapus, baris dibuang permanen.
require 'config/database.php';
require 'includes/functions.php';

requireLogin('');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    header('Location: my_orders.php');
    exit;
}

$scope = $_POST['scope'] ?? 'buyer';
if (!in_array($scope, ['buyer', 'seller'], true)) {
    $scope = 'buyer';
}
$back = $scope === 'seller' ? 'my_sales.php' : 'my_orders.php';
$modeAll = isset($_POST['all']) && $_POST['all'] === 'cancelled';

try {
    if ($modeAll) {
        // Hapus semua riwayat Dibatalkan milik sendiri.
        if ($scope === 'seller') {
            $upd = $pdo->prepare("UPDATE transactions SET seller_deleted = 1 WHERE seller_id = ? AND status = 'cancelled' AND seller_deleted = 0");
            $upd->execute([(int)$_SESSION['user_id']]);
        } else {
            $upd = $pdo->prepare("UPDATE transactions SET buyer_deleted = 1 WHERE buyer_id = ? AND status = 'cancelled' AND buyer_deleted = 0");
            $upd->execute([(int)$_SESSION['user_id']]);
        }
        $n = $upd->rowCount();
        // Buang permanen yang sudah dibuang dua sisi. Hanya transaksi
        // Dibatalkan yang boleh hilang; transaksi Selesai menyimpan ulasan
        // dan sengketa sehingga harus tetap utuh.
        $pdo->exec("DELETE FROM transactions WHERE buyer_deleted = 1 AND seller_deleted = 1 AND status = 'cancelled'");
        $_SESSION['flash_success'] = $n > 0 ? "Berhasil menghapus $n riwayat Dibatalkan." : 'Tidak ada riwayat Dibatalkan yang perlu dihapus.';
        header('Location: ' . $back);
        exit;
    }

    $trxId = (int)($_POST['trx_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT * FROM transactions WHERE id = ?");
    $stmt->execute([$trxId]);
    $trx = $stmt->fetch();

    if (!$trx) {
        $_SESSION['flash_error'] = 'Riwayat tidak ditemukan.';
        header('Location: ' . $back);
        exit;
    }
    if ($trx['status'] === 'pending') {
        $_SESSION['flash_error'] = 'Pesanan masih Menunggu. Pakai tombol Batalkan dulu, jangan hapus langsung.';
        header('Location: ' . $back);
        exit;
    }

    if ($scope === 'seller') {
        if ((int)$trx['seller_id'] !== (int)$_SESSION['user_id'] && !isAdmin()) {
            header('Location: ' . $back);
            exit;
        }
        $upd = $pdo->prepare("UPDATE transactions SET seller_deleted = 1 WHERE id = ?");
        $upd->execute([$trxId]);
    } else {
        if ((int)$trx['buyer_id'] !== (int)$_SESSION['user_id']) {
            header('Location: ' . $back);
            exit;
        }
        $upd = $pdo->prepare("UPDATE transactions SET buyer_deleted = 1 WHERE id = ?");
        $upd->execute([$trxId]);
    }

    // Kalau dua sisi sudah hapus, buang permanen — khusus transaksi Dibatalkan.
    $pdo->prepare("DELETE FROM transactions WHERE id = ? AND buyer_deleted = 1 AND seller_deleted = 1 AND status = 'cancelled'")->execute([$trxId]);

    $_SESSION['flash_success'] = 'Riwayat dihapus.';
} catch (Exception $e) {
    $_SESSION['flash_error'] = 'Gagal menghapus riwayat, coba lagi.';
}

header('Location: ' . $back);
exit;
