# source me: the folder of the project, a place for logs, and one database per test process.
# MySQL is reached with DB_HOST/DB_PORT or DB_SOCKET, DB_USERNAME and DB_PASSWORD, as the app itself does; the user must be allowed to
# create databases and triggers. All databases made here are called oap_... and are emptied by the tests.
P=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd); OUT=${OUT:-$P/storage/logs/bench}; mkdir -p "$OUT"; cd "$P" || exit 1
php() { command php -d memory_limit=512M "$@"; }
# db <mysql|sqlite> <name>: makes the database and prints what DB_DATABASE should be
db() {
  if [ "$1" = sqlite ]; then rm -f "$OUT/$2.sqlite"*; : >"$OUT/$2.sqlite"; echo "$OUT/$2.sqlite"; return; fi
  php -r '$e = fn ($k, $d = "") => getenv($k) ?: $d; [$n] = array_slice($argv, 1);
    $at = $e("DB_SOCKET") ? "unix_socket=".$e("DB_SOCKET") : "host=".$e("DB_HOST", "127.0.0.1").";port=".$e("DB_PORT", "3306");
    (new PDO("mysql:$at", $e("DB_USERNAME", "root"), $e("DB_PASSWORD")))->exec("CREATE DATABASE IF NOT EXISTS `$n`");' "$2" >&2 && echo "$2"
}
