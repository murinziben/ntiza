<?php
$current_page = basename($_SERVER['PHP_SELF']);
$unread_count = get_unread_notification_count($_SESSION['user_id']);
?>
<aside class="sidebar" id="sidebar">

    <a href="<?php echo SITE_URL; ?>" class="sidebar-brand">
        <div class="sidebar-brand-logo">N</div>
        <div>
            <span class="sidebar-brand-name">NTIZA</span>
            <span class="sidebar-brand-tagline">Digital Agriculture Platform</span>
        </div>
    </a>

    <div class="sidebar-user">
        <div class="sidebar-user-name"><?php echo htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8'); ?></div>
        <div class="sidebar-user-role">Farmer</div>
    </div>

    <nav class="sidebar-nav">

        <div class="sidebar-nav-label">Main Menu</div>

        <a href="<?php echo SITE_URL; ?>/farmer/dashboard.php"
            class="<?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>">
            <i class="fas fa-house"></i>
            Dashboard
        </a>

        <div class="sidebar-nav-label">Bookings</div>

        <a href="<?php echo SITE_URL; ?>/farmer/book_equipment.php"
            class="<?php echo $current_page === 'book_equipment.php' ? 'active' : ''; ?>">
            <i class="fas fa-tractor"></i>
            Book Equipment
        </a>

        <a href="<?php echo SITE_URL; ?>/farmer/book_expert.php"
            class="<?php echo $current_page === 'book_expert.php' ? 'active' : ''; ?>">
            <i class="fas fa-user-tie"></i>
            Book Expert
        </a>

        <a href="<?php echo SITE_URL; ?>/farmer/my_bookings.php"
            class="<?php echo $current_page === 'my_bookings.php' ? 'active' : ''; ?>">
            <i class="fas fa-calendar-check"></i>
            My Bookings
        </a>
        <a href="<?php echo SITE_URL; ?>/farmer/disputes.php"
            class="<?php echo $current_page === 'disputes.php' ? 'active' : ''; ?>">
            <i class="fas fa-scale-balanced"></i>
            My Disputes
            <?php
            $open_d = $pdo->prepare("
                SELECT COUNT(*) FROM disputes d
                JOIN bookings b ON b.id = d.booking_id
                WHERE b.farmer_id = ? AND d.status = 'open'
            ");
            $open_d->execute([$_SESSION['user_id']]);
            $open_count = (int)$open_d->fetchColumn();
            if ($open_count > 0): ?>
                <span class="badge-count"><?php echo $open_count; ?></span>
            <?php endif; ?>
        </a>
        <div class="sidebar-nav-label">Resources</div>

        <a href="<?php echo SITE_URL; ?>/pages/training.php">
            <i class="fas fa-graduation-cap"></i>
            Training
        </a>

        <a href="<?php echo SITE_URL; ?>/pages/experts.php">
            <i class="fas fa-users"></i>
            Agri Experts
        </a>

        <div class="sidebar-nav-label">Account</div>

        <a href="<?php echo SITE_URL; ?>/farmer/notifications.php"
            class="<?php echo $current_page === 'notifications.php' ? 'active' : ''; ?>">
            <i class="fas fa-bell"></i>
            Notifications
            <?php if ($unread_count > 0): ?>
                <span class="badge-count"><?php echo $unread_count; ?></span>
            <?php endif; ?>
        </a>

        <a href="<?php echo SITE_URL; ?>/farmer/profile.php"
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