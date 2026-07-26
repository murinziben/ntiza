<?php
require_once '../includes/bootstrap.php';

$lang     = sanitize_input($_POST['lang'] ?? 'en');
$redirect = sanitize_input($_POST['redirect'] ?? '/');

// Only allow known languages
if (!in_array($lang, ['en', 'rw'])) {
    $lang = 'en';
}

// Save to session
$_SESSION['lang'] = $lang;

// Redirect back to the page they were on
$allowed_prefix = SITE_URL;
if (strpos($redirect, $allowed_prefix) === 0 ||
    strpos($redirect, '/') === 0) {
    header('Location: ' . $redirect);
} else {
    header('Location: ' . SITE_URL);
}
exit;