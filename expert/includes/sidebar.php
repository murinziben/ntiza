<?php
$current_page = basename($_SERVER['PHP_SELF']);
$unread_count = get_unread_notification_count($_SESSION['user_id']);

$pdo_s = get_db_connection();
$stmt_s = $pdo_s->prepare("
    SELECT specialization, is_available, hourly_rate
    FROM expert_profiles WHERE user_id = ?
");
$stmt_s->execute([$_SESSION['user_id']]);
$expert_profile = $stmt_s->fetch();
?>
<aside class="sidebar" id="sidebar">

    <a href="<?php echo SITE_URL; ?>" class="sidebar-brand">
        <div class="sidebar-brand-logo">N</div>
        <div>
            <span class="sidebar-brand-name">NTIZA</span>
            <span class="sidebar-brand-tagline">Agricultural Expert</span>
        </div>
    </a>

    <div class="sidebar-user">
        <div class="sidebar-user-name">
            <?php echo htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <div class="sidebar-user-role">
            <?php if (isset($expert_profile['is_available'])): ?>
                <?php if ($expert_profile['is_available']): ?>
                    <span style="display:inline-flex;align-items:center;gap:4px;color:#86efac;">
                        <span style="width:6px;height:6px;background:#4ade80;
                            border-radius:50%;display:inline-block;"></span>
                        Available for Consultations
                    </span>
                <?php else: ?>
                    <span style="display:inline-flex;align-items:center;gap:4px;
                        color:rgba(255,255,255,0.5);">
                        <span style="width:6px;height:6px;background:#6b7280;
                            border-radius:50%;display:inline-block;"></span>
                        Currently Unavailable
                    </span>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <nav class="sidebar-nav">

        <div class="sidebar-nav-label">Main Menu</div>

        <a href="<?php echo SITE_URL; ?>/expert/dashboard.php"
            class="<?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>">
            <i class="fas fa-house"></i>
            Dashboard
        </a>

        <div class="sidebar-nav-label">Consultations</div>

        <a href="<?php echo SITE_URL; ?>/expert/consultations.php"
            class="<?php echo $current_page === 'consultations.php' ? 'active' : ''; ?>">
            <i class="fas fa-calendar-check"></i>
            My Consultations
            <?php
            $pdo_b = get_db_connection();
            $stmt_b = $pdo_b->prepare("
                SELECT COUNT(*) FROM bookings
                WHERE expert_id = ? AND status = 'pending'
            ");
            $stmt_b->execute([$_SESSION['user_id']]);
            $pending_count = (int)$stmt_b->fetchColumn();
            if ($pending_count > 0): ?>
                <span class="badge-count"><?php echo $pending_count; ?></span>
            <?php endif; ?>
        </a>

        <div class="sidebar-nav-label">Availability</div>

        <a href="<?php echo SITE_URL; ?>/expert/availability.php"
            class="<?php echo $current_page === 'availability.php' ? 'active' : ''; ?>">
            <i class="fas fa-toggle-on"></i>
            My Availability
        </a>

        <div class="sidebar-nav-label">Earnings</div>

        <a href="<?php echo SITE_URL; ?>/expert/earnings.php"
            class="<?php echo $current_page === 'earnings.php' ? 'active' : ''; ?>">
            <i class="fas fa-money-bill-wave"></i>
            Earnings
        </a>

        <div class="sidebar-nav-label">Account</div>

        <a href="<?php echo SITE_URL; ?>/expert/notifications.php"
            class="<?php echo $current_page === 'notifications.php' ? 'active' : ''; ?>">
            <i class="fas fa-bell"></i>
            Notifications
            <?php if ($unread_count > 0): ?>
                <span class="badge-count"><?php echo $unread_count; ?></span>
            <?php endif; ?>
        </a>

        <a href="<?php echo SITE_URL; ?>/expert/profile.php"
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