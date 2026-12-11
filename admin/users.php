<?php
require '../config/database.php';
require '../includes/functions.php';

$base = '../';
requireAdmin($base);
ensureTrustColumns($pdo);
ensureAvatarColumn($pdo);

$pageTitle = 'Kelola User - SwiftStore';

$users = $pdo->query("SELECT u.*,
    (SELECT COUNT(*) FROM listings WHERE seller_id = u.id) AS listing_count
    FROM users u ORDER BY u.created_at DESC")->fetchAll();

require '../includes/header.php';
?>

<p class="section-sub">Semua akun yang terdaftar di SwiftStore</p>

<div class="tabbar">
  <a href="index.php">Ringkasan</a>
  <a href="listings.php">Semua Listing</a>
  <a class="active" href="users.php">Semua User</a>
  <a href="games.php">Kelola Game</a>
  <a href="genres.php">Kelola Genre</a>
  <a href="reports.php">Laporan<?php $pc = isset($pdo) ? getPendingReportCount($pdo) : 0; if ($pc > 0): ?> (<?= (int)$pc ?>)<?php endif; ?></a>
  <a href="disputes.php">Sengketa<?php $dc = isset($pdo) ? getOpenDisputeCount($pdo) : 0; if ($dc > 0): ?> (<?= (int)$dc ?>)<?php endif; ?></a>
  <a href="appeals.php">Banding<?php $ac = isset($pdo) ? getPendingAppealCount($pdo) : 0; if ($ac > 0): ?> (<?= (int)$ac ?>)<?php endif; ?></a>
</div>

<div class="table-wrap">
<table>
  <thead><tr><th>Foto</th><th>Username</th><th>Email</th><th>No. WhatsApp</th><th>Role</th><th>Strike</th><th>Status</th><th>Jumlah Listing</th><th>Bergabung</th><th>Aksi</th></tr></thead>
  <tbody>
    <?php foreach ($users as $u): ?>
      <tr <?= ((int)($u['suspended'] ?? 0) === 1) ? 'style="opacity:.7;"' : '' ?>>
        <td><?= avatarHtml($u['avatar'] ?? null, $base, 36) ?></td>
        <td><?= e($u['username']) ?></td>
        <td><?= $u['email'] ? e($u['email']) : '<span style="color:var(--muted);">—</span>' ?></td>
        <td><?= e($u['phone']) ?></td>
        <td><?= $u['role']==='admin' ? '<span class="badge-role admin">Admin</span>' : '<span class="badge-role">User</span>' ?></td>
        <td><?= (int)($u['strikes'] ?? 0) ?> / <?= STRIKES_TO_SUSPEND ?></td>
        <td><?= ((int)($u['suspended'] ?? 0) === 1) ? '<span class="status-chip status-removed">Suspended</span>' . (!empty($u['suspended_reason']) ? '<br><span style="font-size:11px;color:var(--muted);">' . e($u['suspended_reason']) . '</span>' : '') : '<span class="status-chip status-active">Aktif</span>' ?></td>
        <td><?= (int)$u['listing_count'] ?></td>
        <td><?= e(date('d M Y', strtotime($u['created_at']))) ?></td>
        <td class="actions">
          <?php if ($u['role'] !== 'admin'): ?>
            <?php if ((int)($u['suspended'] ?? 0) === 1): ?>
              <form class="inline-form" method="post" action="suspend_user.php" onsubmit="return confirm('Pulihkan user ini dari suspend?');">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="unsuspend">
                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                <button class="btn btn-primary btn-sm" type="submit">Unsuspend</button>
              </form>
            <?php else: ?>
              <form class="inline-form" method="post" action="suspend_user.php" onsubmit="return confirm('Suspend user ini (tidak bisa login/jual)?');">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="suspend">
                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                <input type="text" name="reason" maxlength="500" placeholder="Alasan suspend" style="max-width:180px;">
                <button class="btn btn-ghost btn-sm" type="submit">Suspend</button>
              </form>
            <?php endif; ?>
            <?php if ((int)($u['strikes'] ?? 0) > 0): ?>
              <form class="inline-form" method="post" action="suspend_user.php" onsubmit="return confirm('Reset strike user ini ke 0?');">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="reset_strikes">
                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                <button class="btn btn-ghost btn-sm" type="submit">Reset Strike</button>
              </form>
            <?php endif; ?>
            <form class="inline-form" method="post" action="delete_user.php" onsubmit="return confirm('Hapus user ini beserta seluruh listingnya?');">
              <?= csrfField() ?>
              <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
              <button class="btn btn-danger btn-sm" type="submit">Hapus</button>
            </form>
          <?php else: ?>
            <span style="color:var(--muted);font-size:13px;">&mdash;</span>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>

<?php require '../includes/footer.php'; ?>
