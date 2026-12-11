<?php
require 'config/database.php';
require 'includes/functions.php';

$base = '';
requireLogin($base);

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM listings WHERE id = ?");
$stmt->execute([$id]);
$listing = $stmt->fetch();

if (!$listing || ((int)$listing['seller_id'] !== (int)$_SESSION['user_id'] && !isAdmin())) {
    $_SESSION['flash_error'] = 'Listing tidak ditemukan atau bukan milikmu.';
    header('Location: my_listings.php');
    exit;
}

ensureModerationColumns($pdo);
ensureCredentialColumns($pdo);
ensureGenreColumn($pdo);
if (($listing['status'] ?? '') === 'removed' && !isAdmin()) {
    $_SESSION['flash_error'] = 'Listing ini dihapus admin karena: ' . ($listing['removed_reason'] ?? 'melanggar peraturan') . '. Tidak bisa diedit — pasang ulang yang sesuai aturan.';
    header('Location: my_listings.php');
    exit;
}

$pageTitle = 'Edit Listing - SwiftStore';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Sesi form kedaluwarsa, silakan coba lagi.';
    } else {
        $game = trim($_POST['game'] ?? '');
        $genre = trim($_POST['genre'] ?? '');
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $price = (int)($_POST['price'] ?? 0);
        $phone = trim($_POST['phone'] ?? '');
        $accountEmail = trim($_POST['account_email'] ?? '');
        $accountPassword = trim($_POST['account_password'] ?? '');
        $accountNote = trim($_POST['account_note'] ?? '');

        if (!isValidGame($pdo, $game)) {
            $error = 'Pilih game yang valid.';
        } elseif (!isValidGenre($pdo, $genre)) {
            $error = 'Pilih genre yang valid (wajib).';
        } elseif (mb_strlen($title) < 4 || mb_strlen($title) > 150) {
            $error = 'Judul listing harus 4–150 karakter.';
        } elseif (mb_strlen($description) < 10) {
            $error = 'Deskripsi minimal 10 karakter.';
        } elseif ($price <= 0 || $price > 999999999999) {
            $error = 'Masukkan harga yang valid (maksimal Rp999.999.999.999).';
        } elseif (mb_strlen($phone) < 8 || mb_strlen($phone) > 20) {
            $error = 'Nomor WhatsApp harus 8–20 karakter.';
        } elseif (mb_strlen($accountEmail) < 3 || mb_strlen($accountEmail) > 100) {
            $error = 'Isi email/username akun game yang diserahkan ke pembeli (maks 100 karakter).';
        } elseif (mb_strlen($accountPassword) < 1 || mb_strlen($accountPassword) > 100) {
            $error = 'Isi password akun game yang diserahkan ke pembeli (maks 100 karakter).';
        } elseif (mb_strlen($accountNote) > 500) {
            $error = 'Catatan serah terima maksimal 500 karakter.';
        } elseif (($listing['status'] ?? 'active') !== 'active' && !isAdmin()
            && $price !== (int)$listing['price']) {
            // Kunci harga selama dipesan/terjual agar pembeli tidak dirugikan.
            $error = 'Harga dikunci karena listing sedang dipesan/terjual (anti bait-and-switch). Batalkan pesanan dulu bila ingin mengubahnya.';
        } elseif (($listing['status'] ?? 'active') !== 'active' && !isAdmin()
            && ($accountEmail !== ($listing['account_email'] ?? '') || $accountPassword !== ($listing['account_password'] ?? '') || $accountNote !== ($listing['account_note'] ?? ''))) {
            // Kunci anti bait-and-switch: kredensial tidak boleh diganti saat ada pesanan / sudah terjual.
            $error = 'Kredensial dikunci karena listing sedang dipesan/terjual (anti bait-and-switch). Batalkan pesanan dulu bila ingin mengubahnya.';
        } else {
            $existing = listingPhotos($pdo, $id);
            // Foto yang dicentang hapus.
            $dropIds = array_map('intval', (array)($_POST['drop_photos'] ?? []));
            $kept = array_values(array_filter($existing, function ($p) use ($dropIds) {
                return !in_array((int)$p['id'], $dropIds, true);
            }));

            [$newPhotos, $uploadError] = uploadMultiplePhotos($_FILES['photos'] ?? null);
            if ($uploadError) {
                foreach ($newPhotos as $f) deletePhotoFile($f);
                $error = $uploadError;
            } else {
                $total = count($kept) + count($newPhotos);
                if ($total < PHOTOS_MIN) {
                    foreach ($newPhotos as $f) deletePhotoFile($f);
                    $error = 'Minimal ' . PHOTOS_MIN . ' foto per listing (sekarang tinggal ' . $total . '). Tambah lagi atau batalkan hapus.';
                } elseif ($total > PHOTOS_MAX) {
                    foreach ($newPhotos as $f) deletePhotoFile($f);
                    $error = 'Maksimal ' . PHOTOS_MAX . ' foto per listing (sekarang jadi ' . $total . ').';
                } else {
                    // Semua perubahan DB (hapus foto, tambah foto, update listing)
                    // harus atomik. File lama baru dihapus setelah commit sukses.
                    $droppedFiles = [];
                    try {
                        $pdo->beginTransaction();
                        // Hapus yang dicentang.
                        $del = $pdo->prepare("DELETE FROM listing_photos WHERE id = ? AND listing_id = ?");
                        foreach ($existing as $p) {
                            if (in_array((int)$p['id'], $dropIds, true)) {
                                $del->execute([(int)$p['id'], $id]);
                                $droppedFiles[] = $p['photo'];
                            }
                        }
                        // Tambah yang baru di urutan belakang.
                        $maxSort = 0;
                        foreach ($kept as $p) $maxSort = max($maxSort, (int)$p['sort_order']);
                        $pi = $pdo->prepare("INSERT INTO listing_photos (listing_id, photo, sort_order) VALUES (?, ?, ?)");
                        foreach ($newPhotos as $fn) {
                            $maxSort++;
                            $pi->execute([$id, $fn, $maxSort]);
                        }
                        syncCoverPhoto($pdo, $id);
                        $upd = $pdo->prepare("UPDATE listings SET game=?, genre=?, title=?, description=?, price=?, phone=?, account_email=?, account_password=?, account_note=? WHERE id=?");
                        $upd->execute([$game, $genre, $title, $description, $price, $phone, $accountEmail, $accountPassword, ($accountNote !== '' ? $accountNote : null), $id]);
                        $pdo->commit();
                    } catch (Exception $e) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        foreach ($newPhotos as $f) deletePhotoFile($f);
                        $error = 'Gagal menyimpan perubahan. Periksa kembali data (judul/harga/nomor) lalu coba lagi.';
                    }
                    if (!$error) {
                        foreach ($droppedFiles as $f) deletePhotoFile($f);
                        $_SESSION['flash_success'] = 'Listing berhasil diperbarui (' . $total . ' foto).';
                        header('Location: my_listings.php');
                        exit;
                    }
                }
            }
        }
    }
    // keep edited values in $listing for redisplay on error
    $listing = array_merge($listing, $_POST);
}

