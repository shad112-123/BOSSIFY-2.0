<?php
/**
 * Orquesta una pregunta al BOSS Copilot:
 *   1. valida largo y frecuencia, guarda el mensaje del usuario
 *   2. con Groq: hasta 5 vueltas de function calling sobre Tools.php
 *      sin API key o si Groq falla: Fallback.php con las mismas herramientas
 *   3. guarda la respuesta, cada herramienta (mensajes_ia rol herramienta + acciones_ia)
 *      y las referencias a los requerimientos citados
 */
require_once __DIR__ . '/CopilotRepo.php';
require_once __DIR__ . '/Tools.php';
require_once __DIR__ . '/LlmClient.php';
require_once __DIR__ . '/Fallback.php';

final class CopilotLimitException extends RuntimeException {}

final class CopilotService
{
    public const MAX_CARACTERES = 1000;
    public const MAX_POR_MINUTO = 8;
    private const MAX_VUELTAS = 5;

    private CopilotRepo $repo;
    private CopilotTools $tools;
    private LlmClient $llm;

    /** Herramientas usadas en la pregunta actual y requerimientos devueltos. */
    private array $usadas = [];
    private array $tarjetas = [];

    public function __construct(private int $proyectoId, private int $usuarioId, ?LlmClient $llm = null)
    {
        $this->repo  = new CopilotRepo($proyectoId, $usuarioId);
        $this->tools = new CopilotTools($proyectoId);
        $this->llm   = $llm ?? new LlmClient();
    }

    public function repo(): CopilotRepo
    {
        return $this->repo;
    }

    public function enLinea(): bool
    {
        return $this->llm->disponible();
    }

    /**
     * Responde una pregunta. $contexto: código de requerimiento que el usuario está viendo (opcional).
     * Devuelve ['conversacion' => [...], 'mensaje' => [...]] listo para la interfaz.
     */
    public function preguntar(?int $conversacionId, string $texto, ?string $contexto = null): array
    {
        $texto = trim(preg_replace('/\s+/u', ' ', $texto));
        if ($texto === '') {
            throw new InvalidArgumentException('Escribe una pregunta.');
        }
        if (mb_strlen($texto) > self::MAX_CARACTERES) {
            throw new InvalidArgumentException('La pregunta es muy larga (máximo ' . self::MAX_CARACTERES . ' caracteres).');
        }
        if ($this->repo->preguntasRecientes(60) >= self::MAX_POR_MINUTO) {
            throw new CopilotLimitException('Hiciste muchas preguntas seguidas. Espera un minuto e inténtalo de nuevo.');
        }

        $ctx = $contexto ? $this->contexto($contexto) : null;

        // Conversación (nueva o existente del mismo usuario y proyecto)
        if ($conversacionId) {
            $conv = $this->repo->conversacion($conversacionId);
            if (!$conv) throw new InvalidArgumentException('La conversación no existe.');
        } else {
            $titulo = ($ctx ? $ctx['codigo'] . ' · ' : '') . $texto;
            $conversacionId = $this->repo->crearConversacion(mb_strimwidth($titulo, 0, 70, '…'));
            $conv = $this->repo->conversacion($conversacionId);
        }

        $historial = $this->repo->historialParaModelo($conversacionId, 10);
        $this->repo->guardarMensaje($conversacionId, 'usuario', $texto, $ctx ? ['contexto' => $ctx['codigo']] : null);

        $this->usadas = [];
        $this->tarjetas = [];
        $modo = 'groq';
        $aviso = null;

        if ($this->llm->disponible()) {
            try {
                $respuesta = $this->conGroq($conversacionId, $historial, $texto, $ctx);
            } catch (Throwable $e) {
                error_log('BOSSIFY copilot Groq: ' . $e->getMessage());
                $modo = 'offline';
                $aviso = $e instanceof GroqRateLimit
                    ? 'Groq alcanzó su límite de uso por minuto; contesté en modo sin conexión.'
                    : 'Groq no respondió; contesté en modo sin conexión.';
                $this->usadas = [];
                $this->tarjetas = [];
                $respuesta = $this->sinConexion($conversacionId, $texto, $ctx);
            }
        } else {
            $modo = 'offline';
            $aviso = 'Modo sin conexión: no hay API key de Groq configurada.';
            $respuesta = $this->sinConexion($conversacionId, $texto, $ctx);
        }

        // Los modelos a veces escriben "REQ‑004" con guiones tipográficos: se normalizan para enlazar y verificar
        $respuesta = preg_replace('/\bREQ[\x{2010}-\x{2015}\x{2212}\x{FE63}\x{FF0D}](\d)/u', 'REQ-$1', $respuesta);

        // Requerimientos a mostrar: los citados en la respuesta (si cita alguno), si no todos los devueltos
        $citados = $this->codigosEn($respuesta);
        $tarjetas = array_values($this->tarjetas);
        if ($modo === 'groq' && $citados) {
            $tarjetas = array_values(array_filter($tarjetas, fn($t) => in_array($t['codigo'], $citados, true)));
        }
        $conocidos = array_column(array_values($this->tarjetas), 'codigo');
        $noVerificados = array_values(array_diff($citados, $conocidos));

        $referencias = [
            'modo' => $modo,
            'aviso' => $aviso,
            'modelo' => $modo === 'groq' ? $this->llm->modelo() : null,
            'herramientas' => $this->usadas,
            'requerimientos' => array_slice($tarjetas, 0, 40),
            'codigos_citados' => $citados,
            'codigos_no_verificados' => $noVerificados,
        ];
        $id = $this->repo->guardarMensaje($conversacionId, 'asistente', $respuesta, $referencias);
        $this->repo->tocar($conversacionId);

        return [
            'conversacion' => ['id' => $conversacionId, 'titulo' => $conv['titulo']],
            'mensaje' => ['id' => $id, 'rol' => 'asistente', 'contenido' => $respuesta, 'referencias' => $referencias, 'fecha_envio' => date('Y-m-d H:i:s')],
        ];
    }

