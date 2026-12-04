<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'Settings & Audit Logs';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('settings.php');
    try {
        $id   = (int)($_POST['id'] ?? 0);
        $bPre = trim($_POST['bill_prefix'] ?? 'INV-') ?: 'INV-';
        $bNum = (int)($_POST['last_bill_number'] ?? 0);
        $kPre = trim($_POST['kot_prefix'] ?? 'KOT-') ?: 'KOT-';
        $kNum = (int)($_POST['last_kot_number'] ?? 0);
        $tax  = (float)($_POST['tax_percentage'] ?? 0);
        $svc  = (float)($_POST['service_charge_percentage'] ?? 0);

        $pdo->prepare("UPDATE restaurant_settings SET bill_prefix = ?, last_bill_number = ?, kot_prefix = ?, last_kot_number = ?, tax_percentage = ?, service_charge_percentage = ?, updated_at = NOW() WHERE id = ?")
            ->execute([$bPre, $bNum, $kPre, $kNum, $tax, $svc, $id]);
        flash('success', 'Restaurant settings update ho gayi.');
    } catch (Throwable $e) {
        flash('error', 'Error: ' . $e->getMessage());
    }
    header('Location: settings.php');
    exit;
}

$settings = $pdo->query("SELECT s.*, r.name AS restaurant_name FROM restaurant_settings s LEFT JOIN restaurants r ON s.restaurant_id = r.id ORDER BY s.id ASC")->fetchAll();
$logs = $pdo->query("SELECT a.*, r.name AS restaurant_name, u.name AS user_name FROM audit_logs a LEFT JOIN restaurants r ON a.restaurant_id = r.id LEFT JOIN users u ON a.user_id = u.id ORDER BY a.id DESC LIMIT 50")->fetchAll();
require_once __DIR__ . '/includes/header.php';
?>

<!-- Billing & Tax Settings -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden mb-8">
    <div class="px-5 py-3.5 border-b font-bold text-slate-800 text-sm">Restaurant Billing & Tax Sequences</div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-slate-500 text-xs uppercase">
                <tr>
                    <th class="px-5 py-3">Restaurant</th>
                    <th class="px-5 py-3">Bill Prefix / Last #</th>
                    <th class="px-5 py-3">KOT Prefix / Last #</th>
                    <th class="px-5 py-3">Tax %</th>
                    <th class="px-5 py-3">Service %</th>
                    <th class="px-5 py-3 text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($settings as $st): ?>
                <tr>
                    <td class="px-5 py-3 font-bold"><?= h($st['restaurant_name'] ?? $st['restaurant_id']) ?></td>
                    <td class="px-5 py-3 font-mono text-xs"><?= h($st['bill_prefix']) ?> (Last: <?= (int)$st['last_bill_number'] ?>)</td>
                    <td class="px-5 py-3 font-mono text-xs"><?= h($st['kot_prefix']) ?> (Last: <?= (int)$st['last_kot_number'] ?>)</td>
                    <td class="px-5 py-3"><?= h($st['tax_percentage']) ?>%</td>
                    <td class="px-5 py-3"><?= h($st['service_charge_percentage']) ?>%</td>
                    <td class="px-5 py-3 text-right">
                        <button onclick='openSettingModal(<?= json_encode($st, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="px-3 py-1 rounded bg-amber-50 text-amber-700 border border-amber-200 text-xs font-semibold">Edit Settings</button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Audit Logs -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-3.5 border-b font-bold text-slate-800 text-sm">System Audit Logs (Latest 50)</div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-slate-500 text-xs uppercase">
                <tr>
                    <th class="px-5 py-3">Time</th>
                    <th class="px-5 py-3">Restaurant</th>
                    <th class="px-5 py-3">User</th>
                    <th class="px-5 py-3">Action</th>
                    <th class="px-5 py-3">Details</th>
                    <th class="px-5 py-3">IP</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($logs as $l): ?>
                <tr>
                    <td class="px-5 py-2.5 text-xs font-mono text-slate-500"><?= h($l['created_at']) ?></td>
                    <td class="px-5 py-2.5 text-xs font-semibold"><?= h($l['restaurant_name'] ?? $l['restaurant_id']) ?></td>
                    <td class="px-5 py-2.5 text-xs"><?= h($l['user_name'] ?? ('User #' . $l['user_id'])) ?></td>
                    <td class="px-5 py-2.5"><span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 text-xs font-bold"><?= h($l['action']) ?></span></td>
                    <td class="px-5 py-2.5 text-xs text-slate-600"><?= h($l['details']) ?></td>
                    <td class="px-5 py-2.5 text-xs font-mono text-slate-400"><?= h($l['ip_address']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Settings Modal -->
<div id="settingModal" class="fixed inset-0 z-50 bg-slate-900/60 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
        <div class="px-6 py-4 border-b flex justify-between items-center">
            <h3 class="text-lg font-bold">Edit Billing & Tax Settings</h3>
            <button onclick="closeModal('settingModal')" class="text-slate-400">✕</button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="id" id="stId">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Bill Prefix</label>
                    <input type="text" name="bill_prefix" id="stBillPre" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Last Bill Number</label>
                    <input type="number" name="last_bill_number" id="stBillNum" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">KOT Prefix</label>
                    <input type="text" name="kot_prefix" id="stKotPre" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Last KOT Number</label>
                    <input type="number" name="last_kot_number" id="stKotNum" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Tax %</label>
                    <input type="number" step="0.01" name="tax_percentage" id="stTax" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Service Charge %</label>
                    <input type="number" step="0.01" name="service_charge_percentage" id="stSvc" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
            </div>
            <div class="pt-3 border-t flex justify-end gap-2">
                <button type="button" onclick="closeModal('settingModal')" class="px-4 py-2 rounded-lg border text-sm">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Update Settings</button>
            </div>
        </form>
    </div>
</div>

<script>
function openSettingModal(d) {
    document.getElementById('stId').value = d.id;
    document.getElementById('stBillPre').value = d.bill_prefix;
    document.getElementById('stBillNum').value = d.last_bill_number;
    document.getElementById('stKotPre').value = d.kot_prefix;
    document.getElementById('stKotNum').value = d.last_kot_number;
    document.getElementById('stTax').value = d.tax_percentage;
    document.getElementById('stSvc').value = d.service_charge_percentage;
    openModal('settingModal');
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
