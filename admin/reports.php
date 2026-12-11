<?php
require '../config/database.php';
require '../includes/functions.php';

$base = '../';
requireAdmin($base);
ensureReportsTable($pdo);
ensureModerationColumns($pdo);

$pageTitle = 'Laporan Postingan - SwiftStore';

$statusFilter = $_GET['status'] ?? 'pending';
if (!in_array($statusFilter, ['', 'pending', 'valid', 'invalid'], true)) $statusFilter = 'pending';

$sql = "SELECT reports.*,
        l.title AS listing_title, l.game AS listing_game, l.price AS listing_price,
        l.status AS listing_status, l.photo AS listing_photo,
        rep.username AS reporter_username, sel.username AS seller_username
        FROM reports
        JOIN listings l ON l.id = reports.listing_id
        JOIN users rep ON rep.id = reports.reporter_id
        JOIN users sel ON sel.id = reports.seller_id";
$params = [];
if ($statusFilter !== '') {
    $sql .= " WHERE reports.status = ?";
    $params[] = $statusFilter;
}
$sql .= " ORDER BY reports.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$reports = $stmt->fetchAll();

$pendingCount = getPendingReportCount($pdo);

require '../includes/header.php';
?>

<p class="section-sub">Tinjau laporan dari pembeli — konfirmasi apakah laporan valid (postingan dihapus) atau tidak valid (laporan ditolak)</p>

<div class="tabbar">
  <a href="index.php">Ringkasan</a>
  <a href="listings.php">Semua Listing</a>
  <a href="users.php">Semua User</a>
  <a href="games.php">Kelola Game</a>
  <a href="genres.php">Kelola Genre</a>
  <a class="active" href="reports.php">Laporan<?php if ($pendingCount > 0): ?> (<?= (int)$pendingCount ?>)<?php endif; ?></a>
  <a href="disputes.php">Sengketa<?php $dc = getOpenDisputeCount($pdo); if ($dc > 0): ?> (<?= (int)$dc ?>)<?php endif; ?></a>
  <a href="appeals.php">Banding<?php $ac = getPendingAppealCount($pdo); if ($ac > 0): ?> (<?= (int)$ac ?>)<?php endif; ?></a>
</div>

<form class="toolbar" method="get">
  <select class="filter" name="status" onchange="this.form.submit()">
    <option value="pending" <?= $statusFilter==='pending'?'selected':'' ?>>Menunggu Review</option>
    <option value="valid" <?= $statusFilter==='valid'?'selected':'' ?>>Terbukti Valid</option>
    <option value="invalid" <?= $statusFilter==='invalid'?'selected':'' ?>>Tidak Valid</option>
    <option value="" <?= $statusFilter===''?'selected':'' ?>>Semua</option>
  </select>
</form>

<?php if (empty($reports)): ?>
  <div class="empty-state"><h3>Tidak ada laporan</h3><p><?= $statusFilter==='pending' ? 'Semua laporan sudah ditinjau. Kerja bagus!' : 'Belum ada laporan dengan status ini.' ?></p></div>
<?php else: ?>
  <div class="table-wrap">
  <table>
    <thead><tr><th>Postingan</th><th>Pelapor</th><th>Penjual</th><th>Kategori</th><th>Keterangan</th><th>Status</th><th>Dilaporkan</th><th>Konfirmasi Admin</th></tr></thead>
    <tbody>
      <?php foreach ($reports as $r): ?>
        <tr <?= $r['status']==='pending' ? '' : 'style="opacity:.75;"' ?>>
          <td>
            <a href="../listing.php?id=<?= (int)$r['listing_id'] ?>" style="text-decoration:underline;"><b><?= e($r['listing_title']) ?></b></a><br>
            <span style="color:var(--muted);font-size:12px;"><?= e($r['listing_game']) ?> &middot; <?= rupiah($r['listing_price']) ?> &middot; <span class="status-chip status-<?= e($r['listing_status']) ?>"><?= statusLabel($r['listing_status']) ?></span></span>
          </td>
          <td><?= e($r['reporter_username']) ?></td>
          <td><?= e($r['seller_username']) ?></td>
          <td><b><?= e($r['category']) ?></b></td>
          <td><?= $r['detail'] ? e($r['detail']) : '<span style="color:var(--muted);">&mdash;</span>' ?><?php if ($r['admin_note']): ?><br><span style="font-size:12px;color:var(--muted);">Catatan: <?= e($r['admin_note']) ?></span><?php endif; ?></td>
          <td><span class="status-chip status-<?= $r['status']==='pending' ? 'pending' : ($r['status']==='valid' ? 'removed' : 'active') ?>"><?= e(reportStatusLabel($r['status'])) ?></span></td>
          <td><?= e(date('d M Y H:i', strtotime($r['created_at']))) ?></td>
          <td class="actions">
            <?php if ($r['status'] === 'pending'): ?>
              <form class="inline-form" method="post" action="review_report.php" onsubmit="return confirm('Nyatakan laporan VALID? Listing akan Dihapus dan penjual menerima notifikasi.');">
                <?= csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input type="hidden" name="decision" value="valid">
                <input type="text" name="admin_note" maxlength="255" placeholder="Catatan (opsional)" style="max-width:160px;">
                <button class="btn btn-danger btn-sm" type="submit">Valid → Hapus</button>
              </form>
              <form class="inline-form" method="post" action="review_report.php" onsubmit="return confirm('Tolak laporan ini sebagai TIDAK valid?');">
                <?= csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input type="hidden" name="decision" value="invalid">
                <input type="text" name="admin_note" maxlength="255" placeholder="Alasan ditolak (opsional)" style="max-width:160px;">
                <button class="btn btn-ghost btn-sm" type="submit">Tidak Valid</button>
              </form>
            <?php else: ?>
              <span style="color:var(--muted);font-size:12px;">Sudah ditinjau<?= $r['reviewed_at'] ? ' ' . e(date('d M Y', strtotime($r['reviewed_at']))) : '' ?></span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>

<?php require '../includes/footer.php'; ?>
