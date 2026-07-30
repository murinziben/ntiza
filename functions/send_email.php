<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

require_once ROOT_PATH . '/vendor/PHPMailer-master/src/Exception.php';
require_once ROOT_PATH . '/vendor/PHPMailer-master/src/PHPMailer.php';
require_once ROOT_PATH . '/vendor/PHPMailer-master/src/SMTP.php';

// ------------------------------------------------------------
// Core mailer function
// ------------------------------------------------------------

function send_email($to_email, $to_name, $subject, $html_body) {
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = MAIL_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = MAIL_USERNAME;
        $mail->Password   = MAIL_PASSWORD;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = MAIL_PORT;
        $mail->CharSet    = 'UTF-8';
        $mail->Timeout    = 30;

        $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
        $mail->addReplyTo(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
        $mail->addAddress($to_email, $to_name);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = email_wrap_template($subject, $html_body);
        $mail->AltBody = strip_tags($html_body);

        $mail->send();
        return true;

    } catch (Exception $e) {
        error_log('NTIZA Email Error | To: ' . $to_email . ' | Subject: ' . $subject . ' | Error: ' . $mail->ErrorInfo);
        return false;
    }
}

// ------------------------------------------------------------
// Master HTML wrapper template
// ------------------------------------------------------------

function email_wrap_template($title, $content) {
    $site_url = SITE_URL;
    $year     = date('Y');
    $platform = PLATFORM_NAME;
    $tagline  = PLATFORM_TAGLINE;
    $email    = PLATFORM_EMAIL;
    $phone    = PLATFORM_PHONE;
    $address  = PLATFORM_ADDRESS;

    return '<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title>
<style>
* { margin:0; padding:0; box-sizing:border-box; }
body { font-family: Arial, sans-serif; background:#f3f4f6; color:#374151; }
.wrapper { max-width:600px; margin:0 auto; background:#f3f4f6; padding:32px 16px; }
.card { background:#ffffff; border-radius:12px; overflow:hidden; }
.header { background:#16a34a; padding:24px 32px; text-align:center; }
.header-brand { display:inline-block; text-decoration:none; }
.logo-box { display:inline-block; width:40px; height:40px; background:rgba(255,255,255,0.2); border-radius:8px; line-height:40px; text-align:center; font-weight:700; font-size:18px; color:#ffffff; vertical-align:middle; margin-right:10px; }
.logo-name { font-size:22px; font-weight:700; color:#ffffff; vertical-align:middle; }
.logo-tagline { display:block; font-size:11px; color:rgba(255,255,255,0.75); text-align:center; margin-top:4px; }
.body { padding:36px 32px; }
.body h2 { font-size:20px; font-weight:700; color:#111827; margin-bottom:12px; }
.body p { font-size:15px; line-height:1.7; color:#4b5563; margin-bottom:16px; }
.btn-email { display:inline-block; background:#16a34a; color:#ffffff; padding:13px 28px; border-radius:8px; text-decoration:none; font-weight:600; font-size:15px; margin:8px 0; }
.info-box { background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; padding:16px 20px; margin:20px 0; }
.info-box p { font-size:14px; margin-bottom:6px; color:#374151; }
.info-box p:last-child { margin-bottom:0; }
.alert-box { background:#fee2e2; border:1px solid #fecaca; border-radius:8px; padding:16px 20px; margin:20px 0; }
.alert-box p { color:#dc2626; font-size:14px; margin-bottom:0; }
.warning-box { background:#fef3c7; border:1px solid #fde68a; border-radius:8px; padding:16px 20px; margin:20px 0; }
.warning-box p { color:#d97706; font-size:14px; margin-bottom:0; }
.footer { background:#f9fafb; padding:24px 32px; text-align:center; border-top:1px solid #e5e7eb; }
.footer p { font-size:12px; color:#9ca3af; margin-bottom:4px; line-height:1.6; }
.footer a { color:#16a34a; text-decoration:none; }
</style>
</head>
<body>
<div class="wrapper">
<div class="card">
<div class="header">
<a href="' . $site_url . '" class="header-brand">
<span class="logo-box">N</span>
<span class="logo-name">' . $platform . '</span>
<span class="logo-tagline">' . $tagline . '</span>
</a>
</div>
<div class="body">
' . $content . '
</div>
<div class="footer">
<p>' . $email . ' &nbsp;&bull;&nbsp; ' . $phone . '</p>
<p>' . $address . '</p>
<p style="margin-top:8px;">&copy; ' . $year . ' ' . $platform . '. All rights reserved. &nbsp;&bull;&nbsp; <a href="' . $site_url . '">Visit Platform</a></p>
</div>
</div>
</div>
</body>
</html>';
}


// ============================================================
// EMAIL FUNCTIONS
// ============================================================

function email_welcome($to_email, $to_name, $role) {
    $role_label = ucfirst($role);
    $login_url  = SITE_URL . '/auth/login.php';

    $body = '
        <h2>Welcome to NTIZA, ' . htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8') . '!</h2>
        <p>Your account has been created successfully. You are now registered as a <strong>' . $role_label . '</strong> on the NTIZA agricultural platform.</p>
        <p>You can now log in and start using the platform:</p>
        <p style="text-align:center;margin:24px 0;">
            <a href="' . $login_url . '" class="btn-email">Login to Dashboard</a>
        </p>
        <div class="info-box">
            <p><strong>Your registered email:</strong> ' . htmlspecialchars($to_email, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Your role:</strong> ' . $role_label . '</p>
        </div>
        <p>If you did not create this account, please contact us immediately at
        <a href="mailto:' . PLATFORM_EMAIL . '">' . PLATFORM_EMAIL . '</a>.</p>
    ';

    return send_email(
        $to_email,
        $to_name,
        'Welcome to NTIZA - Account Created Successfully',
        $body
    );
}

function email_verification($to_email, $to_name, $token) {
    $verify_url = SITE_URL . '/auth/verify_email.php?token=' . $token;

    $body = '
        <h2>Verify Your Email Address</h2>
        <p>Hello <strong>' . htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>
        <p>Please verify your email address to activate your NTIZA account:</p>
        <p style="text-align:center;margin:28px 0;">
            <a href="' . $verify_url . '" class="btn-email">Verify Email Address</a>
        </p>
        <div class="warning-box">
            <p>This link expires in <strong>24 hours</strong>.
            If you did not register on NTIZA, ignore this email.</p>
        </div>
    ';

    return send_email(
        $to_email,
        $to_name,
        'NTIZA - Please Verify Your Email Address',
        $body
    );
}

function email_password_reset($to_email, $to_name, $token) {
    $reset_url = SITE_URL . '/auth/reset_password.php?token=' . $token;

    $body = '
        <h2>Reset Your Password</h2>
        <p>Hello <strong>' . htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>
        <p>We received a request to reset your NTIZA account password:</p>
        <p style="text-align:center;margin:28px 0;">
            <a href="' . $reset_url . '" class="btn-email">Reset Password</a>
        </p>
        <div class="alert-box">
            <p>This link expires in <strong>1 hour</strong>.
            If you did not request this, ignore this email.</p>
        </div>
    ';

    return send_email(
        $to_email,
        $to_name,
        'NTIZA - Password Reset Request',
        $body
    );
}

function email_application_submitted($to_email, $to_name, $applicant_type) {
    $type_label = $applicant_type === 'owner'
        ? 'Equipment Owner'
        : ($applicant_type === 'expert' ? 'Agricultural Expert' : 'Booking Agent');

    $body = '
        <h2>Application Received</h2>
        <p>Hello <strong>' . htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>
        <p>Thank you for applying to join NTIZA as a <strong>' . $type_label . '</strong>.
        Your application has been received and is currently under review by our team.</p>
        <div class="info-box">
            <p><strong>Application Type:</strong> ' . $type_label . '</p>
            <p><strong>Applicant Name:</strong> ' . htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Submitted:</strong> ' . date('d M Y, H:i') . '</p>
            <p><strong>Status:</strong> Under Review</p>
            <p><strong>Expected Response:</strong> Within 2 to 3 business days</p>
        </div>
        <p>You will receive an email notification once your application has been reviewed.
        If you have any questions, contact us at
        <a href="mailto:' . PLATFORM_EMAIL . '">' . PLATFORM_EMAIL . '</a>.</p>
    ';

    return send_email(
        $to_email,
        $to_name,
        'NTIZA - Application Received Successfully',
        $body
    );
}

function email_application_approved($to_email, $to_name, $applicant_type, $temp_password = null) {
    $type_label = $applicant_type === 'owner'
        ? 'Equipment Owner'
        : ($applicant_type === 'expert' ? 'Agricultural Expert' : 'Booking Agent');
    $login_url  = SITE_URL . '/auth/login.php';

    $password_section = '';
    if ($temp_password) {
        $password_section = '
        <div class="info-box">
            <p><strong>Login Email:</strong> ' . htmlspecialchars($to_email, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Temporary Password:</strong> ' . htmlspecialchars($temp_password, ENT_QUOTES, 'UTF-8') . '</p>
        </div>
        <div class="warning-box">
            <p>Please log in and change your password immediately after your first login.</p>
        </div>';
    }

    $body = '
        <h2>Your Application Has Been Approved</h2>
        <p>Hello <strong>' . htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>
        <p>Congratulations! Your application to join NTIZA as a
        <strong>' . $type_label . '</strong> has been
        <strong style="color:#16a34a;">approved</strong>.</p>
        ' . $password_section . '
        <p style="text-align:center;margin:28px 0;">
            <a href="' . $login_url . '" class="btn-email">Login to Dashboard</a>
        </p>
        <p>Welcome to the NTIZA platform. If you need any assistance getting started,
        contact us at <a href="mailto:' . PLATFORM_EMAIL . '">' . PLATFORM_EMAIL . '</a>.</p>
    ';

    return send_email(
        $to_email,
        $to_name,
        'NTIZA - Application Approved - Welcome to the Platform',
        $body
    );
}

function email_application_rejected($to_email, $to_name, $applicant_type, $reason = '') {
    $type_label = $applicant_type === 'owner'
        ? 'Equipment Owner'
        : ($applicant_type === 'expert' ? 'Agricultural Expert' : 'Booking Agent');
    $apply_url  = SITE_URL . '/auth/apply.php';

    $reason_section = '';
    if (!empty($reason)) {
        $reason_section = '
        <div class="alert-box">
            <p><strong>Reason:</strong> ' . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . '</p>
        </div>';
    }

    $body = '
        <h2>Application Status Update</h2>
        <p>Hello <strong>' . htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>
        <p>After careful review, we are unable to approve your application as a
        <strong>' . $type_label . '</strong> at this time.</p>
        ' . $reason_section . '
        <p>You are welcome to reapply after addressing the issues mentioned.
        Contact us at <a href="mailto:' . PLATFORM_EMAIL . '">' . PLATFORM_EMAIL . '</a>
        if you believe this was an error.</p>
        <p style="text-align:center;margin:24px 0;">
            <a href="' . $apply_url . '" class="btn-email">Submit New Application</a>
        </p>
    ';

    return send_email(
        $to_email,
        $to_name,
        'NTIZA - Application Status Update',
        $body
    );
}

// ------------------------------------------------------------
// THIS WAS THE ROOT CAUSE OF THE ADMIN EMAIL NOT WORKING.
// Was using PLATFORM_EMAIL (info@ntiza.com - nonexistent).
// Now correctly uses ADMIN_EMAIL (b.niyomurin@alustudent.com).
// ------------------------------------------------------------

function email_admin_new_application($applicant_name, $applicant_email, $applicant_type) {
    $type_label = ucfirst($applicant_type);
    $admin_url  = SITE_URL . '/admin/applications.php';

    $body = '
        <h2>New Application Received</h2>
        <p>A new application has been submitted on the NTIZA platform and requires your review.</p>
        <div class="info-box">
            <p><strong>Applicant Name:</strong> ' . htmlspecialchars($applicant_name, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Email:</strong> ' . htmlspecialchars($applicant_email, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Application Type:</strong> ' . $type_label . '</p>
            <p><strong>Submitted:</strong> ' . date('d M Y, H:i') . '</p>
        </div>
        <p style="text-align:center;margin:24px 0;">
            <a href="' . $admin_url . '" class="btn-email">Review Application Now</a>
        </p>
    ';

    return send_email(
        ADMIN_EMAIL,
        PLATFORM_NAME . ' Admin',
        'NTIZA - New ' . $type_label . ' Application Requires Review',
        $body
    );
}

function email_booking_submitted($to_email, $to_name, $booking_ref, $service_name, $service_date, $total) {
    $bookings_url = SITE_URL . '/farmer/my_bookings.php';

    $body = '
        <h2>Booking Request Submitted</h2>
        <p>Hello <strong>' . htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>
        <p>Your booking request has been submitted and is awaiting confirmation from the service provider.</p>
        <div class="info-box">
            <p><strong>Booking Reference:</strong> ' . htmlspecialchars($booking_ref, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Service:</strong> ' . htmlspecialchars($service_name, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Service Date:</strong> ' . htmlspecialchars($service_date, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Total Amount:</strong> ' . htmlspecialchars($total, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Status:</strong> Pending Confirmation</p>
        </div>
        <p style="text-align:center;margin:24px 0;">
            <a href="' . $bookings_url . '" class="btn-email">Track My Booking</a>
        </p>
    ';

    return send_email(
        $to_email,
        $to_name,
        'NTIZA - Booking Request Submitted [' . $booking_ref . ']',
        $body
    );
}

function email_new_booking_alert($to_email, $to_name, $booking_ref, $farmer_name, $service_date, $district, $dashboard_url) {
    $body = '
        <h2>New Booking Request</h2>
        <p>Hello <strong>' . htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>
        <p>You have received a new booking request. Please review and respond as soon as possible.</p>
        <div class="info-box">
            <p><strong>Booking Reference:</strong> ' . htmlspecialchars($booking_ref, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Requested By:</strong> ' . htmlspecialchars($farmer_name, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Service Date:</strong> ' . htmlspecialchars($service_date, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>District:</strong> ' . htmlspecialchars($district, ENT_QUOTES, 'UTF-8') . '</p>
        </div>
        <p style="text-align:center;margin:24px 0;">
            <a href="' . $dashboard_url . '" class="btn-email">View Booking Request</a>
        </p>
    ';

    return send_email(
        $to_email,
        $to_name,
        'NTIZA - New Booking Request [' . $booking_ref . ']',
        $body
    );
}

function email_booking_confirmed($to_email, $to_name, $booking_ref, $service_name, $service_date, $provider_name, $provider_phone) {
    $bookings_url = SITE_URL . '/farmer/my_bookings.php';

    $body = '
        <h2>Booking Confirmed</h2>
        <p>Hello <strong>' . htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>
        <p>Your booking has been <strong style="color:#16a34a;">confirmed</strong>.
        Please be ready on the scheduled date.</p>
        <div class="info-box">
            <p><strong>Booking Reference:</strong> ' . htmlspecialchars($booking_ref, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Service:</strong> ' . htmlspecialchars($service_name, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Date:</strong> ' . htmlspecialchars($service_date, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Provider:</strong> ' . htmlspecialchars($provider_name, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Provider Phone:</strong> ' . htmlspecialchars($provider_phone, ENT_QUOTES, 'UTF-8') . '</p>
        </div>
        <p style="text-align:center;margin:24px 0;">
            <a href="' . $bookings_url . '" class="btn-email">View Booking Details</a>
        </p>
    ';

    return send_email(
        $to_email,
        $to_name,
        'NTIZA - Booking Confirmed [' . $booking_ref . ']',
        $body
    );
}

function email_booking_cancelled($to_email, $to_name, $booking_ref, $service_name, $cancelled_by = 'the platform') {
    $body = '
        <h2>Booking Cancelled</h2>
        <p>Hello <strong>' . htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>
        <p>The following booking has been <strong style="color:#dc2626;">cancelled</strong>
        by ' . htmlspecialchars($cancelled_by, ENT_QUOTES, 'UTF-8') . '.</p>
        <div class="alert-box">
            <p><strong>Booking Reference:</strong> ' . htmlspecialchars($booking_ref, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Service:</strong> ' . htmlspecialchars($service_name, ENT_QUOTES, 'UTF-8') . '</p>
        </div>
        <p>Contact us at <a href="mailto:' . PLATFORM_EMAIL . '">' . PLATFORM_EMAIL . '</a>
        if you have questions.</p>
    ';

    return send_email(
        $to_email,
        $to_name,
        'NTIZA - Booking Cancelled [' . $booking_ref . ']',
        $body
    );
}

function email_booking_completed($to_email, $to_name, $booking_ref, $service_name) {
    $bookings_url = SITE_URL . '/farmer/my_bookings.php';

    $body = '
        <h2>Service Completed</h2>
        <p>Hello <strong>' . htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>
        <p>Your service has been marked as <strong style="color:#16a34a;">completed</strong>.
        Thank you for using NTIZA.</p>
        <div class="info-box">
            <p><strong>Booking Reference:</strong> ' . htmlspecialchars($booking_ref, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Service:</strong> ' . htmlspecialchars($service_name, ENT_QUOTES, 'UTF-8') . '</p>
        </div>
        <p>Please take a moment to rate this service:</p>
        <p style="text-align:center;margin:24px 0;">
            <a href="' . $bookings_url . '" class="btn-email">Rate This Service</a>
        </p>
    ';

    return send_email(
        $to_email,
        $to_name,
        'NTIZA - Service Completed [' . $booking_ref . ']',
        $body
    );
}

function email_payment_successful($to_email, $to_name, $booking_ref, $amount, $tx_id, $service_name) {
    $bookings_url = SITE_URL . '/farmer/my_bookings.php';

    $body = '
        <h2>Payment Successful</h2>
        <p>Hello <strong>' . htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>
        <p>Your payment has been received and verified successfully.</p>
        <div class="info-box">
            <p><strong>Booking Reference:</strong> ' . htmlspecialchars($booking_ref, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Service:</strong> ' . htmlspecialchars($service_name, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Amount Paid:</strong> ' . htmlspecialchars($amount, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Transaction ID:</strong> ' . htmlspecialchars($tx_id, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Date:</strong> ' . date('d M Y, H:i') . '</p>
        </div>
        <p>Please keep this email as your payment receipt.</p>
        <p style="text-align:center;margin:24px 0;">
            <a href="' . $bookings_url . '" class="btn-email">View My Bookings</a>
        </p>
    ';

    return send_email(
        $to_email,
        $to_name,
        'NTIZA - Payment Receipt [' . $booking_ref . ']',
        $body
    );
}

function email_payment_failed($to_email, $to_name, $booking_ref, $amount) {
    $bookings_url = SITE_URL . '/farmer/my_bookings.php';

    $body = '
        <h2>Payment Failed</h2>
        <p>Hello <strong>' . htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>
        <p>Your payment could not be processed.</p>
        <div class="alert-box">
            <p><strong>Booking Reference:</strong> ' . htmlspecialchars($booking_ref, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Amount:</strong> ' . htmlspecialchars($amount, ENT_QUOTES, 'UTF-8') . '</p>
        </div>
        <p>Please try again or contact us at
        <a href="mailto:' . PLATFORM_EMAIL . '">' . PLATFORM_EMAIL . '</a>.</p>
        <p style="text-align:center;margin:24px 0;">
            <a href="' . $bookings_url . '" class="btn-email">Retry Payment</a>
        </p>
    ';

    return send_email(
        $to_email,
        $to_name,
        'NTIZA - Payment Failed [' . $booking_ref . ']',
        $body
    );
}

function email_commission_payout($to_email, $to_name, $booking_ref, $amount, $mobile_money_no) {
    $dashboard_url = SITE_URL . '/agent/dashboard.php';

    $body = '
        <h2>Commission Payout</h2>
        <p>Hello <strong>' . htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>
        <p>Your commission has been processed and sent to your mobile money account.</p>
        <div class="info-box">
            <p><strong>Booking Reference:</strong> ' . htmlspecialchars($booking_ref, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Commission Amount:</strong> ' . htmlspecialchars($amount, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Paid To:</strong> ' . htmlspecialchars($mobile_money_no, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Date:</strong> ' . date('d M Y, H:i') . '</p>
        </div>
        <p style="text-align:center;margin:24px 0;">
            <a href="' . $dashboard_url . '" class="btn-email">View Earnings Dashboard</a>
        </p>
    ';

    return send_email(
        $to_email,
        $to_name,
        'NTIZA - Commission Payout [' . $booking_ref . ']',
        $body
    );
}

function email_account_suspended($to_email, $to_name, $reason = '') {
    $reason_section = $reason
        ? '<div class="alert-box"><p><strong>Reason:</strong> ' . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . '</p></div>'
        : '';

    $body = '
        <h2>Account Suspended</h2>
        <p>Hello <strong>' . htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>
        <p>Your NTIZA account has been suspended by the platform administrator.</p>
        ' . $reason_section . '
        <p>Contact us at <a href="mailto:' . PLATFORM_EMAIL . '">' . PLATFORM_EMAIL . '</a> to appeal.</p>
    ';

    return send_email(
        $to_email,
        $to_name,
        'NTIZA - Account Suspended',
        $body
    );
}

// ============================================================
// DISPUTE EMAIL FUNCTIONS
// ============================================================

function email_dispute_raised_user($to_email, $to_name, $dispute_ref,
    $booking_ref, $subject, $description) {

    $body = '
        <h2>Dispute Submitted Successfully</h2>
        <p>Hello <strong>' . htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>
        <p>Your dispute has been submitted and our team will review it shortly.
        You will be notified once a resolution has been reached.</p>
        <div class="info-box">
            <p><strong>Dispute Reference:</strong> ' . htmlspecialchars($dispute_ref, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Booking Reference:</strong> ' . htmlspecialchars($booking_ref, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Subject:</strong> ' . htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Description:</strong> ' . htmlspecialchars($description, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Submitted:</strong> ' . date('d M Y, H:i') . '</p>
            <p><strong>Status:</strong> Open — Under review by admin</p>
        </div>
        <p>Our team typically responds within 24-48 hours. Thank you for your patience.</p>
    ';

    return send_email(
        $to_email,
        $to_name,
        'NTIZA — Dispute Submitted: ' . $dispute_ref,
        email_wrap_template('Dispute Submitted', $body)
    );
}

function email_dispute_raised_admin($raiser_name, $raiser_email, $raiser_role,
    $dispute_ref, $booking_ref, $subject, $description) {

    $admin_url = SITE_URL . '/admin/disputes.php';

    $body = '
        <h2>New Dispute Raised</h2>
        <p>A new dispute has been raised on the NTIZA platform and requires your attention.</p>
        <div class="warning-box">
            <p><strong>This dispute needs admin review.</strong></p>
        </div>
        <div class="info-box">
            <p><strong>Dispute Reference:</strong> ' . htmlspecialchars($dispute_ref, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Raised By:</strong> ' . htmlspecialchars($raiser_name, ENT_QUOTES, 'UTF-8') . ' (' . ucfirst($raiser_role) . ')</p>
            <p><strong>Email:</strong> ' . htmlspecialchars($raiser_email, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Booking Reference:</strong> ' . htmlspecialchars($booking_ref, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Subject:</strong> ' . htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Description:</strong> ' . htmlspecialchars($description, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Submitted:</strong> ' . date('d M Y, H:i') . '</p>
        </div>
        <p style="text-align:center;margin:24px 0;">
            <a href="' . $admin_url . '" class="btn-email">Review Dispute Now</a>
        </p>
    ';

    return send_email(
        ADMIN_EMAIL,
        PLATFORM_NAME . ' Admin',
        'NTIZA — New Dispute: ' . $dispute_ref . ' — Requires Review',
        email_wrap_template('New Dispute Raised', $body)
    );
}

function email_dispute_status_updated($to_email, $to_name, $dispute_ref,
    $booking_ref, $subject, $new_status, $admin_notes = '') {

    $status_labels = [
        'under_review' => 'Under Review',
        'resolved'     => 'Resolved',
        'closed'       => 'Closed',
    ];
    $status_label = $status_labels[$new_status] ?? ucfirst($new_status);

    $status_colors = [
        'under_review' => '#d97706',
        'resolved'     => '#16a34a',
        'closed'       => '#6b7280',
    ];
    $color = $status_colors[$new_status] ?? '#374151';

    $box_class = $new_status === 'resolved' ? 'info-box' : 'warning-box';

    $body = '
        <h2>Dispute Status Updated</h2>
        <p>Hello <strong>' . htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>
        <p>The status of your dispute has been updated by our admin team.</p>
        <div class="info-box">
            <p><strong>Dispute Reference:</strong> ' . htmlspecialchars($dispute_ref, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Booking Reference:</strong> ' . htmlspecialchars($booking_ref, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>Subject:</strong> ' . htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') . '</p>
            <p><strong>New Status:</strong> <strong style="color:' . $color . ';">' . $status_label . '</strong></p>
            <p><strong>Updated:</strong> ' . date('d M Y, H:i') . '</p>
        </div>';

    if (!empty($admin_notes)) {
        $body .= '
        <div class="' . $box_class . '">
            <p><strong>Admin Notes / Resolution:</strong></p>
            <p>' . htmlspecialchars($admin_notes, ENT_QUOTES, 'UTF-8') . '</p>
        </div>';
    }

    if ($new_status === 'resolved') {
        $body .= '
        <p>We hope this resolution is satisfactory. If you have further concerns,
        please contact our support team or raise a new dispute.</p>';
    }

    return send_email(
        $to_email,
        $to_name,
        'NTIZA — Dispute ' . $dispute_ref . ' ' . $status_label,
        email_wrap_template('Dispute Status Updated', $body)
    );
}