-- ============================================================
-- KAIZEN SYSTEM - Migrasi 2026-12-24
-- Foto profil user: kolom `photo` di tabel users
-- (menyimpan path /kaizen/uploads/user-photo-*.jpg)
-- ============================================================

ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `photo` VARCHAR(255) DEFAULT NULL AFTER `name`;
