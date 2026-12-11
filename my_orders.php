<?php
require 'config/database.php';
require 'includes/functions.php';

$base = '';
requireLogin($base);
releaseExpiredOrders($pdo);
ensurePaymentColumns($pdo);
ensureTrustTables($pdo);

$pageTitle = 'Pesanan Saya - SwiftStore';

// Pesanan yang saya buat sebagai pembeli (yang sudah saya hapus tidak ditampilkan).
$stmt = $pdo->prepare("SELECT transactions.*, listings.title, listings.game, listings.price AS listing_price, listings.status AS listing_status, listings.photo, listings.account_email, listings.account_password, listings.account_note, users.username AS seller_username,
                        disputes.id AS dispute_id, disputes.status AS dispute_status, disputes.outcome AS dispute_outcome,
                        disputes.response_deadline AS dispute_deadline,
                        reviews.id AS review_id
                        FROM transactions
                        JOIN listings ON listings.id = transactions.listing_id
                        JOIN users ON users.id = transactions.seller_id
                        LEFT JOIN disputes ON disputes.transaction_id = transactions.id
                        LEFT JOIN reviews ON reviews.transaction_id = transactions.id
                        WHERE transactions.buyer_id = ? AND transactions.buyer_deleted = 0
                        ORDER BY transactions.created_at DESC");
$stmt->execute([$_SESSION['user_id']]);
$orders = $stmt->fetchAll();

// Hitung yang Dibatalkan untuk tombol hapus semua.
$cancelledCount = 0;
$orderStat = ['pending' => 0, 'completed' => 0, 'cancelled' => 0];
foreach ($orders as $o) {
    if ($o['status'] === 'cancelled') $cancelledCount++;
    if (isset($orderStat[$o['status']])) $orderStat[$o['status']]++;
}

require 'includes/header.php';
?>

<div class="dash-header">
  <div>
    <p class="section-sub">Pantau pesananmu: Menunggu penjual oke, Selesai, atau Dibatalkan</p>
  </div>
  <div class="listing-actions">
    <?php if ($cancelledCount > 0): ?>
      <form class="inline-form" method="post" action="delete_order.php" onsubmit="return confirm('Hapus semua (<?= (int)$cancelledCount ?>) riwayat Dibatalkan? Yang Menunggu dan Selesai tidak ikut terhapus.');">
        <?= csrfField() ?>
        <input type="hidden" name="scope" value="buyer">
        <input type="hidden" name="all" value="cancelled">
        <button class="btn btn-ghost btn-sm" type="submit">Hapus semua Dibatalkan (<?= (int)$cancelledCount ?>)</button>
      </form>
    <?php endif; ?>
    <a class="btn btn-primary" href="index.php">+ Cari Akun Lagi</a>
  </div>
</div>

<div class="stat-row">
  <div class="stat-card"><b><?= (int)$orderStat['pending'] ?></b><span>Menunggu</span></div>
  <div class="stat-card"><b><?= (int)$orderStat['completed'] ?></b><span>Selesai</span></div>
  <div class="stat-card"><b><?= (int)$orderStat['cancelled'] ?></b><span>Dibatalkan</span></div>
</div>

<?php if (empty($orders)): ?>
  <div class="empty-state">
    <h3>Belum ada pesanan</h3>
    <p>Klik Beli Sekarang di listing orang lain, pesananmu akan muncul di sini dengan status Menunggu.</p>
  </div>
<?php else: ?>
  <?php foreach ($orders as $o): ?>
    <div class="listing-row">
      <?php if ($o['photo']): ?>
        <img src="assets/uploads/<?= e($o['photo']) ?>">
      <?php else: ?>
        <div class="ph-empty"></div>
      <?php endif; ?>
      <div class="listing-info">
        <div class="t"><?= e($o['title']) ?></div>
        <div class="m"><?= e($o['game']) ?> &middot; <?= rupiah($o['price']) ?> &middot; penjual <b><?= e($o['seller_username']) ?></b> &middot;
          <?php if ($o['status'] === 'pending'): ?>
            <span class="status-chip status-pending">Menunggu</span>
            <?php $rem = bookingRemainingText($o['expires_at'] ?? null, $o['created_at'] ?? null); ?>
            <?php if ($rem): ?><span class="status-chip status-pending"><?= e($rem) ?></span><?php endif; ?>
            <?php if (!empty($o['payment_proof'])): ?>
              <br><span style="font-size:13px;">✅ Bukti pembayaran terkirim — menunggu verifikasi penjual.</span>
              <a class="proof-view" href="<?= e(paymentProofUrl($o['payment_proof'])) ?>" style="text-decoration:underline;font-size:13px;">Lihat</a>
            <?php else: ?>
              <br><span style="font-size:13px;">⚠️ Belum ada bukti pembayaran — upload di bawah agar penjual memverifikasi.</span>
            <?php endif; ?>
          <?php elseif ($o['status'] === 'completed'): ?>
            <span class="status-chip status-sold">Selesai</span>
            <br><span style="font-size:13px;">🔑 Data login akun dibuka di bawah — segera amankan &amp; ganti passwordnya.</span>
          <?php else: ?>
            <span class="status-chip status-removed">Dibatalkan</span>
          <?php endif; ?>
        </div>
      </div>
      <div class="listing-actions">
        <a class="btn btn-ghost btn-sm" href="listing.php?id=<?= (int)$o['listing_id'] ?>">Lihat</a>
        <?php if ($o['status'] === 'pending'): ?>
          <form class="inline-form" method="post" action="upload_proof.php" enctype="multipart/form-data" onsubmit="return confirm('Kirim bukti pembayaran ini?');">
            <?= csrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$o['listing_id'] ?>">
            <input type="file" name="proof" accept="image/png,image/jpeg,image/webp" required style="max-width:190px;">
            <button class="btn btn-primary btn-sm" type="submit"><?= !empty($o['payment_proof']) ? 'Ganti Bukti' : 'Upload Bukti Bayar' ?></button>
          </form>
          <form class="inline-form" method="post" action="cancel_order.php" onsubmit="return confirm('Batalkan pesanan ini?');">
            <?= csrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$o['listing_id'] ?>">
            <button class="btn btn-ghost btn-sm" type="submit">Batalkan</button>
          </form>
        <?php else: ?>
          <form class="inline-form" method="post" action="delete_order.php" onsubmit="return confirm('Hapus riwayat ini dari Pesanan Saya? Listingnya tidak ikut terhapus.');">
            <?= csrfField() ?>
            <input type="hidden" name="scope" value="buyer">
            <input type="hidden" name="trx_id" value="<?= (int)$o['id'] ?>">
            <button class="btn btn-danger btn-sm" type="submit">Hapus</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
    <?php if ($o['status'] === 'completed' && !empty($o['account_email'])): ?>
      <div class="flash flash-ok" style="margin-top:-8px;">🔑 <b>Data login akunmu:</b> Email/Username: <b><?= e($o['account_email']) ?></b> &middot; Password: <b><?= e($o['account_password'] ?? '-') ?></b><?php if (!empty($o['account_note'])): ?><br>📝 <?= e($o['account_note']) ?><?php endif; ?><br><span style="font-size:12px;">Segera login &amp; ganti passwordnya. Jangan bagikan ke siapa pun.</span></div>
    <?php endif; ?>
    <?php if ($o['status'] === 'completed'): ?>
      <?php $disputeBase = $o['completed_at'] ?? $o['created_at']; ?>
      <?php $disputeOpen = $disputeBase && (time() - strtotime($disputeBase) <= DISPUTE_WINDOW_HOURS * 3600); ?>
      <?php if (!empty($o['dispute_id'])): ?>
        <?php $dRunning = disputeIsRunning($o['dispute_status']); ?>
        <div class="flash <?= $dRunning ? 'flash-err' : 'flash-ok' ?>" style="margin-top:-8px;">
          ⚖️ Sengketa: <b><?= e(disputeStatusLabel($o['dispute_status'])) ?></b>
          <?php if (!empty($o['dispute_outcome'])): ?> — <?= e(disputeOutcomeLabel($o['dispute_outcome'])) ?><?php endif; ?>
          · <a href="dispute_detail.php?id=<?= (int)$o['dispute_id'] ?>" style="text-decoration:underline;">Lihat detail &amp; bukti</a>
          <?php if ($dRunning && !empty($o['dispute_deadline'])): ?>
            <br><span style="font-size:12px;">Deadline tanggapan: <?= e(date('d M Y H:i', strtotime($o['dispute_deadline']))) ?></span>
          <?php endif; ?>
        </div>
      <?php elseif ($disputeOpen): ?>
        <div class="form-card" style="margin-top:-8px;margin-bottom:20px;">
          <button class="btn btn-ghost btn-sm" type="button" onclick="var f=this.nextElementSibling;f.style.display=f.style.display==='none'?'block':'none';">⚖️ Komplain (password salah / akun bermasalah)</button>
          <form method="post" action="dispute.php" enctype="multipart/form-data" style="display:none;margin-top:12px;" onsubmit="return confirm('Buka sengketa ini? Admin akan memeriksa.');">
            <?= csrfField() ?>
            <input type="hidden" name="transaction_id" value="<?= (int)$o['id'] ?>">
            <input type="hidden" name="return_to" value="my_orders">
            <div class="field">
              <label>Kategori *</label>
              <select name="category" required>
                <option value="">— Pilih —</option>
                <?php foreach (DISPUTE_CATEGORIES as $c): ?>
                  <option value="<?= e($c) ?>"><?= e($c) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label>Keterangan (maks 1000 karakter)</label>
              <textarea name="detail" maxlength="1000" placeholder="Contoh: password salah, screenshot gagal login terlampir..."></textarea>
            </div>
            <div class="field">
              <label>Bukti (opsional: screenshot gagal login)</label>
              <input type="file" name="proof" accept="image/png,image/jpeg,image/webp,application/pdf">
            </div>
            <button class="btn btn-danger btn-sm" type="submit">Kirim Sengketa ke Admin</button>
          </form>
        </div>
      <?php endif; ?>
      <?php if (empty($o['review_id'])): ?>
        <div class="form-card" style="margin-top:-8px;margin-bottom:20px;">
          <form method="post" action="rate.php" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
            <?= csrfField() ?>
            <input type="hidden" name="transaction_id" value="<?= (int)$o['id'] ?>">
            <b style="font-size:13px;">⭐ Nilai penjual:</b>
            <select class="filter" name="rating" required style="max-width:110px;min-width:110px;">
              <option value="">—</option>
              <option value="5">5 ★</option>
              <option value="4">4 ★</option>
              <option value="3">3 ★</option>
              <option value="2">2 ★</option>
              <option value="1">1 ★</option>
            </select>
            <input class="filter" type="text" name="comment" maxlength="300" placeholder="Komentar (opsional)" style="flex:1;min-width:160px;max-width:none;">
            <button class="btn btn-ghost btn-sm" type="submit">Kirim</button>
          </form>
        </div>
      <?php else: ?>
        <p class="section-sub" style="margin-top:-8px;">✅ Kamu sudah memberi ulasan untuk transaksi ini. Terima kasih!</p>
      <?php endif; ?>
    <?php endif; ?>
  <?php endforeach; ?>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
