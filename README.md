# Wholesale Order System: B2B ordering portal, back office and REST API for a distributor

Showcase project with demo data. Customer portal, staff back office and REST API.

- **Portal** (Inertia + Vue, shadcn-vue): catalog with the customer's tier and volume prices, cart, orders, invoices, API tokens.
- **Admin** (Filament 5): approve, pick, ship, cancel; customers and credit; products; stock receive and adjust; invoices; dead webhooks; KPI dashboard.
- **REST API** `/api/v1` (OpenAPI 3.1 in `contracts/openapi.json`, docs at `/docs/api`): catalog, orders, invoices, reports.
- **Stock** reserved at order time, never oversold; split across 2 warehouses when one is short.
- **Credit limits:** orders over the limit wait for sales approval, stock held 48 h.
- **Invoices:** gapless numbers per year, PDF made in a queue, stored on S3.
- **Webhooks** to the customer's ERP: signed (Standard Webhooks), retried, breaker, DLQ, replay.

![Admin KPIs: net sales 30 days, orders, waiting for approval, overdue receivables, 90-day chart](docs/screenshots/07-admin-dashboard.png)

## Results

Local Docker stack on one laptop (1 Octane container, MySQL 8.4, Valkey), k6, 60 s. Showcase numbers, not production.

| Scenario | Rate | p50 | p95 | Errors |
|---|---|---|---|---|
| Catalog with tier prices (`GET /products`) | 200 req/s | 8.3 ms | **25.6 ms** | 0 of 12,001 |
| Order rush on one SKU (`POST /orders`) | 50 req/s | 41.6 ms | **80.0 ms** | 0 unexpected |

Oversell check after the rush: 2,000 units available, 3,001 orders asked for about 6,000.

- 1,000 orders placed, exactly 2,000 units; 2,001 refused with 409 and per-SKU shortages.
- Every stock row at 0 available, none below; `loadtest/check-oversell.sql`: 0 over-reserved, ledger matches stock.

Tests: **143** Pest tests on MySQL 8.4 (domain, API, contract against the OpenAPI file, portal, admin actions, webhooks, reports), **93.6%** line coverage; Larastan level 7 clean; Trivy: 0 fixable high or critical in the image.

## What testing found

Not kept as a findings log. The order rush on one SKU found no oversell (see Results).

## How it works

| Concern | How |
|---|---|
| No oversell | `UPDATE stock_levels SET reserved = reserved + q WHERE on_hand - reserved >= q`, rows in id order (no deadlocks), MySQL CHECK as last guard, ledger of every move (ADR 2) |
| Double submits | `Idempotency-Key` on order POST: same key and body replays the first response, other body 422, in flight 409 (ADR 4) |
| Lost updates | `version` column; a stale screen gets 409, never overwrites (ADR 4) |
| Side effects | transactional outbox, relayed after commit, swept every 10 s; handlers idempotent (ADR 3) |
| Slow receivers | webhooks in their own Horizon pool; 10 tries, jittered backoff to 3 h; per-host breaker; `failed_jobs` as DLQ |
| Reports | `Cache::flexible` (fresh 60 s, stale 600 s, one refresh at a time); keys versioned, bumped on every order change |
| Errors | RFC 9457 problem details everywhere in the API, with `request_id` |
| Roles | admin, sales, warehouse, accounts (policies + permissions); buyers see only their company |
| Audit | order status history, stock ledger, audit log for credit and price changes |
| Domain | `app/Domain` is plain PHP; a Pest arch test fails the build if it imports Laravel |

Stack: Laravel 13, PHP 8.5, Octane on FrankenPHP, MySQL 8.4, Valkey 8 (Horizon queues, cache, sessions), Inertia 3 + Vue 3 + TypeScript + Tailwind 4, Filament 5, Sanctum, spatie/laravel-permission, dompdf, Scramble, Pest 5, Larastan level 7. AWS with Terraform: ECS Fargate, RDS, ElastiCache, S3, ALB, KMS, CloudWatch.

Contracts: `contracts/openapi.json`, `contracts/asyncapi.yaml` (webhooks). Operations: `docs/runbook.md`.

## Screenshots

Local Docker stack with demo data (5,500 orders, 2,000 products, 3,361 invoices).

<!-- gallery:screenshots:start -->
13 screenshots from local runs (showcase, not client data).

