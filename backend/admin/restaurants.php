<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'Manage Restaurants';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('restaurants.php');
    $mode = $_POST['mode'] ?? 'create';

    try {
        if ($mode === 'delete') {
            $id = $_POST['id'] ?? '';
            $pdo->prepare("DELETE FROM restaurants WHERE id = ?")->execute([$id]);
            flash('success', 'Restaurant delete kar diya gaya.');
        } else {
            $name     = trim($_POST['name'] ?? '');
            $phone    = trim($_POST['phone'] ?? '');
            $email    = trim($_POST['email'] ?? '');
            $address  = trim($_POST['address'] ?? '');
            $currency = trim($_POST['currency'] ?? 'INR') ?: 'INR';
            $ownerId  = !empty($_POST['owner_id']) ? (int)$_POST['owner_id'] : null;
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($mode === 'create') {
                $id   = trim($_POST['id'] ?? '') ?: short_id('RESTRO');
                $slug = slugify($name);

                $pdo->prepare("INSERT INTO restaurants (id, owner_id, name, slug, phone, email, address, currency, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())")
                    ->execute([$id, $ownerId, $name, $slug, $phone ?: null, $email ?: null, $address ?: null, $currency, $isActive]);

                // Auto create Main Branch
                $branchId = short_id('BR');
                $pdo->prepare("INSERT INTO branches (id, restaurant_id, name, code, address, phone, is_main_branch, is_main, is_active, created_at, updated_at) VALUES (?, ?, 'Main Branch', 'MAIN-01', ?, ?, 1, 1, 1, NOW(), NOW())")
                    ->execute([$branchId, $id, $address ?: null, $phone ?: null]);

                // Auto create Sequence Settings
                $pdo->prepare("INSERT INTO restaurant_settings (restaurant_id, branch_id, key_name, key_value, bill_prefix, last_bill_number, kot_prefix, last_kot_number, tax_percentage, service_charge_percentage, created_at, updated_at) VALUES (?, NULL, 'sequence', 'Sequence counters initialized', 'INV-', 0, 'KOT-', 0, 0.00, 0.00, NOW(), NOW())")
                    ->execute([$id]);

                // Link Owner Membership
                if ($ownerId) {
                    $pdo->prepare("INSERT INTO restaurant_memberships (id, user_id, restaurant_id, branch_id, role, is_active, status, created_at, updated_at) VALUES (?, ?, ?, ?, 'RESTAURANT_OWNER', 1, 'active', NOW(), NOW())")
                        ->execute([uuid_v4(), $ownerId, $id, $branchId]);
                }

                log_audit($pdo, $id, $currentAdmin['uid'] ?? null, 'CREATE_RESTAURANT', "Registered restaurant: {$name}");
                flash('success', "Restaurant '{$name}' successfully add ho gaya.");
            } else {
                $id = $_POST['id'] ?? '';
                $pdo->prepare("UPDATE restaurants SET owner_id = ?, name = ?, phone = ?, email = ?, address = ?, currency = ?, is_active = ?, updated_at = NOW() WHERE id = ?")
                    ->execute([$ownerId, $name, $phone ?: null, $email ?: null, $address ?: null, $currency, $isActive, $id]);
                log_audit($pdo, $id, $currentAdmin['uid'] ?? null, 'UPDATE_RESTAURANT', "Updated restaurant: {$name}");
                flash('success', "Restaurant '{$name}' update ho gaya.");
            }
        }
    } catch (Throwable $e) {
        flash('error', 'Error: ' . $e->getMessage());
    }

    header('Location: restaurants.php');
    exit;
}

$restaurants = $pdo->query("SELECT r.*, u.name AS owner_name FROM restaurants r LEFT JOIN users u ON r.owner_id = u.id ORDER BY r.created_at DESC")->fetchAll();
$users = $pdo->query("SELECT id, name, email FROM users ORDER BY name")->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
    <div>
        <p class="text-sm text-slate-500">Saare registered restaurants ko yahin se add, edit aur manage karein.</p>
    </div>
    <button onclick="openRestaurantModal()" class="px-4 py-2.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold shadow-sm">
        + Add New Restaurant
    </button>
</div>

