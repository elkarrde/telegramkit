# SPDX-License-Identifier: MPL-2.0
import json
import traceback
import unittest

import telegramkit as tk
from stand_in import TOKEN, Telegram, cases, ok


class Cases(unittest.TestCase):
    """The cases every implementation must pass (cases/)."""

    maxDiff = None

    def test_text(self):
        c = cases('text')
        for given, out in c['escape']:
            self.assertEqual(tk.escape(given), out)
        for html, n in c['length']:
            self.assertEqual(tk.length(html), n, html)
        for s in c['split']:
            self.assertEqual(tk.split(s['html'], s['limit']), s['out'], s['name'])
        for s in c['fit']:
            self.assertEqual(tk.fit(s['html'], s['limit']), s['out'], s['html'])

    def test_updates(self):
        c = cases('updates')
        for case in c['updates']:
            update = tk.Update.parse(json.dumps(case['update']).encode())
            self.assertEqual({k: getattr(update, k) for k in case['is']}, case['is'], case['name'])
        for body in c['not_updates']:
            self.assertIsNone(tk.Update.parse(body.encode()), body)
        self.assertIsNone(tk.Update.parse(b'\xff{}'))

    def test_messages(self):
        c = cases('messages')

        def rows(given):
            return given and [[tk.button(t, **{'url' if d.startswith('https:') else 'data': d}) for t, d in row] for row in given]
        for r in c['reply']:
            self.assertEqual(tk.reply(tk.Update(r['update']), r['html'], rows(r['rows'])), r['out'], r['name'])
        self.assertEqual(tk.message(c['message']['chat'], c['message']['html']), c['message']['out'])
        for e in c['edit']:
            self.assertEqual(tk.edit(e['chat'], e['message_id'], e['html'], rows(e['rows'])), e['out'], e['name'])
        for data in c['button_data']['ok']:
            self.assertEqual(tk.button('x', data)['callback_data'], data)
        for data in c['button_data']['refused']:
            with self.assertRaises(ValueError):
                tk.button('x', data)

    def test_webhook(self):
        c = cases('webhook')
        for r in c['requests']:
            self.assertIs(tk.secret_ok(r['secret'], r['sent']), r['ok'], r)
        for s in c['secrets']['ok']:
            self.assertTrue(tk.secret_valid(s), s)
        for s in [*c['secrets']['refused'], None]:
            self.assertFalse(tk.secret_valid(s), s)

    def test_api(self):
        c = cases('api')
        for case in c['calls']:
            with self.subTest(case['name']), Telegram(case['answers']) as t:
                bot = tk.Bot(c['token'], base=t.base)
                if 'result' in case:
                    self.assertEqual(bot.call('sendMessage', {'chat_id': 1}), case['result'])
                else:
                    with self.assertRaises(tk.ApiError) as e:
                        bot.call('sendMessage', {'chat_id': 1})
                    self.assertEqual(e.exception.code, case['error']['code'])
                    self.assertIn(case['error']['says'], e.exception.description)
                    self.assertNotIn(c['token'], ''.join(traceback.format_exception(e.exception)))
                self.assertEqual(len(t.calls), case['calls'])


class BotTests(unittest.TestCase):
    def test_the_request(self):
        with Telegram([ok(True)] * 2) as t:
            bot = tk.Bot(TOKEN, base=t.base + '/')
            bot.call('sendMessage', tk.message(5, 'Žuta'))
            bot.call('getMe')
        self.assertEqual(t.calls[0][0], f'/bot{TOKEN}/sendMessage')
        self.assertEqual((t.calls[0][1]['text'], t.calls[1][1]), ('Žuta', {}))

    def test_no_answer_at_all(self):
        bot = tk.Bot(TOKEN, base='http://127.0.0.1:1')
        with self.assertRaises(tk.ApiError) as e:
            bot.call('getMe')
        self.assertEqual((e.exception.code, e.exception.method), (0, 'getMe'))
        self.assertNotIn('the-secret-token', ''.join(traceback.format_exception(e.exception)) + repr(bot))

    def test_an_attempt_may_fail(self):
        def refused(why):
            return {'status': 400, 'body': {'ok': False, 'error_code': 400, 'description': f'Bad Request: {why} {TOKEN}'}}
        with Telegram([ok(7), refused('message is not modified'), refused('chat not found')]) as t:
            bot = tk.Bot(TOKEN, base=t.base)
            with self.assertNoLogs('telegramkit'):
                self.assertEqual(bot.attempt('x'), 7)
                self.assertIsNone(bot.attempt('editMessageText'))
            with self.assertLogs('telegramkit', 'WARNING') as logs:
                self.assertIsNone(bot.attempt('sendMessage'))
        self.assertIn('sendMessage: 400 Bad Request: chat not found <token>', logs.output[0])

    def test_a_bot_needs_a_token(self):
        for token in (None, ''):
            with self.assertRaises(ValueError):
                tk.Bot(token)

    def test_a_button_is_one_thing(self):
        for wrong in ({}, {'data': 'x', 'url': 'https://x.example/'}):
            with self.assertRaises(ValueError):
                tk.button('x', **wrong)

    def test_a_long_message_is_cut_to_fit(self):
        text = tk.message(1, '\n'.join(['<b>ž</b>' * 100] * 60))['text']
        self.assertEqual(tk.length(text), 40 * 101 - 1)
        self.assertTrue(text.endswith('</b>'))


if __name__ == '__main__':
    unittest.main()
