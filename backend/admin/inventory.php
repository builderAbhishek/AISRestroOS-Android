<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'Inventory & Daily Purchases';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('inventory.php');
    $entity = $_POST['entity'] ?? 'inventory';
    $mode   = $_POST['mode'] ?? 'create';
    try {
        if ($entity === 'inventory') {
            if ($mode === 'delete') {
                $pdo->prepare("DELETE FROM inventory_items WHERE id = ?")->execute([$_POST['id'] ?? '']);
                flash('success', 'Inventory item delete ho gaya.');
            } else {
                $restroId = $_POST['restaurant_id'] ?? '';
                $name     = trim($_POST['item_name'] ?? '');
                $stock    = (float)($_POST['current_stock'] ?? 0);
                $unit     = trim($_POST['unit'] ?? 'kg') ?: 'kg';
                $alert    = (float)($_POST['min_stock_alert'] ?? 10);
                $cost     = (float)($_POST['cost_per_unit'] ?? 0);

                if ($mode === 'create') {
                    $pdo->prepare("INSERT INTO inventory_items (id, restaurant_id, item_name, name, quantity, current_stock, unit_of_measure, unit, min_stock_alert, low_stock_alert, cost_per_unit, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())")
                        ->execute([uuid_v4(), $restroId, $name, $name, $stock, $stock, substr($unit, 0, 16), $unit, $alert, $alert, $cost]);
                    flash('success', "Stock item '{$name}' add ho gaya.");
                } else {
                    $pdo->prepare("UPDATE inventory_items SET restaurant_id = ?, item_name = ?, name = ?, quantity = ?, current_stock = ?, unit_of_measure = ?, unit = ?, min_stock_alert = ?, low_stock_alert = ?, cost_per_unit = ?, updated_at = NOW() WHERE id = ?")
                        ->execute([$restroId, $name, $name, $stock, $stock, substr($unit, 0, 16), $unit, $alert, $alert, $cost, $_POST['id'] ?? '']);
                    flash('success', "Stock item '{$name}' update ho gaya.");
                }
            }
        } else {
            if ($mode === 'delete') {
                $pdo->prepare("DELETE FROM daily_purchases WHERE id = ?")->execute([$_POST['id'] ?? '']);
                flash('success', 'Purchase entry delete ho gayi.');
            } else {
                $restroId = $_POST['restaurant_id'] ?? '';
                $name     = trim($_POST['item_name'] ?? '');
                $cat      = trim($_POST['category'] ?? 'Vegetables') ?: 'Vegetables';
                $qty      = (float)($_POST['quantity'] ?? 1);
                $unit     = trim($_POST['unit'] ?? 'kg') ?: 'kg';
                $vendor   = trim($_POST['vendor_name'] ?? '');
                $amount   = (float)($_POST['amount'] ?? 0);
                $payMode  = trim($_POST['payment_mode'] ?? 'CASH') ?: 'CASH';
                $pDate    = $_POST['purchase_date'] ?? date('Y-m-d');

                if ($mode === 'create') {
                    $pdo->prepare("INSERT INTO daily_purchases (id, restaurant_id, item_name, category, quantity, unit, vendor_name, amount, payment_mode, expense_type, purchase_date, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'PURCHASE', ?, NOW(), NOW())")
                        ->execute([short_id('PUR'), $restroId, $name, $cat, $qty, $unit, $vendor ?: null, $amount, $payMode, $pDate]);
                    flash('success', "Purchase '{$name}' add ho gayi.");
                } else {
                    $pdo->prepare("UPDATE daily_purchases SET restaurant_id = ?, item_name = ?, category = ?, quantity = ?, unit = ?, vendor_name = ?, amount = ?, payment_mode = ?, purchase_date = ?, updated_at = NOW() WHERE id = ?")
                        ->execute([$restroId, $name, $cat, $qty, $unit, $vendor ?: null, $amount, $payMode, $pDate, $_POST['id'] ?? '']);
                    flash('success', "Purchase '{$name}' update ho gayi.");
                }
            }
        }
    } catch (Throwable $e) {
        flash('error', 'Error: ' . $e->getMessage());
    }
    header('Location: inventory.php');
    exit;
}

$inventory = $pdo->query("SELECT i.*, r.name AS restaurant_name FROM inventory_items i LEFT JOIN restaurants r ON i.restaurant_id = r.id ORDER BY i.created_at DESC")->fetchAll();
$purchases = $pdo->query("SELECT p.*, r.name AS restaurant_name FROM daily_purchases p LEFT JOIN restaurants r ON p.restaurant_id = r.id ORDER BY p.purchase_date DESC, p.created_at DESC")->fetchAll();
$restaurants = $pdo->query("SELECT id, name FROM restaurants ORDER BY name")->fetchAll();
require_once __DIR__ . '/includes/header.php';
?>

