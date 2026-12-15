<?php

namespace AISRestro\Core;

class FeatureFlags
{
    /**
     * Canonical feature catalog for subscription plan gating.
     */
    public const CATALOG = [
        'pos_orders' => [
            'label'       => 'POS Orders & Billing',
            'description' => 'Add, edit, hold and complete dine-in / takeaway orders',
            'basic'       => true,
        ],
        'kot_printing' => [
            'label'       => 'KOT Printing',
            'description' => 'Print Kitchen Order Tickets and incremental add-on KOTs',
            'basic'       => true,
        ],
        'bill_printing' => [
            'label'       => 'Bill / Receipt Printing',
            'description' => 'Print thermal customer bills & invoices',
            'basic'       => true,
        ],
        'menu_management' => [
            'label'       => 'Menu Management',
            'description' => 'Add, edit and delete dishes and categories',
            'basic'       => true,
        ],
        'item_reports' => [
            'label'       => 'Item Reports',
            'description' => 'Item-wise sales quantity and revenue analytics',
            'basic'       => true,
        ],
        'order_reports' => [
            'label'       => 'Order Reports',
            'description' => 'Closed, on-hold and all order history reports',
            'basic'       => true,
        ],
        'daily_hisaab' => [
            'label'       => 'Daily Hisaab & Expenses',
            'description' => 'Track daily raw material purchases & expense reports',
            'basic'       => false,
        ],
        'udhaar_khata' => [
            'label'       => 'Udhaar Khata',
            'description' => 'Customer credit ledger & WhatsApp payment reminders',
            'basic'       => false,
        ],
        'digital_qr_menu' => [
            'label'       => 'Digital QR Menu',
            'description' => 'Generate, print & share table QR menu',
            'basic'       => false,
        ],
        'stock_summary' => [
            'label'       => 'Stock Summary & Inventory',
            'description' => 'Inventory levels and stock movement tracking',
            'basic'       => false,
        ],
        'insights' => [
            'label'       => 'Business Insights',
            'description' => 'Peak hours, channel breakdown & profit insights',
            'basic'       => false,
        ],
        'manage_staff' => [
            'label'       => 'Manage Staff',
            'description' => 'Add and manage cashier / captain staff logins',
            'basic'       => false,
        ],
        'regular_customers' => [
            'label'       => 'Regular Customers CRM',
            'description' => 'Save and manage regular customer directory',
            'basic'       => false,
        ],
        'receipt_settings' => [
            'label'       => 'Custom Receipt Settings',
            'description' => 'Customize thermal receipt header, footer, font & QR',
            'basic'       => false,
        ],
        'whatsapp_marketing' => [
            'label'       => 'WhatsApp Bulk Marketing',
            'description' => 'Send approved WhatsApp template campaigns via Meta Cloud API',
            'basic'       => false,
        ],
        'wifi_qr' => [
            'label'       => 'Wi-Fi QR & Credentials',
            'description' => 'Upload restaurant Wi-Fi QR codes & credentials (plan-limited)',
            'basic'       => false,
        ],
        'staff_attendance' => [
            'label'       => 'Staff Attendance & Salary',
            'description' => 'Daily staff attendance, cash advances & monthly salary calculation',
            'basic'       => false,
        ],
    ];

    /**
     * Returns all features set to $defaultValue.
     */
    public static function allFlags(bool $defaultValue = true): array
    {
        $flags = [];
        foreach (self::CATALOG as $key => $_meta) {
            $flags[$key] = $defaultValue;
        }
        return $flags;
    }

