<p align="center">
  <img src="assets/img/logo.png" alt="Logo SwiftStore" width="140">
</p>

<h1 align="center">SwiftStore</h1>

<p align="center">
  <b>Marketplace jual beli akun game</b> — aman, cepat, dan transparan.<br>
  PHP native + MySQL, tanpa framework. Siap dijalankan di Laragon.
</p>

<p align="center">
  <img alt="PHP" src="https://img.shields.io/badge/PHP-8.x-777BB4?logo=php&logoColor=white">
  <img alt="MySQL" src="https://img.shields.io/badge/MySQL-MariaDB-4479A1?logo=mysql&logoColor=white">
  <img alt="Laragon" src="https://img.shields.io/badge/Laragon-ready-0e83cd">
  <img alt="Status" src="https://img.shields.io/badge/status-tugas%20akhir-success">
</p>

---

## Tentang Proyek

**SwiftStore** adalah aplikasi web marketplace untuk jual beli akun game (Mobile Legends, Free Fire, Genshin Impact, Valorant, PUBG Mobile, dan lainnya). Pembeli dapat mencari listing, membeli akun, mengunggah bukti pembayaran, dan membuka sengketa bila transaksi tidak sesuai. Penjual dapat memasang listing, memverifikasi pembayaran, dan mengelola penjualannya. Admin memantau seluruh aktivitas, menghapus listing yang melanggar, menengahi sengketa, serta meninjau banding.

Aplikasi dibangun dengan **PHP native** (tanpa framework) dan **MySQL**, sehingga mudah dipelajari, dijalankan di Laragon, maupun diunggah ke shared hosting biasa.

---

## Daftar Isi

