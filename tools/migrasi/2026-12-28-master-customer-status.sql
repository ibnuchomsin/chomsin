-- ============================================================
-- KAIZEN SYSTEM - Migrasi 2026-12-28 (lanjutan)
-- Master Data Customer: kolom `status`
-- Nilai: 'Aktif' (default, termasuk seluruh data lama) / 'Tidak Aktif'.
-- ============================================================

ALTER TABLE `master_customers`
  ADD COLUMN IF NOT EXISTS `status` VARCHAR(16) NOT NULL DEFAULT 'Aktif' AFTER `address`;
