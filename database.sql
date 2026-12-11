-- =========================================================
-- SwiftStore - Database Schema
-- Import file ini lewat phpMyAdmin (Laragon) SEBELUM membuka
-- website. Buat database baru bernama "swiftstore" lalu
-- import file ini ke dalamnya (atau jalankan langsung, karena
-- file ini sudah membuat database-nya sendiri).
-- =========================================================

CREATE DATABASE IF NOT EXISTS swiftstore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE swiftstore;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  email VARCHAR(190) NULL UNIQUE,
  notify_email TINYINT(1) NOT NULL DEFAULT 1,
  notify_whatsapp TINYINT(1) NOT NULL DEFAULT 1,
  lang VARCHAR(2) NOT NULL DEFAULT 'id',
  avatar VARCHAR(255) NULL,
  role ENUM('admin','user') NOT NULL DEFAULT 'user',
  strikes INT NOT NULL DEFAULT 0,
  suspended TINYINT(1) NOT NULL DEFAULT 0,
  suspended_reason VARCHAR(500) NULL,
  suspended_at DATETIME NULL,
  suspended_by INT NULL,
  unsuspended_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS listings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  seller_id INT NOT NULL,
  game VARCHAR(50) NOT NULL,
  genre VARCHAR(50) NULL DEFAULT 'Lainnya',
  title VARCHAR(150) NOT NULL,
  description TEXT NOT NULL,
  price DECIMAL(12,0) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  photo VARCHAR(255) DEFAULT NULL,
  status ENUM('active','pending','sold','removed') NOT NULL DEFAULT 'active',
  account_email VARCHAR(100) NULL,
  account_password VARCHAR(100) NULL,
  account_note TEXT NULL,
  removed_reason TEXT NULL,
  removed_at DATETIME NULL,
  admin_hidden TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_listing_seller FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS transactions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  listing_id INT NOT NULL,
  buyer_id INT NOT NULL,
  seller_id INT NOT NULL,
  price DECIMAL(12,0) NOT NULL,
  status ENUM('pending','completed','cancelled') NOT NULL DEFAULT 'pending',
  expires_at DATETIME NULL,
  payment_proof VARCHAR(255) NULL,
  proof_at DATETIME NULL,
  completed_at DATETIME NULL,
  buyer_deleted TINYINT(1) NOT NULL DEFAULT 0,
  seller_deleted TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_trx_listing FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE CASCADE,
  CONSTRAINT fk_trx_buyer FOREIGN KEY (buyer_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_trx_seller FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS listing_photos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  listing_id INT NOT NULL,
  photo VARCHAR(255) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_photo_listing FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS games (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT IGNORE INTO games (name) VALUES
  ('Mobile Legends'), ('Free Fire'), ('PUBG Mobile'), ('Valorant'), ('Genshin Impact'),
  ('Honkai Star Rail'), ('Clash of Clans'), ('Clash Royale'), ('Roblox'), ('Minecraft'),
  ('EA FC / FIFA Mobile'), ('Lainnya');

CREATE TABLE IF NOT EXISTS genres (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT IGNORE INTO genres (name) VALUES
  ('FPS'), ('MOBA'), ('RPG'), ('Battle Royale'), ('Action'), ('Adventure'),
  ('Sports'), ('Racing'), ('Strategy'), ('Simulation'), ('Horror'), ('Lainnya');

CREATE TABLE IF NOT EXISTS reports (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reviews (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS disputes (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS dispute_messages (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS refunds (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS appeals (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS appeal_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NULL,
  username VARCHAR(50) NULL,
  success TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_attempt_lookup (ip, username, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS moderation_logs (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notification_outbox (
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
) ENGINE=InnoDB;

-- Catatan: akun admin default (username: admin / password: admin123)
-- akan dibuat OTOMATIS oleh aplikasi saat pertama kali halaman
-- dibuka, jadi tidak perlu di-insert manual di sini.
