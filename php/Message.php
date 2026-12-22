<?php
// SPDX-License-Identifier: MPL-2.0
declare(strict_types=1);

namespace TelegramKit;

/**
 * What to send: the parameters of sendMessage and editMessageText.
 *
 * Texts are Telegram's HTML (Text::escape() what people typed), shown without link previews, and
 * cut to one message's length. $rows are the buttons under it: rows of button() and link().
 */
final class Message
{
    /**
     * @param list<list<array<string, string>>> $rows
     * @return array<string, mixed>
     */
    public static function to(int $chat, string $html, array $rows = []): array
    {
        return ['chat_id' => $chat] + self::content($html, $rows);
    }

    /**
     * In the chat, and forum topic, an update came from, as an answer to its message.
     * @param list<list<array<string, string>>> $rows
     * @return array<string, mixed>
     */
    public static function reply(Update $update, string $html, array $rows = []): array
    {
        $params = ['chat_id' => $update->chat] + self::content($html, $rows);
        if ($update->messageId !== null) $params['reply_parameters'] = ['message_id' => $update->messageId, 'allow_sending_without_reply' => true];
        if ($update->thread !== null) $params['message_thread_id'] = $update->thread;
        return $params;
    }

    /**
     * Replaces a message's text and buttons; without rows its buttons go.
     * @param list<list<array<string, string>>> $rows
     * @return array<string, mixed>
     */
    public static function edit(int $chat, int $messageId, string $html, array $rows = []): array
    {
        return ['chat_id' => $chat, 'message_id' => $messageId] + self::content($html, $rows);
    }

    /**
     * A button; $data comes back in Update::$data.
     * @return array<string, string>
     */
    public static function button(string $text, string $data): array
    {
        $n = strlen($data);
        if ($n < 1 || $n > 64) throw new \InvalidArgumentException("a button's data is 1 to 64 bytes, not $n");
        return ['text' => $text, 'callback_data' => $data];
    }

    /**
     * A button that opens an address.
     * @return array<string, string>
     */
    public static function link(string $text, string $url): array
    {
        return ['text' => $text, 'url' => $url];
    }

    /**
     * @param list<list<array<string, string>>> $rows
     * @return array<string, mixed>
     */
    private static function content(string $html, array $rows): array
    {
        return ['text' => Text::fit($html), 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true]]
            + ($rows ? ['reply_markup' => ['inline_keyboard' => $rows]] : []);
    }
}
