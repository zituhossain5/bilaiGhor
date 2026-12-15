<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('telegram_jobs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });

        Schema::create('telegram_notification_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->boolean('group_enabled')->default(false);
            $table->string('group_chat_id', 32)->nullable();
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
            $table->string('notification_type', 32);
            $table->string('chat_id', 32);
            $table->text('message');
            $table->string('status', 16)->default('pending');
            $table->unsignedBigInteger('telegram_message_id')->nullable();
            $table->string('last_error', 191)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'notification_type', 'chat_id'], 'telegram_delivery_unique');
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_order_deliveries');
        Schema::dropIfExists('telegram_notification_settings');
        Schema::dropIfExists('telegram_jobs');
    }
};
