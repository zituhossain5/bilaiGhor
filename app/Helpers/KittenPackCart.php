<?php

namespace App\Helpers;

use App\Http\Controllers\Frontend\ShoppingController;
use App\Models\KittenPack;
use App\Services\InventoryService;
use Cart;

/**
 * A kitten pack sits in the shopping cart as its own row ("pack-{id}", pack
 * name + pack price) with options.kitten_pack_id set — there is no product
 * behind it. Everything that must treat such a row differently asks here.
 */
class KittenPackCart
{
    public const ROW_PREFIX = 'pack-';

    public static function isPackRow($item): bool
    {
        return self::packId($item) > 0;
    }

    public static function packId($item): int
    {
        return (int) ($item->options->kitten_pack_id ?? 0);
    }

    public static function hasPackRows(): bool
    {
        return Cart::instance('shopping')->content()->contains(fn ($item) => self::isPackRow($item));
    }

    /**
     * The encoded ShoppingController only knows products, so it reports a pack-only
     * cart as "all free delivery". Packs are physical and always pay delivery.
     */
    public static function hasAllFreeDelivery(): bool
    {
        return !self::hasPackRows() && ShoppingController::hasAllFreeDeliveryProducts();
    }

    /** Where a cart row links to: the pack page for packs, the product page otherwise. */
    public static function itemUrl($item): string
    {
        if (self::isPackRow($item)) {
            if (KittenPack::whereKey(self::packId($item))->where('campaign_key', '12_12')->exists()) {
                return route('offers');
            }
            return route('kitten.packs');
        }

        // options->get(): the cart's options object has no __isset, so empty() would always say "missing".
        $slug = $item->options->get('slug');

        return $slug ? route('product', $slug) : '#';
    }

    /** The pack's row already in the cart, if any. */
    public static function findRow(KittenPack $pack)
    {
        return Cart::instance('shopping')->content()
            ->first(fn ($item) => self::packId($item) === (int) $pack->id);
    }

    /** Refresh server-owned prices and reject packs that have expired or lost a component. */
    public static function refreshPurchasableRows(): ?string
    {
        foreach (Cart::instance('shopping')->content() as $row) {
            if (!self::isPackRow($row)) {
                continue;
            }
            $pack = KittenPack::find(self::packId($row));
            if (!$pack || !InventoryService::packIsShippable((int) $pack->id)) {
                return 'A bundle in your cart is no longer available. Please remove it before checkout.';
            }
            if ((int) $row->qty > $pack->available_stock) {
                return 'A bundle in your cart no longer has enough stock for the selected quantity.';
            }
            if ((float) $row->price !== (float) $pack->price) {
                Cart::instance('shopping')->update($row->rowId, ['price' => (float) $pack->price]);
            }
        }

        return null;
    }

    /**
     * Put $qty packs in the cart. $replace = Buy Now (set the quantity), otherwise
     * Add to Cart (add to what is there) — the same semantics as FrontendController::cartStore.
     */
    public static function put(KittenPack $pack, int $qty, bool $replace)
    {
        $row = self::findRow($pack);

        if ($row) {
            Cart::instance('shopping')->update($row->rowId, [
                'qty'   => $replace ? $qty : (int) $row->qty + $qty,
                'price' => (float) $pack->price,
            ]);

            return Cart::instance('shopping')->get($row->rowId);
        }

        return Cart::instance('shopping')->add([
            'id'      => self::ROW_PREFIX . $pack->id,
            'name'    => $pack->name,
            'qty'     => $qty,
            'price'   => (float) $pack->price,
            'options' => [
                'kitten_pack_id'   => (int) $pack->id,
                'color_id'         => null,
                'size_id'          => null,
                'product_size'     => null,
                'product_color'    => null,
                'variant_price_id' => null,
                'image'            => $pack->image ? 'public/' . $pack->image : self::campaignCover($pack),
                'slug'             => $pack->slug,
                'purchase_price'   => $pack->purchase_price,
                'campaign_label'   => $pack->campaign_key === '12_12' ? '12.12 Mega Offer' : null,
                'is_wholesale'     => 0,
            ],
        ]);
    }

    private static function campaignCover(KittenPack $pack): ?string
    {
        if ($pack->campaign_key !== '12_12') {
            return null;
        }
        foreach (config('offer.combos', []) as $offer) {
            if ('12-12-'.\Illuminate\Support\Str::slug($offer['name']) === $pack->slug) {
                return 'frontEnd/images/offers/'.rawurlencode($offer['image_dir']).'/'.rawurlencode($offer['cover_image']);
            }
        }

        return null;
    }
}
