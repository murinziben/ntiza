<?php

// ------------------------------------------------------------
// Input Sanitization
// ------------------------------------------------------------

function sanitize_input($value) {
    return htmlspecialchars(strip_tags(trim($value)), ENT_QUOTES, 'UTF-8');
}

function sanitize_email($email) {
    return filter_var(trim($email), FILTER_SANITIZE_EMAIL);
}

// ------------------------------------------------------------
// CSRF Token Generation and Validation
// ------------------------------------------------------------

function generate_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validate_csrf_token($token) {
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function csrf_input_field() {
    return '<input type="hidden" name="csrf_token" value="'
        . generate_csrf_token() . '">';
}

// ------------------------------------------------------------
// Booking Reference Generator
// Produces references like NTZ-2026-00001
// ------------------------------------------------------------

function generate_booking_ref() {
    $pdo  = get_db_connection();
    $year = date('Y');

    $stmt = $pdo->prepare('
        SELECT COUNT(*) as total
        FROM bookings
        WHERE YEAR(created_at) = ?
    ');
    $stmt->execute([$year]);
    $row = $stmt->fetch();

    $sequence = str_pad($row['total'] + 1, 5, '0', STR_PAD_LEFT);
    return 'NTZ-' . $year . '-' . $sequence;
}

// ------------------------------------------------------------
// Agent Code Generator
// Produces unique codes like AGT-RW-00042
// ------------------------------------------------------------

function generate_agent_code() {
    $pdo = get_db_connection();

    $stmt = $pdo->query('SELECT COUNT(*) as total FROM agent_profiles');
    $row  = $stmt->fetch();

    $sequence = str_pad($row['total'] + 1, 5, '0', STR_PAD_LEFT);
    return 'AGT-RW-' . $sequence;
}

// ------------------------------------------------------------
// Commission Calculator
// ------------------------------------------------------------

function calculate_commission($total_amount) {
    return round(($total_amount * COMMISSION_RATE) / 100, 2);
}

// ------------------------------------------------------------
// In-App Notification Creator
// ------------------------------------------------------------

function create_notification($user_id, $title, $message, $type = 'general') {
    $pdo  = get_db_connection();
    $stmt = $pdo->prepare('
        INSERT INTO notifications (user_id, title, message, type)
        VALUES (?, ?, ?, ?)
    ');
    return $stmt->execute([$user_id, $title, $message, $type]);
}

// ------------------------------------------------------------
// Unread Notification Count
// ------------------------------------------------------------

function get_unread_notification_count($user_id) {
    $pdo  = get_db_connection();
    $stmt = $pdo->prepare('
        SELECT COUNT(*) as total
        FROM notifications
        WHERE user_id = ? AND is_read = 0
    ');
    $stmt->execute([$user_id]);
    $row = $stmt->fetch();
    return (int) $row['total'];
}

// ------------------------------------------------------------
// Booking Status Log
// ------------------------------------------------------------

function log_booking_status(
    $booking_id, $old_status, $new_status,
    $changed_by = null, $note = null
) {
    $pdo  = get_db_connection();
    $stmt = $pdo->prepare('
        INSERT INTO booking_status_log
            (booking_id, old_status, new_status, changed_by, note)
        VALUES (?, ?, ?, ?, ?)
    ');
    return $stmt->execute([
        $booking_id, $old_status, $new_status, $changed_by, $note
    ]);
}

// ------------------------------------------------------------
// Admin Action Logger
// ------------------------------------------------------------

function log_admin_action(
    $admin_id, $action,
    $target_type = null, $target_id = null, $details = null
) {
    $pdo        = get_db_connection();
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? null;

    $stmt = $pdo->prepare('
        INSERT INTO admin_logs
            (admin_id, action, target_type, target_id, details, ip_address)
        VALUES (?, ?, ?, ?, ?, ?)
    ');
    return $stmt->execute([
        $admin_id, $action, $target_type, $target_id, $details, $ip_address
    ]);
}

// ------------------------------------------------------------
// Pagination Helpers
// get_pagination_offset  — returns SQL OFFSET for current page
// get_total_pages        — returns total number of pages
// render_pagination      — renders the full pagination bar HTML
// ------------------------------------------------------------

function get_pagination_offset($page) {
    $page = max(1, (int) $page);
    return ($page - 1) * RECORDS_PER_PAGE;
}

function get_total_pages($total_records) {
    return max(1, (int) ceil($total_records / RECORDS_PER_PAGE));
}

function render_pagination($page_num, $total_pages, $base_url, $total_records = 0, $per_page = null) {
    if ($total_pages <= 1 && $total_records <= ($per_page ?? RECORDS_PER_PAGE)) return '';

    $per_page  = $per_page ?? RECORDS_PER_PAGE;

    // Strip existing page param
    $base_url  = preg_replace('/([?&])page=\d+(&?)/', '$1', $base_url);
    $base_url  = rtrim($base_url, '?&');
    $separator = (strpos($base_url, '?') !== false) ? '&' : '?';

    $page_num = (int)$page_num;
    $prev     = $page_num - 1;
    $next     = $page_num + 1;

    // "Showing X–Y of Z records"
    $from = ($total_records > 0)
        ? (($page_num - 1) * $per_page) + 1
        : 0;
    $to   = min($page_num * $per_page, $total_records);

    $showing = ($total_records > 0)
        ? 'Showing <strong>' . number_format($from) . '–' . number_format($to)
          . '</strong> of <strong>' . number_format($total_records) . '</strong> records'
        : '';

    $out = '
    <div style="display:flex;align-items:center;justify-content:space-between;
        flex-wrap:wrap;gap:12px;padding:14px 20px;border-top:1px solid #f3f4f6;
        background:#fff;">

        <!-- Left: record count -->
        <span style="font-size:13px;color:#6b7280;">'
            . $showing .
        '</span>

        <!-- Right: pagination controls -->
        <div style="display:flex;align-items:center;gap:4px;">';

    // ── Previous button ──────────────────────────────────────
    if ($page_num > 1) {
        $out .= '<a href="' . htmlspecialchars($base_url . $separator . 'page=' . $prev, ENT_QUOTES, 'UTF-8') . '"
                    style="display:inline-flex;align-items:center;gap:5px;
                    padding:7px 14px;font-size:13px;font-weight:500;
                    color:#16a34a;background:#fff;
                    border:1px solid #16a34a;border-radius:7px;
                    text-decoration:none;transition:all 0.15s ease;"
                    onmouseenter="this.style.background=\'#f0fdf4\'"
                    onmouseleave="this.style.background=\'#fff\'">
                    <i class="fas fa-chevron-left" style="font-size:11px;"></i>
                    Previous
                </a>';
    } else {
        $out .= '<span style="display:inline-flex;align-items:center;gap:5px;
                    padding:7px 14px;font-size:13px;font-weight:500;
                    color:#d1d5db;background:#fff;
                    border:1px solid #e5e7eb;border-radius:7px;
                    cursor:not-allowed;">
                    <i class="fas fa-chevron-left" style="font-size:11px;"></i>
                    Previous
                </span>';
    }

    // ── Page number pills ────────────────────────────────────
    $range_start = max(1, $page_num - 2);
    $range_end   = min($total_pages, $page_num + 2);

    // First page + ellipsis
    if ($range_start > 1) {
        $out .= '<a href="' . htmlspecialchars($base_url . $separator . 'page=1', ENT_QUOTES, 'UTF-8') . '"
                    style="display:inline-flex;align-items:center;justify-content:center;
                    width:36px;height:36px;font-size:13px;font-weight:500;
                    color:#374151;background:#fff;
                    border:1px solid #e5e7eb;border-radius:7px;
                    text-decoration:none;transition:all 0.15s ease;"
                    onmouseenter="this.style.background=\'#f0fdf4\';this.style.borderColor=\'#16a34a\';this.style.color=\'#16a34a\'"
                    onmouseleave="this.style.background=\'#fff\';this.style.borderColor=\'#e5e7eb\';this.style.color=\'#374151\'">
                    1
                </a>';
        if ($range_start > 2) {
            $out .= '<span style="display:inline-flex;align-items:center;justify-content:center;
                        width:36px;height:36px;font-size:14px;color:#9ca3af;">
                        &hellip;
                    </span>';
        }
    }

    for ($i = $range_start; $i <= $range_end; $i++) {
        if ($i === $page_num) {
            // Active page — solid green
            $out .= '<span style="display:inline-flex;align-items:center;
                        justify-content:center;
                        width:36px;height:36px;font-size:13px;font-weight:700;
                        color:#fff;background:#16a34a;
                        border:1px solid #16a34a;border-radius:7px;
                        cursor:default;">
                        ' . $i . '
                    </span>';
        } else {
            $out .= '<a href="' . htmlspecialchars($base_url . $separator . 'page=' . $i, ENT_QUOTES, 'UTF-8') . '"
                        style="display:inline-flex;align-items:center;
                        justify-content:center;
                        width:36px;height:36px;font-size:13px;font-weight:500;
                        color:#374151;background:#fff;
                        border:1px solid #e5e7eb;border-radius:7px;
                        text-decoration:none;transition:all 0.15s ease;"
                        onmouseenter="this.style.background=\'#f0fdf4\';this.style.borderColor=\'#16a34a\';this.style.color=\'#16a34a\'"
                        onmouseleave="this.style.background=\'#fff\';this.style.borderColor=\'#e5e7eb\';this.style.color=\'#374151\'">
                        ' . $i . '
                    </a>';
        }
    }

    // Last page + ellipsis
    if ($range_end < $total_pages) {
        if ($range_end < $total_pages - 1) {
            $out .= '<span style="display:inline-flex;align-items:center;
                        justify-content:center;
                        width:36px;height:36px;font-size:14px;color:#9ca3af;">
                        &hellip;
                    </span>';
        }
        $out .= '<a href="' . htmlspecialchars($base_url . $separator . 'page=' . $total_pages, ENT_QUOTES, 'UTF-8') . '"
                    style="display:inline-flex;align-items:center;justify-content:center;
                    width:36px;height:36px;font-size:13px;font-weight:500;
                    color:#374151;background:#fff;
                    border:1px solid #e5e7eb;border-radius:7px;
                    text-decoration:none;transition:all 0.15s ease;"
                    onmouseenter="this.style.background=\'#f0fdf4\';this.style.borderColor=\'#16a34a\';this.style.color=\'#16a34a\'"
                    onmouseleave="this.style.background=\'#fff\';this.style.borderColor=\'#e5e7eb\';this.style.color=\'#374151\'">
                    ' . $total_pages . '
                </a>';
    }

    // ── Next button ──────────────────────────────────────────
    if ($page_num < $total_pages) {
        $out .= '<a href="' . htmlspecialchars($base_url . $separator . 'page=' . $next, ENT_QUOTES, 'UTF-8') . '"
                    style="display:inline-flex;align-items:center;gap:5px;
                    padding:7px 14px;font-size:13px;font-weight:500;
                    color:#16a34a;background:#fff;
                    border:1px solid #16a34a;border-radius:7px;
                    text-decoration:none;transition:all 0.15s ease;"
                    onmouseenter="this.style.background=\'#f0fdf4\'"
                    onmouseleave="this.style.background=\'#fff\'">
                    Next
                    <i class="fas fa-chevron-right" style="font-size:11px;"></i>
                </a>';
    } else {
        $out .= '<span style="display:inline-flex;align-items:center;gap:5px;
                    padding:7px 14px;font-size:13px;font-weight:500;
                    color:#d1d5db;background:#fff;
                    border:1px solid #e5e7eb;border-radius:7px;
                    cursor:not-allowed;">
                    Next
                    <i class="fas fa-chevron-right" style="font-size:11px;"></i>
                </span>';
    }

    $out .= '   </div>
    </div>';

    return $out;
}

// ------------------------------------------------------------
// Flash Messages
// ------------------------------------------------------------

function set_flash_message($type, $message) {
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function get_flash_message() {
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function display_flash_message() {
    $flash = get_flash_message();
    if (!$flash) return '';

    $message = htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8');

    $classes = [
        'success' => 'alert-success',
        'error'   => 'alert-error',
        'warning' => 'alert-warning',
        'info'    => 'alert-info',
    ];

    $class = $classes[$flash['type']] ?? 'alert-info';

    return '<div class="alert ' . $class . '">' . $message . '</div>';
}

// ------------------------------------------------------------
// Date Formatting
// ------------------------------------------------------------

function format_date($date) {
    if (!$date) return '-';
    return date('d M Y', strtotime($date));
}

function format_datetime($datetime) {
    if (!$datetime) return '-';
    return date('d M Y, H:i', strtotime($datetime));
}

// ------------------------------------------------------------
// Currency Formatting
// ------------------------------------------------------------

function format_currency($amount) {
    return CURRENCY . ' ' . number_format((float) $amount, 0, '.', ',');
}

// ------------------------------------------------------------
// File Upload Handler
// ------------------------------------------------------------

function handle_file_upload(
    $file, $destination_folder, $allowed_types, $max_size = null
) {
    if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
        return false;
    }

    $max_size = $max_size ?? MAX_FILE_SIZE;

    if ($file['size'] > $max_size) {
        return false;
    }

    $finfo     = finfo_open(FILEINFO_MIME_TYPE);
    $mime_type = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime_type, $allowed_types)) {
        return false;
    }

    $extension   = pathinfo($file['name'], PATHINFO_EXTENSION);
    $safe_name   = bin2hex(random_bytes(16)) . '.' . strtolower($extension);
    $destination = UPLOADS_PATH . '/' . $destination_folder . '/' . $safe_name;

    if (!is_dir(UPLOADS_PATH . '/' . $destination_folder)) {
        mkdir(UPLOADS_PATH . '/' . $destination_folder, 0755, true);
    }

    if (move_uploaded_file($file['tmp_name'], $destination)) {
        return 'uploads/' . $destination_folder . '/' . $safe_name;
    }

    return false;
}

// ------------------------------------------------------------
// Redirect Helper
// Must stay at the bottom so auth_functions.php can always
// find it after bootstrap.php loads helpers first.
// ------------------------------------------------------------

function redirect($url) {
    header('Location: ' . $url);
    exit;
}