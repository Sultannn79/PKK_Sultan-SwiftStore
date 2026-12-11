<?php
if (session_status() === PHP_SESSION_NONE) {
    // Cookie sesi lebih aman: HttpOnly + SameSite Lax, Secure otomatis di HTTPS.
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        ]);
    }
    ini_set('session.use_strict_mode', '1');
    session_start();
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function isAdmin() {
    return isLoggedIn() && $_SESSION['role'] === 'admin';
}

/** Cek apakah user dalam keadaan disuspend (dipakai requireLogin & login). */
function isSuspended($pdo, $userId) {
    try {
        ensureTrustColumns($pdo);
        $stmt = $pdo->prepare("SELECT suspended FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([(int)$userId]);
        $row = $stmt->fetch();
        return $row && (int)$row['suspended'] === 1;
    } catch (Exception $e) {
        return false;
    }
}

function requireLogin($base = '') {
    if (!isLoggedIn()) {
        header('Location: ' . $base . 'login.php');
        exit;
    }
    // Tendang akun yang disuspend saat masih login (suspend bisa terjadi kapan saja oleh admin).
    if (($_SESSION['role'] ?? '') !== 'admin' && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        if (isSuspended($GLOBALS['pdo'], (int)$_SESSION['user_id'])) {
            $_SESSION = [];
            if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
            header('Location: ' . $base . 'login.php?suspended=1');
            exit;
        }
    }
}

function requireAdmin($base = '') {
    requireLogin($base);
    if (!isAdmin()) {
        header('Location: ' . $base . 'index.php');
        exit;
    }
}

function e($str) {
    return htmlspecialchars((string)($str ?? ''), ENT_QUOTES, 'UTF-8');
}

/** Escape wildcard LIKE (% _ \) agar input pencarian tidak jadi pola liar. */
function likeEscape($value) {
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string)$value);
}

/**
 * Ringkasan transaksi sebuah listing: total, completed, pending.
 * Dipakai untuk mencegah hapus permanen / aktif ulang listing yang punya riwayat.
 */
function listingTransactionStats($pdo, $listingId) {
    $out = ['total' => 0, 'completed' => 0, 'pending' => 0];
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) AS total,
                                      COALESCE(SUM(status = 'completed'), 0) AS completed,
                                      COALESCE(SUM(status = 'pending'), 0) AS pending
                               FROM transactions WHERE listing_id = ?");
        $stmt->execute([(int)$listingId]);
        $row = $stmt->fetch();
        if ($row) {
            $out['total'] = (int)$row['total'];
            $out['completed'] = (int)$row['completed'];
            $out['pending'] = (int)$row['pending'];
        }
    } catch (Exception $e) {
        // Tabel transaksi belum ada: anggap tidak ada riwayat.
    }
    return $out;
}

function rupiah($num) {
    return 'Rp' . number_format((float)$num, 0, ',', '.');
}

function statusLabel($status) {
    $map = ['active' => 'Tersedia', 'pending' => 'Menunggu', 'sold' => 'Terjual', 'removed' => 'Dihapus'];
    return $map[$status] ?? $status;
}

function generateCsrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken($token) {
    return isset($_SESSION['csrf_token']) && is_string($token) && hash_equals($_SESSION['csrf_token'], $token);
}

function csrfField() {
    return '<input type="hidden" name="csrf_token" value="' . e(generateCsrfToken()) . '">';
}

function waLink($phone, $text = '') {
    $digits = preg_replace('/[^0-9]/', '', (string)$phone);
    if (substr($digits, 0, 1) === '0') {
        $digits = '62' . substr($digits, 1);
    } elseif (substr($digits, 0, 2) !== '62') {
        $digits = '62' . $digits;
    }
    $url = 'https://wa.me/' . $digits;
    if ($text !== '') {
        $url .= '?text=' . urlencode($text);
    }
    return $url;
}

/**
 * Menangani upload foto akun. Mengembalikan [filename, errorMessage].
 * filename akan null jika tidak ada file dipilih atau terjadi error.
 */
function uploadPhoto($file) {
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return [null, 'Upload foto gagal, coba lagi.'];
    }
    if ($file['size'] > 3 * 1024 * 1024) {
        return [null, 'Ukuran foto maksimal 3MB.'];
    }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = function_exists('mime_content_type') ? mime_content_type($file['tmp_name']) : $file['type'];
    if (!isset($allowed[$mime])) {
        return [null, 'Format foto harus JPG, PNG, atau WEBP.'];
    }
    $ext = $allowed[$mime];
    $filename = 'acc_' . uniqid() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destDir = __DIR__ . '/../assets/uploads/';
    if (!is_dir($destDir)) {
        mkdir($destDir, 0755, true);
    }
    if (!move_uploaded_file($file['tmp_name'], $destDir . $filename)) {
        return [null, 'Gagal menyimpan foto ke server.'];
    }
    return [$filename, null];
}

function deletePhotoFile($filename) {
    if (!$filename) return;
    $path = __DIR__ . '/../assets/uploads/' . $filename;
    if (is_file($path)) {
        @unlink($path);
    }
}

// Aturan galeri: minimal 3, maksimal 10 foto per listing.
const PHOTOS_MIN = 3;
const PHOTOS_MAX = 10;

/** Validasi + simpan 1 file foto, dipakai oleh uploadMultiplePhotos. Mengembalikan [filename, error]. */
function saveOnePhoto($tmpName, $size, $error, $clientType = '') {
    if ($error === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    if ($error !== UPLOAD_ERR_OK) {
        return [null, 'Upload foto gagal, coba lagi.'];
    }
    if ($size > 3 * 1024 * 1024) {
        return [null, 'Ukuran tiap foto maksimal 3MB.'];
    }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (is_string($tmpName) && is_file($tmpName) && function_exists('mime_content_type'))
        ? mime_content_type($tmpName) : $clientType;
    if (!isset($allowed[$mime])) {
        return [null, 'Format foto harus JPG, PNG, atau WEBP.'];
    }
    $ext = $allowed[$mime];
    $filename = 'acc_' . uniqid() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destDir = __DIR__ . '/../assets/uploads/';
    if (!is_dir($destDir)) {
        mkdir($destDir, 0755, true);
    }
    if (!move_uploaded_file($tmpName, $destDir . $filename)) {
        return [null, 'Gagal menyimpan foto ke server.'];
    }
    return [$filename, null];
}

/**
 * Menangani upload banyak foto (input name="photos[]").
 * Mengembalikan [filenames[], errorMessage].
 */
function uploadMultiplePhotos($files) {
    $saved = [];
    if (!isset($files) || !is_array($files) || !isset($files['name']) || !is_array($files['name'])) {
        return [$saved, null];
    }
    $n = count($files['name']);
    for ($i = 0; $i < $n; $i++) {
        $err = (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) continue;
        [$fn, $emsg] = saveOnePhoto(
            $files['tmp_name'][$i] ?? '',
            (int)($files['size'][$i] ?? 0),
            $err,
            (string)($files['type'][$i] ?? '')
        );
        if ($emsg) {
            // Bersihkan yang sudah tersimpan di percobaan ini biar tidak jadi sampah.
            foreach ($saved as $f) deletePhotoFile($f);
            return [[], $emsg . " (foto ke-" . ($i + 1) . ")"];
        }
        if ($fn) $saved[] = $fn;
    }
    return [$saved, null];
}

/** Ambil nama file avatar milik 1 user (null kalau belum pasang). */
function userAvatar($pdo, $userId) {
    try {
        $stmt = $pdo->prepare("SELECT avatar FROM users WHERE id = ?");
        $stmt->execute([(int)$userId]);
        $row = $stmt->fetch();
        return $row && !empty($row['avatar']) ? $row['avatar'] : null;
    } catch (Exception $e) {
        return null;
    }
}

/** HTML lingkaran foto profil kecil untuk header. Siluet kalau belum pasang. */
function avatarHtml($avatarFile, $base = '', $size = 28) {
    $s = (int)$size;
    if (!empty($avatarFile)) {
        return '<img class="avatar-img" width="' . $s . '" height="' . $s . '" src="' . $base . 'assets/uploads/' . e($avatarFile) . '" alt="Foto profil">';
    }
    return '<span class="avatar-empty" style="width:' . $s . 'px;height:' . $s . 'px;" aria-hidden="true">'
        . '<svg viewBox="0 0 24 24" width="' . (int)($s * 0.62) . '" height="' . (int)($s * 0.62) . '" fill="currentColor" aria-hidden="true">'
        . '<path d="M12 12a4.5 4.5 0 1 0-4.5-4.5A4.5 4.5 0 0 0 12 12zm0 2.25c-3.75 0-7.5 1.875-7.5 5.625V21h15v-1.125c0-3.75-3.75-5.625-7.5-5.625z"/>'
        . '</svg></span>';
}

/**
 * Pastikan kolom avatar ada di tabel users (auto-migrasi untuk DB lama
 * yang belum import ulang database.sql terbaru).
 */
function ensureAvatarColumn($pdo) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('avatar', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN avatar VARCHAR(255) NULL AFTER phone");
        }
    } catch (Exception $e) {
        // Abaikan: error yang jelas muncul saat query utama dijalankan.
    }
}

