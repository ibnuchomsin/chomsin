-- ============================================================
-- KAIZEN SYSTEM - Migrasi 2026-12-21
-- Modul Warehouse: Loading Order
-- Tambah kolom No Delivery Note setelah Tanggal Delivery Note
-- ============================================================

ALTER TABLE `wh_loading_orders`
  ADD COLUMN IF NOT EXISTS `delivery_note` varchar(64) DEFAULT NULL AFTER `date`;
