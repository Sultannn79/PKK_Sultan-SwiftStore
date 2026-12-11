<?php
/**
 * Dipakai di semua halaman. Sebelum include file ini, set:
 *   $base       = '' untuk halaman di root, '../' untuk halaman di /admin
 *   $pageTitle  = judul halaman (opsional)
 */
$base = $base ?? '';
$pageTitle = $pageTitle ?? 'SwiftStore';

// Judul ringkas untuk header: buang akhiran/awalan "SwiftStore".
$displayTitle = preg_replace('/\s+[-–—]\s+SwiftStore\s*$/u', '', $pageTitle);
$displayTitle = preg_replace('/^SwiftStore\s*[-–—]\s*/u', '', $displayTitle);
if ($displayTitle === '' || $displayTitle === 'SwiftStore') {
    $displayTitle = t('nav.home');
}

$script  = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
$inAdmin = ($base === '../');
// Sembunyikan tombol kembali di kedua dashboard (publik & admin),
// karena keduanya adalah halaman akar, bukan halaman turunan.
$isHome  = ($script === 'index.php');

// Penanda menu aktif berdasarkan nama file.
$activeFor = function (array $files, $scope = 'root') use ($script, $inAdmin) {
    $inScope = ($scope === 'admin') ? $inAdmin : !$inAdmin;
    return ($inScope && in_array($script, $files, true)) ? 'active' : '';
};

$pendingReports = (isset($pdo) && isLoggedIn() && isAdmin()) ? (int) getPendingReportCount($pdo) : 0;
$openDisputes   = (isset($pdo) && isLoggedIn() && isAdmin()) ? (int) getOpenDisputeCount($pdo) : 0;
$pendingAppeals = (isset($pdo) && isLoggedIn() && isAdmin()) ? (int) getPendingAppealCount($pdo) : 0;
$pendingSales   = (isset($pdo) && isLoggedIn() && !isAdmin()) ? (int) getPendingSalesCount($pdo, (int) $_SESSION['user_id']) : 0;
$unreadNotifs   = (isset($pdo) && isLoggedIn()) ? (int) getUnreadNotificationCount($pdo, (int) $_SESSION['user_id']) : 0;

