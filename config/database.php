<?php
/**
 * Konfigurasi koneksi database untuk Laragon/phpMyAdmin.
 * Default Laragon: host 127.0.0.1, user root, password kosong.
 * Ubah nilai di bawah ini jika konfigurasi MySQL kamu berbeda.
 */
$DB_HOST = '127.0.0.1';
$DB_NAME = 'swiftstore';
$DB_USER = 'root';
$DB_PASS = '';

try {
    $pdo = new PDO(
        "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    die(
        '<div style="font-family:sans-serif;max-width:600px;margin:60px auto;padding:24px;background:#fee;border:1px solid #f99;border-radius:8px;color:#900;">' .
        '<h2>Koneksi database gagal</h2>' .
        '<p>Pastikan Laragon sudah berjalan (Apache + MySQL) dan database <b>swiftstore</b> sudah dibuat ' .
        'serta file <code>database.sql</code> sudah diimport lewat phpMyAdmin.</p>' .
        '<p><b>Detail error:</b> ' . htmlspecialchars($e->getMessage()) . '</p>' .
        '</div>'
    );
}

// Auto-seed akun admin default HANYA saat tabel users benar-benar kosong
// (instalasi baru). Jangan membuat ulang admin setelah dihapus — itu celah
// backdoor. Ganti password default segera setelah login pertama.
try {
    $count = (int)$pdo->query("SELECT COUNT(*) c FROM users")->fetch()['c'];
    if ($count === 0) {
        $hash = password_hash('admin123', PASSWORD_DEFAULT);
        $ins = $pdo->prepare("INSERT INTO users (username, password, phone, role) VALUES ('admin', ?, '-', 'admin')");
        $ins->execute([$hash]);
    }
} catch (PDOException $e) {
    // Tabel users belum ada (database.sql belum diimport). Diamkan di sini;
    // error yang lebih jelas akan muncul saat halaman mencoba query tabel tsb.
}
