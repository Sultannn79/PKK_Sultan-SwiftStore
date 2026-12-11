<?php
/**
 * Cek status banding. Bisa lewat kode banding atau username + password.
 * Tidak menampilkan bukti, internal note, atau data pribadi.
 */
require 'config/database.php';
require 'includes/functions.php';

$base = '';
$pageTitle = 'Status Banding - SwiftStore';
ensureTrustColumns($pdo);
ensureTrustTables($pdo);

$error = '';
$appeal = null;
$newCode = null;

if (isset($_GET['new']) && !empty($_SESSION['appeal_code_once'])) {
    $newCode = (string)$_SESSION['appeal_code_once'];
    unset($_SESSION['appeal_code_once'], $_SESSION['appeal_id_once']);
}

$loadByCode = function ($code) use ($pdo) {
    $code = trim((string)$code);
    if ($code === '') return null;
    $stmt = $pdo->prepare("SELECT a.*, u.username, u.suspended
                           FROM appeals a JOIN users u ON u.id = a.user_id
                           WHERE a.code_hash = ? LIMIT 1");
    $stmt->execute([hashAppealCode($code)]);
    return $stmt->fetch() ?: null;
};

if (isset($_GET['code']) && trim((string)$_GET['code']) !== '') {
    $appeal = $loadByCode($_GET['code']);
    if (!$appeal) {
        $error = 'Kode banding tidak ditemukan. Periksa kembali atau cek dengan username + password.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $locked = !empty($_SESSION['appeal_status_lock_until']) && (int)$_SESSION['appeal_status_lock_until'] > time();

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Sesi form kedaluwarsa, silakan coba lagi.';
    } elseif ($locked) {
        $mins = max(1, (int)ceil(((int)$_SESSION['appeal_status_lock_until'] - time()) / 60));
        $error = 'Terlalu banyak percobaan. Coba lagi dalam ' . $mins . ' menit.';
    } elseif ($username === '' || $password === '') {
        $error = 'Isi username dan password.';
    } elseif (!appealAttemptAllowed($pdo, $ip, $username)) {
        $error = 'Terlalu banyak percobaan. Tunggu 15 menit lalu coba lagi.';
    } else {
        $dummyHash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
        $stmt = $pdo->prepare("SELECT id, username, password FROM users WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        $validPassword = password_verify($password, $user['password'] ?? $dummyHash);
        if (!$user || !$validPassword) {
            recordAppealAttempt($pdo, $ip, $username, false);
            $attempts = (int)($_SESSION['appeal_status_attempts'] ?? 0) + 1;
            if ($attempts >= 5) {
                $_SESSION['appeal_status_attempts'] = 0;
                $_SESSION['appeal_status_lock_until'] = time() + 900;
                $error = 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.';
            } else {
                $_SESSION['appeal_status_attempts'] = $attempts;
                $error = 'Data akun tidak cocok. Periksa username dan password.';
            }
        } else {
            recordAppealAttempt($pdo, $ip, $username, true);
            unset($_SESSION['appeal_status_attempts'], $_SESSION['appeal_status_lock_until']);
            $stmt = $pdo->prepare("SELECT a.*, u.username, u.suspended
                                   FROM appeals a JOIN users u ON u.id = a.user_id
                                   WHERE a.user_id = ?
                                   ORDER BY a.created_at DESC LIMIT 1");
            $stmt->execute([(int)$user['id']]);
            $appeal = $stmt->fetch() ?: null;
            if (!$appeal) {
                $error = 'Belum ada banding untuk akun ini. Ajukan lewat halaman banding.';
            }
        }
    }
}

require 'includes/header.php';
?>

<?php if ($newCode): ?>
  <div class="form-card">
    <h2>Banding terkirim</h2>
    <p class="sub">Simpan kode ini. Kode hanya ditampilkan sekali di halaman ini.</p>
    <div class="flash flash-ok" style="font-size:20px;letter-spacing:1px;word-break:break-all;"><b><?= e($newCode) ?></b></div>
    <p class="section-sub">Gunakan kode di atas, atau username + password, untuk mengecek status kapan saja.</p>
    <p><a class="btn btn-ghost btn-sm" href="appeal_status.php">Cek status banding</a></p>
  </div>
<?php endif; ?>

<?php if ($appeal): ?>
  <div class="form-card">
    <h2>Status Banding</h2>
    <p class="sub">Banding <?= $appeal['appeal_type'] === 'suspension' ? 'suspend akun' : 'sengketa' ?> oleh <b><?= e($appeal['username']) ?></b></p>

    <div class="stat-row" style="margin-bottom:16px;">
      <div class="stat-card"><b><?= e(appealStatusLabel($appeal['status'])) ?></b><span>Status Banding</span></div>
      <div class="stat-card"><b><?= e(date('d M Y H:i', strtotime($appeal['created_at']))) ?></b><span>Diajukan</span></div>
      <div class="stat-card"><b><?= $appeal['reviewed_at'] ? e(date('d M Y H:i', strtotime($appeal['reviewed_at']))) : '—' ?></b><span>Ditinjau</span></div>
    </div>

    <p><b>Alasan banding:</b><br><?= nl2br(e($appeal['reason'])) ?></p>

    <?php if (!empty($appeal['public_note'])): ?>
      <div class="flash flash-ok"><b>Catatan admin:</b><br><?= nl2br(e($appeal['public_note'])) ?></div>
    <?php endif; ?>

    <?php if ($appeal['status'] === 'pending'): ?>
      <div class="flash flash-warn">Banding masih menunggu review admin. Simpan kode/halaman ini.</div>
    <?php elseif ($appeal['status'] === 'accepted'): ?>
      <div class="flash flash-ok">
        Banding diterima.
        <?php if ($appeal['appeal_type'] === 'suspension'): ?>
          <?= (int)$appeal['suspended'] === 0 ? 'Akunmu sudah aktif kembali. Silakan login.' : 'Admin sudah menerima banding; tunggu pemulihan akun.' ?>
        <?php endif; ?>
      </div>
    <?php elseif ($appeal['status'] === 'rejected'): ?>
      <div class="flash flash-err">Banding ditolak. Baca catatan admin di atas.</div>
    <?php endif; ?>

    <p class="switch-line"><a href="login.php">Kembali ke halaman masuk</a></p>
  </div>
<?php endif; ?>

<div class="form-card">
  <h2>Cek Status Banding</h2>
  <p class="sub">Masukkan kode banding, atau verifikasi dengan username + password jika kode hilang.</p>
  <?php if ($error): ?><div class="flash flash-err"><?= e($error) ?></div><?php endif; ?>

  <form method="get" class="inline-form" style="margin-bottom:18px;">
    <div class="field" style="flex:1;">
      <label>Kode banding</label>
      <input type="text" name="code" maxlength="64" placeholder="Contoh: 1a2b3c..." value="<?= e($_GET['code'] ?? '') ?>">
    </div>
    <button class="btn btn-primary" type="submit">Cek Kode</button>
  </form>

  <hr style="border-color:var(--line);margin:18px 0;">

  <form method="post">
    <?= csrfField() ?>
    <div class="field">
      <label>Username</label>
      <input type="text" name="username" maxlength="50" autocomplete="username" required>
    </div>
    <div class="field">
      <label>Password</label>
      <input type="password" name="password" autocomplete="current-password" required>
    </div>
    <button class="btn btn-ghost btn-block" type="submit">Cek dengan Akun</button>
  </form>

  <p class="switch-line"><a href="appeal.php">Ajukan banding baru</a></p>
</div>

<?php require 'includes/footer.php'; ?>
