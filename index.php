<?php
require 'config/database.php';
require 'includes/functions.php';

$base = '';
releaseExpiredOrders($pdo);
ensureGenreColumn($pdo);
ensureTrustColumns($pdo);
$gamesList = getGames($pdo);
$genresList = getGenres($pdo);
$pageTitle = 'SwiftStore — Jual Beli Akun Game';

$game = trim($_GET['game'] ?? '');
$genre = trim($_GET['genre'] ?? '');
$q = trim($_GET['q'] ?? '');
$minPrice = trim($_GET['min_price'] ?? '');
$maxPrice = trim($_GET['max_price'] ?? '');
$sort = $_GET['sort'] ?? 'new';
if (!in_array($sort, ['new', 'cheap', 'pricey'], true)) $sort = 'new';

// Bersihkan input harga: "Rp 2.000.000" / "2,000,000" -> 2000000.
function cleanPrice($raw) {
    $digits = preg_replace('/[^0-9]/', '', (string)$raw);
    if ($digits === '' || $digits === null) return null;
    $val = (int)$digits;
    return $val > 0 ? $val : null;
}
$minVal = $minPrice !== '' ? cleanPrice($minPrice) : null;
$maxVal = $maxPrice !== '' ? cleanPrice($maxPrice) : null;
// Tukarkan kalau min lebih besar dari max.
if ($minVal !== null && $maxVal !== null && $minVal > $maxVal) {
    [$minVal, $maxVal] = [$maxVal, $minVal];
}

$sql = "SELECT listings.*, users.username AS seller_username
        FROM listings
        JOIN users ON users.id = listings.seller_id
        WHERE listings.status = 'active' AND users.suspended = 0";
