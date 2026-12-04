<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'Manage Tables';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('tables.php');
    $mode = $_POST['mode'] ?? 'create';
    try {
        if ($mode === 'delete') {
            $pdo->prepare("DELETE FROM tables WHERE id = ?")->execute([$_POST['id'] ?? '']);
            flash('success', 'Table delete ho gayi.');
        } else {
            $restroId = $_POST['restaurant_id'] ?? '';
            $tblNum   = trim($_POST['table_number'] ?? '');
            $cap      = max(1, (int)($_POST['capacity'] ?? 4));
            $status   = $_POST['status'] ?? 'AVAILABLE';
            $isOcc    = ($status === 'OCCUPIED') ? 1 : 0;

            if ($mode === 'create') {
                $pdo->prepare("INSERT INTO tables (id, restaurant_id, branch_id, table_number, capacity, status, is_occupied, created_at, updated_at) VALUES (?, ?, NULL, ?, ?, ?, ?, NOW(), NOW())")
                    ->execute([short_id('TBL'), $restroId, $tblNum, $cap, $status, $isOcc]);
                flash('success', "Table '{$tblNum}' add ho gayi.");
            } else {
                $pdo->prepare("UPDATE tables SET restaurant_id = ?, table_number = ?, capacity = ?, status = ?, is_occupied = ?, updated_at = NOW() WHERE id = ?")
                    ->execute([$restroId, $tblNum, $cap, $status, $isOcc, $_POST['id'] ?? '']);
                flash('success', "Table '{$tblNum}' update ho gayi.");
            }
        }
    } catch (Throwable $e) {
        flash('error', 'Error: ' . $e->getMessage());
    }
    header('Location: tables.php');
    exit;
}

$filterRestro = $_GET['restaurant_id'] ?? '';
if ($filterRestro !== '') {
    $stmt = $pdo->prepare("SELECT t.*, r.name AS restaurant_name FROM tables t LEFT JOIN restaurants r ON t.restaurant_id = r.id WHERE t.restaurant_id = ? ORDER BY t.table_number");
    $stmt->execute([$filterRestro]);
    $tables = $stmt->fetchAll();
} else {
    $tables = $pdo->query("SELECT t.*, r.name AS restaurant_name FROM tables t LEFT JOIN restaurants r ON t.restaurant_id = r.id ORDER BY t.restaurant_id, t.table_number")->fetchAll();
}
$restaurants = $pdo->query("SELECT id, name FROM restaurants ORDER BY name")->fetchAll();
require_once __DIR__ . '/includes/header.php';
?>

<div class="flex flex-wrap justify-between items-center gap-4 mb-6">
    <form method="GET" class="flex items-center gap-2">
        <select name="restaurant_id" onchange="this.form.submit()" class="px-3 py-2 rounded-lg border border-slate-300 bg-white text-sm">
            <option value="">All Restaurants</option>
            <?php foreach ($restaurants as $r): ?>
                <option value="<?= h($r['id']) ?>" <?= $filterRestro === $r['id'] ? 'selected' : '' ?>><?= h($r['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <button onclick="openTableModal()" class="px-4 py-2.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">+ Add Table</button>
</div>

<div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
    <?php foreach ($tables as $t):
        $occ = ($t['status'] === 'OCCUPIED' || (int)$t['is_occupied'] === 1);
    ?>
    <div class="bg-white rounded-xl border <?= $occ ? 'border-amber-300 bg-amber-50/30' : 'border-slate-200' ?> p-4 shadow-sm flex flex-col justify-between">
        <div>
            <div class="flex items-center justify-between">
                <span class="text-lg font-bold text-slate-800">Table <?= h($t['table_number']) ?></span>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold <?= $occ ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700' ?>">
                    <?= h($t['status']) ?>
                </span>
            </div>
            <div class="text-xs text-slate-500 mt-1"><?= h($t['restaurant_name'] ?? $t['restaurant_id']) ?></div>
            <div class="text-xs text-slate-400 mt-0.5">Capacity: <?= (int)$t['capacity'] ?> Seats • ID: <?= h($t['id']) ?></div>
        </div>
        <div class="mt-4 pt-3 border-t border-slate-100 flex justify-end gap-2">
            <button onclick='openTableModal(<?= json_encode($t, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="px-2.5 py-1 rounded bg-amber-50 text-amber-700 border border-amber-200 text-xs font-semibold">Edit</button>
            <form method="POST" class="inline" onsubmit="return confirm('Delete table?');">
                <?= csrf_field() ?>
                <input type="hidden" name="mode" value="delete">
                <input type="hidden" name="id" value="<?= h($t['id']) ?>">
                <button class="px-2.5 py-1 rounded bg-rose-50 text-rose-700 border border-rose-200 text-xs font-semibold">Delete</button>
            </form>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div id="tableModal" class="fixed inset-0 z-50 bg-slate-900/60 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
        <div class="px-6 py-4 border-b flex justify-between items-center">
            <h3 id="tblModalTitle" class="text-lg font-bold">Add Table</h3>
            <button onclick="closeModal('tableModal')" class="text-slate-400">✕</button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="mode" id="tblMode" value="create">
            <input type="hidden" name="id" id="tblId">

            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Restaurant *</label>
                <select name="restaurant_id" id="tblRestro" required class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                    <?php foreach ($restaurants as $r): ?>
                        <option value="<?= h($r['id']) ?>"><?= h($r['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Table Number *</label>
                    <input type="text" name="table_number" id="tblNum" required placeholder="G12" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Capacity</label>
                    <input type="number" name="capacity" id="tblCap" value="4" min="1" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Status</label>
                <select name="status" id="tblStatus" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                    <option value="AVAILABLE">AVAILABLE</option>
                    <option value="OCCUPIED">OCCUPIED</option>
                    <option value="RESERVED">RESERVED</option>
                </select>
            </div>
            <div class="pt-3 border-t flex justify-end gap-2">
                <button type="button" onclick="closeModal('tableModal')" class="px-4 py-2 rounded-lg border text-sm">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Save Table</button>
            </div>
        </form>
    </div>
</div>

<script>
function openTableModal(d = null) {
    document.getElementById('tblModalTitle').innerText = d ? 'Edit Table' : 'Add Table';
    document.getElementById('tblMode').value = d ? 'update' : 'create';
    document.getElementById('tblId').value = d ? d.id : '';
    if (d) document.getElementById('tblRestro').value = d.restaurant_id;
    document.getElementById('tblNum').value = d ? d.table_number : '';
    document.getElementById('tblCap').value = d ? d.capacity : 4;
    document.getElementById('tblStatus').value = d ? d.status : 'AVAILABLE';
    openModal('tableModal');
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
