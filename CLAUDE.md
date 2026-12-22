# CLAUDE.md

What Telegram bots on a webhook have in common, in PHP and Python. Read README.md first.

## Rules

- **Small on purpose.** Only what at least two bots need. Commands, texts, who may use a bot, and
  storing chats belong to the app.
- **Both languages behave the same.** What any implementation must do goes in `cases/` (JSON), and both
  run it. A change in one language is a change in the case first, then in both.
- PHP 8.3 without other packages (shared hosting). Python 3.10 with `requests` only; Django stays in
  `telegramkit/django.py`. The oldest versions supported are in `check.sh`.
- **The token is in every address.** No error, log line or `repr` may repeat one.
- **Fail closed:** no secret in the settings means nobody gets in.
- Nothing that arrives from Telegram may raise: wrong types become null.
- This repo is public: no names of people, clients or private projects, no tokens, chat ids or addresses.
- Only code the owner wrote for their own projects goes in here, never commissioned work.
- MPL-2.0 SPDX header on every PHP and Python file.

## Working

`./check.sh` before every commit. After changing a guard, take it out and see a test fail: a test that
can't fail proves nothing. The version is in `pyproject.toml` and the tag; keep them the same.

Tagging a version: ask the owner first.
