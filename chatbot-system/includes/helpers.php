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

function chatbot_match_local_faq(string $message, string $lang): ?string
{
    $text = mb_strtolower(trim($message), 'UTF-8');
    $isBn = ($lang === 'bn');

    // 1. Greeting
    if (preg_match('/^(hi|hello|hey|assalamu|salam|হ্যালো|হাই|সালাম|আসসালামু)/iu', $text) && mb_strlen($text, 'UTF-8') < 30) {
        return $isBn
            ? "স্বাগতম TechAid Technology-তে! আমি কীভাবে আপনাকে সাহায্য করতে পারি? আমাদের সার্ভিস বা এক্সপার্টের সাথে কথা বলতে চাইলে জানাতে পারেন।"
            : "Hello! Welcome to TechAid Technology. How can I assist you today? Feel free to ask about our IT services or connect with an expert.";
    }

    // 2. Office Address / Location
    if (preg_match('/(address|location|office|kothay|where|ঠিকানা|অফিস|কোথায়)/iu', $text)) {
        return $isBn
            ? "আমাদের অফিস: House 33, Road 5, Nikunja 2, Khilkhet 1229, Dhaka। সরাসরি কথা বলতে কল করুন +880 1620-903488 নম্বরে।"
            : "Our office is located at House 33, Road 5, Nikunja 2, Khilkhet 1229, Dhaka. You can reach us at +880 1620-903488.";
    }

    // 3. Contact / Phone / Email / WhatsApp
    if (preg_match('/(phone|number|contact|email|whatsapp|call|যোগাযোগ|নম্বর|ফোন|ইমেইল)/iu', $text) && !preg_match('/(01[3-9]\d{8}|@)/', $text)) {
        return $isBn
            ? "আমাদের সাথে যোগাযোগ করতে কল করুন +880 1620-903488 নম্বরে অথবা ইমেইল করুন contact24.techaid@gmail.com-এ। এছাড়া নিচের WhatsApp বাটনে ক্লিক করেও আমাদের এক্সপার্টের সাথে কথা বলতে পারেন।"
            : "You can reach our team at +880 1620-903488 or email contact24.techaid@gmail.com. You can also click the WhatsApp button below to chat with an expert.";
    }

    // 4. Pricing / Cost / Quotation
    if (preg_match('/(price|cost|charge|fee|rate|budget|quote|quotation|koto|taka|দাম|খরচ|কত|কোটেশন)/iu', $text)) {
        return $isBn
            ? "প্রতিটি প্রজেক্ট বা সার্ভিসের প্রয়োজন অনুযায়ী খরচ নির্ধারিত হয়। সঠিক কোটেশনের জন্য অনুগ্রহ করে আপনার ফোন নম্বর দিন অথবা +880 1620-903488 নম্বরে আমাদের এক্সপার্টের সাথে কথা বলুন।"
            : "Pricing depends on your specific requirements. Please share your phone number or contact our expert at +880 1620-903488 for a tailored quotation.";
    }

    // 5. General Services List
    if (preg_match('/^(what services|services|কি কি সার্ভিস|সার্ভিস|ki ki service)/iu', $text) || preg_match('/what services do you provide/i', $text)) {
        return $isBn
            ? "TechAid Technology-তে আমরা দিচ্ছি: IT Support & Helpdesk, Network Setup, Server Configuration, CCTV & Security, Website & App Development এবং Cloud & Data Backup। কোন সার্ভিসটি নিয়ে জানতে চান?"
            : "TechAid Technology provides IT Support & Helpdesk, Network Setup, Server Configuration, CCTV & Security, Website & App Development, and Cloud & Data Backup. Which service would you like to explore?";
    }

    return null;
}
