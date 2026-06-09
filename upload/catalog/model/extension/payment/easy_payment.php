<?php
/**
 * Easy Payment Gateway — OpenCart Catalog Model
 *
 * Provides API client methods for communicating with the
 * Easy Payment REST API.
 *
 * API Endpoints:
 *   POST /api/pay/create        — Create payment
 *   GET  /api/pay/verify/{trxId} — Verify payment
 *   POST /api/pay/refund         — Refund payment
 *
 * @package Extension
 * @subpackage Payment
 */

class ModelExtensionPaymentEasyPayment extends Model
{
    private const DEFAULT_BASE_URL = 'https://api.easypayment.io';
    private const TIMEOUT          = 30;

    /* ------------------------------------------------------------------
     *  Configuration helpers
     * ------------------------------------------------------------------ */

    /**
     * Get the merchant ID / slug from OpenCart config.
     */
    private function getMerchantId(): string
    {
        return (string) ($this->config->get('payment_easy_payment_merchant_id') ?? '');
    }

    /**
     * Get the API key from OpenCart config.
     */
    private function getApiKey(): string
    {
        return (string) ($this->config->get('payment_easy_payment_api_key') ?? '');
    }

    /**
     * Get the API base URL from OpenCart config (with fallback).
     */
    private function getBaseUrl(): string
    {
        $url = (string) ($this->config->get('payment_easy_payment_base_url') ?? '');
        return rtrim($url ?: self::DEFAULT_BASE_URL, '/');
    }

    /**
     * Check if debug mode is enabled.
     */
    private function isDebug(): bool
    {
        return (bool) ($this->config->get('payment_easy_payment_debug') ?? false);
    }

    /* ------------------------------------------------------------------
     *  HTTP helpers
     * ------------------------------------------------------------------ */

    /**
     * Execute a POST request to the Easy Payment API.
     *
     * @param string $path  API path (e.g. /api/pay/create)
     * @param array  $body  Request body
     * @return array        Decoded JSON response
     * @throws \RuntimeException On HTTP or API error
     */
    private function post(string $path, array $body): array
    {
        $url = $this->getBaseUrl() . $path;
        $payload = json_encode($body);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->getApiKey(),
                'X-Merchant-Slug: ' . $this->getMerchantId(),
            ],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        if ($this->isDebug()) {
            $this->log->write('[EasyPayment] POST ' . $url . ' | body: ' . $payload);
        }

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            throw new \RuntimeException('[EasyPayment] cURL error: ' . $curlError);
        }

        $data = json_decode($response, true) ?? [];

        if ($this->isDebug()) {
            $this->log->write('[EasyPayment] Response ' . $httpCode . ': ' . $response);
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            $msg = $data['message'] ?? "HTTP $httpCode";
            throw new \RuntimeException("[EasyPayment] API error: $msg (HTTP $httpCode)");
        }

        return $data;
    }

    /**
     * Execute a GET request to the Easy Payment API.
     *
     * @param string $path  API path (e.g. /api/pay/verify/{trxId})
     * @return array        Decoded JSON response
     * @throws \RuntimeException On HTTP or API error
     */
    private function get(string $path): array
    {
        $url = $this->getBaseUrl() . $path;

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->getApiKey(),
                'X-Merchant-Slug: ' . $this->getMerchantId(),
            ],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        if ($this->isDebug()) {
            $this->log->write('[EasyPayment] GET ' . $url);
        }

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            throw new \RuntimeException('[EasyPayment] cURL error: ' . $curlError);
        }

        $data = json_decode($response, true) ?? [];

        if ($this->isDebug()) {
            $this->log->write('[EasyPayment] Response ' . $httpCode . ': ' . $response);
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            $msg = $data['message'] ?? "HTTP $httpCode";
            throw new \RuntimeException("[EasyPayment] API error: $msg (HTTP $httpCode)");
        }

        return $data;
    }

    /* ------------------------------------------------------------------
     *  Public API
     * ------------------------------------------------------------------ */

    /**
     * Get the payment method details for checkout.
     *
     * @param array $address  Customer address (used for geo-zone filtering)
     * @return array          Payment method data or empty array if unavailable
     */
    public function getMethod(array $address): array
    {
        $this->load->language('extension/payment/easy_payment');

        $status = (bool) ($this->config->get('payment_easy_payment_status') ?? false);

        if ($status) {
            // Check geo-zone restriction if configured
            $geoZoneId = (string) ($this->config->get('payment_easy_payment_geo_zone_id') ?? '0');

            if ($geoZoneId !== '0') {
                $query = $this->db->query(
                    "SELECT * FROM " . DB_PREFIX . "zone_to_geo_zone
                     WHERE geo_zone_id = '" . (int) $geoZoneId . "'
                       AND country_id  = '" . (int) ($address['country_id'] ?? 0) . "'
                       AND (zone_id = '" . (int) ($address['zone_id'] ?? 0) . "' OR zone_id = '0')"
                );

                if (!$query->num_rows) {
                    $status = false;
                }
            }
        }

        if (!$status) {
            return [];
        }

        return [
            'code'       => 'easy_payment',
            'title'      => $this->language->get('text_title'),
            'terms'      => '',
            'sort_order' => (string) ($this->config->get('payment_easy_payment_sort_order') ?? '10'),
        ];
    }

    /**
     * Create a new payment via Easy Payment Gateway.
     *
     * POST /api/pay/create
     *
     * @param array $params  Payment parameters:
     *   - amount        (float)  Payment amount
     *   - method        (string) card | bank_transfer | mobile_money | ussd
     *   - customerName  (string) Customer full name
     *   - customerEmail (string) Customer email
     *   - customerPhone (string) Customer phone
     *   - reference     (string) Order reference (order_id)
     * @return array  API response containing trxId, paymentUrl, etc.
     * @throws \RuntimeException
     */
    public function createPayment(array $params): array
    {
        $body = [
            'slug'          => $this->getMerchantId(),
            'amount'        => (float) ($params['amount'] ?? 0),
            'method'        => $params['method'] ?? 'card',
            'customerName'  => $params['customerName'] ?? '',
            'customerEmail' => $params['customerEmail'] ?? '',
            'customerPhone' => $params['customerPhone'] ?? '',
        ];

        if (!empty($params['reference'])) {
            $body['reference'] = $params['reference'];
        }

        return $this->post('/api/pay/create', $body);
    }

    /**
     * Verify a payment by transaction ID.
     *
     * GET /api/pay/verify/{trxId}
     *
     * @param string $trxId  Transaction ID returned by createPayment
     * @return array  API response with status, amount, etc.
     * @throws \RuntimeException
     */
    public function verifyPayment(string $trxId): array
    {
        return $this->get('/api/pay/verify/' . rawurlencode($trxId));
    }

    /**
     * Refund a payment by transaction ID.
     *
     * POST /api/pay/refund
     *
     * @param string $trxId  Transaction ID to refund
     * @return array  API response with refund status
     * @throws \RuntimeException
     */
    public function refundPayment(string $trxId): array
    {
        return $this->post('/api/pay/refund', [
            'trxId' => $trxId,
        ]);
    }
}
