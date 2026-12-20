<?php
// Helper to invoke the Python Azure Function (cloud-cart-fulfillment-func-app)
function triggerOrderFulfillment(string $orderRef, string $action = 'init'): ?array {
    $funcUrl = trim((string)getenv('AZURE_FUNC_ORDER_URL'));
    if ($funcUrl === '') {
        return null;
    }

    $payload = json_encode([
        'order_ref' => $orderRef,
        'action'    => $action
    ]);

    $ch = curl_init($funcUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($httpCode >= 200 && $httpCode < 300 && $response) {
        return json_decode($response, true);
    }

    error_log("Azure Function call failed (HTTP $httpCode, $curlErr): $response");
    return null;
}
