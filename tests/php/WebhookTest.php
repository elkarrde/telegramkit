<?php
// SPDX-License-Identifier: MPL-2.0
declare(strict_types=1);

use TelegramKit\WebhookCommand;

final class WebhookTest extends KitTestCase
{
    /**
     * @param list<string> $headers
     * @return array{int, string}
     */
    private function post(string $secret, string $body, array $headers): array
    {
        file_put_contents(WORK . '/secret', $secret);
        $c = curl_init('http://127.0.0.1:' . PORT . '/site');
        curl_setopt_array($c, [CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true]);
        $out = (string)curl_exec($c);
        return [curl_getinfo($c, CURLINFO_RESPONSE_CODE), $out];
    }

    public function testReceiving(): void
    {
        $body = '{"update_id":1,"message":{"text":"hi"}}';
        $h = 'X-Telegram-Bot-Api-Secret-Token';
        self::assertSame([200, '"hi"'], $this->post('s3cret', $body, ["$h: s3cret"]));
        self::assertSame([200, 'null'], $this->post('s3cret', 'not an update', ["$h: s3cret"]));
        foreach ([['s3cret', ["$h: wrong"]], ['s3cret', []], ['', []], ['', ["$h;"]]] as [$secret, $headers]) {
            self::assertSame([401, 'null'], $this->post($secret, $body, $headers));
        }
    }

    /**
     * @param list<string> $args
     * @param list<mixed> $results
     * @return array{int, string, list<array{string, mixed}>}
     */
    private function command(array $args, array $results = [], string $url = 'https://x.example/bot', string $secret = 's3cret'): array
    {
        $bot = self::bot(array_map(self::ok(...), $results));
        [$code, $said] = (new WebhookCommand($bot, $url, $secret, ['message', 'callback_query']))->run($args);
        self::assertStringNotContainsString('the-secret-token', $said);
        return [$code, $said, array_map(fn($c) => [basename($c['path']), json_decode($c['body'], true)], self::calls())];
    }

    public function testShowing(): void
    {
        [$code, $said, $calls] = $this->command([], [['username' => 'my_bot'], ['url' => '', 'pending_update_count' => 2]]);
        self::assertSame([0, [['getMe', []], ['getWebhookInfo', []]]], [$code, $calls]);
        foreach (['@my_bot', '(none)', '  2', '(the default)'] as $x) self::assertStringContainsString($x, $said);
        [, $said] = $this->command([], [['username' => 'my_bot'], ['url' => 'https://x.example/bot', 'last_error_message' => 'Wrong response: 401', 'last_error_date' => 5]]);
        self::assertStringContainsString('Wrong response: 401 (unix 5)', $said);
    }

    public function testSettingAndRemoving(): void
    {
        $info = [['username' => 'my_bot'], ['url' => 'https://x.example/bot']];
        [$code, , $calls] = $this->command(['--set'], [true, ...$info]);
        self::assertSame([0, ['setWebhook', ['url' => 'https://x.example/bot', 'secret_token' => 's3cret', 'allowed_updates' => ['message', 'callback_query'],
            'drop_pending_updates' => true]]], [$code, $calls[0]]);
        [, , $calls] = $this->command(['--delete', '--keep-pending'], [true, ...$info]);
        self::assertSame(['deleteWebhook', ['drop_pending_updates' => false]], $calls[0]);
    }

    public function testWhatItRefuses(): void
    {
        foreach ([[1, $this->command(['--set'], secret: '')], [1, $this->command(['--set'], url: 'http://x.example/')],
            [2, $this->command(['--set', '--delete'])], [2, $this->command(['--delete', '--set'])], [2, $this->command(['--sett'])]] as [$code, $did]) {
            self::assertSame([$code, []], [$did[0], $did[2]]);
        }
        self::assertSame(1, $this->command(['--set'], [])[0], 'Telegram refuses');
    }
}
