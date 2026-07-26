<?php

// Enforce secure session settings before session_start.
// This file must be included before any output is sent.

ini_set('session.use_strict_mode',      1);
ini_set('session.use_only_cookies',     1);
ini_set('session.use_trans_sid',        0);
ini_set('session.cookie_httponly',      1);
ini_set('session.cookie_samesite',      'Strict');

// Set session lifetime to 2 hours of inactivity
ini_set('session.gc_maxlifetime',       7200);
ini_set('session.cookie_lifetime',      0);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Regenerate session ID every 30 minutes to prevent fixation attacks
if (!isset($_SESSION['last_regenerated'])) {
    session_regenerate_id(true);
    $_SESSION['last_regenerated'] = time();
} elseif (time() - $_SESSION['last_regenerated'] > 1800) {
    session_regenerate_id(true);
    $_SESSION['last_regenerated'] = time();
}