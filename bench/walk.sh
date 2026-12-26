#!/bin/bash
# Three walks in a real browser, each with a database and a server of its own. Usage: bench/walk.sh [sqlite|mysql] [folder for pictures]
# Uses Chrome if it is installed. Otherwise: npx playwright install chromium, then PW_CHANNEL=chromium bench/walk.sh
. "$(dirname "$0")/env.sh"; DBMS=${1:-sqlite}; S=${2:-$OUT/shots}; mkdir -p "$S"
export APP_ENV=local APP_DEBUG=false APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= DB_CONNECTION=$DBMS DEMO_WORKBOOK=$OUT/today.xlsx
(cd practice && python3 demo.py "$DEMO_WORKBOOK" "$(TZ=Europe/London date +%F)") || exit 1
one() { # name port seeder script args...
  local d port=$2 seed=$3 pid r; d=$(db "$DBMS" "oap_walk_$1") || return 1; shift 3
  export DB_DATABASE=$d APP_URL=http://127.0.0.1:$port
  [ -z "$seed" ] || php artisan migrate:fresh --seed --seeder="$seed" --force -q || return 1
  (cd public && exec php -d memory_limit=512M -d upload_max_filesize=12M -d post_max_size=13M -S "127.0.0.1:$port" ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php) >"$OUT/serve-$port.log" 2>&1 & pid=$!
  for _ in $(seq 100); do curl -s -o /dev/null "127.0.0.1:$port/up" && break; sleep .1; done
  node "$@"; r=$?; kill $pid; return $r
}
cp database/demo/larkmoor-office.xlsx "$OUT/Larkmoor office.xlsx" # always the same numbers on the pictures
(one fresh 8124 OwnerSeeder tests/browser/import.mjs http://127.0.0.1:8124 "$OUT/Larkmoor office.xlsx" "$S") >"$OUT/walk-import.log" 2>&1 & a=$!
(one demo 8123 DatabaseSeeder tests/browser/office.mjs http://127.0.0.1:8123 "$S") >"$OUT/walk-office.log" 2>&1 & b=$!
(export DEMO=1 DEMO_FOLDER="$OUT/demo" DB_CONNECTION=sqlite; rm -rf "$OUT/demo"; unset DEMO_WORKBOOK; php artisan demo:prepare
  one public 8125 "" tests/browser/demo.mjs http://127.0.0.1:8125 "$S") >"$OUT/walk-demo.log" 2>&1 & c=$!
bad=0; wait $a || bad=1; wait $b || bad=1; wait $c || bad=1; cat "$OUT/walk-demo.log" "$OUT/walk-import.log" "$OUT/walk-office.log"; exit $bad
