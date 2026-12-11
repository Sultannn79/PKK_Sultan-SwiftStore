<?php
require '../config/database.php';
require '../includes/functions.php';

requireAdmin('../');
ensureTrustColumns($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    header('Location: users.php');
    exit;
}

$id = (int)($_POST['id'] ?? 0);
$action = $_POST['action'] ?? '';
$reason = trim($_POST['reason'] ?? '');

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'user' LIMIT 1");
$stmt->execute([$id]);
$u = $stmt->fetch();

if (!$u) {
    $_SESSION['flash_error'] = 'User tidak ditemukan.';
    header('Location: users.php');
    exit;
}

if ($action === 'suspend') {
    if (mb_strlen($reason) > 500) $reason = mb_substr($reason, 0, 500);
    $pdo->prepare("UPDATE users SET suspended = 1, suspended_reason = ?, suspended_at = NOW(), suspended_by = ?, unsuspended_at = NULL WHERE id = ?")
        ->execute([$reason !== '' ? $reason : 'Disuspend manual oleh admin', (int)$_SESSION['user_id'], $id]);
    logModeration($pdo, (int)$_SESSION['user_id'], $id, 'suspend', $reason !== '' ? $reason : 'Disuspend manual oleh admin', 'user', $id);
    notifySuspensionEvent($pdo, $id, false, $reason !== '' ? $reason : 'Disuspend manual oleh admin');
    $_SESSION['flash_success'] = 'User "' . $u['username'] . '" disuspend (tidak bisa login/jual).';
} elseif ($action === 'unsuspend') {
    $pdo->prepare("UPDATE users SET suspended = 0, unsuspended_at = NOW() WHERE id = ?")->execute([$id]);
    logModeration($pdo, (int)$_SESSION['user_id'], $id, 'unsuspend', $reason, 'user', $id);
    notifySuspensionEvent($pdo, $id, true);
    $_SESSION['flash_success'] = 'User "' . $u['username'] . '" dipulihkan dari suspend.';
} elseif ($action === 'reset_strikes') {
    $pdo->prepare("UPDATE users SET strikes = 0 WHERE id = ?")->execute([$id]);
    logModeration($pdo, (int)$_SESSION['user_id'], $id, 'reset_strikes', $reason, 'user', $id);
    $_SESSION['flash_success'] = 'Strike user "' . $u['username'] . '" direset ke 0.';
} else {
    $_SESSION['flash_error'] = 'Aksi tidak valid.';
}

header('Location: users.php');
exit;