$params = [];
if ($game !== '') {
    $sql .= " AND listings.game = ?";
    $params[] = $game;
}
if ($genre !== '') {
    $sql .= " AND listings.genre = ?";
    $params[] = $genre;
}
if ($q !== '') {
    // Kalau yang diketik angka (misal "2000000" / "Rp 2.000.000"), cocokkan juga ke harga pas.
    $qNum = cleanPrice($q);
    // Escape % dan _ agar input user tidak menjadi wildcard pencarian.
    $qLike = '%' . likeEscape($q) . '%';
    $sql .= " AND (listings.title LIKE ? OR listings.game LIKE ? OR listings.description LIKE ?";
    $params[] = $qLike;
    $params[] = $qLike;
    $params[] = $qLike;
    if ($qNum !== null) {
        $sql .= " OR listings.price = ?";
        $params[] = $qNum;
    }
    $sql .= ")";
}
if ($minVal !== null) {
    $sql .= " AND listings.price >= ?";
    $params[] = $minVal;
}
if ($maxVal !== null) {
    $sql .= " AND listings.price <= ?";
    $params[] = $maxVal;
}
if ($sort === 'cheap') {
    $sql .= " ORDER BY listings.price ASC, listings.created_at DESC";
} elseif ($sort === 'pricey') {
    $sql .= " ORDER BY listings.price DESC, listings.created_at DESC";
} else {
    $sql .= " ORDER BY listings.created_at DESC";
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$listings = $stmt->fetchAll();

require 'includes/header.php';
?>

<section class="hero">
  <h1><?= e(t('hero.title')) ?></h1>
  <p><?= e(t('hero.subtitle')) ?></p>
  <?php if (!isLoggedIn()): ?>
    <a class="btn btn-primary" href="register.php"><?= e(t('hero.cta_guest')) ?></a>
  <?php elseif (!isAdmin()): ?>
    <a class="btn btn-primary" href="sell.php"><?= e(t('hero.cta_user')) ?></a>
  <?php endif; ?>
</section>

<form class="toolbar" method="get" id="filterForm">
  <input class="search-input" type="text" name="q" placeholder="<?= e(t('search.placeholder')) ?>" value="<?= e($q) ?>">
  <select class="filter" name="game" onchange="this.form.submit()">
    <option value=""><?= e(t('search.all_games')) ?></option>
    <?php foreach ($gamesList as $g): ?>
      <option value="<?= e($g) ?>" <?= $game === $g ? 'selected' : '' ?>><?= e($g) ?></option>
    <?php endforeach; ?>
  </select>
  <select class="filter" name="genre" onchange="this.form.submit()">
    <option value=""><?= e(t('search.all_genres')) ?></option>
    <?php foreach ($genresList as $gr): ?>
      <option value="<?= e($gr) ?>" <?= $genre === $gr ? 'selected' : '' ?>><?= e($gr) ?></option>
    <?php endforeach; ?>
  </select>
  <input class="filter" type="text" inputmode="numeric" name="min_price" placeholder="<?= e(t('search.min_price')) ?>" value="<?= e($minPrice) ?>" style="max-width:190px;">
  <input class="filter" type="text" inputmode="numeric" name="max_price" placeholder="<?= e(t('search.max_price')) ?>" value="<?= e($maxPrice) ?>" style="max-width:190px;">
  <select class="filter" name="sort" onchange="this.form.submit()">
    <option value="new" <?= $sort === 'new' ? 'selected' : '' ?>><?= e(t('search.sort_new')) ?></option>
    <option value="cheap" <?= $sort === 'cheap' ? 'selected' : '' ?>><?= e(t('search.sort_cheap')) ?></option>
    <option value="pricey" <?= $sort === 'pricey' ? 'selected' : '' ?>><?= e(t('search.sort_pricey')) ?></option>
  </select>
  <button class="btn btn-primary" type="submit"><?= e(t('search.btn')) ?></button>
  <a class="btn btn-ghost" href="index.php" id="resetFilter" title="<?= e(t('search.reset')) ?>"><?= e(t('search.reset')) ?></a>
</form>
<script>
document.getElementById('resetFilter').addEventListener('click', function (ev) {
  ev.preventDefault();
  var f = document.getElementById('filterForm');
  if (f) {
    f.reset();
    var q = f.querySelector('[name="q"]');
    var game = f.querySelector('[name="game"]');
    var genre = f.querySelector('[name="genre"]');
    var minP = f.querySelector('[name="min_price"]');
    var maxP = f.querySelector('[name="max_price"]');
    var sort = f.querySelector('[name="sort"]');
    if (q) q.value = '';
    if (game) game.value = '';
    if (genre) genre.value = '';
    if (minP) minP.value = '';
    if (maxP) maxP.value = '';
    if (sort) sort.value = 'new';
  }
  window.location.href = 'index.php';
});
</script>

<h2 class="section-title"><?= e(t('search.title')) ?></h2>
<p class="section-sub"><?= count($listings) ?> <?= e(t('search.available')) ?></p>

<?php if (empty($listings)): ?>
  <div class="empty-state">
    <h3><?= e(t('search.empty_title')) ?></h3>
    <p><?= e(t('search.empty_sub')) ?></p>
  </div>
<?php else: ?>
  <div class="grid">
    <?php foreach ($listings as $l): ?>
      <div class="card">
        <a class="card-link" href="listing.php?id=<?= (int)$l['id'] ?>">
          <?php if ($l['photo']): ?>
            <img class="card-photo" src="assets/uploads/<?= e($l['photo']) ?>" alt="">
          <?php else: ?>
            <div class="card-photo-empty">Tanpa foto</div>
          <?php endif; ?>
          <div class="card-body">
            <div class="card-game"><?= e($l['game']) ?><?php if (!empty($l['genre'])): ?> &middot; <?= e($l['genre']) ?><?php endif; ?></div>
            <div class="card-title"><?= e($l['title']) ?></div>
            <div class="card-desc"><?= e($l['description']) ?></div>
            <div class="card-footer">
              <div class="card-price"><?= rupiah($l['price']) ?></div>
              <div class="status-chip status-<?= e($l['status']) ?>"><?= statusLabel($l['status']) ?></div>
            </div>
          </div>
        </a>
        <?php if (isLoggedIn() && !isAdmin() && (int)$_SESSION['user_id'] !== (int)$l['seller_id']): ?>
          <div class="card-report">
            <a href="listing.php?id=<?= (int)$l['id'] ?>#reportBox" title="Laporkan postingan ini ke admin">⚑ Laporkan</a>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
