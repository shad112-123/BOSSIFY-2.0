<?php
/**
 * Consultas y reglas de negocio de riesgos (RF03, RN03).
 * Todas las consultas filtran por proyecto y usan sentencias preparadas.
 */
final class RiesgoRepo
{
    public const PROBABILIDADES = [
        'baja'  => ['Baja',  'bi-arrow-down-right', 'prioridad-baja'],
        'media' => ['Media', 'bi-dash',             'prioridad-media'],
        'alta'  => ['Alta',  'bi-arrow-up-right',   'prioridad-alta'],
    ];

    public const ORIGENES = [
        'manual'     => ['Manual',     'bi-person', 'neutral'],
        'automatico' => ['Automático', 'bi-cpu',    'accent'],
    ];

    public function __construct(private int $proyectoId) {}

    /**
     * Listado de riesgos del proyecto con filtros opcionales:
     * q, requerimiento, nivel, estado, origen, solo_abiertos, desde, hasta.
     */
    public function listar(array $f = []): array
    {
        $where  = ['q.proyecto_id = ?'];
        $params = [$this->proyectoId];

        if (!empty($f['q'])) {
            $like = '%' . addcslashes($f['q'], '\\%_') . '%';
            $where[] = '(r.titulo LIKE ? OR r.descripcion LIKE ? OR q.codigo LIKE ? OR q.titulo LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }
        if (!empty($f['requerimiento'])) {
            $where[] = 'r.requerimiento_id = ?';
            $params[] = (int)$f['requerimiento'];
        }
        foreach (['nivel', 'estado', 'origen'] as $campo) {
            if (!empty($f[$campo])) {
                $where[] = "r.$campo = ?";
                $params[] = $f[$campo];
            }
        }
        if (!empty($f['abiertos'])) {
            $where[] = "r.estado IN ('identificado','en_tratamiento')";
        }
        if (!empty($f['desde'])) {
            $where[] = 'DATE(r.fecha_identificacion) >= ?';
            $params[] = $f['desde'];
        }
        if (!empty($f['hasta'])) {
            $where[] = 'DATE(r.fecha_identificacion) <= ?';
            $params[] = $f['hasta'];
        }

        return db_all(
            "SELECT r.id, r.requerimiento_id, r.titulo, r.probabilidad, r.nivel, r.origen,
                    r.regla_detectada, r.estado, r.fecha_identificacion, r.fecha_cierre,
                    q.codigo AS req_codigo, q.titulo AS req_titulo,
                    CONCAT(u.nombres, ' ', u.apellidos) AS registrador
               FROM riesgos r
               JOIN requerimientos q ON q.id = r.requerimiento_id
               LEFT JOIN usuarios u ON u.id = r.registrado_por
              WHERE " . implode(' AND ', $where) . "
              ORDER BY FIELD(r.estado, 'identificado','en_tratamiento','mitigado','cerrado'),
                       FIELD(r.nivel, 'critico','alto','medio','bajo'),
                       r.fecha_identificacion DESC, r.id DESC",
            $params
        );
    }

    /** Detalle de un riesgo del proyecto; null si no existe. */
    public function buscar(int $id): ?array
    {
        return db_one(
            "SELECT r.*,
                    q.codigo AS req_codigo, q.titulo AS req_titulo, q.estado AS req_estado,
                    q.porcentaje_avance AS req_avance,
                    CONCAT(u.nombres, ' ', u.apellidos) AS registrador
               FROM riesgos r
               JOIN requerimientos q ON q.id = r.requerimiento_id
               LEFT JOIN usuarios u ON u.id = r.registrado_por
              WHERE r.id = ? AND q.proyecto_id = ?",
            [$id, $this->proyectoId]
        );
    }

    /** Historial del requerimiento relacionado (enfocado en trazabilidad). */
    public function historialRequerimiento(int $reqId): array
    {
        return db_all(
            "SELECT h.accion, h.campo_modificado, h.valor_anterior, h.valor_nuevo, h.descripcion, h.fecha_registro,
                    CONCAT(u.nombres, ' ', u.apellidos) AS usuario
               FROM historial_cambios h
               LEFT JOIN usuarios u ON u.id = h.usuario_id
              WHERE h.requerimiento_id = ? AND h.proyecto_id = ?
              ORDER BY h.fecha_registro DESC, h.id DESC
              LIMIT 25",
            [$reqId, $this->proyectoId]
        );
    }

    /** Requerimientos del proyecto para filtros y formularios. */
    public function requerimientos(bool $soloAbiertos = false): array
    {
        $extra = $soloAbiertos ? " AND estado <> 'cerrado'" : '';
        return db_all(
            "SELECT id, codigo, titulo, estado
               FROM requerimientos
              WHERE proyecto_id = ?$extra
              ORDER BY codigo",
            [$this->proyectoId]
        );
    }

    /** Solo quien tiene riesgo.gestionar (matriz de core/auth.php) puede editar; si está cerrado, solo administrador. */
    public static function puedeGestionar(array $riesgo, ?string $rol): bool
    {
        if (!in_array($rol, PERMISOS['riesgo.gestionar'], true)) {
            return false;
        }
        return ($riesgo['estado'] ?? '') !== 'cerrado' || $rol === 'administrador';
    }

    /** Transiciones de estado permitidas (excluyendo cierre dedicado para no-admin si se usa modal). */
    public static function transicionesPermitidas(array $riesgo, ?string $rol): array
    {
        if (!self::puedeGestionar($riesgo, $rol)) {
            return [];
        }
        $actual = (string)($riesgo['estado'] ?? '');
        if ($rol === 'administrador') {
            return array_values(array_filter(array_keys(ESTADOS_RIESGO), fn($e) => $e !== $actual));
        }
        return array_values(array_filter(['identificado', 'en_tratamiento', 'mitigado'], fn($e) => $e !== $actual));
    }

    /** Puede cerrarse con confirmación si tiene riesgo.gestionar y aún no está cerrado. */
    public static function puedeCerrar(array $riesgo, ?string $rol): bool
    {
        return in_array($rol, PERMISOS['riesgo.gestionar'], true)
            && ($riesgo['estado'] ?? '') !== 'cerrado';
    }

    /** Registra un riesgo manual y lo audita en historial_cambios. */
    public function crear(array $d, int $usuarioId): int
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $req = db_one(
                'SELECT id, codigo FROM requerimientos WHERE id = ? AND proyecto_id = ?',
                [$d['requerimiento_id'], $this->proyectoId]
            );
            if (!$req) {
                throw new RuntimeException('El requerimiento seleccionado no pertenece al proyecto activo.');
            }

            db_exec(
                'INSERT INTO riesgos
                    (requerimiento_id, registrado_por, titulo, descripcion, causa, impacto,
                     probabilidad, nivel, origen, estado, medida_mitigacion)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $d['requerimiento_id'],
                    $usuarioId,
                    $d['titulo'],
                    $d['descripcion'],
                    $d['causa'],
                    $d['impacto'],
                    $d['probabilidad'],
                    $d['nivel'],
                    'manual',
                    'identificado',
                    $d['medida_mitigacion'],
                ]
            );
            $id = (int)$pdo->lastInsertId();

