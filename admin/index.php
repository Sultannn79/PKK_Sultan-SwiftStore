<?php
require '../config/database.php';
require '../includes/functions.php';

$base = '../';
requireAdmin($base);

$pageTitle = 'Dashboard Admin - SwiftStore';

ensureModerationColumns($pdo);
ensureReportsTable($pdo);
ensureTrustTables($pdo);
ensureTrustColumns($pdo);
ensureAdminHiddenColumn($pdo);
$totalListings = $pdo->query("SELECT COUNT(*) c FROM listings WHERE admin_hidden = 0")->fetch()['c'];
$activeListings = $pdo->query("SELECT COUNT(*) c FROM listings WHERE status='active'")->fetch()['c'];
$soldListings = $pdo->query("SELECT COUNT(*) c FROM listings WHERE status='sold'")->fetch()['c'];
$removedListings = $pdo->query("SELECT COUNT(*) c FROM listings WHERE status='removed' AND admin_hidden = 0")->fetch()['c'];
$pendingReports = getPendingReportCount($pdo);
$openDisputes = getOpenDisputeCount($pdo);
$pendingAppeals = getPendingAppealCount($pdo);
$suspendedUsers = (int)$pdo->query("SELECT COUNT(*) c FROM users WHERE suspended = 1")->fetch()['c'];
$totalUsers = $pdo->query("SELECT COUNT(*) c FROM users WHERE role='user'")->fetch()['c'];
$riskySellers = $pdo->query("SELECT username, strikes, suspended FROM users WHERE role = 'user' AND strikes >= 2 ORDER BY strikes DESC LIMIT 5")->fetchAll();

