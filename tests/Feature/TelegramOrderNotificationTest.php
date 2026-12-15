<?php

namespace Tests\Feature;

use App\Jobs\SendTelegramOrderNotification;
use App\Models\Order;
use App\Models\OrderDetails;
use App\Models\Shipping;
use App\Models\TelegramNotificationSetting;
use App\Models\TelegramOrderDelivery;
use App\Services\TelegramNotificationService;
use App\Services\TelegramOrderDispatcher;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Mockery;
use Tests\TestCase;

class TelegramOrderNotificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('services.telegram.enabled', true);
        config()->set('services.telegram.bot_token', 'test-bot-token');

        Schema::create('telegram_notification_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->boolean('group_enabled')->default(false);
            $table->string('group_chat_id')->nullable();
            $table->json('recipients')->nullable();
            $table->json('verified_chat_ids')->nullable();
            $table->boolean('website_orders')->default(true);
            $table->boolean('manual_orders')->default(false);
            $table->boolean('promotional_giveaways')->default(false);
            $table->timestamps();
        });
        Schema::create('telegram_order_deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('order_id');
            $table->string('notification_type');
            $table->string('chat_id');
            $table->text('message');
            $table->string('status')->default('pending');
            $table->unsignedBigInteger('telegram_message_id')->nullable();
            $table->string('last_error')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'notification_type', 'chat_id']);
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_id');
            $table->boolean('is_manual_order')->default(false);
            $table->string('order_purpose')->nullable();
            $table->timestamps();
        });
    }

    public function test_website_dispatch_is_once_per_unique_enabled_destination(): void
    {
        Queue::fake();
        $settings = TelegramNotificationSetting::current();
        $settings->update([
            'enabled' => true,
            'group_enabled' => true,
            'group_chat_id' => '-1001234567890',
            'verified_chat_ids' => ['-1001234567890', '12345'],
            'recipients' => [
                ['name' => 'Owner 1', 'chat_id' => '12345', 'enabled' => true],
                ['name' => 'Duplicate', 'chat_id' => '12345', 'enabled' => true],
                ['name' => 'Disabled', 'chat_id' => '67890', 'enabled' => false],
            ],
        ]);
        $order = new Order(['is_manual_order' => 0, 'invoice_id' => 'BG-42', 'amount' => 100, 'shipping_charge' => 0, 'discount' => 0]);
        $order->id = 42;
        $order->setRelation('shipping', new Shipping(['name' => 'Test']));
        $order->setRelation('orderdetails', collect());
        $order->setRelation('payment', null);
        $order->setRelation('status', null);

        $dispatcher = app(TelegramOrderDispatcher::class);
        $dispatcher->dispatch($order);
        $dispatcher->dispatch($order);

        $this->assertSame(2, TelegramOrderDelivery::count());
        Queue::assertPushed(SendTelegramOrderNotification::class, 2);
    }

    public function test_manual_and_promotional_orders_are_disabled_by_default(): void
    {
        Queue::fake();
        TelegramNotificationSetting::current()->update(['enabled' => true, 'group_enabled' => true, 'group_chat_id' => '-100123']);
        $manual = new Order(['is_manual_order' => 1]);
        $manual->id = 43;
        app(TelegramOrderDispatcher::class)->dispatch($manual);
        $this->assertSame(0, TelegramOrderDelivery::count());

        $giveaway = new Order(['is_manual_order' => 0, 'order_purpose' => 'promotional_giveaway']);
        $giveaway->id = 44;
        app(TelegramOrderDispatcher::class)->dispatch($giveaway);
        $this->assertSame(0, TelegramOrderDelivery::count());
        Queue::assertNothingPushed();
    }

    public function test_unverified_chat_id_receives_no_order_details(): void
    {
        Queue::fake();
        TelegramNotificationSetting::current()->update(['enabled' => true, 'group_enabled' => true, 'group_chat_id' => '-100123']);
        $order = new Order(['is_manual_order' => 0, 'invoice_id' => 'BG-UNVERIFIED']);
        $order->id = 45;

        app(TelegramOrderDispatcher::class)->dispatch($order);

        $this->assertSame(0, TelegramOrderDelivery::count());
        Queue::assertNothingPushed();
    }

    public function test_saved_order_values_and_quantity_drive_plain_text_message(): void
    {
        $order = new Order([
            'invoice_id' => 'BG-42', 'amount' => 1270, 'shipping_charge' => 70,
            'discount' => 50, 'reward_discount_amount' => 0,
            'payment_method' => 'cod', 'is_manual_order' => 0,
        ]);
        $order->setRelation('shipping', new Shipping(['name' => 'Rahim']));
        $order->setRelation('orderdetails', collect([
            new OrderDetails(['qty' => 2]), new OrderDetails(['qty' => 1]),
        ]));
        $order->setRelation('payment', null);
        $order->setRelation('status', null);

        $message = app(TelegramNotificationService::class)->orderMessage($order);
        $this->assertStringContainsString('Items: 3', $message);
        $this->assertStringContainsString('Subtotal: ৳1,250.00', $message);
        $this->assertStringContainsString('Delivery: ৳70.00', $message);
        $this->assertStringContainsString('Discount: -৳50.00', $message);
        $this->assertStringContainsString('TOTAL: ৳1,270.00', $message);
        $this->assertStringContainsString('/admin/order/edit/BG-42', $message);
    }

    public function test_api_success_rate_limit_and_invalid_chat_are_classified_without_token_leak(): void
    {
        $service = app(TelegramNotificationService::class);
        Http::fake(['api.telegram.org/*' => Http::sequence()
            ->push(['ok' => true, 'result' => ['message_id' => 87]], 200)
            ->push(['ok' => false, 'parameters' => ['retry_after' => 45]], 429)
            ->push(['ok' => false, 'description' => 'secret'], 403)]);
        $this->assertSame(87, $service->send('123', 'test')['message_id']);

        $rateLimit = $service->send('123', 'test');
        $this->assertTrue($rateLimit['retryable']);
        $this->assertSame(45, $rateLimit['retry_after']);

        $invalid = $service->send('123', 'test');
        $this->assertFalse($invalid['retryable']);
        $this->assertStringNotContainsString('test-bot-token', $invalid['error']);
        $this->assertStringNotContainsString('secret', $invalid['error']);
    }

    public function test_worker_marks_delivery_sent_and_never_sends_it_twice(): void
    {
        TelegramNotificationSetting::current()->update(['enabled' => true, 'group_enabled' => true, 'group_chat_id' => '-100123', 'verified_chat_ids' => ['-100123']]);
        $order = Order::create(['invoice_id' => 'BG-123']);
        $delivery = TelegramOrderDelivery::create(['order_id' => $order->id, 'notification_type' => 'new_order', 'chat_id' => '-100123', 'message' => 'message']);
        $telegram = Mockery::mock(TelegramNotificationService::class);
        $telegram->shouldReceive('send')->once()->with('-100123', 'message')
            ->andReturn(['ok' => true, 'retryable' => false, 'message_id' => 246]);

        $job = new SendTelegramOrderNotification($delivery->id);
        $job->handle($telegram);
        $job->handle($telegram);

        $delivery->refresh();
        $this->assertSame('sent', $delivery->status);
        $this->assertSame(246, (int) $delivery->telegram_message_id);
        $this->assertNotNull($delivery->sent_at);
    }

    public function test_permanent_failure_of_one_recipient_does_not_block_another(): void
    {
        TelegramNotificationSetting::current()->update([
            'enabled' => true,
            'verified_chat_ids' => ['111', '222'],
            'recipients' => [
                ['name' => 'One', 'chat_id' => '111', 'enabled' => true],
                ['name' => 'Two', 'chat_id' => '222', 'enabled' => true],
            ],
        ]);
        $order = Order::create(['invoice_id' => 'BG-456']);
        $first = TelegramOrderDelivery::create(['order_id' => $order->id, 'notification_type' => 'new_order', 'chat_id' => '111', 'message' => 'message']);
        $second = TelegramOrderDelivery::create(['order_id' => $order->id, 'notification_type' => 'new_order', 'chat_id' => '222', 'message' => 'message']);
        $telegram = Mockery::mock(TelegramNotificationService::class);
        $telegram->shouldReceive('send')->once()->with('111', 'message')
            ->andReturn(['ok' => false, 'retryable' => false, 'error' => 'Chat is inaccessible.']);
        $telegram->shouldReceive('send')->once()->with('222', 'message')
            ->andReturn(['ok' => true, 'retryable' => false, 'message_id' => 300]);

        (new SendTelegramOrderNotification($first->id))->handle($telegram);
        (new SendTelegramOrderNotification($second->id))->handle($telegram);

        $this->assertSame('failed', $first->refresh()->status);
        $this->assertSame('sent', $second->refresh()->status);
    }

    public function test_transient_failure_is_retryable_and_later_success_is_recorded(): void
    {
        TelegramNotificationSetting::current()->update(['enabled' => true, 'group_enabled' => true, 'group_chat_id' => '-100123', 'verified_chat_ids' => ['-100123']]);
        $order = Order::create(['invoice_id' => 'BG-789']);
        $delivery = TelegramOrderDelivery::create(['order_id' => $order->id, 'notification_type' => 'new_order', 'chat_id' => '-100123', 'message' => 'original snapshot']);
        $telegram = Mockery::mock(TelegramNotificationService::class);
        $telegram->shouldReceive('send')->twice()->with('-100123', 'original snapshot')
            ->andReturn(
                ['ok' => false, 'retryable' => true, 'retry_after' => 45, 'error' => 'Telegram rate limit reached.'],
                ['ok' => true, 'retryable' => false, 'message_id' => 301]
            );

        $job = new SendTelegramOrderNotification($delivery->id);
        $job->handle($telegram);
        $this->assertSame('retryable', $delivery->refresh()->status);
        $this->assertSame(1, (int) $delivery->attempts);

        $job->handle($telegram);
        $this->assertSame('sent', $delivery->refresh()->status);
        $this->assertSame(2, (int) $delivery->attempts);
        $this->assertSame(301, (int) $delivery->telegram_message_id);
    }
}
