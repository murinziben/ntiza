<?php
$current_page = basename($_SERVER['PHP_SELF']);
$unread_count = get_unread_notification_count($_SESSION['user_id']);

$pdo_s  = get_db_connection();
$stmt_s = $pdo_s->prepare("
    SELECT ap.agent_code, ap.total_earnings
    FROM agent_profiles ap WHERE ap.user_id = ?
");
$stmt_s->execute([$_SESSION['user_id']]);
$agent_profile = $stmt_s->fetch();
?>
<aside class="sidebar" id="sidebar">

    <a href="<?php echo SITE_URL; ?>" class="sidebar-brand">
        <div class="sidebar-brand-logo">N</div>
        <div>
            <span class="sidebar-brand-name">NTIZA</span>
            <span class="sidebar-brand-tagline">Booking Agent</span>
        </div>
    </a>

    <div class="sidebar-user">
        <div class="sidebar-user-name">
            <?php echo htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <div class="sidebar-user-role" style="color:#86efac;">
            Agent Code:
            <strong style="color:#fff;">
                <?php echo htmlspecialchars($agent_profile['agent_code'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?>
            </strong>
        </div>
    </div>

    <nav class="sidebar-nav">

        <div class="sidebar-nav-label">Main Menu</div>

        <a href="<?php echo SITE_URL; ?>/agent/dashboard.php"
            class="<?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>">
            <i class="fas fa-house"></i>
            Dashboard
        </a>

        <div class="sidebar-nav-label">Farmers</div>

        <a href="<?php echo SITE_URL; ?>/agent/farmers.php"
            class="<?php echo $current_page === 'farmers.php' ? 'active' : ''; ?>">
            <i class="fas fa-tractor"></i>
            My Farmers
        </a>

        <div class="sidebar-nav-label">Bookings</div>

        <a href="<?php echo SITE_URL; ?>/agent/bookings.php"
            class="<?php echo $current_page === 'bookings.php' ? 'active' : ''; ?>">
            <i class="fas fa-calendar-check"></i>
            Submit Booking
        </a>

        <a href="<?php echo SITE_URL; ?>/agent/my_bookings.php"
            class="<?php echo $current_page === 'my_bookings.php' ? 'active' : ''; ?>">
            <i class="fas fa-list-check"></i>
            Booking History
        </a>

        <div class="sidebar-nav-label">Earnings</div>

        <a href="<?php echo SITE_URL; ?>/agent/commissions.php"
            class="<?php echo $current_page === 'commissions.php' ? 'active' : ''; ?>">
            <i class="fas fa-money-bill-transfer"></i>
            My Commissions
        </a>

        <div class="sidebar-nav-label">Account</div>

        <a href="<?php echo SITE_URL; ?>/agent/notifications.php"
            class="<?php echo $current_page === 'notifications.php' ? 'active' : ''; ?>">
            <i class="fas fa-bell"></i>
            Notifications
            <?php if ($unread_count > 0): ?>
                <span class="badge-count"><?php echo $unread_count; ?></span>
            <?php endif; ?>
        </a>

        <a href="<?php echo SITE_URL; ?>/agent/profile.php"
            class="<?php echo $current_page === 'profile.php' ? 'active' : ''; ?>">
            <i class="fas fa-user"></i>
            My Profile
        </a>

    </nav>

    <div class="sidebar-footer">
        <a href="<?php echo SITE_URL; ?>/auth/logout.php">
            <i class="fas fa-right-from-bracket"></i>
            Logout
        </a>
    </div>

</aside>
<div class="sidebar-overlay" id="sidebarOverlay"></div>