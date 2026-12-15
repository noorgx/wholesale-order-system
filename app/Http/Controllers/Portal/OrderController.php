<?php

namespace App\Http\Controllers\Portal;

use App\Application\Ordering\ConcurrentUpdate;
use App\Application\Ordering\PlaceOrder;
use App\Application\Ordering\TransitionOrder;
use App\Application\Ordering\UnknownProducts;
use App\Domain\Inventory\InsufficientStock;
use App\Domain\Ordering\IllegalTransition;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PlaceOrderRequest;
use App\Http\Resources\V1\OrderResource;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function index(Request $request): Response
    {
        $orders = Order::query()->where('customer_id', $request->user()->customer_id)
            ->orderByDesc('id')->cursorPaginate(20);

        return Inertia::render('portal/Orders', ['orders' => OrderResource::collection($orders)]);
    }

    public function show(Order $order): Response
    {
        Gate::authorize('view', $order);
        $order->load(['lines', 'invoice', 'history']);

        return Inertia::render('portal/OrderShow', [
            // Encode through jsonSerialize so nested resources (lines, invoice) become plain arrays.
            // resolve() leaves them as resources, and Inertia then wraps each one in {"data": ...}.
            'order' => json_decode(json_encode(new OrderResource($order), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR),
            'history' => $order->history->map(fn ($h) => ['status' => $h->to_status, 'reason' => $h->reason, 'at' => $h->created_at->toIso8601String()])->all(),
            'canCancel' => Gate::allows('cancel', $order),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('portal/Cart');
    }

    /** Same use case as the API. The cart sends an Idempotency-Key, so a double click places one order. */
    public function store(PlaceOrderRequest $request, PlaceOrder $place): RedirectResponse
    {
        try {
            $order = $place->handle($request->toData());
        } catch (InsufficientStock $e) {
            return back()->withErrors(['lines' => 'Not enough stock: '.collect($e->shortages)->map(fn ($s, $sku) => "{$sku} (available {$s['available']})")->implode(', ')]);
        } catch (UnknownProducts $e) {
            return back()->withErrors(['lines' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Order {$order->number} placed"]);

        return to_route('portal.orders.show', $order);
    }

    public function cancel(Request $request, Order $order, TransitionOrder $transitions): RedirectResponse
    {
        Gate::authorize('cancel', $order);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255'], 'version' => ['required', 'integer']]);

        try {
            $transitions->cancel($order, $request->user()->id, $data['reason'], (int) $data['version']);
        } catch (ConcurrentUpdate|IllegalTransition $e) {
            return back()->withErrors(['order' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Order {$order->number} cancelled"]);

        return back();
    }
}
