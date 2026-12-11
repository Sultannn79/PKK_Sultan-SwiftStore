<?php
require 'config/database.php';
require 'includes/functions.php';

$base = '';
releaseExpiredOrders($pdo);
ensureModerationColumns($pdo);
ensureCredentialColumns($pdo);
ensurePaymentColumns($pdo);
ensureGenreColumn($pdo);
$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT listings.*, users.username AS seller_username, users.phone AS seller_profile_phone, users.suspended AS seller_suspended
                        FROM listings JOIN users ON users.id = listings.seller_id
                        WHERE listings.id = ?");
$stmt->execute([$id]);
$l = $stmt->fetch();

if (!$l) {
    $_SESSION['flash_error'] = 'Listing tidak ditemukan.';
    header('Location: index.php');
    exit;
}

// Listing yang dihapus admin: hanya pemilik & admin yang boleh lihat (dengan notifikasi alasan).
// Pengunjung lain / pembeli dianggap tidak ada.
$isOwnerEarly = isLoggedIn() && (int)$_SESSION['user_id'] === (int)$l['seller_id'];
if (($l['status'] ?? '') === 'removed' && !$isOwnerEarly && !isAdmin()) {
    $_SESSION['flash_error'] = 'Listing tidak ditemukan.';
    header('Location: index.php');
    exit;
}

// Penjual yang disuspend: listing tidak boleh tampil/dibeli publik.
if ((int)($l['seller_suspended'] ?? 0) === 1 && !$isOwnerEarly && !isAdmin()) {
    $_SESSION['flash_error'] = 'Listing tidak tersedia karena penjual sedang disuspend.';
    header('Location: index.php');
    exit;
}

$pageTitle = $l['title'] . ' - SwiftStore';
$isOwner = isLoggedIn() && (int)$_SESSION['user_id'] === (int)$l['seller_id'];
$trxStats = listingTransactionStats($pdo, $id);
// Hapus permanen hanya aman kalau belum ada riwayat transaksi sama sekali.
$canDeleteListing = ($trxStats['total'] === 0 && in_array($l['status'], ['active', 'removed'], true));
$canEditListing = ($l['status'] !== 'removed' && !($l['status'] === 'sold' && $trxStats['completed'] > 0));
$justBought = isset($_GET['bought']); // link lama, tetap didukung
$justOrdered = isset($_GET['ordered']);

