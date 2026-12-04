<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'Orders & Payments';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('orders.php');
    $mode = $_POST['mode'] ?? 'create';
    try {
        if ($mode === 'delete') {
            $pdo->prepare("DELETE FROM orders WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
            flash('success', 'Order delete ho gaya.');
        } else {
            $restroId = $_POST['restaurant_id'] ?? '';
            $ordNum   = trim($_POST['order_number'] ?? '') ?: ('ORD-' . rand(1000, 9999));
            $ordType  = $_POST['order_type'] ?? 'DINE_IN';
            $status   = $_POST['status'] ?? 'ON_HOLD';
            $payStat  = $_POST['payment_status'] ?? 'PENDING';
            $payMeth  = trim($_POST['payment_method'] ?? 'CASH');
            $tblNum   = trim($_POST['table_number'] ?? '');
            $custName = trim($_POST['customer_name'] ?? '');
            $sub      = (float)($_POST['subtotal'] ?? 0);
            $disc     = (float)($_POST['discount_amount'] ?? 0);
            $tax      = (float)($_POST['tax_amount'] ?? 0);
            $grand    = max(0, $sub - $disc + $tax);

            if ($mode === 'create') {
                $pdo->prepare("INSERT INTO orders (uuid, restaurant_id, order_number, order_type, status, payment_status, payment_method, table_number, customer_name, subtotal, discount_amount, tax_amount, grand_total, sync_seq, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), NOW())")
                    ->execute([uuid_v4(), $restroId, $ordNum, $ordType, $status, $payStat, $payMeth ?: null, $tblNum ?: null, $custName ?: null, $sub, $disc, $tax, $grand]);
                flash('success', "Order '{$ordNum}' create ho gaya.");
            } else {
                $pdo->prepare("UPDATE orders SET restaurant_id = ?, order_number = ?, order_type = ?, status = ?, payment_status = ?, payment_method = ?, table_number = ?, customer_name = ?, subtotal = ?, discount_amount = ?, tax_amount = ?, grand_total = ?, updated_at = NOW() WHERE id = ?")
                    ->execute([$restroId, $ordNum, $ordType, $status, $payStat, $payMeth ?: null, $tblNum ?: null, $custName ?: null, $sub, $disc, $tax, $grand, (int)($_POST['id'] ?? 0)]);
                flash('success', "Order '{$ordNum}' update ho gaya.");
            }
        }
    } catch (Throwable $e) {
        flash('error', 'Error: ' . $e->getMessage());
    }
    header('Location: orders.php');
    exit;
}

$orders = $pdo->query("SELECT o.*, r.name AS restaurant_name FROM orders o LEFT JOIN restaurants r ON o.restaurant_id = r.id ORDER BY o.id DESC LIMIT 100")->fetchAll();
$restaurants = $pdo->query("SELECT id, name FROM restaurants ORDER BY name")->fetchAll();
require_once __DIR__ . '/includes/header.php';
?>

<div class="flex justify-between items-center mb-6">
    <p class="text-sm text-slate-500">Saare POS orders aur payment status manage karein.</p>
    <button onclick="openOrderModal()" class="px-4 py-2.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">+ Create Order</button>
</div>

