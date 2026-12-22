# SPDX-License-Identifier: MPL-2.0
"""A stand-in for Telegram's servers: gives its answers in turn and notes each call."""

import json
import threading
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path

TOKEN = '123456:the-secret-token'


def cases(name):
    return json.loads((Path(__file__).parents[2] / 'cases' / f'{name}.json').read_text(encoding='utf-8'))


def ok(result):
    return {'status': 200, 'body': {'ok': True, 'result': result}}


class Telegram:
    def __init__(self, answers):
        self.answers, self.calls = answers, []

    def __enter__(self):
        me = self

        class Handler(BaseHTTPRequestHandler):
            def do_POST(self):
                body = self.rfile.read(int(self.headers.get('Content-Length', 0)))
                me.calls.append((self.path, json.loads(body)))
                answer = me.answers[len(me.calls) - 1] if len(me.calls) <= len(me.answers) else {'status': 500, 'body': 'one call too many'}
                out = answer['body'] if isinstance(answer['body'], str) else json.dumps(answer['body'])
                self.send_response(answer['status'])
                if 'location' in answer:
                    self.send_header('Location', answer['location'])
                self.send_header('Content-Length', str(len(out.encode())))
                self.end_headers()
                self.wfile.write(out.encode())

            do_GET = do_POST

            def log_message(self, *args):
                pass

        self.server = HTTPServer(('127.0.0.1', 0), Handler)
        self.base = f'http://127.0.0.1:{self.server.server_port}'
        threading.Thread(target=self.server.serve_forever, kwargs={'poll_interval': 0.02}, daemon=True).start()
        return self

    def __exit__(self, *exc):
        self.server.shutdown()
        self.server.server_close()

    @property
    def methods(self):
        return [path.rsplit('/', 1)[1] for path, _ in self.calls]
