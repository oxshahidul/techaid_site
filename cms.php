<?php

declare(strict_types=1);

const CMS_PAGE_FILES = [
    'index' => 'index.html',
    'about' => 'about.html',
    'services' => 'services.html',
    'plans' => 'plans.html',
    'blog' => 'blog.html',
    'contact' => 'contact.html',
    'blog-post' => 'blog-post.html',
];

const CMS_TEXT_TAGS = 'h1,h2,h3,h4,h5,p,span,a,button,li,label,blockquote,time,strong,em';

function cms_normalize(string $value): string
{
    return trim((string) preg_replace('/\s+/u', ' ', $value));
}

function cms_page_slug(): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (preg_match('#^/blog/[^/]+$#', $path)) {
        return 'blog-post';
    }

    return match (rtrim($path, '/')) {
        '' => 'index',
        '/about' => 'about',
        '/services' => 'services',
        '/plans' => 'plans',
        '/blog' => 'blog',
        '/blog-post' => 'blog-post',
        '/contact' => 'contact',
        default => 'index',
    };
}

function cms_database(): PDO
{
    $driver = getenv('CMS_DB_DRIVER') ?: 'mysql';
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    if ($driver === 'sqlite') {
        $path = getenv('CMS_SQLITE_PATH') ?: '';
        if ($path === '') {
            throw new RuntimeException('CMS_SQLITE_PATH is not configured.');
        }
        $database = new PDO('sqlite:' . $path, null, null, $options);
        $database->exec('PRAGMA busy_timeout = 5000');
        $database->exec('PRAGMA journal_mode = WAL');
        $database->exec(
            'CREATE TABLE IF NOT EXISTS cms_content ('
            . 'content_key TEXT PRIMARY KEY, content_value TEXT NOT NULL, '
            . 'updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)'
        );
        $database->exec(
            'CREATE TABLE IF NOT EXISTS cms_settings ('
            . 'setting_key TEXT PRIMARY KEY, setting_value TEXT NOT NULL)'
        );

        return $database;
    }
    if ($driver !== 'mysql') {
        throw new RuntimeException('Unsupported CMS database driver.');
    }

    $host = getenv('CMS_DB_HOST') ?: '127.0.0.1';
    $name = getenv('CMS_DB_NAME') ?: 'techaid';
    $user = getenv('CMS_DB_USER') ?: 'root';
    $password = getenv('CMS_DB_PASSWORD') !== false ? (string) getenv('CMS_DB_PASSWORD') : '';

    $database = new PDO(
        "mysql:host={$host};dbname={$name};charset=utf8mb4",
        $user,
        $password,
        $options
    );
    $database->exec(
        'CREATE TABLE IF NOT EXISTS cms_settings ('
        . 'setting_key VARCHAR(191) PRIMARY KEY, setting_value TEXT NOT NULL'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    return $database;
}

function cms_catalog(): array
{
    $catalog = [];
    $tags = explode(',', CMS_TEXT_TAGS);
    $tagXPath = implode(' or ', array_map(static fn (string $tag): string => "self::{$tag}", $tags));

    foreach (CMS_PAGE_FILES as $page => $filename) {
        $path = __DIR__ . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($path)) {
            continue;
        }

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML((string) file_get_contents($path), LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($document);

        foreach ($xpath->query("//body//*[{$tagXPath}]") ?: [] as $element) {
            if (!$element instanceof DOMElement) {
                continue;
            }
            if ($page === 'blog' && $xpath->query('ancestor::article', $element)->length > 0) {
                continue;
            }
            foreach ($element->childNodes as $child) {
                if ($child instanceof DOMElement) {
                    continue 2;
                }
            }

            $value = cms_normalize($element->textContent);
            if ($value === '') {
                continue;
            }
            $shared = $xpath->query('ancestor::header | ancestor::footer | ancestor::*[@id="mobile-menu"]', $element);
            $scope = $shared !== false && $shared->length > 0 ? 'global' : $page;
            $hash = hash('fnv1a32', $value);
            $key = "page:{$scope}:text:{$hash}";
            $catalog[$key] = [
                'page' => $scope,
                'label' => $value,
                'type' => 'text',
                'default' => $value,
            ];
        }

        foreach ($xpath->query('//body//img[@src]') ?: [] as $image) {
            if (!$image instanceof DOMElement) {
                continue;
            }
            if ($page === 'blog' && $xpath->query('ancestor::article', $image)->length > 0) {
                continue;
            }
            $source = trim($image->getAttribute('src'));
            if ($source === '') {
                continue;
            }
            $shared = $xpath->query('ancestor::header | ancestor::footer | ancestor::*[@id="mobile-menu"]', $image);
            $scope = $shared !== false && $shared->length > 0 ? 'global' : $page;
            $alt = cms_normalize($image->getAttribute('alt'));
            $key = "page:{$scope}:image:" . hash('fnv1a32', $source);
            $catalog[$key] = [
                'page' => $scope,
                'label' => $alt !== '' ? "Image: {$alt}" : "Image: {$source}",
                'type' => 'image',
                'default' => $source,
            ];
        }
    }

    $articlesPath = __DIR__ . DIRECTORY_SEPARATOR . 'blog-data.json';
    $articles = is_file($articlesPath)
        ? json_decode((string) file_get_contents($articlesPath), true, 512, JSON_THROW_ON_ERROR)
        : [];
    foreach ($articles as $slug => $article) {
        foreach (['title', 'category', 'time', 'image', 'excerpt', 'paragraphs'] as $field) {
            if (!array_key_exists($field, $article)) {
                continue;
            }
            $type = match ($field) {
                'image' => 'image',
                'excerpt', 'paragraphs' => 'textarea',
                default => 'text',
            };
            $default = is_array($article[$field]) ? implode("\n\n", $article[$field]) : (string) $article[$field];
            $key = "article:{$slug}:{$field}";
            $catalog[$key] = [
                'page' => 'articles',
                'label' => ucfirst($field) . " ({$slug})",
                'type' => $type,
                'default' => $default,
            ];
        }
    }

    return $catalog;
}

function cms_overrides(PDO $database): array
{
    $rows = $database->query('SELECT content_key, content_value FROM cms_content')->fetchAll();
    $values = [];
    foreach ($rows as $row) {
        $values[$row['content_key']] = $row['content_value'];
    }

    return $values;
}

function cms_store_uploaded_image(array $file): string
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        if ($error === UPLOAD_ERR_NO_FILE) {
            return '';
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException('The image exceeds the server upload limit.');
        }
        throw new RuntimeException('The image upload did not complete. Try again.');
    }

    $temporaryPath = $file['tmp_name'] ?? '';
    if (!is_string($temporaryPath) || !is_uploaded_file($temporaryPath)) {
        throw new RuntimeException('The uploaded image could not be verified.');
    }
    $size = filesize($temporaryPath);
    if ($size === false || $size <= 0 || $size > 8 * 1024 * 1024) {
        throw new RuntimeException('Images must be smaller than 8 MB.');
    }

    $image = @getimagesize($temporaryPath);
    $extensions = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_GIF => 'gif',
        IMAGETYPE_WEBP => 'webp',
    ];
    $imageType = is_array($image) ? ($image[2] ?? 0) : 0;
    if (!isset($extensions[$imageType])) {
        throw new RuntimeException('Upload a valid JPEG, PNG, GIF, or WebP image.');
    }

    $directory = __DIR__ . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('The image upload directory could not be created.');
    }
    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$imageType];
    $destination = $directory . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($temporaryPath, $destination)) {
        throw new RuntimeException('The image could not be saved. Check upload-directory permissions.');
    }

    return '/images/uploads/' . $filename;
}

