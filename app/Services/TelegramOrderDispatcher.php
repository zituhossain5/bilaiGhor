<?php

namespace App\Services;

use App\Jobs\SendTelegramOrderNotification;
use App\Models\Order;
use App\Models\TelegramNotificationSetting;
use App\Models\TelegramOrderDelivery;
use App\Support\OrderPurpose;
use Illuminate\Support\Facades\Log;

class TelegramOrderDispatcher
{
    public function dispatch(Order $order): void
    {
        try {
            $settings = TelegramNotificationSetting::current();
            if (!$settings->enabled || !config('services.telegram.enabled')) {
                return;
            }
            if ($order->is_manual_order ? !$settings->manual_orders : !$settings->website_orders) {
                return;
            }
            if (in_array($order->order_purpose, OrderPurpose::PROMOTIONAL, true) && !$settings->promotional_giveaways) {
                return;
            }

            $destinations = $settings->verifiedDestinations();
            if (!$destinations) {
                return;
            }
            $message = app(TelegramNotificationService::class)->orderMessage($order);
            foreach ($destinations as $chatId) {
                try {
                    $delivery = TelegramOrderDelivery::firstOrCreate([
                        'order_id' => $order->id,
                        'notification_type' => 'new_order',
                        'chat_id' => $chatId,
                    ], ['message' => $message]);
                    if ($delivery->wasRecentlyCreated) {
                        SendTelegramOrderNotification::dispatch($delivery->id)
                            ->onConnection('telegram')->onQueue('telegram')->afterCommit();
                    }
                } catch (\Throwable $e) {
                    Log::warning('Telegram destination could not be queued', ['order_id' => $order->id, 'error_type' => get_class($e)]);
                }
            }
        } catch (\Throwable $e) {
            // Notification infrastructure must not change the result of a valid checkout.
            Log::warning('Telegram order alert could not be queued', ['order_id' => $order->id, 'error_type' => get_class($e)]);
        }
    }
}
