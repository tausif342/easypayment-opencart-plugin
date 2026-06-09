<?php
/**
 * Easy Payment Gateway — OpenCart Catalog Controller
 *
 * Handles the customer-facing payment flow:
 *   - send()    → create payment & redirect to Easy Payment
 *   - callback() → handle customer return after payment
 *   - webhook()  → receive async notifications from Easy Payment
 *
 * @package Extension
 * @subpackage Payment
 */

class ControllerExtensionPaymentEasyPayment extends Controller
{
    /**
     * Display the payment method at checkout.
     */
    public function index(): string
    {
        $this->load->language('extension/payment/easy_payment');

        $data['button_confirm'] = $this->language->get('button_confirm');
        $data['text_description'] = $this->language->get('text_description');

        $data['action'] = $this->url->link(
            'extension/payment/easy_payment|send',
            '',
            true
        );

        return $this->load->view('extension/payment/easy_payment', $data);
    }

    /* ------------------------------------------------------------------
     *  Send — create payment and redirect customer
     * ------------------------------------------------------------------ */

    /**
     * Create a payment via Easy Payment API and redirect the customer.
     */
    public function send(): void
    {
        $this->load->model('checkout/order');
        $this->load->model('extension/payment/easy_payment');
        $this->load->language('extension/payment/easy_payment');

        $order_info = $this->model_checkout_order->getOrder(
            $this->session->data['order_id']
        );

        if (!$order_info) {
            $this->response->redirect($this->url->link('checkout/cart', '', true));
            return;
        }

        try {
            $result = $this->model_extension_payment_easy_payment->createPayment([
                'amount'        => $this->currency->format(
                    $order_info['total'],
                    $order_info['currency_code'],
                    $order_info['currency_value'],
                    false
                ),
                'method'        => 'card',
                'customerName'  => trim(
                    ($order_info['payment_firstname'] ?? '') . ' ' . ($order_info['payment_lastname'] ?? '')
                ),
                'customerEmail' => $order_info['email'] ?? '',
                'customerPhone' => $order_info['telephone'] ?? '',
                'reference'     => $order_info['order_id'],
            ]);

            // Store trxId in the order
            if (!empty($result['trxId'])) {
                $pendingStatusId = $this->config->get('payment_easy_payment_pending_status_id') ?: 1;
                $this->model_checkout_order->addHistory(
                    $this->session->data['order_id'],
                    (int) $pendingStatusId,
                    'Easy Payment trxId: ' . $result['trxId'],
                    false
                );
            }

            // Redirect to payment page
            $paymentUrl = $result['paymentUrl'] ?? '';
            if (!empty($paymentUrl)) {
                $this->response->redirect($paymentUrl);
            } else {
                $this->log->write('[EasyPayment] No payment URL received from API.');
                $this->session->data['error'] = $this->language->get('error_payment_failed');
                $this->response->redirect($this->url->link('checkout/cart', '', true));
            }
        } catch (\Exception $e) {
            $this->log->write('[EasyPayment] send() error: ' . $e->getMessage());
            $this->session->data['error'] = $this->language->get('error_payment_failed');
            $this->response->redirect($this->url->link('checkout/cart', '', true));
        }
    }

    /* ------------------------------------------------------------------
     *  Callback — handle customer return from Easy Payment
     * ------------------------------------------------------------------ */

    /**
     * Handle the redirect back from Easy Payment after the customer
     * completes (or cancels) payment.
     *
     * Expected query param: trxId
     */
    public function callback(): void
    {
        $this->load->model('checkout/order');
        $this->load->model('extension/payment/easy_payment');
        $this->load->language('extension/payment/easy_payment');

        $trxId = $this->request->get['trxId'] ?? '';

        if (empty($trxId)) {
            $this->session->data['error'] = $this->language->get('error_missing_trxid');
            $this->response->redirect($this->url->link('checkout/cart', '', true));
            return;
        }

        try {
            $verification = $this->model_extension_payment_easy_payment->verifyPayment($trxId);
            $status = $verification['status'] ?? 'failed';

            // Find order by reference (order_id stored during createPayment)
            $orderId = $verification['reference'] ?? '';
            if (empty($orderId)) {
                $this->session->data['error'] = $this->language->get('error_order_not_found');
                $this->response->redirect($this->url->link('checkout/cart', '', true));
                return;
            }

            $order_info = $this->model_checkout_order->getOrder((int) $orderId);

            if (!$order_info) {
                $this->session->data['error'] = $this->language->get('error_order_not_found');
                $this->response->redirect($this->url->link('checkout/cart', '', true));
                return;
            }

            switch ($status) {
                case 'completed':
                    $completedStatusId = $this->config->get('payment_easy_payment_order_status_id') ?: 2;
                    $this->model_checkout_order->addHistory(
                        (int) $orderId,
                        (int) $completedStatusId,
                        sprintf('Payment confirmed via Easy Payment. trxId: %s', $trxId),
                        true
                    );
                    $this->response->redirect($this->url->link('checkout/success', '', true));
                    break;

                case 'pending':
                    $pendingStatusId = $this->config->get('payment_easy_payment_pending_status_id') ?: 1;
                    $this->model_checkout_order->addHistory(
                        (int) $orderId,
                        (int) $pendingStatusId,
                        sprintf('Payment pending via Easy Payment. trxId: %s', $trxId),
                        false
                    );
                    $this->response->redirect($this->url->link('checkout/success', '', true));
                    break;

                case 'failed':
                default:
                    $failedStatusId = $this->config->get('payment_easy_payment_failed_status_id') ?: 10;
                    $this->model_checkout_order->addHistory(
                        (int) $orderId,
                        (int) $failedStatusId,
                        sprintf('Payment failed via Easy Payment. trxId: %s', $trxId),
                        false
                    );
                    $this->session->data['error'] = $this->language->get('error_payment_failed');
                    $this->response->redirect($this->url->link('checkout/cart', '', true));
                    break;
            }
        } catch (\Exception $e) {
            $this->log->write('[EasyPayment] callback() error: ' . $e->getMessage());
            $this->session->data['error'] = $this->language->get('error_verification_failed');
            $this->response->redirect($this->url->link('checkout/cart', '', true));
        }
    }

