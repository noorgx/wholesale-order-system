# 1. Laravel modular monolith with a pure domain layer

Date: 2026-12-14. Status: accepted.

## Context

Wholesale ordering: catalog, pricing, stock, orders, invoices, a customer portal, a staff back office and a REST API. One team, one database, strong consistency between stock and orders.

## Options

- Microservices (orders, inventory, billing). Needs sagas for every order; stock and order would be eventually consistent. Too much for the load (see README numbers).
- Plain Laravel MVC, logic in controllers and models. Fast to start; pricing and allocation rules end up spread over controllers, Filament pages and jobs.
- **Modular monolith**: `app/Domain` (plain PHP: pricing, allocation, state machine, credit, signing), `app/Application` (use cases), adapters (HTTP, Filament, jobs, Eloquent).

## Decision

Modular monolith. Domain code imports nothing from Laravel; a Pest arch test (`tests/Unit/ArchTest.php`) fails the build if it does. The portal, the API and the admin panel all call the same use cases (`PlaceOrder`, `TransitionOrder`), so a rule changes in one place.

## Consequences

- One deploy, one transaction for "reserve stock + create order + outbox row".
- Splitting later is possible along the Application folders; the outbox already carries versioned events (`order.v1`, `invoice.v1`).

Sources: Laravel 13 docs (https://laravel.com/docs/13.x), Pest arch testing (https://pestphp.com/docs/arch-testing).
