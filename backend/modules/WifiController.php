<?php

namespace AISRestro\Modules;

use AISRestro\Core\Request;
use AISRestro\Core\Response;
use AISRestro\Core\Database;
use AISRestro\Core\UUID;
use AISRestro\Core\FeatureFlags;

class WifiController
{
    public static function ensureTables(): void
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;

        try {
            Database::execute(
                "CREATE TABLE IF NOT EXISTS restaurant_wifi_credentials (
                    id VARCHAR(64) PRIMARY KEY,
                    restaurant_id VARCHAR(64) NOT NULL,
                    ssid VARCHAR(150) NULL,
                    password VARCHAR(255) NULL,
                    qr_image_url VARCHAR(500) NULL,
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_wifi_restro (restaurant_id)
                )"
            );
        } catch (\Throwable $e) {
            error_log('[WifiController::ensureTables] ' . $e->getMessage());
        }

        try {
            Database::execute("ALTER TABLE subscription_plans ADD COLUMN max_wifi_credentials INT NOT NULL DEFAULT 1");
        } catch (\Throwable $e) {
            // Column already exists — safe to ignore
        }
    }

    /**
     * GET /wifi
     */
    public function index(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'wifi_qr');
        self::ensureTables();
        $restaurantId = $request->getAttribute('restaurant_id');

        $rows = Database::fetchAll(
            "SELECT id, restaurant_id, ssid, password, qr_image_url, is_active, created_at, updated_at
             FROM restaurant_wifi_credentials
             WHERE restaurant_id = :restro
             ORDER BY created_at DESC",
            ['restro' => $restaurantId]
        );

        $items = array_map(function ($r) {
            return [
                'id'           => (string)$r['id'],
                'ssid'         => (string)($r['ssid'] ?? ''),
                'password'     => (string)($r['password'] ?? ''),
                'qr_image_url' => (string)($r['qr_image_url'] ?? ''),
                'is_active'    => (bool)$r['is_active'],
                'created_at'   => (string)$r['created_at'],
            ];
        }, $rows);

        $maxLimit = $this->getMaxWifiLimit($restaurantId);

        Response::success([
            'items'     => $items,
            'count'     => count($items),
            'max_limit' => $maxLimit,
        ], 'Wi-Fi credentials retrieved');
    }

    /**
     * POST /wifi (Create or Update Wi-Fi + Optional QR Upload)
     */
    public function store(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'wifi_qr');
        self::ensureTables();
        $restaurantId = $request->getAttribute('restaurant_id');

        $input    = !empty($_POST) ? $_POST : $request->input();
        $id       = trim((string)($input['id'] ?? ''));
        $ssid     = trim((string)($input['ssid'] ?? ''));
        $password = trim((string)($input['password'] ?? ''));
        $removeQr = !empty($input['remove_qr']) && ($input['remove_qr'] === '1' || $input['remove_qr'] === true || $input['remove_qr'] === 'true');

        // Rule: If SSID is provided, Password is COMPULSORY
        if ($ssid !== '' && $password === '') {
            Response::error('Wi-Fi password is required when SSID name is entered.', 422);
            return;
        }

        $existing = null;
        if ($id !== '') {
            $existing = Database::fetchOne(
                "SELECT id, qr_image_url FROM restaurant_wifi_credentials WHERE id = :id AND restaurant_id = :restro LIMIT 1",
                ['id' => $id, 'restro' => $restaurantId]
            );
            if (!$existing) {
                Response::error('Wi-Fi entry not found for this restaurant.', 404);
                return;
            }
        } else {
            // Check subscription plan max Wi-Fi limit on create
            $maxLimit = $this->getMaxWifiLimit($restaurantId);
            $cntRow = Database::fetchOne(
                "SELECT COUNT(*) AS cnt FROM restaurant_wifi_credentials WHERE restaurant_id = :restro",
                ['restro' => $restaurantId]
            );
            $currentCount = (int)($cntRow['cnt'] ?? 0);
            if ($currentCount >= $maxLimit) {
                Response::error("Your current plan allows maximum {$maxLimit} Wi-Fi credentials. Upgrade your plan to add more.", 422);
                return;
            }
        }

        $oldQrUrl = $existing ? (string)($existing['qr_image_url'] ?? '') : '';
        $newQrUrl = $removeQr ? '' : $oldQrUrl;

        // Handle optional QR image upload
        if (!empty($_FILES['qr_image']) && ($_FILES['qr_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['qr_image'];
            if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                Response::error('QR image upload failed (error code ' . $file['error'] . ')', 422);
                return;
            }
            if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
                Response::error('QR image must be under 5 MB.', 422);
                return;
            }

            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime  = $finfo->file($file['tmp_name']) ?: '';
            $extMap = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
                'image/gif'  => 'gif',
            ];
            if (!isset($extMap[$mime])) {
                Response::error('Invalid QR file type. Only JPG, PNG, WEBP or GIF allowed.', 422);
                return;
            }

            $uploadDir = dirname(__DIR__) . '/uploads/wifi';
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0755, true);
            }

            $safeRestro = preg_replace('/[^a-zA-Z0-9_-]/', '', $restaurantId);
            $filename   = 'wifi_' . $safeRestro . '_' . strtolower(substr(UUID::v4(), 0, 8)) . '.' . $extMap[$mime];
            $destPath   = $uploadDir . '/' . $filename;

            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                Response::error('Could not save uploaded QR image on server.', 500);
                return;
            }

            $newQrUrl = $this->buildPublicUploadUrl('uploads/wifi/' . $filename);

            // Delete old QR file if replacing
            if ($oldQrUrl !== '') {
                $this->deleteQrFile($oldQrUrl);
            }
        } elseif ($removeQr && $oldQrUrl !== '') {
            $this->deleteQrFile($oldQrUrl);
        }

        if ($ssid === '' && $newQrUrl === '') {
            Response::error('Please upload a Wi-Fi QR code or enter Wi-Fi SSID & password.', 422);
            return;
        }

        if ($existing) {
            Database::execute(
                "UPDATE restaurant_wifi_credentials
                 SET ssid = :ssid, password = :pass, qr_image_url = :qr, updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND restaurant_id = :restro",
                [
                    'ssid'   => $ssid !== '' ? $ssid : null,
                    'pass'   => $password !== '' ? $password : null,
                    'qr'     => $newQrUrl !== '' ? $newQrUrl : null,
                    'id'     => $id,
                    'restro' => $restaurantId,
                ]
            );
        } else {
            $id = 'WIFI-' . strtoupper(substr(UUID::v4(), 0, 8));
            Database::execute(
                "INSERT INTO restaurant_wifi_credentials (id, restaurant_id, ssid, password, qr_image_url, is_active)
                 VALUES (:id, :restro, :ssid, :pass, :qr, 1)",
                [
                    'id'     => $id,
                    'restro' => $restaurantId,
                    'ssid'   => $ssid !== '' ? $ssid : null,
                    'pass'   => $password !== '' ? $password : null,
                    'qr'     => $newQrUrl !== '' ? $newQrUrl : null,
                ]
            );
        }

        $saved = Database::fetchOne(
            "SELECT id, ssid, password, qr_image_url, is_active, created_at
             FROM restaurant_wifi_credentials WHERE id = :id AND restaurant_id = :restro LIMIT 1",
            ['id' => $id, 'restro' => $restaurantId]
        );

        Response::success([
            'id'           => (string)$saved['id'],
            'ssid'         => (string)($saved['ssid'] ?? ''),
            'password'     => (string)($saved['password'] ?? ''),
            'qr_image_url' => (string)($saved['qr_image_url'] ?? ''),
            'is_active'    => (bool)$saved['is_active'],
            'created_at'   => (string)$saved['created_at'],
        ], 'Wi-Fi credentials saved successfully');
    }

    /**
     * DELETE /wifi/{id}
     */
    public function destroy(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'wifi_qr');
        self::ensureTables();
        $restaurantId = $request->getAttribute('restaurant_id');
        $id           = trim((string)($request->param('id') ?: $request->query('id') ?: ''));

        $existing = Database::fetchOne(
            "SELECT id, qr_image_url FROM restaurant_wifi_credentials WHERE id = :id AND restaurant_id = :restro LIMIT 1",
            ['id' => $id, 'restro' => $restaurantId]
        );

        if (!$existing) {
            Response::error('Wi-Fi entry not found', 404);
            return;
        }

        if (!empty($existing['qr_image_url'])) {
            $this->deleteQrFile((string)$existing['qr_image_url']);
        }

        Database::execute(
            "DELETE FROM restaurant_wifi_credentials WHERE id = :id AND restaurant_id = :restro",
            ['id' => $id, 'restro' => $restaurantId]
        );

        Response::success(['deleted' => true], 'Wi-Fi credentials deleted');
    }

    // --- PRIVATE HELPERS ---

    private function getMaxWifiLimit(string $restaurantId): int
    {
        try {
            $row = Database::fetchOne(
                "SELECT p.max_wifi_credentials, p.price, p.name
                 FROM subscriptions s
                 LEFT JOIN subscription_plans p ON (p.id = s.plan_id OR p.id = s.subscription_plan_id)
                 WHERE s.restaurant_id = :restro
                 ORDER BY COALESCE(s.expires_at, s.ends_at) DESC, s.id DESC
                 LIMIT 1",
                ['restro' => $restaurantId]
            );
            if ($row) {
                $explicit = isset($row['max_wifi_credentials']) ? (int)$row['max_wifi_credentials'] : 0;
                if ($explicit > 0) {
                    return $explicit;
                }
                $price = (float)($row['price'] ?? 0);
                if ($price >= 999) return 5;
                if ($price >= 499) return 3;
                return 1;
            }
        } catch (\Throwable $e) {}

        // Trial fallback
        return 3;
    }

    private function buildPublicUploadUrl(string $relativePath): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'restro.trakiyo.in';
        $scriptDir = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/index.php'), '/\\');
        return $scheme . '://' . $host . $scriptDir . '/' . ltrim($relativePath, '/');
    }

    private function deleteQrFile(string $urlOrPath): void
    {
        $pos = strpos($urlOrPath, 'uploads/wifi/');
        if ($pos === false) return;
        $rel = substr($urlOrPath, $pos);
        $uploadsRoot = realpath(dirname(__DIR__) . '/uploads/wifi');
        $target = $uploadsRoot !== false ? realpath(dirname(__DIR__) . '/' . $rel) : false;
        if ($uploadsRoot !== false && $target !== false && str_starts_with($target, $uploadsRoot . DIRECTORY_SEPARATOR) && is_file($target)) {
            @unlink($target);
        }
    }
}