/** Ambil semua foto 1 listing urut (cover duluan). */
function listingPhotos($pdo, $listingId) {
    $stmt = $pdo->prepare("SELECT * FROM listing_photos WHERE listing_id = ? ORDER BY sort_order ASC, id ASC");
    $stmt->execute([(int)$listingId]);
    return $stmt->fetchAll();
}

/** Samakan kolom cover listings.photo dengan foto pertama galeri (atau null). */
function syncCoverPhoto($pdo, $listingId) {
    $first = $pdo->prepare("SELECT photo FROM listing_photos WHERE listing_id = ? ORDER BY sort_order ASC, id ASC LIMIT 1");
    $first->execute([(int)$listingId]);
    $row = $first->fetch();
    $cover = $row ? $row['photo'] : null;
    $upd = $pdo->prepare("UPDATE listings SET photo = ? WHERE id = ?");
    $upd->execute([$cover, (int)$listingId]);
}

/** Hapus semua file foto milik 1 listing (dipakai sebelum hapus listing). */
function deleteAllListingPhotos($pdo, $listingId) {
    foreach (listingPhotos($pdo, $listingId) as $p) {
        deletePhotoFile($p['photo']);
    }
    // Baris ikut terhapus via FK cascade saat listing dihapus; cover lama juga dibersihkan di sini.
    $stmt = $pdo->prepare("SELECT photo FROM listings WHERE id = ?");
    $stmt->execute([(int)$listingId]);
    $l = $stmt->fetch();
    if ($l) deletePhotoFile($l['photo']);
}

const GAMES_LIST = [
    "Mobile Legends", "Free Fire", "PUBG Mobile", "Valorant", "Genshin Impact",
    "Honkai Star Rail", "Clash of Clans", "Clash Royale", "Roblox", "Minecraft",
    "EA FC / FIFA Mobile", "Lainnya"
];

/**
 * Daftar game dinamis (dikelola admin lewat admin/games.php).
 * Tabel `games` dibuat otomatis + di-seed dari GAMES_LIST bila masih kosong,
 * supaya database lama yang belum import ulang tetap jalan.
 * @return string[] daftar nama game urut abjad (atau urut input bila tabel belum ada)
 */
function getGames($pdo) {
    static $cache = null;
    if ($cache !== null) return $cache;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS games (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL UNIQUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB");
        $count = (int)$pdo->query("SELECT COUNT(*) c FROM games")->fetch()['c'];
        if ($count === 0) {
            $ins = $pdo->prepare("INSERT IGNORE INTO games (name) VALUES (?)");
            foreach (GAMES_LIST as $g) {
                $ins->execute([$g]);
            }
        }
        $cache = $pdo->query("SELECT name FROM games ORDER BY name ASC")->fetchAll(PDO::FETCH_COLUMN);
        return $cache;
    } catch (Exception $e) {
        return GAMES_LIST;
    }
}

/** Cek apakah nama game valid (terdaftar di tabel games). */
function isValidGame($pdo, $game) {
    $game = trim((string)$game);
    if ($game === '') return false;
    try {
        $stmt = $pdo->prepare("SELECT id FROM games WHERE name = ? LIMIT 1");
        $stmt->execute([$game]);
        // Tabel ada: hanya nama yang benar-benar terdaftar admin yang valid.
        return (bool)$stmt->fetch();
    } catch (Exception $e) {
        // Tabel belum ada: fallback ke daftar bawaan.
        return in_array($game, GAMES_LIST, true);
    }
}

const GENRES_LIST = [
    "FPS", "MOBA", "RPG", "Battle Royale", "Action", "Adventure",
    "Sports", "Racing", "Strategy", "Simulation", "Horror", "Lainnya"
];

/**
 * Daftar genre dinamis (dikelola admin lewat admin/genres.php).
 * Tabel `genres` dibuat otomatis + di-seed dari GENRES_LIST bila masih kosong,
 * supaya database lama yang belum import ulang tetap jalan.
 * @return string[] daftar nama genre urut abjad
 */
function getGenres($pdo) {
    static $cache = null;
    if ($cache !== null) return $cache;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS genres (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL UNIQUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB");
        $count = (int)$pdo->query("SELECT COUNT(*) c FROM genres")->fetch()['c'];
        if ($count === 0) {
            $ins = $pdo->prepare("INSERT IGNORE INTO genres (name) VALUES (?)");
            foreach (GENRES_LIST as $g) {
                $ins->execute([$g]);
            }
        }
        $cache = $pdo->query("SELECT name FROM genres ORDER BY name ASC")->fetchAll(PDO::FETCH_COLUMN);
        return $cache;
    } catch (Exception $e) {
        return GENRES_LIST;
    }
}

/** Cek apakah nama genre valid (terdaftar di tabel genres). */
function isValidGenre($pdo, $genre) {
    $genre = trim((string)$genre);
    if ($genre === '') return false;
    try {
        $stmt = $pdo->prepare("SELECT id FROM genres WHERE name = ? LIMIT 1");
        $stmt->execute([$genre]);
        // Tabel ada: hanya genre yang benar-benar terdaftar admin yang valid.
        return (bool)$stmt->fetch();
    } catch (Exception $e) {
        // Tabel belum ada: fallback ke daftar bawaan.
        return in_array($genre, GENRES_LIST, true);
    }
}

/**
 * Pastikan kolom admin_hidden ada di tabel listings (auto-migrasi untuk DB lama).
 * admin_hidden = 1 berarti disembunyikan dari Kelola Listing admin saja
 * ("hapus history" versi admin); data tetap utuh dan penjual tetap melihatnya.
 */
function ensureAdminHiddenColumn($pdo) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM listings")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('admin_hidden', $cols, true)) {
            $pdo->exec("ALTER TABLE listings ADD COLUMN admin_hidden TINYINT(1) NOT NULL DEFAULT 0 AFTER removed_at");
        }
    } catch (Exception $e) {
        // Abaikan: error yang jelas muncul saat query utama dijalankan.
    }
}

/**
 * Pastikan kolom genre ada di tabel listings (auto-migrasi untuk DB lama).
 * Listing lama tanpa genre otomatis diisi 'Lainnya'.
 */
function ensureGenreColumn($pdo) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM listings")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('genre', $cols, true)) {
            $pdo->exec("ALTER TABLE listings ADD COLUMN genre VARCHAR(50) NULL AFTER game");
        }
        // Backfill listing lama yang genre-nya kosong.
        $pdo->exec("UPDATE listings SET genre = 'Lainnya' WHERE genre IS NULL OR genre = ''");
    } catch (Exception $e) {
        // Abaikan: error yang jelas muncul saat query utama dijalankan.
    }
}

// Aturan booking: 1 pembeli = maks 1 pesanan Menunggu aktif. Pesanan hangus otomatis 12 jam.
const BOOKING_MAX_PENDING = 1;
const BOOKING_EXPIRE_HOURS = 12;

/**
 * Lepaskan pesanan Menunggu yang sudah lewat waktu:
 * listing balik Tersedia, transaksi jadi Dibatalkan.
 * Dipanggil tiap halaman utama dibuka (cara gampang tanpa cron).
 * Mengembalikan jumlah pesanan yang dilepas.
 */
