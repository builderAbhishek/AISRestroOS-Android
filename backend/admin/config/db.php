<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$DB_HOST = '127.0.0.1';
$DB_PORT = '3306';
$DB_NAME = 'u328317103_restro';
$DB_USER = 'u328317103_restro';
$DB_PASS = 'Abhishek_9554';

define('SUPER_ADMIN_EMAIL', 'admin@aisrestro.local');
define('SUPER_ADMIN_PASS', 'Admin@12345');

try {
    $pdo = new PDO(
        "mysql:host={$DB_HOST};port={$DB_PORT};dbname={$DB_NAME};charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    die("<div style='font-family:sans-serif;padding:24px;color:#b91c1c;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;max-width:600px;margin:40px auto;'>
        <h3 style='margin:0 0 8px;'>Database Connection Failed</h3>
        <p style='margin:0;'>" . htmlspecialchars($e->getMessage()) . "</p>
    </div>");
}
