<x-mail::message>
# Order {{ $order->number }} received

@if ($order->status === \App\Domain\Ordering\OrderStatus::PendingApproval)
Your order is above your credit limit, so a sales rep will review it within 48 hours. The stock is held for you until then.
@else
Your order is confirmed. Stock is reserved and the warehouse will pick it.
@endif

<x-mail::table>
| SKU | Item | Qty | Unit | Net |
|:----|:-----|----:|-----:|----:|
@foreach ($order->lines as $line)
| {{ $line->sku }} | {{ $line->name }} | {{ $line->qty }} | {{ \App\Support\Format::money($line->unit_cents) }} | {{ \App\Support\Format::money($line->net_cents) }} |
@endforeach
</x-mail::table>

**Total incl. tax: {{ \App\Support\Format::money($order->total_cents) }}**

<x-mail::button :url="url('/orders/'.$order->public_id)">
View order
</x-mail::button>
</x-mail::message>