    // =====================================================================
    // Groq con function calling
    // =====================================================================

    private function conGroq(int $convId, array $historial, string $texto, ?array $ctx): string
    {
        $messages = [['role' => 'system', 'content' => $this->systemPrompt($ctx)]];
        foreach ($historial as $h) {
            $messages[] = ['role' => $h['rol'] === 'usuario' ? 'user' : 'assistant', 'content' => mb_substr($h['contenido'], 0, 2000)];
        }
        $messages[] = ['role' => 'user', 'content' => $texto];
        $defs = $this->tools->definiciones();

        for ($vuelta = 1; $vuelta <= self::MAX_VUELTAS; $vuelta++) {
            $msg = $this->llm->chat($messages, $defs);
            $calls = $msg['tool_calls'] ?? [];

            if (!$calls) {
                $contenido = trim((string)($msg['content'] ?? ''));
                if ($contenido === '') throw new RuntimeException('Groq devolvió una respuesta vacía.');
                return $contenido;
            }

            $messages[] = ['role' => 'assistant', 'content' => (string)($msg['content'] ?? ''), 'tool_calls' => $calls];
            foreach ($calls as $call) {
                $nombre = (string)($call['function']['name'] ?? '');
                $args = json_decode((string)($call['function']['arguments'] ?? '{}'), true);
                $res = $this->ejecutar($convId, $nombre, is_array($args) ? $args : []);
                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => (string)($call['id'] ?? ''),
                    'content' => json_encode(['ok' => $res['ok'], 'resumen' => $res['resumen'], 'datos' => $res['datos']], JSON_UNESCAPED_UNICODE),
                ];
            }
        }

