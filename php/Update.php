<?php
// SPDX-License-Identifier: MPL-2.0
declare(strict_types=1);

namespace TelegramKit;

/**
 * One update: a message, a button pressed ($kind 'callback'), or another kind (null).
 *
 * Every field is there, and null ($text: '') when the update has none or it has the wrong type,
 * so nothing that arrives can throw. For a button, $chat and $messageId are those of the message
 * it is under, and $sender is who pressed it.
 */
final class Update
{
    public readonly ?int $id;
    public readonly ?string $kind;
    /** @var ?array<mixed> as Telegram sent it */
    public readonly ?array $message;
    public readonly ?int $chat;
    public readonly ?string $chatType;
    public readonly bool $private;
    public readonly ?int $sender;
    public readonly ?string $username;
    public readonly ?int $messageId;
    /** The forum topic. */
    public readonly ?int $thread;
    public readonly string $text;
    /** '/Check@some_bot one two' is the command 'check' with the args 'one two'. */
    public readonly ?string $command;
    public readonly string $args;
    /** What the button pressed holds. */
    public readonly ?string $data;
    public readonly ?string $callbackId;
    /** @var ?array<mixed> the message this one answers, as Telegram sent it; links() reads it too */
    public readonly ?array $quoted;
    /** @var list<string> */
    public readonly array $links;

    /** @param array<mixed> $raw */
    public function __construct(public readonly array $raw)
    {
        $this->id = self::int($raw, 'update_id');
        $callback = self::object($raw, 'callback_query');
        $this->message = $callback !== null ? self::object($callback, 'message') : self::object($raw, 'message');
        $this->kind = $callback !== null ? 'callback' : ($this->message !== null ? 'message' : null);

        $origin = self::object($callback ?? $this->message, 'from');
        $this->sender = self::int($origin, 'id');
        $this->username = self::string($origin, 'username');
        $chat = self::object($this->message, 'chat');
        $this->chat = self::int($chat, 'id');
        $this->chatType = self::string($chat, 'type');
        $this->private = $this->chatType === 'private';
        $this->messageId = self::int($this->message, 'message_id');
        $this->thread = ($this->message['is_topic_message'] ?? null) === true ? self::int($this->message, 'message_thread_id') : null;
        $this->data = self::string($callback, 'data');
        $this->callbackId = self::string($callback, 'id');

        $said = $callback === null ? $this->message : null;
        $text = self::string($said, 'text');
        $this->text = $text ?? self::string($said, 'caption') ?? '';
        $this->quoted = self::object($said, 'reply_to_message');
        $this->links = self::links($said);
        [$this->command, $this->args] = self::command($text ?? '');
    }

    /** From a request's body; null when it isn't an update. */
    public static function parse(string $body): ?self
    {
        $data = json_decode($body);
        return $data instanceof \stdClass ? new self((array)json_decode($body, true)) : null;
    }

    /**
     * The web addresses in a message, each once: in its text or caption, then behind words.
     * An address without https:// counts when it is all there is.
     * @param ?array<mixed> $message
     * @return list<string>
     */
    public static function links(?array $message): array
    {
        $text = self::string($message, 'text');
        $behind = $message[$text !== null ? 'entities' : 'caption_entities'] ?? null;
        $text ??= self::string($message, 'caption') ?? '';
        $found = [];
        preg_match_all('~https?://[^\s<>"]+~iu', $text, $m);
        foreach ($m[0] as $url) {
            $url = rtrim($url, '.,;:!?\'"');
            while (str_ends_with($url, ')') && substr_count($url, ')') > substr_count($url, '(')) $url = rtrim(substr($url, 0, -1), '.,;:!?\'"');
            $found[] = $url;
        }
        foreach (is_array($behind) ? $behind : [] as $entity) {
            $url = is_array($entity) && ($entity['type'] ?? null) === 'text_link' ? self::string($entity, 'url') : null;
            if ($url !== null && preg_match('~^https?://~i', $url)) $found[] = $url;
        }
        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (!$found && count($words) === 1 && str_contains(trim($words[0], '.'), '.') && $words[0][0] !== '/') $found[] = $words[0];
        return array_values(array_unique($found));
    }

    /** @return array{?string, string} */
    private static function command(string $text): array
    {
        return preg_match('~^\s*/([^\s@]+)\S*(?:\s+(.*?))?\s*$~isuD', $text, $m) ? [strtolower($m[1]), $m[2] ?? ''] : [null, ''];
    }

    /**
     * @param ?array<mixed> $data
     * @return ?array<mixed>
     */
    private static function object(?array $data, string $key): ?array
    {
        $v = $data[$key] ?? null;
        return is_array($v) && ($v === [] || !array_is_list($v)) ? $v : null;
    }

    /** @param ?array<mixed> $data */
    private static function int(?array $data, string $key): ?int
    {
        $v = $data[$key] ?? null;
        return is_int($v) ? $v : null;
    }

    /** @param ?array<mixed> $data */
    private static function string(?array $data, string $key): ?string
    {
        $v = $data[$key] ?? null;
        return is_string($v) ? $v : null;
    }
}
