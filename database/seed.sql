-- =====================================================
-- BOSSIFY - DATOS DE DEMO
-- Importar DESPUÉS de bossyfi_db.sql, sobre la base recién creada.
-- Las fechas son relativas al día de importación (CURDATE()/NOW()),
-- así siempre hay requerimientos vencidos y sin avances recientes.
--
-- Contraseña de todos los usuarios: Bossify2026*
-- =====================================================

USE bossify_db;
SET NAMES utf8mb4;
SET time_zone = '-05:00';

START TRANSACTION;

-- -----------------------------------------------------
-- USUARIOS (roles: 1 administrador, 2 ibr, 3 tecnico, 4 gerencia)
-- -----------------------------------------------------
SET @pwd = '$2y$10$Jkn2eyg1dXwPZI8EQ4YbbuLHBt1axbboPM6B21OF0EB44yDrV.CZ2';

INSERT INTO usuarios (id, rol_id, nombres, apellidos, correo, password, estado) VALUES
(1, 1, 'Ana',      'Torres',   'admin@bossify.demo',           @pwd, 'activo'),
(2, 2, 'Carla',    'Mendoza',  'carla.mendoza@ibr.demo',       @pwd, 'activo'),
(3, 2, 'Jorge',    'Salinas',  'jorge.salinas@ibr.demo',       @pwd, 'activo'),
(4, 3, 'Luis',     'Ramírez',  'luis.ramirez@waytech.demo',    @pwd, 'activo'),
(5, 3, 'María',    'Quispe',   'maria.quispe@waytech.demo',    @pwd, 'activo'),
(6, 3, 'Diego',    'Huamán',   'diego.huaman@waytech.demo',    @pwd, 'activo'),
(7, 4, 'Patricia', 'Vargas',   'patricia.vargas@waytech.demo', @pwd, 'activo');

-- -----------------------------------------------------
-- PROYECTO BOSS
-- -----------------------------------------------------
INSERT INTO proyectos (id, nombre, codigo, cliente, descripcion, fecha_inicio, fecha_fin, estado, creado_por) VALUES
(1, 'BOSS - Business Operations Support System', 'BOSS', 'IBR',
 'Plataforma de gestión de órdenes de servicio, facturación e inventario para IBR, desarrollada por Waytech Perú.',
 CURDATE() - INTERVAL 50 DAY, CURDATE() + INTERVAL 60 DAY, 'activo', 1);

INSERT INTO proyecto_usuarios (proyecto_id, usuario_id, agregado_por) VALUES
(1, 1, 1), (1, 2, 1), (1, 3, 1), (1, 4, 1), (1, 5, 1), (1, 6, 1), (1, 7, 1);

-- -----------------------------------------------------
-- REQUERIMIENTOS (15)
-- -----------------------------------------------------
INSERT INTO requerimientos
(id, proyecto_id, codigo, titulo, descripcion, criterios_aceptacion, prioridad, estado, porcentaje_avance,
 responsable_id, creado_por, fecha_inicio, fecha_objetivo, fecha_completado, fecha_cierre, creado_en)
VALUES
(1, 1, 'REQ-001', 'Inicio de sesión con Active Directory de IBR',
 'Los usuarios de IBR deben ingresar a BOSS con sus credenciales corporativas de Active Directory (SSO).',
 'Login con cuenta AD; bloqueo tras 5 intentos fallidos; cierre de sesión por inactividad de 30 min.',
 'alta', 'cerrado', 100.00, 4, 2, CURDATE() - INTERVAL 45 DAY, CURDATE() - INTERVAL 30 DAY,
 NOW() - INTERVAL 31 DAY, NOW() - INTERVAL 28 DAY, NOW() - INTERVAL 46 DAY),

