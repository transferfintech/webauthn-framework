# Secure Payment Confirmation (SPC) - Implementation Examples

This directory contains complete examples for implementing Secure Payment Confirmation using the Webauthn Framework.

## 📋 Table of Contents

- [Overview](#overview)
- [Approach 1: Standalone Controller](#approach-1-standalone-controller)
- [Approach 2: Bundle Configuration](#approach-2-bundle-configuration)
- [Security Considerations](#security-considerations)
- [Frontend Integration](#frontend-integration)
- [Testing](#testing)

## Overview

Secure Payment Confirmation (SPC) is a Web API that allows websites to request authentication from a WebAuthn credential as part of a payment transaction. This provides strong authentication for payments using biometrics or security keys.

**Key Features:**
- 🔐 Strong authentication for payments
- 🚫 Prevents client-side tampering of payment amounts
- 🎯 Native browser payment UI
- ✅ Reduces fraud and chargebacks

## Approach 1: Standalone Controller

**Best for:** Full control over the payment flow, custom business logic, complex payment scenarios

**Files:**
- `payment-controller-standalone.php` - Complete standalone controller implementation

**Pros:**
- ✅ Complete control over every step
- ✅ Easy to customize for complex business logic
- ✅ No bundle configuration needed
- ✅ Direct access to all WebAuthn APIs

**Cons:**
- ❌ More boilerplate code
- ❌ Manual route configuration
- ❌ Need to handle serialization/deserialization

**Usage:**

```php
// Register the routes in config/routes.yaml
payment_options:
    path: /payment/options
    controller: App\Controller\PaymentController::options
    methods: [POST]

payment_verify:
    path: /payment/verify
    controller: App\Controller\PaymentController::verify
    methods: [POST]
```

**Implementation Steps:**

1. **Copy the controller:**
   ```bash
   cp docs/examples/payment-controller-standalone.php src/Controller/PaymentController.php
   ```

2. **Implement PaymentServiceInterface:**
   ```php
   class PaymentService implements PaymentServiceInterface
   {
       public function getTransaction(string $id): ?PaymentTransaction
       {
           // Fetch from database
           return $this->repository->find($id);
       }

       public function processPayment(string $id, array $data): bool
       {
           // Process payment in your system
           return true;
       }
   }
   ```

3. **Register the service:**
   ```yaml
   # config/services.yaml
   App\Controller\PaymentController:
       arguments:
           $paymentService: '@App\Service\PaymentService'
   ```

## Approach 2: Bundle Configuration

**Best for:** Quick setup, consistency with other WebAuthn endpoints, less code to maintain

**Files:**
- `payment-bundle-configuration.yaml` - Bundle configuration
- `payment-handlers.php` - Custom handlers for payment logic

**Pros:**
- ✅ Minimal boilerplate code
- ✅ Automatic route generation
- ✅ Consistent with registration/authentication endpoints
- ✅ Easy to maintain and upgrade
- ✅ Built-in serialization/deserialization

**Cons:**
- ❌ Less flexibility for complex customizations
- ❌ Need to understand bundle's handler system

**Usage:**

1. **Configure the bundle:**
   ```bash
   cp docs/examples/payment-bundle-configuration.yaml config/packages/webauthn.yaml
   ```

2. **Create custom handlers:**
   ```bash
   mkdir -p src/Webauthn/Handler
   cp docs/examples/payment-handlers.php src/Webauthn/Handler/
   ```

3. **Register handlers as services:**
   ```yaml
   # config/services.yaml
   App\Webauthn\Handler\:
       resource: '../src/Webauthn/Handler/*'
       tags: ['controller.service_arguments']
   ```

4. **Routes are automatically created:**
   - `POST /payment/options` - Generate payment options
   - `POST /payment/verify` - Verify payment confirmation

## Security Considerations

### ⚠️ CRITICAL: Server-Side Validation

**NEVER trust payment data from the client!**

```php
// ❌ BAD - Client can manipulate this
$amount = $request->request->get('amount');
$payee = $request->request->get('payee');

// ✅ GOOD - Server fetches from database
$transactionId = $request->request->get('transactionId');
$transaction = $this->paymentService->getTransaction($transactionId);
$amount = $transaction->getAmount(); // From YOUR database
$payee = $transaction->getPayeeName(); // From YOUR database
```

### Security Checklist

- [x] Payment amounts fetched from server-side database
- [x] Transaction IDs are cryptographically random
- [x] User verification is required for payments
- [x] Payment extension is validated in responses
- [x] WebAuthn signature is verified
- [x] Challenge is validated (prevents replay attacks)
- [x] Credential counter is updated (prevents cloning)
- [x] HTTPS is enforced
- [x] CSP headers are configured

### Payment Extension Structure

```json
{
  "isPayment": true,
  "rpId": "example.com",
  "topOrigin": "https://example.com",
  "payeeName": "Merchant Name",
  "payeeOrigin": "https://merchant.example.com",
  "total": {
    "value": "99.99",
    "currency": "EUR"
  },
  "instrument": {
    "displayName": "Visa ****1234",
    "icon": "https://bank.example.com/icon.png"
  }
}
```

**Important Fields:**

- `isPayment`: Must be `true` to trigger SPC
- `rpId`: Your relying party ID (usually your domain)
- `topOrigin`: The origin of the top-level page
- `payeeName`: Merchant name shown to user
- `total.value`: Amount as string (e.g., "99.99")
- `total.currency`: ISO 4217 currency code (e.g., "EUR", "USD")

## Frontend Integration

### Option 1: Using Stimulus Controller (Recommended)

```html
<form data-controller="webauthn--authentication"
      data-action="submit->webauthn--authentication#authenticate"
      data-webauthn--authentication-options-url-value="/payment/options"
      data-webauthn--authentication-result-url-value="/payment/verify"
      data-webauthn--authentication-success-redirect-uri-value="/payment/success">

    <input type="hidden" name="transactionId" value="txn_abc123">
    <input type="hidden" data-webauthn--authentication-target="result">

    <button type="submit">Confirm Payment</button>
</form>
```

**Why reuse authentication-controller?**
- The authentication controller already handles all WebAuthn ceremony steps
- Extensions (including `payment`) are automatically processed
- Less JavaScript code to maintain
- Consistent behavior across all WebAuthn operations

### Option 2: Vanilla JavaScript

```javascript
import { startAuthentication } from '@simplewebauthn/browser';

// Step 1: Get options
const optionsResponse = await fetch('/payment/options', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ transactionId: 'txn_abc123' })
});
const options = await optionsResponse.json();

// Step 2: Start authentication (browser shows payment UI)
const credential = await startAuthentication({ optionsJSON: options });

// Step 3: Verify
const result = await fetch('/payment/verify', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(credential)
});
```

See `payment-frontend.html` for complete examples.

## Testing

### Browser Support

Secure Payment Confirmation requires:
- ✅ Chrome/Edge 105+
- ❌ Firefox (not yet supported)
- ❌ Safari (not yet supported)

### Testing Locally

1. **Use HTTPS locally:**
   ```bash
   symfony server:start --port=8000
   ```

2. **Test with Chrome:**
   - Enable WebAuthn testing: `chrome://flags/#enable-web-authentication-testing-api`
   - Use virtual authenticator for testing

3. **Check browser support:**
   ```javascript
   const isSupported = 'PaymentRequest' in window &&
                      'PublicKeyCredential' in window;
   ```

### Integration Tests

```php
// tests/Controller/PaymentControllerTest.php
public function testPaymentOptions(): void
{
    $client = static::createClient();
    $client->request('POST', '/payment/options', [], [],
        ['CONTENT_TYPE' => 'application/json'],
        json_encode(['transactionId' => 'test_txn_123'])
    );

    $this->assertResponseIsSuccessful();
    $response = json_decode($client->getResponse()->getContent(), true);

    // Verify payment extension is present
    $this->assertArrayHasKey('extensions', $response);
    $this->assertArrayHasKey('payment', $response['extensions']);

    // Verify payment data
    $payment = $response['extensions']['payment'];
    $this->assertTrue($payment['isPayment']);
    $this->assertEquals('99.99', $payment['total']['value']);
}
```

## Troubleshooting

### "Payment extension not present"
- ✅ Verify payment extension is added in options handler
- ✅ Check that `isPayment: true` is set
- ✅ Ensure browser supports SPC

### "Transaction not found"
- ✅ Verify transaction ID exists in database
- ✅ Check transaction ID is correctly sent from client
- ✅ Ensure transaction hasn't expired

### "WebAuthn unsupported"
- ✅ Must use HTTPS (or localhost)
- ✅ Check browser compatibility
- ✅ Verify credentials are registered for this RP ID

### "Signature validation failed"
- ✅ Check RP ID matches registered credential
- ✅ Verify origin matches
- ✅ Ensure challenge hasn't expired
- ✅ Check clock synchronization

## Additional Resources

- [W3C Secure Payment Confirmation Spec](https://www.w3.org/TR/secure-payment-confirmation/)
- [WebAuthn Specification](https://www.w3.org/TR/webauthn-2/)
- [Webauthn Framework Documentation](https://webauthn-doc.spomky-labs.com/)

## Support

For issues or questions:
- 📖 Read the main documentation at `/docs/secure-payment-confirmation.md`
- 🐛 Report bugs on GitHub
- 💬 Join discussions on GitHub Discussions