// Ambil pesanan pending (kalau ada) untuk ditampilkan siapa pemesannya.
$pendingTrx = null;
if ($l['status'] === 'pending') {
    $tstmt = $pdo->prepare("SELECT transactions.*, users.username AS buyer_username
                            FROM transactions JOIN users ON users.id = transactions.buyer_id
                            WHERE transactions.listing_id = ? AND transactions.status = 'pending'
                            ORDER BY transactions.created_at DESC LIMIT 1");
    $tstmt->execute([$id]);
    $pendingTrx = $tstmt->fetch();
}
$isBuyer = $pendingTrx && isLoggedIn() && (int)$_SESSION['user_id'] === (int)$pendingTrx['buyer_id'];
$remaining = $pendingTrx ? bookingRemainingText($pendingTrx['expires_at'] ?? null, $pendingTrx['created_at'] ?? null) : null;

// Transaksi SELESAI milik pembeli yang sedang login (syarat membuka kredensial).
$myCompletedTrx = null;
if (isLoggedIn() && !$isOwner && $l['status'] === 'sold') {
    $myCompletedTrx = getCompletedTransaction($pdo, $id, (int)$_SESSION['user_id']);
}
$isCompletedBuyer = (bool)$myCompletedTrx;

// Reputasi penjual + sengketa terbuka untuk listing ini (anti-palsu).
$sellerRep = getSellerReputation($pdo, (int)$l['seller_id']);
$openDispute = null;
try {
    ensureTrustTables($pdo);
    $dstmt = $pdo->prepare("SELECT disputes.*, users.username AS opener_username FROM disputes JOIN users ON users.id = disputes.opened_by WHERE disputes.listing_id = ? AND disputes.status = 'open' ORDER BY disputes.created_at DESC LIMIT 1");
    $dstmt->execute([$id]);
    $openDispute = $dstmt->fetch() ?: null;
} catch (Exception $e) {}

// Galeri foto (bisa digeser). Fallback ke foto sampul lama bila galeri kosong.
$gallery = listingPhotos($pdo, $id);
if (empty($gallery) && !empty($l['photo'])) {
    $gallery = [['photo' => $l['photo']]];
}

// Untuk aturan maks 1: cek apakah pembeli ini punya pesanan Menunggu di listing LAIN.
$myOtherBooking = null;
if (isLoggedIn() && !isAdmin() && !$isOwner && !$isBuyer && $l['status'] === 'active') {
    $bstmt = $pdo->prepare("SELECT transactions.*, listings.title AS other_title
                            FROM transactions JOIN listings ON listings.id = transactions.listing_id
                            WHERE transactions.buyer_id = ? AND transactions.status = 'pending' LIMIT 1");
    $bstmt->execute([(int)$_SESSION['user_id']]);
    $myOtherBooking = $bstmt->fetch();
}

// Status laporan user ini untuk postingan ini (agar tidak spam lapor berkali-kali).
$alreadyReported = false;
if (isLoggedIn() && !isAdmin() && !$isOwner) {
    $alreadyReported = hasPendingReport($pdo, $id, (int)$_SESSION['user_id']);
}

require 'includes/header.php';
?>

<div class="detail-wrap">
  <?php if (!empty($gallery)): ?>
    <div class="slider" id="photoSlider">
      <div class="slides">
        <?php foreach ($gallery as $gi => $gp): ?>
          <img class="slide<?= $gi === 0 ? ' on' : '' ?>" src="assets/uploads/<?= e($gp['photo']) ?>" alt="Foto <?= $gi + 1 ?>">
        <?php endforeach; ?>
      </div>
      <?php if (count($gallery) > 1): ?>
        <button type="button" class="slide-btn prev" aria-label="Sebelumnya">&#10094;</button>
        <button type="button" class="slide-btn next" aria-label="Berikutnya">&#10095;</button>
        <div class="dots">
          <?php foreach ($gallery as $gi => $gp): ?>
            <button type="button" class="dot<?= $gi === 0 ? ' on' : '' ?>" data-i="<?= $gi ?>" aria-label="Foto <?= $gi + 1 ?>"></button>
          <?php endforeach; ?>
        </div>
        <div class="counter"><span id="slideNum">1</span>/<?= count($gallery) ?></div>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="detail-photo-empty">Tanpa foto</div>
  <?php endif; ?>

  <div class="detail-meta">
    <span class="card-game"><?= e($l['game']) ?></span>
    <?php if (!empty($l['genre'])): ?><span class="card-game"><?= e($l['genre']) ?></span><?php endif; ?>
    <span class="status-chip status-<?= e($l['status']) ?>"><?= statusLabel($l['status']) ?></span>
  </div>
  <h1><?= e($l['title']) ?></h1>
  <div class="detail-price"><?= rupiah($l['price']) ?></div>
  <div class="detail-desc"><?= nl2br(e($l['description'])) ?></div>

  <?php if ($justBought): ?>
    <div class="flash flash-ok">Pembelian dicatat! Hubungi penjual lewat WhatsApp di bawah untuk menyelesaikan transaksi.</div>
  <?php endif; ?>
  <?php if ($justOrdered): ?>
    <div class="flash flash-ok">Pesanan dicatat! Status: <b>Menunggu penjual oke</b>. Hubungi penjual lewat WhatsApp di bawah selagi menunggu konfirmasi.</div>
  <?php endif; ?>
  <?php if ($l['status'] === 'pending'): ?>
    <div class="flash flash-ok">Status: <b>Menunggu penjual oke</b><?php if ($pendingTrx): ?> — dipesan oleh <b><?= e($pendingTrx['buyer_username']) ?></b><?php endif; ?><?php if ($remaining): ?> (<?= e($remaining) ?>, otomatis batal kalau lewat 12 jam)<?php endif; ?>.<?php if ($pendingTrx && !empty($pendingTrx['payment_proof']) && ($isOwner || isAdmin())): ?> Bukti pembayaran: <a class="proof-view" href="<?= e(paymentProofUrl($pendingTrx['payment_proof'])) ?>" style="text-decoration:underline;">🧾 lihat bukti</a> — periksa lalu tekan Konfirmasi Pembayaran.<?php else: ?> Pembeli perlu mengupload bukti pembayaran dulu, penjual lalu verifikasi.<?php endif; ?></div>
  <?php endif; ?>
  <?php if ($l['status'] === 'removed'): ?>
    <div class="flash flash-err">⛔ Listing ini <b>dihapus admin karena melanggar peraturan</b>: <b><?= e($l['removed_reason'] ?? 'Melanggar ketentuan') ?></b><?php if (!empty($l['removed_at'])): ?> (<?= e(date('d M Y H:i', strtotime($l['removed_at']))) ?>)<?php endif; ?>. Listing disembunyikan dari publik.</div>
  <?php endif; ?>
  <?php if ($l['status'] === 'sold' && !empty($l['account_email']) && ($isCompletedBuyer || $isOwner || isAdmin())): ?>
    <div class="flash flash-ok">🔑 <b>Data login akun game:</b> Email/Username: <b><?= e($l['account_email']) ?></b> &middot; Password: <b><?= e($l['account_password'] ?? '-') ?></b><?php if (!empty($l['account_note'])): ?><br>📝 <?= e($l['account_note']) ?><?php endif; ?><?php if ($isCompletedBuyer): ?><br><span style="font-size:12px;">Segera login &amp; ganti passwordnya. Jangan bagikan ke siapa pun.</span><?php elseif (isAdmin() && !$isOwner): ?><br><span style="font-size:12px;">Terlihat karena kamu admin (untuk sengketa). Tidak tampil di publik.</span><?php endif; ?></div>
  <?php endif; ?>

  <?php if ($openDispute && ($isOwner || $isCompletedBuyer || $isBuyer || isAdmin())): ?>
    <div class="flash flash-err">⚖️ <b>Sengketa terbuka</b> (<?= e($openDispute['category']) ?> oleh <?= e($openDispute['opener_username']) ?>) — menunggu putusan admin. Pantau di Pesanan/Penjualan Saya.</div>
  <?php endif; ?>

  <div class="detail-seller">
    <div><span>Dijual oleh</span><br><b><?= e($l['seller_username']) ?></b><br><span style="font-size:12px;"><?php if ($sellerRep['avg'] !== null): ?>⭐ <?= $sellerRep['avg'] ?> (<?= (int)$sellerRep['count'] ?> ulasan)<?php else: ?>Belum ada ulasan<?php endif; ?> &middot; <?= (int)$sellerRep['sold'] ?> penjualan sukses</span></div>
    <?php if (isLoggedIn()): ?>
      <a class="btn btn-primary btn-sm" target="_blank" rel="noopener"
         href="<?= e(waLink($l['phone'], 'Halo, saya tertarik dengan akun "' . $l['title'] . '" di SwiftStore.')) ?>">
        Hubungi via WhatsApp
      </a>
    <?php else: ?>
      <a class="btn btn-primary btn-sm" href="login.php">Masuk untuk Hubungi</a>
    <?php endif; ?>
  </div>

  <div class="detail-actions">
    <?php if ($isOwner && $l['status'] === 'removed'): ?>
      <?php if ($canDeleteListing): ?>
        <form class="inline-form" method="post" action="delete_listing.php" onsubmit="return confirm('Hapus permanen listing yang sudah dihapus admin ini?');">
          <?= csrfField() ?>
          <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
          <button class="btn btn-danger btn-sm" type="submit">Hapus Permanen</button>
        </form>
      <?php else: ?>
        <span class="status-chip status-pending">Punya riwayat transaksi — hapus permanen dikunci</span>
      <?php endif; ?>
      <a class="btn btn-ghost btn-sm" href="my_listings.php">Kembali ke Listing Saya</a>
    <?php elseif ($isOwner): ?>
      <?php if ($l['status'] === 'active'): ?>
        <form class="inline-form" method="post" action="toggle_status.php">
          <?= csrfField() ?>
          <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
          <input type="hidden" name="to" value="sold">
          <button class="btn btn-ghost btn-sm" type="submit">Tandai Terjual</button>
        </form>
      <?php elseif ($l['status'] === 'pending'): ?>
        <?php if ($pendingTrx && !empty($pendingTrx['payment_proof'])): ?>
          <a class="btn btn-ghost btn-sm proof-view" href="<?= e(paymentProofUrl($pendingTrx['payment_proof'])) ?>">🧾 Lihat Bukti Bayar</a>
          <form class="inline-form" method="post" action="confirm_sale.php" onsubmit="return confirm('Bukti SAH? Data login akun akan otomatis dibuka untuk pembeli.');">
            <?= csrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
            <button class="btn btn-primary btn-sm" type="submit">Konfirmasi Pembayaran</button>
          </form>
        <?php else: ?>
          <span class="status-chip status-pending">Menunggu bukti bayar pembeli</span>
        <?php endif; ?>
        <form class="inline-form" method="post" action="cancel_order.php" onsubmit="return confirm('Batalkan pesanan ini? Listing akan aktif lagi.');">
          <?= csrfField() ?>
          <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
          <button class="btn btn-ghost btn-sm" type="submit">Batalkan Pesanan</button>
        </form>
      <?php elseif ($trxStats['completed'] === 0): ?>
        <form class="inline-form" method="post" action="toggle_status.php">
          <?= csrfField() ?>
          <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
          <input type="hidden" name="to" value="active">
          <button class="btn btn-ghost btn-sm" type="submit">Aktifkan Lagi</button>
        </form>
      <?php else: ?>
        <span class="status-chip status-sold">Terjual via transaksi — tidak bisa diaktifkan lagi</span>
      <?php endif; ?>
      <?php if ($canEditListing): ?>
        <a class="btn btn-ghost btn-sm" href="edit_listing.php?id=<?= (int)$l['id'] ?>">Edit</a>
      <?php endif; ?>
      <?php if ($canDeleteListing): ?>
        <form class="inline-form" method="post" action="delete_listing.php" onsubmit="return confirm('Hapus listing ini secara permanen?');">
          <?= csrfField() ?>
          <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
          <button class="btn btn-danger btn-sm" type="submit">Hapus</button>
        </form>
      <?php endif; ?>
    <?php elseif ($isBuyer && $l['status'] === 'pending'): ?>
      <?php if ($remaining): ?><span class="status-chip status-pending"><?= e($remaining) ?></span><?php endif; ?>
      <?php if (!empty($pendingTrx['payment_proof'])): ?>
        <span class="status-chip status-pending">✅ Bukti terkirim — menunggu verifikasi penjual</span>
        <a class="btn btn-ghost btn-sm proof-view" href="<?= e(paymentProofUrl($pendingTrx['payment_proof'])) ?>">Lihat Bukti Saya</a>
      <?php endif; ?>
      <form class="inline-form" method="post" action="upload_proof.php" enctype="multipart/form-data" onsubmit="return confirm('Kirim bukti pembayaran ini?');">
        <?= csrfField() ?>
        <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
        <input type="file" name="proof" accept="image/png,image/jpeg,image/webp" required style="max-width:190px;">
        <button class="btn btn-primary btn-sm" type="submit"><?= !empty($pendingTrx['payment_proof']) ? 'Ganti Bukti' : 'Upload Bukti Bayar' ?></button>
      </form>
      <form class="inline-form" method="post" action="cancel_order.php" onsubmit="return confirm('Batalkan pesananmu? Listing akan tersedia lagi untuk orang lain.');">
        <?= csrfField() ?>
        <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
        <button class="btn btn-ghost btn-sm" type="submit">Batalkan Pesanan Saya</button>
      </form>
    <?php elseif ($isCompletedBuyer && $l['status'] === 'sold'): ?>
      <span class="status-chip status-sold">Selesai — data login ada di atas</span>
      <a class="btn btn-ghost btn-sm" href="my_orders.php">Lihat di Pesanan Saya</a>
    <?php elseif ($myOtherBooking && $l['status'] === 'active'): ?>
      <div class="flash flash-err">Kamu masih punya 1 pesanan Menunggu (<?= e($myOtherBooking['other_title'] ?? 'akun lain') ?>). <a href="my_orders.php" style="text-decoration:underline;">Selesaikan / batalkan dulu di Pesanan Saya</a> sebelum booking akun ini.</div>
    <?php elseif (isLoggedIn() && !isAdmin() && $l['status'] === 'active'): ?>
      <form class="inline-form" method="post" action="buy.php" onsubmit="return confirm('Pesan akun ini? Status jadi Menunggu penjual oke, lalu hubungi penjual lewat WhatsApp.');">
        <?= csrfField() ?>
        <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
        <button class="btn btn-primary" type="submit">Beli Sekarang</button>
      </form>
    <?php elseif ($l['status'] === 'pending'): ?>
      <span class="status-chip status-pending">Sedang dipesan — coba lagi nanti</span>
    <?php endif; ?>
    <?php if (isLoggedIn() && !isAdmin() && !$isOwner && $l['status'] !== 'removed'): ?>
      <?php if ($alreadyReported): ?>
        <span class="status-chip status-pending">⚑ Sudah dilaporkan — menunggu review admin</span>
        <a class="btn btn-ghost btn-sm" href="my_reports.php">Lihat Laporan Saya</a>
      <?php else: ?>
        <button class="btn btn-ghost btn-sm" type="button" id="reportToggle">⚑ Laporkan</button>
      <?php endif; ?>
    <?php elseif (!isLoggedIn() && $l['status'] !== 'removed'): ?>
      <a class="btn btn-ghost btn-sm" href="login.php" title="Masuk untuk melaporkan postingan ini">⚑ Laporkan</a>
    <?php endif; ?>
    <?php if (isAdmin() && !$isOwner && $l['status'] !== 'removed'): ?>
      <form class="inline-form" method="post" action="admin/delete_listing.php" onsubmit="return confirm('Tandai DIHAPUS karena melanggar? User akan melihat alasannya.');">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="remove">
        <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
        <select class="filter" name="reason" required style="max-width:220px;" title="Alasan yang dilihat user">
          <option value="">— Pilih alasan —</option>
          <?php foreach (REMOVED_REASONS as $r): ?>
            <option value="<?= e($r) ?>"><?= e($r) ?></option>
          <?php endforeach; ?>
        </select>
        <button class="btn btn-danger btn-sm" type="submit">Hapus Listing (Admin)</button>
      </form>
    <?php endif; ?>
  </div>

  <?php if (isLoggedIn() && !isAdmin() && !$isOwner && !$alreadyReported && $l['status'] !== 'removed'): ?>
    <div class="form-card" id="reportBox" style="display:none;margin-top:20px;">
      <h2 style="font-size:17px;">⚑ Laporkan Postingan</h2>
      <p class="sub">Pilih kategori alasan mengapa postingan ini kurang pantas. Laporan dikirim ke admin untuk direview.</p>
      <form method="post" action="report.php" onsubmit="return confirm('Kirim laporan ini ke admin?');">
        <?= csrfField() ?>
        <input type="hidden" name="listing_id" value="<?= (int)$l['id'] ?>">
        <div class="field">
          <label>Kategori Alasan *</label>
          <select name="category" required>
            <option value="">— Pilih kategori —</option>
            <?php foreach (REPORT_CATEGORIES as $c): ?>
              <option value="<?= e($c) ?>"><?= e($c) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label>Keterangan Tambahan (opsional, maks 500 karakter)</label>
          <textarea name="detail" maxlength="500" placeholder="Contoh: foto tidak sesuai dengan deskripsi, penjual meminta transfer di luar..."></textarea>
        </div>
        <button class="btn btn-danger btn-block" type="submit">Kirim Laporan ke Admin</button>
      </form>
    </div>
  <?php endif; ?>
</div>

<script>
(function () {
  var t = document.getElementById('reportToggle');
  var b = document.getElementById('reportBox');
  if (t && b) {
    t.addEventListener('click', function () {
      var show = b.style.display === 'none';
      b.style.display = show ? 'block' : 'none';
      if (show) b.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
    if (window.location.hash === '#reportBox') {
      b.style.display = 'block';
    }
  }
})();
(function () {
  var box = document.getElementById('photoSlider');
  if (!box) return;
  var slides = box.querySelectorAll('.slide');
  var dots = box.querySelectorAll('.dot');
  var num = document.getElementById('slideNum');
  if (slides.length < 2) return;
  var cur = 0, startX = 0;
  function go(i) {
    cur = (i + slides.length) % slides.length;
    slides.forEach(function (s, k) { s.classList.toggle('on', k === cur); });
    dots.forEach(function (d, k) { d.classList.toggle('on', k === cur); });
    if (num) num.textContent = cur + 1;
  }
  var prev = box.querySelector('.prev'), next = box.querySelector('.next');
  if (prev) prev.addEventListener('click', function () { go(cur - 1); });
  if (next) next.addEventListener('click', function () { go(cur + 1); });
  dots.forEach(function (d) {
    d.addEventListener('click', function () { go(parseInt(d.getAttribute('data-i'), 10)); });
  });
  // Geser pakai jari (sentuh) di HP.
  box.addEventListener('touchstart', function (ev) { startX = ev.touches[0].clientX; }, { passive: true });
  box.addEventListener('touchend', function (ev) {
    var dx = ev.changedTouches[0].clientX - startX;
    if (Math.abs(dx) > 40) go(cur + (dx < 0 ? 1 : -1));
  }, { passive: true });
})();
</script>

<?php require 'includes/footer.php'; ?>