- [Fitur Utama](#fitur-utama)
- [Screenshot](#screenshot)
- [Teknologi](#teknologi)
- [Struktur Folder](#struktur-folder)
- [Instalasi di Laragon](#instalasi-di-laragon)
- [Akun Default](#akun-default)
- [Alur Transaksi](#alur-transaksi)
- [Sengketa, Banding & Sanksi](#sengketa-banding--sanksi)
- [Keamanan](#keamanan)
- [Notifikasi Email & WhatsApp](#notifikasi-email--whatsapp)
- [Catatan Produksi](#catatan-produksi)

---

## Fitur Utama

### Untuk Pembeli
- Registrasi & login dengan password ter-hash (bcrypt).
- Pencarian listing berdasarkan kata kunci, game, genre, rentang harga, dan urutan.
- Detail listing dengan galeri foto, deskripsi, harga, rating penjual, dan tombol beli / hubungi penjual via WhatsApp.
- Upload bukti pembayaran; status pesanan berubah **Menunggu → Terjual** setelah dikonfirmasi penjual.
- Kredensial akun game hanya terbuka untuk pembeli yang sah (plus penjual & admin).
- Halaman **Pesanan Saya** untuk memantau seluruh transaksi dan mengunggah bukti.
- Membuka sengketa maksimal **3×24 jam** setelah transaksi selesai, lengkap dengan unggah bukti.
- Memberi rating & ulasan kepada penjual setelah transaksi.

### Untuk Penjual
- Pasang listing: foto, game, genre, judul, deskripsi, harga, nomor WhatsApp, dan kredensial akun.
- Kelola listing: edit, tandai terjual, aktifkan kembali, atau hapus.
- Halaman **Penjualan Saya** untuk melihat pesanan masuk dan memverifikasi pembayaran.
- Membuka sengketa dari sisi penjual bila pembeli tidak bertanggung jawab.
- Notifikasi in-app saat ada pesanan, pembayaran, atau sengketa baru.

### Untuk Admin
- Dashboard statistik real-time: total listing, listing aktif/terjual/dihapus, laporan, sengketa berjalan, banding menunggu, user suspended, dan total user.
- Moderasi listing: hapus listing yang tidak layak kapan saja.
- Kelola user: suspend/aktifkan akun dan hapus user beserta listingnya.
- Tinjau laporan pelanggaran dari pengguna.
- Putuskan sengketa: menangkan pembeli atau penjual, beri strike, dan catat refund.
- Tinjau banding akun maupun banding sengketa (terima/tolak dengan catatan).
- Kelola game & genre, serta lihat riwayat moderasi.
- Outbox notifikasi email/WhatsApp dan pengiriman ulang yang gagal.

### Tampilan & Umum
- **Mode gelap/terang** yang tersimpan di `localStorage` (default gelap).
- **Bahasa Indonesia & Inggris** (switch ID/EN).
- Sidebar rail yang melebar saat di-hover di desktop, dan drawer di layar kecil.
- Desain responsif untuk desktop, tablet, dan mobile.
- Notifikasi in-app (lonceng) untuk aktivitas penting.

---

## Screenshot

### Beranda & Pencarian
<p align="center">
  <img src="presentation/screenshots/01-home-dark.png" alt="Beranda SwiftStore mode gelap" width="900">
</p>
<p align="center"><em>Beranda mode gelap: hero, filter pencarian (game, genre, harga, urutan), dan katalog listing.</em></p>

<p align="center">
  <img src="presentation/screenshots/02-home-light.png" alt="Beranda SwiftStore mode terang" width="900">
</p>
<p align="center"><em>Mode terang dengan konten yang sama — tema dapat diganti kapan saja lewat tombol matahari/bulan.</em></p>

### Detail Listing
<p align="center">
  <img src="presentation/screenshots/03-listing-detail.png" alt="Detail listing akun game" width="900">
</p>
<p align="center"><em>Galeri foto, kategori game/genre, harga, status ketersediaan, dan deskripsi akun. Kredensial dikunci sampai transaksi sah.</em></p>

### Form Jual Akun
<p align="center">
  <img src="presentation/screenshots/15-sell-form.png" alt="Form pasang listing" width="900">
</p>
<p align="center"><em>Form pasang listing: unggah foto, pilih game & genre, isi spesifikasi, harga, nomor WhatsApp, dan kredensial akun.</em></p>

### Pesanan & Penjualan
| Pesanan Pembeli | Penjualan Penjual |
| --- | --- |
| <img src="presentation/screenshots/04-my-orders.png" alt="Halaman pesanan pembeli" width="440"> | <img src="presentation/screenshots/06-my-sales.png" alt="Halaman penjualan penjual" width="440"> |
| Status pesanan, tombol upload bukti bayar, dan akses sengketa. | Verifikasi pembayaran, konfirmasi terjual, dan akses kredensial. |

### Sengketa & Refund
| Sengketa Pembeli | Refund |
| --- | --- |
| <img src="presentation/screenshots/05-dispute-buyer.png" alt="Sengketa pembeli" width="440"> | <img src="presentation/screenshots/05b-dispute-refund.png" alt="Halaman refund" width="440"> |
| Buka sengketa dengan deadline tanggapan 48 jam. | Refund dicatat lengkap dengan bukti dan tanggal. |

<p align="center">
  <img src="presentation/screenshots/09-admin-disputes.png" alt="Kelola sengketa admin" width="900">
</p>
<p align="center"><em>Admin melihat semua sengketa, deadline, pihak yang terlibat, lalu memutuskan pemenang dan sanksi.</em></p>

<p align="center">
  <img src="presentation/screenshots/10-admin-refund.png" alt="Halaman refund admin" width="900">
</p>
<p align="center"><em>Refund dapat ditinjau; nominal, status, dan bukti tercatat otomatis.</em></p>

### Banding
| Cek Status Banding | Tinjau Banding (Admin) |
| --- | --- |
| <img src="presentation/screenshots/07-appeal-status.png" alt="Cek status banding" width="440"> | <img src="presentation/screenshots/11-admin-appeals.png" alt="Tinjau banding admin" width="440"> |
| Cek via kode banding atau username + password. | Terima (pulihkan akun/buka sengketa) atau tolak dengan catatan. |

### Dashboard Admin
<p align="center">
  <img src="presentation/screenshots/08-admin-dashboard.png" alt="Dashboard admin" width="900">
</p>
<p align="center"><em>Statistik real-time dan daftar hal yang perlu ditindaklanjuti admin.</em></p>

### Kelola User
<p align="center">
  <img src="presentation/screenshots/12-admin-users.png" alt="Kelola user admin" width="900">
</p>
<p align="center"><em>Suspend/aktifkan akun, lihat strike, dan hapus user beserta listingnya.</em></p>

### Tampilan Mobile
<p align="center">
  <img src="presentation/screenshots/14-mobile-home.png" alt="Tampilan mobile" width="300">
</p>
<p align="center"><em>Layout responsif: sidebar berubah menjadi drawer dan kartu listing menyesuaikan lebar layar.</em></p>

> Catatan: screenshot diambil dari data demo aplikasi.

---

## Teknologi

| Bagian | Teknologi |
| --- | --- |
| Backend | PHP 8 native (PDO, session, prepared statements) |
| Database | MySQL / MariaDB |
| Frontend | HTML5, CSS3 (custom properties), JavaScript vanilla |
| Gambar | Upload JPG/PNG/WEBP + kompresi GD, thumbnail otomatis |
| Lingkungan | Laragon (Apache + MySQL) atau hosting PHP+MySQL |

---

## Struktur Folder

```text
swiftstore/
├── admin/                  Halaman khusus admin
│   ├── index.php           Dashboard & statistik
│   ├── listings.php        Kelola semua listing
│   ├── users.php           Kelola user & suspend
│   ├── reports.php         Laporan pelanggaran
│   ├── disputes.php        Daftar sengketa
│   ├── resolve_dispute.php Putusan sengketa
│   ├── appeals.php         Daftar banding
│   ├── review_appeal.php   Tinjau banding
│   ├── games.php           Kelola game
│   ├── genres.php          Kelola genre
│   └── notifications.php   Outbox notifikasi
├── assets/
│   ├── css/style.css       Semua styling (tema gelap/terang, sidebar, responsif)
│   ├── js/app.js           Interaksi UI (tema, sidebar, preview bukti)
│   ├── img/logo.png        Logo aplikasi
│   └── uploads/            Foto listing & bukti bayar (isi privat tidak di-commit)
├── bin/
│   └── process_notifications.php  Worker CLI pengiriman email/WhatsApp
├── config/
│   ├── database.php        Koneksi PDO ke MySQL
│   └── notifications.php   Konfigurasi SMTP & WhatsApp Cloud API
├── includes/
│   ├── functions.php       Auth, CSRF, upload aman, notifikasi, sengketa, banding
│   ├── header.php / footer.php
│   └── lang_id.php / lang_en.php
├── presentation/
│   └── screenshots/        Screenshot dokumentasi
├── storage/
│   └── .htaccess           Blokir akses langsung ke file privat
├── index.php               Beranda / katalog listing
├── login.php / register.php / logout.php
├── sell.php                Form pasang listing
├── my_listings.php         Dashboard listing milik user
├── my_orders.php           Pesanan pembeli + form sengketa
├── my_sales.php            Penjualan penjual + form sengketa
├── dispute.php             Buka sengketa (deadline & bukti aman)
├── dispute_detail.php      Thread sengketa, putusan, refund, banding
├── listing.php             Detail listing + beli / hubungi WA
├── buy.php                 Proses pembelian (gate email)
├── appeal.php              Form banding publik
├── appeal_status.php       Cek status banding
├── file.php                Endpoint privat penyaji bukti
├── database.sql            Skema database siap import
└── README.md
```

---

## Instalasi di Laragon

### 1. Siapkan project
Copy folder project ke direktori `www` Laragon, misalnya:

```text
C:\laragon\www\swiftstore
```

### 2. Jalankan Laragon
Klik **Start All** dan pastikan **Apache** serta **MySQL** aktif (indikator hijau).

### 3. Import database
1. Buka **phpMyAdmin** (`http://localhost/phpmyadmin`).
2. Klik tab **Import**.
3. Pilih file `database.sql` dari folder project.
4. Klik **Go / Kirim**.

Perintah ini membuat database `swiftstore` beserta seluruh tabel (`users`, `listings`, `transactions`, `listing_photos`, `games`, `genres`, `reports`, `reviews`, `disputes`, `dispute_messages`, `refunds`, `appeals`, `moderation_logs`, `notifications`, `notification_outbox`).

### 4. Cek konfigurasi database
Buka `config/database.php`. Default sudah cocok untuk Laragon:

```php
$DB_HOST = '127.0.0.1';
$DB_NAME = 'swiftstore';
$DB_USER = 'root';
$DB_PASS = '';
```

Ubah bila konfigurasi MySQL kamu berbeda.

### 5. Buka aplikasi
- `http://swiftstore.test` (domain otomatis Laragon), atau
- `http://localhost/swiftstore`

### 6. Pastikan folder upload dapat ditulis
Folder `assets/uploads/` dan `assets/uploads/payments/` harus dapat ditulis web server (di Windows/Laragon biasanya otomatis).

---

## Akun Default

Akun admin dibuat otomatis saat halaman pertama diakses setelah `database.sql` diimport **dan tabel `users` masih kosong**:

| Peran | Username | Password |
| --- | --- | --- |
| Admin | `admin` | `admin123` |

> ⚠️ Segera ganti password default setelah login pertama. Caranya: buat user baru, ubah `role` menjadi `admin` lewat phpMyAdmin, lalu hapus/ubah akun admin default.

---

## Alur Transaksi

```text
Pembeli klik "Beli"
        │
        ▼
Status: Menunggu
        │
        ▼
Pembeli upload bukti pembayaran
        │
        ▼
Penjual verifikasi → "Konfirmasi Pembayaran"
        │
        ▼
Status: Terjual
        │
        ▼
Kredensial akun game terbuka untuk pembeli (juga penjual & admin)
        │
        ├── Transaksi sesuai ──► Selesai + rating
        │
        └── Ada masalah ──► Sengketa maks. 3×24 jam
```

- Kredensial dikunci selama listing berstatus tersedia/menunggu.
- Strike & suspend diberikan bila terbukti melanggar; **3 strike = suspend otomatis**.
- Akun suspended tidak bisa login dan otomatis ditendang bila sedang online.

---

## Sengketa, Banding & Sanksi

### Sengketa
- Dapat dibuka pembeli **maupun penjual** maksimal **3×24 jam** setelah transaksi selesai.
- Status awal **Menunggu Tanggapan** dengan deadline **48 jam**.
- Bukti disimpan di `storage/uploads/disputes/` dan hanya bisa dilihat pihak terkait + admin melalui `file.php`.

### Refund
- Jika pembeli menang, refund penuh dicatat lengkap dengan bukti dan tanggal.
- Refund dapat ditinjau dan diselesaikan oleh admin.

### Banding
- **Banding sengketa:** maksimal 7 hari setelah putusan, satu banding aktif per sengketa.
- **Banding suspensi:** form publik di `appeal.php` dengan username + password (tanpa OTP/WA/email).
- Kode banding disimpan sebagai **SHA-256 hash**, bukan plaintext.
- Status dapat dicek di `appeal_status.php` memakai kode banding atau username + password.
- Rate limit: 5 percobaan per 15 menit per IP/username.
- Notifikasi banding hanya in-app.

---

## Keamanan

- Password di-hash dengan `password_hash()` (bcrypt), tidak pernah disimpan plaintext.
- Semua query memakai **prepared statements (PDO)** — aman dari SQL Injection.
- Semua output di-escape dengan `htmlspecialchars()` — aman dari XSS.
- Setiap form dilindungi **CSRF token**.
- Validasi upload: hanya JPG/PNG/WEBP, maksimal 3MB, nama file diacak, MIME dicek.
- Bukti privat disimpan di `storage/` yang diblokir `.htaccess`, lalu disajikan lewat `file.php` dengan pengecekan hak akses.
- Riwayat tindakan admin dicatat di `moderation_logs`.
- Tidak ada akun admin yang dibuat ulang setelah dihapus — mencegah backdoor.

---

## Notifikasi Email & WhatsApp

Secara default **keduanya dimatikan** (mode log); notifikasi in-app tetap berjalan.

Untuk mengaktifkan, edit `config/notifications.php`:

- **Gmail SMTP** — aktifkan 2-Step Verification, buat App Password 16 karakter, isi `username`, `password`, `from_email`, lalu `enabled => true`.
- **WhatsApp Cloud API** — buat app di Meta for Developers, isi permanent access token dan `phone_number_id`, siapkan template Utility berbahasa Indonesia (`dispute_opened`, `dispute_response`, `dispute_resolved`, `refund_update`, `account_suspended`, `account_restored`, dan `admin_*`), lalu `enabled => true`.

Proses outbox:

```bash
php bin/process_notifications.php
```

Dapat dijadwalkan lewat Task Scheduler (Windows) atau cron (Linux). Admin juga bisa memproses manual dari `admin/notifications.php`.

---

## Catatan Produksi

Project ini adalah demo/tugas akhir yang siap dipakai di Laragon atau hosting PHP+MySQL biasa. Untuk production sungguhan, pertimbangkan:

- HTTPS dan hardening server.
- Rate limiting login & verifikasi 2 faktor.
- Verifikasi nomor WhatsApp/email.
- Payment gateway bila ingin pembayaran otomatis (saat ini transaksi diselesaikan manual via WhatsApp).
- Backup database & file upload rutin.
- Ganti akun admin default dan kredensial contoh.

---

## Privasi Data

Folder upload pengguna (foto akun, bukti pembayaran, bukti sengketa/banding) **tidak disertakan** ke repository ini. File `.gitignore` sudah mengatur hal ini secara otomatis. Screenshot dokumentasi menggunakan data demo.

---

<p align="center">
  Dibuat untuk pembelajaran PHP + MySQL.<br>
  <b>SwiftStore</b> — jual beli akun game, aman dan cepat.
</p>
