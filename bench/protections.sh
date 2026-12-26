#!/bin/bash
# Takes out each protection in turn, in copies of the project side by side; a named test must fail. Usage: bench/protections.sh [copies] [mysql|sqlite]
# On SQLite "one import at a time" is reported as missed: SQLite lets one writer in at a time anyway, so that lock only matters on MySQL.
. "$(dirname "$0")/env.sh"; N=${1:-4}; export DB_CONNECTION=${2:-mysql} APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=
COPIES=$(mktemp -d); trap 'rm -rf "$COPIES"' EXIT; bad=0; pids=()
for s in $(seq 0 $((N-1))); do
  c=$COPIES/$s; mkdir "$c"; d=$(db "$DB_CONNECTION" "oap_cut_$s") || exit 1
  tar cf - --exclude=./node_modules --exclude=./.git --exclude=./storage/app/private --exclude=./storage/logs/bench . | tar xf - -C "$c"
  (cd "$c" && export DB_DATABASE=$d && php artisan migrate:fresh --force -q && php bench/protections.php "$s" "$N" "$d" >"$OUT/cut-$s.log" 2>&1) & pids+=($!)
done
for p in "${pids[@]}"; do wait "$p" || bad=1; done
for s in $(seq 0 $((N-1))); do cat "$OUT/cut-$s.log"; done | sort | tee "$OUT/cuts.log"; echo "$(grep -c ^noticed "$OUT/cuts.log") noticed, $(grep -vc ^noticed "$OUT/cuts.log") not"; exit $bad
