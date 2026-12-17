from __future__ import annotations

import http.cookiejar
import json
import os
import secrets
import shutil
import socket
import sqlite3
import subprocess
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
PHP = Path(os.environ.get("TIME_PHP") or shutil.which("php") or "php")
checks = 0


def check(condition: bool, message: str) -> None:
    global checks
    checks += 1
    if not condition:
        raise AssertionError(message)


class Client:
    def __init__(self, base: str):
        self.base = base
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
        self.csrf = ""

    def call(self, action, data=None, expected=200, **params):
        request = urllib.request.Request(self.base + "/api.php?" + urllib.parse.urlencode({"action": action, **params}))
        if data is not None:
            request.data = json.dumps(data).encode()
            request.add_header("Content-Type", "application/json")
            request.add_header("X-CSRF-Token", self.csrf)
        try:
            response = self.opener.open(request, timeout=15)
        except urllib.error.HTTPError as error:
            response = error
        body = response.read().decode("utf-8-sig")
        check(response.status == expected, f"{action}: HTTP {response.status}, expected {expected}: {body[:200]}")
        if "application/json" in response.headers.get("Content-Type", ""):
            result = json.loads(body)
            if action == "bootstrap" and "csrf" in result:
                self.csrf = result["csrf"]
            return result
        return body


