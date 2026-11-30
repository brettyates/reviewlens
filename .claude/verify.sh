#!/usr/bin/env bash
# Runs every check the project relies on; called by the global Stop hook and at the end of
# every phase. Exit 3 = environment unavailable (Postgres down), so the hook reports it
# instead of sending Claude off to "fix" a database that simply isn't running.
set -o pipefail
cd "$(git rev-parse --show-toplevel)" || exit 1

PGHOST=${PGHOST:-127.0.0.1}
PGPORT=${PGPORT:-5432}
if ! pg_isready -q -h "$PGHOST" -p "$PGPORT"; then
  echo "Postgres not reachable at $PGHOST:$PGPORT; start it, then re-run."
  exit 3
fi

# PHPUnit's <env> doesn't override $_SERVER, which Laravel reads, so scrub exported
# vars that would silently beat phpunit.xml. config:clear drops any cached config.
clean_env() { env -u APP_ENV -u SESSION_DRIVER -u CACHE_STORE -u QUEUE_CONNECTION -u DB_DATABASE "$@"; }

vendor/bin/pint --test                                               || exit 1
clean_env php artisan config:clear --ansi                            || exit 1
clean_env vendor/bin/phpstan analyse --no-progress --memory-limit=1G || exit 1
npm run check                                                        || exit 1
npm run types:check                                                  || exit 1
npm run build                                                        || exit 1
clean_env php artisan test --stop-on-failure                         || exit 1
echo "All checks passed."
