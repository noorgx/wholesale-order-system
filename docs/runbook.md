# Runbook

## SLOs

- API and portal: 99.9% of requests succeed (non-5xx) per 30 days; p95 under 300 ms.
- Webhooks: 99% delivered within 15 minutes of the event.
- Alarms (deploy/terraform/monitoring.tf): 5xx rate over 0.1%, p95 over 300 ms, unhealthy web targets, RDS CPU over 80%, Valkey memory over 80%, any dead webhook.

## Where to look

| What                            | Where                                                               |
| ------------------------------- | ------------------------------------------------------------------- |
| Queues, failed jobs, throughput | `/horizon` (admin role)                                             |
| Dead webhooks, replay           | Admin panel, System, Webhook deliveries                             |
| Metrics                         | `/prometheus` (allowed IPs), Grafana dashboard "Wholesale orders"   |
| Logs                            | CloudWatch `/ecs/wholesale-prod`, JSON, every line has `request_id` |
| One request end to end          | Search logs for the `X-Request-Id` the client got back              |

## Common cases

**Outbox not relayed** (`wholesale_outbox_undispatched` above 0 for minutes)

1. Horizon status: `php artisan horizon:status`. If paused or stopped, restart the worker service.
2. Scheduler running? It re-dispatches every 10 s. Check the scheduler service logs for `outbox:relay`.
3. Valkey reachable and not full (noeviction refuses writes when full).

**Dead webhooks**

1. Open Webhook deliveries, filter Dead, read `last_http_status` and `last_error`.
2. 4xx: the customer rejects the payload; contact them, then Replay.
3. Timeouts or 5xx for one host: their endpoint is down; the breaker already stops calls for 120 s at a time. Replay once they confirm.

**409 "Not enough stock" complaints**
Expected when stock is short. Check `stock_levels` for the SKU (available = on_hand - reserved) and `stock_movements` for who reserved it. Held orders free their stock after `WHOLESALE_HOLD_HOURS` (default 48).

**Stock looks wrong**
Run `loadtest/check-oversell.sql`. Every row must be 0. The ledger (`stock_movements`) is append-only: fix with an Adjust in the admin panel, never a direct UPDATE.

**Invoice PDF missing**
Downloading it queues `GenerateInvoicePdf` again (unique per invoice). Check the `documents` queue in Horizon.

## Deploy

1. CI green on main (tests on MySQL, Larastan, contract diff, Trivy).
2. Build and push the image to ECR with a version tag.
3. Run migrations as a one-off task (`terraform output migrate_command`). Migrations are expand, then contract: a column is added and backfilled in one release, old code removed in the next.
4. Update `image` in tfvars, `terraform apply`. ECS rolls tasks; the deployment circuit breaker rolls back if new tasks fail health checks (`/up`).
5. Octane and Horizon restart with the new tasks; Horizon finishes running jobs on SIGTERM (stopTimeout 60 s).

## Restore

RDS automated backups, 14 days, point in time. Restore to a new instance, point `DB_HOST` at it, redeploy. S3 bucket is versioned.
