<?php
// Buka sengketa atas 1 transaksi SELESAI (maks 3x24 jam setelah selesai).
// Pembeli maupun penjual boleh membuka sengketa. Status awal: menunggu tanggapan.
require 'config/database.php';
require 'includes/functions.php';

requireLogin('');
ensureTrustTables($pdo);
ensurePaymentColumns($pdo);
ensureTrustColumns($pdo);

$returnTo = ($_POST['return_to'] ?? '') === 'my_sales' ? 'my_sales.php' : 'my_orders.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    header('Location: ' . $returnTo);
    exit;
}

$trxId = (int)($_POST['transaction_id'] ?? 0);
$category = trim($_POST['category'] ?? '');
$detail = trim($_POST['detail'] ?? '');
$me = (int)$_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT transactions.*, listings.title AS listing_title
                        FROM transactions JOIN listings ON listings.id = transactions.listing_id
                        WHERE transactions.id = ?");
$stmt->execute([$trxId]);
$trx = $stmt->fetch();

if (!$trx || $trx['status'] !== 'completed') {
    $_SESSION['flash_error'] = 'Sengketa hanya bisa dibuka untuk transaksi yang sudah selesai.';
    header('Location: ' . $returnTo);
    exit;
}
if ((int)$trx['buyer_id'] !== $me && (int)$trx['seller_id'] !== $me && !isAdmin()) {
    $_SESSION['flash_error'] = 'Kamu tidak terlibat dalam transaksi ini.';
    header('Location: ' . $returnTo);
    exit;
}
$role = ((int)$trx['buyer_id'] === $me) ? 'buyer' : 'seller';
$allowedCategories = $role === 'seller' ? SELLER_DISPUTE_CATEGORIES : DISPUTE_CATEGORIES;
if (!in_array($category, $allowedCategories, true)) {
    $_SESSION['flash_error'] = 'Pilih kategori sengketa yang valid.';
    header('Location: ' . $returnTo);
    exit;
}
if (mb_strlen($detail) > 1000) {
    $_SESSION['flash_error'] = 'Keterangan maksimal 1000 karakter.';
    header('Location: ' . $returnTo);
    exit;
}

// Batas waktu: 3x24 jam sejak selesai (fallback ke created_at utk transaksi lama).
$base = $trx['completed_at'] ?? $trx['created_at'];
if ($base && (time() - strtotime($base) > DISPUTE_WINDOW_HOURS * 3600)) {
    $_SESSION['flash_error'] = 'Masa komplain sudah lewat (maks ' . (DISPUTE_WINDOW_HOURS / 24) . 'x24 jam setelah selesai). Hubungi admin manual bila perlu.';
    header('Location: ' . $returnTo);
    exit;
}

$exists = $pdo->prepare("SELECT id FROM disputes WHERE transaction_id = ? LIMIT 1");
$exists->execute([$trxId]);
if ($exists->fetch()) {
    $_SESSION['flash_error'] = 'Transaksi ini sudah disengketakan. Buka detail sengketanya.';
    header('Location: ' . $returnTo);
    exit;
}

// Bukti sengketa (opsional): screenshot gagal login / bukti transfer bermasalah.
$proofFn = null;
if (isset($_FILES['proof']) && ($_FILES['proof']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    [$proofFn, $err] = saveSecureUpload($_FILES['proof'], 'disputes', 'dispute');
    if ($err) {
        $_SESSION['flash_error'] = $err;
        header('Location: ' . $returnTo);
        exit;
    }
}

$ownTx = !$pdo->inTransaction();
try {
    if ($ownTx) $pdo->beginTransaction();
    $ins = $pdo->prepare("INSERT INTO disputes
        (transaction_id, listing_id, buyer_id, seller_id, opened_by, category, detail, proof, status, response_deadline)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'awaiting_response', DATE_ADD(NOW(), INTERVAL " . DISPUTE_RESPONSE_HOURS . " HOUR))");
    $ins->execute([$trxId, (int)$trx['listing_id'], (int)$trx['buyer_id'], (int)$trx['seller_id'], $me, $category, ($detail !== '' ? $detail : null), $proofFn]);
    $disputeId = (int)$pdo->lastInsertId();

    $msg = $pdo->prepare("INSERT INTO dispute_messages (dispute_id, user_id, role, body, proof) VALUES (?, ?, ?, ?, ?)");
    $msg->execute([$disputeId, $me, $role, ($detail !== '' ? $detail : 'Sengketa dibuka tanpa keterangan tambahan.'), $proofFn]);

    if ($ownTx) $pdo->commit();
} catch (Exception $e) {
    if ($ownTx && $pdo->inTransaction()) $pdo->rollBack();
    if ($proofFn) {
        $p = secureUploadPath('disputes', $proofFn);
        if ($p) @unlink($p);
    }
    $_SESSION['flash_error'] = 'Gagal membuka sengketa, coba lagi.';
    header('Location: ' . $returnTo);
    exit;
}

notifyDisputeEvent($pdo, $disputeId, 'opened', ['message' => 'Sengketa baru dibuka oleh ' . $role . '.']);
$_SESSION['flash_success'] = 'Sengketa dibuka! Pihak lain punya waktu ' . DISPUTE_RESPONSE_HOURS . ' jam untuk menanggapi.';
header('Location: dispute_detail.php?id=' . $disputeId);
exit;
