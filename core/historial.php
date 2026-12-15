<?php
/**
 * Trazabilidad: todo cambio importante se registra en historial_cambios.
 *
 *   historial('cambiar_estado', $reqId, 'estado', 'pendiente', 'en_progreso', 'Inicio de desarrollo');
 *   historial('registrar_despliegue', null, null, null, 'v1.2.0', 'Despliegue exitoso', 'sistema');
 *
 * $origen: 'usuario' | 'sistema' | 'ia'
 */
function historial(
    string $accion,
    ?int $requerimientoId = null,
    ?string $campo = null,
    mixed $valorAnterior = null,
    mixed $valorNuevo = null,
    ?string $descripcion = null,
    string $origen = 'usuario',
    ?int $proyectoId = null
): void {
    db_exec(
        'INSERT INTO historial_cambios
            (proyecto_id, requerimiento_id, usuario_id, accion, campo_modificado, valor_anterior, valor_nuevo, descripcion, origen)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [
            $proyectoId ?? proyecto_id(),
            $requerimientoId,
            user_id(),
            $accion,
            $campo,
            $valorAnterior === null ? null : (string)$valorAnterior,
            $valorNuevo === null ? null : (string)$valorNuevo,
            $descripcion,
            $origen,
        ]
    );
}