$curLang = getLang();
$curUri  = urlencode($_SERVER['REQUEST_URI'] ?? ($base . 'index.php'));
?>
<!DOCTYPE html>
<html lang="<?= e($curLang) ?>" class="no-js" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<meta name="theme-color" content="#0B1220" id="themeColor">
<script>
// Terapkan tema sebelum CSS dirender agar tidak ada kedipan (FOUC).
(function () {
  var theme = 'dark';
  try {
    if (window.localStorage.getItem('swiftstore.theme') === 'light') {
      theme = 'light';
    }
  } catch (e) { /* localStorage diblokir: tetap gelap */ }
  document.documentElement.setAttribute('data-theme', theme);
})();
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="icon" type="image/svg+xml" href="<?= $base ?>assets/img/logo.svg">
<link rel="stylesheet" href="<?= $base ?>assets/css/style.css">
</head>
<body data-home="<?= e($base) ?>index.php">
<div class="app-container">

  <!-- ================= Sidebar ================= -->
  <aside class="sidebar" id="sidebar" aria-label="Navigasi utama">
    <a class="sidebar-brand" href="<?= $base ?>index.php">
      <span class="brand-mark"><img src="<?= $base ?>assets/img/logo.svg" alt="SwiftStore"></span>
      <span class="brand-name">SwiftStore</span>
    </a>

    <nav class="sidebar-nav">
      <?php if (!isLoggedIn()): ?>
        <a class="nav-item <?= $activeFor(['index.php', 'listing.php']) ?>" href="<?= $base ?>index.php" title="<?= e(t('nav.home')) ?>">
          <?= navIcon('home') ?><span class="nav-label"><?= e(t('nav.home')) ?></span>
        </a>
        <a class="nav-item <?= $activeFor(['login.php']) ?>" href="<?= $base ?>login.php" title="<?= e(t('nav.login')) ?>">
          <?= navIcon('login') ?><span class="nav-label"><?= e(t('nav.login')) ?></span>
        </a>
        <a class="nav-item <?= $activeFor(['register.php']) ?>" href="<?= $base ?>register.php" title="<?= e(t('nav.register')) ?>">
          <?= navIcon('register') ?><span class="nav-label"><?= e(t('nav.register')) ?></span>
        </a>

      <?php elseif (isAdmin()): ?>
        <a class="nav-item <?= $activeFor(['index.php', 'listing.php']) ?>" href="<?= $base ?>index.php" title="<?= e(t('nav.home')) ?>">
          <?= navIcon('home') ?><span class="nav-label"><?= e(t('nav.home')) ?></span>
        </a>
        <a class="nav-item <?= $activeFor(['index.php'], 'admin') ?>" href="<?= $base ?>admin/index.php" title="<?= e(t('nav.dashboard')) ?>">
          <?= navIcon('dashboard') ?><span class="nav-label"><?= e(t('nav.dashboard')) ?></span>
        </a>
        <a class="nav-item <?= $activeFor(['listings.php', 'delete_listing.php'], 'admin') ?>" href="<?= $base ?>admin/listings.php" title="<?= e(t('nav.manage_listings')) ?>">
          <?= navIcon('package') ?><span class="nav-label"><?= e(t('nav.manage_listings')) ?></span>
        </a>
        <a class="nav-item <?= $activeFor(['users.php', 'delete_user.php', 'suspend_user.php'], 'admin') ?>" href="<?= $base ?>admin/users.php" title="<?= e(t('nav.manage_users')) ?>">
          <?= navIcon('users') ?><span class="nav-label"><?= e(t('nav.manage_users')) ?></span>
        </a>
        <a class="nav-item <?= $activeFor(['games.php'], 'admin') ?>" href="<?= $base ?>admin/games.php" title="<?= e(t('nav.manage_games')) ?>">
          <?= navIcon('gamepad') ?><span class="nav-label"><?= e(t('nav.manage_games')) ?></span>
        </a>
        <a class="nav-item <?= $activeFor(['genres.php'], 'admin') ?>" href="<?= $base ?>admin/genres.php" title="<?= e(t('nav.manage_genres')) ?>">
          <?= navIcon('tags') ?><span class="nav-label"><?= e(t('nav.manage_genres')) ?></span>
        </a>
        <a class="nav-item <?= $activeFor(['reports.php', 'review_report.php'], 'admin') ?>" href="<?= $base ?>admin/reports.php" title="<?= e(t('nav.reports')) ?>">
          <?= navIcon('alert') ?><span class="nav-label"><?= e(t('nav.reports')) ?></span>
          <?php if ($pendingReports > 0): ?><span class="badge-count"><?= $pendingReports ?></span><?php endif; ?>
        </a>
        <a class="nav-item <?= $activeFor(['disputes.php', 'resolve_dispute.php'], 'admin') ?>" href="<?= $base ?>admin/disputes.php" title="<?= e(t('nav.disputes')) ?>">
          <?= navIcon('scale') ?><span class="nav-label"><?= e(t('nav.disputes')) ?></span>
          <?php if ($openDisputes > 0): ?><span class="badge-count"><?= $openDisputes ?></span><?php endif; ?>
        </a>
        <a class="nav-item <?= $activeFor(['appeals.php', 'review_appeal.php'], 'admin') ?>" href="<?= $base ?>admin/appeals.php" title="<?= e(t('nav.appeals')) ?>">
          <?= navIcon('scale') ?><span class="nav-label"><?= e(t('nav.appeals')) ?></span>
          <?php if ($pendingAppeals > 0): ?><span class="badge-count"><?= $pendingAppeals ?></span><?php endif; ?>
        </a>
        <a class="nav-item <?= $activeFor(['notifications.php'], 'admin') ?>" href="<?= $base ?>admin/notifications.php" title="<?= e(t('nav.outbox')) ?>">
          <?= navIcon('bell') ?><span class="nav-label"><?= e(t('nav.outbox')) ?></span>
        </a>

      <?php else: ?>
        <a class="nav-item <?= $activeFor(['index.php', 'listing.php']) ?>" href="<?= $base ?>index.php" title="<?= e(t('nav.home')) ?>">
          <?= navIcon('home') ?><span class="nav-label"><?= e(t('nav.home')) ?></span>
        </a>
        <a class="nav-item <?= $activeFor(['sell.php']) ?>" href="<?= $base ?>sell.php" title="<?= e(t('nav.sell')) ?>">
          <?= navIcon('plus') ?><span class="nav-label"><?= e(t('nav.sell')) ?></span>
        </a>
        <a class="nav-item <?= $activeFor(['my_listings.php', 'edit_listing.php', 'delete_listing.php', 'toggle_status.php']) ?>" href="<?= $base ?>my_listings.php" title="<?= e(t('nav.my_listings')) ?>">
          <?= navIcon('list') ?><span class="nav-label"><?= e(t('nav.my_listings')) ?></span>
        </a>
        <a class="nav-item <?= $activeFor(['my_orders.php', 'cancel_order.php', 'delete_order.php', 'upload_proof.php', 'rate.php', 'dispute.php', 'buy.php']) ?>" href="<?= $base ?>my_orders.php" title="<?= e(t('nav.my_orders')) ?>">
          <?= navIcon('bag') ?><span class="nav-label"><?= e(t('nav.my_orders')) ?></span>
        </a>
        <a class="nav-item <?= $activeFor(['my_sales.php', 'confirm_sale.php']) ?>" href="<?= $base ?>my_sales.php" title="<?= e(t('nav.my_sales')) ?>">
          <?= navIcon('tag') ?><span class="nav-label"><?= e(t('nav.my_sales')) ?></span>
          <?php if ($pendingSales > 0): ?><span class="badge-count"><?= $pendingSales ?></span><?php endif; ?>
        </a>
        <a class="nav-item <?= $activeFor(['my_reports.php', 'report.php']) ?>" href="<?= $base ?>my_reports.php" title="<?= e(t('nav.my_reports')) ?>">
          <?= navIcon('flag') ?><span class="nav-label"><?= e(t('nav.my_reports')) ?></span>
        </a>
        <a class="nav-item <?= $activeFor(['notifications.php']) ?>" href="<?= $base ?>notifications.php" title="<?= e(t('nav.notifications')) ?>">
          <?= navIcon('bell') ?><span class="nav-label"><?= e(t('nav.notifications')) ?></span>
          <?php if ($unreadNotifs > 0): ?><span class="badge-count"><?= $unreadNotifs ?></span><?php endif; ?>
        </a>
        <a class="nav-item <?= $activeFor(['account.php']) ?>" href="<?= $base ?>account.php" title="<?= e(t('nav.account')) ?>">
          <?= navIcon('user') ?><span class="nav-label"><?= e(t('nav.account')) ?></span>
        </a>
        <a class="nav-item <?= $activeFor(['profile_photo.php']) ?>" href="<?= $base ?>profile_photo.php" title="<?= e(t('nav.profile')) ?>">
          <?= navIcon('camera') ?><span class="nav-label"><?= e(t('nav.profile')) ?></span>
        </a>
      <?php endif; ?>
    </nav>

    <?php if (isLoggedIn()): ?>
      <div class="sidebar-footer">
        <div class="sidebar-user">
          <a class="avatar-link" href="<?= $base ?>account.php" title="<?= e(t('nav.account')) ?>">
            <?= avatarHtml(isset($pdo) ? userAvatar($pdo, (int) $_SESSION['user_id']) : null, $base, 34) ?>
          </a>
          <div class="su-text">
            <span class="su-name"><?= e($_SESSION['username']) ?></span>
            <span class="badge-role <?= isAdmin() ? 'admin' : '' ?>"><?= isAdmin() ? 'Admin' : 'User' ?></span>
          </div>
        </div>
        <a class="btn btn-ghost btn-sm btn-block" href="<?= $base ?>logout.php" title="<?= e(t('nav.logout')) ?>">
          <?= navIcon('logout') ?><span class="sf-hide"><?= e(t('nav.logout')) ?></span>
        </a>
      </div>
    <?php endif; ?>
  </aside>

  <div class="sidebar-overlay" id="sidebarOverlay" aria-hidden="true"></div>

  <button type="button" class="sidebar-handle" id="sidebarHandle" aria-controls="sidebar" aria-expanded="false" aria-label="<?= e(t('nav.open_menu')) ?>" title="<?= e(t('nav.open_menu')) ?>">
    <?= navIcon('chevron-right', 18) ?>
  </button>

  <!-- ================= Konten utama ================= -->
  <div class="main-content">
    <header class="top-header">
      <?php if (!$isHome): ?>
        <button type="button" class="back-btn" id="backBtn" aria-label="<?= e(t('nav.back')) ?>" title="<?= e(t('nav.back')) ?>">
          <?= navIcon('arrow-left') ?>
        </button>
      <?php endif; ?>

      <div class="header-info">
        <h1><?= e($displayTitle) ?></h1>
        <p class="header-subtitle"><?= e(t('header.subtitle')) ?></p>
      </div>

      <div class="header-right">
        <button type="button" class="theme-toggle" id="themeToggle" aria-pressed="true" aria-label="<?= e(t('theme.to_light')) ?>" title="<?= e(t('theme.to_light')) ?>" data-label-light="<?= e(t('theme.to_light')) ?>" data-label-dark="<?= e(t('theme.to_dark')) ?>">
          <span class="theme-ico theme-moon"><?= navIcon('moon', 18) ?></span>
          <span class="theme-ico theme-sun"><?= navIcon('sun', 18) ?></span>
        </button>
        <span class="lang-switch" role="group" aria-label="Language">
          <a class="<?= $curLang === 'id' ? 'on' : '' ?>" href="<?= $base ?>lang_switch.php?lang=id&amp;redirect=<?= $curUri ?>">ID</a>
          <span class="sep">|</span>
          <a class="<?= $curLang === 'en' ? 'on' : '' ?>" href="<?= $base ?>lang_switch.php?lang=en&amp;redirect=<?= $curUri ?>">EN</a>
        </span>
      </div>
    </header>

    <main class="content-body">
<?php if (!empty($_SESSION['flash_success'])): ?>
  <div class="flash flash-ok"><?= e($_SESSION['flash_success']) ?></div>
  <?php unset($_SESSION['flash_success']); ?>
<?php endif; ?>
<?php if (!empty($_SESSION['flash_error'])): ?>
  <div class="flash flash-err"><?= e($_SESSION['flash_error']) ?></div>
  <?php unset($_SESSION['flash_error']); ?>
<?php endif; ?>
