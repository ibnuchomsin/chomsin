-- ============================================================
-- KAIZEN SYSTEM - Migrasi 2026-12-28
-- Master Data (Produk, Supplier, Curah): kolom `status`
-- Nilai: 'Aktif' (default, termasuk seluruh data lama) / 'Tidak Aktif'.
-- Master Material (tools/data/master_materials.json) memakai field
-- `status` dengan nilai & default yang sama (ditangani aplikasi).
-- ============================================================

ALTER TABLE `master_products`
  ADD COLUMN IF NOT EXISTS `status` VARCHAR(16) NOT NULL DEFAULT 'Aktif' AFTER `price`;

ALTER TABLE `master_suppliers`
  ADD COLUMN IF NOT EXISTS `status` VARCHAR(16) NOT NULL DEFAULT 'Aktif' AFTER `contact`;

ALTER TABLE `master_curahs`
  ADD COLUMN IF NOT EXISTS `status` VARCHAR(16) NOT NULL DEFAULT 'Aktif' AFTER `description`;
