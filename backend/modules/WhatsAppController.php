<?php

namespace AISRestro\Modules;

use AISRestro\Core\Request;
use AISRestro\Core\Response;
use AISRestro\Core\Database;
use AISRestro\Core\UUID;
use AISRestro\Core\Validator;
use AISRestro\Core\FeatureFlags;

class WhatsAppController
{
    private const GRAPH_VERSION = 'v21.0';
    private const IMMEDIATE_BATCH_LIMIT = 25;

    /**
     * Auto-create WhatsApp tables if migration 006 hasn't been executed manually.
     */
    public static function ensureTables(): void
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;

        try {
            Database::execute(
                "CREATE TABLE IF NOT EXISTS whatsapp_configs (
                    id VARCHAR(64) PRIMARY KEY,
                    restaurant_id VARCHAR(64) NOT NULL,
                    phone_number_id VARCHAR(100) NOT NULL,
                    waba_id VARCHAR(100) NULL,
                    access_token TEXT NOT NULL,
                    verify_token VARCHAR(100) NULL,
                    default_country_code VARCHAR(10) NOT NULL DEFAULT '91',
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uniq_whatsapp_restaurant (restaurant_id)
                )"
            );

            Database::execute(
                "CREATE TABLE IF NOT EXISTS whatsapp_campaigns (
                    id VARCHAR(64) PRIMARY KEY,
                    restaurant_id VARCHAR(64) NOT NULL,
                    campaign_name VARCHAR(150) NOT NULL,
                    template_name VARCHAR(150) NOT NULL,
                    language_code VARCHAR(20) NOT NULL DEFAULT 'en',
                    offer_message TEXT NOT NULL,
                    promo_code VARCHAR(64) NULL,
                    audience_type VARCHAR(40) NOT NULL DEFAULT 'ALL',
                    total_recipients INT NOT NULL DEFAULT 0,
                    sent_count INT NOT NULL DEFAULT 0,
                    failed_count INT NOT NULL DEFAULT 0,
                    status VARCHAR(30) NOT NULL DEFAULT 'PENDING',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                )"
            );

            Database::execute(
                "CREATE TABLE IF NOT EXISTS whatsapp_campaign_logs (
                    id VARCHAR(64) PRIMARY KEY,
                    campaign_id VARCHAR(64) NOT NULL,
                    restaurant_id VARCHAR(64) NOT NULL,
                    customer_name VARCHAR(255) NULL,
                    mobile_number VARCHAR(50) NOT NULL,
                    wa_message_id VARCHAR(150) NULL,
                    status VARCHAR(30) NOT NULL DEFAULT 'QUEUED',
                    error_message TEXT NULL,
                    sent_at TIMESTAMP NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )"
            );
        } catch (\Throwable $e) {
            error_log('[WhatsAppController::ensureTables] ' . $e->getMessage());
        }
    }

    /**
     * GET /whatsapp/config
     */
    public function getConfig(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'whatsapp_marketing');
        self::ensureTables();
        $restaurantId = $request->getAttribute('restaurant_id');

        $config = Database::fetchOne(
            "SELECT id, restaurant_id, phone_number_id, waba_id, access_token, verify_token, default_country_code, is_active, updated_at
             FROM whatsapp_configs WHERE restaurant_id = :restro LIMIT 1",
            ['restro' => $restaurantId]
        );

        $customerCounts = Database::fetchOne(
            "SELECT COUNT(*) AS total_customers,
                    COALESCE(SUM(CASE WHEN is_regular = 1 THEN 1 ELSE 0 END), 0) AS regular_customers
             FROM customers
             WHERE restaurant_id = :restro AND mobile_number IS NOT NULL AND TRIM(mobile_number) != ''",
            ['restro' => $restaurantId]
        );

        if (!$config) {
            Response::success([
                'is_configured'        => false,
                'phone_number_id'      => '',
                'waba_id'              => '',
                'verify_token'         => 'aisrestro_wa_webhook',
                'default_country_code' => '91',
                'has_access_token'     => false,
                'token_preview'        => '',
                'is_active'            => false,
                'total_customers'      => (int)($customerCounts['total_customers'] ?? 0),
                'regular_customers'    => (int)($customerCounts['regular_customers'] ?? 0),
            ], 'WhatsApp config not set yet');
            return;
        }

        $rawToken = (string)($config['access_token'] ?? '');
        $tokenPreview = '';
        if (strlen($rawToken) > 10) {
            $tokenPreview = substr($rawToken, 0, 6) . '••••••' . substr($rawToken, -4);
        } elseif ($rawToken !== '') {
            $tokenPreview = '••••••';
        }

        Response::success([
            'is_configured'        => !empty($config['phone_number_id']) && $rawToken !== '',
            'phone_number_id'      => (string)$config['phone_number_id'],
            'waba_id'              => (string)($config['waba_id'] ?? ''),
            'verify_token'         => (string)($config['verify_token'] ?? 'aisrestro_wa_webhook'),
            'default_country_code' => (string)($config['default_country_code'] ?? '91'),
            'has_access_token'     => $rawToken !== '',
            'token_preview'        => $tokenPreview,
            'is_active'            => (bool)$config['is_active'],
            'total_customers'      => (int)($customerCounts['total_customers'] ?? 0),
            'regular_customers'    => (int)($customerCounts['regular_customers'] ?? 0),
        ], 'WhatsApp config retrieved');
    }

    /**
     * POST /whatsapp/config
     */
    public function saveConfig(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'whatsapp_marketing');
        self::ensureTables();
        $restaurantId = $request->getAttribute('restaurant_id');
        $input = $request->input();

        $phoneNumberId = trim((string)($input['phone_number_id'] ?? ''));
        $wabaId        = trim((string)($input['waba_id'] ?? ''));
        $accessToken   = trim((string)($input['access_token'] ?? ''));
        $verifyToken   = trim((string)($input['verify_token'] ?? 'aisrestro_wa_webhook'));
        $countryCode   = preg_replace('/\D+/', '', (string)($input['default_country_code'] ?? '91'));
        if ($countryCode === '') $countryCode = '91';
        $isActive      = isset($input['is_active']) ? (int)(bool)$input['is_active'] : 1;

        if ($phoneNumberId === '') {
            Response::error('Phone Number ID is required', 422);
            return;
        }

        $existing = Database::fetchOne(
            "SELECT id, access_token FROM whatsapp_configs WHERE restaurant_id = :restro LIMIT 1",
            ['restro' => $restaurantId]
        );

        if ($existing) {
            $tokenToSave = $accessToken !== '' ? $accessToken : (string)$existing['access_token'];
            if ($tokenToSave === '') {
                Response::error('Meta Permanent Access Token is required', 422);
                return;
            }
            Database::execute(
                "UPDATE whatsapp_configs
                 SET phone_number_id = :pnid, waba_id = :waba, access_token = :tok,
                     verify_token = :vt, default_country_code = :cc, is_active = :active,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE restaurant_id = :restro",
                [
                    'pnid'   => $phoneNumberId,
                    'waba'   => $wabaId !== '' ? $wabaId : null,
                    'tok'    => $tokenToSave,
                    'vt'     => $verifyToken !== '' ? $verifyToken : 'aisrestro_wa_webhook',
                    'cc'     => $countryCode,
                    'active' => $isActive,
                    'restro' => $restaurantId,
                ]
            );
        } else {
            if ($accessToken === '') {
                Response::error('Meta Permanent Access Token is required', 422);
                return;
            }
            $id = 'WACFG-' . strtoupper(substr(UUID::v4(), 0, 8));
            Database::execute(
                "INSERT INTO whatsapp_configs
                 (id, restaurant_id, phone_number_id, waba_id, access_token, verify_token, default_country_code, is_active)
                 VALUES (:id, :restro, :pnid, :waba, :tok, :vt, :cc, :active)",
                [
                    'id'     => $id,
                    'restro' => $restaurantId,
                    'pnid'   => $phoneNumberId,
                    'waba'   => $wabaId !== '' ? $wabaId : null,
                    'tok'    => $accessToken,
                    'vt'     => $verifyToken !== '' ? $verifyToken : 'aisrestro_wa_webhook',
                    'cc'     => $countryCode,
                    'active' => $isActive,
                ]
            );
        }

        $this->getConfig($request);
    }

    /**
     * POST /whatsapp/test
     * Tests the saved Meta Cloud API credentials against Graph API.
     */
    public function testConnection(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'whatsapp_marketing');
        self::ensureTables();
        $restaurantId = $request->getAttribute('restaurant_id');
        $config = $this->requireActiveConfig($restaurantId);
        if (!$config) return;

        $url = sprintf(
            'https://graph.facebook.com/%s/%s?fields=verified_name,display_phone_number,quality_rating',
            self::GRAPH_VERSION,
            urlencode((string)$config['phone_number_id'])
        );

        $res = $this->callMetaApi('GET', $url, (string)$config['access_token']);
        if (!$res['ok']) {
            Response::error('Meta API connection failed: ' . $res['error'], 400);
            return;
        }

        Response::success([
            'verified_name'        => (string)($res['body']['verified_name'] ?? ''),
            'display_phone_number' => (string)($res['body']['display_phone_number'] ?? ''),
            'quality_rating'       => (string)($res['body']['quality_rating'] ?? 'UNKNOWN'),
        ], 'Meta WhatsApp Cloud API connected successfully');
    }

    /**
     * GET /whatsapp/templates
     * Lists APPROVED templates from Meta WABA if waba_id is configured.
     */
    public function listTemplates(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'whatsapp_marketing');
        self::ensureTables();
        $restaurantId = $request->getAttribute('restaurant_id');
        $config = Database::fetchOne(
            "SELECT phone_number_id, waba_id, access_token FROM whatsapp_configs WHERE restaurant_id = :restro LIMIT 1",
            ['restro' => $restaurantId]
        );

        if (!$config || empty($config['waba_id']) || empty($config['access_token'])) {
            Response::success([], 'Configure WABA ID & Access Token to fetch Meta approved templates');
            return;
        }

        $url = sprintf(
            'https://graph.facebook.com/%s/%s/message_templates?status=APPROVED&limit=50',
            self::GRAPH_VERSION,
            urlencode((string)$config['waba_id'])
        );

        $res = $this->callMetaApi('GET', $url, (string)$config['access_token']);
        if (!$res['ok']) {
            Response::error('Could not fetch templates: ' . $res['error'], 400);
            return;
        }

        $templates = [];
        foreach (($res['body']['data'] ?? []) as $tpl) {
            $bodyText = '';
            foreach (($tpl['components'] ?? []) as $comp) {
                if (($comp['type'] ?? '') === 'BODY') {
                    $bodyText = (string)($comp['text'] ?? '');
                    break;
                }
            }
            preg_match_all('/\{\{([a-zA-Z0-9_]+)\}\}/', $bodyText, $matches);
            $varNames = !empty($matches[1]) ? array_values(array_unique($matches[1])) : [];
            $detectedParams = count($varNames);

            $templates[] = [
                'name'        => (string)($tpl['name'] ?? ''),
                'language'    => (string)($tpl['language'] ?? 'en'),
                'category'    => (string)($tpl['category'] ?? ''),
                'status'      => (string)($tpl['status'] ?? ''),
                'body_text'   => $bodyText,
                'param_count' => min($detectedParams, 3),
                'param_names' => $varNames,
            ];
        }

        Response::success($templates, 'Approved templates retrieved');
    }

    /**
     * GET /whatsapp/campaigns
     */
    public function listCampaigns(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'whatsapp_marketing');
        self::ensureTables();
        $restaurantId = $request->getAttribute('restaurant_id');

        $rows = Database::fetchAll(
            "SELECT c.id, c.campaign_name, c.template_name, c.language_code, c.offer_message, c.promo_code,
                    c.audience_type, c.total_recipients, c.sent_count, c.failed_count, c.status, c.created_at,
                    (SELECT l.error_message FROM whatsapp_campaign_logs l
                     WHERE l.campaign_id = c.id AND l.status = 'FAILED' AND l.error_message IS NOT NULL
                     ORDER BY l.created_at DESC LIMIT 1) AS last_error
             FROM whatsapp_campaigns c
             WHERE c.restaurant_id = :restro
             ORDER BY c.created_at DESC
             LIMIT 30",
            ['restro' => $restaurantId]
        );

        $data = array_map(function ($r) {
            return [
                'id'               => (string)$r['id'],
                'campaign_name'    => (string)$r['campaign_name'],
                'template_name'    => (string)$r['template_name'],
                'language_code'    => (string)$r['language_code'],
                'offer_message'    => (string)$r['offer_message'],
                'promo_code'       => (string)($r['promo_code'] ?? ''),
                'audience_type'    => (string)$r['audience_type'],
                'total_recipients' => (int)$r['total_recipients'],
                'sent_count'       => (int)$r['sent_count'],
                'failed_count'     => (int)$r['failed_count'],
                'status'           => (string)$r['status'],
                'last_error'       => (string)($r['last_error'] ?? ''),
                'created_at'       => (string)$r['created_at'],
            ];
        }, $rows);

        Response::success($data, 'Campaigns retrieved');
    }

    /**
     * POST /whatsapp/campaigns/send
     * Creates a bulk offer campaign and sends immediately (up to batch limit; remaining queued for cron/process).
     */
    public function sendBulkOffer(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'whatsapp_marketing');
        self::ensureTables();
        $restaurantId = $request->getAttribute('restaurant_id');
        $config = $this->requireActiveConfig($restaurantId);
        if (!$config) return;

        $input = $request->input();
        $validator = Validator::make($input, [
            'campaign_name' => 'required|min:2',
            'template_name' => 'required|min:2',
        ]);

        if ($validator->fails()) {
            Response::error('Validation failed', 422, $validator->errors());
            return;
        }

        $campaignName   = trim((string)$input['campaign_name']);
        $templateName   = trim((string)$input['template_name']);
        $languageCode   = trim((string)($input['language_code'] ?? 'en'));
        if ($languageCode === '') $languageCode = 'en';
        $offerMessage   = trim((string)($input['offer_message'] ?? ''));
        if ($offerMessage === '') $offerMessage = "Template: {$templateName}";
        $templateParams = is_array($input['template_params'] ?? null) ? $input['template_params'] : [];
        $encodedParams  = !empty($templateParams) ? json_encode($templateParams, JSON_UNESCAPED_UNICODE) : null;
        $audienceType   = strtoupper(trim((string)($input['audience_type'] ?? 'ALL')));
        $testPhone      = trim((string)($input['test_phone'] ?? ''));
        $paramCount     = isset($input['param_count']) ? (int)$input['param_count'] : count($templateParams);
        if ($paramCount < 0 || $paramCount > 10) $paramCount = 0;

        $countryCode = (string)($config['default_country_code'] ?? '91');
        $recipients  = [];

        if ($audienceType === 'TEST_SINGLE') {
            $normalized = $this->normalizePhone($testPhone, $countryCode);
            if ($normalized === '') {
                Response::error('Valid test phone number is required for Test Send', 422);
                return;
            }
            $recipients[] = ['name' => 'Foodie', 'mobile' => $normalized];
        } else {
            $sql = "SELECT name, mobile_number FROM customers WHERE restaurant_id = :restro";
            if ($audienceType === 'REGULAR') {
                $sql .= " AND is_regular = 1";
            }
            $rows = Database::fetchAll($sql, ['restro' => $restaurantId]);

            $seen = [];
            foreach ($rows as $row) {
                $norm = $this->normalizePhone((string)($row['mobile_number'] ?? ''), $countryCode);
                if ($norm !== '' && !isset($seen[$norm])) {
                    $seen[$norm] = true;
                    $recipients[] = [
                        'name'   => trim((string)($row['name'] ?? '')) ?: 'Foodie',
                        'mobile' => $norm,
                    ];
                }
            }
        }

        if (empty($recipients)) {
            Response::error('No valid customer mobile numbers found for the selected audience.', 422);
            return;
        }

        $campaignId = 'WACMP-' . strtoupper(substr(UUID::v4(), 0, 8));
        $recentCmp = Database::fetchOne(
            "SELECT id, campaign_name, template_name, language_code, offer_message,
                    audience_type, total_recipients, sent_count, failed_count, status, created_at
             FROM whatsapp_campaigns
             WHERE restaurant_id = :restro
               AND campaign_name = :cname
               AND template_name = :tname
               AND audience_type = :aud
               AND created_at >= DATE_SUB(NOW(), INTERVAL 25 SECOND)
             ORDER BY created_at DESC LIMIT 1",
            [
                'restro' => $restaurantId,
                'cname'  => $campaignName,
                'tname'  => $templateName,
                'aud'    => $audienceType,
            ]
        );
        if ($recentCmp) {
            Response::success([
                'campaign'    => $recentCmp,
                'last_error'  => null,
                'queued_left' => 0,
            ], 'Campaign already queued/sent (duplicate prevented)');
            return;
        }

        $total      = count($recipients);

        Database::execute(
            "INSERT INTO whatsapp_campaigns
             (id, restaurant_id, campaign_name, template_name, language_code, offer_message, promo_code, audience_type, total_recipients, status)
             VALUES (:id, :restro, :cname, :tname, :lang, :msg, :promo, :aud, :total, 'PROCESSING')",
            [
                'id'     => $campaignId,
                'restro' => $restaurantId,
                'cname'  => $campaignName,
                'tname'  => $templateName,
                'lang'   => $languageCode,
                'msg'    => $offerMessage,
                'promo'  => $encodedParams,
                'aud'    => $audienceType,
                'total'  => $total,
            ]
        );

        foreach ($recipients as $rec) {
            Database::execute(
                "INSERT INTO whatsapp_campaign_logs (id, campaign_id, restaurant_id, customer_name, mobile_number, status)
                 VALUES (:id, :cid, :restro, :cname, :mob, 'QUEUED')",
                [
                    'id'     => 'WALOG-' . strtoupper(substr(UUID::v4(), 0, 8)),
                    'cid'    => $campaignId,
                    'restro' => $restaurantId,
                    'cname'  => $rec['name'],
                    'mob'    => $rec['mobile'],
                ]
            );
        }

        $batchResult = $this->processCampaignBatch($campaignId, $config, self::IMMEDIATE_BATCH_LIMIT, $paramCount);

        $campaign = Database::fetchOne(
            "SELECT id, campaign_name, template_name, language_code, offer_message, promo_code,
                    audience_type, total_recipients, sent_count, failed_count, status, created_at
             FROM whatsapp_campaigns WHERE id = :id LIMIT 1",
            ['id' => $campaignId]
        );

        Response::success([
            'campaign'     => $campaign,
            'last_error'   => $batchResult['last_error'],
            'queued_left'  => $batchResult['queued_left'],
        ], $batchResult['queued_left'] > 0
            ? 'Campaign started! First batch sent, remaining queued for background delivery.'
            : 'Campaign processed!');
    }

    /**
     * POST /whatsapp/campaigns/{id}/process
     * Processes next queued batch for a campaign (can be triggered from app or Hostinger cron).
     */
    public function processCampaign(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'whatsapp_marketing');
        self::ensureTables();
        $restaurantId = $request->getAttribute('restaurant_id');
        $campaignId   = trim((string)($request->param('id') ?: $request->query('id') ?: ''));
        $config       = $this->requireActiveConfig($restaurantId);
        if (!$config) return;

        $campaign = Database::fetchOne(
            "SELECT id FROM whatsapp_campaigns WHERE id = :id AND restaurant_id = :restro LIMIT 1",
            ['id' => $campaignId, 'restro' => $restaurantId]
        );
        if (!$campaign) {
            Response::error('Campaign not found', 404);
            return;
        }

        $res = $this->processCampaignBatch($campaignId, $config, self::IMMEDIATE_BATCH_LIMIT, 2);
        Response::success($res, 'Batch processed');
    }

    /**
     * GET /whatsapp/cron/process
     * Hostinger Cron endpoint to drain QUEUED messages across all active restaurants.
     */
    public function cronProcessQueue(Request $request): void
    {
        self::ensureTables();
        $pendingCampaigns = Database::fetchAll(
            "SELECT DISTINCT c.id, c.restaurant_id
             FROM whatsapp_campaigns c
             INNER JOIN whatsapp_campaign_logs l ON l.campaign_id = c.id
             WHERE l.status = 'QUEUED'
             LIMIT 10"
        );

        $processed = 0;
        foreach ($pendingCampaigns as $row) {
            $config = Database::fetchOne(
                "SELECT * FROM whatsapp_configs WHERE restaurant_id = :restro AND is_active = 1 LIMIT 1",
                ['restro' => $row['restaurant_id']]
            );
            if ($config) {
                $this->processCampaignBatch((string)$row['id'], $config, 25, 2);
                $processed++;
            }
        }

        Response::success(['campaigns_processed' => $processed], 'Cron queue run complete');
    }

    /**
     * GET /webhooks/whatsapp (Meta Webhook Verification)
     */
    public function webhookVerify(Request $request): void
    {
        $mode      = $request->query('hub_mode') ?? ($_GET['hub_mode'] ?? '');
        $token     = $request->query('hub_verify_token') ?? ($_GET['hub_verify_token'] ?? '');
        $challenge = $request->query('hub_challenge') ?? ($_GET['hub_challenge'] ?? '');

        if ($mode === 'subscribe' && $token !== '') {
            self::ensureTables();
            $match = Database::fetchOne(
                "SELECT id FROM whatsapp_configs WHERE verify_token = :vt LIMIT 1",
                ['vt' => $token]
            );
            if ($match || $token === 'aisrestro_wa_webhook') {
                http_response_code(200);
                echo $challenge;
                exit;
            }
        }

        http_response_code(403);
        echo 'Verification failed';
        exit;
    }

    /**
     * POST /webhooks/whatsapp (Meta Delivery Status Updates)
     */
    public function webhookReceive(Request $request): void
    {
        self::ensureTables();
        $payload = $request->input();

        try {
            $touchedCampaignIds = [];
            $entries = $payload['entry'] ?? [];
            foreach ($entries as $entry) {
                foreach (($entry['changes'] ?? []) as $change) {
                    $statuses = $change['value']['statuses'] ?? [];
                    foreach ($statuses as $st) {
                        $msgId  = (string)($st['id'] ?? '');
                        $status = strtoupper((string)($st['status'] ?? ''));
                        if ($msgId !== '' && in_array($status, ['SENT', 'DELIVERED', 'READ', 'FAILED'], true)) {
                            $errMsg = null;
                            if ($status === 'FAILED' && !empty($st['errors'][0])) {
                                $errCode = (string)($st['errors'][0]['code'] ?? '');
                                $errText = (string)($st['errors'][0]['message'] ?? ($st['errors'][0]['title'] ?? 'Delivery failed'));
                                $errMsg  = $errCode !== '' ? "[{$errCode}] {$errText}" : $errText;
                            }
                            $logRow = Database::fetchOne(
                                "SELECT campaign_id FROM whatsapp_campaign_logs WHERE wa_message_id = :mid LIMIT 1",
                                ['mid' => $msgId]
                            );
                            Database::execute(
                                "UPDATE whatsapp_campaign_logs
                                 SET status = :st, error_message = COALESCE(:err, error_message)
                                 WHERE wa_message_id = :mid",
                                ['st' => $status, 'err' => $errMsg, 'mid' => $msgId]
                            );
                            if (!empty($logRow['campaign_id'])) {
                                $touchedCampaignIds[(string)$logRow['campaign_id']] = true;
                            }
                        }
                    }
                }
            }

            foreach (array_keys($touchedCampaignIds) as $cid) {
                $counts = Database::fetchOne(
                    "SELECT
                        COALESCE(SUM(CASE WHEN status IN ('SENT','DELIVERED','READ') THEN 1 ELSE 0 END), 0) AS sent_cnt,
                        COALESCE(SUM(CASE WHEN status = 'FAILED' THEN 1 ELSE 0 END), 0) AS fail_cnt,
                        COALESCE(SUM(CASE WHEN status = 'QUEUED' THEN 1 ELSE 0 END), 0) AS queued_cnt
                     FROM whatsapp_campaign_logs WHERE campaign_id = :cid",
                    ['cid' => $cid]
                );
                $sentCnt   = (int)($counts['sent_cnt'] ?? 0);
                $failCnt   = (int)($counts['fail_cnt'] ?? 0);
                $queuedCnt = (int)($counts['queued_cnt'] ?? 0);
                $cmpStatus = $queuedCnt > 0 ? 'PROCESSING' : ($sentCnt > 0 ? 'COMPLETED' : 'FAILED');
                Database::execute(
                    "UPDATE whatsapp_campaigns
                     SET sent_count = :sent, failed_count = :fail, status = :st, updated_at = CURRENT_TIMESTAMP
                     WHERE id = :id",
                    ['sent' => $sentCnt, 'fail' => $failCnt, 'st' => $cmpStatus, 'id' => $cid]
                );
            }
        } catch (\Throwable $e) {
            error_log('[WhatsApp Webhook] ' . $e->getMessage());
        }

        Response::success(['received' => true], 'Webhook processed');
    }

    // --- PRIVATE HELPERS ---

    private function processCampaignBatch(string $campaignId, array $config, int $limit, int $paramCount): array
    {
        $campaign = Database::fetchOne(
            "SELECT * FROM whatsapp_campaigns WHERE id = :id LIMIT 1",
            ['id' => $campaignId]
        );
        if (!$campaign) {
            return ['sent' => 0, 'failed' => 0, 'queued_left' => 0, 'last_error' => null];
        }

        $logs = Database::fetchAll(
            "SELECT id, customer_name, mobile_number
             FROM whatsapp_campaign_logs
             WHERE campaign_id = :cid AND status = 'QUEUED'
             LIMIT " . (int)$limit,
            ['cid' => $campaignId]
        );

        $url        = sprintf('https://graph.facebook.com/%s/%s/messages', self::GRAPH_VERSION, urlencode((string)$config['phone_number_id']));
        $token      = (string)$config['access_token'];
        $sentNow    = 0;
        $failedNow  = 0;
        $lastError  = null;

        $fullMessage = (string)$campaign['offer_message'];
        $savedTemplateParams = [];
        if (!empty($campaign['promo_code'])) {
            $decodedParams = json_decode((string)$campaign['promo_code'], true);
            if (is_array($decodedParams)) {
                $savedTemplateParams = $decodedParams;
            }
        }

        // Auto-detect template parameter names (supports both {{1}} positional & {{name}} named vars)
        $templateVarNames = null;
        if (!empty($config['waba_id'])) {
            $tplUrl = sprintf(
                'https://graph.facebook.com/%s/%s/message_templates?name=%s&limit=5',
                self::GRAPH_VERSION,
                urlencode((string)$config['waba_id']),
                urlencode((string)$campaign['template_name'])
            );
            $tplRes = $this->callMetaApi('GET', $tplUrl, $token);
            if ($tplRes['ok'] && !empty($tplRes['body']['data'])) {
                foreach ($tplRes['body']['data'] as $tplItem) {
                    if (($tplItem['name'] ?? '') === $campaign['template_name']) {
                        foreach (($tplItem['components'] ?? []) as $comp) {
                            if (($comp['type'] ?? '') === 'BODY') {
                                preg_match_all('/\{\{([a-zA-Z0-9_]+)\}\}/', (string)($comp['text'] ?? ''), $m);
                                $templateVarNames = !empty($m[1]) ? array_values(array_unique($m[1])) : [];
                                break;
                            }
                        }
                        break;
                    }
                }
            }
        }

        foreach ($logs as $log) {
            $payload = [
                'messaging_product' => 'whatsapp',
                'recipient_type'    => 'individual',
                'to'                => (string)$log['mobile_number'],
                'type'              => 'template',
                'template'          => [
                    'name'     => (string)$campaign['template_name'],
                    'language' => ['code' => (string)$campaign['language_code']],
                ],
            ];

            $custName = (string)($log['customer_name'] ?: 'Foodie');

            if ($templateVarNames !== null) {
                // Exact template schema from Meta
                if (!empty($templateVarNames)) {
                    $params = [];
                    foreach ($templateVarNames as $idx => $varName) {
                        if (array_key_exists($varName, $savedTemplateParams)) {
                            $rawVal = (string)$savedTemplateParams[$varName];
                            $val = ($rawVal === '__AUTO_CUSTOMER_NAME__' || trim($rawVal) === '') ? $custName : $rawVal;
                        } else {
                            $val = ($varName === 'name' || $varName === 'customer_name' || ($idx === 0 && count($templateVarNames) > 1))
                                ? $custName
                                : $fullMessage;
                        }
                        $p = ['type' => 'text', 'text' => $val];
                        if (!ctype_digit((string)$varName)) {
                            $p['parameter_name'] = (string)$varName;
                        }
                        $params[] = $p;
                    }
                    $payload['template']['components'] = [
                        ['type' => 'body', 'parameters' => $params],
                    ];
                }
            } elseif (!empty($savedTemplateParams)) {
                $params = [];
                foreach ($savedTemplateParams as $varName => $rawVal) {
                    $val = ((string)$rawVal === '__AUTO_CUSTOMER_NAME__' || trim((string)$rawVal) === '') ? $custName : (string)$rawVal;
                    $p = ['type' => 'text', 'text' => $val];
                    if (!ctype_digit((string)$varName)) {
                        $p['parameter_name'] = (string)$varName;
                    }
                    $params[] = $p;
                }
                $payload['template']['components'] = [
                    ['type' => 'body', 'parameters' => $params],
                ];
            } elseif ($paramCount > 0 && strtolower((string)$campaign['template_name']) !== 'hello_world') {
                $params = [];
                if ($paramCount === 1) {
                    $params[] = ['type' => 'text', 'text' => $fullMessage];
                } else {
                    $params[] = ['type' => 'text', 'text' => $custName];
                    $params[] = ['type' => 'text', 'text' => $fullMessage];
                }
                $payload['template']['components'] = [
                    [
                        'type'       => 'body',
                        'parameters' => $params,
                    ],
                ];
            }

            $res = $this->callMetaApi('POST', $url, $token, $payload);
            // Auto-fallback: if template expects 0 parameters (#132000), retry once without body components
            if (
                !$res['ok'] &&
                isset($payload['template']['components']) &&
                (str_contains((string)$res['error'], '132000') || stripos((string)$res['error'], 'Number of parameters') !== false)
            ) {
                unset($payload['template']['components']);
                $res = $this->callMetaApi('POST', $url, $token, $payload);
            }
            if ($res['ok']) {
                $waMsgId = (string)($res['body']['messages'][0]['id'] ?? '');
                Database::execute(
                    "UPDATE whatsapp_campaign_logs
                     SET status = 'SENT', wa_message_id = :mid, sent_at = CURRENT_TIMESTAMP
                     WHERE id = :id",
                    ['mid' => $waMsgId, 'id' => $log['id']]
                );
                $sentNow++;
            } else {
                $lastError = $res['error'];
                Database::execute(
                    "UPDATE whatsapp_campaign_logs
                     SET status = 'FAILED', error_message = :err
                     WHERE id = :id",
                    ['err' => $lastError, 'id' => $log['id']]
                );
                $failedNow++;
            }
        }

        $counts = Database::fetchOne(
            "SELECT
                COALESCE(SUM(CASE WHEN status IN ('SENT','DELIVERED','READ') THEN 1 ELSE 0 END), 0) AS sent_cnt,
                COALESCE(SUM(CASE WHEN status = 'FAILED' THEN 1 ELSE 0 END), 0) AS fail_cnt,
                COALESCE(SUM(CASE WHEN status = 'QUEUED' THEN 1 ELSE 0 END), 0) AS queued_cnt
             FROM whatsapp_campaign_logs WHERE campaign_id = :cid",
            ['cid' => $campaignId]
        );

        $sentCnt   = (int)($counts['sent_cnt'] ?? 0);
        $failCnt   = (int)($counts['fail_cnt'] ?? 0);
        $queuedCnt = (int)($counts['queued_cnt'] ?? 0);
        $status    = $queuedCnt > 0 ? 'PROCESSING' : ($sentCnt > 0 ? 'COMPLETED' : 'FAILED');

        Database::execute(
            "UPDATE whatsapp_campaigns
             SET sent_count = :sent, failed_count = :fail, status = :st, updated_at = CURRENT_TIMESTAMP
             WHERE id = :id",
            ['sent' => $sentCnt, 'fail' => $failCnt, 'st' => $status, 'id' => $campaignId]
        );

        return [
            'sent'        => $sentNow,
            'failed'      => $failedNow,
            'queued_left' => $queuedCnt,
            'last_error'  => $lastError,
        ];
    }

    private function requireActiveConfig(string $restaurantId): ?array
    {
        $config = Database::fetchOne(
            "SELECT * FROM whatsapp_configs WHERE restaurant_id = :restro LIMIT 1",
            ['restro' => $restaurantId]
        );

        if (!$config || empty($config['phone_number_id']) || empty($config['access_token'])) {
            Response::error('Meta WhatsApp Cloud API is not configured yet. Please add Phone Number ID & Access Token.', 422);
            return null;
        }
        if (!(bool)$config['is_active']) {
            Response::error('WhatsApp Marketing is currently paused in settings.', 422);
            return null;
        }
        return $config;
    }

    private function normalizePhone(string $raw, string $countryCode = '91'): string
    {
        $digits = preg_replace('/\D+/', '', $raw);
        if ($digits === '' || strlen($digits) < 10) {
            return '';
        }
        $digits = ltrim($digits, '0');
        if (strlen($digits) === 10) {
            return $countryCode . $digits;
        }
        return $digits;
    }

    private function callMetaApi(string $method, string $url, string $token, ?array $payload = null): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'error' => 'PHP cURL extension is not enabled on server', 'body' => []];
        }

        $ch = curl_init($url);
        $headers = [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ];

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload ?? [], JSON_UNESCAPED_UNICODE));
        }

        $raw      = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'error' => $curlErr ?: 'cURL request failed', 'body' => []];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $decoded = [];
        }

        if ($httpCode >= 200 && $httpCode < 300) {
            return ['ok' => true, 'error' => null, 'body' => $decoded];
        }

        $metaMsg = $decoded['error']['message'] ?? ("HTTP {$httpCode}");
        return ['ok' => false, 'error' => (string)$metaMsg, 'body' => $decoded];
    }
}
