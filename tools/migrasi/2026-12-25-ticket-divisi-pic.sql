-- ============================================================
-- KAIZEN SYSTEM - Migrasi 2026-12-25
-- Helpdesk & Tiket IT: kolom Divisi PIC pada tabel tickets
-- (dropdown 9 pilihan: Produksi, Quality, Warehouse, Delivery,
--  Procurement, System, HR LGA, Maintenance, Marketing)
-- ============================================================

ALTER TABLE `tickets`
  ADD COLUMN IF NOT EXISTS `divisi_pic` VARCHAR(40) DEFAULT NULL AFTER `creator_name`;
