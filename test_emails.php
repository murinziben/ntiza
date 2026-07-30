<?php
require_once 'includes/bootstrap.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once ROOT_PATH . '/vendor/PHPMailer-master/src/Exception.php';
require_once ROOT_PATH . '/vendor/PHPMailer-master/src/PHPMailer.php';
require_once ROOT_PATH . '/vendor/PHPMailer-master/src/SMTP.php';

echo '<h2>NTIZA Full SMTP Debug</h2>';
echo '<pre style="background:#111;color:#0f0;padding:20px;font-size:13px;">';

$mail = new PHPMailer(true);

try {
    $mail->SMTPDebug  = 4;
    $mail->Debugoutput = function($str, $level) {
        echo htmlspecialchars($str) . "\n";
    };

    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = 'b.niyomurin@alustudent.com';
    $mail->Password   = MAIL_PASSWORD;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;
    $mail->CharSet    = 'UTF-8';
    $mail->Timeout    = 30;

    $mail->setFrom('b.niyomurin@alustudent.com', 'NTIZA');
    $mail->addAddress('b.niyomurin@alustudent.com', 'Test');
    $mail->isHTML(true);
    $mail->Subject = 'NTIZA SMTP Debug Test';
    $mail->Body    = '<p>Test</p>';

    $mail->send();
    echo '</pre>';
    echo '<p style="color:green;font-size:18px;font-weight:bold;">SUCCESS</p>';

} catch (Exception $e) {
    echo '</pre>';
    echo '<p style="color:red;font-size:16px;font-weight:bold;">ERROR: ' . htmlspecialchars($e->getMessage()) . '</p>';
    echo '<p style="color:red;">Detail: ' . htmlspecialchars($mail->ErrorInfo) . '</p>';
}

// Also check OpenSSL
echo '<hr>';
echo '<h3>OpenSSL Status</h3>';
echo 'OpenSSL loaded: ' . (extension_loaded('openssl') ? '<span style="color:green">YES</span>' : '<span style="color:red;font-weight:bold">NO - THIS IS THE PROBLEM</span>') . '<br>';
echo 'OpenSSL version: ' . (defined('OPENSSL_VERSION_TEXT') ? OPENSSL_VERSION_TEXT : 'N/A') . '<br>';
echo 'CURL loaded: ' . (extension_loaded('curl') ? '<span style="color:green">YES</span>' : '<span style="color:red">NO</span>') . '<br>';

echo '<hr><p style="color:orange;font-weight:bold;">DELETE THIS FILE AFTER READING.</p>';