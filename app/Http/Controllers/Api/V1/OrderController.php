<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Ordering\PlaceOrder;
use App\Application\Ordering\TransitionOrder;
use App\Domain\Ordering\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PlaceOrderRequest;
use App\Http\Resources\V1\OrderResource;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    /**
     * List your orders.
     *
     * Customers see their own orders; staff see all. Newest first, cursor paginated.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['nullable', Rule::enum(OrderStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $user = $request->user();

        $orders = Order::query()
            ->when($user?->customer_id !== null, fn ($q) => $q->where('customer_id', $user?->customer_id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->value()))
            ->orderByDesc('id')
            ->cursorPaginate($request->integer('per_page', 25));

        return OrderResource::collection($orders);
    }

    /**
     * Place an order.
     *
     * Prices come from your tier; stock is reserved at once. Requires an `Idempotency-Key` header:
     * a retry with the same key and body returns the first response. 409 with `shortages` when stock is short.
     * Status is `confirmed`, or `pending_approval` when the order goes over your credit limit.
     */
    public function store(PlaceOrderRequest $request, PlaceOrder $placeOrder): JsonResponse
    {
        $order = $placeOrder->handle($request->toData());

        return (new OrderResource($order->load('lines')))->response()->setStatusCode(201)
            ->header('Location', url('/api/v1/orders/'.$order->public_id));
    }

    /** Get one order. */
    public function show(Order $order): OrderResource
    {
        Gate::authorize('view', $order);

        return new OrderResource($order->load('lines', 'invoice'));
    }

    /**
     * Cancel an order.
     *
     * Allowed until it ships. Customers may cancel only before picking starts. Send the `version` you last saw:
     * 409 if the order changed since.
     */
    public function cancel(Request $request, Order $order, TransitionOrder $transitions): OrderResource
    {
        Gate::authorize('cancel', $order);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255'], 'version' => ['required', 'integer']]);

        return new OrderResource($transitions->cancel($order, $request->user()?->id, $data['reason'], (int) $data['version'])->load('lines'));
    }

    /**
     * Move an order through fulfilment (staff).
     *
     * `action` is one of approve, pick, ship. Ship deducts stock and issues the invoice.
     */
    public function transition(Request $request, Order $order, TransitionOrder $transitions): OrderResource
    {
        $data = $request->validate(['action' => ['required', Rule::in(['approve', 'pick', 'ship'])], 'version' => ['required', 'integer']]);
        Gate::authorize($data['action'], $order);
        $userId = $request->user()?->id;
        $version = (int) $data['version'];

        $order = match ((string) $data['action']) {
            'approve' => $transitions->approve($order, $userId, $version),
            'pick' => $transitions->startPicking($order, $userId, $version),
            'ship' => $transitions->ship($order, $userId, $version),
            default => abort(422, 'Unknown action'),
        };

        return new OrderResource($order->load('lines', 'invoice'));
    }
}