(2, 1, 'REQ-002', 'Registro de órdenes de servicio',
 'Formulario para registrar órdenes de servicio con cliente, tipo de servicio, dirección y técnico asignado.',
 'Validación de campos obligatorios; número de orden correlativo; la orden aparece en la bandeja del técnico.',
 'critica', 'cerrado', 100.00, 5, 2, CURDATE() - INTERVAL 44 DAY, CURDATE() - INTERVAL 25 DAY,
 NOW() - INTERVAL 26 DAY, NOW() - INTERVAL 22 DAY, NOW() - INTERVAL 45 DAY),

(3, 1, 'REQ-003', 'Panel de seguimiento de órdenes',
 'Vista con el estado de cada orden de servicio (registrada, asignada, en ruta, atendida, cerrada) y filtros.',
 'Filtro por estado, técnico y fecha; actualización sin recargar la página.',
 'alta', 'completado', 100.00, 6, 3, CURDATE() - INTERVAL 35 DAY, CURDATE() - INTERVAL 12 DAY,
 NOW() - INTERVAL 10 DAY, NULL, NOW() - INTERVAL 36 DAY),

(4, 1, 'REQ-004', 'Integración con facturación electrónica SUNAT',
 'Emitir boletas y facturas electrónicas a través del OSE contratado por IBR y guardar el CDR de respuesta.',
 'Comprobante aceptado por SUNAT en ambiente beta; almacenamiento de XML y CDR; reintento automático.',
 'critica', 'en_progreso', 65.00, 4, 2, CURDATE() - INTERVAL 30 DAY, CURDATE() - INTERVAL 3 DAY,
 NULL, NULL, NOW() - INTERVAL 32 DAY),

(5, 1, 'REQ-005', 'Notificaciones por correo de cambio de estado',
 'Enviar un correo al cliente final cuando su orden cambia de estado.',
 'Plantilla con logo de IBR; envío en menos de 1 minuto; registro de envíos.',
 'media', 'en_revision', 90.00, 5, 3, CURDATE() - INTERVAL 25 DAY, CURDATE() + INTERVAL 2 DAY,
 NULL, NULL, NOW() - INTERVAL 27 DAY),

(6, 1, 'REQ-006', 'Reporte mensual de productividad por técnico',
 'Reporte con órdenes atendidas, tiempo promedio de atención y reaperturas por técnico.',
 'Filtro por mes; exportación a Excel; totales por técnico.',
 'media', 'en_progreso', 40.00, 6, 3, CURDATE() - INTERVAL 20 DAY, CURDATE() + INTERVAL 10 DAY,
 NULL, NULL, NOW() - INTERVAL 26 DAY),

(7, 1, 'REQ-007', 'Carga masiva de clientes desde Excel',
 'Importar la cartera de clientes de IBR desde la plantilla Excel que usa el área comercial.',
 'Validación fila por fila; reporte de errores descargable; sin duplicados por RUC/DNI.',
 'alta', 'bloqueado', 30.00, 4, 2, CURDATE() - INTERVAL 22 DAY, CURDATE() - INTERVAL 2 DAY,
 NULL, NULL, NOW() - INTERVAL 25 DAY),

(8, 1, 'REQ-008', 'Módulo de inventario de repuestos',
 'Control de stock de repuestos por almacén, con entradas, salidas y alertas de stock mínimo.',
 'Kardex por repuesto; alerta cuando el stock baja del mínimo; salida vinculada a una orden de servicio.',
 'alta', 'en_progreso', 55.00, 5, 2, CURDATE() - INTERVAL 18 DAY, CURDATE() + INTERVAL 7 DAY,
 NULL, NULL, NOW() - INTERVAL 24 DAY),

(9, 1, 'REQ-009', 'App móvil para técnicos de campo',
 'Aplicación móvil para que el técnico vea sus órdenes, registre la atención y tome fotos de evidencia.',
 'Funciona sin conexión y sincroniza al recuperar señal; fotos con fecha y geolocalización.',
 'critica', 'en_progreso', 20.00, 6, 2, CURDATE() - INTERVAL 10 DAY, CURDATE() + INTERVAL 25 DAY,
 NULL, NULL, NOW() - INTERVAL 12 DAY),

