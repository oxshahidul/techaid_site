<?php
require 'vendor/autoload.php';

$recipient = getenv('TECH_SHEBA_CONTACT_EMAIL') ?: 'contact24.techaid@gmail.com';
$redirect  = 'contact';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirect);
    exit;
}

$name     = trim((string)($_POST['name'] ?? ''));
$email    = trim((string)($_POST['email'] ?? ''));
$phone    = trim((string)($_POST['phone'] ?? ''));
$service  = trim((string)($_POST['service'] ?? ''));
$message  = trim((string)($_POST['message'] ?? ''));
$honeypot = trim((string)($_POST['website'] ?? ''));

// Honeypot (Spam bot protection)
if ($honeypot !== '') {
    header('Location: ' . $redirect . '?sent=1');
    exit;
}

$phoneDigits = preg_replace('/\D+/', '', $phone);
if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^01[3-9]\d{8}$/', $phoneDigits) || $message === '') {
    header('Location: ' . $redirect . '?sent=0&error=validation');
    exit;
}
$phone = $phoneDigits;

// Save inquiry to MySQL database
$dbSaved = false;
$inquiryId = null;
$db = null;
try {
    require_once __DIR__ . '/cms.php';
    $db = cms_database();
    $stmt = $db->prepare('INSERT INTO inquiries (name, email, phone, service, message) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$name, $email, $phone, $service !== '' ? $service : 'General', $message]);
    $inquiryId = (int) $db->lastInsertId();
    $dbSaved = true;
} catch (Throwable $dbErr) {
    error_log('Could not save inquiry to database: ' . $dbErr->getMessage());
}

// Prevent header injection
$name    = preg_replace('/[\r\n]+/', ' ', $name);
$email   = preg_replace('/[\r\n]+/', '', $email);
$phone   = preg_replace('/[\r\n]+/', ' ', $phone);
$service = preg_replace('/[\r\n]+/', ' ', $service);

$safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
$safeEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
$safePhone = htmlspecialchars($phone, ENT_QUOTES, 'UTF-8');
$safeService = htmlspecialchars($service !== '' ? $service : 'Not selected', ENT_QUOTES, 'UTF-8');
$safeMessage = nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));

if ($db instanceof PDO) {
    require_once __DIR__ . '/includes/mailer.php';
    $smtpCfg = techaid_get_smtp_config($db);
    $adminTo = $smtpCfg['admin_email'] !== '' ? $smtpCfg['admin_email'] : $recipient;

    // 1. Admin notification
    $adminRes = techaid_send_mail($db, [
        'to' => $adminTo,
        'to_name' => 'TechAid Technology Admin',
        'reply_to' => $email,
        'reply_to_name' => $name,
        'subject' => 'New TechAid Technology Contact Request',
        'html' => "
            <h3 style=\"margin-top:0;\">New Contact Request from TechAid Technology Website</h3>
            <p><strong>Name:</strong> {$safeName}</p>
            <p><strong>Email:</strong> {$safeEmail}</p>
            <p><strong>Phone:</strong> {$safePhone}</p>
            <p><strong>Service:</strong> {$safeService}</p>
            <p><strong>Message:</strong><br>{$safeMessage}</p>
        ",
        'text' => "Name: $name\nEmail: $email\nPhone: $phone\nService: $service\nMessage: $message",
        'type' => 'contact_admin',
        'related_type' => 'inquiry',
        'related_id' => $inquiryId,
    ]);

    // 2. Customer acknowledgement
    $autoReplySubject = '';
    $autoReplyBody = '';
    try {
        $sr = $db->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('contact_autoreply_subject', 'contact_autoreply_body')")->fetchAll(PDO::FETCH_KEY_PAIR);
        $autoReplySubject = trim((string) ($sr['contact_autoreply_subject'] ?? ''));
        $autoReplyBody = trim((string) ($sr['contact_autoreply_body'] ?? ''));
    } catch (Throwable $e) {
    }
    if ($autoReplySubject === '') {
        $autoReplySubject = 'Thank you for contacting TechAid Technology';
    }
    if ($autoReplyBody === '') {
        $autoReplyBody = "Dear {name},\n\nThank you for reaching out to TechAid Technology regarding {service}. We have received your message and our team will contact you shortly.\n\nBest regards,\nTechAid Technology";
    }
    $replacements = ['{name}' => $name, '{service}' => $service];
    $finalSubject = strtr($autoReplySubject, $replacements);
    $finalText = strtr($autoReplyBody, $replacements);
    $finalHtml = nl2br(htmlspecialchars($finalText, ENT_QUOTES, 'UTF-8'));

    techaid_send_mail($db, [
        'to' => $email,
        'to_name' => $name,
        'subject' => $finalSubject,
        'html' => $finalHtml,
        'text' => $finalText,
        'type' => 'contact_acknowledgement',
        'related_type' => 'inquiry',
        'related_id' => $inquiryId,
    ]);

    if ($adminRes['ok'] || $dbSaved) {
        header('Location: ' . $redirect . '?sent=1');
    } else {
        header('Location: ' . $redirect . '?sent=0&error=send');
    }
    exit;
}

header('Location: ' . $redirect . ($dbSaved ? '?sent=1' : '?sent=0&error=config'));
exit;