$recent = $pdo->query("SELECT listings.*, users.username AS seller_username
                        FROM listings JOIN users ON users.id = listings.seller_id
                        WHERE listings.admin_hidden = 0
                        ORDER BY listings.created_at DESC LIMIT 10")->fetchAll();

$recentReports = $pdo->query("SELECT reports.*, l.title AS listing_title, rep.username AS reporter_username
                        FROM reports
                        JOIN listings l ON l.id = reports.listing_id
                        JOIN users rep ON rep.id = reports.reporter_id
                        WHERE reports.status = 'pending'
                        ORDER BY reports.created_at DESC LIMIT 5")->fetchAll();

require '../includes/header.php';
?>

<p class="section-sub">Pantau seluruh aktivitas SwiftStore secara langsung</p>

<div class="stat-row">
  <div class="stat-card"><b><?= (int)$totalListings ?></b><span>Total Listing</span></div>
  <div class="stat-card"><b><?= (int)$activeListings ?></b><span>Listing Aktif</span></div>
  <div class="stat-card"><b><?= (int)$soldListings ?></b><span>Terjual</span></div>
  <div class="stat-card"><b><?= (int)$removedListings ?></b><span>Dihapus Admin</span></div>
  <div class="stat-card"><b><?= (int)$pendingReports ?></b><span>Laporan Menunggu</span></div>
  <div class="stat-card"><b><?= (int)$openDisputes ?></b><span>Sengketa Berjalan</span></div>
  <div class="stat-card"><b><?= (int)$pendingAppeals ?></b><span>Banding Menunggu</span></div>
  <div class="stat-card"><b><?= (int)$suspendedUsers ?></b><span>User Suspended</span></div>
  <div class="stat-card"><b><?= (int)$totalUsers ?></b><span>Total User Terdaftar</span></div>
</div>

<?php if ($openDisputes > 0): ?>
  <div class="flash flash-err">⚖️ Ada <b><?= (int)$openDisputes ?> sengketa berjalan</b>. <a href="disputes.php" style="text-decoration:underline;">Tinjau sekarang</a>.</div>
<?php endif; ?>
<?php if ($pendingAppeals > 0): ?>
  <div class="flash flash-warn">📝 Ada <b><?= (int)$pendingAppeals ?> banding</b> menunggu review. <a href="appeals.php" style="text-decoration:underline;">Buka banding</a>.</div>
<?php endif; ?>
<?php if (!empty($riskySellers)): ?>
  <h3 class="section-title">Penjual Berisiko (strike ≥ 2)</h3>
  <div class="table-wrap" style="margin-bottom:28px;">
  <table>
    <thead><tr><th>Username</th><th>Strike</th><th>Status</th><th>Aksi</th></tr></thead>
    <tbody>
      <?php foreach ($riskySellers as $rs): ?>
        <tr>
          <td><b><?= e($rs['username']) ?></b></td>
          <td><?= (int)$rs['strikes'] ?> / <?= STRIKES_TO_SUSPEND ?></td>
          <td><?= ((int)$rs['suspended'] === 1) ? '<span class="status-chip status-removed">Suspended</span>' : '<span class="status-chip status-pending">Pembinaan</span>' ?></td>
          <td class="actions"><a class="btn btn-ghost btn-sm" href="users.php">Kelola</a></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>

<div class="tabbar">
  <a class="active" href="index.php">Ringkasan</a>
  <a href="listings.php">Semua Listing</a>
  <a href="users.php">Semua User</a>
  <a href="games.php">Kelola Game</a>
  <a href="genres.php">Kelola Genre</a>
  <a href="reports.php">Laporan<?php if ($pendingReports > 0): ?> (<?= (int)$pendingReports ?>)<?php endif; ?></a>
  <a href="disputes.php">Sengketa<?php $dc0 = getOpenDisputeCount($pdo); if ($dc0 > 0): ?> (<?= (int)$dc0 ?>)<?php endif; ?></a>
  <a href="appeals.php">Banding<?php if ($pendingAppeals > 0): ?> (<?= (int)$pendingAppeals ?>)<?php endif; ?></a>
</div>

<?php if (!empty($recentReports)): ?>
  <div class="flash flash-err">⚠️ Ada <b><?= (int)$pendingReports ?> laporan postingan</b> menunggu review. <a href="reports.php" style="text-decoration:underline;">Tinjau sekarang</a>.</div>
  <h3 class="section-title">Laporan Terbaru Menunggu Review</h3>
  <div class="table-wrap" style="margin-bottom:28px;">
  <table>
    <thead><tr><th>Postingan</th><th>Pelapor</th><th>Kategori</th><th>Dilaporkan</th><th>Aksi</th></tr></thead>
    <tbody>
      <?php foreach ($recentReports as $rr): ?>
        <tr>
          <td><b><?= e($rr['listing_title']) ?></b></td>
          <td><?= e($rr['reporter_username']) ?></td>
          <td><?= e($rr['category']) ?></td>
          <td><?= e(date('d M Y H:i', strtotime($rr['created_at']))) ?></td>
          <td class="actions"><a class="btn btn-primary btn-sm" href="reports.php">Tinjau</a></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>

<h3 class="section-title">Listing Terbaru</h3>
<?php if (empty($recent)): ?>
  <div class="empty-state"><h3>Belum ada listing</h3></div>
<?php else: ?>
  <div class="table-wrap">
  <table>
    <thead><tr><th>Judul</th><th>Game</th><th>Penjual</th><th>Harga</th><th>Status</th><th>Aksi</th></tr></thead>
    <tbody>
      <?php foreach ($recent as $l): ?>
        <tr>
          <td><?= e($l['title']) ?></td>
          <td><?= e($l['game']) ?></td>
          <td><?= e($l['seller_username']) ?></td>
          <td><?= rupiah($l['price']) ?></td>
          <td><span class="status-chip status-<?= e($l['status']) ?>"><?= statusLabel($l['status']) ?></span></td>
          <td class="actions">
            <a class="btn btn-ghost btn-sm" href="../listing.php?id=<?= (int)$l['id'] ?>">Lihat</a>
            <?php if ($l['status'] === 'removed'): ?>
              <form class="inline-form" method="post" action="delete_listing.php" onsubmit="return confirm('Pulihkan listing ini?');">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="restore">
                <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                <input type="text" name="reason" maxlength="300" placeholder="Alasan pemulihan" required style="max-width:150px;">
                <button class="btn btn-primary btn-sm" type="submit">Pulihkan</button>
              </form>
            <?php else: ?>
              <form class="inline-form" method="post" action="delete_listing.php" onsubmit="return confirm('Tandai DIHAPUS karena melanggar?');">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="remove">
                <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                <select name="reason" required style="max-width:180px;">
                  <option value="">— Alasan —</option>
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