(10, 1, 'REQ-010', 'Auditoría de accesos y bitácora',
 'Registrar inicios de sesión y acciones sensibles de los usuarios para auditoría interna de IBR.',
 'Bitácora consultable por usuario y fecha; no editable; retención de 1 año.',
 'media', 'pendiente', 0.00, 4, 3, NULL, CURDATE() + INTERVAL 20 DAY,
 NULL, NULL, NOW() - INTERVAL 8 DAY),

(11, 1, 'REQ-011', 'Dashboard gerencial de KPIs',
 'Tablero para gerencia con órdenes del mes, facturación, cumplimiento de SLA y productividad.',
 'Indicadores actualizados al día; gráficos por semana; acceso solo para gerencia.',
 'alta', 'en_progreso', 75.00, 5, 3, CURDATE() - INTERVAL 15 DAY, CURDATE() + INTERVAL 4 DAY,
 NULL, NULL, NOW() - INTERVAL 16 DAY),

(12, 1, 'REQ-012', 'Exportación de reportes a PDF',
 'Permitir descargar en PDF los reportes de órdenes y productividad.',
 'PDF con encabezado de IBR, fecha de generación y numeración de páginas.',
 'baja', 'pendiente', 0.00, NULL, 2, NULL, CURDATE() + INTERVAL 30 DAY,
 NULL, NULL, NOW() - INTERVAL 3 DAY),

(13, 1, 'REQ-013', 'Gestión de SLA por tipo de cliente',
 'Configurar tiempos máximos de atención según el tipo de cliente (corporativo, pyme, residencial).',
 'Semáforo de SLA en cada orden; alerta al supervisor al 80 % del tiempo.',
 'media', 'pendiente', 0.00, 6, 3, NULL, CURDATE() + INTERVAL 18 DAY,
 NULL, NULL, NOW() - INTERVAL 2 DAY),

(14, 1, 'REQ-014', 'Firma digital de actas de conformidad',
 'El cliente firma en pantalla el acta de conformidad al cerrar la orden de servicio.',
 'Firma capturada en tablet/celular; PDF del acta adjunto a la orden.',
 'baja', 'completado', 100.00, 4, 2, CURDATE() - INTERVAL 28 DAY, CURDATE() - INTERVAL 8 DAY,
 NOW() - INTERVAL 9 DAY, NULL, NOW() - INTERVAL 30 DAY),

(15, 1, 'REQ-015', 'Respaldo automático de base de datos',
 'Respaldo diario automático de la base de datos de BOSS con copia fuera del servidor principal.',
 'Respaldo diario a las 02:00; retención de 30 días; prueba de restauración documentada.',
 'critica', 'en_progreso', 85.00, 5, 3, CURDATE() - INTERVAL 12 DAY, CURDATE() - INTERVAL 1 DAY,
 NULL, NULL, NOW() - INTERVAL 13 DAY);

-- -----------------------------------------------------
-- AVANCES (RN01: cada avance pertenece a un requerimiento; RN02: 0-100 %)
-- -----------------------------------------------------
INSERT INTO avances (requerimiento_id, usuario_id, descripcion, porcentaje_anterior, porcentaje_nuevo, fecha_registro) VALUES
(1, 4, 'Configurado el conector LDAP contra el AD de pruebas de IBR.', 0, 30, NOW() - INTERVAL 44 DAY),
(1, 4, 'Login SSO funcionando; falta bloqueo por intentos fallidos.', 30, 70, NOW() - INTERVAL 38 DAY),
(1, 4, 'Bloqueo por intentos y cierre por inactividad implementados. Pruebas OK.', 70, 100, NOW() - INTERVAL 31 DAY),

