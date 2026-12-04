<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'Users & Roles';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('users.php');
    $mode = $_POST['mode'] ?? 'create';
    try {
        if ($mode === 'delete') {
            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
            flash('success', 'User delete ho gaya.');
        } else {
            $name     = trim($_POST['name'] ?? '');
            $email    = trim($_POST['email'] ?? '');
            $phone    = trim($_POST['phone'] ?? '');
            $role     = trim($_POST['role'] ?? 'owner');
            $pass     = (string)($_POST['password'] ?? '');
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            $restroId = trim($_POST['restaurant_id'] ?? '');
            $memRole  = trim($_POST['membership_role'] ?? 'RESTAURANT_OWNER');

            if ($mode === 'create') {
                $hash = password_hash($pass ?: '123456', PASSWORD_BCRYPT);
                $pdo->prepare("INSERT INTO users (name, email, phone, password, role, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())")
                    ->execute([$name, $email, $phone ?: null, $hash, $role, $isActive]);
                $uid = (int)$pdo->lastInsertId();

                if ($restroId !== '') {
                    $brStmt = $pdo->prepare("SELECT id FROM branches WHERE restaurant_id = ? LIMIT 1");
                    $brStmt->execute([$restroId]);
                    $brId = $brStmt->fetchColumn() ?: null;

                    $pdo->prepare("INSERT INTO restaurant_memberships (id, user_id, restaurant_id, branch_id, role, is_active, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 1, 'active', NOW(), NOW())")
                        ->execute([uuid_v4(), $uid, $restroId, $brId, $memRole]);
                }
                flash('success', "User '{$name}' add ho gaya.");
            } else {
                $id = (int)($_POST['id'] ?? 0);
                if ($pass !== '') {
                    $hash = password_hash($pass, PASSWORD_BCRYPT);
                    $pdo->prepare("UPDATE users SET name = ?, email = ?, phone = ?, password = ?, role = ?, is_active = ?, updated_at = NOW() WHERE id = ?")
                        ->execute([$name, $email, $phone ?: null, $hash, $role, $isActive, $id]);
                } else {
                    $pdo->prepare("UPDATE users SET name = ?, email = ?, phone = ?, role = ?, is_active = ?, updated_at = NOW() WHERE id = ?")
                        ->execute([$name, $email, $phone ?: null, $role, $isActive, $id]);
                }
                flash('success', "User '{$name}' update ho gaya.");
            }
        }
    } catch (Throwable $e) {
        flash('error', 'Error: ' . $e->getMessage());
    }
    header('Location: users.php');
    exit;
}

$users = $pdo->query("
    SELECT u.*,
           GROUP_CONCAT(CONCAT(r.name, ' (', rm.role, ')') SEPARATOR ', ') AS memberships
    FROM users u
    LEFT JOIN restaurant_memberships rm ON rm.user_id = u.id
    LEFT JOIN restaurants r ON r.id = rm.restaurant_id
    GROUP BY u.id
    ORDER BY u.id DESC
")->fetchAll();
$restaurants = $pdo->query("SELECT id, name FROM restaurants ORDER BY name")->fetchAll();
require_once __DIR__ . '/includes/header.php';
?>

<div class="flex justify-between items-center mb-6">
    <p class="text-sm text-slate-500">Owners, Cashiers, Managers aur Staff accounts manage karein.</p>
    <button onclick="openUserModal()" class="px-4 py-2.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">+ Add User</button>
</div>

<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-b border-slate-200">
                <tr>
                    <th class="px-5 py-3">ID</th>
                    <th class="px-5 py-3">Name & Email</th>
                    <th class="px-5 py-3">Phone</th>
                    <th class="px-5 py-3">System Role</th>
                    <th class="px-5 py-3">Assigned Restaurants</th>
                    <th class="px-5 py-3">Status</th>
                    <th class="px-5 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($users as $u): ?>
                <tr class="hover:bg-slate-50">
                    <td class="px-5 py-3 font-mono text-xs">#<?= (int)$u['id'] ?></td>
                    <td class="px-5 py-3">
                        <div class="font-bold text-slate-800"><?= h($u['name']) ?></div>
                        <div class="text-xs text-slate-400"><?= h($u['email']) ?></div>
                    </td>
                    <td class="px-5 py-3 text-slate-600"><?= h($u['phone'] ?? '—') ?></td>
                    <td class="px-5 py-3"><span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-xs font-semibold"><?= h($u['role']) ?></span></td>
                    <td class="px-5 py-3 text-xs text-slate-600"><?= h($u['memberships'] ?? 'None') ?></td>
                    <td class="px-5 py-3">
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium <?= $u['is_active'] ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' ?>">
                            <?= $u['is_active'] ? 'Active' : 'Disabled' ?>
                        </span>
                    </td>
                    <td class="px-5 py-3 text-right space-x-2">
                        <button onclick='openUserModal(<?= json_encode($u, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="px-3 py-1 rounded bg-amber-50 text-amber-700 border border-amber-200 text-xs font-semibold">Edit</button>
                        <form method="POST" class="inline" onsubmit="return confirm('Delete user?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="mode" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                            <button class="px-3 py-1 rounded bg-rose-50 text-rose-700 border border-rose-200 text-xs font-semibold">Delete</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="userModal" class="fixed inset-0 z-50 bg-slate-900/60 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex justify-between items-center">
            <h3 id="uModalTitle" class="text-lg font-bold">Add User</h3>
            <button onclick="closeModal('userModal')" class="text-slate-400">✕</button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="mode" id="uMode" value="create">
            <input type="hidden" name="id" id="uId">

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Full Name *</label>
                    <input type="text" name="name" id="uName" required class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Phone</label>
                    <input type="text" name="phone" id="uPhone" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Email *</label>
                    <input type="email" name="email" id="uEmail" required class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Password <span id="passHint" class="text-slate-400 font-normal">(Default: 123456)</span></label>
                    <input type="password" name="password" id="uPass" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">User Role</label>
                    <select name="role" id="uRole" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                        <option value="owner">owner</option>
                        <option value="manager">manager</option>
                        <option value="cashier">cashier</option>
                        <option value="staff">staff</option>
                    </select>
                </div>
                <div id="assignRestroWrap">
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Assign Restaurant (Optional)</label>
                    <select name="restaurant_id" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                        <option value="">-- None --</option>
                        <?php foreach ($restaurants as $r): ?>
                            <option value="<?= h($r['id']) ?>"><?= h($r['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" id="uActive" checked> Account Active</label>
            <div class="pt-3 border-t flex justify-end gap-2">
                <button type="button" onclick="closeModal('userModal')" class="px-4 py-2 rounded-lg border text-sm">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Save User</button>
            </div>
        </form>
    </div>
</div>

<script>
function openUserModal(d = null) {
    document.getElementById('uModalTitle').innerText = d ? 'Edit User' : 'Add User';
    document.getElementById('uMode').value = d ? 'update' : 'create';
    document.getElementById('uId').value = d ? d.id : '';
    document.getElementById('uName').value = d ? d.name : '';
    document.getElementById('uPhone').value = d ? (d.phone || '') : '';
    document.getElementById('uEmail').value = d ? d.email : '';
    document.getElementById('uPass').value = '';
    document.getElementById('passHint').innerText = d ? '(Blank chhodein agar nahi badalna)' : '(Default: 123456)';
    document.getElementById('uRole').value = d ? d.role : 'owner';
    document.getElementById('uActive').checked = d ? Number(d.is_active) === 1 : true;
    document.getElementById('assignRestroWrap').style.display = d ? 'none' : 'block';
    openModal('userModal');
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
