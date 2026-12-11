<?php
require 'config/database.php';
require 'includes/functions.php';

$base = '';
requireLogin($base);
ensureAvatarColumn($pdo);

$pageTitle = 'Foto Profil - SwiftStore';
$error = '';

$stmt = $pdo->prepare("SELECT id, username, role, avatar FROM users WHERE id = ?");
$stmt->execute([(int)$_SESSION['user_id']]);
$me = $stmt->fetch();
if (!$me) {
    header('Location: logout.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Sesi form kedaluwarsa, silakan coba lagi.';
    } else {
        $action = $_POST['action'] ?? 'save';
        if ($action === 'remove') {
            // Hapus foto: kembali jadi siluet.
            deletePhotoFile($me['avatar']);
            $pdo->prepare("UPDATE users SET avatar = NULL WHERE id = ?")->execute([(int)$me['id']]);
            $_SESSION['flash_success'] = 'Foto profil dihapus. Sekarang memakai siluet.';
            header('Location: profile_photo.php');
            exit;
        } else {
            // Pasang / ganti foto (tidak wajib: boleh kosong = tetap seperti semula).
            [$fn, $emsg] = saveOnePhoto(
                $_FILES['avatar']['tmp_name'] ?? '',
                (int)($_FILES['avatar']['size'] ?? 0),
                (int)($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE),
                (string)($_FILES['avatar']['type'] ?? '')
            );
            if ($emsg) {
                $error = $emsg;
            } elseif ($fn === null) {
                $error = 'Pilih dulu file fotonya, atau tekan Hapus untuk kembali ke siluet.';
            } else {
                deletePhotoFile($me['avatar']);
                $pdo->prepare("UPDATE users SET avatar = ? WHERE id = ?")->execute([$fn, (int)$me['id']]);
                $me['avatar'] = $fn;
                $_SESSION['flash_success'] = 'Foto profil berhasil dipasang!';
                header('Location: profile_photo.php');
                exit;
            }
        }
    }
}

require 'includes/header.php';
?>

<div class="form-card">
  <h2>Foto Profil</h2>
  <p class="sub">Tidak wajib — kalau tidak pasang, fotomu tampil sebagai siluet. Berlaku untuk user &amp; admin.</p>

  <?php if ($error): ?><div class="flash flash-err"><?= e($error) ?></div><?php endif; ?>

  <div class="avatar-preview">
    <?= avatarHtml($me['avatar'] ?? null, $base, 96) ?>
    <div>
      <div class="t"><?= e($me['username']) ?></div>
      <div class="m"><?= $me['role'] === 'admin' ? 'Admin' : 'User' ?> &middot; <?= empty($me['avatar']) ? 'Siluet (belum pasang foto)' : 'Foto terpasang' ?></div>
    </div>
  </div>

  <form method="post" enctype="multipart/form-data">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="save">
    <div class="field">
      <label>Pilih foto (JPG / PNG / WEBP, maks 3MB)</label>
      <input type="file" name="avatar" accept="image/png,image/jpeg,image/webp">
    </div>
    <button class="btn btn-primary btn-block" type="submit">Simpan Foto</button>
  </form>

  <?php if (!empty($me['avatar'])): ?>
    <form method="post" onsubmit="return confirm('Hapus foto profil dan kembali ke siluet?');">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="remove">
      <button class="btn btn-ghost btn-block" type="submit" style="margin-top:10px;">Hapus Foto</button>
    </form>
  <?php endif; ?>
</div>

<?php require 'includes/footer.php'; ?>
