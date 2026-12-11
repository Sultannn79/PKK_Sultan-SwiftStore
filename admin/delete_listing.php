<?php
require '../config/database.php';
require '../includes/functions.php';

requireAdmin('../');
ensureModerationColumns($pdo);
ensureAdminHiddenColumn($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    header('Location: listings.php');
    exit;
}

$id = (int)($_POST['id'] ?? 0);
$action = $_POST['action'] ?? 'remove';

// Massal: sembunyikan semua history yang berstatus Dihapus Admin.
// (Ditangani duluan karena tidak butuh id listing tunggal.)
if ($action === 'hide_all_history') {
    $upd = $pdo->prepare("UPDATE listings SET admin_hidden = 1 WHERE status = 'removed' AND admin_hidden = 0");
    $upd->execute();
    $n = $upd->rowCount();
    $_SESSION['flash_success'] = $n > 0
        ? $n . ' history disembunyikan dari Kelola Listing. Penjual tetap melihatnya masing-masing.'
        : 'Tidak ada history baru untuk disembunyikan.';
    header('Location: listings.php?status=removed');
    exit;
}

// Hanya aksi yang dikenal yang boleh lanjut (mencegah fallback tak sengaja).
if (!in_array($action, ['remove', 'restore', 'hide_history', 'unhide'], true)) {
    header('Location: listings.php');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM listings WHERE id = ?");
$stmt->execute([$id]);
$listing = $stmt->fetch();

if (!$listing) {
    header('Location: listings.php');
    exit;
}

// Pulihkan listing yang sebelumnya dihapus admin (otomatis tampil lagi di Kelola Listing).
if ($action === 'restore') {
    $restoreReason = trim($_POST['reason'] ?? '');
    if (mb_strlen($restoreReason) < 5 || mb_strlen($restoreReason) > 300) {
        $_SESSION['flash_error'] = 'Tulis alasan pemulihan (5–300 karakter).';
        header('Location: listings.php?status=removed');
        exit;
    }
    // Jangan asal set aktif: listing yang sudah terjual/dipesan harus kembali
    // ke status yang benar agar tidak bisa dibeli dua kali.
    $stats = listingTransactionStats($pdo, $id);
    if ($stats['completed'] > 0) {
        $target = 'sold';
    } elseif ($stats['pending'] > 0) {
        $target = 'pending';
    } else {
        $target = 'active';
    }

    $upd = $pdo->prepare("UPDATE listings SET status = ?, removed_reason = NULL, removed_at = NULL, admin_hidden = 0 WHERE id = ?");
    $upd->execute([$target, $id]);
    logModeration($pdo, (int)$_SESSION['user_id'], (int)$listing['seller_id'], 'listing_restore', $restoreReason, 'listing', $id, ['from' => $listing['status'], 'to' => $target]);
    $_SESSION['flash_success'] = 'Listing "' . $listing['title'] . '" dipulihkan menjadi ' . statusLabel($target) . '. Alasan dicatat di audit log.';
    header('Location: listings.php?status=removed');
    exit;
}

// Hapus history versi admin: sembunyikan dari Kelola Listing saja.
// Data tetap utuh — penjual masih melihatnya di Listing Saya.
if ($action === 'hide_history') {
    if ($listing['status'] !== 'removed') {
        $_SESSION['flash_error'] = 'Hanya listing berstatus Dihapus Admin yang bisa dihapus history-nya.';
        header('Location: listings.php');
        exit;
    }
    $upd = $pdo->prepare("UPDATE listings SET admin_hidden = 1 WHERE id = ?");
    $upd->execute([$id]);
    $_SESSION['flash_success'] = 'History "' . $listing['title'] . '" disembunyikan dari Kelola Listing. Penjual tetap melihatnya. Bisa ditampilkan lagi lewat filter History Tersembunyi.';
    header('Location: listings.php?status=removed');
    exit;
}

// Tampilkan lagi history yang sebelumnya disembunyikan.
if ($action === 'unhide') {
    $upd = $pdo->prepare("UPDATE listings SET admin_hidden = 0 WHERE id = ?");
    $upd->execute([$id]);
    $_SESSION['flash_success'] = 'History "' . $listing['title'] . '" ditampilkan lagi di Kelola Listing.';
    header('Location: listings.php?status=hidden');
    exit;
}

// Soft-delete: tandai Dihapus + simpan alasan, JANGAN hapus baris/foto
// agar user mendapat notifikasi persisten di Listing Saya.
$reason = trim($_POST['reason'] ?? '');
if (mb_strlen($reason) < 5 || mb_strlen($reason) > 300) {
    $_SESSION['flash_error'] = 'Tulis alasan penghapusan (5–300 karakter) agar user tahu pelanggarannya.';
    header('Location: listings.php');
    exit;
}

$upd = $pdo->prepare("UPDATE listings SET status = 'removed', removed_reason = ?, removed_at = NOW() WHERE id = ?");
$upd->execute([$reason, $id]);

// Batalkan pesanan Menunggu yang menempel di listing ini (dana/chat kembali bebas).
try {
    $cancel = $pdo->prepare("UPDATE transactions SET status = 'cancelled' WHERE listing_id = ? AND status = 'pending'");
    $cancel->execute([$id]);
} catch (PDOException $e) {
    // Abaikan: listing sudah ditandai removed.
}

$_SESSION['flash_success'] = 'Listing "' . $listing['title'] . '" ditandai Dihapus. User akan melihat alasannya di Listing Saya.';

header('Location: listings.php?status=removed');
exit;
