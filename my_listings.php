<?php
require 'config/database.php';
require 'includes/functions.php';

$base = '';
requireLogin($base);
releaseExpiredOrders($pdo);
ensureModerationColumns($pdo);
ensureGenreColumn($pdo);

$pageTitle = 'Listing Saya - SwiftStore';

$stmt = $pdo->prepare("SELECT listings.*,
        (SELECT COUNT(*) FROM transactions t WHERE t.listing_id = listings.id) AS trx_count,
        (SELECT COUNT(*) FROM transactions t WHERE t.listing_id = listings.id AND t.status = 'completed') AS completed_count
        FROM listings WHERE seller_id = ? ORDER BY created_at DESC");
$stmt->execute([$_SESSION['user_id']]);
$mine = $stmt->fetchAll();

// Pemesan pending per listing (notifikasi "ada pembeli tertarik") — 1 query untuk semua.
$pendingMap = [];
if (!empty($mine)) {
    $ids = array_map(function ($r) { return (int)$r['id']; }, $mine);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $pstmt = $pdo->prepare("SELECT transactions.*, users.username AS buyer_username
                            FROM transactions JOIN users ON users.id = transactions.buyer_id
                            WHERE transactions.listing_id IN ($placeholders) AND transactions.status = 'pending'");
    $pstmt->execute($ids);
    foreach ($pstmt->fetchAll() as $t) {
        $pendingMap[(int)$t['listing_id']] = $t;
    }
}

// Statistik pribadi: hitung milik sendiri per status.
$myStat = ['active' => 0, 'pending' => 0, 'sold' => 0, 'removed' => 0];
$sstmt = $pdo->prepare("SELECT status, COUNT(*) c FROM listings WHERE seller_id = ? GROUP BY status");
$sstmt->execute([$_SESSION['user_id']]);
foreach ($sstmt->fetchAll() as $row) {
    if (isset($myStat[$row['status']])) $myStat[$row['status']] = (int)$row['c'];
}

require 'includes/header.php';
?>

<div class="dash-header">
  <div>
    <p class="section-sub">Kelola akun yang kamu jual di SwiftStore</p>
  </div>
  <a class="btn btn-primary" href="sell.php">+ Tambah Listing</a>
</div>

<?php $removedCount = (int)($myStat['removed'] ?? 0); ?>
<?php $pendingCount = (int)($myStat['pending'] ?? 0); ?>
<?php if ($pendingCount > 0): ?>
  <div class="flash flash-ok">🎉 Ada <b><?= $pendingCount ?> pembeli tertarik</b> dengan listingmu! Periksa bukti bayar lalu <b>Konfirmasi Pembayaran</b> atau <b>Batalkan</b> di bawah / di <a href="my_sales.php" style="text-decoration:underline;">Penjualan Saya</a> sebelum hangus (12 jam).</div>
<?php endif; ?>
<?php if ($removedCount > 0): ?>
  <div class="flash flash-err">⚠️ <?= $removedCount ?> listingmu <b>dihapus admin karena melanggar peraturan</b>. Lihat alasan di bawah, perbaiki, lalu pasang ulang listing yang sesuai ketentuan.</div>
<?php endif; ?>

<div class="stat-row">
  <div class="stat-card"><b><?= (int)$myStat['active'] ?></b><span>Akun Tersedia</span></div>
  <div class="stat-card"><b><?= (int)$myStat['pending'] ?></b><span>Menunggu</span></div>
  <div class="stat-card"><b><?= (int)$myStat['sold'] ?></b><span>Akun Terjual</span></div>
  <?php if ($removedCount > 0): ?>
    <div class="stat-card"><b><?= $removedCount ?></b><span>Dihapus Admin</span></div>
  <?php endif; ?>
</div>

<?php if (empty($mine)): ?>
  <div class="empty-state">
    <h3>Belum ada listing</h3>
    <p>Pasang akun game pertamamu untuk mulai berjualan.</p>
  </div>
<?php else: ?>
  <?php foreach ($mine as $l): ?>
    <div class="listing-row">
      <?php if ($l['photo']): ?>
        <img src="assets/uploads/<?= e($l['photo']) ?>">
      <?php else: ?>
        <div class="ph-empty"></div>
      <?php endif; ?>
      <div class="listing-info">
        <div class="t"><?= e($l['title']) ?></div>
        <div class="m"><?= e($l['game']) ?><?php if (!empty($l['genre'])): ?> &middot; <?= e($l['genre']) ?><?php endif; ?> &middot; <?= rupiah($l['price']) ?> &middot;
          <span class="status-chip status-<?= e($l['status']) ?>"><?= statusLabel($l['status']) ?></span>
        </div>
        <?php if ($l['status'] === 'removed'): ?>
          <div class="flash flash-err" style="margin:8px 0 0;">⛔ Dihapus admin karena melanggar peraturan: <b><?= e($l['removed_reason'] ?? 'Melanggar ketentuan') ?></b><?php if (!empty($l['removed_at'])): ?> (<?= e(date('d M Y H:i', strtotime($l['removed_at']))) ?>)<?php endif; ?>. Hubungi admin jika keberatan, atau hapus permanen lalu pasang ulang sesuai aturan.</div>
        <?php elseif ($l['status'] === 'pending' && isset($pendingMap[(int)$l['id']])): ?>
          <?php $pt = $pendingMap[(int)$l['id']]; $prem = bookingRemainingText($pt['expires_at'] ?? null, $pt['created_at'] ?? null); ?>
          <div class="flash flash-ok" style="margin:8px 0 0;">🎉 Pembeli <b><?= e($pt['buyer_username']) ?></b> tertarik dengan akun ini<?php if ($prem): ?> (<?= e($prem) ?>)<?php endif; ?> — segera konfirmasi di <a href="listing.php?id=<?= (int)$l['id'] ?>" style="text-decoration:underline;">detail</a> atau tombol di samping.</div>
        <?php endif; ?>
      </div>
      <div class="listing-actions">
        <a class="btn btn-ghost btn-sm" href="listing.php?id=<?= (int)$l['id'] ?>">Lihat</a>
        <?php if ($l['status'] === 'removed'): ?>
          <?php if ((int)$l['trx_count'] === 0): ?>
            <form class="inline-form" method="post" action="delete_listing.php" onsubmit="return confirm('Hapus permanen listing yang sudah dihapus admin ini?');">
              <?= csrfField() ?>
              <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
              <button class="btn btn-danger btn-sm" type="submit">Hapus Permanen</button>
            </form>
          <?php else: ?>
            <span class="status-chip status-pending">Punya riwayat transaksi</span>
          <?php endif; ?>
        <?php elseif ($l['status'] === 'active'): ?>
          <form class="inline-form" method="post" action="toggle_status.php">
            <?= csrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
            <input type="hidden" name="to" value="sold">
            <button class="btn btn-ghost btn-sm" type="submit">Tandai Terjual</button>
          </form>
        <?php elseif ($l['status'] === 'pending'): ?>
          <?php $ptProof = $pendingMap[(int)$l['id']]['payment_proof'] ?? null; ?>
          <?php if (!empty($ptProof)): ?>
            <form class="inline-form" method="post" action="confirm_sale.php" onsubmit="return confirm('Bukti SAH? Data login akun akan otomatis dibuka untuk pembeli.');">
              <?= csrfField() ?>
              <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
              <button class="btn btn-primary btn-sm" type="submit">Konfirmasi Pembayaran</button>
            </form>
          <?php else: ?>
            <span class="status-chip status-pending">Menunggu bukti bayar</span>
          <?php endif; ?>
          <form class="inline-form" method="post" action="cancel_order.php" onsubmit="return confirm('Batalkan pesanan? Listing aktif lagi.');">
            <?= csrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
            <button class="btn btn-ghost btn-sm" type="submit">Batalkan</button>
          </form>
        <?php elseif ($l['status'] === 'sold'): ?>
          <?php if ((int)$l['completed_count'] === 0): ?>
            <form class="inline-form" method="post" action="toggle_status.php">
              <?= csrfField() ?>
              <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
              <input type="hidden" name="to" value="active">
              <button class="btn btn-ghost btn-sm" type="submit">Aktifkan</button>
            </form>
          <?php else: ?>
            <span class="status-chip status-sold">Terjual via transaksi</span>
          <?php endif; ?>
        <?php endif; ?>
        <?php $canDelete = ((int)$l['trx_count'] === 0 && in_array($l['status'], ['active', 'removed'], true)); ?>
        <?php $canEdit = ($l['status'] !== 'removed' && !($l['status'] === 'sold' && (int)$l['completed_count'] > 0)); ?>
        <?php if ($canEdit): ?>
          <a class="btn btn-ghost btn-sm" href="edit_listing.php?id=<?= (int)$l['id'] ?>">Edit</a>
        <?php endif; ?>
        <?php if ($canDelete): ?>
          <form class="inline-form" method="post" action="delete_listing.php" onsubmit="return confirm('Hapus listing ini secara permanen?');">
            <?= csrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
            <button class="btn btn-danger btn-sm" type="submit">Hapus</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
