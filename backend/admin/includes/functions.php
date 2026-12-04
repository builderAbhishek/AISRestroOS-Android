<?php
function h($val): string {
    return htmlspecialchars((string)($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function uuid_v4(): string {
    $data = random_bytes(16);
    $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
    $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

function short_id(string $prefix): string {
    return strtoupper($prefix . '-' . substr(bin2hex(random_bytes(4)), 0, 8));
}

function slugify(string $text): string {
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $text), '-'));
    return ($slug ?: 'restaurant') . '-' . substr(bin2hex(random_bytes(3)), 0, 5);
}

function flash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function pull_flash(): ?array {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . h($_SESSION['csrf_token']) . '">';
}

function verify_csrf(string $redirectTo = 'dashboard.php'): void {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        flash('error', 'Invalid CSRF token. Kripya dobara try karein.');
        header("Location: {$redirectTo}");
        exit;
    }
}

function log_audit(PDO $pdo, ?string $restaurantId, ?int $userId, string $action, string $details): void {
    try {
        if (!$restaurantId) return;
        $chk = $pdo->prepare("SELECT id FROM restaurants WHERE id = ? LIMIT 1");
        $chk->execute([$restaurantId]);
        if (!$chk->fetch()) return;

        $stmt = $pdo->prepare("INSERT INTO audit_logs (restaurant_id, user_id, action, details, ip_address, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
        $stmt->execute([
            $restaurantId,
            $userId,
            $action,
            $details,
            $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
        ]);
    } catch (Throwable $e) {
        // Ignore audit failure
    }
}
