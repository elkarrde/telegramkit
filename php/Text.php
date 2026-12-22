<?php
// SPDX-License-Identifier: MPL-2.0
declare(strict_types=1);

namespace TelegramKit;

/**
 * Message texts: Telegram's HTML, and its limit on a message's length.
 *
 * Telegram drops a message it can't read, or that is too long, as a whole. So text is cut
 * between lines, never inside one that could hold a tag: a tag must close on its own line.
 */
final class Text
{
    /** Characters in one message, as length() counts them. */
    public const int LIMIT = 4096;

    /** For Telegram's HTML. It knows few entities by name, so an apostrophe stays as it is. */
    public static function escape(string $s): string
    {
        return htmlspecialchars($s, ENT_COMPAT | ENT_HTML401 | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** As Telegram counts: without tags, in UTF-16 units (an emoji is two or more). */
    public static function length(string $html): int
    {
        return self::units(self::plain($html));
    }

    /**
     * The text as messages that each fit, cut between lines. A line too long for one message
     * loses its tags and is cut where it must be.
     * @return list<string>
     */
    public static function split(string $html, int $limit = self::LIMIT): array
    {
        $messages = [];
        $current = null;
        foreach (explode("\n", $html) as $line) {
            $pieces = self::length($line) <= $limit ? [$line] : self::cut(self::plain($line), $limit);
            foreach ($pieces as $piece) {       // two pieces of one line never fit together, so no line break gets in between
                $joined = $current === null ? $piece : "$current\n$piece";
                if (self::length($joined) <= $limit) {
                    $current = $joined;
                } else {
                    $messages[] = $current;
                    $current = $piece;
                }
            }
        }
        $messages[] = $current;
        $full = array_filter($messages, fn(?string $m) => $m !== null && preg_match('/\S/u', $m) === 1);
        return array_values(array_map(fn(string $m) => trim($m, "\n"), $full));
    }

    /** As much of the text as fits one message. */
    public static function fit(string $html, int $limit = self::LIMIT): string
    {
        return self::split($html, $limit)[0] ?? '';
    }

    private static function plain(string $html): string
    {
        return html_entity_decode((string)preg_replace('/<[^>]*>/', '', $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    // Without mbstring: bytes, less those that continue a character, and one more for each of four bytes.
    private static function units(string $s): int
    {
        return strlen($s) - (int)preg_match_all('/[\x80-\xbf]/', $s) + (int)preg_match_all('/[\xf0-\xf7]/', $s);
    }

    /** @return non-empty-list<string> */
    private static function cut(string $text, int $limit): array
    {
        $pieces = [];
        $piece = '';
        $n = 0;
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $c) {
            $size = self::units($c);
            if ($n + $size > $limit) {
                $pieces[] = self::escape($piece);
                $piece = '';
                $n = 0;
            }
            $piece .= $c;
            $n += $size;
        }
        return [...$pieces, self::escape($piece)];
    }
}