function releaseExpiredOrders($pdo) {
    try {
        // Transaksi pending yang kedaluwarsa (termasuk data lama tanpa expires_at).
        $hours = max(1, (int)BOOKING_EXPIRE_HOURS);
        $updTrx = $pdo->prepare("UPDATE transactions
                                 SET status = 'cancelled'
                                 WHERE status = 'pending' AND (
                                     (expires_at IS NOT NULL AND expires_at <= NOW())
                                     OR (expires_at IS NULL AND created_at <= DATE_SUB(NOW(), INTERVAL {$hours} HOUR))
                                 )");
        $updTrx->execute();
        $released = $updTrx->rowCount();

        // Listing yang masih Menunggu tapi sudah tidak punya pending aktif -> kembalikan Tersedia.
        $updList = $pdo->prepare("UPDATE listings l
                                  LEFT JOIN transactions t ON t.listing_id = l.id AND t.status = 'pending'
                                  SET l.status = 'active'
                                  WHERE l.status = 'pending' AND t.id IS NULL");
        $updList->execute();

        return $released;
    } catch (Exception $e) {
        return 0;
    }
}

/** Hitung pesanan Menunggu aktif milik 1 pembeli (untuk aturan maks 1). */
function buyerActiveBookingCount($pdo, $buyerId) {
    $stmt = $pdo->prepare("SELECT COUNT(*) c FROM transactions WHERE buyer_id = ? AND status = 'pending'");
    $stmt->execute([(int)$buyerId]);
    $row = $stmt->fetch();
    return (int)($row['c'] ?? 0);
}

/** Teks sisa waktu sederhana, misal: "sisa 11 jam 20 mnt". Null kalau sudah hangus. */
function bookingRemainingText($expiresAt, $createdAt = null) {
    $end = $expiresAt ? strtotime($expiresAt) : ($createdAt ? strtotime($createdAt) + BOOKING_EXPIRE_HOURS * 3600 : false);
    if (!$end) return null;
    $left = $end - time();
    if ($left <= 0) return null;
    $h = (int)floor($left / 3600);
    $m = (int)floor(($left % 3600) / 60);
    if ($h > 0) return "sisa {$h} jam {$m} mnt";
    if ($m > 0) return "sisa {$m} mnt";
    return "sisa kurang dari 1 mnt";
}

// Alasan umum penghapusan oleh admin (dipakai di admin/listings.php).
const REMOVED_REASONS = [
    'Foto tidak sesuai / tidak jelas',
    'Deskripsi menipu / tidak jujur',
    'Nomor WhatsApp tidak valid',
    'Duplikat / spam',
    'Kategori game salah',
    'Lainnya',
];

/**
 * Pastikan kolom moderasi ada di tabel listings (auto-migrasi untuk DB lama).
 * Dipanggil di awal halaman yang butuh kolom removed_reason / removed_at.
 */
function ensureModerationColumns($pdo) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $col = $pdo->query("SHOW COLUMNS FROM listings LIKE 'removed_reason'")->fetch();
        if (!$col) {
            $pdo->exec("ALTER TABLE listings ADD COLUMN removed_reason TEXT NULL AFTER status");
        }
        $col2 = $pdo->query("SHOW COLUMNS FROM listings LIKE 'removed_at'")->fetch();
        if (!$col2) {
            $pdo->exec("ALTER TABLE listings ADD COLUMN removed_at DATETIME NULL AFTER removed_reason");
        }
    } catch (Exception $e) {
        // Abaikan: error yang jelas muncul saat query utama dijalankan.
    }
}

// Kategori laporan yang bisa dipilih pembeli saat melaporkan postingan.
const REPORT_CATEGORIES = [
    'Penipuan / scam',
    'Foto tidak sesuai',
    'Deskripsi palsu / menipu',
    'Harga tidak wajar',
    'Konten tidak pantas / SARA',
    'Spam / duplikat',
    'Lainnya',
];

function reportStatusLabel($status) {
    $map = ['pending' => 'Menunggu Review', 'valid' => 'Terbukti Valid', 'invalid' => 'Tidak Valid'];
    return $map[$status] ?? $status;
}

/**
 * Pastikan tabel reports ada (auto-migrasi untuk DB lama yang belum import ulang).
 */
function ensureReportsTable($pdo) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS reports (
            id INT AUTO_INCREMENT PRIMARY KEY,
            listing_id INT NOT NULL,
            reporter_id INT NOT NULL,
            seller_id INT NOT NULL,
            category VARCHAR(50) NOT NULL,
            detail TEXT NULL,
            status ENUM('pending','valid','invalid') NOT NULL DEFAULT 'pending',
            admin_note VARCHAR(255) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            reviewed_at DATETIME NULL,
            reviewed_by INT NULL,
            CONSTRAINT fk_report_listing FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE CASCADE,
            CONSTRAINT fk_report_reporter FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_report_seller FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE,
            KEY idx_report_status (status),
            KEY idx_report_listing (listing_id)
        ) ENGINE=InnoDB");
    } catch (Exception $e) {
        // Abaikan: error jelas muncul saat query utama.
    }
}

/** Jumlah laporan menunggu review (badge notifikasi admin). */
function getPendingReportCount($pdo) {
    try {
        ensureReportsTable($pdo);
        return (int)$pdo->query("SELECT COUNT(*) c FROM reports WHERE status = 'pending'")->fetch()['c'];
    } catch (Exception $e) {
        return 0;
    }
}

/** Cek apakah user sudah punya laporan pending untuk listing ini (anti spam). */
function hasPendingReport($pdo, $listingId, $reporterId) {
    try {
        ensureReportsTable($pdo);
        $stmt = $pdo->prepare("SELECT id FROM reports WHERE listing_id = ? AND reporter_id = ? AND status = 'pending' LIMIT 1");
        $stmt->execute([(int)$listingId, (int)$reporterId]);
        return (bool)$stmt->fetch();
    } catch (Exception $e) {
        return false;
    }
}

/** Jumlah pesanan Menunggu di listing milik penjual (badge notifikasi penjual). */
function getPendingSalesCount($pdo, $sellerId) {
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) c FROM transactions WHERE seller_id = ? AND status = 'pending' AND seller_deleted = 0");
        $stmt->execute([(int)$sellerId]);
        return (int)$stmt->fetch()['c'];
    } catch (Exception $e) {
        return 0;
    }
}

/** Daftar pesanan Menunggu milik penjual (untuk banner notifikasi, maks $limit terbaru). */
function getPendingSales($pdo, $sellerId, $limit = 5) {
    try {
        $stmt = $pdo->prepare("SELECT transactions.*, listings.title AS listing_title, users.username AS buyer_username
                                FROM transactions
                                JOIN listings ON listings.id = transactions.listing_id
                                JOIN users ON users.id = transactions.buyer_id
                                WHERE transactions.seller_id = ? AND transactions.status = 'pending' AND transactions.seller_deleted = 0
                                ORDER BY transactions.created_at DESC LIMIT " . (int)$limit);
        $stmt->execute([(int)$sellerId]);
        return $stmt->fetchAll();
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Pastikan kolom kredensial akun game ada di listings (auto-migrasi DB lama).
 * Kredensial = data login (email + password + catatan) yang diserahkan ke pembeli
 * setelah pembayaran terverifikasi. Disimpan apa adanya (bukan hash) agar bisa
 * dibaca kembali — aksesnya dibatasi ketat di halaman (hanya pembeli sah,
 * penjual, dan admin).
 */
function ensureCredentialColumns($pdo) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM listings")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('account_email', $cols, true)) {
            $pdo->exec("ALTER TABLE listings ADD COLUMN account_email VARCHAR(100) NULL AFTER phone");
        }
        if (!in_array('account_password', $cols, true)) {
            $pdo->exec("ALTER TABLE listings ADD COLUMN account_password VARCHAR(100) NULL AFTER account_email");
        }
        if (!in_array('account_note', $cols, true)) {
            $pdo->exec("ALTER TABLE listings ADD COLUMN account_note TEXT NULL AFTER account_password");
        }
    } catch (Exception $e) {
        // Abaikan: error jelas muncul saat query utama.
    }
}

/** Pastikan kolom bukti pembayaran ada di transactions (auto-migrasi DB lama). */
function ensurePaymentColumns($pdo) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM transactions")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('payment_proof', $cols, true)) {
            $pdo->exec("ALTER TABLE transactions ADD COLUMN payment_proof VARCHAR(255) NULL AFTER expires_at");
        }
        if (!in_array('proof_at', $cols, true)) {
            $pdo->exec("ALTER TABLE transactions ADD COLUMN proof_at DATETIME NULL AFTER payment_proof");
        }
        if (!in_array('completed_at', $cols, true)) {
            $pdo->exec("ALTER TABLE transactions ADD COLUMN completed_at DATETIME NULL AFTER proof_at");
        }
    } catch (Exception $e) {
        // Abaikan.
    }
}

/**
 * Simpan 1 file bukti pembayaran (JPG/PNG/WEBP, maks 3MB) ke assets/uploads/payments/.
 * Mengembalikan [filename, errorMessage].
 */
