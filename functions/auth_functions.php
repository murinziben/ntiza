<?php

// ------------------------------------------------------------
// Check if a user is logged in.
// Call this at the top of any protected page.
// ------------------------------------------------------------

function is_logged_in() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

// ------------------------------------------------------------
// Require Login
// Redirects to login page if user is not authenticated.
// Pass the current page URL to redirect back after login.
// ------------------------------------------------------------

function require_login($redirect_back = null) {
    if (!is_logged_in()) {
        $login_url = SITE_URL . '/auth/login.php';
        if ($redirect_back) {
            $login_url .= '?redirect=' . urlencode($redirect_back);
        }
        redirect($login_url);
    }
}

// ------------------------------------------------------------
// Require Specific Role
// Redirects to login if user does not have the required role.
// ------------------------------------------------------------

function require_role($required_role) {
    require_login();

    if ($_SESSION['user_role'] !== $required_role) {
        redirect(SITE_URL . '/auth/login.php');
    }
}

// ------------------------------------------------------------
// Get Current Logged-In User
// Returns full user record from the database.
// ------------------------------------------------------------

function get_logged_in_user() {
    if (!is_logged_in()) {
        return null;
    }

    $pdo  = get_db_connection();
    $stmt = $pdo->prepare('
        SELECT id, full_name, email, phone, role, status, profile_photo, created_at
        FROM users
        WHERE id = ? AND status = ?
    ');
    $stmt->execute([$_SESSION['user_id'], 'active']);
    return $stmt->fetch();
}

// ------------------------------------------------------------
// Get Role Dashboard URL
// Returns the correct dashboard path for a given role.
// ------------------------------------------------------------

function get_dashboard_url($role) {
    $map = [
        ROLE_ADMIN   => SITE_URL . '/admin/dashboard.php',
        ROLE_FARMER  => SITE_URL . '/farmer/dashboard.php',
        ROLE_OWNER   => SITE_URL . '/owner/dashboard.php',
        ROLE_AGENT   => SITE_URL . '/agent/dashboard.php',
        ROLE_EXPERT  => SITE_URL . '/expert/dashboard.php',
    ];

    return $map[$role] ?? SITE_URL . '/auth/login.php';
}

// ------------------------------------------------------------
// Destroy Session and Log Out
// ------------------------------------------------------------

function logout_user() {
    $_SESSION = [];
    session_destroy();
    redirect(SITE_URL . '/auth/login.php');
}

// ------------------------------------------------------------
// Hash Password
// Always use this when storing passwords.
// ------------------------------------------------------------

function hash_password($password) {
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

// ------------------------------------------------------------
// Verify Password
// Always use this when checking passwords at login.
// ------------------------------------------------------------

function verify_password($password, $hash) {
    return password_verify($password, $hash);
}

// ------------------------------------------------------------
// Generate Secure Token
// Used for email verification and password reset links.
// ------------------------------------------------------------

function generate_secure_token() {
    return bin2hex(random_bytes(32));
}

// ------------------------------------------------------------
// Check If Email Already Exists
// Used during registration to prevent duplicates.
// ------------------------------------------------------------

function email_exists($email) {
    $pdo  = get_db_connection();
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([sanitize_email($email)]);
    return $stmt->fetch() !== false;
}