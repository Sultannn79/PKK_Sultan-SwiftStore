<?php
require 'config/database.php';
require 'includes/functions.php';

$base = '';
requireLogin($base);
ensureTrustColumns($pdo);
ensureTrustTables($pdo);
ensureAppTables($pdo);

$pageTitle = 'Notifikasi - SwiftStore';
$me = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    if (($_POST['action'] ?? '') === 'read_all') {
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")->execute([$me]);
        $_SESSION['flash_success'] = 'Semua notifikasi ditandai sudah dibaca.';
        header('Location: notifications.php');
        exit;
    }
}

$stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100");
$stmt->execute([$me]);
$items = $stmt->fetchAll();

// Tandai sudah dibaca setelah ditampilkan.
if ($items) {
    $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")->execute([$me]);
}

require 'includes/header.php';
?>

<div class="dash-header">
  <div><p class="section-sub">Pemberitahuan sengketa, refund, banding, dan akun.</p></div>
  <div class="listing-actions">
    <?php if ($items): ?>
      <form class="inline-form" method="post">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="read_all">
        <button class="btn btn-ghost btn-sm" type="submit">Tandai Semua Dibaca</button>
      </form>
    <?php endif; ?>
    <a class="btn btn-ghost btn-sm" href="account.php">Pengaturan Akun</a>
  </div>
</div>

<?php if (empty($items)): ?>
  <div class="empty-state"><h3>Belum ada notifikasi</h3><p>Pembaruan sengketa, refund, dan banding akan muncul di sini.</p></div>
<?php else: ?>
  <div class="notif-list">
    <?php foreach ($items as $n): ?>
      <div class="notif-item <?= (int)$n['is_read'] === 0 ? 'unread' : '' ?>">
        <div class="notif-dot"></div>
        <div class="notif-body">
          <div class="notif-title"><?= e($n['title']) ?></div>
          <?php if (!empty($n['body'])): ?><div class="notif-text"><?= nl2br(e($n['body'])) ?></div><?php endif; ?>
          <div class="notif-meta"><?= e(date('d M Y H:i', strtotime($n['created_at']))) ?></div>
        </div>
        <?php if (!empty($n['link'])): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($n['link']) ?>">Buka</a>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