function savePaymentProof($file) {
    if (!isset($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [null, 'Pilih foto bukti pembayaran dulu.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return [null, 'Upload bukti gagal, coba lagi.'];
    }
    if ($file['size'] > 3 * 1024 * 1024) {
        return [null, 'Ukuran bukti maksimal 3MB.'];
    }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (is_string($file['tmp_name'] ?? '') && is_file($file['tmp_name']) && function_exists('mime_content_type'))
        ? mime_content_type($file['tmp_name']) : ($file['type'] ?? '');
    if (!isset($allowed[$mime])) {
        return [null, 'Format bukti harus JPG, PNG, atau WEBP (foto/screenshot transfer).'];
    }
    $filename = 'pay_' . uniqid() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    $destDir = __DIR__ . '/../assets/uploads/payments/';
    if (!is_dir($destDir)) {
        mkdir($destDir, 0755, true);
    }
    if (!move_uploaded_file($file['tmp_name'], $destDir . $filename)) {
        return [null, 'Gagal menyimpan bukti ke server.'];
    }
    return [$filename, null];
}

function deletePaymentProofFile($filename) {
    if (!$filename) return;
    $path = __DIR__ . '/../assets/uploads/payments/' . basename($filename);
    if (is_file($path)) {
        @unlink($path);
    }
}

/**
 * Ambil transaksi SELESAI milik 1 pembeli untuk 1 listing (syarat membuka kredensial).
 * Mengembalikan baris transaksi atau null.
 */
function getCompletedTransaction($pdo, $listingId, $buyerId) {
    try {
        ensurePaymentColumns($pdo);
        $stmt = $pdo->prepare("SELECT * FROM transactions WHERE listing_id = ? AND buyer_id = ? AND status = 'completed' ORDER BY created_at DESC LIMIT 1");
        $stmt->execute([(int)$listingId, (int)$buyerId]);
        return $stmt->fetch() ?: null;
    } catch (Exception $e) {
        return null;
    }
}

// Batas: sengketa hanya bisa dibuka maks 3x24 jam setelah transaksi selesai.
const DISPUTE_WINDOW_HOURS = 72;
// Strike ke-3 = suspend otomatis.
const STRIKES_TO_SUSPEND = 3;

const DISPUTE_CATEGORIES = [
    'Password akun salah',
    'Email tidak bisa login',
    'Akun ditarik kembali penjual',
    'Tidak sesuai deskripsi',
    'Bukti pembayaran palsu',
    'Lainnya',
];

function disputeStatusLabel($status) {
    $map = [
        'open'              => 'Sengketa Terbuka',
        'awaiting_response' => 'Menunggu Tanggapan',
        'under_review'      => 'Sedang Ditinjau',
        'resolved'          => 'Selesai',
        'withdrawn'         => 'Ditarik',
        'cancelled'         => 'Dibatalkan',
        // Nilai lama tetap dikenali agar data lama tidak rusak.
        'buyer_win'         => 'Menang: Pembeli',
        'seller_win'        => 'Menang: Penjual',
        'dismissed'         => 'Ditolak',
    ];
    return $map[$status] ?? $status;
}

function disputeOutcomeLabel($outcome) {
    $map = [
        'buyer_win' => 'Menang: Pembeli',
        'seller_win'=> 'Menang: Penjual',
        'dismissed' => 'Ditolak / Tidak Terbukti',
    ];
    return $map[$outcome] ?? ($outcome ?: 'Belum diputus');
}

function disputeStatusClass($status) {
    if (in_array($status, ['resolved'], true)) return 'status-sold';
    if (in_array($status, ['cancelled', 'withdrawn'], true)) return 'status-removed';
    if (in_array($status, ['buyer_win'], true)) return 'status-removed';
    if (in_array($status, ['seller_win', 'dismissed'], true)) return 'status-active';
    return 'status-pending';
}

function appealStatusLabel($status) {
    $map = [
        'pending'  => 'Menunggu Ditinjau',
        'accepted' => 'Diterima',
        'rejected' => 'Ditolak',
        'withdrawn'=> 'Ditarik',
    ];
    return $map[$status] ?? $status;
}

function appealStatusClass($status) {
    if ($status === 'accepted') return 'status-active';
    if ($status === 'rejected') return 'status-removed';
    if ($status === 'withdrawn') return 'status-removed';
    return 'status-pending';
}

/** Pastikan kolom strikes/suspended/contact ada di users (auto-migrasi DB lama). */
function ensureTrustColumns($pdo) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
        $add = function ($name, $sql) use ($pdo, &$cols) {
            if (!in_array($name, $cols, true)) {
                $pdo->exec("ALTER TABLE users ADD COLUMN " . $sql);
                $cols[] = $name;
            }
        };
        $add('strikes', "strikes INT NOT NULL DEFAULT 0 AFTER role");
        $add('suspended', "suspended TINYINT(1) NOT NULL DEFAULT 0 AFTER strikes");
        $add('suspended_reason', "suspended_reason VARCHAR(500) NULL AFTER suspended");
        $add('suspended_at', "suspended_at DATETIME NULL AFTER suspended_reason");
        $add('suspended_by', "suspended_by INT NULL AFTER suspended_at");
        $add('unsuspended_at', "unsuspended_at DATETIME NULL AFTER suspended_by");
        $add('email', "email VARCHAR(190) NULL AFTER phone");
        $add('notify_email', "notify_email TINYINT(1) NOT NULL DEFAULT 1 AFTER email");
        $add('notify_whatsapp', "notify_whatsapp TINYINT(1) NOT NULL DEFAULT 1 AFTER notify_email");
        $add('lang', "lang VARCHAR(2) NOT NULL DEFAULT 'id' AFTER notify_whatsapp");

        // Email harus unik jika diisi. Index dibuat sekali saja.
        try {
            $idx = $pdo->query("SHOW INDEX FROM users WHERE Key_name = 'uq_users_email'")->fetch();
            if (!$idx) {
                $pdo->exec("ALTER TABLE users ADD UNIQUE KEY uq_users_email (email)");
            }
        } catch (Exception $e) {
            // Abaikan; validasi email di aplikasi tetap berjalan.
        }
    } catch (Exception $e) {
        // Abaikan.
    }
}

/** Pastikan tabel reviews, disputes, dan tabel pendukung ada (auto-migrasi DB lama). */
function ensureTrustTables($pdo) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS reviews (
            id INT AUTO_INCREMENT PRIMARY KEY,
            transaction_id INT NOT NULL UNIQUE,
            listing_id INT NOT NULL,
            seller_id INT NOT NULL,
            buyer_id INT NOT NULL,
            rating TINYINT NOT NULL,
            comment VARCHAR(300) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_review_trx FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE,
            CONSTRAINT fk_review_seller FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
        $pdo->exec("CREATE TABLE IF NOT EXISTS disputes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            transaction_id INT NOT NULL UNIQUE,
            listing_id INT NOT NULL,
            buyer_id INT NOT NULL,
            seller_id INT NOT NULL,
            opened_by INT NOT NULL,
            category VARCHAR(50) NOT NULL,
            detail TEXT NULL,
            proof VARCHAR(255) NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'open',
            outcome VARCHAR(20) NULL,
            admin_note VARCHAR(255) NULL,
            internal_note TEXT NULL,
            decision_note TEXT NULL,
            response_deadline DATETIME NULL,
            extended_count TINYINT NOT NULL DEFAULT 0,
            reopened_at DATETIME NULL,
            reopen_count INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            resolved_at DATETIME NULL,
            resolved_by INT NULL,
            CONSTRAINT fk_dispute_trx FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE,
            CONSTRAINT fk_dispute_opener FOREIGN KEY (opened_by) REFERENCES users(id) ON DELETE CASCADE,
            KEY idx_dispute_status (status),
            KEY idx_dispute_outcome (outcome)
        ) ENGINE=InnoDB");
    } catch (Exception $e) {
        // Abaikan.
    }
    ensureDisputeSystem($pdo);
    ensureAppTables($pdo);
}

/**
 * Migrasi skema sengketa versi baru tanpa menghapus data lama.
 * Status lama buyer_win/seller_win dipindah ke status=resolved + outcome.
 */
