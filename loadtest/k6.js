// Two scenarios against the running stack:
//  browse: buyers page through the catalog (reads, cached tier prices)
//  rush:   many buyers order the same hot SKU at once (writes, stock contention)
// After the run, scripts/check-oversell.sql proves reserved never exceeded on hand.
//
// k6 run -e BASE=http://localhost:8000 -e TOKENS=loadtest/tokens.txt loadtest/k6.js
import http from 'k6/http';
import { check } from 'k6';
import { Counter } from 'k6/metrics';
import { SharedArray } from 'k6/data';
import exec from 'k6/execution';

const BASE = __ENV.BASE || 'http://localhost:8000';
const HOT_SKU = __ENV.HOT_SKU || 'FAS-00005';
const tokens = new SharedArray('tokens', () =>
    open(__ENV.TOKENS || './tokens.txt')
        .split('\n')
        .filter(Boolean),
);

const placed = new Counter('orders_placed');
const shortRejected = new Counter('orders_rejected_short');
const unexpected = new Counter('unexpected_status');

export const options = {
    scenarios: {
        browse: {
            executor: 'constant-arrival-rate',
            rate: Number(__ENV.BROWSE_RPS || 200),
            timeUnit: '1s',
            duration: __ENV.DURATION || '60s',
            preAllocatedVUs: 100,
            maxVUs: 400,
            exec: 'browse',
        },
        rush: {
            executor: 'constant-arrival-rate',
            rate: Number(__ENV.ORDER_RPS || 50),
            timeUnit: '1s',
            duration: __ENV.DURATION || '60s',
            preAllocatedVUs: 100,
            maxVUs: 400,
            exec: 'rush',
        },
    },
    thresholds: {
        'http_req_failed{scenario:browse}': ['rate<0.01'],
        'http_req_duration{scenario:browse}': ['p(95)<150'],
        'http_req_duration{scenario:rush}': ['p(95)<400'],
        unexpected_status: ['count==0'],
    },
};

function headers(extra = {}) {
    const t = tokens[exec.vu.idInTest % tokens.length];
    return {
        headers: Object.assign(
            { Authorization: `Bearer ${t}`, Accept: 'application/json' },
            extra,
        ),
    };
}

export function browse() {
    const q = ['', 'Hex', 'Carton', 'Gloves', 'Cable'][
        exec.scenario.iterationInTest % 5
    ];
    const res = http.get(
        `${BASE}/api/v1/products?per_page=24&q=${q}`,
        Object.assign(headers(), { tags: { name: 'GET /products' } }),
    );
    check(res, { 'catalog 200': (r) => r.status === 200 });
}

export function rush() {
    const key = `k6-${exec.scenario.iterationInTest}-${Date.now()}`;
    const body = JSON.stringify({
        lines: [{ sku: HOT_SKU, qty: 1 + (exec.scenario.iterationInTest % 3) }],
        po_number: 'K6',
    });
    const res = http.post(
        `${BASE}/api/v1/orders`,
        body,
        Object.assign(
            headers({
                'Content-Type': 'application/json',
                'Idempotency-Key': key,
            }),
            { tags: { name: 'POST /orders' } },
        ),
    );
    if (res.status === 201) placed.add(1);
    else if (res.status === 409) shortRejected.add(1);
    else unexpected.add(1, { status: String(res.status) });
}
