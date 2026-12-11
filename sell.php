<?php
require 'config/database.php';
require 'includes/functions.php';

$base = '';
requireLogin($base);
ensureTrustColumns($pdo);
requireEmailForTransaction($pdo, (int)$_SESSION['user_id']);
ensureCredentialColumns($pdo);
ensureGenreColumn($pdo);

$pageTitle = 'Jual Akun - SwiftStore';
$error = '';

// Prefill nomor WA dari profil user
$stmt = $pdo->prepare("SELECT phone FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$userPhone = $stmt->fetch()['phone'] ?? '';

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
        } else {
            [$photos, $uploadError] = uploadMultiplePhotos($_FILES['photos'] ?? null);
            if ($uploadError) {
                $error = $uploadError;
            } elseif (count($photos) < PHOTOS_MIN) {
                $error = 'Upload minimal ' . PHOTOS_MIN . ' foto (baru ' . count($photos) . ' dipilih).';
            } elseif (count($photos) > PHOTOS_MAX) {
                foreach ($photos as $f) deletePhotoFile($f);
                $error = 'Maksimal ' . PHOTOS_MAX . ' foto per listing.';
            } else {
                try {
                    $pdo->beginTransaction();
                    $ins = $pdo->prepare("INSERT INTO listings (seller_id, game, genre, title, description, price, phone, photo, status, account_email, account_password, account_note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, ?)");
                    $ins->execute([$_SESSION['user_id'], $game, $genre, $title, $description, $price, $phone, $photos[0], $accountEmail, $accountPassword, ($accountNote !== '' ? $accountNote : null)]);
                    $newId = (int)$pdo->lastInsertId();
                    $pi = $pdo->prepare("INSERT INTO listing_photos (listing_id, photo, sort_order) VALUES (?, ?, ?)");
                    foreach ($photos as $i => $fn) {
                        $pi->execute([$newId, $fn, $i]);
                    }
                    $pdo->commit();
                    $_SESSION['flash_success'] = 'Listing berhasil dipasang dengan ' . count($photos) . ' foto!';
                    header('Location: my_listings.php');
                    exit;
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    foreach ($photos as $f) deletePhotoFile($f);
                    $error = 'Gagal menyimpan listing. Periksa kembali data (judul/harga/nomor) lalu coba lagi.';
                }
            }
        }
    }
}

$gamesList = getGames($pdo);
$genresList = getGenres($pdo);

require 'includes/header.php';
?>

<div class="form-card wide">
  <h2>Jual Akun Game</h2>
  <p class="sub">Isi detail akun kamu selengkap dan sejujur mungkin.</p>

  <?php if ($error): ?><div class="flash flash-err"><?= e($error) ?></div><?php endif; ?>

  <form method="post" enctype="multipart/form-data">
    <?= csrfField() ?>
    <div class="field">
      <label>Foto Akun (minimal <?= PHOTOS_MIN ?>, maksimal <?= PHOTOS_MAX ?>)</label>
      <input type="file" name="photos[]" accept="image/png,image/jpeg,image/webp" multiple required>
      <p class="field-hint">Pilih <?= PHOTOS_MIN ?>–<?= PHOTOS_MAX ?> foto sekaligus (screenshot profil / rank / inventory). JPG, PNG, atau WEBP, tiap file maksimal 3MB.</p>
    </div>
    <div class="field">
      <label>Game</label>
      <select name="game" required>
        <?php foreach ($gamesList as $g): ?>
          <option value="<?= e($g) ?>" <?= (($_POST['game'] ?? '') === $g) ? 'selected' : '' ?>><?= e($g) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label>Genre Game <span style="color:var(--danger);">*</span></label>
      <select name="genre" required>
        <option value="">— Pilih genre —</option>
        <?php foreach ($genresList as $gr): ?>
          <option value="<?= e($gr) ?>" <?= (($_POST['genre'] ?? '') === $gr) ? 'selected' : '' ?>><?= e($gr) ?></option>
        <?php endforeach; ?>
      </select>
      <p class="field-hint">Wajib diisi. Contoh: Mobile Legends = MOBA, Valorant = FPS, Genshin = RPG.</p>
    </div>
    <div class="field">
      <label>Judul Listing</label>
      <input type="text" name="title" maxlength="150" value="<?= e($_POST['title'] ?? '') ?>" placeholder="Contoh: Akun ML Mythic Full Skin Epic" required>
    </div>
    <div class="field">
      <label>Deskripsi Lengkap</label>
      <textarea name="description" placeholder="Rank, jumlah skin, level akun, bind email/HP, riwayat akun, dll." required><?= e($_POST['description'] ?? '') ?></textarea>
    </div>
    <div class="field">
      <label>Harga (Rp)</label>
      <input type="number" name="price" min="1" max="999999999999" value="<?= e($_POST['price'] ?? '') ?>" placeholder="Contoh: 150000" required>
    </div>
    <div class="field">
      <label>Nomor WhatsApp untuk dihubungi pembeli</label>
      <input type="tel" name="phone" maxlength="20" value="<?= e($_POST['phone'] ?? $userPhone) ?>" placeholder="08xxxxxxxxxx" required>
    </div>
    <div class="field">
      <label>Email / Username akun game <span style="color:var(--danger);">*</span></label>
      <input type="text" name="account_email" maxlength="100" value="<?= e($_POST['account_email'] ?? '') ?>" placeholder="Contoh: akun.jualan@gmail.com" required>
      <p class="field-hint">Hanya dibuka ke pembeli setelah pembayaran terverifikasi + ke admin. Tidak tampil di publik.</p>
    </div>
    <div class="field">
      <label>Password akun game <span style="color:var(--danger);">*</span></label>
      <input type="text" name="account_password" maxlength="100" value="<?= e($_POST['account_password'] ?? '') ?>" placeholder="Password login akun game" required>
    </div>
    <div class="field">
      <label>Catatan serah terima (opsional, maks 500 karakter)</label>
      <textarea name="account_note" maxlength="500" placeholder="Contoh: unbind HP lama dulu, ganti email dalam 1x24 jam..."><?= e($_POST['account_note'] ?? '') ?></textarea>
    </div>
    <button class="btn btn-primary btn-block" type="submit">Pasang Listing</button>
  </form>
</div>

<?php require 'includes/footer.php'; ?>
