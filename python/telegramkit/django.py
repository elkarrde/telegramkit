# SPDX-License-Identifier: MPL-2.0
"""Django's part: the webhook's view, and the command that registers it."""

import logging

from django.core.management.base import BaseCommand, CommandError
from django.http import Http404, HttpResponse, HttpResponseForbidden, JsonResponse
from django.urls import reverse

from .bot import ApiError, Bot
from .update import Update, secret_ok, secret_valid

log = logging.getLogger('telegramkit')


def webhook(request, token, secret, handle, failed=None):
    """Answers a request to the webhook. In your view, under csrf_exempt and require_POST:

        return webhook(request, settings.TELEGRAM_BOT_TOKEN, settings.TELEGRAM_WEBHOOK_SECRET, handle)

    handle(update) does the work and returns None, or answer_with(…) to answer in place.
    When it raises, failed(update, error) may return an answer too; without it the error is logged.

    404 without a token or secret in the settings, 403 for anyone but Telegram. After that always
    200: Telegram sends an update again after anything else.
    """
    if not (token and secret):
        raise Http404
    if not secret_ok(secret, request.headers.get('X-Telegram-Bot-Api-Secret-Token')):
        return HttpResponseForbidden()
    update = Update.parse(request.body)
    if update is None:
        return HttpResponse()
    try:
        answer = handle(update)
    except Exception as error:
        try:
            if failed is None:
                raise
            answer = failed(update, error)
        except Exception:
            log.exception('update %s failed', update.id)
            answer = None
    return JsonResponse(answer) if answer else HttpResponse()


class WebhookCommand(BaseCommand):
    """Shows, sets or removes the webhook, so that nobody has to type the token. In your app:

        class Command(WebhookCommand):
            host = 'https://example.com'
            route = 'telegram_webhook'
            updates = ['message', 'callback_query']      # what your handler reads

    The token and secret come from settings.TELEGRAM_BOT_TOKEN and TELEGRAM_WEBHOOK_SECRET.
    """

    help = "Show (default), --set or --delete the Telegram bot's webhook."
    host = route = None
    updates = ['message']

    def warnings(self):
        """Lines to show before --set, about settings that are probably wrong."""
        return []

    def bot(self):
        from django.conf import settings
        if not settings.TELEGRAM_BOT_TOKEN:
            raise CommandError('TELEGRAM_BOT_TOKEN is not set.')
        return Bot(settings.TELEGRAM_BOT_TOKEN, timeout=15)

    def add_arguments(self, parser):
        action = parser.add_mutually_exclusive_group()
        action.add_argument('--set', action='store_true', help='Register the webhook, with the secret from the settings.')
        action.add_argument('--delete', action='store_true', help='Remove the webhook.')
        parser.add_argument('--url', help=f'Its address, for --set (default: {self.host} and the route).')
        parser.add_argument('--keep-pending', action='store_true', help="Don't drop what Telegram kept while there was no webhook.")

    def handle(self, *args, **options):
        bot = self.bot()
        drop = {'drop_pending_updates': not options['keep_pending']}
        try:
            if options['set']:
                self._set(bot, options['url'] or self.host + reverse(self.route), drop)
            elif options['delete']:
                bot.call('deleteWebhook', drop)
                self.stdout.write(self.style.SUCCESS('Webhook removed.'))
            self._show(bot)
        except ApiError as e:
            raise CommandError(str(e)) from None

    def _set(self, bot, url, drop):
        from django.conf import settings
        secret = settings.TELEGRAM_WEBHOOK_SECRET
        if not secret_valid(secret):
            raise CommandError('TELEGRAM_WEBHOOK_SECRET must be 1 to 256 characters of A-Z a-z 0-9 _ -.')
        if not url.startswith('https://'):
            raise CommandError(f'Telegram only calls https addresses, not {url}')
        for line in self.warnings():
            self.stderr.write(self.style.WARNING(line))
        bot.call('setWebhook', {'url': url, 'secret_token': secret, 'allowed_updates': self.updates, **drop})
        self.stdout.write(self.style.SUCCESS(f'Webhook set to {url}'))

    def _show(self, bot):
        me, info = bot.call('getMe'), bot.call('getWebhookInfo')
        self.stdout.write(f"bot:              @{me.get('username')}")
        self.stdout.write(f"url:              {info.get('url') or '(none)'}")
        self.stdout.write(f"pending updates:  {info.get('pending_update_count', 0)}")
        self.stdout.write(f"allowed updates:  {', '.join(info.get('allowed_updates') or []) or '(the default)'}")
        if info.get('last_error_message'):
            # 403: the secret in the settings isn't the registered one (--set again); 404: a setting is missing.
            self.stdout.write(self.style.WARNING(f"last error:       {info['last_error_message']} (unix {info.get('last_error_date')})"))
