# 2. Stock reservation with conditional UPDATE, not row locks or Redis counters

Date: 2026-12-14. Status: accepted.

## Context

Many buyers order the same SKU at the same moment. Selling a unit twice is the one bug a wholesaler will not forgive.

## Options

| Option                                                                                         | Oversell safe                    | Cost                                                            |
| ---------------------------------------------------------------------------------------------- | -------------------------------- | --------------------------------------------------------------- |
| Read stock, check in PHP, write                                                                | no (race between read and write) | none                                                            |
| `SELECT ... FOR UPDATE` per stock row                                                          | yes                              | holds row locks across the whole request; lock waits under load |
| Redis `DECRBY` counters                                                                        | yes in Redis                     | two sources of truth, needs reconciliation with MySQL           |
| **`UPDATE stock_levels SET reserved = reserved + q WHERE id = ? AND on_hand - reserved >= q`** | yes                              | one statement; affected rows = 0 means short                    |

## Decision

Conditional UPDATE inside the order transaction, plus:

- rows updated in ascending `stock_level_id` on every request, so two orders cannot deadlock on each other;
- `CHECK (reserved <= on_hand)` and `CHECK (... >= 0)` in MySQL as the last guard (a test proves the database rejects an oversell even when code skips the WHERE);
- every change writes a `stock_movements` ledger row; a test and `loadtest/check-oversell.sql` check the ledger sums to the stock levels.

Customer rows are locked (`FOR UPDATE`) only for the credit check, which serialises orders per customer, not per SKU.

## Consequences

k6 rush test: concurrent orders on one hot SKU, zero oversold units (README). Columns are signed integers with CHECKs, because MySQL unsigned subtraction overflows in report queries (found by a test on MySQL; SQLite would have hidden it).
