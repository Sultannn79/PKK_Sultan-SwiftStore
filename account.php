<?php
require 'config/database.php';
require 'includes/functions.php';

$base = '';
requireLogin($base);
ensureTrustColumns($pdo);

$pageTitle = 'Akun Saya - SwiftStore';
$me = (int)$_SESSION['user_id'];
$error = '';
$success = '';

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
$stmt->execute([$me]);
$user = $stmt->fetch();
if (!$user) {
    $_SESSION['flash_error'] = 'Akun tidak ditemukan.';
    header('Location: logout.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Sesi form kedaluwarsa, silakan coba lagi.';
    } else {
        $action = $_POST['action'] ?? 'profile';

        if ($action === 'password') {
            $current = $_POST['current_password'] ?? '';
            $new = $_POST['new_password'] ?? '';
            $confirm = $_POST['confirm_password'] ?? '';
            if (!password_verify($current, $user['password'])) {
                $error = 'Password saat ini salah.';
            } elseif (mb_strlen($new) < 6) {
                $error = 'Password baru minimal 6 karakter.';
            } elseif ($new !== $confirm) {
                $error = 'Konfirmasi password baru tidak cocok.';
            } else {
                $hash = password_hash($new, PASSWORD_DEFAULT);
                $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hash, $me]);
                $success = 'Password berhasil diganti.';
            }
        } else {
            $email = strtolower(trim($_POST['email'] ?? ''));
            $phone = trim($_POST['phone'] ?? '');
            $notifyEmail = isset($_POST['notify_email']) ? 1 : 0;
            $notifyWhatsApp = isset($_POST['notify_whatsapp']) ? 1 : 0;
            $lang = ($_POST['lang'] ?? 'id') === 'en' ? 'en' : 'id';

            if ($email === '') {
                $error = 'Email wajib diisi. Email dipakai untuk notifikasi sengketa dan refund.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
                $error = 'Format email tidak valid.';
            } elseif (mb_strlen($phone) < 8 || mb_strlen($phone) > 20) {
                $error = 'Nomor WhatsApp harus 8–20 karakter.';
            } else {
                $dup = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1");
                $dup->execute([$email, $me]);
                if ($dup->fetch()) {
                    $error = 'Email ini sudah dipakai akun lain.';
                } else {
                    try {
                        $upd = $pdo->prepare("UPDATE users SET email = ?, phone = ?, notify_email = ?, notify_whatsapp = ?, lang = ? WHERE id = ?");
                        $upd->execute([$email, $phone, $notifyEmail, $notifyWhatsApp, $lang, $me]);
                        $_SESSION['lang'] = $lang;
                        $success = 'Pengaturan akun disimpan.';
                        $stmt->execute([$me]);
                        $user = $stmt->fetch();
                    } catch (PDOException $e) {
                        if (($e->errorInfo[1] ?? 0) === 1062) {
                            $error = 'Email ini sudah dipakai akun lain.';
                        } else {
                            $error = 'Gagal menyimpan pengaturan, coba lagi.';
                        }
                    }
                }
            }
        }
    }
}

require 'includes/header.php';
?>

<?php if (empty($user['email'])): ?>
  <div class="flash flash-err">
    <b>Email belum diisi.</b> Lengkapi email dulu sebelum membeli atau menjual. Email dipakai untuk notifikasi sengketa, refund, dan pemulihan akun.
  </div>
<?php endif; ?>

<div class="dash-header">
  <div>
    <p class="section-sub">Kelola email, nomor WhatsApp, preferensi notifikasi, dan password.</p>
  </div>
  <div class="listing-actions">
    <a class="btn btn-ghost btn-sm" href="profile_photo.php">Ubah Foto Profil</a>
    <a class="btn btn-ghost btn-sm" href="notifications.php">Notifikasi</a>
  </div>
</div>

<?php if ($error): ?><div class="flash flash-err"><?= e($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="flash flash-ok"><?= e($success) ?></div><?php endif; ?>

<div class="form-card">
  <h2>Profil &amp; Kontak</h2>
  <p class="sub">Username: <b><?= e($user['username']) ?></b> &middot; Bergabung <?= e(date('d M Y', strtotime($user['created_at']))) ?></p>

  <form method="post">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="profile">
    <div class="field">
      <label>Email *</label>
      <input type="email" name="email" maxlength="190" autocomplete="email" value="<?= e($user['email'] ?? '') ?>" required>
      <small class="field-hint">Wajib. Dipakai untuk notifikasi sengketa/refund.</small>
    </div>
    <div class="field">
      <label>Nomor WhatsApp</label>
      <input type="tel" name="phone" maxlength="20" autocomplete="tel" value="<?= e($user['phone'] ?? '') ?>" required>
    </div>
    <div class="field">
      <label>Bahasa</label>
      <select name="lang">
        <option value="id" <?= (($user['lang'] ?? 'id') === 'id') ? 'selected' : '' ?>>Bahasa Indonesia</option>
        <option value="en" <?= (($user['lang'] ?? 'id') === 'en') ? 'selected' : '' ?>>English</option>
      </select>
    </div>

    <div class="check-row">
      <label class="check-label">
        <input type="checkbox" name="notify_email" value="1" <?= (int)($user['notify_email'] ?? 1) === 1 ? 'checked' : '' ?>>
        Kirim notifikasi sengketa/refund lewat email
      </label>
      <label class="check-label">
        <input type="checkbox" name="notify_whatsapp" value="1" <?= (int)($user['notify_whatsapp'] ?? 1) === 1 ? 'checked' : '' ?>>
        Kirim notifikasi sengketa/refund lewat WhatsApp
      </label>
    </div>

    <button class="btn btn-primary" type="submit">Simpan Pengaturan</button>
  </form>
</div>

<div class="form-card">
  <h2>Ganti Password</h2>
  <form method="post">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="password">
    <div class="field">
      <label>Password saat ini</label>
      <input type="password" name="current_password" autocomplete="current-password" required>
    </div>
    <div class="field">
      <label>Password baru</label>
      <input type="password" name="new_password" autocomplete="new-password" minlength="6" required>
    </div>
    <div class="field">
      <label>Ulangi password baru</label>
      <input type="password" name="confirm_password" autocomplete="new-password" minlength="6" required>
    </div>
    <button class="btn btn-ghost" type="submit">Ganti Password</button>
  </form>
</div>

<div class="form-card">
  <h2>Status Akun</h2>
  <p class="section-sub">
    Strike: <b><?= (int)$user['strikes'] ?>/<?= STRIKES_TO_SUSPEND ?></b> &middot;
    Status: <b><?= (int)$user['suspended'] === 1 ? 'Disuspend' : 'Aktif' ?></b>
  </p>
  <?php if ((int)$user['suspended'] === 1): ?>
    <p>Alasan suspend: <b><?= e($user['suspended_reason'] ?: 'Tidak dicatat') ?></b></p>
    <p><a class="btn btn-primary btn-sm" href="appeal.php">Ajukan Banding</a></p>
  <?php elseif (!empty($user['suspended_reason'])): ?>
    <p class="section-sub">Suspend terakhir: <?= e($user['suspended_reason']) ?><?= $user['unsuspended_at'] ? ' — dipulihkan ' . e(date('d M Y', strtotime($user['unsuspended_at']))) : '' ?></p>
  <?php endif; ?>
</div>

<?php require 'includes/footer.php'; ?>
