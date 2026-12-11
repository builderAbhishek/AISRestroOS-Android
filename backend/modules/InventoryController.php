<?php

namespace AISRestro\Modules;

use AISRestro\Core\Request;
use AISRestro\Core\Response;
use AISRestro\Core\Database;
use AISRestro\Core\UUID;
use AISRestro\Core\Validator;
use AISRestro\Core\FeatureFlags;

class InventoryController
{
    /**
     * GET /inventory
     */
    public function index(Request $request): void
    {
        $restaurantId = $request->getAttribute('restaurant_id');

        $rows = Database::fetchAll(
            "SELECT id, COALESCE(name, item_name) AS name, COALESCE(unit, unit_of_measure, 'kg') AS unit, 
                    COALESCE(current_stock, quantity, 0.0) AS current_stock, 
                    COALESCE(min_stock_alert, low_stock_alert, 5.0) AS min_stock_alert, 
                    cost_per_unit, updated_at 
             FROM inventory_items 
             WHERE restaurant_id = :restro 
             ORDER BY name ASC",
            ['restro' => $restaurantId]
        );

        $data = array_map(function ($row) {
            return [
                'id'              => (string)$row['id'],
                'name'            => (string)$row['name'],
                'unit'            => (string)$row['unit'],
                'current_stock'   => (float)$row['current_stock'],
                'min_stock_alert' => (float)$row['min_stock_alert'],
                'cost_per_unit'   => (float)$row['cost_per_unit'],
                'is_low_stock'    => ((float)$row['current_stock'] <= (float)$row['min_stock_alert']),
            ];
        }, $rows);

        Response::success($data, 'Inventory items retrieved successfully');
    }

    /**
     * POST /inventory
     */
    public function store(Request $request): void
    {
        $restaurantId = $request->getAttribute('restaurant_id');
        $branchId = $request->getAttribute('branch_id');
        $input = $request->input();

        $validator = Validator::make($input, [
            'name' => 'required|min:1',
        ]);

        if ($validator->fails()) {
            Response::error('Validation failed', 422, $validator->errors());
        }

        $id = !empty($input['id']) ? trim($input['id']) : 'INV-' . strtoupper(substr(UUID::v4(), 0, 8));
        $name = trim($input['name']);
        $unit = !empty($input['unit']) ? trim($input['unit']) : 'kg';
        $currentStock = isset($input['current_stock']) ? (float)$input['current_stock'] : 0.0;
        $minStock = isset($input['min_stock_alert']) ? (float)$input['min_stock_alert'] : 5.0;
        $cost = isset($input['cost_per_unit']) ? (float)$input['cost_per_unit'] : 0.0;

        $existing = Database::fetchOne(
            "SELECT id FROM inventory_items WHERE id = :id AND restaurant_id = :restro LIMIT 1",
            ['id' => $id, 'restro' => $restaurantId]
        );

        if ($existing) {
            Database::execute(
                "UPDATE inventory_items SET 
                    name = :name, item_name = :iname, unit = :unit, unit_of_measure = :uom, 
                    current_stock = :stock, quantity = :qty, 
                    min_stock_alert = :alert, low_stock_alert = :lalert, 
                    cost_per_unit = :cost, updated_at = CURRENT_TIMESTAMP 
                 WHERE id = :id AND restaurant_id = :restro",
                [
                    'name'   => $name,
                    'iname'  => $name,
                    'unit'   => $unit,
                    'uom'    => $unit,
                    'stock'  => $currentStock,
                    'qty'    => $currentStock,
                    'alert'  => $minStock,
                    'lalert' => $minStock,
                    'cost'   => $cost,
                    'id'     => $id,
                    'restro' => $restaurantId,
                ]
            );
        } else {
            Database::execute(
                "INSERT INTO inventory_items (
                    id, restaurant_id, branch_id, item_name, name, quantity, current_stock, 
                    unit_of_measure, unit, low_stock_alert, min_stock_alert, cost_per_unit, 
                    created_at, updated_at
                 ) VALUES (
                    :id, :restro, :branch, :name, :name2, :stock, :stock2, 
                    :unit, :unit2, :alert, :alert2, :cost, 
                    CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                 )",
                [
                    'id'      => $id,
                    'restro'  => $restaurantId,
                    'branch'  => $branchId,
                    'name'    => $name,
                    'name2'   => $name,
                    'stock'   => $currentStock,
                    'stock2'  => $currentStock,
                    'unit'    => $unit,
                    'unit2'   => $unit,
                    'alert'   => $minStock,
                    'alert2'  => $minStock,
                    'cost'    => $cost,
                ]
            );
        }

