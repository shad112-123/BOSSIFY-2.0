<?php
/**
 * Consultas de requerimientos. Todas filtran por proyecto y usan sentencias preparadas.
 */
final class RequerimientoRepo
{
    /** Estados que ya no cuentan como abiertos. */
    private const TERMINADOS = "('completado','cerrado')";

    public function __construct(private int $proyectoId) {}

    /**
     * Filtros del listado leídos de GET/POST. Solo acepta valores conocidos.
     * Lo usan el listado (index.php) y la exportación a Excel, para que ambos muestren lo mismo (RNF03).
     * $responsables: [id => nombre] válidos (responsables()).
     */
    public static function filtrosDesdeRequest(array $responsables): array
    {
        $estado      = input('estado');
        $prioridad   = input('prioridad');
        $responsable = input('responsable');
        $f = [
            'q'           => mb_substr(input('q'), 0, 100),
            'estado'      => isset(ESTADOS_REQ[$estado]) ? $estado : '',
            'prioridad'   => isset(PRIORIDADES[$prioridad]) ? $prioridad : '',
            'responsable' => $responsable === 'sin' || isset($responsables[$responsable]) ? $responsable : '',
            'abiertos'    => input('abiertos') === '1',
            'desde'       => valid_date(input('desde')),
            'hasta'       => valid_date(input('hasta')),
        ];
        if ($f['desde'] && $f['hasta'] && $f['desde'] > $f['hasta']) {
            [$f['desde'], $f['hasta']] = [$f['hasta'], $f['desde']];
        }
        return $f;
    }

    /**
     * Requerimientos del proyecto con el nombre del responsable, ordenados por código.
     * Filtros (todos opcionales): q, estado, prioridad, responsable (id o 'sin'),
     * abiertos, desde y hasta (sobre fecha_objetivo).
     */
    public function listar(array $f = []): array
    {
        $where  = ['r.proyecto_id = ?'];
        $params = [$this->proyectoId];

        if (!empty($f['q'])) {
            $like = '%' . addcslashes($f['q'], '\\%_') . '%';
            $where[] = '(r.codigo LIKE ? OR r.titulo LIKE ? OR r.descripcion LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        foreach (['estado', 'prioridad'] as $campo) {
            if (!empty($f[$campo])) {
                $where[] = "r.$campo = ?";
                $params[] = $f[$campo];
            }
        }
        if (($f['responsable'] ?? '') === 'sin') {
            $where[] = 'r.responsable_id IS NULL';
        } elseif (!empty($f['responsable'])) {
            $where[] = 'r.responsable_id = ?';
            $params[] = (int)$f['responsable'];
        }
        if (!empty($f['abiertos'])) {
            $where[] = 'r.estado NOT IN ' . self::TERMINADOS;
        }
        if (!empty($f['desde'])) {
            $where[] = 'r.fecha_objetivo >= ?';
            $params[] = $f['desde'];
        }
        if (!empty($f['hasta'])) {
            $where[] = 'r.fecha_objetivo <= ?';
            $params[] = $f['hasta'];
        }

        return db_all(
            "SELECT r.id, r.codigo, r.titulo, r.prioridad, r.estado, r.porcentaje_avance, r.fecha_objetivo,
                    CONCAT(u.nombres, ' ', u.apellidos) AS responsable,
                    (r.estado NOT IN " . self::TERMINADOS . " AND r.fecha_objetivo < CURDATE()) AS vencido
               FROM requerimientos r
               LEFT JOIN usuarios u ON u.id = r.responsable_id
              WHERE " . implode(' AND ', $where) . "
              ORDER BY r.codigo",
            $params
        );
    }

    /** Un requerimiento del proyecto, con responsable y creador; null si no existe. */
    public function buscar(int $id): ?array
    {
        return db_one(
            "SELECT r.*,
                    CONCAT(u.nombres, ' ', u.apellidos) AS responsable,
                    CONCAT(c.nombres, ' ', c.apellidos) AS creador,
                    (r.estado NOT IN " . self::TERMINADOS . " AND r.fecha_objetivo < CURDATE()) AS vencido
               FROM requerimientos r
               LEFT JOIN usuarios u ON u.id = r.responsable_id
               JOIN usuarios c ON c.id = r.creado_por
              WHERE r.id = ? AND r.proyecto_id = ?",
            [$id, $this->proyectoId]
        );
    }

