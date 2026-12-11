<?php
require 'config/database.php';
require 'includes/functions.php';

$base = '';
$pageTitle = 'Daftar - SwiftStore';
ensureTrustColumns($pdo);

if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Sesi form kedaluwarsa, silakan coba lagi.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
            $error = 'Username 3-50 karakter, hanya huruf/angka/._- tanpa spasi.';
        } elseif (mb_strlen($phone) < 8 || mb_strlen($phone) > 20) {
            $error = 'Nomor WhatsApp harus 8–20 karakter.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            $error = 'Masukkan email yang valid. Email wajib untuk notifikasi sengketa/refund.';
        } elseif (mb_strlen($password) < 6) {
            $error = 'Password minimal 6 karakter.';
        } else {
            $check = $pdo->prepare("SELECT id FROM users WHERE username = ?");
            $check->execute([$username]);
            $emailCheck = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
            $emailCheck->execute([$email]);
            if ($check->fetch()) {
                $error = 'Username sudah dipakai, coba yang lain.';
            } elseif ($emailCheck->fetch()) {
                $error = 'Email sudah dipakai akun lain.';
            } else {
                try {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $ins = $pdo->prepare("INSERT INTO users (username, password, phone, email, role) VALUES (?, ?, ?, ?, 'user')");
                    $ins->execute([$username, $hash, $phone, $email]);
                    $newId = (int)$pdo->lastInsertId();
                    // Cegah session fixation: ganti ID sesi setelah daftar sukses.
                    session_regenerate_id(true);
                    unset($_SESSION['csrf_token']);
                    $_SESSION['user_id'] = $newId;
                    $_SESSION['username'] = $username;
                    $_SESSION['role'] = 'user';
                    header('Location: index.php');
                    exit;
                } catch (PDOException $e) {
                    if (($e->errorInfo[1] ?? 0) === 1062) {
                        $error = 'Username atau email sudah dipakai, coba yang lain.';
                    } else {
                        $error = 'Gagal membuat akun, coba lagi.';
                    }
                }
            }
        }
    }
}

require 'includes/header.php';
?>

<div class="form-card">
  <h2>Buat Akun Baru</h2>
  <p class="sub">Daftar sebagai user untuk mulai jual beli akun game.</p>

  <?php if ($error): ?><div class="flash flash-err"><?= e($error) ?></div><?php endif; ?>

  <form method="post">
    <?= csrfField() ?>
    <div class="field">
      <label>Username</label>
      <input type="text" name="username" maxlength="50" autocomplete="username" value="<?= e($_POST['username'] ?? '') ?>" placeholder="contoh: budi_gaming" required>
    </div>
    <div class="field">
      <label>Nomor WhatsApp</label>
      <input type="tel" name="phone" maxlength="20" autocomplete="tel" value="<?= e($_POST['phone'] ?? '') ?>" placeholder="08xxxxxxxxxx" required>
    </div>
    <div class="field">
      <label>Email *</label>
      <input type="email" name="email" maxlength="190" autocomplete="email" value="<?= e($_POST['email'] ?? '') ?>" placeholder="nama@email.com" required>
      <small class="field-hint">Wajib. Dipakai untuk notifikasi sengketa dan refund.</small>
    </div>
    <div class="field">
      <label>Password</label>
      <input type="password" name="password" placeholder="minimal 6 karakter" required>
    </div>
    <button class="btn btn-primary btn-block" type="submit">Daftar</button>
  </form>

  <p class="switch-line">Sudah punya akun? <a href="login.php">Masuk</a></p>
</div>

<?php require 'includes/footer.php'; ?>
