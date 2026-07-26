<?php
require_once '../includes/bootstrap.php';

$pdo = get_db_connection();
$stmt = $pdo->query('SELECT COUNT(*) FROM users WHERE role = "farmer" AND status = "active"');
$total_farmers = (int)$stmt->fetchColumn();
$stmt = $pdo->query('SELECT COUNT(*) FROM equipment WHERE status != "inactive"');
$total_equipment = (int)$stmt->fetchColumn();
$stmt = $pdo->query('SELECT COUNT(*) FROM bookings WHERE status = "completed"');
$total_bookings = (int)$stmt->fetchColumn();
$stmt = $pdo->query('SELECT COUNT(*) FROM users WHERE role = "expert" AND status = "active"');
$total_experts = (int)$stmt->fetchColumn();

$page_title = 'About NTIZA';
include '../includes/header.php';
?>

<?php include '../includes/navbar.php'; ?>

<div class="page-banner" style="padding: 80px 0; text-align: center;">
    <div class="container">
        <h1 style="font-size:52px;margin-bottom:16px;">About NTIZA</h1>
        <p style="font-size:18px;">Transforming African agriculture through digital innovation</p>
    </div>
</div>

<div class="container">
    <div class="page-body">

        <div class="about-mission-grid">
            <div class="about-mission-text">
                <h2>Our Mission</h2>
                <p>NTIZA is revolutionizing agricultural mechanization in Africa by connecting farmers with equipment owners, agricultural experts, and training resources through a unified digital platform.</p>
                <p>We are committed to increasing agricultural productivity, creating rural employment, and modernizing farming practices across the continent.</p>
                <p>Our platform enables farmers to access mechanization services affordably while providing equipment owners and agricultural experts with a sustainable business model.</p>
            </div>
            <div>
                <img src="https://images.unsplash.com/photo-1768775517205-7f4bc1b3f771?w=800&q=80" alt="Modern farming" class="about-mission-img" loading="lazy">
            </div>
        </div>

        <div class="about-stats-grid">
            <div class="about-stat">
                <div class="about-stat-icon"><i class="fas fa-users"></i></div>
                <div class="val"><?php echo number_format(max(15000, $total_farmers)); ?>+</div>
                <div class="lbl">Registered Farmers</div>
            </div>
            <div class="about-stat">
                <div class="about-stat-icon"><i class="fas fa-tractor"></i></div>
                <div class="val"><?php echo number_format(max(500, $total_equipment)); ?>+</div>
                <div class="lbl">Equipment Providers</div>
            </div>
            <div class="about-stat">
                <div class="about-stat-icon"><i class="fas fa-chart-line"></i></div>
                <div class="val"><?php echo number_format(max(8500, $total_bookings)); ?>+</div>
                <div class="lbl">Bookings Completed</div>
            </div>
            <div class="about-stat">
                <div class="about-stat-icon"><i class="fas fa-award"></i></div>
                <div class="val"><?php echo number_format(max(200, $total_experts)); ?>+</div>
                <div class="lbl">Agricultural Experts</div>
            </div>
        </div>

        <div class="values-section">
            <h2>Our Values</h2>
            <div class="values-grid">
                <div class="value-item"><h3>Innovation</h3><p>We leverage technology to solve agricultural challenges and improve farming practices</p></div>
                <div class="value-item"><h3>Accessibility</h3><p>Making agricultural mechanization affordable and accessible to all farmers</p></div>
                <div class="value-item"><h3>Community</h3><p>Building a strong network of farmers, equipment owners, and agricultural experts</p></div>
                <div class="value-item"><h3>Sustainability</h3><p>Promoting sustainable farming practices and long-term agricultural development</p></div>
                <div class="value-item"><h3>Transparency</h3><p>Operating with honesty and clarity in all our transactions and relationships</p></div>
                <div class="value-item"><h3>Impact</h3><p>Creating measurable positive change in rural communities and agricultural productivity</p></div>
            </div>
        </div>

        <div class="about-tagline">
            <h2>Powered by NTIZA</h2>
            <p>NTIZA is dedicated to developing innovative solutions for agriculture and rural development. We combine local expertise with cutting-edge technology to create platforms that drive real impact in African communities.</p>
        </div>

    </div>
</div>

<?php include '../includes/public_footer.php'; ?>
<?php include '../includes/footer.php'; ?>