(2, 5, 'Modelo de datos de órdenes y formulario base.', 0, 40, NOW() - INTERVAL 42 DAY),
(2, 5, 'Validaciones y correlativo de órdenes listos.', 40, 80, NOW() - INTERVAL 33 DAY),
(2, 5, 'Bandeja del técnico conectada; pruebas de aceptación aprobadas por IBR.', 80, 100, NOW() - INTERVAL 26 DAY),

(3, 6, 'Maquetación del panel y consulta de órdenes.', 0, 25, NOW() - INTERVAL 33 DAY),
(3, 6, 'Filtros por estado, técnico y fecha.', 25, 60, NOW() - INTERVAL 22 DAY),
(3, 6, 'Actualización en vivo y ajustes de diseño solicitados por IBR.', 60, 100, NOW() - INTERVAL 10 DAY),

(4, 4, 'Generación del XML UBL 2.1 para boletas.', 0, 20, NOW() - INTERVAL 28 DAY),
(4, 4, 'Envío al OSE en ambiente beta; boletas aceptadas.', 20, 45, NOW() - INTERVAL 18 DAY),
(4, 4, 'Facturas aceptadas; pendiente almacenamiento de CDR y reintentos.', 45, 65, NOW() - INTERVAL 4 DAY),

(5, 5, 'Plantillas de correo y cola de envío.', 0, 50, NOW() - INTERVAL 20 DAY),
(5, 5, 'Registro de envíos y pruebas con clientes piloto. Enviado a revisión de IBR.', 50, 90, NOW() - INTERVAL 2 DAY),

(6, 6, 'Consulta base de órdenes atendidas por técnico.', 0, 20, NOW() - INTERVAL 15 DAY),
(6, 6, 'Cálculo de tiempo promedio de atención.', 20, 40, NOW() - INTERVAL 6 DAY),

(7, 4, 'Lectura de la plantilla Excel y validación de columnas.', 0, 30, NOW() - INTERVAL 15 DAY),

(8, 5, 'Maestro de repuestos y almacenes.', 0, 25, NOW() - INTERVAL 14 DAY),
(8, 5, 'Kardex de entradas y salidas.', 25, 55, NOW() - INTERVAL 1 DAY),

(9, 6, 'Prototipo de pantallas aprobado por IBR; proyecto móvil creado.', 0, 20, NOW() - INTERVAL 5 DAY),

(11, 5, 'Consultas de indicadores de órdenes y facturación.', 0, 35, NOW() - INTERVAL 12 DAY),
(11, 5, 'Gráficos semanales y cumplimiento de SLA.', 35, 60, NOW() - INTERVAL 5 DAY),
(11, 5, 'Indicador de productividad y control de acceso por rol.', 60, 75, NOW() - INTERVAL 3 HOUR),

(14, 4, 'Captura de firma en canvas.', 0, 50, NOW() - INTERVAL 24 DAY),
(14, 4, 'Generación del PDF del acta y adjunto a la orden.', 50, 100, NOW() - INTERVAL 9 DAY),

(15, 5, 'Script de respaldo diario y programación de tarea.', 0, 50, NOW() - INTERVAL 9 DAY),
(15, 5, 'Copia a almacenamiento externo y retención de 30 días.', 50, 85, NOW() - INTERVAL 2 DAY);

-- -----------------------------------------------------
-- RIESGOS (RN03: los cerrados se conservan)
-- -----------------------------------------------------
INSERT INTO riesgos
(requerimiento_id, registrado_por, titulo, descripcion, causa, impacto, probabilidad, nivel, origen, regla_detectada,
 estado, medida_mitigacion, fecha_identificacion, fecha_cierre) VALUES
