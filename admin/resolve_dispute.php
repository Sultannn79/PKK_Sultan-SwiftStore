<?php
/**
 * Endpoint lama. Putusan sekarang dilakukan di halaman detail sengketa
 * agar catatan publik/internal, sanksi, dan refund tercatat dalam satu alur.
 */
require '../config/database.php';
require '../includes/functions.php';

requireAdmin('../');

$id = (int)($_REQUEST['id'] ?? 0);
if ($id > 0) {
    header('Location: ../dispute_detail.php?id=' . $id);
} else {
    header('Location: disputes.php');
}
exit;
