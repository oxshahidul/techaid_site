<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

function api_json(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function api_input(): array
{
    $raw = file_get_contents('php://input');
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    return $_POST;
}

function api_rate_limit(string $bucket = 'chat', int $maxRequests = 30, int $windowSeconds = 60): void
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $dir = dirname(__DIR__) . '/logs/ratelimit';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $file = $dir . '/' . md5($bucket . '_' . $ip) . '.json';
    $now = time();
    $hits = [];

    if (is_file($file)) {
        $data = json_decode((string) file_get_contents($file), true);
        if (is_array($data)) {
            $hits = array_values(array_filter($data, static fn($t) => is_int($t) && ($now - $t) < $windowSeconds));
        }
    }

    if (count($hits) >= $maxRequests) {
        api_json(['ok' => false, 'error' => 'Too many requests. Please wait a moment and try again.'], 429);
    }

    $hits[] = $now;
    @file_put_contents($file, json_encode($hits));
}

function chatbot_detect_language(string $text): string
{
    if (preg_match('/[\x{0980}-\x{09FF}]/u', $text)) {
        return 'bn';
    }
    $lower = mb_strtolower($text, 'UTF-8');
    $banglishPattern = '/\b(amar|apnar|amader|apnader|ami|tumi|tumar|koto|lagbe|dorkar|chai|korte|korbo|korben|hobe|ache|achhe|nai|keno|kivabe|kemon|bhalo|valo|dhonnobad|assalamu|salam|jonno|jonyo|taka|naki|seta|eta|ota|ekta|duita|kothay|kokhon|bolen|bolun|parbo|parben|dekhen|dekhun|diye|niye|theke|sathe|shathe|khub|onek|chilo|thakbe|bangla)\b/i';
    if (preg_match($banglishPattern, $lower)) {
        return 'bn';
    }
    return 'en';
}

function chatbot_get_settings(PDO $pdo): array
{
    $defaults = [
        'chatbot_enabled' => '1',
        'chatbot_name' => 'TechAid AI Assistant',
        'chatbot_subtitle' => 'Your Intelligent IT Service Partner',
        'welcome_popup_enabled' => '1',
        'welcome_popup_delay' => '4',
        'welcome_popup_frequency' => 'once_per_session',
        'welcome_title' => 'TechAid AI Assistant',
        'welcome_message_en' => "Hello! Welcome to TechAid Technology.\nWe help businesses simplify their technology with reliable IT solutions.\nHow can we help you today?",
        'welcome_message_bn' => "স্বাগতম TechAid Technology-তে!\nআপনার ব্যবসার প্রযুক্তিগত প্রয়োজন সহজ করতে আমরা আছি আপনার পাশে।\nআপনার কী ধরনের IT Support বা Solution প্রয়োজন?",
        'welcome_show_services' => '1',
        'welcome_show_language' => '1',
        'language_default_mode' => 'auto',
        'language_auto_detect' => '1',
        'language_manual_enabled' => '1',
        'whatsapp_enabled' => '1',
        'whatsapp_number' => '8801620903488',
        'whatsapp_label' => 'Talk to us on WhatsApp',
        'whatsapp_message_en' => 'Hello TechAid Technology, I would like to know more about your IT services.',
        'whatsapp_message_bn' => 'আসসালামু আলাইকুম, আমি TechAid Technology-এর IT Services সম্পর্কে জানতে চাই।',
        'lead_collection_enabled' => '1',
        'lead_require_consent' => '1',
        'conversation_history_limit' => '50',
    ];
    try {
        $rows = $pdo->query('SELECT setting_key, setting_value FROM chatbot_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
        if (is_array($rows)) {
            return array_merge($defaults, $rows);
        }
    } catch (Throwable $e) {
    }
    return $defaults;
}
