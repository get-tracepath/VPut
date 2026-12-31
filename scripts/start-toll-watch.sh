#!/usr/bin/env bash
set -eu
# Separate browser dependencies from the frontend lockfile.
if [ ! -x /tmp/watch/node_modules/.bin/playwright ]; then
    npm install --prefix /tmp/watch --no-save --no-audit --no-fund playwright@1.58.2
fi
/tmp/watch/node_modules/.bin/playwright install chromium --only-shell
while true; do
    php artisan vput:check-tolls || echo 'Проверьте документы СЗКК' >&2
    php artisan vput:check-road-prices || echo 'Откройте отчёт о сверке тарифов' >&2
    sleep 86400
done
