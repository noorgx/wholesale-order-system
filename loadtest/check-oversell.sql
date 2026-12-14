-- Run after a load test. Every row must be 0.
SELECT 'levels over-reserved' AS check_name, COUNT(*) AS bad FROM stock_levels WHERE reserved > on_hand
UNION ALL
SELECT 'reserved differs from open allocations', COUNT(*) FROM (
  SELECT sl.id, sl.reserved, COALESCE(SUM(a.qty), 0) AS held
  FROM stock_levels sl
  LEFT JOIN order_allocations a ON a.stock_level_id = sl.id
  LEFT JOIN order_lines l ON l.id = a.order_line_id
  LEFT JOIN orders o ON o.id = l.order_id AND o.status IN ('pending_approval', 'confirmed', 'picking')
  WHERE o.id IS NOT NULL OR a.id IS NULL
  GROUP BY sl.id, sl.reserved
  HAVING sl.reserved <> held
) x
UNION ALL
SELECT 'ledger differs from reserved', COUNT(*) FROM (
  SELECT sl.id FROM stock_levels sl
  JOIN stock_movements m ON m.product_id = sl.product_id AND m.warehouse_id = sl.warehouse_id
  GROUP BY sl.id, sl.reserved HAVING SUM(m.reserved_delta) <> sl.reserved
) y;
