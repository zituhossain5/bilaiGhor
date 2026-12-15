<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Models\CronJobSetting;
use App\Jobs\SendTelegramOrderNotification;
use App\Models\TelegramOrderDelivery;
use Illuminate\Support\Facades\Http;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled Tasks (Laravel 12)
|--------------------------------------------------------------------------
| In Laravel 11/12 the legacy App\Console\Kernel::schedule() is no longer
| invoked, so the schedule MUST be defined here (bootstrap/app.php wires this
| file as `commands:`). This is what makes `php artisan schedule:run` — driven
| by a once-per-minute server cron — actually fire the courier sync.
|
| Frequency / enable / limit are read live from the admin Cron Job panel
| (cron_job_settings), so changing them there needs no code change.
*/
try {
    $courierCron = CronJobSetting::forKey('courier_status_sync');
} catch (\Throwable $e) {
    // Table may not exist yet (fresh install / mid-migration) — fall back to defaults.
    $courierCron = null;
}

// Daily sitemap rebuild; model saves also rebuild it (App\Observers\SitemapObserver).
Schedule::command('sitemap:generate')->dailyAt('03:15')->withoutOverlapping();

if (config('backups.drive.enabled')) {
    Schedule::command('backup:database-to-drive')
        ->dailyAt(config('backups.daily_time', '02:00'))
        ->timezone(config('backups.timezone', 'Asia/Dhaka'))
        ->withoutOverlapping(30);
}

Artisan::command('backup:prune-local', function () {
    $removed = app(\App\Services\DatabaseBackupService::class)->pruneStaleDriveFiles();
    $this->info("Removed {$removed} stale private backup file(s).");
})->purpose('Remove old temporary database backups and credentials');

Schedule::command('backup:prune-local')->hourly()->withoutOverlapping();

// Shared hosting: the existing once-per-minute schedule:run cron drains only
// Telegram jobs. This leaves the application's default queue connection alone.
Schedule::command('queue:work telegram --queue=telegram --stop-when-empty --max-time=50 --timeout=25 --tries=4')
    ->everyMinute()->withoutOverlapping(2)->runInBackground();

Artisan::command('telegram:recover-pending', function () {
    TelegramOrderDelivery::where('status', 'pending')
        ->where('created_at', '<', now()->subMinutes(5))
        ->orderBy('id')->limit(100)->pluck('id')
        ->each(fn ($id) => SendTelegramOrderNotification::dispatch($id)->onConnection('telegram')->onQueue('telegram'));
})->purpose('Requeue Telegram alerts if initial queue insertion failed');
Schedule::command('telegram:recover-pending')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('telegram:chat-ids', function () {
    $token = (string) config('services.telegram.bot_token');
    if ($token === '') {
        $this->error('Configure TELEGRAM_BOT_TOKEN first.');
        return;
    }
    try {
        $response = Http::connectTimeout(3)->timeout(10)->get('https://api.telegram.org/bot'.$token.'/getUpdates', ['limit' => 100]);
        $data = $response->json();
        if (!$response->successful() || !($data['ok'] ?? false)) {
            $this->error('Telegram could not return updates. Verify the token and that no webhook is configured.');
            return;
        }
        $chats = collect($data['result'] ?? [])->map(fn ($update) => $update['message']['chat'] ?? $update['my_chat_member']['chat'] ?? null)
            ->filter()->unique('id')->values();
        if ($chats->isEmpty()) {
            $this->warn('No chats found. Send /start to the bot in the group or a private chat, then retry.');
            return;
        }
        $this->table(['Type', 'Chat ID', 'Name'], $chats->map(fn ($chat) => [
            $chat['type'] ?? '', (string) ($chat['id'] ?? ''), $chat['title'] ?? $chat['first_name'] ?? '',
        ])->all());
    } catch (\Throwable) {
        $this->error('Could not connect to Telegram.');
    }
})->purpose('Show numeric chat IDs from messages sent to the configured bot');

// Courier tracking: drop raw webhook/API payloads after the retention period (events stay).
Schedule::command('courier:prune-payloads')->dailyAt('03:45')->withoutOverlapping();

$courierEnabled = $courierCron ? (bool) $courierCron->is_enabled          : true;
$courierFreq    = $courierCron ? (int) $courierCron->frequency_minutes    : 10;
$courierLimit   = $courierCron ? (int) $courierCron->order_limit           : 50;

if ($courierEnabled) {
    $job = Schedule::command("courier:check-status --limit={$courierLimit}")
        ->withoutOverlapping()   // never run two batches at once
        ->runInBackground();

    match (true) {
        $courierFreq <= 1  => $job->everyMinute(),
        $courierFreq <= 2  => $job->everyTwoMinutes(),
        $courierFreq <= 5  => $job->everyFiveMinutes(),
        $courierFreq <= 10 => $job->everyTenMinutes(),
        $courierFreq <= 15 => $job->everyFifteenMinutes(),
        $courierFreq <= 30 => $job->everyThirtyMinutes(),
        $courierFreq <= 60 => $job->hourly(),
        default            => $job->everyTwoHours(),
    };
}
