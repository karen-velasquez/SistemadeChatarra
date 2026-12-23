-- Cierre de pagos de contratos y compensación de saldos entre contratos del mismo proveedor.
-- Se puede ejecutar más de una vez sin romper nada.

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'contratos' AND COLUMN_NAME = 'pagos_cerrados') = 0,
  'ALTER TABLE `contratos` ADD COLUMN `pagos_cerrados` tinyint(1) NOT NULL DEFAULT 0 AFTER `envios_cerrados_at`, ADD COLUMN `pagos_cerrados_at` timestamp NULL DEFAULT NULL AFTER `pagos_cerrados`',
  'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS `compensaciones_contrato` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contrato_origen_id` bigint unsigned NOT NULL,
  `contrato_destino_id` bigint unsigned NOT NULL,
  `monto` decimal(15,2) NOT NULL,
  `fecha` date NOT NULL,
  `observaciones` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `compensaciones_contrato_uuid_unique` (`uuid`),
  KEY `compensaciones_contrato_contrato_origen_id_foreign` (`contrato_origen_id`),
  KEY `compensaciones_contrato_contrato_destino_id_foreign` (`contrato_destino_id`),
  CONSTRAINT `compensaciones_contrato_contrato_destino_id_foreign` FOREIGN KEY (`contrato_destino_id`) REFERENCES `contratos` (`id`),
  CONSTRAINT `compensaciones_contrato_contrato_origen_id_foreign` FOREIGN KEY (`contrato_origen_id`) REFERENCES `contratos` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `permissions` (`name`, `guard_name`, `grupo`, `descripcion`, `created_at`, `updated_at`) VALUES
  ('pagos_proveedores.cerrar', 'web', 'PAGOS_PROVEEDORES', 'Cerrar pagos y compensar saldos de contratos', NOW(), NOW());

INSERT IGNORE INTO `role_has_permissions` (`permission_id`, `role_id`)
SELECT p.id, r.id FROM `permissions` p JOIN `roles` r ON r.name = 'superadmin' AND r.guard_name = 'web'
WHERE p.name = 'pagos_proveedores.cerrar';

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_23_110846_add_cierre_pagos_y_compensaciones_a_contratos', (SELECT MAX(batch) FROM migrations)
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM migrations x WHERE x.migration = '2026_12_23_110846_add_cierre_pagos_y_compensaciones_a_contratos');