(4, 4, 'Dependencia del OSE para pruebas',
 'El ambiente beta del OSE presenta caídas frecuentes que retrasan las pruebas de facturación.',
 'Proveedor externo con baja disponibilidad en ambiente de pruebas.',
 'Retraso en la salida a producción de la facturación electrónica.',
 'alta', 'critico', 'manual', NULL, 'en_tratamiento',
 'Coordinar ventana de pruebas con el OSE y simular respuestas con un mock local.',
 NOW() - INTERVAL 10 DAY, NULL),

(4, NULL, 'Requerimiento vencido con avance menor al 100 %',
 'REQ-004 superó su fecha objetivo y su avance es 65 %.',
 'Fecha objetivo vencida.', 'Incumplimiento del plan de entregas.',
 'alta', 'alto', 'automatico', 'vencido_incompleto', 'identificado', NULL,
 NOW() - INTERVAL 2 DAY, NULL),

(7, 4, 'Formato de la plantilla Excel cambia sin aviso',
 'El área comercial de IBR modificó dos veces las columnas de la plantilla de clientes.',
 'No existe una plantilla oficial aprobada.',
 'Reprocesos en la carga masiva y requerimiento bloqueado.',
 'alta', 'alto', 'manual', NULL, 'identificado',
 'Solicitar a IBR la aprobación formal de una plantilla única.',
 NOW() - INTERVAL 8 DAY, NULL),

(9, 7, 'Curva de aprendizaje en desarrollo móvil',
 'El equipo tiene poca experiencia en desarrollo móvil sin conexión.',
 'Tecnología nueva para el equipo.', 'Posible retraso en la app de técnicos.',
 'media', 'medio', 'manual', NULL, 'mitigado',
 'Capacitación de 2 días y apoyo de un desarrollador senior externo.',
 NOW() - INTERVAL 9 DAY, NULL),

(2, 5, 'Volumen de órdenes mayor al estimado',
 'IBR proyecta el doble de órdenes diarias que lo estimado al inicio.',
 'Crecimiento de la cartera de clientes.', 'Lentitud en el registro de órdenes.',
 'baja', 'bajo', 'manual', NULL, 'cerrado',
 'Índices adicionales y prueba de carga con 5 000 órdenes diarias: tiempo de respuesta OK.',
 NOW() - INTERVAL 35 DAY, NOW() - INTERVAL 24 DAY);

-- -----------------------------------------------------
-- INCIDENCIAS
-- -----------------------------------------------------
INSERT INTO incidencias
(requerimiento_id, reportado_por, asignado_a, titulo, descripcion, severidad, estado, fecha_resolucion, creado_en) VALUES
(4, 2, 4, 'Rechazo de facturas por certificado digital',
 'El OSE rechaza las facturas con el error 2335: el certificado digital de pruebas venció.',
 'critica', 'abierta', NULL, NOW() - INTERVAL 1 DAY),
(8, 5, 5, 'Stock negativo al registrar salidas simultáneas',
 'Dos salidas registradas al mismo tiempo dejan el stock en negativo.',
 'media', 'en_proceso', NULL, NOW() - INTERVAL 2 DAY),
(2, 3, 5, 'Correlativo duplicado en órdenes',
 'Se generaron dos órdenes con el mismo número durante las pruebas de carga.',
 'alta', 'resuelta', NOW() - INTERVAL 27 DAY, NOW() - INTERVAL 30 DAY),
(11, 7, 5, 'Gráfico de SLA no respeta el filtro de semana',
 'Al cambiar de semana el gráfico de SLA sigue mostrando la semana actual.',
 'baja', 'abierta', NULL, NOW() - INTERVAL 1 DAY);

-- -----------------------------------------------------
-- DESPLIEGUES + SNAPSHOT (despliegue_requerimientos)
-- -----------------------------------------------------
INSERT INTO despliegues (id, proyecto_id, codigo_version, descripcion, responsable_id, fecha_despliegue, estado, observaciones) VALUES
(1, 1, 'v1.0.0', 'Primer despliegue a producción: autenticación y registro de órdenes.', 4,
 NOW() - INTERVAL 24 DAY, 'exitoso', 'Despliegue en ventana nocturna sin incidencias.'),
