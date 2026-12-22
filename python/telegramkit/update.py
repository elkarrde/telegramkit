# SPDX-License-Identifier: MPL-2.0
"""What Telegram sends to a webhook, and whether it was Telegram."""

import hmac
import json
import re

_URL = re.compile(r'https?://[^\s<>"]+', re.IGNORECASE)
_WEB = re.compile(r'https?://', re.IGNORECASE)


def secret_ok(secret, sent):
    """Whether a request came from Telegram: `secret` is the app's, `sent` what the header
    X-Telegram-Bot-Api-Secret-Token said. Without a secret in the app's settings, never."""
    # Bytes: compare_digest refuses str that isn't ASCII, and the header is the caller's.
    return bool(secret) and hmac.compare_digest(secret.encode(), (sent or '').encode('utf-8', 'surrogateescape'))


def secret_valid(secret):
    """Whether Telegram takes this as a webhook's secret."""
    return re.fullmatch(r'[A-Za-z0-9_-]{1,256}', secret or '') is not None


class Update:
    """One update: a message, a button pressed (`kind` 'callback'), or another kind (None).

    Every field is there, and None (text: '') when the update has none or it has the wrong type,
    so nothing that arrives can raise. For a button, chat and message_id are those of the message
    it is under, and `sender` is who pressed it.
    """

    def __init__(self, data):
        self.raw = data
        self.id = _int(data, 'update_id')
        self.callback = _dict(data, 'callback_query')
        self.message = _dict(self.callback, 'message') if self.callback is not None else _dict(data, 'message')
        self.kind = 'callback' if self.callback is not None else 'message' if self.message is not None else None

        origin = _dict(self.callback if self.callback is not None else self.message, 'from')
        self.sender = _int(origin, 'id')
        self.username = _str(origin, 'username')
        chat = _dict(self.message, 'chat')
        self.chat = _int(chat, 'id')
        self.chat_type = _str(chat, 'type')
        self.private = self.chat_type == 'private'
        self.message_id = _int(self.message, 'message_id')
        self.thread = _int(self.message, 'message_thread_id') if (self.message or {}).get('is_topic_message') is True else None
        self.data = _str(self.callback, 'data')
        self.callback_id = _str(self.callback, 'id')

        said = self.message if self.kind == 'message' else None
        text = _str(said, 'text')
        self.text = text if text is not None else _str(said, 'caption') or ''
        self.quoted = _dict(said, 'reply_to_message')   # as Telegram sent it; links() reads it too
        self.links = links(said)
        self.command, self.args = _command(text or '')

    @classmethod
    def parse(cls, body):
        """From a request's body; None when it isn't an update."""
        try:
            data = json.loads(body)
        except (ValueError, RecursionError):
            return None
        return cls(data) if isinstance(data, dict) else None


def links(message):
    """The web addresses in a message, each once: in its text or caption, then behind words.
    An address without https:// counts when it is all there is."""
    text = _str(message, 'text')
    entities = 'entities' if text is not None else 'caption_entities'
    text = text if text is not None else _str(message, 'caption') or ''
    found = []
    for url in _URL.findall(text):
        url = url.rstrip('.,;:!?\'"')
        while url.endswith(')') and url.count(')') > url.count('('):
            url = url[:-1].rstrip('.,;:!?\'"')
        found.append(url)
    behind = (message or {}).get(entities)
    for entity in behind if isinstance(behind, list) else []:
        if isinstance(entity, dict) and entity.get('type') == 'text_link' and _WEB.match(_str(entity, 'url') or ''):
            found.append(entity['url'])
    words = text.split()
    if not found and len(words) == 1 and '.' in words[0].strip('.') and not words[0].startswith('/'):
        found.append(words[0])
    return list(dict.fromkeys(found))


def _command(text):
    """'/Check@some_bot one two' is ('check', 'one two'); (None, '') when it isn't a command."""
    head, *rest = text.split(None, 1) or ['']
    name = head[1:].split('@', 1)[0].lower() if head.startswith('/') else ''
    return (name, rest[0].strip() if rest else '') if name else (None, '')


def _typed(data, key, kind):
    value = data.get(key) if isinstance(data, dict) else None
    return value if type(value) is kind else None   # not isinstance: True is an int


def _dict(data, key):
    return _typed(data, key, dict)


def _int(data, key):
    return _typed(data, key, int)


def _str(data, key):
    return _typed(data, key, str)
