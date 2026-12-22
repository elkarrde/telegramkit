<?php
// SPDX-License-Identifier: MPL-2.0
declare(strict_types=1);

namespace TelegramKit;

/** Who may call the webhook. */
final class Webhook
{
    /**
     * Whether a request came from Telegram: $secret is the site's, $sent what the header
     * X-Telegram-Bot-Api-Secret-Token said. Without a secret in the site's settings, never.
     */
    public static function secretOk(?string $secret, ?string $sent): bool
    {
        return $secret !== null && $secret !== '' && hash_equals($secret, $sent ?? '');
    }

    /** Whether Telegram takes this as a webhook's secret. */
    public static function secretValid(?string $secret): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{1,256}$/D', $secret ?? '') === 1;
    }

    /**
     * The update in this request, or null: then the request is answered (401 for anyone but
     * Telegram, 200 for what isn't an update) and there is nothing to do.
     *
     * Answer 200 whatever happens after: Telegram sends an update again after anything else.
     */
    public static function receive(?string $secret): ?Update
    {
        if (!self::secretOk($secret, $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? null)) {
            http_response_code(401);
            return null;
        }
        http_response_code(200);
        return Update::parse((string)file_get_contents('php://input', false, null, 0, 1 << 20));
    }
}
