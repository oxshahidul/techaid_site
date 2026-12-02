<?php
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$requestPath = rawurldecode(parse_url($requestUri, PHP_URL_PATH) ?: '/');
$documentRoot = realpath(__DIR__);
$sqlitePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR
    . 'tech-sheba-cms-' . substr(hash('sha256', (string) $documentRoot), 0, 12) . '.sqlite';
putenv('CMS_DB_DRIVER=sqlite');
putenv('CMS_SQLITE_PATH=' . $sqlitePath);

if ($requestPath === '/index.html') {
    header('Location: /', true, 301);
    exit;
}

if (preg_match('#^/(.+)\.html$#', $requestPath, $matches)) {
    $query = parse_url($requestUri, PHP_URL_QUERY);
    header('Location: /' . $matches[1] . ($query ? '?' . $query : ''), true, 301);
    exit;
}

$routes = [
    '/' => 'index.html',
    '/about' => 'about.html',
    '/services' => 'services.html',
    '/plans' => 'plans.html',
    '/blog' => 'blog.html',
    '/blog-post' => 'blog-post.html',
    '/contact' => 'contact.html',
    '/admin' => 'admin.php',
    '/content-api' => 'content-api.php',
];

if (preg_match('#^/blog/(?:infrastructure|security|website|network|cctv|app)$#', $requestPath)) {
    require $documentRoot . '/blog-post.html';
    exit;
}

if (isset($routes[$requestPath])) {
    require $documentRoot . '/' . $routes[$requestPath];
    exit;
}

$requestedFile = realpath($documentRoot . $requestPath);
if ($requestedFile !== false
    && str_starts_with($requestedFile, $documentRoot . DIRECTORY_SEPARATOR)
    && is_file($requestedFile)) {
    return false;
}

http_response_code(404);
echo 'Not Found';