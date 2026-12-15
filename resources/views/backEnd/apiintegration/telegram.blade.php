@extends('backEnd.layouts.master')
@section('title', 'Telegram Notifications')

@section('content')
<div class="container-fluid py-3">
    <h3 class="mb-3">Telegram Notification Settings</h3>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="card mb-3"><div class="card-body">
        <p class="mb-2"><strong>Bot Configuration Status:</strong> {{ $botConfigured ? 'Configured' : 'Not configured' }}. The token is managed on the server and is never displayed here.</p>
        @unless(config('services.telegram.enabled'))<div class="alert alert-warning">Telegram notifications are disabled by server configuration.</div>@endunless
        <form method="POST" action="{{ route('admin.telegram.settings.update') }}">
            @csrf
            <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="enabled" id="tg_enabled" value="1" @checked(old('enabled', $settings->enabled))><label class="form-check-label" for="tg_enabled">Enable Telegram Notifications</label></div>
            <h5>Private group</h5>
            <div class="row g-3 mb-3">
                <div class="col-md-5"><label class="form-label" for="tg_group">Group Chat ID</label><input id="tg_group" class="form-control" name="group_chat_id" inputmode="numeric" value="{{ old('group_chat_id', $settings->group_chat_id) }}" placeholder="-100..."></div>
                <div class="col-md-7 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="group_enabled" id="tg_group_on" value="1" @checked(old('group_enabled', $settings->group_enabled))><label class="form-check-label" for="tg_group_on">Enable group notifications</label></div></div>
            </div>
            <h5>Individual recipients</h5>
            <p class="text-muted small">For direct messages, each owner must first open the bot and send /start. Enable group and individual destinations separately only when you want both.</p>
            <div id="tg_recipients">
                @foreach(old('recipients', $settings->recipients ?: [['name' => '', 'chat_id' => '', 'enabled' => false], ['name' => '', 'chat_id' => '', 'enabled' => false]]) as $index => $recipient)
                <div class="row g-2 align-items-end mb-2 tg-recipient">
                    <div class="col-md-4"><label class="form-label">Recipient Name</label><input class="form-control" name="recipients[{{ $index }}][name]" value="{{ $recipient['name'] ?? '' }}" maxlength="80"></div>
                    <div class="col-md-4"><label class="form-label">Telegram Chat ID</label><input class="form-control" name="recipients[{{ $index }}][chat_id]" value="{{ $recipient['chat_id'] ?? '' }}" inputmode="numeric"></div>
                    <div class="col-md-4 pb-2"><label class="form-check-label"><input type="checkbox" class="form-check-input me-1" name="recipients[{{ $index }}][enabled]" value="1" @checked($recipient['enabled'] ?? false)> Recipient Enabled</label></div>
                </div>
                @endforeach
            </div>
            <button type="button" id="tg_add" class="btn btn-outline-secondary btn-sm mb-3">Add Individual Recipient</button>
            <h5>Order types</h5>
            <div class="form-check"><input class="form-check-input" type="checkbox" name="website_orders" id="tg_web" value="1" @checked(old('website_orders', $settings->website_orders))><label class="form-check-label" for="tg_web">Notify for Website Orders</label></div>
            <div class="form-check"><input class="form-check-input" type="checkbox" name="manual_orders" id="tg_manual" value="1" @checked(old('manual_orders', $settings->manual_orders))><label class="form-check-label" for="tg_manual">Notify for Manual Orders</label></div>
            <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="promotional_giveaways" id="tg_promo" value="1" @checked(old('promotional_giveaways', $settings->promotional_giveaways))><label class="form-check-label" for="tg_promo">Notify for Promotional Giveaways</label></div>
            <button class="btn btn-primary" type="submit">Save Settings</button>
        </form>
    </div></div>

    <div class="card mb-3"><div class="card-body">
        <h5>Send Test Notification</h5>
        <form method="POST" action="{{ route('admin.telegram.test') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-6"><label for="tg_test" class="form-label">Saved, enabled destination</label><select id="tg_test" name="chat_id" class="form-select" required>
                <option value="">Choose a destination</option>
                @foreach($settings->destinations() as $destination)<option value="{{ $destination }}">{{ $destination }} {{ in_array($destination, $settings->verifiedDestinations(), true) ? '(verified)' : '(test required)' }}</option>@endforeach
            </select></div>
            <div class="col-md-6"><button type="submit" class="btn btn-outline-primary" @disabled(!$botConfigured)>Send Test Notification</button></div>
        </form>
        <p class="text-muted small mt-2 mb-0">Automatic order alerts are sent only to destinations that passed this test.</p>
    </div></div>

    <div class="card"><div class="card-body">
        <h5>Set up the bot and group</h5>
        <ol class="mb-2">
            <li>In Telegram, open @BotFather and use <code>/newbot</code>. Copy the token into the server's <code>TELEGRAM_BOT_TOKEN</code> environment variable; never paste it into this page.</li>
            <li>Create a private group, add both owners and the bot.</li>
            <li>Send <code>/start@YourBotUsername</code> in the group, then run <code>php artisan telegram:chat-ids</code> in the server terminal to see its numeric ID.</li>
            <li>Save the group ID above, enable the group and notifications, then send a test. Both owners should see it.</li>
            <li>For individual alerts, each owner opens the bot and sends <code>/start</code>, then use the same command to obtain each private chat ID.</li>
        </ol>
        <p class="text-muted small mb-0">Telegram alerts require the scheduled queue worker. The normal admin order popup remains separate.</p>
    </div></div>
</div>
@endsection

@section('script')
<script>
document.getElementById('tg_add')?.addEventListener('click', function () {
    const container = document.getElementById('tg_recipients');
    const index = container.querySelectorAll('.tg-recipient').length;
    if (index >= 20) return;
    const row = document.createElement('div');
    row.className = 'row g-2 align-items-end mb-2 tg-recipient';
    row.innerHTML = `<div class="col-md-4"><label class="form-label">Recipient Name</label><input class="form-control" name="recipients[${index}][name]" maxlength="80"></div><div class="col-md-4"><label class="form-label">Telegram Chat ID</label><input class="form-control" name="recipients[${index}][chat_id]" inputmode="numeric"></div><div class="col-md-4 pb-2"><label class="form-check-label"><input type="checkbox" class="form-check-input me-1" name="recipients[${index}][enabled]" value="1"> Recipient Enabled</label></div>`;
    container.appendChild(row);
});
</script>
@endsection
