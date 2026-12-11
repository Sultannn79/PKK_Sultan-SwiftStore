<?php
/**
 * Worker outbox email/WhatsApp.
 * Jalankan lewat CLI:
 *   php bin/process_notifications.php
 * Bisa juga dijadwalkan Task Scheduler / cron tiap 1-5 menit.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/functions.php';

ensureTrustColumns($pdo);
ensureTrustTables($pdo);

$stats = processNotificationOutbox($pdo, 50);
echo json_encode($stats, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
