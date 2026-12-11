<?php
/**
 * Konfigurasi notifikasi email/WhatsApp.
 *
 * Default: semua channel dimatikan (mode log). Notifikasi in-app tetap berjalan.
 * Isi kredensial di sini untuk mengaktifkan pengiriman sebenarnya.
 *
 * Gmail:
 * - Aktifkan 2-Step Verification.
 * - Buat App Password 16 karakter, lalu isi di password.
 * - Gunakan email Gmail yang sama untuk username dan from_email.
 *
 * WhatsApp Cloud API:
 * - Buat app di Meta for Developers, tambahkan WhatsApp.
 * - Isi permanent access token dan Phone Number ID.
 * - Buat template Utility bahasa Indonesia dengan nama:
 *   dispute_opened, dispute_response, dispute_resolved, refund_update,
 *   dispute_deadline_reminder, account_suspended, account_restored,
 *   dan template admin_* jika ingin admin menerima WA.
 * - Setelah template disetujui, ubah enabled menjadi true.
 */
return [
    'email' => [
        'enabled'    => false,
        'host'       => 'smtp.gmail.com',
        'port'       => 587,
        'encryption' => 'tls', // tls (587) atau ssl (465)
        'username'   => 'email@gmail.com',
        'password'   => 'APP_PASSWORD_16_KARAKTER',
        'from_email' => 'email@gmail.com',
        'from_name'  => 'SwiftStore',
    ],
    'whatsapp' => [
        'enabled'          => false,
        'token'            => 'META_PERMANENT_ACCESS_TOKEN',
        'phone_number_id'  => 'PHONE_NUMBER_ID',
        'api_version'      => 'v20.0',
        'language'         => 'id',
        'default_template' => 'dispute_opened',
    ],
    // Admin yang menerima salinan email/WA untuk sengketa baru & putusan.
    'admin_emails' => [
        // 'admin@example.com',
    ],
    'admin_phones' => [
        // '6281234567890',
    ],
];
