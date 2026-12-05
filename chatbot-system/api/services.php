<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/helpers.php';

try {
    $pdo = chatbot_db();
    $services = $pdo->query('SELECT id, title, description, icon FROM services WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
    api_json(['ok' => true, 'services' => $services]);
} catch (Throwable $e) {
    api_json(['ok' => false, 'error' => 'Failed to load services.'], 500);
}
