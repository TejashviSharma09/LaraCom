#!/usr/bin/env python3
"""Validate explicit operator evidence references, not the truth of external evidence."""
import json
import re
import sys
from pathlib import Path

template = json.loads(Path(__file__).with_name("evidence.example.json").read_text())
if len(sys.argv) != 2:
    sys.exit("Usage: check.py reviewed-evidence.json")
record = json.loads(Path(sys.argv[1]).read_text())
failures = []
if not re.fullmatch(r"[0-9a-f]{40}", record.get("release_sha", "")):
    failures.append("immutable release SHA required")
if record.get("environment") != "staging" or not str(record.get("reviewer", "")).strip():
    failures.append("staging environment and named reviewer required")
checks = record.get("checks", {})
for key in template["checks"]:
    value = checks.get(key)
    if not isinstance(value, str) or not value.strip() or value.strip().lower() in {"pass", "passed", "yes", "todo", "pending", "n/a"}:
        failures.append(f"{key}: specific evidence reference required")
if record.get("open_critical_high_findings") != []:
    failures.append("unresolved high/critical findings")
if record.get("live_commerce_authorized") is not False:
    failures.append("live commerce is outside this sandbox release")
if failures:
    print("\n".join(f"BLOCKED: {item}" for item in failures))
    sys.exit(1)
print("Evidence references present. Human review required; STAGING ONLY.")
