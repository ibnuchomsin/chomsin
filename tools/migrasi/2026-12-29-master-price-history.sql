-- ============================================================
-- KAIZEN SYSTEM - Migrasi 2026-12-29
-- Riwayat perubahan harga Master Produk, Master Material, Master Curah.
-- Satu tabel untuk ketiga jenis master:
--   master_type = 'product' | 'material' | 'curah'
--   record_id   = id record pada master_products / JSON material / master_curahs
--   old_price / new_price = salinan harga sebelum & sesudah perubahan
--                           (NULL = harga belum diisi / dikosongkan)
-- Riwayat hanya ditambahkan oleh server saat harga benar-benar berubah
-- melalui Edit (saveRecord / saveMaterial) atau Impor Material.
-- ============================================================

CREATE TABLE IF NOT EXISTS `master_price_history` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `master_type` VARCHAR(16) NOT NULL,
  `record_id` VARCHAR(64) NOT NULL,
  `record_code` VARCHAR(64) DEFAULT NULL,
  `record_name` VARCHAR(255) DEFAULT NULL,
  `old_price` DECIMAL(15,2) DEFAULT NULL,
  `new_price` DECIMAL(15,2) DEFAULT NULL,
  `change_source` VARCHAR(16) NOT NULL DEFAULT 'edit',
  `changed_by` VARCHAR(100) DEFAULT NULL,
  `changed_by_name` VARCHAR(150) DEFAULT NULL,
  `changed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mph_record` (`master_type`, `record_id`, `changed_at`),
  KEY `idx_mph_changed` (`changed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
