<?php
// SPDX-License-Identifier: MPL-2.0
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use TelegramKit\Bot;

abstract class KitTestCase extends TestCase
{
    protected const TOKEN = '123456:the-secret-token';

    protected function setUp(): void
    {
        foreach (['answers', 'calls', 'log', 'secret'] as $f) if (is_file(WORK . "/$f")) unlink(WORK . "/$f");
    }

    /** @return array<string, mixed> */
    protected static function cases(string $name): array
    {
        return json_decode((string)file_get_contents(__DIR__ . "/../../cases/$name.json"), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @param list<array<string, mixed>> $answers as in cases/api.json */
    protected static function bot(array $answers, string $token = self::TOKEN): Bot
    {
        file_put_contents(WORK . '/answers', json_encode($answers));
        if (is_file(WORK . '/calls')) unlink(WORK . '/calls');
        return new Bot($token, 'http://127.0.0.1:' . PORT);
    }

    /** @return array<string, mixed> */
    protected static function ok(mixed $result): array
    {
        return ['status' => 200, 'body' => ['ok' => true, 'result' => $result]];
    }

    /**
     * @return list<array{path: string, type: ?string, body: string}>
     * @phpstan-impure
     */
    protected static function calls(): array
    {
        return is_file(WORK . '/calls') ? json_decode((string)file_get_contents(WORK . '/calls'), true) : [];
    }

    /** @phpstan-impure */
    protected static function log(): string
    {
        return is_file(WORK . '/log') ? (string)file_get_contents(WORK . '/log') : '';
    }
}
