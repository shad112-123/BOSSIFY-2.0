<?php
/**
 * Cliente de Groq (API compatible con OpenAI) con function calling.
 * Configuración: config/ai_config.php → GROQ_API_KEY, GROQ_MODEL, GROQ_ENDPOINT, GROQ_TIMEOUT.
 */
final class LlmClient
{
    public function __construct(
        private string $apiKey = GROQ_API_KEY,
        private string $model = GROQ_MODEL,
        private string $endpoint = GROQ_ENDPOINT,
        private int $timeout = GROQ_TIMEOUT,
    ) {}

    /** true si hay API key configurada (si no, se usa el modo sin conexión). */
    public function disponible(): bool
    {
        return trim($this->apiKey) !== '' && trim($this->model) !== '' && function_exists('curl_init');
    }

    public function modelo(): string
    {
        return $this->model;
    }

    /**
     * Una vuelta de chat. Devuelve el "message" de la primera opción:
     *   ['role' => 'assistant', 'content' => ?string, 'tool_calls' => ?array]
     * Lanza RuntimeException si la API falla (red, HTTP != 200, respuesta inválida).
     */
    public function chat(array $messages, array $tools = []): array
    {
        try {
            return $this->enviar($messages, $tools);
        } catch (GroqRateLimit $e) {
            // Límite por minuto: si Groq pide esperar poco, se reintenta una sola vez
            if ($e->esperaSegundos > 0 && $e->esperaSegundos <= 6) {
                usleep((int)(($e->esperaSegundos + 0.3) * 1_000_000));
                return $this->enviar($messages, $tools);
            }
            throw $e;
        }
    }

    private function enviar(array $messages, array $tools): array
    {
        $body = [
            'model'       => $this->model,
            'messages'    => $messages,
            'temperature' => 0.2,
            // La cuenta gratuita de Groq limita los tokens por minuto y cuenta max_tokens en cada pedido
            'max_tokens'  => 700,
        ];
        if (str_starts_with($this->model, 'openai/gpt-oss')) {
            $body['reasoning_effort'] = 'low';   // menos tokens de razonamiento, respuesta más rápida
        }
        if ($tools) {
            $body['tools'] = $tools;
            $body['tool_choice'] = 'auto';
        }

        $ch = curl_init($this->endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => max(5, min($this->timeout, 90)),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey,
            ],
            CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
        ]);
        $raw  = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('No se pudo conectar con Groq: ' . $err);
        }
        $json = json_decode((string)$raw, true);
        if ($http === 429) {
            $msg = is_array($json) ? (string)($json['error']['message'] ?? '') : '';
            $espera = preg_match('/try again in ([\d.]+)(ms|s)/', $msg, $m) ? ((float)$m[1] / ($m[2] === 'ms' ? 1000 : 1)) : 0.0;
            throw new GroqRateLimit('Groq: límite de uso por minuto alcanzado.', $espera);
        }
        if ($http !== 200) {
            $msg = is_array($json) ? ($json['error']['message'] ?? '') : '';
            throw new RuntimeException("Groq respondió HTTP $http" . ($msg !== '' ? ": $msg" : ''));
        }
        $msg = $json['choices'][0]['message'] ?? null;
        if (!is_array($msg)) {
            throw new RuntimeException('Respuesta de Groq sin mensaje.');
        }
        return $msg;
    }
}

/** Groq respondió 429 (límite de tokens o pedidos por minuto). */
final class GroqRateLimit extends RuntimeException
{
    public function __construct(string $mensaje, public readonly float $esperaSegundos = 0.0)
    {
        parent::__construct($mensaje);
    }
}
