<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $pack = DB::table('kitten_packs')
                ->where('campaign_key', '12_12')
                ->where('slug', '12-12-monthly-ration-combo')
                ->first(['id']);

            if (!$pack) {
                throw new RuntimeException('Monthly Ration Combo is missing. Run the campaign migrations first.');
            }

            $product = DB::table('products')
                ->where('product_code', 'P0254')
                ->where('name', 'Bellotta Pouch Tuna & Salmon Wet Cat Food – 85g')
                ->where('status', 1)
                ->where('approval_status', 'approved')
                ->where('is_digital', 0)
                ->first(['id']);

            if (!$product || DB::table('product_variant_prices')->where('product_id', $product->id)->exists()) {
                throw new RuntimeException('The approved Bellotta Tuna & Salmon 85g product (P0254) must exist without variants.');
            }

            $item = DB::table('kitten_pack_items')
                ->where('kitten_pack_id', $pack->id)
                ->where('sort_order', 2)
                ->where('is_included', 1)
                ->where('quantity', 2)
                ->first(['id', 'name', 'product_id']);

            if (!$item) {
                throw new RuntimeException('The Monthly Ration Combo Bellotta component is missing or changed.');
            }

            if ((int) $item->product_id === (int) $product->id && $item->name === 'Bellotta Pouch Tuna & Salmon Wet Cat Food – 85g') {
                return;
            }

            $oldProduct = $item->product_id
                ? DB::table('products')->where('id', $item->product_id)->first(['product_code'])
                : null;

            if (!in_array($item->name, ['Bellotta Pouch', 'Bellotta Pouch Adult Tuna & Chicken Flavor 85g'], true)
                || ($item->product_id && $oldProduct?->product_code !== 'P0001')) {
                throw new RuntimeException('Monthly Ration Combo Bellotta component was customized; review it before replacing.');
            }

            DB::table('kitten_pack_items')->where('id', $item->id)->update([
                'product_id' => $product->id,
                'name' => 'Bellotta Pouch Tuna & Salmon Wet Cat Food – 85g',
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        // Existing orders retain their saved component snapshots; do not remap
        // a live offer back to the old product during a rollback.
    }
};
