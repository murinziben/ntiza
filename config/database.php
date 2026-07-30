<?php

// ── Environment detection ────────────────────────────────────
// Strip the port (e.g. "localhost:8080" -> "localhost") before comparing,
// so local Docker ports don't get mistaken for a live server.
$__host = $_SERVER['HTTP_HOST'] ?? '';
$__host_no_port = strtok($__host, ':');
define('IS_LIVE', $__host_no_port !== 'localhost'
    && $__host_no_port !== '127.0.0.1');

// ── Database credentials ─────────────────────────────────────
if (IS_LIVE) {
    // ── Live Server (Hostinger) ───────────────────────────────
    define('DB_HOST',    'localhost');
    define('DB_NAME',    'u112009286_ntiza1');
    define('DB_USER',    'u112009286_ntiza1');
    define('DB_PASS',    'Murinzi.tech1');
    define('DB_CHARSET', 'utf8mb4');
} else {
    // ── Local Development (XAMPP or Docker) ──────────────────
    // Falls back to XAMPP defaults if no env vars are set (e.g. via docker-compose)
    define('DB_HOST',    getenv('DB_HOST') ?: 'localhost');
    define('DB_NAME',    getenv('DB_NAME') ?: 'ntiza_db');
    define('DB_USER',    getenv('DB_USER') ?: 'root');
    define('DB_PASS',    getenv('DB_PASS') ?: '');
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