# 3. Transactional outbox, Horizon queues, Standard Webhooks

Date: 2026-12-14. Status: accepted.

## Context

After an order commits: confirmation mail, invoice PDF, webhook to the customer's ERP. Dispatching jobs inside the transaction risks jobs for orders that rolled back; dispatching after commit risks losing them if Redis is down at that moment.

## Decision

- `outbox_messages` row written in the same transaction as the change.
- After commit, `RelayOutboxMessage` is dispatched at once (fast path). `outbox:relay` runs every 10 s and re-dispatches anything older than 10 s still undispatched (safety net).
- The relay runs handlers, then marks the row: at least once. Handlers are idempotent: `webhook_deliveries` unique on (outbox_id, customer_id), PDF job is `ShouldBeUnique` and skips when the file exists.
- Webhooks follow the Standard Webhooks spec (webhook-id, webhook-timestamp, `v1,` HMAC-SHA256 signature) so receivers can use existing libraries. Retries: 10 tries, equal-jitter backoff 10 s to 3 h. 4xx except 408/429 stops at once. A per-host circuit breaker (5 failures, 120 s) stops one dead endpoint from filling the queue. Failed jobs land in `failed_jobs` (the DLQ); admin replays from the panel.
- Horizon pools: `core` (outbox, mail, documents) and `webhooks` are separate, so slow receivers cannot starve order mail.

## Options not taken

Kafka or SQS plus Debezium CDC: right for many consumers; here one app consumes its own events and Redis is already needed for cache and sessions.

Sources: https://www.standardwebhooks.com, https://microservices.io/patterns/data/transactional-outbox.html, https://laravel.com/docs/13.x/horizon.
