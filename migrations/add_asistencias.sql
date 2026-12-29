-- =============================================================================
-- Migración: módulo de Asistencia (tabla `asistencias`)
-- Proyecto: Drive Local Escolar (Laragon · MySQL 8.x / MariaDB 10.x+)
--
-- Crea la tabla `asistencias` con:
--   - Clave única (clase_id, estudiante_id, fecha) para el upsert por día.
--   - Claves foráneas con ON DELETE CASCADE hacia `clases(id)` y `usuarios(id)`.
--
-- Es idempotente: CREATE TABLE IF NOT EXISTS permite ejecutarla varias veces
-- sin alterar las tablas existentes ni perder datos.
--
-- Uso por consola:
--   C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe -u root driver_local < migrations\add_asistencias.sql
-- =============================================================================

-- Ajusta el nombre si tu base de datos se llama distinto a `driver_local`.
USE `driver_local`;

CREATE TABLE IF NOT EXISTS `asistencias` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `clase_id` int(11) UNSIGNED NOT NULL,
  `estudiante_id` int(11) UNSIGNED NOT NULL,
  `fecha` date NOT NULL,
  `estado` enum('presente','ausente','tarde','justificada') NOT NULL,
  `observacion` varchar(255) DEFAULT NULL,
  `registrado_por` int(11) UNSIGNED NOT NULL,
  `actualizado_en` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_clase_estudiante_fecha` (`clase_id`,`estudiante_id`,`fecha`),
  KEY `idx_asistencias_estudiante` (`estudiante_id`),
  KEY `idx_asistencias_fecha` (`fecha`),
  KEY `idx_asistencias_registrado_por` (`registrado_por`),
  CONSTRAINT `fk_asistencias_clase` FOREIGN KEY (`clase_id`)
    REFERENCES `clases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_asistencias_estudiante` FOREIGN KEY (`estudiante_id`)
    REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_asistencias_registrado_por` FOREIGN KEY (`registrado_por`)
    REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Comprobación manual (opcional):
--   SHOW CREATE TABLE `asistencias`;
--   SHOW COLUMNS FROM `asistencias`;
-- Debe mostrar las columnas id, clase_id, estudiante_id, fecha, estado,
-- observacion, registrado_por y actualizado_en, la clave única
-- uq_clase_estudiante_fecha y las claves foráneas con ON DELETE CASCADE.
