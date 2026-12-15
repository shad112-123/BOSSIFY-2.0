-- =====================================================
-- MIGRACIÓN 001: códigos de recuperación de contraseña
-- Usada por modules/auth/procesar_recuperacion.php, procesar_codigo.php y procesar_nueva_password.php
-- Importar DESPUÉS de bossyfi_db.sql (y del seed, si se usa). Se puede ejecutar más de una vez.
-- =====================================================

USE bossify_db;

CREATE TABLE IF NOT EXISTS recuperaciones_password (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT NOT NULL,
    codigo_hash VARCHAR(255) NOT NULL,          -- password_hash() del código de 6 dígitos (nunca en texto plano)
    expira_en DATETIME NOT NULL,                -- 10 minutos después de generarse
    intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,
    usado TINYINT(1) NOT NULL DEFAULT 0,        -- 1 = código verificado, falta fijar la contraseña nueva
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_recuperacion_usuario (usuario_id),

    CONSTRAINT fk_recuperacion_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE CASCADE
) ENGINE=InnoDB;
