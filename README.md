# Wholesale Order System

B2B ordering for a distributor: customer portal, staff back office, REST API. Showcase project with demo data.

- **Portal** (Inertia + Vue, shadcn-vue): catalog with the customer's tier and volume prices, cart, orders, invoices, API tokens
- **Admin** (Filament 5): approve, pick, ship, cancel; customers and credit; products; stock receive and adjust; invoices; dead webhooks; KPI dashboard
- **REST API** `/api/v1` (OpenAPI 3.1 in `contracts/openapi.json`, docs at `/docs/api`): catalog, orders, invoices, reports
- **Stock** reserved at order time, never oversold; split across 2 warehouses when one is short
- **Credit limits**: orders over the limit wait for sales approval, stock held 48 h
- **Invoices**: gapless numbers per year, PDF made in a queue, stored on S3
- **Webhooks** to the customer's ERP: signed (Standard Webhooks), retried, breaker, DLQ, replay

![Containers](docs/diagrams/02-containers.png)

## Screenshots

Local Docker stack with demo data (5,500 orders, 2,000 products, 3,361 invoices).

|                                                                                                                                                                |                                                                                                                               |
| -------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| ![Catalog](docs/screenshots/01-catalog.png) **Portal catalog:** the buyer's tier price vs list, volume breaks, live stock                                      | ![Cart](docs/screenshots/02-cart.png) **Cart:** volume price applied at 300 units, credit-limit note, PO number               |
| ![Order](docs/screenshots/04-order-detail.png) **Order detail:** lines, invoice with PDF, status timeline (over credit limit, approved, picked, shipped)       | ![Invoices](docs/screenshots/05-invoices.png) **Invoices:** gapless numbers per year, due dates, PDF                          |
| ![Orders](docs/screenshots/03-orders.png) **Orders** for one company, newest first                                                                             | ![Tokens](docs/screenshots/06-tokens.png) **API tokens** with abilities, shown once                                           |
| ![Admin dashboard](docs/screenshots/07-admin-dashboard.png) **Admin KPIs:** net sales 30 days, orders, waiting for approval, overdue receivables, 90-day chart | ![Approve](docs/screenshots/09-admin-order-approve.png) **Sales approval:** an order over the credit limit, Approve or Cancel |
| ![Admin orders](docs/screenshots/08-admin-orders.png) **Back-office orders** with filters and badges                                                           | ![Stock](docs/screenshots/11-admin-stock.png) **Stock per warehouse:** on hand, reserved, available, receive and adjust       |
| ![Customers](docs/screenshots/10-admin-customers.png) **Customers:** tier and credit limit                                                                     | ![Email](docs/screenshots/15-mailpit.png) **Order email** (Mailpit)                                                           |
| ![API docs](docs/screenshots/13-api-docs.png) **API docs** from the OpenAPI contract                                                                           |                                                                                                                               |

## Stack

Laravel 13, PHP 8.5, Octane on FrankenPHP, MySQL 8.4, Valkey 8 (Horizon queues, cache, sessions), Inertia 3 + Vue 3 + TypeScript + Tailwind 4, Filament 5, Sanctum, spatie/laravel-permission, dompdf, Scramble, Pest 5, Larastan level 7. AWS with Terraform: ECS Fargate, RDS, ElastiCache, S3, ALB, KMS, CloudWatch.

## How it works

| Concern        | How                                                                                                                                                                       |
| -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| No oversell    | `UPDATE stock_levels SET reserved = reserved + q WHERE on_hand - reserved >= q`, rows in id order (no deadlocks), MySQL CHECK as last guard, ledger of every move (ADR 2) |
| Double submits | `Idempotency-Key` on order POST: same key and body replays the first response, other body 422, in flight 409 (ADR 4)                                                      |
| Lost updates   | `version` column; a stale screen gets 409, never overwrites (ADR 4)                                                                                                       |
| Side effects   | transactional outbox, relayed after commit, swept every 10 s; handlers idempotent (ADR 3)                                                                                 |
| Slow receivers | webhooks in their own Horizon pool; 10 tries, jittered backoff to 3 h; per-host breaker; `failed_jobs` as DLQ                                                             |
| Reports        | `Cache::flexible` (fresh 60 s, stale 600 s, one refresh at a time); keys versioned, bumped on every order change                                                          |
| Errors         | RFC 9457 problem details everywhere in the API, with `request_id`                                                                                                         |
| Roles          | admin, sales, warehouse, accounts (policies + permissions); buyers see only their company                                                                                 |
| Audit          | order status history, stock ledger, audit log for credit and price changes                                                                                                |
| Domain         | `app/Domain` is plain PHP; a Pest arch test fails the build if it imports Laravel                                                                                         |

## Numbers

Local Docker stack on one laptop (1 Octane container, MySQL 8.4, Valkey), k6, 60 s. Showcase numbers, not production.

| Scenario                                   | Rate      | p50     | p95     | Errors       |
| ------------------------------------------ | --------- | ------- | ------- | ------------ |
| Catalog with tier prices (`GET /products`) | 200 req/s | 8.3 ms  | 25.6 ms | 0 of 12,001  |
| Order rush on one SKU (`POST /orders`)     | 50 req/s  | 41.6 ms | 80.0 ms | 0 unexpected |

Oversell check after the rush: 2,000 units available, 3,001 orders asked for about 6,000.

- 1,000 orders placed, exactly 2,000 units; 2,001 refused with 409 and per-SKU shortages
- every stock row at 0 available, none below; `loadtest/check-oversell.sql`: 0 over-reserved, ledger matches stock

Tests: 143 Pest tests on MySQL 8.4 (domain, API, contract against the OpenAPI file, portal, admin actions, webhooks, reports), 93.6% line coverage; Larastan level 7 clean; Trivy: 0 fixable high or critical in the image.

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

## Deploy

`deploy/terraform` (AWS eu-central-1): VPC with public, private and data subnets in 2 AZs; ECS Fargate (web, worker, scheduler) behind an ALB with TLS 1.3; RDS MySQL Multi-AZ; ElastiCache Valkey with TLS and auth; private S3 with a KMS key; Secrets Manager; alarms tied to SLOs. Steps and rollback: `docs/runbook.md`.

Cost estimate (my numbers from AWS list prices, not a quote): about 350 USD a month for the defaults. Details in ADR 6.

## Docs

- Diagrams (draw.io, PNG, SVG): `docs/diagrams`: context, containers, AWS deployment, data flow, sequence with failure path, use cases, modules, ERD, state machines
- Decisions: `docs/adr/0001` to `0006`
- Contracts: `contracts/openapi.json`, `contracts/asyncapi.yaml` (webhooks)
- Operations: `docs/runbook.md`
