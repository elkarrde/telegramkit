<?php
// SPDX-License-Identifier: MPL-2.0
declare(strict_types=1);

use TelegramKit\{ApiError, Message, Text, Update, Webhook};

// The cases every implementation must pass (cases/).
final class CasesTest extends KitTestCase
{
    public function testText(): void
    {
        $c = self::cases('text');
        foreach ($c['escape'] as [$given, $out]) self::assertSame($out, Text::escape($given));
        foreach ($c['length'] as [$html, $n]) self::assertSame($n, Text::length($html), $html);
        foreach ($c['split'] as $s) self::assertSame($s['out'], Text::split($s['html'], $s['limit']), $s['name']);
        foreach ($c['fit'] as $s) self::assertSame($s['out'], Text::fit($s['html'], $s['limit']), $s['html']);
    }

    public function testUpdates(): void
    {
        $c = self::cases('updates');
        foreach ($c['updates'] as $case) {
            $u = Update::parse((string)json_encode($case['update'] ?: new stdClass()));
            self::assertNotNull($u, $case['name']);
            self::assertEquals($case['is'], ['id' => $u->id, 'kind' => $u->kind, 'chat' => $u->chat, 'chat_type' => $u->chatType, 'private' => $u->private,
                'sender' => $u->sender, 'username' => $u->username, 'message_id' => $u->messageId, 'thread' => $u->thread, 'text' => $u->text,
                'command' => $u->command, 'args' => $u->args, 'data' => $u->data, 'callback_id' => $u->callbackId, 'links' => $u->links], $case['name']);
        }
        foreach ($c['not_updates'] as $body) self::assertNull(Update::parse($body), $body);
    }

    /**
     * @param ?list<list<array{string, string}>> $rows
     * @return list<list<array<string, string>>>
     */
    private static function rows(?array $rows): array
    {
        $button = fn(array $b) => str_starts_with($b[1], 'https:') ? Message::link($b[0], $b[1]) : Message::button($b[0], $b[1]);
        return array_map(fn(array $row) => array_map($button, $row), $rows ?? []);
    }

    public function testMessages(): void
    {
        $c = self::cases('messages');
        foreach ($c['reply'] as $r) {
            self::assertEquals($r['out'], Message::reply(new Update($r['update']), $r['html'], self::rows($r['rows'])), $r['name']);
        }
        self::assertEquals($c['message']['out'], Message::to($c['message']['chat'], $c['message']['html']));
        foreach ($c['edit'] as $e) self::assertEquals($e['out'], Message::edit($e['chat'], $e['message_id'], $e['html'], self::rows($e['rows'])), $e['name']);
        foreach ($c['button_data']['ok'] as $data) self::assertSame($data, Message::button('x', $data)['callback_data']);
        foreach ($c['button_data']['refused'] as $data) {
            try {
                Message::button('x', $data);
                self::fail("took '$data'");
            } catch (InvalidArgumentException) {
            }
        }
    }

    public function testWebhook(): void
    {
        $c = self::cases('webhook');
        foreach ($c['requests'] as $r) self::assertSame($r['ok'], Webhook::secretOk($r['secret'], $r['sent']), (string)json_encode($r));
        foreach ($c['secrets']['ok'] as $s) self::assertTrue(Webhook::secretValid($s), $s);
        foreach ($c['secrets']['refused'] as $s) self::assertFalse(Webhook::secretValid($s), $s);
    }

    public function testApi(): void
    {
        $c = self::cases('api');
        foreach ($c['calls'] as $case) {
            $bot = self::bot($case['answers'], $c['token']);
            try {
                $result = $bot->call('sendMessage', ['chat_id' => 1]);
                self::assertArrayHasKey('result', $case, $case['name']);
                self::assertSame($case['result'], $result, $case['name']);
            } catch (ApiError $e) {
                self::assertArrayHasKey('error', $case, $case['name'] . ': ' . $e->getMessage());
                self::assertSame($case['error']['code'], $e->getCode(), $case['name']);
                self::assertStringContainsString($case['error']['says'], $e->description, $case['name']);
                self::assertStringNotContainsString($c['token'], "$e", $case['name']);
            }
            self::assertCount($case['calls'], self::calls(), $case['name']);
        }
    }
}