    /** Avances del requerimiento, del más reciente al más antiguo. */
    public function avances(int $id): array
    {
        return db_all(
            "SELECT a.id, a.descripcion, a.porcentaje_anterior, a.porcentaje_nuevo, a.fecha_registro,
                    CONCAT(u.nombres, ' ', u.apellidos) AS usuario
               FROM avances a
               JOIN requerimientos r ON r.id = a.requerimiento_id
               JOIN usuarios u ON u.id = a.usuario_id
              WHERE a.requerimiento_id = ? AND r.proyecto_id = ?
              ORDER BY a.fecha_registro DESC, a.id DESC",
            [$id, $this->proyectoId]
        );
    }

    /**
     * Evidencias del requerimiento (con o sin avance), de la más reciente a la más antigua.
     * Vínculo requerimiento → avance → evidencias (RN01, RNF02).
     */
    public function evidencias(int $id): array
    {
        return db_all(
            "SELECT e.id, e.avance_id, e.nombre_archivo, e.tipo_archivo, e.mime_type, e.tamano_bytes, e.descripcion,
                    e.estado_validacion, e.creado_en, CONCAT(u.nombres, ' ', u.apellidos) AS usuario
               FROM evidencias e
               JOIN requerimientos r ON r.id = e.requerimiento_id
               JOIN usuarios u ON u.id = e.usuario_id
              WHERE e.requerimiento_id = ? AND r.proyecto_id = ?
              ORDER BY e.creado_en DESC, e.id DESC",
            [$id, $this->proyectoId]
        );
    }

    /** Riesgos del requerimiento: abiertos primero, luego por nivel (RF03, RN03: también los cerrados). */
    public function riesgos(int $id): array
    {
        return db_all(
            "SELECT ri.id, ri.titulo, ri.nivel, ri.probabilidad, ri.origen, ri.regla_detectada, ri.estado,
                    ri.medida_mitigacion, ri.fecha_identificacion, ri.fecha_cierre
               FROM riesgos ri JOIN requerimientos r ON r.id = ri.requerimiento_id
              WHERE ri.requerimiento_id = ? AND r.proyecto_id = ?
              ORDER BY (ri.estado IN ('mitigado','cerrado')), FIELD(ri.nivel,'critico','alto','medio','bajo'), ri.fecha_identificacion DESC",
            [$id, $this->proyectoId]
        );
    }

    /** Incidencias del requerimiento: abiertas primero. */
    public function incidencias(int $id): array
    {
        return db_all(
            "SELECT i.id, i.titulo, i.severidad, i.estado, i.creado_en, CONCAT(a.nombres, ' ', a.apellidos) AS asignado
               FROM incidencias i JOIN requerimientos r ON r.id = i.requerimiento_id
               LEFT JOIN usuarios a ON a.id = i.asignado_a
              WHERE i.requerimiento_id = ? AND r.proyecto_id = ?
              ORDER BY (i.estado IN ('resuelta','cerrada')), FIELD(i.severidad,'critica','alta','media','baja'), i.creado_en DESC",
            [$id, $this->proyectoId]
        );
    }

    /** Último cierre registrado (quién, cuándo y nota), para mostrarlo en el detalle (CA03). */
    public function cierre(int $id): ?array
    {
        return db_one(
            "SELECT h.fecha_registro, h.descripcion, CONCAT(u.nombres, ' ', u.apellidos) AS usuario
               FROM historial_cambios h LEFT JOIN usuarios u ON u.id = h.usuario_id
              WHERE h.requerimiento_id = ? AND h.proyecto_id = ?
                AND (h.accion = 'cerrar_requerimiento' OR (h.campo_modificado = 'estado' AND h.valor_nuevo = 'cerrado'))
              ORDER BY h.fecha_registro DESC, h.id DESC LIMIT 1",
            [$id, $this->proyectoId]
        );
    }

    /** Historial de cambios del requerimiento, del más reciente al más antiguo. */
    public function historial(int $id): array
    {
        return db_all(
            "SELECT h.accion, h.campo_modificado, h.valor_anterior, h.valor_nuevo, h.descripcion, h.fecha_registro,
                    CONCAT(u.nombres, ' ', u.apellidos) AS usuario
               FROM historial_cambios h
               LEFT JOIN usuarios u ON u.id = h.usuario_id
              WHERE h.requerimiento_id = ? AND h.proyecto_id = ?
              ORDER BY h.fecha_registro DESC, h.id DESC",
            [$id, $this->proyectoId]
        );
    }

