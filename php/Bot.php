<?php
// SPDX-License-Identifier: MPL-2.0
declare(strict_types=1);

namespace TelegramKit;

/** Calls to the Bot API. The token is part of every address, so no error may repeat one. */
final class Bot
{
    /**
     * @param int $maxWait the longest pause (s) Telegram may ask for ("too many messages") that
     *     call() waits out, once, before it tries again
     */
    public function __construct(#[\SensitiveParameter] private readonly string $token, private readonly string $base = 'https://api.telegram.org',
        private readonly int $timeout = 8, private readonly int $maxWait = 3)
    {
        if ($token === '') throw new \InvalidArgumentException('a bot needs its token');
    }

    /** @return array<string, string> without the token */
    public function __debugInfo(): array
    {
        return ['bot' => explode(':', $this->token)[0]];
    }

    /**
     * The method's result.
     * @param array<string, mixed> $params
     * @throws ApiError when there is none
     */
    public function call(string $method, array $params = [], ?int $timeout = null): mixed
    {
        for ($last = false;; $last = true) {
            [$code, $body] = $this->post($method, $params, $timeout ?? $this->timeout);
            if (($body['ok'] ?? null) === true) return $body['result'] ?? null;
            $wait = is_array($body['parameters'] ?? null) ? $body['parameters']['retry_after'] ?? null : null;
            if ($last || $code !== 429 || !is_int($wait) || $wait < 0 || $wait > $this->maxWait) {
                $says = $body['description'] ?? '';
                throw new ApiError($method, $code, $this->clean(is_string($says) && $says !== '' ? $says : 'no answer that makes sense'));
            }
            sleep($wait);
        }
    }

    /**
     * The same for calls that may fail: null then, and a line in the log.
     * @param array<string, mixed> $params
     */
    public function attempt(string $method, array $params = [], ?int $timeout = null): mixed
    {
        try {
            return $this->call($method, $params, $timeout);
        } catch (ApiError $e) {
            // An edit that changes nothing is no fault.
            if (!str_contains($e->description, 'message is not modified')) error_log('telegramkit ' . $e->getMessage());
            return null;
        }
    }

    /**
     * @param array<string, mixed> $params
     * @return array{int, array<mixed>}
     */
    private function post(string $method, array $params, int $timeout): array
    {
        $c = curl_init(rtrim($this->base, '/') . "/bot$this->token/$method");
        curl_setopt_array($c, [CURLOPT_POSTFIELDS => json_encode((object)$params, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => min($timeout, 4)]);
        $out = curl_exec($c);
        if (!is_string($out)) throw new ApiError($method, 0, $this->clean(curl_error($c)));
        $body = json_decode($out, true);
        $body = is_array($body) ? $body : [];
        return [is_int($body['error_code'] ?? null) ? $body['error_code'] : curl_getinfo($c, CURLINFO_RESPONSE_CODE), $body];
    }

    private function clean(string $text): string
    {
        return substr(str_replace($this->token, '<token>', $text), 0, 300);
    }
}
