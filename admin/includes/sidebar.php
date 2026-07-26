<?php
$current_page = basename($_SERVER['PHP_SELF']);
$unread_count = get_unread_notification_count($_SESSION['user_id']);
?>
<aside class="sidebar" id="sidebar">

    <a href="<?php echo SITE_URL; ?>" class="sidebar-brand">
        <div class="sidebar-brand-logo">N</div>
        <div>
            <span class="sidebar-brand-name">NTIZA</span>
            <span class="sidebar-brand-tagline">Admin Panel</span>
        </div>
    </a>

    <div class="sidebar-user">
        <div class="sidebar-user-name"><?php echo htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8'); ?></div>
        <div class="sidebar-user-role">Administrator</div>
    </div>

    <nav class="sidebar-nav">

        <div class="sidebar-nav-label">Overview</div>

        <a href="<?php echo SITE_URL; ?>/admin/dashboard.php"
            class="<?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>">
            <i class="fas fa-house"></i>
            Dashboard
        </a>

        <div class="sidebar-nav-label">Applications</div>

        <a href="<?php echo SITE_URL; ?>/admin/applications.php"
            class="<?php echo $current_page === 'applications.php' ? 'active' : ''; ?>">
            <i class="fas fa-file-circle-check"></i>
            Applications
            <?php
            $pdo_sidebar = get_db_connection();
            $stmt_sidebar = $pdo_sidebar->query("SELECT COUNT(*) FROM applications WHERE status = 'pending'");
            $pending_apps = (int)$stmt_sidebar->fetchColumn();
            if ($pending_apps > 0): ?>
                <span class="badge-count"><?php echo $pending_apps; ?></span>
            <?php endif; ?>
        </a>

        <div class="sidebar-nav-label">User Management</div>

        <a href="<?php echo SITE_URL; ?>/admin/users.php"
            class="<?php echo $current_page === 'users.php' ? 'active' : ''; ?>">
            <i class="fas fa-users"></i>
            All Users
        </a>

        <div class="sidebar-nav-label">Operations</div>

        <a href="<?php echo SITE_URL; ?>/admin/bookings.php"
            class="<?php echo $current_page === 'bookings.php' ? 'active' : ''; ?>">
            <i class="fas fa-calendar-check"></i>
            Bookings
        </a>

        <a href="<?php echo SITE_URL; ?>/admin/disputes.php"
            class="<?php echo $current_page === 'disputes.php' ? 'active' : ''; ?>">
            <i class="fas fa-scale-balanced"></i>
            Disputes
            <?php
            $ds = $pdo->query("SELECT COUNT(*) FROM disputes WHERE status='open'");
            $open_disputes = (int)$ds->fetchColumn();
            if ($open_disputes > 0): ?>
            <span class="badge-count"><?php echo $open_disputes; ?></span>
            <?php endif; ?>
        </a>

        <a href="<?php echo SITE_URL; ?>/admin/equipment.php"
            class="<?php echo $current_page === 'equipment.php' ? 'active' : ''; ?>">
            <i class="fas fa-tractor"></i>
            Equipment
        </a>

        <a href="<?php echo SITE_URL; ?>/admin/commissions.php"
            class="<?php echo $current_page === 'commissions.php' ? 'active' : ''; ?>">
            <i class="fas fa-money-bill-transfer"></i>
            Commissions
        </a>

        <div class="sidebar-nav-label">Content</div>

        <a href="<?php echo SITE_URL; ?>/admin/training.php"
            class="<?php echo $current_page === 'training.php' ? 'active' : ''; ?>">
            <i class="fas fa-graduation-cap"></i>
            Training
        </a>
        
        <a href="<?php echo SITE_URL; ?>/admin/partners.php"
            class="<?php echo $current_page === 'partners.php' ? 'active' : ''; ?>">
            <i class="fas fa-handshake"></i>
            Partners
        </a>
        <a href="<?php echo SITE_URL; ?>/admin/success_stories.php"
            class="<?php echo $current_page === 'success_stories.php' ? 'active' : ''; ?>">
            <i class="fas fa-star"></i>
            Success Stories
        </a>

        <div class="sidebar-nav-label">Analytics</div>

        <a href="<?php echo SITE_URL; ?>/admin/reports.php"
            class="<?php echo $current_page === 'reports.php' ? 'active' : ''; ?>">
            <i class="fas fa-chart-line"></i>
            Reports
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