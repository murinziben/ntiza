<?php

// ------------------------------------------------------------
// Platform Identity
// ------------------------------------------------------------
define('PLATFORM_NAME',     'NTIZA');
define('PLATFORM_TAGLINE',  'Powered by NTIZA');
define('PLATFORM_EMAIL',    'b.niyomurin@alustudent.com');
define('PLATFORM_PHONE',    '+250 780 239 540');
define('PLATFORM_ADDRESS',  'Kigali, Rwanda');

// ------------------------------------------------------------
// URLs — auto switches between local and live
// ------------------------------------------------------------
$__host = $_SERVER['HTTP_HOST'] ?? '';
$__host_no_port = strtok($__host, ':');
if ($__host !== '' &&
    $__host_no_port !== 'localhost' &&
    $__host_no_port !== '127.0.0.1') {
    // Build SITE_URL from whichever live domain is actually being used
    // (temporary Hostinger URL or murinziben.tech once DNS resolves) —
    // avoids hardcoding one domain and breaking links on the other.
    define('SITE_URL', 'https://' . $__host);
} else {
    define('SITE_URL', getenv('SITE_URL') ?: 'http://localhost/ntiza');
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
// Xentripay Payment Gateway
// Sandbox keys — replace with your own Xentripay sandbox/live
// keys before final submission or deployment.
// ------------------------------------------------------------
define('XENTRIPAY_API_KEY', '7ce7b46ad05749c3add23ccb9f180b5e');
define('XENTRIPAY_WEBHOOK_SECRET', '0c548fa2-7180-4351-8e6c-05703ffb8bd6');
define('XENTRIPAY_IS_SANDBOX',     true);
define('XENTRIPAY_BASE_URL',
    XENTRIPAY_IS_SANDBOX
        ? 'https://test.xentripay.com'
        : 'https://xentripay.com'
);

// ------------------------------------------------------------
// Email Settings (PHPMailer / SMTP)
// ------------------------------------------------------------
define('MAIL_HOST',         'smtp.gmail.com');
define('MAIL_PORT',         587);
define('MAIL_USERNAME',     'b.niyomurin@alustudent.com');
define('MAIL_PASSWORD',     'djvm dmht xxnb vyrk');
define('MAIL_FROM_EMAIL',   'b.niyomurin@alustudent.com');
define('MAIL_FROM_NAME',    PLATFORM_NAME);

// ------------------------------------------------------------
// Admin Notification Email
// All admin alerts go to this address.
// ------------------------------------------------------------
define('ADMIN_EMAIL',       'b.niyomurin@alustudent.com');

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