<?php

// ------------------------------------------------------------
// Platform Identity
// ------------------------------------------------------------
define('PLATFORM_NAME',     'NTIZA');
define('PLATFORM_TAGLINE',  'Powered by NTIZA');
define('PLATFORM_EMAIL',    'techadopterltd@gmail.com');
define('PLATFORM_PHONE',    '+250 788 123 456');
define('PLATFORM_ADDRESS',  'Kigali, Rwanda');

// ------------------------------------------------------------
// URLs — auto switches between local and live
// ------------------------------------------------------------
if (isset($_SERVER['HTTP_HOST']) &&
    $_SERVER['HTTP_HOST'] !== 'localhost' &&
    $_SERVER['HTTP_HOST'] !== '127.0.0.1') {
    define('SITE_URL', 'https://techadopter.net');
} else {
    define('SITE_URL', 'http://localhost/ntiza');
}
define('ASSETS_URL',  SITE_URL . '/assets');
define('UPLOADS_URL', SITE_URL . '/uploads');

// ------------------------------------------------------------
// File System Paths
// ------------------------------------------------------------
define('ROOT_PATH',         dirname(__DIR__));
define('UPLOADS_PATH',      ROOT_PATH . '/uploads');
define('VENDOR_PATH',       ROOT_PATH . '/vendor');

// ------------------------------------------------------------
// User Roles
// ------------------------------------------------------------
define('ROLE_ADMIN',        'admin');
define('ROLE_FARMER',       'farmer');
define('ROLE_OWNER',        'owner');
define('ROLE_AGENT',        'agent');
define('ROLE_EXPERT',       'expert');

// ------------------------------------------------------------
// Booking Statuses
// ------------------------------------------------------------
define('BOOKING_PENDING',       'pending');
define('BOOKING_CONFIRMED',     'confirmed');
define('BOOKING_IN_PROGRESS',   'in_progress');
define('BOOKING_COMPLETED',     'completed');
define('BOOKING_CANCELLED',     'cancelled');
define('BOOKING_PAID',          'paid');

// ------------------------------------------------------------
// Payment Settings
// ------------------------------------------------------------
define('CURRENCY',              'RWF');
define('COMMISSION_RATE',       5.00);

// ------------------------------------------------------------
// Flutterwave Keys
// Replace with your real keys when ready.
// ------------------------------------------------------------
define('FLW_PUBLIC_KEY',     'FLWPUBK_TEST-XXXXXXXXXXXXXXXXXXXX-X');
define('FLW_SECRET_KEY',     'FLWSECK_TEST-XXXXXXXXXXXXXXXXXXXX-X');
define('FLW_ENCRYPTION_KEY', 'FLWSECK_TEST_XXXXXXXXXXXXXXXXX');
define('FLW_WEBHOOK_HASH',   'your_webhook_secret_hash_here');

// ------------------------------------------------------------
// Email Settings (PHPMailer / SMTP)
// ------------------------------------------------------------
define('MAIL_HOST',         'smtp.gmail.com');
define('MAIL_PORT',         587);
define('MAIL_USERNAME',     'techadopterltd@gmail.com');
define('MAIL_PASSWORD',     'djvm dmht xxnb vyrk');
define('MAIL_FROM_EMAIL',   'techadopterltd@gmail.com');
define('MAIL_FROM_NAME',    PLATFORM_NAME);

// ------------------------------------------------------------
// Admin Notification Email
// All admin alerts go to this address.
// ------------------------------------------------------------
define('ADMIN_EMAIL',       'techadopterltd@gmail.com');

// ------------------------------------------------------------
// Email Debug Mode
// Set to true to show email errors on screen during development.
// Set to false before going live.
// ------------------------------------------------------------
define('MAIL_DEBUG',        false);

// ------------------------------------------------------------
// Pagination
// ------------------------------------------------------------
define('RECORDS_PER_PAGE',  15);

// ------------------------------------------------------------
// File Upload Limits
// ------------------------------------------------------------
define('MAX_FILE_SIZE',       5 * 1024 * 1024);
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/webp']);
define('ALLOWED_DOC_TYPES',   ['application/pdf']);