def run():
    storage = ROOT / ".local" / ("integration-" + secrets.token_hex(4))
    storage.mkdir(parents=True)
    setup_key = secrets.token_hex(32)
    (storage / "setup.key").write_text(setup_key, encoding="ascii")
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    env = {**os.environ, "TIME_ENV": "development", "TIME_STORAGE_DIR": str(storage)}
    php_options = []
    if (PHP.parent / "ext/php_pdo_sqlite.dll").is_file():
        php_options = ["-n", "-d", f"extension_dir={PHP.parent / 'ext'}", "-d", "extension=pdo_sqlite", "-d", "extension=sqlite3"]
    command = [str(PHP), *php_options, "-S", f"127.0.0.1:{port}", "-t", str(ROOT / "web"), str(ROOT / "tests/router.php")]
    log = (storage / "server.log").open("w", encoding="utf-8")
    server = subprocess.Popen(command, env=env, stdout=log, stderr=log, creationflags=getattr(subprocess, "CREATE_NO_WINDOW", 0))
    base = f"http://127.0.0.1:{port}"
    try:
        for _ in range(80):
            try:
                with socket.create_connection(("127.0.0.1", port), timeout=.1):
                    break
            except OSError:
                time.sleep(.1)
        alice, other, anonymous = Client(base), Client(base), Client(base)
        check(not alice.call("bootstrap")["initialized"], "New install is unclaimed")
        anonymous.call("entries", expected=401)
        alice.call("setup", {"setup_key": "wrong", "username": "martin", "display_name": "Martin", "password": "Integration-test-1234"}, expected=403)
        alice.call("setup", {"setup_key": setup_key, "username": "martin", "display_name": "Martin", "password": "Integration-test-1234"})
        check(not (storage / "setup.key").exists(), "Setup key removed after use")
        check(alice.call("bootstrap")["authenticated"], "Owner authenticated")
        alice.call("setup", {"setup_key": setup_key}, expected=409)
        alice.call("client_save", {"name": "Testkunde Alpha", "note": "<script>alert(1)</script>"})
        alice.call("client_save", {"name": "Testkunde Alpha"}, expected=409)
        alice.call("client_save", {"name": "Testkunde Beta"})
        data = alice.call("bootstrap")
        first, second = data["clients"]
        alice.call("project_save", {"client_id": first["id"], "name": "Website"})
        project = alice.call("bootstrap")["projects"][0]
        csrf = alice.csrf
        alice.csrf = ""
        alice.call("entry_save", {}, expected=419)
        alice.csrf = csrf
        entry_data = {"client_id": first["id"], "project_id": project["id"], "description": "Beratung", "date": "2026-12-17", "mode": "duration", "duration": "1:30", "request_key": secrets.token_hex(16)}
        saved = alice.call("entry_save", entry_data)
        retry = alice.call("entry_save", entry_data)
        check(saved["id"] == retry["id"], "Retry of the same draft is idempotent")
        alice.call("entry_save", {**entry_data, "description": "Changed after save"}, expected=409)
        alice.call("entry_save", {**entry_data, "client_id": second["id"]}, expected=422)
        alice.call("entry_save", {**entry_data, "duration": "1:75"}, expected=422)
        alice.call("entry_save", {**entry_data, "date": "2026-02-30"}, expected=422)
        alice.call("entry_save", {**entry_data, "mode": "range", "date": "2026-03-29", "start_time": "01:30", "end_time": "03:30", "request_key": secrets.token_hex(16)})
        alice.call("entry_save", {**entry_data, "mode": "range", "date": "2026-03-29", "start_time": "02:30", "end_time": "03:30"}, expected=422)
        result = alice.call("entries", **{"from": "2026-01-01", "to": "2026-12-31"})
        check(result["count"] == 2 and result["total_seconds"] == 9000, "Range, decimal duration and DST totals")
        current = next(entry for entry in result["entries"] if entry["id"] == saved["id"])
        updated = {**entry_data, "id": current["id"], "version": current["version"], "duration": "2,25"}
        alice.call("entry_save", updated)
        alice.call("entry_save", updated, expected=409)
        filtered = alice.call("entries", **{"from": "2026-01-01", "to": "2026-12-31", "search": "Beratung"})
        check(filtered["count"] == 2, "Search matches descriptions")
        alice.call("client_archive", {"id": first["id"], "version": first["version"], "archived": True})
        alice.call("entry_save", {**entry_data, "request_key": secrets.token_hex(16)}, expected=422)
        archived = alice.call("bootstrap")["clients"][1]
        check(archived["name"] == first["name"], "Archived customer remains available")
        current = alice.call("entries", **{"from": "2026-12-01", "to": "2026-12-31"})["entries"][0]
        alice.call("entry_save", {**entry_data, "id": current["id"], "version": current["version"], "duration": "1,5"})
        alice.call("client_archive", {"id": first["id"], "version": archived["version"], "archived": False})
        other.call("bootstrap")
        other.call("login", {"username": "martin", "password": "Integration-test-1234"})
        other.call("bootstrap")
        alice.call("timer_start", {"client_id": first["id"], "project_id": project["id"], "description": "Gerätewechsel"})
        other.call("timer_start", {"client_id": second["id"]}, expected=409)
        timer = other.call("bootstrap")["timer"]
        check(timer["client_id"] == first["id"], "Timer visible in second session")
        other.call("timer_stop", {"token": "old-token"}, expected=409)
        client = next(item for item in alice.call("bootstrap")["clients"] if item["id"] == first["id"])
        alice.call("client_archive", {"id": client["id"], "version": client["version"], "archived": True}, expected=422)
        # A long-running timer crosses midnight. Direct DB setup is local test data only.
        started = int(time.time()) - 25 * 3600
        connection = sqlite3.connect(storage / "time.sqlite")
        connection.execute("UPDATE timer SET started_at=? WHERE id=1", (started,))
        connection.commit()
        connection.close()
        stopped = other.call("timer_stop", {"token": timer["token"]})
        check(stopped["saved_entries"] >= 2, "Long timer split by work date")
        other.call("timer_stop", {"token": timer["token"]}, expected=409)
        check(alice.call("bootstrap")["timer"] is None, "Timer stopped on both devices")
        rows = alice.call("entries", **{"from": "2000-01-01", "to": "2100-12-31"})["entries"]
        timer_rows = [row for row in rows if row["mode"] == "timer"]
        check(abs(sum(row["duration_seconds"] for row in timer_rows) - 25 * 3600) < 5, "No elapsed seconds lost across midnight")
        test_timer = timer_rows[0]
        alice.call("entry_save", {"id": test_timer["id"], "version": test_timer["version"], "client_id": first["id"], "project_id": project["id"], "description": "Geändert", "date": test_timer["work_date"], "mode": "timer"})
        after = alice.call("entries", **{"from": "2000-01-01", "to": "2100-12-31"})["entries"]
        check(next(row for row in after if row["id"] == test_timer["id"])["duration_seconds"] == test_timer["duration_seconds"], "Timer description edit preserves seconds")
        alice.call("entry_save", {**entry_data, "description": '=HYPERLINK("bad")', "request_key": secrets.token_hex(16)})
        csv = alice.call("export", **{"from": "2000-01-01", "to": "2100-12-31"})
        check("'=HYPERLINK" in csv, "CSV formula injection prevented")
        check("Stunden (dezimal)" in csv and "1,5000" in csv, "CSV contains exact decimal hours")
        alice.call("person_save", {"name": "Alex Beispiel", "kind": "colleague", "note": "Kollege"})
        alice.call("person_save", {"name": "Pat Partner", "kind": "partner"})
        alice.call("person_save", {"name": "Alex Beispiel", "kind": "colleague"}, expected=409)
        alice.call("person_save", {"name": "Invalid", "kind": "admin"}, expected=422)
        people = alice.call("bootstrap")["people"]
        colleague, partner = people
        check(colleague["kind"] == "colleague" and partner["kind"] == "partner", "Both person kinds are retained")
        person_data = {**entry_data, "person_id": colleague["id"], "duration": "0:45", "request_key": secrets.token_hex(16)}
        person_entry = alice.call("entry_save", person_data)
        alice.call("entry_save", {**person_data, "person_id": 999999, "request_key": secrets.token_hex(16)}, expected=422)
        person_rows = alice.call("entries", **{"from": "2000-01-01", "to": "2100-12-31", "person_id": colleague["id"]})
        check(person_rows["count"] == 1 and person_rows["total_seconds"] == 2700, "Person filter and totals")
        check(person_rows["entries"][0]["person_name"] == colleague["name"], "Person included in list")
        self_rows = alice.call("entries", **{"from": "2000-01-01", "to": "2100-12-31", "person_id": "self"})
        check(all(row["person_id"] is None for row in self_rows["entries"]), "Existing entries remain personal")
        search_people = alice.call("entries", **{"from": "2000-01-01", "to": "2100-12-31", "search": "Alex Beispiel"})
        check(search_people["count"] == 1, "Search matches person names")
        person_csv = alice.call("export", **{"from": "2000-01-01", "to": "2100-12-31", "person_id": colleague["id"]})
        check("Person;Kunde" in person_csv and "Alex Beispiel" in person_csv, "CSV includes assigned person")
        alice.call("person_archive", {"id": colleague["id"], "version": colleague["version"], "archived": True})
        alice.call("entry_save", {**person_data, "request_key": secrets.token_hex(16)}, expected=422)
        row = person_rows["entries"][0]
        alice.call("entry_save", {**person_data, "id": person_entry["id"], "version": row["version"], "description": "Nachtrag für archivierte Person"})
        archived_person = next(person for person in alice.call("bootstrap")["people"] if person["id"] == colleague["id"])
        alice.call("person_archive", {"id": colleague["id"], "version": archived_person["version"], "archived": False})
        colleague = next(person for person in alice.call("bootstrap")["people"] if person["id"] == colleague["id"])
        alice.call("timer_start", {"client_id": first["id"], "person_id": colleague["id"], "description": "Timer für Kollegen"})
        alice.call("person_archive", {"id": colleague["id"], "version": colleague["version"], "archived": True}, expected=422)
        assigned_timer = other.call("bootstrap")["timer"]
        check(assigned_timer["person_id"] == colleague["id"], "Assigned timer visible on second device")
        other.call("timer_stop", {"token": assigned_timer["token"]})
        person_rows = alice.call("entries", **{"from": "2000-01-01", "to": "2100-12-31", "person_id": colleague["id"]})
        check(person_rows["count"] == 2, "Stopped timer preserves person assignment")
        alice.call("person_save", {"id": colleague["id"], "version": colleague["version"], "name": "Alex Beispiel", "kind": "partner", "note": "Jetzt Partner"})
        alice.call("person_save", {"id": colleague["id"], "version": colleague["version"], "name": "Stale", "kind": "partner"}, expected=409)
        # A shared appointment creates independent, atomically saved per-person rows.
        team = {**entry_data, "description": "Gemeinsamer Kundentermin", "duration": "1:00", "person_ids": ["self", colleague["id"], partner["id"]], "request_key": secrets.token_hex(16)}
        shared = alice.call("entry_save", team)
        check(len(shared["ids"]) == 3 and shared["saved_entries"] == 3, "Shared appointment creates three person entries")
        repeated = alice.call("entry_save", {**team, "person_ids": [partner["id"], "self", colleague["id"], "self"]})
        check(repeated["ids"] == shared["ids"], "Reordered or repeated participants do not duplicate bookings")
        shared_rows = alice.call("entries", **{"from": "2000-01-01", "to": "2100-12-31", "search": team["description"]})
        check(shared_rows["count"] == 3 and shared_rows["total_seconds"] == 10800, "Three people at one hour yield three person-hours")
        check({row["person_id"] for row in shared_rows["entries"]} == {None, colleague["id"], partner["id"]}, "Self and both additional people assigned")
        alice.call("entry_save", {**team, "person_ids": ["self", partner["id"]]}, expected=409)
        for invalid in [[], None, "self", ["self", 999999], {"0": "self"}]:
            alice.call("entry_save", {**team, "person_ids": invalid, "request_key": secrets.token_hex(16)}, expected=422)
            alice.call("timer_start", {"client_id": first["id"], "person_ids": invalid}, expected=422)
        unchanged = alice.call("entries", **{"from": "2000-01-01", "to": "2100-12-31", "search": team["description"]})
        check(unchanged["count"] == 3, "Invalid participant selections do not partially create rows")
        changed = shared_rows["entries"][0]
        alice.call("entry_save", {**entry_data, "id": changed["id"], "version": changed["version"], "description": team["description"], "person_id": changed["person_id"], "duration": "0:30"})
        after_shared_edit = alice.call("entries", **{"from": "2000-01-01", "to": "2100-12-31", "search": team["description"]})
        check(sorted(row["duration_seconds"] for row in after_shared_edit["entries"]) == [1800, 3600, 3600], "Editing one person's booking leaves the other people unchanged")
        alice.call("entry_save", {**team, "id": changed["id"], "version": changed["version"] + 1}, expected=422)
        shared_csv = alice.call("export", **{"from": "2000-01-01", "to": "2100-12-31", "search": team["description"]})
        check("Alex Beispiel" in shared_csv and "Pat Partner" in shared_csv, "Shared appointment exports per-person rows")
        colleague = next(person for person in alice.call("bootstrap")["people"] if person["id"] == colleague["id"])
        alice.call("person_archive", {"id": colleague["id"], "version": colleague["version"], "archived": True})
        alice.call("entry_save", {**team, "request_key": secrets.token_hex(16)}, expected=422)
        archived_colleague = next(person for person in alice.call("bootstrap")["people"] if person["id"] == colleague["id"])
        alice.call("person_archive", {"id": colleague["id"], "version": archived_colleague["version"], "archived": False})
        alice.call("timer_start", {"client_id": first["id"], "person_ids": team["person_ids"], "description": "Gemeinsame Stoppuhr"})
        group_timer = other.call("bootstrap")["timer"]
        check(set(group_timer["person_ids"]) == {"self", str(colleague["id"]), str(partner["id"])}, "Shared timer is visible with all participants on second device")
        for person in alice.call("bootstrap")["people"]:
            alice.call("person_archive", {"id": person["id"], "version": person["version"], "archived": True}, expected=422)
        connection = sqlite3.connect(storage / "time.sqlite")
        group_start = int(time.time()) - 25 * 3600
        connection.execute("UPDATE timer SET started_at=? WHERE id=1", (group_start,))
        connection.commit()
        connection.close()
        group_stop = other.call("timer_stop", {"token": group_timer["token"]})
        check(group_stop["saved_people"] == 3 and group_stop["saved_days"] >= 2, "Shared timer splits all participants at midnight")
        check(group_stop["saved_entries"] == 3 * group_stop["saved_days"], "Every participant receives each calendar-day segment")
        group_rows = alice.call("entries", **{"from": "2000-01-01", "to": "2100-12-31", "search": "Gemeinsame Stoppuhr"})
        per_person = {}
        for row in group_rows["entries"]:
            per_person[row["person_id"]] = per_person.get(row["person_id"], 0) + row["duration_seconds"]
        check(len(set(per_person.values())) == 1 and abs(next(iter(per_person.values())) - 25 * 3600) < 5, "Shared stopwatch records exactly the same elapsed time per person")
        other.call("timer_stop", {"token": group_timer["token"]}, expected=409)
        connection = sqlite3.connect(storage / "time.sqlite")
        check(connection.execute("SELECT COUNT(*) FROM timer_people").fetchone()[0] == 0, "Stopping clears the whole participant selection")
        connection.close()
        for number in range(52):
            alice.call("entry_save", {**entry_data, "duration": "0:01", "description": f"Seite {number}", "request_key": secrets.token_hex(16)})
        page1 = alice.call("entries", **{"from": "2026-12-01", "to": "2026-12-31"})
        page2 = alice.call("entries", **{"from": "2026-12-01", "to": "2026-12-31", "page": 2})
        check(len(page1["entries"]) == 50 and len(page2["entries"]) > 0, "Pagination does not hide records")
        check(page1["total_seconds"] == page2["total_seconds"], "Totals cover all pages")
        delete = page2["entries"][0]
        alice.call("entry_delete", {"id": delete["id"], "version": delete["version"] + 1}, expected=409)
        alice.call("entry_delete", {"id": delete["id"], "version": delete["version"]})
        alice.call("password", {"current_password": "Integration-test-1234", "new_password": "Changed-test-password-5678"})
        check(alice.call("bootstrap")["authenticated"], "Password change keeps current session")
        check(not other.call("bootstrap")["authenticated"], "Password change invalidates other sessions")
        other.call("entries", expected=401)
        alice.call("logout", {})
        check(not alice.call("bootstrap")["authenticated"], "Logout invalidates session")
        for _ in range(6):
            anonymous.call("bootstrap")
            anonymous.call("login", {"username": "martin", "password": "wrong-password"}, expected=401)
        anonymous.call("login", {"username": "martin", "password": "Changed-test-password-5678"}, expected=429)
        print(f"{checks} integration checks passed.")
        print("Covered: authentication, CSRF, setup lock, DST, validation, archived records, concurrent edits, cross-device timer, midnight, CSV, pagination, session invalidation, login throttling.")
    finally:
        server.terminate()
        server.wait(timeout=10)
        log.close()


if __name__ == "__main__":
    run()
