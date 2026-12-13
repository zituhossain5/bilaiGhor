<?php

namespace Tests\Feature;

use App\Helpers\KittenPackCart;
use App\Helpers\OrderHelper;
use App\Models\InventoryMovement;
use App\Models\GeneralSetting;
use App\Models\Contact;
use App\Models\KittenPack;
use App\Models\Order;
use App\Models\Product;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class CampaignOfferPackTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        GeneralSetting::firstOrCreate(['status' => 1], [
            'name' => 'Bilai Ghor', 'white_logo' => 'logo.png',
            'dark_logo' => 'logo.png', 'favicon' => 'favicon.ico',
        ]);
        Contact::firstOrCreate(['status' => 1], [
            'id' => (Contact::max('id') ?? 0) + 1,
            'phone' => '01900000000', 'email' => 'info@example.test', 'address' => 'Dhaka',
        ]);
    }

    public function test_offer_page_keeps_disabled_campaigns_unavailable(): void
    {
        KittenPack::where('slug', '12-12-monthly-ration-combo')->firstOrFail()->update(['status' => 0]);
        $this->get('/offer')
            ->assertOk()
            ->assertSee('Kitten Welcome Box')
            ->assertSee('Out of Stock')
            ->assertDontSee('purchase_price');
    }

    public function test_seed_mapping_requires_the_expected_catalog_name(): void
    {
        $tower = $this->product(10, 200);
        $tower->update([
            'name' => config('offer.product_names.P0285'),
            'product_code' => 'P0285',
        ]);
        $wrongToy = $this->product(10, 200);
        $wrongToy->update(['name' => 'Different toy', 'product_code' => 'P0283']);

        $migration = require database_path('migrations/2026_12_10_000002_map_1212_offer_components.php');
        $migration->up();

        $towerPack = KittenPack::where('slug', '12-12-tower-toy-single-hero-deal')->firstOrFail();
        $megaPack = KittenPack::where('slug', '12-12-mega-stock-up-box')->firstOrFail();
        $this->assertSame($tower->id, (int) $towerPack->items()->first()->product_id);
        $this->assertTrue($towerPack->fresh()->status);
        $this->assertNotSame($wrongToy->id, (int) $megaPack->items()->where('sort_order', 2)->first()->product_id);
    }

    public function test_confirmed_lemon_litter_maps_both_offers_without_changing_stock(): void
    {
        $litter = Product::where('product_code', 'P0244')->first();
        if (!$litter) {
            $litter = $this->product(5, 100);
            $litter->update([
                'product_code' => 'P0244',
                'name' => 'Dr. Clump Clumping Cat Litter Lemon Flavor 10 Ltr',
            ]);
        }
        $before = InventoryService::available($litter->id);
        foreach (['12-12-monthly-ration-combo', '12-12-mega-stock-up-box'] as $slug) {
            $pack = KittenPack::where('slug', $slug)->firstOrFail();
            $pack->items()->whereIn('name', [
                'Dr. Clump Cat Litter (10 Ltr Pack)',
                'Cat Litter (Dr. Clump 10L)',
            ])->update(['product_id' => null]);
            $pack->update(['status' => 0]);
        }

        $migration = require database_path('migrations/2026_12_12_000001_link_1212_litter_components.php');
        $migration->up();

        foreach (['12-12-monthly-ration-combo', '12-12-mega-stock-up-box'] as $slug) {
            $pack = KittenPack::where('slug', $slug)->firstOrFail();
            $this->assertSame($litter->id, (int) $pack->items()
                ->whereIn('name', ['Dr. Clump Cat Litter (10 Ltr Pack)', 'Cat Litter (Dr. Clump 10L)'])
                ->firstOrFail()->product_id);
            $fullyMapped = !$pack->items()->where('is_included', true)->whereNull('product_id')->exists();
            $this->assertSame($fullyMapped, $pack->status);
        }
        $this->assertSame($before, InventoryService::available($litter->id));
    }

    public function test_monthly_offer_replaces_chicken_with_tuna_salmon_without_changing_inventory(): void
    {
        $chicken = Product::where('product_code', 'P0001')->first();
        if (!$chicken) {
            $chicken = $this->product(18, 40);
            $chicken->update([
                'product_code' => 'P0001',
                'name' => 'Bellotta Pouch Adult Tuna & Chicken Flavor 85g',
            ]);
        }
        $salmon = Product::where('product_code', 'P0254')->first();
        if (!$salmon) {
            $salmon = $this->product(5, 45);
            $salmon->update([
                'product_code' => 'P0254',
                'name' => 'Bellotta Pouch Tuna & Salmon Wet Cat Food – 85g',
            ]);
        }

        $pack = KittenPack::where('slug', '12-12-monthly-ration-combo')->firstOrFail();
        $pack->items()->where('sort_order', 2)->update([
            'product_id' => $chicken->id,
            'name' => $chicken->name,
        ]);
        $beforeChicken = InventoryService::available($chicken->id);
        $beforeSalmon = InventoryService::available($salmon->id);

        $migration = require database_path('migrations/2026_12_13_000001_replace_monthly_offer_bellotta_component.php');
        $migration->up();
        $migration->up(); // safe to run again

        $item = $pack->items()->where('sort_order', 2)->firstOrFail();
        $this->assertSame($salmon->id, (int) $item->product_id);
        $this->assertSame('Bellotta Pouch Tuna & Salmon Wet Cat Food – 85g', $item->name);
        $this->assertSame(2, (int) $item->quantity);
        $this->assertSame($beforeChicken, InventoryService::available($chicken->id));
        $this->assertSame($beforeSalmon, InventoryService::available($salmon->id));

        $this->get('/offer')->assertOk()
            ->assertSee('Bellotta Pouch Tuna & Salmon Wet Cat Food – 85g')
            ->assertSee('bellotta-pouch-tuna-salmon-85g-bangladesh.png');
    }

    private function product(int $stock, int $cost): Product
    {
        $id = Str::random(12);

        return Product::create([
            'name' => 'Campaign component '.$id,
            'slug' => 'campaign-component-'.Str::lower($id),
            'product_code' => 'CAM-'.$id,
            'category_id' => 1,
            'purchase_price' => $cost,
            'new_price' => 100,
            'stock' => $stock,
            'status' => 1,
            'approval_status' => 'approved',
            'is_digital' => 0,
        ]);
    }

    private function pack(): KittenPack
    {
        return KittenPack::create([
            'name' => 'Campaign test pack',
            'slug' => 'campaign-test-'.Str::random(12),
            'theme' => 'light',
            'price' => 569,
            'old_price' => 660,
            'status' => 1,
            'campaign_key' => '12_12',
            'campaign_starts_at' => now()->subDay(),
            'campaign_ends_at' => now()->addDay(),
        ]);
    }

    public function test_quantity_uses_combined_component_requirements_and_campaign_window(): void
    {
        $a = $this->product(10, 40);
        $b = $this->product(7, 60);
        $pack = $this->pack();
        $pack->items()->createMany([
            ['product_id' => $a->id, 'name' => $a->name, 'quantity' => 1, 'is_included' => true],
            ['product_id' => $b->id, 'name' => $b->name, 'quantity' => 2, 'is_included' => true],
            ['product_id' => $b->id, 'name' => $b->name, 'quantity' => 1, 'is_included' => true],
        ]);

        $this->assertSame(2, InventoryService::packAvailable($pack->id));
        $pack->update(['campaign_ends_at' => now()->subSecond()]);
        $this->assertSame(0, InventoryService::packAvailable($pack->id));
    }

    public function test_order_uses_saved_component_quantities_and_cost_after_pack_edit(): void
    {
        $a = $this->product(10, 40);
        $b = $this->product(7, 60);
        $pack = $this->pack();
        $pack->items()->createMany([
            ['product_id' => $a->id, 'name' => $a->name, 'quantity' => 1, 'is_included' => true],
            ['product_id' => $b->id, 'name' => $b->name, 'quantity' => 2, 'is_included' => true],
        ]);
        $order = Order::create([
            'invoice_id' => 'CAM-'.Str::random(12),
            'amount' => 569,
            'discount' => 0,
            'shipping_charge' => 0,
            'order_status' => 1,
            'payment_status' => 'pending',
        ]);

        try {
            KittenPackCart::put($pack, 1, false);
            OrderHelper::saveOrderDetails($order);
            $detail = $order->orderdetails()->with('components')->sole();
            $this->assertSame(569, (int) $detail->sale_price);
            $this->assertSame(160, (int) $detail->purchase_price);
            $this->assertCount(2, $detail->components);

            $pack->items()->where('product_id', $b->id)->update(['quantity' => 5]);
            InventoryService::reserveForOrder($order, strict: true);
            $reservedB = InventoryMovement::where('order_id', $order->id)
                ->where('product_id', $b->id)
                ->where('movement_type', InventoryMovement::TYPE_ORDER_RESERVED)
                ->sum('quantity');
            $this->assertSame(2, (int) $reservedB);

            InventoryService::completeSale($order);
            InventoryService::completeSale($order);
            $soldB = InventoryMovement::where('order_id', $order->id)
                ->where('product_id', $b->id)
                ->where('movement_type', InventoryMovement::TYPE_SALE_COMPLETED)
                ->sum('quantity');
            $this->assertSame(2, (int) $soldB);

            InventoryService::releaseReservation($order);
            InventoryService::releaseReservation($order);
            $returnedB = InventoryMovement::where('order_id', $order->id)
                ->where('product_id', $b->id)
                ->where('movement_type', InventoryMovement::TYPE_RETURN_RESTOCK)
                ->sum('quantity');
            $this->assertSame(2, (int) $returnedB);
        } finally {
            \Cart::instance('shopping')->destroy();
        }
    }

    public function test_cart_uses_server_price_and_rejects_expired_offer(): void
    {
        $product = $this->product(5, 40);
        $pack = $this->pack();
        $pack->items()->create(['product_id' => $product->id, 'name' => $product->name, 'quantity' => 2, 'is_included' => true]);

        try {
            $this->postJson(route('kitten.packs.cart', $pack->id), [
                'qty' => 1, 'price' => 1,
            ])->assertOk()
                ->assertJsonPath('price', 569)
                ->assertJsonPath('cart_count', 1)
                ->assertJsonPath('redirect', null)
                ->assertJsonPath('message', $pack->name.' added to cart.');
            $this->assertSame(569, (int) KittenPackCart::findRow($pack)->price);
            $this->assertSame('12.12 Mega Offer', KittenPackCart::findRow($pack)->options->get('campaign_label'));

            $pack->update(['price' => 600]);
            $this->assertNull(KittenPackCart::refreshPurchasableRows());
            $this->assertSame(600, (int) KittenPackCart::findRow($pack)->price);

            $this->postJson(route('kitten.packs.cart', $pack->id), [
                'qty' => 1, 'order_now' => 1,
            ])->assertOk()->assertJsonPath('redirect', route('customer.checkout'));

            $pack->update(['campaign_ends_at' => now()->subSecond()]);
            $this->assertNotNull(KittenPackCart::refreshPurchasableRows());
            $this->postJson(route('kitten.packs.cart', $pack->id), [
                'qty' => 1,
            ])->assertStatus(422)->assertJsonPath('success', false);
        } finally {
            \Cart::instance('shopping')->destroy();
        }
    }
}
