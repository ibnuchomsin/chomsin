-- ============================================================
-- KAIZEN SYSTEM - Migrasi 2026-12-19
-- Modul Warehouse: Loading Order (OCR kamera/PDF di browser)
-- Tabel: wh_loading_orders
-- ============================================================

CREATE TABLE IF NOT EXISTS `wh_loading_orders` (
  `id` varchar(64) NOT NULL,
  `date` date DEFAULT NULL,
  `delivery_note` varchar(64) DEFAULT NULL,
  `order_no` varchar(64) DEFAULT NULL,
  `driver_name` varchar(120) DEFAULT NULL,
  `vehicle_number` varchar(32) DEFAULT NULL,
  `filling_point` varchar(120) DEFAULT NULL,
  `seal_number` varchar(120) DEFAULT NULL,
  `seal_bottom` varchar(64) DEFAULT NULL,
  `curah_id` varchar(64) DEFAULT NULL,
  `curah_name` varchar(255) DEFAULT NULL,
  `batch_no` varchar(64) DEFAULT NULL,
  `qty` decimal(15,3) DEFAULT NULL,
  `qty_unit` varchar(16) DEFAULT 'L',
  `attachment_path` varchar(255) DEFAULT NULL,
  `ocr_text` mediumtext DEFAULT NULL,
  `pic` varchar(120) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_wlo_date` (`date`),
  KEY `idx_wlo_order` (`order_no`),
  KEY `idx_wlo_curah` (`curah_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
