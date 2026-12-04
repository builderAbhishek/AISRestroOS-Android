<?php
/**
 * Public Digital QR Menu Entrypoint at https://restro.alaginnosol.in/?r=RESTRO_ID
 * Internally delegates to /api/public/menu without exposing /api/ in the browser URL.
 */

declare(strict_types=1);

$query = $_SERVER['QUERY_STRING'] ?? '';
$_SERVER['REQUEST_URI'] = '/public/menu' . ($query !== '' ? '?' . $query : '');

require __DIR__ . '/api/index.php';
