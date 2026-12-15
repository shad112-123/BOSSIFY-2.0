<?php
/**
 * Persistencia del BOSS Copilot: conversaciones_ia, mensajes_ia y acciones_ia.
 * Toda conversación pertenece a un usuario y a un proyecto; nadie ve las de otro.
 */
final class CopilotRepo
{
    public function __construct(private int $proyectoId, private int $usuarioId) {}

    // ----------------------------------------------------------------- conversaciones

    /** Conversaciones activas del usuario en el proyecto, la más reciente primero. */
    public function conversaciones(int $limite = 40): array
    {
        $limite = max(1, min(100, $limite));
        return db_all(
            "SELECT c.id, c.titulo, c.creada_en, c.actualizada_en,
                    (SELECT COUNT(*) FROM mensajes_ia m WHERE m.conversacion_id = c.id AND m.rol IN ('usuario','asistente')) AS mensajes
               FROM conversaciones_ia c
              WHERE c.proyecto_id = ? AND c.usuario_id = ? AND c.estado = 'activa'
              ORDER BY c.actualizada_en DESC, c.id DESC
              LIMIT $limite",
            [$this->proyectoId, $this->usuarioId]
        );
    }

    /** Conversación solo si es del usuario y del proyecto activo. */
    public function conversacion(int $id): ?array
    {
        return db_one(
            "SELECT * FROM conversaciones_ia WHERE id = ? AND proyecto_id = ? AND usuario_id = ? AND estado = 'activa'",
            [$id, $this->proyectoId, $this->usuarioId]
        );
    }

    public function crearConversacion(string $titulo): int
    {
        db_exec(
            'INSERT INTO conversaciones_ia (proyecto_id, usuario_id, titulo) VALUES (?, ?, ?)',
            [$this->proyectoId, $this->usuarioId, mb_substr($titulo, 0, 200)]
        );
        return (int)db()->lastInsertId();
    }

    /** Marca actividad (para ordenar la lista). */
    public function tocar(int $conversacionId): void
    {
        db_exec('UPDATE conversaciones_ia SET actualizada_en = NOW() WHERE id = ?', [$conversacionId]);
    }

    /** Archiva la conversación (RN03: nada se borra, solo cambia de estado). */
    public function cerrar(int $conversacionId): bool
    {
        return db_exec(
            "UPDATE conversaciones_ia SET estado = 'cerrada' WHERE id = ? AND proyecto_id = ? AND usuario_id = ?",
            [$conversacionId, $this->proyectoId, $this->usuarioId]
        ) > 0;
    }

    // ----------------------------------------------------------------- mensajes

    /**
     * Guarda un mensaje. $rol: usuario | asistente | sistema | herramienta.
     * $referencias: requerimientos citados, herramientas usadas, modo, etc. (JSON).
     */
    public function guardarMensaje(int $conversacionId, string $rol, string $contenido, ?array $referencias = null): int
    {
        db_exec(
            'INSERT INTO mensajes_ia (conversacion_id, rol, contenido, referencias) VALUES (?, ?, ?, ?)',
            [$conversacionId, $rol, $contenido, $referencias === null ? null : json_encode($referencias, JSON_UNESCAPED_UNICODE)]
        );
        return (int)db()->lastInsertId();
    }

    /** Mensajes visibles (usuario y asistente) para pintar el chat. */
    public function mensajes(int $conversacionId, int $limite = 200): array
    {
        $limite = max(1, min(500, $limite));
        $rows = db_all(
            "SELECT id, rol, contenido, referencias, fecha_envio
               FROM mensajes_ia
              WHERE conversacion_id = ? AND rol IN ('usuario','asistente')
              ORDER BY id ASC
              LIMIT $limite",
            [$conversacionId]
        );
        foreach ($rows as &$r) {
            $r['referencias'] = $r['referencias'] ? json_decode($r['referencias'], true) : null;
        }
        return $rows;
    }

    /** Últimos turnos (texto) para dar contexto al modelo. */
    public function historialParaModelo(int $conversacionId, int $turnos = 10): array
    {
        $rows = db_all(
            "SELECT rol, contenido FROM mensajes_ia
              WHERE conversacion_id = ? AND rol IN ('usuario','asistente')
              ORDER BY id DESC LIMIT " . max(1, min(30, $turnos)),
            [$conversacionId]
        );
        return array_reverse($rows);
    }

    // ----------------------------------------------------------------- acciones

    /** Registra una herramienta ejecutada. $estado: ejecutada | error. */
    public function guardarAccion(int $mensajeId, string $herramienta, array $parametros, mixed $resultado, string $estado): void
    {
        db_exec(
            'INSERT INTO acciones_ia (mensaje_id, herramienta, parametros, resultado, estado, requiere_autorizacion, ejecutada_en)
             VALUES (?, ?, ?, ?, ?, 0, NOW())',
            [
                $mensajeId,
                $herramienta,
                json_encode($parametros ?: new stdClass(), JSON_UNESCAPED_UNICODE),
                json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
                $estado,
            ]
        );
    }

    // ----------------------------------------------------------------- límites

    /** Preguntas del usuario en los últimos $segundos (para limitar la frecuencia). */
    public function preguntasRecientes(int $segundos = 60): int
    {
        return (int)db_value(
            "SELECT COUNT(*) FROM mensajes_ia m JOIN conversaciones_ia c ON c.id = m.conversacion_id
              WHERE c.usuario_id = ? AND m.rol = 'usuario' AND m.fecha_envio > NOW() - INTERVAL ? SECOND",
            [$this->usuarioId, $segundos]
        );
    }
}
