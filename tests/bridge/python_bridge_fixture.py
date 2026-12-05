"""Fake subprocess for testing the PHP bridge without network access."""
import json
import os
import sys
import time

case = os.environ["SA_BRIDGE_CASE"]
payload = json.load(sys.stdin)
if case == "stderr":
    sys.stderr.write("X" * (1024 * 1024))
    sys.stderr.flush()
elif case == "oversized":
    print("X" * 262145)
    sys.exit(0)
elif case == "camera_diagnostic":
    assert 0 < payload["camera_budget"] <= 5
    print(json.dumps({"ok": False, "error": "Délai photo fictif",
                      "diagnostic": {"failure": "timeout"}}))
    sys.exit(0)
elif case == "invalid":
    print("{")
    sys.exit(0)
elif case in {"timeout", "closed"}:
    if case == "closed":
        os.close(1)
        os.close(2)
    time.sleep(10)

print(json.dumps({"ok": True, "panel_id": payload["panel_id"], "state": "partielle"}))
sys.exit(7 if case == "exit" else 0)
