@php use App\Support\Format; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $invoice->number }}</title>
<style>
    @page { margin: 28mm 18mm 22mm 18mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9.5pt; color: #1f2937; }
    h1 { font-size: 18pt; margin: 0 0 2mm 0; }
    .muted { color: #6b7280; }
    .row { width: 100%; }
    .row td { vertical-align: top; }
    table.lines { width: 100%; border-collapse: collapse; margin-top: 8mm; }
    table.lines th { text-align: left; border-bottom: 1.5px solid #111827; padding: 2mm 1mm; font-size: 8.5pt; }
    table.lines td { border-bottom: 0.5px solid #e5e7eb; padding: 1.6mm 1mm; }
    .num { text-align: right; white-space: nowrap; }
    table.totals { margin-top: 5mm; margin-left: auto; width: 45%; border-collapse: collapse; }
    table.totals td { padding: 1.2mm 1mm; }
    table.totals tr.grand td { border-top: 1.5px solid #111827; font-weight: bold; font-size: 11pt; }
    footer { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 7.5pt; color: #6b7280; }
</style>
</head>
<body>
<table class="row">
    <tr>
        <td>
            <strong>{{ $seller['name'] }}</strong><br>
            {!! nl2br(e($seller['address'])) !!}<br>
            VAT {{ $seller['vat'] }}
        </td>
        <td class="num">
            <h1>Invoice</h1>
            <span class="muted">Number</span> {{ $invoice->number }}<br>
            <span class="muted">Issued</span> {{ $invoice->issued_on->format('d M Y') }}<br>
            <span class="muted">Due</span> {{ $invoice->due_on->format('d M Y') }}<br>
            <span class="muted">Order</span> {{ $order->number }}@if($order->po_number) / PO {{ $order->po_number }}@endif
        </td>
    </tr>
</table>

<p style="margin-top: 10mm">
    <span class="muted">Bill to</span><br>
    <strong>{{ $customer->name }}</strong><br>
    {!! nl2br(e($customer->billing_address)) !!}
    @if($customer->vat_number)<br>VAT {{ $customer->vat_number }}@endif
</p>

<table class="lines">
    <thead>
    <tr><th>SKU</th><th>Description</th><th class="num">Qty</th><th class="num">Unit</th><th class="num">Tax</th><th class="num">Net</th></tr>
    </thead>
    <tbody>
    @foreach ($order->lines as $line)
        <tr>
            <td>{{ $line->sku }}</td>
            <td>{{ $line->name }}</td>
            <td class="num">{{ $line->qty }}</td>
            <td class="num">{{ Format::money($line->unit_cents) }}</td>
            <td class="num">{{ Format::bps($line->tax_rate_bps) }}</td>
            <td class="num">{{ Format::money($line->net_cents) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="totals">
    <tr><td>Net</td><td class="num">{{ Format::money($order->subtotal_cents) }}</td></tr>
    @if($order->discount_cents > 0)
        <tr><td class="muted">Incl. discount</td><td class="num muted">{{ Format::money($order->discount_cents) }}</td></tr>
    @endif
    <tr><td>Tax</td><td class="num">{{ Format::money($order->tax_cents) }}</td></tr>
    <tr class="grand"><td>Total</td><td class="num">{{ Format::money($order->total_cents) }}</td></tr>
</table>

<p style="margin-top: 10mm">Please pay within {{ $customer->payment_terms_days }} days to IBAN {{ $seller['iban'] }}, reference {{ $invoice->number }}.</p>

<footer>{{ $seller['name'] }} · {{ $invoice->number }} · Showcase project, demo data</footer>
</body>
</html>
