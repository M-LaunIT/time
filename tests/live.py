"""Read-only smoke test of the deployed app. Never creates a user or time entries."""
from __future__ import annotations

import json
import os
import sys
import urllib.error
import urllib.request

BASE = (sys.argv[1] if len(sys.argv) > 1 else os.environ.get("TIME_APP_URL", "")).rstrip("/")
if not BASE.startswith("https://"):
    raise SystemExit("Aufruf: python tests/live.py https://zeit.example.org")


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, request, fp, code, message, headers, new_url):
        return None


def get(url):
    try:
        response = urllib.request.build_opener(NoRedirect()).open(url, timeout=25)
    except urllib.error.HTTPError as error:
        response = error
    return response.status, response.headers, response.read()


status, headers, body = get(BASE + "/")
assert status == 200, f"HTTPS index returned {status}"
assert b"LAUN IT" in body
assert "script-src 'self'" in headers.get("Content-Security-Policy", "")
assert "no-store" in headers.get("Cache-Control", "")
cookie = headers.get("Set-Cookie", "").lower()
assert "secure" in cookie and "httponly" in cookie and "samesite=lax" in cookie
assert headers.get("Strict-Transport-Security")
print("PASS: HTTPS, index, CSP, HSTS, private cache policy and secure session cookie")

status, headers, _ = get(BASE.replace("https://", "http://", 1) + "/")
redirects = status in (301, 302, 307, 308) and headers.get("Location", "").startswith(BASE)
disabled = status in (403, 404, 410)
assert redirects or disabled, f"HTTP must redirect or be unavailable, got {status}"
status_api, _, _ = get(BASE.replace("https://", "http://", 1) + "/api.php?action=bootstrap")
assert status_api in (301, 302, 307, 308, 403, 404, 410), "API must not operate over HTTP"
print("PASS: HTTP redirects to HTTPS" if redirects else "PASS: HTTP has no app mapping; app and API are available exclusively over HTTPS")

status, _, body = get(BASE + "/api.php?action=bootstrap")
assert status == 200
data = json.loads(body)
assert data["authenticated"] is False
assert isinstance(data["initialized"], bool)
assert "clients" not in data and "entries" not in data and "user" not in data
print("PASS: API/database available; anonymous response contains no customer or time data")
print("Owner setup: " + ("already completed" if data["initialized"] else "ready for the owner's one-time setup"))

status, _, _ = get(BASE + "/api.php?action=entries")
assert status == 401
print("PASS: times require login")

for path in ["/app/bootstrap.php", "/app/domain.php", "/_Old/", "/.htaccess"]:
    status, _, _ = get(BASE + path)
    assert status == 403, f"Private path {path} returned {status}"
print("PASS: source internals, archives and dotfiles are forbidden")

for path, kind in [("/assets/style.css", "text/css"), ("/assets/app.js", "javascript"), ("/assets/icon.svg", "image/svg+xml")]:
    status, headers, _ = get(BASE + path)
    assert status == 200 and kind in headers.get("Content-Type", ""), f"Asset failed: {path}"
print("PASS: all frontend assets available with correct content types")
