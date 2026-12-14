<?php

use App\Models\Customer;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * A small world: 2 warehouses, a Silver customer (5% off) with a buyer,
 * 3 products with stock, and one staff user per role.
 *
 * @return object{customer: Customer, buyer: User, tier: PriceTier, ham: Warehouse, muc: Warehouse, products: array<string, Product>, staff: array<string, User>}
 */
function world(int $creditLimit = 10_000_000): object
{
    test()->seed(RolesSeeder::class);

    $ham = Warehouse::create(['code' => 'HAM', 'name' => 'Hamburg']);
    $muc = Warehouse::create(['code' => 'MUC', 'name' => 'Munich']);
    $tier = PriceTier::create(['name' => 'Silver', 'discount_bps' => 500]);

    $customer = Customer::factory()->create(['price_tier_id' => $tier->id, 'default_warehouse_id' => $ham->id, 'credit_limit_cents' => $creditLimit, 'payment_terms_days' => 30]);
    $buyer = User::factory()->create(['customer_id' => $customer->id]);

    $products = [];
    foreach ([['BOLT-1', 1000, [50, 30]], ['TAPE-1', 450, [5, 0]], ['GLOVE-1', 2000, [0, 100]]] as [$sku, $price, [$h, $m]]) {
        $p = Product::factory()->create(['sku' => $sku, 'list_price_cents' => $price, 'tax_rate_bps' => 1900]);
        StockLevel::create(['product_id' => $p->id, 'warehouse_id' => $ham->id, 'on_hand' => $h, 'reorder_point' => 10]);
        StockLevel::create(['product_id' => $p->id, 'warehouse_id' => $muc->id, 'on_hand' => $m, 'reorder_point' => 10]);
        $products[$sku] = $p;
    }

    $staff = [];
    foreach (array_keys(RolesSeeder::MATRIX) as $role) {
        $staff[$role] = User::factory()->create()->assignRole($role);
    }

    return (object) compact('customer', 'buyer', 'tier', 'ham', 'muc', 'products', 'staff');
}

/** @param list<string> $abilities */
function actingWithToken(User $user, array $abilities = ['catalog:read', 'orders:read', 'orders:write', 'fulfilment', 'reports:read']): User
{
    Sanctum::actingAs($user, $abilities);

    return $user;
}

function stockOf(Product $product, Warehouse $warehouse): StockLevel
{
    return StockLevel::query()->where('product_id', $product->id)->where('warehouse_id', $warehouse->id)->firstOrFail();
}

/** @param array<string, int> $lines */
function orderBody(array $lines, ?string $po = 'PO-1'): array
{
    return ['lines' => collect($lines)->map(fn ($qty, $sku) => ['sku' => $sku, 'qty' => $qty])->values()->all(), 'po_number' => $po];
}
