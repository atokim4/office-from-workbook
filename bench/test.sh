#!/bin/bash
# The whole suite in 12 processes, each with a database of its own. Usage: bench/test.sh [sqlite|mysql]
. "$(dirname "$0")/env.sh"; DBMS=${1:-sqlite}
parts=('every_row_ends' 'same_content_in_a_new' 'undo_leaves' 'very_same_file|previewed_twice|failure_half|money_changed' 'RulesTest' 'LedgerTest|KeyCheckTest|NamesTest' 'InvoicingTest|AccessTest' 'RoutesTest' 'FlowTest' 'RaceTest' 'GateCheckTest' 'DemoTest')
bad=0; pids=()
for i in "${!parts[@]}"; do
  d=$(db "$DBMS" "oap_test_$i") || exit 1
  DB_CONNECTION=$DBMS DB_DATABASE=$d php vendor/bin/phpunit --no-progress --filter "${parts[$i]}" >"$OUT/test-$DBMS-$i.log" 2>&1 & pids+=($!)
done
for i in "${!pids[@]}"; do wait "${pids[$i]}" || bad=1; echo "== ${parts[$i]}"; python3 -I bench/show.py "$OUT/test-$DBMS-$i.log"; done
exit $bad
