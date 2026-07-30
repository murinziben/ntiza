<?php
require_once 'includes/bootstrap.php';

$pdo = get_db_connection();

// ── All sample users share this password ─────────────────────
$password = 'Sample@2026';
$hash     = password_hash($password, PASSWORD_BCRYPT);

$inserted = [];
$errors   = [];

// ── 1. FARMERS ───────────────────────────────────────────────
$farmers = [
    ['Uwimana Claudine',  'claudine@farmers.rw',  '+250788100001', 'Huye'],
    ['Hakizimana Felix',  'felix@farmers.rw',     '+250788100002', 'Musanze'],
    ['Niyonsenga Marie',  'marie@farmers.rw',     '+250788100003', 'Rwamagana'],
    ['Bizimana Jean',     'jean@farmers.rw',      '+250788100004', 'Kayonza'],
    ['Mukamana Aline',    'aline@farmers.rw',     '+250788100005', 'Nyagatare'],
    ['Habimana Christophe','chris@farmers.rw',    '+250788100006', 'Bugesera'],
    ['Uwase Esperance',   'esperance@farmers.rw', '+250788100007', 'Gicumbi'],
    ['Nzeyimana Eric',    'eric@farmers.rw',      '+250788100008', 'Kirehe'],
    ['Mutuyimana Grace',  'grace@farmers.rw',     '+250788100009', 'Karongi'],
    ['Iradukunda Claude', 'claude@farmers.rw',    '+250788100010', 'Rubavu'],
    ['Nsengimana Alice',  'alice@farmers.rw',     '+250788100011', 'Nyanza'],
    ['Kabagema Pierre',   'pierre@farmers.rw',    '+250788100012', 'Rusizi'],
    ['Mukasine Olive',    'olive@farmers.rw',     '+250788100013', 'Gakenke'],
    ['Nizeyimana Robert', 'robert@farmers.rw',    '+250788100014', 'Ngoma'],
    ['Umutesi Vestine',   'vestine@farmers.rw',   '+250788100015', 'Muhanga'],
    ['Habiyaremye David', 'david@farmers.rw',     '+250788100016', 'Rulindo'],
    ['Nkurunziza Sylvie', 'sylvie@farmers.rw',    '+250788100017', 'Ruhango'],
    ['Gasana Emmanuel',   'emmanuel@farmers.rw',  '+250788100018', 'Kicukiro'],
    ['Nyirahabimana Rose','rose@farmers.rw',      '+250788100019', 'Gasabo'],
    ['Tuyishimire Ivan',  'ivan@farmers.rw',      '+250788100020', 'Nyarugenge'],
];

