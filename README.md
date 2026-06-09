# Easy Payment Gateway — OpenCart Plugin

> Official OpenCart payment extension for the **Easy Payment** gateway. Accept card payments, bank transfers, mobile money, and USSD from your OpenCart store.

---

## Features

| Feature | Description |
|---|---|
| **Create Payments** | Redirect customers to Easy Payment checkout |
| **Verify Payments** | Real-time payment status verification on callback |
| **Refund Payments** | Refund support via the model API client |
| **Webhook Support** | Async notifications update order status automatically |
| **Callback Handling** | Customer redirected back after payment with status update |
| **Multi-method** | Card, bank transfer, mobile money, and USSD |
| **Admin Config** | Merchant ID, API Key, Base URL configurable from admin |
| **Debug Mode** | Optional request/response logging for troubleshooting |
| **OCMOD Compatible** | Installs cleanly via OpenCart extension installer |

---

## Requirements

- **OpenCart** ≥ 3.0.x (also compatible with 4.x)
- **PHP** ≥ 7.4 with cURL extension enabled
- An **Easy Payment** merchant account with API key

---

## Installation

### Method 1: Extension Installer (recommended for OpenCart 3+)

1. Zip the contents of the `upload/` directory and `install.xml` into a file named `easy_payment.ocmod.zip`:

```bash
cd opencart-plugin
zip -r easy_payment.ocmod.zip upload/ install.xml
```

2. Log in to your OpenCart Admin panel.
3. Navigate to **Extensions → Installer**.
4. Upload the `easy_payment.ocmod.zip` file.
5. Click **Install**.
6. Navigate to **Extensions → Modifications** and click the **Refresh** button.
7. Navigate to **Extensions → Payments**, find **Easy Payment Gateway**, and click the **+** (install) button.

### Method 2: Manual Installation

1. Upload the contents of the `upload/` directory to your OpenCart root directory:

```bash
cp -r upload/* /path/to/opencart/
```

2. If OCMOD is not available, manually add the webhook route to `catalog/controller/startup/router.php` or `index.php`.

3. Log in to your OpenCart Admin panel.
4. Navigate to **Extensions → Payments**, find **Easy Payment Gateway**, and click the **+** (install) button.

---

## Configuration

1. Log in to the OpenCart Admin panel.
2. Navigate to **Extensions → Payments**.
3. Find **Easy Payment Gateway** and click the **✎** (edit) button.
4. Configure the following fields:

| Field | Description | Example |
|---|---|---|
| **Status** | Enable or disable the payment method | Enabled |
| **Merchant ID / Slug** | Your Easy Payment merchant slug | my-store |
| **API Key** | Your Easy Payment API key | ep_live_abc123… |
| **API Base URL** | Easy Payment API endpoint | https://api.easypayment.io |
| **Debug Mode** | Enable API request/response logging | Disabled |
| **Completed Order Status** | Status for successful payments | Processing |
| **Pending Payment Status** | Status for pending payments | Pending |
| **Failed Order Status** | Status for failed payments | Failed |
| **Sort Order** | Position in payment method list | 10 |

5. Click **Save**.

---

## Architecture

### Payment Flow

```
Customer selects Easy Payment at checkout
        │
        ▼
  send() creates payment via
  POST /api/pay/create
        │
        ▼
  Customer redirected to
  Easy Payment checkout page
        │
        ▼
  Customer completes payment
        │
        ├──── Callback redirect ────┐
        │   index.php?route=extension/payment/easy_payment|callback&trxId=...
        │   Verifies payment → updates order status
        │
        └──── Webhook (async) ────┐
            index.php?route=extension/payment/easy_payment|webhook
            Re-verifies → updates order status
```

### File Structure

```
opencart-plugin/
├── install.xml                                          # OCMOD install file
├── upload/
│   ├── admin/
│   │   ├── controller/extension/payment/easy_payment.php    # Admin controller
│   │   ├── language/en-gb/extension/payment/easy_payment.php # Admin language
│   │   └── view/template/extension/payment/easy_payment.twig # Admin template
│   └── catalog/
│       ├── controller/extension/payment/easy_payment.php    # Catalog controller (send/callback/webhook)
│       ├── language/en-gb/extension/payment/easy_payment.php # Frontend language
│       ├── model/extension/payment/easy_payment.php          # Model — API client
│       └── view/template/extension/payment/easy_payment.twig # Frontend template
├── README.md
└── LICENSE
```

---

## API Reference (Model Methods)

The `ModelExtensionPaymentEasyPayment` class provides three API methods:

### `createPayment(array $params): array`

```php
$result = $this->model_extension_payment_easy_payment->createPayment([
    'amount'        => 5000.00,
    'method'        => 'card',
    'customerName'  => 'Jane Doe',
    'customerEmail' => 'jane@example.com',
    'customerPhone' => '+2348000000000',
    'reference'     => '123',  // OpenCart order_id
]);
// Returns: ['success' => true, 'trxId' => 'EP-abc123', 'paymentUrl' => '...']
```

**API Endpoint:** `POST /api/pay/create`

### `verifyPayment(string $trxId): array`

```php
$result = $this->model_extension_payment_easy_payment->verifyPayment('EP-abc123');
// Returns: ['success' => true, 'status' => 'completed', 'amount' => 5000.00, ...]
```

**API Endpoint:** `GET /api/pay/verify/{trxId}`

### `refundPayment(string $trxId): array`

```php
$result = $this->model_extension_payment_easy_payment->refundPayment('EP-abc123');
// Returns: ['success' => true, 'refundStatus' => 'processing', ...]
```

**API Endpoint:** `POST /api/pay/refund`

---

## Webhook Setup

After installing the extension, configure your Easy Payment dashboard to send webhook events to:

```
https://your-store.com/index.php?route=extension/payment/easy_payment|webhook
```

Supported events:

| Event | Order Action |
|---|---|
| `payment.completed` | Set to Completed Order Status |
| `payment.failed` | Set to Failed Order Status |
| `payment.refunded` | Set to Failed Order Status |

The webhook controller **re-verifies** every event with the Easy Payment API before updating the order, preventing spoofed notifications.

---

## Easy Payment API Endpoints

The plugin communicates with these Easy Payment Gateway endpoints:

| Endpoint | Method | Description |
|---|---|---|
| `/api/pay/create` | POST | Create a new payment |
| `/api/pay/verify/{trxId}` | GET | Verify payment status |
| `/api/pay/refund` | POST | Refund a payment |

### Create Payment Request Body

```json
{
  "slug": "my-store",
  "amount": 5000.00,
  "method": "card",
  "customerName": "Jane Doe",
  "customerEmail": "jane@example.com",
  "customerPhone": "+2348000000000"
}
```

---

## Troubleshooting

| Issue | Solution |
|---|---|
| "Payment method not showing at checkout" | Verify the extension is installed, enabled, and API Key + Merchant ID are filled. |
| "Payment could not be initiated" | Enable Debug Mode and check OpenCart error log (`storage/logs/`). |
| "Webhook not received" | Verify the webhook URL is accessible from Easy Payment servers. |
| "cURL error" | Ensure the PHP cURL extension is installed and SSL certificates are up to date. |
| "OCMOD modifications not applying" | Navigate to **Extensions → Modifications** and click **Refresh**. |

---

## Support

- 📧 Email: dev@easypayment.io
- 🐛 Issues: [GitHub Issues](https://github.com/easy-payment/opencart-plugin/issues)
- 📖 Docs: [Easy Payment Documentation](https://docs.easypayment.io)

---

## License

MIT © Easy Payment