(2, 1, 'v1.1.0', 'Panel de seguimiento, firma de actas y avances de facturación.', 5,
 NOW() - INTERVAL 7 DAY, 'exitoso', 'Se aplicó migración de índices en la tabla de órdenes.');

-- Estado de cada requerimiento al momento del despliegue v1.0.0
INSERT INTO despliegue_requerimientos (despliegue_id, requerimiento_id, porcentaje_capturado, estado_capturado, observacion, fecha_captura) VALUES
(1, 1, 100, 'cerrado',     'Incluido en producción.',       NOW() - INTERVAL 24 DAY),
(1, 2, 100, 'completado',  'Incluido en producción.',       NOW() - INTERVAL 24 DAY),
(1, 3,  25, 'en_progreso', NULL,                            NOW() - INTERVAL 24 DAY),
(1, 4,  20, 'en_progreso', NULL,                            NOW() - INTERVAL 24 DAY),
(1, 5,   0, 'pendiente',   NULL,                            NOW() - INTERVAL 24 DAY),
(1, 6,   0, 'pendiente',   NULL,                            NOW() - INTERVAL 24 DAY),
(1, 7,   0, 'pendiente',   NULL,                            NOW() - INTERVAL 24 DAY),
(1, 8,   0, 'pendiente',   NULL,                            NOW() - INTERVAL 24 DAY),
(1, 14, 50, 'en_progreso', NULL,                            NOW() - INTERVAL 24 DAY);

-- Estado de cada requerimiento al momento del despliegue v1.1.0
INSERT INTO despliegue_requerimientos (despliegue_id, requerimiento_id, porcentaje_capturado, estado_capturado, observacion, fecha_captura) VALUES
(2, 1, 100, 'cerrado',     NULL,                            NOW() - INTERVAL 7 DAY),
(2, 2, 100, 'cerrado',     NULL,                            NOW() - INTERVAL 7 DAY),
(2, 3, 100, 'completado',  'Incluido en producción.',       NOW() - INTERVAL 7 DAY),
(2, 4,  45, 'en_progreso', NULL,                            NOW() - INTERVAL 7 DAY),
(2, 5,  50, 'en_progreso', NULL,                            NOW() - INTERVAL 7 DAY),
(2, 6,  20, 'en_progreso', NULL,                            NOW() - INTERVAL 7 DAY),
(2, 7,  30, 'bloqueado',   'Bloqueado por plantilla Excel.', NOW() - INTERVAL 7 DAY),
(2, 8,  25, 'en_progreso', NULL,                            NOW() - INTERVAL 7 DAY),
(2, 9,   0, 'pendiente',   NULL,                            NOW() - INTERVAL 7 DAY),
(2, 10,  0, 'pendiente',   NULL,                            NOW() - INTERVAL 7 DAY),
(2, 11, 35, 'en_progreso', NULL,                            NOW() - INTERVAL 7 DAY),
(2, 14, 100, 'completado', 'Incluido en producción.',       NOW() - INTERVAL 7 DAY),
(2, 15, 50, 'en_progreso', NULL,                            NOW() - INTERVAL 7 DAY);

-- -----------------------------------------------------
-- HISTORIAL DE CAMBIOS (trazabilidad)
-- -----------------------------------------------------
-- Creación de cada requerimiento
INSERT INTO historial_cambios (proyecto_id, requerimiento_id, usuario_id, accion, descripcion, origen, fecha_registro)
SELECT proyecto_id, id, creado_por, 'crear_requerimiento',
       CONCAT('Se creó ', codigo, ' con prioridad ', prioridad), 'usuario', creado_en
  FROM requerimientos;

