<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_json(['ok' => false, 'error' => 'Method not allowed'], 405);
}

api_rate_limit('leads', 10, 60);

$input = api_input();
$fullName = trim((string) ($input['full_name'] ?? ''));
$phone = trim((string) ($input['phone'] ?? ''));
$email = trim((string) ($input['email'] ?? ''));
$company = trim((string) ($input['company_name'] ?? ''));
$service = trim((string) ($input['required_service'] ?? 'General'));
$location = trim((string) ($input['location'] ?? ''));
$computers = trim((string) ($input['computers_count'] ?? ''));
$message = trim((string) ($input['message'] ?? ''));
$sessionId = trim((string) ($input['session_id'] ?? ''));

if ($fullName === '' || $phone === '') {
    api_json(['ok' => false, 'error' => 'Full name and phone number are required.'], 422);
}
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    api_json(['ok' => false, 'error' => 'Invalid email address.'], 422);
}

try {
    $pdo = chatbot_db();
    $stmt = $pdo->prepare('INSERT INTO customer_leads (session_id, full_name, company_name, phone, email, required_service, location, computers_count, message) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$sessionId !== '' ? $sessionId : null, $fullName, $company, $phone, $email, $service, $location, $computers, $message]);
    $leadId = (int) $pdo->lastInsertId();

    $mailerPath = dirname(__DIR__, 2) . '/includes/mailer.php';
    if (is_file($mailerPath)) {
        require_once $mailerPath;
        $cfg = techaid_get_smtp_config($pdo);
        if ($cfg['admin_email'] !== '') {
            techaid_send_mail($pdo, [
                'to' => $cfg['admin_email'],
                'subject' => "New Chatbot Lead: {$fullName} ({$service})",
                'html' => "<h3 style=\"margin-top:0;\">New Chatbot Lead</h3><p><strong>Name:</strong> " . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') . "</p><p><strong>Phone:</strong> " . htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') . "</p><p><strong>Service:</strong> " . htmlspecialchars($service, ENT_QUOTES, 'UTF-8') . "</p><p><strong>Message:</strong> " . nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8')) . "</p>",
                'text' => "New Chatbot Lead\nName: $fullName\nPhone: $phone\nService: $service\nMessage: $message",
                'type' => 'chatbot_lead_admin',
                'related_type' => 'customer_lead',
                'related_id' => $leadId,
            ]);
        }
    }

    api_json(['ok' => true, 'lead_id' => $leadId, 'message' => 'Thank you! Our team will contact you shortly.']);
} catch (Throwable $e) {
    api_json(['ok' => false, 'error' => 'Could not save your inquiry.'], 500);
}