    /**
     * Ensures subscription_plans.feature_flags column exists without failing.
     */
    public static function ensureSchemaColumn(\PDO $pdo): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;
        try {
            $cols = $pdo->query("SHOW COLUMNS FROM subscription_plans LIKE 'feature_flags'")->fetchAll();
            if (empty($cols)) {
                $pdo->exec("ALTER TABLE subscription_plans ADD COLUMN feature_flags TEXT NULL AFTER features");
            }
        } catch (\Throwable $e) {
            // SQLite or restricted permissions fallback: ignore safely
        }
    }

    /**
     * Resolves a full boolean feature map from a subscription_plans row.
     * Legacy plans without feature_flags default to all-enabled for backward compatibility.
     */
    public static function resolveFromPlan(?array $planRow): array
    {
        $defaults = self::allFlags(true);
        if (!$planRow) {
            return $defaults;
        }

        $raw = $planRow['feature_flags'] ?? null;
        if ($raw === null || trim((string)$raw) === '') {
            return $defaults;
        }

        $decoded = is_array($raw) ? $raw : json_decode((string)$raw, true);
        if (!is_array($decoded)) {
            return $defaults;
        }

        $resolved = [];
        foreach (self::CATALOG as $key => $_meta) {
            $resolved[$key] = array_key_exists($key, $decoded) ? (bool)$decoded[$key] : false;
        }
        return $resolved;
    }

    /**
     * Builds human-readable comma-separated feature labels from a boolean flag map.
     */
    public static function toDisplayString(array $flags): string
    {
        $labels = [];
        foreach (self::CATALOG as $key => $meta) {
            if (!empty($flags[$key])) {
                $labels[] = $meta['label'];
            }
        }
        return implode(', ', $labels);
    }

    /**
     * Fetches active subscription status and feature flags for a restaurant.
     */
    public static function getRestaurantStatus(string $restaurantId): array
    {
        try {
            $pdo = Database::getConnection();
            self::ensureSchemaColumn($pdo);
        } catch (\Throwable $e) {
            // Ignore
        }

        $sub = null;
        try {
            $sub = Database::fetchOne(
                "SELECT s.status, COALESCE(s.expires_at, s.ends_at) AS expires_at, p.feature_flags
                 FROM subscriptions s
                 LEFT JOIN subscription_plans p ON (p.id = s.plan_id OR p.id = s.subscription_plan_id)
                 WHERE s.restaurant_id = :restro
                 ORDER BY COALESCE(s.expires_at, s.ends_at) DESC, s.id DESC LIMIT 1",
                ['restro' => $restaurantId]
            );
        } catch (\Throwable $e) {
            try {
                $sub = Database::fetchOne(
                    "SELECT s.status, s.expires_at, p.features
                     FROM subscriptions s
                     LEFT JOIN subscription_plans p ON p.id = s.plan_id
                     WHERE s.restaurant_id = :restro
                     ORDER BY s.expires_at DESC, s.id DESC LIMIT 1",
                    ['restro' => $restaurantId]
                );
            } catch (\Throwable $e2) {
                $sub = null;
            }
        }

        if ($sub) {
            $statusLower = strtolower((string)($sub['status'] ?? ''));
            $expiresAt = (string)($sub['expires_at'] ?? '');
            $expiresTs = $expiresAt !== '' ? strtotime($expiresAt) : false;
            $isDateExpired = ($expiresTs !== false && $expiresTs < time());
            $isStatusActive = in_array($statusLower, ['active', 'trial'], true);
            $isExpired = !$isStatusActive || $isDateExpired;

            return [
                'is_expired' => $isExpired,
                'flags'      => self::resolveFromPlan($sub),
            ];
        }

        // 7-day trial fallback
        $restro = Database::fetchOne("SELECT created_at FROM restaurants WHERE id = :id LIMIT 1", ['id' => $restaurantId]);
        $createdTs = !empty($restro['created_at']) ? strtotime((string)$restro['created_at']) : time();
        $trialEndTs = $createdTs + (7 * 86400);
        $isExpired = ($trialEndTs < time());

        return [
            'is_expired' => $isExpired,
            'flags'      => self::allFlags(true),
        ];
    }

    /**
     * Enforces that the restaurant's subscription is active and includes $featureKey.
     */
    public static function requireFeature(Request $request, string $featureKey): void
    {
        $restaurantId = (string)$request->getAttribute('restaurant_id');
        if ($restaurantId === '') {
            return;
        }

        $status = self::getRestaurantStatus($restaurantId);
        if (!empty($status['is_expired'])) {
            Response::error('Your subscription has expired. Please renew your plan to continue.', 403, [
                'code' => 'SUBSCRIPTION_EXPIRED',
            ]);
        }

        $flags = $status['flags'] ?? [];
        if (array_key_exists($featureKey, $flags) && !$flags[$featureKey]) {
            $label = self::CATALOG[$featureKey]['label'] ?? $featureKey;
            Response::error("{$label} is not included in your current plan. Please upgrade your plan.", 403, [
                'code'        => 'FEATURE_NOT_IN_PLAN',
                'feature_key' => $featureKey,
            ]);
        }
    }
}
