#!/bin/sh
# يشغّل نسخة نظيفة من المنصة على SQLite محليًّا، ثم ينفّذ اختبار الرحلة الكاملة (يحتاج PHP 8.1+ و Python مع requests)
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
pkill -f "php -S 127.0.0.1:8765" 2>/dev/null; sleep 0.3
rm -rf /tmp/athar_run; mkdir -p /tmp/athar_run/site
(cd "$ROOT" && tar cf - --exclude=.git --exclude=tests --exclude=storage --exclude=app/config.php .) | (cd /tmp/athar_run/site && tar xf -)
(cd /tmp/athar_run/site && php -S 127.0.0.1:8765 -t . > /tmp/athar_run/server.log 2>&1 &)
sleep 1
python3 "$ROOT/tests/e2e.py"
