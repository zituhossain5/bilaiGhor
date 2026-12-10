<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kitten_packs', function (Blueprint $table) {
            $table->string('campaign_key', 40)->nullable()->index();
            $table->dateTime('campaign_starts_at')->nullable();
            $table->dateTime('campaign_ends_at')->nullable();
        });

        Schema::create('order_detail_components', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('order_detail_id');
            $table->foreign('order_detail_id')->references('id')->on('order_details')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('product_name');
            $table->unsignedInteger('quantity');
            $table->decimal('unit_purchase_cost', 12, 2)->nullable();
            $table->timestamps();
            $table->index('product_id');
        });

        // These rows are intentionally inactive and have no guessed product IDs.
        // Map every component in Admin > Kitten Packs, then enable each offer.
        foreach ((require config_path('offer.php'))['combos'] as $offer) {
            $slug = '12-12-'.Str::slug($offer['name']);
            if (DB::table('kitten_packs')->where('slug', $slug)->exists()) {
                continue;
            }

            $packId = DB::table('kitten_packs')->insertGetId([
                'name' => $offer['name'],
                'slug' => $slug,
                'tier_label' => '12.12 Mega Offer',
                'badge' => '12.12 Offer',
                'theme' => 'light',
                'price' => $offer['offer_price'],
                'old_price' => $offer['regular_price'],
                'status' => 0,
                'sort_order' => 0,
                'campaign_key' => '12_12',
                'campaign_starts_at' => '2026-12-12 00:00:00',
                'campaign_ends_at' => '2026-12-31 23:59:59',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($offer['items'] as $index => $item) {
                DB::table('kitten_pack_items')->insert([
                    'kitten_pack_id' => $packId,
                    'product_id' => null,
                    'name' => $item['name'],
                    'quantity' => $item['quantity'],
                    'is_included' => 1,
                    'sort_order' => $index,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (DB::table('order_detail_components')->exists()) {
            throw new RuntimeException('Cannot roll back bundle component snapshots after orders have been placed.');
        }
        Schema::dropIfExists('order_detail_components');
        Schema::table('kitten_packs', function (Blueprint $table) {
            $table->dropIndex(['campaign_key']);
            $table->dropColumn(['campaign_key', 'campaign_starts_at', 'campaign_ends_at']);
        });
    }
};
