<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

unset($_SESSION['super_admin']);
flash('success', 'Aap safely logout ho gaye hain.');
header('Location: index.php');
exit;
