<?php

declare(strict_types=1);

require_once __DIR__ . '/cms.php';

$isHttps = isset($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
session_set_cookie_params([
    'httponly' => true,
    'secure' => $isHttps,
    'samesite' => 'Strict',
    'path' => '/',
]);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function admin_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function admin_csrf_is_valid(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf'])
        && is_string($_POST['csrf'])
        && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}

$db = null;
$dbError = '';
try {
    $db = cms_database();
} catch (Throwable $error) {
    error_log('Admin DB connection failed: ' . $error->getMessage());
    $dbError = 'Database connection failed. Make sure XAMPP MySQL is running and the "techaid" database exists.';
}

$message = $dbError;
$messageType = 'error';
$loggedIn = !empty($_SESSION['cms_authenticated']);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!admin_csrf_is_valid()) {
        http_response_code(403);
        $message = 'Session expired. Refresh the page and try again.';
    } elseif (($_POST['action'] ?? '') === 'login') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        $authenticated = false;

        if ($db !== null) {
            try {
                $stmt = $db->prepare('SELECT id, username, password_hash, role FROM admin_users WHERE username = :username LIMIT 1');
                $stmt->execute(['username' => $username]);
                $user = $stmt->fetch();
                if ($user && password_verify($password, (string) $user['password_hash'])) {
                    $authenticated = true;
                    $_SESSION['admin_user'] = $user['username'];
                }
                $logStmt = $db->prepare('INSERT INTO login_attempts (username, ip_address, success) VALUES (:u, :ip, :s)');
                $logStmt->execute(['u' => $username, 'ip' => $ip, 's' => $authenticated ? 1 : 0]);
            } catch (Throwable $e) {
                error_log('Admin login error: ' . $e->getMessage());
            }
        }

        if ($authenticated) {
            session_regenerate_id(true);
            $_SESSION['cms_authenticated'] = true;
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            $loggedIn = true;
        } else {
            $message = 'Invalid username or password.';
        }
    } elseif (!$loggedIn) {
        http_response_code(401);
        $message = 'Please sign in to continue.';
    } elseif (($_POST['action'] ?? '') === 'logout') {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $loggedIn = false;
        $message = 'You have been signed out.';
        $messageType = 'success';
    } elseif ($db !== null) {
        $action = (string) ($_POST['action'] ?? '');
        try {
            if ($action === 'add_service') {
                $stmt = $db->prepare('INSERT INTO services (title, description, features, icon, sort_order) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([
                    trim((string) ($_POST['title'] ?? '')),
                    trim((string) ($_POST['description'] ?? '')),
                    trim((string) ($_POST['features'] ?? '')),
                    trim((string) ($_POST['icon'] ?? 'fa-solid fa-server')),
                    (int) ($_POST['sort_order'] ?? 0),
                ]);
                $message = 'Service added.';
                $messageType = 'success';
            } elseif ($action === 'update_service') {
                $stmt = $db->prepare('UPDATE services SET title = ?, description = ?, features = ?, icon = ?, sort_order = ? WHERE id = ?');
                $stmt->execute([
                    trim((string) ($_POST['title'] ?? '')),
                    trim((string) ($_POST['description'] ?? '')),
                    trim((string) ($_POST['features'] ?? '')),
                    trim((string) ($_POST['icon'] ?? 'fa-solid fa-server')),
                    (int) ($_POST['sort_order'] ?? 0),
                    (int) ($_POST['id'] ?? 0),
                ]);
                $message = 'Service updated.';
                $messageType = 'success';
            } elseif ($action === 'delete_service') {
                $db->prepare('DELETE FROM services WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
                $message = 'Service deleted.';
                $messageType = 'success';
            } elseif ($action === 'add_plan') {
                $stmt = $db->prepare('INSERT INTO pricing_plans (name, price, billing_cycle, features, is_featured) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([
                    trim((string) ($_POST['name'] ?? '')),
                    trim((string) ($_POST['price'] ?? '')),
                    trim((string) ($_POST['billing_cycle'] ?? 'Monthly')),
                    trim((string) ($_POST['features'] ?? '')),
                    isset($_POST['is_featured']) ? 1 : 0,
                ]);
                $message = 'Pricing plan added.';
                $messageType = 'success';
            } elseif ($action === 'update_plan') {
                $stmt = $db->prepare('UPDATE pricing_plans SET name = ?, price = ?, billing_cycle = ?, features = ?, is_featured = ? WHERE id = ?');
                $stmt->execute([
                    trim((string) ($_POST['name'] ?? '')),
                    trim((string) ($_POST['price'] ?? '')),
                    trim((string) ($_POST['billing_cycle'] ?? 'Monthly')),
                    trim((string) ($_POST['features'] ?? '')),
                    isset($_POST['is_featured']) ? 1 : 0,
                    (int) ($_POST['id'] ?? 0),
                ]);
                $message = 'Pricing plan updated.';
                $messageType = 'success';
            } elseif ($action === 'delete_plan') {
                $db->prepare('DELETE FROM pricing_plans WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
                $message = 'Pricing plan deleted.';
                $messageType = 'success';
            } elseif ($action === 'add_article' || $action === 'update_article') {
                $title = trim((string) ($_POST['title'] ?? ''));
                $categoryNew = trim((string) ($_POST['category_new'] ?? ''));
                $categorySelect = trim((string) ($_POST['category_select'] ?? 'Technology'));
                $category = $categoryNew !== '' ? $categoryNew : $categorySelect;
                $imagePath = trim((string) ($_POST['image_url'] ?? ''));
                if (isset($_FILES['article_image']) && (int) ($_FILES['article_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $uploaded = cms_store_uploaded_image($_FILES['article_image']);
                    if ($uploaded !== '') {
                        $imagePath = ltrim($uploaded, '/');
                    }
                }
                if ($action === 'add_article') {
                    $slug = trim((string) ($_POST['slug'] ?? ''));
                    if ($slug === '') {
                        $slug = strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $title)) . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
                    }
                    $stmt = $db->prepare('INSERT INTO articles (slug, title, category, read_time, image, excerpt, content) VALUES (?, ?, ?, ?, ?, ?, ?)');
                    $stmt->execute([
                        trim($slug, '-'),
                        $title,
                        $category,
                        trim((string) ($_POST['read_time'] ?? '4 min read')),
                        $imagePath !== '' ? $imagePath : 'image/blog1.jpg',
                        trim((string) ($_POST['excerpt'] ?? '')),
                        trim((string) ($_POST['content'] ?? '')),
                    ]);
                    $message = 'Article published.';
                } else {
                    $stmt = $db->prepare('UPDATE articles SET title = ?, category = ?, read_time = ?, image = ?, excerpt = ?, content = ? WHERE id = ?');
                    $stmt->execute([
                        $title,
                        $category,
                        trim((string) ($_POST['read_time'] ?? '4 min read')),
                        $imagePath !== '' ? $imagePath : 'image/blog1.jpg',
                        trim((string) ($_POST['excerpt'] ?? '')),
                        trim((string) ($_POST['content'] ?? '')),
                        (int) ($_POST['id'] ?? 0),
                    ]);
                    $message = 'Article updated.';
                }
                $messageType = 'success';
            } elseif ($action === 'delete_article') {
                $db->prepare('DELETE FROM articles WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
                $message = 'Article deleted.';
                $messageType = 'success';
            } elseif ($action === 'add_testimonial') {
                $stmt = $db->prepare('INSERT INTO testimonials (client_name, company, quote, rating) VALUES (?, ?, ?, ?)');
                $stmt->execute([
                    trim((string) ($_POST['client_name'] ?? '')),
                    trim((string) ($_POST['company'] ?? '')),
                    trim((string) ($_POST['quote'] ?? '')),
                    max(1, min(5, (int) ($_POST['rating'] ?? 5))),
                ]);
                $message = 'Testimonial added.';
                $messageType = 'success';
            } elseif ($action === 'update_testimonial') {
                $stmt = $db->prepare('UPDATE testimonials SET client_name = ?, company = ?, quote = ?, rating = ? WHERE id = ?');
                $stmt->execute([
                    trim((string) ($_POST['client_name'] ?? '')),
                    trim((string) ($_POST['company'] ?? '')),
                    trim((string) ($_POST['quote'] ?? '')),
                    max(1, min(5, (int) ($_POST['rating'] ?? 5))),
                    (int) ($_POST['id'] ?? 0),
                ]);
                $message = 'Testimonial updated.';
                $messageType = 'success';
            } elseif ($action === 'delete_testimonial') {
                $db->prepare('DELETE FROM testimonials WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
                $message = 'Testimonial deleted.';
                $messageType = 'success';
            } elseif ($action === 'add_job') {
                $schedule = trim((string) ($_POST['schedule_type'] ?? 'Full-time'));
                $stmt = $db->prepare('INSERT INTO jobs (title, department, location, employment_type, work_mode, schedule_type, job_type, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([
                    trim((string) ($_POST['title'] ?? '')),
                    trim((string) ($_POST['department'] ?? 'Engineering')),
                    trim((string) ($_POST['location'] ?? 'Dhaka, Bangladesh')),
                    trim((string) ($_POST['employment_type'] ?? 'Permanent')),
                    trim((string) ($_POST['work_mode'] ?? 'On-site')),
                    $schedule,
                    $schedule,
                    trim((string) ($_POST['description'] ?? '')),
                ]);
                $message = 'Job opening added.';
                $messageType = 'success';
            } elseif ($action === 'update_job') {
                $schedule = trim((string) ($_POST['schedule_type'] ?? 'Full-time'));
                $stmt = $db->prepare('UPDATE jobs SET title = ?, department = ?, location = ?, employment_type = ?, work_mode = ?, schedule_type = ?, job_type = ?, description = ? WHERE id = ?');
                $stmt->execute([
                    trim((string) ($_POST['title'] ?? '')),
                    trim((string) ($_POST['department'] ?? 'Engineering')),
                    trim((string) ($_POST['location'] ?? 'Dhaka, Bangladesh')),
                    trim((string) ($_POST['employment_type'] ?? 'Permanent')),
                    trim((string) ($_POST['work_mode'] ?? 'On-site')),
                    $schedule,
                    $schedule,
                    trim((string) ($_POST['description'] ?? '')),
                    (int) ($_POST['id'] ?? 0),
                ]);
                $message = 'Job updated.';
                $messageType = 'success';
            } elseif ($action === 'delete_job') {
                $db->prepare('DELETE FROM jobs WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
                $message = 'Job deleted.';
                $messageType = 'success';
            } elseif ($action === 'mark_inquiry_read') {
                $db->prepare("UPDATE inquiries SET status = 'read' WHERE id = ?")->execute([(int) ($_POST['id'] ?? 0)]);
                $message = 'Inquiry marked as read.';
                $messageType = 'success';
            } elseif ($action === 'delete_inquiry') {
                $db->prepare('DELETE FROM inquiries WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
                $message = 'Inquiry deleted.';
                $messageType = 'success';
            } elseif ($action === 'save_setting') {
                $stmt = $db->prepare('INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
                $stmt->execute([
                    trim((string) ($_POST['setting_key'] ?? '')),
                    trim((string) ($_POST['setting_value'] ?? '')),
                ]);
                $message = 'Setting saved.';
                $messageType = 'success';
            } elseif ($action === 'add_admin') {
                $newPass = (string) ($_POST['password'] ?? '');
                if (strlen($newPass) < 8) {
                    throw new RuntimeException('Password must be at least 8 characters.');
                }
                $stmt = $db->prepare('INSERT INTO admin_users (username, email, password_hash, role) VALUES (?, ?, ?, ?)');
                $stmt->execute([
                    trim((string) ($_POST['username'] ?? '')),
                    trim((string) ($_POST['email'] ?? '')),
                    password_hash($newPass, PASSWORD_DEFAULT),
                    'admin',
                ]);
                $message = 'Admin user created.';
                $messageType = 'success';
            } elseif ($action === 'change_password') {
                $current = (string) ($_POST['current_password'] ?? '');
                $newPass = (string) ($_POST['new_password'] ?? '');
                $confirm = (string) ($_POST['confirm_password'] ?? '');
                $uname = (string) ($_SESSION['admin_user'] ?? 'admin');
                $stmt = $db->prepare('SELECT id, password_hash FROM admin_users WHERE username = ? LIMIT 1');
                $stmt->execute([$uname]);
                $u = $stmt->fetch();
                if (!$u || !password_verify($current, (string) $u['password_hash'])) {
                    throw new RuntimeException('Current password is incorrect.');
                }
                if (strlen($newPass) < 8) {
                    throw new RuntimeException('New password must be at least 8 characters.');
                }
                if (!hash_equals($newPass, $confirm)) {
                    throw new RuntimeException('New password and confirmation do not match.');
                }
                $db->prepare('UPDATE admin_users SET password_hash = ? WHERE id = ?')->execute([password_hash($newPass, PASSWORD_DEFAULT), (int) $u['id']]);
                $message = 'Password updated successfully.';
                $messageType = 'success';
            } elseif ($action === 'save_cms') {
                $catalog = cms_catalog();
                $page = is_string($_POST['page'] ?? null) ? $_POST['page'] : '';
                cms_save(
                    $db,
                    $page,
                    is_array($_POST['values'] ?? null) ? $_POST['values'] : [],
                    $catalog,
                    is_array($_FILES['images'] ?? null) ? $_FILES['images'] : []
                );
                $message = 'CMS content saved.';
                $messageType = 'success';
            }
        } catch (Throwable $e) {
            error_log('Admin action failed: ' . $e->getMessage());
            $message = $e->getMessage();
            $messageType = 'error';
        }
    }
}

$sections = [
    'dashboard' => ['label' => 'Dashboard', 'icon' => 'fa-solid fa-chart-pie'],
    'admin_users' => ['label' => 'User Management', 'icon' => 'fa-solid fa-users-gear'],
    'cms' => ['label' => 'Page Content & Hero', 'icon' => 'fa-solid fa-file-pen'],
    'testimonials' => ['label' => 'Testimonials', 'icon' => 'fa-solid fa-comment-dots'],
    'services' => ['label' => 'Services', 'icon' => 'fa-solid fa-screwdriver-wrench'],
    'articles' => ['label' => 'Blog Articles', 'icon' => 'fa-solid fa-newspaper'],
    'pricing_plans' => ['label' => 'Pricing Plans', 'icon' => 'fa-solid fa-tags'],
    'inquiries' => ['label' => 'Inquiries', 'icon' => 'fa-solid fa-envelope'],
    'jobs' => ['label' => 'Jobs & Careers', 'icon' => 'fa-solid fa-briefcase'],
    'site_settings' => ['label' => 'Site Settings', 'icon' => 'fa-solid fa-sliders'],
    'change_password' => ['label' => 'Change Password', 'icon' => 'fa-solid fa-shield-halved'],
];

$section = is_string($_GET['section'] ?? null) ? $_GET['section'] : 'dashboard';
if (!isset($sections[$section])) {
    $section = 'dashboard';
}

$counts = [];
$newInquiriesCount = 0;
$recentInquiries = [];
$rows = [];
$categories = ['Infrastructure', 'Security', 'Website', 'Network', 'CCTV', 'App', 'Technology'];
$loginLogs = [];

if ($loggedIn && $db !== null) {
    foreach (['services', 'pricing_plans', 'articles', 'testimonials', 'jobs', 'inquiries', 'site_settings', 'admin_users', 'login_attempts'] as $tbl) {
        try {
            $counts[$tbl] = (int) $db->query("SELECT COUNT(*) FROM `$tbl`")->fetchColumn();
        } catch (Throwable $e) {
            $counts[$tbl] = 0;
        }
    }
    try {
        $newInquiriesCount = (int) $db->query("SELECT COUNT(*) FROM inquiries WHERE status = 'new'")->fetchColumn();
        if ($section === 'dashboard') {
            $recentInquiries = $db->query('SELECT * FROM inquiries ORDER BY id DESC LIMIT 5')->fetchAll();
        }
    } catch (Throwable $e) {
        $newInquiriesCount = 0;
    }

    if (in_array($section, ['services', 'pricing_plans', 'articles', 'testimonials', 'jobs', 'inquiries', 'site_settings', 'admin_users'], true)) {
        $rows = $db->query("SELECT * FROM `$section` ORDER BY 1 DESC LIMIT 100")->fetchAll();
    }
    if ($section === 'articles') {
        $dbCats = $db->query('SELECT DISTINCT category FROM articles ORDER BY category')->fetchAll(PDO::FETCH_COLUMN);
        $categories = array_values(array_unique(array_merge($categories, $dbCats)));
    }
    if ($section === 'admin_users') {
        $loginLogs = $db->query('SELECT * FROM login_attempts ORDER BY id DESC LIMIT 20')->fetchAll();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Panel — TechAid Technology</title>
  <link rel="icon" type="image/png" href="image/techaid-logo-dark.png">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-900 antialiased min-h-screen">

<?php if (!$loggedIn): ?>
  <div class="min-h-screen flex items-center justify-center p-4 bg-gradient-to-br from-slate-900 via-slate-800 to-sky-950">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-slate-200 p-8">
      <div class="flex flex-col items-center text-center mb-8">
        <img src="image/techaid-logo-dark.png" alt="TechAid Technology" class="h-12 w-auto mb-4">
        <h1 class="text-2xl font-bold text-slate-900">Admin Sign In</h1>
        <p class="text-sm text-slate-500 mt-1">Manage TechAid Technology</p>
      </div>

      <?php if ($message !== ''): ?>
        <div class="mb-6 rounded-xl px-4 py-3 text-sm font-medium border <?= $messageType === 'success' ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-rose-50 text-rose-800 border-rose-200' ?>">
          <?= admin_escape($message) ?>
        </div>
      <?php endif; ?>

      <form method="post" class="space-y-5">
        <input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>">
        <input type="hidden" name="action" value="login">
        <div>
          <label for="username" class="block text-sm font-semibold text-slate-700 mb-1.5">Username</label>
          <input id="username" name="username" type="text" required autocomplete="username"
            class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm focus:border-sky-500 focus:ring-4 focus:ring-sky-500/10 outline-none">
        </div>
        <div>
          <label for="password" class="block text-sm font-semibold text-slate-700 mb-1.5">Password</label>
          <div class="relative">
            <input id="password" name="password" type="password" required autocomplete="current-password"
              class="w-full rounded-xl border border-slate-300 px-4 py-2.5 pr-16 text-sm focus:border-sky-500 focus:ring-4 focus:ring-sky-500/10 outline-none">
            <button type="button" onclick="togglePassword('password', this)"
              class="absolute right-3 top-1/2 -translate-y-1/2 text-xs font-semibold text-slate-500 hover:text-slate-800">Show</button>
          </div>
        </div>
        <button type="submit"
          class="w-full rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-semibold py-2.5 px-4 text-sm shadow-sm transition cursor-pointer">
          Sign In
        </button>
      </form>
    </div>
  </div>
<?php else: ?>
  <div class="min-h-screen flex flex-col lg:flex-row">
    <header class="lg:hidden flex items-center justify-between bg-slate-900 text-white px-4 py-3 sticky top-0 z-30">
      <img src="image/techaid-logo-light.png" alt="TechAid Technology" class="h-8 w-auto">
      <button type="button" onclick="document.getElementById('sidebar').classList.toggle('-translate-x-full')"
        class="rounded-lg px-3 py-1.5 text-xs font-semibold bg-slate-800 text-slate-200">Menu</button>
    </header>

    <aside id="sidebar"
      class="fixed inset-y-0 left-0 z-40 w-64 bg-[#0b2244] text-slate-200 flex flex-col transform -translate-x-full lg:translate-x-0 lg:static transition-transform duration-200 shrink-0">
      <div class="p-6 border-b border-white/10 hidden lg:flex items-center gap-3">
        <img src="image/techaid-logo-light.png" alt="TechAid Technology" class="h-9 w-auto">
      </div>
      <nav class="flex-1 overflow-y-auto p-3 space-y-1">
        <?php foreach ($sections as $key => $meta): ?>
          <?php $active = $key === $section; ?>
          <a href="?section=<?= admin_escape($key) ?>"
            class="flex items-center justify-between px-3.5 py-2.5 rounded-xl text-sm font-medium transition <?= $active ? 'bg-sky-600 text-white shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' ?>">
            <span class="flex items-center gap-3">
              <i class="<?= admin_escape($meta['icon']) ?> w-4 text-center <?= $active ? 'text-white' : 'text-slate-400' ?>"></i>
              <span><?= admin_escape($meta['label']) ?></span>
            </span>
            <?php if ($key === 'inquiries' && $newInquiriesCount > 0): ?>
              <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-rose-500 text-white"><?= $newInquiriesCount ?></span>
            <?php endif; ?>
          </a>
        <?php endforeach; ?>
      </nav>
      <div class="p-4 border-t border-white/10 space-y-3">
        <div>
          <div class="text-xs text-slate-400">Signed in as <strong class="text-white"><?= admin_escape((string) ($_SESSION['admin_user'] ?? 'Admin')) ?></strong></div>
          <div class="text-[10px] font-bold tracking-wider text-slate-400 uppercase mt-0.5">ADMIN</div>
        </div>
        <form method="post">
          <input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>">
          <input type="hidden" name="action" value="logout">
          <button type="submit" class="inline-flex items-center gap-2 text-rose-400 hover:text-rose-300 text-xs font-semibold transition cursor-pointer">
            <i class="fa-solid fa-right-from-bracket"></i> Sign out
          </button>
        </form>
      </div>
    </aside>

    <div class="flex-1 flex flex-col min-w-0">
      <header class="bg-white border-b border-slate-200 px-6 lg:px-8 py-4 flex items-center justify-between">
        <div class="flex items-center gap-4">
          <h1 class="text-xl font-bold text-slate-900"><?= admin_escape($sections[$section]['label']) ?></h1>
        </div>
        <div class="flex items-center gap-3">
          <?php if (in_array($section, ['services', 'pricing_plans', 'articles', 'testimonials', 'jobs'], true)): ?>
            <button type="button" onclick="openAddModal('<?= admin_escape($section) ?>')"
              class="inline-flex items-center gap-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-semibold text-xs sm:text-sm px-4 py-2 shadow-sm transition cursor-pointer">
              + Add New
            </button>
          <?php endif; ?>
          <a href="index.html" target="_blank"
            class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 text-xs sm:text-sm font-semibold px-4 py-2 transition">
            <i class="fa-solid fa-globe text-slate-500"></i> View Website
          </a>
        </div>
      </header>

      <main class="flex-1 p-6 lg:p-8 max-w-6xl w-full mx-auto">

      <?php if ($message !== ''): ?>
        <div class="mb-6 rounded-xl px-4 py-3 text-sm font-medium border flex items-center justify-between <?= $messageType === 'success' ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-rose-50 text-rose-800 border-rose-200' ?>">
          <span><?= admin_escape($message) ?></span>
          <button type="button" onclick="this.parentElement.remove()" class="text-xs font-bold opacity-70 hover:opacity-100">Dismiss</button>
        </div>
      <?php endif; ?>

      <?php if ($section === 'dashboard'): ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-6">
          <a href="?section=services" class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm hover:border-sky-300 transition flex items-center gap-4">
            <span class="h-12 w-12 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center text-lg"><i class="fa-solid fa-screwdriver-wrench"></i></span>
            <div>
              <div class="text-2xl font-bold text-slate-900"><?= $counts['services'] ?? 0 ?></div>
              <div class="text-xs text-slate-500">Active Services</div>
            </div>
          </a>
          <a href="?section=articles" class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm hover:border-amber-300 transition flex items-center gap-4">
            <span class="h-12 w-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-lg"><i class="fa-solid fa-newspaper"></i></span>
            <div>
              <div class="text-2xl font-bold text-slate-900"><?= $counts['articles'] ?? 0 ?></div>
              <div class="text-xs text-slate-500">Blog Articles</div>
            </div>
          </a>
          <a href="?section=pricing_plans" class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm hover:border-emerald-300 transition flex items-center gap-4">
            <span class="h-12 w-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-lg"><i class="fa-solid fa-tags"></i></span>
            <div>
              <div class="text-2xl font-bold text-slate-900"><?= $counts['pricing_plans'] ?? 0 ?></div>
              <div class="text-xs text-slate-500">Pricing Plans</div>
            </div>
          </a>
          <a href="?section=inquiries" class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm hover:border-rose-300 transition flex items-center gap-4">
            <span class="h-12 w-12 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center text-lg"><i class="fa-solid fa-envelope"></i></span>
            <div>
              <div class="text-2xl font-bold text-slate-900"><?= $counts['inquiries'] ?? 0 ?> <?php if ($newInquiriesCount > 0): ?><span class="text-xs font-semibold text-rose-600">(<?= $newInquiriesCount ?> new)</span><?php endif; ?></div>
              <div class="text-xs text-slate-500">Client Inquiries</div>
            </div>
          </a>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm mb-6">
          <h2 class="text-sm font-bold text-slate-900 mb-3">Quick Management</h2>
          <div class="flex flex-wrap gap-3">
            <a href="?section=services" class="inline-flex items-center gap-2 rounded-xl bg-[#0b4a9f] hover:bg-[#093b80] text-white text-xs font-semibold px-4 py-2.5 transition"><i class="fa-solid fa-plus"></i> Add New Service</a>
            <a href="?section=articles" class="inline-flex items-center gap-2 rounded-xl bg-[#0b4a9f] hover:bg-[#093b80] text-white text-xs font-semibold px-4 py-2.5 transition"><i class="fa-solid fa-pen-to-square"></i> New Blog Article</a>
            <a href="?section=pricing_plans" class="inline-flex items-center gap-2 rounded-xl bg-[#0b4a9f] hover:bg-[#093b80] text-white text-xs font-semibold px-4 py-2.5 transition"><i class="fa-solid fa-plus"></i> New Pricing Plan</a>
            <a href="?section=inquiries" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 text-xs font-semibold px-4 py-2.5 transition"><i class="fa-solid fa-inbox"></i> View Inquiries Inbox</a>
            <a href="?section=site_settings" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 text-xs font-semibold px-4 py-2.5 transition"><i class="fa-solid fa-sliders"></i> Site Settings</a>
          </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto shadow-sm">
          <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
            <h2 class="text-sm font-bold text-slate-900">Recent Client Inquiries</h2>
            <a href="?section=inquiries" class="text-xs font-semibold text-sky-600 hover:underline">View all &rarr;</a>
          </div>
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase text-slate-500">
              <tr><th class="p-4">Status</th><th class="p-4">Client Name</th><th class="p-4">Contact Details</th><th class="p-4">Service Requested</th><th class="p-4 text-right">Action</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php if (empty($recentInquiries)): ?>
                <tr><td colspan="5" class="p-6 text-center text-slate-400 text-xs">No inquiries yet.</td></tr>
              <?php else: foreach ($recentInquiries as $inq): ?>
                <tr>
                  <td class="p-4"><span class="px-2.5 py-0.5 rounded-full text-xs font-semibold <?= $inq['status'] === 'new' ? 'bg-rose-50 text-rose-600' : 'bg-slate-100 text-slate-600' ?>"><?= admin_escape((string) $inq['status']) ?></span></td>
                  <td class="p-4 font-semibold text-slate-900"><?= admin_escape((string) $inq['name']) ?></td>
                  <td class="p-4 text-xs text-slate-600"><?= admin_escape((string) $inq['email']) ?><br><?= admin_escape((string) $inq['phone']) ?></td>
                  <td class="p-4 text-slate-600"><?= admin_escape((string) ($inq['service'] ?? 'General')) ?></td>
                  <td class="p-4 text-right"><a href="?section=inquiries" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">View Message</a></td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>

        <?php
        $applications = [];
        try {
            $applications = $db->query('SELECT * FROM job_applications ORDER BY id DESC LIMIT 100')->fetchAll();
        } catch (Throwable $e) {
            $applications = [];
        }
        ?>
        <div class="mt-8 bg-white rounded-2xl border border-slate-200 overflow-x-auto shadow-sm">
          <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
            <h3 class="font-semibold text-slate-900 text-sm">Job Applications (<?= count($applications) ?>)</h3>
          </div>
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase text-slate-500">
              <tr><th class="p-4">Applicant</th><th class="p-4">Position</th><th class="p-4">Contact</th><th class="p-4">Resume</th><th class="p-4">Date</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php if (empty($applications)): ?>
                <tr><td colspan="5" class="p-6 text-center text-slate-400 text-xs">No applications submitted yet.</td></tr>
              <?php else: ?>
                <?php foreach ($applications as $app): ?>
                  <tr class="hover:bg-slate-50/60">
                    <td class="p-4 font-semibold text-slate-900"><?= admin_escape((string) $app['name']) ?></td>
                    <td class="p-4 text-slate-700"><?= admin_escape((string) $app['position']) ?></td>
                    <td class="p-4 text-slate-600 text-xs"><?= admin_escape((string) $app['email']) ?><br><?= admin_escape((string) $app['phone']) ?></td>
                    <td class="p-4 text-xs">
                      <?php if (!empty($app['resume_path'])): ?>
                        <a href="<?= admin_escape((string) $app['resume_path']) ?>" target="_blank" class="text-sky-600 hover:underline font-semibold">Download CV</a>
                      <?php else: ?>
                        <span class="text-slate-400">—</span>
                      <?php endif; ?>
                    </td>
                    <td class="p-4 text-slate-500 text-xs"><?= admin_escape((string) $app['created_at']) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

      <?php elseif ($section === 'services'): ?>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
          <?php foreach ($rows as $r): ?>
            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm hover:shadow-md transition flex flex-col justify-between">
              <div>
                <div class="flex items-center justify-between mb-3">
                  <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-sky-50 text-sky-600 text-base">
                    <i class="<?= admin_escape((string) ($r['icon'] ?: 'fa-solid fa-server')) ?>"></i>
                  </span>
                  <div class="space-x-3">
                    <button type="button" onclick='openEditModal("services", <?= json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="text-sky-600 hover:underline text-xs font-semibold cursor-pointer">Edit</button>
                    <form method="post" class="inline"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="delete_service"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="text-rose-600 hover:underline text-xs font-semibold cursor-pointer">Delete</button></form>
                  </div>
                </div>
                <h3 class="text-base font-bold text-slate-900 mb-1.5"><?= admin_escape((string) $r['title']) ?></h3>
                <p class="text-sm text-slate-600 leading-relaxed mb-3"><?= admin_escape((string) $r['description']) ?></p>
                <?php if (!empty($r['features'])): ?>
                  <ul class="space-y-1.5 text-xs text-slate-600 pt-3 border-t border-slate-100">
                    <?php foreach (array_filter(array_map('trim', explode(',', (string) $r['features']))) as $feat): ?>
                      <li class="flex items-start gap-2"><span class="text-sky-600 font-bold">&#10003;</span><span><?= admin_escape($feat) ?></span></li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

      <?php elseif ($section === 'pricing_plans'): ?>
        <div class="grid md:grid-cols-3 gap-6 items-stretch">
          <?php foreach (array_reverse($rows) as $r): ?>
            <?php $featured = !empty($r['is_featured']); ?>
            <div class="relative bg-white rounded-2xl p-6 shadow-sm flex flex-col justify-between border <?= $featured ? 'border-sky-500 ring-2 ring-sky-500/20' : 'border-slate-200' ?>">
              <?php if ($featured): ?>
                <span class="absolute -top-3 left-1/2 -translate-x-1/2 px-3 py-0.5 rounded-full text-xs font-semibold bg-sky-600 text-white shadow-sm">Most Popular</span>
              <?php endif; ?>
              <div>
                <h3 class="text-lg font-bold text-slate-900"><?= admin_escape((string) $r['name']) ?></h3>
                <div class="mt-3 mb-5">
                  <span class="text-3xl font-extrabold text-sky-700"><?= admin_escape((string) $r['price']) ?></span>
                  <span class="text-sm text-slate-500">/<?= admin_escape((string) $r['billing_cycle']) ?></span>
                </div>
                <ul class="space-y-2 text-sm text-slate-600 mb-6">
                  <?php foreach (array_filter(array_map('trim', explode(',', (string) $r['features']))) as $feat): ?>
                    <li class="flex items-start gap-2"><span class="text-sky-600 font-bold">&#10003;</span><span><?= admin_escape($feat) ?></span></li>
                  <?php endforeach; ?>
                </ul>
              </div>
              <div class="pt-4 border-t border-slate-100 flex items-center justify-between">
                <button type="button" onclick='openEditModal("pricing_plans", <?= json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="rounded-xl bg-sky-50 hover:bg-sky-100 text-sky-700 px-4 py-2 text-xs font-semibold cursor-pointer">Edit Plan</button>
                <form method="post" class="inline"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="delete_plan"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="text-rose-600 hover:underline text-xs font-semibold cursor-pointer">Delete</button></form>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

      <?php elseif ($section === 'articles'): ?>
        <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto shadow-sm">
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase text-slate-500">
              <tr><th class="p-4">Image</th><th class="p-4">Title</th><th class="p-4">Category</th><th class="p-4 text-right">Actions</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php foreach ($rows as $r): ?>
                <tr class="hover:bg-slate-50/60">
                  <td class="p-4"><img src="<?= admin_escape((string) ($r['image'] ?: 'image/blog1.jpg')) ?>" alt="" class="h-12 w-16 object-cover rounded-lg border border-slate-200"></td>
                  <td class="p-4 font-semibold text-slate-900"><?= admin_escape((string) $r['title']) ?></td>
                  <td class="p-4"><span class="px-2.5 py-1 rounded-full text-xs font-medium bg-slate-100 text-slate-700"><?= admin_escape((string) $r['category']) ?></span></td>
                  <td class="p-4 text-right whitespace-nowrap space-x-3">
                    <button type="button" onclick='openEditModal("articles", <?= json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="text-sky-600 hover:underline text-xs font-semibold cursor-pointer">Edit</button>
                    <form method="post" class="inline"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="delete_article"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="text-rose-600 hover:underline text-xs font-semibold cursor-pointer">Delete</button></form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <?php
        $applications = [];
        try {
            $applications = $db->query('SELECT * FROM job_applications ORDER BY id DESC LIMIT 100')->fetchAll();
        } catch (Throwable $e) {
            $applications = [];
        }
        ?>
        <div class="mt-8 bg-white rounded-2xl border border-slate-200 overflow-x-auto shadow-sm">
          <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
            <h3 class="font-semibold text-slate-900 text-sm">Job Applications (<?= count($applications) ?>)</h3>
          </div>
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase text-slate-500">
              <tr><th class="p-4">Applicant</th><th class="p-4">Position</th><th class="p-4">Contact</th><th class="p-4">Resume</th><th class="p-4">Date</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php if (empty($applications)): ?>
                <tr><td colspan="5" class="p-6 text-center text-slate-400 text-xs">No applications submitted yet.</td></tr>
              <?php else: ?>
                <?php foreach ($applications as $app): ?>
                  <tr class="hover:bg-slate-50/60">
                    <td class="p-4 font-semibold text-slate-900"><?= admin_escape((string) $app['name']) ?></td>
                    <td class="p-4 text-slate-700"><?= admin_escape((string) $app['position']) ?></td>
                    <td class="p-4 text-slate-600 text-xs"><?= admin_escape((string) $app['email']) ?><br><?= admin_escape((string) $app['phone']) ?></td>
                    <td class="p-4 text-xs">
                      <?php if (!empty($app['resume_path'])): ?>
                        <a href="<?= admin_escape((string) $app['resume_path']) ?>" target="_blank" class="text-sky-600 hover:underline font-semibold">Download CV</a>
                      <?php else: ?>
                        <span class="text-slate-400">—</span>
                      <?php endif; ?>
                    </td>
                    <td class="p-4 text-slate-500 text-xs"><?= admin_escape((string) $app['created_at']) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

      <?php elseif ($section === 'testimonials'): ?>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
          <?php foreach ($rows as $r): ?>
            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm flex flex-col justify-between">
              <div>
                <div class="text-amber-400 text-sm mb-3"><?= str_repeat('&#9733;', max(1, min(5, (int) ($r['rating'] ?? 5)))) ?></div>
                <p class="text-sm text-slate-600 italic leading-relaxed mb-4">"<?= admin_escape((string) $r['quote']) ?>"</p>
              </div>
              <div class="pt-4 border-t border-slate-100 flex items-center justify-between">
                <div>
                  <div class="text-sm font-bold text-slate-900"><?= admin_escape((string) $r['client_name']) ?></div>
                  <div class="text-xs text-slate-500"><?= admin_escape((string) ($r['company'] ?? '')) ?></div>
                </div>
                <div class="space-x-2">
                  <button type="button" onclick='openEditModal("testimonials", <?= json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="text-sky-600 hover:underline text-xs font-semibold cursor-pointer">Edit</button>
                  <form method="post" class="inline"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="delete_testimonial"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="text-rose-600 hover:underline text-xs font-semibold cursor-pointer">Delete</button></form>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

      <?php elseif ($section === 'jobs'): ?>
        <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto shadow-sm">
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase text-slate-500">
              <tr><th class="p-4">Title</th><th class="p-4">Department</th><th class="p-4">Location</th><th class="p-4 text-right">Actions</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php foreach ($rows as $r): ?>
                <tr class="hover:bg-slate-50/60">
                  <td class="p-4 font-semibold text-slate-900"><?= admin_escape((string) $r['title']) ?></td>
                  <td class="p-4 text-slate-600"><?= admin_escape((string) $r['department']) ?></td>
                  <td class="p-4 text-slate-600"><?= admin_escape((string) $r['location']) ?></td>
                  <td class="p-4 text-right whitespace-nowrap space-x-3">
                    <button type="button" onclick='openEditModal("jobs", <?= json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="text-sky-600 hover:underline text-xs font-semibold cursor-pointer">Edit</button>
                    <form method="post" class="inline"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="delete_job"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="text-rose-600 hover:underline text-xs font-semibold cursor-pointer">Delete</button></form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <?php
        $applications = [];
        try {
            $applications = $db->query('SELECT * FROM job_applications ORDER BY id DESC LIMIT 100')->fetchAll();
        } catch (Throwable $e) {
            $applications = [];
        }
        ?>
        <div class="mt-8 bg-white rounded-2xl border border-slate-200 overflow-x-auto shadow-sm">
          <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
            <h3 class="font-semibold text-slate-900 text-sm">Job Applications (<?= count($applications) ?>)</h3>
          </div>
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase text-slate-500">
              <tr><th class="p-4">Applicant</th><th class="p-4">Position</th><th class="p-4">Contact</th><th class="p-4">Resume</th><th class="p-4">Date</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php if (empty($applications)): ?>
                <tr><td colspan="5" class="p-6 text-center text-slate-400 text-xs">No applications submitted yet.</td></tr>
              <?php else: ?>
                <?php foreach ($applications as $app): ?>
                  <tr class="hover:bg-slate-50/60">
                    <td class="p-4 font-semibold text-slate-900"><?= admin_escape((string) $app['name']) ?></td>
                    <td class="p-4 text-slate-700"><?= admin_escape((string) $app['position']) ?></td>
                    <td class="p-4 text-slate-600 text-xs"><?= admin_escape((string) $app['email']) ?><br><?= admin_escape((string) $app['phone']) ?></td>
                    <td class="p-4 text-xs">
                      <?php if (!empty($app['resume_path'])): ?>
                        <a href="<?= admin_escape((string) $app['resume_path']) ?>" target="_blank" class="text-sky-600 hover:underline font-semibold">Download CV</a>
                      <?php else: ?>
                        <span class="text-slate-400">—</span>
                      <?php endif; ?>
                    </td>
                    <td class="p-4 text-slate-500 text-xs"><?= admin_escape((string) $app['created_at']) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

      <?php elseif ($section === 'inquiries'): ?>
        <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto shadow-sm">
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase text-slate-500">
              <tr><th class="p-4">Name</th><th class="p-4">Contact</th><th class="p-4">Message</th><th class="p-4">Status</th><th class="p-4 text-right">Action</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php foreach ($rows as $r): ?>
                <tr>
                  <td class="p-4 font-semibold"><?= admin_escape((string) $r['name']) ?></td>
                  <td class="p-4 text-slate-600"><?= admin_escape((string) $r['email']) ?><br><?= admin_escape((string) $r['phone']) ?></td>
                  <td class="p-4 text-slate-600"><?= admin_escape((string) $r['message']) ?></td>
                  <td class="p-4"><span class="px-2.5 py-0.5 rounded-full text-xs font-semibold <?= $r['status'] === 'new' ? 'bg-sky-100 text-sky-700' : 'bg-slate-100 text-slate-600' ?>"><?= admin_escape((string) $r['status']) ?></span></td>
                  <td class="p-4 text-right space-x-2">
                    <?php if ($r['status'] === 'new'): ?>
                      <form method="post" class="inline"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="mark_inquiry_read"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="text-sky-600 hover:underline text-xs font-semibold cursor-pointer">Mark Read</button></form>
                    <?php endif; ?>
                    <form method="post" class="inline"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="delete_inquiry"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="text-rose-600 hover:underline text-xs font-semibold cursor-pointer">Delete</button></form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <?php
        $applications = [];
        try {
            $applications = $db->query('SELECT * FROM job_applications ORDER BY id DESC LIMIT 100')->fetchAll();
        } catch (Throwable $e) {
            $applications = [];
        }
        ?>
        <div class="mt-8 bg-white rounded-2xl border border-slate-200 overflow-x-auto shadow-sm">
          <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
            <h3 class="font-semibold text-slate-900 text-sm">Job Applications (<?= count($applications) ?>)</h3>
          </div>
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase text-slate-500">
              <tr><th class="p-4">Applicant</th><th class="p-4">Position</th><th class="p-4">Contact</th><th class="p-4">Resume</th><th class="p-4">Date</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php if (empty($applications)): ?>
                <tr><td colspan="5" class="p-6 text-center text-slate-400 text-xs">No applications submitted yet.</td></tr>
              <?php else: ?>
                <?php foreach ($applications as $app): ?>
                  <tr class="hover:bg-slate-50/60">
                    <td class="p-4 font-semibold text-slate-900"><?= admin_escape((string) $app['name']) ?></td>
                    <td class="p-4 text-slate-700"><?= admin_escape((string) $app['position']) ?></td>
                    <td class="p-4 text-slate-600 text-xs"><?= admin_escape((string) $app['email']) ?><br><?= admin_escape((string) $app['phone']) ?></td>
                    <td class="p-4 text-xs">
                      <?php if (!empty($app['resume_path'])): ?>
                        <a href="<?= admin_escape((string) $app['resume_path']) ?>" target="_blank" class="text-sky-600 hover:underline font-semibold">Download CV</a>
                      <?php else: ?>
                        <span class="text-slate-400">—</span>
                      <?php endif; ?>
                    </td>
                    <td class="p-4 text-slate-500 text-xs"><?= admin_escape((string) $app['created_at']) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

      <?php elseif ($section === 'site_settings'): ?>
        <form method="post" class="bg-white rounded-2xl border border-slate-200 p-5 mb-6 grid sm:grid-cols-3 gap-4 shadow-sm">
          <input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>">
          <input type="hidden" name="action" value="save_setting">
          <input id="setting_key_input" name="setting_key" required placeholder="Setting Key" class="rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
          <input id="setting_value_input" name="setting_value" required placeholder="Setting Value" class="rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
          <button type="submit" class="rounded-xl bg-sky-600 text-white font-semibold text-sm px-4 py-2 hover:bg-sky-700 cursor-pointer">Save Setting</button>
        </form>
        <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto shadow-sm">
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase text-slate-500">
              <tr><th class="p-4">Key</th><th class="p-4">Value</th><th class="p-4 text-right">Action</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php foreach ($rows as $r): ?>
                <tr>
                  <td class="p-4 font-mono text-xs"><?= admin_escape((string) $r['setting_key']) ?></td>
                  <td class="p-4 text-slate-600"><?= admin_escape((string) $r['setting_value']) ?></td>
                  <td class="p-4 text-right">
                    <button type="button" onclick='editSetting(<?= json_encode($r["setting_key"]) ?>, <?= json_encode($r["setting_value"]) ?>)' class="text-sky-600 hover:underline text-xs font-semibold cursor-pointer">Edit</button>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <?php
        $applications = [];
        try {
            $applications = $db->query('SELECT * FROM job_applications ORDER BY id DESC LIMIT 100')->fetchAll();
        } catch (Throwable $e) {
            $applications = [];
        }
        ?>
        <div class="mt-8 bg-white rounded-2xl border border-slate-200 overflow-x-auto shadow-sm">
          <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
            <h3 class="font-semibold text-slate-900 text-sm">Job Applications (<?= count($applications) ?>)</h3>
          </div>
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase text-slate-500">
              <tr><th class="p-4">Applicant</th><th class="p-4">Position</th><th class="p-4">Contact</th><th class="p-4">Resume</th><th class="p-4">Date</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php if (empty($applications)): ?>
                <tr><td colspan="5" class="p-6 text-center text-slate-400 text-xs">No applications submitted yet.</td></tr>
              <?php else: ?>
                <?php foreach ($applications as $app): ?>
                  <tr class="hover:bg-slate-50/60">
                    <td class="p-4 font-semibold text-slate-900"><?= admin_escape((string) $app['name']) ?></td>
                    <td class="p-4 text-slate-700"><?= admin_escape((string) $app['position']) ?></td>
                    <td class="p-4 text-slate-600 text-xs"><?= admin_escape((string) $app['email']) ?><br><?= admin_escape((string) $app['phone']) ?></td>
                    <td class="p-4 text-xs">
                      <?php if (!empty($app['resume_path'])): ?>
                        <a href="<?= admin_escape((string) $app['resume_path']) ?>" target="_blank" class="text-sky-600 hover:underline font-semibold">Download CV</a>
                      <?php else: ?>
                        <span class="text-slate-400">—</span>
                      <?php endif; ?>
                    </td>
                    <td class="p-4 text-slate-500 text-xs"><?= admin_escape((string) $app['created_at']) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

      <?php elseif ($section === 'admin_users'): ?>
        <form method="post" class="bg-white rounded-2xl border border-slate-200 p-5 mb-6 grid sm:grid-cols-4 gap-4 shadow-sm">
          <input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>">
          <input type="hidden" name="action" value="add_admin">
          <input name="username" required placeholder="Username" class="rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
          <input name="email" type="email" placeholder="Email" class="rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
          <input name="password" type="password" required placeholder="Password (min 8 chars)" class="rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
          <button type="submit" class="rounded-xl bg-sky-600 text-white font-semibold text-sm px-4 py-2 hover:bg-sky-700 cursor-pointer">Add Admin</button>
        </form>
        <div class="grid lg:grid-cols-2 gap-6">
          <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto shadow-sm">
            <div class="p-4 border-b border-slate-200 font-semibold text-sm">Admin Users</div>
            <table class="w-full text-sm text-left">
              <tbody class="divide-y divide-slate-100">
                <?php foreach ($rows as $r): ?>
                  <tr><td class="p-4 font-semibold"><?= admin_escape((string) $r['username']) ?></td><td class="p-4 text-slate-600"><?= admin_escape((string) ($r['email'] ?? '')) ?></td></tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto shadow-sm">
            <div class="p-4 border-b border-slate-200 font-semibold text-sm">Recent Login Attempts</div>
            <table class="w-full text-sm text-left">
              <tbody class="divide-y divide-slate-100">
                <?php foreach ($loginLogs as $log): ?>
                  <tr>
                    <td class="p-4"><?= admin_escape((string) $log['username']) ?></td>
                    <td class="p-4 text-xs text-slate-500"><?= admin_escape((string) $log['ip_address']) ?></td>
                    <td class="p-4"><span class="text-xs font-semibold <?= $log['success'] ? 'text-emerald-600' : 'text-rose-600' ?>"><?= $log['success'] ? 'Success' : 'Failed' ?></span></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>

      <?php elseif ($section === 'change_password'): ?>
        <form method="post" class="bg-white rounded-2xl border border-slate-200 p-6 max-w-md space-y-4 shadow-sm">
          <input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>">
          <input type="hidden" name="action" value="change_password">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Current Password</label>
            <input type="password" name="current_password" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">New Password (min 8 chars)</label>
            <input type="password" name="new_password" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Confirm New Password</label>
            <input type="password" name="confirm_password" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
          </div>
          <button type="submit" class="rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-semibold px-5 py-2.5 text-sm cursor-pointer">Update Password</button>
        </form>

      <?php elseif ($section === 'cms'): ?>
        <?php
          $catalog = cms_catalog();
          $overrides = $db !== null ? cms_overrides($db) : [];
          $cmsPage = is_string($_GET['page'] ?? null) ? $_GET['page'] : 'index';
        ?>
        <div class="flex flex-wrap gap-2 mb-6">
          <?php foreach (['global' => 'Site-wide', 'index' => 'Home', 'about' => 'About', 'services' => 'Services', 'plans' => 'Plans', 'blog' => 'Blog', 'contact' => 'Contact'] as $pSlug => $pLabel): ?>
            <a href="?section=cms&page=<?= $pSlug ?>" class="px-3 py-1.5 rounded-lg text-xs font-semibold <?= $cmsPage === $pSlug ? 'bg-sky-600 text-white' : 'bg-white border border-slate-200 text-slate-700' ?>"><?= $pLabel ?></a>
          <?php endforeach; ?>
        </div>
        <form method="post" enctype="multipart/form-data" class="space-y-4">
          <input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>">
          <input type="hidden" name="action" value="save_cms">
          <input type="hidden" name="page" value="<?= admin_escape($cmsPage) ?>">
          <?php foreach ($catalog as $key => $item): if (($item['page'] ?? '') !== $cmsPage) continue; $val = $overrides[$key] ?? $item['default']; ?>
            <div class="bg-white rounded-2xl border border-slate-200 p-4">
              <label class="block text-sm font-semibold mb-2"><?= admin_escape($item['label']) ?></label>
              <input type="text" name="values[<?= admin_escape($key) ?>]" value="<?= admin_escape($val) ?>" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
          <?php endforeach; ?>
          <button type="submit" class="rounded-xl bg-sky-600 text-white font-semibold px-6 py-2.5 text-sm hover:bg-sky-700 cursor-pointer">Save CMS Changes</button>
        </form>
      <?php endif; ?>
    </main>
    </div>
  </div>

  <!-- Reusable Add/Edit Modal -->
  <div id="crud-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-xl max-h-[90vh] overflow-y-auto">
      <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
        <h2 id="modal-title" class="text-lg font-bold text-slate-900">Add Item</h2>
        <button type="button" onclick="closeModal()" class="text-slate-400 hover:text-slate-700 text-xl font-bold cursor-pointer">&times;</button>
      </div>
      <form id="modal-form" method="post" enctype="multipart/form-data" class="p-6 space-y-4">
        <input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>">
        <input type="hidden" id="modal-action" name="action" value="">
        <input type="hidden" id="modal-id" name="id" value="">
        <div id="modal-fields" class="space-y-4"></div>
        <div class="flex justify-end gap-3 pt-4 border-t border-slate-100">
          <button type="button" onclick="closeModal()" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">Cancel</button>
          <button type="submit" class="rounded-xl bg-sky-600 hover:bg-sky-700 text-white px-5 py-2 text-sm font-semibold shadow-sm cursor-pointer">Save</button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<script>
  const articleCategories = <?= json_encode($categories) ?>;

  function togglePassword(id, btn) {
    const input = document.getElementById(id);
    if (!input) return;
    const isPassword = input.type === 'password';
    input.type = isPassword ? 'text' : 'password';
    btn.textContent = isPassword ? 'Hide' : 'Show';
  }

  function editSetting(key, val) {
    document.getElementById('setting_key_input').value = key;
    document.getElementById('setting_value_input').value = val;
    document.getElementById('setting_value_input').focus();
  }

  function closeModal() {
    const m = document.getElementById('crud-modal');
    m.classList.add('hidden');
    m.classList.remove('flex');
  }

  function previewArticleImg(input) {
    const file = input.files && input.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = function (e) {
      const img = document.getElementById('article-img-preview');
      if (img) img.src = e.target.result;
    };
    reader.readAsDataURL(file);
  }

  function openAddModal(section) {
    openEditModal(section, null);
  }

  function openEditModal(section, data) {
    const isEdit = data !== null;
    const modal = document.getElementById('crud-modal');
    const titleEl = document.getElementById('modal-title');
    const actionEl = document.getElementById('modal-action');
    const idEl = document.getElementById('modal-id');
    const fieldsEl = document.getElementById('modal-fields');
    idEl.value = isEdit ? data.id : '';

    let html = '';
    const v = (k, def = '') => isEdit && data[k] !== undefined && data[k] !== null ? String(data[k]).replace(/"/g, '&quot;') : def;

    if (section === 'services') {
      titleEl.textContent = isEdit ? 'Edit Service' : 'Add New Service';
      actionEl.value = isEdit ? 'update_service' : 'add_service';
      html = `
        <div><label class="block text-xs font-semibold text-slate-700 mb-1">Service Title</label><input name="title" required value="${v('title')}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm"></div>
        <div><label class="block text-xs font-semibold text-slate-700 mb-1">Icon Class (FontAwesome)</label><input name="icon" value="${v('icon', 'fa-solid fa-server')}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm"></div>
        <div><label class="block text-xs font-semibold text-slate-700 mb-1">Description</label><textarea name="description" rows="2" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">${isEdit ? (data.description || '') : ''}</textarea></div>
        <div><label class="block text-xs font-semibold text-slate-700 mb-1">Bullet Options (comma separated)</label><textarea name="features" rows="3" placeholder="Remote & onsite support, Hardware troubleshooting..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">${isEdit ? (data.features || '') : ''}</textarea></div>
      `;
    } else if (section === 'pricing_plans') {
      titleEl.textContent = isEdit ? 'Edit Pricing Plan' : 'Add Pricing Plan';
      actionEl.value = isEdit ? 'update_plan' : 'add_plan';
      html = `
        <div class="grid grid-cols-2 gap-4">
          <div><label class="block text-xs font-semibold text-slate-700 mb-1">Plan Name</label><input name="name" required value="${v('name')}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm"></div>
          <div><label class="block text-xs font-semibold text-slate-700 mb-1">Price</label><input name="price" required value="${v('price')}" placeholder="$99" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm"></div>
        </div>
        <div><label class="block text-xs font-semibold text-slate-700 mb-1">Billing Cycle</label><input name="billing_cycle" value="${v('billing_cycle', 'Monthly')}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm"></div>
        <div><label class="block text-xs font-semibold text-slate-700 mb-1">Features (comma separated)</label><textarea name="features" rows="3" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">${isEdit ? (data.features || '') : ''}</textarea></div>
        <label class="inline-flex items-center gap-2 text-sm font-medium text-slate-700"><input type="checkbox" name="is_featured" ${isEdit && Number(data.is_featured) === 1 ? 'checked' : ''} class="rounded border-slate-300"> Mark as Featured Plan</label>
      `;
    } else if (section === 'articles') {
      titleEl.textContent = isEdit ? 'Edit Article' : 'Publish New Article';
      actionEl.value = isEdit ? 'update_article' : 'add_article';
      const catOptions = articleCategories.map(c => `<option value="${c}" ${isEdit && data.category === c ? 'selected' : ''}>${c}</option>`).join('');
      html = `
        <div><label class="block text-xs font-semibold text-slate-700 mb-1">Article Title</label><input name="title" required value="${v('title')}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm"></div>
        <div class="grid grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Category</label>
            <select name="category_select" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm bg-white">${catOptions}</select>
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Or Add New Category</label>
            <input name="category_new" placeholder="Custom category..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
          </div>
        </div>
        <div><label class="block text-xs font-semibold text-slate-700 mb-1">Read Time</label><input name="read_time" value="${v('read_time', '4 min read')}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm"></div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Featured Image</label>
          <div class="flex items-center gap-4">
            <img id="article-img-preview" src="${v('image', 'image/blog1.jpg')}" class="h-16 w-24 object-cover rounded-xl border border-slate-200 bg-slate-100">
            <div class="flex-1 space-y-2">
              <input type="file" name="article_image" accept="image/*" onchange="previewArticleImg(this)" class="block w-full text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-sky-50 file:text-sky-700">
              <input name="image_url" value="${v('image', 'image/blog1.jpg')}" placeholder="Or image path/URL" class="w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs">
            </div>
          </div>
        </div>
        <div><label class="block text-xs font-semibold text-slate-700 mb-1">Short Excerpt</label><input name="excerpt" required value="${v('excerpt')}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm"></div>
        <div><label class="block text-xs font-semibold text-slate-700 mb-1">Full Content</label><textarea name="content" rows="4" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">${isEdit ? (data.content || '') : ''}</textarea></div>
      `;
    } else if (section === 'testimonials') {
      titleEl.textContent = isEdit ? 'Edit Testimonial' : 'Add Testimonial';
      actionEl.value = isEdit ? 'update_testimonial' : 'add_testimonial';
      html = `
        <div class="grid grid-cols-2 gap-4">
          <div><label class="block text-xs font-semibold text-slate-700 mb-1">Client Name</label><input name="client_name" required value="${v('client_name')}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm"></div>
          <div><label class="block text-xs font-semibold text-slate-700 mb-1">Company</label><input name="company" value="${v('company')}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm"></div>
        </div>
        <div><label class="block text-xs font-semibold text-slate-700 mb-1">Rating (1-5)</label><input name="rating" type="number" min="1" max="5" value="${v('rating', '5')}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm"></div>
        <div><label class="block text-xs font-semibold text-slate-700 mb-1">Quote</label><textarea name="quote" rows="3" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">${isEdit ? (data.quote || '') : ''}</textarea></div>
      `;
    } else if (section === 'jobs') {
      titleEl.textContent = isEdit ? 'Edit Job Opening' : 'Post New Job';
      actionEl.value = isEdit ? 'update_job' : 'add_job';
      html = `
        <div><label class="block text-xs font-semibold text-slate-700 mb-1">Job Title</label><input name="title" required value="${v('title')}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm"></div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Department / Designation</label>
            <div class="flex items-center gap-1.5">
              <select name="department" id="job-dept-select" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"></select>
              <button type="button" onclick="addJobDept()" title="Add New" class="px-2.5 py-2 rounded-xl bg-sky-50 text-sky-600 hover:bg-sky-100 text-xs font-semibold shrink-0"><i class="fa-solid fa-plus"></i></button>
              <button type="button" onclick="deleteJobDept()" title="Delete Selected" class="px-2.5 py-2 rounded-xl bg-rose-50 text-rose-600 hover:bg-rose-100 text-xs font-semibold shrink-0"><i class="fa-solid fa-trash"></i></button>
            </div>
          </div>
          <div><label class="block text-xs font-semibold text-slate-700 mb-1">Location</label><input name="location" value="${v('location', 'Dhaka, Bangladesh')}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></div>
        </div>
        <div class="grid grid-cols-3 gap-3">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Employment Type</label>
            <select name="employment_type" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
              <option value="Permanent" ${v('employment_type','Permanent')==='Permanent'?'selected':''}>Permanent</option>
              <option value="Contractual" ${v('employment_type')==='Contractual'?'selected':''}>Contractual</option>
              <option value="Internship" ${v('employment_type')==='Internship'?'selected':''}>Internship</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Work Mode</label>
            <select name="work_mode" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
              <option value="On-site" ${v('work_mode','On-site')==='On-site'?'selected':''}>On-site</option>
              <option value="Remote" ${v('work_mode')==='Remote'?'selected':''}>Remote</option>
              <option value="Hybrid" ${v('work_mode')==='Hybrid'?'selected':''}>Hybrid</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Schedule</label>
            <select name="schedule_type" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white">
              <option value="Full-time" ${v('schedule_type','Full-time')==='Full-time'?'selected':''}>Full-time</option>
              <option value="Part-time" ${v('schedule_type')==='Part-time'?'selected':''}>Part-time</option>
              <option value="Hourly" ${v('schedule_type')==='Hourly'?'selected':''}>Hourly</option>
            </select>
          </div>
        </div>
        <div><label class="block text-xs font-semibold text-slate-700 mb-1">Description</label><textarea name="description" rows="3" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">${isEdit ? (data.description || '') : ''}</textarea></div>
      `;
    }

    fieldsEl.innerHTML = html;
    if (section === 'jobs') {
      initJobDeptSelect(v('department', 'IT Support & Helpdesk'));
    }
    modal.classList.remove('hidden');
    modal.classList.add('flex');
  }

  const DEFAULT_JOB_DEPTS = [
    'IT Support & Helpdesk',
    'Network & Server Setup',
    'CCTV & Security',
    'Access Control & Biometrics',
    'Web & App Development',
    'Cloud & Infrastructure',
    'Sales & Marketing'
  ];

  function getJobDepts() {
    try {
      const saved = JSON.parse(localStorage.getItem('techaid_job_departments') || 'null');
      if (Array.isArray(saved) && saved.length > 0) return saved;
    } catch {}
    return [...DEFAULT_JOB_DEPTS];
  }

  function saveJobDepts(list) {
    localStorage.setItem('techaid_job_departments', JSON.stringify(list));
  }

  function initJobDeptSelect(selectedVal) {
    const sel = document.getElementById('job-dept-select');
    if (!sel) return;
    const depts = getJobDepts();
    if (selectedVal && !depts.includes(selectedVal)) {
      depts.unshift(selectedVal);
    }
    sel.innerHTML = depts.map(d => `<option value="${d.replace(/"/g, '&quot;')}" ${d === selectedVal ? 'selected' : ''}>${d}</option>`).join('');
  }

  function addJobDept() {
    const name = prompt('Enter new Department / Designation:');
    if (!name || !name.trim()) return;
    const clean = name.trim();
    const depts = getJobDepts();
    if (!depts.includes(clean)) {
      depts.push(clean);
      saveJobDepts(depts);
    }
    initJobDeptSelect(clean);
  }

  function deleteJobDept() {
    const sel = document.getElementById('job-dept-select');
    if (!sel || !sel.value) return;
    const current = sel.value;
    if (!confirm(`Remove "${current}" from the dropdown list?`)) return;
    const depts = getJobDepts().filter(d => d !== current);
    saveJobDepts(depts.length ? depts : [...DEFAULT_JOB_DEPTS]);
    initJobDeptSelect(depts[0] || DEFAULT_JOB_DEPTS[0]);
  }
</script>
</body>
</html>
