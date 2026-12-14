<?php

namespace App\Console\Commands;

use App\Application\Inventory\StockService;
use App\Application\Ordering\PlaceOrder;
use App\Application\Ordering\PlaceOrderData;
use App\Application\Ordering\PlaceOrderLine;
use App\Application\Ordering\TransitionOrder;
use App\Domain\Inventory\InsufficientStock;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OutboxMessage;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Builds order history through the real use cases, so every row went through
 * pricing, reservation, the state machine and invoicing. Dates are spread back.
 */
class DemoHistory extends Command
{
    protected $signature = 'demo:history {--orders=500} {--days=90}';

    protected $description = 'Place and progress demo orders through the real use cases';

    public function handle(PlaceOrder $place, TransitionOrder $move, StockService $stock): int
    {
        Mail::fake();
        Bus::fake();
        mt_srand(7);

        $staff = User::query()->where('email', 'admin@demo.test')->firstOrFail();
        $buyers = User::query()->whereNotNull('customer_id')->get();
        $skus = Product::query()->where('active', true)->pluck('sku')->all();
        $total = (int) $this->option('orders');
        $days = (int) $this->option('days');

        // Plenty of stock so history is not limited by it.
        StockLevel::query()->each(fn (StockLevel $l) => $stock->receive($l->id, 20_000, $staff->id, 'Demo opening stock'));

        $bar = $this->output->createProgressBar($total);
        for ($i = 0; $i < $total; $i++) {
            $buyer = $buyers[mt_rand(0, $buyers->count() - 1)];
            $lines = [];
            foreach ((array) array_rand(array_flip($skus), mt_rand(1, 6)) as $sku) {
                $lines[] = new PlaceOrderLine((string) $sku, mt_rand(1, 10) === 1 ? mt_rand(50, 300) : mt_rand(1, 40));
            }
            try {
                $order = $place->handle(new PlaceOrderData((int) $buyer->customer_id, $buyer->id, $lines, 'PO-'.mt_rand(10000, 99999)));
            } catch (InsufficientStock) {
                continue;
            }

            $placedAt = now()->subDays($days - (int) floor($i * $days / $total))->setTime(mt_rand(7, 18), mt_rand(0, 59));
            $roll = mt_rand(1, 100);
            if ($order->status->value === 'pending_approval') {
                $roll > 30 ? $move->approve($order, $staff->id) : null;
            }
            $order->refresh();
            if ($order->status->value === 'confirmed' && $placedAt->lt(now()->subDays(2))) {
                if ($roll <= 4) {
                    $move->cancel($order, $staff->id, 'Customer request');
                } else {
                    $move->startPicking($order, $staff->id);
                    $move->ship($order->refresh(), $staff->id);
                    $invoice = Invoice::query()->where('order_id', $order->id)->firstOrFail();
                    $issued = $placedAt->addDay();
                    $invoice->forceFill(['issued_on' => $issued, 'due_on' => $issued->addDays($order->customer->payment_terms_days)])->save();
                    if ($invoice->due_on->lt(now()) && $roll <= 85) {
                        $move->markPaid($invoice, $staff->id);
                    }
                }
            }
            DB::table('orders')->where('id', $order->id)->update(['placed_at' => $placedAt, 'created_at' => $placedAt]);
            $bar->advance();
        }
        $bar->finish();
        // History is not news: nobody gets mail or webhooks for it. PDFs are made on first download.
        OutboxMessage::query()->whereNull('dispatched_at')->update(['dispatched_at' => now()]);
        $this->newLine();
        $this->info(Order::query()->count().' orders, '.Invoice::query()->count().' invoices, '.Customer::query()->count().' customers');

        return self::SUCCESS;
    }
}
