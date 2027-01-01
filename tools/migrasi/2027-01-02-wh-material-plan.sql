-- ============================================================
-- KAIZEN SYSTEM - Migrasi 2027-01-02
-- Modul Warehouse: Planning Pengambilan Material
-- Tabel: wh_material_plans
-- ============================================================

CREATE TABLE IF NOT EXISTS `wh_material_plans` (
  `id` varchar(64) NOT NULL,
  `material_id` varchar(64) DEFAULT NULL,
  `material_name` varchar(255) DEFAULT NULL,
  `vehicle_number` varchar(32) DEFAULT NULL,
  `driver_name` varchar(120) DEFAULT NULL,
  `pickup_date` date DEFAULT NULL,
  `qty` decimal(15,3) DEFAULT NULL,
  `qty_unit` varchar(16) DEFAULT 'L',
  `pic` varchar(120) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_wmp_date` (`pickup_date`),
  KEY `idx_wmp_material` (`material_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