        // Se agotaron las vueltas: pedir la respuesta final sin más herramientas
        $messages[] = ['role' => 'system', 'content' => 'Ya no puedes usar más herramientas. Responde ahora solo con los datos obtenidos.'];
        $msg = $this->llm->chat($messages);
        $contenido = trim((string)($msg['content'] ?? ''));
        if ($contenido === '') throw new RuntimeException('Groq no dio respuesta final.');
        return $contenido;
    }

    private function systemPrompt(?array $ctx): string
    {
        $p = db_one('SELECT nombre, codigo, cliente FROM proyectos WHERE id = ?', [$this->proyectoId]) ?? [];
        $u = user();
        $dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        $estados = implode(', ', array_map(fn($k, $v) => "$k = $v[0]", array_keys(ESTADOS_REQ), ESTADOS_REQ));

        $s = "Eres BOSS Copilot, analista del proyecto {$p['nombre']} (código {$p['codigo']}, cliente {$p['cliente']}) dentro de BOSSIFY, "
           . "el sistema de trazabilidad de Waytech Perú.\n"
           . 'Hoy es ' . $dias[(int)date('w')] . ' ' . date('d/m/Y') . ' (' . date('Y-m-d') . ").\n"
           . 'Usuario: ' . ($u['nombre'] ?? '') . ', rol ' . (ROLES_LABEL[$u['rol'] ?? ''] ?? ($u['rol'] ?? '')) . ".\n\n"
           . "REGLAS OBLIGATORIAS:\n"
           . "1. Usa SIEMPRE las herramientas para obtener datos. Responde SOLO con lo que devuelvan en esta conversación.\n"
           . "2. PROHIBIDO inventar requerimientos, códigos, porcentajes, fechas, nombres, cantidades o avances. Si un dato no está en el resultado, di que no lo tienes.\n"
           . "3. Si una herramienta devuelve total 0, una lista vacía o un mensaje de 'no existe', dilo claramente (por ejemplo: \"No hay evidencias registradas para REQ-004\").\n"
           . "4. Cita siempre el código exacto de cada requerimiento que menciones (formato REQ-004).\n"
           . "5. Responde en español, breve y directo (máximo unas 150 palabras, salvo informes). Usa markdown simple: **negritas**, listas con '-' y tablas. Sin HTML, sin encabezados '#', sin enlaces.\n"
           . "6. Muestra estados y prioridades en español: $estados.\n"
           . "7. Solo consultas: no puedes crear, modificar ni borrar nada. Si te lo piden, explica que eso se hace en las pantallas de BOSSIFY.\n"
           . "8. Si la pregunta no tiene que ver con el proyecto, responde amablemente que solo puedes ayudar con el seguimiento de {$p['codigo']}.\n"
           . "9. \"Pendientes\" sin más detalle = requerimientos abiertos (solo_abiertos=true). \"Esta semana\" = últimos 7 días.";

        if ($ctx) {
            $s .= "\n\nCONTEXTO: el usuario está viendo el requerimiento {$ctx['codigo']} (\"{$ctx['titulo']}\"). "
                . "Si dice \"este\", \"su\" o \"sus\", se refiere a {$ctx['codigo']}.";
        }
        return $s;
    }

    // =====================================================================
    // Modo sin conexión
    // =====================================================================

    private function sinConexion(int $convId, string $texto, ?array $ctx): string
    {
        $fb = new CopilotFallback($this->tools, $this->proyectoId);
        $plan = $fb->plan($texto, $ctx['codigo'] ?? null);
        if (!$plan) {
            return $fb->ayuda();
        }
        [$nombre, $args] = $plan;
        $res = $this->ejecutar($convId, $nombre, $args);
        return $fb->responder($nombre, $res);
    }

    // =====================================================================
    // Apoyo
    // =====================================================================

    /** Ejecuta y registra una herramienta (mensajes_ia rol herramienta + acciones_ia). */
    private function ejecutar(int $convId, string $nombre, array $args): array
    {
        $res = $this->tools->ejecutar($nombre, $args);

        $msgId = $this->repo->guardarMensaje(
            $convId,
            'herramienta',
            json_encode(['herramienta' => $nombre, 'parametros' => $args, 'ok' => $res['ok'], 'resumen' => $res['resumen'], 'datos' => $res['datos']], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
            ['herramienta' => $nombre, 'requerimientos' => array_column($res['reqs'], 'codigo')]
        );
        $this->repo->guardarAccion($msgId, $nombre, $args, ['resumen' => $res['resumen'], 'datos' => $res['datos']], $res['ok'] ? 'ejecutada' : 'error');

        [, $etiqueta, $icono] = CopilotTools::META[$nombre] ?? [null, $nombre, 'bi-tools'];
        $this->usadas[] = ['nombre' => $nombre, 'etiqueta' => $etiqueta, 'icono' => $icono, 'ok' => $res['ok'], 'resumen' => $res['resumen']];
        foreach ($res['reqs'] as $t) {
            $this->tarjetas[$t['codigo']] = $t;
        }
        return $res;
    }

    /** Datos mínimos del requerimiento de contexto (solo si es del proyecto activo). */
    private function contexto(string $codigo): ?array
    {
        $c = CopilotTools::normalizarCodigo($codigo);
        return $c ? db_one('SELECT id, codigo, titulo FROM requerimientos WHERE proyecto_id = ? AND codigo = ?', [$this->proyectoId, $c]) : null;
    }

    /** Códigos REQ-xxx mencionados en un texto, sin duplicados. */
    private function codigosEn(string $texto): array
    {
        preg_match_all('/\bREQ-\d{3,4}\b/', $texto, $m);
        return array_values(array_unique($m[0]));
    }
}
