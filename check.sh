#!/usr/bin/env bash
# Every check, in one command: PHP and Python side by side. Run it before every commit.
#
#   ./check.sh          all of it
#   ./check.sh php      one language
#   ./check.sh python
#
# Needs Composer, Docker (the PHP tests run on PHP 8.3, in a container that has no network and
# sees this folder read-only) and uv (which fetches the Pythons and Djangos).
set -euo pipefail
cd "$(dirname "$0")"

# Each step says `|| return 1`: bash ignores `set -e` in what runs inside an `if`, as job() does.
php_checks() {
  [[ -x vendor/bin/phpunit ]] || composer install --no-interaction --quiet || return 1
  composer validate --strict --quiet || { echo "composer.json has a problem, or composer.lock is out of step: composer validate --strict" >&2; return 1; }
  php -d memory_limit=1G vendor/bin/phpstan analyse --no-progress --quiet || { php -d memory_limit=1G vendor/bin/phpstan analyse --no-progress; return 1; }
  docker run --rm --network none -u "$(id -u):$(id -g)" -v "$PWD:/app:ro" -w /app php:8.3-cli php vendor/bin/phpunit --no-progress || return 1
  composer audit --locked --quiet || echo "warning: composer audit has something to say (only the check tools)" >&2
}

python_tests() {      # the Python and Django of a server that uses this, or the newest
  for t in test_kit test_django; do
    PYTHONPATH=python:tests/python PYTHONDONTWRITEBYTECODE=1 PYTHONWARNINGS=error::DeprecationWarning:telegramkit \
      uv run --quiet --no-project --python "$1" --with "django==$2" --with requests python -m unittest -q "$t" || return 1
  done
}

job() { if out=$("${@:2}" 2>&1); then echo "ok   $1"; else echo "FAIL $1"; echo "$out"; return 1; fi; }

pids=()
if [[ "${1:-php}" == php ]]; then job "PHP 8.3" php_checks & pids+=($!); fi
if [[ "${1:-python}" == python ]]; then
  job "ruff" uvx --quiet ruff check python tests/python & pids+=($!)
  job "Python 3.10, Django 5.0" python_tests 3.10 5.0.6 & pids+=($!)
  job "Python 3.12, Django 5.2" python_tests 3.12 5.2.14 & pids+=($!)
  job "Python 3.13, Django 6.0" python_tests 3.13 '6.0.*' & pids+=($!)
fi
failed=0
for p in "${pids[@]}"; do wait "$p" || failed=1; done
((failed == 0)) && echo "all checks passed"
exit "$failed"
