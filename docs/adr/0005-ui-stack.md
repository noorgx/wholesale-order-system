# 5. UI: official Laravel Vue starter kit for the portal, Filament for staff

Date: 2026-12-14. Status: accepted.

## Decision

- Customer portal: Laravel's official Vue starter kit (Inertia 3, Vue 3, TypeScript, Tailwind 4, shadcn-vue, Fortify auth with 2FA and passkeys). Registration is off: staff create customers and invite buyers.
- Staff back office: Filament 5 panel (orders with approve, pick, ship, cancel actions; customers; products; stock receive and adjust; invoices; webhook deliveries; KPI, sales chart and low-stock widgets).
- Both call the same Application use cases as the REST API.

## Why

Proven kits instead of custom UI: the portal looks like every modern Laravel app, Filament gives tables, filters and actions with role checks for little code.