-- Cada avance registrado
INSERT INTO historial_cambios (proyecto_id, requerimiento_id, usuario_id, accion, campo_modificado, valor_anterior, valor_nuevo, descripcion, origen, fecha_registro)
SELECT q.proyecto_id, a.requerimiento_id, a.usuario_id, 'registrar_avance', 'porcentaje_avance',
       a.porcentaje_anterior, a.porcentaje_nuevo, a.descripcion, 'usuario', a.fecha_registro
  FROM avances a JOIN requerimientos q ON q.id = a.requerimiento_id;

-- Cambios de estado, cierres, riesgos y despliegues
INSERT INTO historial_cambios (proyecto_id, requerimiento_id, usuario_id, accion, campo_modificado, valor_anterior, valor_nuevo, descripcion, origen, fecha_registro) VALUES
(1, 1,  2, 'cerrar_requerimiento', 'estado', 'completado', 'cerrado', 'IBR validó y cerró el requerimiento.', 'usuario', NOW() - INTERVAL 28 DAY),
(1, 2,  2, 'cerrar_requerimiento', 'estado', 'completado', 'cerrado', 'IBR validó y cerró el requerimiento.', 'usuario', NOW() - INTERVAL 22 DAY),
(1, 2,  3, 'cambiar_prioridad', 'prioridad', 'alta', 'critica', 'Prioridad elevada por volumen de órdenes.', 'usuario', NOW() - INTERVAL 40 DAY),
(1, 7,  4, 'cambiar_estado', 'estado', 'en_progreso', 'bloqueado', 'Bloqueado hasta que IBR apruebe la plantilla Excel.', 'usuario', NOW() - INTERVAL 8 DAY),
(1, 5,  5, 'cambiar_estado', 'estado', 'en_progreso', 'en_revision', 'Enviado a revisión de IBR.', 'usuario', NOW() - INTERVAL 2 DAY),
(1, 4,  4, 'registrar_riesgo', 'riesgo', NULL, 'Dependencia del OSE para pruebas', 'Riesgo crítico registrado.', 'usuario', NOW() - INTERVAL 10 DAY),
(1, 4,  NULL, 'detectar_riesgo', 'riesgo', NULL, 'vencido_incompleto', 'Riesgo detectado automáticamente: vencido con 65 %.', 'sistema', NOW() - INTERVAL 2 DAY),
(1, 2,  5, 'cerrar_riesgo', 'estado', 'en_tratamiento', 'cerrado', 'Prueba de carga superada.', 'usuario', NOW() - INTERVAL 24 DAY),
(1, NULL, 4, 'registrar_despliegue', 'version', NULL, 'v1.0.0', 'Despliegue exitoso con snapshot de 9 requerimientos.', 'usuario', NOW() - INTERVAL 24 DAY),
(1, NULL, 5, 'registrar_despliegue', 'version', NULL, 'v1.1.0', 'Despliegue exitoso con snapshot de 13 requerimientos.', 'usuario', NOW() - INTERVAL 7 DAY);

-- -----------------------------------------------------
-- NOTIFICACIONES
-- -----------------------------------------------------
INSERT INTO notificaciones (proyecto_id, usuario_id, requerimiento_id, titulo, mensaje, tipo, leida, creado_en) VALUES
(1, 4, 4, 'Incidencia crítica asignada', 'Se te asignó la incidencia "Rechazo de facturas por certificado digital" (REQ-004).', 'incidencia', FALSE, NOW() - INTERVAL 1 DAY),
(1, 2, 5, 'Requerimiento en revisión', 'REQ-005 está listo para tu revisión.', 'estado', FALSE, NOW() - INTERVAL 2 DAY),
(1, 7, 4, 'Riesgo detectado', 'REQ-004 está vencido con 65 % de avance.', 'riesgo', FALSE, NOW() - INTERVAL 2 DAY),
(1, 2, 3, 'Requerimiento completado', 'REQ-003 fue completado y espera tu cierre.', 'estado', TRUE, NOW() - INTERVAL 10 DAY);

COMMIT;
