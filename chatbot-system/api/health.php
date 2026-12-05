<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/helpers.php';

try {
    $pdo = chatbot_db();
    $pdo->query('SELECT 1');
    api_json(['ok' => true, 'status' => 'healthy', 'database' => 'connected']);
} catch (Throwable $e) {
    api_json(['ok' => false, 'status' => 'unhealthy', 'error' => 'Database connection failed.'], 500);
}
