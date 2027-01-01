-- ============================================================
-- KAIZEN SYSTEM - Migrasi 2027-01-02
-- Modul Warehouse: Planning Pengambilan Material
-- Tambah nama supplier + daftar banyak material (items JSON) per planning
-- ============================================================

ALTER TABLE `wh_material_plans`
  ADD COLUMN IF NOT EXISTS `supplier_name` varchar(255) DEFAULT NULL AFTER `id`,
  ADD COLUMN IF NOT EXISTS `items` longtext DEFAULT NULL AFTER `qty_unit`;
