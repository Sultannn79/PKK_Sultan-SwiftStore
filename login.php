<?php
require 'config/database.php';
require 'includes/functions.php';

$base = '';
$pageTitle = 'Masuk - SwiftStore';

if (isLoggedIn()) {
    header('Location: ' . (isAdmin() ? 'admin/index.php' : 'index.php'));
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Sesi form kedaluwarsa, silakan coba lagi.';
    } elseif (!empty($_SESSION['login_lock_until']) && (int)$_SESSION['login_lock_until'] > time()) {
        $mins = max(1, (int)ceil(((int)$_SESSION['login_lock_until'] - time()) / 60));
        $error = 'Terlalu banyak percobaan login. Coba lagi dalam ' . $mins . ' menit.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        if ($username === '' || $password === '') {
            $error = 'Isi username dan password.';
        } else {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
            $stmt->execute([$username]);
            $user = $stmt->fetch();
            if (!$user || !password_verify($password, $user['password'])) {
                // Rate limit sederhana per sesi: 5 percobaan gagal = kunci 5 menit.
                $attempts = (int)($_SESSION['login_attempts'] ?? 0) + 1;
                if ($attempts >= 5) {
                    $_SESSION['login_attempts'] = 0;
                    $_SESSION['login_lock_until'] = time() + 300;
                    $error = 'Terlalu banyak percobaan login. Akun dikunci sementara 5 menit.';
                } else {
                    $_SESSION['login_attempts'] = $attempts;
                    $error = 'Username atau password salah.';
                }
            } elseif (isSuspended($pdo, (int)$user['id'])) {
                $error = 'Akun ini DISUSPEND. Kamu bisa mengajukan banding lewat halaman banding (username + password).';
            } else {
                unset($_SESSION['login_attempts'], $_SESSION['login_lock_until']);
                // Cegah session fixation: ganti ID sesi setelah login sukses.
                session_regenerate_id(true);
                unset($_SESSION['csrf_token']);
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];
                header('Location: ' . ($user['role'] === 'admin' ? 'admin/index.php' : 'index.php'));
                exit;
            }
        }
    }
}

require 'includes/header.php';
?>

<div class="form-card">
  <h2>Masuk ke SwiftStore</h2>
  <p class="sub">Masuk untuk menjual akun atau menghubungi penjual.</p>

  <?php if ($error): ?><div class="flash flash-err"><?= e($error) ?></div><?php endif; ?>
  <?php if (isset($_GET['suspended'])): ?><div class="flash flash-err">Akunmu disuspend admin. Ajukan banding lewat halaman banding.</div><?php endif; ?>
  <p class="section-sub" style="margin-bottom:12px;"><a href="appeal.php" style="text-decoration:underline;">Akun disuspend? Ajukan banding</a> &middot; <a href="appeal_status.php" style="text-decoration:underline;">Cek status banding</a></p>

  <form method="post">
    <?= csrfField() ?>
    <div class="field">
      <label>Username</label>
      <input type="text" name="username" maxlength="50" autocomplete="username" value="<?= e($_POST['username'] ?? '') ?>" required>
    </div>
    <div class="field">
      <label>Password</label>
      <input type="password" name="password" autocomplete="current-password" required>
    </div>
    <button class="btn btn-primary btn-block" type="submit">Masuk</button>
  </form>

  <p class="switch-line">Belum punya akun? <a href="register.php">Daftar sekarang</a></p>
</div>

<?php require 'includes/footer.php'; ?>
