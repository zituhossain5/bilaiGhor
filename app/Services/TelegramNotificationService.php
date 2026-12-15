<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Http;

class TelegramNotificationService
{
    /** @return array{ok: bool, retryable: bool, message_id?: int, retry_after?: int, error?: string} */
    public function send(string $chatId, string $message): array
    {
        $token = (string) config('services.telegram.bot_token');
        if ($token === '') {
            return ['ok' => false, 'retryable' => false, 'error' => 'Bot token is not configured.'];
        }

        try {
            $response = Http::connectTimeout(3)->timeout(10)->asForm()->post(
                'https://api.telegram.org/bot'.$token.'/sendMessage',
                ['chat_id' => $chatId, 'text' => $message]
            );
            $body = $response->json();
            if ($response->successful() && is_array($body) && ($body['ok'] ?? false) === true) {
                return ['ok' => true, 'retryable' => false, 'message_id' => (int) ($body['result']['message_id'] ?? 0)];
            }

            if ($response->status() === 429) {
                $seconds = (int) ($body['parameters']['retry_after'] ?? $response->header('Retry-After') ?? 30);
                return ['ok' => false, 'retryable' => true, 'retry_after' => max(5, min(900, $seconds)), 'error' => 'Telegram rate limit reached.'];
            }

            if ($response->serverError() || $response->status() === 408) {
                return ['ok' => false, 'retryable' => true, 'error' => 'Telegram is temporarily unavailable.'];
            }

            return ['ok' => false, 'retryable' => false, 'error' => match ($response->status()) {
                401, 404 => 'Invalid bot token or Telegram API endpoint.',
                400, 403 => 'Chat ID is invalid, the bot lacks access, or the recipient blocked the bot.',
                default => 'Telegram rejected the message.',
            }];
        } catch (\Throwable) {
            // HTTP exceptions can contain the authenticated URL. Never log them verbatim.
            return ['ok' => false, 'retryable' => true, 'error' => 'Could not connect to Telegram.'];
        }
    }

    public function orderMessage(Order $order): string
    {
        $order->loadMissing(['shipping', 'orderdetails', 'payment', 'status']);
        $count = (int) $order->orderdetails->sum('qty');
        $delivery = (float) $order->shipping_charge;
        $discount = (float) $order->discount + (float) $order->reward_discount_amount;
        $total = (float) $order->amount;
        $subtotal = max(0, $total - $delivery + $discount);
        $invoice = $this->oneLine((string) ($order->invoice_number ?: $order->invoice_id ?: $order->id));
        $customer = $this->oneLine((string) ($order->shipping?->name ?: $order->manual_customer_name ?: 'Customer'));
        $method = $this->oneLine((string) ($order->payment_method ?: $order->payment?->payment_method ?: 'Unknown'));
        $status = $this->oneLine((string) ($order->status?->name ?: 'Pending'));
        $link = $order->is_manual_order
            ? route('admin.manual_orders.edit', $order->id)
            : route('admin.order.edit', $order->invoice_id);

        // Plain text: order/customer fields cannot inject Telegram HTML or Markdown.
        return "🛒 NEW ORDER — BILAI GHOR\n\n"
            ."Invoice: {$invoice}\nCustomer: {$customer}\nItems: {$count}\n\n"
            .'Subtotal: '.$this->money($subtotal)."\n"
            .'Delivery: '.$this->money($delivery)."\n"
            .'Discount: -'.$this->money($discount)."\n\n"
            .'TOTAL: '.$this->money($total)."\n\n"
            ."Payment: {$method}\nOrder Status: {$status}\n\nView Order:\n{$link}";
    }

    private function money(float $amount): string
    {
        return '৳'.number_format($amount, 2);
    }

    private function oneLine(string $value): string
    {
        return mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value)), 0, 120);
    }
}
