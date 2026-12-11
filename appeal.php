<?php
/**
 * Form banding publik untuk akun yang disuspend.
 * Verifikasi memakai username + password (tanpa OTP/email/WA).
 * Halaman ini sengaja tidak memerlukan login karena user suspended tidak bisa login.
 */
require 'config/database.php';
require 'includes/functions.php';

$base = '';
$pageTitle = 'Ajukan Banding - SwiftStore';
ensureTrustColumns($pdo);
ensureTrustTables($pdo);

$error = '';
$success = '';

if (isLoggedIn() && !isSuspended($pdo, (int)$_SESSION['user_id'])) {
    // User aktif tidak perlu mengajukan banding suspend.
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $reason = trim($_POST['reason'] ?? '');
    $locked = !empty($_SESSION['appeal_lock_until']) && (int)$_SESSION['appeal_lock_until'] > time();

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Sesi form kedaluwarsa, silakan coba lagi.';
    } elseif ($locked) {
        $mins = max(1, (int)ceil(((int)$_SESSION['appeal_lock_until'] - time()) / 60));
        $error = 'Terlalu banyak percobaan. Coba lagi dalam ' . $mins . ' menit.';
    } elseif ($username === '' || $password === '') {
        $error = 'Isi username dan password.';
    } elseif (!appealAttemptAllowed($pdo, $ip, $username)) {
        $error = 'Terlalu banyak percobaan. Tunggu 15 menit lalu coba lagi.';
    } elseif (mb_strlen($reason) < 20) {
        $error = 'Ceritakan alasan banding minimal 20 karakter.';
    } elseif (mb_strlen($reason) > 2000) {
        $error = 'Alasan banding maksimal 2000 karakter.';
    } else {
        // Hash dummy: membuat waktu respons relatif sama saat username tidak ada.
        $dummyHash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
        $stmt = $pdo->prepare("SELECT id, username, password, suspended, suspended_reason, strikes FROM users WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        $validPassword = password_verify($password, $user['password'] ?? $dummyHash);

        if (!$user || !$validPassword) {
            recordAppealAttempt($pdo, $ip, $username, false);
            $attempts = (int)($_SESSION['appeal_attempts'] ?? 0) + 1;
            if ($attempts >= 5) {
                $_SESSION['appeal_attempts'] = 0;
                $_SESSION['appeal_lock_until'] = time() + 900;
                $error = 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.';
            } else {
                $_SESSION['appeal_attempts'] = $attempts;
                $error = 'Data akun tidak cocok. Periksa username dan password.';
            }
        } elseif ((int)$user['suspended'] !== 1) {
            recordAppealAttempt($pdo, $ip, $username, true);
            $error = 'Akun ini tidak sedang disuspend. Silakan login seperti biasa.';
        } else {
            $pending = $pdo->prepare("SELECT id FROM appeals WHERE user_id = ? AND appeal_type = 'suspension' AND status = 'pending' LIMIT 1");
            $pending->execute([(int)$user['id']]);
            if ($pending->fetch()) {
                recordAppealAttempt($pdo, $ip, $username, true);
                $error = 'Kamu sudah punya banding yang menunggu review. Cek status dengan username + password di halaman status banding.';
            } else {
                [$evidence, $uploadError] = [null, null];
                if (isset($_FILES['evidence']) && ($_FILES['evidence']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    [$evidence, $uploadError] = saveSecureUpload($_FILES['evidence'], 'appeals', 'appeal');
                }
                if ($uploadError) {
                    $error = $uploadError;
                } else {
                    $code = generateAppealCode();
                    $codeHash = hashAppealCode($code);
                    try {
                        $ins = $pdo->prepare("INSERT INTO appeals
                            (user_id, appeal_type, code_hash, reason, evidence, suspension_reason, strikes_at_submission, status)
                            VALUES (?, 'suspension', ?, ?, ?, ?, ?, 'pending')");
                        $ins->execute([
                            (int)$user['id'],
                            $codeHash,
                            $reason,
                            $evidence,
                            $user['suspended_reason'] ?? null,
                            (int)($user['strikes'] ?? 0),
                        ]);
                        $appealId = (int)$pdo->lastInsertId();
                        recordAppealAttempt($pdo, $ip, $username, true);
                        logModeration($pdo, null, (int)$user['id'], 'appeal_submitted', 'Banding suspend diajukan lewat web.', 'appeal', $appealId);
                        notifyAppealEvent($pdo, $appealId, 'submitted');
                        unset($_SESSION['appeal_attempts'], $_SESSION['appeal_lock_until']);
                        $_SESSION['appeal_code_once'] = $code;
                        $_SESSION['appeal_id_once'] = $appealId;
                        header('Location: appeal_status.php?new=1');
                        exit;
                    } catch (Exception $e) {
                        if ($evidence) {
                            $p = secureUploadPath('appeals', $evidence);
                            if ($p) @unlink($p);
                        }
                        $error = 'Gagal menyimpan banding. Coba lagi atau hubungi admin.';
                    }
                }
            }
        }
    }
}

require 'includes/header.php';
?>

<div class="form-card">
  <h2>Ajukan Banding Suspend</h2>
  <p class="sub">Banding diverifikasi dengan username + password. Tidak perlu OTP, WhatsApp, atau email.</p>

  <?php if ($error): ?><div class="flash flash-err"><?= e($error) ?></div><?php endif; ?>

  <div class="flash flash-warn" style="margin-bottom:16px;">
    Gunakan halaman ini hanya jika akunmu disuspend. Jangan bagikan password ke siapa pun.
    Simpan kode banding yang muncul setelah pengajuan.
  </div>

  <form method="post" enctype="multipart/form-data">
    <?= csrfField() ?>
    <div class="field">
      <label>Username</label>
      <input type="text" name="username" maxlength="50" autocomplete="username" value="<?= e($_POST['username'] ?? '') ?>" required>
    </div>
    <div class="field">
      <label>Password</label>
      <input type="password" name="password" autocomplete="current-password" required>
    </div>
    <div class="field">
      <label>Alasan banding *</label>
      <textarea name="reason" minlength="20" maxlength="2000" rows="5" placeholder="Jelaskan kenapa akunmu layak dipulihkan, misalnya: sudah tidak mengulangi pelanggaran, ada kesalahpahaman, atau bukti tambahan." required><?= e($_POST['reason'] ?? '') ?></textarea>
      <small class="field-hint">Minimal 20 karakter, maksimal 2000.</small>
    </div>
    <div class="field">
      <label>Bukti tambahan (opsional)</label>
      <input type="file" name="evidence" accept="image/png,image/jpeg,image/webp,application/pdf">
      <small class="field-hint">JPG, PNG, WEBP, atau PDF. Maksimal 3MB. Hanya admin yang bisa melihat.</small>
    </div>
    <button class="btn btn-primary btn-block" type="submit">Kirim Banding</button>
  </form>

  <p class="switch-line"><a href="appeal_status.php">Sudah mengajukan banding? Cek status</a></p>
  <p class="switch-line"><a href="login.php">Kembali ke halaman masuk</a></p>
</div>

<?php require 'includes/footer.php'; ?>
