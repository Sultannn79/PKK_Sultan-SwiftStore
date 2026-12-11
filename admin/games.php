<?php
require '../config/database.php';
require '../includes/functions.php';

$base = '../';
requireAdmin($base);

$pageTitle = 'Kelola Game - SwiftStore';

// Pastikan tabel games ada + seed awal.
getGames($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_error'] = 'Sesi form kedaluwarsa, silakan coba lagi.';
        header('Location: games.php');
        exit;
    }
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 50) {
            $_SESSION['flash_error'] = 'Nama game harus 2–50 karakter.';
        } else {
            try {
                $ins = $pdo->prepare("INSERT INTO games (name) VALUES (?)");
                $ins->execute([$name]);
                $_SESSION['flash_success'] = 'Game "' . $name . '" berhasil ditambahkan.';
            } catch (PDOException $e) {
                $_SESSION['flash_error'] = 'Game "' . $name . '" sudah ada.';
            }
        }
        header('Location: games.php');
        exit;
    }

    if ($action === 'rename') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $stmt = $pdo->prepare("SELECT * FROM games WHERE id = ?");
        $stmt->execute([$id]);
        $old = $stmt->fetch();
        if (!$old) {
            $_SESSION['flash_error'] = 'Game tidak ditemukan.';
        } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 50) {
            $_SESSION['flash_error'] = 'Nama game harus 2–50 karakter.';
        } elseif ($name === $old['name']) {
            $_SESSION['flash_error'] = 'Nama tidak berubah.';
        } else {
            try {
                $pdo->beginTransaction();
                $upd = $pdo->prepare("UPDATE games SET name = ? WHERE id = ?");
                $upd->execute([$name, $id]);
                // Ikut rename di listing yang sudah memakai nama lama.
                $updList = $pdo->prepare("UPDATE listings SET game = ? WHERE game = ?");
                $updList->execute([$name, $old['name']]);
                $pdo->commit();
                $_SESSION['flash_success'] = 'Game "' . $old['name'] . '" diubah menjadi "' . $name . '".';
            } catch (PDOException $e) {
                $pdo->rollBack();
                $_SESSION['flash_error'] = 'Gagal rename. Nama "' . $name . '" kemungkinan sudah dipakai.';
            }
        }
        header('Location: games.php');
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM games WHERE id = ?");
        $stmt->execute([$id]);
        $g = $stmt->fetch();
        if (!$g) {
            $_SESSION['flash_error'] = 'Game tidak ditemukan.';
        } else {
            $cnt = $pdo->prepare("SELECT COUNT(*) c FROM listings WHERE game = ?");
            $cnt->execute([$g['name']]);
            $used = (int)$cnt->fetch()['c'];
            if ($used > 0) {
                $_SESSION['flash_error'] = 'Game "' . $g['name'] . '" masih dipakai ' . $used . ' listing. Rename dulu atau hapus listingnya.';
            } else {
                $del = $pdo->prepare("DELETE FROM games WHERE id = ?");
                $del->execute([$id]);
                $_SESSION['flash_success'] = 'Game "' . $g['name'] . '" dihapus.';
            }
        }
        header('Location: games.php');
        exit;
    }
}

$games = $pdo->query("SELECT g.*,
    (SELECT COUNT(*) FROM listings WHERE listings.game = g.name) AS listing_count
    FROM games g ORDER BY g.name ASC")->fetchAll();

require '../includes/header.php';
?>

<p class="section-sub">Tambah kategori game baru (cth: HOK, Honor of Kings) — langsung muncul di filter beranda &amp; form Jual Akun</p>

<div class="tabbar">
  <a href="index.php">Ringkasan</a>
  <a href="listings.php">Semua Listing</a>
  <a href="users.php">Semua User</a>
  <a class="active" href="games.php">Kelola Game</a>
  <a href="genres.php">Kelola Genre</a>
  <a href="reports.php">Laporan<?php $pc = isset($pdo) ? getPendingReportCount($pdo) : 0; if ($pc > 0): ?> (<?= (int)$pc ?>)<?php endif; ?></a>
  <a href="disputes.php">Sengketa<?php $dc = isset($pdo) ? getOpenDisputeCount($pdo) : 0; if ($dc > 0): ?> (<?= (int)$dc ?>)<?php endif; ?></a>
  <a href="appeals.php">Banding<?php $ac = getPendingAppealCount($pdo); if ($ac > 0): ?> (<?= (int)$ac ?>)<?php endif; ?></a>
</div>

<div class="form-card wide" style="margin-bottom:24px;">
  <h2>Tambah Game Baru</h2>
  <p class="sub">Maksimal 50 karakter, nama harus unik.</p>
  <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="add">
    <input class="filter" type="text" name="name" maxlength="50" placeholder="Contoh: HOK / Honor of Kings" required style="flex:1;min-width:200px;">
    <button class="btn btn-primary" type="submit">+ Tambah</button>
  </form>
</div>

<?php if (empty($games)): ?>
  <div class="empty-state"><h3>Belum ada game</h3></div>
<?php else: ?>
  <div class="table-wrap">
  <table>
    <thead><tr><th>Nama Game</th><th>Listing Terpakai</th><th>Ditambahkan</th><th>Aksi</th></tr></thead>
    <tbody>
      <?php foreach ($games as $g): ?>
        <tr>
          <td><b><?= e($g['name']) ?></b></td>
          <td><?= (int)$g['listing_count'] ?> listing</td>
          <td><?= e(date('d M Y', strtotime($g['created_at']))) ?></td>
          <td class="actions">
            <form class="inline-form" method="post" style="display:inline-flex;gap:6px;">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="rename">
              <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
              <input class="filter" type="text" name="name" value="<?= e($g['name']) ?>" maxlength="50" required style="max-width:180px;">
              <button class="btn btn-ghost btn-sm" type="submit" onclick="return confirm('Rename game ini? Listing yang memakai nama lama ikut berubah.');">Rename</button>
            </form>
            <form class="inline-form" method="post" action="games.php" onsubmit="return confirm('Hapus game <?= e($g['name']) ?>?');" style="display:inline;">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
              <button class="btn btn-danger btn-sm" type="submit" <?= ((int)$g['listing_count'] > 0) ? 'disabled title="Masih dipakai listing"' : '' ?>>Hapus</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>

<?php require '../includes/footer.php'; ?>
