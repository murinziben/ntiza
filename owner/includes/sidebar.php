<?php
$current_page = basename($_SERVER['PHP_SELF']);
$unread_count = get_unread_notification_count($_SESSION['user_id']);
?>
<aside class="sidebar" id="sidebar">

    <a href="<?php echo SITE_URL; ?>" class="sidebar-brand">
        <div class="sidebar-brand-logo">N</div>
        <div>
            <span class="sidebar-brand-name">NTIZA</span>
            <span class="sidebar-brand-tagline">Equipment Owner</span>
        </div>
    </a>

    <div class="sidebar-user">
        <div class="sidebar-user-name">
            <?php echo htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <div class="sidebar-user-role">Equipment Owner</div>
    </div>

    <nav class="sidebar-nav">

        <div class="sidebar-nav-label">Main Menu</div>

        <a href="<?php echo SITE_URL; ?>/owner/dashboard.php"
            class="<?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>">
            <i class="fas fa-house"></i>
            Dashboard
        </a>

        <div class="sidebar-nav-label">Equipment</div>

        <a href="<?php echo SITE_URL; ?>/owner/equipment.php"
            class="<?php echo $current_page === 'equipment.php' ? 'active' : ''; ?>">
            <i class="fas fa-tractor"></i>
            My Equipment
        </a>

        <a href="<?php echo SITE_URL; ?>/owner/maintenance.php"
            class="<?php echo $current_page === 'maintenance.php' ? 'active' : ''; ?>">
            <i class="fas fa-wrench"></i>
            Maintenance
            <?php
            $pdo_m = get_db_connection();
            $overdue = $pdo_m->prepare("SELECT COUNT(DISTINCT e.id)
                FROM equipment e
                JOIN equipment_maintenance_logs m ON m.equipment_id = e.id
                WHERE e.owner_id = ?
                  AND m.next_due_date IS NOT NULL
                  AND m.next_due_date <= CURDATE()");
            $overdue->execute([$_SESSION['user_id']]);
            $overdue_count = (int)$overdue->fetchColumn();
            if ($overdue_count > 0): ?>
                <span class="badge-count"><?php echo $overdue_count; ?></span>
            <?php endif; ?>
        </a>

        <div class="sidebar-nav-label">Bookings</div>

        <a href="<?php echo SITE_URL; ?>/owner/bookings.php"
            class="<?php echo $current_page === 'bookings.php' ? 'active' : ''; ?>">
            <i class="fas fa-calendar-check"></i>
            Booking Requests
            <?php
            $pdo_s = get_db_connection();
            $stmt_s = $pdo_s->prepare("
                SELECT COUNT(*) FROM bookings b
                JOIN equipment e ON e.id = b.equipment_id
                WHERE e.owner_id = ? AND b.status = 'pending'
            ");
            $stmt_s->execute([$_SESSION['user_id']]);
            $pending_count = (int)$stmt_s->fetchColumn();
            if ($pending_count > 0): ?>
                <span class="badge-count"><?php echo $pending_count; ?></span>
            <?php endif; ?>
        </a>

        <a href="<?php echo SITE_URL; ?>/owner/disputes.php"
            class="<?php echo $current_page === 'disputes.php' ? 'active' : ''; ?>">
            <i class="fas fa-scale-balanced"></i>
            My Disputes
            <?php
            $open_d = $pdo->prepare("
                SELECT COUNT(*) FROM disputes d
                JOIN bookings b ON b.id = d.booking_id
                JOIN equipment e ON e.id = b.equipment_id
                WHERE e.owner_id = ? AND d.status = 'open'
            ");
            $open_d->execute([$_SESSION['user_id']]);
            $open_count = (int)$open_d->fetchColumn();
            if ($open_count > 0): ?>
                <span class="badge-count"><?php echo $open_count; ?></span>
            <?php endif; ?>
        </a>

        <div class="sidebar-nav-label">Earnings</div>

        <a href="<?php echo SITE_URL; ?>/owner/earnings.php"
            class="<?php echo $current_page === 'earnings.php' ? 'active' : ''; ?>">
            <i class="fas fa-money-bill-wave"></i>
            Earnings
        </a>

        <div class="sidebar-nav-label">Account</div>

        <a href="<?php echo SITE_URL; ?>/owner/notifications.php"
            class="<?php echo $current_page === 'notifications.php' ? 'active' : ''; ?>">
            <i class="fas fa-bell"></i>
            Notifications
            <?php if ($unread_count > 0): ?>
                <span class="badge-count"><?php echo $unread_count; ?></span>
            <?php endif; ?>
        </a>

        <a href="<?php echo SITE_URL; ?>/owner/profile.php"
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