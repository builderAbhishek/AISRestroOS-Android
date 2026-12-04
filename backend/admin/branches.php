<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'Manage Branches';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('branches.php');
    $mode = $_POST['mode'] ?? 'create';
    try {
        if ($mode === 'delete') {
            $pdo->prepare("DELETE FROM branches WHERE id = ?")->execute([$_POST['id'] ?? '']);
            flash('success', 'Branch delete ho gayi.');
        } else {
            $restroId = $_POST['restaurant_id'] ?? '';
            $name     = trim($_POST['name'] ?? '');
            $code     = trim($_POST['code'] ?? '');
            $phone    = trim($_POST['phone'] ?? '');
            $address  = trim($_POST['address'] ?? '');
            $isMain   = isset($_POST['is_main']) ? 1 : 0;
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($mode === 'create') {
                $pdo->prepare("INSERT INTO branches (id, restaurant_id, name, code, address, phone, is_main_branch, is_main, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())")
                    ->execute([short_id('BR'), $restroId, $name, $code ?: null, $address ?: null, $phone ?: null, $isMain, $isMain, $isActive]);
                flash('success', "Branch '{$name}' add ho gayi.");
            } else {
                $pdo->prepare("UPDATE branches SET restaurant_id = ?, name = ?, code = ?, address = ?, phone = ?, is_main_branch = ?, is_main = ?, is_active = ?, updated_at = NOW() WHERE id = ?")
                    ->execute([$restroId, $name, $code ?: null, $address ?: null, $phone ?: null, $isMain, $isMain, $isActive, $_POST['id'] ?? '']);
                flash('success', "Branch '{$name}' update ho gayi.");
            }
        }
    } catch (Throwable $e) {
        flash('error', 'Error: ' . $e->getMessage());
    }
    header('Location: branches.php');
    exit;
}

$branches = $pdo->query("SELECT b.*, r.name AS restaurant_name FROM branches b LEFT JOIN restaurants r ON b.restaurant_id = r.id ORDER BY b.created_at DESC")->fetchAll();
$restaurants = $pdo->query("SELECT id, name FROM restaurants ORDER BY name")->fetchAll();
require_once __DIR__ . '/includes/header.php';
?>

<div class="flex justify-between items-center mb-6">
    <p class="text-sm text-slate-500">Multi-branch outlets ko manage karein.</p>
    <button onclick="openBranchModal()" class="px-4 py-2.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">+ Add Branch</button>
</div>

<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-b border-slate-200">
                <tr>
                    <th class="px-5 py-3">Branch ID</th>
                    <th class="px-5 py-3">Restaurant</th>
                    <th class="px-5 py-3">Branch Name</th>
                    <th class="px-5 py-3">Code</th>
                    <th class="px-5 py-3">Phone</th>
                    <th class="px-5 py-3">Type</th>
                    <th class="px-5 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($branches as $b): ?>
                <tr class="hover:bg-slate-50">
                    <td class="px-5 py-3 font-mono text-xs text-slate-600"><?= h($b['id']) ?></td>
                    <td class="px-5 py-3 font-medium text-slate-800"><?= h($b['restaurant_name'] ?? $b['restaurant_id']) ?></td>
                    <td class="px-5 py-3 font-semibold text-slate-800"><?= h($b['name']) ?></td>
                    <td class="px-5 py-3 font-mono text-xs"><?= h($b['code'] ?? '—') ?></td>
                    <td class="px-5 py-3 text-slate-600"><?= h($b['phone'] ?? '—') ?></td>
                    <td class="px-5 py-3">
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium <?= $b['is_main'] ? 'bg-indigo-100 text-indigo-700' : 'bg-slate-100 text-slate-600' ?>">
                            <?= $b['is_main'] ? 'Main Branch' : 'Sub Branch' ?>
                        </span>
                    </td>
                    <td class="px-5 py-3 text-right space-x-2">
                        <button onclick='openBranchModal(<?= json_encode($b, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="px-3 py-1 rounded bg-amber-50 text-amber-700 border border-amber-200 text-xs font-semibold">Edit</button>
                        <form method="POST" class="inline" onsubmit="return confirm('Delete branch?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="mode" value="delete">
                            <input type="hidden" name="id" value="<?= h($b['id']) ?>">
                            <button class="px-3 py-1 rounded bg-rose-50 text-rose-700 border border-rose-200 text-xs font-semibold">Delete</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="branchModal" class="fixed inset-0 z-50 bg-slate-900/60 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex justify-between items-center">
            <h3 id="brModalTitle" class="text-lg font-bold">Add Branch</h3>
            <button onclick="closeModal('branchModal')" class="text-slate-400">✕</button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="mode" id="brMode" value="create">
            <input type="hidden" name="id" id="brId">

            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Restaurant *</label>
                <select name="restaurant_id" id="brRestro" required class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                    <?php foreach ($restaurants as $r): ?>
                        <option value="<?= h($r['id']) ?>"><?= h($r['name']) ?> (<?= h($r['id']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Branch Name *</label>
                    <input type="text" name="name" id="brName" required class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Branch Code</label>
                    <input type="text" name="code" id="brCode" placeholder="MAIN-02" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Phone</label>
                    <input type="text" name="phone" id="brPhone" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Address</label>
                    <input type="text" name="address" id="brAddress" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
            </div>
            <div class="flex gap-6">
                <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="is_main" id="brMain"> Main Branch</label>
                <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" id="brActive" checked> Active</label>
            </div>
            <div class="pt-3 border-t flex justify-end gap-2">
                <button type="button" onclick="closeModal('branchModal')" class="px-4 py-2 rounded-lg border text-sm">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Save Branch</button>
            </div>
        </form>
    </div>
</div>

<script>
function openBranchModal(d = null) {
    document.getElementById('brModalTitle').innerText = d ? 'Edit Branch' : 'Add Branch';
    document.getElementById('brMode').value = d ? 'update' : 'create';
    document.getElementById('brId').value = d ? d.id : '';
    if (d) document.getElementById('brRestro').value = d.restaurant_id;
    document.getElementById('brName').value = d ? d.name : '';
    document.getElementById('brCode').value = d ? (d.code || '') : '';
    document.getElementById('brPhone').value = d ? (d.phone || '') : '';
    document.getElementById('brAddress').value = d ? (d.address || '') : '';
    document.getElementById('brMain').checked = d ? Number(d.is_main) === 1 : false;
    document.getElementById('brActive').checked = d ? Number(d.is_active) === 1 : true;
    openModal('branchModal');
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
