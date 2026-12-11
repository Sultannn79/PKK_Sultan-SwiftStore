<?php
/**
 * Penyaji file privat (bukti sengketa/refund/banding).
 * Tidak menggantikan file bukti pembayaran lama; hanya file baru yang disimpan
 * di storage/ dan tidak bisa diakses langsung dari browser.
 */
require 'config/database.php';
require 'includes/functions.php';

requireLogin('');

$type = $_GET['type'] ?? '';
$file = $_GET['file'] ?? '';
$allowed = ['disputes' => 'dispute', 'refunds' => 'refund', 'appeals' => 'appeal', 'payments' => 'payment'];
if (!isset($allowed[$type])) {
    http_response_code(404);
    exit('File tidak ditemukan.');
}

if ($type === 'payments') {
    $base = realpath(__DIR__ . '/assets/uploads/payments');
    $path = realpath(__DIR__ . '/assets/uploads/payments/' . basename($file));
    if (!$base || !$path || strpos($path, $base) !== 0 || !is_file($path)) {
        http_response_code(404);
        exit('File tidak ditemukan.');
    }
} else {
    $path = secureUploadPath($type, $file);
}
if (!$path) {
    http_response_code(404);
    exit('File tidak ditemukan.');
}

$me = (int)$_SESSION['user_id'];
$isAdmin = isAdmin();
$allowedAccess = false;

try {
    ensureTrustTables($pdo);
    if ($type === 'disputes') {
        // File bukti sengketa: hanya pembeli, penjual, atau admin.
        $stmt = $pdo->prepare("SELECT d.buyer_id, d.seller_id
                               FROM disputes d
                               WHERE d.proof = ? LIMIT 1");
        $stmt->execute([basename($file)]);
        $row = $stmt->fetch();
        if ($row && ($isAdmin || $me === (int)$row['buyer_id'] || $me === (int)$row['seller_id'])) {
            $allowedAccess = true;
        }
        // Bukti dari pesan sengketa.
        if (!$allowedAccess) {
            $stmt = $pdo->prepare("SELECT d.buyer_id, d.seller_id
                                   FROM dispute_messages m
                                   JOIN disputes d ON d.id = m.dispute_id
                                   WHERE m.proof = ? AND (m.is_internal = 0 OR ? = 1) LIMIT 1");
            $stmt->execute([basename($file), $isAdmin ? 1 : 0]);
            $row = $stmt->fetch();
            if ($row && ($isAdmin || $me === (int)$row['buyer_id'] || $me === (int)$row['seller_id'])) {
                $allowedAccess = true;
            }
        }
    } elseif ($type === 'payments') {
        $stmt = $pdo->prepare("SELECT buyer_id, seller_id FROM transactions WHERE payment_proof = ? LIMIT 1");
        $stmt->execute([basename($file)]);
        $row = $stmt->fetch();
        if ($row && ($isAdmin || $me === (int)$row['buyer_id'] || $me === (int)$row['seller_id'])) {
            $allowedAccess = true;
        }
        // Bukti sengketa lama yang masih tersimpan di folder payments.
        if (!$allowedAccess) {
            $stmt = $pdo->prepare("SELECT buyer_id, seller_id FROM disputes WHERE proof = ? LIMIT 1");
            $stmt->execute([basename($file)]);
            $row = $stmt->fetch();
            if ($row && ($isAdmin || $me === (int)$row['buyer_id'] || $me === (int)$row['seller_id'])) {
                $allowedAccess = true;
            }
        }
    } elseif ($type === 'refunds') {
        $stmt = $pdo->prepare("SELECT r.buyer_id, r.seller_id
                               FROM refunds r
                               WHERE r.proof = ? LIMIT 1");
        $stmt->execute([basename($file)]);
        $row = $stmt->fetch();
        if ($row && ($isAdmin || $me === (int)$row['buyer_id'] || $me === (int)$row['seller_id'])) {
            $allowedAccess = true;
        }
    } elseif ($type === 'appeals') {
        // Bukti banding hanya untuk admin. Pemilik melihat status, bukan file mentah.
        $allowedAccess = $isAdmin;
    }
} catch (Exception $e) {
    $allowedAccess = false;
}

if (!$allowedAccess) {
    http_response_code(403);
    exit('Kamu tidak berhak mengakses file ini.');
}

$mime = secureUploadMime($path);
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="' . basename($path) . '"');
readfile($path);
exit;