    /* ------------------------------------------------------------------
     *  Webhook — receive async notifications from Easy Payment
     * ------------------------------------------------------------------ */

    /**
     * Handle incoming webhook notifications.
     *
     * Expected JSON body:
     * {
     *   "event": "payment.completed" | "payment.failed" | "payment.refunded",
     *   "trxId": "EP-abc123",
     *   "status": "completed" | "failed" | "refunded",
     *   "amount": 5000.00,
     *   "reference": "123"
     * }
     */
    public function webhook(): void
    {
        $this->load->model('checkout/order');
        $this->load->model('extension/payment/easy_payment');

        $rawBody = file_get_contents('php://input');
        $payload = json_decode($rawBody, true);

        if (!$payload) {
            $this->sendJsonResponse(400, ['success' => false, 'message' => 'Invalid payload']);
            return;
        }

        $trxId = $payload['trxId'] ?? '';
        $event = $payload['event'] ?? '';

        if (empty($trxId)) {
            $this->sendJsonResponse(400, ['success' => false, 'message' => 'Missing trxId']);
            return;
        }

        try {
            // Re-verify with the API for security
            $verification = $this->model_extension_payment_easy_payment->verifyPayment($trxId);
            $verifiedStatus = $verification['status'] ?? '';

            $reference = $verification['reference'] ?? $payload['reference'] ?? '';
            $orderId = (int) $reference;

            $this->log->write(sprintf(
                '[EasyPayment] Webhook: event=%s, trxId=%s, verified=%s, orderId=%d',
                $event,
                $trxId,
                $verifiedStatus,
                $orderId
            ));

            if (!$orderId) {
                $this->sendJsonResponse(404, ['success' => false, 'message' => 'Order not found']);
                return;
            }

            $order_info = $this->model_checkout_order->getOrder($orderId);
            if (!$order_info) {
                $this->sendJsonResponse(404, ['success' => false, 'message' => 'Order not found']);
                return;
            }

            // Update order based on verified status
            switch ($verifiedStatus) {
                case 'completed':
                    $completedStatusId = $this->config->get('payment_easy_payment_order_status_id') ?: 2;
                    $this->model_checkout_order->addHistory(
                        $orderId,
                        (int) $completedStatusId,
                        sprintf('Payment confirmed via webhook. trxId: %s', $trxId),
                        true
                    );
                    break;

                case 'failed':
                    $failedStatusId = $this->config->get('payment_easy_payment_failed_status_id') ?: 10;
                    $this->model_checkout_order->addHistory(
                        $orderId,
                        (int) $failedStatusId,
                        sprintf('Payment failed via webhook. trxId: %s', $trxId),
                        false
                    );
                    break;

                case 'refunded':
                    $failedStatusId = $this->config->get('payment_easy_payment_failed_status_id') ?: 10;
                    $this->model_checkout_order->addHistory(
                        $orderId,
                        (int) $failedStatusId,
                        sprintf('Payment refunded via webhook. trxId: %s', $trxId),
                        true
                    );
                    break;
            }

            $this->sendJsonResponse(200, ['success' => true, 'message' => 'Webhook processed']);
        } catch (\Exception $e) {
            $this->log->write('[EasyPayment] webhook() error: ' . $e->getMessage());
            $this->sendJsonResponse(500, ['success' => false, 'message' => 'Internal server error']);
        }
    }

    /* ------------------------------------------------------------------
     *  Helpers
     * ------------------------------------------------------------------ */

    /**
     * Send a JSON response.
     *
     * @param int   $statusCode
     * @param array $data
     */
    private function sendJsonResponse(int $statusCode, array $data): void
    {
        http_response_code($statusCode);
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($data));
    }
}