        Response::success([
            'id'              => $id,
            'name'            => $name,
            'unit'            => $unit,
            'current_stock'   => $currentStock,
            'min_stock_alert' => $minStock,
            'cost_per_unit'   => $cost,
        ], 'Inventory item saved successfully', 201);
    }

    /**
     * POST /inventory/movements
     */
    public function storeMovement(Request $request): void
    {
        $restaurantId = $request->getAttribute('restaurant_id');
        $user = $request->getAttribute('user');
        $userId = $user ? $user['id'] : null;
        $input = $request->input();

        $validator = Validator::make($input, [
            'inventory_item_id' => 'required',
            'movement_type'     => 'required',
            'quantity'          => 'required|numeric',
        ]);

        if ($validator->fails()) {
            Response::error('Validation failed', 422, $validator->errors());
        }

        $itemId = trim($input['inventory_item_id']);
        $type = strtoupper(trim($input['movement_type'])); // 'IN', 'OUT', 'WASTAGE'
        $qty = abs((float)$input['quantity']);
        $reason = !empty($input['reason']) ? trim($input['reason']) : null;

        Database::beginTransaction();

        try {
            $forUpdate = Database::forUpdate();
            $item = Database::fetchOne(
                "SELECT id, COALESCE(current_stock, quantity, 0.0) AS current_stock 
                 FROM inventory_items 
                 WHERE id = :id AND restaurant_id = :restro LIMIT 1{$forUpdate}",
                ['id' => $itemId, 'restro' => $restaurantId]
            );

            if (!$item) {
                Database::rollBack();
                Response::notFound('Inventory item not found');
            }

            $current = (float)$item['current_stock'];
            $newStock = ($type === 'IN') ? ($current + $qty) : max(0.0, $current - $qty);
            $qtyChange = ($type === 'IN') ? $qty : -$qty;

            Database::execute(
                "UPDATE inventory_items SET current_stock = :stock, quantity = :qty, updated_at = CURRENT_TIMESTAMP WHERE id = :id",
                ['stock' => $newStock, 'qty' => $newStock, 'id' => $itemId]
            );

            Database::execute(
                "INSERT INTO stock_movements (
                    restaurant_id, inventory_item_id, created_by_user_id, 
                    movement_type, quantity, quantity_change, notes, reason, created_at
                 ) VALUES (
                    :restro, :item, :uid, 
                    :type, :qty, :qchange, :notes, :reason, CURRENT_TIMESTAMP
                 )",
                [
                    'restro'  => $restaurantId,
                    'item'    => $itemId,
                    'uid'     => $userId,
                    'type'    => $type,
                    'qty'     => $qty,
                    'qchange' => $qtyChange,
                    'notes'   => $reason,
                    'reason'  => $reason,
                ]
            );

            Database::commit();

            Response::success([
                'inventory_item_id' => $itemId,
                'movement_type'     => $type,
                'quantity'          => $qty,
                'new_stock'         => $newStock,
            ], 'Stock movement recorded successfully', 201);
        } catch (\Exception $e) {
            Database::rollBack();
            Response::error('Failed to record stock movement: ' . $e->getMessage(), 500);
        }
    }

    /**
     * GET /inventory/purchases
     */
    public function listPurchases(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'daily_hisaab');
        $restaurantId = $request->getAttribute('restaurant_id');
        $date = $request->query('date');
        $fromDate = $request->query('from_date');
        $toDate = $request->query('to_date');
        $vendor = $request->query('vendor');

        $query = "SELECT id, restaurant_id, branch_id, item_name, category, quantity, unit, 
                         vendor_name, amount, payment_mode, expense_type,
                         COALESCE(purchase_scope, 'DAILY_USE') AS purchase_scope, bulk_item_id,
                         purchase_date, notes, created_at 
                  FROM daily_purchases 
                  WHERE restaurant_id = :restro";
        $params = ['restro' => $restaurantId];

        if (!empty($date)) {
            $query .= " AND purchase_date = :pdate";
            $params['pdate'] = $date;
        } elseif (!empty($fromDate) && !empty($toDate)) {
            $query .= " AND purchase_date BETWEEN :fdate AND :tdate";
            $params['fdate'] = $fromDate;
            $params['tdate'] = $toDate;
        }

        if (!empty($vendor)) {
            $query .= " AND vendor_name LIKE :vendor";
            $params['vendor'] = "%" . trim($vendor) . "%";
        }

        $query .= " ORDER BY purchase_date DESC, created_at DESC";

        try {
            $rows = Database::fetchAll($query, $params);
            $data = array_map(function ($row) {
                return [
                    'id'            => (string)$row['id'],
                    'item_name'     => (string)$row['item_name'],
                    'category'      => (string)$row['category'],
                    'quantity'      => (float)$row['quantity'],
                    'unit'          => (string)$row['unit'],
                    'vendor_name'   => (string)($row['vendor_name'] ?? 'Local Market'),
                    'amount'        => (float)$row['amount'],
                    'payment_mode'   => (string)$row['payment_mode'],
                    'expense_type'   => (string)$row['expense_type'],
                    'purchase_scope' => (string)($row['purchase_scope'] ?? 'DAILY_USE'),
                    'bulk_item_id'   => $row['bulk_item_id'] ? (string)$row['bulk_item_id'] : null,
                    'purchase_date'  => (string)$row['purchase_date'],
                    'notes'         => (string)($row['notes'] ?? ''),
                    'created_at'    => (string)$row['created_at'],
                ];
            }, $rows);

            Response::success($data, 'Purchases retrieved successfully');
        } catch (\Exception $e) {
            // In case table not yet created on server, return empty list gracefully
            Response::success([], 'Purchases list retrieved (empty)');
        }
    }

    /**
     * POST /inventory/purchases
     */
    public function storePurchase(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'daily_hisaab');
        $restaurantId = $request->getAttribute('restaurant_id');
        $branchId     = $request->getAttribute('branch_id');
        $user         = $request->getAttribute('user');
        $userId       = $user ? $user['id'] : null;
        $input        = $request->input();

        $validator = Validator::make($input, [
            'item_name' => 'required|min:1',
            'amount'    => 'required|numeric',
        ]);

        if ($validator->fails()) {
            Response::error('Validation failed', 422, $validator->errors());
        }

        $id           = !empty($input['id']) ? trim($input['id']) : 'PUR-' . strtoupper(substr(UUID::v4(), 0, 8));
        $itemName     = trim($input['item_name']);
        $category     = !empty($input['category']) ? trim($input['category']) : 'Vegetables';
        $quantity     = isset($input['quantity']) ? (float)$input['quantity'] : 1.0;
        $unit         = !empty($input['unit']) ? trim($input['unit']) : 'kg';
        $vendorName   = !empty($input['vendor_name']) ? trim($input['vendor_name']) : 'Local Market';
        $amount       = (float)$input['amount'];
        $paymentMode   = !empty($input['payment_mode']) ? strtoupper(trim($input['payment_mode'])) : 'CASH';
        $expenseType   = !empty($input['expense_type']) ? strtoupper(trim($input['expense_type'])) : 'PURCHASE';
        $rawScope      = !empty($input['purchase_scope']) ? strtoupper(trim($input['purchase_scope'])) : 'DAILY_USE';
        $purchaseScope = ($rawScope === 'BULK_STOCK') ? 'BULK_STOCK' : 'DAILY_USE';
        $purchaseDate  = !empty($input['purchase_date']) ? trim($input['purchase_date']) : date('Y-m-d');
        $notes         = !empty($input['notes']) ? trim($input['notes']) : null;
        $bulkItemId    = null;

        Database::beginTransaction();

        try {
            // Double-submit guard for identical purchase within 20 seconds
            if (empty($input['id'])) {
                $recentPur = Database::fetchOne(
                    "SELECT id, item_name, quantity, unit, amount, purchase_date
                     FROM daily_purchases
                     WHERE restaurant_id = :restro
                       AND LOWER(TRIM(item_name)) = LOWER(:name)
                       AND ABS(quantity - :qty) < 0.001
                       AND ABS(amount - :amt) < 0.01
                       AND purchase_date = :pdate
                       AND created_at >= DATE_SUB(NOW(), INTERVAL 20 SECOND)
                     ORDER BY created_at DESC LIMIT 1",
                    [
                        'restro' => $restaurantId,
                        'name'   => $itemName,
                        'qty'    => $quantity,
                        'amt'    => $amount,
                        'pdate'  => $purchaseDate,
                    ]
                );
                if ($recentPur) {
                    Database::rollBack();
                    Response::success([
                        'id'           => (string)$recentPur['id'],
                        'item_name'    => (string)$recentPur['item_name'],
                        'quantity'     => (float)$recentPur['quantity'],
                        'unit'         => (string)$recentPur['unit'],
                        'amount'       => (float)$recentPur['amount'],
                        'deduplicated' => true,
                    ], 'Purchase already recorded');
                    return;
                }
            }

            if ($purchaseScope === 'BULK_STOCK') {
                $existingBulk = Database::fetchOne(
                    "SELECT id, total_purchased_qty, current_stock, total_spent
                     FROM bulk_stock_items
                     WHERE restaurant_id = :restro
                       AND LOWER(TRIM(item_name)) = LOWER(:name)
                       AND LOWER(TRIM(unit)) = LOWER(:unit)
                     LIMIT 1" . Database::forUpdate(),
                    [
                        'restro' => $restaurantId,
                        'name'   => $itemName,
                        'unit'   => $unit,
                    ]
                );

                if ($existingBulk) {
                    $bulkItemId = (string)$existingBulk['id'];
                    $newTotalQty = (float)$existingBulk['total_purchased_qty'] + $quantity;
                    $newCurrent  = (float)$existingBulk['current_stock'] + $quantity;
                    $newSpent    = (float)$existingBulk['total_spent'] + $amount;
                    $newAvgCost  = $newTotalQty > 0 ? round($newSpent / $newTotalQty, 2) : 0.0;

                    Database::execute(
                        "UPDATE bulk_stock_items
                         SET total_purchased_qty = :tqty,
                             current_stock = :cstock,
                             total_spent = :tspent,
                             avg_unit_cost = :avg,
                             last_vendor_name = :vendor,
                             last_purchase_date = :pdate,
                             updated_at = CURRENT_TIMESTAMP
                         WHERE id = :id",
                        [
                            'tqty'   => $newTotalQty,
                            'cstock' => $newCurrent,
                            'tspent' => $newSpent,
                            'avg'    => $newAvgCost,
                            'vendor' => $vendorName,
                            'pdate'  => $purchaseDate,
                            'id'     => $bulkItemId,
                        ]
                    );
                } else {
                    $bulkItemId = 'BULK-' . strtoupper(substr(UUID::v4(), 0, 8));
                    $avgCost = $quantity > 0 ? round($amount / $quantity, 2) : 0.0;

                    Database::execute(
                        "INSERT INTO bulk_stock_items (
                            id, restaurant_id, branch_id, item_name, category, unit,
                            total_purchased_qty, current_stock, total_spent, avg_unit_cost,
                            last_vendor_name, last_purchase_date, created_at, updated_at
                         ) VALUES (
                            :id, :restro, :branch, :name, :cat, :unit,
                            :tqty, :cstock, :tspent, :avg,
                            :vendor, :pdate, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                         )",
                        [
                            'id'     => $bulkItemId,
                            'restro' => $restaurantId,
                            'branch' => $branchId,
                            'name'   => $itemName,
                            'cat'    => $category,
                            'unit'   => $unit,
                            'tqty'   => $quantity,
                            'cstock' => $quantity,
                            'tspent' => $amount,
                            'avg'    => $avgCost,
                            'vendor' => $vendorName,
                            'pdate'  => $purchaseDate,
                        ]
                    );
                }
            }

            Database::execute(
                "INSERT INTO daily_purchases (
                    id, restaurant_id, branch_id, item_name, category, quantity, unit,
                    vendor_name, amount, payment_mode, expense_type, purchase_scope, bulk_item_id,
                    purchase_date, notes, created_by_user_id, created_at, updated_at
                 ) VALUES (
                    :id, :restro, :branch, :item, :cat, :qty, :unit,
                    :vendor, :amt, :mode, :etype, :pscope, :bid,
                    :pdate, :notes, :uid, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                 )",
                [
                    'id'     => $id,
                    'restro' => $restaurantId,
                    'branch' => $branchId,
                    'item'   => $itemName,
                    'cat'    => $category,
                    'qty'    => $quantity,
                    'unit'   => $unit,
                    'vendor' => $vendorName,
                    'amt'    => $amount,
                    'mode'   => $paymentMode,
                    'etype'  => $expenseType,
                    'pscope' => $purchaseScope,
                    'bid'    => $bulkItemId,
                    'pdate'  => $purchaseDate,
                    'notes'  => $notes,
                    'uid'    => $userId,
                ]
            );

            Database::commit();

            Response::success([
                'id'             => $id,
                'item_name'      => $itemName,
                'category'       => $category,
                'quantity'       => $quantity,
                'unit'           => $unit,
                'vendor_name'    => $vendorName,
                'amount'         => $amount,
                'payment_mode'   => $paymentMode,
                'expense_type'   => $expenseType,
                'purchase_scope' => $purchaseScope,
                'bulk_item_id'   => $bulkItemId,
                'purchase_date'  => $purchaseDate,
                'notes'          => $notes ?: '',
            ], 'Purchase recorded successfully', 201);
        } catch (\Exception $e) {
            Database::rollBack();
            Response::error('Failed to save purchase: ' . $e->getMessage(), 500);
        }
    }

    /**
     * DELETE /inventory/purchases/{id}
     */
    public function deletePurchase(Request $request): void
    {
        $restaurantId = $request->getAttribute('restaurant_id');
        $id = $request->param('id') ?: $request->getAttribute('id') ?: $request->query('id');

        if (empty($id)) {
            Response::error('Purchase ID is required', 400);
        }

        try {
            Database::beginTransaction();

            $existing = Database::fetchOne(
                "SELECT id, quantity, amount, COALESCE(purchase_scope, 'DAILY_USE') AS purchase_scope, bulk_item_id
                 FROM daily_purchases WHERE id = :id AND restaurant_id = :restro LIMIT 1",
                ['id' => $id, 'restro' => $restaurantId]
            );

            if ($existing && $existing['purchase_scope'] === 'BULK_STOCK' && !empty($existing['bulk_item_id'])) {
                $bulk = Database::fetchOne(
                    "SELECT id, total_purchased_qty, current_stock, total_spent
                     FROM bulk_stock_items WHERE id = :bid AND restaurant_id = :restro LIMIT 1" . Database::forUpdate(),
                    ['bid' => $existing['bulk_item_id'], 'restro' => $restaurantId]
                );
                if ($bulk) {
                    $newTotalQty = max(0.0, (float)$bulk['total_purchased_qty'] - (float)$existing['quantity']);
                    $newCurrent  = max(0.0, (float)$bulk['current_stock'] - (float)$existing['quantity']);
                    $newSpent    = max(0.0, (float)$bulk['total_spent'] - (float)$existing['amount']);
                    $newAvgCost  = $newTotalQty > 0 ? round($newSpent / $newTotalQty, 2) : 0.0;
                    Database::execute(
                        "UPDATE bulk_stock_items
                         SET total_purchased_qty = :tqty, current_stock = :cstock, total_spent = :tspent, avg_unit_cost = :avg, updated_at = CURRENT_TIMESTAMP
                         WHERE id = :bid",
                        [
                            'tqty'   => $newTotalQty,
                            'cstock' => $newCurrent,
                            'tspent' => $newSpent,
                            'avg'    => $newAvgCost,
                            'bid'    => $bulk['id'],
                        ]
                    );
                }
            }

            Database::execute(
                "DELETE FROM daily_purchases WHERE id = :id AND restaurant_id = :restro",
                ['id' => $id, 'restro' => $restaurantId]
            );

            Database::commit();
            Response::success(['id' => $id], 'Purchase record deleted successfully');
        } catch (\Exception $e) {
            Database::rollBack();
            Response::error('Failed to delete purchase record: ' . $e->getMessage(), 500);
        }
    }

    /**
     * GET /inventory/daily-summary
     */
    public function dailySummary(Request $request): void
    {
        $restaurantId = $request->getAttribute('restaurant_id');
        $date = $request->query('date') ?: date('Y-m-d');

        try {
            if (method_exists(Database::class, 'ensureOrderSoftDeleteColumn')) {
                Database::ensureOrderSoftDeleteColumn();
            }
            // 1. Total Completed Sales for this Restaurant on requested KOT date
            $salesRow = Database::fetchOne(
                "SELECT COALESCE(SUM(grand_total), 0.0) AS total_sales, COUNT(*) AS order_count 
                 FROM orders 
                 WHERE restaurant_id = :restro 
                   AND status = 'COMPLETED' 
                   AND COALESCE(is_deleted, 0) = 0
                   AND DATE(COALESCE(created_at, completed_at)) = :pdate",
                ['restro' => $restaurantId, 'pdate' => $date]
            );

            $totalSales = $salesRow ? (float)$salesRow['total_sales'] : 0.0;
            $orderCount = $salesRow ? (int)$salesRow['order_count'] : 0;

            // 2. Total Purchases & Other Expenses for this Restaurant on requested date
            $purchasesRow = Database::fetchOne(
                "SELECT 
                    COALESCE(SUM(CASE WHEN expense_type = 'PURCHASE' THEN amount ELSE 0 END), 0.0) AS total_purchases,
                    COALESCE(SUM(CASE WHEN expense_type = 'EXPENSE' THEN amount ELSE 0 END), 0.0) AS total_expenses,
                    COALESCE(SUM(amount), 0.0) AS total_outflow,
                    COUNT(*) AS entry_count
                 FROM daily_purchases 
                 WHERE restaurant_id = :restro 
                   AND purchase_date = :pdate",
                ['restro' => $restaurantId, 'pdate' => $date]
            );

            $totalPurchases = $purchasesRow ? (float)$purchasesRow['total_purchases'] : 0.0;
            $totalExpenses  = $purchasesRow ? (float)$purchasesRow['total_expenses'] : 0.0;
            $totalOutflow   = $purchasesRow ? (float)$purchasesRow['total_outflow'] : 0.0;
            $entryCount     = $purchasesRow ? (int)$purchasesRow['entry_count'] : 0;

            $netProfit = $totalSales - $totalOutflow;

            Response::success([
                'date'            => $date,
                'total_sales'     => $totalSales,
                'order_count'     => $orderCount,
                'total_purchases' => $totalPurchases,
                'total_expenses'  => $totalExpenses,
                'total_outflow'   => $totalOutflow,
                'entry_count'     => $entryCount,
                'net_profit'      => $netProfit,
            ], 'Daily summary retrieved successfully');
        } catch (\Exception $e) {
            Response::error('Failed to compute daily summary: ' . $e->getMessage(), 500);
        }
    }

    /**
     * GET /inventory/bulk-stock
     * List all bulk store items with remaining stock & average unit cost
     */
    public function listBulkStock(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'daily_hisaab');
        $restaurantId = $request->getAttribute('restaurant_id');

        try {
            $rows = Database::fetchAll(
                "SELECT id, item_name, category, unit, total_purchased_qty, current_stock,
                        total_spent, avg_unit_cost, last_vendor_name, last_purchase_date, updated_at
                 FROM bulk_stock_items
                 WHERE restaurant_id = :restro
                 ORDER BY updated_at DESC, item_name ASC",
                ['restro' => $restaurantId]
            );

            $data = array_map(function ($row) {
                $totalPurchased = (float)$row['total_purchased_qty'];
                $currentStock   = (float)$row['current_stock'];
                return [
                    'id'                  => (string)$row['id'],
                    'item_name'           => (string)$row['item_name'],
                    'category'            => (string)($row['category'] ?? 'Bulk Store'),
                    'unit'                => (string)$row['unit'],
                    'total_purchased_qty' => $totalPurchased,
                    'current_stock'       => $currentStock,
                    'total_issued_qty'    => max(0.0, $totalPurchased - $currentStock),
                    'total_spent'         => (float)$row['total_spent'],
                    'avg_unit_cost'       => (float)$row['avg_unit_cost'],
                    'last_vendor_name'    => (string)($row['last_vendor_name'] ?? ''),
                    'last_purchase_date'  => (string)($row['last_purchase_date'] ?? ''),
                    'updated_at'          => (string)$row['updated_at'],
                ];
            }, $rows);

            Response::success($data, 'Bulk stock items retrieved successfully');
        } catch (\Exception $e) {
            Response::error('Failed to load bulk stock: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /inventory/bulk-stock/issue
     * Issue bulk stock to a staff member / kitchen
     */
    public function issueBulkStock(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'daily_hisaab');
        $restaurantId = $request->getAttribute('restaurant_id');
        $branchId     = $request->getAttribute('branch_id');
        $user         = $request->getAttribute('user');
        $userId       = $user ? $user['id'] : null;
        $input        = $request->input();

        $validator = Validator::make($input, [
            'bulk_item_id'   => 'required',
            'quantity'       => 'required|numeric',
            'issued_to_name' => 'required|min:1',
        ]);

        if ($validator->fails()) {
            Response::error('Validation failed', 422, $validator->errors());
            return;
        }

        $bulkItemId    = trim((string)$input['bulk_item_id']);
        $qty           = (float)$input['quantity'];
        $issuedToName  = trim((string)$input['issued_to_name']);
        $issuedToUid   = isset($input['issued_to_user_id']) && is_numeric($input['issued_to_user_id']) ? (int)$input['issued_to_user_id'] : null;
        $issueDate     = !empty($input['issue_date']) ? trim((string)$input['issue_date']) : date('Y-m-d');
        $notes         = !empty($input['notes']) ? trim((string)$input['notes']) : null;

        if ($qty <= 0) {
            Response::error('Quantity must be greater than 0', 422);
            return;
        }

        Database::beginTransaction();

        try {
            $bulk = Database::fetchOne(
                "SELECT id, item_name, unit, current_stock, avg_unit_cost
                 FROM bulk_stock_items
                 WHERE id = :id AND restaurant_id = :restro
                 LIMIT 1" . Database::forUpdate(),
                ['id' => $bulkItemId, 'restro' => $restaurantId]
            );

            if (!$bulk) {
                Database::rollBack();
                Response::notFound('Bulk stock item not found');
                return;
            }

            $available = (float)$bulk['current_stock'];
            // Double-submit guard for identical bulk stock issue within 15 seconds
            $recentIssue = Database::fetchOne(
                "SELECT id, quantity, total_cost FROM bulk_stock_issues
                 WHERE restaurant_id = :restro
                   AND bulk_item_id = :bid
                   AND ABS(quantity - :qty) < 0.001
                   AND COALESCE(issued_to_name, '') = :staff
                   AND created_at >= DATE_SUB(NOW(), INTERVAL 15 SECOND)
                 ORDER BY created_at DESC LIMIT 1",
                [
                    'restro' => $restaurantId,
                    'bid'    => $bulkItemId,
                    'qty'    => $qty,
                    'staff'  => $issuedToName,
                ]
            );
            if ($recentIssue) {
                Database::rollBack();
                Response::success([
                    'id'           => (string)$recentIssue['id'],
                    'quantity'     => (float)$recentIssue['quantity'],
                    'total_cost'   => (float)$recentIssue['total_cost'],
                    'deduplicated' => true,
                ], 'Stock issue already recorded');
                return;
            }

            if ($qty > $available + 0.0001) {
                Database::rollBack();
                Response::error("Insufficient stock! Available: {$available} {$bulk['unit']}", 422);
                return;
            }

            $newStock  = max(0.0, round($available - $qty, 3));
            $unitCost  = (float)$bulk['avg_unit_cost'];
            $totalCost = round($qty * $unitCost, 2);
            $issueId   = 'ISS-' . strtoupper(substr(UUID::v4(), 0, 8));

            Database::execute(
                "UPDATE bulk_stock_items
                 SET current_stock = :cstock, updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id",
                ['cstock' => $newStock, 'id' => $bulkItemId]
            );

            Database::execute(
                "INSERT INTO bulk_stock_issues (
                    id, restaurant_id, branch_id, bulk_item_id, item_name,
                    quantity, unit, unit_cost, total_cost,
                    issued_to_name, issued_to_user_id, issue_date, notes,
                    created_by_user_id, created_at
                 ) VALUES (
                    :id, :restro, :branch, :bid, :iname,
                    :qty, :unit, :ucost, :tcost,
                    :toname, :touid, :idate, :notes,
                    :uid, CURRENT_TIMESTAMP
                 )",
                [
                    'id'     => $issueId,
                    'restro' => $restaurantId,
                    'branch' => $branchId,
                    'bid'    => $bulkItemId,
                    'iname'  => $bulk['item_name'],
                    'qty'    => $qty,
                    'unit'   => $bulk['unit'],
                    'ucost'  => $unitCost,
                    'tcost'  => $totalCost,
                    'toname' => $issuedToName,
                    'touid'  => $issuedToUid,
                    'idate'  => $issueDate,
                    'notes'  => $notes,
                    'uid'    => $userId,
                ]
            );

            Database::commit();

            Response::success([
                'id'                => $issueId,
                'bulk_item_id'      => $bulkItemId,
                'item_name'         => (string)$bulk['item_name'],
                'quantity'          => $qty,
                'unit'              => (string)$bulk['unit'],
                'unit_cost'         => $unitCost,
                'total_cost'        => $totalCost,
                'issued_to_name'    => $issuedToName,
                'issued_to_user_id' => $issuedToUid,
                'issue_date'        => $issueDate,
                'notes'             => $notes ?: '',
                'remaining_stock'   => $newStock,
            ], 'Stock issued successfully', 201);
        } catch (\Exception $e) {
            Database::rollBack();
            Response::error('Failed to issue stock: ' . $e->getMessage(), 500);
        }
    }

    /**
     * GET /inventory/bulk-stock/issues
     * List bulk stock issue history with optional item/staff/date filters
     */
    public function listBulkStockIssues(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'daily_hisaab');
        $restaurantId = $request->getAttribute('restaurant_id');
        $bulkItemId   = $request->query('bulk_item_id');
        $staff        = $request->query('staff');
        $date         = $request->query('date');
        $fromDate     = $request->query('from_date');
        $toDate       = $request->query('to_date');

        $query = "SELECT id, bulk_item_id, item_name, quantity, unit, unit_cost, total_cost,
                         issued_to_name, issued_to_user_id, issue_date, notes, created_at
                  FROM bulk_stock_issues
                  WHERE restaurant_id = :restro";
        $params = ['restro' => $restaurantId];

        if (!empty($bulkItemId)) {
            $query .= " AND bulk_item_id = :bid";
            $params['bid'] = trim((string)$bulkItemId);
        }
        if (!empty($staff)) {
            $query .= " AND issued_to_name LIKE :staff";
            $params['staff'] = '%' . trim((string)$staff) . '%';
        }
        if (!empty($date)) {
            $query .= " AND issue_date = :idate";
            $params['idate'] = trim((string)$date);
        } elseif (!empty($fromDate) && !empty($toDate)) {
            $query .= " AND issue_date BETWEEN :fdate AND :tdate";
            $params['fdate'] = trim((string)$fromDate);
            $params['tdate'] = trim((string)$toDate);
        }

        $query .= " ORDER BY issue_date DESC, created_at DESC LIMIT 300";

        try {
            $rows = Database::fetchAll($query, $params);
            $data = array_map(function ($row) {
                return [
                    'id'                => (string)$row['id'],
                    'bulk_item_id'      => (string)$row['bulk_item_id'],
                    'item_name'         => (string)$row['item_name'],
                    'quantity'          => (float)$row['quantity'],
                    'unit'              => (string)$row['unit'],
                    'unit_cost'         => (float)$row['unit_cost'],
                    'total_cost'        => (float)$row['total_cost'],
                    'issued_to_name'    => (string)$row['issued_to_name'],
                    'issued_to_user_id' => $row['issued_to_user_id'] ? (int)$row['issued_to_user_id'] : null,
                    'issue_date'        => (string)$row['issue_date'],
                    'notes'             => (string)($row['notes'] ?? ''),
                    'created_at'        => (string)$row['created_at'],
                ];
            }, $rows);

            Response::success($data, 'Bulk stock issues retrieved successfully');
        } catch (\Exception $e) {
            Response::error('Failed to load bulk stock issues: ' . $e->getMessage(), 500);
        }
    }

    /**
     * DELETE /inventory/bulk-stock/{id}
     * Deletes a bulk stock item and its issue history for this restaurant.
     */
    public function deleteBulkStock(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'daily_hisaab');
        self::ensureBulkStockTables();
        $restaurantId = $request->getAttribute('restaurant_id');
        $id = trim((string)($request->param('id') ?: $request->query('id') ?: ''));

        if ($id === '') {
            Response::error('Bulk stock item ID is required', 400);
            return;
        }

        try {
            Database::beginTransaction();
            $existing = Database::fetchOne(
                "SELECT id FROM bulk_stock_items WHERE id = :id AND restaurant_id = :restro LIMIT 1",
                ['id' => $id, 'restro' => $restaurantId]
            );
            if (!$existing) {
                Database::rollBack();
                Response::notFound('Bulk stock item not found');
                return;
            }

            Database::execute(
                "DELETE FROM bulk_stock_issues WHERE bulk_item_id = :id AND restaurant_id = :restro",
                ['id' => $id, 'restro' => $restaurantId]
            );
            Database::execute(
                "DELETE FROM bulk_stock_items WHERE id = :id AND restaurant_id = :restro",
                ['id' => $id, 'restro' => $restaurantId]
            );

            Database::commit();
            Response::success(['deleted' => true], 'Bulk stock item deleted');
        } catch (\Exception $e) {
            Database::rollBack();
            Response::error('Failed to delete bulk stock item: ' . $e->getMessage(), 500);
        }
    }

    /**
     * DELETE /inventory/bulk-stock/issues/{id}
     * Deletes an issue record and restores the issued quantity back to bulk_stock_items.
     */
    public function deleteBulkStockIssue(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'daily_hisaab');
        self::ensureBulkStockTables();
        $restaurantId = $request->getAttribute('restaurant_id');
        $id = trim((string)($request->param('id') ?: $request->query('id') ?: ''));

        if ($id === '') {
            Response::error('Issue ID is required', 400);
            return;
        }

        try {
            Database::beginTransaction();
            $issue = Database::fetchOne(
                "SELECT id, bulk_item_id, quantity FROM bulk_stock_issues WHERE id = :id AND restaurant_id = :restro LIMIT 1",
                ['id' => $id, 'restro' => $restaurantId]
            );
            if (!$issue) {
                Database::rollBack();
                Response::notFound('Issue record not found');
                return;
            }

            $qty = (float)$issue['quantity'];
            $bulkItemId = (string)$issue['bulk_item_id'];

            if ($bulkItemId !== '' && $qty > 0) {
                Database::execute(
                    "UPDATE bulk_stock_items
                     SET current_stock = current_stock + :qty, updated_at = CURRENT_TIMESTAMP
                     WHERE id = :bid AND restaurant_id = :restro",
                    ['qty' => $qty, 'bid' => $bulkItemId, 'restro' => $restaurantId]
                );
            }

            Database::execute(
                "DELETE FROM bulk_stock_issues WHERE id = :id AND restaurant_id = :restro",
                ['id' => $id, 'restro' => $restaurantId]
            );

            Database::commit();
            Response::success(['deleted' => true], 'Issue record deleted & stock restored');
        } catch (\Exception $e) {
            Database::rollBack();
            Response::error('Failed to delete issue record: ' . $e->getMessage(), 500);
        }
    }
}
