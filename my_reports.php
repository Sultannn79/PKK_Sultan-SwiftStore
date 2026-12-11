<?php
require 'config/database.php';
require 'includes/functions.php';

$base = '';
requireLogin($base);
ensureReportsTable($pdo);

$pageTitle = 'Laporan Saya - SwiftStore';

$stmt = $pdo->prepare("SELECT reports.*, listings.title AS listing_title, listings.game AS listing_game, listings.status AS listing_status
                        FROM reports JOIN listings ON listings.id = reports.listing_id
                        WHERE reports.reporter_id = ?
                        ORDER BY reports.created_at DESC");
$stmt->execute([(int)$_SESSION['user_id']]);
$mine = $stmt->fetchAll();

require 'includes/header.php';
?>

<div class="dash-header">
  <div>
    <p class="section-sub">Pantau status laporan postingan yang kamu kirim ke admin</p>
  </div>
  <a class="btn btn-ghost" href="index.php">Kembali ke Beranda</a>
</div>

<?php if (empty($mine)): ?>
  <div class="empty-state">
    <h3>Belum ada laporan</h3>
    <p>Kalau menemukan postingan kurang pantas, tekan tombol <b>⚑ Laporkan</b> di halaman detail postingan.</p>
  </div>
<?php else: ?>
  <div class="table-wrap">
  <table>
    <thead><tr><th>Postingan</th><th>Kategori</th><th>Keterangan</th><th>Status</th><th>Catatan Admin</th><th>Dilaporkan</th></tr></thead>
    <tbody>
      <?php foreach ($mine as $r): ?>
        <tr>
          <td><a href="listing.php?id=<?= (int)$r['listing_id'] ?>" style="text-decoration:underline;"><?= e($r['listing_title']) ?></a><br><span style="color:var(--muted);font-size:12px;"><?= e($r['listing_game']) ?></span></td>
          <td><?= e($r['category']) ?></td>
          <td><?= $r['detail'] ? e($r['detail']) : '<span style="color:var(--muted);">&mdash;</span>' ?></td>
          <td><span class="status-chip status-<?= $r['status']==='pending' ? 'pending' : ($r['status']==='valid' ? 'removed' : 'active') ?>"><?= e(reportStatusLabel($r['status'])) ?></span></td>
          <td><?= $r['admin_note'] ? e($r['admin_note']) : '<span style="color:var(--muted);">&mdash;</span>' ?></td>
          <td><?= e(date('d M Y H:i', strtotime($r['created_at']))) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
