<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_json(['ok' => false, 'error' => 'Method not allowed'], 405);
}

api_rate_limit('quotation', 10, 60);

$input = api_input();
$fullName = trim((string) ($input['full_name'] ?? ''));
$phone = trim((string) ($input['phone'] ?? ''));
$email = trim((string) ($input['email'] ?? ''));
$serviceName = trim((string) ($input['service_name'] ?? ''));
$requirements = trim((string) ($input['requirements'] ?? ''));
$sessionId = trim((string) ($input['session_id'] ?? ''));

if ($fullName === '' || $phone === '' || $serviceName === '' || $requirements === '') {
    api_json(['ok' => false, 'error' => 'Name, phone, service, and requirements are required.'], 422);
}

try {
    $pdo = chatbot_db();
    $pdo->beginTransaction();

    $leadStmt = $pdo->prepare('INSERT INTO customer_leads (session_id, full_name, phone, email, required_service, message, status) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $leadStmt->execute([$sessionId !== '' ? $sessionId : null, $fullName, $phone, $email, $serviceName, $requirements, 'New']);
    $leadId = (int) $pdo->lastInsertId();

    $ref = 'TA-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    $qStmt = $pdo->prepare('INSERT INTO quotation_requests (reference_no, lead_id, service_name, requirements) VALUES (?, ?, ?, ?)');
    $qStmt->execute([$ref, $leadId, $serviceName, $requirements]);

    $pdo->commit();

    $mailerPath = dirname(__DIR__, 2) . '/includes/mailer.php';
    if (is_file($mailerPath)) {
        require_once $mailerPath;
        $cfg = techaid_get_smtp_config($pdo);
        if ($cfg['admin_email'] !== '') {
            techaid_send_mail($pdo, [
                'to' => $cfg['admin_email'],
                'subject' => "New Quotation Request ({$ref}): {$serviceName}",
                'html' => "<h3 style=\"margin-top:0;\">New Quotation Request ({$ref})</h3><p><strong>Name:</strong> " . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') . "</p><p><strong>Phone:</strong> " . htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') . "</p><p><strong>Service:</strong> " . htmlspecialchars($serviceName, ENT_QUOTES, 'UTF-8') . "</p><p><strong>Requirements:</strong> " . nl2br(htmlspecialchars($requirements, ENT_QUOTES, 'UTF-8')) . "</p>",
                'text' => "New Quotation Request ($ref)\nName: $fullName\nPhone: $phone\nService: $serviceName\nRequirements: $requirements",
                'type' => 'quotation_admin',
                'related_type' => 'customer_lead',
                'related_id' => $leadId,
            ]);
        }
    }

    api_json(['ok' => true, 'reference_no' => $ref, 'message' => "Quotation request submitted! Reference: {$ref}"]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    api_json(['ok' => false, 'error' => 'Could not submit quotation request.'], 500);
}