function ensureDisputeSystem($pdo) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM disputes")->fetchAll(PDO::FETCH_COLUMN);
        if (!$cols) return;

        $add = function ($name, $sql) use ($pdo, &$cols) {
            if (!in_array($name, $cols, true)) {
                $pdo->exec("ALTER TABLE disputes ADD COLUMN " . $sql);
                $cols[] = $name;
            }
        };
        $add('outcome', "outcome VARCHAR(20) NULL AFTER status");
        $add('internal_note', "internal_note TEXT NULL AFTER admin_note");
        $add('decision_note', "decision_note TEXT NULL AFTER internal_note");
        $add('response_deadline', "response_deadline DATETIME NULL AFTER decision_note");
        $add('extended_count', "extended_count TINYINT NOT NULL DEFAULT 0 AFTER response_deadline");
        $add('reopened_at', "reopened_at DATETIME NULL AFTER extended_count");
        $add('reopen_count', "reopen_count INT NOT NULL DEFAULT 0 AFTER reopened_at");
        $add('updated_at', "updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at");

        // Pindahkan nilai status lama ke outcome sebelum kolom status diubah.
        $pdo->exec("UPDATE disputes SET outcome = status
                    WHERE status IN ('buyer_win','seller_win')
                      AND (outcome IS NULL OR outcome = '')");
        $pdo->exec("ALTER TABLE disputes MODIFY COLUMN status VARCHAR(30) NOT NULL DEFAULT 'open'");
        $pdo->exec("UPDATE disputes SET status = 'resolved'
                    WHERE status IN ('buyer_win','seller_win')");

        // Catatan lama dianggap catatan publik.
        $pdo->exec("UPDATE disputes SET decision_note = admin_note
                    WHERE (decision_note IS NULL OR decision_note = '')
                      AND admin_note IS NOT NULL AND admin_note <> ''");

        $pdo->exec("UPDATE disputes SET response_deadline = DATE_ADD(created_at, INTERVAL 48 HOUR)
                    WHERE response_deadline IS NULL
                      AND status IN ('open','awaiting_response')");
    } catch (Exception $e) {
        // Abaikan; halaman akan menampilkan error yang jelas jika query utama gagal.
    }
}

/** Tabel baru: pesan sengketa, refund, banding, audit, notifikasi, outbox email/WA. */
function ensureAppTables($pdo) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS dispute_messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            dispute_id INT NOT NULL,
            user_id INT NULL,
            role VARCHAR(20) NOT NULL,
            body TEXT NULL,
            proof VARCHAR(255) NULL,
            is_internal TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_dmsg_dispute FOREIGN KEY (dispute_id) REFERENCES disputes(id) ON DELETE CASCADE,
            KEY idx_dmsg_dispute (dispute_id)
        ) ENGINE=InnoDB");

        $pdo->exec("CREATE TABLE IF NOT EXISTS refunds (
            id INT AUTO_INCREMENT PRIMARY KEY,
            dispute_id INT NOT NULL UNIQUE,
            transaction_id INT NOT NULL,
            buyer_id INT NOT NULL,
            seller_id INT NOT NULL,
            amount DECIMAL(12,0) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            proof VARCHAR(255) NULL,
            refunded_at DATETIME NULL,
            note VARCHAR(500) NULL,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_refund_dispute FOREIGN KEY (dispute_id) REFERENCES disputes(id) ON DELETE CASCADE,
            CONSTRAINT fk_refund_trx FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE,
            KEY idx_refund_status (status)
        ) ENGINE=InnoDB");

        $pdo->exec("CREATE TABLE IF NOT EXISTS appeals (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            appeal_type VARCHAR(20) NOT NULL,
            dispute_id INT NULL,
            code_hash CHAR(64) NOT NULL UNIQUE,
            reason TEXT NOT NULL,
            evidence VARCHAR(255) NULL,
            suspension_reason VARCHAR(500) NULL,
            strikes_at_submission INT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            public_note TEXT NULL,
            internal_note TEXT NULL,
            reviewed_by INT NULL,
            reviewed_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_appeal_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_appeal_dispute FOREIGN KEY (dispute_id) REFERENCES disputes(id) ON DELETE CASCADE,
            KEY idx_appeal_status (status),
            KEY idx_appeal_user (user_id),
            KEY idx_appeal_type (appeal_type)
        ) ENGINE=InnoDB");

        $pdo->exec("CREATE TABLE IF NOT EXISTS appeal_attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ip VARCHAR(45) NULL,
            username VARCHAR(50) NULL,
            success TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_attempt_lookup (ip, username, created_at)
        ) ENGINE=InnoDB");

        $pdo->exec("CREATE TABLE IF NOT EXISTS moderation_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            admin_id INT NULL,
            target_user_id INT NULL,
            action VARCHAR(50) NOT NULL,
            ref_type VARCHAR(20) NULL,
            ref_id INT NULL,
            note TEXT NULL,
            meta TEXT NULL,
            ip VARCHAR(45) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_mlog_target (target_user_id),
            KEY idx_mlog_ref (ref_type, ref_id),
            KEY idx_mlog_created (created_at)
        ) ENGINE=InnoDB");

        $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            type VARCHAR(50) NOT NULL,
            title VARCHAR(150) NOT NULL,
            body TEXT NULL,
            link VARCHAR(255) NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            KEY idx_notif_user (user_id, is_read),
            KEY idx_notif_created (created_at)
        ) ENGINE=InnoDB");

        $pdo->exec("CREATE TABLE IF NOT EXISTS notification_outbox (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            channel VARCHAR(20) NOT NULL,
            recipient VARCHAR(190) NOT NULL,
            subject VARCHAR(200) NULL,
            body TEXT NULL,
            template VARCHAR(80) NULL,
            payload TEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            attempts INT NOT NULL DEFAULT 0,
            last_error TEXT NULL,
            scheduled_at DATETIME NULL,
            sent_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_outbox_status (status, scheduled_at),
            KEY idx_outbox_user (user_id)
        ) ENGINE=InnoDB");
    } catch (Exception $e) {
        // Abaikan.
    }
}

/** Reputasi penjual: rata-rata rating, jumlah ulasan, penjualan sukses. */
function getSellerReputation($pdo, $sellerId) {
    try {
        ensureTrustTables($pdo);
        $stmt = $pdo->prepare("SELECT COUNT(*) n, AVG(rating) avg FROM reviews WHERE seller_id = ?");
        $stmt->execute([(int)$sellerId]);
        $row = $stmt->fetch();
        $sold = 0;
        try {
            $s = $pdo->prepare("SELECT COUNT(*) c FROM transactions WHERE seller_id = ? AND status = 'completed'");
            $s->execute([(int)$sellerId]);
            $sold = (int)$s->fetch()['c'];
        } catch (Exception $e) {}
        return ['count' => (int)($row['n'] ?? 0), 'avg' => $row['avg'] !== null ? round((float)$row['avg'], 1) : null, 'sold' => $sold];
    } catch (Exception $e) {
        return ['count' => 0, 'avg' => null, 'sold' => 0];
    }
}