function cms_save(PDO $database, string $page, array $values, array $catalog, array $uploads = []): void
{
    $upsert = $database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
        ? 'INSERT INTO cms_content (content_key, content_value) VALUES (:content_key, :content_value) '
            . 'ON CONFLICT(content_key) DO UPDATE SET content_value = excluded.content_value, updated_at = CURRENT_TIMESTAMP'
        : 'INSERT INTO cms_content (content_key, content_value) VALUES (:content_key, :content_value) '
            . 'ON DUPLICATE KEY UPDATE content_value = VALUES(content_value), updated_at = CURRENT_TIMESTAMP';
    $statement = $database->prepare($upsert);
    $database->beginTransaction();
    try {
        foreach ($values as $key => $value) {
            if (!is_string($key) || !isset($catalog[$key]) || $catalog[$key]['page'] !== $page || !is_string($value)) {
                continue;
            }
            $value = trim($value);
            if ($catalog[$key]['type'] === 'image') {
                $file = [
                    'error' => $uploads['error'][$key] ?? UPLOAD_ERR_NO_FILE,
                    'tmp_name' => $uploads['tmp_name'][$key] ?? '',
                ];
                $uploadedPath = cms_store_uploaded_image($file);
                if ($uploadedPath !== '') {
                    $value = $uploadedPath;
                }
            }
            if (strlen($value) > 20000) {
                throw new RuntimeException('A content field exceeds the 20,000 character limit.');
            }
            if ($catalog[$key]['type'] === 'image'
                && !preg_match('#^(?:/?(?:image|images)/(?:uploads/)?[\w% .-]+|https://[^\s]+)$#i', $value)) {
                throw new RuntimeException('Images must use an image path or an HTTPS URL.');
            }
            $statement->execute(['content_key' => $key, 'content_value' => $value]);
        }
        $database->commit();
    } catch (Throwable $error) {
        $database->rollBack();
        throw $error;
    }
}
