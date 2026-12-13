@php
    $cartLines = Cart::instance('pos_shopping')->content();
    $subtotalNum = (float) str_replace(',', '', (string) Cart::instance('pos_shopping')->subtotal());
    $shippingNum = (int) round($previewDelivery ?? $order->shipping_charge);
    $itemDiscount = $cartLines->sum(fn ($line) => (float) ($line->options->product_discount ?? 0) * $line->qty);
    $orderDiscount = $unchangedLines
        ? max(0, $subtotalNum + (float) $order->shipping_charge - (float) $order->amount - $itemDiscount)
        : (float) Session::get('pos_discount', 0) + (float) $order->reward_discount_amount;
    $grandTotal = $unchangedLines
        ? max(0, (float) $order->amount - (float) $order->shipping_charge + $shippingNum)
        : max(0, $subtotalNum - $itemDiscount - $orderDiscount + $shippingNum);
    $paidAmount = \App\Services\OrderPaymentService::receivedForOrderEdit($order);
    $dueAmount = \App\Services\OrderPaymentService::dueAmount($paidAmount, $grandTotal);
@endphp
<tr><td>সাবটোটাল</td><td class="text-end">৳{{ number_format($subtotalNum, 2) }}</td></tr>
<tr><td>পণ্য ছাড়</td><td class="text-end text-danger">−৳{{ number_format($itemDiscount, 2) }}</td></tr>
<tr><td>অর্ডার ছাড়</td><td class="text-end text-danger">−৳{{ number_format($orderDiscount, 2) }}</td></tr>
<tr><td>ডেলিভারি চার্জ</td><td class="text-end">৳{{ number_format($shippingNum, 2) }}</td></tr>
<tr class="oe-summary-total"><td>মোট পরিশোধ</td><td class="text-end">৳{{ number_format($grandTotal, 2) }}</td></tr>
<tr><td>পরিশোধিত পরিমাণ</td><td class="text-end text-success">৳{{ number_format($paidAmount, 2) }}</td></tr>
<tr class="oe-summary-due"><td>বাকি</td><td class="text-end">৳{{ number_format($dueAmount, 2) }}</td></tr>