foreach ($farmers as $f) {
    try {
        $pdo->prepare("DELETE FROM users WHERE email = ?")->execute([$f[1]]);
        $pdo->prepare("
            INSERT INTO users (full_name, email, phone, password_hash, role, status, email_verified)
            VALUES (?, ?, ?, ?, 'farmer', 'active', 1)
        ")->execute([$f[0], $f[1], $f[2], $hash]);
        $uid = $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO farmer_profiles (user_id, district) VALUES (?, ?)")
            ->execute([$uid, $f[3]]);
        $inserted[] = 'farmer:' . $f[0];
    } catch (Exception $e) {
        $errors[] = 'farmer ' . $f[0] . ': ' . $e->getMessage();
    }
}

// ── 2. EQUIPMENT OWNERS ──────────────────────────────────────
$owners = [
    ['Agasaro Mireille',  'mireille@owners.rw', '+250788200001', 'Kigali',   'Agasaro Farm Equipment'],
    ['Rutagengwa Andre',  'andre@owners.rw',    '+250788200002', 'Huye',     'Southern Agri Machines'],
    ['Ntawukuriryayo Sam','sam@owners.rw',       '+250788200003', 'Musanze',  'Northern Equipment Co'],
];

$owner_ids = [];
foreach ($owners as $o) {
    try {
        $pdo->prepare("DELETE FROM users WHERE email = ?")->execute([$o[1]]);
        $pdo->prepare("
            INSERT INTO users (full_name, email, phone, password_hash, role, status, email_verified)
            VALUES (?, ?, ?, ?, 'owner', 'active', 1)
        ")->execute([$o[0], $o[1], $o[2], $hash]);
        $uid = $pdo->lastInsertId();
        $pdo->prepare("
            INSERT INTO owner_profiles (user_id, district, business_name)
            VALUES (?, ?, ?)
        ")->execute([$uid, $o[3], $o[4]]);
        $owner_ids[] = $uid;
        $inserted[] = 'owner:' . $o[0];
    } catch (Exception $e) {
        $errors[] = 'owner ' . $o[0] . ': ' . $e->getMessage();
    }
}

// ── 3. BOOKING AGENTS ────────────────────────────────────────
$agents = [
    ['Kayitesi Sandrine', 'sandrine@agents.rw', '+250788300001', 'Kigali',  'AGT-RW-00010'],
    ['Nkurunziza Patrick','patrick@agents.rw',  '+250788300002', 'Huye',    'AGT-RW-00011'],
    ['Uwimana Josiane',   'josiane@agents.rw',  '+250788300003', 'Musanze', 'AGT-RW-00012'],
    ['Habimana Olivier',  'olivier@agents.rw',  '+250788300004', 'Nyagatare','AGT-RW-00013'],
];

$agent_ids = [];
foreach ($agents as $a) {
    try {
        $pdo->prepare("DELETE FROM users WHERE email = ?")->execute([$a[1]]);
        $pdo->prepare("
            INSERT INTO users (full_name, email, phone, password_hash, role, status, email_verified)
            VALUES (?, ?, ?, ?, 'agent', 'active', 1)
        ")->execute([$a[0], $a[1], $a[2], $hash]);
        $uid = $pdo->lastInsertId();
        $pdo->prepare("
            INSERT INTO agent_profiles (user_id, agent_code, district)
            VALUES (?, ?, ?)
        ")->execute([$uid, $a[4], $a[3]]);
        $agent_ids[] = $uid;
        $inserted[] = 'agent:' . $a[0];
    } catch (Exception $e) {
        $errors[] = 'agent ' . $a[0] . ': ' . $e->getMessage();
    }
}

// ── 4. EXPERTS ───────────────────────────────────────────────
$experts = [
    ['Dr. Uwera Solange',   'solange@experts.rw', '+250788400001', 'Kigali',  'Crop Production',       14, 25000],
    ['Prof. Nkusi Damien',  'damien@experts.rw',  '+250788400002', 'Huye',    'Soil Management',       10, 20000],
    ['Dr. Mukamana Jeanne', 'jeanne@experts.rw',  '+250788400003', 'Musanze', 'Pest & Disease Control', 8, 30000],
    ['Eng. Rutayisire Bob', 'bob@experts.rw',     '+250788400004', 'Rubavu',  'Irrigation & Water',   12, 22000],
];

$expert_ids = [];
foreach ($experts as $ex) {
    try {
        $pdo->prepare("DELETE FROM users WHERE email = ?")->execute([$ex[1]]);
        $pdo->prepare("
            INSERT INTO users (full_name, email, phone, password_hash, role, status, email_verified)
            VALUES (?, ?, ?, ?, 'expert', 'active', 1)
        ")->execute([$ex[0], $ex[1], $ex[2], $hash]);
        $uid = $pdo->lastInsertId();
        $pdo->prepare("
            INSERT INTO expert_profiles
                (user_id, specialization, district, is_available, hourly_rate, years_experience)
            VALUES (?, ?, ?, 1, ?, ?)
        ")->execute([$uid, $ex[4], $ex[3], $ex[6], $ex[5]]);
        $expert_ids[] = $uid;
        $inserted[] = 'expert:' . $ex[0];
    } catch (Exception $e) {
        $errors[] = 'expert ' . $ex[0] . ': ' . $e->getMessage();
    }
}

// ── 5. Get existing admin user ID ────────────────────────────
$stmt    = $pdo->query("SELECT id FROM users WHERE role='admin' LIMIT 1");
$admin_r = $stmt->fetch();
$admin_id = $admin_r ? $admin_r['id'] : null;

// ── 6. EQUIPMENT ─────────────────────────────────────────────
// Delete existing sample equipment first
$pdo->exec("DELETE FROM equipment WHERE name LIKE '%[Sample]%'");

$equipment_list = [
    [$admin_id,    'Power Tiller 6HP [Sample]',       'Power Tiller',     'Great for small plots',                   12000, null,  'hour',    'Kigali',    'Nyarugenge', 'available'],
    [$admin_id,    'Tractor 50HP 4WD [Sample]',        'Tractor',          'Suitable for large farms',                45000, null,  'hour',    'Huye',      'Mbazi',      'available'],
    [$admin_id,    'Combine Harvester [Sample]',       'Harvester',        'Maize and wheat harvesting',              null,  80000, 'hectare', 'Musanze',   'Cyuve',      'available'],
    [$admin_id,    'Maize Sheller Electric [Sample]',  'Maize Sheller',    '500kg/hour capacity',                     8000,  null,  'hour',    'Kigali',    'Kicukiro',   'available'],
    [$admin_id,    'Irrigation Pump 3 inch [Sample]',  'Irrigation Pump',  'Diesel powered, 30m head',                7000,  null,  'hour',    'Nyagatare', 'Rwempasha',  'available'],
    [$admin_id,    'Feed Chopper 1.5kW [Sample]',      'Feed Chopper',     'For livestock feed preparation',          9000,  null,  'hour',    'Kayonza',   'Gahini',     'available'],
    [$admin_id,    'Rice Transplanter [Sample]',       'Transplanter',     '4-row transplanter',                      null,  35000, 'hectare', 'Bugesera',  'Nyamata',    'available'],
    [$admin_id,    'Multi-Crop Thresher [Sample]',     'Thresher',         'Rice, sorghum and beans',                 10000, null,  'hour',    'Rwamagana', 'Kigabiro',   'available'],
    [$admin_id,    'Water Pump 2 inch [Sample]',       'Water Pump',       'For irrigation and drainage',             5000,  null,  'hour',    'Rubavu',    'Gisenyi',    'available'],
    [$admin_id,    'Boom Sprayer 400L [Sample]',       'Sprayer',          'Tractor-mounted boom sprayer',            null,  18000, 'hectare', 'Nyanza',    'Save',       'available'],
    [$admin_id,    'Planter 4-row [Sample]',           'Planter',          'For maize and beans planting',            null,  22000, 'hectare', 'Ruhango',   'Ruhango',    'available'],
    [$admin_id,    'Farm Trailer 3T [Sample]',         'Farm Trailer',     'Heavy duty farm transport',               15000, null,  'hour',    'Muhanga',   'Shyogwe',    'available'],
];

// Add external owner equipment if we created owners
if (!empty($owner_ids)) {
    $equipment_list[] = [$owner_ids[0], 'Owner Tractor 65HP [Sample]',  'Tractor',      'Well maintained tractor',     50000, null, 'hour', 'Kigali',  'Gasabo',   'available'];
    $equipment_list[] = [$owner_ids[0], 'Owner Power Tiller [Sample]',  'Power Tiller', 'Single axle power tiller',    11000, null, 'hour', 'Kigali',  'Gasabo',   'available'];
    if (isset($owner_ids[1])) {
        $equipment_list[] = [$owner_ids[1], 'Harvester Combine [Sample]', 'Harvester', 'Rice and wheat harvester', null, 75000, 'hectare', 'Huye', 'Ngoma', 'available'];
    }
}

$equip_ids = [];
foreach ($equipment_list as $eq) {
    try {
        $pdo->prepare("
            INSERT INTO equipment
                (owner_id, name, type, description, price_per_hour, price_per_hectare,
                 pricing_unit, district, sector, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute($eq);
        $equip_ids[] = $pdo->lastInsertId();
        $inserted[] = 'equipment:' . $eq[1];
    } catch (Exception $e) {
        $errors[] = 'equipment ' . $eq[1] . ': ' . $e->getMessage();
    }
}

// ── 7. BOOKINGS ──────────────────────────────────────────────
// Get farmer user IDs for bookings
$stmt = $pdo->query("SELECT id FROM users WHERE role='farmer' AND status='active' ORDER BY id DESC LIMIT 20");
$farmer_ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

if (!empty($farmer_ids) && !empty($equip_ids)) {
    $pdo->exec("DELETE FROM bookings WHERE booking_ref LIKE 'NTZ-SMPL-%'");

    $statuses   = ['pending','confirmed','completed','completed','completed','cancelled'];
    $districts  = ['Kigali','Huye','Musanze','Rwamagana','Nyagatare','Bugesera','Kayonza','Rubavu'];
    $durations  = [2, 3, 4, 5, 6, 8];

    for ($i = 1; $i <= 25; $i++) {
        try {
            $farmer_id  = $farmer_ids[array_rand($farmer_ids)];
            $equip_id   = $equip_ids[array_rand($equip_ids)];
            $agent_id   = !empty($agent_ids) && $i % 3 === 0
                          ? $agent_ids[array_rand($agent_ids)]
                          : null;
            $status     = $statuses[array_rand($statuses)];
            $district   = $districts[array_rand($districts)];
            $duration   = $durations[array_rand($durations)];
            $days_ago   = rand(1, 60);
            $svc_date   = date('Y-m-d', strtotime("-{$days_ago} days"));
            $total      = rand(2, 8) * 10000;
            $ref        = 'NTZ-SMPL-' . str_pad($i, 4, '0', STR_PAD_LEFT);

            $pdo->prepare("
                INSERT INTO bookings
                    (booking_ref, booking_type, farmer_id, agent_id, equipment_id,
                     service_date, duration, district, status, total_amount, created_at)
                VALUES (?, 'equipment', ?, ?, ?, ?, ?, ?, ?, ?, NOW() - INTERVAL ? DAY)
            ")->execute([
                $ref, $farmer_id, $agent_id, $equip_id,
                $svc_date, $duration, $district, $status, $total, $days_ago
            ]);
            $booking_id = $pdo->lastInsertId();

            // Add status log
            $pdo->prepare("
                INSERT INTO booking_status_log (booking_id, old_status, new_status, changed_by, note)
                VALUES (?, NULL, 'pending', NULL, 'Booking submitted')
            ")->execute([$booking_id]);

            // Add payment for completed bookings
            if ($status === 'completed') {
                $pdo->prepare("
                    INSERT INTO payments
                        (booking_id, payer_id, amount, status, flutterwave_ref, verified, paid_at)
                    VALUES (?, ?, ?, 'successful', ?, 1, NOW() - INTERVAL ? DAY)
                ")->execute([
                    $booking_id, $farmer_id, $total,
                    'FLW-SMPL-' . strtoupper(bin2hex(random_bytes(4))),
                    max(0, $days_ago - 1)
                ]);

                // Add commission if agent was involved
                if ($agent_id) {
                    $commission = round($total * 0.05);
                    $pdo->prepare("
                        INSERT INTO commissions
                            (booking_id, agent_id, amount, rate_percent, status)
                        VALUES (?, ?, ?, 5.00, 'pending')
                    ")->execute([$booking_id, $agent_id, $commission]);
                }
            }

            $inserted[] = 'booking:' . $ref;
        } catch (Exception $e) {
            $errors[] = 'booking #' . $i . ': ' . $e->getMessage();
        }
    }

    // ── Expert consultation bookings ──────────────────────────
    if (!empty($expert_ids)) {
        for ($i = 1; $i <= 10; $i++) {
            try {
                $farmer_id = $farmer_ids[array_rand($farmer_ids)];
                $expert_id = $expert_ids[array_rand($expert_ids)];
                $status    = $statuses[array_rand($statuses)];
                $district  = $districts[array_rand($districts)];
                $days_ago  = rand(1, 45);
                $svc_date  = date('Y-m-d', strtotime("-{$days_ago} days"));
                $total     = rand(2, 5) * 10000;
                $ref       = 'NTZ-SMPL-E' . str_pad($i, 3, '0', STR_PAD_LEFT);

                $pdo->prepare("
                    INSERT INTO bookings
                        (booking_ref, booking_type, farmer_id, expert_id,
                         service_date, duration, district, status, total_amount,
                         created_at)
                    VALUES (?, 'expert', ?, ?, ?, 2, ?, ?, ?, NOW() - INTERVAL ? DAY)
                ")->execute([
                    $ref, $farmer_id, $expert_id,
                    $svc_date, $district, $status, $total, $days_ago
                ]);

                $booking_id = $pdo->lastInsertId();

                if ($status === 'completed') {
                    $pdo->prepare("
                        INSERT INTO payments
                            (booking_id, payer_id, amount, status, flutterwave_ref, verified, paid_at)
                        VALUES (?, ?, ?, 'successful', ?, 1, NOW() - INTERVAL ? DAY)
                    ")->execute([
                        $booking_id, $farmer_id, $total,
                        'FLW-EXP-' . strtoupper(bin2hex(random_bytes(4))),
                        max(0, $days_ago - 1)
                    ]);
                }

                $inserted[] = 'consultation:' . $ref;
            } catch (Exception $e) {
                $errors[] = 'consultation #' . $i . ': ' . $e->getMessage();
            }
        }
    }
}

// ── 8. TRAINING MATERIALS ────────────────────────────────────
if ($admin_id) {
    $pdo->exec("DELETE FROM training_materials WHERE uploaded_by = $admin_id AND title LIKE '%[Sample]%'");

    $materials = [
        ['Modern Rice Farming Techniques [Sample]',         'video',    'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'Learn modern rice farming from land preparation to harvest.'],
        ['Power Tiller Operation and Maintenance [Sample]', 'video',    'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'Complete guide to safely operating and maintaining your power tiller.'],
        ['Soil Testing and Fertilizer Application [Sample]','document',  null,                                          'How to test your soil and apply the right fertilizers for better yields.'],
        ['Irrigation System Design [Sample]',               'document',  null,                                          'Step-by-step guide to designing an efficient farm irrigation system.'],
        ['Pest and Disease Management [Sample]',            'video',    'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'Identify and manage common crop pests and diseases in Rwanda.'],
        ['Post-Harvest Storage Best Practices [Sample]',    'document',  null,                                          'Reduce post-harvest losses with proper storage techniques.'],
        ['Maize Production Workshop [Sample]',              'workshop',  null,                                          'Comprehensive workshop on high-yield maize production for Rwandan conditions.'],
        ['Agribusiness and Market Access [Sample]',         'document',  null,                                          'How to access markets, set prices, and grow your farm business.'],
    ];

    foreach ($materials as $m) {
        try {
            $pdo->prepare("
                INSERT INTO training_materials
                    (title, type, external_url, description, uploaded_by, is_active)
                VALUES (?, ?, ?, ?, ?, 1)
            ")->execute([$m[0], $m[1], $m[2], $m[3], $admin_id]);
            $inserted[] = 'training:' . $m[0];
        } catch (Exception $e) {
            $errors[] = 'training ' . $m[0] . ': ' . $e->getMessage();
        }
    }
}

// ── 9. PENDING APPLICATIONS ──────────────────────────────────
$pdo->exec("DELETE FROM applications WHERE email LIKE '%@apply-sample.rw'");

$applications = [
    ['owner',  'Kabibi Florentine',  'florentine@apply-sample.rw', '+250788500001', 'Kigali',  'I own 3 tractors and 2 power tillers in Kigali. I have been renting equipment informally for 5 years.'],
    ['agent',  'Ntibiramira Jules',  'jules@apply-sample.rw',      '+250788500002', 'Nyanza',  'I am a community leader in Nyanza with strong connections to over 200 smallholder farmers.'],
    ['expert', 'Dr. Gahima Therese', 'therese@apply-sample.rw',    '+250788500003', 'Musanze', 'PhD in Agronomy from University of Rwanda. 10 years teaching and field experience.'],
    ['owner',  'Habiyaremye Serge',  'serge@apply-sample.rw',      '+250788500004', 'Rubavu',  'Equipment leasing business operating in Western Province since 2019.'],
    ['agent',  'Umubyeyi Claudette', 'claudette@apply-sample.rw',  '+250788500005', 'Huye',    'Former agricultural extension officer with deep knowledge of Southern Province farmers.'],
];

foreach ($applications as $app) {
    try {
        $pdo->prepare("
            INSERT INTO applications
                (applicant_type, full_name, email, phone, district, details, status)
            VALUES (?, ?, ?, ?, ?, ?, 'pending')
        ")->execute($app);
        $inserted[] = 'application:' . $app[1];
    } catch (Exception $e) {
        $errors[] = 'application ' . $app[1] . ': ' . $e->getMessage();
    }
}

// ── 10. NOTIFICATIONS for farmers ────────────────────────────
if (!empty($farmer_ids)) {
    $notif_samples = [
        ['Booking Confirmed',   'Your booking NTZ-SMPL-0001 has been confirmed by the equipment owner.',  'booking'],
        ['Service Completed',   'Your booking NTZ-SMPL-0002 has been marked as completed.',               'booking'],
        ['New Training Added',  'A new training on Modern Rice Farming has been added to the platform.',  'general'],
        ['Booking Request',     'Your booking request has been submitted and is awaiting confirmation.',   'booking'],
    ];

    foreach (array_slice($farmer_ids, 0, 5) as $fid) {
        foreach ($notif_samples as $n) {
            try {
                $pdo->prepare("
                    INSERT INTO notifications (user_id, title, message, type, is_read)
                    VALUES (?, ?, ?, ?, 0)
                ")->execute([$fid, $n[0], $n[1], $n[2]]);
            } catch (Exception $e) {
                // Silently skip notification errors
            }
        }
    }
    $inserted[] = 'notifications: sample notifications created';
}

// ── Summary ───────────────────────────────────────────────────
$total_inserted = count($inserted);
$total_errors   = count($errors);
?>
<!DOCTYPE html>
<html>
<head>
    <title>NTIZA Sample Data Seeder</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Inter, Arial, sans-serif; background: #f9fafb;
               padding: 40px 20px; color: #111827; }
        .wrap { max-width: 760px; margin: 0 auto; }
        h1  { font-size: 24px; font-weight: 700; margin-bottom: 6px; }
        p   { font-size: 14px; color: #6b7280; margin-bottom: 24px; }
        .card { background: #fff; border: 1px solid #e5e7eb;
                border-radius: 12px; padding: 20px; margin-bottom: 16px; }
        .success { border-left: 4px solid #16a34a; }
        .error-card { border-left: 4px solid #dc2626; }
        .success h3 { color: #15803d; margin-bottom: 12px; }
        .error-card h3 { color: #b91c1c; margin-bottom: 12px; }
        .badge { display: inline-block; background: #dcfce7; color: #15803d;
                 border-radius: 999px; padding: 2px 10px; font-size: 12px;
                 font-weight: 600; margin: 3px; }
        .err-line { font-size: 13px; color: #dc2626; margin: 4px 0;
                    padding: 6px 10px; background: #fff1f2; border-radius: 6px; }
        table  { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { padding: 10px 14px; text-align: left;
                 border-bottom: 1px solid #f3f4f6; font-size: 13px; }
        th     { background: #f9fafb; font-weight: 600; color: #374151; }
        .pwd   { font-size: 22px; font-weight: 700; color: #16a34a;
                 background: #f0fdf4; border: 1px solid #bbf7d0;
                 border-radius: 8px; padding: 12px 20px;
                 display: inline-block; margin: 12px 0; letter-spacing: 1px; }
        .warn  { background: #fef3c7; border: 1px solid #d97706;
                 border-radius: 10px; padding: 16px 20px; margin-top: 16px;
                 font-size: 14px; color: #92400e; }
        .stats { display: grid; grid-template-columns: repeat(3, 1fr);
                 gap: 12px; margin-bottom: 20px; }
        .stat  { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px;
                 padding: 16px; text-align: center; }
        .stat .val { font-size: 28px; font-weight: 700; color: #16a34a; }
        .stat .lbl { font-size: 12px; color: #6b7280; margin-top: 4px; }
    </style>
</head>
<body>
<div class="wrap">

    <h1>NTIZA Sample Data Seeder</h1>
    <p>Results of inserting sample data into your database.</p>

    <div class="stats">
        <div class="stat">
            <div class="val"><?php echo $total_inserted; ?></div>
            <div class="lbl">Records Inserted</div>
        </div>
        <div class="stat">
            <div class="val"><?php echo $total_errors; ?></div>
            <div class="lbl">Errors</div>
        </div>
        <div class="stat">
            <div class="val"><?php echo count($farmer_ids ?? []); ?></div>
            <div class="lbl">Farmers in DB</div>
        </div>
    </div>

    <div class="card success">
        <h3>✓ Password for all sample accounts</h3>
        <div class="pwd">Sample@2026</div>
        <p style="margin:8px 0 0;font-size:13px;color:#374151;">
            Use this password to log in as any of the sample users below.
        </p>
    </div>

    <div class="card">
        <h3 style="margin-bottom:14px;font-size:16px;font-weight:600;">
            Sample Login Accounts
        </h3>
        <table>
            <thead>
                <tr>
                    <th>Role</th>
                    <th>Email</th>
                    <th>Password</th>
                    <th>Link</th>
                </tr>
            </thead>
            <tbody>
                <tr><td>Admin</td><td>admin@ntiza.com</td><td>Admin@2026</td>
                    <td><a href="<?php echo SITE_URL; ?>/admin/dashboard.php">Dashboard</a></td></tr>
                <tr><td>Farmer</td><td>claudine@farmers.rw</td><td>Sample@2026</td>
                    <td><a href="<?php echo SITE_URL; ?>/farmer/dashboard.php">Dashboard</a></td></tr>
                <tr><td>Owner</td><td>mireille@owners.rw</td><td>Sample@2026</td>
                    <td><a href="<?php echo SITE_URL; ?>/owner/dashboard.php">Dashboard</a></td></tr>
                <tr><td>Agent</td><td>sandrine@agents.rw</td><td>Sample@2026</td>
                    <td><a href="<?php echo SITE_URL; ?>/agent/dashboard.php">Dashboard</a></td></tr>
                <tr><td>Expert</td><td>solange@experts.rw</td><td>Sample@2026</td>
                    <td><a href="<?php echo SITE_URL; ?>/expert/dashboard.php">Dashboard</a></td></tr>
            </tbody>
        </table>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="card error-card">
            <h3>✗ Errors (<?php echo $total_errors; ?>)</h3>
            <?php foreach ($errors as $err): ?>
                <div class="err-line"><?php echo htmlspecialchars($err); ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="card success">
        <h3>✓ What was created</h3>
        <div style="margin-top:10px;">
            <?php
            $groups = [];
            foreach ($inserted as $item) {
                $type = explode(':', $item)[0];
                $groups[$type] = ($groups[$type] ?? 0) + 1;
            }
            foreach ($groups as $type => $count): ?>
                <span class="badge"><?php echo ucfirst($type); ?>: <?php echo $count; ?></span>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="warn">
        <strong>⚠ Delete this file immediately after use.</strong><br>
        Go to <code>C:\xampp\htdocs\ntiza-platform\</code> and delete
        <code>seed_sample_data.php</code> — leaving it accessible is a security risk.
    </div>

</div>
</body>
</html>