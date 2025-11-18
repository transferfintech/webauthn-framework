# Payment Controller - Secure Payment Confirmation

The Payment Controller provides Stimulus-based integration for Secure Payment Confirmation (SPC) using WebAuthn.

## ⚠️ Security Notice

**This controller is designed to be secure by default.** Payment details (amount, payee, merchant) are **intentionally NOT** accepted via HTML attributes to prevent client-side tampering. Instead, you provide a secure `transaction-id`, and the server fetches the actual payment details from its database.

## Installation

```bash
npm install @web-auth/webauthn-stimulus
```

## Basic Usage

```html
<form data-controller="webauthn--payment"
      data-action="submit->webauthn--payment#confirmPayment"
      data-webauthn--payment-options-url-value="/api/payment/options"
      data-webauthn--payment-result-url-value="/api/payment/verify"
      data-webauthn--payment-transaction-id-value="txn_abc123def456">

    <!-- Display payment info from server-side data -->
    <p>Amount: <?= htmlspecialchars($transaction->getFormattedAmount()) ?></p>

    <input type="hidden" data-webauthn--payment-target="result">
    <button type="submit">Confirm Payment</button>
</form>
```

## Configuration

### Values

| Value                | Type     | Default           | Description                              |
|----------------------|---------|-------------------|------------------------------------------|
| `optionsUrl`         | String  | `/payment/options` | URL to fetch payment options from server |
| `resultUrl`          | String  | `/payment/verify`  | URL to verify payment credential         |
| `transactionId`      | String  | -                  | **Secure transaction ID** (server fetches payment details) |
| `submitViaForm`      | Boolean | `false`            | Submit via form instead of API           |
| `successRedirectUri` | String  | -                  | Redirect URL on success                  |

**🔒 Security Note:** Payment details (amount, payee, merchant) are **intentionally NOT configurable** via HTML attributes. The server must fetch these from its database using the `transactionId` to prevent client-side tampering.

### Targets

| Target   | Required  |  Description                                         |
|----------|-----------|------------------------------------------------------|
| `result` | No        | Hidden input to store credential for form submission |

### Actions

| Action           | Description                         |
|------------------|-------------------------------------|
| `confirmPayment` | Initiates payment confirmation flow |

## Events

The controller dispatches custom events for integration:

### Connection Events

```javascript
// Fired when controller connects
document.addEventListener('webauthn:payment:connect', (event) => {
    console.log('Payment data:', event.detail);
    // event.detail contains: { optionsUrl, resultUrl, payeeName, payeeOrigin, amount, currency }
});
```

### Options Events

```javascript
// Before fetching options
document.addEventListener('webauthn:payment:options:request', (event) => {
    console.log('Requesting options with:', event.detail.data);
});

// Options successfully received
document.addEventListener('webauthn:payment:options:success', (event) => {
    console.log('Options:', event.detail.options);
});

// Options request failed
document.addEventListener('webauthn:payment:options:error', (event) => {
    console.error('Options error:', event.detail.error || event.detail.response);
});
```

### Credential Events

```javascript
// Credential created successfully
document.addEventListener('webauthn:payment:credential', (event) => {
    console.log('Credential:', event.detail.credential);
    // Access payment extension results:
    // event.detail.credential.clientExtensionResults.payment
});
```

### Verification Events

```javascript
// Before verifying credential
document.addEventListener('webauthn:payment:verify:request', (event) => {
    console.log('Verifying credential:', event.detail.credential);
});

// Verification successful
document.addEventListener('webauthn:payment:verify:success', (event) => {
    console.log('Verification result:', event.detail.result);
});

// Verification failed
document.addEventListener('webauthn:payment:verify:error', (event) => {
    console.error('Verification error:', event.detail.error || event.detail.response);
});
```

### Error Events

```javascript
// General payment errors
document.addEventListener('webauthn:payment:error', (event) => {
    console.error('Payment error:', event.detail.error);
    if (event.detail.code) {
        console.error('Error code:', event.detail.code);
        console.error('Error name:', event.detail.name);
    }
});

// Browser doesn't support WebAuthn
document.addEventListener('webauthn:unsupported', () => {
    alert('Your browser does not support WebAuthn');
});
```

## Advanced Usage

### Custom Payment Instrument

```html
<form data-controller="webauthn--payment"
      data-webauthn--payment-payee-name-value="Acme Corp"
      data-webauthn--payment-amount-value="149.99"
      data-webauthn--payment-currency-value="EUR"
      data-webauthn--payment-instrument-display-name-value="MasterCard •••• 5678"
      data-webauthn--payment-instrument-icon-value="https://example.com/mc-icon.png">
    <!-- form content -->
</form>
```

### Form Submission Mode

Instead of API calls, submit the credential via traditional form submission:

```html
<form action="/payment/process" method="POST"
      data-controller="webauthn--payment"
      data-webauthn--payment-submit-via-form-value="true"
      data-webauthn--payment-payee-name-value="Store"
      data-webauthn--payment-amount-value="50.00">

    <input type="hidden" name="credential" data-webauthn--payment-target="result">
    <button type="submit">Pay</button>
</form>
```

### Success Redirect

Automatically redirect on successful payment:

```html
<form data-controller="webauthn--payment"
      data-webauthn--payment-success-redirect-uri-value="/payment/thank-you"
      data-webauthn--payment-payee-name-value="Store"
      data-webauthn--payment-amount-value="75.00">
    <!-- form content -->
</form>
```

### Event Handling

```html
<form id="payment-form"
      data-controller="webauthn--payment"
      data-webauthn--payment-payee-name-value="Store"
      data-webauthn--payment-amount-value="100.00">
    <button type="submit">Confirm</button>
</form>

<script>
const form = document.getElementById('payment-form');

// Show loading indicator
form.addEventListener('webauthn:payment:options:request', () => {
    showLoadingSpinner();
});

// Handle successful payment
form.addEventListener('webauthn:payment:verify:success', (event) => {
    hideLoadingSpinner();
    showSuccessMessage('Payment confirmed!');
    console.log('Transaction ID:', event.detail.result.transactionId);
});

// Handle errors
form.addEventListener('webauthn:payment:error', (event) => {
    hideLoadingSpinner();

    if (event.detail.name === 'NotAllowedError') {
        showErrorMessage('Payment cancelled by user');
    } else if (event.detail.code === 'credential_not_found') {
        showErrorMessage('Please register your payment method first');
    } else {
        showErrorMessage('Payment failed: ' + event.detail.error.message);
    }
});
</script>
```

## Server-Side Integration

### Options Endpoint

Your `/payment/options` endpoint should return a `PublicKeyCredentialRequestOptions` with the payment extension:

```php
<?php

use Webauthn\AuthenticationExtensions\PaymentExtension;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\SecurePaymentConfirmation\PaymentCurrencyAmount;
use Webauthn\SecurePaymentConfirmation\PaymentCredentialInstrument;

// Parse request
$data = json_decode($request->getContent(), true);

// Create payment data
$amount = PaymentCurrencyAmount::create(
    $data['payment']['total']['currency'],
    $data['payment']['total']['value']
);

$instrument = PaymentCredentialInstrument::create(
    $data['payment']['instrument']['displayName'] ?? 'Card',
    $data['payment']['instrument']['icon'] ?? 'https://example.com/icon.png'
);

$paymentExtension = PaymentExtension::register(
    rpId: 'example.com',
    topOrigin: 'https://merchant.example.com',
    payeeName: $data['payment']['payeeName'],
    payeeOrigin: $data['payment']['payeeOrigin'],
    amount: $amount,
    instrument: $instrument
);

// Create options
$options = PublicKeyCredentialRequestOptions::create(
    challenge: random_bytes(32),
    rpId: 'example.com',
    allowCredentials: $this->getUserCredentials(),
    extensions: new AuthenticationExtensions([$paymentExtension])
);

return new JsonResponse($options);
```

### Verification Endpoint

Your `/payment/verify` endpoint should validate the payment data:

```php
<?php

use Webauthn\AuthenticationExtensions\PaymentExtensionOutputChecker;

// Verify payment extension
$paymentChecker = new PaymentExtensionOutputChecker(
    expectedPayeeName: 'Merchant Store',
    expectedPayeeOrigin: 'https://merchant.example.com',
    expectedRpId: 'example.com'
);

$extensionHandler = ExtensionOutputCheckerHandler::create();
$extensionHandler->add($paymentChecker);

// Verify credential and process payment
$publicKeyCredentialSource = $this->authenticatorAssertionResponseValidator->check(
    publicKeyCredentialSource: $credentialSource,
    authenticatorAssertionResponse: $credential->response,
    publicKeyCredentialRequestOptions: $storedOptions,
    host: 'example.com',
    userHandle: $userId,
    extensionOutputCheckerHandler: $extensionHandler
);

return new JsonResponse(['verified' => true]);
```

## Browser Support

- Chrome 105+ (Desktop and Android)
- Edge 105+
- Opera 91+

Check support at runtime:

```javascript
import { browserSupportsWebAuthn } from '@simplewebauthn/browser';

if (!browserSupportsWebAuthn()) {
    // Show fallback payment method
}
```

## Security Notes

1. Always use HTTPS
2. Validate payment data server-side
3. Verify the challenge matches
4. Check payment extension is present in response
5. Store credentials securely

## Testing

Tests are located in `test/payment-controller.test.js`:

```bash
npm test
```

## License

MIT License - see LICENSE file for details
