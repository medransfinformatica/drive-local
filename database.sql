-- =============================================================================
-- Drive Local Escolar - Script de Base de Datos
-- Compatible con MySQL / MariaDB (phpMyAdmin, HeidiSQL)
--
-- NOTA: si ya tienes la base de datos creada con una versión anterior,
-- ejecuta las migraciones idempotentes:
--   - `migrations/add_entregas_meta.sql` (añade tipo_mime/tamano a `entregas`
--     y alinea `materiales`).
--   - `migrations/add_asistencias.sql` (crea la tabla `asistencias`).
-- =============================================================================

CREATE DATABASE IF NOT EXISTS `driver_local` 
  DEFAULT CHARACTER SET utf8mb4 
  COLLATE utf8mb4_unicode_ci;

USE `driver_local`;

-- --------------------------------------------------------
-- Tabla: usuarios
-- --------------------------------------------------------
CREATE TABLE `usuarios` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password` varchar(255) NOT NULL,
  `rol` enum('profesor','estudiante') NOT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Tabla: clases
-- --------------------------------------------------------
CREATE TABLE `clases` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `profesor_id` int(11) UNSIGNED NOT NULL,
  `nombre_clase` varchar(150) NOT NULL,
  `materia` varchar(150) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `codigo_acceso` varchar(6) NOT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_codigo_acceso` (`codigo_acceso`),
  KEY `idx_profesor_id` (`profesor_id`),
  CONSTRAINT `fk_clases_profesor` FOREIGN KEY (`profesor_id`) 
    REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Tabla: inscripciones
-- --------------------------------------------------------
CREATE TABLE `inscripciones` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `clase_id` int(11) UNSIGNED NOT NULL,
  `estudiante_id` int(11) UNSIGNED NOT NULL,
  `unido_en` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_clase_estudiante` (`clase_id`,`estudiante_id`),
  KEY `idx_clase_id` (`clase_id`),
  KEY `idx_estudiante_id` (`estudiante_id`),
  CONSTRAINT `fk_inscripciones_clase` FOREIGN KEY (`clase_id`) 
    REFERENCES `clases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_inscripciones_estudiante` FOREIGN KEY (`estudiante_id`) 
    REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Tabla: materiales
-- --------------------------------------------------------
CREATE TABLE `materiales` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `clase_id` int(11) UNSIGNED NOT NULL,
  `titulo` varchar(200) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `nombre_original` varchar(255) NOT NULL,
  `ruta_archivo` varchar(500) NOT NULL,
  `tipo_mime` VARCHAR(150) NULL DEFAULT NULL,
  `tamano` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `subido_en` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_clase_id` (`clase_id`),
  CONSTRAINT `fk_materiales_clase` FOREIGN KEY (`clase_id`) 
    REFERENCES `clases` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Tabla: entregas
-- --------------------------------------------------------
CREATE TABLE `entregas` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `clase_id` int(11) UNSIGNED NOT NULL,
  `estudiante_id` int(11) UNSIGNED NOT NULL,
  `titulo` varchar(200) NOT NULL,
  `comentario` text DEFAULT NULL,
  `nombre_original` varchar(255) NOT NULL,
  `ruta_archivo` varchar(500) NOT NULL,
  `tipo_mime` VARCHAR(150) NULL DEFAULT NULL,
  `tamano` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `calificacion` varchar(20) DEFAULT NULL,
  `devolucion` text DEFAULT NULL,
  `entregado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_clase_id` (`clase_id`),
  KEY `idx_estudiante_id` (`estudiante_id`),
  CONSTRAINT `fk_entregas_clase` FOREIGN KEY (`clase_id`) 
    REFERENCES `clases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_entregas_estudiante` FOREIGN KEY (`estudiante_id`) 
    REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Tabla: asistencias (módulo de Asistencia)
-- --------------------------------------------------------
CREATE TABLE `asistencias` (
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

-- --------------------------------------------------------
-- Datos de ejemplo opcionales (descomentar si se desea)
-- --------------------------------------------------------
-- INSERT INTO `usuarios` (`nombre`, `email`, `password`, `rol`) VALUES
--   ('Profesor Demo', 'profesor@demo.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'profesor'),
--   ('Estudiante Demo', 'estudiante@demo.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'estudiante');
-- (Ambas contraseñas son: password)
