# 4. Idempotency keys on writes, optimistic locking on status changes

Date: 2026-12-14. Status: accepted.

## Decision

- `POST /api/v1/orders` and the portal cart require `Idempotency-Key` (IETF draft-ietf-httpapi-idempotency-key-header). The key is claimed with a unique insert on (user_id, key) before the use case runs.
    - same key, same body: the stored response is replayed with `Idempotent-Replayed: true`;
    - same key, other body: 422;
    - same key while the first request runs: 409 with Retry-After;
    - 409 (stock), 429 and 5xx free the key so the client can retry; keys expire after 24 h.
- The portal cart makes a new key whenever its content changes, so a double click or a retry after a timeout places one order.
- Order status changes send the `version` the client saw. `UPDATE orders ... WHERE id = ? AND version = ? AND status = ?`; 0 rows means someone else changed it: 409, no silent overwrite. Same rule in the admin panel and the API.

Source: https://datatracker.ietf.org/doc/draft-ietf-httpapi-idempotency-key-header/
