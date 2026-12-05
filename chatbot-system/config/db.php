<?php

declare(strict_types=1);

require_once __DIR__ . '/env.php';

function chatbot_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = chatbot_env('DB_HOST', '127.0.0.1');
    $name = chatbot_env('DB_NAME', 'techaid');
    $user = chatbot_env('DB_USER', 'root');
    $pass = chatbot_env('DB_PASSWORD', '');

    $dsn = "mysql:host={$host};dbname={$name};charset=utf8mb4";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}
