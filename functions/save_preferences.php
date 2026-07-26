<?php
require_once '../includes/bootstrap.php';

if (!is_logged_in()) {
    redirect(SITE_URL . '/auth/login.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(SITE_URL);
}

if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
    set_flash_message('error', 'Invalid request.');
    redirect($_POST['redirect_url'] ?? SITE_URL);
}

$pdo         = get_db_connection();
$user_id     = $_SESSION['user_id'];
$notify_inapp = isset($_POST['notify_inapp']) ? 1 : 0;
$notify_email = isset($_POST['notify_email']) ? 1 : 0;
$notify_sms   = isset($_POST['notify_sms'])   ? 1 : 0;
$language     = in_array($_POST['language'] ?? 'en', ['en','rw']) ? $_POST['language'] : 'en';
$redirect_url = sanitize_input($_POST['redirect_url'] ?? SITE_URL);

// Upsert preferences
$pdo->prepare("
    INSERT INTO user_preferences
        (user_id, notify_inapp, notify_email, notify_sms, language)
    VALUES (?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        notify_inapp  = VALUES(notify_inapp),
        notify_email  = VALUES(notify_email),
        notify_sms    = VALUES(notify_sms),
        language      = VALUES(language)
")->execute([$user_id, $notify_inapp, $notify_email, $notify_sms, $language]);

set_flash_message('success', 'Notification preferences saved.');
redirect($redirect_url);