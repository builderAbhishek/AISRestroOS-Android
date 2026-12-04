<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

if (!empty($_SESSION['super_admin'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('index.php');
    $email = trim($_POST['email'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    $authenticated = false;
    $adminName = 'Super Admin';
    $adminUid = null;

    if (strcasecmp($email, SUPER_ADMIN_EMAIL) === 0 && hash_equals(SUPER_ADMIN_PASS, $password)) {
        $authenticated = true;
    } else {
        $stmt = $pdo->prepare("SELECT id, name, email, password, role, is_active FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $u = $stmt->fetch();
        if ($u && (int)$u['is_active'] === 1) {
            $passOk = password_verify($password, $u['password']) || hash_equals($u['password'], $password);
            if ($passOk && in_array(strtolower($u['role']), ['super_admin', 'admin', 'owner'], true)) {
                $authenticated = true;
                $adminName = $u['name'];
                $adminUid = (int)$u['id'];
            }
        }
    }

    if ($authenticated) {
        $_SESSION['super_admin'] = [
            'email' => $email,
            'name'  => $adminName,
            'uid'   => $adminUid,
            'time'  => time(),
        ];
        flash('success', "Swagat hai, {$adminName}!");
        header('Location: dashboard.php');
        exit;
    } else {
        $error = 'Galat email ya password.';
    }
}
$flashMsg = pull_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin Login — AIS Restro POS</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-900 flex items-center justify-center p-4">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl overflow-hidden">
        <div class="bg-indigo-600 px-8 py-6 text-white">
            <div class="text-xs uppercase tracking-wider text-indigo-200 font-semibold">AIS Restro POS</div>
            <h1 class="text-2xl font-bold mt-1">Super Admin Login</h1>
            <p class="text-sm text-indigo-100 mt-1">Apne sabhi restaurants, users aur billing ko control karein</p>
        </div>
        <div class="p-8">
            <?php if ($flashMsg): ?>
                <div class="mb-4 px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm"><?= h($flashMsg['message']) ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="mb-4 px-4 py-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm"><?= h($error) ?></div>
            <?php endif; ?>

            <form method="POST" class="space-y-4">
                <?= csrf_field() ?>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Email Address</label>
                    <input type="email" name="email" required placeholder="admin@aisrestro.local"
                           class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Password</label>
                    <input type="password" name="password" required placeholder="••••••••"
                           class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none text-sm">
                </div>
                <button type="submit"
                        class="w-full py-2.5 px-4 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-sm transition shadow">
                    Sign In to Dashboard
                </button>
            </form>
            <div class="mt-6 pt-4 border-t border-slate-100 text-xs text-slate-500">
                Default Admin: <code class="bg-slate-100 px-1.5 py-0.5 rounded">admin@aisrestro.local</code> / <code class="bg-slate-100 px-1.5 py-0.5 rounded">Admin@12345</code>
            </div>
        </div>
    </div>
</body>
</html>
