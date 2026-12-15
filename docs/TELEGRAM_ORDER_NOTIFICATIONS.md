# Telegram new order alerts

## Deployment

1. Deploy the code and run `php artisan migrate --force`. This creates `telegram_jobs`, `telegram_notification_settings`, and `telegram_order_deliveries`. No existing order or accounting table is changed.
2. In the server's private `.env`, set `TELEGRAM_BOT_TOKEN` to the token issued by BotFather. Optionally set `TELEGRAM_NOTIFICATIONS_ENABLED=false` as a global kill switch. Never commit or paste the token in a browser or shared URL.
3. Set `APP_URL=https://bilaighor.bd` so order links use the public HTTPS host. Run `php artisan optimize:clear` after changing `.env`; if your deployment uses cached config, run `php artisan config:cache` afterwards.
4. Ensure cPanel runs `php artisan schedule:run` **once per minute** from `/home/bilaigho/public_html` using the server's PHP binary. The existing scheduler starts a bounded worker for only the `telegram` queue every minute. The normal `QUEUE_CONNECTION` can remain `sync`. Do not add another queue cron for this feature. Verify with `php artisan schedule:list` and check that the Telegram worker appears.
5. In Admin → Settings → API Integration → Telegram Notifications, save a destination and enable it. Website orders are enabled by default. Manual orders and promotional giveaways are off by default.

## Bot and group

1. In Telegram open `@BotFather`, send `/newbot`, choose a name and username, and copy the token to server `.env`.
2. Create a **private** group such as “Bilai Ghor — Order Alerts”. Add the two owners and the bot.
3. Send `/start@YourBotUsername` in that group. In the server terminal run `php artisan telegram:chat-ids`. The command prints recent numeric chat IDs, including the group (often beginning with `-100`). It does not print the token. `getUpdates` is available only if the bot has no webhook configured; this integration does not create one. If the group does not appear, send the addressed command again and rerun the CLI command.
4. Copy the group chat ID into the admin settings page, check **Enable group notifications** and **Enable Telegram Notifications**, and save. The group checkbox is explicit; individual recipients are not automatically notified too.
5. Choose the saved group in **Send Test Notification** and send it. The page reports whether Telegram accepted the message and, when successful, its message ID. Both owners should see the message. The successful test verifies that chat ID for automatic order alerts.

For separate private messages, each owner opens the bot and sends `/start`; run `php artisan telegram:chat-ids` and enter each numeric private chat ID in an enabled recipient row. Save and send a successful test to each recipient. Add the group as well only if group plus private notifications are intended. Repeating the same ID in multiple rows is deduplicated.

## Delivery behavior

- Checkout dispatches after the order, payment, item rows and reservation have committed. Manual-order creation dispatches after its transaction. No status update, checkout refresh, or dashboard view dispatches.
- One row is recorded per order, notification type, and destination, with a snapshot of the original order message. Later order edits do not change it. Concurrent workers lock the row before sending. Transient failures retry up to four times; Telegram 429 `retry_after` is respected within a bound. Permanent 400/401/403 failures are recorded and stop retrying.
- A network response can be lost after Telegram accepts the message. In that rare case a retry can deliver a duplicate; the delivery table cannot guarantee absolute exactly-once delivery across the network.
- The `telegram:recover-pending` scheduler command requeues pending rows older than five minutes if initial queue insertion failed. The row lock and `sent` state suppress duplicate sends from recovery jobs.
- The alert includes saved order totals and an admin-only order link. It omits phone number and full address. The existing dashboard popup remains unchanged.
- The bot token is never returned to the settings page or written to logs. Chat IDs and delivery statuses are stored in the database.

## Check the worker

After creating a test website order, inspect `telegram_order_deliveries` for `sent` and `telegram_message_id`. A pending row for more than a few minutes usually means the cPanel scheduler is not running or the database queue has not been migrated. A failed row contains a short safe reason. A test button acceptance proves the API and destination work; an actual order additionally proves the queue and checkout trigger work.
