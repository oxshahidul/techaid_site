<?php

declare(strict_types=1);

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
]);

require_once dirname(__DIR__) . '/config/db.php';

if (empty($_SESSION['chatbot_csrf'])) {
    $_SESSION['chatbot_csrf'] = bin2hex(random_bytes(16));
}

function h(string $v): string
{
    return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
}

$pdo = chatbot_db();
$error = '';
$notice = '';

if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    $u = trim((string) ($_POST['username'] ?? ''));
    $p = (string) ($_POST['password'] ?? '');
    $stmt = $pdo->prepare('SELECT id, username, password_hash FROM admins WHERE username = ? LIMIT 1');
    $stmt->execute([$u]);
    $admin = $stmt->fetch();
    if ($admin && password_verify($p, $admin['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['chatbot_admin_id'] = (int) $admin['id'];
        $_SESSION['chatbot_admin_user'] = $admin['username'];
        header('Location: index.php');
        exit;
    }
    $error = 'Invalid username or password.';
}

$loggedIn = !empty($_SESSION['chatbot_admin_id']);

if ($loggedIn && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['chatbot_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        die('Invalid CSRF token.');
    }
    $act = $_POST['action'] ?? '';
    if ($act === 'update_lead_status') {
        $stmt = $pdo->prepare('UPDATE customer_leads SET status = ? WHERE id = ?');
        $stmt->execute([trim((string) $_POST['status']), (int) $_POST['id']]);
        $notice = 'Lead status updated.';
    } elseif ($act === 'save_settings') {
        $stmt = $pdo->prepare('REPLACE INTO chatbot_settings (setting_key, setting_value) VALUES (?, ?)');
        $stmt->execute(['gemini_model', trim((string) ($_POST['gemini_model'] ?? 'gemini-2.5-flash'))]);
        $stmt->execute(['chatbot_enabled', isset($_POST['chatbot_enabled']) ? '1' : '0']);
        $notice = 'Settings saved.';
    }
}

$tab = $_GET['tab'] ?? 'overview';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>TechAid AI Assistant — Admin Dashboard</title>
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen">
<?php if (!$loggedIn): ?>
  <div class="min-h-screen flex items-center justify-center p-4">
    <form method="post" class="bg-white p-8 rounded-2xl shadow-lg border border-slate-200 w-full max-w-sm space-y-4">
      <input type="hidden" name="action" value="login">
      <h1 class="text-xl font-bold text-slate-900">TechAid AI Admin</h1>
      <p class="text-xs text-slate-500">Default: admin / admin123</p>
      <?php if ($error): ?><div class="text-xs bg-rose-50 text-rose-700 p-3 rounded-xl"><?= h($error) ?></div><?php endif; ?>
      <input name="username" required placeholder="Username" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
      <input name="password" type="password" required placeholder="Password" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
      <button class="w-full bg-blue-700 hover:bg-blue-800 text-white font-semibold py-2.5 rounded-xl text-sm">Sign In</button>
    </form>
  </div>
<?php else:
  $totalConv = (int) $pdo->query('SELECT COUNT(*) FROM chat_sessions')->fetchColumn();
  $totalLeads = (int) $pdo->query('SELECT COUNT(*) FROM customer_leads')->fetchColumn();
  $newLeads = (int) $pdo->query("SELECT COUNT(*) FROM customer_leads WHERE status = 'New'")->fetchColumn();
  $totalQuotes = (int) $pdo->query('SELECT COUNT(*) FROM quotation_requests')->fetchColumn();
?>
  <header class="bg-slate-900 text-white px-6 py-4 flex flex-wrap items-center justify-between gap-4">
    <div class="font-bold text-lg">TechAid AI Assistant — Admin</div>
    <nav class="flex flex-wrap gap-3 text-xs">
      <a href="?tab=overview" class="px-3 py-1.5 rounded-lg <?= $tab==='overview'?'bg-blue-600':'bg-slate-800' ?>">Overview</a>
      <a href="?tab=leads" class="px-3 py-1.5 rounded-lg <?= $tab==='leads'?'bg-blue-600':'bg-slate-800' ?>">Leads (<?= $totalLeads ?>)</a>
      <a href="?tab=conversations" class="px-3 py-1.5 rounded-lg <?= $tab==='conversations'?'bg-blue-600':'bg-slate-800' ?>">Conversations</a>
      <a href="?tab=services" class="px-3 py-1.5 rounded-lg <?= $tab==='services'?'bg-blue-600':'bg-slate-800' ?>">Services</a>
      <a href="?tab=settings" class="px-3 py-1.5 rounded-lg <?= $tab==='settings'?'bg-blue-600':'bg-slate-800' ?>">Settings</a>
      <a href="?logout=1" class="px-3 py-1.5 rounded-lg bg-rose-600">Logout</a>
    </nav>
  </header>

  <main class="max-w-6xl mx-auto p-6 space-y-6">
    <?php if ($notice): ?><div class="bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-3 rounded-xl text-sm"><?= h($notice) ?></div><?php endif; ?>

    <?php if ($tab === 'overview'): ?>
      <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white p-5 rounded-2xl border border-slate-200"><div class="text-xs text-slate-500">Total Conversations</div><div class="text-2xl font-bold mt-1"><?= $totalConv ?></div></div>
        <div class="bg-white p-5 rounded-2xl border border-slate-200"><div class="text-xs text-slate-500">Total Leads</div><div class="text-2xl font-bold mt-1"><?= $totalLeads ?></div></div>
        <div class="bg-white p-5 rounded-2xl border border-slate-200"><div class="text-xs text-slate-500">New Leads</div><div class="text-2xl font-bold text-blue-600 mt-1"><?= $newLeads ?></div></div>
        <div class="bg-white p-5 rounded-2xl border border-slate-200"><div class="text-xs text-slate-500">Quotation Requests</div><div class="text-2xl font-bold text-emerald-600 mt-1"><?= $totalQuotes ?></div></div>
      </div>

    <?php elseif ($tab === 'leads'):
      $leads = $pdo->query('SELECT * FROM customer_leads ORDER BY id DESC LIMIT 100')->fetchAll();
    ?>
      <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm text-left">
          <thead class="bg-slate-50 border-b text-xs uppercase text-slate-500">
            <tr><th class="p-4">Name</th><th class="p-4">Contact</th><th class="p-4">Service</th><th class="p-4">Status</th><th class="p-4">Date</th></tr>
          </thead>
          <tbody class="divide-y">
            <?php foreach ($leads as $l): ?>
              <tr>
                <td class="p-4 font-semibold"><?= h((string) $l['full_name']) ?></td>
                <td class="p-4 text-xs"><?= h((string) $l['phone']) ?><br><?= h((string) ($l['email'] ?? '')) ?></td>
                <td class="p-4"><?= h((string) ($l['required_service'] ?? '')) ?></td>
                <td class="p-4">
                  <form method="post" class="flex items-center gap-2">
                    <input type="hidden" name="csrf" value="<?= h($_SESSION['chatbot_csrf']) ?>">
                    <input type="hidden" name="action" value="update_lead_status">
                    <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
                    <select name="status" class="border rounded-lg px-2 py-1 text-xs">
                      <?php foreach (['New','Contacted','In Progress','Quotation Sent','Converted','Closed'] as $st): ?>
                        <option value="<?= $st ?>" <?= $l['status']===$st?'selected':'' ?>><?= $st ?></option>
                      <?php endforeach; ?>
                    </select>
                    <button class="text-xs bg-blue-600 text-white px-2.5 py-1 rounded-lg">Save</button>
                  </form>
                </td>
                <td class="p-4 text-xs text-slate-500"><?= h((string) $l['created_at']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

    <?php elseif ($tab === 'conversations'):
      $msgs = $pdo->query('SELECT session_id, sender, message, created_at FROM chat_messages ORDER BY id DESC LIMIT 50')->fetchAll();
    ?>
      <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm text-left">
          <thead class="bg-slate-50 border-b text-xs uppercase text-slate-500">
            <tr><th class="p-4">Session</th><th class="p-4">Sender</th><th class="p-4">Message</th><th class="p-4">Time</th></tr>
          </thead>
          <tbody class="divide-y">
            <?php foreach ($msgs as $m): ?>
              <tr>
                <td class="p-4 text-xs font-mono"><?= h(substr((string) $m['session_id'], 0, 12)) ?>...</td>
                <td class="p-4 text-xs font-semibold"><?= h((string) $m['sender']) ?></td>
                <td class="p-4 text-xs"><?= h((string) $m['message']) ?></td>
                <td class="p-4 text-xs text-slate-500"><?= h((string) $m['created_at']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

    <?php elseif ($tab === 'services'):
      $svcs = $pdo->query('SELECT * FROM services ORDER BY id ASC')->fetchAll();
    ?>
      <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm text-left">
          <thead class="bg-slate-50 border-b text-xs uppercase text-slate-500">
            <tr><th class="p-4">Service</th><th class="p-4">Target Customer</th><th class="p-4">Status</th></tr>
          </thead>
          <tbody class="divide-y">
            <?php foreach ($svcs as $s): ?>
              <tr>
                <td class="p-4 font-semibold"><?= h((string) $s['name']) ?><div class="text-xs text-slate-500 font-normal"><?= h((string) $s['short_description']) ?></div></td>
                <td class="p-4 text-xs"><?= h((string) ($s['target_customer'] ?? '')) ?></td>
                <td class="p-4 text-xs"><?= $s['is_active'] ? 'Active' : 'Inactive' ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

    <?php elseif ($tab === 'settings'):
      $model = $pdo->query("SELECT setting_value FROM chatbot_settings WHERE setting_key='gemini_model'")->fetchColumn() ?: 'gemini-2.5-flash';
      $enabled = $pdo->query("SELECT setting_value FROM chatbot_settings WHERE setting_key='chatbot_enabled'")->fetchColumn() !== '0';
    ?>
      <form method="post" class="bg-white p-6 rounded-2xl border border-slate-200 max-w-md space-y-4">
        <input type="hidden" name="csrf" value="<?= h($_SESSION['chatbot_csrf']) ?>">
        <input type="hidden" name="action" value="save_settings">
        <div>
          <label class="block text-xs font-semibold mb-1">Gemini Model</label>
          <input name="gemini_model" value="<?= h((string) $model) ?>" class="w-full border rounded-xl px-3 py-2 text-sm">
        </div>
        <label class="flex items-center gap-2 text-sm">
          <input type="checkbox" name="chatbot_enabled" <?= $enabled?'checked':'' ?>> Enable Chatbot
        </label>
        <button class="bg-blue-700 text-white px-5 py-2 rounded-xl text-sm font-semibold">Save Settings</button>
      </form>
    <?php endif; ?>
  </main>
<?php endif; ?>
</body>
</html>
