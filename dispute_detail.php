<?php
require 'config/database.php';
require 'includes/functions.php';

$base = '';
requireLogin($base);
ensureTrustColumns($pdo);
ensureTrustTables($pdo);

$me = (int)$_SESSION['user_id'];
$isAdmin = isAdmin();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$pageTitle = 'Detail Sengketa - SwiftStore';

$stmt = $pdo->prepare("SELECT d.*, l.title AS listing_title, l.game AS listing_game, l.price AS listing_price,
                              t.price AS trx_price, t.created_at AS trx_created_at, t.completed_at AS trx_completed_at,
                              b.username AS buyer_username, s.username AS seller_username, o.username AS opener_username,
                              r.id AS refund_id, r.amount AS refund_amount, r.status AS refund_status,
                              r.proof AS refund_proof, r.refunded_at AS refund_refunded_at, r.note AS refund_note,
                              r.created_at AS refund_created_at
                       FROM disputes d
                       JOIN listings l ON l.id = d.listing_id
                       JOIN transactions t ON t.id = d.transaction_id
                       JOIN users b ON b.id = d.buyer_id
                       JOIN users s ON s.id = d.seller_id
                       JOIN users o ON o.id = d.opened_by
                       LEFT JOIN refunds r ON r.dispute_id = d.id
                       WHERE d.id = ? LIMIT 1");
$stmt->execute([$id]);
$d = $stmt->fetch();

if (!$d) {
    $_SESSION['flash_error'] = 'Sengketa tidak ditemukan.';
    header('Location: ' . ($isAdmin ? 'admin/disputes.php' : 'my_orders.php'));
    exit;
}

$isBuyer = $me === (int)$d['buyer_id'];
$isSeller = $me === (int)$d['seller_id'];
$isParty = $isBuyer || $isSeller;
$isOpener = $me === (int)$d['opened_by'];
if (!$isParty && !$isAdmin) {
    $_SESSION['flash_error'] = 'Kamu tidak berhak melihat sengketa ini.';
    header('Location: my_orders.php');
    exit;
}

$returnUrl = $isAdmin ? 'admin/disputes.php' : ($isSeller ? 'my_sales.php' : 'my_orders.php');
$running = disputeIsRunning($d['status']);
$outcome = $d['outcome'] ?? '';
$deadlinePassed = $d['response_deadline'] && strtotime($d['response_deadline']) < time() && $running;
$myAppeal = null;
try {
    $aq = $pdo->prepare("SELECT * FROM appeals WHERE dispute_id = ? AND user_id = ? ORDER BY created_at DESC LIMIT 1");
    $aq->execute([$id, $me]);
    $myAppeal = $aq->fetch() ?: null;
} catch (Exception $e) {}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Sesi form kedaluwarsa, silakan coba lagi.';
    } else {
        $action = $_POST['action'] ?? '';

        // ---------- Pesan / tanggapan ----------
        if ($action === 'message' && ($isParty || $isAdmin)) {
            if (!$running) {
                $error = 'Sengketa ini sudah selesai; tidak bisa menambah pesan.';
            } else {
                $body = trim($_POST['body'] ?? '');
                $internal = $isAdmin && isset($_POST['internal']);
                if (mb_strlen($body) > 3000) {
                    $error = 'Pesan maksimal 3000 karakter.';
                } else {
                    $proof = null; $uploadError = null;
                    if (isset($_FILES['proof']) && ($_FILES['proof']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                        [$proof, $uploadError] = saveSecureUpload($_FILES['proof'], 'disputes', 'dispute_msg');
                    }
                    if ($uploadError) {
                        $error = $uploadError;
                    } elseif ($body === '' && !$proof) {
                        $error = 'Tulis pesan atau lampirkan bukti.';
                    } else {
                        $role = $isAdmin ? 'admin' : ($isBuyer ? 'buyer' : 'seller');
                        $ins = $pdo->prepare("INSERT INTO dispute_messages (dispute_id, user_id, role, body, proof, is_internal) VALUES (?, ?, ?, ?, ?, ?)");
                        $ins->execute([$id, $me, $role, ($body !== '' ? $body : null), $proof, $internal ? 1 : 0]);

                        if (!$internal && $isParty && $me !== (int)$d['opened_by'] && $d['status'] === 'awaiting_response') {
                            $pdo->prepare("UPDATE disputes SET status = 'under_review' WHERE id = ?")->execute([$id]);
                            $d['status'] = 'under_review';
                        }
                        if ($isAdmin && $internal) {
                            logModeration($pdo, $me, (int)$d['opened_by'], 'dispute_internal_note', mb_substr($body, 0, 500), 'dispute', $id);
                        }
                        if (!$internal) {
                            notifyDisputeEvent($pdo, $id, 'response', ['message' => 'Ada tanggapan baru.']);
                        }
                        $_SESSION['flash_success'] = $internal ? 'Catatan internal ditambahkan.' : 'Pesan terkirim.';
                        header('Location: dispute_detail.php?id=' . $id);
                        exit;
                    }
                }
            }
        }

        // ---------- Perpanjang deadline (admin) ----------
        elseif ($action === 'extend' && $isAdmin) {
            if (!$running) {
                $error = 'Sengketa sudah selesai.';
            } else {
                $pdo->prepare("UPDATE disputes
                               SET response_deadline = DATE_ADD(GREATEST(COALESCE(response_deadline, NOW()), NOW()), INTERVAL " . DISPUTE_RESPONSE_HOURS . " HOUR),
                                   extended_count = extended_count + 1
                               WHERE id = ?")->execute([$id]);
                logModeration($pdo, $me, (int)$d['buyer_id'], 'dispute_extend', 'Deadline tanggapan diperpanjang ' . DISPUTE_RESPONSE_HOURS . ' jam.', 'dispute', $id);
                notifyDisputeEvent($pdo, $id, 'response', ['message' => 'Deadline tanggapan diperpanjang ' . DISPUTE_RESPONSE_HOURS . ' jam.']);
                $_SESSION['flash_success'] = 'Deadline diperpanjang.';
                header('Location: dispute_detail.php?id=' . $id);
                exit;
            }
        }

        // ---------- Tarik sengketa ----------
        elseif ($action === 'withdraw' && ($isOpener || $isAdmin)) {
            if (!$running) {
                $error = 'Sengketa sudah selesai.';
            } else {
                $pdo->prepare("UPDATE disputes SET status = 'withdrawn', resolved_at = NOW(), resolved_by = ? WHERE id = ?")->execute([$me, $id]);
                logModeration($pdo, $isAdmin ? $me : null, (int)$d['buyer_id'], 'dispute_withdrawn', 'Sengketa ditarik.', 'dispute', $id);
                notifyDisputeEvent($pdo, $id, 'resolved', ['message' => 'Sengketa ditarik.']);
                $_SESSION['flash_success'] = 'Sengketa ditarik.';
                header('Location: dispute_detail.php?id=' . $id);
                exit;
            }
        }

        // ---------- Putusan admin ----------
        elseif ($action === 'resolve' && $isAdmin) {
            if (!$running) {
                $error = 'Sengketa sudah diputus.';
            } else {
                $newOutcome = $_POST['outcome'] ?? '';
                $decisionNote = trim($_POST['decision_note'] ?? '');
                $internalNote = trim($_POST['internal_note'] ?? '');
                $strikeSeller = isset($_POST['strike_seller']);
                $strikeBuyer = isset($_POST['strike_buyer']);
                $removeListing = isset($_POST['remove_listing']);
                if (!in_array($newOutcome, ['buyer_win', 'seller_win', 'dismissed'], true)) {
                    $error = 'Putusan tidak valid.';
                } elseif (mb_strlen($decisionNote) < 5) {
                    $error = 'Catatan putusan publik minimal 5 karakter.';
                } elseif (mb_strlen($internalNote) > 5000 || mb_strlen($decisionNote) > 2000) {
                    $error = 'Catatan terlalu panjang.';
                } else {
                    $ownTx = !$pdo->inTransaction();
                    try {
                        if ($ownTx) $pdo->beginTransaction();
                        $pdo->prepare("UPDATE disputes
                                       SET status = 'resolved', outcome = ?, decision_note = ?, internal_note = COALESCE(NULLIF(?, ''), internal_note),
                                           admin_note = ?, resolved_at = NOW(), resolved_by = ?, response_deadline = NULL
                                       WHERE id = ?")
                            ->execute([$newOutcome, $decisionNote, $internalNote, mb_substr($decisionNote, 0, 255), $me, $id]);

                        // Refund penuh otomatis dicatat untuk kemenangan pembeli.
                        if ($newOutcome === 'buyer_win') {
                            $amount = (float)$d['trx_price'];
                            $pdo->prepare("INSERT INTO refunds (dispute_id, transaction_id, buyer_id, seller_id, amount, status, created_by)
                                           VALUES (?, ?, ?, ?, ?, 'pending', ?)
                                           ON DUPLICATE KEY UPDATE amount = VALUES(amount), updated_at = NOW()")
                                ->execute([$id, (int)$d['transaction_id'], (int)$d['buyer_id'], (int)$d['seller_id'], $amount, $me]);
                        }

                        if ($strikeSeller) {
                            $s = addStrike($pdo, (int)$d['seller_id'], 'Sengketa: ' . $d['category'] . ' — ' . $decisionNote);
                            if ($s < 0) throw new Exception('Strike penjual gagal.');
                        }
                        if ($strikeBuyer) {
                            $s = addStrike($pdo, (int)$d['buyer_id'], 'Sengketa: ' . $d['category'] . ' — ' . $decisionNote);
                            if ($s < 0) throw new Exception('Strike pembeli gagal.');
                        }
                        if ($removeListing) {
                            $reason = 'Sengketa: ' . $d['category'] . ' — ' . $decisionNote;
                            $pdo->prepare("UPDATE listings SET status = 'removed', removed_reason = ?, removed_at = NOW() WHERE id = ?")
                                ->execute([$reason, (int)$d['listing_id']]);
                        }

                        logModeration($pdo, $me, (int)$d['seller_id'], 'dispute_resolved', $decisionNote, 'dispute', $id,
                            ['outcome' => $newOutcome, 'strike_seller' => $strikeSeller, 'strike_buyer' => $strikeBuyer, 'remove_listing' => $removeListing]);
                        if ($ownTx) $pdo->commit();

                        notifyDisputeEvent($pdo, $id, 'resolved', ['message' => 'Putusan: ' . disputeOutcomeLabel($newOutcome)]);
                        if ($newOutcome === 'buyer_win') {
                            notifyDisputeEvent($pdo, $id, 'refund', ['message' => 'Refund penuh menunggu diproses admin.']);
                        }
                        if ($strikeSeller) {
                            $cs = $pdo->prepare("SELECT strikes, suspended FROM users WHERE id = ?");
                            $cs->execute([(int)$d['seller_id']]);
                            $cu = $cs->fetch();
                            if ($cu && (int)$cu['suspended'] === 1) {
                                notifySuspensionEvent($pdo, (int)$d['seller_id'], false, 'Mencapai batas strike dari sengketa');
                            }
                        }
                        $_SESSION['flash_success'] = 'Sengketa diputus: ' . disputeOutcomeLabel($newOutcome) . '.';
                        header('Location: dispute_detail.php?id=' . $id);
                        exit;
                    } catch (Exception $e) {
                        if ($ownTx && $pdo->inTransaction()) $pdo->rollBack();
                        $error = 'Gagal menyimpan putusan: ' . $e->getMessage();
                    }
                }
            }
        }

        // ---------- Tandai refund sudah dikirim ----------
        elseif ($action === 'refund_done' && $isAdmin) {
            $refundId = (int)($_POST['refund_id'] ?? 0);
            $refundDate = trim($_POST['refunded_at'] ?? '');
            $refundNote = trim($_POST['refund_note'] ?? '');
            $refundProof = null; $uploadError = null;
            if (isset($_FILES['refund_proof']) && ($_FILES['refund_proof']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                [$refundProof, $uploadError] = saveSecureUpload($_FILES['refund_proof'], 'refunds', 'refund');
            }
            $ts = $refundDate !== '' ? strtotime($refundDate) : false;
            if (!$refundId) {
                $error = 'Refund tidak ditemukan.';
            } elseif ($uploadError) {
                $error = $uploadError;
            } elseif (!$refundProof && empty($d['refund_proof'])) {
                $error = 'Upload bukti refund dulu.';
            } elseif (!$ts) {
                $error = 'Isi tanggal refund yang valid.';
            } else {
                try {
                    $pdo->prepare("UPDATE refunds SET status='refunded', proof=COALESCE(?, proof), refunded_at=?, note=?, updated_at=NOW() WHERE id=? AND dispute_id=?")
                        ->execute([$refundProof, date('Y-m-d H:i:s', $ts), $refundNote !== '' ? $refundNote : null, $refundId, $id]);
                    logModeration($pdo, $me, (int)$d['buyer_id'], 'refund_marked', 'Refund ditandai sudah dikirim.', 'refund', $refundId);
                    notifyDisputeEvent($pdo, $id, 'refund', ['message' => 'Refund sudah ditandai dikirim.']);
                    $_SESSION['flash_success'] = 'Refund ditandai sudah dikirim.';
                    header('Location: dispute_detail.php?id=' . $id);
                    exit;
                } catch (Exception $e) {
                    $error = 'Gagal menyimpan refund.';
                }
            }
        }

        // ---------- Ajukan banding sengketa ----------
        elseif ($action === 'appeal' && $isParty) {
            $reason = trim($_POST['reason'] ?? '');
            $loserId = $outcome === 'buyer_win' ? (int)$d['seller_id'] : (($outcome === 'seller_win') ? (int)$d['buyer_id'] : 0);
            $canAppeal = $d['status'] === 'resolved'
                && in_array($outcome, ['buyer_win', 'seller_win'], true)
                && $me === $loserId
                && $d['resolved_at']
                && (time() - strtotime($d['resolved_at']) <= DISPUTE_APPEAL_DAYS * 86400);
            if (!$canAppeal) {
                $error = 'Kamu tidak memenuhi syarat banding (hanya pihak yang kalah, maksimal ' . DISPUTE_APPEAL_DAYS . ' hari).';
            } elseif ($myAppeal && $myAppeal['status'] === 'pending') {
                $error = 'Banding untuk sengketa ini masih menunggu review.';
            } elseif (mb_strlen($reason) < 20) {
                $error = 'Alasan banding minimal 20 karakter.';
            } elseif (mb_strlen($reason) > 2000) {
                $error = 'Alasan banding maksimal 2000 karakter.';
            } else {
                $evidence = null; $uploadError = null;
                if (isset($_FILES['evidence']) && ($_FILES['evidence']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    [$evidence, $uploadError] = saveSecureUpload($_FILES['evidence'], 'appeals', 'appeal_dispute');
                }
                if ($uploadError) {
                    $error = $uploadError;
                } else {
                    $code = generateAppealCode();
                    try {
                        $ins = $pdo->prepare("INSERT INTO appeals
                            (user_id, appeal_type, dispute_id, code_hash, reason, evidence, strikes_at_submission, status)
                            VALUES (?, 'dispute', ?, ?, ?, ?, ?, 'pending')");
                        $us = $pdo->prepare("SELECT strikes FROM users WHERE id = ?");
                        $us->execute([$me]);
                        $strikes = (int)($us->fetch()['strikes'] ?? 0);
                        $ins->execute([$me, $id, hashAppealCode($code), $reason, $evidence, $strikes]);
                        $appealId = (int)$pdo->lastInsertId();
                        logModeration($pdo, null, $me, 'appeal_submitted', 'Banding sengketa diajukan.', 'appeal', $appealId);
                        notifyAppealEvent($pdo, $appealId, 'submitted');
                        $_SESSION['flash_success'] = 'Banding sengketa terkirim. Admin akan meninjau.';
                        header('Location: dispute_detail.php?id=' . $id);
                        exit;
                    } catch (Exception $e) {
                        if ($evidence) { $p = secureUploadPath('appeals', $evidence); if ($p) @unlink($p); }
                        $error = 'Gagal mengirim banding.';
                    }
                }
            }
        }
    }
}

// Ambil thread (internal hanya untuk admin).
$msgSql = "SELECT m.*, u.username FROM dispute_messages m LEFT JOIN users u ON u.id = m.user_id
           WHERE m.dispute_id = ?" . ($isAdmin ? '' : ' AND m.is_internal = 0') . "
           ORDER BY m.created_at ASC, m.id ASC";
$ms = $pdo->prepare($msgSql);
$ms->execute([$id]);
$messages = $ms->fetchAll();

$appealHistory = [];
if ($isAdmin) {
    $ah = $pdo->prepare("SELECT a.*, u.username FROM appeals a JOIN users u ON u.id = a.user_id WHERE a.dispute_id = ? ORDER BY a.created_at DESC");
    $ah->execute([$id]);
    $appealHistory = $ah->fetchAll();
}

require 'includes/header.php';
?>

<p><a class="btn btn-ghost btn-sm" href="<?= e($returnUrl) ?>">← Kembali</a></p>

<?php if ($error): ?><div class="flash flash-err"><?= e($error) ?></div><?php endif; ?>

<div class="dash-header">
  <div>
    <h2 style="margin:0;"><?= e($d['listing_title']) ?></h2>
    <p class="section-sub"><?= e($d['listing_game']) ?> · <?= rupiah($d['trx_price']) ?> · dibuka oleh <b><?= e($d['opener_username']) ?></b></p>
  </div>
  <span class="status-chip <?= disputeStatusClass($d['status']) ?>"><?= e(disputeStatusLabel($d['status'])) ?></span>
</div>

<div class="stat-row">
  <div class="stat-card"><b><?= e($d['category']) ?></b><span>Kategori</span></div>
  <div class="stat-card"><b><?= $outcome ? e(disputeOutcomeLabel($outcome)) : '—' ?></b><span>Putusan</span></div>
  <div class="stat-card"><b><?= $d['response_deadline'] ? e(date('d M Y H:i', strtotime($d['response_deadline']))) : '—' ?></b><span>Deadline Tanggapan</span></div>
</div>

<?php if ($deadlinePassed): ?>
  <div class="flash flash-err">Deadline tanggapan sudah lewat. Admin tetap bisa memutus atau memperpanjang.</div>
<?php endif; ?>

<div class="form-card">
  <h3>Ringkasan</h3>
  <p>Pembeli: <b><?= e($d['buyer_username']) ?></b> · Penjual: <b><?= e($d['seller_username']) ?></b></p>
  <p><?= nl2br(e($d['detail'] ?: 'Tidak ada keterangan tambahan.')) ?></p>
  <?php if ($d['proof']): ?>
    <p><a class="btn btn-ghost btn-sm" href="<?= e(disputeProofUrl($d['proof'])) ?>" target="_blank">Lihat Bukti Awal</a></p>
  <?php endif; ?>
  <?php if ($d['decision_note']): ?>
    <div class="flash flash-ok"><b>Putusan admin:</b><br><?= nl2br(e($d['decision_note'])) ?></div>
  <?php endif; ?>
  <?php if ($isAdmin && $d['internal_note']): ?>
    <div class="flash flash-warn"><b>Catatan internal (hanya admin):</b><br><?= nl2br(e($d['internal_note'])) ?></div>
  <?php endif; ?>
</div>

<?php if ($d['refund_id']): ?>
  <div class="form-card">
    <h3>Refund</h3>
    <div class="stat-row">
      <div class="stat-card"><b><?= rupiah($d['refund_amount']) ?></b><span>Nominal (penuh)</span></div>
      <div class="stat-card"><b><?= e(refundStatusLabel($d['refund_status'])) ?></b><span>Status</span></div>
      <div class="stat-card"><b><?= $d['refund_refunded_at'] ? e(date('d M Y', strtotime($d['refund_refunded_at']))) : '—' ?></b><span>Tanggal Refund</span></div>
    </div>
    <?php if ($d['refund_note']): ?><p><?= nl2br(e($d['refund_note'])) ?></p><?php endif; ?>
    <?php if ($d['refund_proof']): ?><p><a class="btn btn-ghost btn-sm" href="<?= e(refundProofUrl($d['refund_proof'])) ?>" target="_blank">Lihat Bukti Refund</a></p><?php endif; ?>
    <?php if ($isAdmin && $d['refund_status'] !== 'refunded'): ?>
      <form method="post" enctype="multipart/form-data" style="margin-top:10px;">
        <?= csrfField() ?>
        <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
        <input type="hidden" name="action" value="refund_done">
        <input type="hidden" name="refund_id" value="<?= (int)$d['refund_id'] ?>">
        <div class="field"><label>Tanggal refund *</label><input type="datetime-local" name="refunded_at" required></div>
        <div class="field"><label>Bukti transfer refund *</label><input type="file" name="refund_proof" accept="image/png,image/jpeg,image/webp,application/pdf" <?= $d['refund_proof'] ? '' : 'required' ?>></div>
        <div class="field"><label>Catatan refund</label><textarea name="refund_note" maxlength="500" rows="2"></textarea></div>
        <button class="btn btn-primary btn-sm" type="submit">Tandai Refund Sudah Dikirim</button>
      </form>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="form-card">
  <h3>Percakapan &amp; Bukti</h3>
  <?php if (empty($messages)): ?>
    <p class="section-sub">Belum ada pesan.</p>
  <?php else: ?>
    <div class="dispute-thread">
      <?php foreach ($messages as $m): ?>
        <div class="thread-item <?= (int)$m['is_internal'] === 1 ? 'internal' : '' ?>">
          <div class="thread-head">
            <b><?= e($m['username'] ?: 'Sistem') ?></b>
            <span class="badge-role"><?= e($m['role']) ?></span>
            <?php if ((int)$m['is_internal'] === 1): ?><span class="status-chip status-pending">Internal</span><?php endif; ?>
            <span class="notif-meta"><?= e(date('d M Y H:i', strtotime($m['created_at']))) ?></span>
          </div>
          <?php if ($m['body']): ?><div class="thread-body"><?= nl2br(e($m['body'])) ?></div><?php endif; ?>
          <?php if ($m['proof']): ?><a class="btn btn-ghost btn-sm" href="<?= e(disputeProofUrl($m['proof'])) ?>" target="_blank">Lihat Bukti</a><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($running): ?>
    <form method="post" enctype="multipart/form-data" style="margin-top:14px;">
      <?= csrfField() ?>
      <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
      <input type="hidden" name="action" value="message">
      <div class="field"><label>Pesan / tanggapan</label><textarea name="body" maxlength="3000" rows="3" placeholder="Tulis tanggapan, kronologi, atau klarifikasi."></textarea></div>
      <div class="field"><label>Lampiran bukti (opsional)</label><input type="file" name="proof" accept="image/png,image/jpeg,image/webp,application/pdf"></div>
      <?php if ($isAdmin): ?>
        <label class="check-label"><input type="checkbox" name="internal" value="1"> Catatan internal (tidak dilihat user)</label>
      <?php endif; ?>
      <button class="btn btn-primary btn-sm" type="submit">Kirim</button>
    </form>
  <?php endif; ?>
</div>

<?php if ($isAdmin && $running): ?>
  <div class="form-card">
    <h3>Putusan Admin</h3>
    <p class="section-sub">Putusan bersifat netral. Sanksi dipilih terpisah dari hasil.</p>
    <form method="post">
      <?= csrfField() ?>
      <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
      <input type="hidden" name="action" value="resolve">
      <div class="field">
        <label>Hasil *</label>
        <select name="outcome" required>
          <option value="">— Pilih —</option>
          <option value="buyer_win">Menang: Pembeli (refund penuh otomatis dicatat)</option>
          <option value="seller_win">Menang: Penjual</option>
          <option value="dismissed">Ditolak / tidak terbukti</option>
        </select>
      </div>
      <div class="field">
        <label>Catatan putusan publik *</label>
        <textarea name="decision_note" maxlength="2000" rows="3" required placeholder="Alasan putusan yang bisa dilihat kedua pihak."></textarea>
      </div>
      <div class="field">
        <label>Catatan internal (hanya admin)</label>
        <textarea name="internal_note" maxlength="5000" rows="2"></textarea>
      </div>
      <div class="check-row">
        <label class="check-label"><input type="checkbox" name="remove_listing" value="1"> Amankan / hapus listing</label>
        <label class="check-label"><input type="checkbox" name="strike_seller" value="1"> Tambah strike penjual</label>
        <label class="check-label"><input type="checkbox" name="strike_buyer" value="1"> Tambah strike pembeli</label>
      </div>
      <button class="btn btn-primary" type="submit" onclick="return confirm('Simpan putusan ini?');">Simpan Putusan</button>
    </form>

    <hr style="border-color:var(--line);margin:16px 0;">
    <form method="post" class="inline-form">
      <?= csrfField() ?>
      <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
      <input type="hidden" name="action" value="extend">
      <button class="btn btn-ghost btn-sm" type="submit">Perpanjang Deadline <?= DISPUTE_RESPONSE_HOURS ?> Jam</button>
    </form>
  </div>
<?php endif; ?>

<?php if (($isOpener || $isAdmin) && $running): ?>
  <div class="form-card">
    <h3>Tarik Sengketa</h3>
    <form method="post" onsubmit="return confirm('Tarik sengketa ini?');">
      <?= csrfField() ?>
      <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
      <input type="hidden" name="action" value="withdraw">
      <button class="btn btn-danger btn-sm" type="submit">Tarik Sengketa</button>
    </form>
  </div>
<?php endif; ?>

<?php
$loserId = $outcome === 'buyer_win' ? (int)$d['seller_id'] : (($outcome === 'seller_win') ? (int)$d['buyer_id'] : 0);
$appealEligible = $isParty && !$isAdmin && $d['status'] === 'resolved' && in_array($outcome, ['buyer_win','seller_win'], true)
    && $me === $loserId && $d['resolved_at'] && (time() - strtotime($d['resolved_at']) <= DISPUTE_APPEAL_DAYS * 86400);
?>
<?php if ($myAppeal): ?>
  <div class="form-card">
    <h3>Banding Sengketa</h3>
    <p>Status: <span class="status-chip <?= appealStatusClass($myAppeal['status']) ?>"><?= e(appealStatusLabel($myAppeal['status'])) ?></span></p>
    <p>Diajukan <?= e(date('d M Y H:i', strtotime($myAppeal['created_at']))) ?></p>
    <?php if ($myAppeal['public_note']): ?><p><b>Catatan admin:</b><br><?= nl2br(e($myAppeal['public_note'])) ?></p><?php endif; ?>
  </div>
<?php elseif ($appealEligible): ?>
  <div class="form-card">
    <h3>Ajukan Banding Sengketa</h3>
    <p class="section-sub">Hanya pihak yang kalah, maksimal <?= DISPUTE_APPEAL_DAYS ?> hari setelah putusan. Banding ditinjau admin.</p>
    <form method="post" enctype="multipart/form-data">
      <?= csrfField() ?>
      <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
      <input type="hidden" name="action" value="appeal">
      <div class="field"><label>Alasan banding *</label><textarea name="reason" minlength="20" maxlength="2000" rows="4" required placeholder="Jelaskan bukti/argumen baru yang belum dipertimbangkan."></textarea></div>
      <div class="field"><label>Bukti tambahan (opsional)</label><input type="file" name="evidence" accept="image/png,image/jpeg,image/webp,application/pdf"></div>
      <button class="btn btn-primary btn-sm" type="submit">Kirim Banding</button>
    </form>
  </div>
<?php endif; ?>

<?php if ($isAdmin && !empty($appealHistory)): ?>
  <div class="form-card">
    <h3>Riwayat Banding Sengketa</h3>
    <div class="simple-list">
      <?php foreach ($appealHistory as $a): ?>
        <div class="notif-item">
          <div class="notif-body">
            <div class="notif-title"><?= e($a['username']) ?> · <?= e(appealStatusLabel($a['status'])) ?></div>
            <div class="notif-text"><?= nl2br(e($a['reason'])) ?></div>
            <div class="notif-meta"><?= e(date('d M Y H:i', strtotime($a['created_at']))) ?></div>
          </div>
          <a class="btn btn-ghost btn-sm" href="admin/review_appeal.php?id=<?= (int)$a['id'] ?>">Tinjau</a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
