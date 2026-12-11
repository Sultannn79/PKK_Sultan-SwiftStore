<?php
require '../config/database.php';
require '../includes/functions.php';

$base = '../';
requireAdmin($base);
ensureTrustColumns($pdo);
ensureTrustTables($pdo);

$pageTitle = 'Sengketa Transaksi - SwiftStore';

$statusFilter = $_GET['status'] ?? 'running';
if (!in_array($statusFilter, ['', 'running', 'resolved', 'withdrawn'], true)) $statusFilter = 'running';

$sql = "SELECT d.*,
        l.title AS listing_title, l.game AS listing_game, l.price AS listing_price, l.status AS listing_status,
        b.username AS buyer_username, s.username AS seller_username, o.username AS opener_username,
        r.status AS refund_status, r.amount AS refund_amount
        FROM disputes d
        JOIN listings l ON l.id = d.listing_id
        JOIN users b ON b.id = d.buyer_id
        JOIN users s ON s.id = d.seller_id
        JOIN users o ON o.id = d.opened_by
        LEFT JOIN refunds r ON r.dispute_id = d.id";
$params = [];
if ($statusFilter === 'running') {
    $sql .= " WHERE d.status IN ('open','awaiting_response','under_review')";
} elseif ($statusFilter === 'resolved') {
    $sql .= " WHERE d.status = 'resolved'";
} elseif ($statusFilter === 'withdrawn') {
    $sql .= " WHERE d.status IN ('withdrawn','cancelled')";
}
$sql .= " ORDER BY d.created_at DESC LIMIT 300";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$openCount = getOpenDisputeCount($pdo);
$pendingAppeals = getPendingAppealCount($pdo);

require '../includes/header.php';
?>

<p class="section-sub">Sengketa bisa dibuka pembeli maupun penjual. Putusan dan sanksi dipisah; refund penuh dicatat terpisah dengan bukti dan tanggal.</p>

<div class="tabbar">
  <a href="index.php">Ringkasan</a>
  <a href="listings.php">Semua Listing</a>
  <a href="users.php">Semua User</a>
  <a href="games.php">Kelola Game</a>
  <a href="genres.php">Kelola Genre</a>
  <a href="reports.php">Laporan<?php $pc = getPendingReportCount($pdo); if ($pc > 0): ?> (<?= (int)$pc ?>)<?php endif; ?></a>
  <a class="active" href="disputes.php">Sengketa<?php if ($openCount > 0): ?> (<?= (int)$openCount ?>)<?php endif; ?></a>
  <a href="appeals.php">Banding<?php if ($pendingAppeals > 0): ?> (<?= (int)$pendingAppeals ?>)<?php endif; ?></a>
</div>

<form class="toolbar" method="get">
  <select class="filter" name="status" onchange="this.form.submit()">
    <option value="running" <?= $statusFilter==='running'?'selected':'' ?>>Berjalan</option>
    <option value="resolved" <?= $statusFilter==='resolved'?'selected':'' ?>>Selesai / Diputus</option>
    <option value="withdrawn" <?= $statusFilter==='withdrawn'?'selected':'' ?>>Ditarik / Dibatalkan</option>
    <option value="" <?= $statusFilter===''?'selected':'' ?>>Semua</option>
  </select>
</form>

<?php if (empty($rows)): ?>
  <div class="empty-state"><h3>Tidak ada sengketa</h3><p><?= $statusFilter==='running' ? 'Tidak ada sengketa berjalan. Kerja bagus!' : 'Belum ada sengketa dengan status ini.' ?></p></div>
<?php else: ?>
  <div class="table-wrap">
  <table>
    <thead><tr><th>Transaksi</th><th>Pembuka</th><th>Kategori</th><th>Status</th><th>Putusan</th><th>Refund</th><th>Dibuka</th><th>Aksi</th></tr></thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td>
            <b><?= e($r['listing_title']) ?></b><br>
            <span style="color:var(--muted);font-size:12px;"><?= e($r['listing_game']) ?> · <?= rupiah($r['listing_price']) ?> · pembeli <b><?= e($r['buyer_username']) ?></b> vs penjual <b><?= e($r['seller_username']) ?></b></span>
          </td>
          <td><?= e($r['opener_username']) ?></td>
          <td><b><?= e($r['category']) ?></b><?php if ($r['detail']): ?><br><span style="font-size:12px;"><?= e(mb_substr($r['detail'], 0, 160)) ?><?= mb_strlen($r['detail']) > 160 ? '…' : '' ?></span><?php endif; ?></td>
          <td><span class="status-chip <?= disputeStatusClass($r['status']) ?>"><?= e(disputeStatusLabel($r['status'])) ?></span></td>
          <td><?= $r['outcome'] ? e(disputeOutcomeLabel($r['outcome'])) : '<span style="color:var(--muted);">—</span>' ?></td>
          <td><?= $r['refund_status'] ? e(refundStatusLabel($r['refund_status'])) . '<br><span style="font-size:12px;color:var(--muted);">' . rupiah($r['refund_amount']) . '</span>' : '<span style="color:var(--muted);">—</span>' ?></td>
          <td><?= e(date('d M Y H:i', strtotime($r['created_at']))) ?></td>
          <td class="actions"><a class="btn btn-primary btn-sm" href="../dispute_detail.php?id=<?= (int)$r['id'] ?>">Tinjau</a></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>

<?php require '../includes/footer.php'; ?>
