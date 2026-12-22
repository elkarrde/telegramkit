# TelegramKit

What Telegram bots on a webhook have in common, for PHP and for Python: who may call it, reading
updates, texts, buttons, and calls to the [Bot API](https://core.telegram.org/bots/api). It is no
framework: your site stays in charge, and the bot is one address on it.

| | PHP | Python |
|:--|:--|:--|
| Package | `elkarrde/telegramkit`, namespace `TelegramKit` | `telegramkit` |
| Needs | PHP 8.3 with curl | Python 3.10, `requests`; Django 5.0 or later for `telegramkit.django` |

Licence: MPL-2.0. Both languages pass the same test cases (`cases/`).

## What it looks after

- **Only Telegram gets in.** Without a webhook secret in your settings, nobody does.
- **The token stays out of errors and logs.** It is part of every Bot API address.
- **Nothing odd in an update raises an error.** A field that is missing or of the wrong type is null.
- **Messages arrive.** Telegram drops a message whole when it is too long or its HTML is wrong. Texts are
  cut between lines, as Telegram counts, and escaping uses only what Telegram knows.
- **"Too many messages"** is waited out once, when Telegram asks for three seconds or less.

Your bot decides who may use it. Anyone can write to a bot, so check `sender`, and `private` if it shouldn't
answer in groups.

## Python, with Django

```python
from telegramkit import Bot, answer_with, button, edit, escape, reply
from telegramkit.django import webhook

def handle(update):
    if update.sender not in ALLOWED or not update.private:
        return None                                 # silence
    if update.kind == 'callback':                   # a button was pressed
        Bot(settings.TELEGRAM_BOT_TOKEN).attempt('answerCallbackQuery', {'callback_query_id': update.callback_id})
        return answer_with('editMessageText', edit(update.chat, update.message_id, 'Done.'))
    if update.command == 'hello':
        return answer_with('sendMessage', reply(update, f'Hello, <b>{escape(update.args)}</b>', [[button('OK', data='ok')]]))

@csrf_exempt
@require_POST
def telegram(request):
    return webhook(request, settings.TELEGRAM_BOT_TOKEN, settings.TELEGRAM_WEBHOOK_SECRET, handle)
```

`answer_with()` sends one message inside the answer to the webhook, with no request of its own. When you need to
know the message's id, or whether it was sent, call the API: `Bot(token).call('sendMessage', reply(…))` raises
`ApiError` when it fails, and `attempt()` logs that and returns `None`.

The command that registers the webhook, in `management/commands/telegram_webhook.py`:

```python
from telegramkit.django import WebhookCommand

class Command(WebhookCommand):
    host = 'https://example.com'
    route = 'telegram_webhook'                      # the view's name
    updates = ['message', 'callback_query']
```

`manage.py telegram_webhook` shows it, with Telegram's last error; `--set` and `--delete` change it.

## PHP

```php
use TelegramKit\{Bot, Message, Text, Webhook};

$update = Webhook::receive($config['secret']);      // answers 401 to anyone but Telegram
if (!$update) exit;
if (!$update->private) exit;

$bot = new Bot($config['token']);
if ($update->command === 'hello') {
    $bot->attempt('sendMessage', Message::reply($update, 'Hello, <b>' . Text::escape($update->args) . '</b>',
        [[Message::button('OK', 'ok')]]));
}
```

Catch your own errors and still answer 200: Telegram sends an update again after anything else.

A script to register the webhook, for the command line only:

```php
[$code, $said] = (new TelegramKit\WebhookCommand($bot, 'https://example.com/telegram.php', $config['secret'],
    ['message', 'callback_query']))->run(array_slice($argv, 1));
echo $said;
exit($code);
```

## An update

| Python | PHP | |
|:--|:--|:--|
| `kind` | `kind` | `message`, `callback` (a button), or null: another kind |
| `chat`, `chat_type`, `private` | `chat`, `chatType`, `private` | Where |
| `sender`, `username` | the same | Who wrote or pressed |
| `text`, `command`, `args` | the same | `/Check@my_bot one two` is `check` with `one two` |
| `links` | `links` | Web addresses in the text or caption, and behind words |
| `quoted` | `quoted` | The message this one answers, as Telegram sent it |
| `data`, `callback_id` | `data`, `callbackId` | The button's data, and the id to answer it with |
| `message_id`, `thread` | `messageId`, `thread` | The message, and its forum topic |

## Texts

`escape()` what people typed. `split()` makes several messages of a long text, and `fit()` keeps the first; every
message built here is cut with `fit()`. Close each tag on the line where it opens, because texts are cut between lines.

## Install

```bash
pip install https://github.com/elkarrde/telegramkit/archive/refs/tags/v0.1.0.zip
```

With Composer, add the repository (it isn't on Packagist) and `composer require elkarrde/telegramkit:^0.1`:

```json
"repositories": [{ "type": "vcs", "url": "https://github.com/elkarrde/telegramkit" }]
```

## Work on it

`./check.sh` runs every check, in about ten seconds: PHPStan, Ruff, and the tests on PHP 8.3 and on Python 3.10, 3.12
and 3.13, against a stand-in for Telegram. It needs Composer, Docker and uv.
