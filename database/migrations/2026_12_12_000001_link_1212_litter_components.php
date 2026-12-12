<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // The merchant confirmed Lemon 10L for both offers. Resolve the catalog
        // code in this database; never copy a local numeric product ID to live.
        $product = DB::table('products')
            ->where('product_code', 'P0244')
            ->where('name', 'Dr. Clump Clumping Cat Litter Lemon Flavor 10 Ltr')
            ->where('status', 1)
            ->where('approval_status', 'approved')
            ->where('is_digital', 0)
            ->first(['id']);

        if (!$product || DB::table('product_variant_prices')->where('product_id', $product->id)->exists()) {
            throw new RuntimeException('The approved Dr. Clump Lemon 10L product (P0244) must exist before mapping campaign offers.');
        }

        DB::transaction(function () use ($product) {
        foreach (['Monthly Ration Combo', 'Mega Stock-Up Box'] as $name) {
            $pack = DB::table('kitten_packs')
                ->where('campaign_key', '12_12')
                ->where('slug', '12-12-'.Str::slug($name))
                ->first(['id']);

            if (!$pack) {
                throw new RuntimeException("Campaign offer {$name} is missing; run the campaign migrations first.");
            }

            $itemName = $name === 'Monthly Ration Combo'
                ? 'Dr. Clump Cat Litter (10 Ltr Pack)'
                : 'Cat Litter (Dr. Clump 10L)';

            $item = DB::table('kitten_pack_items')
                ->where('kitten_pack_id', $pack->id)
                ->where('name', $itemName)
                ->where('quantity', 1)
                ->where('is_included', 1)
                ->first(['id', 'product_id']);

            if (!$item) {
                throw new RuntimeException("The Dr. Clump component for {$name} is missing or changed.");
            }

            if ($item->product_id === null) {
                DB::table('kitten_pack_items')->where('id', $item->id)->update([
                    'product_id' => $product->id,
                    'updated_at' => now(),
                ]);
            } elseif ((int) $item->product_id !== (int) $product->id) {
                throw new RuntimeException("The Dr. Clump component for {$name} is mapped to a different product.");
            }

            $included = DB::table('kitten_pack_items')
                ->where('kitten_pack_id', $pack->id)->where('is_included', 1);
            if (!(clone $included)->whereNull('product_id')->exists()) {
                DB::table('kitten_packs')->where('id', $pack->id)->update([
                    'status' => 1,
                    'updated_at' => now(),
                ]);
            }
        }
        });
    }

    public function down(): void
    {
        // Do not erase a product mapping that may already have been used by orders.
    }
};
