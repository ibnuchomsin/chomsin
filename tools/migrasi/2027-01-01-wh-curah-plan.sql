-- ============================================================
-- KAIZEN SYSTEM - Migrasi 2027-01-01
-- Modul Warehouse: Planning Pengambilan Curah
-- Tabel: wh_curah_plans
-- ============================================================

CREATE TABLE IF NOT EXISTS `wh_curah_plans` (
  `id` varchar(64) NOT NULL,
  `curah_id` varchar(64) DEFAULT NULL,
  `curah_name` varchar(255) DEFAULT NULL,
  `vehicle_number` varchar(32) DEFAULT NULL,
  `driver_name` varchar(120) DEFAULT NULL,
  `pickup_date` date DEFAULT NULL,
  `qty` decimal(15,3) DEFAULT NULL,
  `qty_unit` varchar(16) DEFAULT 'L',
  `pic` varchar(120) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_wcp_date` (`pickup_date`),
  KEY `idx_wcp_curah` (`curah_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
