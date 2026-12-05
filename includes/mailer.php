<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

require_once dirname(__DIR__) . '/vendor/autoload.php';

/**
 * Load SMTP configuration from site_settings with environment fallbacks.
 */
function techaid_get_smtp_config(PDO $pdo): array
{
    $keys = [
        'smtp_host',
        'smtp_port',
        'smtp_encryption',
        'smtp_username',
        'smtp_password',
        'smtp_from_email',
        'smtp_from_name',
        'smtp_reply_to',
        'admin_notification_email',
        'smtp_timeout',
    ];

    $settings = [];
    try {
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        $stmt = $pdo->prepare("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ($placeholders)");
        $stmt->execute($keys);
        foreach ($stmt->fetchAll() as $row) {
            $settings[$row['setting_key']] = (string) $row['setting_value'];
        }
    } catch (Throwable) {
        // Fallback to env if table/query fails
    }

    $host = trim($settings['smtp_host'] ?? (getenv('TECH_SHEBA_SMTP_HOST') ?: 'smtp.gmail.com'));
    $port = (int) ($settings['smtp_port'] ?? (getenv('TECH_SHEBA_SMTP_PORT') ?: 587));
    if ($port <= 0) {
        $port = 587;
    }
    $encryption = strtolower(trim($settings['smtp_encryption'] ?? (getenv('TECH_SHEBA_SMTP_ENCRYPTION') ?: 'tls')));
    if (!in_array($encryption, ['tls', 'ssl', 'none'], true)) {
        $encryption = 'tls';
    }

    $username = trim($settings['smtp_username'] ?? (getenv('TECH_SHEBA_SMTP_USER') ?: ''));
    $password = (string) ($settings['smtp_password'] ?? (getenv('TECH_SHEBA_SMTP_PASSWORD') ?: ''));
    $fromEmail = trim($settings['smtp_from_email'] ?? $username);
    $fromName = trim($settings['smtp_from_name'] ?? 'TechAid Technology');
    $replyTo = trim($settings['smtp_reply_to'] ?? $fromEmail);
    $adminEmail = trim($settings['admin_notification_email'] ?? (getenv('TECH_SHEBA_CONTACT_EMAIL') ?: 'contact24.techaid@gmail.com'));
    $timeout = (int) ($settings['smtp_timeout'] ?? 15);
    if ($timeout < 5 || $timeout > 60) {
        $timeout = 15;
    }

    return [
        'host' => $host,
        'port' => $port,
        'encryption' => $encryption,
        'username' => $username,
        'password' => $password,
        'from_email' => $fromEmail,
        'from_name' => $fromName,
        'reply_to' => $replyTo,
        'admin_email' => $adminEmail,
        'timeout' => $timeout,
    ];
}

/**
 * Wrap email body in a clean, branded HTML layout.
 */
function techaid_render_email_layout(string $title, string $bodyHtml): string
{
    $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $year = date('Y');
    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>{$safeTitle}</title></head>
<body style="margin:0;padding:0;background:#f4f6f9;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f9;padding:24px 0;">
    <tr>
      <td align="center">
        <table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:10px;overflow:hidden;border:1px solid #e2e8f0;">
          <tr>
            <td style="background:#0f172a;padding:20px 24px;color:#ffffff;">
              <h2 style="margin:0;font-size:20px;font-weight:700;">TechAid Technology</h2>
              <p style="margin:4px 0 0;font-size:12px;color:#94a3b8;">Simplifying Your Digital World</p>
            </td>
          </tr>
          <tr>
            <td style="padding:24px;font-size:14px;line-height:1.6;color:#334155;">
              {$bodyHtml}
            </td>
          </tr>
          <tr>
            <td style="background:#f8fafc;padding:16px 24px;font-size:12px;color:#64748b;border-top:1px solid #e2e8f0;">
              TechAid Technology &bull; House 33, Road 5, Nikunja 2, Khilkhet, Dhaka 1229<br>
              Phone: +880 1620-903488 &bull; &copy; {$year} TechAid Technology
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;
}

/**
 * Log an email attempt to email_logs without storing credentials.
 */
function techaid_log_email(
    PDO $pdo,
    string $recipient,
    string $subject,
    string $emailType,
    string $status,
    ?string $errorCategory = null,
    ?string $errorMessage = null,
    ?string $relatedType = null,
    ?int $relatedId = null
): void {
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO email_logs (recipient, subject, email_type, status, error_category, error_message, related_type, related_id) '
            . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            mb_substr($recipient, 0, 191),
            mb_substr($subject, 0, 255),
            mb_substr($emailType, 0, 64),
            $status === 'sent' ? 'sent' : 'failed',
            $errorCategory !== null ? mb_substr($errorCategory, 0, 64) : null,
            $errorMessage,
            $relatedType !== null ? mb_substr($relatedType, 0, 64) : null,
            $relatedId,
        ]);
    } catch (Throwable $e) {
        error_log('Failed to write email_logs: ' . $e->getMessage());
    }
}

/**
 * Send an email via PHPMailer + SMTP and log the result.
 */
