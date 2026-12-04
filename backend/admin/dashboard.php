<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'Dashboard';

$stats = [
    'restaurants' => (int)$pdo->query("SELECT COUNT(*) FROM restaurants")->fetchColumn(),
    'branches'    => (int)$pdo->query("SELECT COUNT(*) FROM branches")->fetchColumn(),
    'users'       => (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(),
    'tables'      => (int)$pdo->query("SELECT COUNT(*) FROM tables")->fetchColumn(),
    'occupied'    => (int)$pdo->query("SELECT COUNT(*) FROM tables WHERE status = 'OCCUPIED' OR is_occupied = 1")->fetchColumn(),
    'menu_items'  => (int)$pdo->query("SELECT COUNT(*) FROM menu_items")->fetchColumn(),
    'orders'      => (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn(),
    'revenue'     => (float)$pdo->query("SELECT COALESCE(SUM(grand_total), 0) FROM orders WHERE payment_status = 'PAID' OR status = 'COMPLETED'")->fetchColumn(),
    'expenses'    => (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM daily_purchases")->fetchColumn(),
];

$restaurants = $pdo->query("
    SELECT r.*, u.name AS owner_name,
           (SELECT COUNT(*) FROM branches b WHERE b.restaurant_id = r.id) AS branch_count,
           (SELECT COUNT(*) FROM tables t WHERE t.restaurant_id = r.id) AS table_count
    FROM restaurants r
    LEFT JOIN users u ON r.owner_id = u.id
    ORDER BY r.created_at DESC
")->fetchAll();

$recentLogs = $pdo->query("
    SELECT a.*, r.name AS restaurant_name, u.name AS user_name
    FROM audit_logs a
    LEFT JOIN restaurants r ON a.restaurant_id = r.id
    LEFT JOIN users u ON a.user_id = u.id
    ORDER BY a.id DESC LIMIT 10
")->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<!-- KPI Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
    <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
        <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">Total Restaurants</div>
        <div class="text-3xl font-bold text-slate-900 mt-2"><?= $stats['restaurants'] ?></div>
        <div class="text-xs text-indigo-600 mt-2 font-medium"><?= $stats['branches'] ?> Active Branches</div>
    </div>
    <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
        <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">Registered Users</div>
        <div class="text-3xl font-bold text-slate-900 mt-2"><?= $stats['users'] ?></div>
        <div class="text-xs text-slate-500 mt-2">Owners, Managers & Staff</div>
    </div>
    <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
        <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">Tables Status</div>
        <div class="text-3xl font-bold text-slate-900 mt-2"><?= $stats['occupied'] ?> <span class="text-base font-normal text-slate-400">/ <?= $stats['tables'] ?></span></div>
        <div class="text-xs text-amber-600 mt-2 font-medium">Occupied Tables Live</div>
    </div>
    <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
        <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">Paid Revenue</div>
        <div class="text-3xl font-bold text-emerald-600 mt-2">₹<?= number_format($stats['revenue'], 2) ?></div>
        <div class="text-xs text-slate-500 mt-2"><?= $stats['orders'] ?> Total Orders</div>
    </div>
</div>

<!-- Quick Shortcuts -->
<div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm mb-8">
    <h2 class="text-sm font-bold text-slate-700 mb-3">Quick Actions</h2>
    <div class="flex flex-wrap gap-3">
        <a href="restaurants.php" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium">+ Manage Restaurants</a>
        <a href="users.php" class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-sm font-medium">+ Manage Users</a>
        <a href="tables.php" class="px-4 py-2 rounded-lg bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 text-sm font-medium">Manage Tables</a>
        <a href="menu.php" class="px-4 py-2 rounded-lg bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 text-sm font-medium">Manage Menu</a>
        <a href="subscriptions.php" class="px-4 py-2 rounded-lg bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 text-sm font-medium">Plans & Subscriptions</a>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Restaurants Summary -->
    <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
            <h2 class="font-bold text-slate-800">Registered Restaurants</h2>
            <a href="restaurants.php" class="text-xs font-semibold text-indigo-600 hover:underline">View All →</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-slate-500 text-xs uppercase">
                    <tr>
                        <th class="px-5 py-3">ID</th>
                        <th class="px-5 py-3">Restaurant</th>
                        <th class="px-5 py-3">Owner</th>
                        <th class="px-5 py-3">Branches / Tables</th>
                        <th class="px-5 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($restaurants as $r): ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-5 py-3 font-mono text-xs text-slate-600"><?= h($r['id']) ?></td>
                        <td class="px-5 py-3 font-semibold text-slate-800"><?= h($r['name']) ?></td>
                        <td class="px-5 py-3 text-slate-600"><?= h($r['owner_name'] ?? '—') ?></td>
                        <td class="px-5 py-3 text-slate-600"><?= (int)$r['branch_count'] ?> Br / <?= (int)$r['table_count'] ?> Tbl</td>
                        <td class="px-5 py-3">
                            <span class="px-2 py-0.5 rounded-full text-xs font-medium <?= $r['is_active'] ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' ?>">
                                <?= $r['is_active'] ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Recent Audit Logs -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
            <h2 class="font-bold text-slate-800">Recent Activity</h2>
            <a href="settings.php" class="text-xs font-semibold text-indigo-600 hover:underline">All Logs →</a>
        </div>
        <div class="divide-y divide-slate-100 max-h-96 overflow-y-auto">
            <?php foreach ($recentLogs as $log): ?>
            <div class="px-5 py-3">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold px-2 py-0.5 rounded bg-indigo-50 text-indigo-700"><?= h($log['action']) ?></span>
                    <span class="text-[11px] text-slate-400"><?= h($log['created_at']) ?></span>
                </div>
                <p class="text-xs text-slate-700 mt-1"><?= h($log['details']) ?></p>
                <div class="text-[11px] text-slate-400 mt-0.5"><?= h($log['restaurant_name'] ?? $log['restaurant_id']) ?> • IP: <?= h($log['ip_address']) ?></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