            historial(
                'registrar_riesgo',
                (int)$d['requerimiento_id'],
                'riesgo',
                null,
                $d['titulo'],
                'Riesgo de nivel ' . label(NIVELES_RIESGO, $d['nivel']) . ' registrado en ' . $req['codigo'] . '.',
                'usuario',
                $this->proyectoId
            );

            $pdo->commit();
            return $id;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Actualiza datos y mitigación de un riesgo, auditando cada cambio relevante. */
    public function actualizar(int $id, array $d, array $actual): bool
    {
        $sets    = [];
        $params  = [];
        $cambios = [];

        $campos = [
            'titulo'            => [$d['titulo'], 'Actualizó el título del riesgo', true],
            'descripcion'       => [$d['descripcion'], 'Actualizó la descripción del riesgo', false],
            'causa'             => [$d['causa'], 'Actualizó la causa del riesgo', false],
            'impacto'           => [$d['impacto'], 'Actualizó el impacto del riesgo', false],
            'probabilidad'      => [$d['probabilidad'], 'Cambió la probabilidad del riesgo', true],
            'nivel'             => [$d['nivel'], 'Cambió el nivel del riesgo', true],
            'medida_mitigacion' => [$d['medida_mitigacion'], 'Actualizó la medida de mitigación', false],
        ];

        foreach ($campos as $col => [$nuevo, $desc, $conValores]) {
            $ant = $actual[$col] ?? null;
            $antNorm = $ant === '' ? null : $ant;
            if ($nuevo !== $antNorm) {
                $sets[]   = "$col = ?";
                $params[] = $nuevo;
                $cambios[] = [
                    'editar_riesgo',
                    $col,
                    $conValores ? $antNorm : null,
                    $conValores ? $nuevo : null,
                    $actual['titulo'] . ' — ' . $desc,
                ];
            }
        }

        if (!$sets) {
            return false;
        }

        $params[] = $id;
        $params[] = $this->proyectoId;

        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec(
                'UPDATE riesgos r
                   JOIN requerimientos q ON q.id = r.requerimiento_id
                    SET ' . implode(', ', array_map(fn($s) => 'r.' . $s, $sets)) . '
                  WHERE r.id = ? AND q.proyecto_id = ?',
                $params
            );
            foreach ($cambios as [$accion, $campo, $vAnt, $vNvo, $desc]) {
                historial($accion, (int)$actual['requerimiento_id'], $campo, $vAnt, $vNvo, $desc, 'usuario', $this->proyectoId);
            }
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Cambia el estado de un riesgo (RN03: nunca se borra) y registra trazabilidad. */
    public function cambiarEstado(int $id, string $nuevoEstado, ?string $nota, array $actual): void
    {
        $anterior = (string)$actual['estado'];
        $sets     = ['r.estado = ?'];
        $params   = [$nuevoEstado];

        if ($nuevoEstado === 'cerrado') {
            $sets[] = 'r.fecha_cierre = NOW()';
        } elseif ($anterior === 'cerrado') {
            $sets[] = 'r.fecha_cierre = NULL';
        }

        $params[] = $id;
        $params[] = $this->proyectoId;

        $accion = $nuevoEstado === 'cerrado' ? 'cerrar_riesgo' : 'cambiar_estado_riesgo';
        $notaLimpia = trim((string)$nota);
        $desc = $actual['titulo'] . ($notaLimpia !== '' ? ' — ' . $notaLimpia : '');

        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec(
                'UPDATE riesgos r
                   JOIN requerimientos q ON q.id = r.requerimiento_id
                    SET ' . implode(', ', $sets) . '
                  WHERE r.id = ? AND q.proyecto_id = ?',
                $params
            );
            historial(
                $accion,
                (int)$actual['requerimiento_id'],
                'estado_riesgo',
                $anterior,
                $nuevoEstado,
                $desc,
                'usuario',
                $this->proyectoId
            );
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Ejecuta reglas de detección automática sobre los requerimientos abiertos del proyecto,
     * evitando duplicar riesgos abiertos de la misma regla. Devuelve la cantidad creada.
     */
    public function detectarAutomaticos(): int
    {
        $candidatos = [];

        // Regla 1: Requerimiento vencido con avance menor al 100 %
        foreach (db_all(
            "SELECT id, codigo, porcentaje_avance, fecha_objetivo
               FROM requerimientos
              WHERE proyecto_id = ? AND estado NOT IN ('completado','cerrado')
                AND fecha_objetivo IS NOT NULL AND fecha_objetivo < CURDATE() AND porcentaje_avance < 100",
            [$this->proyectoId]
        ) as $q) {
            $candidatos[] = [
                'requerimiento_id' => (int)$q['id'],
                'regla'            => 'vencido_incompleto',
                'titulo'           => 'Requerimiento vencido con avance menor al 100 %',
                'descripcion'      => $q['codigo'] . ' superó su fecha objetivo (' . fmt_fecha($q['fecha_objetivo']) . ') y su avance es ' . fmt_pct($q['porcentaje_avance']) . '.',
                'causa'            => 'Fecha objetivo vencida.',
                'impacto'          => 'Incumplimiento del plan de entregas.',
                'probabilidad'     => 'alta',
                'nivel'            => 'alto',
            ];
        }

        // Regla 2: Requerimiento bloqueado
        foreach (db_all(
            "SELECT id, codigo, titulo
               FROM requerimientos
              WHERE proyecto_id = ? AND estado = 'bloqueado'",
            [$this->proyectoId]
        ) as $q) {
            $candidatos[] = [
                'requerimiento_id' => (int)$q['id'],
                'regla'            => 'requerimiento_bloqueado',
                'titulo'           => 'Requerimiento en estado bloqueado',
                'descripcion'      => $q['codigo'] . ' (' . $q['titulo'] . ') se encuentra bloqueado y detiene el avance previsto.',
                'causa'            => 'Dependencia o impedimento sin resolver.',
                'impacto'          => 'Retraso directo en la entrega del requerimiento.',
                'probabilidad'     => 'alta',
                'nivel'            => 'alto',
            ];
        }

        // Regla 3: En progreso sin avances en los últimos 7 días
        foreach (db_all(
            "SELECT q.id, q.codigo, q.porcentaje_avance
               FROM requerimientos q
               LEFT JOIN (
                    SELECT requerimiento_id, MAX(fecha_registro) AS ultimo
                      FROM avances GROUP BY requerimiento_id
               ) a ON a.requerimiento_id = q.id
              WHERE q.proyecto_id = ? AND q.estado = 'en_progreso'
                AND COALESCE(a.ultimo, q.creado_en) < NOW() - INTERVAL 7 DAY",
            [$this->proyectoId]
        ) as $q) {
            $candidatos[] = [
                'requerimiento_id' => (int)$q['id'],
                'regla'            => 'sin_avances_7d',
                'titulo'           => 'Sin avances registrados en los últimos 7 días',
                'descripcion'      => $q['codigo'] . ' está en progreso (' . fmt_pct($q['porcentaje_avance']) . ') pero no registra avances hace más de 7 días.',
                'causa'            => 'Falta de seguimiento o bloqueo no reportado.',
                'impacto'          => 'Desviación silenciosa del cronograma.',
                'probabilidad'     => 'media',
                'nivel'            => 'medio',
            ];
        }

        // Regla 4: Requerimiento con incidencia crítica abierta
        foreach (db_all(
            "SELECT DISTINCT q.id, q.codigo
               FROM incidencias i
               JOIN requerimientos q ON q.id = i.requerimiento_id
              WHERE q.proyecto_id = ? AND q.estado NOT IN ('completado','cerrado')
                AND i.severidad = 'critica' AND i.estado IN ('abierta','en_proceso')",
            [$this->proyectoId]
        ) as $q) {
            $candidatos[] = [
                'requerimiento_id' => (int)$q['id'],
                'regla'            => 'incidencia_critica_abierta',
                'titulo'           => 'Incidencia crítica abierta asociada',
                'descripcion'      => $q['codigo'] . ' tiene al menos una incidencia crítica abierta o en proceso.',
                'causa'            => 'Defecto o falla crítica sin resolver.',
                'impacto'          => 'Riesgo de salida a producción o fallo en pruebas de aceptación.',
                'probabilidad'     => 'alta',
                'nivel'            => 'critico',
            ];
        }

        if (!$candidatos) {
            return 0;
        }

        $creados = 0;
        $pdo = db();
        $pdo->beginTransaction();
        try {
            foreach ($candidatos as $c) {
                $existe = db_value(
                    "SELECT id FROM riesgos
                      WHERE requerimiento_id = ? AND regla_detectada = ?
                        AND estado IN ('identificado','en_tratamiento')
                      LIMIT 1",
                    [$c['requerimiento_id'], $c['regla']]
                );
                if ($existe) {
                    continue;
                }
                db_exec(
                    'INSERT INTO riesgos
                        (requerimiento_id, registrado_por, titulo, descripcion, causa, impacto,
                         probabilidad, nivel, origen, regla_detectada, estado)
                     VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $c['requerimiento_id'],
                        $c['titulo'],
                        $c['descripcion'],
                        $c['causa'],
                        $c['impacto'],
                        $c['probabilidad'],
                        $c['nivel'],
                        'automatico',
                        $c['regla'],
                        'identificado',
                    ]
                );
                historial(
                    'detectar_riesgo',
                    $c['requerimiento_id'],
                    'riesgo',
                    null,
                    $c['titulo'],
                    $c['descripcion'],
                    'sistema',
                    $this->proyectoId
                );
                $creados++;
            }
            $pdo->commit();
            return $creados;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
