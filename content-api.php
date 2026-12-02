<?php

declare(strict_types=1);

require_once __DIR__ . '/cms.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

if ((getenv('CMS_DB_DRIVER') ?: 'mysql') !== 'sqlite') {
    $databaseConfigured = true;
    foreach (['CMS_DB_HOST', 'CMS_DB_NAME', 'CMS_DB_USER'] as $environmentKey) {
        if (getenv($environmentKey) === false || getenv($environmentKey) === '') {
            $databaseConfigured = false;
            break;
        }
    }
    if (!$databaseConfigured) {
        echo '{}';
        exit;
    }
}

try {
    $db = cms_database();
    $type = $_GET['type'] ?? 'cms';
    if ($type === 'articles') {
        $rows = $db->query('SELECT slug, title, category, read_time AS time, image, excerpt, content FROM articles WHERE is_published = 1 ORDER BY id DESC')->fetchAll();
        $articles = [];
        foreach ($rows as $r) {
            $articles[$r['slug']] = [
                'category' => $r['category'],
                'time' => $r['time'],
                'title' => $r['title'],
                'image' => $r['image'] ?: 'image/blog1.jpg',
                'excerpt' => $r['excerpt'],
                'paragraphs' => array_values(array_filter(array_map('trim', preg_split('/\r?\n\s*\r?\n/', (string) $r['content']) ?: []))),
            ];
        }
        echo json_encode($articles, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    } elseif ($type === 'all') {
        $payload = [
            'services' => $db->query('SELECT * FROM services WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')->fetchAll(),
            'pricing_plans' => $db->query('SELECT * FROM pricing_plans ORDER BY sort_order ASC, id ASC')->fetchAll(),
            'testimonials' => $db->query('SELECT * FROM testimonials WHERE is_active = 1 ORDER BY id DESC')->fetchAll(),
            'site_settings' => $db->query('SELECT setting_key, setting_value FROM site_settings')->fetchAll(PDO::FETCH_KEY_PAIR),
        ];
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    } else {
        echo json_encode((object) cms_overrides($db), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
} catch (Throwable $error) {
    error_log('CMS content API is unavailable: ' . $error->getMessage());
    http_response_code(503);
    echo json_encode(['error' => 'Content service is temporarily unavailable.']);
}