<table>
<tr><td width="50%" valign="top"><a href="docs/screenshots/01-catalog.png"><img src="docs/screenshots/01-catalog.png" alt="Portal catalog: the buyer's tier price vs list, volume breaks, live stock"></a><br><sub>Portal catalog: the buyer's tier price vs list, volume breaks, live stock</sub></td><td width="50%" valign="top"><a href="docs/screenshots/02-cart.png"><img src="docs/screenshots/02-cart.png" alt="Cart: volume price applied at 300 units, credit-limit note, PO number"></a><br><sub>Cart: volume price applied at 300 units, credit-limit note, PO number</sub></td></tr>
<tr><td width="50%" valign="top"><a href="docs/screenshots/03-orders.png"><img src="docs/screenshots/03-orders.png" alt="Orders for one company, newest first"></a><br><sub>Orders for one company, newest first</sub></td><td width="50%" valign="top"><a href="docs/screenshots/04-order-detail.png"><img src="docs/screenshots/04-order-detail.png" alt="Order detail: lines, invoice with PDF, status timeline (over credit limit, approved, picked, shipped)"></a><br><sub>Order detail: lines, invoice with PDF, status timeline (over credit limit, approved, picked, shipped)</sub></td></tr>
<tr><td width="50%" valign="top"><a href="docs/screenshots/05-invoices.png"><img src="docs/screenshots/05-invoices.png" alt="Invoices: gapless numbers per year, due dates, PDF"></a><br><sub>Invoices: gapless numbers per year, due dates, PDF</sub></td><td width="50%" valign="top"><a href="docs/screenshots/06-tokens.png"><img src="docs/screenshots/06-tokens.png" alt="API tokens with abilities, shown once"></a><br><sub>API tokens with abilities, shown once</sub></td></tr>
<tr><td width="50%" valign="top"><a href="docs/screenshots/07-admin-dashboard.png"><img src="docs/screenshots/07-admin-dashboard.png" alt="Admin KPIs: net sales 30 days, orders, waiting for approval, overdue receivables, 90-day chart"></a><br><sub>Admin KPIs: net sales 30 days, orders, waiting for approval, overdue receivables, 90-day chart</sub></td><td width="50%" valign="top"><a href="docs/screenshots/08-admin-orders.png"><img src="docs/screenshots/08-admin-orders.png" alt="Back-office orders with filters and badges"></a><br><sub>Back-office orders with filters and badges</sub></td></tr>
<tr><td width="50%" valign="top"><a href="docs/screenshots/09-admin-order-approve.png"><img src="docs/screenshots/09-admin-order-approve.png" alt="Sales approval: an order over the credit limit, Approve or Cancel"></a><br><sub>Sales approval: an order over the credit limit, Approve or Cancel</sub></td><td width="50%" valign="top"><a href="docs/screenshots/10-admin-customers.png"><img src="docs/screenshots/10-admin-customers.png" alt="Customers: tier and credit limit"></a><br><sub>Customers: tier and credit limit</sub></td></tr>
<tr><td width="50%" valign="top"><a href="docs/screenshots/11-admin-stock.png"><img src="docs/screenshots/11-admin-stock.png" alt="Stock per warehouse: on hand, reserved, available, receive and adjust"></a><br><sub>Stock per warehouse: on hand, reserved, available, receive and adjust</sub></td><td width="50%" valign="top"><a href="docs/screenshots/13-api-docs.png"><img src="docs/screenshots/13-api-docs.png" alt="API docs from the OpenAPI contract"></a><br><sub>API docs from the OpenAPI contract</sub></td></tr>
<tr><td width="50%" valign="top"><a href="docs/screenshots/15-mailpit.png"><img src="docs/screenshots/15-mailpit.png" alt="Order email (Mailpit)"></a><br><sub>Order email (Mailpit)</sub></td></tr>
</table>
<!-- gallery:screenshots:end -->

## Architecture

Diagrams are also in draw.io and SVG in `docs/diagrams`.

<!-- gallery:architecture:start -->
Nine draw.io diagrams; source in `docs/diagrams/architecture.drawio`. Click for full size.