    /** Técnicos activos del proyecto, a quienes se puede asignar: [id => nombre]. */
    public function tecnicos(): array
    {
        $rows = db_all(
            "SELECT u.id, CONCAT(u.nombres, ' ', u.apellidos) AS nombre
               FROM usuarios u
               JOIN roles ro ON ro.id = u.rol_id
               JOIN proyecto_usuarios pu ON pu.usuario_id = u.id
              WHERE pu.proyecto_id = ? AND ro.nombre = 'tecnico' AND u.estado = 'activo'
              ORDER BY nombre",
            [$this->proyectoId]
        );
        return array_column($rows, 'nombre', 'id');
    }

    /**
     * Inserta un requerimiento (pendiente, 0 %) con el siguiente código REQ-NNN del proyecto
     * y lo anota en el historial. Devuelve el id nuevo.
     */
    public function crear(array $d, int $creadoPor): int
    {
        $pdo = db();
        for ($intento = 1; ; $intento++) {
            $pdo->beginTransaction();
            try {
                $n = (int)db_value(
                    "SELECT COALESCE(MAX(CAST(SUBSTRING(codigo, 5) AS UNSIGNED)), 0) + 1
                       FROM requerimientos WHERE proyecto_id = ? AND codigo LIKE 'REQ-%'",
                    [$this->proyectoId]
                );
                $codigo = sprintf('REQ-%03d', $n);
                db_exec(
                    'INSERT INTO requerimientos
                        (proyecto_id, codigo, titulo, descripcion, criterios_aceptacion, prioridad,
                         responsable_id, creado_por, fecha_inicio, fecha_objetivo)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $this->proyectoId, $codigo, $d['titulo'], $d['descripcion'], $d['criterios'], $d['prioridad'],
                        $d['responsable_id'], $creadoPor, $d['fecha_inicio'], $d['fecha_objetivo'],
                    ]
                );
                $id = (int)$pdo->lastInsertId();
                historial('crear_requerimiento', $id, null, null, null,
                    "Se creó $codigo con prioridad {$d['prioridad']}", 'usuario', $this->proyectoId);
                $pdo->commit();
                return $id;
            } catch (PDOException $e) {
                $pdo->rollBack();
                // Si otra persona tomó el mismo código a la vez, se vuelve a calcular
                if ($e->getCode() !== '23000' || $intento >= 3) throw $e;
            }
        }
    }

    /**
     * Transiciones de estado permitidas para un usuario sobre un requerimiento.
     * Devuelve lista de claves destino (de ESTADOS_REQ).
     *
     * - Técnico responsable: pendiente → en_progreso, en_progreso ↔ bloqueado, en_progreso → en_revision.
     * - IBR: en_revision → completado (conformidad) o en_progreso (observado).
     *   (El cierre completado → cerrado se gestiona en su flujo con confirmación.)
     * - Administrador: cualquier estado distinto al actual, incluso reabrir uno cerrado.
     * - Gerencia: ninguno.
     */
    public static function transicionesPermitidas(array $req, ?string $rol, ?int $usuarioId): array
    {
        $estado = (string)($req['estado'] ?? '');

        if ($rol === 'administrador') {
            return array_values(array_filter(
                array_keys(ESTADOS_REQ),
                fn(string $e) => $e !== $estado
            ));
        }

        if ($rol === 'ibr') {
            return $estado === 'en_revision' ? ['completado', 'en_progreso'] : [];
        }

        if ($rol === 'tecnico') {
            $respId = $req['responsable_id'] !== null ? (int)$req['responsable_id'] : null;
            if ($respId === null || $usuarioId === null || $respId !== $usuarioId) {
                return [];
            }
            return match ($estado) {
                'pendiente'   => ['en_progreso'],
                'en_progreso' => ['en_revision', 'bloqueado'],
                'bloqueado'   => ['en_progreso'],
                default       => [],
            };
        }

        return [];
    }

    /** Solo administrador puede editar un requerimiento cerrado; en los demás estados, también IBR. */
    public static function puedeEditar(array $req, ?string $rol): bool
    {
        if (!in_array($rol, ['administrador', 'ibr'], true)) {
            return false;
        }
        return ($req['estado'] ?? '') !== 'cerrado' || $rol === 'administrador';
    }

    /** Solo el administrador puede asignar o cambiar el responsable. */
    public static function puedeAsignar(?string $rol): bool
    {
        return $rol === 'administrador';
    }

    /** Solo administrador e IBR pueden cerrar un requerimiento, y únicamente desde Completado. */
    public static function puedeCerrar(array $req, ?string $rol): bool
    {
        return in_array($rol, ['administrador', 'ibr'], true)
            && ($req['estado'] ?? '') === 'completado';
    }

    /**
     * Actualiza datos, prioridad y (solo si $conResponsable) responsable_id de un requerimiento,
     * registrando cada campo modificado en el historial. Devuelve true si hubo cambios.
     */
    public function actualizar(int $id, array $d, bool $conResponsable, array $actual, array $tecnicos = []): bool
    {
        $cambios = [];
        $sets    = [];
        $params  = [];

        $camposTexto = [
            'titulo'               => [$d['titulo'], 'Actualizó el título', true],
            'descripcion'          => [$d['descripcion'], 'Actualizó la descripción', false],
            'criterios_aceptacion' => [$d['criterios'], 'Actualizó los criterios de aceptación', false],
            'fecha_inicio'         => [$d['fecha_inicio'], 'Actualizó la fecha de inicio', true],
            'fecha_objetivo'       => [$d['fecha_objetivo'], 'Actualizó la fecha objetivo', true],
        ];

        foreach ($camposTexto as $col => [$nuevo, $desc, $guardarValores]) {
            $ant = $actual[$col] ?? null;
            $antNorm = $ant === '' ? null : $ant;
            if ($nuevo !== $antNorm) {
                $sets[]   = "$col = ?";
                $params[] = $nuevo;
                $cambios[] = [
                    'editar_requerimiento',
                    $col,
                    $guardarValores ? $antNorm : null,
                    $guardarValores ? $nuevo : null,
                    $desc,
                ];
            }
        }

        if ($d['prioridad'] !== $actual['prioridad']) {
            $sets[]   = 'prioridad = ?';
            $params[] = $d['prioridad'];
            $cambios[] = [
                'cambiar_prioridad',
                'prioridad',
                $actual['prioridad'],
                $d['prioridad'],
                "Prioridad actualizada en {$actual['codigo']}",
            ];
        }

        if ($conResponsable) {
            $antResp = $actual['responsable_id'] !== null ? (int)$actual['responsable_id'] : null;
            $nvoResp = $d['responsable_id'] !== null ? (int)$d['responsable_id'] : null;
            if ($nvoResp !== $antResp) {
                $sets[]   = 'responsable_id = ?';
                $params[] = $nvoResp;
                $antNombre = $actual['responsable'] ?: 'Sin asignar';
                $nvoNombre = $nvoResp !== null ? ($tecnicos[$nvoResp] ?? 'Sin asignar') : 'Sin asignar';
                $cambios[] = [
                    'asignar_responsable',
                    'responsable',
                    $antNombre,
                    $nvoNombre,
                    $nvoResp !== null ? "Asignado a $nvoNombre" : 'Se quitó el responsable asignado',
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
                'UPDATE requerimientos SET ' . implode(', ', $sets) . ' WHERE id = ? AND proyecto_id = ?',
                $params
            );
            foreach ($cambios as [$accion, $campo, $vAnt, $vNvo, $desc]) {
                historial($accion, $id, $campo, $vAnt, $vNvo, $desc, 'usuario', $this->proyectoId);
            }
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Asigna o quita el técnico responsable y lo registra en el historial. Devuelve true si cambió. */
    public function asignarResponsable(int $id, ?int $responsableId, array $actual, array $tecnicos): bool
    {
        $antResp = $actual['responsable_id'] !== null ? (int)$actual['responsable_id'] : null;
        if ($responsableId === $antResp) {
            return false;
        }

        $antNombre = $actual['responsable'] ?: 'Sin asignar';
        $nvoNombre = $responsableId !== null ? ($tecnicos[$responsableId] ?? 'Sin asignar') : 'Sin asignar';
        $desc      = $responsableId !== null ? "Asignado a $nvoNombre" : 'Se quitó el responsable asignado';

        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec(
                'UPDATE requerimientos SET responsable_id = ? WHERE id = ? AND proyecto_id = ?',
                [$responsableId, $id, $this->proyectoId]
            );
            historial('asignar_responsable', $id, 'responsable', $antNombre, $nvoNombre, $desc, 'usuario', $this->proyectoId);
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Cambia el estado de un requerimiento y registra el cambio en el historial.
     * - Al pasar a completado: rellena fecha_completado y fija porcentaje_avance en 100 %.
     * - Al pasar a cerrado: rellena fecha_cierre y usa la acción cerrar_requerimiento.
     * - Al reabrir desde cerrado/completado: limpia las fechas correspondientes sin alterar el avance.
     */
    public function cambiarEstado(int $id, string $nuevoEstado, ?string $motivo, array $actual): void
    {
        $estadoAnterior = (string)$actual['estado'];
        $sets   = ['estado = ?'];
        $params = [$nuevoEstado];

        $notaBase = null;

        if ($nuevoEstado === 'completado') {
            $sets[] = $estadoAnterior === 'cerrado'
                ? 'fecha_completado = COALESCE(fecha_completado, NOW())'
                : 'fecha_completado = NOW()';
            $sets[] = 'fecha_cierre = NULL';
            if ((float)$actual['porcentaje_avance'] < 100.0) {
                $sets[] = 'porcentaje_avance = 100.00';
                $notaBase = $estadoAnterior === 'en_revision'
                    ? 'Conformidad registrada (avance fijado en 100 %).'
                    : 'Marcado como completado (avance fijado en 100 %).';
            } elseif ($estadoAnterior === 'en_revision') {
                $notaBase = 'Conformidad registrada.';
            } elseif ($estadoAnterior === 'cerrado') {
                $notaBase = 'Requerimiento reabierto como completado.';
            }
        } elseif ($nuevoEstado === 'cerrado') {
            $sets[] = 'fecha_cierre = NOW()';
        } else {
            // Estado abierto: si venía de cerrado o completado, limpiar fechas de término
            if ($estadoAnterior === 'cerrado') {
                $sets[] = 'fecha_cierre = NULL';
                $sets[] = 'fecha_completado = NULL';
                $notaBase = 'Requerimiento reabierto.';
            } elseif ($estadoAnterior === 'completado') {
                $sets[] = 'fecha_completado = NULL';
            }
        }

        $motivoLimpio = trim((string)$motivo);
        if ($motivoLimpio !== '' && $notaBase !== null) {
            $descripcion = $notaBase . ' ' . $motivoLimpio;
        } elseif ($motivoLimpio !== '') {
            $descripcion = $motivoLimpio;
        } else {
            $descripcion = $notaBase;
        }

        $accion   = $nuevoEstado === 'cerrado' ? 'cerrar_requerimiento' : 'cambiar_estado';
        $params[] = $id;
        $params[] = $this->proyectoId;

        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec(
                'UPDATE requerimientos SET ' . implode(', ', $sets) . ' WHERE id = ? AND proyecto_id = ?',
                $params
            );
            historial($accion, $id, 'estado', $estadoAnterior, $nuevoEstado, $descripcion, 'usuario', $this->proyectoId);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Cierra un requerimiento desde Completado: fija fecha_cierre y registra cerrar_requerimiento.
     */
    public function cerrar(int $id, ?string $observacion, array $actual): void
    {
        $nota = trim((string)$observacion);
        if ($nota === '') {
            $nota = 'Requerimiento validado y cerrado.';
        }
        $this->cambiarEstado($id, 'cerrado', $nota, $actual);
    }

    /** Personas con al menos un requerimiento asignado en el proyecto: [id => nombre]. */
    public function responsables(): array
    {
        $rows = db_all(
            "SELECT DISTINCT u.id, CONCAT(u.nombres, ' ', u.apellidos) AS nombre
               FROM requerimientos r JOIN usuarios u ON u.id = r.responsable_id
              WHERE r.proyecto_id = ?
              ORDER BY nombre",
            [$this->proyectoId]
        );
        return array_column($rows, 'nombre', 'id');
    }
}
