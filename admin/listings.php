<?php
require '../config/database.php';
require '../includes/functions.php';

$base = '../';
requireAdmin($base);
ensureModerationColumns($pdo);
ensureGenreColumn($pdo);
ensureAdminHiddenColumn($pdo);

$pageTitle = 'Kelola Listing - SwiftStore';

$statusFilter = $_GET['status'] ?? '';
$showHidden = ($statusFilter === 'hidden');
$sql = "SELECT listings.*, users.username AS seller_username
        FROM listings JOIN users ON users.id = listings.seller_id";
$params = [];
if ($showHidden) {
    $sql .= " WHERE listings.admin_hidden = 1";
} elseif (in_array($statusFilter, ['active', 'pending', 'sold', 'removed'], true)) {
    $sql .= " WHERE listings.status = ? AND listings.admin_hidden = 0";
    $params[] = $statusFilter;
} else {
    $sql .= " WHERE listings.admin_hidden = 0";
}
$sql .= " ORDER BY listings.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$listings = $stmt->fetchAll();

require '../includes/header.php';
?>

<p class="section-sub">Hapus listing yang melanggar (soft-delete, user tetap melihat alasannya di Listing Saya) — atau hapus history-nya dari pandangan admin saja via tombol Hapus History</p>

<div class="tabbar">
  <a href="index.php">Ringkasan</a>
  <a class="active" href="listings.php">Semua Listing</a>
  <a href="users.php">Semua User</a>
  <a href="games.php">Kelola Game</a>
  <a href="genres.php">Kelola Genre</a>
  <a href="reports.php">Laporan<?php $pc = isset($pdo) ? getPendingReportCount($pdo) : 0; if ($pc > 0): ?> (<?= (int)$pc ?>)<?php endif; ?></a>
  <a href="disputes.php">Sengketa<?php $dc = isset($pdo) ? getOpenDisputeCount($pdo) : 0; if ($dc > 0): ?> (<?= (int)$dc ?>)<?php endif; ?></a>
  <a href="appeals.php">Banding<?php $ac = getPendingAppealCount($pdo); if ($ac > 0): ?> (<?= (int)$ac ?>)<?php endif; ?></a>
</div>

<div class="toolbar">
<form class="toolbar" method="get" style="margin-bottom:0;">
  <select class="filter" name="status" onchange="this.form.submit()">
    <option value="">Semua Status</option>
    <option value="active" <?= $statusFilter==='active'?'selected':'' ?>>Tersedia</option>
    <option value="pending" <?= $statusFilter==='pending'?'selected':'' ?>>Menunggu</option>
    <option value="sold" <?= $statusFilter==='sold'?'selected':'' ?>>Terjual</option>
    <option value="removed" <?= $statusFilter==='removed'?'selected':'' ?>>Dihapus Admin</option>
    <option value="hidden" <?= $statusFilter==='hidden'?'selected':'' ?>>History Tersembunyi</option>
  </select>
</form>
  <?php if ($statusFilter === 'removed' && !empty($listings)): ?>
    <form class="inline-form" method="post" action="delete_listing.php" onsubmit="return confirm('Sembunyikan SEMUA history Dihapus Admin dari Kelola Listing? Penjual tetap melihatnya masing-masing.');" style="margin-left:auto;">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="hide_all_history">
      <button class="btn btn-ghost btn-sm" type="submit">Hapus Semua History (<?= count($listings) ?>)</button>
    </form>
  <?php endif; ?>
</div>

<?php if (empty($listings)): ?>
  <div class="empty-state"><h3>Tidak ada listing</h3></div>
<?php else: ?>
  <div class="table-wrap">
  <table>
    <thead><tr><th>Judul</th><th>Game</th><th>Genre</th><th>Penjual</th><th>No. WA</th><th>Harga</th><th>Status</th><th>Alasan Dihapus</th><th>Dipasang</th><th>Aksi</th></tr></thead>
    <tbody>
      <?php foreach ($listings as $l): ?>
        <tr <?= $l['status']==='removed' ? 'style="opacity:.75;"' : '' ?>>
          <td><?= e($l['title']) ?></td>
          <td><?= e($l['game']) ?></td>
          <td><?= e($l['genre'] ?? '-') ?></td>
          <td><?= e($l['seller_username']) ?></td>
          <td><?= e($l['phone']) ?></td>
          <td><?= rupiah($l['price']) ?></td>
          <td><span class="status-chip status-<?= e($l['status']) ?>"><?= statusLabel($l['status']) ?></span></td>
          <td><?= $l['status']==='removed' ? e($l['removed_reason'] ?? '-') : '<span style="color:var(--muted);">&mdash;</span>' ?></td>
          <td><?= e(date('d M Y', strtotime($l['created_at']))) ?></td>
          <td class="actions">
            <a class="btn btn-ghost btn-sm" href="../listing.php?id=<?= (int)$l['id'] ?>">Lihat</a>
            <?php if ($showHidden): ?>
              <form class="inline-form" method="post" action="delete_listing.php" onsubmit="return confirm('Tampilkan lagi history ini di Kelola Listing?');">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="unhide">
                <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                <button class="btn btn-primary btn-sm" type="submit">Tampilkan Lagi</button>
              </form>
            <?php endif; ?>
            <?php if ($l['status'] === 'removed'): ?>
              <form class="inline-form" method="post" action="delete_listing.php" onsubmit="return confirm('Pulihkan listing ini menjadi status yang sesuai?');">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="restore">
                <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                <input type="text" name="reason" maxlength="300" placeholder="Alasan pemulihan" required style="max-width:180px;">
                <button class="btn btn-primary btn-sm" type="submit">Pulihkan</button>
              </form>
              <?php if (!$showHidden): ?>
                <form class="inline-form" method="post" action="delete_listing.php" onsubmit="return confirm('Hapus history ini dari Kelola Listing? Data tetap utuh — penjual masih melihatnya di Listing Saya.');">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="hide_history">
                  <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                  <button class="btn btn-ghost btn-sm" type="submit">Hapus History</button>
                </form>
              <?php endif; ?>
            <?php elseif (!$showHidden): ?>
              <form class="inline-form" method="post" action="delete_listing.php" onsubmit="return confirm('Tandai listing ini DIHAPUS karena melanggar? User akan melihat alasannya.');">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="remove">
                <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                <select name="reason" required style="max-width:200px;" title="Alasan yang dilihat user">
                  <option value="">— Pilih alasan —</option>
                  <?php foreach (REMOVED_REASONS as $r): ?>
                    <option value="<?= e($r) ?>"><?= e($r) ?></option>
                  <?php endforeach; ?>
                </select>
                <button class="btn btn-danger btn-sm" type="submit">Hapus</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>

<?php require '../includes/footer.php'; ?>
