<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/gemini.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_json(['ok' => false, 'error' => 'Method not allowed'], 405);
}

api_rate_limit('chat', 30, 60);

$input = api_input();
$sessionId = trim((string) ($input['session_id'] ?? ''));
$message = trim((string) ($input['message'] ?? ''));
$languageMode = trim((string) ($input['language'] ?? 'auto'));
if (!in_array($languageMode, ['auto', 'bn', 'en'], true)) {
    $languageMode = 'auto';
}
$serviceContext = trim((string) ($input['service_context'] ?? ''));

if ($sessionId === '' || !preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $sessionId)) {
    $sessionId = bin2hex(random_bytes(16));
}

if ($message === '' || mb_strlen($message) > 2000) {
    api_json(['ok' => false, 'error' => 'Message is required and must be under 2000 characters.'], 422);
}

try {
    $pdo = chatbot_db();
    $cbSettings = chatbot_get_settings($pdo);
    if (($cbSettings['chatbot_enabled'] ?? '1') === '0') {
        api_json(['ok' => false, 'error' => 'Chatbot is currently disabled.'], 403);
    }
    $pdo->prepare('INSERT IGNORE INTO chat_sessions (id, visitor_ip) VALUES (?, ?)')->execute([$sessionId, $_SERVER['REMOTE_ADDR'] ?? null]);

    $histStmt = $pdo->prepare('SELECT sender, message FROM chat_messages WHERE session_id = ? ORDER BY id DESC LIMIT 10');
    $histStmt->execute([$sessionId]);
    $history = array_reverse($histStmt->fetchAll());

    $pdo->prepare('INSERT INTO chat_messages (session_id, sender, message) VALUES (?, ?, ?)')->execute([$sessionId, 'user', $message]);

    // Auto-extract phone or email from chat message into chatbot_leads
    $foundEmail = preg_match('/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/', $message, $em) ? $em[0] : '';
    $foundPhone = preg_match('/(?:\+?880|0)1[3-9]\d{8}/', preg_replace('/[\s\-]+/', '', $message), $ph) ? $ph[0] : '';
    if ($foundEmail !== '' || $foundPhone !== '') {
        try {
            $chk = $pdo->prepare('SELECT id, phone, email FROM customer_leads WHERE session_id = ? ORDER BY id DESC LIMIT 1');
            $chk->execute([$sessionId]);
            $existing = $chk->fetch();
            if ($existing) {
                $pdo->prepare('UPDATE customer_leads SET phone = COALESCE(NULLIF(?, ""), phone), email = COALESCE(NULLIF(?, ""), email) WHERE id = ?')
                    ->execute([$foundPhone, $foundEmail, $existing['id']]);
            } else {
                $inferredService = $serviceContext;
                if ($inferredService === '') {
                    $allText = strtolower($message . ' ' . implode(' ', array_column($history, 'message')));
                    if (preg_match('/network|wifi|router|lan|wan/', $allText)) $inferredService = 'Network Setup & Configuration';
                    elseif (preg_match('/cctv|camera|nvr|dvr|security/', $allText)) $inferredService = 'CCTV & Security Systems';
                    elseif (preg_match('/server|aws|azure|active directory/', $allText)) $inferredService = 'Server Configuration';
                    elseif (preg_match('/website|app|erp|software|web/', $allText)) $inferredService = 'Website & Mobile App Development';
                    elseif (preg_match('/cloud|backup|microsoft 365|workspace/', $allText)) $inferredService = 'Cloud & Data Backup';
                    elseif (preg_match('/it support|helpdesk|amc|computer|pc/', $allText)) $inferredService = 'IT Support & Helpdesk';
                    else $inferredService = 'General Inquiry';
                }
                $pdo->prepare('INSERT INTO customer_leads (session_id, full_name, phone, email, required_service, message, status) VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$sessionId, 'Chat Visitor', $foundPhone, $foundEmail, $inferredService, 'Auto-captured from chat: ' . mb_substr($message, 0, 200), 'New']);
            }
        } catch (Throwable $e) {
        }
    }

    $targetLang = ($languageMode === 'bn' || $languageMode === 'en')
        ? $languageMode
        : chatbot_detect_language($message);

    // Check 10-message session cap
    $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM chat_messages WHERE session_id = ? AND sender = 'user'");
    $cntStmt->execute([$sessionId]);
    $userMsgCount = (int) $cntStmt->fetchColumn();
    if ($userMsgCount > 10) {
        $handoff = $targetLang === 'bn'
            ? "আরও বিস্তারিত জানার জন্য অনুগ্রহ করে আমাদের এক্সপার্টের সাথে +880 1620-903488 নম্বরে অথবা নিচের WhatsApp বাটনে যোগাযোগ করুন।"
            : "For more details, please contact our expert at +880 1620-903488 or use the WhatsApp button below.";
        $pdo->prepare('INSERT INTO chat_messages (session_id, sender, message) VALUES (?, ?, ?)')->execute([$sessionId, 'assistant', $handoff]);
        api_json(['ok' => true, 'session_id' => $sessionId, 'reply' => $handoff, 'detected_language' => $targetLang, 'source' => 'handoff']);
    }

    // Check local FAQ / Knowledge Base first (zero Gemini API call)
    $localReply = chatbot_match_local_faq($message, $targetLang);
    if ($localReply !== null) {
        $pdo->prepare('INSERT INTO chat_messages (session_id, sender, message) VALUES (?, ?, ?)')->execute([$sessionId, 'assistant', $localReply]);
        api_json(['ok' => true, 'session_id' => $sessionId, 'reply' => $localReply, 'detected_language' => $targetLang, 'source' => 'local_faq']);
    }

    $ai = chatbot_generate_ai_reply($pdo, $sessionId, $message, $history, [
        'language' => $targetLang,
        'service_context' => $serviceContext,
    ]);
    if (!$ai['ok']) {
        api_json(['ok' => false, 'session_id' => $sessionId, 'error' => $ai['error'], 'code' => $ai['code'] ?? 'AI_ERROR'], 503);
    }

    $pdo->prepare('INSERT INTO chat_messages (session_id, sender, message) VALUES (?, ?, ?)')->execute([$sessionId, 'assistant', $ai['reply']]);

    api_json(['ok' => true, 'session_id' => $sessionId, 'reply' => $ai['reply'], 'detected_language' => $targetLang]);
} catch (Throwable $e) {
    api_json(['ok' => false, 'error' => 'Chat service error.'], 500);
}
