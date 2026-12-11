<?php
// Pembeli mengupload bukti pembayaran (foto/screenshot transfer) untuk 1 pesanan pending.
require 'config/database.php';
require 'includes/functions.php';

requireLogin('');
ensurePaymentColumns($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    header('Location: my_orders.php');
    exit;
}

$id = (int)($_POST['id'] ?? $_POST['listing_id'] ?? 0);
$redirect = 'listing.php?id=' . $id;

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT * FROM transactions WHERE listing_id = ? AND buyer_id = ? AND status = 'pending' LIMIT 1 FOR UPDATE");
    $stmt->execute([$id, (int)$_SESSION['user_id']]);
    $trx = $stmt->fetch();

    if (!$trx) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Pesanan tidak ditemukan atau sudah tidak menunggu pembayaran.';
        header('Location: my_orders.php');
        exit;
    }

    [$fn, $err] = savePaymentProof($_FILES['proof'] ?? null);
    if ($err) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = $err;
        header('Location: ' . $redirect);
        exit;
    }

    $oldProof = !empty($trx['payment_proof']) ? $trx['payment_proof'] : null;

    $upd = $pdo->prepare("UPDATE transactions SET payment_proof = ?, proof_at = NOW() WHERE id = ?");
    $upd->execute([$fn, (int)$trx['id']]);

    $pdo->commit();

    // Bukti lama baru dihapus setelah commit berhasil.
    if ($oldProof) {
        deletePaymentProofFile($oldProof);
    }
    $_SESSION['flash_success'] = 'Bukti pembayaran terkirim! Menunggu penjual memverifikasi, lalu data login akun otomatis dibuka untukmu.';
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (!empty($fn)) {
        deletePaymentProofFile($fn);
    }
    $_SESSION['flash_error'] = 'Gagal mengupload bukti, coba lagi.';
    header('Location: ' . $redirect);
    exit;
}

header('Location: ' . $redirect);
exit;
