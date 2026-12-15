<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TelegramNotificationSetting;
use App\Services\TelegramNotificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TelegramNotificationController extends Controller
{
    public function index()
    {
        return view('backEnd.apiintegration.telegram', [
            'settings' => TelegramNotificationSetting::current(),
            'botConfigured' => filled(config('services.telegram.bot_token')),
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'group_chat_id' => ['nullable', 'regex:/^-?[0-9]{1,20}$/'],
            'recipients' => ['nullable', 'array', 'max:20'],
            'recipients.*.name' => ['nullable', 'string', 'max:80'],
            'recipients.*.chat_id' => ['nullable', 'regex:/^-?[0-9]{1,20}$/'],
        ]);

        if ($request->boolean('group_enabled') && empty($validated['group_chat_id'])) {
            throw ValidationException::withMessages(['group_chat_id' => 'Enter the group chat ID before enabling group notifications.']);
        }

        $recipients = [];
        foreach ($validated['recipients'] ?? [] as $index => $recipient) {
            $name = trim((string) ($recipient['name'] ?? ''));
            $chatId = trim((string) ($recipient['chat_id'] ?? ''));
            $enabled = $request->boolean("recipients.{$index}.enabled");
            if ($enabled && ($name === '' || $chatId === '')) {
                throw ValidationException::withMessages(["recipients.{$index}.chat_id" => 'Enabled recipients need a name and chat ID.']);
            }
            if ($name !== '' || $chatId !== '') {
                $recipients[] = ['name' => $name, 'chat_id' => $chatId, 'enabled' => $enabled];
            }
        }

        $settings = TelegramNotificationSetting::current();
        $settings->update([
            'enabled' => $request->boolean('enabled'),
            'group_enabled' => $request->boolean('group_enabled'),
            'group_chat_id' => $validated['group_chat_id'] ?? null,
            'recipients' => $recipients,
            'website_orders' => $request->boolean('website_orders'),
            'manual_orders' => $request->boolean('manual_orders'),
            'promotional_giveaways' => $request->boolean('promotional_giveaways'),
        ]);
        $settings->update(['verified_chat_ids' => array_values(array_intersect(
            $settings->verified_chat_ids ?? [], $settings->destinations()
        ))]);

        return back()->with('success', 'Telegram notification settings saved.');
    }

    public function test(Request $request, TelegramNotificationService $telegram)
    {
        $validated = $request->validate(['chat_id' => ['required', 'regex:/^-?[0-9]{1,20}$/']]);
        $settings = TelegramNotificationSetting::current();
        $chatId = (string) $validated['chat_id'];
        if (!in_array($chatId, $settings->destinations(), true)) {
            throw ValidationException::withMessages(['chat_id' => 'Select an enabled, saved destination.']);
        }
        $result = $telegram->send($chatId, "✅ Bilai Ghor Telegram Test\n\nYour Telegram order notification system\nis configured successfully.\n\nThis is a test message.");
        if ($result['ok']) {
            $settings->update(['verified_chat_ids' => array_values(array_unique([
                ...($settings->verified_chat_ids ?? []), $chatId,
            ]))]);
        }

        return back()->with($result['ok'] ? 'success' : 'error', $result['ok']
            ? 'Accepted by Telegram. Message ID: '.($result['message_id'] ?? 'unknown')
            : $result['error']);
    }
}
