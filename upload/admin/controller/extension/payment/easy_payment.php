<?php
/**
 * Easy Payment Gateway — OpenCart Admin Controller
 *
 * Handles admin configuration for the Easy Payment payment extension.
 *
 * @package Extension
 * @subpackage Payment
 */

class ControllerExtensionPaymentEasyPayment extends Controller
{
    private string $error = '';

    /**
     * Index — display and process the settings form.
     */
    public function index(): void
    {
        $this->load->language('extension/payment/easy_payment');
        $this->document->setTitle($this->language->get('heading_title'));

        $this->load->model('setting/setting');

        // Save settings on POST
        if (($this->request->server['REQUEST_METHOD'] === 'POST') && $this->validate()) {
            $this->model_setting_setting->editSetting(
                'payment_easy_payment',
                $this->request->post
            );

            $this->session->data['success'] = $this->language->get('text_success');
            $this->response->redirect(
                $this->url->link(
                    'marketplace/extension',
                    'user_token=' . $this->session->data['user_token'] . '&type=payment',
                    true
                )
            );
        }

        // Breadcrumbs
        $data['breadcrumbs'] = [];
        $data['breadcrumbs'][] = [
            'text' => $this->language->get('text_home'),
            'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true),
        ];
        $data['breadcrumbs'][] = [
            'text' => $this->language->get('text_extension'),
            'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment', true),
        ];
        $data['breadcrumbs'][] = [
            'text' => $this->language->get('heading_title'),
            'href' => $this->url->link('extension/payment/easy_payment', 'user_token=' . $this->session->data['user_token'], true),
        ];

        // Form action & cancel
        $data['action'] = $this->url->link('extension/payment/easy_payment', 'user_token=' . $this->session->data['user_token'], true);
        $data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment', true);

        // Field values (with fallback to existing settings)
        $fields = [
            'payment_easy_payment_status',
            'payment_easy_payment_merchant_id',
            'payment_easy_payment_api_key',
            'payment_easy_payment_base_url',
            'payment_easy_payment_sort_order',
            'payment_easy_payment_debug',
            'payment_easy_payment_order_status_id',
            'payment_easy_payment_pending_status_id',
            'payment_easy_payment_failed_status_id',
        ];

        foreach ($fields as $field) {
            if (isset($this->request->post[$field])) {
                $data[$field] = $this->request->post[$field];
            } else {
                $data[$field] = $this->config->get($field);
            }
        }

        // Default base URL
        if (empty($data['payment_easy_payment_base_url'])) {
            $data['payment_easy_payment_base_url'] = 'https://api.easypayment.io';
        }

        // Order statuses for dropdown
        $this->load->model('localisation/order_status');
        $data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

        // Error messages
        $errorFields = ['warning', 'merchant_id', 'api_key', 'base_url'];
        foreach ($errorFields as $ef) {
            $data['error_' . $ef] = isset($this->error[$ef]) ? $this->error[$ef] : '';
        }

        // Common template data
        $data['header']      = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer']      = $this->load->controller('common/footer');

        $this->response->setOutput(
            $this->load->view('extension/payment/easy_payment', $data)
        );
    }

    /**
     * Validate admin input.
     */
    protected function validate(): bool
    {
        if (!$this->user->hasPermission('modify', 'extension/payment/easy_payment')) {
            $this->error['warning'] = $this->language->get('error_permission');
        }

        if (empty($this->request->post['payment_easy_payment_merchant_id'])) {
            $this->error['merchant_id'] = $this->language->get('error_merchant_id');
        }

        if (empty($this->request->post['payment_easy_payment_api_key'])) {
            $this->error['api_key'] = $this->language->get('error_api_key');
        }

        if (empty($this->request->post['payment_easy_payment_base_url'])) {
            $this->error['base_url'] = $this->language->get('error_base_url');
        }

        return empty($this->error);
    }

    /**
     * Install hook — called when extension is installed.
     */
    public function install(): void
    {
        $this->load->model('setting/setting');

        $defaults = [
            'payment_easy_payment_status'            => '0',
            'payment_easy_payment_merchant_id'       => '',
            'payment_easy_payment_api_key'           => '',
            'payment_easy_payment_base_url'          => 'https://api.easypayment.io',
            'payment_easy_payment_sort_order'        => '10',
            'payment_easy_payment_debug'             => '0',
            'payment_easy_payment_order_status_id'   => '2',   // Processing
            'payment_easy_payment_pending_status_id' => '1',   // Pending
            'payment_easy_payment_failed_status_id'  => '10',  // Failed
        ];

        $this->model_setting_setting->editSetting('payment_easy_payment', $defaults);
    }

    /**
     * Uninstall hook — called when extension is uninstalled.
     */
    public function uninstall(): void
    {
        $this->load->model('setting/setting');
        $this->model_setting_setting->deleteSetting('payment_easy_payment');
    }
}
