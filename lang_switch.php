<?php
require 'includes/functions.php';

$lang = strtolower(trim($_GET['lang'] ?? ''));
if ($lang !== 'en' && $lang !== 'id') {
    $lang = 'id';
}
$_SESSION['lang'] = $lang;

// Redirect balik yang aman: izinkan path absolut di dalam server ini atau path relatif.
$redirect = $_GET['redirect'] ?? ($_SERVER['HTTP_REFERER'] ?? 'index.php');
$redirect = str_replace(chr(0), '', (string)$redirect);
$isAbsoluteUrl = (bool)preg_match('#^https?://#i', $redirect);
$path = $isAbsoluteUrl ? (parse_url($redirect, PHP_URL_PATH) ?: '/') : (parse_url($redirect, PHP_URL_QUERY) !== null || strpos($redirect, '.php') !== false ? (parse_url($redirect, PHP_URL_PATH) ?: '') : $redirect);
$query = parse_url((string)$redirect, PHP_URL_QUERY);
if (!$path) {
    $path = 'index.php';
}
if (strpos($path, '..') !== false) {
    $path = '/index.php';
    $query = null;
}
// Hanya izinkan path .php di dalam app.
if (!preg_match('#^(/[A-Za-z0-9_\-/]*)?[A-Za-z0-9_\-]+\.php$#', $path) && !preg_match('#^[A-Za-z0-9_\-/]+\.php$#', ltrim($path, '/'))) {
    $path = (strpos($path, '/') === 0) ? '/index.php' : 'index.php';
    $query = null;
}
$target = $path . ($query ? '?' . $query : '');
// Bersihkan param lang lama agar tidak menumpuk.
$target = preg_replace('/([?&])lang=(en|id)(&|$)/', '$1', $target);
$target = rtrim($target, '?&');
$target = str_replace(['?&', '&&'], ['?', '&'], $target);

header('Location: ' . $target);
exit;