<div class="flex flex-wrap justify-between items-center gap-3 mb-6">
    <p class="text-sm text-slate-500">Kitchen stock aur daily bazaar kharch (purchases) manage karein.</p>
    <div class="flex gap-2">
        <button onclick="openInvModal()" class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-sm font-semibold">+ Add Stock Item</button>
        <button onclick="openPurModal()" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">+ Add Daily Purchase</button>
    </div>
</div>

<!-- Inventory Table -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden mb-8">
    <div class="px-5 py-3.5 border-b font-bold text-slate-800 text-sm">Raw Material Inventory (<?= count($inventory) ?>)</div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-slate-500 text-xs uppercase">
                <tr>
                    <th class="px-5 py-3">Item</th>
                    <th class="px-5 py-3">Restaurant</th>
                    <th class="px-5 py-3">Current Stock</th>
                    <th class="px-5 py-3">Alert Level</th>
                    <th class="px-5 py-3">Cost/Unit</th>
                    <th class="px-5 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (!$inventory): ?>
                    <tr><td colspan="6" class="px-5 py-5 text-center text-slate-400 text-xs">Inventory empty hai.</td></tr>
                <?php endif; ?>
                <?php foreach ($inventory as $inv): ?>
                <tr>
                    <td class="px-5 py-3 font-bold"><?= h($inv['item_name'] ?? $inv['name']) ?></td>
                    <td class="px-5 py-3 text-slate-600"><?= h($inv['restaurant_name'] ?? $inv['restaurant_id']) ?></td>
                    <td class="px-5 py-3 font-semibold"><?= h($inv['current_stock']) ?> <?= h($inv['unit']) ?></td>
                    <td class="px-5 py-3 text-xs text-slate-500"><?= h($inv['min_stock_alert']) ?> <?= h($inv['unit']) ?></td>
                    <td class="px-5 py-3">₹<?= number_format((float)$inv['cost_per_unit'], 2) ?></td>
                    <td class="px-5 py-3 text-right space-x-2">
                        <button onclick='openInvModal(<?= json_encode($inv, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="px-2.5 py-1 rounded bg-amber-50 text-amber-700 border border-amber-200 text-xs font-semibold">Edit</button>
                        <form method="POST" class="inline" onsubmit="return confirm('Delete item?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="entity" value="inventory">
                            <input type="hidden" name="mode" value="delete">
                            <input type="hidden" name="id" value="<?= h($inv['id']) ?>">
                            <button class="px-2.5 py-1 rounded bg-rose-50 text-rose-700 border border-rose-200 text-xs font-semibold">Delete</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Daily Purchases Table -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-3.5 border-b font-bold text-slate-800 text-sm">Daily Purchases & Expenses (<?= count($purchases) ?>)</div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-slate-500 text-xs uppercase">
                <tr>
                    <th class="px-5 py-3">Date</th>
                    <th class="px-5 py-3">Restaurant</th>
                    <th class="px-5 py-3">Item & Category</th>
                    <th class="px-5 py-3">Qty</th>
                    <th class="px-5 py-3">Amount</th>
                    <th class="px-5 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (!$purchases): ?>
                    <tr><td colspan="6" class="px-5 py-5 text-center text-slate-400 text-xs">Abhi koi purchase entry nahi hai.</td></tr>
                <?php endif; ?>
                <?php foreach ($purchases as $p): ?>
                <tr>
                    <td class="px-5 py-3 text-xs font-mono"><?= h($p['purchase_date']) ?></td>
                    <td class="px-5 py-3 text-slate-600"><?= h($p['restaurant_name'] ?? $p['restaurant_id']) ?></td>
                    <td class="px-5 py-3 font-semibold"><?= h($p['item_name']) ?> <span class="text-xs text-slate-400">(<?= h($p['category']) ?>)</span></td>
                    <td class="px-5 py-3"><?= h($p['quantity']) ?> <?= h($p['unit']) ?></td>
                    <td class="px-5 py-3 font-bold text-rose-700">₹<?= number_format((float)$p['amount'], 2) ?></td>
                    <td class="px-5 py-3 text-right space-x-2">
                        <button onclick='openPurModal(<?= json_encode($p, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="px-2.5 py-1 rounded bg-amber-50 text-amber-700 border border-amber-200 text-xs font-semibold">Edit</button>
                        <form method="POST" class="inline" onsubmit="return confirm('Delete purchase?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="entity" value="purchase">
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