<table>
<tr><td width="33%" valign="top"><a href="docs/diagrams/1-context.png"><img src="docs/diagrams/1-context.png" alt="1. System context"></a><br><sub>1. System context</sub></td><td width="33%" valign="top"><a href="docs/diagrams/2-containers.png"><img src="docs/diagrams/2-containers.png" alt="2. Containers"></a><br><sub>2. Containers</sub></td><td width="33%" valign="top"><a href="docs/diagrams/3-deployment.png"><img src="docs/diagrams/3-deployment.png" alt="3. Deployment (AWS)"></a><br><sub>3. Deployment (AWS)</sub></td></tr>
<tr><td width="33%" valign="top"><a href="docs/diagrams/4-data-flow.png"><img src="docs/diagrams/4-data-flow.png" alt="4. Data flow"></a><br><sub>4. Data flow</sub></td><td width="33%" valign="top"><a href="docs/diagrams/5-sequence.png"><img src="docs/diagrams/5-sequence.png" alt="5. Sequence"></a><br><sub>5. Sequence</sub></td><td width="33%" valign="top"><a href="docs/diagrams/6-use-cases.png"><img src="docs/diagrams/6-use-cases.png" alt="6. Use cases"></a><br><sub>6. Use cases</sub></td></tr>
<tr><td width="33%" valign="top"><a href="docs/diagrams/7-modules.png"><img src="docs/diagrams/7-modules.png" alt="7. Modules"></a><br><sub>7. Modules</sub></td><td width="33%" valign="top"><a href="docs/diagrams/8-data-model.png"><img src="docs/diagrams/8-data-model.png" alt="8. ERD"></a><br><sub>8. ERD</sub></td><td width="33%" valign="top"><a href="docs/diagrams/9-state-machines.png"><img src="docs/diagrams/9-state-machines.png" alt="9. State machines"></a><br><sub>9. State machines</sub></td></tr>
</table>
<!-- gallery:architecture:end -->

## Run it

```bash
cp .env.example .env            # set APP_KEY (php artisan key:generate) and DEMO_PASSWORD
docker compose up -d
docker compose run --rm app php artisan migrate --seed --force
docker compose run --rm app php artisan demo:history --orders=500
```

- Portal: http://localhost:8000 (buyer1@customer.test)
- Admin: http://localhost:8000/admin (admin@, sales@, warehouse@, accounts@demo.test)
- API docs: http://localhost:8000/docs/api, Horizon: /horizon, mail: http://localhost:8025
- Metrics: `docker compose --profile obs up -d`, Grafana on :3000

Tests run in the tooling image (PHP 8.5, Composer, Node) against compose MySQL and Valkey:

```bash
docker build -t wos-dev -f docker/dev.Dockerfile docker
docker run --rm --network wholesale_default -v "$PWD:/app" -e DB_HOST=mysql -e DB_USERNAME=root -e DB_PASSWORD=root -e REDIS_HOST=redis wos-dev \
  sh -c "composer install && php artisan test"
```

CI runs Pint, Larastan, the contract diff, Pest with an 80% coverage gate, vue-tsc, lint, `terraform validate`, Trivy on the image and the config.

## Cloud version

`deploy/terraform` (AWS eu-central-1): VPC with public, private and data subnets in 2 AZs; ECS Fargate (web, worker, scheduler) behind an ALB with TLS 1.3; RDS MySQL Multi-AZ; ElastiCache Valkey with TLS and auth; private S3 with a KMS key; Secrets Manager; alarms tied to SLOs. Steps and rollback: `docs/runbook.md`.

Cost estimate (my numbers from AWS list prices, not a quote): about 350 USD a month for the defaults. Details in ADR 6.

## Decisions

<!-- gallery:decisions:start -->
- [1. Laravel modular monolith with a pure domain layer](docs/adr/0001-laravel-modular-monolith.md)
- [2. Stock reservation with conditional UPDATE, not row locks or Redis counters](docs/adr/0002-stock-reservation.md)
- [3. Transactional outbox, Horizon queues, Standard Webhooks](docs/adr/0003-outbox-and-webhooks.md)
- [4. Idempotency keys on writes, optimistic locking on status changes](docs/adr/0004-idempotency-and-optimistic-locking.md)
- [5. UI: official Laravel Vue starter kit for the portal, Filament for staff](docs/adr/0005-ui-stack.md)
- [6. Octane on FrankenPHP, AWS ECS Fargate, RDS MySQL, ElastiCache Valkey](docs/adr/0006-runtime-and-hosting.md)
<!-- gallery:decisions:end -->

## Limits

- Demo data only; load numbers are from one laptop and are showcase numbers, not production.
- The AWS stack is Terraform only; the cost figure is an estimate, not a quote.
