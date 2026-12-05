<?php

declare(strict_types=1);

function chatbot_env(string $key, string $default = ''): string
{
    static $loaded = false;
    static $vars = [];

    if (!$loaded) {
        $loaded = true;
        $envFile = dirname(__DIR__) . '/.env';
        if (is_file($envFile)) {
            $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $vars[trim($k)] = trim($v, " \t\n\r\0\x0B\"'");
            }
        }
    }

    if (array_key_exists($key, $vars)) {
        return $vars[$key];
    }
    $sys = getenv($key);
    return $sys !== false ? (string) $sys : $default;
}
