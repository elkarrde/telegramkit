# SPDX-License-Identifier: MPL-2.0
import io
import json
import unittest
from unittest import mock

import django
from django.conf import settings

from stand_in import TOKEN, Telegram, ok

settings.configure(ROOT_URLCONF=__name__, ALLOWED_HOSTS=['testserver'], SECRET_KEY='x',
                   TELEGRAM_BOT_TOKEN=TOKEN, TELEGRAM_WEBHOOK_SECRET='s3cret')
django.setup()

from django.core.management import CommandError, call_command  # noqa: E402
from django.test import Client, override_settings  # noqa: E402
from django.urls import path  # noqa: E402
from django.views.decorators.csrf import csrf_exempt  # noqa: E402

import telegramkit as tk  # noqa: E402
from telegramkit.django import WebhookCommand, webhook  # noqa: E402

handle, failed = mock.Mock(), None


@csrf_exempt
def view(request):
    return webhook(request, settings.TELEGRAM_BOT_TOKEN, settings.TELEGRAM_WEBHOOK_SECRET, handle, failed)


urlpatterns = [path('bot/', view, name='bot')]


class Command(WebhookCommand):
    host, route, updates = 'https://x.example', 'bot', ['message', 'callback_query']


class WebhookTests(unittest.TestCase):
    def setUp(self):
        global failed
        failed = None
        handle.reset_mock(side_effect=True, return_value=True)
        handle.return_value = None

    def post(self, body='{"update_id":1,"message":{"text":"hi"}}', secret='s3cret'):
        headers = {} if secret is None else {'HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN': secret}
        r = Client().post('/bot/', body, content_type='application/json', **headers)
        return r.status_code, r.content and json.loads(r.content) if r.status_code == 200 else None

    def test_who_may_call_it(self):
        self.assertEqual(self.post()[0], 200)
        handle.assert_called_once()
        for secret in ('wrong', '', None, 'š'):
            self.assertEqual(self.post(secret=secret)[0], 403)
        for missing in ('TELEGRAM_BOT_TOKEN', 'TELEGRAM_WEBHOOK_SECRET'):
            for nothing in (None, ''):
                with override_settings(**{missing: nothing}):
                    self.assertEqual([self.post()[0], self.post(secret='')[0], self.post(secret=None)[0]], [404] * 3)
        handle.assert_called_once()

    def test_what_it_answers(self):
        self.assertEqual(self.post(), (200, b''))
        self.assertEqual(handle.call_args.args[0].text, 'hi')
        handle.return_value = tk.answer_with('sendMessage', tk.message(1, 'yes'))
        self.assertEqual(self.post()[1]['method'], 'sendMessage')
        handle.reset_mock()
        self.assertEqual(self.post('[1]'), (200, b''))
        handle.assert_not_called()

    def test_a_failure_is_still_200(self):
        global failed
        handle.side_effect = RuntimeError('boom')
        with self.assertLogs('telegramkit', 'ERROR'):
            self.assertEqual(self.post(), (200, b''))
        failed = mock.Mock(return_value={'method': 'x'})
        self.assertEqual(self.post(), (200, {'method': 'x'}))
        self.assertEqual((failed.call_args.args[0].id, str(failed.call_args.args[1])), (1, 'boom'))
        failed.side_effect = RuntimeError('and again')
        with self.assertLogs('telegramkit', 'ERROR'):
            self.assertEqual(self.post(), (200, b''))


class CommandTests(unittest.TestCase):
    def run_it(self, *args, results=(), command=None):
        out, err = io.StringIO(), io.StringIO()
        with Telegram([ok(r) for r in results]) as t, \
                mock.patch('telegramkit.django.Bot', side_effect=lambda token, timeout: tk.Bot(token, t.base, timeout)):
            try:
                call_command(command or Command(), *args, stdout=out, stderr=err)
                error = ''
            except CommandError as e:
                error = str(e)
        self.assertNotIn('the-secret-token', out.getvalue() + err.getvalue() + error)
        return out.getvalue() + err.getvalue(), error, t

    def test_showing(self):
        said, error, t = self.run_it(results=[{'username': 'my_bot'}, {'url': '', 'pending_update_count': 2}])
        self.assertEqual((error, t.methods), ('', ['getMe', 'getWebhookInfo']))
        for x in ('@my_bot', '(none)', '  2', '(the default)'):
            self.assertIn(x, said)
        said, _, _ = self.run_it(results=[{'username': 'my_bot'}, {'last_error_message': 'Wrong response: 403', 'last_error_date': 5}])
        self.assertIn('Wrong response: 403 (unix 5)', said)

    def test_setting_and_removing(self):
        info = [{'username': 'my_bot'}, {'url': 'https://x.example/bot/'}]
        _, error, t = self.run_it('--set', results=[True, *info])
        self.assertEqual((error, t.methods[0], t.calls[0][1]), ('', 'setWebhook', {
            'url': 'https://x.example/bot/', 'secret_token': 's3cret', 'allowed_updates': ['message', 'callback_query'],
            'drop_pending_updates': True}))
        _, _, t = self.run_it('--set', '--url', 'https://y.example/', results=[True, *info])
        self.assertEqual(t.calls[0][1]['url'], 'https://y.example/')
        _, _, t = self.run_it('--delete', '--keep-pending', results=[True, *info])
        self.assertEqual((t.methods[0], t.calls[0][1]), ('deleteWebhook', {'drop_pending_updates': False}))

    def test_what_it_refuses(self):
        with override_settings(TELEGRAM_BOT_TOKEN=None):
            self.assertIn('TOKEN is not set', self.run_it()[1])
        for secret in (None, '', 'a b'):
            with override_settings(TELEGRAM_WEBHOOK_SECRET=secret):
                _, error, t = self.run_it('--set')
                self.assertTrue(error)
                self.assertEqual(t.calls, [])
        _, error, t = self.run_it('--set', '--url', 'http://x.example/')
        self.assertIn('https', error)
        self.assertEqual(t.calls, [])
        self.assertIn('500', self.run_it('--set')[1])   # Telegram refuses

    def test_warnings(self):
        class Careful(Command):
            def warnings(self):
                return ['nobody may use it']
        said, _, _ = self.run_it('--set', results=[True, {}, {}], command=Careful())
        self.assertIn('nobody may use it', said)


if __name__ == '__main__':
    unittest.main()
