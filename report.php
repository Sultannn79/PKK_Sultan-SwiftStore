<?php
require 'config/database.php';
require 'includes/functions.php';

requireLogin('');
ensureReportsTable($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    header('Location: index.php');
    exit;
}

$id = (int)($_POST['listing_id'] ?? $_POST['id'] ?? 0);
$category = trim($_POST['category'] ?? '');
$detail = trim($_POST['detail'] ?? '');

$stmt = $pdo->prepare("SELECT * FROM listings WHERE id = ?");
$stmt->execute([$id]);
$listing = $stmt->fetch();

if (!$listing) {
    $_SESSION['flash_error'] = 'Listing tidak ditemukan.';
    header('Location: index.php');
    exit;
}
if ((int)$listing['seller_id'] === (int)$_SESSION['user_id']) {
    $_SESSION['flash_error'] = 'Kamu tidak bisa melaporkan listing milikmu sendiri.';
    header('Location: listing.php?id=' . $id);
    exit;
}
if (isAdmin()) {
    $_SESSION['flash_error'] = 'Admin tidak perlu melapor — langsung moderasi dari panel admin.';
    header('Location: listing.php?id=' . $id);
    exit;
}
if (($listing['status'] ?? '') === 'removed') {
    $_SESSION['flash_error'] = 'Listing ini sudah dihapus admin.';
    header('Location: index.php');
    exit;
}
if (!in_array($category, REPORT_CATEGORIES, true)) {
    $_SESSION['flash_error'] = 'Pilih kategori alasan laporan yang valid.';
    header('Location: listing.php?id=' . $id);
    exit;
}
if (mb_strlen($detail) > 500) {
    $_SESSION['flash_error'] = 'Keterangan tambahan maksimal 500 karakter.';
    header('Location: listing.php?id=' . $id);
    exit;
}
if (hasPendingReport($pdo, $id, (int)$_SESSION['user_id'])) {
    $_SESSION['flash_error'] = 'Laporanmu untuk listing ini sudah masuk dan menunggu review admin.';
    header('Location: listing.php?id=' . $id);
    exit;
}

$ins = $pdo->prepare("INSERT INTO reports (listing_id, reporter_id, seller_id, category, detail) VALUES (?, ?, ?, ?, ?)");
$ins->execute([$id, (int)$_SESSION['user_id'], (int)$listing['seller_id'], $category, ($detail !== '' ? $detail : null)]);

$_SESSION['flash_success'] = 'Laporan terkirim. Admin akan meninjau postingan ini — terima kasih atas kepedulianmu.';
header('Location: listing.php?id=' . $id);
exit;
