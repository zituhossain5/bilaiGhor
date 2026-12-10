<?php

namespace App\Helpers;

use App\Models\OrderDetails;
use App\Models\KittenPackItem;
use App\Models\Product;
use Cart;

class OrderHelper
{
    public static function saveOrderDetails($order)
    {
        foreach (Cart::instance('shopping')->content() as $cart) {
            $detail = new OrderDetails();
            $detail->order_id = $order->id;
            // A kitten pack is sold as itself — no product row behind it.
            $packId = KittenPackCart::packId($cart);
            $detail->product_id = $packId ? null : $cart->id;
            $detail->kitten_pack_id = $packId ?: null;
            $detail->product_name = $cart->name;
            $components = collect();
            if ($packId) {
                $items = KittenPackItem::where('kitten_pack_id', $packId)->where('is_included', true)->get();
                $products = Product::whereIn('id', $items->pluck('product_id')->filter())->get()->keyBy('id');
                $components = $items->map(function ($item) use ($products) {
                    $product = $products->get($item->product_id);
                    if (!$product) {
                        throw new \RuntimeException('A bundle component is no longer available.');
                    }
                    return [
                        'product_id' => (int) $product->id,
                        'product_name' => $product->name,
                        'quantity' => (int) $item->quantity,
                        'unit_purchase_cost' => (float) $product->purchase_price,
                    ];
                });
            }
            $detail->purchase_price = $packId
                ? $components->sum(fn ($c) => $c['quantity'] * $c['unit_purchase_cost'])
                : ($cart->options->purchase_price ?? null);
            $detail->sale_price = $cart->price;
            $detail->qty = $cart->qty;

            // 🟢 এই তিনটা গুরুত্বপূর্ণ লাইন
            $detail->product_color = $cart->options->color_id ?? null;
            $detail->product_size = $cart->options->size_id ?? null;
            $detail->variant_price_id = $cart->options->variant_price_id ?? null;

            $detail->save();
            if ($packId) {
                $detail->components()->createMany($components->all());
            }
        }

    }
}
