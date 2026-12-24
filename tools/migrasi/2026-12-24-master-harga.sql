-- ============================================================
-- KAIZEN SYSTEM - Migrasi 2026-12-24
-- Master Data: kolom Harga (Rp) pada Master Produk & Master Curah
-- (Master Material disimpan di tools/data/master_materials.json,
--  field "price" ditambahkan otomatis oleh aplikasi)
-- ============================================================

ALTER TABLE `master_products`
  ADD COLUMN IF NOT EXISTS `price` DECIMAL(15,2) DEFAULT NULL AFTER `current_stock`;

ALTER TABLE `master_curahs`
  ADD COLUMN IF NOT EXISTS `price` DECIMAL(15,2) DEFAULT NULL AFTER `unit`;
