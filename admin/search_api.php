<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_ADMIN);

header('Content-Type: application/json');

$q   = trim($_GET['q'] ?? '');
$out = [];

if (strlen($q) < 2) { echo json_encode([]); exit; }

$pdo  = get_db_connection();
$like = '%' . $q . '%';

// Search users
$stmt = $pdo->prepare("SELECT id, full_name, role FROM users
    WHERE (full_name LIKE ? OR email LIKE ?) LIMIT 4");
$stmt->execute([$like, $like]);
foreach ($stmt->fetchAll() as $r) {
    $out[] = [
        'label' => $r['full_name'],
        'type'  => ucfirst($r['role']),
        'icon'  => 'fa-user',
        'url'   => SITE_URL . '/admin/user_detail.php?id=' . $r['id'],
    ];
}

// Search bookings
$stmt = $pdo->prepare("SELECT id, booking_ref FROM bookings
    WHERE booking_ref LIKE ? LIMIT 3");
$stmt->execute([$like]);
foreach ($stmt->fetchAll() as $r) {
    $out[] = [
        'label' => $r['booking_ref'],
        'type'  => 'Booking',
        'icon'  => 'fa-calendar-check',
        'url'   => SITE_URL . '/admin/booking_detail.php?id=' . $r['id'],
    ];
}

// Search equipment
$stmt = $pdo->prepare("SELECT id, name FROM equipment
    WHERE name LIKE ? LIMIT 3");
$stmt->execute([$like]);
foreach ($stmt->fetchAll() as $r) {
    $out[] = [
        'label' => $r['name'],
        'type'  => 'Equipment',
        'icon'  => 'fa-tractor',
        'url'   => SITE_URL . '/admin/equipment.php',
    ];
}

echo json_encode(array_slice($out, 0, 8));