<!-- Inventory Modal -->
<div id="invModal" class="fixed inset-0 z-50 bg-slate-900/60 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
        <div class="px-6 py-4 border-b flex justify-between items-center">
            <h3 id="invModalTitle" class="text-lg font-bold">Add Stock Item</h3>
            <button onclick="closeModal('invModal')" class="text-slate-400">✕</button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="entity" value="inventory">
            <input type="hidden" name="mode" id="invMode" value="create">
            <input type="hidden" name="id" id="invId">
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Restaurant *</label>
                <select name="restaurant_id" id="invRestro" required class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                    <?php foreach ($restaurants as $r): ?>
                        <option value="<?= h($r['id']) ?>"><?= h($r['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Item Name *</label>
                <input type="text" name="item_name" id="invName" required placeholder="Atta / Paneer / Oil" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Current Stock</label>
                    <input type="number" step="0.01" name="current_stock" id="invStock" value="0" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Unit</label>
                    <input type="text" name="unit" id="invUnit" value="kg" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Low Stock Alert</label>
                    <input type="number" step="0.01" name="min_stock_alert" id="invAlert" value="5" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Cost/Unit (₹)</label>
                    <input type="number" step="0.01" name="cost_per_unit" id="invCost" value="0" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
            </div>
            <div class="pt-3 border-t flex justify-end gap-2">
                <button type="button" onclick="closeModal('invModal')" class="px-4 py-2 rounded-lg border text-sm">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-slate-800 text-white text-sm font-semibold">Save Stock</button>
            </div>
        </form>
    </div>
</div>

<!-- Purchase Modal -->
<div id="purModal" class="fixed inset-0 z-50 bg-slate-900/60 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
        <div class="px-6 py-4 border-b flex justify-between items-center">
            <h3 id="purModalTitle" class="text-lg font-bold">Add Daily Purchase</h3>
            <button onclick="closeModal('purModal')" class="text-slate-400">✕</button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="entity" value="purchase">
            <input type="hidden" name="mode" id="purMode" value="create">
            <input type="hidden" name="id" id="purId">
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Restaurant *</label>
                <select name="restaurant_id" id="purRestro" required class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                    <?php foreach ($restaurants as $r): ?>
                        <option value="<?= h($r['id']) ?>"><?= h($r['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Item Name *</label>
                    <input type="text" name="item_name" id="purName" required placeholder="Tomato / Gas" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Category</label>
                    <input type="text" name="category" id="purCat" value="Vegetables" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Qty</label>
                    <input type="number" step="0.01" name="quantity" id="purQty" value="1" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Unit</label>
                    <input type="text" name="unit" id="purUnit" value="kg" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Amount (₹) *</label>
                    <input type="number" step="0.01" name="amount" id="purAmt" required class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Date</label>
                    <input type="date" name="purchase_date" id="purDate" value="<?= date('Y-m-d') ?>" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Payment Mode</label>
                    <select name="payment_mode" id="purPay" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                        <option value="CASH">CASH</option>
                        <option value="UPI">UPI</option>
                        <option value="BANK">BANK</option>
                    </select>
                </div>
            </div>
            <div class="pt-3 border-t flex justify-end gap-2">
                <button type="button" onclick="closeModal('purModal')" class="px-4 py-2 rounded-lg border text-sm">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Save Purchase</button>
            </div>
        </form>
    </div>
</div>

<script>
function openInvModal(d = null) {
    document.getElementById('invModalTitle').innerText = d ? 'Edit Stock Item' : 'Add Stock Item';
    document.getElementById('invMode').value = d ? 'update' : 'create';
    document.getElementById('invId').value = d ? d.id : '';
    if (d) document.getElementById('invRestro').value = d.restaurant_id;
    document.getElementById('invName').value = d ? (d.item_name || d.name) : '';
    document.getElementById('invStock').value = d ? d.current_stock : 0;
    document.getElementById('invUnit').value = d ? d.unit : 'kg';
    document.getElementById('invAlert').value = d ? d.min_stock_alert : 5;
    document.getElementById('invCost').value = d ? d.cost_per_unit : 0;
    openModal('invModal');
}
function openPurModal(d = null) {
    document.getElementById('purModalTitle').innerText = d ? 'Edit Purchase' : 'Add Daily Purchase';
    document.getElementById('purMode').value = d ? 'update' : 'create';
    document.getElementById('purId').value = d ? d.id : '';
    if (d) document.getElementById('purRestro').value = d.restaurant_id;
    document.getElementById('purName').value = d ? d.item_name : '';
    document.getElementById('purCat').value = d ? d.category : 'Vegetables';
    document.getElementById('purQty').value = d ? d.quantity : 1;
    document.getElementById('purUnit').value = d ? d.unit : 'kg';
    document.getElementById('purAmt').value = d ? d.amount : '';
    document.getElementById('purDate').value = d ? d.purchase_date : '<?= date('Y-m-d') ?>';
    document.getElementById('purPay').value = d ? d.payment_mode : 'CASH';
    openModal('purModal');
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
