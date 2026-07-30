<?php

// Force UTF-8 encoding for all output
header('Content-Type: text/html; charset=UTF-8');
mb_internal_encoding('UTF-8');
mb_http_output('UTF-8');
ob_start('mb_output_handler');

require_once dirname(__DIR__) . '/config/session.php';
require_once dirname(__DIR__) . '/config/constants.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/functions/helpers.php';
require_once ROOT_PATH . '/functions/lang.php';
require_once ROOT_PATH . '/functions/payment.php';
lang_init();
require_once dirname(__DIR__) . '/functions/auth_functions.php';
require_once dirname(__DIR__) . '/functions/send_email.php';