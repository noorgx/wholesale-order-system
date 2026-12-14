export type CatalogItem = {
    sku: string;
    name: string;
    description: string | null;
    category: string;
    unit: string;
    list_price_cents: number;
    price_cents: number;
    tax_rate_bps: number;
    available: number;
    volume_breaks: { min_qty: number; unit_cents: number }[];
};

export type OrderStatus =
    | 'pending_approval'
    | 'confirmed'
    | 'picking'
    | 'shipped'
    | 'completed'
    | 'cancelled';

export type OrderLine = {
    sku: string;
    name: string;
    qty: number;
    list_unit_cents: number;
    unit_cents: number;
    net_cents: number;
    tax_rate_bps: number;
    tax_cents: number;
    price_rule: string;
};

export type Invoice = {
    number: string;
    status: 'issued' | 'paid' | 'void';
    overdue: boolean;
    total_cents: number;
    currency: string;
    issued_on: string;
    due_on: string;
    paid_at: string | null;
    pdf_ready: boolean;
};

export type Order = {
    id: string;
    number: string;
    status: OrderStatus;
    version: number;
    po_number: string | null;
    notes: string | null;
    currency: string;
    subtotal_cents: number;
    discount_cents: number;
    tax_cents: number;
    total_cents: number;
    placed_at: string;
    shipped_at: string | null;
    cancelled_at: string | null;
    lines?: OrderLine[];
    invoice?: Invoice | null;
};

export type CursorPage<T> = {
    data: T[];
    links: { prev: string | null; next: string | null };
    meta: {
        next_cursor: string | null;
        prev_cursor: string | null;
        per_page: number;
    };
};
