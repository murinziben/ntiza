<?php

require_once 'includes/bootstrap.php';

try {
    $pdo = get_db_connection();
    echo 'Database connection successful. NTIZA is ready.';
} catch (Exception $e) {
    echo 'Connection failed: ' . $e->getMessage();
}