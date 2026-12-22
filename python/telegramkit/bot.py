# SPDX-License-Identifier: MPL-2.0
"""Calls to the Bot API. The token is part of every address, so no error may repeat one."""

import logging
import time

import requests

log = logging.getLogger('telegramkit')


class ApiError(Exception):
    """Telegram refused, or didn't answer. `code` is its error code, or the HTTP status; 0: no answer."""

    def __init__(self, method, code, description):
        super().__init__(f'{method}: {code} {description}'.strip())
        self.method, self.code, self.description = method, code, description


class Bot:
    def __init__(self, token, base='https://api.telegram.org', timeout=8, max_wait=3):
        """max_wait: the longest pause (s) Telegram may ask for ("too many messages") that call()
        waits out, once, before it tries again."""
        if not token:
            raise ValueError('a bot needs its token')
        self._token, self._base, self.timeout, self.max_wait = token, base.rstrip('/'), timeout, max_wait

    def __repr__(self):
        return f'<Bot {self._token.split(":")[0]}>'

    def call(self, method, params=None, timeout=None):
        """The method's result; ApiError when there is none."""
        for last in (False, True):
            code, body = self._post(method, params or {}, timeout or self.timeout)
            if body.get('ok') is True:
                return body.get('result')
            extra = body.get('parameters')
            wait = extra.get('retry_after') if isinstance(extra, dict) else None
            if last or code != 429 or type(wait) is not int or not 0 <= wait <= self.max_wait:
                raise ApiError(method, code, self._clean(body.get('description') or 'no answer that makes sense'))
            time.sleep(wait)

    def attempt(self, method, params=None, timeout=None):
        """The same for calls that may fail: None then, and a line in the log."""
        try:
            return self.call(method, params, timeout)
        except ApiError as e:
            if 'message is not modified' not in e.description:   # an edit that changes nothing
                log.warning('%s', e)
            return None

    def _post(self, method, params, timeout):
        try:
            r = requests.post(f'{self._base}/bot{self._token}/{method}', json=params, timeout=timeout, allow_redirects=False)
        except requests.RequestException as e:
            raise ApiError(method, 0, self._clean(e)) from None
        try:
            body = r.json()
        except ValueError:
            body = None
        body = body if isinstance(body, dict) else {}
        code = body.get('error_code')
        return code if type(code) is int else r.status_code, body

    def _clean(self, text):
        return str(text).replace(self._token, '<token>')[:300]
