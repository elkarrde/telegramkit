# SPDX-License-Identifier: MPL-2.0
"""What to send: the parameters of sendMessage and editMessageText.

Texts are Telegram's HTML (escape() what people typed), shown without link previews, and cut to
one message's length. `rows` are the buttons under it: rows of button().
"""

from .text import fit


def message(chat, html, rows=None):
    return {'chat_id': chat, **_content(html, rows)}


def reply(update, html, rows=None):
    """In the chat, and forum topic, an update came from, as an answer to its message."""
    params = message(update.chat, html, rows)
    if update.message_id is not None:
        params['reply_parameters'] = {'message_id': update.message_id, 'allow_sending_without_reply': True}
    if update.thread is not None:
        params['message_thread_id'] = update.thread
    return params


def edit(chat, message_id, html, rows=None):
    """Replaces a message's text and buttons; without rows its buttons go."""
    return {'chat_id': chat, 'message_id': message_id, **_content(html, rows)}


def button(text, data=None, url=None):
    """One button: `data` comes back in update.data, a `url` opens."""
    if (data is None) == (url is None):
        raise ValueError('a button has either data or a url')
    if url is not None:
        return {'text': text, 'url': url}
    if not 1 <= len(data.encode()) <= 64:
        raise ValueError(f"a button's data is 1 to 64 bytes, not {len(data.encode())}")
    return {'text': text, 'callback_data': data}


def answer_with(method, params):
    """A call to ride in the answer to the webhook, instead of a request of its own. Telegram
    doesn't say whether it worked."""
    return {'method': method, **params}


def _content(html, rows):
    content = {'text': fit(html), 'parse_mode': 'HTML', 'link_preview_options': {'is_disabled': True}}
    if rows:
        content['reply_markup'] = {'inline_keyboard': rows}
    return content
