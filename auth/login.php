<?php
require_once '../includes/bootstrap.php';

// Redirect already logged-in users to their dashboard
if (is_logged_in()) {
    redirect(get_dashboard_url($_SESSION['user_role']));
}

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $email    = sanitize_email($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($email) || empty($password)) {
            $error = 'Email and password are required.';
        } else {
            $pdo  = get_db_connection();
            $stmt = $pdo->prepare('
                SELECT id, full_name, email, password_hash, role, status, email_verified
                FROM users
                WHERE email = ?
                LIMIT 1
            ');
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if (!$user || !verify_password($password, $user['password_hash'])) {
                $error = 'Invalid email or password.';
            } elseif ($user['status'] === 'suspended') {
                $error = 'Your account has been suspended. Contact support.';
            } elseif ($user['status'] === 'inactive') {
                $error = 'Your account is inactive. Contact the administrator.';
            } else {
                // Regenerate session ID on login to prevent session fixation
                session_regenerate_id(true);

                $_SESSION['user_id']    = $user['id'];
                $_SESSION['user_name']  = $user['full_name'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_role']  = $user['role'];

                redirect(get_dashboard_url($user['role']));
            }
        }
    }
}

$page_title = 'Login';
include '../includes/header.php';
?>

<div class="auth-page">

    <?php include '../includes/navbar.php'; ?>

    <div class="auth-body">
        <div class="auth-card">

            <div class="auth-card-header">
                <div class="brand-logo">N</div>
                <h1>Welcome Back</h1>
                <p>Sign in to your NTIZA account</p>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-circle-exclamation"></i>
                    <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <?php echo display_flash_message(); ?>

            <form method="POST" action="" novalidate>
                <?php echo csrf_input_field(); ?>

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
                        autocomplete="email"
                    >
                </div>

                <div class="form-group">
                    <div class="d-flex justify-between align-center mb-1">
                        <label class="form-label" for="password" style="margin-bottom:0">Password <span>*</span></label>
                        <a href="<?php echo SITE_URL; ?>/auth/forgot_password.php" class="text-sm text-primary">Forgot password?</a>
                    </div>
                    <div class="input-group">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control"
                            placeholder="Enter your password"
                            required
                            autocomplete="current-password"
                        >
                        <i class="fas fa-eye input-group-icon toggle-password" data-target="password"></i>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-block btn-lg">
                    Sign In
                </button>
            </form>

            <div class="auth-card-footer">
                Do not have an account?
                <a href="<?php echo SITE_URL; ?>/auth/register.php">Create one here</a>
            </div>

        </div>
    </div>

</div>

<?php include '../includes/footer.php'; ?>