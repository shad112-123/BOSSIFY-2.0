
-- =====================================================
-- BASE DE DATOS: BOSSIFY
-- Motor: MySQL 8.0+ / InnoDB
-- Codificación: utf8mb4
-- =====================================================

CREATE DATABASE IF NOT EXISTS bossify_db
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE bossify_db;

-- =====================================================
-- 1. ROLES
-- =====================================================

CREATE TABLE roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL UNIQUE,
    descripcion VARCHAR(255),
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- =====================================================
-- 2. USUARIOS
-- =====================================================

CREATE TABLE usuarios (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    rol_id INT NOT NULL,
    nombres VARCHAR(100) NOT NULL,
    apellidos VARCHAR(100) NOT NULL,
    correo VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    estado ENUM('activo', 'inactivo', 'bloqueado')
        DEFAULT 'activo',
    ultimo_acceso DATETIME NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_usuarios_roles
        FOREIGN KEY (rol_id) REFERENCES roles(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

-- =====================================================
-- 3. PROYECTOS
-- =====================================================

CREATE TABLE proyectos (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL,
    codigo VARCHAR(50) NOT NULL UNIQUE,
    cliente VARCHAR(150),
    descripcion TEXT,
    fecha_inicio DATE,
    fecha_fin DATE,
    estado ENUM('planificacion', 'activo', 'pausado', 'finalizado')
        DEFAULT 'planificacion',
    creado_por BIGINT NOT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_proyectos_creador
        FOREIGN KEY (creado_por) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

-- =====================================================
-- 4. USUARIOS ASIGNADOS A PROYECTOS
-- =====================================================

CREATE TABLE proyecto_usuarios (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id BIGINT NOT NULL,
    usuario_id BIGINT NOT NULL,
    agregado_por BIGINT NULL,
    fecha_asignacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uk_proyecto_usuario (proyecto_id, usuario_id),

    CONSTRAINT fk_pu_proyecto
        FOREIGN KEY (proyecto_id) REFERENCES proyectos(id)
        ON DELETE CASCADE,

    CONSTRAINT fk_pu_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE CASCADE,

    CONSTRAINT fk_pu_agregado
        FOREIGN KEY (agregado_por) REFERENCES usuarios(id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================
-- 5. REQUERIMIENTOS
-- =====================================================

CREATE TABLE requerimientos (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id BIGINT NOT NULL,
    codigo VARCHAR(30) NOT NULL,
    titulo VARCHAR(200) NOT NULL,
    descripcion TEXT NOT NULL,
    criterios_aceptacion TEXT,
    prioridad ENUM('baja', 'media', 'alta', 'critica')
        DEFAULT 'media',
    estado ENUM(
        'pendiente',
        'en_progreso',
        'en_revision',
        'bloqueado',
        'completado',
        'cerrado'
    ) DEFAULT 'pendiente',
    porcentaje_avance DECIMAL(5,2) DEFAULT 0.00,
    responsable_id BIGINT NULL,
    creado_por BIGINT NOT NULL,
    fecha_inicio DATE NULL,
    fecha_objetivo DATE NULL,
    fecha_completado DATETIME NULL,
    fecha_cierre DATETIME NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uk_requerimiento_codigo (proyecto_id, codigo),
    INDEX idx_req_estado (estado),
    INDEX idx_req_responsable (responsable_id),
    INDEX idx_req_fecha (fecha_objetivo),

    CONSTRAINT fk_req_proyecto
        FOREIGN KEY (proyecto_id) REFERENCES proyectos(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_req_responsable
        FOREIGN KEY (responsable_id) REFERENCES usuarios(id)
        ON DELETE SET NULL,

    CONSTRAINT fk_req_creador
        FOREIGN KEY (creado_por) REFERENCES usuarios(id)
        ON DELETE RESTRICT,

    CONSTRAINT chk_req_avance
        CHECK (porcentaje_avance BETWEEN 0 AND 100)
) ENGINE=InnoDB;

-- =====================================================
-- 6. AVANCES
-- =====================================================

CREATE TABLE avances (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    requerimiento_id BIGINT NOT NULL,
    usuario_id BIGINT NOT NULL,
    descripcion TEXT NOT NULL,
    porcentaje_anterior DECIMAL(5,2) NOT NULL,
    porcentaje_nuevo DECIMAL(5,2) NOT NULL,
    fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_avances_fecha (fecha_registro),

    CONSTRAINT fk_avances_requerimiento
        FOREIGN KEY (requerimiento_id) REFERENCES requerimientos(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_avances_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE RESTRICT,

    CONSTRAINT chk_avance_anterior
        CHECK (porcentaje_anterior BETWEEN 0 AND 100),

    CONSTRAINT chk_avance_nuevo
        CHECK (porcentaje_nuevo BETWEEN 0 AND 100)
) ENGINE=InnoDB;

-- =====================================================
-- 7. EVIDENCIAS
-- =====================================================

CREATE TABLE evidencias (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    requerimiento_id BIGINT NOT NULL,
    avance_id BIGINT NULL,
    usuario_id BIGINT NOT NULL,
    nombre_archivo VARCHAR(255) NOT NULL,
    nombre_almacenado VARCHAR(255) NOT NULL,
    ruta_archivo VARCHAR(500) NOT NULL,
    tipo_archivo ENUM(
        'imagen', 'video', 'documento', 'pdf', 'otro'
    ) DEFAULT 'otro',
    mime_type VARCHAR(100),
    tamano_bytes BIGINT UNSIGNED,
    descripcion TEXT,
    estado_validacion ENUM(
        'pendiente', 'aprobada', 'rechazada'
    ) DEFAULT 'pendiente',
    validado_por BIGINT NULL,
    fecha_validacion DATETIME NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_evidencias_fecha (creado_en),
    INDEX idx_evidencias_tipo (tipo_archivo),

    CONSTRAINT fk_evidencias_requerimiento
        FOREIGN KEY (requerimiento_id) REFERENCES requerimientos(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_evidencias_avance
        FOREIGN KEY (avance_id) REFERENCES avances(id)
        ON DELETE SET NULL,

    CONSTRAINT fk_evidencias_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_evidencias_validador
        FOREIGN KEY (validado_por) REFERENCES usuarios(id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================
-- 8. INCIDENCIAS
-- =====================================================

CREATE TABLE incidencias (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    requerimiento_id BIGINT NOT NULL,
    reportado_por BIGINT NOT NULL,
    asignado_a BIGINT NULL,
    titulo VARCHAR(200) NOT NULL,
    descripcion TEXT NOT NULL,
    severidad ENUM('baja', 'media', 'alta', 'critica')
        DEFAULT 'media',
    estado ENUM('abierta', 'en_proceso', 'resuelta', 'cerrada')
        DEFAULT 'abierta',
    fecha_resolucion DATETIME NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_incidencias_estado (estado),

    CONSTRAINT fk_incidencias_req
        FOREIGN KEY (requerimiento_id) REFERENCES requerimientos(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_incidencias_reporta
        FOREIGN KEY (reportado_por) REFERENCES usuarios(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_incidencias_asignado
        FOREIGN KEY (asignado_a) REFERENCES usuarios(id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================
-- 9. RIESGOS
-- =====================================================

CREATE TABLE riesgos (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    requerimiento_id BIGINT NOT NULL,
    registrado_por BIGINT NULL,
    titulo VARCHAR(200) NOT NULL,
    descripcion TEXT NOT NULL,
    causa TEXT,
    impacto TEXT,
    probabilidad ENUM('baja', 'media', 'alta')
        DEFAULT 'media',
    nivel ENUM('bajo', 'medio', 'alto', 'critico')
        DEFAULT 'medio',
    origen ENUM('manual', 'automatico')
        DEFAULT 'manual',
    regla_detectada VARCHAR(150) NULL,
    estado ENUM('identificado', 'en_tratamiento', 'mitigado', 'cerrado')
        DEFAULT 'identificado',
    medida_mitigacion TEXT,
    fecha_identificacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    fecha_cierre DATETIME NULL,

    INDEX idx_riesgos_nivel (nivel),
    INDEX idx_riesgos_estado (estado),

    CONSTRAINT fk_riesgos_req
        FOREIGN KEY (requerimiento_id) REFERENCES requerimientos(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_riesgos_usuario
        FOREIGN KEY (registrado_por) REFERENCES usuarios(id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================
-- 10. HISTORIAL DE CAMBIOS (TRAZABILIDAD)
-- =====================================================

CREATE TABLE historial_cambios (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id BIGINT NOT NULL,
    requerimiento_id BIGINT NULL,
    usuario_id BIGINT NULL,
    accion VARCHAR(100) NOT NULL,
    campo_modificado VARCHAR(100) NULL,
    valor_anterior TEXT NULL,
    valor_nuevo TEXT NULL,
    descripcion TEXT,
    origen ENUM('usuario', 'sistema', 'ia')
        DEFAULT 'usuario',
    fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_historial_fecha (fecha_registro),
    INDEX idx_historial_accion (accion),

    CONSTRAINT fk_historial_proyecto
        FOREIGN KEY (proyecto_id) REFERENCES proyectos(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_historial_req
        FOREIGN KEY (requerimiento_id) REFERENCES requerimientos(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_historial_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================
-- 11. DESPLIEGUES
-- =====================================================

CREATE TABLE despliegues (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id BIGINT NOT NULL,
    codigo_version VARCHAR(80) NOT NULL,
    descripcion TEXT,
    responsable_id BIGINT NOT NULL,
    fecha_despliegue DATETIME NOT NULL,
    estado ENUM('planificado', 'exitoso', 'fallido', 'revertido')
        DEFAULT 'planificado',
    observaciones TEXT,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uk_despliegue_version (proyecto_id, codigo_version),
    INDEX idx_despliegue_fecha (fecha_despliegue),

    CONSTRAINT fk_despliegue_proyecto
        FOREIGN KEY (proyecto_id) REFERENCES proyectos(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_despliegue_responsable
        FOREIGN KEY (responsable_id) REFERENCES usuarios(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB;

-- =====================================================
-- 12. REQUERIMIENTOS INCLUIDOS EN CADA DESPLIEGUE
-- SNAPSHOT HISTORICO PARA COMPARACIONES
-- =====================================================

CREATE TABLE despliegue_requerimientos (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    despliegue_id BIGINT NOT NULL,
    requerimiento_id BIGINT NOT NULL,
    porcentaje_capturado DECIMAL(5,2) NOT NULL,
    estado_capturado VARCHAR(30) NOT NULL,
    observacion TEXT,
    fecha_captura TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uk_despliegue_req (despliegue_id, requerimiento_id),

    CONSTRAINT fk_dr_despliegue
        FOREIGN KEY (despliegue_id) REFERENCES despliegues(id)
        ON DELETE CASCADE,

    CONSTRAINT fk_dr_requerimiento
        FOREIGN KEY (requerimiento_id) REFERENCES requerimientos(id)
        ON DELETE RESTRICT,

    CONSTRAINT chk_dr_porcentaje
        CHECK (porcentaje_capturado BETWEEN 0 AND 100)
) ENGINE=InnoDB;

-- =====================================================
-- 13. REPORTES
-- =====================================================

CREATE TABLE reportes (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id BIGINT NOT NULL,
    usuario_id BIGINT NOT NULL,
    tipo_reporte VARCHAR(100) NOT NULL,
    titulo VARCHAR(200) NOT NULL,
    filtros JSON NULL,
    resumen_ia TEXT NULL,
    nombre_archivo VARCHAR(255),
    ruta_archivo VARCHAR(500),
    formato ENUM('pdf', 'excel') NOT NULL,
    estado ENUM('generando', 'generado', 'error')
        DEFAULT 'generando',
    fecha_generacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_reportes_proyecto
        FOREIGN KEY (proyecto_id) REFERENCES proyectos(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_reportes_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB;

-- =====================================================
-- 14. NOTIFICACIONES
-- =====================================================

CREATE TABLE notificaciones (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id BIGINT NOT NULL,
    usuario_id BIGINT NOT NULL,
    requerimiento_id BIGINT NULL,
    titulo VARCHAR(200) NOT NULL,
    mensaje TEXT NOT NULL,
    tipo VARCHAR(60) NOT NULL,
    canal ENUM('interna', 'correo')
        DEFAULT 'interna',
    leida BOOLEAN DEFAULT FALSE,
    fecha_lectura DATETIME NULL,
    enviado BOOLEAN DEFAULT FALSE,
    fecha_envio DATETIME NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_notificaciones_usuario (usuario_id, leida),
    INDEX idx_notificaciones_fecha (creado_en),

    CONSTRAINT fk_notif_proyecto
        FOREIGN KEY (proyecto_id) REFERENCES proyectos(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_notif_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE CASCADE,

    CONSTRAINT fk_notif_req
        FOREIGN KEY (requerimiento_id) REFERENCES requerimientos(id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================
-- 15. CONVERSACIONES DEL COPILOT
-- =====================================================

CREATE TABLE conversaciones_ia (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id BIGINT NOT NULL,
    usuario_id BIGINT NOT NULL,
    titulo VARCHAR(200),
    estado ENUM('activa', 'cerrada')
        DEFAULT 'activa',
    creada_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    actualizada_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_conversacion_proyecto
        FOREIGN KEY (proyecto_id) REFERENCES proyectos(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_conversacion_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB;

-- =====================================================
-- 16. MENSAJES DEL COPILOT
-- =====================================================

CREATE TABLE mensajes_ia (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    conversacion_id BIGINT NOT NULL,
    rol ENUM('usuario', 'asistente', 'sistema', 'herramienta')
        NOT NULL,
    contenido LONGTEXT NOT NULL,
    referencias JSON NULL,
    fecha_envio TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_mensajes_fecha (fecha_envio),

    CONSTRAINT fk_mensajes_conversacion
        FOREIGN KEY (conversacion_id) REFERENCES conversaciones_ia(id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================
-- 17. ACCIONES EJECUTADAS POR LA IA
-- =====================================================

CREATE TABLE acciones_ia (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    mensaje_id BIGINT NOT NULL,
    herramienta VARCHAR(100) NOT NULL,
    parametros JSON NULL,
    resultado JSON NULL,
    estado ENUM(
        'solicitada',
        'pendiente_autorizacion',
        'autorizada',
        'ejecutada',
        'rechazada',
        'error'
    ) DEFAULT 'solicitada',
    requiere_autorizacion BOOLEAN DEFAULT FALSE,
    autorizado_por BIGINT NULL,
    fecha_autorizacion DATETIME NULL,
    ejecutada_en DATETIME NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_accion_mensaje
        FOREIGN KEY (mensaje_id) REFERENCES mensajes_ia(id)
        ON DELETE CASCADE,

    CONSTRAINT fk_accion_autorizador
        FOREIGN KEY (autorizado_por) REFERENCES usuarios(id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================
-- 18. ROLES INICIALES
-- =====================================================

INSERT INTO roles (nombre, descripcion) VALUES
('administrador', 'Administra usuarios, roles y configuración.'),
('ibr', 'Registra, prioriza y valida requerimientos del cliente.'),
('tecnico', 'Gestiona avances, evidencias, incidencias y despliegues.'),
('gerencia', 'Supervisa indicadores, riesgos y reportes.');

-- =====================================================
-- FIN DE LA BASE DE DATOS BOSSIFY
-- =====================================================
