<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramNotificationSetting extends Model
{
    protected $guarded = [];

    protected $casts = [
        'enabled' => 'boolean',
        'group_enabled' => 'boolean',
        'recipients' => 'array',
        'verified_chat_ids' => 'array',
        'website_orders' => 'boolean',
        'manual_orders' => 'boolean',
        'promotional_giveaways' => 'boolean',
    ];

    public static function current(): self
    {
        return self::firstOrCreate(['id' => 1], [
            'enabled' => false,
            'group_enabled' => false,
            'website_orders' => true,
            'manual_orders' => false,
            'promotional_giveaways' => false,
            'recipients' => [],
            'verified_chat_ids' => [],
        ]);
    }

    public function destinations(): array
    {
        $ids = [];
        if ($this->group_enabled && $this->group_chat_id) {
            $ids[] = (string) $this->group_chat_id;
        }
        foreach ($this->recipients ?? [] as $recipient) {
            if (!empty($recipient['enabled']) && !empty($recipient['chat_id'])) {
                $ids[] = (string) $recipient['chat_id'];
            }
        }

        return array_values(array_unique($ids));
    }

    public function verifiedDestinations(): array
    {
        return array_values(array_intersect($this->destinations(), $this->verified_chat_ids ?? []));
    }
}