/** Jumlah sengketa yang masih berjalan (badge admin). */
function getOpenDisputeCount($pdo) {
    try {
        ensureTrustTables($pdo);
        return (int)$pdo->query("SELECT COUNT(*) c FROM disputes
                                 WHERE status IN ('open','awaiting_response','under_review')")->fetch()['c'];
    } catch (Exception $e) {
        return 0;
    }
}

/** Jumlah banding yang menunggu review (badge admin). */
function getPendingAppealCount($pdo) {
    try {
        ensureAppTables($pdo);
        return (int)$pdo->query("SELECT COUNT(*) c FROM appeals WHERE status = 'pending'")->fetch()['c'];
    } catch (Exception $e) {
        return 0;
    }
}

/** Jumlah notifikasi in-app yang belum dibaca. */
function getUnreadNotificationCount($pdo, $userId) {
    try {
        ensureAppTables($pdo);
        $stmt = $pdo->prepare("SELECT COUNT(*) c FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([(int)$userId]);
        return (int)$stmt->fetch()['c'];
    } catch (Exception $e) {
        return 0;
    }
}

/**
 * Tambah strike ke user; otomatis suspend saat mencapai batas.
 * Aman dipanggil di dalam transaksi pemanggil.
 * Mengembalikan total strike baru (atau -1 bila gagal).
 */
function addStrike($pdo, $userId, $reason = '') {
    $ownTx = !$pdo->inTransaction();
    try {
        ensureTrustColumns($pdo);
        if ($ownTx) $pdo->beginTransaction();
        $pdo->prepare("UPDATE users SET strikes = strikes + 1 WHERE id = ?")->execute([(int)$userId]);
        $stmt = $pdo->prepare("SELECT strikes FROM users WHERE id = ?");
        $stmt->execute([(int)$userId]);
        $total = (int)($stmt->fetch()['strikes'] ?? 0);
        if ($total >= STRIKES_TO_SUSPEND) {
            $pdo->prepare("UPDATE users SET suspended = 1,
                           suspended_reason = COALESCE(NULLIF(?, ''), suspended_reason, 'Mencapai batas strike'),
                           suspended_at = NOW(), unsuspended_at = NULL
                           WHERE id = ?")->execute([(string)$reason, (int)$userId]);
        }
        if ($ownTx) $pdo->commit();
        return $total;
    } catch (Exception $e) {
        if ($ownTx && $pdo->inTransaction()) $pdo->rollBack();
        return -1;
    }
}

// ============================================================
// Sengketa v2, banding web-only, notifikasi, dan upload aman
// ============================================================

const DISPUTE_RESPONSE_HOURS = 48;
const DISPUTE_APPEAL_DAYS     = 7;
const APPEAL_CODE_BYTES       = 16;

const SELLER_DISPUTE_CATEGORIES = [
    'Pembeli tidak membayar',
    'Bukti pembayaran palsu',
    'Pembeli membatalkan sepihak',
    'Pembeli meminta refund di luar aturan',
    'Pembeli mengancam / tidak kooperatif',
    'Lainnya',
];

const REFUND_STATUS_LABEL = [
    'pending'    => 'Menunggu Refund',
    'processing' => 'Sedang Diproses',
    'refunded'   => 'Sudah Direfund',
    'failed'     => 'Refund Gagal',
];

function disputeIsRunning($status) {
    return in_array($status, ['open', 'awaiting_response', 'under_review'], true);
}

function refundStatusLabel($status) {
    return REFUND_STATUS_LABEL[$status] ?? ($status ?: '—');
}

/** Catat aksi admin ke audit log. */
function logModeration($pdo, $adminId, $targetUserId, $action, $note = '', $refType = null, $refId = null, $meta = null) {
    try {
        ensureAppTables($pdo);
        $stmt = $pdo->prepare("INSERT INTO moderation_logs
            (admin_id, target_user_id, action, ref_type, ref_id, note, meta, ip)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $adminId ? (int)$adminId : null,
            $targetUserId ? (int)$targetUserId : null,
            (string)$action,
            $refType,
            $refId ? (int)$refId : null,
            $note !== '' ? (string)$note : null,
            $meta !== null ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Exception $e) {
        // Audit log tidak boleh menggagalkan aksi utama.
    }
}

/** Notifikasi in-app untuk satu user. */
function notifyUser($pdo, $userId, $type, $title, $body = '', $link = '') {
    try {
        ensureAppTables($pdo);
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, type, title, body, link) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([(int)$userId, (string)$type, mb_substr((string)$title, 0, 150), $body !== '' ? (string)$body : null, $link !== '' ? (string)$link : null]);
        return true;
    } catch (Exception $e) {
        return false;
    }
}

/** Notifikasi in-app untuk semua admin. */
function notifyAdmins($pdo, $type, $title, $body = '', $link = '') {
    try {
        $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll();
        foreach ($admins as $a) {
            notifyUser($pdo, (int)$a['id'], $type, $title, $body, $link);
        }
    } catch (Exception $e) {
        // Abaikan.
    }
}

/** Email user (dipakai untuk gate transaksi & outbox). */
function getUserEmail($pdo, $userId) {
    try {
        ensureTrustColumns($pdo);
        $stmt = $pdo->prepare("SELECT email FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([(int)$userId]);
        return trim((string)($stmt->fetch()['email'] ?? ''));
    } catch (Exception $e) {
        return '';
    }
}

/** Wajibkan email sebelum membeli/menjual. */
function requireEmailForTransaction($pdo, $userId, $redirect = '') {
    $email = getUserEmail($pdo, $userId);
    if ($email === '') {
        $_SESSION['flash_error'] = 'Lengkapi email di halaman Akun dulu. Email dipakai untuk notifikasi sengketa dan refund.';
        header('Location: ' . $redirect . 'account.php?need_email=1');
        exit;
    }
}

/** Simpan upload ke folder privat (tidak bisa diakses langsung lewat URL). */
function saveSecureUpload($file, $kind = 'disputes', $prefix = 'file') {
    if (!isset($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [null, 'Pilih file bukti dulu.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return [null, 'Upload bukti gagal, coba lagi.'];
    }
    if ($file['size'] > 3 * 1024 * 1024) {
        return [null, 'Ukuran bukti maksimal 3MB.'];
    }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
    $mime = (is_string($file['tmp_name'] ?? '') && is_file($file['tmp_name']) && function_exists('mime_content_type'))
        ? mime_content_type($file['tmp_name']) : ($file['type'] ?? '');
    if (!isset($allowed[$mime])) {
        return [null, 'Format bukti harus JPG, PNG, WEBP, atau PDF.'];
    }
    $kind = preg_replace('/[^a-z0-9_-]/i', '', (string)$kind);
    $prefix = preg_replace('/[^a-z0-9_-]/i', '', (string)$prefix);
    if ($kind === '') $kind = 'disputes';
    if ($prefix === '') $prefix = 'file';
    $dir = __DIR__ . '/../storage/uploads/' . $kind . '/';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        return [null, 'Gagal membuat folder upload.'];
    }
    $filename = $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . $filename)) {
        return [null, 'Gagal menyimpan bukti ke server.'];
    }
    return [$filename, null];
}

/** Path absolut file privat. Null jika tidak valid. */
function secureUploadPath($kind, $filename) {
    $kind = preg_replace('/[^a-z0-9_-]/i', '', (string)$kind);
    $filename = basename((string)$filename);
    if ($kind === '' || $filename === '') return null;
    $path = realpath(__DIR__ . '/../storage/uploads/' . $kind . '/' . $filename);
    $base = realpath(__DIR__ . '/../storage/uploads/' . $kind);
    if (!$path || !$base || strpos($path, $base) !== 0 || !is_file($path)) return null;
    return $path;
}

function secureUploadMime($path) {
    if (function_exists('mime_content_type')) {
        $mime = mime_content_type($path);
        if ($mime) return $mime;
    }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $map = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];
    return $map[$ext] ?? 'application/octet-stream';
}

/** URL bukti sengketa: file lama di folder payments (privat), file baru lewat endpoint disputes. */
function disputeProofUrl($proof) {
    $proof = basename((string)$proof);
    if ($proof === '') return '';
    if (is_file(__DIR__ . '/../assets/uploads/payments/' . $proof)) {
        return 'file.php?type=payments&file=' . rawurlencode($proof);
    }
    return 'file.php?type=disputes&file=' . rawurlencode($proof);
}

/** Bukti pembayaran disajikan lewat endpoint privat (folder aslinya diblokir .htaccess). */
function paymentProofUrl($proof) {
    $proof = basename((string)$proof);
    return $proof === '' ? '' : 'file.php?type=payments&file=' . rawurlencode($proof);
}

function refundProofUrl($proof) {
    $proof = basename((string)$proof);
    return $proof === '' ? '' : 'file.php?type=refunds&file=' . rawurlencode($proof);
}

function appealEvidenceUrl($evidence) {
    $evidence = basename((string)$evidence);
    return $evidence === '' ? '' : 'file.php?type=appeals&file=' . rawurlencode($evidence);
}

/** Konfigurasi notifikasi; default aman (mode log, tidak mengirim apa pun). */
function notificationsConfig() {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $defaults = [
        'email' => [
            'enabled' => false,
            'host' => 'smtp.gmail.com',
            'port' => 587,
            'encryption' => 'tls',
            'username' => '',
            'password' => '',
            'from_email' => '',
            'from_name' => 'SwiftStore',
        ],
        'whatsapp' => [
            'enabled' => false,
            'token' => '',
            'phone_number_id' => '',
            'api_version' => 'v20.0',
            'language' => 'id',
            'default_template' => 'dispute_update',
        ],
        'admin_emails' => [],
        'admin_phones' => [],
    ];
    $file = __DIR__ . '/../config/notifications.php';
    if (is_file($file)) {
        $loaded = require $file;
        if (is_array($loaded)) {
            $defaults = array_replace_recursive($defaults, $loaded);
        }
    }
    $cfg = $defaults;
    return $cfg;
}

/** Tambah email ke outbox (dikirim oleh worker, bukan di request user). */
function queueEmailAddress($pdo, $recipient, $subject, $body, $template = '', $userId = null) {
    $recipient = trim((string)$recipient);
    if ($recipient === '' || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) return false;
    try {
        ensureAppTables($pdo);
        $stmt = $pdo->prepare("INSERT INTO notification_outbox
            (user_id, channel, recipient, subject, body, template, status, scheduled_at)
            VALUES (?, 'email', ?, ?, ?, ?, 'pending', NOW())");
        $stmt->execute([$userId ? (int)$userId : null, $recipient, mb_substr($subject, 0, 200), $body, $template ?: null]);
        return true;
    } catch (Exception $e) {
        return false;
    }
}

/** Queue email untuk user (menghormati preferensi notify_email). */
function queueEmail($pdo, $userId, $subject, $body, $template = '') {
    try {
        ensureTrustColumns($pdo);
        $stmt = $pdo->prepare("SELECT email, notify_email FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([(int)$userId]);
        $u = $stmt->fetch();
        if (!$u || empty($u['email']) || (int)($u['notify_email'] ?? 1) !== 1) return false;
        return queueEmailAddress($pdo, $u['email'], $subject, $body, $template, (int)$userId);
    } catch (Exception $e) {
        return false;
    }
}

/** Queue WhatsApp untuk user (menghormati preferensi notify_whatsapp). */
function queueWhatsApp($pdo, $userId, $template, $params, $body = '') {
    try {
        ensureTrustColumns($pdo);
        $stmt = $pdo->prepare("SELECT phone, notify_whatsapp FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([(int)$userId]);
        $u = $stmt->fetch();
        if (!$u || empty($u['phone']) || (int)($u['notify_whatsapp'] ?? 1) !== 1) return false;
        ensureAppTables($pdo);
        $stmt = $pdo->prepare("INSERT INTO notification_outbox
            (user_id, channel, recipient, subject, body, template, payload, status, scheduled_at)
            VALUES (?, 'whatsapp', ?, ?, ?, ?, ?, 'pending', NOW())");
        $stmt->execute([
            (int)$userId,
            (string)$u['phone'],
            $template,
            $body !== '' ? $body : null,
            $template,
            json_encode(['params' => array_values($params)], JSON_UNESCAPED_UNICODE),
        ]);
        return true;
    } catch (Exception $e) {
        return false;
    }
}

/** Queue email ke semua admin dari config. */
function queueAdminEmail($pdo, $subject, $body, $template = '') {
    $cfg = notificationsConfig();
    foreach (($cfg['admin_emails'] ?? []) as $email) {
        queueEmailAddress($pdo, $email, $subject, $body, $template);
    }
}

/** Queue WhatsApp ke semua admin dari config. */
function queueAdminWhatsApp($pdo, $template, $params, $body = '') {
    $cfg = notificationsConfig();
    foreach (($cfg['admin_phones'] ?? []) as $phone) {
        try {
            ensureAppTables($pdo);
            $stmt = $pdo->prepare("INSERT INTO notification_outbox
                (user_id, channel, recipient, subject, body, template, payload, status, scheduled_at)
                VALUES (NULL, 'whatsapp', ?, ?, ?, ?, ?, 'pending', NOW())");
            $stmt->execute([$phone, $template, $body ?: null, $template, json_encode(['params' => array_values($params)], JSON_UNESCAPED_UNICODE)]);
        } catch (Exception $e) {}
    }
}

/** Normalisasi nomor WA ke format 62xxx. */
function normalizeWhatsAppNumber($phone) {
    $digits = preg_replace('/\D+/', '', (string)$phone);
    if ($digits === '') return '';
    if (strpos($digits, '0') === 0) return '62' . substr($digits, 1);
    if (strpos($digits, '8') === 0) return '62' . $digits;
    if (strpos($digits, '62') === 0) return $digits;
    return $digits;
}

/** Kirim email via SMTP Gmail/umum. Mengembalikan [ok, error]. */
function smtpSendMail($cfg, $to, $subject, $body) {
    if (empty($cfg['host']) || empty($cfg['username']) || empty($cfg['password']) || empty($cfg['from_email'])) {
        return [false, 'Konfigurasi SMTP belum lengkap.'];
    }
    $host = $cfg['host'];
    $port = (int)($cfg['port'] ?? 587);
    $secure = strtolower((string)($cfg['encryption'] ?? 'tls'));
    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $errno = 0; $errstr = '';
    $fp = @stream_socket_client($remote, $errno, $errstr, 20);
    if (!$fp) return [false, 'Koneksi SMTP gagal: ' . $errstr];
    stream_set_timeout($fp, 20);
    $read = function () use ($fp) {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') break;
        }
        return $data;
    };
    $cmd = function ($command) use ($fp, $read) {
        fwrite($fp, $command . "\r\n");
        return $read();
    };
    $expect = function ($resp, $codes) {
        $code = (int)substr(trim((string)$resp), 0, 3);
        return in_array($code, (array)$codes, true);
    };
    try {
        $resp = $read();
        if (!$expect($resp, 220)) throw new Exception('Server SMTP menolak koneksi.');
        $ehlo = 'EHLO ' . (gethostname() ?: 'localhost');
        $resp = $cmd($ehlo);
        if (!$expect($resp, 250)) throw new Exception('EHLO gagal.');
        if ($secure === 'tls') {
            $resp = $cmd('STARTTLS');
            if (!$expect($resp, 220)) throw new Exception('STARTTLS ditolak.');
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new Exception('Negosiasi TLS gagal.');
            }
            $resp = $cmd($ehlo);
            if (!$expect($resp, 250)) throw new Exception('EHLO setelah TLS gagal.');
        }
        $resp = $cmd('AUTH LOGIN');
        if (!$expect($resp, 334)) throw new Exception('AUTH LOGIN ditolak.');
        $resp = $cmd(base64_encode((string)$cfg['username']));
        if (!$expect($resp, 334)) throw new Exception('Username SMTP ditolak.');
        $resp = $cmd(base64_encode((string)$cfg['password']));
        if (!$expect($resp, 235)) throw new Exception('Password SMTP / App Password ditolak.');

        $from = (string)$cfg['from_email'];
        $resp = $cmd('MAIL FROM:<' . $from . '>');
        if (!$expect($resp, 250)) throw new Exception('MAIL FROM ditolak.');
        $resp = $cmd('RCPT TO:<' . $to . '>');
        if (!$expect($resp, [250, 251])) throw new Exception('RCPT TO ditolak.');
        $resp = $cmd('DATA');
        if (!$expect($resp, 354)) throw new Exception('DATA ditolak.');

        $fromName = (string)($cfg['from_name'] ?? 'SwiftStore');
        $subjectEnc = function_exists('mb_encode_mimeheader')
            ? mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n")
            : $subject;
        $headers = [
            'Date: ' . date('r'),
            'From: ' . ($fromName !== '' ? mb_encode_mimeheader($fromName, 'UTF-8', 'B', ' ') . ' ' : '') . '<' . $from . '>',
            'To: <' . $to . '>',
            'Subject: ' . $subjectEnc,
            'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . ($_SERVER['HTTP_HOST'] ?? 'swiftstore.local') . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'X-Mailer: SwiftStore',
        ];
        $payload = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n") . "\r\n.";
        fwrite($fp, $payload . "\r\n");
        $resp = $read();
        if (!$expect($resp, 250)) throw new Exception('Email ditolak server SMTP.');
        $cmd('QUIT');
        fclose($fp);
        return [true, null];
    } catch (Exception $e) {
        @fclose($fp);
        return [false, $e->getMessage()];
    }
}

/** Kirim template WhatsApp Cloud API. Mengembalikan [ok, error]. */
function sendWhatsAppTemplate($cfg, $to, $template, $params = []) {
    if (empty($cfg['token']) || empty($cfg['phone_number_id'])) {
        return [false, 'Konfigurasi WhatsApp Cloud API belum lengkap.'];
    }
    $to = normalizeWhatsAppNumber($to);
    if ($to === '') return [false, 'Nomor WhatsApp tidak valid.'];
    $url = 'https://graph.facebook.com/' . rawurlencode((string)($cfg['api_version'] ?? 'v20.0'))
         . '/' . rawurlencode((string)$cfg['phone_number_id']) . '/messages';
    $templateObj = [
        'name' => $template,
        'language' => ['code' => (string)($cfg['language'] ?? 'id')],
    ];
    if (!empty($params)) {
        $templateObj['components'] = [[
            'type' => 'body',
            'parameters' => array_map(function ($v) {
                return ['type' => 'text', 'text' => mb_substr((string)$v, 0, 1000)];
            }, array_values($params)),
        ]];
    }
    $payload = json_encode([
        'messaging_product' => 'whatsapp',
        'to' => $to,
        'type' => 'template',
        'template' => $templateObj,
    ], JSON_UNESCAPED_UNICODE);
    $ctx = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "Authorization: Bearer " . $cfg['token'] . "\r\nContent-Type: application/json\r\n",
        'content' => $payload,
        'timeout' => 25,
        'ignore_errors' => true,
    ]]);
    $res = @file_get_contents($url, false, $ctx);
    $code = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
        $code = (int)$m[1];
    }
    if ($res === false || $code < 200 || $code >= 300) {
        return [false, 'WhatsApp API HTTP ' . $code . ($res ? ': ' . mb_substr($res, 0, 300) : '')];
    }
    return [true, null];
}

/** Proses outbox email/WA. Dipanggil oleh bin/process_notifications.php atau admin. */
function processNotificationOutbox($pdo, $limit = 20) {
    ensureAppTables($pdo);
    $cfg = notificationsConfig();
    $stats = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
    $stmt = $pdo->prepare("SELECT * FROM notification_outbox
                           WHERE status = 'pending' AND (scheduled_at IS NULL OR scheduled_at <= NOW())
                           ORDER BY id ASC LIMIT " . max(1, (int)$limit));
    $stmt->execute();
    $rows = $stmt->fetchAll();
    foreach ($rows as $row) {
        $ok = false; $err = '';
        $payload = json_decode($row['payload'] ?? '', true) ?: [];
        if ($row['channel'] === 'email') {
            if (empty($cfg['email']['enabled'])) {
                $err = 'Email nonaktif (mode log). Isi config/notifications.php.';
            } else {
                [$ok, $err] = smtpSendMail($cfg['email'], $row['recipient'], $row['subject'] ?: 'SwiftStore', $row['body'] ?: '');
            }
        } elseif ($row['channel'] === 'whatsapp') {
            if (empty($cfg['whatsapp']['enabled'])) {
                $err = 'WhatsApp nonaktif (mode log). Isi config/notifications.php.';
            } else {
                [$ok, $err] = sendWhatsAppTemplate($cfg['whatsapp'], $row['recipient'], $row['template'] ?: $cfg['whatsapp']['default_template'], $payload['params'] ?? []);
            }
        } else {
            $err = 'Channel tidak dikenal.';
        }
        if ($ok) {
            $pdo->prepare("UPDATE notification_outbox SET status='sent', attempts=attempts+1, sent_at=NOW(), last_error=NULL WHERE id=?")->execute([(int)$row['id']]);
            $stats['sent']++;
        } else {
            $status = (empty($cfg[$row['channel']]['enabled'] ?? false)) ? 'skipped' : 'failed';
            $pdo->prepare("UPDATE notification_outbox SET status=?, attempts=attempts+1, last_error=? WHERE id=?")->execute([$status, $err, (int)$row['id']]);
            if ($status === 'skipped') $stats['skipped']++; else $stats['failed']++;
        }
    }
    return $stats;
}

/** Kirim notifikasi sengketa ke pihak terkait + admin. */
function notifyDisputeEvent($pdo, $disputeId, $event, $extra = []) {
    try {
        ensureTrustTables($pdo);
        $stmt = $pdo->prepare("SELECT d.*, l.title AS listing_title, b.username AS buyer_username, s.username AS seller_username
                               FROM disputes d
                               JOIN listings l ON l.id = d.listing_id
                               JOIN users b ON b.id = d.buyer_id
                               JOIN users s ON s.id = d.seller_id
                               WHERE d.id = ? LIMIT 1");
        $stmt->execute([(int)$disputeId]);
        $d = $stmt->fetch();
        if (!$d) return;
        $link = 'dispute_detail.php?id=' . (int)$d['id'];
        $titles = [
            'opened'   => 'Sengketa baru dibuka',
            'response' => 'Tanggapan baru di sengketa',
            'resolved' => 'Sengketa telah diputus',
            'refund'   => 'Status refund diperbarui',
        ];
        $title = $titles[$event] ?? 'Pembaruan sengketa';
        $body = 'Transaksi "' . $d['listing_title'] . '" — status: ' . disputeStatusLabel($d['status']);
        if (!empty($extra['message'])) $body .= '. ' . $extra['message'];
        $recipients = [(int)$d['buyer_id'], (int)$d['seller_id']];
        $template = $event === 'refund' ? 'refund_update' : 'dispute_' . $event;
        foreach (array_unique($recipients) as $uid) {
            notifyUser($pdo, $uid, 'dispute_' . $event, $title, $body, $link);
            queueEmail($pdo, $uid, 'SwiftStore — ' . $title, $body . "\n\n" . $link, $template);
            queueWhatsApp($pdo, $uid, $template, [$d['listing_title'], disputeStatusLabel($d['status']), $extra['message'] ?? ''], $body);
        }
        notifyAdmins($pdo, 'admin_dispute_' . $event, $title, $body, 'admin/disputes.php');
        if (in_array($event, ['opened', 'resolved'], true)) {
            queueAdminEmail($pdo, 'SwiftStore — ' . $title, $body . "\n\n" . $link, 'admin_' . $template);
            queueAdminWhatsApp($pdo, 'admin_' . $template, [$d['listing_title'], disputeStatusLabel($d['status']), $extra['message'] ?? '']);
        }
    } catch (Exception $e) {
        // Notifikasi tidak boleh menggagalkan alur utama.
    }
}

/** Notifikasi banding: in-app saja (banding web-only). */
function notifyAppealEvent($pdo, $appealId, $event, $extra = []) {
    try {
        ensureAppTables($pdo);
        $stmt = $pdo->prepare("SELECT a.*, u.username FROM appeals a JOIN users u ON u.id = a.user_id WHERE a.id = ? LIMIT 1");
        $stmt->execute([(int)$appealId]);
        $a = $stmt->fetch();
        if (!$a) return;
        $title = $event === 'submitted' ? 'Banding baru diajukan' : 'Status banding diperbarui';
        $body = 'Banding ' . ($a['appeal_type'] === 'suspension' ? 'suspend' : 'sengketa') . ' — status: ' . appealStatusLabel($a['status']);
        if (!empty($extra['message'])) $body .= '. ' . $extra['message'];
        notifyUser($pdo, (int)$a['user_id'], 'appeal_' . $event, $title, $body, 'appeal_status.php');
        notifyAdmins($pdo, 'admin_appeal_' . $event, $title, $body . ' (@' . $a['username'] . ')', 'admin/appeals.php');
    } catch (Exception $e) {
        // Abaikan.
    }
}

/** Notifikasi suspend/restore: email + WA + in-app. */
function notifySuspensionEvent($pdo, $userId, $restored, $reason = '') {
    try {
        if ($restored) {
            $title = 'Akun SwiftStore dipulihkan';
            $body = 'Akunmu sudah aktif kembali. Silakan login dan patuhi aturan.';
            notifyUser($pdo, $userId, 'account_restored', $title, $body, 'login.php');
            queueEmail($pdo, $userId, 'SwiftStore — ' . $title, $body, 'account_restored');
            queueWhatsApp($pdo, $userId, 'account_restored', ['Akun aktif kembali'], $body);
        } else {
            $title = 'Akun SwiftStore disuspend';
            $body = 'Akunmu disuspend. Alasan: ' . ($reason ?: 'pelanggaran aturan') . '. Ajukan banding lewat halaman banding (username + password).';
            notifyUser($pdo, $userId, 'account_suspended', $title, $body, 'appeal.php');
            queueEmail($pdo, $userId, 'SwiftStore — ' . $title, $body . "\n\nBanding: appeal.php", 'account_suspended');
            queueWhatsApp($pdo, $userId, 'account_suspended', [$reason ?: 'pelanggaran aturan'], $body);
        }
    } catch (Exception $e) {
        // Abaikan.
    }
}

/** Rate limit banding publik. */
function appealAttemptAllowed($pdo, $ip, $username, $windowMinutes = 15, $max = 5) {
    try {
        ensureAppTables($pdo);
        $stmt = $pdo->prepare("SELECT COUNT(*) c FROM appeal_attempts
                               WHERE created_at >= DATE_SUB(NOW(), INTERVAL " . max(1, (int)$windowMinutes) . " MINUTE)
                                 AND (ip = ? OR (username <> '' AND username = ?))");
        $stmt->execute([(string)$ip, (string)$username]);
        return (int)$stmt->fetch()['c'] < (int)$max;
    } catch (Exception $e) {
        return false;
    }
}

function recordAppealAttempt($pdo, $ip, $username, $success) {
    try {
        ensureAppTables($pdo);
        $stmt = $pdo->prepare("INSERT INTO appeal_attempts (ip, username, success) VALUES (?, ?, ?)");
        $stmt->execute([(string)$ip, mb_substr((string)$username, 0, 50), $success ? 1 : 0]);
    } catch (Exception $e) {}
}

function generateAppealCode() {
    return bin2hex(random_bytes(APPEAL_CODE_BYTES));
}

function hashAppealCode($code) {
    return hash('sha256', (string)$code);
}


function getLang() {
    $lang = $_SESSION['lang'] ?? 'id';
    return ($lang === 'en') ? 'en' : 'id';
}

function t($key) {
    static $dict = null;
    static $loaded = null;
    $lang = getLang();
    if ($dict === null || $loaded !== $lang) {
        $file = __DIR__ . ($lang === 'en' ? '/lang_en.php' : '/lang_id.php');
        $dict = is_file($file) ? require $file : [];
        $loaded = $lang;
    }
    return $dict[$key] ?? $key;
}

/**
 * Ikon inline SVG (gaya Lucide) untuk sidebar/header.
 * Ditulis langsung di PHP agar tetap tampil tanpa koneksi internet.
 */
function navIcon($name, $size = 20) {
    static $icons = null;
    if ($icons === null) {
        $icons = [
            'home'      => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V9.5"/>',
            'login'     => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/>',
            'register'  => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6"/><path d="M22 11h-6"/>',
            'plus'      => '<path d="M12 5v14"/><path d="M5 12h14"/>',
            'list'      => '<path d="M8 6h13"/><path d="M8 12h13"/><path d="M8 18h13"/><path d="M3 6h.01"/><path d="M3 12h.01"/><path d="M3 18h.01"/>',
            'bag'       => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>',
            'tag'       => '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L2 12V2h10l8.6 8.6a2 2 0 0 1 0 2.8z"/><circle cx="7" cy="7" r="1"/>',
            'flag'      => '<path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><path d="M4 22v-7"/>',
            'user'      => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
            'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
            'package'   => '<path d="M21 8a2 2 0 0 0-1-1.7l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.7l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/>',
            'users'     => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.9"/><path d="M16 3.1a4 4 0 0 1 0 7.8"/>',
            'gamepad'   => '<rect x="2" y="6" width="20" height="12" rx="4"/><path d="M6 12h4"/><path d="M8 10v4"/><path d="M15 13h.01"/><path d="M18 11h.01"/>',
            'tags'      => '<path d="M9 5H4a2 2 0 0 0-2 2v5l7.6 7.6a2 2 0 0 0 2.8 0l5.2-5.2a2 2 0 0 0 0-2.8z"/><circle cx="6.5" cy="9.5" r="1"/>',
            'alert'     => '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
            'scale'     => '<path d="M12 3v18"/><path d="M7 21h10"/><path d="M5 7h14"/><path d="M5 7 2 14h6z"/><path d="M19 7l-3 7h6z"/>',
            'logout'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
            'menu'      => '<path d="M3 6h18"/><path d="M3 12h18"/><path d="M3 18h18"/>',
            'arrow-left'=> '<path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/>',
            'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
            'sun'       => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>',
            'moon'      => '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>',
            'globe'     => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a15 15 0 0 1 4 9 15 15 0 0 1-4 9 15 15 0 0 1-4-9 15 15 0 0 1 4-9z"/>',
            'camera'    => '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>',
            'bell'      => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
            'dot'       => '<circle cx="12" cy="12" r="8"/>',
        ];
    }
    $path = $icons[$name] ?? $icons['dot'];
    $size = (int) $size;
    return '<svg class="nav-icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none"'
        . ' stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"'
        . ' aria-hidden="true" focusable="false">' . $path . '</svg>';
}
