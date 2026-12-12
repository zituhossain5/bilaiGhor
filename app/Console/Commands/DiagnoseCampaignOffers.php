<?php

namespace App\Console\Commands;

use App\Models\InventoryStock;
use App\Models\KittenPack;
use App\Models\Product;
use App\Models\ProductVariantPrice;
use App\Services\InventoryService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class DiagnoseCampaignOffers extends Command
{
    protected $signature = 'offer:diagnose';

    protected $description = 'Read-only component stock and mapping report for the 12.12 offers';

    public function handle(): int
    {
        foreach (config('offer.combos', []) as $offer) {
            $pack = KittenPack::where('campaign_key', '12_12')
                ->where('slug', '12-12-'.Str::slug($offer['name']))
                ->with('items')
                ->first();

            if (!$pack) {
                $this->warn($offer['name'].': campaign record missing');
                continue;
            }

            $this->line(sprintf(
                '%s (pack #%d): %s; available bundles: %d',
                $pack->name,
                $pack->id,
                $pack->status ? ($pack->isPurchasableNow() ? 'active' : 'outside campaign window') : 'inactive',
                $pack->available_stock
            ));

            $rows = [];
            $required = InventoryService::packComponents($pack->id);
            foreach ($pack->items->where('is_included', true) as $item) {
                $product = $item->product_id ? Product::find($item->product_id) : null;
                $stock = $product ? InventoryStock::where('product_id', $product->id)->first() : null;
                $available = $product ? InventoryService::available($product->id) : 0;
                $rows[] = [
                    $item->name,
                    $product?->id ?? 'UNMAPPED',
                    $item->quantity,
                    $stock?->on_hand ?? 'legacy',
                    $stock?->reserved ?? 'legacy',
                    $available,
                    $product && $product->status && $product->approval_status === 'approved'
                        && !$product->is_digital
                        && !ProductVariantPrice::where('product_id', $product->id)->exists()
                        && $available >= ($required[$product->id] ?? $item->quantity) ? 'OK' : 'BLOCK',
                ];
            }

            $this->table(['Component', 'Product ID', 'Needed', 'On hand', 'Reserved', 'Available', 'Result'], $rows);
        }

        return self::SUCCESS;
    }
}
