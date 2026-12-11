<?php
require '../config/database.php';
require '../includes/functions.php';

$base = '../';
requireAdmin($base);
ensureTrustColumns($pdo);
ensureTrustTables($pdo);

$pageTitle = 'Tinjau Banding - SwiftStore';
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$error = '';

$stmt = $pdo->prepare("SELECT a.*, u.username, u.email, u.phone, u.suspended, u.strikes, u.suspended_reason, u.unsuspended_at
                       FROM appeals a JOIN users u ON u.id = a.user_id
                       WHERE a.id = ? LIMIT 1");
$stmt->execute([$id]);
$appeal = $stmt->fetch();
if (!$appeal) {
    $_SESSION['flash_error'] = 'Banding tidak ditemukan.';
    header('Location: appeals.php');
    exit;
}

$dispute = null;
if (!empty($appeal['dispute_id'])) {
    $ds = $pdo->prepare("SELECT d.*, l.title AS listing_title, l.game AS listing_game, l.price AS listing_price,
                                b.username AS buyer_username, s.username AS seller_username
                         FROM disputes d
                         JOIN listings l ON l.id = d.listing_id
                         JOIN users b ON b.id = d.buyer_id
                         JOIN users s ON s.id = d.seller_id
                         WHERE d.id = ? LIMIT 1");
    $ds->execute([(int)$appeal['dispute_id']]);
    $dispute = $ds->fetch() ?: null;
}

$logs = [];
try {
    $ls = $pdo->prepare("SELECT * FROM moderation_logs WHERE target_user_id = ? ORDER BY created_at DESC LIMIT 12");
    $ls->execute([(int)$appeal['user_id']]);
    $logs = $ls->fetchAll();
} catch (Exception $e) {}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Sesi form kedaluwarsa.';
    } elseif ($appeal['status'] !== 'pending') {
        $error = 'Banding ini sudah diputus.';
    } else {
        $action = $_POST['action'] ?? '';
        $publicNote = trim($_POST['public_note'] ?? '');
        $internalNote = trim($_POST['internal_note'] ?? '');
        $resetStrikes = isset($_POST['reset_strikes']);
        if (!in_array($action, ['accept', 'reject'], true)) {
            $error = 'Aksi tidak valid.';
        } elseif ($action === 'reject' && mb_strlen($publicNote) < 5) {
            $error = 'Catatan publik wajib diisi saat menolak banding (minimal 5 karakter).';
        } elseif (mb_strlen($publicNote) > 2000 || mb_strlen($internalNote) > 5000) {
            $error = 'Catatan terlalu panjang.';
        } else {
            $newStatus = $action === 'accept' ? 'accepted' : 'rejected';
            $ownTx = !$pdo->inTransaction();
            try {
                if ($ownTx) $pdo->beginTransaction();

                if ($action === 'accept' && $appeal['appeal_type'] === 'suspension') {
                    $pdo->prepare("UPDATE users SET suspended = 0, unsuspended_at = NOW() WHERE id = ?")
                        ->execute([(int)$appeal['user_id']]);
                    if ($resetStrikes) {
                        $pdo->prepare("UPDATE users SET strikes = 0 WHERE id = ?")->execute([(int)$appeal['user_id']]);
                    }
                } elseif ($action === 'accept' && $appeal['appeal_type'] === 'dispute' && $dispute) {
                    $pdo->prepare("UPDATE disputes
                                   SET status = 'under_review', outcome = NULL, resolved_at = NULL, resolved_by = NULL,
                                       reopened_at = NOW(), reopen_count = reopen_count + 1,
                                       response_deadline = DATE_ADD(NOW(), INTERVAL 48 HOUR)
                                   WHERE id = ?")->execute([(int)$dispute['id']]);
                }

                $pdo->prepare("UPDATE appeals SET status = ?, public_note = ?, internal_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?")
                    ->execute([
                        $newStatus,
                        $publicNote !== '' ? $publicNote : null,
                        $internalNote !== '' ? $internalNote : null,
                        (int)$_SESSION['user_id'],
                        $id,
                    ]);

                logModeration($pdo, (int)$_SESSION['user_id'], (int)$appeal['user_id'],
                    'appeal_' . $newStatus,
                    $publicNote !== '' ? $publicNote : $internalNote,
                    'appeal', $id,
                    ['appeal_type' => $appeal['appeal_type'], 'reset_strikes' => $resetStrikes]
                );

                if ($ownTx) $pdo->commit();

                // Notifikasi setelah commit.
                if ($action === 'accept' && $appeal['appeal_type'] === 'suspension') {
                    notifySuspensionEvent($pdo, (int)$appeal['user_id'], true);
                }
                if ($action === 'accept' && $appeal['appeal_type'] === 'dispute' && $dispute) {
                    notifyDisputeEvent($pdo, (int)$dispute['id'], 'opened', ['message' => 'Banding diterima; sengketa dibuka kembali.']);
                }
                notifyAppealEvent($pdo, $id, 'decided', ['message' => $publicNote ?: ($newStatus === 'accepted' ? 'Banding diterima.' : 'Banding ditolak.')]);

                $_SESSION['flash_success'] = 'Banding ' . ($newStatus === 'accepted' ? 'diterima' : 'ditolak') . '.';
                header('Location: appeals.php');
                exit;
            } catch (Exception $e) {
                if ($ownTx && $pdo->inTransaction()) $pdo->rollBack();
                $error = 'Gagal memproses banding, coba lagi.';
            }
        }
    }
}

require '../includes/header.php';
?>

<p><a class="btn btn-ghost btn-sm" href="appeals.php">← Kembali ke daftar banding</a></p>

<?php if ($error): ?><div class="flash flash-err"><?= e($error) ?></div><?php endif; ?>

<div class="dash-header">
  <div>
    <h2 style="margin:0;">Banding <?= $appeal['appeal_type'] === 'suspension' ? 'Suspend' : 'Sengketa' ?> — <?= e($appeal['username']) ?></h2>
    <p class="section-sub">Diajukan <?= e(date('d M Y H:i', strtotime($appeal['created_at']))) ?> · Status: <?= e(appealStatusLabel($appeal['status'])) ?></p>
  </div>
  <span class="status-chip <?= appealStatusClass($appeal['status']) ?>"><?= e(appealStatusLabel($appeal['status'])) ?></span>
</div>

<div class="stat-row">
  <div class="stat-card"><b><?= (int)$appeal['strikes'] ?> / <?= STRIKES_TO_SUSPEND ?></b><span>Strike Saat Ini</span></div>
  <div class="stat-card"><b><?= (int)$appeal['suspended'] === 1 ? 'Ya' : 'Tidak' ?></b><span>Sedang Suspended</span></div>
  <div class="stat-card"><b><?= $appeal['strikes_at_submission'] !== null ? (int)$appeal['strikes_at_submission'] : '—' ?></b><span>Strike Saat Banding</span></div>
</div>

<div class="form-card">
  <h3>Alasan Banding</h3>
  <p><?= nl2br(e($appeal['reason'])) ?></p>
  <?php if (!empty($appeal['suspension_reason'])): ?>
    <p><b>Alasan suspend saat itu:</b> <?= e($appeal['suspension_reason']) ?></p>
  <?php endif; ?>
  <?php if ($appeal['evidence']): ?>
    <p><a class="btn btn-ghost btn-sm" href="../file.php?type=appeals&file=<?= e(urlencode($appeal['evidence'])) ?>" target="_blank">Buka Bukti Banding</a></p>
  <?php endif; ?>
</div>

<?php if ($dispute): ?>
  <div class="form-card">
    <h3>Sengketa Terkait</h3>
    <p><b><?= e($dispute['listing_title']) ?></b> · <?= e($dispute['listing_game']) ?> · <?= rupiah($dispute['listing_price'] ?? 0) ?></p>
    <p>Pembeli: <b><?= e($dispute['buyer_username']) ?></b> · Penjual: <b><?= e($dispute['seller_username']) ?></b></p>
    <p>Status: <span class="status-chip <?= disputeStatusClass($dispute['status']) ?>"><?= e(disputeStatusLabel($dispute['status'])) ?></span>
       <?= $dispute['outcome'] ? ' · Putusan: <b>' . e(disputeOutcomeLabel($dispute['outcome'])) . '</b>' : '' ?></p>
    <p><a class="btn btn-ghost btn-sm" href="../dispute_detail.php?id=<?= (int)$dispute['id'] ?>">Lihat Detail Sengketa</a></p>
  </div>
<?php endif; ?>

<div class="form-card">
  <h3>Riwayat Moderasi User</h3>
  <?php if (empty($logs)): ?>
    <p class="section-sub">Belum ada riwayat moderasi.</p>
  <?php else: ?>
    <ul class="simple-list">
      <?php foreach ($logs as $l): ?>
        <li><b><?= e($l['action']) ?></b> · <?= e(date('d M Y H:i', strtotime($l['created_at']))) ?><?= $l['note'] ? ' — ' . e($l['note']) : '' ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>

<?php if ($appeal['status'] === 'pending'): ?>
  <div class="form-card">
    <h3>Putusan Admin</h3>
    <form method="post">
      <?= csrfField() ?>
      <input type="hidden" name="id" value="<?= (int)$appeal['id'] ?>">
      <div class="field">
        <label>Catatan publik (dilihat user di halaman status)</label>
        <textarea name="public_note" maxlength="2000" rows="3" placeholder="Wajib saat menolak. Contoh: bukti belum cukup, silakan lengkapi."></textarea>
      </div>
      <div class="field">
        <label>Catatan internal (hanya admin)</label>
        <textarea name="internal_note" maxlength="5000" rows="3" placeholder="Pertimbangan internal, tidak ditampilkan ke user."></textarea>
      </div>
      <?php if ($appeal['appeal_type'] === 'suspension'): ?>
        <label class="check-label" style="margin-bottom:12px;">
          <input type="checkbox" name="reset_strikes" value="1">
          Reset strike user ke 0 jika banding diterima
        </label>
      <?php endif; ?>
      <div class="listing-actions">
        <button class="btn btn-primary" type="submit" name="action" value="accept" onclick="return confirm('Terima banding ini?');">Terima Banding</button>
        <button class="btn btn-danger" type="submit" name="action" value="reject" onclick="return confirm('Tolak banding ini? Catatan publik wajib diisi.');">Tolak Banding</button>
      </div>
    </form>
  </div>
<?php else: ?>
  <div class="form-card">
    <h3>Putusan</h3>
    <p><b>Status:</b> <?= e(appealStatusLabel($appeal['status'])) ?> · <?= $appeal['reviewed_at'] ? e(date('d M Y H:i', strtotime($appeal['reviewed_at']))) : '—' ?></p>
    <p><b>Catatan publik:</b><br><?= nl2br(e($appeal['public_note'] ?: '—')) ?></p>
    <p><b>Catatan internal:</b><br><?= nl2br(e($appeal['internal_note'] ?: '—')) ?></p>
  </div>
<?php endif; ?>

<?php require '../includes/footer.php'; ?>
