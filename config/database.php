<?php

// ── Environment detection ────────────────────────────────────
define('IS_LIVE', $_SERVER['HTTP_HOST'] !== 'localhost'
    && $_SERVER['HTTP_HOST'] !== '127.0.0.1');

// ── Database credentials ─────────────────────────────────────
if (IS_LIVE) {
    // ── Hostinger Live Server ────────────────────────────────
    define('DB_HOST',    'localhost');
    define('DB_NAME',    'u112009286_Ntiza_bd');
    define('DB_USER',    'u112009286_techadopter');
    define('DB_PASS',    'Techadopter@32');
    define('DB_CHARSET', 'utf8mb4');
} else {
    // ── Local Development (XAMPP) ────────────────────────────
    define('DB_HOST',    'localhost');
    define('DB_NAME',    'ntiza_db');
    define('DB_USER',    'root');
    define('DB_PASS',    '');
    define('DB_CHARSET', 'utf8mb4');
}

function get_db_connection() {
    static $pdo = null;

    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST
             . ';dbname=' . DB_NAME
             . ';charset=' . DB_CHARSET;

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log('Database connection failed: ' . $e->getMessage());
            http_response_code(500);
            die('A database error occurred. Please try again later.');
        }
    }

    return $pdo;
}