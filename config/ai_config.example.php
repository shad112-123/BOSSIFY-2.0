<?php
declare(strict_types=1);

/*
 * Obtén la clave desde Groq Console y colócala aquí temporalmente
 * para desarrollo local. No subas este archivo a Git ni lo publiques.
 * En producción utiliza una variable de entorno GROQ_API_KEY.
 */
define('GROQ_API_KEY', getenv('GROQ_API_KEY') ?: '');
define('GROQ_MODEL', 'openai/gpt-oss-20b');
define('GROQ_ENDPOINT', 'https://api.groq.com/openai/v1/chat/completions');
define('GROQ_TIMEOUT', 60);
