<?php
require_once 'includes/bootstrap.php';

$pdo      = get_db_connection();
$new_hash = password_hash('Admin@2026', PASSWORD_BCRYPT, ['cost' => 12]);

$stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE email = 'admin@ntiza.com'");
$stmt->execute([$new_hash]);

if ($stmt->rowCount()) {
    echo 'Admin password has been reset successfully. You can now login with Admin@2026.';
} else {
    echo 'Admin user not found. Make sure admin@ntiza.com exists in the users table.';
}