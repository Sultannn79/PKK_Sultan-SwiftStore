<?php
require '../config/database.php';
require '../includes/functions.php';

$base = '../';
requireAdmin($base);
ensureTrustColumns($pdo);
ensureTrustTables($pdo);

$pageTitle = 'Notifikasi & Outbox - SwiftStore';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    if (($_POST['action'] ?? '') === 'process') {
        $stats = processNotificationOutbox($pdo, 25);
        $message = 'Diproses: ' . $stats['sent'] . ' terkirim, ' . $stats['failed'] . ' gagal, ' . $stats['skipped'] . ' dilewati (mode log/nonaktif).';
    } elseif (($_POST['action'] ?? '') === 'retry_failed') {
        $pdo->exec("UPDATE notification_outbox SET status='pending', last_error=NULL WHERE status='failed'");
        $message = 'Semua outbox gagal dikembalikan ke antrean.';
    }
}

$stats = $pdo->query("SELECT channel, status, COUNT(*) c FROM notification_outbox GROUP BY channel, status")->fetchAll();
$rows = $pdo->query("SELECT * FROM notification_outbox ORDER BY id DESC LIMIT 100")->fetchAll();
$cfg = notificationsConfig();

require '../includes/header.php';
?>

<p class="section-sub">Email/WhatsApp dikirim lewat outbox. Notifikasi in-app tetap berjalan walau email/WA nonaktif.</p>

<div class="tabbar">
  <a href="index.php">Ringkasan</a>
  <a href="listings.php">Semua Listing</a>
  <a href="users.php">Semua User</a>
  <a href="reports.php">Laporan</a>
  <a href="disputes.php">Sengketa</a>
  <a href="appeals.php">Banding</a>
  <a class="active" href="notifications.php">Outbox</a>
</div>

<?php if ($message): ?><div class="flash flash-ok"><?= e($message) ?></div><?php endif; ?>

<div class="stat-row">
  <?php foreach ($stats as $s): ?>
    <div class="stat-card"><b><?= (int)$s['c'] ?></b><span><?= e($s['channel']) ?> · <?= e($s['status']) ?></span></div>
  <?php endforeach; ?>
  <div class="stat-card"><b><?= !empty($cfg['email']['enabled']) ? 'Aktif' : 'Log' ?></b><span>Email</span></div>
  <div class="stat-card"><b><?= !empty($cfg['whatsapp']['enabled']) ? 'Aktif' : 'Log' ?></b><span>WhatsApp</span></div>
</div>

<div class="form-card">
  <h3>Proses Outbox</h3>
  <p class="section-sub">Worker CLI: <code>php bin/process_notifications.php</code>. Tombol di bawah memproses 25 item teratas.</p>
  <form method="post" class="inline-form">
    <?= csrfField() ?>
    <button class="btn btn-primary" type="submit" name="action" value="process">Proses Sekarang</button>
    <button class="btn btn-ghost" type="submit" name="action" value="retry_failed">Retry Semua Gagal</button>
  </form>
</div>

<?php if (empty($rows)): ?>
  <div class="empty-state"><h3>Outbox kosong</h3><p>Belum ada email/WA yang diantrekan.</p></div>
<?php else: ?>
  <div class="table-wrap">
  <table>
    <thead><tr><th>ID</th><th>Channel</th><th>Penerima</th><th>Template</th><th>Status</th><th>Percobaan</th><th>Error</th><th>Dibuat</th></tr></thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= (int)$r['id'] ?></td>
          <td><?= e($r['channel']) ?></td>
          <td><?= e($r['recipient']) ?></td>
          <td><?= e($r['template'] ?: '—') ?></td>
          <td><span class="status-chip <?= $r['status']==='sent'?'status-active':($r['status']==='failed'?'status-removed':'status-pending') ?>"><?= e($r['status']) ?></span></td>
          <td><?= (int)$r['attempts'] ?></td>
          <td style="max-width:260px;font-size:12px;color:var(--muted);"><?= e(mb_substr((string)$r['last_error'], 0, 200)) ?></td>
          <td><?= e(date('d M Y H:i', strtotime($r['created_at']))) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>

<?php require '../includes/footer.php'; ?>
