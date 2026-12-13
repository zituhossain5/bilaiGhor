<?php

namespace App\Helpers;

use App\Models\FundTransaction;
use App\Models\Order;
use App\Services\AccountingSummaryService;
use Illuminate\Support\Facades\DB;
use LogicException;

class FundHelper
{
    public static function balance()
    {
        return AccountingSummaryService::fundBalance();
    }

    /** Credit an order once, even if more than one status-update path handles it. */
    public static function creditSale(Order $order, string $note, ?int $createdBy = null): FundTransaction
    {
        return DB::transaction(function () use ($order, $note, $createdBy) {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->getKey());

            if (
                ($lockedOrder->order_purpose ?: 'sale') !== \App\Support\OrderPurpose::SALE ||
                (int) $lockedOrder->order_status !== \App\Services\InventoryService::COMPLETE_STATUS ||
                strtolower((string) $lockedOrder->payment_status) !== 'paid'
            ) {
                throw new LogicException('Only a completed, paid normal sale can enter the fund as sales revenue.');
            }

            $existing = FundTransaction::includedInAccounting()
                ->where('direction', 'in')
                ->where('source', 'sale')
                ->where('source_id', $lockedOrder->id)
                ->first();

            if ($existing) {
                // A later confirmed payment can settle a revised order total. Keep
                // the original sale entry and synchronize it instead of adding one.
                if ((float) $existing->amount !== (float) $lockedOrder->amount) {
                    $existing->amount = $lockedOrder->amount;
                    $existing->save();
                }

                return $existing;
            }

            return FundTransaction::create([
                'direction' => 'in',
                'source' => 'sale',
                'source_id' => $lockedOrder->id,
                'amount' => $lockedOrder->amount,
                'note' => $note,
                'created_by' => $createdBy,
            ]);
        });
    }
}
