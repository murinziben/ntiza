<?php
require_once '../includes/bootstrap.php';

if (is_logged_in()) {
    redirect(get_dashboard_url($_SESSION['user_role']));
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $role      = sanitize_input($_POST['role']             ?? '');
        $full_name = sanitize_input($_POST['full_name']        ?? '');
        $email     = sanitize_email($_POST['email']            ?? '');
        $phone     = sanitize_input($_POST['phone']            ?? '');
        $password  = $_POST['password']                        ?? '';
        $confirm   = $_POST['confirm_password']                ?? '';
        $district  = sanitize_input($_POST['district']         ?? '');

        if ($role !== ROLE_FARMER) {
            $error = 'Invalid role selected for direct registration.';
        } elseif (empty($full_name) || empty($email) || empty($password) || empty($phone)) {
            $error = 'All required fields must be filled.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } elseif (email_exists($email)) {
            $error = 'This email address is already registered.';
        } else {
            $pdo = get_db_connection();

            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare('
                    INSERT INTO users
                        (full_name, email, phone, password_hash, role, status, email_verified)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ');
                $stmt->execute([
                    $full_name,
                    $email,
                    $phone,
                    hash_password($password),
                    ROLE_FARMER,
                    'active',
                    0
                ]);
                $user_id = $pdo->lastInsertId();

                $stmt = $pdo->prepare('
                    INSERT INTO farmer_profiles (user_id, district)
                    VALUES (?, ?)
                ');
                $stmt->execute([$user_id, $district]);

                create_notification(
                    $user_id,
                    'Welcome to NTIZA',
                    'Your account has been created successfully. Welcome to the NTIZA platform.',
                    'general'
                );

                $pdo->commit();

                // Send welcome email AFTER commit succeeds
                email_welcome($email, $full_name, ROLE_FARMER);

                set_flash_message('success', 'Account created successfully. You can now log in.');
                redirect(SITE_URL . '/auth/login.php');

            } catch (Exception $e) {
                $pdo->rollBack();
                error_log('Registration error: ' . $e->getMessage());
                $error = 'Registration failed. Please try again.';
            }
        }
    }
}

$page_title = 'Create Account';
include '../includes/header.php';
?>

<div class="auth-page">

    <?php include '../includes/navbar.php'; ?>

    <div class="auth-body">
        <div class="auth-card">

            <div class="auth-card-header">
                <div class="brand-logo">N</div>
                <h1>Create an Account</h1>
                <p>Join the NTIZA agricultural platform</p>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-circle-exclamation"></i>
                    <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <?php echo display_flash_message(); ?>

            <p class="text-sm text-muted mb-2">Select your role to get started</p>

            <div class="role-selector">
                <div class="role-option selected" data-role="farmer">
                    <i class="fas fa-tractor"></i>
                    <span>Farmer</span>
                </div>
                <div class="role-option" data-role="agent">
                    <i class="fas fa-handshake"></i>
                    <span>Booking Agent</span>
                </div>
                <div class="role-option" data-role="owner">
                    <i class="fas fa-gear"></i>
                    <span>Equipment Owner</span>
                </div>
                <div class="role-option" data-role="expert">
                    <i class="fas fa-user-tie"></i>
                    <span>Agri Expert</span>
                </div>
            </div>

            <!-- Direct registration: Farmers only -->
            <div id="directRegisterForm">
                <form method="POST" action="" novalidate>
                    <?php echo csrf_input_field(); ?>
                    <input type="hidden" name="role" id="roleInput" value="farmer">

                    <div class="form-group">
                        <label class="form-label" for="full_name">Full Name <span>*</span></label>
                        <input
                            type="text"
                            id="full_name"
                            name="full_name"
                            class="form-control"
                            placeholder="Your full name"
                            value="<?php echo htmlspecialchars($_POST['full_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                            required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="email">Email Address <span>*</span></label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            placeholder="you@example.com"
                            value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                            required
                            autocomplete="email">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="phone">Phone Number <span>*</span></label>
                        <input
                            type="tel"
                            id="phone"
                            name="phone"
                            class="form-control"
                            placeholder="+250 7XX XXX XXX"
                            value="<?php echo htmlspecialchars($_POST['phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                            required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="district">District</label>
                        <input
                            type="text"
                            id="district"
                            name="district"
                            class="form-control"
                            placeholder="e.g. Kigali, Huye, Musanze"
                            value="<?php echo htmlspecialchars($_POST['district'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="password">Password <span>*</span></label>
                        <div class="input-group">
                            <input
                                type="password"
                                id="password"
                                name="password"
                                class="form-control"
                                placeholder="At least 8 characters"
                                required
                                autocomplete="new-password">
                            <i class="fas fa-eye input-group-icon toggle-password"
                                data-target="password"></i>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="confirm_password">Confirm Password <span>*</span></label>
                        <div class="input-group">
                            <input
                                type="password"
                                id="confirm_password"
                                name="confirm_password"
                                class="form-control"
                                placeholder="Repeat your password"
                                required
                                autocomplete="new-password">
                            <i class="fas fa-eye input-group-icon toggle-password"
                                data-target="confirm_password"></i>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block btn-lg">
                        Create Account
                    </button>
                </form>
            </div>

            <!-- Application notice for other roles -->
            <div id="applicationForm" style="display:none;">
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i>
                    <span id="applicationNotice"></span>
                </div>
                <a href="<?php echo SITE_URL; ?>/auth/apply.php"
                    class="btn btn-primary btn-block btn-lg">
                    Submit an Application
                </a>
            </div>

            <div class="auth-card-footer">
                Already have an account?
                <a href="<?php echo SITE_URL; ?>/auth/login.php">Sign in here</a>
            </div>

        </div>
    </div>

</div>

<?php include '../includes/footer.php'; ?>