<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-b border-slate-200">
                <tr>
                    <th class="px-5 py-3.5">ID</th>
                    <th class="px-5 py-3.5">Restaurant Name</th>
                    <th class="px-5 py-3.5">Owner</th>
                    <th class="px-5 py-3.5">Contact</th>
                    <th class="px-5 py-3.5">Address</th>
                    <th class="px-5 py-3.5">Status</th>
                    <th class="px-5 py-3.5 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($restaurants as $r): ?>
                <tr class="hover:bg-slate-50">
                    <td class="px-5 py-3.5 font-mono text-xs font-semibold text-indigo-600"><?= h($r['id']) ?></td>
                    <td class="px-5 py-3.5">
                        <div class="font-bold text-slate-800"><?= h($r['name']) ?></div>
                        <div class="text-xs text-slate-400"><?= h($r['slug']) ?></div>
                    </td>
                    <td class="px-5 py-3.5 text-slate-700"><?= h($r['owner_name'] ?? 'Unassigned') ?></td>
                    <td class="px-5 py-3.5 text-xs text-slate-600">
                        <div><?= h($r['phone'] ?? '—') ?></div>
                        <div class="text-slate-400"><?= h($r['email'] ?? '') ?></div>
                    </td>
                    <td class="px-5 py-3.5 text-xs text-slate-600 max-w-xs truncate"><?= h($r['address'] ?? '—') ?></td>
                    <td class="px-5 py-3.5">
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-medium <?= $r['is_active'] ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' ?>">
                            <?= $r['is_active'] ? 'Active' : 'Inactive' ?>
                        </span>
                    </td>
                    <td class="px-5 py-3.5 text-right space-x-2">
                        <button onclick='openRestaurantModal(<?= json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                class="px-3 py-1 rounded-md bg-amber-50 text-amber-700 hover:bg-amber-100 text-xs font-semibold border border-amber-200">
                            Edit
                        </button>
                        <form method="POST" class="inline" onsubmit="return confirm('Kya aap sach me is restaurant ko delete karna chahte hain?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="mode" value="delete">
                            <input type="hidden" name="id" value="<?= h($r['id']) ?>">
                            <button type="submit" class="px-3 py-1 rounded-md bg-rose-50 text-rose-700 hover:bg-rose-100 text-xs font-semibold border border-rose-200">
                                Delete
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add / Edit Restaurant Modal -->
<div id="restaurantModal" class="fixed inset-0 z-50 bg-slate-900/60 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
            <h3 id="modalTitle" class="text-lg font-bold text-slate-800">Add New Restaurant</h3>
            <button onclick="closeModal('restaurantModal')" class="text-slate-400 hover:text-slate-700 text-lg">✕</button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="mode" id="formMode" value="create">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Restaurant ID (Optional)</label>
                    <input type="text" name="id" id="restroId" placeholder="Auto e.g. RESTRO-XXXX"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Owner User</label>
                    <select name="owner_id" id="restroOwner" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                        <option value="">-- Select Owner --</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= (int)$u['id'] ?>"><?= h($u['name']) ?> (<?= h($u['email']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Restaurant Name *</label>
                <input type="text" name="name" id="restroName" required placeholder="e.g. Chaudhary Cafe"
                       class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Phone</label>
                    <input type="text" name="phone" id="restroPhone" placeholder="9876543210"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Email</label>
                    <input type="email" name="email" id="restroEmail" placeholder="cafe@example.com"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Address</label>
                    <input type="text" name="address" id="restroAddress" placeholder="Ganakul, Shohratgarh"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Currency</label>
                    <input type="text" name="currency" id="restroCurrency" value="INR"
                           class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                </div>
            </div>

            <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="is_active" id="restroActive" checked class="rounded text-indigo-600">
                <span>Restaurant Active hai</span>
            </label>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                <button type="button" onclick="closeModal('restaurantModal')" class="px-4 py-2 rounded-lg border border-slate-300 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">Save Restaurant</button>
            </div>
        </form>
    </div>
</div>

<script>
function openRestaurantModal(data = null) {
    const idField = document.getElementById('restroId');
    if (data) {
        document.getElementById('modalTitle').innerText = 'Edit Restaurant';
        document.getElementById('formMode').value = 'update';
        idField.value = data.id;
        idField.readOnly = true;
        idField.classList.add('bg-slate-100');
        document.getElementById('restroOwner').value = data.owner_id || '';
        document.getElementById('restroName').value = data.name || '';
        document.getElementById('restroPhone').value = data.phone || '';
        document.getElementById('restroEmail').value = data.email || '';
        document.getElementById('restroAddress').value = data.address || '';
        document.getElementById('restroCurrency').value = data.currency || 'INR';
        document.getElementById('restroActive').checked = Number(data.is_active) === 1;
    } else {
        document.getElementById('modalTitle').innerText = 'Add New Restaurant';
        document.getElementById('formMode').value = 'create';
        idField.value = '';
        idField.readOnly = false;
        idField.classList.remove('bg-slate-100');
        document.getElementById('restroOwner').value = '';
        document.getElementById('restroName').value = '';
        document.getElementById('restroPhone').value = '';
        document.getElementById('restroEmail').value = '';
        document.getElementById('restroAddress').value = '';
        document.getElementById('restroCurrency').value = 'INR';
        document.getElementById('restroActive').checked = true;
    }
    openModal('restaurantModal');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
