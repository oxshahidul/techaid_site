<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_json(['ok' => false, 'error' => 'Method not allowed'], 405);
}

$input = api_input();
$sessionId = trim((string) ($input['session_id'] ?? ''));
if ($sessionId === '' || !preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $sessionId)) {
    $sessionId = bin2hex(random_bytes(16));
}

try {
    $pdo = chatbot_db();
    $action = trim((string) ($input['action'] ?? 'init'));

    if ($action === 'clear') {
        $del = $pdo->prepare('DELETE FROM chat_messages WHERE session_id = ?');
        $del->execute([$sessionId]);
        api_json(['ok' => true, 'session_id' => $sessionId, 'history' => []]);
    }

    $stmt = $pdo->prepare('INSERT IGNORE INTO chat_sessions (id, visitor_ip) VALUES (?, ?)');
    $stmt->execute([$sessionId, $_SERVER['REMOTE_ADDR'] ?? null]);

    $settings = chatbot_get_settings($pdo);
    $publicKeys = [
        'chatbot_enabled', 'chatbot_name', 'chatbot_subtitle',
        'welcome_popup_enabled', 'welcome_popup_delay', 'welcome_popup_frequency',
        'welcome_title', 'welcome_message_en', 'welcome_message_bn',
        'welcome_show_services', 'welcome_show_language',
        'language_default_mode', 'language_auto_detect', 'language_manual_enabled',
        'whatsapp_enabled', 'whatsapp_number', 'whatsapp_label',
        'whatsapp_message_en', 'whatsapp_message_bn',
        'lead_collection_enabled', 'lead_require_consent',
    ];
    $publicSettings = [];
    foreach ($publicKeys as $k) {
        $publicSettings[$k] = $settings[$k] ?? '';
    }

    $limit = max(10, min(100, (int) ($settings['conversation_history_limit'] ?? 50)));
    $msgStmt = $pdo->prepare("SELECT sender, message, created_at FROM chat_messages WHERE session_id = ? ORDER BY id ASC LIMIT $limit");
    $msgStmt->execute([$sessionId]);
    api_json([
        'ok' => true,
        'session_id' => $sessionId,
        'history' => $msgStmt->fetchAll(),
        'settings' => $publicSettings,
    ]);
} catch (Throwable $e) {
    api_json(['ok' => false, 'error' => 'Could not initialize session.'], 500);
}
