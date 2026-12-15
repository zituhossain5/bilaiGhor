<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\TelegramNotificationSetting;
use App\Models\TelegramOrderDelivery;
use App\Services\TelegramNotificationService;
use App\Support\OrderPurpose;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SendTelegramOrderNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, SerializesModels;

    public int $tries = 4;
    public int $timeout = 25;

    public function __construct(public int $deliveryId) {}

    public function handle(TelegramNotificationService $telegram): void
    {
        try {
            // Hold a row lock across the short HTTP request. Concurrent workers cannot
            // send the same order/destination, even if recovery enqueued a second job.
            $result = DB::transaction(function () use ($telegram) {
                $delivery = TelegramOrderDelivery::whereKey($this->deliveryId)->lockForUpdate()->first();
                if (!$delivery || in_array($delivery->status, ['sent', 'failed'], true)) {
                    return null;
                }

                $settings = TelegramNotificationSetting::current();
                $order = Order::find($delivery->order_id);
                if (!$order || !$settings->enabled || !config('services.telegram.enabled') || !in_array($delivery->chat_id, $settings->verifiedDestinations(), true)
                    || ($order->is_manual_order ? !$settings->manual_orders : !$settings->website_orders)
                    || (in_array($order->order_purpose, OrderPurpose::PROMOTIONAL, true) && !$settings->promotional_giveaways)) {
                    $delivery->update(['status' => 'failed', 'last_error' => 'Order or destination is no longer enabled.']);
                    return null;
                }

                $delivery->update(['status' => 'processing', 'attempts' => $delivery->attempts + 1]);
                $response = $telegram->send($delivery->chat_id, $delivery->message);
                if ($response['ok']) {
                    $delivery->update([
                        'status' => 'sent',
                        'telegram_message_id' => $response['message_id'] ?? null,
                        'sent_at' => now(),
                        'last_error' => null,
                    ]);
                    Log::info('Telegram order alert accepted', ['order_id' => $order->id, 'message_id' => $response['message_id'] ?? null]);
                    return null;
                }

                $retry = $response['retryable'] && $delivery->attempts < $this->tries;
                $delivery->update(['status' => $retry ? 'retryable' : 'failed', 'last_error' => $response['error']]);
                Log::warning('Telegram order alert failed', ['order_id' => $order->id, 'delivery_id' => $delivery->id, 'reason' => $response['error']]);
                return $retry ? (int) ($response['retry_after'] ?? min(300, 15 * 2 ** ($delivery->attempts - 1))) : null;
            });

            if ($result !== null) {
                $this->release($result);
            }
        } catch (\Throwable $e) {
            Log::warning('Telegram order alert worker error', ['delivery_id' => $this->deliveryId, 'error_type' => get_class($e)]);
            throw $e;
        }
    }
}
