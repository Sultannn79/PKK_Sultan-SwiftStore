<?php
require '../config/database.php';
require '../includes/functions.php';

$base = '../';
requireAdmin($base);
ensureTrustColumns($pdo);
ensureTrustTables($pdo);

$pageTitle = 'Banding - SwiftStore';

$status = $_GET['status'] ?? 'pending';
if (!in_array($status, ['pending', 'accepted', 'rejected', 'withdrawn', ''], true)) $status = 'pending';
$type = $_GET['type'] ?? '';
if (!in_array($type, ['', 'suspension', 'dispute'], true)) $type = '';

$sql = "SELECT a.*, u.username, u.email, u.phone, u.suspended, u.strikes, u.suspended_reason,
               d.category AS dispute_category, d.status AS dispute_status,
               l.title AS listing_title
        FROM appeals a
        JOIN users u ON u.id = a.user_id
        LEFT JOIN disputes d ON d.id = a.dispute_id
        LEFT JOIN listings l ON l.id = d.listing_id";
$where = [];
$params = [];
if ($status !== '') { $where[] = 'a.status = ?'; $params[] = $status; }
if ($type !== '') { $where[] = 'a.appeal_type = ?'; $params[] = $type; }
if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$sql .= ' ORDER BY a.created_at DESC LIMIT 200';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$pendingCount = getPendingAppealCount($pdo);

require '../includes/header.php';
?>

<p class="section-sub">Banding suspend dan banding sengketa. Banding suspend diverifikasi lewat username + password, jadi tidak ada OTP/WA.</p>

<div class="tabbar">
  <a href="index.php">Ringkasan</a>
  <a href="listings.php">Semua Listing</a>
  <a href="users.php">Semua User</a>
  <a href="games.php">Kelola Game</a>
  <a href="genres.php">Kelola Genre</a>
  <a href="reports.php">Laporan<?php $pc = getPendingReportCount($pdo); if ($pc > 0): ?> (<?= (int)$pc ?>)<?php endif; ?></a>
  <a href="disputes.php">Sengketa<?php $dc = getOpenDisputeCount($pdo); if ($dc > 0): ?> (<?= (int)$dc ?>)<?php endif; ?></a>
  <a class="active" href="appeals.php">Banding<?php if ($pendingCount > 0): ?> (<?= (int)$pendingCount ?>)<?php endif; ?></a>
</div>

<form class="toolbar" method="get">
  <select class="filter" name="status" onchange="this.form.submit()">
    <option value="pending" <?= $status==='pending'?'selected':'' ?>>Menunggu</option>
    <option value="accepted" <?= $status==='accepted'?'selected':'' ?>>Diterima</option>
    <option value="rejected" <?= $status==='rejected'?'selected':'' ?>>Ditolak</option>
    <option value="" <?= $status===''?'selected':'' ?>>Semua Status</option>
  </select>
  <select class="filter" name="type" onchange="this.form.submit()">
    <option value="" <?= $type===''?'selected':'' ?>>Semua Jenis</option>
    <option value="suspension" <?= $type==='suspension'?'selected':'' ?>>Suspend</option>
    <option value="dispute" <?= $type==='dispute'?'selected':'' ?>>Sengketa</option>
  </select>
</form>

<?php if (empty($rows)): ?>
  <div class="empty-state"><h3>Tidak ada banding</h3><p><?= $status==='pending' ? 'Tidak ada banding yang menunggu review.' : 'Belum ada banding dengan filter ini.' ?></p></div>
<?php else: ?>
  <div class="table-wrap">
  <table>
    <thead><tr><th>User</th><th>Jenis</th><th>Alasan</th><th>Konteks</th><th>Bukti</th><th>Status</th><th>Diajukan</th><th>Aksi</th></tr></thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td>
            <b><?= e($r['username']) ?></b><br>
            <span style="font-size:12px;color:var(--muted);"><?= e($r['email'] ?: 'email belum diisi') ?></span><br>
            <span style="font-size:12px;color:var(--muted);">Strike <?= (int)$r['strikes'] ?>/<?= STRIKES_TO_SUSPEND ?><?= (int)$r['suspended']===1 ? ' · Suspended' : '' ?></span>
          </td>
          <td><?= $r['appeal_type'] === 'suspension' ? 'Suspend' : 'Sengketa' ?></td>
          <td style="max-width:280px;"><?= nl2br(e(mb_substr($r['reason'], 0, 240))) ?><?= mb_strlen($r['reason']) > 240 ? '…' : '' ?></td>
          <td style="max-width:240px;">
            <?php if ($r['appeal_type'] === 'suspension'): ?>
              <?= e($r['suspension_reason'] ?: '—') ?>
            <?php else: ?>
              <?= e($r['listing_title'] ?: '—') ?><br>
              <span style="font-size:12px;color:var(--muted);"><?= e($r['dispute_category'] ?: '') ?> · <?= e(disputeStatusLabel($r['dispute_status'] ?: '')) ?></span>
            <?php endif; ?>
          </td>
          <td><?= $r['evidence'] ? '<a class="proof-view" href="../file.php?type=appeals&file=' . e(urlencode($r['evidence'])) . '" target="_blank" style="text-decoration:underline;">Lihat</a>' : '<span style="color:var(--muted);">—</span>' ?></td>
          <td><span class="status-chip <?= appealStatusClass($r['status']) ?>"><?= e(appealStatusLabel($r['status'])) ?></span></td>
          <td><?= e(date('d M Y H:i', strtotime($r['created_at']))) ?></td>
          <td class="actions">
            <a class="btn btn-primary btn-sm" href="review_appeal.php?id=<?= (int)$r['id'] ?>"><?= $r['status']==='pending' ? 'Tinjau' : 'Lihat' ?></a>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>

<?php require '../includes/footer.php'; ?>
