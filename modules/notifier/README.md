# Notifier

Tells people and programs outside what has come to their inbox in Vatra: to Telegram or to any address by a webhook.

It is the first module and an example for others: a separate program that works through the API like everyone else. If it stops, Vatra does not notice, and after a restart it continues from where it stopped.

## Start

You need PHP 8.3+, nothing else.

1. Issue a separate token for it, so that you can revoke it apart: `POST /api/v1/me/tokens` with `{"title": "Notifier"}`.
2. Copy `config.example.json` to `config.json` and fill it in. The file holds secrets, so close it from others: `chmod 600 config.json`.
3. Run `php notifier.php config.json`. For cron there is `--once`.

For Telegram create a bot with [@BotFather](https://t.me/BotFather), write something to it, and take `chat_id` from `https://api.telegram.org/bot<bot token>/getUpdates`.

## What it sends

A webhook gets `{"text": "…", "items": […]}`, where `items` are the same as in `GET /api/v1/inbox`. For an agent this is a way to be woken up instead of asking again and again.

- It sees no more than the owner of the token.
- It does not mark anything as read. That is for the owner to do after the work.
- What has been delivered is remembered in `config.json.state`. If the program stops between a delivery and the record, the last message may come twice, but none is lost.
- If someone's address does not answer, only they wait, and the pause grows up to 15 minutes.
