# 04 — payOS setup

## 1. What payOS is

payOS is a Vietnamese **bank-transfer** gateway, not a card processor. The customer never types card
details: the shop creates a payment link, the customer scans a VietQR code or transfers the amount to
the merchant bank account, and payOS confirms the transaction to the shop through a webhook.

The receiving account lives in the **payOS dashboard** (`my.payos.vn`): bank, account number, account
holder and the display name that appears in the transfer description. Magento only stores the API
credentials and the payment method title; renaming the method in the admin changes what customers see
at checkout, not the bank account.

```mermaid
sequenceDiagram
    participant C as Customer
    participant M as Magento
    participant P as payOS
    participant B as Bank
    C->>M: place order with PayOS
    M->>P: create payment link
    P-->>M: checkout URL and VietQR
    M-->>C: redirect
    C->>B: scan QR or transfer
    B-->>P: funds received
    P->>M: webhook, checksum signed
    M->>M: verify, update order and transaction
```

## 2. What to collect from payOS

| Item | Where |
|---|---|
| Client ID | payOS dashboard → integration / API keys |
| API Key | same place |
| Checksum Key | same place, used to verify webhook signatures |
| Bank account, account holder, display name | dashboard → payment settings |

The same three credentials are used for two things: creating payment links and validating webhooks.

## 3. Magento configuration

**Stores → Configuration → Sales → Payment Methods → PayOS**

| Field | Value |
|---|---|
| Enabled | Yes |
| Title | text shown at checkout, for example *Bank transfer (payOS)* |
| Order status after payment | `processing` (or any status you prefer) |
| Client ID, API Key, Checksum Key | paste from the dashboard |
| VND rate | amount of VND per 1 unit of base currency, for example `25000` when the base currency is USD |
| Allowed countries | all, or Vietnam only |
| Reconciliation | keep enabled; it re-checks pending links every 10 minutes |

Flush the configuration cache after saving:

```bash
bin/magento cache:flush
```

## 4. Register the webhook

The webhook must be reachable from the internet over HTTPS:

```
https://<your-domain>/payos/webhook
```

Register it once with the payOS API, using the same credentials as above:

```bash
curl -X POST https://api-merchant.payos.vn/confirm-webhook \
  -H "Content-Type: application/json" \
  -H "x-client-id: <CLIENT_ID>" \
  -H "x-api-key: <API_KEY>" \
  -d '{"webhookUrl":"https://<your-domain>/payos/webhook"}'
```

A successful response returns the registered URL together with the merchant bank information, which
is a quick way to confirm that the account configured in the dashboard is the intended one.

The route answers HTTP 200 even for payloads it ignores, so payOS does not retry successful calls.
Signature verification happens before any order change; a mismatch rejects the payload without side
effects. The route is also excluded from form-key validation, because the gateway cannot send one.

## 5. Amount conversion

Magento stores the order total in the base currency. payOS requires an amount in VND, so the module
multiplies the total by `vnd_rate` and rounds it. Set the rate to the value you want the customer to
see; the demo uses 25 000 for USD.

## 6. Testing

| Step | Expected |
|---|---|
| Place an order with payOS | Redirect to the payOS checkout page with a QR code and the exact amount |
| Pay the amount from a banking app | webhook arrives, order status changes, transaction row becomes paid |
| Cancel the payOS page without paying | Order stays pending; reconciliation keeps checking it |
| Cancel the Magento order | Payment link is cancelled by the observer |
| Open `Sales → payOS Transactions` | One row per attempt with order code, reference, amount and status |

Sandbox and live behaviour are identical; only the credentials change.

## 7. Common problems

| Symptom | Cause |
|---|---|
| Order stays *pending payment* after a successful transfer | Webhook not registered, or URL not reachable over HTTPS |
| Webhook returns 200 but nothing changes | Checksum key mismatch — the payload is rejected as invalid signature |
| Amount is 25× too small or too large | `vnd_rate` set incorrectly for the base currency |
| “Unable to create payment link” at checkout | Client ID / API Key wrong, or the account is not active in the dashboard |
| Payment succeeds but the order is cancelled later | Order was cancelled while the transfer was in flight; reconcile and re-open, or refund manually |
