"""Prints a PHPUnit JSON report in a few lines."""
import json, sys
text = open(sys.argv[1]).read()
try:
    r = json.loads(text[text.index('{"tool"'):])
except ValueError:
    sys.exit(text[-2000:])
print(r["result"], r["tests"], "tests", r.get("assertions"), "assertions", r["duration_ms"], "ms")
for kind in ("error_details", "failure_details", "failures", "errors"):
    for e in r[kind] if isinstance(r.get(kind), list) else []:
        print("-", e["test"].split("::")[-1], "|", e["message"][:2500], "|", " ".join(x.split("/")[-1] for x in e.get("trace", [])[:3]))
