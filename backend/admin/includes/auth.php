<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';

if (empty($_SESSION['super_admin'])) {
    header('Location: index.php');
    exit;
}

$currentAdmin = $_SESSION['super_admin'];
