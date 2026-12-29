-- =============================================================================
-- Migración idempotente: metadatos de archivos (tipo_mime / tamano)
-- Proyecto: Drive Local Escolar (Laragon · MySQL 8.x / MariaDB 10.x+)
--
-- Corrige el error:
--   SQLSTATE[42S22]: Column not found: 1054 Unknown column 'tipo_mime' in 'field list'
--
-- Resultado esperado:
--   entregas.tipo_mime    VARCHAR(150) NULL                    (después de ruta_archivo)
--   entregas.tamano       BIGINT UNSIGNED NOT NULL DEFAULT 0   (después de tipo_mime)
--   materiales.tipo_mime  VARCHAR(150) NULL
--   materiales.tamano     BIGINT UNSIGNED NOT NULL DEFAULT 0
--
-- Es seguro ejecutarla varias veces: cada bloque consulta information_schema y
-- solo ejecuta el ALTER TABLE cuando la columna no existe o su definición aún
-- no coincide con la esperada. Funciona en phpMyAdmin (pestaña SQL o Importar),
-- HeidiSQL (pestaña Consulta + F9, o Archivo → Ejecutar archivo SQL...) y en la
-- consola mysql.exe de Laragon.
--
-- Uso por consola:
--   C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe -u root driver_local < migrations\add_entregas_meta.sql
-- =============================================================================

-- Ajusta el nombre si tu base de datos se llama distinto a `driver_local`.
USE `driver_local`;

-- -----------------------------------------------------------------------------
-- 1) entregas.tipo_mime
--    Equivalente directo (solo si la columna no existe):
--      ALTER TABLE `entregas` ADD COLUMN `tipo_mime` VARCHAR(150) NULL AFTER `ruta_archivo`;
-- -----------------------------------------------------------------------------
SET @sql := (
  SELECT IF(
    COUNT(*) = 0,
    'ALTER TABLE `entregas` ADD COLUMN `tipo_mime` VARCHAR(150) NULL AFTER `ruta_archivo`',
    'DO 0'
  )
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'entregas'
    AND COLUMN_NAME = 'tipo_mime'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Si ya existía con la definición antigua (p. ej. varchar(100) NOT NULL), alinearla:
SET @sql := (
  SELECT IF(
    COUNT(*) > 0
    AND SUM(DATA_TYPE = 'varchar' AND CHARACTER_MAXIMUM_LENGTH = 150 AND IS_NULLABLE = 'YES') = 0,
    'ALTER TABLE `entregas` MODIFY COLUMN `tipo_mime` VARCHAR(150) NULL',
    'DO 0'
  )
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'entregas'
    AND COLUMN_NAME = 'tipo_mime'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- -----------------------------------------------------------------------------
-- 2) entregas.tamano
--    Equivalente directo (solo si la columna no existe):
--      ALTER TABLE `entregas` ADD COLUMN `tamano` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `tipo_mime`;
-- -----------------------------------------------------------------------------
SET @sql := (
  SELECT IF(
    COUNT(*) = 0,
    'ALTER TABLE `entregas` ADD COLUMN `tamano` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `tipo_mime`',
    'DO 0'
  )
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'entregas'
    AND COLUMN_NAME = 'tamano'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Si ya existía con otra definición (tipo más estrecho o sin DEFAULT 0), alinearla:
SET @sql := (
  SELECT IF(
    COUNT(*) > 0
    AND SUM(
      DATA_TYPE = 'bigint'
      AND COLUMN_TYPE LIKE '%unsigned%'
      AND IS_NULLABLE = 'NO'
      AND COALESCE(COLUMN_DEFAULT, '') = '0'
    ) = 0,
    'ALTER TABLE `entregas` MODIFY COLUMN `tamano` BIGINT UNSIGNED NOT NULL DEFAULT 0',
    'DO 0'
  )
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'entregas'
    AND COLUMN_NAME = 'tamano'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- -----------------------------------------------------------------------------
-- 3) materiales.tipo_mime
--    La tabla ya suele tener la columna, pero como varchar(100) NOT NULL;
--    se amplía a VARCHAR(150) NULL sin perder datos existentes.
-- -----------------------------------------------------------------------------
SET @sql := (
  SELECT IF(
    COUNT(*) = 0,
    'ALTER TABLE `materiales` ADD COLUMN `tipo_mime` VARCHAR(150) NULL AFTER `ruta_archivo`',
    'DO 0'
  )
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'materiales'
    AND COLUMN_NAME = 'tipo_mime'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (
  SELECT IF(
    COUNT(*) > 0
    AND SUM(DATA_TYPE = 'varchar' AND CHARACTER_MAXIMUM_LENGTH = 150 AND IS_NULLABLE = 'YES') = 0,
    'ALTER TABLE `materiales` MODIFY COLUMN `tipo_mime` VARCHAR(150) NULL',
    'DO 0'
  )
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'materiales'
    AND COLUMN_NAME = 'tipo_mime'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- -----------------------------------------------------------------------------
-- 4) materiales.tamano
--    La tabla ya suele tener la columna como int unsigned NOT NULL;
--    se amplía a BIGINT UNSIGNED NOT NULL DEFAULT 0 sin perder datos existentes.
-- -----------------------------------------------------------------------------
SET @sql := (
  SELECT IF(
    COUNT(*) = 0,
    'ALTER TABLE `materiales` ADD COLUMN `tamano` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `tipo_mime`',
    'DO 0'
  )
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'materiales'
    AND COLUMN_NAME = 'tamano'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (
  SELECT IF(
    COUNT(*) > 0
    AND SUM(
      DATA_TYPE = 'bigint'
      AND COLUMN_TYPE LIKE '%unsigned%'
      AND IS_NULLABLE = 'NO'
      AND COALESCE(COLUMN_DEFAULT, '') = '0'
    ) = 0,
    'ALTER TABLE `materiales` MODIFY COLUMN `tamano` BIGINT UNSIGNED NOT NULL DEFAULT 0',
    'DO 0'
  )
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'materiales'
    AND COLUMN_NAME = 'tamano'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- -----------------------------------------------------------------------------
-- Comprobación manual (opcional):
--   SHOW COLUMNS FROM `entregas`   WHERE `Field` IN ('tipo_mime', 'tamano');
--   SHOW COLUMNS FROM `materiales` WHERE `Field` IN ('tipo_mime', 'tamano');
-- Debe mostrar:
--   entregas.tipo_mime   varchar(150)      YES  NULL
--   entregas.tamano      bigint unsigned   NO   0
--   materiales.tipo_mime varchar(150)      YES  NULL
--   materiales.tamano    bigint unsigned   NO   0
-- -----------------------------------------------------------------------------