$gallery = listingPhotos($pdo, $id);
$gamesList = getGames($pdo);
$genresList = getGenres($pdo);
$credLocked = (($listing['status'] ?? 'active') !== 'active' && !isAdmin());

require 'includes/header.php';
?>

<div class="form-card wide">
  <h2>Edit Listing</h2>
  <p class="sub">Perbarui detail akun yang kamu jual.</p>

  <?php if ($error): ?><div class="flash flash-err"><?= e($error) ?></div><?php endif; ?>

  <form method="post" enctype="multipart/form-data">
    <?= csrfField() ?>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
    <div class="field">
      <label>Foto Akun (minimal <?= PHOTOS_MIN ?>, maksimal <?= PHOTOS_MAX ?> — sekarang <?= count($gallery) ?>)</label>
      <?php if (!empty($gallery)): ?>
        <div class="edit-gallery">
          <?php foreach ($gallery as $g): ?>
            <label class="edit-thumb">
              <img src="assets/uploads/<?= e($g['photo']) ?>">
              <span><input type="checkbox" name="drop_photos[]" value="<?= (int)$g['id'] ?>"> hapus</span>
            </label>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <input type="file" name="photos[]" accept="image/png,image/jpeg,image/webp" multiple>
      <p class="field-hint">Centang "hapus" untuk membuang foto, atau pilih file untuk tambah. Total akhir harus <?= PHOTOS_MIN ?>–<?= PHOTOS_MAX ?> foto.</p>
    </div>
    <div class="field">
      <label>Game</label>
      <select name="game" required>
        <?php foreach ($gamesList as $g): ?>
          <option value="<?= e($g) ?>" <?= ($listing['game'] === $g) ? 'selected' : '' ?>><?= e($g) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label>Genre Game <span style="color:var(--danger);">*</span></label>
      <select name="genre" required>
        <option value="">— Pilih genre —</option>
        <?php foreach ($genresList as $gr): ?>
          <option value="<?= e($gr) ?>" <?= (($listing['genre'] ?? '') === $gr) ? 'selected' : '' ?>><?= e($gr) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label>Judul Listing</label>
      <input type="text" name="title" maxlength="150" value="<?= e($listing['title']) ?>" required>
    </div>
    <div class="field">
      <label>Deskripsi Lengkap</label>
      <textarea name="description" required><?= e($listing['description']) ?></textarea>
    </div>
    <div class="field">
      <label>Harga (Rp)</label>
      <input type="number" name="price" min="1" max="999999999999" value="<?= e($listing['price']) ?>" required <?= $credLocked ? 'readonly' : '' ?>>
    </div>
    <div class="field">
      <label>Nomor WhatsApp</label>
      <input type="tel" name="phone" maxlength="20" value="<?= e($listing['phone']) ?>" required>
    </div>
    <?php if ($credLocked): ?>
      <div class="flash flash-err">🔒 Harga dan kredensial dikunci karena listing sedang dipesan/terjual (anti bait-and-switch).</div>
    <?php endif; ?>
    <div class="field">
      <label>Email / Username akun game <span style="color:var(--danger);">*</span></label>
      <input type="text" name="account_email" maxlength="100" value="<?= e($listing['account_email'] ?? '') ?>" required <?= $credLocked ? 'readonly' : '' ?>>
      <p class="field-hint">Hanya dibuka ke pembeli setelah pembayaran terverifikasi + ke admin.</p>
    </div>
    <div class="field">
      <label>Password akun game <span style="color:var(--danger);">*</span></label>
      <input type="text" name="account_password" maxlength="100" value="<?= e($listing['account_password'] ?? '') ?>" required <?= $credLocked ? 'readonly' : '' ?>>
    </div>
    <div class="field">
      <label>Catatan serah terima (opsional, maks 500 karakter)</label>
      <textarea name="account_note" maxlength="500" <?= $credLocked ? 'readonly' : '' ?>><?= e($listing['account_note'] ?? '') ?></textarea>
    </div>
    <button class="btn btn-primary btn-block" type="submit">Simpan Perubahan</button>
  </form>
</div>

<?php require 'includes/footer.php'; ?>
