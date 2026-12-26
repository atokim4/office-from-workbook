#!/bin/bash
# Imports the 8 workbooks in sealed/ and compares each with its key. Usage: bench/sealed.sh [sqlite|mysql]
. "$(dirname "$0")/env.sh"; DBMS=${1:-sqlite}; d=$(db "$DBMS" oap_sealed) || exit 1; export SEALED_BOOKS=$P/sealed SEALED_RESULT=$OUT/sealed.json
DB_CONNECTION=$DBMS DB_DATABASE=$d php vendor/bin/phpunit --no-progress --filter SealedTest >"$OUT/sealed.log" 2>&1; r=$?
python3 -I bench/show.py "$OUT/sealed.log"; python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["sum"])' "$SEALED_RESULT"; exit $r
