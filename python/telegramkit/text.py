# SPDX-License-Identifier: MPL-2.0
"""Message texts: Telegram's HTML, and its limit on a message's length.

Telegram drops a message it can't read, or that is too long, as a whole. So text is cut
between lines, never inside one that could hold a tag: a tag must close on its own line.
"""

import html as _html
import re

LIMIT = 4096   # characters in one message, as length() counts them
_TAG = re.compile(r'<[^>]*>')


def escape(value):
    """For Telegram's HTML. It knows few entities by name, so an apostrophe stays as it is."""
    return str(value).replace('&', '&amp;').replace('<', '&lt;').replace('>', '&gt;').replace('"', '&quot;')


def length(html):
    """As Telegram counts: without tags, in UTF-16 units (an emoji is two or more)."""
    return _units(_plain(html))


def split(html, limit=LIMIT):
    """The text as messages that each fit, cut between lines. A line too long for one message
    loses its tags and is cut where it must be."""
    messages, current = [], None
    for line in html.split('\n'):
        pieces = [line] if length(line) <= limit else _cut(_plain(line), limit)
        for piece in pieces:   # two pieces of one line never fit together, so no line break gets in between
            joined = piece if current is None else f'{current}\n{piece}'
            if length(joined) <= limit:
                current = joined
            else:
                messages.append(current)
                current = piece
    messages.append(current)
    return [m.strip('\n') for m in messages if m and m.strip()]


def fit(html, limit=LIMIT):
    """As much of the text as fits one message."""
    return next(iter(split(html, limit)), '')


def _plain(html):
    return _html.unescape(_TAG.sub('', html))


def _units(text):
    return len(text) + sum(c > '\uffff' for c in text)


def _cut(text, limit):
    pieces, start, n = [], 0, 0
    for i, c in enumerate(text):
        size = _units(c)
        if n + size > limit:
            pieces.append(escape(text[start:i]))
            start, n = i, 0
        n += size
    return [*pieces, escape(text[start:])]
