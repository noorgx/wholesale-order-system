<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\User;
use App\Models\VolumeBreak;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Demo data: 2 warehouses, 3 tiers, products with volume breaks, customers with buyers,
 * one user per staff role. DEMO_PRODUCTS and DEMO_CUSTOMERS scale it for load tests.
 * Logins: admin@, sales@, warehouse@, accounts@demo.test and buyerN@customer.test; password from DEMO_PASSWORD.
 */
class DemoSeeder extends Seeder
{
    private const CATEGORIES = [
        'Fasteners' => ['Hex bolt M8', 'Wood screw 4x40', 'Washer M10', 'Anchor plug 8 mm', 'Threaded rod M12'],
        'Packaging' => ['Carton 40x30x30', 'Stretch film 500 mm', 'Packing tape 50 m', 'Pallet wrap clear', 'Bubble roll 1 m'],
        'Cleaning' => ['Floor cleaner 10 L', 'Hand soap 5 L', 'Microfibre cloth', 'Degreaser 5 L', 'Paper towel roll'],
        'Safety' => ['Nitrile gloves L', 'Safety glasses clear', 'Hi-vis vest', 'Ear plugs (200)', 'First aid kit'],
        'Electrical' => ['Cable tie 300 mm', 'Insulation tape', 'LED tube 120 cm', 'Junction box IP65', 'Cable 3x1.5 mm 100 m'],
    ];

    public function run(): void
    {
        $password = Hash::make((string) (config('wholesale.demo.password') ?? 'change-me-'.bin2hex(random_bytes(4))));
        $productCount = (int) config('wholesale.demo.products');
        $customerCount = (int) config('wholesale.demo.customers');
        mt_srand(42);

        $warehouses = [Warehouse::create(['code' => 'HAM', 'name' => 'Hamburg']), Warehouse::create(['code' => 'MUC', 'name' => 'Munich'])];
        $tiers = [
            PriceTier::create(['name' => 'Standard', 'discount_bps' => 0]),
            PriceTier::create(['name' => 'Silver', 'discount_bps' => 500]),
            PriceTier::create(['name' => 'Gold', 'discount_bps' => 1200]),
        ];

        $now = now();
        $products = [];
        for ($i = 1; $i <= $productCount; $i++) {
            $category = array_keys(self::CATEGORIES)[$i % 5];
            $base = self::CATEGORIES[$category][intdiv($i, 5) % 5];
            $products[] = [
                'sku' => sprintf('%s-%05d', strtoupper(substr($category, 0, 3)), $i),
                'name' => $base.($i > 25 ? ' v'.intdiv($i, 25) : ''),
                'description' => "{$base}. Sold per unit, ships from Hamburg or Munich.",
                'category' => $category,
                'unit' => 'each',
                'list_price_cents' => mt_rand(80, 25_000),
                'tax_rate_bps' => 1900,
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($products, 1000) as $chunk) {
            Product::insert($chunk);
        }

        $levels = [];
        $breaks = [];
        foreach (Product::query()->select(['id', 'list_price_cents'])->cursor() as $p) {
            foreach ($warehouses as $w) {
                $levels[] = ['product_id' => $p->id, 'warehouse_id' => $w->id, 'on_hand' => mt_rand(0, 4000), 'reserved' => 0, 'reorder_point' => mt_rand(50, 300), 'created_at' => $now, 'updated_at' => $now];
            }
            foreach ($tiers as $t) {
                $breaks[] = ['product_id' => $p->id, 'price_tier_id' => $t->id, 'min_qty' => 50, 'unit_price_cents' => intdiv($p->list_price_cents * 92, 100), 'created_at' => $now, 'updated_at' => $now];
                $breaks[] = ['product_id' => $p->id, 'price_tier_id' => $t->id, 'min_qty' => 250, 'unit_price_cents' => intdiv($p->list_price_cents * 85, 100), 'created_at' => $now, 'updated_at' => $now];
            }
            if (count($levels) >= 2000) {
                StockLevel::insert($levels);
                VolumeBreak::insert($breaks);
                $levels = $breaks = [];
            }
        }
        if ($levels !== []) {
            StockLevel::insert($levels);
            VolumeBreak::insert($breaks);
        }

        foreach (['admin', 'sales', 'warehouse', 'accounts'] as $role) {
            User::create(['name' => ucfirst($role).' User', 'email' => "{$role}@demo.test", 'password' => $password, 'email_verified_at' => $now])->assignRole($role);
        }

        $names = ['Hafen Bau GmbH', 'Elbe Facility Services', 'Isar Elektro KG', 'Nordlicht Logistik', 'Rhein Clean AG', 'Alpen Handwerk', 'Spree Packaging', 'Weser Werkstatt'];
        for ($i = 1; $i <= $customerCount; $i++) {
            $name = $names[($i - 1) % count($names)].($i > count($names) ? ' '.$i : '');
            $customer = Customer::create([
                'name' => $name,
                'vat_number' => sprintf('DE%09d', 100000000 + $i),
                'email' => "orders{$i}@customer.test",
                'billing_address' => "Musterstrasse {$i}\n2045{$i} Hamburg\nGermany",
                'price_tier_id' => $tiers[$i % 3]->id,
                'default_warehouse_id' => $warehouses[$i % 2]->id,
                'credit_limit_cents' => [1_000_000, 5_000_000, 20_000_000][$i % 3],
                'payment_terms_days' => [14, 30, 60][$i % 3],
            ]);
            User::create(['name' => "Buyer {$i}", 'email' => "buyer{$i}@customer.test", 'password' => $password, 'email_verified_at' => $now, 'customer_id' => $customer->id]);
        }

        DB::table('stock_levels')->update(['reserved' => 0]);
    }
}
