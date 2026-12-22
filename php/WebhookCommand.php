<?php
// SPDX-License-Identifier: MPL-2.0
declare(strict_types=1);

namespace TelegramKit;

/** Shows, sets or removes the webhook from the command line, so that nobody has to type the token. */
final class WebhookCommand
{
    public const string USAGE = "usage: [--set | --delete] [--keep-pending]\n"
        . "  Shows the webhook. --set registers it and --delete removes it; both drop what Telegram\n  kept while there was none, unless --keep-pending.\n";

    /** @param list<string> $updates what your webhook reads: message, callback_query… */
    public function __construct(private readonly Bot $bot, private readonly string $url, #[\SensitiveParameter] private readonly string $secret,
        private readonly array $updates = ['message'])
    {
    }

    /**
     * @param list<string> $args without the script's name
     * @return array{int, string} the exit code, and what to print
     */
    public function run(array $args): array
    {
        $known = ['--set', '--delete', '--keep-pending'];
        if (array_diff($args, $known) || array_intersect(['--set', '--delete'], $args) === ['--set', '--delete']) return [2, self::USAGE];
        $drop = ['drop_pending_updates' => !in_array('--keep-pending', $args, true)];
        $said = '';
        try {
            if (in_array('--set', $args, true)) {
                if (!Webhook::secretValid($this->secret)) return [1, "The secret must be 1 to 256 characters of A-Z a-z 0-9 _ -.\n"];
                if (!str_starts_with($this->url, 'https://')) return [1, "Telegram only calls https addresses, not $this->url\n"];
                $this->bot->call('setWebhook', ['url' => $this->url, 'secret_token' => $this->secret, 'allowed_updates' => $this->updates] + $drop);
                $said = "Webhook set to $this->url\n";
            } elseif (in_array('--delete', $args, true)) {
                $this->bot->call('deleteWebhook', $drop);
                $said = "Webhook removed.\n";
            }
            return [0, $said . $this->show()];
        } catch (ApiError $e) {
            return [1, $said . $e->getMessage() . "\n"];
        }
    }

    private function show(): string
    {
        $me = (array)$this->bot->call('getMe');
        $info = (array)$this->bot->call('getWebhookInfo');
        $said = 'bot:              @' . ($me['username'] ?? '?')
            . "\nurl:              " . (($info['url'] ?? '') ?: '(none)')
            . "\npending updates:  " . ($info['pending_update_count'] ?? 0)
            . "\nallowed updates:  " . (implode(', ', $info['allowed_updates'] ?? []) ?: '(the default)') . "\n";
        // 401: the secret in the site's settings isn't the registered one (--set again).
        if (isset($info['last_error_message'])) $said .= "last error:       {$info['last_error_message']} (unix " . ($info['last_error_date'] ?? '?') . ")\n";
        return $said;
    }
}
