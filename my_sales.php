<?php
require 'config/database.php';
require 'includes/functions.php';

$base = '';
requireLogin($base);
releaseExpiredOrders($pdo);
ensurePaymentColumns($pdo);
ensureTrustTables($pdo);
ensureTrustColumns($pdo);

$pageTitle = 'Penjualan Saya - SwiftStore';

// Pesanan masuk di listing milik saya (yang sudah saya hapus tidak ditampilkan).
// Pending diurutkan paling atas agar pembeli yang baru menekan Beli langsung terlihat.
$stmt = $pdo->prepare("SELECT transactions.*, listings.title, listings.game, listings.photo, users.username AS buyer_username,
                        disputes.id AS dispute_id, disputes.status AS dispute_status, disputes.outcome AS dispute_outcome,
                        disputes.response_deadline AS dispute_deadline
                        FROM transactions
                        JOIN listings ON listings.id = transactions.listing_id
                        JOIN users ON users.id = transactions.buyer_id
                        LEFT JOIN disputes ON disputes.transaction_id = transactions.id
                        WHERE transactions.seller_id = ? AND transactions.seller_deleted = 0
                        ORDER BY (transactions.status = 'pending') DESC, transactions.created_at DESC");
$stmt->execute([$_SESSION['user_id']]);
$sales = $stmt->fetchAll();

$cancelledCount = 0;
$saleStat = ['pending' => 0, 'completed' => 0, 'cancelled' => 0];
foreach ($sales as $s) {
    if ($s['status'] === 'cancelled') $cancelledCount++;
    if (isset($saleStat[$s['status']])) $saleStat[$s['status']]++;
}

require 'includes/header.php';
?>

<?php
$openDisputeMe = null;
try {
    $q = $pdo->prepare("SELECT id FROM disputes WHERE seller_id = ? AND status IN ('open','awaiting_response','under_review') ORDER BY created_at DESC LIMIT 1");
    $q->execute([(int)$_SESSION['user_id']]);
    $openDisputeMe = $q->fetch() ?: null;
} catch (Exception $e) {}
?>
<?php if ($openDisputeMe): ?>
  <div class="flash flash-err">⚖️ Ada sengketa berjalan atas penjualanmu. Baca detail, kirim tanggapan/bukti, dan tunggu putusan admin. <a href="dispute_detail.php?id=<?= (int)$openDisputeMe['id'] ?>" style="text-decoration:underline;">Buka detail sengketa</a>.</div>
<?php endif; ?>

<?php if ((int)($saleStat['pending'] ?? 0) > 0): ?>
  <div class="flash flash-ok">🎉 Ada <b><?= (int)$saleStat['pending'] ?> pembeli tertarik</b> dengan listingmu! Segera <b>Konfirmasi</b> atau <b>Batalkan</b> sebelum pesanan hangus otomatis (12 jam).</div>
<?php endif; ?>

<div class="dash-header">
  <div>
    <p class="section-sub">Riwayat akunmu yang dipesan / terjual: Menunggu, Selesai, atau Dibatalkan</p>
  </div>
  <div class="listing-actions">
    <?php if ($cancelledCount > 0): ?>
      <form class="inline-form" method="post" action="delete_order.php" onsubmit="return confirm('Hapus semua (<?= (int)$cancelledCount ?>) riwayat Dibatalkan? Yang Menunggu dan Selesai tidak ikut terhapus.');">
        <?= csrfField() ?>
        <input type="hidden" name="scope" value="seller">
        <input type="hidden" name="all" value="cancelled">
        <button class="btn btn-ghost btn-sm" type="submit">Hapus semua Dibatalkan (<?= (int)$cancelledCount ?>)</button>
      </form>
    <?php endif; ?>
    <a class="btn btn-primary" href="my_listings.php">Kelola Listing</a>
  </div>
</div>

<div class="stat-row">
  <div class="stat-card"><b><?= (int)$saleStat['pending'] ?></b><span>Menunggu</span></div>
  <div class="stat-card"><b><?= (int)$saleStat['completed'] ?></b><span>Selesai</span></div>
  <div class="stat-card"><b><?= (int)$saleStat['cancelled'] ?></b><span>Dibatalkan</span></div>
</div>

<?php if (empty($sales)): ?>
  <div class="empty-state">
    <h3>Belum ada penjualan</h3>
    <p>Kalau ada yang memesan listingmu, riwayatnya muncul di sini.</p>
  </div>
<?php else: ?>
  <?php foreach ($sales as $s): ?>
    <div class="listing-row" <?= $s['status']==='pending' ? 'style="border-color:var(--success);"' : '' ?>>
      <?php if ($s['photo']): ?>
        <img src="assets/uploads/<?= e($s['photo']) ?>">
      <?php else: ?>
        <div class="ph-empty"></div>
      <?php endif; ?>
      <div class="listing-info">
        <div class="t"><?= e($s['title']) ?></div>
        <div class="m"><?= e($s['game']) ?> &middot; <?= rupiah($s['price']) ?> &middot; pembeli <b><?= e($s['buyer_username']) ?></b> &middot;
          <?php if ($s['status'] === 'pending'): ?>
            <span class="status-chip status-pending">Menunggu</span>
            <?php $rem = bookingRemainingText($s['expires_at'] ?? null, $s['created_at'] ?? null); ?>
            <?php if ($rem): ?><span class="status-chip status-pending"><?= e($rem) ?></span><?php endif; ?>
            <br><span style="font-size:13px;">🎉 Pembeli <b><?= e($s['buyer_username']) ?></b> tertarik.</span>
            <?php if (!empty($s['payment_proof'])): ?>
              <br><a class="proof-view" href="<?= e(paymentProofUrl($s['payment_proof'])) ?>" style="text-decoration:underline;font-size:13px;">🧾 Lihat bukti pembayaran</a>
              <span style="font-size:12px;color:var(--muted);">— periksa, lalu Konfirmasi di bawah untuk membuka data login ke pembeli.</span>
            <?php else: ?>
              <br><span style="font-size:13px;">⏳ Menunggu pembeli mengupload bukti pembayaran.</span>
            <?php endif; ?>
          <?php elseif ($s['status'] === 'completed'): ?>
            <span class="status-chip status-sold">Selesai</span>
          <?php else: ?>
            <span class="status-chip status-removed">Dibatalkan</span>
          <?php endif; ?>
        </div>
      </div>
      <div class="listing-actions">
        <a class="btn btn-ghost btn-sm" href="listing.php?id=<?= (int)$s['listing_id'] ?>">Lihat</a>
        <?php if ($s['status'] === 'pending'): ?>
          <?php if (!empty($s['payment_proof'])): ?>
            <form class="inline-form" method="post" action="confirm_sale.php" onsubmit="return confirm('Bukti sudah diperiksa dan SAH? Data login akun akan otomatis dibuka untuk pembeli.');">
              <?= csrfField() ?>
              <input type="hidden" name="id" value="<?= (int)$s['listing_id'] ?>">
              <button class="btn btn-primary btn-sm" type="submit">Konfirmasi Pembayaran</button>
            </form>
          <?php else: ?>
            <span class="status-chip status-pending">Menunggu bukti bayar</span>
          <?php endif; ?>
          <form class="inline-form" method="post" action="cancel_order.php" onsubmit="return confirm('Batalkan pesanan ini?');">
            <?= csrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$s['listing_id'] ?>">
            <button class="btn btn-ghost btn-sm" type="submit">Batalkan</button>
          </form>
        <?php else: ?>
          <form class="inline-form" method="post" action="delete_order.php" onsubmit="return confirm('Hapus riwayat ini dari Penjualan Saya? Listingnya tidak ikut terhapus.');">
            <?= csrfField() ?>
            <input type="hidden" name="scope" value="seller">
            <input type="hidden" name="trx_id" value="<?= (int)$s['id'] ?>">
            <button class="btn btn-danger btn-sm" type="submit">Hapus</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
    <?php if (!empty($s['dispute_id'])): ?>
      <?php $dRunning = disputeIsRunning($s['dispute_status']); ?>
      <div class="flash <?= $dRunning ? 'flash-err' : 'flash-ok' ?>" style="margin-top:-8px;">
        ⚖️ Sengketa: <b><?= e(disputeStatusLabel($s['dispute_status'])) ?></b>
        <?php if (!empty($s['dispute_outcome'])): ?> — <?= e(disputeOutcomeLabel($s['dispute_outcome'])) ?><?php endif; ?>
        · <a href="dispute_detail.php?id=<?= (int)$s['dispute_id'] ?>" style="text-decoration:underline;">Lihat detail &amp; tanggapi</a>
        <?php if ($dRunning && !empty($s['dispute_deadline'])): ?>
          <br><span style="font-size:12px;">Deadline tanggapan: <?= e(date('d M Y H:i', strtotime($s['dispute_deadline']))) ?></span>
        <?php endif; ?>
      </div>
    <?php elseif ($s['status'] === 'completed'): ?>
      <?php $disputeBase = $s['completed_at'] ?? $s['created_at']; ?>
      <?php $disputeOpen = $disputeBase && (time() - strtotime($disputeBase) <= DISPUTE_WINDOW_HOURS * 3600); ?>
      <?php if ($disputeOpen): ?>
        <div class="form-card" style="margin-top:-8px;margin-bottom:20px;">
          <button class="btn btn-ghost btn-sm" type="button" onclick="var f=this.nextElementSibling;f.style.display=f.style.display==='none'?'block':'none';">⚖️ Buka Sengketa Penjual</button>
          <form method="post" action="dispute.php" enctype="multipart/form-data" style="display:none;margin-top:12px;" onsubmit="return confirm('Buka sengketa ini? Admin akan memeriksa.');">
            <?= csrfField() ?>
            <input type="hidden" name="transaction_id" value="<?= (int)$s['id'] ?>">
            <input type="hidden" name="return_to" value="my_sales">
            <div class="field">
              <label>Kategori *</label>
              <select name="category" required>
                <option value="">— Pilih —</option>
                <?php foreach (SELLER_DISPUTE_CATEGORIES as $c): ?>
                  <option value="<?= e($c) ?>"><?= e($c) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label>Keterangan (maks 1000 karakter)</label>
              <textarea name="detail" maxlength="1000" placeholder="Contoh: pembeli belum membayar, bukti transfer tidak valid..."></textarea>
            </div>
            <div class="field">
              <label>Bukti (opsional)</label>
              <input type="file" name="proof" accept="image/png,image/jpeg,image/webp,application/pdf">
            </div>
            <button class="btn btn-danger btn-sm" type="submit">Kirim Sengketa ke Admin</button>
          </form>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  <?php endforeach; ?>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
