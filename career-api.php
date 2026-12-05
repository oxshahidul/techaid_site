<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

function career_db(): PDO
{
    $host = getenv('CMS_DB_HOST') ?: '127.0.0.1';
    $name = getenv('CMS_DB_NAME') ?: 'techaid';
    $user = getenv('CMS_DB_USER') ?: 'root';
    $pass = getenv('CMS_DB_PASSWORD') !== false ? (string) getenv('CMS_DB_PASSWORD') : '';

    $dsn = "mysql:host={$host};dbname={$name};charset=utf8mb4";
    return new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

try {
    $pdo = career_db();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database connection failed.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $stmt = $pdo->query('SELECT id, title, department, location, employment_type, work_mode, schedule_type, job_type, description, created_at FROM jobs WHERE is_open = 1 ORDER BY id DESC');
        echo json_encode(['ok' => true, 'jobs' => $stmt->fetchAll()]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Failed to load jobs.']);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $position = trim((string) ($_POST['position'] ?? 'General Application'));
    $jobId = isset($_POST['job_id']) && is_numeric($_POST['job_id']) ? (int) $_POST['job_id'] : null;
    $coverLetter = trim((string) ($_POST['cover_letter'] ?? ''));

    if ($name === '' || $email === '' || $phone === '') {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Name, email, and phone are required.']);
        exit;
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Please provide a valid email address.']);
        exit;
    }

    $resumePath = null;
    if (isset($_FILES['resume']) && $_FILES['resume']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['resume']['error'] !== UPLOAD_ERR_OK) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Resume upload failed.']);
            exit;
        }
        if ($_FILES['resume']['size'] > 5 * 1024 * 1024) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Resume file must be under 5 MB.']);
            exit;
        }
        $ext = strtolower(pathinfo((string) $_FILES['resume']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'doc', 'docx'], true)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Only PDF, DOC, or DOCX files are allowed.']);
            exit;
        }
        $uploadDir = __DIR__ . '/uploads/resumes';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        $filename = bin2hex(random_bytes(12)) . '.' . $ext;
        $dest = $uploadDir . '/' . $filename;
        if (!move_uploaded_file((string) $_FILES['resume']['tmp_name'], $dest)) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Could not save uploaded resume.']);
            exit;
        }
        $resumePath = 'uploads/resumes/' . $filename;
    }

    try {
        $stmt = $pdo->prepare('INSERT INTO job_applications (job_id, position, name, email, phone, resume_path, cover_letter) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$jobId, $position, $name, $email, $phone, $resumePath, $coverLetter]);
        $appId = (int) $pdo->lastInsertId();

        // Send admin notification (non-blocking if SMTP not configured)
        if (is_file(__DIR__ . '/includes/mailer.php')) {
            require_once __DIR__ . '/includes/mailer.php';
            $smtpCfg = techaid_get_smtp_config($pdo);
            if ($smtpCfg['admin_email'] !== '') {
                $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
                $safePos = htmlspecialchars($position, ENT_QUOTES, 'UTF-8');
                $safeEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
                $safePhone = htmlspecialchars($phone, ENT_QUOTES, 'UTF-8');
                techaid_send_mail($pdo, [
                    'to' => $smtpCfg['admin_email'],
                    'reply_to' => $email,
                    'reply_to_name' => $name,
                    'subject' => "New Job Application: {$position} ({$name})",
                    'html' => "<h3 style=\"margin-top:0;\">New Job Application</h3><p><strong>Position:</strong> {$safePos}</p><p><strong>Name:</strong> {$safeName}</p><p><strong>Email:</strong> {$safeEmail}</p><p><strong>Phone:</strong> {$safePhone}</p>",
                    'text' => "New Job Application\nPosition: $position\nName: $name\nEmail: $email\nPhone: $phone",
                    'type' => 'job_application_admin',
                    'related_type' => 'job_application',
                    'related_id' => $appId,
                ]);
            }
        }

        echo json_encode(['ok' => true, 'message' => 'Application submitted successfully!']);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Failed to save application.']);
    }
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