<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-b">
                <tr>
                    <th class="px-5 py-3">Order #</th>
                    <th class="px-5 py-3">Restaurant</th>
                    <th class="px-5 py-3">Type / Table</th>
                    <th class="px-5 py-3">Customer</th>
                    <th class="px-5 py-3">Grand Total</th>
                    <th class="px-5 py-3">Order / Payment</th>
                    <th class="px-5 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (!$orders): ?>
                    <tr><td colspan="7" class="px-5 py-8 text-center text-slate-400 text-xs">Abhi orders table me koi entry nahi hai.</td></tr>
                <?php endif; ?>
                <?php foreach ($orders as $o): ?>
                <tr>
                    <td class="px-5 py-3 font-mono font-bold text-indigo-600"><?= h($o['order_number']) ?></td>
                    <td class="px-5 py-3"><?= h($o['restaurant_name'] ?? $o['restaurant_id']) ?></td>
                    <td class="px-5 py-3 text-xs"><?= h($o['order_type']) ?> <?= $o['table_number'] ? '• Tbl ' . h($o['table_number']) : '' ?></td>
                    <td class="px-5 py-3 text-slate-600"><?= h($o['customer_name'] ?? 'Walk-in') ?></td>
                    <td class="px-5 py-3 font-bold text-slate-900">₹<?= number_format((float)$o['grand_total'], 2) ?></td>
                    <td class="px-5 py-3 text-xs">
                        <span class="px-2 py-0.5 rounded bg-slate-100 font-medium"><?= h($o['status']) ?></span>
                        <span class="px-2 py-0.5 rounded font-medium <?= $o['payment_status'] === 'PAID' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' ?>"><?= h($o['payment_status']) ?></span>
                    </td>
                    <td class="px-5 py-3 text-right space-x-2">
                        <button onclick='openOrderModal(<?= json_encode($o, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="px-2.5 py-1 rounded bg-amber-50 text-amber-700 border border-amber-200 text-xs font-semibold">Edit</button>
                        <form method="POST" class="inline" onsubmit="return confirm('Delete order?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="mode" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                            <button class="px-2.5 py-1 rounded bg-rose-50 text-rose-700 border border-rose-200 text-xs font-semibold">Delete</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="orderModal" class="fixed inset-0 z-50 bg-slate-900/60 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg overflow-hidden">
        <div class="px-6 py-4 border-b flex justify-between items-center">
            <h3 id="ordModalTitle" class="text-lg font-bold">Create Order</h3>
            <button onclick="closeModal('orderModal')" class="text-slate-400">✕</button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="mode" id="ordMode" value="create">
            <input type="hidden" name="id" id="ordId">
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Restaurant *</label>
                    <select name="restaurant_id" id="ordRestro" required class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                        <?php foreach ($restaurants as $r): ?>
                            <option value="<?= h($r['id']) ?>"><?= h($r['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Order Number</label>
                    <input type="text" name="order_number" id="ordNum" placeholder="ORD-1001" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Order Type</label>
                    <select name="order_type" id="ordType" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                        <option value="DINE_IN">DINE_IN</option>
                        <option value="TAKEAWAY">TAKEAWAY</option>
                        <option value="DELIVERY">DELIVERY</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Table No.</label>
                    <input type="text" name="table_number" id="ordTbl" placeholder="G1" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Customer</label>
                    <input type="text" name="customer_name" id="ordCust" placeholder="Walk-in" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Status</label>
                    <select name="status" id="ordStatus" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                        <option value="ON_HOLD">ON_HOLD</option>
                        <option value="PREPARING">PREPARING</option>
                        <option value="COMPLETED">COMPLETED</option>
                        <option value="CANCELLED">CANCELLED</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Payment Status</label>
                    <select name="payment_status" id="ordPayStat" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                        <option value="PENDING">PENDING</option>
                        <option value="PAID">PAID</option>
                        <option value="REFUNDED">REFUNDED</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Method</label>
                    <select name="payment_method" id="ordPayMeth" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                        <option value="CASH">CASH</option>
                        <option value="UPI">UPI</option>
                        <option value="CARD">CARD</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Subtotal (₹)</label>
                    <input type="number" step="0.01" name="subtotal" id="ordSub" value="0" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Discount (₹)</label>
                    <input type="number" step="0.01" name="discount_amount" id="ordDisc" value="0" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Tax (₹)</label>
                    <input type="number" step="0.01" name="tax_amount" id="ordTax" value="0" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
            </div>
            <div class="pt-3 border-t flex justify-end gap-2">
                <button type="button" onclick="closeModal('orderModal')" class="px-4 py-2 rounded-lg border text-sm">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Save Order</button>
            </div>
        </form>
    </div>
</div>

<script>
function openOrderModal(d = null) {
    document.getElementById('ordModalTitle').innerText = d ? 'Edit Order' : 'Create Order';
    document.getElementById('ordMode').value = d ? 'update' : 'create';
    document.getElementById('ordId').value = d ? d.id : '';
    if (d) document.getElementById('ordRestro').value = d.restaurant_id;
    document.getElementById('ordNum').value = d ? d.order_number : '';
    document.getElementById('ordType').value = d ? d.order_type : 'DINE_IN';
    document.getElementById('ordTbl').value = d ? (d.table_number || '') : '';
    document.getElementById('ordCust').value = d ? (d.customer_name || '') : '';
    document.getElementById('ordStatus').value = d ? d.status : 'ON_HOLD';
    document.getElementById('ordPayStat').value = d ? d.payment_status : 'PENDING';
    document.getElementById('ordPayMeth').value = d ? (d.payment_method || 'CASH') : 'CASH';
    document.getElementById('ordSub').value = d ? d.subtotal : 0;
    document.getElementById('ordDisc').value = d ? d.discount_amount : 0;
    document.getElementById('ordTax').value = d ? d.tax_amount : 0;
    openModal('orderModal');
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
