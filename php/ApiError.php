<?php
// SPDX-License-Identifier: MPL-2.0
declare(strict_types=1);

namespace TelegramKit;

/** Telegram refused, or didn't answer. The code is its error code, or the HTTP status; 0: no answer. */
final class ApiError extends \RuntimeException
{
    public function __construct(public readonly string $method, int $code, public readonly string $description)
    {
        parent::__construct(trim("$method: $code $description"), $code);
    }
}
