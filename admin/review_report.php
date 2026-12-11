<?php
require '../config/database.php';
require '../includes/functions.php';

requireAdmin('../');
ensureReportsTable($pdo);
ensureModerationColumns($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    header('Location: reports.php');
    exit;
}

$id = (int)($_POST['id'] ?? 0);
$decision = $_POST['decision'] ?? '';
$adminNote = trim($_POST['admin_note'] ?? '');

if (!in_array($decision, ['valid', 'invalid'], true)) {
    $_SESSION['flash_error'] = 'Keputusan tidak valid.';
    header('Location: reports.php');
    exit;
}
if (mb_strlen($adminNote) > 255) {
    $_SESSION['flash_error'] = 'Catatan admin maksimal 255 karakter.';
    header('Location: reports.php?status=pending');
    exit;
}

$stmt = $pdo->prepare("SELECT reports.*, listings.title AS listing_title, listings.status AS listing_status, listings.seller_id AS listing_seller
                        FROM reports JOIN listings ON listings.id = reports.listing_id
                        WHERE reports.id = ?");
$stmt->execute([$id]);
$rep = $stmt->fetch();

if (!$rep) {
    $_SESSION['flash_error'] = 'Laporan tidak ditemukan (mungkin listing sudah dihapus permanen).';
    header('Location: reports.php');
    exit;
}
if ($rep['status'] !== 'pending') {
    $_SESSION['flash_error'] = 'Laporan ini sudah ditinjau sebelumnya.';
    header('Location: reports.php?status=' . $rep['status']);
    exit;
}

$note = ($adminNote !== '' ? $adminNote : null);

if ($decision === 'invalid') {
    $upd = $pdo->prepare("UPDATE reports SET status = 'invalid', admin_note = ?, reviewed_at = NOW(), reviewed_by = ? WHERE id = ?");
    $upd->execute([$note, (int)$_SESSION['user_id'], $id]);
    $_SESSION['flash_success'] = 'Laporan ditolak (tidak valid). Pelapor bisa melihat statusnya di Laporan Saya.';
    header('Location: reports.php?status=pending');
    exit;
}

// decision === 'valid': tandai laporan valid + soft-delete listing + batalkan pesanan pending.
$pdo->beginTransaction();
try {
    $updRep = $pdo->prepare("UPDATE reports SET status = 'valid', admin_note = ?, reviewed_at = NOW(), reviewed_by = ? WHERE id = ?");
    $updRep->execute([$note, (int)$_SESSION['user_id'], $id]);

    $reason = 'Laporan terbukti: ' . $rep['category'] . ($note ? ' — ' . $note : '');
    $updList = $pdo->prepare("UPDATE listings SET status = 'removed', removed_reason = ?, removed_at = NOW() WHERE id = ?");
    $updList->execute([$reason, (int)$rep['listing_id']]);

    $cancel = $pdo->prepare("UPDATE transactions SET status = 'cancelled' WHERE listing_id = ? AND status = 'pending'");
    $cancel->execute([(int)$rep['listing_id']]);

    // Strike ikut transaksi yang sama agar status laporan & sanksi konsisten.
    $strikes = addStrike($pdo, (int)$rep['listing_seller'], $reason);
    $pdo->commit();
    logModeration($pdo, (int)$_SESSION['user_id'], (int)$rep['listing_seller'], 'report_valid', $reason, 'report', $id);
    $suspendedNow = false;
    if ($strikes >= 0) {
        $cs = $pdo->prepare("SELECT suspended FROM users WHERE id = ?");
        $cs->execute([(int)$rep['listing_seller']]);
        $suspendedNow = (int)($cs->fetch()['suspended'] ?? 0) === 1;
    }
    if ($suspendedNow) {
        notifySuspensionEvent($pdo, (int)$rep['listing_seller'], false, 'Mencapai batas strike dari laporan yang terbukti');
    }
    if ($strikes < 0) {
        $extra = ' Catatan: strike gagal ditambahkan, periksa manual.';
    } elseif ($strikes >= STRIKES_TO_SUSPEND) {
        $extra = ' Penjual kena strike ke-' . $strikes . ' dan OTOMATIS DISUSPEND.';
    } else {
        $extra = ' Penjual kena strike ke-' . $strikes . ' dari ' . STRIKES_TO_SUSPEND . '.';
    }
    $_SESSION['flash_success'] = 'Laporan dinyatakan VALID. Listing "' . $rep['listing_title'] . '" dihapus & penjual menerima notifikasi alasan.' . $extra;
} catch (Exception $e) {
    $pdo->rollBack();
    $_SESSION['flash_error'] = 'Gagal memproses laporan, coba lagi.';
}
header('Location: reports.php?status=pending');
exit;
