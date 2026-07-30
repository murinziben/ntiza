<?php
require_once 'includes/bootstrap.php';

$pdo = get_db_connection();

// The password all test accounts will use
$password     = 'Test@1234';
$hash         = password_hash($password, PASSWORD_BCRYPT);
$inserted     = [];
$errors       = [];

$accounts = [
    [
        'full_name' => 'Test Owner',
        'email'     => 'owner@test.com',
        'phone'     => '+250700000001',
        'role'      => 'owner',
        'profile'   => 'owner_profiles',
        'extra'     => ['district' => 'Kigali'],
    ],
    [
        'full_name' => 'Test Agent',
        'email'     => 'agent@test.com',
        'phone'     => '+250700000002',
        'role'      => 'agent',
        'profile'   => 'agent_profiles',
        'extra'     => ['agent_code' => 'AGT-RW-00001', 'district' => 'Kigali'],
    ],
    [
        'full_name' => 'Test Expert',
        'email'     => 'expert@test.com',
        'phone'     => '+250700000003',
        'role'      => 'expert',
        'profile'   => 'expert_profiles',
        'extra'     => ['specialization' => 'Crop Production', 'district' => 'Kigali', 'is_available' => 1, 'hourly_rate' => 15000],
    ],
    [
        'full_name' => 'Test Farmer',
        'email'     => 'farmer@test.com',
        'phone'     => '+250700000004',
        'role'      => 'farmer',
        'profile'   => 'farmer_profiles',
        'extra'     => ['district' => 'Kigali'],
    ],
];

foreach ($accounts as $acc) {
    try {
        // Delete existing if present
        $pdo->prepare("DELETE FROM users WHERE email = ?")->execute([$acc['email']]);

        // Insert user
        $stmt = $pdo->prepare("
            INSERT INTO users (full_name, email, phone, password_hash, role, status, email_verified)
            VALUES (?, ?, ?, ?, ?, 'active', 1)
        ");
        $stmt->execute([$acc['full_name'], $acc['email'], $acc['phone'], $hash, $acc['role']]);
        $user_id = $pdo->lastInsertId();

        // Build profile insert
        $cols   = 'user_id, ' . implode(', ', array_keys($acc['extra']));
        $pholds = '?, ' . implode(', ', array_fill(0, count($acc['extra']), '?'));
        $vals   = array_merge([$user_id], array_values($acc['extra']));

        $pdo->prepare("INSERT INTO {$acc['profile']} ($cols) VALUES ($pholds)")
            ->execute($vals);

        $inserted[] = $acc['role'];
    } catch (Exception $e) {
        $errors[] = $acc['role'] . ': ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Test Users Created</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 600px; margin: 60px auto; padding: 0 20px; }
        .success { background: #dcfce7; border: 1px solid #16a34a; border-radius: 8px; padding: 20px; margin-bottom: 16px; }
        .error   { background: #fee2e2; border: 1px solid #dc2626; border-radius: 8px; padding: 20px; margin-bottom: 16px; }
        table    { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td   { padding: 10px 14px; border: 1px solid #e5e7eb; text-align: left; }
        th       { background: #f9fafb; font-weight: 600; }
        .pwd     { font-weight: 700; color: #16a34a; font-size: 18px; }
        .warn    { background: #fef3c7; border: 1px solid #d97706; border-radius: 8px;
                   padding: 14px 18px; margin-top: 20px; font-size: 14px; color: #92400e; }
    </style>
</head>
<body>

    <?php if (!empty($inserted)): ?>
        <div class="success">
            <strong>✓ Test accounts created successfully</strong><br>
            Inserted: <?php echo implode(', ', $inserted); ?>
        </div>
    <?php endif; ?>

    <?php foreach ($errors as $err): ?>
        <div class="error"><strong>✗ Error:</strong> <?php echo htmlspecialchars($err); ?></div>
    <?php endforeach; ?>

    <h2>Test Login Credentials</h2>
    <p class="pwd">Password for all accounts: Test@1234</p>

    <table>
        <thead>
            <tr>
                <th>Role</th>
                <th>Email</th>
                <th>Password</th>
                <th>Dashboard</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Admin</td>
                <td>admin@ntiza.com</td>
                <td>Admin@2026</td>
                <td><a href="<?php echo SITE_URL; ?>/admin/dashboard.php">Admin Dashboard</a></td>
            </tr>
            <tr>
                <td>Owner</td>
                <td>owner@test.com</td>
                <td>Test@1234</td>
                <td><a href="<?php echo SITE_URL; ?>/owner/dashboard.php">Owner Dashboard</a></td>
            </tr>
            <tr>
                <td>Agent</td>
                <td>agent@test.com</td>
                <td>Test@1234</td>
                <td><a href="<?php echo SITE_URL; ?>/agent/dashboard.php">Agent Dashboard</a></td>
            </tr>
            <tr>
                <td>Expert</td>
                <td>expert@test.com</td>
                <td>Test@1234</td>
                <td><a href="<?php echo SITE_URL; ?>/expert/dashboard.php">Expert Dashboard</a></td>
            </tr>
            <tr>
                <td>Farmer</td>
                <td>farmer@test.com</td>
                <td>Test@1234</td>
                <td><a href="<?php echo SITE_URL; ?>/farmer/dashboard.php">Farmer Dashboard</a></td>
            </tr>
        </tbody>
    </table>

    <div class="warn">
        <strong>⚠ Delete this file immediately after use.</strong><br>
        Go to <code>C:\xampp\htdocs\ntiza-platform\</code> and delete
        <code>create_test_users.php</code>
    </div>

</body>
</html>