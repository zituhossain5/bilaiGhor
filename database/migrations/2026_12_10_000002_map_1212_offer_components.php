<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Product codes were checked against the catalog and campaign image assets.
        // Resolve codes to IDs in THIS database; never copy local numeric IDs to production.
        // Ambiguous products have no code in config and keep their offers inactive.
        $seed = require config_path('offer.php');
        foreach ($seed['combos'] as $offer) {
            $pack = DB::table('kitten_packs')
                ->where('campaign_key', '12_12')
                ->where('slug', '12-12-'.Str::slug($offer['name']))
                ->first();
            if (!$pack) {
                continue;
            }

            foreach ($offer['items'] as $index => $item) {
                if (empty($item['product_code'])) {
                    continue;
                }
                $row = DB::table('kitten_pack_items')
                    ->where('kitten_pack_id', $pack->id)->where('sort_order', $index)->first();
                if (!$row || $row->product_id || $row->name !== $item['name'] || (int) $row->quantity !== (int) $item['quantity']) {
                    continue;
                }
                $product = DB::table('products')
                    ->where('product_code', $item['product_code'])
                    ->where('status', 1)->where('approval_status', 'approved')
                    ->where('is_digital', 0)->first(['id', 'name']);
                if (!$product || ($seed['product_names'][$item['product_code']] ?? null) !== $product->name
                    || DB::table('product_variant_prices')->where('product_id', $product->id)->exists()) {
                    continue;
                }
                DB::table('kitten_pack_items')->where('id', $row->id)->update([
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'updated_at' => now(),
                ]);
            }

            $included = DB::table('kitten_pack_items')->where('kitten_pack_id', $pack->id)->where('is_included', 1);
            if ((clone $included)->exists() && !(clone $included)->whereNull('product_id')->exists()) {
                DB::table('kitten_packs')->where('id', $pack->id)->update(['status' => 1, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Keep historical mappings, but never leave campaign packs sellable when
        // the campaign migration is rolled back.
        DB::table('kitten_packs')->where('campaign_key', '12_12')->update(['status' => 0]);
    }
};
