<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../core/FeatureFlags.php';

use AISRestro\Core\FeatureFlags;

FeatureFlags::ensureSchemaColumn($pdo);
try {
    $pdo->exec("ALTER TABLE subscription_plans ADD COLUMN max_wifi_credentials INT NOT NULL DEFAULT 1");
} catch (\Throwable $e) {
    // Column already exists
}
$featureCatalog = array_merge(FeatureFlags::CATALOG, [
    'whatsapp_marketing' => FeatureFlags::CATALOG['whatsapp_marketing'] ?? [
        'label'       => 'WhatsApp Bulk Marketing',
        'description' => 'Send approved WhatsApp template campaigns via Meta Cloud API',
        'basic'       => false,
    ],
    'wifi_qr' => FeatureFlags::CATALOG['wifi_qr'] ?? [
        'label'       => 'Wi-Fi QR & Credentials',
        'description' => 'Upload restaurant Wi-Fi QR codes & credentials (plan-limited)',
        'basic'       => false,
    ],
    'staff_attendance' => FeatureFlags::CATALOG['staff_attendance'] ?? [
        'label'       => 'Staff Attendance & Salary',
        'description' => 'Daily staff attendance, cash advances & monthly salary calculation',
        'basic'       => false,
    ],
]);

$pageTitle = 'SaaS Plans & Subscriptions';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('subscriptions.php');
    $entity = $_POST['entity'] ?? 'plan';
    $mode   = $_POST['mode'] ?? 'create';

    try {
        if ($entity === 'plan') {
            if ($mode === 'delete') {
                $id = $_POST['id'] ?? '';
                $pdo->prepare("DELETE FROM subscription_plans WHERE id = ?")->execute([$id]);
                flash('success', 'Plan delete ho gaya.');
            } else {
                $name       = trim($_POST['name'] ?? '');
                $price      = (float)($_POST['price'] ?? 0);
                $days       = max(1, (int)($_POST['duration_days'] ?? 30));
                $maxBr      = max(1, (int)($_POST['max_branches'] ?? 1));
                $maxSt      = max(1, (int)($_POST['max_staff'] ?? 10));
                $maxDev     = max(1, (int)($_POST['max_devices'] ?? 5));
                $maxWifi    = max(1, (int)($_POST['max_wifi_credentials'] ?? 1));
                $isActive   = isset($_POST['is_active']) ? 1 : 0;

                $selectedKeys = $_POST['feature_keys'] ?? [];
                if (!is_array($selectedKeys)) {
                    $selectedKeys = [];
                }
                $selectedMap = [];
                foreach ($featureCatalog as $fKey => $_meta) {
                    $selectedMap[$fKey] = in_array($fKey, $selectedKeys, true);
                }
                $featureFlagsJson = json_encode($selectedMap);

                $features = trim($_POST['features'] ?? '');
                if ($features === '') {
                    $features = FeatureFlags::toDisplayString($selectedMap);
                }

                if ($name === '') {
                    throw new RuntimeException('Plan name zaroori hai.');
                }

                if ($mode === 'create') {
                    $planId = trim($_POST['id'] ?? '') ?: short_id('PLAN');
                    $stmt = $pdo->prepare("
                        INSERT INTO subscription_plans
                        (id, name, price, features, feature_flags, duration_days, is_active, max_branches, max_staff, max_devices, max_wifi_credentials, created_at, updated_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                    ");
                    $stmt->execute([
                        $planId,
                        $name,
                        $price,
                        $features !== '' ? $features : null,
                        $featureFlagsJson,
                        $days,
                        $isActive,
                        $maxBr,
                        $maxSt,
                        $maxDev,
                        $maxWifi,
                    ]);
                    flash('success', "Plan '{$name}' create ho gaya.");
                } else {
                    $planId = $_POST['id'] ?? '';
                    $stmt = $pdo->prepare("
                        UPDATE subscription_plans
                        SET name = ?, price = ?, features = ?, feature_flags = ?, duration_days = ?, is_active = ?,
                            max_branches = ?, max_staff = ?, max_devices = ?, max_wifi_credentials = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([
                        $name,
                        $price,
                        $features !== '' ? $features : null,
                        $featureFlagsJson,
                        $days,
                        $isActive,
                        $maxBr,
                        $maxSt,
                        $maxDev,
                        $maxWifi,
                        $planId,
                    ]);
                    flash('success', "Plan '{$name}' update ho gaya.");
                }
            }
        } else {
            if ($mode === 'delete') {
                $subId = (int)($_POST['id'] ?? 0);
                $pdo->prepare("DELETE FROM subscriptions WHERE id = ?")->execute([$subId]);
                flash('success', 'Subscription delete ho gayi.');
            } else {
                $restroId = trim($_POST['restaurant_id'] ?? '');
                $planId   = trim($_POST['subscription_plan_id'] ?? '');
                $status   = trim($_POST['status'] ?? 'ACTIVE') ?: 'ACTIVE';

                if ($restroId === '' || $planId === '') {
                    throw new RuntimeException('Restaurant aur Subscription Plan dono select karein.');
                }

                // Plan duration fetch karein agar ends_at khali ho
                $pStmt = $pdo->prepare("SELECT duration_days FROM subscription_plans WHERE id = ? LIMIT 1");
                $pStmt->execute([$planId]);
                $planDuration = (int)($pStmt->fetchColumn() ?: 30);

                $startsAtInput = trim($_POST['starts_at'] ?? '');
                $startsAt = $startsAtInput !== ''
                    ? date('Y-m-d H:i:s', strtotime($startsAtInput))
                    : date('Y-m-d H:i:s');

                $endsAtInput = trim($_POST['ends_at'] ?? '');
                if ($endsAtInput !== '') {
                    $endsAt = date('Y-m-d 23:59:59', strtotime($endsAtInput));
                } else {
                    $endsAt = date('Y-m-d 23:59:59', strtotime($startsAt . " +{$planDuration} days"));
                }

                if ($mode === 'create') {
                    $stmt = $pdo->prepare("
                        INSERT INTO subscriptions
                        (restaurant_id, subscription_plan_id, plan_id, status, starts_at, ends_at, expires_at, created_at, updated_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                    ");
                    $stmt->execute([
                        $restroId,
                        $planId,
                        $planId,
                        $status,
                        $startsAt,
                        $endsAt,
                        $endsAt,
                    ]);
                    log_audit($pdo, $restroId, $currentAdmin['uid'] ?? null, 'ASSIGN_SUBSCRIPTION', "Assigned plan {$planId} ({$status})");
                    flash('success', 'Subscription assign ho gayi.');
                } else {
                    $subId = (int)($_POST['id'] ?? 0);
                    $stmt = $pdo->prepare("
                        UPDATE subscriptions
                        SET restaurant_id = ?, subscription_plan_id = ?, plan_id = ?, status = ?,
                            starts_at = ?, ends_at = ?, expires_at = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([
                        $restroId,
                        $planId,
                        $planId,
                        $status,
                        $startsAt,
                        $endsAt,
                        $endsAt,
                        $subId,
                    ]);
                    log_audit($pdo, $restroId, $currentAdmin['uid'] ?? null, 'UPDATE_SUBSCRIPTION', "Updated subscription #{$subId} to {$planId} ({$status})");
                    flash('success', 'Subscription update ho gayi.');
                }
            }
        }
    } catch (Throwable $e) {
        flash('error', 'Error: ' . $e->getMessage());
    }

    header('Location: subscriptions.php');
    exit;
}

$plans = $pdo->query("SELECT * FROM subscription_plans ORDER BY price ASC, duration_days ASC")->fetchAll();

$subs = $pdo->query("
    SELECT s.*,
           r.name AS restaurant_name,
           COALESCE(p1.name, p2.name) AS plan_name,
           COALESCE(p1.price, p2.price) AS plan_price
    FROM subscriptions s
    LEFT JOIN restaurants r ON s.restaurant_id = r.id
    LEFT JOIN subscription_plans p1 ON s.subscription_plan_id = p1.id
    LEFT JOIN subscription_plans p2 ON s.plan_id = p2.id
    ORDER BY s.id DESC
")->fetchAll();

$restaurants = $pdo->query("SELECT id, name FROM restaurants ORDER BY name ASC")->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="flex flex-wrap justify-between items-center gap-3 mb-6">
    <p class="text-sm text-slate-500">Apne POS SaaS plans banayein aur restaurants ko subscriptions assign/manage karein.</p>
    <div class="flex flex-wrap gap-2">
        <button onclick="openPlanModal()" class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-sm font-semibold">+ Add Plan</button>
        <button onclick="openSubModal()" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">+ Assign Subscription</button>
    </div>
</div>

<!-- Subscription Plans Table -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden mb-8">
    <div class="px-5 py-3.5 border-b font-bold text-slate-800 text-sm">Subscription Plans (<?= count($plans) ?>)</div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-slate-500 text-xs uppercase">
                <tr>
                    <th class="px-5 py-3">Plan</th>
                    <th class="px-5 py-3">Price</th>
                    <th class="px-5 py-3">Duration</th>
                    <th class="px-5 py-3">Limits (Br / Staff / Dev)</th>
                    <th class="px-5 py-3">Status</th>
                    <th class="px-5 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (!$plans): ?>
                    <tr><td colspan="6" class="px-5 py-5 text-center text-slate-400 text-xs">Koi plan nahi bana hai. '+ Add Plan' par click karein.</td></tr>
                <?php endif; ?>
                <?php foreach ($plans as $p):
                    $plFlags = FeatureFlags::resolveFromPlan($p);
                    $enabledCnt = count(array_filter($plFlags));
                    $totalCnt = count($featureCatalog);
                ?>
                <tr class="align-top">
                    <td class="px-5 py-3">
                        <div class="font-bold text-slate-800">
                            <?= h($p['name']) ?>
                            <span class="ml-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-indigo-50 text-indigo-700"><?= $enabledCnt ?>/<?= $totalCnt ?> features</span>
                        </div>
                        <div class="text-[11px] font-mono text-slate-400"><?= h($p['id']) ?></div>
                        <?php if (!empty($p['features'])): ?>
                            <div class="text-xs text-slate-500 mt-1 max-w-xs"><?= h($p['features']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="px-5 py-3 font-semibold text-indigo-600">₹<?= number_format((float)$p['price'], 2) ?></td>
                    <td class="px-5 py-3"><?= (int)$p['duration_days'] ?> Days</td>
                    <td class="px-5 py-3 text-xs text-slate-600">
                        <?= (int)$p['max_branches'] ?> Br • <?= (int)$p['max_staff'] ?> Staff • <?= (int)$p['max_devices'] ?> Dev • <?= (int)($p['max_wifi_credentials'] ?? 1) ?> WiFi
                    </td>
                    <td class="px-5 py-3">
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium <?= (int)$p['is_active'] === 1 ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' ?>">
                            <?= (int)$p['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                        </span>
                    </td>
                    <td class="px-5 py-3 text-right whitespace-nowrap space-x-2">
                        <button onclick='openPlanModal(<?= json_encode($p, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="px-2.5 py-1 rounded bg-amber-50 text-amber-700 border border-amber-200 text-xs font-semibold">Edit</button>
                        <form method="POST" class="inline" onsubmit="return confirm('Delete plan?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="entity" value="plan">
                            <input type="hidden" name="mode" value="delete">
                            <input type="hidden" name="id" value="<?= h($p['id']) ?>">
                            <button class="px-2.5 py-1 rounded bg-rose-50 text-rose-700 border border-rose-200 text-xs font-semibold">Delete</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Assigned Subscriptions Table -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-3.5 border-b font-bold text-slate-800 text-sm">Assigned Subscriptions (<?= count($subs) ?>)</div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-slate-500 text-xs uppercase">
                <tr>
                    <th class="px-5 py-3">Restaurant</th>
                    <th class="px-5 py-3">Plan</th>
                    <th class="px-5 py-3">Status</th>
                    <th class="px-5 py-3">Starts / Expires</th>
                    <th class="px-5 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (!$subs): ?>
                    <tr><td colspan="5" class="px-5 py-5 text-center text-slate-400 text-xs">Abhi kisi restaurant ko subscription assign nahi hai.</td></tr>
                <?php endif; ?>
                <?php foreach ($subs as $s):
                    $stUpper = strtoupper((string)$s['status']);
                    $badgeClass = $stUpper === 'ACTIVE'
                        ? 'bg-emerald-100 text-emerald-700'
                        : ($stUpper === 'EXPIRED' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-700');
                    $expiryVal = $s['ends_at'] ?? $s['expires_at'] ?? null;
                ?>
                <tr>
                    <td class="px-5 py-3">
                        <div class="font-bold text-slate-800"><?= h($s['restaurant_name'] ?? $s['restaurant_id']) ?></div>
                        <div class="text-[11px] font-mono text-slate-400"><?= h($s['restaurant_id']) ?></div>
                    </td>
                    <td class="px-5 py-3">
                        <div class="font-medium text-slate-800"><?= h($s['plan_name'] ?? ($s['subscription_plan_id'] ?: $s['plan_id'])) ?></div>
                        <?php if ($s['plan_price'] !== null): ?>
                            <div class="text-xs text-indigo-600">₹<?= number_format((float)$s['plan_price'], 2) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="px-5 py-3">
                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold <?= $badgeClass ?>"><?= h($s['status']) ?></span>
                    </td>
                    <td class="px-5 py-3 text-xs font-mono text-slate-600">
                        <div>Start: <?= h(substr((string)$s['starts_at'], 0, 10)) ?></div>
                        <div>Exp: <?= h($expiryVal ? substr((string)$expiryVal, 0, 10) : 'Lifetime') ?></div>
                    </td>
                    <td class="px-5 py-3 text-right whitespace-nowrap space-x-2">
                        <button onclick='openSubModal(<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="px-2.5 py-1 rounded bg-amber-50 text-amber-700 border border-amber-200 text-xs font-semibold">Edit</button>
                        <form method="POST" class="inline" onsubmit="return confirm('Delete subscription?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="entity" value="subscription">
                            <input type="hidden" name="mode" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                            <button class="px-2.5 py-1 rounded bg-rose-50 text-rose-700 border border-rose-200 text-xs font-semibold">Delete</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Plan Modal -->
<div id="planModal" class="fixed inset-0 z-50 bg-slate-900/60 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[90vh] overflow-y-auto">
        <div class="px-6 py-4 border-b flex justify-between items-center sticky top-0 bg-white z-10">
            <h3 id="planModalTitle" class="text-lg font-bold">Add Plan</h3>
            <button onclick="closeModal('planModal')" class="text-slate-400">✕</button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="entity" value="plan">
            <input type="hidden" name="mode" id="planMode" value="create">
            <input type="hidden" name="id" id="planId">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Plan Name *</label>
                    <input type="text" name="name" id="planName" required placeholder="Pro Monthly" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Price (₹) *</label>
                    <input type="number" step="0.01" name="price" id="planPrice" required value="999" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Duration (Days)</label>
                    <input type="number" name="duration_days" id="planDays" value="30" min="1" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Max Branches</label>
                    <input type="number" name="max_branches" id="planBr" value="1" min="1" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Max Staff</label>
                    <input type="number" name="max_staff" id="planSt" value="10" min="1" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Max Devices</label>
                    <input type="number" name="max_devices" id="planDev" value="5" min="1" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Max Wi-Fi QR</label>
                    <input type="number" name="max_wifi_credentials" id="planWifi" value="1" min="1" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
            </div>

            <div>
                <div class="flex items-center justify-between mb-2">
                    <label class="block text-xs font-semibold text-slate-600">Plan Features (Tick to Enable)</label>
                    <div class="flex gap-1.5">
                        <button type="button" onclick="applyPlanPreset('basic')" class="px-2 py-0.5 rounded bg-slate-100 hover:bg-slate-200 text-[11px] font-semibold text-slate-700">Basic</button>
                        <button type="button" onclick="applyPlanPreset('medium')" class="px-2 py-0.5 rounded bg-indigo-50 hover:bg-indigo-100 text-[11px] font-semibold text-indigo-700">Medium</button>
                        <button type="button" onclick="applyPlanPreset('pro')" class="px-2 py-0.5 rounded bg-emerald-50 hover:bg-emerald-100 text-[11px] font-semibold text-emerald-700">Pro (All)</button>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 p-3 rounded-xl border border-slate-200 bg-slate-50 max-h-56 overflow-y-auto">
                    <?php foreach ($featureCatalog as $fKey => $fMeta): ?>
                        <label class="flex items-start gap-2 text-xs text-slate-700 cursor-pointer p-1.5 rounded-lg hover:bg-white">
                            <input type="checkbox" name="feature_keys[]" value="<?= h($fKey) ?>"
                                   data-key="<?= h($fKey) ?>" checked
                                   class="mt-0.5 rounded text-indigo-600 feature-cb">
                            <span>
                                <span class="font-semibold block text-slate-800"><?= h($fMeta['label']) ?></span>
                                <span class="text-[10px] text-slate-500"><?= h($fMeta['description']) ?></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Features / Notes (Optional — auto-filled if blank)</label>
                <textarea name="features" id="planFeatures" rows="2" placeholder="Leave blank to auto-generate from ticked features" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm"></textarea>
            </div>

            <label class="inline-flex items-center gap-2 text-sm">
                <input type="checkbox" name="is_active" id="planActive" checked> Plan Active
            </label>

            <div class="pt-3 border-t flex justify-end gap-2">
                <button type="button" onclick="closeModal('planModal')" class="px-4 py-2 rounded-lg border text-sm">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-slate-800 text-white text-sm font-semibold">Save Plan</button>
            </div>
        </form>
    </div>
</div>

<!-- Subscription Modal -->
<div id="subModal" class="fixed inset-0 z-50 bg-slate-900/60 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
        <div class="px-6 py-4 border-b flex justify-between items-center">
            <h3 id="subModalTitle" class="text-lg font-bold">Assign Subscription</h3>
            <button onclick="closeModal('subModal')" class="text-slate-400">✕</button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="entity" value="subscription">
            <input type="hidden" name="mode" id="subMode" value="create">
            <input type="hidden" name="id" id="subId">

            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Restaurant *</label>
                <select name="restaurant_id" id="subRestro" required class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                    <?php foreach ($restaurants as $r): ?>
                        <option value="<?= h($r['id']) ?>"><?= h($r['name']) ?> (<?= h($r['id']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Plan *</label>
                <select name="subscription_plan_id" id="subPlan" required class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                    <?php foreach ($plans as $p): ?>
                        <option value="<?= h($p['id']) ?>"><?= h($p['name']) ?> (₹<?= h($p['price']) ?> • <?= (int)$p['duration_days'] ?>d)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Status</label>
                    <select name="status" id="subStatus" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                        <option value="ACTIVE">ACTIVE</option>
                        <option value="TRIAL">TRIAL</option>
                        <option value="EXPIRED">EXPIRED</option>
                        <option value="CANCELLED">CANCELLED</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Start Date</label>
                    <input type="date" name="starts_at" id="subStarts" value="<?= date('Y-m-d') ?>" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Expiry Date</label>
                    <input type="date" name="ends_at" id="subEnds" value="<?= date('Y-m-d', strtotime('+30 days')) ?>" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
            </div>

            <div class="pt-3 border-t flex justify-end gap-2">
                <button type="button" onclick="closeModal('subModal')" class="px-4 py-2 rounded-lg border text-sm">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Save Subscription</button>
            </div>
        </form>
    </div>
</div>

<script>
function applyPlanPreset(preset) {
    const basicKeys = ['pos_orders', 'kot_printing', 'bill_printing', 'menu_management', 'item_reports', 'order_reports'];
    const mediumKeys = [...basicKeys, 'daily_hisaab', 'udhaar_khata', 'digital_qr_menu', 'regular_customers'];
    document.querySelectorAll('.feature-cb').forEach(cb => {
        const key = cb.getAttribute('data-key');
        if (preset === 'pro') cb.checked = true;
        else if (preset === 'medium') cb.checked = mediumKeys.includes(key);
        else cb.checked = basicKeys.includes(key);
    });
}

function openPlanModal(d = null) {
    document.getElementById('planModalTitle').innerText = d ? 'Edit Plan' : 'Add Plan';
    document.getElementById('planMode').value = d ? 'update' : 'create';
    document.getElementById('planId').value = d ? d.id : '';
    document.getElementById('planName').value = d ? d.name : '';
    document.getElementById('planPrice').value = d ? d.price : 999;
    document.getElementById('planDays').value = d ? d.duration_days : 30;
    document.getElementById('planBr').value = d ? d.max_branches : 1;
    document.getElementById('planSt').value = d ? d.max_staff : 10;
    document.getElementById('planDev').value = d ? d.max_devices : 5;
    document.getElementById('planWifi').value = d && d.max_wifi_credentials ? d.max_wifi_credentials : 1;
    document.getElementById('planFeatures').value = d ? (d.features || '') : '';
    document.getElementById('planActive').checked = d ? Number(d.is_active) === 1 : true;

    let parsedFlags = null;
    if (d && d.feature_flags) {
        try {
            parsedFlags = typeof d.feature_flags === 'string' ? JSON.parse(d.feature_flags) : d.feature_flags;
        } catch (e) {
            parsedFlags = null;
        }
    }
    document.querySelectorAll('.feature-cb').forEach(cb => {
        const key = cb.getAttribute('data-key');
        if (parsedFlags && typeof parsedFlags === 'object' && Object.keys(parsedFlags).length > 0) {
            cb.checked = !!parsedFlags[key];
        } else {
            cb.checked = true;
        }
    });

    openModal('planModal');
}

function openSubModal(d = null) {
    document.getElementById('subModalTitle').innerText = d ? 'Edit Subscription' : 'Assign Subscription';
    document.getElementById('subMode').value = d ? 'update' : 'create';
    document.getElementById('subId').value = d ? d.id : '';
    if (d) {
        document.getElementById('subRestro').value = d.restaurant_id;
        document.getElementById('subPlan').value = d.subscription_plan_id || d.plan_id;
        document.getElementById('subStatus').value = d.status || 'ACTIVE';
        document.getElementById('subStarts').value = d.starts_at ? String(d.starts_at).substring(0, 10) : '<?= date('Y-m-d') ?>';
        const exp = d.ends_at || d.expires_at;
        document.getElementById('subEnds').value = exp ? String(exp).substring(0, 10) : '';
    } else {
        document.getElementById('subStatus').value = 'ACTIVE';
        document.getElementById('subStarts').value = '<?= date('Y-m-d') ?>';
        document.getElementById('subEnds').value = '<?= date('Y-m-d', strtotime('+30 days')) ?>';
    }
    openModal('subModal');
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>