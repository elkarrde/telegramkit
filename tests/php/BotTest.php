<?php
// SPDX-License-Identifier: MPL-2.0
declare(strict_types=1);

use TelegramKit\{ApiError, Bot, Message, Text};

final class BotTest extends KitTestCase
{
    public function testTheRequest(): void
    {
        self::bot([self::ok(true), self::ok(true)])->call('sendMessage', Message::to(5, 'Žuta'));
        [$call] = self::calls();
        self::assertSame(['/bot' . self::TOKEN . '/sendMessage', 'application/json'], [$call['path'], $call['type']]);
        self::assertSame('Žuta', json_decode($call['body'], true)['text']);
        self::bot([self::ok(true)])->call('getMe');
        self::assertSame('{}', self::calls()[0]['body']);
    }

    public function testNoAnswerAtAll(): void
    {
        $bot = new Bot(self::TOKEN, 'http://127.0.0.1:1');
        try {
            $bot->call('getMe');
            self::fail('no error');
        } catch (ApiError $e) {
            self::assertSame([0, 'getMe'], [$e->getCode(), $e->method]);
            self::assertStringNotContainsString('the-secret-token', "$e");
        }
        self::assertStringNotContainsString('the-secret-token', print_r($bot, true));
    }

    public function testAnAttemptMayFail(): void
    {
        ini_set('error_log', WORK . '/log');        // PHPUnit has its own for each test, and puts the old one back
        $refused = fn(string $why) => [['status' => 400, 'body' => ['ok' => false, 'error_code' => 400, 'description' => "Bad Request: $why " . self::TOKEN]]];
        self::assertSame(7, self::bot([self::ok(7)])->attempt('x'));
        self::assertNull(self::bot($refused('message is not modified'))->attempt('editMessageText'));
        self::assertSame('', self::log());
        self::assertNull(self::bot($refused('chat not found'))->attempt('sendMessage'));
        self::assertStringContainsString('sendMessage: 400 Bad Request: chat not found <token>', self::log());
    }

    public function testABotNeedsAToken(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Bot('');
    }

    public function testALongMessageIsCutToFit(): void
    {
        $line = str_repeat('<b>ž</b>', 100);
        $text = Message::to(1, implode("\n", array_fill(0, 60, $line)))['text'];
        self::assertSame(40 * 101 - 1, Text::length($text));
        self::assertStringEndsWith('</b>', $text);
    }
}