function techaid_send_mail(PDO $pdo, array $options): array
{
    $cfg = techaid_get_smtp_config($pdo);

    $to = trim((string) ($options['to'] ?? ''));
    $toName = trim((string) ($options['to_name'] ?? ''));
    $subject = trim((string) ($options['subject'] ?? 'TechAid Technology Notification'));
    $htmlBody = (string) ($options['html'] ?? '');
    $textBody = (string) ($options['text'] ?? strip_tags($htmlBody));
    $replyTo = trim((string) ($options['reply_to'] ?? $cfg['reply_to']));
    $replyToName = trim((string) ($options['reply_to_name'] ?? ''));
    $emailType = trim((string) ($options['type'] ?? 'general'));
    $relatedType = isset($options['related_type']) ? (string) $options['related_type'] : null;
    $relatedId = isset($options['related_id']) ? (int) $options['related_id'] : null;

    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Invalid recipient email address.'];
    }

    if ($cfg['host'] === '' || $cfg['username'] === '' || $cfg['password'] === '') {
        techaid_log_email($pdo, $to, $subject, $emailType, 'failed', 'CONFIG_MISSING', 'SMTP credentials are not configured.', $relatedType, $relatedId);
        return ['ok' => false, 'error' => 'SMTP credentials are not configured.'];
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = $cfg['host'];
        $mail->Port = $cfg['port'];
        $mail->SMTPAuth = true;
        $mail->Username = $cfg['username'];
        $mail->Password = $cfg['password'];
        $mail->Timeout = $cfg['timeout'];
        $mail->CharSet = 'UTF-8';

        if ($cfg['encryption'] === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($cfg['encryption'] === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        }

        $fromEmail = filter_var($cfg['from_email'], FILTER_VALIDATE_EMAIL) ? $cfg['from_email'] : $cfg['username'];
        $mail->setFrom($fromEmail, $cfg['from_name'] !== '' ? $cfg['from_name'] : 'TechAid Technology');
        $mail->addAddress($to, $toName);

        if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $mail->addReplyTo($replyTo, $replyToName);
        }

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = techaid_render_email_layout($subject, $htmlBody);
        $mail->AltBody = $textBody;

        $mail->send();
        techaid_log_email($pdo, $to, $subject, $emailType, 'sent', null, null, $relatedType, $relatedId);
        return ['ok' => true, 'message' => 'Email accepted by SMTP server.'];
    } catch (PHPMailerException $e) {
        $errMsg = $e->getMessage();
        techaid_log_email($pdo, $to, $subject, $emailType, 'failed', 'SMTP_ERROR', $errMsg, $relatedType, $relatedId);
        return ['ok' => false, 'error' => 'SMTP delivery failed: ' . $errMsg];
    } catch (Throwable $e) {
        $errMsg = $e->getMessage();
        techaid_log_email($pdo, $to, $subject, $emailType, 'failed', 'MAILER_ERROR', $errMsg, $relatedType, $relatedId);
        return ['ok' => false, 'error' => 'Mailer error: ' . $errMsg];
    }
}

/**
 * Test SMTP connection and optionally send a real test email.
 */
function techaid_test_smtp(PDO $pdo, string $testRecipient = ''): array
{
    $cfg = techaid_get_smtp_config($pdo);
    if ($cfg['host'] === '' || $cfg['username'] === '' || $cfg['password'] === '') {
        return ['ok' => false, 'connected' => false, 'sent' => false, 'error' => 'SMTP host, username, or password is missing.'];
    }

    if ($testRecipient !== '') {
        $res = techaid_send_mail($pdo, [
            'to' => $testRecipient,
            'subject' => 'TechAid Technology — SMTP Test Email',
            'html' => '<p>This is a test email from <strong>TechAid Technology</strong> confirming that your SMTP configuration is working.</p>',
            'text' => 'This is a test email from TechAid Technology confirming that your SMTP configuration is working.',
            'type' => 'smtp_test',
        ]);
        return [
            'ok' => $res['ok'],
            'connected' => $res['ok'],
            'sent' => $res['ok'],
            'error' => $res['error'] ?? null,
            'message' => $res['ok'] ? 'Test email sent and accepted by SMTP server.' : ($res['error'] ?? 'Failed to send test email.'),
        ];
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = $cfg['host'];
        $mail->Port = $cfg['port'];
        $mail->SMTPAuth = true;
        $mail->Username = $cfg['username'];
        $mail->Password = $cfg['password'];
        $mail->Timeout = $cfg['timeout'];
        if ($cfg['encryption'] === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($cfg['encryption'] === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        }
        $connected = $mail->smtpConnect();
        if ($connected) {
            $mail->smtpClose();
            return ['ok' => true, 'connected' => true, 'sent' => false, 'message' => 'SMTP connection and authentication succeeded.'];
        }
        return ['ok' => false, 'connected' => false, 'sent' => false, 'error' => 'Could not connect to SMTP server.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'connected' => false, 'sent' => false, 'error' => $e->getMessage()];
    }
}
