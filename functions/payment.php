<?php
// ============================================================
// Xentripay Payment Helper Functions
// Based on official API docs v2.0
// ============================================================

/**
 * Initiate a mobile money collection request
 */
function xentripay_collect(array $data): array {
    $url = XENTRIPAY_BASE_URL . '/api/collections/initiate';

    // Format phone — cnumber is 10 digits local, msisdn is with country code
    $local_phone = xentripay_local_phone($data['phone']);
    $msisdn      = xentripay_msisdn($data['phone']);

    $payload = [
        'email'           => $data['email'] ?? PLATFORM_EMAIL,
        'cname'           => $data['name']  ?? PLATFORM_NAME,
        'amount'          => (int) $data['amount'],
        'cnumber'         => $local_phone,
        'msisdn'          => $msisdn,
        'currency'        => 'RWF',
        'pmethod'         => 'momo',
        'chargesIncluded' => 'true',
    ];

    $response = xentripay_request('POST', $url, $payload);
    $body     = $response['body'];

    // Success: success=1 and refid present
    if (
        isset($body['success']) && $body['success'] == 1 &&
        !empty($body['refid'])
    ) {
        return [
            'success'        => true,
            'message'        => $body['reply'] ?? 'Payment initiated successfully.',
            'transaction_id' => $body['tid']   ?? null,
            'refid'          => $body['refid']  ?? null,
            'data'           => $body,
        ];
    }

    $error_msg = $body['message'] ?? $body['reply'] ?? 'Payment initiation failed. Please try again.';
    error_log('Xentripay error body: ' . json_encode($body));
    return [
        'success' => false,
        'message' => $error_msg . ' (Code: ' . ($body['retcode'] ?? 'unknown') . ')',
        'data'    => $body,
    ];
}

/**
 * Check collection status by refid
 */
function xentripay_check_status(string $refid): array {
    $url      = XENTRIPAY_BASE_URL . '/api/collections/status/' . $refid;
    $response = xentripay_request('GET', $url);
    $body     = $response['body'];

    if ($response['http_code'] === 200 && isset($body['status'])) {
        $status = strtoupper($body['status']);
        return [
            'success' => true,
            'status'  => $status,
            'paid'    => $status === 'SUCCESS',
            'data'    => $body,
        ];
    }

    return [
        'success' => false,
        'status'  => 'UNKNOWN',
        'paid'    => false,
        'data'    => $body,
    ];
}

/**
 * Format phone to local 10-digit format
 * 250788123456 → 0788123456
 * 0788123456   → 0788123456
 */
function xentripay_local_phone(string $phone): string {
    $phone = preg_replace('/\D/', '', $phone);
    // Remove country code 250 and add leading 0
    if (substr($phone, 0, 3) === '250') {
        $phone = '0' . substr($phone, 3);
    }
    // If only 9 digits and starts with 7/8, add leading 0
    if (strlen($phone) === 9 && in_array(substr($phone, 0, 1), ['7', '8'])) {
        $phone = '0' . $phone;
    }
    return $phone;
}

/**
 * Format phone to MSISDN format with country code
 * 0788123456   → 250788123456
 */
function xentripay_msisdn(string $phone): string {
    $phone = preg_replace('/\D/', '', $phone);
    if (substr($phone, 0, 1) === '0') {
        $phone = '250' . substr($phone, 1);
    }
    if (substr($phone, 0, 3) !== '250') {
        $phone = '250' . $phone;
    }
    return $phone;
}

/**
 * Detect network from phone number
 * MTN:   078x, 079x
 * Airtel: 072x, 073x
 */
function xentripay_detect_network(string $phone): string {
    $local  = xentripay_local_phone($phone);
    $prefix = substr($local, 0, 3);
    if (in_array($prefix, ['078', '079'])) return 'MTN';
    if (in_array($prefix, ['072', '073'])) return 'AIRTEL';
    return 'MTN';
}

/**
 * Generate unique payment reference
 */
function xentripay_generate_reference(int $booking_id): string {
    return 'NTIZA-' . $booking_id . '-' . strtoupper(substr(md5(uniqid()), 0, 8));
}

/**
 * Make HTTP request to Xentripay API
 * Header key is X-XENTRIPAY-KEY per official docs
 */
function xentripay_request(string $method, string $url, array $payload = []): array {
    $ch = curl_init();

    curl_setopt_array($ch, [
    CURLOPT_URL            => $url,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => false,
    CURLOPT_HTTPHEADER     => [
        'X-XENTRIPAY-KEY: ' . XENTRIPAY_API_KEY,
        'Content-Type: application/json',
        'Accept: application/json',
    ],
]);

    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    }

    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error     = curl_error($ch);
    curl_close($ch);

    if ($error) {
        error_log('Xentripay cURL error: ' . $error);
        return [
            'http_code' => 0,
            'body'      => ['message' => 'Connection error: ' . $error],
        ];
    }

    if ($response === false || $response === '') {
        return [
            'http_code' => $http_code,
            'body'      => ['message' => 'Empty response. HTTP code: ' . $http_code],
        ];
    }

    $body = json_decode($response, true) ?? [];

    // Always log in sandbox mode
    if (XENTRIPAY_IS_SANDBOX) {
        error_log('Xentripay ' . $method . ' ' . $url);
        error_log('Payload: '  . json_encode($payload));
        error_log('Response: ' . $response);
    }

    return [
        'http_code' => $http_code,
        'body'      => $body,
    ];
}