<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php';

$recipient = getenv('TECH_SHEBA_CONTACT_EMAIL') ?: 'contact24.techaid@gmail.com';
$redirect  = 'contact';

// শুধুমাত্র POST রিকোয়েস্ট গ্রহণ
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirect);
    exit;
}

// ইনপুট নেওয়া ও পরিষ্কার করা
$name     = trim((string)($_POST['name'] ?? ''));
$email    = trim((string)($_POST['email'] ?? ''));
$phone    = trim((string)($_POST['phone'] ?? ''));
$service  = trim((string)($_POST['service'] ?? ''));
$message  = trim((string)($_POST['message'] ?? ''));
$honeypot = trim((string)($_POST['website'] ?? ''));

// Honeypot (Spam bot ঠেকানোর জন্য)
if ($honeypot !== '') {
    header('Location: ' . $redirect . '?sent=1');
    exit;
}

// ভ্যালিডেশন
if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '' || $message === '') {
    header('Location: ' . $redirect . '?sent=0&error=validation');
    exit;
}

// Save inquiry to MySQL database
$dbSaved = false;
try {
    require_once __DIR__ . '/cms.php';
    $db = cms_database();
    $stmt = $db->prepare('INSERT INTO inquiries (name, email, phone, service, message) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$name, $email, $phone, $service !== '' ? $service : 'General', $message]);
    $dbSaved = true;
} catch (Throwable $dbErr) {
    error_log('Could not save inquiry to database: ' . $dbErr->getMessage());
}

$smtpUser = getenv('TECH_SHEBA_SMTP_USER');
$smtpPassword = getenv('TECH_SHEBA_SMTP_PASSWORD');
if ($smtpUser === false || $smtpPassword === false || $smtpUser === '' || $smtpPassword === '') {
    error_log('Tech Sheba mail configuration is missing.');
    header('Location: ' . $redirect . ($dbSaved ? '?sent=1' : '?sent=0&error=config'));
    exit;
}

// হেডার ইনজেকশন ঠেকানো
$name    = preg_replace('/[\r\n]+/', ' ', $name);
$email   = preg_replace('/[\r\n]+/', '', $email);
$phone   = preg_replace('/[\r\n]+/', ' ', $phone);
$service = preg_replace('/[\r\n]+/', ' ', $service);

$safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
$safeEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
$safePhone = htmlspecialchars($phone, ENT_QUOTES, 'UTF-8');
$safeService = htmlspecialchars($service !== '' ? $service : 'Not selected', ENT_QUOTES, 'UTF-8');
$safeMessage = nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));

// PHPMailer সেটআপ
$mail = new PHPMailer(true);

try {
    // SMTP সেটআপ (Gmail)
    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = $smtpUser;
    $mail->Password   = $smtpPassword;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;

    // প্রেরক ও প্রাপক
    $mail->setFrom($smtpUser, 'TechAid Technology Website');
    $mail->addAddress($recipient, 'TechAid Technology Admin');
    $mail->addReplyTo($email, $name);

    // কন্টেন্ট
    $mail->isHTML(true);
    $mail->Subject = 'New TechAid Technology Contact Request';
    $mail->Body    = "
        <h3>New Contact Request from TechAid Technology Website</h3>
        <p><b>Name:</b> {$safeName}</p>
        <p><b>Email:</b> {$safeEmail}</p>
        <p><b>Phone:</b> {$safePhone}</p>
        <p><b>Service:</b> {$safeService}</p>
        <p><b>Message:</b><br>{$safeMessage}</p>
    ";
    $mail->AltBody = "Name: $name\nEmail: $email\nPhone: $phone\nService: $service\nMessage: $message";

    $mail->send();
    header('Location: ' . $redirect . '?sent=1');
    exit;

} catch (Exception $e) {
    // ডিবাগের জন্য এরর লগ করা
    error_log('PHPMailer Error: ' . $mail->ErrorInfo);
    header('Location: ' . $redirect . '?sent=0&error=mail');
    exit;
}
?>